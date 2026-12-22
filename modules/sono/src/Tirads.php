<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * EU-TIRADS-Rechner für Schilddrüsenknoten. Rechnet nur auf dem Server und schreibt nie von selbst in den Befund:
 * Stufe und Vorschlag gelten erst nach „Übernehmen“ (Studien::befundSpeichern) und nur, solange die Angaben dasselbe Ergebnis liefern.
 * Quelle der Vorgabe: EU-TIRADS 2017 (Stufen), ETA-Leitlinie 2023 (Größen und Abstände) – nach den Angaben im Auftrag der Praxis,
 * nicht am Wortlaut der Originale geprüft; deshalb Vorgabe aus und Einschalten nur mit „fachlich geprüft“.
 */
final class Tirads {
    public const FASSUNG = '1';
    public const QUELLE = 'EU-TIRADS 2017, ETA 2023';
    /** Zustimmung eines Admins, einmal für die Praxis (Wunsch des Nutzers 22.12.2026): Ohne sie rechnet Sono nicht. */
    public const TEST = 'Der TIRADS-Rechner ist kein geprüftes und zugelassenes Medizinprodukt. Er darf nur zu Testzwecken benutzt werden. Stufe und Vorschlag sind keine Grundlage für Diagnose oder Behandlung.';
    /** Größen in mm, Abstände [von, bis, J|M]. Vergleich: 2 bis g2 einschließlich; 3 unter g3a, bis g3b einschließlich; 4 bis g4; 5 bis g5 einschließlich. */
    public const VORGABE = ['g2' => 10, 'g3a' => 10, 'g3b' => 20, 'g4' => 15, 'g5' => 10, 'i2' => [3, 5, 'J'], 'i3' => [3, 5, 'J'], 'i4' => [1, 1, 'J'], 'i5' => [6, 12, 'M'], 'ifnp' => [3, 5, 'J']];
    public const NAMEN = ['g2' => 'Stufe 2: ohne Kontrolle bis', 'g3a' => 'Stufe 3: ohne Kontrolle unter', 'g3b' => 'Stufe 3: Punktion über', 'g4' => 'Stufe 4: Punktion über', 'g5' => 'Stufe 5: Punktion über',
        'i2' => 'Stufe 2: Kontrolle in', 'i3' => 'Stufe 3: Kontrolle in', 'i4' => 'Stufe 4: Kontrolle in', 'i5' => 'Stufe 5: Kontrolle in', 'ifnp' => 'Nach gutartiger Punktion (Stufe 3 und 4): Kontrolle in'];

    /** @return array{an:bool,werte:array,eigen:bool,frei:?array,test:?array} an nur mit „fachlich geprüft“ und der Zustimmung zum Testbetrieb */
    public static function einstellung(): array {
        $d = json_decode(Speicher::wert('tirads', ''), true);
        $d = is_array($d) ? $d : [];
        $werte = self::VORGABE;
        try {
            if (is_array($d['werte'] ?? null)) $werte = self::wertePruefen($d['werte']);
        } catch (\InvalidArgumentException) {
            $d['an'] = false;   // beschädigte Grenzwerte: lieber nicht rechnen
        }
        $frei = is_array($d['frei'] ?? null) ? ['wer' => (string)($d['frei']['wer'] ?? ''), 'zeit' => (int)($d['frei']['zeit'] ?? 0)] : null;
        $test = is_array($d['test'] ?? null) && (int)($d['test']['zeit'] ?? 0) > 0 ? ['wer' => (string)($d['test']['wer'] ?? ''), 'zeit' => (int)$d['test']['zeit']] : null;
        return ['an' => !empty($d['an']) && $frei !== null && $test !== null, 'werte' => $werte, 'eigen' => $werte !== self::VORGABE, 'frei' => $frei, 'test' => $test];
    }
    public static function an(): bool { return self::einstellung()['an']; }

    /** Grenzwerte aus dem Formular (oder der Datenbank); unmögliche Reihenfolgen werden abgelehnt. */
    public static function wertePruefen(array $e): array {
        $aus = [];
        foreach (self::VORGABE as $k => $v) {
            $roh = $e[$k] ?? $v;
            if (is_int($v)) {
                if (!is_scalar($roh) || !preg_match('/^\d{1,2}$/D', trim((string)$roh)) || (int)$roh < 1) throw new \InvalidArgumentException('„' . self::NAMEN[$k] . '“: bitte ganze Millimeter von 1 bis 99.');
                $aus[$k] = (int)$roh;
            } else {
                $von = is_array($roh) ? trim((string)($roh[0] ?? '')) : '';
                $bis = is_array($roh) ? trim((string)($roh[1] ?? '')) : '';
                $was = is_array($roh) ? (string)($roh[2] ?? '') : '';
                if ($bis === '') $bis = $von;
                if (!preg_match('/^\d{1,2}$/D', $von) || !preg_match('/^\d{1,2}$/D', $bis) || (int)$von < 1 || (int)$bis < (int)$von || !in_array($was, ['J', 'M'], true)) throw new \InvalidArgumentException('„' . self::NAMEN[$k] . '“: bitte einen Zeitraum angeben, z. B. 3 bis 5 Jahre.');
                $aus[$k] = [(int)$von, (int)$bis, $was];
            }
        }
        if ($aus['g3b'] < $aus['g3a']) throw new \InvalidArgumentException('Stufe 3: Die Grenze für die Punktion muss über der Grenze für die Kontrolle liegen.');
        return $aus;
    }

