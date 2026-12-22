"""Fenster „Praxisherz“ am Symbol: Skripte für macOS (Syntax, Ausschnitt der Anruferliste) und Linux (Breite, wenn GTK und Xvfb da sind)."""
import json
import os
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

ORDNER = Path(__file__).resolve().parents[2] / 'core/client/starter'
FAELLE = Path(__file__).resolve().parents[2] / 'modules/telefon/tests/filter-faelle.json'   # gleiche Beispiele wie anruf_test.go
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
    a.oeffnen({'kennung': 'b' * 16, 'titel': 'Anruf von 0305550100', 'patienten': [(n, True, True)], 'server': False, 'telefon': None})
    warte()
    return a.fenster.get_size()[0]
assert ring('Muster, Eva · geb. 01.02.1961') == ring(lang + ' · geb. 01.02.1961'), 'Fenster Anruf wird breiter'
# gemeinsame Beispiele für das Suchfeld
import json, os
for name, geburt, suche, soll in json.load(open(sys.argv[2], encoding='utf-8')):
    assert g['anruf_passt'](name + (' · geb. ' + geburt if geburt else ''), suche) == soll, (name, geburt, suche)
# Tischtelefon und lange Liste: aus anruf.json bis zum Auftrag an das Starterprogramm
def knoepfe(w):
    aus = [w] if isinstance(w, Gtk.Button) else []
    if isinstance(w, Gtk.Container):
        w.forall(lambda x: aus.extend(knoepfe(x)))
    return aus
def titel():
    return [k.get_label() for k in knoepfe(a.fenster) if k.get_label()]
def klick(t):
    next(k for k in knoepfe(a.fenster) if k.get_label() == t).clicked()
    warte()
auftraege = []
g['im_hintergrund'] = lambda args, fertig, eingabe=None: (auftraege.append(args[1:]), fertig(0, '{"ok": true}'))
g['lauf'] = lambda args, *b, **k: (auftraege.append(args), (0, ''))[1]
g['DATEN'] = sys.argv[3]
def melde(patienten=(), t2med=(), telefon=None, server=False, kennung='c' * 16):
    with open(os.path.join(sys.argv[3], 'anruf.json'), 'w', encoding='utf-8') as f:
        json.dump({'kennung': kennung, 'titel': 'Anruf von 0305550100', 'patienten': list(patienten), 't2med': list(t2med), 'praxisherz': True,
                   'server': server, **({'telefon': telefon} if telefon else {})}, f)
    a.tick()
    warte()
a.schliessen()
melde(telefon={'lage': 'klingelt', 'annehmen': True})
assert titel() == ['Annehmen', 'Ablehnen'], titel()
klick('Annehmen')
melde(telefon={'lage': 'gespraech', 'annehmen': True})
assert titel() == ['Auflegen'] and auftraege == [['telefon', 'c' * 16, 'annehmen']], (titel(), auftraege)
melde(telefon={'lage': 'klingelt', 'annehmen': False}, kennung='d' * 16)
assert titel() == ['Ablehnen'] and 'Am Telefon abheben.' in texte(a.fenster), titel()
leute = [f'Muster, {n} · geb. 0{i + 1}.02.196{i}' for i, n in enumerate(['Anna', 'Berta', 'Carl', 'Dora', 'Emil'])]
melde(leute, [True, False, True, True, True], {'lage': 'gespraech', 'annehmen': True}, True, 'e' * 16)
assert titel() == ['Auflegen', 'In T2med öffnen', 'In Praxisherz öffnen', 'In Praxisherz öffnen', 'In T2med öffnen', 'In Praxisherz öffnen', 'Alle anzeigen (5)'], titel()
klick('Alle anzeigen (5)')
class E:
    def __init__(self, k): self.keyval = k
Gdk = g['Gdk']
a.feld.set_text('mus 1963')
warte()
assert a.zeilen() == [3] and a.wahl == 3
a.feld.set_text('muster')
warte()
a.taste(None, E(Gdk.KEY_Down))
assert a.wahl == 1 and not a.knopf_akte.get_sensitive() and a.knopf_ph.get_sensitive()
a.taste(None, E(Gdk.KEY_Down))
auftraege.clear()
a.eingabe()
assert auftraege == [['akte', 'e' * 16, '2']] and a.fenster is not None, 'am Tischtelefon bleibt das Fenster'
warte()
assert a.liste.get_selected_row().get_index() == 2
if len(sys.argv) > 4:
    w = a.fenster.get_window()
    b = Gdk.pixbuf_get_from_window(w, 0, 0, w.get_width(), w.get_height())
    b.savev(sys.argv[4], 'png', [], [])
