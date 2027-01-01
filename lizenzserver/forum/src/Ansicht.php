<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

/** Seiten des Forums: links Suche, Filter und Themen, rechts das Gespräch; am Handy nacheinander (allein über forum.css). Alles geht ohne Skript. */
final class Ansicht {
    private const HERZ = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 20.3 4.6 13a4.9 4.9 0 0 1 7-6.9l.4.4.4-.4a4.9 4.9 0 0 1 7 6.9z"/></svg>';

    /** @param ?array $wer Konto aus Zugang::person() */
    public function __construct(private Themen $themen, private Konten $konten, private Texte $texte, private Zugang $zugang, private Boten $boten, private Daten $d, private ?array $wer, private string $basis, private array $einst,
        private string $meldung, private string $fehler, private ?Rueckfrage $frage) {}

    /** Steht der abgeschickte Text schon wieder in seinem Feld? */
    private bool $textDa = false;

    private static function h(mixed $s): string { return Text::h((string)$s); }

    /** Eingabe nach einem Fehler oder einer Rückfrage wieder zeigen */
    private static function alt(string $k, string $vorgabe = ''): string { return is_string($_POST[$k] ?? null) ? $_POST[$k] : $vorgabe; }

    private function adr(array $p): string { return self::h($this->basis . '/' . ($p ? '?' . http_build_query($p) : '')); }

    /** Adresse mit dem Zustand der Liste */
    private function u(array $p = []): string {
        foreach (['b', 'f', 'q', 'seite'] as $k) if (!array_key_exists($k, $p) && Eingang::get($k) !== '') $p[$k] = Eingang::get($k);
        return $this->adr(array_filter($p, static fn(mixed $x): bool => $x !== null && $x !== ''));
    }

    /** @param array<string,int|string> $versteckt */
    private function form(string $aktion, string $inhalt, array $versteckt = [], array $ziel = [], string $klasse = '', string $anker = ''): string {
        $v = '';
        foreach ($versteckt as $k => $w) $v .= '<input type="hidden" name="' . $k . '" value="' . self::h($w) . '">';
        return '<form method="post"' . (str_contains($inhalt, 'type="file"') ? ' enctype="multipart/form-data"' : '') . ' action="' . $this->u($ziel) . ($anker !== '' ? '#' . $anker . '" id="' . $anker : '') . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '><input type="hidden" name="csrf" value="' . $this->zugang->marke() . '"><input type="hidden" name="aktion" value="' . $aktion . '">' . $v . $inhalt . '</form>';
    }

    // ---- Zeit und Personen

    private static function zeit(int $t): string {
        $tag = date('Y-m-d', $t);
        $text = match (true) {
            $tag === date('Y-m-d') => date('H:i', $t),
            $tag === date('Y-m-d', strtotime('yesterday')) => 'gestern ' . date('H:i', $t),
            date('Y', $t) === date('Y') => date('d.m. H:i', $t),
            default => date('d.m.Y', $t),
        };
        return '<time datetime="' . date('c', $t) . '" title="' . date('d.m.Y H:i', $t) . '">' . $text . '</time>';
    }

    /** @return array{string,string} Name und Praxis, schon maskiert */
    private static function person(string $name, string $stand, mixed $herausgeber, ?string $praxis): array {
        if ($herausgeber) return ['Praxisherz', 'Herausgeber'];
        return $stand === 'weg' ? ['ehemaliges Mitglied', ''] : [self::h($name), self::h((string)$praxis)];
    }

    private static function bild(int $konto, string $name, string $stand): string {
        preg_match_all('/(?:^|[\s-])([\p{L}\d])/u', $name, $m);
        $an = $stand === 'weg' ? '–' : mb_strtoupper(($m[1][0] ?? '?') . (count($m[1]) > 1 ? end($m[1]) : ''));
        return '<span class="bild p' . ($stand === 'weg' ? 10 : ($konto - 1) % 20 + 1) . '" aria-hidden="true">' . self::h($an) . '</span>';
    }

    // ---- Rahmen

    private static function kopf(string $basis, string $klasse): string {
        $v = static fn(string $f): string => self::h($basis . '/?d=' . $f . '&v=' . substr((string)hash_file('sha256', dirname(__DIR__) . '/assets/' . $f), 0, 12));
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="format-detection" content="telephone=no">'
            . '<title>Praxisherz Forum</title><link rel="stylesheet" href="' . $v('forum.css') . '"><script src="' . $v('forum.js') . '" defer></script></head><body class="' . $klasse . '">';
    }

    /** Seite ohne Daten (geschlossen, Störung) */
    public static function schlicht(string $basis, string $titel, string $text): string {
        header('Content-Type: text/html; charset=utf-8');
        return self::kopf($basis, 'schmal') . '<header class="kopf"><span class="marke">' . self::HERZ . '</span><div><h1>Praxisherz Forum</h1></div></header><main class="karte"><h2>' . self::h($titel) . '</h2><p>' . self::h($text) . '</p></main></body></html>';
    }

    private function rahmen(string $inhalt, string $klasse, string $sprung = ''): string {
        $w = $this->wer;
        $nav = '';
        if ($w && !str_contains($klasse, 'schmal')) {
            $s = Eingang::get('s');
            $l = fn(string $seite, string $text): string => '<a href="' . $this->u(['s' => $seite]) . '"' . ($s === $seite ? ' aria-current="page"' : '') . '>' . $text . '</a>';
            $n = $w['herausgeber'] ? $this->themen->offeneMeldungen() : 0;
            $nav = '<nav aria-label="Forum">' . ($w['herausgeber'] ? $l('meldungen', 'Meldungen' . ($n ? ' <span class="zahl">' . $n . '</span>' : '')) : '') . ($w['leitung'] ? $l('team', 'Unsere Praxis') : '')
                . $l('konto', 'Mein Konto') . '<a class="knopf" href="' . $this->u(['s' => 'neu']) . '">+ Neues Thema</a></nav>';
        }
        $imp = (string)($this->einst['impressum'] ?? '');
        return self::kopf($this->basis, $klasse) . ($sprung !== '' ? '<a class="sprung" href="#' . $sprung . '">' . ($sprung === 'gespraech' ? 'Zum Gespräch' : 'Zu den Themen') . '</a>' : '')
            . '<header class="kopf"><a class="marke" href="' . $this->adr([]) . '" aria-label="Alle Themen">' . self::HERZ . '</a><div><h1>Praxisherz Forum</h1><p>nur für freigeschaltete Praxen</p></div>' . $nav . '</header>'
            . '<p class="achtung">Bitte keine Patientendaten schreiben oder hochladen, auch nicht abgekürzt.</p>'
            . ($this->frage ? '<p class="fehler" role="alert">Noch nicht gesendet. <a href="#pruefen">Bitte prüfen Sie Ihren Beitrag.</a></p>' : '')
            . ($this->fehler !== '' ? '<p class="fehler" role="alert">' . self::h($this->fehler) . '</p>' : '') . $this->rettung() . ($this->meldung !== '' ? '<p class="ok" role="status">' . self::h($this->meldung) . '</p>' : '')
            . $inhalt . '<footer>' . ($w && !$w['herausgeber'] ? '<a href="' . $this->u(['s' => 'regeln']) . '">Regeln</a>' : '') . '<a href="' . $this->u(['s' => 'datenschutz']) . '">Datenschutz</a><a href="' . $this->u(['s' => 'kontakt']) . '">Kontakt</a>'
            . ($imp !== '' ? '<a href="' . self::h($imp) . '" rel="noreferrer">Impressum</a>' : '') . '</footer></body></html>';
    }

