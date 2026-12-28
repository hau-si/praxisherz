<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Weitere Terminarten online: Einstellungen und Regeln (terminarten.online, online_weg, online_name). Der Akuttermin bleibt bei Online::speichern. Ob eine einzelne Zeit hinausgeht, entscheidet weiter nur OnlineAngebot.
 * Eine Terminart geht entweder für alle auf die Homepage, oder nur, wer von der Praxis einen Terminlink hat (Terminlink), kann dort wählen; öffentlich steht davon dann nichts.
 */
final class OnlineArten {
    public const WEGE = ['aus' => 'Aus', 'link' => 'Nur mit Terminlink', 'alle' => 'Für alle auf der Homepage'];
    /** So weit im Voraus buchbar (Tage) */
    public const TAGE = [14 => 'die nächsten 2 Wochen', 28 => 'die nächsten 4 Wochen', 42 => 'die nächsten 6 Wochen', 90 => 'die nächsten 3 Monate'];
    public const TAGE_VORGABE = 28;
    /** Bis wann vor dem Termin (Minuten) */
    public const SPAETESTENS = [120 => 'am selben Tag, 2 Stunden vorher', 1440 => 'am Tag davor', 2880 => 'zwei Tage davor'];
    public const SPAETESTENS_VORGABE = 1440;
    public const NAME_MAX = 40;
    /** So viele Zeiten gehen höchstens hinaus. Getrennt gezählt: Ein Terminlink darf dem öffentlichen Angebot nie anzusehen sein. Zusammen nimmt das Plugin 300. */
    public const HOECHSTENS = 240;
    public const LINK_HOECHSTENS = 60;
    /** Nur mit Terminlink: so viele Zeiten je halbem Tag */
    public const LINK_JE_HALBTAG = 2;
    /** So viele Bytes darf soll.json mit den weiteren Zeiten haben, der Akuttermin wird nie gekürzt */
    public const GROESSE = 200000;

    // ---- Regeln -----------------------------------------------------------------------------------------------------

    public static function istWeitere(array $a): bool { return (string)$a['kennung'] !== Online::art(); }
    /** aus | link | alle; der Akuttermin kennt nur aus und alle */
    public static function weg(array $a): string { return !(int)$a['online'] ? 'aus' : (self::istWeitere($a) && $a['online_weg'] === 'link' ? 'link' : 'alle'); }

    /** Versteht das Plugin auf der Homepage weitere Terminarten? Es gilt die zuletzt gemeldete Fassung (Online::auswerten); solange es nichts gemeldet hat, nicht. */
    public static function kann(): bool { $p = Speicher::wert('online_plugin'); return $p !== '' && version_compare($p, Online::PLUGIN_ARTEN, '>='); }

    /** Stehen Zeiten dieser Terminart auf der Homepage zur Wahl, auch für jemanden ohne Terminlink? */
    public static function oeffentlich(array $a): bool { return self::weg($a) === 'alle' && (int)$a['aktiv'] === 1 && (!self::istWeitere($a) || (self::wartet() === '' && Aenderlink::nummer($a) > 0)); }

    /** Weitere Terminarten, die online stehen, „für alle“ zuerst. @return list<array<string,mixed>> */
    public static function liste(): array {
        $o = array_values(array_filter(Online::arten(), self::istWeitere(...)));
        usort($o, static fn(array $a, array $b): int => (self::weg($a) === 'link') <=> (self::weg($b) === 'link'));
        return $o;
    }

    /** So gilt eine Terminart online: Freigabe am Vorabend und „heute und der nächste Termintag“ gibt es nur beim Akuttermin, und nur mit Terminlink bleibt nichts beim Team. */
    public static function wirksam(array $a): array {
        if (!self::istWeitere($a)) return $a;
        $tage = (int)$a['vorlauf_tage'];
        return ['freigabe' => 'sofort', 'freigabe_uhr' => 0, 'vorlauf_tage' => isset(self::TAGE[$tage]) ? $tage : self::TAGE_VORGABE] + ($a['online_weg'] === 'link' ? ['homepage_anteil' => 100] : []) + $a;
    }

