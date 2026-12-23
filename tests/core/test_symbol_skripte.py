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
g['Telefon'].holen = lambda self, *a: None
S.ton = None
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
    t.namen = 'a' * 16 if offen else ''
    t.zeichnen()
    warte()
    return t.fenster.get_size()[0]
lang = 'Freifrau von Musterhausen-Beispielberg, Maximiliane Alexandra'
kurz = zeigen([P('Muster, Erik, 01.02.1960'), P('Muster, Eva, 01.02.1961')], True)
assert zeigen([P(lang + ', 01.02.1960'), P(lang + ', 01.02.1961')], True) == kurz, 'Liste wird breiter'
assert zeigen([P(lang)], False) == kurz and any(x == lang for x in texte(t.fenster)), 'Name des Patienten fehlt oder macht breiter'
assert kurz <= 268, kurz      # schmal (Wahl des Nutzers 22.12.2026)
# Knöpfe eines Anrufers: rotes und grünes Herz, Hörer – in seiner Zeile, wenn er selbst der Patient ist; sonst beim Namen
def namen(w):
    aus = [w.get_tooltip_text() or w.get_label()] if isinstance(w, Gtk.Button) else []
    if isinstance(w, Gtk.Container):
        w.forall(lambda x: aus.extend(namen(x)))
    return aus
def druecken(titel, nr=0):
    ks = []
    def such(w):
        if isinstance(w, Gtk.Button) and (w.get_tooltip_text() or w.get_label()) == titel:
            ks.append(w)
        if isinstance(w, Gtk.Container):
            w.forall(such)
    such(t.fenster)
    ks[nr].clicked()
    warte()
zeigen([P('0305550100')], False)
assert namen(t.liste) == ['In T2med öffnen', 'In Praxisherz öffnen', 'Zurückrufen'], namen(t.liste)
if len(sys.argv) > 5:
    import copy
    p = [dict(P('Muster, Erik, 01.02.1960')), dict(P('Muster, Eva, 01.02.1961'), t2med=False)]
    t.stand = {'an': True, 'fuss': 'Empfang 1 · Warteschlange', 'schalter': True, 'schlange': True, 'anrufer': [
        {'id': 'b' * 16, 'zeit': '10:41', 'name': 'Beispiel, Berta', 'text': 'angenommen', 'ton': 'gut', 'waehlen': True, 'patienten': [P('Beispiel, Berta')]},
        {'id': 'a' * 16, 'zeit': '10:32', 'name': '0305550143', 'text': 'hat aufgelegt', 'ton': 'rot', 'waehlen': True, 'patienten': p},
        {'id': 'c' * 16, 'zeit': '10:20', 'name': 'Seniorenheim Am Beispielpark', 'text': 'angenommen', 'ton': 'gut', 'waehlen': True, 'patienten': []},
        {'id': 'd' * 16, 'zeit': '10:05', 'name': 'x', 'text': '', 'ton': '', 'waehlen': True, 'patienten': []}]}
    t.namen = 'a' * 16
    t.zustand({'Farbe': 0, 'Kurz': {'Farbe': 0, 'Text': 'alles in Ordnung', 'Zeilen': []}})
    t.zeichnen(); t.fusszeile(); warte()
    w = t.fenster.get_window()
    g['Gdk'].pixbuf_get_from_window(w, 0, 0, w.get_width(), w.get_height()).savev(sys.argv[5], 'png', [], [])
