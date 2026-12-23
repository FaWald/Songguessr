import type { Answers, AnswerSeconds, Category, ClipStatus, Phase, RoomResponse, RoomState, Rules } from './protocol';
import { SongGuessrApi, RequestError, isRequestConnectionIssue } from './songGuessrApi';
import type { Action, MemberAction, Timed, WindowAudio } from './songGuessrApi';
import { AudioUnavailable, SongGuessrAudio } from './songGuessrAudio';
import { countdownSeconds, ServerClock } from './songGuessrClock';

const PLAY_POLL_MS = 375;
const PREPARATION_POLL_MS = 750;
const IDLE_POLL_MS = 1_400;

type SaveFailure = 'interrupted' | 'rejected';

export interface SongGuessrView {
  inviteCode: string;
  sessionReady: boolean;
  demo: boolean;
  room: RoomState | null;
  error: string | null;
  connectionIssue: boolean;
  audioIssue: string | null;
  audioEnabled: boolean;
  windowClipStatus: ClipStatus;
  volume: number;
  canGuess: boolean;
  lobbySecondsLeft: number | null;
  countdownSeconds: number | null;
  answerSecondsLeft: number | null;
  pendingAnswers: Answers | null;
  answerStatus: 'pending' | 'saved' | SaveFailure | null;
  advanceSeconds: number | null;
  guessFeedback: string | null;
  busy: boolean;
  guessing: boolean;
}

export function initialSongGuessrView(inviteCode = ''): SongGuessrView {
  return {
    inviteCode, sessionReady: false, demo: false, room: null, error: null, connectionIssue: false,
    audioIssue: null, audioEnabled: false, windowClipStatus: 'waiting', volume: 0.75, canGuess: false, countdownSeconds: null,
    lobbySecondsLeft: null, answerSecondsLeft: null, pendingAnswers: null, answerStatus: null, advanceSeconds: null,
    guessFeedback: null, busy: false, guessing: false,
  };
}

const normalizeCode = (code: string) => code.trim().toUpperCase();
export const inviteFromSearch = (search: string) =>
  normalizeCode(new URLSearchParams(search).get('raum') ?? '');

const sameAnswers = (a: Answers, b: Answers) =>
  a.title === b.title && a.artist === b.artist && a.year === b.year;

function clipRound(room: RoomState | null) {
  if (!room?.round || room.round.reveal !== null) return null;
  return room.phase === 'preload' || room.phase === 'countdown' || room.phase === 'playing'
    ? room.round : null;
}

function playbackRound(room: RoomState | null) {
  if (room?.phase !== 'countdown' && room?.phase !== 'playing') return null;
  const round = clipRound(room);
  return round && round.startAt !== null
    ? { id: round.id, startAt: round.startAt, answerEndsAt: round.answerEndsAt } : null;
}

type Timer = ReturnType<typeof setTimeout>;
type PendingGuess = {
  roundId: string;
  changeId: string;
  answers: Answers;
  earlyEntry: boolean;
  sequence: number;
  failure?: SaveFailure;
  sawOtherSave?: boolean;
};
type Scope = {
  code: string;
  abort: AbortController;
  clock: ServerClock;
  roomReceivedAt?: number;
  pollTimer?: Timer;
  pollDue: number;
  polling: boolean;
  lastSuccess: number;
  lastHealth: number;
  resumeAfterSequence?: number;
};
type Clip = {
  scope: Scope;
  roundId: string;
  abort: AbortController;
  result: AudioBuffer | false | null;
  issue: string | null;
  report: 'none' | 'pending' | 'done' | 'retry' | 'failed';
  reportAudio?: WindowAudio;
};

const messageOf = (error: unknown) =>
  error instanceof RequestError ? error.message : 'Die Anfrage ist fehlgeschlagen.';
const isMembershipError = (error: unknown): error is RequestError =>
  error instanceof RequestError && (error.code === 'not_member' || error.code === 'room_not_found');

