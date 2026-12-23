import type { RoomResponse, RoomState } from '../../src/protocol';
import {
  advanceRoomTime, clickAction, currentRound, enterRoom, expect, readyAndPreload, scores, songForRound, test,
} from './game-fixture';

test('players with the same nicknames in two rooms keep separate clips, private tips and results', async ({ site }) => {
  const [lena, ben, otherLena, otherBen] = await Promise.all(Array.from({ length: 4 }, () => site.player()));
  const [left, right] = await Promise.all([enterRoom(lena, ben), enterRoom(otherLena, otherBen)]);
  expect(left.code).not.toBe(right.code);
  expect(new Set([...left.players, ...right.players].map(player => player.id)).size).toBe(4);
  await otherLena.page.getByRole('radio', { name: '60 Sekunden' }).click();
  await expect(otherBen.page.getByText(/60 Sekunden Antwortzeit/)).toBeVisible();
  const [first, second] = await Promise.all([readyAndPreload(lena, ben), readyAndPreload(otherLena, otherBen)]);
  expect(currentRound(first).id).not.toBe(currentRound(second).id);

  // Distinct spellings make each private answer distinguishable from the published solution.
  const players = [
    { player: lena, room: first, artist: 'NEON HAFEN', feedback: 'correct' },
    { player: ben, room: first, artist: 'Morgenchor', feedback: 'wrong' },
    { player: otherLena, room: second, artist: 'Abendchor', feedback: 'wrong' },
    { player: otherBen, room: second, artist: 'neonhafen', feedback: 'correct' },
  ];
  function expectPrivate(view: unknown, artist: string, revealed = false) {
    const json = JSON.stringify(view);
    expect(json).not.toMatch(/clip-\d+\.wav|"(clipFile|song|titleAliases|artistAliases|correctOptions|responses|hit|acceptedChanges|windowId)":/);
    if (!revealed) expect(json).not.toMatch(/Neonhafen|"(winnerId|myFeedback)":/);
    for (const peer of players) {
      if (peer.artist !== artist) expect(json).not.toContain(peer.artist);
    }
  }

  await Promise.all(players.map(async ({ player: { page, clipResponses }, room, artist }) => {
    const cookies = await page.context().cookies(site.baseURL);
    expect(cookies.some(({ httpOnly, sameSite, secure }) =>
      httpOnly && sameSite === 'Lax' && (secure || site.baseURL.startsWith('http:')))).toBe(true);
    const input = page.getByRole('textbox', { name: 'Interpret / Band' });
    await expect(input).toBeEditable();
    expect(clipResponses.map(url => [url.searchParams.get('room'), url.searchParams.get('roundId')]))
      .toEqual([[room.code, currentRound(room).id]]);
    await page.getByRole('radio', { name: /Nachtbus$/ }).click();
    const [response] = await Promise.all([
      page.waitForResponse(reply => reply.url().endsWith('/api/action.php')
        && reply.request().postDataJSON().answers?.artist === artist),
      input.fill(artist),
    ]);
    expect(Boolean(response.request().headers()['x-csrf-token'])).toBe(true);
    const saved = await response.json() as RoomResponse;
    expect(saved.guess).toBe('saved');
    expectPrivate([room, saved], artist);
  }));

  async function checkGroup(room: RoomState, winner?: 'Lena' | 'Ben') {
    const members = players.filter(entry => entry.room.code === room.code);
    expect(members).toHaveLength(2);
    const title = currentRound(room).options.title!.find(option => option.label === 'Nachtbus')!.id;
    for (const { player, artist, feedback } of members) {
      const state = await player.api.status(room.code);
      const round = currentRound(state);
      expectPrivate(state, artist, Boolean(winner));
      expect(round.id).toBe(currentRound(room).id);
      expect(round.myAnswers).toEqual({ title, artist });
      if (!winner) {
        expect(state.phase).toBe('playing');
        expect(scores(state)).toEqual({ Lena: 0, Ben: 0 });
        expect(round.reveal).toBeNull();
        for (const option of round.options.title!) expect(Object.keys(option).sort()).toEqual(['id', 'label']);
        await expect(player.page.getByRole('textbox', { name: 'Interpret / Band' })).toHaveValue(artist);
      } else {
        expect(state.phase).toBe('reveal');
        expect(scores(state)).toEqual(winner === 'Lena' ? { Lena: 2, Ben: 0 } : { Lena: 0, Ben: 2 });
        expect(round.reveal?.winnerNickname).toBe(winner);
        expect(round.myFeedback).toBe(feedback);
        expect(JSON.stringify(state)).not.toContain(feedback === 'correct' ? '"wrong"' : '"correct"');
        await expect(player.page.getByText(feedback === 'correct' ? 'Richtig' : 'Falsch', { exact: true })).toBeVisible();
      }
    }
  }

  await Promise.all([checkGroup(first), checkGroup(second)]);
  await advanceRoomTime(first.code, 15_000, [lena.api, ben.api]);
  await Promise.all([checkGroup(first, 'Lena'), checkGroup(second)]);
  await advanceRoomTime(first.code, 5_000, [lena.api, ben.api]);
  const { state: next } = await clickAction(lena.page, 'Nächste Runde', 'advance');
  expect(next.previousReveal?.roundId).toBe(currentRound(first).id);
  for (const { player, room } of players) {
    const state = await player.api.status(room.code);
    expect((await songForRound(player.api, state)).title).toBe(room.code === first.code ? 'Kreisellicht' : 'Nachtbus');
  }
  await advanceRoomTime(second.code, 60_000, [otherLena.api, otherBen.api]);
  await checkGroup(second, 'Ben');
  expect(scores(await ben.api.status(first.code))).toEqual({ Lena: 2, Ben: 0 });
});
