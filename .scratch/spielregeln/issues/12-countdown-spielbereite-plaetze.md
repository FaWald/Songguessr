# 12: Countdown nur mit zwei spielbereiten Plätzen

**What to build:** Beim Vorladen zählt jeder Platz genau einmal. Die Gruppe startet gemeinsam, sobald mindestens zwei Plätze und alle anwesenden Spielfenster bereit sind. Der angekündigte Start bleibt auch bei einem späten Ausfall gültig.

**Blocked by:** 01 (Testpartie reproduzierbar machen), 09 (Bereitschaft nach Reload und in mehreren Tabs)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 3

**Abnahme:** AK-10, AK-16 · **Bezug:** Q3, Q26, Q38, Q40, Q42, Q43, ADR 0004

**TDD:** Die alte Erwartung eines Countdowns mit nur einem Online-Platz ersetzen. Den positiven Offline-Fall mit drei Plätzen prüfen. In zwei Tabs desselben Platzes Erfolg und Fehler in wechselnder Reihenfolge melden.

- [x] Für den aktuellen Clip zählen pro Platz sämtliche verbundenen Fenster mit freigegebenem Ton und erfolgreichem Laden. Der letzte Rückmelder kann kein anderes Fenster überstimmen.
- [x] Der fehlerhafte Tab verhindert die Spielbereitschaft dieses Platzes bis zur Behebung oder bis er entfällt. Ein erfolgreicher Tab desselben Platzes verhindert den Austausch wegen des fehlerhaften Tabs.
- [x] Zwei Fenster derselben Person genügen nie für den Countdown. Bei mindestens zwei spielbereiten Plätzen und abgeschlossenen Meldungen aller Anwesenden wird genau ein Start mit mindestens drei Sekunden Vorlauf angekündigt.
- [x] Fällt Ben eine Sekunde davor oder während der Musik aus, darf Lena die Runde gewinnen. Vor dem nächsten Countdown sind erneut zwei spielbereite Plätze erforderlich.
- [x] Alte Ladeergebnisse und nachträglich geöffnete Fenster verschieben den angekündigten Start nicht. Nach Bens Rückkehr ist ein weiterer gemeinsamer Start möglich.

## Comments

23.12.2026: Prüfung auf mindestens zwei spielbereite Plätze vor dem Countdown integriert (Merge `2bcab52`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
