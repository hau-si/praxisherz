<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für „Arzt fällt aus“ und Telefonliste. Form und Regeln: Aktionen::EIGENE. */
final class AusfallAktionen {
    /** Aktion → nötiges Recht. tl-…: Die Telefonliste abarbeiten darf jeder, der den Kalender benutzt. tl-neu und tl-ab heißen Schritte von tl-schritt, damit „Rückgängig“ sie unterscheidet. */
    public const RECHTE = ['ausfall-eintragen' => 'absagen_alle', 'ausfall-rueck' => 'absagen_alle', 'ausfall-frueher' => 'absagen_alle', 'ausfall-auch' => 'absagen_alle', 'ausfall-behalten' => 'kalender',
        'tl-rufen' => 'kalender', 'tl-dazu' => 'kalender', 'tl-schritt' => 'kalender', 'tl-neu' => 'kalender', 'tl-ab' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = ['tl-neu' => 'Neuer Termin vergeben', 'tl-ab' => 'Von der Liste genommen'];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $text = static fn(string $f): string => is_string($in[$f] ?? null) ? $in[$f] : '';
        $zahl = static fn(string $f): int => ctype_digit($text($f)) && strlen($text($f)) < 12 ? (int)$text($f) : 0;
        $id = $zahl('id');
        switch ((string)$in['aktion']) {
            case 'ausfall-eintragen':
                $gezeigt = self::nummern(explode(',', $text('gezeigt')));
                $e = Ausfall::eintragen($k, $text('marke'), $zahl('wer'), $zahl('von'), $zahl('bis'), !empty($in['sperren']), $text('weiter'), $text('vertretung'), $gezeigt, self::nummern(is_array($in['ids'] ?? null) ? $in['ids'] : []), $wer, $zahl('laenger'));
                if ($e['neu']) Rueckgaengig::merken($login, '', [], []);                               // die Leiste gehört zu etwas Früherem; hier gilt der eigene Knopf
                $anrufen = Telefonliste::zahlen()['offen'];
                $gesperrt = !empty($in['sperren']) && !$zahl('laenger');
                $dazu = $e['geaendert'] ? ($e['geaendert'] === 1 ? ' 1 Termin blieb, wie er ist: Er hat schon begonnen oder wurde gerade geändert.' : ' ' . $e['geaendert'] . ' Termine blieben, wie sie sind: Sie haben schon begonnen oder wurden gerade geändert.') : '';
                // Was als Nächstes zu tun ist, sagt der Kasten auf der Seite danach
                return [$e['neu'] && !$e['abgesagt'] ? ($gesperrt ? 'Die Zeit ist für neue Termine gesperrt.' : 'Eingetragen.') . $dazu : trim($dazu), $anrufen ? '/telefonliste' : '/?tag=' . max(Zeit::heute(), Zeit::tagVon($zahl('von')))];
            case 'ausfall-rueck': return [Ausfall::rueckgaengig($k, $id, $wer), Telefonliste::zahlen()['offen'] ? '/telefonliste' : '/'];
            case 'ausfall-frueher': return [Ausfall::frueher($k, $id, $zahl('ab'), !empty($in['fragen']), $wer), Telefonliste::zahlen()['offen'] ? '/telefonliste' : '/'];
            case 'ausfall-auch': Ausfall::auch($k, $id, $wer); return ['Auch dieser Termin ist abgesagt.', self::seite($in)];
            case 'ausfall-behalten': Ausfall::lassen($id); return ['Der Termin bleibt.', self::seite($in)];
            case 'tl-rufen':
                $r = Telefonliste::rufen($id, $login, $wer, !empty($in['trotzdem']));
                if (!$r['gut']) throw new \InvalidArgumentException($r['text']);
                return ['', self::zeile($in, $id)];
            case 'tl-dazu':
                $id = Telefonliste::dazu($zahl('ausfall'), $zahl('person'));
                Telefonliste::rufen($id, $login, $wer);
                return ['', self::zeile($in, $id)];
            default: return self::schritt($k, $in, $id, $login, $wer);
        }
    }