zeigen([P('Muster, Erik, 01.02.1960'), P('Muster, Eva, 01.02.1961')], False)
assert namen(t.liste) == ['2 Patienten mit dieser Nummer', 'Zurückrufen']
druecken('2 Patienten mit dieser Nummer')
assert namen(t.liste).count('In T2med öffnen') == 2 and '01.02.1961' in texte(t.fenster)
gerufen = []
t.fragen = lambda args, fertig, eingabe=None: gerufen.append((args, fertig))
# Warteschlange: Schalter zeigt den Stand der Anlage, ein Klick schickt genau einen Auftrag
t.fusszeile()
assert not t.schalter.get_visible()
t.stand.update(schalter=True, schlange=True, fuss='Empfang 1 · Warteschlange')
t.fusszeile()
assert t.schalter.get_visible() and t.schalter.get_active() and gerufen == []
t.schalter.set_active(False)
warte()
assert [x[0] for x in gerufen] == [['schlange', 'ab']] and not t.schalter.get_sensitive() and 'Wird umgeschaltet …' in texte(t.fenster)
gerufen[0][1]({'ok': False, 'text': 'nicht zugelassen'})
warte()
assert t.schalter.get_active() and t.schalter.get_sensitive() and 'nicht zugelassen' in texte(t.fenster) and len(gerufen) == 1
t.schalter.set_active(False)
gerufen[-1][1]({'ok': True})
warte()
assert not t.schalter.get_active() and t.schalter.get_sensitive() and len(gerufen) == 2, 'Schalter springt nach dem Umschalten zurück'
# Antwort kommt erst, wenn das Fenster schon zu ist: Der Fehler meldet sich trotzdem
gemeldet = []
g['hinweis'] = lambda *x: gemeldet.append(x[1])
t.schalter.set_active(True)
t.schliessen()
gerufen[-1][1]({'ok': False, 'text': 'abgelehnt'})
assert gemeldet == ['abgelehnt'], gemeldet
g['Schutz']()      # dessen Stil gilt für den ganzen Bildschirm und darf dieses Fenster nicht verändern
del t.fragen
t.oeffnen()
warte()
assert t.kopf.get_allocated_height() <= 34, t.kopf.get_allocated_height()
t.fragen = lambda args, fertig, eingabe=None: gerufen.append((args, fertig))
zeigen([P('Muster, Erik, 01.02.1960'), P('Muster, Eva, 01.02.1961')], True)
druecken('In T2med öffnen', 1)
assert gerufen[-1][0] == ['akte', 'a' * 16, '1', '1' * 16] and t.fenster is None
del t.fragen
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
def name(k):     # runde Knöpfe tragen ihr Wort in der Sprechblase, eingeschaltete die Klasse „an“
    return ('✓ ' if k.get_style_context().has_class('an') else '') + (k.get_label() or k.get_tooltip_text() or '')
def titel():
    return [name(k) for k in knoepfe(a.fenster) if name(k) and name(k) != 'Schließen']
def klick(t):
    next(k for k in knoepfe(a.fenster) if name(k) == t).clicked()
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
a.tick()
# Telefon im Agent: dieselben Knöpfe für das Gespräch an diesem Rechner, Patienten weiter aus anruf.json
lage = os.path.join(sys.argv[3], 'lage')
g['TON'] = lage
antwort, eingaben = {'ok': True}, []
def nebenher(args, fertig, eingabe=None):
    auftraege.append(args[1:])
    eingaben.append(json.loads(eingabe) if eingabe else None)
    ziele = [{'nummer': '201', 'name': 'Labor', 'frei': True}, {'nummer': '203', 'name': 'Büro', 'frei': False}]
    fertig(0, json.dumps({'stand': tonstand, 'telefone': {'ok': True, 'telefone': ziele}}.get(args[2] if len(args) > 2 else '', antwort)))
g['im_hintergrund'] = nebenher
ton = g['Ton'](lambda: a.tick())
a.ton = ton
zaehler = [0]
def tonlage(**s):
    global tonstand
    tonstand = {'ok': True, 'moeglich': True, 'aktiv': 'rechner', 'lage': 'bereit', 'name': 'Büro', 'gespraech': None, **s}
    zaehler[0] += 1
    with open(lage, 'w', encoding='utf-8') as f:
        json.dump({'n': zaehler[0], 'lage': tonstand['lage']}, f)
    ton.tick()
    warte()
G = {'id': '0' * 16, 'richtung': 'ein', 'nummer': '0305550100', 'name': '', 'seit': 0, 'stumm': False, 'gehalten': False, 'annehmend': False,
     'rueckfrage': '', 'rueckfrage_name': ''}
auftraege.clear()
tonlage()
ton.tick()
assert auftraege == [['ton', 'stand']] and a.fenster is None, 'fragt nur nach einer Änderung'
melde(leute[:1], [True], None, False, '2' * 16)
tonlage(lage='klingelt', gespraech=G)
assert titel() == ['Annehmen', 'Ablehnen', 'In T2med öffnen', 'In Praxisherz öffnen'] and '0305550100' in texte(a.fenster), titel()
klick('Annehmen')
assert eingaben[-1] == {'was': 'annehmen', 'gespraech': '0' * 16} and auftraege[-1] == ['ton', 'tun'], 'Auftrag geht über die Standardeingabe'
klick('In T2med öffnen')
assert auftraege[-1] == ['--anruf-wahl', '2' * 16, '0'] and a.fenster is not None
a.zu()
assert a.fenster is not None, 'laufendes Gespräch lässt sich nicht wegklicken'
tonlage(lage='gespraech', gespraech={**G, 'seit': int(time.time()) - 65, 'stumm': True})
assert titel()[:5] == ['Auflegen', '✓ Stumm', 'Halten', 'Verbinden', 'Tasten'] and any(x.startswith('Stumm · 1:0') for x in texte(a.fenster)), (titel(), texte(a.fenster))
klick('✓ Stumm')
assert eingaben[-1]['an'] is False
klick('Tasten')
klick('5')
assert eingaben[-1] == {'was': 'taste', 'gespraech': '0' * 16, 'taste': '5'}
klick('Verbinden')
assert '● Labor' in texte(a.fenster) and '○ Büro – besetzt oder aus' in texte(a.fenster) and titel().count('Erst fragen') == 1
if len(sys.argv) > 4:
    w = a.fenster.get_window()
    Gdk.pixbuf_get_from_window(w, 0, 0, w.get_width(), w.get_height()).savev(sys.argv[4].replace('.png', '-ton.png'), 'png', [], [])
