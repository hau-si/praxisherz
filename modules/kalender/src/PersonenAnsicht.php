<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einstellungen → „Personen und Geräte“ und die beiden Zeilen „Freie Zeiten abgeben“ und „Wer oder was gebraucht wird“ an der Terminart. Mit nur einer Terminart und nur „Praxis“ gibt es nichts davon. */
final class PersonenAnsicht extends Ansicht {
    /** Eintrag, dessen Formular offen steht: Nummer, „neu“ oder '' (public/index.php) */
    public static string $offen = '';

    private static function mehrereArten(): bool { return count(Terminarten::liste(false)) > 1; }
    /** Gibt es hier etwas einzustellen? */
    public static function da(): bool { return self::mehrereArten() || count(Ressourcen::liste()) > 1; }

    /** @return array{0:string, 1:string}|null Inhalt, Zustand; null = Bereich gibt es nicht */
    public static function bereich(\PraxisherzModul $k): ?array {
        if (!self::da()) return null;
        $l = Ressourcen::liste();
        $o = '<p>Nur nötig, wenn zwei Termine gleichzeitig laufen können, zum Beispiel beim Arzt und bei der MFA.</p><ul class="kal-plaene kal-personen">';
        $braucht = [];
        foreach (Terminarten::liste(false) as $a) { $b = Ressourcen::bedarf((string)$a['kennung'], true); foreach ([...$b['personen'], ...$b['dazu']] as $id) $braucht[$id][] = (string)$a['name']; }
        foreach ($l as $r) $o .= (string)$r['id'] === self::$offen ? '<li id="person" class="offen"><strong>' . self::h($r['name']) . '</strong>' . self::formular($k, $r) . '</li>' : self::zeile($k, $r, $braucht[$r['id']] ?? []);
        $o .= '</ul>' . (self::$offen === 'neu' ? '<div class="kal-neuezeit" id="person"><h4>Person oder Gerät hinzufügen</h4>' . self::formular($k, null) . '</div>'
            : (count($l) < Ressourcen::HOECHSTENS ? '<a class="button secondary small mit-icon" href="' . self::a('/einstellungen?person=neu') . '#person">' . self::ico('plus') . 'Person oder Gerät hinzufügen</a>' : ''));
        return [$o, count($l) === 1 ? 'nur „' . $l[0]['name'] . '“' : implode(', ', array_column(array_filter($l, static fn(array $r): bool => $r['aktiv']), 'name'))];
    }

    /** @param list<string> $arten Terminarten, die den Eintrag nutzen */
    private static function zeile(\PraxisherzModul $k, array $r, array $arten): string {
        $konto = $r['login'] !== '' ? (array_column($k->personen(), 'name', 'login')[$r['login']] ?? $r['login']) : '';
        $klein = implode(' · ', array_filter([$r['person'] ? 'Person' : 'Raum oder Gerät', $r['spuren'] > 1 ? $r['spuren'] . ' gleichzeitig' : '', $konto !== '' ? 'Konto ' . $konto : '']));
        $name = self::h($r['name']);
        return '<li><div class="kal-planname"><strong>' . $name . '</strong><small>' . self::h($klein) . '</small></div><div class="kal-planzeit muted">' . ($arten ? 'für ' . self::h(implode(', ', $arten)) : 'für keine Terminart') . '</div><div class="kal-planknoepfe">'
            . (count(Ressourcen::liste()) > 1 ? self::form('person-schalten', ['person' => $r['id'], 'an' => $r['aktiv'] ? 0 : 1], '<button class="schalter' . ($r['aktiv'] ? ' an' : '') . '" role="switch" aria-checked="' . ($r['aktiv'] ? 'true' : 'false') . '" aria-label="' . $name . '" title="' . ($r['aktiv'] ? 'Eingeschaltet. Klicken schaltet aus.' : 'Ausgeschaltet. Klicken schaltet ein.') . '"></button>') : '')
            . '<a class="ib" href="' . self::a('/einstellungen?person=' . $r['id']) . '#person" title="Ändern" aria-label="' . $name . ' ändern">' . self::ico('bearbeiten') . '</a>'
            . ($r['id'] === 1 ? '' : self::form('person-loeschen', ['person' => $r['id']], '<button class="ib rot" title="Löschen" aria-label="' . $name . ' löschen" data-loeschen="Eintrag löschen?">' . self::ico('loeschen') . '</button>', 'inline')) . '</div></li>';
    }