    /** Bis so viele Tage voraus darf sie online stehen */
    public static function tageMax(array $a): int { return self::istWeitere($a) ? 90 : Online::TAGE_MAX; }

    public static function name(array $a): string { return $a['online_name'] !== '' ? (string)$a['online_name'] : (string)$a['name']; }

    /** Terminarten „nur mit Terminlink“, auf die gerade jemand wartet: Ihre Zeiten gehen sofort hinaus, nicht erst zur vollen zehnten Minute. Nie „für alle“: Dem öffentlichen Angebot sähe man es an. @return list<string> */
    public static function eilig(): array { return array_column(Speicher::zeilen("SELECT DISTINCT a.kennung FROM terminarten a JOIN terminlinks l ON l.terminart = a.kennung WHERE a.online = 1 AND a.online_weg = 'link' AND l.stand = 'wartet'"), 'kennung'); }

    /** Bis wann in Worten, für das Team */
    public static function spaetestens(int $minuten): string { return self::SPAETESTENS[$minuten] ?? $minuten . ' Minuten vorher'; }

    // ---- Einstellen -------------------------------------------------------------------------------------------------

    /** Warum lässt sich diese Terminart gerade nicht einschalten? '' = geht */
    public static function geht(\PraxisherzModul $k, array $a): string {
        return match (true) {
            !self::istWeitere($a) => 'Der Akuttermin wird unter „Online buchen“ eingestellt.',
            Aenderlink::nummer($a) < 1 => 'Diese Terminart kann nicht online gehen, weil schon sehr viele angelegt wurden.',
            default => Online::geht($k, (string)$a['kennung']),
        };
    }

    /** Eingeschaltet, aber das Plugin auf der Homepage ist noch zu alt? */
    public static function wartet(): string { return Speicher::wert('online_plugin') !== '' && !self::kann() ? 'Das Plugin auf der Homepage wird aktualisiert. Danach geht es von selbst los.' : ''; }

