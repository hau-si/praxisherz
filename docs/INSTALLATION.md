# Installation Praxisherz (Basis)

**Für die Praxis** gibt es eine Anleitung Schritt für Schritt ohne Fachsprache: im Programm unter „Hilfe“ (`/hilfe/installation`, Datei `core/hilfe/installation.md`).
Diese Datei hier ist für die betreuende IT. Was dabei technisch passiert: `docs/ARCHITEKTUR.md`.
Prüfliste für die Test-VM: `docs/VM-TEST.md`.

## Voraussetzungen

- VM mit **Ubuntu Server 26.04 LTS** (aktuelles Abbild, derzeit 26.04.1), frisch installiert.
- Mindestens 2 CPU-Kerne, 4 GB Arbeitsspeicher, 50 GB Festplatte; empfohlen 4 Kerne, 8 GB Arbeitsspeicher, 200 GB Festplatte (der Installer warnt, wenn weniger als das Minimum da ist).
- Feste IP-Adresse im Praxisnetz und ein Name im DNS der Praxis bzw. im Router, z. B. `praxisherz`.
  Passkeys funktionieren nur über einen Namen, nicht über eine IP-Adresse.
- Internetzugang für Pakete und Updates.

## Installation von Hand

1. Ubuntu Server 26.04 installieren – die normale Variante „Ubuntu Server“, nicht „minimized“ (Sprache Deutsch, Tastatur Deutsch, Zeitzone Europe/Berlin, OpenSSH-Server an).
2. Anmelden und Praxisherz holen und installieren – ohne weitere Angaben:

   ```sh
   sudo apt-get install -y git
   git clone https://github.com/hau-si/praxisherz.git
   cd praxisherz
   sudo bash installer/install.sh
   ```

   Der Installer nimmt die IP-Adresse(n) und den Rechnernamen der VM. Den endgültigen Namen und den Praxisnamen legt
   ein Admin danach unter **Einrichtung → Server** fest. Wer es gleich richtig haben will, kann beides auch mitgeben:
   `--name praxisherz --name 192.0.2.10 --praxis "Praxis Dr. Beispiel"`.
3. Am Ende zeigt der Installer
   - die Adresse(n), unter denen Praxisherz erreichbar ist (zunächst über die IP),
   - den **Fingerabdruck der Zertifizierungsstelle** (zum Vergleich auf den Arbeitsplätzen),
   - den **einmaligen Einrichtungslink** für den ersten Admin (gilt 3 Tage). In dieser Zeit und solange es keinen Admin gibt,
     genügt es auch, die Adresse zu öffnen: Dort erscheint gleich die Seite „Einrichtung“, ohne Link.
4. Auf dem ersten Arbeitsplatz `https://<IP-der-VM>/ca.crt` laden und als **vertrauenswürdige
   Stammzertifizierungsstelle** eintragen (Windows: Doppelklick → Zertifikat installieren → Lokaler Computer →
   „Vertrauenswürdige Stammzertifizierungsstellen“). Fingerabdruck vergleichen. Das ist nur für diesen ersten Zugriff
   nötig: Weitere PCs bekommen das Zertifikat mit dem Paket unter **Einrichtung → Arbeitsplätze** (siehe Schritt 8).
5. Adresse oder Einrichtungslink öffnen, ersten Admin anlegen, Authenticator-App einrichten (dringend empfohlen, keine Pflicht), Wiederherstellungscodes ausdrucken.
6. **Einrichtung → Server:** Namen festlegen, unter dem die Arbeitsplätze Praxisherz erreichen (z. B. `praxisherz`,
   Eintrag im DNS bzw. Router nötig), dazu den Praxisnamen. Das Server-Zertifikat wird dabei neu ausgestellt; die
   Zertifizierungsstelle bleibt. Passkeys funktionieren nur über diesen Namen.
