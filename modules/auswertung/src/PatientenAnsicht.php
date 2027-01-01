<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Patienten: links die Liste, rechts der Patient mit seinen Fragen. Nur mit dem Recht „patienten“. Namen stehen nur in der Seite, nie in der Adresse; dort steht höchstens die Kennung aus Patienten. */
class PatientenAnsicht extends Ansicht {
    /** Drei Reiter: einen nach dem anderen prüfen, alle mit einer Frage auf einmal, Abgelehntes nachmelden */
    private const UNTER = ['/patienten' => 'Prüfen', '/patienten/listen' => 'Listen', '/patienten/nachmelden' => 'Nachmelden'];
    /** Steht unter „Listen“ hinter den Listen selbst; „Regeln“ nur, wenn man dort ist (Weg: Je Regel, Einstellungen) */
    private const DAZU = ['/patienten/suche' => 'Ziffern suchen', '/patienten/uebersicht' => 'Je Regel', '/patienten/regeln' => 'Regeln'];
    private const BEREICHE = ['tag' => 'Letzter Tag', 'quartal' => 'Quartal', 'fertig' => 'Erledigt'];
    private const ZEIGEN = 150;
    protected const FEST = 'Nur eintragen, was gemacht und dokumentiert ist.';

    /** Reiter und bei „Listen“ die zweite Zeile. @param string $liste gezeigte Liste @param string $q ihr Quartal */
    protected static function unter(string $route, string $liste = '', string $q = ''): string {
        $hier = isset(self::DAZU[$route]) ? '/patienten/listen' : $route; $o = '<nav class="unter-reiter" aria-label="Patienten">';
        foreach (self::UNTER as $p => $t) $o .= '<a href="' . self::a($p) . '"' . ($p === $hier ? ' aria-current="page"' : '') . '>' . $t . (($n = ['/patienten/nachmelden' => Nachmelden::offen(...)][$p] ?? null) !== null && ($n = $n()) > 0 ? '<span class="n">' . Zahl::tausend($n) . '</span>' : '') . '</a>';
        if ($hier !== '/patienten/listen') return $o . '</nav>';
        $mit = $q === '' ? [] : ['q' => $q]; $l = []; foreach (Ansicht::$patienten ? Ziffernsuche::alleListen() : [] as $id => [$t]) $l[] = ['/patienten/listen?' . http_build_query($mit + ['l' => $id]), $t, $id === $liste];
        foreach (self::DAZU as $p => $t) if ($p === $route || $p !== '/patienten/regeln') $l[] = [$p . ($mit && $p !== '/patienten/regeln' ? '?' . http_build_query($mit) : ''), $t, $p === $route];
        return $o . '</nav>' . self::teilzeile($l, 'Liste');
    }
    /** Gewünschtes Quartal, sonst das laufende. Bis zur Abgabefrist das vorige, solange niemand „Abrechnung abgeschickt“ geklickt hat; danach nur noch, wenn das laufende leer ist. */
    protected static function quartalWahl(\PraxisherzModul $k, mixed $wunsch): string {
        $l = Patienten::wahl();
        if (is_string($wunsch) && in_array($wunsch, $l, true)) return $wunsch;
        return isset($l[1]) && Abgabe::offen($l[1]) ? $l[1] : self::quartalJetzt($k, null);
    }
    /** Wie quartalWahl, aber ohne Wunsch das laufende: für Listen zum Einladen, das Fenster am Patienten und die Zahl in der Seitenleiste */
    protected static function quartalJetzt(\PraxisherzModul $k, mixed $wunsch): string {
        $l = Patienten::wahl();
        if (is_string($wunsch) && in_array($wunsch, $l, true)) return $wunsch;
        return isset($l[1]) && !Patienten::treffer($k, $l[0]) ? $l[1] : $l[0];
    }
    /** Zeile mit dem Quartal und dem Stand; darunter, was nicht stimmt */
    protected static function lagezeile(string $q, string $route): string {
        $s = Patienten::stand(); $o = '<div class="aw-zeit"><nav class="vg-chips" aria-label="Quartal">';
        foreach (Patienten::wahl() as $x) $o .= '<a class="vg-chip' . ($x === $q ? ' on' : '') . '" href="' . self::a($route . '?q=' . $x) . '"' . ($x === $q ? ' aria-current="true"' : '') . '>' . Quartal::name($x) . '</a>';
        $o .= '</nav><p class="muted aw-stand">Aus der Sicherung vom ' . Quartal::tag(Sicherung::tag($s['stand'])) . '</p></div>' . (Patienten::laeuft() ? '<p class="muted aw-stand" role="status">Die Fragen werden gerade neu gerechnet. Bitte gleich noch einmal laden.</p>' : '');
        $o .= self::abgabezeile($q, $route); [$g, $n] = Patienten::gefunden(); $t = Patienten::tage($s); $f = Einst::lesen('hinweise.fehler');
        if (is_array($f) && $f['grund'] === 'wenig') $o .= self::warnung('In der neuen Sicherung stehen deutlich weniger Patienten.', 'Angezeigt wird deshalb der bisherige Stand.' . (self::$r['admin'] ? '' : ' Bitte einem Admin sagen.'), self::$r['admin'] ? self::form('hinweise-wenig', [], '<button class="secondary" data-frage="Neuen Stand übernehmen?">Beim nächsten Mal übernehmen</button>', 'inline') : '');
        elseif (($w = self::grund()) !== null) $o .= self::warnung(self::h($w[0]) . '.', self::h($w[1]) . ' Angezeigt wird der bisherige Stand.');
        elseif ($t >= Patienten::ALT) $o .= self::warnung('Seit ' . $t . ' Tagen kam nichts Neues.', 'Nach ' . Patienten::TAGE . ' Tagen werden die Hinweise gelöscht.');
        elseif ($n > 0 && $g < $n * 0.9) $o .= self::warnung(Zahl::tausend($n - $g) . ' von ' . Zahl::tausend($n) . ' Patienten stehen nicht im Verzeichnis.', 'Bei ihnen fehlen Name, Alter und Geschlecht. Fragen, die das Alter brauchen, gibt es dann nicht.');
        if (($s['ausgelassen'] ?? 0) > 0) $o .= '<p class="muted aw-stand">' . ($s['ausgelassen'] === 1 ? 'Ein Patient fehlt hier, weil Angaben in T2med nicht zusammenpassen.' : Zahl::tausend((int)$s['ausgelassen']) . ' Patienten fehlen hier, weil Angaben in T2med nicht zusammenpassen.') . '</p>';
        return $o;
    }
    /** Beim alten Quartal die Frist und „Abrechnung abgeschickt“, danach „Zurückholen“; sonst nichts */
    private static function abgabezeile(string $q, string $route): string {
        $alt = Patienten::quartale()[1] ?? null; if ($alt === null) return ''; $feld = ['q' => $alt, 'weg' => $route];
        if (($f = Abgabe::fertig($alt)) !== null) return '<div class="aw-werkzeug aw-abgabe"><span class="muted">' . Quartal::name($alt) . ': am ' . Quartal::tag($f['tag']) . ' als abgeschickt vermerkt' . ($f['wer'] !== '' ? ' von ' . self::h($f['wer']) : '') . '.</span>' . self::form('abgabe-zurueck', $feld, '<button class="secondary">Zurückholen</button>', 'inline') . '</div>';
        if ($q !== $alt) return '';
        $bis = Abgabe::bis($alt); $kv = Abgabe::eigener() === 0 ? Abgabe::kv($alt) : null; $tag = ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag'][(int)(new \DateTimeImmutable($bis))->format('N')] . ', ' . Quartal::tag($bis);
        return '<div class="aw-werkzeug aw-abgabe"><span>' . (Quartal::heute() > $bis ? 'Die Abgabefrist ist vorbei (' . $tag . ').' : ($kv ? 'Abgabe bei der KV bis ' . $tag . '.' : 'Steht bis ' . $tag . ' vorn.')) . '</span>' . ($kv && ($kv['satz'] ?? '') !== '' ? \PraxisherzModul::hilfe($kv['satz'] . "\n\nNach der Frist öffnet „Prüfen“ von selbst mit dem neuen Quartal.") : '') . self::form('abgabe-fertig', $feld, '<button class="secondary">Abrechnung abgeschickt</button>', 'inline') . '</div>';
    }
    private static function warnung(string $stark, string $text, string $knopf = ''): string { return '<div class="aw-laufend" role="note">' . self::ico('warnung') . '<span><strong>' . $stark . '</strong> ' . $text . '</span>' . $knopf . '</div>'; }

