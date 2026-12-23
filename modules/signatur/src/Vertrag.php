<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Leistungen der Kasse und unterschriebene Verträge (docs/MODUL-SCHNITTSTELLE.md, „Leistungen und Verträge“): Der Editor bietet die Leistungsliste der Kasse
 * an (leistungen.json im Austauschordner, nur Bezeichnung, Ziffer und Kennung). Nach der Unterschrift erfährt die Kasse, welcher Patient wann für welche
 * Leistung unterschrieben hat – auch wenn der Vorgang nicht aus der Kasse kam. Antworten gehen nie mit.
 */
final class Vertrag {
    private const MAX = 40;

    /** Leistungsliste der Kasse; leer, wenn die Kasse fehlt oder noch keine Liste geschrieben hat. @return list<array{id:string, name:string, code:string}> */
    public static function liste(): array {
        $datei = Ablage::$austausch . '/leistungen.json';
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 2000000) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || !is_array($d['leistungen'] ?? null)) return [];
        return array_values(array_filter(array_map([self::class, 'eine'], $d['leistungen'])));
    }

    /** Eine Leistung prüfen; null = unbrauchbar. */
    private static function eine(mixed $l): ?array {
        if (!is_array($l) || !is_string($l['id'] ?? null) || preg_match('/^[a-f0-9]{32}$/D', $l['id']) !== 1 || !is_string($l['name'] ?? null)) return null;
        $text = static fn(mixed $w, int $max): string => is_string($w) && mb_check_encoding($w, 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', $w)), 0, $max) : '';
        $name = $text($l['name'], 160);
        return $name === '' ? null : ['id' => $l['id'], 'name' => $name, 'code' => $text($l['code'] ?? '', 20)];
    }

    /** Auswahl aus dem Editor (Liste oder JSON) prüfen, als JSON für die Vorlage ('' = keine). */
    public static function pruefen(mixed $wert): string {
        if (is_string($wert)) $wert = $wert === '' ? [] : json_decode($wert, true);
        if (!is_array($wert) || !array_is_list($wert)) throw new \InvalidArgumentException('Die Auswahl der Leistungen ist ungültig.');
        if (count($wert) > self::MAX) throw new \InvalidArgumentException('Höchstens ' . self::MAX . ' Leistungen je Vorlage.');
        $aus = [];
        foreach ($wert as $l) {
            $l = self::eine($l) ?? throw new \InvalidArgumentException('Die Auswahl der Leistungen ist ungültig.');
            $aus[$l['id']] = $l;
        }
        return $aus ? (string)json_encode(array_values($aus), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    }

    /** Leistungen aus einer Exportdatei: Kennungen gelten nur in der eigenen Kasse, sonst zählt der gleiche Name mit Ziffer. */
    public static function ausExport(mixed $wert): string {
        if (!is_array($wert)) return '';
        $liste = self::liste();
        $aus = [];
        foreach (array_slice(array_values($wert), 0, self::MAX) as $l) {
            if (($l = self::eine($l)) === null) continue;
            foreach ($liste as $k) if ($k['id'] === $l['id']) { $aus[$k['id']] = $k; continue 2; }
            foreach ($liste as $k) if (self::kurz($k) === self::kurz($l)) { $aus[$k['id']] = $k; continue 2; }
            $aus[$l['id']] = $l;
        }
        return self::pruefen(array_values($aus));
    }
    private static function kurz(array $l): string { return mb_strtolower($l['name'] . '|' . $l['code']); }

    /** In der Vorlage gewählte Leistungen der Kasse; eine Sprachfassung ohne eigene Wahl nimmt die ihres Originals. @return list<array{id:string, name:string, code:string}> */
    public static function gewaehlt(array $vorlage): array {
        $json = (string)($vorlage['kassenleistungen'] ?? '');
        if ($json === '' && (int)$vorlage['original'] > 0) $json = (string)(Seite::vorlage((int)$vorlage['original'])['kassenleistungen'] ?? '');
        $d = $json === '' ? [] : json_decode($json, true);
        return is_array($d) ? array_values(array_filter(array_map([self::class, 'eine'], $d))) : [];
    }

    /** Betrag im Vertrag (Cent) laut Vorlage; Sprachfassung wie das Original. */
    public static function preis(array $vorlage): int {
        return (int)($vorlage['preis'] ?? 0) ?: ((int)$vorlage['original'] > 0 ? (int)(Seite::vorlage((int)$vorlage['original'])['preis'] ?? 0) : 0);
    }

    /** „45“, „45,00“, „45,5“ → Cent; leer = 0. */
    public static function cent(mixed $wert): int {
        $w = trim(str_replace('€', '', is_int($wert) || is_float($wert) ? (string)$wert : (is_string($wert) ? $wert : '?')));
        if ($w === '') return 0;
        if (preg_match('/^(\d{1,6})(?:[.,](\d{1,2}))?$/D', $w, $m) !== 1) throw new \InvalidArgumentException('Der Betrag muss eine Zahl sein, z. B. 45,00.');
        return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    /**
     * Platzhalter {{leistung}}, {{leistungen}} und {{betrag}}, wenn der Vorgang nicht aus der Kasse kommt: aus der Vorlage.
     * @return array{leistung:string, leistungen:string, betrag:string}
     */
    public static function werte(array $vorlage): array {
        $l = self::gewaehlt($vorlage);
        $preis = self::preis($vorlage);
        $euro = $preis > 0 ? number_format($preis / 100, 2, ',', '.') : '';
        $zeilen = array_map(static fn(array $x): string => '– ' . ($x['code'] !== '' ? 'GOÄ ' . $x['code'] . ': ' : '') . $x['name'], $l);
        if ($zeilen && $euro !== '') { if (count($zeilen) === 1) $zeilen[0] .= ' – ' . $euro . ' €'; else $zeilen[] = '– Zusammen: ' . $euro . ' €'; }
        return ['leistung' => mb_substr(implode(', ', array_column($l, 'name')), 0, 120), 'leistungen' => implode("\n", $zeilen), 'betrag' => $euro];
    }

    /** Steht dieser Betrag im Text? „45,00“, „45.00“ oder „45 €“, nie als Teil einer größeren Zahl. */
    public static function betragImText(string $text, int $cent): bool {
        if ($cent <= 0) return false;
        $euro = intdiv($cent, 100); $rest = str_pad((string)($cent % 100), 2, '0', STR_PAD_LEFT);
        $ganz = '(?<![\d.,])(?:' . $euro . '|' . preg_quote(number_format($euro, 0, ',', '.'), '/') . ')';
        return preg_match('/' . $ganz . '[.,]' . $rest . '(?!\d)/u', $text) === 1 || ($rest === '00' && preg_match('/' . $ganz . '(?:,-|,–)?\s*(?:€|Euro\b|EUR\b)/u', $text) === 1);
    }

    /**
     * Was unterschreibt der Patient hier? Leistungen, für die das Dokument gilt, und der Betrag – nur wenn er im fertigen Text wirklich steht.
     * '' = kein Vertrag über Leistungen. $liste: Übergabe aus der Kasse (dann mit $deckt = Seite::deckt).
     */
    public static function festhalten(array $vorlage, array $liste, array $deckt, string $text): string {
        if ($liste) {
            $schluessel = static fn(array $z): string => ($z['id'] ?? '') . '|' . $z['code'] . '|' . $z['label'];
            $namen = array_map($schluessel, $deckt);
            $teile = array_values(array_filter($liste, static fn(array $z): bool => in_array($schluessel($z), $namen, true)));
            $leistungen = array_map(static fn(array $z): array => ['id' => (string)($z['id'] ?? ''), 'name' => $z['label'], 'code' => $z['code']], $teile);
            $summe = (int)array_sum(array_column($teile, 'cent'));
            $einzeln = $teile && !array_filter($teile, static fn(array $z): bool => !self::betragImText($text, $z['cent']));
            $betrag = $summe > 0 && ($einzeln || self::betragImText($text, (int)array_sum(array_column($liste, 'cent')))) ? $summe : null;
        } else {
            $leistungen = self::gewaehlt($vorlage);
            // Frühere Freitexte („5855, Reiseimpfung“) zählen, wenn die Kasse genau eine solche Leistung kennt
            $frei = array_filter(array_map('trim', explode(',', mb_strtolower((string)$vorlage['leistungen'] !== '' ? (string)$vorlage['leistungen'] : (string)((int)$vorlage['original'] > 0 ? Seite::vorlage((int)$vorlage['original'])['leistungen'] ?? '' : '')))));
            $kasse = $frei ? self::liste() : [];
            foreach ($frei as $f) {
                $treffer = array_values(array_filter($kasse, static fn(array $k): bool => mb_strtolower($k['name']) === $f || ($k['code'] !== '' && mb_strtolower($k['code']) === $f)));
                if (count($treffer) === 1 && !in_array($treffer[0]['id'], array_column($leistungen, 'id'), true)) $leistungen[] = $treffer[0];
            }
            $preis = self::preis($vorlage);
            $betrag = self::betragImText($text, $preis) ? $preis : null;
        }
        return $leistungen ? (string)json_encode(['leistungen' => $leistungen, 'betrag' => $betrag], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    }

    /**
     * Hat der Patient am Ende ausdrücklich abgelehnt? Dann ist das unterschriebene Dokument kein Vertrag: Die letzte Frage vor der Unterschrift ist mit
     * „Nein“ beantwortet, oder das letzte Ankreuzfeld „Ich stimme zu / willige ein / wünsche …“ ist leer geblieben. Bei einer Sprachfassung zählt der
     * Wortlaut des deutschen Originals (gleiche Bausteine, gleiche Reihenfolge der Antworten).
     */
    public static function abgelehnt(array $v): bool {
        $bloecke = json_decode((string)($v['bloecke'] ?? ''), true);
        $antworten = json_decode((string)($v['antworten'] ?? ''), true);
        $letzte = null;
        foreach (is_array($bloecke) ? $bloecke : [] as $b) if (is_array($b) && in_array($b['typ'] ?? '', ['ankreuz', 'einzel', 'mehrfach'], true)) $letzte = $b;
        if ($letzte === null) return false;
        $w = is_array($antworten) ? ($antworten[(string)($letzte['id'] ?? '')] ?? null) : null;
        if ((string)($v['sprache'] ?? 'de') !== 'de' && ($original = (int)(Seite::vorlage((int)$v['vorlage_id'])['original'] ?? 0)) > 0) {
            foreach (Seite::bloeckeVon(Seite::vorlage($original) ?? []) as $b) if (($b['id'] ?? '') === ($letzte['id'] ?? null) && ($b['typ'] ?? '') === $letzte['typ']) $letzte = $b;
        }
        if ($letzte['typ'] === 'einzel') return is_int($w) && preg_match('/^\s*((?:nein|no|non|nie|nu|hayır|нет|ні|όχι)\b|ich lehne|ich möchte .*nicht|ich will .*nicht)/iu', (string)($letzte['optionen'][$w] ?? '')) === 1;
        return $letzte['typ'] === 'ankreuz' && $w !== true && preg_match('/\b(stimme|willige|einverstanden|wünsche|beauftrage)\b/iu', (string)($letzte['text'] ?? '')) === 1;
    }

    /** Unterschriebenen Vertrag an die Kasse melden ($weg: zurücknehmen, z. B. nach „Abbrechen“). false = nichts zu melden oder Kasse nicht da. */
    public static function melden(array $v, bool $weg = false): bool {
        $vertrag = json_decode((string)($v['vertrag'] ?? ''), true);
        if (!is_array($vertrag) || empty($vertrag['leistungen']) || (int)$v['unterschrieben'] <= 0 || $v['quelle'] === 'personal' || !@is_dir(Ablage::$austausch)) return false;
        if (!$weg && self::abgelehnt($v)) return false;
        $geb = trim((string)$v['geburtsdatum']);
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D', $geb, $g)) $geb = "$g[3]-$g[2]-$g[1]";
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb)) $geb = '';
        $nummer = ltrim((string)($v['nummer'] ?? ''), '0');
        if ($nummer === '' && $geb === '') return false;                // ohne Nummer oder Geburtsdatum lässt sich der Patient nicht sicher zuordnen
        $neu = ['format' => 1] + ($weg ? ['weg' => true] : ['name' => (string)$v['patient'], 'geburtsdatum' => $geb, 'nummer' => $nummer, 'am' => (int)$v['unterschrieben'],
            'titel' => (string)$v['titel'], 'betrag' => is_int($vertrag['betrag'] ?? null) ? $vertrag['betrag'] : null, 'leistungen' => $vertrag['leistungen']]);
        $ordner = Ablage::$austausch . '/vertrag';
        if (!@is_dir($ordner) && !@mkdir($ordner, 0770) && !@is_dir($ordner)) return false;
        @chmod($ordner, 0770);
        // Feste Kennung je Vorgang: Eine neue Meldung ersetzt die frühere. Mit dem Zeitpunkt, weil Nummern gelöschter Vorgänge wieder vorkommen können.
        $datei = $ordner . '/' . substr(hash('sha256', 'signatur-vertrag-' . (int)$v['id'] . '-' . (int)$v['erstellt']), 0, 16) . '.json';
        $tmp = $ordner . '/.' . bin2hex(random_bytes(8)) . '.tmp';
        if (@file_put_contents($tmp, (string)json_encode($neu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) return false;
        @chmod($tmp, 0660);
        if (@rename($tmp, $datei)) return true;
        @unlink($tmp);
        return false;
    }
}
