import { setTimeout as delay } from 'node:timers/promises';
import type { APIResponse, Page, Route, TestInfo } from '@playwright/test';
import type { RoomResponse } from '../../src/protocol';
import {
  advanceRoomTime, clickAction, currentRound, enterRoom, expect, expectSameTimedResult, firstPreload, GameApi, lobbyTimer,
  openRematch, readyAndPreload, readyBoth, roomURL, scores, songForClip, songForRound, test, waitForFirstPreload,
} from './game-fixture';
import type { PlayerBrowser } from './game-fixture';
import { afterNaturalLoop, audioTrace, firstSound, stopped, suspendAudio } from './web-audio';

const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const benInLobby = (page: Page) => page.getByRole('region', { name: 'Mitspielende' }).getByRole('listitem').filter({ hasText: 'Ben' });
const tip = (page: Page) => page.getByRole('form', { name: 'Dein Tipp' });
const titles = (page: Page) => tip(page).getByRole('group', { name: 'Songtitel' });
const artist = (page: Page) => tip(page).getByRole('textbox', { name: 'Interpret / Band' });
const year = (page: Page) => tip(page).getByRole('textbox', { name: 'Erscheinungsjahr' });
const wrongTip = (page: Page) => page.getByText('Noch nicht richtig.', { exact: true });

async function duringCountdown(lena: PlayerBrowser, ben: PlayerBrowser, room: string) {
  await Promise.all([lena.page, ben.page].map(async page => {
    await expect(page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' })).toBeVisible();
    await expect(button(page, 'Tipp abgeben')).toBeHidden();
  }));
  const countdown = await lena.api.status(room);
  expect(countdown.phase).toBe('countdown');
  const { startAt } = currentRound(countdown);
  if (startAt === null) throw new Error('The server did not schedule the next clip');
  return startAt;
}

async function pickNachtbus(page: Page) {
  const choice = titles(page).getByRole('radio', { name: /Nachtbus$/ });
  await choice.click();
  await expect(choice).toBeChecked();
}

async function changeArtist(page: Page, title: string, band: string) {
  const [response] = await Promise.all([
    page.waitForResponse(response => response.url().endsWith('/api/action.php')
      && response.request().postDataJSON().answers?.artist === band, { timeout: 2_000 }),
    artist(page).fill(band),
  ]);
  expect(response.ok()).toBe(true);
  const { guess, state } = await response.json() as RoomResponse;
  expect(guess).toBe('saved');
  expect(state.phase).toBe('playing');
  expect(currentRound(state).myAnswers).toEqual({ title, artist: band });
  expect(currentRound(state).myFeedback).toBeUndefined();
  expect(currentRound(state).reveal).toBeNull();
  expect(scores(state)).toEqual({ Lena: 0, Ben: 0 });
  await expect(page.getByText(/\b(?:richtig|falsch|Treffer|unvollständig)\b/i)).toHaveCount(0);
}

const submitTip = (page: Page) => clickAction(page, 'Tipp abgeben', 'guess');

async function expectVisibleScores(page: Page, lena: number, ben: number) {
  const scoreboard = page.getByRole('region', { name: 'Zwischenstand' });
  for (const [nickname, score] of [['Lena', lena], ['Ben', ben]] as const) {
    const row = scoreboard.getByRole('listitem').filter({ has: page.getByText(nickname, { exact: true }) });
    await expect(row.getByText(`${score} Pkt.`, { exact: true })).toBeVisible();
  }
}

async function expectReveal(page: Page, title: string, band: string, releaseYear: number, points: number, guestPoints = 0) {
  const reveal = page.getByRole('region', { name: 'Treffer!' });
  await expect(reveal).toBeVisible();
  await expect(reveal).toContainText('Lena gewinnt die Runde.');
  await expect(reveal.getByRole('definition')).toHaveText([title, band, String(releaseYear)]);
  await expect(reveal).toContainText(points === 1 ? '+1 Punkt' : `+${points} Punkte`);
  await expectVisibleScores(page, points, guestPoints);
  await expect(button(page, 'Tipp abgeben')).toBeHidden();
}

function expectLocalClips(player: PlayerBrowser, room: string, roundIds: string[]) {
  const getIds = (urls: URL[]) => urls
    .filter(url => url.searchParams.get('room') === room)
    .map(url => url.searchParams.get('roundId'));
  expect(getIds(player.clipRequests), 'One browser clip fetch per round').toEqual(roundIds);
  expect(getIds(player.clipResponses), 'Each fetch returns local audio').toEqual(roundIds);
}

async function recordStops(lena: PlayerBrowser, ben: PlayerBrowser, info: TestInfo) {
  const traces = await Promise.all([stopped(lena.page, 0), stopped(ben.page, 0)]);
  await info.attach('Web Audio — start, loop, stop and ended in both browsers', {
    body: JSON.stringify({ Lena: traces[0], Ben: traces[1] }, null, 2), contentType: 'application/json',
  });
  return traces.map(trace => trace[0]);
}

test('joining by code rejects empty, duplicate and overlong names without reserving a seat', async ({ site }) => {
  const [lena, ben, carla] = await Promise.all([site.player(), site.player(), site.player()]);
  const joined = await enterRoom(lena, ben);
  expect(joined.code).toMatch(/^[A-Z0-9]{6}$/);
  await button(lena.page, 'Link kopieren').click();
  await expect(lena.page.getByText(/Einladungslink kopiert|Der Link ist markiert/)).toBeVisible();
  await carla.page.goto(site.baseURL);
  await carla.page.getByRole('textbox', { name: /^Raumcode/ }).fill(joined.code);
  const nickname = carla.page.getByRole('textbox', { name: 'Spitzname' });
  const join = button(carla.page, 'Beitreten');
  await nickname.fill('   ');
  await join.click();
  await expect(nickname).toBeFocused();
  await nickname.fill(' lena ');
  await join.click();
  await expect(carla.page.getByRole('alert')).toContainText('schon vergeben');
  await nickname.fill('1234567890123456789012345');
  await join.click();
  await expect(carla.page.getByRole('alert')).toContainText('1 bis 24 Zeichen');
  expect((await lena.api.status(joined.code)).players).toMatchObject([
    { nickname: 'Lena', onlineWindows: 1 }, { nickname: 'Ben', onlineWindows: 1 },
  ]);

  await nickname.fill('   Carla     123456789012345678  ');
  const { state } = await clickAction(carla.page, 'Beitreten', 'join');
  expect(state.code).toBe(joined.code);
  expect(state.players.map(p => p.nickname)).toEqual(['Lena', 'Ben', 'Carla 123456789012345678']);
});

test('two guests competing for the last seat leave exactly six people in the room', async ({ site }) => {
  const [lena, ben, carla, dana, elif, finn, gabi] = await Promise.all(Array.from({ length: 7 }, () => site.player()));
  const { code: room } = await enterRoom(lena, ben);
  for (const [guest, nickname] of [[carla, 'Carla'], [dana, 'Dana'], [elif, 'Elif']] as const) {
    await guest.api.action({ action: 'join', room, nickname });
  }
  const peer = await gabi.api.onRaceServer();
  const replies = await Promise.all([
    finn.api.rawAction({ action: 'join', room, nickname: 'Finn' }),
    peer.rawAction({ action: 'join', room, nickname: 'Gabi' }),
  ]);
  expect(replies.map(reply => reply.status()).sort()).toEqual([200, 409]);
  const denied = replies.findIndex(reply => !reply.ok());
  expect(await replies[denied].json()).toMatchObject({ error: { code: 'room_full' } });
  await Promise.all(replies.map(reply => reply.dispose()));
  const seats = lena.page.getByRole('region', { name: 'Mitspielende' }).getByRole('listitem');
  await expect(seats).toHaveCount(6);
  await expect(seats.filter({ hasText: /Finn|Gabi/ })).toHaveCount(1);

  const guest = [finn, gabi][denied].page;
  await guest.goto(roomURL(site.baseURL, room));
  await guest.getByRole('textbox', { name: 'Spitzname' }).fill('Gast');
  await button(guest, 'Beitreten').click();
  await expect(guest.getByRole('alert')).toContainText('bereits sechs Personen');
});

test('two tabs share Ben’s seat and score through reload, closing and rejoining', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const joined = await enterRoom(lena, ben);
  const otherTab = await ben.page.context().newPage();
  await otherTab.goto(roomURL(site.baseURL, joined.code));

  for (const page of [otherTab, ben.page, lena.page]) {
    const seats = page.getByRole('region', { name: 'Mitspielende' }).getByRole('listitem');
    await expect(seats).toHaveCount(2);
    const benSeat = seats.filter({ hasText: 'Ben' });
    await expect(benSeat.getByText('Du', { exact: true })).toHaveCount(page === lena.page ? 0 : 1);
    await expect(benSeat.getByText('0 Pkt.', { exact: true })).toBeVisible();
    await expect(benSeat.getByText('2 Spielfenster', { exact: true })).toBeVisible();
  }

  const status = (page: Page) => page.waitForResponse(response =>
    new URL(response.url()).pathname.endsWith('/api/status.php') && response.ok());
  const beforeReload = (await status(otherTab)).request();
  const [afterReload] = await Promise.all([status(otherTab), otherTab.reload()]);
  const reloaded = (await afterReload.json() as RoomResponse).state;
  expect(reloaded.me).toBe(joined.me);
  expect(reloaded.players).toMatchObject([
    { nickname: 'Lena', onlineWindows: 1 },
    { nickname: 'Ben', onlineWindows: 2, online: true, score: 0 },
  ]);
  const stale = await ben.api.context.request.fetch(beforeReload);
  expect(stale.status()).toBe(409);
  expect(await stale.json()).toMatchObject({ error: { code: 'stale_window' } });
  await stale.dispose();

  const watchedSeat = lena.page.getByRole('listitem').filter({ hasText: 'Ben' });
  await otherTab.close();
  await expect(watchedSeat.getByText('2 Spielfenster')).toHaveCount(0, { timeout: 15_000 });
  await expect(watchedSeat.getByText('Online', { exact: true })).toBeVisible();
  await ben.page.close();
  await expect(watchedSeat.getByText('Offline', { exact: true })).toBeVisible({ timeout: 15_000 });

  const reopened = await ben.api.context.newPage();
  const [afterReturn] = await Promise.all([status(reopened), reopened.goto(roomURL(site.baseURL, joined.code))]);
  const returned = (await afterReturn.json() as RoomResponse).state;
  expect(returned.me).toBe(joined.me);
  expect(returned.players).toHaveLength(2);
  expect(returned.players[1]).toMatchObject({ nickname: 'Ben', onlineWindows: 1, online: true, score: 0 });
  await expect(watchedSeat.getByText('Online', { exact: true })).toBeVisible();
});

