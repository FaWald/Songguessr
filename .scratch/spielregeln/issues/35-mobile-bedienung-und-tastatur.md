# 35: Bedienbarkeit beider Spielweisen prüfen

**What to build:** Auf Desktop und Smartphone kann jede Person die Partie mit Tastatur oder Touch vollständig spielen. Auch bei eingeblendeter Bildschirmtastatur bleiben die für die jeweilige Runde benötigten Informationen und Aktionen erreichbar.

**Blocked by:** 19 („Nachtbus“ mit persönlicher Auflösung)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 6

**Abnahme:** AK-46 · **Bezug:** Q9, Q13, Q15, Q23, Q42

**TDD:** Beide Spielweisen in Playwright mit Tastatur und verkleinertem sichtbarem Bereich abdecken. Die bestehende Prüfung der Tippabgabe auf Eingaberunden begrenzen. Ergänzend bei der Geräteabnahme die echte Bildschirmtastatur verwenden.

- [x] Alle spielrelevanten Texte sind deutsch. Auswahlkacheln haben ausreichenden Kontrast, Eingaben eindeutige Beschriftungen und alle Bedienelemente sichtbaren Fokus.
- [x] Starttimer, Countdown und Antwortzeit sind unterscheidbar. Überschrift, aktive Felder und mobile Bedienleiste zeigen dieselbe Spielphase.
- [x] Bei eigener Eingabe bleiben das aktive Feld und „Tipp abgeben“ erreichbar. In der Zeitrunde bleiben Restzeit und Speicherstatus sichtbar, auch bei nur einem Feld.
- [x] Erfolg, Fehler und Verbindungsprobleme sind mit Text und Symbolen verständlich. Blockierten Ton kann die Person erneut aktivieren; die lokale Lautstärke beeinflusst keine anderen Personen.
- [x] Browsermessungen mit kleinem Sichtbereich und die Prüfung auf einem physischen Mobilgerät werden getrennt dokumentiert.

## Comments

23.12.2026: Bedienung beider Spielweisen integriert (Merge `ccb240d`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden: Tastaturtests in Chromium, emulierte Touchbedienung und simulierte Sichtbereiche. Physische Geräte waren nicht Teil des lokalen Laufs. Die gesonderte Prüfung mit echter Bildschirmtastatur und hörbarer Ausgabe steht im Prüfplan von [Ticket 37](37-ispconfig-domainabnahme.md).
