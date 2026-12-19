import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

// Original scores: tempo, MIDI root, lead, backing pattern, then [chord, melody] per bar.
// Pitches are semitone offsets; :n holds for n eighth notes. r is a rest.
const scores = [
  [112, 57, 'pulse', 'rail', [
    [[0, 3, 7], '0 7 10:2 7 12 10 7'],
    [[-2, 2, 5], '5 7 3:2 r 7 2 0'],
  ]],
  [118, 65, 'mallet', 'waltz', [
    [[0, 4, 7], 'r 4 9 7 2:2'],
    [[2, 5, 9], '-3 2 5 9:2 7'],
    [[-1, 2, 5], '11 9 5 2:3'],
  ]],
  [94, 60, 'air', 'drift', [
    [[0, 4, 7], '7:3 9 14:2 12:2'],
    [[-3, 0, 4], '11:2 7 4:3 2 4'],
  ]],
  [124, 62, 'glass', 'skip', [
    [[0, 3, 7], '12 6 r 7 3 10:2 8'],
    [[-2, 2, 5], 'r 2 5 11 8 7:3'],
  ]],
  [104, 55, 'wood', 'lilt', [
    [[0, 4, 7], '0:2 2 4 7 9'],
    [[5, 9, 12], '12 9 r 7:2 5'],
    [[-5, -1, 2], '2 5 4 2 0:2'],
  ]],
  [109, 68, 'reed', 'skip', [
    [[0, 3, 7], '15:2 12 10 8:2 r 3'],
    [[1, 5, 8], '1 8 10:2 12 8 5:2'],
  ]],
  [119, 60, 'chip', 'odd', [
    [[0, 4, 7], '0 12 4 12:2 6 r 7 11 14'],
    [[2, 6, 9], '9:2 14 16 11 9 6:2 2 6'],
  ]],
  [89, 61, 'silk', 'drift', [
    [[0, 4, 7], '-5:2 -3 0:2 7:3'],
    [[-4, 0, 3], '3 6:2 8:2 15:3'],
  ]],
  [120, 59, 'wire', 'rail', [
    [[0, 3, 7], 'r 7 5 7 13:2 12 8'],
    [[-4, 0, 3], '-4 3:2 6 r 3 1 3'],
  ]],
  [96, 65, 'mallet', 'drift', [
    [[0, 3, 7], '14 7 10 5 7 3 5 0'],
    [[-5, -2, 2], '2 5 7 14 15:2 7 2'],
  ]],
  [108, 64, 'reed', 'waltz', [
    [[0, 4, 7], '4:2 7 9 12:2'],
    [[-2, 2, 5], '14 12 9:2 r 5'],
    [[-5, -1, 2], '7 5 2:2 0 -1'],
  ]],
  [116, 63, 'wood', 'odd', [
    [[0, 3, 7], '5 3 0:2 r 7 12 14 10:2'],
    [[5, 8, 12], '8:2 15 13 12 8:2 r 5 8'],
  ]],
  [92, 56, 'glass', 'lilt', [
    [[0, 3, 7], '12:3 r 8 3'],
    [[-5, -2, 2], '7:2 -2 2:2 9'],
    [[-2, 2, 5], '10 5:2 2 0:2'],
  ]],
  [123, 67, 'pulse', 'skip', [
    [[0, 4, 7], '7 4 2 4 9:2 7 4'],
    [[5, 9, 12], '5 9 12 9 16:2 14 12'],
  ]],
  [101, 58, 'silk', 'rail', [
    [[0, 3, 7], '0:2 10:2 8 3 7:2'],
    [[3, 7, 10], 'r 14 15:2 10 7 3:2'],
  ]],
];

const patterns = {
  rail: { bass: [0, 3, 4, 7], chords: [0, 4], kicks: [0, 4], taps: [2, 6], hold: 3.3 },
  waltz: { bass: [0], chords: [2, 4], kicks: [0], taps: [3], hold: 1.65 },
  drift: { bass: [0, 5], chords: [0], kicks: [], taps: [3, 7], hold: 7.7 },
  skip: { bass: [0, 3, 6], chords: [1, 4, 7], kicks: [0, 3, 6], taps: [2, 5, 7], hold: 1.5 },
  lilt: { bass: [0, 3], chords: [0, 3], kicks: [0], taps: [2, 5], hold: 2.8 },
  odd: { bass: [0, 4, 7], chords: [2, 6, 9], kicks: [0, 4, 7], taps: [3, 6, 9], hold: 1.7 },
};

