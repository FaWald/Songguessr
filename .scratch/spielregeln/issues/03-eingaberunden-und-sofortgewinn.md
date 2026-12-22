# 03: Eingaberunden und Sofortgewinn absichern

**What to build:** Die Gruppe kann mit ausschließlich eigenen Eingaben ohne Zeitlimit raten. Der erste vollständige Treffer beendet die Runde sofort und bringt genau einen Punkt je aktiver Kategorie.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

**Priorität:** P0 · **Parallelgruppe:** 1

**Abnahme:** AK-30, AK-31, AK-32 · **Bezug:** Q9, Q12, Q14, Q23, ADR 0003

**TDD:** Den PHP-Paralleltest für sofortigen Gewinn mit reinen Eingaben ausführen. Die bisherigen Prüfungen für Jahresrunde, Textvergleich und Tonstopp als Schutz beim späteren Wechsel der Mischformate erhalten. Bereits funktionierende Fälle als Bestandstests festhalten.

- [ ] Zwei falsche Jahresversuche, mehrere Schleifen und 120 Sekunden lassen Musik und Eingabe offen. Nur die betreffende Person sieht „Noch nicht richtig“ und darf sofort erneut tippen.
- [ ] „Tipp abgeben“ sendet alle aktiven Felder zusammen. Frühere Teiltreffer ergeben keine Punkte. Leerraum, Großschreibung und gepflegte Aliase werden korrekt behandelt; das Jahr verlangt exakt vier Ziffern von 0 bis 9.
- [ ] „Nacht Bus“, „Neon Hafen“ und „2014“ bringen gemeinsam drei Punkte. Ein einzelner richtiger Jahreswert bringt in der Jahresrunde einen Punkt.
- [ ] Zwei echte PHP-Prozesse reichen gleichzeitig richtige Tipps ein. Unter der vorhandenen Raumsperre entsteht genau ein Sieg mit einer Gutschrift. Wiederholung, Doppelklick und Neuladen ändern daran nichts.
- [ ] Beide Browser stoppen beim bestätigten Treffer sofort und zeigen dasselbe Ergebnis. Auswahlrunden erhalten ihre eigene Konkurrenzprüfung in Ticket 16.
