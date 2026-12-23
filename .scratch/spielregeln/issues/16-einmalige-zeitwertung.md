# 16: Zeitwertung unter Konkurrenz absichern

**What to build:** Auch bei gleichzeitigen Änderungen, wiederholten Aufrufen und konkurrierenden Statusabrufen sehen alle denselben Gewinner, genau eine Gutschrift und höchstens einen Rundenwechsel.

**Blocked by:** 08 (Auflösung fünf Sekunden sichern), 14 (Antwortstand bei Funklöchern sichern), 15 (Mischformate und durchgehende Richtigkeit)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 4

**Abnahme:** AK-33, AK-34 · **Bezug:** Q14, Q20, Q21, ADR 0003

**TDD:** Zwei unabhängige PHP-Prozesse mit derselben Testdatenbank und mindestens zwei Browserkontexte nutzen. Die Annahmereihenfolge bei gleichem Serverzeitstempel in zwei Durchläufen umkehren. Bei Fristablauf zwei Statusabrufe und eine verspätete Änderung konkurrieren lassen.

- [x] Bei gleichem Trefferzeitpunkt gewinnt die zuerst angenommene Person. Bis zum Ende bleibt die Führung privat; auch ein deutlich späterer erster Abruf liefert dieselbe Wertung.
- [x] Die Prüfung der offenen Runde, das Ergebnis, der Punktestand und das Rundenende werden unter der bestehenden Raumsperre in einer Transaktion festgehalten.
- [x] Die erneute Zustellung einer bereits angenommenen Änderung kann weder einen älteren Stand wiederherstellen noch den Trefferzeitpunkt verändern.
- [x] Gleichzeitiges Weiterschalten nach der Mindestanzeige bewirkt höchstens einen Folgeschritt. Alte Tipps aus der vorigen Runde oder Partie ändern weder Phase, Optionen und Startzeit noch Punkte.
- [x] Nach Neuladen sehen beide Personen denselben dauerhaft gespeicherten Abschluss, auch im Fall einer Runde ohne Treffer.

## Comments

23.12.2026: Einmalige Wertung bei parallelen und wiederholten Anfragen abgesichert (Merge `82b8d31`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
