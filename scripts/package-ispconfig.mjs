import { mkdir, readFile, readdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { zipSync } from 'fflate';

const files = Object.create(null);

async function add(source, destination) {
  files[destination] = await readFile(source);
}

async function addTree(source, destination) {
  for (const entry of await readdir(source, { withFileTypes: true })) {
    if (entry.isDirectory()) {
      await addTree(join(source, entry.name), `${destination}/${entry.name}`);
    } else if (entry.isFile()) {
      await add(join(source, entry.name), `${destination}/${entry.name}`);
    }
  }
}

await addTree('dist', 'web');
for (const name of ['session.php', 'status.php', 'action.php', 'clip.php']) {
  await add(join('public', 'api', name), `web/api/${name}`);
}
for (const name of [
  'config.example.php', 'GameError.php', 'Http.php', 'Game.php', 'PlayerWindows.php',
  'Catalog.php', 'catalog.demo.json', 'catalog.example.json',
]) {
  await add(join('private', name), `private/${name}`);
}

const demo = JSON.parse(new TextDecoder().decode(files['private/catalog.demo.json']));
const demoSongs = Array.isArray(demo) ? demo : demo.songs;
if (!Array.isArray(demoSongs) || demoSongs.length < 12) {
  throw new Error('Das Paket benötigt mindestens zwölf Democlips.');
}
for (const { clipFile } of demoSongs) {
  if (typeof clipFile !== 'string' || !/^[a-zA-Z0-9][a-zA-Z0-9_-]*\.wav$/.test(clipFile)) {
    throw new Error('Ungültiger Demo-Dateiname.');
  }
  await add(join('private', 'demo-clips', clipFile), `private/demo-clips/${clipFile}`);
}
await add('schema.sql', 'schema.sql');
await add('README.md', 'README.md');

await mkdir('release', { recursive: true });
const destination = join('release', 'songguessr-ispconfig.zip');
await writeFile(destination, zipSync(files, { level: 6 }));
console.log(`ISPConfig-Paket: ${destination}`);
