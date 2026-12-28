<?php
declare(strict_types=1);
// Nachgestelltes Telefonmenü für die Tests: legt versiegelte Aufträge ab und liest die Antworten, wie es kzf_akut im Modul Telefon tut (gemeinsame Prüfdatei menue-beispiel.json). Nur erfundene Daten.
// Vorher: Speicher::$data setzen und Zeiten eintragen; danach menue_an().
use PraxisherzKalender\{Anliegen, Menue, MenueAuftrag, Speicher, Zeit};

const NUMMER = '+491701234567';
const FESTNETZ = '+493023125200';

/** Austauschordner mit einem Telefon, das sich meldet; das Menü ist danach eingeschaltet und bestätigt. */
function menue_an(string $dir, PraxisherzModul $k): void {
    @mkdir("$dir/austausch", 0770);
    Anliegen::$austausch = "$dir/austausch";
    Menue::speichern($k, ['telefon' => '1', 'gesperrt' => '1'], 'Carla Muster');
    telefon('ok');
    Menue::lebenszeichen(Menue::bereit($k));
}
function telefon(string $stand): void { file_put_contents(Menue::ordner('telefon.json'), json_encode(['format' => 1, 'zeit' => time(), 'stand' => $stand])); }

/** Hülle wie vom Telefon. */
function versiegeln(string $art, string $name, array|string $klar, string $pk = ''): string {
    $pk = (string)base64_decode(strtr(json_decode((string)file_get_contents($pk ?: Menue::ordner('schluessel.json')), true)['pk'], '-_', '+/'));
    $esk = random_bytes(32); $epk = sodium_crypto_scalarmult_base($esk); $nonce = random_bytes(12);
    $s = hash_hkdf('sha256', sodium_crypto_scalarmult($esk, $pk), 32, 'praxisherz-menue-v1', $epk . $pk);
    return (string)json_encode(['format' => 1, 'epk' => Menue::b64($epk), 'nonce' => Menue::b64($nonce),
        'ct' => Menue::b64(sodium_crypto_aead_chacha20poly1305_ietf_encrypt(is_string($klar) ? $klar : (string)json_encode($klar, JSON_UNESCAPED_UNICODE), "praxisherz-menue-v1|$art|$name", $nonce, $s))]);
}
/** @return string Kennung des Auftrags */
function auftrag(string $art, string $anruf, array $mehr = [], string $name = ''): string {
    $name = $name ?: bin2hex(random_bytes(16));
    $klar = $mehr + ['format' => 1, 'art' => $art, 'anruf' => $anruf, 'zeit' => Zeit::jetzt(), 'bis' => Zeit::jetzt() + ['halten' => 12, 'buchen' => 8, 'wunsch' => 300, 'loslassen' => 300][$art]] + ($art === 'loslassen' ? [] : ['nummer' => NUMMER]);
    file_put_contents(Menue::ordner("auftraege/$name.json"), versiegeln('auftrag', $name, $klar));
    return $name;
}
/** Antwort lesen und löschen, wie das Telefon; null = keine da */
function antwort(string $auftrag): ?array {
    $f = Menue::ordner("antworten/$auftrag.json");
    if (!is_file($f)) return null;
    $a = json_decode((string)file_get_contents($f), true);
    check((fileperms($f) & 0777) === 0660 && $a['format'] === 1 && $a['auftrag'] === $auftrag, 'Antwort: Rechte und Kennung');
    unlink($f);
    return array_diff_key($a, ['format' => 1, 'auftrag' => 1]);
}
function anruf(): string { return bin2hex(random_bytes(16)); }
/** Auftrag ablegen, eine Runde, Antwort. */
function frage(string $art, string $anruf, array $mehr = []): ?array { $n = auftrag($art, $anruf, $mehr); MenueAuftrag::runde($GLOBALS['k']); return antwort($n); }
/** Uhrzeiten einer Antwort auf „halten“, „10:00“ oder mit Tag, wenn nicht heute */
function zeiten(?array $a): array { return array_map(static fn(array $z): string => (Zeit::tagVon($z['beginn']) === Zeit::heute() ? '' : Zeit::kurz(Zeit::tagVon($z['beginn'])) . ' ') . Zeit::uhrVon($z['beginn']), $a['zeiten'] ?? []); }
/** Ein ganzer Anruf bis zur Buchung. @return array{antwort:array, vorgang:string, termin:int, anruf:string} */
function bucht_am_telefon(array $mehr = [], int $nr = 1): array {
    $a = anruf(); $v = date('Ymd_His', Zeit::jetzt()) . '_' . substr($a, 0, 8);
    $h = frage('halten', $a, $mehr);
    check(($h['stand'] ?? '') === 'frei', 'es ist etwas frei: ' . json_encode($h));
    $b = frage('buchen', $a, $mehr + ['nr' => $nr, 'vorgang' => $v]);
    return ['antwort' => $b, 'vorgang' => $v, 'termin' => (int)(Speicher::zeile('SELECT termin FROM vorgaenge WHERE vorgang = ?', [$v])['termin'] ?? 0), 'anruf' => $a];
}
/** Das Team wählt im Telefon den Patienten; null = Wahl aufgehoben */
function ordnetZu(string $vorgang, ?array $patient, int $fassung, array $mehr = []): void {
    file_put_contents(Menue::ordner("patient/$vorgang.json"), versiegeln('patient', $vorgang, $mehr + ['format' => 1, 'vorgang' => $vorgang, 'fassung' => $fassung, 'patient' => $patient, 'wer' => 'Carla Muster']));
}
