"""Welche Tests es gibt und in welcher Gruppe sie laufen (tests/run-all.sh, tests/laeufer.py).

Testdateien werden gefunden, nicht aufgezählt: Jede „test_*.py“ und jede „*.php“ in einem Ordner „tests“ ist eine Aufgabe, sobald sie da ist. Was dort
liegt und kein Test ist, steht mit seinem Benutzer in HILFSDATEIEN; der Läufer prüft bei jedem Start, dass nichts dazwischen durchfällt.

Dauer: tests/dauer.txt (gemessen, schreibt „bash tests/run-all.sh --dauer“). Sie bestimmt nur die Reihenfolge (Langes zuerst) und die Aufteilung der
Browser-Tests auf ihre Gruppen, nie, ob etwas läuft. Neue Dateien ohne Eintrag gelten als mittellang."""
import os
import shutil
from dataclasses import dataclass, field
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DAUER = ROOT / 'tests' / 'dauer.txt'
BROWSER = ('browser1', 'browser2', 'browser3', 'browser4')
# Alles zusammen ist alles. GitHub lässt die Gruppen gleichzeitig laufen (.github/workflows/pruefung.yml); eine neue Gruppe auch dort eintragen.
GRUPPEN = ('kern', 'module', 'telefon', 'anlage', *BROWSER)
UNBEKANNT = 40.0        # Sekunden, wenn eine Datei noch nie gemessen wurde

# Module, deren PHP-Tests mit in der Gruppe „kern“ laufen; alle übrigen (auch neue) in „module“.
KERN_MODULE = ('kasse', 'terminzettel', 'signatur', 'fragebogen')
# Tests der Telefonanlage, die lange laufen: eigene Gruppe, damit zwei Rechner die Anlage zugleich benutzen.
ANLAGE = ('test_akut_kalender', 'test_rueckruf', 'test_zeiten')
# Diese Tests starten ein echtes Asterisk; seine Steuerung hört immer auf Port 5038 (fest im Produkt). Zwei zugleich gehen nicht: Die zweite Datei würde sich
# wegen des belegten Ports überspringen. Deshalb nacheinander (Sperre), neben anderen Aufgaben.
ASTERISK = ('test_akut', 'test_akut_kalender', 'test_fax_schleife', 'test_leitung', 'test_pc_telefon', 'test_rueckruf', 'test_sprachmenue', 'test_terminanruf')
# Große Dateien laufen je Klasse, damit nicht am Ende alles auf eine wartet.
JE_KLASSE = ('tests/core/test_sicherung.py',)
# Allein, ohne andere Aufgaben daneben – nur, wenn die Aussage des Tests eine Zeit ist und die Reserve klein:
ALLEIN = {
    'tests/browser/test_notruf.py': 'Notfallruf muss in 3 Sekunden bei allen Geräten sein (mehrere Browser zugleich)',
    'modules/fragebogen/tests/uebersicht.php': 'Rechenzeit der Karte: gemessen etwa 40 ms, erlaubt 100 ms',
}
# Diese Dateien setzen Node voraus und prüfen das nicht selbst (im Container mit Ubuntu 26.04 fehlt Node).
NUR_MIT_NODE = ('modules/fragebogen/tests/fragebogen.php', 'modules/fragebogen/tests/kurzbogen.php', 'modules/homepage/tests/anfrage.php',
                'modules/homepage/tests/bewerbung.php', 'modules/homepage/tests/texte.php', 'modules/homepage/tests/urlaub.php',
                'tests/core/test_dmp_durchspiel.py')
