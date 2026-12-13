<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Dauer der letzten Patientenabrufe aus T2med (Start aus der Akte), damit sich langsame Aufrufe zuordnen lassen:
 * Namensauflösung, Verbindung, TLS, Warten auf T2med. Datei aufrufzeiten.json im Datenordner, höchstens MAX Einträge,
 * nur Zeiten und HTTP-Status – nie Patient, Kontext oder Token.
 */
final class Aufrufzeiten {
    public const MAX = 30;

    public function __construct(private string $ordner) {}

    private function datei(): string { return rtrim($this->ordner, '/') . '/aufrufzeiten.json'; }

    /** $zeiten aus HttpClient::zeitenVon (Millisekunden ab Beginn der Anfrage), $gesamt = ganze Dauer des Abrufs in Millisekunden. */
    public function merken(int $gesamt, ?array $zeiten, bool $ok, string $weg, ?int $jetzt = null): void {
        $z = is_array($zeiten) ? $zeiten : [];
        $wert = static fn(string $k): int => max(0, (int)($z[$k] ?? 0));
        $eintrag = ['z' => $jetzt ?? time(), 'gesamt' => max(0, $gesamt), 'dns' => $wert('dns'), 'verbindung' => $wert('verbindung'),
            'tls' => $wert('tls'), 'antwort' => $wert('antwort'), 'ok' => $ok, 'weg' => in_array($weg, ['starter', 'direkt', 'uebergabe'], true) ? $weg : 'direkt'];
        $datei = $this->datei();
        $griff = @fopen($datei, 'c+');
        if ($griff === false) return;   // Messung ist nur Hilfe: nie den Start scheitern lassen
        try {
            flock($griff, LOCK_EX);
            $liste = json_decode((string)stream_get_contents($griff), true);
            $liste = is_array($liste) ? array_values(array_filter($liste, 'is_array')) : [];
            $liste[] = $eintrag;
            $liste = array_slice($liste, -self::MAX);
            ftruncate($griff, 0);
            rewind($griff);
            fwrite($griff, (string)json_encode($liste));
            fflush($griff);
        } finally {
            flock($griff, LOCK_UN);
            fclose($griff);
        }
    }

    /** Neueste zuerst, mit Mittelwert (Median) der Gesamtdauer. */
    public function liste(): array {
        $liste = json_decode((string)@file_get_contents($this->datei(), false, null, 0, 65536), true);
        $liste = is_array($liste) ? array_values(array_filter($liste, 'is_array')) : [];
        $dauern = array_map(static fn(array $e): int => (int)($e['gesamt'] ?? 0), $liste);
        sort($dauern);
        $n = count($dauern);
        $median = $n === 0 ? 0 : ($n % 2 ? $dauern[intdiv($n, 2)] : intdiv($dauern[$n / 2 - 1] + $dauern[$n / 2], 2));
        return ['eintraege' => array_reverse($liste), 'median' => $median];
    }
}
