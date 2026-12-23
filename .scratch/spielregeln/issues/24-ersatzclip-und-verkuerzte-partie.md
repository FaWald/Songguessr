# 24: Ausgefallenen Ersatzclip und knappen Vorrat behandeln

**What to build:** Die Gruppe kann nach einem Clipausfall mit dem verbleibenden Vorrat weiterspielen. Bei einem fehlerhaften Ersatzclip erhält der Host eine nachvollziehbare Wahl, ohne weitere Songs derselben Runde zu verbrauchen.

**Blocked by:** 22 (Warten auf ein hängendes Gerät begrenzen), 23 (Ersatzclip nur bei fortbestehendem Fehler)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 5

**Abnahme:** AK-14, AK-15 · **Bezug:** Q7, Q19, Q28, Q34

**TDD:** Die vorhandene PHP-Prüfung zur verkürzten Partie mit mindestens zwei Spielbereiten durchführen. Bei genau zehn Songs mit dem ersten zulässigen Ersatz beginnen. Im Browser zusätzlich einen Fehler des Ersatzclips auf einem und auf mehreren Geräten simulieren.

- [x] Auch bei mehreren betroffenen Geräten gibt es höchstens einen Ersatz für dieselbe Rundennummer. Derselbe Ersatzclip darf erneut geladen werden.
- [x] Nach der Vorladeregel kann der Host mit mindestens zwei Spielbereiten fortfahren. Betroffene können später wieder einsteigen. Bei weniger als zwei startet kein neuer Countdown.
- [x] Aus zehn verfügbaren Songs werden bei einem verbrauchten Ersatz ohne Reserve neun mögliche Runden. Bei mehr Reserve bleibt die Partie so lang wie möglich, maximal zehn Runden.
- [x] Alle sehen den Grund und die erreichbare Gesamtzahl. Jeder übrige Song kommt höchstens einmal vor. Die bereits errungenen Punkte bleiben erhalten.
- [x] Auch bei einem erst später erschöpften Vorrat ist nach der letzten spielbaren Auflösung das Finale erreichbar. Es gibt keine externe Ersatzquelle.

## Comments

23.12.2026: Ausfall des Ersatzclips und verkürzte Partie bei knappem Songvorrat berücksichtigt (Merge `feda847`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