const { sin, exp } = Math;
// [attack seconds, release seconds, decay, gate, oscillator]
const voices = {
  pulse: [0.009, 0.055, 2.5, 0.96, (p, t) => sin(p) + 0.22 * sin(3 * p) + 0.22 * exp(-10 * t) * sin(2 * p)],
  mallet: [0.003, 0.065, 6, 1.06, (p, t) => sin(p) + exp(-12 * t) * (0.45 * sin(2.01 * p) + 0.26 * sin(3.92 * p))],
  air: [0.045, 0.12, 0.35, 1.05, (p, t) => sin(p + 0.28 * sin(t * 36)) + 0.18 * sin(2 * p) + 0.09 * sin(3 * p)],
  glass: [0.004, 0.11, 3.3, 1.12, (p, t) => sin(p + 1.7 * exp(-8 * t) * sin(2.002 * p)) + 0.12 * sin(p * 4.21)],
  wood: [0.005, 0.038, 4.2, 0.87, (p, t) => sin(p) + 0.20 * sin(3 * p) + 0.32 * exp(-15 * t) * sin(6.7 * p)],
  reed: [0.021, 0.043, 0.8, 0.93, (p, t) => sin(p + 0.32 * sin(t * 30)) + 0.38 * sin(2 * p) + 0.24 * sin(3 * p)],
  chip: [0.003, 0.024, 1.6, 0.72, (p) => sin(p) + 0.33 * sin(3 * p) + 0.20 * sin(5 * p) + 0.12 * sin(7 * p)],
  silk: [0.055, 0.11, 0.65, 1.03, (p, t) => 0.7 * sin(p) + 0.3 * sin(p * 1.004) + 0.23 * sin(2 * p + 0.3 * sin(t * 21))],
  wire: [0.002, 0.049, 5.2, 1.02, (p, t) => sin(p) + exp(-7 * t) * (0.5 * sin(2 * p) + 0.4 * sin(3 * p) + 0.28 * sin(4 * p))],
  bass: [0.013, 0.065, 2.5, 1, (p) => sin(p) + 0.3 * sin(2 * p)],
  pad: [0.044, 0.10, 0.95, 1, (p) => 0.72 * sin(p) + 0.28 * sin(1.002 * p) + 0.1 * sin(3 * p)],
};

const RATE = 22_050;
const TAU = Math.PI * 2;

function tone(mix, start, span, midi, level, voiceName) {
  const [attack, release, decay, gate, oscillator] = voices[voiceName];
  const frequency = 440 * 2 ** ((midi - 69) / 12);
  const duration = span * gate;
  const offset = Math.round(start * RATE);
  const length = Math.min(mix.length - offset, Math.ceil(duration * RATE));
  for (let i = 0; i < length; i++) {
    const t = i / RATE;
    const envelope = Math.min(1, t / attack, (duration - t) / release) * exp(-decay * t);
    mix[offset + i] += level * envelope * oscillator(TAU * frequency * t, t);
  }
}

function beat(mix, start, kick) {
  const offset = Math.round(start * RATE);
  const length = Math.min(mix.length - offset, Math.ceil((kick ? 0.14 : 0.052) * RATE));
  let noise = 0x19b427e5 ^ offset;
  for (let i = 0; i < length; i++) {
    const t = i / RATE;
    noise ^= noise << 13;
    noise ^= noise >>> 17;
    noise ^= noise << 5;
    const hit = kick
      ? 0.19 * exp(-32 * t) * sin(TAU * (47 * t + 2.4 * (1 - exp(-27 * t))))
      : 0.068 * exp(-80 * t) * (0.6 * (noise / 2 ** 31) + 0.4 * sin(TAU * 2800 * t));
    mix[offset + i] += hit * Math.min(1, i / 30, (length - i) / 45);
  }
}

