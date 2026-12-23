# 10: Automatischer Lobby-Start

**What to build:** Sobald mindestens zwei verschiedene Personen online und alle Anwesenden bereit sind, sehen alle denselben 15-Sekunden-Starttimer. Die erste Runde beginnt automatisch mit dem Vorladen.

**Blocked by:** 01 (Testpartie reproduzierbar machen), 09 (Bereitschaft nach Reload und in mehreren Tabs)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 3

**Abnahme:** AK-03 · **Bezug:** Q1, Q10, Q11

**TDD:** Die bisherigen Startaktionen in PHP-, Browser- und Wiedergabetests auf die beobachtbare Folge Bereitschaft → Starttimer → Vorladen umstellen. Die erste Fristgrenze mit zwei unabhängigen PHP-Prozessen gleichzeitig erreichen.

- [x] Mit einer Person, zwei Fenstern derselben Person oder einem online unbereiten Platz beginnt kein Timer.
- [x] Der Server speichert einen gemeinsamen Ablaufzeitpunkt. Alle Geräte sehen die Restzeit ohne manuellen Startknopf.
- [x] Nach 14,999 Sekunden bleibt die Lobby offen. Ab 15 Sekunden prüft der Server unter der bestehenden Raumsperre Voraussetzungen und Katalog. Bei gültigem Stand entsteht genau eine Partie mit einer ersten Runde.
- [x] Parallele und verspätete Statusabrufe verschieben die Frist nicht und verbrauchen keine weiteren Songs. Die Umsetzung benötigt keinen Hintergrundprozess auf dem Hosting.
- [x] Der Starttimer gilt vor jeder Partie einschließlich Revanche. Zwischen zwei Runden beginnt direkt das Vorladen.

## Comments

23.12.2026: Automatischen Starttimer von 15 Sekunden in der Lobby integriert (Merge `e460252`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
