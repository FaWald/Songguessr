import type { Page } from '@playwright/test';
import {
  advanceClock, clickAction, enterRoom, expect, firstPreload, lobbyTimer, readyBoth, roomURL, scores, test,
} from './game-fixture';

async function expectStopped(page: Page, reason: string, pending: string) {
  const notice = page.getByRole('status').filter({ hasText: 'Starttimer gestoppt' });
  await expect(notice).toBeVisible();
  await expect(notice).toContainText(reason);
  await expect(notice).toContainText(`Noch bestätigen: ${pending}.`);
  await expect(lobbyTimer(page)).toHaveCount(0);
}

test('an old status delivered after Ben withdraws cannot restore his consent or the timer', async ({ site }) => {
  const players = await Promise.all([site.player(), site.player()]);
  const [lena, ben] = players;
  await enterRoom(lena, ben);
  const room = await readyBoth(lena, ben);
  const running = await lena.api.status(room);
  await Promise.all(players.map(({ api }) => advanceClock(api.context, 7_000)));
  await expect.poll(() => lobbyTimer(ben.page).textContent(), { intervals: [100] }).toBe('Spielstart in 5 s');
  await ben.page.route('**/api/status.php', async route => {
    const previous = await route.fetch();
    await clickAction(ben.page, 'Nicht mehr bereit', 'ready');
    await route.fulfill({ response: previous });
    await previous.dispose();
  }, { times: 1 });
  const old = await ben.page.waitForResponse('**/api/status.php');
  expect((await old.json()).state.lobbyEndsAt).toBe(running.lobbyEndsAt);
  for (const { page } of players) await expectStopped(page, 'Ben hat die Zusage zurückgezogen.', 'Ben');
  await expect.poll(async () => (await lena.api.status(room)).serverTime).toBeGreaterThanOrEqual(running.lobbyEndsAt!);
  await expect(ben.page.getByRole('button', { name: 'Ton testen & bereit' })).toBeEnabled();
  for (const player of players) expect(player.clipRequests).toHaveLength(0);
});

for (const [setting, value, reason] of [
  ['Antwortzeit', '30 Sekunden', 'Die Antwortzeit hat sich geändert.'],
  ['Erscheinungsjahr', 'Eingabe', 'Die Spielregeln haben sich geändert.'],
]) {
  test(`changing ${setting} during the timer shows both players who still needs to confirm`, async ({ site }) => {
    const players = await Promise.all([site.player(), site.player()]);
    const [lena, ben] = players;
    await enterRoom(lena, ben);
    const room = await readyBoth(lena, ben);
    await lena.page.getByRole('group', { name: setting }).getByRole('radio', { name: value }).click();
    for (const { page } of players) {
      await expectStopped(page, reason, 'Lena, Ben');
      await expect(page.getByRole('button', { name: 'Ton aktivieren' })).toBeHidden();
    }
    await clickAction(lena.page, 'Ton testen & bereit', 'ready');
    await expectStopped(ben.page, reason, 'Ben');
    const { state } = await clickAction(ben.page, 'Ton testen & bereit', 'ready');
    for (const { page, api } of players) {
      await expect(lobbyTimer(page)).toBeVisible();
      await expect(page.getByRole('status').filter({ hasText: 'Starttimer neu gestartet' })).toContainText(reason);
      await expect(page.getByText(/Noch bestätigen:/)).toHaveCount(0);
      expect((await api.status(room)).lobbyEndsAt).toBe(state.lobbyEndsAt);
    }
  });
}

