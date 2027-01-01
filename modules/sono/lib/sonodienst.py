#!/usr/bin/python3
"""Praxisherz, Modul Sono: Hintergrunddienst (läuft als ph-sono).

- nimmt an den Ports 11112 (Warteliste) und 11113 (Bilder) nur eingerichtete Sonogeräte an (sonotor.py) und gibt sie an die Programme
  wlmscpfs und storescp aus dem Ubuntu-Paket dcmtk weiter,
- schreibt je Sonogerät die Warteliste aus den offenen Aufträgen der Datenbank,
- wandelt empfangene Bilder in JPEG bzw. MP4, ordnet sie der Untersuchung zu und liest Messberichte,
- stößt die Ablage im Netzwerkordner an (lib/haken.php ablage) und räumt auf.

Ins Protokoll kommen nur Zahlen und Gerätenamen, nie Patientendaten."""
from __future__ import annotations

import errno
import hashlib
import json
import os
import re
import secrets
import shutil
import socket
import sqlite3
import subprocess
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import pydicom  # noqa: E402
from pydicom.dataset import Dataset, FileMetaDataset  # noqa: E402

import fristen  # noqa: E402
import sonobild  # noqa: E402
import sonosr  # noqa: E402
import sonotor  # noqa: E402

DATEN = os.environ.get('PRAXISHERZ_DATEN', '/var/lib/praxisherz/sono')
PORT_WL = int(os.environ.get('SONO_PORT_WARTELISTE', '11112'))
PORT_BILD = int(os.environ.get('SONO_PORT_BILDER', '11113'))
WURZEL = '1.2.826.0.1.3680043.8.498.'          # UID-Wurzel von pydicom (frei verwendbar)
RUHE = 1.5                                     # Sekunden, die eine empfangene Datei unverändert liegen muss
ABLAGE_TAKT = 10
ABLAGE_PAUSE = 300                             # nach einem Lauf, der nichts bewegt hat (z. B. Ziel in der Basis entfernt)
PLATZ_MIN = 200 << 20                          # weniger frei: ein Fehler beim Wandeln liegt am Server, nicht an der Datei
SERVERFEHLER = {errno.ENOSPC, errno.EDQUOT, errno.EIO, errno.EMFILE, errno.ENFILE, errno.ENOMEM, errno.EROFS, errno.EACCES, errno.EPERM, errno.EAGAIN}
FEHLER_MAX = 2 << 30                           # so viele Bytes nicht lesbarer Empfangsdateien (Ordner fehler) höchstens, auch ohne Löschfrist
ARTEN = {'abdomen': 'Sonographie Abdomen', 'urogenital': 'Sonographie Urogenital', 'carotis': 'Duplex Carotiden', 'echo': 'Echokardiographie',
         'venen': 'Sonographie Beinvenen', 'schilddruese': 'Sonographie Schilddruese', 'thorax': 'Thoraxsonographie', 'aorta': 'Aortenscreening',
         'frei': 'Sonographie'}
# Feste Kennung je Untersuchungsart in der Warteliste (Schema 99PH); Geräte, die das können, ordnen ihr eine Voreinstellung zu.
KENNUNG = {'abdomen': 'ABD', 'urogenital': 'URO', 'carotis': 'CAR', 'echo': 'ECHO', 'venen': 'VEN', 'schilddruese': 'SD', 'thorax': 'THX', 'aorta': 'AO', 'frei': 'SONO'}
ZUSTAND = {'ablage': 0.0, 'proc': None, 'aufraeumen': 0.0, 'stand': 0.0, 'lage': None}
STAU: dict[str, tuple[int, float]] = {}        # Ordner → (Versuche, nicht vor)


def log(text: str) -> None:
    print(text, flush=True)


def db(daten: str = DATEN) -> sqlite3.Connection:
    c = sqlite3.connect(os.path.join(daten, 'sono.db'), timeout=10, isolation_level=None)
    c.row_factory = sqlite3.Row
    c.execute('PRAGMA busy_timeout=10000')
    c.execute('PRAGMA foreign_keys=ON')
    return c


def wert(c, name: str, vorgabe: str = '') -> str:
    z = c.execute('SELECT wert FROM einstellungen WHERE name=?', (name,)).fetchone()
    return str(z['wert']) if z else vorgabe


def uid(text: str) -> str:
    """Feste Kennung aus einem Text (gleicher Text, gleiche Kennung)."""
    return (WURZEL + str(int(hashlib.sha256(text.encode()).hexdigest()[:30], 16)))[:64]


# ---- Warteliste -------------------------------------------------------------------------------------------------------------

GEHEIM: dict[str, str] = {}                    # Servername eines Geräts → Zufallsname seiner Warteliste, solange der Dienst läuft (sonotor.py)


def geheimname(server_ae: str) -> str:
    if server_ae not in GEHEIM:
        GEHEIM[server_ae] = ''.join(secrets.choice('ABCDEFGHJKLMNPQRSTUVWXYZ23456789') for _ in range(16))
    return GEHEIM[server_ae]


def _pn(s, zeichensatz: str) -> str:
    nach, vor = (s['nachname'] or '').strip(), (s['vorname'] or '').strip()
    name = f'{nach}^{vor}' if nach else (s['name'] or '').strip()
    name = ''.join(z for z in name if z >= ' ' and z not in '\\=')[:60]
    return name if zeichensatz == 'utf8' else name.encode('latin-1', 'replace').decode('latin-1')


