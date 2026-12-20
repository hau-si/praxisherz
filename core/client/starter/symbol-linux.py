# Praxisherz: Symbol in der Leiste, Sichtschutz und Fenster „Anruf“ unter Linux, gestartet von „praxisherz-starter --tray“ (tray_linux.go).
# Inhalt und Logik kommen vom Starterprogramm („--ansicht“, „--schutz“, schutz_skript.go); hier wird nur gezeichnet und es werden die
# Knöpfe weitergereicht. Das Passwort des zweiten Wegs geht über die Standardeingabe an das Starterprogramm, nie in eine Datei.
# Braucht GTK 3 für Python (python3-gi, gir1.2-gtk-3.0); für das Symbol AppIndicator (gir1.2-ayatanaappindicator3-0.1), sonst das
# ältere Statussymbol von GTK. Ohne beides gibt es kein Symbol, der Sichtschutz läuft trotzdem.
import json
import os
import subprocess
import sys
import tempfile
import threading

import gi
gi.require_version('Gtk', '3.0')
gi.require_version('Gdk', '3.0')
from gi.repository import Gdk, GLib, Gtk  # noqa: E402

PROG = os.environ.get('PRAXISHERZ_PROGRAMM', '')
DATEN = os.environ.get('PRAXISHERZ_DATEN', '/var/lib/praxisherz-agent')
FARBEN = ['#2e9a6b', '#d99a00', '#c0392b', '#8a9b96', '#2d6aa8']   # wie das Statusfenster: gut, Hinweis, Fehler, unbekannt, arbeitet
PUNKT = ['●', '●', '●', '○', '●']
ENDE_NEUSTART = 3


def lauf(args, eingabe=None, frist=30):
    """Starterprogramm aufrufen; liefert (Ende, Ausgabe)."""
    try:
        r = subprocess.run([PROG] + args, input=eingabe, capture_output=True, text=True, timeout=frist)
        return r.returncode, r.stdout.strip()
    except (OSError, subprocess.SubprocessError):
        return 1, ''


def im_hintergrund(args, fertig, eingabe=None):
    """Aufruf, der den Server fragt: nicht in der Zeichenschleife warten."""
    def arbeit():
        code, text = lauf(args, eingabe)
        GLib.idle_add(fertig, code, text)
    threading.Thread(target=arbeit, daemon=True).start()


def hinweis(titel, text, eltern=None, frage=False):
    d = Gtk.MessageDialog(transient_for=eltern, modal=True, message_type=Gtk.MessageType.QUESTION if frage else Gtk.MessageType.INFO,
                          buttons=Gtk.ButtonsType.OK_CANCEL if frage else Gtk.ButtonsType.OK, text=titel)
    d.format_secondary_text(text)
    d.set_keep_above(True)
    antwort = d.run()
    d.destroy()
    return antwort == Gtk.ResponseType.OK


