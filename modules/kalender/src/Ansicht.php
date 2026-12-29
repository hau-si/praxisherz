<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Gemeinsames aller Seiten: Kopf, Formulare, Wortlaute. Alle Formulare gehen an /kalender/aktion; Angaben zum Patienten stehen nie in einer Adresse. */
class Ansicht {
    /** Pfad → [Titel, Symbol, Recht]; Knöpfe oben auf jeder Seite, dazu „+“; Tag, Woche und Jahr bilden zusammen einen Umschalter. Die Warteliste nur, wenn sie an ist oder noch jemand darauf steht */
    public const SEITEN = ['/' => ['Tag', 'kalender', 'kalender'], '/woche' => ['Woche', 'tabelle', 'kalender'], '/jahr' => ['Jahr', 'liste', 'kalender'], '/warteliste' => ['Warteliste', 'uhr', 'kalender'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'einstellen']];
    /** Seiten ohne eigenen Knopf: Pfad → [Titel, Recht] */
    public const WEITERE = ['/vergeben' => ['Termin vergeben', 'kalender'], '/verlegen' => ['Termin verlegen', 'kalender'], '/angaben' => ['Angaben zum Termin', 'kalender'], '/druck' => ['Tagesliste', 'kalender'], '/terminliste' => ['Terminliste', 'kalender'], '/links' => ['Terminlinks', 'kalender'], '/zahlen' => ['Zahlen je Woche', 'kalender'], '/aushang' => ['Aushang', 'einstellen'], '/ausfall' => ['Arzt fällt aus', 'kalender'], '/telefonliste' => ['Telefonliste', 'kalender'], '/klaeren' => ['Termine klären', 'kalender'], '/telefonliste/druck' => ['Telefonliste', 'kalender'], '/labor' => ['Laborwerte', 'kalender'], '/laborliste' => ['Laborliste', 'kalender'], '/laborliste/druck' => ['Laborliste', 'kalender']];
    /** @var array<string,bool> */
    public static array $r = [];
    public static string $csrf = '';
    /** Seiten des Umschalters */
    private const ZEITRAUM = ['/', '/woche', '/jahr'];
    /** Tag aus der Adresse: Der Umschalter bleibt dabei. '' = heute */
    public static string $tag = '';

    protected static function h(string $t): string { return \kal_h($t); }
    protected static function ico(string $n): string { return \PraxisherzModul::symbol($n); }
    public static function u(string $pfad): string { return \kal_basis() . $pfad; }
    /** Adresse innerhalb des Moduls als Attributwert */
    protected static function a(string $pfad): string { return self::h(self::u($pfad)); }
    protected static function n(int $z, string $ein, string $viele): string { return $z . ' ' . ($z === 1 ? $ein : $viele); }

    public static function datei(string $f): string { return self::a('/assets/' . $f) . '?v=' . \PraxisherzDatei::pruefsumme(dirname(__DIR__) . '/public/assets/' . $f); }
    /** Eigene Dateien der Teile, die es noch nicht überall gibt; eingebunden nur, wenn die Datei da ist. Stile nach, Skripte vor kalender.js, damit sie dessen Ereignisse kal:zeit und kal:patient von Anfang an hören. */
    private const TEILE = ['erinnerung', 'zeiten', 'buchung', 'ausfall', 'anlass', 'warteliste', 'regeln', 'wartende', 'recall', 'klaerung', 'labor', 'jahr'];
    public static function kopf(): string {
        $teile = static fn(string $endung, string $vor, string $nach): string => implode('', array_map(static fn(string $t): string => is_file(dirname(__DIR__) . "/public/assets/$t.$endung") ? $vor . self::datei("$t.$endung") . $nach : '', self::TEILE));
        return '<link rel="stylesheet" href="' . self::datei('kalender.css') . '">' . $teile('css', '<link rel="stylesheet" href="', '">') . '<script src="' . self::datei('vorab.js') . '"></script>' . $teile('js', '<script src="', '" defer></script>') . '<script src="' . self::datei('kalender.js') . '" defer></script>';
    }

