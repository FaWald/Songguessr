# SongGuessr – Integrationsreview

**Prüfbereich:** `1b45b9d..a05a8ee` (55 geänderte Dateien)

**Korrekturstand:** 16 Commits bis einschließlich `dfe5a33`, zusammengeführt als `0f8aeb6`.

Die Befunde, Schweregrade, Zeilenangaben und Empfehlungen beschreiben den Stand `a05a8ee` **vor den Korrekturen**. Die Tabellen zur Bearbeitung ordnen jedem Befund die anschließenden Änderungen und Prüfungen zu. Verweise auf `spec.md` und Zeilenangaben zur Spezifikation beziehen sich auf [die Spiel- und Abnahmespezifikation](spec.md).

**Prüfungen laut Spezifikation, Abschnitt „Testing Decisions“:**

- **P** – Spielaktionen und Statusabfragen mit einer temporären MariaDB-Datenbank.
- **Z** – Client-Uhr, Audio und API bei kontrolliertem Zeitverlauf.
- **B** – Paketierte Benutzeroberfläche mit PHP über HTTP in Playwright.
- **K** – Katalogprüfung mit lokalen Dateien.
- **H** – Paketierungs- und Archivprüfungen.

## Standards

**Historischer Stand vor den Korrekturen:** Geprüft wurden die 55 geänderten Dateien von `1b45b9d` bis `a05a8ee`. Die Prüfung war rein statisch; dabei wurden keine Tests ausgeführt und keine Dateien geändert. Der Arbeitsbaum war sauber.

### Dokumentierte Abweichungen

1. **Hoch – Fensterbereitschaft nur in Zeitrunden geprüft.** `private/Game.php:463–475`, `src/songGuessrClient.ts:288,614–629`: `currentWindowReady(...)` steht ausschließlich im Zweig `if (isset($round['answerEndsAt']))`. Dadurch kann eine Eingaberunde ohne bestätigten Clip und aktiven Ton im betreffenden Spielfenster gewertet werden. ADR 0004:14 und `spec.md:88,183` verlangen diese Voraussetzungen für jedes neue Fenster. Prüfung vor beide Wertungspfade ziehen und die aktuelle Tonfreigabe auch mit Eingabetipps melden.

2. **Hoch – Wiederholte Zeitänderungen ohne Kennung verändern den Antwortstand.** `private/Game.php:1026–1035`, `private/TimedRound.php:33–39`, `src/songGuessrApi.ts:20`: `return null; // Clients without a change ID submit a fresh edit each time.` Nach einer Korrektur kann die erneute Zustellung einer solchen älteren Änderung den überholten Stand wiederherstellen. Das widerspricht `spec.md:196,224`. Für Zeitänderungen eine gültige `changeId` verlangen und den fehlenden Wert im PHP-Test abdecken.

3. **Mittel – Katalogvertrag zwischen Paketierung und Laufzeit weicht weiterhin ab.** `scripts/package-ispconfig.mjs:39–47`, `private/Catalog.php:55–62,250–255`: JSON `releaseYear: 2014.0` wird in JavaScript zur Zahl `2014` und besteht die Prüfung. PHP erhält einen Float und verwirft den Eintrag. Auch ein unpaariges `\uD800` in einem JSON-Titel passiert `JSON.parse`, während PHP den gesamten Katalog ablehnt. `spec.md:154,404` fordert einen gemeinsamen überprüfbaren Vertrag. Dieselben Grenzfälle in beiden Prüfwegen verwenden und die Annahmeregeln angleichen.

4. **Mittel – Browserprüfung des YouTube-Vertrags umgeht die PHP-Auslieferung.** `tests/e2e/youtube-link.spec.ts:22–30`: `if (reveal) reveal.youtubeUrl = watch;` setzt den erwarteten Link im Test selbst ein. Ein Fehler zwischen Katalog und Auflösung bliebe unentdeckt. `spec.md:242,331,404` und Ticket 33:13 verlangen die Prüfung vom PHP-Katalog bis zur Browseranzeige. Einen Testkatalog mit den Linkvarianten laden und die unveränderte API-Antwort prüfen.

