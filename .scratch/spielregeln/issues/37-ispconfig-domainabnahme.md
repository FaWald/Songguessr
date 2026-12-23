# 37: Abnahme auf echtem Hosting

**What to build:** Für die ausdrücklich freigegebene ISPConfig-Installation liegt ein überprüfbarer Bericht über den Betrieb mit zwei unabhängigen Browsern und realen Mobilgeräten vor.

**Blocked by:** 36 (Lokale ISPConfig-Paketabnahme, erledigt)

**Status:** resolved

**Priorität:** P2 · **Parallelgruppe:** 10

**Abnahme:** AK-48 · **Bezug:** Gesonderte Betriebsabnahme

**Abschluss:** Der Betreiber hat SongGuessr selbst auf dem Server getestet und das Ticket zum Abschluss freigegeben. Domain, verwendete Geräte und Ergebnisse der einzelnen Prüfschritte wurden nicht angegeben. Die ursprüngliche Checkliste bleibt als Prüfplan erhalten; die Punkte sind nicht einzeln bestätigt.

**Ursprünglicher Prüfablauf:** Vor dem freigegebenen Einsatz die erwarteten Ergebnisse festhalten. Nach dem autorisierten Upload mit zwei unabhängigen Browserprofilen und dem vorgesehenen Testkatalog über eine Einladung spielen. Datenbanktests mit veränderlichen Testdaten bleiben auf die entbehrliche Testumgebung beschränkt.

- [ ] HTTPS, direkte PHP-Endpunkte, PHP-FPM, Datenbankverbindung und private Leserechte funktionieren auf der Zielumgebung ohne zusätzliche Serverdienste.
- [ ] Zwei Personen treten über den Einladungslink bei, aktivieren den Ton, hören denselben Clip und sehen nach dem Raten dieselbe Auflösung und Wertung.
- [ ] Beide Browser erhalten die Audioantwort erfolgreich von derselben HTTPS-Domain. Der private Katalog ist vom öffentlichen Webbereich getrennt. Die Wiedergabe benötigt keine externe Quelle.
- [ ] Tonfreigabe, Wiedergabe und Bedienbarkeit mit Bildschirmtastatur auf echten Mobilgeräten werden gesondert festgehalten. Falls ein Website-Zugangsschutz aktiviert ist, umfasst er auch die API.
- [ ] Der Bericht trennt lokale Ergebnisse, tatsächlich geprüfte Domain, verwendete Geräte, beobachtete Abweichungen und noch offene Punkte. Ungeprüfte Fälle bleiben als solche gekennzeichnet.

## Comments

23.12.2026 (lokale Abnahme): Voraussetzung [Ticket 36](36-ispconfig-paketabnahme.md) erfüllt (Merge `a05a8ee`, [lokale Abnahme](../abnahme.md) nach den Review-Korrekturen `0f8aeb6`). Die Domain und physische Geräte waren nicht Teil des lokalen Laufs.

23.12.2026 (Rückmeldung des Betreibers): Servertest gemeldet und Ticket auf Wunsch des Betreibers geschlossen. Das erste Feedback der Mitspielenden ist in den [Tickets 38–43](../uebergabe.md#feedback-aus-dem-ersten-servertest) erfasst.
