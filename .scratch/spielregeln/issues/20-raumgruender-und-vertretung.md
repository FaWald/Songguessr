# 20: Raumgründer und Host trennen

**What to build:** Fällt der Host länger aus, übernimmt eine verbundene Person die Leitung. Der Raumgründer behält seinen geschützten Platz und erhält bei Rückkehr sofort wieder die Hostrolle.

**Blocked by:** 01 (Testpartie reproduzierbar machen), 05 (Plätze und Spielfenster unterscheiden)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 2

**Abnahme:** AK-08 · **Bezug:** Q4, Q17, ADR 0002

**TDD:** Den PHP-Test ersetzen, der der zurückkehrenden Gründerin die Hostrechte verweigert. Mit Lena, Ben und Carla den letzten Kontakt, die Übernahme und eine verspätete Aktion der Vertretung in API und Browsern prüfen.

- [x] Gründerzuordnung und aktuelle Hostrolle bleiben getrennt erhalten. Der Gründerplatz ist auch während der Vertretung vor Freigabe geschützt.
- [x] Nach 24,999 Sekunden ohne Kontakt bleibt Lena Host. Ab 25 Sekunden übernimmt der erste verbundene Platz in Sitzreihenfolge. Ohne verbundene Person wartet der Raum.
- [x] Solange ein Fenster des Hosts verbunden ist, findet keine Übernahme wegen eines anderen geschlossenen Fensters statt.
- [x] Bei Lenas Rückkehr wechselt die Leitung sofort zurück. Auf allen Geräten ist höchstens eine Person als Host handlungsfähig.
- [x] Eine danach eintreffende Aktion der Vertretung verändert nichts. Bereits wirksame Entscheidungen, Fristen und Punkte bleiben erhalten.

## Comments

23.12.2026: Vertretung und sofortige Rückgabe der Hostrolle an den Raumgründer integriert (Merge `1d526f7`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