5. **Mittel – HTTP-Doppelklick läuft über denselben seriellen Worker.** `tests/e2e/round-transactions.spec.ts:88–89`: `Promise.all([winner.action(correct), winner.action(correct)])` verwendet zweimal dieselbe Serveradresse. Im dokumentierten Aufbau mit zwei PHP-Entwicklungsservern verarbeitet ein Prozess beide Anfragen nacheinander. `spec.md:243,248` fordert echte Parallelität. Die Wiederholungen über beide Listener derselben Person verteilen. Der separate PHP-Paralleltest bleibt aussagekräftig.

6. **Niedrig – Katalogtest prüft den falschen Meldungskanal.** `tests/php/catalog.php:274–276` bezeichnet `$error->getMessage()` als Spielermeldung. Gemäß `private/GameError.php:6–13` enthält sie zusätzlich den Betreiberhinweis; die öffentliche Meldung steht in `playerMessage`. Für die in `spec.md:160,238` geforderte Trennung beide Ausgaben gezielt prüfen.

### Ermessensfragen – mögliche Fowler-Smells

| Nr. | Fundstelle | Smell, Beleg und gezielte Abhilfe |
|---|---|---|
| 1 | `private/Game.php:146–162,234–257` | **Divergent Change:** `PlayerWindows::inRoom(...)` und die Planung des Countdowns erweitern dieselbe Transaktionsmethode um Datenaufbereitung und Spielregeln. Das Laden der Plätze in eine eigene Methode innerhalb der Raumsperre ziehen (`spec.md:406`). |
| 2 | `public/api/status.php:8–10`, `private/Game.php:54–64`, `tests/php/songguessrGameEngineIntegration.php:212–213` | **Data Clumps:** `compact('windowId', 'windowVersion', 'audioEnabled', 'audioSequence')` wird mehrfach auseinander- und zusammengesetzt. Die Fenstermeldung mit ihren Standardwerten einmal einlesen. |
| 3 | `private/Game.php:502`, `src/songGuessrApi.ts:18` | **Speculative Generality:** `array_key_exists('earlyFinishTarget', $payload)` erlaubt das Weglassen des bestätigten Ziels, obwohl die neue Clientaktion es verlangt. Das Ziel verbindlich prüfen, damit eine veraltete Entscheidung nicht anders ausgeführt wird. |
| 4 | `private/Game.php:510–513,808–813` | **Duplicated Code:** `foreach ($players as &$player) { self::resetConsent(...) }` wiederholt die vorhandene Funktion `resetAllConsent`. Diese direkt verwenden. |
| 5 | `src/App.tsx:769–771,859,998` | **Repeated Switches:** `room.phase === 'countdown' && !open && !expired` berücksichtigt den lokalen Fristablauf separat. Bei ausstehendem Status kann die Bedienleiste bereits erscheinen, während der mobile Platz dafür fehlt. Die wirksame Anzeigephase einmal für Überschrift, Felder und Bedienleiste bestimmen (`spec.md:408`). |
| 6 | `src/App.tsx:549–550`, `src/songGuessrClient.ts:228–229` | **Duplicated Code:** `room.serverTime < room.round.earlyFinishAt` samt Zielprüfung steht zweimal im Client. Die Verfügbarkeit aus einer gemeinsamen Funktion ableiten. |
| 7 | `src/App.tsx:756–759,873–878` | **Duplicated Code:** `find(option => option.id === …)?.label` löst den persönlichen Tipp zweimal auf, mit unterschiedlicher Behandlung leerer Texte. Eine gemeinsame Darstellung je Kategorie verwenden. |
| 8 | `tests/php/timedSelection.php:4`, `tests/php/earlyFinish.php:97,132,161` | **Mysterious Name:** `gameTestChoiceCountdown(..., $input, 15)` bereitet auch reine Eingaberunden vor. `gameTestCountdownWithRules` beschreibt die tatsächliche Aufgabe. |
| 9 | `tests/e2e/catalog-lock.spec.ts:16,38–44`, `tests/e2e/clip-replacement.spec.ts:73–84` | **Duplicated Code:** `mkdtemp(join(tmpdir(), 'songguessr-catalog-'))` einschließlich Browserzuordnung und Aufräumen ist doppelt implementiert. Gemeinsame Katalog-Testhilfe verwenden. |
| 10 | `tests/e2e/multiplayer.spec.ts:511–514,643–648,883–886` | **Duplicated Code:** `new Promise<Route>(resolve => { hold = resolve; })` steht dreimal im selben Testmodul. An beiden Einzelstellen das vorhandene `holdNext` verwenden. |
| 11 | `src/songGuessrPlayback.test.ts:141–144,551–555,832–836` | **Duplicated Code:** `['2014', '2015', '2016', '2017'].map(...)` samt Regeln und Frist wird dreimal aufgebaut. Eine gemeinsame Testhilfe für die Jahresauswahl verwenden. |