    /**
     * Speichern: online = aus | link | alle, online_name, vorlauf_tage, vorlauf_min, homepage_anteil (nur „für alle“) und gesperrt = Haken „in T2med gesperrt“. Zum Einschalten braucht es ihn, solange Zeiten dort noch nicht bestätigt sind;
     * „für alle“ außerdem die geprüften Notfall- und Krisenwörter. @return string Meldung
     */
    public static function speichern(\PraxisherzModul $k, string $kennung, array $in, string $wer): string {
        $a = Terminarten::eine($kennung) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $weg = is_string($in['online'] ?? null) ? $in['online'] : '';
        if (!isset(self::WEGE[$weg]) || !self::istWeitere($a)) throw new \InvalidArgumentException('Bitte wählen, wer online buchen kann.');
        $war = self::weg($a);
        if ($weg === 'aus') {
            Speicher::tun('UPDATE terminarten SET online = 0 WHERE kennung = ?', [$kennung]);
            return $war === 'aus' ? 'Gespeichert.' : $a['name'] . ' ist nicht mehr online buchbar.';
        }
        if (($grund = self::geht($k, $a)) !== '') throw new \InvalidArgumentException($grund);
        $zahl = static fn(string $f, int $sonst): int => !array_key_exists($f, $in) ? $sonst : (is_scalar($in[$f]) && ctype_digit((string)$in[$f]) ? (int)$in[$f] : -1);
        $alt = self::formular($a);
        [$tage, $min, $anteil] = [$zahl('vorlauf_tage', $alt['vorlauf_tage']), $zahl('vorlauf_min', $alt['vorlauf_min']), $zahl('homepage_anteil', $alt['homepage_anteil'])];
        if (!isset(self::TAGE[$tage])) throw new \InvalidArgumentException('Bitte wählen, wie weit im Voraus buchbar ist.');
        if (!isset(self::SPAETESTENS[$min])) throw new \InvalidArgumentException('Bitte wählen, bis wann vorher buchbar ist.');
        if (!isset(Online::ANTEILE[$anteil])) throw new \InvalidArgumentException('Bitte wählen, wie viele Zeiten online gehen.');
        $name = array_key_exists('online_name', $in) ? trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', is_string($in['online_name']) ? $in['online_name'] : '')) : (string)$a['online_name'];
        if (mb_strlen($name) > self::NAME_MAX) throw new \InvalidArgumentException('Name auf der Homepage: bitte höchstens ' . self::NAME_MAX . ' Zeichen.');
        if ($name === $a['name']) $name = '';
        if ($weg === 'alle' && mb_strlen(self::name(['online_name' => $name] + $a)) > self::NAME_MAX) throw new \InvalidArgumentException('Bitte einen kürzeren Namen für die Homepage eintragen, höchstens ' . self::NAME_MAX . ' Zeichen.');
        if ($weg === 'alle' && !Online::woerterHaken()) throw new \InvalidArgumentException('Bitte zuerst unter „Online buchen“ bestätigen, dass die Notfall- und Krisenwörter ärztlich geprüft sind.');
        $paket = Oeffnung::paket($k);
        Speicher::schreiben(static function () use ($kennung, $in, $wer, $paket, $weg, $war, $name, $tage, $min, $anteil): void {
            // Zuerst speichern: Wie weit voraus gefragt wird, hängt am Vorlauf
            Speicher::tun('UPDATE terminarten SET online = 1, online_weg = ?, online_name = ?, vorlauf_tage = ?, vorlauf_min = ?, homepage_anteil = ? WHERE kennung = ?', [$weg, $name, $tage, $min, $anteil, $kennung]);
            if (!empty($in['gesperrt'])) T2medSperre::bestaetigen($kennung, $wer, $paket);
            elseif ($war === 'aus' && T2medSperre::unbestaetigt($kennung, $paket) !== '') throw new \InvalidArgumentException('Zum Einschalten bitte bestätigen, dass die Zeiten in T2med gesperrt sind.');
            if ($weg === 'alle') Speicher::setzen('online_sammel', '0');                               // bewusst geklickt: neue Zeiten gleich anbieten
        });
        if (($w = self::wartet()) !== '') return 'Gespeichert. ' . $w;
        return $war === $weg ? 'Gespeichert.' : ($weg === 'link' ? $a['name'] . ' ist jetzt mit Terminlink buchbar.' : $a['name'] . ' ist jetzt online buchbar. Die ersten Zeiten stehen in etwa einer Minute auf der Homepage.');
    }

    /** Womit das Formular vorbelegt ist: Was noch nie eingestellt wurde, steht auf der Vorgabe. @return array{vorlauf_tage:int, vorlauf_min:int, homepage_anteil:int} */
    public static function formular(array $a): array {
        // „Spätestens“ steht erst nach dem ersten Speichern auf einem Wert, den es hier gibt
        return ['vorlauf_tage' => isset(self::TAGE[(int)$a['vorlauf_tage']], self::SPAETESTENS[(int)$a['vorlauf_min']]) ? (int)$a['vorlauf_tage'] : self::TAGE_VORGABE, 'vorlauf_min' => isset(self::SPAETESTENS[(int)$a['vorlauf_min']]) ? (int)$a['vorlauf_min'] : self::SPAETESTENS_VORGABE,
            'homepage_anteil' => isset(Online::ANTEILE[(int)$a['homepage_anteil']]) ? (int)$a['homepage_anteil'] : 50];
    }

    // ---- Für die Homepage -------------------------------------------------------------------------------------------

