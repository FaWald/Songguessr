# SongGuessr

Deutschsprachiges Musikquiz für **2–6 Personen** in einem privaten Raum. Ihr bleibt in eurem eigenen Videoanruf. Alle hören den gleichen Clip in einer Schleife; der erste vollständig richtige Tipp gewinnt die Runde. Der mitgelieferte **Demokatalog** enthält eigens erzeugte Melodien mit fiktiven Titel-, Künstler- und Jahresangaben.

Meldet sich 25 Sekunden lang kein Spielfenster des Hosts, übernimmt die erste verbundene Person in Sitzreihenfolge. Der Platz des Raumgründers bleibt geschützt. Bei seiner Rückkehr ist er sofort wieder Host. In der Lobby, auch vor der Revanche, kann der Host den Platz eines Offline-Gasts freigeben. Während der Partie bleiben alle Plätze für den Wiedereinstieg erhalten.

Sobald mindestens zwei Personen online und alle Anwesenden bereit sind, läuft der gemeinsame Starttimer. Nach 15 Sekunden lädt die Gruppe automatisch den ersten Clip. Mit „Nicht mehr bereit“ kannst du den Start vorher abbrechen. Der Timer gilt auch vor der Revanche. Zwischen den Runden geht es direkt zum Vorladen.

Auch bei langsamer Verbindung schätzt der Browser die Serverzeit und plant die Wiedergabe für den angekündigten Rundenstart. Wer später einsteigt, hört den Clip ab der aktuellen Stelle der Schleife.

## Lokal entwickeln

Voraussetzungen: Node.js 22.12+ (oder 20.19+), PHP 8.3+ mit `PDO`, `pdo_mysql`, `mbstring`, `intl`, `session` und eine laufende MariaDB/MySQL-Instanz. `php -m` listet die aktiven Erweiterungen der PHP-Kommandozeile. `intl` liefert die Unicode-Normalisierung für Katalogprüfung und Antwortvergleich.

1. Eine leere `utf8mb4`-Datenbank und einen dedizierten Benutzer anlegen. [`schema.sql`](./schema.sql) in diese Datenbank importieren, z. B. mit phpMyAdmin oder `mariadb -u BENUTZER -p DATENBANK < schema.sql` in einer Bash-Shell.
2. [`private/config.example.php`](./private/config.example.php) nach `private/config.php` kopieren. DSN, Benutzer und Passwort eintragen. Nur für den lokalen PHP-Entwicklungsserver `allowInsecureLocal` auf `true` setzen. Der Demokatalog ist bereits ausgewählt.
3. Abhängigkeiten installieren. PHP und Vite in separaten Terminals im Projektverzeichnis starten:

   ```text
   npm ci
   php -S 127.0.0.1:8080 -t public
   npm run dev
   ```

4. `http://127.0.0.1:5173/` öffnen. Für zwei Testpersonen zwei unabhängige Browserprofile oder zwei unterschiedliche Browser verwenden. Spielfenster desselben Profils teilen sich im Raum einen Platz mit Namen und Punktestand. Jedes Fenster zählt bis zehn Sekunden nach seinem letzten Kontakt. Erst wenn kein Fenster mehr verbunden ist, erscheint der Platz als „Offline“.

Vite leitet lokal die relativen `api/*.php`-Aufrufe an PHP weiter. Node.js und der Vite-Server gehören **nicht** auf das Produktivhosting.

## Bei ISPConfig installieren

Lokal mit `npm run package:ispconfig` bauen. Das Ergebnis ist `release/songguessr-ispconfig.zip`: fertiges Frontend und PHP-Endpunkte in `web/`, privater PHP-Code, Beispielkonfiguration und Democlips in `private/`, dazu `schema.sql` und diese Anleitung.