export class SongGuessrClient {
  private readonly life = new AbortController();
  private readonly api: SongGuessrApi;
  private readonly audio: SongGuessrAudio;
  private view: SongGuessrView;
  private scope: Scope | null = null;
  private clip: Clip | null = null;
  private entry: AbortController | null = null;
  private command: object | null = null;
  private pendingGuess: PendingGuess | null = null;
  private sequence = 0;
  private audioSequence = 0;
  private booting = false;
  private bootTimer?: Timer;
  private playbackTimer?: Timer;
  private showAudioHint = false;
  private playbackIssue: string | null = null;

  constructor(
    inviteCode: string,
    private readonly onChange: (view: SongGuessrView) => void,
    private readonly storeInvite: (code: string) => void,
    private readonly now = () => performance.now(),
    makeContext?: () => AudioContext,
  ) {
    this.view = initialSongGuessrView(inviteCode);
    this.audio = new SongGuessrAudio(this.view.volume, () => this.updatePlayback(), makeContext);
    this.api = new SongGuessrApi(this.life.signal, session => {
      this.publish({ sessionReady: true, demo: session.demo });
    }, now);
  }

  followInvite(code: string): void {
    if (this.life.signal.aborted) return;
    if (this.scope?.code === code && !this.entry) {
      this.wake();
      return;
    }
    this.entry?.abort();
    this.entry = null;
    this.clearScope();
    this.updatePlayback({
      inviteCode: code, room: null, error: null, connectionIssue: false,
      busy: false, guessFeedback: null,
    });
    if (code) this.queuePoll(this.openScope(code), 0);
    else this.bootstrap();
  }

  wake(): void {
    if (this.scope) this.queuePoll(this.scope, 0);
    else this.bootstrap();
    this.updatePlayback();
  }

  dispose(): void {
    this.life.abort();
    this.entry?.abort();
    this.entry = null;
    clearTimeout(this.bootTimer);
    this.clearScope();
    this.audio.dispose();
  }

  setVolume(volume: number): void {
    if (!Number.isFinite(volume) || this.life.signal.aborted) return;
    const value = Math.max(0, Math.min(1, volume));
    this.audio.setVolume(value);
    this.publish({ volume: value });
  }

  async enableAudio(): Promise<boolean> {
    const scope = this.scope;
    const entry = this.entry;
    const enabled = await this.unlockAudio(
      () => this.scope === scope && this.entry === entry,
      () => !this.view.room || this.view.room.phase === 'lobby',
    );
    if (enabled && scope && this.scope === scope) void this.reportAudio(scope);
    return enabled;
  }

  toggleReady(): Promise<void> {
    return this.memberCommand('lobby', async (room, current) => {
      const me = room.players.find(player => player.id === room.me);
      if (!me) return null;
      if (!me.consented && !await this.unlockAudio(current, () => true)) return null;
      return { action: 'ready', ready: !me.consented, revision: room.revision, ...this.windowAudio() };
    });
  }

  create(nickname: string): Promise<void> {
    return this.enter({ action: 'create', nickname });
  }

  join(nickname: string, code: string): Promise<void> {
    return this.enter({ action: 'join', nickname, room: normalizeCode(code) });
  }

  updateRules(rules: Rules, answerSeconds?: AnswerSeconds): Promise<void> {
    return this.memberCommand('lobby', () => ({ action: 'rules', rules, answerSeconds }));
  }

  retryCatalog(): Promise<void> {
    return this.memberCommand('lobby', room => room.catalogBlocked ? { action: 'retryCatalog' } : null);
  }

  removePlayer(playerId: string, confirmedOfflineAt: number): Promise<void> {
    return this.memberCommand('lobby', () => ({ action: 'removePlayer', playerId, confirmedOfflineAt }));
  }

  startCountdown(): Promise<void> {
    return this.memberCommand('preload', room => room.round
      ? { action: 'startCountdown', roundId: room.round.id, ...this.windowAudio() } : null);
  }

  replaceClip(): Promise<void> {
    return this.memberCommand('preload', room => room.round ? { action: 'replace', roundId: room.round.id } : null);
  }

  advance(): Promise<void> {
    if (this.view.advanceSeconds !== 0) return Promise.resolve();
    return this.memberCommand('reveal', room => room.round ? { action: 'advance', roundId: room.round.id } : null);
  }