7. **Startseite → Einrichtung** zeigt, was noch fehlt: zweiter Admin, Firewall, Netzwerkspeicher, Sicherung,
   Schlüsselblatt, Schnappschüsse am NAS, Probe-Wiederherstellung – und darunter die Punkte der Module.
   Die Firewall ist auf neuen Servern schon an (nur private Netze). Kommt niemand mehr auf die Seite: an der Konsole `sudo praxisherz-firewall aus`.
8. **Einrichtung → Arbeitsplätze:** Auf jedem Windows-PC einmal `Praxisherz-Setup.exe` ausführen und den PC danach dort freigeben. Der Praxisherz-Agent
   richtet Zertifikat, Starter für T2med und die virtuellen Drucker der Module ein und hält sie aktuell. Für Mac, Linux
   oder wenn etwas schiefgeht, steht dort jeder Schritt zum Aufklappen (Zertifikat, auch für Handy und Tablet, und Drucker von Hand).

## Eigener KI-Server (freiwillig)

Praxisherz kann Texte zusammenfassen und Aufnahmen in Text umwandeln, ohne dass Inhalte die Praxis verlassen. Dafür braucht es einen zweiten Rechner mit Grafikkarte.
Welche Karte zu welchem Modell passt und wie Sie ihn einrichten, steht in der Hilfe im Programm (Quelle: [core/hilfe/ki-server.md](../core/hilfe/ki-server.md)).

## Unbeaufsichtigt (autoinstall)

`installer/autoinstall.yaml` ist eine Vorlage für die **Standard-ISO** von Ubuntu Server 26.04 (keine eigene ISO):

1. Platzhalter in `<SPITZEN KLAMMERN>` ersetzen; Passwort-Hash mit `mkpasswd -m yescrypt` erzeugen.
2. Datei als `user-data` zusammen mit einer leeren `meta-data` auf ein kleines zweites Laufwerk mit der Bezeichnung
   `CIDATA` legen (z. B. `cloud-localds seed.iso user-data meta-data`) und beides an die VM hängen.
3. Von der Standard-ISO starten. **Achtung:** das größte Laufwerk der VM wird ohne Rückfrage gelöscht.
4. Beim ersten Start läuft der Installer von Praxisherz von selbst. Den Einrichtungslink zeigt danach
   `sudo journalctl -u praxisherz-erstinstallation` bzw. `sudo praxisherz-admin einrichtungslink`.

## Fertige VM (vm/): einfachster Weg

Auf **https://download.praxisherz.de** gibt es Praxisherz als fertige virtuelle Maschine: `praxisherz-vm.ova` für VMware, VirtualBox und Proxmox (Import über die Oberfläche sicher ab 8.3)
und `praxisherz-vm-hyperv.zip` (Festplatte `praxisherz.vhdx` für Hyper-V Generation 2, Sicherheit: „Microsoft UEFI-Zertifizierungsstelle“). Die Seite zeigt die
Schritte je Programm. Grundlage ist das offizielle Ubuntu-Server-26.04-Cloud-Abbild mit 50 GB Festplatte; wer sie vor dem ersten Start vergrößert (empfohlen 200 GB),
bekommt den Platz beim Start von selbst. Gebaut wird nur aus `main` (`.github/workflows/vm.yml`, Release „vm-abbild“, monatlich neu); die VM installiert dann den
Kanal „stabil“. Ist die gefundene Version nicht signiert oder gibt es noch keine Endversion (dann die neueste Vorabversion), erscheint am Bildschirm eine
Warnung; die fertige VM installiert ohne Rückfrage weiter (`--ohne-rueckfrage`). Die Start-ISO fragt bei nicht signierten Versionen „Trotzdem installieren? (j/n)“.

