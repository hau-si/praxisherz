# Homepage – Modul von Praxisherz

Mitteilungen und Öffnungszeiten auf die WordPress-Homepage der Praxis – Urlaub mit Vertretung, Feiertage und Sonderöffnungen kommen von selbst
aus Praxis → Öffnungszeiten.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![homepage-mitteilungen](../../docs/screenshots/homepage-mitteilungen.png)

![homepage-oeffnungszeiten](../../docs/screenshots/homepage-oeffnungszeiten.png)

![homepage-anfrage](../../docs/screenshots/homepage-anfrage.png)

So kommt die Online-Anfrage oben im Modul Telefon an (eine Karte, die Anliegen einzeln zum Abhaken):

![telefon-anfrage](../../docs/screenshots/telefon-anfrage.png)

Stellenliste und Bewerbungsformular (`[praxisherz_stellen]`):

![homepage-stellen](../../docs/screenshots/homepage-stellen.png)

![homepage-bewerbung](../../docs/screenshots/homepage-bewerbung.png)

## Was es kann

- **Mitteilungen:** Impfstoff lieferbar oder freier Text; je Mitteilung ein- und ausschaltbar, mit Zeitraum und Ort (Leiste oben, Kasten auf der Startseite,
  Fenster beim Öffnen, Kurzcode). Vorschau beim Tippen.
- **Automatisch:** Urlaub mit Vertretungspraxen, Feiertage und Sonderöffnungen aus Praxis → Öffnungszeiten; bei stundenweiser Schließung zeigt die Karte die verbleibenden Sprechzeiten.
- **Google-Beiträge:** aktive Mitteilungen auf Wunsch zusätzlich als Beitrag im Google-Unternehmensprofil, mit Knopf „Mehr erfahren“ zur Homepage.
  Einschalten unter Homepage → Einstellungen → Google-Beiträge; braucht die Google-Verbindung unter Einrichtung → Verbindungen.
- **Angekommen?** Unter Praxis → Öffnungszeiten steht an jeder Schließung, ob sie auf der Homepage steht. Eine gescheiterte Übertragung wiederholt Praxisherz alle 15 Minuten.
- **Öffnungszeiten-Karte** (`[praxisherz_oeffnungszeiten]`): Sprechzeiten, „jetzt geöffnet / Mittagspause / geschlossen“, außerhalb der Sprechzeiten
  der ärztliche Bereitschaftsdienst.
- **Liste der Praxisurlaube** (`[praxisherz_urlaube]`): alle Urlaube der nächsten zwölf Monate ab heute mit Vertretung, z. B. für eine eigene Seite; Zeitraum einstellbar (`monate="6"`).
- **Praxis bewerten:** Knopf auf der Homepage (schwebend oder per Kurzcode `[praxisherz_bewertung]`), der zur anonymen Bewertung des Moduls Fragebogen führt. Dieselbe Bewertung steht als Kachel „Praxis bewerten“ in der Online-Anfrage.
  Einschalten unter Homepage → Einstellungen → „Praxis bewerten“; Fragen und Auswertung stehen im Modul Fragebogen.
- **Stellen und Bewerbungen** (`[praxisherz_stellen]`): offene Stellen aus dem Modul Personal als Liste, je Stelle eine Ansicht mit Angaben für die
  Jobsuche (schema.org JobPosting) und ein Bewerbungsformular mit bis zu drei PDF-Dateien; im Browser verschlüsselt, der Praxisserver holt ab und legt
  die Bewerbung im Modul Personal ab (ab Plugin 0.11.0).
