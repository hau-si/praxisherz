<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Zusatzwerte am Termintag: was das Team am Wunsch ergänzt, der nächste Schritt (Vertrag, Blut, Zahlung) und der Austausch mit dem Modul Kasse (docs/MODUL-SCHNITTSTELLE.md, „Laborauftrag am Termin“).
 * Der Kalender schreibt den Wunsch, verschlüsselt für die Kasse; sie rechnet, lässt unterschreiben und kassiert. Zurück kommt nur der Stand zu einer Kennung. Beträge zählt der Kalender nie zusammen.
 */
final class Laborauftrag {
    public static string $austausch = '/var/spool/praxisherz/austausch/kalender_kasse';
    /** In der Kasse abgeschlossen: Bis zum Storno ändert hier niemand mehr etwas */
    public const BEZAHLT = ['bezahlt', 'rechnung'];
    /** Dazu die Karte, die gerade am Terminal läuft */
    public const GESPERRT = [...self::BEZAHLT, 'laeuft'];
    public const WERTE_MAX = 40;
    public const LABOR_MAX = 20;
    public const PREIS_MAX = 1000000;
    private const HEX32 = '/^[a-f0-9]{32}$/D';
    /** Terminstände, in denen ein Wunsch gilt */
    private const GILT = ['vorgemerkt', 'gebucht', 'da', 'fertig'];

    // ---- Liste der Kasse --------------------------------------------------------------------------------------------

    /** Pakete, Gründe und Werte des Basislabors aus der Kasse; null = Kasse fehlt oder ist älter. @return array{anlaesse:array<string,array>, pakete:array<string,array>, werte:array<string,array>, versicherungen:array<string,string>}|null */
    public static function liste(): ?array {
        $f = self::$austausch . '/labor.json';
        $d = !@is_file($f) || is_link($f) || @filesize($f) > 400000 ? null : json_decode((string)@file_get_contents($f), true);
        if (!is_array($d) || ($d['format'] ?? null) !== 1) return null;
        $text = static fn(mixed $x): string => is_string($x) ? $x : '';
        $o = ['anlaesse' => [], 'pakete' => [], 'werte' => [], 'versicherungen' => array_filter((array)($d['versicherungen'] ?? []), is_string(...))];
        foreach ((array)($d['anlaesse'] ?? []) as $a) if (is_array($a) && $text($a['id'] ?? null) !== '' && $text($a['name'] ?? null) !== '') $o['anlaesse'][$a['id']] = ['id' => $a['id'], 'name' => $a['name'], 'pakete' => array_filter((array)($a['pakete'] ?? []), is_string(...)), 'kasse' => $text($a['kasse'] ?? null)];
        foreach ((array)($d['pakete'] ?? []) as $p) if (is_array($p) && $text($p['id'] ?? null) !== '' && $text($p['name'] ?? null) !== '' && is_int($p['preis_cents'] ?? null)) $o['pakete'][$p['id']] = ['id' => $p['id'], 'name' => $p['name'], 'rechnung' => ($p['rechnung'] ?? '') === 'labor' ? 'labor' : 'praxis',
            'preis_cents' => $p['preis_cents'], 'alter_von' => (int)($p['alter_von'] ?? 0), 'alter_bis' => (int)($p['alter_bis'] ?? 0), 'geschlecht' => $text($p['geschlecht'] ?? null), 'gespraech' => ($p['gespraech'] ?? false) === true];
        foreach ((array)($d['werte'] ?? []) as $w) if (is_array($w) && $text($w['ziffer'] ?? null) !== '' && $text($w['name'] ?? null) !== '') $o['werte']['z' . $w['ziffer']] = ['ziffer' => $w['ziffer'], 'name' => $w['name'], 'preis_cents' => is_int($w['preis_cents'] ?? null) ? $w['preis_cents'] : null];
        return $o;
    }
    private static function schluessel(): string {
        $f = self::$austausch . '/schluessel';
        $s = @is_file($f) && !is_link($f) ? (string)base64_decode(trim((string)@file_get_contents($f, false, null, 0, 200)), true) : '';
        return strlen($s) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES ? $s : '';
    }
    /** Seite der Kasse zu diesem Auftrag; '' = Kasse fehlt, oder die Person darf dort nicht hin */
    public static function kasse(\PraxisherzModul $k, string $kennung): string { return $kennung === '' || self::schluessel() === '' || ($p = self::kassenpfad($k)) === '' ? '' : $p . '?labor=' . $kennung; }
    public static function kassenpfad(\PraxisherzModul $k): string { return (string)(array_search('kasse', (array)($k->menue()['ids'] ?? []), true) ?: ''); }

