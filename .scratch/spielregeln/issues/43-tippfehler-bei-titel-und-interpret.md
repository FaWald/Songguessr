# 43: Tippfehler bei Songtitel und Interpret tolerieren

**What to build:** Die serverseitige Prüfung erkennt kleine Rechtschreibfehler in Freitextantworten für Songtitel und Interpret. Groß- und Kleinschreibung bleibt wie bisher ohne Einfluss auf die Wertung.

**Blocked by:** Keine.

**Status:** ready-for-agent

**Bezug:** [Spielregeln](../spec.md), Abschnitt 7, und [Antwortprüfung im Musikkatalog](../../../private/Catalog.php). Die vorhandene Normalisierung und gültige Aliase bleiben erhalten.

- [ ] Großschreibung und eindeutige kleine Tippfehler werden erkannt, beispielsweise `NACHTBUS` und `Nachtbuss` für „Nachtbus“ sowie `NEONHAFEN` und `Neonhfen` für „Neonhafen“. Bestehende Aliase zählen weiterhin.
- [ ] Deutlich falsche oder mehrdeutige Antworten werden nicht durch die Toleranz zu Treffern. Tests decken ähnliche Titel und Interpreten sowie kurze Namen ab.
- [ ] Für Freitext gilt dieselbe Prüfung in Eingabe- und Zeitrunden. Das Erscheinungsjahr muss weiterhin exakt stimmen und A/B/C/D wird weiterhin anhand der gewählten Options-ID geprüft.
