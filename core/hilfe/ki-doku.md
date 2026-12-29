---
titel: KI-Rechner für Doku mit 16 GB Grafikspeicher
kurz: Gespräche in Text umwandeln und dabei die Sprecher trennen, alles im Haus. Welche Karte, wie viel Speicher und der Aufbau Schritt für Schritt.
gruppe: Technik
reihe: 201
suche: doku sprecher trennen sprechertrennung whisperx diarisierung 16 gb rtx 5060 ti 4060 ti nemotron gespräche aufnahme zweite anleitung
programm: /verwaltung/verbindungen?v=ki
symbol: geraet
aufgaben: nein
stand: 29.12.2026
---
Mit dieser Anleitung schreibt der KI-Rechner in Doku dazu, wer spricht: „[Sprecher 1] …“, „[Sprecher 2] …“. Texte, Telefon und Dokumente erledigt derselbe Rechner mit. Alles bleibt im Haus.

Brauchen Sie keine Sprechertrennung, genügt die [Anleitung für den KI-Server](/hilfe/ki-server). Doku schreibt den Entwurf auch ohne.

**Was davon erprobt ist:** Noch nichts als Ganzes. Die Befehle stammen aus den Anleitungen der Hersteller. Die Anbindung an Praxisherz ist nur mit Tests geprüft, nicht an einem echten Rechner mit Grafikkarte. Wie gut die Sprecher bei deutschen Gesprächen getrennt werden, wissen wir noch nicht. Probieren Sie es mit erfundenen Gesprächen aus.

## Was Sie brauchen {#karte}

| Teil | Empfehlung |
|---|---|
| Grafikkarte | NVIDIA mit **16 GB** Grafikspeicher, zum Beispiel RTX 5060 Ti 16 GB oder RTX 4060 Ti 16 GB. Beide gibt es auch mit 8 GB, das reicht nicht. |
| Arbeitsspeicher | mindestens 16 GB, besser 32 GB |
| Festplatte | SSD mit mindestens 100 GB frei |
| Netzteil und Gehäuse | passend zur Karte, siehe Angaben des Herstellers |
| System | Ubuntu Server 26.04 LTS, per Netzwerkkabel am Praxisnetz |

Beide Modelle bleiben gleichzeitig im Grafikspeicher:

| Programm | Aufgabe | Grafikspeicher |
|---|---|---|
| Ollama mit Gemma 4 12B QAT | Entwürfe und Texte | etwa 8 bis 9 GB |
| WhisperX mit Whisper large-v3-turbo | Sprache in Text, Sprecher trennen | etwa 3 GB |
| Reserve | lange Aufnahmen | etwa 4 GB |

Die Werte sind gerechnet oder stammen vom Hersteller. Das genauere Modell Whisper large-v3 braucht etwa 5 GB und passt rechnerisch auch, lässt aber weniger Reserve.

**Mit 12 GB** ist beides zusammen sehr knapp und kann bei langen Gesprächen abbrechen. Bleiben Sie dort bei der [Anleitung für den KI-Server](/hilfe/ki-server).

## Einrichten Schritt für Schritt

**Läuft Ihr KI-Rechner schon** nach der anderen Anleitung? Dann bauen Sie die neue Karte ein und machen die Schritte 2, 3, 4, 6, 9, 10 und 12. Das Textmodell bleibt erhalten.

Ersetzen Sie die Beispieladressen überall durch Ihre eigenen. Alle drei Geräte brauchen im Router immer dieselbe Adresse:

| Beispiel | Gemeint ist |
|---|---|
| `192.0.2.10` | der Server mit Praxisherz |
| `192.0.2.20` | der KI-Rechner |
| `192.0.2.30` | Ihr PC, von dem aus Sie den KI-Rechner warten |

Melden Sie sich in „PowerShell“ am KI-Rechner an (`benutzer` ist der Name aus der Installation von Ubuntu):

```bash
ssh benutzer@192.0.2.20
```

