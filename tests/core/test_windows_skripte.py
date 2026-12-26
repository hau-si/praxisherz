"""Test: Installation und Deinstallation unter Windows räumen die frühere Fassung des Agents ab (core/client/*.ps1).

Läuft die frühere Fassung (eigene Aufgabe, eigener Ordner) weiter, hält sie die Einzelstart-Sperre, und der neue Agent beendet
sich nach einer Minute wieder; die Aktualisierung scheint zu hängen. PowerShell gibt es in der Testumgebung nicht, daher nur
eine Prüfung des Skripttextes."""
import re
import unittest
from pathlib import Path

CLIENT = Path(__file__).resolve().parents[2] / 'core' / 'client'


class FruehereFassung(unittest.TestCase):
    def pruefen(self, name: str):
        s = (CLIENT / name).read_text(encoding='utf-8-sig')
        self.assertIn('function FruehereFassungEntfernen', s)
        rumpf = s.split('function FruehereFassungEntfernen', 1)[1]
        for teil in ("'Kienzle-Agent'", 'Unregister-ScheduledTask', 'Get-Process kienzle-starter', "Join-Path $env:ProgramFiles 'Kienzle'"):
            self.assertIn(teil, rumpf, f'{name}: {teil}')
        # Aufgerufen wird sie, nachdem der heutige Agent angehalten ist.
        aufruf = [m.start() for m in re.finditer(r'^FruehereFassungEntfernen\s*$', s, re.M)]
        self.assertEqual(len(aufruf), 1, name)
        self.assertLess(s.index('Get-Process praxisherz-starter'), aufruf[0], name)
        # Sichtbare Meldungen nennen den früheren Namen nicht.
        for meldung in re.findall(r"Say '[^']*' '([^']*)'", rumpf.split('\n}\n', 1)[0]):
            self.assertNotIn('Kienzle', meldung, name)

    def test_installation(self):
        self.pruefen('install-windows.ps1')

    def test_deinstallation(self):
        self.pruefen('deinstallieren.ps1')

    def test_servername_in_hosts(self):
        """Kennt der PC den Servernamen nicht, trägt das Einrichten ihn in die hosts-Datei ein – vor der Anmeldung des Agents
        (Meldung des Nutzers 19.12.2026: ohne bekannten Namen scheiterte die Einrichtung); das Entfernen nimmt die Zeile wieder heraus."""
        s = (CLIENT / 'install-windows.ps1').read_text(encoding='utf-8-sig')
        self.assertEqual(len(re.findall(r'^ServernameSichern\s*$', s, re.M)), 1)
        self.assertLess(s.index('\nServernameSichern\n'), s.index('--anmelden'))
        for teil in ("drivers\\etc\\hosts", '# Praxisherz', '$cfg.hosts_ip', '$cfg.server_ips', 'flushdns'):
            self.assertIn(teil, s)
        weg = (CLIENT / 'deinstallieren.ps1').read_text(encoding='utf-8-sig')
        self.assertIn('# Praxisherz', weg)
        mac = (CLIENT / 'install-macos.command').read_text(encoding='utf-8')
        self.assertLess(mac.index('/etc/hosts'), mac.index('--anmelden'))
        linux = (CLIENT / 'install-linux.sh').read_text(encoding='utf-8')
        for teil in ('/etc/hosts', '# Praxisherz', 'hosts_ip', 'getent hosts'):
            self.assertIn(teil, linux)


    def test_anmeldung_wird_abgewartet(self):
        """Das Programm hat kein Konsolenfenster, „& $exe“ wartet nicht: Agent und Einrichtung meldeten sich gleichzeitig an, der Agent blieb rot
        (Meldung des Nutzers 26.12.2026). Ausgeführt auf echtem Windows in scripts/windows-einrichtung-probe.ps1."""
        s = (CLIENT / 'install-windows.ps1').read_text(encoding='utf-8-sig')
        self.assertNotRegex(s, r'& \$exe\b')
        self.assertIn("StarterRufen '--anmelden'", s)
        self.assertLess(s.index('Disable-ScheduledTask'), s.index("StarterRufen '--anmelden'"))
        self.assertLess(s.index("StarterRufen '--anmelden'"), s.index('Register-ScheduledTask -TaskName'))
        self.assertLess(s.rindex("'fertig'"), s.rindex('Read-Host'))

    def test_sicherung_lesen(self):
        """T2med-Sicherung (starter/sicherung.go): Beim erneuten Einrichten behält die Zuordnung ihre engen Rechte, eine untergeschobene fliegt vorher heraus;
        Linux startet den Dienst mit dem neuen Programm und räumt beim Entfernen auf."""
        s = (CLIENT / 'install-windows.ps1').read_text(encoding='utf-8-sig')
        self.assertLess(s.index("-like 'sicherung-*'"), s.index('/setowner'))
        self.assertIn("-and $_.Name -notlike 'sicherung-*') { & icacls.exe $_.FullName /reset", s)
        go = ''.join(p.read_text(encoding='utf-8') for p in sorted((CLIENT / 'starter').glob('sicherung*.go')))
        dateien = set(re.findall(r'"(sicherung-[a-z]+\.json)"', go))
        self.assertEqual(len(dateien), 8)
        weg = (CLIENT / 'deinstallieren-linux.sh').read_text(encoding='utf-8')
        for d in dateien:
            self.assertIn(d, weg)
        self.assertIn('systemctl restart praxisherz-agent.service', (CLIENT / 'install-linux.sh').read_text(encoding='utf-8'))

if __name__ == '__main__':
    unittest.main()
