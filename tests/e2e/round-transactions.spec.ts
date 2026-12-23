import type { APIResponse } from '@playwright/test';
import type { RoomState } from '../../src/protocol';
import {
  advanceRoomTime, clickAction, currentRound, enterRoom, expect, firstPreload, lobbyTimer, openRematch, readyBoth,
  roomURL, scores, songForRound, test,
} from './game-fixture';
import type { GameApi, PlayerBrowser } from './game-fixture';

async function enterPlaying(lena: GameApi, ben: GameApi, preload: RoomState) {
  expect(preload.phase).toBe('preload');
  const { code: room } = preload;
  const { id: roundId, number } = currentRound(preload);
  const [song, guestSong] = await Promise.all([songForRound(lena, preload), songForRound(ben, preload)]);
  expect(guestSong.clipFile).toBe(song.clipFile);
  const loaded = await Promise.all([lena, ben].map(client =>
    client.action({ action: 'clipLoaded', room, roundId, ok: true, audioEnabled: true, audioSequence: number + 1 })));
  expect(loaded.some(({ state }) => state.phase === 'countdown')).toBe(true);

  await expect.poll(async () => (await lena.status(room)).phase, {
    intervals: [100, 250], timeout: 7_000,
  }).toBe('playing');
  return { roundId, year: String(song.releaseYear), clipFile: song.clipFile };
}

async function advanceAfterReveal(host: GameApi, guest: GameApi, reveal: RoomState) {
  const { code: room } = reveal;
  const { id: roundId, advanceAt } = currentRound(reveal);
  if (advanceAt === null) throw new Error('Missing reveal deadline');
  await advanceRoomTime(room, 5_000, [host, guest]);
  expect((await host.status(room)).serverTime).toBeGreaterThanOrEqual(advanceAt);
  return host.action({ action: 'advance', room, roundId });
}

async function expectNotMember(request: Promise<APIResponse>) {
  const response = await request;
  try {
    expect(response.status()).toBe(403);
    expect(await response.json()).toMatchObject({ error: { code: 'not_member' } });
  } finally {
    await response.dispose();
  }
}

