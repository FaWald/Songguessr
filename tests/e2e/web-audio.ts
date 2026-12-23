import { expect } from '@playwright/test';
import type { BrowserContext, Page } from '@playwright/test';

interface Start {
  when: number;
  offset: number;
  loop: boolean;
  epochMs: number;
  contextTime: number;
}

interface ClipTrace {
  start: Start;
  stops: { when: number; contextTime: number }[];
  loopWrites: boolean[];
  endedAt: number | null;
  loop: boolean;
  duration: number;
  contextTime: number;
  contextState: AudioContextState;
}

declare global {
  interface Window {
    songGuessrAudioTrace: () => ClipTrace[];
    suspendSongGuessrAudio: () => Promise<void>;
  }
}

export async function installAudioProbe(context: BrowserContext) {
  await context.addInitScript(() => {
    const proto = AudioBufferSourceNode.prototype;
    const start = proto.start;
    const stop = proto.stop;
    const loop = Object.getOwnPropertyDescriptor(proto, 'loop')!;
    type EventLog = Pick<ClipTrace, 'stops' | 'loopWrites' | 'endedAt'>;
    const logs = new WeakMap<AudioBufferSourceNode, EventLog>();
    const started: { node: AudioBufferSourceNode; start: Start; events: EventLog }[] = [];
    const log = (node: AudioBufferSourceNode) => {
      let events = logs.get(node);
      if (!events) {
        events = { stops: [], loopWrites: [], endedAt: null };
        logs.set(node, events);
      }
      return events;
    };

    // Call the native methods; only observe the live context clock and the native ended event.
    let toneContext: BaseAudioContext | undefined;
    const playTone = OscillatorNode.prototype.start;
    OscillatorNode.prototype.start = function (this: OscillatorNode, ...args: Parameters<typeof playTone>) {
      playTone.apply(this, args);
      toneContext = this.context;
    };
    proto.start = function (this: AudioBufferSourceNode, ...args: Parameters<typeof start>) {
      const [when = 0, offset = 0] = args;
      const sample = {
        when, offset, loop: this.loop, contextTime: this.context.currentTime,
        epochMs: performance.timeOrigin + performance.now(),
      };
      start.apply(this, args);
      const events = log(this);
      this.addEventListener('ended', () => { events.endedAt = this.context.currentTime; }, { once: true });
      started.push({ node: this, start: sample, events });
    };
    proto.stop = function (this: AudioBufferSourceNode, ...args: Parameters<typeof stop>) {
      const contextTime = this.context.currentTime;
      stop.apply(this, args);
      log(this).stops.push({ when: args[0] ?? 0, contextTime });
    };
    Object.defineProperty(proto, 'loop', {
      ...loop,
      set(this: AudioBufferSourceNode, value: boolean) {
        loop.set!.call(this, value);
        log(this).loopWrites.push(this.loop);
      },
    });
    window.songGuessrAudioTrace = () => started.map(({ node, start: sample, events }) => ({
      start: sample,
      ...events,
      loop: node.loop,
      duration: node.buffer?.duration ?? 0,
      contextTime: node.context.currentTime,
      contextState: node.context.state,
    }));
    window.suspendSongGuessrAudio = async () => {
      const audio = started.at(-1)?.node.context ?? toneContext;
      if (!(audio instanceof AudioContext)) throw new Error('No clip or test tone to suspend');
      await audio.suspend();
    };
  });
}

export const audioTrace = (page: Page) => page.evaluate(() => window.songGuessrAudioTrace());
export const suspendAudio = (page: Page) => page.evaluate(() => window.suspendSongGuessrAudio());