a.feld.set_text('xyz')
warte()
assert a.wahl == -1 and not a.knopf_ph.get_sensitive()
a.taste(None, E(Gdk.KEY_Escape))
warte()
assert 'Alle anzeigen (5)' in titel() and a.such == ''
melde(leute, [True] * 5, None, True, 'f' * 16)
klick('In T2med öffnen')
assert auftraege[-1] == ['akte', 'f' * 16, '0'] and a.fenster is None
a.tick()
assert a.fenster is None, 'geschlossen bleibt geschlossen'
melde(leute[:1], [True], None, False, '1' * 16)
klick('In T2med öffnen')
assert auftraege[-1] == ['--anruf-wahl', '1' * 16, '0']
os.remove(os.path.join(sys.argv[3], 'anruf.json'))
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

    @unittest.skipUnless(shutil.which('node'), 'node fehlt')
    def test_suchfeld_und_anruf_macos(self):
        # Suchfeld der langen Liste: Fenster am Mac und Telefonfenster im Browser nach denselben Beispielen; dazu die Prüfung von anruf.json
        mac = (ORDNER / 'symbol-macos.js').read_text(encoding='utf-8')
        seite = (ORDNER.parents[2] / 'modules/telefon/public/assets/fenster.js').read_text(encoding='utf-8')
        js = ('var ANRUF_MAX = 50;' + mac[mac.index('function anrufNorm('):mac.index('function anrufLesen()')]
              + seite[seite.index('  function norm(t)'):seite.index('  function filterZeilen()')] + """
var faelle = JSON.parse(require('fs').readFileSync(process.argv[1], 'utf8')), aus = [];
faelle.forEach(function (f) {
  if (anrufPasst(f[0] + (f[1] ? ' · geb. ' + f[1] : ''), f[2]) !== f[3]) aus.push(['mac', f]);
  if (passt(f[0], f[1], f[2]) !== f[3]) aus.push(['seite', f]);
});
for (var n = 0; n < 12; n++) for (var i = 0; i < Math.max(1, n); i++) {
  var r = anrufAusschnitt(n, i, 7);
  if (r.bis - r.ab !== Math.min(n, 7) || (n && (i < r.ab || i >= r.bis))) aus.push(['ausschnitt', n, i, r]);
}
var p = function (o) { return anrufPruefen(JSON.stringify(Object.assign({ kennung: 'a1b2c3d4e5f60718', titel: 'x', patienten: ['A'] }, o))); };
if (!p({}) || p({}).telefon !== null || p({ patienten: [] }) || !p({ patienten: [], telefon: { lage: 'klingelt' } }) || p({ telefon: { lage: 'x' } }).telefon
  || p({ patienten: Array(51).fill('A') }) || !p({ patienten: Array(50).fill('A') }) || p({ kennung: '1' })) aus.push('anruf.json');
console.log(JSON.stringify(aus));""")
        r = subprocess.run(['node', '-e', js, str(FAELLE)], capture_output=True, text=True, check=True)
        self.assertEqual(json.loads(r.stdout), [])
        self.assertTrue(re.search(r"var ANRUF_DIREKT = 3, ANRUF_MAX = 50", mac))

    @unittest.skipUnless(gtk(), 'GTK oder Xvfb fehlt')
    def test_linux_nicht_breiter(self):
        with tempfile.TemporaryDirectory() as t:
            bild = [os.environ['PH_BILD']] if os.environ.get('PH_BILD') else []
            r = subprocess.run(['xvfb-run', '-a', PYTHON, '-c', LINUX, str(ORDNER / 'symbol-linux.py'), str(FAELLE), t, *bild], capture_output=True, text=True, timeout=60)
        self.assertEqual(r.stdout.strip(), 'gut', r.stderr)


if __name__ == '__main__':
    unittest.main()
