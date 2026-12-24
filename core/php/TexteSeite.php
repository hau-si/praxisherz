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

    /** @var list<string> Module, deren bisherige Texte noch nicht hier sind: Bis dahin gelten sie dort, und hier lässt sich nichts ändern, was sie später verdrängen würde. */
    private array $wartet;

    /** @param list<string> $module installierte Module und „karte“ */
    public function __construct(private Texte $t, private string $csrf, private string $praxis, private array $module, private string $telefon = '', private bool $admin = true) { $this->wartet = $t->wartend($module); }

    public static function adresse(string $weg = '', string $id = '', bool $neu = false): string {
        $q = http_build_query(array_filter(['weg' => $weg, 'id' => $id, 'neu' => $neu ? '1' : '']));
        return self::PFAD . ($q !== '' ? '?' . $q : '');
    }

    /** @param list<string> $module */
    public static function wartetText(array $module): string {
        $namen = implode(' und ', array_map(static fn($m) => Texte::ORTE[$m] ?? $m, $module));
        return 'Die bisherigen Texte aus ' . $namen . ' sind noch nicht hier. Bis dahin gelten sie dort weiter; ändern lassen sich Texte und Signatur, sobald sie übernommen sind (meist nach wenigen Minuten).';
    }

    private function form(string $aktion, string $weg, string $id, string $inhalt, string $extra = '', bool $offen = false): string {
        if ($this->wartet && in_array($aktion, ['speichern', 'loeschen', 'signatur'], true)) $inhalt = str_replace('<button ', '<button disabled ', $inhalt);
        if ($offen) $extra .= ' data-tx-offen';                       // nach einer Fehlermeldung: Eingaben sind noch nicht gespeichert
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
        $weg0 = array_intersect($this->t->nichtUebernommen(), $this->module);
        $o = $weg0 ? '<p class="error">Die bisherigen Texte aus ' . implode(' und ', array_map(static fn($m) => Texte::ORTE[$m] ?? $m, $weg0)) . ' ließen sich nicht übernehmen: Zusammen sind es zu viele oder zu lange Texte. Dort ist noch alles gespeichert. Bitte hier Texte löschen oder kürzen, dann kommen sie von selbst.</p>' : '';
        if ($this->wartet) $o .= '<p class="notice" data-tx-wartet>' . self::wartetText($this->wartet) . ' Ist das Modul noch nicht auf dem neuen Stand, bitte ' . ($this->admin ? 'unter <a href="/verwaltung/module">Einrichtung → Module</a> aktualisieren' : 'den Admin fragen') . '.</p>';
        $o .= '<div class="tx' . ($selbst ? ' tx-auf' : '') . '"><section class="card tx-liste"><div class="tx-kopf"><nav class="vg-chips" aria-label="Texte für">';
        foreach (['' => 'Alle'] + Texte::WEGE as $w => $name) $o .= '<a class="vg-chip' . ($w === $weg ? ' on" aria-current="true' : '') . '" href="' . V::h(self::adresse($w)) . '">' . $name . '</a>';
        $o .= '</nav>' . '<a class="ib haupt" href="' . V::h(self::adresse($weg, '', true)) . '" title="Neuer Text" aria-label="Neuer Text">' . V::icon('st:plus') . '</a>' . '</div>';
        if ($liste) {
            $o .= '<ol class="tx-zeilen"' . ($this->wartet ? '' : ' data-tx-ordnen="' . self::PFAD . '"') . ' data-csrf="' . V::h($this->csrf) . '">';
            foreach ($liste as $t) $o .= $this->zeile($t['id'], $t['titel'], $t['wege'], $this->orte($t['orte']), $wahl !== null && $wahl['id'] === $t['id'], $weg, $t['text']);
            $o .= '</ol>';
        } else $o .= '<p class="leerstand">Noch kein Text' . ($weg !== '' ? ' für ' . Texte::WEGE[$weg] : '') . '. <a href="' . V::h(self::adresse($weg, '', true)) . '">Text anlegen</a></p>';
        if ($fest) {
            $o .= '<h3 class="tx-zwischen">Begleittexte beim Versand</h3><ol class="tx-zeilen">';
            foreach ($fest as $k => $f) $o .= $this->zeile($k, $f['titel'], [$f['weg']], $f['ort'], $festId === $k, $weg, $this->t->fest($k)['text']);
            $o .= '</ol>';
        }
        $o .= '</section><div class="tx-rechts">' . '<a class="tx-zurueck" href="' . V::h(self::adresse($weg)) . '">' . V::icon('zurueck') . 'Zur Liste</a>' . ($festId !== '' ? $this->festKarte($festId, $weg, $eingabe) : ($neu || $wahl ? $this->karte($wahl, $weg, $eingabe) : '')) . $this->nennen($weg, $id, $eingabe) . $this->signatur($weg, $id, $eingabe) . $this->rueck($weg, $id) . '</div></div>';
        return $o;
    }

    private function orte(array $orte): string {
        $da = array_intersect($orte, $this->module);
        return implode(', ', array_map(static fn($k) => Texte::ORTE[$k], $da ?: $orte));
    }

    private function zeile(string $id, string $titel, array $wege, string $orte, bool $an, string $weg, string $text): string {
        return '<li class="tx-zeile' . ($an ? ' an' : '') . '" data-id="' . V::h($id) . '"><a href="' . V::h(self::adresse($weg, $id)) . '" title="' . V::h($text) . '"' . ($an ? ' aria-current="true"' : '') . '><strong>' . V::h($titel) . '</strong>'
            . '<span class="tx-wo"><span class="tx-wege">' . implode(' · ', array_map(static fn($w) => Texte::WEGE[$w], $wege)) . '</span><span class="tx-orte">' . V::h($orte) . '</span></span><span class="ib" aria-hidden="true">' . V::icon('stift') . '</span></a></li>';
    }

    /** Rechte Karte: Text zum Anklicken ändern ($t = null: neu). */
    private function karte(?array $t, string $weg, ?array $eingabe): string {
        $id = $t['id'] ?? '';
        $t ??= ['titel' => '', 'text' => '', 'art' => 'alle', 'wege' => [$weg !== '' ? $weg : 'sms'], 'orte' => ['fax' => ['dokumente'], 'mail' => ['telefon']][$weg] ?? ['telefon', 'karte']];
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
        foreach (Texte::PLATZHALTER as $k => $was) $ph .= $this->platzhalter($k, $was, in_array($k, Texte::PLATZHALTER_FAX, true) ? '' : ' tx-nur-patient');
        foreach (Texte::ARTEN as $k => $l) $arten .= '<option value="' . $k . '"' . ($t['art'] === $k ? ' selected' : '') . '>' . V::h($l) . '</option>';
        return '<section class="card" id="text"><h2>' . ($id === '' ? 'Neuer Text' : V::h($t['titel'] !== '' ? $t['titel'] : 'Text ändern')) . '</h2>' . $this->form('speichern', $weg, $id,
            '<label>Titel<input name="titel" maxlength="' . Texte::TITEL_MAX . '" required value="' . V::h($t['titel']) . '"' . ($id === '' ? ' autofocus' : '') . '></label>'
            . $this->textfeld('text', 'Text', $t['text'], 7) . '<div class="vg-chips" role="group" aria-label="Platzhalter einfügen">' . $ph . '</div>'
            . '<fieldset class="tx-wahl"><legend>Für</legend><div class="vg-chips">' . $wege . '</div></fieldset>'
            . '<fieldset class="tx-wahl"><legend>Zeigen in</legend><div class="vg-chips">' . $orte . '</div></fieldset>'
            . (in_array('telefon', $this->module, true) ? '<label class="tx-art">Im Telefon bei<select name="art">' . $arten . '</select></label>' : '<input type="hidden" name="art" value="' . V::h($t['art']) . '">')
            . '<p class="muted tx-nur-fax">„…“ steht für eine Angabe, die beim Antworten noch einzutragen ist.</p>'
            . '<div class="tx-leiste"><button class="primary tx-speichern">Speichern</button></div>', ' class="tx-form"' . ($id === '' ? ' data-tx-neu' : ''), ($eingabe['aktion'] ?? '') === 'speichern')
            . ($id !== '' ? $this->form('loeschen', $weg, $id, '<button class="ib rot" title="Text löschen" aria-label="Text löschen" data-loeschen="Text löschen?">' . V::icon('st:papierkorb') . '</button>', ' class="tx-weg"') : '') . '</section>';
    }

    /** Knopf zum Einfügen: verständlich beschriftet, eingefügt wird der Platzhalter; das Beispiel zeigt die Vorschau. */
    private function platzhalter(string $k, string $was, string $klasse = ''): string {
        return '<button type="button" class="vg-chip' . $klasse . '" data-tx-platzhalter="{{' . $k . '}}" title="Fügt ein: ' . V::h($was) . '">' . V::h(Texte::BEISPIELE[$k][0]) . '</button>';
    }

    /** Textfeld mit Zeichenzähler und einer Zeile Vorschau mit einem erfundenen Patienten. $laengen = Höchstlängen eingesetzter Werte (zählen mit). */
    private function textfeld(string $name, string $label, string $wert, int $zeilen, int $max = 0, array $laengen = []): string {
        $tel = $this->telefon !== '' ? $this->telefon : '030 123456';
        $werte = ['praxis' => $this->praxis !== '' ? $this->praxis : 'Praxis Dr. Beispiel', 'praxis_telefon' => $tel, 'praxis_telefon_satz' => ' (' . $tel . ')', 'datum' => date('d.m.Y'), 'gueltig_bis' => date('d.m.Y', time() + 14 * 86400)] + array_map(static fn(array $b): string => $b[1], Texte::BEISPIELE);
        return '<label>' . $label . '<textarea name="' . $name . '" rows="' . $zeilen . '" required data-tx-text' . ($max ? ' data-tx-grenze="' . $max . '"' : '') . ($laengen ? ' data-tx-laengen="' . V::h((string)json_encode($laengen)) . '"' : '')
            . ($name === 'text' && !in_array('name', $this->t->nennen(), true) ? ' data-tx-sms="' . V::h((string)json_encode(Texte::werte('sms', [], []), JSON_UNESCAPED_UNICODE)) . '"' : '')
            . ' data-tx-beispiele="' . V::h((string)json_encode($werte, JSON_UNESCAPED_UNICODE)) . '">' . V::h($wert) . '</textarea></label><small class="muted tx-zahl" data-tx-zahl></small><p class="tx-vorschau" data-tx-vorschau hidden></p>'
            . '<p class="muted" data-tx-ohne-name hidden>Für die Anrede steht nur „Guten Tag“, Vor- und Nachname fallen weg: SMS und E-Mails können andere mitlesen. Das ist so eingestellt unter <a href="#nennen">Was Nachrichten nennen dürfen</a>.</p>';
    }

    /** „Was Nachrichten nennen dürfen“ (Wunsch des Nutzers 24.12.2026): Vorgabe aus, einschalten nur ein Admin nach Bestätigung, ausschalten ohne Rückfrage. */
    private function nennen(string $weg, string $id, ?array $eingabe): string {
        $an = $this->t->laden()['nennen'];
        $o = '<section class="card" id="nennen"><h2>' . V::icon('schloss') . ' Was Nachrichten nennen dürfen</h2><p class="muted">Ausgeschaltet bleiben die Nachrichten neutral. Eingeschaltet gilt es nur für Nummern und E-Mail-Adressen, die beim Patienten hinterlegt sind; '
            . 'an alle anderen geht nie mehr als „Bitte rufen Sie uns an“, aus dem Kalender nur Tag und Uhrzeit des Termins. Die Ansagen am Telefon nennen nie einen Namen, Rechnungen und Dokumente per E-Mail auch nicht.</p><ul class="tx-nennen">';
        foreach (Texte::NENNEN as $k => [$titel, $was, $lesbar]) {
            $x = $an[$k] ?? null;
            $o .= '<li id="nennen-' . $k . '"><div class="tx-nennen-kopf"><strong>' . V::h($titel) . '</strong>' . ($x ? '<span class="tag ok">An</span>' : '<span class="tag">Aus</span>') . '</div><p>' . V::h($was) . '</p>';
            if ($x) $o .= '<p class="muted">Eingeschaltet am ' . date('d.m.Y, H:i', $x['zeit']) . ' Uhr von ' . V::h($x['wer']) . '.</p>' . ($this->admin ? $this->form('nennen', $weg, $id, '<input type="hidden" name="was" value="' . $k . '"><input type="hidden" name="an" value="0"><button class="secondary">Ausschalten</button>') : '');
            elseif ($this->admin) $o .= '<details class="how"' . (($eingabe['aktion'] ?? '') === 'nennen' && ($eingabe['was'] ?? '') === $k ? ' open' : '') . '><summary>Einschalten</summary>' . $this->form('nennen', $weg, $id, '<input type="hidden" name="was" value="' . $k . '"><input type="hidden" name="an" value="1">'
                . '<p>Nachrichten sind auf dem Sperrbildschirm zu sehen, und Angehörige lesen oft mit. Sie erfahren dann, ' . V::h($lesbar) . '. Ihr Name und die Uhrzeit werden hier gespeichert.</p>'
                . '<label class="check"><input type="checkbox" name="bestaetigt" value="1" required> Ja, das ist so gewünscht</label><button class="primary">Einschalten</button>', ' class="tx-form"') . '</details>';
            $o .= '</li>';
        }
        return $o . '</ul>' . ($this->admin ? '' : '<p class="muted">Ändern kann das nur ein Admin.</p>') . '</section>';
    }

    /** Rechte Karte: fester Begleittext eines Moduls. */
    private function festKarte(string $id, string $weg, ?array $eingabe): string {
        $f = Texte::FEST[$id];
        $t = $this->t->fest($id);
        if (($eingabe['aktion'] ?? '') === 'fest') foreach (['betreff', 'text'] as $k) if (is_string($eingabe[$k] ?? null)) $t[$k] = $eingabe[$k];
        $ph = '';
        foreach ($f['platzhalter'] as $k => $was) $ph .= $this->platzhalter($k, $was);
        $pflicht = implode(', ', array_map(static fn($p) => '„' . Texte::BEISPIELE[$p][0] . '“', $f['pflicht']));
        return '<section class="card" id="text"><h2>' . V::h($f['titel']) . '</h2><p class="muted">' . V::h($f['ort']) . ' schickt diesen Text als ' . Texte::WEGE[$f['weg']] . ($f['pflicht'] ? ' mit. ' . V::h($pflicht) . ' muss darin stehen.' : '.') . (isset($f['hinweis']) ? ' ' . V::h($f['hinweis']) : '') . '</p>'
            . $this->form('fest', $weg, $id, ($f['weg'] === 'mail' ? '<label>Betreff<input name="betreff" maxlength="150" required value="' . V::h($t['betreff']) . '"></label>' : '')
                . $this->textfeld('text', 'Text', $t['text'], $f['weg'] === 'sms' ? 5 : 11, Texte::ZEICHEN[$f['weg']], $f['laengen'] ?? []) . '<div class="vg-chips" role="group" aria-label="Platzhalter einfügen">' . $ph . '</div><div class="tx-leiste"><button class="primary tx-speichern">Speichern</button></div>', ' class="tx-form"', ($eingabe['aktion'] ?? '') === 'fest')
            . ($t['eigen'] ? $this->form('fest-vorgabe', $weg, $id, '<button class="secondary" data-frage="Vorgabe wiederherstellen?">Vorgabe wiederherstellen</button>') : '') . '</section>';
    }

    /** Wie lange „Rückgängig“ nach dem Verschicken an Patienten dasteht (Telefon, Fragebogen, Dokumente, Kasse, Patientenkarte). */
    private function rueck(string $weg, string $id): string {
        $o = '';
        foreach (Texte::RUECK as $s => $l) $o .= '<option value="' . $s . '"' . ($this->t->laden()['rueck'] === $s ? ' selected' : '') . '>' . $l . '</option>';
        return '<section class="card" id="rueckgaengig"><h2>' . V::icon('zurueck') . ' Rückgängig nach dem Verschicken</h2>' . $this->form('rueck', $weg, $id,
            '<label>So lange lässt sich eine Nachricht an Patienten zurücknehmen<select name="rueck">' . $o . '</select></label>'
            . '<p class="muted">Gilt überall für SMS und E-Mails an Patienten und für Rechnungen aus der Kasse. So lange geht die Nachricht noch nicht hinaus. In Dokumente steht „Rückgängig“ ebenso lange nach „Gesehen“, „Erledigt“ und Papierkorb da.</p><button class="primary">Speichern</button>', ' class="tx-form"') . '</section>';
    }

    private function signatur(string $weg, string $id, ?array $eingabe): string {
        $s = ($eingabe['aktion'] ?? '') === 'signatur' ? (string)($eingabe['signatur'] ?? '') : $this->t->laden()['signatur'];
        return '<section class="card" id="signatur"><h2>' . V::icon('mail') . ' E-Mail-Signatur</h2>' . $this->form('signatur', $weg, $id,
            '<textarea name="signatur" rows="5" maxlength="' . Texte::SIGNATUR_MAX . '" aria-label="E-Mail-Signatur" placeholder="' . V::h(Texte::signaturVorgabe($this->praxis)) . '">' . V::h($s) . '</textarea>'
            . '<p class="muted">Steht unter jeder E-Mail an Patienten. Leer: „Mit freundlichen Grüßen“ und der Name der Praxis.</p><button class="primary tx-speichern">Speichern</button>', ' class="tx-form"', ($eingabe['aktion'] ?? '') === 'signatur') . '</section>';
    }
}
