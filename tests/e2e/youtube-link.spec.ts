import type { Page } from '@playwright/test';
import { catalogTest } from './catalog-fixture';
import { clickAction, currentRound, enterRoom, expect, readyAndPreload, roomURL, songForRound } from './game-fixture';

const videoLink = (page: Page) => page.getByRole('link', { name: /Auf YouTube ansehen/ });
const year = (page: Page) => page.getByRole('textbox', { name: 'Erscheinungsjahr' });

const watch = 'https://www.youtube.com/watch?v=aBcD_eF-1gH';
for (const [variant, url, expected] of [
  ['Watch', 'https://www.youtube.com/watch?other=1&v=aBcD_eF-1gH', watch],
  ['short URL', 'https://youtu.be/aBcD_eF-1gH?si=tracking', watch],
  ['Embed', 'https://www.youtube.com/embed/aBcD_eF-1gH?start=5', watch],
  ['Live', 'https://youtube.com/live/aBcD_eF-1gH#t=15', watch],
  ['Shorts', 'https://m.youtube.com/shorts/aBcD_eF-1gH', watch],
  ['invalid host', 'https://www.youtube.com.example.invalid/watch?v=aBcD_eF-1gH', undefined],
  ['no video', undefined, undefined],
] as const) {
  catalogTest(`YouTube ${variant}: only a released solution can offer the catalog video`, async ({ site, catalogFiles }) => {
    await catalogFiles.tenDemoSongs(url);
    const [lena, ben] = catalogFiles.players;
    const { code: room } = await enterRoom(lena, ben);
    await lena.api.action({ action: 'rules', room, rules: { title: 'off', artist: 'off', year: 'text' } });
    const invite = roomURL(site.baseURL, room);
    await expect(lena.page.getByText('Eingaberunde ohne Zeitlimit')).toBeVisible();
    for (const { page } of catalogFiles.players) await expect(videoLink(page)).toHaveCount(0);
    const preload = await readyAndPreload(lena, ben, ['Aus', 'Aus', 'Eingabe']);
    expect(JSON.stringify(preload)).not.toMatch(/youtu|aBcD_eF-1gH/);
    for (const { page, api, clipResponses } of catalogFiles.players) {
      await expect(year(page)).toBeEditable();
      await expect(videoLink(page)).toHaveCount(0);
      expect(JSON.stringify(await api.status(room))).not.toMatch(/youtu|aBcD_eF-1gH/);
      expect(clipResponses).toHaveLength(1);
    }

    const song = await songForRound(lena.api, preload);
    await year(lena.page).fill(String(song.releaseYear));
    const { state, guess } = await clickAction(lena.page, 'Tipp abgeben', 'guess');
    expect(guess).toBe('won');
    expect(currentRound(state).reveal?.youtubeUrl).toBe(expected);
    for (const { page, api } of catalogFiles.players) {
      await expect(page.getByText(song.title, { exact: true })).toBeVisible();
      expect(currentRound(await api.status(room)).reveal).toEqual(currentRound(state).reveal);
      await expect(page.locator('iframe, embed, object, video, audio')).toHaveCount(0);
      if (expected) await expect(videoLink(page)).toHaveAttribute('href', expected);
      else await expect(videoLink(page)).toHaveCount(0);
    }
    if (!expected) return;

    // The site fixture blocks external traffic. Intercept only this deliberate navigation.
    const context = ben.page.context();
    await context.route(watch, route => route.fulfill({ contentType: 'text/plain', body: 'OK' }), { times: 1 });
    const [navigation, tab] = await Promise.all([
      context.waitForEvent('request', request => request.isNavigationRequest() && request.url() === watch),
      ben.page.waitForEvent('popup'),
      videoLink(ben.page).click(),
    ]);
    expect(await navigation.headerValue('referer')).toBeNull();
    await expect(tab).toHaveURL(watch);
    await expect(ben.page).toHaveURL(invite);
  });
}