test('Ben needs working audio and fresh consent after reloading the lobby with three seconds left', async ({ site }) => {
  const [lena, ben] = await Promise.all([
    site.player(), site.player({ viewport: { width: 360, height: 640 }, isMobile: true, hasTouch: true }),
  ]);
  const { code, me } = await enterRoom(lena, ben);
  await readyBoth(lena, ben);
  await expect(benInLobby(lena.page).getByText('Bereit', { exact: true })).toBeVisible();
  const running = await lena.api.status(code);

  await ben.page.addInitScript(() => {
    const NativeAudio = window.AudioContext;
    window.AudioContext = new Proxy(NativeAudio, {
      construct() {
        window.AudioContext = NativeAudio;
        throw new DOMException('Audio blocked', 'NotAllowedError');
      },
    });
  });
  await advanceRoomTime(code, 7_000, [lena.api, ben.api]);
  await expect.poll(() => lobbyTimer(ben.page).textContent(), { intervals: [100] }).toBe('Spielstart in 3 s');
  await ben.page.reload();
  for (const page of [ben.page, lena.page]) {
    await expect(benInLobby(page).getByText('Nicht bereit', { exact: true })).toBeVisible();
    await expect(page.getByRole('status').filter({ hasText: 'Ben hat die Lobby neu geladen' })).toContainText('Noch bestätigen: Ben.');
    await expect(lobbyTimer(page)).toHaveCount(0);
  }
  await expect(button(ben.page, 'Ton aktivieren')).toBeVisible();
  await button(ben.page, 'Ton testen & bereit').tap();
  await expect(ben.page.getByRole('status').filter({ hasText: 'Ton aktivieren' })).toBeVisible();
  await expect(button(ben.page, 'Ton aktivieren')).toBeInViewport({ ratio: 1 });
  await clickAction(ben.page, 'Ton aktivieren', 'audio');
  await expect(button(ben.page, 'Ton aktivieren')).toBeHidden();
  await expect.poll(async () => (await lena.api.status(code)).serverTime).toBeGreaterThanOrEqual(running.lobbyEndsAt!);
  expect(await lena.api.status(code)).toMatchObject({ phase: 'lobby', lobbyEndsAt: null, round: null, players: [
    { nickname: 'Lena', ready: true },
    { id: me, nickname: 'Ben', onlineWindows: 1, audioEnabled: true, consented: false, ready: false },
  ] });
  await clickAction(ben.page, 'Ton testen & bereit', 'ready');
  await expect(benInLobby(lena.page).getByText('Bereit', { exact: true })).toBeVisible();
  await expect(lobbyTimer(lena.page)).toBeVisible();
});

test('Ben consents once, needs audio in both tabs and stays unready after closing the tab that withdrew', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  await clickAction(ben.page, 'Ton testen & bereit', 'ready');
  const second = await ben.page.context().newPage();
  await second.goto(roomURL(site.baseURL, code));
  for (const page of [second, ben.page, lena.page]) {
    await expect(benInLobby(page).getByText('2 Spielfenster')).toBeVisible();
    await expect(benInLobby(page).getByText('Nicht bereit', { exact: true })).toBeVisible();
  }
  await expect(button(ben.page, 'Nicht mehr bereit')).toBeEnabled();
  await button(second, 'Ton aktivieren').click();
  for (const page of [second, ben.page, lena.page]) {
    await expect(benInLobby(page).getByText('Bereit', { exact: true })).toBeVisible();
  }

  await suspendAudio(second);
  await expect(button(second, 'Ton aktivieren')).toBeVisible();
  await expect(button(ben.page, 'Ton aktivieren')).toBeHidden();
  for (const page of [second, ben.page, lena.page]) {
    await expect(benInLobby(page).getByText('Ton fehlt')).toBeVisible();
    await expect(benInLobby(page).getByText('Nicht bereit', { exact: true })).toBeVisible();
  }
  await button(second, 'Ton aktivieren').click();
  await expect(benInLobby(lena.page).getByText('Bereit', { exact: true })).toBeVisible();

  await clickAction(second, 'Nicht mehr bereit', 'ready');
  await second.close();
  for (const page of [lena.page, ben.page]) {
    await expect(benInLobby(page).getByText('2 Spielfenster')).toHaveCount(0, { timeout: 15_000 });
    await expect(benInLobby(page).getByText('Nicht bereit', { exact: true })).toBeVisible();
  }
  await clickAction(ben.page, 'Ton testen & bereit', 'ready');
  await expect(benInLobby(lena.page).getByText('Bereit', { exact: true })).toBeVisible();
});

test('both browsers see one real 15-second lobby timer and automatically preload the same first round', async ({ site }) => {
  const players = await Promise.all([site.player(), site.player()]);
  const [lena, ben] = players;
  const { code } = await enterRoom(lena, ben);
  const { state: waiting } = await clickAction(lena.page, 'Ton testen & bereit', 'ready');
  expect(waiting.lobbyEndsAt).toBeNull();
  for (const { page } of players) await expect(lobbyTimer(page)).toHaveCount(0);

  const before = Date.now();
  const { state: ready } = await clickAction(ben.page, 'Ton testen & bereit', 'ready');
  expect(ready.lobbyEndsAt).toBeGreaterThanOrEqual(waiting.serverTime + 15_000);
  await Promise.all(players.map(async ({ page, api }) => {
    expect(await api.status(code)).toMatchObject({ phase: 'lobby', lobbyEndsAt: ready.lobbyEndsAt, round: null });
    await expect(button(page, 'Spiel starten')).toHaveCount(0);
    await expect(button(page, 'Nicht mehr bereit')).toBeEnabled();
  }));
  const timers = players.map(({ page }) => lobbyTimer(page));
  await expect.poll(() => Promise.all(timers.map(timer => timer.textContent())), { intervals: [150] })
    .toEqual(['Spielstart in 12 s', 'Spielstart in 12 s']);
  for (const player of players) expect(player.clipRequests).toHaveLength(0);
  const [first, second] = await Promise.all(players.map(({ page }) => waitForFirstPreload(page)));
  expect(Date.now() - before).toBeGreaterThanOrEqual(15_000);
  expect(first.serverTime).toBeGreaterThanOrEqual(ready.lobbyEndsAt!);
  expect(second.serverTime).toBeGreaterThanOrEqual(ready.lobbyEndsAt!);
  const { id, options } = currentRound(first);
  expect(currentRound(second)).toMatchObject({ id, options });
  for (const { page } of players) await expect(lobbyTimer(page)).toHaveCount(0);
});

async function preloadInputRound(lena: PlayerBrowser, ben: PlayerBrowser, ...otherWindows: GameApi[]) {
  await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Aus' }).click();
  return readyAndPreload(lena, ben, ['Aus', 'Eingabe', 'Aus'], ...otherWindows);
}

test('a failed retry in Ben’s second tab blocks the countdown but his loaded tab rules out replacement', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  const second = await ben.page.context().newPage();
  const secondApi = await GameApi.connect(second.context(), site.baseURL);
  secondApi.followPage(second);
  await second.goto(roomURL(site.baseURL, code));
  await clickAction(second, 'Ton aktivieren', 'audio');

  const clipReport = (page: Page) => page.waitForResponse(response => response.url().endsWith('/api/action.php')
    && response.request().postDataJSON().action === 'clipLoaded' && response.ok());
  const loaded = clipReport(ben.page);
  await second.route('**/api/clip.php?*', async route => {
    await loaded; // The other tab has already confirmed the clip when this one fails.
    await route.abort();
  }, { times: 2 });
  await Promise.all([clipReport(second), clipReport(lena.page), preloadInputRound(lena, ben, secondApi)]);

  const { state } = await clickAction(second, 'Clip erneut laden', 'clipLoaded');
  expect(state.phase).toBe('preload');
  expect(state.players).toMatchObject([
    { nickname: 'Lena', clipStatus: 'ready' },
    { nickname: 'Ben', onlineWindows: 2, audioEnabled: true, clipStatus: 'error' },
  ]);
  await expect(lena.page.getByRole('listitem').filter({ hasText: 'Ben' })).toContainText('Clip-Fehler');
  await expect(button(lena.page, 'Clip ersetzen')).toBeHidden();
  await expect(button(ben.page, 'Clip erneut laden')).toBeHidden();
  await expect(ben.page.getByText(/anderen Spielfenster/)).toBeVisible();

  const { state: restored } = await clickAction(second, 'Clip erneut laden', 'clipLoaded');
  expect(currentRound(restored).id).toBe(currentRound(state).id);
  const startAt = await duringCountdown(lena, ben, code);
  await firstSound([lena.page, ben.page, second].map(page => ({ page, clipIndex: 0 })), startAt);
});