    /** Warum die letzte Lieferung nicht ankam. @return ?array{0:string, 1:string} */
    private static function grund(): ?array {
        $f = Einst::lesen('hinweise.fehler'); if (!is_array($f) || $f['grund'] === 'wenig') return null;
        $s = Empfang::basis($_SERVER)['hinweise_stand'];      // Die Basis kennt auch den Bericht des Agents und sagt es genauer
        if (is_string($s['text'] ?? null) && ($s['klasse'] ?? '') === 'err') return [rtrim((string)strstr($s['text'], '. ', true) ?: $s['text'], '.'), is_string($s['schritt'] ?? null) && $s['schritt'] !== '' ? 'Nächster Schritt: ' . rtrim($s['schritt'], '.') . (self::$r['admin'] ? '.' : ' (Admin).') : ''];
        if ($f['grund'] === 'werkzeug') return ['Am T2med-Server fehlt noch etwas', 'Meist die Zustimmung zu „Hinweise je Patient“, sonst der Ordner der Sicherungen oder das Leseprogramm. Was genau, sieht ein Admin unter Einrichtung → T2med → Zahlen aus T2med.'];
        if ($f['grund'] === 'format') return ['Die Lieferung passte nicht', 'Bitte zuerst Praxisherz und das Modul Auswertung aktualisieren, dann „Jetzt lesen“ wählen. Hilft das nicht, geben Sie diese Zeile weiter: ' . (string)($f['stelle'] ?? 'ohne Angabe')];
        return SicherungAnsicht::GRUND[$f['grund']] ?? SicherungAnsicht::GRUND['format'];
    }
    /** Ändert sich mit allem, was die Seite ohne Patienten zeigt (für die Abfrage der offenen Seite) */
    public static function kennung(array $basis): string { return substr(hash('sha256', (string)json_encode([$basis['hinweise'] !== '', Patienten::stand() !== null, $basis['hinweise_stand']])), 0, 16); }

    /** Noch keine Lieferung, gescheitert oder gelöscht. Was gerade ist, sagt die Basis mit denselben Sätzen wie auf ihrer Karte; die Seite erneuert sich von selbst (auswertung.js). */
    public static function ohne(array $basis, string $route = '/patienten'): string {
        $s = $basis['hinweise_stand']; $t = static fn(string $n): string => is_string($s[$n] ?? null) ? $s[$n] : ''; $admin = (aw_modul()->menue()['admin'] ?? false) === true; $weg = '/verwaltung/t2med?reiter=auswertung#hinweise';
        $o = self::kopfzeile($route) . (self::$r['patienten'] && Nachmelden::da() ? '<p><a class="button secondary" href="' . self::a('/patienten/nachmelden') . '">Nachmelden und prüfen' . (($n = Nachmelden::offen()) > 0 ? ' (' . Zahl::tausend($n) . ')' : '') . '</a></p>' : '') . '<section class="card" data-aw-wartet="' . self::kennung($basis) . '" data-abfrage="/patienten/stand" data-weiter="' . $route . '" data-basis="' . self::h(aw_basis()) . '">';
        if ($basis['hinweise'] === '') return $o . \PraxisherzModul::leer('team', ($route === '/dmp' ? 'Wer im DMP ist, liest Praxisherz erst, wenn die Hinweise je Patient eingeschaltet sind.' : 'Hinweise je Patient sind ausgeschaltet.') . ($admin ? '' : ' Einschalten kann sie ein Admin unter Einrichtung → T2med → Zahlen aus T2med.'), $admin ? ' <a class="button" href="' . $weg . '">Einschalten</a>' : '') . '</section>';
        $dmp = $route === '/dmp'; $o .= '<h2>' . ($dmp ? 'Noch nichts zum DMP bekannt' : 'Noch keine Patienten') . '</h2>' . \PraxisherzModul::quellen('sicherung');
        if ($t('text') === '') return $o . '<p>Nach der nächsten Sicherung von T2med ' . ($dmp ? 'steht hier, wer in diesem Quartal eine Dokumentation braucht.' : 'stehen hier die Patienten, bei denen sich ein Blick in die Abrechnung lohnt.') . '</p>' . ($dmp && $admin ? '<p><a class="button secondary" href="/verwaltung/sicherung">Zur Sicherung</a></p>' : '') . '</section>';
        $schritt = ($s['sofort'] ?? false) === true ? 'Noch einmal lesen' : rtrim($t('schritt'), '.'); $link = $t('link') !== '' ? $t('link') : $weg;
        $bis = '<div role="status"><p' . ($t('klasse') === 'err' ? ' class="error"' : '') . '><span class="tag ' . self::h($t('klasse')) . '">' . self::h($t('tag')) . '</span> ' . self::h($t('text')) . '</p>'
            . ($schritt === '' ? '' : '<p><strong>Nächster Schritt' . ($admin ? '' : ' (Admin)') . ':</strong> ' . ($admin ? '<a href="' . self::h($link) . '">' . self::h($schritt) . '</a>' : self::h($schritt)) . '.</p>') . '</div>';
        return $o . SicherungAnsicht::kasten('patienten', $bis, true) . '<p class="muted">Diese Seite erneuert sich von selbst.</p></section>';
    }