    /**
     * Felder „arten“ und „links“ in soll.json, [] = keine. „Nur mit Terminlink“ steht dort ohne Namen und nur, solange jemand einen Link hat. @param array<string, list<array<string,mixed>>> $zeiten Terminart → Zeiten
     * @return array{}|array{arten:list<array<string,mixed>>, links:list<array{h:string, nr:int, ab:int, bis:int}>}
     */
    public static function fuerHomepage(array $zeiten): array {
        if (!self::kann()) return [];
        $links = Terminlink::fuerSoll();
        $mitLink = array_column($links, 'nr');
        $arten = [];
        foreach (self::liste() as $a) {
            $alle = self::weg($a) === 'alle'; $nr = Aenderlink::nummer($a); $da = $zeiten[$a['kennung']] ?? [];
            if ($nr < 1 || (!$alle && !$da && !in_array($nr, $mitLink, true))) continue;
            $arten[] = ['nr' => $nr, 'alle' => $alle, 'name' => $alle ? self::name($a) : '', 'anruf' => Anruf::istAnruf($a), 'hinweis' => $alle ? (string)$a['hinweis'] : '', 'frage' => $alle ? (Frage::fuerHomepage($a) ?: null) : null, 'angebot' => $da] + ($alle ? Besuch::fuerHomepage($a) + Erinnerung::fuerHomepage($a) : []);
        }
        if (!$arten) return [];
        $nrn = array_column($arten, 'nr');
        return ['arten' => self::kuerzen($arten), 'links' => array_values(array_filter($links, static fn(array $l): bool => in_array($l['nr'], $nrn, true)))];
    }

    /** Stehen nicht alle Zeiten auf der Homepage, weil es zu viele sind? */
    public static function gekuerzt(): bool {
        if (!self::kann() || !array_filter(self::liste(), static fn(array $a): bool => self::weg($a) === 'alle')) return false;
        return Speicher::wert('online_gekuerzt') === '1' || Speicher::zahl("SELECT COUNT(*) FROM online o JOIN terminarten a ON a.kennung = o.terminart WHERE o.stand = 'angeboten' AND a.kennung <> ? AND a.online_weg = 'alle'", [Online::art()]) >= self::HOECHSTENS;
    }

    /** Wird soll.json zu groß, bleiben die spätesten weiteren Zeiten weg. Das kommt nur bei sehr langen Terminen mit mehreren Räumen vor. */
    private static function kuerzen(array $arten): array {
        $alle = [];
        foreach ($arten as $i => $a) foreach ($a['angebot'] as $j => $z) $alle[] = [$z['beginn'], $i, $j, strlen((string)json_encode($z)) + 1];
        $zuViel = array_sum(array_column($alle, 3)) > self::GROESSE;
        if ($zuViel !== (Speicher::wert('online_gekuerzt') === '1')) Speicher::setzen('online_gekuerzt', $zuViel ? '1' : '');
        if (!$zuViel) return $arten;
        sort($alle);
        $n = 0;
        foreach ($alle as [, $i, $j, $gross]) if (($n += $gross) > self::GROESSE) unset($arten[$i]['angebot'][$j]);
        foreach ($arten as &$a) $a['angebot'] = array_values($a['angebot']);
        return $arten;
    }

    /**
     * So viele Zeiten sind frei und so viele davon gingen online, für jede Wahl unter „Buchbar“ und „Spätestens“ („In den nächsten 4 Wochen sind 46 Zeiten frei: 23 gehen online, 23 bleiben bei Ihnen.“)
     * @return array<int, array<int, array{frei:int, online:array<int,int>}>> Tage → Minuten vorher → Zahlen
     */
    public static function zahlen(array $a, array $paket): array {
        $o = [];
        $s = array_fill_keys(array_keys(self::SPAETESTENS), ['frei' => 0, 'online' => array_fill_keys(array_keys(Online::ANTEILE), 0)]);
        for ($i = 0; $i <= max(array_keys(self::TAGE)); $i++) {
            // Bis wann vorher macht nur an den ersten Tagen einen Unterschied
            foreach (array_keys(self::SPAETESTENS) as $j => $min) {
                if ($i < 4 || $j === 0) $z = OnlineAngebot::frei(['vorlauf_min' => $min] + $a, Zeit::plus(Zeit::heute(), $i), $paket);
                $s[$min]['frei'] += $z['frei'];
                foreach ($z['online'] as $n => $x) $s[$min]['online'][$n] += $x;
            }
            if (isset(self::TAGE[$i])) $o[$i] = $s;
        }
        return $o;
    }
}
