# SongGuessr

SongGuessr ist ein Musikquiz für zwei bis sechs Personen. Die Gruppe hört denselben Ausschnitt einer Aufnahme und rät gemeinsam in einem privaten Raum.

## Language

### Raum und Personen

**Raum**:
Der private Treffpunkt einer Gruppe, in dem sie eine oder mehrere **Partien** spielen kann.

**Platz**:
Die Zugehörigkeit einer Person zu einem **Raum**. Mehrere **Spielfenster** derselben Person teilen sich einen Platz, einen **Antwortstand** und einen Punktestand.

**Spielfenster**:
Ein Tab, in dem eine Person ihren **Raum** geöffnet hat. Jedes Fenster hat eine eigene Tonfreigabe und zählt nach zehn Sekunden ohne Kontakt erst bei seiner Rückkehr wieder mit.

**Offline**:
Der Anwesenheitsstatus einer Person, zu deren **Platz** seit zehn Sekunden kein **Spielfenster** mehr Kontakt hat. In der **Lobby** darf der **Host** einen solchen Platz nach ausdrücklicher Bestätigung freigeben, sofern er nicht dem **Raumgründer** gehört.

**Raumgründer**:
Die Person, die den **Raum** erstellt hat. Ihr **Platz** bleibt während ihrer Abwesenheit geschützt, und bei der Rückkehr übernimmt sie die Leitung sofort wieder.

**Host**:
Die mitspielende Person, die den **Raum** gerade leitet. Nach 25 Sekunden Abwesenheit übernimmt eine verbundene Person die Vertretung.
_Avoid_: Spielleiter, Moderator

**Lobby**:
Die Phase vor einer **Partie**, in der die Gruppe zusammenkommt, der **Host** die Regeln festlegt und alle ihre **Bereitschaft** bestätigen.

**Bereitschaft**:
Die persönliche Zusage zu den aktuellen Regeln für den gesamten **Platz**, wirksam bei aktivem Ton in allen verbundenen **Spielfenstern**. „Nicht mehr bereit“ zieht die Zusage bis zur erneuten Bestätigung zurück, auch wenn das betreffende Fenster anschließend geschlossen wird.

**Starttimer**:
Die automatische Wartezeit von 15 Sekunden vor dem ersten **Vorladen** einer **Partie**, sobald mindestens zwei Personen online und alle Anwesenden bereit sind; der **Host** kann sie dann mit „Jetzt starten“ überspringen. Sie läuft bei einem Ausfall mit mindestens zwei verbleibenden Bereiten weiter und beginnt nach Beitritt, Rückkehr, Neuladen, Rücknahme der **Bereitschaft** oder Regeländerung bei erneuter Bereitschaft von vorn.

### Spielablauf

**Partie**:
Eine Folge von **Runden** mit fortlaufender Wertung pro Person bis zum **Finale**.
_Avoid_: Match, Spielrunde

**Runde**:
Der Abschnitt einer **Partie**, in dem die Gruppe zu einem **Song** rät. Ein Verbindungsabbruch während der Wiedergabe lässt die Wertung dieser Runde bestehen.

**Countdown**:
Die gemeinsame Vorlaufzeit von mindestens drei Sekunden vor dem **Rundenstart**, angekündigt für mindestens zwei spielbereite **Plätze**. Der Start bleibt bei einem anschließenden Verbindungsabbruch verbindlich.

**Rundenstart**:
Der gemeinsame Zielzeitpunkt für den ersten Ton und die Freigabe der Tippfelder. Bei ungenauer Zeitmessung zählt die bestmögliche Gleichzeitigkeit der Wiedergabe.

**Spielbereiter Platz**:
Ein **Platz**, für den beim **Vorladen** mindestens ein **Spielfenster** verbunden ist und alle verbundenen Fenster aktiven Ton und den aktuellen **Clip** haben. Der Platz zählt einmal, unabhängig von der Anzahl seiner Fenster.