# Dateien neben den Tests, die keine sind: Datei → wer sie benutzt (muss sie beim Namen nennen).
HILFSDATEIEN = {
    'tests/fristen_attrappe.php': 'tests/php/fristen_regeln.php',
    'tests/fristen_faelle.php': 'modules/kalender/tests/fristen.php',
    'tests/core/dmp-akteur.php': 'tests/core/dmp_welt.py', 'tests/core/dmp-uhr.php': 'tests/core/dmp_welt.py',
    'tests/php/lib.php': 'tests/php/core.php', 'tests/php/browser.php': 'tests/php/web.php', 'tests/php/verbindungen_hilfe.php': 'tests/php/verbindungen.php',
    'tests/browser/aushang-vorschau.php': 'tests/browser/test_aushang.py', 'tests/browser/hausbesuche-vorschau.php': 'tests/browser/test_hausbesuche.py',
    'tests/browser/ausdrucke-vorschau.php': 'tests/browser/hausbesuche-vorschau.php', 'tests/browser/leiste-vorschau.php': 'tests/browser/test_leiste.py',
    'tests/browser/fragebogen_takt.php': 'tests/browser/test_erstvorstellung.py', 'tests/browser/fristen-vorschau.php': 'tests/browser/test_fristen.py',
    'tests/browser/uhr-vorschau.php': 'tests/browser/hausbesuche-vorschau.php', 'tests/browser/notruf-vorschau.php': 'tests/browser/test_notruf.py',
    'tests/browser/startseite-vorschau.php': 'tests/browser/test_heute.py', 'tests/browser/stellen-homepage.php': 'tests/browser/test_stellen_homepage.py',
    'tests/browser/kim-ergebnis.php': 'tests/php/kim_kontakt.php',
    'tests/browser/texte-vorschau.php': 'tests/browser/test_texte_seite.py', 'tests/browser/unterwegs-vorschau.php': 'tests/browser/test_unterwegs.py',
    'tests/browser/direkte-wege.test.js': 'tests/browser/test_wege.py', 'tests/browser/eingaben.test.js': 'tests/browser/test_eingaben.py',
    'tests/browser/heute.test.js': 'tests/browser/test_heute.py', 'tests/browser/hilfe.test.js': 'tests/browser/test_hilfe.py',
    'tests/browser/leiste.test.js': 'tests/browser/test_leiste.py', 'tests/browser/stelle.test.js': 'tests/browser/test_stelle.py',
    'tests/browser/pflicht.test.js': 'tests/browser/test_pflicht.py',
    'tests/browser/tasten.test.js': 'tests/browser/test_tasten.py', 'tests/browser/wege.test.js': 'tests/browser/test_wege.py',
    'lizenzserver/tests/smtp-nachbau.php': 'lizenzserver/tests/freischaltung.php', 'lizenzserver/tests/hilfe.php': 'lizenzserver/tests/freischaltung.php',
    'lizenzserver/tests/sms-nachbau.php': 'lizenzserver/tests/verwaltung.php',
    'lizenzserver/tests/ports.php': 'lizenzserver/tests/verwaltung.php',
    'lizenzserver/tests/forum-hilfe.php': 'lizenzserver/tests/forum.php', 'lizenzserver/tests/forum-praxen.php': 'lizenzserver/forum/src/Praxen.php',
    'lizenzserver/tests/forum-vorschau.php': 'tests/browser/test_forum.py',
    'modules/auswertung/tests/beispiel-bescheide.php': 'modules/auswertung/tests/seiten.php',
    'modules/auswertung/tests/beispiel-datenstelle.php': 'modules/auswertung/tests/datenstelle.php',
    'modules/auswertung/tests/beispiel-dmp.php': 'modules/auswertung/tests/dmp-seiten.php',
    'modules/auswertung/tests/beispiel-erfahrung.php': 'modules/auswertung/tests/nachtrag.php',
    'modules/auswertung/tests/beispiel-gross.php': 'modules/auswertung/tests/tempo.php',
    'modules/auswertung/tests/beispiel-patienten.php': 'modules/auswertung/tests/patienten.php',
    'modules/auswertung/tests/beispiel-pruefstelle.php': 'modules/auswertung/tests/seiten.php',
    'modules/auswertung/tests/beispiel-richtigstellung.php': 'modules/auswertung/tests/richtigstellung.php',
    'modules/auswertung/tests/beispiel-viele.php': 'scripts/modul-vorschau/init-auswertung.php',
    'modules/auswertung/tests/beispiel.php': 'modules/auswertung/tests/lesen.php', 'modules/auswertung/tests/hilfe.php': 'modules/auswertung/tests/lesen.php',
    'modules/dokumente/tests/hilfe.php': 'modules/dokumente/tests/dokumente.php',
    'modules/fragebogen/tests/bausteine.test.js': 'modules/fragebogen/tests/fragebogen.php',
    'modules/homepage/tests/handy.php': 'tests/browser/test_homepage_handy.py',
    'modules/homepage/tests/oeffnung.test.js': 'modules/homepage/tests/oeffnung.php', 'modules/homepage/tests/termin-hilfen.php': 'modules/homepage/tests/termin-plugin.php',
    'modules/homepage/tests/wp-nachbau.php': 'modules/homepage/tests/homepage.php', 'modules/homepage/tests/wp-server.php': 'modules/homepage/tests/homepage.php',
    'modules/kalender/tests/bote.php': 'modules/kalender/tests/online.php', 'modules/kalender/tests/hilfe.php': 'modules/kalender/tests/termine.php',
    'modules/kalender/tests/menue_hilfe.php': 'modules/kalender/tests/menue.php', 'modules/kalender/tests/seitenhilfe.php': 'modules/kalender/tests/seiten.php',
    'modules/kasse/tests/kassen-hilfe.php': 'modules/kasse/tests/geldeingang.php', 'modules/kasse/tests/lib.php': 'modules/kasse/tests/suite.php',
    'modules/kasse/tests/page.php': 'modules/kasse/tests/suite.php', 'modules/kasse/tests/vertraege-zahlart.php': 'modules/kasse/tests/vertraege.php',
    'modules/qm/tests/seiten-hilfe.php': 'modules/qm/tests/austausch_seiten.php',
    'modules/personal/tests/seiten-hilfe.php': 'modules/personal/tests/seiten.php', 'modules/signatur/tests/daten.php': 'modules/signatur/tests/signatur.php',
    'modules/telefon/tests/akut_kalender_hilfe.php': 'modules/telefon/tests/test_akut_kalender.py',
    'modules/telefon/tests/fenster-router.php': 'modules/telefon/tests/test_pc_telefon.py', 'modules/telefon/tests/zentral.php': 'modules/telefon/tests/seiten.php',
}
# Tests im Paket Kienzlefon laufen gemeinsam über pytest (Schritt „kienzlefon“ in tests/schritte.sh).
EIGENE_LAEUFE = ('modules/telefon/kienzlefon/',)


