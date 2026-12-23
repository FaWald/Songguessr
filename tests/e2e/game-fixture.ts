import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { expect, test as playwrightTest } from '@playwright/test';
import type { APIResponse, BrowserContext, BrowserContextOptions, Page } from '@playwright/test';
import type { RoomResponse, RoomState, SessionResponse } from '../../src/protocol';
import type { Action } from '../../src/songGuessrApi';
import { installAudioProbe } from './web-audio';

export { expect };

export function roomURL(baseURL: string, room: string) {
  return new URL(`?${new URLSearchParams({ raum: room })}`, baseURL).href;
}

function clipURL(baseURL: string, room: string, roundId: string) {
  return new URL(`api/clip.php?${new URLSearchParams({ room, roundId })}`, baseURL);
}

async function assertOk(response: APIResponse) {
  if (!response.ok()) {
    throw new Error(`${response.url()} returned ${response.status()}: ${await response.text()}`);
  }
}

async function json<T>(response: APIResponse): Promise<T> {
  try {
    await assertOk(response);
    return await response.json() as T;
  } finally {
    await response.dispose();
  }
}

export class GameApi {
  private window: { windowId?: string; windowVersion?: number } = {};

  private constructor(
    readonly context: BrowserContext,
    readonly baseURL: string,
    readonly csrf: string,
    private readonly cookie?: string,
  ) {}

  static async connect(context: BrowserContext, baseURL: string, cookie?: string) {
    const response = await context.request.get(new URL('api/session.php', baseURL).href, {
      headers: cookie ? { Cookie: cookie } : undefined, maxRedirects: 0,
    });
    const session = await json<SessionResponse>(response);
    expect(session.demo, 'Use the provisioned site with the local demo catalog').toBe(true);
    expect(session.csrf).toBeTruthy();
    return new GameApi(context, baseURL, session.csrf, cookie);
  }

  followPage(page: Page) {
    // API checks on behalf of this page must not introduce an extra connected tab.
    page.on('request', request => {
      if (request.method() === 'POST' && /\/api\/(action|status)\.php$/.test(request.url())) {
        const { windowId, windowVersion } = request.postDataJSON();
        Object.assign(this.window, { windowId, windowVersion });
      }
    });
  }

  async onRaceServer() {
    const target = process.env.SONGGUESSR_E2E_RACE_URL;
    if (!target) return this;

    const url = new URL(target);
    const primary = new URL(this.baseURL);
    const loopback = new Set(['127.0.0.1', 'localhost', '[::1]']);
    url.pathname = `${url.pathname.replace(/\/+$/, '')}/`;
    expect(url.protocol).toBe(primary.protocol);
    expect(url.hostname === primary.hostname || (loopback.has(url.hostname) && loopback.has(primary.hostname)),
      'Share the PHP session cookie only with a second listener on the same host').toBe(true);
    expect(url.origin, 'Race URL must use a separate listener').not.toBe(primary.origin);
    const cookies = await this.context.cookies(new URL('api/action.php', this.baseURL).href);
    expect(cookies.length).toBeGreaterThan(0);
    const peer = await GameApi.connect(this.context, url.href,
      cookies.map(({ name, value }) => `${name}=${value}`).join('; '));
    expect(peer.csrf, 'The race listener must use the same PHP session storage').toBe(this.csrf);
    peer.window = this.window;
    return peer;
  }

  private post(endpoint: string, data: object) {
    return this.context.request.post(new URL(endpoint, this.baseURL).href, {
      maxRedirects: 0,
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': this.csrf,
        ...(this.cookie ? { Cookie: this.cookie } : {}),
      },
      data: { ...this.window, ...data },
    });
  }

  rawAction(action: Action) {
    return this.post('api/action.php', action);
  }

  rawStatus(room: string) {
    return this.post('api/status.php', { room });
  }

  async status(room: string) {
    return (await json<RoomResponse>(await this.rawStatus(room))).state;
  }

  async action(action: Action) {
    return json<RoomResponse>(await this.rawAction(action));
  }

  clip(room: string, roundId: string) {
    return this.context.request.get(clipURL(this.baseURL, room, roundId).href, { maxRedirects: 0 });
  }
}

