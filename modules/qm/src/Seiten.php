<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Weiche für die Seiten neben Handbuch, Rückmeldungen, Besprechung und Kühlschrank: Anhänge (roh), Aktionen der Formulare, Ausdrucke und Seiten.
 * Aufgerufen aus public/index.php, nachdem dort Anmeldung, Herkunft und CSRF-Marke geprüft sind.
 */
final class Seiten {
    /** Pfad → Recht zum Öffnen ('' = alle mit Zugang zum QM). */
    public const PFADE = ['/notfall' => '', '/gefaehrdung' => '', '/gefaehrdung/druck' => '',
        '/brett' => '', '/diskussion' => '', '/wissen' => '', '/wissen/markierungen' => '', '/wissen/markierungen/druck' => ''];

    private static function id(array $p, string $feld): int { return is_string($p[$feld] ?? null) && ctype_digit($p[$feld]) && strlen($p[$feld]) < 12 ? (int)$p[$feld] : 0; }

    // ---- Anhänge ------------------------------------------------------------------------------------------------------------

    /** Darf die Person an diesen Eintrag Dateien hängen (bzw. sie wieder löschen)? null = den Eintrag gibt es nicht. */
    private static function anhangDarf(string $art, int $bezug, array $r, string $login, bool $loeschen = false): ?bool {
        switch ($art) {
            case 'brett': $b = Brett::eine($bezug); return $b ? $r['vorlegen'] || Brett::eigener($b, $login) : null;
            case 'diskussion': $d = Diskussion::eine($bezug); return $d ? $d['stand'] === 'offen' && (!$loeschen || Diskussion::leitet($d, $login, $r['vorlegen'])) : null;
            case 'markierung': return Wissen::markierung($bezug) ? $r['schreiben'] : null;
            default: return null;
        }
    }

    /** Darf die Person den Anhang ansehen? */
    private static function anhangSehen(array $d, array $r, string $login): bool {
        if ($d['art'] === 'brett') return ($b = Brett::eine((int)$d['bezug'])) && Brett::sichtbar($b, $login, $r['vorlegen']);
        return true;
    }

    /** Ein Anhang ausliefern: /datei/<nr>. */
    public static function datei(int $id, array $r, array $wer): never {
        $d = Dateien::eine($id);
        if (!$d || !self::anhangSehen($d, $r, $wer['login'])) { http_response_code(404); echo 'Datei nicht gefunden.'; exit; }
        Dateien::senden($d, (string)($_SERVER['HTTP_RANGE'] ?? ''));
    }

    /** Teil eines Anhangs annehmen: /datei/hochladen, roher Körper, Angaben in Kopfzeilen. @return array Antwort als JSON */
    public static function hochladen(string $bytes, array $kopf, array $r, array $wer): array {
        $art = (string)($kopf['HTTP_X_QM_ART'] ?? '');
        $bezug = (int)($kopf['HTTP_X_QM_BEZUG'] ?? 0);
        $darf = self::anhangDarf($art, $bezug, $r, $wer['login']);
        if ($darf === null) throw new \InvalidArgumentException('Den Eintrag gibt es nicht mehr.');
        if (!$darf) throw new \DomainException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
        return Dateien::teil($bytes, (string)($kopf['HTTP_X_QM_UPLOAD'] ?? ''), (int)($kopf['HTTP_X_QM_AB'] ?? -1), (int)($kopf['HTTP_X_QM_GROESSE'] ?? 0), $art, $bezug, rawurldecode((string)($kopf['HTTP_X_QM_NAME'] ?? '')), $wer);
    }

    // ---- Aktionen -----------------------------------------------------------------------------------------------------------