  finishEarly(): Promise<void> {
    const { room } = this.view;
    if (room?.round?.earlyFinishAt == null || room.round.earlyFinishTarget == null
      || room.serverTime < room.round.earlyFinishAt) return Promise.resolve();
    const { id: roundId, earlyFinishAt, earlyFinishTarget } = room.round;
    return this.memberCommand(room.phase, () => ({
      action: 'finishEarly', roundId, earlyFinishAt, earlyFinishTarget, ...this.windowAudio(),
    }));
  }

  rematch(): Promise<void> {
    if (this.view.advanceSeconds !== 0) return Promise.resolve();
    return this.memberCommand('finale', room => room.rematchAt === null ? null
      : { action: 'rematch', rematchAt: room.rematchAt });
  }

  retryClip(): Promise<void> {
    const clip = this.clip;
    if (!clip || clip.result === null || clip.report === 'pending') return Promise.resolve();
    return this.runCommand(clip.scope, async () => {
      if (clip.result === false) {
        this.clearClip();
        const retry = this.newClip(clip.scope, clip.roundId);
        this.updatePlayback();
        await this.loadClip(retry);
      } else if (clip.report !== 'done') {
        await this.reportClip(clip);
      } else if (this.playbackIssue) {
        this.playbackIssue = null;
        this.updatePlayback();
      }
    });
  }

  changeAnswer(roundId: string, category: Category, value: string): Promise<void> {
    const round = this.view.room?.round;
    if (round?.id !== roundId || round.answerEndsAt === null) return Promise.resolve();
    // A second edit can arrive before React renders the first pending answer.
    const next = { ...(this.view.pendingAnswers ?? round.myAnswers) };
    if (value) next[category] = value;
    else delete next[category];
    return this.guess(next);
  }

  entryEdited(): void {
    if (!this.pendingGuess?.earlyEntry) return;
    this.pendingGuess = null;
    this.updatePlayback();
  }

  async guess(answers: Answers): Promise<void> {
    const scope = this.scope;
    const round = playbackRound(this.view.room);
    if (round?.answerEndsAt != null) this.updatePlayback();
    if (!scope || !round || !this.audio.isPlaying(round.id)) return;
    // Timed changes are sent immediately, even while a previous save is in flight.
    if (this.pendingGuess && round.answerEndsAt === null) return;
    const earlyEntry = round.answerEndsAt === null && this.view.room?.phase === 'countdown';
    const sequence = ++this.sequence;
    const ticket: PendingGuess = { roundId: round.id, answers, earlyEntry, sequence, changeId: String(sequence) };
    this.pendingGuess = ticket;
    this.updatePlayback({ error: null, guessFeedback: null });
    // The first edit may overtake a poll sent before audio was enabled. Keep its ID across retries.
    const submit = (onlyIfUnanswered?: true) => this.api.action({
      action: 'guess', room: scope.code, roundId: round.id, answers, changeId: ticket.changeId,
      onlyIfUnanswered, ...this.windowAudio(),
    }, scope.abort.signal);
    try {
      let reply = await submit();
      const { state, guess } = reply.value;
      if (guess === 'closed' && state.phase === 'countdown' && state.round?.id === round.id) {
        this.accept(scope, reply, ticket.sequence);
        if (!await this.canRetryAtStart(ticket)) return;
        ticket.sequence = ++this.sequence;
        reply = await submit(true);
      }
      if (this.scope !== scope) return;
      this.accept(scope, reply, ticket.sequence);
      const room = this.view.room;
      if (round.answerEndsAt !== null || this.pendingGuess !== ticket || room?.round?.id !== round.id
        || reply.value.state.round?.id !== round.id) return;
      const outcome = reply.value.guess;
      if (outcome === 'wrong' && playbackRound(room)) {
        this.publish({ guessFeedback: 'Noch nicht richtig.' });
      } else if (outcome === 'won' && room.round.reveal?.winnerId === room.me) {
        this.publish({ guessFeedback: 'Treffer!' });
      } else if (outcome === 'closed') {
        this.publish({ guessFeedback: room.phase === 'countdown'
          ? 'Die Runde hat noch nicht begonnen.' : 'Die Runde ist nicht mehr offen.' });
      }
    } catch (error) {
      if (this.scope === scope && this.pendingGuess === ticket && playbackRound(this.view.room)) {
        if (round.answerEndsAt !== null) {
          ticket.failure = isRequestConnectionIssue(error) ? 'interrupted' : 'rejected';
          if (ticket.failure === 'interrupted' && ticket.sawOtherSave) this.pendingGuess = null;
        }
        this.requestFailed(scope, ticket.sequence, error, round.answerEndsAt === null);
      }
    } finally {
      if (this.pendingGuess === ticket && !ticket.failure) {
        this.pendingGuess = null;
        this.updatePlayback();
      }
    }
  }