test('Ben recovers before Lena’s click arrives, then Carla’s failed retry allows one replacement', async ({ site }) => {
  const [lena, ben, carla] = await Promise.all([site.player(), site.player(), site.player()]);
  const { code: room } = await enterRoom(lena, ben);
  await carla.page.goto(roomURL(site.baseURL, room));
  await carla.page.getByRole('textbox', { name: 'Spitzname' }).fill('Carla');
  await clickAction(carla.page, 'Beitreten', 'join');
  await clickAction(carla.page, 'Ton testen & bereit', 'ready');
  await readyBoth(lena, ben);

  const clip = '**/api/clip.php?*';
  await ben.page.route(clip, route => route.abort(), { times: 2 });
  let release!: () => void;
  const loading = new Promise<void>(resolve => { release = resolve; });
  await carla.page.route(clip, async route => {
    await loading;
    await route.abort();
  }, { times: 2 });
  // The first error reaches PHP, but its acknowledgement is lost. The browser resends the same result.
  await ben.page.route('**/api/action.php', async route => {
    const response = await route.fetch();
    expect(response.ok()).toBe(true);
    await response.dispose();
    await route.abort();
  }, { times: 1 });
  const [resent, initial] = await Promise.all([
    ben.page.waitForResponse('**/api/action.php'),
    firstPreload(room, [lena.api, ben.api, carla.api]),
  ]);
  const original = currentRound(initial);
  const replace = button(lena.page, 'Clip ersetzen');
  const seat = (name: string) => lena.page.getByRole('listitem').filter({ hasText: name });
  try {
    expect(resent.request().postDataJSON()).toMatchObject({ action: 'clipLoaded', ok: false, roundId: original.id });
    await expect(seat('Ben')).toContainText('Clip-Fehler');
    await expect(button(ben.page, 'Clip erneut laden')).toBeEnabled();
    expect(currentRound(await lena.api.status(room)).canReplaceClip).toBe(false);
    await expect(replace).toBeHidden();

    await clickAction(ben.page, 'Clip erneut laden', 'clipLoaded');
    await expect(replace).toBeEnabled();
    await expect(button(ben.page, 'Clip ersetzen')).toBeHidden();
    await lena.page.route('**/api/action.php', async route => {
      await clickAction(ben.page, 'Clip erneut laden', 'clipLoaded');
      await route.continue();
    }, { times: 1 });
    const [late] = await Promise.all([lena.page.waitForResponse('**/api/action.php'), replace.click()]);
    expect(late.status()).toBe(409);
    expect(await late.json()).toMatchObject({ error: { code: 'clip_not_replaceable' } });
    await expect(seat('Ben')).toContainText('Clip geladen');
    await expect(seat('Carla')).toContainText('Clip lädt');
    await expect(replace).toBeHidden();
    expect(await lena.api.status(room)).toMatchObject({
      phase: 'preload', totalRounds: 10, round: { id: original.id, options: original.options, canReplaceClip: false },
    });
  } finally {
    release();
  }

  await expect(seat('Carla')).toContainText('Clip-Fehler');
  await clickAction(carla.page, 'Clip erneut laden', 'clipLoaded');
  const [delivered, { state }] = await Promise.all([
    lena.page.waitForResponse(/\/api\/clip\.php\?/),
    clickAction(lena.page, 'Clip ersetzen', 'replace'),
  ]);
  expect((await songForClip(await delivered.body())).title, 'The rejected click must not consume the next song').toBe('Kreisellicht');
  const next = currentRound(state);
  expect(next.id).not.toBe(original.id);
  expect(next.number).toBe(1);
  expect(next.options).not.toEqual(original.options);
  expect(state.players.map(player => player.clipStatus)).toEqual(['waiting', 'waiting', 'waiting']);
  expect(scores(state)).toEqual({ Lena: 0, Ben: 0, Carla: 0 });
  await duringCountdown(lena, ben, room);
  for (const player of [lena, ben, carla]) {
    expect(player.clipResponses.at(-1)?.searchParams.get('roundId')).toBe(next.id);
    await expect(titles(player.page).getByRole('radio', { name: /Kreisellicht$/ })).toBeEnabled();
  }
});

test('Lena can win after Ben drops out one second before the start, then needs him for the next countdown', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code, me } = await enterRoom(lena, ben);
  await preloadInputRound(lena, ben);
  const startAt = await duringCountdown(lena, ben, code);
  await expect(ben.page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' })).toContainText('1');
  await ben.page.goto('about:blank');
  await firstSound([{ page: lena.page, clipIndex: 0 }], startAt);

  const guest = lena.page.getByRole('listitem').filter({ hasText: 'Ben' });
  await expect(guest.getByText('Offline')).toBeVisible({ timeout: 15_000 });
  await artist(lena.page).fill('Neonhafen');
  const { state: solved, guess } = await submitTip(lena.page);
  expect(guess).toBe('won');
  expect(currentRound(solved).startAt).toBe(startAt);
  expect(scores(solved)).toEqual({ Lena: 1, Ben: 0 });

  await expect(button(lena.page, 'Nächste Runde')).toBeEnabled();
  await clickAction(lena.page, 'Nächste Runde', 'advance');
  await expect(lena.page.getByText('Clip geladen', { exact: true })).toBeVisible();
  await expect(lena.page.getByText(/mindestens zwei Personen/)).toBeVisible();
  await expect(guest.getByText('Clip lädt')).toBeHidden();
  const waiting = await lena.api.status(code);
  expect(waiting.phase).toBe('preload');
  expect(currentRound(waiting)).toMatchObject({ number: 2, startAt: null });

  await ben.page.goto(roomURL(site.baseURL, code));
  await button(ben.page, 'Ton aktivieren').click();
  const resumed = await duringCountdown(lena, ben, code);
  expect((await ben.api.status(code)).me).toBe(me);
  await firstSound([{ page: lena.page, clipIndex: 1 }, { page: ben.page, clipIndex: 0 }], resumed);
  await expectVisibleScores(ben.page, 1, 0);
});

test('the only guest with working audio can wait or finish an open input round while the host stays online', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code, me } = await enterRoom(lena, ben);
  await preloadInputRound(lena, ben);
  await expect(artist(lena.page)).toBeEditable();
  await expect(artist(ben.page)).toBeEditable();
  await suspendAudio(lena.page);
  await expect(button(lena.page, 'Ton aktivieren')).toBeVisible();
  const finish = button(ben.page, 'Partie vorzeitig beenden');
  const status = await ben.page.waitForResponse(async response => response.url().endsWith('/api/status.php')
    && (await response.json()).state.round?.earlyFinishAt != null, { timeout: 5_000 });
  const { state: waiting } = await status.json() as RoomResponse;
  const deadline = currentRound(waiting).earlyFinishAt!;
  expect(deadline - waiting.serverTime).toBeGreaterThan(55_000);
  await expect(finish).toBeHidden();
  await artist(ben.page).fill('Noch offen');

  await advanceRoomTime(code, 52_500, [lena.api, ben.api]);
  await expect(finish).toBeHidden();
  await expect(finish).toBeEnabled({ timeout: 12_000 });
  const alone = await ben.api.status(code);
  expect(alone.serverTime).toBeGreaterThanOrEqual(deadline);
  expect(alone.hostId).not.toBe(me);
  expect(alone.players).toMatchObject([
    { nickname: 'Lena', online: true, audioEnabled: false }, { nickname: 'Ben', online: true, audioEnabled: true },
  ]);
  await expect(button(lena.page, 'Partie vorzeitig beenden')).toBeHidden();
  await finish.click();
  const wait = button(ben.page, 'Weiter warten');
  await expect(wait).toBeFocused();
  await wait.click();
  await expect(artist(ben.page)).toHaveValue('Noch offen');
  await expect(button(ben.page, 'Tipp abgeben')).toBeEnabled();
  expect((await audioTrace(ben.page))[0].stops).toEqual([]);
  await finish.click();
  const { state } = await clickAction(ben.page, 'Zum Finale', 'finishEarly');
  expect(state).toMatchObject({ phase: 'finale', round: null, previousReveal: null, totalRounds: 0 });
  await stopped(ben.page, 0);
  for (const { page, api } of [lena, ben]) {
    await expect(page.getByRole('heading', { name: 'Kein Sieg' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Rangliste' })).toBeVisible();
    await expect(page.getByText('0 Pkt.', { exact: true })).toHaveCount(2);
    await expect(tip(page)).toBeHidden();
    expect(scores(await api.status(code))).toEqual({ Lena: 0, Ben: 0 });
  }
  await openRematch(lena, ben, code);
});

test('a rejoin resets the wait and a hit just before a voluntary finish still scores', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code: room } = await enterRoom(lena, ben);
  await preloadInputRound(lena, ben);
  await expect(artist(ben.page)).toBeEditable();
  const finish = button(lena.page, 'Partie vorzeitig beenden');
  const hostStatusAt = async (time: number) => {
    const response = await lena.page.waitForResponse(async response => response.url().endsWith('/api/status.php')
      && (await response.json()).state.serverTime >= time, { timeout: 12_000 });
    return (await response.json() as RoomResponse).state;
  };

  // Even with an earlier status request in flight, loss of audio must reach the room immediately.
  const poll = await holdNext(ben.page, 'status');
  try {
    await suspendAudio(ben.page);
    await expect.poll(async () => currentRound(await lena.api.status(room)).earlyFinishAt, { timeout: 2_000 }).not.toBeNull();
  } finally {
    await poll.continue();
  }
  const first = currentRound(await lena.api.status(room));
  await ben.page.context().setOffline(true);
  try {
    await advanceRoomTime(room, 52_500, [lena.api], [ben.api]);
    await expect(lena.page.getByRole('listitem').filter({ hasText: 'Ben' })).toContainText('Offline');
    await hostStatusAt(first.earlyFinishAt! - 5_000);
  } finally {
    await ben.page.context().setOffline(false);
  }
  await button(ben.page, 'Ton aktivieren').click();
  await expect(artist(ben.page)).toBeEditable();
  const back = await lena.api.status(room);
  expect(back.serverTime).toBeLessThan(first.earlyFinishAt!);
  expect(currentRound(back)).toMatchObject({ id: first.id, earlyFinishAt: null });

  await suspendAudio(ben.page);
  const next = await hostStatusAt(first.earlyFinishAt!);
  expect(currentRound(next).earlyFinishAt).toBeGreaterThan(first.earlyFinishAt! + 50_000);
  await expect(finish).toBeHidden();
  await advanceRoomTime(room, 50_000, [lena.api, ben.api]);
  await expect(finish).toBeEnabled({ timeout: 12_000 });
  await finish.click();
  // A correct tip reaches the locked room just ahead of the already confirmed finish.
  await lena.page.route('**/api/action.php', async route => {
    await lena.api.action({ action: 'guess', room, roundId: first.id, changeId: 'hit', answers: { artist: 'Neonhafen' } });
    await route.continue();
  }, { times: 1 });
  const [late] = await Promise.all([lena.page.waitForResponse('**/api/action.php'), button(lena.page, 'Zum Finale').click()]);
  expect(late.status()).toBe(409);
  await Promise.all([lena, ben].map(({ page }) => expectReveal(page, 'Nachtbus', 'Neonhafen', 2014, 1)));
  await expect(finish).toBeHidden();
  await expect(finish).toBeEnabled({ timeout: 8_000 });
  await finish.click();
  const { state } = await clickAction(lena.page, 'Zum Finale', 'finishEarly');
  expect(state.previousReveal).toMatchObject({ roundId: first.id, points: 1, winnerNickname: 'Lena' });
  for (const { page } of [lena, ben]) {
    await expect(page.getByRole('heading', { name: 'Rangliste' })).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'Lena' })).toContainText('1 Pkt.');
  }
});