### Bearbeitung der dokumentierten Abweichungen

| Nr. | Commit | Korrektur | Prüfung |
|---|---|---|---|
| 1 | `aad26c8` | `Game.php` und `SongGuessrClient` verlangen auch für Eingabetipps aktiven Ton und einen bestätigten Clip im aktuellen Fenster. | **P:** Negativfälle im Countdown und aktives implizites Fenster nach 120 Sekunden (Spec 5). |
| 2 | `aad26c8` | Zeitrundenänderungen erfordern eine gültige `changeId`. | **P:** Treffer → Löschung → fehlende Kennung und doppelte Zustellung. **Z:** stabile Kennung bei Wiederholung. **B:** erneute Zustellung der aufgezeichneten verspäteten Anfrage (Spec 16). |
| 3 | `7e229f6` | `Catalog.php` und Paketierung verwenden dieselben Annahmeregeln. `2014.0` wird zu `2014` normalisiert. | **K, H:** `tests/catalog-values.json` liefert beiden Prüfungen ganzzahlige Dezimalwerte, Bruchzahlen, Zeichenketten, gepaarte und einzelne Surrogate sowie ungültigen Text. |
| 4 | `b7833a6` | `youtube-link.spec.ts` liest die Links aus einem echten Testkatalog über unveränderte PHP-Antworten. | **B:** Alle sieben Fälle aus Spec 15 sowie die Prüfungen mit Katalog- und Clip-Testdaten bestanden. |
| 5 | `aad26c8` | `round-transactions` sendet die Anfragen derselben Gewinnersitzung über beide PHP-Listener. | **B:** Beide Tests in `round-transactions` bestanden. |
| 6 | `ef34a15` | `tests/php/catalog.php` prüft `playerMessage`, Betreiberhinweis und Protokolleintrag getrennt. | **K:** Katalogprüfung bestanden. |

### Bearbeitung der Ermessensfragen