Kopieren Sie danach immer einen Kasten nach dem anderen. Erscheint nur wieder die Eingabezeile, hat der Befehl geklappt.

#### Ubuntu aktualisieren

```bash
sudo apt update && sudo apt upgrade -y
```

#### Treiber der Grafikkarte installieren

```bash
sudo ubuntu-drivers install
```

```bash
sudo reboot
```

Nach etwa zwei Minuten wieder anmelden.

#### Karte prüfen

```bash
nvidia-smi
```

Sie sehen den Namen Ihrer Karte und unter „Memory-Usage“ rechts etwa `16380MiB`. Steht dort nur etwa 8000, ist es die kleine Fassung der Karte.

#### Zugriff nur für Praxisherz erlauben

Die Programme fragen nicht nach einem Passwort. Deshalb darf nur Praxisherz sie erreichen. Welche Adresse Ihr PC hat, zeigt die erste Zahl hier:

```bash
echo "$SSH_CLIENT"
```

```bash
sudo ufw default deny incoming
```

Hier die Adresse Ihres Praxisherz-Servers eintragen:

```bash
sudo ufw allow proto tcp from 192.0.2.10 to any port 22,9000,11434
```

Hier die Adresse Ihres PCs eintragen, sonst sperren Sie sich selbst aus:

```bash
sudo ufw allow proto tcp from 192.0.2.30 to any port 22
```

```bash
sudo ufw enable
```

Die Rückfrage beantworten Sie mit `y`. Danach prüfen:

```bash
sudo ufw status verbose
```

Sie sehen „Status: active“ und „deny (incoming)“, darunter nur Ihre beiden Adressen.

#### Ollama installieren

```bash
curl -fsSL https://ollama.com/install.sh | sh
```

Am Ende steht „NVIDIA GPU installed.“

#### Ollama einstellen

`16384` bestimmt, wie viel Text in eine Anfrage passt: Gespräch, Anweisung und Entwurf zusammen. Den Kasten als Ganzes kopieren:

```bash
sudo mkdir -p /etc/systemd/system/ollama.service.d
sudo tee /etc/systemd/system/ollama.service.d/praxisherz.conf >/dev/null <<'ENDE'
[Service]
Environment="OLLAMA_HOST=0.0.0.0:11434"
Environment="OLLAMA_CONTEXT_LENGTH=16384"
Environment="OLLAMA_KEEP_ALIVE=-1"
Environment="OLLAMA_NUM_PARALLEL=1"
Environment="OLLAMA_NO_CLOUD=1"
ENDE
```

```bash
sudo systemctl daemon-reload && sudo systemctl restart ollama
```

#### Textmodell laden

```bash
ollama pull gemma4:12b-it-qat
```

Das sind etwa 7 GB. Am Ende steht `success`.

#### Docker vorbereiten

```bash
sudo apt install -y docker.io curl gnupg
```

Die nächsten Kästen erlauben Docker, die Grafikkarte zu benutzen:

```bash
curl -fsSL https://nvidia.github.io/libnvidia-container/gpgkey | sudo gpg --dearmor -o /usr/share/keyrings/nvidia-container-toolkit-keyring.gpg
```

```bash
curl -s -L https://nvidia.github.io/libnvidia-container/stable/deb/nvidia-container-toolkit.list | sed 's#deb https://#deb [signed-by=/usr/share/keyrings/nvidia-container-toolkit-keyring.gpg] https://#g' | sudo tee /etc/apt/sources.list.d/nvidia-container-toolkit.list
```

```bash
sudo apt update && sudo apt install -y nvidia-container-toolkit
```

```bash
sudo nvidia-ctk runtime configure --runtime=docker && sudo systemctl restart docker
```

#### WhisperX starten

Läuft auf dem Rechner schon Whisper aus der anderen Anleitung, entfernen Sie es zuerst. Praxisherz wandelt dann bis Schritt 12 keine Aufnahmen um:

