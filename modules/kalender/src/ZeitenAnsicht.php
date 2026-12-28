<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Einstellungen → Terminzeiten: oben alle Terminarten mit ihren Schaltern (ArtenListe), darunter je Terminart die Liste „Wann?“ (Zeitplan::zeilen), Zeile für Zeile zu ändern, dazu „Andere Zeiten“; darunter „Mehr zu dieser Terminart“ (mehr()). Jede Zeile dort hat ihr eigenes kleines Formular mit einem „Speichern“
 * und dem versteckten Feld „mehr“ = ihrer Kennung; damit steht sie nach dem Speichern wieder offen da (Aktionen::artSeite).
 */
class ZeitenAnsicht extends Ansicht {
    private const SYMBOLE = ['kalender', 'thermometer', 'uhr', 'telefon', 'herz', 'puls', 'spritze', 'schutz', 'labor', 'lunge', 'reise', 'kind', 'schmerz', 'pflaster', 'waage', 'notiz'];

    /** So viele kommende Tage stehen einzeln da, weitere zum Aufklappen. */
    private const TAGE_ZEIGEN = 5;

    /** $wahl = Kennung der gezeigten Terminart, „neu“ = neue anlegen; $mehr = offene Zeile unter „Mehr“; $zeile = Zeile unter „Wann?“ in Arbeit; $neu = „wahl“ oder Art der neuen Zeile; $wochen = offenes Feld unter „Besondere Wochen“. @return array{0:string, 1:string} Inhalt, Zustand */
    public static function bereich(\PraxisherzModul $k, array $arten, string $wahl, string $mehr, int $zeile = 0, string $neu = '', string $wochen = ''): array {
        $art = null;
        foreach ($arten as $a) if ($a['kennung'] === $wahl) $art = $a;
        if ($wahl !== 'neu') $art ??= $arten[0] ?? null;
        $paket = Oeffnung::paket($k);
        $o = self::t2med($paket);
        $o .= ArtenListe::html($k, $arten, $art ? (string)$art['kennung'] : '') . ($art ? '<div id="wann">' . self::art($art, $paket, $mehr, $zeile, $neu) . '</div>' : '<div id="neueart">' . self::neu() . '</div>') . BesondereWochenAnsicht::html($arten, $paket, $wochen);
        $mit = array_values(array_filter($arten, static fn(array $a): bool => (int)$a['aktiv'] === 1 && self::wochenzahl($a) > 0));
        return [$o, match (count($mit)) { 0 => 'noch keine Zeiten', 1 => $mit[0]['name'] . ' ' . self::n(self::wochenzahl($mit[0]), 'Zeit', 'Zeiten') . ' in der Woche', default => count($mit) . ' Terminarten mit Zeiten' }];
    }

    /** So viele Termine sind in einer gewöhnlichen Woche möglich, je Wochentag. @return array<string, int> */
    private static function moeglich(array $a): array { return Zeitplan::moeglich($a, Zeitplan::je(Zeitplan::normal((string)$a['kennung'], Zeit::heute()))); }
    private static function wochenzahl(array $a): int { return array_sum(self::moeglich($a)); }

    // ---- In T2med gesperrt ----------------------------------------------------------------------------------------------

    /** Was noch in T2med zu sperren ist, je Posten eine Zeile mit eigenem Knopf; '' = nichts. $tag = Tagesliste, auf die der Knopf zurückführt */
    public static function t2med(array $paket, string $tag = ''): string {
        $o = '';
        foreach (T2medSperre::offen($paket) as $p) $o .= '<li><span>' . self::h($p['satz']) . '</span>' . self::form('t2med-gesperrt', ['posten[]' => $p['kennung'] . ':' . $p['pruef']] + ($tag !== '' ? ['von_tag' => $tag] : []), '<button class="secondary small">In T2med gesperrt</button>', 'inline') . '</li>';
        return $o === '' ? '' : '<div class="kal-hinweis" role="note">' . self::ico('schloss') . '<div><strong>Bitte in T2med sperren:</strong><ul class="kal-t2med">' . $o . '</ul></div></div>';
    }

    // ---- Wann? ----------------------------------------------------------------------------------------------------------

