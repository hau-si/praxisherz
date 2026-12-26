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
    a.oeffnen({'kennung': 'b' * 16, 'titel': 'Anruf von 0305550100', 'patienten': [(n, True, True)], 'server': False, 'zeile': '', 'telefon': None})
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

# „Notfall“ und „Leise“ am Sichtschutz: Maus und Tasten kommen als Ereignisse der Fenster, die Uhr läuft echt.
SCHUTZRUF = SICHTSCHUTZ[:SICHTSCHUTZ.index('s.oeffnen(5)')] + r"""
Gdk = g['Gdk']; E = Gdk.EventType
gerufen = []
class N:
    v = {}
    zeigen = lambda self, v: s.ruf_zeigen(v)
    tun = lambda self, wer: gerufen.append(wer)
s.notruf = N()
rufknopf = lambda i, w, gr, st: {'ID': i, 'Text': i, 'W': w, 'H': 60, 'Gr': gr, 'Rand': 0xd9695c, 'Grund': 0x7d1a10, 'Voll': 0xc0392b, 'Schrift': 0xffffff, 'Striche': st}
a['Ruf'] = [rufknopf('laut', 164, 19, strich), rufknopf('leise', 88, 17, [])]
AN = {'An': True, 'Raum': 'Empfang'}
def maus(wer, art):
    e = Gdk.Event.new(art)
    e.window = s.rufe[wer].get_event_window()
    if art in (E.BUTTON_PRESS, E.BUTTON_RELEASE):
        e.button.button = 1
    s.rufe[wer].event(e)
def taste(wer, art, wert):
    e = Gdk.Event.new(art); e.window = s.haupt.get_window(); e.key.keyval = wert
    s.rufe[wer].event(e)
def halten(sek):
    bis = time.monotonic() + sek
    while time.monotonic() < bis:
        while Gtk.events_pending():
            Gtk.main_iteration()
        time.sleep(.005)
def ort(wer):
    k = s.rufe[wer]
    return (*k.translate_coordinates(s.haupt, 0, 0), k.get_allocated_width(), k.get_allocated_height())
for kacheln, anmelden in (([], False), (a['Kacheln'], False), (a['Kacheln'], True)):     # auch ohne Schaltflächen und ohne Marke der Karte
    a['Kacheln'], a['Anmelden'] = kacheln, anmelden
    for v in ({}, {'An': False, 'Raum': 'Empfang'}, {'An': True, 'Raum': ''}):
        N.v = v
        s.oeffnen(5); warte()
        assert not s.ruf_kasten.get_mapped(), v
        s.schliessen()
    N.v = AN
    s.oeffnen(5); warte()
    assert ort('laut') == (1366 - 28 - 164, 28, 164, 60) and ort('leise') == (1366 - 28 - 164 - 12 - 88, 28, 88, 60), (ort('laut'), ort('leise'))
    assert s.ruf_zeile.get_text() == '1 Sekunde halten · Empfang' and s.ruf_zeile.translate_coordinates(s.haupt, 0, 0)[1] >= 88
    assert s.haupt.get_focus() is (s.knopfliste['anmelden'] if anmelden else None), 'eine Taste darf weder rufen noch stempeln'
    s.schliessen()
s.oeffnen(5); warte()
maus('laut', E.BUTTON_PRESS); halten(.1); maus('laut', E.BUTTON_RELEASE); halten(1.3)
assert not gerufen and s.ruf_text == s.HALTEN, 'kurzer Klick'
maus('laut', E.BUTTON_PRESS); halten(.6); maus('laut', E.LEAVE_NOTIFY); halten(1)
assert not gerufen, 'verlassen'
s.wartet = True                       # die Anmeldung wird gerade geprüft
maus('laut', E.BUTTON_PRESS); halten(1.5); maus('laut', E.BUTTON_RELEASE)
assert gerufen == ['laut'] and s.ruf_zeile.get_text() == 'Ruf geht hinaus …', (gerufen, s.ruf_zeile.get_text())
s.ruf_zeigen(AN, True)
assert s.ruf_zeile.get_text() == '1 Sekunde halten · Empfang' and s.fenster, 'der Sichtschutz bleibt zu'
g['im_hintergrund'] = lambda *x, **y: None
s.wartet = False
s.sitzung('aus', 'Diesen PC herunterfahren?'); warte()
assert s.frage and s.frage.get_mapped() and not s.frage.get_decorated(), '„Verkleinern“ an der Rückfrage nähme den Sichtschutz mit'
geholt = []
s.haupt.deiconify = lambda: geholt.append(1)
e = Gdk.Event.new(E.WINDOW_STATE); e.window = s.haupt.get_window(); e.window_state.new_window_state = Gdk.WindowState.ICONIFIED
s.haupt.event(e)
assert geholt, 'verkleinert, der Schreibtisch liegt offen'
maus('leise', E.BUTTON_PRESS); halten(1.3); maus('leise', E.BUTTON_RELEASE)
assert gerufen == ['laut', 'leise'] and s.ruf_zeile.get_text() == '1 Sekunde halten · Empfang', (gerufen, s.ruf_zeile.get_text())
taste('laut', E.KEY_PRESS, Gdk.KEY_space); halten(.3); taste('laut', E.KEY_RELEASE, Gdk.KEY_space); halten(1)
assert len(gerufen) == 2, 'Taste kurz'
for _ in range(24):                   # gehalten, meldet sich immer wieder
    taste('laut', E.KEY_PRESS, Gdk.KEY_Return); halten(.1)
taste('laut', E.KEY_RELEASE, Gdk.KEY_Return)
assert len(gerufen) == 3, gerufen
maus('laut', E.BUTTON_PRESS); halten(.3); s.ruf_zeigen({'An': True, 'Raum': ''}); halten(1)
assert len(gerufen) == 3 and not s.ruf_kasten.get_mapped(), 'ausgeschaltet'
s.ruf_zeigen(AN); maus('laut', E.BUTTON_PRESS); halten(.3); s.schliessen(); halten(1)
assert len(gerufen) == 3, 'Karte aufgelegt'
print('gut')
"""


