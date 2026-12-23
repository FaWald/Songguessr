// Run after npm run package:ispconfig, before adding any site or test configuration.
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync, readdirSync } from 'node:fs';
import { unzipSync } from 'fflate';

const zip = unzipSync(readFileSync('release/songguessr-ispconfig.zip'));
const unchecked = new Set(Object.keys(zip));

function check(path, source = path) {
  assert(unchecked.delete(path), `Missing or referenced twice: ${path}`);
  const bytes = zip[path];
  assert(bytes.length && readFileSync(source).equals(bytes), `Empty or different from ${source}: ${path}`);
  return bytes;
}

check('schema.sql');
check('README.md');
const utf8 = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
const html = utf8.decode(check('web/index.html', 'dist/index.html'));
const assets = readdirSync('dist/assets');
for (const suffix of ['.js', '.css']) {
  assert(assets.some(name => name.endsWith(suffix) && html.includes(`./assets/${name}`)), `Missing ${suffix} entry`);
}
for (const name of assets) {
  assert.match(name, /^[\w.-]+\.(js|css)$/);
  check(`web/assets/${name}`, `dist/assets/${name}`);
}
for (const name of ['session', 'status', 'action', 'clip']) {
  check(`web/api/${name}.php`, `public/api/${name}.php`);
}
for (const name of ['Catalog', 'ClipInspector', 'Game', 'GameError', 'Http', 'PlayerWindows', 'TimedRound']) {
  check(`private/${name}.php`);
}
const config = utf8.decode(check('private/config.example.php'));
for (const placeholder of ['BEISPIEL_DATENBANK', 'BEISPIEL_BENUTZER', 'BEISPIEL_PASSWORT']) {
  assert(config.includes(placeholder), `Missing configuration placeholder: ${placeholder}`);
}

function songs(name) {
  const rows = JSON.parse(utf8.decode(check(`private/catalog.${name}.json`)));
  assert(Array.isArray(rows) && rows.length, `Expected a nonempty song list: ${name}`);
  return rows;
}

songs('example');
const clips = new Set();
for (const { clipFile } of songs('demo')) {
  assert.match(clipFile, /^[A-Za-z0-9][A-Za-z0-9._-]{0,254}$/);
  assert(!clipFile.endsWith('.'), `Invalid clip name: ${clipFile}`);
  const digest = createHash('sha256').update(check(`private/demo-clips/${clipFile}`)).digest('hex');
  assert(!clips.has(digest), `Duplicate demo audio: ${clipFile}`);
  clips.add(digest);
}
assert(clips.size >= 12, 'At least twelve distinct demo clips are required');
assert.deepEqual([...unchecked], [], 'Unexpected files in the release');
console.log(`ISPConfig ZIP verified: ${Object.keys(zip).length} files, ${clips.size} distinct demo clips.`);
