<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Patient, den jemand oben in der Patientenleiste wählt (vor oder nach der Aufnahme). Mit Patientennummer gilt der Eintrag im Verzeichnis der Basis;
 * passt das Geburtsdatum dort nicht, wird nicht zugeordnet. Von Hand Eingegebenes geht auch, ohne Nummer aber nie per GDT in die Akte.
 */
final class Zuordnung {
    public const OHNE = 'ohne';
    public const VERALTET = 'Nicht geändert: Der Patient dieses Gesprächs wurde inzwischen an anderer Stelle geändert. Bitte die Seite neu laden.';
    public const ANDERER = 'Nicht übertragen: Der Patient dieses Gesprächs wurde inzwischen geändert. Hier steht der neue Stand, bitte ansehen.';

    /** Prüfwert des Patienten am Gespräch: Die Seite schickt mit, wen sie gezeigt hat. */
    public static function marke(array $s): string {
        if ((int)$s['probe'] === 1) return self::OHNE;
        $p = $s['patient'];
        return substr(hash('sha256', (string)json_encode(array_map(static fn(string $f): string => (string)($p[$f] ?? ''), ['nummer', 'nachname', 'vorname', 'geburtsdatum', 'pid']))), 0, 16);
    }

    /** Ist der Patient, den die Seite oben zeigt, der des Aufrufs aus T2med? Sonst gilt der gezeigte und der Aufruf nicht. */
    public static function passt(array $aufruf, mixed $e): bool {
        if (!is_array($e) || !is_string($e['geburtsdatum'] ?? null) || !is_string($e['nummer'] ?? '')) return false;
        return $e['geburtsdatum'] === (string)$aufruf['geburtsdatum'] && ltrim($e['nummer'] ?? '', '0') === ltrim((string)$aufruf['nummer'], '0');
    }

    /** Angaben aus dem Browser prüfen; mit Nummer zählen Name und Geburtsdatum des Verzeichnisses. */
    public static function pruefen(mixed $e): array {
        if (!is_array($e)) throw new \InvalidArgumentException('Bitte oben einen Patienten wählen.');
        $t = static fn(string $f, int $max): string => is_string($e[$f] ?? null) ? mb_substr(trim((string)preg_replace('/[\p{C}\s]+/u', ' ', $e[$f])), 0, $max) : '';
        $p = ['pid' => '', 'nummer' => ltrim($t('nummer', 12), '0'), 'vorname' => $t('vorname', 80), 'nachname' => $t('nachname', 80), 'geburtsdatum' => $t('geburtsdatum', 10), 'geschlecht' => '', 'quelle' => 'hand'];
        if ($p['nachname'] === '') throw new \InvalidArgumentException('Der Nachname fehlt.');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $p['geburtsdatum'], $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new \InvalidArgumentException('Das Geburtsdatum fehlt oder stimmt nicht.');
        if ($p['nummer'] !== '' && !ctype_digit($p['nummer'])) throw new \InvalidArgumentException('Die Patientennummer besteht nur aus Ziffern.');
        $k = $p['nummer'] !== '' ? \PraxisherzPatienten::verzeichnis() : null;
        if ($k !== null) {
            try {
                $v = $k::nachPatientennummer($p['nummer']);
                if ($v && !$k::sicher($p)) throw new \InvalidArgumentException('Unter dieser Patientennummer steht im Verzeichnis jemand anderes. Bitte den Patienten im Verzeichnis suchen.');
            } catch (\PDOException) { throw new \RuntimeException('Das Verzeichnis ist gerade nicht erreichbar. Bitte noch einmal versuchen.'); }
            if ($v) $p = ['vorname' => (string)$v['vorname'], 'nachname' => (string)$v['nachname'], 'geburtsdatum' => (string)$v['geburt'] !== '' ? (string)$v['geburt'] : $p['geburtsdatum'],
                'geschlecht' => \PraxisherzPatienten::geschlecht($p), 'quelle' => 'telefonbuch'] + $p;
        }
        return $p + ['name' => trim($p['vorname'] . ' ' . $p['nachname'])];
    }
}
