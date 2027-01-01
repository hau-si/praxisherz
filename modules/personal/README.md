# Personal – Modul von Praxisherz

Personalakten der Praxis: Vertrag und Gehalt nach Tarif, Fortbildungen und Pflichtnachweise mit Auffrischung, Mitarbeitergespräche, Dokumente und Fristen.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![personal-team](../../docs/screenshots/personal-team.png)

![personal-fristen](../../docs/screenshots/personal-fristen.png)

![personal-start](../../docs/screenshots/personal-start.png)

![personal-zeiten](../../docs/screenshots/personal-zeiten.png)

![personal-urlaub](../../docs/screenshots/personal-urlaub.png)

![personal-dienstplan](../../docs/screenshots/personal-dienstplan.png)

![personal-bewerbungen](../../docs/screenshots/personal-bewerbungen.png)

![personal-lehrpraxis](../../docs/screenshots/personal-lehrpraxis.png)

![personal-verbandbuch](../../docs/screenshots/personal-verbandbuch.png)

## Was es kann

- **Team:** je Person eine Akte mit Stammdaten, Notfallkontakt, Eintritt, Probezeit, Befristung und Austritt.
- **Vertragsstände mit „gültig ab“:** Wochenstunden, Arbeitstage, Urlaubstage, Tätigkeitsgruppe; Erhöhen und Senken bleibt im Verlauf, künftige Stände lassen sich vorab eintragen.
- **Gehalt nach Tarif** (Vorgabe: Tarifvertrag für Medizinische Fachangestellte): Berufsjahr, Stufe, Monatsgehalt bei Teilzeit, Datum und Betrag der nächsten Stufe; auch Ausbildungsvergütung oder frei vereinbartes Gehalt.
- **Beginn der Berufsjahre berechnen:** in den Stammdaten aus der Stufe („Stufe 7 seit …“) oder aus einer Tabelle der Abschnitte (Tätigkeit, Elternzeit,
  Ausbildung, Unterbrechung; je Zeile „zählt ganz / zur Hälfte / nicht“).