interface DemoSong {
  title: string;
  artist: string;
  releaseYear: number;
  clipFile: string;
}

const sha256 = (bytes: Buffer) => createHash('sha256').update(bytes).digest('hex');
let demoCatalog: Promise<Map<string, DemoSong>> | undefined;

export function demoClips() {
  return demoCatalog ??= (async () => {
    const file = new URL('../../private/catalog.demo.json', import.meta.url);
    const directory = new URL('./demo-clips/', file);
    const songs = JSON.parse(await readFile(file, 'utf8')) as DemoSong[];
    const entries = await Promise.all(songs.map(async song => {
      const bytes = await readFile(new URL(encodeURIComponent(song.clipFile), directory));
      return [sha256(bytes), song] as const;
    }));
    const clips = new Map(entries);
    expect(clips.size, 'The demo clips must have distinct bytes').toBe(songs.length);
    return clips;
  })();
}

export function currentRound(state: RoomState) {
  if (!state.round) throw new Error(`Room ${state.code} has no round in phase ${state.phase}`);
  return state.round;
}

export const lobbyTimer = (page: Page) => page.getByRole('timer', { name: 'Sekunden bis zum Spielstart' });

const clockOffsets = new WeakMap<BrowserContext, number>();

async function advanceClock(context: BrowserContext, ms: number) {
  const offset = (clockOffsets.get(context) ?? 0) + ms;
  clockOffsets.set(context, offset);
  // Shift monotonic samples with the fixture server, keeping the native audio clock and timers running.
  const advance = (step: number) => {
    const now = performance.now.bind(performance);
    performance.now = () => now() + step;
  };
  await Promise.all([
    context.setExtraHTTPHeaders({ 'X-SongGuessr-Test-Offset': String(offset) }),
    context.addInitScript(advance, ms),
    ...context.pages().map(page => page.evaluate(advance, ms)),
  ]);
}

/** Advance both sides of a long wait. Only connected windows send heartbeats between steps. */
export async function advanceRoomTime(room: string, ms: number, connected: GameApi[], offline: GameApi[] = []) {
  const contexts = [...new Set([...connected, ...offline].map(api => api.context))];
  while (ms > 0) {
    const step = Math.min(ms, 7_500);
    await Promise.all(contexts.map(context => advanceClock(context, step)));
    await Promise.all(connected.map(api => api.status(room)));
    ms -= step;
  }
}

/** After consent, advance each browser once per step and keep every window connected. */
export async function firstPreload(room: string, windows: GameApi[]) {
  const contexts = [...new Set(windows.map(api => api.context))];
  const poll = () => Promise.all(windows.map(api => api.status(room)));
  const [lobby] = await poll();
  expect(lobby.phase).toBe('lobby');
  expect(lobby.lobbyEndsAt).toBeGreaterThan(lobby.serverTime);
  await Promise.all(contexts.map(context => advanceClock(context, 7_500)));
  for (const state of await poll()) {
    expect(state.lobbyEndsAt).toBe(lobby.lobbyEndsAt);
    expect(state.serverTime - lobby.serverTime, 'Use tests/e2e/config.e2e.php on the isolated PHP site')
      .toBeGreaterThanOrEqual(7_500);
  }
  await Promise.all(contexts.map(context => advanceClock(context, 7_500)));
  const states = await poll();
  for (const state of states) {
    expect(state.phase).toBe('preload');
    expect(state.lobbyEndsAt).toBeNull();
    expect(currentRound(state)).toMatchObject({ id: currentRound(states[0]).id, number: 1, startAt: null });
  }
  return states[0];
}

