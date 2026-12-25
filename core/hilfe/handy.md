---
titel: Praxisherz am iPhone, iPad und Android-Handy
kurz: Handy oder Tablet einmal verbinden, damit keine Warnung mehr kommt, und Praxisherz als Symbol ablegen.
gruppe: Erste Schritte
reihe: 30
suche: iphone ipad apple ios android samsung pixel handy tablet smartphone mobil unterwegs hausbesuch zertifikat zertifikate vertrauen vertrauenswürdig profil geladen home-bildschirm startbildschirm symbol app safari chrome nicht sicher nicht privat warnung qr-code vpn verloren gestohlen
programm: /konto
symbol: qr
stand: 25.12.2026
---
Praxisherz läuft am Handy im Browser. Eine App aus dem App Store brauchen Sie nicht. Jedes Handy bekommt einmal das Zertifikat Ihrer Praxis. Das ist ein Ausweis, kein Programm. Danach kommt keine Warnung mehr.

## Diese Seite am Handy öffnen {#oeffnen}

#### WLAN der Praxis einschalten
Verbinden Sie das Handy mit dem WLAN der Praxis. Das Gäste-WLAN geht nicht.

#### QR-Code scannen
Öffnen Sie am PC **Mein Konto → Praxisherz am Handy**. Halten Sie die Kamera des Handys auf den QR-Code und tippen Sie auf den Link.

#### Warnung bestätigen
Das Handy warnt jetzt einmal, weil es Ihre Praxis noch nicht kennt. Tippen Sie am iPhone auf „Details einblenden“ und öffnen Sie die Website trotzdem. Bei Android tippen Sie auf „Erweitert“ und dann auf „Weiter“.

> Danach: Am Handy sehen Sie diese Anleitung mit dem Knopf [[Zertifikat laden]].

> Achtung: Bestätigen Sie die Warnung nur im WLAN der Praxis, nie unterwegs.

## iPhone und iPad verbinden {#iphone}

#### Zertifikat laden
Öffnen Sie diese Seite am iPhone in **Safari**. Tippen Sie auf [[Zertifikat laden]] und dann auf „Zulassen“.

#### Profil installieren
Öffnen Sie gleich danach die App „Einstellungen“. Tippen Sie oben auf „Profil geladen“ und dann auf „Installieren“. Dass „nicht überprüft“ dabeisteht, ist richtig.

#### Volles Vertrauen einschalten
Gehen Sie in den Einstellungen auf „Allgemein“, dann auf „Info“ und ganz unten auf „Zertifikatsvertrauenseinstellungen“. Schalten Sie den Schalter neben „Praxisherz“ ein.

> Achtung: Dieser Schritt wird am häufigsten vergessen. Ohne ihn warnt das iPhone weiter.

#### Prüfen
Tippen Sie auf dieser Seite auf [[Praxisherz öffnen]]. Kommt keine Warnung mehr, ist alles richtig.

#### Zum Home-Bildschirm
Tippen Sie in Safari auf „Teilen“, das Quadrat mit dem Pfeil. Bei neueren iPhones steht es hinter den drei Punkten neben der Adresse. Wählen Sie „Zum Home-Bildschirm“ und tippen Sie auf „Hinzufügen“.

> Danach: Praxisherz liegt als Symbol zwischen Ihren Apps.

## Android-Handy oder Tablet verbinden {#android}

#### Datei laden
Öffnen Sie diese Seite am Handy in **Chrome**. Tippen Sie auf [[Zertifikat laden]]. Fragt Chrome nach, behalten Sie die Datei. Sie liegt unter „Downloads“.

#### Zertifikat installieren
Öffnen Sie die Einstellungen des Handys und suchen Sie dort nach „Zertifikat“. Wählen Sie „Zertifikat installieren“ und dann „CA-Zertifikat“. Bestätigen Sie die Warnung und wählen Sie die Datei `praxisherz-ca.crt`.