- **Urlaub im Vertragsstand:** Standardurlaub, Zuschlag wegen Alter, Zuschlag wegen Behinderung und weitere Urlaubstage einzeln; Rechenzettel Zeile für Zeile, getrennt nach gesetzlichem Mindesturlaub und vertraglichem Zusatzurlaub; Umrechnen und Runden bei Teilzeit, gesetzliche Regeln bei Eintritt oder Austritt im Jahr und für Jugendliche unter 18 Jahren (Hilfe zum Rechnen, nicht rechtlich geprüft).
- **Tarife mit Gültigkeit:** Tabellen je Tarif (MFA; Ärztinnen und Ärzte nach TV-Ärzte/VKA mit den Entgeltgruppen I bis IV) mit „gültig ab“ und „gültig bis“. Eine neue Tabelle fügen Sie aus dem Tarifvertrag ein (im PDF markieren, kopieren, einfügen), prüfen die Vorschau und übernehmen sie. Für TV-Ärzte/VKA sind keine Beträge mitgeliefert.
- **Feiertage** kommen aus Praxis → Öffnungszeiten: an diesen Tagen kostet Urlaub keinen Urlaubstag, das Soll im Stundenkonto ist 0; die Liste steht unter Einstellungen → Urlaub.
- **Rechner:** Stundenlohn mit und ohne Urlaub, je anwesender Stunde, Sonderzahlung (Weihnachtsgeld) nach Tarif, Jahresgehalt, Kosten für die Praxis.
- **Ohne Gehalt:** Für Ärztinnen und Ärzte, die Gesellschafter sind, gibt es den Vertragsstand „ohne Gehalt“ – Stunden, Arbeitstage, Urlaub, Zeiterfassung und Dienstplan mit Arbeitsplätzen bleiben, Beträge führt Praxisherz nicht.
- **Heiligabend und Silvester:** ganzer, halber oder kein Urlaubstag – für die Praxis einstellbar und je Vertragsstand; Vorgabe nach Tarif (TV-Ärzte/VKA: ganzer Tag frei).
- **Gehalt und Kosten:** Übersicht über alle Beschäftigten, mit den Fortbildungskosten des Jahres je Person und als Summe.
- **Fortbildungen und Nachweise** mit Auffrischung (z. B. NäPA, Strahlenschutz, jährliche Unterweisungen); die Arten sind änderbar. Offene Fortbildungen führen aus den Fristen direkt ins Formular „Eintragen“; Zertifikat und Rechnung legen Sie als PDF am Eintrag ab (sie erscheinen auch unter „Dokumente“). Einträge lassen sich ändern; Fortbildungstage aus dem Urlaubsplan ohne Eintrag werden angeboten und mit einem Klick übernommen; ein Stunden-Soll je Jahr zeigt „Ist von Soll“. Unter Team → Fortbildungen steht je Person und Art, was fehlt oder fällig ist (Übersicht zum Drucken); eine Unterweisung lässt sich für mehrere Personen auf einmal eintragen; jede Person druckt ihren Fortbildungsnachweis fürs Jahr und meldet besuchte Fortbildungen selbst mit Zertifikat – sie zählen nach Bestätigung durch die Leitung.
- **Qualifikationen für Hausbesuche:** in den Stammdaten bei MFA die Genehmigung als NäPa, VERAH und Telemedizin, bei Ärztinnen und Ärzten Geriatrie und Palliativmedizin. Praxisherz bekommt sie mit dem Anmeldenamen für Hausbesuche und Ziffernvorschläge; die Person sieht ihre Angaben unter „Meine Zeit“.
- **Mitarbeitergespräche** mit Vorlagen je Art (Leitfragen für Jahres-, Probezeit-, Feedback-, Gehalts-, Rückkehr-, Kritik- und Ausbildungsgespräch; Inhalt verschlüsselt gespeichert) und **Dokumente** als PDF, nach Art geordnet, umbenennbar, mit Suchfeld; ein PDF lässt sich auch nachträglich einem Fortbildungseintrag zuordnen. Das unterschriebene Gesprächsprotokoll liegt als PDF am Gespräch (sichtbar nur mit dem Recht für Gespräche).
- **Fristen** nach Datum (änderbar), auf Wunsch einmal am Tag per E-Mail an die Praxisleitung; Hinweise auf der Startseite von Praxisherz.
- **Ausbildungsweg** (Team → Ausbildung, sobald jemand als „Auszubildende/r“ beschäftigt ist; eigenes Recht): links die Bereiche mit „im Plan“ oder „hinter Plan“, rechts die Kompetenzen. Ein Klick zeichnet die nächste von vier Stufen ab
  (gezeigt, mit Hilfe, unter Aufsicht, selbstständig), mit Name und Datum; die letzte Stufe lässt sich zurücknehmen. Der Plan gilt für alle Auszubildenden und ist frei änderbar. Mitgeliefert ist ein Vorschlag, kein amtlicher Ausbildungsrahmenplan:
  Sie prüfen und übernehmen ihn einmal, vorher lässt sich nichts abzeichnen. Die Person sieht ihren Stand unter „Meine Zeit“; der Zeitplan über drei Jahre lässt sich drucken. Das Berichtsheft ersetzt er nicht.
- **Weitere Anträge** (Urlaub → Weitere Anträge): Arbeitskleidung, Fahrtkosten und Arzttermin beantragen; es entscheidet, wer Urlaub genehmigt. Beim Arzttermin gibt es kein Feld für den Grund. Ausgezahlt oder im Dienstplan geändert wird dadurch nichts.
  Nach der Entscheidung löscht Praxisherz den Antrag von selbst (Vorgabe ein Jahr, einstellbar unter Einrichtung → Übersichten).
