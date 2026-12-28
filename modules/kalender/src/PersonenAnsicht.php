<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einstellungen → „Personen, Arbeitsplätze und Geräte“ und die beiden Zeilen „Freie Zeiten abgeben“ und „Wer oder was gebraucht wird“ an der Terminart. Mit nur einer Terminart, nur „Praxis“ und ohne Dienstplan gibt es nichts davon. */
final class PersonenAnsicht extends Ansicht {
    /** Eintrag, dessen Formular offen steht: Nummer, „neu“ oder '' (public/index.php) */
    public static string $offen = '';

    private static function mehrereArten(): bool { return count(Terminarten::liste(false)) > 1; }
    /** Gibt es hier etwas einzustellen? */
    public static function da(): bool { return self::mehrereArten() || count(Ressourcen::liste()) > 1 || (Dienstplan::zustand() !== '' && Dienstplan::bereiche()); }

    /** @return array{0:string, 1:string}|null Inhalt, Zustand; null = Bereich gibt es nicht */
    public static function bereich(\PraxisherzModul $k): ?array {
        if (!self::da()) return null;
        $l = Ressourcen::liste();
        $o = '<p>Nur nötig, wenn zwei Termine gleichzeitig laufen können, zum Beispiel beim Arzt und bei der MFA.</p><ul class="kal-plaene kal-personen">';
        $braucht = [];
        foreach (Terminarten::liste(false) as $a) { $b = Ressourcen::bedarf((string)$a['kennung'], true); foreach (array_filter([...$b['personen'], ...$b['dazu'], $b['platz']]) as $id) $braucht[$id][] = (string)$a['name']; }
        // Nur wo ein Arbeitsplatz gebraucht wird, ist der Dienstplan wichtig
        if (array_filter($l, static fn(array $r): bool => $r['bereich'] && isset($braucht[$r['id']]))) $o = self::zustand() . $o;
        foreach ($l as $r) $o .= (string)$r['id'] === self::$offen ? '<li id="person" class="offen"><strong>' . self::h($r['name']) . '</strong>' . self::formular($k, $r) . '</li>' : self::zeile($k, $r, $braucht[$r['id']] ?? []);
        $o .= '</ul>' . (self::$offen === 'neu' ? '<div class="kal-neuezeit" id="person"><h4>Person oder Gerät hinzufügen</h4>' . self::konten($k, $l) . self::formular($k, null) . '</div>'
            : (!Ressourcen::voll() ? '<a class="button secondary small mit-icon" href="' . self::a('/einstellungen?person=neu') . '#person">' . self::ico('plus') . 'Person oder Gerät hinzufügen</a>' : ''));
        return [$o, count($l) === 1 ? 'nur „' . $l[0]['name'] . '“' : implode(', ', array_column(array_filter($l, static fn(array $r): bool => $r['aktiv']), 'name'))];
    }

    /** Was der Dienstplan gerade nicht sagen kann */
    private static function zustand(): string {
        $o = '';
        foreach (Dienstplan::fehlend() as $satz) $o .= '<div class="kal-hinweis err" role="note">' . self::ico('warnung') . '<div>' . self::h($satz) . ' Bitte dort einen anderen Arbeitsplatz wählen.</div></div>';
        $text = match (Dienstplan::zustand()) { '' => 'Das Modul Personal meldet keinen Dienstplan. Es gelten die Terminzeiten.', 'ohne' => 'Für Wochen ohne veröffentlichten Dienstplan gibt es keinen Standard. Dort gelten die Terminzeiten. Festlegen: Personal → Einstellungen → Dienstplan → Musterwochen.', default => '' };
        return $o . ($text === '' ? '' : '<div class="kal-hinweis" role="note">' . self::ico('warnung') . '<div>' . $text . '</div></div>');
    }

    /** „Wer bekommt Termine?“: Konten der Praxis, die hier noch nicht stehen, zum Anklicken. @param list<array<string,mixed>> $l Ressourcen::liste() */
    private static function konten(\PraxisherzModul $k, array $l): string {
        $da = array_column($l, 'login'); $chips = '';
        foreach ($k->personen() as $p) if (!in_array($p['login'], $da, true)) $chips .= self::chip('checkbox', 'logins[]', $p['login'], self::h($p['name']) . ($p['gruppen'] ? ' <small>' . self::h($p['gruppen'][0]) . '</small>' : ''));
        return $chips === '' ? '' : self::form('personen-waehlen', [], '<p>Wer bekommt Termine?</p><div class="vg-chips" role="group" aria-label="Wer bekommt Termine?">' . $chips . '</div><div class="row-buttons"><button class="primary">Auswahl hinzufügen</button></div>', 'kal-einst kal-schmal') . '<h4>Ohne Konto eintragen</h4>';
    }

