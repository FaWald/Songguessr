# 39: A/B/C/D nur einmal je Kategorie wählen

**What to build:** Wie bei Kahoot ist die erste angenommene A/B/C/D-Auswahl verbindlich. Pro Platz und Runde kann jede aktive A/B/C/D-Kategorie einmal beantwortet werden.

**Blocked by:** 14 (Antwortstand und Fristende), erledigt.

**Status:** resolved

**Bezug:** [ADR 0003](../../../docs/adr/0003-antwortstand-und-wertung-in-zeitrunden.md) erlaubt bisher Änderungen bis zur Frist. Die Auswahl wird auf Wunsch der Mitspielenden verbindlich, damit nach dem ersten Tipp kein Wechsel zu einer anderen Option möglich ist. Bei Umsetzung ADR und Spielregeln entsprechend aktualisieren.

- [x] Nach der ersten Auswahl per Klick, Touch oder Tastatur kann die Person in diesem Feld keine andere Option wählen oder die Auswahl zurücknehmen. Die gewählte Option und der Speicherstatus bleiben sichtbar, ohne die Lösung zu verraten.
- [x] Der Server akzeptiert für jede Auswahlkategorie nur die erste gültige Wahl des Platzes. Konkurrierende Anfragen aus mehreren Spielfenstern, Wiederholungen und Wiedereinstieg können die bestätigte Wahl nicht ändern.
- [x] Weitere A/B/C/D-Kategorien können ebenfalls je einmal beantwortet werden. Freitext in Mischformaten bleibt bis zum Fristende änderbar, und die Zeitrunde wird weiterhin erst bei Fristende gewertet.
- [x] In jeder neuen Runde sind die Optionen wieder frei wählbar. Reine Eingaberunden behalten ihre wiederholbaren Versuche.

## Comments

23.12.2026: Integriert mit Merge `39af36f`, Review-Korrekturen mit Merge `b65bee6`. Die [finale lokale Feedback-Abnahme](../abnahme.md#finale-feedback-abnahme) ist bestanden. Die bestätigte Wahl bleibt über Spielfenster und beim Wiedereinstieg verbindlich. Eine verworfene Zweitwahl ändert weder Trefferzeitpunkt noch Wertung.
