# SongGuessr – lokale Paketabnahme

## Finale Feedback-Abnahme

**Lokal bestanden am 23. Dezember 2026.** Der vollständige Lauf für die [Tickets 38–43](uebergabe.md#feedback-aus-dem-ersten-servertest) prüfte den [Reviewmerge](review.md#review-des-feedback-updates) `b65bee6482d5152da456e490f4dc1ce9d2ef40fe` auf `integration/spielregeln`. Der Lauf mit `run.mjs final --ref` und Node.js 22.24.0 endete mit Exit 0 nach **20 min 39,344 s**.

### Geprüftes ISPConfig-Paket

**[`release/songguessr-ispconfig.zip`](../../release/songguessr-ispconfig.zip)** · **3.215.133 Byte** · **34 Dateien**, darunter **15 verschiedene Democlips** · SHA-256 `7be08b1ddc6736164657e8bc064ecba6af375b936af4d104e34bc693426038c3`

Das geprüfte ZIP wurde byteidentisch aus `r-iuB47E/source/release/songguessr-ispconfig.zip` übernommen. Größe und SHA-256 der Transferdatei wurden vor dem Austausch geprüft und am Ziel bestätigt. Alle 34 Archiveinträge stimmen nach Pfad, Größe und SHA-256 mit dem Manifest überein. Das ZIP ist Git-ignoriert.

### Ergebnisse des vollständigen ZIP-Laufs

| Prüfung | Ergebnis |
| --- | --- |
| Git-Export | **83/83 Vitest-Tests** in drei Dateien, `tsc --noEmit` und 15/15 bytegenau geprüfte Democlips bestanden. |
| Paketierung | Ein Produktionsbuild; ISPConfig-Archivprüfung und bytegleiches Entpacken bestanden. SHA-256 nach dem Lauf erneut bestätigt. |
| PHP aus dem ZIP | **12/12 PHP-Dateien** ohne Syntaxfehler; beide Skripte `tests/php/catalog.php` und `tests/php/songguessrGameEngineIntegration.php` bestanden. |
| Browser aus dem ZIP | **83/83 Playwright-Fälle** im lokalen Chromium bestanden (19,7 min). Der Lauf war ungefiltert und schloss die unveränderten Fälle ein. |

PHP- und Browserprüfungen liefen mit Dateien aus demselben exakten ZIP. Die PHP-Integration und der Browserlauf nutzten getrennte, frisch angelegte MariaDB-Testdatenbanken mit dem Schema aus dem ZIP. Die Testfixtures kamen erst nach der Archivprüfung hinzu. Es gab keine fehlgeschlagenen Prüfungen. Ein optionaler PHP-Katalogfall zur Verzeichnisgrenze der Clips wurde übersprungen, weil sich unter Windows kein Symlink anlegen ließ.

### Separater lokaler Upgrade-Test

**Bestanden für `7c8c667` → `b65bee6`.** Eine frische temporäre MariaDB-Datenbank wurde einmal mit `schema.sql` aus `7c8c667` initialisiert. Der alte PHP-Code legte darin eine Lobby, eine laufende Zeitrunde mit gesichertem Treffer und eine gewertete Auflösung an. Beim Wechsel auf den neuen PHP-Stand blieben dieselbe Datenbank und Sitzungsablage in Gebrauch; es gab keinen erneuten SQL-Import. `schema.sql` ist zwischen den beiden Commits unverändert.

Beide Sitzungen, Platz-IDs, der gespeicherte Antwortstand, die alte Auflösung und der Zwischenstand von 0:2 blieben erhalten. Die alte Auflösung war nach dem Weiterschalten weiter lesbar. Der gesicherte Treffer der offenen Zeitrunde wurde ohne erneute Tippabgabe gewertet, und die alte Lobby erreichte das Vorladen. Für die alten Räume und die beiden neuen Vorladezustände wurde „Mix aus allen“ bestätigt.

**Lokale Nachweise** unter `%LOCALAPPDATA%/Temp/opencode/sg-7c8/`: `FINAL-QA.md`, `r-iuB47E/qa.log`, `r-iuB47E/archive.json` und `upgrade/r-UuWjz6/qa.log`. Das unveränderte SQL hat im ZIP CRLF-Zeilenenden (SHA-256 `99739214bb6782404bde8c92ec4438d1d1ff440a5ca9198781f877be61464752`); mit LF entspricht es dem Schema aus dem Upgrade-Protokoll (SHA-256 `93ebdf18d1a3e2503118eef5edee238e00c032a57ccf1d593192d4a13590903d`).

### Prüfgrenzen

Für dieses Feedback-Update stehen die Prüfung auf der echten ISPConfig-Domain, der Test auf physischen Geräten und der Versionswechsel auf dem Zielserver aus. Der in [Ticket 37](issues/37-ispconfig-domainabnahme.md) gemeldete Servertest bezog sich auf den vorherigen Stand. Der separate Upgrade-Test prüfte exemplarische Altzustände über die lokale Spiel-API mit dem Demokatalog und temporären Daten, ohne Betreiber-Datenbank.

## Abschluss nach dem Review am 23. Dezember 2026

**Historischer Stand: Ticket 36 / AK-47 lokal bestanden.** Der erste vollständige Lauf nach den [Review-Korrekturen](review.md) prüfte `0f8aeb6` auf `integration/spielregeln` (`0f8aeb6b984b9b1e2bd4ad922bca2428502d5121`). Zwei unabhängige Browserprofile spielten die Demo aus dem entpackten Produktionspaket. Die [Betriebsabnahme in Ticket 37](issues/37-ispconfig-domainabnahme.md) wurde anschließend nach dem vom Betreiber gemeldeten Servertest geschlossen.

### Sicherung des geprüften Releases von `0f8aeb6`

**[`release/backup-df2e84da0b99/songguessr-ispconfig.zip`](../../release/backup-df2e84da0b99/songguessr-ispconfig.zip)** · **3.206.566 Byte** · SHA-256 `df2e84da0b99be6ea2376bb26035f766c4837a78923c760834446cd9a2e29293`

Das ZIP enthält **34 Dateien** (entpackt 3.797.016 Byte):

- **Stammverzeichnis:** `README.md` und `schema.sql` (SHA-256 des Schemas: `93ebdf18d1a3e2503118eef5edee238e00c032a57ccf1d593192d4a13590903d`).
- **`web/` (7):** `index.html` mit Content Security Policy, `assets/index-6agrO-T1.css`, `assets/index-D_9e4bsI.js` und die vier PHP-Endpunkte `session`, `status`, `action` und `clip` unter `api/`.
- **`private/` (25):** acht PHP-Dateien einschließlich `config.example.php` mit Platzhaltern, Demo- und Beispielkatalog sowie 15 verschiedene WAV-Clips. Das Paket enthält keine `private/config.php`, echten Zugangsdaten oder Tests.

Die ZIP-Datei und alle daraus entpackten Dateien blieben während der Prüfung bytegleich. Der damalige Vergleich bestätigte, dass die Kopie unter `release/songguessr-ispconfig.zip` dem geprüften ZIP exakt entsprach. Vor der Übernahme des Feedback-Updates wurde diese Kopie bytegleich unter dem oben genannten Sicherungspfad abgelegt. Größe und SHA-256 der Git-ignorierten Sicherung sind bestätigt. Die Prüfsumme gilt für diesen historischen Build; ein erneutes Packen kann andere Zeitstempel erzeugen.

### Ergebnisse am Stand `0f8aeb6`

Grundlage war ein frischer Export aus `git -c core.autocrlf=false -c core.eol=lf archive --format=tar 0f8aeb6` mit einer eigenen Kopie von `node_modules`. Alle 147 Quelldateien stimmten vor und nach der Prüfung mit Git überein. Der temporäre Export wurde anschließend entfernt. Unter Windows kamen Node.js 22.24.0, PHP-CLI 8.3.38 und MariaDB 11.4.9 zum Einsatz.

| Prüfung | Ergebnis |
| --- | --- |
| Vitest 3.2.7 | **82/82 bestanden**, 0 fehlgeschlagen, 0 übersprungen. Die Tests verteilen sich auf drei Dateien; 14 Tests liegen unter `tests/unit`. Laufzeit 8,33 s (Prozess 10,00 s). |
| TypeScript 5.9.3 | `tsc --noEmit` mit strikter Typprüfung ohne Fehler (9,67 s). |
| Democlips | `--check`: 15/15 PCM-WAV-Dateien bytegleich mit den neu erzeugten Clips (0,77 s). |
| Produktionsbuild und Archiv | Einmal mit `npm run package:ispconfig` gebaut (Vite 7.3.8, 985 ms). `node tests/ispconfig-archive.mjs` bestanden. |
| PHP-Syntax | `php -l` für **12/12** PHP-Dateien aus dem ZIP bestanden. |
| PHP und Datenbank | Entpacktes `schema.sql` in zwei frische lokale MariaDB-Datenbanken importiert. **2/2 Testskripte** bestanden: `tests/php/catalog.php` und `tests/php/songguessrGameEngineIntegration.php` einschließlich paralleler Zugriffe. **Ein optionaler Einzelfall übersprungen:** Windows ließ den Symlink aus dem Clipverzeichnis heraus nicht zu. |
| Playwright 1.66.1 | Chromium Headless Shell gegen das entpackte `web/` auf zwei lokalen PHP-Servern: **75/75 bestanden**, 0 fehlgeschlagen, 0 übersprungen, 0 instabil (18,2 min). |

Alle Schritte endeten mit Exit 0. Die Paketabnahme einschließlich Build und Browserlauf dauerte 18 min 38,01 s. Es gab keine Filter oder Wiederholungen. Die Zeitrunde „Nachtbus“ mit Titelwahl und Bandeingabe lief bis zum gemeinsamen Fristende. In der reinen Eingaberunde waren weitere Versuche sofort möglich, der erste vollständige Treffer beendete die Runde. Die Clips kamen in beiden Browsern vom lokalen Spielserver.

### Wiederholung mit Projektbefehlen

Die private, temporäre Testhilfe `verify-zip.mjs` koordinierte den Ablauf und den Dateivergleich. Sie gehört weder zum Quellprojekt noch zum ZIP. Für die Wiederholung genügen die Projektbefehle und die [Testanleitung im README](../../README.md#tests). Nur eine isolierte lokale Testsite und zwei neue, entbehrliche Datenbanken verwenden.

1. **Voraussetzungen:** PHP ab 8.3 mit `PDO`, `pdo_mysql`, `mbstring`, `session` und **neu `intl`** (`Normalizer` für Katalogprüfung und Antwortvergleich). Mit `php -m` die CLI prüfen. Die Integration benötigt `proc_open`. Im frischen Quellverzeichnis die Abhängigkeiten und bei Bedarf Chromium installieren, dann prüfen und einmal paketieren:

   ```sh
   npm ci
   npx playwright install chromium --only-shell
   npm test
   npm run typecheck
   node scripts/generate-demo-clips.mjs --check
   npm run package:ispconfig
   node tests/ispconfig-archive.mjs
   ```

2. **ZIP und Schema:** Das ZIP in ein leeres Verzeichnis wie `.local/abnahme/` entpacken. Vor jeder Ergänzung alle PHP-Dateien mit `php -l` prüfen. Das entpackte `schema.sql` gemäß [Testumgebung einrichten](../../README.md#testumgebung-einrichten) in zwei leere InnoDB-Datenbanken mit `utf8mb4` importieren. Die Variablen `SONGGUESSR_TEST_DSN`, `SONGGUESSR_TEST_DB_USER` und `SONGGUESSR_TEST_DB_PASSWORD` pro Prozess für die jeweilige Datenbank setzen.

3. **Tests direkt am entpackten Paket:** Für denselben Aufbau wie im Abschlusslauf die unveränderten Tests und ihre Konfiguration aus dem Quellprojekt in die Testsite kopieren. Die gemeinsamen Katalogfälle aus [`tests/catalog-values.json`](../../tests/catalog-values.json) werden von Vitest und vom PHP-Katalogtest gelesen. Die folgenden Bash-Befehle erhalten die relativen Pfade:

   ```sh
   mkdir .local/abnahme/tests
   cp -R tests/php tests/e2e tests/catalog-values.json .local/abnahme/tests/
   cp package.json tsconfig.json playwright.config.ts .local/abnahme/
   ```

   In `.local/abnahme/` mit der **ersten** Testdatenbank `php tests/php/catalog.php` und `php tests/php/songguessrGameEngineIntegration.php` ausführen. Die unabhängigen PHP-Prozesse der Integration greifen auf dieselbe Datenbank zu.

4. **Browser:** Nur in der Testsite `tests/e2e/config.e2e.php` als `private/config.php` einsetzen. Wie im [README](../../README.md#playwright-am-ausgepackten-produktionsbuild) zwei PHP-Server auf getrennten Ports von `127.0.0.1` mit `web/` als Dokumentstamm, der **zweiten** Testdatenbank und gemeinsamer Sitzungsablage starten. Beide Server und Playwright müssen dasselbe temporäre Verzeichnis verwenden. `SONGGUESSR_E2E_URL` und `SONGGUESSR_E2E_RACE_URL` auf die beiden Server setzen. Aus `.local/abnahme/` mit `node ../../node_modules/@playwright/test/cli.js test --forbid-only` den vollständigen Lauf starten. Der entsprechende Projektbefehl im Quellverzeichnis lautet `npm run test:e2e -- --forbid-only`.

### Grenzen der lokalen Prüfung

- **Geräte:** [Ticket 35](issues/35-mobile-bedienung-und-tastatur.md) umfasst Tastaturbedienung in Chromium, emulierte Touchbedienung, verkleinerte bzw. verschobene Sichtbereiche und Web-Audio-Messungen. Echte Mobilgeräte, Bildschirmtastaturen und hörbare Wiedergabe über Lautsprecher oder Kopfhörer waren nicht Teil des lokalen Laufs.
- **Betrieb:** Die lokale Paketabnahme prüfte keine ISPConfig-Domain. Für den vom Betreiber gemeldeten Test in [Ticket 37 / AK-48](issues/37-ispconfig-domainabnahme.md) liegen keine Angaben zu Domain, Geräten oder einzelnen Prüfergebnissen vor.
- **Daten:** Geprüft wurden frische MariaDB-Datenbanken und Testkataloge. MySQL, Betreiberaufnahmen, Bestandsdaten und Datenmigration wurden nicht geprüft. `CREATE TABLE IF NOT EXISTS` migriert kein altes Schema. Der [Versionswechsel](../../README.md#versionswechsel) erfordert Sicherungen und eine getrennte Neuinstallation; die leere Datenbank übernimmt keine bisherigen Räume, Spielstände oder Punkte.

## Historische Nachweise vor den Review-Korrekturen

Die folgenden Archivwerte und Testergebnisse gehören zu früheren Ständen. Sie gehen nicht in die Ergebnisse von `0f8aeb6` ein.

**Sicherung des zuvor vorhandenen lokalen Releases:** Vor der Übernahme wurde `release/backup-5db7f3550326/songguessr-ispconfig.zip` gesichert und erneut geprüft: 3.183.138 Byte, 31 Dateien, SHA-256 `5db7f355032637f7485629f417f25f1673f25b14879d02c60a0ecabbf181f97b`. Auch diese Sicherung ist Git-ignoriert.

### Erstabnahme für Ticket 36 (Merge `a05a8ee`)

**Geprüfter Stand:** `b96c480` auf Basis von `integration/spielregeln` (`c279532`, Tickets 01–35).

**Ergebnis der Erstabnahme:** AK-47 lokal bestanden. Beide Spielweisen liefen zu zweit mit dem ausgepackten Demo-Paket. Eine bedingte PHP-Prüfung für Dateisymlinks entfiel unter Windows. Die Abnahme auf echtem Hosting und auf physischen Geräten stand aus.

#### Prüfablauf und Soll-Ergebnisse

Die [Anleitung](../../README.md) beschreibt den Aufbau aus dem Quellprojekt und die Installation aus dem ZIP. Für jeden Lauf nur neue lokale Testverzeichnisse, den Demokatalog und entbehrliche Datenbanken verwenden.

1. **Quellprojekt:** `npm test`, `npm run typecheck`, `node scripts/generate-demo-clips.mjs --check`. Alle Tests und die strikte Typprüfung müssen bestehen. Jede mitgelieferte WAV-Datei muss zur Melodie und Position im Demokatalog passen.
2. **Paket:** `npm run package:ispconfig` ausführen. Das ZIP mit den Eingabedateien vergleichen und in ein leeres Verzeichnis entpacken. Erwartet: `README.md`, `schema.sql`, gebautes Frontend mit Produktionsrichtlinie, vier öffentliche PHP-Endpunkte, private PHP-Bestandteile, Beispielkonfiguration mit Platzhaltern, zwei JSON-Listen und mindestens zwölf verschiedene private Democlips. Fehlende, zusätzliche, vertauschte oder leere Dateien sowie echte Zugänge und Testkonfigurationen schließen eine Freigabe aus.
3. **Datenbank und PHP:** Das entpackte `schema.sql` in eine neue leere InnoDB-Datenbank mit `utf8mb4` importieren. Vier Tabellen und den Wartungseintrag prüfen. PHP-Katalog- und Integrationstests in einer eigenen Testumgebung mit demselben Schema ausführen. Für konkurrierende Aktionen unabhängige PHP-Prozesse an derselben Testdatenbank verwenden.
4. **Browser:** Nur im entpackten Testverzeichnis `tests/e2e/config.e2e.php` aus dem Quellprojekt als `private/config.php` einsetzen. Zwei PHP-Prozesse auf getrennten Loopback-Ports mit `web/` als Dokumentstamm, gemeinsamer Browser-Testdatenbank, gemeinsamer Sitzungsablage und demselben temporären Verzeichnis wie Playwright starten. `npm run test:e2e` ohne Filter auf dem Produktionsbuild ausführen. Die Produktionsrichtlinie muss greifen.
5. **Spiel zu zweit:** Zwei getrennte Browserprofile müssen den Demomodus und die beiden Spielweisen erkennen, per Einladung zusammenkommen und nach Tonfreigabe automatisch starten. „Nachtbus“ mit Titelwahl und Bandeingabe bis zur gemeinsamen Frist spielen; in einer reinen Eingaberunde nach Fehlversuchen sofort beim Treffer auflösen. Auf beiden Seiten dieselben Clips, ausschließlich lokale Audioantworten, Ergebnis und Wiedereinstieg prüfen.

#### Früherer lokaler Lauf am 23. Dezember 2026

**Umgebung:** Windows x64 (Build 26200), Windows PowerShell 5.1.26100.10248, Node.js 22.24.0, npm 10.9.9, TypeScript 5.9.3, Vitest 3.2.7, Vite 7.3.8, React 19.3.1, fflate 0.8.4, Playwright 1.66.1 mit Chromium Headless Shell 161.0.8219.4. PHP-CLI 8.3.38 mit PDO, `pdo_mysql`, `mbstring`, `intl` (ICU 72.1) und `session`; MariaDB 11.4.9.

**Befehle:** Aus dem damaligen Quellverzeichnis, hier mit `node` und `npm` im Suchpfad. Die lokale Installation von `node_modules` wurde ohne Verknüpfungen kopiert. Alle 108 direkt in `node_modules` installierten Paketversionen einschließlich der Pakete unter `@…/` stimmten mit `package-lock.json` überein. Chromium lag im lokalen Playwright-Cache. Die Befehle `npm ci` und `npx playwright install chromium --only-shell` für eine Erstinstallation waren hier nicht erforderlich.

```powershell
node node_modules/vitest/vitest.mjs run
node node_modules/typescript/bin/tsc --noEmit
node scripts/generate-demo-clips.mjs --check
npm run package:ispconfig
node tests/ispconfig-archive.mjs
Expand-Archive -LiteralPath release/songguessr-ispconfig.zip -DestinationPath .local/abnahme
Get-FileHash release/songguessr-ispconfig.zip -Algorithm SHA256
```

Die damalige lokale Testhilfe `check.mjs` lag außerhalb des Projekts. Sie importierte die Projektdatei `schema.sql` in zwei neue Datenbanken einer temporären MariaDB auf `127.0.0.1`. Je Datenbank erhielt ein eigener Testbenutzer nur `SELECT`, `INSERT`, `UPDATE` und `DELETE`. Die Hilfe führte `php tests/php/catalog.php` und `php tests/php/songguessrGameEngineIntegration.php` aus. Für die Browser baute sie mit `vite build` und `node scripts/package-ispconfig.mjs` neu und entpackte `web/` und `private/` aus diesem ZIP. Die Testkonfiguration kam erst danach hinzu. Beide PHP-Server verwendeten dieselbe Sitzungsablage und Browser-Datenbank.

```text
php -n -d extension_dir=<ext> -d extension=pdo_mysql -d extension=mbstring -d extension=intl -d zend.exception_ignore_args=1 -d session.save_path=<sessions> -S 127.0.0.1:<Port> -t <site>/web
node node_modules/@playwright/test/cli.js test --reporter=list --output=<results>
```

Die beiden Ports für `SONGGUESSR_E2E_URL` und `SONGGUESSR_E2E_RACE_URL` wurden pro Lauf neu gewählt. Der Browserlauf hatte einen Playwright-Worker und unabhängige Kontexte für die Personen. Für parallele HTTP-Aktionen standen zwei PHP-Prozesse zur Verfügung. Die PHP-Integration startete zusätzlich eigene Prozesse für konkurrierende Aktionen.

#### Ergebnisse von `b96c480`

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

#### Vorläufe und Korrektur

- Die Playwright-Prüfung mit `-g 'the demo explains'` schlug mit der alten Startseite erwartungsgemäß fehl. Die Einführung erwähnte den automatischen Starttimer nicht und versprach für alle Formate einen Sofortgewinn. Nach der Textkorrektur bestanden beide Fälle aus `lobby-rules.spec.ts`.
- Erster vollständiger Playwright-Lauf auf `6f9ca0e`: **63 bestanden, 1 fehlgeschlagen, 0 ausgelassen** (16,4 Minuten). Der Filter `-g 'keyboard room creation'` reproduzierte den Fehler. Mit dem längeren Einleitungstext lag die Unterkante von „Spitzname“ nach „Zum Inhalt“ und Tab bei 720,25 Pixeln im 1280 × 720 Pixel großen Sichtbereich.
- `b96c480` gibt den Eingabefeldern und Schaltflächen beim Scrollen zum Tastaturfokus Platz für den Fokusrahmen. Die Sichtbarkeitsprüfung blieb unverändert. Der Lauf mit `-g 'keyboard room creation|the demo explains' --repeat-each=3` ergab **6 von 6 bestanden**. Anschließend wurden die vollständigen Prüfungen und der Build wiederholt. Vorläufe und gezielte Wiederholungen zählen separat.

#### Archiv der Erstabnahme (`b96c480`)

Das damalige `release/songguessr-ispconfig.zip` aus dem Build von `b96c480` hatte **3.205.941 Byte**, SHA-256 `372c7cc189079826bb8a3e7e5128134e2c54647694f6784ac87bc3b96e9e5c8e`. Der Prüfwert gehört ausschließlich zu diesem früheren ZIP.

- `Expand-Archive` in ein leeres Verzeichnis: 34 eindeutige Dateien, zusammen 3.796.844 Bytes. Alle entpackten Dateien stimmen mit den ZIP-Einträgen überein. Der Vergleich mit dem Projekt umfasst auch `README.md` und `schema.sql`. Die Archivprüfung lehnte vier getrennte fehlerhafte Testkopien ab: fehlendes `TimedRound.php`, zusätzliche Testkonfiguration, abweichendes Schema und ein JSON-Objekt um die Songliste.
- **Öffentlich (7 Dateien):** `web/index.html` mit Content Security Policy, `web/assets/index-D0p0T4uk.js`, `web/assets/index-6agrO-T1.css` sowie `session.php`, `status.php`, `action.php` und `clip.php` unter `web/api/`.
- **Privat (25 Dateien):** `Catalog.php`, `ClipInspector.php`, `Game.php`, `GameError.php`, `Http.php`, `PlayerWindows.php`, `TimedRound.php`, `config.example.php`, `catalog.demo.json`, `catalog.example.json` und 15 WAV-Dateien unter `demo-clips/`. Die Beispielkonfiguration enthält Platzhalter, `demo=true` und `allowInsecureLocal=false`. Das Paket enthält weder `private/config.php` noch echte Zugangsdaten oder Testdateien.
- **Demokatalog:** Alle 15 Einträge haben unterschiedliche Audiodaten. `ClipInspector::inspect` erkannte alle 15 als `audio/wav` (PCM, 22.050 Hz, 16 Bit, mono; 4,161–6,160 Sekunden). `Catalog::prepare` akzeptierte im entpackten Paket für jede der 19 Zeit- und 7 Eingabekombinationen alle 15 Songs.

#### Neuinstallation aus dem ZIP von `b96c480`

Dieser Zusatzlauf prüfte das gespeicherte Archiv ohne erneuten Build. Projektdatei und entpacktes `schema.sql` hatten denselben SHA-256-Wert `99739214bb6782404bde8c92ec4438d1d1ff440a5ca9198781f877be61464752`. Die abweichende Prüfsumme des Schemas im Abschlusslauf erklärt sich durch die Zeilenenden: Die Erstabnahme verwendete CRLF, der Export von `0f8aeb6` LF. Der SQL-Inhalt ist identisch.

Nach dem Dateivergleich wurden die PHP-Tests in das temporäre Installationsverzeichnis kopiert. Die damalige Testhilfe importierte das **entpackte Schema** aus diesem Verzeichnis in eine weitere leere Datenbank. Nur in der temporären Testkopie kamen vor der ersten Spielaktion folgende Kontrollabfragen hinzu:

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

#### Grenzen der Erstabnahme

Die Browserprüfung verwendete Chromium unter Windows, einschließlich emulierter Touchbedienung und verkleinertem Sichtbereich. Die Messungen betrafen Web Audio und die Bedienoberfläche. Physische Mobilgeräte, echte Bildschirmtastaturen und hörbare Ausgabe über Lautsprecher oder Kopfhörer wurden nicht geprüft.

Der Vite-Entwicklungsserver wurde nicht separat gestartet. Die Browserprüfungen liefen auf dem Produktionsbuild. Die echte ISPConfig-Domain (Ticket 37, AK-48), HTTPS, PHP-FPM samt Leserechten und `open_basedir` sowie ein möglicher Website-Zugangsschutz blieben offen. MySQL und eigene Aufnahmen des Betreibers waren nicht Teil des Laufs.

**Bestandsinstallationen:** Keine bestehende Datenbank wurde geöffnet oder verändert, kein Upload durchgeführt. Es gab keinen Migrationstest mit Bestandsdaten. `CREATE TABLE IF NOT EXISTS` aktualisiert das alte Schema nicht. Insbesondere kann ein vertretender Host vom Raumgründer abweichen. Die Anleitung beschreibt Sicherung, getrennte Neuinstallation mit leerer Datenbank und gemeinsamen Wechsel von Code und Konfiguration. Alte Räume und Punkte werden dabei nicht übernommen.