    /**
     * Einschalten nur mit der Zustimmung zum Testbetrieb (einmal, bleibt mit Name und Tag gemerkt) und – wie jede Änderung der Werte – mit
     * „fachlich geprüft“. Ausschalten jederzeit.
     */
    public static function speichern(bool $an, ?array $werte, bool $geprueft, string $wer, ?int $jetzt = null, bool $test = false): void {
        $alt = self::einstellung();
        $neu = $werte === null ? self::VORGABE : self::wertePruefen($werte);
        if ($an && !$test && $alt['test'] === null) throw new \InvalidArgumentException('Bitte zuerst zustimmen: Der TIRADS-Rechner ist kein geprüftes Medizinprodukt und nur zu Testzwecken erlaubt.');
        if ($an && !$geprueft && (!$alt['an'] || $neu !== $alt['werte'])) throw new \InvalidArgumentException('Bitte „fachlich geprüft“ anhaken: Ohne diese Bestätigung rechnet Sono nicht.');
        $frei = $an ? ($geprueft ? ['wer' => mb_substr($wer, 0, 80), 'zeit' => $jetzt ?? time()] : $alt['frei']) : null;
        $zu = $alt['test'] ?? ($test ? ['wer' => mb_substr($wer, 0, 80), 'zeit' => $jetzt ?? time()] : null);
        Speicher::setzen('tirads', (string)json_encode(['an' => $an, 'werte' => $neu, 'frei' => $frei, 'test' => $zu], JSON_UNESCAPED_UNICODE));
    }

    public static function abstand(array $i): string {
        [$von, $bis, $was] = $i;
        $wort = $was === 'J' ? ($bis === 1 ? 'Jahr' : 'Jahren') : ($bis === 1 ? 'Monat' : 'Monaten');
        return ($von === $bis ? (string)$von : $von . '–' . $bis) . ' ' . $wort;
    }

    /** Stufe, die im Befund steht: von Hand gewählt oder gültig übernommen; sonst 0. */
    public static function stufe(array $h): int {
        if (($h['hand'] ?? '') !== '') return (int)$h['hand'];
        $t = $h['tirads'] ?? null;
        return is_array($t) && !empty($t['gueltig']) ? (int)($t['stufe'] ?? 0) : 0;
    }

    /**
     * Stufe aus den Merkmalen. @return array{stufe:int,fehlt:list<string>,widerspruch:string,gruende:list<string>}
     * stufe 0 = kein Ergebnis (dann steht in fehlt oder widerspruch, warum).
     */
    public static function rechnen(array $h): array {
        $aus = ['stufe' => 0, 'fehlt' => [], 'widerspruch' => '', 'gruende' => []];
        $w = Herde::MERKMALE;
        if ($h['aufbau'] === '') {
            foreach (Herde::MERKMAL_NAMEN as $k => $name) if (($h[$k] ?? '') === '') $aus['fehlt'][] = $name;
            return $aus;
        }
        if ($h['aufbau'] === 'zyste' || $h['aufbau'] === 'schwamm') {
            $gegen = [];
            if ($h['kalk'] === 'ja') $gegen[] = 'Mikrokalk';
            if ($h['form'] === 'nicht') $gegen[] = 'nicht oval';
            if ($h['rand'] === 'unregelm') $gegen[] = 'unregelmäßiger Rand';
            if ($h['echo'] === 'stark' || ($h['aufbau'] === 'zyste' && $h['echo'] !== '')) $gegen[] = $w['echo'][$h['echo']];
            if ($gegen) { $aus['widerspruch'] = ($h['aufbau'] === 'zyste' ? 'Reine Zyste' : 'Schwammartig') . ' und ' . implode(', ', $gegen) . ' passen nicht zusammen. Bitte prüfen.'; return $aus; }
            $aus['stufe'] = 2;
            $aus['gruende'][] = $h['aufbau'] === 'zyste' ? 'reine Zyste' : 'vollständig schwammartig';
            return $aus;
        }
        if ($h['art'] === 'zyste' && $h['aufbau'] === 'solide') { $aus['widerspruch'] = 'Der Herd ist als Zyste angelegt, der Aufbau aber solide. Bitte prüfen.'; return $aus; }
        foreach (Herde::MERKMAL_NAMEN as $k => $name) if (($h[$k] ?? '') === '') $aus['fehlt'][] = $name;
        if ($aus['fehlt']) return $aus;
        $hoch = [];
        if ($h['form'] === 'nicht') $hoch[] = 'nicht oval';
        if ($h['rand'] === 'unregelm') $hoch[] = 'unregelmäßiger Rand';
        if ($h['kalk'] === 'ja') $hoch[] = 'Mikrokalk';
        if ($h['echo'] === 'stark' && $h['aufbau'] === 'solide') $hoch[] = 'stark echoarm und solide';
        if ($hoch) { $aus['stufe'] = 5; $aus['gruende'] = $hoch; return $aus; }
        if ($h['echo'] === 'stark') { $aus['widerspruch'] = 'Stark echoarm, aber nicht solide: Dafür nennt die Regel keine Stufe. Bitte die Stufe von Hand wählen.'; return $aus; }
        $aus['stufe'] = $h['echo'] === 'leicht' ? 4 : 3;
        $aus['gruende'] = [$w['echo'][$h['echo']], 'kein Hochrisikomerkmal'];
        return $aus;
    }

