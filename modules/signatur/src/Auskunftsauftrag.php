<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * „Wer darf Auskunft bekommen?“ (Praxis → Verzeichnis der Basis) am Pad unterschreiben lassen:
 *  - Die Basis legt auskunft-<16 Hex>.json in den Ordner der Verbindung „arbeitsplatz“ (Format in docs/MODUL-SCHNITTSTELLE.md, „Auskunft am Pad“) und
 *    öffnet /signatur/?auskunft=<kennung>.
 *  - Die Signatur legt daraus einen Vorgang mit der ersten aktiven Vorlage der Art „auskunft“ an (quelle „auskunft“, Verweis = Kennung). Unterschrieben wird
 *    nur am Pad.
 *  - Nach der Unterschrift geht das PDF als Meldung ans Verzeichnis (nur mit der Kennung) und danach wie jedes andere Dokument in die Akte.
 */
final class Auskunftsauftrag {
    public const QUELLE = 'auskunft';
    /** Aufträge, die niemand geöffnet hat, verfallen nach dieser Zeit (Sekunden). */
    public const FRIST = 3600;
    private const NOCHMAL = 'Bitte im Verzeichnis beim Patienten erneut auf „Am Pad unterschreiben lassen“ klicken.';
    /** So steht der Umfang im Dokument (Kennungen wie im Verzeichnis der Basis). */
    private const UMFANG = ['alles' => 'alles, auch Befunde, Diagnosen und Behandlung', 'termine' => 'nur Termine und Rezepte, keine Befunde oder Diagnosen'];

    /** Vorlage: erste aktive der Art „auskunft“ (0 = keine). */
    public static function vorlage(): int {
        foreach (Seite::vorlagen(true) as $v) if ($v['art'] === 'auskunft') return (int)$v['id'];
        return 0;
    }

    private static function ordner(\PraxisherzModul $k): string { return (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); }

