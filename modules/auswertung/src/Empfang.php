<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Gespräch mit dem Agent auf dem T2med-Server: POST /agent/auswertung (docs/MODUL-SCHNITTSTELLE.md, „Summen aus der T2med-Sicherung“). Zugang, Zertifikat und den richtigen Rechner hat die Basis geprüft;
 * welcher es ist, sagt nur sie. Geschrieben wird nur, wenn sich etwas ändert; Antworten und Protokoll nennen nie einen gelieferten Wert.
 */
final class Empfang {
    public const MAX = 1_000_000;
    public const GRUENDE = ['keine', 'alt', 'beschaedigt', 'werkzeug', 'aufbau', 'werte', 'grenze', 'verboten'];

    /** Schlüsselpaar des Moduls; der geheime Teil liegt nur verschlüsselt in der Datenbank. */
    private static function schluessel(\PraxisherzModul $k): array {
        $w = Einst::lesen('sicherung.schluessel');
        if (is_string($w)) {
            // Passt der Schlüssel des Moduls nicht mehr (Rechner neu aufgesetzt), gibt es ein neues Paar: Der Agent bekommt es mit der nächsten Antwort
            try { $g = (string)base64_decode($k->entschluesseln($w, 'auswertung-empfang'), true); } catch (\RuntimeException) { $g = ''; }
            if (strlen($g) === 32) return ['geheim' => $g, 'pk' => sodium_crypto_scalarmult_base($g)];
        }
        $neu = Huelle::schluessel();
        Einst::setzen('sicherung.schluessel', $k->verschluesseln(base64_encode($neu['geheim']), 'auswertung-empfang'));
        return $neu;
    }

    /** @param string $platz Kennung des Rechners, @param array<string,mixed> $basis Stand des Schalters (basis()), beides von der Basis */
    public static function antwort(\PraxisherzModul $k, string $platz, array $basis, array $in): array {
        try { return self::beantworten($k, $platz, $basis, $in); } finally { Lieferstand::melden($k); Listenzahlen::nachDerAntwort($k, false); }
    }
    private static function beantworten(\PraxisherzModul $k, string $platz, array $basis, array $in): array {
        if ($platz === '') throw new \InvalidArgumentException('Unbekannter Rechner.');
        $marke = $basis['marke'];
        if (($in['lieferung'] ?? 'summen') === 'hinweise') return self::hinweise($k, $platz, $basis, $in);
        if (($in['lieferung'] ?? '') === 'rechnungen') return self::rechnungen($k, $platz, $basis, $in);
        if (isset($in['lieferung']) && $in['lieferung'] !== 'summen') throw new \InvalidArgumentException('Unbekannte Lieferung.');
        if (!$basis['an']) return ($in['action'] ?? null) === 'bereit' ? ['weiter' => false] : ['ok' => false];      // dieser Rechner darf nur Hinweise liefern
        return match ($in['action'] ?? null) {
            'bereit' => self::bereit($k, $platz, $in), 'summen' => self::summen($k, $platz, $in), 'abbruch' => self::abbruch($marke, $in), default => throw new \InvalidArgumentException('Unbekannte Aktion.')
        };
    }

