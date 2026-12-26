<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Patienten: links die Liste, rechts der Patient mit seinen Fragen. Nur mit dem Recht „patienten“. Namen stehen nur in der Seite, nie in der Adresse; dort steht höchstens die Kennung aus Patienten. */
class PatientenAnsicht extends Ansicht {
    protected const UNTER = ['/patienten' => 'Prüfen', '/patienten/uebersicht' => 'Je Regel', '/patienten/suche' => 'Ziffern suchen', '/patienten/listen' => 'Listen', '/patienten/nachmelden' => 'Nachmelden', '/patienten/regeln' => 'Regeln'];
    private const BEREICHE = ['tag' => 'Letzter Tag', 'quartal' => 'Quartal', 'fertig' => 'Erledigt'];
    private const ZEIGEN = 150;
    protected const FEST = 'Nur eintragen, was gemacht und dokumentiert ist.';

    protected static function unter(string $route): string {
        $o = '<nav class="unter-reiter" aria-label="Patienten">';
        foreach (self::UNTER as $p => $t) $o .= '<a href="' . self::a($p) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . $t . (($n = ['/patienten/nachmelden' => Nachmelden::offen(...), '/patienten/listen' => DmpListe::zahl(...)][$p] ?? null) !== null && ($n = $n()) > 0 ? '<span class="n">' . Zahl::tausend($n) . '</span>' : '') . '</a>';
        return $o . '</nav>';
    }
    /** Gewünschtes Quartal, sonst das laufende – kurz nach dem Quartalsende das vorige, solange dort noch etwas offen ist und das laufende leer. */
    protected static function quartalWahl(\PraxisherzModul $k, mixed $wunsch): string {
        $l = Patienten::quartale();
        if (is_string($wunsch) && in_array($wunsch, $l, true)) return $wunsch;
        return isset($l[1]) && !Patienten::treffer($k, $l[0]) ? $l[1] : $l[0];
    }
    /** Zeile mit dem Quartal und dem Stand; darunter, was nicht stimmt */
    protected static function lagezeile(string $q, string $route): string {
        $s = Patienten::stand(); $o = '<div class="aw-zeit"><nav class="vg-chips" aria-label="Quartal">';
        foreach (Patienten::quartale() as $x) $o .= '<a class="vg-chip' . ($x === $q ? ' on' : '') . '" href="' . self::a($route . '?q=' . $x) . '"' . ($x === $q ? ' aria-current="true"' : '') . '>' . Quartal::name($x) . '</a>';
        $o .= '</nav><p class="muted aw-stand">Aus der Sicherung vom ' . Quartal::tag(Sicherung::tag($s['stand'])) . '</p></div>';
        [$g, $n] = Patienten::gefunden(); $t = Patienten::tage($s); $f = Einst::lesen('hinweise.fehler');
        if (is_array($f) && $f['grund'] === 'wenig') $o .= self::warnung('In der neuen Sicherung stehen deutlich weniger Patienten.', 'Angezeigt wird deshalb der bisherige Stand.' . (self::$r['admin'] ? '' : ' Bitte einem Admin sagen.'), self::$r['admin'] ? self::form('hinweise-wenig', [], '<button class="secondary" data-frage="Neuen Stand übernehmen?">Beim nächsten Mal übernehmen</button>', 'inline') : '');
        elseif (($w = self::grund()) !== null) $o .= self::warnung(self::h($w[0]) . '.', self::h($w[1]) . ' Angezeigt wird der bisherige Stand.');
        elseif ($t >= Patienten::ALT) $o .= self::warnung('Seit ' . $t . ' Tagen kam nichts Neues.', 'Nach ' . Patienten::TAGE . ' Tagen werden die Hinweise gelöscht.');
        elseif ($n > 0 && $g < $n * 0.9) $o .= self::warnung(Zahl::tausend($n - $g) . ' von ' . Zahl::tausend($n) . ' Patienten stehen nicht im Verzeichnis.', 'Bei ihnen fehlen Name, Alter und Geschlecht. Fragen, die das Alter brauchen, gibt es dann nicht.');
        if (($s['ausgelassen'] ?? 0) > 0) $o .= '<p class="muted aw-stand">' . ($s['ausgelassen'] === 1 ? 'Ein Patient fehlt hier, weil Angaben in T2med nicht zusammenpassen.' : Zahl::tausend((int)$s['ausgelassen']) . ' Patienten fehlen hier, weil Angaben in T2med nicht zusammenpassen.') . '</p>';
        return $o;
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
    public static function ohne(array $basis): string {
        $s = $basis['hinweise_stand']; $t = static fn(string $n): string => is_string($s[$n] ?? null) ? $s[$n] : ''; $admin = (aw_modul()->menue()['admin'] ?? false) === true; $weg = '/verwaltung/t2med?reiter=auswertung#hinweise';
        $o = self::kopfzeile('/patienten') . (Nachmelden::da() ? '<p><a class="button secondary" href="' . self::a('/patienten/nachmelden') . '">Nachmelden und prüfen' . (($n = Nachmelden::offen()) > 0 ? ' (' . Zahl::tausend($n) . ')' : '') . '</a></p>' : '') . '<section class="card" data-aw-wartet="' . self::kennung($basis) . '" data-abfrage="/patienten/stand" data-weiter="/patienten" data-basis="' . self::h(aw_basis()) . '">';
        if ($basis['hinweise'] === '') return $o . \PraxisherzModul::leer('team', 'Hinweise je Patient sind ausgeschaltet.' . ($admin ? '' : ' Einschalten kann sie ein Admin unter Einrichtung → T2med → Zahlen aus T2med.'), $admin ? ' <a class="button" href="' . $weg . '">Einschalten</a>' : '') . '</section>';
        $o .= '<h2>Noch keine Patienten</h2>' . \PraxisherzModul::quellen('sicherung');
        if ($t('text') === '') return $o . '<p>Nach der nächsten Sicherung von T2med stehen hier die Patienten, bei denen sich ein Blick in die Abrechnung lohnt.</p></section>';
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
        $q = self::quartalWahl($k, null); $l = self::sichtbar(Patienten::treffer($k, $q)[$n]['offen'] ?? []);
        usort($l, static fn(array $a, array $b): int => $a['wichtigkeit'] <=> $b['wichtigkeit']);
        return [$q, $l];
    }
    /** Zahl der Patienten mit Fragen vom letzten Tag, für den Zähler in der Seitenleiste */
    public static function offen(\PraxisherzModul $k): int { return self::auswahl($k, self::quartalWahl($k, null), 'tag', [])['zahl']['tag']; }

    /** @param array<string,array<string,mixed>> $alle */
    private static function zeilen(array $alle, array $namen, string $aktiv, array $dazu): string {
        $o = '';
        foreach ($alle as $n => $x) {
            $h = $x['liste'][0]; $p = $namen[$x['nr']] ?? null; [$marke, , $farbe] = Pruefliste::GRUPPEN[$h['gruppe']];
            $o .= '<a class="vg-zeile ' . $farbe . ($n === $aktiv ? ' aktiv' : '') . '" href="' . self::a('/patienten?' . http_build_query($dazu + ['p' => $n])) . '#aw-patient"' . ($n === $aktiv ? ' aria-current="true"' : '') . '><div class="vg-zeile-kopf"><span><strong>' . self::h(Personen::name($p, $n)) . '</strong><small>'
                . self::h(Pruefliste::WO[$h['wo']] . ' · ' . $marke . (($z = $h['ziffern'][0] ?? '') !== '' ? ' ' . $z : ' ' . $h['bereich'])) . '</small></span>' . (count($x['liste']) > 1 ? '<span class="tag">' . count($x['liste']) . '</span>' : '') . '</div></a>';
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
    private static function vonListe(array $in): array { return isset(Ziffernsuche::alleListen()[$in['l'] ?? '']) ? ['l' => $in['l']] + (isset(ChronikerListe::GRUPPEN[$in['g'] ?? '']) ? ['g' => $in['g']] : []) + array_filter(['ot' => ($in['ot'] ?? '') === '1' ? '1' : '', 'sort' => ($in['sort'] ?? '') === 'alt' ? 'alt' : '', 'aus' => Auslassen::$auch ? '1' : '']) : []; }
    private static function dazu(string $q, string $b, array $f): array { return ['q' => $q, 'b' => $b] + array_filter($f, static fn(string $x): bool => $x !== '') + (Auslassen::$auch ? ['aus' => '1'] : []); }

    public static function seite(\PraxisherzModul $k, array $in): string {
        $q = self::quartalWahl($k, $in['q'] ?? null); $o = self::kopfzeile('/patienten') . self::unter('/patienten') . self::lagezeile($q, '/patienten');
        $f = self::filter($in); $b = isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : ''; $w = self::auswahl($k, $q, $b === '' ? 'tag' : $b, $f);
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
        return $o . '<div class="aw-patient" id="aw-patient">' . ($aktiv !== '' ? self::patient($k, $aktiv, $q, $dazu, $schluessel, $namen) : '<section class="card">' . \PraxisherzModul::leer('haken', 'Alles angesehen.', $b === 'tag' && $w['zahl']['quartal'] > 0 ? '<a class="button secondary" href="' . self::a('/patienten?' . http_build_query(self::dazu($q, 'quartal', $f))) . '">Weiter mit dem Quartal</a>' : '') . '</section>') . '</div></div>';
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
        $o = \PraxisherzModul::patientKarte(['quelle' => $p !== null ? 'telefonbuch' : '', 'nachname' => $p['nachname'] ?? '', 'vorname' => $p['vorname'] ?? '', 'name' => Personen::name($p, $n), 'geburtsdatum' => $p['geburt'] ?? '', 'nummer' => $p !== null ? (string)$d['nr'] : '', 'info' => $info, 'modul' => 'auswertung', 'csrf' => self::$csrf, 'vorgang' => $n], $nav);
        $nach = NachmeldenAnsicht::punkte($k, (string)$d['nr'], $dazu + ['p' => $n]); $o .= '<section class="card aw-fragen">' . $nach; $kasse = $t['offen'] || $nach !== '' ? '' : '<p class="aw-nichts">Zu diesem Patienten ist nichts offen.</p>';
        foreach ($t['offen'] as $h) $o .= self::frage($k, $h, $n, $q, $dazu);
        $o .= $kasse . ($t['offen'] ? '<p class="aw-anzahl">' . (count($t['offen']) === 1 ? 'Ein Hinweis' : count($t['offen']) . ' Hinweise') . '</p><p class="muted aw-fest">Sind alle Hinweise erledigt, kommt von selbst der nächste Patient. ' . self::FEST . '</p>' : '');
        if ($t['fertig']) {
            $o .= '<details class="aw-fertig"' . ($t['offen'] ? '' : ' open') . '><summary>Erledigt (' . count($t['fertig']) . ')</summary><ul class="aw-erledigt">';
            foreach ($t['fertig'] as $h) $o .= '<li><span>' . self::h($h['frage']) . '<small>' . ['geprueft' => 'Geprüft', 'quartal' => 'Ausgeblendet bis zum Quartalsende', 'immer' => 'Für immer ausgeblendet', 'jahr' => ($h['nein']['text'] ?? '') . ', für zwölf Monate ausgeblendet'][$h['erledigt']['art']] . ', ' . self::h($h['erledigt']['wer']) . ', ' . \PraxisherzModul::wann($h['erledigt']['zeit'], true, Quartal::jetzt()) . '</small></span>' . self::form('hinweis-wieder', $dazu + ['p' => $n, 'regel' => $h['kennung']], '<button class="ib" title="Wieder öffnen" aria-label="Wieder öffnen">' . self::ico('zurueck') . '</button>', 'inline') . '</li>';
            $o .= '</ul></details>';
        }
        return $o . '</section>' . self::lautPatient($k, $d, $n, $dazu, $alter, (string)($p['geschlecht'] ?? '')) . self::bisher($d, $q, $t);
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
            . ($sagt !== '' ? '<ul>' . $sagt . '</ul>' : '<p class="muted">Noch nichts bekannt.</p>')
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
        $zeile = implode(' · ', array_filter([Pruefliste::WO[$h['wo']], implode(', ', array_map(static fn(string $d): string => strlen($d) === 7 ? substr($d, 5) . '/' . substr($d, 0, 4) : Quartal::tag($d, false), array_slice($tage, -3))), $h['grund'] ?? '']));
        $o = '<div class="aw-punkt"><details class="aw-hz"><summary><span class="tag' . ($klasse !== '' ? ' ' . $klasse : '') . '">' . self::h($t) . '</span>' . self::marken($h['ziffern']) . '<span class="aw-ftext">' . self::h($h['frage']) . '</span></summary><div class="aw-mehr"><p class="muted">' . self::h($zeile) . '</p><p>' . self::h($h['warum']) . '</p><p class="muted">Quelle: ' . self::h($h['quelle']) . '</p></div></details><div class="aw-tun">' . self::erledigen($h, $felder);
        return $o . self::aufgabeKnopf($k, $id) . '</div>' . self::aufgabe($k, $id, $n) . '</div>';
    }
    /** Runde Knöpfe „Geprüft“ und „Ausblenden“ */
    protected static function erledigen(array $h, array $felder): string {
        $knopf = static fn(string $titel, string $symbol): string => '<button class="ib" title="' . $titel . '" aria-label="' . $titel . '">' . self::ico($symbol) . '</button>';
        return self::form('hinweis-geprueft', $felder, $knopf('Geprüft', 'haken'), 'inline') . (isset($h['nein']) ? self::form('hinweis-jahr', $felder, $knopf($h['nein']['text'] . ' (12 Monate ausblenden)', 'schliessen'), 'inline') : (in_array($h['art'], Patienten::IMMER, true)
            ? '<details class="aw-wahl"><summary class="ib" title="Ausblenden" aria-label="Ausblenden">' . self::ico('schliessen') . '</summary><div>' . self::form('hinweis-aus', $felder, '<button class="secondary">Bis zum Quartalsende</button>') . self::form('hinweis-immer', $felder, '<button class="secondary">Für immer</button>') . '</div></details>'
            : self::form('hinweis-aus', $felder, $knopf('Ausblenden bis zum Ende des Quartals', 'schliessen'), 'inline')));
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
                $n = $id($z, $b, $mein); if (count($h['ziffern']) > 6 && !isset($da[$b][$n])) continue;
                if ($h['versorgung'] === 'kasse' && !isset($da[$b][$n])) continue;
                $wichtig[$b][$n] = true; $da[$b][$n] ??= ['text' => $z, 'v' => $mein, 'q' => []]; if ($h['wichtigkeit'] < 3) $pruefen[$b][$n] = true;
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
    /** Zurück zu genau dieser Ansicht (nach einem Fehler) */
    public static function zurueck(array $in): string {
        return '/patienten?' . http_build_query(self::dazu(Quartal::gueltig($in['q'] ?? null) ? $in['q'] : Quartal::laufend(), isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : 'tag', self::filter($in)) + self::vonListe($in) + (is_string($in['p'] ?? null) && preg_match('/^[0-9a-f]{20}$/D', $in['p']) ? ['p' => $in['p']] : [])) . '#aw-patient';
    }
    /** Zahl der offenen Fragen eines Patienten für die Patientenkarte in den anderen Modulen */
    public static function fragen(\PraxisherzModul $k, string $n): int { return count(self::offene($k, $n)[1]) + (Nachmelden::da() ? count(array_filter(Nachmelden::zu($k, ltrim((string)(Patienten::eins($k, $n)['nr'] ?? ''), '0')), static fn(array $a): bool => $a['stand'] === 'offen')) : 0); }
}
