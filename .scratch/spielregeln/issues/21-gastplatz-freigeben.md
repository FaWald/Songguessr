# 21: Gastplatz sicher freigeben

**What to build:** In der Lobby kann der Host nach Bestätigung einen Offline-Gastplatz für eine andere Person freigeben. Eine zwischenzeitlich zurückgekehrte Person behält ihren Platz.

**Blocked by:** 20 (Raumgründer und Host trennen)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 3

**Abnahme:** AK-07 · **Bezug:** Q17, Q25, ADR 0002, Reviewbefund 4

**TDD:** Die Browserprüfung für einen offline gewordenen Gast und die PHP-Prüfung eines vollständig belegten Raums um Bestätigung, Abbruch und eine Rückkehr zwischen Dialog und Ausführung erweitern.

- [x] Erst nach zehn Sekunden ohne Kontakt aller Fenster des Gasts darf der Host die Freigabe in der Lobby oder Revanche-Lobby bestätigen.
- [x] Abbruch lässt den Platz erhalten. Vor der tatsächlichen Freigabe prüft der Server Rolle, Phase, aktuelle Anwesenheit und Gründerzuordnung erneut.
- [x] Bei Rückkehr des Gasts, einer Aktion durch andere Personen, geschütztem Gründerplatz oder laufender Partie bleibt die Zuordnung erhalten.
- [x] Die erfolgreiche Freigabe gibt Platz und Namen frei. Eine Ersatzperson tritt per Einladung mit eigener Identität ohne übernommene Punkte, Zusagen oder alte Ergebnisse bei.

## Comments

23.12.2026: Bestätigung und erneute Anwesenheitsprüfung vor Freigabe eines Gastplatzes integriert (Merge `e992441`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
