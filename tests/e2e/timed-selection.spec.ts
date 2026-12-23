import { setTimeout as delay } from 'node:timers/promises';
import type { Locator } from '@playwright/test';
import type { Answers, AnswerSeconds, RoomResponse, RoomState, Rules } from '../../src/protocol';
import { currentRound, enterRoom, expect, expectSameTimedResult, readyAndPreload, roomURL, scores, songForRound, test } from './game-fixture';
import type { PlayerBrowser } from './game-fixture';
import { afterNaturalLoop, firstSound, stopped } from './web-audio';

async function startSelection(lena: PlayerBrowser, ben: PlayerBrowser, rules: Rules, answerSeconds: AnswerSeconds = 10) {
  const { code: room } = await enterRoom(lena, ben);
  await lena.api.action({ action: 'rules', room, rules, answerSeconds });
  await expect(lena.page.getByRole('radio', { name: `${answerSeconds} Sekunden` })).toBeChecked();
  const labels = { off: 'Aus', choice: 'A/B/C/D', text: 'Eingabe' };
  await readyAndPreload(lena, ben, [rules.title, rules.artist, rules.year].map(mode => labels[mode]));
  await expect(lena.page.getByRole('timer', { name: 'Sekunden bis zum Rundenstart' })).toBeVisible();
  const state = await lena.api.status(room);
  const round = currentRound(state);
  expect(round.answerEndsAt).toBe(round.startAt! + answerSeconds * 1_000);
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

async function reloadResult({ page, api }: PlayerBrowser, expected: RoomState) {
  const result = currentRound(expected);
  const winner = result.reveal!.winnerNickname;
  await page.reload();
  const panel = page.getByRole('region', { name: winner ? 'Treffer!' : 'Kein Treffer' });
  await expect(panel).toContainText(winner ? `${winner} gewinnt die Runde.` : '0 Punkte');
  expectSameTimedResult(await api.status(expected.code), expected);
}

test('a pending choice is locked locally, then both tabs show the choice that reached the server first', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const rules = { title: 'choice', artist: 'text', year: 'choice' } as const;
  const { room, round } = await startSelection(lena, ben, rules, 30);
  const { page } = ben;
  const second = await page.context().newPage();
  await second.goto(roomURL(site.baseURL, room));
  await second.getByRole('button', { name: 'Ton aktivieren' }).click();

  const [local, firstOnServer] = round.options.title!;
  const year = round.options.year![0];
  const tip = page.getByRole('form', { name: 'Dein Tipp' });
  const localChoice = tip.getByRole('radio', { name: local.label });
  const serverChoice = tip.getByRole('radio', { name: firstOnServer.label });
  const otherTab = second.getByRole('form', { name: 'Dein Tipp' });
  const status = tip.getByRole('status');
  const delayed = page.waitForResponse(response => response.url().endsWith('/api/action.php')
    && response.request().postDataJSON().answers?.title === local.id);
  let release!: () => void;
  const held = new Promise<void>(resolve => { release = resolve; });
  await page.route('**/api/action.php', async route => {
    if (route.request().postDataJSON().answers?.title === local.id) await held;
    await route.continue();
  });

  try {
    await localChoice.click();
    await expect(localChoice).toBeChecked();
    await expect(serverChoice).toBeDisabled();
    await expect(status).toContainText('ausstehend');
    await expect(tip.getByRole('textbox')).toBeEditable();
    await change(tip.getByRole('radio', { name: year.label }), { year: year.id });
    await expect(status).toContainText('ausstehend');
    await expect(tip.getByRole('group', { name: 'Songtitel' })).toContainText('Auswahl noch nicht bestätigt');
    await expect(tip.getByRole('group', { name: 'Erscheinungsjahr' })).toContainText('Auswahl gesichert');
    await change(otherTab.getByRole('radio', { name: firstOnServer.label }), { title: firstOnServer.id, year: year.id });
    await expect(serverChoice).toBeChecked();
    await expect(localChoice).toBeDisabled();
    await expect(status).toHaveText('Gesichert');
  } finally {
    release();
  }
  const saveReply = await delayed;
  const delayedSave = await saveReply.json() as RoomResponse;
  expect(currentRound(delayedSave.state).myAnswers).toEqual({ title: firstOnServer.id, year: year.id });
  await expect(serverChoice).toBeChecked();
  await second.reload();
  await expect(otherTab.getByRole('radio', { name: firstOnServer.label })).toBeChecked();
  await expect(otherTab.getByRole('status')).toHaveText('Gesichert');
  await second.getByRole('button', { name: 'Ton aktivieren' }).click();
  await expect(otherTab.getByRole('textbox')).toBeEditable();
  await expect(otherTab.getByRole('radio', { name: local.label })).toBeDisabled();
});