test('Carla joining or returning stops the timer, while two ready players keep it running in her absence', async ({ site }) => {
  const players = await Promise.all([site.player(), site.player(), site.player()]);
  const [lena, ben, carla] = players;
  const { code } = await enterRoom(lena, ben);
  const invite = roomURL(site.baseURL, code);
  await carla.page.goto(invite);
  await carla.page.getByRole('textbox', { name: 'Spitzname' }).fill('Carla');
  await readyBoth(lena, ben);
  const { state: joined } = await clickAction(carla.page, 'Beitreten', 'join');
  for (const { page } of players) await expectStopped(page, 'Carla ist beigetreten.', 'Carla');
  const { state: ready } = await clickAction(carla.page, 'Ton testen & bereit', 'ready');

  await carla.page.goto('about:blank');
  await Promise.all(players.map(({ api }) => advanceClock(api.context, 7_000)));
  await Promise.all([lena, ben].map(async ({ page, api }) => {
    await api.status(code);
    const seat = page.getByRole('listitem').filter({ hasText: 'Carla' });
    await expect(seat.getByText('Offline')).toBeVisible();
    await expect(lobbyTimer(page)).toBeVisible();
    await expect(page.getByRole('status').filter({ hasText: 'Wer offline ist, kann später einsteigen.' })).toBeVisible();
    expect((await api.status(code)).lobbyEndsAt).toBe(ready.lobbyEndsAt);
  }));

  await carla.page.goto(invite);
  for (const { page } of players) await expectStopped(page, 'Carla ist wieder online.', 'Carla');
  const { state: back } = await clickAction(carla.page, 'Ton aktivieren', 'audio');
  expect(back.me).toBe(joined.me);
  expect(back.players.map(player => player.consented)).toEqual([true, true, false]);
  expect(back.lobbyEndsAt).toBeNull();
  await clickAction(carla.page, 'Ton testen & bereit', 'ready');
  for (const { page } of players) await expect(lobbyTimer(page)).toBeVisible();
});

test('Lena sees the two-person minimum when Ben drops out of their running timer', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  await enterRoom(lena, ben);
  const room = await readyBoth(lena, ben);
  await ben.page.goto('about:blank');
  await advanceClock(lena.api.context, 7_000);
  await lena.api.status(room);
  await expect(lena.page.getByRole('listitem').filter({ hasText: 'Ben' })).toContainText('Offline');
  await expect(lobbyTimer(lena.page)).toHaveCount(0);
  await expect(lena.page.getByRole('status').filter({ hasText: 'Starttimer gestoppt' }))
    .toContainText('weniger als zwei Personen online');
  const controls = lena.page.getByRole('region', { name: 'Was wird geraten?' });
  await expect(controls.getByRole('button', { name: 'Nicht mehr bereit' })).toBeVisible();
  await expect(controls).toContainText('Für den Start müssen mindestens zwei Personen online sein.');
});

test('Carla keeps her seat and joins round two with no points for the missed start', async ({ site }) => {
  const [lena, ben, carla] = await Promise.all([site.player(), site.player(), site.player()]);
  const { code } = await enterRoom(lena, ben);
  await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Aus' }).click();
  const invite = roomURL(site.baseURL, code);
  await carla.page.goto(invite);
  await carla.page.getByRole('textbox', { name: 'Spitzname' }).fill('Carla');
  const { state: joined } = await clickAction(carla.page, 'Beitreten', 'join');
  await clickAction(carla.page, 'Ton testen & bereit', 'ready');
  await readyBoth(lena, ben, ['Aus', 'Eingabe', 'Aus']);
  await carla.page.goto('about:blank');
  const first = await firstPreload(code, [lena.api, ben.api]);
  expect(first.players[2]).toMatchObject({ id: joined.me, online: false });
  await advanceClock(carla.api.context, 15_000);

  await lena.page.getByRole('textbox', { name: 'Interpret / Band' }).fill('Neonhafen');
  const { guess } = await clickAction(lena.page, 'Tipp abgeben', 'guess');
  expect(guess).toBe('won');
  await carla.page.goto(invite);
  await expect(carla.page.getByRole('region', { name: 'Treffer!' })).toContainText('Lena gewinnt die Runde.');
  expect(carla.clipRequests).toHaveLength(0);
  const returned = await carla.api.status(code);
  expect(returned.me).toBe(joined.me);
  expect(scores(returned)).toEqual({ Lena: 1, Ben: 0, Carla: 0 });
  await clickAction(lena.page, 'Nächste Runde', 'advance');
  await carla.page.getByRole('button', { name: 'Ton aktivieren' }).click();
  await expect(carla.page.getByRole('textbox', { name: 'Interpret / Band' })).toBeEnabled({ timeout: 10_000 });
  expect((await carla.api.status(code)).round?.number).toBe(2);
});
