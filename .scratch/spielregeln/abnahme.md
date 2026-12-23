# SongGuessr – lokale Paketabnahme (Ticket 36, AK-47)

**Geprüfter Stand:** `b96c480` auf Basis von `integration/spielregeln` (`c279532`, Tickets 01–35).

**Ergebnis:** AK-47 lokal bestanden. Beide Spielweisen liefen zu zweit mit dem ausgepackten Demo-Paket. Der abschließende Gesamtlauf war erfolgreich. Eine bedingte PHP-Prüfung für Dateisymlinks entfiel unter Windows. Die Abnahme auf echtem Hosting und auf physischen Geräten steht aus.

## Prüfablauf und Soll-Ergebnisse

Die [Anleitung](../../README.md) beschreibt den Aufbau aus dem Quellprojekt und die Installation aus dem ZIP. Für jeden Lauf nur neue lokale Testverzeichnisse, den Demokatalog und entbehrliche Datenbanken verwenden.

1. **Quellprojekt:** `npm test`, `npm run typecheck`, `node scripts/generate-demo-clips.mjs --check`. Alle Tests und die strikte Typprüfung müssen bestehen. Jede mitgelieferte WAV-Datei muss zur Melodie und Position im Demokatalog passen.
2. **Paket:** `npm run package:ispconfig` ausführen. Das ZIP mit den Eingabedateien vergleichen und in ein leeres Verzeichnis entpacken. Erwartet: `README.md`, `schema.sql`, gebautes Frontend mit Produktionsrichtlinie, vier öffentliche PHP-Endpunkte, private PHP-Bestandteile, Beispielkonfiguration mit Platzhaltern, zwei JSON-Listen und mindestens zwölf verschiedene private Democlips. Fehlende, zusätzliche, vertauschte oder leere Dateien sowie echte Zugänge und Testkonfigurationen schließen eine Freigabe aus.
3. **Datenbank und PHP:** Das entpackte `schema.sql` in eine neue leere InnoDB-Datenbank mit `utf8mb4` importieren. Vier Tabellen und den Wartungseintrag prüfen. PHP-Katalog- und Integrationstests in einer eigenen Testumgebung mit demselben Schema ausführen. Für konkurrierende Aktionen unabhängige PHP-Prozesse an derselben Testdatenbank verwenden.
4. **Browser:** Nur im entpackten Testverzeichnis `tests/e2e/config.e2e.php` aus dem Quellprojekt als `private/config.php` einsetzen. Zwei PHP-Prozesse auf getrennten Loopback-Ports mit `web/` als Dokumentstamm, gemeinsamer Browser-Testdatenbank, gemeinsamer Sitzungsablage und demselben temporären Verzeichnis wie Playwright starten. `npm run test:e2e` ohne Filter auf dem Produktionsbuild ausführen. Die Produktionsrichtlinie muss greifen.
5. **Spiel zu zweit:** Zwei getrennte Browserprofile müssen den Demomodus und die beiden Spielweisen erkennen, per Einladung zusammenkommen und nach Tonfreigabe automatisch starten. „Nachtbus“ mit Titelwahl und Bandeingabe bis zur gemeinsamen Frist spielen; in einer reinen Eingaberunde nach Fehlversuchen sofort beim Treffer auflösen. Auf beiden Seiten dieselben Clips, ausschließlich lokale Audioantworten, Ergebnis und Wiedereinstieg prüfen.

## Lokaler Lauf am 23. Dezember 2026

**Umgebung:** Windows x64 (Build 26200), Windows PowerShell 5.1.26100.10248, Node.js 22.24.0, npm 10.9.9, TypeScript 5.9.3, Vitest 3.2.7, Vite 7.3.8, React 19.3.1, fflate 0.8.4, Playwright 1.66.1 mit Chromium Headless Shell 161.0.8219.4. PHP-CLI 8.3.38 mit PDO, `pdo_mysql`, `mbstring`, `intl` (ICU 72.1) und `session`; MariaDB 11.4.9.

**Befehle:** Aus dem Arbeitsverzeichnis `w36`. Die lokale Installation von `node_modules` wurde ohne Verknüpfungen kopiert. Alle 108 direkt in `node_modules` installierten Paketversionen einschließlich der Pakete unter `@…/` stimmten mit `package-lock.json` überein. Chromium lag im lokalen Playwright-Cache. Die Befehle `npm ci` und `npx playwright install chromium --only-shell` für eine Erstinstallation waren hier nicht erforderlich.

