# 11: Starttimer korrekt abbrechen und neu beginnen

**What to build:** Die Gruppe erkennt, warum der Starttimer abgebrochen wurde und wer erneut bestätigen muss. Ein vorübergehend fehlender Gast behält seinen Platz und kann später einsteigen.

**Blocked by:** 04 (Spielweise und Antwortzeit in der Lobby anzeigen), 10 (Automatischer Lobby-Start)

**Status:** ready-for-agent

**Priorität:** P0 · **Parallelgruppe:** 4

**Abnahme:** AK-04, AK-06 · **Bezug:** Q1, Q2, Q10, Q11, Q24, Q32, Reviewbefund 2

**TDD:** Vor Ablauf des Timers Widerruf, Regeländerung, Beitritt, Neuladen und Rückkehr einzeln prüfen. Mit zwei und drei Personen testen, was bei einem Ausfall geschieht. Zusätzlich die Reload-Regression aus AK-05 drei Sekunden vor Ablauf wiederholen.

- [ ] Ein angenommener Widerruf annulliert die alte Frist auch bei gleichzeitigem Statusabruf. Eine Änderung der Regeln oder Antwortzeit erfordert neue Zusagen aller; aktiver Ton darf aktiv bleiben.
- [ ] Neue, zurückgekehrte oder neu geladene Personen müssen bereit sein. Bei erneuter Erfüllung aller Voraussetzungen beginnen volle 15 Sekunden.
- [ ] Bleiben bei einem Ausfall mindestens zwei Anwesende bereit und niemand online unbereit, läuft die bestehende Frist weiter. Andernfalls stoppt sie.
- [ ] Carla behält ihren reservierten Offline-Platz auch bei einem Start zu zweit. Sie erhält bei späterer Rückkehr keine Punkte für verpasste Runden.
- [ ] Alle sehen den Grund für den Abbruch. Eine inzwischen ungültige Frist kann keine zweite Partie starten.
