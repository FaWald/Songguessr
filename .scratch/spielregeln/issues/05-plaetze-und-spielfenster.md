# 05: Plätze und Spielfenster unterscheiden

**What to build:** Eine Person kann über Link oder Code beitreten und denselben Raum in mehreren Spielfenstern öffnen. Jeder Platz hat genau eine Identität und einen Punktestand, jedes Fenster eine eigene Anwesenheit.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

**Priorität:** P0 · **Parallelgruppe:** 1

**Abnahme:** AK-01 · **Bezug:** Q30, Q38, Q40, ADR 0004

**TDD:** Mit zwei unabhängigen Browserprofilen und zwei Tabs eines Profils beginnen. Die vorhandene Prüfung des vollen Raums um paralleles Beitreten, Schließen eines Fensters und erneutes Öffnen ergänzen.

- [ ] Raumerstellung ohne Konto erzeugt einen eindeutigen zufälligen sechsstelligen Code und einen kopierbaren Link. Der Link füllt den Raumcode vor.
- [ ] Leere, nach Bereinigung zu lange oder bereits vergebene Spitznamen werden abgewiesen. Zulässig sind 1–24 Zeichen; Leerraum und Großschreibung ermöglichen keine Dubletten.
- [ ] Höchstens sechs Plätze sind belegt. Neue Personen kommen nur in der Lobby hinzu. Mehrere Fenster desselben Profils im Raum teilen Platz, Namen und Punkte.
- [ ] Die Anwesenheit jedes Fensters ist für den Raum separat nachvollziehbar. Nach zehn Sekunden ohne Kontakt fällt das Fenster heraus; erst ohne verbundenes Fenster erscheint der Platz offline.
- [ ] Ein einzelnes Neuladen erzeugt keinen zweiten Platz. Importierbares Schema, Spielantworten und Personenanzeige bilden diese Unterscheidung gemeinsam ab.