    private static function art(array $a, array $paket, string $mehr, int $zeile, string $neu): string {
        $art = (string)$a['kennung'];
        // Gibt es nur eine Terminart, sagt die Liste darüber schon alles
        $kopf = count(Terminarten::liste(false)) < 2 ? '' : '<p class="kal-artkopf">' . self::ico((string)$a['symbol']) . '<strong>' . self::h((string)$a['name']) . '</strong> <span class="muted">' . (int)$a['dauer'] . ' Minuten</span></p>';
        $zeilen = Zeitplan::zeilen($art, $paket);
        $jede = $zeilen[count($zeilen) - 1];
        // Neue Praxis: gleich das Wochenformular, alles Weitere nach dem ersten Speichern
        if (!Zeitplan::hatEigene($art) && count($zeilen) === 1) return $kopf . '<h3>Wann?</h3><p>Tragen Sie ein, wann es ' . self::h(Terminarten::mehrzahl((string)$a['name'])) . ' gibt.</p>' . self::formular($a, $paket, 'normal', $jede) . (Zeitplan::hatZeiten($art) ? self::mehr(self::zeilen($a, $paket), $mehr) : '');
        $o = ''; $weitere = ''; $tage = 0;
        foreach ($zeilen as $z) {
            $li = $z['id'] === $zeile ? '<li id="zeile" class="offen"><strong>' . self::h($z['name']) . '</strong>' . self::formular($a, $paket, $z['regel'], $z) . '</li>' : self::zeile($a, $z, $paket, count($zeilen) > 1);
            if ($z['regel'] === 'tag' && ++$tage > self::TAGE_ZEIGEN && $z['id'] !== $zeile) $weitere .= $li; else $o .= ($z['regel'] !== 'tag' ? self::weitere($weitere) : '') . $li;
            if ($z['regel'] !== 'tag') $weitere = '';
        }
        $aus = Terminarten::ausserhalb($paket, $art);
        return $kopf . '<div class="kal-plankopf"><h3>Wann?</h3>' . ($neu === '' ? '<a class="button secondary small mit-icon" href="' . self::a('/einstellungen?art=' . $art . '&neu=wahl') . '#zeile">' . self::ico('plus') . 'Andere Zeiten</a>' : '') . '</div>'
            . ($neu !== '' ? self::andere($a, $paket, $zeilen, $neu) : '')
            . (count($zeilen) > 1 ? '<p class="muted">Es gilt immer die oberste passende Zeile.</p>' : '') . '<ul class="kal-plaene">' . $o . '</ul>'
            . ($aus ? '<div class="kal-hinweis" role="note">' . self::ico('uhr') . '<div>Außerhalb der Sprechzeiten: ' . self::h(implode(', ', $aus)) . '. Das ist erlaubt, bitte nur prüfen.</div></div>' : '')
            . '<p class="muted">Urlaub, Feiertage und geschlossene Stunden aus Praxis → Öffnungszeiten gelten von selbst.' . (count(Terminarten::liste()) > 1 ? ' Quartal und Urlaub für alle Terminarten in einer Tabelle: <a href="#wochen">Besondere Wochen</a>.' : '') . '</p>'
            . self::mehr(self::zeilen($a, $paket), $mehr);
    }

    private static function weitere(string $li): string { return $li === '' ? '' : '<li class="mehr"><details><summary>und ' . (($n = substr_count($li, '<li')) === 1 ? '1 weiterer Tag' : $n . ' weitere Tage') . '</summary><ul class="kal-plaene">' . $li . '</ul></details></li>'; }

    /** Eine Zeile der Liste mit Stift und (außer „Jede Woche“) Mülleimer */
    private static function zeile(array $a, array $z, array $paket, bool $mehrere): string {
        $immer = $z['regel'] === 'normal' && $z['ab'] <= Zeit::heute();
        $kurz = static fn(array $zeiten): string => $z['regel'] === 'tag' ? Zeit::zeitraeumeText(array_merge(...array_values($zeiten))) : Zeitplan::text($zeiten, true);
        $text = $kurz($z['zeiten']);
        // „Dr. A Mo Mi 10:00–11:00 · Dr. B Di 10:00–11:00“
        if (!isset($z['je'][0]) && $text !== '') { $namen = Ressourcen::personen(); $text = implode(' · ', array_map(static fn(int $id): string => ($namen[$id] ?? '') . ' ' . ($kurz($z['je'][$id]) ?: 'keine'), array_values(array_filter(array_keys($z['je']), static fn(int $id): bool => isset($namen[$id]))))); }
        $n = $immer ? array_sum(Zeitplan::moeglich($a, $z['je'])) : 0;
        $klein = $z['wochen'] ? Kalendertage::dauer($z['wochen'], $z['tage']) . ' lang' : '';
        $wann = $z['wochen'] ? Zeitplaene::naechstes($z['regel'], $z['wochen'], $paket, $z['tage']) : '';
        return '<li><div class="kal-planname"><strong>' . self::h($z['name']) . '</strong>' . ($z['gilt'] && $mehrere ? ' <span class="tag ok">gilt heute</span>' : '') . ($klein !== '' ? '<small>' . $klein . '</small>' : '') . '</div><div class="kal-planzeit">' . ($text !== '' ? preg_replace('/[0-9:]{5}–[0-9:]{5},?/u', '<span class="kal-uhren">$0</span>', self::h($text)) : 'keine Termine') . ($n ? ' <span class="muted">· ' . self::n($n, 'Zeit', 'Zeiten') . '</span>' : '') . ($wann !== '' ? '<small>' . self::h($wann) . '</small>' : '') . '</div>'
            . '<div class="kal-planknoepfe"><a class="ib" href="' . self::a('/einstellungen?art=' . $a['kennung'] . '&zeile=' . $z['id']) . '#zeile" title="Ändern" aria-label="' . self::h($z['name']) . ' ändern">' . self::ico('bearbeiten') . '</a>'
            . ($immer ? '' : self::form('zeitplan-loeschen', ['zeile' => $z['id']], '<button class="ib rot" title="Löschen" aria-label="' . self::h($z['name']) . ' löschen" data-loeschen="Zeile löschen?">' . self::ico('loeschen') . '</button>', 'inline')) . '</div></li>';
    }

