# 25: Freiwilliges Ende bei einer spielbereiten Person

**What to build:** Bleibt nur eine Person spielbereit, darf sie eine laufende Runde noch gewinnen. Nach 60 Sekunden durchgehender Unterzahl kann sie die Partie mit dem bisherigen Punktestand beenden oder weiter warten.

**Blocked by:** 12 (Countdown nur mit zwei spielbereiten Plätzen), 13 (Erste vollständige Zeitrunde mit reiner Auswahl)

**Status:** ready-for-agent

**Priorität:** P1 · **Parallelgruppe:** 4

**Abnahme:** AK-17 · **Bezug:** Q3, Q18, Q27, Q35

**TDD:** In PHP und zwei Browsern eine Unterbrechung sowie einen weiterhin verbundenen Host ohne funktionierenden Ton prüfen. Einen Wiedereinstieg kurz vor der Frist und einen Treffer unmittelbar vor dem freiwilligen Ende nachstellen.

- [ ] Unterzahl bemisst sich an den tatsächlich spielbereiten Plätzen. Eine bereits angekündigte oder laufende Runde bleibt gültig. Eine weitere Runde kann niemand allein starten.
- [ ] Nach 59,999 Sekunden ist das freiwillige Ende noch gesperrt. Ab 60 Sekunden darf die einzige spielbereite Person auch als Gast entscheiden. Der Fristablauf allein beendet nichts.
- [ ] Sobald wieder zwei Personen spielbereit sind, entfällt das Sonderrecht. Bei einem späteren Ausfall läuft eine neue Frist.
- [ ] Ein vorher angenommener Treffer bleibt erhalten. Eine fällige Zeitrunde wird zuerst gewertet. Eine beim freiwilligen Ende offene Eingaberunde entfällt ohne Punkte.
- [ ] Das Finale zeigt auf allen Geräten den bisherigen Stand. Eine doppelte Abschlussaktion verändert ihn nicht.
