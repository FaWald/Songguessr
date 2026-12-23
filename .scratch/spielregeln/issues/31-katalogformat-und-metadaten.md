# 31: Katalogformat und Audiodateien prüfen

**What to build:** Paketierung und Spiel verwenden dasselbe Katalogformat. Betreiber können ungeeignete Dateien erkennen, bevor ein eingebetteter Titel, Künstler oder ein Cover die Lösung verrät.

**Blocked by:** None (can start immediately)

**Status:** resolved

**Priorität:** P1 · **Parallelgruppe:** 1

**Abnahme:** AK-44 · **Bezug:** Q8, Reviewbefund 3, Standardsbefund 3

**TDD:** Die beiden nachgestellten Abweichungen zuerst festhalten: Eine WAV-Datei mit eingebettetem Titel wird akzeptiert, und ein Katalog mit zusätzlicher Objekthülle lässt sich paketieren, obwohl die Laufzeit ihn ablehnt. Die bisherigen Tests für harmlose technische Metadaten erhalten.

- [x] Paketierung und PHP prüfen dieselbe JSON-Liste. Unlesbare oder strukturell ungültige Kataloge werden eindeutig abgelehnt.
- [x] Nur lokale, neutrale Dateinamen und lesbare, gültige PCM-WAV- oder MP3-Dateien kommen infrage. Fehlende oder erkennbar abgeschnittene Dateien entfallen.
- [x] WAV-Titel, Künstlerdaten, MP3-Titel und eingebettete Cover schließen die betroffenen Clips aus. Harmlose technische Angaben allein bleiben zulässig.
- [x] Die Prüfung benennt die betroffenen Aufnahmen und Gründe nur für den Betreiber. Die Originaldateien bleiben unverändert und außerhalb des öffentlichen Webverzeichnisses.
- [x] Der vorhandene Demokatalog lässt sich weiterhin lokal paketieren und mit den unterstützten PHP-Erweiterungen laden.

## Comments

23.12.2026: Prüfung von Katalogformat, Audiodateien und Metadaten integriert (Merge `6a75ed1`). [Lokale Abnahme](../abnahme.md) nach den Review-Korrekturen (`0f8aeb6`) bestanden. Der optionale Symlink-Fall entfiel unter Windows.
