# 28: Revanche mit geschütztem Rückblick

**What to build:** Die Gruppe beginnt eine neue Partie im selben Raum. Ben kann ein verpasstes Finale in der Revanche-Lobby nachlesen. Erst jetzt beigetretene Personen erhalten keine früheren Lösungen.

**Blocked by:** 10 (Automatischer Lobby-Start), 21 (Gastplatz sicher freigeben), 27 (Finale und Rangliste)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 7

**Abnahme:** AK-39 · **Bezug:** Q5, Q16, Q37, ADR 0001, Reviewbefund 1

**TDD:** Die bestehende Browserprüfung für Revanche mit zwei Personen erweitern: Ben verpasst das Finale, Carla tritt danach neu bei. Zusätzlich einen Platz mit demselben Spitznamen neu besetzen. Den zurückgesetzten Zustand über Bereitschaft und Starttimer prüfen.

- [x] Die Revanche behält Code, Raum, vorhandene Plätze und Regeln. Punkte, Zusagen und aktive Rundendaten beginnen wieder bei null bzw. leer.
- [x] Frühere Teilnehmer sehen die vorherige Rangliste und die letzte Auflösung. Neu Beigetretene oder Ersatzpersonen erhalten beides auch bei gleichem Namen nicht.
- [x] Ein unterbrochener Lobby-Timer lässt den Rückblick bestehen. Erst mit dem tatsächlichen Beginn der neuen Partie entfällt der Zugriff.
- [x] Die neue Partie verwendet einen frischen Songvorrat. Alte Tipp- und Ergebnisnachrichten verändern die neue Partie nicht.

## Comments

23.12.2026: Revanche mit geschütztem Rückblick für bisherige Teilnehmer integriert (Merge `ab594d1`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