    // ---- Was das Team ergänzt ---------------------------------------------------------------------------------------

    /** Teil des Teams in laborwuensche.daten: Werte des Basislabors, freie Werte mit Rechnung vom Labor, Gespräch geführt; eigene = Pakete, die das Team dazugenommen hat. @return array{werte:list<string>, laborwerte:list<array{name:string,preis_cents:?int}>, gespraech:bool, eigene:list<string>} */
    public static function team(mixed $d): array {
        $d = is_array($d) ? $d : [];
        $l = [];
        foreach (array_slice((array)($d['laborwerte'] ?? []), 0, self::LABOR_MAX) as $x) if (is_array($x) && is_string($x['name'] ?? null) && $x['name'] !== '') $l[] = ['name' => mb_substr($x['name'], 0, 80), 'preis_cents' => is_int($x['preis_cents'] ?? null) && $x['preis_cents'] >= 0 ? $x['preis_cents'] : null];
        return ['werte' => array_values(array_slice(array_filter((array)($d['werte'] ?? []), static fn(mixed $z): bool => is_string($z) && preg_match('/^[0-9A-Za-z.]{1,12}$/D', $z) === 1), 0, self::WERTE_MAX)), 'laborwerte' => $l, 'gespraech' => ($d['gespraech'] ?? false) === true,
            'eigene' => array_values(array_filter((array)($d['eigene'] ?? []), is_string(...)))];
    }
    /** Ist etwas gewählt, das eine Unterschrift braucht? Ein „anderer Wert“ des Patienten ist nur ein Hinweis. */
    public static function zusatz(?array $w): int { return $w ? count($w['pakete']) + count($w['werte']) + count($w['laborwerte']) : 0; }
    /** Was der Patient selbst dazugeschrieben hat, solange das Team es nicht geklärt hat („Werte ändern“ gespeichert) */
    public static function ungeklaert(?array $w): string { return $w && $w['quelle'] === 'patient' ? $w['frei'] : ''; }
    /** Ohne Zusatzwerte: hat der Patient „Nein, danke“ gesagt, das Team es so festgelegt, oder hat ihn noch niemand gefragt? '' = es gibt welche */
    public static function keine(?array $w): string { return match (true) { !$w || !$w['geaendert'] => 'noch nicht gefragt', self::zusatz($w) > 0 || self::ungeklaert($w) !== '' => '', $w['quelle'] === 'patient' => 'Nein, danke', default => 'keine' }; }
    /** @return list<array{name:string, labor:bool}> Zusatzwerte mit Namen, zuerst die mit Rechnung der Praxis */
    public static function namen(array $w): array {
        $liste = $w['werte'] ? self::liste() : null;
        $o = array_map(static fn(array $p): array => ['name' => $p['name'], 'labor' => $p['rechnung'] === 'labor'], $w['pakete']);
        foreach ($w['werte'] as $z) $o[] = ['name' => $liste['werte']['z' . $z]['name'] ?? 'GOÄ ' . $z, 'labor' => false];
        foreach ($w['laborwerte'] as $l) $o[] = ['name' => $l['name'], 'labor' => true];
        usort($o, static fn(array $a, array $b): int => $a['labor'] <=> $b['labor']);
        return $o;
    }

    /** Zeile anlegen, wenn es noch keine gibt (Blut abgenommen oder abgehakt ohne Zusatzwerte). Zeit 0: Eine Antwort des Patienten zählt immer noch. */
    public static function anlegen(\PraxisherzModul $k, int $termin): void {
        Speicher::tun("INSERT OR IGNORE INTO laborwuensche(termin, kennung, daten, quelle, gesehen, geaendert) VALUES(CAST(? AS INTEGER), ?, ?, 'team', 0, 0)", [$termin, bin2hex(random_bytes(16)), Laborwunsch::packen($k, Laborwunsch::LEER)]);
    }

    // ---- Schritte am Termintag --------------------------------------------------------------------------------------