**Unterzahl**:
Eine Situation mit weniger als zwei spielbereiten **Plätzen**. Nach 60 Sekunden durchgehender Unterzahl darf die einzige spielbereite Person auch ohne Hostrolle zwischen Weiterwarten und dem **vorzeitigen Ende** wählen; bei null spielbereiten Plätzen entscheidet der anwesende **Host**.

**Kategorie**:
Eine Frage zum **Song**: Songtitel, Interpret bzw. Band oder Erscheinungsjahr. Jede Kategorie ist ausgeschaltet oder hat ein **Antwortformat**.

**Antwortformat**:
Die Art, wie eine aktive **Kategorie** beantwortet wird: Auswahl aus vier Möglichkeiten (A/B/C/D) oder eigene Eingabe.

**Jahresauswahl**:
Das **Antwortformat** A/B/C/D für das Erscheinungsjahr. Die drei Alternativen sind unterschiedliche Jahre im Abstand von höchstens fünf Jahren zur Lösung, dürfen im **Musikkatalog** fehlen und liegen höchstens im laufenden Jahr.

**Tipp**:
Die zusammen gewerteten Antworten einer Person auf die aktiven **Kategorien** einer **Runde**. Ein Tipp kann unvollständig oder nur teilweise richtig sein.

**Antwortstand**:
Die zuletzt rechtzeitig angenommene Kombination aus Auswahl und Eingaben eines **Platzes** in einer **Zeitrunde**. Sie bleibt bei einer Unterbrechung erhalten und zählt bei Ablauf der **Antwortzeit** als **Tipp**, auch wenn die Person dann **offline** ist.

**Zeitrunde**:
Eine bis zum Ende der vollen **Antwortzeit** laufende **Runde** mit mindestens einer **Kategorie** im Format A/B/C/D. Je **Platz** und **Kategorie** ist die erste angenommene A/B/C/D-Wahl verbindlich; eigene Eingaben bleiben bis zum Fristende änderbar.

**Antwortzeit**:
Die für alle gemeinsame Zeit vom **Rundenstart** bis zum Ende einer **Zeitrunde**. Der **Host** wählt in der **Lobby** 10, 15, 20, 30, 45 oder 60 Sekunden aus, voreingestellt sind 15 Sekunden.

**Eingaberunde**:
Eine **Runde**, in der alle aktiven **Kategorien** per eigener Eingabe beantwortet werden. Bis zum ersten vollständig richtigen **Tipp** sind beliebig viele Versuche ohne Zeitlimit möglich.

**Trefferzeitpunkt**:
In der **Eingaberunde** der Zeitpunkt der Annahme eines vollständig richtigen **Tipps**. In der **Zeitrunde** der Beginn des ununterbrochen vollständig richtigen **Antwortstands**, der am Ende der **Antwortzeit** noch gilt.

**Rundensieg**:
Der Sieg der Person mit dem frühesten **Trefferzeitpunkt**; bei Gleichstand entscheidet die Annahmereihenfolge. Der Rundensieg bringt keine zusätzlichen **Punkte**.

**Punkte**:
Die Wertung bei regulärer **Auflösung**: ein Punkt je richtiger aktiver **Kategorie** des zuletzt angenommenen **Tipps** jedes **Platzes**. Punkte sind auch bei unvollständigem Tipp und ohne **Rundensieg** möglich.

**Auflösung**:
Die gemeinsame Anzeige von Songtitel, Interpret, Erscheinungsjahr, Rundenergebnis und Zwischenstand für mindestens fünf Sekunden, bevor der **Host** weiterschalten kann. Den eigenen **Tipp** und die persönliche Rückmeldung sieht jeweils nur die betreffende Person.

**Finale**:
Die abschließende Rangliste einer **Partie**, von der aus der **Host** frühestens nach zehn Sekunden die **Revanche** eröffnen kann. Ein positiver Gleichstand an der Spitze bedeutet einen geteilten Sieg, ausschließlich null Punkte bedeuten „Kein Sieg“.

**Vorzeitiges Ende**:
Der freiwillige Abschluss bei **Unterzahl** mit dem bisherigen Punktestand; eine offene **Eingaberunde** entfällt wertungsfrei. Beendet der **Host** die **Partie** bei null spielbereiten Plätzen, folgt nach mindestens einer abgeschlossenen **Runde** das **Finale**, andernfalls die **Lobby** mit zurückgesetzter **Bereitschaft**.

