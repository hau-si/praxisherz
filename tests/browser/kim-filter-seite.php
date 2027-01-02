<?php
declare(strict_types=1);
// Abschnitt „KIM“ der Basis (Einrichtung → Verbindungen) für test_kim_filter.py: ein erfundenes KIM-Konto, Skripte und Stile der Basis.
require __DIR__ . '/../../core/php/bootstrap.php';
$st = ['postfaecher' => [['id' => 'aaaaaaaa', 'art' => 'kim', 'an' => true, 'adresse' => 'praxis.beispiel@kv.dox.kim.telematik', 'host' => '192.0.2.10', 'port' => 995, 'sicher' => 'tls', 'smtp_port' => 465, 'smtp_fachdienst' => 'smtp.example.org:465']],
    'nutzung' => [['modul' => 'dokumente', 'name' => 'Dokumente', 'verbindung' => 'postfaecher']], 'tests' => []];
$seite = new Praxisherz\Core\MailSeite($st, fn(string $a, array $x = []): string => '<input type="hidden" name="action" value="' . $a . '">', fn(array $t, string $k): string => '');
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>KIM</title><link rel="stylesheet" href="' . Praxisherz\Core\View::datei('core.css')
    . '"><script defer src="' . Praxisherz\Core\View::datei('core.js') . '"></script></head><body><main>' . $seite->kim('') . '</main></body></html>';
