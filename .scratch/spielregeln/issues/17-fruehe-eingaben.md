# 17: Frühe Eingaben erhalten

**What to build:** Wer den Clip durch eine ungenaue Zeitmessung etwas zu früh hört, kann mit dem ersten Ton tippen. Ein Vorteil bei der Wertung vor dem offiziellen Start ist ausgeschlossen.

**Blocked by:** 07 (Auch bei langsamer Verbindung planen), 13 (Erste vollständige Zeitrunde mit reiner Auswahl)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 3

**Abnahme:** AK-22 · **Bezug:** Q6, Q31, ADR 0003

**TDD:** Mit Vitest einen lokalen Audiostart 200 ms vor der angekündigten Serverzeit simulieren. Über die PHP-Integration die Annahmegrenze verifizieren. Den bisherigen Schutz gegen vorzeitige Wertung beibehalten.

- [x] Eine beim ersten Ton gemachte Eingabe bleibt im Fenster erhalten. Der Server nimmt vor dem offiziellen Start weder einen Treffer noch einen wertbaren Antwortstand an.
- [x] Bei zu früher Übermittlung sendet das Fenster ab dem offiziellen Start nur die weiterhin gültige Eingabe für dieselbe offene Runde erneut.
- [x] Eine inzwischen geänderte, gelöschte oder überholte Eingabe erzeugt keinen zusätzlichen Tipp. Bei Rundenwechsel wird nichts nachgesendet.
- [x] Die Wertung verwendet die tatsächliche Annahmezeit. Die erneute Übermittlung verursacht keine doppelte Gutschrift.

## Comments

23.12.2026: Erneute Übermittlung noch aktueller früher Eingaben ab Rundenstart integriert (Merge `e858a28`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
