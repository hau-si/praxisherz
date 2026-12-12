"""Faxversand von Praxisherz (Modul telefon, Dienst praxisherz-telefon-fax, läuft als ph-telefon).

Eigener Dienst, für Praxisherz geschrieben. Er nimmt Aufträge aus dem Austauschordner (queue/<auftrag>/job.json + doc.pdf), setzt eine Kopfzeile
auf jede Seite, wandelt in ein Fax-TIFF, lässt die Telefonanlage wählen (AMI Originate auf Local/<nummer>@fax-out) und hört auf die Meldungen
des Wählplans (UserEvent „PraxisherzFax“). Am Ende entstehen Sendebericht oder Fehlerbericht (JSON + PDF) und das Original zum erneuten Senden.

Wiederholungen: Scheitert die Übertragung, versucht der Dienst es mit vorsichtigeren Einstellungen erneut (langsamer, dann ohne
Fehlerkorrektur); besetzt und „nimmt nicht ab“ haben eigene Pausen. Jeder Versuch steht mit seinem Ergebnis im Bericht.

Es läuft immer nur ein Fax gleichzeitig. Ein beim Neustart unterbrochener Versand wird nie von selbst wiederholt (kein doppeltes Fax),
sondern als Fehlerbericht abgelegt.
"""
import fcntl
import json
import os
import re
import shutil
import socket
import subprocess
import sys
import time
from datetime import datetime
from pathlib import Path

BASE = Path(os.environ.get('KFX_BASE', '/var/spool/praxisherz/austausch/dokumente_telefon'))
DATA = Path(os.environ.get('PRAXISHERZ_DATEN', '/var/lib/praxisherz/telefon'))
GS = os.environ.get('KFX_GS_BIN', '/usr/bin/gs')
QPDF = os.environ.get('KFX_QPDF_BIN', '/usr/bin/qpdf')
KONTEXT = 'fax-out'
EREIGNIS = 'PraxisherzFax'
PAUSE_NACH_FAX = float(os.environ.get('KFX_POST_CALL_COOLDOWN_SEC', '15'))   # Leitung nach einem Versuch kurz ruhen lassen
HOECHSTDAUER = 45 * 60                                                       # ein Versuch dauert nie länger (Sekunden)
MAX_SEITEN = 200
JOB = re.compile(r'^[A-Za-z0-9][A-Za-z0-9_-]{5,60}$')

# Grund → (Versuche insgesamt, Pause in Sekunden bis zum nächsten Versuch)
REGELN = {'BUSY': (6, 180), 'NOANSWER': (3, 300), 'CONGESTION': (4, 90), 'CHANUNAVAIL': (3, 90), 'FAX': (4, 60), 'OTHER': (3, 60)}
BELEGT_PAUSE = 20          # alle Kanäle der Praxis belegt: zählt nicht als Versuch
# Übertragung je Zahl der schon gescheiterten Übertragungen: (Fehlerkorrektur, höchste Geschwindigkeit)
STUFEN = [('yes', 9600), ('yes', 7200), ('no', 7200), ('no', 4800)]


def jetzt() -> str:
    return datetime.now().astimezone().replace(microsecond=0).isoformat()


def log(text: str) -> None:
    print('fax-dienst: ' + text, flush=True)


def lesen(p: Path) -> dict | None:
    try:
        d = json.loads(p.read_text(encoding='utf-8'))
        return d if isinstance(d, dict) else None
    except (OSError, ValueError):
        return None


