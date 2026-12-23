# 32: Katalogmangel ohne Startschleife melden

**What to build:** Mit mindestens zehn geeigneten unterschiedlichen Songs startet die Gruppe regulär. Bei einem Mangel bleibt sie in der Lobby und kann nach einer Korrektur gezielt erneut starten.

**Blocked by:** 10 (Automatischer Lobby-Start), 30 (Doppelte Songs aussortieren), 31 (Katalogformat und Audiodateien prüfen)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 4

**Abnahme:** AK-40 · **Bezug:** Q8, Q33, Q36

**TDD:** Einen Katalog mit 40 Songs, davon zwei mit identifizierenden Metadaten und einer ohne vier passende Optionen, über Katalogprüfung, PHP und Browser starten. Danach neun spielbare Songs, wiederholte Statusanfragen und die Korrektur auf zehn prüfen.

- [x] Bei 37 geeigneten Songs beginnt die Partie. Die Auswahl berücksichtigt die aktuell wirksamen Kategorien und enthält keine ungeeigneten Aufnahmen.
- [x] Bei neun geeigneten Songs bleibt der Raum in der Lobby. Alle sehen die Zahl geeigneter bzw. fehlender Songs und den Handlungsbedarf. Lediglich der Betreiber erhält konkrete Ablehnungsgründe und Dateiangaben.
- [x] Ein abgelaufener Starttimer und weitere Statusabrufe können keine wiederkehrende Startschleife auslösen.
- [x] Nur eine Regeländerung oder eine bewusste erneute Prüfung durch den Host darf die Sperre lösen. Ein fortbestehender Mangel bleibt sichtbar.
- [x] Nach erfolgreicher Korrektur auf zehn Songs müssen alle erneut bestätigen. Anschließend läuft genau ein vollständiger Starttimer.

## Comments

23.12.2026: Startsperre und erneute Katalogprüfung bei zu wenigen spielbaren Songs integriert (Merge `93f755a`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
