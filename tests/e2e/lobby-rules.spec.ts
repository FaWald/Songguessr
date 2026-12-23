import { expect, roomURL, test } from './game-fixture';

test('the demo explains both ways to start and both scoring rules before joining', async ({ site }) => {
  const { page } = await site.player();
  await page.goto(site.baseURL);
  await expect(page.getByText('Demomodus', { exact: true })).toBeVisible();
  const steps = page.getByRole('region', { name: 'So läuft’s' }).getByRole('listitem');
  const start = steps.filter({ hasText: 'Starttimer' });
  await expect(start).toContainText('15 Sekunden');
  await expect(start).toContainText(/Host.*Jetzt starten/);
  const timed = steps.filter({ hasText: 'Zeitrunde' });
  await expect(timed).toContainText('Bei A/B/C/D zählt die erste Wahl je Kategorie.');
  await expect(timed).toContainText(/Freitext.*bis zum Ablauf.*änderbar.*durchgehend/);
  await expect(steps.filter({ hasText: 'Eingaberunde' })).toContainText(/ohne Zeitlimit.*erste.*richtige Tipp.*sofort/);
});

test('host and guest see only valid changes to the lobby formats and answer time', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { state: { code: room, rules } } = await lena.api.action({ action: 'create', nickname: 'Lena' });
  await ben.api.action({ action: 'join', room, nickname: 'Ben' });
  await Promise.all([lena, ben].map(({ page }) => page.goto(roomURL(site.baseURL, room))));

  const rule = (category: string, mode: string) => lena.page.getByRole('group', { name: category })
    .getByRole('radio', { name: mode, exact: true });
  await expect(rule('Songtitel', 'A/B/C/D')).toBeChecked();
  await expect(rule('Interpret / Band', 'Eingabe')).toBeChecked();
  await expect(rule('Erscheinungsjahr', 'Aus')).toBeChecked();
  await expect(ben.page.getByRole('definition')).toHaveText(['A/B/C/D', 'Eingabe', 'Aus']);
  for (const { page } of [lena, ben]) {
    await expect(page.getByText(/Zeitrunde.*15 Sekunden/)).toBeVisible();
  }

  const duration = lena.page.getByRole('group', { name: 'Antwortzeit' });
  await expect(duration.getByRole('radio')).toHaveCount(6);
  for (const seconds of [10, 15, 20, 30, 45, 60]) {
    await expect(rule('Antwortzeit', `${seconds} Sekunden`)).toBeEnabled();
  }
  await expect(rule('Antwortzeit', '15 Sekunden')).toBeChecked();
  await expect(ben.page.getByRole('radio')).toHaveCount(0);
  await rule('Antwortzeit', '45 Sekunden').click();
  for (const { page } of [lena, ben]) {
    await expect(page.getByText(/Zeitrunde.*45 Sekunden/)).toBeVisible();
  }

  const denied = await ben.api.rawAction({ action: 'rules', room, rules, answerSeconds: 30 });
  expect(denied.status()).toBe(403);
  await denied.dispose();

  // Ask the real server for a duration outside the six available choices.
  await lena.page.route('**/api/action.php', route => route.continue({
    postData: JSON.stringify({ ...route.request().postDataJSON(), answerSeconds: 25 }),
  }), { times: 1 });
  await rule('Antwortzeit', '30 Sekunden').click();
  await expect(lena.page.getByRole('alert')).toContainText('Antwortzeit');
  await expect(rule('Antwortzeit', '45 Sekunden')).toBeChecked();
  expect(await ben.api.status(room)).toMatchObject({ rules, answerSeconds: 45 });

  await rule('Songtitel', 'Aus').click();
  for (const { page } of [lena, ben]) {
    await expect(page.getByText(/Eingaberunde.*ohne Zeitlimit/)).toBeVisible();
    await expect(page.getByText(/45 Sekunden/)).toHaveCount(0);
  }
  await expect(duration).toHaveCount(0);
  await expect(ben.page.getByRole('definition')).toHaveText(['Aus', 'Eingabe', 'Aus']);

  await rule('Interpret / Band', 'Aus').click();
  await expect(lena.page.getByText('Mindestens eine Kategorie muss aktiv bleiben.')).toBeVisible();
  await expect(rule('Interpret / Band', 'Eingabe')).toBeChecked();

  await rule('Erscheinungsjahr', 'A/B/C/D').click();
  await expect(rule('Antwortzeit', '45 Sekunden')).toBeChecked();
  await expect(ben.page.getByText(/Zeitrunde.*45 Sekunden/)).toBeVisible();
});
