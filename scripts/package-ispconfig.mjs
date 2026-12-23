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
  'config.example.php', 'GameError.php', 'Http.php', 'Game.php',
  'PlayerWindows.php', 'TimedRound.php', 'ClipInspector.php',
  'Catalog.php', 'catalog.demo.json', 'catalog.example.json',
]) {
  await add(join('private', name), `private/${name}`);
}

function catalog(name) {
  // Match PHP's json_decode: malformed UTF-8 and a leading BOM must not be silently repaired.
  const decoder = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
  const message = `${name} muss als lesbare JSON-Liste mit Songs vorliegen.`;
  let rows;
  try {
    rows = JSON.parse(decoder.decode(files[`private/${name}`]), (key, value) => {
      // PHP rejects unpaired surrogate escapes, including those in optional fields and keys.
      if (!key.isWellFormed() || (typeof value === 'string' && !value.isWellFormed())) {
        throw new SyntaxError('Ungültige Unicode-Zeichen im Katalog.');
      }
      return value;
    });
  } catch (cause) {
    throw new Error(message, { cause });
  }
  if (!Array.isArray(rows) || !rows.length) throw new Error(message);
  for (const [index, row] of rows.entries()) {
    const year = row?.releaseYear;
    if (!['id', 'title', 'artist', 'clipFile'].every(key => typeof row?.[key] === 'string'
          && !row[key].includes('\0') && /\P{White_Space}/u.test(row[key]))
        || !['number', 'string'].includes(typeof year) || !/^[1-9][0-9]{3}$/.test(year)) {
      throw new Error(`${name}: Ungültige Songdaten in Eintrag ${index + 1}.`);
    }
    if (!/^[A-Za-z0-9][A-Za-z0-9._-]{0,254}$/.test(row.clipFile) || row.clipFile.endsWith('.')) {
      throw new Error(`${name}: Ungültiger Dateiname in Eintrag ${index + 1}.`);
    }
  }
  return rows;
}

catalog('catalog.example.json');
const demoSongs = catalog('catalog.demo.json');
if (demoSongs.length < 12) {
  throw new Error('Das Paket benötigt mindestens zwölf Democlips.');
}
for (const { clipFile } of demoSongs) {
  // catalog() has validated the local name. PHP detects the format from the file contents.
  await add(join('private', 'demo-clips', clipFile), `private/demo-clips/${clipFile}`);
}
await add('schema.sql', 'schema.sql');
await add('README.md', 'README.md');

await mkdir('release', { recursive: true });
const destination = join('release', 'songguessr-ispconfig.zip');
await writeFile(destination, zipSync(files, { level: 6 }));
console.log(`ISPConfig-Paket: ${destination}`);
