# Release-Notizen Homepage

## 0.1.0-beta.67

- **Plugin 0.21.0:** Viele Absagen halten das Buchen nicht mehr auf und umgekehrt. Angefangene Bewerbungen nehmen fertigen keinen Platz mehr weg.
- Das Plugin aktualisiert sich von selbst, wenn Sie das in WordPress erlaubt haben. Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.66

- **Plugin 0.20.0:** Schreibt jemand unter „Sonstiges“ von akuten Beschwerden, schlägt das Formular den Akuttermin vor. Bei Notfallwörtern steht sofort die 112 da.
- **Andere Sprachen (ab Werk aus):** Englisch, Türkisch, Ukrainisch und Russisch über den Terminformularen. Notfallwörter erkennt das Formular nur auf Deutsch, deshalb steht der Hinweis auf die 112 in den anderen Sprachen dauerhaft da.
- **Seite zum Anmelden am Eingang (ab Werk aus):** Patienten scannen den Aushang und geben Nachname und Geburtsdatum ein. Die Antwort ist immer dieselbe.
- Eingeschaltet wird beides im Kalender. Das Plugin aktualisiert sich von selbst, wenn Sie das in WordPress erlaubt haben.
- Übersetzungen nicht von Muttersprachlern oder ärztlich geprüft. Nicht mit echtem WordPress oder auf der VM geprüft.

## 0.1.0-beta.65

- Einstellungen und Stände werden nur noch bei einer Änderung geschrieben, sonst höchstens alle paar Minuten. An der Bedienung ändert sich nichts. Nicht auf der VM geprüft.

## 0.1.0-beta.64

- **Plugin 0.19.0:** Neben „Ich bin akut krank“ steht die Kachel „Termin buchen“, sobald im Kalender weitere Terminarten für alle online sind. Patienten wählen Terminart und Zeit selbst, auch nach Vormittag, Nachmittag, Wochentag oder Datum.
- Die Praxis kann vor der Buchung eine Frage stellen. Passt die Antwort nicht, steht dort Ihr Hinweis mit „Anrufen“ und „Anfrage schicken“.
- **Terminlinks** öffnen eine eigene Seite: Zeit wählen, bestätigen, fertig. Die Seite nennt weder Namen noch Terminart, jeder Link gilt für eine Buchung.
- Direktlink `?anfrage=termin` öffnet gleich „Termin buchen“. Ihr bisheriger Link zur Terminbuchung bleibt und heißt dann „Andere Termine“.
- Ohne neue Einstellung im Kalender ändert sich auf der Homepage nichts.
- Mit nachgebautem WordPress geprüft, nicht mit echtem, nicht auf echten Handys.

## 0.1.0-beta.63

- **Plugin 0.18.0:** Der Link in der Termin-SMS öffnet eine Seite mit Tag und Uhrzeit. Patienten sagen dort ab, wählen eine andere Zeit (wenn die Praxis es erlaubt) und übernehmen den Termin in den Handykalender.
- Hat die Praxis abgesagt, führt der Link gleich zu den freien Zeiten. Eine Vorbereitung wie „Bitte nüchtern kommen.“ steht dabei, wenn sie eingetragen ist.
- Links aus früheren SMS gelten weiter. Schneidet die SMS-App den Link ab oder hängt sie ein Zeichen an, kommt eine Absage trotzdem an.
- Wollen viele im selben Augenblick buchen, versucht die Homepage es öfter, bevor sie „geht gerade nicht“ sagt.
- Mit nachgebautem WordPress geprüft, nicht mit echtem, nicht auf echten Handys.

## 0.1.0-beta.62

- **Plugin 0.17.0:** Der Absage-Link aus der SMS geht auch für Termine, die das Team vergibt, selbst wenn die Online-Buchung und die Online-Anfrage ausgeschaltet sind.
- Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.61

- **Plugin 0.16.0: Akuttermin online buchen.** Im Fenster der Online-Anfrage steht „Ich bin akut krank“ mit der nächsten freien Zeit. Drei Schritte: worum es geht, Zeit, für wen. Bestätigt wird per SMS, mit Link zum Absagen.
  Eingeschaltet wird im Modul Kalender; ohne das ändert sich auf der Homepage nichts. Auf eine eigene Seite kommt die Buchung mit dem Kurzcode `[praxisherz_termin]`.
- Alle anderen Termine laufen weiter über den eingetragenen Link. Die Kachel dazu heißt „Andere Termine“, solange Akuttermine online sind.
- **Direktlinks**, z. B. fürs Google-Unternehmensprofil: eine Adresse öffnet gleich den Akuttermin, eine die Nachricht an die Praxis (Einstellungen → Online-Anfrage).
- Angaben der Patienten verschlüsselt der Browser; die Homepage kann sie nicht lesen und zeigt jedem dieselbe Bestätigung, egal ob Patient oder nicht.
- Braucht Tabellen in der WordPress-Datenbank (legt das Plugin selbst an). Mit nachgebautem WordPress und echter MariaDB geprüft, nicht mit echtem WordPress oder Webspace.

## 0.1.0-beta.60

- **Behoben: Bewerbungen von der Homepage kamen nicht im Modul Personal an.** In den Einstellungen stand „Das Modul Personal fehlt“, obwohl es installiert ist: Der Ordner für die Übergabe wurde nie angelegt.
  Jetzt legt ihn das Modul beim ersten Abholen selbst an. Liegende Bewerbungen kommen danach innerhalb einer Minute. WordPress hebt sie höchstens 14 Tage auf; ältere sind dort schon gelöscht.
- Lässt sich der Ordner nicht anlegen, steht jetzt der wahre Grund da.
- Mit den Ordnerrechten der Basis nachgestellt, nicht mit echtem WordPress oder auf der VM geprüft.

## 0.1.0-beta.59

- Nur die automatische Prüfung: Der Test zur Grenze je Anschluss läuft nicht mehr über den Stundenwechsel, an dem die Zählung zu Recht neu beginnt. Am Modul und am Plugin ändert sich nichts.

## 0.1.0-beta.58

- **Plugin 0.15.0:** Online-Anfrage und Bewerbung lassen sich erst ausfüllen, wenn der Browser die Angaben verschlüsseln kann. Zwei Minuten nach dem Absenden sind die Felder leer.
- Jede Übertragung an die Homepage ist unterschrieben. Steht auf der Homepage ein fremder Schlüssel, stellt Praxisherz den eigenen wieder her und meldet das rot.
- Wird der Praxisserver neu aufgesetzt, in WordPress unter Einstellungen → Praxisherz-Hinweise einmal „Signaturschlüssel neu lernen“ wählen.
- Das Plugin aktualisiert sich von selbst, wenn das in WordPress eingeschaltet ist. Nur mit nachgebautem WordPress geprüft.

