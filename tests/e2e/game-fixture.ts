import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { expect, test as playwrightTest } from '@playwright/test';
import type { APIResponse, BrowserContext, Page } from '@playwright/test';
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

export async function songForRound(api: GameApi, state: RoomState) {
  const response = await api.clip(state.code, currentRound(state).id);
  try {
    await assertOk(response);
    const song = (await demoClips()).get(sha256(await response.body()));
    if (!song) throw new Error('Current clip did not match the project’s private demo fixture');
    return song;
  } finally {
    await response.dispose();
  }
}

export const scores = (state: RoomState) =>
  Object.fromEntries(state.players.map(({ nickname, score }) => [nickname, score]));

export interface PlayerBrowser {
  page: Page;
  api: GameApi;
  clipRequests: URL[];
  clipResponses: URL[];
}

interface Site {
  baseURL: string;
  player(): Promise<PlayerBrowser>;
  holdClips(room: string): { discard(roundId: string): void; release(): void };
}

export const test = playwrightTest.extend<{ site: Site }>({
  site: async ({ browser, baseURL }, use) => {
    if (!baseURL) throw new Error('Set a SongGuessr site URL in Playwright configuration');
    const origin = new URL(baseURL).origin;
    const clipPath = clipURL(baseURL, '', '').pathname;
    const contexts: BrowserContext[] = [];
    const unexpected: string[] = [];
    const holds = new Map<string, { released: Promise<void>; discarded: Set<string> }>();

    try {
      await use({
        baseURL,
        async player() {
          const context = await browser.newContext({ baseURL, serviceWorkers: 'block' });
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
            if (isClip) {
              const hold = holds.get(url.searchParams.get('room') ?? '');
              if (hold) {
                await hold.released;
                if (hold.discarded.has(url.searchParams.get('roundId') ?? '')) {
                  await route.abort().catch(() => {}); // A later real round may already have canceled it.
                  return;
                }
              }
              clipRequests.push(url);
            }
            await route.continue();
          });
          await installAudioProbe(context);
          const api = await GameApi.connect(context, baseURL);
          const page = await context.newPage();
          api.followPage(page);
          return { page, api, clipRequests, clipResponses };
        },
        holdClips(room) {
          // Hold only browser loads; member API requests still read the real PHP clip.
          let release!: () => void;
          const discarded = new Set<string>();
          const released = new Promise<void>(resolve => { release = resolve; });
          holds.set(room, { released, discarded });
          return { discard: id => { discarded.add(id); }, release };
        },
      });
    } finally {
      await Promise.all(contexts.map(context => context.close()));
    }
    expect(unexpected, 'Only the configured site and its local clip endpoint may supply media').toEqual([]);
  },
});
