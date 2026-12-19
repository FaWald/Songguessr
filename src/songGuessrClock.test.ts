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

  it('rejects unhealthy samples and keeps a low-latency estimate until it ages', () => {
    const clock = new ServerClock();
    clock.observe(epoch, 0, 1_200);
    clock.observe(epoch, 20, 10);
    clock.observe(NaN, 0, 10);
    expect(clock.now(1_200)).toBeNull();

    clock.observe(epoch + 1_400, 1_390, 1_410);
    clock.observe(epoch + 1_900, 1_500, 2_000);
    clock.observe(epoch + 999, 1_388, 1_395); // A later-finishing promise with an older receipt timestamp.
    expect(clock.now(2_000)).toBe(epoch + 2_000);
    clock.observe(epoch + 12_050, 11_990, 12_010);
    expect(clock.now(12_010)).toBe(epoch + 12_060);
  });
});

it('plans future playback and an elapsed modulo-loop offset on the audio timeline', () => {
  expect(planLoop(12_000, 10_400, 4, 3)).toEqual({ when: 5.6, offset: 0 });
  expect(planLoop(12_000, 24_750, 9, 3)).toEqual({ when: 9, offset: 0.75 });
  expect(planLoop(12_000, 24_000, 9, 3)).toEqual({ when: 9, offset: 0 });
  expect([2_001, 2_000, 1, 0, -1].map(countdownSeconds)).toEqual([3, 2, 1, 0, 0]);
});
