import { clickAction, currentRound, enterRoom, expect, lobbyTimer, test } from './game-fixture';

test('only the ready lobby host can start the first preload before the timer expires', async ({ site }) => {
  const [lena, ben] = await Promise.all([
    site.player({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }),
    site.player(),
  ]);
  const { code } = await enterRoom(lena, ben);
  const hostStart = lena.page.getByRole('button', { name: 'Jetzt starten', exact: true });
  const guestStart = ben.page.getByRole('button', { name: 'Jetzt starten', exact: true });
  await expect(hostStart).toBeHidden();
  await clickAction(lena.page, 'Ton testen & bereit', 'ready');
  await expect(hostStart).toBeHidden();
  await clickAction(ben.page, 'Ton testen & bereit', 'ready');
  await expect(lobbyTimer(lena.page)).toBeVisible();
  await expect(lobbyTimer(ben.page)).toBeVisible();
  await expect(hostStart).toBeEnabled();
  await expect(guestStart).toBeHidden();

  const running = await lena.api.status(code);
  const { state: started } = await clickAction(lena.page, 'Jetzt starten', 'startGame');
  expect(started.serverTime).toBeLessThan(running.lobbyEndsAt!);
  expect(started).toMatchObject({ phase: 'preload', lobbyEndsAt: null, round: { number: 1, startAt: null } });

  for (const { page } of [lena, ben]) {
    await expect(lobbyTimer(page)).toBeHidden();
    await expect(page.getByRole('textbox', { name: 'Interpret / Band' })).toBeEnabled();
  }
  const shared = currentRound(await lena.api.status(code));
  expect(shared.id).toBe(currentRound(started).id);
  expect(shared.answerEndsAt! - shared.startAt!).toBe(15_000);
  expect(currentRound(await ben.api.status(code))).toMatchObject({
    id: shared.id, startAt: shared.startAt, answerEndsAt: shared.answerEndsAt,
  });
});
