<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Erstvorstellung, Erst- und Zweitbesuch, Versicherung: was Einstellungen, „Termin vergeben“ und Tagesliste dazu zeigen (Klassen Besuch und Erstvorstellung). '' = dort steht nichts. */
final class BesuchAnsicht extends Ansicht {
    /** Kasten unter der Liste der Terminarten, solange es keine für neue Patienten gibt */
    public static function vorschlag(): string {
        return !Erstvorstellung::fehlt() ? '' : '<div class="kal-vorschlag" id="erstvorstellung">' . self::ico('person') . '<div><strong>Erstvorstellung anlegen</strong><p>Fertiger Vorschlag für neue Patienten: ' . Erstvorstellung::DAUER . ' Minuten' . (($b = Erstvorstellung::bogen()) ? ', mit „' . self::h($b['titel']) . '“' : '') . '. Danach tragen Sie die Zeiten ein und schalten „Homepage“ ein.</p></div>'
            . self::form('erstvorstellung', [], '<button aria-label="Erstvorstellung anlegen">Anlegen</button>', 'inline') . '</div>';
    }

    /** Zelle „Fragebogen geht mit“ in der Liste der Terminarten: Auswahl speichert sofort, darunter „von selbst“ */
    public static function bogen(array $a, array $boegen): string {
        $da = $a['bogen'] === null ? 0 : (int)$a['bogen'];
        if (!$boegen && !$da) return '<span class="muted kal-artbogen">–</span>';
        $wahl = '<option value="">ohne</option>';
        foreach (array_column($boegen, 'titel', 'id') + ($da ? [$da => $a['bogen_titel'] . ' (gerade nicht verfügbar)'] : []) as $id => $t) $wahl .= '<option value="' . $id . '"' . ($id === $da ? ' selected' : '') . '>' . self::h((string)$t) . '</option>';
        $an = (int)$a['bogen_auto'] === 1; $name = self::h((string)$a['name']);
        return '<div class="kal-artbogen">' . self::form('art-bogen', ['art' => $a['kennung']], '<b>Fragebogen</b><select name="bogen" aria-label="Fragebogen zu ' . $name . '">' . $wahl . '</select><noscript><button class="small">Speichern</button></noscript>', '', ' data-auto')
            . (!$da ? '' : self::form('art-bogen', ['art' => $a['kennung'], 'auto' => $an ? 0 : 1], '<button class="schalter' . ($an ? ' an' : '') . '" title="' . ($an ? 'Ausschalten' : 'Einschalten') . '" aria-label="Fragebogen zu ' . $name . ' nach der Buchung von selbst schicken ' . ($an ? 'ausschalten' : 'einschalten') . '"></button><small>' . ($an ? 'geht von selbst mit' : 'nur auf Klick') . '</small>', 'kal-artwo')) . '</div>';
    }