    /** @param list<string> $arten Terminarten, die den Eintrag nutzen */
    private static function zeile(\PraxisherzModul $k, array $r, array $arten): string {
        $konto = $r['login'] !== '' ? (array_column($k->personen(), 'name', 'login')[$r['login']] ?? $r['login']) : '';
        $klein = implode(' · ', array_filter([$r['person'] ? 'Person' : ($r['bereich'] ? 'Arbeitsplatz' : 'Raum oder Gerät'), $r['bereich'] ? self::n($r['spuren'], 'Platz', 'Plätze') : ($r['spuren'] > 1 ? $r['spuren'] . ' gleichzeitig' : ''), $konto !== '' ? 'Konto ' . $konto : '']));
        $name = self::h($r['name']);
        return '<li><div class="kal-planname"><strong>' . $name . '</strong><small>' . self::h($klein) . '</small></div><div class="kal-planzeit muted">' . ($arten ? 'für ' . self::h(implode(', ', $arten)) : 'für keine Terminart') . '</div><div class="kal-planknoepfe">'
            . (!$r['bereich'] && count(Ressourcen::liste()) > 1 ? self::form('person-schalten', ['person' => $r['id'], 'an' => $r['aktiv'] ? 0 : 1], '<button class="schalter' . ($r['aktiv'] ? ' an' : '') . '" role="switch" aria-checked="' . ($r['aktiv'] ? 'true' : 'false') . '" aria-label="' . $name . '" title="' . ($r['aktiv'] ? 'Eingeschaltet. Klicken schaltet aus.' : 'Ausgeschaltet. Klicken schaltet ein.') . '"></button>') : '')
            . '<a class="ib" href="' . self::a('/einstellungen?person=' . $r['id']) . '#person" title="Ändern" aria-label="' . $name . ' ändern">' . self::ico('bearbeiten') . '</a>'
            . ($r['id'] === 1 || ($r['bereich'] && $arten) ? '' : self::form('person-loeschen', ['person' => $r['id']], '<button class="ib rot" title="Löschen" aria-label="' . $name . ' löschen" data-loeschen="Eintrag löschen?">' . self::ico('loeschen') . '</button>', 'inline')) . '</div></li>';
    }

    private static function formular(\PraxisherzModul $k, ?array $r): string {
        if ($r['bereich'] ?? 0) return self::form('person-speichern', ['person' => $r['id']], '<label class="kal-planfeld"><span>Plätze</span><input type="number" name="spuren" min="1" max="' . Ressourcen::SPUREN_MAX . '" value="' . $r['spuren'] . '" required></label>'
            . '<p class="muted">So viele Termine gehen dort höchstens gleichzeitig, zum Beispiel 2 bei zwei Stühlen. Sind weniger Personen eingeteilt, zählt deren Zahl.</p><div class="row-buttons"><button class="primary">Speichern</button><a class="button secondary" href="' . self::a('/einstellungen') . '#personen">Abbrechen</a></div>', 'kal-einst kal-schmal');
        $o = '<label class="kal-planfeld"><span>Name</span><input name="name" value="' . self::h($r['name'] ?? '') . '" maxlength="40" autocomplete="off" required' . ($r ? '' : ' placeholder="z. B. Dr. Beispiel, MFA, Ultraschall"') . '></label>';
        if (!$r) $o .= '<div class="vg-chips" role="group" aria-label="Was ist es?">' . self::chip('radio', 'art', 'person', 'Person', true) . self::chip('radio', 'art', 'geraet', 'Raum oder Gerät') . '</div>';
        $o .= '<label class="kal-planfeld"><span>Gleichzeitig</span><input type="number" name="spuren" min="1" max="' . Ressourcen::SPUREN_MAX . '" value="' . ($r['spuren'] ?? 1) . '" required></label><p class="muted">So viele Termine können dort zur selben Zeit laufen, zum Beispiel 2 bei zwei Stühlen für die Blutabnahme.</p>';
        $konten = !$r || $r['person'] ? array_column($k->personen(), 'name', 'login') : [];
        if ($konten || ($r['login'] ?? '') !== '') {
            $wahl = '<option value="">keins</option>';
            foreach ($konten + (($r['login'] ?? '') !== '' ? [$r['login'] => $r['login']] : []) as $login => $name) $wahl .= '<option value="' . self::h((string)$login) . '"' . ((string)$login === ($r['login'] ?? '') ? ' selected' : '') . '>' . self::h((string)$name) . '</option>';
            $o .= '<label class="kal-planfeld"><span>Konto</span><select name="login">' . $wahl . '</select></label><p class="muted">Nur bei einer Person. Dann gilt Urlaub aus dem Modul Personal auch hier.</p>';
        }
        return self::form('person-speichern', $r ? ['person' => $r['id']] : [], $o . '<div class="row-buttons"><button class="primary">' . ($r ? 'Speichern' : 'Hinzufügen') . '</button><a class="button secondary" href="' . self::a('/einstellungen') . '#personen">Abbrechen</a></div>', 'kal-einst kal-schmal');
    }