## 0.1.0-beta.57

- Nur Anleitung und Bilder erneuert, am Programm ist nichts geändert.

## 0.1.0-beta.56

- **Urlaub in der Online-Anfrage:** Vor und während einer Schließung stehen im Formular Zeitraum, Vertretung mit Telefon und der Tag, ab dem sich die Praxis meldet (Plugin 0.14.0, aktualisiert sich selbst).
- Die Homepage meldet, ob eine Schließung dort schon steht; eine gescheiterte Übertragung wird alle 15 Minuten wiederholt. Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.55

- Beim gleichzeitigen Öffnen nach einem Update stören sich die Seiten nicht mehr. Das Plugin für WordPress ist unverändert.

## 0.1.0-beta.54

- Einstellungen nach Thema geordnet: Verbindung, Online-Anfrage, Bewertung, Öffnungszeiten, Google, Stellen und Lehrpraxis, jeweils mit den Texten dazu.
  Fehlende Einrichtung mit direktem Link. Das Plugin für WordPress ist unverändert.

## 0.1.0-beta.53

- Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.52

- WordPress-Plugin 0.13.0: Stellen und Lehrplätze mit frei wählbaren Texten, Bewerbung für Famulatur, PJ, Blockpraktikum und Weiterbildung;
  Bereitschaftsdienst bei Urlaub an Wochenenden und Feiertagen. Praxisherz überträgt das Plugin von selbst. Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.51

- Fehlende Voraussetzungen erscheinen als Hinweis statt als Fehler; eigene Symbole für Google-Beiträge und WordPress.

## 0.1.0-beta.50

- Terminbuchung und Homepage-Adresse aus den Praxisdaten, abweichender Link möglich und markiert; Schalter „Kachel Termin buchen zeigen“; eine
  geänderte Terminadresse überträgt der Dienst von selbst; Auskunft. Plugin unverändert, nicht mit echtem WordPress geprüft.
- Texte und Einstellungen der Homepage stehen jetzt in Praxisherz statt in WordPress: Homepage → Einstellungen → „Texte auf der Homepage“. Dort
  ändern Sie Überschriften, Beschriftungen, Hinweise und Einwilligungstexte von Online-Anfrage, Bewertung, Öffnungszeiten, Urlaub und Stellen, dazu
  Zeitraum und Vertretungspraxen der Urlaubsliste und den Platz des Kastens auf der Startseite. Alles ist mit dem Standardtext vorbelegt und je Text
  zurücksetzbar; Angaben direkt am Kurzcode gehen weiter vor. Einwilligungstexte dürfen nicht leer sein, der Haken bleibt Pflicht; geänderte
  Einwilligungen bitte rechtlich prüfen lassen. Der bisher in WordPress eingestellte Platz des Kastens wird einmal von selbst übernommen, auch wenn
  Sie später eine andere Homepage verbinden. In WordPress bleiben nur der Schlüssel, „Signaturschlüssel neu lernen“ und der Schalter für die
  automatische Aktualisierung (aus Sicherheitsgründen). Kleine Feldbezeichnungen wie „Vorname“ und technische Meldungen bleiben fest. Braucht Plugin
  0.12.0; bei einem älteren Plugin zeigt das Modul einen Hinweis, und es gelten die bisherigen Texte. Nur mit nachgebautem WordPress geprüft, nicht
  mit echtem WordPress und nicht auf der VM.

## 0.1.0-beta.49

- Hinweise auf fehlende Sprechzeiten und falsche Uhrzeit führen direkt zur passenden Einstellung.
- Eine Verbindung zur Homepage je Lauf statt je Aufruf. Plugin: Spamschutz zählt IPv6-Anschlüsse je /64-Netz und verpackte IPv4-Adressen richtig
  (Plugin 0.11.1).
- KI-Knopf mit eigenem Symbol. Nur Tests und Chromium.

## 0.1.0-beta.48

- **Mitteilungen mit KI erstellen** (Wunsch des Nutzers 19.12.2026, Entwurf B; Basis ab 0.22.0-beta.403, **core_api 12**): Neben dem „+“ steht ein
  Stern-Knopf. Beschreiben, Anbieter wählen, Ergebnis ansehen, nachbessern lassen; übernommen wird als **ausgeschaltete** freie Mitteilung (Leiste und Kasten),
  Zeitraum und Ort stellen Sie danach ein (`KiEntwurf`, Route `POST /homepage/ki-entwurf`, Recht „Mitteilungen“). Neue Verbindung `ki` (freiwillig).
- Nicht mit einem echten KI-Dienst, nicht mit WordPress, nicht auf der VM.

## 0.1.0-beta.47

- **Abweichende Uhr: Meldungen nennen die Uhr der Homepage** (Angabe des Nutzers 19.12.2026: der Praxisserver geht richtig, der Webspace womöglich falsch).
  Nach einer Ablehnung steht jetzt „Die Uhr der Homepage geht um … vor/nach“, mit beiden Uhrzeiten, dem Hinweis, dass Praxisherz umrechnet und nur der Anbieter
  des Webspaces sie stellen kann; der Weg zur Uhr des Praxisservers nur noch als „Nur falls …“. Der Hinweis in der Übersicht heißt „Uhr der Homepage weicht ab“,
  ist leise und ohne Zahl (nichts zu tun) und bleibt unter 160 Zeichen. Rechnung unverändert. Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.46

- **Abgelehnt wegen abweichender Uhrzeit: Meldung sagt, welche Uhr falsch geht** (Meldung des Nutzers 19.12.2026 nach der Installation: „Uhrzeit weicht mehr als
  5 Minuten ab“). Das Modul liest die Uhrzeit der Homepage aus deren Antwort (Kopfzeile „Date“) und nennt, um wie viel der Praxisserver vor- oder nachgeht,
  mit beiden Uhrzeiten und dem Weg zum Stellen der Server-Uhr (Einrichtung → Server → Zustand → Uhrzeit, Basis ab 0.22.0-beta.357). `Homepage::uhrText`,
  `$homepageUhr`.