| Nr. | Commit | Umsetzung | Prüfung |
|---|---|---|---|
| 1 | `73508cc` | `Game.php` lädt die Plätze, verarbeitet fällige Ereignisse und plant den Countdown in getrennten Methoden unter der Raumsperre. | **P:** Prüfungen der Spielaktionen und Statusabfragen bestanden. |
| 2 | `8cdd542` | `Game::status` erhält von `status.php` und den PHP-Workern jeweils eine Meldung mit den zulässigen Feldern. `PlayerWindows` setzt die Standardwerte. | **P:** Statusabfragen dürfen keine Spielaktionen auslösen. |
| 3 | `9461faa` | `Game.php` verlangt das bestätigte Ziel. Die Aufrufer übermitteln gültige Ziele. | **P:** `earlyFinish` prüft die Ablehnung fehlender und überholter Ziele. |
| 4 | `9461faa` | Bei der Rückkehr in die Lobby verwendet `Game.php` die vorhandene Funktion `resetAllConsent`. | **P:** `earlyFinish`. |
| 5 | `68f8762` | `App.tsx` verwendet `displayPhase` für Überschrift, Felder und Bedienleiste. | **B:** Nach einem Verbindungsabbruch im Countdown waren Timer und Fußleiste bei Fristablauf in der mobilen Ansicht unverdeckt. |
| 6 | `68f8762` | App und Client verwenden gemeinsam `earlyFinishDecision` aus `protocol.ts`. | **B:** Der einzige verbliebene Gast kann die Partie beenden. **P:** Das Ziel wird erneut geprüft. |
| 7 | `d3abe12` | `App.tsx` verwendet `answerLabel` für den letzten gespeicherten Wert und die persönliche Auflösung. | **B:** „Pure year“ und unterbrochene Korrektur. |
| 8 | `9461faa` | Die PHP-Tests verwenden `gameTestCountdownWithRules` für beide Spielweisen. | **P:** Prüfungen für beide Spielweisen bestanden. |
| 9 | `b7833a6` | `tests/e2e/catalog-fixture.ts` übernimmt Browserzuordnung und Aufräumen für die drei Katalogtests. | **B:** `catalog-lock`, `clip-replacement` und `youtube-link` verwenden die gemeinsame Testhilfe. |
| 10 | `8cdd542` | `multiplayer.spec.ts` verwendet an beiden Stellen das vorhandene `holdNext`. | **B:** Verzögerte Statusabfragen und konkurrierende Zustellungen in `multiplayer.spec.ts`. |
| 11 | `bb104b0` | `songGuessrPlayback.test.ts` baut die Jahresauswahl mit der gemeinsamen Testhilfe `yearSelection` auf. | **Z:** Alle 62 Wiedergabetests bestanden am Zwischenstand `37ce3fc`. |

## Spec

**Historischer Stand vor den Korrekturen:** 16 Befunde – **15 funktionale Abweichungen und ein unvollständiger Abnahmenachweis.** Am schwersten wiegt die automatische Wiederholung eines frühen Tipps: Sie kann einen inzwischen korrekt gespeicherten Antwortstand desselben Platzes überschreiben und dadurch den Rundensieger verändern.

Geprüft wurde der vollständige Diff von `1b45b9d` bis `a05a8ee` einschließlich aller 55 geänderten Dateien, der Commitliste, Tickets 01–36, Glossar, ADRs und Abnahmebericht.

### (c) Fehlerhaft umgesetzte Regeln