    // ---- An der Terminart -----------------------------------------------------------------------------------------------

    /** „Freie Zeiten abgeben“, erst ab zwei Terminarten; '' = gibt es nicht */
    public static function abgeben(array $a, array $paket): string {
        if (!self::mehrereArten()) return '';
        $art = (string)$a['kennung']; $an = Abgeben::an($art);
        $wahl = '<option value="">nein</option>';
        foreach (Abgeben::TAGE as $n => $text) $wahl .= '<option value="' . $n . '"' . ($a['reserve_tage'] !== null && (int)$a['reserve_tage'] === $n ? ' selected' : '') . '>' . $text . '</option>';
        $chips = $nicht = '';
        $andere = array_values(array_filter(Terminarten::liste(false), static fn(array $x): bool => $x['kennung'] !== $art));
        if (!$an && count($andere) === 1) $an = [$andere[0]['kennung']];                                       // nur eine kommt infrage: schon gewählt
        foreach ($andere as $x) {
            $warum = Abgeben::moeglich($art, (string)$x['kennung']);
            $chips .= self::chip('checkbox', 'an[]', (string)$x['kennung'], self::ico((string)$x['symbol']) . self::h((string)$x['name']), $warum === '' && in_array($x['kennung'], $an, true), $warum === '' ? '' : ' disabled');
            if ($warum !== '') $nicht .= '<p class="muted">' . self::h($x['name'] . ' ' . $warum . '.') . '</p>';
        }
        return self::form('art-abgeben', ['art' => $art, 'mehr' => 'abgeben'], '<label class="kal-luft-zahl"><span>Was noch frei ist, dürfen andere Terminarten nutzen:</span><select name="reserve_tage">' . $wahl . '</select></label>'
            . '<div class="vg-chips kal-wer-wahl" role="group" aria-label="Wer darf sie nutzen?"><span class="muted">Wer?</span>' . $chips . '</div>' . $nicht
            . '<div class="kal-probe" data-kal-probetext="abgeben" aria-live="polite">' . self::abgebenSatz($a, ['reserve_tage' => $a['reserve_tage'] === null ? '' : (string)$a['reserve_tage'], 'an' => $an], $paket) . '</div><button class="secondary">Speichern</button>', 'kal-einst kal-schmal', ZeitenAnsicht::probeAttr());
    }

    /** Satz unter „Freie Zeiten abgeben“ (fertiges HTML), auch für die Vorschau */
    public static function abgebenSatz(array $a, array $in, array $paket): string {
        if (($in['reserve_tage'] ?? '') === '') return '<p>Diese Zeiten bleiben immer nur für ' . self::h(Terminarten::mehrzahl((string)$a['name'])) . '.</p>';
        try { $n = Abgeben::lesen((string)$a['kennung'], $in); } catch (\InvalidArgumentException $e) { return '<p class="kal-probefehler">' . self::h($e->getMessage()) . '</p>'; }
        [$davor, $fett, $danach] = Abgeben::satz($a, $n, $paket);
        $o = $fett === '' ? '<p>Was an dem Tag selbst noch frei ist, dürfen dann beide nutzen.</p>' : '<p>' . self::h($davor) . '<strong>' . self::h($fett) . '</strong>' . self::h($danach) . '</p>';
        foreach (Online::arten() as $x) if (in_array($x['kennung'], $n['an'], true)) $o .= '<p>' . self::h(Terminarten::mehrzahl((string)$x['name'])) . ' sind online buchbar, dann gehen auch diese Zeiten hinaus.</p>';
        return $o;
    }