NOTRUF = r"""
import json, os, sys, time
q = open(sys.argv[1], encoding='utf-8').read().rstrip()
g = {'__name__': 'symbol'}
exec(compile(q[:-6], 'symbol', 'exec'), g)
Gtk, daten = g['Gtk'], os.environ['PRAXISHERZ_DATEN']
def stand(roh, v):
    json.dump(v, open(daten + '/antwort.json', 'w'))
    open(daten + '/notruf.json', 'w').write(roh)
def warte(s=.6):
    ende = time.time() + s
    while time.time() < ende:
        while Gtk.events_pending():
            Gtk.main_iteration()
        time.sleep(.01)
def rufe():
    try:
        return [json.loads(z) for z in open(daten + '/rufe')]
    except OSError:
        return []
def knoepfe(w):
    aus = {w.get_child().get_text(): w} if isinstance(w, Gtk.Button) else {}
    if isinstance(w, Gtk.Container):
        w.forall(lambda x: aus.update(knoepfe(x)))
    return aus
T = lambda art, x, y, w, h, **m: {'Art': art, 'X': x, 'Y': y, 'W': w, 'H': h, 'Farbe': 0xc0392b, 'Gr': 20, **m}
class S:
    haupt, grund, stand = None, '#000000', []
    def ruf_zeigen(self, v, antwort=False): self.stand.append((v.get('Raum'), antwort))
s = S()
n = g['Notruf'](s)
n.tick()
assert not any(n.fenster.values()) and len(rufe()) == 1
n.tick(); n.tick(); n.tick()
assert len(rufe()) == 1, 'ohne Ruf ruft das Symbol jede halbe Sekunde das Programm auf'
gross = {'B': 620, 'H': 260, 'Teile': [T('kasten', 0, 0, 620, 168), T('punkt', 28, 46, 76, 76, Farbe=0xffffff), T('text', 128, 48, 470, 72, Text='Empfang ' * 30,
                                                                                              Gr=52, Fett=True, Farbe=0xffffff),
    T('text', 28, 170, 564, 40, Text='Ein langer Satz ' * 12, Gr=13, Umbruch=True, Farbe=0), T('kasten', 28, 200, 310, 50, Rund=10, Farbe=0x12695d),
    T('text', 28, 200, 310, 50, Text='Ich komme', Aktion='komme:x', Lage='mitte', Farbe=0xffffff)]}
klein = {'B': 320, 'H': 120, 'Teile': [T('text', 16, 60, 140, 38, Text='Beendet', Aktion='beendet:y')]}
stand('{"id":1}', {'An': True, 'Raum': 'Labor', 'Gross': gross, 'Klein': klein, 'Punkt': 'auf:z', 'Ton': True, 'Zeigt': ['a1', 'b2']})
n.tick(); warte()
f = n.fenster['gross']
groessen = [n.fenster[w].get_size() for w in ("gross", "klein", "punkt")]
assert f.is_visible() and not f.get_accept_focus() and groessen == [(620, 260), (320, 120), (16, 16)], groessen
assert f.get_position()[0] == (1366 - 620) // 2, f.get_position()
assert ['gezeigt', '0', 'a1', 'b2'] in rufe(), rufe()
n.tick(); warte(.2); n.tick(); warte(.2)
assert sum(r[:1] == ['gezeigt'] for r in rufe()) == 1, 'gezeigt nur einmal'
assert os.path.exists(daten + '/ton'), 'kein Ton'
if len(sys.argv) > 2:
    import subprocess
    subprocess.run(['import', '-window', 'root', sys.argv[2]])
# Sichtschutz kommt dazu: Das Fenster hängt jetzt an ihm und bleibt darüber
assert ('Labor', False) in s.stand
decke = Gtk.Window(); decke.show_all(); s.haupt = decke
n.tick(); n.tick(); warte()
assert n.fenster['gross'] is not f and n.fenster['gross'].get_transient_for() is decke
s.haupt = None
decke.destroy()
n.tick(); n.tick(); warte()
# Klick: der Auftrag geht hinaus, die Antwort zeigt sich sofort
json.dump({'An': True, 'Klein': klein, 'Zeigt': ['a1']}, open(daten + '/antwort.json', 'w'))
knoepfe(n.fenster['gross'])['Ich komme'].clicked(); warte()
assert ['tun', 'komme:x'] in rufe() and n.fenster['gross'] is None and n.fenster['punkt'] is None and n.fenster['klein'], rufe()
assert n.spieler is None, 'Ton läuft weiter'
stand('{}', {'An': True}); n.nach = 0; n.tick(); warte()
assert not any(n.fenster.values())
# Neustart, während ein Fehler dasteht (nichts in notruf.json, „nach“ wieder 0): Er läuft trotzdem ab
json.dump({'An': True, 'Gross': gross}, open(daten + '/antwort.json', 'w')); n.roh = None; n.tick(); warte(.2)
assert n.fenster['gross']
json.dump({'An': True}, open(daten + '/antwort.json', 'w')); n.tick(); n.tick(); warte(.2)
assert not n.fenster['gross'], 'Fehler bleibt stehen'
# Menü: Notfall steht ganz oben
symbol = g['Symbol'](); symbol.notruf = n; n.v = {'An': True, 'Raum': 'Labor'}
symbol.aktualisieren()
assert [m.get_label() for m in symbol.menue.get_children()][:2] == ['Notfall: Labor', 'Leise Hilfe rufen']
symbol.menue.get_children()[0].activate(); warte()
assert ['tun', 'laut'] in rufe()
# Bildschirm gesperrt: nur zu hören; nach dem Entsperren meldet das Symbol den Ruf noch einmal, jetzt als gesehen
zu = [True]; n.gesperrt = lambda: zu[0]
n.zeigen({'Zeigt': ['c3']}); n.zeigen({'Zeigt': ['c3']}); warte()
assert [r for r in rufe() if 'c3' in r] == [['gezeigt', '1', 'c3']], rufe()
zu[0] = False
n.zeigen({'Zeigt': ['c3']}); n.zeigen({'Zeigt': ['c3']}); warte()
assert [r for r in rufe() if 'c3' in r] == [['gezeigt', '1', 'c3'], ['gezeigt', '0', 'c3']], rufe()
print('gut')
"""
OFFEN = NOTRUF.split("T = lambda art")[0] + r"""
class S:
    haupt, grund = None, '#000000'
    def ruf_zeigen(self, v, antwort=False): pass
s = S(); s.haupt = None
o = g['Offen'](s, None, g['Notruf'](s))
gefragt = []
antwort = {}
def hinter(args, fertig): gefragt.append(args); fertig(0, json.dumps(antwort.get(' '.join(args), {})))
g['im_hintergrund'] = hinter
def marke(k):
    p = daten + '/offen.json'
    if k: open(p, 'w').write(json.dumps({'kennung': k}))
    elif os.path.exists(p): os.remove(p)
T = lambda x, y, text, **m: {'Art': 'text', 'X': x, 'Y': y, 'W': 200, 'H': 30, 'Text': text, 'Gr': 13, 'Farbe': 0, **m}
karte = lambda name: {'B': 340, 'H': 200, 'Teile': [T(10, 10, name), T(10, 60, 'Oeffnen', Aktion='oeffnen')]}
def texte(w):
    aus = [w.get_text()] if isinstance(w, Gtk.Label) else []
    if isinstance(w, Gtk.Container): w.forall(lambda x: aus.extend(texte(x)))
    return aus
o.tick(); assert not gefragt, 'ohne Marke fragt niemand'
a, b = 'a' * 16, 'b' * 16
marke(a); antwort['--offen'] = {'Kennung': a, 'Flaeche': karte('Muster')}; o.tick(); warte(.2)
f = o.fenster['offen']
assert f.is_visible() and not f.get_accept_focus() and f.get_size() == (340, 200) and 'Muster' in texte(f)
o.tick(); o.tick(); assert len(gefragt) == 1, 'nur einmal geholt'
# anderer Patient: Der vorige ist schon weg, bevor der neue da ist; eine Antwort zu einer anderen Kennung zeigt nichts
marke(b); o.tick(); warte(.1)
assert o.fenster['offen'] is None, 'voriger Patient steht noch da'
o.kennung = ''; antwort['--offen'] = {'Kennung': b, 'Flaeche': karte('Beispiel')}; o.tick(); warte(.1); assert 'Beispiel' in texte(o.fenster['offen'])
# Sichtschutz, Marke weg, Klick, gesperrt
s.haupt = object(); o.tick(); assert o.fenster['offen'] is None; s.haupt = None
marke(''); o.tick(); marke(b); o.tick(); warte(.1); assert o.fenster['offen']
knoepfe(o.fenster['offen'])['Oeffnen'].clicked(); assert o.fenster['offen'] is None and gefragt[-1] == ['--offen', 'tun', b, 'oeffnen'], gefragt[-1]
o.tick(); assert o.fenster['offen'] is None, 'nach dem Klick bleibt es zu'
marke(''); o.tick(); marke(b); o.tick(); o.weg(); assert o.fenster['offen'] is None and gefragt[-1] == ['--offen', 'zu']
print('gut')
"""
PROGRAMM = """#!%s
import json, os, sys
d = os.environ['PRAXISHERZ_DATEN']
if sys.argv[1] == '--notruf':
    open(d + '/rufe', 'a').write(json.dumps(sys.argv[2:]) + '\\n')
    if sys.argv[2:] == ['klang']:
        print(json.dumps({'lang': d + '/lang.wav', 'kurz': d + '/kurz.wav'}))
    elif sys.argv[2:3] != ['gezeigt'] and os.path.exists(d + '/antwort.json'):
        print(open(d + '/antwort.json').read())
else:
    print('{}')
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

    @unittest.skipUnless(gtk(), 'GTK oder Xvfb fehlt')
    def test_ruf_am_sichtschutz_linux(self):
        """„Notfall“ und „Leise“ am Sichtschutz: Lage, nur mit Raum, nur nach einer Sekunde Halten; auch bei offener Rückfrage und laufender Prüfung."""
        with tempfile.TemporaryDirectory() as t:
            r = subprocess.run(['xvfb-run', '-a', '-s', '-screen 0 1366x768x24', PYTHON, '-c', SCHUTZRUF, str(ORDNER / 'symbol-linux.py')],
                               capture_output=True, text=True, timeout=90, env={**os.environ, 'PRAXISHERZ_DATEN': t})
        self.assertEqual(r.stdout.strip(), 'gut', r.stderr)

    @unittest.skipUnless(gtk(), 'GTK oder Xvfb fehlt')
    def test_notruf_linux(self):
        """Notfallruf: Fenster mit fester Größe über dem Sichtschutz, ohne Tastatur zu nehmen, Ton, Klick, „gezeigt“ nur einmal (Programm nachgestellt)."""
        with tempfile.TemporaryDirectory() as t:
            Path(t, 'bin').mkdir()
            for name, inhalt in (('programm', PROGRAMM % PYTHON), ('bin/pw-play', '#!/bin/sh\ntouch "$PRAXISHERZ_DATEN/ton"\nexec sleep 30\n')):
                Path(t, name).write_text(inhalt)
                Path(t, name).chmod(0o755)
            bild = [os.environ['PH_BILD']] if os.environ.get('PH_BILD') else []
            r = subprocess.run(['xvfb-run', '-a', '-s', '-screen 0 1366x768x24', PYTHON, '-c', NOTRUF, str(ORDNER / 'symbol-linux.py'), *bild], capture_output=True, text=True,
                               timeout=60, env={**os.environ, 'PRAXISHERZ_DATEN': t, 'PRAXISHERZ_PROGRAMM': t + '/programm', 'PATH': t + '/bin:' + os.environ['PATH']})
        self.assertEqual(r.stdout.strip(), 'gut', r.stderr)
        self.assertIn('GLib.timeout_add(500, notruf.tick)', (ORDNER / 'symbol-linux.py').read_text(encoding='utf-8'))

    @unittest.skipUnless(gtk(), 'GTK oder Xvfb fehlt')
    def test_offen_linux(self):
        """Fenster „Offene Ziffern“: nur mit Marke, nie der vorige Patient, weg bei Sichtschutz, Klick und Sperren."""
        with tempfile.TemporaryDirectory() as t:
            Path(t, 'programm').write_text(PROGRAMM % PYTHON)
            Path(t, 'programm').chmod(0o755)
            r = subprocess.run(['xvfb-run', '-a', '-s', '-screen 0 1366x768x24', PYTHON, '-c', OFFEN, str(ORDNER / 'symbol-linux.py')], capture_output=True, text=True,
                               timeout=60, env={**os.environ, 'PRAXISHERZ_DATEN': t, 'PRAXISHERZ_PROGRAMM': t + '/programm'})
        self.assertEqual(r.stdout.strip(), 'gut', r.stderr)
        self.assertIn('GLib.timeout_add(500, offen.tick)', (ORDNER / 'symbol-linux.py').read_text(encoding='utf-8'))

    def test_offen_ueberall(self):
        """Dieselben Befehle auf Linux und Mac; das Skript für den Mac räumt vor dem Holen auf und schließt beim Sperren."""
        linux, mac = ((ORDNER / n).read_text(encoding='utf-8') for n in ('symbol-linux.py', 'symbol-macos.js'))
        for z in ("'--offen'", "'tun'", "'zu'"):
            self.assertIn(z, linux)
            self.assertIn(z, mac)
        takt = mac.split('function offenTick()', 1)[1].split('\n}', 1)[0]
        self.assertLess(takt.index('offenWeg();\n    offen.kennung = k;'), takt.index("['--offen']"))
        self.assertIn('offenWeg()', mac.split("'telGesperrt:'", 1)[1].split('\n', 1)[0])

    @unittest.skipUnless(shutil.which('node'), 'node fehlt')
    def test_notruf_macos(self):
        """Notfallruf am Mac: Ablauf mit nachgestellten Fenstern (ohne Mac) – Aufträge, „gezeigt“ nur einmal und nach Fehlern erneut, Ebene über dem Sichtschutz."""
        mac = (ORDNER / 'symbol-macos.js').read_text(encoding='utf-8')
        js = """
