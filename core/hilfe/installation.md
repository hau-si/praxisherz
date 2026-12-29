---
titel: Praxisherz installieren – Schritt für Schritt
kurz: Vom Herunterladen bis zum ersten Arbeitstag: Server starten, anmelden, PCs einrichten, T2med verbinden, Daten sichern.
gruppe: Erste Schritte
reihe: 10
suche: installation installieren einrichten aufsetzen server neu nas synology virtuelle maschine vm hyper-v windows usb stick rufus lizenzschlüssel zertifikat warnung erste einrichtung anleitung
programm: /verwaltung/assistent
symbol: herunter
seiten: /verwaltung/einrichtung#fertig /verwaltung/praxis#assistent /verwaltung/server#teil-3 /verwaltung/sicherheit?bereich=firewall#firewall /verwaltung/t2med#teil-5
aufgaben: nein
stand: 29.12.2026
---
Diese Anleitung führt Sie vom Herunterladen bis zum ersten Arbeitstag. Sie brauchen kein Technikwissen. Gehen Sie die Teile der Reihe nach durch und haken Sie auf dem Ausdruck ab, was fertig ist. Läuft Praxisherz bei Ihnen schon, steigen Sie bei [Teil 2](#teil-2) ein.

Praxisherz läuft auf **einem** Gerät in Ihrer Praxis, dem **Server**. Das ist ein Rechner, der immer eingeschaltet bleibt. Alle anderen PCs, Tablets und Handys öffnen Praxisherz im Browser, also im Programm für Internetseiten (Edge, Chrome, Firefox, Safari).

> Tipp: So lesen Sie die Anleitung: Was Sie anklicken oder ausfüllen, ist hervorgehoben, zum Beispiel [[Speichern]]. „Einrichtung → Server“ heißt: links in Praxisherz erst [[Einrichtung]] anklicken, dann [[Server]].

## Das brauchen Sie {#vorher}
- [ ] **Ein Gerät, das immer läuft:** ein Synology-NAS, ein Windows-PC oder ein eigener kleiner Rechner. Ein NAS ist ein Netzwerkspeicher, also ein Kasten mit Festplatten, auf dem die Praxis ihre Dateien ablegt. Was davon passt, steht im nächsten Abschnitt. Für Praxisherz müssen darauf 8 GB Arbeitsspeicher und 200 GB Festplatte frei sein; das Mindeste sind 4 GB und 50 GB.
- [ ] **Internet und ein Netzwerkkabel** zum Gerät. WLAN reicht für den Server nicht.
- [ ] **Ihr Handy** mit einer Authenticator-App. Das ist eine kostenlose App, die für die Anmeldung immer neue Zahlencodes zeigt, zum Beispiel Aegis, 2FAS oder die Apps von Google und Microsoft.
- [ ] **Zeit:** einen ruhigen Nachmittag ohne Sprechstunde. Das ist grob geschätzt; der Server arbeitet dabei lange allein.
- [ ] **Jemanden, der helfen kann:** Ihre IT-Betreuung für Router und T2med. Alles andere schaffen Sie selbst.

> Tipp: So sehen Sie, was Ihr Gerät kann: In Windows [[Start]], [[Einstellungen]], [[System]] und ganz unten [[Info]] anklicken. „RAM“ ist der Arbeitsspeicher; bei „Edition“ steht, ob Sie Windows Pro oder Home haben. Bei Synology steht beides in der [[Systemsteuerung]] unter [[Info-Center]].

### Ihr Zettel zum Aufschreiben
Drucken Sie diese Seite (am PC die Tasten Strg und P) oder schreiben Sie die Liste ab. Bewahren Sie den ausgefüllten Zettel im Tresor auf.

| Was | Wann Sie es bekommen | Ihr Eintrag |
|---|---|---|
| Adresse des Servers (`https://…`) | Teil 1, am Bildschirm des Servers | |
| Wartung: Benutzer `praxisadmin` und Passwort | Teil 1, am Bildschirm des Servers | |
| Ihr Anmeldename in Praxisherz | Teil 2, Sie wählen ihn selbst | |
| Fingerabdruck des Servers (eine lange Reihe aus Buchstaben und Ziffern, daran erkennen Sie Ihren Server) | Teil 4, auf der Seite „Arbeitsplätze“ | |

> Achtung: Ihr eigenes Passwort für Praxisherz gehört nicht auf den Zettel. Es ist auch ein anderes als das Passwort für die Wartung.

## Welcher Weg passt zu mir? {#weg}
| Sie haben … | Nehmen Sie | Gut zu wissen |
|---|---|---|
| ein Synology-NAS der Plus-Reihe mit mehr als 8 GB Arbeitsspeicher | [Weg A](#weg-a) | Kein weiteres Gerät nötig. Einfache Modelle ohne „+“ im Namen reichen meist nicht. |
| einen Windows-PC oder Windows-Server, der Tag und Nacht läuft (Windows 11 Pro oder Enterprise, nicht Home) und mindestens 16 GB Arbeitsspeicher hat | [Weg B](#weg-b) | Startet der PC neu, ist Praxisherz kurz weg. |
| nichts davon oder ein altes NAS | [Weg C](#weg-c) | Ein kleiner Rechner (Mini-PC) nur für Praxisherz, mit mindestens 8 GB Arbeitsspeicher. Alles, was darauf ist, wird gelöscht. |
| eine IT-Betreuung mit Proxmox, VMware oder VirtualBox | [Weg D](#weg-d) | Die IT importiert die fertige Datei. |

**Unsere Empfehlung:** Haben Sie ein passendes NAS, nehmen Sie Weg A. Sonst ist ein eigener kleiner Rechner auf Dauer ruhiger als ein PC, an dem auch gearbeitet wird.

Bei A, B und D läuft Praxisherz als **virtuelle Maschine**. Das ist ein Rechner im Rechner: Er teilt sich das Gerät mit anderen Programmen, arbeitet aber für sich.

## Teil 1: Server starten {#teil-1}
Klicken Sie unten auf den Weg, den Sie gewählt haben; er klappt dann auf. Die anderen lassen Sie zu. Danach geht es bei [„Der erste Start“](#erster-start) weiter.

Die Bezeichnungen in fremden Programmen können je nach Version leicht abweichen.

::: Weg A – Synology-NAS {#weg-a}
Ob Ihr NAS geeignet ist, zeigt die [Liste von Synology](https://www.synology.com/de-de/dsm/packages/Virtualization). Das Paket dazu heißt „Virtual Machine Manager“. Das NAS braucht außerdem einen Speicherbereich mit dem Dateisystem Btrfs; das sehen Sie auf dem NAS im Speicher-Manager. Fehlt eines von beiden, nehmen Sie Weg C.

> Achtung: Manche Plus-Modelle haben höchstens 6 GB Arbeitsspeicher, zum Beispiel DS224+, DS225+ und DS423+. Dort bleiben für Praxisherz nur 4 GB (4096 MB). Das ist sehr knapp. Besser ist ein Gerät mit deutlich mehr als 8 GB.

#### Datei herunterladen
Öffnen Sie an Ihrem PC [download.praxisherz.de](https://download.praxisherz.de) und laden Sie die [[OVA-Datei]]. Synology wird auf der Seite nicht genannt; es ist trotzdem diese Datei.
> Danach: Im Ordner „Downloads“ liegt eine große Datei, die auf `.ova` endet. Das Laden kann eine Weile dauern.

#### Virtual Machine Manager installieren
Melden Sie sich am NAS an. Öffnen Sie das [[Paket-Zentrum]], suchen Sie „Virtual Machine Manager“ und klicken Sie auf [[Installieren]]. Öffnen Sie das Programm danach und folgen Sie dem Assistenten. Er fragt, auf welchem Speicherbereich die Maschinen liegen sollen.
> Danach: Der Virtual Machine Manager zeigt links den Eintrag „Virtuelle Maschine“.

#### Datei importieren
Klicken Sie auf [[Virtuelle Maschine]], dann neben [[Erstellen]] auf den kleinen Pfeil und auf [[Importieren]]. Wählen Sie [[Importieren aus OVA-Dateien]] und danach die Datei von Ihrem PC. Wählen Sie den Speicherbereich aus und klicken Sie auf [[Weiter]].
> Danach: Die Seite „Basisspezifikationen“ mit Name, CPU und Speicher erscheint. „CPU“ sind die Prozessorkerne, also das Rechenwerk.

#### Größe und Netzwerk einstellen
Tragen Sie auf der Seite [[Basisspezifikationen]] ein:
- Name: `praxisherz`
- CPU: 4, mindestens 2
- Arbeitsspeicher: 8 GB (8192 MB). Bei wenig Speicher im NAS 4 GB (4096 MB).
- Grafikkarte: **vga** statt „vmvga“

Das vorgeschlagene Netzwerk lassen Sie stehen. Bei [[Autostart]] wählen Sie „Ja“, damit Praxisherz nach einem Stromausfall von selbst startet. Mit [[Weiter]] kommen Sie jeweils zur nächsten Seite.
> Danach: Am Ende erscheint die Seite „Zusammenfassung“.

#### Noch nicht einschalten
Nehmen Sie auf der Seite [[Zusammenfassung]] den Haken bei [[Virtuelle Maschine nach Erstellung einschalten]] weg. Klicken Sie auf [[Übernehmen]].
> Danach: In der Liste steht „praxisherz“. Der Zustand ist „ausgeschaltet“, sobald der Import fertig ist.

#### Festplatte vergrößern
Wählen Sie „praxisherz“ aus und klicken Sie auf [[Bearbeiten]]. Setzen Sie beim Speicher die Größe der virtuellen Festplatte auf 200 GB und speichern Sie. Machen Sie das jetzt, solange die Maschine ausgeschaltet ist.
> Danach: Die Maschine steht unverändert in der Liste. Den neuen Platz übernimmt Praxisherz beim ersten Start von selbst.
> Klappt nicht: Finden Sie die Einstellung nicht, lassen Sie die Größe, wie sie ist. 30 GB reichen für den Anfang; die IT kann sie später vergrößern.

#### Einschalten und Bildschirm öffnen
Klicken Sie auf [[Einschalten]], dann auf [[Verbinden]].
> Danach: Ein neues Fenster zeigt einen schwarzen Bildschirm mit weißer Schrift. Weiter bei [„Der erste Start“](#erster-start).
:::

::: Weg B – Windows-PC oder Windows-Server {#weg-b}
Windows bringt ein eigenes Programm für virtuelle Maschinen mit: „Hyper-V“. Es ist in Windows 11 Pro und Enterprise und in Windows Server enthalten, nicht in Windows Home. Mit Windows Home nehmen Sie besser Weg C.

#### Datei herunterladen und entpacken
Öffnen Sie auf diesem PC [download.praxisherz.de](https://download.praxisherz.de) und laden Sie [[Hyper-V (ZIP)]]. Klicken Sie die Datei mit der rechten Maustaste an und wählen Sie [[Alle extrahieren]]. Verschieben Sie die entpackte Datei in einen festen Ordner, zum Beispiel `C:\Praxisherz-Server`.
> Danach: Im Ordner liegt die Datei `praxisherz.vhdx`. Das ist die Festplatte des neuen Servers. Dort bleibt sie.

#### Hyper-V einschalten
Öffnen Sie über die Windows-Suche [[Windows-Features aktivieren oder deaktivieren]]. Setzen Sie den Haken bei [[Hyper-V]] und klicken Sie auf [[OK]]. Starten Sie den PC neu. Bei Windows Server schaltet das die IT im Server-Manager ein.
> Danach: Die Windows-Suche findet das Programm „Hyper-V-Manager“.
> Klappt nicht: Fehlt „Hyper-V“ in der Liste, haben Sie Windows Home. Ist der Eintrag grau, muss die IT die Virtualisierung im PC einschalten.

#### Verbindung zum Praxisnetz anlegen
Öffnen Sie den Hyper-V-Manager und klicken Sie links Ihren PC an. Rechts klicken Sie auf [[Manager für virtuelle Switches]]. Ein „virtueller Switch“ ist die Steckdose, über die der neue Server ins Praxisnetz kommt. Wählen Sie [[Extern]] und [[Virtuellen Switch erstellen]]. Nennen Sie ihn „Praxisnetz“, wählen Sie darunter den Anschluss mit dem Netzwerkkabel und klicken Sie auf [[OK]]. Den Haken für die gemeinsame Verwendung lassen Sie gesetzt.
> Danach: Das Internet am PC ist kurz weg und kommt gleich wieder.

#### Neue Maschine anlegen
Klicken Sie rechts auf [[Neu]] und [[Virtueller Computer]]. Der Assistent fragt nacheinander:
- Name: `praxisherz`
- Generation: **Generation 2**
- Startspeicher: 8192 MB. Wird der PC dadurch zu langsam, genügen 4096 MB. Den Haken bei „Dynamischer Arbeitsspeicher“ nehmen Sie weg.
- Verbindung: „Praxisnetz“
- Festplatte: [[Vorhandene virtuelle Festplatte verwenden]], dann `praxisherz.vhdx` auswählen

Klicken Sie auf [[Fertig stellen]].
> Danach: „praxisherz“ steht in der Liste, Zustand „Aus“.

#### Einstellungen anpassen
Klicken Sie „praxisherz“ mit der rechten Maustaste an und wählen Sie [[Einstellungen]]. Ändern Sie links nacheinander:
- [[Sicherheit]]: Vorlage „Microsoft UEFI-Zertifizierungsstelle“
- [[Prozessor]]: 4, mindestens 2
- [[Festplatte]] (unter „SCSI-Controller“): [[Bearbeiten]], dann [[Erweitern]] auf 200 GB
- [[Automatische Startaktion]]: „Virtuellen Computer immer automatisch starten“
- [[Automatische Stoppaktion]]: „Gastbetriebssystem herunterfahren“

Klicken Sie auf [[OK]].
> Danach: Das Fenster schließt sich. „praxisherz“ steht weiter auf „Aus“.

#### Energiesparen ausschalten
Öffnen Sie die Windows-Einstellungen, dort [[System]] und den Bereich zum Netzbetrieb und Energiesparen. Stellen Sie die Zeit für den Energiesparmodus auf „Nie“. Der Bildschirm darf ausgehen.
> Danach: Der PC läuft auch nachts durch. Schläft er ein, ist auch Praxisherz weg.

#### Starten und Bildschirm öffnen
Klicken Sie „praxisherz“ mit der rechten Maustaste an, wählen Sie [[Starten]] und danach [[Verbinden]].
> Danach: Ein neues Fenster zeigt einen schwarzen Bildschirm mit weißer Schrift. Weiter bei [„Der erste Start“](#erster-start).
:::

::: Weg C – eigener kleiner Rechner {#weg-c}
Sie brauchen einen Rechner mit mindestens 8 GB Arbeitsspeicher, einen Bildschirm und eine Tastatur für die Einrichtung und einen leeren USB-Stick.

> Achtung: Auf dem Rechner und auf dem USB-Stick wird alles gelöscht. Dieser Weg ist noch nicht auf einem echten Rechner ausprobiert. Nehmen Sie sich eine Person dazu, die sich damit auskennt.

#### Datei herunterladen
Öffnen Sie an Ihrem PC [download.praxisherz.de](https://download.praxisherz.de) und laden Sie die [[Start-ISO]]. Laden Sie außerdem das kostenlose Programm [Rufus](https://rufus.ie/de/). Es schreibt die Datei auf den Stick.
> Danach: Im Ordner „Downloads“ liegen zwei Dateien; die Start-ISO endet auf `.iso`.

#### USB-Stick vorbereiten
Stecken Sie den Stick ein und starten Sie Rufus. Klicken Sie auf [[AUSWAHL]] und wählen Sie die Start-ISO. Klicken Sie auf [[START]]. Fragt Rufus nach dem Modus, nehmen Sie [[Im ISO-Image-Modus schreiben (Empfohlen)]].
> Danach: Der Balken in Rufus ist grün und zeigt „FERTIG“.
> Klappt nicht: Startet der Rechner später nicht vom Stick, schreiben Sie ihn noch einmal und wählen dabei den DD-Image-Modus.

#### Rechner vom Stick starten
Schließen Sie am neuen Rechner Bildschirm, Tastatur und Netzwerkkabel an und stecken Sie den Stick ein. Schalten Sie ihn ein und drücken Sie sofort mehrmals die Taste für das Startmenü. Oft ist es F12, F11 oder F8; sie steht kurz am Bildschirm. Wählen Sie den USB-Stick.
> Danach: Ein Menü von Praxisherz erscheint. Warten Sie; nach 15 Sekunden geht es von selbst weiter. Dann lädt der Rechner bis zu 15 Minuten lang, dabei läuft viel Text über den Bildschirm.

#### Drei Fragen beantworten
Die Maus geht hier nicht. Mit der Tabulatortaste (links, mit den zwei Pfeilen) springen Sie zum nächsten Feld oder zur Schaltfläche unten, mit der Eingabetaste bestätigen Sie.
- **Netzwerk:** nichts ändern, bestätigen.
- **Datenträger:** die Festplatte des Rechners wählen und das Löschen bestätigen.
- **Namen und Passwort:** Servername `praxisherz`, Benutzer `praxisadmin`, dazu ein eigenes Passwort. Schreiben Sie es auf den Zettel bei „Wartung“.

> Danach: Der Rechner arbeitet eine Weile. Am Ende steht unten „Reboot Now“ (jetzt neu starten).

#### Neu starten
Wählen Sie [[Reboot Now]] und ziehen Sie den Stick ab. Fragt der Rechner später „Trotzdem installieren? (j/n)“, tippen Sie `j` und drücken die Eingabetaste. Die Frage kommt, weil die Datei noch nicht mit einer Unterschrift des Herausgebers versehen ist.
> Danach: Der Rechner startet von seiner Festplatte.  Weiter bei [„Der erste Start“](#erster-start).
:::

::: Weg D – Proxmox, VMware oder VirtualBox (für die IT) {#weg-d}
- Datei: [[OVA-Datei]] von [download.praxisherz.de](https://download.praxisherz.de). Dort stehen auch die Schritte je Programm. In Proxmox geht der Import über die Oberfläche sicher ab Version 8.3.
- Netzwerk: Brücke (Bridge) ins Praxisnetz, Adresse per DHCP. Kein NAT.
- 4 Kerne, 8 GB, Festplatte vor dem ersten Start auf 200 GB vergrößern.
- Automatischen Start beim Hochfahren einschalten, in Proxmox „Start at boot“.

Mehr für Fachleute steht in der Datei `docs/INSTALLATION.md` im Quelltext von Praxisherz.
:::

### Der erste Start {#erster-start}

#### Warten, nichts eintippen
Praxisherz richtet sich jetzt selbst ein. Das dauert etwa 10 bis 30 Minuten, bei langsamem Internet länger. Eine Warnung mit vielen Ausrufezeichen kurz nach dem Start ist normal. Schalten Sie das Gerät nicht aus.
> Danach: Der Text hält an. Am Bildschirm steht eine Adresse, die mit `https://` beginnt, und darunter „praxisherz login:“. Dort geben Sie nichts ein.
> Klappt nicht: Hinter `https://` stehen keine Zahlen, oder es erscheint „ABGEBROCHEN“ oder „Neuer Versuch in 2 Minuten“? Dann fehlt fast immer das Internet. Lesen Sie weiter bei [„Wenn etwas nicht klappt“](#probleme).

#### Zwei Dinge aufschreiben
Schreiben Sie auf Ihren Zettel; ein Foto vom Bildschirm hilft beim Abschreiben:
- die Adresse, zum Beispiel `https://192.0.2.10` (bei Ihnen stehen andere Zahlen),
- Benutzer und Passwort hinter „Wartung (Konsole/SSH)“. Bei Weg C haben Sie beides selbst gewählt.

Den Wartungszugang brauchen Sie nur im Notfall, direkt am Bildschirm des Servers. Im Browser gilt er nicht. Sie müssen das Passwort nicht ändern.

Das Fenster mit dem Bildschirm dürfen Sie jetzt schließen, den Rechner aus Weg C lassen Sie einfach an. Der Server läuft weiter.

## Teil 2: Erstes Anmelden und Einrichtungsassistent {#teil-2}
Ab jetzt arbeiten Sie an Ihrem normalen PC im Browser.

#### Praxisherz öffnen
Tippen Sie die Adresse vom Zettel oben in die Adresszeile, mit `https://` am Anfang. Der Browser warnt: „Ihre Verbindung ist nicht privat“ oder ähnlich. Das ist beim ersten Mal in Ordnung, denn Ihr PC kennt den Ausweis Ihres Servers noch nicht. Klicken Sie auf [[Erweitert]] und dann auf [[Weiter zu …]]. In Firefox heißt es [[Risiko akzeptieren und fortfahren]], in Safari [[Details einblenden]] und dann der Link zum Öffnen der Website.
> Danach: Die Seite „Einrichtung“ von Praxisherz erscheint.
> Achtung: Bestätigen Sie so eine Warnung nur bei der Adresse von Ihrem Zettel und nur im eigenen Praxisnetz. Ab Teil 4 kommt sie an eingerichteten PCs nicht mehr.

#### Ihr Konto anlegen
Tragen Sie einen kurzen Anmeldenamen und Ihren Namen ein. Denken Sie sich ein Passwort mit mindestens 10 Zeichen aus und tippen Sie es zweimal. Klicken Sie auf [[Speichern]].
![Seite „Einrichtung“ mit den Feldern Anmeldename, Name, Neues Passwort und dem Knopf Speichern](erstes-konto.png "Mit diesem Konto verwalten Sie Praxisherz. In der Fachsprache heißt es Admin-Konto.")
> Danach: Sie sind angemeldet und sehen „Authenticator-App einrichten“.
> Klappt nicht: Diese Seite gibt es nur in den ersten 3 Tagen und nur, solange noch kein Konto da ist. Erscheint stattdessen die Anmeldung, hat schon jemand ein Konto angelegt, oder die Zeit ist um. Was dann hilft, steht bei [„Wenn etwas nicht klappt“](#probleme).

#### Zweiten Schutz einrichten
Öffnen Sie die Authenticator-App am Handy und fügen Sie ein neues Konto hinzu. Halten Sie die Kamera auf das schwarz-weiße Quadrat am Bildschirm. Die App zeigt jetzt sechs Ziffern. Tippen Sie diese bei [[Code aus der App]] ein und klicken Sie auf [[Bestätigen]].

Sie können [[Später einrichten]] wählen. Wir raten dringend davon ab: Wer dieses Konto hat, kann alles verwalten. Fehlt der Knopf, ist Ihre Version noch etwas älter, und die App ist Pflicht.
> Danach: Eine Seite mit Wiederherstellungscodes erscheint.

#### Notfall-Codes drucken
Klicken Sie auf [[Drucken]] und legen Sie das Blatt zu Ihrem Zettel. Mit einem dieser Codes kommen Sie hinein, wenn das Handy weg ist. Klicken Sie danach auf [[Weiter]]. Ab jetzt melden Sie sich immer mit Anmeldename, Passwort und dem Code aus der App an.
> Danach: Sie sehen die Startseite. Eine kurze Tour zeigt Ihnen die wichtigsten Stellen; Sie können sie überspringen. Praxisherz ist kostenlos und braucht keinen Lizenzschlüssel.
![Startseite von Praxisherz mit der Karte „Ihr Start mit Praxisherz“ und der Liste der nächsten Schritte](startseite.png "Links führt „Einrichtung“ zu allen Einstellungen. Die Karte „Ihr Start mit Praxisherz“ zeigt, was als Nächstes dran ist.")

#### Neueste Version holen
Die Datei von der Download-Seite kann einige Wochen alt sein. Holen Sie deshalb jetzt die neueste Version, sonst sehen manche Seiten anders aus als hier.
1. Öffnen Sie **Einrichtung → Updates**.
2. Klicken Sie oben auf den runden Pfeil [[Jetzt nach Updates sehen]].
3. Steht dort eine neue Version, klicken Sie auf [[Jetzt installieren]]. Danach nichts anklicken, bis bei „Zustand“ wieder „fertig“ steht. Das dauert einige Minuten.

![Seite Updates mit einer neuen Version und dem Knopf Jetzt installieren](updates.png "Eine neue Version steht bereit.")
> Danach: Der Stand erscheint von selbst. Kurz kann „nicht erreichbar“ erscheinen; warten Sie dann zwei Minuten.
> Tipp: Wird nichts gefunden, gibt es vielleicht nur Versionen zum Testen. Unter „Kanal und Signaturprüfung“ können Sie „Beta (Vorabversionen zum Testen)“ wählen und [[Kanal speichern]]. Fragen Sie vorher den Herausgeber, ob das für Ihre Praxis gedacht ist.

#### Einrichtungsassistent starten {#assistent}
Klicken Sie ganz oben links auf das Herz mit „Praxisherz“; so kommen Sie zurück zur Startseite. Klicken Sie in der Karte „Ihr Start mit Praxisherz“ beim ersten Punkt auf [[Einrichten]]. Der Assistent hat fünf Schritte. Zuerst fragt er nach dem Namen der Praxis. Tippen Sie ihn ein und klicken Sie auf [[Speichern und weiter]].
![Erster Schritt des Einrichtungsassistenten mit dem Feld Name der Praxis](assistent-praxis.png "Schritt 1 des Assistenten. Oben sehen Sie, wie weit Sie sind.")
> Danach: Oben ist der erste Schritt abgehakt, und der zweite öffnet sich.
> Klappt nicht: Fehlt die Karte, ist Ihre Version noch älter. Dort heißt sie „Neu hier? Einrichtung in fünf Schritten“.

#### Erstes Konto für das Team
Tippen Sie für eine Person aus dem Team einen Anmeldenamen (klein, ohne Leerzeichen) und den vollen Namen ein. Wählen Sie bei „Aufgabe in der Praxis“, ob sie MFA oder Arzt ist, und klicken Sie auf [[Konto anlegen]].
> Danach: Ein Link erscheint. Er wird nur einmal gezeigt und gilt 3 Tage. Geben Sie ihn dieser Person persönlich, zum Beispiel als Ausdruck. Sie öffnet ihn an einem PC in der Praxis und wählt ihr eigenes Passwort.
> Tipp: Den dritten Schritt öffnen Sie danach mit [[Weiter]]. Alle anderen Konten legen Sie später unter **Einrichtung → Benutzer und Gruppen** an.

#### Module wählen {#module}
Module sind die einzelnen Programme, zum Beispiel Kasse, Telefon oder Dokumente (Faxe und Befunde). Setzen Sie Haken bei dem, was Sie brauchen, und klicken Sie auf [[Gewählte installieren]]. Fangen Sie ruhig mit zwei oder drei an; weitere kommen später mit einem Klick dazu.
![Dritter Schritt des Assistenten mit der Auswahl der Module](assistent-module.png "Schritt 3: Haken setzen, installieren.")
> Danach: „Es wird installiert“ steht oben. Der Stand erscheint von selbst, bis alles fertig ist.
> Achtung: Warten Sie, bis die Module installiert sind, bevor Sie in Teil 4 die PCs einrichten.

#### Assistent vorerst verlassen
Die Schritte „Arbeitsplatz“ und „Sicherung“ machen Sie in Teil 4 und Teil 6. Klicken Sie dort jeweils auf [[Später]] und am Ende auf [[Zur Startseite]]. Sie können jederzeit in den Assistenten zurück.
> Danach: Die Startseite erscheint.

#### Sich selbst Zugang geben {#zugang}
Neue Module sehen erst die Personen, die eine Rolle haben. Sie selbst haben noch keine. Öffnen Sie **Einrichtung → Benutzer und Gruppen** und klicken Sie auf Ihren Namen. Setzen Sie bei „Rollen“ den Haken bei „Admin“, als Ärztin oder Arzt auch bei „Arzt“. Klicken Sie auf [[Speichern]].
> Danach: Links im Menü stehen die Module, die Sie installiert haben.

## Teil 3: Name und Netz {#teil-3}
Bisher öffnen Sie Praxisherz über eine Adresse aus Zahlen. Ein Name ist leichter zu merken. Außerdem darf sich die Adresse des Servers nicht ändern, sonst finden ihn die PCs nicht mehr.

#### Adresse im Router festhalten
Der Router ist das Gerät, das Ihre Praxis mit dem Internet verbindet. Stellen Sie dort ein, dass der Server immer dieselbe Adresse bekommt. Bei einer FRITZ!Box:
1. Im Browser `fritz.box` öffnen und anmelden.
2. [[Heimnetz]], dann [[Netzwerk]] anklicken.
3. Beim Gerät „praxisherz“ auf das Stift-Symbol zum Bearbeiten klicken.
4. Den Haken bei [[IPv4-Adresse dauerhaft zuweisen]] setzen (ältere Geräte: „immer die gleiche IPv4-Adresse zuweisen“).
5. [[Übernehmen]] anklicken.

> Danach: Die Adresse auf Ihrem Zettel gilt nun dauerhaft.
> Klappt nicht: Fehlt „praxisherz“ in der Liste, suchen Sie das Gerät über die Adresse vom Zettel. Fehlt der Haken, verteilt ein anderes Gerät die Adressen; fragen Sie die IT.

> Tipp: Anderer Router oder betreute IT? Geben Sie der IT diesen Satz: „Bitte dem Gerät praxisherz eine feste Adresse geben und den Namen praxisherz im Netz bekannt machen.“

#### Name in Praxisherz eintragen
Öffnen Sie **Einrichtung → Server**. Lassen Sie den Namen `praxisherz` stehen. Haben Sie eine FRITZ!Box, wählen Sie dahinter die Endung „.fritz.box“. Bei einem anderen Router fragen Sie die IT nach der Endung; bis dahin lassen Sie „ohne Endung“ stehen. Klicken Sie auf [[Speichern]].
![Seite Server mit dem Feld Name des Servers und der Auswahl der Endung](server-name.png "Links der Name, rechts die Endung.")
> Danach: „Wird übernommen“ erscheint kurz. Die Adresse mit den Zahlen gilt weiter.

#### Unter dem neuen Namen anmelden
Öffnen Sie die neue Adresse, die auf der Seite steht, zum Beispiel `https://praxisherz.fritz.box`. Der Browser warnt noch einmal wie beim ersten Mal. Melden Sie sich an.
> Danach: Oben in der Adresszeile steht der Name statt der Zahlen.
> Klappt nicht: Findet der Browser die Seite nicht, kennt Ihr PC den Namen noch nicht. Nehmen Sie weiter die Adresse mit den Zahlen. Das Paket in Teil 4 trägt den Namen an jedem PC selbst ein.

#### Schutzwall prüfen {#firewall}
Die Firewall ist ein Schutzwall: Sie lässt nur Geräte aus Ihrer Praxis und über VPN an den Server. Neue Server schalten sie bei der Installation selbst ein.
1. Öffnen Sie **Einrichtung → Sicherheit → Firewall**.
2. Steht neben der Überschrift „aktiv“, ist alles getan.
3. Steht dort „aus“, klicken Sie auf [[Firewall einschalten]] und innerhalb von 2 Minuten auf [[Firewall bestätigen]].
4. Steht dort „Noch zu“, zum Beispiel beim Telefon, klicken Sie unten auf [[Firewall laden]] und dann auf [[Firewall bestätigen]].

> Danach: Neben der Überschrift „Firewall“ steht „aktiv“.
> Klappt nicht: Ist die Seite nicht mehr erreichbar, warten Sie 2 Minuten. Ohne Ihre Bestätigung gilt von selbst wieder die alte Einstellung. Kommt danach niemand mehr auf die Seite, melden Sie sich am Bildschirm des Servers an und tippen `sudo praxisherz-firewall aus` ein.
> Tipp: Wer es enger mag, hakt bei „Freigegebene Netze“ nur das Netz mit „hier ist dieses Gerät“ an. Danach setzen Sie die Haken neuer Module bei „Ports der Module“ selbst.

## Teil 4: Praxis-PCs einrichten {#teil-4}
Jeder PC bekommt einmal ein kleines Programm, den **Praxisherz-Agent**. Danach verschwindet die Warnung im Browser, die Drucker von Praxisherz sind da und T2med kann Praxisherz öffnen. Machen Sie die Schritte an **jedem** Praxis-PC. Sie brauchen dort das Windows-Passwort für Administratoren.

#### Paket herunterladen
Öffnen Sie Praxisherz an dem PC, den Sie einrichten. Kennt er den Namen noch nicht, nehmen Sie die Adresse mit den Zahlen; die Warnung bestätigen Sie hier noch einmal wie in Teil 2. Melden Sie sich mit Ihrem eigenen Konto an. Öffnen Sie **Einrichtung → Arbeitsplätze** und klicken Sie auf [[Arbeitsplatz einrichten]]. Klicken Sie dann auf [[Windows: Praxisherz-Setup.exe]].
![Seite Arbeitsplätze mit dem Knopf für das Windows-Paket](arbeitsplatz-paket.png "Für Windows ist es der grüne Knopf. Mac und Linux stehen daneben.")
> Danach: Der Browser lädt die Datei. Warnt Edge, klicken Sie auf die drei Punkte neben der Datei, dann auf [[Beibehalten]] und [[Trotzdem beibehalten]].
> Klappt nicht: Fehlt der grüne Knopf, ist noch kein Modul installiert, das T2med öffnen kann (Kasse, Signatur, Fragebogen, Sono oder Telefon). Dann genügt auf derselben Seite „Zertifikat herunterladen und installieren“; die Schritte für Windows stehen dort.

#### Paket starten
Doppelklicken Sie auf die Datei im Ordner „Downloads“. Windows meldet „Der Computer wurde durch Windows geschützt“, weil es das Programm noch nicht kennt. Klicken Sie auf [[Weitere Informationen]] und dann auf [[Trotzdem ausführen]]. Die nächste Frage beantworten Sie mit [[Ja]].
> Danach: Ein Fenster zeigt mehrere Zeilen und am Ende „Arbeitsplatz eingerichtet“. Sehen Sie kein Fenster, liegt es vielleicht hinter dem Browser.
> Klappt nicht: Fehlt „Trotzdem ausführen“, ist in Windows die „Intelligente App-Steuerung“ eingeschaltet oder die IT hat es gesperrt. Fragen Sie die IT. Endet das Fenster mit einer roten Meldung, machen Sie ein Foto davon und lesen Sie bei [„Wenn etwas nicht klappt“](#probleme) weiter.

#### PC freigeben {#freigeben}
Neue PCs bekommen erst Zugang, wenn ein Admin zustimmt. Auf der Startseite und ganz oben unter **Einrichtung → Arbeitsplätze** steht dann „Ein neuer PC wartet auf Freigabe“. Vergleichen Sie den Namen mit dem am Fenster der Einrichtung und klicken Sie auf [[Freigeben]].
> Danach: Der PC macht innerhalb einer Minute von selbst weiter und steht als „verbunden“ in der Liste.
> Tipp: Richten Sie viele PCs ein, klicken Sie auf [[Neue PCs 60 Minuten lang ohne Rückfrage annehmen]]. Mit [[Jetzt beenden]] hören Sie früher auf.
> Klappt nicht: Kennen Sie den PC nicht, klicken Sie auf [[Ablehnen]].

#### Aufräumen und prüfen
Drücken Sie die Eingabetaste, um das Fenster zu schließen. Löschen Sie die Datei aus „Downloads“ und leeren Sie den Papierkorb. Sie enthält einen geheimen Schlüssel Ihrer Praxis. Schließen Sie den Browser ganz und öffnen Sie Praxisherz neu.
> Danach: Der Browser warnt nicht mehr. Neben der Uhr ist ein Herz zu sehen, manchmal hinter dem kleinen Pfeil. In Praxisherz steht der PC unter „Arbeitsplätze“ als „verbunden“. Die Drucker kommen in den nächsten Minuten von selbst.

#### Mac, Handy und Tablet
- **Mac:** Auf derselben Seite das Mac-Paket laden und den Schritten in der Datei `LIESMICH.txt` folgen.
- **Handy und Tablet:** Auf derselben Seite steht weiter unten „Zertifikat herunterladen und installieren“. Das Zertifikat ist der Ausweis Ihres Servers. Schritt für Schritt steht es unter [iPhone und iPad verbinden](/hilfe/handy#iphone) und [Android-Handy oder Tablet verbinden](/hilfe/handy#android).

#### Fingerabdruck aufschreiben
Auf derselben Seite steht bei „Zertifikat herunterladen und installieren“ hinter „Zum Vergleich“ der Fingerabdruck. Schreiben Sie die ersten und letzten vier Paare auf Ihren Zettel, am besten an einem PC, der schon eingerichtet ist.
> Tipp: Zeigt ein Handy beim Installieren einen Fingerabdruck an, vergleichen Sie ihn mit dem Zettel. Weicht er ab, brechen Sie ab und fragen die IT.

## Teil 5: T2med verbinden {#teil-5}
Mit der Verbindung kennt Praxisherz den Patienten, der in T2med gerade offen ist, und legt Dokumente in der Akte ab. Arbeiten Sie ohne T2med, überspringen Sie diesen Teil.

Die Verbindung läuft über GDT. Dabei tauschen T2med und Praxisherz kleine Dateien über den Praxis-PC aus. Sie brauchen einen PC aus Teil 4 und Administratorrechte in T2med.

#### Gerätedateien herunterladen
Öffnen Sie an diesem PC **Einrichtung → T2med** und klicken Sie auf [[GDT]]. Laden Sie die Gerätedateien der Module herunter, die Sie nutzen.
> Klappt nicht: Fehlt ein Modul in der Liste, klicken Sie auf [[Zugang je Modul]], schalten dort „GDT“ ein und klicken auf [[Speichern]].

#### Geräte in T2med anlegen
Öffnen Sie in T2med [[Externe Aufträge]] und dann [[Geräteverwaltung]]. Importieren Sie dort jede Datei. Name, Kürzel und Ordner sind schon eingetragen.
> Danach: Die Geräte stehen in der Liste, zum Beispiel „Kasse“.

#### Ausprobieren
Öffnen Sie in T2med die Akte eines Testpatienten und rufen Sie dort das Gerät auf.
> Danach: Der Browser öffnet das Modul mit diesem Patienten. Was Sie dort in die Akte geben, kommt als Ergebnis des Geräts zurück.
> Klappt nicht: Passiert nichts, prüfen Sie, ob an diesem PC das Herz neben der Uhr zu sehen ist.

### Später: FHIR-Schnittstelle {#fhir}
Die FHIR-Schnittstelle von T2med ist in Praxisherz gesperrt und ausgegraut, bis T2med sie freigegeben hat. Machen Sie bis dahin mit Teil 6 weiter. FHIR verbindet die beiden Programme direkt, ohne Dateien.

#### Mit dem Code freischalten
Nach der Freigabe bekommen Sie vom Herausgeber von Praxisherz einen Code. Öffnen Sie **Einrichtung → T2med**, tragen Sie ihn bei [[Code zum Freischalten]] ein und klicken Sie auf [[Freischalten]].
> Danach: Hinter „T2med-API“ steht „freigeschaltet“, und die Felder darunter lassen sich ausfüllen.
> Klappt nicht: „Der Code stimmt nicht“ heißt meist ein Tippfehler. Groß- und Kleinschreibung zählen.

Sie brauchen von T2med oder Ihrer IT: die Adresse der Schnittstelle und den API-Schlüssel Ihrer Praxis. Der API-Schlüssel ist das Passwort dafür.

#### Zugang eintragen
Öffnen Sie **Einrichtung → T2med**. Tragen Sie die [[Adresse des FHIR-Servers]] und den [[API-Schlüssel der FHIR-Schnittstelle]] ein. Klicken Sie auf [[Speichern]].
![Seite T2med mit den Feldern Adresse des FHIR-Servers und API-Schlüssel](t2med.png "Beide Angaben kommen von T2med oder Ihrer IT. Die übrigen Felder bleiben meist leer.")
> Danach: Unter dem Formular erscheint „Zertifikat und Prüfung“. Damit geht es weiter.

#### Ausweis des T2med-Servers übernehmen
Klicken Sie auf derselben Seite weiter unten auf [[Zertifikat des Servers abrufen]]. Es ist der Ausweis des T2med-Servers. Vergleichen Sie den angezeigten Fingerabdruck mit dem, den Ihre IT für den T2med-Server nennt. Stimmt er, klicken Sie auf [[Übernehmen und fest hinterlegen]].
> Danach: Hinter „Zertifikat“ steht „fest hinterlegt“.

#### Verbindung prüfen
Klicken Sie auf [[Verbindung prüfen]].
> Danach: Eine grüne Meldung erscheint.
> Klappt nicht: „FHIR-API-Key fehlt oder ist ungültig“ heißt: Der Schlüssel ist falsch oder gehört zu einer älteren T2med-Version. Fordern Sie bei T2med einen neuen an.

#### Weg einschalten
Klicken Sie auf [[Zugang je Modul]]. Schalten Sie bei jedem freigegebenen Modul „FHIR mit Aufruf“ ein und klicken Sie auf [[Speichern]]. GDT kann daneben an bleiben.

#### Knopf in T2med anlegen
Den Eintrag „Praxisherz“ legt T2med für Sie an. Prüfen Sie es in T2med: Geben Sie in der Suche [[Drittanbieter-Zugriffe verwalten]] ein. Dort muss „Praxisherz“ stehen; klicken Sie dann auf die Pfeile zum Aktualisieren. Suchen Sie danach [[Funktionsleisten verwalten]], klicken Sie auf [[Aktion hinzufügen]] und wählen Sie zum Beispiel „Kasse“.
> Danach: In T2med gibt es einen Knopf, der Praxisherz mit dem offenen Patienten öffnet. Probieren Sie es mit einem Testpatienten an einem PC aus, der in Teil 4 eingerichtet wurde.

## Teil 6: Daten sichern {#teil-6}
Machen Sie diesen Teil, **bevor** Sie mit echten Patienten arbeiten. Ohne Sicherung sind bei einem Defekt alle Daten verloren.

> Achtung: Läuft Praxisherz auf Ihrem NAS (Weg A), darf die Sicherung nicht nur auf demselben NAS liegen. Geht es kaputt, ist sonst beides weg. Nehmen Sie ein zweites Gerät oder zusätzlich einen Onlinespeicher.

#### Ordner und Benutzer am Speicher anlegen
Legen Sie auf dem Netzwerkspeicher einen freigegebenen Ordner an, zum Beispiel „praxis“, und einen eigenen Benutzer nur für Praxisherz. Er darf nur in diesen Ordner schreiben. Bei Synology öffnen Sie die [[Systemsteuerung]]: den Ordner legen Sie unter [[Freigegebener Ordner]] mit [[Erstellen]] an, den Benutzer unter [[Benutzer und Gruppe]]. Geben Sie ihm für diesen Ordner „Lesen/Schreiben“. Merken Sie sich Ordner, Benutzer und Passwort; Sie brauchen sie gleich.
> Danach: Ordner und Benutzer stehen in den Listen Ihres Speichers.
> Tipp: Weg A und kein zweites Gerät? Als zusätzliches Ziel gibt es unter **Einrichtung → Sicherung** nach dem Einrichten den Punkt „Onlinespeicher (zweite Sicherung)“. Lassen Sie sich dabei von der IT helfen.

#### Speicher in Praxisherz eintragen
Öffnen Sie **Einrichtung → Verbindungen → Netzwerkspeicher**. Füllen Sie unter „Ziel hinzufügen oder ändern“ aus:
- Art: „SMB (Windows-Freigabe)“ geht mit Benutzer und Passwort. „SFTP“ ist sicherer, braucht aber etwas Technik; das kann die IT machen.
- Kennung: `nas-sicherung`
- Bezeichnung: zum Beispiel „NAS im Büro“
- Server: die Adresse des NAS, also die Zahlen, unter denen Sie es im Browser öffnen
- Freigabe: der Ordner von eben
- Basisordner: „Praxisherz“ stehen lassen
- Benutzer und Passwort von eben

Klicken Sie auf [[Ziel speichern]] und danach auf [[Verbindung prüfen]].
![Formular Netzwerkspeicher mit Art, Kennung, Bezeichnung, Server, Freigabe, Benutzer und Passwort](netzwerkspeicher.png "Das „?“ neben jedem Feld erklärt, was hineingehört.")
> Danach: Beim Ziel steht eine grüne Zeile, die mit „Prüfung“ und dem heutigen Datum beginnt.
> Klappt nicht: Ist die Zeile rot, stimmen meist Adresse, Ordner oder Passwort nicht. Füllen Sie das Formular mit derselben Kennung noch einmal aus.

#### Sicherung einschalten
Öffnen Sie **Einrichtung → Sicherung**. Das Ziel ist schon ausgewählt, die unteren Felder bleiben leer. Klicken Sie auf [[Sicherung einrichten]].
![Seite Sicherung mit der Auswahl des Ziels](sicherung.png "Ziel wählen, einrichten. Danach sichert Praxisherz jede Nacht.")
> Danach: Nach kurzer Zeit öffnet sich weiter unten der Punkt „Schlüsselblatt“.

#### Schlüsselblatt drucken
Klicken Sie bei „Schlüsselblatt“ auf [[Blatt anzeigen und drucken]] und drucken Sie es im neuen Fenster (Tasten Strg und P). Legen Sie das Blatt in den Tresor, nicht neben den Server. Klicken Sie erst danach auf [[Blatt ist gedruckt – vom Server löschen]].
> Danach: Neben „Schlüsselblatt“ steht „gedruckt“.
> Achtung: Ohne dieses Blatt kann niemand die Sicherung lesen, auch der Herausgeber nicht.

#### Einmal ausprobieren
Klicken Sie auf [[Jetzt sichern]] und warten Sie, bis oben „erfolgreich“ steht. Klicken Sie danach auf [[Probe-Wiederherstellung]]. Praxisherz liest die Sicherung dann zur Probe zurück.
> Danach: In der Tabelle stehen „Letzte Sicherung“ und „Probe-Wiederherstellung“ mit dem heutigen Datum.

## Fertig, wenn … {#fertig}
- [ ] Der ausgefüllte Zettel, die Notfall-Codes und das Schlüsselblatt liegen im Tresor.
- [ ] An jedem Praxis-PC öffnet sich Praxisherz ohne Warnung, und das Herz ist neben der Uhr zu sehen.
- [ ] Jede Person im Team hat ein eigenes Konto (**Einrichtung → Benutzer und Gruppen**).
- [ ] Eine zweite Person ist Admin, falls Sie krank sind. Dafür setzen Sie bei **Einrichtung → Benutzer und Gruppen** in deren Konto den Haken [[Basis-Admin]] und klicken auf [[Speichern]]. Auch sie richtet die Authenticator-App ein.
- [ ] Ein Klick in T2med öffnet Praxisherz mit dem Testpatienten.
- [ ] Die Sicherung und die Probe-Wiederherstellung waren erfolgreich.
- [ ] Die Firewall ist an (**Einrichtung → Sicherheit → Firewall**).
- [ ] Unter **Startseite → Einrichtung** ist bei „Noch nötig“ nichts mehr rot. Was Praxisherz nicht selbst prüfen kann, zum Beispiel ausgedruckte Notfall-Codes, bestätigen Sie dort mit [[Erledigt]].

## Wenn etwas nicht klappt {#probleme}
| Problem | Was tun |
|---|---|
| Am Bildschirm des Servers steht keine Adresse hinter `https://`. | Der Server bekommt keine Adresse vom Router. Prüfen Sie das Netzwerkkabel. Bei einer virtuellen Maschine muss das Netzwerk mit dem Praxisnetz verbunden sein (Weg B: der Switch „Praxisnetz“). Danach schalten Sie das Gerät oder die virtuelle Maschine aus und wieder ein. |
| „ABGEBROCHEN im Schritt …“, „Neuer Versuch in 2 Minuten“ oder „Paketquellen nicht erreichbar“ | Der Server kommt nicht ins Internet. Prüfen Sie Kabel und Router und warten Sie; er versucht es von selbst noch einmal. |
| „Unable to find a live file system“ (Weg C) | Der Rechner hat zu wenig Arbeitsspeicher. Zum Installieren sind 8 GB nötig. |
| Der Browser findet die Seite nicht. | Steht `https://` davor? Ist der PC im selben Netz, also nicht im Gast-WLAN? Nehmen Sie die Adresse mit den Zahlen vom Zettel. |
| Der Browser warnt an einem eingerichteten PC weiter. | Browser ganz schließen und neu öffnen. Hilft das nicht, das Paket aus Teil 4 noch einmal ausführen. |
| Statt „Einrichtung“ kommt gleich die Anmeldung, und Sie haben noch kein Konto. | Die ersten 3 Tage sind um, oder Ihre Datei ist älter (Weg C). Am Bildschirm des Servers bei „login:“ `praxisadmin` eintippen, Eingabetaste, dann das Passwort vom Zettel (es bleibt beim Tippen unsichtbar), Eingabetaste. Dann `sudo praxisherz-admin einrichtungslink` eintippen, Eingabetaste, und noch einmal das Passwort. Danach Praxisherz im Browser neu öffnen. Kommt weiter die Anmeldung, tippen Sie im Browser den Link ein, der jetzt am Bildschirm des Servers steht; Groß- und Kleinbuchstaben zählen. |
| Der Code aus der App passt nicht. | Meist geht die Uhr am Handy oder am Server falsch. Stellen Sie das Handy auf automatische Uhrzeit. Die Seite bietet auch an, die Uhr des Servers zu stellen. |
| Links im Menü fehlt ein Modul. | Die Person hat dafür noch keine Rolle. [So geben Sie Zugang](#zugang). |
| Am Fenster des Pakets steht „Dieser PC kennt den Servernamen … nicht“ oder „Anmelden bei Praxisherz fehlgeschlagen“. | Praxisherz an diesem PC über die Adresse mit den Zahlen öffnen, das Paket dort neu laden und noch einmal starten. |
| Nach dem Einschalten der Firewall geht etwas nicht mehr, zum Beispiel Drucken oder Telefon. | [Haken bei der Firewall](#firewall) prüfen und die Firewall neu laden. |
| Sie haben Ihr eigenes Passwort vergessen. | Am Bildschirm des Servers wie oben anmelden und `sudo praxisherz-admin zuruecksetzen` mit Leerzeichen und Ihrem Anmeldenamen eintippen. Es erscheint ein Link für ein neues Passwort; danach richten Sie auch die Authenticator-App neu ein. |
| Eine Person im Team hat ihr Passwort vergessen. | **Einrichtung → Benutzer und Gruppen**, Person anklicken, [[Neuen Einrichtungslink erzeugen]]. |
| Am Herz neben der Uhr steht „wartet auf Freigabe“. | [PC freigeben](#freigeben). |
| Niemand kommt mehr auf die Seite, seit die Firewall geändert wurde. | Am Bildschirm des Servers wie oben anmelden und `sudo praxisherz-firewall aus` eintippen. Danach unter **Einrichtung → Sicherheit → Firewall** wieder einschalten. |
| Am PC fehlt das Herz neben der Uhr. | Auf den kleinen Pfeil neben der Uhr klicken. Ist es dort auch nicht, das Paket noch einmal ausführen. |
| T2med sagt, dass Praxisherz nicht geöffnet werden kann. | An diesem PC fehlt das Paket aus Teil 4, oder es war vor den Modulen dran. Paket noch einmal ausführen. |

Hilft nichts davon: Notieren Sie die genaue Meldung oder machen Sie ein Foto. Achten Sie darauf, dass keine Patientendaten zu sehen sind. Geben Sie es Ihrer IT-Betreuung oder dem Herausgeber.

## Stand dieser Anleitung {#stand}
Die Schritte in Praxisherz stammen aus der aktuellen Version. Die Bilder zeigen erfundene Daten.

Noch nicht auf echten Geräten ausprobiert sind:
- der Import auf einem Synology-NAS, in Hyper-V, Proxmox, VMware und VirtualBox,
- die Installation vom USB-Stick (Weg C),
- das Paket für die Praxis-PCs auf jedem Windows und auf dem Mac,
- die Namen der Knöpfe in fremden Programmen (Synology, Windows, Rufus, FRITZ!Box, T2med). Sie stammen aus deren Beschreibungen.

Auch der Schritt „Neueste Version holen“ ist mit den fertigen Dateien von der Download-Seite noch nicht durchgespielt. Sieht etwas bei Ihnen anders aus, sagen Sie bitte dem Herausgeber Bescheid.