    /** Arten anderer Zeiten: Kennung in der Adresse → Text auf dem Chip */
    private const NEU = ['tag' => 'an einem Tag', 'nach_urlaub' => 'nach dem Praxisurlaub', 'vor_urlaub' => 'vor dem Praxisurlaub', 'quartal_anfang' => 'am Quartalsanfang', 'quartal_ende' => 'am Quartalsende', 'ab' => 'ab einem Datum'];

    /** „Wann gelten die anderen Zeiten?“, danach ein Formular. Was es schon gibt, öffnet die vorhandene Zeile. */
    private static function andere(array $a, array $paket, array $zeilen, string $neu): string {
        $da = array_column(array_filter($zeilen, static fn(array $z): bool => $z['wochen'] > 0), 'id', 'regel');
        $seite = '/einstellungen?art=' . $a['kennung'];
        $o = '<div class="kal-neuezeit" id="zeile"><h4>Wann gelten die anderen Zeiten?</h4><div class="vg-chips">';
        foreach (self::NEU as $r => $text) $o .= '<a class="vg-chip' . ($r === $neu ? ' on" aria-current="true' : '') . '" href="' . self::a($seite . (isset($da[$r]) ? '&zeile=' . $da[$r] : '&neu=' . $r)) . '#zeile">' . $text . '</a>';
        $o .= '</div>';
        if (isset(self::NEU[$neu])) return $o . self::formular($a, $paket, $neu === 'ab' ? 'normal' : $neu, null) . '</div>';
        return $o . '<p class="muted">Für alle Terminarten in einer Tabelle: <a href="#wochen">Besondere Wochen</a>.</p><div class="row-buttons"><a class="button secondary" href="' . self::a($seite) . '#zeiten">Abbrechen</a></div></div>';
    }

    /** Ein Formular für jede Art Zeile. $z = vorhandene Zeile, null = neue; neue sind mit der gewöhnlichen Woche vorbelegt. */
    private static function formular(array $a, array $paket, string $regel, ?array $z): string {
        $art = (string)$a['kennung']; $heute = Zeit::heute();
        $immer = $regel === 'normal' && $z && $z['ab'] <= $heute;
        $je = $z['je'] ?? Zeitplan::je(Zeitplan::normal($art, $heute));
        $leute = isset($je[0]) ? [0 => ''] : array_intersect_key(Ressourcen::personen(), $je);
        $zeiten = Zeitplan::vereint($je);
        // Haben die Personen eigene Zeiten, steht jede für sich da
        $name = static fn(string $feld, int $person): string => $feld . ($person ? '[' . $person . ']' : '');
        $felder = ['art' => $art, 'regel' => $regel] + ($z ? ['zeile' => $z['id']] : []);
        $o = '';
        $texte = array_map(static fn(array $w): array => array_map(Zeit::zeitraeumeText(...), $w), $je);
        $in = ['zeit' => $texte[0] ?? $texte];
        $mitDatum = $regel === 'tag' || ($regel === 'normal' && !$immer);
        if ($mitDatum) {
            $frueh = $regel === 'tag' ? $heute : Zeit::plus($heute, 1);
            $ab = $z['ab'] ?? $frueh;
            if (!$z && $regel === 'tag') for ($i = 0; $i < 28 && Oeffnung::tag($paket, $ab)['zu'] !== ''; $i++) $ab = Zeit::plus($ab, 1);
            $in['ab'] = $ab;
            $o .= '<label class="kal-planfeld"><span>' . ($regel === 'tag' ? 'Tag' : 'Ab') . '</span><input type="date" name="ab" value="' . $ab . '" min="' . $frueh . '" max="' . Zeit::plus($heute, Zeitplaene::VORAUS) . '" required>' . ($regel === 'tag' ? '' : ' <span>jede Woche</span>') . '</label>';
        }
        if ($regel === 'tag') {
            $tag = array_map(Zeit::zeitraeumeText(...), $z ? array_map(static fn(array $w): array => array_merge(...array_values($w)), $je) : Zeitplaene::amTag($art, $in['ab'], $paket, true));
            $in['zeiten'] = $tag[0] ?? $tag;
            foreach ($leute as $person => $wer) $o .= '<label class="kal-planfeld"><span>' . ($wer === '' ? 'Zeiten' : self::h($wer)) . '</span><input name="' . $name('zeiten', $person) . '" value="' . self::h($tag[$person] ?? '') . '" placeholder="keine Termine" autocomplete="off"></label>';
            $o .= '<p class="muted">Zusätzliche Zeiten dahinter schreiben, z. B. 10-11, 16-17. Leer = an diesem Tag keine.</p>';
        } else {
            if (isset(Zeitplan::WIEDER[$regel])) {
                $in += self::dauerAngaben($z);
                $o .= '<div class="kal-planfeld"><span>' . Zeitplan::WIEDER[$regel] . '</span>' . self::dauerFelder($regel, $in) . '</div>';
            } elseif (!$immer) $o .= '<p class="muted">Bis dahin bleibt alles, wie es ist.</p>';
            elseif ($n = Speicher::zeile("SELECT ab FROM zeitplaene WHERE terminart = ? AND regel = 'normal' AND ab > ? ORDER BY ab LIMIT 1", [$art, $heute])) {
                $jahr = substr((string)$n['ab'], 0, 4) !== substr($heute, 0, 4);
                $o .= '<p class="muted">Gilt bis ' . Zeit::tagMonat(Zeit::plus((string)$n['ab'], -1), $jahr) . '. Ab ' . Zeit::tagMonat((string)$n['ab'], $jahr) . ' gelten schon andere Zeiten.</p>';
            }
            $o .= self::tageFelder($texte, $leute);
            // Neue Praxen brauchen das nicht; wer es eingetragen hat, sieht es weiter
            if ($immer && ($h = Terminarten::hoechstens($art)) !== null) $o .= '<label><span>Höchstens je Zeitraum</span><input name="hoechstens" inputmode="numeric" maxlength="3" value="' . $h . '" placeholder="so viele wie passen"></label>';
            $o .= '</div>';
        }
        return self::form($immer ? 'zeiten-speichern' : 'zeitplan-speichern', $felder, $o . ($immer && !array_filter($zeiten) ? self::probeText($art, ['satz' => ['', '', ''], 'zeilen' => [], 'naechstes' => '', 'fehler' => '']) : self::probeText($art, Zeitplaene::probe($art, $regel, $in, $paket, $z['id'] ?? 0)))
            . '<div class="row-buttons"><button class="primary">' . ($immer ? 'Zeiten speichern' : 'Speichern') . '</button>' . ($immer && !Zeitplan::hatZeiten($art) ? '' : '<a class="button secondary" href="' . self::a('/einstellungen?art=' . $art) . '#zeiten">Abbrechen</a>') . '</div>', 'kal-einst kal-schmal', self::probeAttr());
    }