  private async canRetryAtStart(ticket: PendingGuess): Promise<boolean> {
    const room = this.view.room;
    const round = playbackRound(room);
    const receivedAt = this.scope?.roomReceivedAt;
    if (this.pendingGuess !== ticket || !room || round?.id !== ticket.roundId || receivedAt === undefined) return false;
    const timed = round.answerEndsAt !== null;
    if (timed && !Object.values(ticket.answers).some(Boolean)) return false;

    // Use the latest confirmed server time: the midpoint estimate may have started the clip too early.
    const elapsed = Math.max(0, this.now() - receivedAt);
    const delay = Math.ceil(round.startAt - room.serverTime - elapsed);
    if (delay > 0) await new Promise<void>(resolve => setTimeout(resolve, delay));
    if (this.pendingGuess !== ticket) return false;
    if (timed) this.updatePlayback(); // A suspended tab may already be past the deadline.
    // Any saved answer for this seat is newer than a countdown rejection.
    return this.audio.isPlaying(round.id) && (!timed || this.view.room?.round?.myAnswers == null);
  }

  private publish(patch: Partial<SongGuessrView>): void {
    if (this.life.signal.aborted) return;
    if (!(Object.keys(patch) as (keyof SongGuessrView)[]).some(key => this.view[key] !== patch[key])) return;
    this.view = { ...this.view, ...patch };
    this.onChange(this.view);
  }

  private bootstrap(): void {
    if (this.life.signal.aborted || this.view.sessionReady || this.scope || this.entry || this.booting) return;
    this.booting = true;
    clearTimeout(this.bootTimer);
    void this.api.session().then(() => {
      if (!this.scope && !this.entry) this.publish({ connectionIssue: false });
    }).catch(() => {
      if (this.life.signal.aborted || this.scope || this.entry) return;
      this.publish({ connectionIssue: true });
      this.bootTimer = setTimeout(() => this.bootstrap(), IDLE_POLL_MS);
    }).finally(() => { this.booting = false; });
  }

  private async enter(payload: Extract<Action, { action: 'create' | 'join' }>): Promise<void> {
    if (this.life.signal.aborted) return;
    this.entry?.abort();
    const entry = new AbortController();
    this.entry = entry;
    this.clearScope();
    this.updatePlayback({
      inviteCode: 'room' in payload ? payload.room : this.view.inviteCode,
      room: null, busy: true, error: null, guessFeedback: null,
    });
    try {
      const reply = await this.api.action(payload, entry.signal);
      if (this.entry !== entry || this.life.signal.aborted) return;
      const code = normalizeCode(reply.value.state.code);
      const scope = this.openScope(code);
      this.storeInvite(code);
      this.accept(scope, reply, ++this.sequence);
      this.queuePoll(scope, this.pollInterval());
    } catch (error) {
      if (this.entry === entry) this.publish({ error: messageOf(error), connectionIssue: isRequestConnectionIssue(error) });
    } finally {
      if (this.entry === entry) {
        this.entry = null;
        this.publish({ busy: false });
        this.bootstrap();
      }
    }
  }

  private openScope(code: string): Scope {
    const scope = {
      code, abort: new AbortController(), clock: new ServerClock(),
      pollDue: 0, polling: false, lastSuccess: 0, lastHealth: 0,
    };
    this.scope = scope;
    return scope;
  }

