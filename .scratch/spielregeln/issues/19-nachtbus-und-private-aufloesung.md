# 19: „Nachtbus“ mit persönlicher Auflösung

**What to build:** Lena und Ben spielen die voreingestellte Mischrunde vollständig in getrennten Browsern. Beide erhalten nach Ablauf dasselbe Rundenergebnis, jeweils nur den eigenen Tipp und die passende persönliche Rückmeldung.

**Blocked by:** 06 (Gemeinsamen Audiostart und Statusabrufe abstimmen), 08 (Auflösung fünf Sekunden sichern), 11 (Starttimer korrekt abbrechen und neu beginnen), 14 (Antwortstand bei Funklöchern sichern), 15 (Mischformate und durchgehende Richtigkeit)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 5

**Abnahme:** AK-26 · **Bezug:** Q5, Q9, Q12–15, Q20, Q21, Q23, ADR 0001 und 0003

**TDD:** Den Browserfall „Nachtbus“ mit echter API und gezielter Songfolge auf die vollständige Zeitrunde umstellen. Die bisherige sofortige Fehlermeldung an Ben und der Musikstopp bei Lenas Eingabe in der zweiten Schleife entfallen.

- [x] Lena erstellt den Raum und Ben tritt per Link bei. Nach Tonfreigabe, Starttimer, Vorladen und Countdown sehen beide vier gleiche Titeloptionen und das Bandfeld. Jahr ist aus.
- [x] Ben wählt „Nachtbus“ mit falscher Band. Bei der Wiederholung nach rund 4,58 Sekunden bleiben beide Felder erhalten. Sichtbar ist nur der eigene Speicherstatus.
- [x] Lena wählt in Sekunde 6 „Nachtbus“ und schreibt „ neonhafen “. Musik und Stand 0:0 bleiben bis zum Fristende bestehen.
- [x] Nach 15 Sekunden stoppen beide Geräte. Die Auflösung zeigt Lena, Nachtbus, Neonhafen, 2014, zwei Punkte und 2:0. Ben sieht „Falsch“, bei rechtzeitiger Korrektur in Sekunde 9 „Richtig, aber zu spät“.
- [x] Eine erst nach Ablauf eintreffende Korrektur und Neuladen verändern das Ergebnis nicht. Nach fünf Sekunden Mindestanzeige ist der nächste gemeinsame Start möglich.

## Comments

23.12.2026: „Nachtbus“ als vollständige Zeitrunde mit persönlicher Rückmeldung abgesichert (Merge `8d87caf`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