var gesetzt = [], hinweise = [], ziel = {}, anruf = { fenster: null }, schutz = { fenster: [], rufe: [] }, PROG = 'x', roh = '';
var alles = new Proxy(function () {}, {
  get: function (o, k) { return k === Symbol.toPrimitive ? function () { return 0; } : k === 'isNil' ? function () { return false; } : alles; },
  set: function (o, k, w) { gesetzt.push([String(k), typeof w === 'number' ? w : null]); return true; },
  apply: function () { return alles; }
});
var $ = alles, ObjC = { unwrap: function (v) { return v === alles ? roh : v; }, registerSubclass: function () {} };
function lauf() { return antwort; }
function hinweis(t, x) { hinweise.push(x); }
function telFarbe() { return alles; }
var antwort = '';
""" + mac[mac.index('var NOTRUF_DATEI'):mac.index('var tel = { fenster')] + """
var rufe = [];
notrufFragen = function (args, fertig) { rufe.push({ a: args.slice(1).join(' '), f: fertig }); };
ObjC.unwrap = function (v) { return v === alles ? roh : v; };
var flaeche = notrufFlaeche; notrufFlaeche = function (wo, i) { roh = []; flaeche(wo, i); roh = text; };
var text = '{"id":"a"}'; roh = text;
var teile = [{ Art: 'kasten', X: 0, Y: 0, W: 9, H: 9 }, { Art: 'text', X: 0, Y: 0, W: 9, H: 9, Gr: 14, Text: 'Ich komme', Aktion: 'komme:a' }];
antwort = JSON.stringify({ An: true, Raum: 'Labor', Gross: { B: 620, H: 300.2, Teile: teile }, Klein: null, Punkt: 'auf:b', Ton: true, Zeigt: ['a'] });
var aus = [];
notrufTick();
aus.push(notruf.aktionen.join(' '), rufe.map(function (r) { return r.a; }).join('|'));
aus.push(gesetzt.some(function (g) { return g[0] === 'level' && g[1] > 1000; }), !!notruf.fenster.gross);
notruf.runde = 1; notrufTick();
aus.push(rufe.length);                       // „gezeigt“ nicht noch einmal
rufe[0].f('', 1); notruf.runde = 1; notrufTick();
aus.push(rufe.length);                       // ging nicht hinaus: noch einmal
notrufTun('komme:a'); notrufTun('beendet'); notrufTun('laut');
aus.push(rufe.slice(2).map(function (r) { return r.a; }).join('|'));   // ein Ruf wartet nicht, ein zweiter Klick schon
rufe[2].f('', 1); aus.push(hinweise.length);
rufe[2].f(JSON.stringify({ An: true, Gross: null, Klein: null, Punkt: '', Zeigt: [] }), 0);
aus.push(!!notruf.fenster.gross, notruf.gemeldet.length, notruf.laeuft);
notruf.gesperrt = true; notrufZeigen({ Zeigt: ['c'] }); notrufZeigen({ Zeigt: ['c'] });
ENTSPERRT
notrufZeigen({ Zeigt: ['c'] });
aus.push(rufe.slice(4).map(function (r) { return r.a; }).join('|'));   // nach dem Entsperren noch einmal, jetzt als gesehen
roh = text = '{}'; notruf.nach = 0; notruf.runde = 1;      // Neustart, während ein Fehler dasteht: Er läuft trotzdem ab
antwort = JSON.stringify({ An: true, Gross: { B: 620, H: 300, Teile: teile } }); notrufTick(); aus.push(!!notruf.fenster.gross);
antwort = '{"An":true}'; notrufTick(); notrufTick(); aus.push(!!notruf.fenster.gross);
console.log(JSON.stringify(aus));"""
        js = js.replace('ENTSPERRT', re.search(r"'entsperrt:': .*?implementation: function \(\) \{ (.*?) \} \}", mac).group(1))
        r = json.loads(subprocess.run(['node', '-e', js], capture_output=True, text=True, check=True).stdout)
        self.assertEqual(r, ['komme:a auf:b', 'gezeigt 0 a', True, True, 1, 2, 'tun komme:a|tun laut', 1, False, 0, False, 'gezeigt 1 c|gezeigt 0 c', True, False])
        for teil in ("notrufTick();\n$.NSTimer", "try { notrufAbholen(); }", "'notrufTick:', null, true), $.NSModalPanelRunLoopMode)",
                     "'notrufLaut:'", "eintrag('Leise Hilfe rufen', 'notrufLeise:')"):
            self.assertIn(teil, mac)

    @unittest.skipUnless(shutil.which('node'), 'node fehlt')
    def test_ruf_am_sichtschutz_macos(self):
        """„Notfall“ und „Leise“ am Sichtschutz des Macs mit nachgestellten Fenstern: nur mit Raum, nur nach einer Sekunde Halten; auch bei laufender Prüfung."""
        mac = (ORDNER / 'symbol-macos.js').read_text(encoding='utf-8')
        js = """
