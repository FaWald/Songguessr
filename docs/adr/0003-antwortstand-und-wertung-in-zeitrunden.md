# Rundensieg und Punkte in Zeitrunden getrennt werten

Sobald mindestens eine aktive Kategorie A/B/C/D verwendet, gilt die gemeinsame Antwortzeit auch für Freitext. Rückmeldungen zur Richtigkeit gibt es erst bei der Auflösung, damit Ausprobieren keine Hinweise auf die Lösung liefert. Für den alleinigen Rundensieg zählt, seit wann der bei Fristende vollständig richtige Antwortstand ununterbrochen richtig war.

Ursprünglich blieben alle Felder bis zum Ablauf änderbar, und nur der Rundensieger erhielt Punkte. Auf Wunsch der Mitspielenden legt seit dem ersten Spieltest die erste A/B/C/D-Wahl den Tipp in dieser Kategorie fest. Punkte werden getrennt vom Rundensieg vergeben, damit auch richtige Antworten in einem unvollständigen oder nur teilweise richtigen Tipp zur Wertung beitragen.

## Antwortstand und Rundensieg

- Die Tippfelder öffnen mit dem lokalen Ton. Beginnt der Ton wegen einer ungenauen Zeitschätzung zu früh, bleibt die Eingabe erhalten und wird bei verfrühter Übermittlung ab dem offiziellen Rundenstart erneut gesendet. Erst ab diesem Zeitpunkt kann der Server sie annehmen.
- Mehrere Tabs desselben Browserprofils dürfen gleichzeitig Ton abspielen und antworten. Sie teilen einen Platz und einen Antwortstand; bei eigenen Eingaben zählt die letzte rechtzeitig angenommene Änderung unabhängig vom Spielfenster.
- Die erste vom Server angenommene A/B/C/D-Wahl je Platz, Kategorie und Runde kann weder geändert noch zurückgenommen werden. Sie bleibt über alle Spielfenster und beim Wiedereinstieg bestehen. Freitext bleibt bis zum Fristende änderbar.
- Maßgeblich ist der letzte vor Fristende vom Server angenommene Antwortstand pro Person. Jede Person sieht, welche Änderungen bereits gesichert sind; erst die Auflösung verrät, ob sie richtig waren.
- Wird der Antwortstand falsch oder unvollständig, entfällt ein früherer Trefferzeitpunkt. Akzeptierte Schreibweisen, Aliase und tolerierte Tippfehler erhalten ihn, solange alle aktiven Kategorien richtig bleiben.
- Bei gleichem Trefferzeitpunkt entscheidet die Annahmereihenfolge des Servers. Die gemeinsame Frist läuft auch dann vollständig ab, wenn alle schon eine Auswahl getroffen haben.

## Punkte bei der Auflösung

Bei regulärer Auflösung erhält jeder Platz einen Punkt je richtiger aktiver Kategorie seines letzten vom Server angenommenen Tipps. Frühere Versuche zählen nicht mit. Der Rundensieg bringt keinen Bonus. Eine Zeitrunde kann mit Teilpunkten und ohne Rundensieger enden. Abgebrochene Durchgänge bleiben ungewertet; bestätigte Spielstände werden nicht rückwirkend neu berechnet.

Die Auflösung unterscheidet privat zwischen „Richtig“, „Richtig, aber zu spät“, „Falsch“ und „Unvollständig“. Den eigenen Tipp und die Wertung je Kategorie sieht nur die betreffende Person. Die Gruppe sieht die Lösung, das Rundenergebnis, die vergebenen Punkte und den Zwischenstand.

## Beispiel

Ben und Lena wählen den Songtitel richtig; ihre A/B/C/D-Wahl bleibt verbindlich. Ben gibt bei Sekunde 3 auch den Interpreten richtig ein, trägt in diesem Freitextfeld bei Sekunde 7 eine falsche Antwort ein und korrigiert sie bei Sekunde 12. Lena liegt ab Sekunde 9 durchgehend richtig. Bei Ablauf nach 15 Sekunden gewinnt Lena mit Trefferzeitpunkt 9 vor Ben mit 12. Beide erhalten je zwei Punkte. Hätte Ben den Interpreten nicht rechtzeitig korrigiert, erhielte er nur den Punkt für den Titel.

## Abgrenzung zur bisherigen Spezifikation

Für reine Eingaberunden gelten weiterhin die sofortige Abgabe, private Rückmeldung, erneute Versuche und das Rundenende beim ersten vollständigen Treffer aus [SongGuessr-Prompt.txt](../../SongGuessr-Prompt.txt). Bei der Auflösung zählt für jeden Platz der letzte vom Server angenommene Tipp. Der bisherige Abnahmefall „Nachtbus“ mit Titelwahl und freier Bandeingabe ist eine Zeitrunde: Die Musik endet mit der Frist und der Zwischenstand wird erst dann aufgelöst.
