// Praxisherz-Symbol in der Menüleiste (macOS), gestartet von „praxisherz-starter --tray“ über osascript (JavaScript for
// Automation, ohne Zusatzprogramme). Inhalt und Logik kommen vom Starterprogramm („--ansicht“ liefert dieselben Zeilen wie
// das Statusfenster unter Windows); hier wird nur das Menü gezeichnet und es werden die Knöpfe weitergereicht.
// Dazu der Sichtschutz (ruhige Seite über allen Bildschirmen, solange die Mitarbeiterkarte nicht aufliegt).
// Nicht auf einem Mac geprüft.
ObjC.import('Cocoa');

var PROG = ObjC.unwrap($.NSProcessInfo.processInfo.environment.objectForKey('PRAXISHERZ_PROGRAMM'));
var TON = ObjC.unwrap($.NSProcessInfo.processInfo.environment.objectForKey('PRAXISHERZ_TON')) || '';   // Lage des Telefons im Agent (ton.go), leer = keines
var PUNKT = ['🟢', '🟡', '🔴', '⚪️', '🔵'];
var ansicht = {};

function lauf(args) {
  var task = $.NSTask.alloc.init;
  task.launchPath = $(PROG);
  task.arguments = $(args);
  var pipe = $.NSPipe.pipe;
  task.standardOutput = pipe;
  task.standardError = $.NSFileHandle.fileHandleWithNullDevice;
  try { task.launch; } catch (e) { return ''; }
  var data = pipe.fileHandleForReading.readDataToEndOfFile;
  task.waitUntilExit;
  return ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding)) || '';
}

function hinweis(titel, text) {
  var a = $.NSAlert.alloc.init;
  a.messageText = $(titel);
  a.informativeText = $(text);
  a.addButtonWithTitle($('OK'));
  if (schutz.fenster.length) a.window.level = 1001;   // über dem Sichtschutz
  $.NSApplication.sharedApplication.activateIgnoringOtherApps(true);
  a.runModal;
}

// ---- Sichtschutz (Wunsch des Nutzers 19.12.2026): ruhige Seite über allen Bildschirmen, solange sichtschutz.json „an“ sagt ----
// Texte und alles, was den Server braucht, kommen vom Starterprogramm (--schutz, --schutz-anmelden, --schutz-stempel,
// --schutz-knopf; schutz_skript.go). Jeder Schritt ist abgefangen: Ein Fehler hier darf das Symbol in der Menüleiste nicht beenden.
var SCHUTZ_DATEI = '/Library/Application Support/Praxisherz/sichtschutz.json';
var schutz = { fenster: [], seit: 0, weg: 0, runde: 0, teile: {}, knoepfe: {}, kacheln: [], rufe: [], wartet: false, f: 1 };

ObjC.registerSubclass({
  name: 'PraxisherzSchutzFenster',
  superclass: 'NSWindow',
  methods: {
    'canBecomeKeyWindow': { types: ['bool', []], implementation: function () { return true; } },
    'canBecomeMainWindow': { types: ['bool', []], implementation: function () { return true; } }
  }
});

function schutzDatei() {
  try {
    var data = $.NSData.dataWithContentsOfFile($(SCHUTZ_DATEI));
    if (!data || data.isNil()) return 0;
    var d = JSON.parse(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding)) || '{}');
    return d && d.an === true ? (parseInt(d.seit, 10) || 1) : 0;
  } catch (e) { return 0; }
}

function schutzAnsicht() {
  try { var a = JSON.parse(lauf(['--schutz']) || '{}'); return a && typeof a === 'object' ? a : {}; } catch (e) { return {}; }
}

function schutzSchliessen() {
  schutz.fenster.forEach(function (f) { try { f.orderOut(null); f.close; } catch (e) {} });
  rufSchliessen();
  schutz.fenster = []; schutz.seit = 0; schutz.wartet = false; schutz.teile = {}; schutz.knoepfe = {}; schutz.kacheln = [];
  schwebt.schutz = [];
}

function schutzText(inhalt, text, groesse, fett) {
  var t = $.NSTextField.labelWithString($(text || ''));
  t.font = fett ? $.NSFont.boldSystemFontOfSize(groesse) : $.NSFont.systemFontOfSize(groesse);
  t.textColor = $.NSColor.whiteColor;
  inhalt.addSubview(t);
  return t;
}

// Mittig setzen: Breite aus dem Inhalt, y von unten (Cocoa zählt von unten).
function schutzMitte(teil, breite, y) {
  teil.sizeToFit;
  var g = teil.frame.size;
  teil.setFrameOrigin($.NSMakePoint(Math.round((breite - g.width) / 2), y));
}

function schutzOeffnen(seit) {
  var a = schutzAnsicht();
  if (!a.An) return;
  schutz.seit = seit;
  telSchliessen();   // keine Namen neben dem Sichtschutz
  var farbe = telFarbe(schutzGrund(a));
  var schirme = $.NSScreen.screens;
  var zahl = schirme.count;
  for (var i = 0; i < zahl; i++) {
    var schirm = schirme.objectAtIndex(i);
    var f = $.PraxisherzSchutzFenster.alloc.initWithContentRectStyleMaskBackingDefer(schirm.frame, 0, 2, false);
    f.releasedWhenClosed = false;
    f.backgroundColor = farbe;
    f.level = 1000;                    // über allen Fenstern (wie ein Bildschirmschoner)
    f.collectionBehavior = 1 | 16;     // auf allen Schreibtischen, bleibt beim Wechsel stehen
    f.setFrameDisplay(schirm.frame, true);
    if (i === 0) schutzInhalt(f, a, schirm.frame.size.width, schirm.frame.size.height);
    f.orderFrontRegardless;
    schutz.fenster.push(f);
  }
  app.activateIgnoringOtherApps(true);
  if (schutz.fenster.length) schutz.fenster[0].makeKeyAndOrderFront(null);
  schutz.rufe = a.Ruf || [];
  rufStand(notruf.v);
}

function schutzGrund(a) { return a.Aussehen === 'c' ? 0x12695d : 0; }

// anteil 0 = a, 1 = b (0xRRGGBB); wie mischen in schutz.go
function schutzMischen(a, b, anteil) {
  return [16, 8, 0].reduce(function (c, i) { var x = a >> i & 255; return c | Math.round(x + ((b >> i & 255) - x) * anteil) << i; }, 0);
}

// Kacheln (Aussehen, Farben und Striche liefert das Starterprogramm, schutz.go): Lage von links für die sichtbaren, zusammen mittig; zwischen
// Arbeitszeit (Gruppe 1) und PC (Gruppe 2) eine größere Lücke. f < 1 = kleiner Bildschirm.
var KACHEL_B = 158, KACHEL_H = 118;
function schutzLage(kacheln, breite, f) {
  var x = 0, lage = kacheln.map(function (k, i) {
    if (i) x += Math.round((kacheln[i - 1].Gruppe === k.Gruppe ? 14 : 50) * f);
    var hier = x;
    x += Math.round(KACHEL_B * f);
    return hier;
  });
  return lage.map(function (l) { return Math.round((breite - x) / 2) + l; });
}

// Symbol aus Strichen im 24er-Raster (Linie: x1, y1, x2, y2, Dicke; Bogen: x, y, Radius, von, bis, Dicke). Cocoa zählt von unten.
function schutzBild(striche, farbe, gr) {
  var m = gr / 24, bild = $.NSImage.alloc.initWithSize($.NSMakeSize(gr, gr));
  bild.lockFocus;
  try {
    telFarbe(farbe).setStroke;
    striche.forEach(function (s) {
      var p = $.NSBezierPath.bezierPath;
      p.lineWidth = s[s.length - 1] * m;
      p.lineCapStyle = 1;   // rund
      if (s.length === 6 && s[4] - s[3] >= 360) p.appendBezierPathWithOvalInRect($.NSMakeRect((s[0] - s[2]) * m, gr - (s[1] + s[2]) * m, 2 * s[2] * m, 2 * s[2] * m));
      else if (s.length === 6) p.appendBezierPathWithArcWithCenterRadiusStartAngleEndAngleClockwise($.NSMakePoint(s[0] * m, gr - s[1] * m), s[2] * m, -s[3], -s[4], true);
      else { p.moveToPoint($.NSMakePoint(s[0] * m, gr - s[1] * m)); p.lineToPoint($.NSMakePoint(s[2] * m, gr - s[3] * m)); }
      p.stroke;
    });
  } finally { bild.unlockFocus; }
  return bild;
}

var SCHUTZ_TUN = { pause: 'schutzPause:', geht: 'schutzGeht:', abmelden: 'schutzAbmelden:', aus: 'schutzAus:' };

// Eine Kachel: Fläche mit farbigem Rand, Symbol, Text und darüber ein unsichtbarer Knopf in voller Größe. Liefert alle Teile.
function schutzKachel(inhalt, k, grund, x, y, f) {
  var b = Math.round(KACHEL_B * f), h = Math.round(KACHEL_H * f), gr = Math.round(46 * f), teile = [];
  var ruhe = schutzMischen(grund, 0, 0.28);
  var kasten = $.NSBox.alloc.initWithFrame($.NSMakeRect(x, y, b, h));
  kasten.boxType = 4; kasten.titlePosition = 0; kasten.cornerRadius = 14 * f; kasten.borderWidth = 2;
  kasten.fillColor = telFarbe(ruhe);
  try { kasten.borderColor = telFarbe(k.Farbe); } catch (e) {}
  inhalt.addSubview(kasten); teile.push(kasten);
  try {
    var sicht = $.NSImageView.alloc.initWithFrame($.NSMakeRect(x + Math.round((b - gr) / 2), y + h - Math.round(20 * f) - gr, gr, gr));
    sicht.image = schutzBild(k.Striche, k.Farbe, gr);
    inhalt.addSubview(sicht); teile.push(sicht);
  } catch (e) {}   // ohne Symbol bleiben Farbe und Text
  var text = schutzText(inhalt, k.Text, Math.max(12, Math.round(18 * f)), false);
  text.sizeToFit;
  text.setFrameOrigin($.NSMakePoint(x + Math.round((b - text.frame.size.width) / 2), y + Math.round(20 * f)));
  teile.push(text);
  var knopf = $.NSButton.buttonWithTitleTargetAction($(''), ziel, SCHUTZ_TUN[k.ID]);
  knopf.bordered = false;
  try { knopf.setAccessibilityLabel($(k.Text)); } catch (e) {}
  knopf.setFrame($.NSMakeRect(x, y, b, h));
  inhalt.addSubview(knopf); teile.push(knopf);
  schweben('schutz', kasten, ruhe, knopf, schutzMischen(grund, 0xffffff, 0.12));
  return teile;
}

// Kachelreihe zeichnen; nach dem Stempeln noch einmal ohne die erledigten (die übrigen rücken in die Mitte).
function schutzReihe() {
  var t = schutz.teile, da = schutz.kacheln.filter(function (k) { return !schutz.knoepfe[k.ID] || !schutz.knoepfe[k.ID].weg; });
  Object.keys(schutz.knoepfe).forEach(function (id) { schutz.knoepfe[id].teile.forEach(function (w) { w.removeFromSuperview; }); schutz.knoepfe[id].teile = []; });
  schwebt.schutz = [];
  var x = schutzLage(da, t.breite, schutz.f);
  da.forEach(function (k, i) { schutz.knoepfe[k.ID] = { weg: false, teile: schutzKachel(t.inhalt, k, t.grund, x[i], t.kachelY, schutz.f) }; });
}

function schutzInhalt(f, a, breite, hoehe) {
  var inhalt = f.contentView;
  var t = schutz.teile;
  // Maß: kleiner auf kleinen Bildschirmen, damit Uhr, Kacheln und Anmeldefeld untereinander passen
  schutz.f = Math.min(1, hoehe / 740, breite / 742);
  function s(v) { return Math.round(v * schutz.f); }
  var y = Math.round(hoehe / 2) + s(190);
  t.inhalt = inhalt; t.grund = schutzGrund(a); t.breite = breite;
  t.uhr = schutzText(inhalt, a.Uhr, s(96), false); schutzMitte(t.uhr, breite, y);
  t.datum = schutzText(inhalt, a.Datum, s(24), false); schutzMitte(t.datum, breite, y - s(44));
  t.kopf = schutzText(inhalt, a.Kopf, s(28), true); schutzMitte(t.kopf, breite, y - s(110));
  t.zeile = schutzText(inhalt, a.Zeile, s(20), false); schutzMitte(t.zeile, breite, y - s(146));
  t.meldungY = y - s(186);
  t.meldung = schutzText(inhalt, ' ', Math.max(12, s(16)), false); schutzMitte(t.meldung, breite, t.meldungY);
  t.kachelY = y - s(200) - s(KACHEL_H);
  schutz.kacheln = (a.Kacheln || []).filter(function (k) { return SCHUTZ_TUN[k.ID]; });
  schutzReihe();
  if (a.Anmelden) {
    var k = $.NSButton.buttonWithTitleTargetAction($('Ohne Karte anmelden'), ziel, 'schutzAnmeldenZeigen:');
    inhalt.addSubview(k);
    schutzMitte(k, breite, y - s(362));
  }
  // Anmeldefeld (zweiter Weg ohne Karte): erst nach „Ohne Karte anmelden“ sichtbar
  var links = Math.round((breite - 280) / 2);
  t.name = $.NSTextField.alloc.initWithFrame($.NSMakeRect(links, y - s(402), 280, 26));
  t.name.placeholderString = $('Anmeldename');
  t.passwort = $.NSSecureTextField.alloc.initWithFrame($.NSMakeRect(links, y - s(436), 280, 26));
  t.passwort.placeholderString = $('Passwort');
  t.passwort.target = ziel; t.passwort.action = 'schutzAnmelden:';   // Eingabetaste im Passwortfeld
  t.los = $.NSButton.buttonWithTitleTargetAction($('Anmelden'), ziel, 'schutzAnmelden:');
  schutzMitte(t.los, breite, y - s(476));
  [t.name, t.passwort, t.los].forEach(function (w) { w.hidden = true; inhalt.addSubview(w); });
}

