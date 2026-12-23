import { currentRound, expect, test } from './game-fixture';
import { audioTrace, suspendAudio } from './web-audio';

test('the host can wait, then start with two ready seats while Carla joins the same timed round late', async ({ site }) => {
  const [lena, ben, carla] = await Promise.all([site.player(), site.player(), site.player()]);
  await lena.page.goto(site.baseURL);
  await lena.page.getByRole('textbox', { name: 'Spitzname' }).fill('Lena');
  await lena.page.getByRole('button', { name: 'Raum erstellen' }).click();
  const invite = await lena.page.getByRole('textbox', { name: 'Einladungslink' }).inputValue();
  const room = new URL(invite).searchParams.get('raum')!;
  for (const [guest, nickname] of [[ben, 'Ben'], [carla, 'Carla']] as const) {
    await guest.page.goto(invite);
    await guest.page.getByRole('textbox', { name: 'Spitzname' }).fill(nickname);
    await guest.page.getByRole('button', { name: 'Beitreten' }).click();
  }

  // Stall decoding only. Carla keeps polling, without reporting success or failure.
  await carla.page.evaluate(() => {
    const resume = new Promise<void>(resolve => window.addEventListener('resume-decode', () => resolve(), { once: true }));
    const decode = AudioContext.prototype.decodeAudioData;
    AudioContext.prototype.decodeAudioData = async function (...args) {
      await resume;
      return decode.apply(this, args);
    };
  });
  await Promise.all([lena, ben, carla].map(({ page }) => page.getByRole('button', { name: 'Ton testen & bereit' }).click()));
  await lena.page.getByRole('button', { name: 'Spiel starten' }).click();
  for (const { page } of [lena, ben, carla]) {
    await expect(page.getByText('Clip geladen: 2 von 3')).toBeVisible();
    await expect(page.getByText('Noch nicht spielbereit: Carla')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Countdown starten' })).toBeHidden();
  }
  const before = await carla.api.status(room);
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
  expect(waiting.serverTime).toBeGreaterThanOrEqual(currentRound(before).preloadDecisionAt!);
  expect(currentRound(waiting)).toMatchObject({ id: currentRound(before).id, startAt: null });
  expect(waiting.players[2]).toMatchObject({ id: before.me, online: true, clipStatus: 'waiting' });

  await start.click();
  await expect(ben.page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' })).toBeVisible();
  const { id, startAt, answerEndsAt } = currentRound(await lena.api.status(room));
  expect(id).toBe(currentRound(before).id);
  expect(answerEndsAt).toBe(startAt! + 15_000);
  const artist = carla.page.getByRole('textbox', { name: 'Interpret / Band' });
  await expect(lena.page.getByRole('timer', { name: 'Verbleibende Antwortzeit' })).toHaveText(/Noch 1[123] s/, { timeout: 10_000 });
  await expect(artist).toBeDisabled();
  expect(await audioTrace(carla.page)).toHaveLength(0);

  await carla.page.evaluate(() => window.dispatchEvent(new Event('resume-decode')));
  await expect(artist).toBeEditable();
  const resumed = await carla.api.status(room);
  expect(resumed.me).toBe(before.me);
  expect(currentRound(resumed)).toMatchObject({ id, startAt, answerEndsAt });
  expect((await audioTrace(carla.page))[0].start.offset).toBeGreaterThan(1);
});
