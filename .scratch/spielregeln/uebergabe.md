# SongGuessr – Abgestimmte Spielregeln

## Aktueller Stand vom 23.12.2026

Alle 43 Tickets sind `resolved`. Das [Feedback aus dem ersten Spieltest](spec.md#feedback-aus-dem-ersten-spieltest) und die [Review-Korrekturen dazu](review.md#review-des-feedback-updates) sind auf `integration/spielregeln` integriert. Die [finale lokale Feedback-Abnahme](abnahme.md#finale-feedback-abnahme) für `b65bee6` ist einschließlich des separaten lokalen Upgrade-Tests bestanden. Das geprüfte [ISPConfig-Paket](../../release/songguessr-ispconfig.zip) liegt lokal bereit.

**Vorheriger Stand:** Die [Spezifikation](spec.md) für die Tickets 01–36 wurde mit den Review-Korrekturen in `0f8aeb6` [lokal abgenommen](abnahme.md#abschluss-nach-dem-review-am-23-dezember-2026).

**Abgeschlossen:** [Ticket 37 – Abnahme auf echtem Hosting](issues/37-ispconfig-domainabnahme.md) wurde nach dem vom Betreiber gemeldeten Servertest geschlossen. Die einzelnen Prüfschritte und Geräte sind nicht gesondert dokumentiert.

## Feedback aus dem ersten Servertest

| Ticket | Ziel | Status |
| --- | --- | --- |
| [38](issues/38-host-sofortstart.md) | „Jetzt starten“ überspringt den 15-Sekunden-Starttimer in der Lobby. | `resolved` |
| [39](issues/39-erste-abcd-auswahl-festschreiben.md) | Jede A/B/C/D-Kategorie lässt pro Runde nur eine verbindliche Auswahl zu. | `resolved` |
| [40](issues/40-teilpunkte-je-kategorie.md) | Richtige Einzelantworten geben auch bei einem nur teilweise richtigen Tipp Punkte. | `resolved` |
| [41](issues/41-logo-und-schriftzug-zur-startseite.md) | Logo und Schriftzug „songguessr.“ führen zur Startseite. | `resolved` |
| [42](issues/42-genres-und-playlists-auswaehlen.md) | Der Host wählt ein Genre, eine Playlist, alle Songs oder mehrere Playlists. | `resolved` |
| [43](issues/43-tippfehler-bei-titel-und-interpret.md) | Freitext für Songtitel und Interpret toleriert kleine Tippfehler und ignoriert Groß-/Kleinschreibung. | `resolved` |

## Historischer Gesprächsstand vom 22.12.2026

Am 22.12.2026 wurde das Gesamtbild nach sechs Fragerunden und 43 Antworten bestätigt. `/grill-with-docs` ist abgeschlossen. Die Regeln beschreiben den abgestimmten Zielzustand. Anwendungscode und Tests blieben unverändert.

## Grundlagen

Zum Wiedereinstieg [Glossar](../../GLOSSARY.md), [Ergebnisanzeige](../../docs/adr/0001-aufloesung-beim-rundenwechsel-erhalten.md), [Hostrolle](../../docs/adr/0002-raumgruendung-und-hostrolle.md), [Wertung](../../docs/adr/0003-antwortstand-und-wertung-in-zeitrunden.md) und [mehrere Spielfenster](../../docs/adr/0004-bereitschaft-in-mehreren-spielfenstern.md) lesen. Die [ursprüngliche Spezifikation](../../SongGuessr-Prompt.txt) und der Code auf `135c5a9` beschreiben in Teilen den älteren Stand. Die Antworten unten beschreiben die gewünschte Weiterentwicklung.

## Bestätigter Stand

- **Q1–4, Q10–11, Q17, Q24–25, Q32:** Automatisch 15 Sekunden in der Lobby, sobald mindestens zwei Personen online und alle Anwesenden bereit sind. Beitritt, Rückkehr, Neuladen, „Nicht bereit“ oder Regeländerung setzen den Timer zurück. Bei Regeländerungen bestätigen alle erneut. Ein Ausfall lässt den Timer weiterlaufen, wenn zwei Bereite bleiben. Offline-Plätze bleiben für den Wiedereinstieg reserviert. Gäste nach 10 Sekunden offline nur mit Bestätigung freigeben. Geschützter Gründerplatz, Vertretung nach 25 Sekunden, sofortige Rückgabe bei Rückkehr.
- **Q5, Q16, Q22–23, Q37:** Der Host schaltet nach mindestens 5 Sekunden Auflösung bzw. 10 Sekunden Finale weiter. Ohne Punkte kein Sieg, bei positivem Gleichstand geteilter Sieg. Persönliche Tipps und Rückmeldungen bleiben privat. Letzte Auflösung und Rangliste sind in der Revanche-Lobby nur für bisherige Teilnehmer bis zum neuen Partiestart nachlesbar.
- **Q6, Q26, Q30–31:** Bestmögliche Gleichzeitigkeit; angekündigter Countdown bleibt verbindlich. Eingabe ab lokalem Ton, Annahme frühestens ab offiziellem Start. Mehrere Tabs eines Platzes dürfen gleichzeitig spielen und antworten. Es zählt die letzte rechtzeitig angenommene Änderung.
- **Q7, Q18–19, Q27–28, Q34–35:** Nach 15 Sekunden fehlender Ladebestätigung entscheidet der Host, ob er mit mindestens zwei Spielbereiten startet. Pro Runde höchstens ein Ersatzclip, auch bei mehreren Fehlern. Bei Unterzahl keine weitere Runde. Nach 60 Sekunden darf die einzige spielbereite Person freiwillig ins Finale, auch bei Tonproblemen des Hosts oder einer offenen Eingaberunde. Eine noch offene Eingaberunde bleibt dabei wertungsfrei.
- **Q8, Q29, Q33, Q36:** Nur geeignete Aufnahmen zählen. Bei weniger als zehn bleibt der automatische Start bis zu Regeländerung oder bewusster erneuter Prüfung gesperrt. Nur der Betreiber sieht detaillierte Fehler. Keine Wiederholung derselben Aufnahme oder identischer Kombination aus Titel, Interpret und Jahr. Jahresalternativen dürfen bis zu fünf Jahre abweichen und müssen im Katalog nicht vorkommen; keine Zukunftsjahre.
- **Q9, Q12–15, Q20–21:** Jede Runde mit A/B/C/D ist eine Zeitrunde, auch mit Freitext. Gemeinsame Frist ab Rundenstart, 10/15/20/30/45/60 Sekunden, Standard 15. Automatische Wertung am Ende, auch bei Offline-Status; frühester durchgehend richtiger Antwortstand gewinnt allein. Reine Eingaberunden bleiben unbegrenzt. Siehe ADR 0003.
- **Q38, Q40–43:** Alle verbundenen Spielfenster eines Platzes müssen vor dem Start Ton und beim Vorladen auch den Clip bereitstellen. Nach zehn Sekunden ohne Kontakt fällt ein Fenster aus der Prüfung. Die Zusage gilt pro Platz und eine bewusste Absage bleibt nach dem Schließen des Tabs bestehen. Ein funktionierender Tab darf in der laufenden Runde weiterspielen. Hat ein Tab den Clip geladen, rechtfertigt der Fehler eines anderen Tabs desselben Platzes beim Vorladen keinen Ersatzclip.
- **Q39:** Bei null spielbereiten Plätzen darf der anwesende Host nach 60 Sekunden durchgehender Unterzahl weiter warten oder die offene Runde wertungsfrei beenden. Nach mindestens einer abgeschlossenen Runde folgt das Finale mit den bisherigen Punkten, sonst die Lobby mit zurückgesetzter Bereitschaft.

## Review-Kontext

Vor dem Interview: 15 Standardsbefunde, 11 Spezifikationsbefunde. Zusätzlich reproduziert wurden die verpasste Auflösung bei schnellem Weiterschalten, der Neustart eines bereits gelösten Clips nach Unterbrechung und die veraltete Bereitschaft nach Neuladen. Für den Wiedereinstieg zuerst den aktuellen Rundenstand bestätigen. Die Tests liefen in einer temporären Kopie; temporäre Dienste wurden beendet und die Kopie entfernt. Es wurde nichts veröffentlicht.