function schutzMeldung(text) {
  var t = schutz.teile;
  if (!t.meldung) return;
  t.meldung.stringValue = $(text || ' ');
  schutzMitte(t.meldung, t.breite, t.meldungY);
}

// Auftrag im Hintergrund: Währenddessen lässt sich rufen. Die Antwort zählt nur für denselben Sichtschutz.
function schutzFragen(args, eingabe, fertig) {
  if (schutz.wartet) return;
  var seit = schutz.seit;
  schutz.wartet = true;
  notrufFragen(args, function (text, ende) {
    if (seit !== schutz.seit) return;
    schutz.wartet = false;
    fertig(text.trim(), ende);
  }, eingabe);
}

function schutzStempeln(art) {
  schutzFragen(['--schutz-stempel', art], '', function (text, ende) {
    schutzMeldung(text);
    if (ende !== 0) return;
    (art === 'geht' ? ['pause', 'geht'] : ['pause']).forEach(function (k) { if (schutz.knoepfe[k]) schutz.knoepfe[k].weg = true; });
    schutzReihe();
  });
}

function schutzSitzung(was, frage) {
  var a = $.NSAlert.alloc.init;
  a.messageText = $(frage);
  a.informativeText = $('Nicht gespeicherte Arbeit kann verloren gehen.');
  a.addButtonWithTitle($(was === 'aus' ? 'Herunterfahren' : 'Abmelden'));
  a.addButtonWithTitle($('Abbrechen'));
  a.window.level = 1001;   // über dem Sichtschutz
  if (a.runModal == 1000) {
    schutzFragen(['--schutz-knopf', was], '', function (text, ende) { if (ende !== 0) schutzMeldung(text || 'Nicht möglich.'); });
  }
}

function schutzTick() {
  try {
    var seit = schutzDatei();
    if (!seit) { schutz.weg = 0; if (schutz.fenster.length) schutzSchliessen(); return; }
    if (seit === schutz.weg) return;
    schutz.runde++;
    if (seit !== schutz.seit) { schutzSchliessen(); schutzOeffnen(seit); return; }
    if (schutz.runde % 10 === 0 && schutz.teile.uhr) {   // Uhrzeit alle 5 Sekunden
      var a = schutzAnsicht();
      if (a.An) {
        schutz.teile.uhr.stringValue = $(a.Uhr || ''); schutzMitte(schutz.teile.uhr, schutz.teile.breite, schutz.teile.uhr.frame.origin.y);
        schutz.teile.datum.stringValue = $(a.Datum || ''); schutzMitte(schutz.teile.datum, schutz.teile.breite, schutz.teile.datum.frame.origin.y);
      }
    }
  } catch (e) { /* der Sichtschutz darf das Symbol nicht beenden */ }
}

// ---- Fenster „Anruf“: Akte des Anrufers öffnen, Tischtelefon annehmen und auflegen (anruf.go) ----
// Klingelt das Telefon dieses Arbeitsplatzes, legt der Agent anruf.json ab (nur Anzeigetexte): Patienten zur Nummer, am Tischtelefon dessen
// Lage. Das Fenster erscheint rechts unten, nimmt der laufenden Arbeit nicht den Fokus (nur die Liste mit Suchfeld bekommt ihn nach dem
// Klick auf „Alle anzeigen“) und verschwindet, wenn der Anruf endet.
var ANRUF_DATEI = '/Library/Application Support/Praxisherz/anruf.json';
var ANRUF_DIREKT = 3, ANRUF_MAX = 50, ANRUF_ZEILEN = 7;   // die ersten beiden gleich in anruf.go
var anruf = { fenster: null, kennung: '', weg: '', daten: null, bild: '', alle: false, such: '', wahl: 0, feld: null, aktionen: [], laeuft: false, teil: '', telefone: null, meldung: '', satz: null };
var T2MED = 'In T2med öffnen', PRAXISHERZ = 'In Praxisherz öffnen';   // gleich in fenster.go und symbol-linux.py

// ---- Telefon im Agent (ton.go): Das Programm am Symbol schreibt nur die Lage mit einer laufenden Nummer in eine Datei; ändert sie sich, wird der
// Stand gefragt. Namen und Nummern bleiben im Speicher. ----
var ton = { stand: {}, n: null, laeuft: false };

function tonTick() {
  if (!TON || ton.laeuft) return;
  var n = null;
  try {
    var data = $.NSData.dataWithContentsOfFile($(TON));
    if (!data || data.isNil()) return;
    n = JSON.parse(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding))).n;
  } catch (e) { return; }
  if (n === ton.n) return;
  ton.laeuft = true;
  telFragen(['ton', 'stand'], '', function (r) {
    ton.laeuft = false; ton.n = n; ton.stand = r.ok ? r : {};
    anrufTick();
    if (tel.fenster) telZeichnen();
  });
}

function tonDauer(g) {
  var s = Math.max(0, Math.floor(Date.now() / 1000) - (g.seit || 0)), z = function (n) { return (n < 10 ? '0' : '') + n; };
  return s >= 3600 ? Math.floor(s / 3600) + ':' + z(Math.floor(s / 60) % 60) + ':' + z(s % 60) : Math.floor(s / 60) + ':' + z(s % 60);
}

// Zeile unter dem Namen (gleich in symbol-linux.py).
function tonSatz(g, lage) {
  if (g.getrennt) return 'Headset getrennt – der Ton ist aus';
  if (g.rueckfrage) return (g.rueckfrage === 'gespraech' ? 'Rückfrage mit ' : 'Rückfrage: ruft ') + (g.rueckfrage_name || '');
  if (lage === 'gespraech') return (g.gehalten ? 'Gehalten · ' : g.stumm ? 'Stumm · ' : '') + tonDauer(g);
  return g.annehmend ? 'Wird verbunden …' : lage === 'klingelt' ? 'klingelt an diesem Mac' : 'Wählt …';
}

// Gespräch an diesem Rechner: Knöpfe kommen vom Agent, die Patienten zur Nummer weiter aus anruf.json.
function tonAnruf(a) {
  var s = ton.stand, g = s.gespraech, alt = anruf.daten;
  if (g) {
    var wartet = a && a.zeile && !a.telefon;   // dieser Anrufer steht in der Warteschlange, das Gespräch ist ein anderes
    var da = a && !wartet && g.richtung !== 'aus' ? a : { patienten: [], t2med: [], server: false, praxisherz: false };
    return { kennung: 'ton-' + g.id, titel: g.name || g.nummer || 'Unbekannte Nummer', patienten: da.patienten, t2med: da.t2med, server: da.server, praxisherz: da.praxisherz,
      telefon: null, ton: g, lage: s.lage, anruf: a && !wartet ? a.kennung : '', zeile: a ? anrufWartet(a) : '' };
  }
  if (alt && alt.ton !== undefined) {   // Gespräch zu Ende: „Besetzt“ und Ähnliches bleibt kurz stehen
    if (a && (a.telefon || !a.zeile)) anruf.weg = a.kennung;
    if (s.text) return { kennung: alt.kennung, titel: alt.titel, patienten: [], t2med: [], server: false, praxisherz: false, telefon: null, ton: null, ende: s.text, zeile: '' };
  }
  return a;
}

function tonTun(was, mehr) {
  if (anruf.laeuft) return;
  var auftrag = { was: was, gespraech: anruf.daten.ton ? anruf.daten.ton.id : '' };
  Object.keys(mehr || {}).forEach(function (k) { auftrag[k] = mehr[k]; });
  anruf.laeuft = true;
  telFragen(['ton', 'tun'], JSON.stringify(auftrag), function (r) {
    anruf.laeuft = false;
    if (!anruf.fenster || anruf.daten.ton === undefined) return;
    anruf.meldung = r.ok ? '' : (r.text || 'Das hat nicht geklappt.');
    anrufZeichnen();
  });
}

function tonKlappen(teil) {
  anruf.teil = anruf.teil === teil ? '' : teil;
  anruf.telefone = null; anruf.meldung = '';
  if (anruf.teil === 'verbinden') telFragen(['ton', 'telefone'], '', function (r) {
    if (!anruf.fenster || anruf.teil !== 'verbinden') return;
    anruf.telefone = r.telefone || []; anruf.meldung = r.ok ? '' : (r.text || '');
    anrufZeichnen();
  });
  anrufZeichnen();
}

// Klick auf „Tischtelefon“ oder „dieser Mac“; gilt ab dem nächsten Anruf.
function tonGeraet(was) { tonAuftrag(['ton', 'geraet', was], ''); }

function tonAuftrag(args, eingabe) {
  telFragen(args, eingabe, function (r, runde) {
    var text = r.ok ? '' : (r.text || 'Das hat nicht geklappt.');
    if (runde !== tel.runde || !tel.fenster) { if (text) hinweis('Praxisherz', text); return; }
    tel.meldung = text; tel.meldungBis = Date.now() + 40000;
    telZeichnen();
  });
}

// Zeile neben einem anderen Gespräch an diesem Rechner. Gleich WartetZeile in anruf.go.
function anrufWartet(a) {
  if (a.telefon || !a.zeile) return a.zeile;
  return 'Wartet: ' + (a.patienten.length === 1 ? a.patienten[0].split(' · geb. ')[0] : a.titel.replace(/^Anruf (von|–) /, ''));
}

function anrufNorm(t) {
  return String(t || '').toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

// Kommt jedes Wort im Namen vor? Ziffern gelten für das Geburtsdatum. Gleiche Regel wie AnrufPasst in anrufliste.go.
function anrufPasst(text, suche) {
  var g = /^(.+?) · geb\. (\d\d)\.(\d\d)\.(\d{4})$/.exec(text), n = anrufNorm(g ? g[1] : text);
  return anrufNorm(suche).split(/[\s,;]+/).filter(Boolean).every(function (w) {
    if (!/^[\d.]+$/.test(w)) return n.indexOf(w) >= 0;
    if (!g) return false;
    if (/^\d{8}$/.test(w)) return w === g[2] + g[3] + g[4];
    if (w.indexOf('.') < 0) return g[4].indexOf(w) === 0 || (w.length === 2 && g[4].slice(2) === w) || (w.length < 3 && Number(w) === Number(g[2]));
    var t = w.split('.');
    return Number(t[0]) === Number(g[2]) && (!t[1] || Number(t[1]) === Number(g[3]) || (t.length === 2 && g[3].indexOf(t[1]) === 0)) && (!t[2] || g[4].indexOf(t[2]) === 0 || g[4].slice(2) === t[2]);
  });
}

// Welche Zeilen der Liste stehen da? Höchstens anzahl, der gewählte (Stelle i) immer dabei.
function anrufAusschnitt(laenge, i, anzahl) {
  var ab = Math.max(0, Math.min(i - Math.floor(anzahl / 2), laenge - anzahl));
  return { ab: ab, bis: Math.min(laenge, ab + anzahl) };
}

function anrufPruefen(roh) {
  try {
    var d = JSON.parse(roh || '{}'), t = d && d.telefon;
    t = t && (t.lage === 'klingelt' || t.lage === 'gespraech') ? { lage: t.lage, annehmen: t.annehmen === true } : null;
    var zeile = d && typeof d.zeile === 'string' ? d.zeile.slice(0, 120) : '';
    if (!d || !/^[0-9a-f]{16}$/.test(d.kennung || '') || !Array.isArray(d.patienten) || (d.patienten.length < 1 && !t && !zeile) || d.patienten.length > ANRUF_MAX) return null;
    for (var i = 0; i < d.patienten.length; i++) if (typeof d.patienten[i] !== 'string' || !d.patienten[i] || d.patienten[i].length > 120) return null;
    return { kennung: d.kennung, titel: String(d.titel || 'Anruf').slice(0, 120), patienten: d.patienten, server: d.server === true, telefon: t, zeile: zeile,
      t2med: d.patienten.map(function (p, i) { return !Array.isArray(d.t2med) || i >= d.t2med.length || d.t2med[i] === true; }), praxisherz: d.praxisherz === true };
  } catch (e) { return null; }
}

function anrufLesen() {
  try {
    var data = $.NSData.dataWithContentsOfFile($(ANRUF_DATEI));
    if (!data || data.isNil()) return null;
    return anrufPruefen(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding)));
  } catch (e) { return null; }
}

function anrufSchliessen() {
  if (anruf.fenster) { try { anruf.fenster.orderOut(null); anruf.fenster.close; } catch (e) {} }
  anruf.fenster = null; anruf.kennung = ''; anruf.daten = null; anruf.bild = ''; anruf.alle = false; anruf.such = ''; anruf.wahl = 0; anruf.feld = null; anruf.aktionen = [];
  anruf.teil = ''; anruf.telefone = null; anruf.meldung = ''; anruf.satz = null;
}

function anrufWeg() { anruf.weg = anruf.kennung; anrufSchliessen(); }

// Auftrag über das Telefon-Modul; nur Fehler melden sich.
function anrufFragen(args) {
  telFragen(args, '', function (r) { anruf.laeuft = false; if (!r.ok) hinweis('Praxisherz', r.text || 'Das hat nicht geklappt.'); });
}

// Nach einem Klick auf das rote Herz T2med nach vorn holen (die Akte öffnet T2med kurz danach selbst). Läuft T2med nicht, geschieht nichts.
function t2medNachVorn() {
  try {
    var apps = $.NSWorkspace.sharedWorkspace.runningApplications, n = Number(apps.count);
    for (var i = 0; i < n; i++) {
      var a = apps.objectAtIndex(i), name = ObjC.unwrap(a.localizedName);
      if (name && String(name).toLowerCase().indexOf('t2med') === 0) { a.activateWithOptions(2); return; }   // 2 = auch vor andere Programme
    }
  } catch (e) {}
}

