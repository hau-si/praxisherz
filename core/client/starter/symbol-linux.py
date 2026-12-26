# Praxisherz: Symbol in der Leiste, Fenster „Praxisherz“ (wählen, letzte Anrufer), Sichtschutz und Fenster „Anruf“ unter Linux,
# gestartet von „praxisherz-starter --tray“ (tray_linux.go).
# Inhalt und Logik kommen vom Starterprogramm („--ansicht“, „--schutz“, schutz_skript.go); hier wird nur gezeichnet und es werden die
# Knöpfe weitergereicht. Das Passwort des zweiten Wegs geht über die Standardeingabe an das Starterprogramm, nie in eine Datei.
# Braucht GTK 3 für Python (python3-gi, gir1.2-gtk-3.0); für das Symbol AppIndicator (gir1.2-ayatanaappindicator3-0.1), sonst das
# ältere Statussymbol von GTK. Ohne beides gibt es kein Symbol, der Sichtschutz läuft trotzdem.
import json
import math
import os
import re
import shutil
import subprocess
import sys
import tempfile
import threading
import time
import unicodedata

import gi
gi.require_version('Gtk', '3.0')
gi.require_version('Gdk', '3.0')
from gi.repository import Gdk, GdkPixbuf, Gio, GLib, Gtk  # noqa: E402

