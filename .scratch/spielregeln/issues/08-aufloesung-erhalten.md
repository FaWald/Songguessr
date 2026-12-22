# 08: Auflösung fünf Sekunden sichern

**What to build:** Jede Gruppe erhält nach der Runde Zeit zum Lesen. Wer den Wechsel verpasst, kann die letzte Auflösung auch bei der nächsten Runde nachlesen.

**Blocked by:** 01 (Testpartie reproduzierbar machen)

**Status:** ready-for-agent

**Priorität:** P0 · **Parallelgruppe:** 2

**Abnahme:** AK-37 · **Bezug:** Q5, Q16, ADR 0001, Reviewbefund 1

**TDD:** Den beobachteten Wechsel nach 124 ms nachstellen. Eine Person erhält während der Auflösung keine Statusantwort. Bisherige PHP- und Browserprüfungen für sofortiges Weiterschalten auf die neue Mindestdauer umstellen.

- [ ] Ab Bereitstellung der Auflösung sehen alle den Sieger oder „Kein Treffer“, Songtitel, Interpret, Jahr, vergebene Punkte und Zwischenstand.
- [ ] Bei 124 ms und 4,999 Sekunden bleiben Hostaktion und Weiterschalten gesperrt. Ab fünf Sekunden kann ausschließlich der Host zur nächsten Runde oder zum Finale wechseln.
- [ ] Der Ablauf der Mindestdauer löst keinen automatischen Wechsel aus. Eine einzelne ausbleibende Bestätigung hält die Gruppe nicht auf.
- [ ] Das letzte Ergebnis bleibt getrennt vom aktuellen Rundenzustand abrufbar. Die neue Lösung bleibt verborgen, der alte Clip bleibt gestoppt, der Punktestand unverändert.
