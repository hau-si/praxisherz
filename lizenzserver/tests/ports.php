<?php
declare(strict_types=1);

/**
 * Freier Port für einen Testserver, auf Wunsch mehrere hintereinander (geliefert wird der erste). Unter 32768: darüber vergibt das System
 * selbst Ports an ausgehende Verbindungen, gleichzeitig laufende Tests könnten ihn dann schon belegen.
 */
function freierPort(int $anzahl = 1): int {
    for ($versuch = 0; $versuch < 200; $versuch++) {
        $port = random_int(20000, 32000);
        $offen = [];
        for ($i = 0; $i < $anzahl; $i++) if ($s = @stream_socket_server('tcp://127.0.0.1:' . ($port + $i))) $offen[] = $s;
        foreach ($offen as $s) fclose($s);
        if (count($offen) === $anzahl) return $port;
    }
    throw new RuntimeException('Kein freier Port.');
}
