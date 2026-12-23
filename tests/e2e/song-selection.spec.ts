import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { catalogTest as test } from './catalog-fixture';
import {
  advanceRoomTime, clickAction, enterRoom, expect, lobbyTimer, readyAndPreload, readyBoth, songForRound, test as gameTest,
} from './game-fixture';

test('the host selects the song pool and both seats confirm each effective change', async ({ catalogFiles }) => {
  const { directory, players: [lena, ben], tenDemoSongs, write } = catalogFiles;
  await tenDemoSongs();
  const rows = JSON.parse(await readFile(join(directory, 'catalog.json'), 'utf8')) as object[];
  await write(rows.map((song, index) => ({
    ...song,
    genres: [index < 9 ? 'Elektro' : 'Akustik'],
    playlists: index === 4 ? ['Abend', 'Morgen'] : [index < 4 ? 'Morgen' : 'Abend'],
  })));
  const { code } = await enterRoom(lena, ben);
  const selectionMode = lena.page.getByRole('combobox', { name: 'Songquelle' });
  const save = lena.page.getByRole('button', { name: 'Songauswahl übernehmen' });
  const expectSharedSelection = async (label: string) => {
    for (const { page } of [lena, ben]) {
      await expect(page.getByText(`Für die Partie: ${label}`, { exact: true })).toBeVisible();
    }
  };

  await expectSharedSelection('Mix aus allen');
  await expect(ben.page.getByRole('combobox', { name: 'Songquelle' })).toHaveCount(0);
  await readyBoth(lena, ben);

  await selectionMode.selectOption({ label: 'Genre' });
  await lena.page.getByRole('combobox', { name: 'Genre', exact: true }).selectOption({ label: 'Elektro' });
  await expect(lobbyTimer(lena.page)).toBeVisible();
  await save.click();
  await expectSharedSelection('Genre: Elektro');
  for (const { page } of [lena, ben]) {
    await expect(lobbyTimer(page)).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Ton testen & bereit' })).toBeEnabled();
  }

  await readyBoth(lena, ben);
  await advanceRoomTime(code, 15_000, [lena.api, ben.api]);
  for (const { page, clipRequests } of [lena, ben]) {
    await expect(page.getByText(/Songauswahl spielbar: 9 Songs.*mindestens 10/)).toBeVisible();
    expect(clipRequests).toHaveLength(0);
  }

  await selectionMode.selectOption({ label: 'Playlist' });
  await lena.page.getByRole('combobox', { name: 'Playlist', exact: true }).selectOption({ label: 'Morgen' });
  await save.click();
  await expectSharedSelection('Playlist: Morgen');
  await expect(ben.page.getByText(/Songauswahl spielbar: 5 Songs/)).toBeVisible();

  await selectionMode.selectOption({ label: 'Mix aus allen' });
  await save.click();
  await expectSharedSelection('Mix aus allen');
  await expect(ben.page.getByRole('button', { name: 'Ton testen & bereit' })).toBeEnabled();

  await selectionMode.selectOption({ label: 'Playlist-Mix' });
  await lena.page.getByRole('checkbox', { name: 'Morgen' }).check();
  await expect(save).toBeDisabled();
  await lena.page.getByRole('checkbox', { name: 'Abend' }).press('Space');
  await save.click();
  await expectSharedSelection('Playlist-Mix: Abend, Morgen');
  const started = await readyAndPreload(lena, ben);
  expect(started).toMatchObject({
    catalogBlocked: false, totalRounds: 10, round: { reveal: null },
    songSelection: { mode: 'playlistMix', playlists: ['Abend', 'Morgen'] },
  });
  await expect(lena.page.getByRole('combobox', { name: 'Songquelle' })).toHaveCount(0);
});

gameTest('the host shortcut respects the demo selection and its rounds still accept text typos', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  const mode = lena.page.getByRole('combobox', { name: 'Songquelle' });
  const textRules = ['Eingabe', 'Eingabe', 'Aus'];
  await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Eingabe' }).click();
  await mode.selectOption({ label: 'Playlist' });
  await lena.page.getByRole('combobox', { name: 'Playlist', exact: true }).selectOption({ label: 'Ausklang' });
  await clickAction(lena.page, 'Songauswahl übernehmen', 'songSelection');

  await readyBoth(lena, ben, textRules);
  const { state: blocked } = await clickAction(lena.page, 'Jetzt starten', 'startGame');
  expect(blocked).toMatchObject({ phase: 'lobby', catalogBlocked: true, lobbyEndsAt: null, round: null });
  await expect(ben.page.getByText(/Songauswahl spielbar: 4 Songs/)).toBeVisible();

  await mode.selectOption({ label: 'Genre' });
  await lena.page.getByRole('combobox', { name: 'Genre', exact: true }).selectOption({ label: 'Elektronik' });
  await clickAction(lena.page, 'Songauswahl übernehmen', 'songSelection');
  await readyBoth(lena, ben, textRules);
  const deadline = (await lena.api.status(code)).lobbyEndsAt!;
  const { state: started } = await clickAction(lena.page, 'Jetzt starten', 'startGame');
  expect(started.serverTime).toBeLessThan(deadline);
  expect(started).toMatchObject({ phase: 'preload', catalogBlocked: false, songSelection: { mode: 'genre', label: 'Elektronik' } });
  expect((await songForRound(lena.api, started)).title).toBe('Nachtbus');

  await lena.page.getByRole('textbox', { name: 'Songtitel' }).fill('Nachtbuss');
  await lena.page.getByRole('textbox', { name: 'Interpret / Band' }).fill('Neonhfen');
  const won = await clickAction(lena.page, 'Tipp abgeben', 'guess');
  expect(won).toMatchObject({ guess: 'won', state: { phase: 'reveal', round: { reveal: { title: 'Nachtbus' } } } });
});
