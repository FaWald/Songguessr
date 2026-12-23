import {
  advanceRoomTime, clickAction, currentRound, enterRoom, expect, lobbyTimer, openRematch, readyAndPreload, roomURL, test,
} from './game-fixture';
import type { PlayerBrowser } from './game-fixture';
import { suspendAudio } from './web-audio';

const finish = ({ page }: PlayerBrowser) => page.getByRole('button', { name: 'Partie vorzeitig beenden' });

async function failClips(players: PlayerBrowser[]) {
  await Promise.all(players.map(({ page }) => page.route('**/api/clip.php?*', route => route.abort())));
}

async function failReplacement(room: string, players: PlayerBrowser[]) {
  const [host, ...guests] = players;
  await expect(host.page.getByText('Clip-Fehler', { exact: true })).toHaveCount(players.length);
  await clickAction(host.page, 'Clip erneut laden', 'clipLoaded');
  const { state } = await clickAction(host.page, 'Clip ersetzen', 'replace');
  const replacement = currentRound(state);
  await expect.poll(async () => (await host.api.status(room)).players.map(player => player.clipStatus))
    .toEqual(players.map(() => 'error'));
  const retry = await clickAction(host.page, 'Clip erneut laden', 'clipLoaded');
  expect(currentRound(retry.state)).toMatchObject({ id: replacement.id, canReplaceClip: false });
  await expect(finish(host)).toBeHidden();
  await advanceRoomTime(room, 60_000, players.map(player => player.api));
  await expect(finish(host)).toBeEnabled();
  await expect(host.page.getByText(/Niemand ist spielbereit/)).toBeVisible();
  await expect(host.page.getByRole('button', { name: 'Clip ersetzen' })).toBeHidden();
  for (const guest of guests) await expect(finish(guest)).toBeHidden();
  return replacement;
}

test('when even the replacement fails for everyone, only the host can return to an unready lobby', async ({ site }) => {
  const players = await Promise.all([site.player(), site.player(), site.player()]);
  const [lena, ben, carla] = players;
  const { code } = await enterRoom(lena, ben);
  await carla.page.goto(roomURL(site.baseURL, code));
  await carla.page.getByRole('textbox', { name: 'Spitzname' }).fill('Carla');
  await clickAction(carla.page, 'Beitreten', 'join');
  await clickAction(carla.page, 'Ton testen & bereit', 'ready');
  await failClips(players);
  await readyAndPreload(lena, ben, undefined, carla.api);
  const replacement = await failReplacement(code, players);

  await finish(lena).click();
  await expect(lena.page.getByRole('dialog')).toContainText('Bereitschaft erneut bestätigen');
  await lena.page.getByRole('button', { name: 'Weiter warten' }).click();
  expect(await ben.api.status(code)).toMatchObject({ phase: 'preload', round: { id: replacement.id, startAt: null } });
  await finish(lena).click();
  const { state } = await clickAction(lena.page, 'Zurück zur Lobby', 'finishEarly');
  expect(state).toMatchObject({ code, phase: 'lobby', round: null, lobbyEndsAt: null, previousReveal: null });
  await advanceRoomTime(code, 15_000, players.map(player => player.api));
  for (const { page } of players) {
    await expect(page.getByRole('button', { name: 'Ton testen & bereit' })).toBeEnabled();
    await expect(page.getByText('Nicht bereit', { exact: true })).toHaveCount(3);
    await expect(lobbyTimer(page)).toBeHidden();
    await expect(page.getByRole('button', { name: 'Clip erneut laden' })).toBeHidden();
  }
});

