import { planLoop } from './songGuessrClock';

const ENABLE_HINT = 'Der Ton ist nicht aktiv. Tippe auf „Ton aktivieren“.';
const UNSUPPORTED = 'Dieser Browser unterstützt keine Web-Audio-Wiedergabe.';

export class AudioUnavailable extends Error {}

function browserAudioContext(): AudioContext {
  const Audio = globalThis.AudioContext
    ?? (globalThis as typeof globalThis & { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!Audio) throw new AudioUnavailable(UNSUPPORTED);
  return new Audio();
}

export class SongGuessrAudio {
  private graph: { context: AudioContext; gain: GainNode } | null = null;
  private loop: { roundId: string; source: AudioBufferSourceNode; when: number } | null = null;
  private tone: { oscillator: OscillatorNode; gain: GainNode } | null = null;
  private unlocked = false;
  private disposed = false;
  private unavailable = false;
  private unlocking: Promise<boolean> | null = null;
  private cancelResume: (() => void) | null = null;

  constructor(
    private volume: number,
    private readonly onChange: () => void,
    private readonly makeContext = browserAudioContext,
  ) {}

  get enabled(): boolean {
    return this.unlocked && this.graph?.context.state === 'running';
  }

  get issue(): string {
    return this.unavailable ? UNSUPPORTED : ENABLE_HINT;
  }

  setVolume(volume: number): void {
    this.volume = volume;
    if (this.graph) this.graph.gain.gain.value = volume;
  }

  unlock(): Promise<boolean> {
    this.unlocking ??= this.resume().finally(() => { this.unlocking = null; });
    return this.unlocking;
  }

  testTone(): void {
    const graph = this.graph;
    if (!graph || !this.enabled) throw new Error(ENABLE_HINT);
    this.stopTone();
    const { context, gain } = graph;
    const oscillator = context.createOscillator();
    const envelope = context.createGain();
    this.tone = { oscillator, gain: envelope };
    const t = context.currentTime;
    try {
      oscillator.frequency.value = 440;
      envelope.gain.setValueAtTime(0, t);
      envelope.gain.linearRampToValueAtTime(0.18, t + 0.025);
      envelope.gain.linearRampToValueAtTime(0, t + 0.18);
      oscillator.connect(envelope);
      envelope.connect(gain);
      oscillator.onended = () => this.stopTone();
      oscillator.start(t);
      oscillator.stop(t + 0.18);
    } catch (error) {
      this.stopTone();
      throw error;
    }
  }

  async decode(bytes: ArrayBuffer): Promise<AudioBuffer> {
    const buffer = await this.getGraph().context.decodeAudioData(bytes);
    if (!Number.isFinite(buffer.duration) || buffer.duration <= 0) throw new Error('Empty audio clip');
    return buffer;
  }

  play(roundId: string, buffer: AudioBuffer, startAt: number, serverNow: number): void {
    const graph = this.graph;
    if (!graph || !this.enabled || this.loop?.roundId === roundId) return;
    this.stop();
    const source = graph.context.createBufferSource();
    source.buffer = buffer;
    source.loop = true;
    source.connect(graph.gain);
    const { when, offset } = planLoop(startAt, serverNow, graph.context.currentTime, buffer.duration);
    try {
      source.start(when, offset);
    } catch (error) {
      source.disconnect();
      throw error;
    }
    this.loop = { roundId, source, when };
  }

  msUntilPlaying(roundId: string): number | null {
    if (!this.enabled || this.loop?.roundId !== roundId || !this.graph) return null;
    return Math.max(0, (this.loop.when - this.graph.context.currentTime) * 1_000);
  }

  isPlaying(roundId: string): boolean {
    return this.msUntilPlaying(roundId) === 0;
  }

  stop(): void {
    const loop = this.loop;
    if (!loop) return;
    this.loop = null;
    loop.source.disconnect();
    try { loop.source.stop(); } catch { /* Already stopped. */ }
  }

  stopTone(): void {
    const tone = this.tone;
    if (!tone) return;
    this.tone = null;
    tone.oscillator.onended = null;
    tone.oscillator.disconnect();
    tone.gain.disconnect();
    try { tone.oscillator.stop(); } catch { /* Already stopped. */ }
  }

  dispose(): void {
    this.disposed = true;
    this.cancelResume?.();
    this.stop();
    this.stopTone();
    this.closeGraph();
  }

  private async resume(): Promise<boolean> {
    if (this.disposed) return false;
    try {
      const { context } = this.getGraph();
      if (context.state !== 'running') {
        // Call resume in the gesture handler, before any asynchronous work.
        const resumed = context.resume();
        let timer: ReturnType<typeof setTimeout> | undefined;
        const interrupted = new Promise<never>((_, reject) => {
          this.cancelResume = () => reject(new Error(ENABLE_HINT));
          timer = setTimeout(this.cancelResume, 1_500);
        });
        try {
          await Promise.race([resumed, interrupted]);
        } finally {
          clearTimeout(timer);
          this.cancelResume = null;
        }
      }
      if (this.disposed || context.state !== 'running') return false;
      this.unlocked = true;
      return true;
    } catch {
      return false;
    }
  }

  private getGraph() {
    if (this.disposed) throw new Error(ENABLE_HINT);
    if (this.graph && this.graph.context.state !== 'closed') return this.graph;
    this.closeGraph();
    let context: AudioContext;
    try {
      context = this.makeContext();
      this.unavailable = false;
    } catch (error) {
      this.unavailable = error instanceof AudioUnavailable;
      throw error;
    }
    const gain = context.createGain();
    gain.gain.value = this.volume;
    gain.connect(context.destination);
    context.addEventListener('statechange', this.stateChanged);
    return (this.graph = { context, gain });
  }

  private readonly stateChanged = () => {
    if (!this.enabled) {
      this.stop();
      this.stopTone();
    }
    this.onChange();
  };

  private closeGraph(): void {
    if (!this.graph) return;
    const { context, gain } = this.graph;
    this.graph = null;
    this.unlocked = false;
    context.removeEventListener('statechange', this.stateChanged);
    gain.disconnect();
    if (context.state !== 'closed') void context.close().catch(() => {});
  }
}