```bash
sudo docker rm -f whisper
```

Nur einen der beiden Kästen nehmen. Für Karten der Reihe **RTX 50**, zum Beispiel RTX 5060 Ti:

```bash
sudo docker run --detach --restart unless-stopped --name whisperx \
  --network host --gpus=all \
  --volume whisperx-modelle:/.cache \
  --env DEVICE=cuda --env COMPUTE_TYPE=float16 --env BATCH_SIZE=8 \
  --env PRELOAD_MODEL=large-v3-turbo \
  --env DIARIZE_BACKEND=nemotron --env RESEGMENT_BY_SPEAKER=true \
  learnedmachine/whisperx-asr-service:0.7.2-blackwell
```

Für die Reihen **RTX 40 und älter**, zum Beispiel RTX 4060 Ti:

```bash
sudo docker run --detach --restart unless-stopped --name whisperx \
  --network host --gpus=all \
  --volume whisperx-modelle:/.cache \
  --env DEVICE=cuda --env COMPUTE_TYPE=float16 --env BATCH_SIZE=8 \
  --env PRELOAD_MODEL=large-v3-turbo \
  --env DIARIZE_BACKEND=nemotron --env RESEGMENT_BY_SPEAKER=true \
  learnedmachine/whisperx-asr-service:0.7.2
```

Docker lädt mehrere GB. Das kann eine Weile dauern.

Für die Sprecher ist hier das Modell Nemotron von NVIDIA eingestellt. Es braucht kein Benutzerkonto und trennt bis zu acht Stimmen.

> Achtung: Lassen Sie `--network host` stehen. Mit `-p 9000:9000`, wie es in anderen Anleitungen steht, umgeht Docker die Sperre aus Schritt 4.

#### WhisperX prüfen

```bash
curl http://127.0.0.1:9000/health
```

In der Antwort stehen `"device":"cuda"` und `"diarization_backend":"nemotron"`. Kommt „Connection refused“, lädt das Modell noch: ein paar Minuten warten.

Nun ein gesprochener Probesatz. Dabei lädt der Rechner auch die übrigen Modelle, das dauert beim ersten Mal einige Minuten:

```bash
sudo apt install -y espeak-ng
```

```bash
espeak-ng -v de -w /tmp/probe.wav "Guten Tag. Der Husten ist seit drei Tagen da. Fieber habe ich nicht gemessen."
```

```bash
curl -F "audio_file=@/tmp/probe.wav" "http://127.0.0.1:9000/asr?language=de&diarize=true&output_format=tsv"
```

In der Antwort stehen der Satz und dahinter `SPEAKER_00`. Kleine Hörfehler sind bei der Computerstimme normal.

#### Speicher prüfen

Erst das Textmodell laden, dann nachsehen:

```bash
ollama run gemma4:12b-it-qat "Antworten Sie nur mit dem Wort: bereit"
```

```bash
ollama ps && nvidia-smi
```

Beim Textmodell steht `100% GPU` und unter „CONTEXT“ `16384`. In der Tabelle darunter sollten bei „Memory-Usage“ mindestens 2 GB frei bleiben.

#### In Praxisherz eintragen

Öffnen Sie als Admin **Einrichtung → Verbindungen → KI** und dort „KI-Anbieter hinzufügen“:

| Feld | Eintrag für Texte | Eintrag für Aufnahmen |
|---|---|---|
| Name | KI-Rechner Texte | KI-Rechner Aufnahmen |
| Art | Eigener oder anderer Server (OpenAI-kompatibel) | Eigener oder anderer Server (OpenAI-kompatibel) |
| Adresse | `http://192.0.2.20:11434/v1` | `http://192.0.2.20:9000/v1` |
| API-Schlüssel | leer | leer |
| Modell für Texte | `gemma4:12b-it-qat` | `large-v3-turbo` (das Feld muss ausgefüllt sein) |
| Modell für Aufnahmen | leer | `large-v3-turbo` |
| Gleichzeitige Anfragen | 1 | 1 |
| Denkmodus | ohne Haken | ohne Haken |

