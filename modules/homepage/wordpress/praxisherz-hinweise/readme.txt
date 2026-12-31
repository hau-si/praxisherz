=== Praxisherz-Hinweise ===
Requires at least: 5.3
Requires PHP: 7.4
Stable tag: 0.27.0
License: MIT

Zeigt Mitteilungen aus Praxisherz (Vertretung, Impfstoff lieferbar, Sonderöffnungszeiten, freier Text) auf der Homepage der Praxis an.

== Einrichtung ==

1. In WordPress: Plugins → Installieren → Plugin hochladen → diese ZIP-Datei wählen → Jetzt installieren → Aktivieren.
2. In WordPress: Einstellungen → Praxisherz-Hinweise → Schlüssel kopieren.
3. In Praxisherz: Homepage → Einstellungen → Adresse der Homepage und Schlüssel eintragen → Speichern und prüfen.

== Urlaub in der Online-Anfrage ==

Ist die Praxis mehrere Tage geschlossen oder beginnt der Urlaub in höchstens drei Tagen, steht seit 0.14.0 oben im Formular und in der Bestätigung, von wann bis wann,
wer vertritt (mit Telefon) und ab wann sich die Praxis meldet. Die Daten kommen aus Praxisherz (Praxis → Öffnungszeiten); einzustellen ist nichts.

== Texte und Einstellungen ==

Überschriften, Beschriftungen, Hinweise, Einwilligungstexte und der Platz des Kastens auf der Startseite werden seit 0.12.0 in Praxisherz
eingestellt (Homepage → Einstellungen → Texte auf der Homepage). In WordPress bleiben der Schlüssel, „Signaturschlüssel neu lernen“ und der Schalter für die
automatische Aktualisierung. Angaben direkt am Kurzcode gehen vor, z. B. titel="Sprechzeiten".

== Orte ==

* Leiste oben: auf allen Seiten ganz oben (Theme mit wp_body_open; sonst setzt ein kleines Skript die Leiste nach oben).
* Kasten Startseite: über dem Inhalt der Startseite.
* Fenster: öffnet sich einmal je Browser-Sitzung.
* Kurzcode: an der Stelle von [praxisherz_hinweise] in einer Seite oder einem Widget.

== Online-Anfrage ==

[praxisherz_anfrage] bzw. der schwebende Knopf: Kacheln „Termin buchen“ (Link der Praxis, neue Seite), Rezept, Überweisung, Sonstiges.
Mehreres lässt sich gemeinsam ankreuzen, auch mehrere Überweisungen. Ist „Praxis bewerten“ eingerichtet, kommt die Kachel „Praxis bewerten“ dazu (anonym, neue Seite). Der Browser verschlüsselt alles; WordPress speichert nur Geheimtext.

== Akuttermin ==

