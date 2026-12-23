# 38: Starttimer als Host überspringen

**What to build:** Mit „Jetzt starten“ kann der aktuelle Host eine startbereite Partie ohne die 15 Sekunden Wartezeit in der Lobby beginnen lassen.

**Blocked by:** 10 (Automatischer Lobby-Start) und 32 (Katalogprüfung beim Start), beide erledigt.

**Status:** ready-for-agent

**Bezug:** [Spielregeln](../spec.md), Abschnitte 1 und 3: Der manuelle Start ergänzt den automatischen Starttimer als Abkürzung.

- [ ] Der Host kann in der Lobby „Jetzt starten“ wählen, sobald mindestens zwei verschiedene Personen online und alle Anwesenden bereit sind. Der Server prüft dabei erneut die Bereitschaft und den Musikkatalog wie beim automatischen Start.
- [ ] Bei erfolgreicher Prüfung beginnt sofort das Vorladen. Der gemeinsame Countdown nach dem Vorladen und die Antwortzeit bleiben unverändert. Ohne Klick läuft der automatische Starttimer wie bisher.
- [ ] Gäste, eine abgelöste Hostvertretung und Anfragen bei fehlender Bereitschaft oder Katalogmangel können keine Partie starten.
- [ ] Doppelklick und gleichzeitiger Ablauf des Starttimers führen zusammen nur zu einer Partie und einer ersten Runde. Das gilt auch in der Revanche-Lobby.