def wartelisten_eintrag(s, geraet) -> bytes:
    """Eine Zeile der Warteliste als DICOM-Datei (Modality Worklist) für ein Gerät."""
    import io
    zs = geraet['zeichensatz']
    titel = ARTEN.get(s['art'], ARTEN['frei'])
    ds = Dataset()
    ds.SpecificCharacterSet = 'ISO_IR 192' if zs == 'utf8' else 'ISO_IR 100'
    ds.AccessionNumber = s['nr']
    ds.ReferringPhysicianName = ''
    ds.PatientName = _pn(s, zs)
    ds.PatientID = s['nummer'] or s['nr']
    ds.PatientBirthDate = (s['geburtsdatum'] or '').replace('-', '')
    ds.PatientSex = {'m': 'M', 'w': 'F', 'd': 'O'}.get(s['geschlecht'], '')
    ds.StudyInstanceUID = s['uid']
    ds.RequestedProcedureDescription = titel
    ds.RequestedProcedureID = s['nr']
    kennung = Dataset()
    kennung.CodeValue = KENNUNG.get(s['art'], KENNUNG['frei'])
    kennung.CodingSchemeDesignator = '99PH'
    kennung.CodeMeaning = titel
    ds.RequestedProcedureCodeSequence = [kennung]
    schritt = Dataset()
    schritt.Modality = 'US'
    schritt.ScheduledStationAETitle = geraet['ae']
    zeit = time.localtime(int(s['erstellt']))
    schritt.ScheduledProcedureStepStartDate = time.strftime('%Y%m%d', zeit)
    schritt.ScheduledProcedureStepStartTime = time.strftime('%H%M%S', zeit)
    schritt.ScheduledPerformingPhysicianName = ''
    schritt.ScheduledProcedureStepDescription = titel
    schritt.ScheduledProcedureStepID = s['nr']
    schritt.ScheduledProtocolCodeSequence = [kennung]
    ds.ScheduledProcedureStepSequence = [schritt]
    ds.file_meta = FileMetaDataset()
    ds.file_meta.TransferSyntaxUID = '1.2.840.10008.1.2.1'
    ds.file_meta.MediaStorageSOPClassUID = '1.2.840.10008.5.1.4.31'
    ds.file_meta.MediaStorageSOPInstanceUID = uid('wl:' + s['uid'] + ':' + geraet['ae'])
    ds.file_meta.ImplementationClassUID = WURZEL + '1'
    puffer = io.BytesIO()
    try:
        ds.save_as(puffer, enforce_file_format=True, little_endian=True, implicit_vr=False)      # pydicom ab 3.0
    except TypeError:
        ds.is_little_endian, ds.is_implicit_VR = True, False
        ds.save_as(puffer, write_like_original=False)
    return puffer.getvalue()


EINTRAEGE: dict[tuple, bytes] = {}             # (Zeile des Auftrags, Zeile des Geräts) → fertiger Eintrag; nur was gerade auf einer Warteliste steht


def warteliste_abgleichen(c, daten: str = DATEN, jetzt=time.time) -> int:
    """Schreibt je Gerät die Dateien der Warteliste (<daten>/warteliste/<Zufallsname des Geräts>/<Auftrag>.wl) und entfernt erledigte. Rückgabe: Zahl der Einträge."""
    wurzel = os.path.join(daten, 'warteliste')
    os.makedirs(wurzel, mode=0o700, exist_ok=True)
    stunden = max(1, min(72, int(wert(c, 'warteliste_stunden', '16') or 16)))
    ab = int(jetzt()) - stunden * 3600
    offen = c.execute("SELECT * FROM studien WHERE status IN ('warteliste', 'bilder') AND quelle != 'geraet' AND erstellt > ? ORDER BY erstellt", (ab,)).fetchall()
    geraete = c.execute('SELECT * FROM geraete WHERE aktiv=1').fetchall()
    soll: dict[str, dict[str, bytes]] = {}
    fertig: dict[tuple, bytes] = {}
    for g in geraete:
        dateien = soll[geheimname(g['server_ae'])] = {}
        for s in offen:
            if int(s['geraet']) in (0, int(g['id'])):
                # Ein Eintrag hängt nur von diesen beiden Zeilen ab: Jede Änderung ergibt einen anderen Schlüssel und wird sofort neu gebaut.
                schluessel = (tuple(s), tuple(g))
                inhalt = EINTRAEGE.get(schluessel)
                dateien[s['nr'] + '.wl'] = fertig[schluessel] = wartelisten_eintrag(s, g) if inhalt is None else inhalt
    EINTRAEGE.clear()                                   # Erledigtes und frühere Fassungen vergessen
    EINTRAEGE.update(fertig)
    zahl = 0
    for ae, dateien in soll.items():
        ordner = os.path.join(wurzel, ae)
        os.makedirs(ordner, mode=0o700, exist_ok=True)
        sperre = os.path.join(ordner, 'lockfile')
        if not os.path.exists(sperre):
            open(sperre, 'wb').close()
        for name, inhalt in dateien.items():
            pfad = os.path.join(ordner, name)
            zahl += 1
            try:
                with open(pfad, 'rb') as f:
                    if f.read() == inhalt:
                        continue
            except OSError:
                pass
            neu = os.path.join(ordner, '.' + name + '.neu')
            with open(os.open(neu, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600), 'wb') as f:
                f.write(inhalt)
            os.replace(neu, pfad)
        for name in os.listdir(ordner):
            if name.endswith('.wl') and name not in dateien:
                os.unlink(os.path.join(ordner, name))
    for ae in os.listdir(wurzel):                       # Ordner entfernter Geräte: nur eigene Dateien löschen
        ordner = os.path.join(wurzel, ae)
        if ae in soll or not os.path.isdir(ordner):
            continue
        for name in os.listdir(ordner):
            if name == 'lockfile' or name.endswith('.wl') or name.endswith('.neu'):
                os.unlink(os.path.join(ordner, name))
        try:
            os.rmdir(ordner)
        except OSError:
            pass
    return zahl


