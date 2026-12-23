import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Answers, AnswerSeconds, Phase, RoomResponse, RoomState } from './protocol';
import { initialSongGuessrView, inviteFromSearch, SongGuessrClient } from './songGuessrClient';
import type { SongGuessrView } from './songGuessrClient';

const EPOCH = 1_800_000_000_000;
const ROOM = 'ABC123';
const ROUND = 'round1';
const buffer = { duration: 4 } as AudioBuffer;
const tick = (ms = 0) => vi.advanceTimersByTimeAsync(ms);
const serverNow = () => EPOCH + performance.now();

const source = () => ({
  loop: false, buffer: null, connect: vi.fn(), disconnect: vi.fn(), start: vi.fn(), stop: vi.fn(),
});
const oscillator = () => ({ ...source(), frequency: { value: 0 }, onended: null });
const gain = () => ({
  gain: { value: 1, setValueAtTime: vi.fn(), linearRampToValueAtTime: vi.fn() },
  connect: vi.fn(),
  disconnect: vi.fn(),
});

class FakeContext extends EventTarget {
  state: AudioContextState = 'suspended';
  destination = {};
  sources: ReturnType<typeof source>[] = [];
  tones: ReturnType<typeof oscillator>[] = [];
  gains: ReturnType<typeof gain>[] = [];
  private suspendedAt = 0;
  private startedAt = 0;

  get currentTime() {
    return this.suspendedAt + (this.state === 'running' ? (performance.now() - this.startedAt) / 1_000 : 0);
  }

  setState(state: AudioContextState) {
    this.suspendedAt = this.currentTime;
    this.startedAt = performance.now();
    this.state = state;
    this.dispatchEvent(new Event('statechange'));
  }

  resume = vi.fn(async () => this.setState('running'));
  close = vi.fn(async () => this.setState('closed'));
  decodeAudioData = vi.fn(async () => buffer);
  createGain() { this.gains.push(gain()); return this.gains.at(-1)!; }
  createBufferSource() { this.sources.push(source()); return this.sources.at(-1)!; }
  createOscillator() { this.tones.push(oscillator()); return this.tones.at(-1)!; }
}

function deferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>(done => { resolve = done; });
  return { promise, resolve };
}

function state(phase: Phase, revision: number, startAt: number | null = null): RoomState {
  return {
    code: ROOM, revision, phase, serverTime: serverNow(), me: 'p1', founderId: 'p1', hostId: 'p1',
    rules: { title: 'text', artist: 'text', year: 'off' }, answerSeconds: null, lobbyEndsAt: null,
    songSelection: { mode: 'all' },
    rematchAt: phase === 'finale' ? serverNow() + 10_000 : null,
    players: [{
      id: 'p1', nickname: 'Ada', consented: false, audioEnabled: false, ready: false,
      online: true, onlineWindows: 1, score: 0, clipStatus: 'waiting',
    }],
    round: phase === 'lobby' || phase === 'finale' ? null : {
      id: ROUND, number: 1, startAt, answerEndsAt: null, myAnswers: null, options: {},
      advanceAt: phase === 'reveal' ? serverNow() + 5_000 : null,
      earlyFinishAt: null, earlyFinishTarget: null, earlyFinishAsHost: false,
      reveal: phase === 'reveal'
        ? { winnerId: 'p1', winnerNickname: 'Ada', points: 2, title: 'Title', artist: 'Artist', releaseYear: 2001 }
        : null,
    },
    previousReveal: null, previousStandings: null, totalRounds: 10, notice: null, catalogBlocked: false,
  };
}

function yearSelection(room: RoomState, saved: Answers | null = null, seconds: AnswerSeconds = 15) {
  const round = room.round!;
  room.rules = { title: 'off', artist: 'off', year: 'choice' };
  room.answerSeconds = seconds;
  round.answerEndsAt = round.startAt! + seconds * 1_000;
  round.options.year = ['2014', '2015', '2016', '2017'].map((label, index) => ({ id: `y${index}`, label }));
  round.myAnswers = saved;
  if (saved) round.myAnswerRevision = room.revision;
  return room;
}

function mixedYearSelection(room: RoomState, saved: Answers | null = null) {
  const mixed = yearSelection(room, saved);
  mixed.rules.artist = 'text';
  return mixed;
}

function reply(room: RoomState, guess?: RoomResponse['guess']) {
  return Response.json({ state: room, guess });
}

type Call = { url: string; init: RequestInit; body: Record<string, unknown> };
function serve(handler: (call: Call) => Response | Promise<Response> | undefined) {
  const calls: Call[] = [];
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit) => {
    const body = typeof init.body === 'string' ? JSON.parse(init.body) : {};
    const call = { url, init, body };
    calls.push(call);
    const response = handler(call);
    if (response) return response;
    if (url === 'api/session.php') return Response.json({ csrf: 'a-token', demo: true });
    if (url.startsWith('api/clip.php?')) return new Response(new Uint8Array([0x12, 0x34]));
    throw new Error(`Unexpected API request: ${url} ${String(body.action)}`);
  }));
  return calls;
}

function serveSlowRound(startAt: number, returnLatency = 600) {
  let slow = true;
  const read = () => reply(serverNow() < startAt ? state('countdown', 5, startAt) : state('playing', 6, startAt));
  const delay = (ms: number) => new Promise<void>(resolve => setTimeout(resolve, ms));
  async function delayedRead() {
    await delay(1_200 - returnLatency);
    const response = read();
    await delay(returnLatency);
    return response;
  }
  serve(call => {
    if (call.url === 'api/status.php' || call.body.action === 'clipLoaded') return slow ? delayedRead() : read();
  });
  return () => { slow = false; };
}

const clients: SongGuessrClient[] = [];
function makeClient(context = new FakeContext(), observe?: (next: SongGuessrView) => void) {
  let view = initialSongGuessrView(ROOM);
  const storeInvite = vi.fn();
  const client = new SongGuessrClient(ROOM, next => {
    view = next;
    observe?.(next);
  }, storeInvite, () => performance.now(), () => context as unknown as AudioContext);
  clients.push(client);
  return { client, context, storeInvite, get view() { return view; } };
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] });
});

