# 31: Katalogformat und Audiodateien prüfen

**What to build:** Paketierung und Spiel verwenden dasselbe Katalogformat. Betreiber können ungeeignete Dateien erkennen, bevor ein eingebetteter Titel, Künstler oder ein Cover die Lösung verrät.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

**Priorität:** P1 · **Parallelgruppe:** 1

**Abnahme:** AK-44 · **Bezug:** Q8, Reviewbefund 3, Standardsbefund 3

**TDD:** Die beiden nachgestellten Abweichungen zuerst festhalten: Eine WAV-Datei mit eingebettetem Titel wird akzeptiert, und ein Katalog mit zusätzlicher Objekthülle lässt sich paketieren, obwohl die Laufzeit ihn ablehnt. Die bisherigen Tests für harmlose technische Metadaten erhalten.

- [ ] Paketierung und PHP prüfen dieselbe JSON-Liste. Unlesbare oder strukturell ungültige Kataloge werden eindeutig abgelehnt.
- [ ] Nur lokale, neutrale Dateinamen und lesbare, gültige PCM-WAV- oder MP3-Dateien kommen infrage. Fehlende oder erkennbar abgeschnittene Dateien entfallen.
- [ ] WAV-Titel, Künstlerdaten, MP3-Titel und eingebettete Cover schließen die betroffenen Clips aus. Harmlose technische Angaben allein bleiben zulässig.
- [ ] Die Prüfung benennt die betroffenen Aufnahmen und Gründe nur für den Betreiber. Die Originaldateien bleiben unverändert und außerhalb des öffentlichen Webverzeichnisses.
- [ ] Der vorhandene Demokatalog lässt sich weiterhin lokal paketieren und mit den unterstützten PHP-Erweiterungen laden.
