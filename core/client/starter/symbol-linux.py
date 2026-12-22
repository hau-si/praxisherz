# Praxisherz: Symbol in der Leiste, Fenster „Praxisherz“ (wählen, letzte Anrufer), Sichtschutz und Fenster „Anruf“ unter Linux,
# gestartet von „praxisherz-starter --tray“ (tray_linux.go).
# Inhalt und Logik kommen vom Starterprogramm („--ansicht“, „--schutz“, schutz_skript.go); hier wird nur gezeichnet und es werden die
# Knöpfe weitergereicht. Das Passwort des zweiten Wegs geht über die Standardeingabe an das Starterprogramm, nie in eine Datei.
# Braucht GTK 3 für Python (python3-gi, gir1.2-gtk-3.0); für das Symbol AppIndicator (gir1.2-ayatanaappindicator3-0.1), sonst das
# ältere Statussymbol von GTK. Ohne beides gibt es kein Symbol, der Sichtschutz läuft trotzdem.
import json
import os
import re
import subprocess
import sys
import tempfile
import threading
import unicodedata

import gi
gi.require_version('Gtk', '3.0')
gi.require_version('Gdk', '3.0')
from gi.repository import Gdk, Gio, GLib, Gtk  # noqa: E402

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
        self.fenster = None    # Fenster „Praxisherz“ (Klasse Telefon)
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
                self.alt.connect('activate', lambda s: self.fenster_oeffnen() if self.fenster
                                 else self.menue.popup(None, None, None, None, 0, Gtk.get_current_event_time()))
            except Exception:
                self.alt = None

    def fenster_oeffnen(self):
        if self.fenster:
            self.fenster.umschalten()

    def telefon_oeffnen(self):
        def fertig(_code, text):
            if text.strip():
                hinweis('Telefon', text.strip())
        im_hintergrund(['--telefon-oeffnen'], fertig)

    def eintrag(self, titel, aktion=None, menue=None):
        m = Gtk.MenuItem(label=titel)
        if aktion:
            m.connect('activate', lambda _m: aktion())
        else:
            m.set_sensitive(False)
        (self.menue if menue is None else menue).append(m)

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
        # Nur, was nicht stimmt, steht einzeln da; alles andere unter „Details“ (Entwurf A)
        def zeile(z, menue=None):
            f = z.get('Farbe') or 0
            self.eintrag('%s %s: %s' % (PUNKT[f if 0 <= f < len(PUNKT) else 3], z.get('Titel', ''), z.get('Wert', '')), menue=menue)
        kurz = a.get('Kurz') or {'Text': a.get('Kopf') or '', 'Zeilen': []}
        self.eintrag('Praxisherz – ' + (kurz.get('Text') or ''))
        for z in kurz.get('Zeilen') or []:
            zeile(z)
        self.menue.append(Gtk.SeparatorMenuItem())
        if self.fenster is not None:
            self.eintrag('Letzte Anrufer und Wählen …' if a.get('Tel') else 'Zustand anzeigen', self.fenster_oeffnen)
        if a.get('Hoerer'):
            self.eintrag('Telefon öffnen', self.telefon_oeffnen)
        self.eintrag('Praxisherz öffnen', lambda: lauf(['--oeffnen']))
        self.eintrag('Drucker prüfen', self.pruefen)
        if a.get('Entfernen'):
            self.eintrag('Alte Drucker entfernen …', self.entfernen)
        self.eintrag('Protokoll', self.protokoll)
        details = Gtk.Menu()
        for t in (a.get('Unter'), a.get('Fuss')):
            if t:
                self.eintrag(t, menue=details)
        for z in a.get('Zeilen') or []:
            zeile(z, details)
        m = Gtk.MenuItem(label='Details')
        m.set_submenu(details)
        self.menue.append(m)
        if self.fenster is not None:
            self.fenster.zustand(a)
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