    /**
     * Wo steht die Blutabnahme? null = dieser Termin ist keine. naechster = '' | vertrag | blut | zahlung; kasse = Link zum Auftrag; gesperrt = in der Kasse abgeschlossen; ohne = bewusst ohne Zusatzwerte abgenommen; nachtragen = der Tag ist vorbei, das Blut noch nicht vermerkt.
     * @param array<string,mixed> $t Termine::eins()
     * @return array{w:?array, zusatz:int, vertrag:bool, zahlung:string, abgenommen:int, von:string, gilt:bool, heute:bool, naechster:string, kasse:string, gesperrt:bool, ohne:bool, nachtragen:bool}|null
     */
    public static function lage(\PraxisherzModul $k, array $t): ?array {
        $w = Laborwunsch::am($k, $t['id']);
        if (!$w && !Blutabnahme::ist((string)$t['terminart'])) return null;
        $z = self::zusatz($w); $v = $z > 0 && $w['vertrag'] !== ''; $ab = (int)($w['abgenommen'] ?? 0); $geld = (string)($w['zahlung'] ?? '');
        $gilt = in_array($t['stand'], self::GILT, true); $heute = $gilt && $t['tag'] === Zeit::heute();
        $kasse = $z ? self::kasse($k, $w['kennung']) : '';
        $ohne = $z > 0 && $ab > 0 && $w['ohne']; $nachtragen = $gilt && !$ab && $t['tag'] < Zeit::heute();
        $naechster = !$gilt || $ohne || $t['tag'] > Zeit::heute() ? '' : match (true) { $ab > 0 => $v && !in_array($geld, [...self::GESPERRT, 'keine'], true) ? 'zahlung' : '', $nachtragen => $v ? 'blut' : '', $z > 0 && !$v && $kasse !== '' => 'vertrag', default => 'blut' };
        return ['w' => $w, 'zusatz' => $z, 'vertrag' => $v, 'zahlung' => $geld, 'abgenommen' => $ab, 'von' => (string)($w['abgenommen_von'] ?? ''), 'gilt' => $gilt, 'heute' => $heute, 'naechster' => $naechster, 'kasse' => $kasse, 'gesperrt' => in_array($geld, self::GESPERRT, true), 'ohne' => $ohne, 'nachtragen' => $nachtragen];
    }

    /** Marken zum Stand: Unterschrift, Blut, Zahlung. @return list<array{0:string,1:string}> Text, Stufe */
    public static function marken(array $l): array {
        if (!$l['gilt']) return match ($l['zahlung']) { 'bezahlt', 'rechnung' => [['Bitte Rückzahlung prüfen', 'err']], 'laeuft' => [['Kartenzahlung läuft', 'err']], default => [] };
        $o = [];
        if ($l['ohne']) $o[] = ['ohne Zusatzwerte', ''];
        elseif ($l['zusatz']) $o[] = $l['vertrag'] ? ['unterschrieben', 'ok'] : ['Unterschrift fehlt', 'warn'];
        if ($l['abgenommen']) $o[] = ['Blut abgenommen ' . Zeit::uhrVon($l['abgenommen']), 'ok'];
        if (($l['vertrag'] && $l['abgenommen'] && !$l['ohne']) || $l['gesperrt']) $o[] = match ($l['zahlung']) { 'bezahlt' => ['bezahlt', 'ok'], 'rechnung' => ['Rechnung offen', 'info'], 'laeuft' => ['Karte läuft', 'info'], 'keine' => ['Rechnung kommt vom Labor', ''], default => ['Zahlung offen', 'warn'] };
        return $o;
    }

    /** Termin zu einem Schritt; nur Blutabnahmen, die gelten. */
    private static function termin(\PraxisherzModul $k, int $id): array {
        $t = Termine::eins($k, $id); $l = $t ? self::lage($k, $t) : null;
        if (!$l) throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
        if (!$l['gilt']) throw new \InvalidArgumentException('Das geht nicht mehr: Der Termin ist ' . Termine::STAENDE[$t['stand']] . '.');
        return [$t, $l];
    }

    private static function frei(array $l): void {
        if ($l['gesperrt']) throw new \InvalidArgumentException($l['zahlung'] === 'laeuft' ? 'Die Kartenzahlung läuft gerade. Bitte kurz warten.' : 'Schon bezahlt oder berechnet. Bitte zuerst in der Kasse stornieren.');
    }