    /** Ein Knopf in der aufgeklappten Zeile, Feld „was“: neu:<Beginn>:<Person> | erreicht | nicht | kommt | kommtnicht | fertig | notiz @return array{0:string, 1:string} */
    private static function schritt(\PraxisherzModul $k, array $in, int $id, string $login, string $wer): array {
        $was = is_string($in['was'] ?? null) ? $in['was'] : '';
        $fassung = is_string($in['fassung'] ?? null) && ctype_digit($in['fassung']) ? (int)$in['fassung'] : -1;
        $notiz = $in['notiz'] ?? null;
        $liste = '/telefonliste' . self::bereich($in);
        if (preg_match('/^neu:(\d{1,11}):(\d{1,8})$/D', $was, $m)) {
            $e = Telefonliste::vergeben($k, $id, $fassung, (int)$m[1], (int)$m[2], is_string($in['kennung'] ?? null) ? $in['kennung'] : '', $notiz, $login, $wer);
            if (!$e['neu']) return ['Dieser Termin steht schon da.', $liste];
            Rueckgaengig::merkenEigen($login, 'tl-neu', $id . '.' . $e['id']);
            return [trim(self::RUECK['tl-neu'] . '. ' . implode(' ', $e['hinweise'])), $liste];
        }
        switch ($was) {
            case 'nicht': Telefonliste::nichtErreicht($k, $id, $fassung, $notiz, $login); return ['Nicht erreicht. Der Patient steht jetzt unter „Später“.', $liste];
            case 'kommt': Telefonliste::kommt($k, $id, $fassung, $notiz, $login, $wer); return ['Der Termin steht wieder.', $liste];
            case 'erreicht': case 'kommtnicht': case 'fertig':
                Telefonliste::abhaken($k, $id, $fassung, ['erreicht' => 'erreicht', 'kommtnicht' => 'kommt_nicht', 'fertig' => 'abgeschlossen'][$was], $notiz, $login, $wer);
                Rueckgaengig::merkenEigen($login, 'tl-ab', (string)$id);
                return [self::RUECK['tl-ab'] . '.', $liste];
            case 'notiz': Telefonliste::notiz($k, $id, $notiz); return ['Notiz gespeichert.', self::zeile($in, $id)];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** @return list<int> */
    private static function nummern(array $a): array { return array_values(array_unique(array_map('intval', array_filter($a, static fn(mixed $x): bool => is_string($x) && ctype_digit($x) && strlen($x) < 12)))); }
    /** Bereich der Liste, von dem der Knopf kam */
    private static function bereich(array $in): string { return is_string($in['bereich'] ?? null) && isset(Telefonliste::BEREICHE[$in['bereich']]) && $in['bereich'] !== 'anrufen' ? '?bereich=' . $in['bereich'] : ''; }
    private static function zeile(array $in, int $id): string { $b = self::bereich($in); return '/telefonliste' . $b . ($b === '' ? '?' : '&') . 'z=' . $id . '#z' . $id; }
    /** Seite, auf der der Kasten stand */
    private static function seite(array $in): string { return match ($in['seite'] ?? '') { 'woche' => '/woche', 'telefonliste' => '/telefonliste', default => '/' }; }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) && ctype_digit($in[$n]) && strlen($in[$n]) < 12 ? $in[$n] : '';
        $a = (string)($in['aktion'] ?? '');
        if ($a === 'ausfall-eintragen') {
            if ($f('laenger') !== '' && $f('laenger') !== '0') return '/ausfall?laenger=' . $f('laenger');
            if ($f('von') === '' || $f('bis') === '') return '/ausfall';
            $punkt = static fn(string $n, int $p): string => '&' . $n . '_tag=' . Zeit::tagVon($p) . '&' . $n . '_uhr=' . Zeit::uhrVon($p);
            return '/ausfall?wann=eigen' . $punkt('von', (int)$f('von')) . (Zeit::minuteVon((int)$f('bis')) === 0 ? '&bis_tag=' . Zeit::tagVon((int)$f('bis') - 1) : $punkt('bis', (int)$f('bis'))) . '&wer=' . $f('wer');
        }
        if ($a === 'ausfall-frueher' && $f('id') !== '') return '/ausfall?frueher=' . $f('id');
        if (str_starts_with($a, 'ausfall-')) return self::seite($in);
        return $f('id') !== '' ? self::zeile($in, (int)$f('id')) : '/telefonliste';
    }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string {
        $z = array_map('intval', explode('.', $daten));
        if ($aktion === 'tl-neu' && isset($z[1])) { Telefonliste::vergebenZurueck($k, $z[0], $z[1], $wer); return 'Zurückgenommen. Der Patient steht wieder in der Telefonliste.'; }
        if ($aktion === 'tl-ab') { Speicher::schreiben(static fn() => Telefonliste::wiederOffen($z[0])); return 'Zurückgenommen. Der Patient steht wieder in der Telefonliste.'; }
        throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
    }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        // Die Zeile hat Ausfall::neuerTermin schon abgehakt; eine Absage, die noch wartet, braucht der Patient jetzt nicht mehr
        if (Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine WHERE neu = ?', [$termin])) Speicher::schreiben(static fn() => Absage::anhalten($k));
        return '';
    }

    /** Nach „Absagen“ am einzelnen Termin. Gehört er zu einem Anliegen im Telefon und bekommt der Patient keine Nachricht, steht er in der Telefonliste. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        if (Anliegen::zumTermin($termin) === '' || !empty($in['selbst'])) return '';      // hat der Patient selbst abgesagt, muss ihn niemand anrufen
        return Ausfall::einzeln($k, $termin, $wer) ? 'Der Patient steht in der Telefonliste.' : '';
    }
}