    /** Zeilen Montag bis Sonntag, je Person oder für alle; das letzte Raster bleibt offen (der Aufrufer schließt es mit </div>). @param array<int, array<string,string>> $texte @param array<int, string> $leute Nummer → Name, 0 = für alle */
    protected static function tageFelder(array $texte, array $leute): string {
        $o = '<p class="muted">Uhrzeiten wie „8-9“ oder „10-11, 15-16:30“. Leer = an diesem Tag keine Termine.</p>';
        foreach ($leute as $person => $wer) {
            $o .= ($wer !== '' ? '<h4>' . self::h($wer) . '</h4>' : '') . '<div class="kal-wotage">';
            foreach ($texte[$person] as $tag => $text) $o .= '<label><span>' . Zeit::TAGE[$tag] . '</span><input name="zeit' . ($person ? '[' . $person . ']' : '') . '[' . $tag . ']" value="' . self::h($text) . '"' . ($wer === '' ? '' : ' aria-label="' . self::h($wer . ', ' . Zeit::TAGE[$tag]) . '"') . ' placeholder="keine Termine" autocomplete="off"></label>';
            if ($person !== array_key_last($leute)) $o .= '</div>';
        }
        return $o;
    }

    /** @return array{zahl:int, einheit:string} */
    protected static function dauerAngaben(?array $z): array { return ['zahl' => (int)($z['tage'] ?? 0) ?: (int)($z['wochen'] ?? 1), 'einheit' => (int)($z['tage'] ?? 0) ? 'tage' : 'wochen']; }

    /** „für die ersten [3] [Praxistage]“ */
    protected static function dauerFelder(string $regel, array $in): string {
        $o = '';
        foreach (['wochen' => 'Wochen', 'tage' => 'Praxistage'] as $w => $text) $o .= '<option value="' . $w . '"' . ($in['einheit'] === $w ? ' selected' : '') . '>' . $text . '</option>';
        return '<span class="kal-dauer"><span>' . (in_array($regel, ['nach_urlaub', 'quartal_anfang'], true) ? 'für die ersten' : 'für die letzten') . '</span> <input type="number" name="zahl" min="1" max="' . Zeitplaene::TAGE_MAX . '" value="' . $in['zahl'] . '" required aria-label="Wie viele"> <select name="einheit" aria-label="Wochen oder Praxistage">' . $o . '</select></span>';
    }

    // ---- Der Satz mit Zahlen --------------------------------------------------------------------------------------------

    /** Attribut für ein Formular, dessen Satz beim Tippen mitläuft (zeiten.js, POST /zeiten-probe) */
    public static function probeAttr(): string { return ' data-kal-probe="' . self::a('/zeiten-probe') . '"'; }

    /** Platz für den Satz einer Terminart im Formular; $p = Zeitplaene::probe() */
    public static function probeText(string $name, array $p): string {
        return '<div class="kal-probe" data-kal-probetext="' . self::h($name) . '" aria-live="polite">' . self::probeHtml($p) . '</div>';
    }

    protected static function probeHtml(array $p): string {
        if ($p['fehler'] !== '') return '<p class="kal-probefehler">' . self::h($p['fehler']) . '</p>';
        $o = implode('', $p['satz']) !== '' ? '<p>' . self::h($p['satz'][0]) . '<strong>' . self::h($p['satz'][1]) . '</strong>' . self::h($p['satz'][2]) . '</p>' : '';
        foreach (array_filter([$p['naechstes'], ...$p['zeilen']]) as $z) $o .= '<p>' . self::h($z) . '</p>';
        return $o;
    }

