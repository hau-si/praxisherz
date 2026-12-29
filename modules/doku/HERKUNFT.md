# Herkunft des Moduls Doku

Vorbild ist [thomaskien/kienzledoku](https://github.com/thomaskien/kienzledoku) (Commit `36e94c3`), Copyright (c) 2026 Thomas Kienzle, MIT-Lizenz. Es ist ein Programm für einzelne PCs
(Python); Praxisherz hat dafür ein eigenes Modul mit PHP und JavaScript, der Code ist neu geschrieben.

**Übernommen:** der Ablauf (Patient aus T2med, Gespräch aufnehmen, Text mit Sprechern, Entwurf nach Feldern, von Hand prüfen, erst dann in die Akte), das strenge Prüfen der Antwort der KI
(genau die erwarteten Felder, jedes einmal) und fachliche Regeln der Anweisung an die KI, neu formuliert: nichts ergänzen, zusammengezogene Dosierungen nur bei eindeutigem Zusammenhang
richtigstellen, Unklares kennzeichnen, Sprechernummern gelten nur je Abschnitt.

**Nicht übernommen:** eigene Fenster und Installer, die mitgebrachten KI-Server, die Felder EKG, Sonographie, Notiz und Brief, der eigene Zugang zu T2med und der dort beigelegte Demo-Schlüssel.
KI, T2med, Anmeldung und Updates kommen aus der Basis.

Der Lizenztext mit beiden Urhebern steht in `LICENSE`, der Eintrag in `THIRD_PARTY_NOTICES.md`.