1. **Website:** In ISPConfig eine Website für die gewünschte Domain anlegen oder auswählen. PHP-FPM mit PHP **8.3 oder neuer** aktivieren. Für die gewählte PHP-FPM-Version müssen `PDO`, `pdo_mysql`, `mbstring`, `intl` und `session` verfügbar sein. Fehlende Erweiterungen vom Hoster aktivieren lassen. Ein gültiges TLS-Zertifikat (z. B. Let's Encrypt) und die Weiterleitung von HTTP auf HTTPS einrichten. Die Website benötigt keine individuellen Rewrite-Regeln, WebSocket-Dienste oder Hintergrundprozesse.
2. **Optionaler Passwortschutz für Freunde:** Wenn nur eingeladene Personen die Website öffnen sollen, in ISPConfig einen geschützten Ordner (je nach Version z. B. „Protected Folders“) für den **gesamten Dokumentstamm** dieser Site einrichten und dafür Benutzerkonten anlegen. Nicht nur die Startseite schützen: Auch `/api/` muss geschützt sein. Vor dem Laden der Website fragt der Browser dann mit seinem normalen Anmeldedialog nach Benutzername und Passwort. Das ist ein zusätzlicher Website-Zugang, getrennt vom Spitznamen und Raumcode im Spiel. Wenn ISPConfig mehrere Benutzer unterstützt, für Freunde am besten getrennte Zugänge anlegen. Basic-Auth-Zugangsdaten ausschließlich über HTTPS verwenden. Danach in einem privaten Browserfenster prüfen, dass sowohl die Startseite als auch `https://quiz.example.org/api/session.php` nach Zugangsdaten fragen. Falls ISPConfig den gesamten Dokumentstamm nicht schützen lässt, den Hoster um Zugangsschutz für die gesamte Website einschließlich `/api/` bitten.
3. **Datenbank:** In ISPConfig einen separaten Datenbankbenutzer und eine `utf8mb4`-Datenbank für die Site einrichten. `schema.sql` in genau diese Datenbank importieren. Der Laufzeitbenutzer benötigt `SELECT`, `INSERT`, `UPDATE` und `DELETE` auf den Tabellen; für den einmaligen Import ist zusätzlich `CREATE` nötig. Den ISPConfig-Datenbanknamen und -Benutzernamen einschließlich eventueller Präfixe übernehmen.
4. **Upload:** Die Inhalte von `web/` in den öffentlichen **Dokumentstamm** der Site hochladen. Die Inhalte von `private/` in das **gleichnamige Geschwisterverzeichnis außerhalb des Webroots** legen. Beispiel:

   ```text
   /var/www/clients/client1/web2/
   ├── web/                       ← öffentlicher Dokumentstamm
   │   ├── index.html
   │   ├── assets/
   │   └── api/{session,status,action,clip}.php
   └── private/                   ← nicht per HTTP erreichbar
       ├── config.php
       ├── Game.php, PlayerWindows.php, Catalog.php, ClipInspector.php, GameError.php, Http.php
       ├── catalog.demo.json
       └── demo-clips/
   ```

   `schema.sql`, das Release-ZIP, Zugangsdaten, Kataloge und Audiomaterial niemals nach `web/` hochladen. Keine öffentliche Alias- oder Symlink-Freigabe für `private/` anlegen. Die PHP-Endpunkte setzen diese relative Verzeichnisstruktur voraus.
5. **Konfiguration und Rechte:** In `private/` die `config.example.php` als `config.php` speichern und die echten DB-Werte eintragen. `allowInsecureLocal` auf `false` lassen. PHP-FPM muss die Dateien lesen und die Verzeichnisse durchlaufen können. `open_basedir`, falls aktiv, muss den privaten Standort und den Sitzungsordner zulassen. Dateien und Verzeichnisse nur für den Site-Benutzer und gegebenenfalls seine Gruppe freigeben, nicht für alle (beispielsweise `640`/`750` für passende Eigentümer/Gruppe).
6. **Abnahme auf der Domain:** Zu zweit über einen Link `https://quiz.example.org/?raum=…` beitreten und eine Runde lösen. Wenn der optionale Passwortschutz aktiviert ist, in einem privaten Browserfenster prüfen, dass sowohl die Startseite als auch `/api/session.php` Zugangsdaten verlangen. In den Entwicklertools beider Browser unter „Netzwerk“ nach `clip.php` filtern: Die Clip-Antwort muss `200` liefern und von **derselben HTTPS-Domain** kommen. Während der Wiedergabe darf keine externe Audioquelle angefragt werden. Ein privates Verzeichnis bzw. dessen Katalog darf per öffentlicher URL nicht abrufbar sein; eine Sitzung ohne Raumzugehörigkeit darf über den Clip-Endpunkt keine Audiodatei abrufen.

Der Produktionsbuild enthält eine Content Security Policy (CSP): Skripte, Styles und Audio müssen von derselben Website stammen, zusätzliche Verbindungen zu fremden Domains blockiert der Browser. Ein bewusst angeklickter Link bleibt nutzbar, sendet aber die Spiel-URL mit Raumcode nicht als Referrer mit. Diese Browserregeln ersetzen weder den optionalen Passwortschutz noch die API-Berechtigungsprüfung. Falls die Site nicht in fremde Frames eingebettet werden soll, kann der Hoster zusätzlich den HTTP-Header `Content-Security-Policy: frame-ancestors 'none'` setzen; im HTML-Meta-Tag wirkt diese Direktive nicht.

## Eigene oder lizenzierte Clips

Demodaten und echte Partien nicht vermischen. Mindestens zehn verschiedene spielbare Songs bereitstellen. Weitere Aufnahmen dienen als Reserve bei Ladefehlern.

Bei der Titel- oder Interpretenauswahl braucht jeder Song vier unterscheidbare Optionen aus dem Katalog. Die Prüfung berücksichtigt alle Aliase. Ein „é“ und ein „e“ mit getrenntem Akzent gelten bei Auswahl und eigener Eingabe als gleich. Bei der Auswahl ignoriert die Prüfung zusätzlich Satzzeichen, Wortabstände und Zeichenbreite.

Für die Jahresauswahl reicht ein einziges Katalogjahr. Das Spiel ergänzt drei verschiedene Nachbarjahre mit höchstens fünf Jahren Abstand. Keines der vier Jahre darf in der Zukunft liegen.

1. Beispielsweise einen eigenen, für die Veröffentlichung freigegebenen Clip als `private/clips/clip-001.mp3` ablegen. WAV (PCM) ist ebenfalls geeignet. Keine Titel-, Cover- oder Künstler-Metadaten einbetten. Dateinamen und IDs sind neutral und `clipFile` ist nur der Dateiname, kein Pfad und keine URL.
2. [`private/catalog.example.json`](./private/catalog.example.json) als Vorlage für `private/catalog.json` nutzen. Die Datei enthält direkt die JSON-Liste der Songs (UTF-8 ohne BOM):

   ```json
   [
     {
       "id": "song-001",
       "title": "Hinter den Fenstern",
       "artist": "Studio Beispiel",
       "releaseYear": 2024,
       "clipFile": "clip-001.mp3",
       "titleAliases": ["Hinter den Fenstern (Original)"],
       "artistAliases": ["Beispielstudio"]
     }
   ]
   ```

   Für `releaseYear` zählt die Erstveröffentlichung **der gehörten Aufnahme**. `titleAliases`, `artistAliases` und ein HTTPS-`youtubeUrl` sind optional. Der YouTube-Link ist nach der Auflösung sichtbar und wird nie als Audioquelle verwendet.

   Für einen zweiten Ausschnitt derselben Aufnahme kopierst du den Eintrag, behältst die `id` (hier `song-001`) und änderst nur `clipFile`, etwa in `clip-002.mp3`.

   Einträge mit derselben `id`, derselben Datei oder derselben Kombination aus Titel, Interpret und Jahr zählen pro Partie nur einmal. Für diese Kombination werden `title` und `artist` wie bei der Auswahl bereinigt. Aliase bleiben dabei unberücksichtigt. Eine Neuaufnahme mit anderem Interpreten oder Jahr zählt mit eigener `id` und Datei separat.
3. In `private/config.php` `catalogFile` auf `__DIR__ . '/catalog.json'`, `clipDir` auf `__DIR__ . '/clips'` und `demo` auf `false` setzen.
4. Als Site-Benutzer vom Verzeichnis oberhalb von `web/` prüfen:

   ```sh
   php -r 'require "private/ClipInspector.php"; $c = require "private/config.php"; $clip = ClipInspector::inspect($c["clipDir"], "clip-001.mp3"); echo "Clip geprüft: ", $clip["mime"], "\n";'
   ```

   Die tatsächlichen PHP-FPM-Rechte anschließend mit Spielstart und einer `200`-Antwort auf `api/clip.php` überprüfen. Defekte Dateien lassen sich in der Vorladephase für alle wertungsfrei ersetzen. Reicht der Vorrat nach Clip-Ausfällen nicht mehr für zehn Runden, spielt ihr die übrigen Clips weiter und seht die kürzere Rundenzahl. Es gibt keine externe Ersatzquelle.

5. Die Zahl verschiedener spielbarer Songs für die Standardregeln prüfen. Für andere Regeln die Werte in `$rules` anpassen (`choice` für A/B/C/D, `text` für Eingabe, `off` für Aus):

   ```sh
   php -r '
   require "private/GameError.php";
   require "private/Catalog.php";
   $catalog = new Catalog("private/catalog.json", "private/clips");
   $rules = ["title" => "choice", "artist" => "text", "year" => "off"];
   try {
       echo count($catalog->prepare($rules)), " verschiedene spielbare Songs\n";
   } catch (GameError $error) {
       fwrite(STDERR, $error->getMessage() . "\n");
       exit(1);
   }'
   ```

Die Katalogprüfung überspringt defekte Clips und Aufnahmen mit eingebettetem Titel, Interpreten oder Cover. Technische Angaben wie der Encoder bleiben zulässig. Im privaten PHP-Fehlerprotokoll stehen unter `[SongGuessr Katalog]` die Nummer des Eintrags, die vorhandene ID, der Dateiname und der Grund. Dort siehst du auch, welche Aufnahmen doppelt vorkommen oder keine vier eindeutigen Optionen bieten. Die Prüfung verändert keine Dateien. Entferne verräterische Tags in einer Kopie und ersetze damit den Clip im privaten Verzeichnis.

Bleiben weniger als zehn spielbare Songs, sieht die Gruppe die Anzahl in der Lobby. Der Starttimer bleibt gesperrt. Der Host kann die Regeln ändern oder nach einer Korrektur „Katalog erneut prüfen“ wählen. Sobald die Prüfung gelingt, bestätigen alle erneut ihre Bereitschaft. Danach läuft der Starttimer wieder volle 15 Sekunden.

## Tests

```text
npm test
npm run typecheck
npm run build
php tests/php/catalog.php
npx playwright install chromium --only-shell
npm run test:e2e
```

Der PHP-Integrationstest `php tests/php/songguessrGameEngineIntegration.php` benötigt eine entbehrliche Datenbank mit importiertem Schema. Dafür `SONGGUESSR_TEST_DSN`, `SONGGUESSR_TEST_DB_USER` und `SONGGUESSR_TEST_DB_PASSWORD` als Umgebungsvariablen setzen. Der Test sendet unter anderem richtige Tipps aus zwei unabhängigen PHP-Prozessen an dieselbe Runde.

Unter Windows verwenden die beiden Prozesse dieselbe `php.ini` wie der Integrationstest. Dort `pdo_mysql`, `mbstring` und `intl` aktivieren. Ohne `php.ini` die Erweiterungen beim Start der Tests und der lokalen PHP-Server angeben. Der Integrationstest lädt sie dann auch für die beiden Prozesse aus dem angegebenen Verzeichnis. Beispiel für `C:\php`:

```powershell
$phpArgs = '-n', '-d', 'extension_dir=C:\php\ext', '-d', 'extension=pdo_mysql', '-d', 'extension=mbstring', '-d', 'extension=intl'
& 'C:\php\php.exe' @phpArgs tests/php/catalog.php
& 'C:\php\php.exe' @phpArgs tests/php/songguessrGameEngineIntegration.php
```

Für die Browser-Tests eine **separate lokale Testsite** einrichten: `npm run package:ispconfig` ausführen, das ZIP in ein leeres Verzeichnis entpacken und `tests/e2e/config.e2e.php` aus dem Projekt dort als `private/config.php` ablegen. Die drei obigen Umgebungsvariablen für eine entbehrliche Testdatenbank mit importiertem Schema setzen. Im entpackten Verzeichnis `php -S 127.0.0.1:8080 -t web` starten. Diese Testkonfiguration behält die Reihenfolge des Demokatalogs mit „Nachtbus“ an erster Stelle bei. Nur sie wertet den Zeitversatz der Browser-Tests aus. Web Audio läuft in Echtzeit.

**Testhilfen für die erste Runde:**

- Für `catalog-lock.spec.ts` müssen Playwright und der lokale PHP-Server dasselbe temporäre Verzeichnis verwenden. Der Test legt darin eigene Testkataloge und Clips an und entfernt sie anschließend. Nur `config.e2e.php` wertet die zugehörige Testauswahl aus.
- PHP (`tests/php/lobbyTimer.php`): `gameTestFirstPreload($game, $now, $code, [$lena, $ben])` bestätigt beide Plätze und liefert den Stand beim Vorladen. Bei bereits laufendem Starttimer unterstützt `gameTestLobbyExpiry($game, $now, $lobby, $windows)` auch mehrere Fenster als `[Identität, Fensterkennung, Version]`. Beide Hilfen stellen `$now` auf den Ablaufzeitpunkt. `gameTestSimultaneous` sendet ohne `action` parallele Statusabrufe.
- Playwright (`tests/e2e/game-fixture.ts`): Nach `enterRoom(lena, ben)` und der Regelwahl bestätigt `readyAndPreload(lena, ben, modes)` beide Plätze und liefert Runde 1. `modes` enthält die drei sichtbaren Formatnamen und entfällt bei Standardregeln. Für bereits bestätigte API-Clients gibt es `firstPreload(room, [lena.api, ben.api])`. Beide Wege rücken die Testuhren zweimal um 7,5 Sekunden vor. Für jedes weitere Spielfenster einen eigenen `GameApi`-Client mit `followPage` übergeben, damit alle Fenster online bleiben.
- Für volle 15 Sekunden in Echtzeit `readyBoth(lena, ben)` und dann `waitForFirstPreload(lena.page)` verwenden.

Für Vite kann `SONGGUESSR_E2E_URL=http://127.0.0.1:5173/` gesetzt werden. Für den Paralleltest unter Windows kann eine zweite lokale PHP-Serverinstanz mit demselben `web/`, derselben Konfiguration, Datenbank und demselben `session.save_path` als `SONGGUESSR_E2E_RACE_URL` eingerichtet werden (gleicher Host, anderer Port). Unter Linux kann stattdessen der lokale PHP-Entwicklungsserver mit `PHP_CLI_SERVER_WORKERS=4` laufen. Auf einer produktiven Datenbank werden diese Tests nicht ausgeführt.

**Bedienung im Browser:** `npm run test:e2e -- round-controls.spec.ts` prüft beide Spielweisen in Chromium mit Tastatur und emulierter Touchbedienung. In der Eingaberunde schrumpft das Fenster von 320 × 568 auf 320 × 244 CSS-Pixel. In der Zeitrunde bleibt das Layout bei 360 × 640 Pixeln; der Test simuliert einen 360 × 240 Pixel großen, vertikal verschobenen Sichtbereich (`visualViewport`). Er prüft, ob die Bedienleiste den Fokus verdeckt und ob Restzeit und Speicherstatus sichtbar bleiben. Die Lautstärkeprüfung misst das Web-Audio-Signal beider Browser.

**Gesonderte Geräteabnahme:** Auf echten Mobilgeräten beide Spielweisen mit geöffneter Bildschirmtastatur durchspielen. Eingabefeld und „Tipp abgeben“ bzw. Restzeit und Speicherstatus prüfen, den Ton erneut aktivieren und die Wiedergabe anhören. Gerät, Browser und Ergebnis getrennt von den Browsermessungen festhalten. Die Prüfung der ISPConfig-Konfiguration, von TLS und der PHP-FPM-Rechte erfolgt auf der freigegebenen Domain.