    public static function kopfzeile(string $route): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Kalender</p><h1>' . (self::SEITEN[$route][0] ?? self::WEITERE[$route][0]) . '</h1></div><nav class="start-tools" aria-label="Kalender">';
        if (!empty(self::$r['kalender'])) {
            $o .= '<p class="zeitwahl" role="group" aria-label="Zeitraum">';
            foreach (self::ZEITRAUM as $p) $o .= '<a href="' . self::a($p . (self::$tag !== '' && $p !== $route ? '?tag=' . self::$tag : '')) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . self::SEITEN[$p][0] . '</a>';
            $o .= '</p>';
        }
        foreach (array_diff_key(self::SEITEN, array_flip(self::ZEITRAUM)) as $p => [$t, $s, $recht]) if (!empty(self::$r[$recht]) && ($p !== '/warteliste' || $p === $route || WartelisteAnsicht::zeigen())) $o .= '<a class="button ' . ($p === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . self::a($p) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . self::ico($s) . $t . ($p === '/warteliste' ? WartelisteAnsicht::zahl() : '') . '</a>';
        if (!empty(self::$r['kalender'])) $o .= '<a class="ib haupt" href="' . self::a('/vergeben') . '" title="Termin vergeben" aria-label="Termin vergeben"' . ($route === '/vergeben' ? ' aria-current="page"' : '') . '>' . self::ico('plus') . '</a>';
        return $o . '</nav></header>';
    }

    /** Oben auf jeder Seite: Der Versand von selbst steht, weil die Daten aus einer Sicherung kommen (Sicherungshalt) */
    public static function sicherungshalt(\PraxisherzModul $k, string $route): string {
        if (!($was = Sicherungshalt::was())) return '';
        return '<div class="kal-hinweis" id="sicherungshalt" role="note">' . self::ico('anhalten') . '<div><strong>' . self::h(Sicherungshalt::satz($was)) . ' angehalten.</strong> ' . self::h(Sicherungshalt::TEXT) . ' Bitte die nächsten Tage kurz durchsehen. Was bis zur Bestätigung fällig war, wird nicht nachgeholt.</div>'
            . ($k->istAdmin() ? self::form('sicherung-geprueft', $route === '/einstellungen' ? ['zurueck' => 'einstellungen'] : [], '<button class="small">Geprüft, weiter</button>', 'inline') : '<small>Das bestätigt ein Admin.</small>') . '</div>';
    }

    /** @param array<string,string|int> $felder */
    protected static function form(string $aktion, array $felder, string $inhalt, string $klasse = '', string $attr = ''): string {
        $o = '<form method="post" action="' . self::a('/aktion') . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . $attr . '><input type="hidden" name="praxisherz-csrf" value="' . self::h(self::$csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $n => $w) $o .= '<input type="hidden" name="' . $n . '" value="' . self::h((string)$w) . '">';
        return $o . $inhalt . '</form>';
    }

    /** Was von der Meldung bleibt, wenn „Termin vergeben.“ schon neben „Rückgängig“ steht: nur, was noch zu wissen ist. */
    public static function rest(string $ok): string {
        foreach (Rueckgaengig::texte() as $t) if (str_starts_with($ok, $t . '.')) return trim(substr($ok, strlen($t) + 1));
        return $ok;
    }

    /** Knopf „Rückgängig“ der Basis, solange er etwas bewirkt. $seite = '' (Tag) | woche | einstellungen | telefonliste */
    public static function rueck(\PraxisherzModul $k, string $tag, string $seite = ''): string {
        $z = Rueckgaengig::offen($k, $k->benutzer());
        return $z ? \PraxisherzModul::rueckLeiste($z['rest'], self::u('/aktion'), ['aktion' => 'rueckgaengig', 'id' => (string)$z['id'], 'zurueck' => $tag, 'seite' => $seite, 'praxisherz-csrf' => self::$csrf], $z['text']) : '';
    }

    /** Gehört der gewählte Termin zu einem Anliegen des Telefons, führt ein Klick dorthin zurück. */
    public static function zumAnliegen(\PraxisherzModul $k, int $termin): string {
        $ziel = $termin ? Anliegen::telefon($k, Anliegen::zumTermin($termin)) : '';
        return $ziel === '' ? '' : '<p class="kal-anliegen"><a class="button secondary mit-icon" href="' . self::h($ziel) . '">' . self::ico('zurueck') . 'Zurück zum Anliegen</a></p>';
    }

