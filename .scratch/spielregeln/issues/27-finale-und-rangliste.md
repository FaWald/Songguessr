# 27: Finale und Rangliste

**What to build:** Nach der letzten Auflösung sehen alle die abschließende Rangliste und ein eindeutiges Ergebnis. Die Gruppe kann das Finale mindestens zehn Sekunden lang lesen.

**Blocked by:** 08 (Auflösung fünf Sekunden sichern), 13 (Erste vollständige Zeitrunde mit reiner Auswahl), 24 (Ausgefallenen Ersatzclip und knappen Vorrat behandeln)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 6

**Abnahme:** AK-38 · **Bezug:** Q5, Q16, Q22, ADR 0001

**TDD:** Die bisherigen PHP- und Browserdurchläufe für zehn unterschiedliche Songs und eine verkürzte Partie beibehalten. Statt sofortiger Revanche den Ablauf vor und ab zehn Sekunden prüfen. Einzelnen Sieg, positiven Gleichstand und ausschließlich null Punkte abdecken.

- [x] Nach der letzten mindestens fünf Sekunden sichtbaren Auflösung kann der Host das Finale öffnen. Es entsteht keine weitere Runde.
- [x] Die Rangliste ist nach Punkten absteigend sortiert; gleiche Punktzahlen erhalten denselben Rang.
- [x] Eine positive geteilte Höchstpunktzahl zeigt alle Sieger. Bei ausschließlich null Punkten erscheint „Kein Sieg“.
- [x] Erst ab zehn Sekunden seit der gemeinsamen Bereitstellung darf der Host die Revanche eröffnen. Gäste und verfrühte Aktionen können den Wechsel nicht auslösen.
- [x] Das Finale bleibt ohne Aktion sichtbar. Neuladen verändert weder Frist noch Punkte.

## Comments

23.12.2026: Rangliste, geteilten Sieg und Mindestanzeige im Finale integriert (Merge `fbfeae0`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