Der erste Start läuft ohne Eingabe durch. Die VM enthält kein cloud-init (es hing beim ersten Start); `praxisherz-vorbereiten.service` vergrößert bei jedem Start
Partition und Dateisystem auf die Plattengröße und erzeugt fehlende SSH-Hostschlüssel. Auf das Netz wartet sie höchstens 30 Sekunden, eine serielle Schnittstelle
braucht sie nicht, und das GRUB-Menü steht 3 Sekunden (Notfall: `e`, Startoptionen ändern). Der Wartungszugang `praxisadmin` (Konsole und SSH) bekommt ein
zufälliges erstes Passwort, das auf der ersten Konsole und am Anmeldebildschirm steht und gültig bleibt, bis es jemand ändert (es steht auch auf dem Schlüsselblatt der Sicherung); der Hinweis verschwindet, sobald das Blatt als gedruckt bestätigt ist. Danach installiert
er die beim Bauen mitgelieferte Basis (`/usr/share/praxisherz-iso/basis`, aus `vm/basis_holen.py`; kein Download, `praxisherz-erststart.service`, Fortschritt mit
`journalctl -fu praxisherz-erststart`). Den **Lizenzschlüssel** trägt die Praxis danach im Browser ein (Einrichtung → Updates → Lizenz; bis dahin 21 Tage Frist,
der Überblick zeigt den Punkt rot). Updates kommen erst mit Schlüssel. Fehlt die mitgelieferte Basis, fragt der Server wie früher am Bildschirm nach dem Schlüssel. Netz per DHCP, Servername `praxisherz`, Tastatur deutsch, Zeitzone Berlin. Arbeitsspeicher wie im Betrieb (4 GB genügen).
Geprüft in einer Test-VM (QEMU), noch mit cloud-init und Passwortabfrage: Anmeldung, Netz, Vergrößern der Platte; der Stand ohne cloud-init ist noch nicht gestartet, nicht mit VMware, Hyper-V, VirtualBox oder Proxmox selbst.

## Start-ISO (iso/)

**Lizenzschlüssel:** Seit Basis 0.22.0-beta.324 bringt auch die Start-ISO die neueste Basis mit (`/praxisherz/basis` auf der ISO; die Installation
kopiert sie nach `/usr/share/praxisherz-iso/basis`). Der erste Start installiert daraus ohne Download und ohne Schlüssel; den Schlüssel
(`PH-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX`, ein Testschlüssel genügt) trägt die Praxis danach im Browser ein (Einrichtung → Updates → Lizenz, 21 Tage Frist).
Findet die Installation die Basis auf dem Startmedium nicht, fragt der Server wie früher am Bildschirm nach dem Schlüssel und lädt über den
Lizenzserver. Noch nicht an einem echten Rechner ausprobiert.

Die kleine Start-ISO (rund 130–180 MB) gibt es auf **https://download.praxisherz.de** (ohne Lizenzschlüssel, mit Prüfsumme und Anleitung je VM-Programm).
Sie wird von `.github/workflows/iso.yml` als GitHub-Release **„start-iso“** gebaut; die Download-Seite reicht sie über den Lizenzserver weiter. Auf Windows reicht: Datei laden, mit Rufus oder balenaEtcher auf einen USB-Stick schreiben (oder an die VM hängen),
davon starten.

- **Voraussetzungen:** Internet per DHCP beim Start, mindestens 2 Prozessorkerne und 50 GB Festplatte (empfohlen 4 Kerne, 200 GB) und **zum Installieren 8 GB Arbeitsspeicher**: Ubuntu Server 26.04.1 wird beim Start geladen
  (2,7 GB) und im Arbeitsspeicher gehalten; mit 4 oder 6 GB bricht der Start mit „Unable to find a live file system“ ab (getestet 30.11.2026). Nach der Installation genügen 4 GB. Eine feste Adresse für den Download: Menüeintrag mit „e“ bearbeiten (Hinweis steht in der Menüdatei).