- **Checklisten Einarbeitung und Austritt:** ein Klick in den Stammdaten legt den Einarbeitungsplan (Onboarding) oder die Austritts-Checkliste als Fristen an (Datum aus dem Abstand zum Eintritt bzw. Austritt); einzelne Punkte hakt die Person selbst unter „Mein Bereich“ ab. Die Punkte sind unter Einstellungen → Checklisten anpassbar.
- **Arbeitszeugnis:** Reiter „Zeugnis“ in der Akte – Arbeits-, Zwischen- oder Ausbildungszeugnis aus Klickvorlagen je Abschnitt (sehr gut, gut, befriedigend) in der üblichen Zeugnissprache, Fortbildungen des Zeitraums auf Wunsch genannt, Text vor dem Drucken frei änderbar. Nur eine Hilfe beim Formulieren, nicht rechtlich geprüft.
- **Ausstempeln vergessen:** Nach der Anmeldung (als Leiste) und oben auf „Meine Zeit“ steht zum Beispiel „Gestern nicht ausgestempelt, Dienstende war 17:00.“ – ein Tipp auf „17:00 stimmt“ trägt es ein
  oder beantragt es, je nach Einstellung der Praxis. Der Vorschlag kommt nur aus dem veröffentlichten Dienstplan; ohne ihn tragen Sie die Uhrzeit ein. Auch ganze Tage ohne Stempel der letzten zwei
  Wochen stehen dort. Von selbst wird nie etwas eingetragen; Grund und Herkunft stehen im Protokoll.
- **Nach dem Ausstempeln** verlangt die Mitarbeiterkarte wieder das Passwort, für Praxisherz und für T2med; vergisst es jemand, zwei Stunden nach dem letzten Dienst im veröffentlichten Dienstplan (Einrichtung → Sicherheit → Karten).
- **Meine Zeit:** Stempeluhr (Kommen, Pause, Gehen), eigene Woche mit Ist und Soll, eigene Zeiten des Monats; dazu der eigene Vertrag, die eigenen Fortbildungen und was ansteht.
- **Zeiterfassung:** Nachfrage beim An- und Abmelden, pauschale Umkleidezeit, Pflichtpausen werden ergänzt und markiert, Warnungen (10 Stunden, Ruhezeit, 48 Stunden je Woche, fehlende Abmeldung),
  Korrektur und Nachtrag nur mit Grund und Protokoll, Übersicht für die Praxisleitung, Monat als Tabelle (CSV) für das Lohnbüro, Terminal für einen Chip-Leser; auf Wunsch stempelt die erste Anmeldung mit der Mitarbeiterkarte am Tag den Arbeitsbeginn von selbst, „Pause beginnen“ und „Ausstempeln“ stehen dann auf dem Sichtschutz des PCs, und das Auflegen der Karte beendet die Pause; an einem PC mit Kartenleser und Praxisherz-Agent stempelt auch die Mitarbeiterkarte (auflegen = Kommen bzw. Gehen, Bestätigung mit Ton am Bildschirm).
- **Stellen und Bewerbungen** (Team → Bewerbungen, Recht „Stellen ausschreiben und Bewerbungen bearbeiten“): Stellen aus Vorlagen ausschreiben, auf
  Wunsch auf der Homepage (Modul Homepage) und als Text für Jobbörsen; Bewerbungen mit Unterlagen, Schritten (Eingang, Gespräch, Probearbeiten, Angebot,
  Eingestellt), E-Mail aus Vorlagen, Notiz und Sternen; „Einstellen“ legt die Personalakte an. Absagen werden nach sechs Monaten gelöscht (einstellbar unter Einrichtung → Übersichten kürzer, nie länger: So steht es im Einwilligungstext).