# ---- Fenster „Praxisherz“: wählen und letzte Anrufer (Entwurf A, fenster.go) -------------------------------------------------------
FENSTER_STIL = b"""
.ph-f { background-color: #ffffff; color: #1d3b36; border: 1px solid #c9d6d2; }
.ph-f label { color: #1d3b36; }
.ph-f .ph-titel { font-size: 15px; font-weight: 700; }
.ph-f .ph-gut { color: #12695d; font-size: 13px; } .ph-f .ph-gelb { color: #6b4d00; font-size: 13px; }
.ph-f .ph-rot { color: #993d2b; font-size: 13px; } .ph-f .ph-blau { color: #1f4f82; font-size: 13px; }
.ph-f .ph-kasten-gelb { background-color: #fff6dd; } .ph-f .ph-kasten-rot { background-color: #fbebe8; } .ph-f .ph-kasten-blau { background-color: #e6eefb; }
.ph-f entry { font-size: 15px; min-height: 40px; padding: 0 12px; border: 2px solid #12695d; border-radius: 10px; background-image: none; background-color: #ffffff;
  color: #1d3b36; box-shadow: none; }
.ph-f button { background-image: none; background-color: #ffffff; border: 1px solid #c9d6d2; box-shadow: none; text-shadow: none; color: #12695d; }
.ph-f button label { color: #12695d; font-size: 13px; }
.ph-f button:hover, .ph-f button:focus { background-color: #eef4f1; }
.ph-f button.ph-rund { border-radius: 999px; min-width: 32px; min-height: 32px; padding: 0; }
.ph-f button.ph-haupt { background-color: #12695d; border-color: #12695d; color: #ffffff; border-radius: 10px; min-width: 48px; }
.ph-f button.ph-haupt label { color: #ffffff; }
.ph-f button.ph-auf { border-radius: 8px; min-height: 30px; padding: 0 9px; }
.ph-f button.ph-patient { background-color: #eef4f1; border-color: transparent; border-radius: 8px; min-height: 34px; padding: 0 10px; }
.ph-f button.ph-gewaehlt label { font-weight: 700; }
.ph-f button.ph-flach { border-color: transparent; border-radius: 8px; padding: 6px 8px; }
.ph-f .ph-name { font-size: 14px; font-weight: 700; } .ph-f .ph-klein { font-size: 12px; color: #5c6e69; } .ph-f .ph-klein-rot { font-size: 12px; color: #993d2b; }
.ph-f .ph-ueber { font-size: 12px; font-weight: 700; color: #5c6e69; }
.ph-f .ph-platzhalter { font-size: 15px; color: #8a9b96; }
.ph-f .ph-zeile-an { background-color: #eef4f1; }
.ph-f separator { background-color: #e5ebe8; min-height: 1px; }
"""
T2MED, PRAXISHERZ = 'In T2med öffnen', 'In Praxisherz öffnen'   # gleich in fenster.go und symbol-macos.js
ART = ['gut', 'gelb', 'rot', 'gut', 'blau']


