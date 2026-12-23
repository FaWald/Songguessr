import { copyFile, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { basename, join } from 'node:path';
import {
  advanceRoomTime, clickAction, currentRound, demoClips, enterRoom, expect, openRematch, readyAndPreload,
  roomURL, scores, songForRound, test,
} from './game-fixture';
import type { PlayerBrowser } from './game-fixture';
import { audioTrace } from './web-audio';

for (const names of [['Carla'], ['Carla', 'Dana']]) {
  test(`the replacement fails for ${names.join(' and ')}; two ready players start and the others rejoin`, async ({ site }) => {
    const players = await Promise.all([site.player(), site.player(), ...names.map(() => site.player())]);
    const [lena, ben, ...affected] = players;
    const { code: room } = await enterRoom(lena, ben);
    for (const [index, { page }] of affected.entries()) {
      await page.goto(roomURL(site.baseURL, room));
      await page.getByRole('textbox', { name: 'Spitzname' }).fill(names[index]);
      await clickAction(page, 'Beitreten', 'join');
      await clickAction(page, 'Ton testen & bereit', 'ready');
      // The original and the replacement each fail on their first load and on retry.
      await page.route('**/api/clip.php?*', route => route.abort(), { times: 4 });
    }
    const original = await readyAndPreload(lena, ben, undefined, ...affected.map(player => player.api));
    for (const [index, { page }] of affected.entries()) {
      await expect(lena.page.getByRole('listitem').filter({ hasText: names[index] })).toContainText('Clip-Fehler');
      await clickAction(page, 'Clip erneut laden', 'clipLoaded');
    }
    const { state: replaced } = await clickAction(lena.page, 'Clip ersetzen', 'replace');
    const { id } = currentRound(replaced);
    expect(id).not.toBe(currentRound(original).id);
    expect(replaced.totalRounds).toBe(10);
    for (const { page } of players) {
      await expect(page.getByText(/Ersatzclip.*kein weiterer Austausch/i)).toBeVisible();
      await expect(page.getByText(`Clip geladen: 2 von ${players.length}`)).toBeVisible();
      await expect(page.getByText(/Nach 15 Sekunden.*starten.*weiter warten/)).toBeVisible();
      await expect(page.getByRole('button', { name: 'Countdown starten' })).toBeHidden();
    }
    for (const { page } of affected) {
      const { state } = await clickAction(page, 'Clip erneut laden', 'clipLoaded');
      expect(currentRound(state)).toMatchObject({ id, number: 1, startAt: null });
      expect(state.players.find(player => player.id === state.me)?.clipStatus).toBe('error');
    }

    await advanceRoomTime(room, 15_000, players.map(player => player.api));
    await lena.page.getByRole('button', { name: 'Weiter warten' }).click();
    await expect(lena.page.getByRole('button', { name: 'Clip ersetzen' })).toBeHidden();
    const { state: scheduled } = await clickAction(lena.page, 'Countdown starten', 'startCountdown');
    expect(scheduled.phase).toBe('countdown');
    const { startAt, answerEndsAt } = currentRound(scheduled);
    expect(currentRound(scheduled).id).toBe(id);
    for (const { page } of [lena, ben]) {
      await expect(page.getByRole('textbox', { name: 'Interpret / Band' })).toBeEditable();
    }
    for (const [index, { page, clipResponses }] of affected.entries()) {
      const artist = page.getByRole('textbox', { name: 'Interpret / Band' });
      await expect(artist).toBeDisabled();
      expect(await audioTrace(page)).toHaveLength(0);
      const { state: back } = await clickAction(page, 'Clip erneut laden', 'clipLoaded');
      expect(back.phase).toBe('playing');
      expect(back.me).toBe(original.players.find(player => player.nickname === names[index])?.id);
      expect(currentRound(back)).toMatchObject({ id, startAt, answerEndsAt });
      expect(clipResponses.map(url => url.searchParams.get('roundId'))).toEqual([id]);
      await expect(artist).toBeEditable();
      expect(await audioTrace(page)).toHaveLength(1);
    }
  });
}

const tenSongs = test.extend<{ players: PlayerBrowser[] }>({
  players: async ({ site }, use) => {
    const players = await Promise.all([site.player(), site.player()]);
    const directory = await mkdtemp(join(tmpdir(), 'songguessr-catalog-'));
    try {
      const songs = [...(await demoClips()).values()].slice(0, 10);
      const source = new URL('../../private/demo-clips/', import.meta.url);
      await Promise.all(songs.map(({ clipFile }) => copyFile(new URL(clipFile, source), join(directory, clipFile))));
      await writeFile(join(directory, 'catalog.json'), JSON.stringify(songs));
      await Promise.all(players.map(({ api }) => api.context.addCookies([
        { name: 'SongGuessrTestCatalog', value: basename(directory), url: site.baseURL },
      ])));
      await use(players);
    } finally {
      await rm(directory, { recursive: true, force: true });
    }
  },
});

for (const failureRound of [1, 9]) {
  tenSongs(`with ten songs a replacement in round ${failureRound} leaves nine distinct rounds and a finale`, async ({ players }) => {
    const [lena, ben] = players;
    const windows = [lena.api, ben.api];
    const { code: room } = await enterRoom(lena, ben);
    await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Aus' }).click();
    const failNextClip = () => ben.page.route('**/api/clip.php?*', route => route.abort(), { times: 2 });
    if (failureRound === 1) await failNextClip();
    let state = await readyAndPreload(lena, ben, ['Aus', 'Eingabe', 'Aus']);
    const used = new Set<string>();
    for (let number = 1; number <= 9; number++) {
      if (number === failureRound) {
        expect(state.totalRounds).toBe(10);
        used.add((await songForRound(lena.api, state)).clipFile);
        await expect(lena.page.getByText('Clip-Fehler')).toBeVisible();
        await clickAction(ben.page, 'Clip erneut laden', 'clipLoaded');
        state = (await clickAction(lena.page, 'Clip ersetzen', 'replace')).state;
        expect(scores(state)).toEqual({ Lena: 0, Ben: number - 1 });
        for (const { page } of players) {
          await expect(page.getByText(/spielbare Tonclips.*9 Runden/)).toBeVisible();
          await expect(page.getByText(`Runde ${number} / 9`)).toBeVisible();
        }
      }
      expect(state).toMatchObject({ phase: 'preload', totalRounds: number < failureRound ? 10 : 9, round: { number } });
      const { id: roundId } = currentRound(state);
      const song = await songForRound(lena.api, state);
      expect(used.has(song.clipFile)).toBe(false);
      used.add(song.clipFile);
      await expect.poll(async () => (await lena.api.status(room)).phase).toBe('countdown');
      await advanceRoomTime(room, 3_500, windows);
      const reveal = await ben.api.action({ action: 'guess', room, roundId, changeId: 'band', answers: { artist: song.artist } });
      expect(reveal.guess).toBe('won');
      expect(scores(reveal.state)).toEqual({ Lena: 0, Ben: number });
      if (number === 9) await expect(lena.page.getByRole('button', { name: 'Zum Finale' })).toBeDisabled();
      await advanceRoomTime(room, 5_000, windows);
      if (number + 1 === failureRound) await failNextClip();
      state = (await clickAction(lena.page, number === 9 ? 'Zum Finale' : 'Nächste Runde', 'advance')).state;
    }
    expect(used.size).toBe(10);
    expect(state).toMatchObject({ phase: 'finale', totalRounds: 9, round: null, previousReveal: { roundNumber: 9 } });
    for (const { page } of players) {
      await expect(page.getByRole('heading', { name: 'Sieg!', exact: true })).toBeVisible();
      await expect(page.getByText('Ben gewinnt die Partie.')).toBeVisible();
      await expect(page.getByRole('heading', { name: 'Rangliste' })).toBeVisible();
      await expect(page.getByRole('listitem')).toHaveText([/Platz 1\s*Ben.*9 Pkt\./, /Platz 2\s*Lena.*0 Pkt\./]);
      await expect(page.getByText(/spielbare Tonclips.*9 Runden/)).toBeVisible();
    }
    await openRematch(lena, ben, room);
  });
}