    /** Blut abgenommen. $ohne = bewusst, obwohl Zusatzwerte noch nicht unterschrieben sind: Dann gibt es dafür weder Vertrag noch Zahlung (doch). An einem späteren Tag nachgetragen zählt die Uhrzeit des Termins. */
    public static function blut(\PraxisherzModul $k, int $id, bool $ohne, string $wer): string {
        self::einholen(true);
        return Speicher::schreiben(static function () use ($k, $id, $ohne, $wer): string {
            [$t, $l] = self::termin($k, $id);
            if ($l['abgenommen']) return 'Schon eingetragen.';
            if ($t['tag'] > Zeit::heute()) throw new \InvalidArgumentException('Der Termin ist erst am ' . Zeit::kurz($t['tag']) . '.');
            if ($l['zusatz'] && !$l['vertrag'] && !$ohne) throw new \InvalidArgumentException('Die Zusatzwerte sind noch nicht unterschrieben. Bitte zuerst den Vertrag unterschreiben lassen oder ohne Zusatzwerte abnehmen.');
            $weg = $l['zusatz'] && !$l['vertrag'];
            self::anlegen($k, $id);
            Speicher::tun('UPDATE laborwuensche SET abgenommen = CAST(? AS INTEGER), abgenommen_von = ?, ohne = CAST(? AS INTEGER) WHERE termin = ?', [$l['nachtragen'] ? (int)$t['beginn'] : Zeit::jetzt(), mb_substr($wer, 0, 120), (int)$weg, $id]);
            Speicher::verlauf($k, $id, null, 'Blut abgenommen' . ($weg ? ', ohne Zusatzwerte' : '') . ($l['nachtragen'] ? ' (nachgetragen)' : ''), $wer);
            return $weg ? 'Eingetragen: Blut abgenommen, ohne Zusatzwerte.' : 'Eingetragen: Blut abgenommen.';
        });
    }
    public static function blutZurueck(\PraxisherzModul $k, int $id, string $wer): string {
        self::einholen(true);
        return Speicher::schreiben(static function () use ($k, $id, $wer): string {
            [, $l] = self::termin($k, $id);
            self::frei($l);
            if ($l['abgenommen']) { Speicher::tun("UPDATE laborwuensche SET abgenommen = 0, abgenommen_von = '', ohne = 0 WHERE termin = ?", [$id]); Speicher::verlauf($k, $id, null, 'Blut doch nicht abgenommen', $wer); }
            return 'Zurückgenommen.';
        });
    }
    /** Ohne Zusatzwerte abgenommen, das Labor bestimmt sie nun doch: Vertrag und Zahlung sind wieder möglich. */
    public static function doch(\PraxisherzModul $k, int $id, string $wer): string {
        return Speicher::schreiben(static function () use ($k, $id, $wer): string {
            [, $l] = self::termin($k, $id);
            if ($l['ohne']) { Speicher::tun('UPDATE laborwuensche SET ohne = 0 WHERE termin = ?', [$id]); Speicher::verlauf($k, $id, null, 'Zusatzwerte doch angefordert', $wer); }
            return $l['vertrag'] ? 'Eingetragen: Zusatzwerte doch angefordert.' : 'Eingetragen: Zusatzwerte doch angefordert. Berechnet wird nur mit Unterschrift.';
        });
    }
    /** Haken auf der Laborliste. Ändert der Patient danach seinen Wunsch, ist er wieder offen. */
    public static function abhaken(\PraxisherzModul $k, int $id, bool $an): void {
        Speicher::schreiben(static function () use ($k, $id, $an): void {
            self::termin($k, $id);
            self::anlegen($k, $id);
            Speicher::tun('UPDATE laborwuensche SET gesehen = CAST(? AS INTEGER) WHERE termin = ?', [(int)$an, $id]);
        });
    }

    // ---- „Werte ändern“ ---------------------------------------------------------------------------------------------

