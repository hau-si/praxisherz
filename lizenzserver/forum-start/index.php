<?php
declare(strict_types=1);
// Praxisherz Forum: Startdatei für den Ordner httpdocs/forum. Wie das Programm dort eingerichtet wird, steht in lizenzserver/README.md.
// Nur diese Zeile anpassen, wenn der Lizenzserver woanders liegt (Pfad auf dem Webspace, keine Internetadresse).
$programm = __DIR__ . '/../../praxisherz/lizenzserver/forum/start.php';

ini_set('display_errors', '0');      // Meldungen von PHP nur ins Protokoll, nie auf die Seite
if (!is_file($programm)) $programm = __DIR__ . '/../forum/start.php';      // eigene Subdomain mit dem Zielordner lizenzserver/forum-start
if (!is_file($programm)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    exit('Das Forum ist gerade nicht erreichbar.');
}
require $programm;
