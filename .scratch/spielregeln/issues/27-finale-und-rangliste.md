# 27: Finale und Rangliste

**What to build:** Nach der letzten Auflösung sehen alle die abschließende Rangliste und ein eindeutiges Ergebnis. Die Gruppe kann das Finale mindestens zehn Sekunden lang lesen.

**Blocked by:** 08 (Auflösung fünf Sekunden sichern), 13 (Erste vollständige Zeitrunde mit reiner Auswahl), 24 (Ausgefallenen Ersatzclip und knappen Vorrat behandeln)

**Status:** ready-for-agent

**Priorität:** P1 · **Parallelgruppe:** 6

**Abnahme:** AK-38 · **Bezug:** Q5, Q16, Q22, ADR 0001

**TDD:** Die bisherigen PHP- und Browserdurchläufe für zehn unterschiedliche Songs und eine verkürzte Partie beibehalten. Statt sofortiger Revanche den Ablauf vor und ab zehn Sekunden prüfen. Einzelnen Sieg, positiven Gleichstand und ausschließlich null Punkte abdecken.

- [ ] Nach der letzten mindestens fünf Sekunden sichtbaren Auflösung kann der Host das Finale öffnen. Es entsteht keine weitere Runde.
- [ ] Die Rangliste ist nach Punkten absteigend sortiert; gleiche Punktzahlen erhalten denselben Rang.
- [ ] Eine positive geteilte Höchstpunktzahl zeigt alle Sieger. Bei ausschließlich null Punkten erscheint „Kein Sieg“.
- [ ] Erst ab zehn Sekunden seit der gemeinsamen Bereitstellung darf der Host die Revanche eröffnen. Gäste und verfrühte Aktionen können den Wechsel nicht auslösen.
- [ ] Das Finale bleibt ohne Aktion sichtbar. Neuladen verändert weder Frist noch Punkte.
