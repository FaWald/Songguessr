import type { Locator } from '@playwright/test';
import type { Answers, RoomResponse, Rules } from '../../src/protocol';
import { currentRound, expect, roomURL, scores, songForRound, test } from './game-fixture';
import type { PlayerBrowser } from './game-fixture';
import { afterNaturalLoop, firstSound, stopped } from './web-audio';

async function startSelection(lena: PlayerBrowser, ben: PlayerBrowser, rules: Rules) {
  const { state: { code: room } } = await lena.api.action({ action: 'create', nickname: 'Lena' });
  await ben.api.action({ action: 'join', room, nickname: 'Ben' });
  await lena.api.action({ action: 'rules', room, rules, answerSeconds: 10 });
  await Promise.all([lena, ben].map(async ({ page }) => {
    await page.goto(roomURL(lena.api.baseURL, room));
    await page.getByRole('button', { name: 'Ton testen & bereit' }).click();
  }));
  const start = lena.page.getByRole('button', { name: 'Spiel starten' });
  if (await start.count()) await start.click();
  await expect(lena.page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' })).toBeVisible({ timeout: 25_000 });
  const state = await lena.api.status(room);
  const round = currentRound(state);
  expect(round.answerEndsAt).toBe(round.startAt! + 10_000);
  const song = await songForRound(lena.api, state);
  await firstSound([lena, ben].map(({ page }) => ({ page, clipIndex: 0 })), round.startAt!);
  return { room, song, round };
}

async function change(control: Locator, answers: Answers) {
  const [response] = await Promise.all([
    control.page().waitForResponse(response => response.url().endsWith('/api/action.php')
      && response.request().postDataJSON().action === 'guess', { timeout: 2_000 }),
    control.click(),
  ]);
  expect(response.ok()).toBe(true);
  const saved = await response.json() as RoomResponse;
  expect(saved.guess).toBe('saved');
  expect(saved.state.phase).toBe('playing');
  expect(currentRound(saved.state).myAnswers).toEqual(answers);
  expect(currentRound(saved.state).myFeedback).toBeUndefined();
  expect(currentRound(saved.state).reveal).toBeNull();
  expect(scores(saved.state)).toEqual({ Lena: 0, Ben: 0 });
}

test('rapid edits in a mixed round retain the typed band and never restore cleared choices', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, round, song } = await startSelection(lena, ben, { title: 'choice', artist: 'text', year: 'choice' });
  const { page, api } = lena;
  const band = page.getByRole('textbox', { name: 'Interpret / Band' });
  const title = round.options.title!.find(option => option.label === song.title)!.id;
  const year = round.options.year!.find(option => option.label === String(song.releaseYear))!.id;
  const saved = async () => currentRound(await api.status(room)).myAnswers;
  await change(page.getByRole('radio', { name: song.title }), { title });
  await change(page.getByRole('radio', { name: String(song.releaseYear) }), { title, year });
  await band.fill(song.artist);
  await expect.poll(saved, { timeout: 2_000 }).toEqual({ title, artist: song.artist, year });

  // Both edits happen in the same browser task, before a save can be acknowledged.
  const clear = page.getByRole('button', { name: /Auswahl löschen/ });
  await expect(clear).toHaveCount(2);
  await clear.evaluateAll(buttons => buttons.forEach(button => (button as HTMLButtonElement).click()));
  await expect.poll(saved, { timeout: 2_000 }).toEqual({ artist: song.artist });
  await expect(page.getByRole('radio', { checked: true })).toHaveCount(0);
  await expect(band).toHaveValue(song.artist);
  await band.clear();
  await expect.poll(saved, { timeout: 2_000 }).toEqual({});
});

test('a timed year choice stays editable through a loop and reveals cleared and wrong answers privately', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, song, round } = await startSelection(lena, ben, { title: 'off', artist: 'off', year: 'choice' });
  for (const { page } of [lena, ben]) {
    await expect(page.getByRole('button', { name: 'Tipp abgeben' })).toHaveCount(0);
    await expect(page.getByRole('timer', { name: 'Verbleibende Antwortzeit' })).toContainText('10 s');
  }

  const correct = round.options.year!.find(option => option.label === String(song.releaseYear))!;
  const others = round.options.year!.filter(option => option !== correct);
  expect(others).toHaveLength(3);
  for (const { id, label } of [...others, correct]) {
    await change(lena.page.getByRole('radio', { name: new RegExp(`${label}$`) }), { year: id });
    await expect(lena.page.getByText(/\b(?:richtig|falsch|Treffer|unvollständig)\b/i)).toHaveCount(0);
  }
  expect(currentRound(await ben.api.status(room)).myAnswers).toBeNull();
  await change(ben.page.getByRole('radio', { name: new RegExp(`${others[0].label}$`) }), { year: others[0].id });
  await change(lena.page.getByRole('button', { name: 'Auswahl löschen' }), {});
  await Promise.all([lena, ben].map(({ page }) => afterNaturalLoop(page, 0)));
  await expect(lena.page.getByRole('radio').first()).toBeEnabled();
  await expect(lena.page.getByRole('radio', { checked: true })).toHaveCount(0);
  await expect(ben.page.getByRole('radio', { checked: true })).toHaveValue(others[0].id);
  expect(currentRound(await lena.api.status(room)).myAnswers).toEqual({});

  for (const { page } of [lena, ben]) {
    const result = page.getByRole('region', { name: 'Kein Treffer' });
    await expect(result).toBeVisible({ timeout: 9_000 });
    await expect(result).toContainText('0 Punkte');
    await expect(result).toContainText(song.title);
    await expect(result).toContainText(song.artist);
    await expect(result).toContainText(String(song.releaseYear));
    await expect(page.getByText('0 Pkt.', { exact: true })).toHaveCount(2);
    await expect(page.getByRole('radio')).toHaveCount(0);
  }
  await expect(lena.page.getByText('Unvollständig', { exact: true })).toBeVisible();
  await expect(lena.page.getByText('Falsch', { exact: true })).toHaveCount(0);
  await expect(lena.page.getByText(others[0].label, { exact: true })).toHaveCount(0);
  await expect(ben.page.getByText('Falsch', { exact: true })).toBeVisible();
  await expect(ben.page.getByText(others[0].label, { exact: true })).toBeVisible();
  await expect(ben.page.getByText('Unvollständig', { exact: true })).toHaveCount(0);
});