| Nr. | Schwere | Befund und Nachweis |
|---|---|---|
| 1 | **Hoch** | **Früher Tipp überschreibt neueren Treffer eines anderen Fensters.** Z. 179: „soweit sie noch aktuell sind.“ `src/songGuessrClient.ts:294–298,344–345`, `private/TimedRound.php:33–44`: Tab A erhält eine verzögerte Countdown-Ablehnung. Tab B speichert inzwischen richtig. Solange A diesen Stand noch nicht abgefragt hat, sendet es den alten Tipp erneut; PHP akzeptiert ihn als neue Änderung. Wiederholung unter der Raumsperre an einen weiterhin leeren Antwortstand binden. Regression: Variante von `src/songGuessrPlayback.test.ts:936` mit zurückgehaltenem Status von A. |
| 2 | **Hoch** | **Verlorene Änderung erscheint als gesichert.** AK-28, Z. 304: „Eine unbestätigte Änderung sieht bis zur Klärung nicht wie eine gesicherte aus.“ `src/songGuessrClient.ts:500–513`, `private/Game.php:752–757`: Bei A → B → A geht die letzte Übermittlung verloren. Ein neuer Poll bestätigt den ersten A-Stand vor dessen direkter Antwort. Der Wertevergleich löscht den offenen Entwurf, obwohl B noch unterwegs ist. Bestätigungen eindeutig der Änderung zuordnen. Regression: Zustellreihenfolge in `src/songGuessrPlayback.test.ts:803–822` umkehren. |
| 3 | **Hoch** | **Frühe Eingaben gehen bei Unterbrechung verloren.** Z. 179: „Hört ein Fenster ihn zu früh, bleibt die Eingabe erhalten.“ `src/songGuessrClient.ts:292–298,314–326,330–345`: Geht die frühe Ablehnungsantwort verloren, erfolgt keine automatische Wiederholung. Ist beim geplanten Wiederholungszeitpunkt der Ton suspendiert, verwirft `finally` sogar den Zeitrundenentwurf. Aktuelle frühe Eingaben bis zur bestätigten Annahme, Überholung oder Schließung behalten und nach Wiederherstellung erneut prüfen. |
| 4 | **Hoch** | **Korrigierter Eingabetipp wird während einer ausstehenden Antwort verschluckt.** Z. 203: „Es gibt keine Antwortfrist und keine zusätzliche Wartezeit zwischen Versuchen.“ `src/App.tsx:783–788`, `src/songGuessrClient.ts:270–286`, `src/songGuessrApi.ts:116–118`: PHP hat 2013 bereits als falsch bewertet; die Antwort hängt. Ben korrigiert auf 2014 und drückt erneut. Der zweite Versuch wird bis zu acht Sekunden ignoriert. Geänderte Tipps sofort zulassen und nur identische Doppelklicks unterdrücken. |
| 5 | **Hoch** | **Eingaberunden erlauben Siege ohne spielbereites Fenster.** Z. 183: „Neue Spielfenster müssen selbst Ton und aktuellen Stand haben, bevor sie raten dürfen.“ `private/Game.php:463–476`, `src/songGuessrClient.ts:288–290`: Die Fensterprüfung gilt ausschließlich für Zeitrunden. Ein neuer Tab ohne Ton oder Clip kann über die Spielaktion einen Eingaberundensieg erhalten. Prüfung auf beide Spielweisen ausdehnen, aktuellen Ton mitsenden und die Negativfälle aus `tests/php/timedMixed.php:115–118` für Eingaberunden wiederholen. |
| 6 | **Hoch** | **Verlorene Clipmeldung erzeugt dauerhafte falsche Unterzahl.** Z. 210: „Sobald zwei wieder spielbereit sind, entfällt das Sonderrecht.“ `src/songGuessrClient.ts:455–457,628–629,654,719–724`, `private/PlayerWindows.php:187–199`: Beim Wiedereinstieg in eine Eingaberunde erreicht `clipLoaded` PHP nicht. Nach erfolgreichem Status läuft der Clip lokal wieder, die Meldung wird weder wiederholt noch ihr Fehler angezeigt. Nach 60 Sekunden kann der andere Spieler die Partie beenden. Meldungen in jeder aktiven Clipphase wiederholen; verlorenen ersten POST nach Reload prüfen. |
| 7 | **Hoch** | **Verspätete Dekodierung startet eine bereits gelöste Eingaberunde.** Z. 180: „Eine verspätete Dekodierung darf keine beendete Wiedergabe starten.“ `src/songGuessrClient.ts:613–631,693–703`: Ein zurückkehrendes Fenster erhält zunächst `playing`. Lena löst während der Dekodierung. Bei noch ausstehender Ergebnisantwort startet der Client Ton und Tippfelder vor der Clipbestätigung. Die Sperre für frischen Zustand auch beim erstmaligen Wiedereinstieg in Eingaberunden anwenden. Regression ohne vorherige Audio-Suspendierung ergänzen. |
| 8 | **Hoch** | **Erste Zeitrundenänderung nach Countdown-Reload kann verloren gehen.** Z. 189: „Änderungen zählen ab dem Startzeitpunkt einschließlich“. `src/songGuessrClient.ts:614–631,637–668`, `private/Game.php:463–468`: Während des Countdowns wird die Quelle bereits bei ausstehender Clipmeldung geplant. Zum ersten Ton öffnen die Felder; erreicht die Änderung PHP vor `clipLoaded`, folgt `window_not_ready`. Nach der Bestätigung fehlt die Wiederholung. Den Fall aus `tests/e2e/multiplayer.spec.ts:651` mit verzögerter Clipmeldung prüfen und Annahme beziehungsweise Wiederholung koordinieren. |
| 9 | **Mittel** | **Die Uhr verwendet eine nachweislich überholte Schätzung.** Z. 178: „Er verwendet die beste verfügbare plausible Schätzung“. `src/songGuessrClock.ts:15–24`, `src/songGuessrClient.ts:599–608`: Bei relativen Messungen `(Serverzeit, Versand, Empfang) = (0, 0, 1200)` und `(2500, 1200, 2500)` liefert die Uhr bei 2500 weiterhin 1900 ms. Das liegt 600 ms vor der bereits bestätigten Serverzeit. Musik und Felder können entsprechend zu spät schließen. Schätzung durch die bestätigte Serverzeit einschließlich seither verstrichener Zeit begrenzen. |
| 10 | **Mittel** | **Der Starttimer beginnt bei einem Ausfall verspätet.** Z. 111: „Fällige automatische Übergänge wirken zum vorgesehenen Zeitpunkt.“ `private/Game.php:171–173,194–198,231–232`: Carla ist unbereit, letzter Kontakt bei Sekunde 0. Lena und Ben bestätigen bei 8. Carla fällt bei 10 heraus, der nächste Abruf kommt bei 14. Die Frist endet bei 29 statt 25. Auch in der Lobby die Fensterabläufe zeitlich nachziehen. |
| 11 | **Mittel** | **Eine zurückkehrende Vertretung kann die fällige Hostübergabe verhindern.** Z. 122: „Nach 25 Sekunden ohne Kontakt zum aktuellen Host übernimmt die erste verbundene Person in Sitzreihenfolge.“ `private/Game.php:201–212,791–805`: Ben vertritt die abwesende Gründerin, Carla bleibt online. Bens erster Abruf nach 25,001 Sekunden erreicht PHP vor Carlas nächstem Abruf. Sein Kontakt wird vor der Wahl aktualisiert, er behält die Leitung. Die fällige Übernahme vor dem neuen Kontakt auswerten, anschließend die Gründerregel anwenden. |