- **Uhr der Homepage merken und umrechnen** (Wunsch des Nutzers 19.12.2026): Weicht der Praxisserver mehr als 2 Minuten von der Homepage ab, merkt sich das Modul den
  Versatz (`Speicher` `uhr_versatz`, `Homepage::versatz|versatzLernen`, `VERSATZ_AB`) aus der Uhrzeit jeder Antwort und unterschreibt künftig mit der Zeit der Homepage;
  nach einer Ablehnung wegen der Uhrzeit schickt es sofort einmal neu (Mitteilungen und alle anderen Abrufe über `rest`). Die Zeitprüfung im Plugin bleibt (Schutz gegen
  wieder eingespielte Übertragungen). Geht die Uhr des Praxisservers mehr als 5 Minuten falsch, steht ein Hinweis „Uhr des Praxisservers geht falsch“ in der Übersicht.
  Plugin unverändert. Nicht auf der VM und nicht mit echtem WordPress geprüft.

## 0.1.0-beta.45

- Filter-Chips sehen in allen Modulen gleich aus (Wahl des Nutzers 19.12.2026: gefüllt und rund, Auswahl dunkelgrün – wie in den Vorgangsspalten). **„Neue Mitteilung“ ist das runde grüne „+“** im Kopf der Karte „Jetzt auf der Homepage“ (Wahl: Entwurf 4A); die eigene Karte darüber erscheint erst nach dem Klick.
- **Knopfleiste auf derselben Höhe wie in den anderen Modulen** (Durchsicht aller Module, Auftrag des Nutzers 19.12.2026). Nur Vorschau.

## 0.1.0-beta.44

- **Offene Stellen und Bewerbungen über die Homepage (Auftrag des Nutzers 13.12.2026):** Stellen mit dem Haken „Auf der Homepage zeigen“ aus dem
  Modul Personal (ab 0.1.0-beta.55) gehen mit der Übertragung an WordPress. Der neue Kurzcode `[praxisherz_stellen]` zeigt die Liste, je Stelle eine
  eigene Ansicht mit maschinenlesbaren Angaben für die Jobsuche (schema.org JobPosting, z. B. für Google) und ein Bewerbungsformular: Name, E-Mail,
  Telefon, Nachricht und bis zu drei PDF-Dateien zu je 5 MB. Alles wird im Browser verschlüsselt (gleiches Verfahren wie die Online-Anfrage, eigenes
  Schlüsselpaar; die PDFs mit einem zufälligen Schlüssel) und in Teilen hochgeladen; WordPress speichert nur Geheimtext. Der Praxisserver holt jede
  Minute ab und legt die Bewerbungen im Modul Personal ab. Spamschutz wie bei der Online-Anfrage, höchstens drei Bewerbungen je Anschluss und Tag.
  Karte „Stellen und Bewerbungen“ unter Einstellungen. WordPress-Plugin 0.11.0 (aktualisiert sich selbst).
- Nicht mit echtem WordPress oder echter Google-Jobsuche geprüft, nicht auf der VM.

## 0.1.0-beta.43

- **Liste der Praxisurlaube für die Homepage (Wunsch des Nutzers 13.12.2026):** Neuer Kurzcode `[praxisherz_urlaube]` zeigt alle unter
  Praxis → Öffnungszeiten eingetragenen Urlaube der nächsten zwölf Monate ab heute als Liste, mit Vertretungspraxen – z. B. für eine eigene Seite
  „Urlaub“, auf die verlinkt wird. Einstellbar: `monate="6"` (1 bis 24), `titel="…"` (leer = ohne Überschrift), `vertretung="nein"`.
  Vergangene Urlaube fallen von selbst heraus; stundenweise Schließungen, Fortbildungen und Feiertage stehen nicht in der Liste. Der Kurzcode
  zum Kopieren steht unter Homepage → Öffnungszeiten-Karte. WordPress-Plugin 0.10.0 (aktualisiert sich bei eingeschalteter Selbstaktualisierung
  von selbst). Mit einem Seitencache in WordPress wechselt die Liste erst, wenn der Cache die Seite neu baut. Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.42

- **README:** Bilder der Online-Anfrage und wie sie im Modul Telefon ankommt (Basis 0.22.0-beta.304). Keine Änderung am Verhalten.

## 0.1.0-beta.41

- **Online-Anfrage: Überweisungen nur noch zum Abholen (Wunsch des Nutzers 13.12.2026):** Die Wahl „Per Post“ bei Überweisungen ist
  gestrichen; im Formular steht stattdessen der Hinweis, dass die Überweisung zur Abholung in der Praxis bereitliegt. Der Praxisserver
  trägt bei jeder Überweisung „In der Praxis abholen“ ein, auch wenn eine noch geöffnete ältere Seite „per Post“ schickt.
  WordPress-Plugin 0.9.2 (aktualisiert sich bei eingeschalteter Selbstaktualisierung von selbst). Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.40

- **Übergangscode entfernt (Auftrag des Nutzers 12.12.2026):** Die Online-Anfrage nimmt nur noch das Paket mit der Liste `anliegen` an (WordPress-Plugin ab 0.8.0); die frühere flache Form mit `art` oben wird verworfen. Der alte P-256-Schlüssel für liegengebliebene Anfragen (`anfrage_geheim_alt`) wird weder gemerkt noch gelesen. Das Verfahren selbst bleibt (hybrid ab Plugin 0.9.0, sonst P-256). Nur mit Tests geprüft, nicht mit echtem WordPress, nicht auf der VM.