export async function watchAudioContexts(page: Page) {
  // Keep observing the browser's native audio contexts even when a document's trace is gone.
  const session = await page.context().newCDPSession(page);
  const running = new Set<string>();
  const update = ({ context }: { context: { contextId: string; contextState: string } }) => {
    if (context.contextState === 'running') running.add(context.contextId);
    else running.delete(context.contextId);
  };
  session.on('WebAudio.contextCreated', update);
  session.on('WebAudio.contextChanged', update);
  session.on('WebAudio.contextWillBeDestroyed', ({ contextId }) => running.delete(contextId));
  await session.send('WebAudio.enable');
  return async () => {
    for (const contextId of running) {
      try {
        await session.send('WebAudio.getRealtimeData', { contextId });
        return true;
      } catch (error) {
        // A renderer change can remove the context without delivering its destruction event.
        if (!(error instanceof Error) || !error.message.includes('Cannot find BaseAudioContext with such id')) throw error;
        running.delete(contextId);
      }
    }
    return false;
  };
}

export interface ListeningPlayer {
  page: Page;
  clipIndex: number;
}

export async function firstSound(players: ListeningPlayer[], serverStartAt: number) {
  const times = await Promise.all(players.map(async ({ page, clipIndex }) => {
    const firstEditable = await page.waitForFunction(index => {
      const fields = [...document.querySelectorAll(
        'form[aria-label="Dein Tipp"] :is(input:not([type="hidden"]), button[type="submit"])',
      )];
      if (!fields.some(field => field.matches('input')) || fields.some(field => field.matches(':disabled, [readonly]')
        || field.closest('[aria-disabled="true"]'))) return null;
      return { clip: window.songGuessrAudioTrace()[index] };
    }, clipIndex, { timeout: 8_000 });
    const clip = (await firstEditable.jsonValue())?.clip;
    await firstEditable.dispose();
    if (!clip) throw new Error('Guess controls opened without starting a Web Audio source');
    expect(clip.contextState).toBe('running');
    expect(clip.start.when).toBeGreaterThan(clip.start.contextTime);
    expect(clip.start.offset).toBe(0);
    expect(clip.start.loop).toBe(true);
    expect(clip.loopWrites).toContain(true);
    expect(clip.duration).toBeGreaterThan(0);
    const delta = clip.contextTime - clip.start.when;
    expect(delta, 'Guessing opens at the scheduled Web Audio start').toBeGreaterThanOrEqual(-0.02);
    expect(delta, 'Guessing does not wait for a later status poll').toBeLessThan(0.3);
    return clip.start.epochMs + (clip.start.when - clip.start.contextTime) * 1_000;
  }));
  for (const time of times) {
    expect(Math.abs(time - serverStartAt), 'Audio starts at the server’s scheduled instant (ms)').toBeLessThan(350);
  }
  expect(Math.max(...times) - Math.min(...times), 'Scheduled starts in the two browsers (ms)').toBeLessThan(300);
}

export async function afterNaturalLoop(page: Page, clipIndex: number, loops = 1) {
  const initial = (await audioTrace(page))[clipIndex];
  const wrapped = await page.waitForFunction(({ index, loops }) => {
    const clip = window.songGuessrAudioTrace()[index];
    return clip && clip.contextTime - clip.start.when + clip.start.offset > loops * clip.duration;
  }, { index: clipIndex, loops }, { timeout: Math.ceil(loops * initial.duration * 1_000) + 5_000 });
  await wrapped.dispose();
  const trace = await audioTrace(page);
  expect(trace).toHaveLength(clipIndex + 1);
  expect(trace[clipIndex]).toMatchObject({ loop: true, stops: [], endedAt: null, contextState: 'running' });
}

export async function stopped(page: Page, clipIndex: number) {
  await expect.poll(async () => (await audioTrace(page))[clipIndex]?.endedAt).toEqual(expect.any(Number));
  const trace = await audioTrace(page);
  expect(trace).toHaveLength(clipIndex + 1);
  const { stops, endedAt } = trace[clipIndex];
  expect(stops).toHaveLength(1);
  expect(stops[0].when).toBeLessThanOrEqual(stops[0].contextTime + 0.02);
  expect(endedAt).toBeGreaterThanOrEqual(stops[0].contextTime);
  expect(endedAt! - stops[0].contextTime).toBeLessThan(0.5);
  return trace;
}