    /** POST /zeiten-probe: dieselben Felder wie im Formular; schreibt nie. @return array{texte:array<string,string>, luft?:list<string>} Terminart → fertiges HTML */
    public static function probe(\PraxisherzModul $k, array $in): array {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? mb_substr($in[$n], 0, 200) : '';
        if ($f('aktion') === 'art-puffer') {
            $a = Terminarten::eine($f('art'));
            try { if (!$a) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.'); $a = Terminarten::geaendert($a, ZeitenAktionen::pausen($in)); }
            catch (\InvalidArgumentException $e) { return ['texte' => ['puffer' => self::probeHtml(['fehler' => $e->getMessage()])]]; }
            return ['texte' => ['puffer' => self::pausenSatz($a)], 'luft' => (int)$a['luft'] ? self::luftSaetze($a) : []];
        }
        if ($f('aktion') === 'art-abgeben') return ['texte' => ['abgeben' => ($a = Terminarten::eine($f('art'))) ? PersonenAnsicht::abgebenSatz($a, $in, Oeffnung::paket($k)) : '']];
        if ($f('aktion') === 'art-bedarf') return ['texte' => ['bedarf' => ($a = Terminarten::eine($f('art'))) ? PersonenAnsicht::brauchtSatz($a, ...ZeitenAktionen::bedarf($in)) : '']];
        if ($f('aktion') === 'woche-speichern') return ['texte' => ['wochen' => BesondereWochenAnsicht::satz($in, Oeffnung::paket($k))]];
        if ($f('aktion') === 'folge-speichern') return ['texte' => ['folge' => ($a = Terminarten::eine($f('art'))) ? MehrereAnsicht::beispiel($a, $in) : '']];
        if ($f('aktion') === 'art-hoechstzahl') {
            $a = Terminarten::eine($f('art'));
            try { return ['texte' => ['grenze' => $a ? self::grenzHtml(Obergrenze::lesen($in) + $a) : '']]; } catch (\InvalidArgumentException $e) { return ['texte' => ['grenze' => self::probeHtml(['fehler' => $e->getMessage()])]]; }
        }
        $paket = Oeffnung::paket($k);
        $texte = [];
        foreach ($f('art') === '' && is_array($in['zeiten'] ?? null) ? array_slice($in['zeiten'], 0, 50, true) : [$f('art') => $in['zeiten'] ?? ''] as $art => $zeiten)
            $texte[(string)$art] = self::probeHtml(Zeitplaene::probe((string)$art, $f('regel'), ['zeiten' => $zeiten] + $in, $paket, ctype_digit($f('zeile')) ? (int)$f('zeile') : 0));
        return ['texte' => $texte];
    }

    // ---- Mehr zu dieser Terminart ---------------------------------------------------------------------------------------

    /** „Mehr zu dieser Terminart“ in fester Reihenfolge (docs: acht Zeilen, keine weitere). Zeilen ohne Inhalt stehen nicht da. @return list<array{id:string, name:string, wert:string, inhalt:string, ziel?:string}> */
    private static function zeilen(array $a, array $paket): array {
        $art = (string)$a['kennung']; $l = (int)$a['luft'];
        $feld = static fn(string $id, string $inhalt): string => self::form('art-speichern', ['art' => $art, 'mehr' => $id], $inhalt . '<button class="secondary">Speichern</button>', 'kal-einst kal-schmal');
        $aendern = ErinnerungAnsicht::aendern($a);
        // Alles dazu steht beim Akuttermin schon unter „Online buchen“: Dessen Zeile führt mit einem Klick dorthin und nennt denselben Zustand
        $online = $art === Online::art() ? ['id' => 'absagen', 'name' => 'Online buchen und absagen', 'wert' => EinstOnline::wert(), 'ziel' => 'online', 'inhalt' => '']
            : ['id' => 'absagen', 'name' => 'Online buchen und absagen', 'wert' => BuchungAnsicht::onlineWert($a), 'inhalt' => BuchungAnsicht::online($a) . ($aendern === '' ? '' : '<h3 class="kal-unterteil">Wenn Patienten absagen oder verschieben</h3>' . $aendern)];
        return [
            ['id' => 'name', 'name' => 'Name, Dauer und Hinweise', 'wert' => (int)$a['dauer'] . ' Minuten' . (Anruf::istAnruf($a) ? ', Praxis ruft an' : '') . ((int)$a['aktiv'] ? '' : ', ausgeschaltet'), 'inhalt' => $feld('name', self::felder($a, ErinnerungAnsicht::vorbereitung($a) . BuchungAnsicht::anruf($a))
                . '<label>Vergeben<select name="aktiv"><option value="1"' . ((int)$a['aktiv'] ? ' selected' : '') . '>ja, wird vergeben</option><option value=""' . ((int)$a['aktiv'] ? '' : ' selected') . '>nein, ausgeschaltet</option></select></label>')],
            ['id' => 'luft', 'name' => 'Pausen und Luft', 'wert' => implode(', ', array_filter([(int)$a['puffer_vor'] ? self::n((int)$a['puffer_vor'], 'Minute', 'Minuten') . ' davor' : '', (int)$a['puffer_nach'] ? self::n((int)$a['puffer_nach'], 'Minute', 'Minuten') . ' danach' : '', Terminarten::taktVonSelbst($a) ? '' : 'alle ' . (int)$a['takt'] . ' Minuten', $l ? 'Luft nach je ' . $l . ' Terminen' : ''])) ?: 'keine',
                'inhalt' => self::form('art-puffer', ['art' => $art, 'mehr' => 'luft'], self::pausen($a) . self::luft($a) . '<button class="secondary">Speichern</button>', 'kal-einst kal-schmal', self::probeAttr())],
            ['id' => 'hoechstzahl', 'name' => 'Höchstzahl', 'wert' => Obergrenze::wert($a), 'inhalt' => self::form('art-hoechstzahl', ['art' => $art, 'mehr' => 'hoechstzahl'], self::hoechstzahl($a) . '<button class="secondary">Speichern</button>', 'kal-einst kal-schmal', self::probeAttr())],
            ['id' => 'knapp', 'name' => 'Wenn wir unterbesetzt sind', 'wert' => Besetzung::wert($a) ? Besetzung::WAHL[Besetzung::wert($a)] : 'keine Zeit bleibt', 'inhalt' => self::form('art-knapp', ['art' => $art, 'mehr' => 'knapp'], self::knapp($a) . '<button class="secondary">Speichern</button>', 'kal-einst kal-schmal')],
            $online,
            ['id' => 'zweiter', 'name' => 'Zweiter Termin danach', 'wert' => BuchungAnsicht::zweiterWert($a), 'inhalt' => BuchungAnsicht::zweiter($a)],
            ['id' => 'abgeben', 'name' => 'Freie Zeiten abgeben', 'wert' => Abgeben::wert($a), 'inhalt' => PersonenAnsicht::abgeben($a, $paket)],
            ...((int)$a['dringend'] ? [] : [['id' => 'patienten', 'name' => 'Für welche Patienten', 'wert' => Regeln::wert($a), 'inhalt' => RegelnAnsicht::art($a)]]),
            ['id' => 'braucht', 'name' => 'Wer oder was gebraucht wird', 'wert' => PersonenAnsicht::brauchtWert($a), 'inhalt' => PersonenAnsicht::braucht($a)],
        ];
    }

    /** Zeilen zum Aufklappen: links der Name, rechts grau der Wert, darin ein Formular mit einem „Speichern“. $offen = Kennung der offenen Zeile; mit „ziel“ ist sie ein Link zu diesem Bereich. @param list<array{id:string, name:string, wert:string, inhalt:string, ziel?:string}> $zeilen */
    public static function mehr(array $zeilen, string $offen = '', string $titel = 'Mehr zu dieser Terminart'): string {
        $o = '';
        foreach ($zeilen as $z) if (isset($z['ziel'])) $o .= '<a class="kal-mehr" id="' . $z['id'] . '" href="#' . $z['ziel'] . '"><strong>' . self::h($z['name']) . '</strong><span class="muted">' . self::h($z['wert']) . '</span></a>';
        elseif ($z['inhalt'] !== '') $o .= '<details class="kal-mehr" id="' . $z['id'] . '"' . ($z['id'] === $offen ? ' open' : '') . '><summary><strong>' . self::h($z['name']) . '</strong><span class="muted">' . self::h($z['wert']) . '</span></summary><div>' . $z['inhalt'] . '</div></details>';
        return $o === '' ? '' : '<div class="kal-mehrliste">' . ($titel !== '' ? '<h3>' . self::h($titel) . '</h3>' : '') . $o . '</div>';
    }

    /** Zeit davor, Zeit danach und Takt */
    private static function pausen(array $a): string {
        $selbst = Terminarten::taktVonSelbst($a);
        $zahl = static fn(string $feld, string $text): string => '<label class="kal-luft-zahl"><span>' . $text . '</span><input type="number" name="' . $feld . '" min="0" max="60" step="5" value="' . (int)$a[$feld] . '" required> Minuten</label>';
        return '<div class="kal-pausen">' . $zahl('puffer_vor', 'Zeit davor') . $zahl('puffer_nach', 'Zeit danach')
            . '<label class="kal-luft-zahl"><span>Ein Termin beginnt alle</span><input type="number" name="takt" min="5" max="' . Terminarten::DAUER_MAX . '" step="5" value="' . ($selbst ? '' : (int)$a['takt']) . '" placeholder="' . Terminarten::taktSelbst($a) . '"> Minuten <small class="muted">leer = von selbst</small></label></div>'
            . '<div class="kal-probe" data-kal-probetext="puffer" aria-live="polite">' . self::pausenSatz($a) . '</div>';
    }

    /** „Fr 08:00–12:00: 8 Termine, 08:00, 08:30, 09:00 … Der Patient sieht nur den Beginn.“ */
    private static function pausenSatz(array $a): string {
        foreach (Terminarten::zeiten((string)$a['kennung']) as $t => $zeiten) if ($zeiten) {
            $b = Zeitplan::beginne($a, [$zeiten[0]]);
            return '<p>' . ucfirst($t) . ' ' . Zeit::zeitraeumeText([$zeiten[0]]) . ': <strong>' . self::n(count($b), 'Termin', 'Termine') . '</strong>' . ($b ? ', ' . implode(', ', array_map(Zeit::uhr(...), array_slice($b, 0, 3))) . (count($b) > 3 ? ' …' : '.') : '.') . ' Der Patient sieht nur den Beginn.</p>';
        }
        return '';
    }

    /** Drei Chips; darunter, was das an einem Tag heißt */
    private static function knapp(array $a): string {
        $wert = Besetzung::wert($a);
        $tag = ''; $n = $halb = 0;
        foreach (Terminarten::zeiten((string)$a['kennung']) as $t => $zeiten) if ($zeiten) {
            $tag = Zeit::TAGE[$t]; $n = Zeitplan::zahl($a, [$zeiten]);
            foreach ($zeiten as $z) foreach (Zeitplan::beginne($a, [$z]) as $m) if (!Besetzung::gestrichen($a, 50, $z[0], $m)) $halb++;
            break;
        }
        $chips = $texte = '';
        foreach (Besetzung::WAHL as $w => $text) {
            $chips .= self::chip('radio', 'knapp', (string)$w, $text, $w === $wert, ' data-kal-knapp');
            $satz = match ($w) { 100 => 'Es ändert sich nichts, auch wenn jemand fehlt.', 50 => 'Von ' . self::n($n, 'Zeit', 'Zeiten') . ' am ' . $tag . ' bleiben ' . $halb . '. Vergebene Termine bleiben.', default => 'An so einem Tag gibt es keine freien Zeiten. Vergebene Termine bleiben.' };
            $texte .= '<span data-kal-knapp-text="' . $w . '"' . ($w === $wert ? '' : ' hidden') . '>' . self::h($satz) . '</span>';
        }
        return '<p>Fehlt jemand im Team:</p><div class="vg-chips" role="group" aria-label="Welche Zeiten bleiben">' . $chips . '</div><p class="kal-probe">' . $texte . '</p>' . self::erkannt();
    }

    /** Höchstzahl am Tag und in der Woche; darunter, was das heißt */
    private static function hoechstzahl(array $a): string {
        $zahl = static fn(string $feld, string $danach, string $sonst): string => '<label class="kal-luft-zahl"><span>Höchstens</span><input type="number" name="' . $feld . '" min="1" max="' . Obergrenze::MAX[$feld] . '" value="' . $a[$feld] . '" aria-label="' . $sonst . '"> ' . $danach . '</label>';
        return '<div class="kal-pausen kal-grenze">' . $zahl('max_tag', 'am Tag', 'Höchstens am Tag') . $zahl('max_woche', 'in der Woche', 'Höchstens in der Woche') . '</div>'
            . '<div class="kal-probe" data-kal-probetext="grenze" aria-live="polite">' . self::grenzHtml($a) . '</div><p class="muted">Leer = ohne Grenze. Es zählen alle Termine dieser Art, auch eingeschobene.</p>';
    }

    private static function grenzHtml(array $a): string { return implode('', array_map(static fn(string $s): string => '<p>' . self::h($s) . '</p>', self::grenzSaetze($a))); }

    /** Was heißt das für die gewöhnliche Woche? Je Grenze ein Satz. @return list<string> */
    private static function grenzSaetze(array $a): array {
        $voll = ['', 0]; $summe = 0;
        foreach (self::moeglich($a) as $t => $n) { $summe += $n; if ($n > $voll[1]) $voll = [Zeit::TAGE[$t], $n]; }
        $o = [];
        foreach (['max_tag' => [$voll[1], ' am ' . $voll[0], 'an einen Tag'], 'max_woche' => [$summe, ' in der Woche', 'in eine Woche']] as $feld => [$n, $wann, $passt]) {
            if (($max = $a[$feld]) === null || !$n) continue;
            if ((int)$max >= $n) { $o[] = 'Es passen nur ' . $n . ' ' . $passt . '. Die Grenze wirkt so nicht.'; continue; }
            $online = OnlineArten::weg($a) === 'alle' ? intdiv((int)$max * (int)$a['homepage_anteil'], 100) : -1;
            $o[] = self::n($n, 'Zeit', 'Zeiten') . $wann . ', höchstens ' . $max . ((int)$max === 1 ? ' wird' : ' werden') . ' vergeben.' . match (true) { $online < 0 => '', $online === 0 => ' Davon geht keine online.', $online === 1 => ' Davon geht höchstens 1 online.', default => ' Davon gehen höchstens ' . $online . ' online.' };
        }
        if ($o && OnlineArten::weg($a) !== 'alle' && !str_contains(end($o), 'wirkt so nicht')) $o[] = 'Mehr geht nur mit Rückfrage.';
        return $o;
    }

    /** Woran der Kalender merkt, dass jemand fehlt: Modul Personal oder von Hand am Tag */
    private static function erkannt(): string {
        $satz = match (Besetzung::personal()) { 'an' => 'Praxisherz erkennt es an der Mindestbesetzung im Modul Personal. Am Tag lässt es sich umstellen.', 'ohne' => 'Im Modul Personal ist keine Mindestbesetzung eingetragen.', default => 'Sie stellen es am Tag selbst ein, mit „Unterbesetzt“ unter der Tagesliste.' };
        $m = kal_modul()->menue();
        $pfad = array_search('personal', $m['ids'], true);
        $darf = is_string($pfad) && (!isset($m['rechte'][$pfad]) || in_array('urlaub', $m['rechte'][$pfad], true));      // die Mindestbesetzung ändert dort, wer Urlaub verwaltet; wer dort alles darf, hat keine Liste
        return '<p class="muted">' . $satz . (Besetzung::personal() === 'ohne' && $darf ? ' <a href="' . self::h($pfad) . 'einstellungen#mindestbesetzung">Eintragen</a>' : '') . '</p>';
    }

    /** „Luft lassen“: Schalter mit Zahl, darunter gleich, welche Zeiten das wären. */
    private static function luft(array $a): string {
        $an = (int)$a['luft'];
        $texte = '';
        for ($n = Terminarten::LUFT_MIN; $n <= Terminarten::LUFT_MAX; $n++) if ($satz = self::luftSaetze(['luft' => $n] + $a)) $texte .= '<span data-kal-luft-text="' . $n . '"' . ($n === ($an ?: 5) ? '' : ' hidden') . '>' . implode('<br>', $satz) . '</span>';
        return '<div class="kal-luft"><label class="check"><input type="checkbox" name="luft_an" value="1"' . ($an ? ' checked' : '') . '> Luft lassen</label><div class="kal-luft-innen"><label class="kal-luft-zahl">Nach je <input type="number" name="luft" min="' . Terminarten::LUFT_MIN . '" max="' . Terminarten::LUFT_MAX . '" value="' . ($an ?: 5) . '" aria-label="Zahl der Termine" data-kal-luft> Terminen eine Zeit frei lassen</label>'
            . ($texte !== '' ? '<p>' . $texte . '</p>' : '') . '<p class="muted">Diese Zeiten schlägt der Kalender nie vor, und sie gehen nie online. Sie können sie jederzeit selbst vergeben.</p></div></div>';
    }

    /** Je Zeitraum ein Satz, welche Zeiten Luft wären (reiner Text). @return list<string> */
    private static function luftSaetze(array $a): array {
        $raeume = [];
        foreach (Terminarten::zeiten((string)$a['kennung']) as $zeiten) foreach ($zeiten as [$von, $bis]) $raeume["$von-$bis"] = [$von, $bis];
        $o = [];
        foreach (array_slice($raeume, 0, 4) as [$von, $bis]) {
            $l = Frei::luftZeiten($a, $von, $bis);
            $o[] = Zeit::uhr($von) . '–' . Zeit::uhr($bis) . ' Uhr: ' . self::n($l['zahl'], 'Zeit', 'Zeiten') . ', ' . ($l['luft'] ? count($l['luft']) . ' davon Luft (' . implode(', ', $l['luft']) . ')' : 'keine Luft, dafür ist der Zeitraum zu kurz') . '.';
        }
        return $o;
    }

    /** Name, Dauer und Hinweise; $dazu = weitere Felder darunter (fertiges HTML) */
    private static function felder(array $a, string $dazu = ''): string {
        $sym = '';
        foreach (array_unique([(string)$a['symbol'], ...self::SYMBOLE]) as $s) $sym .= '<label title="' . $s . '"><input type="radio" name="symbol" value="' . self::h($s) . '"' . ($s === $a['symbol'] ? ' checked' : '') . ' aria-label="' . self::h($s) . '">' . self::ico($s) . '</label>';
        $farben = '';
        for ($i = 1; $i <= 20; $i++) $farben .= '<label class="pf-' . $i . '"><input type="radio" name="farbe" value="' . $i . '"' . ($i === (int)$a['farbe'] ? ' checked' : '') . ' aria-label="Farbe ' . $i . '"></label>';
        return '<label>Name<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required></label><label>Dauer in Minuten<input type="number" name="dauer" min="' . Terminarten::DAUER_MIN . '" max="' . Terminarten::DAUER_MAX . '" step="5" value="' . (int)$a['dauer'] . '" required></label>'
            . '<label>Hinweis in der SMS <small class="muted">freiwillig, ohne den Grund des Termins</small><input name="hinweis" maxlength="120" value="' . self::h((string)$a['hinweis']) . '"></label>'
            . $dazu . '<details class="kal-aussehen"><summary>Farbe und Symbol</summary><div class="kal-farben" role="group" aria-label="Farbe">' . $farben . '</div><div class="kal-symbole" role="group" aria-label="Symbol">' . $sym . '</div></details>';
    }

    private static function neu(): string {
        return self::form('art-speichern', ['art' => ''], '<h3>Neue Terminart</h3><p class="muted">Die Zeiten tragen Sie im nächsten Schritt ein.</p>' . self::felder(['name' => '', 'dauer' => 15, 'hinweis' => '', 'farbe' => 2, 'symbol' => 'kalender']) . '<button class="primary">Anlegen</button>', 'kal-schmal kal-einst');
    }
}
