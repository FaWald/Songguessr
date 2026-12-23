import type { Locator, Page } from '@playwright/test';
import { enterRoom, expect, firstPreload, lobbyTimer, readyAndPreload, readyBoth, test } from './game-fixture';
import { suspendAudio } from './web-audio';

const phone = { viewport: { width: 320, height: 568 }, isMobile: true, hasTouch: true };
const tip = (page: Page) => page.getByRole('form', { name: 'Dein Tipp' });
const submit = (page: Page) => page.getByRole('button', { name: 'Tipp abgeben' });
const answerTime = (page: Page) => page.getByRole('timer', { name: 'Verbleibende Antwortzeit' });

// Check the visible hit area, including the full label of a radio button. A fixed bar can
// obscure it even when the browser reports a viewport intersection of 100 percent.
async function expectUncovered(control: Locator) {
  await expect.poll(() => control.evaluate(element => {
    const target = element instanceof HTMLInputElement && element.type === 'radio' ? element.labels![0] : element;
    const { top, bottom, left, right } = target.getBoundingClientRect();
    const { offsetTop, offsetLeft, height, width } = window.visualViewport!;
    return top >= offsetTop && bottom <= offsetTop + height && left >= offsetLeft && right <= offsetLeft + width
      && [top + 2, bottom - 2].every(y => target.contains(document.elementFromPoint((left + right) / 2, y)));
  }), { message: `${control} should be fully visible and unobstructed`, timeout: 2_000 }).toBe(true);
}

async function expectKeyboardFocus(control: Locator) {
  await expect(control).toBeFocused();
  await expectUncovered(control);
  expect(await control.evaluate(element => {
    const tile = element instanceof HTMLInputElement && element.type === 'radio' ? element.labels![0] : element;
    return [tile, ...tile.querySelectorAll('*')].some(node => {
      const style = getComputedStyle(node);
      return style.opacity !== '0' && parseFloat(style.outlineWidth) >= 2;
    });
  }), `${control} has a visible focus ring`).toBe(true);
}

test('keyboard room creation explains a missing nickname in German', async ({ site }) => {
  const { page } = await site.player();
  await page.goto(site.baseURL);
  await expect(page.locator('html')).toHaveAttribute('lang', 'de');
  await expect(page.getByRole('button', { name: 'Raum erstellen' })).toBeEnabled();
  await page.keyboard.press('Tab');
  await expectKeyboardFocus(page.getByRole('link', { name: 'Zum Inhalt' }));
  await page.keyboard.press('Enter');
  await page.keyboard.press('Tab');
  const nickname = page.getByRole('textbox', { name: 'Spitzname' });
  await expectKeyboardFocus(nickname);
  await page.keyboard.press('Enter');
  await expect(nickname).toHaveJSProperty('validationMessage', 'Gib einen Spitznamen ein.');
  await page.keyboard.type('Lena');
  await page.keyboard.press('Enter');
  await expect(page.getByRole('textbox', { name: 'Einladungslink' })).toBeVisible();
});

test('a single timed category shows the start, countdown and answer time in turn on desktop and phone', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player(phone)]);
  await enterRoom(lena, ben);
  const artist = lena.page.getByRole('group', { name: 'Interpret / Band' });
  await artist.getByRole('radio', { name: 'Eingabe' }).press('ArrowRight');
  await expect(artist.getByRole('radio', { name: 'Aus' })).toBeChecked();
  const room = await readyBoth(lena, ben, ['A/B/C/D', 'Aus', 'Aus']);
  await expect(lobbyTimer(ben.page)).toBeInViewport({ ratio: 1 });
  await firstPreload(room, [lena.api, ben.api]);

  await Promise.all([lena, ben].map(async ({ page }) => {
    const countdown = page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' });
    await expect(countdown).toBeInViewport({ ratio: 1 });
    await expect(tip(page)).toBeHidden();
    await expect(page.getByRole('heading', { name: 'Hören & raten' })).toBeInViewport({ ratio: 1 });
    await expect(page.getByRole('timer')).toHaveCount(1);
    await expect(answerTime(page)).toBeInViewport({ ratio: 1 });
    await expect(tip(page).getByRole('status')).toHaveText('Automatische Abgabe');
    await expect(submit(page)).toBeHidden();
  }));
  const lastChoice = tip(ben.page).getByRole('radio', { name: /^D / });
  await expectUncovered(lastChoice);
  await lastChoice.tap();
  await expect(lastChoice).toBeChecked();
  await expect(tip(ben.page).getByRole('status')).toHaveText('Gesichert');
  await expectUncovered(tip(ben.page).getByRole('status'));
});

