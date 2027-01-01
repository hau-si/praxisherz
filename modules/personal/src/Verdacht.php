<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Auffällige Bewerbungen von der Homepage (Stellen und Lehrpraxis): Internetadressen, Werbung, überwiegend fremde Schrift, unmögliche
 * Namen, wortgleiche Doppelte.
 * WordPress sieht nur Geheimtext, deshalb wird hier nach dem Entschlüsseln geprüft. Solche Bewerbungen zählen nicht als neu und werden nicht
 * bestätigt; „Ist echt“ übernimmt sie wie jede andere, sonst werden sie nach der Löschfrist gelöscht.
 */
final class Verdacht {
    public const GLEICH_LANG = 200;
    public const GLEICH_TAGE = 7;
    public const GRUENDE = ['link' => 'Internetadresse', 'werbung' => 'Werbung', 'schrift' => 'fremde Schrift', 'name' => 'ungewöhnlicher Name', 'doppelt' => 'wortgleich mit einer früheren'];
    /**
     * Internetadressen: dieselben drei Regeln wie im Formular der Homepage (Beispiele für beide: tests/links.json). LINK gilt in jeder Schreibweise:
     * http, www., IP-Adresse mit Pfad. ADRESSE: Endungen, die auch Wörter sind (me, to …), nur mit Schrägstrich dahinter; bekannte Endungen nur
     * klein (die wichtigsten auch ganz groß) und erst ab drei Zeichen vor dem Punkt, nie nach üblichen Abkürzungen – sonst träfe es „Mo.Mi.Fr.“, „J.Ch.“ oder
     * „7.Semester.Top“. GETRENNT: „example . com“, „example dot com“, „example punkt de“.
     */
    public const LINK = '~(?:h(?:tt|xx)ps?|ftp)\s*:\s*/|www\s*\.\s*[\p{L}\p{N}]|(?:^|[^\p{N}.])\p{N}{1,3}(?:\.\p{N}{1,3}){3}(?::\p{N}{1,5})?/~iu';
    public const ADRESSE = '~[\p{L}\p{N}-]\.(?:me|to|in|it|is|am|so|us|be|es|pro|name|gg|gl|page)/|[\p{L}\p{N}-]\.(?:(?:com|net|org)(?![\p{Ll}\p{N}])|(?:COM|NET|ORG|Com|Net|Org)(?![\p{L}\p{N}]))|(?:^|[^\p{L}\p{N}-])(?!(?:[Ee]vtl|[Gg]gf|[Bb]zw|[Uu]sw|[Ee]tc|[Ii]nkl|[Ee]xkl|[Bb]spw|[Mm]ax|[Mm]in|[Ss]og|[Tt]el|[Vv]gl|[Gg]eb|[Pp]rof|[Mm]ed|[Dd]ent|[Rr]er|[Nn]at)\.)[\p{L}\p{N}-]{3,}\.(?:(?:de|at|ch|eu|info|biz|io|ru|cn|xyz|top|shop|online|site|website|club|link|click|app|store|blog|icu|vip|cc|tv|co|ly|me|uk|fr|pl|nl|cz|dev|agency|live|digital|cloud|tech|space|fun|world|today|news|media|social|jobs|gmbh|berlin|bayern|hamburg|xn--[a-z0-9]{2,})(?![\p{Ll}\p{N}])|(?:DE|AT|CH|EU)(?![\p{L}\p{N}-]))~u';
    public const GETRENNT = '~(?:\s*\.\s+|\s+\.\s*|\s+(?:[Dd]ot|DOT|[Pp]unkt|PUNKT)\s+)(?=(?:com|net|org|eu|ch|de(?!\s+\p{Lu})|at(?!\s+\p{L}))(?![\p{L}\p{N}]))~u';
    /** Kurze Liste typischer Werbewörter (ganze Wörter; „Seo“ allein ist auch ein Nachname). */
    public const WERBUNG = ['seo für', 'seo optimierung', 'seo agentur', 'seo beratung', 'seo service', 'seo paket', 'seo texte', 'suchmaschinenoptimierung', 'backlink', 'backlinks', 'google ranking', 'casino', 'krypto', 'bitcoin', 'forex', 'viagra', 'cialis', 'kredit ohne schufa', 'follower kaufen', 'webdesign angebot', 'geld verdienen', 'sexkontakte', 'escort'];