function anrufTun(was, nr) {
  if (was === 'akte') t2medNachVorn();
  if (was === 'akte' && !anruf.daten.server) lauf(['--anruf-wahl', anruf.daten.anruf || anruf.kennung, String(nr)]);
  else anrufFragen([was, anruf.daten.anruf || anruf.kennung, String(nr)]);
  if (!anruf.daten.telefon && anruf.daten.ton === undefined) anrufWeg();   // am Tischtelefon bleibt das Fenster: „Auflegen“ wird noch gebraucht
}

function anrufLeitung(was) {
  if (anruf.laeuft) return;   // Doppelklick: ein Auftrag
  anruf.laeuft = true;
  anrufFragen(['telefon', anruf.kennung, was]);
}

function anrufTreffer() {
  var t = [];
  anruf.daten.patienten.forEach(function (p, nr) { if (anrufPasst(p, anruf.such)) t.push(nr); });
  return t;
}

function anrufOeffnen(a) {
  anruf.kennung = a.kennung; anruf.daten = a;
  var f = $.NSPanel.alloc.initWithContentRectStyleMaskBackingDefer($.NSMakeRect(0, 0, ANRUF_B, 200), 1 | 128, 2, false);   // Titelzeile, nimmt den Fokus nicht
  f.releasedWhenClosed = false;
  f.title = $('Anruf');
  f.level = 3;                 // schwebt über den Fenstern
  f.hidesOnDeactivate = false;
  f.contentView = $.PraxisherzFlaeche.alloc.initWithFrame($.NSMakeRect(0, 0, ANRUF_B, 200));
  anruf.fenster = f;
  anrufZeichnen();
  f.orderFrontRegardless;
}

// Fenster „Anruf“ (Wahl des Nutzers 23.12.2026: Entwurf A): schmale Karte, runde Knöpfe mit Zeichen; was einer tut, sagt die Sprechblase.
var ANRUF_B = 264;   // gleich anrufWeite in anruf.go und ANRUF_BREITE in symbol-linux.py
var ANRUF_BILDER = { hoerer: ['phone.fill', '☎'], auflegen: ['phone.down.fill', '✕'], mikro: ['mic.fill', '🎤'], pause: ['pause.fill', '⏸'],
  verbinden: ['arrow.left.arrow.right', '⇄'], tasten: ['circle.grid.3x3.fill', '⌨'], herz: ['heart.fill', '♥'], zu: ['xmark', '×'] };

function anrufZeichnen() {
  var a = anruf.daten, inhalt = anruf.fenster.contentView, B = ANRUF_B, R = 12, y = R, x = R;
  (ObjC.unwrap(inhalt.subviews) || []).forEach(function (v) { if (!anruf.feld || !v.isEqual(anruf.feld)) v.removeFromSuperview; });
  anruf.aktionen = []; schwebt.anruf = [];
  function text(links, oben, w, s, art) {
    var t = $.NSTextField.labelWithString($(s));
    if (art === 'fett') t.font = $.NSFont.boldSystemFontOfSize(14);
    if (art === 'klein') { t.font = $.NSFont.systemFontOfSize(11); t.textColor = telFarbe(0x5c6e69); }
    t.lineBreakMode = 5;       // in der Mitte kürzen: hinten steht das Geburtsdatum
    t.setFrame($.NSMakeRect(links, oben, w, art === 'klein' ? 16 : 20));
    inhalt.addSubview(t);
    return t;
  }
  function linie(oben) {
    var l = $.NSBox.alloc.initWithFrame($.NSMakeRect(0, oben, B, 1));
    l.boxType = 4; l.borderWidth = 0; l.titlePosition = 0; l.fillColor = telFarbe(0xe5ebe8);
    inhalt.addSubview(l);
  }
  function knopf(w, titel, tun, an) {   // mit Worten: Ziffern, Rückfrage, „Alle anzeigen“
    var k = $.NSButton.buttonWithTitleTargetAction($(titel), ziel, 'anrufKlick:');
    k.font = $.NSFont.systemFontOfSize(12);
    k.tag = anruf.aktionen.length;
    anruf.aktionen.push(tun);
    k.enabled = an !== false;
    k.setFrame($.NSMakeRect(x, y, w, 26));
    inhalt.addSubview(k);
    x += w + 4;
    return k;
  }
  // stil: gruen | rot | an | herzrot | herzgruen | '' (weiß mit Rand)
  function rund(links, oben, gr, titel, bild, stil, tun, an) {
    var grund = { gruen: 0x12695d, rot: 0xc0392b, an: 0xdcebe5 }[stil] || 0xffffff, rand = { gruen: 0x12695d, rot: 0xc0392b, an: 0x12695d }[stil] || 0xcfd9d5;
    var farbe = { gruen: 0xffffff, rot: 0xffffff, an: 0x12695d, herzrot: 0xc0392b, herzgruen: 0x2e9a6b }[stil] || 0x315f53;
    var b = $.NSBox.alloc.initWithFrame($.NSMakeRect(links, oben, gr, gr));
    b.boxType = 4; b.titlePosition = 0; b.cornerRadius = gr / 2; b.borderWidth = 1;
    b.fillColor = telFarbe(grund);
    try { b.borderColor = telFarbe(rand); } catch (e) {}
    inhalt.addSubview(b);
    var k = $.NSButton.buttonWithTitleTargetAction($(''), ziel, 'anrufKlick:'), da = false;
    try {
      var i = $.NSImage.imageWithSystemSymbolNameAccessibilityDescription($(ANRUF_BILDER[bild][0]), $(titel));   // ab macOS 11
      if (i && !i.isNil()) { k.image = i; k.imagePosition = 1; da = true; }
    } catch (e) {}
    if (!da) k.title = $(ANRUF_BILDER[bild][1]);
    k.bordered = false;
    k.toolTip = $(titel);
    try { k.setAccessibilityLabel($(titel)); } catch (e) {}
    try { k.contentTintColor = telFarbe(farbe); } catch (e) {}
    k.tag = anruf.aktionen.length;
    anruf.aktionen.push(tun);
    k.enabled = an !== false;
    k.setFrame($.NSMakeRect(links, oben, gr, gr));
    inhalt.addSubview(k);
    if (an !== false) schweben('anruf', b, grund, k);
    return k;
  }
  function reihe(titel, bild, stil, tun) { rund(x, y, 36, titel, bild, stil, tun); x += 44; }
  function herzen(oben, gr, nr, t2med, an) {   // rot = T2med, grün = Praxisherz; jedes immer an derselben Stelle
    if (t2med) rund(B - R - 2 * gr - 4, oben, gr, T2MED, 'herz', 'herzrot', function () { anrufTun('akte', nr()); }, an && an[0]);
    if (a.praxisherz) rund(B - R - gr, oben, gr, PRAXISHERZ, 'herz', 'herzgruen', function () { anrufTun('praxisherz', nr()); }, an && an[1]);
  }
  text(R, y, B - 2 * R - (a.ton ? 0 : 30), a.titel, 'fett');
  if (!a.ton) rund(B - R - 24, y - 2, 24, 'Schließen', 'zu', '', anrufWeg);   // laufendes Gespräch: erst auflegen
  y += 24;
  anruf.satz = null;
  if (a.zeile) { text(R, y - 2, B - 2 * R, a.zeile, 'klein'); y += 20; }
  if (a.ton === null) { text(R, y - 2, B - 2 * R, a.ende, 'klein'); y += 20; }
  if (a.ton) {
    var g = a.ton, ruhig = a.lage === 'gespraech' && !g.rueckfrage, an = function (ja) { return ja ? 'an' : ''; };
    anruf.satz = text(R, y - 2, B - 2 * R, tonSatz(g, a.lage), 'klein');
    y += 24;
    if (g.getrennt) { knopf(B - 2 * R, 'Über Lautsprecher weiter', function () { tonTun('weiter'); }); y += 34; x = R; }   // nie von selbst laut
    if (a.lage === 'klingelt') {
      if (!g.annehmend) { reihe('Annehmen', 'hoerer', 'gruen', function () { tonTun('annehmen'); }); reihe('Ablehnen', 'auflegen', 'rot', function () { tonTun('ablehnen'); }); y += 46; }
    } else if (g.rueckfrage) {   // seltene Schritte der Rückfrage: mit Worten, untereinander
      if (g.rueckfrage === 'gespraech') { knopf(B - 2 * R, 'Jetzt verbinden', function () { tonTun('verbinden', { wie: 'fertig' }); }); x = R; y += 30; }
      knopf(B - 2 * R, 'Zurück zum Anrufer', function () { tonTun('verbinden', { wie: 'zurueck' }); });
      y += 36;
    } else {
      reihe('Auflegen', 'auflegen', 'rot', function () { tonTun('auflegen'); });
      if (ruhig) {
        reihe('Stumm', 'mikro', an(g.stumm), function () { tonTun('stumm', { an: !g.stumm }); });
        reihe('Halten', 'pause', an(g.gehalten), function () { tonTun('halten', { an: !g.gehalten }); });
        reihe('Verbinden', 'verbinden', an(anruf.teil === 'verbinden'), function () { tonKlappen('verbinden'); });
        reihe('Tasten', 'tasten', an(anruf.teil === 'tasten'), function () { tonKlappen('tasten'); });
      }
      y += 46;
    }
    x = R;
    if (ruhig && anruf.teil === 'tasten') '123456789*0#'.split('').forEach(function (z, i) {
      if (i % 3 === 0) x = R;
      knopf(76, z, function () { tonTun('taste', { taste: z }); });
      if (i % 3 === 2) y += i === 11 ? 36 : 30;
    });
    if (ruhig && anruf.teil === 'verbinden') {
      if (!anruf.telefone || !anruf.telefone.length) { text(R, y, B - 2 * R, anruf.telefone ? 'Kein weiteres Telefon eingerichtet.' : 'Telefone werden geholt …', 'klein'); y += 24; }
      (anruf.telefone || []).slice(0, 12).forEach(function (z) {
        text(R, y + 5, B - 2 * R - (z.frei ? 68 : 0), (z.frei ? '● ' : '○ ') + z.name + (z.frei ? '' : ' – besetzt oder aus'), z.frei ? '' : 'klein');
        if (z.frei) {
          rund(B - R - 60, y + 1, 28, 'Verbinden', 'verbinden', '', function () { tonTun('verbinden', { wie: 'direkt', nummer: z.nummer }); });
          rund(B - R - 28, y + 1, 28, 'Erst fragen', 'hoerer', '', function () { tonTun('verbinden', { wie: 'ankuendigen', nummer: z.nummer }); });
        }
        y += 32;
      });
      y += 6;
    }
    if (anruf.meldung) {
      var m = text(R, y, B - 2 * R, anruf.meldung, 'klein'), zeilen = Math.ceil(anruf.meldung.length / 36);
      m.lineBreakMode = 0; m.maximumNumberOfLines = zeilen;
      m.setFrame($.NSMakeRect(R, y, B - 2 * R, 15 * zeilen + 2));
      y += 15 * zeilen + 10;
    }
    x = R;
  }
  if (a.telefon) {
    y += 6;
    if (a.telefon.lage === 'gespraech') reihe('Auflegen', 'auflegen', 'rot', function () { anrufLeitung('auflegen'); });
    else {
      if (a.telefon.annehmen) reihe('Annehmen', 'hoerer', 'gruen', function () { anrufLeitung('annehmen'); });
      reihe('Ablehnen', 'auflegen', 'rot', function () { anrufLeitung('ablehnen'); });
      if (!a.telefon.annehmen) text(x + 2, y + 10, B - R - x - 2, 'Am Telefon abheben.', 'klein');
    }
    y += 46;
    x = R;
  }
  var lang = a.patienten.length > ANRUF_DIREKT;
  if (lang && anruf.alle) {
    linie(y); y += 8;
    if (!anruf.feld) {
      anruf.feld = $.NSTextField.alloc.initWithFrame($.NSMakeRect(R, y, B - 2 * R, 24));
      anruf.feld.placeholderString = $('Name oder Geburtsdatum');
      anruf.feld.delegate = ziel;
      inhalt.addSubview(anruf.feld);
    }
    anruf.feld.setFrame($.NSMakeRect(R, y, B - 2 * R, 24));
    y += 30;
    var treffer = anrufTreffer();
    if (treffer.indexOf(anruf.wahl) < 0) anruf.wahl = treffer.length ? treffer[0] : -1;
    var teil = anrufAusschnitt(treffer.length, Math.max(0, treffer.indexOf(anruf.wahl)), ANRUF_ZEILEN);
    treffer.slice(teil.ab, teil.bis).forEach(function (nr) {
      x = R;
      knopf(B - 2 * R, (nr === anruf.wahl ? '✓ ' : '') + a.patienten[nr], function () { anruf.wahl = nr; anrufZeichnen(); }).cell.lineBreakMode = 5;
      y += 28;
    });
    var unten = !treffer.length ? 'Niemand passt.' : treffer.length > ANRUF_ZEILEN ? treffer.length + ' Patienten – tippen grenzt ein' : 'Gewählten öffnen';
    text(R, y + 12, B - 2 * R - 84, unten, 'klein');
    herzen(y + 2, 36, function () { return anruf.wahl; }, true, [anruf.wahl >= 0 && a.t2med[anruf.wahl], anruf.wahl >= 0]);
    y += 36 + R;
  } else {
    if (anruf.feld) { anruf.feld.removeFromSuperview; anruf.feld = null; }
    a.patienten.slice(0, ANRUF_DIREKT).forEach(function (p, nr) {
      var teile = p.split(' · geb. ');
      linie(y);
      text(R, y + (teile[1] ? 5 : 12), B - 2 * R - 68, teile[0]);
      if (teile[1]) text(R, y + 23, B - 2 * R - 68, 'geb. ' + teile[1], 'klein');
      herzen(y + 7, 28, function () { return nr; }, a.t2med[nr]);
      y += 42;
    });
    if (lang) { linie(y); y += 8; x = R; knopf(160, 'Alle anzeigen (' + a.patienten.length + ')', anrufAlle); y += 26; }
    y += R - 4;
  }
  var frei = $.NSScreen.mainScreen.visibleFrame, rahmen = anruf.fenster.frameRectForContentRect($.NSMakeRect(0, 0, B, y));
  anruf.fenster.setFrameDisplay($.NSMakeRect(frei.origin.x + frei.size.width - B - 16, frei.origin.y + 16, B, rahmen.size.height), true);
}

