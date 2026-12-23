import type { Page } from '@playwright/test';
import { clickAction, enterRoom, expect, readyAndPreload, test } from './game-fixture';
import { audioTrace } from './web-audio';

const home = (page: Page) => page.getByRole('banner').getByRole('link', { name: /songguessr\..*startseite/i });
const standings = (page: Page) => page.getByRole('region', { name: 'Zwischenstand' }).getByRole('listitem');
const benSeat = (page: Page) => standings(page).filter({ hasText: 'Ben' });

test('the wordmark returns to the start page while the room keeps the departing player’s seat and score', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player({ hasTouch: true })]);
  const { page } = ben;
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

  await page.getByRole('link', { name: 'Zum Inhalt' }).focus();
  await page.keyboard.press('Tab');
  await expect(home(page)).toBeFocused();
  await expect(home(page)).toHaveCSS('outline-style', 'solid');
  await Promise.all([page.waitForEvent('domcontentloaded'), page.keyboard.press('Enter')]);
  await expect(page).toHaveURL(site.baseURL);
  await expect(page.getByRole('button', { name: 'Raum erstellen' })).toBeEnabled();
  await expect(page.getByRole('button', { name: 'Beitreten' })).toBeEnabled();
  await expect(page.getByRole('textbox', { name: /^Raumcode/ })).toBeEmpty();
  expect(await audioTrace(page)).toEqual([]);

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

  await Promise.all([
    home(page).locator('svg').tap(),
    home(lena.page).getByText('songguessr.', { exact: true }).click(),
  ]);
  for (const window of [page, lena.page]) {
    await expect(window).toHaveURL(site.baseURL);
    expect(window.context().pages()).toEqual([window]);
  }
});