  private clearScope(): void {
    const scope = this.scope;
    this.scope = null;
    this.command = null;
    this.pendingGuess = null;
    if (scope) {
      clearTimeout(scope.pollTimer);
      scope.abort.abort();
    }
    this.clearClip();
    this.audio.stopTone();
    clearTimeout(this.playbackTimer);
  }

  private clearClip(): void {
    this.audio.stop();
    this.clip?.abort.abort();
    this.clip = null;
    this.playbackIssue = null;
  }

  private pollInterval(): number {
    const phase = this.view.room?.phase;
    if (phase === 'playing') return PLAY_POLL_MS;
    return phase === 'preload' || phase === 'countdown' ? PREPARATION_POLL_MS : IDLE_POLL_MS;
  }

  private queuePoll(scope: Scope, delay: number): void {
    if (this.scope !== scope || scope.polling) return;
    const due = this.now() + delay;
    if (scope.pollTimer !== undefined && scope.pollDue <= due) return;
    clearTimeout(scope.pollTimer);
    scope.pollDue = due;
    scope.pollTimer = setTimeout(() => {
      scope.pollTimer = undefined;
      void this.poll(scope);
    }, delay);
  }

  private async poll(scope: Scope): Promise<void> {
    if (this.scope !== scope || scope.polling) return;
    scope.polling = true;
    const started = this.now();
    const sequence = ++this.sequence;
    let failed = false;
    try {
      const pending = this.pendingGuess;
      const check = pending && this.view.room?.round?.answerEndsAt != null && pending.failure !== 'rejected'
        ? { roundId: pending.roundId, pendingChangeId: pending.changeId } : undefined;
      const reply = await this.api.status(scope.code, this.windowAudio(), scope.abort.signal, check);
      if (this.scope !== scope) return;
      // An older A can have the exact same answers as a lost reselection A → B → A.
      if (check && this.pendingGuess === pending && reply.value.pendingChangeAccepted
        && reply.value.state.round?.id === check.roundId) this.pendingGuess = null;
      this.accept(scope, reply, sequence);
      if (this.clip?.report === 'retry' && (this.view.room?.phase === 'preload' || this.view.room?.round?.answerEndsAt != null)) {
        void this.reportClip(this.clip);
      }
    } catch (error) {
      failed = true;
      this.requestFailed(scope, sequence, error, false, true);
    } finally {
      scope.polling = false;
      const interval = this.pollInterval();
      this.queuePoll(scope, failed ? Math.max(interval, 1_000) : Math.max(0, interval - (this.now() - started)));
    }
  }

  private accept(scope: Scope, reply: Timed<RoomResponse>, sequence: number): void {
    const next = reply.value.state;
    if (this.scope !== scope || normalizeCode(next.code) !== scope.code) return;
    const previous = this.view.room;
    const order = previous
      ? next.revision - previous.revision || next.serverTime - previous.serverTime
      : 1;
    scope.lastSuccess = Math.max(sequence, scope.lastSuccess);
    if (order >= 0) {
      scope.clock.observe(next.serverTime, reply.sentAt, reply.receivedAt);
      if (scope.resumeAfterSequence !== undefined && sequence > scope.resumeAfterSequence && this.audio.enabled) {
        scope.resumeAfterSequence = undefined;
      }
    }
    const room = order > 0 ? next : previous;
    const health = this.health(scope, sequence, room?.phase === 'countdown' && scope.clock.now(this.now()) === null);
    if (order <= 0) {
      this.updatePlayback(health);
      return;
    }

    scope.roomReceivedAt = reply.receivedAt;
    if (!previous && !this.entry && next.phase === 'lobby') this.showAudioHint = true;
    const round = clipRound(next);
    let load: Clip | null = null;
    if (this.clip?.roundId !== round?.id) {
      this.clearClip();
      if (round) load = this.newClip(scope, round.id);
    }
    if (next.phase !== 'lobby') this.audio.stopTone();
    const changedRound = previous?.round?.id !== next.round?.id;
    const changedPhase = previous?.phase !== next.phase;
    const pending = this.pendingGuess;
    const prior = previous?.round?.myAnswers;
    const confirmed = next.round?.answerEndsAt != null ? next.round.myAnswers : null;
    // A new save from another window supersedes an interrupted draft only once its request has failed.
    if (changedRound) this.pendingGuess = null;
    else if (pending && sequence >= pending.sequence && next.round?.savedInAnotherWindow
      && confirmed && (!prior || !sameAnswers(prior, confirmed))) {
      pending.sawOtherSave = true;
      if (pending.failure === 'interrupted') this.pendingGuess = null;
    }
    if (changedRound || changedPhase) this.command = null;

    // Disconnect a finished/replaced source before making the room snapshot visible to React.
    this.updatePlayback({
      ...health, room: next, inviteCode: scope.code, busy: !!(this.entry || this.command),
      error: changedPhase || changedRound ? null : this.view.error,
      guessFeedback: changedRound || (changedPhase && !playbackRound(next)) ? null : this.view.guessFeedback,
    });
    if (load) void this.loadClip(load);
    this.queuePoll(scope, this.pollInterval());
  }