def schreiben(p: Path, d: dict) -> None:
    tmp = p.with_name(f'.{p.name}.{os.getpid()}.neu')
    tmp.write_text(json.dumps(d, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    os.chmod(tmp, 0o660)
    os.replace(tmp, p)


def merken(jobdir: Path, job: dict) -> None:
    """job.json schreiben; eine inzwischen von der Oberfläche eingetragene Abbruch-Bitte bleibt erhalten."""
    platte = lesen(jobdir / 'job.json') or {}
    if (platte.get('cancel') or {}).get('requested'):
        job['cancel'] = platte['cancel']
    schreiben(jobdir / 'job.json', job)


def abbruch(jobdir: Path) -> bool:
    return bool(((lesen(jobdir / 'job.json') or {}).get('cancel') or {}).get('requested'))


def nummer(job: dict) -> str:
    return re.sub(r'[^0-9]', '', str((job.get('recipient') or {}).get('number') or ''))[:30]


def name_sicher(job: dict) -> str:
    roh = str((job.get('source') or {}).get('filename_original') or 'fax')
    stamm = re.sub(r'\.pdf$', '', roh.rsplit('/', 1)[-1], flags=re.I)
    return (re.sub(r'[^A-Za-z0-9._-]+', '_', stamm).strip('._-') or 'fax')[:80]


# ---- Dokument vorbereiten ---------------------------------------------------------------------------------------
def ps(text: str) -> str:
    """Text als PostScript-Zeichenkette in Latin-1 (was die Schrift nicht kennt, wird „?“)."""
    out = ''
    for b in text.encode('latin-1', 'replace'):
        out += chr(b) if 32 <= b < 127 and chr(b) not in '()\\' else f'\\{b:03o}'
    return '(' + out + ')'


SCHRIFT = ('/PhSchrift { findfont dup length dict begin { 1 index /FID ne { def } { pop pop } ifelse } forall /Encoding ISOLatin1Encoding def '
           'currentdict end definefont pop } def\n/PhN /Helvetica PhSchrift /PhF /Helvetica-Bold PhSchrift\n')


def seitenzahl(pdf: Path) -> int:
    r = subprocess.run([QPDF, '--show-npages', str(pdf)], capture_output=True, text=True, timeout=60)
    n = int(r.stdout.strip()) if r.stdout.strip().isdigit() else 0
    if n < 1 or n > MAX_SEITEN:
        raise RuntimeError('Dokument nicht lesbar oder zu lang.')
    return n


def praxisname() -> str:
    try:
        return (DATA / 'praxis.txt').read_text(encoding='utf-8').strip()[:70] or 'Praxis'
    except OSError:
        return 'Praxis'


def tiff_erzeugen(pdf: Path, tiff: Path) -> int:
    """PDF → Fax-TIFF (A4, 204×196 dpi, Gruppe 4). Jede Seite wird etwas verkleinert, darüber steht: Datum · Praxis · Seite x / n."""
    n = seitenzahl(pdf)
    kopf = tiff.with_suffix('.kopf.ps')
    kopf.write_text(
        '%!\n' + SCHRIFT +
        '/PhKopf { gsave initgraphics /PhN findfont 9 scalefont setfont 0 setgray\n'
        f' 36 822 moveto {ps(datetime.now().strftime("%d.%m.%Y %H:%M"))} show\n'
        f' {ps(praxisname())} dup stringwidth pop 2 div 297.5 exch sub 822 moveto show\n'
        ' dup stringwidth pop 559 exch sub 822 moveto show\n 0.5 setlinewidth 36 817 moveto 559 817 lineto stroke grestore } def\n'
        f'<< /EndPage {{ exch 1 add /PhSeite exch def 2 ne {{ (Seite ) PhSeite 4 string cvs concatstrings ( / {n}) concatstrings PhKopf true }} {{ false }} ifelse }}\n'
        '   /BeginPage { pop 0.955 0.955 scale 13 0 translate } >> setpagedevice\n', encoding='latin-1')
    teil = tiff.with_suffix('.teil.tif')
    r = subprocess.run([GS, '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sDEVICE=tiffg4', '-r204x196', '-sPAPERSIZE=a4', '-dFIXEDMEDIA', '-dPDFFitPage',
                        '-o', str(teil), str(kopf), str(pdf)], capture_output=True, text=True, timeout=600)
    kopf.unlink(missing_ok=True)
    if r.returncode != 0 or not teil.is_file() or teil.stat().st_size < 100:
        teil.unlink(missing_ok=True)
        raise RuntimeError('Dokument ließ sich nicht in ein Fax umwandeln.')
    os.chmod(teil, 0o660)
    os.replace(teil, tiff)
    return n


# ---- Entscheidungen (ohne Nebenwirkungen, getestet) -------------------------------------------------------------
def stufe(job: dict) -> tuple[str, int]:
    """Übertragungseinstellung für den nächsten Versuch: nach jeder gescheiterten Übertragung eine Stufe vorsichtiger."""
    n = sum(1 for v in job.get('versuche') or [] if v.get('grund') == 'FAX')
    return STUFEN[min(n, len(STUFEN) - 1)]


def grund(ergebnis: dict) -> str:
    """Aus den Meldungen eines Versuchs den Grund bilden: OK, GESPERRT, BELEGT, BUSY, NOANSWER, CONGESTION, CHANUNAVAIL, FAX oder OTHER."""
    if ergebnis.get('gesperrt'):
        return 'GESPERRT'
    if ergebnis.get('belegt'):
        return 'BELEGT'
    fax = str(ergebnis.get('faxstatus') or '').upper()
    if fax == 'SUCCESS':
        return 'OK'
    if ergebnis.get('sendet') or fax:
        return 'FAX'
    wahl = str(ergebnis.get('dialstatus') or '').upper()
    if wahl in ('BUSY', 'NOANSWER', 'CONGESTION', 'CHANUNAVAIL'):
        return wahl
    if str(ergebnis.get('hangupcause') or '') == '17':
        return 'BUSY'
    return 'OTHER'


def weiter(job: dict, g: str) -> int | None:
    """Sekunden bis zum nächsten Versuch – oder None, wenn es keinen mehr gibt. Gezählt werden die Versuche mit diesem Grund."""
    if g == 'BELEGT':
        return BELEGT_PAUSE
    if g not in REGELN:
        return None
    hoechstens, pause = REGELN[g]
    gleiche = sum(1 for v in job.get('versuche') or [] if v.get('grund') == g)
    alle = sum(1 for v in job.get('versuche') or [] if v.get('grund') != 'BELEGT')
    return pause if gleiche < hoechstens and alle < 10 else None


GRUND_TEXT = {'OK': 'gesendet', 'BUSY': 'besetzt', 'NOANSWER': 'niemand hat abgenommen', 'CONGESTION': 'Netz überlastet oder Nummer nicht erreichbar',
              'CHANUNAVAIL': 'Leitung nicht verfügbar', 'FAX': 'Übertragung abgebrochen', 'OTHER': 'Verbindung nicht zustande gekommen',
              'GESPERRT': 'Nummer gesperrt (Sonderrufnummer)', 'BELEGT': 'alle Leitungen belegt', 'cancelled': 'abgebrochen',
              'UNTERBROCHEN': 'durch einen Neustart unterbrochen – bitte prüfen und bei Bedarf erneut senden', 'DOKUMENT': 'Dokument nicht lesbar',
              'ZEIT': 'Zeit überschritten'}


# ---- Telefonanlage (AMI) ----------------------------------------------------------------------------------------
class Ami:
    def __init__(self, zugang: dict):
        self.s = socket.create_connection(('127.0.0.1', int(zugang.get('port', 5038))), timeout=10)
        self.rest = b''
        self.wartend: list[dict] = []
        self.s.settimeout(1.0)
        self._zeile_warten()
        antwort = self.aktion({'Action': 'Login', 'Username': str(zugang.get('user', 'praxisherz-fax')), 'Secret': str(zugang['secret'])})
        if antwort.get('Response') != 'Success':
            raise RuntimeError('Anmeldung an der Telefonanlage abgelehnt.')

    def _zeile_warten(self) -> None:
        ende = time.time() + 10
        while b'\n' not in self.rest and time.time() < ende:
            try:
                self.rest += self.s.recv(4096)
            except socket.timeout:
                pass
        self.rest = self.rest.split(b'\n', 1)[1] if b'\n' in self.rest else b''

    def senden(self, felder: dict | list) -> None:
        paare = felder.items() if isinstance(felder, dict) else felder
        self.s.sendall(''.join(f'{k}: {v}\r\n' for k, v in paare).encode('utf-8') + b'\r\n')

    def paket(self, warten: float = 1.0) -> dict | None:
        """Nächstes Paket (Antwort oder Ereignis) als Wörterbuch, None nach `warten` Sekunden ohne Paket."""
        ende = time.time() + warten
        while b'\r\n\r\n' not in self.rest:
            if time.time() >= ende:
                return None
            try:
                neu = self.s.recv(65536)
            except socket.timeout:
                continue
            if not neu:
                raise ConnectionError('Verbindung zur Telefonanlage getrennt.')
            self.rest += neu
        roh, self.rest = self.rest.split(b'\r\n\r\n', 1)
        out: dict = {}
        for zeile in roh.decode('utf-8', 'replace').split('\r\n'):
            if ': ' in zeile:
                k, v = zeile.split(': ', 1)
                out.setdefault(k, v.strip())
        return out

    def aktion(self, felder: dict | list) -> dict:
        """Aktion senden und auf ihre Antwort warten; Ereignisse dazwischen werden aufgehoben."""
        self.senden(felder)
        ende = time.time() + 15
        while time.time() < ende:
            p = self.paket(1.0)
            if p is None:
                continue
            if 'Response' in p:
                return p
            self.wartend.append(p)
        raise RuntimeError('Die Telefonanlage antwortet nicht.')

    def ereignis(self, warten: float = 1.0) -> dict | None:
        if self.wartend:
            return self.wartend.pop(0)
        p = self.paket(warten)
        return p if p and 'Event' in p else None

    def zu(self) -> None:
        try:
            self.senden({'Action': 'Logoff'})
        except OSError:
            pass
        self.s.close()


def anrufen(ami, job_id: str, ziel: str, tiff: Path, ecm: str, rate: int, jobdir: Path, melden=None) -> dict:
    """Einen Versuch durchführen und die Meldungen des Wählplans einsammeln. Liefert das Ergebnis des Versuchs."""
    erg: dict = {'ecm': ecm, 'rate': rate}
    kennung = 'phfax-' + job_id
    antwort = ami.aktion([('Action', 'Originate'), ('ActionID', kennung), ('Channel', f'Local/{ziel}@{KONTEXT}/n'), ('Application', 'Wait'), ('Data', str(HOECHSTDAUER + 120)),
                          ('Async', 'true'), ('Variable', f'PHFAX_JOB={job_id}'), ('Variable', f'PHFAX_DATEI={tiff}'), ('Variable', f'PHFAX_ECM={ecm}'),
                          ('Variable', f'PHFAX_RATE={rate}')])
    if antwort.get('Response') != 'Success':
        erg['dialstatus'] = 'CHANUNAVAIL'
        return erg
    kanal = ''
    start = time.time()
    ende_seit = 0.0
    aufgelegt = False
    while True:
        e = ami.ereignis(1.0)
        nun = time.time()
        if e and e.get('Event') == 'OriginateResponse' and e.get('ActionID') == kennung:
            kanal = e.get('Channel', '')
            if e.get('Response') != 'Success' and not erg.get('waehlt') and not erg.get('belegt') and not erg.get('gesperrt'):
                erg.setdefault('dialstatus', 'CHANUNAVAIL')
                ende_seit = ende_seit or nun
        elif e and e.get('Event') == 'UserEvent' and e.get('UserEvent') == EREIGNIS and e.get('Job') == job_id:
            schritt = e.get('Schritt', '')
            if schritt in ('gesperrt', 'belegt'):
                erg[schritt] = True
                return erg
            if schritt in ('waehlt', 'sendet'):
                erg[schritt] = True
                if melden:
                    melden('calling' if schritt == 'waehlt' else 'sending')
            elif schritt == 'fax':
                erg.update(faxstatus=e.get('Status', ''), faxerror=e.get('Fehler', ''), seiten=e.get('Seiten', ''), bitrate=e.get('Rate', ''))
                if ende_seit:
                    return erg
            elif schritt == 'ende':
                erg.update(dialstatus=e.get('Wahl', ''), hangupcause=e.get('Grund', ''))
                ende_seit = nun
        # Nach dem Ende kurz auf die Meldung der Übertragung warten (sie kommt vom angerufenen Kanal und kann sich überholen).
        if ende_seit and (not erg.get('sendet') or 'faxstatus' in erg or nun - ende_seit > 4):
            return erg
        if not aufgelegt and (abbruch(jobdir) or nun - start > HOECHSTDAUER):
            erg['abbruch' if abbruch(jobdir) else 'zeit'] = True
            aufgelegt = True
            if kanal:
                ami.aktion({'Action': 'Hangup', 'Channel': kanal})
            ende_seit = ende_seit or nun   # spätestens nach vier Sekunden ist Schluss
        if nun - start > HOECHSTDAUER + 60:
            erg['zeit'] = True
            return erg


# ---- Berichte ---------------------------------------------------------------------------------------------------
def bericht_ps(job: dict, ok: bool) -> str:
    """Eine Seite Bericht als PostScript (A4)."""
    res = job.get('result') or {}
    emp = job.get('recipient') or {}
    zeilen = [('Empfänger', str(emp.get('name') or '–')), ('Faxnummer', nummer(job)), ('Dokument', str((job.get('source') or {}).get('filename_original') or '–')),
              ('Auftrag', str(job.get('job_id') or '')), ('Beendet', datetime.now().strftime('%d.%m.%Y %H:%M')),
              ('Ergebnis', 'Gesendet' if ok else 'Nicht gesendet: ' + GRUND_TEXT.get(str(res.get('reason')), str(res.get('reason')))),
              ('Seiten', f"{res.get('faxpages_sent') or '0'} von {res.get('pages') or '?'}")]
    out = '%!\n' + SCHRIFT + '<< /PageSize [595 842] >> setpagedevice\n'
    out += f'/PhF findfont 18 scalefont setfont 56 770 moveto {ps("Sendebericht" if ok else "Fax nicht gesendet")} show\n'
    out += f'/PhN findfont 10 scalefont setfont 56 752 moveto {ps(praxisname())} show\n0.8 setlinewidth 56 742 moveto 539 742 lineto stroke\n'
    y = 715
    for titel, wert in zeilen:
        out += f'/PhF findfont 10.5 scalefont setfont 56 {y} moveto {ps(titel)} show /PhN findfont 10.5 scalefont setfont 170 {y} moveto {ps(wert[:75])} show\n'
        y -= 19
    y -= 12
    out += f'/PhF findfont 10.5 scalefont setfont 56 {y} moveto {ps("Versuche")} show\n/PhN findfont 9.5 scalefont setfont\n'
    for v in (job.get('versuche') or [])[-14:]:
        y -= 16
        tech = f"{'mit' if v.get('ecm') == 'yes' else 'ohne'} Fehlerkorrektur, bis {v.get('rate')} bit/s"
        text = f"{v.get('nr')}. {str(v.get('zeit') or '')[11:16]} Uhr: {GRUND_TEXT.get(str(v.get('grund')), str(v.get('grund')))}"
        if v.get('grund') in ('OK', 'FAX'):
            text += f" ({tech}" + (f"; Meldung: {v.get('faxerror')}" if v.get('faxerror') and v.get('grund') == 'FAX' else '') + ')'
        out += f'56 {y} moveto {ps(text[:105])} show\n'
    out += f'/PhN findfont 8.5 scalefont setfont 0.35 setgray 56 60 moveto {ps("Erstellt von Praxisherz. Das gesendete Dokument folgt auf den nächsten Seiten.")} show\nshowpage\n'
    return out


def ablegen(jobdir: Path, job: dict, ok: bool) -> None:
    """Bericht (PDF, dann JSON) und Original in die Ausgangsordner legen, Auftrag entfernen."""
    ziel = BASE / ('sendeberichte' if ok else 'sendefehler/berichte')
    original = BASE / ('sendeberichte/eingang' if ok else 'sendefehler/eingang')
    for d in (ziel, original):
        d.mkdir(mode=0o770, parents=True, exist_ok=True)
    stamm = f"{name_sicher(job)}__{job.get('job_id')}"
    job['status'] = 'OK' if ok else 'FAILED'
    job['finalized_at'] = jetzt()
    job.pop('live', None)
    quelle = next((p for p in (jobdir / 'source.pdf', jobdir / 'doc.pdf') if p.is_file()), None)
    if quelle:
        shutil.copyfile(quelle, original / f'.{stamm}.pdf.teil')
        os.chmod(original / f'.{stamm}.pdf.teil', 0o660)
        os.replace(original / f'.{stamm}.pdf.teil', original / f'{stamm}.pdf')
    seite = jobdir / 'bericht.ps'
    seite.write_text(bericht_ps(job, ok), encoding='latin-1')
    teil = ziel / f'.{stamm}.pdf.teil'
    doc = jobdir / 'doc.pdf'
    r = subprocess.run([GS, '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sDEVICE=pdfwrite', '-o', str(teil), str(seite)] + ([str(doc)] if doc.is_file() else []),
                       capture_output=True, text=True, timeout=600)
    if r.returncode != 0 and doc.is_file():      # Dokument nicht lesbar: wenigstens die Berichtsseite
        r = subprocess.run([GS, '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sDEVICE=pdfwrite', '-o', str(teil), str(seite)], capture_output=True, text=True, timeout=120)
    if r.returncode == 0 and teil.is_file():
        os.chmod(teil, 0o660)
        os.replace(teil, ziel / f"{stamm}__{'OK' if ok else 'FAILED'}.pdf")
    else:
        teil.unlink(missing_ok=True)
    schreiben(ziel / f'{stamm}.json', job)
    shutil.rmtree(jobdir, ignore_errors=True)
    log(f"{job.get('job_id')}: {'gesendet' if ok else 'nicht gesendet (' + str((job.get('result') or {}).get('reason')) + ')'}")


def scheitern(jobdir: Path, job: dict, reason: str) -> None:
    job.setdefault('result', {})['reason'] = reason
    ablegen(jobdir, job, False)


# ---- Ablauf -----------------------------------------------------------------------------------------------------
def faellig(job: dict) -> bool:
    try:
        wann = datetime.fromisoformat(str((job.get('retry') or {}).get('next_try_at') or ''))
    except ValueError:
        return True
    return wann.timestamp() <= time.time()


def naechster() -> Path | None:
    """Ältester fälliger Auftrag der Warteschlange; abgebrochene werden gleich abgeschlossen."""
    for d in sorted((p for p in (BASE / 'queue').glob('*') if p.is_dir() and JOB.match(p.name)), key=lambda p: p.name):
        job = lesen(d / 'job.json')
        if job is None:
            if time.time() - d.stat().st_mtime > 600:      # nie fertig angelegt
                shutil.rmtree(d, ignore_errors=True)
            continue
        if (job.get('cancel') or {}).get('requested'):
            job['job_id'] = d.name
            scheitern(d, job, 'cancelled')
            continue
        if faellig(job):
            return d
    return None


def unterbrochene() -> None:
    """Beim Start: Was in processing/ liegt, wurde unterbrochen. Nie von selbst erneut senden."""
    for d in sorted(p for p in (BASE / 'processing').glob('*') if p.is_dir()):
        job = lesen(d / 'job.json') or {}
        job['job_id'] = d.name
        scheitern(d, job, 'UNTERBROCHEN')


def versuch(jobdir: Path, zugang: dict, ami_klasse=Ami) -> float:
    """Einen Auftrag einen Schritt weiterbringen. Liefert die Pause danach in Sekunden."""
    job = lesen(jobdir / 'job.json') or {}
    job['job_id'] = jobdir.name
    ziel = nummer(job)
    arbeit = BASE / 'processing' / jobdir.name
    (BASE / 'processing').mkdir(mode=0o770, exist_ok=True)
    os.replace(jobdir, arbeit)
    tiff = arbeit / 'fax.tif'
    try:
        if len(ziel) < 3:
            raise RuntimeError('Faxnummer fehlt.')
        if not tiff.is_file():
            job['status'] = 'preparing'
            merken(arbeit, job)
            job.setdefault('result', {})['pages'] = tiff_erzeugen(arbeit / 'doc.pdf', tiff)
    except (RuntimeError, OSError, subprocess.SubprocessError) as e:
        log(f'{arbeit.name}: {e}')
        scheitern(arbeit, job, 'DOKUMENT')
        return 0
    ecm, rate = stufe(job)
    nr = len([v for v in job.get('versuche') or [] if v.get('grund') != 'BELEGT']) + 1
    job['status'] = 'calling'
    job['attempt'] = {'current': nr, 'max': max(nr, REGELN['FAX'][0]), 'started_at': jetzt()}
    job['live'] = {'asterisk_fax': {'total_pages': (job.get('result') or {}).get('pages')}}
    merken(arbeit, job)

    def melden(status: str) -> None:
        job['status'] = status
        merken(arbeit, job)

    ami = None
    try:
        ami = ami_klasse(zugang)
        erg = anrufen(ami, arbeit.name, ziel, tiff, ecm, rate, arbeit, melden)
    except (OSError, RuntimeError) as e:
        log(f'{arbeit.name}: Telefonanlage nicht erreichbar ({e})')
        erg = {'ecm': ecm, 'rate': rate, 'dialstatus': 'CHANUNAVAIL'}
    finally:
        if ami:
            ami.zu()
    g = grund(erg)
    res = job.setdefault('result', {})
    res.update(faxstatus=erg.get('faxstatus', ''), faxerror=erg.get('faxerror', ''), dialstatus=erg.get('dialstatus', ''), hangupcause=erg.get('hangupcause', ''),
               bitrate=erg.get('bitrate', ''), faxpages_sent=erg.get('seiten', ''), reason=g)
    job.setdefault('versuche', []).append({'nr': nr, 'zeit': jetzt(), 'grund': g, 'ecm': ecm, 'rate': rate, 'faxerror': erg.get('faxerror', ''),
                                           'dialstatus': erg.get('dialstatus', ''), 'seiten': erg.get('seiten', '')})
    job['attempt']['last_reason'] = g
    if g == 'OK':
        ablegen(arbeit, job, True)
        return PAUSE_NACH_FAX
    if erg.get('abbruch') or abbruch(arbeit):
        job['cancel'] = (lesen(arbeit / 'job.json') or {}).get('cancel') or {'requested': True}
        scheitern(arbeit, job, 'cancelled')
        return PAUSE_NACH_FAX
    pause = None if erg.get('zeit') else weiter(job, g)
    if pause is None:
        scheitern(arbeit, job, 'ZEIT' if erg.get('zeit') else g)
        return PAUSE_NACH_FAX
    job['status'] = 'retry'
    job['retry'] = {'next_try_at': datetime.fromtimestamp(time.time() + pause).astimezone().replace(microsecond=0).isoformat(), 'last_reason': g, 'max': job['attempt']['max']}
    job.pop('live', None)
    merken(arbeit, job)
    os.replace(arbeit, BASE / 'queue' / arbeit.name)
    log(f'{arbeit.name}: Versuch {nr} – {GRUND_TEXT.get(g, g)}; nächster Versuch in {pause} s')
    return 2 if g == 'BELEGT' else PAUSE_NACH_FAX


def zugang_lesen() -> dict | None:
    fax = lesen(DATA / 'fax.json')
    ami = lesen(DATA / 'ami.json')
    return ami if fax and ami and fax.get('aktiv') and ami.get('secret') and BASE.is_dir() else None


def main() -> int:
    gesagt = False
    while not zugang_lesen():
        if not gesagt:
            log('Faxkanal noch nicht eingerichtet (Faxleitung oder Austauschordner fehlt); warte.')
            gesagt = True
        time.sleep(30)
    for d in ('queue', 'processing'):
        (BASE / d).mkdir(mode=0o770, exist_ok=True)
    sperre = open(BASE / '.fax-dienst.lock', 'w')
    try:
        fcntl.flock(sperre, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        log('läuft schon.')
        return 0
    unterbrochene()
    log('bereit.')
    while True:
        zugang = zugang_lesen()
        jobdir = naechster() if zugang else None
        if not jobdir:
            time.sleep(1 if zugang else 30)
            continue
        try:
            time.sleep(versuch(jobdir, zugang))
        except Exception as e:       # ein Auftrag darf den Dienst nie anhalten  # noqa: BLE001
            log(f'{jobdir.name}: unerwarteter Fehler ({type(e).__name__}: {e})')
            for ort in (BASE / 'processing' / jobdir.name, jobdir):
                if ort.is_dir():
                    try:
                        scheitern(ort, (lesen(ort / 'job.json') or {}) | {'job_id': ort.name}, 'OTHER')
                    except OSError:
                        shutil.rmtree(ort, ignore_errors=True)
            time.sleep(5)


if __name__ == '__main__':
    sys.exit(main())