function anrufAlle() {
  anruf.alle = true;
  anrufZeichnen();
  anruf.fenster.makeKeyAndOrderFront(null);
  anruf.fenster.makeFirstResponder(anruf.feld);
}

// Tasten im Suchfeld; true = erledigt.
function anrufTaste(befehl) {
  if (!anruf.fenster || !anruf.alle) return false;
  if (befehl === 'moveDown:' || befehl === 'moveUp:') {
    var t = anrufTreffer(), i = t.indexOf(anruf.wahl) + (befehl === 'moveDown:' ? 1 : -1);
    if (t.length) { anruf.wahl = t[Math.max(0, Math.min(t.length - 1, i))]; anrufZeichnen(); }
    return true;
  }
  if (befehl === 'insertNewline:') {
    if (anruf.wahl >= 0 && anruf.daten.t2med[anruf.wahl]) anrufTun('akte', anruf.wahl);
    else if (anruf.wahl >= 0 && anruf.daten.praxisherz) anrufTun('praxisherz', anruf.wahl);
    return true;
  }
  if (befehl === 'cancelOperation:') { anruf.alle = false; anruf.such = ''; anruf.wahl = 0; anrufZeichnen(); return true; }   // zurück zu den ersten dreien
  return false;
}

// Fünfmal je Sekunde: Suchfeld beobachten (wie im Fenster „Praxisherz“).
function anrufTippen() {
  if (!anruf.feld) return;
  var t = (ObjC.unwrap(anruf.feld.stringValue) || '').slice(0, 60);
  if (t !== anruf.such) { anruf.such = t; anruf.wahl = -1; anrufZeichnen(); }
}

function anrufTick() {
  try {
    var a = tonAnruf(anrufLesen());
    if (!a) { anruf.weg = ''; if (anruf.fenster) anrufSchliessen(); return; }
    if (a.kennung === anruf.weg) { if (anruf.fenster) anrufSchliessen(); return; }
    var bild = JSON.stringify([a.kennung, a.telefon, a.ton, a.lage, a.ende, a.zeile, a.ton === undefined ? 0 : a.patienten]);
    if (a.kennung !== anruf.kennung) { anrufSchliessen(); anrufOeffnen(a); anruf.bild = bild; }
    else if (bild !== anruf.bild) { anruf.daten = a; anruf.bild = bild; anruf.meldung = ''; anrufZeichnen(); }   // angenommen: andere Knöpfe
    else if (anruf.satz && a.ton) anruf.satz.stringValue = $(tonSatz(a.ton, a.lage));
  } catch (e) { /* das Fenster darf das Symbol nicht beenden */ }
}

// ---- Fenster „Praxisherz“: wählen und letzte Anrufer (Entwurf A, fenster.go) ----
// Daten holt das Starterprogramm („--telefon …“, Antwort als JSON) erst beim Öffnen und danach alle 15 Sekunden, solange das Fenster
// offen ist. Die Aufrufe laufen nebenher (telTick sieht nach, ob einer fertig ist), damit das Symbol nie auf das Netz wartet. Beim
// Schließen (Klick daneben, Esc, Bildschirmsperre, Sichtschutz) wird alles verworfen; Suchtexte gehen nur über die Standardeingabe.
// ---- Notfallruf (notruf.go) ----
// Läuft ein Ruf, steht er in notruf.json (vom Agent, alle 2 Sekunden); was zu sehen ist, liefert „--notruf“ als fertige Teile mit Lage und
// Farbe: groß in der Mitte mit Ton, klein rechts unten, grüner Punkt (eigener leiser Ruf). Die Fenster nehmen der laufenden Arbeit die
// Tastatur nicht und liegen über dem Sichtschutz.
var NOTRUF_DATEI = '/Library/Application Support/Praxisherz/notruf.json';
var notruf = { v: {}, roh: '', runde: 0, nach: 0, fenster: {}, bild: {}, aktionen: [], gemeldet: [], gesperrt: false, laeuft: false, klang: null, lang: null, kurz: null };

function notrufLesen(text) { try { var v = JSON.parse(text || '{}'); return v && typeof v === 'object' ? v : {}; } catch (e) { return {}; } }

function notrufTick() {
  try {
    var data = $.NSData.dataWithContentsOfFile($(NOTRUF_DATEI));
    var roh = !data || data.isNil() ? '' : ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding)) || '';
    notruf.runde++;
    if (roh === notruf.roh && !((roh.indexOf('"id"') >= 0 || Date.now() < notruf.nach || notruf.v.Gross || notruf.v.Klein) && notruf.runde % 2 === 0)) return;
    notruf.roh = roh;
    notrufZeigen(notrufLesen(lauf(['--notruf'])));
  } catch (e) { /* das Fenster darf das Symbol nicht beenden */ }
}

function notrufTun(aktion) {
  if (notruf.laeuft && aktion !== 'laut' && aktion !== 'leise') return;   // ein Ruf wartet nie auf einen anderen Auftrag
  notruf.laeuft = true;
  notrufFragen(['--notruf', 'tun', aktion], function (text) {
    notruf.laeuft = false;
    notruf.nach = Date.now() + 62000;   // Antwort, Fehler und „Rückgängig“ laufen ab
    var v = notrufLesen(text);
    rufStand(v.Zeigt ? v : notruf.v, true);
    if (v.Zeigt) notrufZeigen(v); else hinweis('Notfallruf', 'Der Auftrag ging nicht hinaus. Bitte laut rufen, im Notfall 112 wählen.');
  });
}

function notrufZeigen(v) {
  notruf.v = v; notruf.aktionen = [];
  rufStand(v);
  notrufFlaeche('gross', v.Gross);
  notrufFlaeche('klein', v.Klein);
  notrufFlaeche('punkt', v.Punkt ? { B: 16, H: 16, Teile: [{ Art: 'punkt', X: 1, Y: 1, W: 14, H: 14, Farbe: 0x2e9a6b }, { Art: 'text', X: 0, Y: 0, W: 16, H: 16, Text: '', Aktion: v.Punkt }] } : null);
  var zeigt = v.Zeigt || [], neu = zeigt.filter(function (i) { return notruf.gemeldet.indexOf(i) < 0; });
  notruf.gemeldet = zeigt.slice();
  if (neu.length) notrufFragen(['--notruf', 'gezeigt', notruf.gesperrt ? '1' : '0'].concat(neu), function (_t, ende) {
    if (ende) notruf.gemeldet = notruf.gemeldet.filter(function (i) { return neu.indexOf(i) < 0; });
  });
  notrufTon(!!v.Ton, neu.length > 0 && !!v.Probe && !v.Ton);
}

function notrufTon(an, kurz) {
  try {
    if ((an || kurz) && !notruf.klang) {
      notruf.klang = notrufLesen(lauf(['--notruf', 'klang']));
      notruf.lang = $.NSSound.alloc.initWithContentsOfFileByReference($(notruf.klang.lang || ''), true);
      notruf.kurz = $.NSSound.alloc.initWithContentsOfFileByReference($(notruf.klang.kurz || ''), true);
      notruf.lang.loops = true;
    }
    if (an && !notruf.lang.isPlaying) notruf.lang.play;
    if (!an && notruf.lang && notruf.lang.isPlaying) notruf.lang.stop;
    if (kurz) notruf.kurz.play;
  } catch (e) { if (an || kurz) $.NSBeep(); }
}

function notrufFlaeche(wo, inhalt) {
  var f = notruf.fenster[wo];
  if (!inhalt) {
    if (f) { try { f.orderOut(null); f.close; } catch (e) {} }
    notruf.fenster[wo] = null;
    return;
  }
  var b = Math.ceil(inhalt.B), h = Math.ceil(inhalt.H);
  if (!f) {
    f = $.NSPanel.alloc.initWithContentRectStyleMaskBackingDefer($.NSMakeRect(0, 0, b, h), 128, 2, false);   // ohne Titelzeile, nimmt den Fokus nicht
    f.releasedWhenClosed = false;
    f.level = 1001;              // über dem Sichtschutz (1000)
    f.collectionBehavior = 1 | 16;
    f.hidesOnDeactivate = false;
    f.worksWhenModal = true;     // auch während einer Rückfrage („Diesen Mac herunterfahren?“)
    f.contentView = $.PraxisherzFlaeche.alloc.initWithFrame($.NSMakeRect(0, 0, b, h));
    if (wo === 'punkt') { f.opaque = false; f.backgroundColor = $.NSColor.clearColor; } else f.backgroundColor = telFarbe(0xffffff);
    notruf.fenster[wo] = f;
  }
  var flaeche = f.contentView;
  (ObjC.unwrap(flaeche.subviews) || []).forEach(function (v) { v.removeFromSuperview; });
  inhalt.Teile.forEach(function (t) { notrufTeil(flaeche, t); });
  var frei = $.NSScreen.mainScreen.visibleFrame, ganz = $.NSScreen.mainScreen.frame, x, y;
  if (wo === 'gross') { x = ganz.origin.x + (ganz.size.width - b) / 2; y = ganz.origin.y + Math.max(0, (ganz.size.height - h) / 2); }
  else {
    var rand = wo === 'punkt' ? 4 : 16;
    x = frei.origin.x + frei.size.width - b - rand;
    y = frei.origin.y + rand + (wo === 'klein' && anruf.fenster ? anruf.fenster.frame.size.height + 12 : 0);   // das Fenster „Anruf“ bleibt sichtbar
  }
  f.setFrameDisplay($.NSMakeRect(Math.round(x), Math.round(y), b, h), true);
  f.orderFrontRegardless;
}

function notrufTeil(flaeche, t, bei) {   // bei: {aktionen, selektor} eines anderen Fensters
  if (t.Art === 'symbol') t = { Art: 'text', X: t.X, Y: t.Y, W: t.W, H: t.H, Text: '\u2665\uFE0E', Gr: t.Gr, Farbe: t.Farbe, Lage: 'mitte' };   // Herz
  if (t.Art !== 'text') {
    var k = $.NSBox.alloc.initWithFrame($.NSMakeRect(t.X, t.Y, t.W, Math.max(1, t.H)));
    k.boxType = 4; k.titlePosition = 0;
    k.cornerRadius = t.Art === 'punkt' ? t.W / 2 : t.Rund || 0;
    k.borderWidth = t.Art === 'rahmen' ? 1 : 0;
    k.fillColor = telFarbe(t.Art === 'rahmen' ? 0xffffff : t.Farbe);
    if (t.Art === 'rahmen') { try { k.borderColor = telFarbe(t.Farbe); } catch (e) {} }
    flaeche.addSubview(k);
    return;
  }
  if (t.Text) {
    var m = t.Umbruch ? $.NSTextField.wrappingLabelWithString($(t.Text)) : $.NSTextField.labelWithString($(t.Text));
    m.font = t.Fett ? $.NSFont.boldSystemFontOfSize(t.Gr) : $.NSFont.systemFontOfSize(t.Gr);
    m.textColor = telFarbe(t.Farbe);
    try { m.alignment = { mitte: $.NSTextAlignmentCenter, rechts: $.NSTextAlignmentRight }[t.Lage] || 0; } catch (e) {}
    if (!t.Umbruch) m.lineBreakMode = 4;   // hinten kürzen
    var zeile = t.Umbruch ? t.H : Math.min(t.H, Math.ceil(t.Gr * 1.35));   // einzeilig: senkrecht mittig
    m.setFrame($.NSMakeRect(t.X, t.Y + (t.H - zeile) / 2, t.W, zeile));
    flaeche.addSubview(m);
  }
  if (t.Aktion) {
    var aktionen = bei ? bei.aktionen : notruf.aktionen, b = $.NSButton.buttonWithTitleTargetAction($(''), ziel, bei ? bei.selektor : 'notrufKlick:');
    b.bordered = false;
    b.tag = aktionen.length;
    aktionen.push(t.Aktion);
    try { b.setAccessibilityLabel($(t.Titel || t.Text || 'Leiser Ruf läuft')); } catch (e) {}
    b.setFrame($.NSMakeRect(t.X, t.Y, t.W, t.H));
    flaeche.addSubview(b);
  }
}

// ---- Fenster „Offene Ziffern“ (offen.go) ----
// Klick in T2med auf „Offene Ziffern“: Der Agent hält den Inhalt nur im Speicher und legt in offen.json allein eine Kennung ab. „--offen“ holt ihn
// für die Person am Bildschirm als fertige Teile mit Lage. Fehlt die Datei, ist das Fenster weg; nichts davon wird gespeichert.
var OFFEN_DATEI = '/Library/Application Support/Praxisherz/offen.json';
var offen = { kennung: '', fenster: null, aktionen: [] };   // kennung: gezeigt, gerade geholt oder hier geschlossen

function offenWeg() {
  var f = offen.fenster;
  offen.fenster = null; offen.aktionen = [];
  if (f) { try { f.orderOut(null); f.close; } catch (e) {} }
}