- **Schweigepflicht und Datenschutz am Pad:** Knopf in der Personalakte (Dokumente) und bei Praktikanten; mit dem Modul Signatur wird die Erklärung am Pad unterschrieben und landet als PDF in der Akte.
- **Praktikanten im Urlaubsplan:** zuschaltbar als eigene Zeilen (Recht „Akten pflegen“), zählen nicht zur Besetzung.
- **Abwesenheiten für andere Module:** Dokumente und Telefon erfahren nur, wer an welchem Tag fehlt (Anmeldename, nie der Grund) – für Vertretung, Rückfragen an Ärzte und liegen gebliebene Anliegen. Der Kalender erfährt außerdem, ob jemand nur vormittags oder nachmittags fehlt und an welchen Tagen die Mindestbesetzung unterschritten ist (nur genehmigte Abwesenheiten, bis zu drei Monate voraus).
- **Verbandbuch:** Nach einem Unfall im Team (Nadelstich, Schnitt, Sturz, Spritzer ins Auge, Anderes) trägt jede Person mit Zugang ihn für sich oder jemand anderen ein: wer, wann, wo, wie, welche Verletzung,
  was getan wurde, wer geholfen hat, Zeugen. Daneben stehen die nächsten Schritte, die Ihre Praxis je Unfallart festlegt (Einstellungen → Verbandbuch, mit Telefonnummer und Tag); offene Schritte erinnern auf der
  Startseite, ohne zu verraten, worum es geht. Einträge liegen verschlüsselt, jede Person sieht nur ihre eigenen, alle nur mit einem eigenen Recht. Nach dem Speichern lässt sich nichts ändern, nur ergänzen (mit Name und
  Zeit). Ausdruck als Formular; nach der Löschfrist (Vorgabe und Mindestwert fünf Jahre, einstellbar unter Einrichtung → Übersichten) löscht Praxisherz den Eintrag von selbst. Mitgeliefert sind nur allgemeine Schritte (Meldewege, keine medizinische Anweisung).
- **Lehrpraxis – Anmeldung per Fragebogen:** Mit dem Modul Fragebogen (Muster „Anmeldung Lehrpraxis“) wählen Bewerber freie Wochen selbst; die Anfrage erscheint unter Team → Lehrpraxis und wird dort bestätigt.
- **Lehrpraxis** (Team → Lehrpraxis): Blockpraktikum, Famulatur und PJ getrennt von den Personalakten planen – Kalender mit Praxisurlaub und belegten Zeiten, Höchstzahl gleichzeitig (Vorgabe 1), gesperrte Zeiträume, Zusage mit Praxisinfos per E-Mail, Bewertungsbogen und Rechnung als PDF, Archiv mit Name, Kontakt, Zeitraum und Universität. Praktikantinnen und Praktikanten stempeln nicht und stehen nicht im Dienstplan.
  Von selbst gelöscht wird samt allen Dokumenten: nach einer Zusage 10 Jahre (Vorgabe und Mindestwert) nach dem Ende des letzten Zeitraums (bei einer Rechnung frühestens 10 Jahre nach dem Hochladen); Bewerbungen über Homepage oder Fragebogen
  ohne Zusage so lange wie andere Bewerbungen (Vorgabe 6 Monate) nach der Absage bzw. nach dem gewünschten Zeitraum, ohne Zeitraum 1 Jahr nach dem Eingang. Das Datum steht an der Person. Von Hand Eingetragene ohne geplanten oder geleisteten Zeitraum bleiben.
- **Protokoll und Rohbuchungen:** Jeder Stempel (Kommen, Gehen, Pause) bleibt sekundengenau und unveränderlich erhalten, jede Korrektur steht mit Grund im Protokoll. Beides ist mit Prüfsummen verkettet (nachträgliche Eingriffe fallen auf), je Monat als Tabelle herunterzuladen und bleibt auch nach dem Löschen einer Akte bis zum Ende der Aufbewahrungsfrist.
- **Monatsabschluss:** Nach dem Monatsende bestätigt jede Person ihre Zeiten, die Praxisleitung schließt den Monat ab; danach sind die Zeiten gesperrt (wieder öffnen nur durch die Leitung, mit Vermerk).
  Dazu ein **Arbeitszeitnachweis** je Person zum Drucken und eine **Tabelle fürs Lohnbüro** (Stunden, Urlaubs- und Krankheitstage, Sonntags-, Feiertags- und Nachtstunden, ausgezahlte Überstunden).
- **Auffälligkeiten:** Liste für die Praxisleitung – zu lange Tage, fehlende oder zu späte Pause, Ruhezeit, 48 Stunden je Woche, Arbeitstage ohne Zeit, Minijob (Aufzeichnung binnen sieben Tagen),
  Sonn- und Feiertagsarbeit ohne Ersatztag, Schutzzeit (Schwangerschaft, Stillzeit), Krankheit ohne vermerkte Bescheinigung oder länger als sechs Wochen. Praxisherz meldet nur; es ersetzt keine rechtliche Prüfung.
