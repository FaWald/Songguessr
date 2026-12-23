import { clickAction, currentRound, enterRoom, expect, readyAndPreload, roomURL, test } from './game-fixture';
import { audioTrace, suspendAudio } from './web-audio';

test('the host can wait, then start with two ready seats while Carla joins the same timed round late', async ({ site }) => {
  const [lena, ben, carla] = await Promise.all([site.player(), site.player(), site.player()]);
  const { code: room } = await enterRoom(lena, ben);
  await carla.page.goto(roomURL(site.baseURL, room));
  await carla.page.getByRole('textbox', { name: 'Spitzname' }).fill('Carla');
  const { state: joined } = await clickAction(carla.page, 'Beitreten', 'join');

  // Stall decoding only. Carla keeps polling, without reporting success or failure.
  await carla.page.evaluate(() => {
    const resume = new Promise<void>(resolve => window.addEventListener('resume-decode', () => resolve(), { once: true }));
    const decode = AudioContext.prototype.decodeAudioData;
    AudioContext.prototype.decodeAudioData = async function (...args) {
      await resume;
      return decode.apply(this, args);
    };
  });
  await clickAction(carla.page, 'Ton testen & bereit', 'ready');
  const preload = currentRound(await readyAndPreload(lena, ben, undefined, carla.api));
  for (const { page } of [lena, ben, carla]) {
    await expect(page.getByText('Clip geladen: 2 von 3')).toBeVisible();
    await expect(page.getByText('Noch nicht spielbereit: Carla')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Countdown starten' })).toBeHidden();
  }
  const wait = lena.page.getByRole('button', { name: 'Weiter warten' });
  const start = lena.page.getByRole('button', { name: 'Countdown starten' });
  await expect(wait).toBeVisible({ timeout: 20_000 });
  await expect(start).toBeEnabled();
  await expect(lena.page.getByRole('button', { name: 'Clip ersetzen' })).toBeHidden();
  for (const { page } of [ben, carla]) {
    await expect(page.getByRole('button', { name: /Countdown starten|Weiter warten/ })).toHaveCount(0);
  }

  await suspendAudio(ben.page);
  await expect(start).toBeHidden();
  await expect(lena.page.getByText(/mindestens zwei Personen spielbereit/)).toBeVisible();
  await ben.page.getByRole('button', { name: 'Ton aktivieren' }).click();
  await expect(start).toBeEnabled();

  await wait.click();
  await expect(lena.page.getByText('Ihr wartet weiter.')).toBeVisible();
  const waiting = await lena.api.status(room);
  expect(waiting.phase).toBe('preload');
  expect(waiting.serverTime).toBeGreaterThanOrEqual(preload.preloadDecisionAt!);
  expect(currentRound(waiting)).toMatchObject({ id: preload.id, startAt: null });
  expect(waiting.players[2]).toMatchObject({ id: joined.me, online: true, clipStatus: 'waiting' });

  const { state: scheduled } = await clickAction(lena.page, 'Countdown starten', 'startCountdown');
  await expect(ben.page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' })).toBeVisible();
  const { id, startAt, answerEndsAt } = currentRound(scheduled);
  expect(id).toBe(preload.id);
  expect(answerEndsAt).toBe(startAt! + 15_000);
  const artist = carla.page.getByRole('textbox', { name: 'Interpret / Band' });
  await expect(lena.page.getByRole('timer', { name: 'Verbleibende Antwortzeit' })).toHaveText(/Noch 1[123] s/, { timeout: 10_000 });
  await expect(artist).toBeDisabled();
  expect(await audioTrace(carla.page)).toHaveLength(0);

  await carla.page.evaluate(() => window.dispatchEvent(new Event('resume-decode')));
  await expect(artist).toBeEditable();
  const resumed = await carla.api.status(room);
  expect(resumed.me).toBe(joined.me);
  expect(currentRound(resumed)).toMatchObject({ id, startAt, answerEndsAt });
  expect((await audioTrace(carla.page))[0].start.offset).toBeGreaterThan(1);
});
