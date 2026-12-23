import { describe, expect, it } from 'vitest';
import { countdownSeconds, planLoop, ServerClock } from './songGuessrClock';

describe('monotonic server clock', () => {
  const epoch = 1_800_000_000_000;

  it('uses the request midpoint and advances without reading the local wall clock', () => {
    const clock = new ServerClock();
    expect(clock.now(100)).toBeNull();
    clock.observe(epoch, 100, 160);
    expect(clock.now(160)).toBe(epoch + 30);
    expect(clock.now(2_660)).toBe(epoch + 2_530);
  });

  it('rejects invalid timestamps and requests older than the measurement window', () => {
    const clock = new ServerClock();
    clock.observe(epoch, 20, 10);
    clock.observe(NaN, 0, 10);
    clock.observe(epoch, 0, Infinity);
    clock.observe(epoch, 0, 60_000);
    expect(clock.now(60_000)).toBeNull();
  });

  it('uses a slow midpoint until a faster sample arrives and keeps the better estimate until it ages', () => {
    const clock = new ServerClock();
    clock.observe(epoch, 0, 1_200);
    expect(clock.now(1_200)).toBe(epoch + 600);
    clock.observe(epoch + 700, 50, 1_350);
    expect(clock.now(1_350)).toBe(epoch + 750);
    clock.observe(epoch + 1_400, 1_390, 1_410);
    clock.observe(epoch + 1_900, 1_500, 2_000);
    clock.observe(epoch + 999, 1_388, 1_395); // A later-finishing promise with an older receipt timestamp.
    expect(clock.now(2_000)).toBe(epoch + 2_000);
    clock.observe(epoch + 12_050, 11_950, 12_050);
    expect(clock.now(12_050)).toBe(epoch + 12_100);
  });

  it('prefers a recent fast response when the best sample expires during a slow request', () => {
    const clock = new ServerClock();
    clock.observe(epoch + 10, 0, 20);
    clock.observe(epoch + 9_000, 9_000, 9_100);
    clock.observe(epoch + 9_100, 9_100, 10_300);
    expect(clock.now(10_300)).toBe(epoch + 10_250);
  });

  it('advances from the confirmed server time when the shortest midpoint is already behind', () => {
    const clock = new ServerClock();
    clock.observe(epoch, 0, 1_200);
    clock.observe(epoch + 2_500, 1_200, 2_500);
    expect(clock.now(2_500)).toBe(epoch + 2_500);
    expect(clock.now(3_250)).toBe(epoch + 3_250);
  });
});

it('plans future playback and an elapsed modulo-loop offset on the audio timeline', () => {
  expect(planLoop(12_000, 10_400, 4, 3)).toEqual({ when: 5.6, offset: 0 });
  expect(planLoop(12_000, 24_750, 9, 3)).toEqual({ when: 9, offset: 0.75 });
  expect(planLoop(12_000, 24_000, 9, 3)).toEqual({ when: 9, offset: 0 });
  expect([2_001, 2_000, 1, 0, -1].map(countdownSeconds)).toEqual([3, 2, 1, 0, 0]);
});