@dataclass
class Aufgabe:
    name: str
    gruppe: str
    befehl: list[str]
    ordner: str = '.'
    umgebung: dict[str, str] = field(default_factory=dict)
    modul: str = ''                 # Python-Tests: Modul für tests/einheit.py, dann wird nachgezählt
    klasse: str = ''
    sperre: str = ''                # Aufgaben mit derselben Sperre laufen nie zugleich
    allein: str = ''                # Begründung, warum nichts daneben laufen darf
    fehlt: str = ''                 # Programm, das hier fehlt: Aufgabe wird als übersprungen gemeldet (bei PRUEFWERKZEUGE=pflicht rot)
    dauer: float = UNBEKANNT


def dauern() -> dict[str, float]:
    if not DAUER.is_file():
        return {}
    return {name: float(s) for s, _, name in (z.strip().partition(' ') for z in DAUER.read_text(encoding='utf-8').splitlines()) if name and s != '#'}


def testdateien() -> list[str]:
    """Alles, was nach Test aussieht: in jedem Ordner „tests“ test_*.py, *.test.js und *.php (ohne Unterordner mit Beispieldaten)."""
    alle = []
    for ordner, unter, dateien in os.walk(ROOT):
        unter[:] = sorted(u for u in unter if not u.startswith('.') and u not in ('node_modules', 'vendor', '__pycache__', 'fixtures', 'client-dist', 'dist'))
        rel = Path(ordner).relative_to(ROOT)
        if 'tests' in rel.parts:
            alle += [str(rel / d) for d in sorted(dateien) if d.endswith(('.php', '.test.js')) or d.startswith('test_') and d.endswith('.py')]
    return [d for d in alle if not d.startswith(EIGENE_LAEUFE)]


def gruppe_fuer(datei: str) -> str:
    teile = Path(datei).parts
    if teile[0] == 'modules':
        if teile[1] == 'telefon':
            return 'anlage' if Path(datei).stem in ANLAGE else 'telefon'
        return 'kern' if teile[1] in KERN_MODULE else 'module'
    return 'module' if datei.startswith(('tests/php/', 'briefkasten/')) else 'kern'