    /** Passt das Paket zu diesem Patienten? '' = ja, sonst warum nicht. Dieselbe Regel wie in der Kasse, die es beim Vertrag noch einmal prüft. */
    public static function passtNicht(array $p, array $patient, string $geschlecht, string $tag): string {
        $geb = (string)($patient['geburtsdatum'] ?? '');
        if (($p['alter_von'] || $p['alter_bis']) && $geb === '') return 'Geburtsdatum fehlt';
        $alter = $geb === '' ? 0 : (new \DateTimeImmutable($geb))->diff(new \DateTimeImmutable($tag))->y;
        if ($p['alter_von'] && $alter < $p['alter_von']) return 'erst ab ' . $p['alter_von'];
        if ($p['alter_bis'] && $alter > $p['alter_bis']) return 'nur bis ' . $p['alter_bis'];
        if ($p['geschlecht'] !== '' && $geschlecht === '') return 'Geschlecht im Patientenverzeichnis fehlt';
        return $p['geschlecht'] !== '' && $p['geschlecht'] !== $geschlecht ? 'nur für ' . ($p['geschlecht'] === 'm' ? 'Männer' : 'Frauen') : '';
    }
    /** m | w | '' aus dem Patientenverzeichnis der Basis */
    public static function geschlecht(array $patient): string { $g = strtolower(substr((string)(Kontakt::eintrag($patient)['geschlecht'] ?? ''), 0, 1)); return $g === 'f' ? 'w' : (in_array($g, ['m', 'w'], true) ? $g : ''); }

