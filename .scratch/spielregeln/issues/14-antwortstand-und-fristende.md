# 14: Antwortstand bei Funklöchern sichern

**What to build:** Jede Person erkennt in der Zeitrunde, welche Änderung noch aussteht und welcher Antwortstand gesichert ist. Für die Wertung zählt der letzte vor dem Ende angenommene Stand, selbst wenn die Verbindung anschließend ausfällt.

**Blocked by:** 13 (Erste vollständige Zeitrunde mit reiner Auswahl)

**Status:** ready-for-agent

**Priorität:** P0 · **Parallelgruppe:** 3

**Abnahme:** AK-28 · **Bezug:** Q15, Q21, Q23, ADR 0003

**TDD:** Mithilfe kontrollierter Zeit in PHP und Vitest Änderungen bei 14,999, 15,000 und 15,001 Sekunden einer 15-Sekunden-Runde übermitteln. Empfang der Antwort und Annahme der Änderung zeitlich trennen.

- [ ] Nur eine vor dem Ende vom Server angenommene Änderung zählt. Die Browseruhr und eine spät eintreffende Bestätigung beeinflussen das Ergebnis nicht.
- [ ] Der letzte gesicherte Stand ist auch nach Verbindungsverlust zum Fristende gültig. Eine unbestätigte Änderung verdrängt ihn nicht.
- [ ] Die Person erkennt „ausstehend“, „gesichert“ und eine unterbrochene Übermittlung. Abgewiesene Änderungen erscheinen niemals als gesichert.
- [ ] Eine ältere Bestätigung überschreibt keinen neueren Stand. Vor der Auflösung sehen weder die Person noch andere Teilnehmer Hinweise auf Richtigkeit oder Trefferzeitpunkt.
