"""Fenster „Praxisherz“ am Symbol: Skripte für macOS (Syntax, Ausschnitt der Anruferliste) und Linux (Breite, wenn GTK und Xvfb da sind)."""
import json
import os
import shutil
import subprocess
import unittest
from pathlib import Path

ORDNER = Path(__file__).resolve().parents[2] / 'core/client/starter'
PYTHON = os.environ.get('PRAXISHERZ_PYTHON', '/usr/bin/python3')
LINUX = r"""
import sys, time
q = open(sys.argv[1], encoding='utf-8').read().rstrip()
assert q.endswith('\nmain()')
g = {'__name__': 'symbol'}
exec(compile(q[:-6], 'symbol', 'exec'), g)
Gtk = g['Gtk']
class S:
    ansicht = {'Tel': True, 'Unter': ''}
    pruefen = protokoll = lambda *a: None
g['Telefon'].holen = lambda self: None
t = g['Telefon'](S())
t.fokus_weg = lambda r: False
t.oeffnen()
def warte():
    for _ in range(40):
        while Gtk.events_pending():
            Gtk.main_iteration()
        time.sleep(.01)
def texte(w):
    aus = [w.get_text()] if isinstance(w, Gtk.Label) else []
    if isinstance(w, Gtk.Container):
        w.forall(lambda x: aus.extend(texte(x)))
    return aus
P = lambda n: {'name': n, 't2med': True, 'praxisherz': True, 'pruef': '1' * 16}
def zeigen(patienten, offen):
    t.stand = {'an': True, 'anrufer': [{'id': 'a' * 16, 'zeit': '09:00', 'name': '0305550100', 'text': 'angenommen', 'ton': 'gut', 'waehlen': True, 'patienten': patienten}]}
    t.namen, t.name = ('a' * 16 if offen else ''), (0 if offen else -1)
    t.zeichnen()
    warte()
    return t.fenster.get_size()[0]
lang = 'Freifrau von Musterhausen-Beispielberg, Maximiliane Alexandra'
kurz = zeigen([P('Muster, Erik, 01.02.1960'), P('Muster, Eva, 01.02.1961')], True)
assert zeigen([P(lang + ', 01.02.1960'), P(lang + ', 01.02.1961')], True) == kurz, 'Liste wird breiter'
assert zeigen([P(lang)], False) == kurz and any(x == 'Patient: ' + lang for x in texte(t.fenster)), 'Name des Patienten fehlt oder macht breiter'
a = g['Anruf']()
def ring(n):
    a.schliessen()
    a.oeffnen('b' * 16, 'Anruf von 0305550100', [(n, True, True)])
    warte()
    return a.fenster.get_size()[0]
assert ring('Muster, Eva · geb. 01.02.1961') == ring(lang + ' · geb. 01.02.1961'), 'Fenster Anruf wird breiter'
print('gut')
"""


def gtk():
    return shutil.which('xvfb-run') and subprocess.run([PYTHON, '-c', "import gi; gi.require_version('Gtk', '3.0')"], capture_output=True).returncode == 0


class Symbol(unittest.TestCase):
    @unittest.skipUnless(shutil.which('node'), 'node fehlt')
    def test_macos(self):
        datei = ORDNER / 'symbol-macos.js'
        subprocess.run(['node', '--check', str(datei)], check=True)
        js = datei.read_text(encoding='utf-8')
        teil = js[js.index('function telHoehe('):js.index('function telZeichnen()')]
        node = teil + """
var P = function (n) { return { name: n }; }, liste = [];
for (var i = 0; i < 12; i++) liste.push({ id: 'k' + i, name: '030', patienten: [P('A'), P('B'), P('C')] });
var hoehe = function (r, namen, name) { return liste.slice(r.ab, r.bis).reduce(function (h, a) { return h + telHoehe(a, a.id === namen, name); }, 0); };
var aus = { fehler: [] };
[250, 400, 600, 900].forEach(function (platz) {
  for (var ab = 0; ab < 12; ab++) {
    var r = telAusschnitt(liste, 10, ab, '', -1, platz);
    if (r.ab !== ab || r.bis <= ab || hoehe(r, '', -1) > platz) aus.fehler.push(['zu', platz, ab, r]);
    for (var i = r.ab; i < r.bis; i++) {
      var o = telAusschnitt(liste, 10, ab, 'k' + i, 1, platz);
      if (o.ab > i || o.bis <= i || hoehe(o, 'k' + i, 1) > platz) aus.fehler.push(['auf', platz, i, o]);
    }
  }
});
aus.leer = telAusschnitt([], 3, 0, '', -1, 500);
aus.drei = telAusschnitt(liste, 3, 0, '', -1, 900);
aus.neu = telAusschnitt(liste, 3, 0, 'k3', -1, 900);   // ein neuer Anrufer oben schiebt den aufgeklappten nach unten
console.log(JSON.stringify(aus));"""
        r = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        self.assertEqual(r, {'fehler': [], 'leer': {'ab': 0, 'bis': 0}, 'drei': {'ab': 0, 'bis': 3}, 'neu': {'ab': 1, 'bis': 4}})

    @unittest.skipUnless(gtk(), 'GTK oder Xvfb fehlt')
    def test_linux_nicht_breiter(self):
        r = subprocess.run(['xvfb-run', '-a', PYTHON, '-c', LINUX, str(ORDNER / 'symbol-linux.py')], capture_output=True, text=True, timeout=60)
        self.assertEqual(r.stdout.strip(), 'gut', r.stderr)


if __name__ == '__main__':
    unittest.main()