var uhr = 1000000, gerufen = [], gesetzt = [], ziel = {}, PROG = 'x', schutz = { fenster: [1], rufe: [], teile: { grund: 0 }, seit: 5, wartet: false, f: 1 };
Date.now = function () { return uhr; };
function ding(name) {
  var o = { name: name, frame: { origin: { x: 0, y: 0 }, size: { width: 60, height: 20 } } };
  return new Proxy(o, { get: function (o, k) { if (k in o) return o[k]; if (k === 'alloc') return ding(name);
    if (/^init|^timer/.test(String(k))) return function () { return ding(name); };
    return function () { return o; }; },
    set: function (o, k, w) { o[k] = w; gesetzt.push([name, String(k), w]); return true; } });
}
var $ = new Proxy(function (t) { return t; }, { get: function (f, k) {
  if (k === 'NSMakeRect') return function (x, y, w, h) { return { origin: { x: x, y: y }, size: { width: w, height: h } }; };
  if (k === 'NSMakePoint') return function (x, y) { return { x: x, y: y }; };
  if (k === 'NSRunLoop') return { currentRunLoop: { addTimerForMode: function () {} } };
  if (k === 'NSScreen') return { screens: { objectAtIndex: function () { return { frame: { origin: { x: 0, y: 0 }, size: { width: 1366, height: 768 } } }; } } };
  return ding(String(k)); } });
