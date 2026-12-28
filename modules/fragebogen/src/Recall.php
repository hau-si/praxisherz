<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Erinnerungen der Basis (Praxis → Recall): Der Briefkasten nimmt Abbestellungen an (/a/<Kennung>), der Abgleich reicht sie an die Basis weiter – als
 * Dateien im Ordner der Verbindung „arbeitsplatz“: recall-briefkasten.json (Adresse und Zeit des letzten gelungenen Abgleichs; ohne frische Meldung
 * verschickt die Basis nichts) und recall-abbestellt-<Kennung>.json. Wem eine Kennung gehört, weiß nur die Basis. Format: docs/MODUL-SCHNITTSTELLE.md.
 */
final class Recall {
    /** Beim Briefkasten zu quittieren: [Kennung, Stand], schon sicher bei der Basis abgelegt. */
    public static function quittung(): array {
        $q = json_decode(Speicher::wert('recall_quittung'), true);
        return is_array($q) ? array_values(array_filter($q, static fn($x) => is_array($x) && count($x) === 2 && is_string($x[0] ?? null) && is_string($x[1] ?? null))) : [];
    }

    /** Nach einem gelungenen Abgleich: Stand und Abbestellungen an die Basis geben. Liefert die nächsten Quittungen. */
    public static function uebernehmen(\PraxisherzModul $k, array $antwort): array {
        $ordner = Vertretung::ordner($k);
        $kann = is_array($antwort['abbestellt'] ?? null);
        $quittung = [];
        if ($ordner !== '' && @is_dir($ordner)) {
            self::schreiben($ordner, 'recall-briefkasten.json', ['format' => 1, 'url' => Postfach::adresse(), 'abbestellen' => $kann, 'zeit' => time()]);
            foreach ($kann ? array_slice($antwort['abbestellt'], 0, 500) : [] as $a) {
                if (!is_array($a) || !is_string($a['id'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{22}$/D', $a['id']) || !in_array($a['stand'] ?? '', ['weg', 'doch'], true)) continue;
                if (self::schreiben($ordner, 'recall-abbestellt-' . $a['id'] . '.json', ['format' => 1, 'kennung' => $a['id'], 'stand' => $a['stand'], 'zeit' => (int)($a['zeit'] ?? 0)])) $quittung[] = [$a['id'], $a['stand']];
            }
        }
        $json = (string)json_encode($quittung);
        if (Speicher::wert('recall_quittung') !== $json) Speicher::setzen('recall_quittung', $json);
        return $quittung;
    }

    private static function schreiben(string $ordner, string $name, array $d): bool {
        $tmp = $ordner . '/.' . $name . '.neu';
        return @file_put_contents($tmp, (string)json_encode($d, JSON_UNESCAPED_SLASHES)) !== false && @chmod($tmp, 0660) && @rename($tmp, $ordner . '/' . $name);
    }
}
