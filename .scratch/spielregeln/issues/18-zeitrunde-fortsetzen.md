# 18: Zeitrunde nach Reload oder Tabwechsel fortsetzen

**What to build:** Nach einer Unterbrechung spielen alle eigenen Fenster mit demselben gesicherten Antwortstand weiter. Jede Person hört die aktuelle Stelle der Schleife und erhält nur die verbleibende Antwortzeit.

**Blocked by:** 02 (Gelösten Clip nach Verbindungsabbruch ruhig halten), 12 (Countdown nur mit zwei spielbereiten Plätzen), 14 (Antwortstand bei Funklöchern sichern)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 4

**Abnahme:** AK-23, AK-25 · **Bezug:** Q11, Q21, Q30, Q38, Q42, ADR 0003 und 0004

**TDD:** Die bisherigen Tests für Wiedereinstieg und unterbrochene Audioausgabe um eine 15-Sekunden-Zeitrunde und zwei Seiten desselben Browserprofils erweitern. Änderungen aus beiden Fenstern in unterschiedlicher Reihenfolge annehmen lassen.

- [x] Nach 8,5 Sekunden mit vier Sekunden Cliplänge liegt die Abspielposition bei 0,5 Sekunden und die Restzeit bei 6,5 Sekunden. Bei einem exakten Vielfachen ist der Versatz null.
- [x] Nach Neuladen bleiben Platz, Punktestand, Optionen und letzter gesicherter Antwortstand erhalten. Bei bereits beendeter Runde erscheint direkt die Auflösung.
- [x] Ein neuer Tab ohne Ton hält das erste Fenster während der laufenden Runde nicht auf. Erst nach eigener Tonfreigabe und aktuellem bestätigtem Stand kann er mitraten.
- [x] Für beide Fenster zählt die letzte rechtzeitig angenommene Änderung. Beim nächsten Vorladen müssen alle verbundenen Fenster des Platzes wieder bereit sein.

## Comments

23.12.2026: Wiedereinstieg mit gemeinsamem Antwortstand und verbleibender Antwortzeit integriert (Merge `67870b0`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