    /**
     * Aktion eines Formulars ausführen. @param array<string,mixed> $p Eingaben, $r Rechte, $wer angemeldete Person
     * @return ?array{0:string,1:string} Ziel und Meldung; null = diese Aktion gehört nicht hierher
     */
    public static function aktion(string $aktion, array $p, array $r, array $wer, \PraxisherzModul $k): ?array {
        $darf = static fn(bool $b): bool => $b ?: throw new \InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
        $u = Ansicht::u(...);
        $id = static fn(string $feld): int => self::id($p, $feld);
        switch ($aktion) {
            case 'datei-loeschen':
                $d = Dateien::eine($id('datei'));
                $hier = (string)($_SERVER['REQUEST_URI'] ?? $u('/'));
                if ($d) { $darf(self::anhangDarf($d['art'], (int)$d['bezug'], $r, $wer['login'], true) === true); Dateien::loeschen((int)$d['id']); }
                return [str_starts_with($hier, qm_basis() . '/') ? $hier : $u('/'), 'datei-weg'];
            // Schwarzes Brett: schreiben dürfen alle, aushängen wer vorlegen darf
            case 'brett-neu': return [$u('/brett', ['m' => Brett::anlegen($p, $wer, $r['vorlegen'])]), $r['vorlegen'] ? 'brett-haengt' : 'brett-vorschlag'];
            case 'brett-aendern': Brett::aendern($id('m'), $p, $wer['login'], $r['vorlegen']); return [$u('/brett', ['m' => $id('m')]), 'gespeichert'];
            case 'brett-aushaengen': $darf($r['vorlegen']); Brett::aushaengen($id('m'), $wer); return [$u('/brett', ['m' => $id('m')]), 'brett-haengt'];
            case 'brett-abhaengen': $darf($r['vorlegen']); Brett::abhaengen($id('m')); return [$u('/brett', ['m' => $id('m')]), 'brett-ab'];
            case 'brett-loeschen': Brett::loeschen($id('m'), $wer['login'], $r['vorlegen']); return [$u('/brett'), 'brett-weg'];
            case 'brett-gelesen': Brett::gelesen($id('m'), $wer); return [str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), '/brett') ? $u('/brett', ['m' => $id('m')]) : $u('/') . '#brett', 'gelesen'];
            // Diskussionen: mitreden dürfen alle, leiten wer begonnen hat oder vorlegen darf (prüft Diskussion)
            case 'dis-neu': return [$u('/diskussion', ['d' => Diskussion::beginnen($p, $wer)]), 'dis-neu'];
            case 'dis-aendern': Diskussion::aendern($id('d'), $p, $wer['login'], $r['vorlegen']); return [$u('/diskussion', ['d' => $id('d')]), 'gespeichert'];
            case 'dis-schreiben': Diskussion::schreiben($id('d'), $p['text'] ?? '', $wer); return [$u('/diskussion', ['d' => $id('d')]), 'dis-beitrag'];
            case 'dis-beitrag-weg': return [$u('/diskussion', ['d' => Diskussion::beitragWeg($id('b'), $wer['login'], $r['vorlegen'])]), 'dis-beitrag-weg'];
            case 'dis-umfrage': Diskussion::umfrageNeu($id('d'), $p, $wer['login'], $r['vorlegen']); return [$u('/diskussion', ['d' => $id('d')]), 'dis-umfrage'];
            case 'dis-stimme': return [$u('/diskussion', ['d' => Diskussion::stimmen($id('u'), $id('wahl'), $wer)]), 'dis-stimme'];
            case 'dis-umfrage-ende': return [$u('/diskussion', ['d' => Diskussion::umfrageEnde($id('u'), $wer['login'], $r['vorlegen'])]), 'dis-umfrage-ende'];
            case 'dis-abschliessen': Diskussion::abschliessen($id('d'), $p['ergebnis'] ?? '', $wer, $r['vorlegen']); return [$u('/diskussion', ['d' => $id('d')]), 'dis-fertig'];
            case 'dis-oeffnen': Diskussion::oeffnen($id('d'), $wer['login'], $r['vorlegen']); return [$u('/diskussion', ['d' => $id('d')]), 'bs-offen'];
            case 'dis-loeschen': Diskussion::loeschen($id('d'), $wer['login'], $r['vorlegen']); return [$u('/diskussion'), 'dis-weg'];
            case 'dis-besprechung': return [$u('/diskussion', ['d' => $id('d')]), Diskussion::indieBesprechung($id('d'), $wer) ? 'bs-thema' : 'dis-schon'];
            case 'dis-dokument': $darf($r['schreiben']); return [$u('/dokument/' . Diskussion::alsDokument($id('d'), $wer), ['bearbeiten' => '1']), 'angelegt'];
            // Gefährdungsbeurteilung (Rechte prüft Gefaehrdung je Beurteilung, weil Personenbezogenes ein eigenes hat)
            case 'gef-speichern': return [$u('/gefaehrdung', ['g' => Gefaehrdung::speichern($id('g'), $p, $wer, $r)]), 'gespeichert'];
            case 'gef-punkt': Gefaehrdung::punktSpeichern($id('g'), $id('p'), $p, $wer, $r); return [$u('/gefaehrdung', ['g' => $id('g'), 'mehr' => $id('p') === 0 ? '1' : '']), 'gef-punkt'];
            case 'gef-punkt-loeschen': return [$u('/gefaehrdung', ['g' => Gefaehrdung::punktLoeschen($id('p'), $wer, $r)]), 'gef-punkt-weg'];
            case 'gef-massnahme': return [$u('/gefaehrdung', ['g' => Gefaehrdung::massnahme($id('p'), $id('id'), $p, $wer, $r)]) . '#p' . $id('p'), 'massnahme'];
            case 'gef-massnahme-status': return [$u('/gefaehrdung', ['g' => Gefaehrdung::massnahmeStatus($id('p'), $id('id'), ($p['erledigt'] ?? '') === '1', $r)]) . '#p' . $id('p'), ($p['erledigt'] ?? '') === '1' ? 'massnahme-erledigt' : 'massnahme-offen'];
            case 'gef-massnahme-loeschen': return [$u('/gefaehrdung', ['g' => Gefaehrdung::massnahmeLoeschen($id('p'), $id('id'), $r)]) . '#p' . $id('p'), 'massnahme-weg'];
            case 'gef-freigeben': Gefaehrdung::freigeben($id('g'), $p['pruefen'] ?? '', $p['stand'] ?? '', $wer, $r); return [$u('/gefaehrdung', ['g' => $id('g')]), (int)Gefaehrdung::eine($id('g'))['person'] === 1 ? 'gef-frei-person' : 'gef-frei'];
            case 'gef-loeschen': Gefaehrdung::loeschen($id('g'), $r); return [$u('/gefaehrdung'), 'gef-weg'];
            // Einstellungen des Moduls
            case 'qm-einstellung':
                $darf($r['admin']);
                if (($p['was'] ?? '') !== 'vier_augen') throw new \InvalidArgumentException('Unbekannte Einstellung.');
                Kuehl::einstSetzen('vier_augen', ($p['an'] ?? '') === '1' ? '1' : '0');
                return [$u('/') . '#einstellungen', 'einstellung'];
            // Wissen und Markierungen
            case 'wissen-speichern': $darf($r['schreiben']); return [$u('/wissen', ['w' => Wissen::speichern($id('w'), $p, $wer)]), 'gespeichert'];
            case 'wissen-geprueft': $darf($r['schreiben']); Wissen::geprueft($id('w'), $wer); return [$u('/wissen', ['w' => $id('w')]), 'geprueft'];
            case 'wissen-loeschen': $darf($r['schreiben']); Wissen::loeschen($id('w')); return [$u('/wissen'), 'wissen-weg'];
            case 'wissen-dokument': $darf($r['schreiben']); return [$u('/dokument/' . Wissen::alsDokument($id('w'), $wer), ['bearbeiten' => '1']), 'angelegt'];
            case 'markierung-speichern': $darf($r['schreiben']); return [$u('/wissen/markierungen', ['m' => Wissen::markierungSpeichern($id('m'), $p)]), 'gespeichert'];
            case 'markierung-loeschen': $darf($r['schreiben']); Wissen::markierungWeg($id('m')); return [$u('/wissen/markierungen'), 'markierung-weg'];
        }
        return null;
    }

    // ---- Seiten -------------------------------------------------------------------------------------------------------------

    /** Ausdruck ohne Rahmen; null = keine Druckseite. */
    public static function druck(string $seite, array $q, \PraxisherzModul $k): ?string {
        return match ($seite) {
            '/gefaehrdung/druck' => GefaehrdungAnsicht::druck($q, $k->praxis()),
            '/wissen/markierungen/druck' => WissenAnsicht::markierungenDruck($k->praxis()),
            default => null,
        };
    }

    public static function zeigen(string $seite, array $q, string $meldung, \PraxisherzModul $k): string {
        return match ($seite) {
            '/brett' => BrettAnsicht::seite($q, $meldung, Ansicht::$r['vorlegen'] ? $k->personen() : []),
            '/diskussion' => DiskussionAnsicht::seite($q, $meldung),
            '/notfall' => Ansicht::notfall($meldung),
            '/gefaehrdung' => GefaehrdungAnsicht::seite($q, $meldung, $k->personen()),
            '/wissen' => WissenAnsicht::seite($q, $meldung),
            '/wissen/markierungen' => WissenAnsicht::markierungen($q, $meldung),
        };
    }

    /** Beiträge zur Morgenübersicht. @return list<array> */
    public static function hinweise(array $wer, array $r, string $base): array {
        return array_merge(Gefaehrdung::hinweise($r, $base), Brett::hinweise($wer['login'], $r['vorlegen'], $base), $r['schreiben'] ? Wissen::hinweise($base) : []);
    }

    /** Einmal am Tag Abgelaufenes löschen; die Startseite fragt die Hinweise laufend ab, ein eigener Dienst ist nicht nötig. */
    public static function aufraeumen(): void {
        $f = Speicher::ordner('tmp') . '/aufgeraeumt';
        if (is_file($f) && date('Y-m-d', (int)filemtime($f)) === date('Y-m-d')) return;
        Brett::aufraeumen();
        Diskussion::aufraeumen();
        Dateien::aufraeumen();
        @touch($f);
    }
}