```powershell
$local = "$env:USERPROFILE/Documents/GitHub/Songguessr/.local"
$runtime = "$local/node-v22.24.0-win-x64"
$node = "$runtime/node.exe"
$check = (Resolve-Path ../tools/check.mjs).Path
$env:PATH = "$runtime;$env:PATH"
& $node node_modules/vitest/vitest.mjs run
& $node node_modules/typescript/bin/tsc --noEmit
& $node scripts/generate-demo-clips.mjs --check
& "$runtime/npm.cmd" run package:ispconfig
& $node tests/ispconfig-archive.mjs
Expand-Archive -LiteralPath release/songguessr-ispconfig.zip -DestinationPath .local/abnahme
Get-FileHash release/songguessr-ispconfig.zip -Algorithm SHA256
& $node $check all
```

`../tools/check.mjs` ist eine lokale Testhilfe außerhalb des Projekts. Der Abschnitt [Tests](../../README.md#tests) beschreibt denselben Ablauf mit einzelnen Befehlen. Die Hilfe importiert die Projektdatei `schema.sql` in zwei neue Datenbanken einer temporären MariaDB auf `127.0.0.1`. Je Datenbank erhält ein eigener Testbenutzer nur `SELECT`, `INSERT`, `UPDATE` und `DELETE`. Die Hilfe führt `php tests/php/catalog.php` und `php tests/php/songguessrGameEngineIntegration.php` aus. Für die Browser baut sie mit `vite build` und `node scripts/package-ispconfig.mjs` neu und entpackt `web/` und `private/` aus diesem ZIP. Die Testkonfiguration kommt erst danach hinzu. Beide PHP-Server verwenden dieselbe Sitzungsablage und Browser-Datenbank.

```text
php -n -d extension_dir=<ext> -d extension=pdo_mysql -d extension=mbstring -d extension=intl -d zend.exception_ignore_args=1 -d session.save_path=<sessions> -S 127.0.0.1:<Port> -t <site>/web
node node_modules/@playwright/test/cli.js test --reporter=list --output=<results>
```

Die beiden Ports für `SONGGUESSR_E2E_URL` und `SONGGUESSR_E2E_RACE_URL` werden pro Lauf neu gewählt. Der Browserlauf hat einen Playwright-Worker und unabhängige Kontexte für die Personen. Für parallele HTTP-Aktionen stehen zwei PHP-Prozesse zur Verfügung. Die PHP-Integration startet zusätzlich eigene Prozesse für konkurrierende Aktionen.

### Ergebnisse

| Prüfung | Ergebnis |
| --- | --- |
| Vitest | 3 Dateien, 60 bestanden (5 Zeitmessung, 50 Wiedergabe, 5 Paketierung), 0 fehlgeschlagen, 0 ausgelassen. |
| Striktes TypeScript | `tsc --noEmit` mit `strict: true`: Exit 0, keine Diagnose. |
| Demomelodien | `--check`: 15 von 15 WAV-Dateien stimmen bytegenau mit den neu erzeugten Clips und der Reihenfolge im Katalog überein. |
| Build und ZIP | Vite: 35 Module, erfolgreicher Produktionsbuild. Paketierung und Archivprüfung erfolgreich. `php -n -l` für alle 12 PHP-Dateien des entpackten Archivs: 12 bestanden, 0 Fehler. |
| PHP | 2 Testskripte bestanden, 0 fehlgeschlagen, 0 Skripte ausgelassen. **Eine bedingte Einzelprüfung ausgelassen**, siehe unten. Die PHP-Skripte zählen keine einzelnen Testfälle. |
| Playwright am Produktionspaket | Vollständiger Lauf ohne Filter: **64 bestanden, 0 fehlgeschlagen, 0 ausgelassen** in 14 Testdateien (16,4 Minuten). `check.mjs all` endete mit Exit 0. |

**PHP:** `catalog.php` prüft unter anderem WAV- und MP3-Dateien, Titel-, Künstler- und Coverdaten, fehlerhafte JSON-Strukturen, Dubletten und Auswahloptionen. Der Test für einen Dateisymlink aus dem Clipverzeichnis heraus meldete `SKIP`. Ein eigener Versuch mit demselben PHP ergab `symlink(): Permission denied`. `songguessrGameEngineIntegration.php` prüft unter anderem konkurrierende Beitritte, Starttimer, Ersatzclip und Wertung, die Ergebnishistorie und die 24-Stunden-Bereinigung. Die Kataloghinweise zu doppelten Aufnahmen betreffen absichtlich erzeugte Testeinträge.

**Browser:** Lena erstellte den Raum, Ben trat per Einladungslink mit einer eigenen Sitzung bei. Ein Test prüfte den gemeinsamen 15-Sekunden-Starttimer in Echtzeit. Für weitere Fälle verkürzt die Testkonfiguration Wartezeiten durch einen Zeitversatz und legt die Songreihenfolge fest. Web Audio läuft in Echtzeit.

- **Zeitrunde:** In beiden Browsern lief „Nachtbus“ von „Neonhafen“ (2014) mit denselben vier Titeloptionen. Bens falsche Bandeingabe blieb über die Schleife erhalten. Auch nach Lenas Treffer in Sekunde 6 lief die Musik bei 0:0 weiter. Erst nach 15 Sekunden: 2:0, privat für Ben „Falsch“ bzw. nach seiner Korrektur in Sekunde 9 „Richtig, aber zu spät“. Beim Neuladen blieb der Stand ohne erneute Wiedergabe erhalten. Der nächste gemeinsame Start gelang.
- **Eingaberunde:** Zwei falsche Jahre ließen dieselbe Tonquelle weiterlaufen. Nur Ben erhielt „Noch nicht richtig“. Lenas erster richtiger Tipp beendete die Runde sofort mit 1:0. Für die vollständige gemeinsame Eingabe von Titel, Interpret und Jahr gab es drei Punkte.
- **Weitere Beobachtungen:** Konkurrierende richtige Abgaben ergaben eine einzige Wertung. Bei der Revanche begannen alle wieder mit null Punkten. Neue Gäste sahen die alten Ergebnisse nicht. `browser-policy.spec.ts` lief auf dem Produktionsbuild. Die CSP blockierte den externen Datenabruf. Der Test zum bewussten Öffnen eines Videolinks fing die Navigation lokal ab und prüfte, dass die Raum-URL nicht als Referrer mitging.

### Vorläufe und Korrektur

- `& $node $check e2e -g 'the demo explains'` schlug mit der alten Startseite erwartungsgemäß fehl. Die Einführung erwähnte den automatischen Starttimer nicht und versprach für alle Formate einen Sofortgewinn. Nach der Textkorrektur bestanden beide Fälle aus `lobby-rules.spec.ts`.
- Erster vollständiger Playwright-Lauf auf `6f9ca0e`: **63 bestanden, 1 fehlgeschlagen, 0 ausgelassen** (16,4 Minuten). `& $node $check e2e -g 'keyboard room creation'` reproduzierte den Fehler. Mit dem längeren Einleitungstext lag die Unterkante von „Spitzname“ nach „Zum Inhalt“ und Tab bei 720,25 Pixeln im 1280 × 720 Pixel großen Sichtbereich.
- `b96c480` gibt den Eingabefeldern und Schaltflächen beim Scrollen zum Tastaturfokus Platz für den Fokusrahmen. Die Sichtbarkeitsprüfung blieb unverändert. `& $node $check e2e -g 'keyboard room creation|the demo explains' --repeat-each=3` ergab **6 von 6 bestanden**. Anschließend wurden die vollständigen Prüfungen und der Build wiederholt. Vorläufe und gezielte Wiederholungen zählen separat.

### Geprüftes Archiv und Installation

`release/songguessr-ispconfig.zip` aus dem lokalen Build: **3.205.941 Bytes**, SHA-256 `372c7cc189079826bb8a3e7e5128134e2c54647694f6784ac87bc3b96e9e5c8e`. Der Prüfwert gehört zu genau diesem ZIP; Zeitstempel können bei erneutem Packen abweichen. Das Archiv bleibt außerhalb von Git.

- `Expand-Archive` in ein leeres Verzeichnis: 34 eindeutige Dateien, zusammen 3.796.844 Bytes. Alle entpackten Dateien stimmen mit den ZIP-Einträgen überein. Der Vergleich mit dem Projekt umfasst auch `README.md` und `schema.sql`. Die Archivprüfung lehnte vier getrennte fehlerhafte Testkopien ab: fehlendes `TimedRound.php`, zusätzliche Testkonfiguration, abweichendes Schema und ein JSON-Objekt um die Songliste.
- **Öffentlich (7 Dateien):** `web/index.html` mit Content Security Policy, `web/assets/index-D0p0T4uk.js`, `web/assets/index-6agrO-T1.css` sowie `session.php`, `status.php`, `action.php` und `clip.php` unter `web/api/`.
- **Privat (25 Dateien):** `Catalog.php`, `ClipInspector.php`, `Game.php`, `GameError.php`, `Http.php`, `PlayerWindows.php`, `TimedRound.php`, `config.example.php`, `catalog.demo.json`, `catalog.example.json` und 15 WAV-Dateien unter `demo-clips/`. Die Beispielkonfiguration enthält Platzhalter, `demo=true` und `allowInsecureLocal=false`. Das Paket enthält weder `private/config.php` noch echte Zugangsdaten oder Testdateien.
- **Demokatalog:** Alle 15 Einträge haben unterschiedliche Audiodaten. `ClipInspector::inspect` erkannte alle 15 als `audio/wav` (PCM, 22.050 Hz, 16 Bit, mono; 4,161–6,160 Sekunden). `Catalog::prepare` akzeptierte im entpackten Paket für jede der 19 Zeit- und 7 Eingabekombinationen alle 15 Songs.

### Neuinstallation aus genau diesem ZIP

Dieser Zusatzlauf prüfte das gespeicherte Archiv ohne erneuten Build. Projektdatei und entpacktes `schema.sql` haben denselben SHA-256-Wert `99739214bb6782404bde8c92ec4438d1d1ff440a5ca9198781f877be61464752`. Nach dem Dateivergleich wurden die PHP-Tests in das temporäre Installationsverzeichnis kopiert. `& $node $check php` aus diesem Verzeichnis importierte das **entpackte Schema** in eine weitere leere Datenbank. Nur in der temporären Testkopie kamen vor der ersten Spielaktion folgende Kontrollabfragen hinzu:

```sql
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME;
SELECT (SELECT COUNT(*) FROM sg_rooms), (SELECT COUNT(*) FROM sg_players),
       (SELECT COUNT(*) FROM sg_windows), (SELECT COUNT(*) FROM sg_maintenance);
SELECT id, next_cleanup_at FROM sg_maintenance;
SHOW COLUMNS FROM sg_rooms;
SHOW COLUMNS FROM sg_players;
SHOW COLUMNS FROM sg_windows;
```

**Befund:** Vier Tabellen mit InnoDB und `utf8mb4_unicode_ci`. Anfänglich je 0 Räume, Plätze und Spielfenster sowie genau 1 Wartungseintrag `(1, 0)`. `sg_rooms` enthält u. a. `founder_id`, `host_id`, `answer_seconds`, `lobby_ends_at`, `catalog_error`, `early_finish_at`, `previous_reveal_json` und `previous_standings_json`. `sg_players` führt `has_consented` und `consent_reset_revision`. Die letzte Meldung sowie der Ton- und Clipstatus jedes Fensters liegen in `sg_windows`. Beide PHP-Testskripte bestanden erneut mit derselben Einschränkung beim Symlink.

Ein temporäres Startskript nutzte danach die entpackten Dateien, die lokale Testkonfiguration und zwei PHP-Server an dieser Testdatenbank. Der Dokumentstamm war `.local/abnahme/web`. Mit dem folgenden Playwright-Filter bestanden **5 von 5** Prüfungen (55,7 Sekunden, 0 fehlgeschlagen, 0 ausgelassen): Produktionsrichtlinie, Demokennzeichnung und Spielregeln, gemischte Zeitrunde, reine Jahreseingabe und Tastaturbedienung beim Erstellen eines Raums.

```sh
node node_modules/@playwright/test/cli.js test --reporter=list -g 'the production page blocks|the demo explains|keyboard room creation|Nachtbus loops until the shared deadline: .*Falsch|Pure year mode keeps'
```

Die Server protokollierten **7 erfolgreiche Clipabrufe (HTTP 200)** einschließlich des zusätzlichen Testabrufs zur Songbestimmung. Beide Browser empfingen ihre Audioantworten ausschließlich von `api/clip.php` derselben Herkunft. Ohne Sitzung lieferte `/api/clip.php` HTTP 401 mit JSON. `/private/catalog.demo.json`, `/README.md` und `/schema.sql` lieferten jeweils HTTP 404.

## Abgrenzung

Die Browserprüfung verwendet Chromium unter Windows, einschließlich emulierter Touchbedienung und verkleinertem Sichtbereich. Die Messungen betreffen Web Audio und die Bedienoberfläche. Physische Mobilgeräte, echte Bildschirmtastaturen und hörbare Ausgabe über Lautsprecher oder Kopfhörer wurden nicht geprüft.

Der Vite-Entwicklungsserver wurde nicht separat gestartet. Die Browserprüfungen liefen auf dem Produktionsbuild. Die echte ISPConfig-Domain (Ticket 37, AK-48), HTTPS, PHP-FPM samt Leserechten und `open_basedir` sowie ein möglicher Website-Zugangsschutz bleiben offen. MySQL und eigene Aufnahmen des Betreibers waren nicht Teil des Laufs.

**Bestandsinstallationen:** Keine bestehende Datenbank wurde geöffnet oder verändert, kein Upload durchgeführt. Es gab keinen Migrationstest mit Bestandsdaten. `CREATE TABLE IF NOT EXISTS` aktualisiert das alte Schema nicht. Insbesondere kann ein vertretender Host vom Raumgründer abweichen. Die Anleitung beschreibt Sicherung, getrennte Neuinstallation mit leerer Datenbank und gemeinsamen Wechsel von Code und Konfiguration. Alte Räume und Punkte werden dabei nicht übernommen.