    /**
     * Vorschlag für das Vorgehen. rang: je höher, desto dringlicher. @return array{text:string,grund:string,rang:int}
     */
    public static function vorschlag(int $stufe, float $mm, bool $lymph, bool $wachstum, bool $gutartig, array $werte): array {
        $was = 'Sono Schilddrüse';
        $kontrolle = static function (array $i) use ($was): array {
            $monate = $i[0] * ($i[2] === 'J' ? 12 : 1);
            return ['Kontrolle ' . $was . ' in ' . self::abstand($i), 1000 - min(900, $monate)];
        };
        $gross = Messwerte::zahl($mm) . ' mm';
        if ($lymph) return ['text' => 'Überweisung zur Abklärung (Schilddrüsenknoten, auffällige Halslymphknoten)', 'grund' => 'auffällige Lymphknoten', 'rang' => 3500];
        if ($wachstum) return ['text' => 'Überweisung zur Abklärung (Schilddrüsenknoten, relevantes Wachstum)', 'grund' => 'relevantes Wachstum', 'rang' => 3200];
        if ($gutartig && $stufe >= 3) {
            if ($stufe === 5) return ['text' => 'Überweisung zur erneuten Feinnadelpunktion', 'grund' => 'Stufe 5 trotz früher gutartiger Punktion', 'rang' => 3000];
            [$t, $r] = $kontrolle($werte['ifnp']);
            return ['text' => $t, 'grund' => 'frühere Punktion gutartig', 'rang' => $r];
        }
        $keine = ['text' => 'Keine Kontrolle des Schilddrüsenknotens nötig', 'rang' => 0];
        $punktion = ['text' => 'Überweisung zur Feinnadelpunktion', 'rang' => 3000];
        switch ($stufe) {
            case 2:
                if ($mm <= $werte['g2']) return $keine + ['grund' => $gross . ', bis ' . $werte['g2'] . ' mm'];
                [$t, $r] = $kontrolle($werte['i2']);
                return ['text' => $t, 'grund' => $gross . ', über ' . $werte['g2'] . ' mm', 'rang' => $r];
            case 3:
                if ($mm < $werte['g3a']) return $keine + ['grund' => $gross . ', unter ' . $werte['g3a'] . ' mm'];
                if ($mm > $werte['g3b']) return $punktion + ['grund' => $gross . ', über ' . $werte['g3b'] . ' mm'];
                [$t, $r] = $kontrolle($werte['i3']);
                return ['text' => $t, 'grund' => $gross . ', ' . $werte['g3a'] . ' bis ' . $werte['g3b'] . ' mm', 'rang' => $r];
            case 4:
                if ($mm > $werte['g4']) return $punktion + ['grund' => $gross . ', über ' . $werte['g4'] . ' mm'];
                [$t, $r] = $kontrolle($werte['i4']);
                return ['text' => $t, 'grund' => $gross . ', bis ' . $werte['g4'] . ' mm', 'rang' => $r];
            default:
                if ($mm > $werte['g5']) return $punktion + ['grund' => $gross . ', über ' . $werte['g5'] . ' mm'];
                [$t] = $kontrolle($werte['i5']);
                return ['text' => $t . ', Überweisung zur Feinnadelpunktion anbieten', 'grund' => $gross . ', bis ' . $werte['g5'] . ' mm', 'rang' => 2000];
        }
    }