test('a first choice stays locked offline and retries with the same edit ID on reconnect', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, round } = await startSelection(lena, ben, { title: 'off', artist: 'off', year: 'choice' }, 30);
  const [choice, other] = round.options.year!;
  const { page } = ben;
  const form = page.getByRole('form', { name: 'Dein Tipp' });
  const status = form.getByRole('status');
  const select = form.getByRole('radio', { name: choice.label });
  const nextGuess = () => page.waitForRequest(request => request.url().endsWith('/api/action.php')
    && request.postDataJSON().action === 'guess');
  const attempt = nextGuess();
  const retry = attempt.then(nextGuess);
  await page.context().setOffline(true);
  try {
    await select.click();
    await expect(select).toBeChecked();
    await expect(form.getByRole('radio', { name: other.label })).toBeDisabled();
    await expect(status).toContainText('unterbrochen');
    await expect(form).toContainText('Noch keine Antwort bestätigt.');
    expect(await (await attempt).response()).toBeNull();
  } finally {
    await page.context().setOffline(false);
  }
  const retried = await retry;
  expect(retried.postDataJSON()).toMatchObject({ answers: { year: choice.id }, changeId: (await attempt).postDataJSON().changeId });
  await expect(status).toHaveText('Gesichert');
  await expect(select).toBeChecked();
  expect(currentRound(await ben.api.status(room)).myAnswers).toEqual({ year: choice.id });
});

test('a definitively rejected choice can be replaced before the deadline', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, round } = await startSelection(lena, ben, { title: 'off', artist: 'off', year: 'choice' }, 30);
  const [attempted, replacement] = round.options.year!;
  const { page, api } = ben;
  const form = page.getByRole('form', { name: 'Dein Tipp' });
  const status = form.getByRole('status');
  const first = form.getByRole('radio', { name: attempted.label });
  const next = form.getByRole('radio', { name: replacement.label });

  // An option outside the live round gets a definitive rejection from PHP.
  await page.route('**/api/action.php', route => {
    const body = route.request().postDataJSON();
    return route.continue(body.action === 'guess' && body.answers.year === attempted.id
      ? { postData: JSON.stringify({ ...body, answers: { year: 'not-an-option' } }) }
      : undefined);
  });
  const [rejected] = await Promise.all([
    page.waitForResponse(response => response.url().endsWith('/api/action.php') && response.status() === 422),
    first.click(),
  ]);
  expect(await rejected.json()).toMatchObject({ error: { code: 'invalid_answers' } });
  await expect(status).toHaveText('Änderung abgelehnt');
  expect(currentRound(await api.status(room)).myAnswers).toBeNull();
  await expect(next).toBeEnabled({ timeout: 2_000 });
  await expect(first).not.toBeChecked();

  const [fresh] = await Promise.all([
    page.waitForRequest(request => request.url().endsWith('/api/action.php')
      && request.postDataJSON().answers?.year === replacement.id),
    change(next, { year: replacement.id }),
  ]);
  expect(fresh.postDataJSON().changeId).not.toBe(rejected.request().postDataJSON().changeId);
  await expect(status).toHaveText('Gesichert');
  await expect(next).toBeChecked();
  await expect(first).toBeDisabled();
});

test('two browsers retain one timed award after a replay, concurrent hits and a late deletion', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, round, song } = await startSelection(lena, ben, { title: 'off', artist: 'text', year: 'choice' });
  const peer = await ben.api.onRaceServer();
  const correct = round.options.year!.find(option => option.label === String(song.releaseYear))!;
  await Promise.all([lena, ben].map(({ page }) => change(page.getByRole('radio', { name: correct.label }), { year: correct.id })));
  const answers = { year: correct.id, artist: song.artist };

  const hit = { action: 'guess', room, roundId: round.id, answers, changeId: 'new-hit' } as const;
  const draft = { ...hit, changeId: 'previous-band', answers: { artist: 'Eine andere Band' } };
  expect((await ben.api.action(draft)).guess).toBe('saved');
  const [host, guest] = await Promise.all([lena.api.action(hit), peer.action(hit)]);
  const replay = await peer.action(draft);
  expect(currentRound(replay.state).myAnswers).toEqual(answers);
  expect([host.guess, guest.guess]).toEqual(['saved', 'saved']);
  expect(host.state.revision).not.toBe(guest.state.revision);
  expect(JSON.stringify([replay, host, guest])).not.toMatch(/"(winnerId|hit|myFeedback|changeId|acceptedChanges)":/);
  const hostFirst = host.state.revision < guest.state.revision;
  const winnerId = hostFirst ? host.state.me : guest.state.me;
  const expected = hostFirst ? { Lena: 2, Ben: 0 } : { Lena: 0, Ben: 2 };

  // Let the three requests below reach the deadline before either browser's regular polls.
  await Promise.all([lena, ben].map(async ({ page }) => {
    await expect(page.getByRole('radio', { checked: true })).toHaveValue(correct.id);
    await page.route('**/api/status.php', route => route.abort('internetdisconnected'));
  }));
  const open = await peer.status(room);
  expect(open.phase).toBe('playing');
  expect(scores(open)).toEqual({ Lena: 0, Ben: 0 });
  await delay(round.answerEndsAt! - open.serverTime + 20);
  const [lenaEnd, benEnd, late] = await Promise.all([
    lena.api.status(room), peer.status(room),
    (hostFirst ? lena.api : peer).action({ ...hit, answers: {}, changeId: 'too-late' }),
  ]);
  expect(late.guess).toBe('closed');
  for (const state of [lenaEnd, benEnd, late.state]) {
    expect(state.phase).toBe('reveal');
    expect(currentRound(state)).toMatchObject({ id: round.id, myAnswers: answers, reveal: { winnerId, points: 2 } });
    expect(currentRound(state).advanceAt).toBe(currentRound(lenaEnd).advanceAt);
    expect(scores(state)).toEqual(expected);
  }
  await Promise.all([lena, ben].map(player => player.page.unroute('**/api/status.php')));
  await Promise.all([reloadResult(lena, lenaEnd), reloadResult(ben, benEnd)]);
});

