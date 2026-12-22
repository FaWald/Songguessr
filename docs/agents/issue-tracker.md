# Issue tracker: Local Markdown

Die ursprüngliche Spielspezifikation steht in [SongGuessr-Prompt.txt](../../SongGuessr-Prompt.txt).

- Lege für jedes neue Feature bei Bedarf `.scratch/<feature>/` an.
- Speichere die Spezifikation als `spec.md` und jedes Ticket einzeln als `issues/<NN>-<slug>.md`.
- Nummeriere ab `01` in Abhängigkeitsreihenfolge. Nenne Voraussetzungen unter `Blocked by:`.
- Setze `Status:` am Anfang des Tickets gemäß [triage-labels.md](triage-labels.md).
- Hänge Kommentare unter `## Comments` an.
- Zum Veröffentlichen schreibe die lokale Datei. Zum Abrufen lies den angegebenen Pfad oder suche die Ticketnummer im jeweiligen Feature.

## Wayfinding operations

Für `/wayfinder` liegt die Übersicht in `.scratch/<feature>/map.md`, jede Frage in einer eigenen Datei unter `issues/`.

- Setze `Type:` auf `research`, `prototype`, `grilling` oder `task`.
- Nimm das erste offene, freie Ticket nach Nummer, dessen Voraussetzungen aus `Blocked by:` alle `resolved` sind.
- Setze vor Arbeitsbeginn `Status: claimed`.
- Schreibe die Antwort unter `## Answer`, setze `Status: resolved` und verlinke das Ticket mit einer Kurzfassung in `map.md` unter `## Decisions so far`.