afterEach(() => {
  clients.splice(0).forEach(client => client.dispose());
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

describe('multiplayer playback', () => {
  it('starts the same lobby timer after a newer poll, but ignores a restarted timer with the same deadline', async () => {
    const lobbyEndsAt = EPOCH + 15_000;
    let lobby = { ...state('lobby', 5), lobbyEndsAt, lobbyTimerRevision: 5 };
    const calls = serve(call => {
      if (call.url === 'api/status.php') return reply(lobby);
      if (call.body.action === 'startGame') return reply(state('preload', 9));
      if (call.body.action === 'clipLoaded') return reply(state('preload', 9));
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    const original = game.view.room!;

    lobby = { ...lobby, revision: 6, lobbyTimerRevision: 6 };
    game.client.wake();
    await tick();
    await game.client.startGame(original);
    expect(calls.filter(call => call.body.action === 'startGame')).toHaveLength(0);

    const currentTimer = game.view.room!;
    lobby = { ...lobby, revision: 8 };
    game.client.wake();
    await tick();
    expect(game.view.room?.revision).toBe(8);
    await game.client.startGame(currentTimer);
    expect(calls.filter(call => call.body.action === 'startGame')).toMatchObject([
      { body: { room: ROOM, lobbyEndsAt, lobbyTimerRevision: 6 } },
    ]);
    expect(game.view.room?.phase).toBe('preload');
  });

  it.each([10, 15, 20, 30, 45, 60] as const)('closes the %i-second selection and its loop while status is stalled', async seconds => {
    const startAt = EPOCH + 3_500;
    const current = () => {
      const room = serverNow() < startAt ? state('countdown', 5, startAt) : state('playing', 6, startAt);
      return reply(yearSelection(room, null, seconds));
    };
    const stalled = deferred<Response>();
    let hold = false;
    const calls = serve(call => {
      if (call.url === 'api/status.php') return hold ? stalled.promise : current();
      if (call.body.action === 'clipLoaded') return current();
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    await tick(3_500);
    expect(game.view).toMatchObject({ canGuess: true, answerSecondsLeft: seconds });
    const [clip] = game.context.sources;
    await tick(seconds * 1_000 - 1_300);
    const stale = current();
    hold = true;
    game.client.wake();
    await tick(1_299);
    expect(game.view).toMatchObject({ canGuess: true, answerSecondsLeft: 1 });
    expect(clip.stop).not.toHaveBeenCalled();
    await tick(1);
    expect(game.view).toMatchObject({ canGuess: false, answerSecondsLeft: 0, room: { phase: 'playing' } });
    expect(clip.stop).toHaveBeenCalledOnce();
    stalled.resolve(stale);
    await tick();
    await game.client.guess({ year: 'y0' });
    expect(calls.some(call => call.body.action === 'guess')).toBe(false);
    expect(game.view.canGuess).toBe(false);
    expect(game.context.sources).toEqual([clip]);
  });

  it('opens guesses from the audio timeline while a status poll is stalled and stops before publishing reveal', async () => {
    const startAt = EPOCH + 3_500;
    const staleStatus = deferred<Response>();
    let statusCount = 0;
    let guesses = 0;
    const win = deferred<Response>();
    const calls = serve(call => {
      if (call.url === 'api/status.php') {
        return ++statusCount === 1 ? reply(state('countdown', 5, startAt)) : staleStatus.promise;
      }
      if (call.body.action === 'clipLoaded') return reply(state('countdown', 5, startAt));
      if (call.body.action === 'guess') {
        return ++guesses === 1 ? reply(state('playing', 6, startAt), 'wrong') : win.promise;
      }
    });
    const context = new FakeContext();
    const onReveal = vi.fn();
    const game = makeClient(context, next => {
      if (next.room?.phase === 'reveal') onReveal(next.canGuess, context.sources[0].stop.mock.calls.length);
    });
    game.client.followInvite(ROOM);
    await tick();
    expect(calls.find(call => call.body.action === 'clipLoaded')?.body).toMatchObject({ room: ROOM, roundId: ROUND, ok: true });
    expect(game.view).toMatchObject({ countdownSeconds: 4, audioEnabled: false, canGuess: false });

    expect(await game.client.enableAudio()).toBe(true);
    const [clip] = context.sources;
    expect(clip.loop).toBe(true);
    expect(clip.start).toHaveBeenCalledExactlyOnceWith(3.5, 0);
    await tick(3_499);
    expect(game.view.canGuess).toBe(false);
    await game.client.guess({ title: 'no' });
    expect(guesses).toBe(0);
    expect(statusCount).toBe(2);
    await tick(1);
    expect(game.view).toMatchObject({ countdownSeconds: 0, canGuess: true, room: { phase: 'countdown' } });

    await game.client.guess({ title: 'Wrong', artist: 'Artist' });
    expect(game.view.guessFeedback).toBe('Noch nicht richtig.');
    await tick(500);
    expect(statusCount).toBe(2);
    expect(context.sources).toEqual([clip]);
    expect(clip.stop).not.toHaveBeenCalled();

    const winningGuess = game.client.guess({ title: 'Title', artist: 'Artist' });
    expect(game.view.guessing).toBe(true);
    win.resolve(reply(state('reveal', 7, startAt), 'won'));
    await winningGuess;
    expect(onReveal).toHaveBeenCalledWith(false, 1);
    expect(clip.disconnect).toHaveBeenCalledTimes(1);
    expect(game.view).toMatchObject({ canGuess: false, guessing: false, guessFeedback: 'Treffer!' });

    staleStatus.resolve(reply({ ...state('playing', 6, startAt), serverTime: serverNow() + 1_000 }));
    await tick();
    expect(game.view.room?.phase).toBe('reveal');
    expect(game.view.canGuess).toBe(false);
    expect(context.sources).toEqual([clip]);
  });

  it('sends a changed entry immediately while ignoring an identical double click and obsolete feedback', async () => {
    const held = deferred<Response>();
    const playing = () => state('playing', 6, EPOCH);
    const calls = serve(({ url, body }) => {
      if (url === 'api/status.php' || body.action === 'clipLoaded') return reply(playing());
      if (body.action === 'guess') return (body.answers as Answers).artist === 'Artist'
        ? reply(state('reveal', 7, EPOCH), 'won') : held.promise;
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    await tick();
    const entry = { title: 'Title', artist: 'Wrong' };
    const first = game.client.guess(entry);
    void game.client.guess({ ...entry });
    await game.client.guess({ ...entry, artist: 'Artist' });
    expect(calls.filter(call => call.body.action === 'guess').map(call => call.body.answers))
      .toEqual([entry, { title: 'Title', artist: 'Artist' }]);
    held.resolve(reply(playing(), 'wrong'));
    await first;
    expect(game.view).toMatchObject({ room: { phase: 'reveal' }, guessFeedback: 'Treffer!', guessing: false });
  });

  it('schedules the clip during countdown when every room response takes 1,200 ms', async () => {
    // The 800 ms outbound and 400 ms return trips put the estimate 200 ms ahead until faster replies arrive.
    const speedUp = serveSlowRound(EPOCH + 1_700, 400);
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick(1_200);
    expect(await game.client.enableAudio()).toBe(true);
    expect(game.view).toMatchObject({ room: { phase: 'countdown' }, countdownSeconds: 1, connectionIssue: false });
    const [clip] = game.context.sources;
    expect(clip.loop).toBe(true);
    expect(clip.start).toHaveBeenCalledExactlyOnceWith(0.3, 0);
    await tick(299);
    expect(game.view.canGuess).toBe(false);
    await tick(1);
    expect(game.view).toMatchObject({ room: { phase: 'countdown' }, canGuess: true });

    speedUp();
    await tick(2_000);
    expect(game.view.room?.serverTime).toBeGreaterThan(EPOCH + 2_400);
    expect(game.view).toMatchObject({ room: { phase: 'playing' }, canGuess: true, connectionIssue: false });
    expect(game.context.sources).toEqual([clip]);
    expect(clip.start).toHaveBeenCalledTimes(1);
    expect(clip.stop).not.toHaveBeenCalled();
  });

  it('joins 8.5 seconds into a round at the current loop offset with only a slow sample', async () => {
    serveSlowRound(EPOCH - 6_100);
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick(1_200);
    expect(await game.client.enableAudio()).toBe(true);
    expect(game.context.sources).toHaveLength(0);
    // The next poll starts on the following timer tick; both confirmations take another 1,200 ms.
    await tick(1_201);
    expect(game.context.sources[0].start).toHaveBeenCalledExactlyOnceWith(expect.closeTo(1.2, 2), expect.closeTo(0.5, 2));
    expect(game.view.canGuess).toBe(true);
  });

  it('redelivers a lost clip confirmation after rejoining a live input round', async () => {
    let lost = true;
    const calls = serve(({ url, body }) => {
      if (body.action === 'clipLoaded' && lost) {
        lost = false;
        throw new TypeError('Lost clip report');
      }
      if (url === 'api/status.php' || body.action === 'clipLoaded') return reply(state('playing', 6, EPOCH));
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    expect(game.view.audioIssue).toContain('Clip-Bereitschaft');
    await game.client.enableAudio();
    await tick(800);
    const reports = calls.filter(call => call.body.action === 'clipLoaded').map(call => call.body);
    expect(reports).toHaveLength(2);
    expect(reports[1]).toEqual(reports[0]);
    expect(game.context.decodeAudioData).toHaveBeenCalledOnce();
    expect(game.view).toMatchObject({ audioIssue: null, canGuess: true, connectionIssue: false });
  });

  it('keeps a solved round silent when Ben restores audio before the first status after reconnecting', async () => {
    const startAt = EPOCH - 1_000;
    const playing = state('playing', 8, startAt);
    playing.rules.title = 'text';
    playing.me = 'ben';
    playing.players[0].nickname = 'Lena';
    playing.players.push({ ...playing.players[0], id: 'ben', nickname: 'Ben' });
    const fresh = deferred<Response>();
    let status = () => Promise.resolve(reply(playing));
    const calls = serve(call => {
      if (call.url === 'api/status.php') return status();
      if (call.body.action === 'clipLoaded') return reply(playing);
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    await tick(); // Confirm the live round for the freshly enabled window.
    expect(game.view.canGuess).toBe(true);

    status = () => Promise.reject(new TypeError('Offline'));
    game.client.wake();
    await tick();
    expect(game.view).toMatchObject({ connectionIssue: true, canGuess: false });
    game.context.setState('suspended');
    expect(game.view.audioIssue).toContain('Ton aktivieren');

    status = () => fresh.promise;
    game.client.wake();
    await tick();
    expect(await game.client.enableAudio()).toBe(true);
    expect(game.context.sources).toHaveLength(1);
    expect(game.view.canGuess).toBe(false);

    const reveal = state('reveal', 9, startAt);
    reveal.me = playing.me;
    reveal.rules = playing.rules;
    reveal.players = [{ ...playing.players[0], score: 2 }, playing.players[1]];
    reveal.round!.reveal!.winnerNickname = 'Lena';
    fresh.resolve(reply(reveal));
    await tick();
    expect(game.view).toMatchObject({ connectionIssue: false, canGuess: false, room: reveal });
    expect(game.context.sources).toHaveLength(1);
    expect(calls.filter(call => call.url.startsWith('api/clip.php'))).toHaveLength(1);
  });

  it.each(['before', 'during'])('resumes a live rejoin at the current offset despite a poll sent %s suspension', async when => {
    const startAt = EPOCH - 8_500;
    const playing = state('playing', 8, startAt);
    playing.round!.number = 4;
    playing.players[0].score = 3;
    const current = () => reply({ ...playing, serverTime: serverNow() });
    const inFlight = deferred<Response>();
    let hold = false;
    const calls = serve(call => {
      if (call.url === 'api/status.php') return hold ? inFlight.promise : current();
      if (call.body.action === 'clipLoaded') return current();
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    expect(game.context.sources).toHaveLength(0);
    expect(game.view.audioIssue).toContain('Ton aktivieren');
    const request = calls.find(call => call.url.startsWith('api/clip.php'))!;
    expect(request.url).toBe('api/clip.php?room=ABC123&roundId=round1');
    expect(request.init).toMatchObject({ method: 'GET', credentials: 'same-origin', cache: 'no-store' });

    expect(await game.client.enableAudio()).toBe(true);
    await tick();
    const [first] = game.context.sources;
    expect(first.start).toHaveBeenCalledExactlyOnceWith(0, 0.5);
    expect(game.view.canGuess).toBe(true);
    game.client.setVolume(0);
    expect(game.context.gains[0].gain.value).toBe(0);
    expect(game.view.canGuess).toBe(true);

    await tick(50);
    if (when === 'during') game.context.setState('suspended');
    hold = true;
    game.client.wake();
    await tick();
    const stale = current();
    if (when === 'before') game.context.setState('suspended');
    expect(game.view).toMatchObject({ canGuess: false, audioEnabled: false });
    expect(first.stop).toHaveBeenCalledTimes(1);
    await tick(200);
    expect(await game.client.enableAudio()).toBe(true);
    expect(game.view.canGuess).toBe(false);
    inFlight.resolve(stale);
    await tick();
    expect(game.context.sources).toEqual([first]);
    expect(game.view.canGuess).toBe(false);

    hold = false;
    game.client.wake();
    await tick();
    expect(game.view).toMatchObject({ canGuess: true, room: { me: 'p1', players: [{ id: 'p1', score: 3 }] } });
    expect(game.context.sources[1].start).toHaveBeenCalledExactlyOnceWith(0.05, 0.75);
    expect(calls.filter(call => call.url.startsWith('api/clip.php'))).toHaveLength(1);
  });

  it('keeps a first live input rejoin silent if another player solves the round during decoding', async () => {
    const startAt = EPOCH - 1_000;
    const decoding = deferred<AudioBuffer>();
    const release = deferred<void>();
    let solved = false;
    serve(({ url, body }) => {
      if (url !== 'api/status.php' && body.action !== 'clipLoaded') return;
      return solved ? release.promise.then(() => reply(state('reveal', 9, startAt))) : reply(state('playing', 8, startAt));
    });
    const game = makeClient();
    game.context.decodeAudioData.mockReturnValueOnce(decoding.promise);
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    await tick();
    solved = true;
    decoding.resolve(buffer);
    await tick(400);
    expect(game.context.sources).toHaveLength(0);
    expect(game.view.canGuess).toBe(false);
    release.resolve();
    await tick();
    expect(game.view.room?.phase).toBe('reveal');
    expect(game.context.sources).toHaveLength(0);
  });

  it.each(['before', 'after'])('invalidates a pending decode that finishes %s the reveal on return', async when => {
    const startAt = EPOCH - 1_000;
    const reveal = deferred<void>();
    let solved = false;
    const calls = serve(call => {
      if (call.url !== 'api/status.php' && call.body.action !== 'clipLoaded') return;
      return solved ? reveal.promise.then(() => reply(state('reveal', 9, startAt))) : reply(state('playing', 8, startAt));
    });
    const game = makeClient();
    const decoding = deferred<AudioBuffer>();
    game.context.decodeAudioData.mockReturnValueOnce(decoding.promise);
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    expect(game.context.decodeAudioData).toHaveBeenCalledTimes(1);

    game.context.setState('suspended');
    await tick(50);
    game.client.wake(); // A playing snapshot arrives while audio is still suspended.
    await tick();
    solved = true;
    game.client.wake();
    await tick();
    await game.client.enableAudio();
    if (when === 'before') {
      decoding.resolve(buffer);
      await tick();
      expect(game.context.sources).toHaveLength(0);
      expect(game.view.canGuess).toBe(false);
    }
    reveal.resolve();
    await tick();
    expect(game.view.room?.phase).toBe('reveal');
    if (when === 'after') {
      decoding.resolve(buffer);
      await tick();
      expect(calls.find(call => call.body.action === 'clipLoaded')).toBeUndefined();
    }
    expect(game.view.canGuess).toBe(false);
    expect(game.context.sources).toHaveLength(0);

    game.client.dispose();
    const reloaded = makeClient();
    reloaded.client.followInvite(ROOM);
    await tick();
    await reloaded.client.enableAudio();
    expect(reloaded.view.room?.phase).toBe('reveal');
    expect(reloaded.context.sources).toHaveLength(0);
    expect(calls.filter(call => call.url.startsWith('api/clip.php'))).toHaveLength(1);
  });

  it('reports audio separately in Ben’s two windows even if a running context fails to play the test tone', async () => {
    const first = makeClient();
    const second = makeClient();
    const room = state('lobby', 1);
    room.players[0] = { ...room.players[0], nickname: 'Ben', onlineWindows: 2 };
    const calls = serve(({ url, body }) => {
      if (body.action === 'ready') {
        room.players[0].consented = true;
        room.revision++;
      }
      if (url === 'api/status.php' || body.action === 'ready' || body.action === 'audio') {
        return reply({ ...room, serverTime: serverNow() });
      }
    });
    first.client.followInvite(ROOM);
    second.client.followInvite(ROOM);
    await tick();
    const reports = () => calls.filter(call => call.url === 'api/status.php').map(call => call.body);
    const [main, other] = reports();
    expect(main.windowId).not.toBe(other.windowId);
    await first.client.toggleReady();
    expect(first.context.tones[0].start).toHaveBeenCalledOnce();
    expect(first.view.room?.players[0]).toMatchObject({ consented: true, ready: false });

    vi.spyOn(second.context, 'createOscillator').mockImplementationOnce(() => { throw new Error('Blocked'); });
    expect(await second.client.enableAudio()).toBe(false);
    expect(second.view.audioIssue).toContain('Testton');
    await tick(1_400);
    const latest = (windowId: unknown) => reports().filter(report => report.windowId === windowId).at(-1);
    expect(latest(main.windowId)?.audioEnabled).toBe(true);
    expect(latest(other.windowId)?.audioEnabled).toBe(false);

    first.context.setState('suspended');
    expect(first.view.audioIssue).toContain('Ton aktivieren');
    expect(await second.client.enableAudio()).toBe(true);
    expect(second.context.tones[0].start).toHaveBeenCalledOnce();
    await tick(1_400);
    expect(latest(main.windowId)?.audioEnabled).toBe(false);
    expect(latest(other.windowId)?.audioEnabled).toBe(true);
    expect(calls.filter(call => call.body.action === 'ready')).toHaveLength(1);
  });

  it('reports a decoded clip separately from audio and restores output during a pending preload poll', async () => {
    const held = deferred<Response>();
    const room = state('preload', 3);
    let polls = 0;
    const calls = serve(({ url, body }) => {
      if (url === 'api/status.php') return ++polls === 1 ? reply(room) : held.promise;
      if (body.action === 'clipLoaded') return reply(room);
      if (body.action === 'audio') return reply({
        ...room, revision: 4, players: [{ ...room.players[0], audioEnabled: true, clipStatus: 'ready' }],
      });
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    const decoded = calls.find(call => call.body.action === 'clipLoaded')!.body;
    expect(decoded).toMatchObject({ roundId: ROUND, ok: true, audioEnabled: false });
    expect(game.view.audioIssue).toContain('Ton aktivieren');

    game.client.wake();
    await tick();
    expect(await game.client.enableAudio()).toBe(true);
    await tick();
    const restored = calls.at(-1)!.body;
    expect(restored).toMatchObject({ windowId: decoded.windowId, audioEnabled: true });
    expect(restored.audioSequence).toBeGreaterThan(decoded.audioSequence as number);
    expect(polls).toBe(2);
    expect(game.context.decodeAudioData).toHaveBeenCalledOnce();
    held.resolve(reply(room));
    await tick();
    expect(game.view.room?.players[0]).toMatchObject({ audioEnabled: true, clipStatus: 'ready' });
  });

  it('only marks the player ready after producing a test tone, and retries failed clips individually', async () => {
    let room = state('lobby', 1);
    room.players.push({ ...room.players[0], id: 'p2', nickname: 'Ben', consented: true, audioEnabled: true, ready: true });
    const game = makeClient();
    const calls = serve(call => {
      if (call.url === 'api/status.php') {
        if (room.lobbyEndsAt !== null && serverNow() >= room.lobbyEndsAt) {
          room = { ...state('preload', 3), players: room.players };
        }
        return reply({ ...room, serverTime: serverNow() });
      }
      if (call.body.action === 'ready') {
        expect(game.context.tones[0].start).toHaveBeenCalled();
        room = { ...room, revision: 2, lobbyEndsAt: serverNow() + 15_000,
          players: [{ ...room.players[0], consented: true, audioEnabled: true, ready: true }, room.players[1]] };
        return reply(room);
      }
      if (call.body.action === 'clipLoaded') {
        room = {
          ...state('preload', room.revision + 1),
          players: [{ ...room.players[0], clipStatus: call.body.ok ? 'ready' : 'error' }, room.players[1]],
        };
        return reply(room);
      }
    });
    game.client.followInvite(ROOM);
    await tick();
    game.context.resume.mockRejectedValueOnce(new Error('Autoplay blocked'));
    await game.client.toggleReady();
    expect(game.view.audioEnabled).toBe(false);
    expect(calls.some(call => call.body.action === 'ready')).toBe(false);
    await game.client.toggleReady();
    expect(game.view.room?.players[0].ready).toBe(true);
    expect(game.view).toMatchObject({ lobbySecondsLeft: 15, countdownSeconds: null, canGuess: false });
    await tick(14_999);
    expect(game.view).toMatchObject({ lobbySecondsLeft: 1, room: { phase: 'lobby' } });
    expect(calls.some(call => call.url.startsWith('api/clip.php'))).toBe(false);

    game.context.decodeAudioData.mockRejectedValueOnce(new Error('Invalid audio'));
    await tick(1_500);
    expect(game.view).toMatchObject({ lobbySecondsLeft: null, room: { phase: 'preload' } });
    expect(game.view.audioIssue).toContain('Clip');
    expect(game.view.windowClipStatus).toBe('error');
    expect(game.view.room?.players[0].clipStatus).toBe('error');
    await game.client.retryClip();
    expect(game.view.audioIssue).toBeNull();
    expect(game.view.windowClipStatus).toBe('ready');
    expect(calls.filter(call => call.body.action === 'clipLoaded').map(call => [call.body.roundId, call.body.ok]))
      .toEqual([[ROUND, false], [ROUND, true]]);
  });
});

describe('personal answers in a timed round', () => {
  const withBand = (artist: string) => ({ year: 'y1', artist });

  function playing(revision: number, artist: string, startAt = EPOCH) {
    return mixedYearSelection(state('playing', revision, startAt), withBand(artist));
  }

  async function startRound(
    save: (answers: Answers) => Response | Promise<Response>,
    status: () => Response | Promise<Response> = () => reply(playing(6, 'Band A')),
  ) {
    const calls = serve(({ url, body }) => {
      if (body.action === 'guess') return save(body.answers as Answers);
      if (url === 'api/status.php' || body.action === 'clipLoaded') return status();
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    await tick(); // Confirm the current answer after enabling this window's audio.
    return { game, calls };
  }

  it('waits for the shared answer when a silent window unlocks after the scheduled start', async () => {
    const startAt = EPOCH + 1_000;
    const countdown = mixedYearSelection(state('countdown', 5, startAt));
    const held = deferred<Response>();
    let polls = 0;
    serve(({ url, body }) => {
      if (body.action === 'clipLoaded') return reply(countdown);
      if (url !== 'api/status.php') return;
      if (++polls === 1) return reply(countdown);
      if (polls === 2) return held.promise;
      return reply(playing(6, 'Band B', startAt));
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick(1_500);
    await game.client.enableAudio();
    expect(game.context.sources).toHaveLength(0);
    expect(game.view.canGuess).toBe(false);
    held.resolve(reply({ ...countdown, serverTime: EPOCH + 750 }));
    await tick(100);
    expect(game.view).toMatchObject({ canGuess: true, room: { round: { myAnswers: withBand('Band B') } } });
    expect(game.context.sources[0].start).toHaveBeenCalledExactlyOnceWith(0, 0.5);
  });

  it.each([
    { elapsed: 8_000, offset: 0, remaining: 7_000 },
    { elapsed: 8_500, offset: 0.5, remaining: 6_500 },
  ])('resumes at $elapsed ms with the other window’s save and $remaining ms left', async ({ elapsed, offset, remaining }) => {
    let saved = 'Band A';
    const status = () => {
      const room = playing(saved === 'Band A' ? 6 : 7, saved);
      Object.assign(room.players[0], { score: 3, onlineWindows: 2 });
      if (saved === 'Band B') room.round!.savedInAnotherWindow = true;
      return reply(room);
    };
    const { game } = await startRound(() => { throw new TypeError('Offline'); }, status);
    await game.client.changeAnswer(ROUND, 'artist', 'Lokale Band');
    expect(game.view.answerStatus).toBe('interrupted');
    game.context.setState('suspended');
    await tick(elapsed);

    saved = 'Band B'; // The other window confirmed a text edit during the interruption.
    await game.client.enableAudio();
    await tick();
    expect(game.view).toMatchObject({
      canGuess: true, pendingAnswers: null, answerStatus: 'saved',
      room: { me: 'p1', players: [{ id: 'p1', score: 3 }], round: { id: ROUND, myAnswers: withBand(saved) } },
    });
    const [, resumed] = game.context.sources;
    expect(resumed.start).toHaveBeenCalledExactlyOnceWith(0, offset);
    await tick(remaining - 1);
    expect(game.view).toMatchObject({ canGuess: true, answerSecondsLeft: 1 });
    expect(resumed.stop).not.toHaveBeenCalled();
    await tick(1);
    expect(game.view).toMatchObject({ canGuess: false, answerSecondsLeft: 0 });
    expect(resumed.stop).toHaveBeenCalledOnce();
  });

  it('confirms a change accepted at 14,999 ms even if the reply arrives after the deadline', async () => {
    const confirmation = deferred<Response>();
    const stalled = deferred<Response>();
    const { game, calls } = await startRound(
      () => confirmation.promise,
      () => serverNow() >= EPOCH + 15_000 ? stalled.promise : reply(playing(6, 'Band A')),
    );
    await tick(14_999);
    const change = game.client.changeAnswer(ROUND, 'artist', 'Band B');
    await tick();
    const accepted = reply(playing(7, 'Band B'), 'saved');
    expect(game.view).toMatchObject({
      answerStatus: 'pending', pendingAnswers: withBand('Band B'), room: { round: { myAnswers: withBand('Band A') } },
    });

    await tick(1);
    await game.client.changeAnswer(ROUND, 'artist', '');
    await tick(1);
    await game.client.changeAnswer(ROUND, 'artist', 'Band C');
    expect(calls.filter(call => call.body.action === 'guess').map(call => call.body.answers)).toEqual([withBand('Band B')]);
    expect(game.view).toMatchObject({ canGuess: false, answerSecondsLeft: 0, answerStatus: 'pending' });

    confirmation.resolve(accepted);
    await change;
    expect(game.view).toMatchObject({
      canGuess: false, answerSecondsLeft: 0, answerStatus: 'saved', pendingAnswers: null, guessFeedback: null,
      room: { round: { myAnswers: withBand('Band B'), reveal: null } },
    });
  });

  it('keeps an interrupted deletion distinct from the previous answer after contact resumes', async () => {
    const { game } = await startRound(() => { throw new TypeError('Offline'); });
    await game.client.changeAnswer(ROUND, 'artist', '');
    expect(game.view).toMatchObject({ connectionIssue: true, guessing: false, answerStatus: 'interrupted' });

    await tick(500);
    expect(game.view.pendingAnswers).toEqual({ year: 'y1' });
    expect(game.view).toMatchObject({
      connectionIssue: false, error: null, answerStatus: 'interrupted',
      room: { round: { myAnswers: withBand('Band A') } },
    });
  });

  it('keeps a deliberate correction of a shared answer when the clip report is still pending', async () => {
    const startAt = EPOCH + 1_000;
    const loaded = deferred<Response>();
    const current = () => {
      if (serverNow() < startAt) return mixedYearSelection(state('countdown', 5, startAt));
      const room = playing(7, 'Band A', startAt);
      room.round!.savedInAnotherWindow = true;
      return room;
    };
    let ready = false;
    const calls = serve(({ url, body }) => {
      if (url === 'api/status.php') return reply(current());
      if (body.action === 'clipLoaded') return loaded.promise;
      if (body.action === 'guess') return ready ? reply(playing(9, 'Band B', startAt), 'saved')
        : Response.json({ error: { code: 'window_not_ready', message: 'Clip fehlt.' } }, { status: 409 });
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    await tick(1_100);
    game.client.wake();
    await tick();
    expect(game.view.room?.round?.myAnswers).toEqual(withBand('Band A'));
    await game.client.changeAnswer(ROUND, 'artist', 'Band B');
    expect(game.view).toMatchObject({ pendingAnswers: withBand('Band B'), answerStatus: 'pending' });
    ready = true;
    loaded.resolve(reply({ ...current(), revision: 8 }));
    await tick();
    const edits = calls.filter(call => call.body.action === 'guess');
    expect(edits[1].body).toMatchObject({ changeId: edits[0].body.changeId, expectedAnswerRevision: 7 });
    expect(game.view).toMatchObject({ pendingAnswers: null, answerStatus: 'saved', room: { round: { myAnswers: withBand('Band B') } } });
  });

  it('recognizes a new save of the same value in another window, even after missing an intermediate change', async () => {
    let revision = 6;
    let savedAt = 6;
    const status = () => {
      const room = playing(revision, 'Band A');
      Object.assign(room.round!, { myAnswerRevision: savedAt, savedInAnotherWindow: true });
      return reply(room);
    };
    const { game } = await startRound(() => { throw new TypeError('Offline'); }, status);
    await game.client.changeAnswer(ROUND, 'artist', 'Lokale Band');
    revision++; // Another seat edits. Ben’s confirmed answer is unchanged.
    await tick(500);
    expect(game.view).toMatchObject({ pendingAnswers: withBand('Lokale Band'), answerStatus: 'interrupted' });
    game.context.setState('suspended');
    revision += 2; // Ben entered Band B, then Band A in the second tab before the next poll.
    savedAt = revision;
    await game.client.enableAudio();
    await tick(500);
    expect(game.view).toMatchObject({ canGuess: true, pendingAnswers: null, answerStatus: 'saved',
      room: { round: { myAnswers: withBand('Band A') } } });
  });

  it('keeps an interrupted edit when a poll first confirms an earlier save from this window', async () => {
    const first = deferred<Response>();
    let status = () => reply(playing(6, 'Band A'));
    const { game } = await startRound(({ artist }) => {
      if (artist === 'Band B') return first.promise;
      throw new TypeError('Offline');
    }, () => status());
    const change = game.client.changeAnswer(ROUND, 'artist', 'Band B');
    await game.client.changeAnswer(ROUND, 'artist', 'Band C');
    status = () => reply(playing(7, 'Band B'));
    await tick(500);
    first.resolve(reply(playing(7, 'Band B'), 'saved'));
    await change;
    expect(game.view).toMatchObject({
      answerStatus: 'interrupted', pendingAnswers: withBand('Band C'), room: { round: { myAnswers: withBand('Band B') } },
    });
  });

  it('advances only once and keeps the next countdown when the previous save arrives late', async () => {
    let current = playing(6, 'Band A');
    const save = deferred<Response>();
    const calls = serve(({ url, body }) => {
      if (body.action === 'guess') return save.promise;
      if (body.action === 'advance') {
        const year = ['1998', '1999', '2000', '2001'].map(label => ({ id: `y${label}`, label }));
        current = {
          ...current, phase: 'preload', revision: 9,
          round: { ...state('preload', 9).round!, id: 'round2', number: 2, options: { year } },
        };
      }
      if (body.action === 'clipLoaded' && body.roundId === 'round2') {
        current = {
          ...current, phase: 'countdown', revision: 10,
          round: { ...current.round!, startAt: serverNow() + 3_500, answerEndsAt: serverNow() + 18_500 },
        };
      }
      if (url === 'api/status.php' || body.action) return reply({ ...current, serverTime: serverNow() });
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    await game.client.enableAudio();
    await tick(14_999);
    const change = game.client.changeAnswer(ROUND, 'artist', 'Band B');
    const accepted = reply(playing(7, 'Band B'), 'saved');
    await tick(1);
    current = playing(8, 'Band B');
    current.phase = 'reveal';
    current.players[0].score = 1;
    current.round!.advanceAt = serverNow() + 5_000;
    current.round!.reveal = {
      winnerId: 'p1', winnerNickname: 'Ada', points: 1, title: 'Nachtbus', artist: 'Neonhafen', releaseYear: 2014,
    };
    game.client.wake();
    await tick(5_000);
    await Promise.all([game.client.advance(), game.client.advance()]);
    await tick();
    expect(calls.filter(call => call.body.action === 'advance')).toHaveLength(1);
    expect(game.view.room).toMatchObject({ phase: 'countdown', round: { id: 'round2', startAt: EPOCH + 23_500 } });
    save.resolve(accepted);
    await change;
    expect(game.view).toMatchObject({
      room: { phase: 'countdown', round: current.round, players: [{ score: 1 }] }, pendingAnswers: null,
    });
  });

  it('never reports a rejected change as saved when a previous confirmation arrives', async () => {
    const first = deferred<Response>();
    const rejected = Response.json({ error: {
      code: 'window_not_ready', message: 'Clip fehlt.',
    } }, { status: 409 });
    const { game } = await startRound(({ artist }) => artist === 'Band B' ? first.promise : rejected);
    const change = game.client.changeAnswer(ROUND, 'artist', 'Band B');
    await tick();
    const accepted = reply(playing(7, 'Band B'), 'saved');
    await game.client.changeAnswer(ROUND, 'artist', 'Band C');
    first.resolve(accepted);
    await change;
    expect(game.view).toMatchObject({
      connectionIssue: false, answerStatus: 'rejected', pendingAnswers: withBand('Band C'), guessFeedback: null,
      room: { round: { myAnswers: withBand('Band B') } },
    });
  });

  it('recovers a lost confirmation from the personal status and ignores a superseded reply', async () => {
    const first = deferred<Response>();
    let current = () => reply(playing(6, 'Band A'));
    const { game, calls } = await startRound(({ artist }) => {
      if (artist === 'Band B') return first.promise;
      current = () => Response.json({ state: playing(8, 'Band C'), pendingChangeAccepted: true });
      throw new TypeError('Lost reply');
    }, () => current());
    const change = game.client.changeAnswer(ROUND, 'artist', 'Band B');
    await tick();
    const older = reply(playing(7, 'Band B'), 'saved');
    await game.client.changeAnswer(ROUND, 'artist', 'Band C');
    expect(game.view.answerStatus).toBe('interrupted');

    await tick(500);
    const edits = calls.filter(call => call.body.action === 'guess');
    expect(calls.filter(call => call.url === 'api/status.php').at(-1)?.body)
      .toMatchObject({ roundId: ROUND, pendingChangeId: edits[1].body.changeId });
    expect(game.view.answerStatus).toBe('saved');
    first.resolve(older);
    await change;
    expect(game.view).toMatchObject({
      answerStatus: 'saved', pendingAnswers: null, room: { round: { myAnswers: withBand('Band C') } },
    });
  });

  it('trusts a fresh confirmation after an interruption even if the original request then fails', async () => {
    const save = deferred<Response>();
    let status = () => reply(playing(6, 'Band A'));
    const { game } = await startRound(() => save.promise, () => status());
    const change = game.client.changeAnswer(ROUND, 'artist', 'Band B');
    status = () => { throw new TypeError('Offline'); };
    await tick(500);
    expect(game.view).toMatchObject({ answerStatus: 'interrupted', pendingAnswers: withBand('Band B') });

    status = () => Response.json({ state: playing(7, 'Band B'), pendingChangeAccepted: true });
    game.client.wake();
    await tick();
    expect(game.view).toMatchObject({ answerStatus: 'saved', pendingAnswers: null, guessing: false });
    save.resolve(new Response(null, { status: 504 }));
    await change;
    expect(game.view).toMatchObject({ answerStatus: 'saved', connectionIssue: false, error: null });
  });

  it.each(['direct', 'poll'])('does not confirm a third text edit when the first A arrives by %s before B', async delivery => {
    const first = deferred<Response>();
    const second = deferred<Response>();
    const replies = [first.promise, second.promise, new Response(null, { status: 504 })];
    let current = () => playing(6, 'Vorige Band');
    const { game } = await startRound(() => replies.shift()!, () => reply(current()));
    const original = game.client.changeAnswer(ROUND, 'artist', 'Band A');
    const correction = game.client.changeAnswer(ROUND, 'artist', 'Band B');
    await game.client.changeAnswer(ROUND, 'artist', 'Band A');
    current = () => playing(7, 'Band A');
    if (delivery === 'poll') {
      await tick(500);
      expect(game.view).toMatchObject({ answerStatus: 'interrupted', pendingAnswers: withBand('Band A') });
    }
    first.resolve(reply(current(), 'saved'));
    await original;
    expect(game.view.answerStatus).toBe('interrupted');
    await tick(500); // A poll still shows the first saved text.
    expect(game.view.answerStatus).toBe('interrupted');
    second.resolve(reply(playing(8, 'Band B'), 'saved'));
    await correction;
    expect(game.view).toMatchObject({
      answerStatus: 'interrupted', pendingAnswers: withBand('Band A'), room: { round: { myAnswers: withBand('Band B') } },
    });
  });
});

describe('guesses when local audio starts 200 ms early', () => {
  const startAt = EPOCH + 1_600;
  const inputRound = () => serverNow() < startAt ? state('countdown', 5, startAt) : state('playing', 6, startAt);

  function selection(saved: Answers | null = null) {
    return yearSelection(inputRound(), saved);
  }

  function mixed(saved: Answers | null = null) {
    return mixedYearSelection(inputRound(), saved);
  }

  async function listen(read: () => RoomState | Promise<RoomState>, submit: (answers: Answers) => Response | Promise<Response>) {
    const attempts: { at: number; roundId: unknown; answers: Answers }[] = [];
    const calls = serve(({ url, body }) => {
      // A 400 ms outbound trip and instant return put the midpoint estimate 200 ms ahead.
      if (url === 'api/status.php' || body.action === 'clipLoaded' || body.action === 'audio') {
        return new Promise<Response>(resolve => setTimeout(async () => resolve(reply(await read())), 400));
      }
      if (body.action === 'guess') {
        const answers = body.answers as Answers;
        attempts.push({ at: serverNow() - startAt, roundId: body.roundId, answers });
        return submit(answers);
      }
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick(400);
    await game.client.enableAudio();
    await tick(999);
    expect(game.view.canGuess).toBe(false);
    await tick(1);
    expect(game.view.canGuess).toBe(true);
    return { game, attempts, calls };
  }

  it('reuses the choice ID for an early retry and issues new IDs for clearing and reentering text', async () => {
    let revision = 6;
    let saved: Answers | null = null;
    const read = () => mixed(saved);
    const { game, calls } = await listen(read, answers => {
      if (serverNow() < startAt) return reply(read(), 'closed');
      saved = answers;
      return reply({ ...read(), revision: ++revision }, 'saved');
    });
    const early = game.client.changeAnswer(ROUND, 'year', 'y0');
    await game.client.changeAnswer(ROUND, 'year', 'y2'); // Locked even before React re-renders.
    await tick(200);
    await early;
    await game.client.changeAnswer(ROUND, 'year', '');
    await game.client.changeAnswer(ROUND, 'artist', 'Band A');
    await game.client.changeAnswer(ROUND, 'artist', '');
    await game.client.changeAnswer(ROUND, 'artist', 'Band A');

    const edits = calls.filter(call => call.body.action === 'guess').map(call => call.body);
    expect(edits.map(edit => edit.answers)).toEqual([
      { year: 'y0' }, { year: 'y0' }, { year: 'y0', artist: 'Band A' }, { year: 'y0' }, { year: 'y0', artist: 'Band A' },
    ]);
    const ids = edits.map(edit => edit.changeId);
    expect(ids).toEqual(Array(5).fill(expect.any(String)));
    expect(ids[0]).toBe(ids[1]);
    expect(new Set(ids).size).toBe(4);
  });

  async function interruptedStart(mode: string, loseRejection: boolean) {
    const timed = mode === 'timed';
    const answer = timed ? { year: 'y0' } : { title: 'Title', artist: 'Wrong' };
    let saved: Answers | null = null;
    const read = () => {
      if (!timed) return inputRound();
      return saved ? { ...selection(saved), revision: 7 } : selection();
    };
    const round = await listen(read, answers => {
      if (serverNow() < startAt) {
        if (loseRejection) throw new TypeError('Lost countdown reply');
        return reply(read(), 'closed');
      }
      saved = answers;
      return reply(read(), timed ? 'saved' : 'wrong');
    });
    const submit = () => timed ? round.game.client.changeAnswer(ROUND, 'year', 'y0') : round.game.client.guess(answer);
    return { ...round, timed, answer, submit };
  }

  it.each(['input', 'timed'])('recovers the early %s guess when the countdown rejection is lost', async mode => {
    const { game, attempts, calls, timed, answer, submit } = await interruptedStart(mode, true);
    await submit();
    expect(game.view.connectionIssue).toBe(true);
    if (timed) expect(game.view).toMatchObject({ pendingAnswers: answer, answerStatus: 'interrupted' });
    await tick(1_500);
    expect(attempts).toMatchObject([{ at: -200, answers: answer }, { answers: answer }]);
    expect(attempts[1].at).toBeGreaterThanOrEqual(0);
    const edits = calls.filter(call => call.body.action === 'guess').map(call => call.body);
    expect(edits[1]).toMatchObject({ changeId: edits[0].changeId, audioEnabled: true,
      ...(timed ? { choiceOnly: true } : { expectedAnswerRevision: 0 }) });
    expect(game.view).toMatchObject({ connectionIssue: false, pendingAnswers: null, guessing: false,
      answerStatus: timed ? 'saved' : null, guessFeedback: timed ? null : 'Noch nicht richtig.' });
  });

  it('keeps a timed choice visible and resends it once at the official start during a slow poll', async () => {
    let saved: Answers | null = null;
    const { game, attempts } = await listen(() => selection(saved), answers => {
      if (serverNow() < startAt) return reply(selection(), 'closed');
      saved = answers;
      return reply(selection(saved), 'saved');
    });

    const answer = { year: 'y0' };
    const submitted = game.client.changeAnswer(ROUND, 'year', 'y0');
    await tick(199);
    expect(game.view.pendingAnswers).toEqual(answer);
    expect(game.view.room?.round?.myAnswers).toBeNull();
    await tick(1);
    expect(game.view.room?.round?.myAnswers).toEqual(answer);
    await submitted;
    await tick(1_000);
    expect(attempts).toEqual([
      { at: -200, roundId: ROUND, answers: answer },
      { at: 0, roundId: ROUND, answers: answer },
    ]);
    expect(game.view.pendingAnswers).toBeNull();
    expect(game.context.sources).toHaveLength(1);
  });

  it.each(['input', 'timed'])('keeps a queued %s guess through suspension at the official start', async mode => {
    const { game, attempts, calls, timed, answer, submit } = await interruptedStart(mode, false);
    void submit();
    await tick(100);
    game.context.setState('suspended');
    await tick(500);
    expect(attempts).toHaveLength(1);
    expect(game.view.canGuess).toBe(false);
    if (timed) expect(game.view.pendingAnswers).toEqual(answer);
    await game.client.enableAudio();
    await tick(1_500);
    expect(attempts).toMatchObject([{ at: -200, answers: answer }, { answers: answer }]);
    const edits = calls.filter(call => call.body.action === 'guess').map(call => call.body);
    expect(edits[1]).toMatchObject({ changeId: edits[0].changeId, audioEnabled: true,
      ...(timed ? { choiceOnly: true } : { expectedAnswerRevision: 0 }) });
    expect(edits[1].audioSequence).toBeGreaterThan(edits[0].audioSequence as number);
    expect(game.view).toMatchObject({ pendingAnswers: null, canGuess: true,
      answerStatus: timed ? 'saved' : null, guessFeedback: timed ? null : 'Noch nicht richtig.' });
  });

  it.each([
    { edit: 'corrected', latest: 'Band C', expected: [{ artist: 'Band C' }] },
    { edit: 'cleared', latest: '', expected: [] },
  ])('drops scheduled and delayed retries when a timed text answer is $edit', async ({ latest, expected }) => {
    const saved: Answers[] = [];
    const delayed = deferred<Response>();
    const current = () => mixed(saved.at(-1));
    const { game } = await listen(current, answers => {
      if (serverNow() < startAt) return answers.artist === 'Band B' ? delayed.promise : reply(current(), 'closed');
      saved.push(answers);
      return reply(current(), 'saved');
    });

    void game.client.changeAnswer(ROUND, 'artist', 'Band A');
    await tick(40);
    const rejection = reply(current(), 'closed');
    void game.client.changeAnswer(ROUND, 'artist', 'Band B');
    await tick(40);
    void game.client.changeAnswer(ROUND, 'artist', latest);
    await tick(120);
    delayed.resolve(rejection);
    await tick(1_000);
    expect(saved).toEqual(expected);
    expect(game.view.room?.round?.myAnswers).toEqual(expected[0] ?? null);
    expect(game.view.pendingAnswers).toBeNull();
  });

  it('preserves a newer answer confirmed for the same seat while a countdown rejection is in flight', async () => {
    const delayed = deferred<Response>();
    const newer = { year: 'y1' };
    const { game, attempts } = await listen(() => selection(serverNow() < startAt ? null : newer), answers =>
      serverNow() < startAt ? delayed.promise : reply(selection(answers), 'saved'));

    const rejection = reply(selection(), 'closed');
    const early = { year: 'y0' };
    void game.client.changeAnswer(ROUND, 'year', early.year);
    await tick(500);
    expect(game.view.room?.round?.myAnswers).toEqual(newer);
    delayed.resolve(rejection);
    await tick(500);
    expect(game.view.pendingAnswers).toBeNull();
    expect(attempts).toMatchObject([{ answers: early }]);
  });

  it('conditions an early text retry on the seat still having no draft when no newer poll has arrived', async () => {
    const delayed = deferred<Response>();
    const poll = deferred<RoomState>();
    const newer = { artist: 'Andere Band' };
    const { game, calls } = await listen(() => serverNow() < startAt ? mixed() : poll.promise, () =>
      serverNow() < startAt ? delayed.promise : Response.json({ state: mixed(newer), guess: 'superseded' }));
    const rejection = reply(mixed(), 'closed');
    void game.client.changeAnswer(ROUND, 'artist', 'Band A');
    await tick(300);
    expect(game.view.room?.round?.myAnswers).toBeNull();
    delayed.resolve(rejection);
    await tick(250);
    poll.resolve(mixed(newer));
    const edits = calls.filter(call => call.body.action === 'guess').map(call => call.body);
    expect(edits).toHaveLength(2);
    expect(edits[0].expectedAnswerRevision).toBeUndefined();
    expect(edits[1]).toMatchObject({ changeId: edits[0].changeId, expectedAnswerRevision: 0 });
    expect(game.view).toMatchObject({ room: { round: { myAnswers: newer } }, pendingAnswers: null, answerStatus: 'saved' });
  });

  it('keeps a lost third text edit distinct from the first A in the first playing poll', async () => {
    const first = deferred<Response>();
    const correction = deferred<Response>();
    const responses = [first.promise, correction.promise, new Response(null, { status: 504 })];
    const saved = { artist: 'Band A' };
    const { game } = await listen(() => serverNow() < startAt ? mixed() : { ...mixed(saved), revision: 7 },
      () => responses.shift()!);
    await tick(225); // All three edits are sent after the official start while the client still sees countdown.
    expect(game.view.room?.phase).toBe('countdown');
    const firstAccepted = reply({ ...mixed(saved), revision: 7 }, 'saved');
    void game.client.changeAnswer(ROUND, 'artist', 'Band A');
    void game.client.changeAnswer(ROUND, 'artist', 'Band B');
    await game.client.changeAnswer(ROUND, 'artist', 'Band A');
    await tick(1_000);
    expect(game.view).toMatchObject({ pendingAnswers: saved, answerStatus: 'interrupted', room: { phase: 'playing' } });
    first.resolve(firstAccepted);
    correction.resolve(reply({ ...mixed({ artist: 'Band B' }), revision: 8 }, 'saved'));
    await tick();
    expect(game.view).toMatchObject({ pendingAnswers: saved, answerStatus: 'interrupted',
      room: { round: { myAnswers: { artist: 'Band B' } } } });
  });

  it('does not send a queued choice if the tab resumes after the answer deadline', async () => {
    const { game, attempts } = await listen(selection, () =>
      reply(serverNow() < startAt ? selection() : state('reveal', 7, startAt), 'closed'));
    void game.client.changeAnswer(ROUND, 'year', 'y0');
    await tick();

    // The monotonic clock advances while the tab cannot run timers or poll for a result.
    const now = performance.now.bind(performance);
    const resumed = vi.spyOn(performance, 'now').mockImplementation(() => now() + 15_000);
    try {
      await tick(200);
      expect(attempts).toMatchObject([{ at: -200 }]);
      expect(game.view.canGuess).toBe(false);
    } finally {
      resumed.mockRestore();
    }
  });

  it.each([
    { latency: 0, retryAt: 0 },
    { latency: 600, retryAt: 400 }, // A poll has already confirmed play when the rejection arrives.
  ])('retries an explicit entry once when the countdown rejection takes $latency ms', async ({ latency, retryAt }) => {
    const { game, attempts } = await listen(inputRound, () => {
      if (serverNow() >= startAt) return reply(inputRound(), 'wrong');
      const rejection = reply(inputRound(), 'closed');
      return new Promise<Response>(resolve => setTimeout(() => resolve(rejection), latency));
    });

    const entry = { title: 'Title', artist: 'Wrong' };
    void game.client.guess(entry);
    await tick(199);
    expect(game.view).toMatchObject({ guessing: true, guessFeedback: null });
    void game.client.guess(entry); // A second click while pending must not add another attempt.
    await tick(1_000);
    expect(game.view).toMatchObject({ guessing: false, guessFeedback: 'Noch nicht richtig.' });
    expect(attempts).toMatchObject([{ at: -200, answers: entry }, { at: retryAt, answers: entry }]);
  });

  it('lets an edit withdraw a submitted entry before or after the early rejection without submitting the draft', async () => {
    const first = { title: 'First', artist: 'Artist' };
    const second = { title: 'Second', artist: 'Artist' };
    const delayed = deferred<Response>();
    const { game, attempts } = await listen(inputRound, answers => {
      if (answers.title === first.title) return delayed.promise;
      return reply(inputRound(), serverNow() < startAt ? 'closed' : 'wrong');
    });

    const rejection = reply(inputRound(), 'closed');
    void game.client.guess(first);
    await tick(50);
    game.client.entryEdited();
    expect(game.view.guessing).toBe(false);
    void game.client.guess(second);
    await tick(50);
    delayed.resolve(rejection);
    await tick();
    expect(game.view).toMatchObject({ guessing: true, guessFeedback: null });
    game.client.entryEdited();
    await tick(1_000);
    expect(attempts).toMatchObject([{ answers: first }, { answers: second }]);
    expect(game.view).toMatchObject({ canGuess: true, guessing: false, guessFeedback: null });
  });

  it.each([500, 6_200])('drops an early entry rejected after the reveal or round change (%i ms later)', async wait => {
    const delayed = deferred<Response>();
    const current = () => {
      if (serverNow() < startAt) return state('countdown', 5, startAt);
      if (serverNow() < startAt + 5_000) return state('reveal', 7, startAt);
      const next = state('countdown', 9, startAt + 9_000);
      Object.assign(next.round!, { id: 'round2', number: 2 });
      return next;
    };
    const { game, attempts } = await listen(current, () => delayed.promise);
    const rejection = reply(current(), 'closed');
    void game.client.guess({ title: 'Title', artist: 'Artist' });
    await tick(wait);
    expect(game.view.room).toMatchObject(wait === 500 ? { phase: 'reveal' } : { round: { id: 'round2' } });
    delayed.resolve(rejection);
    await tick(500);
    expect(attempts).toMatchObject([{ roundId: ROUND }]);
    expect(game.view.guessFeedback).toBeNull();
  });
});

describe('room and session lifecycle', () => {
  it('resumes the shared finale timer on reload and waits for a manual rematch', async () => {
    const finale = state('finale', 8);
    const calls = serve(({ url, body }) => {
      if (url === 'api/status.php') return reply({ ...finale, serverTime: serverNow() });
      if (body.action === 'rematch') return reply(state('lobby', 9));
    });
    await tick(4_000);
    const host = makeClient();
    host.client.followInvite(ROOM);
    await tick();
    expect(host.view.advanceSeconds).toBe(6);
    await tick(5_999);
    expect(host.view.advanceSeconds).toBe(1);
    await host.client.rematch();
    await tick(1);
    expect(host.view).toMatchObject({ room: { phase: 'finale' }, advanceSeconds: 0 });
    expect(calls.some(call => call.body.action === 'rematch')).toBe(false);
    await host.client.rematch();
    expect(host.view).toMatchObject({ room: { phase: 'lobby' }, advanceSeconds: null });
  });

  it.each(['lobby', 'preload', 'countdown', 'playing', 'reveal', 'finale'] as const)(
    'measures the interval between status request starts during %s', async phase => {
      const starts: number[] = [];
      const startAt = phase === 'countdown' ? EPOCH + 3_500 : phase === 'playing' ? EPOCH : null;
      serve(({ url, body }) => {
        if (body.action === 'clipLoaded') return reply(state(phase, 1, startAt));
        if (url !== 'api/status.php') return;
        starts.push(performance.now());
        return new Promise<Response>(resolve => setTimeout(() => resolve(reply(state(phase, 1, startAt))), 150));
      });
      makeClient().client.followInvite(ROOM);
      await tick(3_000);

      expect(starts.length).toBeGreaterThan(1);
      for (let i = 1; i < starts.length; i++) {
        const interval = starts[i] - starts[i - 1];
        if (phase === 'playing') {
          expect(interval).toBeGreaterThanOrEqual(300);
          expect(interval).toBeLessThanOrEqual(500);
        } else {
          expect(interval).toBeGreaterThan(500);
        }
      }
    },
  );

  it('initializes an invite before authentication with no playable state', () => {
    expect(initialSongGuessrView(inviteFromSearch('?raum=%20abc123%20'))).toEqual({
      inviteCode: ROOM, sessionReady: false, demo: false, room: null, error: null, connectionIssue: false,
      audioIssue: null, audioEnabled: false, windowClipStatus: 'waiting', volume: 0.75, canGuess: false, countdownSeconds: null,
      lobbySecondsLeft: null, answerSecondsLeft: null, pendingAnswers: null, answerStatus: null, advanceSeconds: null,
      guessFeedback: null, busy: false, guessing: false,
    });
  });

  it('refreshes CSRF once and retains an invite when the session is not a room member', async () => {
    let sessions = 0;
    const calls = serve(call => {
      if (call.url === 'api/session.php') return Response.json({ csrf: `token-${++sessions}`, demo: true });
      if (call.url === 'api/status.php') {
        return Response.json({ error: {
          code: sessions === 1 ? 'csrf_invalid' : 'not_member', message: 'Nicht zugelassen.',
        } }, { status: 403 });
      }
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick();
    expect(calls.map(call => call.url)).toEqual(['api/session.php', 'api/status.php', 'api/session.php', 'api/status.php']);
    expect(calls.filter(call => call.init.method === 'POST').map(call => new Headers(call.init.headers).get('X-CSRF-Token')))
      .toEqual(['token-1', 'token-2']);
    expect(game.view).toMatchObject({ inviteCode: ROOM, sessionReady: true, demo: true, error: null, room: null });
  });

  it('times out a status request, shows the connection issue, and recovers on a later serial poll', async () => {
    let polls = 0;
    serve(call => {
      if (call.url !== 'api/status.php') return;
      if (++polls > 1) return reply(state('lobby', 1));
      return new Promise<Response>((_, reject) => {
        call.init.signal!.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')), { once: true });
      });
    });
    const game = makeClient();
    game.client.followInvite(ROOM);
    await tick(3_999);
    expect(game.view.connectionIssue).toBe(false);
    expect(polls).toBe(1);
    await tick(1);
    expect(game.view.connectionIssue).toBe(true);
    await tick(1_400);
    expect(game.view).toMatchObject({ connectionIssue: false, room: { code: ROOM } });
  });

  it('aborts superseded entry requests and only stores the most recent room code', async () => {
    const creating = deferred<Response>();
    const target = 'NEW456';
    const calls = serve(call => {
      if (call.body.action === 'create') return creating.promise;
      if (call.body.action === 'join') return reply({ ...state('lobby', 1), code: target });
    });
    const game = makeClient();
    const old = game.client.create('Host');
    await tick();
    expect(calls.find(call => call.body.action === 'create')?.body).toEqual({
      action: 'create', nickname: 'Host', windowId: expect.any(String), windowVersion: 1,
    });
    await game.client.join('Guest', ' new456 ');
    expect(calls.find(call => call.body.action === 'create')?.init.signal?.aborted).toBe(true);
    creating.resolve(reply(state('lobby', 999)));
    await old;
    expect(game.storeInvite).toHaveBeenCalledExactlyOnceWith(target);
    expect(game.view).toMatchObject({ inviteCode: target, room: { code: target }, error: null, busy: false });
  });
});
