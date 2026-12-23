# 13: Erste vollständige Zeitrunde mit reiner Auswahl

**What to build:** In einer Partie mit ausschließlich A/B/C/D-Auswahl läuft eine vollständige Zeitrunde vom ersten Ton bis zur automatischen Wertung. Alle können ihre Auswahl bis zum Ende ändern. Die gemeinsame Antwortzeit gilt auch bei sofort ausgefüllten Feldern.

**Blocked by:** 01 (Testpartie reproduzierbar machen), 04 (Spielweise und Antwortzeit in der Lobby anzeigen)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 2

**Abnahme:** AK-29 · **Bezug:** Q9, Q12, Q13, Q14, Q15, Q22, Q23, ADR 0003

**TDD:** Mit einer einzelnen Jahresauswahl in zwei Browsern beginnen: alle vier Optionen durchklicken, den richtigen Stand löschen, beide Personen früh fertig werden lassen und eine Runde ohne Antworten prüfen. Die bisherige Sofortmeldung bei Auswahl entfällt.

- [x] Der Server legt den gemeinsamen Ablauf mit dem Rundenstart und der wirksamen Dauer fest. 10, 15, 20, 30, 45 und 60 Sekunden werden geprüft.
- [x] Jede Auswahl, Änderung und Abwahl aktualisiert den persönlichen Stand. Die Oberfläche zeigt die Restzeit. Es gibt keine vorzeitige Abgabe und bis zum Ablauf keinen Hinweis auf Richtigkeit oder Führung.
- [x] Die Musik läuft bis zur Frist, auch bei vollständig ausgefüllten Feldern. Beim Ablauf stoppen Ton und Bearbeitung unabhängig von einer ausstehenden Statusantwort.
- [x] Der letzte rechtzeitig angenommene Stand zählt automatisch. Wer am Ende am längsten durchgehend richtig liegt, erhält als einzige Person einen Punkt je aktiver Kategorie. Ohne Treffer folgt die Auflösung ohne Sieger und Punkte.
- [x] Gelöschte Pflichtfelder ergeben privat „Unvollständig“, falsche Antworten „Falsch“. Die Ergebnisanzeige unterstützt eine Runde ohne Sieger.

## Comments

23.12.2026: Zeitrunde mit reiner Auswahl und automatischer Wertung bei Fristende integriert (Merge `f2241c9`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
