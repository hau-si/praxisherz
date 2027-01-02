---
titel: KIM-Filter: T2med umstellen
kurz: Warum Arztbriefe mal in T2med und mal in Praxisherz landen und wie Sie T2med dafür Schritt für Schritt umstellen.
gruppe: Für Admins: einrichten
reihe: 167
suche: kim filter kimfilter t2med umstellen doppelt fehlt verschwunden arztbrief earztbrief eau eeb clientmodul durchreichen zurückhalten abruf abrufintervall postfach server pop3 smtp port 11995 11465 ssl tls zertifikat abdruck gop 86901 an t2med geben rückweg
programm: /dokumente/einstellungen?filter=1#post-kimfilter
symbol: filter
aufgaben: nein
stand: 02.01.2027
---
Mit dem KIM-Filter holt T2med seine KIM-Nachrichten über den Praxisherz-Server. Arztbriefe landen dann nur noch in Praxisherz, alles andere wie bisher in T2med. Dafür ändern Sie in T2med einmal drei Angaben: Server, Port und Verschlüsselung. Planen Sie eine halbe Stunde ein, dazu einige Tage zum Testen.

**Im Alltag müssen Sie nichts an T2med weitergeben.** Was T2med braucht, bekommt es von selbst.

Der KIM-Filter ist ab Werk aus. Ohne ihn bleibt alles, wie es ist.

> Achtung: Der KIM-Filter ist noch nicht an einem echten Clientmodul geprüft. Beginnen Sie mit „Nur durchreichen zum Testen“ und notieren Sie die alten Werte aus T2med.

## Warum umstellen? {#warum}
Ihre Praxis hat ein KIM-Postfach, aber zwei Programme leeren es: T2med und Praxisherz. Beide fragen alle paar Minuten beim KIM-Clientmodul nach. Das Clientmodul ist das Programm in der Praxis, das KIM-Nachrichten abholt und entschlüsselt. Wer zuerst kommt, bekommt die Nachricht.

- **Praxisherz war schneller:** Der Arztbrief steht im Posteingang von Praxisherz. In T2med fehlt er.
- **T2med war schneller:** Der Arztbrief steht in T2med. In Praxisherz fehlt er, oder er steht dort auch noch einmal.

Deshalb liegen Arztbriefe mal hier, mal dort. Der KIM-Filter stellt sich dazwischen und gibt jedem Programm nur das Seine.

| Nachricht | Heute | Mit KIM-Filter |
|---|---|---|
| Weg von T2med | T2med fragt das Clientmodul | **T2med fragt Praxisherz, Praxisherz fragt das Clientmodul** |
| Arztbrief | mal T2med, mal Praxisherz, mal beide | **nur Praxisherz** |
| eAU, eEB, Abrechnung, DMP, Labordaten | T2med | **T2med, unverändert** |

