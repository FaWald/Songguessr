# 22: Warten auf ein hängendes Gerät begrenzen

**What to build:** Wenn ein verbundenes Gerät beim Vorladen keine Rückmeldung gibt, sieht die Gruppe, wer noch fehlt. Nach einer gemeinsamen Wartefrist kann der Host mit genügend Spielbereiten fortfahren oder weiter warten.

**Blocked by:** 12 (Countdown nur mit zwei spielbereiten Plätzen)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 4

**Abnahme:** AK-11 · **Bezug:** Q19, Q28

**TDD:** In drei Browserprofilen bestätigen Lena und Ben den Clip. Carla bleibt online und sendet weder Erfolg noch Fehler. Die Grenze mit kontrollierter Serverzeit und einer verspäteten Bestätigung prüfen.

- [x] Ab Beginn des Vorladens sehen alle den Ladefortschritt. Bei 14,999 Sekunden lässt sich der Start bei ausstehender Bestätigung noch nicht erzwingen.
- [x] Ab 15 Sekunden darf ausschließlich der Host mit mindestens zwei tatsächlich spielbereiten Plätzen den Countdown auslösen. Die Voraussetzungen gelten im Moment der Entscheidung.
- [x] Bei weiterhin fehlender Meldung bleibt Warten möglich. Es gibt keinen automatischen Austausch und keinen erzwungenen Start.
- [x] Bestätigen alle Anwesenden rechtzeitig oder während des Wartens, gilt der reguläre Countdown. Bei späterem Wiedereinstieg behält Carla ihren Platz und die verbleibende Spielzeit.

## Comments

23.12.2026: Fehlt nach 15 Sekunden eine Bestätigung, kann der Host warten oder mit mindestens zwei spielbereiten Plätzen starten (Merge `991fca5`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
