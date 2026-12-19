const MAX_SAMPLE_RTT_MS = 1_000;
const BEST_SAMPLE_WINDOW_MS = 10_000;

export class ServerClock {
  private sample: { offset: number; rtt: number; receivedAt: number } | null = null;

  observe(serverTime: number, sentAt: number, receivedAt: number): void {
    const rtt = receivedAt - sentAt;
    if (!Number.isFinite(serverTime) || !Number.isFinite(rtt) || rtt < 0 || rtt > MAX_SAMPLE_RTT_MS) {
      return;
    }

    const best = this.sample;
    if (!best || (receivedAt >= best.receivedAt
      && (rtt <= best.rtt || receivedAt - best.receivedAt >= BEST_SAMPLE_WINDOW_MS))) {
      // Map the server epoch to the performance.now() timeline using the RTT midpoint.
      this.sample = { offset: serverTime - (sentAt + rtt / 2), rtt, receivedAt };
    }
  }

  now(monotonicTime: number): number | null {
    return this.sample ? monotonicTime + this.sample.offset : null;
  }
}

export function planLoop(startAt: number, serverNow: number, audioNow: number, duration: number) {
  const untilStart = (startAt - serverNow) / 1_000;
  return {
    when: audioNow + Math.max(0, untilStart),
    offset: Math.max(0, -untilStart) % duration,
  };
}

export function countdownSeconds(remainingMs: number): number {
  return Math.max(0, Math.ceil(remainingMs / 1_000));
}