    // ---- Liste
    /** Auswahl aus Adresse oder Formular: Gruppe, KV | HZV | Privat, eine Regel; '' = alle. @return array{art:string, wo:string, r:string} */
    private static function filter(array $in): array {
        $t = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        return ['art' => isset(Pruefliste::GRUPPEN[$t('art')]) ? $t('art') : '', 'wo' => isset(Pruefliste::orte()[$t('wo')]) ? $t('wo') : '', 'r' => $t('r') !== '' && in_array($t('r'), array_column(Patienten::paket()['regeln'] ?? [], 'kennung'), true) ? $t('r') : ''];
    }
    /** Fragen, die in diese Liste gehören; Chroniker- und HZV-Listen stehen unter „Listen“ */
    private static function sichtbar(array $l, array $f = []): array {
        return array_values(array_filter($l, static fn(array $h): bool => $h['gruppe'] !== '' && (($f['art'] ?? '') === '' || $h['gruppe'] === $f['art']) && (($f['wo'] ?? '') === '' || $h['wo'] === $f['wo']) && (($f['r'] ?? '') === '' || $h['kennung'] === $f['r'])));
    }
    /** @return array{alle:array<string,array<string,mixed>>, zahl:array<string,int>, tag:string} */
    private static function auswahl(\PraxisherzModul $k, string $q, string $bereich, array $f): array {
        $t = Patienten::treffer($k, $q); $tag = ''; $ende = Quartal::ende($q); $aus = []; $zahl = ['tag' => 0, 'quartal' => 0, 'fertig' => 0];
        foreach ($t as $x) if ($x['tag'] > $tag && $x['tag'] <= $ende) $tag = $x['tag'];
        foreach ($t as $n => $x) {
            $offen = self::sichtbar($x['offen'], $f); $fertig = self::sichtbar($x['fertig'], $f);      // die Zahlen an den Reitern gelten für die gewählte Auswahl
            if ($offen) $zahl['quartal']++; if ($offen && $x['tag'] === $tag) $zahl['tag']++; if ($fertig) $zahl['fertig']++;
            $l = $bereich === 'fertig' ? $fertig : $offen;
            if ($l && ($bereich !== 'tag' || $x['tag'] === $tag)) $aus[$n] = ['liste' => $l] + $x;
        }
        uasort($aus, static fn(array $a, array $b): int => [$a['liste'][0]['wichtigkeit'], $b['tag'], $a['nr']] <=> [$b['liste'][0]['wichtigkeit'], $a['tag'], $b['nr']]);
        return ['alle' => $aus, 'zahl' => $zahl, 'tag' => $tag];
    }
    /** Offene Fragen eines Patienten, das Wichtigste zuerst (Fenster „Offene Ziffern“). @return array{0:string, 1:list<array<string,mixed>>} Quartal und Fragen */
    public static function offene(\PraxisherzModul $k, string $n): array {
        $q = self::quartalJetzt($k, null); $l = self::sichtbar(Patienten::treffer($k, $q)[$n]['offen'] ?? []);
        usort($l, static fn(array $a, array $b): int => $a['wichtigkeit'] <=> $b['wichtigkeit']);
        return [$q, $l];
    }
    /** Kennung der Warnung „HZV-Vertretung vergessen“ */
    public const WARNUNG = 'hzv-vertretung-vergessen';
    /** Eine Warnung steht rot und vor allen Fragen (Wichtigkeit 0) */
    public static function warnt(array $h): bool { return $h['wichtigkeit'] === 0; }
    /** Kurzer Titel einer Warnung in Listen */
    private static function warntext(array $h): string { return $h['kennung'] === self::WARNUNG ? 'HZV-Vertretung vergessen?' : 'HZV-Vertretung: Ziffern bei der KV?'; }
    /** Zahl der Patienten eines Quartals mit einer Warnung */
    public static function warnungen(\PraxisherzModul $k, string $q): int { return count(array_filter(self::auswahl($k, $q, 'quartal', [])['alle'], static fn(array $x): bool => self::warnt($x['liste'][0]))); }
    /** Zahl der Patienten mit Fragen vom letzten Tag, für den Zähler in der Seitenleiste; wer eine Warnung hat, zählt schon dort */
    public static function offen(\PraxisherzModul $k): int { return count(array_filter(self::auswahl($k, self::quartalJetzt($k, null), 'tag', [])['alle'], static fn(array $x): bool => !self::warnt($x['liste'][0]))); }

    /** @param array<string,array<string,mixed>> $alle */
    private static function zeilen(array $alle, array $namen, string $aktiv, array $dazu): string {
        $o = '';
        foreach ($alle as $n => $x) {
            $h = $x['liste'][0]; $p = $namen[$x['nr']] ?? null; [$marke, , $farbe] = Pruefliste::GRUPPEN[$h['gruppe']]; $warnt = self::warnt($h);
            $o .= '<div class="vg-zeile ' . $farbe . ($n === $aktiv ? ' aktiv' : '') . '"><a class="vg-zeile-kopf" href="' . self::a('/patienten?' . http_build_query($dazu + ['p' => $n])) . '#aw-patient"' . ($n === $aktiv ? ' aria-current="true"' : '') . '><span><strong>' . self::h($name = Personen::name($p, $n)) . '</strong><small>'
                . self::h($warnt ? 'Warnung · ' . self::warntext($h) : Pruefliste::WO[$h['wo']] . ' · ' . $marke . (($z = $h['ziffern'][0] ?? '') !== '' ? ' ' . $z : ' ' . $h['bereich'])) . '</small></span>' . (count($x['liste']) > 1 ? '<span class="tag">' . count($x['liste']) . '</span>' : '') . '</a>' . self::akte($p, (string)$x['nr'], $name) . '</div>';
        }
        return $o;
    }
    /** Suche über alle Patienten der Liste; der Suchtext kommt im Körper der Anfrage. @return array{html:string, zahl:int} */
    public static function suchen(\PraxisherzModul $k, array $in): array {
        Auslassen::$auch = ($in['aus'] ?? '') === '1';
        $q = self::quartalWahl($k, $in['q'] ?? null); $b = isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : 'tag'; $f = self::filter($in); $w = trim(mb_substr(is_string($in['text'] ?? null) ? $in['text'] : '', 0, 60));
        $alle = self::auswahl($k, $q, $b, $f)['alle'];
        if ($w !== '') {
            $nr = Personen::suchen($w); $z = strtoupper($w); $ziffer = preg_match('/\d/', $w) === 1;
            $alle = array_filter($alle, static fn(array $x, string $n): bool => isset($nr[$x['nr']]) || Patienten::zeichen($n) === $z || ($ziffer && (bool)array_filter($x['liste'], static fn(array $h): bool => (bool)array_filter($h['ziffern'], static fn(string $y): bool => str_contains($y, $z)))), ARRAY_FILTER_USE_BOTH);
        }
        $n = count($alle); $alle = array_slice($alle, 0, self::ZEIGEN, true);
        return ['html' => $alle ? self::zeilen($alle, Personen::namen(array_column($alle, 'nr')), is_string($in['p'] ?? null) ? $in['p'] : '', self::dazu($q, $b, $f)) : '<p class="vg-leer">Nichts gefunden.</p>', 'zahl' => $n];
    }
    /** Aus einer Liste geöffnet: nach dem Erledigen dorthin zurück */
    private static function vonListe(array $in): array { return isset(Ziffernsuche::alleListen()[$in['l'] ?? '']) ? ['l' => $in['l']] + (isset((ChronikerListe::GRUPPEN + ChronikerListe::MEHR)[$in['g'] ?? '']) ? ['g' => $in['g']] : []) + array_filter(['ot' => ($in['ot'] ?? '') === '1' ? '1' : '', 'sort' => ($in['sort'] ?? '') === 'alt' ? 'alt' : '', 'aus' => Auslassen::$auch ? '1' : '']) : []; }
    private static function dazu(string $q, string $b, array $f): array { return ['q' => $q, 'b' => $b] + array_filter($f, static fn(string $x): bool => $x !== '') + (Auslassen::$auch ? ['aus' => '1'] : []); }

