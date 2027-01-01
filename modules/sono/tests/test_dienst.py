"""Modul Sono: Hintergrunddienst mit echten DICOM-Verbindungen (DCMTK aus Ubuntu); ohne DCMTK oder pydicom übersprungen. Nur erfundene Daten."""
import io
import json
import os
import shutil
import socket
import sqlite3
import struct
import subprocess
import sys
import tempfile
import time
import unittest
from unittest import mock

HIER = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HIER, '..', 'lib'))
sys.path.insert(1, os.path.join(HIER, '..', '..', '..', 'tests'))
from fristen_attrappe import attrappe  # noqa: E402
try:
    import numpy as np
    import pydicom
    from PIL import Image
    from pydicom.dataset import Dataset, FileMetaDataset
    from pydicom.uid import generate_uid
    import sonobild
    import sonodienst
    import sonosr
    FEHLT = ''
except ImportError as exc:      # pragma: no cover
    FEHLT = str(exc)
DCMTK = all(os.path.exists(f'/usr/bin/{p}') for p in ('wlmscpfs', 'storescp', 'storescu', 'findscu'))
US = '1.2.840.10008.5.1.4.1.1.6.1'
US_FILM = '1.2.840.10008.5.1.4.1.1.3.1'
SR = '1.2.840.10008.5.1.4.1.1.88.33'


def port() -> int:
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        return s.getsockname()[1]


def speichern(ds, pfad, ts='1.2.840.10008.1.2.1') -> None:
    ds.file_meta = FileMetaDataset()
    ds.file_meta.TransferSyntaxUID = ts
    ds.file_meta.MediaStorageSOPClassUID = ds.SOPClassUID
    ds.file_meta.MediaStorageSOPInstanceUID = ds.SOPInstanceUID
    try:
        ds.save_as(pfad, enforce_file_format=True, little_endian=True, implicit_vr=False)
    except TypeError:
        ds.is_little_endian, ds.is_implicit_VR = True, False
        ds.save_as(pfad, write_like_original=False)


def kopf(klasse, studie='', nr='', pid='4711') -> 'Dataset':
    ds = Dataset()
    ds.SOPClassUID, ds.SOPInstanceUID = klasse, generate_uid()
    ds.StudyInstanceUID, ds.SeriesInstanceUID = studie or generate_uid(), generate_uid()
    ds.PatientName, ds.PatientID, ds.PatientBirthDate, ds.PatientSex = 'Mustermann^Max', pid, '19600201', 'M'
    ds.AccessionNumber, ds.Modality = nr, 'US'
    return ds


def bild(studie='', nr='', frames=1, farbe='RGB', pid='4711') -> 'Dataset':
    ds = kopf(US if frames == 1 else US_FILM, studie, nr, pid)
    ds.Rows, ds.Columns = 48, 64
    kan = 3 if farbe == 'RGB' else 1
    ds.SamplesPerPixel, ds.PhotometricInterpretation = kan, farbe
    if kan == 3:
        ds.PlanarConfiguration = 0
    ds.BitsAllocated, ds.BitsStored, ds.HighBit, ds.PixelRepresentation = 8, 8, 7, 0
    feld = np.zeros((frames, 48, 64, kan), dtype=np.uint8)
    for i in range(frames):
        feld[i, :, : 8 + i * 4] = 200
    if frames > 1:
        ds.NumberOfFrames, ds.CineRate = frames, 10
    ds.PixelData = feld.tobytes()
    return ds


def bericht(studie, nr) -> 'Dataset':
    def code(wert, schema, text):
        c = Dataset()
        c.CodeValue, c.CodingSchemeDesignator, c.CodeMeaning = wert, schema, text
        return [c]

    def zahl(c, wert, einheit, mehr=None):
        d = Dataset()
        d.RelationshipType, d.ValueType, d.ConceptNameCodeSequence = 'CONTAINS', 'NUM', c
        m = Dataset()
        m.NumericValue, m.MeasurementUnitsCodeSequence = wert, code(einheit, 'UCUM', einheit)
        d.MeasuredValueSequence = [m]
        if mehr:
            d.ContentSequence = mehr
        return d
    seite = Dataset()
    seite.RelationshipType, seite.ValueType = 'HAS CONCEPT MOD', 'CODE'
    seite.ConceptNameCodeSequence, seite.ConceptCodeSequence = code('G-C171', 'SRT', 'Laterality'), code('G-A100', 'SRT', 'Right')
    lv = Dataset()
    lv.RelationshipType, lv.ValueType, lv.ConceptNameCodeSequence = 'CONTAINS', 'CONTAINER', code('T-32600', 'SRT', 'Left Ventricle')
    lv.ContentSequence = [zahl(code('29436-3', 'LN', 'LVIDd'), '4.8', 'cm'), zahl(code('18043-0', 'LN', 'EF'), '61', '%'),
                          zahl(code('X-1', '99TEST', 'Nierenlaenge'), '108', 'mm', [seite])]
    ds = kopf(SR, studie, nr)
    ds.Modality, ds.ValueType = 'SR', 'CONTAINER'
    ds.ConceptNameCodeSequence = code('125200', 'DCM', 'Adult Echocardiography Procedure Report')
    ds.ContentSequence = [lv]
    return ds


class Grund(unittest.TestCase):
    def setUp(self) -> None:
        self.dir = tempfile.mkdtemp(prefix='sono-dienst-')
        self.addCleanup(shutil.rmtree, self.dir, True)
        basis = attrappe({})                       # Löschfristen der Basis: nichts eingestellt
        basis.__enter__()
        self.addCleanup(basis.__exit__, None, None, None)
        code = 'require $argv[1]; PraxisherzSono\\Speicher::$data = $argv[2]; PraxisherzSono\\Speicher::pdo();'
        subprocess.run(['php', '-r', code, os.path.join(HIER, '..', 'src', 'Speicher.php'), self.dir], check=True)
        self.c = sonodienst.db(self.dir)
        self.c.execute("INSERT INTO geraete (name, ae, server_ae, zeichensatz) VALUES ('Sono 1', 'SONO1', 'PHSONO1', 'latin1'), ('Sono 2', 'SONO2', 'PHSONO2', 'utf8')")
        self.jetzt = int(time.time())
        sonodienst.STAU.clear()
        sonodienst.GEHEIM.update(PHSONO1='EINS', PHSONO2='ZWEI')       # sonst je Start zufällig
        self.uid = sonodienst.uid('test-studie')
        self.c.execute("INSERT INTO studien (nr, uid, art, geraet, quelle, nummer, name, vorname, nachname, geburtsdatum, geschlecht, erstellt) "
                       "VALUES ('PH00000001', ?, 'echo', 1, 't2med', '4711', 'Max Müstermann', 'Max', 'Müstermann', '1960-02-01', 'm', ?)", (self.uid, self.jetzt))
        os.makedirs(os.path.join(self.dir, 'eingang'))

    def ablegen(self, ds, name, ae='SONO1', ts='1.2.840.10008.1.2.1') -> str:
        pfad = os.path.join(self.dir, 'eingang', name)
        speichern(ds, pfad, ts)
        neu = pydicom.dcmread(pfad)
        neu.file_meta.SourceApplicationEntityTitle = ae
        neu.save_as(pfad)
        os.utime(pfad, (time.time() - 10, time.time() - 10))
        return pfad



