<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Verträge mit Unterschrift (docs/MODUL-SCHNITTSTELLE.md, „Leistungen und Verträge“): Am Baustein Unterschrift lassen sich Leistungen aus der Liste der
 * Kasse und der Betrag wählen (leistungen = [{id, name, code}], betrag = Cent, gilt = Monate, wenn der Vertrag für alle
 * Behandlungen eines Zeitraums ab der Unterschrift gilt). Der Patient sieht alles über dem Unterschriftenfeld. Nach dem Ausfüllen
 * erfährt die Kasse, welcher Patient wann für welche Leistung unterschrieben hat – keine Antworten, und erst, wenn das Geburtsdatum stimmt oder die Praxis
 * den Bogen freigegeben hat.
 */
final class Vertrag {
    private const MAX = 20;
    /** Zeiträume in Monaten, für die ein Vertrag alle Behandlungen abdecken kann (gleich in Kasse und Signatur); ohne gilt er für eine Behandlung. */
    public const MONATE = [1, 3, 6, 12, 24];
    /** Satz zum Zeitraum je Sprache: # = Zeitraum; monat = Form je Zahl (0 = alle übrigen, # = Zahl); betrag = Zusatz, wenn ein Betrag dabeisteht. */
    public const ZEITRAUM = [
        'de' => ['satz' => 'Diese Vereinbarung gilt für alle Behandlungen bis # nach der Unterschrift', 'monat' => [1 => '1 Monat', 0 => '# Monate'], 'betrag' => '; der Betrag gilt je Behandlung'],
        'en' => ['satz' => 'This agreement applies to all treatments up to # after signing', 'monat' => [1 => '1 month', 0 => '# months'], 'betrag' => '; the amount applies to each treatment'],
        'tr' => ['satz' => 'Bu anlaşma, imzadan sonraki # içindeki tüm tedaviler için geçerlidir', 'monat' => [0 => '# ay'], 'betrag' => '; tutar her tedavi için ayrı ayrı geçerlidir'],
        'ar' => ['satz' => 'تسري هذه الاتفاقية على جميع العلاجات خلال # بعد التوقيع', 'monat' => [1 => 'شهر واحد', 3 => '3 أشهر', 6 => '6 أشهر', 0 => '# شهرًا'], 'betrag' => '؛ ويسري المبلغ على كل علاج على حدة'],
        'ru' => ['satz' => 'Это соглашение действует для всех процедур в течение # после подписания', 'monat' => [1 => '1 месяца', 0 => '# месяцев'], 'betrag' => '; сумма указана за каждую процедуру'],
        'uk' => ['satz' => 'Ця угода діє для всіх процедур протягом # після підписання', 'monat' => [1 => '1 місяця', 0 => '# місяців'], 'betrag' => '; сума вказана за кожну процедуру'],
        'pl' => ['satz' => 'Niniejsza umowa obowiązuje dla wszystkich zabiegów w ciągu # od podpisania', 'monat' => [1 => '1 miesiąca', 0 => '# miesięcy'], 'betrag' => '; kwota dotyczy każdego zabiegu osobno'],
        'ro' => ['satz' => 'Acest acord este valabil pentru toate tratamentele timp de # de la semnare', 'monat' => [1 => '1 lună', 24 => '24 de luni', 0 => '# luni'], 'betrag' => '; suma este valabilă pentru fiecare tratament'],
        'fr' => ['satz' => 'Cet accord est valable pour tous les traitements pendant # après la signature', 'monat' => [0 => '# mois'], 'betrag' => '; le montant s’applique à chaque traitement'],
        'it' => ['satz' => 'Il presente accordo vale per tutti i trattamenti entro # dalla firma', 'monat' => [1 => '1 mese', 0 => '# mesi'], 'betrag' => '; l’importo vale per ogni trattamento'],
        'es' => ['satz' => 'Este acuerdo es válido para todos los tratamientos hasta # después de la firma', 'monat' => [1 => '1 mes', 0 => '# meses'], 'betrag' => '; el importe se aplica a cada tratamiento'],
    ];

