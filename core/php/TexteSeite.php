<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Praxis → Texte und Signatur: links die Texte (Filter SMS | E-Mail | Fax, Reihenfolge per Ziehen), rechts der gewählte Text und die E-Mail-Signatur.
 * Texte, die ein Modul von selbst mitschickt (Texte::FEST), stehen darunter. Orte und feste Texte nicht installierter Module erscheinen nicht.
 */
final class TexteSeite {
    public const PFAD = '/verwaltung/texte';

    /** @param list<string> $module installierte Module und „karte“ */
    public function __construct(private Texte $t, private string $csrf, private string $praxis, private array $module) {}

    public static function adresse(string $weg = '', string $id = '', bool $neu = false): string {
        $q = http_build_query(array_filter(['weg' => $weg, 'id' => $id, 'neu' => $neu ? '1' : '']));
        return self::PFAD . ($q !== '' ? '?' . $q : '');
    }

    private function form(string $aktion, string $weg, string $id, string $inhalt, string $extra = ''): string {
        return '<form method="post" action="' . self::PFAD . '"' . $extra . '>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="weg" value="' . $weg . '">'
            . '<input type="hidden" name="id" value="' . V::h($id) . '">' . $inhalt . '</form>';
    }

    public function seite(string $weg, string $id, bool $neu, ?array $eingabe): string {
        $liste = array_values(array_filter($this->t->laden()['liste'], static fn($t) => $weg === '' || in_array($weg, $t['wege'], true)));
        $fest = array_filter(Texte::FEST, fn($f) => in_array($f['modul'], $this->module, true) && ($weg === '' || $f['weg'] === $weg));
        $wahl = $neu ? null : $this->t->eins($id);
        $festId = !$neu && isset(Texte::FEST[$id]) ? $id : '';
        // Ohne Wahl steht rechts gleich der erste Text zum Ändern (am Handy nur die Liste, siehe core.css).
        $selbst = $neu || $wahl || $festId !== '';
        if (!$selbst) {
            $wahl = $liste[0] ?? null;
            if (!$wahl) $festId = (string)(array_key_first($fest) ?? '');
        }
        $o = '<div class="tx' . ($selbst ? ' tx-auf' : '') . '"><section class="card tx-liste"><nav class="vg-chips" aria-label="Texte für">';
        foreach (['' => 'Alle'] + Texte::WEGE as $w => $name) $o .= '<a class="vg-chip' . ($w === $weg ? ' on" aria-current="true' : '') . '" href="' . V::h(self::adresse($w)) . '">' . $name . '</a>';
        $o .= '</nav>';
        if ($liste) {
            $o .= '<ol class="tx-zeilen" data-tx-ordnen="' . self::PFAD . '" data-csrf="' . V::h($this->csrf) . '">';
            foreach ($liste as $t) $o .= $this->zeile($t['id'], $t['titel'], $t['wege'], $this->orte($t['orte']), $wahl !== null && $wahl['id'] === $t['id'], $weg, $t['text']);
            $o .= '</ol>';
        } else $o .= '<p class="leerstand">Noch kein Text' . ($weg !== '' ? ' für ' . Texte::WEGE[$weg] : '') . '. <a href="' . V::h(self::adresse($weg, '', true)) . '">Text anlegen</a></p>';
        if ($fest) {
            $o .= '<h3 class="tx-zwischen">Schickt Praxisherz von selbst</h3><ol class="tx-zeilen">';
            foreach ($fest as $k => $f) $o .= $this->zeile($k, $f['titel'], [$f['weg']], $f['ort'], $festId === $k, $weg, $this->t->fest($k)['text']);
            $o .= '</ol>';
        }
        $o .= '</section><div class="tx-rechts">' . ($festId !== '' ? $this->festKarte($festId, $weg, $eingabe) : ($neu || $wahl ? $this->karte($wahl, $weg, $eingabe) : '')) . $this->signatur($weg, $id, $eingabe) . '</div></div>';
        return $o;
    }