### (a) Fehlende oder teilweise erfüllte Anforderungen

| Nr. | Schwere | Befund und Nachweis |
|---|---|---|
| 12 | **Mittel** | **Persönliche Auflösung fehlt in Eingaberunden.** Z. 205: „Bei der Auflösung sieht nur die betreffende Person ihren Tipp und die passende Rückmeldung“. `private/Game.php:472–476,752–768`, `src/App.tsx:865–868`: Selbst der Sieger erhält keinen gespeicherten eigenen Tipp und kein persönliches „Richtig“. Eigene letzte Versuche und Rückmeldung für die Auflösung festhalten; nach Reload prüfen. |
| 13 | **Mittel** | **Identifizierende MP3-Sortierfelder bleiben zulässig.** Z. 155: „eingebettete Titel-, Künstler- und Coverdaten, auch in WAV- und MP3-Metadaten.“ `private/ClipInspector.php:125–137,194–207`: Die standardisierten ID3v2.4-Felder `TSOT` (Titelsortierung) und `TSOP` (Interpretensortierung) werden mit „Nachtbus“ beziehungsweise „Neonhafen“ akzeptiert. Beide Felder in die Katalogprüfung und die bestehenden ID3-Testfälle aufnehmen. |
| 14 | **Niedrig** | **Paketierung und Laufzeit akzeptieren unterschiedliche Clipnamen.** Z. 154: „Paketierung und Laufzeit akzeptieren dieselbe JSON-Liste als Katalog.“ `scripts/package-ispconfig.mjs:62–65`, `private/ClipInspector.php:13–15,43–52`: Eine gültige PCM-WAV-Datei mit neutralem Namen ohne Erweiterung akzeptiert PHP ausdrücklich (`tests/php/catalog.php:186–187`), die Paketierung lehnt sie ab. Gemeinsamen Dateinamenvertrag prüfen. |
| 15 | **Niedrig – Abnahmenachweis** | **AK-45 wird im Browser nur teilweise geprüft.** Z. 331: „Alle unterstützten gültigen Varianten werden danach einheitlich anklickbar.“ `tests/e2e/youtube-link.spec.ts:22–30` ergänzt die bereits normalisierte Watch-URL künstlich in der Statusantwort. Die Übernahme aus dem PHP-Katalog bis zur Anzeige bleibt ungeprüft. Die fünf Varianten und einen ungültigen Link über einen echten temporären Katalog durchspielen. |

### (b) Zusätzliches Verhalten