  private health(scope: Scope, sequence: number, connectionIssue: boolean): Partial<SongGuessrView> {
    if (sequence < scope.lastHealth) return {};
    scope.lastHealth = sequence;
    return { connectionIssue };
  }

  private loseMembership(scope: Scope, sequence: number, error: unknown): boolean {
    if (!isMembershipError(error) || this.scope !== scope || sequence < scope.lastSuccess) return false;
    this.clearScope();
    this.updatePlayback({
      room: null, inviteCode: scope.code, connectionIssue: false,
      error: error.code === 'not_member' ? null : error.message,
      guessFeedback: null, busy: false,
    });
    return true;
  }

  private requestFailed(scope: Scope, sequence: number, error: unknown, show: boolean, polling = false): void {
    if (this.scope !== scope) return;
    if (isMembershipError(error)) {
      this.loseMembership(scope, sequence, error);
      return;
    }
    const health = this.health(scope, sequence, polling || isRequestConnectionIssue(error));
    if (health.connectionIssue && this.clip) scope.resumeAfterSequence = this.sequence;
    this.updatePlayback({ ...health, ...(show ? { error: messageOf(error) } : {}) });
  }

  private windowAudio(): WindowAudio {
    return { audioEnabled: this.view.audioEnabled && this.audio.enabled, audioSequence: ++this.audioSequence };
  }

  private async reportAudio(scope: Scope): Promise<void> {
    const { room, audioEnabled } = this.view;
    if (!room || room.phase === 'finale') return;
    // Report interruptions even during a pending poll. Restoring playback still needs a fresh status.
    if (audioEnabled && room.phase !== 'lobby' && room.phase !== 'preload') return;
    const sequence = ++this.sequence;
    try {
      const reply = await this.api.action({ action: 'audio', room: scope.code, ...this.windowAudio() }, scope.abort.signal);
      this.accept(scope, reply, sequence);
    } catch (error) {
      this.requestFailed(scope, sequence, error, false);
    }
  }

  private async unlockAudio(current: () => boolean, shouldTest: () => boolean): Promise<boolean> {
    const unlocked = await this.audio.unlock();
    if (this.life.signal.aborted) return false;
    if (!current()) {
      this.updatePlayback();
      return false;
    }
    this.showAudioHint = true;
    this.playbackIssue = null;
    if (unlocked && shouldTest()) {
      try {
        this.audio.testTone();
      } catch {
        this.playbackIssue = 'Der Testton konnte nicht abgespielt werden. Aktiviere den Ton erneut.';
      }
    }
    this.updatePlayback();
    return unlocked && this.audio.enabled && this.playbackIssue === null;
  }