test('polling speeds up at first sound and a pending countdown response cannot block a winning tip', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  const state = await preloadInputRound(lena, ben);
  const song = await songForRound(lena.api, state);
  const target = await duringCountdown(lena, ben, code);

  // Hold Lena's last countdown response across the start, within the normal request timeout.
  const held: { route: Route; response: APIResponse }[] = [];
  let released = false;
  await lena.page.route('**/api/status.php', async route => {
    if (released) return route.fallback();
    const response = await route.fetch();
    const { state } = await response.json() as RoomResponse;
    if (target - state.serverTime > 1_500) return route.fulfill({ response });
    held.push({ route, response });
  });
  const interval = async (phase: 'countdown' | 'playing') => {
    const nextPoll = async () => {
      const response = await ben.page.waitForResponse(async reply =>
        reply.url().endsWith('/api/status.php') && (await reply.json()).state.phase === phase, { timeout: 3_000 });
      return response.request().timing().startTime;
    };
    const first = await nextPoll();
    return (await nextPoll()) - first;
  };
  const [countdown] = await Promise.all([
    interval('countdown'), firstSound([{ page: lena.page, clipIndex: 0 }, { page: ben.page, clipIndex: 0 }], target),
  ]);
  expect(countdown).toBeGreaterThan(500);
  expect(held).toHaveLength(1);
  const playing = await interval('playing');
  expect(playing).toBeGreaterThanOrEqual(300);
  expect(playing).toBeLessThanOrEqual(500);

  await artist(lena.page).fill(song.artist);
  expect((await submitTip(lena.page)).guess).toBe('won');
  await expect(tip(lena.page)).toBeHidden();
  expect(held).toHaveLength(1);
  const [{ route, response }] = held;
  released = true;
  await route.fulfill({ response });
  const delivered = await route.request().response();
  expect(await delivered?.json()).toMatchObject({ state: { phase: 'countdown' } });
  await stopped(lena.page, 0);
  await expect(tip(lena.page)).toBeHidden();
});

test('a slow browser schedules the common start and keeps its loop when responses speed up', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  // Delay both legs of every clock sample, including the initial join and clip acknowledgement.
  let delayed = true;
  await ben.page.route('**/api/{action,status}.php', async route => {
    if (!delayed) return route.fallback();
    await delay(600);
    const response = await route.fetch();
    await delay(600);
    await route.fulfill({ response });
  });
  const roundTrips = () => ben.page.evaluate(() => (performance.getEntriesByType('resource') as PerformanceResourceTiming[])
    .filter(entry => entry.responseStart > 0 && /\/api\/(action|status)\.php$/.test(entry.name))
    .map(entry => entry.responseStart - entry.startTime));

  try {
    const { code } = await enterRoom(lena, ben);
    await readyBoth(lena, ben);
    await waitForFirstPreload(lena.page);
    const startAt = await duringCountdown(lena, ben, code);
    await firstSound([{ page: lena.page, clipIndex: 0 }, { page: ben.page, clipIndex: 0 }], startAt);
    const slow = await roundTrips();
    expect(slow.length).toBeGreaterThan(0);
    expect(Math.min(...slow)).toBeGreaterThan(1_100);

    delayed = false;
    await expect.poll(async () => Math.min(...await roundTrips())).toBeLessThan(1_000);
    await afterNaturalLoop(ben.page, 0);
  } finally {
    await ben.page.unrouteAll({ behavior: 'wait' });
  }
});

async function holdNext(page: Page, endpoint: 'action' | 'status', trigger?: () => Promise<unknown>) {
  let hold!: (route: Route) => void;
  const pending = new Promise<Route>(resolve => { hold = resolve; });
  await page.route(`**/api/${endpoint}.php`, hold, { times: 1 });
  await trigger?.();
  return pending;
}

test('an input rejoin recovers a lost clip report and revokes the sole player’s early finish', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  await preloadInputRound(lena, ben);
  await expect(artist(ben.page)).toBeEditable();
  const lost = await holdNext(ben.page, 'action', () => ben.page.reload());
  expect(lost.request().postDataJSON()).toMatchObject({ action: 'clipLoaded', ok: true });
  await lost.abort('internetdisconnected');
  expect(currentRound(await lena.api.status(code)).earlyFinishAt).not.toBeNull();
  await button(ben.page, 'Ton aktivieren').click();
  await expect(artist(ben.page)).toBeEditable();
  await expect.poll(async () => currentRound(await lena.api.status(code)).earlyFinishAt, { timeout: 2_000 }).toBeNull();
  await advanceRoomTime(code, 60_000, [lena.api, ben.api]);
  expect(currentRound(await lena.api.status(code)).earlyFinishAt).toBeNull();
  await expect(button(lena.page, 'Partie vorzeitig beenden')).toBeHidden();
  await artist(ben.page).fill('Neonhafen');
  expect((await submitTip(ben.page)).guess).toBe('won');
});

test('a corrected entry can win while the previous wrong answer is still in flight', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  await enterRoom(lena, ben);
  await preloadInputRound(lena, ben);
  const { page } = ben;
  await expect(artist(page)).toBeEditable();
  await page.waitForResponse(async reply => reply.url().endsWith('/api/status.php')
    && (await reply.json()).state.phase === 'playing');
  await page.route('**/api/action.php', route => route.continue());
  await artist(page).fill('Falsche Band');
  const submit = button(page, 'Tipp abgeben');
  const pending = await holdNext(page, 'action', () => submit.click());
  const wrong = await pending.fetch();
  expect(await wrong.json()).toMatchObject({ guess: 'wrong', state: { phase: 'playing' } });
  try {
    await artist(page).fill('Neonhafen');
    await expect(submit).toBeEnabled({ timeout: 1_000 });
    const result = await submitTip(page);
    expect(result.guess).toBe('won');
    expect(scores(result.state)).toEqual({ Lena: 0, Ben: 1 });
  } finally {
    await pending.fulfill({ response: wrong });
  }
  await expect(page.getByRole('group', { name: 'Nur für dich' })).toContainText('Richtig');
  await expect(wrongTip(page)).toBeHidden();
});

test('a poll distinguishes a lost reselection from a lost acknowledgement', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  await enterRoom(lena, ben);
  await readyAndPreload(lena, ben);
  const { page } = ben;
  const status = tip(page).getByRole('status');
  await expect(artist(page)).toBeEditable();
  // Keep Chromium interception active between one-shot handlers so it cannot release the held requests.
  await page.route('**/api/*.php', route => route.continue());
  const poll = await holdNext(page, 'status');
  const first = await holdNext(page, 'action', () => artist(page).fill('Band A'));
  const accepted = await first.fetch();
  expect(await accepted.json()).toMatchObject({ guess: 'saved', state: { round: { myAnswers: { artist: 'Band A' } } } });
  const correction = await holdNext(page, 'action', () => artist(page).fill('Band B'));
  const lost = await holdNext(page, 'action', () => artist(page).fill('Band A'));
  expect([correction, lost].map(route => route.request().postDataJSON().answers.artist)).toEqual(['Band B', 'Band A']);
  await lost.abort('internetdisconnected');
  const [checked] = await Promise.all([
    page.waitForResponse(response => response.url().endsWith('/api/status.php')
      && response.request().postDataJSON().pendingChangeId === lost.request().postDataJSON().changeId),
    poll.continue(),
  ]);
  expect(await checked.json()).toMatchObject({ pendingChangeAccepted: false, state: { round: { myAnswers: { artist: 'Band A' } } } });
  await expect(status).toContainText('unterbrochen');
  await first.fulfill({ response: accepted });
  await correction.continue();
  await expect(tip(page)).toContainText('Zuletzt bestätigt: Keine Auswahl · Band B');
  await expect(artist(page)).toHaveValue('Band A');
  await expect(status).toContainText('unterbrochen');

  // This time PHP receives the change, but the browser only gets its acknowledgement via status.
  const last = await holdNext(page, 'action', () => artist(page).fill('Neonhafen'));
  expect((await (await last.fetch()).json()).guess).toBe('saved');
  await last.abort('internetdisconnected');
  await expect(status).toHaveText('Gesichert');
  await expect(artist(page)).toHaveValue('Neonhafen');
});

