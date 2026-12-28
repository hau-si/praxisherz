<?php
declare(strict_types=1);
// Vorschau „Online buchen“: steht für das Modul Homepage samt Plugin. Nimmt das Angebot des Kalenders an und meldet es zurück; $neu = Buchungen aus dem Browser
// ([[Tag, wievielte angebotene Zeit, Angaben]]). Nur erfundene Daten. Datei „still“ im Austauschordner = die Homepage antwortet nicht.
use PraxisherzKalender\{Online, Zeit};
function kalender_homepage(array $neu = [], string $absage = ''): void {
    $o = Online::$austausch;
    $s = json_decode((string)@file_get_contents("$o/soll.json"), true);
    if (!is_array($s) || is_file("$o/still")) return;
    $alt = json_decode((string)@file_get_contents("$o/ist.json"), true) ?: [];
    $b = array_values(array_filter((array)($alt['buchungen'] ?? []), static fn(array $z): bool => !in_array($z['buchung'], $s['frei'], true)));
    foreach ($neu as [$tag, $nr, $angaben]) {
        $platz = array_values(array_filter($s['angebot'], static fn(array $a): bool => Zeit::tagVon($a['beginn']) === $tag))[$nr]['platz'] ?? null;
        if ($platz === null) continue;
        $id = bin2hex(random_bytes(16));
        $b[] = ['buchung' => $id, 'platz' => $platz];
        $klar = $angaben + ['art' => 'buchung', 'buchung' => $id, 'platz' => $platz, 'fuer' => 'selbst', 'anlaesse' => [], 'text' => '', 'beratung' => false, 'rezept' => false, 'au' => null, 'einwilligung' => true];
        if (!is_dir("$o/eingang")) mkdir("$o/eingang", 0770);
        file_put_contents("$o/eingang/$id.json", json_encode(['format' => 1, 'buchung' => $id, 'platz' => $platz, 'eingang' => Zeit::jetzt(), 'lesbar' => true, 'daten' => base64_encode(sodium_crypto_box_seal((string)json_encode($klar), (string)base64_decode($s['dienst'])))]));
    }
    if ($absage !== '') {          // Code aus dem Link „Absagen“ einer SMS
        $id = bin2hex(random_bytes(16));
        if (!is_dir("$o/eingang")) mkdir("$o/eingang", 0770);
        file_put_contents("$o/eingang/$id.json", json_encode(['format' => 1, 'buchung' => $id, 'platz' => '', 'eingang' => Zeit::jetzt(), 'lesbar' => true, 'daten' => base64_encode(sodium_crypto_box_seal((string)json_encode(['art' => 'absage', 'buchung' => $id, 'code' => $absage]), (string)base64_decode($s['dienst'])))]));
    }
    file_put_contents("$o/ist.json", json_encode(['ok' => true, 'meldung' => '', 'zeit' => Zeit::jetzt(), 'folge' => $s['folge'], 'folge_dort' => $s['folge'], 'gilt_bis' => Zeit::jetzt() + 900, 'buchungen' => $b, 'tabellen' => true, 'plugin' => version_compare((string)($alt['plugin'] ?? ''), '0.17.0', '>') ? $alt['plugin'] : '0.17.0',
        'zurueckgesetzt' => 0, 'adresse' => 'https://www.example.org', 'signatur' => 'bekannt']));
}
