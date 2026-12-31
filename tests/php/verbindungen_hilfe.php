<?php
declare(strict_types=1);
// Gemeinsame Hilfen für Tests mit Verbindungen (Status-Datei, Anfragen des Webinterfaces).
require_once __DIR__ . '/lib.php';

use Praxisherz\Core\Connections;

function con_env(array $status = []): array {
    $env = new Env();
    Connections::$state = $env->dir . '/verb'; mkdir(Connections::$state);
    Connections::$unit = $env->dir . '/praxisherz-verbindungen.path'; touch(Connections::$unit);
    Connections::$ablageStand = $env->dir . '/ablage-stand.json';
    Connections::$nachrichtenStand = $env->dir . '/nachrichten-stand.json';
    Connections::$smsDienst = $env->dir . '/sms-dienst.json';
    // Freigeschaltete T2med-API ist hier die Vorgabe; gesperrt prüft t2med_api.php
    file_put_contents(Connections::$state . '/status.json', json_encode($status + ['t2med_api' => ['frei' => true, 'wann' => 1700000000],
        't2med' => ['base_url' => 'https://t2med.example.org:16567/fhir', 'launch_urls' => ['https://t2med.example.org:16567/fhir'], 'pin' => false, 'api_key_gesetzt' => true, 'zertifikat' => ''],
        'mail' => null, 'ablage' => [['id' => 'steuerbuero', 'name' => 'Steuer<b>büro', 'art' => 'smb', 'host' => 'nas.example.org', 'freigabe' => 'praxis', 'ordner' => 'Praxisherz', 'passwort_gesetzt' => true]],
        'tests' => ['t2med' => ['ok' => true, 'meldung' => 'FHIR-Server antwortet', 'zeit' => time()]],
        'nutzung' => [['modul' => 'beispiel', 'name' => 'Beispielmodul', 'verbindung' => 't2med', 'zweck' => 'Patient lesen', 'pflicht' => true]],
        'letzte' => ['ok' => false, 'meldung' => 'Fehler <script>', 'zeit' => time()], 'sftp_schluessel' => 'ssh-ed25519 AAAATEST ph-ablage']));
    return [$env, new Connections($env->db)];
}

/** Wartende Aufträge an den Verbindungsdienst (je Auftrag eine Datei, älteste zuerst). */
function anfragen_v(Env $env): array {
    $out = [];
    foreach (is_dir($env->dir . '/anfragen') ? scandir($env->dir . '/anfragen') : [] as $n) {
        if (preg_match('/^verbindungen-\d{1,20}-[0-9a-f]{8,32}\.json$/D', $n)) $out[] = $env->dir . '/anfragen/' . $n;
    }
    sort($out);          // die Zeit steht im Namen
    return $out;
}

/** Alle wartenden Aufträge verwerfen. */
function anfragen_v_leeren(Env $env): void { foreach (anfragen_v($env) as $f) unlink($f); }

/** Ältesten wartenden Auftrag lesen und entfernen. */
function req_v(Env $env): array {
    $f = anfragen_v($env)[0] ?? '';
    check($f !== '', 'kein Auftrag an den Verbindungsdienst');
    $r = json_decode((string)file_get_contents($f), true);
    check(substr(sprintf('%o', fileperms($f)), -3) === '600', 'Anfrage mit Passwörtern nicht 0600');
    unlink($f);
    return $r;
}