- **Pausenregel und Löschfrist:** Eine fehlende Pflichtpause wird abgezogen oder nur gemeldet (Einstellung); Arbeitszeiten bleiben gespeichert, bis ein Admin unter Einrichtung → Übersichten eine Löschfrist (mindestens zwei Jahre) wählt.
- **Stundenlohn:** Statt eines Monatsgehalts kann ein Vertragsstand einen Stundenlohn haben; bezahlt werden die gearbeiteten Stunden (Betrag in der Tabelle fürs Lohnbüro), mit Hinweis auf den gesetzlichen Mindestlohn.
- **Gestempelt und gewertet:** Je Tag steht die gestempelte und die gewertete Zeit; ein Klick zeigt den Rechenweg. Zeitmodelle legen fest, ab wann und bis wann Arbeitszeit zählt (z. B. erst ab 7 Uhr); Zeit außerhalb zählt, wenn die Praxisleitung sie als Überstunden freigibt.

- **Urlaub:** Urlaubsplan des Teams für Woche, Monat oder Jahr (krank in Rot), Hinweis auf verfallenden Resturlaub mit Bestätigung in der Akte (ohne festgehaltenen Hinweis verfällt der Rest nicht, einstellbar), „Mein Jahr“, Antrag und Genehmigung (auch halbe Tage; beim Genehmigen Warnung, wenn die Urlaubstage nicht reichen oder die Mindestbesetzung unterschritten wäre), Urlaubssperren (Zeiträume, in denen niemand oder eine Berufsgruppe keinen Urlaub beantragen kann), Krank, Fortbildung, Berufsschule, Sonderurlaub und Freizeitausgleich (FZA), Kalender im Antrag mit markiertem Zeitraum, Anträge mit Monats- oder Jahresübersicht (beantragte Tage hervorgehoben), Urlaub bei Teilzeit automatisch umgerechnet (mit Rundung, Zusatzurlaub ab Alter und bei Schwerbehinderung), Urlaubskonto je Jahr mit Rest und Verfall, Praxisurlaub aus Praxis → Öffnungszeiten auf Wunsch bei allen als Urlaub eingetragen (bei Teilzeit nur an den Arbeitstagen), Feiertage aus Praxis → Öffnungszeiten kosten nie einen Urlaubstag; für Heiligabend und Silvester ist einstellbar, ob sie einen ganzen, einen halben oder keinen Urlaubstag kosten.
  Mindestbesetzung (insgesamt und je Berufsgruppe). Feiertage und Schließtage kommen aus Praxis → Öffnungszeiten.
- **Stundenkonto:** gestempelte Zeit gegen das Soll aus dem Vertrag, je Monat mit laufendem Stand; Startwert, Auszahlung und Korrektur als Buchung mit Grund.
- **Dienstplan bedienen:** Tag antippen und in der Karte daneben Schicht, Arbeitsplatz oder „Krank“, „Urlaub“, „Fortbildung“ mit einem Klick wählen; Dienste auf einen anderen Tag oder eine andere
  Person ziehen (Maus, Finger gedrückt halten, oder Alt + Pfeil und dann Enter). Ist das Feld belegt, fragt der Plan: tauschen oder dazulegen (höchstens drei Dienste am Tag). Vor zu kurzer Ruhezeit, zu vielen Stunden oder
  einem halben freien Tag wird vorher gewarnt; Abwesenheit und Schließtage sind gesperrt. Jede Änderung lässt sich mit „Rückgängig“ (30 Minuten) genau zurücknehmen. Alles geht auch ohne JavaScript.
- **Lücken und Ausfall:** über dem Plan stehen unbesetzte Arbeitsplätze, eine unterschrittene Mindestbesetzung und Dienste, die durch eine Abwesenheit frei wurden – auch die anderer Wochen. Je Lücke schlägt
  der Plan vor, wer frei ist und passt (Berufsgruppe, Stunden laut Vertrag, Ruhezeit, nötige Pause, Jugendschutz); ist niemand frei, wen man verlängern oder umsetzen kann. Niemand wird angeschrieben. Kolleginnen und
  Kollegen sehen nur „abwesend“. Welche Arbeitsplätze gemeldet werden: Einstellungen → Arbeitsplätze und Lücken.