## 0.1.0-beta.39

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-homepage` (vorher `ks-homepage`), Datenordner `/var/lib/praxisherz/homepage`, Dienste `praxisherz-homepage-…`, Programm unter `/opt/praxisherz/homepage`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.38

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Erklärungen zur Verbindung, zur Terminbuchung und zur Vorschau der Öffnungszeiten hinter dem „?“-Knopf statt grauer Absätze; „Verbindung trennen“ als `secondary` mit kurzer Rückfrage und Erklärung im `title` (wie im Fragebogen). Nicht mit echtem WordPress.

## 0.1.0-beta.37

- **Google-Beiträge: kein endloses „wird übertragen“ (Meldung des Nutzers 11.12.2026):** Holt die Basis den Auftrag länger als fünf Minuten nicht
  ab, steht unter Einstellungen → Google-Beiträge eine rote Meldung mit dem nächsten Schritt (Basis aktualisieren), der Beitrag trägt die Marke
  „nicht übertragen“, und Praxisherz meldet es als Hinweis in der Seitenleiste. Scheitert die Übertragung insgesamt, steht am Beitrag ebenfalls
  „nicht übertragen“ statt „wird übertragen“.
- Die Ursache lag in der Basis (behoben in 0.22.0-beta.268: sie sieht jetzt jede Minute nach). Nicht gegen Google, nicht auf der VM geprüft.

## 0.1.0-beta.36

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.35

- **README (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** „Einstellungen“ statt „Einrichtung“ für die Seiten des Moduls.
- Nur Dokumentation.

## 0.1.0-beta.34

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** Ein/Aus der Mitteilungen mit dem Schalter der Basis (`button.schalter`); Leerzustände als `p.leerstand`; ungenutzte Konstante entfernt. Die Symbole der Mitteilungen bleiben die der Internetseite (gleich mit dem Plugin).
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.33

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** Im Seitenkopf nur noch ein Hauptknopf (der doppelte „+ Neue Mitteilung“ steht nur noch in der
  Seite), „Einrichtung“ heißt wie in allen Modulen „Einstellungen“ (Adresse `/homepage/einrichtung` bleibt), „Mitteilungen“ mit Haus-Symbol. Das
  WordPress-Plugin ist unverändert (nennt in WordPress noch „Homepage → Einrichtung“). Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.32

- **Mitteilungen als Google-Beiträge** (Wunsch des Nutzers, Entwurf C): Homepage → Einrichtung → Google-Beiträge schaltet ein, welche aktiven
  Mitteilungen zusätzlich im Google-Unternehmensprofil erscheinen (Impfstoff, freie Texte, automatische aus den Öffnungszeiten). Jeder Beitrag hat den Knopf
  „Mehr erfahren“ mit dem Link zur Homepage (nur https). Endet oder schaltet man eine Mitteilung aus, verschwindet der Beitrag. Kleines „G“ an Mitteilungen
  bei Google (Farbe nach Zustand), Liste mit Stand, Hinweis bei Fehlern. `src/Google.php` legt die Liste über die Verbindung `google_beitraege` der Basis ab
  (jede Minute bei Änderung, auch beim Tageswechsel); das Modul spricht nie selbst mit Google. **Braucht Basis 0.22.0-beta.241** (zuerst die Basis aktualisieren).
  Nicht gegen das echte Google und nicht auf der VM geprüft.

## 0.1.0-beta.31

- Automatische Mitteilungen zu Schließungen nennen vor der Liste der Vertretung „Vertretungspraxis:“ bzw. „Vertretungspraxen:“ (Feld `liste` der
  Darstellung, `Zeiten::listentitel`); Text steht jetzt vor der Liste. Plugin 0.9.1 (kommt über die automatische Aktualisierung). Nicht mit echtem WordPress geprüft.

## 0.1.0-beta.30

- Änderungen von 0.1.0-beta.29 am Fehlermanagement der ML-KEM-Prüfung zurückgenommen (Wunsch des Nutzers): Stand wie 0.1.0-beta.28. Das Hybridverfahren lief auf der
  VM schon mit 0.1.0-beta.28; der Hinweis zeigte nur kurz noch das alte Ergebnis der Prüfung (Zwischenspeicher, nach 5 Minuten erneut geprüft).

## 0.1.0-beta.29

- Hybridverfahren: Scheitert die Prüfung von `lib/mlkem.py`, nennt der Hinweis jetzt die Fehlermeldung (letzte Zeile der Fehlerausgabe, maskiert;
  `Mlkem::fehler`, Speicher `mlkem_fehler`). Nach einem Modul-Update wird sofort neu geprüft (Zwischenspeicher mit Dateistand). Die Selbstprobe
  hängt nicht mehr an der Bibliothek des Servers; deren Abstürze (auch der Rust-Bindung) werden abgefangen. Anlass: auf der VM des Nutzers weiter
  „Ersatzverfahren“ nach beta.28, Ursache dort noch offen. Nicht auf der VM geprüft.

## 0.1.0-beta.28

- **Hybridverfahren auch auf Ubuntu 26.04** (Online-Anfrage): Ubuntu liefert `python3-cryptography` in Fassung 46, ML-KEM gibt es dort erst ab 47 – der Server
  blieb deshalb beim bisherigen Verfahren P-256, und „Modul neu installieren“ half nicht. Neu: `lib/mlkem_rein.py` = ML-KEM-768 nach FIPS 203 in reinem
  Python (gleiche Formate: Seed 64, Schlüssel 1184, Chiffrat 1088 Byte), benutzt von `lib/mlkem.py`, wenn die Bibliothek es nicht kann; kann sie es,
  wird sie bevorzugt. Bitgleich gegen cryptography 50 geprüft (Schlüssel, Kapseln, Entkapseln, implizite Ablehnung; Test
  `modules/fragebogen/tests/test_mlkem.py`). Nicht in konstanter Zeit (Entkapseln nur im Hintergrund-Abgleich). Fragebogen und Homepage liefern
  dieselben Dateien (Test). Hinweistext korrigiert. Nicht auf der VM geprüft. Offene Einladungen mit dem alten Verfahren bleiben, bis sie neu verschickt werden.

## 0.1.0-beta.27

- **Online-Anfrage nachquantensicher** (Wunsch des Nutzers, Plugin 0.9.0): Der Browser verschlüsselt mit X25519 + ML-KEM-768 (Bibliothek @noble, MIT, vorn in `anfrage.js` – ältere Plugins nehmen bei der Selbstaktualisierung keine neuen Dateinamen an; Lizenztext in `readme.txt`). Der Praxisserver wechselt den Schlüssel erst, wenn WordPress Plugin 0.9.0 meldet und ML-KEM geht (`lib/mlkem.py`, neues Paket python3-cryptography); bis dahin P-256. Anfragen mit dem alten Schlüssel, die noch in WordPress liegen, bleiben lesbar. Anzeige des Verfahrens unter Einrichtung → Online-Anfrage. Nicht mit echtem WordPress, nicht auf der VM geprüft.

## 0.1.0-beta.26

- **Kachel „Feedback“** in der Online-Anfrage (Plugin 0.8.1, Wunsch des Nutzers 08.12.2026): führt in einer neuen Seite zur anonymen Praxis-Bewertung
  (Modul Fragebogen). Erscheint nur, wenn „Praxis bewerten“ unter Homepage → Einrichtung eingerichtet ist.
- **Plugin-Update wirkt sofort:** Nach einer automatischen Aktualisierung des Plugins überträgt das Modul gleich noch einmal. Vorher verwarf das alte
  Plugin neue Einstellungen (z. B. den Link zur Terminbuchung) bis zur nächsten Übertragung.
- Nur mit nachgebautem WordPress und Chromium geprüft.

## 0.1.0-beta.25

- **Online-Anfrage mit Kacheln, mehreren Anliegen und Terminbuchung** (Plugin 0.8.0, Wunsch des Nutzers 08.12.2026, Wahl: Entwurf A „Kacheln zum Ankreuzen“):
  - Vier Kacheln mit Symbol: **Termin buchen**, Rezept, Überweisung, Sonstiges. Rezept, Überweisung und Sonstiges lassen sich **gemeinsam ankreuzen**;
    Name, Geburtsdatum und Telefon stehen nur einmal da. Mehrere **Überweisungen** in einer Anfrage („+ weitere Überweisung“, höchstens 5).
  - Im Modul Telefon kommt eine Anfrage als **eine** Karte an: bei einem Anliegen wie bisher, bei mehreren als „Homepage · Mehrere Anliegen“ mit Haken je Anliegen.
  - Nach dem Absenden „**+ Weiteres Anliegen**“: Name, Geburtsdatum und Telefon bleiben stehen, solange das Fenster offen ist.
  - **Link zur Terminbuchung** (z. B. von T2med) unter Homepage → Einrichtung → Online-Anfrage (nur https). „Termin buchen“ öffnet ihn groß in einer neuen Seite.
    Ohne Link keine Termin-Kachel; mit Link und ohne andere Art zeigt die Homepage nur die Termin-Kachel.
  - Für Handys angepasst: Kacheln untereinander, Fenster über den ganzen Bildschirm, Überweisungen als eigene Kästchen, Knopf am sehr schmalen Bildschirm verkürzt.
  - Ältere Fassungen des Formulars (bis Plugin 0.7.x, eine Art je Anfrage) werden weiter angenommen. Das Plugin aktualisiert sich selbst.
- Nur mit nachgebautem WordPress und Chromium (PC und iPhone-Größe) geprüft; nicht mit echtem WordPress, nicht mit der echten Terminbuchung von T2med.

## 0.1.0-beta.24

- **Online-Anfragen gehen nicht mehr verloren** (Plugin 0.7.0), wenn zwei Patienten gleichzeitig absenden oder der Praxisserver gerade abholt. Jede
  Anfrage wird einzeln gespeichert und erst gelöscht, wenn der Praxisserver sie bestätigt hat. Lässt sich eine Anfrage nicht speichern, sieht der
  Patient eine Fehlermeldung statt einer Bestätigung. Der Schutz gegen Massen-Einsendungen lässt sich nicht mehr durch gleichzeitiges Absenden
  umgehen (die Grenze von fünf Anfragen gilt jetzt je Kalenderstunde). Vorhandene Anfragen werden übernommen.
- Nur mit nachgebautem WordPress geprüft, nicht mit echtem WordPress.

## 0.1.0-beta.23

- **Sicherheit: Aktualisierungen des Plugins sind signiert (Plugin 0.7.0).** Bisher reichte der Übertragungsschlüssel, um neue
  Programmdateien auf die Homepage zu spielen. Der Praxisserver erzeugt jetzt von selbst ein eigenes Schlüsselpaar und unterschreibt
  jede Aktualisierung; das Plugin merkt sich den Schlüssel bei der ersten Übertragung und nimmt danach nur noch passend unterschriebene
  Pakete an. **Es ist nichts einzurichten.** Der Schritt von Plugin 0.6.0 auf 0.7.0 läuft einmalig noch nach dem alten Verfahren.
  Wird der Praxisserver neu aufgesetzt, meldet das Modul „Signaturschlüssel passt nicht“; dann in WordPress unter Einstellungen →
  Praxisherz-Hinweise „Signaturschlüssel neu lernen“ anklicken (ein neuer Übertragungsschlüssel bewirkt dasselbe).
- Nur mit nachgebautem WordPress geprüft; nicht mit echtem WordPress.

## 0.1.0-beta.22

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Menüweg an die heutige Seitenleiste angepasst (Einrichtung → Module). Keine Änderung am Programm.

## 0.1.0-beta.21

- **Praxis bewerten** (Wunsch des Nutzers): Einrichtung → „Praxis bewerten“ setzt einen Knopf auf die Homepage (schwebend unten links und/oder per Kurzcode
  `[praxisherz_bewertung]`, Beschriftung frei). Er öffnet die anonyme Bewertung des Moduls Fragebogen in einem neuen Tab; WordPress speichert dabei nichts.
  Den Link holt sich das Modul selbst aus dem Modul Fragebogen (Austauschordner `fragebogen_homepage`); Fragen und Auswertung stehen dort unter „Bewertung“.
- **Plugin „Praxisherz-Hinweise“ 0.6.0** (kommt mit der automatischen Aktualisierung): nimmt nur https-Links auf die Bewertungsseite an.
- Geprüft mit Tests (nachgebautes WordPress, echte Übertragung an `php -S`); **nicht mit echtem WordPress, nicht auf der VM**.

## 0.1.0-beta.20

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht (Online-Anfragen mit Prüfhinweis, Verworfene, Hinweise); Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.19

- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.18

- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.17

- Leere Listen zeigen ihren Hinweis im einheitlichen Kasten (braucht Basis 0.22.0-beta.117 für das Aussehen; ältere Basis: wie bisher).

## 0.1.0-beta.16

- **Einstellungen im neuen einheitlichen Aufbau** (Wahl des Nutzers: Entwurf C): Bereiche links mit Zustandspunkt, Inhalt rechts; am Handy als Leiste oben. Braucht Basis 0.22.0-beta.116. Im Browser geprüft, nicht auf der VM.

## 0.1.0-beta.15

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM.
- **Rückfragen an Ort und Stelle** statt Browser-Fenster (z. B. vor dem Löschen oder erneuten Senden): Frage mit ✓ und ✕ direkt am Knopf; Fehlermeldungen erscheinen auf der Seite.
- Seitenkopf wie in den anderen Modulen.

## 0.1.0-beta.14

- **Keine Online-Anfrage geht mehr unbemerkt verloren** (Wunsch des Nutzers): Anfragen mit fehlerhaften Angaben (Name mit Ziffern, Geburtsdatum ungültig, Telefonnummer,
  kein Medikament, Abgabe fehlt, zu lang …) werden nicht mehr verworfen, sondern kommen im Telefon an, mit dem Feld `pruefen` („Bitte prüfen: …“). Verworfen wird nur noch,
  was sicher kein Anliegen ist (fehlende Einwilligung, unbekannte Art, unlesbar, mehr als zwei Links). Diese Fälle merkt sich das Modul ohne Inhalt (Zeit und Grund,
  30 Tage, `Anfragen::verworfen`) und zeigt sie unter Einrichtung → Online-Anfrage.
- Mit Tests geprüft; nicht mit echtem WordPress.

## 0.1.0-beta.13

- **Stundenweise Schließung** (Basis 0.22.0-beta.101): Ist die Praxis nur einige Stunden geschlossen, zeigt die Öffnungszeiten-Karte an diesen Tagen die verbleibenden
  Sprechzeiten statt „geschlossen“. Eine ganze Schließung am selben Tag geht vor. Mit älterer Basis unverändert. Plugin unverändert (0.5.0).
- Nur mit Tests geprüft, nicht mit echtem WordPress.

## 0.1.0-beta.12

- **Automatische Aktualisierung des WordPress-Plugins** (Wunsch des Nutzers): Bei jeder Übertragung meldet das Plugin seine Version. Ist sie älter als die mitgelieferte und in WordPress die automatische Aktualisierung eingeschaltet (Vorgabe: an, unter Einstellungen → Praxisherz-Hinweise abschaltbar), schickt Praxisherz die Dateien des Plugins über die unterschriebene Verbindung (`POST /?rest_route=/praxisherz/v1/plugin`). Das Plugin nimmt nur seine eigenen Dateinamen, nur eine höhere Version mit passendem Kopf, schreibt erst alle neben die alten und benennt dann um. WordPress muss den Praxisserver dafür nicht erreichen; der Lizenzserver wird nicht gebraucht.
- Einrichtung zeigt die Version des Plugins in WordPress (aktuell, veraltet, Aktualisierung fehlgeschlagen).
- **Plugin „Praxisherz-Hinweise“ 0.5.0** – einmal von Hand ersetzen; danach aktualisiert es sich selbst.
- Geprüft mit Tests (Kopie des Plugins in nachgebautem WordPress, echte Übertragung); **nicht mit echtem WordPress** (Schreibrechte im Plugin-Ordner des Webspace), nicht auf der VM.

## 0.1.0-beta.11

- **Online-Anfrage für Rezept, Überweisung und Sonstiges** (Wunsch des Nutzers; Entwurf C mit dem Formular aus A): schwebender Knopf „Rezept · Überweisung · Anfrage“ auf jeder Seite (Fenster, am Handy ganze Seite) und Kurzcode `[praxisherz_anfrage]`. Rezept mit Feldern je Medikament (Name, Stärke, Packung) und E-Rezept auf die Karte oder Abholen; Überweisung mit Fachrichtung, Grund, Abholen oder Post; Sonstiges mit Nachricht. Einwilligung und Hinweis „Kein Notfallkontakt“.
- **Verschlüsselung:** Im Browser mit dem öffentlichen Schlüssel des Praxisservers (ECDH P-256, HKDF-SHA-256, AES-256-GCM über Web Crypto; `src/Anfragen.php`, `anfrage.js`). WordPress und der Hoster sehen nur Geheimtext. Der geheime Schlüssel liegt nur verschlüsselt mit dem Modulschlüssel der Basis vor.
- **Kein offener Zugang zum Praxisserver:** Der Dienst `kienzle-homepage-anfragen` (Zeitgeber, jede Minute) holt die Anfragen ab (`POST /?rest_route=/praxisherz/v1/anfragen`, unterschrieben wie die Mitteilungen), prüft sie, legt sie für das Telefon verschlüsselt (RSA-OAEP + AES-256-GCM, dessen öffentlicher Schlüssel) in den neuen Austauschordner `homepage_telefon` und quittiert; WordPress löscht sie dann. Ohne Telefon bleiben sie verschlüsselt liegen; nicht abgeholte löscht WordPress nach 7 Tagen. Unlesbare oder unsinnige Anfragen werden verworfen.
- **Spamschutz ohne Fremddienst:** verstecktes Fangfeld, einmal gültiges Ticket mit Mindestzeit (4 Sekunden, höchstens 2 Stunden), Rechenaufgabe im Browser (SHA-256 mit 16 führenden Null-Bits, läuft beim Ausfüllen), höchstens 5 Anfragen je Stunde und 10 je Tag und Anschluss (nur als Prüfsumme gespeichert), höchstens 300 offene Anfragen, Prüfung der Angaben auf dem Praxisserver (Namen, Geburtsdatum, Telefon, höchstens zwei Links).
- **Einrichtung:** Homepage → Einrichtung → „Online-Anfrage“ (an/aus, Knopf, Arten, Zustand des Abholens); Hinweis in der Seitenleiste, wenn das Abholen gestört ist.
- **Plugin „Praxisherz-Hinweise“ 0.4.0** (neue Dateien `anfrage.js`, `anfrage.css`) – bitte in WordPress ersetzen. Braucht das Modul Telefon ab 0.1.0-beta.50.
- Geprüft mit Tests (Verschlüsselung im Browser unter Node, nachgebautes WordPress mit echter Übertragung) und mit Chromium (Formular, Fenster, Handy); **nicht mit echtem WordPress, nicht auf der VM.**

## 0.1.0-beta.10

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.9

- **Rechte-Vorlage:** Die Rechte für die tägliche Arbeit sind als Vorschlag für die Gruppe MFA gekennzeichnet (`mfa = true`, Basis ab 0.22.0-beta.78). An bestehenden Rechten ändert sich nichts.

## 0.1.0-beta.8

- **Meldet an die Startseite und die Seitenleiste von Praxisherz** (Wunsch des Nutzers): Ist die letzte Übertragung an die Homepage gescheitert oder sind Änderungen noch nicht übertragen, steht das in „Mein Überblick“ und als Zähler neben „Homepage“.
- Mit Tests geprüft, nicht auf der VM und nicht mit echtem WordPress.

## 0.1.0-beta.7

- Knöpfe einheitlich (Entwurf A, `docs/MODUL-GESTALTUNG.md`): Löschen ist ein runder roter Mülleimer und fragt beim ersten Klick an der Stelle nach („Wirklich löschen?“ mit ✓ und ✕) statt in einem Browserfenster. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.6

- **Bereitschaftsdienst wird in der Basis gepflegt** (Praxis → Öffnungszeiten → Bereitschaftsdienst, Wunsch des Nutzers). Die Seite „Öffnungszeiten“ im Modul zeigt die Dienste und den Hinweis nur noch zur Übersicht, mit „Ändern“ zur Basis; die Öffnungszeiten-Karte auf der Homepage bekommt sie wie bisher.
- Das Recht `oeffnungszeiten` entfällt; die Seite sieht jeder mit Zugang zum Modul. Datenbank Schema 5: Tabelle `dienste` und der eigene Hinweis entfernt (es war noch nichts eingetragen).
- Plugin unverändert (0.3.0). Braucht Basis 0.22.0-beta.67. Geprüft mit Tests und in der lokalen Vorschau; **nicht mit echtem WordPress und nicht auf der VM geprüft.**

## 0.1.0-beta.5

- **Keine eigene Liste der Vertretungspraxen mehr** (Wunsch des Nutzers): Seite und Knopf „Vertretungspraxen“ und das Recht `praxen` entfallen. Die Praxen kommen aus **Praxis → Öffnungszeiten → Vertretungspraxen** der Basis; der Bereitschaftsdienst wählt daraus (Link dorthin im Formular). Steht eine Praxis dort nicht mehr, zeigt die Liste der Dienste „nicht mehr in der Liste“.
- **Mitteilungsarten „Vertretung“ und „Sonderöffnungszeiten“ entfallen:** Urlaub mit Vertretung, Feiertage und Sonderöffnungen trägt man unter Praxis → Öffnungszeiten ein; sie erscheinen von selbst auf der Homepage (automatische Mitteilungen), am Telefon und bei Google. Selbst anlegen lassen sich „Impfstoff lieferbar“ und „Freier Text“.
- Text der automatischen Mitteilung: Punkt vor „Vertretung: …“.
- Datenbank Schema 4: Tabelle `praxen` entfernt, Bereitschaftsdienste mit der Kennung der Basis (Text). Plugin unverändert (0.3.0).
- Braucht Basis 0.22.0-beta.65. Geprüft mit Tests und in der lokalen Vorschau; **nicht mit echtem WordPress und nicht auf der VM geprüft.**

## 0.1.0-beta.4

- **Neue Seite „Öffnungszeiten“** (Entwurf A, Wahl des Nutzers) mit der **Öffnungszeiten-Karte für die Homepage** (Entwurf B): Kurzcode `[praxisherz_oeffnungszeiten]` in einer WordPress-Seite oder einem Widget.
  - Die Karte zeigt **immer die regulären Sprechzeiten** (gleiche Zeiten zusammengefasst, heute hervorgehoben) und darüber den aktuellen Zustand: „Jetzt geöffnet – bis 12:00 Uhr“, „Mittagspause – wieder erreichbar ab 14:00 Uhr (in 1 Std. 20 Min.)“ oder „Gerade geschlossen – öffnet morgen um 08:00 Uhr (in 13 Std.)“. Bei Urlaub, Feiertag oder Schließung steht der Grund dabei („Heute: Urlaub“) und die Vertretung.
  - Außerhalb der Sprechzeiten erscheint der **gerade zuständige ärztliche Bereitschaftsdienst** (Praxis, Anschrift, Telefon, bis wann) bzw. „heute ab …“; darunter immer ein Hinweis, Vorgabe „Ärztlicher Bereitschaftsdienst: 116 117“ (änderbar).
  - Gerechnet wird im Browser des Besuchers und jede Minute neu (`oeffnung.js`), damit es auch bei zwischengespeicherten Seiten stimmt.
- **Bereitschaftsdienst** als Liste mit „+ Eintrag“: jede Woche gleich (z. B. jeden Mittwoch 13–19 Uhr, Praxis aus der Liste der Vertretungspraxen), **an Feiertagen abweichend** (gilt an den Feiertagen der Praxis statt der Wochentagsregel) oder an einem einzelnen Datum (ersetzt an diesem Tag alle anderen). Ende vor Beginn = über Nacht bis zum Folgetag. Neues Recht `oeffnungszeiten`.
- Reguläre Sprechzeiten, Feiertage, Urlaub und Sonderöffnungen kommen aus **Praxis → Öffnungszeiten** der Basis (nicht doppelt pflegen); die Seite zeigt sie und verweist dorthin.
- **Plugin „Praxisherz-Hinweise“ 0.3.0** (neue Datei `oeffnung.js`) – bitte in WordPress ersetzen.
- Eine Vertretungspraxis, die beim Bereitschaftsdienst eingetragen ist, lässt sich nicht löschen. Dienste an vergangenen Tagen werden beim Update aufgeräumt. Datenbank Schema 3 (Tabelle `dienste`).
- Geprüft mit Tests (PHP, Rechnung des Skripts mit node: geöffnet, Mittagspause, geschlossen, Feiertag, Urlaub, Dienst über Mitternacht) und in Chromium mit fester Uhrzeit. **Nicht mit echtem WordPress und nicht auf der VM geprüft.**

## 0.1.0-beta.3

- **Automatische Mitteilungen aus Praxis → Öffnungszeiten der Basis** (Verbindung `zeiten`): Schließungen, Sonderöffnungen und Feiertage mit Haken „Homepage“ erscheinen von selbst, mit den Vertretungspraxen je Zeitraum. Karte „Automatisch aus den Öffnungszeiten“ auf der Seite Mitteilungen mit Einstellungen: ein/aus, Orte, Farbe, Symbol, wie viele Tage vorher (Schließungen Vorgabe 14, Feiertage 3). Die Vorschau zeigt sie mit.
- Neuer Dienst `kienzle-homepage-zeiten` (.path auf die Verbindungsdatei): Ändert sich etwas in der Basis, wird sofort übertragen (nur bei neuem Stand).
- Das Plugin „Praxisherz-Hinweise“ bleibt unverändert (0.2.0); automatische Mitteilungen tragen Nummern ab 900000000.
- Die eigene Liste der Vertretungspraxen im Modul bleibt für eigene Mitteilungen bestehen; die automatischen nutzen die Liste der Basis.
- Braucht Basis 0.22.0-beta.55. Geprüft mit Tests (inkl. Übertragung an das nachgebaute WordPress); **nicht mit echtem WordPress und nicht auf der VM geprüft.**

## 0.1.0-beta.2

- **Fehler behoben (Meldung des Nutzers): „Kasten auf der Startseite“ erschien nicht**, wenn das Theme die Startseite selbst zusammenbaut (feste Abschnitte statt des Inhalts einer Seite, z. B. Startseite als Beitragsliste). Das Plugin gibt den Kasten dann am Seitenende aus, und ein kleines Skript setzt ihn an die richtige Stelle: automatisch über den Inhalt bzw. unter den Kopf der Seite, oder an eine Stelle, die man in WordPress unter **Einstellungen → Praxisherz-Hinweise → „Stelle für den Kasten“** einträgt (CSS-Selektor wie `#aktuelles`, davor/am Anfang/am Ende/danach). Auf statischen Startseiten bleibt es beim Kasten über dem Seiteninhalt.
- **Farbe je Mitteilung:** Blau, Grün, Petrol, Gelb, Rot, Violett, Grau oder „Passend zur Art“ (wie bisher).
- **Symbol je Mitteilung:** Hinweis, Achtung, Praxis, Impfung, Kalender, Uhr, Telefon, Urlaub, Herz, kein Symbol oder „Passend zur Art“. Symbole stehen in der Leiste, im Kasten, im Fenster und in der Liste der Mitteilungen.
- **Plugin „Praxisherz-Hinweise“ 0.2.0** – bitte in WordPress ersetzen (Homepage → Einrichtung → Plugin herunterladen, dann in WordPress hochladen und „Ersetzen“ wählen). Ältere Übertragungen ohne Farbe und Symbol zeigt es passend zur Art.
- Datenbank des Moduls: Spalten `farbe` und `symbol` (Schema 2, wird beim Start ergänzt).
- Geprüft mit Tests und Chromium, der Ausweichweg mit dem HTML der Test-Homepage des Nutzers (lokal nachgestellt, nicht auf dem Webserver installiert). **Nicht mit echtem WordPress und nicht auf der VM geprüft.**

