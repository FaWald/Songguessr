# 36: Lokale ISPConfig-Paketabnahme

**What to build:** Der Betreiber erhält ein vollständig lokal geprüftes Installationspaket mit nachvollziehbarer Anleitung. Zwei Personen können das ausgepackte Ergebnis auf einer frischen Testumgebung ohne externe Musikdienste spielen.

**Blocked by:** 16 (Zeitwertung unter Konkurrenz absichern), 17 (Frühe Eingaben erhalten), 26 (Ausweg bei null Spielbereiten), 32 (Katalogmangel ohne Startschleife melden), 33 (YouTube-Link in der Auflösung vereinheitlichen), 34 (Raumtrennung und Bereinigung für die neuen Daten), 35 (Bedienbarkeit beider Spielweisen prüfen)

**Status:** ready-for-agent

**Priorität:** P2 · **Parallelgruppe:** 9

**Abnahme:** AK-47 · **Bezug:** Lokale Gesamtabnahme nach Integration aller vorangehenden Tickets

**TDD:** Die Paketprüfung zuerst als reproduzierbaren Ablauf mit leerer Testdatenbank, Schemaimport, ausgepacktem Archiv und echten Browsern festhalten. Fehlende Bestandteile oder unpassende Formate müssen dabei auffallen. Die bestehende Browserprüfung für die Produktionsrichtlinie beibehalten.

- [ ] Vitest, strikte TypeScript-Prüfung, PHP-Katalog- und Integrationstests, Produktionserstellung, Paketierung und Playwright laufen mit dokumentierten Voraussetzungen. Paralleltests nutzen unabhängige PHP-Prozesse und dieselbe entbehrliche Testdatenbank.
- [ ] Das importierbare Schema funktioniert mit MariaDB oder MySQL, InnoDB und utf8mb4. Die Laufzeit verwendet PHP ab 8.3 mit PDO MySQL, mbstring und Sitzungsunterstützung. Der Webserver benötigt weder Node.js noch dauerhafte Zusatzdienste oder spezielle Rewrite-Regeln.
- [ ] Das Archiv trennt statisches Frontend und öffentliche PHP-Endpunkte von privaten PHP-Bestandteilen, Beispielkonfiguration, Katalogen und Clips. Schema und Anleitung sind enthalten. Echte Zugangsdaten fehlen.
- [ ] Der gekennzeichnete Demokatalog enthält mindestens zwölf eigene unterscheidbare Melodien mit fiktiven Daten. Alle mitgelieferten Clips passen zum Katalog. Zwei Browser spielen beide Rundenarten mit ausschließlich lokalen Medien.
- [ ] Die Anleitung umfasst lokale Start- und Prüfbefehle, ISPConfig, PHP-FPM, HTTPS, Datenbankrechte, Upload, private Leserechte und ein Beispiel für einen eigenen oder lizenzierten Clip einschließlich Metadatenprüfung.
- [ ] Der Bericht dokumentiert Versionen, Befehle, Testergebnisse einschließlich ausgelassener Fälle, Build, Paketinhalt und offene Prüfungen. Echte Domain und physische Geräte werden gesondert ausgewiesen. Dieses Ticket endet lokal.