    private static function pdo(): \PDO { return Speicher::pdo(); }
    public static function ordner(): string { return Speicher::$data . '/verdacht'; }

    public static function hatLink(string $t): bool {
        // unsichtbare Zeichen, Zeichen in voller Breite und Punkte anderer Schriften täuschen sonst über eine Adresse hinweg
        $t = strtr((string)preg_replace(['/[\p{Cf}\p{Mn}]/u', '/\s+/u'], ['', ' '], $t), ['。' => '.', '․' => '.', '｡' => '.']);
        $t = (string)preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', static fn(array $m): string => mb_chr(mb_ord($m[0], 'UTF-8') - 0xFEE0, 'UTF-8'), $t);
        $t = (string)preg_replace('/\s*[\[(]\s*(?:\.|dot|punkt)\s*[\])]\s*/iu', '.', $t);
        $t = (string)preg_replace(self::GETRENNT, '.', $t);
        return preg_match(self::LINK, $t) === 1 || preg_match(self::ADRESSE, $t) === 1;
    }

    /** Name mit Ziffern, Satz- oder Sonderzeichen oder sehr vielen Wörtern: Der Name steht in der Eingangsbestätigung und taugte sonst für Werbung. */
    public static function namePasst(string $n): bool {
        return $n === '' || (preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .,\'’`´()\/-]*$/Du', $n) === 1 && count(preg_split('/\s+/u', $n) ?: []) <= 5);
    }

    /** Rohe Angaben aus dem Austauschordner auf bekannte Felder mit fester Länge bringen. */
    public static function felder(array $d): array {
        $zeile = static fn(string $f, int $max): string => is_string($d[$f] ?? null) && mb_check_encoding($d[$f], 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x20\x7f]+/u', ' ', $d[$f])), 0, $max) : '';
        $text = static fn(string $f, int $max): string => is_string($d[$f] ?? null) && mb_check_encoding($d[$f], 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x09\x0b-\x1f\x7f]+/u', ' ', str_replace("\r", '', $d[$f]))), 0, $max) : '';
        $dateien = [];
        foreach (array_slice(is_array($d['dateien'] ?? null) ? array_values($d['dateien']) : [], 0, 3) as $i => $f) {
            $name = is_array($f) && is_string($f['name'] ?? null) && mb_check_encoding($f['name'], 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $f['name'])), 0, 100) : '';
            $dateien[] = $name !== '' ? $name : 'Unterlagen ' . ($i + 1);
        }
        return ['platz' => is_string($d['platz'] ?? null) && isset(Lehrpraxis::ARTEN[$d['platz']]) ? $d['platz'] : '', 'stelle' => is_int($d['stelle'] ?? null) ? $d['stelle'] : 0,
            'vorname' => $zeile('vorname', 60), 'nachname' => $zeile('nachname', 60), 'email' => $zeile('email', 254), 'telefon' => $zeile('telefon', 40), 'nachricht' => $text('nachricht', 4000),
            'uni' => $zeile('uni', 120), 'semester' => $zeile('semester', 40), 'adresse' => $text('adresse', Lehrpraxis::ADRESSE_MAX), 'ziele' => $text('ziele', Lehrpraxis::ZIELE_MAX),
            'fach' => $zeile('fach', Bewerbungen::ANGABEN['fach']), 'ab' => $zeile('ab', Bewerbungen::ANGABEN['ab']), 'umfang' => in_array($d['umfang'] ?? '', ['voll', 'teil'], true) ? $d['umfang'] : '',
            'monate' => is_int($d['monate'] ?? null) && $d['monate'] >= 0 && $d['monate'] <= Bewerbungen::MONATE_MAX ? $d['monate'] : null, 'zeitraum' => $zeile('zeitraum', 200), 'famulatur' => is_int($d['famulatur'] ?? null) && isset(Lehrpraxis::FAMULATUR[$d['famulatur']]) ? $d['famulatur'] : 0,
            'wochen' => array_values(array_filter(array_slice(is_array($d['wochen'] ?? null) ? $d['wochen'] : [], 0, Lehrpraxis::MAX_WAHL), static fn($w) => is_string($w) && strlen($w) === 10)), 'dateien' => $dateien];
    }

    /** Prüfwert für wortgleiche Doppelte: über den Text, bei sehr kurzem Text über alle Angaben (sonst träfe es jedes „Viele Grüße“). */
    public static function pruefwert(array $d): string {
        $t = mb_strtolower(trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $d['nachricht'] . ' ' . $d['ziele'])));
        return hash('sha256', mb_strlen($t) >= 40 ? $t : (string)json_encode([$t, $d['platz'], $d['stelle'], mb_strtolower($d['vorname'] . ' ' . $d['nachname'] . ' ' . $d['email']), $d['telefon'], $d['wochen'], $d['zeitraum']]));
    }

    /** @return list<string> Kennungen aus GRUENDE; [] = unauffällig */
    public static function gruende(array $d): array {
        $o = [];
        $namen = implode("\n", $d['dateien']);
        foreach (['vorname', 'nachname', 'telefon', 'uni', 'semester', 'adresse', 'zeitraum', 'nachricht', 'ziele', 'fach', 'ab'] as $f) if (self::hatLink($d[$f])) { $o[] = 'link'; break; }
        // Namen der PDFs stehen als Titel an der Bewerbung; im E-Mail-Feld ist eine Adresse erlaubt, eine ganze Internetadresse nicht
        if (!$o && (self::hatLink($namen) || preg_match(self::LINK, $d['email']))) $o[] = 'link';
        // ohne Anschrift: „Am Casino 3“ gibt es wirklich
        foreach ([$d['vorname'] . ' ' . $d['nachname'], $d['uni'], $d['semester'], $d['zeitraum'], $d['nachricht'], $d['ziele'], $d['fach'], $d['ab'], $namen] as $t) {
            $flach = ' ' . mb_strtolower(trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t))) . ' ';
            foreach (self::WERBUNG as $w) if (str_contains($flach, ' ' . $w . ' ')) { $o[] = 'werbung'; break 2; }
        }
        $text = $d['nachricht'] . "\n" . $d['ziele'] . "\n" . $d['zeitraum'];
        $alle = (int)preg_match_all('/\p{L}/u', $text);
        if ($alle >= 10 && $alle - (int)preg_match_all('/\p{Latin}/u', $text) > $alle / 2) $o[] = 'schrift';
        if (!self::namePasst($d['vorname']) || !self::namePasst($d['nachname'])) $o[] = 'name';
        if (self::doppelt($d)) $o[] = 'doppelt';
        return $o;
    }

    /**
     * Wortgleich mit einer früheren: bei derselben Person (Name oder E-Mail) immer. Übliche kurze Sätze schreiben auch verschiedene Menschen
     * gleich; dort erst ab GLEICH_LANG Zeichen oder beim dritten Mal innerhalb von GLEICH_TAGE.
     */
    private static function doppelt(array $d): bool {
        $st = self::pdo()->prepare("SELECT vorname, nachname, email, eingang AS zeit FROM bewerbungen WHERE pruef = :p UNION ALL SELECT vorname, nachname, email, zeit FROM lehr_personen WHERE pruef = :p
            UNION ALL SELECT json_extract(daten, '$.vorname'), json_extract(daten, '$.nachname'), json_extract(daten, '$.email'), zeit FROM verdacht WHERE pruef = :p");
        $st->execute(['p' => self::pruefwert($d)]);
        $klein = static fn(array $x): array => [mb_strtolower(trim($x['vorname'] . ' ' . $x['nachname'])), mb_strtolower((string)$x['email'])];
        [$name, $mail] = $klein($d);
        $lang = mb_strlen(trim($d['nachricht'] . ' ' . $d['ziele'])) >= self::GLEICH_LANG;
        $andere = 0;
        foreach ($st->fetchAll() as $z) {
            [$n, $m] = $klein($z);
            if ($lang || $n === $name || ($mail !== '' && $m === $mail)) return true;
            if (abs(Bewerbungen::jetzt() - (int)$z['zeit']) <= self::GLEICH_TAGE * 86400) $andere++;
        }
        return $andere >= 2;
    }

    /** @param list<array{name:string, inhalt:string}> $unterlagen */
    public static function ablegen(string $k, array $d, array $gruende, array $unterlagen): void {
        $namen = [];
        foreach ($unterlagen as $f) {
            if (!str_starts_with($f['inhalt'], '%PDF-')) continue;
            $dir = self::ordner();
            if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Ablage nicht anlegbar.');
            $pfad = $dir . '/' . $k . '-' . count($namen) . '.pdf';
            if (file_put_contents($pfad, $f['inhalt'], LOCK_EX) !== strlen($f['inhalt'])) throw new \RuntimeException('Datei nicht speicherbar.');
            @chmod($pfad, 0600);
            $namen[] = $f['name'];
        }
        self::pdo()->prepare('INSERT INTO verdacht (kennung, platz, daten, dateien, gruende, pruef, zeit) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$k, $d['platz'], json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            json_encode($namen, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), implode(',', $gruende), self::pruefwert($d), Bewerbungen::jetzt()]);
    }

    /** @param array{akte:bool, bewerbungen:bool} $r wer nur eines darf, sieht nur seinen Teil. @return list<array> neueste zuerst */
    public static function liste(array $r): array {
        $o = [];
        foreach (self::pdo()->query('SELECT * FROM verdacht ORDER BY zeit DESC, id DESC')->fetchAll() as $z) if ($r[$z['platz'] !== '' ? 'akte' : 'bewerbungen']) $o[] = self::form($z);
        return $o;
    }

    public static function eintrag(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM verdacht WHERE id = ?');
        $st->execute([$id]);
        $z = $st->fetch();
        return $z ? self::form($z) : null;
    }

    private static function form(array $z): array {
        return ['id' => (int)$z['id'], 'kennung' => (string)$z['kennung'], 'platz' => (string)$z['platz'], 'daten' => (array)json_decode((string)$z['daten'], true), 'dateien' => (array)json_decode((string)$z['dateien'], true),
            'gruende' => array_values(array_filter(explode(',', (string)$z['gruende']))), 'zeit' => (int)$z['zeit'], 'weg' => pe_modul()->fristen()->endet('verdacht', (int)$z['zeit'], null, Bewerbungen::jetzt())];
    }

    /** „Ist echt“: normaler Weg samt Eingangsbestätigung. */
    public static function echt(int $id, ?callable $senden, string $praxis): void {
        Bewerbungen::gesperrt(static fn() => self::echtOhneSperre($id, $senden, $praxis));
    }

    private static function echtOhneSperre(int $id, ?callable $senden, string $praxis): void {
        $v = self::eintrag($id) ?? throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        $unterlagen = [];
        foreach ($v['dateien'] as $i => $name) {
            $inhalt = @file_get_contents(self::ordner() . '/' . $v['kennung'] . '-' . $i . '.pdf');
            if (is_string($inhalt)) $unterlagen[] = ['name' => (string)$name, 'inhalt' => $inhalt];
        }
        Bewerbungen::uebernehmen($v['kennung'], $v['daten'], $unterlagen, $senden, $praxis);
        self::loeschen($id);
    }

    public static function loeschen(int $id): void {
        $v = self::eintrag($id);
        if (!$v) return;
        foreach (array_keys($v['dateien']) as $i) @unlink(self::ordner() . '/' . $v['kennung'] . '-' . $i . '.pdf');
        self::pdo()->prepare('DELETE FROM verdacht WHERE id = ?')->execute([$id]);
    }

    public static function aufraeumen(): void {
        $grenze = pe_modul()->fristen()->grenze('verdacht', null, Bewerbungen::jetzt());
        if ($grenze === null) return;
        $st = self::pdo()->prepare('SELECT id FROM verdacht WHERE zeit < ?');
        $st->execute([$grenze]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $id) self::loeschen((int)$id);
    }
}