test('Concurrent correct tips award one winner; stale and cross-room tips do not mutate play; rematch resets scores',
  async ({ site }, info) => {
    // The ten countdowns and the original windows' timeout still run in real time.
    info.setTimeout(180_000);
    const [lena, ben, cora] = await Promise.all([site.player(), site.player(), site.player()]);
    const { state: created } = await lena.api.action({ action: 'create', nickname: 'Lena' });
    const room = created.code;
    const { state: joined } = await ben.api.action({ action: 'join', room, nickname: 'Ben' });
    const { state: other } = await cora.api.action({ action: 'create', nickname: 'Cora' });
    expect(other.code).not.toBe(room);

    const yearOnly = { title: 'off', artist: 'off', year: 'text' } as const;
    const { state: rules } = await lena.api.action({ action: 'rules', room, rules: yearOnly });
    await Promise.all([lena, ben].map(({ api }) => api.action({
      action: 'ready', room, ready: true, revision: rules.revision, audioEnabled: true, audioSequence: 1,
    })));
    const guestRaceApi = await ben.api.onRaceServer();
    const initial = await firstPreload(room, [lena.api, guestRaceApi]);
    expect((await guestRaceApi.status(room)).me, 'Race listener must see Ben in the shared room DB').toBe(joined.me);
    info.annotations.push({
      type: 'race',
      description: guestRaceApi === ben.api
        ? 'Simultaneous clients on one listener; for separate PHP workers set SONGGUESSR_E2E_RACE_URL.'
        : 'Concurrent submissions to two PHP listeners sharing the same database and session storage.',
    });

    const first = await enterPlaying(lena.api, ben.api, initial);
    const correct = { action: 'guess', room, roundId: first.roundId, changeId: 'first', answers: { year: first.year } } as const;
    await test.step('An unrelated room session cannot access this room, clip or guessing endpoint', async () => {
      await expectNotMember(cora.api.rawStatus(room));
      await expectNotMember(cora.api.clip(room, first.roundId));
      await expectNotMember(cora.api.rawAction(correct));
      const outside = await cora.api.status(other.code);
      expect(outside.phase).toBe('lobby');
      expect(outside.round).toBeNull();
      expect(scores(outside)).toEqual({ Cora: 0 });
    });

    const firstReveal = await test.step('Submit both correct tips without waiting for either reply', async () => {
      const entries = await Promise.all([lena.api.action(correct), guestRaceApi.action(correct)]);
      expect(entries.map(entry => entry.guess).sort()).toEqual(['closed', 'won']);
      const accepted = entries.find(entry => entry.guess === 'won')!;
      const winnerId = accepted.state.me;
      const winnerScore = winnerId === created.me ? { Lena: 1, Ben: 0 } : { Lena: 0, Ben: 1 };
      const [winner, peer] = winnerId === created.me ? [lena.api, await lena.api.onRaceServer()] : [ben.api, guestRaceApi];
      const retries = await Promise.all([winner.action(correct), peer.action(correct)]);
      expect(retries.map(entry => entry.state.me)).toEqual([winnerId, winnerId]);
      expect(retries.map(entry => entry.guess)).toEqual(['closed', 'closed']);
      const replies = [...entries, ...retries].map(entry => entry.state);
      for (const state of [...replies, await lena.api.status(room), await ben.api.status(room)]) {
        expect(state.phase).toBe('reveal');
        expect(currentRound(state)).toMatchObject({ id: first.roundId, reveal: { winnerId, points: 1 } });
        expect(currentRound(state).reveal).toEqual(currentRound(accepted.state).reveal);
        expect(scores(state)).toEqual(winnerScore);
      }
      return accepted.state;
    });

    const scoreboard = scores(firstReveal);
    await test.step('Both players reload the same one-point result', async () => {
      const winner = scoreboard.Lena === 1 ? 'Lena' : 'Ben';
      await Promise.all([lena, ben].map(async ({ page, api }) => {
        await page.goto(roomURL(site.baseURL, room));
        const reveal = page.getByRole('region', { name: 'Treffer!' });
        await expect(reveal).toContainText(`${winner} gewinnt die Runde.`);
        await page.reload();
        await expect(reveal).toContainText(`${winner} gewinnt die Runde.`);
        await expect(reveal).toContainText('+1 Punkt');
        expect(scores(await api.status(room))).toEqual(scoreboard);
        // The API now follows the reloaded tab. Let its original implicit window time out.
        await page.goto('about:blank');
        await expect.poll(async () => {
          const state = await api.status(room);
          return state.players.find(player => player.id === state.me)?.onlineWindows;
        }, { intervals: [1_000], timeout: 15_000 }).toBe(1);
      }));
    });

    const next = await advanceAfterReveal(lena.api, ben.api, firstReveal);
    let active = await enterPlaying(lena.api, ben.api, next.state);
    await test.step('An old round ID cannot score even with a correct answer for the new round', async () => {
      expect(active.roundId).not.toBe(first.roundId);
      const stale = await guestRaceApi.action({ ...correct, answers: { year: active.year } });
      expect(stale.guess).toBe('closed');
      for (const state of [stale.state, await lena.api.status(room)]) {
        expect(state.phase).toBe('playing');
        expect(currentRound(state)).toMatchObject({ id: active.roundId, number: 2, reveal: null });
        expect(scores(state)).toEqual(scoreboard);
      }
    });

    await test.step('Share first place after ten songs, then open a rematch for the same two players', async () => {
      const played = new Set([first.clipFile]);
      const [oddWinner, evenWinner] = scoreboard.Lena === 1 ? [lena, ben] : [ben, lena];
      for (let number = 2; number <= initial.totalRounds; number++) {
        expect(played.has(active.clipFile)).toBe(false);
        played.add(active.clipFile);
        const winner = number % 2 === 0 ? evenWinner : oddWinner;
        const reply = await winner.api.action({
          action: 'guess', room, roundId: active.roundId, changeId: `year-${number}`, answers: { year: active.year },
        });
        expect(reply.guess).toBe('won');
        const { state } = await advanceAfterReveal(lena.api, ben.api, reply.state);
        if (number === initial.totalRounds) {
          expect(state.phase).toBe('finale');
          expect(state.round).toBeNull();
          expect(scores(state)).toEqual({ Lena: 5, Ben: 5 });
        } else {
          active = await enterPlaying(lena.api, ben.api, state);
        }
      }
      expect(played.size).toBe(10);

      const invite = roomURL(site.baseURL, room);
      const sharedFirst = [/Platz 1\s*Lena.*5 Pkt\./, /Platz 1\s*Ben.*5 Pkt\./];
      await Promise.all([lena, ben].map(async ({ page }) => {
        await page.goto(invite);
        await expect(page.getByRole('heading', { name: 'Geteilter Sieg' })).toBeVisible();
        await expect(page.getByText('Lena und Ben gewinnen die Partie.')).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Rangliste' })).toBeVisible();
        await expect(page.getByRole('listitem')).toHaveText(sharedFirst);
      }));
      await openRematch(lena, ben, room);
      for (const [player, identity] of [[lena, created.me], [ben, joined.me]] as const) {
        await expect(player.page.getByRole('button', { name: 'Ton testen & bereit', exact: true })).toBeVisible();
        const lobby = await player.api.status(room);
        expect(lobby).toMatchObject({
          phase: 'lobby', code: room, hostId: created.me, me: identity, round: null, rules: yearOnly, lobbyEndsAt: null,
        });
        expect(lobby.players.map(({ id, ready }) => [id, ready])).toEqual([[created.me, false], [joined.me, false]]);
        expect(scores(lobby)).toEqual({ Lena: 0, Ben: 0 });
        const previous = player.page.getByRole('group', { name: 'Rangliste der letzten Partie' });
        await previous.getByText('Rangliste der letzten Partie').click();
        await expect(previous.getByRole('heading', { name: 'Geteilter Sieg' })).toBeVisible();
        await expect(previous.getByRole('listitem')).toHaveText(sharedFirst);
        await expect(player.page.getByText('Letzte Auflösung · Runde 10')).toBeVisible();
      }
      await expect(lobbyTimer(lena.page)).toHaveCount(0);
      expect(scores(await cora.api.status(other.code))).toEqual({ Cora: 0 });
    });
  });