# ---- Symbol in der Leiste ---------------------------------------------------------------------------------------------------------
class Symbol:
    def __init__(self):
        self.ansicht = {}
        self.neustart = False
        self.ordner = tempfile.mkdtemp(prefix='praxisherz-symbol-')
        self.bilder = []
        for i, farbe in enumerate(FARBEN):
            pfad = os.path.join(self.ordner, 'praxisherz-%d.svg' % i)
            with open(pfad, 'w', encoding='utf-8') as f:
                f.write('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="#12695d"/>'
                        '<path d="M32 52C15 40 11 31 11 24c0-6 5-11 11-11 4 0 8 2 10 6 2-4 6-6 10-6 6 0 11 5 11 11 0 7-4 16-21 28z" fill="#ffffff"/>'
                        '<circle cx="50" cy="50" r="12" fill="%s" stroke="#ffffff" stroke-width="3"/></svg>' % farbe)
            self.bilder.append(pfad)
        self.menue = Gtk.Menu()
        self.leiste = None
        self.alt = None
        for name in ('AyatanaAppIndicator3', 'AppIndicator3'):
            try:
                gi.require_version(name, '0.1')
                modul = getattr(__import__('gi.repository', fromlist=[name]), name)
                self.leiste = modul.Indicator.new('praxisherz', self.bilder[0], modul.IndicatorCategory.APPLICATION_STATUS)
                self.leiste.set_status(modul.IndicatorStatus.ACTIVE)
                self.leiste.set_menu(self.menue)
                break
            except (ValueError, ImportError, AttributeError):
                self.leiste = None
        if self.leiste is None:
            try:
                self.alt = Gtk.StatusIcon.new_from_file(self.bilder[0])
                self.alt.connect('popup-menu', lambda s, knopf, zeit: self.menue.popup(None, None, None, None, knopf, zeit))
                self.alt.connect('activate', lambda s: self.menue.popup(None, None, None, None, 0, Gtk.get_current_event_time()))
            except Exception:
                self.alt = None

    def eintrag(self, titel, aktion=None):
        m = Gtk.MenuItem(label=titel)
        if aktion:
            m.connect('activate', lambda _m: aktion())
        else:
            m.set_sensitive(False)
        self.menue.append(m)

    def aktualisieren(self):
        code, text = lauf(['--ansicht'], frist=15)
        try:
            self.ansicht = json.loads(text or '{}')
        except ValueError:
            self.ansicht = {'Farbe': 2, 'Kopf': 'Zustand nicht lesbar', 'Zeilen': []}
        a = self.ansicht
        if a.get('Neustart'):   # Agent hat sich aktualisiert: das Programm startet das Symbol neu (Ende mit 3 nach der Schleife)
            self.neustart = True
            if Gtk.main_level() > 0:
                Gtk.main_quit()
            return False
        farbe = a.get('Farbe') or 0
        farbe = farbe if 0 <= farbe < len(FARBEN) else 2
        if self.leiste is not None:
            self.leiste.set_icon_full(self.bilder[farbe], a.get('Tooltip') or 'Praxisherz')
        elif self.alt is not None:
            self.alt.set_from_file(self.bilder[farbe])
            self.alt.set_tooltip_text(a.get('Tooltip') or 'Praxisherz')
        for kind in self.menue.get_children():
            self.menue.remove(kind)
        self.eintrag('Praxisherz – ' + (a.get('Kopf') or ''))
        if a.get('Unter'):
            self.eintrag(a['Unter'])
        self.menue.append(Gtk.SeparatorMenuItem())
        for z in a.get('Zeilen') or []:
            f = z.get('Farbe') or 0
            self.eintrag('%s %s: %s' % (PUNKT[f if 0 <= f < len(PUNKT) else 3], z.get('Titel', ''), z.get('Wert', '')))
        self.menue.append(Gtk.SeparatorMenuItem())
        self.eintrag('Praxisherz öffnen', lambda: lauf(['--oeffnen']))
        self.eintrag('Drucker prüfen', self.pruefen)
        if a.get('Entfernen'):
            self.eintrag('Alte Drucker entfernen …', self.entfernen)
        self.eintrag('Protokoll', self.protokoll)
        if a.get('Fuss'):
            self.menue.append(Gtk.SeparatorMenuItem())
            self.eintrag(a['Fuss'])
        self.menue.show_all()
        return True

    def pruefen(self):
        _, text = lauf(['--anstoss', 'drucker-pruefen'])
        if text:
            hinweis('Drucker prüfen', text)

    def protokoll(self):
        _, text = lauf(['--protokoll'])
        if text:
            hinweis('Protokoll', text)

    def entfernen(self):
        namen = [str(n) for n in (self.ansicht.get('Entfernen') or [])]
        if not namen:
            return
        if hinweis('Alte Drucker entfernen', 'Diese Drucker stammen von Praxisherz, sind aber alt (frühere Adresse) oder doppelt:\n\n• ' + '\n• '.join(namen)
                   + '\n\nSie werden nicht mehr gebraucht. Jetzt von diesem PC entfernen?\n\nDie aktuellen Drucker von Praxisherz bleiben unverändert.', frage=True):
            _, text = lauf(['--anstoss', 'drucker-entfernen'] + namen)
            if text:
                hinweis('Alte Drucker entfernen', text)


# ---- Sichtschutz -------------------------------------------------------------------------------------------------------------------
STIL = b"""
.ph-schutz { background-color: #000000; color: #ffffff; }
.ph-schutz.ph-c { background-color: #12695d; }
.ph-schutz label { color: #ffffff; }
.ph-uhr { font-size: 96px; font-weight: 300; }
.ph-datum { font-size: 24px; }
.ph-kopf { font-size: 28px; font-weight: 600; margin-top: 28px; }
.ph-zeile { font-size: 20px; }
.ph-meldung { font-size: 16px; color: #fff0ca; }
.ph-schutz button { font-size: 16px; padding: 8px 18px; background-image: none; background-color: rgba(255, 255, 255, 0.14);
  border: 1px solid rgba(255, 255, 255, 0.55); border-radius: 10px; box-shadow: none; text-shadow: none; }
.ph-schutz button:hover, .ph-schutz button:focus { background-color: rgba(255, 255, 255, 0.28); }
.ph-schutz entry { font-size: 16px; min-width: 280px; padding: 8px 10px; border-radius: 10px; }
"""