var ObjC = { registerSubclass: function () {}, unwrap: function (v) { return v; } };
function telFarbe(c) { return c; }
function schutzBild() { return 1; }
function schutzText(i, t) { var o = ding('text'); o.stringValue = t; return o; }
function schutzMeldung(t) { gerufen.push('Meldung ' + t); }
""" + mac[mac.index('// Auftrag im Hintergrund: W'):mac.index('function schutzStempeln(')] + mac[mac.index('var RUF_HALTEN'):mac.index('var tel = { fenster')] + """
var fragen = [];
function notrufTun(a) { gerufen.push(a); }
function notrufFragen(args, fertig, eingabe) { fragen.push([args[0], eingabe, fertig]); }
function halten(ms, schritt) { for (var i = 0; i < ms; i += schritt || 40) { uhr += schritt || 40; rufTakt(); } }
var aus = [];
rufStand({ An: true, Raum: 'Empfang' }); aus.push(!!ruf.fenster);                       // kein Aussehen bekommen
schutz.rufe = [{ ID: 'laut', Text: 'Notfall', W: 164, H: 60, Gr: 19, Striche: [[1, 1, 2, 2, 1]] }, { ID: 'leise', Text: 'Leise', W: 88, H: 60, Gr: 17 }];
rufStand({ An: false, Raum: 'Empfang' }); aus.push(!!ruf.fenster);
rufStand({ An: true, Raum: '' }); aus.push(!!ruf.fenster);
rufStand({ An: true, Raum: 'Empfang' }); aus.push(!!ruf.fenster, ruf.knoepfe.map(function (k) { return [k.id, k.x, k.w].join(' '); }).join('|'), rufZeile());
aus.push(gesetzt.some(function (g) { return g[1] === 'level' && g[2] > 1000; }), gesetzt.some(function (g) { return g[1] === 'worksWhenModal' && g[2] === true; }));
rufDruck(''); halten(1500); aus.push(gerufen.length);                                    // daneben gedrückt
rufDruck('laut'); halten(900); rufUeber(''); halten(2000); aus.push(gerufen.length, rufZeile());   // zu früh losgelassen
rufDruck('laut'); halten(600); rufUeber('leise'); rufUeber('laut'); halten(2000); aus.push(gerufen.length);    // verlassen
rufDruck('laut'); halten(3000, 3000); aus.push(gerufen.length); rufUeber('');             // das Programm stockte
schutzFragen(['--schutz-anmelden'], 'x', function () {}); schutzFragen(['--schutz-stempel'], '', function () {});
rufDruck('laut'); rufDruck('leise'); halten(5000); aus.push(gerufen.join(), rufZeile(), fragen.length);
rufStand({ An: true, Raum: 'Empfang' }, true); aus.push(rufZeile());
rufDruck('leise'); halten(1200); aus.push(gerufen.join(), rufZeile());
schutz.seit = 6; fragen[0][2]('zu spät', 1); aus.push(schutz.wartet);                      // Antwort für einen früheren Sichtschutz
rufDruck('laut'); rufSchliessen(); halten(1500); aus.push(gerufen.length, !!ruf.fenster);  // Karte aufgelegt
console.log(JSON.stringify(aus));"""
        r = json.loads(subprocess.run(['node', '-e', js], capture_output=True, text=True, check=True).stdout)
        halten = '1 Sekunde halten · Empfang'
        self.assertEqual(r, [False, False, False, True, 'laut 236 164|leise 136 88', halten, True, True, 0, 0, halten, 0, 0, 'laut', 'Ruf geht hinaus …', 1, halten,
                             'laut,leise', halten, True, 2, False])
        self.assertIn('rufSchliessen();', mac[mac.index('function schutzSchliessen('):mac.index('function schutzText(')])
        self.assertNotIn('laufMit', mac)     # nichts am Sichtschutz hält das Programm an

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