    public static function brauchtWert(array $a): string { $b = Ressourcen::bedarf((string)$a['kennung']); return implode(' + ', array_filter([implode(' oder ', Ressourcen::namen($b['personen'])), ...Ressourcen::namen(array_filter([$b['platz']])), ...Ressourcen::namen($b['dazu'])])); }

    /** „Wer oder was gebraucht wird“; '' = gibt es nicht */
    public static function braucht(array $a): string {
        if (!self::da()) return '';
        $art = (string)$a['kennung']; $b = Ressourcen::bedarf($art);
        $personen = $dazu = ''; $n = 0;
        foreach (Ressourcen::liste(true) as $r) {
            $chip = static fn(string $feld, array $an): string => self::chip('checkbox', $feld . '[]', (string)$r['id'], self::h($r['name']), in_array($r['id'], $an, true));
            if ($r['person']) { $personen .= $chip('personen', $b['personen']); $n++; } elseif (!$r['bereich']) $dazu .= $chip('dazu', $b['dazu']);
        }
        $o = '<div class="vg-chips kal-wer-wahl" role="group" aria-label="Einer davon"><span class="muted">Einer davon:</span>' . $personen . '</div>'
            . self::platzwahl($b['platz'])
            . ($dazu !== '' ? '<div class="vg-chips kal-wer-wahl" role="group" aria-label="Dazu muss frei sein"><span class="muted">Dazu muss frei sein:</span>' . $dazu . '</div>' : '')
            . ($n > 1 ? '<label class="check"><input type="checkbox" name="je_person" value="1"' . (Zeitplan::jePerson($art) ? ' checked' : '') . '> Jede Person hat eigene Zeiten</label><p class="muted">Gilt ab zwei gewählten Personen. Ohne Haken gelten für alle dieselben Zeiten.</p>' : '')
            . '<div class="kal-probe" data-kal-probetext="bedarf" aria-live="polite">' . self::brauchtSatz($a, $b['personen'], $b['dazu'], array_column(Ressourcen::liste(), 'bereich', 'id')[$b['platz']] ?? 0) . '</div>';
        return self::form('art-bedarf', ['art' => $art, 'mehr' => 'braucht'], $o . '<div class="row-buttons"><button class="secondary">Speichern</button><a href="' . self::a('/einstellungen?person=neu') . '#person">Person oder Gerät hinzufügen</a></div>', 'kal-einst kal-schmal', ZeitenAnsicht::probeAttr());
    }

    /** Auswahl des Arbeitsplatzes aus den Bereichen der Basis. $platz = gewählter Eintrag, 0 = keiner */
    private static function platzwahl(int $platz): string {
        $an = array_column(Ressourcen::liste(), null, 'id')[$platz] ?? null;
        $wahl = (Dienstplan::bereiche() ?? []) + ($an ? [$an['bereich'] => $an['name'] . ' (gelöscht)'] : []);
        if (!$wahl) return '<p class="muted">Bereiche wie „Labor“ legen Sie unter Einrichtung → Arbeitsplätze an.</p>';
        $o = '<option value="0">keiner</option>';
        foreach ($wahl as $nr => $name) $o .= '<option value="' . $nr . '"' . ($nr === ($an['bereich'] ?? 0) ? ' selected' : '') . '>' . self::h($name) . '</option>';
        return '<label class="kal-planfeld kal-platzwahl"><span>Arbeitsplatz</span><select name="platz">' . $o . '</select></label>';
    }

