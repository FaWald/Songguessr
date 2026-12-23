# 07: Auch bei langsamer Verbindung planen

**What to build:** Ein Browser mit langsamer Verbindung nutzt die angekündigte Startzeit und die beste verfügbare plausible Zeitschätzung. Bei verspätetem Einstieg beginnt der Clip an der aktuellen Stelle der Schleife.

**Blocked by:** None (can start immediately)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 1

**Abnahme:** AK-21 · **Bezug:** Q6, Reviewbefund 7

**TDD:** Die bisherigen Uhr- und Wiedergabetests ändern, die bei ausschließlich 1.200 ms langen Antworten eine leere Schätzung und das Warten auf die nächste Spielmeldung erwarten. Das Verhalten zusätzlich in einem verzögerten Browser prüfen.

- [x] Bei bekannter Startzeit und geladenem Clip wird auch mit ausschließlich langsamen plausiblen Messungen eine Wiedergabe geplant.
- [x] Ungültige Messwerte bleiben ausgeschlossen. Die Schätzung nutzt die Anfragelaufzeit und eine monotone lokale Uhr.
- [x] Liegt der Start bereits zurück, stimmt der Versatz auch nach mehreren vollständigen Schleifen.
- [x] Eine spätere genauere Messung erzeugt keine weitere Tonquelle und setzt die laufende Schleife nicht zurück.

## Comments

23.12.2026: Audiostart und Position in der Schleife bei langsamer Verbindung abgesichert (Merge `9add088`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