antwort = {'ok': False, 'text': 'Dort ist gerade besetzt.'}
klick('Erst fragen')
assert eingaben[-1] == {'was': 'verbinden', 'gespraech': '0' * 16, 'wie': 'ankuendigen', 'nummer': '201'} and 'Dort ist gerade besetzt.' in texte(a.fenster)
antwort = {'ok': True}
tonlage(lage='gespraech', gespraech={**G, 'rueckfrage': 'gespraech', 'rueckfrage_name': 'Labor'})
assert titel()[:2] == ['Jetzt verbinden', 'Zurück zum Anrufer'] and 'Rückfrage mit Labor' in texte(a.fenster)
tonlage(text='Besetzt')
assert a.fenster is not None and 'Besetzt' in texte(a.fenster) and titel() == []
tonlage()
assert a.fenster is None, 'die Meldung des Servers zum beendeten Gespräch öffnet nichts'
tonlage(lage='waehlt', gespraech={**G, 'id': '3' * 16, 'richtung': 'aus', 'name': 'Labor'})
assert titel() == ['Auflegen'], 'beim eigenen Wählen keine Patienten des vorigen Anrufs'
os.remove(os.path.join(sys.argv[3], 'anruf.json'))
tonlage()
# Fenster „Praxisherz“: zwei Symbole, das aktive ist grün
S.ton = ton
t.oeffnen()
def gruen():
    t.fusszeile()
    warte()
    return [w for w in ('tisch', 'rechner') if t.geraet[w].get_visible() and t.geraet[w].get_style_context().has_class('ph-an')]
assert gruen() == ['rechner'] and t.geraet['rechner'].get_tooltip_text() == 'Dieser Rechner ist das Telefon (Büro)'
t.geraet['tisch'].clicked()
assert auftraege[-1] == ['ton', 'geraet', 'tisch']
tonlage(aktiv='tisch', tisch='Empfang (201)')
assert gruen() == ['tisch'] and t.geraet['tisch'].get_tooltip_text() == 'Tischtelefon Empfang (201)'
tonlage(aktiv='')
assert gruen() == [] and not t.geraet['tisch'].get_visible() and t.geraet['rechner'].get_visible()
assert t.fenster.get_size()[0] <= 268
tonlage(moeglich=False)
t.fusszeile()
assert not t.geraete.get_visible()
print('gut')
"""

SICHTSCHUTZ = r"""
import sys, time
q = open(sys.argv[1], encoding='utf-8').read().rstrip()
g = {'__name__': 'symbol'}
exec(compile(q[:-6], 'symbol', 'exec'), g)
Gtk = g['Gtk']
strich = [[12, 3, 12, 12, 2], [12, 12.2, 7.5, -46, 226, 2]]
kachel = lambda i, n, f: {'ID': i, 'Text': i, 'Farbe': f, 'Gruppe': n, 'Striche': strich}
a = {'An': True, 'Seit': 5, 'Aussehen': 'c', 'Uhr': '10:42', 'Datum': 'Mittwoch, 23. Dezember', 'Kopf': 'Praxis Beispiel', 'Zeile': 'Einen Moment bitte',
     'Anmelden': True, 'Kacheln': [kachel('pause', 1, 0xf2c14e), kachel('geht', 1, 0x4fc08d), kachel('abmelden', 2, 0x6db3f2), kachel('aus', 2, 0xef6f6c)]}
s = g['Schutz']()
s.ansicht = lambda: a
def warte():
    for _ in range(40):
        while Gtk.events_pending():
            Gtk.main_iteration()
        time.sleep(.01)
def lage(k):
    r = s.knopfliste[k].get_allocation()
    return r.x, r.y, r.width, r.height
