"""Bild der Fenster „Anruf“ und „Praxisherz“ am PC: das echte Programm core/client/starter/symbol-linux.py in einem unsichtbaren Bildschirm, nur erfundene Anrufer.
Braucht xvfb-run, ImageMagick (import) und Python mit GTK 3 (python3-gi, gir1.2-gtk-3.0; anderes Python über PRAXISHERZ_PYTHON).
Aufruf: python3 scripts/bildschirmfoto-anruf.py <Ziel.png>"""
import json
import os
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

SKRIPT = Path(__file__).resolve().parents[1] / 'core/client/starter/symbol-linux.py'
KENNUNG = 'a1b2c3d4e5f60718'
ANRUF = {'kennung': KENNUNG, 'titel': '030 1234580', 'server': True, 'praxisherz': True, 't2med': [True, True], 'telefon': {'lage': 'klingelt', 'annehmen': True},
         'patienten': ['Mustermann, Max · geb. 01.04.1970', 'Mustermann, Erika · geb. 03.09.1964']}


def innen(ziel):
    """Läuft im unsichtbaren Bildschirm: beide Fenster des Programms öffnen, füllen, aufnehmen."""
    quelle = SKRIPT.read_text(encoding='utf-8').rstrip()
    g = {'__name__': 'symbol'}
    exec(compile(quelle[:-len('main()')], 'symbol', 'exec'), g)   # ohne die Schleife am Ende
    Gtk, GLib = g['Gtk'], g['GLib']

    class Leiste:
        ansicht, ton = {'Tel': True, 'Unter': ''}, None

        def pruefen(self, *_):
            """Knöpfe des Symbols: hier ohne Wirkung."""
        protokoll = pruefen

    def patient(name):
        return {'name': name, 't2med': True, 'praxisherz': True, 'pruef': '1' * 16}

    def warten(ms):
        GLib.timeout_add(ms, Gtk.main_quit)
        Gtk.main()

    # einfarbige Fläche hinter den Fenstern
    stil = Gtk.CssProvider()
    stil.load_from_data(b'.ph-flaeche { background-color: #dfe8e4; }')
    flaeche = Gtk.Window(type=Gtk.WindowType.POPUP)
    flaeche.get_style_context().add_class('ph-flaeche')
    flaeche.get_style_context().add_provider(stil, Gtk.STYLE_PROVIDER_PRIORITY_USER)
    flaeche.set_size_request(850, 750)
    flaeche.show_all()
    flaeche.move(0, 0)
    warten(200)
    g['Telefon'].holen = lambda self, *a: None
    fenster = g['Telefon'](Leiste())
    fenster.fokus_weg = lambda _r: False
    fenster.oeffnen()
    zeile = {'ton': 'gut', 'waehlen': True}
    fenster.stand = {'an': True, 'fuss': 'Empfang · Warteschlange', 'schalter': True, 'schlange': True, 'anrufer': [
        {**zeile, 'id': 'b' * 16, 'zeit': '10:41', 'name': 'Beispiel, Berta', 'text': 'angenommen', 'patienten': [patient('Beispiel, Berta')]},
        {**zeile, 'id': 'c' * 16, 'zeit': '10:32', 'name': '030 1234590', 'text': 'hat aufgelegt', 'ton': 'rot',
         'patienten': [patient('Muster, Erik, 01.02.1960'), patient('Muster, Eva, 14.08.1961')]},
        {**zeile, 'id': 'd' * 16, 'zeit': '10:20', 'name': 'Seniorenheim Beispiel', 'text': 'angenommen', 'patienten': []},
        {**zeile, 'id': 'e' * 16, 'zeit': '10:05', 'name': 'Beispiel, Jonas', 'text': 'angenommen', 'patienten': [patient('Beispiel, Jonas')]}]}
    fenster.namen = 'c' * 16
    fenster.zustand({'Farbe': 0, 'Kurz': {'Farbe': 0, 'Text': 'alles in Ordnung', 'Zeilen': []}})
    fenster.zeichnen()
    fenster.fusszeile()
    anruf = g['Anruf']()
    anruf.tick()
    warten(400)
    fenster.fenster.move(24, 24)
    anruf.fenster.move(24 + fenster.fenster.get_size()[0] + 24, 24)
    warten(900)
    subprocess.run(['import', '-window', 'root', ziel], check=True)


def main():
    ziel = str(Path(sys.argv[1]).resolve())
    if os.environ.get('PH_ANRUF_INNEN'):
        return innen(ziel)
    for programm in ('xvfb-run', 'import', 'convert'):
        if not shutil.which(programm):
            sys.exit(f'{programm} fehlt, Bild der Fenster am PC übersprungen')
    with tempfile.TemporaryDirectory(prefix='ph-anruf-') as daten:
        Path(daten, 'anruf.json').write_text(json.dumps(ANRUF), encoding='utf-8')
        umgebung = dict(os.environ, PH_ANRUF_INNEN='1', PRAXISHERZ_DATEN=daten, PRAXISHERZ_PROGRAMM='/bin/true', PRAXISHERZ_TON='', GDK_SCALE='2', GDK_BACKEND='x11', NO_AT_BRIDGE='1')
        subprocess.run(['xvfb-run', '-a', '-s', '-screen 0 1700x1500x24', os.environ.get('PRAXISHERZ_PYTHON', '/usr/bin/python3'), __file__, ziel], env=umgebung, check=True, timeout=60)
    # Rand ohne Fenster abschneiden, ringsum gleich viel stehen lassen
    subprocess.run(['convert', ziel, '-trim', '+repage', '-bordercolor', '#dfe8e4', '-border', '48', '-strip', ziel], check=True)


if __name__ == '__main__':
    main()
