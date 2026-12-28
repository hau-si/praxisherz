<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * „Auf die Liste“ (für den nächsten Kontakt): Die Liste gehört der Basis, gesetzt und abgehakt wird im Browser an der Patientenkarte (core.js). Hier stehen nur
 * der Vorschlag aus dem Dokument und die Marke „auf der Liste“. Am Dokument selbst ändert sich dadurch nichts: Es geht seinen Weg weiter.
 *
 * Der Stand kommt aus kontaktliste.json im Ordner der Verbindung „arbeitsplatz“ (nur Nummer und Stand, docs/MODUL-SCHNITTSTELLE.md). Fehlt die Datei oder ist sie
 * nicht lesbar, steht keine Marke da.
 */
final class Liste {
    /** Nur für Tests und die Vorschau: Ordner statt der Verbindung. */
    public static ?string $ordner = null;
    private const DATEI_MAX = 2 * 1024 * 1024;
    /** @var array<string, array<string, true>> je Datei einmal gelesen (eine Anfrage) */
    private static array $offen = [];

    /** Steht dieses Dokument offen auf einer Liste? */
    public static function offen(int $id): bool {
        $ordner = self::$ordner ?? (string)(dk_modul()->verbindung('arbeitsplatz')['ordner'] ?? '');
        return isset((self::$offen[$ordner] ??= self::lesen($ordner))[(string)$id]);
    }

    public static function vergessen(): void { self::$offen = []; }

    private static function lesen(string $ordner): array {
        $datei = $ordner . '/kontaktliste.json';
        if ($ordner === '' || !@is_file($datei) || is_link($datei) || (int)@filesize($datei) > self::DATEI_MAX) return [];
        $j = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($j) || ($j['format'] ?? null) !== 1 || !is_array($j['vorgaenge'] ?? null)) return [];
        return array_map(static fn(): bool => true, array_filter($j['vorgaenge'], static fn(mixed $v): bool => is_array($v) && ($v['stand'] ?? '') === 'offen'));
    }

    /**
     * Vorschlag für patientKarte(['liste' => …]): was laut KI zu tun ist, sonst der Betreff. Immer vorher änderbar, mehrere einzeln wählbar; was schon als Aufgabe
     * vergeben ist, fehlt.
     */
    public static function vorschlag(array $d): array {
        $tun = array_values(array_filter(Dokumente::kern($d)['zu_tun'], static fn(string $t): bool => !Dokumente::aufgabeGibtEs((int)$d['id'], $t)));
        $betreff = trim((string)$d['betreff']);
        return ['text' => $tun[0] ?? ($betreff !== '' ? $betreff : Dokumente::titel($d)), 'auswahl' => count($tun) > 1 ? $tun : [], 'aendern' => true, 'dringend' => (int)$d['dringend'] === 1,
            'woher' => implode(', ', array_filter([$d['quelle'] === 'mail' ? 'E-Mail' : ($d['art'] === 'sonstiges' ? '' : (Dokumente::ARTEN[$d['art']] ?? '')), Benennung::kurz($d)]))];
    }
}