    /** Stand des Schalters aus der Basis (Kopfzeile Arbeitsplatz). @return array{an:bool, pc:string, da:bool, online:bool, zuletzt:int, system:string, version:string, neu:string, alt:bool, marke:string, hinweise:string, rechnungen:string, hinweise_marke:string, rechnungen_marke:string, hinweise_stand:array<string,mixed>, hinweise_neu:bool, lesen:int} hinweise_neu = der neue Wortlaut des Schalters ist noch nicht bestätigt, so lange nicht nach dem Stand der DMP-Dokumentationen fragen; hinweise_stand = Satz der Basis zum letzten Lesen (T2medLieferstand::lage); hinweise, rechnungen = Kennung des Rechners, der sie liefern darf, '' = aus */
    public static function basis(array $server): array {
        $d = json_decode(rawurldecode((string)($server['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true);
        $d = is_array($d) && is_array($d['t2med_zahlen'] ?? null) ? $d['t2med_zahlen'] : [];
        $aus = [];
        foreach (['an' => false, 'da' => false, 'online' => false, 'alt' => false, 'pc' => '', 'system' => '', 'version' => '', 'neu' => '', 'marke' => '', 'hinweise' => '', 'rechnungen' => '', 'hinweise_marke' => '', 'rechnungen_marke' => '', 'hinweise_stand' => [], 'hinweise_neu' => false, 'zuletzt' => 0, 'lesen' => 0] as $n => $v) $aus[$n] = gettype($d[$n] ?? null) === gettype($v) ? $d[$n] : $v;
        return $aus;
    }

    /** Lieferung „hinweise“: nur mit eigenem Schalter der Basis und nur für den gewählten Rechner */
    private static function hinweise(\PraxisherzModul $k, string $platz, array $basis, array $in): array {
        if ($basis['hinweise'] === '' || !hash_equals($basis['hinweise'], $platz)) return ($in['action'] ?? null) === 'bereit' ? ['weiter' => false] : ['ok' => false];
        if (($in['action'] ?? null) === 'teil') return HinweisEmpfang::teil($k, self::schluessel($k), $platz, self::text($in, 'lauf', '/^[0-9a-f]{32}$/D'), $in);
        if (($in['action'] ?? null) === 'abbruch') { if (!in_array($in['grund'] ?? null, self::GRUENDE, true)) throw new \InvalidArgumentException('Ungültige Anfrage.'); self::fehler($in['grund'], ['marke' => $basis['hinweise_marke']], 'hinweise'); return ['ok' => true]; }
        if (($in['action'] ?? null) !== 'bereit') throw new \InvalidArgumentException('Unbekannte Aktion.');
        $kann = is_array($in['kann'] ?? null) ? $in['kann'] : []; if ($basis['hinweise_neu'] ?? false) $kann = array_diff($kann, ['dmp2']);
        $vorgaben = HinweisEmpfang::vorgaben($kann); if ($vorgaben === '') { self::fehler('regeln', ['marke' => $basis['hinweise_marke']], 'hinweise'); return ['weiter' => false]; }
        $lauf = HinweisEmpfang::bereit($platz, self::frage($in, $vorgaben));
        return $lauf === null ? ['weiter' => false] : ['weiter' => true, 'lauf' => $lauf, 'platz' => $platz, 'schluessel' => self::oeffentlich($k), 'vorgaben' => $vorgaben];
    }
    /** Lieferung „rechnungen“: eigener Schalter; Vorgaben braucht sie keine */
    private static function rechnungen(\PraxisherzModul $k, string $platz, array $basis, array $in): array {
        $was = $in['action'] ?? null;
        if ($basis['rechnungen'] === '' || !hash_equals($basis['rechnungen'], $platz)) return $was === 'bereit' ? ['weiter' => false] : ['ok' => false];
        if ($was === 'teil') return Rechnungen::teil(self::schluessel($k), $platz, self::text($in, 'lauf', '/^[0-9a-f]{32}$/D'), $in);
        if ($was === 'abbruch') { if (!in_array($in['grund'] ?? null, self::GRUENDE, true)) throw new \InvalidArgumentException('Ungültige Anfrage.'); self::fehler($in['grund'], ['marke' => $basis['rechnungen_marke']], 'rechnungen'); return ['ok' => true]; }
        if ($was !== 'bereit') throw new \InvalidArgumentException('Unbekannte Aktion.');
        $lauf = Rechnungen::bereit($platz, array_diff_key(self::frage($in, ''), ['vorgaben' => 1]));
        return $lauf === null ? ['weiter' => false] : ['weiter' => true, 'lauf' => $lauf, 'platz' => $platz, 'schluessel' => self::oeffentlich($k), 'vorgaben' => ''];
    }
    /** Welche Sicherung, Zuordnung und Vorgaben: gleiche Frage ⇒ schon beantwortet */
    private static function frage(array $in, string $vorgaben): array {
        return ['zuordnung' => self::text($in, 'zuordnung', '/^[0-9a-f]{16}$/D'), 'kennung' => self::text($in, 'sicherung', '/^[0-9a-f]{64}$/D'), 'marke' => self::text($in, 'marke', '/^([0-9a-f]{8})?$/D'), 'vorgaben' => Sicherung::pruefwert($vorgaben)];
    }
    private static function oeffentlich(\PraxisherzModul $k): string { return rtrim(strtr(base64_encode(self::schluessel($k)['pk']), '+/', '-_'), '='); }

    private static function text(array $in, string $n, string $muster): string {
        if (!is_string($in[$n] ?? null) || preg_match($muster, $in[$n]) !== 1) throw new \InvalidArgumentException('Ungültige Anfrage.');
        return $in[$n];
    }

    private static function bereit(\PraxisherzModul $k, string $platz, array $in): array {
        $vorgaben = Sicherung::vorgaben(is_array($in['kann'] ?? null) ? $in['kann'] : []);
        $frage = self::frage($in, $vorgaben);
        $gleich = static fn(mixed $x): bool => is_array($x) && array_intersect_key($x, $frage) == $frage;
        // Schon übernommen oder schon als unbrauchbar abgelehnt: nichts tun, nichts schreiben
        $fehler = Einst::lesen('sicherung.fehler');
        if ($gleich(Sicherung::letzte())) { if ($fehler !== null) Einst::weg('sicherung.fehler'); return ['weiter' => false]; }
        if ($gleich($fehler)) return ['weiter' => false];
        $lauf = Einst::lesen('sicherung.lauf');
        if (!$gleich($lauf) || $lauf['platz'] !== $platz) $lauf = Speicher::schreiben(static function () use ($frage, $platz): array {
            $neu = ['lauf' => bin2hex(random_bytes(16)), 'platz' => $platz, 'zeit' => Quartal::jetzt()] + $frage;
            Einst::setzen('sicherung.lauf', $neu);       // nur der jüngste Lauf gilt
            return $neu;
        });
        return ['weiter' => true, 'lauf' => $lauf['lauf'], 'platz' => $platz, 'schluessel' => self::oeffentlich($k), 'vorgaben' => $vorgaben];
    }

    private static function summen(\PraxisherzModul $k, string $platz, array $in): array {
        $id = self::text($in, 'lauf', '/^[0-9a-f]{32}$/D');
        if ((Sicherung::letzte()['lauf'] ?? '') === $id) return ['ok' => true];      // Die Antwort ging verloren, dasselbe Paket kommt noch einmal
        $l = Einst::lesen('sicherung.lauf');
        if (!is_array($l) || !hash_equals($l['lauf'], $id) || $l['platz'] !== $platz) return ['ok' => false];
        $klar = Huelle::oeffnen(self::schluessel($k), $in['paket'] ?? null, $platz, $id);
        try {
            if ($klar === null) throw new \InvalidArgumentException('Paket');
            $d = Lieferung::lesen($klar);
            if ($d['zuordnung'] !== $l['zuordnung'] || $d['vorgaben'] !== $l['vorgaben']) throw new \InvalidArgumentException('Lauf');
            Speicher::schreiben(static function () use ($d, $l): void {
                Sicherung::uebernehmen($d, ['kennung' => $l['kennung'], 'marke' => $l['marke'], 'lauf' => $l['lauf']]);
                Einst::weg('sicherung.lauf'); Einst::weg('sicherung.fehler');
            });
        } catch (\InvalidArgumentException) {
            self::fehler('format', array_intersect_key($l, ['zuordnung' => 1, 'kennung' => 1, 'marke' => 1, 'vorgaben' => 1]));
            return ['ok' => false];
        }
        return ['ok' => true];
    }

    private static function abbruch(string $marke, array $in): array {
        if (!in_array($in['grund'] ?? null, self::GRUENDE, true)) throw new \InvalidArgumentException('Ungültige Anfrage.');
        self::fehler($in['grund'], ['marke' => $marke]);
        return ['ok' => true];
    }
    /** Derselbe Grund noch einmal schreibt nichts. */
    public static function fehler(string $grund, array $dazu, string $was = 'sicherung'): void {
        $f = Einst::lesen($was . '.fehler');
        if (is_array($f) && $f['grund'] === $grund && array_intersect_key($f, $dazu) == $dazu) return;
        Einst::setzen($was . '.fehler', ['grund' => $grund, 'zeit' => Quartal::jetzt()] + $dazu);
    }
}
