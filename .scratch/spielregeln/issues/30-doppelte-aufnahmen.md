# 30: Doppelte Songs aussortieren

**What to build:** Der Betreiber sieht, wie viele verschiedene Aufnahmen für eine Partie tatsächlich verfügbar sind. Die Gruppe hört keine Aufnahme zweimal, auch wenn sie mehrfach oder mit verschiedenen Ausschnitten im Katalog steht.

**Blocked by:** 29 (Eindeutige Auswahlmöglichkeiten)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 2

**Abnahme:** AK-41 · **Bezug:** Q8, Q36

**TDD:** Einen Testkatalog mit doppelter Datei, mehrfacher Aufnahmekennung, mehreren Ausschnitten und einer Liveaufnahme mit identischen Angaben prüfen. Eine abweichende Aufnahme desselben Titels als Gegenbeispiel aufnehmen.

- [x] Derselbe Clip, dieselbe Aufnahme und mehrere Ausschnitte mit gemeinsamer Aufnahmezuordnung erhöhen die Anzahl verfügbarer Songs höchstens einmal.
- [x] Auch bei verschiedenen Dateien und Kennungen zählt die gleiche bereinigte Kombination aus Titel, Interpret und Jahr nur einmal. Die Textvereinheitlichung ist mit der Optionsprüfung konsistent.
- [x] Unterschiedliche Aufnahmen mit abweichendem Interpreten oder Jahr bleiben zulässig. Die Anleitung erklärt die Zuordnung mehrerer Ausschnitte zur selben Aufnahme.
- [x] Die Startprüfung zählt nur die unterschiedlichen spielbaren Songs. Im PHP-Partiedurchlauf wiederholt sich keine dieser Aufnahmen, auch bei Verwendung eines Ersatzclips.

## Comments

23.12.2026: Doppelte Aufnahmen bei der Katalogprüfung und Songauswahl ausgeschlossen (Merge `ae1f14f`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
