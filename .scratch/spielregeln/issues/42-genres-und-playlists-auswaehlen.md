# 42: Genre, Playlist oder Songmix für die Partie auswählen

**What to build:** Der Host bestimmt vor der Partie, aus welchem Teil des lokalen Musikkatalogs die Clips kommen: aus einem Genre, aus einer Playlist, aus mehreren gewählten Playlists oder aus dem gesamten Katalog.

**Blocked by:** Keine.

**Status:** resolved

**Bezug:** [Spielregeln – Ergänzung zu Ticket 42](../spec.md#ticket-42-genre-playlist-und-songmix).

**Verbindliche Arbeitsannahmen für diese Umsetzung:** Genres und Playlists stammen aus lokalen Katalogdaten. „Mix aus allen“ ist die Voreinstellung des jeweils verwendeten Katalogs; der Demokatalog bleibt getrennt. Beim Mix mehrerer Playlists wird zufällig aus ihrem gemeinsamen Vorrat gezogen, ohne Quoten für einzelne Playlists und ohne doppelte Songs.

- [x] Der Betreiber kann Songs lokal Genres und Playlists zuordnen. Bestehende Kataloge ohne diese Zuordnungen bleiben mit der Voreinstellung „Mix aus allen“ spielbar; der Demokatalog bleibt getrennt.
- [x] Der Host kann in der Lobby ein Genre, eine Playlist, einen Mix aus mehreren ausgewählten Playlists oder „Mix aus allen“ wählen. Die Mitspielenden sehen die Auswahl und bestätigen nach einer wirksamen Änderung erneut ihre Bereitschaft. Die Auswahl gilt für die gesamte Partie.
- [x] Reguläre Clips und Ersatzclips kommen aus dem gewählten Vorrat. Der Playlist-Mix zieht zufällig aus dem gemeinsamen Vorrat ohne Playlist-Quoten. Ein Song in mehreren gewählten Playlists zählt nur einmal und wird pro Partie höchstens einmal gespielt.
- [x] Die Katalogprüfung zählt für die gewählte Auswahl nur unterschiedliche spielbare Songs. Bei weniger als zehn bleibt die Lobby offen und zeigt den Mangel verständlich an.

## Comments

23.12.2026: Integriert mit Merge `b99c7a8`, Review-Korrekturen mit Merge `b65bee6`. Die [finale lokale Feedback-Abnahme](../abnahme.md#finale-feedback-abnahme) ist bestanden. Der Playlist-Mix verwendet den gemeinsamen Songvorrat ohne Quoten oder Dubletten. Ersatzclips bleiben im gewählten Vorrat. Der lokale Upgrade-Test bestätigt „Mix aus allen“ für alte Räume.
