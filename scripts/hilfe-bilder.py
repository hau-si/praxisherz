"""Bilder der Hilfe (core/public/assets/hilfe/*.png) aus der Testumgebung mit erfundenen Daten, die wichtige Stelle orange umrandet.

Aufruf: python3 scripts/hilfe-bilder.py [Name …]   (braucht PHP, Playwright für Python mit Chrome/Chromium und pngquant)
Neues Bild einer Seite der Basis: Seite in scripts/hilfe-bilder.php erzeugen, in BILDER Ausschnitt und Markierung eintragen, in core/hilfe/<name>.md einbinden.
Neues Bild aus einem Modul: in MODULE eintragen; die Seite kommt aus der Vorschau mit erfundenen Daten (scripts/modul-vorschau).
"""
import contextlib
import os
import pathlib
import shutil
import socket
import subprocess
import sys
import tempfile
import time

from playwright.sync_api import sync_playwright

WURZEL = pathlib.Path(__file__).resolve().parent.parent
ZIEL = WURZEL / 'core/public/assets/hilfe'
# Name: (Ausschnitt, [Markierungen], Felder {Auswahl: Text}); das Bild endet kurz unter der letzten Markierung
BILDER = {
    'erstes-konto': ('.solo', ['form.box button:has-text("Speichern")'], {'input[name=login]': 'anna', 'input[name=display]': 'Anna Beispiel'}),
    'startseite': ('.layout', ['a.menu-wechsel', '#erste-schritte li.offen .button.primary'], {}),
    'lizenz': ('details:has(#schluessel)', ['#schluessel', 'button:has-text("Schlüssel speichern")'], {}),
    'updates': ('main', ['.start-tools button.dreh', 'button:has-text("Jetzt installieren")'], {}),
    'assistent-praxis': ('main', ['input[name=praxis]', '.as-fuss .primary'], {'input[name=praxis]': 'Praxis Dr. med. Erika Beispiel'}),
    'assistent-module': ('main', ['.as-fuss .primary'], {}),
    'server-name': ('main', ['.name-row', 'main button:has-text("Speichern")'], {'select[name=endung]': '.fritz.box'}),
    'arbeitsplatz-paket': ('#paket', ['#paket a.button.primary'], {}),
    't2med': ('main', ['#t2-adresse', '#t2-schluessel', '.t2-form button:has-text("Speichern")'], {'#t2-adresse': 'https://192.0.2.30:16567/aps/fhir/api/r4'}),
    'netzwerkspeicher': ('#ziel-neu', ['button:has-text("Ziel speichern")'], {'select[name=art]': 'smb', 'input[name=id]': 'nas-sicherung', 'input[name=name]': 'NAS im Büro', 'input[name=host]': '192.0.2.20',
                                                                             'input[name=freigabe]': 'praxis', 'input[name=benutzer]': 'praxisherz'}),
    'sicherung': ('#ziel', ['select[name=id]', 'button:has-text("Sicherung einrichten")'], {}),
    'sicherung-zurueck': ('#wiederherstellen', ['#wiederherstellen tr:nth-child(2) select', '#wiederherstellen tr:nth-child(2) button.danger'], {}),
    'verbindungen-mail': ('details:has(> summary:has-text("E-Mail-Adresse hinzufügen"))', ['details:has(> summary:has-text("E-Mail-Adresse hinzufügen")) button:has-text("Speichern und prüfen")'],
                          {'details:has(> summary:has-text("E-Mail-Adresse hinzufügen")) input[name=adresse]': 'praxis@example.org'}),
    'benutzer-konto': ('main', ['main input[readonly], main code', 'main .rollen'], {}),
    'zeiten-urlaub': ('main section.card:has(input[name=von])', ['input[name=von]', 'input[name=bis]', '.zt-vzeile select'], {'input[name=von]': '2027-02-08', 'input[name=bis]': '2027-02-12', 'input[name=titel]': 'Winterurlaub'}),
}
# Name: (Adresse in der Modul-Vorschau, Ausschnitt, [Markierungen], Felder), z. B.
# 'dokumente-akte': ('/dokumente/', 'main', ['button:has-text("In die Akte")'], {}),
MODULE = {
}
# Wie im Browser nach der Wahl „SMB“ bzw. „.fritz.box“ (die Skripte der Seite fehlen hier); Hinweise, die nicht zum gezeigten Schritt gehören, stören nur.
VORHER = """() => { document.querySelectorAll('[data-nur=sftp]').forEach(e => e.hidden = true);
  document.querySelectorAll('.lizenz-hinweis, .offen-kasten').forEach(e => e.remove());
  document.querySelectorAll('main p.hilfe-zeile strong').forEach(e => { if (e.textContent === 'https://praxisherz/') e.textContent = 'https://praxisherz.fritz.box/'; });
  if (document.activeElement) document.activeElement.blur(); }"""