Seltene Ausnahmen stehen unter [Was kommt wann in T2med an?](#was-wann).

**Warum muss T2med umgestellt werden?** T2med fragt heute direkt beim Clientmodul. Davon merkt Praxisherz nichts und kann auch nichts zurückhalten. Erst wenn in T2med der Praxisherz-Server eingetragen ist, läuft der Abruf durch den Filter.

### Wann Sie ihn nicht brauchen {#nicht-noetig}
- Praxisherz ruft Ihr KIM-Postfach nicht ab.
- T2med ruft KIM nicht ab.
- T2med und Praxisherz haben jeweils eine eigene KIM-Adresse.
- Ein Arztbrief, der ab und zu am anderen Ort steht, stört Sie nicht.

## Vorher klären {#vorher}
- [ ] **Praxisherz ruft KIM schon ab.** Das Postfach steht unter **Einrichtung → Verbindungen → KIM**, und Arztbriefe kamen schon im Posteingang an.
- [ ] **Der Server läuft durch.** Ist der Praxisherz-Server aus, bekommt T2med keine KIM-Nachrichten, auch keine zur eAU. Sie bleiben beim Anbieter liegen, nichts geht verloren.
- [ ] **Der Server hat immer dieselbe IP-Adresse.** Sie steht danach in T2med. So geht es: [Router einstellen](/hilfe/installation#teil-3).
- [ ] **Die Ziffer für den Empfang ist geklärt.** Zurückgehaltene Arztbriefe stehen erst in T2med, wenn jemand sie aus Praxisherz in die Akte legt. T2med setzt die GOP 86901 (Empfang eines eArztbriefs) dann womöglich nicht von selbst. Legen Sie fest, wer sie wann ansetzt. Im Zweifel fragen Sie Ihre KV.
- [ ] **Der T2med-Betreuer weiß Bescheid.** Der T2med-Support kennt diesen Weg nicht. Bei Problemen mit KIM stellen Sie zuerst [zurück](#zurueck) und rufen dann dort an.
- [ ] **Die alten Werte sind notiert.** Öffnen Sie in T2med die Einstellungen zu Ihrem KIM-Konto. Fotografieren oder schreiben Sie alles ab: Server, Ports, Verschlüsselung, Benutzername und Abrufintervall. Heften Sie den Zettel zu den Server-Unterlagen. Das Passwort gehört nicht darauf.

> Tipp: Die Felder heißen in T2med vielleicht etwas anders als hier. Gesucht ist die Stelle, an der das KIM-Clientmodul eingetragen ist. Finden Sie sie nicht, hilft Ihr T2med-Betreuer.

## T2med umstellen {#umstellen}
Am besten geht es, wenn gerade niemand eine eAU oder einen Arztbrief verschickt.

#### KIM-Filter öffnen
Öffnen Sie in Praxisherz [Dokumente → Einstellungen](/dokumente/einstellungen?filter=1#post-kimfilter), dann „Postfächer abrufen“ und darunter „KIM-Filter für T2med“.

#### Zum Testen einschalten
Setzen Sie den Haken bei „KIM-Filter einschalten“. Wählen Sie „Nur durchreichen zum Testen“. T2med bekommt dann weiter alles.

#### T2med-Rechner eintragen
Tragen Sie die IP-Adresse des Rechners ein, auf dem T2med KIM abruft. Meist ist das der T2med-Server, nicht das Clientmodul. Kennen Sie die Adresse nicht, lassen Sie das Feld leer: Praxisherz zeigt sie Ihnen nach dem ersten Versuch. Klicken Sie auf [[Speichern]].

> Danach: Unter „Das tragen Sie in T2med ein“ stehen der bisherige und der neue Wert nebeneinander.

#### Nur ein Server in T2med?
Kann man in T2med für Abholen und Senden zwei verschiedene Server eintragen? Dann ändern Sie nur das Abholen und machen mit dem nächsten Schritt weiter.

Gibt es nur ein Feld für beides, läuft auch das Senden über Praxisherz. Tragen Sie dafür beim KIM-Filter den „SMTP-Port des Clientmoduls“ ein und klicken Sie auf [[Speichern]]. Es ist der SMTP-Port, der bisher in T2med steht.

#### Firewall prüfen {#firewall}
Beim KIM-Filter steht, ob die Firewall den Port freigibt. Steht dort „frei“, ist nichts zu tun.

Sonst öffnen Sie **Einrichtung → Sicherheit → Firewall**. Bei „Ports der Module“ muss der Haken bei Dokumente mit Port 11995 gesetzt sein, für das Senden auch bei 11465. Oft ist das schon so. Fehlt ein Haken, setzen Sie ihn, klicken auf [[Firewall laden]] und dann auf [[Firewall bestätigen]].

#### In T2med die neuen Werte eintragen {#werte}
Nehmen Sie die Werte von der Seite des KIM-Filters. Ändern Sie nur diese Angaben, der neue Wert steht hier fett:

| In T2med | Bisher | Neu |
|---|---|---|
| Server zum Abholen | Clientmodul | **IP-Adresse des Praxisherz-Servers** |
| POP3-Port (Abholen) | vom Clientmodul | **11995** |
| Verschlüsselung beim Abholen | je nach Praxis | **SSL/TLS** (nicht STARTTLS, nicht „keine“) |
| Benutzername | Ihr KIM-Benutzername | **bleibt** |
| Passwort | Ihr KIM-Passwort | **bleibt** |
| SMTP-Port (Senden) | vom Clientmodul | **bleibt**; nur bei gemeinsamem Server **11465** |
| Verschlüsselung beim Senden | vom Clientmodul | **bleibt** |

Der Benutzername ist oft lang und enthält Zeichen wie „#“ und die Adresse Ihres KIM-Anbieters. Das ist richtig so, ändern Sie daran nichts.

#### Fingerprint in T2med erneuern {#fingerprint}
T2med kann sich den Fingerprint des Clientmoduls merken. Dann lehnt es Praxisherz zunächst ab und meldet „Connection failed“. Verbinden Sie das Clientmodul in T2med mit den neuen Werten neu, damit T2med den Fingerprint neu einliest. Notieren Sie vorher Benutzername, Passwort und alte Werte.

Gibt es in T2med nur einen Fingerprint für Abholen und Senden? Dann lassen Sie auch das Senden über Praxisherz laufen: Tragen Sie beim KIM-Filter den „SMTP-Port des Clientmoduls“ ein und in T2med bei SMTP den Praxisherz-Server mit Port `11465`. Beide Wege zeigen dann dasselbe Zertifikat.

#### Zertifikat bestätigen
Fragt T2med, ob es dem Server vertrauen soll, vergleichen Sie die lange Zeichenfolge („Abdruck“, SHA-256) mit der beim KIM-Filter. Ist sie gleich, bestätigen Sie. Das ist nur einmal nötig. Ist sie anders, bestätigen Sie nicht und prüfen die IP-Adresse.

#### In T2med abrufen
Rufen Sie KIM in T2med einmal ab. Laden Sie in Praxisherz die Seite des KIM-Filters neu.

> Danach: Dort steht „T2med war zuletzt heute … da“ und wie viele Nachrichten durchgereicht wurden. Steht dort etwas anderes, sehen Sie unter [Klappt nicht](#klappt-nicht) nach.

## Prüfliste nach der Umstellung {#pruefen}
Gehen Sie die Liste am selben Tag durch. Nehmen Sie einen Testpatienten.

- [ ] **Abholen:** T2med meldet beim Abruf keinen Fehler.
- [ ] **Senden:** Schicken Sie aus T2med einen eArztbrief an Ihre eigene KIM-Adresse. T2med meldet keinen Fehler.
- [ ] **Arztbrief an sich selbst:** Nach einigen Minuten steht dieser Brief in Praxisherz oder in T2med. Solange Sie testen, ist beides richtig.
- [ ] **eAU:** Nach der nächsten echten eAU kommt die Rückmeldung der Krankenkasse in T2med an. Das kann bis zum nächsten Tag dauern.

Lassen Sie den KIM-Filter so einige Tage laufen. Auf der Seite steht, wie viele Nachrichten er zurückgehalten hätte.

#### Danach die Stufe wählen
Kam alles in T2med an, wählen Sie beim KIM-Filter eine andere [Stufe](#stufen) und klicken auf [[Speichern]].

#### Noch einmal testen
Schicken Sie wieder einen eArztbrief an sich selbst. Er muss jetzt im Posteingang von Praxisherz stehen und darf in T2med nicht ankommen.

#### Abrufintervall wieder kurz stellen
Haben Sie T2med bisher absichtlich seltener abrufen lassen, damit Praxisherz zuerst kommt? Das ist jetzt nicht mehr nötig. Stellen Sie das Abrufintervall wieder so kurz wie früher, dann kommen Rückmeldungen zur eAU schneller an.

## Welche Stufe passt? {#stufen}

- **„Nur durchreichen zum Testen“:** T2med bekommt alles wie bisher. Arztbriefe landen weiter mal hier, mal dort.
- **„Arztbriefe nur an Praxisherz“:** Arztbriefe kommen nur in Praxisherz an. Freie KIM-Mails landen weiter mal hier, mal dort.
- **„Arztbriefe und freie KIM-Mails nur an Praxisherz“:** Beides kommt nur in Praxisherz an.

Alles andere, zum Beispiel eAU und Labordaten, bekommt in jeder Stufe T2med.

Freie KIM-Mails sind Nachrichten, die jemand einfach geschrieben hat, zum Beispiel eine Nachbarpraxis mit einem Befund im Anhang. Reine Textnachrichten ohne Anhang zeigt Praxisherz unter [[Telefon]] als Anliegen. Fehlt das Modul Telefon, bleiben sie für T2med.

> Klappt nicht: Lässt sich eine Stufe nicht speichern, fehlt beim KIM-Postfach meist der Haken „Befunde nach der Übernahme im KIM-Postfach löschen“. Sie finden ihn unter „Postfächer abrufen“ beim Stift des KIM-Postfachs.

## Was kommt wann in T2med an? {#was-wann}
- **eAU, eEB, Abrechnung, DMP, Labordaten:** beim nächsten Abruf von T2med, wie bisher.
- **Arztbrief, den Praxisherz übernommen hat:** nicht von selbst. Er kommt in die Akte, wenn jemand in Praxisherz auf [[In die Akte]] klickt.
- **Arztbrief, den Praxisherz zwei Stunden lang nicht übernommen hat:** Dann bekommt ihn T2med, damit nichts liegen bleibt. Im Posteingang erscheint er nicht mehr. Admins sehen einen Hinweis.
- **Arztbrief mit ungültiger Signatur, mit Daten für T2med oder mit einem zu großen oder nicht lesbaren Anhang:** Er kommt auch in T2med an. Was sich übernehmen ließ, steht zusätzlich in Praxisherz; der Grund steht am Dokument oder beim Postfach.
- **Nachricht, die sich nicht entschlüsseln oder nicht abrufen lässt:** nicht von selbst. Sie steht beim Postfach, bis Sie dort auf [[An T2med geben]] klicken.
- **Nachricht mit einem Virus:** nie, wenn der Virenschutz eingerichtet ist. In der Stufe „Nur durchreichen zum Testen“ bekommt T2med auch diese.

## Klappt nicht {#klappt-nicht}
Der Grund steht meist auf der Seite des KIM-Filters.

| Das steht dort | Das tun Sie |
|---|---|
| „T2med war noch nie hier“ | IP-Adresse und Port 11995 in T2med vergleichen, dann die [Firewall prüfen](#firewall). |
| „Abgewiesen“ und ein Rechner | Ist das Ihr T2med-Rechner? Dann klicken Sie auf [[Diesen Rechner zulassen]] und rufen in T2med noch einmal ab. |
| „T2med hat … eine Verbindung begonnen, aber nicht zu Ende gebracht“ | Firewall und IP-Adresse stimmen. Der Satz dahinter nennt den Grund: das Zertifikat oder die Einstellung „TLS“ in T2med. |
| „Das KIM-Clientmodul antwortet nicht“ | Ist der Rechner mit dem Clientmodul an? Steht beim KIM-Postfach darüber auch ein Fehler, liegt es nicht an T2med. |
| „Das Zertifikat des KIM-Clientmoduls hat sich geändert“ | Unter **Einrichtung → Verbindungen → KIM** das Postfach prüfen und das neue Zertifikat bestätigen. |
| „… hat die Anmeldung von T2med abgelehnt“ | Siehe [T2med kann sich nicht anmelden](#anmeldung). |
| „Das KIM-Postfach war gerade belegt“ | Nichts. Praxisherz hat im selben Moment abgerufen, beim nächsten Mal klappt es. |
| „Die Verbindung brach ab“ | In T2med noch einmal abrufen. Es wurde nichts gelöscht. |
| „T2med ruft ein KIM-Postfach ab, das Praxisherz nicht kennt“ | Die KIM-Adresse in T2med und unter **Einrichtung → Verbindungen → KIM** vergleichen. Bis dahin bekommt T2med alles. |
| „ohne TOP“ | Nichts. T2med bekommt seine Nachrichten erst, wenn Praxisherz sie gesehen hat, meist nach wenigen Minuten, höchstens nach zwei Stunden. |
| „nennt keine Kennungen (UIDL)“ | Mit diesem Clientmodul kann der Filter nichts zurückhalten. Stellen Sie [zurück](#zurueck). |
| „Nicht entschlüsselte Nachrichten warten“ | Prüfen, ob der Konnektor läuft und der Praxisausweis freigeschaltet ist. Danach geht es von selbst weiter. |
| „Der KIM-Filter läuft nicht“ oder „Der Stand des Abrufs ist nicht lesbar“ | Den Server unter **Einrichtung → Server → Neustart** neu starten. Bleibt es dabei, stellen Sie [zurück](#zurueck). |

Meldet T2med selbst einen Fehler:

- **„Connection failed“ oder „keine Verbindung“:** Laden Sie die Seite des KIM-Filters neu. Steht dort weiter „T2med war noch nie hier“ und nichts von „Abgewiesen“, kommt T2med nicht bis zu Praxisherz: IP-Adresse, Port 11995 und [Firewall](#firewall) prüfen.
- **Zertifikat oder Verschlüsselung:** Steht beim Abholen SSL/TLS? Nimmt T2med das Zertifikat von Praxisherz nicht an, [erneuern Sie den Fingerprint](#fingerprint). Hilft das nicht, klicken Sie beim KIM-Filter auf „Zertifikat herunterladen“ und fragen den T2med-Support, wo es einzutragen ist. Geht das nicht, stellen Sie [zurück](#zurueck).
- **T2med kann nicht mehr senden:** In T2med steht beim Senden jetzt der Praxisherz-Server. Tragen Sie dort wieder das Clientmodul ein. Geht nur ein gemeinsamer Server, tragen Sie beim KIM-Filter den SMTP-Port ein und in T2med `11465`.

### T2med kann sich nicht anmelden {#anmeldung}
Lehnt das Clientmodul das Passwort von T2med ab, fragt der KIM-Filter damit erst nach einer Stunde wieder, danach alle sechs Stunden. Sonst könnte der Anbieter Ihr KIM-Konto sperren.

- Prüfen Sie Benutzername und Passwort in T2med. Ein neues Passwort gilt sofort.
- Prüfen Sie, ob der Praxisausweis freigeschaltet ist.
- Stimmt das Passwort und Sie wollen nicht warten? Nehmen Sie den Haken bei „KIM-Filter einschalten“ heraus, klicken Sie auf [[Speichern]], setzen Sie ihn wieder und speichern Sie noch einmal. In T2med ändern Sie nichts.

## Der Praxisherz-Server ist aus {#server-aus}
T2med bekommt so lange keine KIM-Nachrichten. Sie warten beim KIM-Anbieter.

- **Kurze Pause, zum Beispiel ein Update:** Warten Sie. T2med holt alles beim nächsten Abruf nach.
- **Länger kaputt:** Tragen Sie in T2med die alten Werte von Ihrem Zettel ein. T2med ruft dann sofort wieder direkt ab. Arztbriefe der letzten drei Tage können dabei noch einmal ankommen, obwohl sie schon in Praxisherz stehen.
- **Auch das Senden geht nicht:** Das betrifft nur Praxen, in denen T2med auch über Praxisherz sendet. Hier helfen ebenfalls die alten Werte.

> Tipp: Der Server läuft wieder? T2med bleibt bei den alten Werten, bis Sie es noch einmal [umstellen](#werte). Wollen Sie das nicht, schalten Sie auch den KIM-Filter aus.

## Zurück zum alten Weg {#zurueck}
Halten Sie die Reihenfolge ein. Praxisherz behält Übernommenes drei Tage lang im KIM-Postfach. Ruft T2med zu früh wieder direkt ab, holt es diese Arztbriefe noch einmal.

#### Zuerst den KIM-Filter ausschalten
Nehmen Sie beim KIM-Filter den Haken bei „KIM-Filter einschalten“ heraus und klicken Sie auf [[Speichern]].

#### Kurz warten
Praxisherz löscht jetzt im KIM-Postfach alles, was es schon übernommen hat. Im Posteingang bleibt es natürlich stehen. Steht beim KIM-Filter, dass noch Nachrichten gelöscht werden, warten Sie einige Minuten und laden die Seite neu.

#### Dann T2med zurückstellen
Ist der Hinweis weg, tragen Sie in T2med die alten Werte von Ihrem Zettel ein: Server, Port und Verschlüsselung. Rufen Sie einmal ab.

> Danach: T2med fragt wieder direkt beim Clientmodul. Es ist alles wie vor der Umstellung, auch die Arztbriefe landen wieder mal hier, mal dort.

> Achtung: Warten Sie auch dann auf das Löschen, wenn Sie das KIM-Postfach in Praxisherz ausschalten, entfernen oder seine Adresse ändern wollen. Schalten Sie immer zuerst den KIM-Filter aus.

## Ausnahme: Nachricht an T2med geben {#an-t2med}
Im Alltag brauchen Sie das nicht: Was T2med braucht, bekommt es von selbst, und Arztbriefe legen Sie wie gewohnt mit [[In die Akte]] ab. Nur wenn Praxisherz ausnahmsweise eine Nachricht übernommen hat, die für T2med bestimmt war, etwa eine Rückmeldung zur eAU, geben Sie sie weiter.

Öffnen Sie das Dokument oder im Telefon das Anliegen, klicken Sie auf [[Mehr]] und ganz unten auf „Ausnahme: an T2med geben …“. Es geht immer die ganze Nachricht mit allen Anhängen. T2med holt sie beim nächsten Abruf. Bis dahin können Sie es zurücknehmen.

Das geht drei Tage lang. So lange bleibt Übernommenes im KIM-Postfach, für T2med unsichtbar. Danach löscht Praxisherz es dort. Ruft T2med länger als einen Praxistag nicht ab, löscht Praxisherz sofort. Fehlt die Zeile, gibt es nichts weiterzugeben: Die Nachricht ist dort schon gelöscht, oder T2med bekommt sie ohnehin.