    /** Leistungsliste der Kasse; leer, wenn die Kasse fehlt oder noch keine Liste geschrieben hat. @return list<array{id:string, name:string, code:string}> */
    public static function liste(): array {
        $datei = Rechnungsversand::$austausch . '/leistungen.json';
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 2000000) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || !is_array($d['leistungen'] ?? null)) return [];
        return array_values(array_filter(array_map([self::class, 'eine'], $d['leistungen'])));
    }

    private static function eine(mixed $l): ?array {
        if (!is_array($l) || !is_string($l['id'] ?? null) || preg_match('/^[a-f0-9]{32}$/D', $l['id']) !== 1) return null;
        $text = static fn(mixed $w, int $max): string => is_string($w) && mb_check_encoding($w, 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', $w)), 0, $max) : '';
        $name = $text($l['name'] ?? '', 160);
        return $name === '' ? null : ['id' => $l['id'], 'name' => $name, 'code' => $text($l['code'] ?? '', 20)];
    }

    /** Angaben am Baustein prüfen: ['leistungen' => …, 'betrag' => …, 'gilt' => …], leer ohne Leistung. Eine fremde Kennung (Einfuhr) wird über Name und Ziffer aufgelöst. */
    public static function pruefen(array $b, string $nr): array {
        $roh = is_array($b['leistungen'] ?? null) ? array_values($b['leistungen']) : [];
        if (count($roh) > self::MAX) throw new \InvalidArgumentException($nr . ': höchstens ' . self::MAX . ' Leistungen.');
        $liste = $roh ? self::liste() : [];
        $kurz = static fn(array $l): string => mb_strtolower($l['name'] . '|' . $l['code']);
        $aus = [];
        foreach ($roh as $l) {
            $l = self::eine($l) ?? throw new \InvalidArgumentException($nr . ': Die Auswahl der Leistungen ist ungültig.');
            if (!in_array($l['id'], array_column($liste, 'id'), true)) foreach ($liste as $k) if ($kurz($k) === $kurz($l)) { $l = $k; break; }
            $aus[$l['id']] = $l;
        }
        if (!$aus) return [];
        $betrag = $b['betrag'] ?? 0;
        if (!is_int($betrag) || $betrag < 0 || $betrag > 99999999) throw new \InvalidArgumentException($nr . ': Der Betrag muss eine Zahl sein, z. B. 45,00.');
        $gilt = $b['gilt'] ?? 0;
        if ($gilt !== 0 && !in_array($gilt, self::MONATE, true)) throw new \InvalidArgumentException($nr . ': Der Vertrag kann für eine Behandlung oder für ' . implode(', ', self::MONATE) . ' Monate gelten.');
        return ['leistungen' => array_values($aus)] + ($betrag > 0 ? ['betrag' => $betrag] : []) + ($gilt > 0 ? ['gilt' => $gilt] : []);
    }

    /** „Reiseimpfung (GOÄ 5855), Attest – 45,00 €“ oder '' ohne Leistung. */
    public static function zeile(array $b): string {
        $l = is_array($b['leistungen'] ?? null) ? $b['leistungen'] : [];
        if (($b['typ'] ?? '') !== 'unterschrift' || !$l) return '';
        return implode(', ', array_map(static fn(array $x): string => $x['name'] . (($x['code'] ?? '') !== '' ? ' (GOÄ ' . $x['code'] . ')' : ''), $l))
            . ((int)($b['betrag'] ?? 0) > 0 ? ' – ' . number_format((int)$b['betrag'] / 100, 2, ',', '.') . ' €' : '');
    }

    /** Zeitraum des Vertrags in Monaten, 0 = eine Behandlung. */
    private static function gilt(array $b): int { return self::zeile($b) !== '' && in_array($b['gilt'] ?? 0, self::MONATE, true) ? $b['gilt'] : 0; }

    /** „Diese Vereinbarung gilt für alle Behandlungen bis 12 Monate nach der Unterschrift; der Betrag gilt je Behandlung“ oder '' (eine Behandlung). */
    public static function zeitraum(array $b, string $sprache = 'de'): string {
        if (($m = self::gilt($b)) === 0) return '';
        $w = self::ZEITRAUM[$sprache] ?? self::ZEITRAUM['de'];
        return str_replace('#', str_replace('#', (string)$m, $w['monat'][$m] ?? $w['monat'][0]), $w['satz']) . ((int)($b['betrag'] ?? 0) > 0 ? $w['betrag'] : '');
    }

    /** Letzter Tag des Zeitraums (TT.MM.JJJJ) nach der Unterschrift am $am; '' = eine Behandlung oder noch nicht unterschrieben. 31.01. + 1 Monat = letzter Tag im Februar. */
    public static function bis(array $b, int $am): string {
        if (($m = self::gilt($b)) === 0 || $am <= 0) return '';
        $tag = (new \DateTimeImmutable('@' . $am))->setTimezone(new \DateTimeZone('Europe/Berlin'));     // Hintergrunddienste laufen in UTC, die Kasse rechnet in der Zeit der Praxis
        $ziel = $tag->modify('first day of this month')->modify('+' . $m . ' months');
        return str_pad((string)min((int)$tag->format('d'), (int)$ziel->format('t')), 2, '0', STR_PAD_LEFT) . $ziel->format('.m.Y');
    }

    /** Leistung, Betrag und Zeitraum für das PDF; '' ohne Leistung. */
    public static function fuerPdf(array $b, int $am): string {
        if (($zeile = self::zeile($b)) === '') return '';
        $satz = self::zeitraum($b);
        return 'Leistung: ' . $zeile . ($satz !== '' ? "\n" . $satz . '.' . (($bis = self::bis($b, $am)) !== '' ? ' Letzter Tag: ' . $bis . '.' : '') : '');
    }

    /** Bogen für den Patienten: Leistung, Betrag und Zeitraum stehen als Erstes unter der Überschrift des Unterschriftenfelds, in jeder Sprache. */
    public static function einsetzen(array $bogen): array {
        foreach ($bogen['bausteine'] as $i => $b) {
            if (($zeile = self::zeile($b)) === '') continue;
            $zeitraum = static fn(string $sprache): string => ($satz = self::zeitraum($b, $sprache)) !== '' ? '. ' . $satz : '';
            $vor = static fn(string $anfang, string $hilfe): string => str_starts_with($hilfe, $anfang) ? $hilfe : $anfang . ($hilfe !== '' ? '. ' . $hilfe : '');
            $bogen['bausteine'][$i]['hilfe'] = $vor('Leistung: ' . $zeile . $zeitraum('de'), (string)($b['hilfe'] ?? ''));
            foreach (array_keys($bogen['sprachen'] ?? []) as $s)
                $bogen['sprachen'][$s]['bausteine'][$b['id']]['hilfe'] = $vor($zeile . $zeitraum((string)$s), (string)($bogen['sprachen'][$s]['bausteine'][$b['id']]['hilfe'] ?? ''));
        }
        return $bogen;
    }

    /** Unterschriebene Verträge eines ausgefüllten Bogens. „Nein“ auf die Frage direkt vor der Unterschrift ist kein Vertrag. @return list<array> Bausteine */
    public static function unterschrieben(array $e, array $inhalt): array {
        $antworten = is_array($inhalt['antworten'] ?? null) ? $inhalt['antworten'] : [];
        $aus = [];
        $davor = null;
        foreach (is_array($e['bogen']['bausteine'] ?? null) ? $e['bogen']['bausteine'] : [] as $b) {
            $w = $antworten[$b['id']] ?? null;
            if (self::zeile($b) !== '' && is_string($w) && Boegen::png($w) !== null && !($davor && self::nein($davor, $antworten[$davor['id']] ?? null))) $aus[] = $b;
            if (!in_array($b['typ'], ['info', 'ergebnis'], true) && !(isset($b['wenn']) && $w === null)) $davor = $b;
        }
        return $aus;
    }

    private static function nein(array $b, mixed $w): bool {
        if ($b['typ'] === 'janein') return $w === 'nein';
        return $b['typ'] === 'auswahl' && is_int($w) && preg_match('/^\s*(nein\b|ich lehne|ich möchte .*nicht|ich will .*nicht)/iu', (string)($b['optionen'][$w]['text'] ?? '')) === 1;
    }

    /** An die Kasse melden (gleiche Stellen wie Rechnungsversand::melden). false: nichts zu melden oder Kasse nicht da. */
    public static function melden(array $e, array $inhalt): bool {
        $geb = (string)($e['geburtsdatum'] ?? '');
        $am = (int)($e['ausgefuellt'] ?? 0);
        if ((int)($e['geb_ok'] ?? 0) !== 1 || $am <= 0 || (string)($e['name'] ?? '') === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) || !@is_dir(Rechnungsversand::$austausch)) return false;
        $ok = false;
        foreach (self::unterschrieben($e, $inhalt) as $b) $ok = self::schreiben($e, $b, ['name' => (string)$e['name'], 'geburtsdatum' => $geb, 'nummer' => ltrim((string)($e['nummer'] ?? ''), '0'),
            'am' => $am, 'titel' => (string)$e['titel'], 'betrag' => (int)($b['betrag'] ?? 0) ?: null, 'leistungen' => $b['leistungen']] + (self::gilt($b) > 0 ? ['monate' => $b['gilt']] : [])) || $ok;
        return $ok;
    }

    /** Bogen von Hand gelöscht, bevor er abgelegt war (z. B. falsch zugeordnet): Seine Verträge gelten auch an der Kasse nicht mehr. */
    public static function zuruecknehmen(array $e): void {
        if (!@is_dir(Rechnungsversand::$austausch)) return;
        foreach (is_array($e['bogen']['bausteine'] ?? null) ? $e['bogen']['bausteine'] : [] as $b) if (self::zeile($b) !== '') self::schreiben($e, $b, ['weg' => true]);
    }

    /** Eine Meldung mit fester Kennung (Bogen und Baustein); eine neue ersetzt die frühere. */
    private static function schreiben(array $e, array $b, array $inhalt): bool {
        $ordner = Rechnungsversand::$austausch . '/vertrag';
        if (!@is_dir($ordner) && !@mkdir($ordner, 0770) && !@is_dir($ordner)) return false;
        @chmod($ordner, 0770);
        $tmp = $ordner . '/.' . bin2hex(random_bytes(8)) . '.tmp';
        if (@file_put_contents($tmp, (string)json_encode(['format' => 1] + $inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);
        if (@rename($tmp, $ordner . '/' . substr(hash('sha256', 'fragebogen-vertrag-' . $e['id'] . '-' . $b['id']), 0, 16) . '.json')) return true;
        @unlink($tmp);
        return false;
    }

    /** Kurzer Satz für die Ansicht der Praxis, oder ''. */
    public static function text(array $e, array $inhalt): string {
        return implode('; ', array_map(static fn(array $b): string => self::zeile($b) . (empty($b['betrag']) ? ' (ohne Betrag)' : '')
            . (($bis = self::bis($b, (int)($e['ausgefuellt'] ?? 0))) !== '' ? ', gilt für alle Behandlungen bis ' . $bis : ''), self::unterschrieben($e, $inhalt)));
    }
}