class Schutz:
    def __init__(self):
        self.fenster = []
        self.seit = 0          # Sichtschutz, der gerade gezeigt wird
        self.weg = 0           # nach der Anmeldung mit Passwort: nicht wieder zeigen, bis der Agent ihn wegnimmt
        self.erledigt = set()  # pause, geht: schon gemerkt
        self.wartet = False
        self.runde = 0
        anbieter = Gtk.CssProvider()
        anbieter.load_from_data(STIL)
        Gtk.StyleContext.add_provider_for_screen(Gdk.Screen.get_default(), anbieter, Gtk.STYLE_PROVIDER_PRIORITY_APPLICATION)

    def datei(self):
        """sichtschutz.json selbst lesen (für alle lesbar): nur „liegt er?“ – Texte kommen vom Starterprogramm."""
        try:
            with open(os.path.join(DATEN, 'sichtschutz.json'), encoding='utf-8') as f:
                d = json.load(f)
            return int(d.get('seit') or 1) if d.get('an') is True else 0
        except (OSError, ValueError, TypeError, AttributeError):
            return 0

    def tick(self):
        seit = self.datei()
        if not seit:
            self.weg = 0
            self.schliessen()
        elif seit != self.weg:
            self.runde += 1
            if seit != self.seit:
                self.schliessen()
                self.oeffnen(seit)
            elif self.runde % 10 == 0:   # Uhrzeit alle 5 Sekunden
                self.texte()
        return True

    def ansicht(self):
        _, text = lauf(['--schutz'], frist=10)
        try:
            a = json.loads(text or '{}')
        except ValueError:
            a = {}
        return a if isinstance(a, dict) else {}

    def schliessen(self):
        for f in self.fenster:
            f.destroy()
        self.fenster, self.seit, self.wartet = [], 0, False
        self.erledigt = set()

    def oeffnen(self, seit):
        a = self.ansicht()
        if not a.get('An'):
            return
        self.seit = seit
        self.a = a
        anzeige = Gdk.Display.get_default()
        zahl = max(1, anzeige.get_n_monitors())
        haupt = 0
        for i in range(zahl):
            if anzeige.get_monitor(i) and anzeige.get_monitor(i).is_primary():
                haupt = i
        for i in range(zahl):
            f = Gtk.Window(type=Gtk.WindowType.TOPLEVEL)
            f.set_title('Praxisherz')
            f.set_decorated(False)
            f.set_skip_taskbar_hint(True)
            f.set_skip_pager_hint(True)
            f.set_keep_above(True)
            f.stick()
            f.get_style_context().add_class('ph-schutz')
            if a.get('Aussehen') == 'c':
                f.get_style_context().add_class('ph-c')
            f.connect('delete-event', lambda *_: True)   # Schließen (Alt + F4) nimmt den Sichtschutz nicht weg
            monitor = anzeige.get_monitor(i)
            if monitor:
                g = monitor.get_geometry()
                f.move(g.x, g.y)
                f.set_default_size(g.width, g.height)
            if i == haupt:
                f.add(self.inhalt(a))
            f.show_all()
            f.fullscreen_on_monitor(Gdk.Screen.get_default(), i)
            self.fenster.append(f)
        self.anmeldefeld.hide()
        self.fenster[haupt].present()

    def marke(self, text, klasse):
        m = Gtk.Label(label=text)
        m.get_style_context().add_class(klasse)
        m.set_line_wrap(True)
        m.set_justify(Gtk.Justification.CENTER)
        return m

    def inhalt(self, a):
        kasten = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=10)
        kasten.set_halign(Gtk.Align.CENTER)
        kasten.set_valign(Gtk.Align.CENTER)
        self.uhr, self.datum = self.marke(a.get('Uhr', ''), 'ph-uhr'), self.marke(a.get('Datum', ''), 'ph-datum')
        self.kopf, self.zeile = self.marke(a.get('Kopf', ''), 'ph-kopf'), self.marke(a.get('Zeile', ''), 'ph-zeile')
        self.meldung = self.marke('', 'ph-meldung')
        for m in (self.uhr, self.datum, self.kopf, self.zeile, self.meldung):
            kasten.pack_start(m, False, False, 0)
        self.knoepfe = Gtk.Box(orientation=Gtk.Orientation.HORIZONTAL, spacing=10)
        self.knoepfe.set_halign(Gtk.Align.CENTER)
        kasten.pack_start(self.knoepfe, False, False, 12)
        self.knopfliste = {}
        self.knopf('anmelden', 'Ohne Karte anmelden', self.anmelden_zeigen, a.get('Anmelden'))
        self.knopf('pause', 'Pause beginnen', lambda: self.stempeln('pause'), a.get('Stempel'))
        self.knopf('geht', 'Ausstempeln', lambda: self.stempeln('geht'), a.get('Stempel'))
        self.knopf('abmelden', 'Abmelden', lambda: self.sitzung('abmelden', 'Von diesem PC abmelden?'), a.get('Knoepfe'))
        self.knopf('aus', 'Herunterfahren', lambda: self.sitzung('aus', 'Diesen PC herunterfahren?'), a.get('Knoepfe'))
        self.anmeldefeld = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=8)
        self.anmeldefeld.set_halign(Gtk.Align.CENTER)
        self.name = Gtk.Entry()
        self.name.set_placeholder_text('Anmeldename')
        self.name.set_max_length(60)
        self.passwort = Gtk.Entry()
        self.passwort.set_placeholder_text('Passwort')
        self.passwort.set_visibility(False)
        self.passwort.set_max_length(200)
        self.passwort.set_input_purpose(Gtk.InputPurpose.PASSWORD)
        self.name.connect('activate', lambda _e: self.passwort.grab_focus())
        self.passwort.connect('activate', lambda _e: self.anmelden())
        self.los = Gtk.Button(label='Anmelden')
        self.los.connect('clicked', lambda _b: self.anmelden())
        for w in (self.name, self.passwort, self.los):
            self.anmeldefeld.pack_start(w, False, False, 0)
        kasten.pack_start(self.anmeldefeld, False, False, 0)
        return kasten

    def knopf(self, kennung, titel, aktion, zeigen):
        if not zeigen:
            return
        k = Gtk.Button(label=titel)
        k.connect('clicked', lambda _b: aktion())
        self.knoepfe.pack_start(k, False, False, 0)
        self.knopfliste[kennung] = k

    def texte(self):
        a = self.ansicht()
        if not a.get('An') or not self.fenster:
            return
        self.uhr.set_text(a.get('Uhr', ''))
        self.datum.set_text(a.get('Datum', ''))

    def anmelden_zeigen(self):
        self.anmeldefeld.show_all()
        self.name.grab_focus()

    def anmelden(self):
        if self.wartet:
            return
        self.wartet = True
        self.meldung.set_text('Wird geprüft …')
        self.los.set_sensitive(False)
        seit = self.seit
        eingabe = self.name.get_text().replace('\n', ' ') + '\n' + self.passwort.get_text().replace('\n', ' ') + '\n'
        self.passwort.set_text('')

        def fertig(code, text):
            if seit != self.seit or not self.fenster:
                return False
            self.wartet = False
            self.los.set_sensitive(True)
            if code == 0:
                self.weg = seit   # der Agent nimmt den Sichtschutz gleich weg; bis dahin nicht wieder zeigen
                self.schliessen()
            else:
                self.meldung.set_text(text or 'Anmeldung nicht möglich.')
                self.passwort.grab_focus()
            return False
        im_hintergrund(['--schutz-anmelden'], fertig, eingabe)

    def stempeln(self, art):
        if self.wartet:
            return
        self.wartet = True
        seit = self.seit

        def fertig(code, text):
            if seit != self.seit or not self.fenster:
                return False
            self.wartet = False
            self.meldung.set_text(text)
            if code == 0:
                for kennung in (('pause', 'geht') if art == 'geht' else ('pause',)):
                    if kennung in self.knopfliste:
                        self.knopfliste[kennung].hide()
            return False
        im_hintergrund(['--schutz-stempel', art], fertig)

    def sitzung(self, was, frage):
        eltern = self.fenster[0] if self.fenster else None
        if hinweis(frage, 'Nicht gespeicherte Arbeit kann verloren gehen.', eltern, frage=True):
            code, text = lauf(['--schutz-knopf', was])
            if code != 0 and self.fenster:
                self.meldung.set_text(text or 'Nicht möglich.')


