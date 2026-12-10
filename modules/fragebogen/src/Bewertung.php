<?php
declare(strict_types=1);
namespace KienzleFragebogen;

/**
 * Anonyme Bewertung der Praxis: wenige Fragen mit vier Gesichtern (4 = sehr zufrieden … 1 = unzufrieden) und ein freies Textfeld.
 * Patienten erreichen sie über den Knopf am Tablet, über einen QR-Code (Aushang fürs Wartezimmer) oder einen Link:
 * <briefkasten>/b#<Abdruck>. Die Antworten werden im Browser mit dem Schlüssel der Praxis verschlüsselt (wie beim Fragebogen).
 * Anonym heißt hier: keine Kennung, kein Name, kein Anschluss; der Briefkasten merkt sich nur den Tag und liefert in zufälliger
 * Reihenfolge. Gespeichert werden Tag, Herkunft (Tablet oder Link), die Zahlenwerte und – verschlüsselt – der Freitext.
 */
final class Bewertung {
    /** Kennung in der Verschlüsselung (statt der Kennung einer Einladung); gleich wie im Briefkasten und in bewertung.js. */
    public const KENNUNG = 'bewertung-------------';
    public const FRAGEN_MAX = 12;
    public const TYPEN = ['gesichter' => 'Vier Gesichter', 'text' => 'Freier Text'];
    public const STUFEN = [4 => 'Sehr zufrieden', 3 => 'Zufrieden', 2 => 'Weniger zufrieden', 1 => 'Unzufrieden'];
    public const ZEITEN = ['30' => '30 Tage', '90' => '90 Tage', '365' => '12 Monate', 'alle' => 'Alles'];
    private const VORGABE = [
        ['id' => 'gesamt', 'typ' => 'gesichter', 'text' => 'Wie zufrieden sind Sie insgesamt mit unserer Praxis?'],
        ['id' => 'warten', 'typ' => 'gesichter', 'text' => 'Wie zufrieden waren Sie mit der Wartezeit?'],
        ['id' => 'team', 'typ' => 'gesichter', 'text' => 'Wie freundlich wurden Sie empfangen und betreut?'],
        ['id' => 'erklaert', 'typ' => 'gesichter', 'text' => 'Wie gut wurde Ihnen alles erklärt?'],
        ['id' => 'text', 'typ' => 'text', 'text' => 'Möchten Sie uns noch etwas sagen?'],
    ];

    // ---- Einstellungen und Fragen -------------------------------------------------------------------------------------------

    /** @return array{an:bool, einleitung:string, dank:string, fragen:list<array{id:string,typ:string,text:string}>} */
    public static function einstellungen(): array {
        $d = json_decode(Speicher::wert('bewertung'), true);
        $d = is_array($d) ? $d : [];
        $fragen = [];
        foreach (is_array($d['fragen'] ?? null) ? $d['fragen'] : self::VORGABE as $f) {
            if (is_array($f) && preg_match('/^[a-z0-9]{2,12}$/D', (string)($f['id'] ?? '')) && isset(self::TYPEN[$f['typ'] ?? '']) && trim((string)($f['text'] ?? '')) !== '') {
                $fragen[] = ['id' => (string)$f['id'], 'typ' => (string)$f['typ'], 'text' => (string)$f['text']];
            }
        }
        return ['an' => ($d['an'] ?? true) !== false, 'einleitung' => (string)($d['einleitung'] ?? 'Ihre Meinung hilft uns, besser zu werden. Die Bewertung ist anonym und dauert eine Minute.'),
            'dank' => (string)($d['dank'] ?? 'Ihre Bewertung hilft uns, besser zu werden.'), 'fragen' => $fragen];
    }