- **Zum Einspringen fragen (ausgeschaltet, Einstellungen → Dienstplan):** neben jedem Vorschlag steht dann „Fragen“. Die Person bekommt eine SMS oder E-Mail mit Tag, Uhrzeit und Arbeitsplatz – nie, wer fehlt – und
  antwortet mit einem Tipp über den Link (Modul Fragebogen mit Briefkasten) oder in Praxisherz. Eingetragen wird erst, wenn Sie den Namen antippen; danach bekommen alle Gefragten Bescheid.
- **Dienstplan und Öffnungszeiten:** Unter dem Wochentag stehen Feiertag, Schließung, geschlossene Stunden und Sonderöffnung; ein Samstag mit Sonderöffnung erscheint von selbst. Dienste ändert Praxisherz deshalb nie.
- **Dienstplan:** in der Woche je Dienst nur Schicht und Arbeitsplatz (Farbe = Arbeitsplatz; ohne feste Schicht die Uhrzeit), genaue Zeiten beim Zeigen, in der Tageskarte und in der Tagesansicht mit Zeitleiste, Pausen und der Zahl der Anwesenden
- **Dienstplan:** Warnung bei zu kurzer Ruhezeit (unter 11 Stunden), mehr als 10 Stunden am Tag oder 48 Stunden in der Woche (unter 18: 12, 8 und 40 Stunden), auch vor dem Bestätigen eines Tauschs; Woche nach Personen oder nach Arbeitsplätzen, Schichten und freie Uhrzeiten, Entwurf und Veröffentlichen, Vorwoche kopieren, mehrere Musterwochen
  (z. B. „Normal“ und „Unterbesetzt“; auch als Wechsel über mehrere Wochen, der sich wiederholt), Schichten für alle oder je Person, Tauschwunsch mit Bestätigung. Feste Stunden je Wochentag im Vertrag; das Wochensoll bleibt beim Tauschen gleich.
  Der eingetragene Arbeitsplatz gilt im Modul Aufgaben als Arbeitsplatz des Tages.
- **Standarddienstplan:** Eine Musterwoche lässt sich als „Standard“ wählen (Einstellungen → Dienstplan → Musterwochen). Sie gilt in Wochen ohne veröffentlichten Dienstplan; genehmigter Urlaub, Feiertage und
  Schließungen sind abgezogen. Das Modul Kalender erfährt daraus und aus dem veröffentlichten Plan, wie viele Personen wann an welchem Arbeitsplatz eingeteilt sind – nur Zahlen, keine Namen. In den Dienstplan trägt der Standard nichts ein.
- **Korrekturen mit Freigabe:** Eigene Zeiten korrigiert man per Antrag; die Praxisleitung gibt frei oder lehnt ab. Bis wann es ohne Freigabe geht, ist einstellbar.

## Was man braucht

- Nichts außer der Basis (für die Zeiterfassung ab 0.22.0-beta.128); wer mit Chips stempeln möchte: ein Lesegerät, das sich wie eine Tastatur verhält, an einem Rechner am Eingang. Wer mit der Mitarbeiterkarte stempeln möchte: Kartenanmeldung der Basis (Einrichtung → Sicherheit → Karten, ab Basis 0.22.0-beta.197) mit Kartenleser und Praxisherz-Agent am PC; „Pause beginnen“ und „Ausstempeln“ auf dem Sichtschutz ab Basis 0.22.0-beta.199. Für die Erinnerung per E-Mail die E-Mail-Verbindung der Basis (Einrichtung → Verbindungen).

## Einrichten