test('reloading during a countdown still allows the first edit while a silent poll is pending', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  await readyAndPreload(lena, ben);
  await duringCountdown(lena, ben, code);
  const [loaded] = await Promise.all([ben.page.waitForResponse('**/api/action.php'), ben.page.reload()]);
  expect((await loaded.json() as RoomResponse).state.phase).toBe('countdown');
  const poll = await holdNext(ben.page, 'status');
  try {
    await button(ben.page, 'Ton aktivieren').click();
    await pickNachtbus(ben.page);
    await expect(tip(ben.page).getByRole('status')).toHaveText('Gesichert', { timeout: 1_000 });
  } finally {
    await poll.continue();
  }
  await expect(titles(ben.page).getByRole('radio', { name: /Nachtbus$/ })).toBeChecked();
});

test('the first edit after countdown reload survives overtaking its clip report', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  await readyAndPreload(lena, ben);
  await duringCountdown(lena, ben, code);
  const { page } = ben;
  await page.route('**/api/action.php', route => route.continue());
  const clip = await holdNext(page, 'action', () => page.reload());
  expect(clip.request().postDataJSON()).toMatchObject({ action: 'clipLoaded', ok: true });
  try {
    await button(page, 'Ton aktivieren').click();
    await page.waitForResponse(async reply => reply.url().endsWith('/api/status.php')
      && (await reply.json()).state.phase === 'playing');
    const [early] = await Promise.all([page.waitForResponse('**/api/action.php'), pickNachtbus(page)]);
    expect(await early.json()).toMatchObject({ error: { code: 'window_not_ready' } });
    await expect(tip(page).getByRole('status')).toContainText('ausstehend');
  } finally {
    await clip.continue();
  }
  await expect(tip(page).getByRole('status')).toHaveText('Gesichert', { timeout: 1_000 });
  const current = currentRound(await ben.api.status(code));
  expect(current.myAnswers).toEqual({ title: current.options.title!.find(item => item.label === 'Nachtbus')!.id });
});

test('Ben can still edit while his second tab waits for audio and a fresh timed answer', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code, me } = await enterRoom(lena, ben);
  const state = await readyAndPreload(lena, ben);
  const startAt = await duringCountdown(lena, ben, code);
  await firstSound([lena, ben].map(({ page }) => ({ page, clipIndex: 0 })), startAt);
  const title = currentRound(state).options.title!.find(option => option.label === 'Nachtbus')!.id;
  await pickNachtbus(ben.page);
  await changeArtist(ben.page, title, 'Erste Band');

  const second = await ben.page.context().newPage();
  const [loaded] = await Promise.all([
    second.waitForResponse('**/api/action.php'), second.goto(roomURL(site.baseURL, code)),
  ]);
  expect((await loaded.json() as RoomResponse).state.me).toBe(me);
  await expect(artist(second)).toHaveValue('Erste Band');
  await expect(artist(second)).toBeDisabled();
  await expect(titles(second).getByRole('radio', { checked: true })).toBeDisabled();

  // This tab's poll predates both the edit in the first tab and its own audio gesture.
  const poll = await holdNext(second, 'status');
  const stale = await poll.fetch();
  await expect(ben.page.getByText('2 Spielfenster')).toBeVisible();
  await changeArtist(ben.page, title, 'Zweite Band');
  await button(second, 'Ton aktivieren').click();
  await expect(button(second, 'Ton aktivieren')).toBeHidden();
  const fresh = await holdNext(second, 'status', () => poll.fulfill({ response: stale }));
  try {
    await expect(artist(second)).toBeDisabled({ timeout: 1_000 });
    expect(await audioTrace(second)).toEqual([]);
  } finally {
    await fresh.continue();
  }
  await expect(artist(second)).toBeEditable();
  await expect(artist(second)).toHaveValue('Zweite Band');
  await expect(titles(second).getByRole('radio', { checked: true })).toHaveValue(title);
  expect(await audioTrace(ben.page)).toMatchObject([{ stops: [] }]);

  // A new save can reach the other window before it learns that its own edit failed.
  const interrupted = await holdNext(second, 'action', () => artist(second).fill('Verlorene Änderung'));
  try {
    await expect(tip(second).getByRole('status')).toContainText('ausstehend');
    await changeArtist(ben.page, title, 'Dritte Band');
    await expect(tip(second)).toContainText('Zuletzt bestätigt: Nachtbus · Dritte Band');
  } finally {
    await interrupted.abort('internetdisconnected');
  }
  await expect(artist(second)).toHaveValue('Dritte Band', { timeout: 2_000 });
  await expect(tip(second).getByRole('status')).toHaveText('Gesichert');
  await changeArtist(second, title, 'Neonhafen');
  await expect(artist(ben.page)).toHaveValue('Neonhafen');
  await expect(artist(lena.page)).toHaveValue('');

  const result = second.getByRole('region', { name: 'Treffer!' });
  await expect(result).toContainText('Ben gewinnt die Runde.', { timeout: 16_000 });
  await expectVisibleScores(ben.page, 0, 2);
  await second.reload();
  await expect(result).toContainText('Ben gewinnt die Runde.');
  await expectVisibleScores(second, 0, 2);
  expect(await audioTrace(second)).toEqual([]);
  expect(ben.clipRequests).toHaveLength(2);

  await clickAction(lena.page, 'Nächste Runde', 'advance');
  await expect(ben.page.getByText('Clip geladen: 2 von 2')).toBeVisible();
  await expect(ben.page.getByRole('listitem').filter({ hasText: 'Ben' })).toContainText('Ton fehlt');
  expect((await lena.api.status(code)).phase).toBe('preload');
  await button(second, 'Ton aktivieren').click();
  await duringCountdown(lena, ben, code);
});

test('Both browsers keep the same A/B/C/D options through a loop and re-entry at 8.5 seconds', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code, me } = await enterRoom(lena, ben);
  const fields = [['title', 'Songtitel'], ['artist', 'Interpret / Band'], ['year', 'Erscheinungsjahr']] as const;
  for (const [, name] of fields) {
    const choice = lena.page.getByRole('group', { name, exact: true }).getByRole('radio', { name: 'A/B/C/D' });
    await choice.click();
    await expect(choice).toBeChecked();
  }
  const state = await readyAndPreload(lena, ben, ['A/B/C/D', 'A/B/C/D', 'A/B/C/D']);
  const { options } = currentRound(state);
  const startAt = await duringCountdown(lena, ben, code);

  async function expectChoices(page: Page, confirmedTitle?: string) {
    for (const [category, name] of fields) {
      const radios = tip(page).getByRole('group', { name, exact: true }).getByRole('radio');
      await expect(radios).toHaveCount(4);
      const locked = category === 'title' && confirmedTitle !== undefined;
      expect(options[category]).toHaveLength(4);
      for (const [index, { id, label }] of options[category]!.entries()) {
        const radio = radios.nth(index);
        await expect(radio).toHaveAccessibleName(`${'ABCD'[index]} ${label}`);
        await expect(radio).toHaveValue(id);
        if (locked) {
          await expect(radio).toBeDisabled();
          await expect(radio).toBeChecked({ checked: id === confirmedTitle });
        } else {
          await expect(radio).toBeEnabled();
        }
      }
    }
  }

  await Promise.all([lena, ben].map(async ({ page }) => {
    await expectChoices(page);
    await afterNaturalLoop(page, 0);
    await expectChoices(page);
  }));
  const choice = titles(ben.page).getByRole('radio').first();
  await choice.click();
  await expect(tip(ben.page).getByRole('status')).toHaveText('Gesichert');
  await ben.page.waitForFunction(target => performance.timeOrigin + performance.now() >= target, startAt + 8_500);

  // A fresh poll can overtake this window’s clip confirmation after reload.
  const clip = await holdNext(ben.page, 'action', () => ben.page.reload());
  try {
    await expect(choice).toBeChecked();
    await expect(choice).toBeDisabled();
    const [status] = await Promise.all([
      ben.page.waitForResponse(response => response.url().endsWith('/api/status.php')
        && response.request().postDataJSON().audioEnabled),
      button(ben.page, 'Ton aktivieren').click(),
    ]);
    const { state: back } = await status.json() as RoomResponse;
    expect(back).toMatchObject({
      me, round: { id: currentRound(state).id, startAt, answerEndsAt: startAt + 15_000, myAnswers: { title: options.title![0].id } },
    });
    await expect(choice).toBeDisabled({ timeout: 1_000 });
    expect(await audioTrace(ben.page)).toEqual([]);
  } finally {
    await clip.continue();
  }
  await expectChoices(ben.page, options.title![0].id);
  await expect(tip(ben.page).getByRole('status')).toHaveText('Gesichert');
  await expect(tip(ben.page).getByRole('timer')).toHaveText(/Noch [1-7] s/);
  await expectVisibleScores(ben.page, 0, 0);
  await expect(tip(ben.page)).toBeHidden({ timeout: 9_000 });
  const [resumed] = await stopped(ben.page, 0);
  expect(resumed.start.loop).toBe(true);
  expect(resumed.start.offset).toBeLessThan(resumed.duration);
  const elapsed = (resumed.start.epochMs - startAt) / 1_000;
  const difference = Math.abs(resumed.start.offset - elapsed % resumed.duration);
  expect(Math.min(difference, resumed.duration - difference)).toBeLessThan(0.35);
  expect(Math.abs(elapsed + resumed.stops[0].contextTime - resumed.start.when - 15)).toBeLessThan(0.35);
});