function render([tempo, root, voiceName, patternName, bars]) {
  const unit = 30 / tempo;
  const arrangement = bars.map(([harmony, line]) => {
    const notes = line.split(' ').map((item) => {
      const [pitch, n = '1'] = item.split(':');
      return [pitch === 'r' ? null : Number(pitch), Number(n)];
    });
    return { harmony, notes, steps: notes.reduce((sum, [, n]) => sum + n, 0) };
  });
  const duration = unit * arrangement.reduce((sum, { steps }) => sum + steps, 0) + 0.29;
  if (duration < 4 || duration > 7) throw new Error(`Score has unsuitable duration: ${duration}`);
  const mix = new Float64Array(Math.round(duration * RATE));
  const pattern = patterns[patternName];
  let position = 0;
  for (const { harmony, notes, steps } of arrangement) {
    pattern.bass.forEach((step, i) => {
      if (step < steps) {
        const n = (pattern.bass[i + 1] ?? steps) - step;
        const pitch = root + harmony[i % 2 === 0 ? 0 : 2] - 24;
        tone(mix, (position + step) * unit, unit * n * 0.92, pitch, 0.24, 'bass');
      }
    });
    for (const step of pattern.chords) {
      if (step < steps) {
        for (const pitch of harmony) {
          tone(mix, (position + step) * unit, unit * Math.min(steps - step, pattern.hold), root + pitch - 12, 0.075, 'pad');
        }
      }
    }
    for (const step of pattern.kicks) if (step < steps) beat(mix, (position + step) * unit, true);
    for (const step of pattern.taps) if (step < steps) beat(mix, (position + step) * unit, false);

    let step = 0;
    for (const [pitch, length] of notes) {
      if (pitch !== null) {
        const start = (position + step) * unit;
        const accent = step === 0 ? 0.59 : step % 2 === 0 ? 0.52 : 0.46;
        tone(mix, start, length * unit, root + pitch, accent, voiceName);
        tone(mix, start + 0.137, length * unit * 0.82, root + pitch, 0.065, voiceName);
      }
      step += length;
    }
    position += steps;
  }
  return mix;
}

function pcmWave(mix) {
  let peak = 0;
  for (let i = 0; i < mix.length; i++) {
    mix[i] *= Math.min(1, i / (RATE * 0.016), (mix.length - i - 1) / (RATE * 0.045));
    peak = Math.max(peak, Math.abs(mix[i]));
  }
  const dataSize = mix.length * 2;
  const wave = Buffer.alloc(44 + dataSize);
  wave.write('RIFF', 0);
  wave.writeUInt32LE(36 + dataSize, 4);
  wave.write('WAVEfmt ', 8);
  wave.writeUInt32LE(16, 16);
  wave.writeUInt16LE(1, 20);
  wave.writeUInt16LE(1, 22);
  wave.writeUInt32LE(RATE, 24);
  wave.writeUInt32LE(RATE * 2, 28);
  wave.writeUInt16LE(2, 32);
  wave.writeUInt16LE(16, 34);
  wave.write('data', 36);
  wave.writeUInt32LE(dataSize, 40);
  const gain = (32767 * 0.84) / peak;
  for (let i = 0; i < mix.length; i++) wave.writeInt16LE(Math.round(mix[i] * gain), 44 + i * 2);
  return wave;
}

const check = process.argv[2] === '--check';
if (process.argv.length > (check ? 3 : 2)) {
  throw new Error('Usage: node scripts/generate-demo-clips.mjs [--check]');
}
const directory = new URL('../private/demo-clips/', import.meta.url);
const catalog = JSON.parse(readFileSync(new URL('../private/catalog.demo.json', import.meta.url), 'utf8'));
const filenames = scores.map((_, i) => `clip-${String(i + 1).padStart(3, '0')}.wav`);
if (catalog.length !== scores.length || filenames.some((name, i) => catalog[i].clipFile !== name)) {
  throw new Error('Demo score order and catalog filenames disagree');
}
if (!check) mkdirSync(directory, { recursive: true });
for (const [i, name] of filenames.entries()) {
  const file = new URL(name, directory);
  const wave = pcmWave(render(scores[i]));
  if (check) {
    if (!wave.equals(readFileSync(file))) throw new Error(`Regenerated audio differs: ${name}`);
  } else {
    writeFileSync(file, wave);
  }
}
console.log(`${check ? 'Verified' : 'Generated'} ${scores.length} original mono PCM clips.`);
