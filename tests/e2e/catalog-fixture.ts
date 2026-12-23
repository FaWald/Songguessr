import { copyFile, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { basename, join } from 'node:path';
import { demoClips, test } from './game-fixture';
import type { PlayerBrowser } from './game-fixture';

interface CatalogFiles {
  directory: string;
  players: [PlayerBrowser, PlayerBrowser];
  write(songs: object[]): Promise<void>;
  tenDemoSongs(firstVideo?: string): Promise<void>;
}

export const catalogTest = test.extend<{ catalogFiles: CatalogFiles }>({
  catalogFiles: async ({ site }, use) => {
    const players = await Promise.all([site.player(), site.player()]);
    const directory = await mkdtemp(join(tmpdir(), 'songguessr-catalog-'));
    try {
      await Promise.all(players.map(({ api }) => api.context.addCookies([
        { name: 'SongGuessrTestCatalog', value: basename(directory), url: site.baseURL },
      ])));
      const write = (songs: object[]) => writeFile(join(directory, 'catalog.json'), JSON.stringify(songs));
      async function tenDemoSongs(firstVideo?: string) {
        const [first, ...others] = [...(await demoClips()).values()].slice(0, 10);
        const songs = [{ ...first, youtubeUrl: firstVideo }, ...others];
        const source = new URL('../../private/demo-clips/', import.meta.url);
        await Promise.all(songs.map(({ clipFile }) => copyFile(new URL(clipFile, source), join(directory, clipFile))));
        await write(songs);
      }
      await use({ directory, players, write, tenDemoSongs });
    } finally {
      await rm(directory, { recursive: true, force: true });
    }
  },
});