class Telefon:
    """Klick auf das Symbol bzw. „Letzte Anrufer und Wählen …“. Daten holt es erst beim Öffnen und danach alle 15 Sekunden; beim Schließen
    (Klick daneben, Esc, Bildschirmsperre, Sichtschutz) wird alles verworfen. Suchtexte gehen nur über die Standardeingabe ans Starterprogramm."""

    TAKT = 15

    def __init__(self, symbol):
        self.symbol = symbol
        self.fenster = None
        self.runde = 0        # Antworten einer früheren Runde (Fenster geschlossen) oder Suche zählen nicht mehr
        self.leeren()
        anbieter = Gtk.CssProvider()
        anbieter.load_from_data(FENSTER_STIL)
        Gtk.StyleContext.add_provider_for_screen(Gdk.Screen.get_default(), anbieter, Gtk.STYLE_PROVIDER_PRIORITY_APPLICATION)
        try:   # Bildschirmsperre (GNOME, KDE, XFCE melden ActiveChanged): Fenster schließen
            self.bus = Gio.bus_get_sync(Gio.BusType.SESSION, None)
            for name in ('org.gnome.ScreenSaver', 'org.freedesktop.ScreenSaver', 'org.xfce.ScreenSaver'):
                self.bus.signal_subscribe(None, name, 'ActiveChanged', None, None, Gio.DBusSignalFlags.NONE, self.gesperrt)
        except GLib.Error:
            self.bus = None

    def gesperrt(self, *args):
        if args and args[-1] is not None and args[-1].unpack()[:1] == (True,):
            self.schliessen()

    def leeren(self):
        self.stand, self.treffer, self.antwort, self.namen, self.wahl, self.suche = None, [], None, '', 0, 0
        self.name = -1         # gewählter Name am aufgeklappten Eintrag (self.namen)
        self.alle = False   # Liste der Anrufer aufgeklappt (sonst drei)

    def umschalten(self):
        if self.fenster is not None:
            self.schliessen()
        else:
            self.oeffnen()

    def schliessen(self, *_):
        self.runde += 1
        if self.fenster is not None:
            f, self.fenster = self.fenster, None
            f.destroy()
        self.leeren()
        return True

    def marke(self, text, klasse, umbruch=False):
        m = Gtk.Label(label=text)
        m.set_xalign(0)
        m.get_style_context().add_class(klasse)
        if umbruch:
            m.set_line_wrap(True)
            m.set_max_width_chars(44)
        else:
            m.set_ellipsize(3)   # am Ende kürzen
        return m

    def knopf(self, aktion, klasse, titel='', bild=''):
        k = Gtk.Button()
        if bild:
            k.set_image(Gtk.Image.new_from_icon_name(bild, Gtk.IconSize.BUTTON))
            k.set_always_show_image(True)
            k.set_tooltip_text(titel)
            k.get_accessible().set_name(titel)
        else:
            k.set_label(titel)
        k.get_style_context().add_class(klasse)
        k.set_valign(Gtk.Align.CENTER)
        k.connect('clicked', lambda _b: aktion())
        return k

    def oeffnen(self):
        self.leeren()
        self.runde += 1
        f = Gtk.Window(type=Gtk.WindowType.TOPLEVEL)
        f.set_title('Praxisherz')
        f.set_decorated(False)
        f.set_resizable(False)
        f.set_keep_above(True)
        f.set_skip_taskbar_hint(True)
        f.set_skip_pager_hint(True)
        f.get_style_context().add_class('ph-f')
        f.connect('delete-event', self.schliessen)
        f.connect('key-press-event', self.taste)
        f.connect('focus-out-event', lambda *_: GLib.timeout_add(200, self.fokus_weg, self.runde) and False)
        self.fenster = f
        aussen = Gtk.Box(orientation=Gtk.Orientation.VERTICAL)
        aussen.set_size_request(372, -1)
        self.kopf = Gtk.Box(orientation=Gtk.Orientation.VERTICAL)
        aussen.pack_start(self.kopf, False, False, 0)
        self.feld = None
        self.mit_feld = bool(self.symbol.ansicht.get('Tel'))
        if self.mit_feld:
            zeile = Gtk.Box(spacing=8)
            zeile.set_border_width(14)
            self.feld = Gtk.Entry()
            # GTK 3 blendet den Platzhalter aus, sobald das Feld den Fokus hat – hier hat es ihn von Anfang an: eigener Hinweis darüber
            self.platzhalter = self.marke('Name oder Nummer', 'ph-platzhalter')
            self.platzhalter.set_margin_start(15)
            self.feld.set_max_length(60)
            self.feld.connect('changed', self.getippt)
            self.feld.connect('activate', lambda _e: self.eingabe())
            ebenen = Gtk.Overlay()
            ebenen.add(self.feld)
            ebenen.add_overlay(self.platzhalter)
            ebenen.set_overlay_pass_through(self.platzhalter, True)
            zeile.pack_start(ebenen, True, True, 0)
            los = self.knopf(self.eingabe, 'ph-haupt', 'Wählen', 'call-start-symbolic')
            los.set_valign(Gtk.Align.FILL)
            zeile.pack_start(los, False, False, 0)
            self.feldzeile = zeile
            aussen.pack_start(zeile, False, False, 0)
        self.liste = Gtk.Box(orientation=Gtk.Orientation.VERTICAL)
        rolle = Gtk.ScrolledWindow()
        rolle.set_policy(Gtk.PolicyType.NEVER, Gtk.PolicyType.AUTOMATIC)
        rolle.set_propagate_natural_height(True)
        rolle.set_max_content_height(440)
        rolle.add(self.liste)
        aussen.pack_start(rolle, False, False, 0)
        aussen.pack_start(Gtk.Separator(), False, False, 0)
        fuss = Gtk.Box(spacing=6)
        fuss.set_border_width(6)
        self.fuss = self.marke(self.symbol.ansicht.get('Unter') or '', 'ph-klein')
        self.fuss.set_margin_start(10)
        fuss.pack_start(self.fuss, True, True, 0)
        self.klappe = self.knopf(self.klappen, 'ph-flach', '▾ Details')
        fuss.pack_end(self.klappe, False, False, 0)
        aussen.pack_start(fuss, False, False, 0)
        self.details = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=4)
        self.details.set_border_width(12)
        self.details.set_no_show_all(True)
        aussen.pack_start(self.details, False, False, 0)
        f.add(aussen)
        self.zustand(self.symbol.ansicht)
        self.zeichnen()
        f.show_all()
        if not self.mit_feld:
            self.klappen()
        f.connect('size-allocate', lambda *_: self.platz())
        self.platz()
        f.present_with_time(Gtk.get_current_event_time())
        if self.feld:
            self.feld.grab_focus()
            self.holen()
            GLib.timeout_add_seconds(self.TAKT, self.takt, self.runde)

    def platz(self):
        """Oben rechts unter einer Leiste oben (GNOME), sonst unten rechts."""
        if self.fenster is None:
            return
        anzeige = Gdk.Display.get_default()
        monitor = anzeige.get_primary_monitor() or anzeige.get_monitor(0)
        if monitor:
            g, ganz = monitor.get_workarea(), monitor.get_geometry()
            breite, hoehe = self.fenster.get_size()
            y = g.y + 8 if g.y > ganz.y else g.y + g.height - hoehe - 12
            self.fenster.move(g.x + g.width - breite - 12, max(g.y, y))

    def fokus_weg(self, runde):
        if runde == self.runde and self.fenster is not None and not self.fenster.is_active():
            self.schliessen()
        return False

    def taste(self, _f, e):
        if e.keyval == Gdk.KEY_Escape:
            return self.schliessen()
        if e.keyval in (Gdk.KEY_Up, Gdk.KEY_Down) and self.treffer:
            self.wahl = max(0, min(len(self.treffer) - 1, self.wahl + (1 if e.keyval == Gdk.KEY_Down else -1)))
            self.zeichnen()
            return True
        return False

    def zustand(self, a):
        """Kopf und Details aus „--ansicht“ (alle 5 Sekunden)."""
        if self.fenster is None:
            return
        for kind in self.kopf.get_children() + self.details.get_children():
            kind.destroy()
        kurz = a.get('Kurz') or {'Farbe': a.get('Farbe') or 0, 'Text': a.get('Kopf') or '', 'Zeilen': []}

        def farbe(z):
            f = z.get('Farbe') or 0
            return f if 0 <= f < len(FARBEN) else 2

        def punkt(f):
            m = Gtk.Label()
            m.set_markup('<span foreground="%s">●</span>' % FARBEN[f])
            return m
        oben = Gtk.Box(spacing=7)
        oben.set_border_width(13)
        oben.pack_start(self.marke('Praxisherz', 'ph-titel'), True, True, 0)
        text = self.marke(kurz.get('Text') or '', 'ph-' + ART[farbe(kurz)])
        text.set_ellipsize(0)
        oben.pack_end(text, False, False, 0)
        oben.pack_end(punkt(farbe(kurz)), False, False, 0)
        self.kopf.pack_start(oben, False, False, 0)
        self.kopf.pack_start(Gtk.Separator(), False, False, 0)
        for z in kurz.get('Zeilen') or []:
            f = farbe(z)
            zeile = Gtk.Box(spacing=8)
            zeile.get_style_context().add_class('ph-kasten-' + ART[f])
            innen = Gtk.Box(spacing=8)
            innen.set_border_width(9)
            innen.pack_start(punkt(f), False, False, 5)
            innen.pack_start(self.marke('%s: %s' % (z.get('Titel', ''), z.get('Wert', '')), 'ph-' + ART[f], True), True, True, 0)
            zeile.pack_start(innen, True, True, 0)
            self.kopf.pack_start(zeile, False, False, 0)
        self.kopf.show_all()
        for z in a.get('Zeilen') or []:
            zeile = Gtk.Box(spacing=8)
            zeile.pack_start(punkt(farbe(z)), False, False, 0)
            zeile.pack_start(self.marke(z.get('Titel', ''), 'ph-gut'), False, False, 0)
            wert = self.marke(z.get('Wert', ''), 'ph-klein')
            wert.set_xalign(1)
            wert.set_tooltip_text(z.get('Wert', ''))
            zeile.pack_start(wert, True, True, 0)
            self.details.pack_start(zeile, False, False, 0)
        for t in (a.get('Unter'), a.get('Fuss')):
            if t:
                self.details.pack_start(self.marke(t, 'ph-klein'), False, False, 0)
        reihe = Gtk.Box(spacing=8)
        for titel, tun in (('Praxisherz öffnen', lambda: im_hintergrund(['--oeffnen'], lambda *_: False)),
                           ('Drucker prüfen', self.symbol.pruefen), ('Protokoll', self.symbol.protokoll)):
            reihe.pack_start(self.knopf(lambda t=tun: (self.schliessen(), t()), 'ph-flach', titel), False, False, 0)
        self.details.pack_start(reihe, False, False, 4)
        for kind in self.details.get_children():
            kind.show_all()

    def klappen(self):
        auf = not self.details.get_visible()
        self.details.set_visible(auf)
        self.klappe.set_label('▴ Details' if auf else '▾ Details')

    # Abfragen über das Starterprogramm (--telefon), Antwort als JSON
    def fragen(self, args, fertig, eingabe=None):
        def angekommen(_code, text):
            try:
                r = json.loads(text or '{}')
            except ValueError:
                r = {}
            fertig(r if isinstance(r, dict) else {})
            return False
        im_hintergrund(['--telefon'] + args, angekommen, eingabe)

    def takt(self, runde):
        if runde != self.runde or self.fenster is None:
            return False
        self.holen()
        return True

    def holen(self):
        runde = self.runde

        def fertig(r):
            if runde != self.runde or self.fenster is None:
                return
            if r.get('ok'):
                if self.namen and self.patienten(self.stand) != self.patienten(r):   # Namen geändert: die Wahl gilt nicht mehr
                    self.namen, self.name = '', -1
                self.stand = r
                self.fuss.set_text(r.get('fuss') or self.symbol.ansicht.get('Unter') or '')
                self.feldzeile.set_visible(r.get('feld') is not False)
            else:
                self.stand = self.stand or {'an': False, 'anrufer': []}
                self.fuss.set_text(r.get('text') or 'Praxisherz ist gerade nicht erreichbar')
            if not self.feld.get_text().strip():
                self.zeichnen()
        self.fragen(['anrufer'], fertig)

    def patienten(self, stand):
        return [a.get('patienten') for a in (stand or {}).get('anrufer') or [] if a.get('id') == self.namen]

    def getippt(self, _e):
        self.suche += 1
        self.treffer, self.antwort, self.wahl = [], None, 0
        self.platzhalter.set_visible(self.feld.get_text() == '')
        self.zeichnen()
        if self.feld.get_text().strip():
            GLib.timeout_add(300, self.suchen, self.runde, self.suche)

    def suchen(self, runde, suche):
        if runde != self.runde or suche != self.suche or self.fenster is None:
            return False

        def fertig(r):
            if runde != self.runde or suche != self.suche or self.fenster is None:
                return
            self.antwort = r
            self.treffer = [t for t in (r.get('treffer') or []) if isinstance(t, dict)]
            self.zeichnen()
        self.fragen(['suche'], fertig, self.feld.get_text())
        return False

    def tun(self, args, eingabe=None):
        """Auftrag abschicken und das Fenster schließen; nur Fehler melden sich noch einmal."""
        self.schliessen()
        self.fragen(args, lambda r: None if r.get('ok') else hinweis('Praxisherz', r.get('text') or 'Das hat nicht geklappt.'), eingabe)

    def eingabe(self):
        text = self.feld.get_text().strip()
        if not text:
            return
        if self.treffer:
            self.tun(['waehlen'], str(self.treffer[self.wahl].get('nummer', '')))
        elif self.antwort and self.antwort.get('nummer'):
            self.tun(['waehlen'], str(self.antwort['nummer']))
        elif self.antwort and self.antwort.get('suchen'):
            self.tun(['suchen'], text)
        elif not any(c.isalpha() for c in text):
            self.tun(['waehlen'], text)

    def zeile(self, name, unter, klasse, knoepfe, an=False):
        self.liste.pack_start(Gtk.Separator(), False, False, 0)
        aussen = Gtk.Box()
        if an:
            aussen.get_style_context().add_class('ph-zeile-an')
        z = Gtk.Box(spacing=9)
        z.set_border_width(7)
        z.set_margin_start(9)
        z.set_margin_end(9)
        texte = Gtk.Box(orientation=Gtk.Orientation.VERTICAL)
        texte.pack_start(self.marke(name, 'ph-name'), False, False, 0)
        texte.pack_start(self.marke(unter, klasse), False, False, 0)
        z.pack_start(texte, True, True, 0)
        for titel, bild, tun in knoepfe:
            z.pack_start(self.knopf(tun, 'ph-rund', titel, bild), False, False, 0)
        aussen.pack_start(z, True, True, 0)
        self.liste.pack_start(aussen, False, False, 0)

    def satz(self, text):
        m = self.marke(text, 'ph-klein', True)
        m.set_margin_start(16)
        m.set_margin_bottom(12)
        self.liste.pack_start(m, False, False, 0)

    def zeichnen(self):
        if self.fenster is None:
            return
        for kind in self.liste.get_children():
            kind.destroy()
        if not self.mit_feld:
            return
        text = self.feld.get_text().strip()
        if text:
            for i, t in enumerate(self.treffer):
                nummer = str(t.get('nummer', ''))
                self.zeile(str(t.get('name', '')), nummer + (' · ' + str(t['art']) if t.get('art') else ''), 'ph-klein',
                           [('Anrufen', 'call-start-symbolic', lambda n=nummer: self.tun(['waehlen'], n))], i == self.wahl)
            if self.antwort is None:
                self.satz('Suche …')
            elif self.antwort.get('text'):
                self.satz(self.antwort['text'])
            if sum(c.isalpha() for c in text) >= 2:
                k = self.knopf(lambda: self.tun(['suchen'], text), 'ph-flach', 'In Praxisherz suchen  ›')
                k.set_halign(Gtk.Align.START)
                k.set_margin_start(8)
                self.liste.pack_start(k, False, False, 4)
        elif self.stand is None or self.stand.get('an'):
            u = self.marke('Letzte Anrufer', 'ph-ueber')
            u.set_margin_start(16)
            u.set_margin_bottom(6)
            self.liste.pack_start(u, False, False, 0)
            if self.stand is None:
                self.satz('Lädt …')
            elif not self.stand.get('anrufer'):
                self.satz('Heute hat noch niemand angerufen.')
            anrufer = (self.stand or {}).get('anrufer') or []
            # aufgeklappter Eintrag bleibt zu sehen, auch wenn oben neue Anrufer dazukommen
            ab = max([i - 2 for i, a in enumerate(anrufer) if a.get('id') == self.namen] + [0])
            for a in anrufer if self.alle else anrufer[ab:ab + 3]:
                kennung, patienten = str(a.get('id', '')), [p for p in a.get('patienten') or [] if isinstance(p, dict)]
                knoepfe = []
                if a.get('waehlen'):
                    knoepfe.append(('Zurückrufen', 'call-start-symbolic', lambda k=kennung: self.tun(['zurueck', k])))
                self.zeile(str(a.get('name', '')), '%s · %s' % (a.get('zeit', ''), a.get('text', '')), 'ph-klein-rot' if a.get('ton') == 'rot' else 'ph-klein', knoepfe)
                if len(patienten) == 1:
                    if patienten[0].get('name') != a.get('name'):   # z. B. Pflegeheim und Bewohnerin mit derselben Nummer: wessen Akte?
                        m = self.marke('Patient: %s' % patienten[0].get('name', ''), 'ph-gut')
                        m.set_margin_start(16)
                        m.set_margin_end(16)
                        m.set_margin_bottom(6)
                        self.liste.pack_start(m, False, False, 0)
                    self.oeffner(kennung, 0, patienten[0])
                elif patienten:      # mehrere Patienten mit dieser Nummer: erst den Namen wählen
                    auf = self.namen == kennung
                    self.reihe([('%d Patienten – wählen  %s' % (len(patienten), '▴' if auf else '▾'), lambda k=kennung: self.waehle_namen(k))])
                    for nr, p in enumerate(patienten if auf else []):
                        gewaehlt = self.name == nr
                        k = self.knopf(lambda k=kennung, n=nr: self.waehle_namen(k, n), 'ph-patient', str(p.get('name', '')))
                        if gewaehlt:
                            k.get_style_context().add_class('ph-gewaehlt')
                        k.get_child().set_xalign(0)
                        k.get_child().set_ellipsize(2)         # in der Mitte kürzen: hinten steht das Geburtsdatum
                        k.get_child().set_max_width_chars(1)   # der Name macht das Fenster nicht breiter
                        k.set_margin_start(16)
                        k.set_margin_end(16)
                        self.liste.pack_start(k, False, False, 2)
                        if gewaehlt:
                            self.oeffner(kennung, nr, p, 26)
            if len(anrufer) > 3:
                k = self.knopf(self.mehr, 'ph-flach', 'Weniger  ▴' if self.alle else 'Alle %d anzeigen  ▾' % len(anrufer))
                k.set_halign(Gtk.Align.START)
                k.set_margin_start(8)
                self.liste.pack_start(k, False, False, 4)
        self.liste.show_all()

    def mehr(self):
        self.alle, self.namen, self.name = not self.alle, '', -1
        self.zeichnen()

    def waehle_namen(self, kennung, nr=-1):
        """Auswahl der Namen auf oder zu (nr < 0) bzw. einen Namen wählen; noch einmal hebt die Wahl auf."""
        if nr >= 0:
            self.name = -1 if self.name == nr else nr
        else:
            self.namen, self.name = '' if self.namen == kennung else kennung, -1
        self.zeichnen()

    def reihe(self, knoepfe, links=16):
        """Beschriftete Knöpfe nebeneinander unter dem Namen."""
        z = Gtk.Box(spacing=8)
        z.set_margin_start(links)
        z.set_margin_bottom(9)
        for titel, tun in knoepfe:
            z.pack_start(self.knopf(tun, 'ph-auf', titel), False, False, 0)
        self.liste.pack_start(z, False, False, 0)

    def oeffner(self, kennung, nr, patient, links=16):
        knoepfe = []
        if patient.get('t2med'):
            knoepfe.append((T2MED, lambda: self.tun(['akte', kennung, str(nr), str(patient.get('pruef', ''))])))
        if patient.get('praxisherz'):
            knoepfe.append((PRAXISHERZ, lambda: self.tun(['praxisherz', kennung, str(nr), str(patient.get('pruef', ''))])))
        if knoepfe:
            self.reihe(knoepfe, links)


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
        self.beim_oeffnen = None   # Fenster „Praxisherz“ schließen: keine Namen neben dem Sichtschutz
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
        if self.beim_oeffnen:
            self.beim_oeffnen()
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
def anruf_norm(text):
    text = text.lower().replace('ä', 'ae').replace('ö', 'oe').replace('ü', 'ue').replace('ß', 'ss')
    return ''.join(c for c in unicodedata.normalize('NFD', text) if not '\u0300' <= c <= '\u036f')


