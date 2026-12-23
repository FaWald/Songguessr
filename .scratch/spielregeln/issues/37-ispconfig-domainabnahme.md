# 37: Abnahme auf echtem Hosting

**What to build:** Für die ausdrücklich freigegebene ISPConfig-Installation liegt ein überprüfbarer Bericht über den Betrieb mit zwei unabhängigen Browsern und realen Mobilgeräten vor.

**Blocked by:** 36 (Lokale ISPConfig-Paketabnahme) und ausdrückliche Upload-Freigabe für die konkrete Zielumgebung

**Status:** ready-for-human

**Priorität:** P2 · **Parallelgruppe:** 10

**Abnahme:** AK-48 · **Bezug:** Gesonderte Betriebsabnahme

**Freigabe:** Die Zustimmung zum Ticketplan erlaubt keinen Upload. Vor jeder Veröffentlichung muss der Betreiber die konkrete Zielumgebung und den Upload ausdrücklich freigeben. Solange diese Freigabe fehlt, bleibt das Ticket blockiert.

**Prüfablauf:** Vor dem freigegebenen Einsatz die erwarteten Ergebnisse festhalten. Nach dem autorisierten Upload mit zwei unabhängigen Browserprofilen und dem vorgesehenen Testkatalog über eine Einladung spielen. Datenbanktests mit veränderlichen Testdaten bleiben auf die entbehrliche Testumgebung beschränkt.

- [ ] HTTPS, direkte PHP-Endpunkte, PHP-FPM, Datenbankverbindung und private Leserechte funktionieren auf der Zielumgebung ohne zusätzliche Serverdienste.
- [ ] Zwei Personen treten über den Einladungslink bei, aktivieren den Ton, hören denselben Clip und sehen nach dem Raten dieselbe Auflösung und Wertung.
- [ ] Beide Browser erhalten die Audioantwort erfolgreich von derselben HTTPS-Domain. Der private Katalog ist vom öffentlichen Webbereich getrennt. Die Wiedergabe benötigt keine externe Quelle.
- [ ] Tonfreigabe, Wiedergabe und Bedienbarkeit mit Bildschirmtastatur auf echten Mobilgeräten werden gesondert festgehalten. Falls ein Website-Zugangsschutz aktiviert ist, umfasst er auch die API.
- [ ] Der Bericht trennt lokale Ergebnisse, tatsächlich geprüfte Domain, verwendete Geräte, beobachtete Abweichungen und noch offene Punkte. Ungeprüfte Fälle bleiben als solche gekennzeichnet.

## Comments

23.12.2026: Voraussetzung [Ticket 36](36-ispconfig-paketabnahme.md) erfüllt (Merge `a05a8ee`, [lokale Abnahme](../abnahme.md) nach den Review-Korrekturen `0f8aeb6`). **AK-48 bleibt blockiert:** Es fehlen die ausdrückliche Freigabe des Betreibers, ein konkretes ISPConfig-Ziel mit Domain und reale Mobilgeräte für die gesonderte Prüfung aus [Ticket 35](35-mobile-bedienung-und-tastatur.md). Weder Upload noch Deployment wurden autorisiert oder durchgeführt. Alle Prüfungen auf der Domain und den Geräten stehen aus.
