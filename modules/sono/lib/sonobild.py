"""Empfangene DICOM-Bilder in JPEG und Clips in MP4 wandeln (für den Netzwerkordner, die Ansicht und das PDF).

Ultraschallbilder kommen unkomprimiert, als JPEG oder als Film (MPEG). JPEG wird unverändert übernommen, alles andere mit
pydicom/Pillow bzw. den DCMTK-Programmen gewandelt. Formate, die das nicht können (JPEG 2000), werden abgelehnt."""
from __future__ import annotations

import io
import os
import subprocess
import tempfile

import pydicom

try:                                    # pydicom ab 3.0
    from pydicom.encaps import generate_frames as _rahmen
except ImportError:                     # pydicom 2.x (Ubuntu 24.04)
    from pydicom.encaps import generate_pixel_data_frame as _rahmen_alt

    def _rahmen(daten, number_of_frames=1):
        return _rahmen_alt(daten, number_of_frames)

JPEG = {'1.2.840.10008.1.2.4.50'}
FILM = {'1.2.840.10008.1.2.4.100', '1.2.840.10008.1.2.4.101', '1.2.840.10008.1.2.4.102', '1.2.840.10008.1.2.4.103', '1.2.840.10008.1.2.4.104',
        '1.2.840.10008.1.2.4.105', '1.2.840.10008.1.2.4.106', '1.2.840.10008.1.2.4.107', '1.2.840.10008.1.2.4.108'}
ENTPACKER = {'1.2.840.10008.1.2.4.51': 'dcmdjpeg', '1.2.840.10008.1.2.4.57': 'dcmdjpeg', '1.2.840.10008.1.2.4.70': 'dcmdjpeg',
             '1.2.840.10008.1.2.4.80': 'dcmdjpls', '1.2.840.10008.1.2.4.81': 'dcmdjpls', '1.2.840.10008.1.2.5': 'dcmdrle'}
ROH = {'1.2.840.10008.1.2', '1.2.840.10008.1.2.1', '1.2.840.10008.1.2.2', '1.2.840.10008.1.2.1.99'}
MAX_EINZEL = 400          # höchstens so viele Einzelbilder aus einem Clip
KLEIN = 360               # Kantenlänge der Vorschaubilder
FFMPEG = '/usr/bin/ffmpeg'
NICE = ['/usr/bin/nice', '-n', '10']     # Filme wandeln nur, wenn sonst nichts wartet (Telefon, Bildempfang)


class Nichtunterstuetzt(Exception):
    """Bildformat, das der Server nicht wandeln kann."""


def _jpeg(bild, qualitaet: int = 90) -> bytes:
    puffer = io.BytesIO()
    bild.convert('RGB' if bild.mode not in ('L', 'RGB') else bild.mode).save(puffer, 'JPEG', quality=qualitaet)
    return puffer.getvalue()


def _bilder_roh(ds) -> list:
    """Unkomprimierte Pixeldaten als Liste von Pillow-Bildern (8 Bit, Graustufen oder RGB)."""
    import numpy as np
    from PIL import Image
    feld = ds.pixel_array
    farbe = str(ds.get('PhotometricInterpretation', 'MONOCHROME2'))
    kanaele = int(ds.get('SamplesPerPixel', 1))
    if farbe == 'PALETTE COLOR':
        try:
            from pydicom.pixels import apply_color_lut
        except ImportError:
            from pydicom.pixel_data_handlers.util import apply_color_lut
        feld = apply_color_lut(feld, ds)
        kanaele = 3
        farbe = 'RGB'
    elif farbe.startswith('YBR') and kanaele == 3:
        try:
            from pydicom.pixels import convert_color_space
        except ImportError:
            from pydicom.pixel_data_handlers.util import convert_color_space
        feld = convert_color_space(feld, 'YBR_FULL', 'RGB')
    einzel = feld.ndim == (3 if kanaele == 3 else 2)
    stapel = [feld] if einzel else list(feld)
    aus = []
    for f in stapel:
        if f.dtype != np.uint8:
            f = f.astype(np.float64)
            tief, hoch = float(f.min()), float(f.max())
            f = ((f - tief) / (hoch - tief) * 255.0 if hoch > tief else f * 0).astype(np.uint8)
        if farbe == 'MONOCHROME1':
            f = 255 - f
        aus.append(Image.fromarray(f, 'RGB' if kanaele == 3 else 'L'))
    return aus


def _entpacken(pfad: str, programm: str) -> pydicom.Dataset:
    with tempfile.TemporaryDirectory(dir=os.path.dirname(pfad)) as tmp:
        ziel = os.path.join(tmp, 'roh.dcm')
        subprocess.run([f'/usr/bin/{programm}', pfad, ziel], check=True, capture_output=True, timeout=300)
        return pydicom.dcmread(ziel)


def _takt(ds) -> float:
    for name in ('CineRate', 'RecommendedDisplayFrameRate'):
        try:
            w = float(ds.get(name, 0) or 0)
            if w > 0:
                return max(1.0, min(60.0, w))
        except (TypeError, ValueError):
            pass
    try:
        ms = float(ds.get('FrameTime', 0) or 0)
        if ms > 0:
            return max(1.0, min(60.0, 1000.0 / ms))
    except (TypeError, ValueError):
        pass
    return 25.0