    /** Unter der Liste: was „geht von selbst mit“ heißt; nur, wenn irgendwo ein Bogen gewählt ist */
    public static function bogenHinweis(array $arten): string {
        $mit = array_filter($arten, static fn(array $a): bool => $a['bogen'] !== null);
        if (!$mit) return '';
        $neu = array_filter($mit, static fn(array $a): bool => (int)$a['neu'] === 1 && (int)$a['bogen_auto'] === 1);
        return '<p class="muted">„Geht von selbst mit“: Der Fragebogen kommt nach jeder Buchung per SMS, von der Homepage, vom Telefonmenü und von Ihnen. Hat der Anlass einen eigenen Fragebogen, geht nur dieser.' . ($neu ? ' Bei neuen Patienten geht er an die Nummer, die sie eintippen. Diese SMS nennt nur Ihre Praxis und den Link.' : '') . '</p>'
            . ($neu && Terminbogen::liste() && !Terminbogen::kann('neutral') ? '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . Terminbogen::VERALTET . ' Bis dahin geht an neue Patienten kein Fragebogen.</div></div>' : '');
    }

    /** In „Für welche Patienten“: neue Patienten, Besuch im Quartal, späterer Beginn beim Zweitbesuch */
    public static function felder(array $a): string {
        $ab = (int)$a['zweit_ab']; $chips = $wen = '';
        foreach (Besuch::WAHL as $w => $t) $chips .= self::chip('radio', 'besuch', (string)$w, $t, $w === $a['besuch']);
        foreach (Besuch::WEN as $w => $t) $wen .= '<option value="' . $w . '"' . ($w === $a['zweit_wen'] ? ' selected' : '') . '>' . $t . '</option>';
        $wann = '';
        foreach (['' => 'sofort möglich', 'tage' => 'frühestens in', 'quartal' => 'erst ab dem nächsten Quartal'] as $w => $t) $wann .= '<option value="' . $w . '"' . ($w === ($ab > 0 ? 'tage' : ($ab ? 'quartal' : '')) ? ' selected' : '') . '>' . $t . '</option>';
        return '<label class="check"><input type="checkbox" name="neu" value="1"' . ((int)$a['neu'] ? ' checked' : '') . '> Für neue Patienten</label>'
            . '<fieldset class="kal-besuch"><legend>Besuch im Quartal ' . \PraxisherzModul::hilfe('Der erste Besuch in einem Quartal ist der Erstbesuch, jeder weitere ein Zweitbesuch. Auf der Homepage fragt die Seite nur dann danach, wenn eine Terminart einen Unterschied macht. Was der Patient angibt, prüft Praxisherz nicht nach außen. Dringende Termine sind immer ausgenommen.') . '</legend><div class="vg-chips">' . $chips . '</div>'
            . '<div class="kal-zweit"><label>Zweitbesuch<select name="zweit">' . $wann . '</select></label><label class="kal-zweit-tage"><input type="number" name="zweit_tage" min="1" max="' . Besuch::TAGE_MAX . '" value="' . ($ab > 0 ? $ab : 14) . '" aria-label="Tage"> Tagen</label><label class="kal-zweit-wen">gilt für<select name="zweit_wen">' . $wen . '</select></label></div></fieldset>'
            . '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>Gesetzlich Versicherte dürfen Sie als Vertragsarztpraxis bei Terminen nicht ohne sachlichen Grund benachteiligen. Bitte klären Sie Unterschiede vorher mit Ihrer KV.</div></div>';
    }

    /** Über den Terminarten auf „Termin vergeben“: Auswahl, die nur Passendes zeigt (regeln.js); vorgewählt, sobald ein Patient im Kopf steht. $wahl = {besuch, vers} aus der Adresse */
    public static function filter(array $arten, array $wahl): string {
        $f = Besuch::filter($arten);
        if (!$f || count($arten) < 2) return '';
        $gruppe = static function (string $name, array $werte) use ($wahl): string {
            $o = '';
            foreach ($werte as $w => $t) $o .= self::chip('radio', $name, (string)$w, $t, (string)$w === ($wahl[$name] ?? ''), ' data-kal-filter form=""');
            return '<div class="vg-chips" role="group">' . $o . '</div>';
        };
        return '<div class="kal-filter" data-kal-filterzeile' . (array_filter($wahl) ? ' data-selbst' : '') . '>' . (isset($f['besuch']) ? $gruppe('besuch', ['' => 'jeder Besuch', 'erst' => 'Erstbesuch', 'zweit' => 'Zweitbesuch']) : '')
            . (isset($f['versicherung']) ? $gruppe('vers', ['' => 'jede Versicherung', 'gesetzlich' => 'Gesetzlich', 'hzv' => 'HZV', 'privat' => 'Privat']) : '') . '</div>';
    }

    /** Merkmale einer Terminart für den Filter */
    public static function merkmale(array $a): string {
        $v = (int)$a['dringend'] ? [] : Regeln::fuer($a)['versicherung'];
        return ' data-besuch="' . ((int)$a['dringend'] ? '' : self::h((string)$a['besuch'])) . '" data-vers="' . implode(' ', $v) . '"';
    }

    /** Kasten zum gewählten Patienten: „Schon 1 Besuch in diesem Quartal“, gefüllt von regeln.js */
    public static function platz(array $arten): string {
        return !isset(Besuch::filter($arten)['besuch']) ? '' : '<div class="kal-hinweis kal-regel" role="status" data-kal-besuch data-kal-p hidden>' . self::ico('info') . '<div><span></span> <button type="button" class="secondary small" hidden>So bald wie möglich</button></div></div>';
    }

    /** Marken am Termin: „Zweitbesuch, laut Patient“, „gesetzlich, laut Patient“ */
    public static function marken(array $t): string { return implode('', array_map(static fn(string $x): string => ' <span class="tag opt">' . self::h($x) . '</span>', Besuch::laut($t))); }

    /** Erstvorstellung am Termin: ruhiger Hinweis, was mit einem neuen Patienten zu tun ist */
    public static function neu(array $t): string {
        $l = Erstvorstellung::lage($t);
        if ($l === null) return '';
        return '<small class="kal-neu" data-kal-p>' . self::ico('person') . '<span>' . self::h($l['text']) . '</span>' . ($l['zuordnen'] && !empty(self::$r['kalender']) ? self::form('patient-zuordnen', ['id' => $t['id'], 'nummer' => $l['nummer'], 'von_tag' => $t['tag']], '<button class="secondary small">Zuordnen</button>', 'inline') : '') . '</small>';
    }
}
