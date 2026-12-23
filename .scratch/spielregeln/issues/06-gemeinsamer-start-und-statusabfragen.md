# 06: Gemeinsamen Audiostart und Statusabrufe abstimmen

**What to build:** Alle hören denselben Clip möglichst gleichzeitig und können mit dem ersten Ton raten. Selbst bei einer ausstehenden Statusabfrage beginnen Wiedergabe und Tippabgabe planmäßig.

**Blocked by:** None (can start immediately)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 1

**Abnahme:** AK-19, AK-20 · **Bezug:** Q6, Q26, Reviewbefund 11

**TDD:** Die im Review gemessenen gleich kurzen Abstände in Countdown und Ratensphase als Regression festhalten. Vitest mit verzögerter Antwort und die Web-Audio-Beobachtung zweier Browser für ersten und zweiten Start nutzen.

- [x] Die Ankündigung hat mindestens drei Sekunden Vorlauf. Im kontrollierten lokalen Test liegen beide geplanten Starts jeweils weniger als 350 ms vom Serverziel und weniger als 300 ms auseinander.
- [x] Die Felder öffnen höchstens 20 ms vor und weniger als 300 ms nach dem lokalen Ton. Die Messung funktioniert auch bei nur einem Feld ohne Absende-Button.
- [x] Im aktiven Raten beträgt der reguläre Abfrageabstand 300–500 ms, in den übrigen Phasen einschließlich Countdown über 500 ms. Pro Fenster läuft höchstens eine Statusabfrage gleichzeitig.
- [x] Eine hängende Statusabfrage blockiert weder den geplanten Start noch eine Spielaktion. Nach der Auflösung können alte Antworten weder Ton noch Tippfelder reaktivieren.

## Comments

23.12.2026: Gemeinsamen Rundenstart auch bei ausstehender Statusabfrage abgesichert (Merge `4c6403e`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