def _film_aus_jpeg(jpegs: list[bytes], takt: float, ziel: str) -> None:
    befehl = [*NICE, FFMPEG, '-nostdin', '-loglevel', 'error', '-y', '-f', 'image2pipe', '-c:v', 'mjpeg', '-framerate', f'{takt:.3f}', '-i', '-',
              '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-vf', 'pad=ceil(iw/2)*2:ceil(ih/2)*2', '-movflags', '+faststart', '-f', 'mp4', ziel]
    subprocess.run(befehl, input=b''.join(jpegs), check=True, capture_output=True, timeout=900)


def _klein(jpeg: bytes, ziel: str) -> tuple[int, int]:
    from PIL import Image
    bild = Image.open(io.BytesIO(jpeg))
    groesse = bild.size
    bild.thumbnail((KLEIN, KLEIN))
    bild.convert('RGB').save(ziel, 'JPEG', quality=80)
    return groesse


def _schreiben(pfad: str, daten: bytes) -> None:
    with open(os.open(pfad, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600), 'wb') as f:
        f.write(daten)


def verarbeiten(pfad: str, ordner: str, nummer: int, clips: str = 'video') -> list[dict]:
    """Wandelt eine empfangene DICOM-Datei. Legt in „ordner“ ab: <n>.jpg (+ k<n>.jpg als Vorschau), bei Clips <n>.mp4 mit Standbild <n>.jpg.

    clips: 'video' (Film), 'einzel' (jedes Bild einzeln) oder 'beides'. Rückgabe: Einträge {'nr', 'art', 'datei', 'film', 'breite', 'hoehe'};
    art = bild | clip | einzel. Wirft Nichtunterstuetzt bei Formaten, die nicht gewandelt werden können."""
    ds = pydicom.dcmread(pfad)
    if 'PixelData' not in ds:
        raise Nichtunterstuetzt('ohne Bilddaten')
    ts = str(ds.file_meta.TransferSyntaxUID)
    os.makedirs(ordner, mode=0o700, exist_ok=True)
    aus: list[dict] = []

    def bild_ablegen(nr: int, jpeg: bytes, art: str, film: str = '') -> None:
        _schreiben(os.path.join(ordner, f'{nr}.jpg'), jpeg)
        breite, hoehe = _klein(jpeg, os.path.join(ordner, f'k{nr}.jpg'))
        aus.append({'nr': nr, 'art': art, 'datei': f'{nr}.jpg', 'film': film, 'breite': breite, 'hoehe': hoehe})

    if ts in FILM:
        strom = b''.join(_rahmen(ds.PixelData, number_of_frames=1))
        with tempfile.TemporaryDirectory(dir=ordner) as tmp:
            quelle = os.path.join(tmp, 'strom')
            _schreiben(quelle, strom)
            ziel = os.path.join(ordner, f'{nummer}.mp4')
            kopf = [*NICE, FFMPEG, '-nostdin', '-loglevel', 'error', '-y', '-i']
            ende = ['-movflags', '+faststart', '-f', 'mp4', ziel]
            kopie = subprocess.run(kopf + [quelle, '-c', 'copy'] + ende, capture_output=True, timeout=900)
            if kopie.returncode != 0:
                subprocess.run(kopf + [quelle, '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-an'] + ende, check=True, capture_output=True, timeout=1800)
            stand = subprocess.run(kopf + [ziel, '-frames:v', '1', '-f', 'image2pipe', '-c:v', 'mjpeg', '-'], check=True, capture_output=True, timeout=120)
        os.chmod(ziel, 0o600)
        bild_ablegen(nummer, stand.stdout, 'clip', f'{nummer}.mp4')
        return aus

    anzahl = max(1, int(ds.get('NumberOfFrames', 1) or 1))
    if ts in JPEG:
        # DICOM füllt auf gerade Länge auf: das Füllbyte hinter dem JPEG-Ende gehört nicht zum Bild
        jpegs = [bytes(j)[:-1] if bytes(j[-3:]) == b'\xff\xd9\x00' else bytes(j) for j in _rahmen(ds.PixelData, number_of_frames=anzahl)]
    else:
        if ts in ENTPACKER:
            ds = _entpacken(pfad, ENTPACKER[ts])
        elif ts not in ROH:
            raise Nichtunterstuetzt(f'Übertragungsformat {ts}')
        jpegs = [_jpeg(b) for b in _bilder_roh(ds)]
    if not jpegs:
        raise Nichtunterstuetzt('ohne Bilddaten')
    if len(jpegs) == 1:
        bild_ablegen(nummer, jpegs[0], 'bild')
        return aus
    nr = nummer
    if clips in ('video', 'beides'):
        ziel = os.path.join(ordner, f'{nr}.mp4')
        _film_aus_jpeg(jpegs, _takt(ds), ziel)
        os.chmod(ziel, 0o600)
        bild_ablegen(nr, jpegs[len(jpegs) // 2], 'clip', f'{nr}.mp4')
        nr += 1
    if clips in ('einzel', 'beides'):
        schritt = max(1, -(-len(jpegs) // MAX_EINZEL))
        for j in jpegs[::schritt]:
            bild_ablegen(nr, j, 'einzel')
            nr += 1
    return aus