    private static function formular(\PraxisherzModul $k, ?array $r): string {
        $o = '<label class="kal-planfeld"><span>Name</span><input name="name" value="' . self::h($r['name'] ?? '') . '" maxlength="40" autocomplete="off" required' . ($r ? '' : ' placeholder="z. B. Dr. Beispiel, MFA, Ultraschall"') . '></label>';
        if (!$r) $o .= '<div class="vg-chips" role="group" aria-label="Was ist es?">' . self::chip('radio', 'art', 'person', 'Person', true) . self::chip('radio', 'art', 'geraet', 'Raum oder Gerät') . '</div>';
        $o .= '<label class="kal-planfeld"><span>Gleichzeitig</span><input type="number" name="spuren" min="1" max="' . Ressourcen::SPUREN_MAX . '" value="' . ($r['spuren'] ?? 1) . '" required></label><p class="muted">So viele Termine können dort zur selben Zeit laufen, zum Beispiel 2 bei zwei Stühlen für die Blutabnahme.</p>';
        // Ein Konto hilft nur, wenn das Modul Personal meldet, wer fehlt
        $konten = !$r || $r['person'] ? array_column($k->personen(), 'name', 'login') : [];
        if (($konten && Besetzung::personal() !== '') || ($r['login'] ?? '') !== '') {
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

    public static function brauchtWert(array $a): string { $b = Ressourcen::bedarf((string)$a['kennung']); return implode(' + ', array_filter([implode(' oder ', Ressourcen::namen($b['personen'])), ...Ressourcen::namen($b['dazu'])])); }

    /** „Wer oder was gebraucht wird“; '' = gibt es nicht */
    public static function braucht(array $a): string {
        if (!self::da()) return '';
        $art = (string)$a['kennung']; $b = Ressourcen::bedarf($art);
        $personen = $dazu = ''; $n = 0;
        foreach (Ressourcen::liste(true) as $r) {
            $chip = static fn(string $feld, array $an): string => self::chip('checkbox', $feld . '[]', (string)$r['id'], self::h($r['name']), in_array($r['id'], $an, true));
            if ($r['person']) { $personen .= $chip('personen', $b['personen']); $n++; } else $dazu .= $chip('dazu', $b['dazu']);
        }
        $o = '<div class="vg-chips kal-wer-wahl" role="group" aria-label="Einer davon"><span class="muted">Einer davon:</span>' . $personen . '</div>'
            . ($dazu !== '' ? '<div class="vg-chips kal-wer-wahl" role="group" aria-label="Dazu muss frei sein"><span class="muted">Dazu muss frei sein:</span>' . $dazu . '</div>' : '')
            . ($n > 1 ? '<label class="check"><input type="checkbox" name="je_person" value="1"' . (Zeitplan::jePerson($art) ? ' checked' : '') . '> Jede Person hat eigene Zeiten</label><p class="muted">Gilt ab zwei gewählten Personen. Ohne Haken gelten für alle dieselben Zeiten.</p>' : '')
            . '<div class="kal-probe" data-kal-probetext="bedarf" aria-live="polite">' . self::brauchtSatz($a, $b['personen'], $b['dazu']) . '</div>';
        return self::form('art-bedarf', ['art' => $art, 'mehr' => 'braucht'], $o . '<div class="row-buttons"><button class="secondary">Speichern</button><a href="' . self::a('/einstellungen?person=neu') . '#person">Person oder Gerät hinzufügen</a></div>', 'kal-einst kal-schmal', ZeitenAnsicht::probeAttr());
    }

    /** Was heißt diese Auswahl für die anderen Terminarten? Fertiges HTML. @param list<int> $personen @param list<int> $dazu */
    public static function brauchtSatz(array $a, array $personen, array $dazu): string {
        if (!$personen) return '<p class="kal-probefehler">Bitte mindestens eine Person wählen.</p>';
        $namen = array_column(Ressourcen::liste(), 'name', 'id'); $spuren = array_column(Ressourcen::liste(), 'spuren', 'id');
        $o = ''; $zugleich = [];
        foreach (Terminarten::liste() as $x) if ($x['kennung'] !== $a['kennung']) {
            $b = Ressourcen::bedarf((string)$x['kennung']);
            // Nie zugleich: beide brauchen genau dieselbe eine Person oder dasselbe Gerät
            $eng = array_values(array_filter([...(count($personen) === 1 && $personen === $b['personen'] ? $personen : []), ...array_intersect($dazu, $b['dazu'])], static fn(int $id): bool => ($spuren[$id] ?? 1) === 1));
            if ($eng) $o .= '<p>' . self::h($a['name'] . ' und ' . $x['name'] . ' brauchen beide ' . $namen[$eng[0]]) . ': Sie werden nie gleichzeitig vergeben.</p>';
            else $zugleich[] = (string)$x['name'];
        }
        return $o . ($zugleich ? '<p>' . self::h($a['name'] . ' geht gleichzeitig mit ' . Ressourcen::und($zugleich)) . '.</p>' : '');
    }
}