**16 · Mittel – Nicht angeforderter Kompatibilitätspfad ohne Änderungskennung.** Z. 196: „Keine zweite Wertung, kein Wiederherstellen eines überholten Stands“. `private/Game.php:1026–1035` und `private/TimedRound.php:33–44` behandeln Zeitrundenänderungen ohne `changeId` ausdrücklich als jeweils neue Änderung. Der akzeptierte API-Aufbau ist auch in `tests/php/timedSelection.php:88–89` zu sehen. Nach Treffer und anschließender Löschung stellt eine erneute Zustellung des ursprünglichen Aufrufs den Treffer wieder her. Änderungskennung für Zeitrunden verbindlich machen und diese Reihenfolge prüfen. Der reguläre Browser erzeugt bereits Kennungen.

Weitere eigenständige Funktionserweiterungen außerhalb des Auftrags wurden bei der Prüfung nicht festgestellt.

### Prüfgrenzen

Reine statische Prüfung; keine Dateien verändert und keine Tests ausgeführt. Der Git-Status blieb sauber. Die dokumentierte lokale Paketabnahme aus Ticket 36 wurde als Nachweis gelesen. **Ticket 37/AK-48, echte ISPConfig-Domain und physische Geräte blieben bis zur ausdrücklichen externen Freigabe offen** und sind in der Befundzahl nicht enthalten.

### Bearbeitung der Spec-Befunde

