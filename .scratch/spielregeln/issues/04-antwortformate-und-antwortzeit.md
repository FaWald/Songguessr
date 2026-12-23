# 04: Spielweise und Antwortzeit in der Lobby anzeigen

**What to build:** Der Host legt für jede Kategorie das Antwortformat fest. Alle Anwesenden sehen auf ihren Geräten die daraus folgende Spielweise und bei einer Zeitrunde die gewählte Antwortzeit.

**Blocked by:** None (can start immediately)

**Status:** resolved

**Priorität:** P0 · **Parallelgruppe:** 1

**Abnahme:** AK-02 · **Bezug:** Q2, Q9, Q12, Q13, Q15, ADR 0003

**TDD:** Die 27 Kombinationen über die vorhandene Regelprüfung und die PHP-API durchspielen. In zwei Browsern die Standardkonfiguration, einen Wechsel der Spielweise und unzulässige Änderungen prüfen.

- [x] Standard sind Titelwahl, Bandeingabe, Jahr aus und 15 Sekunden. Jede Kategorie erlaubt Aus, A/B/C/D oder Eingabe.
- [x] Die Regelprüfung unterscheidet 19 Zeitrunden und sieben Eingaberunden. Jede aktive Auswahl führt zur Zeitrunde. Reine Eingaberunden haben keine Antwortfrist.
- [x] Nur der Host kann in der Lobby 10, 15, 20, 30, 45 oder 60 Sekunden wählen. Die wirksamen Regeln werden gespeichert, auf allen Geräten angezeigt und bleiben während der Partie unverändert.
- [x] Alles aus, unbekannte Formate, ungültige Zeiten und unzulässige Änderungen lassen die letzte gültige Konfiguration erhalten. Die Oberfläche erklärt die Ablehnung.
- [x] Die Ermittlung der Spielweise wird an der bestehenden Regelprüfung gebündelt. Ein zusätzlicher Modusschalter entfällt.

## Comments

23.12.2026: Anzeige von Spielweise und Antwortzeit in der Lobby integriert (Merge `3b975ab`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden.