test('the founder keeps her seat and immediately takes back control from the acting host', async ({ site }) => {
  const [lena, ben, carla] = await Promise.all([site.player(), site.player(), site.player()]);
  const { code, me: benId } = await enterRoom(lena, ben);
  const invite = roomURL(site.baseURL, code);
  await carla.page.goto(invite);
  await carla.page.getByRole('textbox', { name: 'Spitzname' }).fill('Carla');
  await clickAction(carla.page, 'Beitreten', 'join');

  const host = (page: Page) => page.getByRole('listitem').filter({ has: page.getByText('Host', { exact: true }) });
  const last = await lena.api.status(code);
  await lena.page.goto('about:blank');
  const seat = ben.page.getByRole('listitem').filter({ hasText: 'Lena' });
  await expect(seat.getByText('Offline')).toBeVisible({ timeout: 15_000 });
  await expect(host(ben.page)).toHaveText([/Lena/]);
  await expect(ben.page.getByRole('radio')).toHaveCount(0);

  await expect(host(ben.page)).toHaveText([/Ben/], { timeout: 20_000 });
  await expect(host(carla.page)).toHaveText([/Ben/]);
  const delegated = await carla.api.status(code);
  expect(delegated.serverTime - last.serverTime).toBeGreaterThanOrEqual(25_000);
  expect(delegated).toMatchObject({ founderId: last.me, hostId: benId });
  await expect(button(ben.page, 'Platz freigeben: Lena')).toHaveCount(0);
  await expect(carla.page.getByRole('radio')).toHaveCount(0);
  await ben.page.getByRole('radio', { name: '45 Sekunden' }).click();
  await expect(carla.page.getByText(/Zeitrunde.*45 Sekunden/)).toBeVisible();

  // Ben clicks while still host. Deliver his change only after Lena's first status request.
  await ben.page.route('**/api/action.php', async route => {
    await Promise.all([lena.page.waitForResponse('**/api/status.php'), lena.page.goto(invite)]);
    await route.continue();
  }, { times: 1 });
  const [late] = await Promise.all([
    ben.page.waitForResponse('**/api/action.php'),
    ben.page.getByRole('radio', { name: '30 Sekunden' }).click(),
  ]);
  expect(late.status()).toBe(403);
  expect(await late.json()).toMatchObject({ error: { code: 'host_only' } });
  for (const { page } of [lena, ben, carla]) {
    await expect(host(page)).toHaveText([/Lena/]);
    await expect(page.getByText(/Zeitrunde.*45 Sekunden/)).toBeVisible();
  }
  await expect(lena.page.getByRole('radio', { name: '45 Sekunden' })).toBeChecked();
  await expect(ben.page.getByRole('radio')).toHaveCount(0);
});

test('the host can free an offline seat and an invite still admits a replacement', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const joined = await enterRoom(lena, ben);
  const lobby = lena.page.getByRole('region', { name: 'Mitspielende' });
  const seat = lobby.getByRole('listitem').filter({ hasText: 'Ben' });
  const release = button(lena.page, 'Platz freigeben: Ben');
  const dialog = lena.page.getByRole('dialog', { name: 'Platz von Ben freigeben?' });
  const confirm = 'Ja, Platz freigeben';
  await expect(seat.getByText('Online', { exact: true })).toBeVisible();
  await expect(release).toHaveCount(0);

  const { state: last } = await clickAction(ben.page, 'Ton testen & bereit', 'ready');
  expect(last.players[1]).toMatchObject({ consented: true, ready: true });
  await ben.page.close();
  await expect(release).toBeVisible({ timeout: 15_000 });
  expect((await lena.api.status(joined.code)).serverTime - last.serverTime).toBeGreaterThanOrEqual(10_000);
  await release.click();
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('Spitzname');
  const cancel = dialog.getByRole('button', { name: 'Abbrechen' });
  await expect(cancel).toBeFocused();
  await cancel.click();
  await expect(dialog).toBeHidden();
  await expect(release).toBeFocused();
  expect((await lena.api.status(joined.code)).players[1]).toMatchObject({ id: joined.me, online: false });

  // Ben returns while the dialog is open. Hold Lena's poll so she confirms the old view.
  await release.click();
  await expect(dialog).toBeVisible();
  const poll = await holdNext(lena.page, 'status');
  try {
    expect((await ben.api.status(joined.code)).me).toBe(joined.me);
    const [late] = await Promise.all([
      lena.page.waitForResponse('**/api/action.php'),
      button(lena.page, confirm).click(),
    ]);
    expect(late.status()).toBe(409);
    expect(await late.json()).toMatchObject({ error: { code: 'player_online' } });
  } finally {
    await poll.continue();
  }
  await expect(lena.page.getByRole('alert')).toContainText('verbundenen Person');
  await expect(seat.getByText('Online', { exact: true })).toBeVisible();
  await expect(release).toHaveCount(0);

  await expect(release).toBeVisible({ timeout: 15_000 });
  await release.click();
  const { state: freed } = await clickAction(lena.page, confirm, 'removePlayer');
  expect(freed.players.map(player => player.nickname)).toEqual(['Lena']);
  await expect(seat).toHaveCount(0);

  const carla = await site.player();
  await carla.page.goto(roomURL(carla.api.baseURL, joined.code));
  await carla.page.getByRole('textbox', { name: 'Spitzname' }).fill('Carla');
  const { state: refilled } = await clickAction(carla.page, 'Beitreten', 'join');
  expect(refilled.players.map(player => player.nickname)).toEqual(['Lena', 'Carla']);
  expect(refilled.me).not.toBe(joined.me);
  expect(refilled.players[1]).toMatchObject({ id: refilled.me, score: 0, consented: false, ready: false });
  expect(refilled).toMatchObject({ round: null, previousReveal: null });
  await expect(lobby.getByText('Carla', { exact: true })).toBeVisible();
});

for (const [edit, winner] of [['Andere Band', 'Lena'], ['Neon Hafen', 'Ben']] as const) {
  test(`a mixed round rewards ${winner} after Ben changes the band to “${edit}” at second 7`, async ({ site }) => {
    const [lena, ben] = await Promise.all([site.player(), site.player()]);
    const { code } = await enterRoom(lena, ben);
    const state = await readyAndPreload(lena, ben);
    const title = currentRound(state).options.title!.find(option => option.label === 'Nachtbus')!.id;
    const start = await duringCountdown(lena, ben, code);
    await firstSound([lena, ben].map(({ page }) => ({ page, clipIndex: 0 })), start);
    await Promise.all([pickNachtbus(lena.page), pickNachtbus(ben.page)]);
    await expect(artist(ben.page)).not.toHaveAttribute('enterkeyhint', 'send');

    for (const [second, page, band] of [
      [3, ben.page, 'Neonhafen'],
      [7, ben.page, edit],
      [9, lena.page, 'Neonhafen'],
      [12, ben.page, '  NEONHAFEN  '],
    ] as const) {
      await expect(tip(page).getByRole('timer')).toHaveText(`Noch ${15 - second} s`);
      await changeArtist(page, title, band);
    }

    for (const { page } of [lena, ben]) {
      const reveal = page.getByRole('region', { name: 'Treffer!' });
      await expect(reveal).toContainText(`${winner} gewinnt die Runde.`);
      await expectVisibleScores(page, 2, 2);
    }
  });
}

async function expectNachtbusTip(page: Page, band: string, feedback: string) {
  const result = page.getByRole('region', { name: 'Treffer!' });
  const mine = result.getByRole('group', { name: 'Nur für dich' });
  await expect(mine.getByText(feedback, { exact: true })).toBeVisible();
  await expect(mine.getByText('Nachtbus', { exact: true })).toBeVisible();
  await expect(mine.getByText(band, { exact: true })).toBeVisible();
  await expect(mine.getByText('Erscheinungsjahr')).toHaveCount(0);
  await expect(tip(page)).toBeHidden();
}