test('two early hits play until the deadline and a stalled poll cannot extend the music or editing', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, song, round } = await startSelection(lena, ben, { title: 'choice', artist: 'choice', year: 'choice' });
  for (const { page } of [lena, ben]) {
    const answers: Answers = {};
    for (const [category, label] of [['title', song.title], ['artist', song.artist], ['year', String(song.releaseYear)]] as const) {
      const option = round.options[category]!.find(item => item.label === label)!;
      answers[category] = option.id;
      await change(page.getByRole('radio', { name: label }), answers);
    }
    await expect(page.getByRole('radio', { checked: true })).toHaveCount(3);
  }
  await Promise.all([lena, ben].map(({ page }) => afterNaturalLoop(page, 0)));
  expect(scores(await lena.api.status(room))).toEqual({ Lena: 0, Ben: 0 });

  let release!: () => void;
  const held = new Promise<void>(resolve => { release = resolve; });
  let stalled = false;
  await ben.page.route('**/api/status.php', async route => {
    const response = await route.fetch();
    const { state } = await response.json() as RoomResponse;
    if (state.phase === 'playing' && state.serverTime >= round.answerEndsAt! - 2_000) {
      stalled = true;
      await held;
    }
    await route.fulfill({ response });
  });
  try {
    await expect(ben.page.getByRole('timer', { name: 'Verbleibende Antwortzeit' })).toContainText('Noch 0 s');
    expect(stalled).toBe(true);
    await expect(ben.page.getByRole('radio').first()).toBeDisabled();
    await expect(ben.page.getByRole('heading', { name: 'Antwortzeit abgelaufen' })).toBeVisible();
    await expect(ben.page.getByText(/gewinnt die Runde/)).toHaveCount(0);
    const [clip] = await stopped(ben.page, 0);
    expect(Math.abs(clip.endedAt! - clip.start.when - 10)).toBeLessThan(0.35);
  } finally {
    release();
  }
  for (const { page, api } of [lena, ben]) {
    const result = page.getByRole('region', { name: 'Treffer!' });
    await expect(result).toContainText('Lena gewinnt die Runde.');
    await expect(result).toContainText('+3 Punkte');
    await expect(result.getByText(page === lena.page ? 'Richtig' : 'Richtig, aber zu spät', { exact: true })).toBeVisible();
    expect(scores(await api.status(room))).toEqual({ Lena: 3, Ben: 0 });
  }
});

test('an unanswered selection ends on time in both browsers even when one loses contact', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room } = await startSelection(lena, ben, { title: 'off', artist: 'off', year: 'choice' });
  await ben.page.context().setOffline(true);
  try {
    await expect(ben.page.getByRole('alert')).toContainText('Verbindung ist unterbrochen');
    await afterNaturalLoop(ben.page, 0);
    await expect(ben.page.getByRole('heading', { name: 'Antwortzeit abgelaufen' })).toBeVisible();
    const [clip] = await stopped(ben.page, 0);
    expect(Math.abs(clip.endedAt! - clip.start.when - 10)).toBeLessThan(0.35);
  } finally {
    await ben.page.context().setOffline(false);
  }
  for (const { page, api } of [lena, ben]) {
    const result = page.getByRole('region', { name: 'Kein Treffer' });
    await expect(result).toContainText('Unvollständig');
    await expect(result).toContainText('0 Punkte');
    const state = await api.status(room);
    expect(currentRound(state).myAnswers).toBeNull();
    expect(scores(state)).toEqual({ Lena: 0, Ben: 0 });
    await stopped(page, 0);
  }
});

test('an interrupted correction stays distinct from the last confirmed answer until the reveal', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { song, round } = await startSelection(lena, ben, { title: 'off', artist: 'off', year: 'choice' });
  const saved = round.options.year!.find(option => option.label === String(song.releaseYear))!;
  const other = round.options.year!.find(option => option.id !== saved.id)!;
  const form = ben.page.getByRole('form', { name: 'Dein Tipp' });
  const status = form.getByRole('status');
  await change(form.getByRole('radio', { name: saved.label }), { year: saved.id });
  await expect(status).toHaveText('Gesichert');

  let release!: () => void;
  const held = new Promise<void>(resolve => { release = resolve; });
  await ben.page.route('**/api/action.php', async route => {
    await held;
    await route.abort('internetdisconnected');
  }, { times: 1 });
  const correction = form.getByRole('radio', { name: other.label });
  try {
    await correction.click();
    await expect(status).toContainText('ausstehend', { timeout: 2_000 });
    await expect(form).toContainText(`Zuletzt bestätigt: ${saved.label}`);
  } finally {
    release();
  }
  await expect(status).toContainText('unterbrochen');
  await expect(correction).toBeChecked();
  await expect(form).toContainText(`Zuletzt bestätigt: ${saved.label}`);
  await expect(lena.page.getByText(/Zuletzt bestätigt/)).toHaveCount(0);
  await expect(ben.page.getByRole('region', { name: 'Treffer!' })).toContainText('Ben gewinnt die Runde.', { timeout: 12_000 });
});