  private updatePlayback(patch: Partial<SongGuessrView> = {}): void {
    if (this.life.signal.aborted) return;
    clearTimeout(this.playbackTimer);
    const room = patch.room === undefined ? this.view.room : patch.room;
    const round = playbackRound(room);
    const now = this.now();
    const receivedAt = this.scope?.roomReceivedAt;
    // A confirmed playing response anchors a lower bound when the clock has no reliable RTT sample.
    const serverNow = this.scope?.clock.now(now)
      ?? (room?.phase === 'playing' && receivedAt !== undefined
        ? room.serverTime + Math.max(0, now - receivedAt)
        : null);
    // A delayed playing response must never reopen a locally expired round.
    const expired = this.view.answerSecondsLeft === 0 && this.view.room?.round?.id === round?.id;
    const answerMs = round?.answerEndsAt != null && serverNow !== null
      ? round.answerEndsAt - Math.max(round.startAt, serverNow) : null;
    const answerSecondsLeft = expired ? 0 : answerMs === null ? null : countdownSeconds(answerMs);
    const clip = this.clip;
    const audioEnabled = this.audio.enabled;
    const suspended = this.view.audioEnabled && !audioEnabled;
    // Another window may have changed the saved answer while this one was silent.
    const timed = round?.answerEndsAt != null;
    const timedRoundStarted = timed && (room?.phase === 'playing' || (serverNow !== null && serverNow >= round.startAt));
    const restored = !this.view.audioEnabled && audioEnabled && !this.playbackIssue
      && (timedRoundStarted || clip?.scope.resumeAfterSequence !== undefined);
    if (clip && (suspended || restored)) {
      // Requests sent before or during the interruption cannot authorize a restart.
      clip.scope.resumeAfterSequence = this.sequence;
      if (restored && timedRoundStarted) this.queuePoll(clip.scope, 0);
    }

    if (!round || answerSecondsLeft === 0 || !audioEnabled) {
      this.audio.stop();
    } else if (this.scope?.resumeAfterSequence !== undefined) {
      // A scheduled timed loop can finish offline. Starting a new source still needs fresh state.
      if (round.answerEndsAt === null) this.audio.stop();
    } else if (serverNow !== null && clip?.roundId === round.id && clip.result && !this.playbackIssue
      && (!timedRoundStarted || clip.report === 'done')) {
      try {
        this.audio.play(round.id, clip.result, round.startAt, serverNow);
      } catch {
        this.playbackIssue = 'Der Clip konnte nicht abgespielt werden. Aktiviere den Ton erneut.';
      }
    }

    const audioDelay = round && this.audio.msUntilPlaying(round.id);
    const lobbyDelay = room?.lobbyEndsAt != null
      ? room.lobbyEndsAt - Math.max(room.serverTime, serverNow ?? room.serverTime) : null;
    // Count from the confirmed server time so an optimistic clock estimate cannot unlock the button early.
    const advanceAt = room?.phase === 'finale' ? room.rematchAt : room?.round?.advanceAt;
    const advanceDelay = room && advanceAt != null && receivedAt !== undefined
      ? advanceAt - room.serverTime - Math.max(0, now - receivedAt) : null;
    const remaining = lobbyDelay ?? advanceDelay ?? audioDelay
      ?? (round && serverNow !== null ? Math.max(0, round.startAt - serverNow) : null);
    const seconds = remaining === null ? null : countdownSeconds(remaining);
    if (seconds && remaining !== null) {
      this.playbackTimer = setTimeout(() => this.updatePlayback(), Math.max(8, remaining - (seconds - 1) * 1_000));
    } else if (answerSecondsLeft && answerMs !== null) {
      this.playbackTimer = setTimeout(() => this.updatePlayback(), Math.ceil(answerMs - (answerSecondsLeft - 1) * 1_000));
    }

    const consented = room?.phase === 'lobby' && room.players.some(player => player.id === room.me && player.consented);
    const reportIssue = (room?.phase === 'preload' || timedRoundStarted) && (clip?.report === 'retry' || clip?.report === 'failed');
    const pending = timed ? this.pendingGuess : null;
    let answerStatus: SongGuessrView['answerStatus'] = timed && room?.round?.myAnswers ? 'saved' : null;
    if (pending) {
      const disconnected = patch.connectionIssue ?? this.view.connectionIssue;
      answerStatus = pending.failure ?? (disconnected ? 'interrupted' : 'pending');
    }
    this.publish({
      ...patch,
      audioEnabled: audioEnabled && !this.playbackIssue,
      windowClipStatus: clip?.result === false ? 'error' : clip?.result ? 'ready' : 'waiting',
      audioIssue: this.playbackIssue ?? clip?.issue
        ?? (reportIssue ? 'Die Clip-Bereitschaft konnte nicht bestätigt werden. Versuche es erneut.' : null)
        ?? (!audioEnabled && (clip || consented || this.showAudioHint) ? this.audio.issue : null),
      canGuess: audioDelay === 0,
      lobbySecondsLeft: lobbyDelay === null ? null : seconds,
      countdownSeconds: round && (room?.phase === 'countdown' || (seconds ?? 0) > 0) ? seconds : null,
      answerSecondsLeft,
      pendingAnswers: pending?.answers ?? null,
      answerStatus,
      advanceSeconds: advanceDelay === null ? null : seconds,
      guessing: !!round && this.pendingGuess?.roundId === round.id && !this.pendingGuess.failure,
    });
    if (suspended && this.scope) void this.reportAudio(this.scope);
  }

