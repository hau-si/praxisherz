"""Verbindungsdatei mit Löschfristen für Python-Tests (Gegenstück zu fristen_attrappe.php):

    from fristen_attrappe import attrappe          # tests/ vorher in sys.path
    with attrappe({'telefon.ton': 30}): ...        # 0 = unbegrenzt; {} = nichts eingestellt; None = Datei fehlt; Text = genau dieser Inhalt
"""
import contextlib
import json
import os
import tempfile
from pathlib import Path


@contextlib.contextmanager
def attrappe(werte=None, ruht: bool = False):
    alt = os.environ.get('PRAXISHERZ_FRISTEN_DATEI')
    with tempfile.TemporaryDirectory() as o:
        datei = Path(o) / 'modul.json'
        if isinstance(werte, dict):
            werte = {k: w if isinstance(w, dict) else {'wert': w, 'ab': 0, 'vorher': None} for k, w in werte.items()}
            werte = json.dumps({'fristen': {'format': 1, 'stand': 'ab' * 16, 'werte': werte, 'ruht': ruht}})
        if werte is not None:
            datei.write_text(werte, encoding='utf-8')
        os.environ['PRAXISHERZ_FRISTEN_DATEI'] = str(datei)
        try:
            yield datei
        finally:
            if alt is None:
                del os.environ['PRAXISHERZ_FRISTEN_DATEI']
            else:
                os.environ['PRAXISHERZ_FRISTEN_DATEI'] = alt
