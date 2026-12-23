# 43: Tippfehler bei Songtitel und Interpret tolerieren

**What to build:** Die serverseitige Prüfung erkennt kleine Rechtschreibfehler in Freitextantworten für Songtitel und Interpret. Groß- und Kleinschreibung bleibt wie bisher ohne Einfluss auf die Wertung.

**Blocked by:** Keine.

**Status:** resolved

**Bezug:** [Spielregeln](../spec.md), Abschnitt 7, und [Antwortprüfung im Musikkatalog](../../../private/Catalog.php). Die vorhandene Normalisierung und gültige Aliase bleiben erhalten.

- [x] Großschreibung und eindeutige kleine Tippfehler werden erkannt, beispielsweise `NACHTBUS` und `Nachtbuss` für „Nachtbus“ sowie `NEONHAFEN` und `Neonhfen` für „Neonhafen“. Bestehende Aliase zählen weiterhin.
- [x] Deutlich falsche oder mehrdeutige Antworten werden nicht durch die Toleranz zu Treffern. Tests decken ähnliche Titel und Interpreten sowie kurze Namen ab.
- [x] Für Freitext gilt dieselbe Prüfung in Eingabe- und Zeitrunden. Das Erscheinungsjahr muss weiterhin exakt stimmen und A/B/C/D wird weiterhin anhand der gewählten Options-ID geprüft.

## Comments

23.12.2026: Integriert mit Merge `2d3d327`, Review-Korrekturen mit Merge `b65bee6`. Die [finale lokale Feedback-Abnahme](../abnahme.md#finale-feedback-abnahme) ist bestanden. Die Prüfungen decken eindeutige Tippfehler, kurze Namen, Aliase und Mehrdeutigkeit ab. Die Freitextprüfung gilt in Eingabe- und Zeitrunden.
