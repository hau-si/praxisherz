#!/usr/bin/env python3
"""Erklärvideo Praxisherz aus den Bildschirmfotos (erfundene Daten) bauen.
Aufruf: python3 scripts/video-bauen.py [Bilderordner, Standard docs/screenshots] [Ausgabedatei, Standard Praxisherz-Ueberblick.mp4] [--probe]
Benötigt Pillow und ffmpeg. Jede Szene ist eine eigene Datei (gleiche Größe, Bildrate, Encoder), zusammengesetzt mit dem concat-Demuxer."""
import math
import os, subprocess, sys, tempfile
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

W, H, FPS = 1920, 1080, 30
KOPF = 200            # Höhe der Beschriftung oben
RAND = 40
FLAECHE_W, FLAECHE_H = W - 2 * 180, H - KOPF - RAND - 50
BG, TITEL, TEXT, AKZENT = (238, 243, 241), (28, 62, 55), (84, 108, 102), (16, 107, 92)
FONT = '/usr/share/fonts/opentype/inter/'

# (Bild, Titel, Untertitel, Sekunden)
SZENEN = [
    ('@titel', 'Praxisherz', 'Ein Server für die Praxis mit T2med: Kalender, Telefon, Dokumente, Kasse, Fragebogen, Signatur, Sono, Auswertung, Personal, Aufgaben, Qualitätsmanagement, Terminzettel und Homepage. Alle Bilder zeigen erfundene Beispieldaten.', 7),
    ('architektur', 'Basis und Module', 'Die Basis kümmert sich um Anmeldung, Rechte, Sicherung, Updates und Verbindungen; jedes Modul bringt eine Aufgabe der Praxis mit.', 8),
    ('anmelden', 'Eine Anmeldung für alles', 'Passwort, Passkey oder Mitarbeiterkarte; Admins auf Wunsch zusätzlich mit Code aus der App.', 5),
    ('start', 'Startseite: Was ist heute wichtig?', 'Dringendes aus allen Modulen, wer fehlt und was zu tun ist.', 7),
    ('patientenuebersicht', 'Patientenübersicht', 'Alles Offene zu einem Patienten auf einer Seite; ruft er an, steht es oben.', 7),
    ('patienten', 'Verzeichnis: Patienten an einer Stelle', 'Nummern, Wünsche und Einwilligungen für alle Module; die Liste kommt aus T2med.', 6),
    ('recall', 'Recall: an Vorsorge und Impfung erinnern', 'Wer ist dran? Ein Klick schickt die Erinnerung, nur mit Einwilligung.', 6),
    ('hausbesuche', 'Hausbesuche planen', 'Heute, nach Heim und Ort sortiert, mit Dokumentation aus Textbausteinen.', 6),
    ('hausbesuche-handy', 'Hausbesuche unterwegs', 'Am Handy anrufen, Karte öffnen und abhaken.', 6),
    ('notfallruf', 'Notfallruf an alle PCs', 'Eine Sekunde halten: An den anderen PCs erscheint der Raum. Ersetzt nicht den Notruf 112.', 6),
    ('zeiten', 'Öffnungszeiten an einer Stelle', 'Urlaub, Schließungen und Vertretung; Telefonansage, Homepage und Google-Profil übernehmen die Zeiten von selbst.', 7),
    ('aushang', 'Praxisaushang', 'Zu Urlaub und Schließungen entsteht der Aushang als PDF.', 5),
    ('kalender-tag', 'Kalender: der Tag', 'Wer wartet, was ist frei, was hat jemand online gebucht?', 7),
    ('kalender-vergeben', 'Kalender: Termin vergeben', '„In 6 Wochen, vormittags“ anklicken, Zeit wählen, die SMS geht mit.', 7),
    ('kalender-woche', 'Kalender: die Woche', 'Akuttermine, Blutabnahme und eigene Terminarten; freie Zeiten anklicken und vergeben.', 6),
    ('kalender-online-handy', 'Online buchen am Handy', 'Patienten buchen einen freien Termin über die Homepage der Praxis.', 6),
    ('kalender-terminlink-handy', 'Termin über einen Link', 'Die Praxis schickt einen Link, der Patient wählt selbst.', 6),
    ('kalender-warteliste', 'Kalender: Warteliste', 'Wird eine Zeit frei, bieten Sie sie mit einem Klick per SMS an.', 6),
    ('kalender-ausfall', 'Kalender: Arzt fällt aus', 'Alle betroffenen Termine auf einmal absagen, per SMS oder E-Mail.', 6),
    ('kalender-telefonliste', 'Kalender: Telefonliste', 'Wer keine Handynummer hat, wird angerufen; freie Zeiten stehen gleich daneben.', 6),
    ('telefon-vorgaenge', 'Telefon: Anliegen vom Sprachmenü', 'Aufgesprochen, als Text erkannt und als Karte zum Abarbeiten, mit Termin, Rückruf und SMS.', 8),
    ('telefon-rezept', 'Telefon: „SMS: Rezept ist fertig“', 'Ein Klick schickt die Nachricht und erledigt das Anliegen.', 6),
    ('telefon-email', 'Telefon: E-Mails als Anliegen', 'E-Mails von Patienten stehen neben den Anrufen, mit Antwort und Anhängen.', 7),
    ('telefon-anruf', 'Fenster „Anruf“ am PC', 'Wer ruft gerade an? Annehmen, Akte und Übersicht mit einem Klick.', 6),
    ('telefon-anrufe', 'Telefon: Anrufe', 'Wer wartet, wer telefoniert, welches Telefon klingelt – und Wählen per Klick.', 6),
    ('telefon-sprachablauf', 'Telefon: Sprachablauf', 'Der Weg eines Anrufs als Kette von Bausteinen; ein Klick zeigt Zeiten, Texte und Tasten.', 7),
    ('telefon-statistik', 'Telefon: Anrufstatistik', 'Anrufe je Tag, Anliegen und Wartezeiten, ohne Nummern und Namen.', 6),
    ('telefon-anlage', 'Telefon: eigene Telefonanlage', 'Leitungen und Telefone der Praxis in einer Seite; die Anlage läuft auf demselben Server.', 6),
    ('dokumente-start', 'Dokumente: Posteingang', 'Faxe, Scans, E-Mails und KIM an einem Ort, gelesen und zusammengefasst; Dringendes steht oben.', 8),
    ('dokumente-lesen', 'Dokumente: Lesemodus', 'Das Dokument groß, oben die Zusammenfassung; Enter bestätigt und blättert weiter.', 7),
    ('dokumente-antwort', 'Dokumente: auf dem Fax antworten', 'Die Antwort steht direkt auf dem Fax und geht mit einem Klick zurück.', 6),
    ('dokumente-mitteilen', 'Dokumente: Befund mitteilen', 'Dem Patienten per SMS oder E-Mail Bescheid geben, mit festen Texten ohne Befund.', 7),
    ('dokumente-fristen', 'Dokumente: Anfragen mit Frist', 'Anfragen von Kasse, Versicherung oder Amt mit dem Tag, bis zu dem die Antwort nötig ist.', 6),
    ('dokumente-emails', 'Dokumente: E-Mails in Ordnern', 'Die KI schlägt vor, wohin eine E-Mail gehört.', 6),
    ('dokumente-ausgang', 'Dokumente: Fax senden', 'Aus jedem Programm auf den Faxdrucker drucken und den Empfänger aus dem Verzeichnis wählen.', 6),
    ('dokumente-merkblaetter', 'Dokumente: Merkblätter', 'Eigene Merkblätter drucken oder dem Patienten schicken.', 5),
    ('kasse-start', 'Kasse: Rechnungen aus T2med kassieren', 'In T2med auf „vKasse“ drucken, in der Kasse ein Klick: Karte, bar oder Überweisung.', 7),
    ('kasse-igel', 'Kasse: IGeL ohne T2med-Rechnung', 'Leistungen aus der Liste wählen; die GOÄ-Ziffern kommen aus dem amtlichen Verzeichnis.', 6),
    ('kasse-goae', 'IGeL: Endpreis eintragen', 'Die Kasse rechnet den Faktor nach § 5 GOÄ und warnt über dem Schwellenwert.', 7),
    ('weg-der-rechnung', 'Der Weg einer Rechnung', 'Ist der Patient da, wird kassiert. Ist er nicht da, geht die Rechnung per Post über Letterxpress oder als verschlüsselte E-Mail mit Passwort per SMS – so, wie er es gewünscht hat.', 9),
    ('kasse-versand-mail', 'Kasse: Rechnung per E-Mail', 'Verschlüsselt per E-Mail, das Passwort getrennt per SMS.', 6),
    ('kasse-sammelversand', 'Kasse: Sammelversand', 'Mehrere offene Rechnungen anhaken und mit einem Klick verschicken.', 6),
    ('kasse-vorgaenge', 'Kasse: Vorgänge', 'Tag, Woche, Monat, Jahr mit Filtern, Abhaken in T2med und Excel-Liste für die Steuerberatung.', 6),
    ('terminzettel', 'Terminzettel: groß, lesbar, mit QR-Code', 'Die Termine aus T2med groß auf dem Bondrucker, mit einem QR-Code für den Kalender im Handy.', 8),
    ('signatur-vorgaenge', 'Signatur: Unterschrift am Pad', 'IGeL-Vertrag, Aufklärung oder Datenschutz; das PDF kommt in die Akte.', 7),
    ('signatur-editor', 'Signatur: Dokumente selbst gestalten', 'Bausteine wie Text, Patientendaten und Ankreuzfelder; rechts die Vorschau am Pad.', 6),
    ('fragebogen-start', 'Fragebogen: aufs Handy der Patienten', 'QR-Code vom Bondrucker oder Pad, SMS oder E-Mail. Die Antworten werden auf dem Handy verschlüsselt und kommen als PDF in die Akte.', 7),
    ('fragebogen-handy', 'So sieht es der Patient', 'Ein Abschnitt je Seite, mit Unterschrift per Finger.', 6),
    ('fragebogen-warnzeichen', 'Fragebogen: Warnzeichen', 'Was nicht warten kann, steht rot ganz oben, bis es jemand gesehen hat.', 7),
    ('fragebogen-tablet', '„Stimmen Ihre Daten?“ am Tablet', 'Handynummer und E-Mail prüfen lassen, Einwilligung gleich unterschreiben.', 6),
    ('fragebogen-editor', 'Fragebogen: eigene Bögen', 'Fragen aus Bausteinen mit Folgefragen; rechts sehen Sie, was der Patient sieht.', 7),
    ('fragebogen-geri', 'Geri-Assessment', 'Alltag, Aufstehen und Gehen, Stürze und Uhrentest in einem.', 6),
    ('fragebogen-scores', 'Fragebogen: Scores', 'Über 50 Scores zum Einschalten, das Ergebnis kommt mit Verlauf in die Akte.', 6),
    ('sono-start', 'Sono: Ultraschall ohne Abtippen', 'Patient aus T2med auf die Warteliste des Geräts, Bilder zurück in den Netzwerkordner, Befund aus Bausteinen – der Normalbefund ist vorgewählt.', 8),
    ('sono-vergleich', 'Sono: Vergleich', 'Frühere Befunde desselben Patienten stehen direkt darüber.', 6),
    ('sono-befund', 'Sono: Befund als PDF', 'Mit Praxislogo, Messwerten, Beurteilung und Bildern.', 7),
    ('auswertung-start', 'Auswertung: Übersicht', 'Umsatz, Fälle und Fallwerte über acht Quartale, geschätzt mit Zuschlägen – und was zu prüfen ist.', 8),
    ('auswertung-patienten', 'Auswertung: Hinweise je Patient', 'Bei wem fehlt etwas, was passt nicht zusammen? Der Arzt entscheidet.', 7),
    ('auswertung-dmp', 'Auswertung: DMP', 'Wer in diesem Quartal noch dran ist, wird eingeladen oder angerufen.', 7),
    ('auswertung-ziffern', 'Auswertung: Ziffern', 'Jede Ziffer mit Anzahl, Summe und dem Vorjahr.', 6),
    ('auswertung-vergleich', 'Auswertung: Vergleich mit der Fachgruppe', 'Wo liegt die Praxis über dem Durchschnitt, und wie weit ist es bis zur Schwelle?', 7),
    ('auswertung-bescheide', 'Auswertung: Bescheide', 'Nachweise der HZV und Honorarbescheide hineinziehen und mit der eigenen Rechnung vergleichen.', 8),
    ('personal-team', 'Personal: Akte und Gehalt', 'Je Person eine Akte: Vertragsstände, Gehalt nach Tarif mit nächster Stufe, Stundenlohn mit und ohne Urlaub, Sonderzahlung.', 7),
    ('personal-start', 'Personal: Meine Zeit', 'Kommen, Pause und Gehen mit einem Klick, dazu die Woche neben dem Soll.', 6),
    ('personal-dienstplan', 'Personal: Dienstplan', 'Schichten und Arbeitsplätze der Woche; Lücken stehen oben.', 6),
    ('personal-urlaub', 'Personal: Urlaub', 'Plan des Teams mit Feiertagen, Antrag und Genehmigung.', 6),
    ('personal-fristen', 'Personal: Fristen', 'Fortbildungen, Unterweisungen und Gespräche nach Datum, Überfälliges rot.', 6),
    ('personal-bewerbungen', 'Personal: Bewerbungen', 'Von der Homepage oder von Hand, mit Vorlagen für jeden Schritt.', 6),
    ('personal-lehrpraxis', 'Personal: Lehrpraxis', 'Blockpraktikum, Famulatur und PJ als Jahreskalender.', 6),
    ('personal-verbandbuch', 'Personal: Verbandbuch', 'Unfall eintragen, die nächsten Schritte abhaken, bei Bedarf ausdrucken.', 7),
    ('tasks-start', 'Aufgaben: Mein Tag', 'Die Abhakliste für heute: Aufgaben des Arbeitsplatzes und der eigenen Funktionen, mit Kürzel und Uhrzeit.', 6),
    ('tasks-team', 'Aufgaben: Team-Tafel', 'Eine Spalte je Arbeitsplatz: Wer ist wo, was ist erledigt, wo hängt es?', 6),
    ('tasks-ablaeufe', 'Aufgaben: Abläufe', 'Wiederkehrende Abläufe in Schritten, etwa die jährliche Bestellung des Grippeimpfstoffs.', 6),
    ('tasks-bestellung', 'Aufgaben: Bestellung', 'Alle melden per Kachel oder QR-Etikett, was leer wird; daraus entsteht je Lieferant die Bestellliste.', 6),
    ('tasks-vorrat', 'Aufgaben: Vorrat', 'Notfallkoffer und Medikamentenvorrat mit Ablaufdatum; rechtzeitig vorher erscheint die Aufgabe „Nachbestellen“.', 6),
    ('tasks-geraete', 'Aufgaben: Gerätebuch', 'Geräte mit Wartungsintervall, nächster Fälligkeit und Ansprechpartner; Überfälliges steht rot.', 6),
    ('qm-handbuch', 'QM: Handbuch mit Ordnern', 'Freigabe, Prüffrist und Lesestand je Dokument auf einen Blick; Vorschau rechts.', 6),
    ('qm-dokument', 'QM: Lesen und bestätigen', 'Neue Fassungen zeigen die Änderungen markiert; die MFA bestätigt „gelesen und verstanden“.', 6),
    ('qm-kuehlschrank', 'QM: Kühlschrank', 'Temperaturen kommen vom Messgerät, der Monatsnachweis entsteht von selbst.', 8),
    ('qm-fehlerbuch', 'QM: Fehler und Beschwerden', 'Eintragen, besprechen, etwas ändern.', 6),
    ('qm-besprechung', 'QM: Teambesprechung', 'Themen sammeln, gemeinsam mitschreiben, Aufgaben verteilen.', 7),
    ('qm-befragung', 'QM: Patientenbefragung', 'Bewertungen aus dem Wartezimmer und von der Homepage nach Quartalen, mit Zielen und Maßnahmen.', 7),
    ('homepage-mitteilungen', 'Homepage: Mitteilungen', 'Mitteilungen auf der WordPress-Homepage; Urlaub und Vertretung kommen aus den Öffnungszeiten.', 6),
    ('homepage-anfrage', 'Homepage: Online-Anfrage', 'Rezept, Überweisung oder Sonstiges, im Browser verschlüsselt; im Telefon wird daraus ein Anliegen.', 7),
    ('homepage-stellen', 'Homepage: Stellen', 'Offene Stellen und Plätze für Studierende, mit Formular für die Bewerbung.', 6),
    ('starter', 'Arbeitsplätze: ein Paket je PC', 'Der Praxisherz-Agent öffnet Praxisherz aus T2med mit dem aktuellen Patienten und richtet Zertifikat und Drucker ein.', 7),
    ('verbindungen', 'Verbindungen einmal eintragen', 'T2med, E-Mail, KIM, SMS, Briefversand, KI und Netzwerkspeicher; Module bekommen nur, was sie anmelden.', 6),
    ('benutzer', 'Benutzer, Gruppen und Rechte', 'Gruppen sind Rollen mit Rechten je Modul.', 5),
    ('zustaendigkeiten', 'Zuständigkeiten', 'Wer kümmert sich um DMP, Impfungen und Abrechnung, und wer vertritt?', 6),
    ('schutz', 'Schutz prüfen', 'Was ist gut, was sollten Sie ansehen? Der Knopf führt gleich zur Einstellung.', 9),
    ('updates', 'Updates mit Sicherung und Rücksprung', 'Schnappschuss vor jedem Update, bei einem Fehler zurück auf den alten Stand.', 6),
    ('@ende', 'Praxisherz', 'Die Software für die Arztpraxis mit T2med – alles auf einem Server in der Praxis.', 6),
]