- **Online-Anfrage** (Termin buchen, Rezept, Überweisung, Sonstiges): Kacheln mit Symbol über den schwebenden Knopf auf jeder Seite oder den Kurzcode `[praxisherz_anfrage]`.
  Rezept, eine oder mehrere Überweisungen und Sonstiges lassen sich gemeinsam ankreuzen; Name, Geburtsdatum und Telefon nur einmal, „+ Weiteres Anliegen“
  nach dem Absenden behält sie. Im Telefon wird daraus eine Karte (bei mehreren Anliegen mit Haken je Anliegen). „Termin buchen“ öffnet den unter
  Einstellungen → Online-Anfrage eingetragenen Link der Online-Terminbuchung (z. B. T2med) in einer neuen Seite. Neben dem Akuttermin heißt die Kachel von selbst „Andere Termine“; ein eigener Text bleibt. Beim Kurzcode `[praxisherz_termin]` steht derselbe Link unter „Weiter“.
  Der Browser verschlüsselt die Anfrage (hybrid X25519 + ML-KEM-768, mit älterem Plugin ECDH P-256; AES-256-GCM); WordPress speichert nur Geheimtext, der Praxisserver holt jede Minute ab
  (kein offener Zugang zum Server) und gibt sie verschlüsselt an das Modul **Telefon** (Anliegen „Homepage · Rezept“ usw.). Spamschutz ohne
  Fremddienst: Fangfeld, Mindestzeit mit einmal gültigem Ticket, Rechenaufgabe im Browser, Grenzen je Anschluss und Tag. Einschalten unter
  Homepage → Einstellungen → Online-Anfrage. Anfragen mit fehlerhaften Angaben (z. B. unvollständiges Geburtsdatum) kommen trotzdem an, im Modul Telefon
  mit dem Hinweis, sie zu prüfen; verworfen wird nur Spam, Unlesbares und was ohne Einwilligung kommt – das steht ohne Inhalt unter Einstellungen → Online-Anfrage.
- **Akuttermin online** (ab Plugin 0.16.0): Mit dem Modul **Kalender** nehmen Patienten im Fenster der Online-Anfrage („Ich bin akut krank“) oder auf einer eigenen Seite mit dem Kurzcode `[praxisherz_termin]`
  selbst einen Akuttermin und sagen ihn über den Link in der SMS ab. Eingeschaltet und eingestellt wird im Kalender (Einstellungen → Online buchen); dieses Modul bringt nur die freien Zeiten hin und die Buchungen her.
  Die Zurück-Taste geht einen Schritt zurück, Eingaben bleiben dabei stehen, auch wenn die Zeit gerade weg ist oder die Verbindung kurz abreißt. Der Satz am Pflichthaken ist ein eigener Text
  („Einwilligung beim Akuttermin“), weil auch neue Patienten und Angehörige buchen; wer die Einwilligung der Online-Anfrage geändert hat, prüft auch diesen.
  Der Dienst fragt alle 20 Sekunden nach, bei einer Änderung sofort. Angaben zur Person liegen auf dem Webspace nur verschlüsselt und werden nach dem Abholen gelöscht. Der Webspace braucht InnoDB-Tabellen (üblich);
  fehlen sie oder der Kontakt, ist auf der Homepage nichts buchbar. Den Zustand zeigt Homepage → Einstellungen → Online-Anfrage → „Akuttermin online“.
- **Termin buchen** (ab Plugin 0.19.0): Sind im Kalender weitere Terminarten online, steht im Fenster der Online-Anfrage die Kachel „Termin buchen“. Ihr bisheriger Link zur Terminbuchung bleibt und heißt dann „Andere Termine“.
  **Neue Patienten** (ab Plugin 0.22.0): eigene Kachel „Ich bin neu in der Praxis“, Direktlink `?anfrage=neu`. Unterscheidet der Kalender nach Versicherung oder Besuch im Quartal, fragt die Seite kurz danach.
  **Terminlink:** Der Kalender kann einzelnen Patienten einen Link schicken, auch für Terminarten, die sonst nirgends öffentlich stehen. Er gilt für eine Buchung. Direktlink: `?anfrage=termin`.
