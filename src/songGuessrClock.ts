const BEST_SAMPLE_WINDOW_MS = 10_000;

export class ServerClock {
  private samples: { offset: number; rtt: number; receivedAt: number }[] = [];

  observe(serverTime: number, sentAt: number, receivedAt: number): void {
    const rtt = receivedAt - sentAt;
    if (!Number.isFinite(serverTime) || !Number.isFinite(rtt) || rtt < 0 || rtt > BEST_SAMPLE_WINDOW_MS) {
      return;
    }

    const latest = this.samples.at(-1);
    if (latest && receivedAt < latest.receivedAt) return;

    // The shortest RTT gives the tightest midpoint estimate. Keep it first, with slower
    // responses as fallbacks only if they will outlive the faster samples.
    this.samples = this.samples.filter(sample =>
      receivedAt - sample.receivedAt < BEST_SAMPLE_WINDOW_MS && sample.rtt < rtt);
    this.samples.push({ offset: serverTime - (sentAt + rtt / 2), rtt, receivedAt });
  }

  now(monotonicTime: number): number | null {
    const best = this.samples[0];
    return best ? monotonicTime + best.offset : null;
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
