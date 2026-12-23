# 38: Starttimer als Host überspringen

**What to build:** Mit „Jetzt starten“ kann der aktuelle Host eine startbereite Partie ohne die 15 Sekunden Wartezeit in der Lobby beginnen lassen.

**Blocked by:** 10 (Automatischer Lobby-Start) und 32 (Katalogprüfung beim Start), beide erledigt.

**Status:** resolved

**Bezug:** [Spielregeln](../spec.md), Abschnitte 1 und 3: Der manuelle Start ergänzt den automatischen Starttimer als Abkürzung.

- [x] Der Host kann in der Lobby „Jetzt starten“ wählen, sobald mindestens zwei verschiedene Personen online und alle Anwesenden bereit sind. Der Server prüft dabei erneut die Bereitschaft und den Musikkatalog wie beim automatischen Start.
- [x] Bei erfolgreicher Prüfung beginnt sofort das Vorladen. Der gemeinsame Countdown nach dem Vorladen und die Antwortzeit bleiben unverändert. Ohne Klick läuft der automatische Starttimer wie bisher.
- [x] Gäste, eine abgelöste Hostvertretung und Anfragen bei fehlender Bereitschaft oder Katalogmangel können keine Partie starten.
- [x] Doppelklick und gleichzeitiger Ablauf des Starttimers führen zusammen nur zu einer Partie und einer ersten Runde. Das gilt auch in der Revanche-Lobby.

## Comments

23.12.2026: Integriert mit Merge `1ec1173`, Review-Korrekturen mit Merge `b65bee6`. Die [finale lokale Feedback-Abnahme](../abnahme.md#finale-feedback-abnahme) ist bestanden. „Jetzt starten“ gilt für den aktiven Starttimer. Der Server prüft Rolle, Bereitschaft und Katalog erneut; auch bei gleichzeitigem Automatikstart beginnt nur eine Partie.