- **Akute Beschwerden unter „Sonstiges“** (ab Plugin 0.20.0): Das Formular schlägt den Akuttermin vor; bei Notfallwörtern steht sofort die 112 da.
- **Andere Sprachen und Anmelden am Eingang** (ab Plugin 0.20.0, Vorgabe aus, einzuschalten im Kalender): Englisch, Türkisch, Ukrainisch und Russisch über den Terminformularen, ab Plugin 0.27.0 auch auf der Übersicht und in der Online-Anfrage; eine Seite, auf der sich Patienten per QR-Code vom Aushang anmelden.
- **Ein Code für alle Termine** (ab Plugin 0.26.0): Der QR-Code auf dem Terminzettel aus dem Kalender öffnet dieselbe Seite wie der Link in der SMS. Stehen mehrere Termine darauf, fragt sie zuerst „Welchen Termin?“.
- **Absagen über den Link in der SMS** (ab Plugin 0.17.0) geht auch, wenn Akuttermin und Online-Anfrage ausgeschaltet sind: Der Kalender setzt den Link auch in die SMS zu Terminen, die das Team vergibt.
- **Direktlinks** (ab Plugin 0.16.0), z. B. fürs Google-Unternehmensprofil: `https://www.example.org/?anfrage=akut` öffnet auf der Homepage gleich den Akuttermin, `?anfrage=kontakt` gleich „Sonstiges“ (Nachricht an die
  Praxis). Gibt es das gerade nicht, erscheint die Auswahl; ist beim Akuttermin nichts frei, „Bitte rufen Sie uns an“. Beide Adressen stehen mit „Kopieren“ und „Ansehen“ unter Homepage → Einstellungen →
  Online-Anfrage → „Direktlinks“, aber nur, solange sie etwas öffnen. Eintragen müssen Sie sie bei Google selbst („Buchung“ → „Link hinzufügen“); Google erlaubt nicht, dass Praxisherz das tut.
- **Urlaubshinweis in der Online-Anfrage** (ab Plugin 0.14.0): Ist die Praxis mehrere Tage geschlossen oder beginnt der Urlaub in höchstens drei Tagen, stehen oben im Formular und in der Bestätigung
  der Zeitraum, die Vertretung mit Telefonnummer und der Tag, ab dem sich die Praxis meldet. Die Termine kommen von selbst aus Praxis → Öffnungszeiten, es ist nichts einzustellen.
- **Texte auf der Homepage:** Überschriften, Beschriftungen, Hinweise und Einwilligungstexte stehen unter Homepage → Einstellungen beim jeweiligen Thema (Online-Anfrage, Praxis bewerten, Öffnungszeiten mit Urlaubsliste,
  Stellen und Lehrpraxis), der Platz des Kastens auf der Startseite unter „Verbindung“, vorbelegt mit dem Standardtext und je Text zurücksetzbar (ab Plugin 0.12.0).
  Angaben am Kurzcode gehen vor. In WordPress bleiben nur der Schlüssel, „Signaturschlüssel neu lernen“ und der Schalter für die automatische Aktualisierung.
- **Automatische Aktualisierung des Plugins** (ab Plugin 0.5.0): Meldet WordPress eine ältere Fassung, schickt Praxisherz die neue mit
  (unterschrieben); das Plugin ersetzt nur seine eigenen Dateien. In WordPress unter Einstellungen → Praxisherz-Hinweise abschaltbar.
- **Hinweise:** Schlägt die Übertragung an die Homepage fehl oder steht sie aus, meldet das Modul es in der Seitenleiste und auf der Startseite von Praxisherz.
- Übertragung signiert (HMAC) an das WordPress-Plugin „Praxisherz-Hinweise“, das mitgeliefert wird.
- **Internetadressen aus einer Quelle:** Adresse der Homepage und Terminbuchung kommen aus Einrichtung → Praxisdaten → Internet. Ein eigener Link zur Terminbuchung geht vor und ist als „abweichend“ markiert.

## Was man braucht

- Eine WordPress-Homepage (ab WordPress 5.3, PHP 7.4) mit https und das Plugin „Praxisherz-Hinweise“ (Download auf der Seite „Einstellungen“).

## Einrichten

1. Unter Einrichtung → Module „Homepage“ installieren.
2. Homepage → Einstellungen → Verbindung: Plugin herunterladen und in WordPress installieren, Adresse und Schlüssel eintragen.
   Aktualisierungen des Plugins unterschreibt der Praxisserver von selbst; das Plugin merkt sich dessen Schlüssel bei der ersten Übertragung. Nach einem neu aufgesetzten Praxisserver in WordPress einmal „Signaturschlüssel neu lernen“ anklicken.
3. Mitteilungen anlegen; Öffnungszeiten unter Praxis → Öffnungszeiten pflegen.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Mitteilungen anlegen, ändern, ein- und ausschalten** (`mitteilungen`)

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz. Was sich je Version geändert hat, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
