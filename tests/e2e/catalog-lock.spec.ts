import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { basename, join } from 'node:path';
import { advanceRoomTime, clickAction, enterRoom, expect, lobbyTimer, readyAndPreload, readyBoth, test as base } from './game-fixture';
import type { PlayerBrowser } from './game-fixture';

interface CatalogFixture {
  lena: PlayerBrowser;
  ben: PlayerBrowser;
  setSize(size: number): Promise<void>;
}

const test = base.extend<{ catalog: CatalogFixture }>({
  catalog: async ({ site }, use) => {
    const [lena, ben] = await Promise.all([site.player(), site.player()]);
    const directory = await mkdtemp(join(tmpdir(), 'songguessr-catalog-'));
    try {
      const songs = Array.from({ length: 40 }, (_, i) => ({
        id: `private-${i + 1}`, clipFile: `clip-${i + 1}.wav`, title: `Aufnahme ${i + 1}`,
        artist: `Testband ${i + 1}`, releaseYear: 2000, titleAliases: [] as string[],
      }));
      songs[2].titleAliases = songs.slice(3).map(song => song.title);
      // Use the demo PCM header with distinct test tones. The first two clips disclose metadata.
      const header = (await readFile(new URL('../../private/demo-clips/clip-001.wav', import.meta.url))).subarray(0, 44);
      const rate = header.readUInt32LE(24);
      await Promise.all(songs.map(({ clipFile }, index) => {
        const data = Buffer.alloc(Math.round(rate / 10) * 2);
        const hz = 200 + 10 * index;
        for (let i = 0; i < data.length / 2; i++) {
          data.writeInt16LE(Math.round(2000 * Math.sin(2 * Math.PI * hz * i / rate)), 2 * i);
        }
        const tag = index > 1 ? '' : `${index ? 'IART' : 'INAM'}\x06\0\0\0Test!\0`;
        const wave = Buffer.concat([header, data, Buffer.from(tag)]);
        wave.writeUInt32LE(wave.length - 8, 4);
        wave.writeUInt32LE(data.length, 40);
        return writeFile(join(directory, clipFile), wave);
      }));
      await Promise.all([lena, ben].map(({ api }) => api.context.addCookies([
        { name: 'SongGuessrTestCatalog', value: basename(directory), url: site.baseURL },
      ])));
      const setSize = (size: number) => writeFile(join(directory, 'catalog.json'), JSON.stringify(songs.slice(0, size)));
      await use({ lena, ben, setSize });
    } finally {
      await rm(directory, { recursive: true, force: true });
    }
  },
});

test('both browsers start with the first of 37 playable songs in a 40-song catalog', async ({ catalog }) => {
  const { lena, ben, setSize } = catalog;
  await setSize(40);
  await enterRoom(lena, ben);
  const preload = await readyAndPreload(lena, ben);
  expect(preload).toMatchObject({ totalRounds: 10, catalogBlocked: false, notice: null });
  for (const { page, clipResponses } of [lena, ben]) {
    await expect(page.getByRole('radio', { name: /Aufnahme 4$/ })).toBeEnabled({ timeout: 10_000 });
    await expect(page.getByRole('radio', { name: /Aufnahme [123]$/ })).toHaveCount(0);
    expect(clipResponses).toHaveLength(1);
  }
});

test('a catalog shortage waits for the host, then for fresh consent from both players', async ({ catalog }) => {
  const { lena, ben, setSize } = catalog;
  await setSize(12);
  await enterRoom(lena, ben);
  const room = await readyBoth(lena, ben);
  await advanceRoomTime(room, 15_000, [lena.api, ben.api]);
  for (const { page, api, clipRequests } of [lena, ben]) {
    const state = await api.status(room);
    expect(state).toMatchObject({ phase: 'lobby', lobbyEndsAt: null, round: null, catalogBlocked: true });
    expect(JSON.stringify(state)).not.toMatch(/private-|\.wav|Aufnahme|Testband|INAM|IART|Metadaten|Optionen/);
    await expect(page.getByText(/9 Songs.*10.*Host.*Regeln ändern.*erneut prüfen/)).toBeVisible();
    await expect(lobbyTimer(page)).toHaveCount(0);
    expect(clipRequests).toHaveLength(0);
  }
  const retry = 'Katalog erneut prüfen';
  await expect(ben.page.getByRole('button', { name: retry })).toHaveCount(0);
  await expect(lena.page.getByRole('button', { name: retry })).toBeVisible();
  await setSize(11);
  await clickAction(lena.page, retry, 'retryCatalog');
  for (const { page } of [lena, ben]) await expect(page.getByText(/8 Songs/)).toBeVisible();

  await setSize(13);
  await advanceRoomTime(room, 16_000, [lena.api, ben.api]);
  for (const { api } of [lena, ben]) expect((await api.status(room)).notice).toContain('8 Songs');
  const { state } = await clickAction(lena.page, retry, 'retryCatalog');
  expect(state.players.map(player => player.consented)).toEqual([false, false]);
  for (const { page } of [lena, ben]) {
    await expect(page.getByRole('button', { name: 'Ton testen & bereit' })).toBeVisible();
    await expect(page.getByText(/8 Songs/)).toHaveCount(0);
    await expect(lobbyTimer(page)).toHaveCount(0);
  }
  const preload = await readyAndPreload(lena, ben);
  expect(preload.totalRounds).toBe(10);
  for (const { clipResponses } of [lena, ben]) await expect.poll(() => clipResponses.length).toBe(1);
});

test('only rules admitting a tenth song reopen readiness after a shortage', async ({ catalog }) => {
  const { lena, ben, setSize } = catalog;
  await setSize(12);
  await enterRoom(lena, ben);
  const room = await readyBoth(lena, ben);
  await advanceRoomTime(room, 15_000, [lena.api, ben.api]);
  const retry = lena.page.getByRole('button', { name: 'Katalog erneut prüfen' });
  await expect(retry).toBeVisible();
  await lena.page.getByRole('radio', { name: '30 Sekunden' }).click();
  for (const { page } of [lena, ben]) {
    await expect(page.getByText(/30 Sekunden Antwortzeit/)).toBeVisible();
    await expect(page.getByText(/9 Songs/)).toBeVisible();
    await expect(lobbyTimer(page)).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Ton testen & bereit' })).toBeDisabled();
  }
  await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Eingabe' }).click();
  await expect(retry).toHaveCount(0);
  for (const { page } of [lena, ben]) {
    await expect(page.getByRole('button', { name: 'Ton testen & bereit' })).toBeEnabled();
    await expect(page.getByText(/9 Songs/)).toHaveCount(0);
    await expect(lobbyTimer(page)).toHaveCount(0);
  }
  const preload = await readyAndPreload(lena, ben, ['Eingabe', 'Eingabe', 'Aus']);
  expect(preload.answerSeconds).toBeNull();
  for (const { clipResponses } of [lena, ben]) await expect.poll(() => clipResponses.length).toBe(1);
});