test('a locally expired round still leaves room for the mobile timer if the last status was countdown', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player(phone)]);
  await enterRoom(lena, ben);
  await lena.page.getByRole('radio', { name: '10 Sekunden' }).click();
  await expect(ben.page.getByText(/10 Sekunden Antwortzeit/)).toBeVisible();
  await readyAndPreload(lena, ben);
  const { page } = ben;
  await expect(page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' })).toBeVisible();
  await page.context().setOffline(true);
  try {
    await expect(tip(page).getByRole('textbox')).toBeEditable();
    await expect(page.getByRole('heading', { name: 'Antwortzeit abgelaufen' })).toBeVisible({ timeout: 12_000 });
    await expect(tip(page).getByRole('textbox')).toBeDisabled();
    await expect(answerTime(page)).toHaveText('Noch 0 s');
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
    await expectUncovered(page.getByRole('contentinfo'));
    await expectUncovered(answerTime(page));
  } finally {
    await page.context().setOffline(false);
  }
});

test('keyboard players can edit a mixed tip and see which control has focus', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player({ viewport: { width: 1280, height: 620 } }), site.player()]);
  await enterRoom(lena, ben);
  await readyAndPreload(lena, ben);
  const { page } = lena;
  const choices = tip(page).getByRole('group', { name: 'Songtitel' });
  const first = choices.getByRole('radio', { name: /^A / });
  const second = choices.getByRole('radio', { name: /^B / });
  const third = choices.getByRole('radio', { name: /^C / });
  await expect(first).toBeEnabled();
  await page.getByRole('link', { name: 'Zum Inhalt' }).press('Enter');
  await page.keyboard.press('Tab');
  await expectKeyboardFocus(first);
  await page.keyboard.press('ArrowRight');
  await expectKeyboardFocus(second);
  await page.keyboard.press('ArrowRight');
  await expectKeyboardFocus(third);
  await expect(choices.getByRole('radio', { checked: true })).toHaveCount(0);
  await page.keyboard.press('Space');
  await expect(third).toBeChecked();
  await expect(second).toBeDisabled();
  await page.keyboard.press('ArrowLeft');
  await expect(third).toBeChecked();
  await expectKeyboardFocus(third);
  await page.keyboard.press('Tab');
  const artist = tip(page).getByRole('textbox', { name: 'Interpret / Band' });
  await expectKeyboardFocus(artist);
  await page.keyboard.type('Neonhafen');
  await page.keyboard.press('Enter');
  await expect(artist).toHaveValue('Neonhafen');
  await expect(tip(page).getByRole('status')).toHaveText('Gesichert');
  await expectUncovered(answerTime(page));
  await expect(submit(page)).toBeHidden();
});