    /** Was der gewählte Arbeitsplatz für die freien Zeiten und die vergebenen Termine heißt */
    private static function platzSatz(array $a, int $bereich): string {
        $da = array_column(array_filter(Ressourcen::liste(), static fn(array $r): bool => $r['bereich'] > 0), null, 'bereich')[$bereich] ?? null;
        $name = self::h($da['name'] ?? Dienstplan::bereiche()[$bereich] ?? '');
        if (Dienstplan::zustand() === '') return '<p>Das Modul Personal meldet keinen Dienstplan. Es gelten die Terminzeiten.</p>';
        $o = '<p>Frei ist eine Zeit nur, wenn am Arbeitsplatz „' . $name . '“ jemand eingeteilt ist.</p>';
        $art = (string)$a['kennung']; $paket = Oeffnung::paket(\kal_modul()); $zeiten = $besetzt = false;
        for ($i = 0, $tag = Zeit::heute(); $i < 28 && !$besetzt; $i++, $tag = Zeit::plus($tag, 1)) {
            if (Oeffnung::tag($paket, $tag)['zu'] !== '' || !($fenster = Zeitplan::fenster($art, $tag, $paket))) continue;
            $zeiten = true; $zahl = Dienstplan::amTag($bereich, $tag);
            $besetzt = $zahl === null || array_filter($fenster, static fn(array $f): bool => max([0, ...array_slice($zahl, intdiv($f['von'], 5), intdiv($f['bis'] - $f['von'], 5))]) > 0) !== [];
        }
        if ($zeiten && !$besetzt) $o .= '<p class="kal-probefehler">Achtung: Dort ist zu diesen Zeiten in den nächsten vier Wochen niemand eingeteilt. Es gäbe keine freien Zeiten.</p>';
        $platz = Ressourcen::bedarf($art, true)['platz'];
        if ($da && $da['id'] === $platz) return $o;                                                    // schon so gespeichert: Was nicht passt, steht unter „Termine klären“
        $arten = [$art, ...array_column($da ? Speicher::zeilen('SELECT terminart FROM bedarf WHERE ressource = ?', [$da['id']]) : [], 'terminart')];
        $n = 0;
        foreach (Speicher::zeilen("SELECT DISTINCT tag FROM termine WHERE terminart = ? AND stand IN ('vorgemerkt', 'gebucht') AND ende > CAST(? AS INTEGER) ORDER BY tag", [$art, Zeit::jetzt()]) as $z)
            foreach (Dienstplan::ueber($bereich, $da['spuren'] ?? 1, $arten, (string)$z['tag']) as $id => $_) if (($t = Termine::eins(\kal_modul(), $id)) && in_array($t['stand'], ['vorgemerkt', 'gebucht'], true) && $t['ende'] > Zeit::jetzt() && $t['trotz'] === '') $n++;
        return $o . ($n ? '<p>' . ($n === 1 ? 'Ein vergebener Termin passt' : $n . ' vergebene Termine passen') . ' dann nicht zum Dienstplan. ' . ($n === 1 ? 'Er bleibt und steht' : 'Sie bleiben und stehen') . ' unter „Termine klären“.</p>' : '');
    }

    /** Was heißt diese Auswahl für die anderen Terminarten? Fertiges HTML. $bereich = Arbeitsplatz als Nummer der Basis, 0 = keiner @param list<int> $personen @param list<int> $dazu */
    public static function brauchtSatz(array $a, array $personen, array $dazu, int $bereich = 0): string {
        if (!$personen && !$bereich) return '<p class="kal-probefehler">' . Ressourcen::OHNE_WAHL . '</p>';
        $namen = array_column(Ressourcen::liste(), 'name', 'id'); $spuren = array_column(Ressourcen::liste(), 'spuren', 'id');
        $o = $bereich ? self::platzSatz($a, $bereich) : ''; $zugleich = [];
        $platz = array_flip(array_filter(array_column(Ressourcen::liste(), 'bereich', 'id')))[$bereich] ?? 0;
        foreach (Terminarten::liste() as $x) if ($x['kennung'] !== $a['kennung']) {
            $b = Ressourcen::bedarf((string)$x['kennung']);
            // Nie zugleich: beide brauchen genau dieselbe eine Person, denselben Arbeitsplatz oder dasselbe Gerät
            $eng = array_values(array_filter([...(count($personen) === 1 && $personen === $b['personen'] ? $personen : []), ...($platz && $platz === $b['platz'] ? [$platz] : []), ...array_intersect($dazu, $b['dazu'])], static fn(int $id): bool => ($spuren[$id] ?? 1) === 1));
            if ($eng) $o .= '<p>' . self::h($a['name'] . ' und ' . $x['name'] . ' brauchen beide ' . $namen[$eng[0]]) . ': Sie werden nie gleichzeitig vergeben.</p>';
            else $zugleich[] = (string)$x['name'];
        }
        return $o . ($zugleich ? '<p>' . self::h($a['name'] . ' geht gleichzeitig mit ' . Ressourcen::und($zugleich)) . '.</p>' : '');
    }
}