test('rapid choices in different categories retain the typed band while it remains editable', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, round, song } = await startSelection(lena, ben, { title: 'choice', artist: 'text', year: 'choice' });
  const { page, api } = lena;
  const band = page.getByRole('textbox', { name: 'Interpret / Band' });
  const title = round.options.title!.find(option => option.label === song.title)!.id;
  const year = round.options.year!.find(option => option.label === String(song.releaseYear))!.id;
  const saved = async () => currentRound(await api.status(room)).myAnswers;
  await band.fill(song.artist);
  await expect.poll(saved, { timeout: 2_000 }).toEqual({ artist: song.artist });

  // Both independent fields are picked in the same browser task, before either save can be acknowledged.
  const picks = page.getByRole('radio', { name: song.title }).or(page.getByRole('radio', { name: String(song.releaseYear) }));
  await expect(picks).toHaveCount(2);
  await picks.evaluateAll(radios => radios.forEach(radio => (radio as HTMLInputElement).click()));
  await expect.poll(saved, { timeout: 2_000 }).toEqual({ title, artist: song.artist, year });
  await expect(page.getByRole('radio', { checked: true })).toHaveCount(2);
  await expect(band).toHaveValue(song.artist);
  await band.clear();
  await expect.poll(saved, { timeout: 2_000 }).toEqual({ title, year });
});

test('a timed year choice stays locked through a loop and reveals unanswered and wrong answers privately', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { room, song, round } = await startSelection(lena, ben, { title: 'off', artist: 'off', year: 'choice' });
  for (const { page } of [lena, ben]) {
    await expect(page.getByRole('button', { name: 'Tipp abgeben' })).toHaveCount(0);
    await expect(page.getByRole('timer', { name: 'Verbleibende Antwortzeit' })).toContainText('10 s');
  }

  const correct = round.options.year!.find(option => option.label === String(song.releaseYear))!;
  const others = round.options.year!.filter(option => option !== correct);
  expect(others).toHaveLength(3);
  expect(currentRound(await lena.api.status(room)).myAnswers).toBeNull();
  await change(ben.page.getByRole('radio', { name: new RegExp(`${others[0].label}$`) }), { year: others[0].id });
  await expect(ben.page.getByText(/\b(?:richtig|falsch|Treffer|unvollständig)\b/i)).toHaveCount(0);
  await Promise.all([lena, ben].map(({ page }) => afterNaturalLoop(page, 0)));
  await expect(lena.page.getByRole('radio').first()).toBeEnabled();
  await expect(lena.page.getByRole('radio', { checked: true })).toHaveCount(0);
  await expect(ben.page.getByRole('radio', { checked: true })).toHaveValue(others[0].id);
  await expect(ben.page.getByRole('radio', { name: correct.label })).toBeDisabled();
  expect(currentRound(await lena.api.status(room)).myAnswers).toBeNull();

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
  await Promise.all([lena, ben].map(async player => reloadResult(player, await player.api.status(room))));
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
  const { song, round } = await startSelection(lena, ben, { title: 'off', artist: 'text', year: 'choice' });
  const saved = round.options.year!.find(option => option.label === String(song.releaseYear))!;
  const form = ben.page.getByRole('form', { name: 'Dein Tipp' });
  const status = form.getByRole('status');
  const band = form.getByRole('textbox', { name: 'Interpret / Band' });
  await change(form.getByRole('radio', { name: saved.label }), { year: saved.id });
  await band.fill(song.artist);
  await expect(status).toHaveText('Gesichert');

  let release!: () => void;
  const held = new Promise<void>(resolve => { release = resolve; });
  await ben.page.route('**/api/action.php', async route => {
    await held;
    await route.abort('internetdisconnected');
  }, { times: 1 });
  try {
    await band.fill('Andere Band');
    await expect(status).toContainText('ausstehend', { timeout: 2_000 });
    await expect(form).toContainText(`Zuletzt bestätigt: ${song.artist} · ${saved.label}`);
  } finally {
    release();
  }
  await expect(status).toContainText('unterbrochen');
  await expect(band).toHaveValue('Andere Band');
  await expect(form).toContainText(`Zuletzt bestätigt: ${song.artist} · ${saved.label}`);
  await expect(lena.page.getByText(/Zuletzt bestätigt/)).toHaveCount(0);
  await expect(ben.page.getByRole('region', { name: 'Treffer!' })).toContainText('Ben gewinnt die Runde.', { timeout: 12_000 });
});
