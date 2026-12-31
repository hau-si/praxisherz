<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Weiche für die Seiten neben Handbuch, Rückmeldungen, Besprechung und Kühlschrank: Anhänge (roh), Aktionen der Formulare, Ausdrucke und Seiten.
 * Aufgerufen aus public/index.php, nachdem dort Anmeldung, Herkunft und CSRF-Marke geprüft sind.
 */
final class Seiten {
    /** Pfad → Recht zum Öffnen ('' = alle mit Zugang zum QM). */
    public const PFADE = ['/notfall' => '', '/gefaehrdung' => '', '/gefaehrdung/druck' => '', '/fortbildung' => '', '/fortbildung/einarbeitung' => '', '/fortbildung/stand' => 'fortbildung', '/fortbildung/druck' => 'fortbildung', '/wunde' => '', '/wunde/bearbeiten' => '', '/vorlagen' => '', '/vorlagen/briefe' => '', '/vorlagen/pruefen' => '',
        '/brett' => '', '/teamecke' => '', '/diskussion' => '', '/wissen' => '', '/wissen/markierungen' => '', '/wissen/markierungen/druck' => ''];

    private static function id(array $p, string $feld): int { return is_string($p[$feld] ?? null) && ctype_digit($p[$feld]) && strlen($p[$feld]) < 12 ? (int)$p[$feld] : 0; }

    // ---- Anhänge ------------------------------------------------------------------------------------------------------------

    /** Darf die Person an diesen Eintrag Dateien hängen (bzw. sie wieder löschen)? null = den Eintrag gibt es nicht. */
    private static function anhangDarf(string $art, int $bezug, array $r, string $login, bool $loeschen = false): ?bool {
        switch ($art) {
            case 'brett': $b = Brett::eine($bezug); return $b ? $r['vorlegen'] || Brett::eigener($b, $login) : null;
            case 'diskussion': $d = Diskussion::eine($bezug); return $d ? $d['stand'] === 'offen' && (!$loeschen || Diskussion::leitet($d, $login, $r['vorlegen'])) : null;
            case 'markierung': return Wissen::markierung($bezug) ? $r['schreiben'] : null;
            case 'lektion': return Lektionen::eine($bezug) ? $r['fortbildung'] : null;
            default: return null;
        }
    }