function offenTick() {
  try {
    var data = $.NSData.dataWithContentsOfFile($(OFFEN_DATEI));
    var k = !data || data.isNil() ? '' : String(notrufLesen(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding))).kennung || '');
    if (!k) { offen.kennung = ''; offenWeg(); return; }
    if (k === offen.kennung) return;
    offenWeg();
    offen.kennung = k;
    notrufFragen(['--offen'], function (text) {
      var a = notrufLesen(text);
      if (a.Kennung && a.Kennung === offen.kennung && a.Flaeche && !notruf.gesperrt) offenZeigen(a.Flaeche);
    });
  } catch (e) { /* das Fenster darf das Symbol nicht beenden */ }
}

function offenZeigen(inhalt) {
  offenWeg();
  var b = Math.ceil(inhalt.B), h = Math.ceil(inhalt.H), frei = $.NSScreen.mainScreen.visibleFrame;
  var f = $.NSPanel.alloc.initWithContentRectStyleMaskBackingDefer($.NSMakeRect(0, 0, b, h), 128, 2, false);   // ohne Titelzeile, nimmt den Fokus nicht
  f.releasedWhenClosed = false;
  f.level = 25;                // über den Fenstern, unter dem Sichtschutz (1000)
  f.collectionBehavior = 1 | 16;
  f.hidesOnDeactivate = false;
  f.backgroundColor = telFarbe(0xffffff);
  f.contentView = $.PraxisherzFlaeche.alloc.initWithFrame($.NSMakeRect(0, 0, b, h));
  inhalt.Teile.forEach(function (t) { notrufTeil(f.contentView, t, { aktionen: offen.aktionen, selektor: 'offenKlick:' }); });
  var y = frei.origin.y + 16;
  [anruf.fenster, notruf.fenster.klein].forEach(function (d) { if (d) y += d.frame.size.height + 12; });   // „Anruf“ und Notfallruf bleiben sichtbar
  f.setFrameDisplay($.NSMakeRect(Math.round(frei.origin.x + frei.size.width - b - 16), Math.round(y), b, h), true);
  offen.fenster = f;
  f.orderFrontRegardless;
}

function offenTun(aktion) {
  var kennung = offen.kennung;
  offenWeg();
  notrufFragen(['--offen', 'tun', kennung, aktion], function (text, ende) { if (ende && text) hinweis('Praxisherz', text); });
}

// Programm im Hintergrund aufrufen: fertig(Ausgabe, Ende); eingabe geht über die Standardeingabe, nie in eine Datei (Passwort).
// Abgeholt vom Zeitgeber wie bei telFragen, damit das Symbol nicht stehen bleibt.
var notrufOffen = [];
function notrufFragen(args, fertig, eingabe) {
  var task = $.NSTask.alloc.init, pipe = $.NSPipe.pipe, ein = eingabe ? $.NSPipe.pipe : null;
  task.launchPath = $(PROG);
  task.arguments = $(args);
  task.standardOutput = pipe;
  task.standardError = $.NSFileHandle.fileHandleWithNullDevice;
  if (ein) task.standardInput = ein;
  try { task.launch; } catch (e) { fertig('', 1); return; }
  if (ein) {
    ein.fileHandleForWriting.writeData($(eingabe).dataUsingEncoding($.NSUTF8StringEncoding));
    ein.fileHandleForWriting.closeFile;
  }
  notrufOffen.push({ task: task, pipe: pipe, fertig: fertig });
}
function notrufAbholen() {
  var fertig = notrufOffen.filter(function (o) { return !o.task.isRunning; });
  if (!fertig.length) return;
  notrufOffen = notrufOffen.filter(function (o) { return fertig.indexOf(o) < 0; });
  fertig.forEach(function (o) {
    var data = o.pipe.fileHandleForReading.readDataToEndOfFile;
    o.fertig(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding)) || '', Number(o.task.terminationStatus));
  });
}

// ---- „Notfall“ und „Leise“ am Sichtschutz (schutz_ruf.go) ----
// Nur, wenn der Notfallruf eingeschaltet und der Raum bekannt ist. Eine Sekunde halten; Loslassen oder Verlassen bricht ab. Eigenes kleines
// Fenster oben rechts auf der Seite, damit es auch neben einer Rückfrage und dem Anmeldefeld geht. Gerufen wird mit notrufTun wie im Menü.
var RUF_HALTEN = '1 Sekunde halten', RUF_DAUER = 1000, RUF_SCHUB = 100;   // SCHUB: Stockt das Programm, zählt die verlorene Zeit nicht als Halten
var ruf = { fenster: null, knoepfe: [], zeile: null, raum: '', haelt: '', stand: 0, zuletzt: 0, uhr: null, text: '', bis: 0 };

function rufStand(v, antwort) {
  if (antwort && ruf.text !== RUF_HALTEN) ruf.text = '';   // das Fenster des Notfallrufs zeigt die Antwort
  ruf.raum = v.An && schutz.fenster.length && schutz.rufe.length ? String(v.Raum || '') : '';
  try {
    if (!ruf.raum) rufSchliessen(); else if (!ruf.fenster) rufOeffnen();
    rufText();
  } catch (e) { /* der Sichtschutz bleibt, gerufen wird sonst über das Symbol */ }
}

// Der Zeiger drückt auf den Knopf id, wandert auf id oder lässt los ('' = keiner).
function rufDruck(id) {
  if (!id || ruf.haelt) return;
  ruf.haelt = id; ruf.stand = 0; ruf.zuletzt = Date.now();
  ruf.uhr = $.NSTimer.timerWithTimeIntervalTargetSelectorUserInfoRepeats(0.04, ziel, 'rufTakt:', null, true);
  $.NSRunLoop.currentRunLoop.addTimerForMode(ruf.uhr, $.NSRunLoopCommonModes);   // auch während einer Rückfrage
}
function rufUeber(id) {
  if (!ruf.haelt || id === ruf.haelt) return;
  rufEnde();
  ruf.text = RUF_HALTEN; ruf.bis = Date.now() + 3000;
  rufText();
}
function rufTakt() {
  if (!ruf.haelt) return;
  var jetzt = Date.now(), id = ruf.haelt;
  ruf.stand += Math.max(0, Math.min(jetzt - ruf.zuletzt, RUF_SCHUB)); ruf.zuletzt = jetzt;
  if (ruf.stand < RUF_DAUER) { rufFuellen(ruf.stand / RUF_DAUER); return; }
  rufEnde();
  ruf.text = '';
  if (id === 'laut') { ruf.text = 'Ruf geht hinaus …'; ruf.bis = jetzt + 8000; }   // der leise Ruf zeigt hier nichts, nur den grünen Punkt
  rufText();
  notrufTun(id);
}
function rufEnde() {
  rufFuellen(0);
  ruf.haelt = '';
  if (ruf.uhr) { try { ruf.uhr.invalidate; } catch (e) {} }
  ruf.uhr = null;
}

function rufZeile() { return ruf.text && ruf.text !== RUF_HALTEN && Date.now() < ruf.bis ? ruf.text : RUF_HALTEN + ' · ' + ruf.raum; }
function rufText() {
  if (!ruf.zeile) return;
  var hell = !!ruf.text && Date.now() < ruf.bis;
  ruf.zeile.stringValue = $(rufZeile());
  ruf.zeile.textColor = telFarbe(hell ? 0xffffff : schutz.teile.grund ? 0xc9e2dc : 0x9fb0ab);
}
function rufFuellen(anteil) {
  ruf.knoepfe.forEach(function (k) {
    if (k.id !== ruf.haelt) return;
    k.voll.hidden = !anteil;
    k.voll.setFrame($.NSMakeRect(k.x + 2, k.y + 2, Math.max(k.rund * 2, (k.w - 4) * anteil), k.h - 4));
  });
}

function rufSchliessen() {
  if (ruf.haelt) rufEnde();
  if (ruf.fenster) { try { ruf.fenster.orderOut(null); ruf.fenster.close; } catch (e) {} }
  ruf.fenster = null; ruf.knoepfe = []; ruf.zeile = null;
}

function rufOeffnen() {
  var ganz = $.NSScreen.screens.objectAtIndex(0).frame, m = schutz.f;   // derselbe Bildschirm und dasselbe Maß wie die übrigen Knöpfe
  function s(v) { return Math.round(v * m); }
  var b = Math.min(s(400), ganz.size.width - 2 * s(28)), h = s(60) + s(6) + s(20), x = b;
  var f = $.NSPanel.alloc.initWithContentRectStyleMaskBackingDefer($.NSMakeRect(0, 0, b, h), 128, 2, false);   // ohne Titelzeile, nimmt den Fokus nicht
  f.releasedWhenClosed = false;
  f.level = 1001;
  f.collectionBehavior = 1 | 16;
  f.hidesOnDeactivate = false;
  f.worksWhenModal = true;
  f.backgroundColor = telFarbe(schutz.teile.grund);
  var flaeche = f.contentView = $.PraxisherzFlaeche.alloc.initWithFrame($.NSMakeRect(0, 0, b, h));
  var zeiger = $.PraxisherzRuf.alloc.initWithFrame($.NSMakeRect(0, 0, b, h));
  ruf.fenster = f; ruf.knoepfe = [];
  function kasten(kx, ky, kw, kh, rund, farbe) {
    var k = $.NSBox.alloc.initWithFrame($.NSMakeRect(kx, ky, kw, kh));
    k.boxType = 4; k.titlePosition = 0; k.cornerRadius = rund; k.borderWidth = 0; k.fillColor = telFarbe(farbe);
    flaeche.addSubview(k);
    return k;
  }
  schutz.rufe.forEach(function (art) {   // „Notfall“ ganz rechts, „Leise“ daneben
    var kw = s(art.W), kh = s(art.H), gr = s(23), symbol = (art.Striche || []).length > 0;
    x -= kw;
    var rahmen = kasten(x, 0, kw, kh, 14 * m, art.Grund);
    rahmen.borderWidth = 2;
    try { rahmen.borderColor = telFarbe(art.Rand); rahmen.setAccessibilityLabel($(art.Text + ', ' + RUF_HALTEN)); } catch (e) {}
    var voll = kasten(x + 2, 2, 28 * m, kh - 4, 12 * m, art.Voll);
    voll.hidden = true;
    ruf.knoepfe.push({ id: art.ID, x: x, y: 0, w: kw, h: kh, rund: 12 * m, voll: voll });
    var text = schutzText(flaeche, art.Text, Math.max(12, s(art.Gr)), true);
    text.textColor = telFarbe(art.Schrift);
    text.sizeToFit;
    var g = text.frame.size, breit = g.width + (symbol ? gr + s(8) : 0), links = x + Math.round((kw - breit) / 2);
    if (symbol) {
      try {
        var sicht = $.NSImageView.alloc.initWithFrame($.NSMakeRect(links, Math.round((kh - gr) / 2), gr, gr));
        sicht.image = schutzBild(art.Striche, art.Schrift, gr);
        flaeche.addSubview(sicht);
      } catch (e) {}   // ohne Glocke bleiben Farbe und Text
      links += gr + s(8);
    }
    text.setFrameOrigin($.NSMakePoint(links, Math.round((kh - g.height) / 2)));
    x -= s(12);
  });
  ruf.zeile = schutzText(flaeche, '', Math.max(12, s(14)), false);
  ruf.zeile.lineBreakMode = 4;   // langer Raumname: hinten kürzen
  try { ruf.zeile.alignment = $.NSTextAlignmentRight; } catch (e) {}
  ruf.zeile.setFrame($.NSMakeRect(0, s(60) + s(6), b, s(20)));
  flaeche.addSubview(zeiger);   // zuoberst
  f.setFrameDisplay($.NSMakeRect(ganz.origin.x + ganz.size.width - s(28) - b, ganz.origin.y + ganz.size.height - s(28) - h, b, h), true);
  f.orderFrontRegardless;
}

// Rufknopf unter dem Zeiger dieses Ereignisses, '' = keiner.
function rufUnter(ereignis) {
  var p = ruf.fenster.contentView.convertPointFromView(ereignis.locationInWindow, $());
  var k = ruf.knoepfe.filter(function (q) { return p.x >= q.x && p.x < q.x + q.w && p.y >= q.y && p.y < q.y + q.h; })[0];
  return k ? k.id : '';
}

try {
  ObjC.registerSubclass({
    name: 'PraxisherzRuf',      // liegt unsichtbar über den Knöpfen; nimmt den Druck selbst entgegen, auch wenn ein anderes Fenster vorn ist
    superclass: 'NSView',
    methods: {
      'isFlipped': { types: ['bool', []], implementation: function () { return true; } },
      'acceptsFirstMouse:': { types: ['bool', ['id']], implementation: function () { return true; } },
      'mouseDown:': { types: ['void', ['id']], implementation: function (e) { try { rufDruck(rufUnter(e)); } catch (x) {} } },
      'mouseDragged:': { types: ['void', ['id']], implementation: function (e) { try { rufUeber(rufUnter(e)); } catch (x) { rufUeber(''); } } },
      'mouseUp:': { types: ['void', ['id']], implementation: function () { rufUeber(''); } }
    }
  });
} catch (e) { /* ohne die Knöpfe bleiben Menü und Sichtschutz */ }

var tel = { fenster: null, runde: 0, stand: null, treffer: [], antwort: null, text: '', gesucht: '', ruhig: 0, namen: '', schaltet: false, frage: 0, details: false, alle: false, ab: 0, platz: 0, laeuft: [], aktionen: [], takt: 0, meldung: '', meldungBis: 0 };

ObjC.registerSubclass({
  name: 'PraxisherzFlaeche',      // Koordinaten von oben nach unten
  superclass: 'NSView',
  methods: { 'isFlipped': { types: ['bool', []], implementation: function () { return true; } } }
});

function telFarbe(hex) {
  return $.NSColor.colorWithSRGBRedGreenBlueAlpha(((hex >> 16) & 255) / 255, ((hex >> 8) & 255) / 255, (hex & 255) / 255, 1);
}