    /** Chip zum Antippen (Häkchen oder Auswahl); die Farbe folgt dem Feld ohne Skript. */
    protected static function chip(string $typ, string $name, string $wert, string $text, bool $an = false, string $attr = ''): string {
        return '<label class="vg-chip kal-chip"><input type="' . $typ . '" name="' . $name . '" value="' . self::h($wert) . '"' . ($an ? ' checked' : '') . $attr . '>' . $text . '</label>';
    }

    /** Warum steht diese freie Zeit nicht online? Ein graues Wort, beim Antippen der ganze Satz (Online::warum). */
    protected static function warum(?array $w): string {
        if (!$w) return '';
        $ziel = $w['ziel'] !== '' && !empty(self::$r['einstellen']) ? ' <a href="' . self::a('/einstellungen' . $w['ziel']) . '">Einstellung ansehen</a>' : '';
        return '<details class="kal-warum"><summary title="' . self::h($w['satz']) . '">' . self::h($w['wort']) . '</summary><p>' . self::h($w['satz']) . $ziel . '</p></details>';
    }

    /** Kleine Marken: wer fehlt, wer da ist, wen wir vertreten (Mitanzeige). @param list<array{art:string, text:string}> $marken */
    protected static function tagesmarken(array $marken): string {
        return $marken ? '<ul class="kal-marken" aria-label="An diesem Tag">' . implode('', array_map(static fn(array $m): string => '<li' . ($m['art'] === 'knapp' ? ' class="knapp"' : '') . '><i class="m-' . $m['art'] . '"></i>' . self::h($m['text']) . '</li>', $marken)) . '</ul>' : '';
    }