def aufgabe_fuer(datei: str) -> Aufgabe:
    p = Path(datei)
    a = Aufgabe(datei, gruppe_fuer(datei), [], allein=ALLEIN.get(datei, ''))
    if p.suffix == '.php':
        a.befehl = ['php', datei]
    elif p.suffix == '.js':
        a.befehl = ['node', datei]
    elif datei.startswith('tests/browser/'):
        a.modul = '.'.join(p.with_suffix('').parts)      # die Browser-Tests holen einander als tests.browser.…; test_heute nimmt den Ordner selbst
        a.umgebung = {'PYTHONPATH': str(ROOT / 'tests' / 'browser')}
    else:
        a.modul, a.ordner = p.stem, str(p.parent)
        if p.parts[:2] in (('modules', 'dokumente'), ('modules', 'sono')):
            a.umgebung = {'PYTHONWARNINGS': 'ignore::ResourceWarning'}
    if datei.startswith('modules/telefon/') and p.stem in ASTERISK:
        a.sperre = 'asterisk'
    if (p.suffix == '.js' or datei in NUR_MIT_NODE) and not shutil.which('node'):
        a.fehlt = 'node'
    return a


def alle_aufgaben() -> list[Aufgabe]:
    """Jede Testdatei einmal, dazu die Schritte ohne eigene Datei. Die Browser-Tests werden nach gemessener Dauer gleichmäßig verteilt."""
    schritt = ['bash', 'tests/schritte.sh']
    liste = [Aufgabe('Versionsangaben', 'kern', [*schritt, 'versionen'], dauer=1),
             Aufgabe('Python: Syntax und Stil', 'kern', [*schritt, 'python']),
             Aufgabe('PHP: Syntax', 'kern', [*schritt, 'php']),
             Aufgabe('Shell: Syntax und Stil', 'kern', [*schritt, 'shell']),
             Aufgabe('JavaScript: Syntax', 'kern', [*schritt, 'javascript']),
             Aufgabe('module.toml aller Module', 'kern', ['core/bin/praxisherz-modul-pruefen', '--alle', 'modules']),
             Aufgabe('Arbeitsplatz-Starter und Signierprogramm (Go)', 'kern', [*schritt, 'starter']),
             Aufgabe('Kienzlefon (pytest)', 'telefon', [*schritt, 'kienzlefon']),
             # Soll-Prüfsummen der Echtheitsprüfung (Fragebogen) passen zu briefkasten/public
             Aufgabe('Briefkasten: Soll-Prüfsummen', 'module', ['python3', 'scripts/briefkasten-soll.py', '--pruefen'])]
    liste += [aufgabe_fuer(d) for d in testdateien() if d not in HILFSDATEIEN]
    # Verschlüsselung ohne ML-KEM der Bibliothek (Ubuntu 26.04 hat eine ältere): dieselben Tests mit dem eigenen Python-Weg
    for d in ('modules/fragebogen/tests/fragebogen.php', 'modules/homepage/tests/anfrage.php'):
        a = aufgabe_fuer(d)
        a.name, a.umgebung = f'{d} (ML-KEM in reinem Python)', {'PRAXISHERZ_MLKEM_REIN': '1'}
        liste.append(a)
    gemessen = dauern()
    for a in liste:
        a.dauer = gemessen.get(a.name, a.dauer)
    last = dict.fromkeys(BROWSER, 0.0)
    for a in sorted((a for a in liste if a.name.startswith('tests/browser/')), key=lambda a: (-a.dauer, a.name)):
        a.gruppe = min(BROWSER, key=lambda g: (last[g], g))
        last[a.gruppe] += a.dauer
    return liste


def luecken() -> list[str]:
    """Was beim Finden nicht aufgeht: Hilfsdateien ohne Benutzer oder gelöscht, feste Angaben ohne Datei."""
    fehler = []
    dateien = set(testdateien())
    for d, nutzer in HILFSDATEIEN.items():
        if d not in dateien:
            fehler.append(f'{d} steht in HILFSDATEIEN, ist aber nicht da')
        elif not (ROOT / nutzer).is_file() or Path(d).name not in (ROOT / nutzer).read_text(encoding='utf-8'):
            fehler.append(f'{d}: {nutzer} benutzt die Datei nicht – ist sie ein Test?')
    telefon = [f'modules/telefon/tests/{n}.py' for n in (*ANLAGE, *ASTERISK)]
    for d in (*JE_KLASSE, *ALLEIN, *NUR_MIT_NODE, *telefon):
        if d not in dateien or d in HILFSDATEIEN:
            fehler.append(f'{d} steht in tests/aufgaben.py, ist aber kein Test')
    for d in sorted(dateien):
        text = (ROOT / d).read_text(encoding='utf-8') if d.endswith('.py') else ''
        if d.startswith('modules/telefon/') and '5038' in text and Path(d).stem not in ASTERISK:
            fehler.append(f'{d} benutzt Port 5038, steht aber nicht in ASTERISK')
    return fehler
