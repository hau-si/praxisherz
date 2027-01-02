<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/** HTML der Seiten des Moduls Telefon (Rahmen, Karten, Ausklappzeilen und Knöpfe kommen aus core.css). */
class Ansicht {
    public static function kopf(string $base): string {
        // Beide Dateien mit Prüfsumme in der Adresse: Der Browser hält sie eine Stunde vor und zeigte nach einem Update sonst neue
        // Seiten mit dem alten Skript (Knöpfe ohne Wirkung).
        $v = static fn(string $datei): string => substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $datei), 0, 8);
        return '<link rel="stylesheet" href="' . tf_h($base) . '/assets/style.css?v=' . $v('style.css') . '">'
            . '<script src="' . tf_h($base) . '/assets/app.js?v=' . $v('app.js') . '" defer></script>';
    }

    /** Link „Sprachmenü“ im Seitenkopf zeigen (Recht vorhanden und Sprachmenü eingeschaltet). */
    public static bool $sprachmenue = false;
    /** Anzahl offener Vorgänge für den Knopf im Seitenkopf (null = Knopf nicht zeigen). */
    public static ?int $vorgaenge = null;
    /** Knopf „Rufgruppen“ im Seitenkopf zeigen (Recht vorhanden und Rufgruppen eingeschaltet). */
    public static bool $rufgruppen = false;
    /** Knopf „Anrufe“ im Seitenkopf zeigen (Recht vorhanden). */
    public static bool $anrufe = false;
    /** Die Startseite zeigt Anliegen mit der Live-Spalte (Entwurf B, 11.12.2026); dann gibt es keinen eigenen Knopf „Anrufe“. */
    public static bool $startseite = false;
    /** Recht „patienten“: Suchfeld oben auf jeder Seite (Telefonverzeichnis aus T2med, Akte öffnen). */
    public static bool $patienten = false;
    /** Recht „statistik“: Reiter „Statistik“ oben. */
    public static bool $statistik = false;
    /** CSRF-Marke des Moduls (für „Akte öffnen“ über die Basis und Wählen aus der Suche). */
    public static string $csrf = '';
    public static bool $waehlen = false;
    /** Verbindung „t2med“ der Basis vorhanden? (Einstellungen) */
    public static array $t2med = ['eingerichtet' => false];

    protected static function tag(string $art, string $text): string { return '<span class="tag ' . $art . '">' . tf_h($text) . '</span>'; }

    /** Recht „nebenstellen“: Knopf „Einstellungen“ im Seitenkopf. */
    public static bool $einstellungen = false;
    /** Recht „vorgaenge“: „SMS“ sowie „Rückfragen“ und „Akteneintrag“ unter Einstellungen. */
    public static bool $anliegen = false;

    /** Knöpfe im Seitenkopf (Entwurf A, 29.11.2026): Tägliches vorn, alles zum Einrichten hinter „Einstellungen“. */
    public const SEITEN = ['/' => 'Anliegen', '/anrufe' => 'Anrufe', '/statistik' => 'Statistik', '/sms' => 'SMS', '/einstellungen' => 'Einstellungen'];
    /** Unterseiten hinter „Einstellungen“ (Reiter unter dem Seitenkopf). */
    public const EINRICHTUNG = ['/einstellungen' => 'Einstellungen', '/anlage' => 'Zustand der Anlage', '/rufgruppen' => 'Warteschlange', '/sprachmenue' => 'Ansagen und Sprachmenü',
        '/rueckfragen' => 'Rückfragen'];
    /**
     * Einstellungen nach Thema (Weg A, 23.12.2026): links eine Leiste mit Symbol und kurzem Zustand, rechts genau ein Bereich; mehrere Teile eines Themas sind Reiter.
     * Je Thema: Kennung, Titel, Symbol, Reiter. Je Reiter: Seite, Bereich (?b=…, leer = Seite ohne Angabe), Titel, nur für Admins.
     */
    public const BEREICHE = [
        ['uebersicht', 'Übersicht', 'checkliste', [['/einstellungen', 'uebersicht', 'Was fehlt', true], ['/anlage', '', 'Zustand der Anlage', false], ['/einstellungen', 'ausfall', 'Ausfall melden', true]]],
        ['telefone', 'Telefone', 'telefon', [['/einstellungen', 'telefone', 'Geräte', false], ['/einstellungen', 'alle', 'Tasten und Töne', true], ['/einstellungen', 'pc', 'Am PC', true],
            ['/einstellungen', 'einrichtung', 'Automatisch einrichten', true], ['/einstellungen', 'firmware', 'Firmware', true]]],
        ['warteschlange', 'Warteschlange', 'team', [['/rufgruppen', '', 'Wer klingelt', false], ['/rufgruppen', 'reihenfolge', 'Reihenfolge', true], ['/sprachmenue', 'ws-musik', 'Musik', false], ['/einstellungen', 'kanaele', 'Grenzen', true]]],
        ['sprachmenue', 'Ansagen und Sprachmenü', 'ansage', [['/sprachmenue', '', 'Ablauf', false], ['/sprachmenue', 'zeiten', 'Zeiten und Ansagen', false], ['/sprachmenue', 'ws-ansagen', 'Ansagen der Warteschlange', false],
            ['/einstellungen', 'sprachmenue', 'Stimme', true], ['/einstellungen', 'aufnahme', 'Aufnahme', true], ['/einstellungen', 'live', 'Gespräch mit der KI', true]]],
        ['rueckruf', 'Rückrufe', 'anruf', [['/einstellungen', 'rueckruf', 'Rückrufliste', true], ['/einstellungen', 'ws-rueckruf', 'Rückruf anbieten', true]]],
        ['anliegen', 'Anliegen', 'eingang', [['/einstellungen', 'ki', 'KI-Hilfe', true], ['/einstellungen', 'verlauf', 'Kurzer Verlauf', true], ['/rueckfragen', '', 'Rückfragen', false]]],
        ['akte', 'In die Akte', 'herz', [['/rueckfragen', 'akte', 'Akteneintrag', false], ['/einstellungen', 'anrufakte', 'Akte des Anrufers am PC', true]]],
        ['leitungen', 'Leitungen', 'link', [['/einstellungen', 'leitungen', 'Leitungen', true], ['/einstellungen', 'rufnummern', 'Anrufe von außen', true], ['/einstellungen', 'ausgehend', 'Anrufe nach außen', true],
            ['/einstellungen', 'fax', 'Fax-Leitung', true], ['/einstellungen', 'netz', 'Netz', true], ['/einstellungen', 'verzeichnis', 'Verzeichnis', true]]],
    ];
    /** Frühere Adressen (?b=…), die heute anders heißen; „telefone“ mit ?t=alle|firmware|einrichtung ebenso (bereichVon). */
    private const FRUEHER = ['tasten' => 'alle'];

    /** Bereich aus der Adresse, frühere Schreibweisen eingeschlossen. */
    public static function bereichVon(string $b, string $t = ''): string {
        if (in_array($b, ['', 'telefone'], true) && in_array($t, ['alle', 'firmware', 'einrichtung'], true)) return $t;
        return self::FRUEHER[$b] ?? $b;
    }

    /** Seiten mit der Live-Leiste (Anrufe::leiste); alle anderen zeigen vom Zustand der Anlage nur Marken und warten nicht auf eine frische Auskunft (Anlage::statusGleich). */
    public const MIT_LEISTE = ['/', '/vorgaenge', '/anrufe'];

    /** Bereich, in dem das Ergebnis einer Aktion steht (wenn die Adresse keinen nennt). */
    public const BEREICH_ZUR_AKTION = ['leitung-speichern' => 'leitungen', 'leitung-loeschen' => 'leitungen', 'leitung-verbinden' => 'leitungen', 'zwecke-speichern' => 'rufnummern', 'kanaele-speichern' => 'kanaele', 'ws-abmelden' => 'kanaele', 'rueckruf-anbieten' => 'ws-rueckruf', 'rueckrufliste' => 'rueckruf', 'kurzverlauf' => 'verlauf', 'pc-favoriten' => 'pc', 'netz-speichern' => 'netz',
        'sprachmenue-speichern' => 'sprachmenue', 'piper-einrichten' => 'sprachmenue', 'piper-entfernen' => 'sprachmenue', 'kokoro-einrichten' => 'sprachmenue', 'kokoro-entfernen' => 'sprachmenue',
        'ansagen-erzeugen' => 'sprachmenue', 'whisper-einrichten' => 'aufnahme', 'whisper-entfernen' => 'aufnahme', 'ohne-whisper' => 'aufnahme', 'nebenstellen-anlegen' => 'telefone', 'nebenstelle-speichern' => 'telefone',
        'nebenstelle-mac' => 'telefone', 'pc-selbst-weg' => 'telefone', 'annehmen-probe' => 'telefone', 'annehmen-aus' => 'telefone', 'nebenstelle-geraet' => 'telefone', 'telefone-alle' => 'alle', 'firmware-quelle' => 'firmware', 'nebenstelle-loeschen' => 'telefone', 'passwort-neu' => 'telefone', 'zugang-zeigen' => 'telefone', 'telefon-neu' => 'telefone', 'prov-erlauben' => 'telefone', 'prov-schliessen' => 'einrichtung', 'firmware-link' => 'firmware', 'firmware-pruefen' => 'firmware', 'prov-speichern' => 'einrichtung', 'firmware-loeschen' => 'firmware', 'tasten-speichern' => 'alle', 'nebenstelle-tasten' => 'telefone',
        'prov-schluessel-neu' => 'einrichtung', 'verzeichnis-speichern' => 'verzeichnis', 'anrufakte-speichern' => 'anrufakte', 'ausfall-speichern' => 'ausfall', 'ausfall-probe' => 'ausfall', 'wartemusik' => 'wartemusik', 'ki-speichern' => 'ki', 'live-speichern' => 'live',
        'einfach-speichern' => 'e-ablauf', 'akut-speichern' => 'e-akut', 'klingeln-speichern' => 'reihenfolge', 'rufgruppen-speichern' => 'reihenfolge'];
    /** Gewählter Bereich (?b=…), Einstellungen der Anlage und Zustand für die Punkte der Leiste, Admin. */
    public static string $bereich = '';
    public static ?array $cfg = null;
    public static ?bool $laeuft = null;
    /** Zustand der Anlage und Störungen für die Leiste und die Übersicht (nur auf den Einstellungsseiten gefüllt). */
    public static array $status = [];
    public static array $stoerungen = [];
    public static bool $admin = false;
    private const TITEL = ['/' => 'Anliegen', '/anlage' => 'Einstellungen', '/anrufe' => 'Anrufe', '/rufgruppen' => 'Einstellungen', '/sprachmenue' => 'Einstellungen', '/rueckfragen' => 'Einstellungen',
        '/statistik' => 'Anrufe', '/einstellungen' => 'Einstellungen', '/vorgaenge' => 'Anliegen', '/sms' => 'SMS an Patienten'];
    /** Recht „status“ (oder Einstellungen/Admin): Reiter „Zustand der Anlage“. */
    public static bool $anlage = false;

    /** Gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3): gleiche Bedeutung = gleiches Symbol in allen Modulen. */
    protected static function sym(string $name): string { tf_modul(); return \PraxisherzModul::symbol($name); }

    /** Hilfe-Knopf „?“ der Basis (PraxisherzModul::hilfe, core_api 3): lange Erklärung erst auf Klick. */
    protected static function hilfe(string $text): string { tf_modul(); return \PraxisherzModul::hilfe($text); }

    /** Symbole der Unterseiten und Knöpfe: eigener Name → Name in der gemeinsamen Tabelle. */
    public static function symbol(string $route): string {
        return self::sym(['/' => 'eingang', '/anrufe' => 'telefon', 'liste' => 'liste', '/anlage' => 'bildschirm', 'dreh' => 'aktualisieren', 'haken' => 'haken', 'spam' => 'warnung', 'person' => 'person', 'arzt' => 'arzt', 'zurueck' => 'rueckgaengig', 'flagge' => 'flagge',
            'oeffnen' => 'verlauf', '/rufgruppen' => 'team', '/sms' => 'sms', '/sprachmenue' => 'notiz', '/statistik' => 'statistik', '/einstellungen' => 'einstellungen'][$route] ?? '');
    }

    /** Runder Löschknopf (docs/MODUL-GESTALTUNG.md, Knöpfe A): fragt beim ersten Klick an der Stelle nach (core.js, data-loeschen). */
    protected static function loeschKnopf(string $titel, string $frage = 'Wirklich löschen?'): string {
        return '<button class="ib rot" type="submit" title="' . tf_h($titel) . '" aria-label="' . tf_h($titel) . '" data-loeschen="' . tf_h($frage) . '">' . self::sym('loeschen') . '</button>';
    }

    /** Darf der Benutzer die Unterseite sehen (Knopf im Seitenkopf bzw. Reiter unter „Einstellungen“)? */
    protected static function sichtbar(string $route): bool {
        return match ($route) {
            '/' => true, '/sms' => self::$anliegen, '/anrufe' => self::$anrufe, '/rufgruppen' => self::$rufgruppen, '/anlage' => self::$anlage,
            '/sprachmenue' => self::$sprachmenue, '/statistik' => self::$statistik,
            '/einstellungen' => self::$einstellungen, '/rueckfragen' => self::$anliegen, default => false,
        };
    }

    /** Ziel des Knopfs „Einstellungen“: die erste Unterseite, die der Benutzer sehen darf (null = Knopf nicht zeigen). */
    protected static function einrichtungZiel(): ?string {
        foreach (array_keys(self::EINRICHTUNG) as $r) if (self::sichtbar($r)) return $r;
        return null;
    }

    /** Seitenkopf wie in Kasse, Signatur und Fax: auf jeder Seite dieselben Knöpfe mit Symbol, die aktuelle Seite ist hervorgehoben. */
    protected static function kopfzeile(string $route, ?string $ueberschrift = null): string {
        $b = tf_h(tf_basis());
        $gruppe = isset(self::EINRICHTUNG[$route]);
        $links = '';
        foreach (self::SEITEN as $r => $titel) {
            $ziel = match ($r) {
                '/einstellungen' => $gruppe ? $route : self::einrichtungZiel(),
                '/statistik' => self::$anrufe ? null : '/statistik',   // sonst Reiter der Seite „Anrufe“
                default => $r,
            };
            if ($ziel === null || (!self::sichtbar($ziel) && $ziel !== $route)) continue;
            $aktuell = $r === '/einstellungen' ? $gruppe : ($r === $route || ($r === '/' && $route === '/vorgaenge') || ($r === '/anrufe' && $route === '/statistik'));
            if ($r === '/' && !self::$startseite) $titel = 'Zustand';   // ohne Recht auf Anliegen zeigt „/“ den Zustand der Anlage
            $zahl = $r === '/' && self::$vorgaenge ? '<span class="zaehler" title="neue Anliegen">' . self::$vorgaenge . '</span>' : '';
            $links .= '<a class="button ' . ($aktuell ? 'primary' : 'secondary') . ' mit-icon" href="' . $b . $ziel . '"' . ($aktuell ? ' aria-current="page"' : '') . '>'
                . self::symbol($r === '/' && !self::$startseite ? '/anlage' : $r) . tf_h($titel) . $zahl . '</a>';
        }
        return '<header class="seitenkopf"><div><p class="eyebrow">Telefon</p><h1>' . tf_h($ueberschrift ?? self::TITEL[$route] ?? 'Telefon') . '</h1></div>'
            . '<nav class="start-tools" aria-label="Telefon">' . $links . '</nav></header>'
            . '<div id="tf-laden" class="tf-laden" hidden role="status"></div>';
    }

    /** Sichtbare Themen der Einstellungen: [Kennung, Titel, Symbol, sichtbare Reiter]. */
    protected static function bereiche(string $route = ''): array {
        $o = [];
        foreach (self::BEREICHE as [$id, $titel, $symbol, $reiter]) {
            $da = array_values(array_filter($reiter, fn($x) => (!$x[3] || self::$admin) && (self::sichtbar($x[0]) || $x[0] === $route)));
            if (!$da) continue;
            // Ohne Admin bleibt hier nur ein Teil übrig: Dann heißt der Punkt wie dieser Teil
            if (!self::$admin && in_array($id, ['uebersicht', 'anliegen'], true)) $titel = $da[0][2];
            $o[] = [$id, $titel, $symbol, $da];
        }
        return $o;
    }

    /** Farbe eines Reiters aus den Störungen (rot vor gelb, sonst ''). */
    protected static function farbe(string $route, string $b): string {
        $f = array_column(array_filter(self::$stoerungen, fn($s) => $s['bereich'] === ($b !== '' ? $b : $route)), 'farbe');
        if ($route === '/anlage' && self::$laeuft === false) $f[] = 'rot';
        return in_array('rot', $f, true) ? 'rot' : ($f ? 'gelb' : '');
    }

    protected static function pkt(string $farbe): string {
        return $farbe === '' ? '' : '<i class="einst-pkt ' . $farbe . '" title="' . ($farbe === 'rot' ? 'fehlt oder gestört' : 'noch offen') . '"></i>';
    }

    /** Farbe (rot = fehlt oder gestört, gelb = offen, sonst '') und kurzer Zustand eines Themas. Nur aus Einstellungen, nie Inhalte. @return array{0:string,1:string} */
    protected static function zustand(string $id, array $reiter): array {
        $c = self::$cfg ?? [];
        try {
            $f = array_map(fn($x) => self::farbe($x[0], $x[1]), $reiter);
            $st = count(self::$stoerungen);
            if ($id === 'uebersicht' && self::$admin) $f = [...$f, ...array_column(self::$stoerungen, 'farbe')];
            $kz = (array)($c['kienzlefon'] ?? []);
            $text = match ($id) {
                'uebersicht' => self::$admin && $st > 0 ? ($st === 1 ? '1 Hinweis' : $st . ' Hinweise') : (self::$laeuft === false ? 'läuft nicht' : ''),
                'telefone' => (string)count($c['nebenstellen'] ?? []),
                'warteschlange' => ($kz['rufgruppen'] ?? false) ? 'Normal, ROT' : '',
                'sprachmenue' => ($kz['aktiv'] ?? false) ? 'an' : 'aus',
                'leitungen' => (string)count($c['leitungen'] ?? []),
                default => '',
            };
            return [in_array('rot', $f, true) ? 'rot' : (in_array('gelb', $f, true) ? 'gelb' : ''), $text];
        } catch (\Throwable) {
            return ['', ''];
        }
    }

    /**
     * Was nicht stimmt oder noch fehlt, je mit direktem Weg zur Stelle: [farbe rot|gelb, bereich, text, ziel, knopf]; bereich = ?b=… des Reiters bzw. dessen Seite.
     * $c: status, sms, mail (Verbindungen da?), fax (Dokumente da?). Leise bei allem, was nur ausgeschaltet ist.
     */
    public static function stoerungen(array $cfg, array $c): array {
        $o = [];
        $b = '/telefon/einstellungen?b=';
        $dazu = static function (string $farbe, string $bereich, string $text, string $ziel, string $knopf = 'Öffnen') use (&$o): void { $o[] = compact('farbe', 'bereich', 'text', 'ziel', 'knopf'); };
        $st = (array)($c['status'] ?? []);
        $laeuft = (bool)($st['laeuft'] ?? false);
        if (!$laeuft) $dazu('rot', '/anlage', 'Die Telefonanlage läuft nicht.', '/telefon/anlage', 'Ansehen');
        if (!$cfg['leitungen']) $dazu('rot', 'leitungen', 'Es ist noch keine Telefonleitung eingetragen.', $b . 'leitungen&neu=1', 'Leitung eintragen');
        else {
            if ($laeuft) foreach ($cfg['leitungen'] as $l) if (($st['leitungen'][$l['id']] ?? '') !== 'Registered' && ($l['anbieter'] ?? '') !== 'andere') {
                $dazu('rot', 'leitungen', 'Die Leitung „' . ($l['name'] ?: $l['id']) . '“ ist beim Anbieter nicht angemeldet.', $b . 'leitungen&leitung=' . $l['id'], 'Leitung ansehen');
            }
            if (($cfg['telefon']['leitung_ein'] ?? '') === '' && ($cfg['fax']['leitung'] ?? '') === '') $dazu('rot', 'rufnummern', 'Es ist nicht festgelegt, über welche Leitung Anrufe ankommen.', $b . 'rufnummern', 'Leitung wählen');
        }
        if (!$cfg['nebenstellen']) $dazu('rot', 'telefone', 'Es ist noch kein Telefon angelegt.', $b . 'telefone&neu=1', 'Telefon anlegen');
        elseif ($laeuft) {
            $weg = array_values(array_filter($cfg['nebenstellen'], fn($n) => ($st['telefone'][$n['nummer']] ?? '') !== 'Avail'));
            if (count($weg) === 1) $dazu('gelb', 'telefone', 'Telefon ' . trim($weg[0]['nummer'] . ' ' . $weg[0]['name']) . ' ist nicht angemeldet.', $b . 'telefone&tel=' . $weg[0]['nummer'] . '&r=technik', 'Ansehen');
            elseif ($weg) $dazu('gelb', 'telefone', count($weg) . ' Telefone sind nicht angemeldet: ' . implode(', ', array_column(array_slice($weg, 0, 6), 'nummer')) . (count($weg) > 6 ? ' …' : '') . '.', $b . 'telefone', 'Ansehen');
        }
        if (($cfg['netz']['lokal'] ?? '') === '') $dazu('gelb', 'netz', 'Das Netz der Telefone ist noch nicht eingetragen.', $b . 'netz', 'Netz eintragen');
        if ($cfg['kienzlefon']['aktiv'] ?? false) {
            if (!Anlage::ttsBereit()) $dazu('gelb', 'sprachmenue', 'Das Sprachmenü ist an, aber es ist keine Stimme eingerichtet: Geänderte Ansagen werden nicht gesprochen.', $b . 'sprachmenue', 'Stimme einrichten');
            elseif (Anlage::ansagenAnzahl() === 0) $dazu('gelb', 'sprachmenue', 'Das Sprachmenü ist an, aber es sind noch keine Ansagen erzeugt.', $b . 'sprachmenue', 'Ansagen erzeugen');
            if (!Anlage::aufnahmeAn()) $dazu('gelb', 'aufnahme', 'Anliegen werden nicht aufgenommen: Rezept, Termin und Rückruf landen in der Warteschlange.', $b . 'aufnahme', 'Aufnahme einschalten');
            if (($steht = Vorgaenge::umwandlungSteht()) > 0) $dazu('rot', 'aufnahme', 'Umwandlung der Aufnahmen steht ' . Vorgaenge::seitText($steht) . '. Anrufe werden weiter angenommen und stehen bei den Anliegen.', $b . 'aufnahme', 'Ansehen');
        }
        if (($cfg['fax']['leitung'] ?? '') !== '' && !($c['fax'] ?? true)) $dazu('gelb', 'fax', 'Eine Fax-Leitung ist gewählt, aber das Modul Dokumente fehlt. Dort werden Faxe gesendet und empfangen.', '/verwaltung/module#m-dokumente', 'Dokumente installieren');
        if (!($c['sms'] ?? true)) $dazu('gelb', 'sms', 'SMS an Patienten ist noch nicht eingerichtet.', '/verwaltung/verbindungen?v=sms', 'Einrichten');
        if (Verzeichnis::stand()['anzahl'] === 0) $dazu('gelb', 'verzeichnis', 'Das Verzeichnis ist leer: Anrufer erscheinen ohne Namen.', '/verwaltung/patienten?ansicht=einlesen', 'Liste aus T2med einlesen');
        return $o;
    }

    /** Punkt und Reiter zu Seite und Bereich. @return array{0:string,1:string} [Kennung des Punkts, Bereich des Reiters] */
    protected static function punktZu(string $route, string $b): array {
        $leer = null;
        foreach (self::BEREICHE as [$id, , , $reiter]) foreach ($reiter as [$r, $rb]) {
            if ($r !== $route) continue;
            if ($rb === $b) return [$id, $rb];
            if ($rb === '') $leer = [$id, ''];
        }
        return $leer ?? ['', $b];
    }

    /**
     * Beginn des Einstellungs-Gerüsts (gleiche Klassen wie [data-einst] der Basis, aber vom Server gebaut, weil die Bereiche auf mehreren Seiten liegen).
     * Am Handy ist die Leiste für Admins eine Liste zum Antippen (auf der Übersicht), in einem Bereich steht oben „Alle Einstellungen“. Alle anderen
     * haben keine Übersicht: Sie behalten die Leiste oben (Klasse tf-einst-kurz).
     */
    protected static function einstAuf(string $route, string $bereich = ''): string {
        $base = tf_h(tf_basis());
        [$punkt, $aktuell] = self::punktZu($route, $bereich);
        $nav = $tabs = '';
        foreach (self::bereiche($route) as [$id, $titel, $symbol, $reiter]) {
            $an = $id === $punkt;
            [$r, $b] = $reiter[0];
            [$farbe, $text] = self::zustand($id, $reiter);
            $nav .= '<a href="' . $base . $r . ($b !== '' ? '?b=' . $b : '') . '" data-b="' . $id . '"' . ($an ? ' class="an" aria-current="page"' : '') . '>' . self::sym($symbol) . '<span>' . tf_h($titel) . '</span>'
                . ($text !== '' || $farbe !== '' ? '<small class="' . trim('tf-zust ' . $farbe) . '">' . self::pkt($farbe) . tf_h($text) . '</small>' : '') . '</a>';
            if ($an && count($reiter) > 1) {
                foreach ($reiter as [$rr, $rb, $rt]) $tabs .= '<a href="' . $base . $rr . ($rb !== '' ? '?b=' . $rb : '') . '"' . ($rr === $route && $rb === $aktuell ? ' aria-current="page"' : '') . '>' . self::pkt(self::farbe($rr, $rb)) . tf_h($rt) . '</a>';
            }
        }
        // Texte und Signatur stehen für alle Module in der Basis: hier nur der Weg dorthin
        if (tf_modul()->darfTexte()) $nav .= '<a href="' . \PraxisherzModul::texteAdresse() . '">' . self::sym('bearbeiten') . '<span>Texte und Signatur</span></a>';
        $liste = $punkt === 'uebersicht' && $route === '/einstellungen';
        return '<div class="einst-an tf-einst' . ($liste ? ' tf-einst-liste' : (self::$admin ? '' : ' tf-einst-kurz')) . '"><nav class="einst-nav" aria-label="Bereiche der Einstellungen">' . $nav . '</nav><div class="einst-inhalt">'
            . ($liste || !self::$admin ? '' : '<a class="tf-zurueck" href="' . $base . '/einstellungen?b=uebersicht">' . self::sym('zurueck') . 'Alle Einstellungen</a>')
            . ($tabs !== '' ? '<nav class="unter-reiter" aria-label="Unterbereiche">' . $tabs . '</nav>' : '');
    }

    protected static function einstZu(): string { return '</div></div>'; }

    /** Bereiche als Ausklappzeilen statt als Karte bauen (Seite „Zeiten und Ansagen“: Liste, Klick öffnet den Eintrag). */
    protected static bool $alsZeile = false;

    /** Ein Bereich als Karte: Überschrift mit Zustand, darunter der Inhalt. */
    protected static function karte(string $id, string $titel, string $zustand, string $inhalt): string {
        if (self::$alsZeile) return self::fold($id, $titel, $zustand, $inhalt);
        return '<section class="card tf-bereich" id="' . $id . '"><h2>' . tf_h($titel) . ' ' . $zustand . '</h2><div class="tf-body">' . $inhalt . '</div></section>';
    }

    /**
     * Ein Feld zum Suchen und Wählen (Leiste auf „Anliegen“ und „Anrufe“): Treffer klappen darunter auf; Pfeile und Enter = Akte des markierten Treffers,
     * eine eingetippte Nummer wählt Enter. $wert = Nummer aus einem anderen Modul (steht nur bereit, gewählt wird auf Knopfdruck).
     */
    protected static function suchfeld(bool $waehlen, string $wert = ''): string {
        if (!self::$patienten) return '';
        $b = tf_h(tf_basis());
        $platz = $waehlen ? 'Name oder Nummer' : 'Name oder Nummer suchen';
        return '<div class="tf-suche"' . (tf_modul()->darfPatienten() ? ' data-einlesen="/verwaltung/patienten?ansicht=einlesen"' : '') . ' data-quelle="' . $b . '/patienten/suche" data-waehlen="' . ($waehlen ? $b . '/anrufe/waehlen' : '') . '" data-csrf="' . tf_h(self::$csrf) . '" data-modul="telefon">'
            . self::sym($waehlen ? 'telefon' : 'suche') . '<input type="search" id="tf-suche" autocomplete="off" maxlength="100" placeholder="' . $platz . '" aria-label="' . ($waehlen ? 'Patient suchen oder Nummer anrufen' : 'Patient suchen') . '" value="' . tf_h($wert) . '">'
            . '<div class="tf-treffer" hidden role="listbox"></div></div>';
    }

    /** Link nach Praxis → Texte und Signatur (Kennung, „signatur“ oder Liste eines Wegs); ohne das Recht dafür nichts. */
    protected static function texteLink(string $text, string $id = '', string $weg = ''): string {
        return tf_modul()->darfTexte() ? '<a class="small" href="' . tf_h(\PraxisherzModul::texteAdresse($id, $weg)) . '">' . tf_h($text) . '</a>' : '';
    }

    /** Hinweis auf eine fehlende Einstellung mit direktem Weg dorthin: Admins bekommen den Link, alle anderen „Bitte den Admin fragen.“ */
    protected static function einstLink(string $ziel, string $text = 'Jetzt einrichten'): string {
        if (!preg_match('#^/(verwaltung|hilfe)/#', $ziel)) $ziel = tf_basis() . $ziel;
        return self::$admin ? '<a href="' . tf_h($ziel) . '">' . tf_h($text) . '</a>' : '<span class="muted">Bitte den Admin fragen.</span>';
    }

    /** Wörter in Meldungen → Stelle, an der ein Admin es behebt (Seiten des Moduls beginnen mit „~“). */
    private const WEGE = [
        '/keine KI gewählt/' => ['~/einstellungen?b=ki', 'KI-Hilfe öffnen'], '/KI-Anbieter/' => ['/verwaltung/verbindungen?v=ki', 'KI-Anbieter öffnen'],
        '/(Stimme eingerichtet|Sprachausgabe)/' => ['~/einstellungen?b=sprachmenue', 'Stimme einrichten'], '/Sprachmenü (einschalten|ist aus)|das Sprachmenü ein/' => ['~/einstellungen?b=sprachmenue', 'Sprachmenü öffnen'],
        '/zu diesem PC gehört|legt ein Admin bei den Arbeitsplätzen/iu' => ['/hilfe/arbeitsplatz#zuordnung', 'Telefone den PCs zuordnen'], '/Zugang zu T2med/' => [Akte::ZUGANG_SEITE, 'Zugang wählen'],
        '/SMS.{0,40}nicht eingerichtet/u' => ['/verwaltung/verbindungen?v=sms', 'SMS einrichten'],
        '/E-Mail.{0,40}(nicht eingerichtet|fehlt)/u' => ['/verwaltung/verbindungen?v=mail', 'E-Mail einrichten'],
        '/Telefonanlage ist noch nicht eingerichtet/' => ['~/einstellungen?b=uebersicht', 'Telefon einrichten'],
        '/Telefonanlage (läuft|antwortet)[^.]*nicht|Anlage hat nicht geantwortet|Telefonanlage hat nicht geantwortet|Telefonanlage ist nicht erreichbar/u' => ['~/anlage', 'Zustand ansehen'],
        '/eingehende Telefonleitung/' => ['~/einstellungen?b=rufnummern', 'Leitung wählen'], '/Direktdurchwahl/' => ['~/einstellungen?b=rufnummern', 'Anrufe von außen öffnen'],
        '/noch nicht zugelassen/' => ['~/rufgruppen', 'Telefon zulassen'], '/einfachen Ablauf/' => ['~/sprachmenue?b=e-ablauf', 'Einfachen Ablauf wählen'],
        '/Ansagen erzeugen/' => ['~/einstellungen?b=sprachmenue', 'Ansagen erzeugen'],
    ];

    /** Meldung mit direktem Weg zur Stelle, an der man es behebt (nur Admins, alle anderen lesen „Bitte den Admin fragen.“; der Text selbst wird immer maskiert). */
    protected static function mitWeg(string $text): string {
        if (str_contains($text, ' → ')) return tf_h($text);   // der Weg steht schon da; core.js macht daraus den Link
        foreach (self::WEGE as $muster => [$ziel, $knopf]) {
            if (!preg_match($muster, $text)) continue;
            if (!self::$admin) return tf_h($text) . (str_contains($text, 'Admin') ? '' : ' Bitte den Admin fragen.');
            return tf_h($text) . ' <a href="' . tf_h(str_starts_with($ziel, '~') ? tf_basis() . substr($ziel, 1) : $ziel) . '">' . tf_h($knopf) . '</a>';
        }
        return tf_h($text);
    }

    protected static function meldungen(?string $meldung, ?string $fehler): string {
        // Ohne eigenes Telefon: die Auswahl gleich hier anbieten (app.js öffnet das Feld oben in der Leiste)
        return ($meldung ? '<p class="notice" role="status">' . self::mitWeg($meldung) . '</p>' : '') . ($fehler ? '<p class="error" role="alert">' . self::mitWeg($fehler)
            . ($fehler === Anrufe::OHNE_TELEFON ? self::telefonwahl('Telefon auswählen') : (str_contains($fehler, Anrufe::NICHT_DA) ? self::anderesTelefon() : '')) . '</p>' : '');
    }

    /** Knopf an einer Meldung: öffnet „Mein Telefon“ oben in der Leiste (app.js). */
    private static function telefonwahl(string $text): string { return ' <button type="button" class="small secondary" data-tf-telefonwahl>' . $text . '</button>'; }

    /** Eigenes Telefon nicht erreichbar: selbst gewählt ⇒ hier ein anderes wählen; gehört es fest zum PC, ändert es der Admin. */
    private static function anderesTelefon(): string {
        $k = tf_modul();
        if (Anrufe::basisTelefone() === null || Anrufe::platzTelefon($k, self::$cfg ?? Anlage::laden()) === '') return self::telefonwahl('Anderes Telefon auswählen');
        return self::$admin ? ' ' . $k->ziel('pc-telefon', '', 'Telefon dieses PCs ändern') : '';
    }

    /** Bestätigung an fester Stelle (core.js lässt div.notice stehen und zeigt sie schwebend, wenn sie nicht im Bild ist). */
    protected static function bestaetigung(?string $text, string $klasse = ''): string { return (string)$text === '' ? '' : '<div class="notice tf-danach' . $klasse . '" role="status"' . ($klasse === '' ? ' data-stelle-neu' : '') . '>' . self::mitWeg((string)$text) . '</div>'; }

    protected static function zweckeVon(array $cfg, string $id): array {
        $z = [];
        if ($cfg['fax']['leitung'] === $id) $z[] = 'Fax';
        if ($cfg['telefon']['leitung_ein'] === $id) $z[] = 'Telefon eingehend';
        if (($cfg['telefon']['leitung_aus'] ?: $cfg['telefon']['leitung_ein']) === $id && $cfg['telefon']['leitung_ein'] !== '') $z[] = 'Telefon ausgehend';
        if ($cfg['ueberlauf']['leitung'] === $id) $z[] = 'Überlauf';
        foreach ((array)($cfg['durchwahlen'] ?? []) as $d) if (($d['leitung'] ?? '') === $id) { $z[] = 'Direktdurchwahl'; break; }
        return $z;
    }

    protected static function regTag(?string $s, string $grund = ''): string {
        return match ($s) {
            'Registered' => self::tag('ok', 'angemeldet'),
            null, '' => self::tag('warn', 'unbekannt'),
            'Rejected' => self::tag('err', match (true) { $grund === 'still' => 'Anbieter antwortet nicht', $grund === '' => 'nicht angemeldet', in_array($grund, ['401', '403', '407'], true) => 'abgelehnt (Zugangsdaten?)', default => 'Fehler beim Anbieter (' . $grund . ')' }),
            default => self::tag('err', 'nicht angemeldet'),
        };
    }

    /** Knopf „Neu verbinden“ an einer Leitung (Zustand der Anlage und Einstellungen → Leitungen). */
    protected static function verbindenKnopf(string $id, string $csrf, string $ziel): string {
        return '<form method="post" action="' . tf_h(tf_basis() . $ziel) . '" class="tf-verbinden"><input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="leitung-verbinden"><input type="hidden" name="id" value="' . tf_h($id) . '">'
            . '<button class="secondary mit-icon" type="submit">' . self::sym('aktualisieren') . 'Neu verbinden</button></form>';
    }

    /** Offene Kanäle der Anlage mit Knopf zum Beenden (nur Admins, Seite „Telefonanlage“): räumt hängengebliebene Gespräche auf. */
    protected static function kanaeleTeil(array $kanaele, string $csrf): string {
        $h = 'tf_h';
        if (!$kanaele) return '<p class="muted leerstand">Keine offenen Kanäle.</p>';
        $o = '<details class="how"><summary>Offene Kanäle (' . count($kanaele) . ')</summary><table class="tf-tabelle"><tr><th>Kanal</th><th>Bereich</th><th>Zustand</th><th>Offen seit</th></tr>';
        foreach ($kanaele as $c) {
            $d = max(0, (int)($c['dauer'] ?? 0));
            $o .= '<tr><td><code>' . $h((string)($c['kanal'] ?? '')) . '</code></td><td>' . $h((string)($c['kontext'] ?? '')) . '</td><td>' . $h((string)($c['zustand'] ?? ''))
                . '</td><td>' . ($d >= 3600 ? intdiv($d, 3600) . ' Std. ' : '') . intdiv($d % 3600, 60) . ' Min.</td></tr>';
        }
        return $o . '</table></details>'
            . '<form method="post" class="tf-form"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="kanaele-beenden">'
            . '<p class="muted small">Zeigt die Anlage Gespräche an, obwohl niemand telefoniert und kein Fax läuft, ist das Ende eines Gesprächs nicht angekommen. '
            . 'Der Knopf beendet <strong>alle</strong> offenen Kanäle – auch echte Gespräche und laufende Faxe.</p>'
            . '<button class="danger" type="submit" data-frage="Alle offenen Gespräche und Faxe beenden?">Offene Gespräche beenden</button></form>';
    }

    public static function uebersicht(array $cfg, array $status, bool $einstellungen, bool $faxBereit, ?string $meldung, ?string $fehler, string $route = '/anlage', ?array $kanaele = null, string $csrf = ''): string {
        $h = 'tf_h';
        $o = '<div class="tf">' . self::kopfzeile($route, $route === '/anlage' ? null : 'Telefonanlage') . self::meldungen($meldung, $fehler);
        $einst = $route === '/anlage';
        if ($einst) $o .= self::einstAuf('/anlage');
        $laeuft = (bool)($status['laeuft'] ?? false);
        $o .= '<section class="card"><h2>Anlage</h2><p>' . ($laeuft ? self::tag('ok', 'läuft') : self::tag('err', 'läuft nicht'))
            . ($laeuft ? ' <span class="muted">Gespräche gerade: ' . (int)($status['gespraeche'] ?? 0) . ' · in der Warteschlange: ' . (int)($status['wartend'] ?? 0) . '</span>' : '')
            . '</p>' . ($laeuft ? '' : '<p>Ohne die Anlage klingelt kein Telefon. Sie startet nach einer Änderung an den Einstellungen und nach einem Neustart des Servers von selbst. '
                . (self::$admin ? tf_modul()->ziel('server-neustart') . ' · hilft das nicht: <a href="/verwaltung/sicherheit?bereich=diagnose">Diagnose-Paket herunterladen</a>' : 'Bitte den Admin fragen.') . '</p>')
            . ($kanaele !== null ? self::kanaeleTeil($kanaele, $csrf) : '') . '</section>';
        $o .= '<section class="card"><h2>Leitungen</h2>';
        if (!$cfg['leitungen']) {
            $o .= '<p class="leerstand">Es ist noch keine Leitung eingetragen. ' . self::einstLink('/einstellungen?b=leitungen', 'Jetzt eintragen') . '</p>';
        } else {
            $o .= '<table class="tf-tabelle tf-zustandstab"><tr><th>Leitung</th><th>Anbieter</th><th>Verwendet für</th><th>Zustand</th></tr>';
            foreach ($cfg['leitungen'] as $l) {
                $z = self::zweckeVon($cfg, $l['id']);
                $o .= '<tr><td>' . $h($l['name'] ?: $l['id']) . '</td><td>' . $h(Anlage::ANBIETER[$l['anbieter']] ?? $l['anbieter']) . '</td><td>' . $h($z ? implode(', ', $z) : '–')
                    . '</td><td>' . ($laeuft ? self::regTag($status['leitungen'][$l['id']] ?? null, (string)($status['gruende'][$l['id']] ?? '')) . ($einstellungen && $csrf !== '' ? self::verbindenKnopf($l['id'], $csrf, '/anlage') : '') : '–') . '</td></tr>';
            }
            $o .= '</table>';
        }
        $o .= '</section><section class="card"><h2>Telefone</h2>';
        if (!$cfg['nebenstellen']) {
            $o .= '<p class="leerstand">Es ist noch kein Telefon angelegt. ' . self::einstLink('/einstellungen?b=telefone&neu=1', 'Erstes Telefon anlegen') . '</p>';
        } else {
            $o .= '<table class="tf-tabelle tf-zustandstab"><tr><th>Telefon</th><th>Name</th><th>Warteschlange</th><th>Angemeldet</th></tr>';
            foreach ($cfg['nebenstellen'] as $n) {
                $s = $status['telefone'][$n['nummer']] ?? '';
                $o .= '<tr><td>' . $h($n['nummer']) . '</td><td>' . $h($n['name']) . '</td><td data-was="Warteschlange">' . ($n['warteschlange'] ? 'ja' : 'nein') . '</td><td>'
                    . (!$laeuft ? '–' : ($s === 'Avail' ? self::tag('ok', 'ja') : ($s === '' ? self::tag('warn', 'nein') : self::tag('warn', $s)))) . '</td></tr>';
            }
            $o .= '</table>';
        }
        $o .= '</section>';
        if ($cfg['fax']['leitung'] !== '') {
            $o .= '<section class="card"><h2>Fax</h2><p>Faxnummer ' . $h($cfg['fax']['nummer']) . ' · '
                . ($faxBereit ? self::tag('ok', 'Modul Dokumente verbunden') : self::tag('warn', 'Modul Dokumente fehlt') . ' Dort werden Faxe gesendet und empfangen. ' . self::einstLink('/verwaltung/module#m-dokumente', 'Dokumente installieren')) . '</p></section>';
        }
        return $o . ($einst ? self::einstZu() : '') . '</div>';
    }

    protected static function feld(string $name, string $label, string $wert, string $hilfe = '', string $typ = 'text', string $extra = '', string $tipp = ''): string {
        // Lange Erklärungen stehen hinter dem „?“ (Hilfe-Knopf der Basis); „for“ hält das Feld als Ziel der Beschriftung, obwohl ein Knopf darin steht.
        $id = 'tf-f-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
        return '<label' . ($tipp !== '' ? ' for="' . $id . '"' : '') . '>' . ($tipp !== '' ? '<span>' . tf_h($label) . ' ' . self::hilfe($tipp) . '</span>' : tf_h($label))
            . '<input type="' . $typ . '" name="' . $name . '" value="' . tf_h($wert) . '"' . ($tipp !== '' ? ' id="' . $id . '"' : '') . $extra . '>'
            . ($hilfe !== '' ? '<small class="muted">' . tf_h($hilfe) . '</small>' : '') . '</label>';
    }

    /** Google-Stimme mit Knopf „Anhören“ (assets/app.js holt die Probe von /telefon/stimmprobe; Fehler stehen darunter). */
    protected static function stimmeWahl(string $wert): string {
        return '<div class="tf-stimme" data-stimmprobe="' . tf_h(tf_basis() . '/stimmprobe') . '">' . self::auswahl('google_stimme', 'Stimme', Stimmprobe::auswahl($wert), $wert)
            . '<button type="button" class="mit-icon" data-stimme-hoeren>' . self::sym('play') . 'Anhören</button>'
            . '<small class="muted" data-stimme-stand>Kurzer Beispielsatz; an Google geht nur dieser Satz. Nach dem Speichern werden die Ansagen mit der neuen Stimme erzeugt.</small>'
            . '<audio data-stimme-ton preload="none"></audio></div>';
    }

    protected static function auswahl(string $name, string $label, array $optionen, string $wert): string {
        $o = '<label>' . tf_h($label) . '<select name="' . $name . '">';
        foreach ($optionen as $k => $v) $o .= '<option value="' . tf_h((string)$k) . '"' . ((string)$k === $wert ? ' selected' : '') . '>' . tf_h($v) . '</option>';
        return $o . '</select></label>';
    }

    /** 12 Zeichen als 00:04:13:a1:b2:c3 anzeigen (gespeichert wird ohne Trennzeichen). */
    protected static function macAnzeige(string $mac): string {
        return preg_match('/^[0-9a-f]{12}$/D', $mac) ? implode(':', str_split($mac, 2)) : $mac;
    }

    protected static function haken(string $name, string $label, bool $an, string $tipp = '', string $symbol = ''): string {
        $id = 'tf-h-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
        return '<label class="check"' . ($tipp !== '' ? ' for="' . $id . '"' : '') . '><input type="checkbox" name="' . $name . '" value="1"' . ($tipp !== '' ? ' id="' . $id . '"' : '') . ($an ? ' checked' : '') . '> '
            . ($symbol !== '' ? '<span class="tf-haken-sym" aria-hidden="true">' . self::sym($symbol) . '</span>' : '') . tf_h($label)
            . ($tipp !== '' ? ' ' . self::hilfe($tipp) : '') . '</label>';
    }

    protected static function formular(string $csrf, string $aktion, string $inhalt, string $knopf, string $klasse = 'tf-form'): string {
        return '<form method="post" class="' . $klasse . '"><input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">'
            . $inhalt . '<button class="primary" type="submit">' . tf_h($knopf) . '</button></form>';
    }

    protected static function fold(string $id, string $titel, string $zustand, string $inhalt, bool $offen = false): string {
        return '<details class="fold" id="' . $id . '"' . ($offen ? ' open' : '') . '><summary><h2>' . tf_h($titel) . '</h2> ' . $zustand . '</summary><div class="tf-body">' . $inhalt . '</div></details>';
    }

    /** Bittet der Text um einen Rückruf, bleibt das Anliegen offen: Marke für app.js (Haken „erledigt“ aus), sonst ''. */
    protected static function offenMarke(string $text): string {
        return Antworttexte::laesstOffen($text) ? ' data-offen="1"' : '';
    }

    /** SMS an den Anrufer (Nachrichten-Ausgang der Basis): Stand der letzten SMS und das Formular mit Textvorschlag. $kraeftig = Hauptweg (sonst ist es „Zurückrufen“, siehe anliegen()). */
    protected static function smsTeil(array $v, string $bereich, string $csrf, array $sms, bool $akte = false, ?array $patient = null, bool $kraeftig = true): string {
        $h = 'tf_h';
        $st = $sms['stand'][$v['id']] ?? null;
        $o = '';
        if ($st && in_array($st['stand'], ['fehler', 'wartet'], true)) {   // verschickt = steht unter „Bearbeitung“; hier nur, was noch offen oder gescheitert ist
            $o .= '<p class="tf-sms-stand">' . match ($st['stand']) {
                'fehler' => self::tag('err', 'SMS nicht verschickt') . ' <span class="muted">' . $h((string)$st['meldung']) . '</span>',
                default => self::tag('warn', 'SMS wird verschickt …'),
            } . '</p>';
        }
        $d = $v['daten'];
        $nr = Vorgaenge::handynummer(self::wert($d['telefon'] ?? '')) ?: Vorgaenge::handynummer(self::wert($d['id'] ?? ''));
        // Fehlt der SMS-Anbieter, sieht es nur der Admin (mit direktem Weg); die anderen können hier nichts tun
        if (!($sms['bereit'] ?? false)) return $o . ($nr !== '' && self::$admin ? '<p class="tf-fehlt">' . self::sym('sms') . ' SMS an Patienten ist noch nicht eingerichtet. ' . self::einstLink('/verwaltung/verbindungen?v=sms') . '</p>' : '');
        if ($nr === '') return $o;   // ohne Handynummer keine SMS anbieten (Wunsch des Nutzers 19.12.2026); von Hand geht es über die Seite „SMS“
        $fremd = Sofort::fremd($v, $patient, $nr);     // Auskunftsperson ruft an: das steht am Feld; die Nummer einer früheren steht nicht mehr darin
        if ($fremd !== null && !$fremd['gilt']) $nr = '';
        // Nicht beim Patienten hinterlegt und (noch) nicht zu bestätigen: keine fertigen Texte, nur der neutrale; selbst Geschriebenes fragt nach
        $kontakt = Sofort::kontakt($v, $patient, $nr) + ['an' => $nr];
        $neutral = !$kontakt['hinterlegt'] && $kontakt['stimmt'] === '';
        $b = $h(tf_basis());
        // Texte aus Praxis → Texte und Signatur: passende als Knöpfe, ein Klick setzt den Text ein (app.js, data-sms-text).
        $texte = $neutral ? [['id' => 'neutral', 'titel' => 'Bitte rufen Sie uns an', 'art' => 'alle', 'text' => Sofort::neutralerText(tf_modul())]]
            : Antworttexte::fuer($v, (array)($sms['praxis_daten'] ?? ['name' => (string)($sms['praxis'] ?? '')]), 'sms', $patient);
        // Nach einer Rückfrage bestimmt die Antwort den Text: „erst Termin“ ⇒ dieser Text zuerst; selbst geschrieben, zurückrufen oder noch offen ⇒ leeres Feld,
        // damit nie „Ihr Rezept ist fertig“ dasteht, wenn die Ärztin etwas anderes geantwortet hat
        $folge = (string)($sms['folge'] ?? '');
        if ($folge === 'termin') usort($texte, static fn($a, $b) => ($b['id'] === Sofort::ERST_TERMIN) <=> ($a['id'] === Sofort::ERST_TERMIN));
        $ohneVorschlag = $neutral || in_array($folge, ['frei', 'rueckruf'], true) || ($folge === 'termin' && ($texte[0]['id'] ?? '') !== Sofort::ERST_TERMIN);
        $erster = $ohneVorschlag ? '' : ($texte[0]['text'] ?? Antworttexte::ersatz($v, (string)($sms['praxis'] ?? '')));
        $entwurf = self::entwurf($v, 'text');      // eben zurückgenommen: der eigene Text steht wieder da
        if ($entwurf !== '') { $erster = $entwurf; if (($x = self::entwurf($v, 'an')) !== '' && Vorgaenge::handynummer($x) !== Vorgaenge::handynummer($nr)) { $nr = $x; $fremd = null; $kontakt = ['stimmt' => ''] + Sofort::kontakt($v, $patient, Sms::handy($nr)) + ['an' => Sms::handy($nr)]; $neutral = !$kontakt['hinterlegt']; } }
        $wem = Sofort::hinweis($v, $patient, Sms::handy($nr));
        if ($neutral && $wem['frage'] === '') $wem['frage'] = FertigAnsicht::UNGEPRUEFT;
        // „bitte rufen Sie uns an“ oder nur einer von mehreren Wünschen (Rezept und Rückruf): das Anliegen ist damit nicht erledigt
        $teil = Antworttexte::gemischt($v);
        $offenBleibt = static fn(array $t): string => $folge === 'termin' && $t['id'] === Sofort::ERST_TERMIN ? '' : ($teil && $t['art'] !== 'alle' ? ' data-offen="1"' : self::offenMarke($t['text']));
        $bitte = ($texte && $entwurf === '' && !$ohneVorschlag ? $offenBleibt($texte[0]) : self::offenMarke($erster)) !== '';
        $chips = '';
        foreach ($texte as $i => $t) $chips .= '<button type="button" class="vg-chip' . ($i === 0 && $entwurf === '' && !$ohneVorschlag ? ' on' : '') . '" data-sms-text="' . $h($t['text']) . '"' . $offenBleibt($t) . ' title="' . $h($t['text']) . '">' . $h($t['titel']) . '</button>';
        // Bis zu drei von der KI vorbereitete Antworten (nur „Sonstiges“): antippen übernimmt den Text ins Feld – geprüft und geschickt wird von Hand.
        $kiChips = '';
        foreach ($neutral ? [] : Ki::antworten($v) as $t) $kiChips .= '<button type="button" class="vg-chip tf-ki-chip" data-sms-text="' . $h($t) . '"' . self::offenMarke($t) . ' title="' . $h($t) . '">' . self::sym('ki') . ' ' . $h(mb_strlen($t) > 46 ? mb_substr($t, 0, 44) . '…' : $t) . '</button>';
        $kiKnopf = !$neutral && $kiChips === '' && Ki::fuerAntwort($v) && in_array($bereich, ['neu', 'bearbeitung', 'offen'], true) && Ki::zustand()['antwort'] && Ki::teile($v, 'lokal');
        $kiFolgt = $kiKnopf ? Ki::folgt(tf_modul(), 'kisms', (string)$v['id']) : '';
        $kiKnopf = $kiKnopf && $kiFolgt === '';
        $offen = in_array($bereich, ['neu', 'bearbeitung', 'offen'], true);
        // aufgeklappt, sobald eine Handynummer bekannt ist (Text und „erledigt“ sind vorbelegt; gesendet wird erst per Knopf)
        return $o . '<section class="tf-weg tf-sms"><h3>' . self::sym('sms') . ' SMS an den Patienten</h3><form method="post" action="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" class="tf-form">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">' . self::naechstesFeld() . '<input type="hidden" name="aktion" value="vorgang-sms"><input type="hidden" name="id" value="' . $h((string)$v['id']) . '">'
            . (($sms['nein'] ?? false) ? '<p class="tf-sms-nein">' . self::sym('warnung') . ' Dieser Patient möchte keine SMS (Angabe im Patientenverzeichnis).</p>' : '')
            . FertigAnsicht::fremdText(['wem' => $fremd['wer'] ?? '', 'auch' => $fremd['auch'] ?? false] + $wem) . ($wem['fremd'] !== '' ? '<input type="hidden" name="fremd" value="' . $h($wem['fremd']) . '">' : '')
            . FertigAnsicht::kontaktText($kontakt) . '<input type="hidden" name="ungeprueft" value="1">' . FertigAnsicht::stimmtHaken($kontakt)
            . ($chips !== '' ? '<div class="vg-chips tf-sms-texte" role="group" aria-label="Antworttexte">' . $chips . '</div>' : '')
            . ($kiChips !== '' ? '<p class="tf-ki-vor muted">Vorschläge der KI – bitte vor dem Senden prüfen:</p><div class="vg-chips tf-sms-texte tf-ki-chips" role="group" aria-label="Vorschläge der KI">' . $kiChips . '</div>' : '')
            . ($kiFolgt !== '' ? '<p class="tf-ki-vor muted">' . self::sym('uhr') . ' Vorschläge: ' . $h($kiFolgt) . '</p>' : '')
            . ($kiKnopf ? '<p class="tf-ki-vor"><button class="small secondary" type="submit" name="aktion" value="vorgang-ki-antwort" formnovalidate data-wartet="KI schlägt vor …">' . self::sym('ki') . ' Antworten vorschlagen (KI)</button></p>' : '')
            . '<textarea name="text" rows="4" maxlength="' . Antworttexte::MAX_TEXT . '"' . ($ohneVorschlag && $erster === '' ? ' placeholder="Oben einen Text wählen oder selbst schreiben"' : '') . ' required aria-label="Text der SMS">' . $h($erster) . '</textarea>'
            . '<label class="tf-sms-an">an<input name="an" value="' . $h($nr) . '" inputmode="tel" maxlength="20" required aria-label="Handynummer" data-sms-frei="' . $h(FertigAnsicht::UNGEPRUEFT) . '"' . ($wem['frage'] !== '' ? ' data-sms-frage="' . $h($wem['frage']) . '"' : '') . '></label>'
            . ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', !$bitte, '') : '')
            . ($offen && $akte ? self::haken('akte', 'Auch in die Akte (mit dem Text der SMS)', true, '', 'dokument') : '')
            . '<button class="' . ($kraeftig ? 'primary' : 'secondary') . ' mit-icon" type="submit" data-handy="an"' . FertigAnsicht::fremdFrage($wem) . '>' . self::sym('senden') . '<span data-senden-text>' . ($offen && !$bitte ? 'Senden und erledigt' : 'SMS senden') . '</span></button>'
            . '<small class="muted">Nicht verschlüsselt: keine Befunde oder Diagnosen.' . self::hilfe('Höchstens ' . Antworttexte::MAX_TEXT . ' Zeichen.') . ' ' . self::texteLink('Texte ändern', '', 'sms') . '</small></form></section>';
    }

    /** Einstellungen → Rückfragen bzw. Akteneintrag: Kurzantworten und Vertretung (?b leer), Kürzel und Merken des Patienten (?b=akte). */
    public static function rueckfragen(array $daten, string $csrf, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $admin = !empty($daten['admin']);
        $akte = self::$bereich === 'akte';
        $o = '<div class="tf">' . self::kopfzeile('/rueckfragen') . self::meldungen($meldung, $fehler) . self::einstAuf('/rueckfragen', $akte ? 'akte' : '');
        $kopf = static fn(string $aktion): string => '<form method="post" class="tf-form"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">';
        // Geschaltet wird nur in der Basis (je Modul drei Haken: GDT, FHIR mit Aufruf, Device Flow); hier steht, was gilt, mit direktem Weg dorthin
        $zugang = $admin ? '<p class="muted">' . (!empty($daten['gdt']) ? 'Ist der Patient eindeutig, schreibt das Telefon auch ohne geöffnete Akte: ' . (!empty($daten['ohne_akte']) ? 'über den Device Flow, sonst per GDT.' : 'per GDT.') : (!empty($daten['ohne_akte']) ? 'Ist der Patient eindeutig, schreibt das Telefon auch ohne geöffnete Akte.' : 'Zum Schreiben muss die Akte in T2med offen sein.'))
            . ' <a href="' . $h(Akte::ZUGANG_SEITE) . '">Zugang zu T2med ändern</a></p>' : '';
        if ($akte) {
            $o .= '<section class="card"><h2>Akteneintrag in T2med</h2>' . tf_modul()->akteQuellen() . $kopf('akte-einst') . '<label>Kürzel für Akteneinträge<input name="kuerzel" maxlength="8" value="' . $h($daten['kuerzel']) . '" pattern="[A-Za-z0-9]{1,8}" required></label>'
                . '<small class="muted">Mit diesem Kürzel steht der Eintrag in der T2med-Akte (z. B. TEL).</small>'
                . ($admin ? '<label>Patient aus T2med merken<select name="patient_merken">'
                    . implode('', array_map(fn ($w, $l) => '<option value="' . $w . '"' . (($daten['patient_merken'] ?? 'platz') === $w ? ' selected' : '') . '>' . $h($l) . '</option>', array_keys(Akte::MERKEN), Akte::MERKEN))
                    . '</select></label><small class="muted">Gilt für den Patienten aus „SMS an Patienten“. Je Arbeitsplatz: Öffnet dieselbe Person an einem anderen PC '
                    . 'einen anderen Patienten, bleibt hier der eigene. Je Benutzer: Der zuletzt aus T2med geöffnete Patient gilt an allen PCs dieser Person.</small>' : '')
                . '<button class="primary" type="submit">Speichern</button></form>' . $zugang . '</section>';
        } else {
            $personen = (array)($daten['aerzte'] ?? []);
            $o .= '<section class="card"><h2>Rückfragen an Ärztinnen und Ärzte</h2>' . $kopf('rueckfragen-speichern')
                . '<label>Kurzantworten, eine je Zeile<textarea name="kurz" rows="6">' . $h($fehler !== null ? (string)($_POST['kurz'] ?? '') : implode("\n", Rueckfragen::kurz())) . '</textarea></label><small class="muted">Stehen unter jeder Rückfrage als Knöpfe; ein Tipp sendet die Antwort ans Team, nie an Patienten. Höchstens '
                . Rueckfragen::KURZ_MAX . '. Leer = Vorgabe. „Ich rufe selbst an“ steht immer dabei.</small>'
                . '<label>Häufige Fragen, eine je Zeile<textarea name="fragen" rows="5">' . $h($fehler !== null ? (string)($_POST['fragen'] ?? '') : implode("\n", Rueckfragen::fragen())) . '</textarea></label><small class="muted">Stehen unter „Arzt fragen“ als Knöpfe; ein Tipp schickt die Frage. Höchstens ' . Rueckfragen::KURZ_MAX . '. Leer = Vorgabe.</small>'
                . '<small class="muted">Nach einer angetippten Antwort passt sich am Anliegen der grüne Knopf an: mit „Ja“ am Anfang die SMS „… ist fertig“, mit „Termin“ die Bitte um einen Termin, mit „zurückrufen“ der Anruf. Nach selbst geschriebenen Antworten geht nichts mit einem Klick hinaus.</small>';
            $o .= '<button class="primary" type="submit">Speichern</button></form></section>';
            // Vertretung nur ansehen: eingetragen wird sie einmal für Briefe und Rückfragen in der Basis
            $namen = array_column($personen, 'name', 'login');
            $zeilen = '';
            foreach (Rueckfragen::plan() as $wer => $v) if (isset($namen[$wer], $namen[$v])) $zeilen .= '<li>' . $h($namen[$wer] . ' wird vertreten von ' . $namen[$v]) . '</li>';
            $o .= '<section class="card" id="vertretung"><h2>Vertretung</h2><p>Fehlt die gefragte Person heute, sieht die Vertretung die Frage, ohne Eintrag alle, die Rückfragen beantworten dürfen.</p>'
                . ($zeilen !== '' ? '<ul>' . $zeilen . '</ul>' : '<p class="muted leerstand">Noch keine Vertretung eingetragen.</p>') . '<p>Eingetragen wird sie einmal für Briefe und Rückfragen: ' . (function_exists('tf_modul') ? tf_modul()->ziel('vertretung') : '') . '</p></section>';
        }
        return $o . self::einstZu() . '</div>';
    }

    /**
     * SMS an einen Patienten: Patient, Nummer, Vorlage, Text, Senden; daneben „Zuletzt gesendet“ (nur mit Inhalt).
     * $c: patient (null = keiner aufgerufen), bereit, praxis, texte, gesendet, text, an, csrf.
     */
    public static function sms(array $c, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $p = is_array($c['patient'] ?? null) ? $c['patient'] : null;
        $csrf = '<input type="hidden" name="praxisherz-csrf" value="' . $h((string)$c['csrf']) . '">';
        $o = '<div class="tf">' . self::kopfzeile('/sms');
        $rueck = is_array($c['senden'] ?? null) && $meldung !== null ? self::sendenZurueck($meldung, $c['senden'], (string)$c['csrf']) : '';
        $o .= self::meldungen($rueck === '' ? $meldung : null, $fehler);
        // Ohne Aufruf aus T2med: Patientenwahl der Basis (Verzeichnis oder von Hand, gilt im ganzen Tab); mit Patientennummer lädt die Seite
        // mit ?nr= neu und bietet dessen Handynummern aus dem Verzeichnis an (ohne Akteneintrag).
        $buch = $p === null && is_array($c['buch'] ?? null) ? $c['buch'] : null;
        if ($p !== null) {
            // Patientenkarte der Basis als Kopf der Seite (rot mit Herz „T2med“, Klick öffnet die Akte); Mülltonne = diesen Patienten vergessen
            tf_modul();
            $geb = (string)$p['geburt'] !== '' ? date('d.m.Y', (int)strtotime((string)$p['geburt'])) : '';
            $o .= '<div class="pk-platz">' . \PraxisherzModul::patientKarte(['nachname' => (string)$p['nachname'], 'vorname' => (string)$p['vorname'], 't2med' => true, 'nummer' => (string)$p['nummer'], 'modul' => 'telefon',
                'csrf' => (string)$c['csrf'], 'ohne' => ['sms'], 'info' => implode(' · ', array_filter([$geb !== '' ? 'geb. ' . $geb : '', (string)$p['nummer'] !== '' ? 'Nr. ' . $p['nummer'] : '']))],
                '<form method="post" action="' . $b . '/sms">' . $csrf . '<input type="hidden" name="aktion" value="sms-vergessen">' . \PraxisherzModul::patientWeg('Patient vergessen', '', 'submit') . '</form>') . '</div>';
        } else $o .= !empty($c['wahl']) ? '<div id="tf-sms-wahl" class="pk-platz pk-gleich tf-sms-wahl" data-nr="' . $h((string)($c['nr'] ?? '')) . '"></div>' : self::leereKarte('Kein Patient gewählt', 'Aus T2med aufrufen oder unten die Nummer eintragen.');
        $o .= $rueck;
        // Zuerst schreiben, daneben „Zuletzt gesendet“ (nur mit Inhalt)
        $zuletzt = '';
        if ($c['gesendet']) {
            $zuletzt .= '<section class="card"><h2>Zuletzt gesendet</h2><ul class="tf-sms-liste">';
            foreach ($c['gesendet'] as $e) {
                $st = (string)($e['stand']['stand'] ?? 'unbekannt');
                $marke = match ($st) { 'gesendet' => '<span class="tag ok">gesendet</span>', 'fehler' => '<span class="tag err" title="' . $h((string)($e['stand']['meldung'] ?? '')) . '">nicht gesendet</span>',
                    'wartet' => '<span class="tag warn" title="' . $h((string)($e['stand']['meldung'] ?? '')) . '">wird verschickt</span>', default => '<span class="tag">unbekannt</span>' };
                $zuletzt .= '<li><span>' . $h(date('H:i', (int)$e['zeit'])) . ' · ' . $h((string)$e['name'] !== '' ? (string)$e['name'] : 'andere Nummer') . '</span>' . $marke . '</li>';
            }
            $zuletzt .= '</ul></section>';
        }
        $o .= '<div class="tf-sms-seite' . ($zuletzt === '' ? ' tf-sms-eins' : '') . '"><section class="card tf-sms tf-sms-neu"><h2>Neue SMS</h2>';
        $ende = '</section>' . $zuletzt . '</div></div>';
        if (!$c['bereit']) return $o . '<p class="error">SMS ist noch nicht eingerichtet. ' . self::einstLink('/verwaltung/verbindungen?v=sms', 'Zugang des SMS-Anbieters eintragen') . '</p>' . $ende;
        if ($p === null) {
            $o .= '<p class="muted">' . ($buch !== null ? 'Die Nummern stammen aus dem Verzeichnis. Ohne geöffnete Akte kommt kein Eintrag in die Akte.' : 'Mit Eintrag in die Akte: in T2med „SMS an Patienten“ klicken.')
                . self::hilfe('Öffnen Sie in T2med die Akte des Patienten und klicken Sie in der Funktionsleiste auf „SMS an Patienten“. Der Patient erscheint dann hier mit seinen Handynummern, und die SMS lässt sich in die Akte eintragen. Ohne Aufruf wählen Sie den Patienten oben aus dem Verzeichnis oder tragen die Nummer von Hand ein.')
                . (self::$admin ? ' <a class="small" href="/verwaltung/t2med?reiter=drittanbieter">Knopf in T2med einrichten</a>' : '') . '</p>';
        }
        $nummern = Sms::nummern($p ?? $buch ?? []);
        $o .= '<form method="post" action="' . $b . '/sms' . ($buch !== null ? '?nr=' . rawurlencode((string)$c['nr']) : '') . '" class="tf-form">' . $csrf . '<input type="hidden" name="aktion" value="sms-senden">';
        // Neben jeder Nummer, die nicht (nur) dem Patienten gehört, steht, wem; ans Heim nur nach einer Rückfrage (app.js: gilt für die gewählte Nummer)
        $eintrag = $c['eintrag'] ?? null;
        $marken = [];
        $wem = static function (string $nr) use ($eintrag, $p, &$marken): array {
            $f = Verzeichnis::fremd($eintrag, $nr);
            array_push($marken, ...array_column($f, 'marke'));
            $satz = implode(' ', array_column($f, 'satz'));
            $frage = $f ? \PraxisherzPatienten::fremdFrage($f) : '';
            if ($nr !== '' && !Sms::hinterlegt($p, $eintrag, $nr)) { $satz = trim($satz . ' Nicht bestätigt.'); $frage = $frage ?: FertigAnsicht::UNGEPRUEFT; }
            return [$satz, $frage];
        };
        [$freiSatz, $freiFrage] = $wem((string)$c['an']);
        $freiAttr = ' data-sms-frei="' . $h(FertigAnsicht::UNGEPRUEFT) . '"' . ($freiFrage !== '' ? ' data-sms-frage="' . $h($freiFrage) . '"' : '');
        $freiHinweis = $freiSatz !== '' ? '<p class="tf-sms-nein">' . self::sym('warnung') . ' ' . $h($freiSatz) . '</p>' : '';
        $frage = $freiFrage;
        if ($nummern) {
            $fremd = [];
            foreach ($nummern as $n) $fremd[$n['nummer']] = $n['mobil'] ? $wem($n['nummer']) : ['', ''];
            usort($nummern, static fn($a, $b) => ($fremd[$a['nummer']][1] !== '') <=> ($fremd[$b['nummer']][1] !== ''));      // vorgewählt ist eine eigene Nummer
            usort($nummern, static fn($a, $b) => (int)$b['mobil'] <=> (int)$a['mobil']);
            $o .= '<fieldset><legend>An</legend>';
            $erste = true;
            $wahl = in_array($c['an_wahl'] ?? '', array_column(array_filter($nummern, static fn($n) => $n['mobil']), 'nummer'), true) ? (string)$c['an_wahl'] : '';
            foreach ($nummern as $n) {
                [$satz, $f] = $fremd[$n['nummer']];
                $an = $n['mobil'] && ($wahl !== '' ? $n['nummer'] === $wahl : $erste);
                if ($an && (string)$c['an'] === '') $frage = $f;
                $o .= '<label class="check"><input type="radio" name="an" value="' . $h($n['nummer']) . '"' . ($n['mobil'] ? ($an ? ' checked' : '') : ' disabled') . ($f !== '' ? ' data-sms-frage="' . $h($f) . '"' : '') . '> ' . $h($n['anzeige'])
                    . ($satz !== '' ? ' <span class="tag warn">' . $h($satz) . '</span>' : '')
                    . ($n['mobil'] ? '' : ' <span class="tag warn">keine Handynummer – SMS nicht möglich</span>') . '</label>';
                if ($n['mobil']) $erste = false;
            }
            $o .= '<label>Andere Nummer<input name="an_frei" type="tel" maxlength="40" value="' . $h((string)$c['an']) . '" placeholder="leer lassen, wenn oben gewählt"' . $freiAttr . '></label>' . $freiHinweis . '</fieldset>';
        } else {
            $o .= ($p !== null ? '<p class="tag warn">In der T2med-Akte steht keine Telefonnummer.</p>' : ($buch !== null ? '<p class="tag warn">Im Verzeichnis steht für diesen Patienten keine Nummer.</p>' . (tf_modul()->darfPatienten() && (int)($buch['rid'] ?? 0) > 0 ? '<p><a href="/verwaltung/patienten?id=' . (int)$buch['rid'] . '">Handynummer eintragen</a></p>' : '') : ''))
                . '<label>Handynummer<input name="an_frei" type="tel" maxlength="40" value="' . $h((string)$c['an']) . '" placeholder="0170 1234567" required' . $freiAttr . '></label>' . $freiHinweis;
        }
        $o .= '<input type="hidden" name="ungeprueft" value="1">';
        if ($marken) $o .= '<input type="hidden" name="fremd" value="' . $h(implode(',', array_unique($marken))) . '">';
        $chips = '';
        $anliegen = Sms::alsAnliegen($p ?? $buch);
        // Vorlagen nur, wenn wenigstens eine Handynummer zum Patienten gehört; sonst der neutrale Text
        $eigen = array_filter($nummern, static fn(array $n): bool => $n['mobil'] && Sms::hinterlegt($p, $eintrag, $n['nummer'])) !== [];
        if (!$eigen) $chips = '<button type="button" class="vg-chip" data-sms-text="' . $h($x = Sofort::neutralerText(tf_modul())) . '" title="' . $h($x) . '">Bitte rufen Sie uns an</button>';
        foreach ($eigen ? $c['texte'] : [] as $t) {
            $fertig = Antworttexte::einsetzen((string)$t['text'], $anliegen, (array)$c['praxis'], null, $p ?? $buch);
            $chips .= '<button type="button" class="vg-chip" data-sms-text="' . $h($fertig) . '" title="' . $h($fertig) . '">' . $h((string)$t['titel']) . '</button>';
        }
        $o .= ($chips !== '' ? '<div><strong>Vorlagen</strong> ' . self::texteLink('ändern', '', 'sms') . '<div class="vg-chips tf-sms-texte" role="group" aria-label="Vorlagen">' . $chips . '</div></div>' : '')
            . '<label>Text<textarea name="text" rows="5" maxlength="' . Antworttexte::MAX_TEXT . '" required>' . $h((string)$c['text']) . '</textarea></label>'
            . '<small class="muted">Höchstens ' . Antworttexte::MAX_TEXT . ' Zeichen. SMS sind nicht verschlüsselt – bitte keine Befunde oder Diagnosen schreiben.</small>'
            . ($p !== null ? '<label class="check"><input type="checkbox" name="akte" value="1" checked> In die Akte schreiben</label>' : '')
            . '<button class="primary mit-icon" type="submit" data-handy="an_frei,an"' . ($frage !== '' ? ' data-frage="' . $h($frage) . '"' : '') . '>' . self::sym('senden') . 'SMS senden</button></form>' . $ende;
        return $o;
    }

    /** Teil der Live-Leiste, der sich ändert (alle 10 s neu über /leiste): Wartende; der Zustand der Anlage nur, wenn sie nicht läuft. */
    public static function leisteStand(array $status): string {
        if (!($status['laeuft'] ?? false)) {
            $text = '<span class="tf-punkt aus" aria-hidden="true"></span>Die Telefonanlage läuft nicht';
            return self::$anlage ? '<a class="tf-l-teil rot" href="' . tf_h(tf_basis()) . '/anlage">' . $text . ' – ansehen</a>' : '<span class="tf-l-teil rot">' . $text . '</span>';
        }
        $w = (int)($status['wartend'] ?? 0);
        $text = self::sym('wartet') . ($w > 0 ? $w . ($w === 1 ? ' wartet' : ' warten') : 'Niemand wartet');
        return self::$anrufe ? '<a class="tf-l-teil' . ($w > 0 ? ' rot' : '') . '" href="' . tf_h(tf_basis()) . '/anrufe" title="Warteschlange und Telefone ansehen">' . $text . '</a>'
            : '<span class="tf-l-teil' . ($w > 0 ? ' rot' : '') . '">' . $text . '</span>';
    }

    /** Zeitangabe für die Liste wie in allen Modulen (PraxisherzModul::wann): „heute 08:45“, „gestern 08:45“, „26.11. 08:45“, anderes Jahr „26.11.2025 08:45“. */
    protected static function kurzzeit(string $wert, ?int $jetzt = null): string {
        try {
            $t = (new \DateTimeImmutable($wert))->setTimezone(new \DateTimeZone('Europe/Berlin'));
        } catch (\Exception) {
            return '';
        }
        $heute = (new \DateTimeImmutable('@' . ($jetzt ?? time())))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d');
        $tag = $t->format('Y-m-d');
        if ($tag === $heute) return 'heute ' . $t->format('H:i');
        if ($tag === (new \DateTimeImmutable($heute . ' -1 day'))->format('Y-m-d')) return 'gestern ' . $t->format('H:i');
        return $t->format(substr($tag, 0, 4) === substr($heute, 0, 4) ? 'd.m. H:i' : 'd.m.Y H:i');
    }

    protected static function uhr(string|int $wert): string {
        try {
            $t = is_int($wert) ? (new \DateTimeImmutable('@' . $wert)) : new \DateTimeImmutable($wert);
            return $t->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y, H:i') . ' Uhr';
        } catch (\Exception) {
            return '';
        }
    }

    /** „Dr. med. Erika Beispiel“ → „Dr. Beispiel“ (Liste „Beim Arzt“); ohne Titel bleibt der Name. */
    public static function kurzname(string $name): string {
        $w = preg_split('/\s+/u', trim($name)) ?: [];
        $titel = array_filter($w, fn($x) => preg_match('/^(Prof\.|PD|Priv\.-Doz\.|Dr\.)$/uD', $x));
        return $titel && count($w) > 2 ? implode(' ', $titel) . ' ' . end($w) : trim($name);
    }

    public static function anzeigename(array $v, string $patient = ''): string {
        if ($patient !== '') return $patient;   // zugeordneter Patient (von Hand gewählt oder eindeutig im Telefonbuch)
        $d = $v['daten'];
        $w = static fn(mixed $x): string => in_array($t = self::wert($x), ['unbekannt', Vorgaenge::OHNE_TEXT], true) ? '' : $t;
        $name = trim($w($d['vorname'] ?? '') . ' ' . $w($d['nachname'] ?? ''));
        if ($name === '' && ($d['quelle'] ?? '') === 'email') return self::wert($d['email'] ?? '') ?: 'E-Mail ohne Absender';
        if ($name === '' && ($d['quelle'] ?? '') === 'kim') return self::wert($d['absender'] ?? '') ?: (self::wert($d['kim'] ?? '') ?: 'KIM ohne Absender');
        if ($name === '' && ($v['typ'] ?? '') === 'aufgelegt') return self::wert($d['telefon'] ?? '');
        if ($name === '' && !Vorgaenge::systemfehler($v)) {                    // vom Band ohne lesbaren Namen: die Nummer unterscheidet die Zeilen
            if (($nr = $w($d['telefon'] ?? '')) !== '') return $nr;
            if (Vorgaenge::umwandlung($v) !== '') return 'Anruf ohne Nummer';
        }
        return $name !== '' ? $name : (Vorgaenge::systemfehler($v) ? 'Meldung der Telefonanlage' : 'Name nicht verstanden');
    }

    /** Name in Listen: „Nachname, Vorname“ wie in der Patientenkarte; $patient kommt schon so (Vorgaenge::patientNamen mit $liste). In Sätzen gilt anzeigename. */
    public static function listenname(array $v, string $patient = ''): string {
        $name = self::anzeigename($v, $patient);
        $vor = self::wert($v['daten']['vorname'] ?? '');
        $nach = self::wert($v['daten']['nachname'] ?? '');
        return $patient === '' && $vor !== '' && $nach !== '' && $name === $vor . ' ' . $nach ? $nach . ', ' . $vor : $name;
    }

    /** Reiter über der Liste (vier, damit sie in eine Zeile passen) und die Zeile „Ablage: …“ darunter (vor Suche und Blasen, wie in allen Modulen). */
    public const REITER = ['neu', 'bearbeitung', 'ruecksprache', 'spaeter'];
    public const ABLAGE = ['erledigt', 'papierkorb', 'spam'];

    /** Filterblasen der Liste: Titel je Gruppe (das Häkchen heißt „wird gezeigt“). Reihenfolge so, dass sie in der schmalen Liste zwei Zeilen füllen. */
    public const GRUPPEN = ['rezept' => ['Rezepte'], 'rueckruf' => ['Rückrufe'], 'email' => ['E-Mail'], 'kim' => ['KIM'], 'aufgelegt' => ['Aufgelegt'], 'ueberweisung' => ['Überweisungen'], 'sonstiges' => ['Sonstiges']];

    /** Gruppen eines Anliegens für die Filterblasen: E-Mails sind eine eigene Gruppe; „Rezept/Überweisung“ vom Sprachmenü zählt zu beiden. */
    public static function gruppen(array $v): array {
        if (Vorgaenge::rueckruf((array)($v['stand'] ?? [])) > 0) return ['rueckruf'];      // eigene Blase: „Aufgelegt“ ausgeblendet lässt zugesagte Rückrufe stehen
        if (($g = Vorgaenge::herkunft((string)$v['id'])) === 'email' || $g === 'kim' || $g === 'aufgelegt') return [$g];
        if (($v['daten']['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung') return ['rezept', 'ueberweisung'];
        $aus = [];
        $typen = ($v['typ'] ?? '') === 'mehrere_anliegen' ? array_map(fn($a) => is_array($a) ? (string)($a['typ'] ?? $a['art'] ?? '') : '', (array)($v['daten']['anliegen_liste'] ?? [])) : [(string)($v['typ'] ?? '')];
        foreach ($typen as $t) $aus[match (true) { in_array($t, ['rezeptbestellung', 'rezept'], true) => 'rezept', in_array($t, ['ueb_req', 'ueberweisung'], true) => 'ueberweisung', default => 'sonstiges' }] = true;
        return array_keys($aus) ?: ['sonstiges'];
    }

    /** Farbe und Marke einer Zeile in der linken Spalte (Bauteil vg-zeile aus core.css). */
    protected static function zeilenArt(array $v, string $ich): array {
        $st = $v['stand'];
        if (($v['ort'] ?? 'offen') !== 'offen') return ['grau', '', ($v['ort'] ?? '') === 'papierkorb' ? 'gelöscht' : 'erledigt'];
        // Antwort auf einen Kurzfragebogen, die noch niemand angesehen hat: vor allem anderen
        if (($kurz = Kurzbogen::neu($st)) !== '') return $kurz === 'warn' ? ['rot', 'err', 'Warnzeichen'] : [$st['dringend'] ? 'rot' : 'blau', 'warn', ['da' => 'Antworten da', 'pruefen' => 'Bogen prüfen', 'fehler' => 'Bogen kam nicht an'][$kurz]];
        if (Kontaktliste::wartet($st)) return ['grau', 'opt', 'Auf der Liste'];
        if (Wiedervorlage::spaeter($st)) return ['grau', '', Wiedervorlage::markeText($st['wv'])];
        // Terminlink ohne Ergebnis: Niemand hat gewählt, oder die SMS kam nicht an. Liegt es beim Arzt, zählt dessen Marke
        if ($st['status'] !== 'ruecksprache' && ($ohne = Kalenderlink::vergeblich($st)) !== '') return $ohne === 'gewaehlt' ? [$st['dringend'] ? 'rot' : 'blau', 'warn', 'hat gewählt'] : ['rot', 'err', $ohne === 'fehler' ? 'unzustellbar' : 'kein Termin'];
        if (Wiedervorlage::faellig($st) && !$st['dringend']) return ['blau', 'warn', ($st['wv']['grund'] ?? '') === 'nicht' && $st['versuch'] !== null ? Vorgaenge::versuchText((int)$st['versuch']['n']) : (Wiedervorlage::GRUND[$st['wv']['grund'] ?? ''] ?? 'Wiedervorlage')];
        $rand = $st['dringend'] ? 'rot' : 'blau';
        // Bei wem die Frage liegt, steht in der zweiten Zeile (wartetBei); die Marke bleibt kurz, damit der Patientenname Platz hat
        if (Vorgaenge::selbst($st) > 0) return [$rand, $st['dringend'] ? 'err' : 'warn', $st['dringend'] ? 'dringend' : ($st['rs']['an'] === $ich ? 'Sie rufen an' : '')];
        if ($st['status'] === 'ruecksprache') return [$rand, $st['dringend'] ? 'err' : 'warn', $st['dringend'] ? 'dringend' : (Rueckfragen::sieht($ich, (string)($st['rs']['an'] ?? '')) ? 'für Sie' : '')];
        // Es geht weiter: Antwort und Zustellfehler stehen vor „dringend“ (der rote Rand bleibt)
        if (is_array($st['mail']['fehler'] ?? null) && empty($st['mail']['fehler']['gesehen'])) return ['rot', 'err', 'unzustellbar'];
        if (($x = Kim::fehler($st)) !== null) return ['rot', 'err', ['unzustellbar' => 'unzustellbar', 'ungeklaert' => 'KIM prüfen'][$x['stand']] ?? 'nicht verschickt'];
        if (Rueckfragen::fuerAlle($st)) return [$rand, 'warn', 'Antwort vom Arzt'];
        if ($st['status'] === 'bearbeitung' && $st['antwort'] !== null && !($st['antwort']['gesehen'] ?? false) && $st['bearbeiter'] === $ich) return [$rand, 'warn', 'Antwort'];
        if ($st['dringend']) return ['rot', 'err', 'dringend'];
        if ($st['status'] === 'bearbeitung') {
            return ['gelb', 'warn', $st['bearbeiter'] === $ich ? 'ich' : ($st['name'] ?: 'in Bearbeitung')];
        }
        if (Vorgaenge::rueckruf($st) > 0) return ['gelb', 'warn', ($v['typ'] ?? '') === 'aufgelegt' ? 'zurückrufen' : 'Rückruf zugesagt'];
        // mehrfach angerufen, ohne jemanden zu erreichen
        if (Vorgaenge::vergeblich($v) > 0) return ['gelb', 'warn', ($n = count($st['anrufe']['k'])) === 1 ? 'hat angerufen' : $n . ' Anrufe'];
        return ['grau', '', ''];   // „Neu“ sagt schon der Reiter; ohne Marke hat der Name Platz
    }

    /** Zweite Zeile der Liste „Beim Arzt“: „bei Dr. Beispiel“ ('' = liegt bei mir selbst). */
    private static function wartetBei(array $st, string $ich): string {
        if ($st['status'] !== 'ruecksprache' || ($st['rs']['an'] ?? '') === $ich) return '';
        return Vorgaenge::selbst($st) > 0 ? self::kurzname((string)$st['rs']['an_name']) . ' ruft selbst an' : 'bei ' . self::kurzname((string)($st['rs']['an_name'] ?? 'Arzt'));
    }

    /**
     * Startseite (Entwurf A): oben der Patient des Anliegens, darunter die Live-Leiste mit Wählen, links die Anliegen (Reiter, Suche, Arten), rechts das gewählte Anliegen
     * mit Zurückrufen, Erledigt, Rücksprache beim Arzt, passenden Patienten aus dem T2med-Telefonverzeichnis, Aufnahmen und Kommentaren.
     * $c: csrf, ich, admin, waehlen, mein, mein_name, sms, status, nur_ruecksprache, aerzte, patienten (null = kein Recht), verzeichnis, suche.
     */
    public static function start(array $liste, string $bereich, array $anzahl, ?array $auswahl, array $c, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $nur = (bool)($c['nur_ruecksprache'] ?? false);
        $gewollt = (bool)($c['offen'] ?? true) || is_array($c['aufschreiben'] ?? null);   // am Handy: Liste oder – nach einem Klick – das Anliegen
        self::$entwurf = is_array($c['entwurf'] ?? null) ? $c['entwurf'] : null;
        // Wo die Bestätigung steht: über dem nächsten Anliegen (danach), in der Liste (liste), bei einer Antwort ganz oben mit „Rückgängig“ – sonst bringt core.js sie zum Knopf
        $ort = $meldung !== null ? (string)($c['meldung_ort'] ?? '') : '';
        $fest = $ort !== '' ? $meldung : null;
        if ($ort !== '') $meldung = null;
        // Zuerst das Anliegen bauen: seine Patientenkarte steht als Kopf der Seite über Leiste und Liste (pk-platz)
        // Nach „Erledigt“ folgt das nächste Anliegen der Liste, am Ende das vorige
        $ids = array_column($liste, 'id');
        $i = $auswahl !== null ? array_search($auswahl['id'], $ids, true) : false;
        self::$naechstes = $i === false || is_array($c['aufschreiben'] ?? null) ? '' : (string)($ids[$i + 1] ?? $ids[$i - 1] ?? '');
        self::$kopfKarte = '';
        $detail = is_array($c['aufschreiben'] ?? null) ? self::aufschreiben((array)$c['aufschreiben'], $c)
            : ($auswahl !== null ? self::anliegen($auswahl, $bereich, $c) : '<section class="card"><p class="leerstand">' . ($liste ? 'Links ein Anliegen wählen.' : 'Hier erscheint das gewählte Anliegen.') . '</p></section>');
        // Wer Patienten sieht, hat den Kopf immer an derselben Stelle: ohne Anliegen oder Patient die leere Karte
        if (self::$kopfKarte === '' && array_key_exists('patienten', $c)) self::$kopfKarte = is_array($c['aufschreiben'] ?? null) ? self::leereKarte('Kein Patient gewählt', 'Den Patienten unten im Formular eintragen.')
            : ($auswahl !== null ? self::leereKarte('Kein Patient', 'Zu diesem Anliegen gehört kein Patient.') : self::leereKarte('Kein Anliegen gewählt', $liste ? 'Links ein Anliegen wählen.' : ''));
        $o = '<div class="tf"' . ($nur ? '' : ' id="tf-vorgaenge"') . ' data-anzahl="' . $b . '/vorgaenge/anzahl" data-neu="' . (int)($anzahl['neu'] ?? 0) . '">' . self::kopfzeile('/') . self::meldungen($meldung, $fehler) . self::$kopfKarte . ($ort === 'oben' ? self::rueckgaengig((string)$fest, $c) : '') . self::bestaetigung((string)($c['hinweis_oben'] ?? ''))
            . ($nur ? '' : '<p class="tf-neu-hinweis" hidden role="status"><strong>Neues Anliegen eingegangen.</strong> <a href="' . $b . '/?bereich=neu">Jetzt anzeigen</a></p>' . (($weg = Ki::ausfallText(tf_modul())) !== '' ? '<p class="tf-ki-vor muted" id="tf-ki-aus" role="status">' . self::sym('uhr') . ' ' . $h($weg) . (self::$admin ? ' ' . tf_modul()->ziel('ki', '', 'KI-Verbindung prüfen') : '') . '</p>' : '')) . self::liveLeiste($c) . FertigAnsicht::rueckrufe((array)($c['rueckrufe'] ?? []), (string)$c['csrf'], (bool)($c['waehlen'] ?? false)) . '<div class="tf-arbeit tf-zwei' . ($gewollt && ($auswahl !== null || is_array($c['aufschreiben'] ?? null)) ? ' offen' : '') . '">';
        // Linke Spalte
        $o .= '<aside class="vg-spalte tf-spalte"><div class="vg-kopf"><h2>Anliegen</h2><span class="vg-kopf-knoepfe">' . ($nur ? '' : '<a class="ib haupt" href="' . $b . '/?bereich=neu&amp;neu=1" title="Anliegen selbst aufschreiben" aria-label="Anliegen selbst aufschreiben" data-tasten-neu>' . self::sym('plus') . '</a>') . '<a class="ib" href="' . $b . '/?bereich=' . $h($bereich) . ($gewollt && $auswahl !== null ? '&amp;id=' . $h((string)$auswahl['id']) : '') . '" title="Liste aktualisieren" aria-label="Liste aktualisieren">'
            . self::symbol('dreh') . '</a></span></div><nav class="vg-reiter" aria-label="Bereiche">';
        foreach (self::REITER as $k) {
            if ($nur && $k !== 'ruecksprache') continue;
            $n = (int)($anzahl[$k] ?? 0);
            $o .= '<a class="vg-tab' . ($bereich === $k ? ' on' : '') . '" href="' . $b . '/?bereich=' . $k . '"' . ($bereich === $k ? ' aria-current="page"' : '') . '>' . $h(Vorgaenge::BEREICHE[$k])
                . ($n > 0 || $k === 'neu' ? '<span class="n">' . $n . '</span>' : '') . '</a>';
        }
        $o .= '</nav>';
        if (!$nur) {
            // Ablage: Erledigt, Papierkorb und Spam brauchen keinen Reiter (sie sind keine Arbeit), aber einen Klick
            $ablage = [];
            foreach (self::ABLAGE as $x) $ablage[] = '<a href="' . $b . '/?bereich=' . $x . '"' . ($bereich === $x ? ' aria-current="page"' : '') . '>' . $h(Vorgaenge::BEREICHE[$x]) . "\u{a0}" . '<span class="n">' . (int)($anzahl[$x] ?? 0) . '</span></a>';
            $o .= '<p class="vg-ablage tf-ablage">Ablage: ' . implode('<span>·</span>', $ablage) . '</p>';
        }
        $o .= '<input type="search" id="tf-blasen" placeholder="Anliegen suchen" title="Sucht nach Name, Nummer, Art, E-Mail- und KIM-Adresse und Betreff" aria-label="Anliegen durchsuchen" value="' . $h((string)($c['suche'] ?? '')) . '">';
        // Filterblasen (Wunsch des Nutzers 20.12.2026): Rezepte, Überweisungen, Sonstiges und E-Mail zum An- und Abwählen (app.js merkt die Wahl im Browser)
        $gruppen = [];
        foreach ($liste as $v) foreach (self::gruppen($v) as $g) $gruppen[$g] = ($gruppen[$g] ?? 0) + 1;
        if (count($gruppen) > 1) {
            $o .= '<div class="vg-chips tf-blasen" role="group" aria-label="Anliegen filtern">';
            foreach (self::GRUPPEN as $g => [$titel]) if (isset($gruppen[$g])) $o .= '<button type="button" class="vg-chip on" data-gruppe="' . $g . '" aria-pressed="true" title="' . $h($titel) . ' ein- oder ausblenden">'
                . self::sym('haken') . $h($titel) . ' <span class="n">' . $gruppen[$g] . '</span></button>';
            $o .= '</div><p class="tf-blasen-weg" id="tf-blasen-weg" role="status" hidden><span></span> · <button type="button" class="link">Alle zeigen</button></p>';
        }
        if ($ort === 'liste') $o .= self::bestaetigung($fest, ' tf-in-liste');
        // Eine Kollegin fehlt heute: ihre angefangenen Anliegen mit einem Klick übernehmen (nie mit Grund)
        if (!$nur && in_array($bereich, ['neu', 'bearbeitung'], true)) foreach ((array)($c['verwaist'] ?? []) as $login => $w) {
            $o .= '<form method="post" action="' . $b . '/?bereich=' . $h($bereich) . '" class="tf-fehlt-heute" id="' . $h(Vorgaenge::anker((string)$login)) . '"><input type="hidden" name="praxisherz-csrf" value="' . $h((string)$c['csrf']) . '"><input type="hidden" name="aktion" value="vorgang-alle-uebernehmen">'
                . '<input type="hidden" name="von" value="' . $h((string)$login) . '"><span><strong>' . $h((string)$w['name']) . '</strong> fehlt heute: ' . (int)$w['n'] . ' Anliegen</span><button class="small secondary" type="submit">Ich übernehme</button></form>';
        }
        $o .= '<div class="vg-liste" id="tf-liste" data-live="' . $b . '/vorgaenge/live" data-bereich="' . $h($bereich) . '" data-marke="' . $h((string)($c['marke'] ?? '')) . '" data-id="' . ($gewollt && $auswahl !== null && !is_array($c['aufschreiben'] ?? null) ? $h((string)$auswahl['id']) : '') . '" data-offen="' . (($c['angeklickt'] ?? false) === true ? '1' : '') . '">'
            . self::zeilen($liste, $bereich, is_array($c['aufschreiben'] ?? null) ? '' : (string)($auswahl['id'] ?? ''), $c) . '</div>';
        $mehr = count($liste) >= Vorgaenge::ZEIGEN ? ' Gezeigt werden die letzten ' . number_format(Vorgaenge::ZEIGEN, 0, ',', '.') . '; Älteres steht in der Übersicht des Patienten.' : '';
        if ($bereich === 'erledigt') $o .= '<p class="vg-leer">' . $h(Vorgaenge::fristSatz('erledigt', 'Erledigte Anliegen werden {frist} nach dem Erledigen gelöscht.', 'Erledigte Anliegen werden nicht gelöscht.')) . $mehr . '</p>';
        if ($bereich === 'papierkorb') $o .= '<p class="vg-leer">' . $h(Vorgaenge::fristSatz('papierkorb', 'Gelöschte Anliegen bleiben hier {frist} und lassen sich wiederherstellen.', 'Gelöschte Anliegen bleiben hier und lassen sich wiederherstellen.')) . $mehr . '</p>';
        $o .= '</aside><div class="tf-detail" id="tf-detail"><a class="tf-zurueck" href="' . $b . '/?bereich=' . $h($bereich) . '">' . self::sym('zurueck') . 'Zur Liste</a>' . ($ort === 'danach' ? self::bestaetigung($fest) : '') . self::bestaetigung((string)($c['inzwischen'] ?? ''), ' tf-inzwischen');
        return $o . $detail . '</div></div>' . (is_array($c['aufschreiben'] ?? null) ? '' : self::listeUebrig((array)($c['uebrig'] ?? []))) . '</div>';
    }

    /** Zeilen der Liste links; auch allein für die Aktualisierung ohne Neuladen (/vorgaenge/live). $gewaehlt = offenes Anliegen; $c: ich, namen, gerade, nur_ruecksprache. */
    public static function zeilen(array $liste, string $bereich, string $gewaehlt, array $c): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $o = '';
        if (!$liste) $o .= '<p class="vg-leer">' . (['neu' => 'Keine neuen Anliegen.', 'bearbeitung' => 'Niemand bearbeitet gerade ein Anliegen.', 'ruecksprache' => 'Kein Anliegen liegt beim Arzt.', 'spaeter' => 'Nichts auf Wiedervorlage oder auf einer Liste.', 'spam' => 'Kein Spam.',
            'erledigt' => 'Keine erledigten Anliegen.', 'papierkorb' => 'Der Papierkorb ist leer.'][$bereich] ?? 'Keine Anliegen.') . '</p>';
        foreach ($liste as $v) {
            [$farbe, $marke, $text] = self::zeilenArt($v, (string)($c['ich'] ?? ''));
            if (($c['nur_ruecksprache'] ?? false) && $text === 'für Sie') $text = '';   // wer nur Rückfragen beantwortet, sieht ohnehin nur eigene
            $typ = Vorgaenge::typText($v);
            $name = self::listenname($v, (string)($c['namen'][(string)$v['id']] ?? ''));
            $teile = explode(', ', $name, 2);       // gesucht wird nach beiden Reihenfolgen: „mustermann, max“ und „max mustermann“
            $nummer = self::wert($v['daten']['telefon'] ?? '') ?: self::wert($v['daten']['id'] ?? '');
            $suche = mb_strtolower($name . ' ' . (isset($teile[1]) ? $teile[1] . ' ' . $teile[0] . ' ' : '') . $nummer . ' ' . preg_replace('/\D/', '', $nummer) . ' ' . $typ . ' ' . self::wert($v['daten']['email'] ?? '') . ' ' . self::wert($v['daten']['kim'] ?? '') . ' ' . self::wert($v['daten']['absender'] ?? '') . ' ' . self::wert($v['daten']['betreff'] ?? ''));
            $aktiv = $gewaehlt !== '' && $gewaehlt === $v['id'];
            // wer im Team schon etwas dazugeschrieben hat (höchstens zwei Namen)
            $leute = array_values(array_unique(array_filter(array_map(fn($x) => in_array($x['art'] ?? '', ['tat', ...Vorgaenge::TECHNISCH], true) ? '' : trim((string)($x['name'] ?? '')), (array)($v['kommentare'] ?? [])))));
            $wer = implode(', ', array_slice($leute, 0, 2)) . (count($leute) > 2 ? ' …' : '');
            // wer gerade dran ist, sonst der letzte Rückruf von hier aus („zuletzt 10:12 Anna“)
            $g = $c['gerade'][(string)$v['id']] ?? null;
            $dran = is_array($g) ? '<span class="tf-zeile-gerade' . ($g['ruft'] ? ' ruft' : '') . '">' . ($g['ruft'] ? self::sym('anruf') : '') . $h($g['text']) . '</span>' : (($v['stand']['rief'] ?? null) !== null && ($v['ort'] ?? 'offen') === 'offen' ? 'zuletzt ' . $h(self::wannKurz((int)$v['stand']['rief']['zeit']) . ' ' . Gerade::rufname((string)$v['stand']['rief']['name'])) : '');
            $grund = Wiedervorlage::spaeter($v['stand']) && ($v['stand']['wv']['grund'] ?? '') !== '' ? Wiedervorlage::GRUND[$v['stand']['wv']['grund']] ?? '' : '';
            // Dringendes behält seine rote Marke; wie oft es schon versucht wurde, steht dann in der zweiten Zeile
            if ($v['stand']['dringend'] && ($v['stand']['wv']['grund'] ?? '') === 'nicht' && $v['stand']['versuch'] !== null && Wiedervorlage::faellig($v['stand'])) $grund = Vorgaenge::versuchText((int)$v['stand']['versuch']['n']);
            $o .= '<a class="vg-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" data-art="' . $h($typ) . '" data-quelle="' . Vorgaenge::herkunft((string)$v['id']) . '" data-gruppe="' . implode(' ', self::gruppen($v)) . '" data-suche="' . $h($suche) . '"'
                . ($aktiv ? ' aria-current="true"' : '') . '><span class="vg-zeile-kopf"><span class="tf-zeile-text"><strong>' . $h($name) . '</strong><small>' . $h($typ . ' · ' . self::kurzzeit((string)$v['zeit']) . (($bei = self::wartetBei($v['stand'], (string)($c['ich'] ?? ''))) !== '' ? ' · ' . $bei : '') . ($grund !== '' ? ' · ' . $grund : ''))
                . ($dran !== '' ? ' · ' . $dran : '')
                . ($wer !== '' ? ' · <span class="tf-zeile-wer" title="hat schon kommentiert">' . $h($wer) . '</span>' : '') . '</small></span>' . ($text !== '' ? '<span class="tag ' . $marke . '">' . $h($text) . '</span>' : '') . '</span></a>';
        }
        $o .= '<p class="leerstand" id="tf-blasen-leer" hidden>Nichts gefunden.</p>';
        return $o;
    }

    /** Uhrzeit von heute allein („10:12“), sonst „gestern 10:12“. */
    public static function wannKurz(int $zeit): string { return date('Y-m-d', $zeit) === date('Y-m-d') ? date('H:i', $zeit) : self::wann($zeit); }

    /**
     * Live-Leiste (Entwurf A „Telefon“, auf „Anliegen“ und „Anrufe“ gleich): Mein Telefon, „Ich nehme Anrufe an“ (Warteschlange an/ab), Wartende und
     * ein breites Feld zum Suchen und Anrufen. $ziel = Seite, an die die Formulare gehen; $c['hier'] = geprüfter Zusatz dieser Adresse (?bereich=…&id=…&waehlen=…).
     */
    protected static function liveLeiste(array $c, string $ziel = '/'): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $ziel .= (string)($c['hier'] ?? '');   // gewählter Reiter, offenes Anliegen und die Nummer aus einem anderen Modul bleiben nach dem Speichern stehen
        $mein = (string)($c['mein'] ?? '');
        $waehlen = (bool)($c['waehlen'] ?? false);
        $o = '<div class="tf-leiste-live" data-meldung-hier aria-label="Telefon jetzt">';
        if ($waehlen || ($c['anrufe'] ?? false) || ($c['darf_schlange'] ?? false)) {
            // „Mein Telefon“ klappt als kleines Feld unter der Leiste auf (auch mit dem Recht „warteschlange“ allein)
            $o .= '<details id="mein-telefon" class="tf-mein-wahl tf-leiste-mein' . ($mein === '' ? ' fehlt' : '') . '"><summary>' . self::sym('person') . ($mein !== '' ? '<span class="tf-mein-wort">Mein Telefon:</span> <strong>' . $h((string)($c['mein_name'] ?? $mein)) . '</strong>'
                : ($waehlen ? 'Telefon auswählen, um anzurufen' : 'Mein Telefon auswählen')) . self::sym('runter') . '</summary><div class="tf-leiste-pop">'
                . self::meinTelefon((array)($c['cfg'] ?? []), (string)$c['csrf'], $mein, $c['platz'] ?? null, (string)($c['platz_telefon'] ?? ''), $ziel)
                . ($waehlen ? '<small class="muted">Beim Anrufen klingelt zuerst dieses Telefon; nach dem Abheben wird die Nummer gewählt.</small>' : '') . '</div></details>';
        }
        $o .= self::schlangeKnopf((string)$c['csrf'], $mein, (string)($c['schlange'] ?? ''), $ziel)
            . '<span id="tf-leiste-stand" data-quelle="' . $b . '/leiste">' . self::leisteStand((array)($c['status'] ?? [])) . '</span>';
        $vor = (string)($c['nummer_vor'] ?? '');
        if (self::$patienten) $o .= self::suchfeld($waehlen && $mein !== '', $vor);
        elseif ($waehlen && $mein !== '') {
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-waehlfeld"><input type="hidden" name="praxisherz-csrf" value="' . $h((string)$c['csrf']) . '"><input type="hidden" name="aktion" value="anrufen">'
                . '<input name="nummer" inputmode="tel" maxlength="30" required placeholder="Nummer anrufen" aria-label="Nummer" value="' . $h($vor) . '">'
                . '<button class="primary" type="submit" title="Anrufen" aria-label="Anrufen">' . self::symbol('/anrufe') . '</button></form>';
        } elseif ($vor !== '') $o .= '<span class="tf-l-teil">Nummer: ' . $h($vor) . '</span>';
        return $o . '</div>';
    }

    /** Symbol und Farbe je Art des Anliegens (Liste links und Kopf des Anliegens): Rezept, Überweisung, Termin, Rückruf, Sonstiges. */
    public const ART_SYMBOL = ['rezeptbestellung' => ['tablette', 'rz'], 'ueb_req' => ['arztpraxis', 'ue'], 'termin' => ['kalender', 'tm'], 'rueckruf_details' => ['anruf', 'rr'],
        'rueckruf_tel_grund' => ['anruf', 'rr'], 'sonstiges' => ['notiz', 'an'], 'email' => ['mail', 'an'], 'kim' => ['mail', 'an'], 'sms' => ['sms', 'an'], 'mehrere_anliegen' => ['liste', 'an'], 'aufgelegt' => ['anruf', 'rr'], 'kienzlefon_error' => ['warnung', 'rr']];
    protected static function artSymbol(array $v): string {
        $arten = self::erkannteArten($v);
        if (count($arten) > 1) {
            // Mehrere erkannte Anliegen (z. B. Rezept und Überweisung): Mischsymbol mit bis zu drei kleinen Zeichen (Wunsch des Nutzers 19.12.2026)
            $innen = '';
            foreach (array_slice($arten, 0, 3) as $t) {
                [$sym, $klasse] = self::ART_SYMBOL[$t];
                $innen .= '<span class="tf-art-teil tf-art-' . $klasse . '">' . self::sym($sym) . '</span>';
            }
            return '<span class="tf-art tf-art-mix" aria-hidden="true">' . $innen . '</span>';
        }
        [$sym, $klasse] = $arten ? self::ART_SYMBOL[$arten[0]] : (self::ART_SYMBOL[(string)($v['typ'] ?? '')] ?? ['notiz', 'an']);
        return '<span class="tf-art tf-art-' . $klasse . '" aria-hidden="true">' . self::sym($sym) . '</span>';
    }

    /**
     * Erkannte Arten eines Anliegens (rezeptbestellung, ueb_req, termin, rueckruf_details): aus der Art laut Telefonmenü, den Teilanliegen,
     * den Feldern (Medikamente → Rezept, Fachrichtung → Überweisung) und dem Anfang der KI-Zusammenfassung. Leer = unbekannt.
     */
    public static function erkannteArten(array $v): array {
        $typ = (string)($v['typ'] ?? '');
        $d = is_array($v['daten'] ?? null) ? $v['daten'] : [];
        $arten = [];
        $dazu = static function (string $t) use (&$arten): void { if (isset(self::ART_SYMBOL[$t]) && !in_array($t, $arten, true)) $arten[] = $t; };
        if (in_array($typ, ['rezeptbestellung', 'ueb_req', 'termin', 'rueckruf_details', 'rueckruf_tel_grund', 'aufgelegt'], true)) $dazu($typ === 'rueckruf_tel_grund' ? 'rueckruf_details' : $typ);
        foreach ((array)($d['anliegen_liste'] ?? []) as $a) if (is_array($a)) $dazu((string)($a['typ'] ?? ''));
        $voll = static fn($x): bool => is_scalar($x) && !in_array(trim((string)$x), ['', 'unbekannt'], true);
        if ($voll($d['medikamente'] ?? null)) $dazu('rezeptbestellung');
        if ($voll($d['fachrichtung'] ?? null)) $dazu('ueb_req');
        // KI-Zusammenfassung: „Rezept …“, „Überweisung …“, „Termin …“ (die Anweisung verlangt die Art); nur die ersten zwei Sätze
        $ki = Akte::kiKommentar($v, 'ki');
        if ($ki !== null) {
            $anfang = mb_strtolower(implode(' ', array_slice(preg_split('/(?<=[.!?])\s+/u', Ki::ohneMarkdown((string)$ki['text'])) ?: [], 0, 2)));
            if (preg_match('/\brezept/u', $anfang)) $dazu('rezeptbestellung');
            if (preg_match('/überweisung/u', $anfang)) $dazu('ueb_req');
            if (preg_match('/\btermin/u', $anfang)) $dazu('termin');
            if (!$arten && preg_match('/rückruf/u', $anfang)) $dazu('rueckruf_details');
        }
        // Einfacher Ablauf (Taste 1) ohne KI-Zusammenfassung: Rezept; nennt der Text eine Überweisung, diese dazu bzw. allein
        if (!$arten && str_contains(Vorgaenge::typText($v), 'Rezept')) {
            $text = Vorgaenge::freierText($v);
            if (!Antworttexte::nurUeberweisung($text)) $dazu('rezeptbestellung');
            if (Antworttexte::nenntUeberweisung($text)) $dazu('ueb_req');
        }
        return $arten;
    }

    /**
     * Wiedervorlage (Entwurf B): großer Teil = ein Klick auf den nächsten Praxistag an das zuletzt gewählte Ziel, Pfeil = Auswahl (wann, für wen, Notiz).
     * $wv: vorschlaege [{tag, text}], plaetze [{id, name}], wahl, personen [{login, name}], ich.
     */
    protected static function wvKnopf(array $wv, \Closure $formular): string {
        $h = 'tf_h';
        $vor = (array)($wv['vorschlaege'] ?? []);
        if (!$vor) return '';
        $wahl = (string)($wv['wahl'] ?? '');
        $ziele = ['' => 'Alle'];
        foreach ((array)($wv['plaetze'] ?? []) as $p) $ziele['p:' . (int)$p['id']] = (string)$p['name'];
        $ziele['u:' . (string)($wv['ich'] ?? '')] = 'Nur ich';
        if (!isset($ziele[$wahl])) $wahl = '';
        $erster = (string)$vor[0]['tag'];
        // Knopf „Wieder vorlegen“: links ein Klick auf den nächsten Praxistag, rechts am Pfeil Tag, Ziel und Notiz
        $o = '<div class="tf-wv">' . $formular('vorgang-wv', '<button class="secondary mit-icon tf-wv-haupt" type="submit" title="' . $h(Wiedervorlage::knopfText($erster) . ', für: ' . $ziele[$wahl] . ' – anderer Tag über den Pfeil') . '">'
            . self::sym('kalender') . 'Wieder vorlegen <small>' . $h(Wiedervorlage::tagText($erster)) . '</small></button>', 'tf-wv-form', ['tag' => $erster, 'fuer' => $wahl]);
        $chips = '';
        foreach ($vor as $i => $x) $chips .= '<label class="tf-wvchip"><input type="radio" name="wann" value="' . $h((string)$x['tag']) . '"' . ($i === 0 ? ' checked' : '') . '><span>' . $h((string)$x['text']) . '</span></label>';
        $chips .= '<label class="tf-wvchip tf-wvchip-datum"><input type="radio" name="wann" value="datum"><span>Datum</span><input type="date" name="datum" min="' . $h(date('Y-m-d', strtotime(Wiedervorlage::heute() . ' +1 day'))) . '" aria-label="Datum der Wiedervorlage"></label>';
        $fuer = '';
        foreach ($ziele as $w => $text) $fuer .= '<label class="tf-wvchip"><input type="radio" name="fuer" value="' . $h($w) . '"' . ($w === $wahl ? ' checked' : '') . '><span>' . $h($text) . '</span></label>';
        $personen = '';
        foreach ((array)($wv['personen'] ?? []) as $p) if ((string)$p['login'] !== (string)($wv['ich'] ?? '')) $personen .= '<option value="' . $h((string)$p['login']) . '">' . $h((string)$p['name']) . '</option>';
        if ($personen !== '') $fuer .= '<label class="tf-wvchip tf-wvchip-person"><input type="radio" name="fuer" value="person"><span>Person</span><select name="person" aria-label="Person">' . $personen . '</select></label>';
        $o .= '<details class="tf-wv-mehr"><summary class="ib" title="Wann und für wen wählen" aria-label="Wiedervorlage: wann und für wen wählen">' . self::sym('runter') . '</summary><div class="tf-wv-pop">'
            . $formular('vorgang-wv', '<fieldset><legend>Wann</legend><div class="tf-wvchips">' . $chips . '</div></fieldset>'
                . '<fieldset><legend>Für</legend><div class="tf-wvchips">' . $fuer . '</div></fieldset>'
                . '<label class="tf-wv-notiz">Notiz (freiwillig)<input type="text" name="notiz" maxlength="' . Wiedervorlage::NOTIZ_MAX . '" placeholder="z. B. Mo nicht erreicht, nochmal anrufen"></label>'
                . '<button class="primary mit-icon" type="submit">' . self::sym('kalender') . 'Wieder vorlegen</button>', 'tf-wv-auswahl')
            . '<p class="muted tf-wv-klein">Geschlossene Tage und Wochenenden ohne Sprechzeiten werden übersprungen. Bis zum Tag steht das Anliegen unter „Später“.</p></div></details></div>';
        return $o;
    }

    /** Hinweis oben im Anliegen: wann, für wen, von wem; mit „Aufheben“. */
    protected static function wvHinweis(array $wv, ?\Closure $formular): string {
        $h = 'tf_h';
        $tag = (string)$wv['tag'];
        $dran = Wiedervorlage::faellig(['wv' => $wv]);
        $text = $dran && $tag < Wiedervorlage::heute() ? 'Wiedervorlage seit ' . Wiedervorlage::tagText($tag) : 'Wiedervorlage ' . Wiedervorlage::wannText($wv);
        if (($wv['grund'] ?? '') !== '') $text .= ' – ' . (Wiedervorlage::GRUND[$wv['grund']] ?? '');
        return '<div class="tf-wv-hinweis' . ($dran ? ' dran' : '') . '">' . self::sym('kalender') . '<span><strong>' . $h($text) . '</strong>'
            . ((string)($wv['fuer_name'] ?? '') !== '' ? ' · für ' . $h((string)$wv['fuer_name']) : ' · für alle') . ' <span class="muted">(von ' . $h((string)($wv['von_name'] ?? '')) . ')</span></span>'
            . ($formular ? $formular('vorgang-wv-weg', '<button class="small secondary" type="submit">' . ($dran ? 'Wiedervorlage beenden' : 'Aufheben') . '</button>', 'tf-inline') : '') . '</div>';
    }

    /**
     * Liste „Für den nächsten Kontakt“ (Knopf „Auf die Liste“ neben „Erledigt“): wartet das Anliegen dort, steht hier „Zurückholen“; hat es etwas Neues nach
     * vorn geholt, lässt es sich wieder zurücklegen. app.js zeigt die erste Zeile gleich nach „Auf die Liste“ und nimmt beim Zurückholen den Punkt von der Liste.
     * $ohnePatient: Gerade ist niemand zugeordnet, der Punkt steht also bei dem Patienten, der es vorher war.
     */
    protected static function listeHinweis(array $st, \Closure $formular, bool $ohnePatient = false): string {
        $wo = static fn(string $text): string => '<strong data-tf-liste-wo>' . ($ohnePatient ? 'Steht auf der Liste des früher zugeordneten Patienten' : $text) . '</strong>';
        $wartet = Kontaktliste::wartet($st);
        $o = '<div class="tf-wv-hinweis" data-tf-liste="' . (Kontaktliste::drauf($st) ? 'offen' : '') . '"' . ($wartet ? '' : ' hidden') . '>' . self::sym('liste') . '<span>' . $wo('Auf der Liste für den nächsten Kontakt') . '<small>Wartet unter „Später“, bis der Punkt abgehakt ist.</small></span>'
            . $formular('vorgang-liste-zurueck', '<button class="small secondary" type="submit">Zurückholen</button>', 'tf-inline') . '</div>';
        if (!$wartet && Kontaktliste::drauf($st) && $st['status'] !== 'ruecksprache') $o .= '<div class="tf-wv-hinweis dran" data-tf-liste-vorn>' . self::sym('liste') . '<span>' . $wo('Steht noch auf der Liste für den nächsten Kontakt') . '</span>'
            . $formular('vorgang-liste-bleibt', '<button class="small secondary" type="submit">Nach „Später“ legen</button>', 'tf-inline') . '</div>';
        return $o;
    }

    /** Hier erledigt oder gelöscht, der Punkt steht aber noch auf der Liste (Kontaktliste::uebrig): app.js nimmt ihn still weg. @param list<string> $ids */
    protected static function listeUebrig(array $ids): string {
        return $ids ? '<div id="tf-liste-uebrig" data-ids="' . tf_h(implode(' ', $ids)) . '" data-csrf="' . tf_h(self::$csrf) . '" hidden></div>' : '';
    }

    /** Kann dieses Anliegen auf die Liste? Nur am offenen; $darf = Recht, Patienten zu sehen und zu wählen. */
    private static function listeGeht(array $v, bool $darf): bool { return $darf && ($v['ort'] ?? 'offen') === 'offen' && !isset($v['fehler']) && !Vorgaenge::istSpam((string)$v['id'], $v['stand']); }

    /** „Auf die Liste“ neben „Erledigt“: das Anliegen wartet auf den nächsten Kontakt. Erscheint, sobald die Patientenkarte die Liste kennt (app.js). */
    private static function listeKnopf(array $v): string {
        return '<button type="button" class="secondary mit-icon" data-tf-auf-liste="' . tf_h(self::listeText($v)) . '" data-woher="' . tf_h(self::listeWoher($v)) . '" title="Für den nächsten Kontakt; das Anliegen wartet so lange unter „Später“"'
            . (($v['stand']['dringend'] ?? false) === true ? ' data-frage="Dringend. Trotzdem erst beim nächsten Kontakt?"' : '') . ' hidden>' . self::sym('liste') . 'Auf die Liste</button>';
    }

    /** Was jede Patientenkarte dieses Moduls sagt: wer, woher, zu welchem Anliegen. */
    private static function karteAngaben(array $v, array $p): array {
        $nr = ltrim((string)$p['nummer'], '0');
        return ['nachname' => (string)$p['nachname'], 'vorname' => (string)$p['vorname'], 'quelle' => 'telefonbuch', 'nummer' => $nr, 'modul' => 'telefon', 'csrf' => self::$csrf, 'vorgang' => (string)($v['id'] ?? ''), 'klasse' => 'tf-pk',
            'info' => implode(' · ', array_filter([$p['geburt'] !== '' ? 'geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '', $nr !== '' ? 'Nr. ' . $nr : '']))];
    }

    /** Nächstes Anliegen der Liste: geht mit jedem Knopf mit, damit es sich nach „Erledigt“ öffnet (app.js setzt das nächste sichtbare). */
    private static string $naechstes = '';
    /** Patientenkarte des Anliegens (anliegen), die start() als Kopf der Seite zeigt. */
    private static string $kopfKarte = '';
    protected static function naechstesFeld(): string { return self::$naechstes === '' ? '' : '<input type="hidden" name="naechstes" value="' . tf_h(self::$naechstes) . '">'; }

    /** Eben beantwortete Rückfrage: was an wen ging und gleich daneben „Rückgängig“; steht über Liste und Anliegen, also auch am Handy im Bild. */
    protected static function rueckgaengig(string $text, array $c): string {
        if (is_array($c['link_rueck'] ?? null)) return '<div class="notice tf-rueck" role="status"><span>' . tf_h($text) . '</span>' . ($c['link_rueck']['rest'] <= 0 ? '' : FertigAnsicht::linkZurueck($c['link_rueck']['id'], $c['link_rueck']['vorgang'], (string)$c['csrf'],
            '<button class="small secondary mit-icon" type="submit">' . self::symbol('zurueck') . 'Rückgängig</button>', '', $c['link_rueck']['rest'])) . '</div>';
        if (is_array($c['termin_rueck'] ?? null)) return self::terminZurueck($text, $c['termin_rueck'], (string)$c['csrf']);
        if (is_array($c['abschluss'] ?? null)) return self::abschlussZurueck($text, $c['abschluss'], (string)$c['csrf']);
        if (is_array($c['senden'] ?? null)) return self::sendenZurueck($text, $c['senden'], (string)$c['csrf']);
        $id = (string)($c['rueckgaengig'] ?? '');
        return '<div class="notice tf-rueck" role="status"><span>' . tf_h($text) . '</span>' . ($id === '' ? '' : '<form method="post" action="' . tf_h(tf_basis()) . '/?bereich=ruecksprache&amp;id=' . tf_h($id) . '" data-tf-rueck="' . Rueckfragen::RUECK_FRIST . '"><input type="hidden" name="praxisherz-csrf" value="' . tf_h((string)$c['csrf']) . '">'
            . '<input type="hidden" name="aktion" value="vorgang-zurueck-weg"><input type="hidden" name="id" value="' . tf_h($id) . '"><button class="small secondary mit-icon" type="submit" title="Antwort zurücknehmen">' . self::symbol('zurueck') . 'Rückgängig</button></form>') . '</div>';
    }

    /**
     * Eben verschickte SMS oder E-Mail: Bestätigung und ein paar Sekunden „Rückgängig“ (core.js zählt am Knopf herunter und nimmt ihn dann weg, der
     * Satz bleibt). $s: job, rest, id ('' = Seite „SMS“) und die Eingaben an, an_frei, von, text – sie stehen nach dem Zurücknehmen wieder im Feld.
     */
    protected static function sendenZurueck(string $text, array $s, string $csrf): string {
        if ((int)$s['rest'] <= 0) $text = str_replace('wird gleich verschickt', 'wird verschickt', $text);   // der Akteneintrag hat lange gedauert
        $o = '<div class="notice tf-rueck" role="status"><span>' . tf_h($text) . '</span>';
        if ((int)$s['rest'] <= 0) return $o . '</div>';
        $id = (string)$s['id'];
        $nr = is_string($_GET['nr'] ?? null) && preg_match('/^[0-9]{1,12}$/D', $_GET['nr']) ? '?nr=' . $_GET['nr'] : '';
        $o .= '<form method="post" action="' . tf_h(tf_basis() . ($id !== '' ? '/?id=' . rawurlencode($id) : '/sms' . $nr)) . '" data-nicht-merken data-rueck="' . (int)$s['rest'] . '">';
        foreach (['praxisherz-csrf' => $csrf, 'aktion' => $id !== '' ? 'vorgang-senden-zurueck' : 'sms-zurueck', 'id' => $id, 'kennung' => $s['job'], 'an' => $s['an'], 'an_frei' => $s['an_frei'], 'von' => $s['von'], 'text' => $s['text']] as $f => $w) {
            $o .= '<input type="hidden" name="' . $f . '" value="' . tf_h((string)$w) . '">';
        }
        return $o . '<button class="small secondary mit-icon" type="submit" title="Nicht verschicken">' . self::symbol('zurueck') . 'Rückgängig</button></form></div>';
    }

    /** Eben am Anliegen vergebener Termin: „Rückgängig“ fragt zuerst den Kalender (app.js), dann öffnet dieses Formular das Anliegen wieder. $t: id, termin, rest. */
    private static function terminZurueck(string $text, array $t, string $csrf): string {
        return '<div class="notice tf-rueck" role="status"><span>' . tf_h($text) . '</span>' . ((int)$t['rest'] <= 0 ? '' : '<form method="post" action="' . tf_h(tf_basis() . '/?id=' . rawurlencode((string)$t['id'])) . '" data-nicht-merken data-rueck="' . (int)$t['rest'] . '" data-tf-termin-zurueck="' . (int)$t['termin'] . '">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="vorgang-termin-zurueck"><input type="hidden" name="id" value="' . tf_h((string)$t['id']) . '">'
            . '<button class="small secondary mit-icon" type="submit">' . self::symbol('zurueck') . 'Rückgängig</button></form>') . '</div>';
    }

    /** Eben erledigt, in den Papierkorb gelegt oder „Nicht erreicht“: „Erledigt: Max Mustermann, Rezept“ mit „Rückgängig“. $a: id, kennung, rest. */
    protected static function abschlussZurueck(string $text, array $a, string $csrf): string {
        return '<div class="notice tf-rueck" role="status"><span>' . tf_h($text) . '</span>' . ((int)$a['rest'] <= 0 ? '' : '<form method="post" action="' . tf_h(tf_basis() . '/?id=' . rawurlencode((string)$a['id'])) . '" data-nicht-merken data-rueck="' . (int)$a['rest'] . '">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="vorgang-abschluss-zurueck"><input type="hidden" name="id" value="' . tf_h((string)$a['id']) . '"><input type="hidden" name="kennung" value="' . tf_h((string)$a['kennung']) . '">'
            . '<button class="small secondary mit-icon" type="submit">' . self::symbol('zurueck') . 'Rückgängig</button></form>') . '</div>';
    }

    /** Zurückgenommene SMS oder E-Mail: id des Anliegens, an, von, text – der Text steht wieder im Feld (nur für diese eine Seite). */
    private static ?array $entwurf = null;
    private static function entwurf(array $v, string $feld): string { return (string)(self::$entwurf['id'] ?? '') === (string)$v['id'] ? (string)(self::$entwurf[$feld] ?? '') : ''; }

    /** Anliegen selbst aufschreiben („+“, Wunsch des Nutzers 21.12.2026): Art antippen, kurzer Text, speichern. */
    protected static function aufschreiben(array $a, array $c): string {
        $h = 'tf_h';
        $w = static fn(string $f): string => is_string($a['werte'][$f] ?? null) ? $a['werte'][$f] : '';
        $partner = (string)($a['partner'] ?? '');
        $o = '<section class="card tf-hand"><h2>Anliegen aufschreiben</h2><form method="post" action="' . $h(tf_basis()) . '/?bereich=neu&amp;neu=1" class="tf-form" data-tf-hand><input type="hidden" name="praxisherz-csrf" value="' . $h((string)$c['csrf']) . '">'
            . '<input type="hidden" name="aktion" value="vorgang-neu"><input type="hidden" name="nummer" value="' . $h($w('nummer')) . '" data-tf-hand-nummer>'
            . '<fieldset class="tf-hand-art"><legend>Worum geht es?</legend><div class="tf-wvchips">';
        foreach (Vorgaenge::HAND as $k => [$typ, $titel]) $o .= '<label class="tf-wvchip"><input type="radio" name="art" value="' . $k . '" required' . ($w('art') === $k ? ' checked' : '') . '><span>' . self::sym(self::ART_SYMBOL[$typ][0]) . ' ' . $h($titel) . '</span></label>';
        $o .= '</div></fieldset><label>Notiz<textarea name="text" rows="4" maxlength="2000" placeholder="z. B. „Ramipril 5 mg, holt es morgen ab“">' . $h($w('text')) . '</textarea></label>';
        if ($partner !== '') {
            $o .= '<p class="tf-hand-anruf">' . self::symbol('/anrufe') . ' <span>Sie telefonieren gerade mit <strong>' . $h($partner) . '</strong>.</span></p>';
            if ($a['treffer']) {
                $o .= '<div class="vg-chips tf-hand-treffer" role="group" aria-label="Passende Patienten">';
                foreach ($a['treffer'] as $p) if ((string)$p['nummer'] !== '') $o .= '<button type="button" class="vg-chip" data-tf-hand-patient="' . $h(ltrim((string)$p['nummer'], '0')) . '" data-name="' . $h(trim($p['vorname'] . ' ' . $p['nachname'])) . '">' . $h(Verzeichnis::name($p) . ($p['geburt'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '')) . '</button>';
                $o .= '</div>';
            }
        }
        return $o . '<div class="tf-reihe"><label><span>Patient</span><input name="name" maxlength="120" autocomplete="off" value="' . $h($w('name')) . '" placeholder="' . (($a['suche'] ?? false) ? 'Name, Geburtsdatum oder Nummer suchen' : 'Vor- und Nachname') . '"' . (($a['suche'] ?? false) ? ' data-tf-hand-suche' : '') . '>'
            . '<small class="tf-hand-gewaehlt" data-tf-hand-gewaehlt hidden></small></label>'
            . '<label>Rückrufnummer<input name="telefon" inputmode="tel" maxlength="30" value="' . $h($w('telefon') !== '' ? $w('telefon') : $partner) . '" placeholder="freiwillig"></label></div>'
            . self::haken('dringend', 'Dringend', $w('dringend') !== '')
            . '<div class="tf-hand-knoepfe"><button class="primary mit-icon" type="submit">' . self::sym('haken') . 'Speichern</button><a class="button secondary" href="' . $h(tf_basis()) . '/?bereich=neu">Abbrechen</a></div></form></section>';
    }

    /** Textknopf mit Symbol, der ein Feld auf- und zuklappt (app.js, data-tf-auf). */
    private static function aufKnopf(string $ziel, string $symbol, string $text, bool $kraeftig, bool $offen): string {
        return '<button type="button" class="' . ($kraeftig ? 'primary' : 'secondary') . ' mit-icon" data-tf-auf="' . $ziel . '" aria-controls="' . $ziel . '" aria-expanded="' . ($offen ? 'true' : 'false') . '">' . $symbol . tf_h($text) . '</button>';
    }

    /**
     * Ein Anliegen (Zeichnungen konkret-3/-4, Entscheidungen des Nutzers 21.12.2026): Überschrift, eine Zeile Herkunft, eine Knopfzeile mit dem
     * Hauptschritt in Grün, Seltenes unter „Mehr“. Links Aufnahme und Text, rechts „Kurz gesagt“, „In die Akte schreiben“ und „Bearbeitung“
     * (nur Handlungen von Menschen, neueste zuerst). Das Feld für SMS oder E-Mail öffnet sich erst auf Klick.
     */
    protected static function anliegen(array $v, string $bereich, array $c): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $csrf = (string)$c['csrf'];
        $ich = (string)($c['ich'] ?? '');
        $nur = (bool)($c['nur_ruecksprache'] ?? false);
        $d = $v['daten'];
        $st = $v['stand'];
        $id = (string)$v['id'];
        $offen = ($v['ort'] ?? 'offen') === 'offen';
        $ziel = $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h($id);
        $formular = static fn(string $aktion, string $inhalt, string $klasse = '', array $extra = []) => '<form method="post" action="' . $ziel . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '')
            . '><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $h($id) . '">' . self::naechstesFeld()
            . implode('', array_map(fn($n, $w) => '<input type="hidden" name="' . $n . '" value="' . $h((string)$w) . '">', array_keys($extra), $extra)) . $inhalt . '</form>';
        $knopf = static fn(string $aktion, string $symbol, string $text, string $art = 'secondary', array $extra = [], string $mehr = '') => $formular($aktion,
            '<button class="' . $art . ' mit-icon" type="submit"' . $mehr . '>' . $symbol . $h($text) . '</button>', '', $extra);
        $herkunft = Vorgaenge::herkunft($id);
        $anrufer = self::wert($d['id'] ?? '');
        $fehlerfall = isset($v['fehler']) || Vorgaenge::systemfehler($v);
        $istMail = !isset($v['fehler']) && ($d['quelle'] ?? '') === 'email';
        $istKim = !isset($v['fehler']) && ($d['quelle'] ?? '') === 'kim';       // von einer anderen Praxis: geantwortet wird nur per KIM
        // Patient als Kopf der Seite (Patientenkarte der Basis, wie in den anderen Modulen; start() setzt ihn hin) – der Name steht dann nur dort.
        $karte = array_key_exists('patienten', $c) && $c['patienten'] !== null && !Vorgaenge::systemfehler($v) ? self::patientKasten($v, (array)$c['patienten'], (bool)($c['verzeichnis'] ?? false), is_array($c['gewaehlt'] ?? null) ? $c['gewaehlt'] : null,
            (bool)($c['darf_waehlen_patient'] ?? false), $formular, ($c['angeklickt'] ?? false) === true) : '';
        // „Hat aufgelegt“ von einem festen Eintrag (Pflegeheim, Klinik): kein Patient zu suchen
        $fest = ($v['typ'] ?? '') === 'aufgelegt' && !($c['patienten'] ?? []) && !is_array($c['gewaehlt'] ?? null) && ($c['namen'][$id] ?? '') !== '';
        if ($fest) $karte = '';
        self::$kopfKarte = $karte;
        $hatKarte = str_contains($karte, 'tf-patient mit-karte');
        $gewaehlt = is_array($c['gewaehlt'] ?? null) ? $c['gewaehlt'] : null;
        $zugeordnet = $gewaehlt ?? (is_array($c['zugeordnet'] ?? null) ? $c['zugeordnet'] : null);

        // ---- Kopf: Art und eine Zeile Herkunft, Zeit, Nummer
        $rueckNr = self::wert($d['telefon'] ?? '');
        $da = static fn(string $nr): bool => $nr !== '' && $nr !== 'unbekannt';
        $zeile = $herkunft === 'anruf' && $fehlerfall ? 'Meldung' : ['anruf' => 'Anruf', 'homepage' => 'Homepage', 'email' => 'E-Mail', 'kim' => 'KIM', 'sms' => 'SMS', 'hand' => 'Aufgeschrieben', 'aufgelegt' => 'Anruf'][$herkunft];
        $wann = self::kurzzeit((string)$v['zeit']);
        $zeile = $h($istMail || $istKim || $herkunft === 'sms' ? mb_strtoupper(mb_substr($wann, 0, 1)) . mb_substr($wann, 1) : $zeile . ' ' . $wann);   // „E-Mail“ bzw. „SMS“ steht schon in der Überschrift
        $werRuft = self::listenname($v, (string)($c['namen'][$id] ?? ''));   // „Hat aufgelegt“ ohne Namen: das ist die Nummer selbst, sie steht nur einmal da
        if ($da($anrufer)) $zeile .= ($hatKarte || $werRuft !== $anrufer ? ' · ' . $h($anrufer) : '') . ($da($rueckNr) && Anrufe::nummerNormal($rueckNr) !== Anrufe::nummerNormal($anrufer) ? ' · Rückruf an ' . $h($rueckNr) : '');
        elseif ($da($rueckNr) && ($hatKarte || $werRuft !== $rueckNr)) $zeile .= ' · ' . $h($rueckNr);
        if ($istMail && self::wert($d['email'] ?? '') !== '') $zeile .= ' · von ' . $h(self::wert($d['email']));
        if ($offen && $st['status'] === 'bearbeitung') $zeile .= ' · in Arbeit bei <strong>' . $h($st['bearbeiter'] === $ich ? 'Ihnen' : $st['name']) . '</strong>' . (isset($c['abwesend'][$st['bearbeiter']]) ? ' (fehlt heute)' : '');
        $titel = preg_replace('/^Homepage · /u', '', Vorgaenge::typText($v));
        $kopf = '<div class="tf-anl-kopf">' . self::artSymbol($v) . '<div><h2 class="tf-name">' . $h((string)$titel) . (($v['typ'] ?? '') === 'kienzlefon_error' || isset($v['fehler']) ? ' ' . self::tag('err', 'Fehler') : '') . (!$fehlerfall && $zugeordnet === null && self::ohneGeburtsdatum($v) ? ' <span class="tag warn" title="Am Telefon nicht gefragt oder nicht genannt. Bitte beim Rückruf erfragen.">Geburtsdatum fehlt</span>' : '') . '</h2>'
            . '<div class="muted">' . ($hatKarte ? '' : '<strong class="tf-anrufer">' . $h($werRuft) . '</strong> · ') . $zeile . '</div></div></div>';

        // ---- Wege: schreiben (Feld erst auf Klick), anrufen, erledigen
        // Akteneintrag beim Erledigen möglich (Wunsch des Nutzers 19.12.2026): Patient aus T2med passt oder eindeutiger Patient ohne Aufruf aus der Akte
        $ak = is_array($c['akte'] ?? null) ? $c['akte'] : [];
        $akteGeht = !$nur && !$fehlerfall && (is_array($ak['ohne'] ?? null) || (is_array($ak['patient'] ?? null) && Akte::passtZu($v, $ak['patient'], $gewaehlt)));
        $arten = self::erkannteArten($v);
        $f = is_array($c['fertig'] ?? null) ? $c['fertig'] : [];
        $folge = (string)($f['folge'] ?? '');
        $sofort = is_array($f['sofort'] ?? null) && !$nur ? $f['sofort'] : null;
        $c['sms'] = ['folge' => $folge, 'nein' => ($f['nein'] ?? false) === true] + (array)($c['sms'] ?? []);
        $schreiben = $nur || $fehlerfall ? '' : ($istKim ? self::kimTeil($v, $bereich, $csrf, $offen) : ($istMail ? self::mailTeil($v, $bereich, $csrf, (array)($c['sms'] ?? []), $offen, $zugeordnet) : self::smsTeil($v, $bereich, $csrf, (array)($c['sms'] ?? []), $akteGeht, $zugeordnet)));
        $feldAb = strpos($schreiben, '<section class="tf-weg tf-');
        $hinweis = $feldAb === false ? $schreiben : substr($schreiben, 0, $feldAb);    // SMS wartet oder ist gescheitert bzw. noch nicht eingerichtet
        $feld = $feldAb === false ? '' : substr($schreiben, $feldAb);
        $rueckruf = Anrufe::nummerNormal($rueckNr) ?? Anrufe::nummerNormal($anrufer);
        $kannAnrufen = ($c['waehlen'] ?? false) && $rueckruf !== null && !$nur && $offen;
        $beiMir = $offen && $st['status'] === 'ruecksprache' && Rueckfragen::sieht($ich, (string)($st['rs']['an'] ?? ''));
        $linkOhne = $offen ? Kalenderlink::vergeblich($st) : '';
        // Hauptschritt je Art: Rückruf, Termin, unklare Anrufe und wer vergeblich angerufen hat ⇒ zurückrufen; E-Mail ⇒ antworten; Rezept, Überweisung und
        // Aufgeschriebenes ⇒ erledigen. „Zurückrufen“ steht immer in der Zeile, sobald es eine Nummer gibt (feste Regel: Häufiges = ein Klick).
        $haupt = match (true) {
            !$offen || $nur || $beiMir => '',
            Kurzbogen::warnzeichen($v) => $kannAnrufen ? 'anrufen' : '',        // Warnzeichen im Kurzfragebogen: nie „fertig“ als Hauptschritt
            $kannAnrufen && ($folge === 'rueckruf' || Vorgaenge::vergeblich($v) > 0 || $linkOhne === 'fehler') => 'anrufen',     // der Terminlink kam nicht an: keine zweite SMS als Hauptschritt
            ($arten === ['termin'] && Kalenderlink::unterwegs($st)) || $linkOhne === 'gewaehlt' => 'warten',        // der Patient ist dran oder hat gewählt: kein Hauptschritt
            $sofort !== null => 'sofort',                                             // schickt den gezeigten Text und erledigt
            $folge === 'frei' && $feld !== '' && $st['status'] !== 'ruecksprache' => 'schreiben',   // selbst geschriebene Antwort: nur das Feld öffnen
            ($istMail && $feld !== '' && !Vorgaenge::istSpam($id, $st)) || ($istKim && $feld !== '') => 'schreiben',
            $kannAnrufen && !$istMail && (array_intersect($arten, ['rueckruf_details', 'termin']) !== [] || ($arten === [] && $herkunft === 'anruf') || $herkunft === 'aufgelegt') => 'anrufen',
            default => 'erledigt',
        };
        $feldAuf = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array((string)($_POST['aktion'] ?? ''), ['vorgang-sms', 'vorgang-mail', 'vorgang-kim', 'vorgang-ki-antwort', 'vorgang-senden-zurueck'], true) && (string)($_POST['id'] ?? '') === $id;
        $anrufKnopf = $kannAnrufen ? $formular('anrufen', '<button class="' . ($haupt === 'anrufen' ? 'primary' : 'secondary') . ' mit-icon" type="submit" title="' . $h($rueckruf . ' anrufen') . '">' . self::symbol('/anrufe') . 'Zurückrufen</button>', 'tf-weg-knopf', ['nummer' => $rueckruf]) : '';
        $schreibKnopf = $feld !== '' ? self::aufKnopf('tf-schreiben', self::sym($istMail || $istKim ? 'mail' : 'sms'), $istKim ? 'Per KIM antworten' : ($istMail ? 'Antworten' : 'SMS schreiben'), $haupt === 'schreiben', $feldAuf) : '';
        $erledigtKnopf = $offen && !$nur ? $formular('vorgang-erledigt', '<button class="' . ($haupt === 'erledigt' ? 'primary' : 'secondary') . ' mit-icon" type="submit">' . self::symbol('haken') . 'Erledigt</button>'
            . ($akteGeht ? self::haken('akte', 'Auch in die Akte', true) : ''), 'tf-erledigt-akte') : '';
        $meinRueckruf = $beiMir && Vorgaenge::selbst($st) > 0 && ($st['rs']['an'] ?? '') === $ich;
        if ($meinRueckruf) $anrufKnopf = $erledigtKnopf = '';       // „Anrufen“ und „Erledigt“ stehen schon im Kasten „Sie rufen selbst an“
        if ($sofort !== null) [$schreibKnopf, $erledigtKnopf] = [FertigAnsicht::sofortKnoepfe($sofort, $formular, $akteGeht, $haupt === 'sofort', $feldAuf), ''];
        // Termin aus dem Kalender: weiß der Patient noch nichts davon, ist das der nächste Schritt; sonst die nächsten freien Zeiten (Kalendertermin)
        $termin = '';
        $kasten = is_array($c['kasten'] ?? null) && $offen && !$nur && !$beiMir && !$fehlerfall && $linkOhne !== 'gewaehlt' ? $c['kasten'] : null;
        if (!$nur && !isset($v['fehler'])) {
            $weiter = $akut = '';
            if ($offen && !$beiMir && AkutAnsicht::fuehrt($v)) {
                // Am Telefon selbst gebucht: Der Kasten führt die Knöpfe (zuordnen und erledigen, sonst anrufen)
                $haupt = 'termin';
                $sofort = null;
                $schreibKnopf = $feld !== '' ? self::aufKnopf('tf-schreiben', self::sym('sms'), 'SMS schreiben', false, $feldAuf) : '';
                $passt = $gewaehlt ?? Verzeichnis::zuordnen((array)($c['patienten'] ?? []))['p'];
                $akut = AkutAnsicht::kasten($v, (string)($c['kalender'] ?? ''), ($c['darf_waehlen_patient'] ?? false) ? $passt : null, $formular, str_replace('<button class="primary ', '<button class="secondary ', $anrufKnopf), $schreibKnopf, $akteGeht);
                [$anrufKnopf, $erledigtKnopf, $schreibKnopf] = ['', '', ''];
            } elseif ($offen && !$beiMir && Kalendertermin::unbekannt($st)) {
                $weiter = FertigAnsicht::terminMail($st['termin'], $f, $formular);
                $nr = $rueckruf ?? '';
                $haupt = 'termin';
                [$anrufKnopf, $erledigtKnopf, $schreibKnopf] = ['', '', $feld !== '' ? self::aufKnopf('tf-schreiben', self::sym($istMail || $istKim ? 'mail' : 'sms'), $istKim ? 'Per KIM antworten' : ($istMail ? 'Antworten' : 'SMS schreiben'), false, $feldAuf) : ''];
                $sofort = null;
                $weiter .= '<div class="tf-tz-knoepfe">' . ($kannAnrufen ? $formular('anrufen', '<button class="' . ($weiter === '' ? 'primary' : 'secondary') . ' mit-icon" type="submit" title="' . $h($rueckruf . ' anrufen') . '">' . self::symbol('/anrufe') . 'Anrufen</button>', 'tf-inline', ['nummer' => $rueckruf]) : ($nr !== '' && $weiter === '' ? FertigAnsicht::nummerLink($nr) : ''))
                    . $formular('vorgang-erledigt', '<button class="secondary mit-icon" type="submit">' . self::symbol('haken') . 'Weiß Bescheid – erledigt</button>' . ($akteGeht ? self::haken('akte', 'Auch in die Akte', true) : ''), 'tf-inline') . '</div>';
            }
            if ($akut === '') $akut = AkutAnsicht::kasten($v, (string)($c['kalender'] ?? ''));
            $termin = ($akut !== '' ? $akut : FertigAnsicht::terminZeile($v, (string)($c['kalender'] ?? ''), $zugeordnet, $weiter)) . FertigAnsicht::linkZeile($v, $zugeordnet, true, $csrf);
            // Terminwunsch ⇒ die nächste freie Zeit ist der Hauptknopf (app.js nimmt dann das Grün vom bisherigen); bei Rezept, Überweisung und Warnzeichen bleibt es, wie es war
            if ($kasten !== null) $termin .= FertigAnsicht::terminKasten($kasten, $formular, $csrf, !Kurzbogen::warnzeichen($v) && $folge !== 'rueckruf' && $linkOhne !== 'fehler' && ($folge === 'termin' || $arten === ['termin']) && !Kalenderlink::unterwegs($st), Kalenderlink::geht($st, $kasten));
        }
        $knoepfe = match ($haupt) {
            'anrufen', 'warten' => $anrufKnopf . $schreibKnopf . $erledigtKnopf,
            'schreiben' => $schreibKnopf . $erledigtKnopf . $anrufKnopf,
            default => $erledigtKnopf . $schreibKnopf . $anrufKnopf,
        };
        if (!$offen && !$nur) $knoepfe = $knopf('vorgang-offen', self::symbol('oeffnen'), ($v['ort'] ?? '') === 'papierkorb' ? 'Wiederherstellen' : 'Wieder öffnen') . $schreibKnopf;
        if (!$nur && !$fehlerfall && $hatKarte && self::listeGeht($v, (bool)($c['darf_waehlen_patient'] ?? false))) {
            $listeKnopf = self::listeKnopf($v);
            $knoepfe = $erledigtKnopf !== '' ? str_replace($erledigtKnopf, $erledigtKnopf . $listeKnopf, $knoepfe) : $knoepfe . $listeKnopf;
        }
        $ende = '';
        if ($offen && !$nur && $st['status'] !== 'ruecksprache' && !Vorgaenge::systemfehler($v)) $ende .= self::arztFragen((array)($c['aerzte'] ?? []), $formular, (array)($c['abwesend'] ?? []), (string)($c['zuletzt_arzt'] ?? ''));
        // Unter den Hauptknöpfen: der Text, der mit einem Klick hinausgeht, und ruhig die fertigen Antworten
        $unten = ($sofort !== null ? FertigAnsicht::sofortText($sofort) : '') . $termin . ($offen && !$nur && (!$beiMir || $meinRueckruf) && !$fehlerfall && !Vorgaenge::istSpam($id, $st) ? FertigAnsicht::weitere($v, $f, $kannAnrufen, $formular, $c) : '');
        if (!$nur) $ende .= self::mehr($v, $c, $formular, $knopf, $offen, $istMail, $hinweis);
        $o = '<section class="card tf-vorgang' . ($st['dringend'] ? ' tf-dringend' : '') . '"><header>' . $kopf . '</header>'
            . (isset($v['fehler']) ? '' : FertigAnsicht::kurzWarnung($v)) . ($offen ? FertigAnsicht::gerade($c['gerade'][$id] ?? null) : '') . '<div data-meldung-hier>' . ($knoepfe !== '' || $ende !== '' ? '<div class="tf-aktionen">' . $knoepfe . '<span class="tf-akt-ende">' . $ende . '</span></div>' : '') . $unten
            . ($offen && !$nur ? $formular('vorgang-offen', '<button class="secondary mit-icon" type="submit">' . self::symbol('oeffnen') . 'Wieder öffnen</button>', 'tf-wieder') : '')   // erst sichtbar, wenn es über die Liste erledigt wurde (.tf-zu)
            . ($feld !== '' ? '<div class="tf-schreiben" id="tf-schreiben"' . ($feldAuf ? '' : ' hidden') . '>' . $feld . '</div>' : '') . '</div><div data-meldung-hier>';   // Meldungen gleich unter der Knopfzeile bzw. den kurzen Zeilen

        // ---- kurze Zeilen: wer gerade dran ist, dringend, SMS gescheitert, Versuche, Wiedervorlage, Rückfrage, Antwort
        if ($st['dringend']) {
            $grund = Akte::kiKommentar($v, 'kidring');
            $grund = $grund !== null && Ki::dringend((string)$grund['text']) ? trim((string)preg_replace('/^[^\p{L}]*dringend[\s:*.–-]*/iu', '', Ki::ohneMarkdown((string)$grund['text']))) : '';
            $o .= '<p class="tf-dringend-zeile">' . self::sym('warnung') . '<span><strong>Dringend</strong>' . ($grund !== '' ? ' ' . $h(mb_strlen($grund) > 160 ? mb_substr($grund, 0, 158) . ' …' : $grund) : '') . '</span></p>';
        }
        $o .= self::anrufZeile($v, (array)($c['vielleicht'] ?? []), $nur, $formular);
        if (str_contains($hinweis, 'tf-sms-stand')) $o .= $hinweis;
        if ($offen) $o .= FertigAnsicht::versuche($st);
        if ($offen && !$nur && !$fehlerfall && !Vorgaenge::istSpam($id, $st)) $o .= self::listeHinweis($st, $formular, $karte !== '' && !$hatKarte);
        if ($offen && is_array($st['wv'] ?? null) && !Kalenderlink::vomLink($st['wv'])) $o .= self::wvHinweis($st['wv'], $nur ? null : $formular);
        if ($offen && $st['status'] === 'bearbeitung' && $st['antwort'] !== null) $o .= self::antwortKasten($v, $c, $formular, $ich, $nur, $ziel);
        if ($offen && $st['status'] === 'ruecksprache') $o .= self::frageKasten($v, $c, $formular, $ich);
        $o .= '</div>';

        // ---- Inhalt
        if (isset($v['fehler'])) return $o . '<p class="error">' . $h($v['fehler']) . '</p>' . self::bearbeitung($v, $nur, $formular) . '</section>';
        self::$ohneGeburt = $hatKarte;
        $links = FertigAnsicht::kurzTeil($v, Kurzbogen::pfad(tf_modul())) . self::inhaltB($v, $nur, $formular);
        self::$ohneGeburt = false;
        $ki = self::kurzGesagt($v, $nur);
        $rechts = $ki . (($c['akte'] ?? null) !== null && !$nur && !$fehlerfall && !$fest ? self::akteTeil($v, (array)$c['akte'], $formular, (bool)($c['akte_neu'] ?? false), $offen, (string)($c['ich_name'] ?? ''), $gewaehlt, $zugeordnet) : '')
            . self::bearbeitung($v, $nur, $formular);
        // Zwei Spalten, sobald links etwas zum Hören oder Lesen steht; fertige Angaben (Homepage, selbst Aufgeschriebenes) gehen über die ganze Breite
        $zwei = $ki !== '' || $istMail || $istKim || Vorgaenge::aufnahmen($v) !== [];
        return $o . '<div class="tf-zw' . ($zwei ? '' : ' tf-zw-eins') . '"><div class="tf-zw-links">' . $links . '</div><aside class="tf-zw-wege" aria-label="Zusammenfassung, Akte und Bearbeitung">' . $rechts . '</aside></div></section>';
    }

    /**
     * Anrufe ohne Gespräch (Anrufer): „3-mal angerufen, zuletzt 9:32“ bzw. an einem anderen Anliegen „hat zusätzlich …“, wie es sich von selbst erledigt
     * hat, und der Hinweis „Vielleicht gleiches Anliegen“ mit „Zusammenlegen“. Steht hier und nie unter „Bearbeitung“ (dort nur Taten von Menschen).
     */
    private static function anrufZeile(array $v, array $vielleicht, bool $nur, \Closure $formular): string {
        $h = 'tf_h';
        $st = $v['stand'];
        $eigen = ($v['typ'] ?? '') === 'aufgelegt';
        $o = '';
        $text = Anrufer::zaehlText($st, $eigen);
        if ($text !== '') {
            $g = (int)$st['anrufe']['gespraech'];
            $leer = $eigen && $st['anrufe']['leer'];
            $zu = Vorgaenge::rueckruf($st);
            $vg = $zu > 0 && $st['anrufe']['vielleicht'] >= $zu ? $st['anrufe']['vielleicht'] : 0;
            $k = array_values($st['anrufe']['k']);
            rsort($k);
            $davor = array_map(Anrufer::wann(...), array_slice($k, 1, 12));
        }
        // Ein einzelner Anruf „Hat aufgelegt“ steht schon mit Uhrzeit im Kopf; die Zeile kommt erst, wenn es mehr zu sagen gibt
        if ($text !== '' && (!$eigen || $davor || $leer || $g > 0 || $vg > 0)) {
            $text = $eigen && !$davor ? '' : $text;
            $teile = [];
            if (!$eigen && ($rr = (int)($st['anrufe']['rueckruf'] ?? 0)) > 0) $teile[] = 'Rückruf zugesagt: ' . self::wann($rr) . '.';
            if ($leer) $teile[] = 'Auf der Aufnahme ist nichts zu verstehen.';
            if ($davor) $teile[] = 'Davor: ' . implode(' · ', $davor);
            if ($g > 0) $teile[] = ($g >= $k[0] ? 'Danach' : 'Zuletzt') . ' gesprochen: ' . self::wann($g);
            if ($vg > 0) $teile[] = 'Danach unter dieser Nummer gesprochen: ' . self::wann($vg) . ', vielleicht mit jemand anderem.';
            $o .= '<p class="tf-anruf-zeile">' . self::sym('anruf') . '<span>' . ($text !== '' ? '<strong>' . $h(mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1)) . '</strong>' : '')
                . implode('', array_map(fn($x) => ' <small>' . $h($x) . '</small>', $teile)) . '</span></p>';
        }
        $x = $st['selbst'];
        if ($x !== null && ($v['ort'] ?? '') === 'erledigt') $o .= '<p class="tf-anruf-zeile gut">' . self::sym('haken') . '<span><strong>Hat sich erledigt:</strong> ' . (($x['art'] ?? '') === 'erreicht' ? 'Die Praxis hat angerufen und gesprochen' : 'kam beim nächsten Anruf durch')
            . ' (' . $h(self::wann((int)($x['zeit'] ?? 0))) . ').</span></p>';
        if ($x !== null && ($x['art'] ?? '') === 'tagesende' && ($v['ort'] ?? '') === 'papierkorb') $o .= '<p class="tf-anruf-zeile">' . self::sym('uhr') . '<span>Die Rückrufliste wird am Tagesende von selbst gelöscht (' . $h(self::wann((int)($x['zeit'] ?? 0))) . ').</span></p>';
        if ($x !== null && ($x['art'] ?? '') === 'zusammen' && ($v['ort'] ?? '') === 'papierkorb') $o .= '<p class="tf-anruf-zeile">' . self::sym('link') . '<span>Die Anrufe stehen jetzt bei einem anderen Anliegen. '
            . '<a href="' . $h(tf_basis()) . '/?id=' . $h((string)($x['ziel'] ?? '')) . '">Anliegen öffnen</a></span></p>';
        foreach ($nur ? [] : $vielleicht as $a) {
            $o .= '<div class="tf-anruf-zeile vielleicht">' . self::sym('link') . '<span>Vielleicht gleiches Anliegen: <a href="' . $h(tf_basis()) . '/?id=' . $h((string)$a['id']) . '">' . $h(Vorgaenge::typText($a) . ', ' . self::anzeigename($a) . ', ' . self::kurzzeit((string)$a['zeit'])) . '</a></span>'
                . $formular('vorgang-zusammen', '<button class="small secondary mit-icon" type="submit">' . self::sym('link') . 'Zusammenlegen</button>', 'tf-inline', ['ziel' => (string)$a['id']]) . '</div>';
        }
        return $o;
    }

    /** „Mehr“: alles, was man selten braucht, und die technischen Schritte (nie unter „Bearbeitung“). */
    private static function mehr(array $v, array $c, \Closure $formular, \Closure $knopf, bool $offen, bool $istMail, string $hinweis): string {
        $h = 'tf_h';
        $st = $v['stand'];
        $id = (string)$v['id'];
        $o = '';
        if ($offen) {
            if (!($st['status'] === 'bearbeitung' && $st['bearbeiter'] === (string)($c['ich'] ?? ''))) $o .= $knopf('vorgang-uebernehmen', self::symbol('person'), 'Ich übernehme', 'secondary', [],
                ' title="' . ($st['status'] === 'ruecksprache' ? 'Vom Arzt zurückholen und selbst bearbeiten' : 'Andere sehen dann, dass Sie es bearbeiten') . '"');
            if ($st['status'] === 'bearbeitung') $o .= $knopf('vorgang-freigeben', self::symbol('/'), 'Zurück zu „Neu“');
            if (is_array($c['wv'] ?? null)) $o .= self::wvKnopf((array)$c['wv'], $formular);
            $o .= $knopf('vorgang-dringend', self::symbol('flagge'), $st['dringend'] ? 'Nicht mehr dringend' : 'Als dringend markieren', 'secondary', ['an' => $st['dringend'] ? '0' : '1']);
            if ($istMail && Vorgaenge::nachDokumenteMoeglich($id)) $o .= $knopf('vorgang-dokumente', self::sym('eingang'), 'Nach Dokumente geben', 'secondary', [], ' title="Die ganze E-Mail wird in Dokumente weiter bearbeitet, mit Patient und Notizen von hier"');
            if ($istMail) $o .= Vorgaenge::istSpam($id, $st) ? $knopf('vorgang-spam', self::symbol('haken'), 'Kein Spam', 'secondary', ['an' => '0']) : $knopf('vorgang-spam', self::symbol('spam'), 'Als Spam einordnen', 'secondary', ['an' => '1']);
        }
        // KI von Hand: Zusammenfassen geht immer, auch wo es von selbst nicht geschieht
        if (!isset($v['fehler']) && !in_array($v['typ'] ?? '', ['kienzlefon_error', 'kim'], true)) {
            $z = Ki::zustand();
            if ($z['umwandeln'] && Ki::aufnahmen($v, Ki::laden()['namen']) && Akte::kiKommentar($v, 'kitext') === null && Ki::folgt(tf_modul(), 'kitext', $id) === '') $o .= $knopf('vorgang-ki-text', self::sym('dokument'), 'Mit KI in Text umwandeln', 'secondary', [], ' data-wartet="KI wandelt um …"');
            if ($z['zusammen'] && Akte::kiKommentar($v, 'ki') === null && Ki::folgt(tf_modul(), 'ki', $id) === '') $o .= $knopf('vorgang-ki', self::sym('ki'), 'Mit KI zusammenfassen', 'secondary', [], ' data-wartet="KI arbeitet …"');
            if (!$z['zusammen'] && !$z['umwandeln'] && self::$admin && Vorgaenge::aufnahmen($v)) $o .= '<p class="muted tf-ki-vor">Die KI kann Aufnahmen in Text umwandeln und zusammenfassen. ' . self::einstLink('/einstellungen?b=ki', 'Einschalten') . '</p>';
        }
        if (str_contains($hinweis, 'tf-fehlt')) $o .= $hinweis;
        $weg = ($v['ort'] ?? '') === 'papierkorb';
        $o .= $formular('vorgang-loeschen', '<button class="danger mit-icon" type="submit"' . ($weg || !Akut::ohneNamen($v) ? ' data-loeschen="' . ($weg ? 'Endgültig löschen?' : 'In den Papierkorb?') . '"' : AkutAnsicht::frage($v, 'loeschen')) . '>' . self::sym('loeschen') . ($weg ? 'Endgültig löschen' : 'In den Papierkorb') . '</button>', '', $weg ? ['endgueltig' => '1'] : []);
        // Alle Schritte: Eingang, KI, Versand
        $schritte = ['Eingegangen ' . self::kurzzeit((string)$v['zeit'])];
        $namen = ['ki' => 'KI hat zusammengefasst', 'kitext' => 'KI hat die Aufnahme in Text umgewandelt', 'kisms' => 'KI hat Antworten vorgeschlagen', 'kidring' => 'KI hat auf Dringlichkeit geprüft', 'akteweg' => ''];
        foreach ((array)($v['kommentare'] ?? []) as $x) if (isset($namen[$x['art'] ?? ''])) $schritte[] = ($x['art'] === 'akteweg' ? rtrim((string)$x['text'], '.') : $namen[$x['art']]) . ' ' . self::wann((int)($x['zeit'] ?? 0));
        $sms = $c['sms']['stand'][$id] ?? null;
        if (is_array($sms) && ($sms['stand'] ?? '') === 'gesendet') $schritte[] = 'SMS verschickt ' . self::wann((int)$sms['zeit']);
        foreach ((array)($st['mail']['antworten'] ?? []) as $x) if (is_array($x)) $schritte[] = 'E-Mail geschickt ' . self::wann((int)($x['zeit'] ?? 0));
        foreach (Kim::auftraege($st) as $x) $schritte[] = rtrim(Kim::satz($x), '.') . ' (' . self::wann((int)($x['da'] ?? $x['zeit'] ?? 0)) . ')';
        $o .= '<details class="tf-schritte"><summary>Alle Schritte</summary><ul>' . implode('', array_map(fn($x) => '<li>' . $h($x) . '</li>', $schritte)) . '</ul></details>';
        $o .= self::kimAusnahme($v, $formular);       // ganz unten: im Alltag braucht das niemand
        return '<details class="tf-auf tf-mehr"><summary class="button secondary mit-icon" title="Mehr">' . self::sym('mehr') . '<span>Mehr</span></summary><div class="tf-auf-pop">' . $o . '</div></details>';
    }

    /** Unix-Zeit als „heute 09:20“. */
    public static function wann(int $zeit): string { return $zeit > 0 ? self::kurzzeit('@' . $zeit) : ''; }

    /** Antwort des Arztes: der Text steht gleich hier; liegt sie liegen geblieben unter „Neu“, für wen sie war. */
    private static function antwortKasten(array $v, array $c, \Closure $formular, string $ich, bool $nur, string $ziel): string {
        $h = 'tf_h';
        $a = $v['stand']['antwort'];
        $text = '';
        foreach (array_reverse($v['kommentare'] ?? []) as $x) if (($x['art'] ?? '') === 'antwort') { $text = (string)$x['text']; break; }
        $alle = Rueckfragen::fuerAlle($v['stand']) && $v['stand']['bearbeiter'] !== $ich;
        $o = '<div class="tf-rs-box">' . self::symbol('arzt') . '<div class="tf-antwort-zeile"><span><strong>' . $h((string)($a['von_name'] ?? '')) . '</strong> antwortet' . ($text !== '' ? ': <b class="tf-antwort-text">' . nl2br($h($text)) . '</b>' : '')
            . ' <small>' . $h(self::wann((int)($a['zeit'] ?? 0))) . '</small></span>';
        if ($alle) $o .= '<p class="tf-antwort-fuer">Gefragt hat ' . $h($v['stand']['name']) . (isset($c['abwesend'][$v['stand']['bearbeiter']]) ? ' (fehlt heute)' : '') . '.</p>' . ($nur ? '' : $formular('vorgang-uebernehmen', '<button class="small secondary mit-icon" type="submit">' . self::symbol('person') . 'Ich übernehme</button>', 'tf-inline'));
        // Am PC von selbst geöffnet: Der Hinweis „Antwort vom Arzt“ geht mit einem Klick weg (Verweis = dieses Anliegen, das zählt als gesehen)
        elseif (!$nur && $v['stand']['bearbeiter'] === $ich && empty($a['gesehen']) && (!($c['offen'] ?? true) || ($c['selbst'] ?? false))) $o .= '<a class="button small secondary mit-icon tf-gelesen" href="' . $ziel . '">' . self::symbol('haken') . 'Gelesen</a>';
        return $o . '</div></div>';
    }

    /** Frage an den Arzt; wer antworten darf, bekommt die Kurzantworten (ein Tipp sendet) und ein Feld für alles andere. */
    private static function frageKasten(array $v, array $c, \Closure $formular, string $ich): string {
        $h = 'tf_h';
        $rs = (array)$v['stand']['rs'];
        $arzt = (string)($rs['an'] ?? '');
        $selbst = Vorgaenge::selbst($v['stand']);
        $o = '<div class="tf-rs-box">' . self::symbol('arzt') . '<div><span>' . ($selbst === 0 ? 'Beim Arzt: <strong>' . $h((string)($rs['an_name'] ?? '')) : '<strong>' . ($arzt === $ich ? 'Sie rufen selbst an' : $h(self::kurzname((string)($rs['an_name'] ?? ''))) . ' ruft selbst an')) . '</strong> · gefragt von ' . $h((string)($rs['von_name'] ?? '')) . ' <small>' . $h(self::wann((int)($rs['seit'] ?? 0))) . '</small></span>';
        if (isset($c['abwesend'][$arzt])) {
            $vt = Rueckfragen::vertretung($arzt);
            $name = array_column((array)($c['aerzte'] ?? []), 'name', 'login')[$vt] ?? '';
            $o .= '<p class="tf-antwort-fuer">Fehlt heute – ' . ($vt === $ich ? 'Sie vertreten.' : ($vt === '' ? 'alle Ärztinnen und Ärzte sehen die Frage.' : 'die Vertretung' . ($name !== '' ? ' (' . $h($name) . ')' : '') . ' sieht die Frage.')) . '</p>';
        }
        $frage = '';
        foreach (array_reverse($v['kommentare'] ?? []) as $x) if (($x['art'] ?? '') === 'frage') { $frage = (string)$x['text']; break; }
        if ($frage !== '') $o .= '<blockquote>' . nl2br($h($frage)) . '</blockquote>';
        if ($selbst > 0) {
            if ($arzt !== $ich) return $o . (isset($c['abwesend'][$arzt]) && Rueckfragen::sieht($ich, $arzt) && ($c['ruecksprache'] ?? false)
                ? $formular('vorgang-selbst', '<button class="primary mit-icon" type="submit" name="an" value="1">' . self::symbol('/anrufe') . 'Ich übernehme den Rückruf</button>', 'tf-inline tf-selbst-knopf') : '') . '</div></div>';
            // Mein Rückruf: anrufen, erledigen, nicht erreicht – oder doch antworten. Mit den Rechten „Anliegen“ und „Wählen“ steht „Nicht erreicht“ schon unter den Hauptknöpfen
            $nur = ($c['nur_ruecksprache'] ?? false) || !($c['waehlen'] ?? false);
            $eben = FertigAnsicht::ebenVergeblich($v['stand']);
            $nr = Anrufe::nummerNormal(self::wert($v['daten']['telefon'] ?? '')) ?? Anrufe::nummerNormal(self::wert($v['daten']['id'] ?? ''));
            $o .= '<div class="tf-selbst">' . ($nr !== null && ($c['waehlen'] ?? false) ? $formular('anrufen', '<button class="primary mit-icon" type="submit">' . self::symbol('/anrufe') . 'Anrufen</button>', '', ['nummer' => $nr]) : ($nr !== null ? FertigAnsicht::nummerLink($nr) : ''))
                . $formular('vorgang-erledigt', '<button class="secondary mit-icon" type="submit"' . AkutAnsicht::frage($v) . '>' . self::symbol('haken') . 'Erledigt</button>')
                . ($nur ? '<button class="secondary mit-icon" type="button" data-tf-auf="tf-nicht" aria-controls="tf-nicht" aria-expanded="' . ($eben ? 'true' : 'false') . '">' . self::sym('uhr') . 'Nicht erreicht</button>' : '')
                . $formular('vorgang-selbst', '<button class="secondary" type="submit" name="an" value="0">Doch nicht selbst anrufen</button>') . '</div>';
            return $o . ($nur ? '<section class="tf-fertig" id="tf-nicht"' . ($eben ? '' : ' hidden') . '>' . FertigAnsicht::nichtTeil($v, [], $formular, $eben) . '</section>' : '') . '</div></div>';
        }
        if (Rueckfragen::sieht($ich, $arzt) || ($c['admin'] ?? false) || ($c['ruecksprache'] ?? false)) {
            // Grün nur, wo oben kein grüner Hauptknopf steht: wer gefragt ist oder nur Rückfragen beantwortet
            $haupt = Rueckfragen::sieht($ich, $arzt) || ($c['nur_ruecksprache'] ?? false);
            $chips = '';
            foreach ((array)($c['kurz'] ?? []) as $t) $chips .= '<button type="submit" name="kurz" value="' . $h((string)$t) . '" class="vg-chip" formnovalidate>' . $h((string)$t) . '</button>';
            if (Rueckfragen::sieht($ich, $arzt) && ($c['ruecksprache'] ?? true)) $selbstKnopf = $formular('vorgang-selbst', '<button class="secondary mit-icon" type="submit" name="an" value="1">' . self::symbol('/anrufe') . 'Ich rufe selbst an</button>', 'tf-inline tf-selbst-knopf');
            $o .= ($selbstKnopf ?? '') . $formular('vorgang-zurueck', ($chips !== '' ? '<div class="vg-chips tf-kurz" role="group" aria-label="Kurzantworten, ein Tipp sendet">' . $chips . '</div>' : '')
                . '<label>Oder selbst schreiben<textarea name="antwort" rows="2" maxlength="2000" required placeholder="z. B. „Rezept ausstellen, Kontrolle in 4 Wochen“"></textarea></label>'
                . '<button class="' . ($haupt ? 'primary' : 'secondary') . ' mit-icon" type="submit">' . self::sym('senden') . 'Antworten</button>', 'tf-form tf-breit');
        }
        return $o . '</div></div>';
    }

    /** So viele Einträge der Bearbeitung stehen offen; ältere klappen auf. */
    public const BEARBEITUNG = 5;

    /** „Bearbeitung“: was Menschen mit dem Anliegen getan haben, neueste zuerst; direkt darunter das Kommentarfeld. Ohne Einträge nur das Feld. */
    protected static function bearbeitung(array $v, bool $nur, \Closure $formular): string {
        $h = 'tf_h';
        $zeilen = [];
        foreach (Vorgaenge::bearbeitung($v) as $x) {
            $art = (string)($x['art'] ?? '');
            $zeilen[] = '<li class="tf-k-' . ($art !== '' ? $h($art) : 'text') . '"><span class="tf-k-text"><strong>' . $h((string)$x['name']) . '</strong>' . match ($art) { 'tat' => ' ', 'frage' => ' fragt: ', 'antwort' => ' antwortet: ', default => ': ' }
                . nl2br($h((string)($x['text'] ?? ''))) . '</span><span class="tf-k-zeit">' . $h(self::wann((int)($x['zeit'] ?? 0))) . '</span></li>';
        }
        $alt = array_slice($zeilen, self::BEARBEITUNG);
        if (!$zeilen && $nur) return '';
        return '<section class="tf-bearbeitung" aria-label="Bearbeitung" data-meldung-hier>' . ($zeilen ? '<h3>Bearbeitung</h3><ol class="tf-verlauf-liste">' . implode('', array_slice($zeilen, 0, self::BEARBEITUNG)) . '</ol>' : '')
            . ($alt ? '<details class="tf-aeltere"><summary>Ältere anzeigen (' . count($alt) . ')</summary><ol class="tf-verlauf-liste">' . implode('', $alt) . '</ol></details>' : '')
            . ($nur ? '' : $formular('vorgang-kommentar', '<input name="text" maxlength="2000" required autocomplete="off" aria-label="Kommentar" placeholder="Kommentar schreiben …"><button class="ib" type="submit" title="Kommentar speichern" aria-label="Kommentar speichern">' . self::sym('senden') . '</button>', 'tf-kommentar')) . '</section>';
    }

    /**
     * Text der KI, direkt änderbar (app.js, [data-ki-text]): anklicken, tippen, beim Verlassen gespeichert, Esc verwirft. $was = ki | kitext:<datei>.
     * Hat ihn jemand geändert, steht das klein darunter mit „KI-Text wiederherstellen“.
     */
    protected static function kiText(array $v, string $was, string $text, bool $fest): string {
        $h = 'tf_h';
        $k = Akte::kiKommentar($v, $was === 'ki' ? 'ki' : 'kitext');
        $schl = $was === 'ki' ? 'text' : substr($was, 7);
        $wer = isset($k['original'][$schl]) ? (string)($k['geaendert'][$schl] ?? '') : '';
        if ($fest) return '<div class="tf-ki-text">' . Ki::alsHtml($text) . '</div>';
        return '<div class="tf-ki-feld" data-ki-text="' . $h($was) . '" data-id="' . $h((string)$v['id']) . '" data-stand="' . Vorgaenge::textStand($text) . '" data-roh="' . $h($text) . '" data-ziel="' . $h(tf_basis()) . '/vorgaenge/ki-text">'
            . '<div class="tf-ki-text" data-ki-zeigen role="button" tabindex="0" title="Klicken zum Ändern">' . Ki::alsHtml($text) . '</div>'
            . '<p class="tf-ki-geaendert" data-ki-geaendert' . ($wer === '' ? ' hidden' : '') . '><span data-ki-wer>' . ($wer !== '' ? 'geändert von ' . $h($wer) : '') . '</span> <button type="button" class="link" data-ki-original>KI-Text wiederherstellen</button></p></div>';
    }

    /** Ruhige Zeile, solange ein Ergebnis der KI noch aussteht („Zusammenfassung: KI folgt, sobald der KI-Rechner an ist.“), sonst ''. Nie unter „Bearbeitung“. */
    protected static function kiFolgt(array $v, string $art, string $was): string {
        $t = Ki::folgt(tf_modul(), $art, (string)$v['id']);
        return $t === '' ? '' : '<p class="tf-ki-vor muted">' . self::sym('uhr') . ' ' . tf_h($was . ': ' . $t) . '</p>';
    }

    /** „Kurz gesagt“: die Zusammenfassung der KI mit Stift; steht sie noch aus, eine ruhige Zeile; sonst entfällt der Kasten (von Hand über „Mehr“). */
    protected static function kurzGesagt(array $v, bool $nur): string {
        $ki = Akte::kiKommentar($v, 'ki');
        if ($ki === null) return $nur || ($v['typ'] ?? '') === 'kienzlefon_error' ? '' : self::kiFolgt($v, 'ki', 'Zusammenfassung');
        return '<section class="tf-ki-box"><h3>Kurz gesagt <span class="tag tf-ki-tag">KI</span>' . ($nur ? '' : '<button type="button" class="ib" data-ki-stift title="Text ändern" aria-label="Zusammenfassung ändern">' . self::sym('bearbeiten') . '</button>') . '</h3>'
            . self::kiText($v, 'ki', (string)$ki['text'], $nur) . '</section>';
    }

    /** Knopf „Arzt fragen“ mit aufklappendem Feld (An, Frage); ohne Empfänger steht dort der Weg zum Recht. */
    protected static function arztFragen(array $aerzte, \Closure $formular, array $abwesend = [], string $zuletzt = ''): string {
        $h = 'tf_h';
        $o = '<details class="tf-auf tf-rs"><summary class="button secondary mit-icon">' . self::symbol('arzt') . 'Arzt fragen</summary><div class="tf-auf-pop">';
        if (!$aerzte) return $o . '<p>Noch darf niemand Rückfragen beantworten. ' . (self::$admin ? 'Bitte die Ärztinnen und Ärzte in die Gruppe „Arzt“ aufnehmen.</p><p>' . tf_modul()->ziel('benutzer', '', 'Benutzer öffnen')
            . '</p><p><small><a href="/verwaltung/gruppen?name=Arzt">Recht der Gruppe prüfen</a></small>' : 'Bitte den Admin fragen.') . '</p></div></details>';
        $opt = '<option value="">– bitte wählen –</option>';
        foreach ($aerzte as $p) $opt .= '<option value="' . $h($p['login']) . '"' . (count($aerzte) === 1 || $p['login'] === $zuletzt ? ' selected' : '') . '>' . $h($p['name'] . (isset($abwesend[$p['login']]) ? ' – fehlt heute, ' . (($vt = array_column($aerzte, 'name', 'login')[Rueckfragen::vertretung($p['login'])] ?? '') !== '' ? 'Vertretung ' . $vt : 'alle sehen die Frage') : '')) . '</option>';
        return $o . $formular('vorgang-ruecksprache', '<label>An<select name="an" required>' . $opt . '</select></label>'
            . (($fragen = implode('', array_map(static fn($t) => '<button type="submit" name="schnell" value="' . $h($t) . '" class="vg-chip">' . $h($t) . '</button>', Rueckfragen::fragen()))) !== '' ? '<div class="vg-chips tf-kurz" role="group" aria-label="Häufige Fragen, ein Tipp schickt sie">' . $fragen . '</div>' : '')
            . '<label>Oder selbst schreiben<textarea name="frage" rows="3" maxlength="2000" placeholder="z. B. „Blutdruck zu Hause 160, Dosis erhöhen?“"></textarea></label>'
            . '<button class="primary mit-icon" type="submit">' . self::symbol('arzt') . 'Frage schicken</button>'
            . '<small class="muted">Das Anliegen steht danach unter „Beim Arzt“, bis es zurückkommt.</small>', 'tf-form tf-breit') . '</div></details>';
    }

    /**
     * Inhalt einer E-Mail als Anliegen (Auftrag des Nutzers 19./20.12.2026): Hinweise (Spam, Absender nicht bestätigt), Betreff, Text – nur als
     * Text, Verweise sind nie anklickbar – und die Anhänge mit dem Knopf „In den Posteingang“ (ein Klick, mit dem hier zugeordneten Patienten).
     */
    protected static function mailInhalt(array $v, bool $nur, \Closure $formular): string {
        $h = 'tf_h';
        $d = $v['daten'];
        $st = $v['stand'];
        $o = '';
        $spam = is_array($d['spam'] ?? null) ? $d['spam'] : [];
        if (Vorgaenge::istSpam((string)$v['id'], $st)) {
            $gruende = array_slice(array_filter(array_map(fn($g) => is_string($g) ? trim($g) : '', (array)($spam['gruende'] ?? []))), 0, 6);
            $o .= '<p class="tf-pruefen-hinweis">' . self::tag('err', 'Spam-Verdacht') . ' ' . ($gruende ? $h(implode(' · ', $gruende)) : 'Von Hand als Spam eingeordnet.')
                . ' Bitte keine Verweise aus der Nachricht öffnen und nicht antworten.</p>';
        } elseif (($d['echt'] ?? '') === 'nein') {
            $o .= '<p class="tf-pruefen-hinweis">' . self::tag('warn', 'Absender nicht bestätigt') . ' Der Mailserver konnte die Absenderadresse nicht bestätigen. Vor einer Antwort mit Gesundheitsangaben bitte anrufen.</p>';
        }
        // Antwort der Praxis kam als unzustellbar zurück (Meldung des Mailservers, über Dokumente zugeordnet)
        $zf = is_array($st['mail']['fehler'] ?? null) ? $st['mail']['fehler'] : null;
        if ($zf !== null) {
            $o .= '<div class="tf-pruefen-hinweis tf-zustell">' . self::tag('err', 'Unzustellbar') . ' Ihre Antwort per E-Mail ist nicht angekommen (gemeldet ' . $h(self::uhr((int)($zf['zeit'] ?? 0))) . '). '
                . $h(Vorgaenge::zustellGrund((string)($zf['code'] ?? ''))) . ' Bitte den Patienten anders erreichen, zum Beispiel anrufen.'
                . (empty($zf['gesehen']) && !$nur ? $formular('vorgang-zustell-gesehen', '<button class="secondary" type="submit">Gesehen</button>', 'tf-form inline') : '') . '</div>';
        }
        // Der Patient hat auf eine Antwort der Praxis geantwortet: Verweis auf das frühere Anliegen
        $frueher = Vorgaenge::zurMarke((string)($d['bezug'] ?? ''));
        if ($frueher !== null && $frueher !== (string)$v['id']) {
            $o .= '<p class="tf-mail-bezug">' . self::sym('mail') . ' Antwort auf Ihre E-Mail zu einem früheren Anliegen: <a href="' . $h(tf_basis()) . '/?id=' . $h($frueher) . '">früheres Anliegen öffnen</a></p>';
        }
        $betreff = self::wert($d['betreff'] ?? '');
        $o .= '<article class="tf-mail-text"><h3>' . self::sym('mail') . ' ' . ($betreff !== '' ? $h($betreff) : '<span class="muted">(ohne Betreff)</span>') . '</h3><div class="tf-mail-inhalt">' . nl2br($h(self::wert($d['anliegen'] ?? ''))) . '</div></article>';
        $anhaenge = array_values(array_filter((array)($d['anhaenge'] ?? []), 'is_array'));
        $gesperrt = array_values(array_filter((array)($d['gesperrt'] ?? []), 'is_string'));
        $viren = array_values(array_filter((array)($d['viren'] ?? []), 'is_string'));
        if ($anhaenge || $gesperrt || $viren) {
            $o .= '<section class="tf-mail-anh" aria-label="Anhänge"><h3>' . self::sym('dokument') . ' Anhänge</h3><ul>';
            foreach ($anhaenge as $a) {
                $seiten = (int)($a['seiten'] ?? 0);
                $o .= '<li>' . $h((string)($a['name'] ?? 'Anhang')) . ' <small class="muted">' . ($seiten > 0 ? $seiten . ($seiten === 1 ? ' Seite' : ' Seiten') . ' · ' : '') . $h((string)max(1, (int)round(((int)($a['groesse'] ?? 0)) / 1024))) . ' KB</small>'
                    . (($a['ungeprueft'] ?? false) === true ? ' ' . self::tag('err', 'Nicht auf Viren geprüft') : '') . '</li>';
            }
            foreach ($gesperrt as $g) $o .= '<li class="tf-mail-gesperrt">' . $h($g) . ' <small>nicht angenommen (Dateiart gesperrt)</small></li>';
            foreach ($viren as $g) $o .= '<li class="tf-mail-gesperrt">' . $h($g) . ' <small>Virus gefunden – der Anhang wurde gelöscht</small></li>';
            $o .= '</ul>';
            $ueb = is_array($st['mail']['uebernommen'] ?? null) ? $st['mail']['uebernommen'] : null;
            if ($ueb !== null) {
                $o .= '<p>' . self::tag('ok', 'im Posteingang') . ' <span class="muted">' . $h((string)($ueb['name'] ?? '')) . ', ' . $h(self::uhr((int)($ueb['zeit'] ?? 0))) . ' · erscheint in Dokumente innerhalb einer Minute</span></p>';
            } elseif ($anhaenge && !$nur && ($v['ort'] ?? 'offen') === 'offen' && tf_fax_bereit()) {
                $o .= $formular('vorgang-anhaenge', '<button class="secondary mit-icon" type="submit">' . self::sym('eingang') . 'In den Posteingang</button>'
                    . '<small class="muted">Legt die Anhänge in Dokumente ab – mit dem Patienten, der diesem Anliegen oben zugeordnet ist.</small>', 'tf-form tf-mail-ueb');
            } elseif ($anhaenge && !$nur && self::$admin && !tf_fax_bereit()) {
                $o .= '<p class="muted">Zum Übernehmen der Anhänge fehlt das Modul Dokumente. ' . self::einstLink('/verwaltung/module#m-dokumente', 'Dokumente installieren') . '</p>';
            }
            $o .= '</section>';
        }
        return $o;
    }

    /**
     * Antwort auf ein E-Mail-Anliegen: geht als E-Mail an die Absenderadresse, nie als SMS. Größeres Feld als für die SMS, die Signatur
     * (Praxis → Texte und Signatur) hängt die Praxis an. Vorschläge der KI wie bei der SMS: antippen übernimmt, geschickt wird von Hand.
     */
    protected static function mailTeil(array $v, string $bereich, string $csrf, array $sms, bool $offen, ?array $patient = null): string {
        $h = 'tf_h';
        $d = $v['daten'];
        $st = $v['stand'];
        $an = self::wert($d['email'] ?? '');
        $o = '';
        if ($an === '') return $o;
        if (!($sms['mail_bereit'] ?? false)) return $o . '<section class="tf-weg tf-mail"><h3>' . self::sym('mail') . ' Antwort per E-Mail</h3><p>Zum Antworten fehlt noch die E-Mail-Adresse der Praxis. ' . self::einstLink('/verwaltung/verbindungen?v=mail') . '</p></section>';
        if (Vorgaenge::istSpam((string)$v['id'], $st)) return $o;   // auf Spam wird nicht geantwortet
        $b = $h(tf_basis());
        $praxis = (string)($sms['praxis'] ?? '');
        // An eine Adresse, die nicht beim Patienten hinterlegt ist, geht nichts aus dem Verzeichnis: Anrede nur mit dem Namen, den die E-Mail selbst nennt
        $kontakt = Sofort::kontakt($v, $patient, $an) + ['an' => $an];
        $neutral = !$kontakt['hinterlegt'] && $kontakt['stimmt'] === '';
        $chips = '';
        $texte = $neutral ? [] : Antworttexte::fuer($v, (array)($sms['praxis_daten'] ?? ['name' => $praxis]), 'mail', $patient);
        if ($neutral) $chips = '<button type="button" class="vg-chip" data-sms-text="' . $h($x = Sofort::neutralerText(tf_modul())) . '" data-offen="1" title="' . $h($x) . '">Bitte rufen Sie uns an</button>';
        $vorlage = Vorgaenge::mailVorlage($v, $neutral ? null : $patient);
        // Beginnt der Text schon mit einer Anrede, steht sie nicht noch einmal davor
        foreach ($texte as $t) $chips .= '<button type="button" class="vg-chip" data-sms-text="' . $h((str_starts_with($t['text'], 'Guten Tag') ? '' : $vorlage) . $t['text']) . '"' . self::offenMarke($t['text']) . ' title="' . $h($t['text']) . '">' . $h($t['titel']) . '</button>';
        $kiChips = '';
        foreach ($neutral ? [] : Ki::antworten($v) as $t) $kiChips .= '<button type="button" class="vg-chip tf-ki-chip" data-sms-text="' . $h($vorlage . $t) . '"' . self::offenMarke($t) . ' title="' . $h($t) . '">' . self::sym('ki') . ' ' . $h(mb_strlen($t) > 46 ? mb_substr($t, 0, 44) . '…' : $t) . '</button>';
        $kiAn = Ki::zustand()['antwort'];
        $kiKnopf = !$neutral && $kiChips === '' && $offen && Ki::fuerAntwort($v) && $kiAn && Ki::teile($v, 'lokal');
        $kiFolgt = $kiKnopf ? Ki::folgt(tf_modul(), 'kisms', (string)$v['id']) : '';
        $kiKnopf = $kiKnopf && $kiFolgt === '';
        // Ohne eingeschaltete KI-Aufgabe gäbe es weder Knopf noch Vorschläge – dann sagen, wo man sie einschaltet
        $kiFehlt = !$neutral && $kiChips === '' && $offen && !$kiAn && self::$admin ? '<p class="tf-ki-vor muted">Antwortvorschläge der KI sind ausgeschaltet. ' . self::einstLink('/einstellungen?b=ki', 'Einschalten') . '</p>' : '';
        return $o . '<section class="tf-weg tf-mail"><h3>' . self::sym('mail') . ' Antwort per E-Mail</h3><form method="post" action="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" class="tf-form">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">' . self::naechstesFeld() . '<input type="hidden" name="aktion" value="vorgang-mail"><input type="hidden" name="id" value="' . $h((string)$v['id']) . '">'
            . self::mailAn($v, $patient, Vorgaenge::mailEmpfaenger($v, $patient), self::entwurf($v, 'an'), $frage)
            . FertigAnsicht::kontaktText($kontakt) . '<input type="hidden" name="ungeprueft" value="1">' . FertigAnsicht::stimmtHaken($kontakt) . self::mailVon((array)($sms['mail_konten'] ?? []), self::entwurf($v, 'text') !== '' ? self::entwurf($v, 'von') : (string)($sms['mail_von'] ?? ''))
            . ($chips !== '' ? '<div class="vg-chips tf-sms-texte" role="group" aria-label="Antworttexte">' . $chips . '</div>' : '')
            . ($kiChips !== '' ? '<p class="tf-ki-vor muted">Vorschläge der KI – bitte vor dem Senden prüfen:</p><div class="vg-chips tf-sms-texte tf-ki-chips" role="group" aria-label="Vorschläge der KI">' . $kiChips . '</div>' : '')
            . ($kiFolgt !== '' ? '<p class="tf-ki-vor muted">' . self::sym('uhr') . ' Vorschläge: ' . $h($kiFolgt) . '</p>' : '')
            . ($kiKnopf ? '<p class="tf-ki-vor"><button class="small secondary" type="submit" name="aktion" value="vorgang-ki-antwort" formnovalidate data-wartet="KI schlägt vor …">' . self::sym('ki') . ' Antworten vorschlagen (KI)</button></p>' : '')
            . $kiFehlt
            . '<textarea name="text" rows="12" maxlength="' . Vorgaenge::MAIL_MAX . '" required aria-label="Text der E-Mail">' . $h(self::entwurf($v, 'text') ?: $vorlage) . '</textarea>'
            . '<div class="tf-mail-sig">' . nl2br($h(Antworttexte::signatur())) . '<br>' . self::texteLink('Signatur ändern', 'signatur') . (tf_modul()->darfTexte() ? ' · ' . self::texteLink('Texte ändern', '', 'mail') : '') . '</div>'
            . ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true, '') : '')
            . '<button class="primary mit-icon" type="submit" data-tf-senden' . FertigAnsicht::fremdFrage(['frage' => $frage]) . '>' . self::sym('senden') . '<span data-senden-text>' . ($offen ? 'Senden und erledigt' : 'E-Mail senden') . '</span></button>'
            . '<small class="muted">Nicht verschlüsselt: keine Befunde oder Diagnosen.' . self::hilfe('Die Antwort geht an die Absenderadresse dieser Nachricht (oder an die Adresse des Patienten bzw. eine im Text genannte, wenn Sie sie unter „an“ wählen), mit „Re:“ vor dem Betreff. Darunter steht die Signatur. Der Text steht danach im Verlauf.') . '</small></form></section>';
    }

    // ---- KIM: Nachricht einer anderen Praxis ---------------------------------------------------------------------------------------------
    /** „Praxis Dr. Muster (muster@example.org)“ bzw. nur die Adresse. */
    private static function kimVon(array $d): string {
        $name = self::wert($d['absender'] ?? '');
        $an = self::wert($d['kim'] ?? '');
        return $name !== '' && $an !== '' && strcasecmp($name, $an) !== 0 ? $name . ' (' . $an . ')' : ($name !== '' ? $name : $an);
    }

    /** Betreff und Text der KIM-Nachricht, darüber der Stand der letzten Antwort und der Weg, wenn sich per KIM noch nicht antworten lässt. */
    protected static function kimInhalt(array $v, bool $nur, \Closure $formular): string {
        $h = 'tf_h';
        $d = $v['daten'];
        $st = $v['stand'];
        $o = '';
        $f = Kim::fehler($st);
        foreach (['antwort', 't2med'] as $art) {
            $x = $f !== null && $art === 'antwort' ? $f : (array_slice(Kim::auftraege($st, $art), -1)[0] ?? null);
            if ($x === null || ($x['stand'] ?? '') === 'zurueck') continue;
            $schlecht = in_array($x['stand'] ?? '', ['fehler', 'ungeklaert', 'stockt', 'unzustellbar', 'weg'], true);
            $o .= $schlecht ? '<div class="tf-pruefen-hinweis tf-zustell">' . self::tag($art === 'antwort' ? 'err' : 'warn', $art !== 'antwort' || $x['stand'] === 'ungeklaert' ? 'Bitte prüfen' : ($x['stand'] === 'unzustellbar' ? 'Unzustellbar' : 'Nicht verschickt')) . ' ' . $h(Kim::satz($x))
                    . ($f === $x && !$nur ? $formular('vorgang-kim-gesehen', '<button class="secondary" type="submit">Gesehen</button>', 'tf-form inline') : '') . '</div>'
                : '<p class="tf-mail-bezug">' . self::sym($art === 'antwort' ? 'senden' : 'info') . ' ' . $h(Kim::satz($x)) . ' <small class="muted">' . $h((string)($x['name'] ?? '') . ', ' . self::wann((int)($x['zeit'] ?? 0))) . '</small></p>';
        }
        $betreff = self::wert($d['betreff'] ?? '');
        $von = self::kimVon($d);
        $o .= '<article class="tf-mail-text"><h3>' . self::sym('mail') . ' ' . ($betreff !== '' ? $h($betreff) : '<span class="muted">(ohne Betreff)</span>') . ' ' . self::tag('', 'KIM') . '</h3>'
            . ($von !== '' ? '<p class="muted">von ' . $h($von) . '</p>' : '') . '<div class="tf-mail-inhalt">' . nl2br($h(self::wert($d['anliegen'] ?? ''))) . '</div></article>';
        if (!$nur && !Kim::kann()['senden']) $o .= '<p class="muted">Antworten können Sie per KIM in T2med. ' . (self::$admin ? 'Damit es auch hier geht, fehlt die Angabe zum Senden: ' . self::einstLink('/verwaltung/verbindungen?v=kim')
            : 'Hier geht es, sobald ein Admin das Senden per KIM einrichtet (Einrichtung → Verbindungen → KIM).') . '</p>';
        return $o;
    }

    /** Feld „Per KIM antworten“: Empfänger und Betreff stehen fest. '' = Senden per KIM ist nicht eingerichtet (der Weg steht dann unter der Nachricht). */
    protected static function kimTeil(array $v, string $bereich, string $csrf, bool $offen): string {
        if (!Kim::kann()['senden'] || self::kimVon($v['daten']) === '') return '';
        $h = 'tf_h';
        $id = (string)$v['id'];
        $betreff = self::wert($v['daten']['betreff'] ?? '');
        $signatur = trim(Antworttexte::signatur());
        return '<section class="tf-weg tf-mail tf-kim"><h3>' . self::sym('mail') . ' Antwort per KIM</h3><form method="post" action="' . $h(tf_basis()) . '/?bereich=' . $h($bereich) . '&amp;id=' . $h($id) . '" class="tf-form">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">' . self::naechstesFeld() . '<input type="hidden" name="aktion" value="vorgang-kim"><input type="hidden" name="id" value="' . $h($id) . '">'
            . '<input type="hidden" name="auftrag" value="' . bin2hex(random_bytes(16)) . '"><input type="hidden" name="stand" value="' . count(Kim::auftraege($v['stand'], 'antwort')) . '">'
            . '<p class="tf-mail-an">an <strong>' . $h(self::kimVon($v['daten'])) . '</strong></p>'
            . '<textarea name="text" rows="10" maxlength="' . Kim::TEXT_MAX . '" required aria-label="Text der Antwort per KIM">' . $h(self::entwurf($v, 'text')) . '</textarea>'
            . ($signatur !== '' ? '<div class="tf-mail-sig">' . nl2br($h($signatur)) . '<br>' . self::texteLink('Signatur ändern', 'signatur') . '</div>' : '')
            . ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true, '') : '')
            . '<button class="primary mit-icon" type="submit" data-tf-senden>' . self::sym('senden') . '<span data-senden-text="KIM-Nachricht senden">' . ($offen ? 'Senden und erledigt' : 'KIM-Nachricht senden') . '</span></button>'
            . '<small class="muted">Geht verschlüsselt an den Absender dieser Nachricht.' . self::hilfe('Absender ist die KIM-Adresse der Praxis. Empfänger und Betreff (' . ($betreff !== '' ? '„Re: …“' : '„Re:“') . ') stehen fest. Der Text steht danach unter „Bearbeitung“.') . '</small></form></section>';
    }

    /** Letzte Zeile in „Mehr“, nur bei laufendem KIM-Filter und solange die Nachricht im Postfach liegt; sonst fehlt sie ohne ein Wort. */
    private static function kimAusnahme(array $v, \Closure $formular): string {
        if (($v['daten']['quelle'] ?? '') !== 'kim' || isset($v['fehler'])) return '';
        $x = Kim::beiT2med($v['stand']);
        if ($x !== null) return $x['stand'] === 'holt' || !Kim::kann()['t2med'] ? '' : $formular('vorgang-kim-zurueck', '<button class="secondary tf-ausnahme" type="submit">Doch nicht an T2med geben</button>');
        return !Kim::t2medGeht($v) ? '' : $formular('vorgang-kim-t2med', '<button class="secondary tf-ausnahme" type="submit" data-frage="Nur nötig, wenn die Nachricht für T2med bestimmt war, etwa eine Rückmeldung zur eAU. Alles andere bearbeiten Sie wie gewohnt hier; '
            . 'in die Akte kommt es mit „In die Akte schreiben“. Ganze Nachricht an T2med geben?">Ausnahme: an T2med geben …</button>');
    }

    /**
     * Empfänger der Antwort: eine Adresse als Text, mehrere als Auswahl (vorgewählt der Absender). Gehört eine davon einem Heim, steht es darunter; an den Absender geht
     * die Antwort dann ohne Rückfrage (er hat geschrieben), an eine andere nur mit. $frage = Rückfrage zur vorgewählten Adresse (app.js zieht sie bei einer anderen Wahl nach).
     */
    protected static function mailAn(array $v, ?array $patient, array $liste, string $gewaehlt = '', ?string &$frage = null): string {
        $wem = array_map(static function (array $x) use ($v, $patient): array {
            $w = Sofort::hinweis($v, $patient, $x['adresse'], $x['grund'] === 'absender');
            $kontakt = Sofort::kontakt($v, $patient, $x['adresse']);
            // Bestätigen lässt sich nur der Absender; jede andere nicht hinterlegte Adresse fragt nach (hat das Heim selbst geschrieben, reicht der Hinweis)
            if ($w['satz'] === '' && !$kontakt['hinterlegt'] && ($kontakt['stimmt'] === '' || $x['grund'] !== 'absender')) $w['frage'] = FertigAnsicht::UNGEPRUEFT;
            return $w;
        }, $liste);
        $marken = implode(',', array_filter(array_column($wem, 'fremd'), 'strlen'));
        $hinweis = '';
        foreach ($wem as $i => $w) $hinweis .= FertigAnsicht::fremdText(count($liste) < 2 || $w['satz'] === '' ? $w : ['satz' => $liste[$i]['adresse'] . ': ' . $w['satz']]);
        if ($marken !== '') $hinweis .= '<input type="hidden" name="fremd" value="' . tf_h($marken) . '">';
        $frage = $wem[0]['frage'] ?? '';
        if (count($liste) < 2) return '<p class="tf-mail-an">an <strong>' . tf_h((string)($liste[0]['adresse'] ?? '')) . '</strong></p>' . $hinweis;
        $woher = ['absender' => 'Absender', 'patient' => 'im Verzeichnis', 'text' => 'im Text genannt'];
        $opt = '';
        $wahl = max(0, (int)array_search($gewaehlt, array_column($liste, 'adresse'), true));
        $frage = $wem[$wahl]['frage'];
        foreach ($liste as $i => $x) $opt .= '<option value="' . tf_h($x['adresse']) . '"' . ($i === $wahl ? ' selected' : '') . ($wem[$i]['frage'] !== '' ? ' data-sms-frage="' . tf_h($wem[$i]['frage']) . '"' : '') . '>' . tf_h($x['adresse'] . ' (' . ($woher[$x['grund']] ?? '') . ')') . '</option>';
        return '<label class="tf-mail-von tf-mail-an">an<select name="an" aria-label="Empfängeradresse">' . $opt . '</select></label>' . $hinweis;
    }

    /** Absender der Antwort: bei mehreren Adressen der Basis eine Auswahl, vorgewählt nach der Regel (Vorgaenge::mailAbsender). */
    protected static function mailVon(array $konten, string $gewaehlt): string {
        if (count($konten) < 2) return '';
        $opt = '';
        foreach ($konten as $c) $opt .= '<option value="' . tf_h((string)$c['id']) . '"' . ((string)$c['id'] === $gewaehlt ? ' selected' : '') . '>' . tf_h((string)$c['absender']) . '</option>';
        return '<label class="tf-mail-von">von<select name="von" aria-label="Absenderadresse">' . $opt . '</select></label>';
    }

    /** Vom Band ohne Geburtsdatum und ohne Aufnahme dazu: Das Sprachmenü fragt nicht jede Nummer (lib/kzf_einfach.py, geburtsdatum_fragen). */
    private static function ohneGeburtsdatum(array $v): bool {
        $d = (array)($v['daten'] ?? []);
        return Vorgaenge::herkunft((string)$v['id']) === 'anruf' && in_array(self::wert($d['geburtsdatum'] ?? ''), ['', 'unbekannt', Vorgaenge::OHNE_TEXT], true)
            && !in_array('geburtsdatum', array_column((array)($d['_kienzlefon']['audio'] ?? []), 'feld'), true);
    }

    /** Für inhaltB: das Geburtsdatum steht schon in der Patientenkarte über dem Anliegen. */
    private static bool $ohneGeburt = false;

    /**
     * Inhalt des Anliegens, Entwurf B (Wahl des Nutzers 10.12.2026): links je Angabe eine Kachel mit Text und – bei einer Aufnahme – Abspielknopf
     * und Lautstärkekurve (Klick auf die Kurve springt an die Stelle), rechts die KI-Zusammenfassung; dringend = roter Kasten.
     */
    protected static function inhaltB(array $v, bool $nur, \Closure $formular): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $d = $v['daten'];
        $st = $v['stand'];
        $pruefen = self::wert($d['pruefen'] ?? '');
        $o = $pruefen !== '' ? '<p class="tf-pruefen-hinweis">' . self::tag('warn', 'Achtung') . ' ' . $h($pruefen) . '</p>' : '';
        $kitext = (array)(Akte::kiKommentar($v, 'kitext')['dateien'] ?? []);
        $umwandlung = Vorgaenge::umwandlung($v);
        $gross = $klein = '';
        $grosse = [];
        $fehlend = ['gross' => 0, 'klein' => 0];
        $belegt = [];
        $nr = 0;
        foreach ((array)($d['_kienzlefon']['audio'] ?? []) as $a) {
            $datei = is_array($a) ? basename((string)($a['datei'] ?? '')) : '';
            $pfad = Vorgaenge::tonDatei((string)$v['id'], $datei);
            if ($pfad === null) continue;
            $feld = (string)($a['feld'] ?? '');
            $belegt[$feld] = true;
            if ($datei === 'name.wav') $belegt['vorname'] = true;
            $label = $feld === 'medikamente' && isset($a['index']) ? 'Medikament ' . (int)$a['index'] : ($datei === 'name.wav' ? 'Name' : (Vorgaenge::FELDER[$feld] ?? ucfirst($feld)));
            if (isset($kitext[$datei])) $text = (string)$kitext[$datei];
            elseif ($datei === 'name.wav') $text = trim(self::wert($d['vorname'] ?? '') . ' ' . self::wert($d['nachname'] ?? ''));
            elseif ($feld === 'medikamente' && isset($a['index'])) $text = (string)((preg_split('/\n+/', self::wert($d['medikamente'] ?? '')) ?: [])[(int)$a['index'] - 1] ?? '');
            else $text = self::wert($d[$feld] ?? '');
            $person = in_array($feld, ['vorname', 'nachname', 'geburtsdatum', 'telefon'], true);   // Angaben zur Person: schmale Zeile unter dem Anliegen
            // die Zeile unter der Aufnahme sagt es einmal
            $fehlt = in_array(trim($text), ['', 'unbekannt', Vorgaenge::OHNE_TEXT], true) && (in_array($umwandlung, ['folgt', 'verzoegert', 'leer'], true) || (in_array($umwandlung, ['fehler', 'ohne'], true) && $kitext === []));
            if ($fehlt) $fehlend[$person ? 'klein' : 'gross']++;
            $k = self::kachel($label, $text, Welle::lesen($pfad), $b . '/vorgaenge/ton/' . $h((string)$v['id']) . '/' . $h($datei), (string)$v['id'] . '-' . $nr++, $person, isset($kitext[$datei]) ? self::kiText($v, 'kitext:' . $datei, $text, $nur) : ($fehlt ? '' : null));
            if ($person) $klein .= $k; else { $gross .= $k; $grosse[] = $label; }
        }
        if (count($grosse) === 1) $gross = str_replace('<span class="tf-kachel-kopf">' . $h($grosse[0]) . '</span>', '<span class="tf-kachel-kopf">Aufnahme</span>', $gross);   // nur eine: der Name der Angabe sagt nichts
        $mail = match ($d['quelle'] ?? '') { 'email' => self::mailInhalt($v, $nur, $formular), 'kim' => self::kimInhalt($v, $nur, $formular), default => '' };
        if ($mail !== '') $belegt['anliegen'] = true;
        // Angaben ohne Aufnahme: Homepage und selbst Aufgeschriebenes; der Name steht im Kopf, die Rückrufnummer ebenso
        $angaben = self::angaben(array_diff_key($d, $belegt, self::$ohneGeburt ? ['geburtsdatum' => 1] : []), ($d['quelle'] ?? '') === 'homepage');
        $felder = $einzeln = '';
        foreach ((array)($d['anliegen_liste'] ?? []) as $i => $a) {
            if (!is_array($a)) continue;
            $ab = $st['anliegen'][(string)$i] ?? null;
            $art = (string)($a['typ'] ?? '');
            [$sym, $klasse] = self::ART_SYMBOL[$art] ?? ['notiz', 'an'];
            $haken = $nur ? '' : $formular('vorgang-anliegen', '<button type="submit" class="tf-haken' . ($ab ? ' an' : '') . '" aria-pressed="' . ($ab ? 'true' : 'false') . '" title="'
                . ($ab ? 'Erledigt – klicken, um den Haken zu entfernen' : 'Als erledigt abhaken') . '"><span class="tf-haken-feld" aria-hidden="true">' . ($ab ? self::sym('haken') : '') . '</span>erledigt</button>', 'tf-inline', ['nr' => (int)$i, 'an' => $ab ? '0' : '1']);
            $einzeln .= '<section class="tf-einzeln' . ($ab ? ' tf-abgehakt' : '') . '"><header><span class="tf-art tf-art-' . $klasse . '" aria-hidden="true">' . self::sym($sym) . '</span><h3>'
                . $h((string)($i + 1) . '. ' . (Vorgaenge::TYPEN[$art] ?? 'Anliegen')) . '</h3>' . $haken . '</header>' . self::angaben($a, ($d['quelle'] ?? '') === 'homepage')
                . ($ab ? '<small class="muted">Erledigt von ' . $h((string)($ab['von'] ?? '')) . ', ' . $h(self::wann((int)($ab['zeit'] ?? 0))) . '</small>' : '') . '</section>';
        }
        if ($v['typ'] === 'kienzlefon_error') {
            $system = Vorgaenge::systemfehler($v);
            $felder .= '<dt>Hinweis</dt><dd>' . ($system ? 'Ein Dienst des Telefons meldet einen Fehler; es geht nicht um einen bestimmten Anruf. Bitte der Betreuung der Anlage melden.'
                : 'Die Aufnahme ließ sich nicht vollständig verarbeiten. Bitte zurückrufen.') . '</dd>';
            $ursache = mb_substr(self::wert($d['fehlermeldung'] ?? ''), 0, 500);
            $wo = trim(self::wert($d['fehlercode'] ?? '') . ' · ' . self::wert($d['fehlerphase'] ?? ''), ' ·');
            if ($ursache !== '' || $wo !== '') $felder .= '<dt>Ursache</dt><dd>' . $h($ursache) . ($wo !== '' ? ' <small class="muted">(' . $h($wo) . ')</small>' : '') . '</dd>';
            if (($st['mal'] ?? 1) > 1) $felder .= '<dt>Häufigkeit</dt><dd>' . (int)$st['mal'] . '-mal gemeldet; gleiche Meldungen sind hier zusammengefasst.</dd>';
        }
        // Text der Aufnahme noch nicht da: ruhige Zeile gleich unter der Aufnahme (Bestellen von Hand steht unter „Mehr“)
        $folgt = $gross . $klein !== '' && !$nur && $v['typ'] !== 'kienzlefon_error' && Akte::kiKommentar($v, 'kitext') === null ? self::kiFolgt($v, 'kitext', 'Text der Aufnahme') : '';
        if ($folgt === '' && $kitext === []) $folgt = self::umwandlungZeile($umwandlung, Vorgaenge::aufnahmen($v) !== [], (string)$v['id'], $fehlend['gross'] === 0 && $fehlend['klein'] > 0);
        if (!$nur && ($v['ort'] ?? 'offen') === 'offen' && Vorgaenge::herkunft((string)$v['id']) === 'anruf' && $v['typ'] !== 'kienzlefon_error') $folgt .= self::handTeil($v, $formular);
        if (($d['quelle'] ?? '') === 'sms' && ($frueher = Vorgaenge::zumSmsAuftrag((string)($d['bezug'] ?? ''))) !== null && $frueher !== (string)$v['id']) {
            $o .= '<p class="tf-mail-bezug">' . self::sym('sms') . ' Ihre letzte SMS an diese Nummer gehörte zu einem früheren Anliegen: <a href="' . $h(tf_basis()) . '/?id=' . $h($frueher) . '">früheres Anliegen öffnen</a></p>';
        }
        $o .= $mail . $gross . $folgt . ($einzeln !== '' ? '<div class="tf-einzelne">' . $einzeln . '</div>' : '') . $angaben . ($klein !== '' ? '<div class="tf-kacheln">' . $klein . '</div>' : '') . ($felder !== '' ? '<dl class="tf-dl">' . $felder . '</dl>' : '');
        if ($mail . $gross . $einzeln . $angaben . $klein . $felder === '' && ($v['typ'] ?? '') !== 'aufgelegt') $o .= '<p class="muted leerstand">Nichts verstanden. Bitte zurückrufen.</p>';
        return $o . (Vorgaenge::aufnahmen($v) ? '<small class="muted">' . tf_h(Vorgaenge::fristSatz('ton', 'Aufnahmen werden {frist} nach dem Anruf gelöscht, aber nie, solange das Anliegen offen ist.', 'Aufnahmen werden nicht gelöscht.')) . '</small>' : '');
    }

    /**
     * Eine ruhige Zeile unter der Aufnahme, solange oder weil der Text fehlt. $nurName: Das Anliegen steht schon da (Gespräch mit der KI). Solange der
     * Text folgt, fragt app.js nach ihm ([data-umwandlung-id]) und bietet hier „Anzeigen“ an.
     */
    private static function umwandlungZeile(string $u, bool $ton, string $id, bool $nurName): string {
        if ($u === '') return '';
        $text = match ($u) {
            'folgt' => Anlage::ohneWhisper() ? 'Bitte anhören' : ($nurName ? 'Name folgt' : 'Text folgt'),
            'verzoegert' => 'Umwandlung verzögert, bitte anhören',
            'leer' => 'Aufnahme leer',
            'ohne' => 'Bitte anhören',
            default => $ton ? 'Umwandlung gescheitert, bitte anhören' : 'Umwandlung gescheitert, bitte zurückrufen',
        };
        return '<p class="tf-ki-vor muted" data-umwandlung="' . $u . '"' . (in_array($u, ['folgt', 'verzoegert'], true) && !Anlage::ohneWhisper() ? ' data-umwandlung-id="' . tf_h($id) . '"' : '') . '>'
            . self::sym($u === 'fehler' ? 'warnung' : 'uhr') . ' <span role="status">' . $text . '</span></p>';
    }

    /** Name und Art von Hand nach dem Anhören (Vorgaenge::handSetzen); beides bleibt, wenn später der Text kommt. */
    private static function handTeil(array $v, \Closure $formular): string {
        $h = 'tf_h';
        $hand = Vorgaenge::hand(tf_modul(), $v['stand']);
        $arten = '<option value="">wie im Menü gewählt</option>';
        foreach (Vorgaenge::HAND as $n => [, $titel]) $arten .= '<option value="' . $n . '"' . ($hand['art'] === $n ? ' selected' : '') . '>' . $h($titel) . '</option>';
        return '<details class="tf-hand"><summary>' . self::sym('bearbeiten') . ' Name und Art eintragen</summary>' . $formular('vorgang-angaben',
            '<label>Name<input name="name" maxlength="120" autocomplete="off" placeholder="Vorname Nachname" value="' . $h($hand['name']) . '"></label><label>Art<select name="art">' . $arten . '</select></label>'
            . '<button class="secondary" type="submit">Speichern</button>', 'tf-hand-form') . '</details>';
    }

    /**
     * Angaben als Text: Medikamente und Überweisungen von der Homepage als Tabelle mit „Kopieren“ je Zeile (app.js, data-kopieren), das
     * Anliegen selbst groß, der Rest als kurze Zeilen.
     */
    protected static function angaben(array $a, bool $online): string {
        $h = 'tf_h';
        $w = static fn(string $f): string => in_array($t = self::wert($a[$f] ?? ''), ['unbekannt', Vorgaenge::OHNE_TEXT], true) ? '' : $t;
        $kopie = static fn(string $t): string => '<button type="button" class="small secondary mit-icon" data-kopieren="' . $h($t) . '">' . self::sym('kopieren') . '<span>Kopieren</span></button>';
        // Online-Anfrage mit fehlerhaften Angaben (Homepage beta.14): der Hinweis steht gut sichtbar oben.
        $o = $w('pruefen') !== '' ? '<p class="tf-pruefen"><strong>Achtung:</strong> ' . $h($w('pruefen')) . '</p>' : '';
        if ($w('anliegen') !== '') $o .= '<p class="tf-anliegen-text">' . nl2br($h($w('anliegen'))) . '</p>';
        if ($w('medikamente') !== '') {
            $zeilen = Vorgaenge::medikamente($w('medikamente'));
            $hat = static fn(string $f): bool => $online && array_filter(array_column($zeilen, $f)) !== [];
            $o .= '<table class="tf-angaben"><thead><tr><th scope="col">Medikament</th>' . ($hat('staerke') ? '<th scope="col">Stärke</th>' : '') . ($hat('packung') ? '<th scope="col">Packung</th>' : '') . '<th scope="col"><span class="sr-only">Kopieren</span></th></tr></thead><tbody>';
            foreach ($zeilen as $m) $o .= '<tr><td><strong>' . $h($m['name']) . '</strong>' . ($online || $m['staerke'] . $m['packung'] === '' ? '' : ' ' . $h(trim($m['staerke'] . ' ' . $m['packung']))) . '</td>'
                . ($hat('staerke') ? '<td data-was="Stärke">' . $h($m['staerke']) . '</td>' : '') . ($hat('packung') ? '<td data-was="Packung">' . $h($m['packung']) . '</td>' : '') . '<td class="tf-kopie">' . $kopie(trim($m['name'] . ' ' . $m['staerke'] . ' ' . $m['packung'])) . '</td></tr>';
            $o .= '</tbody></table>';
        }
        if ($w('fachrichtung') !== '') {
            $o .= '<table class="tf-angaben"><thead><tr><th scope="col">Überweisung zu</th>' . ($w('grund') !== '' ? '<th scope="col">Grund</th>' : '') . '<th scope="col"><span class="sr-only">Kopieren</span></th></tr></thead><tbody><tr><td><strong>' . $h($w('fachrichtung')) . '</strong></td>'
                . ($w('grund') !== '' ? '<td data-was="Grund">' . nl2br($h($w('grund'))) . '</td>' : '') . '<td class="tf-kopie">' . $kopie($w('fachrichtung') . ($w('grund') !== '' ? ': ' . $w('grund') : '')) . '</td></tr></tbody></table>';
        } elseif ($w('grund') !== '') $o .= '<p class="tf-anliegen-text">' . nl2br($h($w('grund'))) . '</p>';
        foreach (['abgabe' => 'Abgabe', 'geburtsdatum' => 'Geburtsdatum', 'bemerkung' => 'Bemerkung'] as $f => $titel) if ($w($f) !== '') $o .= '<p class="tf-angabe"><strong>' . $titel . ':</strong> ' . nl2br($h($w($f))) . '</p>';
        return $o;
    }

    /**
     * Eine Aufnahme (app.js, [data-ton]): Abspielen/Pause, 5 s zurück und vor, 1×/1,5× (im Browser gemerkt), Spulen in der Lautstärkekurve mit
     * Klick, Ziehen, Finger oder Pfeiltasten; darunter der Text. $schmal = Angabe zur Person in einer Zeile. $fertig = Text der KI (änderbar).
     */
    protected static function kachel(string $label, string $text, ?array $welle, string $url, string $kennung, bool $schmal = false, ?string $fertig = null): string {
        $h = 'tf_h';
        $dauer = $welle !== null ? (float)$welle['dauer'] : 0.0;
        $zeit = $dauer > 0 ? Welle::zeit($dauer) : '';
        $play = '<button type="button" class="tf-play" data-ton-knopf title="' . $h($label . ' abspielen') . '" aria-label="' . $h($label . ' abspielen') . '"><span class="an">' . self::sym('abspielen') . '</span><span class="aus">' . self::sym('anhalten') . '</span></button>';
        $spur = '<div class="tf-welle-feld" data-ton-welle role="slider" tabindex="0" aria-label="' . $h('Stelle in der Aufnahme ' . $label) . '" aria-valuemin="0" aria-valuemax="' . (int)round($dauer) . '" aria-valuenow="0" aria-valuetext="0:00 von ' . $h($zeit) . '">'
            . ($welle !== null ? Welle::svg($welle['pegel'], $kennung) : '') . '</div>';
        $worte = $fertig ?? ($text !== '' && $text !== 'unbekannt' && $text !== Vorgaenge::OHNE_TEXT ? nl2br($h($text)) : '<span class="muted">' . ($text === Vorgaenge::OHNE_TEXT ? 'bitte anhören' : 'nicht verstanden – bitte anhören') . '</span>');
        $rahmen = '<div class="tf-kachel' . ($schmal ? ' schmal' : '') . '" data-ton data-dauer="' . $h((string)$dauer) . '">';
        $ton = '<audio preload="none" src="' . $url . '" data-ton-audio></audio>';
        if ($schmal) return $rahmen . $play . '<div class="tf-kachel-inhalt"><span class="tf-kachel-kopf">' . $h($label) . '</span><div class="tf-kachel-text">' . $worte . '</div></div>' . $spur . '<span class="tf-ton-zeit" data-ton-zeit>' . $h($zeit) . '</span>' . $ton . '</div>';
        return $rahmen . '<div class="tf-spieler"><span class="tf-kachel-kopf">' . $h($label) . '</span><div class="tf-spieler-knoepfe">' . $play
            . '<button type="button" class="secondary" data-ton-sprung="-5" title="5 Sekunden zurück" aria-label="5 Sekunden zurück">−5 s</button><button type="button" class="secondary" data-ton-sprung="5" title="5 Sekunden vor" aria-label="5 Sekunden vor">+5 s</button>'
            . '<span class="tf-tempo" role="group" aria-label="Tempo"><button type="button" class="secondary" data-ton-tempo="1" aria-pressed="true">1×</button><button type="button" class="secondary" data-ton-tempo="1.5" aria-pressed="false">1,5×</button></span></div>'
            . $spur . '<div class="tf-spieler-fuss"><span data-ton-jetzt>0:00</span><span>In die Welle klicken oder ziehen zum Spulen</span><span>' . $h($zeit) . '</span></div></div>'
            . '<div class="tf-kachel-text">' . $worte . '</div>' . $ton . '</div>';
    }

    /**
     * Akteneintrag in T2med: ohne aufgerufenen Patienten die Anleitung (Akte öffnen, in T2med „Akteneintrag aus Telefon“), mit passendem
     * Patienten das Textfeld mit Vorschlag und „In die Akte schreiben“, bei einem anderen Patienten eine Warnung.
     */
    protected static function akteTeil(array $v, array $akte, \Closure $formular, bool $neu, bool $offen = false, string $ichName = '', ?array $gewaehlt = null, ?array $zugeordnet = null): string {
        $h = 'tf_h';
        $st = $v['stand'];
        // Auswahl der Bausteine (Wunsch des Nutzers 10.12.2026): KI-Zusammenfassung, Transkription, „Erledigt von wem und wann“; Vorschau zum Ändern.
        // Bei offenen Anliegen steht „Erledigt“ schon als Vorschau mit dem eigenen Namen bereit (ein Klick für Eintrag und Erledigt).
        $bs = Akte::bausteine($v, $offen ? $ichName : null);
        $namen = ['ki' => 'KI-Zusammenfassung', 'text' => 'Transkription', 'erledigt' => 'Erledigt, von wem und wann'];
        $symbole = ['ki' => 'ki', 'text' => 'notiz', 'erledigt' => 'haken'];
        $vorgabe = [isset($bs['ki']) ? 'ki' : 'text', 'erledigt'];
        $wahl = '';
        foreach ($namen as $n => $titel) {
            $da = isset($bs[$n]);
            $wahl .= '<label class="tf-ae-wahl' . ($da ? '' : ' muted') . '"><input type="checkbox" data-akte-teil="' . $n . '" data-text="' . $h($bs[$n] ?? '') . '"'
                . ($da && in_array($n, $vorgabe, true) ? ' checked' : '') . ($da ? '' : ' disabled') . '> <span class="tf-haken-sym" aria-hidden="true">' . self::sym($symbole[$n]) . '</span>' . $h($titel)
                . ($da ? '' : ' <small>(' . ($n === 'erledigt' ? 'erst nach „Erledigt“' : ($n === 'ki' ? 'noch keine' : 'leer')) . ')</small>') . '</label>';
        }
        $p = $akte['patient'] ?? null;
        $ohne = $akte['ohne'] ?? null;
        $passt = is_array($p) && Akte::passtZu($v, $p, $gewaehlt);
        // Aufklappbar (Entwurf A): der Text ist vorbereitet; offen gleich nach dem Aufruf aus T2med oder bei einem anderen Patienten (Warnung)
        // Abgebrochen oder ohne Antwort von T2med: erst nachsehen, dann „Ja“ oder „Nein, erneut schreiben“ (derselbe Text, derselbe Weg)
        $marke = new \PraxisherzMarke((string)($st['akte_marke'] ?? ''));
        $offeneFrage = $marke->unklar(time()) !== [];
        $geschrieben = $offeneFrage ? self::tag('err', 'In T2med nachsehen') : (is_array($st['akte'] ?? null) ? self::tag('ok', 'geschrieben von ' . (string)($st['akte']['name'] ?? '') . ', ' . self::uhr((int)($st['akte']['zeit'] ?? 0))) : '');
        // Welcher Weg in die Akte benutzt wurde („per GDT, weil …“): gleich sichtbar, ohne aufzuklappen; alle Einträge unter „Mehr“ → „Alle Schritte“
        $weg = $geschrieben !== '' && !$offeneFrage ? (string)(Akte::kiKommentar($v, 'akteweg')['text'] ?? '') : '';
        if ($weg !== '') $geschrieben .= '<small class="tf-ae-weg muted">' . $h($weg) . '</small>';
        $o = '<details class="tf-weg tf-ae" data-meldung-hier data-ae data-kopf="' . $h($bs['kopf']) . '"' . ($neu || $offeneFrage || (is_array($p) && !$passt) ? ' open' : '') . '><summary>' . self::sym('ordner') . '<h3>In die Akte schreiben</h3> <span class="muted">'
            . ($geschrieben !== '' ? '' : (is_array($p) || is_array($ohne) ? ($passt || is_array($ohne) ? 'Text ist vorbereitet' : 'anderer Patient geöffnet') : 'zuerst die Akte öffnen')) . '</span>' . $geschrieben . '</summary>'
            . ($offeneFrage ? '<div class="tf-ae-frage"><p><strong>' . \PraxisherzMarke::FRAGE . '</strong> ' . $h(\PraxisherzMarke::HINWEIS) . '</p>'
                . $formular('vorgang-akte-da', '<button class="secondary" type="submit">' . \PraxisherzMarke::JA . '</button>'
                    // „Nein“ schreibt mit dem Text unten gleich noch einmal; ohne geöffnete Akte wird die Antwort erst vermerkt
                    . ((is_array($p) ? $passt : is_array($ohne)) ? '' : ' <button class="secondary" type="submit" name="wahl" value="nein">' . \PraxisherzMarke::NEIN . '</button>'), 'tf-inline', ['stand' => $marke->kennung()]) . '</div>' : '')
            . '<div class="tf-ae-kopf">' . $wahl . '</div>';
        $text = '<textarea name="text" rows="5" maxlength="2000" required data-akte-text aria-label="Text für die Akte">' . $h(Akte::zusammensetzen($bs, $vorgabe)) . '</textarea>';
        // Ein Knopf für beides: bei offenen Anliegen danach gleich erledigt (Haken vorbelegt, abwählbar)
        $knopf = ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true, '') : '')
            . '<button class="secondary mit-icon" type="submit">' . self::sym('ordner') . ($offeneFrage ? \PraxisherzMarke::NEIN : ($offen ? 'In die Akte und erledigt' : 'In die Akte schreiben')) . '</button>'
            . ($offeneFrage ? '<input type="hidden" name="nachgesehen" value="' . $marke->kennung() . '">' : '');
        tf_modul();
        if (!is_array($p) && is_array($ohne)) {
            // ohne Aufruf aus der Akte (Einstellung): eindeutiger Patient aus dem Telefonbuch; T2med prüft Name, Geburtsdatum und Patientennummer noch einmal
            // der Patient steht oben in der Karte; hier nur, wohin der Eintrag geht (Wunsch des Nutzers 19.12.2026: nicht noch einmal anzeigen)
            $o .= '<p class="tf-ae-ziel">geht in die Akte von <strong>' . $h(trim($ohne['vorname'] . ' ' . $ohne['nachname'])) . '</strong>, Nr. ' . $h(ltrim((string)$ohne['nummer'], '0')) . '</p>';
            return $o . $formular('vorgang-akte', $text . $knopf, 'tf-form tf-breit', ['ohne' => (string)$ohne['nummer']]) . '</details>';
        }
        if (!is_array($p)) {
            $nr = ltrim((string)($zugeordnet['nummer'] ?? ''), '0');
            return $o . '<p class="tf-ae-ziel">Zum Schreiben muss die Akte in T2med offen sein: Akte öffnen, dort <b>„SMS an Patienten“</b> klicken.'
                . self::hilfe('In der Funktionsleiste von T2med „SMS an Patienten“ klicken – damit ist der Patient auch für den Akteneintrag gewählt.') . '</p>'
                . ($nr !== '' ? '<p><button type="button" class="secondary mit-icon tf-akte" data-akte="' . $h($nr) . '">' . self::sym('oeffnen') . 'Akte öffnen</button></p>' : '')
                . '<textarea rows="5" readonly data-akte-text aria-label="Text für die Akte">' . $h(Akte::zusammensetzen($bs, $vorgabe)) . '</textarea>'
                . (self::$admin ? '<p class="muted tf-ae-ziel">Der Knopf fehlt in T2med oder es soll ohne geöffnete Akte gehen? <a href="/verwaltung/t2med?reiter=drittanbieter">Knopf einrichten</a> · <a href="' . Akte::ZUGANG_SEITE . '">Zugang wählen</a></p>' : '') . '</details>';
        }
        $wer = trim($p['vorname'] . ' ' . $p['nachname']) . ($p['geburt'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '');
        // In T2med geöffneter Patient: eine Zeile mit der T2med-Marke statt einer zweiten Karte; „vergessen“ nimmt ihn heraus.
        $o .= '<p class="tf-ae-ziel">' . \PraxisherzModul::t2medMarke() . ' <strong>' . $h(trim($p['vorname'] . ' ' . $p['nachname'])) . '</strong>'
            . ($p['geburt'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '') . ' ' . $formular('akte-vergessen', '<button type="submit" class="link">vergessen</button>', 'tf-inline') . '</p>';
        if (!$passt) {
            return $o . '<p class="tf-akte-warnung">' . self::tag('warn', 'anderer Patient') . ' In T2med ist <b>' . $h($wer) . '</b> geöffnet – das passt nicht zu diesem Anliegen'
                . ($gewaehlt !== null ? ' (gewählt: ' . $h(Verzeichnis::name($gewaehlt)) . ', Nr. ' . $h(ltrim((string)$gewaehlt['nummer'], '0')) . ')' : '') . '. '
                . 'Bitte die richtige Akte öffnen und in T2med erneut „SMS an Patienten“ klicken.</p></details>';
        }
        return $o . $formular('vorgang-akte', $text . $knopf, 'tf-form tf-breit') . '</details>';
    }

    /** Leere Karte an der Stelle der Patientenkarte: ein kurzer Titel und ein Satz ($knopf und $anhang = fertiges HTML). */
    private static function leereKarte(string $titel, string $satz, string $knopf = '', string $anhang = ''): string {
        tf_modul();
        return '<section class="pk-platz tf-patient" data-meldung-hier>' . \PraxisherzModul::patientKarte(['name' => $titel, 'info' => $satz], $knopf) . $anhang . '</section>';
    }

    /**
     * Patient in T2med (wie die Middleware Kienzlefon-T2med): Treffer aus dem lokalen Telefonverzeichnis über Rückruf- und Anrufernummer
     * (gemeinsame Nummern: alle) und über Name/Geburtsdatum; „Akte“ öffnet über den Praxisherz-Agent die Akte in T2med.
     * Auswahl nach den gemeinsamen Regeln (docs/MODUL-GESTALTUNG.md „Patient wählen“): ist nichts eindeutig, wählt man einen Treffer oder sucht
     * im Telefonbuch (Praxisherz.telefonbuchSuche der Basis); die Wahl steht am Anliegen (Vorgaenge::patientWaehlen) und gilt vor den Treffern.
     * $oeffnet: Die Person hat dieses Anliegen angeklickt – der gewählte oder sicher zugeordnete Patient gilt dann für den ganzen Tab (data-ph-oeffnet, data-ph-klick).
     */
    protected static function patientKasten(array $v, array $treffer, bool $verzeichnis, ?array $gewaehlt = null, bool $darf = false, ?\Closure $formular = null, bool $oeffnet = false): string {
        $h = 'tf_h';
        tf_modul();
        if (!$verzeichnis) return self::leereKarte('Kein Patient', 'Das Verzeichnis ist noch leer.', tf_modul()->ziel('verzeichnis-einlesen', '', 'Liste aus T2med einlesen'));
        $darf = $darf && $formular !== null;
        $name = trim(self::wert($v['daten']['vorname'] ?? '') . ' ' . self::wert($v['daten']['nachname'] ?? ''));
        $zeile = static function (array $p, string $info, string $knopf) use ($h): string {
            $geb = $p['geburt'] !== '' ? date('d.m.Y', (int)strtotime($p['geburt'])) : '';
            $nr = ltrim((string)$p['nummer'], '0');
            return '<li><span><strong>' . $h(Verzeichnis::name($p)) . '</strong> <span class="muted">' . $h(trim(($geb !== '' ? '* ' . $geb : '') . ($nr !== '' ? ' · Nr. ' . $nr : ''), ' ·'))
                . '</span><small class="muted">' . $h($info) . '</small></span><span class="tf-kand-knoepfe">' . $knopf
                . ($nr !== '' ? '<button type="button" class="small secondary tf-akte" data-akte="' . $h($nr) . '">Akte in T2med öffnen</button>' : '') . '</span></li>';
        };
        // Rückrufnummer, die beim zugeordneten Patienten noch fehlt: nur dann anbieten, sie dort zu speichern
        $merken = static function (array $p) use ($v, $darf, $formular, $h): string {
            $nr = $darf ? Verzeichnis::nummerFehlt($v, $p) : '';
            // Es steht schon eine andere da: Name und Geburtsdatum kann jeder nennen, deshalb erst nachfragen und dann bewusst ersetzen
            $bisher = $nr !== '' && Vorgaenge::handynummer($nr) !== '' ? (string)Verzeichnis::bisher($p, $nr) : '';
            if ($bisher !== '') return '<div class="tf-nr-anders" role="note">' . self::sym('warnung') . '<div><p><strong>Andere Nummer als hinterlegt:</strong> ' . $h(FertigAnsicht::nummerLesbar(Vorgaenge::handynummer($nr))) . ' statt ' . $h(FertigAnsicht::nummerLesbar($bisher))
                . '</p><small>Bitte vor dem Ersetzen unter der bisherigen Nummer nachfragen.</small>' . $formular('vorgang-nummer', '<button type="submit" class="small secondary mit-icon" data-frage="Wirklich ersetzen?">' . self::sym('bearbeiten') . ' Ersetzen</button>', 'tf-inline', ['bisher' => $bisher]) . '</div></div>';
            return $nr === '' ? '' : $formular('vorgang-nummer', '<button type="submit" class="small secondary mit-icon" title="Trägt die Nummer aus diesem Anliegen im Verzeichnis bei diesem Patienten ein.">'
                . self::sym('plus') . ' ' . $h($nr) . ' beim Patienten speichern</button>', 'tf-inline tf-nr-merken');
        };
        // E-Mail-Anliegen: Absenderadresse, die beim Patienten noch fehlt; eine vorhandene ersetzt sie nur nach Rückfrage
        $merkenMail = static function (array $p, bool $selbst) use ($v, $darf, $formular, $h): string {
            $m = $darf ? Verzeichnis::mailFehlt($v, $p, $selbst) : null;
            if ($m === null) return '';
            return $formular('vorgang-email', '<button type="submit" class="small secondary mit-icon"' . ($m[1] !== '' ? ' data-frage="Bisherige Adresse ersetzen?"' : '')
                . ' title="Trägt die Absenderadresse im Verzeichnis bei diesem Patienten ein. Eine Einwilligung in den Versand per E-Mail ist das nicht.">' . self::sym('plus') . ' ' . $h($m[0]) . ' beim Patienten speichern</button>'
                . ($m[1] !== '' ? ' <small class="muted">bisher ' . $h($m[1]) . '</small>' : ''), 'tf-inline tf-nr-merken', ['bisher' => $m[1]]);
        };
        // Nur mit Geburtsdatum (core.js prüft es noch einmal); ein Patient aus T2med bleibt gewählt, wenn es derselbe ist
        $tab = static fn(array $p, bool $gilt): string => !$oeffnet || !$gilt || (string)$p['geburt'] === '' ? '' : ' data-ph-klick data-ph-oeffnet="' . $h((string)json_encode(['quelle' => ltrim((string)$p['nummer'], '0') !== '' ? 'telefonbuch' : 'hand',
            'vorname' => (string)$p['vorname'], 'nachname' => (string)$p['nachname'], 'geburtsdatum' => (string)$p['geburt'], 'nummer' => ltrim((string)$p['nummer'], '0')], JSON_UNESCAPED_UNICODE)) . '"';
        $waehlenKnopf = static fn(string $nummer): string => $darf ? $formular('vorgang-patient', '<button type="submit" class="small secondary">Diesen wählen</button>', 'tf-inline', ['nummer' => ltrim($nummer, '0')]) : '';
        $suche = '';
        if ($darf) {
            // ein Suchfeld wie in Dokumente; ohne Skript bleibt es aus (dann nur die Treffer oben)
            $suche = '<div class="tf-psuche" data-tf-psuche data-pfad="' . $h(tf_basis()) . '" hidden><label><span>Im Verzeichnis suchen</span><input type="search" data-tf-psuche-feld value="' . $h($name)
                . '" maxlength="100" placeholder="Name, Geburtsdatum oder Patientennummer"></label>'
                . $formular('vorgang-patient', '<input type="hidden" name="nummer" value="" data-tf-pnummer>', 'tf-inline') . '</div>';
        }
        // „Anderer Patient“ (Lupe) rechts in der Karte öffnet das Suchfeld darunter (app.js, data-tf-auf); der Stift gehört dem Verzeichnis
        $aendern = static fn(string $grund = ''): string => $suche === '' ? '' : '<button type="button" class="secondary pk-knopf" title="Anderer Patient' . ($grund !== '' ? ' (automatisch zugeordnet, ' . $h($grund) . ')' : '') . '" aria-label="Anderer Patient" data-tf-auf="tf-panders" aria-controls="tf-panders" aria-expanded="false">' . self::sym('suche') . '<span>Anderer Patient</span></button>';
        $aendernFeld = $suche === '' ? '' : '<div class="pk-anhang tf-panders" id="tf-panders" hidden>' . $suche . '</div>';
        // Patientenkarte der Basis (blau, „Verzeichnis“): Klick links oder auf den Namen öffnet die Akte über die Patientennummer
        // Anrufen und SMS stehen am Anliegen selbst; geraten zugeordnet (nur ein Merkmal passt) ⇒ keine Angaben aus anderen Modulen
        $dringend = ($v['stand']['dringend'] ?? false) === true;
        // „Auf die Liste“ steht am Anliegen neben „Erledigt“ (listeKnopf); an der Karte nur „Liste“ mit der Zahl
        $liste = self::listeGeht($v, $darf) ? ['liste' => ['text' => self::listeText($v), 'woher' => self::listeWoher($v), 'dringend' => $dringend, 'eigener' => true]] : [];
        $karte = static function (array $p, string $info, string $knopf = '', bool $sicher = true) use ($v, $dringend, $liste): string {
            $a = self::karteAngaben($v, $p);
            return \PraxisherzModul::patientKarte($liste + ['ohne' => ['anrufen', 'sms'], 'besuch' => ['grund' => self::besuchGrund($v), 'dringend' => $dringend], 'sicher' => $sicher, 'info' => implode(' · ', array_filter([$a['info'], $info]))] + $a, $knopf);
        };
        // Ruft eine Auskunftsperson an (Verzeichnis, „Wer darf Auskunft bekommen?“), steht am Patienten, wer das ist und worüber gesprochen werden darf
        $ausk = [];
        foreach (array_unique(array_filter([self::wert($v['daten']['telefon'] ?? ''), self::wert($v['daten']['id'] ?? '')])) as $n) $ausk += array_column(Verzeichnis::auskunft($n, 50, true), null, 'rid');
        $ruft = static fn(array $p): string => isset($ausk[(int)($p['rid'] ?? 0)]) ? '<p class="tf-auskunft">' . self::sym('person') . $h(Verzeichnis::auskunftSatz($ausk[(int)$p['rid']])) . '</p>' : '';
        // Zeilen zum Patienten: Streifen unten an der Karte
        $anhang = static fn(string $t): string => $t === '' ? '' : '<div class="pk-anhang tf-pzeilen">' . $t . '</div>';
        if ($gewaehlt !== null) {
            $st = (array)($v['stand']['patient'] ?? []);
            $info = 'gewählt von ' . (string)($st['name'] ?? '') . (isset($st['zeit']) ? ', ' . self::uhr((int)$st['zeit']) : '');
            $o = '<section class="pk-platz tf-patient mit-karte" data-meldung-hier' . $tab($gewaehlt, true) . '>' . $karte($gewaehlt, $info, $aendern() . ($darf ? $formular('vorgang-patient', \PraxisherzModul::patientWeg('Wahl aufheben', '', 'submit'), 'tf-inline', ['nummer' => '']) : ''));
            return $o . $anhang($ruft($gewaehlt) . $merken($gewaehlt) . $merkenMail($gewaehlt, true)) . $aendernFeld . '</section>';
        }
        $z = Verzeichnis::zuordnen($treffer);
        if ($z['p'] !== null) {
            // eindeutig (ein sicherer Treffer oder überhaupt nur einer über Nummer oder Name): gilt von selbst (Wunsch des Nutzers 16.12.2026)
            // zwei Merkmale passen: kein Zusatz in der Karte; passt nur eines, steht es dort. Der Grund steht immer am Knopf „Anderer Patient“
            $passt = 'passt: ' . self::gruende($z['p']['gruende']);
            // Nur vermutet: ein Klick bestätigt ihn, dann gibt es auch Liste, Hausbesuch und alles andere an der Karte
            $stimmt = $darf && (!($z['p']['sicher'] ?? false) || Akut::ohneNamen($v)) && ltrim((string)$z['p']['nummer'], '0') !== '' ? $formular('vorgang-patient', '<button type="submit" class="secondary pk-knopf pk-wort">' . self::sym('haken') . 'Patient stimmt</button>', 'tf-inline', ['nummer' => ltrim((string)$z['p']['nummer'], '0')]) : '';
            $o = '<section class="pk-platz tf-patient mit-karte" data-meldung-hier' . $tab($z['p'], ($z['p']['sicher'] ?? false) === true) . '>' . $karte($z['p'], ($z['p']['sicher'] ?? false) ? '' : $passt, $stimmt . $aendern($passt), ($z['p']['sicher'] ?? false) === true) . $anhang($ruft($z['p']) . $merken($z['p']) . $merkenMail($z['p'], false));
            return $o . $aendernFeld . '</section>';
        }
        $satz = match (true) {
            !$treffer => 'Kein passender Patient gefunden.' . ($darf ? ' Bitte im Verzeichnis suchen.' : ''),
            $z['zuviele'] => 'Mehr als ' . Verzeichnis::VORSCHLAEGE . ' Patienten kommen in Frage – ' . ($darf ? 'bitte im Verzeichnis suchen.' : 'bitte die Akte in T2med suchen.'),
            count($z['vorschlaege']) === 1 => 'Bitte prüfen, ob es um diesen Patienten geht' . ($darf ? ', und ihn wählen – oder im Verzeichnis suchen' : '') . '.',
            default => 'Mehrere kommen in Frage – ' . ($darf ? 'bitte den richtigen wählen oder im Verzeichnis suchen.' : 'die Akte des richtigen öffnen.'),
        };
        $kandidaten = '';
        foreach ($z['vorschlaege'] as $p) $kandidaten .= $zeile($p, isset($ausk[(int)($p['rid'] ?? 0)]) && !$ausk[(int)$p['rid']]['eigen'] ? Verzeichnis::auskunftSatz($ausk[(int)$p['rid']]) : 'passt: ' . self::gruende($p['gruende']), $waehlenKnopf((string)$p['nummer']));
        if ($kandidaten !== '') $kandidaten = $anhang('<ul class="tf-kandidaten">' . $kandidaten . '</ul>');
        if (!$darf) return self::leereKarte('Kein Patient', $satz, $name !== '' ? '<button type="button" class="secondary pk-knopf pk-wort tf-suchen" data-suche="' . $h($name) . '">Im Verzeichnis suchen</button>' : '', $kandidaten);
        // Leere Karte mit Suchfeld, wie Praxisherz.patientWahl; die Treffer erscheinen unter der Karte (app.js, data-tf-ptreffer)
        return '<section class="pk-platz tf-patient" data-meldung-hier><section class="patient-karte ph-wahl" aria-label="Patient wählen"><div class="pk-marke neutral">' . self::sym('suche') . '<span>Patient</span></div>'
            . '<div class="pk-text ph-suche" data-tf-psuche><input type="search" data-tf-psuche-feld value="' . $h($name) . '" maxlength="100" placeholder="Patient suchen: Name, Geburtsdatum oder Patientennummer" aria-label="Patient im Verzeichnis suchen">'
            . '<span class="muted ph-wahl-hinweis">' . $h($satz) . '</span>' . $formular('vorgang-patient', '<input type="hidden" name="nummer" value="" data-tf-pnummer>', 'tf-inline') . '</div></section>'
            . '<ul class="ph-treffer" data-tf-ptreffer hidden></ul>' . $kandidaten . '</section>';
    }

    /** Grund für „Hausbesuch“ an der Patientenkarte: was die KI zusammengefasst hat, sonst der eigene Text des Anliegens, sonst seine Art. */
    private static function besuchGrund(array $v): string {
        $t = (string)(Akte::kiKommentar($v, 'ki')['text'] ?? '');
        // E-Mail: der Betreff sagt es kürzer als die ganze Nachricht mit Anrede und Gruß
        foreach (in_array($v['daten']['quelle'] ?? '', ['email', 'kim'], true) ? ['betreff', 'anliegen'] : ['anliegen', 'grund', 'medikamente'] as $f) if (trim($t) === '') $t = self::wert($v['daten'][$f] ?? '');
        return trim($t) !== '' ? trim($t) : Uebersicht::titel($v);
    }

    /** Text für die Liste „Für den nächsten Kontakt“: eine Zeile, höchstens 200 Zeichen (so viel nimmt die Basis). */
    private static function listeText(array $v): string {
        $d = (array)$v['daten'];
        // Zeilen aus einem Formular bleiben getrennt lesbar, nach einem Satzzeichen genügt das Leerzeichen
        $zeile = static fn(string $t): string => trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace(['/([.!?:])\s*[\r\n]+\s*/u', '/[\s,;]*[\r\n]+\s*/u'], ['$1 ', '; '], trim(Ki::ohneMarkdown($t)))));
        $teile = [];
        // Angaben aus dem Formular der Homepage oder vom Band: Medikament und Fachrichtung sagen allein nicht, worum es geht
        if (Akte::kiKommentar($v, 'ki') === null && !in_array($d['quelle'] ?? '', ['email', 'kim'], true)) foreach ([$d, ...array_filter((array)($d['anliegen_liste'] ?? []), is_array(...))] as $a) {
            foreach (['medikamente' => 'Rezept: ', 'fachrichtung' => 'Überweisung: ', 'anliegen' => '', 'grund' => ''] as $f => $wort) {
                $w = $zeile(self::wert($a[$f] ?? ''));
                if ($w !== '' && $w !== 'unbekannt') $teile[] = $wort . $w;
            }
        }
        $t = ($v['typ'] ?? '') === 'aufgelegt' ? 'Hat angerufen, niemanden erreicht' : ($teile ? implode('; ', array_unique($teile)) : $zeile(self::besuchGrund($v)));
        return mb_strlen($t) > 200 ? rtrim((string)preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, 198)), ' ,;:') . ' …' : $t;
    }

    /** Steht in der Liste unter dem Punkt. */
    private static function listeWoher(array $v): string { return ['anruf' => 'Anruf', 'email' => 'E-Mail', 'kim' => 'KIM', 'homepage' => 'Online-Anfrage', 'hand' => 'Telefon', 'aufgelegt' => 'Anruf'][Vorgaenge::herkunft((string)$v['id'])] ?? 'Telefon'; }

    protected static function gruende(array $g): string {
        return implode(', ', array_map(fn($x) => ['nummer' => 'Telefonnummer', 'name' => 'Name', 'geburt' => 'Geburtsdatum', 'auskunft' => 'Auskunftsperson'][$x] ?? $x, $g));
    }

    /** Seite „Rufgruppen“ (Entwurf C): je Gruppe eine Karte mit den Telefonen als Knöpfe; Standards zugeklappt (nur Admins). */
    public static function rufgruppen(array $d, string $csrf, bool $admin, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $o = '<div class="tf">' . self::kopfzeile('/rufgruppen') . self::meldungen($meldung, $fehler) . self::einstAuf('/rufgruppen', $admin && self::$bereich === 'reihenfolge' ? 'reihenfolge' : '');
        if (!($d['bereit'] ?? false)) {
            return $o . '<section class="card"><p>Die Gruppen „Normal“ und „ROT“ sind noch nicht eingeschaltet. ' . self::einstLink('/einstellungen?b=sprachmenue', 'Jetzt einschalten') . '</p></section>' . self::einstZu() . '</div>';
        }
        $reihe = $admin && self::$bereich === 'reihenfolge';
        if (!$reihe) $o .= '<p class="muted">Ein Klick auf ein Telefon meldet es sofort an oder ab.' . self::hilfe('Die Wahl wird gemerkt und gilt auch nach einem Neustart der Telefonanlage. Gestrichelte Telefone sind für die Gruppe nicht zugelassen' . ($admin ? ': Ein Klick lässt sie zu.' : '; ein Admin kann sie zulassen.')) . '</p>';
        if (!($d['bestaetigt'] ?? false)) $o .= '<p>' . self::tag('warn', 'Steuerung startet …') . ' <span class="muted">' . $h((string)(($d['grund'] ?? '') !== '' ? $d['grund'] : 'Die Anlage hat die Rufgruppen noch nicht bestätigt.')) . ' Bitte in einer Minute neu laden.</span>' . (self::$anlage ? ' <a href="' . $b . '/anlage">Zustand ansehen</a>' : '') . '</p>';
        if (!$reihe) {
        $o .= '<div class="tf-gruppen">';
        foreach (['normal' => ['Normal', 'Taste 1: Patienten und alle anderen Anrufer'], 'specialist' => ['ROT', 'Taste 9: Krankenhäuser, Notärzte, Rettungsdienst, Kollegen – mit Vorrang, klingelt auch während eines Gesprächs']] as $g => [$titel, $hilfe]) {
            $an = count(array_filter($d['telefone'], fn($t) => $t[$g]['jetzt']));
            $o .= '<section class="card tf-gruppe' . ($g === 'specialist' ? ' tf-rot' : '') . '"><h2>' . $h($titel) . ' ' . self::tag($an ? 'ok' : 'err', $an === 1 ? '1 klingelt' : "$an klingeln")
                . '</h2><p class="muted">' . $h($hilfe) . '</p><div class="tf-chips">';
            foreach ($d['telefone'] as $t) {
                $x = $t[$g];
                $name = $t['nummer'] . ' ' . $t['name'];
                if (!$x['zugelassen']) {
                    if ($admin) {   // Admins lassen ein Telefon mit einem Klick zu (Wunsch des Nutzers 20.12.2026); angemeldet wird es mit dem nächsten Klick
                        $o .= '<form method="post" action="' . $b . '/rufgruppen"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="rufgruppe-zulassen">'
                            . '<input type="hidden" name="gruppe" value="' . $g . '"><input type="hidden" name="nummer" value="' . $h($t['nummer']) . '"><input type="hidden" name="stand" value="' . $h((string)$d['stand']) . '">'
                            . '<button type="submit" class="tf-chip aus" title="Nicht zugelassen – klicken, um das Telefon für diese Gruppe zuzulassen">' . $h($name) . '</button></form>';
                        continue;
                    }
                    $o .= '<span class="tf-chip aus" title="Nicht zugelassen – ein Admin kann es mit einem Klick zulassen.">' . $h($name) . '</span>';
                    continue;
                }
                $o .= '<form method="post" action="' . $b . '/rufgruppen"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="rufgruppe-schalten">'
                    . '<input type="hidden" name="gruppe" value="' . $g . '"><input type="hidden" name="nummer" value="' . $h($t['nummer']) . '"><input type="hidden" name="an" value="' . ($x['jetzt'] ? '0' : '1') . '">'
                    . '<input type="hidden" name="revision" value="' . $h((string)$d['revision']) . '"><button type="submit" class="tf-chip' . ($x['jetzt'] ? ' an' : '') . '" aria-pressed="' . ($x['jetzt'] ? 'true' : 'false')
                    . '" title="' . ($x['jetzt'] ? 'Klingelt – klicken zum Abmelden' : 'Klingelt nicht – klicken zum Anmelden') . '">' . $h($name) . '</button></form>';
            }
            $o .= '</div></section>';
        }
        $o .= '</div>';
        // Rufgruppen folgen der Person (Hot Desking): Wunsch je Person, gilt für das Telefon des Arbeitsplatzes, an dem sie angemeldet ist.
        $f = (array)($d['folgen'] ?? []);
        $mein = (string)($d['mein'] ?? '');
        $an = !empty($f['normal']) || !empty($f['specialist']);
        $o .= '<section class="card tf-folgen" id="folgen"><h2>Meine Rufgruppen folgen mir ' . self::tag($an ? 'ok' : '', $an ? 'an' : 'aus')
            . self::hilfe('Wählen Sie, in welchen Rufgruppen Ihr Telefon klingeln soll. Melden Sie sich an einem Arbeitsplatz an, klingelt dessen Telefon in diesen Gruppen. Wechseln Sie den Platz oder melden Sie sich ab („Abmelden“, „Benutzer wechseln“), wird das vorige Telefon dort wieder abgemeldet – außer es gehört zu den Standard-Telefonen der Gruppe oder eine andere Person mit demselben Wunsch sitzt dort. Geschaltet wird, sobald Sie nach der Anmeldung eine Seite öffnen.') . '</h2>'
            . '<form method="post" action="' . $b . '/rufgruppen" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="rufgruppen-folgen">'
            . '<label class="check"><input type="checkbox" name="normal" value="1"' . (!empty($f['normal']) ? ' checked' : '') . '> Normal</label>'
            . '<label class="check"><input type="checkbox" name="specialist" value="1"' . (!empty($f['specialist']) ? ' checked' : '') . '> ROT</label>'
            . '<button class="small secondary" type="submit">Speichern</button></form>'
            . '<p class="muted">' . ($mein !== '' ? 'Ihr Telefon jetzt: ' . $h($mein) . '.' : 'Sie haben gerade kein Telefon.' . (self::$anrufe ? ' <a href="' . $b . '/anrufe#mein-telefon">Telefon auswählen</a>' : ' <a href="/konto#arbeitsplatz">Arbeitsplatz wählen</a>')) . '</p></section>';
        }
        if ($reihe) {
            $kl = (array)($d['klingeln'] ?? []);
            $stufen = ($kl['art'] ?? '') === '';      // noch nie gespeichert: es gelten die Rufstufen von früher
            $o .= self::klingelnKarte($d, $csrf);
            $zeilen = '';
            foreach ($d['telefone'] as $t) {
                $n = $h($t['nummer']);
                $zeilen .= '<tr><td><strong>' . $n . '</strong> ' . $h($t['name']) . '</td>'
                    . '<td><input type="checkbox" name="tel[' . $n . '][normal]" value="1"' . ($t['normal']['standard'] ? ' checked' : '') . ' aria-label="Normal Standard ' . $n . '"></td>'
                    . ($stufen ? '<td><input type="number" name="tel[' . $n . '][stufe]" min="0" max="1000" value="' . (int)$t['normal']['stufe'] . '" class="tf-taste" aria-label="Rufstufe ' . $n . '"></td>' : '')
                    . '<td><input type="checkbox" name="tel[' . $n . '][specialist]" value="1"' . ($t['specialist']['standard'] ? ' checked' : '') . ' aria-label="ROT Standard ' . $n . '"></td></tr>';
            }
            $o .= self::fold('standards', $stufen ? 'Standards nach Neustart und Rufstufen' : 'Standards nach Neustart', self::tag('ok', 'gespeichert'),
                '<p class="muted">Angehakte Telefone klingeln nach jedem Neustart der Anlage. Ein Klick auf ein Telefon unter „Wer klingelt“ setzt den Haken hier mit. '
                . ($stufen ? 'Rufstufe: 0 klingelt zuerst, höhere Stufen kommen dazu, wenn niemand abnimmt (alle 20 Sekunden die nächste). Sobald Sie oben „Klingeln“ speichern, gilt die Reihenfolge dort. ' : '')
                . 'Jede Gruppe braucht mindestens ein Telefon.</p><form method="post" action="' . $b . '/rufgruppen?b=reihenfolge" class="tf-form tf-breit"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf)
                . '"><input type="hidden" name="aktion" value="rufgruppen-speichern"><input type="hidden" name="stand" value="' . $h((string)$d['stand']) . '">'
                . '<table class="tf-tabelle"><tr><th>Telefon</th><th>Normal</th>' . ($stufen ? '<th>Rufstufe</th>' : '') . '<th>ROT</th></tr>' . $zeilen . '</table><button class="primary" type="submit">Standards speichern</button></form>');
        }
        return $o . self::einstZu() . '</div>';
    }

    /**
     * Karte „Klingeln in Normal“ (nur Admin, Wunsch des Nutzers 14.12.2026): alle gleichzeitig oder nacheinander; nacheinander mit verschiebbarer
     * Liste (Ziehen, Pfeilknöpfe, Alt + Pfeil in app.js) und Sekunden je Telefon bis zum nächsten. Noch nie gespeichert: Vorwahl aus den Rufstufen.
     */
    protected static function klingelnKarte(array $d, string $csrf): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $kl = (array)($d['klingeln'] ?? []);
        $reihe = (array)($kl['reihe'] ?? []);
        $art = (string)($kl['art'] ?? '');
        $namen = $stufe = [];
        foreach ($d['telefone'] ?? [] as $t) { $namen[$t['nummer']] = $t['name']; $stufe[$t['nummer']] = (int)($t['normal']['stufe'] ?? 0); }
        if ($art === '') {
            // Bisher Rufstufen: gleiche Stufe = gleichzeitig; sonst nacheinander nach Stufe, frühere klingeln weiter (so wirkten die Stufen).
            $art = count(array_unique(array_intersect_key($stufe, array_flip(array_column($reihe, 'nummer'))))) > 1 ? 'nacheinander' : 'gleichzeitig';
            usort($reihe, fn($x, $y) => ($stufe[$x['nummer']] ?? 0) <=> ($stufe[$y['nummer']] ?? 0));
            $kl['weiter'] = $art === 'nacheinander';
        }
        if (!$reihe) return '';
        $gesamt = array_sum(array_column($reihe, 'sekunden'));
        [$min, $max] = Anlage::KLINGELN_SEKUNDEN;
        $o = '<section class="card tf-klingeln" id="klingeln"><h2>Klingeln in „Normal“ ' . self::tag(($kl['art'] ?? '') === '' ? 'warn' : 'ok', ($kl['art'] ?? '') === '' ? 'noch Rufstufen' : ($art === 'nacheinander' ? 'nacheinander' : 'gleichzeitig'))
            . self::hilfe('Gleichzeitig: Bei einem Anruf klingeln alle angemeldeten Telefone der Gruppe „Normal“. Nacheinander: Das erste Telefon der Liste klingelt so viele Sekunden wie eingestellt, dann das nächste. Nach dem letzten beginnt die Reihe von vorn. Telefone, die gerade nicht angemeldet sind, werden übersprungen (ihre Zeit bleibt eine Pause). Die Gruppe „ROT“ klingelt immer überall gleichzeitig.')
            . '</h2><form method="post" action="' . $b . '/rufgruppen?b=reihenfolge" class="tf-form tf-breit"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="klingeln-speichern">'
            . '<div class="tf-klingeln-art">';
        foreach (['gleichzeitig' => 'Alle Telefone gleichzeitig', 'nacheinander' => 'Nacheinander'] as $w => $t) {
            $o .= '<label class="check"><input type="radio" name="art" value="' . $w . '"' . ($art === $w ? ' checked' : '') . ' data-tf-klingeln-art> ' . $h($t) . '</label>';
        }
        $o .= '</div><div class="tf-klingeln-reihe" data-tf-nacheinander' . ($art === 'nacheinander' ? '' : ' hidden') . '><p class="muted">Reihenfolge per Ziehen oder mit den Pfeilen ändern. Die Sekunden gelten, bis das nächste Telefon dran ist.</p><ol class="tf-klreihe" data-tf-reihe>';
        foreach ($reihe as $i => $x) {
            $nr = $h((string)$x['nummer']);
            $o .= '<li draggable="true"><span class="tf-griff" title="Ziehen zum Verschieben" aria-hidden="true">' . self::sym('griff') . '</span>'
                . '<span class="tf-klreihe-name"><strong>' . $nr . '</strong> ' . $h((string)($namen[$x['nummer']] ?? '')) . '</span><input type="hidden" name="nummer[]" value="' . $nr . '">'
                . '<label class="tf-klreihe-zeit"><input type="number" name="sekunden[]" min="' . $min . '" max="' . $max . '" value="' . (int)$x['sekunden'] . '" class="tf-taste" aria-label="Sekunden Telefon ' . $nr . '"> Sekunden</label>'
                . '<button type="button" class="ib" data-tf-reihe-hoch title="Nach oben" aria-label="Telefon ' . $nr . ' nach oben">' . self::sym('hoch') . '</button>'
                . '<button type="button" class="ib" data-tf-reihe-runter title="Nach unten" aria-label="Telefon ' . $nr . ' nach unten">' . self::sym('runter') . '</button></li>';
        }
        return $o . '</ol><label class="check"><input type="checkbox" name="weiter" value="1"' . (!empty($kl['weiter']) ? ' checked' : '') . '> Frühere Telefone klingeln weiter, wenn das nächste dazukommt</label>'
            . '<p class="muted" data-tf-reihe-summe>Nach ' . (int)$gesamt . ' Sekunden beginnt die Reihe von vorn.</p></div>'
            . '<button class="primary" type="submit">Speichern</button></form></section>';
    }

    /** Auswahl „Mein Telefon“ bzw. „Telefon am Arbeitsplatz“ (Hot Desking); $ziel = Seite, an die das Formular geht. */
    protected static function meinTelefon(array $cfg, string $csrf, string $mein, ?array $platz, string $platzTelefon, string $ziel): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $verborgen = '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">';
        $o = '';
        $opt = '<option value="">– bitte wählen –</option>';
        foreach ($cfg['nebenstellen'] ?? [] as $n) $opt .= '<option value="' . $h((string)$n['nummer']) . '"' . ((string)$n['nummer'] === $mein ? ' selected' : '') . '>' . $h($n['nummer'] . ' ' . $n['name']) . '</option>';
        if (!($cfg['nebenstellen'] ?? [])) return '<p>Es ist noch kein Telefon angelegt. ' . self::einstLink('/einstellungen?b=telefone&neu=1', 'Erstes Telefon anlegen') . '</p>';
        // Hot Desking: Mit gewähltem Arbeitsplatz (Mein Konto) gehört das Telefon zum Platz und gilt für alle, die dort arbeiten.
        if ($platz !== null && Anrufe::basisTelefone() !== null) {
            // Das Telefon eines PCs legen Admins unter Einrichtung → Arbeitsplätze fest (Wunsch des Nutzers 21.12.2026).
            $name = '';
            foreach ($cfg['nebenstellen'] ?? [] as $n) if ((string)$n['nummer'] === $platzTelefon) $name = $n['nummer'] . ' ' . $n['name'];
            $o .= '<p class="tf-inline tf-mein muted">' . ($name !== '' ? 'Telefon an diesem PC („' . $h($platz['name']) . '“): <strong>' . $h($name) . '</strong>' : 'Diesem PC („' . $h($platz['name']) . '“) ist noch kein Telefon zugeordnet.')
                . (self::$admin ? ' <a href="/hilfe/arbeitsplatz#zuordnung">' . ($name !== '' ? 'Ändern' : 'Diesem PC ein Telefon zuordnen') . '</a>'
                    : \PraxisherzModul::hilfe('Welches Telefon zu welchem PC gehört, legt ein Admin fest.')) . '</p>';
        } elseif ($platz !== null) {
            $optP = '<option value="">– keines (jeder wählt selbst) –</option>';
            foreach ($cfg['nebenstellen'] ?? [] as $n) $optP .= '<option value="' . $h((string)$n['nummer']) . '"' . ((string)$n['nummer'] === $platzTelefon ? ' selected' : '') . '>' . $h($n['nummer'] . ' ' . $n['name']) . '</option>';
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-mein" data-tf-sofort>' . $verborgen . '<input type="hidden" name="aktion" value="mein-telefon"><input type="hidden" name="platz" value="1">'
                . '<label>Telefon am Arbeitsplatz „' . $h($platz['name']) . '“ <select name="nummer">' . $optP . '</select></label><button class="small secondary" type="submit">Speichern</button>'
                . \PraxisherzModul::hilfe('Das Telefon gehört zum Arbeitsplatz: Wer sich an diesem PC anmeldet, wählt von selbst mit diesem Telefon – ohne etwas umzustellen. Den Arbeitsplatz wählt jede Person einmal unter „Mein Konto“.') . '</form>';
        }
        if ($platz === null || $platzTelefon === '') {
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-mein" data-tf-sofort>' . $verborgen . '<input type="hidden" name="aktion" value="mein-telefon"><label>' . ($platz === null ? 'Mein Telefon' : 'Sonst mein Telefon') . ' <select name="nummer">' . $opt
                . '</select></label><button class="small secondary" type="submit">Speichern</button></form>';
        }
        return $o;
    }

    /** Warteschlange an/ab für das eigene Telefon (Recht „warteschlange“; $schlange = an|ab, leer = nicht anbieten). */
    protected static function schlangeKnopf(string $csrf, string $mein, string $schlange, string $ziel): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $verborgen = '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">';
        $o = '';
        if ($mein !== '' && $schlange !== '') {
            // Ein Knopf, der sagt, was gilt (Entwurf A „Telefon“): grün = Anrufe von außen klingeln hier; ein Klick schaltet um
            $an = $schlange === 'an';
            $was = 'Telefon ' . $mein . ' ' . ($an ? 'von der Warteschlange abmelden' : 'an der Warteschlange anmelden');
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-ws">' . $verborgen . '<input type="hidden" name="aktion" value="warteschlange"><input type="hidden" name="an" value="' . ($an ? '0' : '1') . '">'
                . '<button class="tf-annahme' . ($an ? ' an' : '') . '" type="submit" role="switch" aria-checked="' . ($an ? 'true' : 'false') . '" title="' . $h($was) . '">'
                . self::sym($an ? 'haken' : 'pause') . ($an ? 'Ich nehme Anrufe an' : 'Ich nehme keine Anrufe an') . '</button>'
                . \PraxisherzModul::hilfe('Ein Klick schaltet um. Gilt für Telefon ' . $mein . ' an der Warteschlange: Ausgeschaltet klingelt es bei Anrufen von außen nicht mehr; interne Anrufe und das Wählen gehen weiter. Dasselbe schaltet die Taste „Warteschlange an/ab“ am Telefon – ihre Lampe leuchtet, solange das Telefon abgemeldet ist.') . '</form>';
        }
        return $o;
    }

    /** Reiter der Seite „Anrufe“: Jetzt | Statistik (nur mit beiden Rechten). */
    protected static function anrufeReiter(string $route): string {
        if (!self::$anrufe || !self::$statistik) return '';
        $o = '';
        foreach (['/anrufe' => ['telefon', 'Jetzt'], '/statistik' => ['statistik', 'Statistik']] as $r => [$sym, $titel]) {
            $o .= '<a href="' . tf_h(tf_basis()) . $r . '"' . ($r === $route ? ' aria-current="page"' : '') . '>' . self::sym($sym) . $titel . '</a>';
        }
        return '<nav class="unter-reiter" aria-label="Anrufe">' . $o . '</nav>';
    }

    /**
     * Seite „Anrufe“ (Entwurf B): dieselbe Leiste wie auf „Anliegen“, darunter gleich Warteschlange und Telefone (alle 3 Sekunden neu), dann die Zahlen von heute.
     * $c wie bei start(): csrf, waehlen, mein, mein_name, schlange, darf_schlange, status, cfg, platz, platz_telefon.
     */
    public static function anrufe(array $stand, array $c, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $csrf = (string)$c['csrf'];
        $waehlen = (bool)($c['waehlen'] ?? false);
        $o = '<div class="tf">' . self::kopfzeile('/anrufe') . self::meldungen($meldung, $fehler) . self::anrufeReiter('/anrufe') . self::liveLeiste($c + ['anrufe' => true], '/anrufe')
            . '<div id="tf-anrufe-live" data-quelle="' . $b . '/anrufe/stand">' . self::anrufeStand($stand, $csrf, $waehlen) . '</div>';
        $o .= '<section class="card tf-tagesliste" id="tf-anrufer" data-quelle="' . $b . '/anrufe/liste">' . self::anruferListe((array)($c['anrufer'] ?? []), $csrf, $waehlen) . '</section>';
        if (self::$statistik) {
            $hs = Statistik::heute();
            $teile = ['Heute <strong>' . (int)$hs['anrufe'] . '</strong> ' . ((int)$hs['anrufe'] === 1 ? 'Anruf' : 'Anrufe')];
            foreach ($hs['routen'] as $r => $n) $teile[] = $h($r) . ' ' . (int)$n;
            if ($hs['warten'] !== null) $teile[] = 'Ø Warten ' . Statistik::dauer($hs['warten']);
            $o .= '<p class="muted tf-leiste">' . implode(' · ', $teile) . '</p>';
        }
        if (($c['platz'] ?? null) === null && self::$admin) $o .= '<p class="muted">Praxisherz weiß nicht, an welchem PC Sie sitzen. Mit dem richtigen PC bekommt jede Person dort von selbst das richtige Telefon. <a href="/konto#arbeitsplatz">PC wählen</a></p>';
        return $o . '</div>';
    }

    /**
     * Tagesliste „Letzte Anrufer“ (Wunsch des Nutzers 21.12.2026): neueste zuerst, Name nur bei genau einem Eintrag im Verzeichnis, „Akte“ und
     * „Zurückrufen“ je ein Klick. $liste aus Anrufer::liste(); verschwindet am Abend des nächsten Praxistags.
     */
    public static function anruferListe(array $liste, string $csrf, bool $waehlen, int $zeigen = 3): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $o = '<h2>Letzte Anrufer ' . self::hilfe('Alle Anrufe von außen mit Uhrzeit und Ergebnis, ohne Faxe, interne Anrufe und eigene Rückrufe. Die Liste ist verschlüsselt gespeichert und wird am Abend des nächsten Praxistags gelöscht.') . '</h2>';
        if (!$liste) return $o . '<p class="leerstand">Heute hat noch niemand angerufen.</p>';
        $wer = $namen = [];
        foreach ((array)(self::$cfg['nebenstellen'] ?? []) as $n) $namen[(string)$n['nummer']] = trim((string)($n['name'] ?? ''));
        $tag = '';
        $zeilen = $rest = '';
        foreach (array_values($liste) as $i => $e) {
            $nr = (string)$e['nummer'];
            $wer[$nr] ??= self::$patienten ? Anrufer::wer($nr) : ['name' => '', 'fuer' => '', 'leute' => []];
            $z = '';
            $fuer = $wer[$nr]['fuer'];
            if (date('Y-m-d', $e['zeit']) !== $tag) {
                $tag = date('Y-m-d', $e['zeit']);
                $z .= '<li class="tf-tag">' . $h($tag === date('Y-m-d') ? 'Heute' : ($tag === date('Y-m-d', strtotime('yesterday')) ? 'Gestern' : ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'][(int)date('N', $e['zeit']) - 1] . ', ' . date('d.m.', $e['zeit']))) . '</li>';
            }
            [$text, $ton] = Anrufer::ERGEBNIS[$e['art']];
            $name = $wer[$nr]['name'];
            $platz = $e['telefon'] !== '' ? ' · ' . (($namen[$e['telefon']] ?? '') !== '' ? $namen[$e['telefon']] : 'Telefon ' . $e['telefon']) : '';
            $leute = $wer[$nr]['leute'];
            $z .= '<li><time>' . date('H:i', $e['zeit']) . '</time><span class="tf-wer"><strong>' . $h($name !== '' ? $name : ($nr === '' ? 'Nummer unterdrückt' : $nr)) . '</strong><small>' . ($name !== '' ? $h($nr) . ' · ' : ($fuer === '' && $leute && count($leute) > 1 ? count($leute) . ' Patienten mit dieser Nummer · ' : ''))
                . ($fuer !== '' ? $h('ruft an ' . $fuer) . ' · ' : '')
                . '<span class="tf-erg ' . $ton . '">' . $h($text) . '</span>' . $h($platz) . (($e['vorgang'] ?? '') !== '' && self::$vorgaenge !== null && Vorgaenge::ort((string)$e['vorgang']) !== null ? ' · <a href="' . $b . '/?id=' . $h((string)$e['vorgang']) . '">Anliegen öffnen</a>' : '') . '</small></span><span class="tf-knopfpaar">';
            if (count($leute) === 1) $z .= '<button type="button" class="ib tf-akte" data-akte="' . $h(ltrim((string)$leute[0]['nummer'], '0')) . '" title="Akte in T2med öffnen" aria-label="Akte von ' . $h(Verzeichnis::name($leute[0])) . ' öffnen">' . self::sym('oeffnen') . '</button>';
            elseif ($leute) {
                $z .= '<details class="tf-auf"><summary class="ib" title="Akte öffnen: Patient wählen" aria-label="Akte öffnen: Patient wählen">' . self::sym('oeffnen') . '</summary><div class="tf-auf-pop">';
                foreach ($leute as $p) $z .= '<button type="button" class="secondary mit-icon tf-akte" data-akte="' . $h(ltrim((string)$p['nummer'], '0')) . '">' . self::sym('oeffnen') . $h(Verzeichnis::name($p) . ($p['geburt'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '')) . '</button>';
                $z .= '</div></details>';
            }
            if ($waehlen && $nr !== '') $z .= '<form method="post" action="' . $b . '/anrufe" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="anrufen"><input type="hidden" name="nummer" value="' . $h($nr) . '">'
                . '<button type="submit" class="ib" title="' . $h($nr) . ' zurückrufen" aria-label="' . $h($name !== '' ? $name : $nr) . ' zurückrufen">' . self::sym('telefon') . '</button></form>';
            $z .= '</span></li>';
            if ($i < $zeigen) $zeilen .= $z; else $rest .= $z;
        }
        return $o . '<ul class="tf-zeilen">' . $zeilen . '</ul>' . ($rest !== '' ? '<details class="how" data-tf-alle><summary>Alle ' . count($liste) . ' anzeigen</summary><ul class="tf-zeilen">' . $rest . '</ul></details>' : '');
    }

    /** Live-Teil: links Warteschlange, rechts Telefone. */
    public static function anrufeStand(array $stand, string $csrf, bool $waehlen, string $ziel = '/anrufe'): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        if (!($stand['laeuft'] ?? false)) return '<section class="card"><p>' . self::tag('err', 'keine Verbindung') . ' ' . $h((string)($stand['fehler'] ?? 'Die Telefonanlage antwortet nicht.'))
            . (self::$anlage ? ' <a href="' . $b . '/anlage">Zustand ansehen</a>' : '') . '</p></section>';
        $rufen = static fn(string $nr) => $waehlen && $nr !== '' ? '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf)
            . '"><input type="hidden" name="aktion" value="anrufen"><input type="hidden" name="nummer" value="' . $h($nr) . '"><button type="submit" class="ib" title="' . $h($nr) . ' zurückrufen" aria-label="' . $h($nr) . ' zurückrufen">' . self::sym('telefon') . '</button></form>' : '';
        $w = $stand['warteschlange'];
        $o = '<div class="tf-live"><section class="card"><h2>Warteschlange ' . self::tag($w ? 'warn' : 'ok', $w ? count($w) . ' ' . (count($w) === 1 ? 'wartet' : 'warten') : 'niemand wartet') . '</h2>';
        if ($w) {
            $o .= '<ol class="tf-zeilen">';
            foreach ($w as $x) $o .= '<li>' . self::anrufer($x['wahl'], $x['nummer'], 'wartet ' . $x['warten'], $rufen($x['wahl']), $x['schlange'] !== 'praxis' ? self::tag('err', 'ROT') . ' ' : '') . '</li>';
            $o .= '</ol>';
        }
        $o .= '<p class="muted">Im Sprachmenü: ' . (int)$stand['sprachmenue'] . ' Anrufer' . '</p></section><section class="card"><h2>Telefone</h2>';
        if (!$stand['telefone']) return $o . '<p class="leerstand">Es ist noch kein Telefon angelegt. ' . self::einstLink('/einstellungen?b=telefone&neu=1', 'Erstes Telefon anlegen') . '</p></section></div>';
        $o .= '<ul class="tf-zeilen">';
        $text = ['frei' => 'frei', 'klingelt' => 'klingelt', 'belegt' => 'im Gespräch', 'aus' => 'nicht angemeldet'];
        foreach ($stand['telefone'] as $t) {
            $spricht = $t['art'] === 'belegt' && $t['partner'] !== '';
            $o .= '<li class="tf-tel-' . $h($t['art']) . '"><span class="tf-geraet"><span class="tf-punkt" aria-hidden="true"></span>' . $h($t['nummer'] . ' ' . $t['name']) . '</span>'
                . ($spricht ? self::anrufer($t['partner'], $t['partner'], $t['dauer']) : '<span>' . $h($text[$t['art']]) . '</span>') . '</li>';
        }
        return $o . '</ul></section></div>';
    }

    /**
     * Anrufer als Zeile wie unter „Letzte Anrufer“: Name (genau ein Patient im Verzeichnis), darunter Nummer und $dazu; rechts „Akte öffnen“ und $knopf.
     * Unbekannt: „Im Verzeichnis suchen“. Ohne Recht „patienten“ nur die Nummer. $vor = fertiges HTML vor dem Namen.
     */
    protected static function anrufer(string $nummer, string $anzeige, string $dazu = '', string $knopf = '', string $vor = ''): string {
        $h = 'tf_h';
        $extern = self::$patienten && $nummer !== '' && !preg_match('/^\d{2,4}$/D', $nummer);
        $p = $extern ? Verzeichnis::nachNummer($nummer) : null;
        $ausk = $extern && !$p ? Verzeichnis::auskunft($nummer, 50) : [];     // Auskunftsperson: ihr Name, „ruft an für …“; die Akte öffnet niemand von selbst
        if ($ausk) {
            $fuer = count($ausk) === 1 ? Verzeichnis::name($ausk[0]['patient']) : count($ausk) . ' Patienten';
            $name = Verzeichnis::auskunftName($ausk);
            $o = array_values(array_filter([$name !== '' ? $anzeige : '', 'ruft an für ' . $fuer, count($ausk) === 1 && $ausk[0]['umfang'] === 'termine' ? 'Auskunft nur zu Terminen und Rezepten' : '', $dazu], static fn($x) => $x !== ''));
            if (count($ausk) === 1 && ($nr = ltrim((string)$ausk[0]['patient']['nummer'], '0')) !== '') $knopf = '<button type="button" class="ib tf-akte" data-akte="' . $h($nr) . '" title="Akte in T2med öffnen" aria-label="Akte von ' . $h($fuer) . ' öffnen">' . self::sym('oeffnen') . '</button>' . $knopf;
            return '<span class="tf-wer">' . $vor . '<strong>' . $h($name !== '' ? $name : $anzeige) . '</strong><small>' . $h(implode(' · ', $o)) . '</small></span>' . ($knopf !== '' ? '<span class="tf-knopfpaar">' . $knopf . '</span>' : '');
        }
        $klein = array_map($h, array_filter([$p ? $anzeige : '', $dazu], static fn($x) => $x !== ''));
        if ($extern && !$p && Verzeichnis::stand()['anzahl'] > 0) $klein[] = '<button type="button" class="link small tf-suchen" data-suche="' . $h($nummer) . '">Im Verzeichnis suchen</button>';
        if ($p && $p['nummer'] !== '') $knopf = '<button type="button" class="ib tf-akte" data-akte="' . $h($p['nummer']) . '" title="Akte in T2med öffnen" aria-label="Akte von ' . $h(Verzeichnis::name($p)) . ' öffnen">' . self::sym('oeffnen') . '</button>' . $knopf;
        return '<span class="tf-wer">' . $vor . '<strong>' . $h($p ? Verzeichnis::name($p) : $anzeige) . '</strong><small>' . implode(' · ', $klein) . '</small></span>' . ($knopf !== '' ? '<span class="tf-knopfpaar">' . $knopf . '</span>' : '');
    }

    protected static function wert(mixed $v): string { return is_scalar($v) ? trim((string)$v) : ''; }

    /** Gründe aus lib/telefon-ereignisse (STAND_GRUENDE), warum am PC kein Fenster „Akte öffnen“ kam: [Stufe, Text, Weg zur Stelle, Text des Verweises]. */
    public const ANRUF_GRUENDE = [
        'angeboten' => ['ok', 'Fenster angeboten'],
        'kein_platz' => ['warn', 'Dieses Telefon gehört noch zu keinem PC.', '/hilfe/arbeitsplatz#zuordnung', 'PC zuordnen'],
        'kein_ordner' => ['err', 'Der Server kann den PCs noch nichts schicken. Bitte Praxisherz aktualisieren; bleibt der Hinweis, hilft die Person, die den Server eingerichtet hat.', '/verwaltung/updates', 'Updates öffnen'],
        'unterdrueckt' => ['warn', 'Nummer unterdrückt oder nicht lesbar'],
        'unbekannt' => ['warn', 'Nummer zu keinem Patienten im Verzeichnis'],
        'viele' => ['warn', 'Nummer gehört zu mehr als 50 Patienten'],
        'ohne_nummer' => ['warn', 'Patient ohne Patientennummer.', '/verwaltung/patienten?ansicht=einlesen', 'Liste aus T2med einlesen'],
        'aus' => ['warn', '„Akte des Anrufers am PC anbieten“ war ausgeschaltet.', '/einstellungen?b=anrufakte', 'Zum Schalter'],
        'verzeichnis' => ['err', 'Das Verzeichnis ließ sich nicht lesen.', '/verwaltung/patienten', 'Verzeichnis öffnen'],
    ];

    /** Die letzten Anrufe an Telefonen mit dem Ergebnis für „Akte öffnen“ am PC – ohne Nummern und Namen (Wunsch des Nutzers 21.12.2026). */
    public static function anrufStand(): string {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/anruf-stand.json'), true);
        $zeilen = '';
        foreach (is_array($d) ? array_slice($d, 0, 15) : [] as $e) {
            if (!is_array($e) || !is_int($e['zeit'] ?? null) || !preg_match('/^\d{2,8}$/D', (string)($e['telefon'] ?? '')) || !isset(self::ANRUF_GRUENDE[$e['grund'] ?? ''])) continue;
            [$stufe, $text] = self::ANRUF_GRUENDE[$e['grund']];
            $weg = isset(self::ANRUF_GRUENDE[$e['grund']][2]) ? ' ' . self::einstLink(self::ANRUF_GRUENDE[$e['grund']][2], self::ANRUF_GRUENDE[$e['grund']][3]) : '';
            $zeilen .= '<tr><td>' . tf_h(date('d.m. H:i:s', $e['zeit'])) . '</td><td>' . tf_h((string)$e['telefon']) . '</td><td>' . self::tag($stufe, $stufe === 'ok' ? 'ja' : 'nein') . ' ' . tf_h($text) . $weg . '</td></tr>';
        }
        $kopf = '<h3>Letzte Anrufe: Fenster „Akte öffnen“ am PC?</h3>';
        if ($zeilen === '') return $kopf . '<p class="muted">Noch kein Anruf von außen an einem Telefon gesehen. Kommt auch nach einem Anruf nichts, läuft ein Teil der Telefonanlage nicht. ' . self::einstLink('/anlage', 'Zustand der Anlage ansehen') . '</p>';
        return $kopf . '<p class="muted">Ohne Rufnummern und Namen. „Fenster angeboten“ heißt: Der Server hat es für den Arbeitsplatz bereitgestellt – kommt es am PC trotzdem nicht, '
            . 'läuft dort kein aktueller Praxisherz-Agent oder der PC ist nicht dieser Arbeitsplatz.</p><table class="tf-tabelle"><tr><th>Zeit</th><th>Telefon</th><th>Ergebnis</th></tr>' . $zeilen . '</table>';
    }

    /** Einstellungen → „Verzeichnis“ (nur Admins). */
    protected static function verzeichnisFold(string $csrf, array $t2med): string {
        $h = 'tf_h';
        $st = Verzeichnis::stand();
        $e = Verzeichnis::einstellungen();
        $zustand = $st['patienten'] > 0 ? self::tag('ok', number_format($st['patienten'], 0, ',', '.') . ' Patienten') : self::tag('opt', 'leer');
        $i = \PraxisherzModul::quellen(['datei', 'sicherung'], 'Quelle', 'je nachdem, was unter Praxis → Verzeichnis eingestellt ist') . '<p>Das Telefon liest das <a href="/verwaltung/patienten">Verzeichnis</a> (Patienten und feste Nummern) für die Namen der Anrufer, die Suche und die Zuordnung der Anliegen.</p>'
            . ($st['anzahl'] === 0 ? '<p>Es ist noch leer. ' . tf_modul()->ziel('verzeichnis-einlesen', '', 'Liste aus T2med einlesen') . '</p>' : '');
        if ($t2med['eingerichtet'] && ($t2med['ohne_schluessel'] ?? false)) $i .= '<p class="error">' . $h(T2med::OHNE_SCHLUESSEL) . '</p>';
        if ($st['zeit'] > 1) $i .= '<p>Liste aus T2med zuletzt eingelesen: ' . $h(date('d.m.Y H:i', $st['zeit'])) . '.</p>';
        $i .= '<p class="muted">Ortsvorwahl: ' . ($e['ortsvorwahl'] !== '' ? $h($e['ortsvorwahl']) : 'nicht eingetragen – mit Sprachmenü lehnt die Anlage Nummern ohne 0 dann ab') . '. <a href="/verwaltung/patienten?ansicht=einstellungen">Ändern</a></p>';
        $form = self::haken('anrufername', 'Namen am Telefon anzeigen', $e['anrufername'], 'Bei Anrufen von außen und beim Rauswählen (am Telefon und vom PC) zeigt das Telefon „Nachname, Vorname“, wenn die Nummer genau zu einem Eintrag im Verzeichnis passt.');
        $i .= self::formular($csrf, 'verzeichnis-speichern', $form, 'Speichern', 'tf-form tf-schmal')
            . '<p class="muted">Das Fenster mit „Akte öffnen“ beim Klingeln: ' . self::einstLink('/einstellungen?b=anrufakte', 'Akte des Anrufers am PC') . '</p>';
        return self::karte('verzeichnis', 'Verzeichnis', $zustand, $i);
    }

    /** Einstellungen → „Akte des Anrufers am PC“ (nur Admins): Schalter und die letzten Anrufe mit dem Ergebnis. */
    protected static function anrufakteFold(string $csrf): string {
        $an = Verzeichnis::einstellungen()['anrufakte'];
        $form = self::haken('anrufakte', 'Akte des Anrufers am PC anbieten', $an, 'Klingelt das Telefon eines Arbeitsplatzes (Zuordnung unter „Einrichtung → Arbeitsplätze → PCs“), zeigt der Praxisherz-Agent am PC ein kleines Fenster mit „Akte öffnen“: bei genau einem passenden Patienten diesen, bei zwei oder drei Patienten mit derselben Nummer alle zur Auswahl. Ohne Treffer zeigt das Fenster nur die Nummer. Ausgeschaltet kommt es nur noch an Tischtelefonen mit „Annehmen am PC“.');
        return self::karte('anrufakte', 'Akte des Anrufers am PC', $an ? self::tag('ok', 'an') : self::tag('opt', 'aus'), self::formular($csrf, 'anrufakte-speichern', $form, 'Speichern', 'tf-form tf-schmal') . self::anrufStand());
    }
}