    /**
     * Ergebnis für einen Herd im Befund: prüft zusätzlich, ob gewählte Bausteine den Angaben am Herd widersprechen (Lymphknoten, Mikrokalk).
     */
    public static function imBefund(array $vorlage, array $b, array $h, ?array $einst = null): array {
        return self::ergebnis($h, $b['lk'], Bausteine::lymphAuffaellig($vorlage, $b), $einst, Bausteine::mikrokalkOffen($b, $h['organ']));
    }

    /**
     * Alles für den Ergebniskasten eines Herds. $lk = Lymphknoten (''|unauff|auff), $lkBaustein = am Abschnitt Halslymphknoten ist Auffälliges gewählt,
     * $kalkBaustein = am selben Abschnitt ist „Mikrokalk“ gewählt, aber bei keinem Knoten dort angegeben.
     * vorschlag null = keiner (Angaben fehlen, widersprüchlich, Maße ungewöhnlich).
     */
    public static function ergebnis(array $h, string $lk, bool $lkBaustein = false, ?array $einst = null, bool $kalkBaustein = false): array {
        $einst ??= self::einstellung();
        $r = self::rechnen($h);
        $fehlt = $r['fehlt'];
        $masse = Herde::masse($h);
        if (!$masse) $fehlt[] = 'alle drei Maße';
        if ($lk === '') $fehlt[] = 'Lymphknoten';
        $wider = $r['widerspruch'];
        $lkGegen = $lk === 'unauff' && $lkBaustein;
        $lkText = $lkGegen ? 'Bei „Halslymphknoten“ ist Auffälliges gewählt, hier „unauffällig“. Bitte prüfen.' : '';
        if ($wider === '' && $kalkBaustein && $h['kalk'] === 'nein') $wider = 'Am selben Abschnitt ist „Mikrokalk“ gewählt, hier „kein Mikrokalk“. Bitte prüfen.';
        if ($wider === '') $wider = $lkText;
        $frage = Herde::ungewoehnlich('schilddruese', $h);
        $hand = $h['hand'] !== '';
        $rechner = $wider === '' && !$fehlt && $frage === '' ? $r['stufe'] : 0;
        $stufe = $hand ? (int)$h['hand'] : $rechner;
        $v = null;
        $w = Herde::wachstum($h);
        // Mit einer von Hand gewählten Stufe braucht der Vorschlag nur noch Maße und Lymphknoten
        if ($stufe && $masse && $lk !== '' && $frage === '' && !$lkGegen) $v = self::vorschlag($stufe, max($masse), $lk === 'auff', (bool)($w['relevant'] ?? false), $h['fnp'] === 'gutartig', $einst['werte']);
        $e = ['errechnet' => $rechner, 'stufe' => $stufe, 'hand' => $hand, 'fehlt' => $fehlt, 'widerspruch' => $hand ? $lkText : $wider, 'gruende' => $r['gruende'], 'vorschlag' => $v, 'mm' => $masse ? max($masse) : 0.0, 'eigen' => $einst['eigen']];
        // Kennung dessen, was im Kasten steht: „Übernehmen“ gilt nur für genau diesen Stand
        $e['kennung'] = substr(hash('sha256', (string)json_encode([$h['id'], Herde::masseKennung($h), $h['aufbau'], $h['echo'], $h['form'], $h['rand'], $h['kalk'], $h['fnp'], $h['hand'], $lk, $stufe, $v, self::FASSUNG, $einst['werte']])), 0, 16);
        return $e;
    }

    /** Übernahme durch die Ärztin/den Arzt: Eingaben, errechnete und übernommene Stufe, Vorschlag, Regeln und wer. */
    public static function uebernahme(array $h, string $lk, array $e, string $wer, int $zeit, array $einst): array {
        $ein = ['lk' => $lk, 'wachstum' => Herde::wachstum($h)['text'] ?? ''];
        foreach (['a', 'b', 'c', 'aufbau', 'echo', 'form', 'rand', 'kalk', 'fnp'] as $k) $ein[$k] = $h[$k];
        return ['gueltig' => true, 'eingaben' => $ein, 'errechnet' => $e['errechnet'], 'stufe' => $e['stufe'], 'hand' => $e['hand'], 'text' => $e['vorschlag']['text'], 'rang' => $e['vorschlag']['rang'],
            'fassung' => self::FASSUNG, 'quelle' => $einst['eigen'] ? 'Werte der Praxis' : self::QUELLE, 'werte' => $einst['werte'], 'wer' => mb_substr($wer, 0, 80), 'zeit' => $zeit];
    }
}