**Revanche**:
Eine neue **Partie** im selben **Raum**, bei der alle wieder mit null Punkten beginnen. In der **Lobby** davor bleiben die vorige Rangliste und die letzte **Auflösung** ausschließlich für die damaligen Teilnehmer bis zum neuen Partiestart abrufbar.

### Musik

**Song**:
Die konkrete Aufnahme, zu der die Gruppe rät, mit dem Jahr ihrer Erstveröffentlichung. Pro **Partie** zählen mehrere Ausschnitte derselben Aufnahme sowie verschiedene Aufnahmen mit identischem Titel, Interpreten und Jahr jeweils nur einmal.

**Clip**:
Der Ausschnitt eines **Songs**, den alle während einer **Runde** in einer Schleife hören.

**Musikkatalog**:
Die Sammlung von **Songs** mit ihren **Clips**, Lösungen, zulässigen alternativen Schreibweisen und optionalen Zuordnungen zu Genres und Playlists.

**Musikauswahl**:
Die Regel, mit der der **Host** in der **Lobby** den **Songvorrat** der **Partie** festlegt: ein Genre, eine Playlist, ein Playlist-Mix aus mindestens zwei gewählten Playlists oder „Mix aus allen“ als Voreinstellung.

**Songvorrat**:
Die Menge unterschiedlicher **spielbarer Songs**, die zur gewählten **Musikauswahl** gehören und für die **Partie** samt **Ersatzclips** zur Verfügung stehen. Beim Mix mehrerer Playlists ist das deren gemeinsamer Vorrat ohne feste Anteile je Playlist.

**Spielbarer Song**:
Ein **Song** mit vollständigen Angaben, lesbarem **Clip** ohne eingebettete Titel-, Künstler- oder Coverdaten und vier unterscheidbaren Optionen je **Kategorie** im Format A/B/C/D. Für den Beginn einer **Partie** müssen nach dem Aussortieren ungeeigneter Aufnahmen mindestens zehn verschiedene Songs übrig sein.

**Katalogprüfung**:
Die Prüfung, ob der **Songvorrat** für die gewählten Regeln mindestens zehn verschiedene **spielbare Songs** enthält. Bei einem Mangel bleibt der Start der **Partie** bis zur Regeländerung oder erneuten Prüfung durch den **Host** gesperrt; nach der Korrektur bestätigen alle ihre **Bereitschaft** erneut.

**Vorladen**:
Die Vorbereitung einer **Runde**, in der die Geräte den **Clip** laden und die Wiedergabebereitschaft bestätigen. Bleibt eine Bestätigung 15 Sekunden aus, darf der **Host** weiter warten oder mit mindestens zwei spielbereiten Personen den **Countdown** starten.

**Ersatzclip**:
Ein anderer **Clip** aus dem **Songvorrat** der **Partie**, den der **Host** vor dem **Countdown** höchstens einmal pro **Runde** wertungsfrei einsetzen darf. Voraussetzung ist eine fehlende Datei oder ein nach erneutem Laden fortbestehender **Ladefehler** an mindestens einem **Platz**, an dem kein verbundenes **Spielfenster** den Clip erfolgreich geladen hat.

**Ladefehler**:
Ein Gerät kann den aktuellen **Clip** nicht laden oder wiedergeben. Scheitert auf demselben Gerät auch der **Ersatzclip**, können mindestens zwei spielbereite Personen mit diesem Clip fortfahren; der betroffenen Person bleibt der **Wiedereinstieg** offen.

**Wiedereinstieg**:
Die Rückkehr auf den eigenen **Platz** mit dem bisherigen Punktestand und dem bestätigten aktuellen Rundenstand. Bei laufender **Runde** setzt die Wiedergabe nach Tonfreigabe an der aktuellen Stelle der Schleife ein; bei beendeter Runde erscheint die **Auflösung** direkt und ohne Ton.
