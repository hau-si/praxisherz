// Praxisherz-Symbol in der Menüleiste (macOS), gestartet von „praxisherz-starter --tray“ über osascript (JavaScript for
// Automation, ohne Zusatzprogramme). Inhalt und Logik kommen vom Starterprogramm („--ansicht“ liefert dieselben Zeilen wie
// das Statusfenster unter Windows); hier wird nur das Menü gezeichnet und es werden die Knöpfe weitergereicht.
// Dazu der Sichtschutz (ruhige Seite über allen Bildschirmen, solange die Mitarbeiterkarte nicht aufliegt).
// Nicht auf einem Mac geprüft.
ObjC.import('Cocoa');

var PROG = ObjC.unwrap($.NSProcessInfo.processInfo.environment.objectForKey('PRAXISHERZ_PROGRAMM'));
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
  $.NSApplication.sharedApplication.activateIgnoringOtherApps(true);
  a.runModal;
}

// Wie lauf(), aber mit Eingabe (Anmeldename und Passwort gehen so an das Starterprogramm, nie in eine Datei) und mit dem Ende.
function laufMit(args, eingabe) {
  var task = $.NSTask.alloc.init;
  task.launchPath = $(PROG);
  task.arguments = $(args);
  var aus = $.NSPipe.pipe;
  var ein = $.NSPipe.pipe;
  task.standardOutput = aus;
  task.standardInput = ein;
  task.standardError = $.NSFileHandle.fileHandleWithNullDevice;
  try { task.launch; } catch (e) { return { ende: 1, text: '' }; }
  if (eingabe) ein.fileHandleForWriting.writeData($(eingabe).dataUsingEncoding($.NSUTF8StringEncoding));
  ein.fileHandleForWriting.closeFile;
  var data = aus.fileHandleForReading.readDataToEndOfFile;
  task.waitUntilExit;
  return { ende: task.terminationStatus, text: (ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding)) || '').trim() };
}

// ---- Sichtschutz (Wunsch des Nutzers 19.12.2026): ruhige Seite über allen Bildschirmen, solange sichtschutz.json „an“ sagt ----
// Texte und alles, was den Server braucht, kommen vom Starterprogramm (--schutz, --schutz-anmelden, --schutz-stempel,
// --schutz-knopf; schutz_skript.go). Jeder Schritt ist abgefangen: Ein Fehler hier darf das Symbol in der Menüleiste nicht beenden.
var SCHUTZ_DATEI = '/Library/Application Support/Praxisherz/sichtschutz.json';
var schutz = { fenster: [], seit: 0, weg: 0, runde: 0, teile: {}, knoepfe: {} };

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
  schutz.fenster = []; schutz.seit = 0; schutz.teile = {}; schutz.knoepfe = {};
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
  var farbe = a.Aussehen === 'c' ? $.NSColor.colorWithSRGBRedGreenBlueAlpha(0.07, 0.41, 0.365, 1) : $.NSColor.blackColor;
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
}

function schutzKnopf(inhalt, kennung, titel, aktion) {
  var k = $.NSButton.buttonWithTitleTargetAction($(titel), ziel, aktion);
  inhalt.addSubview(k);
  schutz.knoepfe[kennung] = k;
  return k;
}

