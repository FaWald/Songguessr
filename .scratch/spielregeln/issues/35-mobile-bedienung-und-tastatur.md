# 35: Bedienbarkeit beider Spielweisen prüfen

**What to build:** Auf Desktop und Smartphone kann jede Person die Partie mit Tastatur oder Touch vollständig spielen. Auch bei eingeblendeter Bildschirmtastatur bleiben die für die jeweilige Runde benötigten Informationen und Aktionen erreichbar.

**Blocked by:** 19 („Nachtbus“ mit persönlicher Auflösung)

**Status:** ready-for-agent

**Priorität:** P1 · **Parallelgruppe:** 6

**Abnahme:** AK-46 · **Bezug:** Q9, Q13, Q15, Q23, Q42

**TDD:** Beide Spielweisen in Playwright mit Tastatur und verkleinertem sichtbarem Bereich abdecken. Die bestehende Prüfung der Tippabgabe auf Eingaberunden begrenzen. Ergänzend bei der Geräteabnahme die echte Bildschirmtastatur verwenden.

- [ ] Alle spielrelevanten Texte sind deutsch. Auswahlkacheln haben ausreichenden Kontrast, Eingaben eindeutige Beschriftungen und alle Bedienelemente sichtbaren Fokus.
- [ ] Starttimer, Countdown und Antwortzeit sind unterscheidbar. Überschrift, aktive Felder und mobile Bedienleiste zeigen dieselbe Spielphase.
- [ ] Bei eigener Eingabe bleiben das aktive Feld und „Tipp abgeben“ erreichbar. In der Zeitrunde bleiben Restzeit und Speicherstatus sichtbar, auch bei nur einem Feld.
- [ ] Erfolg, Fehler und Verbindungsprobleme sind mit Text und Symbolen verständlich. Blockierten Ton kann die Person erneut aktivieren; die lokale Lautstärke beeinflusst keine anderen Personen.
- [ ] Browsermessungen mit kleinem Sichtbereich und die Prüfung auf einem physischen Mobilgerät werden getrennt dokumentiert.