# ---- Bildempfang ------------------------------------------------------------------------------------------------------------

def _text(ds, name: str, laenge: int = 80) -> str:
    return ' '.join(str(ds.get(name, '') or '').split())[:laenge]


def studie_finden(c, ds, geraet: int, jetzt: int):
    """Untersuchung zu einer empfangenen Datei: über die Kennung der Warteliste, die Auftragsnummer oder die Patientennummer; sonst eine neue ohne Auftrag."""
    u, nr, pid = _text(ds, 'StudyInstanceUID', 64), _text(ds, 'AccessionNumber', 16), _text(ds, 'PatientID', 64)
    # Die Warteliste nennt dem Gerät die Patientennummer bzw. ohne eine die Auftragsnummer: Steht in der Datei etwas anderes, gehört sie nicht zu diesem Auftrag.
    # Eine Untersuchung ohne Auftrag kennt nur das Gerät selbst (seine eigene Kennung); dort darf der Patient inzwischen von Hand zugeordnet sein.
    kurz = pid.lstrip('0') if pid.isalnum() else ''

    def passt(z) -> bool:
        if not z:
            return False
        if z['uid'] == u and (z['quelle'] == 'geraet' or not kurz):
            return True
        return kurz != '' and kurz in (str(z['nummer']).lstrip('0'), z['nr'])
    z = c.execute('SELECT * FROM studien WHERE uid=?', (u,)).fetchone() if u else None
    if not passt(z):
        z = c.execute('SELECT * FROM studien WHERE nr=?', (nr,)).fetchone() if nr else None
        z = z if passt(z) else None
    ersatz = uid(f'ohne:{u}:{pid}')              # Kennung schon an einen anderen Patienten vergeben: eigene Untersuchung, alle ihre Bilder zusammen
    if not z and u:
        z = c.execute('SELECT * FROM studien WHERE uid=?', (ersatz,)).fetchone()
    if not z and pid:
        z = c.execute("SELECT * FROM studien WHERE nummer=? AND status IN ('warteliste', 'bilder') AND geraet IN (0, ?) AND erstellt > ? ORDER BY erstellt DESC LIMIT 1",
                      (pid, geraet, jetzt - 16 * 3600)).fetchone()
    if z:
        return z
    pn = ds.get('PatientName', None)
    nach = ' '.join(str(getattr(pn, 'family_name', '') or '').split())[:80]
    vor = ' '.join(str(getattr(pn, 'given_name', '') or '').split())[:80]
    name = (vor + ' ' + nach).strip() or 'Ohne Namen'
    geb = _text(ds, 'PatientBirthDate', 8)
    geb = f'{geb[:4]}-{geb[4:6]}-{geb[6:8]}' if len(geb) == 8 and geb.isdigit() else ''
    c.execute('BEGIN IMMEDIATE')
    lauf = int(c.execute('SELECT COALESCE(MAX(id), 0) + 1 FROM studien').fetchone()[0])
    kennung = u if u and not c.execute('SELECT 1 FROM studien WHERE uid=?', (u,)).fetchone() else ersatz if u else uid(f'ohne:{lauf}:{jetzt}')
    c.execute("INSERT INTO studien (nr, uid, art, geraet, quelle, nummer, name, vorname, nachname, geburtsdatum, geschlecht, status, erstellt, bilder_zeit) "
              "VALUES (?, ?, 'frei', ?, 'geraet', ?, ?, ?, ?, ?, ?, 'bilder', ?, ?)",
              (f'PH{lauf:08d}', kennung, geraet, pid if pid.isalnum() else '', name, vor, nach, geb,
               {'M': 'm', 'F': 'w', 'O': 'd'}.get(_text(ds, 'PatientSex', 1), ''), jetzt, jetzt))
    c.execute('COMMIT')
    return c.execute('SELECT * FROM studien WHERE uid=?', (kennung,)).fetchone()


