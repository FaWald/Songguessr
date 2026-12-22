# 02: Gelösten Clip nach Verbindungsabbruch ruhig halten

**What to build:** Nach Tonunterbrechung, Neuladen oder Verbindungsabbruch hört die zurückkehrende Person nur eine noch laufende Runde. Eine bereits beendete Runde zeigt direkt die Auflösung.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

**Priorität:** P0 · **Parallelgruppe:** 1

**Abnahme:** AK-24 · **Bezug:** Q42, Reviewbefund 5

**TDD:** Den reproduzierten Fehler zuerst mit Vitest und zwei Browserprofilen festhalten: Ben verliert Verbindung und Ton, Lena löst die Eingaberunde, Ben aktiviert den Ton bei noch ausstehender frischer Statusantwort. Die bestehende Prüfung für eine verspätete Dekodierung erweitern.

- [ ] Während der Unterbrechung erscheint ein Hinweis. Die Benutzeraktion darf Ton freigeben; bis zum bestätigten Rundenstand bleiben Clip und Tippfelder gesperrt.
- [ ] Bei bestätigter Auflösung entsteht keine zweite Tonquelle. Eine alte Statusantwort oder ein verspätet dekodierter Clip kann die Wiedergabe nicht wieder starten.
- [ ] Auch nach einem weiteren Neuladen werden weder der beendete Clip abgerufen noch Punkte erneut vergeben.
- [ ] Bei bestätigter laufender Runde bleiben Platz und Punkte erhalten. Die Schleife setzt an der seit dem Start verstrichenen Zeit modulo Cliplänge ein.