export async function waitForFirstPreload(page: Page) {
  const response = await page.waitForResponse(async reply => reply.url().endsWith('/api/status.php')
    && reply.ok() && (await reply.json() as RoomResponse).state.phase === 'preload', { timeout: 22_000 });
  const { state } = await response.json() as RoomResponse;
  expect(state.lobbyEndsAt).toBeNull();
  expect(currentRound(state)).toMatchObject({ number: 1, startAt: null });
  return state;
}

export async function songForClip(bytes: Buffer) {
  const song = (await demoClips()).get(sha256(bytes));
  if (!song) throw new Error('Current clip did not match the project’s private demo fixture');
  return song;
}

export async function songForRound(api: GameApi, state: RoomState) {
  const response = await api.clip(state.code, currentRound(state).id);
  try {
    await assertOk(response);
    return songForClip(await response.body());
  } finally {
    await response.dispose();
  }
}

export const scores = (state: RoomState) =>
  Object.fromEntries(state.players.map(({ nickname, score }) => [nickname, score]));

export function expectSameTimedResult(actual: RoomState, expected: RoomState) {
  // Reload resets audio, so the option to finish early can change for either player.
  const result = (state: RoomState) => {
    const { earlyFinishAt, earlyFinishAsHost, earlyFinishTarget, ...scoredRound } = currentRound(state);
    return scoredRound;
  };
  expect(actual.me).toBe(expected.me);
  expect(actual.phase).toBe('reveal');
  expect(result(actual)).toEqual(result(expected));
  expect(scores(actual)).toEqual(scores(expected));
}

export interface PlayerBrowser {
  page: Page;
  api: GameApi;
  clipRequests: URL[];
  clipResponses: URL[];
}

export async function clickAction(page: Page, name: string, action: Action['action']) {
  const [response] = await Promise.all([
    page.waitForResponse(response => {
      const request = response.request();
      return request.method() === 'POST' && new URL(request.url()).pathname.endsWith('/api/action.php')
        && request.postDataJSON()?.action === action;
    }, { timeout: 10_000 }),
    page.getByRole('button', { name, exact: true }).click(),
  ]);
  expect(response.ok(), `${action}: ${response.status()}`).toBe(true);
  return await response.json() as RoomResponse;
}

export async function enterRoom(lena: PlayerBrowser, ben: PlayerBrowser) {
  await lena.page.goto(lena.api.baseURL);
  await lena.page.getByRole('textbox', { name: 'Spitzname' }).fill('Lena');
  const { state: created } = await clickAction(lena.page, 'Raum erstellen', 'create');
  expect(created.hostId).toBe(created.me);
  const invite = lena.page.getByRole('textbox', { name: 'Einladungslink' });
  await expect(invite).toHaveValue(roomURL(lena.api.baseURL, created.code));
  await expect(lobbyTimer(lena.page)).toHaveCount(0);

  await ben.page.goto(await invite.inputValue());
  await expect(ben.page.getByRole('textbox', { name: /^Raumcode/ })).toHaveValue(created.code);
  await ben.page.getByRole('textbox', { name: 'Spitzname' }).fill('Ben');
  const { state: joined } = await clickAction(ben.page, 'Beitreten', 'join');
  expect(joined.code).toBe(created.code);
  expect(joined.me).not.toBe(created.me);
  expect(joined.players.map(player => player.nickname)).toEqual(['Lena', 'Ben']);
  return joined;
}

export async function readyBoth(lena: PlayerBrowser, ben: PlayerBrowser, modes = ['A/B/C/D', 'Eingabe', 'Aus']) {
  await expect(ben.page.getByRole('definition')).toHaveText(modes);
  const replies = await Promise.all([lena, ben].map(({ page }) =>
    clickAction(page, 'Ton testen & bereit', 'ready')));
  for (const { state } of replies) {
    expect(state.players.find(player => player.id === state.me)?.ready).toBe(true);
  }
  await Promise.all([lena, ben].map(({ page }) => expect(lobbyTimer(page)).toBeVisible()));
  return replies[0].state.code;
}

