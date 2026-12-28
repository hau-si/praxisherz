<?php
declare(strict_types=1);

namespace PraxisherzFragebogen;

/**
 * Teil des Moduls an der Übersicht des Patienten (Praxis → Verzeichnis, PraxisherzKarte „uebersicht“): verschickte, ausgefüllte und abgelegte Fragebögen mit
 * Titel, Datum, Stand und wer – nie Antworten oder Punkte. Dazu die Geri-Assessments (Recht „Scores ausfüllen“), ebenso ohne Werte. Gesucht wird über Patientennummer und Geburtsdatum, ob es passt, entscheidet PraxisherzKarte::passt.
 */
final class Uebersicht {
    private const WEGE = ['sms' => 'per SMS', 'email' => 'per E-Mail', 'qr' => 'als QR-Code', 'pad' => 'am Pad', 'tablet' => 'am Tablet'];

    /** @return list<array> */
    public static function einladungen(array $patient): array {
        $db = Speicher::pdo();
        // Der Bogen selbst (groß) steht in derselben Zeile: ohne diese Listen müsste jede Suche an allen Bögen vorbei. Sie hängen an keiner Fassung der Datenbank.
        try {
            $db->exec("CREATE INDEX IF NOT EXISTS einladungen_geb ON einladungen (geburtsdatum)");
            $db->exec("CREATE INDEX IF NOT EXISTS einladungen_nummer ON einladungen (ltrim(nummer, '0'))");
        } catch (\PDOException) { /* gerade gesperrt: dieses Mal ohne */ }
        $s = $db->prepare("SELECT id, titel, name, geburtsdatum, nummer, status, wege, erstellt, erstellt_von, ausgefuellt, abgelegt, abgelegt_von, geaendert, geb_ok, archiviert, warn FROM einladungen
            WHERE (ltrim(nummer, '0') = ? OR geburtsdatum = ?) AND vertretung = '' ORDER BY erstellt DESC LIMIT 500");
        $s->execute([$patient['nummer'] ?: '-', $patient['geburtsdatum'] ?: '-']);
        return array_values(array_filter($s->fetchAll(), static fn(array $e): bool => \PraxisherzKarte::passt($patient, ['nummer' => $e['nummer'], 'nachname' => $e['name'], 'geburtsdatum' => $e['geburtsdatum']])));
    }

    /** Geri-Assessments des Patienten: Datum, Stand und wer, nie Werte; das nächste beginnt mit einem Klick. @return list<array> */
    private static function geri(\PraxisherzModul $k, string $base, array $patient): array {
        $p = Mappe::patient(['name' => trim(($patient['vorname'] ?? '') . ' ' . ($patient['nachname'] ?? '')), 'geburtsdatum' => $patient['geburtsdatum'] ?? '', 'nummer' => (string)($patient['nummer'] ?? ''), 'quelle' => 'telefonbuch']);
        $o = [];
        foreach ($p ? Mappe::verlauf($k, $p) : [] as $z) {
            if ($z['score'] !== Geri::ID) continue;
            $o[] = \PraxisherzKarte::eintrag($z['zeit'], Geri::TITEL, ['text' => $z['von'] !== '' ? 'geprüft von ' . $z['von'] : '', 'stand' => $z['abgelegt'] ? 'in der Akte' : 'gespeichert', 'stufe' => $z['abgelegt'] ? 'ok' : '',
                'symbol' => 'checkliste', 'link' => $base . '/scores?geri=1', 'bereich' => 'Scores']);
        }
        return $o;
    }

    public static function daten(array $r, string $base, array $patient, ?\PraxisherzModul $k = null): array {
        $offen = [];
        $verlauf = $k && !empty($r['scores']) ? self::geri($k, $base, $patient) : [];
        foreach ($r['lesen'] || $r['einladen'] ? self::einladungen($patient) : [] as $e) {
            $st = (string)$e['status'];
            $wege = implode(', ', array_filter(array_map(static fn(string $w): string => self::WEGE[explode(':', $w)[0]] ?? '', explode(',', (string)$e['wege']))));
            [$zeit, $stand, $stufe, $text] = match ($st) {
                'neu', 'offen' => [(int)$e['erstellt'], 'noch offen', '', trim($wege . ' geschickt') . ', ' . \PraxisherzKarte::wann((int)$e['erstellt'])],
                'ausgefuellt' => [(int)$e['ausgefuellt'], (int)$e['geb_ok'] === 0 ? 'bitte prüfen' : 'ausgefüllt', 'warn', 'ausgefüllt ' . \PraxisherzKarte::wann((int)$e['ausgefuellt'])],
                'abgelegt' => [(int)$e['abgelegt'], 'in der Akte', 'ok', (string)$e['abgelegt_von'] !== '' ? 'abgelegt von ' . $e['abgelegt_von'] : ''],
                'zurueckgezogen' => [(int)$e['geaendert'], 'zurückgezogen', '', ''],
                default => [(int)$e['geaendert'], 'nicht ausgefüllt', '', 'geschickt ' . \PraxisherzKarte::wann((int)$e['erstellt'])],
            };
            $laeuft = in_array($st, ['neu', 'offen', 'ausgefuellt'], true) && !(int)$e['archiviert'];
            if (!$laeuft && $st === 'ausgefuellt') [$stand, $stufe, $text] = ['ausgefüllt', 'ok', ''];
            // Warnzeichen, die noch niemand gesehen hat: immer oben, auch aus Akte und Archiv
            if ((int)$e['warn'] === Warnzeichen::OFFEN && $r['lesen']) [$laeuft, $stand, $stufe] = [true, 'Warnzeichen ansehen', 'err'];
            $z = \PraxisherzKarte::eintrag($zeit, preg_match('/bogen|formular|anmeldung/iu', (string)$e['titel']) ? (string)$e['titel'] : 'Fragebogen ' . $e['titel'], ['text' => $text, 'stand' => $stand, 'stufe' => $stufe, 'symbol' => 'checkliste',
                'link' => $base . '/?reiter=' . Einladungen::reiter($st, (int)$e['archiviert']) . '&id=' . rawurlencode((string)$e['id']), 'bereich' => 'Fragebögen']);
            if ($laeuft) $offen[] = $z; else $verlauf[] = $z;
        }
        usort($verlauf, static fn(array $a, array $b): int => $b['zeit'] <=> $a['zeit']);
        return ['offen' => $offen, 'verlauf' => $verlauf];
    }
}
