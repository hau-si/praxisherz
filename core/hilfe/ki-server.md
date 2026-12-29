---
titel: Eigener KI-Server in der Praxis
kurz: Welche Grafikkarte, welches Modell? Einen Rechner für die KI einrichten, damit alle Daten im Haus bleiben.
gruppe: Technik
reihe: 200
suche: ki-server ki server rechner grafikkarte nvidia rtx gpu grafikspeicher 12 gb 16 gb 24 gb ollama whisper gemma modell lokale ki eigene ki anleitung einrichten installieren spracherkennung
programm: /verwaltung/verbindungen?v=ki
symbol: geraet
aufgaben: nein
stand: 24.12.2026
---
Diese Anleitung richtet einen Rechner mit Grafikkarte ein, der für Praxisherz Texte zusammenfasst und Aufnahmen in Text umwandelt. Alles bleibt im Haus. Sie brauchen keine Programmierkenntnisse: Jeder Schritt besteht aus Befehlen zum Kopieren und einem Satz, woran Sie erkennen, dass er geklappt hat.

Soll Doku die Sprecher eines Gesprächs trennen? Dafür gibt es eine eigene Anleitung: [KI-Rechner für Doku mit 16 GB](/hilfe/ki-doku).

Nutzen Sie einen Anbieter im Internet? Dann brauchen Sie keinen eigenen Rechner: [KI eines Anbieters verbinden](/hilfe/verbindungen#ki).

**Was davon erprobt ist:** Die Karte RTX 3060 mit 12 GB läuft so in einer Praxis mit Praxisherz: Ollama mit dem Modell Gemma 4 12B QAT für Texte und Whisper large-v3-turbo im Programm Speaches für Aufnahmen. Die Befehle unten sind aus den Anleitungen der Hersteller zusammengestellt und noch nicht als Ganzes auf einem Rechner mit Grafikkarte durchgespielt worden. Das gilt besonders für das Wecken und Herunterfahren (Schritte 14 und 15). Kommt etwas anders als beschrieben: anhalten und unter [Fehlerhilfe](#fehlerhilfe) nachsehen.

## Welche Karte, welches Modell

| Grafikkarte | Texte (Name bei Ollama) | Aufnahmen | Stand |
|---|---|---|---|
| NVIDIA RTX 3060 mit 12 GB | `gemma4:12b-it-qat` | Whisper large-v3-turbo | **In der Praxis getestet** |
| NVIDIA mit 16 GB | `gemma4:12b-it-qat` | Whisper large-v3 | Nicht selbst getestet |
| NVIDIA mit 24 GB | `gemma4:26b-a4b-it-qat` | Whisper large-v3-turbo | Nicht selbst getestet |

Die Textmodelle heißen Gemma 4 12B QAT und Gemma 4 26B A4B QAT und laufen beide ohne Denkmodus.

**Getestet (RTX 3060):** Eine kurze Antwort mit 28 Wörtern war nach 0,8 Sekunden da. Mit eingeschaltetem Denkmodus, bei dem das Modell vor der Antwort erst ausführlich überlegt, wurden daraus 747 Wörter in 18 Sekunden. Deshalb bleibt der Denkmodus aus. Auf demselben Rechner wandelt Whisper die Aufnahmen in Text um, mit dem Modell `deepdml/faster-whisper-large-v3-turbo-ct2` (Programm faster-whisper). Die Schritte 10 bis 12 richten Whisper mit einem anderen Programm (whisper.cpp) ein; sie sind ein Vorschlag und nicht genau diese getestete Einrichtung.

**Warum diese Empfehlung für 16 GB:** Das Textmodell ist dasselbe wie in der getesteten Lösung. Der zusätzliche Speicher geht in das genauere Whisper large-v3. Die Turbo-Fassung ist laut Hersteller nur wenig ungenauer, dafür deutlich schneller. Zusammen belegen beide Modelle rechnerisch etwa 13 bis 14 GB. Das nächstgrößere Textmodell passt auf 16 GB rechnerisch nicht sicher.

**Warum diese Empfehlung für 24 GB:** Das größere Modell schneidet in den Sprachtests des Herstellers besser ab und passt zusammen mit Whisper rechnerisch noch auf die Karte (etwa 18 bis 21 GB). Ob es für Ihre Briefe wirklich besser ist, zeigt nur der Versuch. Das kleinere Modell läuft auf dieser Karte ebenfalls.

**Vor dem Kauf:** Die RTX 3060 gibt es mit 8 und mit 12 GB Grafikspeicher. Nehmen Sie die mit 12 GB; 8 GB reichen für Modell und Whisper zusammen rechnerisch nicht. Auch mit 12 GB bleibt neben Whisper wenig Reserve.

**Kosten und Lizenz:** Alle Programme und Modelle dieser Anleitung sind kostenlos und dürfen auch in einer Praxis genutzt werden (Ollama, Speaches und Whisper: MIT-Lizenz, Gemma 4 und Docker: Apache 2.0). Keines davon ist ein Medizinprodukt.

## Einrichten Schritt für Schritt

### Bevor Sie anfangen

Sie brauchen:

- einen eigenen Rechner mit NVIDIA-Karte und reichlich freier Festplatte (Ubuntu, Treiber und Modelle brauchen zusammen einige zehn GB), per Netzwerkkabel am Praxisnetz
- **Ubuntu Server 26.04 LTS** darauf (die Anleitung gilt nur dafür; bei der Installation den Haken bei „OpenSSH-Server installieren“ setzen; Treiber für die Grafikkarte dort noch nicht auswählen, das macht Schritt 2)
- etwas Geduld: Ein großer Teil der Zeit ist Warten auf Downloads

Drei Geräte brauchen im Router **immer dieselbe Adresse**, sonst passt die Sperre aus Schritt 4 eines Tages nicht mehr. In dieser Anleitung stehen dafür Beispieladressen. Ersetzen Sie sie überall durch Ihre eigenen:

| Beispiel | Gemeint ist |
|---|---|
| `192.0.2.10` | der Server mit Praxisherz |
| `192.0.2.20` | der neue KI-Rechner |
| `192.0.2.30` | Ihr PC, von dem aus Sie den KI-Rechner warten |

So geben Sie die Befehle ein: Öffnen Sie an Ihrem Windows-PC „PowerShell“ und melden Sie sich am KI-Rechner an. Statt `benutzer` steht der Name, den Sie bei der Installation von Ubuntu gewählt haben.

```bash
ssh benutzer@192.0.2.20
```

Beim ersten Mal fragt der PC, ob er dem Rechner vertrauen soll. Tippen Sie `yes` und drücken Sie die Eingabetaste. Danach gilt für jeden Kasten:

- Immer **einen Kasten nach dem anderen** kopieren, mit der rechten Maustaste in PowerShell einfügen und die Eingabetaste drücken.
- Steht eine Beispieladresse darin, fügen Sie den Kasten zuerst im Windows-Programm „Editor“ ein, ersetzen sie und kopieren ihn von dort.
- Fragt der Rechner nach dem Passwort, sehen Sie beim Tippen nichts. Das ist normal.
- Erscheint danach nur wieder die Eingabezeile, ohne Meldung, hat der Befehl geklappt.

#### Ubuntu aktualisieren

```bash
sudo apt update && sudo apt upgrade -y
```

Danach sehen Sie wieder die Eingabezeile, ohne eine Zeile, die mit „E:“ beginnt. Starten Sie den Rechner neu:

```bash
sudo reboot
```

Warten Sie etwa zwei Minuten und melden Sie sich wieder an.

#### Treiber der Grafikkarte installieren

```bash
sudo ubuntu-drivers install
```

Das dauert einige Minuten. Danach neu starten:

```bash
sudo reboot
```

#### Prüfen, ob die Karte erkannt wird

```bash
nvidia-smi
```

Sie sehen eine Tabelle mit dem Namen Ihrer Karte. Unter „Memory-Usage“ steht rechts der Grafikspeicher, zum Beispiel `12288MiB` für 12 GB. Machen Sie erst weiter, wenn diese Tabelle erscheint.

#### Zugriff nur für Praxisherz erlauben

Ollama und dieser Whisper-Dienst fragen **nicht** nach einem Passwort. Deshalb darf nur Praxisherz sie erreichen. Diese Befehle kommen, bevor Sie beides installieren.

Sehen Sie zuerst nach, welche Adresse Ihr PC wirklich hat:

```bash
echo "$SSH_CLIENT"
```

Die Zahl bis zum ersten Leerzeichen, zum Beispiel `192.0.2.30`, ist die Adresse Ihres PCs. Tragen Sie genau diese unten ein, sonst sperren Sie sich selbst aus.

Von außen alles sperren:

```bash
sudo ufw default deny incoming
```

Praxisherz darf an Ollama, Whisper und das Herunterfahren (hier die Adresse Ihres Praxisherz-Servers eintragen):

```bash
sudo ufw allow proto tcp from 192.0.2.10 to any port 22,8000,11434
```

Ihr PC darf sich nur anmelden (hier die Adresse Ihres PCs eintragen):

```bash
sudo ufw allow proto tcp from 192.0.2.30 to any port 22
```

Die Sperre einschalten:

```bash
sudo ufw enable
```

Die Frage, ob Verbindungen unterbrochen werden dürfen, beantworten Sie mit `y`. Danach prüfen:

```bash
sudo ufw status verbose
```

Sie sehen „Status: active“, „deny (incoming)“ und darunter nur die Adressen von Praxisherz und Ihrem PC. Steht dort in einer Zeile „Anywhere“ unter „From“, ist der Rechner an dieser Stelle für alle offen.

#### Ollama installieren

```bash
curl -fsSL https://ollama.com/install.sh | sh
```

In einer der letzten Zeilen steht „NVIDIA GPU installed.“ Steht dort „No NVIDIA/AMD GPU detected“, zurück zu Schritt 3.

#### Ollama einstellen

```bash
sudo mkdir -p /etc/systemd/system/ollama.service.d
```

Den nächsten Kasten als Ganzes kopieren. Haben Sie eine Karte mit 16 oder 24 GB, ersetzen Sie `8192` durch `16384`:

```bash
sudo tee /etc/systemd/system/ollama.service.d/praxisherz.conf >/dev/null <<'ENDE'
[Service]
Environment="OLLAMA_HOST=0.0.0.0:11434"
Environment="OLLAMA_CONTEXT_LENGTH=8192"
Environment="OLLAMA_KEEP_ALIVE=-1"
Environment="OLLAMA_NUM_PARALLEL=1"
Environment="OLLAMA_NO_CLOUD=1"
ENDE
```

```bash
sudo systemctl daemon-reload && sudo systemctl restart ollama
```

Was das bewirkt: Praxisherz erreicht Ollama über das Netz. `OLLAMA_CONTEXT_LENGTH` legt fest, wie viel Text in eine Anfrage passt. 8192 ist auf der Karte mit 12 GB in der Praxis getestet und reicht für die üblichen Arztbriefe; Praxisherz schickt je Dokument höchstens die ersten 14 000 Zeichen, das sind etwa fünf Seiten. Ohne diese Angabe nimmt Ollama bei Karten unter 24 GB nur kurze Texte an. Das Modell bleibt geladen, es läuft eine Anfrage nach der anderen, und die Internet-Dienste von Ollama sind aus.

```bash
systemctl is-active ollama
```

Sie sehen `active`.

#### Das Modell laden

Für Karten mit 12 und 16 GB (etwa 7 GB Download):

```bash
ollama pull gemma4:12b-it-qat
```

Oder für Karten mit 24 GB (etwa 16 GB Download):

```bash
ollama pull gemma4:26b-a4b-it-qat
```

Am Ende steht `success`.

#### Eine erste Frage stellen

Bei einer Karte mit 24 GB ersetzen Sie den Modellnamen durch `gemma4:26b-a4b-it-qat`.

```bash
curl http://127.0.0.1:11434/v1/chat/completions -H 'Content-Type: application/json' -d '{"model":"gemma4:12b-it-qat","reasoning_effort":"none","messages":[{"role":"user","content":"Antworten Sie nur mit dem Wort: bereit"}]}'
```

Beim ersten Mal lädt das Modell, das kann eine Minute dauern. In der Antwort steht „bereit“.

#### Prüfen, ob die Grafikkarte rechnet

```bash
ollama ps
```

In der Zeile des Modells steht `100% GPU` und bei „CONTEXT“ `8192` (bei 16 und 24 GB `16384`).

#### Docker für Whisper vorbereiten

Whisper wandelt Aufnahmen vom Telefon in Text um. Brauchen Sie das nicht, springen Sie zu Schritt 13. Whisper läuft hier in dem freien Programm „Speaches“. Es kommt als fertiges Paket für Docker, so müssen Sie nichts von Hand zusammenstellen.

```bash
sudo apt install -y docker.io curl gnupg
```

Damit Programme in Docker die Grafikkarte benutzen dürfen, brauchen Sie ein Zusatzpaket von NVIDIA. Die beiden nächsten Kästen tragen die Quelle dafür ein:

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

Prüfen, ob Docker die Karte sieht:

```bash
sudo docker run --rm --gpus=all ubuntu nvidia-smi
```

Sie sehen dieselbe Tabelle mit dem Namen Ihrer Karte wie in Schritt 3.

#### Whisper starten

Den passenden Kasten als Ganzes kopieren. Für Karten mit 12 und 24 GB die schnelle Turbo-Fassung:

```bash
sudo docker run --detach --restart unless-stopped --name whisper \
  --network host --gpus=all \
  --volume whisper-modelle:/home/ubuntu/.cache/huggingface/hub \
  --env STT_MODEL_TTL=-1 --env LOG_LEVEL=info --env ENABLE_UI=false \
  --env 'PRELOAD_MODELS=["deepdml/faster-whisper-large-v3-turbo-ct2"]' \
  ghcr.io/speaches-ai/speaches:latest-cuda
```

Oder für Karten mit 16 GB das genauere Modell:

```bash
sudo docker run --detach --restart unless-stopped --name whisper \
  --network host --gpus=all \
  --volume whisper-modelle:/home/ubuntu/.cache/huggingface/hub \
  --env STT_MODEL_TTL=-1 --env LOG_LEVEL=info --env ENABLE_UI=false \
  --env 'PRELOAD_MODELS=["Systran/faster-whisper-large-v3"]' \
  ghcr.io/speaches-ai/speaches:latest-cuda
```

Beim ersten Mal lädt Docker das Programm und danach das Modell, zusammen mehrere GB. Am Ende erscheint eine lange Zeichenfolge, das Modell lädt im Hintergrund weiter.

Was das bewirkt: Whisper startet nach jedem Neustart von selbst und behält das Modell im Speicher, damit auch die erste Aufnahme schnell fertig ist.

> **Wichtig:** Lassen Sie `--network host` stehen. In vielen Anleitungen steht stattdessen `-p 8000:8000` oder `--publish 8000:8000`. Damit umgeht Docker die Firewall aus Schritt 4, und jeder im Netz erreicht Whisper.

#### Whisper prüfen

```bash
curl http://127.0.0.1:8000/health
```

Sie sehen `{"message":"OK"}`. Kommt „Connection refused“, lädt das Modell noch: ein paar Minuten warten und noch einmal versuchen.

```bash
curl -s http://127.0.0.1:8000/v1/models
```

In der Antwort steht der Name des Modells aus dem letzten Schritt. Mit `nvidia-smi` sehen Sie es nach der ersten Aufnahme auch auf der Grafikkarte.

#### Neustart ausprobieren

```bash
sudo reboot
```

Nach zwei Minuten wieder anmelden und nachsehen (ohne Whisper meldet er Docker als `inactive`):

```bash
systemctl is-active ollama docker
```

Sie sehen zweimal `active`. Für Whisper zusätzlich:

```bash
sudo docker ps
```

In der Zeile `whisper` steht unter „STATUS“ das Wort `Up`. Beide Programme starten also von selbst. Ollama lädt sein Modell erst bei der ersten Frage wieder.

#### Wecken vorbereiten (freiwillig)

Nur nötig, wenn Praxisherz den Rechner morgens einschalten soll. Der Rechner muss dafür am Netzwerkkabel hängen, im selben Netz wie Praxisherz.

1. Im BIOS bzw. UEFI des Rechners „Wake-on-LAN“ einschalten. Der Name ist je Hersteller verschieden.
2. Namen und MAC-Adresse der Netzwerkkarte ansehen:

```bash
ip -br link
```

Die richtige Zeile beginnt meist mit `en`, zum Beispiel `enp3s0`, und enthält „UP“. Notieren Sie den Namen und die MAC-Adresse daneben (sechs Zweiergruppen mit Doppelpunkten).

3. Den nächsten Kasten zuerst in einen Editor kopieren und `enp3s0` durch Ihren Namen ersetzen, dann einfügen:

```bash
sudo tee /etc/systemd/system/wecken-erlauben.service >/dev/null <<'ENDE'
[Unit]
Description=Wecken über das Netzwerk erlauben
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=/usr/sbin/ethtool -s enp3s0 wol g

[Install]
WantedBy=multi-user.target
ENDE
```

```bash
sudo apt install -y ethtool
```

```bash
sudo systemctl daemon-reload && sudo systemctl enable --now wecken-erlauben
```

Prüfen, wieder mit Ihrem Namen:

```bash
sudo ethtool enp3s0 | grep Wake-on
```

In der Zeile „Wake-on:“ steht `g`.

#### Herunterfahren vorbereiten (freiwillig)

Das geht erst, wenn der Rechner in Praxisherz eingetragen ist (Abschnitt „In Praxisherz eintragen“). Dann steht unter **Einrichtung → Verbindungen → KI** eine Karte „KI-Rechner“ mit dem Punkt **„Herunterfahren einrichten (einmal auf dem KI-Rechner)“**. Geben Sie die vier Befehle von dort einzeln auf dem KI-Rechner ein. Der Schlüssel darin kann nur ausschalten, sonst nichts. Der dort genannte Firewall-Befehl ist mit Schritt 4 schon erledigt.

## In Praxisherz eintragen

Öffnen Sie als Admin **Einrichtung → Verbindungen → KI** und dort **„KI-Anbieter hinzufügen“**. Legen Sie zwei Einträge an, einen für Texte und einen für Aufnahmen:

| Feld | Eintrag für Texte | Eintrag für Aufnahmen |
|---|---|---|
| Name | KI-Rechner Texte | KI-Rechner Aufnahmen |
| Art | Eigener oder anderer Server (OpenAI-kompatibel) | Eigener oder anderer Server (OpenAI-kompatibel) |
| Adresse | `http://192.0.2.20:11434/v1` | `http://192.0.2.20:8000/v1` |
| API-Schlüssel | leer | leer |
| Modell für Texte | `gemma4:12b-it-qat` (24 GB: `gemma4:26b-a4b-it-qat`) | derselbe Name wie in der nächsten Zeile (das Feld muss ausgefüllt sein) |
| Modell für Aufnahmen | leer | `deepdml/faster-whisper-large-v3-turbo-ct2` (16 GB: `Systran/faster-whisper-large-v3`) |
| Gleichzeitige Anfragen | 1 | 1 |
| Denkmodus | ohne Haken | ohne Haken |

Diese Felder sind bei beiden Einträgen gleich:

- **Wann läuft der eigene Server?** „Immer“ oder „Nur zu den Praxiszeiten“. Bei Praxiszeiten beginnt die Arbeit so viele Minuten vor Praxisbeginn, wie Sie eintragen (vorgeschlagen sind 30). Die Zeiten kommen aus Praxis → Öffnungszeiten. Was außerhalb anfällt, wartet und wird nachgeholt, höchstens drei Tage lang; Tage, an denen die Praxis geschlossen ist, zählen nicht mit.
- **MAC-Adresse zum Wecken:** die MAC-Adresse aus Schritt 14. Ohne sie kann Praxisherz den Rechner nicht einschalten.
- **Ersatz bei Ausfall:** erscheint, sobald es einen weiteren Anbieter gibt. Lassen Sie „keiner“ stehen, wenn Sie nur diese beiden Einträge haben: Der eine kann den anderen nicht ersetzen. Wählen Sie einen externen Dienst als Ersatz, verlassen bei einem Ausfall Inhalte die Praxis. Das geschieht nur, wenn Sie im jeweiligen Modul zugestimmt haben.

Auf der Karte „KI-Rechner“ schalten Sie auf Wunsch **„Nach Praxisende automatisch herunterfahren, sobald nichts mehr wartet“** ein.

### In den Modulen auswählen

Ein eingetragener Anbieter tut noch nichts. Erst hier bestimmen Sie, was die KI bekommt:

- **Telefon → Einstellungen → KI-Hilfe:** „Anliegen zusammenfassen mit“ und „Antworten vorschlagen mit“ = KI-Rechner Texte; „Aufnahmen in Text umwandeln mit“ = KI-Rechner Aufnahmen. Unter „Automatisch an die KI senden“ wählen Sie, ob das ohne Knopfdruck geschieht.
- **Telefon → Einstellungen → Gespräch mit der KI** (freiwillig): „Antworten der KI von“ = KI-Rechner Texte; „Verstehen (Sprache in Text) mit“ = KI-Rechner Aufnahmen.
- **Dokumente → Einstellungen → KI:** „Dokumente erfassen mit“ = KI-Rechner Texte. Der Haken „Nur KI im Praxisnetz erlauben“ verhindert, dass dort später ein externer Dienst gewählt wird.

## Prüfen

1. Unter **Einrichtung → Verbindungen → KI** beide Einträge aufklappen und **„Verbindung prüfen“** drücken. Bei Texten steht danach „antwortet“ mit der Zeit, bei Aufnahmen „wandelt Aufnahmen in Text um“. Dass der zweite Eintrag keine Texte beantwortet, ist richtig.
2. Neben beiden Namen steht „im Praxisnetz“, nicht „extern“.
3. Im Telefon an einem Anliegen „Mit KI zusammenfassen“ drücken und das Ergebnis mit dem Original vergleichen.
4. In Dokumente einen erfundenen Brief hochladen und nachsehen, ob Art, Absender und Zusammenfassung stimmen.
5. An Ihrem PC und an einem weiteren PC der Praxis im Browser `http://192.0.2.20:11434` und `http://192.0.2.20:8000` öffnen. Beide Seiten dürfen **nicht** erscheinen. Erscheint eine, ist der Rechner für alle offen: Schritt 4 wiederholen und erst danach weiter benutzen.

## Datenschutz und Sicherheit

- **Die Inhalte bleiben im Haus.** Praxisherz schickt Texte und Aufnahmen nur an den KI-Rechner. Ins Internet geht der Rechner für Updates und zum Laden der Modelle.
- **Die Adresse gilt nur im Praxisnetz.** Richten Sie im Router nie eine Portfreigabe für diesen Rechner ein und stellen Sie ihn nie ins Gäste-WLAN. Jeder, der die Anschlüsse 11434 oder 8000 erreicht, kann sie ohne Passwort benutzen.
- **Der Weg im Praxisnetz ist nicht verschlüsselt.** Schließen Sie den Rechner per Kabel an. Ihre IT kann ihn zusätzlich in ein eigenes Netz mit Praxisherz stellen.
- **KI-Ergebnisse immer prüfen.** Zusammenfassungen können falsch sein, etwas weglassen oder erfinden. Maßgeblich sind der Originalbrief und die Aufnahme. Diagnosen, Dosierungen und Dringlichkeit entscheidet immer ein Mensch.
- **Halten Sie den Rechner aktuell.** Einmal im Monat Schritt 1 wiederholen, dazu Schritt 5: Er aktualisiert Ollama, Ihre Einstellungen und Modelle bleiben. Danach die Schritte 8 und 9 zur Kontrolle. Whisper aktualisieren Sie nur bei Bedarf: `sudo docker pull ghcr.io/speaches-ai/speaches:latest-cuda`, dann `sudo docker rm -f whisper` und Schritt 11.
- **Nehmen Sie den Rechner in Ihr Verzeichnis der Verarbeitungstätigkeiten auf** und sprechen Sie ihn mit Ihrer Datenschutzbeauftragten bzw. Ihrem Datenschutzbeauftragten durch. Diese Anleitung ersetzt keine rechtliche Prüfung.

## Fehlerhilfe

| Was Sie sehen | Was hilft |
|---|---|
| `nvidia-smi` wird nicht gefunden oder zeigt keine Karte | Schritt 2 wiederholen und neu starten. Sitzt die Karte fest, ist ihr Stromkabel angeschlossen? |
| „Driver/library version mismatch“ | Den Rechner neu starten, das kommt nach Updates vor. |
| Nach Schritt 4 klappt die Anmeldung mit `ssh` nicht mehr | Bildschirm und Tastatur an den KI-Rechner anschließen, dort anmelden und nur den dritten Befehl mit „ufw“ aus Schritt 4 mit der richtigen Adresse Ihres PCs eingeben. |
| `ollama ps` zeigt nur die Überschrift | Das Modell ist noch nicht geladen. Zuerst Schritt 8, dann Schritt 9. |
| `ollama ps` zeigt „CPU“ statt „100% GPU“ | Das Modell passt nicht auf die Karte oder der Treiber fehlt. Schritt 3 prüfen, sonst das kleinere Modell nehmen. |
| Modell „not found“ | Der Name in Praxisherz muss genau so geschrieben sein, wie `ollama list` ihn zeigt. |
| Praxisherz meldet „KI-Dienst nicht erreichbar“ | Ist der Rechner an? Stimmt seine Adresse noch? Steht in Schritt 4 die richtige Adresse von Praxisherz? |
| Antworten dauern sehr lange | In Praxisherz den Haken „Denkmodus“ entfernen. Schritte 8 und 9 prüfen. |
| Lange Briefe werden nur zum Teil erfasst | Schritte 8 und 9 prüfen: Unter „CONTEXT“ muss mindestens `8192` stehen, sonst Schritt 6 wiederholen. |
| Whisper startet nicht | Meldungen ansehen mit `sudo docker logs --tail 30 whisper`. Meist fehlt das Zusatzpaket aus Schritt 10, oder das Modell konnte nicht geladen werden. |
| „The container name "/whisper" is already in use“ | Whisper gibt es schon. Erst `sudo docker rm -f whisper` eingeben, dann Schritt 11 wiederholen. Das geladene Modell bleibt erhalten. |
| „File exists“ oder eine Rückfrage beim Schlüssel von NVIDIA | Der Schlüssel ist schon da. Mit `y` überschreiben. |
| Aufnahmen brauchen sehr lange | Mit `nvidia-smi` prüfen, ob außer Ollama ein zweiter Eintrag (`python`) in der Tabelle steht. Fehlt er, rechnet Whisper ohne Grafikkarte: Schritt 10 prüfen. |
| Der Rechner wacht nicht auf | Schritt 14 prüfen. Wecken geht nur per Kabel und im selben Netz, nicht über einen Router hinweg. |
| Er fährt nicht herunter | Die Meldung auf der Karte „KI-Rechner“ nennt den Grund. Meist fehlen die vier Befehle aus Schritt 15. |

Meldungen von Ollama zeigt dieser Befehl:

```bash
journalctl -u ollama -n 30
```