Seit 0.16.0 steht im Fenster der Online-Anfrage zuerst die Kachel „Ich bin akut krank“; [praxisherz_termin] zeigt den Akuttermin an einer eigenen Stelle.
Eingeschaltet wird er in Praxisherz. Angeboten werden nur Zeiten, die Praxisherz vorher für die Homepage freigehalten hat. Ist nichts frei oder der
Praxisserver nicht erreichbar, steht dort „Bitte rufen Sie uns an“. Absagen geht über den Link in der SMS (www.example.org/?pt#…), seit 0.17.0 auch bei
Terminen, die das Team am Telefon vergibt, und auch, wenn Akuttermin und Online-Anfrage ausgeschaltet sind.
Voraussetzungen: PHP mit sodium und eine Datenbank mit InnoDB (bei WordPress üblich). Das Plugin legt dafür zwei eigene Tabellen an und löscht sie beim
Löschen des Plugins. Fehlt etwas davon, gibt es kein Angebot; alles andere läuft weiter. Name, Handynummer und Grund verschlüsselt der Browser; auf der
Homepage liegt nur Geheimtext, längstens bis sieben Tage nach dem Termin. Die Kachel mit dem Link zur Terminbuchung heißt daneben „Andere Termine“;
beim Kurzcode [praxisherz_termin] steht derselbe Link unter „Weiter“.

== Seite hinter dem Link aus der SMS ==

Seit 0.18.0 zeigt www.example.org/?pt#… Tag und Uhrzeit des Termins. Dort können Patienten absagen, den Termin in den Handykalender übernehmen und, wenn die
Praxis es in Praxisherz erlaubt, eine andere Zeit wählen. Kurz vor dem Termin fragt die Seite auf Wunsch erst nach. Hat die Praxis den Termin abgesagt,
führt der Link gleich zu den freien Zeiten. Tag und Uhrzeit stehen im Link hinter „#“; der Browser schickt sie nie an den Webserver. Die Seite verrät nicht,
ob es einen Termin gibt: Sie sieht für jeden Link gleich aus, geprüft wird erst in der Praxis. Gültig wird eine neue Zeit mit der SMS der Praxis.
Links aus früheren SMS (ohne Tag und Uhrzeit) gelten weiter, damit lässt sich absagen.

== Weitere Terminarten und Terminlink ==

Seit 0.20.0 zeigen die Terminformulare auf Wunsch eine Sprachwahl (Deutsch, Englisch, Türkisch, Ukrainisch, Russisch), und Patienten melden sich über einen
Aushang mit QR-Code am Eingang an (/?pa). Beides schaltet die Praxis in Praxisherz im Modul Kalender ein.

Seit 0.19.0 kann die Praxis neben dem Akuttermin weitere Terminarten anbieten, eingestellt in Praxisherz im Modul Kalender. Im Fenster der Online-Anfrage
steht dann die Kachel „Termin buchen“. Patienten wählen die Terminart, beantworten auf Wunsch der Praxis eine Frage und suchen sich eine Zeit aus: nach
Tageszeit, Wochentag oder Datum. Die Antwort auf die Frage und die Filter bleiben im Browser.
Seit 0.22.0 gibt es für neue Patienten die Kachel „Ich bin neu in der Praxis“ (Direktlink ?anfrage=neu). Unterscheidet die Praxis nach
Versicherung oder Besuch im Quartal, fragt das Fenster vorher kurz danach. Die Antwort geht nur verschlüsselt an die Praxis.

Terminarten „nur mit Terminlink“ stehen nirgends öffentlich. Die Praxis verschickt dafür einen Link je Patient (www.example.org/?pb#…); er gilt für eine
Buchung. Die Seite dahinter nennt weder Namen noch Terminart. Der Code steht hinter „#“ und kommt beim Webserver nie an; gespeichert ist hier nur ein
Prüfwert. Abgelaufene, benutzte und erfundene Links bekommen immer dieselbe Antwort.
Seit 0.23.0 kann ein Link auch einen letzten Tag haben: Spätere Zeiten zeigt die Seite dann nicht.
Seit 0.24.0 fragt der Akuttermin nicht mehr nach „Beratung“; Rezept und Krankschreibung sind freiwillig.
Seit 0.25.0 fragt das Formular bei Terminen, an die die Praxis erinnert, ob der Patient eine Erinnerung per SMS möchte. Die Antwort ist freiwillig.
Seit 0.26.0 kann ein Code auf einem gedruckten Terminzettel mehrere Termine enthalten: Die Seite fragt dann zuerst „Welchen Termin?“. Auch dabei bleibt alles hinter „#“ im Browser.
Seit 0.27.0 wählen Patienten die Krankschreibung beim Akuttermin in einem Kalender: ersten und letzten Tag antippen, frühestens drei Tage vor dem Termin, höchstens 14 Tage.
Seit 0.27.0 steht die Sprachwahl (im Kalender einzuschalten) auch auf der Übersicht und gilt für Rezept, Überweisung und Sonstiges mit.
Der bisherige Link zur Terminbuchung bleibt daneben stehen und heißt dann „Andere Termine“. [praxisherz_termin] zeigt weiter den Akuttermin.

== Direktlinks ==

Seit 0.16.0: www.example.org/?anfrage=akut öffnet gleich den Akuttermin, www.example.org/?anfrage=kontakt gleich „Sonstiges“ (Nachricht an die Praxis),
z. B. für das Google-Unternehmensprofil. Seit 0.19.0 öffnet www.example.org/?anfrage=termin gleich „Termin buchen“. Auf der Startseite muss dafür der schwebende Knopf oder einer der beiden Kurzcodes stehen. Das entscheidet nur
der Browser; ein Seiten-Zwischenspeicher stört nicht. Ohne JavaScript erscheint die normale Seite.

== Öffnungszeiten ==

[praxisherz_oeffnungszeiten] zeigt eine Karte mit den regulären Sprechzeiten (heute hervorgehoben), darüber ob die Praxis gerade
geöffnet hat (auch Mittagspause und „öffnet in …“), bei Urlaub die Vertretung und außerhalb der Sprechzeiten den zuständigen
ärztlichen Bereitschaftsdienst. Andere Überschrift: titel="Sprechzeiten", ohne Überschrift: titel="".

== Stellen und Lehrpraxis ==

[praxisherz_stellen] zeigt die offenen Stellen und darunter die Lehrpraxis (Blockpraktikum, Famulatur, Praktisches Jahr), jeweils mit einem Knopf
für die Bewerbung. [praxisherz_lehrpraxis] zeigt nur die Lehrpraxis; dann auf der Seite der Stellen lehrpraxis="nein" angeben. Der Browser
verschlüsselt alle Angaben und PDF-Dateien. Internetadressen sind in den Textfeldern nicht erlaubt.

== Datenschutz ==

Das Plugin speichert nur die Texte der Mitteilungen. Es setzt keine Cookies und lädt nichts von fremden Servern. Ob ein Fenster
geschlossen wurde, merkt sich der Browser des Besuchers bis zum Schließen des Tabs (sessionStorage).

== Fremde Bestandteile ==

anfrage.js enthält am Anfang gebündelten Code von @noble/post-quantum, @noble/curves und @noble/hashes (Paul Miller), MIT-Lizenz:

== @noble/post-quantum ==
The MIT License (MIT)

Copyright (c) 2024 Paul Miller (https://paulmillr.com)

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the “Software”), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED “AS IS”, WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
== @noble/curves ==
The MIT License (MIT)

Copyright (c) 2022 Paul Miller (https://paulmillr.com)

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the “Software”), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED “AS IS”, WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
== @noble/hashes ==
The MIT License (MIT)

Copyright (c) 2022 Paul Miller (https://paulmillr.com)

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the “Software”), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED “AS IS”, WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
