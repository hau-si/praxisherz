<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Dokumente, die gerade per GDT an einen PC gehen. „In der Akte“ und „erledigt“ gilt erst, wenn der Agent die Datei dort geschrieben hat (Quittung der
 * Basis, \PraxisherzGdt::quittung). Scheitert es, steht das Dokument mit dem Grund wieder offen im Posteingang – es verschwindet nie mehr still
 * (Meldung des Nutzers 16.12.2026). Je GDT-Datei eine Zeile; sie ist weg, sobald das Ergebnis feststeht.
 */
final class Uebergabe {
    /** So lange (Sekunden) darf die Datei liegen, bis der PC sie holt: danach zurückziehen. Antworten schreibt der Dienst auch abends, der PC holt sie morgens. */
    private const FRIST = ['antwort' => 86400];
    private const FRIST_SONST = 600;
    /** Abgeholt, aber keine Rückmeldung: danach ist offen, ob sie geschrieben ist. */
    private const UNKLAR = 600;

    /** Meldet die Basis zurück, was am PC geschehen ist? Eine ältere kennt das nicht: dann gilt wie früher die Übergabe. */
    public static function an(): bool { return class_exists('PraxisherzGdt') && method_exists('PraxisherzGdt', 'quittung'); }

    /** Merken: $art ablegen (danach erledigt) | aufgabe (danach in der Akte, bleibt offen) | arzt (bleibt bei der Ärztin) | nochmal | antwort. $teile: Spalten, die bei einem Fehler wieder offen sind. */
    public static function merken(string $kennung, int $dokument, string $art, array $teile, string $pc, string $wer, int $fax = 0, ?int $jetzt = null): void {
        Speicher::pdo()->prepare('INSERT INTO uebergaben (kennung, dokument, fax, art, teile, pc, wer, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$kennung, $dokument, $fax, $art, implode(',', $teile), mb_substr($pc, 0, 80), mb_substr($wer, 0, 80), $jetzt ?? time()]);
    }

    /** Was von diesem Dokument selbst gerade unterwegs ist (ohne Antworten); null = nichts. */
    public static function laufend(int $dokument): ?array {
        $s = Speicher::pdo()->prepare("SELECT * FROM uebergaben WHERE dokument = ? AND art != 'antwort' ORDER BY art = 'arzt', zeit LIMIT 1");
        $s->execute([$dokument]);
        return $s->fetch() ?: null;
    }

    /** Was danach mit dem Dokument geschieht, ändern (z. B. beim Vorlegen losgeschickt, inzwischen „In die Akte“ gedrückt). */
    public static function danach(int $dokument, string $art, string $wer): void {
        Speicher::pdo()->prepare("UPDATE uebergaben SET art = ?, wer = ? WHERE dokument = ? AND art IN ('arzt','ablegen')")->execute([$art, mb_substr($wer, 0, 80), $dokument]);
    }

    /** Nummern der Dokumente, die noch unterwegs sind. @return list<int> */
    public static function nummern(): array { return array_map('intval', Speicher::pdo()->query("SELECT DISTINCT dokument FROM uebergaben WHERE art IN ('ablegen','aufgabe')")->fetchAll(\PDO::FETCH_COLUMN)); }

    /** SQL: Ist das Dokument gerade unterwegs? */
    public static function sql(): string { return "EXISTS (SELECT 1 FROM uebergaben u WHERE u.dokument = dokumente.id AND u.art IN ('ablegen','aufgabe'))"; }

    /** Rückmeldungen der Basis übernehmen (Seiten, Abfrage im Hintergrund und Dienst). Liefert [angekommen, wieder offen]. */
    public static function abgleichen(\PraxisherzModul $k, ?int $jetzt = null): array {
        $n = [0, 0];
        if (!self::an()) return $n;
        $jetzt ??= time();
        foreach (Speicher::pdo()->query('SELECT * FROM uebergaben ORDER BY zeit LIMIT 200')->fetchAll() as $u) {
            $q = \PraxisherzGdt::quittung($k, $u['kennung']);
            $pc = $u['pc'] !== '' ? 'Der PC „' . $u['pc'] . '“' : 'Der PC';
            if ($q['stand'] === 'ok') { if (self::fertig($k, $u, $jetzt)) $n[0]++; }
            elseif ($q['stand'] === 'fehler') { if (self::zurueck($k, $u, $pc . ' konnte die Datei für T2med nicht schreiben' . ($q['text'] !== '' ? ' (' . rtrim($q['text'], '.') . ')' : '') . '.', false)) $n[1]++; }
            elseif ($q['stand'] === 'liegt') {
                if ($jetzt - (int)$u['zeit'] > (self::FRIST[$u['art']] ?? self::FRIST_SONST) && \PraxisherzGdt::zurueckziehen($k, $u['kennung'])
                    && self::zurueck($k, $u, $pc . ' hat sich nicht gemeldet. In T2med ist nichts angekommen.', false)) $n[1]++;
            } elseif ($q['stand'] !== 'wartet') {
                if ($jetzt - max((int)$u['zeit'], $q['zeit']) > self::UNKLAR && self::zurueck($k, $u, '', true)) $n[1]++;
            }
            if ($q['stand'] !== $u['stand'] && in_array($q['stand'], ['wartet', 'unterwegs'], true)) {
                Speicher::pdo()->prepare('UPDATE uebergaben SET stand = ? WHERE kennung = ?')->execute([$q['stand'], $u['kennung']]);
                if ($q['stand'] === 'wartet') Dokumente::setzen((int)$u['dokument'], ['geaendert' => $jetzt]);
            }
        }
        return $n;
    }

    /** Seite und Dienst können dieselbe Quittung lesen: Nur wer die Zeile löscht, macht weiter. */
    private static function nehmen(\PraxisherzModul $k, array $u): bool {
        $s = Speicher::pdo()->prepare('DELETE FROM uebergaben WHERE kennung = ?');
        $s->execute([$u['kennung']]);
        if ($s->rowCount() !== 1) return false;
        \PraxisherzGdt::quittungWeg($k, $u['kennung']);
        return true;
    }

    private static function fertig(\PraxisherzModul $k, array $u, int $jetzt): bool {
        if (!self::nehmen($k, $u)) return false;
        $id = (int)$u['dokument'];
        Dokumente::vermerken($id, '', ($u['art'] === 'antwort' ? 'Antwort' : 'Dokument') . ' am PC' . ($u['pc'] !== '' ? ' „' . $u['pc'] . '“' : '') . ' für T2med geschrieben');
        if ($u['art'] === 'antwort') {
            Faxen::akteSetzen((int)$u['fax'], ['akte_stand' => 'fertig', 'akte_fehler' => '']);
            Faxen::abschliessen((int)$u['fax']);
        } elseif (in_array($u['art'], ['ablegen', 'aufgabe'], true)) {
            // Geht noch ein zweiter Teil hinaus (Eintrag nach dem Dokument), zählt erst der letzte
            if (self::laufend($id) !== null) self::danach($id, $u['art'], $u['wer']); else Akte::angekommen($id, $u['wer'], $jetzt, $u['art'] === 'aufgabe');
        } else Dokumente::setzen($id, ['fehler' => '']);
        return true;
    }

    /** Nicht (sicher) angekommen: Teile wieder offen, Grund ans Dokument, Dokument zurück in den Posteingang. $unklar: erst in T2med nachsehen lassen. */
    private static function zurueck(\PraxisherzModul $k, array $u, string $grund, bool $unklar): bool {
        if (!self::nehmen($k, $u)) return false;
        $id = (int)$u['dokument'];
        $teile = array_values(array_intersect(explode(',', $u['teile']), ['dok_ok', 'eintrag_ok', 'akte_dok', 'akte_ein']));
        $offen = array_fill_keys($teile, 0);
        if ($u['art'] === 'antwort') Faxen::akteSetzen((int)$u['fax'], $offen + ['akte_stand' => 'hand', 'akte_fehler' => $unklar ? Akte::UNKLAR : $grund]);
        else Dokumente::setzen($id, $offen + ['abgelegt' => 0, 'abgelegt_von' => '', 'fehler' => $unklar ? Akte::DOK_UNKLAR : $grund,
            'akte_unklar' => $unklar ? (count($teile) > 1 ? 'alles' : ($teile[0] ?? 'dok_ok')) . '|' . (int)$u['zeit'] . '|0' : '']);
        if ((Dokumente::eins($id)['status'] ?? '') === 'erledigt') Dokumente::oeffnen($id, '');
        Dokumente::vermerken($id, '', $unklar ? 'Keine Rückmeldung vom PC: bitte in T2med nachsehen' : 'Nicht in T2med angekommen: ' . $grund);
        return true;
    }

    /** Liegengebliebene Quittungen (Dokument inzwischen gelöscht) nach acht Tagen löschen. */
    public static function aufraeumen(\PraxisherzModul $k, ?int $jetzt = null): void {
        $ordner = (string)($k->verbindung('t2med_zugang')['ordner'] ?? '');
        if ($ordner === '') return;
        foreach (@glob($ordner . '/quittung-*.json') ?: [] as $f) if ((int)@filemtime($f) < ($jetzt ?? time()) - 8 * 86400) @unlink($f);
    }

    /** Kasten am Dokument, solange es unterwegs ist. */
    public static function hinweis(array $d): string {
        $u = self::laufend((int)$d['id']);
        if ($u === null) return '';
        $pc = $u['pc'] !== '' ? 'PC „' . $u['pc'] . '“' : 'PC';
        return '<div class="dk-hin dk-unterwegs" role="status">' . Ansicht::ico('wartet') . '<span><strong>Geht gerade an T2med</strong> ' . dk_h($u['stand'] === 'wartet'
            ? 'T2med hat am ' . $pc . ' das vorige Dokument noch nicht übernommen. Danach geht es von selbst weiter.'
            : 'Sobald es am ' . $pc . ' geschrieben ist, gilt es als ' . ($u['art'] === 'ablegen' ? 'erledigt.' : 'abgelegt.')) . '</span></div>';
    }
}
