# 39: A/B/C/D nur einmal je Kategorie wählen

**What to build:** Wie bei Kahoot ist die erste angenommene A/B/C/D-Auswahl verbindlich. Pro Platz und Runde kann jede aktive A/B/C/D-Kategorie einmal beantwortet werden.

**Blocked by:** 14 (Antwortstand und Fristende), erledigt.

**Status:** ready-for-agent

**Bezug:** [ADR 0003](../../../docs/adr/0003-antwortstand-und-wertung-in-zeitrunden.md) erlaubt bisher Änderungen bis zur Frist. Die Auswahl wird auf Wunsch der Mitspielenden verbindlich, damit nach dem ersten Tipp kein Wechsel zu einer anderen Option möglich ist. Bei Umsetzung ADR und Spielregeln entsprechend aktualisieren.

- [ ] Nach der ersten Auswahl per Klick, Touch oder Tastatur kann die Person in diesem Feld keine andere Option wählen oder die Auswahl zurücknehmen. Die gewählte Option und der Speicherstatus bleiben sichtbar, ohne die Lösung zu verraten.
- [ ] Der Server akzeptiert für jede Auswahlkategorie nur die erste gültige Wahl des Platzes. Konkurrierende Anfragen aus mehreren Spielfenstern, Wiederholungen und Wiedereinstieg können die bestätigte Wahl nicht ändern.
- [ ] Weitere A/B/C/D-Kategorien können ebenfalls je einmal beantwortet werden. Freitext in Mischformaten bleibt bis zum Fristende änderbar, und die Zeitrunde wird weiterhin erst bei Fristende gewertet.
- [ ] In jeder neuen Runde sind die Optionen wieder frei wählbar. Reine Eingaberunden behalten ihre wiederholbaren Versuche.