- **Eingaben:** Nur drei Ubuntu-Bildschirme bleiben: **Netzwerk** (DHCP oder feste Adresse), **Datenträger** (Platte und Größe, Rest bleibt frei)
  und **Servername/Benutzer/Passwort** (nichts vorbelegt; empfohlen: Servername `praxisherz`, Benutzer `praxisadmin`). Sprache, Tastatur (de), Zeitzone, SSH-Server und Sicherheitsupdates laufen ohne Rückfrage.
- **Startmenü:** Vorgabe ist *Endversion*: die neueste Endversion aus `main`; ist sie nicht signiert oder gibt es noch keine (dann die neueste Vorabversion), erscheint am
  Bildschirm eine Warnung mit Rückfrage (j/n). Dazu *nur signierte Endversion* und *Beta-Vorabversionen*. Einträge für Zweige gibt es nicht.
- **Danach** holt `praxisherz-holen` beim ersten Start das neueste Release des Kanals, prüft die Ed25519-Signatur mit den Schlüsseln aus
  `installer/release-keys` (in der ISO eingebettet), packt es nach `/opt/praxisherz-installer` und startet `install.sh`. Schlägt etwas fehl, bleibt das
  System bestehen und der Dienst versucht es nach 2 Minuten erneut (`sudo journalctl -u praxisherz-erstinstallation`).
- **Adresse des Servers:** Der Anmeldebildschirm am Server zeigt von Anfang an `https://<Adresse>` für die Einrichtung im Browser (Datei `/etc/issue.d/praxisherz.issue`).
- **Bauen:** `bash iso/bauen.sh` (Linux, braucht `xorriso`, `gpgv`): lädt die Ubuntu-ISO, prüft sie gegen `SHA256SUMS` mit GPG-Signatur (fester
  Fingerabdruck der Ubuntu-CD-Schlüssel), entfernt das große Dateisystem und ergänzt Menü und Autoinstall (Bezeichnung `CIDATA`).
- **Stand:** Download, Signaturprüfung, Seed und Menü sind mit `iso/tests` getestet. **Der Start von der ISO ist noch nicht auf einer VM geprüft**
  (offene Punkte: ob cloud-init den Seed über die Bezeichnung `CIDATA` findet, ob Secure Boot mit dem verkleinerten Abbild startet).

## Was der Installer einrichtet

- nginx und php-fpm (nur Praxisherz; die Beispielseite der Distribution wird abgeschaltet), eigene Zertifizierungsstelle.
- Dienste der Basis: Firewall, Updates, Verbindungen, Netzwerkspeicher, Sicherung, Einrichtungs-Überblick.
- **CUPS und Samba als Druckserver** aus festen Vorlagen. Vorher werden die Vorlagen geprüft (`cupsd -t`, `testparm`),
  die ursprünglichen Dateien liegen unter `/etc/praxisherz/original/`. Samba hat keine Dateifreigaben, nur SMB 3, kein NetBIOS.
  Die Firewall lässt beides nur aus privaten Netzen zu; eingrenzen unter **Einrichtung → Sicherheit → Firewall** (IPP 631, Windows-Freigabe 445).
  Arbeitsgruppe: **Einrichtung → Drucker → Windows-Netz**. Windows 11 Pro (ab 24H2) lässt Gastzugriff auf
  Windows-Freigaben nicht mehr zu: dort über IPP drucken.
- Automatische Sicherheitsupdates der Distribution **ohne automatischen Neustart**.
- AppArmor-Ergänzungen für Programme, die Module anmelden (`gs`, `qpdf`).

- **Systemprotokoll** auf 50 MB und 7 Tage begrenzt (eigene Werte unter `/etc/systemd/journald.conf*` gelten weiter); geladene Paketdateien löscht Ubuntu wöchentlich.

Mehrfaches Ausführen ist erlaubt; Schlüssel, Zertifizierungsstelle, Daten und eigene Einstellungen bleiben erhalten.

## Die VM wächst

