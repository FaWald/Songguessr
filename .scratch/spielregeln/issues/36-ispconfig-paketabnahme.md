# 36: Lokale ISPConfig-Paketabnahme

**What to build:** Der Betreiber erhält ein vollständig lokal geprüftes Installationspaket mit nachvollziehbarer Anleitung. Zwei Personen können das ausgepackte Ergebnis auf einer frischen Testumgebung ohne externe Musikdienste spielen.

**Blocked by:** 16 (Zeitwertung unter Konkurrenz absichern), 17 (Frühe Eingaben erhalten), 26 (Ausweg bei null Spielbereiten), 32 (Katalogmangel ohne Startschleife melden), 33 (YouTube-Link in der Auflösung vereinheitlichen), 34 (Raumtrennung und Bereinigung für die neuen Daten), 35 (Bedienbarkeit beider Spielweisen prüfen)

**Status:** resolved

**Priorität:** P2 · **Parallelgruppe:** 9

**Abnahme:** AK-47 · **Bezug:** Lokale Gesamtabnahme nach Integration aller vorangehenden Tickets

**TDD:** Die Paketprüfung zuerst als reproduzierbaren Ablauf mit leerer Testdatenbank, Schemaimport, ausgepacktem Archiv und echten Browsern festhalten. Fehlende Bestandteile oder unpassende Formate müssen dabei auffallen. Die bestehende Browserprüfung für die Produktionsrichtlinie beibehalten.

- [x] Vitest, strikte TypeScript-Prüfung, PHP-Katalog- und Integrationstests, Produktionserstellung, Paketierung und Playwright laufen mit dokumentierten Voraussetzungen. Paralleltests nutzen unabhängige PHP-Prozesse und dieselbe entbehrliche Testdatenbank.
- [x] Das importierbare Schema funktioniert mit MariaDB oder MySQL, InnoDB und utf8mb4. Die Laufzeit verwendet PHP ab 8.3 mit PDO MySQL, mbstring und Sitzungsunterstützung. Der Webserver benötigt weder Node.js noch dauerhafte Zusatzdienste oder spezielle Rewrite-Regeln.
- [x] Das Archiv trennt statisches Frontend und öffentliche PHP-Endpunkte von privaten PHP-Bestandteilen, Beispielkonfiguration, Katalogen und Clips. Schema und Anleitung sind enthalten. Echte Zugangsdaten fehlen.
- [x] Der gekennzeichnete Demokatalog enthält mindestens zwölf eigene unterscheidbare Melodien mit fiktiven Daten. Alle mitgelieferten Clips passen zum Katalog. Zwei Browser spielen beide Rundenarten mit ausschließlich lokalen Medien.
- [x] Die Anleitung umfasst lokale Start- und Prüfbefehle, ISPConfig, PHP-FPM, HTTPS, Datenbankrechte, Upload, private Leserechte und ein Beispiel für einen eigenen oder lizenzierten Clip einschließlich Metadatenprüfung.
- [x] Der Bericht dokumentiert Versionen, Befehle, Testergebnisse einschließlich ausgelassener Fälle, Build, Paketinhalt und offene Prüfungen. Echte Domain und physische Geräte werden gesondert ausgewiesen. Dieses Ticket endet lokal.

## Comments

23.12.2026: Paketabnahme integriert (Merge `a05a8ee`). [AK-47 lokal bestanden](../abnahme.md) am frischen Export nach den Review-Korrekturen (`0f8aeb6`): 82/82 Vitest, 75/75 Playwright, beide PHP-Skripte bestanden; ein optionaler Symlink-Fall unter Windows übersprungen. Die Laufzeit benötigt zusätzlich `intl`.
