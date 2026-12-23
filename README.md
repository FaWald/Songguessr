# SongGuessr

Deutschsprachiges Musikquiz für **2–6 Personen** in einem privaten Raum. Bleibt in eurem Videoanruf und öffnet den Einladungslink jeweils im eigenen Browser. Eine reguläre Partie hat zehn verschiedene Songs. Der gekennzeichnete **Demomodus** enthält 15 eigens erstellte Melodien mit erfundenen Songdaten. Alle Clips kommen vom Spielserver. Ihr braucht weder Musikabo noch API-Schlüssel.

## So spielt ihr

Der Host wählt in der Lobby für Songtitel, Interpret und Erscheinungsjahr jeweils **Aus**, **A/B/C/D** oder **Eingabe**. Mindestens eine Kategorie muss aktiv sein.

**Musikauswahl:** Der Host legt in der Lobby unter „Songauswahl“ den Songvorrat für die ganze Partie fest: **„Genre“** für ein Genre, **„Playlist“** für eine Playlist, **„Playlist-Mix“** für mindestens zwei gewählte Playlists oder **„Mix aus allen“** (Voreinstellung). Genres und Playlists stammen aus dem lokalen Musikkatalog. „Mix aus allen“ funktioniert auch ohne Zuordnungen; der Demokatalog bleibt vom eigenen Katalog getrennt. Der Host speichert die Auswahl mit „Songauswahl übernehmen“. Alle sehen die gewählte Quelle und bestätigen nach einer Änderung ihre Bereitschaft erneut.

Beim Playlist-Mix zieht das Spiel zufällig aus dem gemeinsamen Songvorrat, ohne Quoten je Playlist. Ein Song in mehreren gewählten Playlists zählt nur einmal. Zum Start braucht ihr im gewählten Vorrat mindestens zehn verschiedene spielbare Songs; bei weniger bleibt ihr in der Lobby. Auch Ersatzclips stammen aus diesem Vorrat. Kein Song wird innerhalb einer Partie wiederholt.

**Start:** Alle wählen „Ton testen & bereit“. Jedes verbundene Spielfenster braucht eine eigene Tonfreigabe. Sobald mindestens zwei Personen online und alle Anwesenden bereit sind, läuft der Starttimer automatisch **15 Sekunden**. Der aktuelle Host kann ihn mit „Jetzt starten“ überspringen, auch wenn zwischenzeitlich ein Offline-Platz freigegeben wurde. Bei Beitritt, Rückkehr, Neuladen, Regeländerung oder „Nicht mehr bereit“ beginnt er nach erneuter Bereitschaft von vorn. Ein Ausfall lässt ihn weiterlaufen, solange mindestens zwei Bereite bleiben. Ob nach Ablauf oder per Klick: Der Server prüft die Startvoraussetzungen und den Musikkatalog, bevor das Vorladen beginnt. Danach folgt der gemeinsame Countdown (3,5 Sekunden). Mit dem ersten Ton öffnen sich die Felder. Der Clip läuft in Schleife.

| Spielweise | So zählt euer Tipp |
| --- | --- |
| **Zeitrunde** – mindestens einmal A/B/C/D, auch zusammen mit Eingaben | Der Host wählt 10, 15, 20, 30, 45 oder 60 Sekunden Antwortzeit. Sie läuft immer vollständig ab. Je A/B/C/D-Feld ist die erste vom Server angenommene Wahl verbindlich und lässt sich weder ändern noch zurücknehmen. Felder mit eigener Eingabe bleiben bis zum Fristende änderbar. Ihr seht den Speicherstatus. Automatisch zählt der letzte **vor Ablauf** vom Server angenommene Antwortstand, auch bei Verbindungsabbruch. Ob eure Antworten richtig sind, erfahrt ihr erst bei der Auflösung. |
| **Eingaberunde** – alle aktiven Kategorien mit eigener Eingabe | „Tipp abgeben“ sendet alle Felder zusammen. Bei „Noch nicht richtig“ kannst du es sofort erneut versuchen, beliebig oft und ohne Zeitlimit. Hinweise zu einzelnen Feldern gibt es erst bei der Auflösung. Der erste vollständig richtige, vom Server angenommene Tipp gewinnt und beendet die Runde sofort. |

Voreingestellt ist eine **Zeitrunde** mit Titelwahl, eigener Eingabe für den Interpreten, Jahr aus und 15 Sekunden Antwortzeit.

