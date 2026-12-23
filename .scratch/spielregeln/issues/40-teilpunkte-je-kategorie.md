# 40: Teilpunkte für richtige Kategorien vergeben

**What to build:** Eine Person erhält auch dann Punkte für richtige Antworten zu Songtitel, Interpret oder Erscheinungsjahr, wenn ihr Tipp insgesamt nur teilweise richtig ist.

**Blocked by:** Entscheidung zur genauen Punktevergabe und zu Eingaberunden.

**Status:** needs-info

**Bezug:** [Spielregeln](../spec.md), Abschnitt 7, und [ADR 0003](../../../docs/adr/0003-antwortstand-und-wertung-in-zeitrunden.md): Bisher erhält nur die Person mit dem frühesten vollständigen Treffer Punkte. Teiltreffer sollen jetzt ebenfalls zählen.

**Offene Entscheidungen:** Gibt es einen Punkt je richtige Kategorie für alle Personen, auch wenn jemand einen vollständigen Treffer erzielt? Bleibt der früheste vollständige Treffer für einen Rundensieg relevant? Sollen Teilpunkte auch in reinen Eingaberunden gelten und, falls ja, welcher Versuch zählt bei mehreren Abgaben?

- [ ] Bei zwei aktiven Kategorien gibt eine richtige Antwort Teilpunkte; bei drei aktiven Kategorien werden eine oder zwei richtige Antworten gemäß der vereinbarten Regel gewertet.
- [ ] Falsche, fehlende und ausgeschaltete Antworten geben für ihre Kategorie keine Punkte. Tests decken auch vollständige Treffer und Tipps ohne richtige Antwort ab.
- [ ] Der Server vergibt die Punkte pro Runde genau einmal. Auflösung, Zwischenstand und Finale stimmen überein; vor der Auflösung gibt es keine Hinweise auf einzelne richtige Kategorien.