def studie_uebernahme(c, ds, nummer: str, jetzt: int):
    """Untersuchung zu einer Datei aus einem alten Bilderordner: gilt als abgeschlossen und dient nur dem Vergleich. Zeit = Untersuchungsdatum der Datei."""
    u = _text(ds, 'StudyInstanceUID', 64) or uid('import:' + nummer + ':' + _text(ds, 'StudyDate', 8) + ':' + _text(ds, 'SOPInstanceUID', 64))
    z = c.execute('SELECT * FROM studien WHERE uid=?', (u,)).fetchone()
    if z:
        return z
    pn = ds.get('PatientName', None)
    nach = ' '.join(str(getattr(pn, 'family_name', '') or '').split())[:80]
    vor = ' '.join(str(getattr(pn, 'given_name', '') or '').split())[:80]
    pid = nummer or _text(ds, 'PatientID', 32).lstrip('0')
    geb = _text(ds, 'PatientBirthDate', 8)
    geb = f'{geb[:4]}-{geb[4:6]}-{geb[6:8]}' if len(geb) == 8 and geb.isdigit() else ''
    tag = _text(ds, 'StudyDate', 8) or _text(ds, 'ContentDate', 8)
    try:
        zeit = int(time.mktime(time.strptime(tag + '1200', '%Y%m%d%H%M')))
    except ValueError:
        zeit = jetzt
    c.execute('BEGIN IMMEDIATE')
    lauf = int(c.execute('SELECT COALESCE(MAX(id), 0) + 1 FROM studien').fetchone()[0])
    c.execute("INSERT INTO studien (nr, uid, art, geraet, quelle, nummer, name, vorname, nachname, geburtsdatum, geschlecht, status, erstellt, bilder_zeit, "
              "uebertragen, pdf_abgelegt) VALUES (?, ?, 'frei', 0, 'import', ?, ?, ?, ?, ?, ?, 'uebertragen', ?, ?, ?, ?)",
              (f'PH{lauf:08d}', u, pid if pid.isalnum() else '', (vor + ' ' + nach).strip() or ('Patient ' + pid if pid else 'Ohne Namen'), vor, nach, geb,
               {'M': 'm', 'F': 'w', 'O': 'd'}.get(_text(ds, 'PatientSex', 1), ''), zeit, zeit, jetzt, jetzt))
    c.execute('COMMIT')
    return c.execute('SELECT * FROM studien WHERE uid=?', (u,)).fetchone()


