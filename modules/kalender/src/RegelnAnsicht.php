<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was Regeln je Patient auf den Seiten zeigen (Klasse Regeln); '' = dort steht nichts. */
final class RegelnAnsicht extends Ansicht {
    /** Unter „Termin vergeben“: Hinweis zum gewählten Patienten, gefüllt von regeln.js. Er hält nichts auf. */
    public static function platz(array $art): string { return (int)($art['dringend'] ?? 0) ? '' : '<div class="kal-hinweis kal-regel" role="note" data-kal-regeln data-kal-p hidden>' . self::ico('info') . '<div></div></div>'; }

    /** Zeile „Für welche Patienten“ unter „Mehr zu dieser Terminart“ */
    public static function art(array $a): string {
        $w = Regeln::fuer($a); $v = $g = '';
        foreach (['privat', 'hzv', 'gesetzlich'] as $x) $v .= self::chip('checkbox', 'versicherung[]', $x, Regeln::VERSICHERUNG[$x], in_array($x, $w['versicherung'], true));
        foreach (Regeln::VERSICHERUNG as $x => $name) $g .= '<label class="kal-luft-zahl"><span>' . $name . '</span><input type="number" name="grenze[' . $x . ']" min="1" max="99" value="' . ($w['grenzen'][$x] ?? '') . '"></label>';
        return self::form('art-patienten', ['art' => $a['kennung'], 'mehr' => 'patienten'], '<p>Passt etwas nicht, sieht das Ihr Team als Hinweis. Abgewiesen wird niemand. Nach Versicherung und Besuch fragt auch die Homepage, wenn Sie hier etwas festlegen.</p>'
            . '<label class="check"><input type="checkbox" name="bekannt" value="1"' . ($w['bekannt'] ? ' checked' : '') . '> Nur für bekannte Patienten</label>'
            . '<fieldset><legend>Versicherung <small class="muted">keine angetippt: alle</small></legend><div class="vg-chips">' . $v . '</div></fieldset>'
            . '<fieldset class="kal-alter"><legend>Alter <small class="muted">leer: egal</small></legend><label class="kal-luft-zahl"><span>von</span><input type="number" name="alter_von" min="0" max="120" value="' . $w['alter_von'] . '"></label><label class="kal-luft-zahl"><span>bis</span><input type="number" name="alter_bis" min="0" max="120" value="' . $w['alter_bis'] . '"><span>Jahre</span></label></fieldset>'
            . BesuchAnsicht::felder($a)
            . '<details class="kal-quartal"' . ($w['grenzen'] ? ' open' : '') . '><summary>Höchstens so viele Termine je Patient und Quartal</summary><div class="kal-hinweis" role="note">' . self::ico('warnung') . '<div>Bitte vorher rechtlich prüfen lassen. Weniger Termine für gesetzlich Versicherte können gegen Ihre Pflichten als Kassenarzt verstoßen.</div></div>' . $g . '</details>'
            . '<button class="secondary">Speichern</button>', 'kal-einst kal-schmal');
    }

    /** Unter „Verpasste Termine“: ab wann ansprechen, laufende Sperren */
    public static function einstellung(\PraxisherzModul $k): string {
        $o = '';
        if (Zaehler::an()) {
            $s = Regeln::schwellen();
            $feld = static fn(string $n, string $text): string => '<label class="kal-luft-zahl"><span>ab</span><input type="number" name="' . $n . '" min="1" max="20" value="' . ($s[$n] ?: '') . '"><span>' . $text . '</span></label>';
            $o .= self::form('schwellen-speichern', [], '<h3>„Bitte ansprechen“ zeigen ' . \PraxisherzModul::hilfe('Über der Tagesliste steht dann, mit wem Sie einmal reden sollten. Mehr geschieht nicht von selbst. Leer heißt: nie.') . '</h3>' . $feld('nicht', '× nicht erschienen') . $feld('kurz', '× kurzfristig abgesagt oder verschoben') . '<button class="secondary">Speichern</button>', 'kal-einst kal-schwellen', ' id="schwellen"');
        }
        $zeilen = '';
        foreach (Regeln::sperren($k) as $s) $zeilen .= '<li><div><span>' . self::name($s['name']) . ' <span class="muted" data-kal-p>' . self::geb($s['geburtsdatum']) . '</span><small class="muted kal-klein">bis ' . Zeit::kurz($s['bis']) . substr($s['bis'], 0, 4) . ', eingetragen von ' . self::h($s['wer']) . '<span data-kal-p>: ' . self::h($s['begruendung']) . '</span></small></span></div>'
            . (empty(self::$r['sperren']) ? '' : self::form('sperre-aufheben', ['id' => $s['id'], 'seite' => 'einstellungen'], '<button class="secondary small" data-frage="Sperre aufheben?">Aufheben</button>', 'inline')) . '</li>';
        return $o . ($zeilen === '' ? '' : '<h3>Online-Sperren</h3><ul class="kal-sperrliste">' . $zeilen . '</ul>');
    }