Die Datei einer virtuellen Festplatte wächst mit jedem Block, der einmal beschrieben wurde. Gelöschtes gibt sie nur frei, wenn der Datenträger der VM „TRIM“ kann.
Praxisherz schreibt deshalb wenig, räumt einmal in der Woche auf und meldet freie Blöcke, wo es geht (`fstrim`).

Ob es geht, zeigt **Einrichtung → Server → Zustand → Speicherplatz** oder am Server `lsblk -D`: Steht bei DISC-MAX `0B`, geht es nicht. Dann hilft nur das VM-Programm:

- **Synology Virtual Machine Manager:** Die virtuelle Festplatte meldet nichts zurück, und verkleinern lässt sie sich dort nicht. Abhilfe: Sicherung prüfen, neue VM anlegen,
  mit `sudo bash installer/install.sh --wiederherstellen` alles zurückholen, alte VM löschen. Nötig ist das nur, wenn der Platz am NAS knapp wird.
- **Proxmox/QEMU:** Festplatte als VirtIO SCSI mit „Discard“ einrichten, danach `sudo fstrim -av`.
- **Hyper-V (VHDX):** meldet freie Blöcke zurück; die Datei verkleinert „Datenträger bearbeiten → Komprimieren“ bei ausgeschalteter VM.
- **VMware:** dünn bereitgestellte Festplatte und Hardware-Version 11 oder neuer; sonst bei ausgeschalteter VM „Compact“.

Vorher immer eine Sicherung machen. Diese Wege stammen aus den Beschreibungen der Hersteller und sind nicht mit Praxisherz ausprobiert.

## Weitere Aufrufe

| Aufruf | Zweck |
|---|---|
| `sudo bash installer/install.sh --admin-reset NAME` | Admin-Zugang an der Konsole zurücksetzen (neuer Einrichtungslink) |
| `sudo bash installer/install.sh --kanal beta` | Update-Kanal festlegen (`stabil` oder `beta`) |
| `sudo bash installer/install.sh --wiederherstellen` | Neue VM nach Totalausfall: Angaben vom Schlüsselblatt eingeben, alles kommt zurück |
| `sudo praxisherz-sicherung einstellungen-einspielen DATEI` | Export der Einstellungen zurücklegen, danach Installer erneut ausführen |
| `sudo praxisherz-admin speicherplatz` / `speicherplatz aufraeumen` | Zeigen, was Platz braucht, bzw. Entbehrliches löschen (sonst Einrichtung → Server → Zustand) |
| `sudo praxisherz-admin protokoll an 1h` / `aus` | Ausführliches Protokoll für eine Stunde ein- bzw. ausschalten |
| `sudo praxisherz-module liste` | Installierte und verfügbare Module (sonst Einrichtung → Module im Webinterface) |
| `sudo praxisherz-module installieren kasse` / `entfernen kasse [--daten-loeschen]` | Modul an der Konsole installieren bzw. entfernen |

## Nach einem Totalausfall

1. Neue VM wie oben, Praxisherz herunterladen.
2. `sudo bash installer/install.sh --wiederherstellen` und die Angaben vom Schlüsselblatt eingeben (Netzwerkspeicher oder,
   wenn auch der ausgefallen ist, Auswahl 5 „Onlinespeicher“)
   (Ablage, Passwort). Bei SFTP zeigt der Installer den neuen SSH-Schlüssel des Servers; ihn kurz am NAS erlauben.
3. Servername und Zertifizierungsstelle sind die alten: Die Arbeitsplätze müssen nichts neu einrichten.
4. Am Ende installiert der Installer die gesicherten Module wieder und legt die Drucker der Praxis neu an. Was er nicht selbst
   herstellen kann, listet er unter „Nach der Wiederherstellung ist noch zu tun“ auf (z. B. ein Modul, das gerade nur in einer
   älteren Version angeboten wird, einen ausgeschalteten Drucker oder das Kennwort einer Dateifreigabe). Fehlende Module zeigt
   auch Einrichtung → Sicherung als Warnung, bis sie installiert sind.
