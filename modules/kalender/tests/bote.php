<?php
declare(strict_types=1);
// Nachgestelltes Modul Homepage samt Plugin für die Tests: nimmt soll.json an, meldet ist.json, legt versiegelte Eingänge ab. Nur erfundene Daten.
// Vorher: Online::$austausch auf einen eigenen Ordner setzen. $wp = was auf der Homepage steht.
use PraxisherzKalender\{Online, Zeit};

$wp = ['folge' => 0, 'angebot' => [], 'buchungen' => []];
function soll(): array { return (array)json_decode((string)@file_get_contents(Online::$austausch . '/soll.json'), true); }
/** Was nach außen geht, ohne die Texte der Praxis und ohne lange Zufallswerte: In einem Schlüssel steht sonst irgendwann von selbst „neu“ oder „max“. */
function nach_aussen(): string { return (string)preg_replace('~"[A-Za-z0-9+/_=-]{20,}"~', '""', (string)json_encode(array_diff_key(soll(), ['texte' => 1]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
/** Übertragung: das Angebot steht danach dort, Freigegebenes ist weg. */
function bote(array $mehr = []): void {
    global $wp;
    $s = soll();
    $wp['folge'] = $s['folge'];
    $wp['angebot'] = $s['buchen'] ? array_column(array_merge($s['angebot'], ...array_column($s['arten'] ?? [], 'angebot')), null, 'platz') : [];
    $wp['buchungen'] = array_diff_key($wp['buchungen'], array_flip($s['frei']));
    $wp['zeit'] = Zeit::jetzt();
    melden($mehr);
}
function melden(array $mehr = []): void {
    global $wp;
    $b = [];
    foreach ($wp['buchungen'] as $n => $p) $b[] = ['buchung' => $n, 'platz' => $p];
    file_put_contents(Online::$austausch . '/ist.json', json_encode($mehr + ['ok' => true, 'meldung' => '', 'zeit' => $wp['zeit'], 'folge' => $wp['folge'], 'folge_dort' => $wp['folge'], 'gilt_bis' => $wp['zeit'] + 900, 'buchungen' => $b, 'tabellen' => true, 'plugin' => $wp['plugin'] ?? '0.16.0', 'zurueckgesetzt' => 0, 'adresse' => 'https://www.example.org']));
}
function eingang(string $b, string $platz, ?array $klar): void {
    @mkdir(Online::$austausch . '/eingang', 0770);
    file_put_contents(Online::$austausch . "/eingang/$b.json", json_encode(['format' => 1, 'buchung' => $b, 'platz' => $platz, 'eingang' => Zeit::jetzt(), 'lesbar' => $klar !== null, 'daten' => $klar === null ? '' : base64_encode(sodium_crypto_box_seal((string)json_encode($klar), (string)base64_decode(soll()['dienst'])))]));
}
const PATIENT = ['art' => 'buchung', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'handy' => '+491701234567', 'fuer' => 'selbst', 'anlaesse' => [1, 3], 'text' => 'Husten seit gestern', 'beratung' => true, 'rezept' => false,
    'au' => ['ab' => '2027-01-12', 'tage' => 3], 'einwilligung' => true];
/** Im Plugin gebucht: Zeit ist dort weg, das Paket liegt bereit. */
function bucht(string $uhr, array $mehr = [], string $tag = '2027-01-12'): string {
    global $wp;
    $b = bin2hex(random_bytes(16));
    $z = array_values(array_filter($wp['angebot'], static fn(array $a): bool => $a['beginn'] === uhr($tag, $uhr)))[0] ?? null;
    check($z !== null, "$uhr steht auf der Homepage");
    unset($wp['angebot'][$z['platz']]);
    $wp['buchungen'][$b] = $z['platz'];
    eingang($b, $z['platz'], $mehr + ['buchung' => $b, 'platz' => $z['platz']] + PATIENT);
    melden();
    return $b;
}
function sagtAb(string $code): string { $b = bin2hex(random_bytes(16)); eingang($b, '', ['art' => 'absage', 'buchung' => $b, 'code' => $code]); return $b; }
/** Uhrzeiten auf der Homepage laut soll.json. */
function angebot(string $tag = '2027-01-12'): array { return array_values(array_map(static fn(array $a): string => Zeit::uhrVon($a['beginn']), array_filter(soll()['angebot'] ?? [], static fn(array $a): bool => Zeit::tagVon($a['beginn']) === $tag))); }
/** Zeiten einer weiteren Terminart laut soll.json, „2027-01-14 08:00“ */
function zeitenVon(int $nr): array { return array_map(static fn(array $a): string => Zeit::tagVon($a['beginn']) . ' ' . Zeit::uhrVon($a['beginn']), array_column(soll()['arten'] ?? [], 'angebot', 'nr')[$nr] ?? []); }