**Freitext:** Bei Songtitel und Interpret ist Groß- und Kleinschreibung egal. Im Musikkatalog hinterlegte alternative Schreibweisen zählen ebenfalls. Das Spiel toleriert höchstens einen Buchstabenfehler: einen fehlenden, zusätzlichen, falschen oder mit seinem Nachbarn vertauschten Buchstaben. Die Eingabe und die verglichene Katalogschreibweise müssen dafür jeweils mindestens fünf Buchstaben haben. Die Zuordnung im Musikkatalog muss eindeutig sein. Das Erscheinungsjahr muss vierstellig exakt stimmen.

**Rundensieg und Punkte:** In der Zeitrunde gewinnt, wessen Antwortstand bei Fristende am längsten ununterbrochen vollständig richtig ist. Bei gleichem Trefferzeitpunkt entscheidet die Annahmereihenfolge des Servers. Bei regulärer Auflösung erhält jede Person einen Punkt je richtiger aktiver Kategorie ihres letzten vom Server angenommenen Tipps, auch wenn jemand anderes gewinnt oder niemand vollständig richtig liegt. Falsche oder fehlende Antworten und ausgeschaltete Kategorien geben keine Punkte. Frühere Versuche zählen nicht mit. Für den Rundensieg gibt es keinen Bonus. Abgebrochene Durchgänge bleiben ungewertet.

**Auflösung und Revanche:** Nach mindestens fünf Sekunden Auflösung kann der Host direkt zum nächsten Vorladen oder nach der letzten Runde zum Finale wechseln. Die letzte Auflösung bleibt nachlesbar. Bei gleicher positiver Höchstpunktzahl teilt ihr den Sieg, bei ausschließlich null Punkten gibt es keinen Sieg. Nach mindestens zehn Sekunden im Finale kann der Host die Revanche eröffnen. Raum, Code, Plätze und Regeln bleiben erhalten. Alle beginnen mit null Punkten und bestätigen ihre Bereitschaft neu. Bis die nächste Partie startet, sehen nur die bisherigen Teilnehmer die vorige Rangliste und die letzte Auflösung.

**Wiedereinstieg:** Tabs desselben Browserprofils teilen einen Platz, Punktestand und Antwortstand. Nach zehn Sekunden ohne Kontakt zählt ein Fenster als getrennt. Ohne verbundenes Fenster ist der Platz offline. Wer in eine laufende Runde zurückkehrt, hört nach der Tonfreigabe die aktuelle Stelle der Schleife. In Zeitrunden bleiben der bestätigte Antwortstand mit den gewählten A/B/C/D-Optionen und die Restzeit erhalten. Eine beendete Runde zeigt sofort das Ergebnis und spielt den Clip nicht erneut ab.

Das Logo und der Schriftzug „songguessr.“ im Kopfbereich führen zurück zur Startseite mit „Raum erstellen“ und „Beitreten“ ohne vorausgefüllten Raumcode. Der Clip stoppt in diesem Spielfenster. Raum, Platz und Spielstand bleiben für den Wiedereinstieg erhalten.

Nach 25 Sekunden ohne Kontakt zum Host übernimmt die erste verbundene Person in Sitzreihenfolge. Der Platz des Raumgründers ist geschützt. Bei seiner Rückkehr ist er sofort wieder Host. Nur in der Lobby darf der Host einen Offline-Gastplatz nach Bestätigung freigeben. Während der Partie bleiben alle Plätze reserviert.

**Unterzahl:** Ein angekündigter Start bleibt verbindlich. Für den nächsten Countdown braucht ihr wieder mindestens zwei spielbereite Plätze. Nach 60 Sekunden durchgehender Unterzahl darf die einzige spielbereite Person weiter warten oder die Partie vorzeitig beenden. Eine offene Eingaberunde entfällt dann ohne Wertung. Eine Zeitrunde wird zuerst regulär gewertet. Ist niemand spielbereit, entscheidet der anwesende Host. Beendet er die Partie in diesem Fall vor der ersten abgeschlossenen Runde, geht es zurück in die Lobby. Sonst folgt das Finale mit den bisherigen Punkten.

## Lokal entwickeln

Im **Quellprojekt**: Node.js **20.x ab 20.19.0 oder ab 22.12.0** (`^20.19.0 || >=22.12.0`), npm, PHP-CLI **8.3+** mit `PDO`, `pdo_mysql`, `mbstring`, `intl` und `session` sowie MariaDB oder MySQL mit InnoDB und `utf8mb4`. `php -v` und `php -m` prüfen die Kommandozeile. `intl` liefert `Normalizer` für Katalogprüfung und Antwortvergleich.