    /** Formular „Werte ändern“. Eine neue Auswahl braucht eine neue Unterschrift; das merkt die Kasse an der Fassung und am Inhalt. */
    public static function speichern(\PraxisherzModul $k, int $id, array $in, string $wer): string {
        $liste = self::liste() ?? throw new \InvalidArgumentException('Dafür braucht es das Modul Kasse.');
        self::einholen(true);
        $feld = static fn(string $n): array => is_array($in[$n] ?? null) ? $in[$n] : [];
        return Speicher::schreiben(static function () use ($k, $id, $in, $wer, $liste, $feld): string {
            [$t, $l] = self::termin($k, $id);
            self::frei($l);
            $alt = $l['w'] ?? Laborwunsch::LEER + self::team(null);
            if ((string)($in['fassung'] ?? '') !== (string)($l['w']['fassung'] ?? 0)) throw new \InvalidArgumentException('Inzwischen hat sich etwas geändert. Bitte noch einmal ansehen.');
            $a = is_string($in['anlass'] ?? null) ? $in['anlass'] : '';
            $anlass = $a === '' ? ['id' => '', 'name' => ''] : (isset($liste['anlaesse'][$a]) ? ['id' => $a, 'name' => $liste['anlaesse'][$a]['name']] : ($alt['anlass']['id'] === $a ? $alt['anlass'] : throw new \InvalidArgumentException('Diesen Grund gibt es nicht mehr.')));
            $vers = is_string($in['versicherung'] ?? null) && isset($liste['versicherungen'][$in['versicherung']]) ? $in['versicherung'] : '';
            // Was der Patient gelesen hat, bleibt mit seinem Preis stehen; was das Team dazunimmt, hat keinen gelesenen Preis (eigene)
            $gelesen = array_column($alt['pakete'], null, 'id'); $g = self::geschlecht($t['patient']); $pakete = $eigene = [];
            foreach (array_unique(array_filter($feld('pakete'), is_string(...))) as $p) {
                $x = $liste['pakete'][$p] ?? throw new \InvalidArgumentException('Ein Paket gibt es nicht mehr. Bitte die Seite neu laden.');
                if (($warum = self::passtNicht($x, $t['patient'], $g, $t['tag'])) !== '') throw new \InvalidArgumentException('„' . $x['name'] . '“ geht hier nicht: ' . $warum . '.');
                $neu = !isset($gelesen[$p]) || in_array($p, $alt['eigene'], true);
                $pakete[] = ['id' => $p, 'name' => $x['name'], 'rechnung' => $x['rechnung'], 'preis_cents' => $neu ? $x['preis_cents'] : $gelesen[$p]['preis_cents']];
                if ($neu) $eigene[] = $p;
            }
            $werte = [];
            foreach ($feld('werte') as $x) if (is_string($x) && trim($x) !== '') $werte[] = self::wert($liste['werte'], trim($x));
            $labor = [];
            foreach ($feld('laborname') as $i => $n) {
                $n = is_string($n) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', $n)), 0, 80) : ''; $p = trim((string)(is_string($feld('laborpreis')[$i] ?? null) ? $feld('laborpreis')[$i] : ''));
                if ($n === '') { if ($p !== '') throw new \InvalidArgumentException('Zu einem Preis fehlt der Name des Wertes.'); continue; }
                if (preg_match('/\bPSA\b|prostata/iu', $n)) throw new \InvalidArgumentException('PSA bitte als Paket wählen: nur für Männer ab 45 und nach einem Gespräch mit dem Arzt.');
                $labor[mb_strtolower($n)] = ['name' => $n, 'preis_cents' => self::cent($p)];
            }
            // Derselbe Name schon unter „Rechnung von der Praxis“ oder als Paket: sonst stünde er zweimal im Vertrag, einmal mit eigener Rechnung vom Labor
            $da = array_map(mb_strtolower(...), [...array_column($pakete, 'name'), ...array_map(static fn(string $z): string => $liste['werte']['z' . $z]['name'], $werte)]);
            foreach ($labor as $klein => $x) if (in_array((string)$klein, $da, true)) throw new \InvalidArgumentException('„' . $x['name'] . '“ ist schon gewählt. Bitte unter „Andere Werte“ löschen.');
            if (($pakete || $werte || $labor) && $vers === '') throw new \InvalidArgumentException('Bitte die Versicherung wählen. Sie entscheidet, ob Beratung und Blutabnahme dazukommen.');
            if (count($werte) > self::WERTE_MAX || count($labor) > self::LABOR_MAX) throw new \InvalidArgumentException('Das sind zu viele Werte.');
            $neu = ['stand' => $alt['stand'], 'anlass' => $anlass, 'versicherung' => $vers, 'pakete' => $pakete, 'frei' => $alt['frei'], 'werte' => array_values(array_unique($werte)), 'laborwerte' => array_values($labor), 'gespraech' => ($in['gespraech'] ?? '') === '1', 'eigene' => $eigene];
            if ($l['w'] && array_intersect_key($l['w'], $neu) == $neu) {
                if (self::ungeklaert($l['w']) === '') return 'Es hat sich nichts geändert.';
                Speicher::tun("UPDATE laborwuensche SET quelle = 'team' WHERE termin = ?", [$id]);      // angesehen und so gelassen: gleiche Fassung, eine Unterschrift gilt weiter
                return 'Gespeichert. Der Wunsch des Patienten ist geklärt.';
            }
            Speicher::tun("INSERT INTO laborwuensche(termin, kennung, daten, quelle, gesehen, geaendert) VALUES(CAST(? AS INTEGER), ?, ?, 'team', 0, CAST(? AS INTEGER))
                ON CONFLICT(termin) DO UPDATE SET daten = excluded.daten, quelle = 'team', gesehen = 0, geaendert = excluded.geaendert, fassung = fassung + 1, vertrag = '', zahlung = ''", [$id, bin2hex(random_bytes(16)), Laborwunsch::packen($k, $neu), Zeit::jetzt()]);
            Speicher::verlauf($k, $id, null, 'Laborwerte geändert', $wer);
            return $l['vertrag'] ? 'Gespeichert. Für geänderte Werte bitte neu unterschreiben lassen.' : 'Gespeichert.';
        });
    }
    /** Wert des Basislabors aus der Suche: „Glukose (3560)“, nur der Name oder nur die Ziffer */
    private static function wert(array $werte, string $text): string {
        $klein = mb_strtolower($text); $treffer = [];
        foreach ($werte as $w) if ($klein === mb_strtolower(self::beschriftung($w)) || $klein === mb_strtolower($w['ziffer'])) return $w['ziffer'];
        foreach ($werte as $w) if ($klein === mb_strtolower($w['name'])) $treffer[] = $w['ziffer'];
        if (count($treffer) === 1) return $treffer[0];
        throw new \InvalidArgumentException($treffer ? '„' . $text . '“ gibt es mehrmals. Bitte aus der Liste wählen.' : '„' . $text . '“ kann die Praxis nicht selbst berechnen. Bitte unter „Rechnung vom Labor“ eintragen.');
    }
    public static function beschriftung(array $w): string { return $w['name'] . ' (' . $w['ziffer'] . ')'; }
    private static function cent(string $t): ?int {
        if ($t === '') return null;
        $t = trim(str_replace('€', '', $t));
        if (!preg_match('/^(\d{1,4})(?:[.,](\d{1,2}))?$/D', $t, $m)) throw new \InvalidArgumentException('Preis: bitte wie „12,50“ eintragen oder leer lassen.');
        return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    // ---- Austausch --------------------------------------------------------------------------------------------------

    /** Stand aus der Kasse übernehmen; nur zur selben Fassung. Der Ordner wird nur gelesen, wenn sich darin etwas getan hat. $kennung = nur dieser Auftrag. */
    public static function einholen(bool $alle, string $kennung = ''): void {
        $ordner = self::$austausch . '/stand';
        clearstatcache(true, $ordner);
        if (!@is_dir($ordner) || is_link($ordner)) return;
        $zeit = (int)@filemtime($ordner);
        if (!$alle && $zeit < time() - 2 && Speicher::wert('labor_stand') === (string)$zeit) return;
        foreach (Speicher::zeilen('SELECT kennung, fassung, vertrag, zahlung FROM laborwuensche' . ($kennung === '' ? '' : ' WHERE kennung = ?'), $kennung === '' ? [] : [$kennung]) as $z) {
            $f = $ordner . '/' . $z['kennung'] . '.json';
            $d = @is_file($f) && !is_link($f) ? json_decode((string)@file_get_contents($f, false, null, 0, 4096), true) : null;
            if (!is_array($d) || ($d['format'] ?? null) !== 1 || ($d['kennung'] ?? null) !== $z['kennung'] || ($d['fassung'] ?? null) !== (int)$z['fassung'] || !in_array($d['vertrag'] ?? null, ['offen', 'unterschrieben'], true) || !in_array($d['zahlung'] ?? null, ['offen', 'keine', ...self::GESPERRT], true)) continue;
            $neu = [$d['vertrag'] === 'unterschrieben' ? 'unterschrieben' : '', $d['zahlung'] === 'offen' ? '' : $d['zahlung']];
            if ($neu !== [$z['vertrag'], $z['zahlung']]) Speicher::tun('UPDATE laborwuensche SET vertrag = ?, zahlung = ? WHERE kennung = ? AND fassung = CAST(? AS INTEGER)', [...$neu, $z['kennung'], (int)$z['fassung']]);
        }
        if ($kennung === '' && Speicher::wert('labor_stand') !== (string)$zeit) Speicher::setzen('labor_stand', (string)$zeit);
    }

    /** Wünsche hinlegen und den Stand holen. Fehlt die Kasse, passiert nichts; ohne Änderung kostet es nur eine Abfrage. $alle = alles prüfen (Pflege). Wirft nie. */
    public static function abgleichen(\PraxisherzModul $k, bool $alle = false): void {
        try {
            if (!@is_dir(self::$austausch) || is_link(self::$austausch)) return;
            self::einholen($alle);
            if (($s = self::schluessel()) === '') return;
            $zeilen = Speicher::zeilen('SELECT w.termin, w.kennung, w.fassung, w.abgenommen, w.ohne, t.stand, t.tag, t.beginn, t.fassung AS termin_fassung, p.daten AS person FROM laborwuensche w JOIN termine t ON t.id = w.termin LEFT JOIN personen p ON p.id = t.person ORDER BY w.termin');
            $gesamt = hash('sha256', Zeit::heute() . base64_encode($s) . json_encode($zeilen, JSON_THROW_ON_ERROR));
            if (!$alle && Speicher::wert('labor_gemeldet') === $gesamt) return;
            $ordner = self::$austausch . '/wunsch';
            if (is_link($ordner) || (!is_dir($ordner) && !@mkdir($ordner, 0770) && !is_dir($ordner))) return;
            @chmod($ordner, 0770);
            $gut = true; $da = [];
            foreach ($zeilen as $z) { $da[$z['kennung']] = true; $gut = self::melden($k, $z, $s) && $gut; }
            foreach (glob($ordner . '/*.json') ?: [] as $f) if (preg_match(self::HEX32, $n = basename($f, '.json')) && !isset($da[$n])) $gut = self::weg($n, $s) && $gut;
            if ($gut) Speicher::setzen('labor_gemeldet', $gesamt);
        } catch (\Throwable $e) { error_log('kalender labor: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
    }

    private static function pruef(string $kennung): string { $f = self::$austausch . '/wunsch/' . $kennung . '.json'; return @is_file($f) && !is_link($f) ? (string)(json_decode((string)@file_get_contents($f), true)['pruef'] ?? '-') : ''; }

    private static function melden(\PraxisherzModul $k, array $z, string $schluessel): bool {
        $liegt = self::pruef((string)$z['kennung']);
        if (!in_array($z['stand'], self::GILT, true)) return $liegt === '' || self::weg((string)$z['kennung'], $schluessel);
        $pruef = substr(hash('sha256', json_encode([Zeit::heute(), base64_encode($schluessel), ...array_values($z)], JSON_THROW_ON_ERROR)), 0, 32);
        if ($liegt === $pruef) return true;
        $w = Laborwunsch::am($k, (int)$z['termin']); $t = Termine::eins($k, (int)$z['termin']);
        if (!$w || !$t || ($liegt === '' && !self::zusatz($w))) return true;                          // ohne Zusatzwerte hat die Kasse nichts zu tun
        $p = $t['patient'];
        return self::schreiben((string)$z['kennung'], (int)$z['fassung'], $pruef, $schluessel, ['gilt' => true, 'termin' => ['id' => $t['id'], 'tag' => $t['tag'], 'uhr' => $t['uhr']], 'abgenommen' => (int)$z['abgenommen'],
            'patient' => ['nummer' => (string)$p['nummer'], 'vorname' => (string)$p['vorname'], 'nachname' => (string)$p['nachname'], 'geburtsdatum' => (string)$p['geburtsdatum'], 'geschlecht' => self::geschlecht($p)], 'versicherung' => $w['versicherung'],
            'pakete' => array_map(static fn(array $x): array => ['id' => $x['id'], 'name' => $x['name'], 'preis_cents' => in_array($x['id'], $w['eigene'], true) ? null : $x['preis_cents']], $w['pakete']), 'werte' => $w['werte'], 'laborwerte' => $w['laborwerte'], 'gespraech' => $w['gespraech'], 'ohne' => $w['ohne'] && $z['abgenommen'] > 0]);
    }
    /** Dieser Wunsch gilt nicht mehr: abgesagt, oder der Termin gehört jemand anderem */
    private static function weg(string $kennung, string $schluessel): bool {
        $pruef = substr(hash('sha256', 'weg|' . base64_encode($schluessel) . $kennung), 0, 32);
        return self::pruef($kennung) === $pruef || self::schreiben($kennung, 0, $pruef, $schluessel, ['gilt' => false]);
    }
    private static function schreiben(string $kennung, int $fassung, string $pruef, string $schluessel, array $inhalt): bool {
        $box = base64_encode(sodium_crypto_box_seal(json_encode(['kennung' => $kennung, 'fassung' => $fassung] + $inhalt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $schluessel));
        $text = json_encode(['format' => 1, 'kennung' => $kennung, 'fassung' => $fassung, 'pruef' => $pruef, 'box' => $box], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $tmp = self::$austausch . '/wunsch/.' . bin2hex(random_bytes(8)) . '.tmp';
        if (@file_put_contents($tmp, $text) === strlen($text) && @chmod($tmp, 0660) && @rename($tmp, self::$austausch . '/wunsch/' . $kennung . '.json')) return true;
        @unlink($tmp);
        return false;
    }

    /** Löschfrist der Termine (Pflege::loeschen): Die Datei geht mit; was unterschrieben oder bezahlt ist, führt die Kasse selbst weiter. */
    public static function loeschen(string $termine, array $werte): void {
        foreach (Speicher::zeilen("SELECT kennung FROM laborwuensche WHERE termin IN ($termine)", $werte) as $z) @unlink(self::$austausch . '/wunsch/' . $z['kennung'] . '.json');
    }

    /** Teil des Prüfwerts der Tagesliste: Ein neuer Stand lädt sie an jedem PC neu */
    public static function pruefwert(\PraxisherzModul $k): string {
        self::abgleichen($k);
        return implode('.', array_map('strval', (array)Speicher::zeile("SELECT COUNT(*), COALESCE(SUM(fassung), 0), COALESCE(SUM(abgenommen), 0), COALESCE(SUM(ohne), 0), COALESCE(SUM(quelle = 'team'), 0), COALESCE(SUM(vertrag <> ''), 0), COALESCE(GROUP_CONCAT(zahlung), '') FROM laborwuensche")));
    }
}
