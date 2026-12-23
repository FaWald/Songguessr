import type { Page } from '@playwright/test';
import type { RoomResponse } from '../../src/protocol';
import { enterRoom, expect, readyAndPreload, roomURL, songForRound, test } from './game-fixture';

const videoLink = (page: Page) => page.getByRole('link', { name: /Auf YouTube ansehen/ });
const year = (page: Page) => page.getByRole('textbox', { name: 'Erscheinungsjahr' });

test('Only a released solution can offer a video, opened on click without the room URL', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code: room } = await enterRoom(lena, ben);
  await lena.api.action({ action: 'rules', room, rules: { title: 'off', artist: 'off', year: 'text' } });
  const invite = roomURL(site.baseURL, room);
  await expect(lena.page.getByText('Eingaberunde ohne Zeitlimit')).toBeVisible();
  for (const { page } of [lena, ben]) await expect(videoLink(page)).toHaveCount(0);
  await readyAndPreload(lena, ben, ['Aus', 'Aus', 'Eingabe']);
  for (const { page, clipResponses } of [lena, ben]) {
    await expect(year(page)).toBeEditable();
    await expect(videoLink(page)).toHaveCount(0);
    expect(clipResponses).toHaveLength(1);
  }

  // Keep the demo reveal without a video for Lena. Supply the optional catalog field for Ben.
  const watch = 'https://www.youtube.com/watch?v=aBcD_eF-1gH';
  await ben.page.route('**/api/status.php', async route => {
    const response = await route.fetch();
    const json = await response.json() as RoomResponse;
    const reveal = json.state.round?.reveal;
    if (reveal) reveal.youtubeUrl = watch;
    await route.fulfill({ response, json });
  });
  const song = await songForRound(lena.api, await lena.api.status(room));
  await year(lena.page).fill(String(song.releaseYear));
  await lena.page.getByRole('button', { name: 'Tipp abgeben' }).click();
  await expect(lena.page.getByText(song.title, { exact: true })).toBeVisible();
  await expect(videoLink(lena.page)).toHaveCount(0);
  const link = videoLink(ben.page);
  await expect(link).toHaveCount(1);
  await expect(link).toHaveAttribute('href', watch);
  await expect(ben.page.locator('iframe, embed, object, video, audio')).toHaveCount(0);

  // The site fixture blocks external traffic. Intercept only this deliberate navigation.
  const context = ben.page.context();
  await context.route(watch, route => route.fulfill({ contentType: 'text/plain', body: 'OK' }), { times: 1 });
  const [navigation, tab] = await Promise.all([
    context.waitForEvent('request', request => request.isNavigationRequest() && request.url() === watch),
    ben.page.waitForEvent('popup'),
    link.click(),
  ]);
  expect(await navigation.headerValue('referer')).toBeNull();
  await expect(tab).toHaveURL(watch);
  await expect(ben.page).toHaveURL(invite);
});
