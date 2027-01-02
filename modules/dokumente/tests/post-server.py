"""Nachgebauter POP3-Server für tests/post.php: gibt den Port aus und läuft, bis die Standardeingabe schließt. Nur erfundene Nachrichten."""
import sys
import threading
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_postabruf as t  # noqa: E402

pdf = Path(sys.argv[1]).read_bytes()
bild = Path(sys.argv[3]).read_bytes()
CDA = ('<?xml version="1.0" encoding="UTF-8"?><ClinicalDocument xmlns="urn:hl7-org:v3"><title>Arztbrief</title><effectiveTime value="20261210"/>'
       '<recordTarget><patientRole><patient><name><given>Max</given><family>Mustermann</family></name><birthTime value="19500201"/></patient></patientRole></recordTarget>'
       '<author><assignedAuthor><representedOrganization><name>Neurologische Praxis Beispielstadt</name></representedOrganization></assignedAuthor></author></ClinicalDocument>').encode()
box = t.Postfach({
    'alt1': t.nachricht('Alter Brief', [('alt.pdf', pdf + b'%alt', 'application/pdf')]),
})
box.nutzer = sys.argv[2]
server = t.Server(('127.0.0.1', 0), t.Pop3)
server.box, server.tls = box, None
threading.Thread(target=server.serve_forever, daemon=True).start()
print(server.server_address[1], flush=True)
for zeile in sys.stdin:   # Befehle des Tests: „neu“ legt neue Nachrichten ins Postfach, „zahl“ meldet den Bestand
    befehl = zeile.strip()
    if befehl == 'neu':
        box.nachrichten['n1'] = t.nachricht('Entlassbrief Max Mustermann', [('brief.pdf', pdf, 'application/pdf'), ('foto.jpg', bild, 'image/jpeg')])
        box.nachrichten['n2'] = t.nachricht('Nur Text', [])
        box.nachrichten['n3'] = t.nachricht('AU', [('au.pdf', pdf + b'%au', 'application/pdf')], {'X-KIM-Dienstkennung': 'eAU;Rueckmeldung;V1.0'})
        box.nachrichten['n4'] = t.nachricht('Gesperrt', [], {'X-KIM-DecryptionResult': '04'})
    elif befehl == 'entschluesselt':
        box.nachrichten['n4'] = t.nachricht('Jetzt lesbar', [('kim.pdf', pdf + b'%kim', 'application/pdf'), ('kim.xml', CDA, 'application/xml')], {'X-KIM-DecryptionResult': '00'})
    elif befehl == 'brief2':
        box.nachrichten['n6'] = t.nachricht('Befund', [('befund.pdf', pdf + b'%n6', 'application/pdf')])
    elif befehl == 'umzug':
        box.nachrichten['u1'] = t.nachricht('Befund', [('befund.pdf', pdf + b'%u1', 'application/pdf')])
    elif befehl == 'brief3':
        box.nachrichten['n7'] = t.nachricht('Befund', [('befund.pdf', pdf + b'%n7', 'application/pdf')])
    elif befehl == 'rand':
        # Was nicht oder nicht ganz übernommen wird: bleibt immer im Postfach
        d = {'X-KIM-Dienstkennung': 'KIM-Mail;Default;V1.0'}
        box.nachrichten['r1'] = t.nachricht('Fehler', [('r1.pdf', pdf + b'%r1', 'application/pdf')], {**d, 'X-KIM-Fehlermeldung': '4003'})
        box.nachrichten['r2'] = t.nachricht('Ohne Entschlüsselung', [('r2.pdf', pdf + b'%r2', 'application/pdf')], {**d, 'X-KIM-DecryptionResult': '04'})
        box.nachrichten['r3'] = t.nachricht('Signatur', [('r3.pdf', pdf + b'%r3', 'application/pdf'), ('r3.xml', CDA, 'application/xml')],
                                           {**d, 'X-KIM-IntegrityCheckResult': '02'})
        box.nachrichten['r4'] = t.nachricht('eEB', [('r4.pdf', pdf + b'%r4', 'application/pdf'), ('eeb.xml', b'<Bundle xmlns="http://hl7.org/fhir"/>', 'application/xml')], d)
        box.nachrichten['r5'] = t.nachricht('Verschlossen', [('r5.pdf', pdf + b'%r5', 'application/pdf'), ('mehr.p7m', b'0\x82xx', 'application/pkcs7-mime')], d)
        box.nachrichten['r6'] = t.nachricht('Eingang', [('r6.pdf', pdf + b'%r6', 'application/pdf')], {'X-KIM-Dienstkennung': 'Arztbrief;Eingangsbestaetigung;V1.2'})
        box.nachrichten['r7'] = t.nachricht('Gut', [('r7.pdf', pdf + b'%r7', 'application/pdf')], {**d, 'X-KIM-DecryptionResult': '00', 'X-KIM-IntegrityCheckResult': '01'})
    elif befehl.startswith('pdf '):     # pdf <Kennung> <Inhalt>: gute Nachricht mit einer PDF
        _, uid, marke = befehl.split(' ')
        box.nachrichten[uid] = t.nachricht('Befund', [('befund.pdf', pdf + b'%' + marke.encode(), 'application/pdf')], {'X-KIM-Dienstkennung': 'KIM-Mail;Default;V1.0'})
    elif befehl.startswith('eml '):     # eml <Kennung> <Datei>: fertige Nachricht (tests/anhaenge.php)
        _, uid, pfad = befehl.split(' ', 2)
        box.nachrichten[uid] = Path(pfad).read_bytes()
    elif befehl.startswith('stoerung'):  # stoerung [feld=wert …]; ohne Angabe ist alles wieder in Ordnung
        box.belegt, box.quit_fehler, box.verweigert, box.abbruch = '', False, set(), set()
        for teil in befehl.split()[1:]:
            feld, _, wert = teil.partition('=')
            setattr(box, feld, {wert} if feld in ('verweigert', 'abbruch') else wert)
    elif befehl == 'messdaten':
        def geraet(roh):
            return roh.replace(b'Dr. Erika Beispiel <erika.beispiel@example.org>', b'Messportal <bericht@example.org>')
        csv = 'Datum;Fühler °C\r\n11.12.2026 10:00;5,1\r\n11.12.2026 10:10;5,2\r\n'.encode()
        box.nachrichten['w1'] = geraet(t.nachricht('Export', [('werte.csv', csv, 'text/csv'), ('monat.pdf', pdf, 'application/pdf')], {'Authentication-Results': 'mx.example.org; dkim=pass'}))
        box.nachrichten['w2'] = t.nachricht('Fremd', [('werte.csv', csv, 'text/csv'), ('befund.pdf', pdf + b'%w2', 'application/pdf')])
        box.nachrichten['w3'] = geraet(t.nachricht('Warnung', []))
    elif befehl == 'viele':
        # Ein Anhang lässt sich nicht öffnen (verschlüsselt): teilweise übernommen, nie löschen
        box.nachrichten['n5'] = t.nachricht('Befundpaket', [(f'teil{i}.pdf', pdf + b'%teil' + str(i).encode(), 'application/pdf') for i in range(10)]
                                           + [('rest.p7m', b'0\x82xx', 'application/pkcs7-mime')])
    print(' '.join(sorted(box.nachrichten)), flush=True)
