"""Hintergrunddienste der Module mit ProtectSystem=strict dürfen nur in ReadWritePaths schreiben. Wer aus dem Hintergrund ins
Patientenverzeichnis meldet oder Nachrichten verschickt, braucht diese Ordner dort (Fragebogen bis beta.77: Einwilligungen gingen still verloren)."""
import re
import unittest
from pathlib import Path

WURZEL = Path(__file__).resolve().parents[2]


def strenge_dienste(mid: str):
    for f in sorted((WURZEL / 'modules' / mid / 'systemd').glob('*.service')):
        text = f.read_text(encoding='utf-8')
        if re.search(r'^ProtectSystem=strict', text, re.M) and re.search(r'^ReadWritePaths=', text, re.M):
            yield f, ' '.join(re.findall(r'^ReadWritePaths=(.*)$', text, re.M))


class Dienstordner(unittest.TestCase):
    def test_meldeordner_patienten(self):
        for d in sorted((WURZEL / 'modules').iterdir()):
            quellen = ' '.join(p.read_text(encoding='utf-8') for p in d.glob('src/*.php'))
            if 'PraxisherzPatienten::melden' not in quellen:
                continue
            for f, pfade in strenge_dienste(d.name):
                if d.name == 'telefon' and 'php' not in f.read_text(encoding='utf-8'):
                    continue   # Anlage, Fax, Whisper usw. führen nie PHP des Moduls aus; nur der KI-Dienst (haken.php) – so wenig Zugriff wie möglich
                with self.subTest(dienst=f.name):
                    self.assertIn('-/var/spool/praxisherz/patienten', pfade.split(), f'{f.name}: Meldeordner des Patientenverzeichnisses fehlt in ReadWritePaths')

    def test_fragebogen_abgleich_darf_nachrichten_schicken(self):
        pfade = dict(strenge_dienste('fragebogen'))[WURZEL / 'modules/fragebogen/systemd/praxisherz-fragebogen-abgleich.service']
        self.assertIn('-/var/spool/praxisherz/nachrichten/fragebogen', pfade.split())


if __name__ == '__main__':
    unittest.main()
