# 33: YouTube-Link in der Auflösung vereinheitlichen

**What to build:** Ein gültiger optionaler YouTube-Link aus dem Katalog erscheint in der freigegebenen Auflösung als anklickbarer Videolink. Das Spiel selbst lädt ausschließlich lokale Musik.

**Blocked by:** None (can start immediately)

**Status:** resolved

**Priorität:** P2 · **Parallelgruppe:** 1

**Abnahme:** AK-45 · **Bezug:** Reviewbefund 10, Standardsbefund 2

**TDD:** Den reproduzierten Unterschied zwischen Watch- und Embed-Link mit derselben Video-ID vom PHP-Katalog bis zur Browseranzeige prüfen. Die bestehende Prüfung für erlaubte Navigation und unterdrückte Übermittlung der Spiel-URL beibehalten.

- [x] Watch-, Kurz-, Embed-, Live- und Shorts-Links werden für gültige HTTPS-Videos einheitlich aufbereitet. Ungültige optionale Angaben entfallen, der sonst geeignete Song bleibt spielbar.
- [x] Bis zur Auflösung enthält die Spielansicht keinen Link zur aktuellen Aufnahme. Danach erscheint genau ein anklickbarer Link für jede gültige Variante.
- [x] Es gibt keine automatische externe Navigation, Medieneinbettung oder externe Ersatzquelle. Ein bewusster Klick übermittelt weder Spiel-URL noch Raumcode als Referrer.
- [x] Die Produktivrichtlinie für Skripte, Styles, Datenabrufe und Audio derselben Herkunft bleibt wirksam.

## Comments

23.12.2026: YouTube-Links in der Auflösung vereinheitlicht (Merge `2ce6dcc`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) vom PHP-Katalog bis zur Anzeige bestanden.