def datei_verarbeiten(c, pfad: str, daten: str = DATEN, jetzt=time.time, uebernahme: str | None = None) -> str:
    """Eine empfangene DICOM-Datei einordnen. Rückgabe: 'bild', 'messwerte', 'doppelt', 'unbekannt' (Gerät nicht eingerichtet) oder 'fehler'.

    uebernahme = Patientennummer aus dem Ordnernamen ('' = aus der Datei): Datei stammt aus einem alten Bilderordner, nicht von einem Gerät."""
    ds = pydicom.dcmread(pfad, stop_before_pixels=True)
    nun = int(jetzt())
    if uebernahme is not None:
        sop = _text(ds, 'SOPInstanceUID', 64)
        if sop and c.execute('SELECT 1 FROM bilder WHERE sop=?', (sop,)).fetchone():
            return 'doppelt'
        if sonosr.ist_bericht(ds) or 'PixelData' not in pydicom.dcmread(pfad, specific_tags=['PixelData']):
            return 'fehler'
        s = studie_uebernahme(c, ds, uebernahme, nun)
        nr = int(c.execute('SELECT COALESCE(MAX(nr), 0) + 1 FROM bilder WHERE studie=?', (s['id'],)).fetchone()[0])
        eintraege = sonobild.verarbeiten(pfad, os.path.join(daten, 'studien', str(int(s['id']))), nr, wert(c, 'clips', 'video'))
        c.execute('BEGIN IMMEDIATE')
        for e in eintraege:
            c.execute('INSERT INTO bilder (studie, nr, art, datei, film, sop, zeit, abgelegt, breite, hoehe) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                      (s['id'], e['nr'], e['art'], e['datei'], e['film'], sop, nun, nun, e['breite'], e['hoehe']))
        c.execute('COMMIT')
        return 'bild'
    ae = ' '.join(str(ds.file_meta.get('SourceApplicationEntityTitle', '') or '').split())[:16]
    g = c.execute('SELECT * FROM geraete WHERE aktiv=1 AND UPPER(ae)=UPPER(?)', (ae,)).fetchone()
    if not g:
        c.execute('INSERT INTO unbekannt (ae, zeit, zahl) VALUES (?, ?, 1) ON CONFLICT(ae) DO UPDATE SET zeit=excluded.zeit, zahl=zahl+1', (ae or '(ohne Namen)', nun))
        return 'unbekannt'
    c.execute('UPDATE geraete SET gesehen=? WHERE id=?', (nun, g['id']))
    sop = _text(ds, 'SOPInstanceUID', 64)
    if sop and (c.execute('SELECT 1 FROM bilder WHERE sop=?', (sop,)).fetchone() or c.execute('SELECT 1 FROM messwerte WHERE sop=?', (sop,)).fetchone()):
        return 'doppelt'
    s = studie_finden(c, ds, int(g['id']), nun)
    if sonosr.ist_bericht(ds):
        werte = sonosr.messwerte(pydicom.dcmread(pfad))
        c.execute('BEGIN IMMEDIATE')
        for w in werte:
            c.execute('INSERT INTO messwerte (studie, sop, code, schema, bedeutung, wert, einheit, pfad) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                      (s['id'], sop, w['code'], w['schema'], w['bedeutung'], w['wert'], w['einheit'], w['pfad']))
        c.execute('UPDATE studien SET geraet=CASE WHEN geraet=0 THEN ? ELSE geraet END WHERE id=?', (g['id'], s['id']))
        c.execute('COMMIT')
        return 'messwerte'
    ordner = os.path.join(daten, 'studien', str(int(s['id'])))
    nr = int(c.execute('SELECT COALESCE(MAX(nr), 0) + 1 FROM bilder WHERE studie=?', (s['id'],)).fetchone()[0])
    eintraege = sonobild.verarbeiten(pfad, ordner, nr, wert(c, 'clips', 'video'))
    c.execute('BEGIN IMMEDIATE')
    for e in eintraege:
        c.execute('INSERT INTO bilder (studie, nr, art, datei, film, sop, zeit, breite, hoehe) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                  (s['id'], e['nr'], e['art'], e['datei'], e['film'], sop, nun, e['breite'], e['hoehe']))
    c.execute("UPDATE studien SET status=CASE WHEN status='warteliste' THEN 'bilder' ELSE status END, bilder_zeit=?, geraet=CASE WHEN geraet=0 THEN ? ELSE geraet END WHERE id=?",
              (nun, g['id'], s['id']))
    c.execute('COMMIT')
    return 'bild'


def _serverfehler(exc: Exception, daten: str, versuche: int = 0) -> bool:
    """Liegt es am Server (Platte voll, Datenbank gesperrt …) statt an der Datei? Dann darf die Datei auf keinen Fall weg."""
    if isinstance(exc, subprocess.CalledProcessError):
        if exc.returncode in (126, 127):                                 # /usr/bin/nice findet das Wandelprogramm nicht
            return True
        if exc.returncode in (-9, 137) and versuche < 5:                 # vom System beendet (Speichermangel); danach liegt es an dieser Datei
            return True
    if isinstance(exc, (sqlite3.OperationalError, MemoryError)) or (isinstance(exc, OSError) and exc.errno in SERVERFEHLER):
        return True
    if isinstance(exc, FileNotFoundError) and str(exc.filename or '').startswith('/usr/bin/'):       # Wandelprogramm fehlt
        return True
    try:
        return shutil.disk_usage(daten).free < PLATZ_MIN                 # ffmpeg und dcmtk melden eine volle Platte nur als Fehlschlag
    except OSError:
        return True


def _beiseite(pfad: str, daten: str) -> None:
    """Nicht lesbare Datei nach <daten>/fehler legen: Das Gerät hat sie schon als angenommen gemeldet, sie soll nicht spurlos verschwinden."""
    ziel = os.path.join(daten, 'fehler')
    os.makedirs(ziel, mode=0o700, exist_ok=True)
    os.utime(pfad)                                                       # die Frist zählt ab jetzt
    os.replace(pfad, os.path.join(ziel, f'{int(time.time())}_{os.path.basename(pfad)}'))


def eingang_verarbeiten(c, daten: str = DATEN, jetzt=time.time, ordner: str = 'eingang') -> dict:
    """Alle fertig empfangenen Dateien im Eingang verarbeiten; die DICOM-Datei wird danach gelöscht (behalten werden JPEG bzw. MP4).

    Eine nicht lesbare Datei kommt nach „fehler“. Bei einem Fehler des Servers (volle Platte) bleibt alles liegen und wird mit wachsender
    Pause erneut versucht.

    ordner 'import' = DICOM-Dateien aus der Übernahme alter Bilderordner (Dateiname „<Patientennummer>_<Kennung>.dcm“)."""
    eingang = os.path.join(daten, ordner)
    zahl = {'bild': 0, 'messwerte': 0, 'doppelt': 0, 'unbekannt': 0, 'fehler': 0}
    versuche, nicht_vor = STAU.get(ordner, (0, 0.0))
    if jetzt() < nicht_vor <= jetzt() + 600:
        return zahl
    try:
        namen = sorted(os.listdir(eingang))
    except OSError:
        return zahl
    for name in namen:
        pfad = os.path.join(eingang, name)
        try:
            alter = jetzt() - os.stat(pfad).st_mtime
        except OSError:
            continue
        if not os.path.isfile(pfad) or alter < RUHE or (ordner == 'import' and not name.endswith('.dcm')):
            continue
        try:
            ergebnis = datei_verarbeiten(c, pfad, daten, jetzt, name.split('_')[0] if ordner == 'import' else None)
        except sonobild.Nichtunterstuetzt as exc:
            ergebnis = 'fehler'
            log(f'Bild nicht übernommen: {exc}')
        except Exception as exc:                                   # kaputte oder noch unvollständige Datei
            if c.in_transaction:
                c.execute('ROLLBACK')
            if _serverfehler(exc, daten, versuche):
                pause = min(300, 10 * 2 ** min(versuche, 5))
                STAU[ordner] = (versuche + 1, jetzt() + pause)
                log(f'Empfangene Dateien warten, der Server kann gerade nicht speichern ({type(exc).__name__}); nächster Versuch in {pause} s.')
                return zahl
            if alter < 120:
                continue
            ergebnis = 'fehler'
            log(f'Empfangene Datei nicht lesbar: {type(exc).__name__}')
        zahl[ergebnis] += 1
        try:
            if ergebnis == 'fehler':
                _beiseite(pfad, daten)
            else:
                os.unlink(pfad)
        except OSError:
            pass
    STAU.pop(ordner, None)
    if zahl['fehler'] and ordner == 'eingang':
        c.execute("INSERT INTO einstellungen (name, wert) VALUES ('empfang_fehler', ?) ON CONFLICT(name) DO UPDATE SET wert=excluded.wert", (str(int(jetzt())),))
    return zahl


# ---- Ablage, Aufräumen, Dienste ---------------------------------------------------------------------------------------------

def ablage_anstossen(c, jetzt=time.monotonic, starten=None) -> bool:
    """Startet den Ablage-Lauf (PHP: Netzwerkordner über die Basis) höchstens alle ABLAGE_TAKT Sekunden und nie doppelt."""
    proc = ZUSTAND['proc']
    if proc is not None and proc.poll() is None:
        return False
    ZUSTAND['proc'] = None
    if jetzt() - ZUSTAND['ablage'] < ABLAGE_TAKT or wert(c, 'ablage_ziel') == '':
        return False
    # dieselbe Bedingung wie in Uebertragung::ablage: Bilder ohne Patientennummer warten dort bis zu einem Tag
    bilder = c.execute("SELECT COUNT(*) FROM bilder b JOIN studien s ON s.id=b.studie WHERE b.abgelegt=0 AND s.quelle != 'import' AND s.status != 'abgebrochen' "
                       "AND (s.nummer != '' OR s.status = 'uebertragen' OR s.bilder_zeit < ?)", (int(time.time()) - 86400,)).fetchone()[0]
    pdfs = c.execute("SELECT COUNT(*) FROM studien WHERE status='uebertragen' AND pdf_abgelegt=0 AND quelle != 'import'").fetchone()[0]
    if not bilder and not pdfs:
        return False
    lage = (bilder, pdfs, wert(c, 'ablage_ziel'))
    if lage == ZUSTAND['lage'] and jetzt() - ZUSTAND['ablage'] < ABLAGE_PAUSE:
        return False                 # der letzte Lauf hat nichts bewegt: warten, bis ein Bild dazukommt oder das Ziel wechselt
    ZUSTAND['lage'] = lage
    ZUSTAND['ablage'] = jetzt()
    starten = starten or (lambda: subprocess.Popen(['/usr/bin/php', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'haken.php'), 'ablage']))
    ZUSTAND['proc'] = starten()
    return True


def _reste_entfernen(daten: str, nun: int) -> None:
    """Abgebrochene Übernahmen (import/teil-…) und Zwischenordner nach einem Tag, nicht lesbare Dateien nach ihrer Löschfrist bzw. über FEHLER_MAX."""
    def eintraege(ordner: str) -> list:
        try:
            with os.scandir(os.path.join(daten, ordner)) as liste:
                return [(e.stat(follow_symlinks=False), e) for e in liste]
        except OSError:
            return []

    for ordner in ('import', 'eingang'):
        for st, e in eintraege(ordner):
            if st.st_mtime > nun - 86400:
                continue
            if e.is_dir(follow_symlinks=False) and e.name.startswith('tmp'):
                shutil.rmtree(e.path, ignore_errors=True)
            elif ordner == 'import' and e.name.startswith('teil-') and e.is_file(follow_symlinks=False):
                os.unlink(e.path)
    grenze = fristen.fuer('sono').grenze('fehler', None, nun)          # None = nach der Zeit nichts löschen
    summe = 0
    for st, e in sorted(eintraege('fehler'), key=lambda x: -x[0].st_mtime):
        summe += st.st_size
        if e.is_file(follow_symlinks=False) and ((grenze is not None and st.st_mtime < grenze) or summe > FEHLER_MAX):
            os.unlink(e.path)


def behalten(c) -> int | None:
    """Monate aus den früheren Einstellungen des Moduls (0 = unbegrenzt); gilt, bis die Basis einen eigenen Wert hat. None = nie gespeichert."""
    w = wert(c, 'behalten_monate').strip()
    return min(240, int(w)) if re.fullmatch(r'[0-9]{1,6}', w) else None


def aufraeumen(c, daten: str = DATEN, jetzt=time.time) -> int:
    """Bilder nach der Löschfrist auslagern (fristen.json, None = behalten): große Dateien liegen dann nur noch im Netzwerkordner; abgelaufene Zugänge entfernen."""
    nun = int(jetzt())
    c.execute('DELETE FROM kontexte WHERE bis < ?', (nun,))
    c.execute('DELETE FROM starts WHERE bis < ?', (nun,))
    c.execute('DELETE FROM unbekannt WHERE zeit < ?', (nun - 30 * 86400,))
    _reste_entfernen(daten, nun)
    f = fristen.fuer('sono')                   # bei jedem Lauf neu lesen
    if (grenze := f.grenze('bilder', behalten(c), nun)) is None:
        return 0
    geholt = f.grenze('geholt', None, nun)
    weg = 0
    # Auslagern: die große Datei (Bild, bei Clips der Film) liegt im Netzwerkordner und wird hier gelöscht; Vorschaubild und Eintrag bleiben,
    # damit die Untersuchung sichtbar bleibt und die Bilder bei Bedarf zurückgeholt werden können. Zurückgeholte bleiben bis zu ihrer eigenen Frist.
    # abgelegt = Uhrzeit der Ablage; 1 = Kopie aus einer Übernahme (Studien::ausUebernahme), die nie im Netzwerkordner lag und deshalb hier bleibt.
    alt = ("SELECT b.id, b.studie, b.datei, b.film, b.art FROM bilder b JOIN studien s ON s.id=b.studie WHERE s.erstellt < ? AND b.abgelegt > 1 AND b.nas != '' "
           "AND b.ausgelagert = 0 AND b.hol_job = '' AND (b.geholt = 0 OR b.geholt < ?) AND s.quelle != 'import'")
    for b in c.execute(alt, (grenze, -1 if geholt is None else geholt)).fetchall():
        name = b['film'] if b['art'] == 'clip' and b['film'] else b['datei']
        if not name or not re.fullmatch(r'\d{1,6}(-\d{1,4})?\.(jpg|mp4)', name):
            continue
        try:
            os.unlink(os.path.join(daten, 'studien', str(int(b['studie'])), name))
        except OSError:
            pass
        c.execute('UPDATE bilder SET ausgelagert=?, geholt=0 WHERE id=?', (nun, b['id']))
        weg += 1
    return weg


def befehle(daten: str = DATEN, port_wl: int = 0) -> dict[str, list[str]]:
    return {'warteliste': ['/usr/bin/wlmscpfs', '-dfp', os.path.join(daten, 'warteliste'), '-dfr', '-csk', '-dhl', '--max-associations', '20', str(port_wl)],
            'bilder': ['/usr/bin/storescp', '+xa', '-od', os.path.join(daten, 'eingang'), '+uf', '-fe', '.dcm', '-dhl', '--inetd']}


def geraet_pruefen(c, ip: str, name: str, jetzt=time.time):
    """Darf diese Verbindung? Zeile des Geräts oder None. Zählt, von welcher Adresse es kommt, damit die Einstellungen sie zeigen können."""
    nun = int(jetzt())
    g = c.execute('SELECT * FROM geraete WHERE aktiv=1 AND UPPER(ae)=UPPER(?)', (name[:16],)).fetchone()
    if not g:
        return None
    if g['ip'] and g['ip'] != ip:
        c.execute('UPDATE geraete SET ip_fremd=?, ip_fremd_zeit=? WHERE id=?', (ip, nun, g['id']))
        return None
    if g['ip_gesehen'] != ip:
        c.execute('UPDATE geraete SET ip_gesehen=? WHERE id=?', (ip, g['id']))
    return g


def unbekannt_merken(c, name: str) -> None:
    """Name eines nicht eingerichteten Geräts für den Hinweis in den Einstellungen (höchstens 200 verschiedene)."""
    ae = name[:16] or '(ohne Namen)'
    if c.execute('SELECT 1 FROM geraete WHERE UPPER(ae)=UPPER(?)', (ae,)).fetchone():
        return
    if c.execute('SELECT COUNT(*) FROM unbekannt WHERE ae!=?', (ae,)).fetchone()[0] < 200:
        c.execute('INSERT INTO unbekannt (ae, zeit, zahl) VALUES (?, ?, 1) ON CONFLICT(ae) DO UPDATE SET zeit=excluded.zeit, zahl=zahl+1', (ae, int(time.time())))


def warteliste_erlaubt(ip: str, server: str, name: str, daten: str = DATEN) -> str:
    """Zufallsname der Warteliste, die dieses Gerät sehen darf, sonst ''. Der Servername gehört genau zu einem Gerät; Gerätename und Adresse müssen dazu passen."""
    c = db(daten)
    try:
        s = c.execute('SELECT * FROM geraete WHERE aktiv=1 AND server_ae=?', (server,)).fetchone()
        g = geraet_pruefen(c, ip, name)
        # Fragt das Gerät mit einem anderen eigenen Namen als eingetragen, gilt es nur von seiner eingetragenen Adresse
        if s and not (g and g['id'] == s['id']) and not (s['ip'] and s['ip'] == ip):
            if not g:
                unbekannt_merken(c, name)
            return ''
        return geheimname(s['server_ae']) if s else ''
    finally:
        c.close()


def bilder_erlaubt(ip: str, server: str, name: str, daten: str = DATEN) -> str:
    c = db(daten)
    try:
        if geraet_pruefen(c, ip, name):
            return 'ja'
        unbekannt_merken(c, name)
        return ''
    finally:
        c.close()


def platz_da(daten: str = DATEN) -> bool:
    try:
        return shutil.disk_usage(daten).free >= PLATZ_MIN
    except OSError:
        return False


INNEN = {'port': 0}                            # Port des laufenden wlmscpfs, bei jedem Start ein freier


def freier_port() -> int:
    with socket.socket() as s:
        s.bind(('', 0))
        return s.getsockname()[1]


def tore(daten: str = DATEN) -> dict[str, sonotor.Tor]:
    """Die beiden Ports, an denen die Sonogeräte ankommen."""
    return {'warteliste': sonotor.Tor(PORT_WL, lambda *x: warteliste_erlaubt(*x, daten), sonotor.an_warteliste(lambda: INNEN['port']), log=log),
            'bilder': sonotor.Tor(PORT_BILD, lambda *x: bilder_erlaubt(*x, daten), sonotor.an_programm(befehle(daten)['bilder']), lambda: platz_da(daten), log=log)}


GESCHRIEBEN: dict[str, tuple[dict, float, str]] = {}


def fluechtig(daten: str) -> str:
    """Ordner im Arbeitsspeicher (wie PraxisherzModul::fluechtig); gibt es ihn nicht oder darf der Dienst dort nicht schreiben, der Datenordner."""
    o = os.path.join(os.environ.get('PRAXISHERZ_FLUECHTIG') or ('/run/praxisherz' if daten.startswith('/var/lib/praxisherz/') else '/nicht'), os.path.basename(daten))
    return o if os.path.isdir(o) and os.access(o, os.W_OK) else daten


def stand_schreiben(daten: str, laeuft: dict[str, bool], jetzt=time.time) -> None:
    """Zustand für die Seite, im Arbeitsspeicher (nur wenn das nicht geht, im Datenordner): bei jeder Änderung, sonst alle 30 Sekunden
    (Geraete::dienst glaubt ihm 60 Sekunden lang)."""
    d = {'warteliste': laeuft.get('warteliste', False), 'bilder': laeuft.get('bilder', False), 'ports': {'warteliste': PORT_WL, 'bilder': PORT_BILD},
         'stau': any(v > 1 for v, _ in STAU.values())}
    alt = GESCHRIEBEN.get(daten)
    if alt and alt[0] == d and 0 <= jetzt() - alt[1] < 30 and os.path.exists(os.path.join(alt[2], 'dienst.json')):
        return
    for ort in dict.fromkeys((fluechtig(daten), daten)):
        neu = os.path.join(ort, '.dienst.json.neu')
        try:
            with open(os.open(neu, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600), 'w', encoding='utf-8') as f:
                json.dump({'zeit': int(jetzt()), **d}, f)
            os.replace(neu, os.path.join(ort, 'dienst.json'))
        except OSError:
            if ort == daten:
                raise
            continue
        GESCHRIEBEN[daten] = (d, jetzt(), ort)
        if ort != daten and os.path.exists(os.path.join(daten, 'dienst.json')):
            os.unlink(os.path.join(daten, 'dienst.json'))
        return


def fehler_vergessen(c, eingaenge: dict[str, sonotor.Tor]) -> None:
    """Geräte in den Einstellungen geändert: abgewiesene Adressen sofort wieder anhören, sonst bliebe ein eben berichtigtes Gerät bis zu zehn Minuten ohne Antwort."""
    neu = [tuple(z) for z in c.execute('SELECT id, ae, server_ae, ip, aktiv FROM geraete ORDER BY id')]
    if ZUSTAND.get('geraete') != neu:
        ZUSTAND['geraete'] = neu
        for tor in eingaenge.values():
            tor.fehler.clear()


def haupt() -> int:
    for ordner in ('warteliste', 'eingang', 'studien', 'import'):
        os.makedirs(os.path.join(DATEN, ordner), mode=0o700, exist_ok=True)
    while not os.path.exists(os.path.join(DATEN, 'sono.db')):       # legt der Haken „install“ bzw. der erste Seitenaufruf an
        time.sleep(5)
    c = db()
    while 'ip' not in [z['name'] for z in c.execute('PRAGMA table_info(geraete)')]:      # die Datenbank ergänzt der Haken „update“
        time.sleep(2)
    kinder: dict[str, subprocess.Popen | None] = {'warteliste': None}
    neustart = {'warteliste': 0.0}
    eingaenge = tore()
    log(f'Sono-Dienst gestartet (Warteliste Port {PORT_WL}, Bilder Port {PORT_BILD}).')
    try:
        while True:
            offen = {name: tor.oeffnen() for name, tor in eingaenge.items()}
            for name in kinder:
                p = kinder[name]
                if (p is None or p.poll() is not None) and time.monotonic() >= neustart[name]:
                    if p is not None:
                        log(f'Dienst „{name}“ beendet (Code {p.returncode}); Neustart.')
                    neustart[name] = time.monotonic() + 5
                    try:
                        INNEN['port'] = freier_port()
                        kinder[name] = subprocess.Popen(befehle(DATEN, INNEN['port'])[name], stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
                    except OSError as exc:
                        log(f'Dienst „{name}“ startet nicht: {exc.strerror}')
            try:
                fehler_vergessen(c, eingaenge)
                warteliste_abgleichen(c)
                z = eingang_verarbeiten(c)
                eingang_verarbeiten(c, ordner='import')
                if z['bild'] or z['messwerte'] or z['fehler'] or z['unbekannt']:
                    log(f"Empfangen: {z['bild']} Bilder, {z['messwerte']} Messberichte, {z['unbekannt']} von unbekanntem Gerät, {z['fehler']} Fehler")
                ablage_anstossen(c)
                if time.monotonic() - ZUSTAND['aufraeumen'] > 3600:
                    ZUSTAND['aufraeumen'] = time.monotonic()
                    aufraeumen(c)
                if time.monotonic() - ZUSTAND['stand'] > 10:
                    ZUSTAND['stand'] = time.monotonic()
                    stand_schreiben(DATEN, {n: offen[n] and (n not in kinder or kinder[n] is not None and kinder[n].poll() is None) for n in offen})
            except (sqlite3.Error, OSError) as exc:          # OSError: z. B. volle Platte beim Schreiben von Warteliste oder Stand
                if c.in_transaction:
                    c.execute('ROLLBACK')
                log(f'{"Datenbank" if isinstance(exc, sqlite3.Error) else "Speichern nicht möglich"}: {type(exc).__name__}')
                time.sleep(5)
            time.sleep(1)
    finally:
        for tor in eingaenge.values():
            tor.schliessen()
        for p in kinder.values():
            if p is not None and p.poll() is None:
                p.terminate()


if __name__ == '__main__':
    sys.exit(haupt())
