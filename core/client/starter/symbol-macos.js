// Praxisherz-Symbol in der Menüleiste (macOS), gestartet von „praxisherz-starter --tray“ über osascript (JavaScript for
// Automation, ohne Zusatzprogramme). Inhalt und Logik kommen vom Starterprogramm („--ansicht“ liefert dieselben Zeilen wie
// das Statusfenster unter Windows); hier wird nur das Menü gezeichnet und es werden die Knöpfe weitergereicht.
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

ObjC.registerSubclass({
  name: 'PraxisherzSymbol',
  methods: {
    'tick:': { types: ['void', ['id']], implementation: function () { aktualisieren(); } },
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

function aktualisieren() {
  try {
    ansicht = JSON.parse(lauf(['--ansicht']) || '{}');
  } catch (e) {
    ansicht = { Farbe: 2, Kopf: 'Zustand nicht lesbar', Zeilen: [] };
  }
  if (ansicht.Neustart) { app.terminate(null); return; } // Agent hat sich aktualisiert: launchd startet das Symbol neu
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
$.NSTimer.scheduledTimerWithTimeIntervalTargetSelectorUserInfoRepeats(5, ziel, 'tick:', null, true);
app.run;