PROG = os.environ.get('PRAXISHERZ_PROGRAMM', '')
DATEN = os.environ.get('PRAXISHERZ_DATEN', '/var/lib/praxisherz-agent')
FARBEN = ['#2e9a6b', '#d99a00', '#c0392b', '#8a9b96', '#2d6aa8']   # wie das Statusfenster: gut, Hinweis, Fehler, unbekannt, arbeitet
TON = os.environ.get('PRAXISHERZ_TON', '')       # Lage des Telefons im Agent (ton.go), leer = keines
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
        self.ton = None        # Telefon im Agent (Klasse Ton)
        self.notruf = None     # Notfallruf (Klasse Notruf)
        self.offen = None      # Fenster „Offene Ziffern“ (Klasse Offen)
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
        # Agent hat sich aktualisiert (nie mitten im Gespräch): das Programm startet das Symbol neu (Ende mit 3 nach der Schleife)
        if a.get('Neustart') and not (self.ton and self.ton.stand.get('gespraech')):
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
        n = self.notruf.v if self.notruf else {}
        if n.get('An'):     # ganz oben: wer Hilfe braucht, sucht nicht
            self.eintrag('Notfall: ' + (n.get('Raum') or 'Hilfe rufen'), lambda: self.notruf.tun('laut'))
            self.eintrag('Leise Hilfe rufen', lambda: self.notruf.tun('leise'))
            self.menue.append(Gtk.SeparatorMenuItem())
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
.ph-f label { color: #1d3b36; font-size: 12px; }
.ph-f .ph-titel { font-size: 14px; font-weight: 700; }
.ph-f .ph-gut { color: #12695d; } .ph-f .ph-gelb { color: #6b4d00; } .ph-f .ph-rot { color: #993d2b; } .ph-f .ph-blau { color: #1f4f82; }
.ph-f .ph-kasten-gelb { background-color: #fff6dd; } .ph-f .ph-kasten-rot { background-color: #fbebe8; } .ph-f .ph-kasten-blau { background-color: #e6eefb; }
.ph-f entry { font-size: 14px; min-height: 28px; padding: 0 9px; border: 2px solid #12695d; border-radius: 8px; background-image: none; background-color: #ffffff;
  color: #1d3b36; box-shadow: none; }
.ph-f button { background-image: none; background-color: transparent; border: 1px solid transparent; border-radius: 8px; box-shadow: none; text-shadow: none;
  color: #12695d; min-height: 24px; min-width: 0; padding: 0 6px; }
.ph-f button label { color: #12695d; font-size: 12px; }
.ph-f button:hover, .ph-f button:focus { background-color: #dcebe5; }
.ph-f button.ph-rund { background-color: #eef4f1; border-radius: 999px; min-width: 25px; min-height: 25px; padding: 0; }
.ph-f button.ph-rund:hover, .ph-f button.ph-rund:focus { background-color: #cfe3db; }
.ph-f .ph-person button.ph-rund { background-color: #ffffff; }
.ph-f .ph-person button.ph-rund:hover, .ph-f button.ph-rund:hover { background-color: #bfe0d2; }
.ph-f button.ph-haupt { background-color: #12695d; border-color: #12695d; color: #ffffff; min-width: 32px; padding: 0; }
.ph-f button.ph-haupt:hover { background-color: #0e544a; border-color: #0e544a; }
.ph-f button.ph-mehrere { border-color: #c9d6d2; border-radius: 999px; min-height: 22px; min-width: 34px; padding: 0; }
.ph-f button.ph-mehrere label, .ph-f button.ph-fett label { font-weight: 700; }
.ph-f button.ph-flach label { color: #5c6e69; }
.ph-f .ph-name { font-size: 13px; font-weight: 700; } .ph-f .ph-klein { color: #5c6e69; } .ph-f .ph-klein-rot { color: #993d2b; }
.ph-f .ph-platzhalter { font-size: 14px; color: #8a9b96; }
.ph-f .ph-zeile-an, .ph-f .ph-person { background-color: #eef4f1; }
.ph-f .ph-person label { color: #315f53; }
.ph-f button.ph-geraet { min-height: 22px; min-width: 24px; padding: 0; color: #8a9b96; }
.ph-f button.ph-geraet.ph-an { background-color: #dcebe5; color: #12695d; }
.ph-f button.ph-geraet:hover { background-color: #bfe0d2; }
.ph-f separator { background-color: #e5ebe8; min-height: 1px; }
.ph-f switch { min-height: 18px; min-width: 34px; border-radius: 999px; background-image: none; background-color: #9aa5a2; border: none; box-shadow: none; }
.ph-f switch:checked { background-color: #12695d; }
.ph-f switch slider { min-height: 14px; min-width: 14px; margin: 2px; border-radius: 999px; background-image: none; background-color: #ffffff; border: none; box-shadow: none; }
.ph-f switch image { color: transparent; -gtk-icon-source: none; }
"""
FENSTER_BREITE = 264      # gleich in fenster.go und symbol-macos.js
HERZEN = {}
HERZROT, HERZGRUEN = (192, 57, 43), (46, 154, 107)     # In T2med öffnen | In Praxisherz öffnen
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
            if self.symbol.offen:
                self.symbol.offen.weg()

    def leeren(self):
        self.stand, self.treffer, self.antwort, self.namen, self.wahl, self.suche = None, [], None, '', 0, 0
        self.alle = False      # Liste der Anrufer aufgeklappt (sonst drei)
        self.schaltet = False  # Warteschlange wird gerade umgeschaltet
        self.frage = 0         # nur die Antwort auf die jüngste Frage nach dem Stand zählt
        self.meldung, self.meldung_bis = '', 0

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
            m.set_max_width_chars(30)
        else:
            m.set_ellipsize(3)   # am Ende kürzen
        return m

    def herz(self, farbe):
        """Gerechnetes Herz: Die Farbe trägt die Bedeutung (ein Zeichen aus der Schrift wäre je nach System bunt oder leer); braucht kein Zusatzpaket."""
        if farbe not in HERZEN:
            n, fein, bild = 15, 4, bytearray()
            for y in range(n):
                for x in range(n):
                    da = 0
                    for k in range(fein * fein):
                        u = ((x + (k % fein + .5) / fein) / n * 2 - 1) * 1.2
                        v = (.92 - (y + (k // fein + .5) / fein) / n * 2) * 1.2 + .1
                        da += (u * u + v * v - 1) ** 3 - u * u * v ** 3 <= 0
                    bild += bytes(farbe) + bytes([255 * da // (fein * fein)])
            HERZEN[farbe] = GdkPixbuf.Pixbuf.new_from_bytes(GLib.Bytes.new(bytes(bild)), GdkPixbuf.Colorspace.RGB, True, 8, n, n, n * 4)
        return Gtk.Image.new_from_pixbuf(HERZEN[farbe])

    def knopf(self, aktion, klasse, titel='', bild=''):
        k = Gtk.Button()
        if bild:
            k.add(self.herz(bild) if isinstance(bild, tuple) else Gtk.Image.new_from_icon_name(bild, Gtk.IconSize.BUTTON))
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
        aussen.set_size_request(FENSTER_BREITE, -1)
        self.kopf = Gtk.Box(orientation=Gtk.Orientation.VERTICAL)
        aussen.pack_start(self.kopf, False, False, 0)
        self.feld = None
        self.mit_feld = bool(self.symbol.ansicht.get('Tel'))
        if self.mit_feld:
            zeile = Gtk.Box(spacing=4)
            zeile.set_margin_start(10)
            zeile.set_margin_end(10)
            zeile.set_margin_bottom(8)
            self.feld = Gtk.Entry()
            # GTK 3 blendet den Platzhalter aus, sobald das Feld den Fokus hat – hier hat es ihn von Anfang an: eigener Hinweis darüber
            self.platzhalter = self.marke('Name oder Nummer', 'ph-platzhalter')
            self.platzhalter.set_margin_start(12)
            self.feld.set_max_length(60)
            self.feld.set_width_chars(1)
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
        klappzeile = Gtk.Box()
        klappzeile.set_margin_start(6)
        klappzeile.set_margin_end(6)
        self.mehrknopf = self.knopf(self.mehr, 'ph-fett', 'Alle ▾')
        self.mehrknopf.set_no_show_all(True)
        klappzeile.pack_start(self.mehrknopf, False, False, 0)
        self.klappe = self.knopf(self.klappen, 'ph-flach', 'Details ▾')
        klappzeile.pack_end(self.klappe, False, False, 0)
        aussen.pack_start(klappzeile, False, False, 0)
        aussen.pack_start(Gtk.Separator(), False, False, 0)
        fuss = Gtk.Box(spacing=8)      # Telefon dieses PCs mit dem Schalter der Warteschlange
        fuss.set_margin_start(12)
        fuss.set_margin_end(12)
        self.fuss = self.marke('', 'ph-klein', True)
        self.fuss.set_margin_top(7)
        self.fuss.set_margin_bottom(7)
        fuss.pack_start(self.fuss, True, True, 0)
        self.schalter = Gtk.Switch()
        self.schalter.set_valign(Gtk.Align.CENTER)
        self.schalter.set_no_show_all(True)
        self.schalter.connect('state-set', self.schlange)
        fuss.pack_end(self.schalter, False, False, 0)
        # Womit wird telefoniert? Tischtelefon | dieser Rechner (Telefon im Agent); das aktive ist grün
        self.geraete = Gtk.Box(spacing=2)
        self.geraete.set_no_show_all(True)
        self.geraet = {}
        for was, bild in (('rechner', 'audio-headphones-symbolic'), ('tisch', 'call-start-symbolic')):
            self.geraet[was] = self.knopf(lambda w=was: self.geraet_waehlen(w), 'ph-geraet', was, bild)
            self.geraete.pack_end(self.geraet[was], False, False, 0)
        fuss.pack_end(self.geraete, False, False, 0)
        aussen.pack_start(fuss, False, False, 0)
        self.tonwahl, self.tonwahl_stand = Gtk.Grid(row_spacing=4, column_spacing=8), None      # Mikrofon, Lautsprecher, Klingeln (nur mit Telefon im Agent)
        self.tonwahl.set_border_width(12)
        self.tonwahl.set_no_show_all(True)
        aussen.pack_start(self.tonwahl, False, False, 0)
        self.details = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=4)
        self.details.set_border_width(12)
        self.details.set_no_show_all(True)
        aussen.pack_start(self.details, False, False, 0)
        f.add(aussen)
        self.zustand(self.symbol.ansicht)
        self.zeichnen()
        self.fusszeile()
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
        oben = Gtk.Box(spacing=6)
        oben.set_margin_end(12)
        name = self.knopf(lambda: (self.schliessen(), im_hintergrund(['--oeffnen'], lambda *_: False)), 'ph-marke', 'Praxisherz')
        name.get_child().get_style_context().add_class('ph-titel')
        name.set_margin_start(5)
        name.set_tooltip_text('Praxisherz öffnen')
        oben.pack_start(name, False, False, 0)
        lage = punkt(farbe(kurz))      # alles in Ordnung: nur der Punkt
        lage.set_tooltip_text(kurz.get('Text') or '')
        lage.get_accessible().set_name(kurz.get('Text') or '')
        oben.pack_end(lage, False, False, 0)
        if farbe(kurz) != 0:
            text = self.marke(kurz.get('Text') or '', 'ph-' + ART[farbe(kurz)])
            text.set_xalign(1)
            oben.pack_end(text, True, True, 0)
        self.kopf.pack_start(oben, False, False, 2)
        for z in kurz.get('Zeilen') or []:
            f = farbe(z)
            zeile = Gtk.Box(spacing=8)
            zeile.get_style_context().add_class('ph-kasten-' + ART[f])
            innen = Gtk.Box(spacing=8)
            innen.set_border_width(5)
            innen.pack_start(punkt(f), False, False, 5)
            innen.pack_start(self.marke('%s: %s' % (z.get('Titel', ''), z.get('Wert', '')), 'ph-' + ART[f], True), True, True, 0)
            zeile.pack_start(innen, True, True, 0)
            self.kopf.pack_start(zeile, False, False, 0)
        if kurz.get('Zeilen'):
            zeile.set_margin_bottom(8)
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
        for titel, tun in (('Drucker prüfen', self.symbol.pruefen), ('Protokoll', self.symbol.protokoll)):
            reihe.pack_start(self.knopf(lambda t=tun: (self.schliessen(), t()), 'ph-flach', titel), False, False, 0)
        self.details.pack_start(reihe, False, False, 4)
        for kind in self.details.get_children():
            kind.show_all()

    def klappen(self):
        auf = not self.details.get_visible()
        self.details.set_visible(auf)
        self.tonwahl.set_visible(auf and self.tonwahl_stand is not None)
        self.klappe.set_label('Details ▴' if auf else 'Details ▾')

    def tonwahl_zeichnen(self, g):
        """Geräte für das Telefon im Agent; leer = Standardgerät des Systems. Nur bei Änderung neu, sonst klappte eine offene Auswahl zu."""
        if g == self.tonwahl_stand:
            return
        self.tonwahl_stand = g
        for kind in self.tonwahl.get_children():
            kind.destroy()
        for nr, (was, titel) in enumerate(TON_ARTEN if g else ()):
            wahl = g['wahl'].get(was) or ''
            liste = [''] + list(g['mik' if was == 'mik' else 'hoer'])
            if wahl not in liste:       # gewählt, aber gerade nicht angesteckt
                liste.append(wahl)
            self.tonwahl.attach(self.marke(titel, 'ph-gut'), 0, nr, 1, 1)
            feld = Gtk.ComboBoxText()
            for n in liste:
                feld.append_text(n or 'wie im System')
            for z in feld.get_cells():
                z.set_property('ellipsize', 3)
                z.set_property('max-width-chars', 20)
            feld.set_active(liste.index(wahl))
            feld.set_hexpand(True)
            feld.set_tooltip_text(wahl or 'wie im System')
            feld.get_accessible().set_name(titel)
            feld.connect('changed', lambda f, w=was, li=liste: self.ton_auftrag(['ton', 'tun'], json.dumps({'was': 'geraete', 'wie': w, 'name': li[f.get_active()]})))
            self.tonwahl.attach(feld, 1, nr, 1, 1)
        for kind in self.tonwahl.get_children():
            kind.show_all()
        self.tonwahl.set_visible(bool(g) and self.details.get_visible())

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

    def fusszeile(self):
        """Unterste Zeile: Telefon dieses PCs mit Schalter; Meldungen gehen vor."""
        s = self.stand or {}
        ton = self.symbol.ton.stand if self.symbol.ton else {}
        self.fuss.set_text(self.meldung or ('Wird umgeschaltet …' if self.schaltet else '') or ton.get('grund') or s.get('fuss') or self.symbol.ansicht.get('Unter') or '')
        self.schalter.set_visible(s.get('schalter') is True)
        self.geraete.set_visible(ton.get('moeglich') is True)
        self.tonwahl_zeichnen(ton.get('geraete'))
        rechner = ton.get('aktiv') == 'rechner'
        name = f' ({ton["name"]})' if ton.get('name') else ''
        hier = ('Headset wählen' if ton.get('geraete') else 'Dieser Rechner ist das Telefon') + name if rechner else 'An diesem Rechner telefonieren'
        for was, da, titel in (('rechner', True, hier),
                               ('tisch', bool(ton.get('tisch')) or rechner, 'Tischtelefon ' + ton['tisch'] if ton.get('tisch') else 'An diesem Rechner nicht mehr telefonieren')):
            k = self.geraet[was]
            k.set_tooltip_text(titel)
            k.get_accessible().set_name(titel)
            k.set_visible(da)
            k.get_child().show()
            (k.get_style_context().add_class if (was == 'rechner') == rechner and (rechner or ton.get('tisch')) else k.get_style_context().remove_class)('ph-an')
        an = s.get('schlange') is True
        if self.schalter.get_active() != an and not self.schaltet:
            self.schalter.handler_block_by_func(self.schlange)
            self.schalter.set_active(an)
            self.schalter.handler_unblock_by_func(self.schlange)
        titel = 'Von der Warteschlange abmelden' if an else 'An der Warteschlange anmelden'
        self.schalter.set_tooltip_text(titel)
        self.schalter.get_accessible().set_name(titel)
        self.schalter.set_sensitive(not self.schaltet)

    def geraet_waehlen(self, was):
        """Klick auf eines der beiden Symbole; gilt ab dem nächsten Anruf. Der Kopfhörer ist schon aktiv: Headset wählen."""
        if was == 'rechner' and self.tonwahl_stand is not None:
            self.klappen()
            return
        self.ton_auftrag(['ton', 'geraet', was])

    def ton_auftrag(self, args, eingabe=None):
        runde = self.runde

        def fertig(r):
            if runde != self.runde or self.fenster is None:
                if not r.get('ok'):
                    hinweis('Praxisherz', r.get('text') or 'Das hat nicht geklappt.')
                return
            self.meldung = '' if r.get('ok') else r.get('text') or 'Das hat nicht geklappt.'
            self.meldung_bis = time.monotonic() + 40
            self.fusszeile()
        self.fragen(args, fertig, eingabe)

    def schlange(self, _s, an):
        """Dieses Telefon an der Warteschlange an- oder abmelden; der Schalter zeigt danach, was die Anlage meldet."""
        if self.schaltet:
            return False
        runde = self.runde
        self.schaltet, self.meldung = True, ''
        self.frage += 1
        self.fusszeile()

        def fertig(r):
            if runde != self.runde or self.fenster is None:      # Fenster schon zu: Fehler trotzdem melden
                if not r.get('ok'):
                    hinweis('Praxisherz', r.get('text') or 'Das hat nicht geklappt.')
                return
            self.schaltet = False
            if r.get('ok') and self.stand:      # bis der neue Stand da ist, sonst spränge der Schalter kurz zurück
                self.stand['schlange'] = an
            self.meldung = '' if r.get('ok') else r.get('text') or 'Das hat nicht geklappt.'
            self.meldung_bis = time.monotonic() + 40      # übersteht die nächsten Abfragen
            self.fusszeile()
            self.holen()
        self.fragen(['schlange', 'an' if an else 'ab'], fertig)
        return False

    def holen(self):
        if self.schaltet:
            return
        self.frage += 1
        runde, frage = self.runde, self.frage

        def fertig(r):
            if runde != self.runde or frage != self.frage or self.fenster is None:
                return
            if r.get('ok'):
                if self.namen and self.patienten(self.stand) != self.patienten(r):   # Namen geändert: Eintrag zuklappen
                    self.namen = ''
                self.stand = r
                if time.monotonic() > self.meldung_bis:
                    self.meldung = ''
                self.feldzeile.set_visible(r.get('feld') is not False)
            else:
                self.stand = self.stand or {'an': False, 'anrufer': []}
                self.meldung = r.get('text') or 'Praxisherz ist gerade nicht erreichbar'
            self.fusszeile()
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
        z = Gtk.Box(spacing=4)
        if an:
            z.get_style_context().add_class('ph-zeile-an')
        texte = Gtk.Box(orientation=Gtk.Orientation.VERTICAL)
        texte.set_margin_start(12)
        texte.set_margin_top(4)
        texte.set_margin_bottom(4)
        texte.pack_start(self.marke(name, 'ph-name'), False, False, 0)
        texte.pack_start(self.marke(unter, klasse), False, False, 0)
        z.pack_start(texte, True, True, 0)
        self.rechts(z, knoepfe)
        self.liste.pack_start(z, False, False, 0)

    def rechts(self, z, knoepfe):
        """Runde Knöpfe rechts; ein fehlender hält seinen Platz frei, damit jeder immer an derselben Stelle steht."""
        for k in knoepfe:
            if k is None:
                k = Gtk.Box()
                k.set_size_request(27, -1)
            z.pack_start(k, False, False, 0)
        knoepfe[-1].set_margin_end(10) if knoepfe and knoepfe[-1] else z.set_margin_end(10)

    def satz(self, text):
        m = self.marke(text, 'ph-klein', True)
        m.set_margin_start(12)
        m.set_margin_top(6)
        m.set_margin_bottom(6)
        self.liste.pack_start(Gtk.Separator(), False, False, 0)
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
                           [self.knopf(lambda n=nummer: self.tun(['waehlen'], n), 'ph-rund', 'Anrufen', 'call-start-symbolic')], i == self.wahl)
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
            if self.stand is None:
                self.satz('Lädt …')
            elif not self.stand.get('anrufer'):
                self.satz('Heute hat noch niemand angerufen.')
            anrufer = (self.stand or {}).get('anrufer') or []
            # aufgeklappter Eintrag bleibt zu sehen, auch wenn oben neue Anrufer dazukommen
            ab = max([i - 2 for i, a in enumerate(anrufer) if a.get('id') == self.namen] + [0])
            for a in anrufer if self.alle else anrufer[ab:ab + 3]:
                kennung, patienten = str(a.get('id', '')), [p for p in a.get('patienten') or [] if isinstance(p, dict)]
                hoerer = self.knopf(lambda k=kennung: self.tun(['zurueck', k]), 'ph-rund', 'Zurückrufen', 'call-start-symbolic') if a.get('waehlen') else None
                # Ist der Anrufer selbst der Patient, stehen die Herzen in seiner Zeile; sonst (Pflegeheim, mehrere mit derselben Nummer) steht der Name darunter
                selbst = len(patienten) == 1 and patienten[0].get('name') == a.get('name')
                knoepfe = [hoerer]
                if selbst:
                    knoepfe = self.herzen(kennung, 0, patienten[0]) + knoepfe
                elif len(patienten) > 1:
                    k = self.knopf(lambda k=kennung: self.zeige_namen(k), 'ph-mehrere', '%d %s' % (len(patienten), '▴' if self.namen == kennung else '▾'))
                    k.set_tooltip_text('%d Patienten mit dieser Nummer' % len(patienten))
                    knoepfe = [k] + knoepfe
                self.zeile(str(a.get('name', '')), '%s · %s' % (a.get('zeit', ''), a.get('text', '')), 'ph-klein-rot' if a.get('ton') == 'rot' else 'ph-klein', knoepfe)
                if selbst or (len(patienten) > 1 and self.namen != kennung):
                    continue
                for nr, p in enumerate(patienten):
                    self.person(kennung, nr, p)
        anrufer = (self.stand or {}).get('anrufer') or []
        self.mehrknopf.set_visible(not text and bool((self.stand or {}).get('an')) and len(anrufer) > 3)
        self.mehrknopf.set_label('Weniger ▴' if self.alle else 'Alle %d ▾' % len(anrufer))
        self.liste.show_all()

    def mehr(self):
        self.alle, self.namen = not self.alle, ''
        self.zeichnen()

    def zeige_namen(self, kennung):
        """Klick auf „2 ▾“ klappt die Patienten zu dieser Nummer auf oder zu."""
        self.namen = '' if self.namen == kennung else kennung
        self.zeichnen()

    def person(self, kennung, nr, p):
        """Ein Patient zu dieser Nummer: Name, Geburtsdatum (nur zur Unterscheidung) und seine Herzen."""
        name, geburt = str(p.get('name', '')), ''
        if len(name) > 12 and name[-12:-10] == ', ' and name[-10:].replace('.', '').isdigit():
            name, geburt = name[:-12], name[-10:]
        z = Gtk.Box(spacing=4)
        z.get_style_context().add_class('ph-person')
        m = self.marke(name, 'ph-wer')
        m.set_tooltip_text(name)
        m.set_margin_start(20)
        m.set_margin_top(7)
        m.set_margin_bottom(7)
        z.pack_start(m, True, True, 0)
        if geburt:
            z.pack_start(self.marke(geburt, 'ph-geburt'), False, False, 0)
            z.get_children()[-1].set_ellipsize(0)
        self.rechts(z, self.herzen(kennung, nr, p))
        self.liste.pack_start(z, False, False, 0)

    def herzen(self, kennung, nr, p):
        pruef = str(p.get('pruef', ''))
        return [self.knopf(lambda: self.tun(['akte', kennung, str(nr), pruef]), 'ph-rund', T2MED, HERZROT) if p.get('t2med') else None,
                self.knopf(lambda: self.tun(['praxisherz', kennung, str(nr), pruef]), 'ph-rund', PRAXISHERZ, HERZGRUEN) if p.get('praxisherz') else None]


# ---- Sichtschutz -------------------------------------------------------------------------------------------------------------------
STIL = """
.ph-schutz { background-color: #000000; color: #ffffff; }
.ph-schutz.ph-c { background-color: #12695d; }
.ph-schutz label { color: #ffffff; }
.ph-uhr { font-size: 96px; font-weight: 300; }
.ph-datum { font-size: 24px; }
.ph-schutz .ph-kopf { font-size: 28px; font-weight: 600; margin-top: 28px; }
.ph-zeile { font-size: 20px; }
.ph-meldung { font-size: 16px; color: #fff0ca; }
.ph-schutz .ph-ruf-zeile { font-size: 14px; color: #9fb0ab; }
.ph-schutz.ph-c .ph-ruf-zeile { color: #c9e2dc; }
.ph-schutz .ph-ruf-zeile.ph-ruf-hell { color: #ffffff; font-weight: 600; }
.ph-schutz button { font-size: 16px; padding: 8px 18px; background-image: none; background-color: rgba(255, 255, 255, 0.14);
  border: 1px solid rgba(255, 255, 255, 0.55); border-radius: 10px; box-shadow: none; text-shadow: none; }
.ph-schutz button:hover, .ph-schutz button:focus { background-color: rgba(255, 255, 255, 0.28); }
.ph-schutz entry { font-size: 16px; min-width: 280px; padding: 8px 10px; border-radius: 10px; }
.ph-schutz button.ph-kachel { padding: 0; border-width: 2px; border-radius: 14px; min-width: 154px; min-height: 114px;
  background-color: rgba(0, 0, 0, 0.28); -gtk-icon-shadow: none; }
.ph-schutz button.ph-kachel label { font-size: 18px; }
.ph-schutz button.ph-kachel:hover, .ph-schutz button.ph-kachel:focus { background-color: rgba(255, 255, 255, 0.12); }
"""
# Kacheln: Maße wie in schutz.go (Einheiten), Farben und Striche liefert das Starterprogramm („Kacheln“ in --schutz)
SYMBOL, LUECKE, GRUPPE = 46, 14, 50


def schutz_stil(f, kacheln, rufe=()):
    """Stil der ruhigen Seite; f < 1 = kleiner Bildschirm (Schrift und Maße unter 12 Punkten bleiben). rufe = „Notfall“ und „Leise“ (schutz_ruf.go)."""
    farben = ''.join('.ph-schutz button.ph-k-%s { border-color: #%06x; }\n' % (k['ID'], k['Farbe']) for k in kacheln)
    for k in rufe:
        art = '.ph-schutz button.ph-ruf-' + k['ID']
        farben += (art + ' { padding: 0; border: 2px solid #%06x; border-radius: 14px; background-color: #%06x;'
                   ' -gtk-icon-shadow: none; transition: none; }\n' % (k['Rand'], k['Grund'])
                   + art + ':hover { background-color: mix(#%06x, #ffffff, 0.08); }\n' % k['Grund'] + art + ':focus { border-color: #ffffff; }\n'
                   + art + ' label { color: #%06x; font-size: %dpx; font-weight: 600; }\n' % (k['Schrift'], max(12, round(k['Gr'] * f))))
    return (re.sub(r'(\d+)px', lambda m: '%dpx' % max(min(int(m[1]), 12), round(int(m[1]) * f)), STIL) + farben).encode()


def strich_abstand(s, x, y):
    """Abstand von der Mittellinie eines Strichs, wie schutzAbstand in schutz.go: Linie (5 Werte) oder Bogen (6 Werte)."""
    if len(s) == 6:
        dx, dy = x - s[0], y - s[1]
        if (math.degrees(math.atan2(dy, dx)) - s[3]) % 360 <= s[4] - s[3]:
            return abs(math.hypot(dx, dy) - s[2])
        return min(math.hypot(dx - s[2] * math.cos(math.radians(g)), dy - s[2] * math.sin(math.radians(g))) for g in s[3:5])
    dx, dy = s[2] - s[0], s[3] - s[1]
    t = max(0, min(1, ((x - s[0]) * dx + (y - s[1]) * dy) / (dx * dx + dy * dy)))
    return math.hypot(x - s[0] - t * dx, y - s[1] - t * dy)


def strich_bild(striche, farbe, n):
    """Symbol aus Strichen (24er-Raster), n Bildpunkte groß, glatte Kanten. Gerechnet wie das Herz: braucht kein Zusatzpaket (Cairo für Python fehlt oft)."""
    bild, rgb = bytearray(), [farbe >> 16 & 255, farbe >> 8 & 255, farbe & 255]
    for y in range(n):
        for x in range(n):
            nah = min(strich_abstand(s, (x + .5) * 24 / n, (y + .5) * 24 / n) - s[-1] / 2 for s in striche)
            bild += bytes(rgb + [round(255 * max(0, min(1, .5 - nah * n / 24)))])
    return GdkPixbuf.Pixbuf.new_from_bytes(GLib.Bytes.new(bytes(bild)), GdkPixbuf.Colorspace.RGB, True, 8, n, n, n * 4)


class Schutz:
    def __init__(self):
        self.fenster = []
        self.haupt = None      # das Fenster mit dem Inhalt
        self.frage = None      # Rückfrage „Abmelden“ oder „Herunterfahren“
        self.notruf = None     # Notfallruf (Klasse Notruf): „Notfall“ und „Leise“ oben rechts, seine Fenster darüber
        self.ruf_leer()
        self.seit = 0          # Sichtschutz, der gerade gezeigt wird
        self.weg = 0           # nach der Anmeldung mit Passwort: nicht wieder zeigen, bis der Agent ihn wegnimmt
        self.erledigt = set()  # pause, geht: schon gemerkt
        self.wartet = False
        self.runde = 0
        self.beim_oeffnen = None   # Fenster „Praxisherz“ schließen: keine Namen neben dem Sichtschutz
        self.f = 1.0           # Maß der Seite: kleiner auf kleinen Bildschirmen
        self.stil = Gtk.CssProvider()
        self.stil.load_from_data(schutz_stil(1, []))
        Gtk.StyleContext.add_provider_for_screen(Gdk.Screen.get_default(), self.stil, Gtk.STYLE_PROVIDER_PRIORITY_APPLICATION)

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
        self.ruf_leer()
        if self.frage:
            self.frage.destroy()
        for f in self.fenster:
            f.destroy()
        self.fenster, self.haupt, self.frage, self.seit, self.wartet = [], None, None, 0, False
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
        gruppe = Gtk.WindowGroup()   # ein offener Hinweis des Symbols darf diese Seite nicht sperren
        for i in range(zahl):
            f = Gtk.Window(type=Gtk.WindowType.TOPLEVEL)
            gruppe.add_window(f)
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
            f.connect('window-state-event', self.nicht_verkleinern)
            monitor = anzeige.get_monitor(i)
            if monitor:
                g = monitor.get_geometry()
                f.move(g.x, g.y)
                f.set_default_size(g.width, g.height)
            if i == haupt:
                if monitor:
                    self.f = min(1, g.height / 768, g.width / 742)
                self.fein = monitor.get_scale_factor() if monitor else 1
                self.stil.load_from_data(schutz_stil(self.f, a.get('Kacheln') or [], a.get('Ruf') or []))
                decke = Gtk.Overlay()
                decke.add(self.inhalt(a))
                decke.add_overlay(self.ruf_inhalt(a.get('Ruf') or []))
                f.add(decke)
            f.show_all()
            f.fullscreen_on_monitor(Gdk.Screen.get_default(), i)
            self.fenster.append(f)
        self.anmeldefeld.hide()
        if 'anmelden' in self.knopfliste:   # nie eine Kachel vorwählen: eine Taste soll nichts stempeln
            self.knopfliste['anmelden'].grab_focus()
        else:
            self.fenster[haupt].set_focus(None)
        self.haupt, self.grund = self.fenster[haupt], '#12695d' if a.get('Aussehen') == 'c' else '#000000'
        self.haupt.present()
        if self.notruf:   # läuft schon ein Ruf, gleich wieder darüber
            self.notruf.zeigen(self.notruf.v)

    @staticmethod
    def nicht_verkleinern(f, e):
        """Verkleinert (Taste der Fensterverwaltung oder über ein Hinweisfenster), läge der Schreibtisch offen: gleich zurückholen."""
        if e.new_window_state & Gdk.WindowState.ICONIFIED:
            f.deiconify()
            f.present()
        return False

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
        self.knopfliste, self.gruppen = {}, {}
        kacheln = Gtk.Box(orientation=Gtk.Orientation.HORIZONTAL, spacing=round(GRUPPE * self.f))
        kacheln.set_halign(Gtk.Align.CENTER)
        tun = {'pause': lambda: self.stempeln('pause'), 'geht': lambda: self.stempeln('geht'),
               'abmelden': lambda: self.sitzung('abmelden', 'Von diesem PC abmelden?'), 'aus': lambda: self.sitzung('aus', 'Diesen PC herunterfahren?')}
        for k in a.get('Kacheln') or []:   # Arbeitszeit und PC mit einer größeren Lücke dazwischen
            if k['Gruppe'] not in self.gruppen:
                self.gruppen[k['Gruppe']] = Gtk.Box(orientation=Gtk.Orientation.HORIZONTAL, spacing=round(LUECKE * self.f))
                kacheln.pack_start(self.gruppen[k['Gruppe']], False, False, 0)
            self.gruppen[k['Gruppe']].pack_start(self.kachel(k, tun[k['ID']]), False, False, 0)
        kasten.pack_start(kacheln, False, False, 6)
        if a.get('Anmelden'):
            self.knopfliste['anmelden'] = Gtk.Button(label='Ohne Karte anmelden')
            self.knopfliste['anmelden'].set_halign(Gtk.Align.CENTER)
            self.knopfliste['anmelden'].connect('clicked', lambda _b: self.anmelden_zeigen())
            kasten.pack_start(self.knopfliste['anmelden'], False, False, 0)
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

    def kachel(self, art, aktion):
        """Große Schaltfläche in ihrer Farbe: Symbol, darunter der Text; die ganze Kachel ist der Knopf."""
        n = round(SYMBOL * self.f)
        bild = Gtk.Image.new_from_gicon(strich_bild(art['Striche'], art['Farbe'], n * self.fein), Gtk.IconSize.DIALOG)
        bild.set_pixel_size(n)
        innen = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=round(10 * self.f))
        innen.set_valign(Gtk.Align.CENTER)
        innen.pack_start(bild, False, False, 0)
        innen.pack_start(Gtk.Label(label=art['Text']), False, False, 0)
        k = Gtk.Button()
        k.set_focus_on_click(False)   # sonst bliebe die Kachel nach dem Klick hell wie unter der Maus
        k.add(innen)
        k.get_accessible().set_name(art['Text'])
        k.get_style_context().add_class('ph-kachel')
        k.get_style_context().add_class('ph-k-' + art['ID'])
        k.connect('clicked', lambda _b: aktion())
        k.connect('realize', lambda b: b.get_event_window().set_cursor(Gdk.Cursor.new_from_name(b.get_display(), 'pointer')))
        self.knopfliste[art['ID']] = k
        return k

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
                for g in self.gruppen.values():   # leere Gruppe weg, sonst bliebe die Lücke
                    g.set_visible(any(k.get_visible() for k in g.get_children()))
            return False
        im_hintergrund(['--schutz-stempel', art], fertig)

    def sitzung(self, was, frage):
        """Rückfrage in einem eigenen Fenster, das die Seite nicht sperrt: Rufen geht auch jetzt."""
        if self.frage:
            self.frage.present()
            return
        d = self.frage = Gtk.MessageDialog(transient_for=self.haupt, message_type=Gtk.MessageType.QUESTION, buttons=Gtk.ButtonsType.OK_CANCEL, text=frage)
        d.format_secondary_text('Nicht gespeicherte Arbeit kann verloren gehen.')
        d.set_keep_above(True)
        d.set_decorated(False)   # ohne „Verkleinern“: Das nähme die Seite dahinter mit

        def fertig(code, text):
            if code != 0 and self.fenster:
                self.meldung.set_text(text or 'Nicht möglich.')
            return False

        def antwort(_d, wahl):
            self.frage = None
            d.destroy()
            if wahl == Gtk.ResponseType.OK:
                im_hintergrund(['--schutz-knopf', was], fertig)
        d.connect('response', antwort)
        d.show_all()

    # ---- „Notfall“ und „Leise“ (schutz_ruf.go): eine Sekunde halten, mit Maus, Finger oder Leertaste/Eingabe auf dem gewählten Knopf ----
    HALTEN, DAUER, SCHUB = '1 Sekunde halten', 1.0, 0.1     # SCHUB: Stockt das Programm, zählt die verlorene Zeit nicht als Halten

    def ruf_leer(self):
        self.rufe, self.ruf_kasten, self.ruf_zeile = {}, None, None
        self.ruf_raum, self.ruf_text, self.ruf_bis = '', '', 0.0
        self.haelt, self.stand, self.zuletzt, self.taste = '', 0.0, 0.0, False

    def ruf_inhalt(self, arten):
        k = self.ruf_kasten = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=round(6 * self.f))
        k.set_halign(Gtk.Align.END)
        k.set_valign(Gtk.Align.START)
        k.set_margin_top(round(28 * self.f))
        k.set_margin_end(round(28 * self.f))
        reihe = Gtk.Box(spacing=round(12 * self.f))
        reihe.set_halign(Gtk.Align.END)
        for art in reversed(arten):     # „Notfall“ steht ganz rechts
            reihe.pack_start(self.ruf_knopf(art), False, False, 0)
        self.ruf_zeile = Gtk.Label()
        self.ruf_zeile.set_xalign(1)
        self.ruf_zeile.set_halign(Gtk.Align.END)
        self.ruf_zeile.set_max_width_chars(55)
        self.ruf_zeile.set_ellipsize(3)
        self.ruf_zeile.get_style_context().add_class('ph-ruf-zeile')
        k.pack_start(reihe, False, False, 0)
        k.pack_start(self.ruf_zeile, False, False, 0)
        k.show_all()
        k.set_no_show_all(True)
        k.hide()     # bis der Notfallruf sagt, dass hier gerufen werden kann
        return k

    def ruf_knopf(self, art):
        innen = Gtk.Box(spacing=round(8 * self.f))
        innen.set_halign(Gtk.Align.CENTER)
        if art.get('Striche'):
            n = round(23 * self.f)
            bild = Gtk.Image.new_from_gicon(strich_bild(art['Striche'], art['Schrift'], n * self.fein), Gtk.IconSize.DIALOG)
            bild.set_pixel_size(n)
            innen.pack_start(bild, False, False, 0)
        innen.pack_start(Gtk.Label(label=art['Text']), False, False, 0)
        k = Gtk.Button()
        k.add(innen)
        k.set_size_request(round(art['W'] * self.f), round(art['H'] * self.f))
        k.get_accessible().set_name(art['Text'] + ', ' + self.HALTEN)
        k.get_style_context().add_class('ph-ruf-' + art['ID'])
        k.voll, k.fuellung = art['Voll'], Gtk.CssProvider()
        k.get_style_context().add_provider(k.fuellung, Gtk.STYLE_PROVIDER_PRIORITY_USER)
        k.add_events(Gdk.EventMask.TOUCH_MASK)
        k.connect('event', self.ruf_ereignis, art['ID'])
        k.connect('clicked', lambda _k: self.ruf_hinweis())     # Klick ohne Halten (Vorlesehilfe)
        k.connect('realize', lambda b: b.get_event_window().set_cursor(Gdk.Cursor.new_from_name(b.get_display(), 'pointer')))
        self.rufe[art['ID']] = k
        return k

    def ruf_ereignis(self, knopf, e, wer):
        art, t = e.type, Gdk.EventType
        if art in (t.KEY_PRESS, t.KEY_RELEASE):
            if e.key.keyval not in (Gdk.KEY_space, Gdk.KEY_Return, Gdk.KEY_KP_Enter):
                return False
            if art == t.KEY_RELEASE:
                self.taste = False
                self.ruf_los()
            elif not self.taste:     # eine gehaltene Taste meldet sich immer wieder
                self.taste = True
                self.ruf_druck(wer)
            return True
        if art == t.TOUCH_BEGIN or (art == t.BUTTON_PRESS and e.button.button == 1):
            self.ruf_druck(wer)
        elif art in (t.BUTTON_RELEASE, t.TOUCH_END, t.TOUCH_CANCEL, t.GRAB_BROKEN):
            self.ruf_los()
        elif art == t.TOUCH_UPDATE:
            if not (0 <= e.touch.x < knopf.get_allocated_width() and 0 <= e.touch.y < knopf.get_allocated_height()):
                self.ruf_los()
        elif art in (t.LEAVE_NOTIFY, t.UNMAP) or (art == t.FOCUS_CHANGE and not e.focus_change.in_ and self.taste):
            self.taste = False
            self.ruf_los()
            return False
        return art in (t.BUTTON_PRESS, t._2BUTTON_PRESS, t._3BUTTON_PRESS, t.BUTTON_RELEASE, t.TOUCH_BEGIN, t.TOUCH_UPDATE, t.TOUCH_END, t.TOUCH_CANCEL)

    def ruf_druck(self, wer):
        if self.haelt:     # ein zweiter Finger beginnt nicht von vorn
            return
        self.haelt, self.stand, self.zuletzt = wer, 0.0, time.monotonic()
        GLib.timeout_add(40, self.ruf_takt, wer)

    def ruf_los(self):
        """Losgelassen, verlassen oder verloren: Es wird nicht gerufen."""
        if self.haelt:
            self.ruf_fuellen(0)
            self.haelt = ''
            self.ruf_hinweis()

    def ruf_hinweis(self):
        self.ruf_text, self.ruf_bis = self.HALTEN, time.monotonic() + 3
        self.ruf_schreiben()
        GLib.timeout_add(3100, self.ruf_schreiben)

    def ruf_takt(self, wer):
        if self.haelt != wer:
            return False
        jetzt = time.monotonic()
        self.stand += max(0, min(jetzt - self.zuletzt, self.SCHUB))
        self.zuletzt = jetzt
        if self.stand < self.DAUER:
            self.ruf_fuellen(self.stand / self.DAUER)
            return True
        self.ruf_fuellen(0)
        self.haelt, self.ruf_text = '', ''
        if wer == 'laut':     # der leise Ruf zeigt hier nichts, nur den grünen Punkt
            self.ruf_text, self.ruf_bis = 'Ruf geht hinaus …', jetzt + 8
        self.ruf_schreiben()
        self.notruf.tun(wer)
        return False

    def ruf_fuellen(self, anteil):
        k = self.rufe.get(self.haelt)
        if k:
            k.fuellung.load_from_data(('* { background-image: linear-gradient(to right, #%06x %.1f%%, rgba(0, 0, 0, 0) %.1f%%); }' % (k.voll, 100 * anteil, 100 * anteil)
                                       if anteil else '').encode())

    def ruf_schreiben(self):
        if self.ruf_zeile is not None:
            hell = bool(self.ruf_text) and time.monotonic() < self.ruf_bis
            stil = self.ruf_zeile.get_style_context()
            (stil.add_class if hell else stil.remove_class)('ph-ruf-hell')
            self.ruf_zeile.set_text(self.ruf_text if hell and self.ruf_text != self.HALTEN else self.HALTEN + ' · ' + self.ruf_raum)
        return False

    def ruf_zeigen(self, v, antwort=False):
        """Stand des Notfallrufs: Die Knöpfe gibt es nur, wenn er eingeschaltet und der Raum bekannt ist."""
        if antwort and self.ruf_text != self.HALTEN:     # das Fenster des Notfallrufs zeigt die Antwort
            self.ruf_text = ''
        if self.ruf_kasten is None:
            return
        self.ruf_raum = str(v.get('Raum') or '') if v.get('An') and self.rufe else ''
        if not self.ruf_raum:
            self.ruf_los()
        self.ruf_kasten.set_visible(bool(self.ruf_raum))
        self.ruf_schreiben()


# ---- Fenster „Anruf“: Akte des Anrufers öffnen ------------------------------------------------------------------------------------
def anruf_norm(text):
    text = text.lower().replace('ä', 'ae').replace('ö', 'oe').replace('ü', 'ue').replace('ß', 'ss')
    return ''.join(c for c in unicodedata.normalize('NFD', text) if not '\u0300' <= c <= '\u036f')


def anruf_wartet(d):
    """Zeile neben einem anderen Gespräch an diesem Rechner. Gleich WartetZeile in anruf.go."""
    if d['telefon'] or not d['zeile']:
        return d['zeile']
    return 'Wartet: ' + (d['patienten'][0][0].partition(' · geb. ')[0] if len(d['patienten']) == 1 else re.sub('^Anruf (von|–) ', '', d['titel']))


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


class Ton:
    """Telefon im Agent: Das Programm am Symbol schreibt nur die Lage mit einer laufenden Nummer in eine Datei; ändert sie sich, fragt diese Klasse
    nach dem Stand (Namen und Nummern bleiben im Speicher)."""

    def __init__(self, geaendert):
        self.stand, self.n, self.laeuft, self.geaendert = {}, None, False, geaendert

    def tick(self):
        if not TON or self.laeuft:
            return True
        try:
            with open(TON, encoding='utf-8') as f:
                n = json.loads(f.read(200)).get('n')
        except (OSError, ValueError, AttributeError):
            return True
        if n != self.n:
            self.laeuft = True

            def fertig(r):
                self.laeuft = False
                self.n = n
                self.stand = r if r.get('ok') else {}
                self.geaendert()
            self.fragen(['stand'], fertig)
        return True

    def fragen(self, args, fertig, eingabe=None):
        def angekommen(_code, text):
            try:
                r = json.loads(text or '{}')
            except ValueError:
                r = {}
            fertig(r if isinstance(r, dict) else {})
            return False
        im_hintergrund(['--telefon', 'ton'] + args, angekommen, eingabe)


def ton_dauer(g):
    s = max(0, int(time.time()) - g.get('seit', 0))
    return '%d:%02d:%02d' % (s // 3600, s // 60 % 60, s % 60) if s >= 3600 else '%d:%02d' % (s // 60, s % 60)


# Auswahl der Geräte im Fenster am Symbol. Gleich tonArten in fenster.go.
TON_ARTEN = (('mik', 'Mikrofon'), ('hoer', 'Lautsprecher'), ('kling', 'Klingeln'))


def ton_satz(g, lage):
    """Zeile unter dem Namen."""
    if g.get('getrennt'):
        return 'Headset getrennt – der Ton ist aus'
    if g.get('rueckfrage'):
        return ('Rückfrage mit ' if g['rueckfrage'] == 'gespraech' else 'Rückfrage: ruft ') + g.get('rueckfrage_name', '')
    if lage == 'gespraech':
        return ('Gehalten · ' if g.get('gehalten') else 'Stumm · ' if g.get('stumm') else '') + ton_dauer(g)
    return 'Wird verbunden …' if g.get('annehmend') else 'klingelt an diesem Rechner' if lage == 'klingelt' else 'Wählt …'


ANRUF_BREITE = 264        # gleich anrufWeite in anruf.go und ANRUF_B in symbol-macos.js
# Fenster „Anruf“ (Wahl des Nutzers 23.12.2026: Entwurf A): schmale Karte, runde Knöpfe mit Zeichen; was einer tut, sagt die Sprechblase.
ANRUF_STIL = b"""
.ph-anruf { background-color: #ffffff; border: 1px solid #cfd9d5; }
.ph-anruf .ph-a-name { font-weight: bold; font-size: 15px; color: #1d2b28; }
.ph-anruf .ph-a-klein { font-size: 12px; color: #5c6e69; }
.ph-anruf button.ph-a-rund { border-radius: 999px; min-width: 36px; min-height: 36px; padding: 0; background-image: none; background-color: #ffffff;
  border: 1px solid #cfd9d5; color: #315f53; box-shadow: none; }
.ph-anruf button.ph-a-rund.klein { min-width: 28px; min-height: 28px; }
.ph-anruf button.ph-a-rund.winzig { min-width: 24px; min-height: 24px; }
.ph-anruf button.ph-a-rund.gruen { background-color: #12695d; border-color: #12695d; color: #ffffff; }
.ph-anruf button.ph-a-rund.rot { background-color: #c0392b; border-color: #c0392b; color: #ffffff; }
.ph-anruf button.ph-a-rund.an { background-color: #dcebe5; border-color: #12695d; color: #12695d; }
.ph-anruf button.ph-a-rund:hover { background-color: #bfe0d2; border-color: #bfe0d2; }
.ph-anruf button.ph-a-rund.gruen:hover { background-color: #0e544a; border-color: #0e544a; }
.ph-anruf button.ph-a-rund.rot:hover { background-color: #992d22; border-color: #992d22; }
"""
ANRUF_BILDER = {'hoerer': 'call-start-symbolic', 'auflegen': 'call-stop-symbolic', 'mikro': 'audio-input-microphone-symbolic',
                'pause': 'media-playback-pause-symbolic', 'verbinden': 'mail-forward-symbolic', 'tasten': 'input-dialpad-symbolic',
                'zu': 'window-close-symbolic'}


class Anruf:
    """Klingelt das Telefon dieses Arbeitsplatzes, legt der Agent anruf.json ab (nur Anzeigetexte): Patienten zur Nummer und am Tischtelefon
    dessen Lage (Annehmen, Ablehnen, Auflegen). Das Fenster erscheint rechts unten, nimmt der laufenden Arbeit nicht den Fokus (nur die Liste
    mit Suchfeld bekommt ihn nach dem Klick auf „Alle anzeigen“) und verschwindet, wenn der Anruf endet."""

    DIREKT, MAX = 3, 50    # gleich AnrufDirekt und AnrufMax in anruf.go

    def __init__(self, ton=None):
        self.ton = ton      # Telefon im Agent (Klasse Ton): dessen Gespräch steht im selben Fenster
        self.teil, self.telefone, self.meldung, self.satz = '', None, '', None   # aufgeklappt: tasten | verbinden
        self.fenster = None
        self.kennung = ''   # gerade angezeigt
        self.weg = ''       # geschlossen oder Akte gewählt: dieser Anruf erscheint nicht wieder
        self.daten = None
        self.alle, self.such, self.wahl = False, '', -1
        self.laeuft = False   # Annehmen, Ablehnen oder Auflegen unterwegs
        anbieter = Gtk.CssProvider()
        anbieter.load_from_data(ANRUF_STIL)
        Gtk.StyleContext.add_provider_for_screen(Gdk.Screen.get_default(), anbieter, Gtk.STYLE_PROVIDER_PRIORITY_APPLICATION)

    def lesen(self):
        """Geprüfter Inhalt von anruf.json: {kennung, titel, patienten [(text, t2med, praxisherz)], server, telefon {lage, annehmen}|None, zeile} oder None."""
        try:
            with open(os.path.join(DATEN, 'anruf.json'), encoding='utf-8') as f:
                d = json.loads(f.read(65536))
            kennung, patienten = d.get('kennung'), d.get('patienten')
            t2med = d.get('t2med') if isinstance(d.get('t2med'), list) else []
            t = d.get('telefon')
            t = {'lage': t['lage'], 'annehmen': t.get('annehmen') is True} if isinstance(t, dict) and t.get('lage') in ('klingelt', 'gespraech') else None
            zeile = str(d.get('zeile') or '')[:120]
            if (isinstance(kennung, str) and len(kennung) == 16 and all(c in '0123456789abcdef' for c in kennung) and isinstance(patienten, list)
                    and (0 if t or zeile else 1) <= len(patienten) <= self.MAX and all(isinstance(p, str) and 0 < len(p) <= 120 for p in patienten)):
                return {'kennung': kennung, 'titel': str(d.get('titel') or 'Anruf')[:120], 'server': d.get('server') is True, 'telefon': t, 'zeile': zeile,
                        'patienten': [(p, nr >= len(t2med) or t2med[nr] is True, d.get('praxisherz') is True) for nr, p in enumerate(patienten)]}
        except (OSError, ValueError, TypeError, AttributeError):
            pass
        return None

    def schliessen(self):
        if self.fenster is not None:
            self.fenster.destroy()
        self.fenster, self.kennung, self.daten = None, '', None
        self.alle, self.such, self.wahl = False, '', -1
        self.teil, self.telefone, self.meldung, self.satz = '', None, '', None

    def mit_ton(self, d):
        """Gespräch an diesem Rechner: Knöpfe kommen vom Agent, die Patienten zur Nummer weiter aus anruf.json."""
        s = self.ton.stand if self.ton else {}
        g = s.get('gespraech')
        if g:
            wartet = bool(d and d['zeile'] and not d['telefon'])     # dieser Anrufer steht in der Warteschlange, das Gespräch ist ein anderes
            da = bool(d) and g.get('richtung') != 'aus' and not wartet
            return {'kennung': 'ton-' + g['id'], 'titel': g.get('name') or g.get('nummer') or 'Unbekannte Nummer', 'server': da and d['server'], 'telefon': None,
                    'patienten': d['patienten'] if da else [], 'ton': g, 'lage': s.get('lage'), 'anruf': d['kennung'] if d and not wartet else '',
                    'zeile': anruf_wartet(d) if d else ''}
        if self.daten and self.daten.get('ton') is not None:   # Gespräch zu Ende: „Besetzt“ und Ähnliches bleibt kurz stehen
            if d and (d['telefon'] or not d['zeile']):
                self.weg = d['kennung']
            if s.get('text'):
                return {**self.daten, 'ton': {}, 'ende': s['text'], 'patienten': [], 'zeile': ''}
            return None if d is None else d
        return d

    def tick(self):
        d = self.mit_ton(self.lesen())
        if d is None:
            self.weg = ''
            self.schliessen()
        elif d['kennung'] == self.weg:
            self.schliessen()
        elif d['kennung'] != self.kennung:
            self.schliessen()
            self.oeffnen(d)
        elif d != self.daten:   # z. B. angenommen: andere Knöpfe
            self.daten, self.meldung = d, ''
            self.zeichnen()
        elif self.satz is not None and d.get('ton'):
            self.satz.set_text(ton_satz(d['ton'], d['lage']))
        return True

    def zu(self):
        if self.daten.get('ton'):
            return              # läuft noch: erst auflegen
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
        if not self.daten['telefon'] and self.daten.get('ton') is None:
            self.zu()

    def nummer(self):
        """Kennung des Anrufs beim Server (für die Herzen)."""
        return self.daten.get('anruf') or self.kennung

    def akte(self, nr):
        if self.daten['server']:
            self.fragen('akte', self.nummer(), str(nr))
        else:
            lauf(['--anruf-wahl', self.nummer(), str(nr)])
        self.gewaehlt()

    def praxisherz(self, nr):
        self.fragen('praxisherz', self.nummer(), str(nr))
        self.gewaehlt()

    def leitung(self, was):
        if not self.laeuft:   # Doppelklick: ein Auftrag
            self.laeuft = True
            self.fragen('telefon', self.kennung, was)

    # ---- Gespräch an diesem Rechner (ton.go) ----
    def tun(self, was, **mehr):
        def fertig(r):
            self.laeuft = False
            if self.fenster is not None and self.daten.get('ton') is not None:
                self.meldung = '' if r.get('ok') else r.get('text') or 'Das hat nicht geklappt.'
                self.zeichnen()
        if not self.laeuft:
            self.laeuft = True
            self.ton.fragen(['tun'], fertig, json.dumps({'was': was, 'gespraech': self.daten['ton'].get('id', ''), **mehr}))

    def klappen(self, teil):
        self.teil = '' if self.teil == teil else teil
        self.telefone, self.meldung = None, ''
        if self.teil == 'verbinden':
            def fertig(r):
                if self.fenster is not None and self.teil == 'verbinden':
                    self.telefone = r.get('telefone') or []
                    self.meldung = '' if r.get('ok') else r.get('text') or ''
                    self.zeichnen()
            self.ton.fragen(['telefone'], fertig)
        self.zeichnen()

    def ton_zeichnen(self, kasten):
        g, lage = self.daten['ton'], self.daten['lage']
        if not g:
            kasten.pack_start(self.text(self.daten['ende'], klein=True), False, False, 0)
            return
        self.satz = self.text(ton_satz(g, lage), klein=True)
        kasten.pack_start(self.satz, False, False, 0)
        if g.get('getrennt'):      # nie von selbst laut
            k = self.knopf('Über Lautsprecher weiter', lambda: self.tun('weiter'))
            k.set_margin_top(8)
            kasten.pack_start(k, False, False, 0)
        ruhig = lage == 'gespraech' and not g.get('rueckfrage')
        an = lambda ja: 'an' if ja else ''   # noqa: E731
        zeile = Gtk.Box(spacing=8)
        zeile.set_margin_top(8)
        if lage == 'klingelt':
            if not g.get('annehmend'):
                zeile.pack_start(self.rund('Annehmen', 'hoerer', lambda: self.tun('annehmen'), 'gruen'), False, False, 0)
                zeile.pack_start(self.rund('Ablehnen', 'auflegen', lambda: self.tun('ablehnen'), 'rot'), False, False, 0)
        elif g.get('rueckfrage'):    # seltene Schritte der Rückfrage: mit Worten, untereinander
            zeile = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=4)
            zeile.set_margin_top(8)
            if g['rueckfrage'] == 'gespraech':
                zeile.pack_start(self.knopf('Jetzt verbinden', lambda: self.tun('verbinden', wie='fertig')), False, False, 0)
            zeile.pack_start(self.knopf('Zurück zum Anrufer', lambda: self.tun('verbinden', wie='zurueck')), False, False, 0)
        else:
            zeile.pack_start(self.rund('Auflegen', 'auflegen', lambda: self.tun('auflegen'), 'rot'), False, False, 0)
            if ruhig:
                zeile.pack_start(self.rund('Stumm', 'mikro', lambda: self.tun('stumm', an=not g.get('stumm')), an(g.get('stumm'))), False, False, 0)
                zeile.pack_start(self.rund('Halten', 'pause', lambda: self.tun('halten', an=not g.get('gehalten')), an(g.get('gehalten'))), False, False, 0)
                zeile.pack_start(self.rund('Verbinden', 'verbinden', lambda: self.klappen('verbinden'), an(self.teil == 'verbinden')), False, False, 0)
                zeile.pack_start(self.rund('Tasten', 'tasten', lambda: self.klappen('tasten'), an(self.teil == 'tasten')), False, False, 0)
        kasten.pack_start(zeile, False, False, 0)
        if ruhig and self.teil == 'tasten':
            gitter = Gtk.Grid(row_spacing=4, column_spacing=6)
            gitter.set_margin_top(8)
            for i, z in enumerate('123456789*0#'):
                k = self.knopf(z, lambda t=z: self.tun('taste', taste=t))
                k.set_size_request(76, 30)
                gitter.attach(k, i % 3, i // 3, 1, 1)
            kasten.pack_start(gitter, False, False, 0)
        if ruhig and self.teil == 'verbinden':
            if not self.telefone:
                kasten.pack_start(self.text('Telefone werden geholt …' if self.telefone is None else 'Kein weiteres Telefon eingerichtet.', klein=True), False, False, 6)
            liste = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=4)
            liste.set_margin_top(8)
            for z in self.telefone or []:
                reihe = Gtk.Box(spacing=4)
                frei = z.get('frei')
                reihe.pack_start(self.text(('● ' if frei else '○ ') + z['name'] + ('' if frei else ' – besetzt oder aus'), klein=not frei), True, True, 0)
                for titel, wie, bild in (('Verbinden', 'direkt', 'verbinden'), ('Erst fragen', 'ankuendigen', 'hoerer')) if z.get('frei') else ():
                    reihe.pack_start(self.rund(titel, bild, lambda n=z['nummer'], w=wie: self.tun('verbinden', wie=w, nummer=n), '', 'klein'), False, False, 0)
                liste.pack_start(reihe, False, False, 0)
            if len(self.telefone or []) > 6:
                rolle = Gtk.ScrolledWindow()
                rolle.set_policy(Gtk.PolicyType.NEVER, Gtk.PolicyType.AUTOMATIC)
                rolle.set_size_request(-1, 200)
                rolle.add(liste)
                liste = rolle
            kasten.pack_start(liste, False, False, 0)
        if self.meldung:
            m = self.text(self.meldung, klein=True)
            m.set_ellipsize(0)
            m.set_line_wrap(True)
            m.set_max_width_chars(34)
            m.set_margin_top(8)
            kasten.pack_start(m, False, False, 0)

    def oeffnen(self, daten):
        self.kennung, self.daten = daten['kennung'], daten
        f = Gtk.Window(type=Gtk.WindowType.TOPLEVEL)
        f.set_title('Anruf – Praxisherz')
        f.set_decorated(False)      # schmale Karte ohne Titelleiste
        f.set_keep_above(True)
        f.set_accept_focus(False)
        f.set_focus_on_map(False)
        f.set_skip_taskbar_hint(True)
        f.set_resizable(False)
        f.get_style_context().add_class('ph-anruf')
        f.connect('delete-event', lambda *_: self.zu() or True)
        self.fenster = f
        self.zeichnen()

    @staticmethod
    def text(inhalt, fett=False, klein=False):
        m = Gtk.Label()
        m.set_text(inhalt)
        if fett or klein:
            m.get_style_context().add_class('ph-a-name' if fett else 'ph-a-klein')
        m.set_xalign(0)
        m.set_ellipsize(2)         # in der Mitte kürzen: hinten steht das Geburtsdatum
        m.set_max_width_chars(1)
        return m

    @staticmethod
    def knopf(titel, tun):
        k = Gtk.Button(label=titel)
        k.connect('clicked', lambda _b: tun())
        return k

    @staticmethod
    def rund(titel, bild, tun, stil='', groesse=''):
        """Runder Knopf mit Zeichen; bild: Name aus ANRUF_BILDER oder Farbe eines Herzens. Der Titel steht in der Sprechblase."""
        k = Gtk.Button()
        k.add(Telefon.herz(None, bild) if isinstance(bild, tuple) else Gtk.Image.new_from_icon_name(ANRUF_BILDER[bild], Gtk.IconSize.MENU if groesse else Gtk.IconSize.BUTTON))
        k.set_tooltip_text(titel)
        k.get_accessible().set_name(titel)
        for klasse in ('ph-a-rund', stil, groesse):
            if klasse:
                k.get_style_context().add_class(klasse)
        k.set_valign(Gtk.Align.CENTER)
        k.set_halign(Gtk.Align.CENTER)
        k.connect('clicked', lambda _b: tun())
        return k

    def herzen(self, zeile, nr, t2med, praxisherz, groesse='klein'):
        """Rotes Herz = in T2med öffnen, grünes = in Praxisherz öffnen; nr: Stelle des Patienten oder Funktion, die sie liefert."""
        stelle = nr if callable(nr) else (lambda: nr)
        aus = []
        for geht, titel, farbe, tun in ((t2med, T2MED, HERZROT, self.akte), (praxisherz, PRAXISHERZ, HERZGRUEN, self.praxisherz)):
            if geht:
                aus.append(self.rund(titel, farbe, lambda w=tun: stelle() >= 0 and w(stelle()), '', groesse))
                zeile.pack_start(aus[-1], False, False, 0)
            else:
                aus.append(None)
        return aus

    def zeichnen(self):
        f, d = self.fenster, self.daten
        if f.get_child():
            f.get_child().destroy()
        aussen = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=0)
        kasten = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=0)
        for seite in ('top', 'bottom', 'start', 'end'):
            getattr(kasten, 'set_margin_' + seite)(12)
        kopf = Gtk.Box(spacing=6)
        kopf.pack_start(self.text(d['titel'], fett=True), True, True, 0)
        if not d.get('ton'):     # laufendes Gespräch: erst auflegen
            kopf.pack_start(self.rund('Schließen', 'zu', self.zu, '', 'winzig'), False, False, 0)
        kasten.pack_start(kopf, False, False, 0)
        self.satz = None
        if d['zeile']:
            kasten.pack_start(self.text(d['zeile'], klein=True), False, False, 2)
        if d.get('ton') is not None:
            self.ton_zeichnen(kasten)
        t = d['telefon']
        if t:
            zeile = Gtk.Box(spacing=8)
            zeile.set_margin_top(8)
            for titel, was in ([('Auflegen', 'auflegen')] if t['lage'] == 'gespraech' else ([('Annehmen', 'annehmen')] if t['annehmen'] else []) + [('Ablehnen', 'ablehnen')]):
                ja = was == 'annehmen'
                zeile.pack_start(self.rund(titel, 'hoerer' if ja else 'auflegen', lambda w=was: self.leitung(w), 'gruen' if ja else 'rot'), False, False, 0)
            if t['lage'] == 'klingelt' and not t['annehmen']:
                zeile.pack_start(self.text('Am Telefon abheben.', klein=True), True, True, 0)
            kasten.pack_start(zeile, False, False, 0)
        aussen.pack_start(kasten, False, False, 0)
        lang = len(d['patienten']) > self.DIREKT
        self.feld = None

        def abschnitt():
            aussen.pack_start(Gtk.Separator(), False, False, 0)
            b = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=6)
            for seite, breit in (('top', 7), ('bottom', 7), ('start', 12), ('end', 12)):
                getattr(b, 'set_margin_' + seite)(breit)
            aussen.pack_start(b, False, False, 0)
            return b
        if lang and self.alle:
            self.liste_zeichnen(abschnitt())
        else:
            for nr, (text, t2med, praxisherz) in enumerate(d['patienten'][:self.DIREKT]):
                name, _, geburt = text.partition(' · geb. ')
                zeile = Gtk.Box(spacing=4)
                links = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=0)
                links.set_valign(Gtk.Align.CENTER)
                links.pack_start(self.text(name), False, False, 0)
                if geburt:
                    links.pack_start(self.text('geb. ' + geburt, klein=True), False, False, 0)
                zeile.pack_start(links, True, True, 0)
                self.herzen(zeile, nr, t2med, praxisherz)
                b = abschnitt()
                b.set_spacing(0)
                b.pack_start(zeile, False, False, 0)
            if lang:
                k = self.knopf(f'Alle anzeigen ({len(d["patienten"])})', self.alle_zeigen)
                k.set_halign(Gtk.Align.START)
                abschnitt().pack_start(k, False, False, 0)
        aussen.set_size_request(ANRUF_BREITE, -1)
        f.add(aussen)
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
            breite = max(f.get_preferred_width()[1], ANRUF_BREITE)
            hoehe = f.get_preferred_height()[1]
            f.move(g.x + g.width - breite - 16, g.y + g.height - hoehe - 16)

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
        self.rolle.set_size_request(-1, 180)
        self.rolle.add(self.liste)
        kasten.pack_start(self.rolle, False, False, 0)
        zeile = Gtk.Box(spacing=4)
        zeile.pack_start(self.text('Gewählten öffnen', klein=True), True, True, 0)
        self.knopf_akte, self.knopf_ph = self.herzen(zeile, lambda: self.wahl, True, any(p for _x, _t, p in self.daten['patienten']), '')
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


# ---- Notfallruf (notruf.go) ----------------------------------------------------------------------------------------------------------
class Notruf:
    """Läuft ein Ruf, steht er in notruf.json (vom Agent, alle 2 Sekunden). Was zu sehen ist, sagt „--notruf“ als fertige Teile mit Lage und
    Farbe: großes Fenster mit Ton (Notfall), kleines rechts unten (leise, Probealarm, eigener Ruf), grüner Punkt (eigener leiser Ruf). Die
    Fenster nehmen der laufenden Arbeit nicht die Tastatur und liegen auch über dem Sichtschutz."""

    SPIELER = ('pw-play', 'paplay', 'aplay')
    TITEL = 'Notfallruf'

    def __init__(self, schutz, anruf=None):
        self.schutz, self.anruf = schutz, anruf
        self.v = {}
        self.roh, self.runde, self.nach = None, 0, 0.0
        self.fenster, self.bild = {}, {}     # gross | klein | punkt
        self.gemeldet = set()                # diese Rufe weiß der Server schon als gezeigt
        self.war_gesperrt = False
        self.laeuft = False
        self.klang, self.spieler = None, None
        self.stile = {}

    def tick(self):
        try:
            with open(os.path.join(DATEN, 'notruf.json'), 'rb') as f:
                roh = f.read(262144)
        except OSError:
            roh = b''
        self.runde += 1
        laufend = b'"id"' in roh or time.monotonic() < self.nach or self.v.get('Gross') or self.v.get('Klein')     # auch ein Fehler von vor dem Neustart läuft ab
        if roh != self.roh or (laufend and self.runde % 2 == 0):     # Uhr und Ende des Rufs: jede Sekunde nachsehen
            self.roh = roh
            _, text = lauf(['--notruf'], frist=10)
            self.zeigen(self.lesen(text))
        self.spielen()
        return True

    @staticmethod
    def lesen(text):
        try:
            v = json.loads(text or '{}')
        except ValueError:
            v = {}
        return v if isinstance(v, dict) else {}

    def tun(self, aktion):
        """Klick: Der Ruf selbst wartet nie auf einen anderen Auftrag."""
        if self.laeuft and aktion not in ('laut', 'leise'):
            return
        self.laeuft = True

        def fertig(_code, text):
            self.laeuft = False
            self.nach = time.monotonic() + 62     # Antwort, Fehler und „Rückgängig“ laufen ab
            v = self.lesen(text)
            self.schutz.ruf_zeigen(v or self.v, True)
            if v:
                self.zeigen(v)
            else:
                hinweis('Notfallruf', 'Der Auftrag ging nicht hinaus. Bitte laut rufen, im Notfall 112 wählen.', self.schutz.haupt)
            return False
        im_hintergrund(['--notruf', 'tun', aktion], fertig)

    def zeigen(self, v):
        self.v = v
        self.schutz.ruf_zeigen(v)
        self.flaeche('gross', v.get('Gross'))
        self.flaeche('klein', v.get('Klein'))
        self.flaeche('punkt', {'B': 16, 'H': 16, 'Teile': [
            {'Art': 'punkt', 'X': 1, 'Y': 1, 'W': 14, 'H': 14, 'Farbe': 0x2e9a6b},
            {'Art': 'text', 'X': 0, 'Y': 0, 'W': 16, 'H': 16, 'Aktion': v['Punkt']}]} if v.get('Punkt') else None)
        zeigt = v.get('Zeigt') or []
        if zeigt and self.war_gesperrt and not self.gesperrt():     # jetzt ist der Ruf auch zu sehen
            self.war_gesperrt, self.gemeldet = False, set()
        neu = [i for i in zeigt if i not in self.gemeldet]
        self.gemeldet &= set(zeigt)
        if neu:
            self.gemeldet |= set(neu)
            self.war_gesperrt = self.gesperrt()
            im_hintergrund(['--notruf', 'gezeigt', '1' if self.war_gesperrt else '0', *neu], lambda code, _t: self.gemeldet.difference_update(neu if code else ()) and False)
            if v.get('Probe') and not v.get('Ton'):
                self.abspielen('kurz')
        self.spielen()

    @staticmethod
    def gesperrt():
        """Bildschirm gesperrt: Der Ruf ist nur zu hören."""
        try:
            r = subprocess.run(['loginctl', 'show-session', os.environ.get('XDG_SESSION_ID', 'self'), '-p', 'LockedHint', '--value'], capture_output=True, text=True, timeout=3)
            return r.stdout.strip() == 'yes'
        except (OSError, subprocess.SubprocessError):
            return False

    # ---- Ton ----
    def spielen(self):
        if self.v.get('Ton'):
            if self.spieler is None or self.spieler.poll() is not None:
                self.abspielen('lang')
        elif self.spieler is not None and self.spieler.args[-1].endswith('lang.wav'):
            if self.spieler.poll() is None:
                self.spieler.terminate()
                self.spieler.wait()
            self.spieler = None

    def abspielen(self, was):
        if self.klang is None:
            self.klang = self.lesen(lauf(['--notruf', 'klang'], frist=10)[1])
        programm = next((p for p in map(shutil.which, self.SPIELER) if p), None)
        try:
            self.spieler = subprocess.Popen([programm, self.klang[was]], stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        except (OSError, KeyError, TypeError):
            Gdk.beep()

    # ---- Fenster ----
    def flaeche(self, wo, inhalt):
        eltern = self.schutz.haupt     # über dem Sichtschutz, auch wenn er später kommt
        bild = json.dumps([inhalt, id(eltern)])
        f = self.fenster.get(wo)
        if bild == self.bild.get(wo):
            if f is not None and f.get_window():
                f.get_window().raise_()
            return
        self.bild[wo] = bild
        if f is not None and (inhalt is None or f.eltern is not eltern):
            f.destroy()
            f = self.fenster[wo] = None
        if inhalt is None:
            return
        if f is None:
            f = self.fenster[wo] = Gtk.Window(type=Gtk.WindowType.TOPLEVEL)
            f.eltern = eltern
            f.set_title(self.TITEL + ' – Praxisherz')
            f.set_decorated(False)
            f.set_keep_above(True)
            f.set_accept_focus(False)
            f.set_focus_on_map(False)
            f.set_skip_taskbar_hint(True)
            f.set_resizable(False)
            f.stick()
            if eltern is not None:
                f.set_transient_for(eltern)
            f.connect('delete-event', lambda *_: True)
        for kind in f.get_children():
            f.remove(kind)
        f.get_style_context().add_class('ph-n-' + wo)
        f.add(self.malen(wo, inhalt['Teile']))
        b, h = math.ceil(inhalt['B']), math.ceil(inhalt['H'])
        f.set_size_request(b, h)
        f.resize(b, h)
        anzeige = Gdk.Display.get_default()
        monitor = anzeige.get_primary_monitor() or anzeige.get_monitor(0)
        if monitor:
            a, g = monitor.get_workarea(), monitor.get_geometry()
            if wo == 'gross':
                f.move(g.x + (g.width - b) // 2, g.y + max(0, (g.height - h) // 2))
            else:
                rand, unten = (4 if wo == 'punkt' else 12), a.y + a.height
                if wo != 'punkt':     # das Fenster „Anruf“ bleibt sichtbar
                    unten -= sum(d.get_size()[1] + 12 for d in self.darunter() if d)
                f.move(a.x + a.width - b - rand, max(a.y, unten - h - rand))
        f.show_all()
        if f.get_window():
            f.get_window().raise_()

    def darunter(self):
        return [self.anruf.fenster if self.anruf else None]

    def malen(self, wo, teile):
        grund = self.schutz.grund if wo == 'punkt' and self.schutz.haupt else '#ffffff'     # der Punkt am Sichtschutz ohne weißen Kasten
        rand = ' border: 1px solid #c9d6d2;' if wo == 'offen' else ''
        stil, flaeche = ['.ph-n-%s { background-color: %s; }%s' % (wo, grund, ' window.ph-n-offen {%s }' % rand if rand else '')], Gtk.Layout()     # Layout: feste Größe
        flaeche.get_style_context().add_class('ph-n-' + wo)
        for i, t in enumerate(teile):
            klasse, farbe = 'ph-n-%s-%d' % (wo, i), '#%06x' % (t.get('Farbe') or 0)
            b, h, art = max(1, round(t['W'])), max(1, round(t['H'])), t['Art']
            if art == 'text':
                m = Gtk.Label()
                m.set_text(t.get('Text') or '')
                m.set_xalign({'mitte': .5, 'rechts': 1}.get(t.get('Lage'), 0))
                m.set_max_width_chars(1)
                if t.get('Umbruch'):
                    m.set_line_wrap(True)
                else:
                    m.set_ellipsize(3)
                stil.append('.%s { color: %s; font-size: %dpx; font-weight: %d; }' % (klasse, farbe, round(t.get('Gr') or 12), 700 if t.get('Fett') else 400))
                m.get_style_context().add_class(klasse)
                if t.get('Aktion'):
                    k = Gtk.Button()
                    k.add(m)
                    k.connect('clicked', lambda _k, a=t['Aktion']: self.tun(a))
                    k.get_accessible().set_name(t.get('Titel') or t.get('Text') or '')
                    k.get_style_context().add_class('ph-n-knopf')
                    m = k
            elif art == 'symbol':
                m = Telefon.herz(None, tuple((t.get('Farbe') or 0).to_bytes(3, 'big')))
            else:
                m = Gtk.EventBox()
                rund = t['W'] / 2 if art == 'punkt' else t.get('Rund') or 0
                stil.append('.%s { background-color: %s; border-radius: %dpx; %s}' % (
                    klasse, '#ffffff' if art == 'rahmen' else farbe, round(rund), 'border: 1px solid %s; ' % farbe if art == 'rahmen' else ''))
                m.get_style_context().add_class(klasse)
            m.set_size_request(b, h)
            flaeche.put(m, round(t['X']), round(t['Y']))
        stil.append('.ph-n-knopf { background: none; border: none; box-shadow: none; text-shadow: none; padding: 0; min-width: 0; min-height: 0; border-radius: 10px; }'
                    ' .ph-n-knopf:hover { background-color: rgba(29, 59, 54, 0.14); }')
        alt, self.stile[wo] = self.stile.get(wo), Gtk.CssProvider()
        self.stile[wo].load_from_data(''.join(stil).encode())
        if alt is not None:
            Gtk.StyleContext.remove_provider_for_screen(Gdk.Screen.get_default(), alt)
        Gtk.StyleContext.add_provider_for_screen(Gdk.Screen.get_default(), self.stile[wo], Gtk.STYLE_PROVIDER_PRIORITY_APPLICATION)
        return flaeche


# ---- Fenster „Offene Ziffern“ (offen.go) ---------------------------------------------------------------------------------------------
class Offen(Notruf):
    """Klick in T2med auf „Offene Ziffern“: Der Agent hält den Inhalt nur im Speicher und legt in offen.json allein eine Kennung ab. „--offen“ holt
    ihn für die Person am Bildschirm als fertige Teile mit Lage. Fehlt die Datei, ist das Fenster weg; nichts davon wird gespeichert."""

    TITEL = 'Offene Ziffern'

    def __init__(self, schutz, anruf, notruf):
        super().__init__(schutz, anruf)
        self.notruf = notruf
        self.kennung = ''     # gezeigt, gerade geholt oder hier geschlossen

    def tick(self):
        try:
            with open(os.path.join(DATEN, 'offen.json'), encoding='utf-8') as f:
                kennung = str(json.loads(f.read(200)).get('kennung') or '')
        except (OSError, ValueError, AttributeError):
            kennung = ''
        if not kennung or self.schutz.haupt is not None:
            self.kennung = kennung if self.schutz.haupt is not None else ''
            self.flaeche('offen', None)
        elif kennung != self.kennung:
            self.kennung = kennung
            self.flaeche('offen', None)     # nie den vorigen Patienten stehen lassen, während der neue geholt wird

            def fertig(_code, text):
                a = self.lesen(text)
                if a.get('Kennung') and a['Kennung'] == self.kennung and self.schutz.haupt is None:
                    self.flaeche('offen', a.get('Flaeche'))
                return False
            im_hintergrund(['--offen'], fertig)
        return True

    def darunter(self):
        return super().darunter() + [self.notruf.fenster.get('klein')]

    def tun(self, aktion):
        kennung = self.kennung
        self.flaeche('offen', None)
        im_hintergrund(['--offen', 'tun', kennung, aktion], lambda code, text: hinweis('Praxisherz', text) and False if code and text else False)

    def weg(self):
        """Bildschirm gesperrt."""
        self.flaeche('offen', None)
        im_hintergrund(['--offen', 'zu'], lambda _c, _t: False)


def main():
    if not PROG:
        sys.exit('Aufruf nur über „praxisherz-starter --tray“.')
    symbol = Symbol()
    symbol.fenster = Telefon(symbol)
    schutz = Schutz()
    schutz.beim_oeffnen = symbol.fenster.schliessen
    ton = symbol.ton = Ton(lambda: (anruf.tick(), symbol.fenster.fenster is not None and symbol.fenster.fusszeile()))
    anruf = Anruf(ton)
    notruf = symbol.notruf = schutz.notruf = Notruf(schutz, anruf)
    notruf.tick()
    offen = symbol.offen = Offen(schutz, anruf, notruf)
    symbol.aktualisieren()
    if not symbol.neustart:
        schutz.tick()
        GLib.timeout_add_seconds(5, symbol.aktualisieren)
        GLib.timeout_add(500, schutz.tick)
        GLib.timeout_add(500, notruf.tick)
        GLib.timeout_add(500, offen.tick)
        GLib.timeout_add(500, ton.tick)
        GLib.timeout_add(1000, anruf.tick)
        Gtk.main()
    if symbol.neustart:
        sys.exit(ENDE_NEUSTART)


main()
