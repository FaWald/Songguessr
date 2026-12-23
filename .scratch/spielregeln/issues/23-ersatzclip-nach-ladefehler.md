# 23: Ersatzclip nur bei fortbestehendem Fehler

**What to build:** Die betroffene Person kann den Clip erneut laden. Vor dem Countdown darf der Host höchstens einmal pro Rundennummer einen tatsächlich defekten Clip für alle ersetzen. Ein bereits behobener Fehler kostet keinen Song.

**Blocked by:** 12 (Countdown nur mit zwei spielbereiten Plätzen)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 4

**Abnahme:** AK-12, AK-13 · **Bezug:** Q7, Q34, Q43, ADR 0004, Reviewbefund 8

**TDD:** Den bisherigen PHP-Fall umkehren, der nach erfolgreichem Nachladen noch einen Austausch zulässt. Mit Ben und einer weiterhin ladenden Carla den verspäteten Host-Klick nachstellen. Zwei unabhängige Anfragen des Hosts gleichzeitig einreichen.

- [x] Betroffene und Wiederholungsmöglichkeit sind sichtbar. Nur ein fortbestehender Fehler nach erneutem Ladeversuch rechtfertigt den Austausch. Fehlt die Datei auf dem Server, darf der Host sofort ersetzen.
- [x] Fehlende Tonfreigabe, bloßes Warten, ein erfolgreicher anderer Tab desselben Platzes und ein inzwischen behobener Fehler genügen nicht. Bei Ablehnung bleiben Kennung, Optionen, Vorrat, Punkte und geplante Rundenzahl erhalten.
- [x] Rolle, Phase, Rundenzuordnung, Fehler und bisheriger Ersatzverbrauch werden unmittelbar vor dem Austausch unter der Raumsperre erneut geprüft. Ein Gast kann keinen Austausch auslösen.
- [x] Bei parallelen Anforderungen entsteht genau ein Ersatz. Nummer und Punkte bleiben gleich. Kennung, Optionen, Vorladefrist und Ladebestätigungen beziehen sich neu auf den Ersatzclip.
- [x] Alte Meldungen und Tipps bleiben wirkungslos. Der angekündigte Countdown schließt jeden Austausch aus.

## Comments

23.12.2026: Voraussetzungen für einen einmaligen Ersatzclip vor dem Countdown abgesichert (Merge `3642fc6`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