@unittest.skipIf(FEHLT != '', f'Python-Paket fehlt: {FEHLT}')
class Dienst(Grund):
    def test_warteliste_dateien(self) -> None:
        self.assertEqual(sonodienst.warteliste_abgleichen(self.c, self.dir), 1)
        pfad = os.path.join(self.dir, 'warteliste', 'EINS', 'PH00000001.wl')
        ds = pydicom.dcmread(pfad)
        self.assertEqual(str(ds.PatientName), 'Müstermann^Max')
        self.assertEqual((ds.PatientID, ds.PatientBirthDate, ds.PatientSex, ds.AccessionNumber, ds.StudyInstanceUID), ('4711', '19600201', 'M', 'PH00000001', self.uid))
        s = ds.ScheduledProcedureStepSequence[0]
        self.assertEqual((s.Modality, s.ScheduledStationAETitle, s.ScheduledProcedureStepDescription), ('US', 'SONO1', 'Echokardiographie'))
        kennung = s.ScheduledProtocolCodeSequence[0]
        self.assertEqual((kennung.CodeValue, kennung.CodingSchemeDesignator, kennung.CodeMeaning), ('ECHO', '99PH', 'Echokardiographie'))
        self.assertEqual(ds.RequestedProcedureCodeSequence[0].CodeValue, 'ECHO')
        self.assertEqual(set(sonodienst.KENNUNG), set(sonodienst.ARTEN), 'jede Untersuchungsart hat eine Kennung')
        self.assertTrue(os.path.exists(os.path.join(self.dir, 'warteliste', 'ZWEI', 'lockfile')))
        self.assertFalse(os.path.exists(os.path.join(self.dir, 'warteliste', 'ZWEI', 'PH00000001.wl')), 'Auftrag steht nur am gewählten Gerät')
        vorher = os.stat(pfad).st_mtime_ns
        sonodienst.warteliste_abgleichen(self.c, self.dir)
        self.assertEqual(os.stat(pfad).st_mtime_ns, vorher, 'unveränderte Einträge werden nicht neu geschrieben')
        # „alle Geräte“: steht überall; Befund begonnen: verschwindet; altes Gerät: Ordner weg
        self.c.execute('UPDATE studien SET geraet=0')
        sonodienst.warteliste_abgleichen(self.c, self.dir)
        self.assertTrue(os.path.exists(os.path.join(self.dir, 'warteliste', 'ZWEI', 'PH00000001.wl')))
        self.c.execute("UPDATE studien SET status='befund'")
        self.c.execute('DELETE FROM geraete WHERE id=2')
        self.assertEqual(sonodienst.warteliste_abgleichen(self.c, self.dir), 0)
        self.assertFalse(os.path.exists(pfad))
        self.assertFalse(os.path.exists(os.path.join(self.dir, 'warteliste', 'ZWEI')))
        # zu alte Aufträge stehen nicht mehr am Gerät
        self.c.execute("UPDATE studien SET status='warteliste', erstellt=?", (self.jetzt - 17 * 3600,))
        self.assertEqual(sonodienst.warteliste_abgleichen(self.c, self.dir), 0)

    def test_warteliste_baut_nur_geaendertes(self) -> None:
        gebaut, echt = [], sonodienst.wartelisten_eintrag

        def zaehlen(s, g):
            gebaut.append((s['nr'], g['id']))
            return echt(s, g)
        eins, zwei = (os.path.join(self.dir, 'warteliste', o, 'PH00000001.wl') for o in ('EINS', 'ZWEI'))

        def runde(erwartet, grund):
            gebaut.clear()
            sonodienst.warteliste_abgleichen(self.c, self.dir)
            self.assertEqual(sorted(gebaut), erwartet, grund)
            self.assertEqual(len(sonodienst.EINTRAEGE), self.c.execute("SELECT COUNT(*) FROM studien s, geraete g WHERE s.status IN ('warteliste', 'bilder') "
                             'AND g.aktiv=1 AND s.geraet IN (0, g.id)').fetchone()[0], 'gemerkt ist genau, was auf den Wartelisten steht')
        sonodienst.EINTRAEGE.clear()
        self.addCleanup(sonodienst.EINTRAEGE.clear)
        self.c.execute('UPDATE studien SET geraet=0')
        andere = sonodienst.uid('andere')
        with mock.patch.object(sonodienst, 'wartelisten_eintrag', zaehlen):
            runde([('PH00000001', 1), ('PH00000001', 2)], 'erste Runde')
            runde([], 'unverändert: nichts neu gebaut')
            os.unlink(eins)
            runde([], 'gelöschte Datei kommt aus dem Gemerkten')
            self.assertTrue(os.path.exists(eins))
            # jede Angabe des Auftrags, die am Gerät erscheint
            for spalte, wert, feld, soll in (('nachname', 'Beispiel', 'PatientName', 'Beispiel^Max'), ('vorname', 'Erika', 'PatientName', 'Beispiel^Erika'),
                                             ('nummer', '4712', 'PatientID', '4712'),
                                             ('geburtsdatum', '1961-03-04', 'PatientBirthDate', '19610304'), ('geschlecht', 'w', 'PatientSex', 'F'),
                                             ('art', 'carotis', 'RequestedProcedureDescription', 'Duplex Carotiden'), ('uid', andere, 'StudyInstanceUID', andere)):
                self.c.execute(f'UPDATE studien SET {spalte}=?', (wert,))
                runde([('PH00000001', 1), ('PH00000001', 2)], spalte)
                for pfad in (eins, zwei):
                    self.assertEqual(str(getattr(pydicom.dcmread(pfad), feld)), soll, spalte)
            self.c.execute("UPDATE geraete SET ae='SONONEU' WHERE id=2")
            runde([('PH00000001', 2)], 'nur das geänderte Gerät')
            self.assertEqual(pydicom.dcmread(zwei).ScheduledProcedureStepSequence[0].ScheduledStationAETitle, 'SONONEU')
            self.c.execute("UPDATE geraete SET zeichensatz='latin1' WHERE id=2")
            runde([('PH00000001', 2)], 'Zeichensatz')
            self.assertEqual(pydicom.dcmread(zwei).SpecificCharacterSet, 'ISO_IR 100')
            self.c.execute('UPDATE geraete SET aktiv=0 WHERE id=2')
            runde([], 'Gerät ausgeschaltet')
            self.assertFalse(os.path.exists(zwei))
            self.c.execute('DELETE FROM studien')
            runde([], 'Auftrag gelöscht')
            self.assertFalse(os.path.exists(eins))

    def test_bilder_clips_messwerte(self) -> None:
        self.ablegen(bild(self.uid), 'a.dcm')
        self.ablegen(bild(nr='PH00000001', farbe='MONOCHROME2'), 'b.dcm')
        z = sonodienst.eingang_verarbeiten(self.c, self.dir)
        self.assertEqual((z['bild'], z['fehler']), (2, 0))
        s = self.c.execute('SELECT * FROM studien').fetchall()
        self.assertEqual((len(s), s[0]['status']), (1, 'bilder'))
        ordner = os.path.join(self.dir, 'studien', '1')
        for name in ('1.jpg', 'k1.jpg', '2.jpg', 'k2.jpg'):
            self.assertEqual(Image.open(os.path.join(ordner, name)).format, 'JPEG')
        self.assertEqual(os.listdir(os.path.join(self.dir, 'eingang')), [], 'DICOM-Dateien werden nach dem Wandeln gelöscht')
        # dieselbe Aufnahme noch einmal: nicht doppelt
        d = bild(self.uid)
        self.ablegen(d, 'c.dcm')
        self.ablegen(d, 'd.dcm')
        self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir)['doppelt'], 1)
        # Clip als Film, als Einzelbilder, beides
        self.ablegen(bild(self.uid, frames=6), 'e.dcm')
        sonodienst.eingang_verarbeiten(self.c, self.dir)
        clip = self.c.execute("SELECT * FROM bilder WHERE art='clip'").fetchone()
        self.assertTrue(clip and clip['film'].endswith('.mp4'))
        with open(os.path.join(ordner, clip['film']), 'rb') as f:
            self.assertIn(b'ftyp', f.read(16))
        self.c.execute("INSERT INTO einstellungen (name, wert) VALUES ('clips', 'einzel')")
        self.ablegen(bild(self.uid, frames=6), 'f.dcm')
        sonodienst.eingang_verarbeiten(self.c, self.dir)
        self.assertEqual(self.c.execute("SELECT COUNT(*) FROM bilder WHERE art='einzel'").fetchone()[0], 6)
        nummern = [r['nr'] for r in self.c.execute('SELECT nr FROM bilder ORDER BY id')]
        self.assertEqual(nummern, sorted(set(nummern)), 'laufende Nummern ohne Lücke und doppelte')
        # JPEG vom Gerät wird unverändert übernommen
        puffer = io.BytesIO()
        Image.new('RGB', (64, 48), (10, 120, 200)).save(puffer, 'JPEG')
        j = bild(self.uid)
        j.PhotometricInterpretation = 'YBR_FULL_422'
        j.PixelData = pydicom.encaps.encapsulate([puffer.getvalue()])
        self.ablegen(j, 'g.dcm', ts='1.2.840.10008.1.2.4.50')
        self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir)['bild'], 1)
        letzte = self.c.execute('SELECT datei FROM bilder ORDER BY id DESC LIMIT 1').fetchone()['datei']
        with open(os.path.join(ordner, letzte), 'rb') as f:
            self.assertEqual(f.read(), puffer.getvalue())
        # Messbericht
        self.ablegen(bericht(self.uid, 'PH00000001'), 'h.dcm')
        self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir)['messwerte'], 1)
        werte = {r['bedeutung']: r for r in self.c.execute('SELECT * FROM messwerte')}
        lv = werte['LVIDd']
        self.assertEqual((lv['wert'], lv['einheit'], lv['code'], lv['schema'], lv['pfad']), (4.8, 'cm', '29436-3', 'LN', 'Left Ventricle'))
        self.assertEqual(werte['Nierenlaenge']['pfad'], 'Left Ventricle > Laterality=Right')

    def test_zuordnung_nur_beim_richtigen_patienten(self) -> None:
        def ziel(**wie):
            ds = bild(**wie)
            return sonodienst.studie_finden(self.c, ds, 1, self.jetzt)['id']
        self.assertEqual(ziel(studie=self.uid), 1)
        self.assertEqual(ziel(nr='PH00000001'), 1)
        self.assertEqual(ziel(studie=self.uid, pid='004711'), 1)
        self.assertEqual(ziel(studie=self.uid, pid=''), 1)
        self.assertNotEqual(ziel(nr='PH00000001', pid='9001'), 1)          # Auftragsnummer eines anderen Patienten
        self.assertNotEqual(ziel(nr='PH00000001', pid=''), 1)
        fremd = ziel(studie=self.uid, pid='9003')
        self.assertNotEqual(fremd, 1)
        self.assertEqual(ziel(studie=self.uid, pid='9003'), fremd)          # alle Bilder zusammen
        # Ohne Auftrag: weitere Bilder derselben Untersuchung bleiben zusammen, auch wenn der Patient inzwischen von Hand zugeordnet ist
        eigene = generate_uid()
        s = ziel(studie=eigene, pid='AB-12')
        self.assertEqual(ziel(studie=eigene, pid='AB-12'), s)
        self.c.execute("UPDATE studien SET nummer='4711' WHERE id=?", (s,))
        self.assertEqual(ziel(studie=eigene, pid='9002'), s)
        # Auftrag ohne Patientennummer: am Gerät steht dafür die Auftragsnummer
        self.c.execute("UPDATE studien SET nummer='' WHERE id=1")
        self.assertEqual(ziel(nr='PH00000001', pid='PH00000001'), 1)

    def test_unbekannt_ohne_auftrag_und_kaputt(self) -> None:
        self.ablegen(bild(self.uid), 'a.dcm', ae='FREMD')
        z = sonodienst.eingang_verarbeiten(self.c, self.dir)
        self.assertEqual((z['unbekannt'], z['bild']), (1, 0))
        self.assertEqual(self.c.execute('SELECT COUNT(*) FROM bilder').fetchone()[0], 0)
        self.assertEqual(dict(self.c.execute('SELECT ae, zahl FROM unbekannt').fetchone()), {'ae': 'FREMD', 'zahl': 1})
        # ohne Auftrag, aber gleiche Patientennummer wie ein offener Auftrag am Gerät: gehört dazu
        self.ablegen(bild(), 'b.dcm')
        sonodienst.eingang_verarbeiten(self.c, self.dir)
        self.assertEqual(self.c.execute('SELECT COUNT(*) FROM studien').fetchone()[0], 1)
        # ganz ohne Auftrag: eigene Untersuchung „ohne Auftrag“, nie auf der Warteliste
        self.ablegen(bild(pid='9001'), 'c.dcm')
        sonodienst.eingang_verarbeiten(self.c, self.dir)
        neu = self.c.execute("SELECT * FROM studien WHERE quelle='geraet'").fetchone()
        self.assertEqual((neu['name'], neu['nummer'], neu['geburtsdatum'], neu['status'], neu['geraet']), ('Max Mustermann', '9001', '1960-02-01', 'bilder', 1))
        self.assertEqual(sonodienst.warteliste_abgleichen(self.c, self.dir), 1)
        # kaputte Datei: erst liegen lassen (kann noch unvollständig sein), nach zwei Minuten zu den Fehlern
        pfad = os.path.join(self.dir, 'eingang', 'x.dcm')
        with open(pfad, 'wb') as f:
            f.write(b'kein DICOM')
        os.utime(pfad, (time.time() - 10, time.time() - 10))
        self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir)['fehler'], 0)
        self.assertTrue(os.path.exists(pfad))
        os.utime(pfad, (time.time() - 300, time.time() - 300))
        self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir)['fehler'], 1)
        self.assertFalse(os.path.exists(pfad))
        # nicht wandelbares Format (JPEG 2000): Fehler, kein Eintrag, Datei bleibt bei den Fehlern
        vorher = self.c.execute('SELECT COUNT(*) FROM bilder').fetchone()[0]
        j = bild(self.uid)
        j.PixelData = pydicom.encaps.encapsulate([b'\x00' * 64])
        self.ablegen(j, 'y.dcm', ts='1.2.840.10008.1.2.4.90')
        self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir)['fehler'], 1)
        self.assertEqual(self.c.execute('SELECT COUNT(*) FROM bilder').fetchone()[0], vorher)
        self.assertEqual(sorted(n.split('_')[1] for n in os.listdir(os.path.join(self.dir, 'fehler'))), ['x.dcm', 'y.dcm'])

    def test_volle_platte_loescht_nie(self) -> None:
        """Fehler des Servers: Datei bleibt liegen – auch die aus der Übernahme –, Pause wächst, danach geht es ohne Verlust weiter."""
        import errno
        os.makedirs(os.path.join(self.dir, 'import'))
        pfad = self.ablegen(bild(self.uid), 'a.dcm')
        alt = os.path.join(self.dir, 'import', '815_a.dcm')
        speichern(bild(generate_uid(), pid='815'), alt)
        for p in (pfad, alt):
            os.utime(p, (time.time() - 5000, time.time() - 5000))
        uhr = [time.time()]
        fehler = [OSError(errno.ENOSPC, 'voll'), sqlite3.OperationalError('database or disk is full'), sqlite3.OperationalError('database is locked'),
                  FileNotFoundError(2, 'fehlt', '/usr/bin/dcmdjpeg')]
        for ordner, p in (('eingang', pfad), ('import', alt)):
            pausen = []
            for f in fehler:
                with mock.patch.object(sonobild, 'verarbeiten', side_effect=f):
                    z = sonodienst.eingang_verarbeiten(self.c, self.dir, lambda: uhr[0], ordner)
                self.assertEqual(sum(z.values()), 0)
                self.assertTrue(os.path.exists(p), str(f))
                pausen.append(round(sonodienst.STAU[ordner][1] - uhr[0]))
                self.assertEqual(sum(sonodienst.eingang_verarbeiten(self.c, self.dir, lambda: uhr[0], ordner).values()), 0, 'in der Pause kein Versuch')
                uhr[0] += pausen[-1] + 1
            self.assertEqual(pausen, [10, 20, 40, 80])
            self.assertFalse(self.c.in_transaction)
            # ffmpeg meldet eine volle Platte nur als Fehlschlag: der freie Platz entscheidet
            with mock.patch.object(sonobild, 'verarbeiten', side_effect=subprocess.CalledProcessError(1, 'ffmpeg')), \
                    mock.patch.object(sonodienst.shutil, 'disk_usage', return_value=mock.Mock(free=1000)):
                sonodienst.eingang_verarbeiten(self.c, self.dir, lambda: uhr[0], ordner)
            self.assertTrue(os.path.exists(p))
            uhr[0] += 301
            self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir, lambda: uhr[0], ordner)['bild'], 1)
            self.assertNotIn(ordner, sonodienst.STAU)
            self.assertFalse(os.path.exists(p))

    def test_wandelprogramm_fehlt_oder_wird_beendet(self) -> None:
        """ffmpeg läuft über nice: Ein fehlendes Programm zeigt sich nur am Rückgabewert."""
        with mock.patch.object(sonobild, 'FFMPEG', '/usr/bin/gibt-es-nicht'), self.assertRaises(subprocess.CalledProcessError) as e:
            subprocess.run([*sonobild.NICE, sonobild.FFMPEG], check=True, capture_output=True)
        self.assertTrue(sonodienst._serverfehler(e.exception, self.dir))
        kill = subprocess.CalledProcessError(-9, 'ffmpeg')
        self.assertEqual([sonodienst._serverfehler(kill, self.dir, n) for n in (0, 4, 5)], [True, True, False])
        self.assertFalse(sonodienst._serverfehler(subprocess.CalledProcessError(1, 'ffmpeg'), self.dir))
        # Eine Datei, an der der Speicher jedes Mal ausgeht, hält die übrigen nicht für immer auf.
        p = self.ablegen(bild(self.uid), 'gross.dcm')
        os.utime(p, (time.time() - 5000,) * 2)
        uhr = [time.time()]
        with mock.patch.object(sonobild, 'verarbeiten', side_effect=kill):
            for _ in range(5):
                self.assertEqual(sum(sonodienst.eingang_verarbeiten(self.c, self.dir, lambda: uhr[0]).values()), 0)
                uhr[0] += 301
            self.assertEqual(sonodienst.eingang_verarbeiten(self.c, self.dir, lambda: uhr[0])['fehler'], 1)
        self.assertEqual(len(os.listdir(os.path.join(self.dir, 'fehler'))), 1)

    def test_reste_nach_abbruch(self) -> None:
        for o in ('import', 'fehler', 'eingang/tmpalt', 'eingang/tmpneu'):
            os.makedirs(os.path.join(self.dir, o))
        alt = {'import/teil-alt': 2, 'import/815_a.dcm': 2, 'import/teil-neu': 0, 'fehler/1_a.dcm': 31, 'fehler/2_b.dcm': 29, 'eingang/tmpalt/roh.dcm': 2}
        for n, tage in alt.items():
            p = os.path.join(self.dir, n)
            open(p, 'wb').close()
            os.utime(p, (self.jetzt - tage * 86400 - 60,) * 2)
        os.utime(os.path.join(self.dir, 'eingang/tmpalt'), (self.jetzt - 2 * 86400,) * 2)
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir), 0)
        self.assertEqual(sorted(os.listdir(os.path.join(self.dir, 'import'))), ['815_a.dcm', 'teil-neu'])
        self.assertEqual(os.listdir(os.path.join(self.dir, 'fehler')), ['2_b.dcm'])
        self.assertEqual(os.listdir(os.path.join(self.dir, 'eingang')), ['tmpneu'])

    def test_ablage_und_aufraeumen(self) -> None:
        gestartet = []

        class Lauf:
            def poll(self):
                return 0
        start = lambda: gestartet.append(1) or Lauf()      # noqa: E731
        sonodienst.ZUSTAND.update({'ablage': 0.0, 'proc': None, 'lage': None})
        self.assertFalse(sonodienst.ablage_anstossen(self.c, lambda: 100.0, start), 'ohne Netzwerkordner kein Lauf')
        self.c.execute("INSERT INTO einstellungen (name, wert) VALUES ('ablage_ziel', 'nas')")
        self.assertFalse(sonodienst.ablage_anstossen(self.c, lambda: 100.0, start), 'nichts offen')
        self.ablegen(bild(self.uid), 'a.dcm')
        sonodienst.eingang_verarbeiten(self.c, self.dir)
        self.assertTrue(sonodienst.ablage_anstossen(self.c, lambda: 100.0, start))
        self.assertFalse(sonodienst.ablage_anstossen(self.c, lambda: 105.0, start), 'nicht öfter als alle zehn Sekunden')
        self.assertFalse(sonodienst.ablage_anstossen(self.c, lambda: 111.0, start), 'der Lauf hat nichts bewegt: fünf Minuten Pause')
        self.c.execute("UPDATE einstellungen SET wert='nas2' WHERE name='ablage_ziel'")
        self.assertTrue(sonodienst.ablage_anstossen(self.c, lambda: 112.0, start), 'anderes Ziel: gleich wieder')
        self.ablegen(bild(self.uid), 'b.dcm')
        sonodienst.eingang_verarbeiten(self.c, self.dir)
        self.assertTrue(sonodienst.ablage_anstossen(self.c, lambda: 123.0, start), 'neues Bild: gleich wieder')
        self.assertTrue(sonodienst.ablage_anstossen(self.c, lambda: 424.0, start), 'nach der Pause ein neuer Versuch')
        self.assertEqual(len(gestartet), 4)
        self.c.execute("UPDATE studien SET nummer='', bilder_zeit=?", (self.jetzt,))
        self.assertFalse(sonodienst.ablage_anstossen(self.c, lambda: 900.0, start), 'ohne Patientennummer wartet PHP einen Tag')
        self.c.execute('UPDATE studien SET bilder_zeit=?', (self.jetzt - 90000,))
        self.assertTrue(sonodienst.ablage_anstossen(self.c, lambda: 900.0, start))
        self.c.execute("DELETE FROM bilder WHERE id > 1")
        # Aufräumen: Vorgabe behält alles; mit Frist nur Bilder, die schon im Netzwerkordner liegen
        self.c.execute('UPDATE studien SET erstellt=?', (self.jetzt - 400 * 86400,))
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir), 0)
        self.c.execute("INSERT INTO einstellungen (name, wert) VALUES ('behalten_monate', '12')")
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir), 0, 'noch nicht abgelegt')
        self.c.execute('UPDATE bilder SET abgelegt=?', (self.jetzt - 300 * 86400,))
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir), 0, 'Ort im Netzwerkordner unbekannt: nichts anfassen')
        self.c.execute('''UPDATE bilder SET nas='{"z":"nas","o":"Sono/4711/x","n":"Bild-001.jpg"}' ''')
        vorher = sorted(os.listdir(os.path.join(self.dir, 'studien', '1')))
        b = self.c.execute('SELECT * FROM bilder').fetchone()
        # Kopie aus einer Übernahme (abgelegt = 1) lag nie im Netzwerkordner: bleibt, auch wenn dort ein Ort eingetragen ist
        self.c.execute('UPDATE bilder SET abgelegt=1')
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir), 0, 'Kopie aus einer Übernahme bleibt')
        self.assertEqual(sorted(os.listdir(os.path.join(self.dir, 'studien', '1'))), vorher)
        self.assertEqual(self.c.execute('SELECT ausgelagert FROM bilder').fetchone()[0], 0)
        self.c.execute('UPDATE bilder SET abgelegt=?', (b['abgelegt'],))
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir), 1)
        # Auslagern: nur die große Datei geht, Vorschaubild und Eintrag bleiben
        self.assertEqual(sorted(os.listdir(os.path.join(self.dir, 'studien', '1'))), [n for n in vorher if n != b['datei']])
        self.assertIn('k' + b['datei'], vorher)
        z = self.c.execute('SELECT * FROM bilder').fetchone()
        self.assertGreater(z['ausgelagert'], 0)
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir), 0, 'nichts doppelt')
        # Zurückgeholt: bleibt eine Woche, dann wieder nur im Netzwerkordner; nie während einer laufenden Anfrage
        pfad = os.path.join(self.dir, 'studien', '1', b['datei'])
        with open(pfad, 'wb') as f:
            f.write(b'x')
        self.c.execute('UPDATE bilder SET ausgelagert=0, geholt=?', (self.jetzt - 86400,))
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir, lambda: self.jetzt), 0)
        self.c.execute("UPDATE bilder SET geholt=?, hol_job='anfrage-1'", (self.jetzt - 8 * 86400,))
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir, lambda: self.jetzt), 0)
        self.c.execute("UPDATE bilder SET hol_job=''")
        self.assertEqual(sonodienst.aufraeumen(self.c, self.dir, lambda: self.jetzt), 1)
        self.assertFalse(os.path.exists(pfad))
        self.assertEqual(self.c.execute('SELECT geholt FROM bilder').fetchone()['geholt'], 0)

    def test_loeschfristen(self) -> None:
        """Je Löschstelle dieselben Fälle: kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt, ruht, alter Modulwert."""
        tag, uralt, fehler = 86400, 4000, os.path.join(self.dir, 'fehler')
        os.makedirs(os.path.join(self.dir, 'studien', '1'))
        os.makedirs(fehler)

        def bilder(tage: float) -> int:
            self.c.execute('DELETE FROM bilder')
            self.c.execute('UPDATE studien SET erstellt=?', (self.jetzt - int(tage * tag),))
            self.c.execute("INSERT INTO bilder (studie, nr, datei, zeit, abgelegt, nas) VALUES (1, 1, '001.jpg', 1, 2, '{}')")
            open(os.path.join(self.dir, 'studien', '1', '001.jpg'), 'wb').close()
            sonodienst.aufraeumen(self.c, self.dir, lambda: self.jetzt)
            weg = self.c.execute('SELECT ausgelagert FROM bilder').fetchone()[0] > 0
            self.assertEqual(os.path.exists(os.path.join(self.dir, 'studien', '1', '001.jpg')), not weg)
            return int(not weg)

        def geholt(tage: float) -> int:
            bilder(1)
            self.c.execute('UPDATE studien SET erstellt=?', (self.jetzt - uralt * tag,))
            self.c.execute('UPDATE bilder SET geholt=?', (self.jetzt - int(tage * tag),))
            return 1 - sonodienst.aufraeumen(self.c, self.dir, lambda: self.jetzt)

        def unlesbar(tage: float) -> int:
            pfad = os.path.join(fehler, '1_x.dcm')
            open(pfad, 'wb').close()
            os.utime(pfad, (self.jetzt - int(tage * tag),) * 2)
            sonodienst.aufraeumen(self.c, self.dir, lambda: self.jetzt)
            return int(os.path.exists(pfad))

        mit = {'sono.bilder': 1}                  # Zurückgeholtes geht nur, wenn überhaupt ausgelagert wird
        for name, pruefe, v, einheit, dazu in (('bilder', bilder, 0, 31, {}), ('geholt', geholt, 7, 1, mit), ('fehler', unlesbar, 30, 1, {})):
            k = f'sono.{name}'
            faelle = [({k: 2}, False, 2), ({k: 60}, False, 60), ({k: 0}, False, None), (None, False, None), ('{kaputt', False, None),
                      ({k: {'wert': '7', 'ab': 0, 'vorher': None}}, False, None),
                      ({k: 2}, True, None), ({k: {'wert': 2, 'ab': int(time.time()) + tag, 'vorher': 0}}, False, None), ({}, False, v or None)]
            for werte, ruht, frist in faelle:
                with self.subTest(k, werte=werte, ruht=ruht), attrappe({**dazu, **werte} if isinstance(werte, dict) else werte, ruht):
                    if frist is None:
                        self.assertEqual(pruefe(uralt), 1)
                    else:
                        vor = frist * (30 if einheit > 1 else 1) - 0.5
                        self.assertEqual((pruefe(vor), pruefe(frist * einheit + 0.5 + frist // 12 * (einheit > 1))), (1, 0))
        # Nicht lesbare Dateien: Die Grenze in Bytes gilt auch ohne Frist
        with attrappe({'sono.fehler': 0}), mock.patch.object(sonodienst, 'FEHLER_MAX', -1):
            self.assertEqual(unlesbar(1), 0)
        # Früherer Wert des Moduls gilt, bis die Basis einen eigenen hat; Unsinn zählt als nie gespeichert
        for alt, basis, tage, bleibt in (('12', {}, 340, 1), ('12', {}, 380, 0), ('0', {}, uralt, 1), ('12', {'sono.bilder': 24}, 380, 1),
                                        ('12', {'sono.bilder': 0}, uralt, 1), ('x', {}, uralt, 1)):
            self.c.execute("REPLACE INTO einstellungen (name, wert) VALUES ('behalten_monate', ?)", (alt,))
            with self.subTest(alt=alt, basis=basis, tage=tage), attrappe(basis):
                self.assertEqual(bilder(tage), bleibt)

    def test_uebernahme_alter_dicom_dateien(self) -> None:
        """DICOM-Dateien aus einem alten Bilderordner: abgeschlossene Untersuchung am Untersuchungstag, nichts für den Netzwerkordner, nie doppelt."""
        os.makedirs(os.path.join(self.dir, 'import'))
        fremd = generate_uid()
        for i, name in enumerate(('815_aaaa.dcm', '815_bbbb.dcm')):
            d = bild(fremd, pid='000815')
            d.StudyDate = '20240305'
            pfad = os.path.join(self.dir, 'import', name)
            speichern(d, pfad)
            os.utime(pfad, (time.time() - 10, time.time() - 10))
            if i == 0:
                shutil.copy2(pfad, os.path.join(self.dir, 'import', '815_cccc.dcm'))
        with open(os.path.join(self.dir, 'import', 'teil-abc'), 'wb') as f:      # halb hochgeladene Datei bleibt liegen
            f.write(b'x')
        os.utime(os.path.join(self.dir, 'import', 'teil-abc'), (time.time() - 10, time.time() - 10))
        z = sonodienst.eingang_verarbeiten(self.c, self.dir, ordner='import')
        self.assertEqual((z['bild'], z['doppelt'], z['fehler']), (2, 1, 0))
        self.assertEqual(os.listdir(os.path.join(self.dir, 'import')), ['teil-abc'])
        s = self.c.execute("SELECT * FROM studien WHERE quelle='import'").fetchall()
        self.assertEqual(len(s), 1)
        self.assertEqual((s[0]['nummer'], s[0]['status'], s[0]['name'], s[0]['geburtsdatum']), ('815', 'uebertragen', 'Max Mustermann', '1960-02-01'))
        self.assertEqual(time.strftime('%Y-%m-%d', time.localtime(s[0]['bilder_zeit'])), '2024-03-05')
        b = self.c.execute('SELECT * FROM bilder WHERE studie=?', (s[0]['id'],)).fetchall()
        self.assertEqual(len(b), 2)
        self.assertTrue(all(x['abgelegt'] > 0 for x in b), 'übernommene Bilder gehen nicht erneut in den Netzwerkordner')
        self.assertEqual(self.c.execute("SELECT wert FROM einstellungen WHERE name='empfang_fehler'").fetchone(), None)
        self.c.execute("INSERT INTO einstellungen (name, wert) VALUES ('behalten_monate', '1')")
        sonodienst.aufraeumen(self.c, self.dir)
        self.assertEqual(len(self.c.execute('SELECT 1 FROM bilder WHERE studie=?', (s[0]['id'],)).fetchall()), 2, 'Übernommenes wird nicht aufgeräumt')

    def test_messbericht_grenzen(self) -> None:
        ds = bericht(self.uid, '')
        self.assertTrue(sonosr.ist_bericht(ds))
        self.assertEqual([w['bedeutung'] for w in sonosr.messwerte(ds)], ['LVIDd', 'EF', 'Nierenlaenge'])
        kaputt = Dataset()
        kaputt.ValueType, kaputt.RelationshipType = 'NUM', 'CONTAINS'
        ds.ContentSequence[0].ContentSequence.append(kaputt)
        self.assertEqual(len(sonosr.messwerte(ds)), 3, 'Zahl ohne Wert wird übergangen')
        self.assertFalse(sonosr.ist_bericht(bild()))
        with self.assertRaises(sonobild.Nichtunterstuetzt):
            pfad = os.path.join(self.dir, 'ohne.dcm')
            speichern(kopf(US), pfad)
            sonobild.verarbeiten(pfad, os.path.join(self.dir, 'x'), 1)


@unittest.skipIf(FEHLT != '' or not DCMTK, 'DCMTK oder pydicom fehlt')
class EchtesDicom(Grund):
    """Ein nachgestelltes Sonogerät (findscu/storescu) fragt die Warteliste ab und schickt Bilder an die echten Dienste."""

    def test_warteliste_und_empfang_ueber_das_netz(self) -> None:
        sonodienst.PORT_WL, sonodienst.PORT_BILD = port(), port()
        sonodienst.GEHEIM.clear()
        sonodienst.warteliste_abgleichen(self.c, self.dir)
        sonodienst.INNEN['port'] = sonodienst.freier_port()
        innen = subprocess.Popen(sonodienst.befehle(self.dir, sonodienst.INNEN['port'])['warteliste'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(lambda: (innen.terminate(), innen.wait()))
        tore = sonodienst.tore(self.dir)
        for tor in tore.values():
            self.assertTrue(tor.oeffnen())
            self.addCleanup(tor.schliessen)
        for p in (sonodienst.INNEN['port'], sonodienst.PORT_WL, sonodienst.PORT_BILD):
            for _ in range(50):
                try:
                    socket.create_connection(('127.0.0.1', p), 0.2).close()
                    break
                except OSError:
                    time.sleep(0.1)
        frage = ['/usr/bin/findscu', '-W', '-aet', 'SONO1', '-k', 'PatientName', '-k', 'PatientID', '-k', 'AccessionNumber', '-k', 'StudyInstanceUID',
                 '-k', 'ScheduledProcedureStepSequence[0].Modality=US', '-k', 'ScheduledProcedureStepSequence[0].ScheduledStationAETitle=SONO1',
                 '127.0.0.1', str(sonodienst.PORT_WL)]
        aus = subprocess.run(frage[:4] + ['-aec', 'PHSONO1'] + frage[4:], capture_output=True, timeout=30)
        text = (aus.stdout + aus.stderr).decode('latin-1')
        self.assertIn('[4711]', text)
        self.assertIn('[PH00000001]', text)
        self.assertIn(self.uid, text)
        self.assertIn('[Müstermann^Max]', text)
        anderes = subprocess.run(frage[:4] + ['-aec', 'PHSONO2'] + frage[4:], capture_output=True, timeout=30)
        self.assertNotIn('[4711]', (anderes.stdout + anderes.stderr).decode('latin-1'), 'das zweite Gerät sieht den Auftrag nicht')
        # Nur das eingerichtete Gerät von seiner Adresse; der innere Port kennt keinen der Namen
        def liste(ae='SONO1', server='PHSONO1', port=0):
            f = [x if x != 'SONO1' else ae for x in frage[:-1]] + [str(port or sonodienst.PORT_WL)]
            a = subprocess.run(f[:4] + ['-aec', server] + f[4:], capture_output=True, timeout=30)
            return (a.stdout + a.stderr).decode('latin-1')
        self.assertNotIn('[4711]', liste(ae='FREMD'))
        self.assertNotIn('[4711]', liste(server='PHSONO3'))
        self.assertNotIn('[4711]', liste(port=sonodienst.INNEN['port']))
        self.c.execute("UPDATE geraete SET ip='192.0.2.50' WHERE id=1")
        self.assertNotIn('[4711]', liste())
        self.assertEqual(tuple(self.c.execute('SELECT ip_fremd, ip_gesehen FROM geraete WHERE id=1').fetchone()), ('127.0.0.1', '127.0.0.1'))
        # Zu oft abgewiesen: Die Adresse wird nicht mehr angehört, bis jemand das Gerät in den Einstellungen berichtigt
        sonodienst.fehler_vergessen(self.c, tore)
        tore['warteliste'].fehler['127.0.0.1'] = [time.monotonic()] * sonodienst.sonotor.FEHLER_MAX
        sonodienst.fehler_vergessen(self.c, tore)
        self.assertNotIn('[4711]', liste())
        self.assertEqual(len(tore['warteliste'].fehler['127.0.0.1']), sonodienst.sonotor.FEHLER_MAX)
        self.c.execute("UPDATE geraete SET ip='127.0.0.1' WHERE id=1")
        sonodienst.fehler_vergessen(self.c, tore)
        self.assertIn('[4711]', liste())
        # Bilder schicken (mit der Kennung aus der Warteliste) und einordnen
        quelle = os.path.join(self.dir, 'geraet')
        os.makedirs(quelle)
        speichern(bild(self.uid, 'PH00000001'), os.path.join(quelle, '1.dcm'))
        speichern(bild(self.uid, 'PH00000001', frames=5), os.path.join(quelle, '2.dcm'))
        speichern(bericht(self.uid, 'PH00000001'), os.path.join(quelle, '3.dcm'))
        def schicken(ae):
            befehl = ["/usr/bin/storescu", "-aet", ae, "-aec", "PHSONO1", "127.0.0.1", str(sonodienst.PORT_BILD), os.path.join(quelle, "1.dcm")]
            return subprocess.run(befehl, capture_output=True, timeout=60).returncode
        self.assertNotEqual(schicken('ANDERES'), 0)
        self.assertEqual(self.c.execute('SELECT zahl FROM unbekannt WHERE ae=?', ('ANDERES',)).fetchone()[0], 1)
        self.c.execute("UPDATE geraete SET ip='192.0.2.50' WHERE id=1")
        self.assertNotEqual(schicken('SONO1'), 0)
        self.c.execute("UPDATE geraete SET ip='127.0.0.1' WHERE id=1")
        with mock.patch.object(sonodienst, 'PLATZ_MIN', 1 << 60):
            self.assertNotEqual(schicken('SONO1'), 0)                   # kein Platz: das Gerät behält die Bilder und versucht es später
        self.assertEqual(os.listdir(os.path.join(self.dir, 'eingang')), [])
        subprocess.run(['/usr/bin/storescu', '-aet', 'SONO1', '-aec', 'PHSONO1', '127.0.0.1', str(sonodienst.PORT_BILD)] + [os.path.join(quelle, f'{n}.dcm') for n in (1, 2, 3)],
                       check=True, capture_output=True, timeout=60)
        time.sleep(sonodienst.RUHE + 0.5)
        z = sonodienst.eingang_verarbeiten(self.c, self.dir)
        self.assertEqual((z['bild'], z['messwerte'], z['fehler'], z['unbekannt']), (2, 1, 0, 0))
        self.assertEqual(self.c.execute('SELECT status FROM studien').fetchone()[0], 'bilder')
        self.assertGreater(self.c.execute('SELECT gesehen FROM geraete WHERE id=1').fetchone()[0], 0)
        sonodienst.stand_schreiben(self.dir, {'warteliste': True, 'bilder': True})
        with open(os.path.join(self.dir, 'dienst.json'), encoding='utf-8') as f:
            self.assertIn('"warteliste": true', f.read())

    @unittest.skipUnless(os.path.exists('/usr/bin/storescp'), 'dcmtk fehlt')
    def test_stehende_verbindung_gibt_den_platz_frei(self) -> None:
        # Gerät meldet sich an und schweigt dann (ausgeschaltet, Kabel gezogen)
        def stueck(art, inhalt):
            return struct.pack('>BBH', art, 0, len(inhalt)) + inhalt
        kontext = stueck(0x20, b'\x01\0\0\0' + stueck(0x30, b'1.2.840.10008.1.1') + stueck(0x40, b'1.2.840.10008.1.2'))
        rumpf = b'\0\x01\0\0' + b'PHSONO1'.ljust(16) + b'SONO1'.ljust(16) + bytes(32)
        rumpf += stueck(0x10, b'1.2.840.10008.3.1.1.1') + kontext + stueck(0x50, stueck(0x51, struct.pack('>I', 16384)))
        frist = mock.patch.object(sonodienst.sonotor, 'RUHE_ZEIT', 2)
        frist.start()
        self.addCleanup(frist.stop)
        sonodienst.PORT_BILD = port()
        tor = sonodienst.tore(self.dir)['bilder']
        self.assertTrue(tor.oeffnen())
        self.addCleanup(tor.schliessen)
        offen = []
        for _ in range(sonodienst.sonotor.JE_ADRESSE):
            s = socket.create_connection(('127.0.0.1', sonodienst.PORT_BILD), 10)
            self.addCleanup(s.close)
            s.sendall(b'\x01\0' + struct.pack('>I', len(rumpf)) + rumpf)
            offen.append(s)
        self.assertEqual(offen[0].recv(1), b'\x02', 'angenommen')
        mehr = socket.create_connection(('127.0.0.1', sonodienst.PORT_BILD), 10)
        self.addCleanup(mehr.close)
        self.assertEqual(mehr.recv(1), b'', 'mehr Verbindungen einer Adresse nimmt der Dienst nicht an')
        ende = time.monotonic() + 20
        while tor.offen and time.monotonic() < ende:
            time.sleep(0.2)
        self.assertEqual(tor.offen, {}, 'nach der Frist sind die Plätze wieder frei')


@unittest.skipIf(FEHLT != '', f'Python-Paket fehlt: {FEHLT}')
class StandImArbeitsspeicher(unittest.TestCase):
    """Lebenszeichen des Dienstes: im Arbeitsspeicher, nur wenn das nicht geht, im Datenordner."""

    def setUp(self):
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        self.daten, self.ram = os.path.join(t.name, 'platte', 'sono'), os.path.join(t.name, 'ram', 'sono')
        os.makedirs(self.daten)
        os.makedirs(self.ram)
        self.addCleanup(sonodienst.GESCHRIEBEN.clear)
        p = mock.patch.dict(os.environ, {'PRAXISHERZ_FLUECHTIG': os.path.join(t.name, 'ram')})
        p.start()
        self.addCleanup(p.stop)

    def zeit(self, ordner):
        with open(os.path.join(ordner, 'dienst.json'), encoding='utf-8') as f:
            return json.load(f)['zeit']

    def test_ram_statt_platte(self):
        with open(os.path.join(self.daten, 'dienst.json'), 'w') as f:
            f.write('{}')                                   # Stand von früher
        an = {'warteliste': True, 'bilder': True}
        sonodienst.stand_schreiben(self.daten, an, lambda: 1000)
        self.assertEqual((os.listdir(self.ram), os.listdir(self.daten)), (['dienst.json'], []))
        self.assertEqual(os.stat(os.path.join(self.ram, 'dienst.json')).st_mode & 0o777, 0o600)
        sonodienst.stand_schreiben(self.daten, an, lambda: 1020)
        self.assertEqual(self.zeit(self.ram), 1000, 'unverändert: höchstens alle 30 Sekunden')
        sonodienst.stand_schreiben(self.daten, an, lambda: 1030)
        self.assertEqual(self.zeit(self.ram), 1030)

    def test_rueckfall_auf_die_platte(self):
        os.mkdir(os.path.join(self.ram, '.dienst.json.neu'))      # Schreiben im Arbeitsspeicher scheitert
        sonodienst.stand_schreiben(self.daten, {'bilder': True}, lambda: 1000)
        self.assertEqual(self.zeit(self.daten), 1000)
        os.rmdir(os.path.join(self.ram, '.dienst.json.neu'))
        os.rmdir(self.ram)                                        # Ordner fehlt ganz
        sonodienst.stand_schreiben(self.daten, {'bilder': False}, lambda: 1010)
        self.assertEqual(self.zeit(self.daten), 1010)


if __name__ == '__main__':
    unittest.main()
