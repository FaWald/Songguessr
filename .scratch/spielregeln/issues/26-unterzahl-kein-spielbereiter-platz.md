# 26: Ausweg bei null Spielbereiten

**What to build:** Auch wenn auf allen Geräten der einzige Ersatzclip ausfällt, kann der anwesende Host nach 60 Sekunden durchgehender Unterzahl das Warten freiwillig beenden.

**Blocked by:** 23 (Ersatzclip nur bei fortbestehendem Fehler), 25 (Freiwilliges Ende bei einer spielbereiten Person)

**Status:** ready-for-agent

**Priorität:** P1 · **Parallelgruppe:** 5

**Abnahme:** AK-18 · **Bezug:** Q34, Q35, Q39

**TDD:** Mit null spielbereiten Plätzen drei Varianten prüfen: noch keine Runde abgeschlossen, eine abgeschlossene Runde ohne Treffer und eine abgeschlossene Runde mit Punkten. Den Ausfall des Ersatzclips in den Browsern nachvollziehen.

- [ ] Ein zweiter Austausch bleibt ausgeschlossen. Vor Ablauf der 60 Sekunden durchgehender Unterzahl gibt es keine vorzeitige Abschlussaktion.
- [ ] Bei null Spielbereiten entscheidet ausschließlich der anwesende Host zwischen Weiterwarten und wertungsfreiem Abbruch des offenen Durchgangs. Der Server prüft den aktuellen Zustand erneut.
- [ ] Ohne abgeschlossene Runde öffnet sich die Lobby mit zurückgesetzter Bereitschaft. Es beginnt keine automatische Wiederholung des fehlgeschlagenen Starts.
- [ ] Ab einer abgeschlossenen Runde erscheint das Finale mit dem erhaltenen Punktestand, auch bei 0:0.
- [ ] Sobald wieder eine Person spielbereit ist, gilt deren Entscheidungsrecht. Zwei Spielbereite heben das Sonderrecht auf.