1. Unter Einrichtung → Module „Personal“ installieren.
2. Unter Einrichtung → Benutzer und Gruppen die Rechte vergeben (siehe unten).
3. Unter Personal → Einstellungen → Tarif die Tabelle einmal mit dem Tarifvertrag Ihrer Ärztekammer vergleichen.
4. Unter Personal → Team die Akten anlegen, jeweils das Konto in Praxisherz wählen und den ersten Vertragsstand eintragen.
5. Auf Wunsch unter Einstellungen → Erinnerungen die E-Mail-Adresse der Praxisleitung eintragen.
6. Unter Einstellungen → Zeiterfassung die Umkleidezeit und das Nachfragen einstellen. Stempeln kann, wer eine Akte mit verknüpftem Konto hat.
7. Für den Urlaub: unter Praxis → Öffnungszeiten → Einstellungen → Feiertage das Bundesland wählen; im Vertragsstand jeder Person die Arbeitstage anhaken; unter Personal → Urlaub → Übersicht
   bei jedem Namen den Rest aus dem Vorjahr eintragen. Unter Einstellungen → Urlaub den Verfallstag, unter Einstellungen → Mindestbesetzung die nötigen Personen und – wenn gewünscht – unter Einstellungen → Stundenkonto den Stichtag setzen
   und vorhandene Plus- oder Minusstunden je Person als Buchung „Startwert“ eintragen.

8. Für den Dienstplan: im Vertragsstand die festen Stunden je Wochentag eintragen; unter Einstellungen → Dienstplan die Schichten anlegen und unter „Arbeitsplätze und Lücken“ Arbeitsplätze abwählen, die nicht jeden Tag besetzt sein müssen; das Recht für den Dienstplan vergeben.
   Arbeitsplätze sind die Bereiche der Praxis (Einrichtung → Arbeitsplätze → Bereiche); das Modul Aufgaben ist dafür nicht nötig.
9. Unter Einstellungen → Zeiterfassung wählen, bis wann eine eigene Korrektur ohne Freigabe gilt (Vorgabe: in der laufenden Woche).
10. Unter Einstellungen → Zeitmodelle bei Bedarf einen Rahmen anlegen (z. B. „zählt frühestens ab 07:00“) und als Vorgabe wählen; Ausnahmen je Person in der Akte im Reiter „Zeiten“.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Den eigenen Bereich sehen und Arbeitszeit stempeln** (`eigenes`, für die MFA vorgewählt)
- **Personalakten anlegen und pflegen, Dokumente, Fristen und Erinnerungen** (`akte`)
- **Verträge, Gehalt, Tarif und Kosten sehen und ändern** (`gehalt`)
- **Mitarbeitergespräche lesen und eintragen, Gesprächsprotokolle ablegen und öffnen** (`gespraeche`)
- **Fortbildungen, Unterweisungen und Nachweise aller eintragen, Meldungen bestätigen** (`fortbildungen`)
- **Stellen ausschreiben und Bewerbungen bearbeiten** (`bewerbungen`)
- **Arbeitszeiten aller sehen, korrigieren, Korrekturen freigeben** (`zeiten`)
- **Urlaub und weitere Anträge genehmigen, Abwesenheiten und Stundenkonten führen** (`urlaub`)
- **Ausbildungsplan pflegen und Stufen der Auszubildenden abzeichnen** (`ausbildung`, nicht vorgewählt; genügt für sich allein, ohne Einblick in Akten. Die eigene Ausbildung kann niemand selbst abzeichnen)
- **Dienstplan schreiben, veröffentlichen und Tausch bestätigen** (`dienstplan`)
- **Verbandbuch – alle Einträge sehen und nächste Schritte festlegen** (`verbandbuch`, nicht vorgewählt; eintragen und die eigenen Einträge sehen dürfen alle mit Zugang)
- **Stempel-Terminal bedienen** (`terminal`, für das Konto am Rechner mit dem Chip- oder Kartenleser)

## Stand

Alle vier Stufen sind gebaut (Akte und Gehalt, Zeiterfassung, Urlaub mit Stundenkonto, Dienstplan). Im Praxisalltag erprobt und im produktiven Einsatz, aber nicht arbeitsrechtlich geprüft.
Die Regeln der Zeiterfassung, des Urlaubs und des Stundenkontos sind nicht rechtlich geprüft, ebenso das Verbandbuch und seine mitgelieferten Schritte (bitte mit Betriebsarzt oder Berufsgenossenschaft abstimmen). Die Tarifzahlen sind nicht am Vertragstext geprüft; der Rechner ersetzt nicht die Abrechnung des Lohnbüros.