for (const [benBand, verdict, feedback] of [
  ['Eine andere Band', 'wrong', 'Falsch'],
  ['Neon Hafen', 'late', 'Richtig, aber zu spät'],
] as const) {
  test(`Nachtbus loops until the shared deadline: Lena wins once and Ben sees “${feedback}”`, async ({ site }, info) => {
    const [lena, ben] = await Promise.all([site.player(), site.player()]);
    expect(lena.api.csrf).not.toBe(ben.api.csrf);

    const start = await test.step('Both browsers receive Nachtbus as the first clip', async () => {
      const lobby = await enterRoom(lena, ben);
      expect(lobby.rules).toEqual({ title: 'choice', artist: 'text', year: 'off' });
      expect(lobby.answerSeconds).toBe(15);
      for (const { page } of [lena, ben]) {
        await expect(page.getByText(/Zeitrunde.*15 Sekunden/)).toBeVisible();
      }
      const [hostClip, guestClip, state] = await Promise.all([
        lena.page.waitForResponse(/\/api\/clip\.php\?/),
        ben.page.waitForResponse(/\/api\/clip\.php\?/),
        readyAndPreload(lena, ben),
      ]);
      expect(currentRound(state).number).toBe(1);
      const [song, guestSong] = await Promise.all([hostClip, guestClip].map(async response => {
        expect(response.ok()).toBe(true);
        return songForClip(await response.body());
      }));
      expect(song, 'Use tests/e2e/config.e2e.php on the isolated PHP site')
        .toMatchObject({ title: 'Nachtbus', artist: 'Neonhafen', releaseYear: 2014 });
      expect(guestSong).toEqual(song);
      return { state, song };
    });

    const { code: room } = start.state;
    const round = currentRound(start.state);
    const options = round.options.title!;
    expect(new Set(options.map(({ label }) => label)).size).toBe(4);
    expect(new Set(options.map(({ id }) => id)).size).toBe(4);
    const nachtbus = options.find(({ label }) => label === 'Nachtbus')!;

    const scheduled = await duringCountdown(lena, ben, room);
    await firstSound([{ page: lena.page, clipIndex: 0 }, { page: ben.page, clipIndex: 0 }], scheduled);
    for (const { page } of [lena, ben]) {
      expect((await audioTrace(page))[0].duration).toBeCloseTo(4.58, 2);
      const choices = titles(page).getByRole('radio');
      await expect(choices).toHaveCount(4);
      for (const [index, { id, label }] of options.entries()) {
        await expect(choices.nth(index)).toHaveAccessibleName(`${'ABCD'[index]} ${label}`);
        await expect(choices.nth(index)).toHaveValue(id);
      }
      await expect(artist(page)).toBeEditable();
      await expect(year(page)).toHaveCount(0);
      await expect(tip(page).getByRole('group', { name: 'Erscheinungsjahr' })).toHaveCount(0);
      await expect(button(page, 'Tipp abgeben')).toHaveCount(0);
      await expect(tip(page).getByRole('timer', { name: 'Verbleibende Antwortzeit' })).toBeVisible();
    }

    await test.step('Ben keeps both fields through a native loop without a verdict', async () => {
      await pickNachtbus(ben.page);
      await changeArtist(ben.page, nachtbus.id, 'Eine andere Band');
      await expect(tip(ben.page).getByRole('status')).toContainText(/gesichert/i);
      await expect(wrongTip(lena.page)).toBeHidden();
      await expect(tip(lena.page).getByRole('status')).toHaveText('Automatische Abgabe');
      await expect(artist(lena.page)).toHaveValue('');

      await Promise.all([afterNaturalLoop(lena.page, 0), afterNaturalLoop(ben.page, 0)]);
      await expect(titles(ben.page).getByRole('radio', { name: /Nachtbus$/ })).toBeChecked();
      await expect(artist(ben.page)).toHaveValue('Eine andere Band');
      await Promise.all([expectVisibleScores(lena.page, 0, 0), expectVisibleScores(ben.page, 0, 0)]);
    });

    const atSecond = (page: Page, second: number) => expect.poll(
      () => tip(page).getByRole('timer').textContent(), { intervals: [100] },
    ).toBe(`Noch ${15 - second} s`);
    await test.step('Lena’s complete hit at second 6 leaves the music and scores unchanged', async () => {
      await atSecond(lena.page, 6);
      await pickNachtbus(lena.page);
      await changeArtist(lena.page, nachtbus.id, ' neonhafen ');
      await expect(tip(lena.page).getByRole('status')).toHaveText('Gesichert');
      if (verdict === 'late') {
        await atSecond(ben.page, 9);
        await changeArtist(ben.page, nachtbus.id, benBand);
      }
      await Promise.all([lena, ben].map(async ({ page }) => {
        await afterNaturalLoop(page, 0, 2);
        await expect(artist(page)).toBeEditable();
        await expect(tip(page).getByRole('status')).toHaveText('Gesichert');
        await expect(page.getByText(/\b(?:richtig|falsch|Treffer|unvollständig)\b/i)).toHaveCount(0);
        await expectVisibleScores(page, 0, 0);
      }));
    });

    const guestPoints = verdict === 'late' ? 2 : 1;
    const { result, lateEdit } = await test.step('A late edit and reload preserve both scores without replaying Nachtbus', async () => {
      await atSecond(ben.page, 13);
      const edit = await holdNext(ben.page, 'action', () => artist(ben.page).fill('Neonhafen'));
      const lateEdit = edit.request().postDataJSON();
      try {
        expect(lateEdit).toMatchObject({
          action: 'guess', room, roundId: round.id, changeId: expect.stringMatching(/^[A-Za-z0-9_-]{1,64}$/),
          answers: { title: nachtbus.id, artist: 'Neonhafen' },
        });
        await expect(tip(ben.page).getByRole('status')).toContainText('ausstehend');
        await expect(tip(ben.page)).toContainText(`Zuletzt bestätigt: Nachtbus · ${benBand}`);
        await Promise.all([lena, ben].map(({ page }) => expect(page.getByRole('region', { name: 'Treffer!' })).toBeVisible()));
        await expect(button(lena.page, 'Nächste Runde')).toBeDisabled();
        await expect(button(ben.page, 'Nächste Runde')).toBeHidden();
      } finally {
        await edit.continue();
      }
      const response = await edit.request().response();
      expect(response?.ok()).toBe(true);
      const late = await response!.json() as RoomResponse;
      const solved = await lena.api.status(room);
      const host = currentRound(solved);
      const guest = currentRound(late.state);
      expect(solved.serverTime).toBeGreaterThanOrEqual(scheduled + 15_000);
      expect(host.answerEndsAt).toBe(scheduled + 15_000);
      expect(host.advanceAt).toBeGreaterThanOrEqual(scheduled + 20_000);
      expect(late.guess).toBe('closed');
      expect(guest.reveal).toEqual(host.reveal);
      expect(guest.myAnswers).toEqual({ title: nachtbus.id, artist: benBand });
      expect(guest.myFeedback).toBe(verdict);
      expect(host.myAnswers).toEqual({ title: nachtbus.id, artist: ' neonhafen ' });
      expect(host.myFeedback).toBe('correct');
      expect(scores(late.state)).toEqual({ Lena: 2, Ben: guestPoints });

      const [clips] = await Promise.all([
        recordStops(lena, ben, info),
        ...[lena, ben].map(({ page }) => expectReveal(page, 'Nachtbus', 'Neonhafen', start.song.releaseYear, 2, guestPoints)),
      ]);
      for (const clip of clips) {
        const elapsed = clip.stops[0].contextTime - clip.start.when;
        expect(Math.abs(elapsed - 15), 'Nachtbus stops at the shared deadline').toBeLessThan(0.35);
      }
      await expectNachtbusTip(lena.page, 'neonhafen', 'Richtig');
      await expectNachtbusTip(ben.page, benBand, feedback);
      await expect(lena.page.getByText(benBand, { exact: true })).toHaveCount(0);
      await expect(lena.page.getByText(feedback, { exact: true })).toHaveCount(0);
      await expect(ben.page.getByText('neonhafen', { exact: true })).toHaveCount(0);
      await expect(ben.page.getByText('Richtig', { exact: true })).toHaveCount(0);
      await ben.page.reload();
      await expectReveal(ben.page, 'Nachtbus', 'Neonhafen', start.song.releaseYear, 2, guestPoints);
      await expectNachtbusTip(ben.page, benBand, feedback);
      await ben.page.waitForResponse(response =>
        new URL(response.url()).pathname.endsWith('/api/status.php') && response.ok(), { timeout: 6_000 });
      const [hostAfter, guestAfter] = await Promise.all([lena.api.status(room), ben.api.status(room)]);
      expectSameTimedResult(hostAfter, solved);
      expectSameTimedResult(guestAfter, late.state);
      expect(await audioTrace(ben.page)).toEqual([]);
      for (const player of [lena, ben]) expectLocalClips(player, room, [round.id]);
      return { result: host, lateEdit };
    });

    await test.step('Both browsers schedule the second common start', async () => {
      await expect(button(lena.page, 'Nächste Runde')).toBeEnabled();
      const { state } = await clickAction(lena.page, 'Nächste Runde', 'advance');
      expect(state.serverTime).toBeGreaterThanOrEqual(result.advanceAt!);
      expect(state.previousReveal).toEqual({ roundId: round.id, roundNumber: 1, ...result.reveal });
      const second = currentRound(state);
      expect(second.number).toBe(2);
      expect(second.id).not.toBe(round.id);
      // Reloading loses the tab's prior audio gesture, not Ben's membership or score.
      await button(ben.page, 'Ton aktivieren').click();
      const scheduled = await duringCountdown(lena, ben, room);
      await firstSound([{ page: lena.page, clipIndex: 1 }, { page: ben.page, clipIndex: 0 }], scheduled);
      const stale = await ben.api.action(lateEdit);
      expect(stale.guess).toBe('closed');
      expect(stale.state.previousReveal).toEqual(state.previousReveal);
      expect(scores(stale.state)).toEqual({ Lena: 2, Ben: guestPoints });
      expect(currentRound(stale.state)).toMatchObject({ id: second.id, startAt: scheduled, myAnswers: null, reveal: null });
      expect(currentRound(stale.state).myFeedback).toBeUndefined();
      await Promise.all([lena, ben].map(async ({ page }) => {
        await expect(artist(page)).toHaveValue('');
        await expect(titles(page).getByRole('radio', { checked: true })).toHaveCount(0);
        await expect(titles(page).getByRole('radio').first()).toBeEnabled();
        await expectVisibleScores(page, 2, guestPoints);
      }));
      for (const player of [lena, ben]) expectLocalClips(player, room, [round.id, second.id]);
      const [hostTrace, guestTrace] = await Promise.all([audioTrace(lena.page), audioTrace(ben.page)]);
      expect(hostTrace).toHaveLength(2);
      expect(guestTrace).toHaveLength(1);
      await info.attach('Web Audio — second common start', {
        body: JSON.stringify({ serverStartAt: scheduled, Lena: hostTrace[1], Ben: guestTrace[0] }, null, 2),
        contentType: 'application/json',
      });
    });
  });
}

test('Ben can read a missed reveal while guessing the next song without replaying the old clip', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code: room, hostId } = await enterRoom(lena, ben);
  const first = await preloadInputRound(lena, ben);
  const { id: roundId } = currentRound(first);
  await expect(artist(ben.page)).toBeEditable();
  await ben.page.context().setOffline(true);
  await expect(ben.page.getByRole('alert')).toContainText('Verbindung ist unterbrochen');
  await stopped(ben.page, 0);

  await artist(lena.page).fill('Neonhafen');
  expect((await submitTip(lena.page)).guess).toBe('won');
  await delay(124);
  const advance = button(lena.page, 'Nächste Runde');
  await expect(advance).toBeDisabled();
  const early = await lena.api.rawAction({ action: 'advance', room, roundId });
  expect(early.status()).toBe(409);
  expect(await early.json()).toMatchObject({ error: { code: 'reveal_too_early' } });
  await early.dispose();
  await expectReveal(lena.page, 'Nachtbus', 'Neonhafen', 2014, 1);
  await expect(advance).toBeEnabled();
  const { state: next } = await clickAction(lena.page, 'Nächste Runde', 'advance');
  expect(next.phase).toBe('preload');
  await ben.page.context().setOffline(false);

  const summary = ben.page.getByText('Letzte Auflösung · Runde 1', { exact: true });
  await expect(summary).toBeVisible();
  await summary.click();
  const history = ben.page.getByRole('group', { name: 'Letzte Auflösung', exact: true });
  await expect(history).toContainText('Lena gewinnt die Runde.');
  await expect(history).toContainText('+1 Punkt');
  for (const text of ['Nachtbus', 'Neonhafen', '2014']) {
    await expect(history.getByText(text, { exact: true })).toBeVisible();
  }
  await expect(artist(ben.page)).toBeEditable();
  await expect(artist(ben.page)).toHaveValue('');
  await expectVisibleScores(ben.page, 1, 0);
  const playing = await ben.api.status(room);
  expect(playing.previousReveal).toEqual({
    roundId, roundNumber: 1, winnerId: hostId, winnerNickname: 'Lena', points: 1,
    title: 'Nachtbus', artist: 'Neonhafen', releaseYear: 2014,
    awards: [{ id: hostId, nickname: 'Lena', points: 1 }, { id: playing.me, nickname: 'Ben', points: 0 }],
  });
  expect(currentRound(playing)).toMatchObject({ number: 2, reveal: null, advanceAt: null });
  expect(JSON.stringify(playing)).not.toMatch(/Kreisellicht|Lot & Leinen|clipFile|correctOptions|artistAliases/);
  expectLocalClips(ben, room, [roundId, currentRound(next).id]);
  expect(await audioTrace(ben.page)).toHaveLength(2);
});