    /** Darf die Person den Anhang ansehen? */
    private static function anhangSehen(array $d, array $r, string $login): bool {
        if ($d['art'] === 'brett') return ($b = Brett::eine((int)$d['bezug'])) && Brett::sichtbar($b, $login, $r['vorlegen']);
        if ($d['art'] === 'lektion') return $r['fortbildung'] || (Lektionen::eine((int)$d['bezug'])['stand'] ?? '') === 'frei';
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

    /** ODT-Dateien: Testseite mit Platzhaltern und die eigenen Vorlagen. */
    public static function odt(string $rel, array $q): never {
        if ($rel === '/vorlagen/odt') {
            $v = is_string($q['v'] ?? null) && ctype_digit($q['v']) ? Vorlagen::eine((int)$q['v']) : null;
            if (!$v || !VorlagenAnsicht::sichtbar($v)) { http_response_code(404); echo 'Vorlage nicht gefunden.'; exit; }
            $name = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', strtr($v['titel'], ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss'])), '-');
            [$bytes, $name] = [Vorlagen::odt($v), ($name !== '' ? $name : 'Vorlage') . ((int)$v['frei_am'] > 0 ? '' : '-Entwurf')];
        } else {
            $g = is_string($q['g'] ?? null) && isset(Platzhalter::GRUPPEN[$q['g']]) ? $q['g'] : '';
            [$bytes, $name] = [Vorlagen::testseite($g), 'T2med-Testseite' . ($g !== '' ? '-' . $g : '')];
        }
        header('Content-Type: application/vnd.oasis.opendocument.text');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-store');
        header('Content-Disposition: attachment; filename="' . $name . '.odt"');
        echo $bytes;
        exit;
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
            // Team-Ecke: mitmachen dürfen alle; Fragen, Ziel und Ziehung das Spaßamt oder wer vorlegen darf; das Spaßamt vergibt, wer vorlegen darf
            case 'team-danke': case 'team-danke-weg': case 'team-freut': case 'team-antwort': case 'team-antwort-weg': case 'team-steck': case 'team-steck-weg': case 'team-amt':
            case 'team-woche': case 'team-raten': case 'team-aufloesen': case 'team-ziehen': case 'team-ziel': case 'team-ziel-ok': case 'team-vorrat': case 'team-vorrat-weg': return self::teamecke($aktion, $p, $r, $wer, $k);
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
            // Interne Fortbildung: Theorie weist jede Person selbst nach, alles andere mit dem Recht „fortbildung“
            case 'lek-theorie': Lektionen::theorie($id('l'), is_array($p['a'] ?? null) ? $p['a'] : [], is_string($p['marke'] ?? null) ? $p['marke'] : '', $wer); return [$u('/fortbildung', ['l' => $id('l')]), 'lek-ok'];
            case 'lek-speichern': $darf($r['fortbildung']); return [$u('/fortbildung', ['l' => Lektionen::speichern($id('l'), $p, $wer)]), 'gespeichert'];
            case 'lek-frei': $darf($r['fortbildung']); Lektionen::freischalten($id('l'), ($p['an'] ?? '') === '1'); return [$u('/fortbildung', ['l' => $id('l')]), ($p['an'] ?? '') === '1' ? 'lek-frei' : 'lek-entwurf'];
            case 'lek-loeschen': $darf($r['fortbildung']); Lektionen::loeschen($id('l')); return [$u('/fortbildung'), 'lek-weg'];
            case 'lek-frage': $darf($r['fortbildung']); Lektionen::frageSpeichern($id('l'), $p); return [$u('/fortbildung', ['l' => $id('l')]), 'gespeichert'];
            case 'lek-frage-weg': $darf($r['fortbildung']); return [$u('/fortbildung', ['l' => Lektionen::frageLoeschen($id('f'))]), 'lek-frage-weg'];
            case 'lek-praxis': $darf($r['fortbildung']); Lektionen::praxis($id('l'), is_string($p['login'] ?? null) ? $p['login'] : '', $k->personen(), $wer); return [$u('/fortbildung', ['l' => $id('l')]), 'lek-praxis'];
            case 'pfad-speichern': $darf($r['fortbildung']); return [$u('/fortbildung/einarbeitung', ['p' => Lesepfade::speichern($id('p'), $p)]), 'gespeichert'];
            case 'pfad-loeschen': $darf($r['fortbildung']); Lesepfade::loeschen($id('p')); return [$u('/fortbildung/einarbeitung'), 'pfad-weg'];
            case 'pfad-schritt':
                $darf($r['fortbildung']);
                // Titel von Entwürfen sieht nur, wer schreibt oder vidiert
                if (!$r['schreiben'] && !$r['vidieren'] && is_string($p['ziel'] ?? null) && preg_match('/^dokument-(\d{1,9})$/D', $p['ziel'], $m) && (!($d = Dokumente::dokument((int)$m[1])) || $d['gueltig'] === null || (int)$d['archiviert'] === 1)) throw new \InvalidArgumentException('Bitte ein Dokument oder eine Lektion wählen.');
                Lesepfade::schrittDazu($id('p'), $p['ziel'] ?? '', $k->personen(), $wer); return [$u('/fortbildung/einarbeitung', ['p' => $id('p')]), 'gespeichert'];
            case 'pfad-hoch': case 'pfad-schritt-weg':
                $darf($r['fortbildung']);
                if (!is_string($p['ziel'] ?? null) || !preg_match('/^(dokument|lektion)-(\d{1,9})$/D', $p['ziel'], $m)) throw new \InvalidArgumentException('Unbekannter Schritt.');
                if ($aktion === 'pfad-hoch') Lesepfade::schrittHoch($id('p'), $m[1], (int)$m[2]); else Lesepfade::schrittWeg($id('p'), $m[1], (int)$m[2]);
                return [$u('/fortbildung/einarbeitung', ['p' => $id('p')]), 'gespeichert'];
            case 'pfad-zuweisen': $darf($r['fortbildung']); Lesepfade::zuweisen($id('p'), is_string($p['login'] ?? null) ? $p['login'] : '', $p['frist'] ?? '', $k->personen(), $wer); return [$u('/fortbildung/einarbeitung', ['p' => $id('p')]), 'pfad-zugewiesen'];
            case 'pfad-nachlegen': $darf($r['fortbildung']); Lesepfade::nachlegen($id('p'), $k->personen(), $wer); return [$u('/fortbildung/einarbeitung', ['p' => $id('p')]), 'vorgelegt'];
            case 'pfad-person-weg': $darf($r['fortbildung']); Lesepfade::personWeg($id('p'), is_string($p['login'] ?? null) ? $p['login'] : ''); return [$u('/fortbildung/einarbeitung', ['p' => $id('p')]), 'pfad-person-weg'];
            // Wundbehandlung: Standard der Praxis pflegen und freigeben
            case 'wunde-speichern': $darf($r['schreiben']); Wunde::speichern($id('a'), $p); return [$u('/wunde/bearbeiten'), 'wunde-geaendert'];
            case 'wunde-warn': $darf($r['schreiben']); Wunde::warnSpeichern($p['text'] ?? '', $p['vorher'] ?? null); return [$u('/wunde/bearbeiten'), 'wunde-geaendert'];
            case 'wunde-loeschen': $darf($r['schreiben']); Wunde::loeschen($id('a')); return [$u('/wunde/bearbeiten'), 'wunde-geaendert'];
            case 'wunde-lieferbar': $darf($r['schreiben']); Wunde::lieferbar($id('a'), ($p['an'] ?? '') === '1'); return [$u('/wunde/bearbeiten'), 'gespeichert'];
            case 'wunde-frei': $darf($r['vidieren']); Wunde::freigeben($p['stand'] ?? '', $wer); return [$u('/wunde/bearbeiten'), 'gef-frei-person'];
            // T2med-Vorlagen: bauen, wer schreibt; freigeben, wer vidiert
            case 'vorl-neu': $darf($r['schreiben']); return [$u('/vorlagen/briefe', ['v' => Vorlagen::anlegen($p, $wer), 'aendern' => '1']), 'vorl-neu'];
            case 'vorl-speichern': $darf($r['schreiben']); Vorlagen::speichern($id('v'), $p, $wer); return [$u('/vorlagen/briefe', ['v' => $id('v'), 'aendern' => ($p['tun'] ?? '') === 'fertig' ? '' : '1']), 'gespeichert'];
            case 'vorl-frei': $darf($r['vidieren']); Vorlagen::freigeben($id('v'), $p['stand'] ?? '', $wer); return [$u('/vorlagen/briefe', ['v' => $id('v')]), 'gef-frei-person'];
            case 'vorl-loeschen': $darf($r['schreiben']); Vorlagen::loeschen($id('v')); return [$u('/vorlagen/briefe'), 'vorl-weg'];
            // Einstellungen des Moduls
            case 'qm-einstellung':
                $darf($r['admin']);
                if (!in_array($was = $p['was'] ?? '', ['vier_augen', 'wunde_an', 'team_an'], true)) throw new \InvalidArgumentException('Unbekannte Einstellung.');
                Kuehl::einstSetzen($was, ($p['an'] ?? '') === '1' ? '1' : '0');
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

    /** @return array{0:string,1:string} */
    private static function teamecke(string $aktion, array $p, array $r, array $wer, \PraxisherzModul $k): array {
        if (!Teamecke::an()) throw new \InvalidArgumentException('Die Team-Ecke ist ausgeschaltet.');
        $id = self::id($p, 'id');
        $zu = static fn(string $anker): string => Ansicht::u('/teamecke') . '#' . $anker;
        if (in_array($aktion, ['team-woche', 'team-raten', 'team-aufloesen', 'team-ziehen', 'team-ziel', 'team-ziel-ok', 'team-vorrat', 'team-vorrat-weg'], true) && !Teamecke::leitet($wer['login'], $r['vorlegen'])) throw new \InvalidArgumentException('Das macht das Spaßamt oder wer Dokumente vorlegen darf.');
        switch ($aktion) {
            case 'team-danke': Teamecke::danken($p, $k->personen(), $wer); return [$zu('danke'), 'team-danke'];
            case 'team-freut': Teamecke::freut($id, $wer['login']); return [str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), '/teamecke') ? $zu('danke') : Ansicht::u('/') . '#team', 'gespeichert'];
            case 'team-danke-weg': Teamecke::dankeWeg($id, $wer['login'], $r['vorlegen']); return [$zu('danke'), 'team-weg'];
            case 'team-antwort': Teamecke::antworten($id, $p['text'] ?? '', $wer); return [str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), '/teamecke') ? $zu(Teamecke::art($id) === 'woche' ? 'woche' : 'raten') : Ansicht::u('/') . '#team', 'team-antwort'];
            case 'team-antwort-weg': Teamecke::antwortWeg($id, $p['login'] ?? '', $wer['login'], $r['vorlegen']); return [$zu('woche'), 'team-weg'];
            case 'team-steck': Teamecke::steckSpeichern($p, $wer); return [$zu('steckbriefe'), 'gespeichert'];
            case 'team-steck-weg': Teamecke::steckWeg($p['login'] ?? '', $wer['login'], $r['vorlegen']); return [$zu('steckbriefe'), 'team-weg'];
            case 'team-amt':
                if (!$r['vorlegen']) throw new \InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
                Teamecke::amtSetzen($p, $k->personen()); return [Ansicht::u('/teamecke'), 'gespeichert'];
            case 'team-woche': Teamecke::wocheNeu($p, $wer); return [$zu('woche'), 'team-frage'];
            case 'team-raten': Teamecke::ratenNeu($p, $wer); return [$zu('raten'), 'team-frage'];
            case 'team-aufloesen': return [$zu('raten'), Teamecke::aufloesen($id, $p['loesung'] ?? '') !== '' ? 'team-geloest' : 'team-niemand'];
            case 'team-ziehen': Teamecke::ziehen(count($k->personen())); return [$zu('held'), 'team-gezogen'];
            case 'team-ziel': Teamecke::zielNeu($p); return [$zu('ziel'), 'gespeichert'];
            case 'team-ziel-ok': Teamecke::zielGeschafft($id); return [$zu('ziel'), 'team-ziel-ok'];
            case 'team-vorrat': Teamecke::vorratNeu($p); return [$zu('vorrat'), 'gespeichert'];
            default: Teamecke::vorratWeg($id); return [$zu('vorrat'), 'team-weg'];
        }
    }

    // ---- Seiten -------------------------------------------------------------------------------------------------------------

    /** Ausdruck ohne Rahmen; null = keine Druckseite. */
    public static function druck(string $seite, array $q, \PraxisherzModul $k): ?string {
        return match ($seite) {
            '/fortbildung/druck' => LernAnsicht::druck($k->personen(), $k->praxis()),
            '/gefaehrdung/druck' => GefaehrdungAnsicht::druck($q, $k->praxis()),
            '/wissen/markierungen/druck' => WissenAnsicht::markierungenDruck($k->praxis()),
            default => null,
        };
    }

    public static function zeigen(string $seite, array $q, string $meldung, \PraxisherzModul $k): string {
        return match ($seite) {
            '/brett' => BrettAnsicht::seite($q, $meldung, Ansicht::$r['vorlegen'] ? $k->personen() : []),
            '/teamecke' => TeameckeAnsicht::seite($meldung, $k->personen()),
            '/diskussion' => DiskussionAnsicht::seite($q, $meldung),
            '/notfall' => Ansicht::notfall($meldung),
            '/fortbildung' => LernAnsicht::lektionen($q, $meldung, $k->personen()),
            '/fortbildung/einarbeitung' => LernAnsicht::einarbeitung($q, $meldung, $k->personen()),
            '/fortbildung/stand' => LernAnsicht::stand($meldung, $k->personen()),
            '/vorlagen' => VorlagenAnsicht::platzhalter($q, $meldung),
            '/vorlagen/briefe' => VorlagenAnsicht::briefe($q, $meldung),
            '/vorlagen/pruefen' => VorlagenAnsicht::pruefen($meldung),
            '/wunde' => WundeAnsicht::seite($meldung),
            '/wunde/bearbeiten' => WundeAnsicht::bearbeiten($q, $meldung),
            '/gefaehrdung' => GefaehrdungAnsicht::seite($q, $meldung, $k->personen()),
            '/wissen' => WissenAnsicht::seite($q, $meldung),
            '/wissen/markierungen' => WissenAnsicht::markierungen($q, $meldung),
        };
    }

    /** Beiträge zur Morgenübersicht. @return list<array> */
    public static function hinweise(array $wer, array $r, string $base): array {
        return array_merge(Gefaehrdung::hinweise($r, $base), Lektionen::hinweise($wer['login'], $base), Brett::hinweise($wer['login'], $r['vorlegen'], $base), Teamecke::hinweise($wer['login'], $r['vorlegen'], $base), $r['schreiben'] ? Wissen::hinweise($base) : []);
    }

    /** Einmal am Tag Abgelaufenes löschen; die Startseite fragt die Hinweise laufend ab, ein eigener Dienst ist nicht nötig. */
    public static function aufraeumen(): void {
        $f = Speicher::ordner('tmp') . '/aufgeraeumt';
        if (is_file($f) && date('Y-m-d', (int)filemtime($f)) === date('Y-m-d')) return;
        Brett::aufraeumen();
        Teamecke::aufraeumen();
        Diskussion::aufraeumen();
        Lektionen::aufraeumen();
        Dateien::aufraeumen();
        @touch($f);
    }
}
