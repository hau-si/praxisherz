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

// ---- Fenster „Anruf“: Akte des Anrufers öffnen (anruf.go) ----
// Klingelt das Telefon dieses Arbeitsplatzes und kennt Praxisherz die Nummer, legt der Agent anruf.json ab (nur Anzeigetexte).
// Das Fenster erscheint rechts unten, nimmt der laufenden Arbeit nicht den Fokus und verschwindet, wenn der Anruf endet.
var ANRUF_DATEI = '/Library/Application Support/Praxisherz/anruf.json';
var anruf = { fenster: null, kennung: '', weg: '' };

function anrufLesen() {
  try {
    var data = $.NSData.dataWithContentsOfFile($(ANRUF_DATEI));
    if (!data || data.isNil()) return null;
    var d = JSON.parse(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(data, $.NSUTF8StringEncoding)) || '{}');
    if (!d || !/^[0-9a-f]{16}$/.test(d.kennung || '') || !Array.isArray(d.patienten) || d.patienten.length < 1 || d.patienten.length > 3) return null;
    for (var i = 0; i < d.patienten.length; i++) if (typeof d.patienten[i] !== 'string' || !d.patienten[i] || d.patienten[i].length > 120) return null;
    return { kennung: d.kennung, titel: String(d.titel || 'Anruf').slice(0, 120), patienten: d.patienten };
  } catch (e) { return null; }
}

function anrufSchliessen() {
  if (anruf.fenster) { try { anruf.fenster.orderOut(null); anruf.fenster.close; } catch (e) {} }
  anruf.fenster = null; anruf.kennung = '';
}

function anrufOeffnen(a) {
  anruf.kennung = a.kennung;
  var breite = 420, zeile = 36, hoehe = 54 + a.patienten.length * zeile + 44;
  var frei = $.NSScreen.mainScreen.visibleFrame;
  var ort = $.NSMakeRect(frei.origin.x + frei.size.width - breite - 24, frei.origin.y + 24, breite, hoehe);
  var f = $.NSPanel.alloc.initWithContentRectStyleMaskBackingDefer(ort, 1 | 128, 2, false);   // Titelzeile, nimmt den Fokus nicht
  f.releasedWhenClosed = false;
  f.title = $('Anruf – Praxisherz');
  f.level = 3;                 // schwebt über den Fenstern
  f.hidesOnDeactivate = false;
  var inhalt = f.contentView;
  var kopf = $.NSTextField.labelWithString($(a.titel));
  kopf.font = $.NSFont.boldSystemFontOfSize(14);
  kopf.setFrame($.NSMakeRect(16, hoehe - 34, breite - 32, 20));
  inhalt.addSubview(kopf);
  a.patienten.forEach(function (text, nr) {
    var y = hoehe - 34 - (nr + 1) * zeile;
    var name = $.NSTextField.labelWithString($(text));
    name.setFrame($.NSMakeRect(16, y, breite - 32 - 130, 20));
    inhalt.addSubview(name);
    var knopf = $.NSButton.buttonWithTitleTargetAction($('Akte öffnen'), ziel, 'anrufAkte:');
    knopf.tag = nr;
    knopf.setFrame($.NSMakeRect(breite - 16 - 120, y - 4, 120, 28));
    inhalt.addSubview(knopf);
  });
  var zu = $.NSButton.buttonWithTitleTargetAction($('Schließen'), ziel, 'anrufZu:');
  zu.setFrame($.NSMakeRect(breite - 16 - 120, 10, 120, 28));
  inhalt.addSubview(zu);
  f.orderFrontRegardless;
  anruf.fenster = f;
}

function anrufTick() {
  try {
    var a = anrufLesen();
    if (!a) { anruf.weg = ''; if (anruf.fenster) anrufSchliessen(); return; }
    if (a.kennung !== anruf.kennung && a.kennung !== anruf.weg) { anrufSchliessen(); anrufOeffnen(a); }
  } catch (e) { /* das Fenster darf das Symbol nicht beenden */ }
}

ObjC.registerSubclass({
  name: 'PraxisherzSymbol',
  methods: {
    'tick:': { types: ['void', ['id']], implementation: function () { aktualisieren(); } },
    'anrufTick:': { types: ['void', ['id']], implementation: function () { anrufTick(); } },
    'anrufZu:': { types: ['void', ['id']], implementation: function () { try { anruf.weg = anruf.kennung; anrufSchliessen(); } catch (e) {} } },
    'anrufAkte:': {
      types: ['void', ['id']],
      implementation: function (sender) {
        try {
          var nr = parseInt(sender.tag, 10) || 0;
          lauf(['--anruf-wahl', anruf.kennung, String(nr)]);
          anruf.weg = anruf.kennung; anrufSchliessen();
        } catch (e) {}
      }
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
    'oeffnen:': { types: ['void', ['id']], implementation: function () { lauf(['--oeffnen']); } },
    'pruefen:': {
      types: ['void', ['id']],
      implementation: function () {
        var t = lauf(['--anstoss', 'drucker-pruefen']).trim();
        if (t) hinweis('Drucker prüfen', t);
      }
    },
    'protokoll:': {
      types: ['void', ['id']],
      implementation: function () {
        var t = lauf(['--protokoll']).trim();
        if (t) hinweis('Protokoll', t);
      }
    },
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

function eintrag(titel, aktion) {
  var m = $.NSMenuItem.alloc.initWithTitleActionKeyEquivalent($(titel), aktion || null, $(''));
  if (aktion) {
    m.target = ziel;
  } else {
    m.enabled = false;
  }
  menu.addItem(m);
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
  if (ansicht.Neustart) { app.terminate(null); return; } // Agent hat sich aktualisiert: launchd startet das Symbol neu
  telStandard();
  var farbe = ansicht.Farbe || 0;
  item.button.title = $('♥' + (farbe === 0 ? '' : ' ' + PUNKT[farbe]));
  item.button.toolTip = $(ansicht.Tooltip || 'Praxisherz');
  menu.removeAllItems;
  eintrag('Praxisherz – ' + (ansicht.Kopf || ''));
  if (ansicht.Unter) eintrag(ansicht.Unter);
  menu.addItem($.NSMenuItem.separatorItem);
  (ansicht.Zeilen || []).forEach(function (z) { eintrag(PUNKT[z.Farbe] + ' ' + z.Titel + ': ' + z.Wert); });
  menu.addItem($.NSMenuItem.separatorItem);
  eintrag('Praxisherz öffnen', 'oeffnen:');
  eintrag('Drucker prüfen', 'pruefen:');
  if ((ansicht.Entfernen || []).length) eintrag('Alte Drucker entfernen …', 'entfernen:');
  eintrag('Protokoll', 'protokoll:');
  if (ansicht.Fuss) {
    menu.addItem($.NSMenuItem.separatorItem);
    eintrag(ansicht.Fuss);
  }
}

aktualisieren();
schutzTick();
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(5, ziel, 'tick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(0.5, ziel, 'schutzTick:', null, true);
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(1, ziel, 'anrufTick:', null, true);
app.run;