    public static function seite(\PraxisherzModul $k, array $in): string {
        $q = self::quartalWahl($k, $in['q'] ?? null); $o = self::kopfzeile('/patienten') . self::unter('/patienten') . self::lagezeile($q, '/patienten');
        $f = self::filter($in); $b = isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : ''; if ($b === '' && $q !== Quartal::laufend()) $b = 'quartal';       // beim alten Quartal sagt der letzte Tag nichts
        $w = self::auswahl($k, $q, $b === '' ? 'tag' : $b, $f);
        if ($b === '' && !$w['alle'] && $w['zahl']['quartal'] > 0) $w = self::auswahl($k, $q, $b = 'quartal', $f);
        $b = $b === '' ? 'tag' : $b; $alle = $w['alle']; $schluessel = array_map('strval', array_keys($alle)); $wunsch = is_string($in['p'] ?? null) && preg_match('/^[0-9a-f]{20}$/D', $in['p']) ? $in['p'] : '';
        // Vom Hinweis an der Patientenkarte: den Patienten auch zeigen, wenn er nicht in dieser Liste steht
        if ($wunsch !== '' && !isset($alle[$wunsch])) $wunsch = isset(Patienten::treffer($k, $q)[$wunsch]) || Patienten::eins($k, $wunsch) !== null ? $wunsch : '';
        $aktiv = $wunsch !== '' ? $wunsch : ($schluessel[0] ?? ''); $dazu = self::dazu($q, $b, $f) + self::vonListe($in);
        $zeigen = array_slice($alle, 0, self::ZEIGEN, true); if (isset($alle[$aktiv])) $zeigen += [$aktiv => $alle[$aktiv]];
        $namen = Personen::namen([...array_column($zeigen, 'nr'), ...($aktiv !== '' ? [(string)(Patienten::eins($k, $aktiv)['nr'] ?? '')] : [])]);
        $o .= '<div class="aw-pat' . ($wunsch !== '' ? ' mit-wahl' : '') . '"><aside class="vg-spalte" data-aw-patliste data-suche="' . self::a('/patienten/finden') . '" data-csrf="' . self::h(self::$csrf) . '" data-wahl="' . self::h((string)json_encode($dazu + ['p' => $aktiv])) . '"><div class="vg-kopf"><h2>Patienten prüfen</h2></div><div class="vg-reiter">';
        foreach (self::BEREICHE as $id => $t) $o .= '<a class="vg-tab" href="' . self::a('/patienten?' . http_build_query(self::dazu($q, $id, $f))) . '"' . ($id === $b ? ' aria-current="page"' : '') . ($id === 'tag' && $w['tag'] !== '' ? ' title="' . Quartal::tag($w['tag']) . '"' : '') . '>' . $t . '<span class="n">' . Zahl::tausend($w['zahl'][$id]) . '</span></a>';
        $o .= '</div><div class="aw-patsuche"><input type="search" placeholder="Name oder Ziffer suchen" aria-label="Name oder Ziffer suchen" maxlength="60" autocomplete="off" hidden><details class="aw-aelter"' . ($f['art'] . $f['wo'] !== '' ? ' open' : '') . '><summary class="ib" title="Filtern" aria-label="Filtern">' . self::ico('filter') . '</summary>';
        foreach (['art' => ['Art', ['' => 'Alle'] + array_map(static fn(array $x): string => $x[0], Pruefliste::GRUPPEN)], 'wo' => ['Versorgung', ['' => 'Alle'] + Pruefliste::orte()]] as $n => [$titel, $l]) {
            $o .= '<nav class="vg-chips" aria-label="' . $titel . '">';
            foreach ($l as $id => $t) $o .= '<a class="vg-chip' . ((string)$id === $f[$n] ? ' on' : '') . '" href="' . self::a('/patienten?' . http_build_query(self::dazu($q, $b, [$n => (string)$id, 'r' => ''] + $f))) . '">' . $t . '</a>';
            $o .= '</nav>';
        }
        $o .= '</details></div>' . ($f['r'] !== '' ? '<p class="aw-nur"><span>Nur: ' . self::h((string)(array_column(Patienten::paket()['regeln'], 'frage', 'kennung')[$f['r']] ?? '')) . '</span> <a href="' . self::a('/patienten?' . http_build_query(self::dazu($q, $b, ['r' => ''] + $f))) . '">Alle zeigen</a></p>' : '') . '<div class="vg-liste" data-tasten-liste>' . ($zeigen ? self::zeilen($zeigen, $namen, $aktiv, $dazu) : '<p class="vg-leer">' . ['tag' => 'Vom letzten Tag ist nichts offen.', 'quartal' => 'In diesem Quartal ist nichts offen.', 'fertig' => 'Noch nichts erledigt.'][$b] . '</p>') . '</div>'
            . (count($alle) > self::ZEIGEN ? '<p class="vg-leer">' . Zahl::tausend(self::ZEIGEN) . ' von ' . Zahl::tausend(count($alle)) . ', das Wichtigste zuerst. Weitere über die Suche.</p>' : '')
            . Auslassen::satz(count(array_filter(Patienten::treffer($k, $q), static fn(array $x): bool => self::sichtbar($x['aus'], $f) !== [])), self::a('/patienten?' . http_build_query(['aus' => Auslassen::$auch ? '' : '1'] + self::dazu($q, 'quartal', $f)))) . '</aside>';
        return $o . '<div class="aw-patient" id="aw-patient">' . ($aktiv !== '' ? self::patient($k, $aktiv, $q, $dazu, $schluessel, $namen) : '<section class="card">' . \PraxisherzModul::leer($b === 'fertig' ? 'liste' : 'haken', $b === 'fertig' ? 'Noch nichts erledigt.' : 'Alles angesehen.', $b !== 'quartal' && $w['zahl']['quartal'] > 0 ? '<a class="button secondary" href="' . self::a('/patienten?' . http_build_query(self::dazu($q, 'quartal', $f))) . '">Weiter mit dem Quartal</a>' : '') . '</section>') . '</div></div>';
    }