    private function orte(array $orte): string {
        $da = array_intersect($orte, $this->module);
        return implode(', ', array_map(static fn($k) => Texte::ORTE[$k], $da ?: $orte));
    }

    private function zeile(string $id, string $titel, array $wege, string $orte, bool $an, string $weg, string $text): string {
        return '<li class="tx-zeile' . ($an ? ' an' : '') . '" data-id="' . V::h($id) . '"><a href="' . V::h(self::adresse($weg, $id)) . '" title="' . V::h($text) . '"' . ($an ? ' aria-current="true"' : '') . '><strong>' . V::h($titel) . '</strong>'
            . '<span class="tx-wege">' . implode(' · ', array_map(static fn($w) => Texte::WEGE[$w], $wege)) . '</span><span class="tx-orte">' . V::h($orte) . '</span><span class="ib" aria-hidden="true">' . V::icon('stift') . '</span></a></li>';
    }

    /** Rechte Karte: Text zum Anklicken ändern ($t = null: neu). */
    private function karte(?array $t, string $weg, ?array $eingabe): string {
        $id = $t['id'] ?? '';
        $t ??= ['titel' => '', 'text' => '', 'art' => 'alle', 'wege' => [$weg !== '' ? $weg : 'sms'], 'orte' => $weg === 'fax' ? ['dokumente'] : ['telefon']];
        if (($eingabe['aktion'] ?? '') === 'speichern') foreach ($t as $k => $w) if ($k !== 'id') $t[$k] = is_array($w) ? (array)($eingabe[$k] ?? []) : (is_string($eingabe[$k] ?? null) ? $eingabe[$k] : '');
        $wahl = static function (string $name, string $wert, string $label, bool $an, string $extra = ''): string {
            return '<label class="vg-chip"><input type="checkbox" name="' . $name . '[]" value="' . $wert . '"' . ($an ? ' checked' : '') . $extra . '>' . V::icon('st:haken') . V::h($label) . '</label>';
        };
        $wege = $orte = $ph = $arten = '';
        foreach (Texte::WEGE as $k => $l) $wege .= $wahl('wege', $k, $l, in_array($k, $t['wege'], true), ' data-tx-max="' . Texte::ZEICHEN[$k] . '"');
        foreach (Texte::ORTE as $k => $l) {
            $an = in_array($k, $t['orte'], true);
            // Modul gerade nicht installiert: Die Wahl bleibt unsichtbar erhalten.
            $orte .= in_array($k, $this->module, true) ? $wahl('orte', $k, $l, $an) : ($an ? '<input type="hidden" name="orte[]" value="' . $k . '">' : '');
        }
        foreach (Texte::PLATZHALTER as $k => $was) $ph .= '<button type="button" class="vg-chip' . (in_array($k, Texte::PLATZHALTER_FAX, true) ? '' : ' tx-nur-patient') . '" data-tx-platzhalter="{{' . $k . '}}" title="' . V::h($was) . '">{{' . $k . '}}</button>';
        foreach (Texte::ARTEN as $k => $l) $arten .= '<option value="' . $k . '"' . ($t['art'] === $k ? ' selected' : '') . '>' . V::h($l) . '</option>';
        return '<section class="card" id="text"><h2>' . ($id === '' ? 'Neuer Text' : V::h($t['titel'] !== '' ? $t['titel'] : 'Text ändern')) . '</h2>' . $this->form('speichern', $weg, $id,
            '<label>Titel<input name="titel" maxlength="' . Texte::TITEL_MAX . '" required value="' . V::h($t['titel']) . '"' . ($id === '' ? ' autofocus' : '') . '></label>'
            . $this->textfeld('text', 'Text', $t['text'], 7) . '<div class="vg-chips" role="group" aria-label="Platzhalter einfügen">' . $ph . '</div>'
            . '<fieldset class="tx-wahl"><legend>Für</legend><div class="vg-chips">' . $wege . '</div></fieldset>'
            . '<fieldset class="tx-wahl"><legend>Zeigen in</legend><div class="vg-chips">' . $orte . '</div></fieldset>'
            . (in_array('telefon', $this->module, true) ? '<label class="tx-art">Im Telefon bei<select name="art">' . $arten . '</select></label>' : '<input type="hidden" name="art" value="' . V::h($t['art']) . '">')
            . '<p class="muted tx-nur-fax">„…“ steht für eine Angabe, die beim Antworten noch einzutragen ist.</p>'
            . '<button class="primary">Speichern</button>', ' class="tx-form"')
            . ($id !== '' ? $this->form('loeschen', $weg, $id, '<button class="ib rot" title="Text löschen" aria-label="Text löschen" data-loeschen="Text löschen?">' . V::icon('st:papierkorb') . '</button>', ' class="tx-weg"') : '') . '</section>';
    }