def schrift(name, px): return ImageFont.truetype(FONT + name, px)

def umbruch(d, text, font, breite):
    zeilen, zeile = [], ''
    for wort in text.split():
        probe = (zeile + ' ' + wort).strip()
        if d.textlength(probe, font=font) <= breite: zeile = probe
        else: zeilen.append(zeile); zeile = wort
    return zeilen + [zeile]

def herz(d, cx, cy, r):
    """Logo von Praxisherz (wie favicon.svg): Herz mit weißer Pulslinie, Mitte cx/cy, halbe Breite r."""
    k = r / 16
    punkte = [(cx + k * 16 * math.sin(t) ** 3, cy - k * (13 * math.cos(t) - 5 * math.cos(2 * t) - 2 * math.cos(3 * t) - math.cos(4 * t)) - k * 2)
              for t in (i * 2 * math.pi / 200 for i in range(200))]
    d.polygon(punkte, fill=AKZENT + (255,))
    puls = [(-0.6, 0.15), (-0.2, 0.15), (-0.05, -0.2), (0.2, 0.45), (0.35, 0.15), (0.65, 0.15)]
    d.line([(cx + x * r, cy + y * r) for x, y in puls], fill=(255, 255, 255, 255), width=max(3, round(r / 9)), joint='curve')