  private newClip(scope: Scope, roundId: string): Clip {
    const clip: Clip = {
      scope, roundId, abort: new AbortController(), result: null, issue: null, report: 'none',
    };
    this.clip = clip;
    return clip;
  }

  private async loadClip(clip: Clip): Promise<void> {
    const sequence = ++this.sequence;
    try {
      const bytes = await this.api.clip(clip.scope.code, clip.roundId, clip.abort.signal);
      if (this.clip !== clip) return;
      const buffer = await this.audio.decode(bytes);
      if (this.clip !== clip) return;
      clip.result = buffer;
    } catch (error) {
      if (this.clip !== clip || this.loseMembership(clip.scope, sequence, error)) return;
      clip.result = false;
      clip.issue = error instanceof AudioUnavailable ? error.message
        : 'Der Clip konnte nicht geladen oder gelesen werden. Versuche es erneut.';
    }
    this.updatePlayback();
    await this.reportClip(clip);
  }

  private async reportClip(clip: Clip): Promise<void> {
    if (this.clip !== clip || clip.result === null || clip.report === 'pending') return;
    clip.report = 'pending';
    // Redelivery keeps the original sequence. Only loading the clip again creates a new result.
    clip.reportAudio ??= this.windowAudio();
    const scope = clip.scope;
    const sequence = ++this.sequence;
    try {
      const reply = await this.api.action(
        { action: 'clipLoaded', room: scope.code, roundId: clip.roundId, ok: clip.result !== false, ...clip.reportAudio },
        clip.abort.signal,
      );
      if (this.clip !== clip) return;
      clip.report = 'done';
      this.accept(scope, reply, sequence);
    } catch (error) {
      if (this.clip !== clip) return;
      clip.report = isRequestConnectionIssue(error) || isMembershipError(error) ? 'retry' : 'failed';
      this.requestFailed(scope, sequence, error, false);
    }
  }

  private memberCommand(
    phase: Phase,
    prepare: (room: RoomState, current: () => boolean) => MemberAction | null | Promise<MemberAction | null>,
  ): Promise<void> {
    const { scope } = this;
    const room = this.view.room;
    if (!scope || room?.phase !== phase) return Promise.resolve();
    return this.runCommand(scope, async current => {
      const payload = await prepare(room, current);
      if (!payload || !current()) return;
      const sequence = ++this.sequence;
      try {
        const reply = await this.api.action({ ...payload, room: scope.code }, scope.abort.signal);
        this.accept(scope, reply, sequence);
      } catch (error) {
        if (current()) this.requestFailed(scope, sequence, error, true);
      }
    });
  }

  private async runCommand(scope: Scope, run: (current: () => boolean) => Promise<void>): Promise<void> {
    if (this.command || this.entry || this.scope !== scope) return;
    const ticket = {};
    this.command = ticket;
    this.publish({ busy: true, error: null });
    const current = () => this.scope === scope && this.command === ticket;
    try {
      await run(current);
    } finally {
      if (current()) {
        this.command = null;
        this.publish({ busy: false });
      }
    }
  }
}