> Tipp: Ohne Suche steht es meist unter „Sicherheit und Datenschutz“, „Weitere Sicherheitseinstellungen“, „Verschlüsselung und Anmeldedaten“. Die Namen sind je nach Hersteller etwas anders.

#### Prüfen
Schließen Sie Chrome ganz. Öffnen Sie dann diese Seite neu und tippen Sie auf [[Praxisherz öffnen]]. Kommt keine Warnung mehr, ist alles richtig.

#### Zum Startbildschirm
Tippen Sie in Chrome auf die drei Punkte und dann auf „Zum Startbildschirm hinzufügen“.

> Danach: Praxisherz liegt als Symbol zwischen Ihren Apps.

## Von unterwegs {#unterwegs}
Außerhalb der Praxis erreicht das Handy Praxisherz nur über ein VPN. Das ist eine geschützte Verbindung in Ihr Praxisnetz.

> Tipp: Ohne Empfang helfen Ihnen die [Hausbesuche ohne Netz](/hilfe/unterwegs).

#### VPN einrichten lassen
Bitten Sie Ihre IT, einen VPN-Zugang für dieses Handy im Router der Praxis anzulegen.

#### VPN einschalten
Schalten Sie unterwegs zuerst das VPN ein und öffnen Sie dann Praxisherz.

> Klappt nicht: Vielleicht lässt die Firewall die Geräte im VPN noch nicht zu. Das ändert ein Admin unter **Einrichtung → Sicherheit → Firewall**.

## Wenn etwas nicht klappt {#probleme}

| Das sehen Sie | Das hilft |
|---|---|
| Das iPhone warnt immer noch. | Meist fehlt der Schritt [„Volles Vertrauen einschalten“](#iphone). |
| „Profil geladen“ steht nicht in den Einstellungen. | Am iPhone geht es nur in Safari, nicht in Chrome. Nach etwa acht Minuten löscht das iPhone ein geladenes Profil. Laden Sie es dann noch einmal. |
| Das iPhone lässt „Installieren“ nicht zu. | Der „Schutz für gestohlene Geräte“ sperrt das an Orten, die das iPhone nicht kennt. Schalten Sie ihn in den Einstellungen kurz aus und danach wieder ein. |
| Das iPhone nennt das Profil ungültig. | Tippen Sie auf dieser Seite auf [[Als Datei laden]]. Die Schritte danach sind dieselben. |
| Android meldet, dass ein privater Schlüssel fehlt. | Sie haben eine andere Art von Zertifikat gewählt. Richtig ist „CA-Zertifikat“. |
| Der Server wird nicht gefunden. | Prüfen Sie das WLAN. Stimmt es, kennt der Router den Namen von Praxisherz nicht. Nehmen Sie so lange die Adresse mit Zahlen, zum Beispiel `https://192.0.2.10`. Den Namen trägt die IT im Router ein. |
| Nach Monaten kommt wieder eine Warnung. | Die Praxis hat ein neues Zertifikat, zum Beispiel nach einem neuen Servernamen. Gehen Sie die Schritte noch einmal durch. |

## Handy verloren oder gestohlen {#verloren}

#### Passwort ändern
Öffnen Sie an einem PC **Mein Konto → Passwort** und tippen Sie ein neues Passwort ein. Klicken Sie auf [[Ändern]]. Praxisherz meldet dabei alle anderen Geräte ab, auch das Handy.

#### Passkey entfernen
Haben Sie am Handy einen Passkey angelegt? Klicken Sie unter „Passkeys“ bei diesem Gerät auf [[Entfernen]].

#### Hausbesuche sperren
Haben Sie Hausbesuche auf dem Handy? Klicken Sie unter **Praxis → Hausbesuche → Handy** auf [[Sperren]].

#### VPN sperren lassen
Bitten Sie die IT, den VPN-Zugang dieses Handys zu löschen.

#### Praxisleitung informieren
Sagen Sie der Praxisleitung sofort Bescheid. Sie entscheidet, ob der Verlust gemeldet werden muss.
