# 34: Raumtrennung und Bereinigung für die neuen Daten

**What to build:** Mitglieder sehen nur die erlaubten Informationen ihres Raums und ihre eigenen privaten Antworten. Nach Ablauf der Inaktivitätsfrist werden auch neue Fenster-, Antwort- und Ergebnisdaten des betreffenden Raums vollständig entfernt.

**Blocked by:** 18 (Zeitrunde nach Reload oder Tabwechsel fortsetzen), 19 („Nachtbus“ mit persönlicher Auflösung), 28 (Revanche mit geschütztem Rückblick)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 8

**Abnahme:** AK-35, AK-36 · **Bezug:** Q21, Q23, Q30, Q37, Standardsbefund 1

**TDD:** Vorhandene Prüfungen mit zwei unabhängigen Räumen, gleichen Spitznamen und entbehrlicher Testdatenbank auf die neuen Daten ausdehnen. Drei Räume für die Bereinigung vorbereiten: abgelaufen, aktiv und unmittelbar vor dem Löschen wieder aktiv.

- [x] Mitglied, Gast und Host erhalten nur den erlaubten Raumstand und den zur aktuellen Runde gehörenden Clip. Die Sitzungszuordnung bleibt maßgeblich. Geschützte Cookies und CSRF-Schutz für schreibende Aktionen bleiben erhalten.
- [x] Niemand erhält fremde Antwortstände oder private Rückmeldungen. Auch der Host bekommt keine Vorablösung, internen Dateinamen oder richtigen Optionszuordnungen.
- [x] Nach 24 Stunden Inaktivität werden nur weiterhin abgelaufene Räume samt Plätzen, Fenstern, Antworten und Ergebnisdaten bereinigt. Die erneute Prüfung unmittelbar vor dem Entfernen schützt zurückgekehrte Gruppen.
- [x] Numerische Datenbankwerte einschließlich der Wiederherstellung der Sitzungswartezeit werden typgerecht als Parameter gebunden. Die ursprüngliche Wartezeit bleibt nach der Bereinigung erhalten.
- [x] Beide aktiven Räume behalten ihren eigenen Punktestand und ihre aktuelle Phase. Die Bereinigung benötigt keinen zusätzlichen Hintergrunddienst.

## Comments

23.12.2026: Raumtrennung und Bereinigung nach 24 Stunden Inaktivität abgesichert (Merge `c279532`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
