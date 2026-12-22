# 09: Bereitschaft nach Reload und in mehreren Tabs

**What to build:** Die persönliche Zusage zu den Regeln gilt für den gesamten Platz. Eine Person erscheint erst bereit, wenn sie zugestimmt hat und der Ton in allen verbundenen Spielfenstern freigegeben ist.

**Blocked by:** 05 (Plätze und Spielfenster unterscheiden)

**Status:** ready-for-agent

**Priorität:** P0 · **Parallelgruppe:** 2

**Abnahme:** AK-05, AK-09 · **Bezug:** Q2, Q24, Q38, Q40, Q41, ADR 0004, Reviewbefund 6

**TDD:** Den reproduzierten Fehler mit Ben nachstellen: Ton testen, bereit werden, Lobby neu laden, Ton blockieren. In Vitest und Playwright die bisherigen Testtonprüfungen um zwei Seiten desselben Browserprofils erweitern.

- [ ] „Ton testen & bereit“ erfordert eine erfolgreiche Tonfreigabe mit Testton. Bei blockierter Ausgabe sind Hinweis und „Ton aktivieren“ erreichbar.
- [ ] Ben behält beim Neuladen seinen Platz, benötigt in der Lobby aber wieder Ton und persönliche Zusage. Ein dekodierter Clip allein bewirkt keine Spielbereitschaft.
- [ ] Ein verbundener Hintergrund-Tab mit blockiertem Ton verhindert die Bereitschaft. Nach zehn Sekunden ohne Kontakt entfällt er aus der Prüfung; bei Rückkehr zählt er wieder.
- [ ] „Nicht mehr bereit“ gilt weiterhin nach Schließen des auslösenden Fensters. Eine neue Zusage ist erforderlich.
- [ ] Die Lobby aller Personen zeigt denselben Zustand. Eine alte Meldung des ersetzten Fensters stellt die Bereitschaft nicht wieder her.