    private static function tag(mixed $iso): string { return is_string($iso) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m) ? "$m[3].$m[2].$m[1]" : ''; }

    /**
     * Auftrag einlösen: Vorgang anlegen und gleich ans Pad dieses Arbeitsplatzes geben; gibt es mehrere Pads und keines gehört hierher, wartet er auf die Wahl.
     * @return array{int,string} Vorgang und Meldung für die Seite
     */
    public static function einloesen(\PraxisherzModul $k, string $kennung, ?int $jetzt = null): array {
        $jetzt ??= time();
        if (!preg_match('/^[0-9a-f]{16}$/D', $kennung)) throw new \InvalidArgumentException('Ungültiger Auftrag aus dem Verzeichnis.');
        $datei = self::ordner($k) . '/auskunft-' . $kennung . '.json';
        // Seite neu geladen (von Hand oder von selbst nach der Unterschrift): Der Vorgang ist schon da, das ist kein Fehler.
        $da = Seite::pdo()->prepare('SELECT id FROM vorgaenge WHERE quelle = ? AND quelle_ref = ? ORDER BY id DESC');
        $da->execute([self::QUELLE, $kennung]);
        if (($id = $da->fetchColumn()) !== false) return [(int)$id, ''];
        if (!@is_file($datei) || is_link($datei) || filesize($datei) > 8192) throw new \InvalidArgumentException('Diesen Auftrag gibt es nicht (mehr). ' . self::NOCHMAL);
        if (self::vorlage() === 0) throw new \InvalidArgumentException('Es gibt keine eingeschaltete Vorlage der Art „' . Seite::ARTEN['auskunft'] . '“. Bitte im Editor eine anlegen oder einschalten.');
        $d = json_decode((string)file_get_contents($datei), true);
        @unlink($datei);
        $p = is_array($d['patient'] ?? null) ? $d['patient'] : [];
        $a = is_array($d['person'] ?? null) ? $d['person'] : [];
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['kennung'] ?? '') !== $kennung || !is_int($d['zeit'] ?? null)) throw new \InvalidArgumentException('Der Auftrag aus dem Verzeichnis ist unlesbar. ' . self::NOCHMAL);
        if ($d['zeit'] < $jetzt - self::FRIST) throw new \InvalidArgumentException('Der Auftrag ist abgelaufen. ' . self::NOCHMAL);
        $txt = static fn(array $q, string $f, int $max = 80): string => is_string($q[$f] ?? null) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $q[$f])), 0, $max) : '';
        [$vor, $nach, $nummer] = [$txt($p, 'vorname'), $txt($p, 'nachname'), $txt($p, 'nummer', 12)];
        $umfang = self::UMFANG[$txt($a, 'umfang')] ?? '';
        if ($nach === '' || $txt($a, 'name') === '' || $umfang === '') throw new \InvalidArgumentException('Im Auftrag fehlen Angaben. ' . self::NOCHMAL);
        $bis = self::tag($a['bis'] ?? null);
        $pads = Seite::padWahl(['art' => 'auskunft', 'pad_id' => 0], (string)($k->arbeitsplatz()['name'] ?? ''));
        $id = Seite::vorgangAnlegen(['vorlage_id' => self::vorlage(), 'patient' => mb_substr(trim($vor . ' ' . $nach), 0, 80), 'vorname' => $vor, 'nachname' => $nach, 'nummer' => ctype_digit($nummer) ? $nummer : '',
            'geburtsdatum' => self::tag($p['geburtsdatum'] ?? null), 'pad_id' => (int)($pads[0]['id'] ?? 0),
            'auskunft' => ['auskunftsperson' => $txt($a, 'name'), 'verhaeltnis' => $txt($a, 'verhaeltnis'), 'umfang' => $umfang,
                'gueltig' => trim('ab ' . (self::tag($a['ab'] ?? null) ?: date('d.m.Y', $jetzt)) . ($bis !== '' ? ' bis ' . $bis : ', bis zum Widerruf'))]], $k->benutzer(), $k->praxis(), '', $jetzt);
        // Läuft für denselben Patienten gerade ein Aufruf aus T2med, geht das PDF darüber in die Akte; sonst mit der Patientennummer.
        $zugang = Daten::zugang(['nummer' => $nummer, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $txt($p, 'geburtsdatum', 10)], $jetzt);
        Seite::pdo()->prepare('UPDATE vorgaenge SET quelle = ?, quelle_ref = ?, kontext = ?, kontext_bis = ? WHERE id = ?')->execute([self::QUELLE, $kennung, $zugang['kontext'] ?? '', $zugang['bis'] ?? 0, $id]);
        if (count($pads) > 1) {
            Seite::pdo()->prepare('UPDATE vorgaenge SET pad_id = 0 WHERE id = ?')->execute([$id]);
            return [$id, 'Vorgang angelegt. Bitte in der Liste auf „Ans Pad schicken“ klicken und das Pad wählen.'];
        }
        return [$id, Seite::gleichAnsPad($id) . ' Nach der Unterschrift steht das PDF von selbst im Verzeichnis.'];
    }

    /** Unterschriebenes PDF ans Verzeichnis melden: nur Kennung und Datei – zu wem es gehört, weiß die Basis. */
    public static function abgeben(array $v, string $pdf): bool {
        return preg_match('/^[0-9a-f]{16}$/D', (string)$v['quelle_ref']) === 1 && \PraxisherzPatienten::melden(['auskunft' => ['kennung' => (string)$v['quelle_ref']]], $pdf);
    }

    /** Liegengebliebene Aufträge (nie geöffnet) entfernen. */
    public static function aufraeumen(\PraxisherzModul $k, ?int $jetzt = null): void {
        $ordner = self::ordner($k);
        if ($ordner === '') return;
        foreach (@glob($ordner . '/auskunft-*.json*') ?: [] as $f) if ((int)@filemtime($f) < ($jetzt ?? time()) - self::FRIST) @unlink($f);
    }
}