// Symbole färben sich, solange die Maus darauf steht (gleiche Farben wie schwebeFarbe in fenster.go). Ein Bereich je Knopf meldet Betreten und Verlassen an
// ziel; steht die Maus beim Neuzeichnen schon darauf, gilt es gleich. Jeder Schritt abgefangen: ohne das bleiben die Knöpfe wie bisher.
var schwebt = { tel: [], anruf: [], schutz: [] };
function schwebeFarbe(c) {
  var r = c >> 16 & 255, g = c >> 8 & 255, b = c & 255;
  return r + g + b > 600 ? 0xbfe0d2 : (Math.floor(r * 4 / 5) << 16) | (Math.floor(g * 4 / 5) << 8) | Math.floor(b * 4 / 5);
}
function schweben(wo, flaeche, grund, sicht, hell) {   // hell: eigene Farbe unter der Maus
  try {
    var nr = schwebt[wo].length;
    schwebt[wo].push({ flaeche: flaeche, grund: grund, hell: hell });
    sicht.addTrackingArea($.NSTrackingArea.alloc.initWithRectOptionsOwnerUserInfo(sicht.bounds, 0x81, ziel, $({ wo: wo, nr: nr })));   // MouseEnteredAndExited, ActiveAlways
    var p = sicht.convertPointFromView(sicht.window.mouseLocationOutsideOfEventStream, $());
    if ($.NSPointInRect(p, sicht.bounds)) schwebeSetzen(wo, nr, true);
  } catch (e) {}
}
function schwebeSetzen(wo, nr, an) {
  var x = (schwebt[wo] || [])[nr];
  if (!x) return;
  x.flaeche.fillColor = x.grund === null ? (an ? telFarbe(0xe5f3ed) : $.NSColor.clearColor) : telFarbe(an ? (x.hell === undefined ? schwebeFarbe(x.grund) : x.hell) : x.grund);
}
function schwebeMelden(ereignis, an) {
  try { var u = ObjC.deepUnwrap(ereignis.trackingArea.userInfo); schwebeSetzen(String(u.wo), parseInt(u.nr, 10), an); } catch (e) {}
}

function telFragen(args, eingabe, fertig) {
  var task = $.NSTask.alloc.init;
  task.launchPath = $(PROG);
  task.arguments = $(['--telefon'].concat(args));
  var aus = $.NSPipe.pipe, ein = $.NSPipe.pipe;
  task.standardOutput = aus;
  task.standardInput = ein;
  task.standardError = $.NSFileHandle.fileHandleWithNullDevice;
  try { task.launch; } catch (e) { return; }
  if (eingabe) ein.fileHandleForWriting.writeData($(eingabe).dataUsingEncoding($.NSUTF8StringEncoding));
  ein.fileHandleForWriting.closeFile;
  tel.laeuft.push({ task: task, aus: aus, fertig: fertig, runde: tel.runde });
}

function telHolen() {
  if (tel.schaltet) return;
  var frage = ++tel.frage;   // nur die Antwort auf die jüngste Frage zählt, sonst spränge der Schalter kurz zurück
  telFragen(['anrufer'], '', function (r, runde) {
    if (runde !== tel.runde || frage !== tel.frage || !tel.fenster) return;
    var namen = function (s) { return JSON.stringify(((s && s.anrufer) || []).filter(function (a) { return a.id === tel.namen; }).map(function (a) { return a.patienten; })); };
    if (r.ok && tel.namen && namen(tel.stand) !== namen(r)) tel.namen = '';   // Namen geändert: Eintrag zuklappen
    if (r.ok) { tel.stand = r; if (Date.now() > tel.meldungBis) tel.meldung = ''; }
    else { tel.stand = tel.stand || { an: false, feld: true, anrufer: [] }; tel.meldung = r.text || 'Praxisherz ist gerade nicht erreichbar'; }
    telZeichnen();
  });
}

// Dieses Telefon an der Warteschlange an- oder abmelden; der Schalter zeigt danach, was die Anlage meldet.
function telSchlange() {
  if (tel.schaltet || !tel.stand) return;
  var an = tel.stand.schlange !== true;
  tel.schaltet = true; tel.frage++; tel.meldung = '';
  telZeichnen();
  telFragen(['schlange', an ? 'an' : 'ab'], '', function (r, runde) {
    if (runde !== tel.runde || !tel.fenster) {   // Fenster schon zu: Fehler trotzdem melden
      if (!r.ok) hinweis('Praxisherz', r.text || 'Das hat nicht geklappt.');
      return;
    }
    tel.schaltet = false;
    if (r.ok && tel.stand) tel.stand.schlange = an;   // bis der neue Stand da ist
    tel.meldung = r.ok ? '' : (r.text || 'Das hat nicht geklappt.');
    tel.meldungBis = Date.now() + 40000;   // übersteht die nächsten Abfragen
    telHolen();
  });
}

// Auftrag (wählen, Akte, suchen): Fenster zu, nur Fehler melden sich noch einmal.
function telTun(args, eingabe) {
  telSchliessen();
  telFragen(args, eingabe || '', function (r) { if (!r.ok) hinweis('Praxisherz', r.text || 'Das hat nicht geklappt.'); });
}

function telSchliessen() {
  tel.runde++;
  var f = tel.fenster;
  tel.fenster = null;
  tel.stand = null; tel.treffer = []; tel.antwort = null; tel.text = ''; tel.gesucht = ''; tel.namen = ''; tel.schaltet = false; tel.details = false; tel.alle = false; tel.ab = 0; tel.aktionen = []; tel.meldung = ''; tel.meldungBis = 0;
  if (f) { try { f.orderOut(null); f.close; } catch (e) {} }
}

var TEL_B = 264;   // Breite, gleich in fenster.go und symbol-linux.py

function telOeffnen() {
  if (tel.fenster) { telSchliessen(); return; }
  tel.runde++;
  var frei = $.NSScreen.mainScreen.visibleFrame;
  tel.oben = frei.origin.y + frei.size.height - 8;
  tel.platz = tel.oben - frei.origin.y - 8;   // höher darf das Fenster nicht werden
  tel.links = frei.origin.x + frei.size.width - TEL_B - 12;
  var f = $.PraxisherzSchutzFenster.alloc.initWithContentRectStyleMaskBackingDefer($.NSMakeRect(tel.links, tel.oben - 200, TEL_B, 200), 0, 2, false);
  f.releasedWhenClosed = false;
  f.level = 3;
  f.hasShadow = true;
  f.backgroundColor = $.NSColor.whiteColor;
  f.appearance = $.NSAppearance.appearanceNamed($('NSAppearanceNameAqua'));   // feste helle Farben auch im dunklen Modus
  f.contentView = $.PraxisherzFlaeche.alloc.initWithFrame($.NSMakeRect(0, 0, TEL_B, 200));
  tel.fenster = f;
  tel.feld = $.NSTextField.alloc.initWithFrame($.NSMakeRect(10, 31, 202, 30));
  tel.feld.placeholderString = $('Name oder Nummer');
  tel.feld.font = $.NSFont.systemFontOfSize(14);
  tel.feld.target = ziel;
  tel.feld.action = 'telEnter:';
  f.contentView.addSubview(tel.feld);
  telZeichnen();
  app.activateIgnoringOtherApps(true);
  f.makeKeyAndOrderFront(null);
  if (ansicht.Tel) { f.makeFirstResponder(tel.feld); telHolen(); tel.takt = Date.now(); }
}

// Ist der Anrufer selbst der Patient? Dann stehen die Herzen in seiner Zeile, sonst (Pflegeheim, mehrere) darunter beim Namen.
function telSelbst(a) { var p = a.patienten || []; return p.length === 1 && p[0].name === a.name; }

// Höhe eines Anrufers in der Liste (gleich den Abständen in telZeichnen).
function telHoehe(a, auf) {
  var n = (a.patienten || []).length;
  return 40 + (telSelbst(a) || (n > 1 && !auf) ? 0 : n * 30);
}

// Welche Anrufer passen? Höchstens soll Stück ab der Zeile ab und nicht höher als platz (mindestens einer); der aufgeklappte ist immer dabei.
function telAusschnitt(liste, soll, ab, namen, platz) {
  var auf = -1, bis = 0;
  liste.forEach(function (a, i) { if (namen && a.id === namen) auf = i; });
  ab = Math.max(0, Math.min(ab, liste.length - 1));
  if (auf >= 0 && auf < ab) ab = auf;
  for (;; ab++) {
    var h = 0;
    for (bis = ab; bis < liste.length && bis - ab < soll; bis++) {
      h += telHoehe(liste[bis], bis === auf);
      if (bis > ab && h > platz) break;
    }
    if (auf < bis) return { ab: ab, bis: bis };
  }
}