export async function readyAndPreload(lena: PlayerBrowser, ben: PlayerBrowser, modes?: string[], ...otherWindows: GameApi[]) {
  const room = await readyBoth(lena, ben, modes);
  return firstPreload(room, [lena.api, ben.api, ...otherWindows]);
}

export async function openRematch(host: PlayerBrowser, guest: PlayerBrowser, room: string) {
  const finale = await host.api.status(room);
  expect(finale.rematchAt).toBeGreaterThan(finale.serverTime);
  const button = (page: Page) => page.getByRole('button', { name: 'Revanche', exact: true });
  const denied = async (api: GameApi, status: number, code: string) => {
    const response = await api.rawAction({ action: 'rematch', room, rematchAt: finale.rematchAt! });
    expect(response.status()).toBe(status);
    expect(await response.json()).toMatchObject({ error: { code } });
    await response.dispose();
  };
  await expect(button(host.page)).toBeDisabled();
  await expect(button(guest.page)).toBeHidden();
  await denied(host.api, 409, 'rematch_too_early');

  await advanceRoomTime(room, 4_000, [host.api, guest.api]);
  await host.page.reload();
  await expect(host.page.getByRole('timer')).toHaveText(/Revanche in [1-6] s möglich/);
  await expect(button(host.page)).toBeDisabled();
  await advanceRoomTime(room, 6_000, [host.api, guest.api]);
  await expect(button(host.page)).toBeEnabled();
  await expect(button(guest.page)).toBeHidden();
  await denied(guest.api, 403, 'host_only');
  const waiting = await guest.api.status(room);
  expect(waiting).toMatchObject({ phase: 'finale', rematchAt: finale.rematchAt, round: null });
  expect(scores(waiting)).toEqual(scores(finale));
  const { state } = await clickAction(host.page, 'Revanche', 'rematch');
  expect(state).toMatchObject({ code: room, phase: 'lobby', rematchAt: null });
  return state;
}

interface Site {
  baseURL: string;
  player(options?: Pick<BrowserContextOptions, 'viewport' | 'isMobile' | 'hasTouch'>): Promise<PlayerBrowser>;
}

export const test = playwrightTest.extend<{ site: Site }>({
  site: async ({ browser, baseURL }, use) => {
    if (!baseURL) throw new Error('Set a SongGuessr site URL in Playwright configuration');
    const origin = new URL(baseURL).origin;
    const clipPath = clipURL(baseURL, '', '').pathname;
    const contexts: BrowserContext[] = [];
    const unexpected: string[] = [];

    try {
      await use({
        baseURL,
        async player(options) {
          const context = await browser.newContext({ ...options, baseURL, serviceWorkers: 'block' });
          contexts.push(context);
          const clipRequests: URL[] = [];
          const clipResponses: URL[] = [];
          context.on('response', response => {
            if (!/^audio\//i.test(response.headers()['content-type'] ?? '')) return;
            const url = new URL(response.url());
            if (url.origin === origin && url.pathname === clipPath) clipResponses.push(url);
            else unexpected.push(url.href);
          });
          await context.route('**/*', async route => {
            const url = new URL(route.request().url());
            const isClip = url.pathname === clipPath;
            if (url.origin !== origin || (!isClip && route.request().resourceType() === 'media')) {
              unexpected.push(url.href);
              await route.abort('blockedbyclient');
              return;
            }
            if (isClip) clipRequests.push(url);
            await route.continue();
          });
          await installAudioProbe(context);
          const api = await GameApi.connect(context, baseURL);
          const page = await context.newPage();
          api.followPage(page);
          return { page, api, clipRequests, clipResponses };
        },
      });
    } finally {
      await Promise.all(contexts.map(context => context.close()));
    }
    expect(unexpected, 'Only the configured site and its local clip endpoint may supply media').toEqual([]);
  },
});
