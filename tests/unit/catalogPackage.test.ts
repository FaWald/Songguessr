import { spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { basename, join, resolve } from 'node:path';
import { unzipSync } from 'fflate';
import { expect, onTestFinished, test } from 'vitest';

function packageFixture() {
  const cwd = mkdtempSync(resolve('.catalog-package-'));
  onTestFinished(() => rmSync(cwd, { recursive: true, force: true }));
  mkdirSync(join(cwd, 'dist'));
  for (const source of ['public/api', 'private', 'schema.sql', 'README.md']) {
    cpSync(source, join(cwd, source), {
      recursive: true,
      filter: path => !['config.php', 'catalog.json', 'clips'].includes(basename(path)),
    });
  }
  return {
    catalog: join(cwd, 'private/catalog.demo.json'),
    example: join(cwd, 'private/catalog.example.json'),
    archive: join(cwd, 'release/songguessr-ispconfig.zip'),
    run: () => spawnSync(process.execPath, [resolve('scripts/package-ispconfig.mjs')], { cwd, encoding: 'utf8' }),
  };
}

test('packaging rejects an object wrapped around the demo song list', () => {
  const { catalog, archive, run } = packageFixture();
  const songs = JSON.parse(readFileSync(catalog, 'utf8'));
  writeFileSync(catalog, JSON.stringify({ songs }));
  const result = run();
  expect(result.status).toBe(1);
  expect(result.stderr).toContain('JSON-Liste');
  expect(existsSync(archive)).toBe(false);
});

test('packaging reports an unreadable example catalog before writing the archive', () => {
  const { example, archive, run } = packageFixture();
  writeFileSync(example, '{"songs":');
  const result = run();
  expect(result.status).toBe(1);
  expect(result.stderr).toContain('catalog.example.json');
  expect(result.stderr).toContain('JSON-Liste');
  expect(existsSync(archive)).toBe(false);
});

test('a list of file names without song data is not a usable demo catalog', () => {
  const { catalog, archive, run } = packageFixture();
  const songs: { clipFile: string }[] = JSON.parse(readFileSync(catalog, 'utf8'));
  writeFileSync(catalog, JSON.stringify(songs.map(({ clipFile }) => ({ clipFile }))));
  const result = run();
  expect(result.status).toBe(1);
  expect(result.stderr).toContain('catalog.demo.json');
  expect(result.stderr).toContain('Eintrag 1');
  expect(existsSync(archive)).toBe(false);
});

test('the packaged example also requires local clip names without directory components', () => {
  const { example, archive, run } = packageFixture();
  const songs = JSON.parse(readFileSync(example, 'utf8'));
  songs[0].clipFile = '../clip-001.mp3';
  writeFileSync(example, JSON.stringify(songs));
  const result = run();
  expect(result.status).toBe(1);
  expect(result.stderr).toContain('Dateiname');
  expect(existsSync(archive)).toBe(false);
});

test('the ISPConfig archive keeps the catalog, clip inspector and demo audio private', () => {
  const { catalog, archive, run } = packageFixture();
  const result = run();
  expect(result.status, result.stderr).toBe(0);
  const entries = unzipSync(readFileSync(archive));
  expect(entries['private/ClipInspector.php']).toBeDefined();
  expect(Buffer.from(entries['private/catalog.demo.json'])).toEqual(readFileSync(catalog));
  for (const { clipFile } of JSON.parse(readFileSync(catalog, 'utf8'))) {
    expect(entries[`private/demo-clips/${clipFile}`]?.length).toBeGreaterThan(0);
  }
  expect(Object.keys(entries).filter(path => /^web\/.*(?:ClipInspector\.php|\.json|\.wav|\.mp3)$/i.test(path))).toEqual([]);
});
