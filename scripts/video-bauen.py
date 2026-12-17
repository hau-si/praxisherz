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
    ('@titel', 'Praxisherz', 'Ein Server für die Praxis mit T2med: Kasse, Terminzettel, Signatur, Sono, Qualitätsmanagement, Aufgaben, Personal, Fragebogen, Telefon, Dokumente mit Fax und Homepage. Alle Bilder zeigen erfundene Beispieldaten.', 6),
    ('architektur', 'Basis und Module', 'Die Basis kümmert sich um Anmeldung, Rechte, Sicherung, Updates und Verbindungen; jedes Modul bringt eine Aufgabe der Praxis mit.', 7),
    ('anmelden', 'Eine Anmeldung für alle Module', 'Passwort oder Passkey; Admins zusätzlich mit Code aus der Authenticator-App.', 6),
    ('konto', 'Mein Konto', 'Eigene Farbe am Avatar, Passkeys, Handynummer und E-Mail – jede Person pflegt ihre Angaben selbst.', 6),
    ('start', 'Start: Einrichtung und Server-Zustand', 'Was noch zu tun ist, dazu Prozessor, Speicher, Festplatte und Laufzeit des Servers.', 7),
    ('einrichtung', 'Einrichtungs-Überblick', 'Jeder Schritt zeigt, wo er erledigt wird: im Webfenster, am Arbeitsplatz oder im Router.', 8),
    ('starter', 'Arbeitsplätze: ein Paket je PC', 'Der Praxisherz-Agent öffnet die Module aus T2med mit dem aktuellen Patienten und richtet Zertifikat und Drucker selbst ein.', 8),
    ('verbindungen', 'Verbindungen einmal eintragen', 'T2med, E-Mail, SMS, Letterxpress und der Netzwerkspeicher; Module bekommen nur, was sie anmelden.', 7),
    ('zeiten', 'Öffnungszeiten an einer Stelle', 'Kalender mit Urlaub, Schließungen und Vertretung; Telefonansage, Homepage und Google-Profil übernehmen die Zeiten von selbst.', 8),
    ('patienten', 'Patienten an einer Stelle', 'Telefonbuch, Kontakte und Versandwünsche für alle Module; Liste aus T2med einlesen, Einwilligung in den E-Mail-Versand festhalten.', 7),
    ('feiertage', 'Feiertage je Bundesland', 'Gesetzliche und regionale Feiertage einzeln an oder ab; sie gelten auch für Urlaub und Dienstplan.', 6),
    ('bereitschaftsdienst', 'Bereitschaftsdienst und Vertretungspraxen', 'Dienste und Vertretungen einmal eintragen – für Aushang, Homepage und Telefonansage.', 6),
    ('aushang', 'Praxisaushang', 'Zu Urlaub und Schließungen entsteht der Aushang als PDF, mit Vertretungspraxen und Notfallnummern.', 6),
    ('karten', 'Anmelden mit Mitarbeiterkarte', 'Karte auflegen: angemeldet. Karte abnehmen: abgemeldet, auf Wunsch mit Sperre oder Sichtschutz.', 6),
    ('kasse-start', 'Kasse: Rechnungen aus T2med kassieren', 'In T2med auf „vKasse“ drucken, in der Kasse ein Klick: Karte, bar oder Überweisung.', 8),
    ('kasse-vorgaenge', 'Kasse: Vorgänge', 'Tag, Woche, Monat, Jahr mit Filtern, Abhaken in T2med und Excel-Liste für die Steuerberatung.', 8),
    ('kasse-versand-mail', 'Kasse: Rechnung per E-Mail', 'Die Rechnung geht verschlüsselt per E-Mail, das Passwort getrennt per SMS – so, wie der Patient es gewählt hat.', 8),
    ('kasse-versand-post', 'Kasse: Rechnung per Post', 'Per Post über Letterxpress, auf Wunsch mit Duplikat; die Wahl des Patienten kommt aus Fragebogen oder Unterschriftenpad.', 7),
    ('kasse-sammelversand', 'Kasse: Sammelversand', 'Mehrere offene Rechnungen anhaken und mit einem Klick verschicken, mit Rückfrage und Zahlen je Weg.', 7),
    ('weg-der-rechnung', 'Der Weg einer Rechnung', 'Ist der Patient da, wird kassiert. Ist er nicht da, geht die Rechnung per Post über Letterxpress oder als verschlüsselte E-Mail mit Passwort per SMS – so, wie er es gewünscht hat.', 11),
    ('kasse-igel', 'Kasse: IGeL ohne T2med-Rechnung', 'Leistungen aus der Liste wählen, Name und Geburtsdatum sind optional; die GOÄ-Ziffern kommen aus dem amtlichen Verzeichnis.', 9),
    ('kasse-goae', 'IGeL: Endpreis eintragen, Faktor wird errechnet', 'Ziffer wählen, gewünschten Endbetrag angeben: Die Kasse rechnet den Faktor nach § 5 GOÄ und warnt über dem Schwellenwert.', 10),
    ('kasse-ablage', 'Kasse: PDF im Netzwerkordner', 'Jede gedruckte oder bezahlte Rechnung landet als PDF im Ordner, zum Beispiel Rechnungen/2026. Fehlende Ordner legt Praxisherz selbst an.', 8),
    ('kasse-einstellungen', 'Kasse: Einstellungen', 'Bereiche links, Rotes zuerst. Nur Admins sehen Schlüssel und Zugangsdaten.', 7),
    ('terminzettel', 'Terminzettel: groß, lesbar, mit QR-Code', 'Der Zettel aus T2med ist klein und ohne QR-Code. Hier steht er groß auf dem Bondrucker, mit Kalender-QR je Termin.', 10),
    ('signatur-vorgaenge', 'Signatur: Vorgang anlegen', 'IGeL-Vertrag, Aufklärung oder Datenschutz am Unterschriftenpad; der Patient wird aus T2med übernommen.', 8),
    ('signatur-pads', 'Signatur: Unterschriftenpads', 'Ein Pad je Arbeitsplatz als feste Zeile, Pad im Netzwerk suchen und Anleitung für das Servicemenü von Delta und Alpha.', 10),
    ('signatur-software', 'Signatur: Pad-Software von signotec', 'Die Bibliotheken liefern wir nicht mit: ZIP hochladen, danach steht „erledigt“.', 8),
    ('signatur-editor', 'Signatur: Dokumente selbst gestalten', 'Bausteine wie Text, Patientendaten, Ankreuzfelder und Bilder; rechts die Vorschau, wie das Pad das Dokument zeigt.', 9),
    ('qm-lesemappe', 'QM: Meine Lesemappe', 'Was mir zur Kenntnis vorgelegt wurde, mit Frist; Überfälliges steht rot. Suche nach Namensschnipseln und Tags.', 8),
    ('qm-handbuch', 'QM: Handbuch mit Ordnern und Tags', 'Freigabe, Prüffrist und Lesestand je Dokument auf einen Blick; Vorschau rechts.', 8),
    ('qm-dokument', 'QM: Lesen und bestätigen', 'Neue Fassungen zeigen die Änderungen markiert; die MFA bestätigt „gelesen und verstanden“.', 8),
    ('qm-editor', 'QM: Einfacher Editor', 'Überschriften, Listen, Checklisten, Tabellen und Bilder. Gültig wird ein Dokument erst durch das Vidieren.', 8),
    ('qm-import', 'QM: Musterdokumente übernehmen', 'Word-Dateien, zum Beispiel die QEP-Muster der KBV, samt Ordnern als Entwürfe übernehmen.', 7),
    ('qm-befragung', 'QM: Patientenbefragung', 'Anonyme Bewertungen aus dem Wartezimmer und von der Homepage als Quartalsbericht, mit Zielen und Maßnahmen.', 9),
    ('sono-start', 'Sono: Ultraschall ohne Abtippen', 'Patient aus T2med auf die Warteliste des Geräts, Bilder zurück in den Netzwerkordner, Befund aus Bausteinen – der Normalbefund ist vorgewählt.', 8),
    ('sono-vergleich', 'Sono: Vergleich mit Voruntersuchungen', 'Frühere Befunde desselben Patienten stehen daneben; offene Untersuchungen übernehmen den Vorbefund als Vorschlag.', 8),
    ('sono-bausteine', 'Sono: Bausteine als Tabelle', 'Befundtexte je Organ, mit Normalbefund, Auffälligkeiten, Diagnose und Seitenangabe – zum Ziehen und Ordnen.', 7),
    ('sono-geraete', 'Sono: Geräte und Arbeitsplätze', 'Mehrere Ultraschallgeräte, je Gerät eine Warteliste; Messwerte vom Gerät werden zugeordnet.', 7),
    ('sono-befund', 'Sono: Befund als PDF', 'Mit Praxislogo, Messwerten, Beurteilung und Bildern – dazu Eintrag, Diagnosen und Leistung in der T2med-Akte.', 7),
    ('personal-team', 'Personal: Akte und Gehalt', 'Je Person eine Akte: Vertragsstände, Gehalt nach Tarif mit nächster Stufe, Stundenlohn mit und ohne Urlaub, Sonderzahlung.', 8),
    ('personal-start', 'Personal: Meine Zeit', 'Kommen, Pause und Gehen mit einem Klick. Vergessene Pausen werden ergänzt und markiert, die Woche steht neben dem Soll.', 7),
    ('personal-zeiten', 'Personal: Zeiten des Teams', 'Wer ist da, wer hat Pause, wo fehlt eine Abmeldung; Korrekturen der Mitarbeiter warten auf Freigabe.', 7),
    ('personal-urlaub', 'Personal: Urlaub', 'Monatsplan des Teams mit Feiertagen und Schließtagen, Antrag und Genehmigung, Urlaubskonto und Stundenkonto.', 7),
    ('personal-dienstplan', 'Personal: Dienstplan', 'Die Woche nach Personen oder Arbeitsplätzen, mit Schichten, Musterwochen und Tausch. Der Arbeitsplatz gilt auch unter Aufgaben.', 7),
    ('personal-fristen', 'Personal: Fristen', 'Probezeit, Befristung, Auffrischung von Fortbildungen, Unterweisungen und Gespräche – nach Datum, Überfälliges rot.', 7),
    ('fragebogen-start', 'Fragebogen: aufs Handy der Patienten', 'QR-Code vom Bondrucker oder Pad, SMS oder E-Mail. Die Antworten werden auf dem Handy verschlüsselt und kommen als PDF in die Akte.', 7),
    ('fragebogen-editor', 'Fragebogen: eigene Bögen', 'Fragebögen aus Bausteinen mit Folgefragen, Punktwerten und Sprachfassungen.', 6),
    ('fragebogen-scores', 'Fragebogen: Scores für die Sprechstunde', 'Über 50 Scores zum Einschalten; gerechnet wird auf dem Server, das Ergebnis kommt als Eintrag in die Akte, mit Verlauf.', 7),
    ('fragebogen-score-editor', 'Fragebogen: eigene Scores', 'Fragen, Punkte und Formeln selbst festlegen und gleich ausprobieren; tauschen per Datei.', 6),
    ('tasks-start', 'Aufgaben: Mein Tag', 'Die Abhakliste für heute: Aufgaben des Arbeitsplatzes und der eigenen Funktionen, mit Kürzel und Uhrzeit.', 8),
    ('tasks-team', 'Aufgaben: Team-Tafel', 'Eine Spalte je Arbeitsplatz: Wer ist wo, was ist erledigt, wo hängt es?', 7),
    ('tasks-geraete', 'Aufgaben: Gerätebuch', 'Geräte mit Wartungsintervall, nächster Fälligkeit und Ansprechpartner; Überfälliges steht rot.', 7),
    ('tasks-bestellung', 'Aufgaben: Bestellung', 'Alle melden per Kachel oder QR-Etikett, was leer wird; daraus entsteht je Lieferant die Bestellliste.', 7),
    ('tasks-ablaeufe', 'Aufgaben: Abläufe', 'Wiederkehrende Abläufe in Schritten, etwa die jährliche Bestellung des Grippeimpfstoffs.', 6),
    ('tasks-raster', 'Aufgaben: Wochenraster', 'Je Arbeitsplatz, Wochentag und Zeitfenster eigene Aufgaben – per Ziehen geordnet, Pflicht oder optional.', 7),
    ('tasks-vorrat', 'Aufgaben: Vorrat', 'Notfallkoffer und Medikamentenvorrat mit Ablaufdatum; rechtzeitig vorher erscheint die Aufgabe „Nachbestellen“.', 7),
    ('telefon-vorgaenge', 'Telefon: Anliegen vom Sprachmenü', 'Rezept, Termin, Überweisung oder Rückruf: aufgesprochen, als Text erkannt und als Karte zum Abarbeiten, mit Rückruf und SMS.', 10),
    ('telefon-statistik', 'Telefon: Anrufstatistik', 'Anrufe je Tag, gewählte Anliegen und Wartezeiten, dazu die Zeiten, in denen am meisten angerufen wird. Ohne Nummern und Namen.', 9),
    ('telefon-anlage', 'Telefon: eigene Telefonanlage', 'Leitungen und Telefone der Praxis in einer Seite; die Anlage läuft auf demselben Server.', 7),
    ('telefon-einstellungen', 'Telefon: Einstellungen', 'Bereiche links mit farbigem Punkt für den Zustand, rechts immer nur ein Bereich.', 7),
    ('telefon-sprachablauf', 'Telefon: Sprachablauf', 'Der Weg eines Anrufs als Kette von Bausteinen; ein Klick zeigt Zeiten, Texte und Tasten.', 7),
    ('telefon-anrufe', 'Telefon: Anrufe', 'Wer wartet, wer telefoniert, welches Telefon klingelt – und Wählen per Klick.', 6),
    ('telefon-rufgruppen', 'Telefon: Rufgruppen', 'Welche Telefone bei Taste 1 und beim roten Telefon klingeln; ein Klick meldet an oder ab.', 6),
    ('telefon-tasten', 'Telefon: Tasten und Kurzwahlen', 'Lampen, Kurzwahlen, Warteschlange an und ab, Bitte nicht stören, Umleitung und Parkplätze – für alle Telefone oder je Telefon.', 6),
    ('dokumente-start', 'Dokumente: Posteingang', 'Empfangene Faxe und gescannte Post werden aufbereitet und gelesen; Dringendes steht oben und liegt zusätzlich bei Ärztin oder Arzt.', 9),
    ('dokumente-ausgang', 'Dokumente: Fax senden', 'Aus jedem Programm auf den Faxdrucker drucken, Empfänger aus Telefonbuch und Favoriten wählen; jeder Versuch steht im Bericht.', 8),
    ('homepage-mitteilungen', 'Homepage: Mitteilungen', 'Mitteilungen auf die WordPress-Homepage, Urlaub und Vertretung automatisch aus den Öffnungszeiten: mit Zeitraum und Vorschau.', 8),
    ('homepage-oeffnungszeiten', 'Homepage: Öffnungszeiten und Bereitschaftsdienst', 'Die Homepage zeigt, ob die Praxis gerade geöffnet hat, und außerhalb der Sprechzeiten den zuständigen Bereitschaftsdienst.', 8),
    ('updates', 'Updates mit Sicherung und Rücksprung', 'Kanal stabil oder beta, Schnappschuss vor jedem Update und automatischer Rücksprung bei einem Fehler.', 7),
    ('benutzer', 'Benutzer, Gruppen und Rechte', 'Gruppen sind Rollen mit Rechten je Modul. Sensible Funktionen sehen nur Admins.', 7),
    ('gruppen', 'Gruppen als Rollen', 'Eine Rechte-Matrix je Gruppe; neue Module schlagen der MFA ihre Alltagsrechte vor.', 6),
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