    /** Schalter an oder aus mit einem Klick, daneben, was er tut. $dazu = fertiges HTML darunter */
    protected static function schalter(string $was, bool $an, string $titel, string $text, string $dazu = ''): string {
        return '<div class="kal-schalter" id="' . $was . '"><div><h3>' . $titel . '</h3><p>' . $text . '</p></div>' . self::form('schalter', ['was' => $was, 'an' => $an ? 0 : 1], '<button class="schalter' . ($an ? ' an' : '') . '" title="' . ($an ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . $titel . ($an ? ' ausschalten' : ' einschalten') . '"></button>', 'kal-schaltform') . $dazu . '</div>';
    }

    /** Vorschau einer Nachricht: Für den Code im Link steht ein einziges „…“ statt einer langen Punktreihe */
    protected static function vorschau(string $text): string { return self::h((string)preg_replace('/…{2,}/u', '…', $text)); }
    /** So lautet die SMS, mit Zahl der Zeichen */
    protected static function wortlaut(string $text, int $zeichen): string { return '<blockquote class="kal-wortlaut">' . self::vorschau($text) . '<small class="muted">' . self::laenge($zeichen) . '</small></blockquote>'; }
    protected static function laenge(int $zeichen): string { return ($zeichen > Nachricht::EINE ? 'Das sind zwei SMS' : 'Passt in eine SMS') . ' (' . $zeichen . ' Zeichen).'; }

    protected static function geb(string $datum): string { return $datum !== '' ? 'geb. ' . Zeit::datum($datum) . substr($datum, 0, 4) : ''; }

    // ---- Namen ausblenden -------------------------------------------------------------------------------------------
    // Alles, was einen Patienten verrät, trägt data-kal-p und verschwindet ganz (kalender.css); steht es in title oder aria-label, nennt data-kal-kurz den Ersatz (kalender.js).

    /** Name in einer Liste; ausgeblendet stehen dort Punkte */
    protected static function name(string $name, string $tag = 'strong'): string { return '<' . $tag . ' data-kal-p>' . self::h($name) . '</' . $tag . '><' . $tag . ' class="kal-statt" aria-hidden="true">•••••</' . $tag . '>'; }

    /** Auge in der Karte von Tag und Woche. $platz = Zeile an der Stelle des Patientenkopfs, nur solange ausgeblendet ist: sagt, warum dort niemand steht */
    protected static function auge(bool $platz = false): string {
        return $platz ? '<section class="kal-verdeckt" aria-label="Namen ausgeblendet">' . self::ico('person') . '<p><strong>Namen ausgeblendet</strong><small>Hier steht sonst der Patient.</small></p><button type="button" class="secondary mit-icon" data-kal-namen>' . self::ico('ansehen') . 'Namen einblenden</button></section>'
            : '<button type="button" class="ib kal-auge" data-kal-namen aria-pressed="false" title="Namen ausblenden, zum Beispiel am Tresen" aria-label="Namen ausblenden">' . self::ico('ansehen') . '</button>';
    }

    /** Am Telefon gebucht und noch niemandem zugeordnet: Name und Beschwerden stehen nur auf der Aufnahme. */
    protected static function nurAufBand(array $t): bool { return $t['menue'] && $t['patient']['nachname'] === Angaben::OHNE_NAMEN; }

    /** Am Telefon gebucht: zum Anliegen mit der Aufnahme; wer das Telefon nicht öffnen darf, liest, wo der Name steht. */
    protected static function aufnahme(\PraxisherzModul $k, array $t, string $klasse): string {
        $ziel = Anliegen::telefon($k, Anliegen::zumTermin($t['id']));
        return $ziel !== '' ? '<a class="' . $klasse . '" href="' . self::h($ziel) . '">Aufnahme anhören</a>' : '<small class="muted">Name steht im Telefon unter Anliegen</small>';
    }

    /** Deutsche Handynummer lesbar: +491701234567 → 0170 1234567 */
    protected static function nr(string $n): string { return preg_match('/^\+49(1\d\d)(\d+)$/D', $n, $m) ? '0' . $m[1] . ' ' . $m[2] : (string)preg_replace('/^\+49(?=\d)/', '0', $n); }

    /** Kästen über einem Senden-Knopf: Nummer gehört auch jemand anderem, oder beim Patienten steht eine andere. Mit den Marken, die Nachricht::senden verlangt. $feld: form="…" */
    protected static function nummerHinweis(array $sms, string $feld = ''): string {
        return \PraxisherzPatienten::fremdHinweis($sms['fremd'], $sms['eintrag'], \kal_modul(), $feld) . ($sms['anders'] === '' ? '' : '<div class="ph-fremd kal-anders" role="note">' . self::ico('warnung')
            . '<p><strong>Andere Nummer als hinterlegt:</strong> ' . self::h(self::nr($sms['handy'])) . ' statt ' . self::h(self::nr($sms['anders'])) . '. Bitte nachfragen, welche stimmt.</p><input type="hidden" name="anders" value="' . $sms['marke'] . '"' . $feld . '></div>');
    }

    /** Rückfrage am Senden-Knopf, '' = keine */
    protected static function nummerFrage(array $sms): string { return \PraxisherzPatienten::fremdFrage($sms['fremd']) ?: ($sms['anders'] !== '' ? 'An die andere Nummer senden?' : ''); }

    /** Anlass in einer Zeile (Liste und Text), '' = nicht angegeben; online Getipptes steht in Anführungszeichen */
    protected static function anlass(array $t): string { return implode(', ', array_filter([...array_column($t['anliegen'], 'name'), $t['quelle'] === 'homepage' && $t['anlass'] !== '' ? '„' . $t['anlass'] . '“' : $t['anlass']], static fn(string $x): bool => $x !== '')); }

    /** Gibt es irgendeine Terminart mit Zeiten? */
    protected static function mitZeiten(): bool {
        foreach (Terminarten::liste() as $a) if (Zeitplan::hatZeiten((string)$a['kennung'])) return true;
        return false;
    }

    protected static function ohneZeiten(): string {
        return '<div class="kal-leer">' . (empty(self::$r['einstellen']) ? \PraxisherzModul::leer('kalender', 'Es sind noch keine Terminzeiten eingetragen. Das macht, wer die Einstellungen des Kalenders ändern darf.')
            : \PraxisherzModul::leer('kalender', 'Noch keine Terminzeiten. Tragen Sie ein, an welchen Tagen und zu welchen Uhrzeiten Sie Termine vergeben. Danach stehen hier die freien Zeiten.', '<a class="button primary mit-icon" href="' . self::a('/einstellungen#zeiten') . '">' . self::ico('uhr') . 'Terminzeiten eintragen</a>')) . '</div>';
    }
}
