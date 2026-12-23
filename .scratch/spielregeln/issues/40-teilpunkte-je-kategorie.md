# 40: Teilpunkte für richtige Kategorien vergeben

**What to build:** Eine Person erhält auch dann Punkte für richtige Antworten zu Songtitel, Interpret oder Erscheinungsjahr, wenn ihr Tipp insgesamt nur teilweise richtig ist.

**Blocked by:** Keine.

**Status:** resolved

**Bezug:** [Spielregeln – Ergänzung zu Ticket 40](../spec.md#ticket-40-teilpunkte-je-kategorie).

**Verbindliche Arbeitsannahmen für diese Umsetzung:**

- Bei regulärer Auflösung erhält jede Person einen Punkt je richtiger aktiver Kategorie ihres letzten vom Server angenommenen Tipps, auch bei einem vollständigen Treffer einer anderen Person. Der früheste vollständige Treffer entscheidet weiterhin den Rundensieg. Dafür gibt es keinen Bonus.
- Eine Zeitrunde läuft bis zum Ablauf der vollen Antwortzeit. Eine reine Eingaberunde endet mit dem ersten vollständig richtigen, angenommenen Tipp und wertet dann den letzten vom Server angenommenen Tipp jedes Platzes. Frühere Versuche zählen nicht mit.
- Bis zur Auflösung gibt es keine Teilhinweise oder Teilpunkte. Abgebrochene Durchgänge bleiben ungewertet und bereits bestätigte alte Spielstände unverändert.

**Abnahme:**

- [x] Eine oder zwei richtige aktive Kategorien ergeben entsprechend einen oder zwei Punkte, auch wenn eine andere Person vollständig trifft. Falsche, fehlende und ausgeschaltete Antworten geben keine Punkte. Vollständige Treffer bringen je einen Punkt pro aktiver Kategorie ohne Bonus.
- [x] Eine Zeitrunde kann ohne Rundensieger mit Teilpunkten enden. Bei einer regulär aufgelösten Eingaberunde zählt für jede Person nur der zuletzt angenommene Tipp, auch wenn ein früherer Versuch mehr richtige Antworten enthielt.
- [x] Der Server vergibt die Punkte pro regulär aufgelöster Runde genau einmal. Auflösung, Zwischenstand und Finale stimmen überein. Vor der Auflösung gibt es keine Teilhinweise. Ein abgebrochener Durchgang bringt keine Punkte; ein alter bestätigter Spielstand bleibt unverändert.

## Comments

23.12.2026: Integriert mit Merge `47d9e76`, Review-Korrekturen mit Merge `b65bee6`. Die [finale lokale Feedback-Abnahme](../abnahme.md#finale-feedback-abnahme) ist bestanden. In beiden Rundenarten zählt der letzte angenommene Tipp; eine erneute Zustellung eines älteren Eingabetipps ändert ihn nicht. Im lokalen Upgrade-Test blieb die bereits bestätigte alte Wertung erhalten.
