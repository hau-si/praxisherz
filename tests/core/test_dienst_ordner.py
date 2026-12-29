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

    def test_postabruf_reicht_messdaten_weiter(self):
        pfade = dict(strenge_dienste('dokumente'))[WURZEL / 'modules/dokumente/systemd/praxisherz-dokumente-post.service']
        self.assertIn('-/var/spool/praxisherz/austausch/dokumente_qm', pfade.split())
        self.assertIn('-/var/spool/praxisherz/arbeitsplatz/dokumente', pfade.split())      # zurückgekommene Erinnerungen an den Recall

    def test_recall_und_kalender(self):
        """Terminlinks und vergebene Termine gehen über den Ordner des Kalenders in beide Richtungen."""
        dienst = (WURZEL / 'installer/vorlagen/praxisherz-recall.service').read_text(encoding='utf-8')
        for mid in ('sono', 'dokumente', 'kalender'):
            self.assertIn('-/var/spool/praxisherz/arbeitsplatz/' + mid, dienst)
        for n in ('online', 'pflege', 'menue'):
            pfade = dict(strenge_dienste('kalender'))[WURZEL / f'modules/kalender/systemd/praxisherz-kalender-{n}.service'].split()
            self.assertIn('-/var/spool/praxisherz/arbeitsplatz/kalender', pfade, n)

    def test_auswertung_meldet_listenzahlen(self):
        """Listenzahlen::melden schreibt aus der täglichen Pflege in den Ordner der Basis (Zuständigkeiten)."""
        pfade = dict(strenge_dienste('auswertung'))[WURZEL / 'modules/auswertung/systemd/praxisherz-auswertung-pflege.service'].split()
        self.assertIn('-/var/spool/praxisherz/arbeitsplatz/auswertung', pfade)

    def test_personal_meldet_abwesende(self):
        """Urlaub::abwesendMelden läuft auch im Erinnerungsdienst: Dokumente, Telefon, QM (Teambesprechung) und Kalender (Besetzungsplan)."""
        pfade = dict(strenge_dienste('personal'))[WURZEL / 'modules/personal/systemd/praxisherz-personal-erinnern.service'].split()
        for o in ('dokumente_personal', 'personal_telefon', 'personal_qm', 'kalender_personal'):
            self.assertIn('-/var/spool/praxisherz/austausch/' + o, pfade)

    def test_doku_meldet_aufgaben(self):
        """AufgabenModul::melden läuft auch in der Pflege, falls das Modul Aufgaben erst später dazukommt."""
        pfade = dict(strenge_dienste('doku'))[WURZEL / 'modules/doku/systemd/praxisherz-doku-pflege.service'].split()
        self.assertIn('-/var/spool/praxisherz/austausch/doku_tasks', pfade)

    def test_laborauftrag(self):
        """Zusatzwerte zur Blutabnahme: Der Kalender legt Wünsche aus Pflege, Online-Buchung und Telefonmenü hin, die Kasse liest und meldet im Minutendienst."""
        for mid, dienst in (('kalender', 'online'), ('kalender', 'pflege'), ('kalender', 'menue'), ('kasse', 'zahlungen')):
            pfade = dict(strenge_dienste(mid))[WURZEL / 'modules' / mid / 'systemd' / f'praxisherz-{mid}-{dienst}.service'].split()
            self.assertIn('-/var/spool/praxisherz/austausch/kalender_kasse', pfade, dienst)
        for mid, ander in (('kasse', 'kalender'), ('kalender', 'kasse')):
            self.assertIn(f'[[exchange]]\nmodule = "{ander}"', (WURZEL / 'modules' / mid / 'module.toml').read_text(encoding='utf-8'))

    def test_fragebogen_abgleich_darf_nachrichten_schicken(self):
        pfade = dict(strenge_dienste('fragebogen'))[WURZEL / 'modules/fragebogen/systemd/praxisherz-fragebogen-abgleich.service']
        self.assertIn('-/var/spool/praxisherz/nachrichten/fragebogen', pfade.split())

    def test_kurzfrageboegen_in_beide_richtungen(self):
        """Fragebogen verschickt und antwortet aus dem Abgleich, das Telefon holt Antworten auch aus der Anrufliste ab."""
        for mid, dienst in (('fragebogen', 'praxisherz-fragebogen-abgleich.service'), ('telefon', 'praxisherz-telefon-anrufliste.service')):
            pfade = dict(strenge_dienste(mid))[WURZEL / 'modules' / mid / 'systemd' / dienst]
            self.assertIn('-/var/spool/praxisherz/austausch/fragebogen_telefon', pfade.split(), dienst)

    def test_akuttermin_online(self):
        """Homepage und Kalender tauschen Angebot und Buchungen in beiden Richtungen; der Kalender verschickt dabei auch SMS. Beide Dienste stehen im Manifest."""
        for mid, dienst in (('homepage', 'praxisherz-homepage-termine'), ('homepage', 'praxisherz-homepage-anfragen'),
                            ('kalender', 'praxisherz-kalender-online'), ('kalender', 'praxisherz-kalender-pflege')):
            pfade = dict(strenge_dienste(mid))[WURZEL / 'modules' / mid / 'systemd' / f'{dienst}.service'].split()
            self.assertIn('-/var/spool/praxisherz/austausch/homepage_kalender', pfade, dienst)
            if mid == 'kalender':
                self.assertIn('-/var/spool/praxisherz/nachrichten/kalender', pfade, dienst)
        for mid in ('homepage', 'kalender'):
            manifest = (WURZEL / 'modules' / mid / 'module.toml').read_text(encoding='utf-8')
            for datei in (WURZEL / 'modules' / mid / 'systemd').iterdir():
                self.assertIn(f'"{datei.name}"', manifest, 'Dienst wird sonst nie eingerichtet')

    def test_akuttermin_im_telefonmenue(self):
        """Der Dienst schreibt Antworten für das Telefon und SMS; ein Zeitgeber startet ihn, nie eine .path-Einheit (sie liefe in einer Schleife, solange die Marke liegt)."""
        ordner = WURZEL / 'modules/kalender/systemd'
        pfade = dict(strenge_dienste('kalender'))
        menue = pfade[ordner / 'praxisherz-kalender-menue.service'].split()
        self.assertEqual(menue, pfade[ordner / 'praxisherz-kalender-online.service'].split())
        for o in ('austausch/kalender_telefon', 'nachrichten/kalender', 'patienten'):
            self.assertIn('-/var/spool/praxisherz/' + o, menue)
        text = {n: (ordner / f'praxisherz-kalender-{n}.service').read_text(encoding='utf-8') for n in ('menue', 'online')}
        art = re.compile(r'(Restrict|Protect|Private|No|Lock|SystemCall|Capability|UMask|User|LogLevel|Syslog)')
        schutz = {n: sorted(z for z in t.splitlines() if art.match(z)) for n, t in text.items()}
        self.assertEqual(schutz['menue'], schutz['online'])
        self.assertIn('\nExecStart=/usr/bin/php /opt/praxisherz/kalender/current/lib/haken.php menue\n', text['menue'])
        self.assertIn('\nConditionPathExists=/var/lib/praxisherz/kalender/menue.an\n', text['menue'])
        self.assertFalse((ordner / 'praxisherz-kalender-menue.path').exists())
        self.assertRegex((ordner / 'praxisherz-kalender-menue.timer').read_text(encoding='utf-8'), r'(?m)^OnCalendar=\*-\*-\* \*:\*:00$')

    def test_anruf_vor_dem_termin(self):
        """Der Dienst antwortet dem Telefon, meldet Zustimmungen und bestätigt Absagen; er läuft nur, wenn Anrufe an sind oder jemand eine Probe wünscht."""
        ordner = WURZEL / 'modules/kalender/systemd'
        pfade = dict(strenge_dienste('kalender'))
        self.assertEqual(pfade[ordner / 'praxisherz-kalender-anrufe.service'].split(), pfade[ordner / 'praxisherz-kalender-menue.service'].split())
        text = (ordner / 'praxisherz-kalender-anrufe.service').read_text(encoding='utf-8')
        for marke in ('anrufe.an', 'anrufe.jetzt'):
            self.assertIn(f'\nConditionPathExists=|/var/lib/praxisherz/kalender/{marke}\n', text)
        self.assertIn('PathExists=/var/lib/praxisherz/kalender/anrufe.jetzt', (ordner / 'praxisherz-kalender-anrufe.path').read_text(encoding='utf-8'))

    def test_vorrang_bei_speicher_und_rechenzeit(self):
        """Telefon und Anmeldung gehen vor; was viel rechnet oder viel Speicher hält, weicht zuerst."""
        def wert(pfad, name):
            m = re.search(rf'^{name}=(-?\d+)$', (WURZEL / pfad).read_text(encoding='utf-8'), re.M)
            return int(m.group(1)) if m else 0
        tel, vor, dok = 'modules/telefon/systemd/praxisherz-telefon-', 'installer/vorlagen/praxisherz-', 'modules/dokumente/systemd/praxisherz-dokumente-'
        self.assertLess(wert(tel + 'asterisk.service', 'OOMScoreAdjust'), wert(vor + 'core-php.service', 'OOMScoreAdjust'))
        self.assertLess(wert(vor + 'core-php.service', 'OOMScoreAdjust'), 0)
        for schwer in (tel + 'whisper', tel + 'ansagen', tel + 'zeiten', vor + 'libretranslate', dok + 'aufbereiten'):
            self.assertEqual((wert(schwer + '.service', 'OOMScoreAdjust'), wert(schwer + '.service', 'CPUWeight')), (500, 30), schwer)
            self.assertGreaterEqual(wert(schwer + '.service', 'Nice'), 10, schwer)
        for lang in (vor + 'sicherung', vor + 'sicherung-anwenden'):
            self.assertEqual(wert(lang + '.service', 'CPUWeight'), 30)
        # Unter Last weicht, worauf niemand wartet
        for pflege in ('wartung', 'datenbanken', 'update-pruefen', 'module-pruefen', 'ueberblick'):
            self.assertEqual(wert(vor + pflege + '.service', 'CPUWeight'), 30, pflege)
        for hinten in ('verarbeiten', 'ki', 'post'):
            self.assertEqual(wert(dok + hinten + '.service', 'CPUWeight'), 50, hinten)
        # Kasse, Telefon und Web nie – auch nichts, das ihre Datenbanksperren am Tag halten kann (wartung-anwenden)
        nie = [*(WURZEL / 'modules/kasse/systemd').glob('*.service'), *(WURZEL / 'modules/telefon/systemd').glob('*.service'),
               *(WURZEL / (vor + n + '.service') for n in ('core-php', 'nachrichten', 'ki', 'wartung-anwenden', 'module-anwenden', 'module-auto'))]
        for f in nie:
            if f.stem.rsplit('-', 1)[1] in ('whisper', 'ansagen', 'zeiten') or not f.exists():
                continue                                     # Umwandeln und Ansagen erzeugen: oben, bewusst hinten
            gewicht = re.search(r'^CPUWeight=(\d+)$', f.read_text(encoding='utf-8'), re.M)
            self.assertGreaterEqual(int(gewicht.group(1)) if gewicht else 100, 100, f.name)

    def test_minutendienste_fuellen_das_protokoll_nicht(self):
        """LogLevelMax=notice nur zusammen mit SyslogLevel=notice (sonst fehlten auch die eigenen Zeilen) und nur bei Takt bis 60 s."""
        for t in [*(WURZEL / 'installer/vorlagen').glob('*.timer'), *(WURZEL / 'modules').glob('*/systemd/*.timer')]:
            takt = t.read_text(encoding='utf-8')
            m = re.search(r'^OnUnit(?:Active|Inactive)Sec=(\d+)(s|min)$', takt, re.M)
            oft = (bool(m) and int(m.group(1)) * (60 if m.group(2) == 'min' else 1) <= 60) or '\nOnCalendar=*-*-* *:*:00\n' in takt      # beides heißt: jede Minute
            text = t.with_suffix('.service').read_text(encoding='utf-8') if t.with_suffix('.service').exists() else ''
            self.assertEqual((oft, oft), ('\nLogLevelMax=notice\n' in text, '\nSyslogLevel=notice\n' in text), t.name)

    def test_dokumente_aufbereiten_ohne_schleife(self):
        """Die Marke, die den Dienst startet, entfernt systemd selbst vor dem Lauf; sonst startete er nach einem Absturz endlos neu."""
        ordner = WURZEL / 'modules/dokumente/systemd'
        marke = re.search(r'^PathExists=(\S+)$', (ordner / 'praxisherz-dokumente-aufbereiten.path').read_text(encoding='utf-8'), re.M).group(1)
        self.assertIn(f'ExecStartPre=/usr/bin/rm -f {marke}\n', (ordner / 'praxisherz-dokumente-aufbereiten.service').read_text(encoding='utf-8'))
        self.assertIn(marke.rsplit('/', 1)[1], (WURZEL / 'modules/dokumente/src/Verarbeitung.php').read_text(encoding='utf-8'))

    def test_kein_setgid_in_php_der_module(self):
        """RestrictSUIDSGID=yes lehnt mkdir und chmod mit Setgid-Bit ab (der Ordner für Online-Buchungen entstand nie). Unterordner erben ihre Rechte."""
        for d in sorted((WURZEL / 'modules').iterdir()):
            for p in [*d.glob('src/**/*.php'), *d.glob('lib/*.php')]:
                self.assertIsNone(re.search(r'\b(?:mkdir|chmod)\([^;]*\b0?[2367][0-7]{3}\b', p.read_text(encoding='utf-8')), f'{p.relative_to(WURZEL)}: Setgid-Bit')


if __name__ == '__main__':
    unittest.main()