test('an input round keeps the field, retry message and submit button usable with a short viewport', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player(phone)]);
  await enterRoom(lena, ben);
  for (const name of ['Songtitel', 'Erscheinungsjahr']) {
    const input = lena.page.getByRole('group', { name }).getByRole('radio', { name: 'Eingabe' });
    await input.press('Space');
    await expect(input).toBeChecked();
  }
  await readyAndPreload(lena, ben, ['Eingabe', 'Eingabe', 'Eingabe']);
  const { page } = ben;
  const title = tip(page).getByRole('textbox', { name: 'Songtitel' });
  const artist = tip(page).getByRole('textbox', { name: 'Interpret / Band' });
  const year = tip(page).getByRole('textbox', { name: 'Erscheinungsjahr' });
  const feedback = tip(page).getByRole('status');
  await expect(title).toBeEditable();
  await expect(answerTime(page)).toBeHidden();
  await title.tap();
  await page.setViewportSize({ width: 320, height: 244 });
  await expectUncovered(title);
  await expectUncovered(submit(page));
  await page.keyboard.type('Nachtbus');
  await page.keyboard.press('Enter');
  await expect(feedback).toHaveText('Noch nicht richtig.');
  await expect(feedback.locator('svg')).toBeVisible();
  await expect(title).toBeFocused();
  await expectUncovered(title);
  await expectUncovered(feedback);
  await expectUncovered(submit(page));

  await page.keyboard.press('Tab');
  await expectKeyboardFocus(artist);
  await page.keyboard.type('Neonhafen');
  await page.keyboard.press('Tab');
  await expectKeyboardFocus(year);
  await expect(year).toHaveAttribute('inputmode', 'numeric');
  await page.keyboard.type('2014');
  await expectUncovered(submit(page));
  await submit(page).tap();
  await page.setViewportSize(phone.viewport);
  const result = page.getByRole('region', { name: 'Treffer!' });
  await expect(result).toContainText('Ben gewinnt die Runde.');
  await expectUncovered(result.getByRole('heading'));
  await expect(result.locator('svg').first()).toBeInViewport({ ratio: 1 });
  await expect(submit(page)).toBeHidden();
});

// Chromium has no on-screen keyboard in headless mode. Model a browser that only resizes
// and pans the visual viewport, keeping the actual mobile layout and touch targets intact.
async function keyboardViewport(page: Page, height: number, offsetTop: number) {
  await page.evaluate(({ height, offsetTop }) => {
    const viewport = window.visualViewport!;
    const resized = height !== viewport.height;
    Object.defineProperties(viewport, {
      height: { value: height, configurable: true },
      offsetTop: { value: offsetTop, configurable: true },
    });
    viewport.dispatchEvent(new Event(resized ? 'resize' : 'scroll'));
  }, { height, offsetTop });
}

test('a timed round keeps the active field, time and save status inside the visual viewport', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player({ ...phone, viewport: { width: 360, height: 640 } })]);
  await enterRoom(lena, ben);
  await lena.page.getByRole('group', { name: 'Erscheinungsjahr' }).getByRole('radio', { name: 'Eingabe' }).press('Space');
  await readyAndPreload(lena, ben, ['A/B/C/D', 'Eingabe', 'Eingabe']);
  const { page } = ben;
  const artist = tip(page).getByRole('textbox', { name: 'Interpret / Band' });
  const year = tip(page).getByRole('textbox', { name: 'Erscheinungsjahr' });
  const status = tip(page).getByRole('status');
  await tip(page).getByRole('radio', { name: /Nachtbus$/ }).tap();
  await artist.tap();
  await keyboardViewport(page, 240, 32);
  await page.keyboard.type('Neonhafen');
  await expect(status).toHaveText('Gesichert');
  await expectUncovered(artist);
  await expectUncovered(answerTime(page));
  await expectUncovered(status);
  await page.keyboard.press('Tab');
  await expectKeyboardFocus(year);
  await keyboardViewport(page, 240, 184);
  await expectUncovered(status);
  await expectUncovered(year);
  await expectUncovered(tip(page).getByText('Erscheinungsjahr', { exact: true }));
  await expectUncovered(answerTime(page));
  await expect(submit(page)).toBeHidden();
  await keyboardViewport(page, 240, 32);
  await expectUncovered(year);
  await page.context().setOffline(true);
  try {
    await page.keyboard.type('2014');
    await expect(status).toContainText('Änderung unbestätigt');
    await expect(status.locator('svg')).toBeVisible();
    const warning = page.getByRole('alert');
    await expect(warning).toContainText('Verbindung ist unterbrochen');
    await expect(warning.locator('svg')).toBeVisible();
    await expectUncovered(year);
    await expectUncovered(answerTime(page));
    await expectUncovered(status);
  } finally {
    await page.context().setOffline(false);
  }
  await expect(page.getByRole('alert')).toBeHidden();
  await keyboardViewport(page, 240, 184);
  await page.keyboard.press('Shift+Tab');
  await expectKeyboardFocus(artist);
  await page.keyboard.press('Shift+Tab');
  await expectKeyboardFocus(tip(page).getByRole('radio', { checked: true }));
});