for (const points of [0, 2]) {
  test(`a replacement that fails for everyone after one round keeps the 0:${points} score in the finale`, async ({ site }) => {
    const players = await Promise.all([site.player(), site.player()]);
    const [lena, ben] = players;
    const { code } = await enterRoom(lena, ben);
    const first = currentRound(await readyAndPreload(lena, ben));
    const artist = ben.page.getByRole('textbox', { name: 'Interpret / Band' });
    await expect(artist).toBeEditable();
    if (points > 0) {
      await ben.page.getByRole('radio', { name: /Nachtbus$/ }).click();
      await artist.fill('Neonhafen');
      await expect(ben.page.getByText('Gesichert', { exact: true })).toBeVisible();
    }
    await advanceRoomTime(code, 15_000, [lena.api, ben.api]);
    await expect(lena.page.getByRole('heading', { name: points ? 'Treffer!' : 'Kein Treffer' })).toBeVisible();
    await failClips(players);
    await advanceRoomTime(code, 5_000, [lena.api, ben.api]);
    await clickAction(lena.page, 'Nächste Runde', 'advance');
    await failReplacement(code, players);

    await finish(lena).click();
    await expect(lena.page.getByRole('dialog')).toContainText('Diese Runde entfällt ohne Wertung.');
    const { state } = await clickAction(lena.page, 'Zum Finale', 'finishEarly');
    expect(state).toMatchObject({ phase: 'finale', totalRounds: 1, round: null, previousReveal: { roundId: first.id, points } });
    for (const { page } of players) {
      await expect(page.getByRole('heading', { name: points ? 'Sieg!' : 'Kein Sieg', exact: true })).toBeVisible();
      await expect(page.getByRole('heading', { name: 'Rangliste' })).toBeVisible();
      await expect(page.getByRole('listitem').filter({ hasText: 'Platz 1' })).toHaveCount(points ? 1 : 2);
      await expect(page.getByRole('listitem').filter({ hasText: 'Lena' })).toContainText('0 Pkt.');
      await expect(page.getByRole('listitem').filter({ hasText: 'Ben' })).toContainText(`${points} Pkt.`);
    }
    await openRematch(lena, ben, code);
  });
}

test('recovering audio changes who can finish and invalidates a pending return to the lobby', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Aus' }).click();
  await readyAndPreload(lena, ben, ['Aus', 'Eingabe', 'Aus']);
  for (const { page } of [lena, ben]) {
    await expect(page.getByRole('textbox', { name: 'Interpret / Band' })).toBeEditable();
    await suspendAudio(page);
  }
  await expect.poll(async () => (await lena.api.status(code)).players.map(player => player.audioEnabled)).toEqual([false, false]);
  await advanceRoomTime(code, 60_000, [lena.api, ben.api]);
  await finish(lena).click();

  // Another tab restores Lena’s seat while her confirmation is still in flight.
  const second = await lena.page.context().newPage();
  await second.goto(roomURL(site.baseURL, code));
  await lena.page.route('**/api/action.php', async route => {
    await second.getByRole('button', { name: 'Ton aktivieren' }).click();
    await expect(second.getByText(/Nur du bist spielbereit/)).toBeVisible();
    await route.continue();
  }, { times: 1 });
  const [late] = await Promise.all([
    lena.page.waitForResponse('**/api/action.php'),
    lena.page.getByRole('button', { name: 'Zurück zur Lobby' }).click(),
  ]);
  expect(late.status()).toBe(409);
  await expect(lena.page.getByText(/Nur du bist spielbereit/)).toBeVisible();
  await finish(lena).click();
  await expect(lena.page.getByRole('dialog')).toContainText('Zum Finale');
  await suspendAudio(second);
  await expect(lena.page.getByRole('dialog')).toBeHidden();
  await expect(lena.page.getByText(/Niemand ist spielbereit/)).toBeVisible();

  await ben.page.getByRole('button', { name: 'Ton aktivieren' }).click();
  await expect(finish(ben)).toBeEnabled();
  await expect(finish(lena)).toBeHidden();
  await lena.page.getByRole('button', { name: 'Ton aktivieren' }).click();
  await expect(finish(ben)).toBeHidden();
  await expect(finish(lena)).toBeHidden();
  expect((await ben.api.status(code)).phase).toBe('playing');
});
