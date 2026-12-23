# 15: Mischformate und durchgehende Richtigkeit

**What to build:** Sobald eine Kategorie A/B/C/D verwendet, gilt die gemeinsame Antwortzeit für den gesamten Tipp einschließlich Freitext. Entscheidend ist, seit wann die am Ende richtige Kombination ununterbrochen richtig war.

**Blocked by:** 03 (Eingaberunden und Sofortgewinn absichern), 13 (Erste vollständige Zeitrunde mit reiner Auswahl)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 3

**Abnahme:** AK-27 · **Bezug:** Q9, Q12, Q13, Q14, Q20, ADR 0003

**TDD:** In PHP und Browsern die bisherige Annahme eines sofortigen Siegs im Mischformat durch die Zeitwertung ersetzen. Aus dem bisherigen gemischten Langzeittest bleibt der Sofortgewinn als reine Eingaberunde in Ticket 03 erhalten.

- [x] Die Zeitwertung erfasst sämtliche Mischformate. Auswahl und Texte können bis zum Ende geändert oder gelöscht werden. Jede Änderung berücksichtigt alle aktiven Kategorien derselben Runde.
- [x] Ben liegt ab Sekunde 3 richtig, wechselt bei 7 auf falsch und bei 12 zurück. Lena bleibt ab 9 richtig. Lena gewinnt allein mit Trefferzeitpunkt 9.
- [x] Ein Wechsel auf einen zulässigen Alias oder eine gleichwertige Schreibweise bei 7 erhält Bens Zeitpunkt 3. In dieser Variante gewinnt Ben.
- [x] Ein falscher oder unvollständiger Stand hebt den früheren Zeitpunkt auf. Einzelne richtige Felder geben weder Hinweise noch Teilpunkte.
- [x] Vor der Frist bleiben Punkte und Lösung verborgen. Die bisherige private Sofortmeldung und der manuelle Absende-Button gehören nur zur reinen Eingaberunde.

## Comments

23.12.2026: Trefferzeitpunkt für durchgehend richtige Antwortstände in Mischformaten integriert (Merge `e9605f4`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