async function expectInputWin(lena: PlayerBrowser, ben: PlayerBrowser, info: TestInfo,
  song: Awaited<ReturnType<typeof songForRound>>, points: number) {
  await Promise.all([lena, ben].map(async ({ page }) => {
    await expect(page.getByRole('region', { name: 'Treffer!' })).toBeVisible();
    expect((await audioTrace(page))[0].stops, 'Audio must stop by the time the result appears').toHaveLength(1);
    await expectReveal(page, song.title, song.artist, song.releaseYear, points);
  }));
  return recordStops(lena, ben, info);
}

test('Pure year mode keeps the same audio and editable year after multiple incorrect years',
  async ({ site }, info) => {
    const [lena, ben] = await Promise.all([site.player(), site.player()]);
    const lobby = await enterRoom(lena, ben);
    const rule = (category: string, mode: string) => lena.page.getByRole('group', { name: category, exact: true })
      .getByRole('radio', { name: mode, exact: true });
    for (const [category, mode] of [['Erscheinungsjahr', 'Eingabe'], ['Songtitel', 'Aus'], ['Interpret / Band', 'Aus']]) {
      await rule(category, mode).click();
      await expect(rule(category, mode)).toBeChecked();
    }
    await rule('Erscheinungsjahr', 'Aus').click();
    await expect(lena.page.getByText('Mindestens eine Kategorie muss aktiv bleiben.', { exact: true })).toBeVisible();
    await expect(rule('Erscheinungsjahr', 'Eingabe')).toBeChecked();

    const state = await readyAndPreload(lena, ben, ['Aus', 'Aus', 'Eingabe']);
    expect(state.rules).toEqual({ title: 'off', artist: 'off', year: 'text' });
    const song = await songForRound(ben.api, state);
    const scheduled = await duringCountdown(lena, ben, lobby.code);
    await firstSound([{ page: lena.page, clipIndex: 0 }, { page: ben.page, clipIndex: 0 }], scheduled);
    for (const { page } of [lena, ben]) {
      await expect(tip(page).getByRole('radio')).toHaveCount(0);
      await expect(tip(page).getByRole('textbox')).toHaveCount(1);
      await expect(year(page)).toBeEditable();
      await expect(year(page)).toHaveAttribute('inputmode', 'numeric');
    }
    const wrongYears = [1997, 1998, 1999].filter(value => value !== song.releaseYear).slice(0, 2);
    for (const value of wrongYears) {
      await year(ben.page).fill(String(value));
      const wrong = await submitTip(ben.page);
      expect(wrong.guess).toBe('wrong');
      expect(wrong.state.phase).toBe('playing');
      expect(scores(wrong.state)).toEqual({ Lena: 0, Ben: 0 });
      await expect(wrongTip(ben.page)).toBeVisible();
      await expect(wrongTip(lena.page)).toBeHidden();
      await expect(year(ben.page)).toBeEditable();
      await expect(button(ben.page, 'Tipp abgeben')).toBeEnabled();
    }
    await Promise.all([afterNaturalLoop(lena.page, 0, 2), afterNaturalLoop(ben.page, 0, 2)]);
    await expect(year(ben.page)).toHaveValue(String(wrongYears[1]));
    await expect(year(ben.page)).toBeEditable();
    await expect(wrongTip(lena.page)).toBeHidden();
    await expect(button(ben.page, 'Tipp abgeben')).toBeEnabled();
    await Promise.all([expectVisibleScores(lena.page, 0, 0), expectVisibleScores(ben.page, 0, 0)]);

    await year(lena.page).fill(String(song.releaseYear));
    expect((await submitTip(lena.page)).guess).toBe('won');
    const clips = await expectInputWin(lena, ben, info, song, 1);
    for (const clip of clips) {
      expect(clip.stops[0].contextTime - clip.start.when, 'The same source plays through two loops').toBeGreaterThan(2 * clip.duration);
    }
    for (const { page } of [lena, ben]) {
      const personal = page.getByRole('group', { name: 'Nur für dich' });
      const mine = page === lena.page ? song.releaseYear : wrongYears[1];
      const other = page === lena.page ? wrongYears[1] : song.releaseYear;
      await expect(personal).toContainText(`Erscheinungsjahr: ${mine}`);
      await page.reload();
      await expect(personal).toContainText(page === lena.page ? 'Richtig' : 'Falsch');
      await expect(personal).toContainText(`Erscheinungsjahr: ${mine}`);
      await expect(personal).not.toContainText(String(other));
    }
    for (const player of [lena, ben]) expectLocalClips(player, lobby.code, [currentRound(state).id]);
  });

test('Only a complete title, artist and year in a single input guess win three points',
  async ({ site }, info) => {
    const [lena, ben] = await Promise.all([site.player(), site.player()]);
    const { code } = await enterRoom(lena, ben);
    for (const name of ['Songtitel', 'Erscheinungsjahr']) {
      const input = lena.page.getByRole('group', { name, exact: true }).getByRole('radio', { name: 'Eingabe' });
      await input.click();
      await expect(input).toBeChecked();
    }
    const state = await readyAndPreload(lena, ben, ['Eingabe', 'Eingabe', 'Eingabe']);
    expect(state.rules).toEqual({ title: 'text', artist: 'text', year: 'text' });
    const song = await songForRound(ben.api, state);
    expect(song).toMatchObject({ title: 'Nachtbus', artist: 'Neonhafen', releaseYear: 2014 });
    const scheduled = await duringCountdown(lena, ben, code);
    await firstSound([{ page: lena.page, clipIndex: 0 }, { page: ben.page, clipIndex: 0 }], scheduled);

    const title = tip(lena.page).getByRole('textbox', { name: 'Songtitel' });
    for (const [name, band, value] of [
      ['Nacht Bus', '', ''],
      ['', 'Neon Hafen', '2014'],
      ['Nacht Bus', 'Neon Hafen', '14'],
      ['Nacht Bus', 'Neon Hafen', '2013'],
    ]) {
      await title.fill(name);
      await artist(lena.page).fill(band);
      await year(lena.page).fill(value);
      const attempt = await submitTip(lena.page);
      expect(attempt.guess).toBe('wrong');
      expect(attempt.state.phase).toBe('playing');
      expect(scores(attempt.state)).toEqual({ Lena: 0, Ben: 0 });
      await expect(wrongTip(lena.page)).toBeVisible();
      await expect(wrongTip(ben.page)).toBeHidden();
    }

    await year(lena.page).fill('2014');
    const [submission, result] = await Promise.all([
      lena.page.waitForRequest('**/api/action.php'),
      submitTip(lena.page),
    ]);
    expect(submission.postDataJSON().answers).toEqual({ title: 'Nacht Bus', artist: 'Neon Hafen', year: '2014' });
    expect(result.guess).toBe('won');
    expect(scores(result.state)).toEqual({ Lena: 3, Ben: 0 });
    await expectInputWin(lena, ben, info, song, 3);
  });

test('Ben restores audio while reconnecting without replaying the round Lena solved', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code: room, me } = await enterRoom(lena, ben);
  const state = await preloadInputRound(lena, ben);
  const song = await songForRound(lena.api, state);
  await ben.page.waitForResponse(async response => response.url().endsWith('/api/status.php')
    && response.ok() && (await response.json()).state.phase === 'playing');
  await expect(artist(ben.page)).toBeEditable();

  await ben.page.context().setOffline(true);
  await expect(ben.page.getByRole('alert')).toContainText('Verbindung ist unterbrochen');
  await suspendAudio(ben.page);
  const enable = button(ben.page, 'Ton aktivieren');
  await expect(enable).toBeVisible();
  await artist(lena.page).fill(song.artist);
  expect((await submitTip(lena.page)).guess).toBe('won');

  let release!: () => void;
  const held = new Promise<void>(resolve => { release = resolve; });
  await ben.page.route('**/api/status.php', async route => {
    const response = await route.fetch();
    await held;
    await route.fulfill({ response });
  }, { times: 1 });
  try {
    await Promise.all([ben.page.waitForRequest('**/api/status.php'), ben.page.context().setOffline(false)]);
    await enable.click();
    await expect(enable).toBeHidden();
    const trace = await audioTrace(ben.page);
    expect(trace).toHaveLength(1);
    expect(trace[0].contextState).toBe('running');
    expect(trace[0].stops).toHaveLength(1);
    await expect(artist(ben.page)).toBeDisabled();
    await expect(button(ben.page, 'Tipp abgeben')).toBeDisabled();
  } finally {
    release();
  }

  await expectReveal(ben.page, song.title, song.artist, song.releaseYear, 1);
  expect(await audioTrace(ben.page)).toHaveLength(1);
  await ben.page.reload();
  await expectReveal(ben.page, song.title, song.artist, song.releaseYear, 1);
  expect((await ben.api.status(room)).me).toBe(me);
  expectLocalClips(ben, room, [currentRound(state).id]);
  expect(await audioTrace(ben.page)).toEqual([]);
});