    /** Der Text aus dieser Anfrage, wenn sein Feld nicht mehr da ist (abgemeldet, neue Regeln, Thema geschlossen). Er steht nur auf dieser Seite und ist nirgends gespeichert. */
    private function rettung(): string {
        $text = trim(self::alt('text'));
        // Nur aus einem Formular des Forums, nicht von einer fremden Seite
        if ($this->fehler === '' || $this->textDa || $text === '' || !in_array(self::alt('aktion'), Eingang::SCHREIBEN, true) || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') return '';
        $titel = trim(self::alt('titel'));
        return '<section class="karte rettung"><label>Ihr Text (noch nicht gesendet), bitte kopieren<textarea rows="8" readonly>' . "\n" . self::h(($titel !== '' ? $titel . "\n\n" : '') . $text) . '</textarea></label>' . (Dateien::anfrage()[0] ? '<p class="leise">Ihre Dateien wählen Sie danach bitte noch einmal aus.</p>' : '') . '</section>';
    }

    // ---- Ohne Anmeldung

    public function offen(string $s): string {
        if ($s === 'ab') {
            $k = Eingang::get('k');
            $wer = $this->boten->abpruefen($k);
            if ($k === '') $i = '<h2>E-Mails abbestellen</h2><p>' . ($this->meldung !== '' ? 'Einschalten können Sie sie jederzeit wieder im Forum.' : 'Bitte öffnen Sie den Link aus der E-Mail.') . '</p>';
            elseif (!$wer) $i = '<h2>E-Mails abbestellen</h2><p>Dieser Link gilt nicht. Bitte kopieren Sie ihn vollständig aus der E-Mail.</p>';
            else $i = '<h2>E-Mails abbestellen</h2><p>' . ($wer[1] ? 'Möchten Sie zu diesem Thema keine E-Mails mehr bekommen?' : 'Möchten Sie keine Neuigkeiten mehr per E-Mail bekommen?') . '</p>' . $this->form('ab', '<button>Abbestellen</button>', ['k' => $k], ['s' => 'ab']);
        } else {
            $i = '<h2>' . self::h(Texte::NAMEN[$s]) . '</h2>' . Text::html($this->texte->text($s));
        }
        return $this->rahmen('<main class="karte text">' . $i . '<p><a href="' . $this->adr([]) . '">' . ($this->wer ? 'Zum Forum' : 'Zur Anmeldung') . '</a></p></main>', 'schmal');
    }

    /** Zwei verschiedene Codes: Mit dem Freischaltcode bekommt die Praxis einmal Zugang (in Praxisherz), mit dem Anmeldecode meldet sich eine Person hier an. */
    private const ZUGANG = '<ol class="schritte"><li>In Praxisherz unter Einrichtung → Verbindungen → „Freischaltung und Forum“ eine Freischaltung anfragen. Das geht nur dort, nicht auf dieser Seite.</li>'
        . '<li>Wir prüfen die Anfrage. Danach bekommen Sie per E-Mail einen Freischaltcode. Tragen Sie ihn in Praxisherz ein.</li><li>Dann hier mit derselben E-Mail-Adresse anmelden.</li></ol>'
        . '<p class="leise">Ist Ihre Praxis schon dabei? Dann kann Sie die Person einladen, die bei Ihnen das Forum leitet.</p>';

    /** Dieselbe Seite für jede Adresse: Nichts verrät, ob es ein Thema gibt. */
    public function anmeldung(string $s): string {
        $t = (int)Eingang::get('t');
        $mit = $t > 0 ? ['t' => $t] : [];
        $bleibt = '<label class="haken"><input type="checkbox" name="bleibt" value="1"' . (self::alt('bleibt') === '1' ? ' checked' : '') . '><span>Auf diesem Gerät angemeldet bleiben<small>Nur an Ihrem eigenen Gerät. Gilt 90 Tage.</small></span></label>';
        $lauf = in_array($s, ['code', 'waehlen'], true) ? $this->zugang->laufend() : null;
        if ($s === 'waehlen' && ($wahl = $this->zugang->auswahl())) {
            $i = '';
            foreach ($wahl as $nr => $w) $i .= '<li><b>' . self::h($w['praxis']) . '</b>' . ($w['einladung'] ? '<span class="tag grau">Einladung</span>' : '') . '<span class="reihe">'
                . $this->form('waehlen', '<button' . ($w['einladung'] ? ' class="hell"' : '') . '>' . ($w['einladung'] ? 'Annehmen' : 'Öffnen') . '<span class="versteckt">: ' . self::h($w['praxis']) . '</span></button>', ['praxis' => $nr] + (Eingang::get('bleibt') === '1' ? ['bleibt' => 1] : []), ['s' => 'waehlen'] + $mit)
                . ($w['einladung'] ? $this->form('ablehnen', '<button class="hell">Ablehnen<span class="versteckt">: ' . self::h($w['praxis']) . '</span></button>', ['praxis' => $nr], ['s' => 'waehlen'] + $mit) : '') . '</span></li>';
            $i = '<h2>Welche Praxis?</h2><ul class="zeilen">' . $i . '</ul>';
        } elseif ($lauf && !$lauf['ok']) {
            $i = '<h2>Anmeldecode eintragen</h2><p>Hat die Adresse <strong>' . self::h($lauf['mail']) . '</strong> schon Zugang, bekommt sie jetzt eine E-Mail vom Praxisherz Forum mit acht Ziffern. Der Code gilt 10 Minuten.</p><p><strong>Ohne Zugang kommt keine E-Mail.</strong> Aus Datenschutzgründen sagt diese Seite nicht, ob eine Adresse Zugang hat.</p>'
                . $this->form('anmelden', '<label>Acht Ziffern aus der E-Mail<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required autofocus class="code"></label>' . $bleibt . ($this->zugang->verknuepfen() ? '<label class="haken"><input type="checkbox" name="verknuepfen" value="1"><span>Forum aus Praxisherz künftig ohne Code öffnen<small>Nur ankreuzen, wenn Sie eben selbst in Praxisherz auf „Forum öffnen“ geklickt haben und nur Sie diesen Benutzer dort verwenden.</small></span></label>' : '') . '<button>Anmelden</button>', [], ['s' => 'code'] + $mit, 'stapel')
                . '<details><summary>Kein Code angekommen?</summary><p>Bitte sehen Sie auch im Spam-Ordner nach. Es gehen nur wenige Codes je Stunde heraus; warten Sie sonst eine Stunde.</p>' . self::ZUGANG . '</details>'
                . $this->form('zurueck', '<button class="hell">Andere Adresse oder neuer Code</button>', [], $mit);
        } else {
            $i = '<h2>Anmelden</h2>' . ($this->zugang->verknuepfen() ? '<p><strong>Sie kommen aus Praxisherz.</strong> Melden Sie sich dieses eine Mal mit Ihrer E-Mail-Adresse und dem Code an. Beim Code können Sie wählen, ob es aus Praxisherz künftig ohne Code geht.</p>' : '') . '<p>Für Praxen, die schon freigeschaltet sind. Tragen Sie die E-Mail-Adresse ein, mit der Ihre Praxis freigeschaltet wurde oder mit der Sie eingeladen sind. Dorthin schicken wir einen Anmeldecode. Ein Passwort brauchen Sie nicht.</p>'
                . $this->form('code', '<label>E-Mail-Adresse<input type="email" name="email" autocomplete="email" maxlength="200" required value="' . self::h(self::alt('email')) . '"></label><button>Anmeldecode schicken</button>', [], $mit, 'stapel')
                . '<h3>Noch keinen Zugang?</h3>' . self::ZUGANG;
        }
        return $this->rahmen('<main class="karte">' . $i . '</main>', 'schmal');
    }

    public function bestaetigen(): string {
        $neu = $this->wer['regeln'] > 0;
        $t = (int)Eingang::get('t');
        return $this->rahmen('<main class="karte text"><h2>' . ($neu ? 'Die Regeln haben sich geändert' : 'Willkommen') . '</h2>' . ($neu ? '<p>Bitte lesen und bestätigen Sie sie noch einmal.</p>' : Text::html($this->texte->text('begruessung')))
            . '<h3>Forumsregeln</h3><div class="kasten" tabindex="0" role="region" aria-label="Forumsregeln">' . Text::html($this->texte->text('regeln')) . '</div><h3>Datenschutzhinweis</h3><div class="kasten" tabindex="0" role="region" aria-label="Datenschutzhinweis">' . Text::html($this->texte->text('datenschutz')) . '</div>'
            . $this->form('bestaetigen', '<label>Anzeigename<input name="name" maxlength="40" required autocomplete="off" value="' . self::h(self::alt('name', $this->wer['name'])) . '"><small>So sehen Sie die anderen Praxen. Ihr Praxisname („' . self::h($this->wer['praxisname']) . '“) steht immer daneben.</small></label>'
                . '<label class="haken"><input type="checkbox" name="regeln" value="1" required><span>Ich halte mich an die Forumsregeln.</span></label>'
                . '<label class="haken"><input type="checkbox" name="datenschutz" value="1" required><span>Ich habe den Datenschutzhinweis gelesen.</span></label><button>Weiter zum Forum</button>', [], $t > 0 ? ['t' => $t] : [], 'stapel')
            . '<div class="reihe">' . $this->form('abmelden', '<button class="hell">Abmelden</button>') . '</div>' . $this->kontoWeg() . '</main>', 'schmal');
    }

    // ---- Mit Anmeldung

    public function mitglied(string $s, bool $ohneSuche = false): string {
        $t = (int)Eingang::get('t');
        $inhalt = match (true) {
            $s === 'neu' => $this->neu(),
            $s === 'beitrag' => $this->beitragAendern((int)Eingang::get('id')),
            $s === 'melden' => $this->melden((int)Eingang::get('id')),
            $s === 'regeln' => '<h2>Forumsregeln</h2>' . Text::html($this->texte->text('regeln')),
            $s === 'konto' => $this->konto(),
            $s === 'team' && $this->wer['leitung'] => $this->team(),
            $s === 'meldungen' && $this->wer['herausgeber'] => $this->meldungen(),
            $t > 0 => $this->thema($t),
            default => null,
        };
        // Erst das Gespräch, dann die Liste: Was gerade geöffnet wurde, gilt links schon als gelesen
        $rechts = $inhalt ?? '<div class="leer">' . Text::html($this->texte->text('begruessung')) . '<p>Wählen Sie links ein Thema oder schreiben Sie ein neues.</p></div>';
        $links = $this->liste($ohneSuche ? '' : Eingang::get('q'), $t);
        return $this->rahmen('<div class="zwei"><aside class="karte liste" id="liste" aria-label="Themen">' . $links . '</aside><main class="karte" id="gespraech" tabindex="-1">'
            . ($inhalt !== null ? '<p class="zurueck"><a href="' . $this->u() . '">← Themen</a></p>' : '') . $rechts . '</main></div>', $inhalt !== null ? 'eins' : 'alle', $inhalt !== null ? 'gespraech' : 'liste');
    }

    private function liste(string $q, int $t): string {
        $b = Eingang::get('b');
        $f = Eingang::get('f');
        $seite = max(1, min(1000, (int)Eingang::get('seite')));
        $aus = '<form method="get" action="' . $this->adr([]) . '" role="search"><label class="versteckt" for="suche">Themen suchen</label><input type="search" id="suche" name="q" placeholder="Suchen" maxlength="100" value="' . self::h($q) . '">'
            . (isset(Themen::BEREICHE[$b]) ? '<input type="hidden" name="b" value="' . $b . '">' : '') . (isset(Themen::FILTER[$f]) ? '<input type="hidden" name="f" value="' . $f . '">' : '') . '<button class="versteckt">Suchen</button></form>';
        $chip = fn(string $text, array $p, bool $an): string => '<a href="' . $this->u($p + ['t' => null, 'seite' => null]) . '"' . ($an ? ' aria-current="true"' : '') . '>' . $text . '</a>';
        $aus .= '<nav class="chips" aria-label="Bereiche">' . $chip('Alle', ['b' => null], !isset(Themen::BEREICHE[$b]));
        foreach (Themen::BEREICHE as $k => [$voll, $kurz]) $aus .= $chip($kurz, ['b' => $k], $b === $k);
        $aus .= '</nav><nav class="chips zweite" aria-label="Filter">';
        foreach (Themen::FILTER as $k => $text) $aus .= $chip($text, ['f' => $f === $k ? null : $k], $f === $k);
        $aus .= '</nav>';
        [$themen, $mehr] = $this->themen->liste($this->wer, $b, $f, $q, $seite);
        if (!$themen) $aus .= '<p class="leise">' . ($q !== '' || $f !== '' || $seite > 1 ? 'Nichts gefunden. <a href="' . $this->u(['q' => null, 'f' => null, 'b' => null, 'seite' => null]) . '">Alle Themen zeigen</a>' : 'Hier gibt es noch kein Thema.') . '</p>';
        $aus .= '<ul class="themen">';
        $neue = false;
        foreach ($themen as $x) {
            [$name, $praxis] = self::person($x['kname'], $x['kstand'], $x['khg'], $x['praxis']);
            $neue = $neue || $x['neu'];
            $n = $x['bereich'] === 'wuensche' ? (int)$x['stimmen'] : (int)$x['antworten'];
            $wort = $x['bereich'] === 'wuensche' ? ($n === 1 ? 'Stimme' : 'Stimmen') : ($n === 1 ? 'Antwort' : 'Antworten');
            $aus .= '<li><a href="' . $this->u(['t' => $x['id']]) . '"' . ($x['id'] === $t ? ' aria-current="page"' : '') . ($x['neu'] ? ' class="neu"' : '') . '><span class="was"><span class="titel">' . ($x['neu'] ? '<span class="punkt"></span><span class="versteckt">Ungelesen: </span>' : '')
                . self::h($x['titel']) . '</span> ' . $this->marken($x) . '<small>' . ($praxis !== '' ? $praxis : $name) . ' · ' . self::zeit((int)$x['letzte_zeit']) . '</small></span><span class="wieviel"><b>' . $n . '</b>' . $wort . '</span></a></li>';
        }
        $aus .= '</ul>';
        if ($seite > 1 || $mehr) $aus .= '<nav class="blaettern" aria-label="Weitere Themen">' . ($seite > 1 ? '<a href="' . $this->u(['seite' => $seite > 2 ? $seite - 1 : null]) . '">← vorige</a>' : '<span></span>') . ($mehr ? '<a href="' . $this->u(['seite' => $seite + 1]) . '">nächste →</a>' : '') . '</nav>';
        return $aus . ($neue ? $this->form('gelesen', '<button class="hell klein">Alles als gelesen markieren</button>') : '');
    }

    private function marken(array $t): string {
        $aus = $t['oben'] ? '<span class="tag grau">angeheftet</span> ' : '';
        if ($t['datei'] ?? 0) $aus .= '<span class="tag grau">mit Datei</span> ';
        if ($t['loesung']) $aus .= '<span class="tag gruen">gelöst</span> ';
        elseif (in_array($t['bereich'], Themen::FRAGEN, true) && !$t['zu'] && $t['such'] !== '') $aus .= '<span class="tag gelb">offen</span> ';
        return $aus . ($t['zu'] ? '<span class="tag grau">geschlossen</span> ' : '');
    }

    /** Hinweis mit Rückfrage; die Knöpfe gehören in dasselbe Formular */
    private function senden(string $knopf): string {
        if (!$this->frage) return ($this->fehler !== '' ? '<p class="fehler">' . self::h($this->fehler) . '</p>' : '') . '<div class="reihe"><button>' . $knopf . '</button></div>';
        $saetze = [...($this->frage->funde ? ['Ihr Text sieht nach ' . Text::reihe($this->frage->funde) . ' aus.'] : []), ...$this->frage->dateien];
        return '<div class="frage" id="pruefen"><p><strong>Stehen hier Patientendaten?</strong> ' . self::h(implode(' ', $saetze))
            . ' Bitte prüfen Sie das. Es ist noch nichts gesendet.</p><div class="reihe"><button>Geändert, noch einmal prüfen</button><button name="geprueft" value="' . $this->frage->wert . '" class="hell">Es sind keine Patientendaten, senden</button></div>'
            . '<p class="leise">Diese Prüfung findet nicht alles. Bitte lesen Sie selbst noch einmal nach.</p></div>';
    }

    private function textfeld(string $titel, string $wert, string $platz = '', int $max = Themen::TEXT_MAX, bool $pflicht = true): string {
        $this->textDa = true;
        return '<label>' . $titel . '<textarea name="text" rows="5" maxlength="' . $max . '" placeholder="' . $platz . '"' . ($pflicht ? ' required' : '') . '>' . "\n" . self::h($wert) . '</textarea></label>';
    }

    /** Dateien wählen; nach einem Fehler oder einer Rückfrage stehen die schon gewählten darüber, denn ein Dateifeld lässt sich nicht wieder füllen. @param list<array> $da schon am Beitrag */
    private function dateifeld(string $aktion, array $da = []): string {
        $erlaubt = Dateien::erlaubt($this->einst);
        $aus = '';
        $weg = is_array($_POST['weg'] ?? null) ? $_POST['weg'] : [];
        foreach ($da as $x) $aus .= '<label class="haken"><input type="checkbox" name="weg[]" value="' . $x['id'] . '"' . (in_array((string)$x['id'], $weg, true) ? ' checked' : '') . '><span>„' . self::h($x['name']) . '“ löschen</span></label>';
        if ($erlaubt === 'aus') return $aus;
        // Nur aus einem Formular des Forums, nicht von einer fremden Seite
        if (self::alt('aktion') === $aktion && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') === 'same-origin') {
            $da = Dateien::anfrage()[0];
            if (!Dateien::tragbar($da)) { $aus .= '<p class="fehler">Bitte wählen Sie die Dateien noch einmal aus.</p>'; $da = []; }
            foreach ($da as $i => $x) $aus .= '<label class="haken"><input type="checkbox" name="mitan[' . $i . ']" value="1" checked><span>„' . self::h($x['name']) . '“ mitsenden</span></label><input type="hidden" name="mitname[' . $i . ']" value="' . self::h($x['name']) . '"><input type="hidden" name="mitinhalt[' . $i . ']" value="' . base64_encode($x['inhalt']) . '">';
        }
        $alle = $erlaubt === 'alle';
        return $aus . '<label>' . ($alle ? 'Dateien anhängen' : 'Vorlagen anhängen') . ' <span class="leise">(freiwillig)</span><input type="file" name="dateien[]" multiple accept=".' . implode(',.', Dateien::endungen($erlaubt)) . '" data-je="' . Dateien::MAX . '" data-zusammen="' . Dateien::ZUSAMMEN . '" data-zahl="' . Dateien::JE_BEITRAG . '">'
            . '<small>' . ($alle ? 'Vorlagen aus Praxisherz (JSON), Bilder (PNG, JPG) oder PDF' : 'Vorlagen aus Praxisherz (JSON), zum Beispiel Fragebögen') . '. Höchstens ' . Dateien::JE_BEITRAG . ' Dateien mit je 2 MB. Alle angemeldeten Praxen können sie herunterladen.</small></label>'
            . '<p class="fehler" data-dateifehler role="alert" hidden></p>'
            . ($alle ? '<label class="haken" data-ungesehen><input type="checkbox" name="ungesehen" value="1"' . (self::alt('ungesehen') === '1' ? ' checked' : '') . '><span>In meinen Bildern und PDF stehen keine Patientendaten.<small>Nur nötig, wenn Sie Bilder oder PDF anhängen. Das Forum kann nicht hineinsehen.</small></span></label>' : '');
    }

    /** @param list<array> $l */
    private function dateiliste(array $l): string {
        $aus = '';
        foreach ($l as $x) $aus .= '<li><a href="' . $this->adr(['datei' => $x['id']]) . '"' . (Dateien::istBild($x) ? ' target="_blank" rel="noopener"' : '') . '>' . self::h($x['name']) . '</a> <small>' . self::h(Dateien::anzeige($x)) . '</small></li>';
        return $aus !== '' ? '<ul class="dateien" aria-label="Dateien">' . $aus . '</ul>' : '';
    }

    private function thema(int $id): string {
        $t = $this->themen->thema($id);
        if (!$t) { http_response_code(404); return '<h2>Dieses Thema gibt es nicht mehr.</h2>'; }
        $w = $this->wer;
        $ich = (int)$w['id'];
        $bis = $this->themen->gelesenBis($id, $w);
        $seiten = intdiv(max(0, $t['zahl'] - 1), Themen::BEITRAEGE) + 1;
        $p = (int)Eingang::get('p') ?: $this->themen->neueSeite($id, $w);
        $p = max(1, min($seiten, $p));
        $aus = '<h2>' . self::h($t['titel']) . ' ' . $this->marken($t) . '</h2><p class="leise">' . Themen::BEREICHE[$t['bereich']][0] . '</p><div class="reihe">';
        if ($t['bereich'] === 'wuensche') {
            [$n, $dabei, $praxis] = $this->themen->stimmen($id, $w);
            if (!$w['herausgeber']) $aus .= $dabei || $praxis < Themen::STIMMEN ? $this->form('stimme', '<button class="hell"' . ($dabei ? ' aria-pressed="true"' : '') . '>' . ($dabei ? '✓ ' : '') . 'Brauchen wir auch</button>', ['id' => $id, 'an' => $dabei ? 0 : 1], ['t' => $id])
                : '<span class="leise">Ihre Praxis hat schon ' . Themen::STIMMEN . ' Stimmen.</span>';
            $aus .= '<span class="leise">' . $n . ($n === 1 ? ' Stimme' : ' Stimmen') . (!$w['herausgeber'] && $praxis ? ', ' . $praxis . ' von höchstens ' . Themen::STIMMEN . ' aus Ihrer Praxis' : '') . '</span>';
        }
        $folgt = $this->themen->folgt($id, $ich);
        if (!$w['herausgeber']) $aus .= $this->form('folgen', '<button class="hell"' . ($folgt ? ' aria-pressed="true"' : '') . '>' . ($folgt ? '✓ E-Mail bei neuen Antworten' : 'E-Mail bei neuen Antworten') . '</button>', ['id' => $id, 'an' => $folgt ? 0 : 1], ['t' => $id]);
        $aus .= '</div>' . ($w['herausgeber'] ? $this->modThema($t) : '');
        $blaettern = '';
        if ($seiten > 1) {
            for ($i = 1; $i <= $seiten; $i++) $blaettern .= '<a href="' . $this->u(['t' => $id, 'p' => $i]) . '"' . ($i === $p ? ' aria-current="page"' : '') . '>' . $i . '</a>';
            $blaettern = '<nav class="chips" aria-label="Seiten">' . $blaettern . '</nav>';
        }
        // Beim Öffnen gilt das Gezeigte gleich als gelesen: die Wege vorher merken
        $neu = $this->themen->ersterNeue($id, $w);
        $weg = fn(int $b, string $text): string => '<a href="' . $this->u(['t' => $id, 'p' => $this->themen->seiteVon($id, $b)]) . '#b' . $b . '">' . $text . '</a>';
        $wege = ($neu && $neu !== (int)$t['erster'] ? $weg($neu, 'Zum ersten neuen Beitrag') : '') . ($t['loesung'] && $t['zahl'] > 2 ? $weg((int)$t['loesung'], 'Zur Lösung') : '');
        $aus .= ($wege !== '' ? '<p class="wege">' . $wege . '</p>' : '') . $blaettern;
        $letzter = 0;
        $strich = false;
        $alle = $this->themen->beitraege($id, $p);
        $dateien = (new Dateien($this->d))->zu(array_map('intval', array_column($alle, 'id')));
        foreach ($alle as $b) {
            if (!$strich && $b['id'] > $bis && $b['konto'] !== $ich && $b['id'] !== $t['erster']) { $aus .= '<p class="abneu"><span>Neu</span></p>'; $strich = true; }
            $aus .= $this->beitrag($b, $t, $dateien[(int)$b['id']] ?? []);
            $letzter = (int)$b['id'];
        }
        if ($letzter > $bis) $this->themen->gelesen($id, $letzter, $ich);
        $aus .= $blaettern;
        if ($t['zu'] && !$w['herausgeber']) return $aus . '<p class="leise">Dieses Thema ist geschlossen.</p>';
        if (!Themen::darfSchreiben($w, $t['bereich'])) return $aus . '<p class="leise">Neuigkeiten schreibt nur der Herausgeber. Fragen dazu gern unter „Hilfe“.</p>';
        return $aus . $this->form('antwort', $this->textfeld('Antworten', self::alt('text'), 'Antwort schreiben') . $this->dateifeld('antwort')
            . (!$folgt && !$w['herausgeber'] ? '<label class="haken"><input type="checkbox" name="folgen" value="1"' . (self::alt('folgen') === '1' ? ' checked' : '') . '><span>Bei neuen Antworten E-Mail an mich</span></label>' : '')
            . $this->senden('Senden'), ['id' => $id], ['t' => $id, 'p' => $p], 'stapel antwort', 'antwort');
    }

    /** @param list<array> $dateien */
    private function beitrag(array $b, array $t, array $dateien): string {
        $w = $this->wer;
        [$name, $praxis] = self::person($b['name'], $b['kstand'], $b['herausgeber'], $b['praxis']);
        $loesung = $t['loesung'] === $b['id'];
        $kopf = '<p class="von"><b>' . $name . '</b> ' . ($b['herausgeber'] ? '<span class="tag gruen">Herausgeber</span> ' : '') . '<span>' . ($praxis !== '' && !$b['herausgeber'] ? $praxis . ' · ' : '') . self::zeit((int)$b['zeit']) . ($b['geaendert'] && $b['weg'] === '' ? ' · geändert' : '') . '</span>' . ($loesung ? ' <span class="tag gruen">Lösung</span>' : '') . '</p>';
        $aus = '<article class="beitrag" id="b' . $b['id'] . '">' . self::bild((int)$b['konto'], $b['herausgeber'] ? 'Praxisherz' : $b['name'], $b['kstand']) . '<div>' . $kopf;
        if ($b['weg'] !== '') {
            $aus .= '<p class="weg">' . ($b['weg'] === 'selbst' ? 'Gelöscht.' : 'Vom Herausgeber entfernt: ' . self::h($b['vermerk'])) . '</p>';
            return $aus . '</div></article>';
        }
        $m = '';
        $eigen = $b['konto'] === $w['id'];
        if ($eigen && (!$t['zu'] || $w['herausgeber'])) $m .= '<a class="knopf hell" href="' . $this->u(['s' => 'beitrag', 'id' => $b['id']]) . '">Bearbeiten oder löschen</a>';
        if (($t['konto'] === $w['id'] || $w['herausgeber']) && in_array($t['bereich'], Themen::FRAGEN, true) && $b['id'] !== $t['erster'])
            $m .= $this->form('loesung', '<button class="hell">' . ($loesung ? 'Doch nicht die Lösung' : 'Das war die Lösung') . '</button>', ['id' => $b['id']], ['t' => $t['id']]);
        if (!$eigen && !$w['herausgeber']) $m .= '<a class="knopf hell" href="' . $this->u(['s' => 'melden', 'id' => $b['id']]) . '">Melden</a>';
        if ($w['herausgeber'] && !$eigen) $m .= $this->modBeitrag($b, $t);
        return $aus . Text::html($b['text']) . $this->dateiliste($dateien) . ($m !== '' ? '<details class="mehr"><summary>Mehr<span class="versteckt"> zum Beitrag von ' . $name . '</span></summary><div class="reihe">' . $m . '</div></details>' : '') . '</div></article>';
    }

    private function neu(): string {
        $b = self::alt('bereich', isset(Themen::BEREICHE[Eingang::get('b')]) ? Eingang::get('b') : '');
        $wahl = '<option value="">Bitte wählen</option>';
        foreach (Themen::BEREICHE as $k => [$voll]) if (Themen::darfSchreiben($this->wer, $k)) $wahl .= '<option value="' . $k . '"' . ($b === $k ? ' selected' : '') . '>' . $voll . '</option>';
        $titel = self::alt('titel');
        $da = trim($titel) !== '' ? $this->themen->aehnlich($titel, self::alt('text')) : [];
        $treffer = '';
        foreach ($da as $x) $treffer .= '<li><a href="' . $this->adr(['t' => $x['nr']]) . '" target="_blank" rel="noopener">' . self::h($x['titel']) . '</a>' . ($x['geloest'] ? ' <span class="tag gruen">gelöst</span>' : '') . ' <small>' . $x['antworten'] . ($x['antworten'] === 1 ? ' Antwort' : ' Antworten') . '</small></li>';
        $i = '<label>Bereich<select name="bereich" required>' . $wahl . '</select></label>'
            . '<label>Titel<input name="titel" maxlength="' . Themen::TITEL_MAX . '" required value="' . self::h($titel) . '" data-aehnlich></label>'
            . '<div class="aehnlich" aria-live="polite" data-treffer' . ($da ? '' : ' hidden') . '><h3>Gibt es das schon?</h3><ul>' . $treffer . '</ul></div>'
            . (self::alt('suchen') !== '' && !$da ? '<p class="leise" role="status">Kein passendes Thema gefunden.</p>' : '')
            . '<button name="suchen" value="1" class="hell klein" formnovalidate data-ohne-skript>Passende Themen suchen</button>'
            . $this->textfeld('Text', self::alt('text'), 'Was möchten Sie wissen oder mitteilen?') . $this->dateifeld('thema')
            . (!$this->wer['herausgeber'] ? '<label class="haken"><input type="checkbox" name="folgen" value="1"' . (self::alt('folgen') === '1' ? ' checked' : '') . '><span>Bei neuen Antworten E-Mail an mich</span></label>' : '');
        return '<h2>Neues Thema</h2>' . $this->form('thema', $i . $this->senden('Thema senden'), [], ['s' => 'neu'], 'stapel', 'thema')
            . '<p class="leise">Absätze, Listen (Zeilen mit „- “ oder „1. “) und Internetadressen werden erkannt.</p>';
    }

    private function beitragAendern(int $id): string {
        $b = $this->themen->beitrag($id);
        if (!$b || $b['konto'] !== $this->wer['id'] || $b['weg'] !== '' || ($b['zu'] && !$this->wer['herausgeber'])) return '<h2>Diesen Beitrag können Sie nicht ändern.</h2>';
        $erster = $b['id'] === $b['erster'];
        return '<h2>Beitrag bearbeiten</h2>' . $this->form('aendern', ($erster ? '<label>Titel<input name="titel" maxlength="' . Themen::TITEL_MAX . '" required value="' . self::h(self::alt('titel', $b['titel'])) . '"></label>' : '')
                . $this->textfeld('Text', self::alt('text', $b['text'])) . $this->dateifeld('aendern', (new Dateien($this->d))->zu([$id])[$id] ?? []) . $this->senden('Speichern'), ['id' => $id, 'stand' => self::alt('stand', (string)$b['geaendert'])], ['s' => 'beitrag', 'id' => $id], 'stapel', 'aendern')
            . '<details class="mehr"><summary>Löschen</summary><p>' . ($erster ? 'Gibt es schon Antworten, bleiben sie unter „Gelöschtes Thema“ stehen.' : 'Text und Dateien werden wirklich gelöscht.') . '</p>'
            . $this->form('loeschen', '<button class="rot">Ja, löschen</button>', ['id' => $id], ['s' => 'beitrag', 'id' => $id]) . '</details><p><a href="' . $this->u(['t' => $b['thema']]) . '#b' . $id . '">Zurück zum Thema</a></p>';
    }

    private function melden(int $id): string {
        $b = $this->themen->beitrag($id);
        if (!$b || $b['weg'] !== '') return '<h2>Diesen Beitrag gibt es nicht mehr.</h2>';
        $i = '<fieldset><legend>Was ist das Problem?</legend>';
        foreach (Themen::GRUENDE as $k => $g) $i .= '<label class="haken"><input type="radio" name="grund" value="' . $k . '" required' . (self::alt('grund') === $k ? ' checked' : '') . '><span>' . $g . '</span></label>';
        return '<h2>Beitrag melden</h2><blockquote>' . self::h(mb_strimwidth(Text::zeile($b['text']), 0, 200, '…')) . '</blockquote><p>Ihre Meldung sieht nur der Herausgeber. Sie bekommen eine Antwort per E-Mail.</p>'
            . $this->form('melden', $i . '</fieldset>' . $this->textfeld('Möchten Sie etwas dazu sagen? (freiwillig, ohne Patientendaten)', self::alt('text'), '', 1000, false) . $this->senden('Melden'), ['id' => $id], ['s' => 'melden', 'id' => $id], 'stapel', 'melden')
            . '<p><a href="' . $this->u(['t' => $b['thema']]) . '">Zurück zum Thema</a></p>';
    }

    private function kontoWeg(): string {
        return '<details class="mehr"><summary>Konto löschen</summary><p>Das lässt sich nicht zurücknehmen.' . (!empty($this->wer['leitung']) ? ' Solange Ihre Praxis freigeschaltet ist, können Sie sich mit derselben Adresse wieder anmelden. Sie beginnen dann neu.' : '') . '</p>'
            . $this->form('konto-weg', '<fieldset><legend>Was soll mit Ihren Beiträgen geschehen?</legend><label class="haken"><input type="radio" name="beitraege" value="behalten" required><span>Behalten, ohne Namen und Praxis („ehemaliges Mitglied“)</span></label>'
                . '<label class="haken"><input type="radio" name="beitraege" value="entfernen" required><span>Alle Texte und Dateien entfernen</span></label></fieldset><button class="rot">Konto löschen</button>', [], ['s' => 'konto'], 'stapel') . '</details>';
    }

    private function konto(): string {
        $w = $this->wer;
        if ($w['herausgeber']) return '<h2>Herausgeber</h2><p>Sie sind über die Verwaltung angemeldet. Texte, Personen, Export und Sicherung finden Sie dort unter „Forum“.</p>' . $this->form('abmelden', '<button class="hell">Abmelden</button>');
        $folgt = '';
        foreach ($this->themen->gefolgt((int)$w['id']) as $t) $folgt .= '<li><a href="' . $this->u(['t' => $t['id']]) . '">' . self::h($t['titel']) . '</a> ' . $this->form('folgen', '<button class="hell klein">Abbestellen</button>', ['id' => $t['id'], 'an' => 0], ['s' => 'konto']) . '</li>';
        return '<h2>Mein Konto</h2><p>' . self::h($w['email']) . '<br><span class="leise">' . self::h($w['praxisname']) . '. Neue E-Mail-Adresse? Bitten Sie die Leitung Ihrer Praxis, die neue einzuladen.</span></p>'
            . $this->form('name', '<label>Anzeigename<input name="name" maxlength="40" required value="' . self::h(self::alt('name', $w['name'])) . '"></label><button class="hell">Speichern</button>', [], ['s' => 'konto'], 'stapel')
            . '<h3>E-Mails</h3>' . $this->form('news', '<button class="hell"' . ($w['news_mail'] ? ' aria-pressed="true"' : '') . '>' . ($w['news_mail'] ? '✓ Neuigkeiten per E-Mail' : 'Neuigkeiten per E-Mail') . '</button>', ['an' => $w['news_mail'] ? 0 : 1], ['s' => 'konto'])
            . ($folgt !== '' ? '<p>Bei neuen Antworten zu diesen Themen bekommen Sie eine E-Mail:</p><ul class="zeilen">' . $folgt . '</ul>' : '<p class="leise">Sie folgen keinem Thema.</p>')
            . ($w['nutzer'] !== '' ? '<h3>Praxisherz</h3><p>„Forum öffnen“ in Praxisherz öffnet dieses Konto ohne Code, für einen Benutzer dort.</p>' . $this->form('loesen', '<button class="hell">Verknüpfung aufheben</button>', [], ['s' => 'konto']) : '')
            . '<h3>Anmeldung und Daten</h3><div class="reihe">' . $this->form('abmelden', '<button class="hell">Abmelden</button>') . $this->form('ueberall-abmelden', '<button class="hell">Auf allen Geräten abmelden</button>')
            . $this->form('daten', '<button class="hell">Meine Daten herunterladen</button>', [], ['s' => 'konto']) . '</div>' . $this->kontoWeg();
    }

    private function team(): string {
        $aus = '';
        $namen = ['eingeladen' => 'eingeladen', 'aktiv' => '', 'gesperrt' => 'gesperrt'];
        $frueher = '';
        foreach ($this->konten->derPraxis((int)$this->wer['praxis']) as $k) {
            if ($k['war_leitung'] && $k['id'] !== $this->wer['id'] && $k['stand'] !== 'gesperrt') $frueher .= '<div class="frage"><p><strong>Bisherige Leitung hat noch Zugang:</strong> ' . self::h(($k['name'] !== '' ? $k['name'] . ', ' : '') . $k['email']) . '</p><div class="reihe">'
                . $this->form('behalten', '<button class="hell">Behalten, ohne Leitung</button>', ['id' => $k['id']], ['s' => 'team']) . '</div><p class="leise">Entfernen: unten in der Liste.</p></div>';
            $ich = $k['id'] === $this->wer['id'];
            $aus .= '<li><span><b>' . self::h($k['name'] !== '' ? $k['name'] : $k['email']) . '</b>' . ($k['name'] !== '' ? '<br><small>' . self::h($k['email']) . '</small>' : '') . '</span>' . ($ich ? '<span class="tag gruen">Leitung</span>' : ($namen[$k['stand']] !== '' ? '<span class="tag grau">' . $namen[$k['stand']] . '</span>' : ''))
                . ($k['stand'] === 'eingeladen' ? $this->form('nochmal', '<button class="hell klein">Einladung noch einmal schicken</button>', ['id' => $k['id']], ['s' => 'team']) : '')
                . (!$ich && $k['stand'] !== 'gesperrt' ? '<details class="mehr"><summary>Entfernen</summary>' . $this->form('entfernen', '<p>Der Zugang endet sofort. Beiträge bleiben ohne Namen stehen. Die Person bekommt eine E-Mail.</p><button class="rot">Ja, entfernen</button>', ['id' => $k['id']], ['s' => 'team']) . '</details>' : '') . '</li>';
        }
        return '<h2>Unsere Praxis</h2><p>' . self::h($this->wer['praxisname']) . '</p>' . $frueher . '<ul class="zeilen">' . $aus . '</ul><h3>Mitarbeitende einladen</h3>'
            . $this->form('einladen', '<label>E-Mail-Adresse<input type="email" name="email" maxlength="200" required autocomplete="off" value="' . self::h(self::alt('email')) . '"><small>Bitte eine eigene Adresse je Person. Den Code zur Anmeldung bekommt, wer das Postfach öffnet.</small></label><button>Einladen</button>', [], ['s' => 'team'], 'stapel')
            . '<p class="leise">Höchstens ' . Konten::JE_PRAXIS . ' Personen. Die Leitung hat, wer mit der E-Mail-Adresse aus der Freischaltung angemeldet ist.</p>';
    }

    // ---- Herausgeber

    private function modThema(array $t): string {
        $wahl = '';
        foreach (Themen::BEREICHE as $k => [$voll]) $wahl .= '<option value="' . $k . '"' . ($k === $t['bereich'] ? ' selected' : '') . '>' . $voll . '</option>';
        $v = ['id' => $t['id']];
        $z = ['t' => $t['id']];
        return '<details class="mehr"><summary>Thema moderieren</summary><div class="reihe">' . $this->form('mod-thema', '<button class="hell">' . ($t['zu'] ? 'Wieder öffnen' : 'Schließen') . '</button>', $v + ['was' => 'zu'], $z)
            . $this->form('mod-thema', '<button class="hell">' . ($t['oben'] ? 'Nicht mehr anheften' : 'Anheften') . '</button>', $v + ['was' => 'oben'], $z)
            . $this->form('mod-thema', '<select name="bereich" aria-label="Bereich">' . $wahl . '</select><button class="hell">Verschieben</button>', $v + ['was' => 'bereich'], $z, 'reihe') . '</div></details>';
    }

    private function modBeitrag(array $b, array $t): string {
        $z = ['t' => $t['id']];
        $grund = '<label>Grund<input name="grund" maxlength="' . Themen::GRUND_MAX . '" required></label>';
        return $this->form('mod-loeschen', '<h4>Beitrag entfernen</h4>' . $grund . '<button class="rot">Entfernen</button><small>Der Grund steht dann am Beitrag. Den Text heben wir 30 Tage für Sie auf, Dateien löschen wir sofort.</small>', ['id' => $b['id']], $z, 'stapel')
            . $this->form('mod-loeschen', '<button class="rot">Wegen Patientendaten entfernen</button><small>Sofort und endgültig.</small>', ['id' => $b['id'], 'patient' => 1], $z, 'stapel')
            . ($b['kstand'] === 'aktiv' ? $this->form('mod-sperren', '<h4>Person sperren</h4>' . $grund . '<button class="rot">Sperren</button><small>Aufheben: Verwaltung → Forum.</small>', ['id' => $b['konto']], $z, 'stapel') : '');
    }

    private function meldungen(): string {
        $aus = '<h2>Meldungen</h2>';
        $alle = $this->themen->meldungen();
        if (!$alle) return $aus . '<p class="leise">Keine offenen Meldungen.</p>';
        foreach ($alle as $m) {
            [$name, $praxis] = self::person($m['name'], $m['kstand'], 0, $m['praxis']);
            $aus .= '<section class="meldung"><h3>' . Themen::GRUENDE[$m['grund']] . ' <small>Nr. ' . $m['id'] . '</small></h3><p class="leise">' . $name . ($praxis !== '' ? ', ' . $praxis : '') . ' · ' . self::zeit((int)$m['zeit']) . '</p>' . ($m['text'] !== '' ? Text::html($m['text']) : '')
                . ($m['thema'] && $m['weg'] === '' ? '<blockquote>' . self::h(mb_strimwidth(Text::zeile((string)$m['beitragstext']), 0, 300, '…')) . '</blockquote><p><a href="' . $this->adr(['t' => $m['thema'], 'p' => $this->themen->seiteVon((int)$m['thema'], (int)$m['beitrag'])]) . '#b' . $m['beitrag'] . '">Beitrag ansehen: ' . self::h($m['titel']) . '</a></p>' : '<p class="leise">Der Beitrag ist schon entfernt.</p>')
                . $this->form('mod-meldung', '<label>Ergebnis<input name="ergebnis" maxlength="' . Themen::GRUND_MAX . '" required placeholder="zum Beispiel: Wir haben den Beitrag entfernt."></label><button>Erledigt</button><small>Geht per E-Mail an die Person, die gemeldet hat.</small>', ['id' => $m['id']], ['s' => 'meldungen'], 'stapel') . '</section>';
        }
        return $aus;
    }
}