test('Ben can read a missed finale in the rematch lobby; Carla and a replacement named Ben cannot', async ({ site }) => {
  const [lena, ben, carla, replacement] = await Promise.all([site.player(), site.player(), site.player(), site.player()]);
  const { code: room, me: benId } = await enterRoom(lena, ben);
  const invite = roomURL(site.baseURL, room);
  const newcomers = [carla.api, replacement.api];
  await lena.page.getByRole('radio', { name: '10 Sekunden' }).click();
  await expect(ben.page.getByText(/10 Sekunden Antwortzeit/)).toBeVisible();
  await readyBoth(lena, ben);
  await advanceRoomTime(room, 15_000, [lena.api, ben.api], newcomers);
  await expect.poll(async () => (await lena.api.status(room)).phase).toBe('countdown');
  await advanceRoomTime(room, 3_500, [lena.api, ben.api], newcomers);
  const first = currentRound(await ben.api.status(room));
  const title = first.options.title!.find(option => option.label === 'Nachtbus')!.id;
  for (const [player, artist] of [[lena, 'Mein privater Tipp'], [ben, 'Neon Hafen']] as const) {
    const result = await player.api.action({ action: 'guess', room, roundId: first.id, changeId: 'band', answers: { title, artist } });
    expect(result.guess).toBe('saved');
  }

  // Ben misses both the reveal and the finale, including all status replies during those phases.
  await ben.page.goto('about:blank');
  await advanceRoomTime(room, 70_000, [lena.api], [ben.api, ...newcomers]);
  await expect(lena.page.getByText('Falsch', { exact: true })).toBeVisible();
  await lena.page.getByRole('button', { name: 'Partie vorzeitig beenden' }).click();
  const { state: finale } = await clickAction(lena.page, 'Zum Finale', 'finishEarly');
  expect(scores(finale)).toEqual({ Lena: 1, Ben: 2 });
  await advanceRoomTime(room, 10_000, [lena.api], [ben.api, ...newcomers]);
  const { state: lobby } = await clickAction(lena.page, 'Revanche', 'rematch');
  expect(lobby).toMatchObject({ code: room, round: null, answerSeconds: 10, lobbyEndsAt: null });
  expect(lobby.players.map(player => player.consented)).toEqual([false, false]);
  expect(scores(lobby)).toEqual({ Lena: 0, Ben: 0 });

  await ben.page.goto(invite);
  const standings = ben.page.getByRole('group', { name: 'Rangliste der letzten Partie' });
  await expect(standings).toBeVisible();
  await standings.getByText('Rangliste der letzten Partie').click();
  await expect(standings.getByRole('listitem')).toHaveText([/Platz 1\s*Ben\s*Du.*2 Pkt\./, /Platz 2\s*Lena.*1 Pkt\./]);
  const back = await ben.api.status(room);
  expect(back).toMatchObject({ me: benId, previousReveal: { roundId: first.id, winnerId: benId } });
  expect(JSON.stringify([lobby, back])).not.toMatch(/Mein privater Tipp|Neon Hafen|myAnswers|myFeedback/);
  await readyBoth(lena, ben);
  const reveal = ben.page.getByRole('group', { name: 'Letzte Auflösung' });
  await reveal.getByText('Letzte Auflösung · Runde 1').click();
  await expect(reveal.getByRole('definition')).toHaveText(['Nachtbus', 'Neonhafen', '2014']);
  await expect(reveal).toContainText('Ben gewinnt die Runde.');
  await expect(reveal.getByRole('list', { name: 'Punkte dieser Runde' }).getByRole('listitem'))
    .toHaveText([/Lena\s*\+1 Punkt/, /Ben\s*\+2 Punkte/]);

  async function join({ page, api }: PlayerBrowser, nickname: string) {
    await page.goto(invite);
    await page.getByRole('textbox', { name: 'Spitzname' }).fill(nickname);
    const { state } = await clickAction(page, 'Beitreten', 'join');
    for (const view of [state, await api.status(room)]) {
      expect(view).toMatchObject({ phase: 'lobby', previousStandings: null, previousReveal: null, round: null });
      expect(JSON.stringify(view)).not.toContain('Neonhafen');
    }
    await expect(page.getByRole('region', { name: 'Mitspielende' })).toBeVisible();
    await expect(page.getByRole('group', { name: /Rangliste der letzten Partie|Letzte Auflösung/ })).toHaveCount(0);
    return state.me;
  }

  await join(carla, 'Carla');
  await expect(lobbyTimer(ben.page)).toHaveCount(0);
  await expect(standings.getByText('2 Pkt.')).toBeVisible();
  await expect(reveal.getByText('Nachtbus')).toBeVisible();
  await ben.page.goto('about:blank');
  await advanceRoomTime(room, 10_000, [lena.api, carla.api], [ben.api, replacement.api]);
  await lena.page.getByRole('button', { name: 'Platz freigeben: Ben' }).click();
  await clickAction(lena.page, 'Ja, Platz freigeben', 'removePlayer');
  await expectNotMember(ben.api.rawStatus(room));
  expect(await join(replacement, 'Ben')).not.toBe(benId);
  expect((await lena.api.status(room)).previousStandings).toEqual(back.previousStandings);

  for (const { page } of [carla, replacement]) await clickAction(page, 'Ton testen & bereit', 'ready');
  await expect(lobbyTimer(lena.page)).toBeVisible();
  const next = await firstPreload(room, [lena.api, ...newcomers]);
  expect(next).toMatchObject({ previousStandings: null, previousReveal: null, answerSeconds: 10, totalRounds: 10 });
  expect(scores(next)).toEqual({ Lena: 0, Ben: 0, Carla: 0 });
  expect(currentRound(next).id).not.toBe(first.id);
  expect((await songForRound(lena.api, next)).title).toBe('Nachtbus');
  await expect(lena.page.getByRole('group', { name: /Rangliste der letzten Partie|Letzte Auflösung/ })).toHaveCount(0);
});