def anruf_passt(text, suche):
    """Kommt jedes Wort im Namen vor? Ziffern gelten für das Geburtsdatum. Gleiche Regel wie AnrufPasst in anrufliste.go."""
    m = re.fullmatch(r'(.+?) · geb\. ([0-9]{2})\.([0-9]{2})\.([0-9]{4})', text)
    name, tag, monat, jahr = (anruf_norm(m[1]), m[2], m[3], m[4]) if m else (anruf_norm(text), '', '', '')

    def zahl(a, b):
        return a.isdigit() and int(a) == int(b)

    def geburt(w):
        if not tag:
            return False
        t = w.split('.')
        if len(t) == 1:
            return w == tag + monat + jahr if len(w) == 8 else jahr.startswith(w) or (len(w) == 2 and jahr[2:] == w) or (len(w) < 3 and zahl(w, tag))
        return (zahl(t[0], tag) and (not t[1] or zahl(t[1], monat) or (len(t) == 2 and monat.startswith(t[1])))
                and (len(t) < 3 or not t[2] or jahr.startswith(t[2]) or jahr[2:] == t[2]))
    return all(geburt(w) if re.fullmatch('[0-9.]+', w) else w in name for w in re.split(r'[\s,;]+', anruf_norm(suche)) if w)


class Anruf:
    """Klingelt das Telefon dieses Arbeitsplatzes, legt der Agent anruf.json ab (nur Anzeigetexte): Patienten zur Nummer und am Tischtelefon
    dessen Lage (Annehmen, Ablehnen, Auflegen). Das Fenster erscheint rechts unten, nimmt der laufenden Arbeit nicht den Fokus (nur die Liste
    mit Suchfeld bekommt ihn nach dem Klick auf „Alle anzeigen“) und verschwindet, wenn der Anruf endet."""

    DIREKT, MAX = 3, 50    # gleich AnrufDirekt und AnrufMax in anruf.go

    def __init__(self):
        self.fenster = None
        self.kennung = ''   # gerade angezeigt
        self.weg = ''       # geschlossen oder Akte gewählt: dieser Anruf erscheint nicht wieder
        self.daten = None
        self.alle, self.such, self.wahl = False, '', -1
        self.laeuft = False   # Annehmen, Ablehnen oder Auflegen unterwegs

    def lesen(self):
        """Geprüfter Inhalt von anruf.json: {kennung, titel, patienten [(text, t2med, praxisherz)], server, telefon {lage, annehmen}|None} oder None."""
        try:
            with open(os.path.join(DATEN, 'anruf.json'), encoding='utf-8') as f:
                d = json.loads(f.read(65536))
            kennung, patienten = d.get('kennung'), d.get('patienten')
            t2med = d.get('t2med') if isinstance(d.get('t2med'), list) else []
            t = d.get('telefon')
            t = {'lage': t['lage'], 'annehmen': t.get('annehmen') is True} if isinstance(t, dict) and t.get('lage') in ('klingelt', 'gespraech') else None
            if (isinstance(kennung, str) and len(kennung) == 16 and all(c in '0123456789abcdef' for c in kennung) and isinstance(patienten, list)
                    and (0 if t else 1) <= len(patienten) <= self.MAX and all(isinstance(p, str) and 0 < len(p) <= 120 for p in patienten)):
                return {'kennung': kennung, 'titel': str(d.get('titel') or 'Anruf')[:120], 'server': d.get('server') is True, 'telefon': t,
                        'patienten': [(p, nr >= len(t2med) or t2med[nr] is True, d.get('praxisherz') is True) for nr, p in enumerate(patienten)]}
        except (OSError, ValueError, TypeError, AttributeError):
            pass
        return None

    def schliessen(self):
        if self.fenster is not None:
            self.fenster.destroy()
        self.fenster, self.kennung, self.daten = None, '', None
        self.alle, self.such, self.wahl = False, '', -1

    def tick(self):
        d = self.lesen()
        if d is None:
            self.weg = ''
            self.schliessen()
        elif d['kennung'] == self.weg:
            self.schliessen()
        elif d['kennung'] != self.kennung:
            self.schliessen()
            self.oeffnen(d)
        elif d != self.daten:   # z. B. angenommen: andere Knöpfe
            self.daten = d
            self.zeichnen()
        return True

    def zu(self):
        self.weg = self.kennung
        self.schliessen()

    def fragen(self, *args):
        """Auftrag über das Telefon-Modul; nur Fehler melden sich."""
        def fertig(_code, text):
            self.laeuft = False
            try:
                r = json.loads(text or '{}')
            except ValueError:
                r = {}
            if not r.get('ok'):
                hinweis('Praxisherz', r.get('text') or 'Das hat nicht geklappt.')
            return False
        im_hintergrund(['--telefon', *args], fertig)

    def gewaehlt(self):
        """Akte geöffnet: Am Tischtelefon bleibt das Fenster, „Auflegen“ wird noch gebraucht."""
        if not self.daten['telefon']:
            self.zu()

    def akte(self, nr):
        if self.daten['server']:
            self.fragen('akte', self.kennung, str(nr))
        else:
            lauf(['--anruf-wahl', self.kennung, str(nr)])
        self.gewaehlt()

    def praxisherz(self, nr):
        self.fragen('praxisherz', self.kennung, str(nr))
        self.gewaehlt()

    def leitung(self, was):
        if not self.laeuft:   # Doppelklick: ein Auftrag
            self.laeuft = True
            self.fragen('telefon', self.kennung, was)

    def oeffnen(self, daten):
        self.kennung, self.daten = daten['kennung'], daten
        f = Gtk.Window(type=Gtk.WindowType.TOPLEVEL)
        f.set_title('Anruf – Praxisherz')
        f.set_keep_above(True)
        f.set_accept_focus(False)
        f.set_focus_on_map(False)
        f.set_skip_taskbar_hint(True)
        f.set_resizable(False)
        f.set_border_width(14)
        f.connect('delete-event', lambda *_: self.zu() or True)
        self.fenster = f
        self.zeichnen()

    @staticmethod
    def text(inhalt, fett=False):
        m = Gtk.Label()
        m.set_markup('<b>' + GLib.markup_escape_text(inhalt) + '</b>') if fett else m.set_text(inhalt)
        m.set_xalign(0)
        m.set_ellipsize(2)         # in der Mitte kürzen: hinten steht das Geburtsdatum
        m.set_max_width_chars(1)
        return m

    @staticmethod
    def knopf(titel, tun):
        k = Gtk.Button(label=titel)
        k.connect('clicked', lambda _b: tun())
        return k

    def zeichnen(self):
        f, d = self.fenster, self.daten
        if f.get_child():
            f.get_child().destroy()
        kasten = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=10)
        kasten.pack_start(self.text(d['titel'], fett=True), False, False, 0)
        t = d['telefon']
        if t:
            zeile = Gtk.Box(spacing=8)
            for titel, was in ([('Auflegen', 'auflegen')] if t['lage'] == 'gespraech' else ([('Annehmen', 'annehmen')] if t['annehmen'] else []) + [('Ablehnen', 'ablehnen')]):
                k = self.knopf(titel, lambda w=was: self.leitung(w))
                k.set_size_request(120, 34)
                k.get_style_context().add_class('suggested-action' if was == 'annehmen' else 'destructive-action')
                zeile.pack_start(k, False, False, 0)
            if t['lage'] == 'klingelt' and not t['annehmen']:
                zeile.pack_start(self.text('Am Telefon abheben.'), True, True, 0)
            kasten.pack_start(zeile, False, False, 0)
        lang = len(d['patienten']) > self.DIREKT
        self.feld = None
        if lang and self.alle:
            self.liste_zeichnen(kasten)
        else:
            for nr, (text, t2med, praxisherz) in enumerate(d['patienten'][:self.DIREKT]):
                block = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=4)
                block.pack_start(self.text(text), False, False, 0)
                zeile = Gtk.Box(spacing=8)
                for geht, titel, tun in ((t2med, T2MED, self.akte), (praxisherz, PRAXISHERZ, self.praxisherz)):
                    if geht:
                        zeile.pack_start(self.knopf(titel, lambda n=nr, w=tun: w(n)), False, False, 0)
                block.pack_start(zeile, False, False, 0)
                kasten.pack_start(block, False, False, 0)
            if lang:
                kasten.pack_start(self.knopf(f'Alle anzeigen ({len(d["patienten"])})', self.alle_zeigen), False, False, 0)
        kasten.set_size_request(352, -1)
        f.add(kasten)
        f.show_all()
        if self.feld is not None:
            self.feld.grab_focus()
            self.feld.set_position(-1)
        f.resize(1, 1)
        # rechts unten auf dem Hauptbildschirm, über der Leiste
        anzeige = Gdk.Display.get_default()
        monitor = anzeige.get_primary_monitor() or anzeige.get_monitor(0)
        if monitor:
            g = monitor.get_workarea()
            breite = max(f.get_preferred_width()[1], 380)
            hoehe = f.get_preferred_height()[1]
            f.move(g.x + g.width - breite - 24, g.y + g.height - hoehe - 48)

    # ---- mehr als drei Patienten: Liste mit Suchfeld ----
    def alle_zeigen(self):
        self.alle = True
        self.fenster.set_accept_focus(True)
        self.zeichnen()
        self.fenster.present_with_time(Gtk.get_current_event_time())

    def liste_zeichnen(self, kasten):
        self.feld = Gtk.SearchEntry()
        self.feld.set_placeholder_text('Name oder Geburtsdatum')
        self.feld.set_max_length(60)
        self.feld.set_text(self.such)
        self.feld.connect('changed', self.getippt)
        self.feld.connect('activate', lambda _e: self.eingabe())
        self.feld.connect('key-press-event', self.taste)
        kasten.pack_start(self.feld, False, False, 0)
        self.liste = Gtk.ListBox()
        self.liste.set_activate_on_single_click(False)
        self.leer = self.text('Niemand passt.')
        self.leer.show()
        self.liste.set_placeholder(self.leer)
        for text, _t, _p in self.daten['patienten']:
            m = self.text(text)
            m.set_margin_top(6)
            m.set_margin_bottom(6)
            m.set_margin_start(8)
            m.set_margin_end(8)
            self.liste.add(m)
        self.liste.set_filter_func(lambda z: anruf_passt(self.daten['patienten'][z.get_index()][0], self.such))
        self.rolle = Gtk.ScrolledWindow()
        self.rolle.set_policy(Gtk.PolicyType.NEVER, Gtk.PolicyType.AUTOMATIC)
        self.rolle.set_shadow_type(Gtk.ShadowType.IN)
        self.rolle.set_size_request(-1, 220)
        self.rolle.add(self.liste)
        kasten.pack_start(self.rolle, False, False, 0)
        zeile = Gtk.Box(spacing=8)
        self.knopf_akte = self.knopf(T2MED, lambda: self.wahl >= 0 and self.akte(self.wahl))
        zeile.pack_start(self.knopf_akte, False, False, 0)
        self.knopf_ph = None
        if any(p for _x, _t, p in self.daten['patienten']):
            self.knopf_ph = self.knopf(PRAXISHERZ, lambda: self.wahl >= 0 and self.praxisherz(self.wahl))
            zeile.pack_start(self.knopf_ph, False, False, 0)
        kasten.pack_start(zeile, False, False, 0)
        self.liste.connect('row-selected', self.markiert)
        self.liste.connect('row-activated', lambda *_: self.eingabe())
        self.markieren(self.wahl)

    def zeilen(self):
        return [nr for nr, (text, _t, _p) in enumerate(self.daten['patienten']) if anruf_passt(text, self.such)]

    def markieren(self, nr):
        da = self.zeilen()
        if nr not in da:
            nr = da[0] if da else -1
        zeile = self.liste.get_row_at_index(nr) if nr >= 0 else None
        self.liste.select_row(zeile)
        self.markiert(None, zeile)
        if zeile is not None:   # sichtbar halten
            a, o = self.rolle.get_vadjustment(), zeile.get_allocation()
            a.clamp_page(o.y, o.y + o.height)

    def markiert(self, _liste, zeile):
        self.wahl = zeile.get_index() if zeile is not None else -1
        self.knopf_akte.set_sensitive(self.wahl >= 0 and self.daten['patienten'][self.wahl][1])
        if self.knopf_ph:
            self.knopf_ph.set_sensitive(self.wahl >= 0)

    def getippt(self, _feld):
        self.such = self.feld.get_text()
        self.liste.invalidate_filter()
        self.markieren(-1)

    def taste(self, _feld, e):
        if e.keyval in (Gdk.KEY_Up, Gdk.KEY_Down):
            da = self.zeilen()
            if da:
                i = da.index(self.wahl) if self.wahl in da else 0
                self.markieren(da[max(0, min(len(da) - 1, i + (1 if e.keyval == Gdk.KEY_Down else -1)))])
            return True
        if e.keyval == Gdk.KEY_Escape:   # zurück zu den ersten dreien
            self.alle, self.such, self.wahl = False, '', -1
            self.fenster.set_accept_focus(False)
            GLib.idle_add(lambda: self.fenster is not None and self.zeichnen() and False)
            return True
        return False

    def eingabe(self):
        """Enter oder Doppelklick."""
        if self.wahl >= 0:
            _text, t2med, praxisherz = self.daten['patienten'][self.wahl]
            if t2med:
                self.akte(self.wahl)
            elif praxisherz:
                self.praxisherz(self.wahl)


def main():
    if not PROG:
        sys.exit('Aufruf nur über „praxisherz-starter --tray“.')
    symbol = Symbol()
    symbol.fenster = Telefon(symbol)
    schutz = Schutz()
    schutz.beim_oeffnen = symbol.fenster.schliessen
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