function schutzInhalt(f, a, breite, hoehe) {
  var inhalt = f.contentView;
  var t = schutz.teile;
  var y = Math.round(hoehe / 2) + 120;
  t.uhr = schutzText(inhalt, a.Uhr, 96, false); schutzMitte(t.uhr, breite, y);
  t.datum = schutzText(inhalt, a.Datum, 24, false); schutzMitte(t.datum, breite, y - 44);
  t.kopf = schutzText(inhalt, a.Kopf, 28, true); schutzMitte(t.kopf, breite, y - 110);
  t.zeile = schutzText(inhalt, a.Zeile, 20, false); schutzMitte(t.zeile, breite, y - 146);
  t.meldung = schutzText(inhalt, ' ', 16, false); schutzMitte(t.meldung, breite, y - 186);
  t.breite = breite; t.meldungY = y - 186;
  // Knopfreihe: nebeneinander, zusammen mittig
  var reihe = [];
  if (a.Anmelden) reihe.push(schutzKnopf(inhalt, 'anmelden', 'Ohne Karte anmelden', 'schutzAnmeldenZeigen:'));
  if (a.Stempel) { reihe.push(schutzKnopf(inhalt, 'pause', 'Pause beginnen', 'schutzPause:')); reihe.push(schutzKnopf(inhalt, 'geht', 'Ausstempeln', 'schutzGeht:')); }
  if (a.Knoepfe) { reihe.push(schutzKnopf(inhalt, 'abmelden', 'Abmelden', 'schutzAbmelden:')); reihe.push(schutzKnopf(inhalt, 'aus', 'Herunterfahren', 'schutzAus:')); }
  var gesamt = 0;
  reihe.forEach(function (k) { k.sizeToFit; gesamt += k.frame.size.width + 10; });
  var x = Math.round((breite - gesamt + 10) / 2);
  reihe.forEach(function (k) { k.setFrameOrigin($.NSMakePoint(x, y - 236)); x += k.frame.size.width + 10; });
  // Anmeldefeld (zweiter Weg ohne Karte): erst nach „Ohne Karte anmelden“ sichtbar
  var links = Math.round((breite - 280) / 2);
  t.name = $.NSTextField.alloc.initWithFrame($.NSMakeRect(links, y - 282, 280, 26));
  t.name.placeholderString = $('Anmeldename');
  t.passwort = $.NSSecureTextField.alloc.initWithFrame($.NSMakeRect(links, y - 316, 280, 26));
  t.passwort.placeholderString = $('Passwort');
  t.passwort.target = ziel; t.passwort.action = 'schutzAnmelden:';   // Eingabetaste im Passwortfeld
  t.los = $.NSButton.buttonWithTitleTargetAction($('Anmelden'), ziel, 'schutzAnmelden:');
  t.los.sizeToFit;
  t.los.setFrameOrigin($.NSMakePoint(Math.round((breite - t.los.frame.size.width) / 2), y - 356));
  [t.name, t.passwort, t.los].forEach(function (w) { w.hidden = true; inhalt.addSubview(w); });
}

function schutzMeldung(text) {
  var t = schutz.teile;
  if (!t.meldung) return;
  t.meldung.stringValue = $(text || ' ');
  schutzMitte(t.meldung, t.breite, t.meldungY);
}

function schutzStempeln(art) {
  var r = laufMit(['--schutz-stempel', art], '');
  schutzMeldung(r.text);
  if (r.ende === 0) (art === 'geht' ? ['pause', 'geht'] : ['pause']).forEach(function (k) { if (schutz.knoepfe[k]) schutz.knoepfe[k].hidden = true; });
}

