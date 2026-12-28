<?php
declare(strict_types=1);
// Nachgestellter Postausgangsserver für die Tests (ohne TLS): php smtp-nachbau.php <Port> <Datei>. Merkt jede E-Mail in <Datei> (JSON-Liste).
// Passwort „falsch…“ wird abgelehnt; gibt es <Datei>.nein, lehnt er jede E-Mail ab.
[, $port, $datei] = $argv;
$s = stream_socket_server('tcp://127.0.0.1:' . $port);
while ($s && true) {
    if (!$c = @stream_socket_accept($s, 600)) continue;
    stream_set_timeout($c, 10);
    clearstatcache();
    $sag = static fn(string $t) => fwrite($c, $t . "\r\n");
    $sag('220 nachbau');
    $von = ''; $an = [];
    while (($z = fgets($c)) !== false) {
        $z = rtrim($z, "\r\n"); $b = strtoupper(substr($z, 0, 4));
        if ($b === 'EHLO') $sag("250-nachbau\r\n250 AUTH PLAIN");
        elseif ($b === 'AUTH') {
            $w = substr($z, 11);
            if ($w === '') { $sag('334 '); $w = rtrim((string)fgets($c)); }
            $sag(str_contains((string)base64_decode($w), "\0falsch") ? '535 nein' : '235 ja');
        } elseif ($b === 'MAIL') { $von = $z; is_file($datei . '.nein') ? $sag('550 nein') : $sag('250 ja'); }
        elseif ($b === 'RCPT') { $an[] = $z; $sag('250 ja'); }
        elseif ($b === 'DATA') {
            $sag('354 los');
            $roh = '';
            while (($l = fgets($c)) !== false && $l !== ".\r\n") $roh .= $l;
            [$kopf, $text] = explode("\r\n\r\n", $roh, 2);
            $liste = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : [];
            $liste[] = ['von' => $von, 'an' => $an, 'kopf' => $kopf, 'text' => (string)base64_decode($text)];
            file_put_contents($datei . '.neu', json_encode($liste)); rename($datei . '.neu', $datei);
            $sag('250 ja');
        } elseif ($b === 'QUIT') { $sag('221 bis bald'); break; }
        else $sag('250 ja');
    }
    fclose($c);
}