function telZeichnen() {
  if (!tel.fenster) return;
  var inhalt = tel.fenster.contentView, B = TEL_B, R = 12, y = 0;
  var alt = ObjC.unwrap(inhalt.subviews) || [];
  alt.forEach(function (v) { if (!v.isEqual(tel.feld)) v.removeFromSuperview; });
  tel.aktionen = []; schwebt.tel = [];
  function text(x, oben, w, h, s, gr, fett, hex, lage) {
    var t = $.NSTextField.labelWithString($(String(s || '')));
    t.font = fett ? $.NSFont.boldSystemFontOfSize(gr) : $.NSFont.systemFontOfSize(gr);
    t.textColor = telFarbe(hex);
    t.alignment = lage || 0;
    t.lineBreakMode = 4;          // am Ende kürzen
    t.setFrame($.NSMakeRect(x, oben, w, h));
    inhalt.addSubview(t);
    return t;
  }
  function flaeche(oben, h, hex, x, w) {
    var b = $.NSBox.alloc.initWithFrame($.NSMakeRect(x || 0, oben, w || B, h));
    b.boxType = 4; b.borderWidth = 0; b.titlePosition = 0;
    b.fillColor = telFarbe(hex);
    inhalt.addSubview(b);
  }
  function knopf(x, oben, w, h, titel, bild, tun, farbe, zeichen) {
    var k = $.NSButton.buttonWithTitleTargetAction($(titel), ziel, 'telKlick:');
    k.font = $.NSFont.systemFontOfSize(12);
    if (bild) {
      var da = false;
      try {
        var i = $.NSImage.imageWithSystemSymbolNameAccessibilityDescription($(bild), $(titel));   // ab macOS 11
        if (i && !i.isNil()) { k.image = i; k.imagePosition = 1; da = true; }
      } catch (e) {}
      if (!da && zeichen) k.title = $(zeichen);
      k.toolTip = $(titel);
      try { k.setAccessibilityLabel($(titel)); } catch (e) {}
    }
    if (farbe) { try { k.contentTintColor = telFarbe(farbe); } catch (e) {} }
    k.tag = tel.aktionen.length;
    tel.aktionen.push(tun);
    k.setFrame($.NSMakeRect(x, oben, w, h));
    inhalt.addSubview(k);
    return k;
  }
  function leise(k, ohne) {   // nur Schrift bzw. Zeichen; unter der Maus mit einer Fläche dahinter (ohne: der Knopf hat schon eine)
    k.bordered = false;
    if (!ohne) {
      try {
        var b = $.NSBox.alloc.initWithFrame(k.frame);
        b.boxType = 4; b.borderWidth = 0; b.titlePosition = 0; b.cornerRadius = 8; b.fillColor = $.NSColor.clearColor;
        inhalt.addSubviewPositionedRelativeTo(b, -1, k);   // NSWindowBelow
        schweben('tel', b, null, k);
      } catch (e) {}
    }
    return k;
  }
  function rund(stelle, oben, gr, grund, titel, bild, farbe, zeichen, tun) {   // rechts, von rechts gezählt; jeder immer an derselben Stelle
    var x = B - 10 - gr - stelle * 31;
    var b = $.NSBox.alloc.initWithFrame($.NSMakeRect(x, oben, gr, gr));
    b.boxType = 4; b.borderWidth = 0; b.titlePosition = 0; b.cornerRadius = gr / 2;
    b.fillColor = telFarbe(grund);
    inhalt.addSubview(b);
    schweben('tel', b, grund, leise(knopf(x, oben, gr, gr, titel, bild, tun, farbe, zeichen), true));
  }
  var PUNKTE = [0x2e9a6b, 0xd99a00, 0xc0392b, 0x9aa5a2, 0x2d6aa8], SCHRIFT = [0x12695d, 0x6b4d00, 0x993d2b, 0x12695d, 0x1f4f82], GRUND = [0xffffff, 0xfff6dd, 0xfbebe8, 0xffffff, 0xe6eefb];
  var kurz = ansicht.Kurz || { Farbe: ansicht.Farbe || 0, Text: ansicht.Kopf || '', Zeilen: [] };
  leise(knopf(R - 4, 3, 90, 24, 'Praxisherz', '', function () { telSchliessen(); lauf(['--oeffnen']); }, 0x1d3b36)).font = $.NSFont.boldSystemFontOfSize(14);
  if (kurz.Farbe) text(100, 7, B - 100 - R - 16, 16, kurz.Text || '', 12, false, SCHRIFT[kurz.Farbe] || 0x1d3b36, 1);
  text(B - R - 14, 6, 16, 18, '●', 13, false, PUNKTE[kurz.Farbe] || 0x9aa5a2).toolTip = $(String(kurz.Text || ''));   // alles in Ordnung: nur der Punkt
  y = 30;
  (kurz.Zeilen || []).forEach(function (z) {
    flaeche(y, 28, GRUND[z.Farbe] || 0xffffff);
    text(R, y + 6, 14, 16, '●', 12, false, PUNKTE[z.Farbe] || 0x9aa5a2);
    text(R + 15, y + 6, B - 2 * R - 15, 16, z.Titel + ': ' + z.Wert, 12, false, SCHRIFT[z.Farbe] || 0x1d3b36).toolTip = $(z.Titel + ': ' + z.Wert);
    y += 29;
  });
  if ((kurz.Zeilen || []).length) y += 7;
  var mitFeld = !!ansicht.Tel && !(tel.stand && tel.stand.feld === false);
  tel.feld.hidden = !mitFeld;
  var liste = (tel.stand && tel.stand.anrufer) || [], teil = null;
  if (mitFeld) {
    tel.feld.setFrame($.NSMakeRect(10, y + 1, B - 20 - 42, 28));
    knopf(B - 10 - 38, y, 40, 30, 'Wählen', 'phone.fill', telEnter, 0, '☎');
    y += 38;
    if (tel.text) {
      tel.treffer.forEach(function (t, i) {
        flaeche(y, 40, i === 0 ? 0xeef4f1 : 0xffffff);
        flaeche(y, 1, 0xe5ebe8);
        text(R, y + 4, B - 2 * R - 34, 17, t.name, 13, true, 0x1d3b36);
        text(R, y + 21, B - 2 * R - 34, 15, t.nummer + (t.art ? ' · ' + t.art : ''), 12, false, 0x5c6e69);
        rund(0, y + 7, 27, i === 0 ? 0xffffff : 0xeef4f1, 'Anrufen', 'phone.fill', 0x12695d, '☎', function () { telTun(['waehlen'], t.nummer); });
        y += 40;
      });
      var satz = tel.antwort ? (tel.antwort.text || '') : 'Suche …';
      if (satz) { flaeche(y, 1, 0xe5ebe8); text(R, y + 7, B - 2 * R, 16, satz, 12, false, 0x5c6e69).toolTip = $(satz); y += 30; }
      if ((tel.text.match(/[A-Za-zÀ-ÿ]/g) || []).length >= 2) {
        var gesucht = tel.text;
        flaeche(y, 1, 0xe5ebe8);
        leise(knopf(R - 4, y + 3, 150, 24, 'In Praxisherz suchen ›', '', function () { telTun(['suchen'], gesucht); }, 0x12695d));
        y += 30;
      }
    } else if (!tel.stand || tel.stand.an) {
      if (!liste.length) { flaeche(y, 1, 0xe5ebe8); text(R, y + 7, B - 2 * R, 16, tel.stand ? 'Heute hat noch niemand angerufen.' : 'Lädt …', 12, false, 0x5c6e69); y += 30; }
      var unten = 28 + 44 + (tel.details ? 24 * (ansicht.Zeilen || []).length + 62 + (ton.stand.geraete ? 84 : 0) : 0);   // Klappzeile, Fuß, Details
      teil = telAusschnitt(liste, tel.alle && !tel.details ? 10 : 3, tel.ab, tel.namen, tel.platz - y - unten);
      liste.slice(teil.ab, teil.bis).forEach(function (a) {
        var patienten = a.patienten || [], selbst = telSelbst(a), auf = tel.namen === a.id, breit = B - R - 16 - 31;
        function herzen(p, nr, oben, gr, grund, stelle) {
          var tun = function (was) { return function () { if (was === 'akte') t2medNachVorn(); telTun([was, a.id, String(nr), p.pruef || '']); }; };
          if (p.t2med) rund(stelle + 1, oben, gr, grund, T2MED, 'heart.fill', 0xc0392b, '♥', tun('akte'));
          if (p.praxisherz) rund(stelle, oben, gr, grund, PRAXISHERZ, 'heart.fill', 0x2e9a6b, '♥', tun('praxisherz'));
        }
        flaeche(y, 1, 0xe5ebe8);
        if (a.waehlen) rund(0, y + 7, 27, 0xeef4f1, 'Zurückrufen', 'phone.fill', 0x315f53, '☎', function () { telTun(['zurueck', a.id]); });
        if (selbst) { herzen(patienten[0], 0, y + 7, 27, 0xeef4f1, 1); breit -= 62; }
        else if (patienten.length > 1) {
          knopf(B - 10 - 31 - 42, y + 8, 44, 24, patienten.length + ' ' + (auf ? '▴' : '▾'), '', function () { tel.namen = auf ? '' : a.id; telZeichnen(); })
            .toolTip = $(patienten.length + ' Patienten mit dieser Nummer');
          breit -= 46;
        }
        text(R, y + 4, breit, 17, a.name, 13, true, 0x1d3b36).toolTip = $(String(a.name || ''));
        text(R, y + 21, breit, 15, a.zeit + ' · ' + a.text, 12, false, a.ton === 'rot' ? 0x993d2b : 0x5c6e69);
        y += 40;
        if (selbst || (patienten.length > 1 && !auf)) return;
        patienten.forEach(function (p, nr) {
          var m = /^(.*), (\d{2}\.\d{2}\.\d{4})$/.exec(p.name || ''), w = B - 20 - 10 - 66;
          flaeche(y, 30, 0xeef4f1);
          if (m) { w -= 72; text(20 + w + 2, y + 7, 68, 16, m[2], 12, false, 0x5c6e69, 1); }
          text(20, y + 7, w, 16, m ? m[1] : p.name, 12, false, 0x315f53).toolTip = $(String(p.name || ''));
          herzen(p, nr, y + 2, 26, 0xffffff, 0);
          y += 30;
        });
      });
    }
  }
  flaeche(y, 1, 0xe5ebe8);
  if (teil && (liste.length > 3 || teil.bis - teil.ab < liste.length)) {
    var zu = function (alle, ab) { return function () { tel.alle = alle; tel.ab = Math.max(0, ab); tel.namen = ''; telZeichnen(); }; };
    leise(knopf(R - 4, y + 2, 74, 24, tel.alle ? 'Weniger ▴' : 'Alle ' + liste.length + ' ▾', '', zu(!tel.alle, 0), 0x12695d));
    if (tel.alle && teil.ab > 0) leise(knopf(R + 72, y + 2, 30, 24, 'Neuere', 'chevron.left', zu(true, teil.ab - (teil.bis - teil.ab)), 0x12695d, '‹'));
    if (tel.alle && teil.bis < liste.length) leise(knopf(R + 104, y + 2, 30, 24, 'Ältere', 'chevron.right', zu(true, teil.bis), 0x12695d, '›'));
  }
  leise(knopf(B - R - 68, y + 2, 72, 24, tel.details ? 'Details ▴' : 'Details ▾', '', function () { tel.details = !tel.details; telZeichnen(); }, 0x5c6e69));
  y += 28;
  // Telefon dieses Macs mit dem Schalter der Warteschlange; Meldungen gehen vor
  flaeche(y, 1, 0xe5ebe8);
  var geht = !!(tel.stand && tel.stand.schalter), an = !!(tel.stand && tel.stand.schlange), satzUnten = tel.meldung || ton.stand.grund || '', zeilen = Math.ceil(satzUnten.length / (ton.stand.moeglich ? 18 : 27)), hoch = zeilen > 1 ? 14 + 16 * zeilen : 30;
  // Womit wird telefoniert? Tischtelefon | dieser Mac (Telefon im Agent); das aktive ist grün
  var rechner = ton.stand.aktiv === 'rechner', geraete = [];
  if (ton.stand.moeglich) {
    geraete.push(['rechner', rechner ? (ton.stand.geraete ? 'Headset wählen' : 'Dieser Mac ist das Telefon') + (ton.stand.name ? ' (' + ton.stand.name + ')' : '') : 'An diesem Mac telefonieren', 'headphones', '🎧', rechner]);
    if (ton.stand.tisch || rechner) geraete.push(['tisch', ton.stand.tisch ? 'Tischtelefon ' + ton.stand.tisch : 'An diesem Mac nicht mehr telefonieren', 'phone.fill', '☎', !rechner]);
  }
  geraete.forEach(function (d, i) {
    var gx = B - R - (geht ? 46 : 0) - 24 - i * 26;
    if (d[4]) flaeche(y + (hoch - 22) / 2, 22, 0xdcebe5, gx, 24);
    leise(knopf(gx, y + (hoch - 22) / 2, 24, 22, d[1], d[2], function () { if (d[0] === 'rechner' && rechner && ton.stand.geraete) { tel.details = !tel.details; telZeichnen(); } else tonGeraet(d[0]); }, d[4] ? 0x12695d : 0x8a9b96, d[3]));
  });
  var fuss = text(R, y + 7, B - 2 * R - (geht ? 46 : 0) - 26 * geraete.length, hoch - 12, tel.meldung || (tel.schaltet ? 'Wird umgeschaltet …' : '') || (ton.stand.grund || '') || (tel.stand && tel.stand.fuss) || ansicht.Unter || '', 12, false, 0x5c6e69);
  if (hoch > 30) { fuss.lineBreakMode = 0; fuss.maximumNumberOfLines = zeilen; }
  if (geht) {
    var titel = an ? 'Von der Warteschlange abmelden' : 'An der Warteschlange anmelden', s = null;
    try {   // ab macOS 10.15, sonst ein Knopf mit Worten
      s = $.NSSwitch.alloc.initWithFrame($.NSMakeRect(B - R - 38, y + (hoch - 22) / 2, 40, 22));
      if (s.isNil()) s = null;
    } catch (e) { s = null; }
    if (s) {
      s.state = (tel.schaltet ? !an : an) ? 1 : 0;
      s.controlSize = 1;
      s.enabled = !tel.schaltet;
      s.target = ziel; s.action = 'telKlick:'; s.tag = tel.aktionen.length;
      tel.aktionen.push(telSchlange);
      s.toolTip = $(titel);
      try { s.setAccessibilityLabel($(titel)); } catch (e) {}
      inhalt.addSubview(s);
    } else knopf(B - R - 44, y + 3, 48, 24, an ? 'an' : 'aus', '', telSchlange).toolTip = $(titel);
  }
  y += hoch;
  // Mikrofon, Lautsprecher, Klingeln für das Telefon im Agent; leer = Standardgerät des Systems. Gleich tonArten in fenster.go.
  if (tel.details && ton.stand.geraete) [['mik', 'Mikrofon'], ['hoer', 'Lautsprecher'], ['kling', 'Klingeln']].forEach(function (d) {
    var g = ton.stand.geraete, wahl = g.wahl[d[0]] || '', liste = [''].concat(g[d[0] === 'mik' ? 'mik' : 'hoer'] || []);
    if (liste.indexOf(wahl) < 0) liste.push(wahl);   // gewählt, aber gerade nicht angesteckt
    text(R, y + 4, 86, 16, d[1], 12, false, 0x1d3b36);
    var p = $.NSPopUpButton.alloc.initWithFramePullsDown($.NSMakeRect(R + 88, y, B - 2 * R - 88, 24), false);
    liste.forEach(function (n) { p.menu.addItemWithTitleActionKeyEquivalent($(n || 'wie im System'), null, $('')); });
    p.selectItemAtIndex(liste.indexOf(wahl));
    p.toolTip = $(wahl || 'wie im System');
    try { p.setAccessibilityLabel($(d[1])); } catch (e) {}
    p.target = ziel; p.action = 'telKlick:'; p.tag = tel.aktionen.length;
    tel.aktionen.push(function () { tonAuftrag(['ton', 'tun'], JSON.stringify({ was: 'geraete', wie: d[0], name: liste[Number(p.indexOfSelectedItem)] || '' })); });
    inhalt.addSubview(p);
    y += 28;
  });
  if (tel.details || !mitFeld) {
    (ansicht.Zeilen || []).forEach(function (z) {
      text(R, y, 14, 16, '●', 12, false, PUNKTE[z.Farbe] || 0x9aa5a2);
      text(R + 15, y, 110, 16, z.Titel, 12, false, 0x1d3b36);
      text(R + 126, y, B - 2 * R - 126, 16, z.Wert, 12, false, 0x5c6e69, 1).toolTip = $(String(z.Wert || ''));
      y += 24;
    });
    if (ansicht.Fuss) { text(R, y, B - 2 * R, 16, ansicht.Fuss, 12, false, 0x5c6e69); y += 22; }
    knopf(R - 4, y, 124, 28, 'Drucker prüfen', '', function () { telSchliessen(); druckerPruefen(); });
    knopf(R + 122, y, 122, 28, 'Protokoll', '', function () { telSchliessen(); protokollOeffnen(); });
    y += 38;
  }
  var esc = knopf(-20, 0, 1, 1, '', '', telSchliessen);   // Esc schließt
  esc.keyEquivalent = $('\u001b');
  tel.fenster.setFrameDisplay($.NSMakeRect(tel.links, tel.oben - y, B, y), true);
}

function telEnter() {
  var t = (ObjC.unwrap(tel.feld.stringValue) || '').trim();
  if (!t) return;
  if (tel.gesucht === t && tel.treffer.length) telTun(['waehlen'], tel.treffer[0].nummer);
  else if (!/[A-Za-zÀ-ÿ]/.test(t)) telTun(['waehlen'], t);
  else if (tel.gesucht === t && tel.antwort && tel.antwort.suchen) telTun(['suchen'], t);
}