1. Für die Entwicklung eine neue, leere `utf8mb4`-Datenbank und einen eigenen Benutzer anlegen. [`schema.sql`](./schema.sql) dort importieren, z. B. mit phpMyAdmin oder `mariadb --default-character-set=utf8mb4 -u IMPORTBENUTZER -p DATENBANK < schema.sql` in Bash. Bei einem bestehenden Spielbetrieb zuerst den [Versionswechsel](#versionswechsel) lesen.
2. [`private/config.example.php`](./private/config.example.php) nach `private/config.php` kopieren. DSN, Benutzer und Passwort eintragen. Nur für den lokalen PHP-Entwicklungsserver `allowInsecureLocal` auf `true` setzen. Der Demokatalog ist bereits ausgewählt.
3. Mit `npm ci` die Abhängigkeiten installieren. PHP und Vite in separaten Terminals im Projektverzeichnis starten:

   ```text
   php -S 127.0.0.1:8080 -t public
   npm run dev
   ```

4. `http://127.0.0.1:5173/` in zwei unabhängigen Browserprofilen öffnen. Ein Profil erstellt den Raum, das zweite tritt per Einladungslink oder sechsstelligem Raumcode bei.

Vite leitet `/api/` lokal an PHP weiter. Die [Paketabnahme](#tests) verwendet eigene PHP-Prozesse und getrennte Testdatenbanken.

## Versionswechsel

Zwischen Partien wechseln: Laufende Partien beenden und neue Zugriffe für den Wechsel anhalten. Die Datenbank vollständig und konsistent sichern. Bisheriges `web/`, `private/` einschließlich Konfiguration, Katalog und Clips sowie die Website-Einstellungen sichern. Sicherungen geschützt außerhalb des Webroots aufbewahren und die Wiederherstellung getrennt prüfen.

### Update mit dem Schema des vorherigen Pakets (`0f8aeb6`)

Die Spieltest-Änderungen aus Tickets 38–43 verwenden dasselbe `schema.sql` wie das Paket `0f8aeb6`. Wenn dessen Schema bereits eingerichtet ist, die Datenbank weiterverwenden und **`schema.sql` nicht erneut importieren**.

Das neue Paket separat entpacken. Vorhandene `private/config.php`, Katalogdateien und eigene Clips unverändert in die vorbereitete Installation übernehmen und ihre Pfade und Leserechte prüfen. Danach Webdateien und privaten PHP-Code zusammen umschalten und mit einem neuen Raum prüfen.

Bestehende Kataloge funktionieren mit „Mix aus allen“ weiter. [Genre- und Playlist-Zuordnungen](#eigene-oder-lizenzierte-clips) können bei Bedarf ergänzt werden. Für die Rückkehr die vorige Version zusammen mit der gesicherten Konfiguration, den Katalogen und dem gesicherten Datenbankstand wiederherstellen.

### Wechsel von einem älteren Schema (vor `0f8aeb6`)

**Das SQL-Schema ist für eine neue, leere Datenbank bestimmt.** `CREATE TABLE IF NOT EXISTS` und `INSERT IGNORE` migrieren vorhandene Tabellen auch dann nicht, wenn sie leer sind. Ein erneuter Import kann einzelne Tabellen ergänzen und ein inkompatibles Schema hinterlassen. Das Schema des Pakets `0f8aeb6` trennt z. B. `founder_id` von `host_id`, speichert frühere Ergebnisse in `previous_reveal_json` und `previous_standings_json` und führt Anwesenheit, Ton und Clipstatus pro Spielfenster in `sg_windows`.

1. Eine **zusätzliche leere Datenbank** mit eigenem Benutzer und das neue Paket separat vorbereiten, wie unten beschrieben. Die bisherige Datenbank unverändert lassen. Aus der neuen Beispielkonfiguration eine `config.php` für die neue Datenbank erstellen. Die bisherige Konfiguration und den bisherigen Katalog erhalten; eigene Katalog- und Clipdaten samt Pfaden in die vorbereitete Installation übernehmen und prüfen.
2. Webdateien, privaten PHP-Code und Konfiguration mit dem neuen Datenbankziel zusammen umschalten. Mit einem neuen Raum prüfen. Für eine Rückkehr die bisherige Version mit ihrer Konfiguration, ihrem Katalog und der bisherigen Datenbank wieder aktivieren.

Die neue Datenbank startet **ohne alte Räume, Spielstände oder Punkte**. Müssen diese erhalten bleiben, vor dem Wechsel eine eigene Migration einschließlich Gründerzuordnung, Fenstern und gespeichertem Rundenzustand an einer Kopie entwickeln und testen.

## Bei ISPConfig installieren

Die folgenden Schritte gelten für eine Neuinstallation. Bei einer vorhandenen Installation zuerst den [Versionswechsel](#versionswechsel) lesen.

Im Quellprojekt nach `npm ci` mit `npm run package:ispconfig` lokal bauen. Der Befehl führt `npm run build` für das Frontend in `dist/` aus und erzeugt **`release/songguessr-ispconfig.zip`**. Mit `node tests/ispconfig-archive.mjs` den Inhalt prüfen. Wer das fertige ZIP erhält, beginnt mit dem Entpacken in ein leeres Verzeichnis. Enthalten sind:

```text
README.md
schema.sql
web/
├── index.html
├── assets/                    (JavaScript und CSS)
└── api/                       (session.php, status.php, action.php, clip.php)
private/
├── config.example.php
├── Game.php, GameError.php, Http.php, PlayerWindows.php, TimedRound.php
├── Catalog.php, ClipInspector.php
├── catalog.demo.json, catalog.example.json
└── demo-clips/                (clip-001.wav bis clip-015.wav)
```

1. **Website:** In ISPConfig die Domain einrichten, PHP-FPM mit PHP **8.3+** wählen und `PDO`, `pdo_mysql`, `mbstring`, `intl` und `session` für **diese FPM-Version** prüfen lassen. Ein gültiges TLS-Zertifikat einrichten und HTTP auf HTTPS umleiten. PHP muss HTTPS erkennen (`HTTPS=on` oder `1`). Apache oder nginx liefern Frontend, API und Clips auf derselben Domain aus. Die direkten PHP-Endpunkte benötigen weder eigene Rewrite-Regeln noch Node.js, WebSockets oder dauerhafte Zusatzdienste.
2. **Optionaler Website-Zugangsschutz:** In ISPConfig den gesamten Dokumentstamm einschließlich `/api/` als geschützten Ordner einrichten oder den Hoster darum bitten. Getrennte Zugänge für Freunde anlegen und ausschließlich über HTTPS verwenden. Der Browser fragt vor dem Spiel nach diesen Zugangsdaten. Spitzname und Raumcode gelten innerhalb des Spiels.
3. **Datenbank:** Eine neue leere MariaDB- oder MySQL-Datenbank mit InnoDB und `utf8mb4` sowie einen separaten Benutzer einrichten. `schema.sql` aus dem ZIP z. B. über phpMyAdmin dort importieren. Für den Import sind `CREATE`, `INSERT` und je nach Server `REFERENCES` für die Fremdschlüssel nötig. Für die Laufzeit genügen `SELECT`, `INSERT`, `UPDATE`, `DELETE` auf den Spieltabellen. Prüfen: `sg_rooms`, `sg_players`, `sg_windows` und `sg_maintenance` sind vorhanden, `SELECT * FROM sg_maintenance WHERE id = 1;` liefert vor dem ersten Start `next_cleanup_at = 0`.
4. **Upload:** Nur den Inhalt von `web/` in den öffentlichen Dokumentstamm legen, z. B. `/var/www/clients/client1/web2/web/`. Den Inhalt von `private/` nach `/var/www/clients/client1/web2/private/` hochladen. PHP erwartet diese beiden Verzeichnisse nebeneinander. `private/` darf auch über Aliasse oder Symlinks nicht öffentlich erreichbar sein. ZIP, README, SQL, Sicherungen und Quellprojekt außerhalb von `web/` halten.
5. **Konfiguration und Rechte:** `private/config.example.php` nach `private/config.php` kopieren. DSN mit Datenbankhost, Port, Datenbankname und `charset=utf8mb4` sowie `dbUser` und `dbPassword` setzen. ISPConfig-Präfixe bei Datenbank und Benutzer übernehmen. `allowInsecureLocal` bleibt `false`. PHP-FPM braucht Lesezugriff auf die privaten Dateien und Durchgangsrecht für die Verzeichnisse (z. B. `640` und `750` bei passender Gruppe). Die gemeinsame PHP-Sitzungsablage muss beschreibbar sein. `open_basedir` muss, falls aktiv, die privaten Pfade und die Sitzungsablage zulassen.
6. **Abnahme nach freigegebenem Upload:** Bei Zugangsschutz in getrennten frischen Browserprofilen prüfen, ob `/` und `/api/session.php` eine Anmeldung verlangen. Zu zweit per Einladungslink `https://quiz.example.org/?raum=…` spielen. In beiden Browsern Testton, gemeinsamen Clip, Auflösung und Punkte prüfen. Unter „Netzwerk“ müssen die Audioantworten von `/api/clip.php` mit `200` von derselben HTTPS-Domain kommen. Es darf keine externe Audioanfrage geben. Der private Katalog darf über HTTP(S) nicht erreichbar sein. Eine Sitzung ohne Raumzugehörigkeit darf den Clip nicht erhalten.

**Bereinigung:** Die Anwendung prüft bei Spielanfragen, ob Räume seit mindestens 24 Stunden inaktiv sind. Vor dem Löschen prüft sie den letzten Kontakt der Spielfenster erneut. Mit dem Raum entfallen auch Plätze, Fenster, Antworten und Ergebnisse. Dafür ist kein Cronjob nötig.

Der Produktionsbuild enthält eine Content Security Policy (CSP): Skripte, Styles und Audio müssen von derselben Website stammen, zusätzliche Verbindungen zu fremden Domains blockiert der Browser. Ein bewusst angeklickter Link bleibt nutzbar, sendet aber die Spiel-URL mit Raumcode nicht als Referrer mit. Diese Browserregeln ersetzen weder den optionalen Passwortschutz noch die API-Berechtigungsprüfung. Falls die Site nicht in fremde Frames eingebettet werden soll, kann der Hoster zusätzlich den HTTP-Header `Content-Security-Policy: frame-ancestors 'none'` setzen; im HTML-Meta-Tag wirkt diese Direktive nicht.

## Eigene oder lizenzierte Clips

Demodaten und eigene Partien bleiben getrennt. Für jede Musikauswahl, mit der ihr starten wollt, braucht ihr mindestens zehn verschiedene spielbare Songs. Weitere Aufnahmen im selben Songvorrat dienen als Reserve für Ersatzclips.

Der [Demokatalog](./private/catalog.demo.json) enthält das Genre „Elektronik“ und die Playlists „Plattenclub“ und „Ausklang“. „Ausklang“ enthält absichtlich nur vier Songs. Im Playlist-Mix mit „Plattenclub“ ergeben beide Playlists zusammen zwölf verschiedene Songs.

Bei der Titel- oder Interpretenauswahl braucht jeder Song vier unterscheidbare Optionen. Falsche Antwortoptionen kommen aus den gültigen Aufnahmen des gesamten verwendeten Musikkatalogs; Clips und Ersatzclips kommen weiterhin aus der gewählten Musikauswahl. Die Prüfung berücksichtigt alle Aliase. Ein „é“ und ein „e“ mit getrenntem Akzent gelten bei Auswahl und eigener Eingabe als gleich. Bei der Auswahl ignoriert die Prüfung zusätzlich Satzzeichen, Wortabstände und Zeichenbreite.

Für die Jahresauswahl reicht ein einziges Katalogjahr. Das Spiel ergänzt drei verschiedene Nachbarjahre mit höchstens fünf Jahren Abstand. Keines der vier Jahre darf in der Zukunft liegen.

1. Einen eigenen oder für die Online-Nutzung lizenzierten Ausschnitt als MP3 oder PCM-WAV vorbereiten. In einer **Kopie** mit einem Tag-Editor alle Titel-, Interpreten- und Coverdaten entfernen, auch aus ID3-, APE- oder WAV-INFO-Feldern. Speichern, erneut öffnen und kontrollieren. `private/clips/` anlegen und die bereinigte Datei z. B. als `private/clips/clip-001.mp3` ablegen. IDs und Namen neutral wählen. In `clipFile` steht nur der Dateiname, ohne Pfad oder URL.
2. [`private/catalog.example.json`](./private/catalog.example.json) als Vorlage für `private/catalog.json` nutzen. Die Datei enthält direkt die JSON-Liste der Songs (UTF-8 ohne BOM):

   ```json
   [
     {
       "id": "song-001",
       "title": "Hinter den Fenstern",
       "artist": "Studio Beispiel",
       "releaseYear": 2024,
       "clipFile": "clip-001.mp3",
       "genres": ["Indie-Pop", "Synthpop"],
       "playlists": ["Indie-Abend", "2020er"],
       "titleAliases": ["Hinter den Fenstern (Original)"],
       "artistAliases": ["Beispielstudio"]
     }
   ]
   ```

   Für `releaseYear` zählt die Erstveröffentlichung **der gehörten Aufnahme**. `titleAliases`, `artistAliases` und ein HTTPS-`youtubeUrl` sind optional. Der YouTube-Link ist nach der Auflösung sichtbar und wird nie als Audioquelle verwendet.

   `genres` und `playlists` sind optionale JSON-Listen von Namen. Ein Song kann mehreren Genres und Playlists angehören. Fehlende oder leere Listen bedeuten, dass es für den Song keine entsprechende Zuordnung gibt. Bei „Mix aus allen“ sind auch solche Songs dabei. Das Spiel entfernt Leerraum am Rand, fasst aufeinanderfolgenden Leerraum innerhalb eines Namens zu einem Leerzeichen zusammen und normalisiert kanonisch gleichwertige Unicode-Schreibweisen. Namen mit unterschiedlicher Groß- und Kleinschreibung bleiben getrennt: „Elektronik“ und „elektronik“ gelten als zwei Genres.

   Für einen zweiten Ausschnitt derselben Aufnahme kopierst du den Eintrag, behältst die `id` (hier `song-001`) und änderst nur `clipFile`, etwa in `clip-002.mp3`.

   Einträge mit derselben `id`, derselben Datei oder derselben Kombination aus Titel, Interpret und Jahr zählen pro Partie nur einmal. Für diese Kombination werden `title` und `artist` wie bei der Auswahl bereinigt. Aliase bleiben dabei unberücksichtigt. Eine Neuaufnahme mit anderem Interpreten oder Jahr zählt mit eigener `id` und Datei separat.
3. In `private/config.php` `catalogFile` auf `__DIR__ . '/catalog.json'`, `clipDir` auf `__DIR__ . '/clips'` und `demo` auf `false` setzen.
4. Als Site-Benutzer vom Verzeichnis oberhalb von `web/` prüfen:

   ```sh
   php -r 'require "private/ClipInspector.php"; $c = require "private/config.php"; $clip = ClipInspector::inspect($c["clipDir"], "clip-001.mp3"); echo "Clip geprüft: ", $clip["mime"], "\n";'
   ```

   Erwartet: `Clip geprüft: audio/mpeg` (für PCM-WAV: `audio/wav`). Bei einem Fehler Datei, Tags und Leserechte prüfen. Die tatsächlichen PHP-FPM-Rechte anschließend mit Spielstart und einer `200`-Antwort auf `api/clip.php` überprüfen.

5. Die Zahl verschiedener spielbarer Songs für die Standardregeln und „Mix aus allen“ prüfen. Für andere Regeln die Werte in `$rules` anpassen (`choice` für A/B/C/D, `text` für Eingabe, `off` für Aus). Für eine andere Musikauswahl `$selection` mit den in der Lobby angezeigten Namen setzen:

   ```sh
   php -r '
   require "private/GameError.php";
   require "private/Catalog.php";
   $catalog = new Catalog("private/catalog.json", "private/clips");
   $rules = ["title" => "choice", "artist" => "text", "year" => "off"];
   $selection = ["mode" => "all"];
   // Genre: ["mode" => "genre", "label" => "Indie-Pop"]
   // Playlist: ["mode" => "playlist", "label" => "Indie-Abend"]
   // Playlist-Mix: ["mode" => "playlistMix", "playlists" => ["Indie-Abend", "2020er"]]
   try {
       echo count($catalog->prepare($rules, $catalog->validateSelection($selection))), " verschiedene spielbare Songs\n";
   } catch (GameError $error) {
       fwrite(STDERR, $error->getMessage() . "\n");
       exit(1);
   }'
   ```

Die Katalogprüfung überspringt defekte Clips und Aufnahmen mit eingebettetem Titel, Interpreten oder Cover. Technische Angaben wie der Encoder bleiben zulässig. Im privaten PHP-Fehlerprotokoll stehen unter `[SongGuessr Katalog]` die Nummer des Eintrags, die vorhandene ID, der Dateiname und der Grund. Dort siehst du auch, welche Aufnahmen doppelt vorkommen oder keine vier eindeutigen Optionen bieten. Die Prüfung verändert keine Dateien. Entferne verräterische Tags in einer Kopie und ersetze damit den Clip im privaten Verzeichnis.

Sind in der gewählten Musikauswahl weniger als zehn verschiedene spielbare Songs verfügbar, zeigt die Lobby deren Anzahl. Der Partiestart bleibt gesperrt. Der Host kann die Songauswahl oder die Antwortregeln ändern oder nach einer Katalogkorrektur „Katalog erneut prüfen“ wählen. Sobald die Prüfung gelingt, bestätigen alle erneut ihre Bereitschaft. Danach läuft der automatische Starttimer wieder 15 Sekunden; der Host kann ihn mit „Jetzt starten“ überspringen.

**Ladefehler:** Beim Vorladen zuerst „Clip erneut laden“ oder „Ton aktivieren“ wählen. Fehlt die Datei auf dem Server oder scheitert auch der erneute Ladevorgang an einem Platz ohne erfolgreiches Spielfenster, kann der Host vor dem Countdown einmal pro Runde den Clip ersetzen. Reguläre Clips und Ersatzclips kommen aus dem beim Start festgelegten Songvorrat. Fehlen nach 15 Sekunden noch Bestätigungen, darf der Host warten oder mit mindestens zwei spielbereiten Plätzen starten. Bei knappem Vorrat zeigt das Spiel die kürzere Rundenzahl. Es gibt keine externe Ersatzquelle.

## Tests

Alle Befehle im Quellprojekt nach `npm ci` ausführen. Die Tests verändern Daten und simulieren Zeitabläufe bis hin zur Raumbereinigung. **Ausschließlich frische, entbehrliche Testdatenbanken und eine eigene lokale Testsite verwenden.**

```sh
npm test
npm run typecheck
node scripts/generate-demo-clips.mjs --check
php tests/php/catalog.php
npm run package:ispconfig
node tests/ispconfig-archive.mjs
npx playwright install chromium --only-shell
```

`--check` vergleicht die 15 WAV-Dateien mit den neu berechneten Melodien, ohne sie zu überschreiben. Die Archivprüfung vergleicht das fertige ZIP mit Build, PHP-Dateien, Katalogen, Clips, Schema und Anleitung. Fehlende oder zusätzliche Dateien führen zum Fehler.

### Testumgebung einrichten

Zwei neue leere Datenbanken anlegen, z. B. `sg_test_php` und `sg_test_web`, mit den oben beschriebenen Rechten. Das ZIP vollständig in ein neues Verzeichnis entpacken und dessen Schema in beide Datenbanken importieren. Beispiel in Bash mit `unzip` und dem MariaDB-Client (bei vorhandenem `.local/abnahme` ein anderes, leeres Verzeichnis wählen):

```sh
mkdir -p .local
mkdir .local/abnahme
unzip release/songguessr-ispconfig.zip -d .local/abnahme
mariadb --default-character-set=utf8mb4 -u IMPORTBENUTZER -p sg_test_php < .local/abnahme/schema.sql
mariadb --default-character-set=utf8mb4 -u IMPORTBENUTZER -p sg_test_web < .local/abnahme/schema.sql
cp tests/e2e/config.e2e.php .local/abnahme/private/config.php
mkdir .local/abnahme/sessions
```

Für jeden PHP-Prozess die folgenden Umgebungsvariablen setzen. Die Beispielwerte stehen für die jeweilige lokale Testdatenbank:

| Variable | PHP-Integration | Beide PHP-Server für Playwright |
| --- | --- | --- |
| `SONGGUESSR_TEST_DSN` | `mysql:host=127.0.0.1;port=3306;dbname=sg_test_php;charset=utf8mb4` | `mysql:host=127.0.0.1;port=3306;dbname=sg_test_web;charset=utf8mb4` |
| `SONGGUESSR_TEST_DB_USER` | Benutzer für `sg_test_php` | Benutzer für `sg_test_web` |
| `SONGGUESSR_TEST_DB_PASSWORD` | zugehöriges Testpasswort | zugehöriges Testpasswort |

### PHP-Integration

`php tests/php/songguessrGameEngineIntegration.php` ausführen. Der Test benötigt `proc_open` und startet selbst unabhängige PHP-Prozesse. Diese senden unter anderem gleichzeitig richtige Tipps an dieselbe Runde.

Unter Windows verwenden die beiden Prozesse dieselbe `php.ini` wie der Integrationstest. Dort `pdo_mysql`, `mbstring` und `intl` aktivieren. Ohne `php.ini` die Erweiterungen beim Start der Tests und der lokalen PHP-Server angeben. Der Integrationstest lädt sie dann auch für die beiden Prozesse aus dem angegebenen Verzeichnis. Beispiel für `C:\php`:

```powershell
$phpArgs = '-n', '-d', 'extension_dir=C:\php\ext', '-d', 'extension=pdo_mysql', '-d', 'extension=mbstring', '-d', 'extension=intl'
& 'C:\php\php.exe' @phpArgs tests/php/catalog.php
& 'C:\php\php.exe' @phpArgs tests/php/songguessrGameEngineIntegration.php
```

### Playwright am ausgepackten Produktionsbuild

`tests/e2e/config.e2e.php` gehört ausschließlich in die lokale Testsite. Sie hält „Nachtbus“ an erster Stelle und erlaubt den Tests Zeitversatz und eigene temporäre Kataloge. Web Audio läuft in Echtzeit. Für `catalog-lock.spec.ts` brauchen Playwright und beide PHP-Server dasselbe temporäre Verzeichnis. Die Tests legen dort eigene Dateien an und entfernen sie anschließend.

Zwei freie Ports auf `127.0.0.1` wählen. Beide Server aus dem Projektverzeichnis mit **demselben** Dokumentstamm, derselben Konfiguration, Browser-Testdatenbank und Sitzungsablage starten, jeden in einem eigenen Terminal:

```sh
php -d "session.save_path=$PWD/.local/abnahme/sessions" -S 127.0.0.1:8081 -t .local/abnahme/web
php -d "session.save_path=$PWD/.local/abnahme/sessions" -S 127.0.0.1:8082 -t .local/abnahme/web
```

Nach erfolgreichem Start beider Server im dritten Terminal ausführen (Bash; in PowerShell jeweils `$env:NAME = 'Wert'` verwenden):

```sh
export SONGGUESSR_E2E_URL=http://127.0.0.1:8081/
export SONGGUESSR_E2E_RACE_URL=http://127.0.0.1:8082/
npm run test:e2e
```

Der zweite PHP-Prozess ermöglicht parallele HTTP-Anfragen. Der Produktionsbuild enthält die Content Security Policy für `browser-policy.spec.ts`; Vite im Entwicklungsmodus überspringt diese Prüfung. Nach dem Lauf beide Testserver beenden und die Testumgebung verwerfen.

**Testhilfen für die erste Runde:**

- PHP (`tests/php/lobbyTimer.php`): `gameTestFirstPreload($game, $now, $code, [$lena, $ben])` bestätigt beide Plätze und liefert den Stand beim Vorladen. Bei bereits laufendem Starttimer unterstützt `gameTestLobbyExpiry($game, $now, $lobby, $windows)` auch mehrere Fenster als `[Identität, Fensterkennung, Version]`. Beide Hilfen stellen `$now` auf den Ablaufzeitpunkt. `gameTestSimultaneous` sendet ohne `action` parallele Statusabrufe.
- Playwright (`tests/e2e/game-fixture.ts`): Nach `enterRoom(lena, ben)` und der Regelwahl bestätigt `readyAndPreload(lena, ben, modes)` beide Plätze und liefert Runde 1. `modes` enthält die drei sichtbaren Formatnamen und entfällt bei Standardregeln. Für bereits bestätigte API-Clients gibt es `firstPreload(room, [lena.api, ben.api])`. Beide Wege rücken die Testuhren zweimal um 7,5 Sekunden vor. Für jedes weitere Spielfenster einen eigenen `GameApi`-Client mit `followPage` übergeben, damit alle Fenster online bleiben.
- Für volle 15 Sekunden in Echtzeit `readyBoth(lena, ben)` und dann `waitForFirstPreload(lena.page)` verwenden.

**Bedienung im Browser:** `npm run test:e2e -- round-controls.spec.ts` prüft beide Spielweisen in Chromium mit Tastatur und emulierter Touchbedienung. In der Eingaberunde schrumpft das Fenster von 320 × 568 auf 320 × 244 CSS-Pixel. In der Zeitrunde bleibt das Layout bei 360 × 640 Pixeln; der Test simuliert einen 360 × 240 Pixel großen, vertikal verschobenen Sichtbereich (`visualViewport`). Er prüft, ob die Bedienleiste den Fokus verdeckt und ob Restzeit und Speicherstatus sichtbar bleiben. Die Lautstärkeprüfung misst das Web-Audio-Signal beider Browser.

**Gesonderte Geräteabnahme:** Auf echten Mobilgeräten beide Spielweisen mit geöffneter Bildschirmtastatur durchspielen. Eingabefeld und „Tipp abgeben“ bzw. Restzeit und Speicherstatus prüfen, den Ton erneut aktivieren und die Wiedergabe anhören. Gerät, Browser und Ergebnis getrennt von den Browsermessungen festhalten. Die Prüfung der ISPConfig-Konfiguration, von TLS und der PHP-FPM-Rechte erfolgt auf der freigegebenen Domain.