## 0.1.0-beta.1

Erste Fassung des Moduls `homepage` (Webpfad `/homepage`), Konzept B (Plugin in WordPress, Praxisserver schickt) und Entwurf B2 (Liste links, Vorschau rechts) vom 28.11.2026.

- **Mitteilungen** für die WordPress-Homepage der Praxis: **Vertretung** (eine oder mehrere Praxen ankreuzen), **Impfstoff lieferbar**, **Sonderöffnungszeiten** (Tage mit Zeiten, leer = „geschlossen“) und **freier Text**. Je Mitteilung ein **Schalter an/aus**, ein Zeitraum („Vom“ leer = sofort, „Bis“ leer = ohne Ende; bei Öffnungszeiten bis zum letzten Tag) und die **Orte**, auch mehrere: Leiste oben (alle Seiten), Kasten auf der Startseite, Fenster beim Öffnen, Kurzcode-Stelle `[praxisherz_hinweise]`.
- Seite „Mitteilungen“: „Jetzt auf der Homepage“ und „Geplant und ausgeschaltet“ als Ausklappzeilen mit Schalter, Bearbeiten in der Zeile; rechts die **Vorschau** einer nachgebauten Homepage, die Änderungen schon beim Tippen zeigt (noch vor dem Speichern), mit „Ansehen am“ für einen anderen Tag.
- Seite **„Vertretungspraxen“** als eigene Liste mit Knopf „+ Praxis anlegen“ oben (Name, Straße, PLZ/Ort, Telefon, Zusatz wie Sprechzeiten); Bearbeiten und Löschen je Zeile. Eine Praxis, die in einer noch nicht abgelaufenen Mitteilung steht, lässt sich nicht löschen.
- Seite **„Einrichtung“** (nur Admin): Plugin „Praxisherz-Hinweise“ herunterladen (ZIP), Anleitung für WordPress, Adresse der Homepage und Schlüssel eintragen, „Speichern und prüfen“, „Jetzt übertragen“, „Verbindung trennen“.
- **Übertragung:** Nach jeder Änderung schickt der Praxisserver alle eingeschalteten, nicht abgelaufenen Mitteilungen an `https://<homepage>/?rest_route=/praxisherz/v1/hinweise`, unterschrieben mit HMAC-SHA256 über Zeit und Inhalt (Uhrzeit ±5 Minuten, ältere Übertragungen werden abgelehnt). Die Homepage muss den Praxisserver nicht erreichen. Fehler stehen als rote Marke mit Grund und Knopf „Erneut übertragen“ oben auf der Seite (nicht erreichbar, Schlüssel falsch, Plugin fehlt, Weiterleitung). Nur https (außer 127.0.0.1 für Tests), keine Weiterleitungen.
- **WordPress-Plugin „Praxisherz-Hinweise“ 0.1.0** (`wordpress/praxisherz-hinweise`, MIT): erzeugt den Schlüssel (Einstellungen → Praxisherz-Hinweise, erneuerbar), prüft die Unterschrift, säubert die Daten (nur bekannte Felder, Längen begrenzt) und gibt alles maskiert aus. Zeiträume prüft das Plugin selbst und noch einmal im Browser, damit Mitteilungen auch bei Seitencache und ausgeschaltetem Praxisserver pünktlich erscheinen und verschwinden. Fenster einmal je Browser-Sitzung (sessionStorage), schließbar mit ×, Klick daneben oder Esc. Leert den Cache von WP Super Cache, W3 Total Cache, WP Rocket und LiteSpeed. Keine Cookies, keine fremden Server.
- Rechte: `mitteilungen` (anlegen, ändern, ein- und ausschalten), `praxen` (Liste der Vertretungspraxen). Einrichtung nur Admin. Benötigt `php-curl` und `php-zip`.
- Sicherheit: CSRF (Formulare und Kopfzeile) plus `Sec-Fetch-Site`, Fehlermeldungen in Adressen nur mit Unterschrift der Sitzung, CSP ohne Inline-Skripte/-Stile, Schlüssel verschlüsselt gespeichert (`verschluesseln(…, 'wordpress')`) und nie wieder angezeigt oder protokolliert. Keine Patientendaten; gespeichert werden nur Praxen und Texte.
- Geprüft mit Tests (Logik, alle Seiten, Plugin mit nachgebautem WordPress und echter Übertragung über HTTP an einen lokalen Testserver) und im Browser (Chromium: Vorschau beim Tippen, Felder je Art, Schalter, Plugin-Ausgabe mit Leiste und Fenster). **Nicht mit einem echten WordPress und nicht auf der VM geprüft.**