    private function textfeld(string $name, string $label, string $wert, int $zeilen, int $max = 0): string {
        return '<label>' . $label . '<textarea name="' . $name . '" rows="' . $zeilen . '" required data-tx-text' . ($max ? ' data-tx-grenze="' . $max . '"' : '') . '>' . V::h($wert) . '</textarea></label><small class="muted tx-zahl" data-tx-zahl></small>';
    }

    /** Rechte Karte: fester Begleittext eines Moduls. */
    private function festKarte(string $id, string $weg, ?array $eingabe): string {
        $f = Texte::FEST[$id];
        $t = $this->t->fest($id);
        if (($eingabe['aktion'] ?? '') === 'fest') foreach (['betreff', 'text'] as $k) if (is_string($eingabe[$k] ?? null)) $t[$k] = $eingabe[$k];
        $ph = '';
        foreach ($f['platzhalter'] as $k => $was) $ph .= '<button type="button" class="vg-chip" data-tx-platzhalter="{{' . $k . '}}" title="' . V::h($was) . '">{{' . $k . '}}</button>';
        $pflicht = implode(', ', array_map(static fn($p) => '{{' . $p . '}}', $f['pflicht']));
        return '<section class="card" id="text"><h2>' . V::h($f['titel']) . '</h2><p class="muted">' . V::h($f['ort']) . ' schickt diesen Text als ' . Texte::WEGE[$f['weg']] . ' mit. ' . V::h($pflicht) . ' muss darin stehen.</p>'
            . $this->form('fest', $weg, $id, ($f['weg'] === 'mail' ? '<label>Betreff<input name="betreff" maxlength="150" required value="' . V::h($t['betreff']) . '"></label>' : '')
                . $this->textfeld('text', 'Text', $t['text'], $f['weg'] === 'sms' ? 5 : 11, $f['max'] ?? Texte::ZEICHEN[$f['weg']]) . '<div class="vg-chips" role="group" aria-label="Platzhalter einfügen">' . $ph . '</div><button class="primary">Speichern</button>', ' class="tx-form"')
            . ($t['eigen'] ? $this->form('fest-vorgabe', $weg, $id, '<button class="secondary" data-frage="Vorgabe wiederherstellen?">Vorgabe wiederherstellen</button>') : '') . '</section>';
    }

    private function signatur(string $weg, string $id, ?array $eingabe): string {
        $s = ($eingabe['aktion'] ?? '') === 'signatur' ? (string)($eingabe['signatur'] ?? '') : $this->t->laden()['signatur'];
        return '<section class="card" id="signatur"><h2>' . V::icon('mail') . ' E-Mail-Signatur</h2>' . $this->form('signatur', $weg, $id,
            '<textarea name="signatur" rows="5" maxlength="' . Texte::SIGNATUR_MAX . '" aria-label="E-Mail-Signatur" placeholder="' . V::h(Texte::signaturVorgabe($this->praxis)) . '">' . V::h($s) . '</textarea>'
            . '<p class="muted">Steht unter jeder E-Mail an Patienten. Leer: „Mit freundlichen Grüßen“ und der Name der Praxis.</p><button class="primary">Speichern</button>', ' class="tx-form"') . '</section>';
    }
}