# ---- Fenster „Anruf“: Akte des Anrufers öffnen ------------------------------------------------------------------------------------
class Anruf:
    """Klingelt das Telefon dieses Arbeitsplatzes und kennt Praxisherz die Nummer, legt der Agent anruf.json ab (nur Anzeigetexte).
    Das Fenster erscheint rechts unten, nimmt der laufenden Arbeit nicht den Fokus und verschwindet, wenn der Anruf endet."""

    def __init__(self):
        self.fenster = None
        self.kennung = ''   # gerade angezeigt
        self.weg = ''       # geschlossen oder Akte gewählt: dieser Anruf erscheint nicht wieder

    def lesen(self):
        try:
            with open(os.path.join(DATEN, 'anruf.json'), encoding='utf-8') as f:
                d = json.loads(f.read(16384))
            kennung, patienten = d.get('kennung'), d.get('patienten')
            if (isinstance(kennung, str) and len(kennung) == 16 and all(c in '0123456789abcdef' for c in kennung) and isinstance(patienten, list)
                    and 1 <= len(patienten) <= 3 and all(isinstance(p, str) and 0 < len(p) <= 120 for p in patienten)):
                return kennung, str(d.get('titel') or 'Anruf')[:120], patienten
        except (OSError, ValueError, TypeError, AttributeError):
            pass
        return '', '', []

    def schliessen(self):
        if self.fenster is not None:
            self.fenster.destroy()
        self.fenster, self.kennung = None, ''

    def tick(self):
        kennung, titel, patienten = self.lesen()
        if not kennung:
            self.weg = ''
            self.schliessen()
        elif kennung != self.kennung and kennung != self.weg:
            self.schliessen()
            self.oeffnen(kennung, titel, patienten)
        return True

    def zu(self):
        self.weg = self.kennung
        self.schliessen()

    def wahl(self, nr):
        lauf(['--anruf-wahl', self.kennung, str(nr)])
        self.zu()

    def oeffnen(self, kennung, titel, patienten):
        self.kennung = kennung
        f = Gtk.Window(type=Gtk.WindowType.TOPLEVEL)
        f.set_title('Anruf – Praxisherz')
        f.set_keep_above(True)
        f.set_accept_focus(False)
        f.set_focus_on_map(False)
        f.set_skip_taskbar_hint(True)
        f.set_resizable(False)
        f.set_border_width(14)
        f.connect('delete-event', lambda *_: self.zu() or True)
        kasten = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=10)
        kopf = Gtk.Label()
        kopf.set_markup('<b>' + GLib.markup_escape_text(titel) + '</b>')
        kopf.set_xalign(0)
        kasten.pack_start(kopf, False, False, 0)
        for nr, text in enumerate(patienten):
            zeile = Gtk.Box(orientation=Gtk.Orientation.HORIZONTAL, spacing=12)
            name = Gtk.Label(label=text)
            name.set_xalign(0)
            zeile.pack_start(name, True, True, 0)
            knopf = Gtk.Button(label='Akte öffnen')
            knopf.connect('clicked', lambda _b, n=nr: self.wahl(n))
            zeile.pack_end(knopf, False, False, 0)
            kasten.pack_start(zeile, False, False, 0)
        f.add(kasten)
        f.show_all()
        # rechts unten auf dem Hauptbildschirm, über der Leiste
        anzeige = Gdk.Display.get_default()
        monitor = anzeige.get_primary_monitor() or anzeige.get_monitor(0)
        if monitor:
            g = monitor.get_workarea()
            breite, hoehe = f.get_size()
            f.move(g.x + g.width - breite - 24, g.y + g.height - hoehe - 48)
        self.fenster = f


def main():
    if not PROG:
        sys.exit('Aufruf nur über „praxisherz-starter --tray“.')
    symbol = Symbol()
    schutz = Schutz()
    anruf = Anruf()
    symbol.aktualisieren()
    if not symbol.neustart:
        schutz.tick()
        GLib.timeout_add_seconds(5, symbol.aktualisieren)
        GLib.timeout_add(500, schutz.tick)
        GLib.timeout_add(1000, anruf.tick)
        Gtk.main()
    if symbol.neustart:
        sys.exit(ENDE_NEUSTART)


main()
