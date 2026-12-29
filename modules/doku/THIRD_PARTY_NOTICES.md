# Fremde Bestandteile von Praxisherz

Der eigene Code von Praxisherz steht unter der [MIT-Lizenz](LICENSE). Diese Datei nennt, was von anderen stammt.

## Programmteile mit eigener Lizenz

| Teil | Lizenz | Ort |
|---|---|---|
| Kienzlefon, Dr. Thomas Kienzle; Wartemusik, Johannes Plachetka | MIT | `modules/telefon/kienzlefon` (eigene Dateien `LICENSE` und `THIRD_PARTY_NOTICES.md`), `modules/telefon/medien` |
| Teile aus Kienzlefax und kienzlezeit, Dr. Thomas Kienzle | MIT | `modules/telefon/lib/anlage.py`, `core/lib/praxisherz/ablage.py`, `core/lib/praxisherz/sicherung.py` |
| Ablauf, Prüfregeln und Regeln der KI-Anweisung nach dem Vorbild von Kienzledoku, Copyright (c) 2026 Thomas Kienzle | MIT | `modules/doku` (Einzelheiten in `HERKUNFT.md`; Lizenztext in `LICENSE`) |
| PHPMailer 6.9.3 | LGPL 2.1 | `modules/kasse/src/vendor/phpmailer` (Lizenztext liegt bei) |
| JsSIP mit sdp-transform, debug, ms, events | MIT | `modules/telefon/public/assets/jssip.js`, `core/client/starter/ton/jssip.js`; Lizenztexte in `modules/telefon/public/assets/jssip.LICENSE.txt` |
| @noble/post-quantum, curves, hashes | MIT | `briefkasten/public/pq.js` (Lizenztexte in `pq.LICENSE.txt`), Homepage-Plugin (Lizenztexte in `readme.txt`) |
| purego 0.10.2, Copyright 2022 The Ebitengine Authors, unverändert | Apache 2.0 | `core/client/starter/vendor/github.com/ebitengine/purego` (Lizenztext liegt bei) |
| Teile aus Go, Copyright The Go Authors | BSD-3-Clause (Text unten) | im Ordner von purego (`internal/fakecgo` und einzelne Dateien mit diesem Vermerk); dazu die Laufzeit und Standardbibliothek von Go in den fertigen Programmen (Praxisherz-Agent, Signierprogramm) |

Programme, die Praxisherz bei der Einrichtung vom jeweiligen Anbieter lädt (Pakete von Ubuntu, Piper, Whisper, Kokoro, LibreTranslate), stehen unter deren eigenen Lizenzen.

## Inhalte, die nicht unter der MIT-Lizenz stehen

An diesen Inhalten haben andere Rechte, oder die Rechte sind nicht geklärt. Die MIT-Lizenz von Praxisherz gibt sie nicht frei. Wer sie weitergeben oder anders nutzen möchte, klärt das bitte mit den Rechteinhabern.

- Fragen, Antwortstufen und Namen der Original-Fragebögen hinter den Scores (`modules/fragebogen/scores`), zum Beispiel Barthel
- Angaben der Kassenärztlichen Vereinigungen (`modules/auswertung/pakete/kv`) und zu Hausbesuchen (`core/ziffern`)
- Tabellen- und Spaltennamen der Kassen-Datenbank (`modules/kasse/src/schema.sql`): Sie gehen zum Teil auf das frühere Programm für Kartenzahlung von Dr. Thomas Kienzle zurück, genutzt mit seinem Einverständnis. Die Datei selbst ist neu geschrieben.

Nicht im Repository liegen die Regeln der Hausarztverträge (Auswertung und Hausbesuche) und der KV Bayern, der Einwilligungstext der Verrechnungsstelle und Fragebögen mit geschütztem Wortlaut. Praxen bekommen sie als Zusatzinhalte nach der Freischaltung. Die MIT-Lizenz gilt für sie nicht.

Namen und Marken anderer Hersteller gehören diesen Herstellern. Der Name „Praxisherz“ und das Logo sind nicht Teil der MIT-Lizenz.

## Lizenztext der Teile aus Go

Copyright 2009 The Go Authors.

Redistribution and use in source and binary forms, with or without modification, are permitted provided that the following conditions are met:

- Redistributions of source code must retain the above copyright notice, this list of conditions and the following disclaimer.
- Redistributions in binary form must reproduce the above copyright notice, this list of conditions and the following disclaimer in the documentation and/or
  other materials provided with the distribution.
- Neither the name of Google LLC nor the names of its contributors may be used to endorse or promote products derived from this software without specific prior
  written permission.

THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR ANY DIRECT,
INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA,
OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR
OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
