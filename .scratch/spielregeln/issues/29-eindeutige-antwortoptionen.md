# 29: Eindeutige Auswahlmöglichkeiten

**What to build:** Jede aktive Auswahlkategorie zeigt allen vier plausible, eindeutig unterscheidbare Antworten. Auch optisch gleichwertige Schreibweisen und Überschneidungen bei Aliasnamen dürfen keine zwei möglichen Lösungen erzeugen.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

**Priorität:** P1 · **Parallelgruppe:** 1

**Abnahme:** AK-42, AK-43 · **Bezug:** Q8, Q29, Reviewbefund 9

**TDD:** Den reproduzierten Fall „Café“ mit zusammengesetztem und getrenntem Akzent in die Katalogtests aufnehmen. Die bestehenden Prüfungen für Aliasüberschneidungen und nahe Jahreswerte erweitern. Zwei Browser vergleichen ihre Optionen.

- [ ] Bei Titel und Interpret werden kanonisch gleiche Unicode-Schreibweisen, Aliase, Großschreibung, Leerraum, Satzzeichen und Zeichenbreite auch zwischen falschen Optionen auf Überschneidungen geprüft.
- [ ] Es gibt je Feld vier verschiedene neutrale Kennungen und genau eine gültige Lösung. Fehlen hinreichend unterschiedliche Optionen, entfällt der Song für diese Konfiguration.
- [ ] Die Kategorien werden unabhängig gemischt. Alle Geräte sehen pro Runde dieselbe Reihenfolge, auch nach einer Schleife oder Rückkehr.
- [ ] Die Jahresauswahl funktioniert auch mit nur einem Katalogjahr. Drei verschiedene Alternativen liegen jeweils höchstens fünf Jahre neben der Lösung und höchstens im laufenden Jahr.
- [ ] Die strengere Prüfung für Auswahlfelder erweitert die zulässigen Freitextantworten nicht. Eine zusätzlich benötigte PHP-Erweiterung muss mit dem Zielhosting vereinbar und dokumentiert sein.
