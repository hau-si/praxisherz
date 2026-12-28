#!/usr/bin/env python3
"""Zwei Bildschirmfotos aus den Vorschauen der Browsertests (nur erfundene Daten): notfallruf.png und fragebogen-geri.png.
Aufruf: python3 -B scripts/bildschirmfotos-tests.py <Zielordner>"""
import pathlib
import shutil
import subprocess
import sys

ZIEL = pathlib.Path(sys.argv[1]).resolve()
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parents[1] / 'tests/browser'))
import test_geri
import test_notruf

OHNE_RAND = "document.documentElement.style.scrollbarGutter='auto';document.documentElement.style.scrollbarWidth='none'"   # kein leerer Streifen rechts


class Notruf(test_notruf.NotrufBrowser):
    def bild_machen(self):
        self.starten()
        a, b = self.geraet('carla'), self.geraet('erika', '/telefon/')
        b.evaluate(OHNE_RAND)
        self.halten(a, 'laut')
        b.locator('.nf-fen .nf-ort').wait_for()
        b.wait_for_timeout(900)
        b.screenshot(path=str(ZIEL / 'notfallruf.png'))


class Geri(test_geri.GeriImBrowser):
    def bild_machen(self):
        pg = self.aus_der_akte('5101', 'Max', 'Mustermann')
        pg.evaluate(OHNE_RAND)
        pg.locator('[data-ge-feld=treppe] .ge-opt').last.click()
        pg.locator('.ge-sek input').fill('16')
        pg.wait_for_timeout(600)
        pg.screenshot(path=str(ZIEL / 'fragebogen-geri.png'))


def main():
    for klasse in (Notruf, Geri):
        klasse.setUpClass()
        t = klasse('bild_machen')
        try:
            t.setUp()
            t.bild_machen()
        finally:
            t.doCleanups()
            klasse.tearDownClass()
    if shutil.which('pngquant'):
        subprocess.run(['pngquant', '--force', '--ext', '.png', '--skip-if-larger', str(ZIEL / 'notfallruf.png'), str(ZIEL / 'fragebogen-geri.png')], check=False)


main()