function schutzSitzung(was, frage) {
  var a = $.NSAlert.alloc.init;
  a.messageText = $(frage);
  a.informativeText = $('Nicht gespeicherte Arbeit kann verloren gehen.');
  a.addButtonWithTitle($(was === 'aus' ? 'Herunterfahren' : 'Abmelden'));
  a.addButtonWithTitle($('Abbrechen'));
  a.window.level = 1001;   // über dem Sichtschutz
  if (a.runModal == 1000) {
    var r = laufMit(['--schutz-knopf', was], '');
    if (r.ende !== 0) schutzMeldung(r.text || 'Nicht möglich.');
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
var anruf = { fenster: null, kennung: '', weg: '', daten: null, bild: '', alle: false, such: '', wahl: 0, feld: null, aktionen: [], laeuft: false };
var T2MED = 'In T2med öffnen', PRAXISHERZ = 'In Praxisherz öffnen';   // gleich in fenster.go und symbol-linux.py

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
    if (!d || !/^[0-9a-f]{16}$/.test(d.kennung || '') || !Array.isArray(d.patienten) || (d.patienten.length < 1 && !t) || d.patienten.length > ANRUF_MAX) return null;
    for (var i = 0; i < d.patienten.length; i++) if (typeof d.patienten[i] !== 'string' || !d.patienten[i] || d.patienten[i].length > 120) return null;
    return { kennung: d.kennung, titel: String(d.titel || 'Anruf').slice(0, 120), patienten: d.patienten, server: d.server === true, telefon: t,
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
}

function anrufWeg() { anruf.weg = anruf.kennung; anrufSchliessen(); }

// Auftrag über das Telefon-Modul; nur Fehler melden sich.
function anrufFragen(args) {
  telFragen(args, '', function (r) { anruf.laeuft = false; if (!r.ok) hinweis('Praxisherz', r.text || 'Das hat nicht geklappt.'); });
}

function anrufTun(was, nr) {
  if (was === 'akte' && !anruf.daten.server) lauf(['--anruf-wahl', anruf.kennung, String(nr)]);
  else anrufFragen([was, anruf.kennung, String(nr)]);
  if (!anruf.daten.telefon) anrufWeg();   // am Tischtelefon bleibt das Fenster: „Auflegen“ wird noch gebraucht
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
  var f = $.NSPanel.alloc.initWithContentRectStyleMaskBackingDefer($.NSMakeRect(0, 0, 420, 200), 1 | 128, 2, false);   // Titelzeile, nimmt den Fokus nicht
  f.releasedWhenClosed = false;
  f.title = $('Anruf – Praxisherz');
  f.level = 3;                 // schwebt über den Fenstern
  f.hidesOnDeactivate = false;
  f.contentView = $.PraxisherzFlaeche.alloc.initWithFrame($.NSMakeRect(0, 0, 420, 200));
  anruf.fenster = f;
  anrufZeichnen();
  f.orderFrontRegardless;
}

function anrufZeichnen() {
  var a = anruf.daten, inhalt = anruf.fenster.contentView, B = 420, y = 14, x = 12;
  (ObjC.unwrap(inhalt.subviews) || []).forEach(function (v) { if (!anruf.feld || !v.isEqual(anruf.feld)) v.removeFromSuperview; });
  anruf.aktionen = [];
  function text(links, oben, w, s, fett) {
    var t = $.NSTextField.labelWithString($(s));
    if (fett) t.font = $.NSFont.boldSystemFontOfSize(14);
    t.lineBreakMode = 5;       // in der Mitte kürzen: hinten steht das Geburtsdatum
    t.setFrame($.NSMakeRect(links, oben, w, 20));
    inhalt.addSubview(t);
  }
  function knopf(w, titel, tun, an) {
    var k = $.NSButton.buttonWithTitleTargetAction($(titel), ziel, 'anrufKlick:');
    k.tag = anruf.aktionen.length;
    anruf.aktionen.push(tun);
    k.enabled = an !== false;
    k.setFrame($.NSMakeRect(x, y, w, 28));
    inhalt.addSubview(k);
    x += w + 4;
    return k;
  }
  text(16, y, B - 32, a.titel, true);
  y += 30;
  if (a.telefon) {
    if (a.telefon.lage === 'gespraech') knopf(130, 'Auflegen', function () { anrufLeitung('auflegen'); });
    else {
      if (a.telefon.annehmen) knopf(130, 'Annehmen', function () { anrufLeitung('annehmen'); });
      knopf(130, 'Ablehnen', function () { anrufLeitung('ablehnen'); });
      if (!a.telefon.annehmen) text(x + 8, y + 5, B - x - 24, 'Am Telefon abheben.');
    }
    y += 42;
  }
  var lang = a.patienten.length > ANRUF_DIREKT;
  if (lang && anruf.alle) {
    if (!anruf.feld) {
      anruf.feld = $.NSTextField.alloc.initWithFrame($.NSMakeRect(16, y, B - 32, 26));
      anruf.feld.placeholderString = $('Name oder Geburtsdatum');
      anruf.feld.delegate = ziel;
      inhalt.addSubview(anruf.feld);
    }
    anruf.feld.setFrame($.NSMakeRect(16, y, B - 32, 26));
    y += 34;
    var treffer = anrufTreffer();
    if (treffer.indexOf(anruf.wahl) < 0) anruf.wahl = treffer.length ? treffer[0] : -1;
    var teil = anrufAusschnitt(treffer.length, Math.max(0, treffer.indexOf(anruf.wahl)), ANRUF_ZEILEN);
    treffer.slice(teil.ab, teil.bis).forEach(function (nr) {
      x = 12;
      knopf(B - 24, (nr === anruf.wahl ? '✓ ' : '') + a.patienten[nr], function () { anruf.wahl = nr; anrufZeichnen(); }).cell.lineBreakMode = 5;
      y += 30;
    });
    text(16, y + 2, B - 32, !treffer.length ? 'Niemand passt.' : treffer.length > ANRUF_ZEILEN ? treffer.length + ' Patienten – tippen grenzt ein, Pfeiltasten blättern' : '');
    y += 28;
    x = 12;
    knopf(176, T2MED, function () { anrufTun('akte', anruf.wahl); }, anruf.wahl >= 0 && a.t2med[anruf.wahl]);
    if (a.praxisherz) knopf(176, PRAXISHERZ, function () { anrufTun('praxisherz', anruf.wahl); }, anruf.wahl >= 0);
    y += 40;
  } else {
    if (anruf.feld) { anruf.feld.removeFromSuperview; anruf.feld = null; }
    a.patienten.slice(0, ANRUF_DIREKT).forEach(function (p, nr) {
      text(16, y, B - 32, p);
      y += 22; x = 12;
      if (a.t2med[nr]) knopf(176, T2MED, function () { anrufTun('akte', nr); });
      if (a.praxisherz) knopf(176, PRAXISHERZ, function () { anrufTun('praxisherz', nr); });
      y += 42;
    });
  }
  x = 12;
  if (lang && !anruf.alle) knopf(176, 'Alle anzeigen (' + a.patienten.length + ')', anrufAlle);
  x = B - 16 - 120;
  knopf(120, 'Schließen', anrufWeg);
  y += 38;
  var frei = $.NSScreen.mainScreen.visibleFrame, rahmen = anruf.fenster.frameRectForContentRect($.NSMakeRect(0, 0, B, y));
  anruf.fenster.setFrameDisplay($.NSMakeRect(frei.origin.x + frei.size.width - B - 24, frei.origin.y + 24, B, rahmen.size.height), true);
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
    var a = anrufLesen();
    if (!a) { anruf.weg = ''; if (anruf.fenster) anrufSchliessen(); return; }
    if (a.kennung === anruf.weg) return;
    var bild = JSON.stringify([a.kennung, a.telefon]);
    if (a.kennung !== anruf.kennung) { anrufSchliessen(); anrufOeffnen(a); anruf.bild = bild; }
    else if (bild !== anruf.bild) { anruf.daten = a; anruf.bild = bild; anrufZeichnen(); }   // angenommen: andere Knöpfe
  } catch (e) { /* das Fenster darf das Symbol nicht beenden */ }
}

// ---- Fenster „Praxisherz“: wählen und letzte Anrufer (Entwurf A, fenster.go) ----
// Daten holt das Starterprogramm („--telefon …“, Antwort als JSON) erst beim Öffnen und danach alle 15 Sekunden, solange das Fenster
// offen ist. Die Aufrufe laufen nebenher (telTick sieht nach, ob einer fertig ist), damit das Symbol nie auf das Netz wartet. Beim
// Schließen (Klick daneben, Esc, Bildschirmsperre, Sichtschutz) wird alles verworfen; Suchtexte gehen nur über die Standardeingabe.
var tel = { fenster: null, runde: 0, stand: null, treffer: [], antwort: null, text: '', gesucht: '', ruhig: 0, namen: '', name: -1, details: false, alle: false, ab: 0, platz: 0, laeuft: [], aktionen: [], takt: 0, meldung: '' };

ObjC.registerSubclass({
  name: 'PraxisherzFlaeche',      // Koordinaten von oben nach unten
  superclass: 'NSView',
  methods: { 'isFlipped': { types: ['bool', []], implementation: function () { return true; } } }
});

function telFarbe(hex) {
  return $.NSColor.colorWithSRGBRedGreenBlueAlpha(((hex >> 16) & 255) / 255, ((hex >> 8) & 255) / 255, (hex & 255) / 255, 1);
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
  telFragen(['anrufer'], '', function (r, runde) {
    if (runde !== tel.runde || !tel.fenster) return;
    var namen = function (s) { return JSON.stringify(((s && s.anrufer) || []).filter(function (a) { return a.id === tel.namen; }).map(function (a) { return a.patienten; })); };
    if (r.ok && tel.namen && namen(tel.stand) !== namen(r)) { tel.namen = ''; tel.name = -1; }   // Namen geändert: die Wahl gilt nicht mehr
    if (r.ok) { tel.stand = r; tel.meldung = ''; }
    else { tel.stand = tel.stand || { an: false, feld: true, anrufer: [] }; tel.meldung = r.text || 'Praxisherz ist gerade nicht erreichbar'; }
    if (!tel.text) telZeichnen();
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
  tel.stand = null; tel.treffer = []; tel.antwort = null; tel.text = ''; tel.gesucht = ''; tel.namen = ''; tel.name = -1; tel.details = false; tel.alle = false; tel.ab = 0; tel.aktionen = []; tel.meldung = '';
  if (f) { try { f.orderOut(null); f.close; } catch (e) {} }
}

function telOeffnen() {
  if (tel.fenster) { telSchliessen(); return; }
  tel.runde++;
  var frei = $.NSScreen.mainScreen.visibleFrame;
  tel.oben = frei.origin.y + frei.size.height - 8;
  tel.platz = tel.oben - frei.origin.y - 8;   // höher darf das Fenster nicht werden
  tel.links = frei.origin.x + frei.size.width - 372 - 12;
  var f = $.PraxisherzSchutzFenster.alloc.initWithContentRectStyleMaskBackingDefer($.NSMakeRect(tel.links, tel.oben - 200, 372, 200), 0, 2, false);
  f.releasedWhenClosed = false;
  f.level = 3;
  f.hasShadow = true;
  f.backgroundColor = $.NSColor.whiteColor;
  f.appearance = $.NSAppearance.appearanceNamed($('NSAppearanceNameAqua'));   // feste helle Farben auch im dunklen Modus
  f.contentView = $.PraxisherzFlaeche.alloc.initWithFrame($.NSMakeRect(0, 0, 372, 200));
  tel.fenster = f;
  tel.feld = $.NSTextField.alloc.initWithFrame($.NSMakeRect(16, 60, 272, 34));
  tel.feld.placeholderString = $('Name oder Nummer');
  tel.feld.font = $.NSFont.systemFontOfSize(15);
  tel.feld.target = ziel;
  tel.feld.action = 'telEnter:';
  f.contentView.addSubview(tel.feld);
  telZeichnen();
  app.activateIgnoringOtherApps(true);
  f.makeKeyAndOrderFront(null);
  if (ansicht.Tel) { f.makeFirstResponder(tel.feld); telHolen(); tel.takt = Date.now(); }
}

// Höhe eines Anrufers in der Liste (gleich den Abständen in telZeichnen).
function telHoehe(a, auf, name) {
  var p = a.patienten || [];
  if (!p.length) return 52;
  if (p.length === 1) return 48 + (p[0].name !== a.name ? 22 : 0) + 38;
  return 48 + 38 + (auf ? p.length * 34 + (name >= 0 ? 38 : 0) : 0);
}

// Welche Anrufer passen? Höchstens soll Stück ab der Zeile ab und nicht höher als platz (mindestens einer); der aufgeklappte ist immer dabei.
function telAusschnitt(liste, soll, ab, namen, name, platz) {
  var auf = -1, bis = 0;
  liste.forEach(function (a, i) { if (namen && a.id === namen) auf = i; });
  ab = Math.max(0, Math.min(ab, liste.length - 1));
  if (auf >= 0 && auf < ab) ab = auf;
  for (;; ab++) {
    var h = 0;
    for (bis = ab; bis < liste.length && bis - ab < soll; bis++) {
      h += telHoehe(liste[bis], bis === auf, name);
      if (bis > ab && h > platz) break;
    }
    if (auf < bis) return { ab: ab, bis: bis };
  }
}

function telZeichnen() {
  if (!tel.fenster) return;
  var inhalt = tel.fenster.contentView, B = 372, R = 16, y = 0;
  var alt = ObjC.unwrap(inhalt.subviews) || [];
  alt.forEach(function (v) { if (!v.isEqual(tel.feld)) v.removeFromSuperview; });
  tel.aktionen = [];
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
  function knopf(x, oben, w, h, titel, bild, tun) {
    var k = $.NSButton.buttonWithTitleTargetAction($(titel), ziel, 'telKlick:');
    if (bild) {
      try {
        var i = $.NSImage.imageWithSystemSymbolNameAccessibilityDescription($(bild), $(titel));   // ab macOS 11
        if (i && !i.isNil()) { k.image = i; k.imagePosition = 1; }
      } catch (e) {}
      k.toolTip = $(titel);
    }
    k.tag = tel.aktionen.length;
    tel.aktionen.push(tun);
    k.setFrame($.NSMakeRect(x, oben, w, h));
    inhalt.addSubview(k);
    return k;
  }
  var PUNKTE = [0x2e9a6b, 0xd99a00, 0xc0392b, 0x9aa5a2, 0x2d6aa8], SCHRIFT = [0x12695d, 0x6b4d00, 0x993d2b, 0x12695d, 0x1f4f82], GRUND = [0xffffff, 0xfff6dd, 0xfbebe8, 0xffffff, 0xe6eefb];
  var kurz = ansicht.Kurz || { Farbe: ansicht.Farbe || 0, Text: ansicht.Kopf || '', Zeilen: [] };
  text(R, 14, 120, 20, 'Praxisherz', 15, true, 0x1d3b36);
  text(140, 15, B - 140 - R, 18, '● ' + (kurz.Text || ''), 13, false, SCHRIFT[kurz.Farbe] || 0x1d3b36, 1);
  y = 46;
  flaeche(y, 1, 0xe5ebe8);
  (kurz.Zeilen || []).forEach(function (z) {
    flaeche(y + 1, 34, GRUND[z.Farbe] || 0xffffff);
    text(R, y + 9, 14, 18, '●', 13, false, PUNKTE[z.Farbe] || 0x9aa5a2);
    text(R + 18, y + 9, B - 2 * R - 18, 18, z.Titel + ': ' + z.Wert, 13, false, SCHRIFT[z.Farbe] || 0x1d3b36).toolTip = $(String(z.Wert || ''));
    y += 35;
  });
  var mitFeld = !!ansicht.Tel && !(tel.stand && tel.stand.feld === false);
  tel.feld.hidden = !mitFeld;
  if (mitFeld) {
    tel.feld.setFrame($.NSMakeRect(R, y + 14, B - 2 * R - 62, 30));
    knopf(B - R - 54, y + 13, 54, 32, 'Wählen', 'phone.fill', telEnter);
    y += 58;
    if (tel.text) {
      tel.treffer.forEach(function (t, i) {
        flaeche(y, 48, i === 0 ? 0xeef4f1 : 0xffffff);
        text(R, y + 6, B - 2 * R - 50, 20, t.name, 14, true, 0x1d3b36);
        text(R, y + 26, B - 2 * R - 50, 16, t.nummer + (t.art ? ' · ' + t.art : ''), 12, false, 0x5c6e69);
        knopf(B - R - 40, y + 9, 40, 30, 'Anrufen', 'phone', function () { telTun(['waehlen'], t.nummer); });
        y += 48;
      });
      var satz = tel.antwort ? (tel.antwort.text || '') : 'Suche …';
      if (satz) { text(R, y + 6, B - 2 * R, 18, satz, 12, false, 0x5c6e69); y += 32; }
      if ((tel.text.match(/[A-Za-zÀ-ÿ]/g) || []).length >= 2) {
        var gesucht = tel.text;
        knopf(R - 4, y + 2, 180, 30, 'In Praxisherz suchen', '', function () { telTun(['suchen'], gesucht); });
        y += 38;
      }
    } else if (!tel.stand || tel.stand.an) {
      text(R, y, B - 2 * R, 18, 'Letzte Anrufer', 12, true, 0x5c6e69);
      y += 24;
      var liste = tel.stand ? (tel.stand.anrufer || []) : [];
      if (!liste.length) { text(R, y, B - 2 * R, 18, tel.stand ? 'Heute hat noch niemand angerufen.' : 'Lädt …', 12, false, 0x5c6e69); y += 30; }
      var unten = 38 + 40 + (tel.details ? 24 * (ansicht.Zeilen || []).length + 62 : 0);   // „Alle anzeigen“, Fuß, Details
      var teil = telAusschnitt(liste, tel.alle && !tel.details ? 10 : 3, tel.ab, tel.namen, tel.name, tel.platz - y - unten);
      liste.slice(teil.ab, teil.bis).forEach(function (a) {
        var patienten = a.patienten || [];
        // Patient dazu: zwei beschriftete Knöpfe in einer Zeile unter dem Namen
        function oeffner(p, nr, x) {
          if (p.t2med) { knopf(x, y, 146, 30, T2MED, '', function () { telTun(['akte', a.id, String(nr), p.pruef || '']); }); x += 148; }
          if (p.praxisherz) knopf(x, y, 170, 30, PRAXISHERZ, '', function () { telTun(['praxisherz', a.id, String(nr), p.pruef || '']); });
          y += 38;
        }
        flaeche(y, 1, 0xe5ebe8);
        text(R, y + 7, B - 2 * R - 96, 20, a.name, 14, true, 0x1d3b36);
        text(R, y + 28, B - 2 * R - 96, 16, a.zeit + ' · ' + a.text, 12, false, a.ton === 'rot' ? 0x993d2b : 0x5c6e69);
        if (a.waehlen) knopf(B - R - 40, y + 11, 40, 30, 'Zurückrufen', 'phone', function () { telTun(['zurueck', a.id]); });
        y += patienten.length ? 48 : 52;
        if (patienten.length === 1) {
          if (patienten[0].name !== a.name) {   // z. B. Pflegeheim und Bewohnerin mit derselben Nummer: wessen Akte?
            text(R, y - 2, B - 2 * R, 18, 'Patient: ' + patienten[0].name, 13, false, 0x1d3b36);
            y += 22;
          }
          oeffner(patienten[0], 0, R - 4);
        }
        else if (patienten.length > 1) {   // mehrere Patienten mit dieser Nummer: erst den Namen wählen
          var auf = tel.namen === a.id;
          knopf(R - 4, y, 190, 30, patienten.length + ' Patienten – wählen  ' + (auf ? '▴' : '▾'), '', function () { tel.namen = auf ? '' : a.id; tel.name = -1; telZeichnen(); });
          y += 38;
          if (auf) patienten.forEach(function (p, nr) {
            var an = tel.name === nr;
            knopf(R, y, B - 2 * R, 30, (an ? '✓ ' : '') + p.name, '', function () { tel.name = an ? -1 : nr; telZeichnen(); })
              .cell.lineBreakMode = 5;   // in der Mitte kürzen: hinten steht das Geburtsdatum
            y += 34;
            if (an) oeffner(p, nr, R + 4);
          });
        }
      });
      if (liste.length > 3 || teil.bis - teil.ab < liste.length) {
        var zu = function (alle, ab) { return function () { tel.alle = alle; tel.ab = Math.max(0, ab); tel.namen = ''; tel.name = -1; telZeichnen(); }; };
        knopf(R - 4, y + 2, tel.alle ? 110 : 180, 30, tel.alle ? 'Weniger  ▴' : 'Alle ' + liste.length + ' anzeigen  ▾', '', zu(!tel.alle, 0));
        if (tel.alle && teil.ab > 0) knopf(B - R - 208, y + 2, 104, 30, '‹  Neuere', '', zu(true, teil.ab - (teil.bis - teil.ab)));
        if (tel.alle && teil.bis < liste.length) knopf(B - R - 102, y + 2, 104, 30, 'Ältere  ›', '', zu(true, teil.bis));
        y += 38;
      }
    }
  }
  flaeche(y, 1, 0xe5ebe8);
  text(R, y + 11, B - 2 * R - 96, 18, tel.meldung || (tel.stand && tel.stand.fuss) || ansicht.Unter || '', 12, false, 0x5c6e69);
  knopf(B - R - 90, y + 5, 94, 28, tel.details ? '▴ Details' : '▾ Details', '', function () { tel.details = !tel.details; telZeichnen(); });
  y += 40;
  if (tel.details || !mitFeld) {
    (ansicht.Zeilen || []).forEach(function (z) {
      text(R, y, 14, 18, '●', 13, false, PUNKTE[z.Farbe] || 0x9aa5a2);
      text(R + 18, y, 130, 18, z.Titel, 13, false, 0x1d3b36);
      text(R + 150, y, B - 2 * R - 150, 18, z.Wert, 12, false, 0x5c6e69, 1).toolTip = $(String(z.Wert || ''));
      y += 24;
    });
    if (ansicht.Fuss) { text(R, y, B - 2 * R, 16, ansicht.Fuss, 12, false, 0x5c6e69); y += 22; }
    knopf(R - 4, y, 140, 30, 'Praxisherz öffnen', '', function () { telSchliessen(); lauf(['--oeffnen']); });
    knopf(R + 138, y, 112, 30, 'Drucker prüfen', '', function () { telSchliessen(); druckerPruefen(); });
    knopf(R + 252, y, 90, 30, 'Protokoll', '', function () { telSchliessen(); protokollOeffnen(); });
    y += 40;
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
    'telTick:': { types: ['void', ['id']], implementation: function () { telTick(); try { anrufTippen(); } catch (e) {} } },
    'telOeffnen:': { types: ['void', ['id']], implementation: function () { try { telOeffnen(); } catch (e) {} } },
    'telGesperrt:': { types: ['void', ['id']], implementation: function () { try { telSchliessen(); } catch (e) {} } },
    'telEnter:': { types: ['void', ['id']], implementation: function () { try { telEnter(); } catch (e) {} } },
    'telKlick:': {
      types: ['void', ['id']],
      implementation: function (sender) { try { var f = tel.aktionen[parseInt(sender.tag, 10) || 0]; if (f) f(); } catch (e) {} }
    },
    'tick:': { types: ['void', ['id']], implementation: function () { aktualisieren(); } },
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
          var seit = schutz.seit;
          var name = (ObjC.unwrap(t.name.stringValue) || '').replace(/[\r\n]/g, ' ');
          var passwort = (ObjC.unwrap(t.passwort.stringValue) || '').replace(/[\r\n]/g, ' ');
          t.passwort.stringValue = $('');
          schutzMeldung('Wird geprüft …');
          var r = laufMit(['--schutz-anmelden'], name + '\n' + passwort + '\n');
          if (r.ende === 0) { schutz.weg = seit; schutzSchliessen(); }   // der Agent nimmt den Sichtschutz gleich weg
          else { schutzMeldung(r.text || 'Anmeldung nicht möglich.'); schutz.fenster[0].makeFirstResponder(t.passwort); }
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
  if (ansicht.Neustart) { app.terminate(null); return; } // Agent hat sich aktualisiert: das neue Programm startet das Symbol neu
  telStandard();
  var farbe = ansicht.Farbe || 0;
  item.button.title = $('♥' + (farbe === 0 ? '' : ' ' + PUNKT[farbe]));
  item.button.toolTip = $(ansicht.Tooltip || 'Praxisherz');
  menu.removeAllItems;
  // Nur, was nicht stimmt, steht einzeln da; alles andere unter „Details“ (Entwurf A)
  var kurz = ansicht.Kurz || { Text: ansicht.Kopf || '', Zeilen: [] };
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
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(5, ziel, 'tick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(0.5, ziel, 'schutzTick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(1, ziel, 'anrufTick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(0.2, ziel, 'telTick:', null, true);
try {   // Bildschirm gesperrt: Fenster schließen
  $.NSDistributedNotificationCenter.defaultCenter.addObserverSelectorNameObject(ziel, 'telGesperrt:', $('com.apple.screenIsLocked'), null);
} catch (e) { /* dann schließt es, sobald es nicht mehr vorn ist */ }
app.run;
