# 01: Testpartie reproduzierbar machen

**What to build:** Eine Testgruppe kann „Nachtbus“ verlässlich als ersten Song hören und zeitabhängige Spielaktionen unmittelbar vor, auf und nach einer Frist prüfen. Das erspart den bisherigen Wechsel gesunder Clips und schafft reproduzierbare Bedingungen für die neuen Regeln.

**Blocked by:** None (can start immediately)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 1

**Abnahme:** Vorarbeit für AK-03, AK-13, AK-26, AK-28, AK-37. Die vollständigen Abnahmen liegen bei 10, 23, 19, 14 und 08.

**TDD:** Zuerst mit der bestehenden Browserprüfung zeigen, dass die erste Runde ohne Austausch garantiert „Nachtbus“ liefern muss. In der PHP-Integration dieselbe Aktion beidseits eines bekannten Zeitpunkts ausführen. Den bisherigen Spielablauf dabei erhalten.

- [x] Zwei unabhängige Browser erhalten bei wiederholtem Testaufbau dieselbe vorgesehene Aufnahme. Weder 40 Raumversuche noch künstliche Ladefehler sind erforderlich.
- [x] Der Testaufbau steuert Songfolge und Serverzeit ausschließlich in der isolierten Testumgebung. Im ausgelieferten Spiel bleiben Zufallsauswahl und Serveruhr maßgeblich.
- [x] Zeitgrenzen lassen sich ohne pauschales Zurücksetzen des Rundenstarts um 120 Sekunden prüfen. Unabhängige PHP-Prozesse können dieselbe Zeitbasis verwenden.
- [x] Der vollständige Browserdurchlauf hat ein begründetes Zeitbudget für Lobby, zehn Countdowns, Auflösungen und Finale. Die Messung echter Audioereignisse bleibt erhalten.
- [x] Die bisherigen Prüfungen für Schleife, Punktestand, Neuladen und Folgestart bleiben wirksam. Die neue Zeitwertung folgt in eigenen Tickets.

## Comments

23.12.2026: Reproduzierbare Songfolge und Fristprüfungen integriert (Merge `d657ca6`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