MARKE = """e => { const r = e.getBoundingClientRect(), m = document.createElement('div');
  m.style.cssText = `position:absolute;left:${r.left + scrollX - 6}px;top:${r.top + scrollY - 6}px;width:${r.width + 12}px;height:${r.height + 12}px;border:3px solid #c2570c;border-radius:12px;z-index:999;pointer-events:none`;
  document.body.appendChild(m); }"""


def chrome():
    for name in ('PRAXISHERZ_CHROME', 'google-chrome', 'chromium', 'chromium-browser'):
        pfad = os.environ.get(name) if name.isupper() else shutil.which(name)
        if pfad:
            return pfad
    return None


@contextlib.contextmanager
def vorschau(ordner):
    """Modul-Vorschau auf einem freien Port, mit eigenen Daten; liefert ihre Adresse."""
    umgebung = os.environ | {'VORSCHAU_DATEN': os.path.join(ordner, 'vorschau')}
    os.makedirs(umgebung['VORSCHAU_DATEN'], exist_ok=True)
    subprocess.run(['php', str(WURZEL / 'scripts/modul-vorschau/init.php')], check=True, stdout=subprocess.DEVNULL, env=umgebung)
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        port = s.getsockname()[1]
    server = subprocess.Popen(['php', '-d', 'date.timezone=Europe/Berlin', '-S', f'127.0.0.1:{port}', str(WURZEL / 'scripts/modul-vorschau/router.php')], cwd=WURZEL, env=umgebung,
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            with contextlib.suppress(OSError), socket.create_connection(('127.0.0.1', port), 1):
                break
            time.sleep(0.1)
        yield f'http://127.0.0.1:{port}'
    finally:
        server.terminate()
        server.wait()


def main():
    namen = sys.argv[1:] or [*BILDER, *MODULE]
    unbekannt = [n for n in namen if n not in BILDER and n not in MODULE]
    if unbekannt:
        sys.exit('Unbekannt: ' + ', '.join(unbekannt))
    ZIEL.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix='hilfe-bilder-') as ordner, contextlib.ExitStack() as laufend, sync_playwright() as p:
        if any(n in BILDER for n in namen):
            subprocess.run(['php', str(WURZEL / 'scripts/hilfe-bilder.php'), ordner], check=True, stdout=subprocess.DEVNULL)
        server = laufend.enter_context(vorschau(ordner)) if any(n in MODULE for n in namen) else ''
        browser = p.chromium.launch(executable_path=chrome(), args=['--no-sandbox', '--no-proxy-server'], env=os.environ | {'LANG': 'de_DE.UTF-8', 'LANGUAGE': 'de'})   # sonst zeigen Datumsfelder MM/TT/JJJJ
        seite = browser.new_page(viewport={'width': 1180, 'height': 1000}, locale='de-DE')
        for name in namen:
            if name in MODULE:
                adresse, bereich, marken, felder = MODULE[name]
                seite.goto(server + adresse)
                seite.wait_for_load_state('networkidle')
            else:
                bereich, marken, felder = BILDER[name]
                seite.goto(pathlib.Path(ordner, name + '.html').as_uri())
            for feld, text in felder.items():
                e = seite.locator(feld).first
                if feld.startswith('select'):
                    e.select_option(text)
                else:
                    e.fill(text)
            seite.evaluate(VORHER)
            unten = 0
            for m in marken:
                e = seite.locator(m).first
                e.evaluate(MARKE)
                r = e.evaluate('e => e.getBoundingClientRect().bottom + scrollY')
                unten = max(unten, r)
            k = seite.locator(bereich).first.evaluate('e => { const r = e.getBoundingClientRect(); return {x: r.left + scrollX, y: r.top + scrollY, w: r.width, h: r.height}; }')
            rand = 0 if bereich in ('.layout', 'main', '.solo') else 12
            oben = max(0, k['y'] - rand)
            roh = pathlib.Path(ordner, name + '.png')
            seite.screenshot(path=str(roh), full_page=True, clip={'x': max(0, k['x'] - rand), 'y': oben, 'width': k['w'] + 2 * rand, 'height': min(unten + 36, k['y'] + k['h'] + rand) - oben})
            subprocess.run(['pngquant', '--force', '--strip', '--output', str(ZIEL / (name + '.png')), '64', str(roh)], check=True)
            print(name, (ZIEL / (name + '.png')).stat().st_size // 1024, 'KB')
        browser.close()


if __name__ == '__main__':
    main()
