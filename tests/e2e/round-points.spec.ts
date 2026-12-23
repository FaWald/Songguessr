import type { RoomState } from '../../src/protocol';
import { advanceRoomTime, clickAction, currentRound, enterRoom, expect, readyAndPreload, scores, test } from './game-fixture';

test('a round without a full hit shows personal points and keeps the public awards in history', async ({ site }) => {
  const [lena, ben] = await Promise.all([site.player(), site.player()]);
  const { code: room } = await enterRoom(lena, ben);
  const first = await readyAndPreload(lena, ben);
  const options = currentRound(first).options.title!;
  const artist = 'NEON HAFEN';
  const privateTip = 'Mein privater Irrtum';

  const views: RoomState[] = await Promise.all([
    { player: lena, index: options.findIndex(option => option.label === 'Nachtbus'), band: privateTip },
    { player: ben, index: options.findIndex(option => option.label !== 'Nachtbus'), band: artist },
  ].map(async ({ player: { page, api }, index, band }) => {
    const input = page.getByRole('textbox', { name: 'Interpret / Band' });
    await expect(input).toBeEditable();
    const option = options[index];
    await page.getByRole('radio', { name: `${'ABCD'[index]} ${option.label}`, exact: true }).click();
    await input.fill(band);
    await expect.poll(async () => currentRound(await api.status(room)).myAnswers).toEqual({ title: option.id, artist: band });
    await expect(page.getByRole('list', { name: 'Punkte dieser Runde' })).toHaveCount(0);
    await expect(page.getByRole('group', { name: 'Nur für dich' })).toHaveCount(0);
    return api.status(room);
  }));
  for (const [index, state] of views.entries()) {
    expect(scores(state)).toEqual({ Lena: 0, Ben: 0 });
    expect(currentRound(state).reveal).toBeNull();
    expect(JSON.stringify(state)).not.toMatch(/myCorrectCategories|"awards"/);
    expect(JSON.stringify(state)).not.toContain(index === 0 ? artist : privateTip);
  }

  await advanceRoomTime(room, 15_000, [lena.api, ben.api]);
  for (const { page, api } of [lena, ben]) {
    const result = page.getByRole('region', { name: 'Kein Treffer' });
    const awards = result.getByRole('list', { name: 'Punkte dieser Runde' });
    await expect(awards.getByRole('listitem')).toHaveText([/Lena\s*\+1 Punkt/, /Ben\s*\+1 Punkt/]);
    const own = result.getByRole('group', { name: 'Nur für dich' });
    await expect(own).toContainText('Deine Punkte: +1 Punkt');
    if (page === lena.page) {
      await expect(own).toContainText(/Songtitel: Nachtbus\s*· \+1 Punkt/);
      await expect(own).toContainText(/Mein privater Irrtum\s*· 0 Punkte/);
      await expect(result).not.toContainText(artist);
    } else {
      await expect(own).toContainText(/NEON HAFEN\s*· \+1 Punkt/);
      await expect(result).not.toContainText(privateTip);
    }
    expect(scores(await api.status(room))).toEqual({ Lena: 1, Ben: 1 });
  }

  await advanceRoomTime(room, 5_000, [lena.api, ben.api]);
  await clickAction(lena.page, 'Nächste Runde', 'advance');
  const history = ben.page.getByRole('group', { name: 'Letzte Auflösung' });
  await history.getByText('Letzte Auflösung · Runde 1').click();
  await expect(history).toContainText('Kein Treffer.');
  await expect(history.getByRole('list', { name: 'Punkte dieser Runde' }).getByRole('listitem'))
    .toHaveText([/Lena\s*\+1 Punkt/, /Ben\s*\+1 Punkt/]);
  await expect(history).not.toContainText(privateTip);
  await expect(history).not.toContainText(artist);
  expect(currentRound(await ben.api.status(room)).reveal).toBeNull();
});
