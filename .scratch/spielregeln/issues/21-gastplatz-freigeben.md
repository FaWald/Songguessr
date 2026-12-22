# 21: Gastplatz sicher freigeben

**What to build:** In der Lobby kann der Host nach Bestätigung einen Offline-Gastplatz für eine andere Person freigeben. Eine zwischenzeitlich zurückgekehrte Person behält ihren Platz.

**Blocked by:** 20 (Raumgründer und Host trennen)

**Status:** ready-for-agent

**Priorität:** P1 · **Parallelgruppe:** 3

**Abnahme:** AK-07 · **Bezug:** Q17, Q25, ADR 0002, Reviewbefund 4

**TDD:** Die Browserprüfung für einen offline gewordenen Gast und die PHP-Prüfung eines vollständig belegten Raums um Bestätigung, Abbruch und eine Rückkehr zwischen Dialog und Ausführung erweitern.

- [ ] Erst nach zehn Sekunden ohne Kontakt aller Fenster des Gasts darf der Host die Freigabe in der Lobby oder Revanche-Lobby bestätigen.
- [ ] Abbruch lässt den Platz erhalten. Vor der tatsächlichen Freigabe prüft der Server Rolle, Phase, aktuelle Anwesenheit und Gründerzuordnung erneut.
- [ ] Bei Rückkehr des Gasts, einer Aktion durch andere Personen, geschütztem Gründerplatz oder laufender Partie bleibt die Zuordnung erhalten.
- [ ] Die erfolgreiche Freigabe gibt Platz und Namen frei. Eine Ersatzperson tritt per Einladung mit eigener Identität ohne übernommene Punkte, Zusagen oder alte Ergebnisse bei.
