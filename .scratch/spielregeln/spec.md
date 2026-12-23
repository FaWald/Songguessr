# SongGuessr – Verbindliche Spiel- und Abnahmespezifikation

Status: ready-for-agent

**Stand:** 22. Dezember 2026 · **Geltung:** deutschsprachige Webanwendung, JSON-API, Musikkatalog, Datenhaltung, Auslieferung und Abnahme.

**Verbindlichkeit.** Maßgeblich sind die 43 bestätigten Entscheidungen aus der Übergabe, das Glossar und ADR 0001 bis 0004. Sie haben bei Widersprüchen Vorrang vor dem ursprünglichen SongGuessr-Auftrag. Alle weiter gültigen Anforderungen des Auftrags sind hier übernommen. Der geprüfte Anwendungsstand `135c5a9` und der Dokumentationsstand `1d7e033` bilden die Vergleichsbasis. Die Regeln beschreiben den Zielzustand. Die [Abnahmefälle](#testing-decisions) legen seine überprüfbaren Ergebnisse fest; die [Änderungsübersicht](#further-notes) ordnet die bisherigen Anforderungen, Tests und Reviewbefunde ein.

Für die Umsetzung der Tickets 38–43 hat das [Feedback aus dem ersten Spieltest](#feedback-aus-dem-ersten-spieltest) bei Widerspruch Vorrang.

## Problem Statement

Zwei bis sechs Personen möchten im eigenen Videoanruf ein Musikquiz spielen. Jede Person hört auf ihrem Gerät denselben Ausschnitt und rät selbst mit. Wer den Raum leitet, soll mit denselben Gewinnchancen mitspielen können. Die Gruppe braucht eine eindeutige Antwort darauf, welcher Tipp zählt, wenn Personen ihre Auswahl ändern, die Verbindung verlieren oder praktisch gleichzeitig richtig liegen.

Im bisherigen Spiel kann man bei vier Antwortmöglichkeiten durch sofortige Rückmeldungen die Lösung ausprobieren. Ein schneller Rundenwechsel kann Gästen die Auflösung nehmen. Eine nach dem Neuladen als bereit angezeigte Person kann ohne Ton starten. Ein einziges hängendes Gerät kann die Gruppe aufhalten. Die Lösung muss auch auf gewöhnlichem ISPConfig-Webhosting und mit ausschließlich lokal bereitgestellten Aufnahmen funktionieren.

## Solution

Die Gruppe trifft sich in einem privaten Raum. Alle bestätigen Ton und Regeln. Ein sichtbarer Starttimer gibt Gelegenheit, die Bereitschaft zurückzuziehen. Jede Runde beginnt nach dem Vorladen mit einem gemeinsamen, verbindlich angekündigten Start. Die gewählten Antwortformate bestimmen die Spielweise automatisch:

| | Zeitrunde | Eingaberunde |
| --- | --- | --- |
| Auslöser | Mindestens eine aktive Kategorie mit A/B/C/D, einschließlich Mischformaten | Alle aktiven Kategorien mit eigener Eingabe |
| Während der Musik | Alle Antworten bis zur gemeinsamen Frist änderbar; der eigene Speicherstand ist sichtbar | Beliebig viele gemeinsame Abgaben über „Tipp abgeben“ |
| Rückmeldung | Bis zum Ende nur der Speicherstatus | Bei Fehlschlag privat „Noch nicht richtig“ |
| Ende | Immer mit Ablauf der vollen Antwortzeit | Sofort beim ersten vollständigen Treffer; sonst unbegrenzte Schleife |
| Sieg | Der bei Ablauf richtige Antwortstand mit dem frühesten durchgehenden Trefferzeitpunkt | Der erste vom Server angenommene vollständig richtige Tipp |

Ein Rundensieg bringt genau einen Punkt je aktiver Kategorie. Pro Runde gewinnt höchstens eine Person. Die Gruppe sieht die Auflösung, bevor der Host weiterschalten kann. Plätze, Punkte und bestätigte Antwortstände überstehen vorübergehende Unterbrechungen.

## User Stories

### Raum und Lobby

1. Als Raumgründer möchte ich ohne Konto einen privaten Raum eröffnen, damit wir direkt im Videoanruf loslegen können.
2. Als Gastgeber möchte ich Code und Einladungslink kopieren können, damit andere mit ihrem eigenen Gerät beitreten können.
3. Als Gast möchte ich per Link oder Raumcode einen eindeutigen Spitznamen wählen, damit mich die Gruppe erkennt.
4. Als Mitspieler möchte ich belegte Plätze, Anwesenheit, Leitung, Regeln und Bereitschaft sehen, damit ich weiß, worauf wir warten.
5. Als Host möchte ich Titel, Interpret und Jahr unabhängig konfigurieren, damit einfache und gemischte Partien möglich sind.
6. Als Host möchte ich die Antwortzeit vorab wählen, damit die Gruppe weiß, wie lange sie für eine Zeitrunde hat.
7. Als Mitspieler möchte ich meinen Ton testen, freigeben und lokal regeln, damit ich den Clip neben dem Videoanruf hören kann.
8. Als Mitspieler möchte ich meine Bereitschaft zurückziehen und geänderte Regeln neu bestätigen, damit die Partie nur mit meiner aktuellen Zusage startet.
9. Als Gruppe möchten wir den automatischen Start sehen und bei einer Unterbrechung nachvollziehen können, warum der Timer neu beginnt.
10. Als Host möchte ich den reservierten Platz eines Offline-Gasts nach Bestätigung freigeben, damit eine Ersatzperson in die Lobby kommen kann.
11. Als Raumgründer möchte ich nach einer Unterbrechung auf meinen geschützten Platz und in die Leitung zurückkehren, damit der Raum für mich erhalten bleibt.
12. Als Vertretung möchte ich bei längerem Ausfall des Hosts die Partie fortführen, damit die Gruppe handlungsfähig bleibt.

### Hören, Raten und Gewinnen

13. Als Host möchte ich selbst mitraten, ohne vorher Lösungen zu sehen, damit für alle dieselben Bedingungen gelten.
14. Als Mitspieler möchte ich einen gemeinsamen Countdown und denselben Clip hören, damit ich ab dem ersten Ton raten kann.
15. Als Mitspieler möchte ich meine Auswahl und Eingaben über jede Wiederholung des Clips behalten, damit ich mich auf den Song konzentrieren kann.
16. Als Mitspieler möchte ich pro Auswahlkategorie vier klar unterscheidbare Optionen sehen, damit eine richtige Wahl eindeutig ist.
17. Als Mitspieler möchte ich Titel oder Interpret in zulässigen Schreibweisen eingeben können, damit Großschreibung und Leerzeichen mich keine Punkte kosten.
18. Als Mitspieler möchte ich ein vierstelliges Jahr eintippen können, damit genau die Erstveröffentlichung der gehörten Aufnahme zählt.
19. Als Mitspieler einer Zeitrunde möchte ich die verbleibende Zeit sehen und alle Felder bis zum Ende ändern können, damit ich meinen Tipp korrigieren kann.
20. Als Mitspieler möchte ich sehen, was bereits gesichert ist, damit ich die Auswirkung eines Funklochs vor der Frist erkenne.
21. Als Mitspieler möchte ich erst bei der Auflösung erfahren, ob meine Auswahl richtig war, damit Durchklicken keinen Hinweis auf die Lösung gibt.
22. Als Mitspieler möchte ich den Zeitvorsprung eines durchgehend richtigen Tipps behalten, damit eine gleichwertige Schreibweise meine Leistung nicht entwertet.
23. Als Mitspieler einer Eingaberunde möchte ich nach einem Fehlschlag sofort erneut tippen können, damit das Wettraten weitergeht.
24. Als Mitspieler möchte ich, dass bei nahezu gleichzeitigen Treffern genau eine Wertung gilt, damit alle Geräte denselben Spielstand zeigen.
25. Als Mitspieler möchte ich nur meinen eigenen Tipp und meine Rückmeldung sehen, damit persönliche Freitexte privat bleiben.

### Unterbrechungen und Ergebnisse

26. Als Mitspieler möchte ich eine blockierte Tonwiedergabe erkennen und wieder aktivieren können, damit ich ohne Platzverlust weiterhöre.
27. Als Mitspieler möchte ich nach einer Rückkehr an der aktuellen Stelle der Schleife einsteigen, damit ich weder von vorn höre noch zusätzliche Antwortzeit erhalte.
28. Als Mitspieler möchte ich nach einer gelösten Runde direkt das Ergebnis sehen, damit kein bereits beendeter Clip wieder anläuft.
29. Als Mitspieler mit mehreren Spielfenstern möchte ich denselben Platz und Antwortstand nutzen, damit mein Ergebnis unabhängig vom Fenster eindeutig ist.
30. Als Mitspieler möchte ich einen fehlgeschlagenen Ladevorgang wiederholen können, damit ein kurzer Aussetzer keinen Song verbraucht.
31. Als Host möchte ich einen tatsächlich defekten Clip einmal austauschen können, damit die Runde ohne Wertungsverlust spielbar bleibt.
32. Als Host möchte ich bei einem hängenden Gerät zwischen Warten und Start mit genügend Spielbereiten wählen, damit der Abend weitergehen kann.
33. Als verbliebene Person möchte ich meine laufende Runde noch gewinnen und bei längerer Unterzahl das Spiel freiwillig abschließen können.
34. Als Host möchte ich bei vollständigem Tonausfall die Gruppe aus einer blockierten Partie führen können, damit niemand einen neuen Raum anlegen muss.
35. Als Mitspieler möchte ich nach jeder Runde Lösung, Sieger, Punkte und Zwischenstand lesen können, damit ich die Wertung verstehe.
36. Als Mitspieler möchte ich die Rangliste und einen geteilten Sieg erkennen, damit auch ein Gleichstand eindeutig endet.
37. Als Mitspieler möchte ich im selben Raum eine Revanche mit null Punkten beginnen und das vorige Finale noch in der Lobby nachlesen können.

### Betrieb und Zugänglichkeit

38. Als Smartphone-Nutzer möchte ich alle Antworten mit eingeblendeter Tastatur bedienen können, damit ich rechtzeitig tippen kann.
39. Als Tastaturnutzer möchte ich Beschriftungen, Fokus und Rückmeldungen eindeutig erkennen, damit ich ohne Maus mitspielen kann.
40. Als Betreiber möchte ich einen klar markierten Demokatalog verwenden, damit die vollständige Abnahme ohne externe Musikdienste möglich ist.
41. Als Betreiber möchte ich eigene oder lizenzierte Aufnahmen prüfen und gezielt korrigieren können, damit ungeeignete Songs ausscheiden und die Gruppe keine Lösungen vorab erfährt.
42. Als Betreiber möchte ich ein lokal gebautes Paket mit importierbarem Schema und verständlicher Anleitung, damit die Installation auf ISPConfig reproduzierbar ist.
43. Als Betreiber möchte ich lokale Ergebnisse und die Abnahme auf der echten Domain getrennt nachvollziehen können, damit ich die Freigabe auf überprüfte Befunde stütze.

## Implementation Decisions

Die nachfolgenden Regeln gelten für alle Geräte und sind serverseitig durchzusetzen, soweit sie den gemeinsamen Spielzustand betreffen. Alle Fristen laufen auf der Zeitachse des Servers. Ein Gerät darf eine Darstellung vorausplanen; allein seine Uhr verleiht keinem Tipp Vorrang.

### 1. Spielphasen und Übergänge

Der Raum bleibt über mehrere Partien bestehen. Eine reguläre Partie umfasst zehn zufällig gewählte, unterschiedliche Songs. Der Starttimer gehört zur Lobby. Unterzahl, Wiederholungsversuche und Verbindungswarnungen sind Bedingungen innerhalb der jeweiligen Phase. Sie erzeugen keine zusätzliche Runde.

| Ausgang | Ereignis und Bedingung | Verbindliches Ergebnis |
| --- | --- | --- |
| Außerhalb des Raums | Raum erstellen oder einem freien Platz beitreten | Lobby; erster Platz gehört dem Raumgründer. Neue Personen dürfen nur in der Lobby beitreten. |
| Lobby | Mindestens zwei Personen online, alle Anwesenden bereit, keine Katalogsperre | Ein gemeinsamer Starttimer läuft automatisch 15 Sekunden. |
| Lobby mit Starttimer | Startbedingung entfällt oder ein Ereignis aus Abschnitt 3 setzt den Timer zurück | Lobby ohne laufenden Timer; nach erfüllten Bedingungen wieder volle 15 Sekunden. |
| Lobby mit Starttimer | Frist erreicht, Voraussetzungen erneut gültig, Katalogprüfung bestanden | Regeln und Teilnehmerkreis für die Partie festhalten, erste Runde vorladen. |
| Lobby mit Starttimer | Katalogprüfung gescheitert | In der Lobby bleiben, Grund anzeigen und wiederholten automatischen Start sperren. |
| Vorladen | Erneuter Ladeversuch oder zulässiger Austausch | In derselben Rundennummer bleiben. Nur ein Austausch erzeugt eine neue Rundenkennung und eine neue Vorladephase für alle. |
| Vorladen | Alle anwesenden Plätze spielbereit und mindestens zwei vorhanden, oder zulässige Hostentscheidung nach Abschnitt 5 | Countdown mit festem gemeinsamem Rundenstart ankündigen. |
| Countdown | Angekündigter Zeitpunkt erreicht | Hören und Raten beginnt. Keine spätere Lademeldung verändert den Start. |
| Hören und Raten: Zeitrunde | Antwortzeit abgelaufen, auch wenn niemand oder bereits jeder geantwortet hat | Runde genau einmal auswerten und auflösen, gegebenenfalls ohne Sieger. |
| Hören und Raten: Eingaberunde | Falscher oder unvollständiger Tipp | Hören und Raten läuft weiter; nur die betreffende Person erhält die Fehlermeldung. |
| Hören und Raten: Eingaberunde | Erster vollständig richtiger Tipp | Sofortige Wertung und Auflösung. |
| Auflösung | Mindestens fünf Sekunden vergangen, Host schaltet weiter | Bei weiteren spielbaren Runden folgt Vorladen, nach der letzten Auflösung das Finale. Ein neuer Countdown erfordert erneut zwei spielbereite Plätze. |
| Laufende Partie | Zulässiges freiwilliges Ende bei Unterzahl | Offenen, ungewerteten Durchgang verwerfen; Abschluss gemäß Abschnitt 8. |
| Finale | Mindestens zehn Sekunden vergangen, Host eröffnet Revanche | Lobby im selben Raum mit zurückgesetzter Wertung und Bereitschaft. |

Bleibt eine Aktion aus, wartet der Raum in allen Phasen mit manueller Entscheidung. Fällige automatische Übergänge wirken zum vorgesehenen Zeitpunkt. Kurze Anfragen dürfen sie unter Sperre nachziehen. Ein später Statusabruf verlängert keine Frist und öffnet keine abgeschlossene Runde erneut.

**Zeitbeispiel für die erste Runde:** Bei Sekunde 0 sind alle in der Lobby bereit. Bei Sekunde 15 beginnt das Vorladen, bei 17 haben alle den Clip bestätigt. Mit 3,5 Sekunden Vorlauf beginnt die Musik bei 20,5. Bei 15 Sekunden Antwortzeit endet sie bei 35,5. Wird die Auflösung dann bereitgestellt, kann der Host frühestens bei 40,5 weiterschalten. Für die zweite Runde beginnt direkt das Vorladen. Der Lobby-Starttimer gilt erst wieder vor einer neuen Partie.

### 2. Raum, Platz und Leitung

- „Raum erstellen“ und „Beitreten“ stehen ohne Konto zur Verfügung. Jeder Raum erhält einen zufälligen, eindeutigen sechsstelligen alphanumerischen Code und einen kopierbaren Einladungslink mit dem URL-Parameter `raum`. Beim Öffnen des Links ist der Raumcode bereits eingetragen. In der Lobby kann eine Person auf weitere Gäste warten. Es gibt höchstens sechs Plätze.
- Ein Spitzname umfasst nach Bereinigung 1–24 Zeichen. Äußere Leerzeichen, Folgen von Leerzeichen und Groß-/Kleinschreibung dürfen keine doppelten Spitznamen im Raum ermöglichen. Leere Namen, belegte Namen und Überbelegung werden verständlich abgewiesen.
- Alle sehen Namen, Anwesenheit, Host, Bereitschaft, Regeln und den aktuellen Stand. Die bestehende Sitzung erkennt die Person in ihrem Raum wieder. Weitere Tabs desselben Profils belegen denselben Platz. Unabhängige Browserprofile können unabhängig spielen. Ein Raumcode allein belegt keine Identität.
- Ein verbundenes Spielfenster zählt auch im Hintergrund. Nach zehn Sekunden ohne Kontakt fällt es aus der Prüfung. Ein Platz ist offline, sobald kein Fenster mehr verbunden ist. Rückkehrer behalten Platz, Namen und Punkte, auch bei verpasstem Partiestart. Es gibt keine nachträglichen Punkte für verpasste Runden.
- Ausschließlich der Host darf in der Lobby, auch vor einer Revanche, einen seit zehn Sekunden kontaktlosen Gastplatz nach ausdrücklicher Bestätigung freigeben. Unmittelbar vor der Freigabe sind Anwesenheit und Berechtigung erneut zu prüfen. Freigabe beendet die Zuordnung und gibt den Namen frei. Während der Partie bleiben alle Plätze reserviert.
- Der Raumgründer beginnt als Host, spielt mit und hat dieselben Informationen über die Lösungen wie alle anderen. Sein Platz ist immer geschützt. Nach 25 Sekunden ohne Kontakt zum aktuellen Host übernimmt die erste verbundene Person in Sitzreihenfolge. Die Frist läuft vom letzten Kontakt an. Ohne verbundene Person wartet der Raum.
- Mit Rückkehr des Raumgründers fällt die Leitung sofort an ihn zurück. Die Vertretung verliert ihre Hostrechte; bereits wirksam gewordene Aktionen, Fristen und Wertungen bleiben bestehen. Es gibt immer höchstens einen befugten Host. Für die Übernahme ist die dauerhafte Gründerzuordnung vom aktuellen Host zu unterscheiden (ADR 0002).

### 3. Regeln, Bereitschaft und automatischer Start

| Kategorie | Zulässige Wahl | Voreinstellung | Eigene Eingabe |
| --- | --- | --- | --- |
| Songtitel | Aus, A/B/C/D, Eingabe | A/B/C/D | Text |
| Interpret / Band | Aus, A/B/C/D, Eingabe | Eingabe | Text |
| Erscheinungsjahr | Aus, A/B/C/D, Eingabe | Aus | Vier Ziffern |

1. Nur der aktuelle Host ändert die Regeln in der Lobby. Alle 26 Kombinationen mit mindestens einer aktiven Kategorie sind zulässig. „Alles aus“ und unbekannte Formate werden in Oberfläche und API abgewiesen; die letzte gültige Konfiguration bleibt erhalten.
2. Jede der 19 Kombinationen mit Auswahl ergibt eine Zeitrunde. Der Host wählt für die Partie 10, 15, 20, 30, 45 oder 60 Sekunden, standardmäßig 15. Die sieben reinen Eingabekombinationen haben keine Antwortfrist. Alle sehen die wirksame Spielweise. Die Einstellung bleibt innerhalb einer Partie konstant.
3. „Ton testen & bereit“ aktiviert den Ton durch Benutzeraktion und erzeugt einen hörbaren Testton. Die persönliche Zusage gilt für den Platz. Alle verbundenen Spielfenster müssen ihre eigene Audioausgabe freigeben. Eine blockierte oder unterbrochene Ausgabe wird im betroffenen Fenster sichtbar gemeldet; „Ton aktivieren“ bleibt erreichbar. Die Lautstärke ist lokal regelbar und verändert keine anderen Geräte.
4. „Nicht mehr bereit“ nimmt die Zusage für den gesamten Platz zurück, auch wenn der auslösende Tab geschlossen wird. Nach geänderten Kategorien, Formaten oder wirksamer Antwortzeit müssen alle neu bestätigen. Bereits aktiver Ton kann aktiv bleiben. Nach dem Neuladen der Lobby oder einer Rückkehr bestätigt die betroffene Person erneut. Eine frühere Zusage ersetzt keine aktuelle Tonfreigabe.
5. Der Starttimer beginnt ohne Host-Klick, sobald alle online anwesenden Plätze bereit sind und mindestens zwei verschiedene Personen online sind. Offline-Plätze bleiben reserviert. Der Timer zeigt auf allen Geräten dieselbe Restzeit. Ein Ausfall lässt ihn weiterlaufen, solange mindestens zwei Bereite bleiben und alle Anwesenden bereit sind.
6. Beitritt, Rückkehr, Neuladen, wirksame Regeländerung, Rücknahme der Bereitschaft oder Verlust einer Startvoraussetzung annullieren den Timer. Sobald alle Bedingungen wieder erfüllt sind, beginnen volle 15 Sekunden. Die abgebrochene Frist bleibt wirkungslos. Ein vor Ablauf angenommener Widerruf verhindert den Start auch bei gleichzeitigem Statusabruf.
7. Nach Ablauf prüft der Server die Voraussetzungen und den Musikkatalog erneut. Ein Fehlschlag erzeugt keine Partie. Nur ein Katalogmangel löst die Katalogsperre aus. Erst eine Regeländerung oder eine bewusst vom Host veranlasste neue Prüfung darf diese Sperre lösen. Nach erfolgreicher Korrektur bestätigen alle erneut. Die App startet keinen automatischen Prüfzyklus.

### 4. Musikkatalog, Antworten und lokale Clips

**Quelle und Eignung.** Der Betreiber stellt im privaten, für PHP lesbaren Bereich fertige eigene oder für die Online-Nutzung lizenzierte Dateien bereit. Unterstützt werden mindestens PCM-WAV und MP3. Der klar gekennzeichnete Demokatalog enthält mindestens zwölf eigene, unterscheidbare Melodien mit fiktiven Daten; der Bestand umfasst 15. Demo und eigener Katalog bleiben getrennt. Demo und reguläres Spiel benötigen weder externe Audioquellen noch Abonnements oder API-Schlüssel.

| Katalogangabe | Vertrag |
| --- | --- |
| `id` | Eindeutige neutrale Kennung der Aufnahme. |
| `title`, `artist` | Nichtleere, lesbare Bezeichnungen der gehörten Aufnahme. |
| `releaseYear` | Vierstelliges Jahr der Erstveröffentlichung genau dieser Aufnahme. |
| `clipFile` | Neutraler lokaler Dateiname ohne Verzeichnisanteile oder URL. |
| `titleAliases`, `artistAliases` | Optionale Listen zulässiger alternativer Bezeichnungen. |
| `youtubeUrl` | Optionaler gültiger HTTPS-Videolink, nur für die Auflösung. |

- Paketierung und Laufzeit akzeptieren dieselbe JSON-Liste als Katalog. Eine umschließende Objekthülle ist kein gültiges Katalogformat. Ein unlesbarer oder strukturell ungültiger Katalog muss bei der Prüfung erkennbar scheitern.
- Die Prüfung verwirft unvollständige Datensätze, unlesbare, fehlende oder erkennbar defekte Dateien sowie eingebettete Titel-, Künstler- und Coverdaten, auch in WAV- und MP3-Metadaten. Neutrale technische Metadaten allein machen einen Clip nicht ungeeignet. Ungültige optionale Videolinks werden ausgeblendet.
- Pro Partie zählt eine Aufnahme höchstens einmal. Mehrere Ausschnitte derselben Aufnahme, dieselbe Datei, gleiche Aufnahmekennungen und identische Kombinationen aus bereinigtem Titel, Interpret und Jahr dürfen die Zahl verschiedener Songs nicht erhöhen. Der Betreiber ordnet Ausschnitte derselben Aufnahme einheitlich zu. Unterschiedliche Aufnahmen mit anderem Interpreten oder anderem Jahr sind zulässig.
- Die Eignung gilt für die aktuell gewählten Kategorien. Pro Auswahlkategorie sind genau vier plausible, voneinander unterscheidbare Optionen erforderlich. Titel und Interpreten stammen aus dem Katalog. Bezeichnungen, die über Aliase, Großschreibung, Leerzeichen, Satzzeichen, Zeichenbreite oder kanonisch gleichwertige Unicode-Schreibweisen kollidieren, dürfen nicht gemeinsam auf einem Auswahlfeld stehen. Genau eine Options-ID ist richtig.
- Die Jahresauswahl enthält das richtige Jahr und drei verschiedene plausible Nachbarjahre im Abstand von jeweils höchstens fünf Jahren. Kein Jahr liegt in der Zukunft. Alternative Jahre dürfen im Katalog fehlen. Die Alternativen dürfen das richtige Jahr nicht wiederholen.
- Jede Kategorie wird unabhängig gemischt. Alle Geräte sehen pro Runde dieselben neutralen Options-IDs, Texte und Positionen. Schleifen, erneute Versuche, weitere Tabs und Wiedereinstieg ändern die Reihenfolge nicht. Ausgeschaltete Kategorien liefern weder Tippfelder noch Punkte.
- Vor dem Start müssen nach allen Prüfungen mindestens zehn verschiedene spielbare Songs übrig sein. Bei ausreichender Zahl startet die Partie mit einer zufälligen Folge ohne Wiederholung. Bei Mangel sieht die Gruppe die Zahl geeigneter bzw. fehlender Songs und den Handlungsbedarf. Details zu betroffenen Aufnahmen, Dateien und Ablehnungsgründen erhält ausschließlich der Betreiber außerhalb der Spieleransicht.
- Das Spiel liefert für berechtigte Mitglieder nur den zur aktuellen Runde gehörenden Clip von derselben HTTPS-Domain. Der Server bestimmt die Datei anhand von Mitgliedschaft, Phase und aktueller Rundenkennung. Der Browser übergibt keine Dateipfade. Die Lieferung endet mit der Berechtigung zum Vorladen bzw. Spielen dieser Runde. Bei Fehlern bleibt die Audioquelle lokal.
- Ein gültiger YouTube-Link wird einheitlich als anklickbarer Videolink dargestellt, auch bei übergebenen Kurz-, Watch-, Shorts-, Live- und Embed-Formaten. Die Darstellung erscheint ausschließlich in der freigegebenen Auflösung. Kein Einbetten, automatischer Abruf oder Abspielen externer Medien. Beim bewussten Öffnen gelangt die Spiel-URL mit Raumcode nicht als Referrer zum Ziel.

### 5. Vorladen, Ladefehler und Ersatzclip

1. Jedes verbundene Spielfenster lädt und dekodiert den aktuellen Clip. Ladeerfolg und aktive Audioausgabe sind getrennte Voraussetzungen. Ein Platz zählt genau einmal und erst dann als spielbereit, wenn mindestens ein Fenster verbunden ist und **alle** verbundenen Fenster Ton und diesen Clip bereitstellen. Eine einzelne positive Meldung überschreibt keinen Fehler eines anderen Fensters (ADR 0004).
2. Die Gruppe sieht Ladefortschritt und betroffene Personen. Im betroffenen Fenster gibt es „Clip erneut laden“ bzw. „Ton aktivieren“. Ein erfolgreicher neuer Versuch bestätigt denselben Clip und hebt den entsprechenden Fehler auf. Eine fehlende Tonfreigabe allein begründet keinen Dateifehler.
3. Sind alle online anwesenden Plätze spielbereit und mindestens zwei Personen dabei, wird der Countdown automatisch angekündigt. Offline-Plätze halten das Vorladen nicht auf. Fehlt nach 15 Sekunden ab Beginn des Vorladens für den aktuellen Clip eine Bestätigung, entscheidet der Host zwischen Weiterwarten und Countdown mit mindestens zwei spielbereiten Plätzen. Ausbleibende Rückmeldung löst keinen automatischen Austausch aus.
4. Vor dem Countdown darf nur der Host einen Ersatzclip anfordern. Eine serverseitig fehlende Datei genügt unmittelbar. Bei einem Ladefehler auf einem Gerät muss mindestens ein erneuter Ladeversuch fehlgeschlagen sein und der Fehler noch bestehen. Ein erfolgreicher Tab desselben Platzes schließt einen Austausch wegen des anderen Tabs aus. Ein anderer vollständig betroffener Platz kann den Austausch weiterhin rechtfertigen.
5. Unmittelbar vor dem Austausch prüft der Server unter derselben Raumsperre erneut die aktuelle Runde, die Hostrolle, die Vorladephase, den Fehler und den bisherigen Verbrauch. Ein inzwischen behobener Fehler, ein zweiter Klick, eine alte Kennung oder der bereits angekündigte Countdown lassen Clip, Vorrat und Punktestand unverändert.
6. Es gibt höchstens **einen** Ersatzclip je Rundennummer für alle zusammen. Der vorherige Clip scheidet aus. Die Rundennummer und Punkte bleiben erhalten; die neue Kennung, Optionen und Ladebestätigungen gehören ausschließlich zum Ersatzclip. Vorladen und seine Wartefrist beginnen für diesen Clip neu. Späte Rückmeldungen zum alten Clip sind wirkungslos.
7. Scheitert auch der Ersatzclip, bleibt erneutes Laden desselben Clips möglich. Der Host kann mit mindestens zwei Spielbereiten gemäß der Vorladeregel fortfahren; die Betroffenen können später einsteigen. Reichen die spielbereiten Plätze nicht, gilt die Unterzahlregel. Weitere Ausfälle erlauben keinen zweiten Austausch.
8. Sinkt der Vorrat erst während der Partie unter die geplante Restzahl, sehen alle den Grund und die verkürzte Rundenzahl. Bereits abgeschlossene Runden und Punkte bleiben erhalten. Alle noch spielbaren Runden werden angeboten. Gibt es keinen weiteren Song, führt der Abschluss der letzten spielbaren Runde ins Finale. Ein nicht bespielbarer Durchgang bringt keine Punkte; bei blockiertem Vorladen gilt Abschnitt 8. Es gibt weder erzwungene Wiederholungen noch eine externe Ersatzquelle.

### 6. Zeit, Ton und Wiedereinstieg

- Der Server übermittelt den aktuellen Raumstand mit Serverzeit, Rundenkennung, Phase, Reihenfolge der Zustände, angekündigtem Start und allen wirksamen Fristen. Der Vorlauf für den gemeinsamen Rundenstart beträgt ab Ankündigung mindestens drei Sekunden. Der bestehende Vorlauf von 3,5 Sekunden erfüllt das. Ein später Ausfall nach Ankündigung verschiebt diesen Start nicht.
- Der Browser schätzt die Differenz zur Serverzeit aus der Anfragelaufzeit und einer monotonen lokalen Uhr. Er verwendet die beste verfügbare plausible Schätzung und plant den vorgeladenen Clip auf der Audiozeitachse. Auch bei ausschließlich langsamen Messungen und bekannter Startzeit hat bestmögliche Gleichzeitigkeit Vorrang. Ein ausstehender Statusabruf darf den bereits geplanten Start nicht verschieben.
- Die aktiven Felder öffnen beim ersten lokalen Ton. Hört ein Fenster ihn zu früh, bleibt die Eingabe erhalten. Der Server nimmt einen Tipp frühestens zum offiziellen Start an. Zu früh übermittelte Eingaben werden für dieselbe noch offene Runde ab Start erneut gesendet, soweit sie noch aktuell sind. Eine frühe Browseruhr verschafft keinen früheren Trefferzeitpunkt.
- Der vorgeladene Clip wiederholt sich nahtlos. Auswahl, Felder, Optionen, Antwortstand und Rundennummer bleiben erhalten. Es gibt keine Pause, Zeitleiste oder Rückspulfunktion. Die Wiedergabe endet zur gemeinsamen Frist der Zeitrunde bzw. sofort bei bestätigter Auflösung oder Rundenablösung. Vor Anzeige des neuen Zustands werden alter Ton und alte Bedienelemente abgeschaltet. Eine verspätete Dekodierung darf keine beendete Wiedergabe starten.
- Im aktiven Raten beginnt bei normaler Verbindung alle 300–500 ms eine Statusabfrage. In allen anderen Phasen, einschließlich Countdown, liegt der reguläre Abstand über 500 ms. Pro Spielfenster ist höchstens eine Statusabfrage unterwegs. Bei langsamen Antworten wird die laufende Abfrage abgewartet oder wegen Zeitüberschreitung beendet. Spieleraktionen, Änderungen in Zeitrunden und abgegebene Tipps in Eingaberunden werden unabhängig davon sofort gesendet. Veraltete Antworten dürfen weder Phase noch Ton, Punkte, Bereitschaft oder Antwortstand zurücksetzen.
- Die Anwendung meldet Verbindungsprobleme und versucht die Verbindung wiederherzustellen. Bei Neuladen, Verbindungsabbruch oder unterbrochener Audioausgabe darf das Fenster den Ton per Benutzeraktion wieder freigeben. Vor dem Neustart eines gestoppten Clips muss ein frischer, bestätigter Rundenstand vorliegen. Eine alte lokale Anzeige „Hören und Raten“ genügt nicht.
- Bei laufender Runde ist die Abspielposition die seit dem offiziellen Start verstrichene Zeit modulo Cliplänge. Ein Wiedereinstieg gibt nur die Restzeit und den eigenen gesicherten Antwortstand zurück. Bei angekündigtem künftigem Start wird dieser eingeplant. Bei bereits beendeter Runde erscheint das bestätigte Ergebnis ohne erneuten Clipabruf oder Tonstart. Neue Spielfenster müssen selbst Ton und aktuellen Stand haben, bevor sie raten dürfen. Ein bestehendes funktionierendes Fenster darf währenddessen weiter raten.

### 7. Antwortprüfung, Reihenfolge und Wertung

**Gemeinsame Prüfung.** Der Server prüft je Tipp die vollständige Kombination aller aktiven Kategorien derselben Runde. Bei einer Auswahl zählt nur die zugehörige neutrale Options-ID. Bei Texteingaben normalisiert er kanonisch gleichwertige Unicode-Schreibweisen, entfernt äußeren Leerraum und fasst inneren Leerraum zu je einem Leerzeichen zusammen. Der Vergleich mit Titel, Interpret und gepflegten Aliasnamen ignoriert Groß- und Kleinschreibung. Das eingegebene Jahr muss aus genau vier Ziffern von 0 bis 9 bestehen und exakt dem Jahr der Aufnahme entsprechen. Die strengere Kollisionsprüfung für Auswahlmöglichkeiten erweitert die zulässigen Freitextantworten nicht.

**Zeitrunde (ADR 0003).** Die gemeinsame Frist endet genau eine Antwortzeit nach dem offiziellen Rundenstart. Änderungen zählen **ab dem Startzeitpunkt einschließlich und bis zum Fristende ausschließlich**. Maßgeblich ist die Annahme durch den Server in der Reihenfolge der gültigen Spielaktionen. Weder die erste Eingabe noch die Zahl bereits ausgefüllter Tipps beeinflusst die Dauer. Der Browser zeigt die Restzeit und übermittelt Änderungen einschließlich Korrektur, Abwahl und Löschen. Die Abgabe erfolgt automatisch bei Ablauf; bis dahin bleibt der gesamte Tipp änderbar.

| Angenommene Änderung | Auswirkung auf den persönlichen Antwortstand |
| --- | --- |
| Leer, unvollständig oder mindestens eine aktive Antwort falsch | Aktuellen Stand sichern; ein früherer Trefferzeitpunkt verfällt. |
| Zum ersten Mal oder nach einer Unterbrechung vollständig richtig | Zeitpunkt und Reihenfolge dieser Annahme als Beginn der durchgehend richtigen Kombination festhalten. |
| Weiterhin vollständig richtig, etwa durch Wechsel auf einen gültigen Alias | Antwortstand aktualisieren; ursprünglichen ununterbrochenen Trefferzeitpunkt erhalten. |
| Wiederholte Zustellung derselben Änderung | Keine zweite Wertung, kein Wiederherstellen eines überholten Stands, kein Zeitgewinn oder Zeitverlust. |
| Übermittlung erreicht den Server zum Fristende oder später, für eine falsche Runde oder nach Abschluss | Keine Änderung am gewerteten Stand. Eine verspätete Bestätigung einer bereits rechtzeitig angenommenen Änderung ändert deren Gültigkeit nicht. |

Alle Spielfenster eines Platzes teilen den Antwortstand. Bei konkurrierenden echten Änderungen entscheidet die letzte rechtzeitige Annahme, unabhängig vom Fenster. Die Person kann erkennen, ob ihre aktuelle Änderung noch aussteht, gesichert wurde oder wegen einer Unterbrechung unbestätigt ist. Eine abgewiesene Änderung darf nicht als gesichert erscheinen. Bis zur Auflösung gibt es weder über die Oberfläche noch über die Antworten der API Hinweise auf Richtigkeit, einzelne richtige Felder, Trefferzeitpunkte oder Führende der laufenden Runde.

Bei Ablauf schließen die Eingaben und die Musik stoppt, auch wenn die nächste Statusantwort aussteht. Jeder Platz wird genau einmal anhand seines letzten vor Ablauf angenommenen Stands bewertet, auch wenn die Person jetzt offline ist. Unter allen noch vollständig richtigen Ständen gewinnt der früheste ununterbrochene Trefferzeitpunkt. Bei gleichen Zeitwerten entscheidet die eindeutige Annahmereihenfolge des Servers. Ohne richtigen Stand gibt es keine siegreiche Person und keine Punkte. Das Ergebnis kommt allein vom Server.

**Eingaberunde.** „Tipp abgeben“ sendet sofort alle aktiven Eingaben zusammen. Ein unvollständiger oder falscher Versuch lässt die Musik laufen. Nur die betreffende Person sieht „Noch nicht richtig“, ohne Teilhinweise. Sie darf sofort erneut tippen. Der erste vollständig richtige, in der offenen Runde angenommene Tipp löst die Runde sofort auf; spätere Versuche sind geschlossen. Es gibt keine Antwortfrist und keine zusätzliche Wartezeit zwischen Versuchen.

**Punkte.** Der alleinige Rundensieger erhält genau einen Punkt je aktiver Kategorie, also einen, zwei oder drei Punkte. Alle anderen erhalten null. Frühere Teiltreffer, Tippzahl, Verbindungsdauer und Hostrolle geben keine Zusatzpunkte. Bei der Auflösung sieht nur die betreffende Person ihren Tipp und die passende Rückmeldung: „Richtig“, „Richtig, aber zu spät“, „Falsch“ oder „Unvollständig“. „Richtig, aber zu spät“ kennzeichnet einen gewerteten richtigen Stand, dem ein anderer Treffer zuvorkam. Ein erst nach Fristende eingetroffener Änderungswunsch ersetzt den gültigen Stand nicht.

### 8. Unterzahl, Auflösung, Finale und Revanche

- Eine laufende Runde bleibt beim Ausfall einer Person gültig. Ein bereits angekündigter Start findet statt. Vor jedem neuen Countdown müssen wieder mindestens zwei verschiedene Plätze spielbereit sein. Ein erst nach dem Start geöffnetes Fenster hindert ein funktionierendes Fenster desselben Platzes nicht am Raten. Beim nächsten Vorladen gelten wieder alle verbundenen Fenster.
- Unterzahl liegt vor, solange tatsächlich weniger als zwei Personen spielen können, auch bei bestehender Verbindung und fehlendem Ton. Die 60-Sekunden-Frist misst die durchgehende Unterzahl. Sobald zwei wieder spielbereit sind, entfällt das Sonderrecht. Ein späterer neuer Ausfall beginnt eine neue Frist. Es gibt kein automatisches Ende durch diesen Timer.
- Nach 60 Sekunden darf die einzige spielbereite Person auch ohne Hostrolle weiter warten oder mit dem bisherigen Punktestand ins Finale wechseln. Eine noch offene Eingaberunde entfällt dann wertungsfrei. Bis zum wirksamen Abschluss bleibt ein korrekter Tipp möglich. Eine fällige Zeitwertung wird zuerst abgeschlossen.
- Bei null spielbereiten Plätzen darf der anwesende Host nach 60 Sekunden durchgehender Unterzahl weiter warten oder den blockierten Durchgang wertungsfrei beenden. Nach mindestens einer abgeschlossenen Runde folgt das Finale mit den bisherigen Punkten, auch bei einem Stand von null zu null. Ohne abgeschlossene Runde folgt die Lobby mit zurückgesetzter Bereitschaft. Die Rückkehr löst keinen sofortigen neuen Start aus.
- Die **Auflösung** zeigt allen den Namen der siegreichen Person oder „Kein Treffer“, Titel, Interpret, Erscheinungsjahr, vergebene Punkte und Zwischenstand. Die **letzte** Auflösung bleibt nach dem Wechsel nachlesbar. Sie ist getrennt von der noch geheimen Lösung der neuen Runde zu halten. Frühestens fünf Sekunden nach Beginn der Auflösung darf der Host zur nächsten Runde bzw. zum Finale wechseln.
- Das **Finale** zeigt die Rangliste nach absteigendem Punktestand. Gleiche Punktzahlen haben denselben Rang. Eine positive Höchstpunktzahl mehrerer Personen bedeutet geteilten Sieg. Bei ausschließlich null Punkten steht „Kein Sieg“. Nach frühestens zehn Sekunden darf der Host die **Revanche** eröffnen. Beide Mindestanzeigezeiten gelten raumweit ab Bereitstellung des Ergebnisses, ohne individuelle Bestätigung und ohne automatisches Weiterschalten (ADR 0001).
- Die Revanche behält Raum, Code, bestehende Plätze und Regeln. Alle Punkte, Zusagen und laufenden Rundendaten werden zurückgesetzt. Nur die Teilnehmer der vorigen Partie dürfen bis zum tatsächlichen Beginn der neuen Partie die alte Rangliste und die letzte Auflösung nachlesen. Neu Hinzugekommene und Ersatzpersonen erhalten keine alten Ergebnisse. Die neue Partie verwendet einen frisch zusammengestellten Vorrat.

### 9. Server, Datenhaltung und Oberfläche

- React, TypeScript im Strict-Modus, Vite und CSS liefern ein lokal erstelltes statisches Frontend. Vitest bleibt für die automatisierten Clientprüfungen verfügbar. Der Zielserver verwendet PHP ab 8.3 über PHP-FPM mit PDO, PDO MySQL, mbstring und Sitzungsunterstützung sowie MariaDB oder MySQL mit InnoDB und utf8mb4.
- Frontend, JSON-API und Clipabrufe liegen auf derselben HTTPS-Domain. Direkte PHP-Endpunkte für Sitzung, Status, Aktion und Clip arbeiten mit kurzen HTTP-Anfragen unter Apache und nginx ohne besondere Rewrite-Regeln. Das Hosting benötigt weder Node.js noch einen WebSocket-Dienst, Docker, Redis, Root-Zugriff, einen dauerhaften Spielprozess oder einen eigenen Prozessmanager. ISPConfig dient der Einrichtung des Webhostings.
- Die bestehende Content Security Policy des Produktionsbuilds beschränkt Skripte, Styles, Medien und Datenabrufe auf die eigene Herkunft. Ein bewusst geöffneter externer Link nach der Auflösung bleibt zulässig. Die lokale Entwicklungsumgebung darf Vite und PHP über eine gemeinsame Browseradresse verbinden.
- Die Sitzung verwendet geschützte Cookies. Schreibende Aufrufe benötigen CSRF-Schutz. Der Server prüft Mitgliedschaft, aktuelle Rolle, Raum, Partie, Runde, Phase, Fristen und Eingaben. Datenbankwerte werden als Parameter mit passendem Typ gebunden, auch beim Wiederherstellen numerischer Sitzungseinstellungen. Privater Katalog, korrekte Optionszuordnung, fremde Tipptexte und interne Dateinamen bleiben außerhalb der Spielantworten.
- Die Datenhaltung muss Raumgründer und aktuelle Leitung, Plätze und ihre Fenster, Regelstand und Zusagen, zeitliche Grenzen, ausgewählte Aufnahmen und Ersatzverbrauch, private Antwortstände und Trefferreihenfolge, Wertung und begrenzte Ergebnishistorie unterscheiden. Das importierbare Schema muss diesen Zustand unterstützen. Der Verlust eines Browserfensters darf keine zweite Identität oder Gutschrift erzeugen.
- Alle konkurrierenden Entscheidungen über denselben Raum werden unter Datenbanksperre auf dem aktuellen Stand geprüft. Die Prüfung einer offenen Runde und das Speichern von Sieger oder sieglosem Ergebnis, Punkten, Rundenende und Auflösung bilden eine Transaktion. Gleichzeitige Statusabrufe, Eingaben, Doppelklicks und Wiederholungen dürfen insgesamt höchstens einen Abschluss, eine Gutschrift und einen Folgeschritt bewirken. Ein abgewiesener alter Tipp verändert auch die Folgerunde nicht.
- Die Anwendung trennt Räume. Sie bereinigt inaktive Räume samt zugehörigen Plätzen, Spielfenstern, Antwortständen und Ergebnissen. Das bisherige Inaktivitätsfenster von 24 Stunden bleibt der Betriebswert. Die Bereinigung prüft die Inaktivität unmittelbar vor dem Entfernen erneut und lässt aktive Räume unberührt.
- Alle spielrelevanten Texte sind deutsch. Desktop und Smartphone bieten gut lesbare, unterscheidbare Anzeigen für Starttimer, Countdown und Antwortzeit, kontrastreiche A/B/C/D-Kacheln, beschriftete Eingaben, sichtbaren Tastaturfokus und Rückmeldungen mit Text und Symbolen. Bedienung und Auswahl sind per Tastatur möglich. Auf kleinen Bildschirmen mit Bildschirmtastatur bleiben das aktive Feld und in der Eingaberunde „Tipp abgeben“, in der Zeitrunde Restzeit und Speicherstatus erreichbar.

### 10. Paket und Betriebsanleitung

Das ISPConfig-Paket enthält das fertige Frontend und die öffentlichen PHP-Endpunkte, die privaten PHP-Bestandteile, sichere Beispielkonfiguration, Demo- und Beispielkatalog, fertige Democlips, ein importierbares SQL-Schema und eine kurze Anleitung. Öffentlich ausgeliefert werden nur Webbestandteile. Konfiguration, Zugangsdaten, Kataloge, Clips, Quellmaterial und Installationsmaterial liegen außerhalb des Dokumentstamms. Die Auslieferung enthält keine realen Zugangsdaten.

Die Anleitung muss die lokalen Voraussetzungen einschließlich der unterstützten Node.js-Versionen und die Befehle für Abhängigkeiten, Start von PHP und Vite, Tests, Typprüfung, Produktionsbuild und Paketierung nennen. Für ISPConfig beschreibt sie Website, PHP-FPM und Erweiterungen, HTTPS, Datenbank und Benutzerrechte, SQL-Import, Upload, private Verzeichnisse, PHP-Leserechte sowie die Prüfung auf der Domain. An einer eigenen oder lizenzierten Aufnahme zeigt sie Ablage, Katalogeintrag, Entfernung identifizierender Metadaten und Prüfung der Lesbarkeit. Ein optionaler Website-Zugangsschutz umfasst bei Verwendung auch die API. Die Installation darf keinen externen Musikdienst erfordern.

## Testing Decisions

### Abnahme und Messung

Die folgenden Akzeptanzkriterien sind Soll-Ergebnisse für die spätere Umsetzung. Ein guter Test prüft eine sichtbare Wirkung, eine Antwort der öffentlichen Schnittstelle oder einen dauerhaft beobachtbaren Spielstand. Er bleibt bei einer internen Umstrukturierung gültig. Für jede Zeile gilt: Ausgangszustand herstellen, die angegebene Handlung ausführen und alle genannten Folgen einschließlich ausbleibender Nebenwirkungen prüfen.

| Kürzel | Bestätigter Prüfweg | Vorhandene Grundlage und Einsatz |
| --- | --- | --- |
| B | Browserabnahme mit Playwright | Hauptprüfung am ausgepackten Produktionspaket mit echter PHP-API und separater Testdatenbank. Unabhängige Browserkontexte für Personen, mehrere Seiten desselben Kontexts für Spielfenster. Bestehende Beobachtung von Web Audio, sichtbaren Feldern, Netzwerk und Ergebnisanzeigen verwenden. |
| P | PHP-Integration mit MariaDB oder MySQL | Öffentliche Spielaktionen, Status, Wechsel und Wertung über echte Transaktionen prüfen. Mindestens zwei unabhängige PHP-Prozesse für konkurrierende Aktionen, bei HTTP-Paralleltests getrennte Worker mit derselben Testdatenbank und Sitzungsablage. |
| Z | Vitest mit kontrollierter Zeit und Audioereignissen | Bestehende Tests für Serverzeit, geplanten Audiostart, Unterbrechungen und verzögerte Antworten fortführen. Zeitgrenzen vor, auf und nach dem Stichtag reproduzierbar prüfen. |
| K | PHP-Katalogtests | Kleine definierte Kataloge, echte Demoaufnahmen und gezielt präparierte lokale Testdateien. Ergebnisse über die Katalogprüfung, angebotene Optionen und Antwortbewertung nachvollziehen. |
| H | Paket- und Betriebsabnahme | Lokalen Build, Archivinhalt, Installation auf einer leeren Testumgebung und gesondert die autorisierte Abnahme auf dem echten Hosting dokumentieren. |

Die Browserabnahme prüft mindestens zwei unabhängige Personen. Für Unterzahl, Platztausch und verzögerte Geräte kommen weitere Personen hinzu. Feste Testdaten dürfen die Songfolge gezielt festlegen. Die Abnahme darf weder zufällige Treffer bei der Songwahl voraussetzen noch gesunde Clips über die Austauschfunktion überspringen. Für echte Parallelität müssen Anfragen gleichzeitig in Bearbeitung sein können. Ein einzelner serieller Entwicklungsserver genügt dafür nicht.

### Raum und Bereitschaft

| ID | Prüfung | Ausgangslage und Handlung | Erwartetes Ergebnis |
| --- | --- | --- | --- |
| AK-01 | B, P | Lena erstellt einen Raum, Ben tritt per Link bei, weitere Gäste per Code. Einen leeren, einen zu langen und den Namen „ lena “ versuchen. Sechs Plätze belegen und eine siebte Person beitreten lassen. | Link und Code führen in denselben Raum. Namen sind eindeutig, höchstens sechs Plätze belegt. Fehlversuche ändern keine Mitgliedschaft. Ein neuer Gast kann nach der Lobby nicht mehr beitreten. |
| AK-02 | B, P, K | Standardregeln prüfen. Alle 27 Kombinationen der drei Kategorien durchlaufen. Als Gast Regeln ändern und als Host eine unzulässige Antwortzeit wählen. | Standard: Titelwahl, Bandeingabe, Jahr aus, 15 Sekunden. Genau 19 Zeit- und 7 Eingabekombinationen gelingen. Alles aus, fremde Änderungen und ungültige Zeiten werden abgewiesen. Alle Geräte behalten die letzte gültige Wahl. |
| AK-03 | B, P | Eine Person ist bereit, dann zwei, alle Anwesenden stimmen zu. Zwei Geräte rufen zum Ablauf gleichzeitig den Status ab. | Mit einer Person kein Timer. Danach genau ein sichtbarer Starttimer. Nach 14,999 Sekunden noch Lobby, ab 15 Sekunden bei gültigem Katalog genau einmal Vorladen von Runde 1. Kein Host-Klick nötig. |
| AK-04 | B, P | Kurz vor Ablauf jeweils „Nicht mehr bereit“ wählen, Carla beitreten lassen oder die Regeln bzw. Antwortzeit ändern. | Alter Timer wirkungslos. Bei Änderung der Regeln bestätigen alle neu, bei Beitritt muss auch Carla bereit sein. Bereits aktiver Ton bleibt nutzbar. Beim nächsten vollständigen Einverständnis beginnen volle 15 Sekunden. |
| AK-05 | B, Z | Ben ist bereit und lädt die Lobby drei Sekunden vor Ablauf neu. Die Tonfreigabe im neuen Fenster ist blockiert. | Derselbe Platz bleibt erhalten. Ben ist bis zur erneuten Tonfreigabe und Zusage unbereit. Sichtbarer Hinweis und „Ton aktivieren“. Auch ein erfolgreich dekodierter Clip allein darf Ben nicht als spielbereit melden. |
| AK-06 | B, P | Von drei Bereiten verliert Carla die Verbindung. Im ersten Durchlauf bleibt sie offline, im zweiten kehrt sie vor Ablauf in die Lobby zurück. Zusätzlich einen Ausfall bei nur zwei Personen prüfen. | Bei zwei verbleibenden Bereiten läuft der Timer weiter. Carla behält ihren Platz und kann später einsteigen. Rückkehr in der Lobby erfordert neue Bestätigung und vollen Timer. Bei nur einer verbleibenden Person stoppt der Timer. |
| AK-07 | B, P | Einen Gastplatz vor und ab zehn Sekunden ohne Kontakt freigeben. Bestätigung abbrechen, bei erneuter Bestätigung die Rückkehr des Gasts dazwischenschieben, zuletzt einen tatsächlich freien Gastplatz neu besetzen. | Erst nach zehn Sekunden mit Bestätigung möglich. Abbruch, Rückkehr, fehlende Hostrolle, geschützter Gründerplatz und laufende Partie verhindern die Entfernung. Die Ersatzperson erhält einen eigenen Platz ohne fremde Punkte oder frühere Tippdaten. |
| AK-08 | B, P | Lena ist Raumgründerin. Ben und Carla bleiben online. Nach 24,999 und 25 Sekunden ohne Kontakt zu Lena prüfen. Während der Vertretung kehrt Lena zurück. | Bis zur Grenze bleibt Lena Host, danach übernimmt der erste verbundene Platz in Sitzreihenfolge. Kein Zugriff auf Lenas Gründerplatz zur Freigabe. Bei Lenas Rückkehr ist sie sofort wieder Host. Eine danach eintreffende Aktion der Vertretung ändert nichts. |
| AK-09 | B, P | Ben öffnet zwei Tabs. Einer hat blockierten Ton. Danach in beiden Ton aktivieren, in einem „Nicht mehr bereit“ wählen und diesen schließen. Einen verbundenen und einen zehn Sekunden lang eingefrorenen Hintergrund-Tab vergleichen. | Stets ein Platz und ein Punktestand. Jeder verbundene Tab benötigt Ton. Nur die fehlende Verbindung entfernt einen Tab nach zehn Sekunden aus der Prüfung. Die bewusste Absage bleibt bis zur neuen persönlichen Zusage bestehen. |

### Vorladen, Ersatz und Unterzahl

| ID | Prüfung | Ausgangslage und Handlung | Erwartetes Ergebnis |
| --- | --- | --- | --- |
| AK-10 | B, P | Von Bens zwei Tabs hat einer den Clip geladen, der andere meldet nach Wiederholung einen Fehler. Meldungen in beiden Reihenfolgen zustellen. | Der Platz bleibt bis zur Behebung oder zum Wegfall des fehlerhaften Tabs unbereit. Die Meldung des funktionierenden Tabs verhindert einen Ersatzverbrauch wegen dieses Platzes. Zwei Tabs derselben Person reichen nie für einen gemeinsamen Countdown. |
| AK-11 | B, P | Lena und Ben sind spielbereit, Carla bleibt online und bestätigt beim Vorladen weder Erfolg noch Fehler. Nach 14,999 und 15 Sekunden prüfen. | Vor der Grenze kein erzwungener Start. Ab der Grenze kann der Host warten oder mit Lena und Ben starten. Ohne Hostentscheidung läuft bei weiterhin ausstehender Bestätigung kein automatischer Start. Carla kann später einsteigen. |
| AK-12 | B, P | Ben meldet einen Fehler. Er lädt erfolgreich nach, während Carla noch lädt. Eine zuvor vorbereitete Ersatzanforderung trifft erst danach ein. | Betroffene Person und Wiederholung sind sichtbar. Kein Austausch wegen des behobenen Fehlers. Kennung, Optionen, Vorrat, Punkte und geplante zehn Runden bleiben erhalten. |
| AK-13 | B, P | Ben scheitert auch beim erneuten Laden. Zuerst handelt ein Gast, dann fordert der Host parallel zweimal Ersatz an. Separat eine serverseitig fehlende Datei prüfen. | Nur ein wirksamer Austausch. Bei fehlender Datei unmittelbar zulässig. Gleiche Rundennummer und Punkte, neue Kennung und gemeinsame Optionen. Alle laden neu. Verspätete Ladeerfolge und Tipps zur alten Kennung bleiben wirkungslos. |
| AK-14 | B, P | Auch der Ersatzclip scheitert auf Carlas Gerät, in einer Variante auf mehreren Geräten. Mindestens zwei andere Plätze sind spielbereit. | Kein weiterer Ersatz in dieser Rundennummer. Nach der Vorladeregel kann die Gruppe mit mindestens zwei Spielbereiten fortfahren. Betroffene behalten ihren Platz. Nach dem Countdown ist jeder Austausch ausgeschlossen. |
| AK-15 | P, B | Mit genau zehn geeigneten Songs starten. Vor dem ersten Countdown einen zulässigen Ersatz verbrauchen. Außerdem einen bereits teilweise gespielten, fast erschöpften Vorrat prüfen. | Die Partie zeigt neun mögliche Runden bzw. die jeweils noch erreichbare Gesamtzahl mit Begründung. Die restlichen Songs spielen genau einmal. Bereits vergebene Punkte bleiben erhalten. Nach der letzten spielbaren Auflösung ist das Finale erreichbar. |
| AK-16 | B, P | Bei nur zwei Personen fällt Ben eine Sekunde vor dem bereits angekündigten Start bzw. während der Musik aus. Lena trifft. | Die angekündigte Runde läuft und wird regulär gewertet. Lena darf keine weitere Runde allein starten. Nach Bens Rückkehr und erneutem Vorladen kann ein gemeinsamer Countdown stattfinden. |
| AK-17 | B, P | Lena bleibt als einzige Spielbereite zurück, wahlweise wegen eines Offline-Gasts oder wegen eines online gebliebenen Hosts ohne Ton. Bei 59,999 und 60 Sekunden prüfen; separat Ben kurz vor Ablauf zurückkehren lassen. | Erst ab 60 Sekunden durchgehender Unterzahl darf Lena auch ohne Hostrolle warten oder das Finale wählen. Eine offene Eingaberunde entfällt ohne Punkte. Ein vor Abschluss angenommener Treffer bleibt gewertet. Zwei Spielbereite heben das Sonderrecht auf. |
| AK-18 | B, P | Der einzige Ersatzclip scheitert bei allen. Einmal hat noch keine Runde stattgefunden, einmal ist bereits eine Runde ohne Treffer abgeschlossen, einmal gibt es Punkte. | Kein automatischer zweiter Ersatz. Ab 60 Sekunden durchgehender Unterzahl entscheidet bei null Spielbereiten der anwesende Host. Bei Abbruch vor der ersten abgeschlossenen Runde: Lobby, alle unbereit. Sonst Finale mit bisherigem Stand, auch bei 0:0. |

### Synchronisation und Wiedereinstieg

| ID | Prüfung | Ausgangslage und Handlung | Erwartetes Ergebnis |
| --- | --- | --- | --- |
| AK-19 | B, Z | Zwei unabhängige Browser sind vollständig vorbereitet. Einen regulären Start und den nächsten gemeinsamen Start messen. | Ab Ankündigung mindestens drei Sekunden Vorlauf. Im kontrollierten lokalen Test liegt der geplante Start jedes Fensters weniger als 350 ms vom Serverziel und die beiden Starts weniger als 300 ms auseinander. Felder öffnen mit dem Ton; die bestehende Messtoleranz beträgt höchstens 20 ms davor und weniger als 300 ms danach. |
| AK-20 | B, Z | Statusabrufe in jeder Phase messen, dann eine Antwort über den Rundenstart hinaus zurückhalten. Währenddessen einen Tipp oder eine Änderung senden. Eine ältere Antwort nach der Auflösung zustellen. | Beim Raten regulär 300–500 ms Abstand, sonst über 500 ms, auch im Countdown. Höchstens eine laufende Statusabfrage je Fenster. Geplanter Ton und Absenden funktionieren trotz ausstehender Abfrage. Die alte Antwort startet weder Ton noch Tippfelder neu. |
| AK-21 | Z, B | Ausschließlich langsame, plausible Antworten mit etwa 1.200 ms Laufzeit simulieren. Der Clip ist geladen und der angekündigte Start ist bekannt. Danach schnellere Messungen liefern. | Die verfügbare Schätzung wird für eine Planung verwendet. Kein pauschales Warten auf die erste Antwort der Phase „Hören und Raten“. Bei bereits vergangenem Ziel Einstieg mit korrektem Schleifenversatz. Eine bessere spätere Messung erzeugt keine zweite Tonquelle. |
| AK-22 | Z, P | Ein Fenster hört den Clip durch Schätzfehler 200 ms zu früh und gibt etwas ein. Den Stand vor und nach dem offiziellen Start prüfen. | Eingabe ist lokal möglich und bleibt erhalten. Kein Treffer und keine Wertung vor dem offiziellen Start. Eine weiterhin gültige Eingabe wird ab Start für genau diese Runde erneut übermittelt. Serverannahme bestimmt die Zeit. |
| AK-23 | B, Z | Nach 8,5 Sekunden einer 15-sekündigen Zeitrunde mit vier Sekunden Cliplänge neu laden. Vorher einen gesicherten Tipp setzen. | Nach aktuellem Status und Tonfreigabe derselbe Platz und Stand, Abspielposition 0,5 Sekunden und 6,5 Sekunden Restzeit zum Messzeitpunkt. Bei einem exakten Vielfachen der Länge ist die Position null. Weder Ton noch Antwortzeit starten als neue Runde. |
| AK-24 | B, Z | Ben verliert Verbindung und Ton. Lena löst eine Eingaberunde. Ben aktiviert den Ton, während die erste frische Statusantwort noch zurückgehalten wird. Zusätzlich einen alten Dekodiervorgang erst nach der Auflösung beenden. | Bis zum frischen Stand weder neue Tonquelle noch freies Tippfeld. Danach direkt Auflösung. Auch nach erneutem Laden kein Abruf oder Abspielen des beendeten Clips. Keine zweite Gutschrift. |
| AK-25 | B, P | Ben öffnet bei laufender Musik einen zweiten Tab ohne Ton. Danach Ton aktivieren und in beiden Fenstern unterschiedliche Änderungen vornehmen. | Der erste Tab bleibt spielbar. Der zweite darf erst nach eigener Freigabe und frischem Rundenstand raten. Die letzte rechtzeitig angenommene Änderung gilt für den gemeinsamen Platz. Beim nächsten Vorladen zählen alle verbundenen Fenster. |

### Wertung in beiden Rundenarten

**AK-26 · B, P – „Nachtbus“ in zwei unabhängigen Browsern.** Dieser Ablauf ersetzt den bisherigen gemischten Sofortgewinn als Referenzfall.

1. Lena erstellt den Raum. Ben tritt per kopiertem Link bei. Beide sehen Titel A/B/C/D, Interpret als Eingabe, Jahr aus, 15 Sekunden Antwortzeit. Beide testen den Ton und werden bereit. Der Start erfolgt nach dem automatischen Lobby-Timer, Vorladen und Countdown.
2. Der Test verwendet „Nachtbus“ von „Neonhafen“ (2014). Der aktuelle Democlip dauert rund 4,58 Sekunden. Beide Geräte hören denselben Clip, sehen dieselben vier Titel und ab dem ersten Ton die freigeschalteten Felder.
3. Ben wählt „Nachtbus“ und schreibt eine falsche Band. Sein eigener Speicherstatus wird sichtbar. Weder Ben noch Lena erfährt, ob etwas richtig ist. Nach dem ersten Schleifendurchlauf bleiben Auswahl, Eingabe und 0:0 erhalten.
4. In der zweiten Schleife, beispielsweise bei Sekunde 6, wählt Lena „Nachtbus“ und trägt „ neonhafen “ ein. Der Stand wird gesichert. Die Musik läuft auch nach diesem vollständigen Treffer weiter, die Gruppe sieht weiterhin 0:0.
5. Bei Ablauf nach 15 Sekunden stoppen beide Geräte die Musik und sperren Änderungen. Die Auflösung nennt Lena, den Titel, die Band, 2014, zwei Punkte und den Stand 2:0. Ben sieht privat „Falsch“. Eine erst jetzt eintreffende Korrektur verändert weder das Ergebnis noch die nächste Runde.
6. Variante: Bens Korrektur wird bereits bei Sekunde 9 angenommen. Lena bleibt ab Sekunde 6 richtig und erhält weiterhin allein zwei Punkte. Ben sieht privat „Richtig, aber zu spät“. Nach Neuladen bleibt der Stand 2:0 ohne erneute Wiedergabe. Nach der Mindestanzeige startet Lena den nächsten gemeinsamen Durchgang.

| ID | Prüfung | Ausgangslage und Handlung | Erwartetes Ergebnis |
| --- | --- | --- | --- |
| AK-27 | P, B | Ben vollständig richtig bei Sekunde 3, falsch bei 7, erneut richtig bei 12. Lena vollständig richtig ab 9. Separate Variante: Ben wechselt bei 7 lediglich auf einen gültigen Alias. | Im ersten Fall gewinnt Lena mit 9 vor 12. Bei durchgehend richtigem Aliaswechsel behält Ben die 3 und gewinnt. Gleichwertige Änderungen an Leerzeichen und Großschreibung erhalten den Zeitpunkt ebenfalls. |
| AK-28 | P, Z | Bei einer 15-Sekunden-Frist Annahmen bei 14,999, 15,000 und 15,001 Sekunden prüfen. Verbindung nach rechtzeitiger Annahme unterbrechen und die Bestätigung verzögert zustellen. | Nur die vor Ablauf angenommene Änderung zählt. Kein Nachlauf. Eine rechtzeitige Annahme bleibt trotz später Bestätigung oder Offline-Status gültig. Eine unbestätigte Änderung sieht bis zur Klärung nicht wie eine gesicherte aus. |
| AK-29 | B, P | Alle sechs Zeitvorgaben prüfen. Bei reiner Auswahl früh alle vier Optionen durchklicken, einen richtigen Zwischenstand löschen oder falsch ändern. Alle bereits nach zwei Sekunden fertig; separat gar keine Antwort. | Kein vorzeitiges Ende und kein Hinweis auf Richtigkeit. Je Platz zählt der letzte Stand. Ein gelöschtes Pflichtfeld ergibt „Unvollständig“, ein falscher Endstand „Falsch“. Ohne Treffer folgt bei Ablauf die Auflösung mit null Punkten und ohne Sieger. |
| AK-30 | B, P | Nur Erscheinungsjahr als Eingabe aktivieren. Ben gibt zweimal falsche Jahre ein. Mehrere Schleifen und in der Zeitprüfung 120 Sekunden verstreichen lassen. Lena gibt das korrekte Jahr ein. | Kein Antwortzeitlimit. Nur Ben sieht jeweils „Noch nicht richtig“. Jahr, Tonquelle und 0:0 bleiben erhalten. Der erste richtige Tipp beendet sofort die Runde, stoppt den Ton auf beiden Geräten und ergibt 1:0. |
| AK-31 | K, P, B | Titel, Band und Jahr als Eingabe. Zunächst jeweils nur Teilmengen richtig abgeben. Dann für „Nachtbus“ alle drei gemeinsam mit „Nacht Bus“, „Neon Hafen“ und „2014“. Führende, nachgestellte und mehrfache Leerzeichen, Großschreibung sowie verkürzte und abweichende Jahreswerte variieren. | Keine Übernahme früherer Teiltreffer, keine Teilhinweise. Zulässige Schreibweisen und Aliase zählen; das Jahr muss exakt vierstellig stimmen. Nur der vollständige erfolgreiche Versuch ergibt drei Punkte. |

### Parallelität, Raumtrennung und Ergebnissicherheit

| ID | Prüfung | Ausgangslage und Handlung | Erwartetes Ergebnis |
| --- | --- | --- | --- |
| AK-32 | P, B | In einer Eingaberunde zwei richtige Tipps aus unabhängigen PHP-Prozessen für dieselbe Runde gleichzeitig freigeben. Den Gewinnaufruf und einen Doppelklick wiederholen. Beide Personen laden den Stand neu. | Genau ein angenommener Sieger, die andere Abgabe trifft auf die geschlossene Runde. Summe der neu vergebenen Punkte entspricht einmal der Kategorienzahl. Beide sehen denselben Sieger, dieselbe Auflösung und dasselbe Ende. |
| AK-33 | P, B | In einer Zeitrunde zwei richtige Antwortstände mit demselben Serverzeitstempel akzeptieren. In einem zweiten Durchlauf die Annahmereihenfolge vertauschen. Am Fristende konkurrieren zwei Statusabrufe und eine zu späte Änderung. | Vor Ablauf kein öffentlicher Treffer. Bei gleichem Trefferzeitpunkt gewinnt jeweils die zuerst angenommene Person. Genau eine abgeschlossene Wertung und eine Gutschrift; die späte Änderung bleibt wirkungslos. Auch der erste Abruf deutlich nach Ablauf ergibt dieselbe Wertung. |
| AK-34 | P, Z | Eine bereits angenommene ältere Änderung erneut zustellen, gleichzeitig zweimal weiterschalten, danach einen richtigen Tipp mit der alten Rundenkennung bzw. aus der vorigen Partie senden. | Kein Rücksprung zu einem überholten Stand. Höchstens ein Wechsel. Keine Änderung an Optionen, Startzeit, Punktestand oder Phase der Folgerunde durch alte Nachrichten. |
| AK-35 | B, P | Zwei Räume mit getrennten Personen und einem gleichlautenden Spitznamen betreiben. Die öffentlichen Schnittstellen aus Sicht von Mitglied, Nichtmitglied, Gast und Host prüfen. | Jeder Raum entwickelt sich unabhängig. Nur zugelassene Aktionen und Clips der zutreffenden Runde sind verfügbar. Der Host erhält keine Vorablösung. Private Tipptexte, fremde Speicherstände und die richtige Optionszuordnung fehlen in fremden Antworten. |
| AK-36 | P | In der Testdatenbank einen Raum über die Inaktivitätsgrenze altern lassen, einen weiteren aktiv halten und einen zuvor ruhenden unmittelbar vor der Bereinigung aktualisieren. | Die Bereinigung entfernt nur den weiterhin abgelaufenen Raum samt abhängigen Daten. Aktive und zurückgekehrte Gruppen behalten Plätze, Antworten und Punkte. |
| AK-37 | B, P | Host möchte 124 ms nach dem Treffer bzw. nach 4,999 Sekunden weiterschalten. Gast ruft während der Auflösung keinen Status ab. Ab fünf Sekunden wirksam wechseln. | Zu frühe Aktionen werden abgewiesen. Der Gast kann die vorherige Auflösung nachlesen. Die Lösung der laufenden Runde bleibt verborgen; ein gespeicherter alter Clip läuft nicht wieder an. |
| AK-38 | B, P | Reguläre Partie mit zehn unterschiedlichen Songs und verkürzte Partie abschließen. Einzelnen Spitzenplatz, positiven Gleichstand und ausschließlich null Punkte prüfen. Vor und ab zehn Sekunden Revanche auslösen. | Korrekte Rangliste, gegebenenfalls „Geteilter Sieg“ bzw. „Kein Sieg“. Revanche bleibt vor zehn Sekunden gesperrt und ist danach nur durch den Host möglich. |
| AK-39 | B, P | Ben verpasst das Finale und kommt in der Revanche-Lobby zurück. Carla tritt neu bei. Bereitschaft neu bestätigen und neue Partie beginnen. | Ben sieht die alte Rangliste und letzte Auflösung, Carla sieht beides nicht. Alle starten im selben Raum mit denselben Regeln, null Punkten und neuer Bereitschaft. Mit Beginn der neuen Partie endet der Zugriff auf die alten Ergebnisse. |

### Katalog, Oberfläche und Betrieb

| ID | Prüfung | Ausgangslage und Handlung | Erwartetes Ergebnis |
| --- | --- | --- | --- |
| AK-40 | K, P, B | 40 ansonsten geeignete Songs, davon zwei mit verräterischen Metadaten und einer ohne eindeutige Auswahl. Separat neun geeignete Songs, anschließend Korrektur auf zehn. | Mit 37 geeigneten Songs ist der Start möglich. Bei neun keine Partie und kein wiederholter Starttimer. Die Gruppe sieht den Mangel, nur der Betreiber Details. Nach Regeländerung oder bewusster Prüfung, erfolgreicher Korrektur und neuen Zusagen ist der Start mit zehn möglich. |
| AK-41 | K, P | Dieselbe Aufnahme mehrfach anbieten, dazu zwei Ausschnitte, eine Liveversion mit identischen Angaben sowie andere Aufnahmen mit abweichendem Jahr oder Interpreten. | Keine Doppelzählung derselben Aufnahme, Datei oder identischer Kombination aus Titel, Interpret und Jahr. Tatsächlich unterschiedliche Aufnahmen mit unterscheidbaren Angaben bleiben wählbar. Keine Wiederholung innerhalb einer Partie. |
| AK-42 | K, B | Für Titel und Interpret überlappende Aliase, typografische Varianten und „Café“ einmal mit zusammengesetztem und einmal mit getrenntem Akzent anbieten. | Keine zwei gleichwertigen Optionen auf einem Feld. Genau vier unterschiedliche neutrale IDs und genau eine gültige Lösung je Kategorie. Bei fehlenden Alternativen entfällt der Song. Reihenfolge pro Kategorie unabhängig gemischt und zwischen Geräten identisch. |
| AK-43 | K | Katalog mit Aufnahmen aus nur einem Jahr und Variante mit dem laufenden Jahr. Jahresauswahl erzeugen. | Vier verschiedene Jahreszahlen, genau eine richtig, Abweichung höchstens fünf Jahre, keine Zukunftsjahre. Die drei Alternativen benötigen keinen eigenen Katalogeintrag. |
| AK-44 | K, H | Gültige WAV- und MP3-Dateien, abgeschnittene Dateien, WAV mit Titel, MP3 mit Titel, Künstler oder Cover, ungültige Dateinamen und falsches Katalogformat prüfen. | Nur geeignete lokale Dateien zählen. Enthaltene Lösungsdaten schließen die Datei aus. Eine eingehüllte Liste darf die Paketprüfung ebenso wenig bestehen wie die Laufzeitprüfung. |
| AK-45 | K, B | Dieselbe gültige Video-ID als Watch-, Kurz-, Embed-, Live- und Shorts-Link anbieten. Vor, während und nach der Runde beobachten. Zusätzlich einen ungültigen Link prüfen. | Vor der Auflösung kein Link oder externer Abruf. Alle unterstützten gültigen Varianten werden danach einheitlich anklickbar. Ungültige Links fehlen. Kein Spielraum-Link als Referrer und keine externe Audioquelle. |
| AK-46 | B, H | Beide Spielweisen mit Tastatur und bei schmalem Fenster mit eingeblendeter Bildschirmtastatur bedienen. Ton blockieren und per Aktion wieder aktivieren. | Felder, Auswahl, Fokus, Zeitangaben, Speicherstatus und erforderliche Schaltflächen bleiben bedienbar und beschriftet. Rückmeldungen sind ohne Farberkennung verständlich. Lokale Lautstärke verändert keinen anderen Platz. |
| AK-47 | H, B, K | Lokal Typprüfung, automatisierte Tests, Produktionsbuild und Paketierung ausführen. Archiv in eine leere Testumgebung entpacken, Schema importieren und Demo zu zweit spielen. | Installation mit dokumentierten Voraussetzungen reproduzierbar. Mindestens zwölf eigenständige Demomelodien; alle mitgelieferten Clips passen zum Katalog. Private Bestandteile liegen außerhalb des Dokumentstamms. Keine echten Zugangsdaten im Paket. Der Produktionsbrowser lädt Spielmedien ausschließlich vom Spielserver. |
| AK-48 | H | Nach ausdrücklich autorisiertem Upload mit zwei unabhängigen Browsern auf der echten ISPConfig-Domain per Einladung beitreten und eine Runde spielen. Netzwerk, Ton und Rechte prüfen. | HTTPS, PHP-FPM, Datenbank, private Dateileserechte und lokale Cliplieferung funktionieren. Beide Browser erhalten erfolgreiche Audioantworten derselben Domain. Ein privater Katalog ist nicht öffentlich abrufbar. Reale Mobilgeräte und gegebenenfalls der optionale Website-Zugangsschutz sind getrennt protokolliert. |

## Feedback aus dem ersten Spieltest

Die folgenden Regeln sind **verbindliche Arbeitsannahmen für diese Umsetzung** der Tickets 38–43. Bei Widerspruch hat diese Ergänzung Vorrang vor den bisherigen Festlegungen dieser Spezifikation, den betroffenen Erwartungen in AK-01 bis AK-48, dem [Glossar](../../GLOSSARY.md) und [ADR 0003](../../docs/adr/0003-antwortstand-und-wertung-in-zeitrunden.md). Die übrigen Anforderungen und Prüfungen gelten weiter. Für die Abnahme gelten die verlinkten Ticket-Checklisten zusammen mit den jeweiligen Präzisierungen.

### [Ticket 38: Starttimer als Host überspringen](issues/38-host-sofortstart.md)

Der aktuelle Host kann den Lobby-Starttimer mit „Jetzt starten“ überspringen, sobald mindestens zwei verschiedene Personen online und alle Anwesenden bereit sind. Der Server prüft dabei dieselben Startvoraussetzungen und den Musikkatalog wie beim automatischen Start. Ohne Klick bleibt der automatische 15-Sekunden-Starttimer unverändert. Vorladen und gemeinsamer Countdown laufen wie bisher.

### [Ticket 39: A/B/C/D nur einmal je Kategorie wählen](issues/39-erste-abcd-auswahl-festschreiben.md)

Die erste vom Server bestätigte A/B/C/D-Auswahl je Platz, aktiver Kategorie und Runde kann weder geändert noch zurückgenommen werden. Das gilt auch über mehrere Spielfenster und beim Wiedereinstieg. Freitext bleibt in Zeitrunden bis zum Fristende änderbar. Der Speicherstatus bleibt sichtbar; vor der Auflösung geben Oberfläche und API keine Hinweise auf Richtigkeit.

### [Ticket 40: Teilpunkte je Kategorie](issues/40-teilpunkte-je-kategorie.md)

Bei regulärer Auflösung erhält jede Person genau einen Punkt je richtiger aktiver Kategorie ihres letzten vom Server angenommenen Tipps, auch wenn eine andere Person vollständig getroffen hat. Falsche, fehlende und inaktive Antworten geben keine Punkte. Frühere Versuche werden nicht zusammengezählt. Der früheste vollständige Treffer entscheidet weiterhin den Rundensieg, ohne Bonuspunkte. Ohne vollständigen Treffer kann es Teilpunkte geben, aber keinen Rundensieg.

Die Zeitrunde läuft bis zum Ende der vollen Antwortzeit. Für den Rundensieg zählt weiterhin der früheste durchgehend richtige Antwortstand, der bei Fristende noch gilt. Bei gleichem Trefferzeitpunkt entscheidet die Annahmereihenfolge des Servers. Die reine Eingaberunde endet beim ersten angenommenen vollständigen Treffer und wertet für jeden Platz den letzten vom Server angenommenen Tipp. Vor der Auflösung gibt es keine Teilhinweise oder Teilpunkte. Abgebrochene Durchgänge bleiben ungewertet. Bereits bestätigte Wertungen und Punktestände werden nicht rückwirkend neu berechnet.

### [Ticket 41: Über Logo und Schriftzug zur Startseite wechseln](issues/41-logo-und-schriftzug-zur-startseite.md)

Beide Teile der Wortmarke, Logo und Schriftzug, führen zur Startseite mit „Raum erstellen“ und „Beitreten“ ohne den Parameter `raum`. Der laufende Clip endet im navigierenden Spielfenster. Raum, Platz und Spielstand bleiben gemäß den bestehenden Wiedereinstiegsregeln erhalten.

### [Ticket 42: Genre, Playlist und Songmix](issues/42-genres-und-playlists-auswaehlen.md)

Der Host wählt in der Lobby aus vier Modi: ein Genre, eine Playlist, Mix aus mehreren ausgewählten Playlists oder „Mix aus allen“ als Voreinstellung. Genres und Playlists stammen aus lokalen Katalogdaten. „Mix aus allen“ funktioniert auch ohne Zuordnungen; Demo und eigener Katalog bleiben getrennt. Die Auswahl gilt für die gesamte Partie und erfordert bei einer wirksamen Änderung erneute Bereitschaft.

Beim Playlist-Mix wird zufällig und ohne Quoten aus dem gemeinsamen Vorrat der ausgewählten Playlists gezogen. Ein Song in mehreren dieser Playlists zählt nur einmal. Reguläre Clips und Ersatzclips kommen aus dem gewählten Vorrat; kein Song wird innerhalb derselben Partie wiederholt. Die Katalogprüfung verlangt mindestens zehn unterschiedliche spielbare Songs aus dem gewählten Vorrat.

### [Ticket 43: Tippfehler bei Songtitel und Interpret tolerieren](issues/43-tippfehler-bei-titel-und-interpret.md)

Bei Freitext für Titel und Interpret bleiben Unicode- und Leerraumnormalisierung, Vergleich ohne Groß- und Kleinschreibung (Casefolding) sowie gepflegte Aliase erhalten. In beiden Rundenarten zählen auch kleine eindeutige Buchstabenfehler. Mehrdeutige und deutlich falsche Antworten bleiben falsch. Das Jahr muss weiterhin exakt vierstellig stimmen; bei A/B/C/D zählt nur die korrekte Options-ID.

## Out of Scope

- Eigener Videochat, Bildschirmfreigabe, Geräteübergabe, Musikzeitleiste, Pause, Zurückspulen und externe Streaming- oder Ersatzdienste.
- Spielerkonten, öffentliche Vermittlung von Mitspielern, nachträglicher Neueinstieg fremder Personen in eine laufende Partie und ein dauerhaftes Archiv vergangener Spiele.
- Separate Moduswahl zusätzlich zu den Antwortformaten, Teilpunkte, mehrere Rundensieger, vorzeitige Auflösung einer Zeitrunde, beliebiges Überspringen gesunder Songs und zusätzliche Zeit durch Wiederverbinden.
- Ein zusätzliches Administrationsportal für Musikuploads, eine Umstellung der Hosting-Architektur oder eine grundlegende Umstrukturierung des Projekts allein aufgrund von Wartbarkeitshinweisen.
- Diese Veröffentlichung im lokalen Tracker umfasst die Spezifikation. Implementierung, Änderung bestehender Tests, Ticketanlage, Git-Veröffentlichung und Deployment benötigen eigene Aufträge.

## Further Notes

### Ablösung bisheriger Vorgaben und Testannahmen

Die Zeilennummern beziehen sich auf den ursprünglichen Spielauftrag. „Ersetzen“ bezeichnet das erwartete Verhalten bei der künftigen Umsetzung. Bestehende Tests bleiben für diese Spezifikation unverändert. Enthält ein Test sowohl weiterhin gültige als auch überholte Erwartungen, bleibt die gültige Prüfung erhalten.

| Bisherige Vorgabe oder bestehender Test | Verbindliche Änderung und Abnahmenachweis |
| --- | --- |
| Z. 5–7, 59–62, 89–99: unbegrenzt raten, per Button absenden, nach Fehlversuchen erneut versuchen und bei Treffer sofort auflösen | Gilt für reine Eingaberunden. Bei jeder Auswahlkategorie wird bis zur festen Frist ein änderbarer Stand gespeichert. Bewertung erst am Ende. Die alleinige volle Gutschrift bleibt erhalten. AK-26 bis AK-33. |
| Z. 30–47: „alle bereit“, Host startet; bisheriger Startknopf und Startaktionen in Browser-, PHP- und Wiedergabetests | Automatischer 15-Sekunden-Timer mit mindestens zwei Online-Personen und allen Anwesenden bereit. Reservierte Offline-Plätze bleiben erhalten. Tests auf die automatischen Übergänge, Abbruch und erneute Zusagen umstellen. AK-02 bis AK-06. |
| Z. 44–47, 54–55, 71–77: Bereitschaft und Vorladen; bisher eine gemeinsame Clipmeldung pro Platz | Zusage pro Platz, Ton und Clip je verbundenem Fenster. Ein erfolgreicher Decoder allein genügt nicht. Der Test „only marks the player ready after producing a test tone“ behält den Testton und die Wiederholung, ersetzt aber den manuellen Spielstart. AK-05, AK-09 bis AK-12, AK-25. |
| Z. 55–65: Planung des Audiostarts; bisherige Ausnahme für langsame Verbindungen und identische Abfragerate im Countdown und beim Raten | „rejects unhealthy samples“ und „joins the loop after the confirmed start even when every room response is slow“ müssen auch mit ausschließlich plausiblen langsamen Messungen eine Startplanung zulassen. Ungültige Messungen bleiben ausgeschlossen. Der Countdown wird seltener abgefragt. AK-19 bis AK-22. |
| Wiedergabetests „opens guesses from the audio timeline“, „resumes a live rejoin“ und „invalidates a pending decode“ | Öffnen mit dem Ton, veraltete Antworten und Abbruch ausstehender Dekodierung bleiben abgedeckt. Sofortiges Falsch-Feedback und Sofortgewinn mit Auswahl durch separate Tests je Spielweise ersetzen. Vor Wiederanlauf nach Unterbrechung frischen Stand abwarten. AK-19, AK-23 bis AK-26, AK-30. |
| Z. 68–70: Ersatz vor dem Countdown; PHP-Test ersetzt auch nach erfolgreicher Wiederholung. Der bisherige „Nachtbus“-Test wechselt gesunde Clips zur Songauswahl. | Nur ein berechtigter, noch erforderlicher Austausch pro Rundennummer. Einen reproduzierbaren Testkatalog oder eine vorgegebene Testreihenfolge nutzen. Den PHP-Fall nach erfolgreichem Nachladen als abgewiesenen Austausch prüfen. AK-10 bis AK-15, AK-26. |
| Z. 71–77: Wiedereinstieg und Vertretung; PHP-Test startet mit einer einzigen Online-Person und verweigert der zurückgekehrten Gründerin die Leitung | Mindestens zwei spielbereite Plätze beim Planen des Countdowns. Für einen erfolgreichen Start trotz Offline-Platz mindestens drei belegte Plätze vorsehen. Der Gründer erhält sofort die Leitung zurück. Der Browserfall „the host can free an offline seat“ braucht zusätzlich die bewusste Bestätigung und den geschützten Gründerplatz. AK-06 bis AK-09, AK-16 bis AK-18. |
| Z. 81–88, 114–127 und bisherige Anleitung: alle Auswahloptionen aus dem Katalog, Originaldateien durch Betreiber vorbereitet | Jahresalternativen dürfen passende Nachbarjahre außerhalb des Katalogs sein. Katalogprüfung um Unicode-Gleichwertigkeit, doppelte Aufnahmen, inhaltliche Metadaten und Darstellung gültiger Videolinks ergänzen. Tests für vier eindeutige Optionen, harmlose technische Tags, Aliase und exakte Jahre beibehalten. AK-40 bis AK-45. |
| Z. 99–102: nach Treffer weiter, Finale und Revanche; bisheriges sofortiges Weiterschalten in PHP und Browser | Fünf bzw. zehn Sekunden Mindestanzeige, gespeicherte letzte Ergebnisse und Zugriffsgrenzen beachten. Prüfungen für zehn unterschiedliche Songs, Punktesumme, gemeinsame Revanche und Raumtrennung behalten. AK-34, AK-37 bis AK-39. |
| Z. 135–138, 159–163: bisheriger PHP-Paralleltest mit gemischtem Tipp nach 120 Sekunden, genau einem Sofortgewinn und einer geschlossenen Antwort | Die bisherige Sofortauswertung und die lange offene Frist mit reiner Eingabe prüfen. Für Auswahl und Mischformate eine unabhängige Konkurrenzprüfung auf gespeicherte Änderungen, gleichen Trefferzeitpunkt und genau eine Auswertung bei Ablauf ergänzen. AK-27 bis AK-34. |
| Z. 139–143: „Tipp abgeben“ auf kleinen Bildschirmen, bestehende Audio-Prüfung erwartet mehrere Bedienelemente inklusive Absenden | Erreichbarer Button in Eingaberunden. Zeitrunden zeigen Restzeit und Speicherstatus. Die Startprüfung muss auch ein einziges aktives Antwortfeld ohne Absende-Button erfassen. AK-19, AK-29, AK-46. |
| Z. 165–173: „Nachtbus loops after a wrong tip; the right mixed tip stops both browsers and scores only once“ | Die private Sofortmeldung für Ben und der Musikstopp bei Lenas Eingabe in der zweiten Schleife entfallen. Schleife, Leerzeichen, 2:0, verspäteter Tipp, Neuladen und nächster gemeinsamer Start bleiben Teil von AK-26. |
| „Pure year mode keeps the same audio“ und „Concurrent correct tips award one winner“ | Jahresrunde als reine Eingabe bleibt offen, die direkte Konkurrenz liefert einen Sieger. Nur Vorbereitung, Starttimer, Wartezeiten vor Weiterschalten und Revanche sowie die Prüfung des zurückgesetzten Startzustands ändern sich. AK-03, AK-30, AK-32, AK-37 bis AK-39. |
| Browserprüfung für externe Verbindungen, Funktion der Sitzungen, Raumtrennung und Bereinigung | Beibehalten. Zusätzlich lokale Medien bei allen Varianten, Zugriff auf vorige Ergebnisse und sichere Anzeige optionaler Links prüfen. AK-35, AK-36, AK-39, AK-45, AK-47 und AK-48. |

### Nachweis der 43 bestätigten Entscheidungen

Die Q-Nummern bezeichnen die Fragen aus dem Entscheidungsprotokoll. Die Nummerierung der User Stories ist unabhängig davon.

| Fragen | Fachliche Entscheidung | Abnahmefälle |
| --- | --- | --- |
| Q1, Q10, Q11, Q32 | Automatischer Starttimer, Reservierung und Ausfall während der Wartezeit | AK-03, AK-06, AK-23 |
| Q2, Q24 | Geänderte Regeln, neue Person und Neuladen setzen Bereitschaft bzw. Timer zurück | AK-04, AK-05 |
| Q3, Q18, Q27, Q35, Q39 | Unterzahl bei einer oder keiner spielbereiten Person; freiwilliges Ende | AK-16, AK-17, AK-18 |
| Q4, Q17, Q25 | Geschützter Gründerplatz, Vertretung, Rückgabe, Bestätigung der Freigabe | AK-07, AK-08 |
| Q5, Q16, Q37 | Feste Anzeigezeiten und Ergebnisse für bisherige Teilnehmer | AK-37, AK-38, AK-39 |
| Q6, Q26, Q31 | Bestmögliche Synchronität, verbindlicher Start, frühe Eingabe | AK-16, AK-19, AK-20, AK-21, AK-22 |
| Q7, Q19, Q28, Q34, Q43 | Fortbestehender Fehler, höchstens ein Austausch und Warten auf Geräte | AK-10, AK-11, AK-12, AK-13, AK-14, AK-15 |
| Q8, Q29, Q33, Q36 | Geeignete Songs, Jahresalternativen, Katalogsperre und Aufnahmen | AK-40, AK-41, AK-42, AK-43, AK-44 |
| Q9, Q12, Q13, Q15 | Zeitrunde auch bei Mischformat, Änderungen bis zur automatischen Abgabe | AK-02, AK-26, AK-29, AK-30 |
| Q14, Q20, Q21 | Alleiniger Sieg, durchgehende Richtigkeit und strikte Annahmefrist | AK-26, AK-27, AK-28, AK-32, AK-33 |
| Q22, Q23 | Kein Sieg ohne Punkte und private Rückmeldungen | AK-26, AK-29, AK-31, AK-35, AK-38 |
| Q30, Q38, Q40, Q41, Q42 | Gemeinsamer Platz und Antwortstand bei getrenntem Ton und Ladezustand | AK-09, AK-10, AK-23, AK-24, AK-25 |

### Einordnung des vollständigen Reviews

**Spezifikationsprüfung.** Die Befundnummern beziehen sich auf den Review des Ausgangsstands. Die später bestätigten Produktentscheidungen bestimmen die Abnahme.

| Befund | Konsequenz |
| --- | --- |
| 1 – verpasste Auflösung und Rangliste | Mindestanzeige und nachlesbare Ergebnisse, auch bei 124 ms schnellem Wechselversuch: AK-37 bis AK-39. |
| 2 – unbereiter Offline-Platz | Das Überspringen eines reservierten Offline-Platzes ist bewusst erlaubt. Online-Unbereite verhindern den Start: AK-03 bis AK-06. |
| 3 – Titel, Künstler oder Cover im Audiomaterial | Vor der Songwahl prüfen und betroffene Dateien aussortieren: AK-40, AK-44. |
| 4 – Freigabe eines Gastplatzes | Bestätigte Lobbyfunktion mit zehn Sekunden Kontaktverlust, Rückfrage und Gründer-Ausnahme: AK-07. |
| 5 – Neustart eines gelösten Clips | Frischer Zustand vor Wiederanlauf und Schutz vor verspäteter Dekodierung: AK-24. |
| 6 – Bereitschaft ohne Audio nach Neuladen | Neue Bestätigung und getrennte Prüfung sämtlicher Fenster: AK-05, AK-09, AK-10. |
| 7 – Warten auf Status bei langsamen Antworten | Startplanung auf Basis verfügbarer Messungen: AK-21, AK-22. |
| 8 – unnötiger Austausch nach erfolgreichem Laden | Fehler unmittelbar vor dem Austausch nochmals prüfen: AK-12, AK-13. |
| 9 – optisch identische Unicode-Antworten | Kanonische Gleichwertigkeit bei der Optionswahl: AK-42. |
| 10 – fehlender YouTube-Embed-Link | Gleiche gültige Linkformate über Katalog und Auflösung hinweg: AK-45. |
| 11 – zu häufige Statusabrufe im Countdown | Langsameres Abfragen außerhalb des Ratens: AK-20. |

**Standardsprüfung.** Die Parameterbindung aus Befund 1 gilt auch für numerische Sitzungseinstellungen. Die unterschiedlichen YouTube-Prüfungen und Katalogformate aus Befunden 2 und 3 erhalten gemeinsame, überprüfbare Verträge in AK-44 und AK-45. Für die übrigen Ermessensfragen gelten folgende Leitlinien:

- Befunde 4–6: Spielzustand, Persistenz, Bereinigung, Antwortlogik und Prüfung der Audiodateien fachlich unterscheidbar halten. Die transaktionale Wertung muss bei jeder Aufteilung erhalten bleiben.
- Befunde 7–9: Kategorien, Rundenzahl und zulässige Aktionen über Validierung, Anzeige und Server konsistent halten. Abweichungen müssen in den Abnahmefällen auffallen.
- Befunde 10–12: Ladezustand, Tonfreigabe und Bereitschaft getrennt ausdrücken. Die wirksame Spielphase muss in Überschrift, Antwortfeldern und mobiler Bedienleiste übereinstimmen.
- Befunde 13–15: Verständliche Musikparameter sowie gemeinsame Prüfungen für Audio, Punktestände und Raumaktionen sind Wartbarkeitsempfehlungen. Ein bestimmter interner Zuschnitt ist keine Voraussetzung für die fachliche Abnahme.

### Abschlussnachweis für die spätere Umsetzung

Der Abnahmebericht nennt die verwendeten Versionen und Startbefehle, geprüften Spielweisen, Anzahl erfolgreicher, fehlgeschlagener und ausgelassener Tests, Ergebnisse von Typprüfung und Produktionsbuild, Paketinhalt und offene Prüfungen. Er trennt automatisierte lokale Abnahme, manuelle Geräteprüfung und echte ISPConfig-Abnahme. Datenbanktests verwenden eine entbehrliche Testdatenbank. Eine erfolgreiche lokale Prüfung belegt weder die Konfiguration der echten Domain noch die Tonwiedergabe auf physischen Mobilgeräten. Veröffentlichung und Upload erfolgen nur nach ausdrücklicher Beauftragung.