    private static function zeile(string $s, int $max, string $was): string {
        $s = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s));
        if (mb_strlen($s) > $max) throw new \InvalidArgumentException($was . ': höchstens ' . $max . ' Zeichen.');
        return $s;
    }

    /**
     * Fragen und Texte aus dem Formular speichern: f[<id>][text|pos|weg] für vorhandene Fragen (die Art bleibt, damit die bisherigen
     * Antworten vergleichbar bleiben), neu_text/neu_typ für eine weitere.
     */
    public static function speichern(array $p): void {
        $alt = self::einstellungen();
        $fragen = [];
        $eingabe = is_array($p['f'] ?? null) ? $p['f'] : [];
        foreach ($alt['fragen'] as $i => $f) {
            $e = is_array($eingabe[$f['id']] ?? null) ? $eingabe[$f['id']] : null;
            if ($e === null) { $fragen[] = [$i * 10 + 10, $f]; continue; }
            if (($e['weg'] ?? '') === '1') continue;
            $text = self::zeile((string)($e['text'] ?? ''), 200, 'Frage');
            if ($text === '') throw new \InvalidArgumentException('Eine Frage ist leer. Zum Entfernen bitte „entfernen“ anhaken.');
            $fragen[] = [is_numeric($e['pos'] ?? null) ? (int)$e['pos'] : $i * 10 + 10, ['id' => $f['id'], 'typ' => $f['typ'], 'text' => $text]];
        }
        $neu = self::zeile((string)($p['neu_text'] ?? ''), 200, 'Neue Frage');
        if ($neu !== '') {
            $typ = isset(self::TYPEN[$p['neu_typ'] ?? '']) ? (string)$p['neu_typ'] : 'gesichter';
            $fragen[] = [PHP_INT_MAX, ['id' => 'f' . bin2hex(random_bytes(4)), 'typ' => $typ, 'text' => $neu]];
        }
        usort($fragen, static fn($a, $b) => $a[0] <=> $b[0]);
        $fragen = array_column($fragen, 1);
        if (!$fragen) throw new \InvalidArgumentException('Die Bewertung braucht mindestens eine Frage.');
        if (count($fragen) > self::FRAGEN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::FRAGEN_MAX . ' Fragen – kurze Bewertungen werden häufiger ausgefüllt.');
        Speicher::setzen('bewertung', (string)json_encode(['an' => ($p['an'] ?? '') === '1', 'einleitung' => self::zeile((string)($p['einleitung'] ?? ''), 400, 'Einleitung'),
            'dank' => self::zeile((string)($p['dank'] ?? ''), 400, 'Dank'), 'fragen' => $fragen], JSON_UNESCAPED_UNICODE));
    }

    // ---- Schlüssel, Link, Briefkasten ---------------------------------------------------------------------------------------

    /**
     * Öffentlicher Schlüssel der Bewertung (Base64): hybrid (X25519 + ML-KEM-768) wie die Einladungen, sonst P-256; beim ersten Aufruf erzeugt.
     * Ein P-256-Schlüssel wird ersetzt, sobald das Hybridverfahren geht (Wunsch des Nutzers: alte Aushänge brauchen nicht weiter zu gehen);
     * der alte geheime Teil bleibt als bw_geheim_alt für Bewertungen, die schon im Briefkasten liegen.
     */
    public static function schluessel(\KienzleModul $k): string {
        $s = Speicher::wert('bw_schluessel');
        $hybrid = Einladungen::verfahren(self::BK_HYBRID)['hybrid'];
        if ($s !== '' && Speicher::wert('bw_geheim') !== '' && (strlen((string)base64_decode($s, true)) === 1220 || !$hybrid)) return $s;
        [$oeffentlich, $geheim] = Einladungen::schluesselPaar(self::BK_HYBRID);
        if ($s !== '' && strlen((string)base64_decode($oeffentlich, true)) !== 1220) return $s;      // ML-KEM ging gerade doch nicht: alter bleibt
        if ($s !== '') {
            Speicher::setzen('bw_geheim_alt', Speicher::wert('bw_geheim'));
            // Hinweis „Aushang neu drucken“ nur, wenn der alte Schlüssel schon länger galt (bei einer frischen Einrichtung entsteht der erste
            // Schlüssel vor dem ersten Abgleich mit P-256 und wird gleich danach ersetzt; gedruckt war da noch nichts).
            $seit = (int)Speicher::wert('bw_seit');
            if ($seit === 0 || time() - $seit > 86400) Speicher::setzen('bw_umgestellt', (string)time());
        }
        Speicher::setzen('bw_geheim', $k->verschluesseln($geheim, 'bewertung'));
        Speicher::setzen('bw_schluessel', $oeffentlich);
        Speicher::setzen('bw_seit', (string)time());
        return $oeffentlich;
    }

    /** Ab dieser Version nimmt der Briefkasten hybrid verschlüsselte Bewertungen an (Einladungen schon ab Einladungen::BK_HYBRID). */
    public const BK_HYBRID = '0.1.0-beta.12';

    /** Seit der Umstellung auf das Hybridverfahren (Unix-Zeit), 0 = nie umgestellt: Aushang und QR-Codes neu drucken. */
    public static function umgestellt(): int { return (int)Speicher::wert('bw_umgestellt'); }

    /** Link für QR-Code und Aushang; '' ohne Briefkasten. */
    /** Woher eine Bewertung kam (steht verschlüsselt im Paket). Kürzel = Anhang am Link hinter dem Abdruck. */
    public const QUELLEN = ['tablet' => 'Tablet', 'aushang' => 'Aushang', 'homepage' => 'Homepage', 'link' => 'Link'];
    private const KUERZEL = ['aushang' => '.a', 'homepage' => '.h'];
    /** Austauschordner mit dem Modul Homepage (Knopf „Praxis bewerten“ auf der Internetseite). */
    public static string $austausch = '/var/spool/kienzle/austausch/fragebogen_homepage';

    public static function link(\KienzleModul $k, string $quelle = 'link'): string {
        return Postfach::eingerichtet() ? Postfach::adresse() . '/b#' . Einladungen::abdruck(self::schluessel($k)) . (self::KUERZEL[$quelle] ?? '') : '';
    }

    /**
     * Dem Modul Homepage den Link melden (bewertung.json im Austauschordner; nur Adresse und Schlüsselabdruck, keine Bewertungen).
     * Ohne Austauschordner (Homepage nicht installiert) geschieht nichts.
     */
    public static function melden(\KienzleModul $k): bool {
        if (!is_dir(self::$austausch)) return false;
        $e = self::einstellungen();
        $link = $e['an'] && $e['fragen'] ? self::link($k, 'homepage') : '';
        $neu = (string)json_encode(['format' => 1, 'an' => $link !== '', 'link' => $link], JSON_UNESCAPED_SLASHES);
        $datei = self::$austausch . '/bewertung.json';
        if (@file_get_contents($datei) === $neu) return true;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $neu) === false) return false;
        @chmod($tmp, 0660);
        return @rename($tmp, $datei);
    }

    /** Austauschordner mit dem Modul QM (Reiter „Patientenbefragung“). */
    public static string $austauschQm = '/var/spool/kienzle/austausch/fragebogen_qm';
    public const QM_QUARTALE = 8;

    /**
     * Zahlen für den Reiter „Patientenbefragung“ im QM: nur Summen (Anzahl, Durchschnitt, Verteilung) je Zeitraum und Quartal.
     * Nie einzelne Bewertungen, nie Anmerkungen – die bleiben verschlüsselt in diesem Modul.
     */
    public static function fuerQm(?int $jetzt = null): array {
        $jetzt ??= time();
        $e = self::einstellungen();
        $fragen = [];
        foreach ($e['fragen'] as $f) if ($f['typ'] === 'gesichter') $fragen[] = ['id' => $f['id'], 'text' => $f['text']];
        $je = static function (array $a): array {
            $o = [];
            foreach ($a['fragen'] as $f) $o[$f['id']] = ['n' => $f['n'], 'schnitt' => $f['schnitt'] === null ? null : round($f['schnitt'], 2), 'verteilung' => array_values($f['verteilung'])];
            return $o;
        };
        $rund = static fn(?float $x): ?float => $x === null ? null : round($x, 2);
        $zeit = [];
        foreach (array_keys(self::ZEITEN) as $z) {
            [$von, $bis, $vv, $vb] = self::zeitraum((string)$z, $jetzt);
            $a = self::auswertung($von, $bis);
            $zeit[(string)$z] = ['anzahl' => $a['anzahl'], 'schnitt' => $rund($a['schnitt']), 'vor' => $vv !== null ? $rund(self::auswertung($vv, $vb)['schnitt']) : null, 'texte' => $a['texte'],
                'quellen' => ['tablet' => $a['tablet'], 'aushang' => $a['aushang'], 'homepage' => $a['homepage'], 'link' => $a['link']], 'fragen' => $je($a)];
        }
        $quartale = [];
        $jahr = (int)date('Y', $jetzt);
        $q = intdiv((int)date('n', $jetzt) - 1, 3) + 1;
        for ($i = 0; $i < self::QM_QUARTALE; $i++) {
            $von = sprintf('%04d-%02d-01', $jahr, $q * 3 - 2);
            $a = self::auswertung($von, date('Y-m-t', (int)strtotime(sprintf('%04d-%02d-01', $jahr, $q * 3))));
            array_unshift($quartale, ['q' => $jahr . '-' . $q, 'anzahl' => $a['anzahl'], 'schnitt' => $rund($a['schnitt']),
                'fragen' => array_map(static fn($f) => ['n' => $f['n'], 'schnitt' => $f['schnitt']], $je($a))]);
            if (--$q < 1) { $q = 4; $jahr--; }
        }
        while (count($quartale) > 1 && $quartale[0]['anzahl'] === 0) array_shift($quartale);
        return ['format' => 1, 'an' => $e['an'] && $fragen !== [], 'stand' => date('Y-m-d', $jetzt), 'fragen' => $fragen, 'zeit' => $zeit, 'quartale' => $quartale];
    }

    /** befragung.json in den Austauschordner mit dem QM schreiben (nur bei Änderung). Ohne Ordner (QM nicht installiert) geschieht nichts. */
    public static function meldenQm(?int $jetzt = null): bool {
        if (!is_dir(self::$austauschQm)) return false;
        $neu = (string)json_encode(self::fuerQm($jetzt), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $datei = self::$austauschQm . '/befragung.json';
        if (@file_get_contents($datei) === $neu) return true;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $neu) === false) return false;
        @chmod($tmp, 0660);
        return @rename($tmp, $datei);
    }

    /** Für den Abgleich: Fragen und Schlüssel, oder null = Bewertung geschlossen. */
    public static function fuerBriefkasten(\KienzleModul $k, string $praxis): ?array {
        $e = self::einstellungen();
        if (!$e['an'] || !$e['fragen']) return null;
        return ['schluessel' => self::schluessel($k), 'inhalt' => ['praxis' => $praxis, 'einleitung' => $e['einleitung'], 'dank' => $e['dank'], 'fragen' => $e['fragen']]];
    }

    /**
     * Bewertungen aus dem Abgleich übernehmen. Jede Nummer des Briefkastens wird quittiert (auch Unlesbares, damit es dort nicht
     * liegen bleibt); schon quittierte, aber noch nicht gelöschte werden nicht doppelt gezählt.
     * @return array{quittung:list<int>, neu:int}
     */
    public static function uebernehmen(\KienzleModul $k, mixed $liste, array $schonQuittiert, ?int $jetzt = null): array {
        $jetzt ??= time();
        $o = ['quittung' => [], 'neu' => 0];
        if (!is_array($liste) || !$liste) return $o;
        try {
            $geheim = $k->entschluesseln(Speicher::wert('bw_geheim'), 'bewertung');
            $alt = Speicher::wert('bw_geheim_alt') !== '' ? $k->entschluesseln(Speicher::wert('bw_geheim_alt'), 'bewertung') : '';
        } catch (\Throwable) {
            return $o;                    // Schlüssel gerade nicht lesbar: liegen lassen
        }
        $fragen = array_column(self::einstellungen()['fragen'], null, 'id');
        $schon = array_flip($schonQuittiert);
        $pdo = Speicher::pdo();
        foreach ($liste as $b) {
            if (!is_array($b) || !is_int($b['id'] ?? null)) continue;
            $o['quittung'][] = $b['id'];
            if (isset($schon[$b['id']])) continue;
            $p = is_array($b['paket'] ?? null) ? $b['paket'] : [];
            try {
                // Fassung 1 nach der Umstellung: noch mit dem alten P-256-Schlüssel verschlüsselt.
                $d = Einladungen::entschluesseln($p, ($p['v'] ?? null) === 1 && $alt !== '' && str_starts_with($geheim, '{') ? $alt : $geheim, self::KENNUNG);
            } catch (\InvalidArgumentException) {
                continue;                 // unlesbar oder verändert: quittieren (verwerfen)
            } catch (\Throwable) {
                array_pop($o['quittung']);   // z. B. ML-KEM gerade nicht verfügbar: liegen lassen, später erneut
                continue;
            }
            $werte = [];
            $text = [];
            foreach (is_array($d['antworten'] ?? null) ? $d['antworten'] : [] as $id => $w) {
                $f = $fragen[$id] ?? null;
                if ($f === null) continue;
                if ($f['typ'] === 'gesichter' && is_int($w) && $w >= 1 && $w <= 4) $werte[$id] = $w;
                if ($f['typ'] === 'text' && is_string($w)) {
                    $w = mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B-\x1F\x7F]+/u', ' ', $w)), 0, 1000);
                    if ($w !== '') $text[$id] = $w;
                }
            }
            if (!$werte && !$text) continue;
            $tag = date('Y-m-d', max(0, min($jetzt, (int)($b['tag'] ?? $jetzt) + 43200)));
            $pdo->prepare('INSERT INTO bewertungen (tag, quelle, werte, text) VALUES (?, ?, ?, ?)')->execute([$tag, isset(self::QUELLEN[$d['quelle'] ?? '']) ? (string)$d['quelle'] : 'link',
                (string)json_encode($werte), $text ? $k->verschluesseln((string)json_encode($text, JSON_UNESCAPED_UNICODE), 'bewertung') : '']);
            $o['neu']++;
        }
        return $o;
    }

    // ---- Auswertung ---------------------------------------------------------------------------------------------------------

    /** @return array{0:?string, 1:string, 2:?string, 3:?string} von, bis, von und bis des gleich langen Zeitraums davor */
    public static function zeitraum(string $zeit, ?int $jetzt = null): array {
        $jetzt ??= time();
        $bis = date('Y-m-d', $jetzt);
        if (!ctype_digit($zeit)) return [null, $bis, null, null];
        $tage = (int)$zeit;
        return [date('Y-m-d', $jetzt - ($tage - 1) * 86400), $bis, date('Y-m-d', $jetzt - (2 * $tage - 1) * 86400), date('Y-m-d', $jetzt - $tage * 86400)];
    }

    private static function zeilen(?string $von, ?string $bis): array {
        $s = Speicher::pdo()->prepare('SELECT id, tag, quelle, werte, text FROM bewertungen WHERE tag >= ? AND tag <= ? ORDER BY tag, id');
        $s->execute([$von ?? '0000-00-00', $bis ?? '9999-99-99']);
        return $s->fetchAll();
    }

    /**
     * Zahlen eines Zeitraums für die heutigen Fragen.
     * @return array{anzahl:int, tablet:int, link:int, aushang:int, homepage:int, schnitt:?float, werte:int, texte:int, fragen:list<array{id:string,text:string,n:int,schnitt:?float,verteilung:array<int,int>}>}
     */
    public static function auswertung(?string $von, ?string $bis): array {
        $fragen = [];
        foreach (self::einstellungen()['fragen'] as $f) if ($f['typ'] === 'gesichter') $fragen[$f['id']] = ['id' => $f['id'], 'text' => $f['text'], 'n' => 0, 'summe' => 0, 'verteilung' => [4 => 0, 3 => 0, 2 => 0, 1 => 0]];
        $o = ['anzahl' => 0, 'tablet' => 0, 'link' => 0, 'aushang' => 0, 'homepage' => 0, 'schnitt' => null, 'werte' => 0, 'texte' => 0];
        $summe = 0;
        foreach (self::zeilen($von, $bis) as $z) {
            $o['anzahl']++;
            $o[isset(self::QUELLEN[$z['quelle']]) ? $z['quelle'] : 'link']++;
            if ($z['text'] !== '') $o['texte']++;
            foreach ((array)json_decode($z['werte'], true) as $id => $w) {
                if (!isset($fragen[$id]) || !is_int($w) || $w < 1 || $w > 4) continue;
                $fragen[$id]['n']++;
                $fragen[$id]['summe'] += $w;
                $fragen[$id]['verteilung'][$w]++;
                $o['werte']++;
                $summe += $w;
            }
        }
        $o['schnitt'] = $o['werte'] > 0 ? (float)($summe / $o['werte']) : null;
        $o['fragen'] = array_values(array_map(static fn($f) => ['id' => $f['id'], 'text' => $f['text'], 'n' => $f['n'], 'schnitt' => $f['n'] > 0 ? (float)($f['summe'] / $f['n']) : null, 'verteilung' => $f['verteilung']], $fragen));
        return $o;
    }

    /**
     * Verlauf: Durchschnitt aller Gesichter je Woche (bis 90 Tage) oder Monat. Leere Abschnitte bleiben stehen (schnitt null).
     * @return list<array{von:string, text:string, n:int, schnitt:?float}>
     */
    public static function verlauf(string $zeit, ?int $jetzt = null): array {
        $jetzt ??= time();
        [$von, $bis] = self::zeitraum($zeit, $jetzt);
        $wochen = ctype_digit($zeit) && (int)$zeit <= 90;
        $zeilen = self::zeilen($von, $bis);
        if ($von === null) $von = $zeilen ? max($zeilen[0]['tag'], date('Y-m-d', strtotime('-23 months', $jetzt))) : $bis;
        $fach = static function (string $tag) use ($wochen): string {
            $t = strtotime($tag . ' 12:00:00');
            return $wochen ? date('Y-m-d', $t - ((int)date('N', $t) - 1) * 86400) : substr($tag, 0, 7) . '-01';
        };
        $faecher = [];
        for ($t = strtotime($fach($von) . ' 12:00:00'), $ende = strtotime($bis . ' 12:00:00'); $t <= $ende; $t = $wochen ? $t + 7 * 86400 : strtotime('+1 month', $t)) {
            $k = date('Y-m-d', $t);
            $faecher[$k] = ['von' => $k, 'text' => $wochen ? date('d.m.', $t) : self::MONATE[(int)date('n', $t)] . ' ' . date('y', $t), 'n' => 0, 'summe' => 0, 'werte' => 0];
        }
        $gesichter = array_flip(array_column(array_filter(self::einstellungen()['fragen'], static fn($f) => $f['typ'] === 'gesichter'), 'id'));
        foreach ($zeilen as $z) {
            $k = $fach($z['tag']);
            if (!isset($faecher[$k])) continue;
            $faecher[$k]['n']++;
            foreach ((array)json_decode($z['werte'], true) as $id => $w) {
                if (isset($gesichter[$id]) && is_int($w) && $w >= 1 && $w <= 4) { $faecher[$k]['summe'] += $w; $faecher[$k]['werte']++; }
            }
        }
        return array_values(array_map(static fn($f) => ['von' => $f['von'], 'text' => $f['text'], 'n' => $f['n'], 'schnitt' => $f['werte'] > 0 ? (float)($f['summe'] / $f['werte']) : null], $faecher));
    }
    private const MONATE = [1 => 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
    public const MONATE_LANG = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    /**
     * Freitexte, Neueste zuerst. Statt des Tages nur der Monat (in kleinen Praxen ließe der Tag auf die Person schließen).
     * @return list<array{id:int, monat:string, texte:array<string,string>, wert:?int}>
     */
    public static function kommentare(\KienzleModul $k, ?string $von, ?string $bis, int $max = 200): array {
        $s = Speicher::pdo()->prepare('SELECT id, tag, werte, text FROM bewertungen WHERE text <> \'\' AND tag >= ? AND tag <= ? ORDER BY tag DESC, id DESC LIMIT ' . max(1, min(500, $max)));
        $s->execute([$von ?? '0000-00-00', $bis ?? '9999-99-99']);
        $erste = '';
        foreach (self::einstellungen()['fragen'] as $f) if ($f['typ'] === 'gesichter') { $erste = $f['id']; break; }
        $o = [];
        foreach ($s as $z) {
            try {
                $t = json_decode($k->entschluesseln($z['text'], 'bewertung'), true);
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($t) || !$t) continue;
            $w = ((array)json_decode($z['werte'], true))[$erste] ?? null;
            $o[] = ['id' => (int)$z['id'], 'monat' => self::MONATE_LANG[(int)substr($z['tag'], 5, 2)] . ' ' . substr($z['tag'], 0, 4), 'texte' => array_map('strval', $t), 'wert' => is_int($w) ? $w : null];
        }
        return $o;
    }

    public static function anzahl(): int { return (int)Speicher::pdo()->query('SELECT COUNT(*) FROM bewertungen')->fetchColumn(); }

    /** Einzelne Bewertung entfernen (z. B. beleidigender Text). */
    public static function loeschen(int $id): void { Speicher::pdo()->prepare('DELETE FROM bewertungen WHERE id = ?')->execute([$id]); }

    /** „3,4“ */
    public static function zahl(?float $schnitt): string { return $schnitt === null ? '–' : number_format($schnitt, 1, ',', ''); }

    /** Durchschnitt 1–4 als Anteil 0–100 („Zufriedenheit“). */
    public static function prozent(?float $schnitt): ?int { return $schnitt === null ? null : (int)round(($schnitt - 1) / 3 * 100); }
}