s.oeffnen(5)
warte()
x = [lage(k) for k in ('pause', 'geht', 'abmelden', 'aus')]
assert all(r[2:] == (158, 118) for r in x), x
assert [b[0] - v[0] - 158 for v, b in zip(x, x[1:])] == [14, 50, 14], x
assert s.knopfliste['anmelden'].has_focus() or s.fenster[0].get_focus() is s.knopfliste['anmelden'], 'eine Taste darf nichts stempeln'
s.anmelden_zeigen()
warte()
l = s.los.get_allocation()
u = s.uhr.get_allocation()
assert u.y >= 0 and l.y + l.height <= 768, (u.y, l.y, l.height)   # auch mit Anmeldefeld alles auf dem Bildschirm
# Ausgestempelt: die Gruppe verschwindet samt Lücke, der Rest rückt in die Mitte
g['im_hintergrund'] = lambda args, fertig, eingabe=None: fertig(0, 'gemerkt')
s.stempeln('geht')
warte()
assert not s.gruppen[1].get_visible() and lage('abmelden')[0] == (1366 - 2 * 158 - 14) // 2, lage('abmelden')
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
        teil = js[js.index('function telSelbst('):js.index('function telZeichnen()')]
        node = teil + """
var P = function (n) { return { name: n }; }, liste = [];
for (var i = 0; i < 12; i++) liste.push({ id: 'k' + i, name: '030', patienten: [P('A'), P('B'), P('C')] });
var hoehe = function (r, namen) { return liste.slice(r.ab, r.bis).reduce(function (h, a) { return h + telHoehe(a, a.id === namen); }, 0); };
var aus = { fehler: [] };
[130, 200, 300, 600].forEach(function (platz) {
  for (var ab = 0; ab < 12; ab++) {
    var r = telAusschnitt(liste, 10, ab, '', platz);
    if (r.ab !== ab || r.bis <= ab || hoehe(r, '') > platz) aus.fehler.push(['zu', platz, ab, r]);
    for (var i = r.ab; i < r.bis; i++) {
      var o = telAusschnitt(liste, 10, ab, 'k' + i, platz);
      if (o.ab > i || o.bis <= i || hoehe(o, 'k' + i) > platz) aus.fehler.push(['auf', platz, i, o]);
    }
  }
});
aus.leer = telAusschnitt([], 3, 0, '', 500);
aus.drei = telAusschnitt(liste, 3, 0, '', 900);
aus.neu = telAusschnitt(liste, 3, 0, 'k3', 900);   // ein neuer Anrufer oben schiebt den aufgeklappten nach unten
console.log(JSON.stringify(aus));"""
        r = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        self.assertEqual(r, {'fehler': [], 'leer': {'ab': 0, 'bis': 0}, 'drei': {'ab': 0, 'bis': 3}, 'neu': {'ab': 1, 'bis': 4}})

    @unittest.skipUnless(shutil.which('node'), 'node fehlt')
    def test_sichtschutz_macos(self):
        # Kacheln des Sichtschutzes: Lage wie unter Windows (schutz_test.go), Farben gemischt wie in schutz.go
        js = (ORDNER / 'symbol-macos.js').read_text(encoding='utf-8')
        js = js[js.index('function schutzMischen('):js.index('// Symbol aus Strichen')] + """
var g = function (l) { return l.map(function (n) { return { Gruppe: n }; }); };
console.log(JSON.stringify([schutzLage(g([1, 1, 2, 2]), 1920, 1), schutzLage(g([2, 2]), 1920, 1), schutzLage(g([1, 1, 2, 2]), 640, 0.85)[0] > 0,
  schutzLage([], 1920, 1), schutzMischen(0, 0xffffff, 1), schutzMischen(0x12695d, 0, 0)]));"""
        r = json.loads(subprocess.run(['node', '-e', js], capture_output=True, text=True, check=True).stdout)
        self.assertEqual(r, [[605, 777, 985, 1157], [795, 967], True, [], 0xffffff, 0x12695d])

    @unittest.skipUnless(gtk(), 'GTK oder Xvfb fehlt')
    def test_sichtschutz_linux(self):
        with tempfile.TemporaryDirectory() as t:
            r = subprocess.run(['xvfb-run', '-a', '-s', '-screen 0 1366x768x24', PYTHON, '-c', SICHTSCHUTZ, str(ORDNER / 'symbol-linux.py')],
                               capture_output=True, text=True, timeout=60, env={**os.environ, 'PRAXISHERZ_DATEN': t})
        self.assertEqual(r.stdout.strip(), 'gut', r.stderr)

    def test_jssip_gleich(self):
        # Telefon im Agent und Telefonfenster nutzen dieselbe Fassung der Bibliothek
        self.assertEqual((ORDNER / 'ton/jssip.js').read_bytes(), (ORDNER.parents[2] / 'modules/telefon/public/assets/jssip.js').read_bytes())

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
            bild = [os.environ['PH_BILD'], os.environ['PH_BILD'].replace('.png', '-tel.png')] if os.environ.get('PH_BILD') else []
            r = subprocess.run(['xvfb-run', '-a', PYTHON, '-c', LINUX, str(ORDNER / 'symbol-linux.py'), str(FAELLE), t, *bild], capture_output=True, text=True, timeout=60)
        self.assertEqual(r.stdout.strip(), 'gut', r.stderr)


if __name__ == '__main__':
    unittest.main()