    // ---- Patient
    private static function patient(\PraxisherzModul $k, string $n, string $q, array $dazu, array $schluessel, array $namen): string {
        $d = Patienten::eins($k, $n); if ($d === null) return '<section class="card">' . \PraxisherzModul::leer('person', 'Dieser Patient ist nicht mehr dabei.') . '</section>';
        $t = Patienten::treffer($k, $q)[$n] ?? ['offen' => [], 'fertig' => []]; $p = $namen[(string)$d['nr']] ?? null; $alter = Personen::alter($p['geburt'] ?? ''); $hzv = array_column(array_filter($d['hzv'] ?? [], static fn(array $x): bool => $x[1] === 'aktiv'), 0);
        $info = implode(' · ', array_filter([$p !== null && $p['geburt'] !== '' ? 'geb. ' . Quartal::tag($p['geburt']) : '', $alter !== null ? $alter . ' Jahre' : '', 'Nr. ' . $d['nr'], Auslassen::ist((string)$d['nr']) ? 'nicht mehr bei uns' : '', Termine::t2med() && ($naechster = Termine::tag($d)) !== '' ? 'nächster Termin ' . Quartal::tag($naechster) : '', $hzv ? 'HZV ' . implode(', ', array_map(static fn(string $v): string => (new Gruppen())->vertrag($v), $hzv)) : (array_filter($d['faelle'], static fn(array $f): bool => $f['b'] === 'ebm') ? 'KV' : 'Privat')]));
        $i = array_search($n, $schluessel, true); $nav = '';
        if ($i !== false) {
            $pfeil = static fn(int $j, string $s, string $t): string => isset($schluessel[$j]) ? '<a class="ib" href="' . self::a('/patienten?' . http_build_query($dazu + ['p' => $schluessel[$j]])) . '#aw-patient" title="' . $t . '" aria-label="' . $t . '">' . self::ico($s) . '</a>' : '<span class="ib aus" aria-hidden="true">' . self::ico($s) . '</span>';
            $nav = '<span class="muted aw-von">' . ($i + 1) . ' von ' . Zahl::tausend(count($schluessel)) . '</span>' . $pfeil($i - 1, 'zurueck', 'Voriger Patient') . $pfeil($i + 1, 'weiter', 'Nächster Patient');
        }
        $o = \PraxisherzModul::patientKarte(['quelle' => $p !== null ? 'telefonbuch' : '', 'nachname' => $p['nachname'] ?? '', 'vorname' => $p['vorname'] ?? '', 'name' => Personen::name($p, $n), 'geburtsdatum' => $p['geburt'] ?? '', 'nummer' => $p !== null ? (string)$d['nr'] : '', 'info' => $info, 'modul' => 'auswertung', 'csrf' => self::$csrf, 'vorgang' => $n], $nav) . self::vertretung($p, $n, $dazu, $d, $q) . DmpAnsicht::karte($k, $n);
        $nach = NachmeldenAnsicht::punkte($k, (string)$d['nr'], $dazu + ['p' => $n]); $o .= '<section class="card aw-fragen">' . $nach; $kasse = $t['offen'] || $nach !== '' ? '' : '<p class="aw-nichts">Zu diesem Patienten ist nichts offen.</p>';
        foreach ($t['offen'] as $h) $o .= self::frage($k, $h, $n, $q, $dazu);
        $o .= $kasse . ($t['offen'] ? '<p class="aw-anzahl">' . (count($t['offen']) === 1 ? 'Ein Hinweis' : count($t['offen']) . ' Hinweise') . '</p><p class="muted aw-fest">Sind alle Hinweise erledigt, kommt von selbst der nächste Patient. ' . self::FEST . '</p>' : '');
        if ($t['fertig']) {
            $o .= '<details class="aw-fertig"' . ($t['offen'] ? '' : ' open') . '><summary>Erledigt (' . count($t['fertig']) . ')</summary><ul class="aw-erledigt">';
            foreach ($t['fertig'] as $h) $o .= '<li><span>' . self::h($h['frage']) . '<small>' . ['geprueft' => 'Geprüft', 'quartal' => 'Ausgeblendet bis zum Quartalsende', 'immer' => 'Für immer ausgeblendet', 'jahr' => ($h['nein']['text'] ?? '') . ', für zwölf Monate ausgeblendet'][$h['erledigt']['art']] . ', ' . self::h($h['erledigt']['wer']) . ', ' . \PraxisherzModul::wann($h['erledigt']['zeit'], true, Quartal::jetzt()) . '</small></span>' . self::form('hinweis-wieder', $dazu + ['p' => $n, 'regel' => $h['kennung']], '<button class="ib" title="Wieder öffnen" aria-label="Wieder öffnen">' . self::ico('zurueck') . '</button>', 'inline') . '</li>';
            $o .= '</ul></details>';
        }
        return $o . '</section>' . HzvAnsicht::karte($d, $alter) . self::bisher($d, $q, $t) . self::lautPatient($k, $d, $n, $dazu, $alter, (string)($p['geschlecht'] ?? ''));
    }
    /** Knopf „Vertretungspatient“ bzw. Hinweis mit „Zurücknehmen“; nur, wenn der Patient sicher im Verzeichnis steht. @param ?array<string,string> $p Eintrag im Verzeichnis */
    private static function vertretung(?array $p, string $n, array $dazu, array $d, string $q): string {
        if ($p === null || $p['geburt'] === '' || !Personen::kenntVertretung()) return '';
        $nr = ltrim($p['nummer'], '0'); $form = static fn(string $wert, string $knopf): string => self::form('vertretung', $dazu + ['p' => $n, 'an' => $wert, 'wer' => self::werHier($p)], $knopf);
        if (!Personen::kenntHzv()) return \PraxisherzModul::vertretung(Auslassen::vertretung($nr), $form);
        $l = self::fremdVertraege(); [$wert, $ab] = Auslassen::hzv($nr); $hzv = ['wert' => $wert, 'ab' => $ab, 'q' => $q, 'vertraege' => $l] + self::laut($d, $q);
        return \PraxisherzModul::vertretung(Auslassen::vertretung($nr), $form, $l || $wert !== '' || $hzv['erkannt'][0] !== '' ? $hzv : null);
    }
    /** Verträge des Landes, die auch das Verzeichnis kennt, dort benannt und geordnet. @return array<string,string> Kennung → Name */
    private static function fremdVertraege(): array { $v = \PraxisherzPatienten::verzeichnis(); return $v === null ? [] : array_intersect_key($v::HZV_VERTRAEGE[(string)Einst::land()] ?? [], Pakete::vertraege((string)Einst::land(), (string)Einst::fach())); }
    /** Was T2med in diesem Quartal sagt: bei einer anderen Praxis oder hier eingeschrieben. @return array{erkannt:array{0:string,1:string,2:string}, eigen:array{0:string,1:string}} wie Verzeichnis::hzvLaut */
    private static function laut(array $d, string $q): array {
        $name = static fn(string $v): string => \PraxisherzPatienten::verzeichnis()::hzvName($v); $o = ['erkannt' => ['', '', ''], 'eigen' => ['', '']];
        foreach ($d['hzv'] ?? [] as [$v, $stand, $wann]) if ($stand === 'aktiv' && $wann <= $q) return ['eigen' => [$name($v), $q]] + $o;
        foreach ([...array_map(static fn(array $x): array => [$x[0], $x[1] === 'vertretung' ? $x[2] : ''], $d['hzv'] ?? []), ...$d['fremd'] ?? []] as [$v, $wann]) if ($wann === $q) return ['erkannt' => [(string)preg_replace('/_S\d+$/D', '', $v), $name($v), $q]] + $o;
        return $o;
    }
    /** Steht hinter der Kennung noch dieselbe Person wie beim Laden der Seite? */
    private static function werHier(array $p): string { return substr(hash('sha256', implode('|', [ltrim($p['nummer'], '0'), $p['nachname'], $p['vorname'], $p['geburt']])), 0, 16); }
    /** So lange (Sekunden) wartet der Klick auf die Basis, damit auch die Patientenkarte schon stimmt */
    private const WARTEN = 2.0;
    /** Als Vertretungspatient markieren oder zurücknehmen: Die Basis führt das Kennzeichen, das Modul meldet nur. @return string Meldung */
    public static function vertretungSetzen(\PraxisherzModul $k, array $in, string $wer): string {
        $t = static fn(string $x): string => is_string($in[$x] ?? null) ? $in[$x] : ''; $neu = 'Hier hat sich etwas geändert. Bitte die Seite neu laden.';
        if (preg_match('/^[0-9a-f]{20}$/D', $t('p')) !== 1 || !in_array($t('an'), ['0', '1', 'hzv'], true)) throw new \InvalidArgumentException($neu);
        if (!Personen::kenntVertretung()) throw new \InvalidArgumentException('Dafür muss zuerst Praxisherz selbst aktualisiert werden.');
        $d = Patienten::eins($k, $t('p')) ?? []; $nr = (string)($d['nr'] ?? ''); $p = $nr === '' ? null : Personen::namen([$nr])[$nr] ?? null; $an = $t('an') === '1';
        if ($p === null || $p['geburt'] === '' || !hash_equals(self::werHier($p), $t('wer'))) throw new \InvalidArgumentException($neu);
        if ($t('an') === 'hzv') { if (!is_string($in['hzv'] ?? null) || ($in['war'] ?? null) !== Auslassen::hzv($nr)[0]) throw new \InvalidArgumentException($neu); return self::hzvSetzen($k, $p, $d, $in['hzv'], $wer, $t('q')); }
        if (Auslassen::vertretung($nr) === $an) return $an ? 'War schon als Vertretungspatient markiert.' : 'War schon zurückgenommen.';
        $hzv = Auslassen::hzv($nr)[0];
        if (!\PraxisherzPatienten::melden(['patient' => ['nummer' => $p['nummer'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburtsdatum' => $p['geburt']], 'nur_nummer' => true, 'vertretung' => $an, 'wer' => $wer])) throw new \InvalidArgumentException('Das Verzeichnis ist gerade nicht erreichbar. Bitte später noch einmal.');
        for ($bis = microtime(true) + self::WARTEN; microtime(true) < $bis && isset(\PraxisherzPatienten::vertretungWartend()[$nr]);) usleep(100000);
        Patienten::zuruecksetzen();      // die Zahlen danach rechnen schon mit dem neuen Stand
        // Die Meldung ist weg, aber es steht nicht so da: Die Basis hat sie abgelehnt (inzwischen andere Nummer oder anderes Geburtsdatum) oder ist gescheitert
        if (Auslassen::vertretung($nr) !== $an) throw new \InvalidArgumentException('Das hat nicht geklappt. Bitte die Seite neu laden und noch einmal versuchen.');
        if ($hzv !== '') Patienten::nurDiesen($k, $nr);      // die Angabe zur HZV geht mit zurück
        return $an ? 'Als Vertretungspatient markiert.' : 'Zurückgenommen: kein Vertretungspatient mehr.';
    }
    /** „HZV bei anderem Arzt“ zu einem Vertretungspatienten: '' (nichts angegeben) | nein | Vertrag. Gilt ab dem Quartal, das auf der Seite steht. @param array<string,string> $p Eintrag im Verzeichnis @return string Meldung */
    private static function hzvSetzen(\PraxisherzModul $k, array $p, array $d, string $wert, string $wer, string $q): string {
        $nr = (string)$d['nr'];
        if (!Personen::kenntHzv()) throw new \InvalidArgumentException('Dafür muss zuerst Praxisherz selbst aktualisiert werden.');
        $l = self::fremdVertraege(); if ($wert !== '' && $wert !== 'nein' && !isset($l[$wert])) throw new \InvalidArgumentException('Diesen Vertrag gibt es hier nicht.');
        if (!Auslassen::vertretung($nr)) throw new \InvalidArgumentException('Bitte zuerst als Vertretungspatient markieren.');
        $q = in_array($q, Patienten::quartale(), true) ? $q : Quartal::laufend(); [$war, $ab] = Auslassen::hzv($nr); $laut = self::laut($d, $q)['erkannt'][2];
        // Dieselbe Antwort noch einmal ist nur dann etwas Neues, wenn sie in diesem Quartal noch nicht gilt (T2med nennt inzwischen eine andere Praxis, oder sie galt erst später)
        if ($war === $wert && ($wert === '' || ($ab <= $q && $laut <= $ab))) return 'Steht schon so da.';
        if (!\PraxisherzPatienten::melden(['patient' => ['nummer' => $p['nummer'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburtsdatum' => $p['geburt']], 'nur_nummer' => true, 'vertretung_hzv' => $wert, 'wer' => $wer] + ($wert === '' ? [] : ['vertretung_hzv_ab' => $q]))) throw new \InvalidArgumentException('Das Verzeichnis ist gerade nicht erreichbar. Bitte später noch einmal.');
        for ($bis = microtime(true) + self::WARTEN; microtime(true) < $bis && isset(\PraxisherzPatienten::vertretungHzvWartend()[$nr]);) usleep(100000);
        Patienten::zuruecksetzen();
        if (Auslassen::hzv($nr) !== ($wert === '' ? ['', ''] : [$wert, $q])) throw new \InvalidArgumentException('Das hat nicht geklappt. Bitte die Seite neu laden und noch einmal versuchen.');
        Patienten::nurDiesen($k, $nr);
        return $wert === '' ? 'Angabe zur HZV zurückgenommen.' : 'HZV bei anderem Arzt: ' . ($l[$wert] ?? 'nein') . '.';
    }
    /** Vorarzt und Vorsorge in anderen Praxen: was der Patient dazu gesagt hat, im Aufnahmebogen oder am Telefon; eintragen und ändern an derselben Stelle */
    private static function lautPatient(\PraxisherzModul $k, array $d, string $n, array $dazu, ?int $alter, string $geschlecht): string {
        $b = $d['bogen'] ?? []; if (!$b && !array_filter($d['faelle'], static fn(array $f): bool => $f['b'] !== 'goae')) return '';
        $bogen = Bogenangaben::imBogen($k, (string)$d['nr']); $gross = static fn(string $t): string => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
        $sagt = ''; $feld = '';
        foreach (Bogenangaben::FELDER as $f => [$name, $werte, $ab]) {
            $w = (string)($b[$f] ?? '');
            if ($w !== '') $sagt .= '<li>' . $gross($name) . ': <strong>' . self::h(Bogenangaben::text($f, $w)) . '</strong> <small class="muted">' . Quartal::tag($b['aus'][$f]['tag']) . ($b['aus'][$f]['wer'] !== '' ? ', eingetragen von ' . self::h($b['aus'][$f]['wer']) : ', Aufnahmebogen') . '</small></li>';
            if ($w === '' && !isset($bogen[$f]) && ($alter !== null && $alter < $ab || $f === 'aorta' && $geschlecht === 'female')) continue;
            $dazuText = isset($bogen[$f]) ? '<small class="muted">Im Bogen vom ' . Quartal::tag($bogen[$f][1]) . ': ' . self::h(Bogenangaben::text($f, $bogen[$f][0])) . '</small>' : '';
            if ($werte === '') $feld .= '<label>' . $gross($name) . '<input name="' . $f . '" value="' . self::h(Bogenangaben::text($f, $w)) . '" maxlength="20" autocomplete="off" placeholder="MM/JJJJ, JJJJ oder nie">' . $dazuText . '</label>';
            else { $feld .= '<label>' . $gross($name) . '<select name="' . $f . '"><option value="">nicht bekannt</option>'; foreach ($werte as $id => $t) $feld .= '<option value="' . $id . '"' . ((string)$id === $w ? ' selected' : '') . '>' . $t . '</option>'; $feld .= '</select>' . $dazuText . '</label>'; }
        }
        return '<section class="card aw-laut" id="laut-patient"><div class="kartenkopf"><h2>Laut Patient</h2>' . \PraxisherzModul::hilfe("Vorarzt und Vorsorge in anderen Praxen: aus dem Aufnahmebogen oder hier eingetragen.\n\nDie Hinweise und der Recall rechnen damit. Was diese Praxis im selben oder einem späteren Jahr abgerechnet hat, geht immer vor.\n\nWas Sie hier eintragen, bleibt, auch wenn ein neuer Bogen kommt.") . '</div>'
            . ($sagt !== '' ? '<ul>' . $sagt . '</ul>' : '')
            . '<details class="how"><summary>' . ($sagt !== '' ? 'Ändern' : 'Eintragen') . '</summary>' . self::form('laut-patient', $dazu + ['p' => $n], '<div class="form-zwei">' . $feld . '</div><p><button class="secondary">Speichern</button></p>') . '</details></section>';
    }

    /** Ziffern als kleine Marken; ab der fünften nur noch die Zahl. @param list<string> $l */
    protected static function marken(array $l): string {
        $o = ''; foreach (array_slice($l, 0, 4) as $z) $o .= '<span class="aw-z">' . self::h((string)$z) . '</span>';
        return $o . (count($l) > 4 ? '<span class="aw-z" title="' . self::h(implode(', ', array_slice($l, 4))) . '">+' . (count($l) - 4) . '</span>' : '');
    }
    /** Eine Zeile je Frage: Marke, Ziffern, kurzer Satz, runde Knöpfe. Begründung und Quelle stehen beim Aufklappen. */
    private static function frage(\PraxisherzModul $k, array $h, string $n, string $q, array $dazu): string {
        [$t, $klasse] = Pruefliste::GRUPPEN[$h['gruppe']] ?? [['chroniker' => 'Chroniker', 'hzv' => 'HZV'][$h['art']] ?? $h['bereich'], 'opt'];
        $tage = array_values(array_unique(array_column($h['daten'], 0))); $felder = $dazu + ['p' => $n, 'regel' => $h['kennung']]; $id = 'aw-a-' . $h['kennung'];
        $zeile = implode(' · ', array_filter([Pruefliste::WO[$h['wo']], implode(', ', array_map(static fn(string $d): string => strlen($d) === 7 ? substr($d, 5) . '/' . substr($d, 0, 4) : Quartal::tag($d, false), array_slice($tage, -3))), $h['grund'] ?? '', isset($h['fuer']) ? 'HZV ' . (new Gruppen())->vertrag($h['fuer']) : '']));
        if ($warnt = self::warnt($h)) [$t, $klasse] = ['Warnung', 'err'];
        $o = '<div class="aw-punkt' . ($warnt ? ' aw-warnt' : '') . '"><details class="aw-hz"><summary><span class="tag' . ($klasse !== '' ? ' ' . $klasse : '') . '">' . self::h($t) . '</span>' . self::marken($h['ziffern']) . '<span class="aw-ftext">' . self::h($h['frage']) . '</span></summary><div class="aw-mehr"><p class="muted">' . self::h($zeile) . '</p><p>' . self::h($h['warum']) . '</p><p class="muted">Quelle: ' . self::h($h['quelle']) . '</p></div></details>' . (isset($h['tun']) ? '<p class="aw-schritt">' . self::h($h['tun']) . (isset($h['fuer']) ? ' <span class="muted">Vertrag: ' . self::h((new Gruppen())->vertrag($h['fuer'])) . '.</span>' : '') . '</p>' : '') . '<div class="aw-tun">' . self::erledigen($h, $felder);
        return $o . self::aufgabeKnopf($k, $id) . '</div>' . self::aufgabe($k, $id, $n) . '</div>';
    }
    /** Runde Knöpfe „Geprüft“ und „Ausblenden“; nennt die Frage Ziffern, dazu „bei uns nicht benutzt“ */
    protected static function erledigen(array $h, array $felder): string {
        $knopf = static fn(string $titel, string $symbol): string => '<button class="ib" title="' . $titel . '" aria-label="' . $titel . '">' . self::ico($symbol) . '</button>';
        $menue = static fn(string $titel, string $symbol, string $inhalt): string => '<details class="aw-wahl"><summary class="ib" title="' . $titel . '" aria-label="' . $titel . '">' . self::ico($symbol) . '</summary><div>' . $inhalt . '</div></details>';
        $o = self::form('hinweis-geprueft', $felder, $knopf('Geprüft', 'haken'), 'inline'); $nie = ZifferAusAnsicht::menue($h, $felder); $einzeln = isset($h['nein']) || !in_array($h['art'], Patienten::IMMER, true);
        if (!$einzeln) return $o . $menue('Ausblenden', 'schliessen', self::form('hinweis-aus', $felder, '<button class="secondary">Bis zum Quartalsende</button>') . self::form('hinweis-immer', $felder, '<button class="secondary">Für immer</button>') . $nie);
        return $o . (isset($h['nein']) ? self::form('hinweis-jahr', $felder, $knopf($h['nein']['text'] . ' (12 Monate ausblenden)', 'schliessen'), 'inline') : self::form('hinweis-aus', $felder, $knopf('Ausblenden bis zum Ende des Quartals', 'schliessen'), 'inline')) . ($nie !== '' ? $menue('Ziffer bei uns nicht benutzt', 'mehr', $nie) : '');
    }
    /** „Aufgabe anlegen“ über das Modul Aufgaben, sonst ''; das Formular steht darunter */
    protected static function aufgabeKnopf(\PraxisherzModul $k, string $id): string {
        return array_search('tasks', $k->menue()['ids'], true) === false ? '' : '<button type="button" class="ib" data-aw-aufgabe="' . $id . '" aria-expanded="false" aria-controls="' . $id . '" title="Aufgabe anlegen" aria-label="Aufgabe anlegen">' . self::ico('checkliste') . '</button>';
    }
    /** Die Aufgabe nennt weder Name noch Ziffer, nur ein Zeichen, das hier in der Suche steht */
    protected static function aufgabe(\PraxisherzModul $k, string $id, string $n): string {
        $pfad = array_search('tasks', $k->menue()['ids'], true); if ($pfad === false) return '';
        return '<form class="aw-aufgabe" id="' . $id . '" data-tasks="' . self::h((string)$pfad) . '" hidden><label>Aufgabe<textarea name="text" maxlength="200" rows="2" required>Auswertung, Patienten: Bitte den Hinweis zu ' . Patienten::zeichen($n) . ' ansehen (dort in die Suche eingeben).</textarea></label><p class="muted">Bitte keinen Namen und keine Ziffer hineinschreiben.</p><div class="form-zwei"><label>Für<select name="an"></select></label><label>Bis<select name="bis"></select></label></div>'
            . '<p><button class="primary">Aufgabe anlegen</button> <button type="button" class="secondary" data-aw-zu>Abbrechen</button></p><p class="aw-stand-aufgabe" role="status"></p></form>';
    }

    /** Welche Ziffern standen in den letzten fünf Quartalen? Zuerst die, um die es geht, der Rest eingeklappt. */
    private static function bisher(array $d, string $q, array $t): string {
        $qs = array_map(static fn(int $i): string => Quartal::minus($q, $i), range(4, 0)); $da = []; $namen = new Gruppen(); $paket = Patienten::paket($q); $mein = Patienten::vertrag($d);
        // HZV: Vertrag und Ziffer gehören zusammen, dieselbe Ziffer eines anderen Vertrags ist eine eigene Zeile
        $id = static fn(string $z, string $b, string $v): string => Patientenhinweise::norm($z, $b) . ($b === 'hzv' ? '|' . Gruppen::stamm($v) : '');
        foreach ($d['faelle'] as $f) if (in_array($f['q'], $qs, true)) foreach ($f['l'] as [, , $z]) foreach ($z as $x) { $n = $id($x, $f['b'], (string)($f['v'] ?? '')); $da[$f['b']][$n] ??= ['text' => $x, 'v' => (string)($f['v'] ?? ''), 'q' => []]; $da[$f['b']][$n]['q'][$f['q']] = ($da[$f['b']][$n]['q'][$f['q']] ?? 0) + 1; }
        $wichtig = []; $pruefen = [];
        foreach (array_keys($paket['suche'] ?? []) as $s) if (in_array($s, ['geriatrie', 'chroniker', 'palliativ'], true)) {
            $l = Regelwerk::suche($paket, $s); foreach ($da['ebm'] ?? [] as $n => $_) if (isset($l['ebm'][$n])) $wichtig['ebm'][$n] = true;
            foreach ($da['hzv'] ?? [] as $n => $x) if (isset($l['hzv'][Gruppen::stamm($x['v'])][strstr($n, '|', true)])) $wichtig['hzv'][$n] = true;
        }
        foreach (Ziffernsuche::auf($paket, ['@pauschale', '@versorgung']) as $z) if (isset($da['ebm'][$n = Patientenhinweise::norm($z, 'ebm')])) $wichtig['ebm'][$n] = true;
        foreach ($da['hzv'] ?? [] as $n => $x) if ($namen->istBezug('hzv', $x['v'], $x['text'])) $wichtig['hzv'][$n] = true;
        foreach ($t['offen'] as $h) {
            foreach (['ebm' => ['ebm'], 'hzv' => ['hzv'], 'privat' => ['goae'], 'kasse' => ['ebm', 'hzv']][$h['versorgung']] as $b) foreach ([...$h['ziffern'], ...array_column($h['daten'], 1)] as $z) {
                $n = $id($z, $b, $v = $h['fuer'] ?? $mein); if (count($h['ziffern']) > 6 && !isset($da[$b][$n])) continue;
                if ($h['versorgung'] === 'kasse' && !isset($da[$b][$n])) continue;
                $wichtig[$b][$n] = true; $da[$b][$n] ??= ['text' => $z, 'v' => $v, 'q' => []]; if ($h['wichtigkeit'] < 3) $pruefen[$b][$n] = true;
            }
        }
        $kopf = '<table class="aw-bisher"><thead><tr><th>Ziffer</th>' . implode('', array_map(static fn(string $x): string => '<th>' . $x[5] . '/' . substr($x, 2, 2) . '</th>', $qs)) . '</tr></thead><tbody>'; $vorn = $rest = ''; $m = 0;
        foreach (['ebm' => 'KV', 'hzv' => 'HZV', 'goae' => 'Privat'] as $b => $wo) {
            $l = $da[$b] ?? []; $mehr = $b === 'hzv' && count(array_unique(array_map(static fn(array $x): string => Gruppen::stamm($x['v']), $l))) > 1; ksort($l, SORT_STRING);
            foreach ($l as $n => $x) {
                $name = $namen->name($b, $x['v'], $x['text'], '', 40); $z = '<tr><th scope="row"><strong>' . self::h($x['text']) . '</strong> ' . self::h(in_array($name, [$x['text'], 'Ziffer ' . $x['text']], true) ? '' : $name) . ' <small>' . $wo . ($mehr ? ' ' . self::h($namen->vertrag($x['v'])) : '') . '</small></th>';
                foreach ($qs as $y) { $c = $x['q'][$y] ?? 0; $z .= $y === $q && isset($pruefen[$b][$n]) ? '<td class="aw-pr">prüfen</td>' : '<td>' . ($c === 0 ? '<span class="muted">–</span>' : ($c === 1 ? self::ico('haken') . '<span class="sr-only">ja</span>' : $c . '×')) . '</td>'; }
                if (isset($wichtig[$b][$n])) $vorn .= $z . '</tr>'; else { $rest .= $z . '</tr>'; $m++; }
            }
        }
        if ($vorn === '' && $rest === '') return '';
        return '<section class="card"><h2>Bisher abgerechnet</h2>' . ($vorn !== '' ? '<div class="aw-rolle">' . $kopf . $vorn . '</tbody></table></div>' : '') . ($rest !== '' ? '<details class="aw-fertig"' . ($vorn === '' ? ' open' : '') . '><summary>' . ($m === 1 ? 'Eine weitere Ziffer' : $m . ' weitere Ziffern') . '</summary><div class="aw-rolle">' . $kopf . $rest . '</tbody></table></div></details>' : '') . '</section>';
    }

    /** Wohin nach dem Erledigen: derselbe Patient, solange etwas offen ist, sonst der nächste der Liste. */
    public static function danach(\PraxisherzModul $k, array $in): string {
        $q = self::quartalWahl($k, $in['q'] ?? null); $b = isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : 'tag'; $f = self::filter($in); $n = (string)($in['p'] ?? '');
        if ($v = self::vonListe($in)) return '/patienten/listen?' . http_build_query(['q' => $q] + $v);
        $l = array_map('strval', array_keys(self::auswahl($k, $q, $b, $f)['alle'])); $bleibt = in_array($n, $l, true) || self::sichtbar(Patienten::treffer($k, $q)[$n]['offen'] ?? []) !== [];
        $naechster = is_string($in['naechster'] ?? null) && in_array($in['naechster'], $l, true) ? $in['naechster'] : ($l[0] ?? '');
        $ziel = $bleibt ? $n : $naechster;
        return '/patienten?' . http_build_query(self::dazu($q, $b, $f) + ($ziel !== '' ? ['p' => $ziel] : [])) . ($ziel !== '' ? '#aw-patient' : '');
    }
    /** Der Patient nach diesem, bevor sich die Liste ändert */
    public static function naechster(\PraxisherzModul $k, array $in): string {
        $l = array_map('strval', array_keys(self::auswahl($k, self::quartalWahl($k, $in['q'] ?? null), isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : 'tag', self::filter($in))['alle']));
        $i = array_search((string)($in['p'] ?? ''), $l, true);
        return $i === false ? '' : ($l[$i + 1] ?? $l[$i - 1] ?? '');
    }
    /** Zurück zu genau dieser Ansicht (nach einem Fehler, „Rückgängig“); ohne Bereich „b“ kam der Klick aus der Zeile einer Liste */
    public static function zurueck(array $in): string {
        if (!isset($in['b']) && ($v = self::vonListe($in))) return '/patienten/listen?' . http_build_query(['q' => Quartal::gueltig($in['q'] ?? null) ? $in['q'] : Quartal::laufend()] + $v);
        return '/patienten?' . http_build_query(self::dazu(Quartal::gueltig($in['q'] ?? null) ? $in['q'] : Quartal::laufend(), isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : 'tag', self::filter($in)) + self::vonListe($in) + (is_string($in['p'] ?? null) && preg_match('/^[0-9a-f]{20}$/D', $in['p']) ? ['p' => $in['p']] : [])) . '#aw-patient';
    }
    /** So viele Fragen stehen einzeln in der Übersicht des Patienten */
    public const UEBERSICHT = 4;
    /** Die offenen Fragen mit ihren Ziffern für „Noch offen“ in der Übersicht des Patienten, das Wichtigste zuerst. Nur beim Anzeigen gerechnet. @return list<array<string,mixed>> */
    public static function fuerUebersicht(\PraxisherzModul $k, string $n): array {
        [, $l] = self::offene($k, $n); $link = aw_basis() . '/patienten?p=' . $n . '#aw-patient'; $aus = [];
        foreach (array_slice($l, 0, self::UEBERSICHT) as $h) {
            $z = array_values(array_unique(array_map(strval(...), $h['ziffern']))); $mehr = count($z) > 3; $z = implode(', ', array_slice($z, 0, 3)) . ($mehr ? ' …' : '');
            $aus[] = \PraxisherzKarte::eintrag(0, self::warnt($h) ? self::warntext($h) : ($z !== '' ? $z : $h['frage']), ['text' => ($z !== '' || self::warnt($h) ? $h['frage'] . ' · ' : '') . 'Auswertung', 'symbol' => 'statistik', 'link' => $link]);
        }
        $rest = self::fragen($k, $n) - count($aus);
        if ($rest > 0) $aus[] = \PraxisherzKarte::eintrag(0, ($aus ? ($rest === 1 ? 'Eine weitere Frage' : "$rest weitere Fragen") : ($rest === 1 ? 'Eine Frage' : "$rest Fragen")) . ' zur Abrechnung', ['text' => 'Auswertung', 'symbol' => 'statistik', 'link' => $link]);
        return $aus;
    }
    /** Zahl der offenen Fragen eines Patienten für die Patientenkarte in den anderen Modulen */
    public static function fragen(\PraxisherzModul $k, string $n): int { return count(self::offene($k, $n)[1]) + (Nachmelden::da() ? count(array_filter(Nachmelden::zu($k, ltrim((string)(Patienten::eins($k, $n)['nr'] ?? ''), '0')), static fn(array $a): bool => $a['stand'] === 'offen')) : 0); }
}
