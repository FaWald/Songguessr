const BEST_SAMPLE_WINDOW_MS = 10_000;

export class ServerClock {
  private samples: { lowerBound: number; rtt: number; receivedAt: number }[] = [];
  private offset: number | null = null;

  observe(serverTime: number, sentAt: number, receivedAt: number): void {
    const rtt = receivedAt - sentAt;
    if (!Number.isFinite(serverTime) || !Number.isFinite(rtt) || rtt < 0 || rtt > BEST_SAMPLE_WINDOW_MS) {
      return;
    }

    const latest = this.samples.at(-1);
    if (latest && receivedAt < latest.receivedAt) return;

    // Even a slower response proves the server was at least this far ahead at receipt.
    this.samples = this.samples.filter(sample => receivedAt - sample.receivedAt < BEST_SAMPLE_WINDOW_MS);
    this.samples.push({ lowerBound: serverTime - receivedAt, rtt, receivedAt });
    const best = this.samples.reduce((a, b) => a.rtt < b.rtt ? a : b);
    const midpoint = best.lowerBound + best.rtt / 2;
    this.offset = this.samples.reduce((offset, sample) => Math.max(offset, sample.lowerBound), midpoint);
  }

  now(monotonicTime: number): number | null {
    return this.offset === null ? null : monotonicTime + this.offset;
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