// Fünfmal je Sekunde: fertige Aufrufe einsammeln, Eingabe beobachten, alle 15 Sekunden neu holen. Ohne Fenster und Aufrufe sofort fertig.
function telTick() {
  try {
    if (!tel.fenster && !tel.laeuft.length) return;
    var fertig = tel.laeuft.filter(function (a) { return !a.task.isRunning; });
    tel.laeuft = tel.laeuft.filter(function (a) { return fertig.indexOf(a) < 0; });
    fertig.forEach(function (a) {
      var r = {};
      try { r = JSON.parse(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(a.aus.fileHandleForReading.readDataToEndOfFile, $.NSUTF8StringEncoding)) || '{}') || {}; } catch (e) {}
      a.fertig(r, a.runde);
    });
    if (!tel.fenster) return;
    if (!tel.fenster.isKeyWindow) {   // Klick daneben: schließen (nicht sofort, das Fenster braucht einen Moment)
      if (++tel.ruhig > 5) { tel.ruhig = 0; telSchliessen(); }
      return;
    }
    tel.ruhig = 0;
    if (!ansicht.Tel) return;
    var t = (ObjC.unwrap(tel.feld.stringValue) || '').trim();
    if (t !== tel.text) { tel.text = t; tel.treffer = []; tel.antwort = null; tel.gesucht = ''; tel.seit = Date.now(); telZeichnen(); }
    else if (t && tel.gesucht !== t && Date.now() - tel.seit > 300) {
      tel.gesucht = t;
      telFragen(['suche'], t, function (r, runde) {
        if (runde !== tel.runde || tel.text !== t) return;
        tel.antwort = r; tel.treffer = r.treffer || []; telZeichnen();
      });
    }
    if (Date.now() - tel.takt > 15000) { tel.takt = Date.now(); telHolen(); }
  } catch (e) { /* das Fenster darf das Symbol nicht beenden */ }
}

function druckerPruefen() {
  var t = lauf(['--anstoss', 'drucker-pruefen']).trim();
  if (t) hinweis('Drucker prüfen', t);
}

function protokollOeffnen() {
  var t = lauf(['--protokoll']).trim();
  if (t) hinweis('Protokoll', t);
}

ObjC.registerSubclass({
  name: 'PraxisherzSymbol',
  methods: {
    'telTick:': { types: ['void', ['id']], implementation: function () { telTick(); try { anrufTippen(); } catch (e) {} try { notrufAbholen(); } catch (e) {} } },
    'notrufTick:': { types: ['void', ['id']], implementation: function () { notrufTick(); offenTick(); try { rufText(); notrufAbholen(); } catch (e) {} } },
    'rufTakt:': { types: ['void', ['id']], implementation: function () { try { rufTakt(); } catch (e) { rufEnde(); } } },
    'notrufLaut:': { types: ['void', ['id']], implementation: function () { try { notrufTun('laut'); } catch (e) {} } },
    'notrufLeise:': { types: ['void', ['id']], implementation: function () { try { notrufTun('leise'); } catch (e) {} } },
    'notrufKlick:': {
      types: ['void', ['id']],
      implementation: function (sender) { try { var a = notruf.aktionen[parseInt(sender.tag, 10) || 0]; if (a) notrufTun(a); } catch (e) {} }
    },
    'offenKlick:': {
      types: ['void', ['id']],
      implementation: function (sender) { try { var a = offen.aktionen[parseInt(sender.tag, 10) || 0]; if (a) offenTun(a); } catch (e) {} }
    },
    'entsperrt:': { types: ['void', ['id']], implementation: function () { notruf.gesperrt = false; notruf.gemeldet = []; } },   // jetzt ist der Ruf auch zu sehen
    'telOeffnen:': { types: ['void', ['id']], implementation: function () { try { telOeffnen(); } catch (e) {} } },
    'telGesperrt:': { types: ['void', ['id']], implementation: function () { notruf.gesperrt = true; try { telSchliessen(); } catch (e) {} try { offenWeg(); notrufFragen(['--offen', 'zu'], function () {}); } catch (e) {} } },
    'telEnter:': { types: ['void', ['id']], implementation: function () { try { telEnter(); } catch (e) {} } },
    'mouseEntered:': { types: ['void', ['id']], implementation: function (e) { schwebeMelden(e, true); } },
    'mouseExited:': { types: ['void', ['id']], implementation: function (e) { schwebeMelden(e, false); } },
    'telKlick:': {
      types: ['void', ['id']],
      implementation: function (sender) { try { var f = tel.aktionen[parseInt(sender.tag, 10) || 0]; if (f) f(); } catch (e) {} }
    },
    'tick:': { types: ['void', ['id']], implementation: function () { aktualisieren(); } },
    'tonTick:': { types: ['void', ['id']], implementation: function () { tonTick(); } },
    'anrufTick:': { types: ['void', ['id']], implementation: function () { anrufTick(); } },
    'anrufKlick:': {
      types: ['void', ['id']],
      implementation: function (sender) { try { var f = anruf.aktionen[parseInt(sender.tag, 10) || 0]; if (f) f(); } catch (e) {} }
    },
    'control:textView:doCommandBySelector:': {   // Suchfeld im Fenster „Anruf“: Pfeile, Enter, Esc
      types: ['bool', ['id', 'id', 'selector']],
      implementation: function (feld, _text, befehl) { try { return anrufTaste(String(ObjC.unwrap(befehl) || befehl)); } catch (e) { return false; } }
    },
    'schutzTick:': { types: ['void', ['id']], implementation: function () { schutzTick(); } },
    'schutzAnmeldenZeigen:': {
      types: ['void', ['id']],
      implementation: function () {
        try {
          var t = schutz.teile;
          [t.name, t.passwort, t.los].forEach(function (w) { w.hidden = false; });
          schutz.fenster[0].makeFirstResponder(t.name);
        } catch (e) {}
      }
    },
    'schutzAnmelden:': {
      types: ['void', ['id']],
      implementation: function () {
        try {
          var t = schutz.teile;
          if (schutz.wartet) return;
          var name = (ObjC.unwrap(t.name.stringValue) || '').replace(/[\r\n]/g, ' ');
          var passwort = (ObjC.unwrap(t.passwort.stringValue) || '').replace(/[\r\n]/g, ' ');
          t.passwort.stringValue = $('');
          schutzMeldung('Wird geprüft …');
          schutzFragen(['--schutz-anmelden'], name + '\n' + passwort + '\n', function (text, ende) {
            if (ende === 0) { schutz.weg = schutz.seit; schutzSchliessen(); }   // der Agent nimmt den Sichtschutz gleich weg
            else { schutzMeldung(text || 'Anmeldung nicht möglich.'); schutz.fenster[0].makeFirstResponder(t.passwort); }
          });
        } catch (e) {}
      }
    },
    'schutzPause:': { types: ['void', ['id']], implementation: function () { try { schutzStempeln('pause'); } catch (e) {} } },
    'schutzGeht:': { types: ['void', ['id']], implementation: function () { try { schutzStempeln('geht'); } catch (e) {} } },
    'schutzAbmelden:': { types: ['void', ['id']], implementation: function () { try { schutzSitzung('abmelden', 'Von diesem Mac abmelden?'); } catch (e) {} } },
    'schutzAus:': { types: ['void', ['id']], implementation: function () { try { schutzSitzung('aus', 'Diesen Mac herunterfahren?'); } catch (e) {} } },
    'telefonOeffnen:': { types: ['void', ['id']], implementation: function () { try { var t = lauf(['--telefon-oeffnen']).trim(); if (t) hinweis('Telefon', t); } catch (e) {} } },
    'oeffnen:': { types: ['void', ['id']], implementation: function () { lauf(['--oeffnen']); } },
    'pruefen:': { types: ['void', ['id']], implementation: function () { druckerPruefen(); } },
    'protokoll:': { types: ['void', ['id']], implementation: function () { protokollOeffnen(); } },
    'entfernen:': {
      types: ['void', ['id']],
      implementation: function () {
        var namen = ansicht.Entfernen || [];
        if (!namen.length) return;
        var a = $.NSAlert.alloc.init;
        a.messageText = $('Alte Drucker entfernen');
        a.informativeText = $('Diese Drucker stammen von Praxisherz, sind aber alt (frühere Adresse) oder doppelt:\n\n• ' + namen.join('\n• ') +
          '\n\nSie werden nicht mehr gebraucht. Jetzt von diesem Mac entfernen?\n\nDie aktuellen Drucker von Praxisherz bleiben unverändert.');
        a.addButtonWithTitle($('Entfernen'));
        a.addButtonWithTitle($('Abbrechen'));
        $.NSApplication.sharedApplication.activateIgnoringOtherApps(true);
        if (a.runModal == 1000) {
          var t = lauf(['--anstoss', 'drucker-entfernen'].concat(namen)).trim();
          if (t) hinweis('Alte Drucker entfernen', t);
        }
      }
    }
  }
});

var ziel = $.PraxisherzSymbol.alloc.init;
var app = $.NSApplication.sharedApplication;
app.setActivationPolicy(1); // NSApplicationActivationPolicyAccessory: kein Symbol im Dock
var item = $.NSStatusBar.systemStatusBar.statusItemWithLength(-1);
var menu = $.NSMenu.alloc.initWithTitle($('Praxisherz'));
menu.autoenablesItems = false;
item.menu = menu;

function eintrag(titel, aktion, unter) {
  var m = $.NSMenuItem.alloc.initWithTitleActionKeyEquivalent($(titel), aktion || null, $(''));
  if (aktion) {
    m.target = ziel;
  } else {
    m.enabled = false;
  }
  (unter || menu).addItem(m);
}

// Links tel:… (z. B. „Anrufen“ in T2med): Mit Telefon-Modul wird die Hilfs-App einmal je Benutzer zum Programm für solche Links,
// damit das Telefon des Arbeitsplatzes wählt. Nur einmal (Merker in den Einstellungen des Benutzers): Wer danach in
// FaceTime → Einstellungen → „Standard für Anrufe“ etwas anderes wählt, behält das. Nicht an einem Mac geprüft.
var telGeprueft = false;
function telStandard() {
  if (telGeprueft || !ansicht.Tel) return;
  telGeprueft = true;
  try {
    var merker = $.NSUserDefaults.standardUserDefaults;
    if (merker.boolForKey('PraxisherzTelStandard')) return;
    ObjC.import('CoreServices');
    $.LSSetDefaultHandlerForURLScheme($('tel'), $('de.praxisherz.starter'));
    merker.setBoolForKey(true, 'PraxisherzTelStandard');
  } catch (e) { /* bleibt bei der Wahl von Hand */ }
}

function aktualisieren() {
  try {
    ansicht = JSON.parse(lauf(['--ansicht']) || '{}');
  } catch (e) {
    ansicht = { Farbe: 2, Kopf: 'Zustand nicht lesbar', Zeilen: [] };
  }
  if (ansicht.Neustart && !ton.stand.gespraech) {   // nie mitten im Gespräch
     app.terminate(null); return; } // Agent hat sich aktualisiert: das neue Programm startet das Symbol neu
  telStandard();
  var farbe = ansicht.Farbe || 0;
  item.button.title = $('♥' + (farbe === 0 ? '' : ' ' + PUNKT[farbe]));
  item.button.toolTip = $(ansicht.Tooltip || 'Praxisherz');
  menu.removeAllItems;
  // Nur, was nicht stimmt, steht einzeln da; alles andere unter „Details“ (Entwurf A)
  var kurz = ansicht.Kurz || { Text: ansicht.Kopf || '', Zeilen: [] };
  if (notruf.v.An) {   // ganz oben: wer Hilfe braucht, sucht nicht
    eintrag('Notfall: ' + (notruf.v.Raum || 'Hilfe rufen'), 'notrufLaut:');
    eintrag('Leise Hilfe rufen', 'notrufLeise:');
    menu.addItem($.NSMenuItem.separatorItem);
  }
  eintrag('Praxisherz – ' + (kurz.Text || ''));
  (kurz.Zeilen || []).forEach(function (z) { eintrag(PUNKT[z.Farbe] + ' ' + z.Titel + ': ' + z.Wert); });
  menu.addItem($.NSMenuItem.separatorItem);
  eintrag(ansicht.Tel ? 'Letzte Anrufer und Wählen …' : 'Zustand anzeigen', 'telOeffnen:');
  if (ansicht.Hoerer) eintrag('Telefon öffnen', 'telefonOeffnen:');
  eintrag('Praxisherz öffnen', 'oeffnen:');
  eintrag('Drucker prüfen', 'pruefen:');
  if ((ansicht.Entfernen || []).length) eintrag('Alte Drucker entfernen …', 'entfernen:');
  eintrag('Protokoll', 'protokoll:');
  var unter = $.NSMenu.alloc.initWithTitle($('Details'));
  unter.autoenablesItems = false;
  if (ansicht.Unter) eintrag(ansicht.Unter, null, unter);
  if (ansicht.Fuss) eintrag(ansicht.Fuss, null, unter);
  (ansicht.Zeilen || []).forEach(function (z) { eintrag(PUNKT[z.Farbe] + ' ' + z.Titel + ': ' + z.Wert, null, unter); });
  var d = $.NSMenuItem.alloc.initWithTitleActionKeyEquivalent($('Details'), null, $(''));
  d.submenu = unter;
  menu.addItem(d);
}

aktualisieren();
schutzTick();
notrufTick();
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(0.5, ziel, 'notrufTick:', null, true);
try {   // auch während einer Rückfrage am Sichtschutz: Rufe zeigen, Antworten abholen
  $.NSRunLoop.currentRunLoop.addTimerForMode($.NSTimer.timerWithTimeIntervalTargetSelectorUserInfoRepeats(0.5, ziel, 'notrufTick:', null, true), $.NSModalPanelRunLoopMode);
} catch (e) { /* dann nach der Rückfrage */ }
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(5, ziel, 'tick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(0.5, ziel, 'schutzTick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(0.5, ziel, 'tonTick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(1, ziel, 'anrufTick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(0.2, ziel, 'telTick:', null, true);
try {   // Bildschirm gesperrt: Fenster schließen
  $.NSDistributedNotificationCenter.defaultCenter.addObserverSelectorNameObject(ziel, 'telGesperrt:', $('com.apple.screenIsLocked'), null);
  $.NSDistributedNotificationCenter.defaultCenter.addObserverSelectorNameObject(ziel, 'entsperrt:', $('com.apple.screenIsUnlocked'), null);
} catch (e) { /* dann schließt es, sobald es nicht mehr vorn ist */ }
app.run;