def kopf(titel, untertitel, gross=False):
    """Beschriftung als RGBA-Bild in voller Größe (oben), unten eine feine Fußzeile."""
    im = Image.new('RGBA', (W, H), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    if gross:
        d.rectangle([0, 0, W, H], fill=BG + (255,))
        herz(d, W // 2, 310, 66)
        d.text((W // 2, 470), titel, font=schrift('Inter-Bold.otf', 96), fill=TITEL + (255,), anchor='mm')
        f = schrift('Inter-Regular.otf', 38)
        for i, z in enumerate(umbruch(d, untertitel, f, 1300)): d.text((W // 2, 570 + i * 54), z, font=f, fill=TEXT + (255,), anchor='mm')
        return im
    d.rectangle([0, 0, W, KOPF], fill=BG + (255,))
    d.rectangle([0, H - 50, W, H], fill=BG + (255,))
    d.rounded_rectangle([180, 38, 180 + 8, 38 + 62], radius=4, fill=AKZENT + (255,))
    d.text((210, 36), titel, font=schrift('Inter-Bold.otf', 52), fill=TITEL + (255,))
    f = schrift('Inter-Regular.otf', 30)
    for i, z in enumerate(umbruch(d, untertitel, f, W - 420)[:2]): d.text((210, 102 + i * 38), z, font=f, fill=TEXT + (255,))
    d.text((W - 180, H - 25), 'Praxisherz · erfundene Beispieldaten', font=schrift('Inter-Regular.otf', 22), fill=TEXT + (255,), anchor='rm')
    return im

def seite(png):
    """Bildschirmfoto auf die Breite der Fläche skalieren (mit feinem Rahmen); Rückgabe: Bild."""
    im = Image.open(png).convert('RGB')
    s = FLAECHE_W / im.width
    if im.width * s > FLAECHE_W: s = FLAECHE_W / im.width
    # Schmale Bilder nicht über 1,35-fach aufblasen
    s = min(s, 1.35)
    return im.resize((round(im.width * s), round(im.height * s)), Image.LANCZOS)

def szene(i, bild, titel, untertitel, sek, ordner, tmp, ziel):
    over = tmp / f'k{i:02d}.png'
    if bild.startswith('@'):
        kopf(titel, untertitel, gross=True).save(over)
        cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'lavfi', '-i', f'color=c=0xeef3f1:s={W}x{H}:r={FPS}:d={sek}', '-i', str(over),
               '-filter_complex', f'[0][1]overlay=format=auto,fade=t=in:st=0:d=0.6,fade=t=out:st={sek - 0.6}:d=0.6,format=yuv420p']
    else:
        kopf(titel, untertitel).save(over)
        s = seite(ordner / f'{bild}.png'); sp = tmp / f's{i:02d}.png'; s.save(sp)
        sichtbar = min(s.height, FLAECHE_H)
        x = (W - s.width) // 2; y = KOPF + (FLAECHE_H - sichtbar) // 2 + 0
        if s.height > FLAECHE_H:
            # Hohe Seiten: langsam von oben nach unten schieben (erste und letzte Sekunde stehen)
            dy = s.height - FLAECHE_H
            pos = f"'if(lt(t,1),0,if(gt(t,{sek - 1}),{dy},{dy}*(t-1)/({sek - 2})))'"
            vor = f"[1]crop={s.width}:{FLAECHE_H}:0:{pos}[b]"
        else:
            vor = f"[1]null[b]"
        cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'lavfi', '-i', f'color=c=0xeef3f1:s={W}x{H}:r={FPS}:d={sek}', '-loop', '1', '-framerate', str(FPS), '-t', str(sek), '-i', str(sp), '-i', str(over),
               '-filter_complex', f'{vor};[0][b]overlay={x}:{y}[c];[c][2]overlay=format=auto,fade=t=in:st=0:d=0.4,fade=t=out:st={sek - 0.4}:d=0.4,format=yuv420p']
    tmpdatei = ziel / f'.szene{i:02d}.tmp.mp4'
    cmd += ['-r', str(FPS), '-c:v', 'libx264', '-crf', '20', '-preset', 'veryfast', '-pix_fmt', 'yuv420p', '-t', str(sek), str(tmpdatei)]
    subprocess.run(cmd, check=True)
    fertig = ziel / f'szene{i:02d}.mp4'; tmpdatei.rename(fertig)
    return fertig

def main():
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    ordner = Path(args[0] if args else 'docs/screenshots'); ausgabe = Path(args[1] if len(args) > 1 else 'Praxisherz-Ueberblick.mp4')
    probe = '--probe' in sys.argv
    with tempfile.TemporaryDirectory() as t, tempfile.TemporaryDirectory() as z:
        tmp, ziel = Path(t), Path(z)
        szenen = SZENEN[:: max(1, len(SZENEN) // 4)] if probe else SZENEN
        dateien = [szene(i, *s, ordner, tmp, ziel) for i, s in enumerate(szenen)]
        liste = ziel / 'liste.txt'; liste.write_text(''.join(f"file '{p}'\n" for p in dateien))
        tmpaus = ausgabe.with_suffix('.tmp.mp4')
        subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', str(liste), '-c', 'copy', '-movflags', '+faststart', str(tmpaus)], check=True)
        tmpaus.rename(ausgabe)
    print(ausgabe, sum(s[3] for s in SZENEN), 'Sekunden')
main()