| Nr. | Commits | Korrektur | Prüfung |
|---|---|---|---|
| 1 | `9a1804c`, `37ce3fc` | `Game.php`, API und Client binden die Wiederholung nach dem Countdown unter der Raumsperre an Revision 0. Es darf noch keine Antwort oder Löschung vorliegen. | **P:** `timedTransactions`. **Z:** verzögerte Ablehnung bei zurückgehaltener Statusabfrage. |
| 2 | `8cdd542`, `9a1804c`, `37ce3fc` | `status.php`, `Game.php`, `TimedRound`, API und Client prüfen gezielt die ausstehende Änderung, ohne Kennungen zurückzugeben. | **P:** Bestätigung nur der abgefragten Änderung. **Z:** beide Zustellfolgen für A → B → A, erste Statusabfrage in `playing` und Speichern desselben Werts in einem anderen Tab. **B:** verlorene und bestätigte erneute Auswahl. |
| 3 | `bb104b0` | Der Client behält aktuelle frühe Eingaben, aktualisiert den Tonstatus und wiederholt den Versuch mit derselben Änderungskennung. | **Z:** Verlorene Ablehnung und unterbrochener Ton in beiden Spielweisen, Abbruch und Fristablauf. |
| 4 | `0aea0f5` | `App.tsx` und Client geben das Absenden nach einer Änderung des Entwurfs sofort wieder frei. | **Z:** identische Doppelklicks unterdrückt. **B:** Die Korrektur gewinnt bei zurückgehaltener Antwort auf den vorherigen falschen Tipp. |
| 5 | `aad26c8` | `Game.php` und `SongGuessrClient` prüfen aktiven Ton und bestätigten Clip im aktuellen Fenster auch in Eingaberunden. | **P:** Negativfälle im Countdown und aktives implizites Fenster nach 120 Sekunden. |
| 6 | `58554ab` | Der Client zeigt Fehler bei der Clipmeldung an und wiederholt die Meldung in allen aktiven Clipphasen. | **Z, B:** Erster POST nach dem Neuladen geht verloren; nach 60 Sekunden entsteht kein irrtümliches Recht zum Beenden. |
| 7 | `58554ab` | Der Client prüft in beiden Spielweisen nach der Dekodierung im laufenden Spiel und nach der Tonfreigabe den aktuellen Stand. | **Z:** Lösung während der ersten Dekodierung und Wiedergabeposition bei 8,5 Sekunden nach Bestätigung. **B:** Wiederverbindung und Wiedereinstieg. |
| 8 | `bb104b0`, `37ce3fc` | Nach `window_not_ready` wiederholt der Client die Änderung nach der Clipbestätigung. `Game.php` berücksichtigt dabei, ob der ursprünglich bearbeitete Antwortstand noch gilt. | **B:** Neuladen mit zurückgehaltener Clipmeldung bzw. Statusabfrage, Wiedereinstieg bei 8,5 Sekunden. **P, Z:** gemeinsamer Antwortstand während der verzögerten Bestätigung korrigiert. |
| 9 | `773c89a` | `songGuessrClock` verwendet die bestätigte Serverzeit zuzüglich der seither verstrichenen Zeit als Untergrenze für die Schätzung aus dem Mittelpunkt der schnellsten Messung. | **Z:** Abweichung von 1900 zu 2500 ms reproduziert; Uhr- und Wiedergabetests bestanden. |
| 10 | `73508cc` | `Game.php` berücksichtigt den Ausfall eines Fensters in der Lobby zum fälligen Zeitpunkt. | **P:** `lobbyTimer` – Ausfall nach 10 Sekunden, erster Abruf bei Sekunde 14, Fristende bei Sekunde 25. |
| 11 | `73508cc` | `Game.php` wertet die fällige Hostübergabe vor dem neuen Kontakt aus und wendet anschließend die Gründerregel an. | **P:** Integrationstest mit Bens Rückkehr nach 25,001 Sekunden, Carla als Host und Rückgabe an die Gründerin. |
| 12 | `d3abe12` | `Game.php`, `TimedRound.php` und App halten den letzten persönlichen Versuch für die Auflösung fest. Ein Fehlversuch ändert die öffentliche Revision nicht. | **P:** Countdown. **B:** Neuladen im Szenario „Pure year“. |
| 13 | `ef34a15` | `ClipInspector` weist `TSOT` und `TSOP` zurück. | **K:** ID3v2.4-Felder, Betreiberprotokoll und zulässige Encoderangabe. |
| 14 | `7e229f6` | `scripts/package-ispconfig.mjs` und die Archivprüfung akzeptieren die von PHP zugelassenen neutralen lokalen Dateinamen. | **H:** echte Demo-WAV-Datei ohne Erweiterung. **K:** MIME-Typ der Datei und ungültige Pfade. |
| 15 | `b7833a6` | `youtube-link.spec.ts` verwendet fünf gültige Eingabevarianten, einen ungültigen Link und einen Eintrag ohne Video im Testkatalog. | **B:** Unveränderte PHP-Antworten beider Spieler, kein Link vor der Auflösung, bewusst ausgelöste Navigation lokal ohne Referrer abgefangen. |
| 16 | `aad26c8`, `dfe5a33` | `Game.php`, `TimedRound.php`, API und Aufrufer verlangen für Zeitrunden eine `changeId`. | **P:** Treffer → Löschung → fehlende Kennung und doppelte Zustellung. **Z:** stabile Kennung bei Wiederholung. **B:** tatsächliches Format der Kennung geprüft und die aufgezeichnete verspätete Anfrage unverändert erneut gesendet. |

## Finale QA

Die Prüfvermerke beziehen sich auf die jeweiligen Korrekturstände und Wiederholungsläufe. Der optionale Symlink-Fall wurde unter Windows übersprungen, weil sich der Link nicht anlegen ließ. Die [lokale Paketabnahme von `0f8aeb6`](abnahme.md) dokumentiert die endgültigen Testzahlen nach dem Merge. [Ticket 37](issues/37-ispconfig-domainabnahme.md) bleibt bis zur Freigabe des konkreten ISPConfig-Ziels und zur Bereitstellung realer Mobilgeräte blockiert.

## Bilanz vor den Korrekturen

**Standards: 17 Befunde** (6 dokumentierte Abweichungen und 11 Ermessenshinweise). **Schwerwiegendster Befund:** die fehlende serverseitige Prüfung der Fensterbereitschaft in Eingaberunden. · **Spec: 16 Befunde** (15 funktionale Abweichungen und ein unvollständiger Abnahmenachweis). **Schwerwiegendster Befund:** Die automatische Wiederholung eines frühen Tipps konnte einen neueren Treffer desselben Platzes überschreiben und den Rundensieger verändern.