// Sample the signal sent to the browser's audio output, independently of the volume label.
async function monitorOutput(page: Page) {
  const signal = await page.evaluateHandle(() => {
    let meter: AnalyserNode | undefined;
    AudioNode.prototype.connect = new Proxy(AudioNode.prototype.connect, {
      apply(connect, source: AudioNode, args) {
        const result = Reflect.apply(connect, source, args);
        if (args[0] === source.context.destination) {
          meter = source.context.createAnalyser();
          Reflect.apply(connect, source, [meter]);
        }
        return result;
      },
    });
    return () => {
      if (!meter || meter.context.state !== 'running') return false;
      const samples = new Float32Array(meter.fftSize);
      meter.getFloatTimeDomainData(samples);
      return samples.some(sample => sample !== 0);
    };
  });
  return () => signal.evaluate(read => read());
}

test('keyboard volume changes stay local and a touch player can restore interrupted audio', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player(phone)]);
  await enterRoom(lena, ben);
  const monitors = await Promise.all([monitorOutput(lena.page), monitorOutput(ben.page)]);
  const audio = () => Promise.all(monitors.map(read => read()));
  await lena.page.getByRole('group', { name: 'Songtitel' }).getByRole('radio', { name: 'Aus' }).press('Space');
  await readyAndPreload(lena, ben, ['Aus', 'Eingabe', 'Aus']);
  const artist = (page: Page) => tip(page).getByRole('textbox', { name: 'Interpret / Band' });
  const volume = (page: Page) => page.getByRole('slider', { name: 'Lautstärke' });
  await expect(artist(ben.page)).toBeEditable();
  await expect.poll(audio).toEqual([true, true]);
  await volume(lena.page).press('Home');
  await expectKeyboardFocus(volume(lena.page));
  await expect(volume(lena.page)).toHaveAttribute('aria-valuetext', '0 Prozent');
  await expect(volume(ben.page)).toHaveAttribute('aria-valuetext', '75 Prozent');
  await expect.poll(audio).toEqual([false, true]);
  await volume(lena.page).press('End');

  await artist(ben.page).tap();
  await ben.page.setViewportSize({ width: 320, height: 244 });
  await expectUncovered(artist(ben.page));
  await suspendAudio(ben.page);
  const enable = ben.page.getByRole('button', { name: 'Ton aktivieren' });
  await expect(artist(ben.page)).toBeDisabled();
  await expect(enable).toBeEnabled();
  await expectUncovered(enable);
  await expect(enable).toHaveAccessibleDescription(/Ton ist nicht aktiv/);
  await expect(ben.page.getByRole('button', { name: 'Clip erneut laden' })).toBeHidden();
  await enable.tap();
  await expect(artist(ben.page)).toBeEditable();
  await expect.poll(audio).toEqual([true, true]);

  await lena.page.keyboard.press('Shift+Tab');
  await expectKeyboardFocus(submit(lena.page));
  await lena.page.keyboard.press('Shift+Tab');
  await expectKeyboardFocus(artist(lena.page));
  await lena.page.keyboard.type('Neonhafen');
  await lena.page.keyboard.press('Enter');
  await expect(ben.page.getByRole('region', { name: 'Treffer!' })).toContainText('Lena gewinnt die Runde.');
});
