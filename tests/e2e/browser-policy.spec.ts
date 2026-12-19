import { expect, test } from '@playwright/test';

test('the production page blocks external fetches but allows links without sending the room URL', async ({ page }) => {
  const outside = 'https://songguessr-test.invalid/';
  let fetches = 0;
  await page.route(`${outside}**`, async route => {
    if (!route.request().isNavigationRequest()) fetches++;
    await route.fulfill({ contentType: 'text/plain', body: 'OK', headers: { 'access-control-allow-origin': '*' } });
  });

  await page.goto('./?raum=ABC123');
  test.skip(await page.locator('script[src$="/@vite/client"]').count() !== 0, 'CSP is applied to production builds only.');

  const fetchSucceeded = await page.evaluate(async (url) => {
    document.addEventListener('securitypolicyviolation', event => {
      if (event.effectiveDirective === 'connect-src') {
        document.documentElement.dataset.externalFetchBlocked = 'true';
      }
    });
    return fetch(url).then(() => true, () => false);
  }, `${outside}probe`);
  expect(fetchSucceeded).toBe(false);
  await expect(page.locator('html')).toHaveAttribute('data-external-fetch-blocked', 'true');
  expect(fetches).toBe(0);

  const article = `${outside}link`;
  await page.evaluate(url => {
    const link = document.createElement('a');
    link.href = url;
    link.textContent = 'Externer Testlink';
    document.body.append(link);
  }, article);
  const [navigation] = await Promise.all([
    page.waitForRequest(request => request.isNavigationRequest() && request.url() === article),
    page.getByRole('link', { name: 'Externer Testlink' }).click(),
  ]);
  expect(await navigation.headerValue('referer')).toBeNull();
  await expect(page).toHaveURL(article);
});