Gibt es die Einträge schon, ändern Sie beim Eintrag für Aufnahmen nur Adresse und Modelle. Drücken Sie danach bei beiden „Verbindung prüfen“.

#### In Doku einschalten

Öffnen Sie **Doku → Einstellungen → KI**. Wählen Sie für die Aufnahme „KI-Rechner Aufnahmen“ und für den Entwurf „KI-Rechner Texte“. Der Haken „Sprecher trennen, wenn die KI es kann“ muss gesetzt sein.

Machen Sie dann in Doku eine Probeaufnahme ohne Patient: zu zweit, ein erfundenes Gespräch von etwa fünf Minuten. Im Gespräch steht danach „[Sprecher 1]“ und „[Sprecher 2]“.

## Gut zu wissen

- **Wer Sprecher 1 ist, weiß der Rechner nicht.** Die Nummern gelten nur innerhalb einer Aufnahme und können vertauscht sein. Vergleichen Sie den Entwurf immer mit dem Gespräch.
- **Lange Gespräche:** Aufnahmen über etwa 30 bis 40 Minuten passen rechnerisch nicht mehr sicher in eine Anfrage an das Textmodell. Prüfen Sie dann besonders, ob der Entwurf auch das Ende des Gesprächs enthält.
- **Wecken und Herunterfahren** richten Sie wie in der [Anleitung für den KI-Server](/hilfe/ki-server) ein.
- **Sicherheit:** Richten Sie im Router nie eine Portfreigabe für diesen Rechner ein. Von einem anderen PC der Praxis aus darf `http://192.0.2.20:9000` im Browser nicht erscheinen.
- **Aktualisieren:** Ollama wie in Schritt 5. Bei WhisperX ist mit Absicht eine feste Version eingetragen, weil sich neue Versionen anders verhalten können.
- **Lizenzen:** Der Dienst WhisperX-ASR und Whisper stehen unter der MIT-Lizenz, Gemma 4 unter Apache 2.0, Nemotron unter einer Lizenz von NVIDIA, die laut Berichten die gewerbliche Nutzung erlaubt. Keines davon ist ein Medizinprodukt.

## Fehlerhilfe

| Was Sie sehen | Was hilft |
|---|---|
| Doku zeigt „Ohne Sprechertrennung“ | Haken in Doku prüfen. Die Adresse in Praxisherz muss auf `:9000/v1` enden. Danach den Probesatz aus Schritt 10 wiederholen. |
| Im Probesatz fehlt `SPEAKER_00` | Meldungen ansehen: `sudo docker logs --tail 40 whisperx`. Meist konnte das Modell für die Sprecher nicht geladen werden. |
| „out of memory“ in den Meldungen | Den Grafikspeicher mit `nvidia-smi` ansehen. In Schritt 9 `BATCH_SIZE=8` durch `BATCH_SIZE=4` ersetzen. |
| „no kernel image is available“ | Falscher Kasten in Schritt 9: RTX 50 braucht die Fassung mit `-blackwell`. |
| „The container name "/whisperx" is already in use“ | `sudo docker rm -f whisperx` eingeben, dann Schritt 9 wiederholen. Die Modelle bleiben erhalten. |
| `ollama ps` zeigt „CPU“ | Der Speicher reicht nicht. In Schritt 6 `16384` durch `8192` ersetzen und Ollama neu starten. |
| Die erste Aufnahme schlägt fehl | Beim ersten Mal laden die Modelle. Schritt 10 machen, dann in Doku noch einmal versuchen. |

**Zurück zur Lösung ohne Sprechertrennung:** `sudo docker rm -f whisperx` eingeben, in der [Anleitung für den KI-Server](/hilfe/ki-server) die Schritte 4 und 11 machen und in Praxisherz Adresse und Modell wieder zurückstellen.
