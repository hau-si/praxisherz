<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Alle Knöpfe des Moduls (POST /kalender/aktion, Feld „aktion“) mit ihrem Recht. Jede Aktion meldet [Text, Ziel innerhalb des Moduls]; Fehler kommen als
 * InvalidArgumentException oder Belegt mit einer Meldung für das Team.
 */
final class Aktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['vergeben' => 'kalender', 'verlegen' => 'kalender', 'absagen' => 'kalender', 'zurueckholen' => 'kalender', 'stand' => 'kalender', 'stand-zurueck' => 'kalender', 'angaben' => 'kalender', 'sms' => 'kalender', 'zettel' => 'kalender', 'zettel-alle' => 'kalender', 'rueckgaengig' => 'kalender', 'tag-sperren' => 'kalender', 'tag-freigeben' => 'kalender', 'zeit-sperren' => 'kalender', 'zeit-freigeben' => 'kalender',
        'art-speichern' => 'einstellen', 'zeiten-speichern' => 'einstellen', 'anlass-speichern' => 'einstellen', 'anlass-loeschen' => 'einstellen', 'aufbewahrung' => 'einstellen',
        'verzug' => 'kalender', 'verzug-sms' => 'kalender', 'online-anhalten' => 'kalender', 'online-weiter' => 'kalender', 'klaeren-erledigt' => 'kalender', 'klaeren-frei' => 'kalender', 'online-speichern' => 'einstellen', 'online-geprueft' => 'einstellen', 'sicherung-geprueft' => 'einstellen', 'schalter' => 'einstellen', 'online-zuruecknehmen' => 'einstellen', 'woerter-ergaenzen' => 'einstellen', 'woerter-entfernen' => 'einstellen'];

    /**
     * Eigene Klassen mit weiteren Knöpfen, jede mit RECHTE, RUECK, tun(), zurueck(), rueckgaengig(), nachVergeben() und nachAbsagen(). Das Recht ist schon geprüft, wenn tun() dran ist.
     * Eine Aktion steht nur an einer Stelle (tests/aufbau.php).
     * @var list<class-string>
     */
    public const EIGENE = [ErinnerungAktionen::class, ZeitenAktionen::class, BuchungAktionen::class, AusfallAktionen::class, MenueAktionen::class, RegelnAktionen::class, WartelisteAktionen::class, WartendeAktionen::class, ErinnerungsanrufAktionen::class, RecallAktionen::class, EinladungAktionen::class, KlaerungAktionen::class, LaborAktionen::class, AkteAktionen::class];

    /** Nötiges Recht, '' = diese Aktion gibt es nicht */
    public static function recht(string $aktion): string { return self::RECHTE[$aktion] ?? (($c = self::eigene($aktion)) !== null ? $c::RECHTE[$aktion] : ''); }

    /** @return class-string|null eigene Klasse, der diese Aktion gehört */
    private static function eigene(string $aktion): ?string {
        foreach (self::EIGENE as $c) if (isset($c::RECHTE[$aktion])) return $c;
        return null;
    }

    /** nachVergeben() oder nachAbsagen() aller eigenen Klassen. Der Termin steht dann schon: Was dort nicht geht, sagt die Meldung. */
    public static function danach(string $wann, \PraxisherzModul $k, array $in, int $termin, string $wer): string {
        $o = [];
        foreach (self::EIGENE as $c) try { $o[] = $c::$wann($k, $in, $termin, $wer); } catch (\InvalidArgumentException $e) { $o[] = $e->getMessage(); }
        return implode(' ', array_filter($o));
    }

    /** Wer sagt den Termin ab? Feld „von“ im Formular „Absagen“; ohne Angabe der Patient. */
    public static function vonPraxis(array $in): bool { return ($in['von'] ?? '') === 'praxis'; }

    /** @param array<string,mixed> $in @return array{0:string, 1:string, 2?:bool} Meldung, Ziel, true = nur zum Teil gelungen: Die Meldung steht dann als Warnung da */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $e = self::ausfuehren($k, $in, $login, $wer);
        // Was durch den Klick dazukam oder jetzt geht: Fragebogen zum Termin, Absage und Zuordnung an das Modul Fragebogen. Scheitert es, holt es die Pflege nach
        try { Terminbogen::nachholen($k); } catch (\Throwable $x) { error_log('kalender fragebogen: ' . get_class($x) . ' ' . basename($x->getFile()) . ':' . $x->getLine()); }
        return $e;
    }

    /** @param array<string,mixed> $in @return array{0:string, 1:string} */
    private static function ausfuehren(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $aktion = is_string($in['aktion'] ?? null) ? $in['aktion'] : '';
        if (self::recht($aktion) === '') throw new \InvalidArgumentException('Unbekannte Aktion.');
        if (!$k->recht(self::recht($aktion))) throw new \InvalidArgumentException('Dafür fehlt das Recht.');
        if (($c = self::eigene($aktion)) !== null) return $c::tun($k, $in, $login, $wer);
        $id = is_scalar($in['id'] ?? null) ? (int)$in['id'] : 0;
        $text = static fn(string $f): string => is_string($in[$f] ?? null) ? $in[$f] : '';
        $tag = static fn(int $t): string => '/?tag=' . (string)(Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$t])['tag'] ?? Zeit::heute()) . '&id=' . $t;
        $heim = $text('zurueck') === 'einstellungen' ? '/einstellungen#online' : '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute());
        // Seite, von der ein Knopf kam, den es in Tag, Woche und Einstellungen gibt
        $seite = static fn(string $am): string => match ($text('seite')) { 'woche' => '/woche?tag=' . $am, 'einstellungen' => '/einstellungen#gesperrt', 'telefonliste' => '/telefonliste', 'warteliste' => '/warteliste', default => '/?tag=' . $am };
        switch ($aktion) {
            case 'vergeben':
                if (is_array($in['mehr'] ?? null)) return Mehrere::vergeben($k, $in, $login, $wer);      // Feld mehr[] = mehrere Zeiten; ein einzelnes „mehr“ heißt trotz Rückfrage
                // Aus dem Telefon über „Andere Zeit“: Der Patient steht fest, der Termin gehört zum Anliegen
                $e = $text('vorgang') !== '' ? Anliegen::ausFormular($k, $in, $login, $wer) : Termine::vergeben($k, $in, $wer);
                if (!$e['neu']) return ['Dieser Termin steht schon in der Liste.', $tag($e['id'])];
                $nummer = self::nummer($k, $in, $e['id'], $wer);                                      // zuerst: Danach gilt sie als hinterlegt, und die SMS darf den Hinweissatz nennen
                [$n, $dazu] = self::sms($k, $in, $e['id'], 'neu', $wer);
                Rueckgaengig::merken($login, 'vergeben', [$e['id']], $n);
                return [implode(' ', array_filter(['Termin vergeben.', $nummer, $dazu, self::zettel($k, $in, $e['id'], $wer), self::danach('nachVergeben', $k, $in, $e['id'], $wer), ...$e['hinweise']])), $tag($e['id'])];
            case 'verlegen':
                if ($text('ab_hier') === '1') return Mehrere::verlegen($k, $id, $in, $login, $wer);
                $e = Termine::verlegen($k, $id, $in, $wer);
                [$n, $dazu] = self::sms($k, $in, $e['id'], 'verlegt', $wer);
                Rueckgaengig::merken($login, 'verlegen', [$e['id']], $n);
                return [implode(' ', array_filter(['Termin verlegt.', $dazu, self::zettel($k, $in, $e['id'], $wer), ...$e['hinweise']])), $tag($e['id'])];
            case 'absagen':
                if ($text('ab_hier') === '1') return Mehrere::absagen($k, $id, $in, $login, $wer);
                Termine::absagen($k, $id, $wer, is_scalar($in['fassung'] ?? null) && $in['fassung'] !== '' ? (int)$in['fassung'] : null, self::vonPraxis($in) ? 'abgesagt' : Termine::WUNSCH);
                [$n, $dazu] = Absage::einzeln($k, $in, $id, $wer) ?? self::sms($k, $in, $id, 'absage', $wer);
                Rueckgaengig::merken($login, 'absagen', [$id], $n);
                return [implode(' ', array_filter(['Termin abgesagt.', $dazu, self::danach('nachAbsagen', $k, $in, $id, $wer)])), $tag($id)];
            case 'tag-sperren': case 'tag-freigeben':
                $am = Zeit::tag($in['tag'] ?? null) ?? throw new \InvalidArgumentException('Bitte den Tag angeben.');
                Tagessperre::setzen($am, $aktion === 'tag-sperren', $wer);
                return [$aktion === 'tag-sperren' ? 'Der Tag ist für neue Termine gesperrt.' : 'Der Tag ist wieder offen für neue Termine.', '/?tag=' . $am];
            case 'zeit-sperren':
                $s = Zeitsperre::setzen($in, $wer, Oeffnung::paket($k));
                if ($s['neu']) Rueckgaengig::merken($login, 'zeit-sperren', [], [], '', $s['id']);
                return [$s['neu'] ? 'Zeit gesperrt.' : 'Diese Zeit ist schon gesperrt.', $seite((string)Zeit::tag($in['tag'] ?? null))];
            case 'zeit-freigeben':
                $am = $text('wie') === 'einmal' ? Zeit::tag($in['tag'] ?? null) ?? throw new \InvalidArgumentException('Bitte den Tag angeben.') : '';
                Rueckgaengig::merken($login, 'zeit-freigeben', [], [], Zeitsperre::freigeben($id, $am), $id);
                return ['Zeit freigegeben.', $seite(Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute())];
            case 'zurueckholen': Termine::zurueckholen($k, $id, $wer, !empty($in['einschieben'])); return ['Termin zurückgeholt. Bitte den Patienten informieren.', $tag($id)];
            case 'stand':
                Termine::stand($k, $id, $text('stand'), $wer);
                if ($text('stand') === 'da') OffeneZiffern::melden($k, $id, $_SERVER);
                return ['', $tag($id)];
            case 'stand-zurueck': Termine::standZurueck($k, $id, $wer); return ['', $tag($id)];
            case 'angaben':
                $hinweise = Termine::angabenAendern($k, $id, $in, $wer);
                return [implode(' ', array_filter(['Angaben gespeichert.', self::nummer($k, $in, $id, $wer), ...$hinweise])), $tag($id)];
            case 'sms':
                Nachricht::abgleichen($k);                                                           // ist die vorige schon hinaus?
                $art = (Termine::eins($k, $id)['stand'] ?? '') === 'abgesagt' ? 'absage' : 'neu';
                Nachricht::senden($k, $id, $art, $wer, $in['fremd'] ?? '', !empty($in['nochmal']), false, $in['anders'] ?? '');
                return ['SMS wird verschickt.', $tag($id)];
            case 'zettel': return [Bon::einer($k, $id, $wer, !empty($in['nochmal']))[1], $tag($id)];
            case 'zettel-alle': return [Bon::alleZu($k, $id, $wer, !empty($in['nochmal']))[1], $tag($id)];
            case 'rueckgaengig': return [Rueckgaengig::ausfuehren($k, $id, $login, $wer), $seite(Zeit::tag($text('zurueck')) ?? Zeit::heute())];
            case 'art-speichern':
                if (array_key_exists('luft', $in)) $in['luft'] = empty($in['luft_an']) ? '0' : $in['luft'];
                $a = Terminarten::speichern($k, $text('art'), array_diff_key($in, ['aktion' => 1, 'art' => 1])); return ['Terminart gespeichert. Vergebene Termine behalten Uhrzeit und Länge.', self::artSeite($a, $in)];
            case 'zeiten-speichern':
                $h = trim($text('hoechstens'));
                Terminarten::zeitenSpeichern($k, $text('art'), is_array($in['zeit'] ?? null) ? $in['zeit'] : [], $h === '' ? null : (ctype_digit($h) ? (int)$h : 0), $wer);
                return ['Zeiten gespeichert.' . (($n = count(Termine::klaeren($k))) ? ' Bitte klären: ' . $n . ' vergebene Termine passen nicht mehr dazu.' : ''), self::artSeite($text('art'), $in)];
            case 'anlass-speichern':
                $a = Terminarten::anliegenSpeichern($id, $in);
                if (is_string($in['woerter'] ?? null)) Woerter::anlassSpeichern($a, $in['woerter']);
                Online::schritt($k);
                return ['Anlass gespeichert.', '/einstellungen#anlaesse'];
            case 'anlass-loeschen': return [Terminarten::anliegenLoeschen($id) ? 'Anlass gelöscht.' : 'Der Anlass steht noch an einem Termin und ist deshalb nur ausgeschaltet.', '/einstellungen#anlaesse'];
            case 'aufbewahrung': Pflege::tageSpeichern($in['tage'] ?? null); return ['Löschfrist gespeichert.', '/einstellungen#aufbewahrung'];
            case 'online-anhalten': Online::anhalten($k, $wer); return ['Online-Buchung angehalten.', $heim];
            case 'online-weiter': case 'online-geprueft': Online::weiter($k, $aktion === 'online-geprueft'); return ['Online-Buchung läuft wieder.', $heim];
            case 'sicherung-geprueft': Sicherungshalt::bestaetigen($k); return ['Der Versand von selbst läuft wieder. Fällige Erinnerungen werden nicht nachgeholt.', $text('zurueck') === 'einstellungen' ? '/einstellungen' : '/'];
            case 'online-zuruecknehmen': return [Online::zuruecknehmen($k, $wer) . ' Zeiten zurückgenommen. Die Online-Buchung ist angehalten.', '/einstellungen#online'];
            case 'online-speichern': return [Online::speichern($k, $text('art'), $in, $wer), '/einstellungen#online'];
            case 'verzug':                                                                           // minuten = 0: aufgeholt
                $n = Verzug::setzen($k, ctype_digit($text('minuten')) ? (int)$text('minuten') : -1, $wer);
                return [$n ? ($n === 1 ? 'Eine SMS wurde' : $n . ' SMS wurden') . ' noch angehalten.' : '', '/'];      // sonst sagt es der Streifen selbst
            case 'verzug-sms':
                $e = Verzug::informieren($k, (int)$text('minuten'), array_filter(explode(',', $text('ids')), 'ctype_digit'), $wer);
                if (!$e['nachrichten']) throw new \InvalidArgumentException($e['ohne'] ? 'Die SMS gingen nicht hinaus. Bitte anrufen.' : 'Diese Patienten sind schon informiert, da oder abgesagt. Es ging keine SMS hinaus.');
                Rueckgaengig::merken($login, 'verzug-sms', $e['termine'], $e['nachrichten']);
                return ['', '/'];
            case 'schalter':
                $an = !empty($in['an']);
                if (str_starts_with($text('was'), 'anzeige-')) { Mitanzeige::setzen($text('was'), $an); return [$an ? 'Eingeschaltet.' : 'Ausgeschaltet.', '/einstellungen#anzeige']; }
                match ($text('was')) { 'absagelink' => Absagelink::setzen($an), 'verzug' => Verzug::einschalten($an), 'bogen_online', 'labor_erinnern' => Speicher::setzen($text('was'), $an ? '1' : '0'), default => throw new \InvalidArgumentException('Unbekannter Schalter.') };
                return [$an ? 'Eingeschaltet.' : 'Ausgeschaltet.', '/einstellungen#' . ($text('was') === 'bogen_online' ? 'anlaesse' : $text('was'))];
            case 'klaeren-erledigt': Klaeren::erledigt($id, $wer); return ['', $heim];
            case 'klaeren-frei': Klaeren::freigeben($k, $id, $wer); return ['Die Zeit ist wieder frei.', $heim];
            case 'woerter-ergaenzen': case 'woerter-entfernen':
                $n = $aktion === 'woerter-ergaenzen' ? Woerter::ergaenzen($text('liste'), $text('woerter'), $wer) : Woerter::entfernen($text('liste'), $text('wort'), $wer);
                Online::schritt($k);
                return [$n > 0 ? ($n === 1 ? 'Ein Wort ergänzt.' : $n . ' Wörter ergänzt.') : ($n < 0 ? 'Wort entfernt.' : 'Das steht schon in der Liste.'), '/einstellungen#woerter'];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Einstellungen dieser Terminart; kam das Formular aus einer Zeile unter „Mehr zu dieser Terminart“ (Feld mehr), steht sie wieder offen da. */
    public static function artSeite(string $art, array $in): string {
        $mehr = is_string($in['mehr'] ?? null) && preg_match('/^[a-z]{1,20}$/D', $in['mehr']) ? $in['mehr'] : '';
        return '/einstellungen?art=' . $art . ($mehr === '' ? '#zeiten' : '&mehr=' . $mehr . '#' . $mehr);
    }

    /** Wohin nach einem Fehler: zurück auf die Seite, von der das Formular kam ('' = Tagesliste oder Einstellungen). Ist die Zeit vergeben, bietet sie den passenden Weg an. */
    public static function zurueck(array $in, \Throwable $e): string {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $id = ctype_digit($f('id')) ? (int)$f('id') : 0;
        if (($c = self::eigene($f('aktion'))) !== null) return $c::zurueck($in, $e);
        // Das Formular steht wieder offen da; was eingetippt war, trägt die Basis nach einem Fehler selbst wieder ein
        if ($f('aktion') === 'zeit-sperren') return '/?tag=' . (Zeit::tag($f('tag')) ?? Zeit::heute()) . '&sperren=1' . ($f('seite') === 'woche' ? '&seite=woche' : '') . '#sperren';
        if ($f('aktion') === 'zeit-freigeben' && $f('seite') !== '') return $f('seite') === 'woche' ? '/woche?tag=' . (Zeit::tag($f('von_tag')) ?? Zeit::heute()) : '/einstellungen#gesperrt';
        $belegt = $e instanceof Belegt ? $e : null;
        if ($f('aktion') === 'zurueckholen' && $belegt && $id) return '/?tag=' . (Zeit::tag($f('von_tag')) ?? Zeit::heute()) . '&nochmal=' . $id;
        if ($f('aktion') === 'zeiten-speichern' && ctype_digit($f('zeile')) && preg_match('/^[a-z0-9]{1,30}$/D', $f('art'))) return '/einstellungen?art=' . $f('art') . '&zeile=' . $f('zeile') . '#zeile';
        if (in_array($f('aktion'), ['art-speichern', 'zeiten-speichern'], true) && preg_match('/^[a-z0-9]{1,30}$/D', $f('art'))) return self::artSeite($f('art'), $in);
        if ($f('aktion') === 'art-speichern') return '/einstellungen?art=neu#zeiten';
        if (str_starts_with($f('aktion'), 'online-') && $f('von_tag') === '') return '/einstellungen#online';
        if (str_starts_with($f('aktion'), 'woerter-')) return '/einstellungen#woerter';
        if (str_starts_with($f('aktion'), 'anlass-')) return '/einstellungen#anlaesse';
        $beginn = ctype_digit($f('beginn')) && strlen($f('beginn')) < 12 ? (int)$f('beginn') : 0;
        if (!$beginn && ($tag = Zeit::tag($f('tag'))) !== null && preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/D', trim($f('uhr')), $m)) $beginn = (int)Zeit::punkt($tag, (int)$m[1] * 60 + (int)$m[2]);
        $liste = $f('aktion') === 'vergeben' ? Mehrere::adresse($in) : '';
        $mehr = $liste . ($beginn ? '&beginn=' . $beginn : '') . ($belegt && ($belegt->mehr || $belegt->einschieben) ? '&trotz=' . ($belegt->mehr ? 'mehr' : 'einschieben') : '');
        if (ctype_digit($f('bei')) && strlen($f('bei')) < 9) $mehr .= '&bei=' . $f('bei');
        return match ($f('von_seite')) {
            'vergeben' => '/vergeben?art=' . rawurlencode(mb_substr($f('terminart'), 0, 30)) . $mehr . (ctype_digit($f('anlass_wahl')) ? '&anlass=' . (int)$f('anlass_wahl') : '') . (preg_match('/^[0-9a-f]{32}$/D', $f('vorgang')) ? '&vorgang=' . $f('vorgang') : '') . (preg_match(RecallTermin::VERWEIS, $f('recall')) ? '&recall=' . $f('recall') : '') . (preg_match(RecallTermin::FUER, $f('recall_fuer')) ? '&fuer=' . $f('recall_fuer') : ''),
            'verlegen' => $id ? '/verlegen?id=' . $id . $mehr : '',
            'angaben' => $id ? '/angaben?id=' . $id : '',
            // Schnellleiste: Fehlt die Nummer für den Anruf, steht das Feld auf der ganzen Seite
            default => $f('aktion') === 'vergeben' && Anruf::istAnruf((array)Terminarten::eine($f('terminart'))) ? '/vergeben?art=' . $f('terminart') . $mehr : '',
        };
    }

    /** Haken „Nummer stimmt, beim Patienten eintragen“ (Feld stimmt = die gezeigte Nummer): nur, wenn sie auch am Termin steht. @return string Meldung, '' = nichts zu tun */
    public static function nummer(\PraxisherzModul $k, array $in, int $id, string $wer): string {
        $n = is_string($in['stimmt'] ?? null) ? \PraxisherzModul::handy($in['stimmt']) : '';
        $t = $n !== '' ? Termine::eins($k, $id) : null;
        return $t && $t['handy'] === $n ? Kontakt::bestaetigen($t['patient'], $n, $wer) : '';
    }

    /** Haken „Zettel“: Druckt der Bondrucker nicht, steht der Termin trotzdem. */
    private static function zettel(\PraxisherzModul $k, array $in, int $id, string $wer): string { return !empty($in['zettel']) ? Bon::drucken($k, $id, $wer) : ''; }

    /** SMS nach einem Schritt, der schon getan ist: Geht sie nicht, sagt das die Meldung. @return array{0:list<int>, 1:string} */
    private static function sms(\PraxisherzModul $k, array $in, int $id, string $art, string $wer): array {
        if (empty($in['sms'])) return [[], ''];
        try { return [[Nachricht::senden($k, $id, $art, $wer, $in['fremd'] ?? '', false, false, $in['anders'] ?? '')], '']; }
        catch (\InvalidArgumentException $e) { return [[], 'Keine SMS: ' . $e->getMessage()]; }
    }
}