    /** Karte „Bitte ansprechen“ über der Tagesliste */
    public static function ansprechen(\PraxisherzModul $k): string {
        $liste = Regeln::ansprechen();
        if (!$liste) return '';
        $o = '';
        foreach (array_slice($liste, 0, 10) as $z) {
            $p = Termine::patientVon($k, $z['person']);
            $n = Speicher::zeile("SELECT id, tag, beginn FROM termine WHERE person = ? AND stand IN ('gebucht', 'vorgemerkt', 'da') AND beginn >= CAST(? AS INTEGER) ORDER BY beginn LIMIT 1", [$z['person'], (int)Zeit::punkt(Zeit::heute(), 0)]);
            $monate = '';
            foreach (Regeln::MONATE as $m => $text) $monate .= '<option value="' . $m . '">' . $text . '</option>';
            $was = implode(', ', array_filter([$z['nicht'] ? $z['nicht'] . ' × nicht erschienen' : '', $z['kurz'] ? $z['kurz'] . ' × kurzfristig abgesagt oder verschoben' : '']));
            $haken = '<label class="check"><input type="checkbox" name="gesprochen" value="1" required> Ich habe mit dem Patienten gesprochen.</label>';
            $o .= '<li><div>' . self::name(trim($p['vorname'] . ' ' . $p['nachname'])) . ' <span class="muted" data-kal-p>' . self::geb((string)$p['geburtsdatum']) . '</span><small class="muted kal-klein">' . $was . ($n ? '. Nächster Termin: <a href="' . self::a('/?tag=' . $n['tag'] . '&id=' . $n['id']) . '#t' . $n['id'] . '">' . Zeit::kurz((string)$n['tag']) . ', ' . Zeit::uhrVon((int)$n['beginn']) . '</a>' : '') . '</small></div>'
                . '<div class="kal-knoepfe">' . self::form('gesprochen', ['id' => $z['person'], 'gesprochen' => 1], '<button class="secondary small" data-frage="Haben Sie mit ihm gesprochen?">Besprochen</button>', 'inline')
                . (empty(self::$r['sperren']) ? '' : '<details class="kal-sperren-auf"><summary>Online sperren</summary>' . self::form('online-sperren', ['id' => $z['person']], $haken . '<label>Begründung<textarea name="begruendung" rows="2" minlength="10" maxlength="400" required></textarea></label><label>Dauer<select name="monate">' . $monate . '</select></label><p class="muted">Bucht er online, steht der Termin unter „Bitte klären“. Er selbst liest davon nichts. Dringende Termine bleiben immer möglich.</p><button class="primary">Sperre eintragen</button>') . '</details>') . '</div></li>';
        }
        return '<details class="kal-klaeren kal-ansprechen" id="ansprechen" open><summary><h2>' . self::ico('person') . 'Bitte ansprechen</h2></summary><ul>' . $o . '</ul>' . (count($liste) > 10 ? '<p class="muted">und ' . (count($liste) - 10) . ' weitere</p>' : '') . '</details>';
    }
}
