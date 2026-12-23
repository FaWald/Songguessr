# 41: Über Logo und Schriftzug zur Startseite wechseln

**What to build:** Das Logo und der Schriftzug „songguessr.“ im Kopfbereich führen zurück zur Startseite mit „Raum erstellen“ und „Beitreten“.

**Blocked by:** Keine.

**Status:** resolved

- [x] Beide Teile der Wortmarke sind mit Maus und Touch anklickbar. Der Link hat einen verständlichen Namen und lässt sich mit sichtbarem Fokus per Tastatur aktivieren.
- [x] Der Link führt aus der Raumansicht zur Startseite ohne den Einladungsparameter `raum`. Ein laufender Clip endet im navigierenden Spielfenster.
- [x] Der vorhandene Raum, Platz und Spielstand bleiben gemäß den Wiedereinstiegsregeln bestehen. Einladungslinks und der bewusste Wiedereinstieg funktionieren weiterhin.

## Comments

23.12.2026: Integriert mit Merge `868ed5d`, Review-Korrekturen mit Merge `b65bee6`. Die [finale lokale Feedback-Abnahme](../abnahme.md#finale-feedback-abnahme) ist bestanden. Der Browserlauf bestätigt den Wechsel zur Startseite ohne `raum` und den Tonstopp im navigierenden Spielfenster. Beim Wiedereinstieg bleiben Platz und Spielstand erhalten.
