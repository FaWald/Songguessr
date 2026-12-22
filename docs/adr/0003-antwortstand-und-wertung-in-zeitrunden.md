# Zeitrunden anhand des letzten durchgehend richtigen Antwortstands werten

Sobald mindestens eine aktive Kategorie A/B/C/D verwendet, gilt die gemeinsame Antwortzeit auch für Freitext. Alle können ihren Tipp bis zum Ablauf ändern, ohne durch sofortige Rückmeldungen die richtige Kombination ausprobieren zu können. Damit trotzdem nur der erste vollständige Treffer gewinnt, zählt, seit wann der bei Ablauf richtige Antwortstand ununterbrochen richtig war.

## Wertung

- Die Tippfelder öffnen mit dem lokalen Ton. Beginnt der Ton wegen einer ungenauen Zeitschätzung zu früh, bleibt die Eingabe erhalten und wird bei verfrühter Übermittlung ab dem offiziellen Rundenstart erneut gesendet. Erst ab diesem Zeitpunkt kann der Server sie annehmen.
- Mehrere Tabs desselben Browserprofils dürfen gleichzeitig Ton abspielen und antworten. Sie teilen einen Platz und einen Antwortstand; die letzte rechtzeitig angenommene Änderung zählt unabhängig vom Tab.
- Maßgeblich ist der letzte vor Fristende vom Server angenommene Antwortstand pro Person. Jede Person sieht, welche Änderungen bereits gesichert sind; erst die Auflösung verrät, ob sie richtig waren.
- Eine falsche oder unvollständige Änderung hebt einen früheren Trefferzeitpunkt auf. Akzeptierte Schreibweisen und Aliase erhalten ihn, solange alle aktiven Kategorien richtig bleiben.
- Bei gleichem Trefferzeitpunkt entscheidet die Annahmereihenfolge des Servers. Die gemeinsame Frist läuft auch dann vollständig ab, wenn alle schon eine Auswahl getroffen haben.
- Die Auflösung unterscheidet privat zwischen „Richtig“, „Richtig, aber zu spät“, „Falsch“ und „Unvollständig“. Die Gruppe sieht die Lösung, das Rundenergebnis und den Punktestand.

## Beispiel

Ben liegt ab Sekunde 3 richtig, wechselt bei 7 auf eine falsche und bei 12 zurück auf die richtige Antwort. Lena liegt ab Sekunde 9 durchgehend richtig. Bei Ablauf nach 15 Sekunden gewinnt Lena mit Trefferzeitpunkt 9 vor Ben mit 12.

## Abgrenzung zur bisherigen Spezifikation

Für reine Eingaberunden gelten weiterhin die sofortige Abgabe, private Rückmeldung, erneute Versuche und das Rundenende beim ersten vollständigen Treffer aus [SongGuessr-Prompt.txt](../../SongGuessr-Prompt.txt). Der bisherige Abnahmefall „Nachtbus“ mit Titelwahl und freier Bandeingabe ist dagegen eine Zeitrunde: Die Musik endet mit der Frist und der Zwischenstand wird erst dann aufgelöst.
