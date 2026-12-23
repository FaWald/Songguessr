import type { Page } from '@playwright/test';
import { clickAction, enterRoom, expect, readyAndPreload, test } from './game-fixture';
import { audioTrace, watchAudioContexts } from './web-audio';

const home = (page: Page) => page.getByRole('banner').getByRole('link', { name: /songguessr\..*startseite/i });
const standings = (page: Page) => page.getByRole('region', { name: 'Zwischenstand' }).getByRole('listitem');
const benSeat = (page: Page) => standings(page).filter({ hasText: 'Ben' });

async function expectQuietHome(page: Page, baseURL: string, contextIsRunning: () => Promise<boolean>) {
  await expect(page).toHaveURL(baseURL);
  for (const name of ['Raum erstellen', 'Beitreten']) {
    const button = page.getByRole('button', { name });
    await expect(button).toBeVisible();
    await expect(button).toBeEnabled();
  }
  await expect(page.getByRole('textbox', { name: /^Raumcode/ })).toBeEmpty();
  await expect.poll(async () => {
    const trace = await audioTrace(page);
    return trace.length > 0
      ? trace.every(clip => clip.endedAt !== null || clip.contextState === 'closed')
      : !await contextIsRunning();
  }, { message: 'The clip has stopped in the window that returned home' }).toBe(true);
}

test('the wordmark returns to the start page while the room keeps the departing player’s seat and score', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player({ hasTouch: true })]);
  const { page } = ben;
  const [lenaAudio, benAudio] = await Promise.all([watchAudioContexts(lena.page), watchAudioContexts(page)]);
  await enterRoom(lena, ben);
  const invite = await lena.page.getByRole('textbox', { name: 'Einladungslink' }).inputValue();
  await expect(home(page)).toBeVisible();

  await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Aus' }).click();
  await readyAndPreload(lena, ben, ['Aus', 'Eingabe', 'Aus']);
  const artist = page.getByRole('textbox', { name: 'Interpret / Band' });
  await artist.fill('Neonhafen');
  await clickAction(page, 'Tipp abgeben', 'guess');
  await expect(benSeat(lena.page).getByText('1 Pkt.', { exact: true })).toBeVisible();

  await clickAction(lena.page, 'Nächste Runde', 'advance');
  await expect(artist).toBeEditable();
  expect((await audioTrace(page)).at(-1)).toMatchObject({ loop: true, contextState: 'running', endedAt: null });
  await expect.poll(benAudio).toBe(true);

  await page.getByRole('link', { name: 'Zum Inhalt' }).focus();
  await page.keyboard.press('Tab');
  await expect(home(page)).toBeFocused();
  await expect(home(page)).toHaveCSS('outline-style', 'solid');
  await page.keyboard.press('Enter');
  await expectQuietHome(page, site.baseURL, benAudio);

  await expect(benSeat(lena.page).getByText('Offline', { exact: true })).toBeVisible({ timeout: 15_000 });
  expect((await audioTrace(lena.page)).at(-1)).toMatchObject({ loop: true, contextState: 'running', endedAt: null });

  await page.goto(invite);
  await expect(standings(page)).toHaveCount(2);
  await expect(benSeat(page).getByText('Du', { exact: true })).toBeVisible();
  await expect(benSeat(page).getByText('1 Pkt.', { exact: true })).toBeVisible();
  const enableAudio = page.getByRole('button', { name: 'Ton aktivieren' });
  await expect(enableAudio).toBeVisible();
  expect(await audioTrace(page)).toEqual([]);
  await enableAudio.click();
  await expect(artist).toBeEditable();
  expect(await audioTrace(page)).toMatchObject([{ loop: true, contextState: 'running', endedAt: null }]);
  await expect.poll(benAudio).toBe(true);
  await expect.poll(lenaAudio).toBe(true);

  await Promise.all([
    home(page).locator('svg').tap(),
    home(lena.page).getByText('songguessr.', { exact: true }).click(),
  ]);
  await Promise.all([
    expectQuietHome(page, site.baseURL, benAudio),
    expectQuietHome(lena.page, site.baseURL, lenaAudio),
  ]);
  for (const window of [page, lena.page]) {
    expect(window.context().pages()).toEqual([window]);
  }
});
