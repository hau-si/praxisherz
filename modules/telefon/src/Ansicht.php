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
    /** Recht „vorgaenge“: Reiter „Antworttexte“ unter Einstellungen. */
    public static bool $antworttexte = false;

    /** Knöpfe im Seitenkopf (Entwurf A, 29.11.2026): Tägliches vorn, alles zum Einrichten hinter „Einstellungen“. */
    public const SEITEN = ['/' => 'Start', '/sms' => 'SMS', '/anrufe' => 'Anrufe', '/telefonbuch' => 'Telefonbuch', '/statistik' => 'Statistik', '/einstellungen' => 'Einstellungen'];
    /** Unterseiten hinter „Einstellungen“ (Reiter unter dem Seitenkopf). */
    public const EINRICHTUNG = ['/einstellungen' => 'Einstellungen', '/anlage' => 'Zustand der Anlage', '/rufgruppen' => 'Rufgruppen', '/sprachmenue' => 'Sprachablauf',
        '/antworttexte' => 'Antworttexte'];
    /**
     * Bereiche der Einstellungen (Entwurf A, Wahl des Nutzers 02.12.2026): links eine Leiste mit Zwischenüberschriften, rechts genau ein Bereich.
     * Je Eintrag: Seite, Bereich (?b=…, leer = ganze Seite), Titel, nur für Admins.
     */
    public const BEREICHE = [
        'Anschluss' => [['/einstellungen', 'rufnummern', 'Rufnummern', true], ['/einstellungen', 'leitungen', 'Leitungen', true], ['/einstellungen', 'kanaele', 'Kanäle und Warteschlange', true],
            ['/einstellungen', 'netz', 'Netz', true]],
        'Geräte' => [['/einstellungen', 'telefone', 'Telefone', false], ['/rufgruppen', '', 'Rufgruppen', false], ['/einstellungen', 'pc', 'Wählen am PC', true],
            ['/anlage', '', 'Zustand der Anlage', false]],
        'Ansage' => [['/sprachmenue', '', 'Sprachablauf', false], ['/einstellungen', 'sprachmenue', 'Sprachmenü und Stimme', true]],
        'Anliegen' => [['/einstellungen', 'aufnahme', 'Aufnahme', true], ['/antworttexte', '', 'Antworttexte', false], ['/einstellungen', 'verzeichnis', 'Patienten aus T2med', true],
            ['/einstellungen', 'ki', 'KI: Zusammenfassung und Gespräch', true]],
    ];
    /** Bereich, in dem das Ergebnis einer Aktion steht (wenn die Adresse keinen nennt). */
    public const BEREICH_ZUR_AKTION = ['leitung-speichern' => 'leitungen', 'leitung-loeschen' => 'leitungen', 'zwecke-speichern' => 'rufnummern', 'kanaele-speichern' => 'kanaele', 'ws-abmelden' => 'kanaele', 'pc-favoriten' => 'pc', 'netz-speichern' => 'netz',
        'sprachmenue-speichern' => 'sprachmenue', 'piper-einrichten' => 'sprachmenue', 'piper-entfernen' => 'sprachmenue', 'kokoro-einrichten' => 'sprachmenue', 'kokoro-entfernen' => 'sprachmenue',
        'ansagen-erzeugen' => 'sprachmenue', 'whisper-einrichten' => 'aufnahme', 'whisper-entfernen' => 'aufnahme', 'ohne-whisper' => 'aufnahme', 'nebenstellen-anlegen' => 'telefone', 'nebenstelle-speichern' => 'telefone',
        'nebenstelle-mac' => 'telefone', 'nebenstelle-geraet' => 'telefone', 'telefone-alle' => 'telefone', 'firmware-quelle' => 'telefone', 'nebenstelle-loeschen' => 'telefone', 'passwort-neu' => 'telefone', 'zugang-zeigen' => 'telefone', 'telefon-neu' => 'telefone', 'firmware-link' => 'telefone', 'firmware-pruefen' => 'telefone', 'prov-speichern' => 'telefone', 'firmware-loeschen' => 'telefone', 'tasten-speichern' => 'telefone', 'nebenstelle-tasten' => 'telefone',
        'prov-schluessel-neu' => 'telefone', 'verzeichnis-speichern' => 'verzeichnis', 'wartemusik' => 'wartemusik', 'ki-speichern' => 'ki', 'live-speichern' => 'ki',
        'einfach-speichern' => 'e-ablauf'];
    /** Gewählter Bereich (?b=…), Einstellungen der Anlage und Zustand für die Punkte der Leiste, Admin. */
    public static string $bereich = '';
    public static ?array $cfg = null;
    public static ?bool $laeuft = null;
    public static bool $admin = false;
    private const TITEL = ['/' => 'Anliegen', '/anlage' => 'Telefonanlage', '/anrufe' => 'Anrufe', '/rufgruppen' => 'Rufgruppen', '/sprachmenue' => 'Sprachablauf', '/antworttexte' => 'Antworttexte',
        '/statistik' => 'Statistik', '/einstellungen' => 'Einstellungen', '/vorgaenge' => 'Anliegen', '/telefonbuch' => 'Telefonbuch', '/sms' => 'SMS an Patienten'];
    /** Recht „status“ (oder Einstellungen/Admin): Reiter „Zustand der Anlage“. */
    public static bool $anlage = false;

    /** Gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3): gleiche Bedeutung = gleiches Symbol in allen Modulen. */
    protected static function sym(string $name): string { tf_modul(); return \PraxisherzModul::symbol($name); }

    /** Hilfe-Knopf „?“ der Basis (PraxisherzModul::hilfe, core_api 3): lange Erklärung erst auf Klick. */
    protected static function hilfe(string $text): string { tf_modul(); return \PraxisherzModul::hilfe($text); }

    /** Symbole der Unterseiten und Knöpfe: eigener Name → Name in der gemeinsamen Tabelle. */
    public static function symbol(string $route): string {
        return self::sym(['/' => 'start', '/anrufe' => 'telefon', '/telefonbuch' => 'person', 'liste' => 'liste', '/anlage' => 'bildschirm', 'dreh' => 'aktualisieren', 'haken' => 'haken', 'person' => 'person', 'arzt' => 'arzt', 'zurueck' => 'rueckgaengig', 'flagge' => 'flagge',
            'oeffnen' => 'verlauf', '/rufgruppen' => 'team', '/sms' => 'sms', '/sprachmenue' => 'notiz', '/statistik' => 'statistik', '/einstellungen' => 'einstellungen'][$route] ?? '');
    }

    /** Runder Löschknopf (docs/MODUL-GESTALTUNG.md, Knöpfe A): fragt beim ersten Klick an der Stelle nach (core.js, data-loeschen). */
    protected static function loeschKnopf(string $titel, string $frage = 'Wirklich löschen?'): string {
        return '<button class="ib rot" type="submit" title="' . tf_h($titel) . '" aria-label="' . tf_h($titel) . '" data-loeschen="' . tf_h($frage) . '">' . self::sym('loeschen') . '</button>';
    }

    /** Darf der Benutzer die Unterseite sehen (Knopf im Seitenkopf bzw. Reiter unter „Einstellungen“)? */
    protected static function sichtbar(string $route): bool {
        return match ($route) {
            '/' => true, '/sms' => self::$antworttexte, '/anrufe' => self::$anrufe, '/telefonbuch' => self::$patienten, '/rufgruppen' => self::$rufgruppen, '/anlage' => self::$anlage,
            '/sprachmenue' => self::$sprachmenue, '/statistik' => self::$statistik,
            '/einstellungen' => self::$einstellungen, '/antworttexte' => self::$antworttexte, default => false,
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
                '/statistik' => self::$startseite && $route !== '/statistik' ? null : '/statistik',
                default => $r,
            };
            if ($ziel === null || (!self::sichtbar($ziel) && $ziel !== $route)) continue;
            $aktuell = $r === '/einstellungen' ? $gruppe : ($r === $route || ($r === '/' && $route === '/vorgaenge'));
            $zahl = $r === '/' && self::$vorgaenge ? '<span class="zaehler">' . self::$vorgaenge . '</span>' : '';
            $links .= '<a class="button ' . ($aktuell ? 'primary' : 'secondary') . ' mit-icon" href="' . $b . $ziel . '"' . ($aktuell ? ' aria-current="page"' : '') . '>'
                . self::symbol($r) . tf_h($titel) . $zahl . '</a>';
        }
        $unter = '';
        return '<header class="seitenkopf"><div><p class="eyebrow">Telefon</p><h1>' . tf_h($ueberschrift ?? self::TITEL[$route] ?? 'Telefon') . '</h1></div>'
            . '<nav class="start-tools" aria-label="Telefon">' . $links . '</nav>' . (in_array($route, ['/', '/vorgaenge'], true) && self::$startseite ? '' : self::suchfeld()) . '</header>' . $unter
            . '<div id="tf-laden" class="tf-laden" hidden role="status"></div>';
    }

    /** Sichtbare Bereiche der Einstellungen: Zwischenüberschrift → Einträge [Seite, Bereich, Titel]. */
    protected static function bereiche(string $route = ''): array {
        $o = [];
        foreach (self::BEREICHE as $gruppe => $liste) {
            foreach ($liste as [$r, $b, $titel, $nurAdmin]) {
                if ($nurAdmin && !self::$admin) continue;
                if (!self::sichtbar($r) && $r !== $route) continue;
                $o[$gruppe][] = [$r, $b, $titel];
            }
        }
        return $o;
    }

    /** Zustandspunkt eines Bereichs: rot = fehlt, gelb = offen, grau = ausgeschaltet, sonst grün. Nur aus Einstellungen, nie Inhalte. */
    protected static function punkt(string $route, string $b): string {
        $c = self::$cfg;
        try {
            if ($route === '/anlage') return self::$laeuft === false ? 'rot' : '';
            if ($route !== '/einstellungen' || $c === null) return '';
            return match ($b) {
                'leitungen' => ($c['leitungen'] ?? []) ? '' : 'rot',
                'rufnummern' => (($c['telefon']['leitung_ein'] ?? '') !== '' || ($c['fax']['leitung'] ?? '') !== '') ? '' : 'rot',
                'telefone' => ($c['nebenstellen'] ?? []) ? '' : 'rot',
                'netz' => ($c['netz']['lokal'] ?? '') !== '' ? '' : 'gelb',
                'einrichtung' => ($c['provisionierung']['aktiv'] ?? false) ? '' : 'grau',
                'tasten' => ($c['tasten'] ?? []) || array_filter($c['nebenstellen'] ?? [], fn($n) => is_array($n['tasten'] ?? null)) ? '' : 'grau',
                'sprachmenue' => ($c['kienzlefon']['aktiv'] ?? false) ? '' : 'grau',
                'aufnahme' => Anlage::aufnahmeAn() ? '' : 'grau',
                'verzeichnis' => Verzeichnis::stand()['anzahl'] > 0 ? '' : 'grau',
                'ki' => Ki::an() ? '' : 'grau',
                default => '',
            };
        } catch (\Throwable) {
            return '';
        }
    }

    /** Bereich, der auf „Einstellungen“ ohne Wahl zuerst erscheint: Rotes zuerst, dann Gelbes, sonst der erste. */
    protected static function ersterBereich(): string {
        $alle = [];
        foreach (self::bereiche() as $liste) foreach ($liste as [$r, $b]) if ($r === '/einstellungen') $alle[] = $b;
        foreach (['rot', 'gelb'] as $farbe) foreach ($alle as $b) if (self::punkt('/einstellungen', $b) === $farbe) return $b;
        return $alle[0] ?? 'telefone';
    }

    /** Beginn des Einstellungs-Gerüsts (gleiche Klassen wie [data-einst] der Basis, aber vom Server gebaut, weil die Bereiche auf mehreren Seiten liegen). */
    protected static function einstAuf(string $route, string $bereich = ''): string {
        $base = tf_h(tf_basis());
        $nav = '';
        foreach (self::bereiche($route) as $gruppe => $liste) {
            $nav .= '<small class="einst-gruppe">' . tf_h($gruppe) . '</small>';
            foreach ($liste as [$r, $b, $titel]) {
                $an = $r === $route && $b === $bereich;
                $nav .= '<a href="' . $base . $r . ($b !== '' ? '?b=' . $b : '') . '"' . ($b !== '' ? ' data-b="' . $b . '"' : '') . ($an ? ' class="an" aria-current="page"' : '') . '><i class="' . trim('einst-pkt ' . self::punkt($r, $b)) . '"></i>' . tf_h($titel) . '</a>';
            }
        }
        return '<div class="einst-an tf-einst"><nav class="einst-nav" aria-label="Bereiche der Einstellungen">' . $nav . '</nav><div class="einst-inhalt">';
    }

    protected static function einstZu(): string { return '</div></div>'; }

    /** Ein Bereich als Karte: Überschrift mit Zustand, darunter der Inhalt. */
    protected static function karte(string $id, string $titel, string $zustand, string $inhalt): string {
        return '<section class="card tf-bereich" id="' . $id . '"><h2>' . tf_h($titel) . ' ' . $zustand . '</h2><div class="tf-body">' . $inhalt . '</div></section>';
    }

    /** Suchfeld (Entwurf C): Treffer klappen darunter auf; Pfeile und Enter = Akte des markierten Treffers. */
    protected static function suchfeld(): string {
        if (!self::$patienten) return '';
        $b = tf_h(tf_basis());
        return '<div class="tf-suche" data-quelle="' . $b . '/patienten/suche" data-waehlen="' . (self::$waehlen ? $b . '/anrufe/waehlen' : '') . '" data-csrf="' . tf_h(self::$csrf) . '" data-modul="telefon">'
            . '<input type="search" id="tf-suche" autocomplete="off" maxlength="100" placeholder="' . (self::$waehlen ? 'Name suchen oder Nummer wählen' : 'Name oder Nummer suchen') . '" aria-label="' . (self::$waehlen ? 'Patient suchen oder Nummer wählen' : 'Patient suchen') . '">'
            . '<div class="tf-treffer" hidden role="listbox"></div></div>';
    }

    protected static function meldungen(?string $meldung, ?string $fehler): string {
        return ($meldung ? '<p class="notice" role="status">' . tf_h($meldung) . '</p>' : '') . ($fehler ? '<p class="error" role="alert">' . tf_h($fehler) . '</p>' : '');
    }

    protected static function zweckeVon(array $cfg, string $id): array {
        $z = [];
        if ($cfg['fax']['leitung'] === $id) $z[] = 'Fax';
        if ($cfg['telefon']['leitung_ein'] === $id) $z[] = 'Telefon eingehend';
        if (($cfg['telefon']['leitung_aus'] ?: $cfg['telefon']['leitung_ein']) === $id && $cfg['telefon']['leitung_ein'] !== '') $z[] = 'Telefon ausgehend';
        if ($cfg['ueberlauf']['leitung'] === $id) $z[] = 'Überlauf';
        foreach ((array)($cfg['durchwahlen'] ?? []) as $d) if (($d['leitung'] ?? '') === $id) { $z[] = 'Direktdurchwahl'; break; }
        return $z;
    }

    protected static function regTag(?string $s): string {
        return match ($s) {
            'Registered' => self::tag('ok', 'angemeldet'),
            null, '' => self::tag('warn', 'unbekannt'),
            'Rejected' => self::tag('err', 'abgelehnt (Zugangsdaten?)'),
            default => self::tag('err', 'nicht angemeldet'),
        };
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
        $o = '<div class="tf">' . self::kopfzeile($route, 'Telefonanlage') . self::meldungen($meldung, $fehler);
        $einst = $route === '/anlage';
        if ($einst) $o .= self::einstAuf('/anlage');
        $laeuft = (bool)($status['laeuft'] ?? false);
        $o .= '<section class="card"><h2>Anlage</h2><p>' . ($laeuft ? self::tag('ok', 'läuft') : self::tag('err', 'läuft nicht'))
            . ($laeuft ? ' <span class="muted">Gespräche gerade: ' . (int)($status['gespraeche'] ?? 0) . ' · in der Warteschlange: ' . (int)($status['wartend'] ?? 0) . '</span>' : '')
            . '</p>' . ($laeuft ? '' : '<p class="muted">Prüfen auf dem Server: <code>sudo journalctl -u praxisherz-telefon-asterisk -n 30 --no-pager</code></p>')
            . ($kanaele !== null ? self::kanaeleTeil($kanaele, $csrf) : '') . '</section>';
        $o .= '<section class="card"><h2>Leitungen</h2>';
        if (!$cfg['leitungen']) {
            $o .= '<p class="muted leerstand">Noch keine Leitung eingetragen.' . ($einstellungen ? ' <a href="' . $h(tf_basis()) . '/einstellungen?b=leitungen">Jetzt eintragen</a>' : '') . '</p>';
        } else {
            $o .= '<table class="tf-tabelle"><tr><th>Leitung</th><th>Anbieter</th><th>Verwendet für</th><th>Zustand</th></tr>';
            foreach ($cfg['leitungen'] as $l) {
                $z = self::zweckeVon($cfg, $l['id']);
                $o .= '<tr><td>' . $h($l['name'] ?: $l['id']) . '</td><td>' . $h(Anlage::ANBIETER[$l['anbieter']] ?? $l['anbieter']) . '</td><td>' . $h($z ? implode(', ', $z) : '–')
                    . '</td><td>' . ($laeuft ? self::regTag($status['leitungen'][$l['id']] ?? null) : '–') . '</td></tr>';
            }
            $o .= '</table>';
        }
        $o .= '</section><section class="card"><h2>Telefone</h2>';
        if (!$cfg['nebenstellen']) {
            $o .= '<p class="muted leerstand">Noch keine Telefone angelegt.</p>';
        } else {
            $o .= '<table class="tf-tabelle"><tr><th>Nebenstelle</th><th>Name</th><th>Warteschlange</th><th>Angemeldet</th></tr>';
            foreach ($cfg['nebenstellen'] as $n) {
                $s = $status['telefone'][$n['nummer']] ?? '';
                $o .= '<tr><td>' . $h($n['nummer']) . '</td><td>' . $h($n['name']) . '</td><td>' . ($n['warteschlange'] ? 'ja' : 'nein') . '</td><td>'
                    . (!$laeuft ? '–' : ($s === 'Avail' ? self::tag('ok', 'ja') : ($s === '' ? self::tag('warn', 'nein') : self::tag('warn', $s)))) . '</td></tr>';
            }
            $o .= '</table>';
        }
        $o .= '</section>';
        if ($cfg['fax']['leitung'] !== '') {
            $o .= '<section class="card"><h2>Fax</h2><p>Faxnummer ' . $h($cfg['fax']['nummer']) . ' · '
                . ($faxBereit ? self::tag('ok', 'Modul Dokumente verbunden') : self::tag('warn', 'Modul Dokumente fehlt (Einrichtung → Module): dort werden Faxe gesendet und empfangen')) . '</p></section>';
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

    /** SMS an den Anrufer (Nachrichten-Ausgang der Basis): Stand der letzten SMS und ein aufklappbares Formular mit Textvorschlag. */
    protected static function smsTeil(array $v, string $bereich, string $csrf, array $sms, bool $akte = false, ?array $patient = null): string {
        $h = 'tf_h';
        $st = $sms['stand'][$v['id']] ?? null;
        $o = '';
        if ($st) {
            $zeit = date('d.m., H:i', (int)$st['zeit']);
            $o .= '<p class="tf-sms-stand">' . match ($st['stand']) {
                'gesendet' => self::tag('ok', 'SMS verschickt') . ' <span class="muted">' . $h($zeit) . ' Uhr</span>',
                'fehler' => self::tag('err', 'SMS nicht verschickt') . ' <span class="muted">' . $h((string)$st['meldung']) . '</span>',
                'wartet' => self::tag('warn', 'SMS wird verschickt …'),
                default => '',
            } . '</p>';
        }
        if (!($sms['bereit'] ?? false)) return $o;
        $d = $v['daten'];
        $nr = Vorgaenge::handynummer(self::wert($d['telefon'] ?? '')) ?: Vorgaenge::handynummer(self::wert($d['id'] ?? ''));
        if ($nr === '') return $o;   // ohne Handynummer keine SMS anbieten (Wunsch des Nutzers 19.12.2026); von Hand geht es über die Seite „SMS“
        $b = $h(tf_basis());
        // Antworttexte (Telefon → Einstellungen → Antworttexte): passende als Knöpfe, ein Klick setzt den Text ein (app.js, data-sms-text).
        $texte = Antworttexte::fuer($v, (array)($sms['praxis_daten'] ?? ['name' => (string)($sms['praxis'] ?? '')]), $sms['antworttexte'] ?? null, $patient);
        $erster = $texte[0]['text'] ?? Vorgaenge::smsVorlage((string)$v['typ'], (string)($sms['praxis'] ?? ''));
        $chips = '';
        foreach ($texte as $i => $t) $chips .= '<button type="button" class="vg-chip' . ($i === 0 ? ' on' : '') . '" data-sms-text="' . $h($t['text']) . '" title="' . $h($t['text']) . '">' . $h($t['titel']) . '</button>';
        // Bis zu drei von der KI vorbereitete Antworten (nur „Sonstiges“): antippen übernimmt den Text ins Feld – geprüft und geschickt wird von Hand.
        $kiChips = '';
        foreach (Ki::antworten($v) as $t) $kiChips .= '<button type="button" class="vg-chip tf-ki-chip" data-sms-text="' . $h($t) . '" title="' . $h($t) . '">' . self::sym('stern') . ' ' . $h(mb_strlen($t) > 46 ? mb_substr($t, 0, 44) . '…' : $t) . '</button>';
        $kiKnopf = $kiChips === '' && Ki::fuerAntwort($v) && in_array($bereich, ['neu', 'bearbeitung', 'offen'], true) && Ki::zustand()['antwort'] && Ki::teile($v, 'lokal');
        $offen = in_array($bereich, ['neu', 'bearbeitung', 'offen'], true);
        // aufgeklappt, sobald eine Handynummer bekannt ist (Text und „erledigt“ sind vorbelegt; gesendet wird erst per Knopf)
        return $o . '<section class="tf-weg tf-sms"><h3>' . self::sym('sms') . ' SMS an den Patienten</h3><form method="post" action="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" class="tf-form">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="vorgang-sms"><input type="hidden" name="id" value="' . $h((string)$v['id']) . '">'
            . ($chips !== '' ? '<div class="vg-chips tf-sms-texte" role="group" aria-label="Antworttexte">' . $chips . '</div>' : '')
            . ($kiChips !== '' ? '<p class="tf-ki-vor muted">Vorschläge der KI – bitte vor dem Senden prüfen:</p><div class="vg-chips tf-sms-texte tf-ki-chips" role="group" aria-label="Vorschläge der KI">' . $kiChips . '</div>' : '')
            . ($kiKnopf ? '<p class="tf-ki-vor"><button class="small secondary" type="submit" name="aktion" value="vorgang-ki-antwort" formnovalidate data-wartet="KI schlägt vor …">' . self::sym('stern') . ' Antworten vorschlagen (KI)</button></p>' : '')
            . '<textarea name="text" rows="4" maxlength="' . Antworttexte::MAX_TEXT . '" required aria-label="Text der SMS">' . $h($erster) . '</textarea>'
            . '<label class="tf-sms-an">an<input name="an" value="' . $h($nr) . '" inputmode="tel" maxlength="20" required aria-label="Handynummer"></label>'
            . ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true, '', 'haken') : '')
            . ($offen && $akte ? self::haken('akte', 'Auch in die Akte (mit dem Text der SMS)', true, '', 'dokument') : '')
            . '<button class="primary mit-icon" type="submit" data-handy="an">' . self::sym('senden') . ($offen ? 'Senden und erledigt' : 'SMS senden') . '</button>'
            . '<small class="muted">Nicht verschlüsselt: keine Befunde oder Diagnosen.' . self::hilfe('Höchstens ' . Antworttexte::MAX_TEXT . ' Zeichen. Die Texte ändern Sie unter Einstellungen → Antworttexte.') . '</small></form></section>';
    }

    /** Einstellungen → Antworttexte: Vorlagen für SMS mit Platzhaltern je Art, dazu das Kürzel für Akteneinträge. */
    public static function antworttexte(array $daten, string $csrf, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $o = '<div class="tf">' . self::kopfzeile('/antworttexte') . self::meldungen($meldung, $fehler) . self::einstAuf('/antworttexte')
            . '<section class="card"><h2>Antworttexte für SMS</h2><p class="muted">An jedem Anliegen stehen die Texte seiner Art und die für „Alle Anliegen“ als Knöpfe. '
            . 'Platzhalter werden beim Einsetzen ausgefüllt; leere Werte fallen weg. SMS sind nicht verschlüsselt – Medikamente oder Fachrichtung nur einsetzen, wenn die Praxis das so will.</p>'
            . '<p class="tf-platzhalter">';
        foreach (Antworttexte::PLATZHALTER as $p => $was) $o .= '<button type="button" class="vg-chip" data-platzhalter="{{' . $p . '}}" title="' . $h($was) . '">{{' . $p . '}}</button> ';
        $o .= '</p><form method="post" class="tf-form tf-antworttexte"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="antworttexte-speichern">';
        $zeile = static function (array $t, bool $neu) use ($h): string {
            $arten = '';
            foreach (Antworttexte::ARTEN as $k => $l) $arten .= '<option value="' . $k . '"' . ($t['art'] === $k ? ' selected' : '') . '>' . $h($l) . '</option>';
            return '<fieldset class="tf-antwort' . ($neu ? ' tf-antwort-neu' : '') . '"><legend>' . ($neu ? 'Neuer Text' : $h($t['titel'])) . '</legend><input type="hidden" name="id[]" value="' . $h($t['id']) . '">'
                . '<div class="tf-reihe"><label>Name<input name="titel[]" maxlength="60" value="' . $h($t['titel']) . '"' . ($neu ? ' placeholder="z. B. Rezept liegt bereit"' : ' required') . '></label>'
                . '<label>Art<select name="art[]">' . $arten . '</select></label></div>'
                . '<label>Text<textarea name="text[]" rows="2" maxlength="' . Antworttexte::MAX_TEXT . '"' . ($neu ? '' : ' required') . '>' . $h($t['text']) . '</textarea></label>'
                . ($neu ? '' : '<label class="check"><input type="checkbox" name="weg[]" value="' . $h($t['id']) . '"> Diesen Text löschen</label>') . '</fieldset>';
        };
        foreach ($daten['texte'] as $t) $o .= $zeile($t, false);
        $o .= $zeile(['id' => '', 'titel' => '', 'art' => 'alle', 'text' => ''], true);
        $o .= '<h3>Signatur für E-Mails</h3><label>Text unter jeder E-Mail-Antwort<textarea name="signatur" rows="5" maxlength="' . Vorgaenge::SIGNATUR_MAX . '" placeholder="' . $h(Vorgaenge::signatur((string)($daten['praxis'] ?? ''))) . '">'
            . $h(Vorgaenge::signaturEigen()) . '</textarea></label><small class="muted">Steht unter jeder Antwort auf eine E-Mail von Patienten, z. B. Gruß, Praxisname, Anschrift, Telefon und Sprechzeiten. Leer = „Mit freundlichen Grüßen“ und der Praxisname.</small>';
        $o .= '<h3>Akteneintrag in T2med</h3><label>Kürzel für Akteneinträge<input name="kuerzel" maxlength="8" value="' . $h($daten['kuerzel']) . '" pattern="[A-Za-z0-9]{1,8}" required></label>'
            . '<small class="muted">Mit diesem Kürzel steht der Eintrag in der T2med-Akte (z. B. TEL).</small>'
            . (!empty($daten['admin']) ? '<label>Patient aus T2med merken<select name="patient_merken">'
                . implode('', array_map(fn ($w, $l) => '<option value="' . $w . '"' . (($daten['patient_merken'] ?? 'platz') === $w ? ' selected' : '') . '>' . $h($l) . '</option>', array_keys(Akte::MERKEN), Akte::MERKEN))
                . '</select></label><small class="muted">Gilt für den Patienten aus „SMS an Patienten“. Je Arbeitsplatz: Öffnet dieselbe Person an einem anderen PC '
                . 'einen anderen Patienten, bleibt hier der eigene. Je Benutzer: Der zuletzt aus T2med geöffnete Patient gilt an allen PCs dieser Person.</small>' : '')
            . (!empty($daten['admin']) ? self::haken('ohne_akte', 'Akteneintrag ohne Aufruf aus der Akte (nur nach Freigabe durch T2med)', !empty($daten['ohne_akte']))
                . '<small class="muted">Ist der Patient im Telefonbuch eindeutig (zwei Merkmale, Name und Geburtsdatum passen zum Anliegen), schreibt „In die Akte“ direkt – '
                . 'ohne die Akte in T2med zu öffnen. T2med prüft Name, Geburtsdatum und Patientennummer noch einmal. Braucht die Anmeldung ohne Aufruf aus der Akte '
                . '(Einrichtung → T2med)' . (empty($daten['ohne_zugang']) ? '; sie ist noch nicht eingerichtet' : '') . '.</small>' : '')
            . '<button class="primary" type="submit">Speichern</button></form></section>' . self::einstZu() . '</div>';
        return $o;
    }

    /**
     * SMS an einen Patienten: links der Patient aus T2med (oder der Hinweis, wie man ihn aufruft) und „Zuletzt gesendet“, rechts Nummer, Antworttexte und Text.
     * $c: patient (null = keiner aufgerufen), bereit, praxis, texte, gesendet, text, an, csrf.
     */
    public static function sms(array $c, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $p = is_array($c['patient'] ?? null) ? $c['patient'] : null;
        $csrf = '<input type="hidden" name="praxisherz-csrf" value="' . $h((string)$c['csrf']) . '">';
        $o = '<div class="tf">' . self::kopfzeile('/sms') . self::meldungen($meldung, $fehler);
        if ($p !== null) {
            // Patientenkarte der Basis oben über der Seite (rot mit Herz „T2med“, Klick öffnet die Akte); Mülltonne = diesen Patienten vergessen
            tf_modul();
            $geb = (string)$p['geburt'] !== '' ? date('d.m.Y', (int)strtotime((string)$p['geburt'])) : '';
            $o .= \PraxisherzModul::patientKarte(['name' => trim($p['vorname'] . ' ' . $p['nachname']), 't2med' => true, 'nummer' => (string)$p['nummer'], 'modul' => 'telefon',
                'csrf' => (string)$c['csrf'], 'klasse' => 'tf-sms-pk', 'info' => implode(' · ', array_filter([$geb !== '' ? 'geb. ' . $geb : '', (string)$p['nummer'] !== '' ? 'Nr. ' . $p['nummer'] : '']))],
                '<form method="post" action="' . $b . '/sms">' . $csrf . '<input type="hidden" name="aktion" value="sms-vergessen">' . \PraxisherzModul::patientWeg('Patient vergessen', '', 'submit') . '</form>');
        }
        // Ohne Aufruf aus T2med: Patientenwahl der Basis (Telefonbuch oder von Hand, gilt im ganzen Tab); mit Patientennummer lädt die Seite
        // mit ?nr= neu und bietet dessen Handynummern aus dem Telefonbuch an (ohne Akteneintrag).
        $buch = $p === null && is_array($c['buch'] ?? null) ? $c['buch'] : null;
        if ($p === null && !empty($c['wahl'])) $o .= '<div id="tf-sms-wahl" class="tf-sms-wahl" data-nr="' . $h((string)($c['nr'] ?? '')) . '"></div>';
        $o .= '<div class="tf-sms-seite"><div>';
        if ($buch !== null) {
            $o .= '<section class="card tf-sms-patient"><h2>Patient aus dem Telefonbuch</h2><p>Die Nummern rechts stammen aus dem Telefonbuch. Ohne Aufruf aus T2med kommt kein Eintrag in die Akte.</p></section>';
        } elseif ($p === null) {
            $o .= '<section class="card tf-sms-patient"><h2>Kein Patient aufgerufen</h2><p>Öffnen Sie in T2med die Akte des Patienten und klicken Sie in der Funktionsleiste auf <strong>SMS an Patienten</strong>. '
                . 'Der Patient erscheint dann hier mit seinen Handynummern.</p><p class="muted small">Die Aufrufadresse für T2med steht unter Einrichtung → T2med → Drittanbieter-Anbindung. Ohne Aufruf können Sie rechts eine Nummer von Hand eintragen.</p></section>';
        }
        $o .= '<section class="card"><h2>Zuletzt gesendet</h2>';
        if (!$c['gesendet']) $o .= '<p class="leerstand">Heute noch keine SMS von Ihnen.</p>';
        else {
            $o .= '<ul class="tf-sms-liste">';
            foreach ($c['gesendet'] as $e) {
                $st = (string)($e['stand']['stand'] ?? 'unbekannt');
                $marke = match ($st) { 'gesendet' => '<span class="tag ok">gesendet</span>', 'fehler' => '<span class="tag err" title="' . $h((string)($e['stand']['meldung'] ?? '')) . '">nicht gesendet</span>',
                    'wartet' => '<span class="tag warn" title="' . $h((string)($e['stand']['meldung'] ?? '')) . '">wird verschickt</span>', default => '<span class="tag">unbekannt</span>' };
                $o .= '<li><span>' . $h(date('H:i', (int)$e['zeit'])) . ' · ' . $h((string)$e['name'] !== '' ? (string)$e['name'] : 'andere Nummer') . '</span>' . $marke . '</li>';
            }
            $o .= '</ul>';
        }
        $o .= '</section></div><section class="card tf-sms tf-sms-neu"><h2>Neue SMS</h2>';
        if (!$c['bereit']) {
            return $o . '<p class="error">SMS ist in Praxisherz noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).</p></section></div></div>';
        }
        $nummern = Sms::nummern($p ?? $buch ?? []);
        $o .= '<form method="post" action="' . $b . '/sms' . ($buch !== null ? '?nr=' . rawurlencode((string)$c['nr']) : '') . '" class="tf-form">' . $csrf . '<input type="hidden" name="aktion" value="sms-senden">';
        if ($nummern) {
            $o .= '<fieldset><legend>An</legend>';
            $erste = true;
            foreach ($nummern as $n) {
                $o .= '<label class="check"><input type="radio" name="an" value="' . $h($n['nummer']) . '"' . ($n['mobil'] ? ($erste ? ' checked' : '') : ' disabled') . '> ' . $h($n['anzeige'])
                    . ($n['mobil'] ? '' : ' <span class="tag warn">keine Handynummer – SMS nicht möglich</span>') . '</label>';
                if ($n['mobil']) $erste = false;
            }
            $o .= '<label>Andere Nummer<input name="an_frei" type="tel" maxlength="40" value="' . $h((string)$c['an']) . '" placeholder="leer lassen, wenn oben gewählt"></label></fieldset>';
        } else {
            $o .= ($p !== null ? '<p class="tag warn">In der T2med-Akte steht keine Telefonnummer.</p>' : ($buch !== null ? '<p class="tag warn">Im Telefonbuch steht für diesen Patienten keine Nummer.</p>' : ''))
                . '<label>Handynummer<input name="an_frei" type="tel" maxlength="40" value="' . $h((string)$c['an']) . '" placeholder="0170 1234567" required></label>';
        }
        $chips = '';
        $anliegen = Sms::alsAnliegen($p ?? $buch);
        foreach ($c['texte'] as $t) {
            $fertig = Antworttexte::einsetzen((string)$t['text'], $anliegen, (array)$c['praxis']);
            $chips .= '<button type="button" class="vg-chip" data-sms-text="' . $h($fertig) . '" title="' . $h($fertig) . '">' . $h((string)$t['titel']) . '</button>';
        }
        $o .= ($chips !== '' ? '<div><strong>Vorlagen</strong> <a class="small" href="' . $b . '/antworttexte">bearbeiten</a><div class="vg-chips tf-sms-texte" role="group" aria-label="Vorlagen">' . $chips . '</div></div>' : '')
            . '<label>Text<textarea name="text" rows="5" maxlength="' . Antworttexte::MAX_TEXT . '" required>' . $h((string)$c['text']) . '</textarea></label>'
            . '<small class="muted">Höchstens ' . Antworttexte::MAX_TEXT . ' Zeichen. SMS sind nicht verschlüsselt – bitte keine Befunde oder Diagnosen schreiben.</small>'
            . ($p !== null ? '<label class="check"><input type="checkbox" name="akte" value="1" checked> In die Akte schreiben</label>' : '')
            . '<button class="primary mit-icon" type="submit" data-handy="an_frei,an">' . self::sym('senden') . 'SMS senden</button></form></section></div></div>';
        return $o;
    }

    /** Live-Leiste oben auf der Startseite: Zustand der Anlage, Gespräche, Warteschlange (alle 10 s neu über /leiste). */
    public static function leisteStand(array $status): string {
        $laeuft = (bool)($status['laeuft'] ?? false);
        if (!$laeuft) return '<span class="tf-l-teil rot"><span class="tf-punkt aus" aria-hidden="true"></span>Anlage läuft nicht</span>';
        $g = (int)($status['gespraeche'] ?? 0);
        $w = (int)($status['wartend'] ?? 0);
        return '<span class="tf-l-teil"><span class="tf-punkt an" aria-hidden="true"></span>Anlage läuft</span>'
            . '<span class="tf-l-teil">' . self::symbol('/anrufe') . $g . ' ' . ($g === 1 ? 'Gespräch' : 'Gespräche') . '</span>'
            . '<span class="tf-l-teil' . ($w > 0 ? ' rot' : '') . '">' . ($w > 0 ? $w . ' in der Warteschlange' : 'Niemand wartet') . '</span>';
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

    protected static function anzeigename(array $v, string $patient = ''): string {
        if ($patient !== '') return $patient;   // zugeordneter Patient (von Hand gewählt oder eindeutig im Telefonbuch)
        $d = $v['daten'];
        $w = static fn(mixed $x): string => in_array($t = self::wert($x), ['unbekannt', Vorgaenge::OHNE_TEXT], true) ? '' : $t;
        $name = trim($w($d['vorname'] ?? '') . ' ' . $w($d['nachname'] ?? ''));
        if ($name === '' && ($d['quelle'] ?? '') === 'email') return self::wert($d['email'] ?? '') ?: 'E-Mail ohne Absender';
        return $name !== '' ? $name : (Vorgaenge::systemfehler($v) ? 'Meldung der Telefonanlage' : 'Name nicht verstanden');
    }

    /** Farbe und Marke einer Zeile in der linken Spalte (Bauteil vg-zeile aus core.css). */
    /** Filterblasen der Liste: Titel und Symbol je Gruppe. */
    public const GRUPPEN = ['rezept' => ['Rezepte', 'rezept'], 'ueberweisung' => ['Überweisungen', 'ueberweisung'], 'sonstiges' => ['Sonstiges', 'notiz'], 'email' => ['E-Mail', 'mail']];

    /** Gruppen eines Anliegens für die Filterblasen: E-Mails sind eine eigene Gruppe; „Rezept/Überweisung“ vom Sprachmenü zählt zu beiden. */
    public static function gruppen(array $v): array {
        if (Vorgaenge::herkunft((string)$v['id']) === 'email') return ['email'];
        if (($v['daten']['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung') return ['rezept', 'ueberweisung'];
        $aus = [];
        $typen = ($v['typ'] ?? '') === 'mehrere_anliegen' ? array_map(fn($a) => is_array($a) ? (string)($a['typ'] ?? $a['art'] ?? '') : '', (array)($v['daten']['anliegen_liste'] ?? [])) : [(string)($v['typ'] ?? '')];
        foreach ($typen as $t) $aus[match (true) { in_array($t, ['rezeptbestellung', 'rezept'], true) => 'rezept', in_array($t, ['ueb_req', 'ueberweisung'], true) => 'ueberweisung', default => 'sonstiges' }] = true;
        return array_keys($aus) ?: ['sonstiges'];
    }

    protected static function zeilenArt(array $v, string $ich): array {
        $st = $v['stand'];
        if (($v['ort'] ?? 'offen') !== 'offen') return ['grau', '', ($v['ort'] ?? '') === 'papierkorb' ? 'gelöscht' : 'erledigt'];
        if (Wiedervorlage::spaeter($st)) return ['grau', '', Wiedervorlage::tagText((string)$st['wv']['tag'])];
        if (Wiedervorlage::faellig($st) && !$st['dringend']) return ['blau', 'warn', 'Wiedervorlage'];
        if ($st['status'] === 'ruecksprache') return [$st['dringend'] ? 'rot' : 'blau', 'warn', 'bei ' . (string)($st['rs']['an_name'] ?? 'Arzt')];
        if ($st['dringend']) return ['rot', 'err', 'dringend'];
        if (is_array($st['mail']['fehler'] ?? null) && empty($st['mail']['fehler']['gesehen'])) return ['rot', 'err', 'unzustellbar'];
        if ($st['status'] === 'bearbeitung') {
            if ($st['antwort'] !== null && !($st['antwort']['gesehen'] ?? false) && $st['bearbeiter'] === $ich) return ['blau', 'warn', 'Antwort'];
            return ['gelb', 'warn', $st['bearbeiter'] === $ich ? 'ich' : ($st['name'] ?: 'in Bearbeitung')];
        }
        return ['gruen', 'ok', 'neu'];
    }

    /**
     * Startseite (Entwurf A): oben die Live-Leiste mit Wählen, links die Anliegen (Reiter, Suche, Arten), rechts das gewählte Anliegen
     * mit Zurückrufen, Erledigt, Rücksprache beim Arzt, passenden Patienten aus dem T2med-Telefonverzeichnis, Aufnahmen und Kommentaren.
     * $c: csrf, ich, admin, waehlen, mein, mein_name, sms, status, nur_ruecksprache, aerzte, patienten (null = kein Recht), verzeichnis, suche.
     */
    public static function start(array $liste, string $bereich, array $anzahl, ?array $auswahl, array $c, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $nur = (bool)($c['nur_ruecksprache'] ?? false);
        $o = '<div class="tf"' . ($nur ? '' : ' id="tf-vorgaenge"') . ' data-anzahl="' . $b . '/vorgaenge/anzahl" data-neu="' . (int)($anzahl['neu'] ?? 0) . '">' . self::kopfzeile('/') . self::meldungen($meldung, $fehler)
            . ($nur ? '' : '<p class="tf-neu-hinweis" hidden role="status"><strong>Neues Anliegen eingegangen.</strong> <a href="' . $b . '/?bereich=neu">Jetzt anzeigen</a></p>') . self::liveLeiste($c) . '<div class="tf-arbeit tf-zwei">';
        // Linke Spalte
        $o .= '<aside class="vg-spalte tf-spalte"><div class="vg-kopf"><h2>Anliegen</h2><a class="ib" href="' . $b . '/?bereich=' . $h($bereich) . '" title="Aktualisieren" aria-label="Aktualisieren">'
            . self::symbol('dreh') . '</a></div><nav class="vg-reiter" aria-label="Bereiche">';
        foreach (Vorgaenge::BEREICHE as $k => $titel) {
            if ($nur && $k !== 'ruecksprache') continue;
            $n = (int)($anzahl[$k] ?? 0);
            if (in_array($k, ['spaeter', 'spam'], true) && $n === 0 && $bereich !== $k) continue;
            // Papierkorb nur als Symbol, damit die Reiter in die Spalte passen.
            $o .= '<a class="vg-tab' . ($bereich === $k ? ' on' : '') . '" href="' . $b . '/?bereich=' . $k . '"' . ($bereich === $k ? ' aria-current="page"' : '')
                . ($k === 'papierkorb' ? ' title="Papierkorb" aria-label="Papierkorb">' . self::sym('loeschen') . '' : '>' . $h($titel))
                . ($n > 0 || in_array($k, ['neu', 'bearbeitung'], true) ? '<span class="n">' . $n . '</span>' : '') . '</a>';
        }
        $o .= '</nav><input type="search" id="tf-filter" placeholder="Name oder Nummer suchen" aria-label="Anliegen durchsuchen" value="' . $h((string)($c['suche'] ?? '')) . '">';
        // Filterblasen (Wunsch des Nutzers 20.12.2026): Rezepte, Überweisungen, Sonstiges und E-Mail zum An- und Abwählen (app.js merkt die Wahl im Browser)
        $gruppen = [];
        foreach ($liste as $v) foreach (self::gruppen($v) as $g) $gruppen[$g] = ($gruppen[$g] ?? 0) + 1;
        if (count($gruppen) > 1) {
            $o .= '<div class="vg-chips tf-gruppen" role="group" aria-label="Anliegen filtern">';
            foreach (self::GRUPPEN as $g => [$titel, $symbol]) if (isset($gruppen[$g])) $o .= '<button type="button" class="vg-chip on" data-gruppe="' . $g . '" aria-pressed="true" title="' . $h($titel) . ' ein- oder ausblenden">'
                . self::sym($symbol) . ' ' . $h($titel) . ' <span class="n">' . $gruppen[$g] . '</span></button>';
            $o .= '</div>';
        }
        $o .= '<div class="vg-liste" id="tf-liste">';
        if (!$liste) $o .= '<p class="vg-leer">' . (['neu' => 'Keine neuen Anliegen.', 'bearbeitung' => 'Niemand bearbeitet gerade ein Anliegen.', 'ruecksprache' => 'Keine Anliegen zur Rücksprache.', 'spaeter' => 'Nichts auf Wiedervorlage.', 'spam' => 'Kein Spam.',
            'erledigt' => 'Keine erledigten Anliegen.', 'papierkorb' => 'Der Papierkorb ist leer.'][$bereich] ?? 'Keine Anliegen.') . '</p>';
        foreach ($liste as $v) {
            [$farbe, $marke, $text] = self::zeilenArt($v, (string)($c['ich'] ?? ''));
            $typ = Vorgaenge::typText($v);
            $name = self::anzeigename($v, (string)($c['namen'][(string)$v['id']] ?? ''));
            $nummer = self::wert($v['daten']['telefon'] ?? '') ?: self::wert($v['daten']['id'] ?? '');
            $suche = mb_strtolower($name . ' ' . $nummer . ' ' . preg_replace('/\D/', '', $nummer) . ' ' . $typ . ' ' . self::wert($v['daten']['email'] ?? '') . ' ' . self::wert($v['daten']['betreff'] ?? ''));
            $aktiv = $auswahl !== null && $auswahl['id'] === $v['id'];
            // wer im Team schon etwas dazugeschrieben hat (höchstens zwei Namen)
            $leute = array_values(array_unique(array_filter(array_map(fn($x) => in_array($x['art'] ?? '', ['ki', 'kitext', 'kisms'], true) ? '' : trim((string)($x['name'] ?? '')), (array)($v['kommentare'] ?? [])))));
            $wer = implode(', ', array_slice($leute, 0, 2)) . (count($leute) > 2 ? ' …' : '');
            $o .= '<a class="vg-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" data-art="' . $h($typ) . '" data-quelle="' . Vorgaenge::herkunft((string)$v['id']) . '" data-gruppe="' . implode(' ', self::gruppen($v)) . '" data-suche="' . $h($suche) . '"'
                . ($aktiv ? ' aria-current="true"' : '') . '><span class="vg-zeile-kopf">' . self::artSymbol($v) . '<span class="tf-zeile-text"><strong>' . $h($name) . '</strong><small>' . $h($typ . ' · ' . self::kurzzeit((string)$v['zeit']))
                . ($wer !== '' ? ' · <span class="tf-zeile-wer" title="hat schon kommentiert">' . $h($wer) . '</span>' : '') . '</small></span>' . ($text !== '' ? '<span class="tag ' . $marke . '">' . $h($text) . '</span>' : '') . '</span></a>';
        }
        $o .= '<p class="leerstand" id="tf-filter-leer" hidden>Nichts gefunden.</p></div>';
        if ($bereich === 'erledigt') $o .= '<p class="vg-leer">Erledigte Anliegen werden 7 Tage nach dem Erledigen gelöscht.</p>';
        if ($bereich === 'papierkorb') $o .= '<p class="vg-leer">Gelöschte Anliegen bleiben hier 7 Tage und lassen sich wiederherstellen.</p>';
        $o .= '</aside><div class="tf-detail">';
        $o .= $auswahl !== null ? self::anliegen($auswahl, $bereich, $c) : '<section class="card"><p class="muted">' . ($liste ? 'Links ein Anliegen wählen.' : 'Hier erscheint das gewählte Anliegen.') . '</p></section>';
        return $o . '</div></div></div>';
    }

    /**
     * Schmale Live-Leiste über der Startseite (Wunsch des Nutzers 19.12.2026: das Anliegen braucht die Breite): Zustand der Anlage,
     * Warteschlange an/ab für das eigene Telefon und das Wählfeld. Warteschlange, Telefone und „Mein Telefon“ stehen auf der Seite „Anrufe“.
     */
    protected static function liveLeiste(array $c): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $mein = (string)($c['mein'] ?? '');
        $o = '<div class="tf-leiste-live" aria-label="Telefon jetzt"><p id="tf-leiste-stand" data-quelle="' . $b . '/leiste">' . self::leisteStand((array)($c['status'] ?? [])) . '</p>'
            . self::schlangeKnopf((string)$c['csrf'], $mein, (string)($c['schlange'] ?? ''), '/');
        if (($c['waehlen'] ?? false) || ($c['anrufe'] ?? false) || ($c['darf_schlange'] ?? false)) {
            // „Mein Telefon“ klappt als kleines Feld unter der Leiste auf (auch mit dem Recht „warteschlange“ allein)
            $o .= '<details class="tf-mein-wahl tf-leiste-mein"><summary>' . ($mein !== '' ? 'Mein Telefon: ' . $h((string)($c['mein_name'] ?? $mein)) . ' · <u>ändern</u>' : 'Mein Telefon auswählen') . '</summary><div class="tf-leiste-pop">'
                . self::meinTelefon((array)($c['cfg'] ?? []), (string)$c['csrf'], $mein, $c['platz'] ?? null, (string)($c['platz_telefon'] ?? ''), '/')
                . (($c['waehlen'] ?? false) ? '<small class="muted">Beim Wählen klingelt zuerst dieses Telefon; nach dem Abheben wird die Nummer gewählt.</small>' : '') . '</div></details>';
        }
        if ($c['waehlen'] ?? false) {
            $o .= '<form method="post" action="' . $b . '/" class="tf-waehlfeld"><input type="hidden" name="praxisherz-csrf" value="' . $h((string)$c['csrf']) . '"><input type="hidden" name="aktion" value="anrufen">'
                . '<input name="nummer" inputmode="tel" maxlength="30" required placeholder="Nummer wählen …" aria-label="Nummer" value="' . $h((string)($c['nummer_vor'] ?? '')) . '"' . ($mein === '' ? ' disabled' : '') . '>'
                . '<button class="primary" type="submit" title="Wählen" aria-label="Wählen"' . ($mein === '' ? ' disabled' : '') . '>' . self::symbol('/anrufe') . '</button></form>';
        }
        return $o . '</div>';
    }

    /** Symbol und Farbe je Art des Anliegens (Liste links und Kopf des Anliegens): Rezept, Überweisung, Termin, Rückruf, Sonstiges. */
    public const ART_SYMBOL = ['rezeptbestellung' => ['tablette', 'rz'], 'ueb_req' => ['arztpraxis', 'ue'], 'termin' => ['kalender', 'tm'], 'rueckruf_details' => ['anruf', 'rr'],
        'rueckruf_tel_grund' => ['anruf', 'rr'], 'sonstiges' => ['notiz', 'an'], 'email' => ['mail', 'an'], 'mehrere_anliegen' => ['liste', 'an'], 'kienzlefon_error' => ['warnung', 'rr']];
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
        if (in_array($typ, ['rezeptbestellung', 'ueb_req', 'termin', 'rueckruf_details', 'rueckruf_tel_grund'], true)) $dazu($typ === 'rueckruf_tel_grund' ? 'rueckruf_details' : $typ);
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
        // Einfacher Ablauf (Taste 1): mindestens Rezept, wenn sonst nichts erkannt ist
        if (!$arten && str_contains(Vorgaenge::typText($v), 'Rezept')) $dazu('rezeptbestellung');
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
        $o = '<div class="tf-wv">' . $formular('vorgang-wv', '<button class="secondary mit-icon tf-wv-haupt" type="submit" title="' . $h('Für: ' . $ziele[$wahl] . ' – Auswahl über den Pfeil') . '">'
            . self::sym('kalender') . $h(Wiedervorlage::knopfText($erster)) . '</button>', 'tf-wv-form', ['tag' => $erster, 'fuer' => $wahl]);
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
        $dran = $tag <= Wiedervorlage::heute();
        $text = $dran ? 'Wiedervorlage ' . ($tag === Wiedervorlage::heute() ? 'heute' : 'seit ' . Wiedervorlage::tagText($tag)) : 'Wiedervorlage ' . Wiedervorlage::tagText($tag);
        return '<div class="tf-wv-hinweis' . ($dran ? ' dran' : '') . '">' . self::sym('kalender') . '<span><strong>' . $h($text) . '</strong>'
            . ((string)($wv['fuer_name'] ?? '') !== '' ? ' · für ' . $h((string)$wv['fuer_name']) : ' · für alle') . ' <span class="muted">(von ' . $h((string)($wv['von_name'] ?? '')) . ')</span></span>'
            . ($formular ? $formular('vorgang-wv-weg', '<button class="small secondary" type="submit">' . ($dran ? 'Wiedervorlage beenden' : 'Aufheben') . '</button>', 'tf-inline') : '') . '</div>';
    }

    /** Mittlere Spalte der Startseite: ein Anliegen mit allen Knöpfen. */
    protected static function anliegen(array $v, string $bereich, array $c): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $csrf = (string)$c['csrf'];
        $ich = (string)($c['ich'] ?? '');
        $nur = (bool)($c['nur_ruecksprache'] ?? false);
        $d = $v['daten'];
        $st = $v['stand'];
        $offen = ($v['ort'] ?? 'offen') === 'offen';
        $ziel = $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']);
        $formular = static fn(string $aktion, string $inhalt, string $klasse = '', array $extra = []) => '<form method="post" action="' . $ziel . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '')
            . '><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $h((string)$v['id']) . '">'
            . implode('', array_map(fn($n, $w) => '<input type="hidden" name="' . $n . '" value="' . $h((string)$w) . '">', array_keys($extra), $extra)) . $inhalt . '</form>';
        $textKnopf = static fn(string $aktion, string $symbol, string $text, string $art, array $extra = []) => $formular($aktion,
            '<button class="' . $art . ' mit-icon" type="submit">' . self::symbol($symbol) . $h($text) . '</button>', '', $extra);
        $rund = static fn(string $aktion, string $symbol, string $titel, string $klasse = '', array $extra = []) => $formular($aktion,
            '<button class="ib' . ($klasse !== '' ? ' ' . $klasse : '') . '" type="submit" title="' . $h($titel) . '" aria-label="' . $h($titel) . '">' . self::symbol($symbol) . '</button>', 'inline', $extra);
        $typ = Vorgaenge::typText($v);
        $anrufer = self::wert($d['id'] ?? '');
        $fehlerfall = isset($v['fehler']) || Vorgaenge::systemfehler($v);
        $istMail = !isset($v['fehler']) && ($d['quelle'] ?? '') === 'email';
        // Patient oben über dem Anliegen (Patientenkarte der Basis, wie in den anderen Modulen) – der Name steht dann nur dort.
        $karte = array_key_exists('patienten', $c) && $c['patienten'] !== null && !Vorgaenge::systemfehler($v) ? self::patientKasten($v, (array)$c['patienten'], (bool)($c['verzeichnis'] ?? false), is_array($c['gewaehlt'] ?? null) ? $c['gewaehlt'] : null,
            (bool)($c['darf_waehlen_patient'] ?? false), $formular) : '';
        $hatKarte = str_contains($karte, 'tf-patient mit-karte');
        // Kopf des Anliegens (Wunsch des Nutzers 19.12.2026): Symbol und Art als Überschrift; der Name des Anrufers nur, solange oben kein Patient steht.
        $name = self::anzeigename($v, (string)($c['namen'][(string)$v['id']] ?? ''));
        $rueckNr = self::wert($d['telefon'] ?? '');   // keine eigene Kachel: eine andere Rückrufnummer steht klein im Kopf
        $kopf = '<div class="tf-anl-kopf">' . self::artSymbol($v) . '<div><div class="tf-marken">' . ($st['dringend'] ? self::tag('err', 'dringend') . ' ' : '')
            . ($v['typ'] === 'kienzlefon_error' || isset($v['fehler']) ? self::tag('err', 'Fehler') : '') . '</div><h2 class="tf-name">' . $h($typ) . '</h2>'
            . '<div class="muted">' . ($hatKarte ? '' : '<strong class="tf-anrufer">' . $h($name) . '</strong> · ') . $h(self::uhr((string)$v['zeit'])) . ($anrufer !== '' && $anrufer !== 'unbekannt' ? ' · Anruf von ' . $h($anrufer) : '')
            . ($rueckNr !== '' && $rueckNr !== 'unbekannt' && Anrufe::nummerNormal($rueckNr) !== Anrufe::nummerNormal($anrufer) ? ' · Rückruf an ' . $h($rueckNr) : '')
            . ($istMail && self::wert($d['email'] ?? '') !== '' ? ' · von ' . $h(self::wert($d['email'])) : '') . '</div></div></div>';
        // Knöpfe (Entwurf B vom 19.12.2026): Übernehmen, Dringend und Löschen rund oben rechts im Kopf ($kr); die Wege zum Patienten und der
        // Abschluss stehen rechts neben dem Anliegen ($wege): SMS, Zurückrufen, In die Akte, Erledigt, Wieder vorlegen, Rücksprache.
        $kr = '';
        $wege = '';
        $rueckruf = Anrufe::nummerNormal(self::wert($d['telefon'] ?? '')) ?? Anrufe::nummerNormal($anrufer);
        if ($offen && !$nur) {
            $eigen = $st['status'] === 'bearbeitung' && $st['bearbeiter'] === $ich;
            if (!$eigen) $kr .= $rund('vorgang-uebernehmen', 'person', $st['status'] === 'ruecksprache' ? 'Rücksprache zurückholen und selbst bearbeiten' : 'Übernehmen');
            $kr .= $rund('vorgang-dringend', 'flagge', $st['dringend'] ? 'Nicht mehr dringend' : 'Als dringend markieren', $st['dringend'] ? 'haupt' : '', ['an' => $st['dringend'] ? '0' : '1']);
        }
        if (!$nur) $kr .= $formular('vorgang-loeschen', ($v['ort'] ?? '') === 'papierkorb' ? self::loeschKnopf('Endgültig löschen', 'Endgültig löschen?') : self::loeschKnopf('In den Papierkorb', 'In den Papierkorb?'), 'inline');
        $o = $karte . '<section class="card tf-vorgang' . ($st['dringend'] ? ' tf-dringend' : '') . '"><header>' . $kopf . ($kr !== '' ? '<div class="tf-knoepfe tf-knoepfe-rund">' . $kr . '</div>' : '') . '</header>';
        if ($offen && is_array($st['wv'] ?? null)) $o .= self::wvHinweis($st['wv'], $nur ? null : $formular);
        // Stand: in Bearbeitung, zur Rücksprache, Antwort zurück
        if ($offen && $st['status'] === 'bearbeitung') {
            $o .= '<div class="tf-bearbeiter">In Bearbeitung von <strong>' . $h($st['name']) . '</strong> seit ' . $h(self::uhr($st['seit']))
                . ($nur ? '' : ' ' . $formular('vorgang-freigeben', '<button type="submit" class="link">zurück zu „Neu“</button>', 'tf-inline')) . '</div>';
            if ($st['antwort'] !== null) $o .= '<p class="tf-rs-box">' . self::symbol('zurueck') . '<span>Von <strong>' . $h((string)($st['antwort']['von_name'] ?? '')) . '</strong> zurück zur Bearbeitung, '
                . $h(self::uhr((int)($st['antwort']['zeit'] ?? 0))) . '. Die Antwort steht im Verlauf unter dem Anliegen.</span></p>';
        }
        $darfAntworten = $offen && $st['status'] === 'ruecksprache' && (($st['rs']['an'] ?? '') === $ich || ($c['admin'] ?? false) || ($c['ruecksprache'] ?? false));
        if ($offen && $st['status'] === 'ruecksprache') {
            $o .= '<div class="tf-rs-box">' . self::symbol('arzt') . '<div><span>Zur Rücksprache bei <strong>' . $h((string)($st['rs']['an_name'] ?? '')) . '</strong> seit ' . $h(self::uhr((int)($st['rs']['seit'] ?? 0)))
                . ', geschickt von ' . $h((string)($st['rs']['von_name'] ?? '')) . '.</span>';
            $frage = '';
            foreach (array_reverse($v['kommentare'] ?? []) as $x) if (($x['art'] ?? '') === 'frage') { $frage = (string)$x['text']; break; }
            if ($frage !== '') $o .= '<blockquote>' . nl2br($h($frage)) . '</blockquote>';
            if ($darfAntworten) $o .= $formular('vorgang-zurueck', '<label>Antwort an ' . $h((string)($st['rs']['von_name'] ?? 'die Bearbeitung'))
                . '<textarea name="antwort" rows="2" maxlength="2000" placeholder="z. B. „Rezept ausstellen, Kontrolle in 4 Wochen“"></textarea></label>'
                . '<button class="primary mit-icon" type="submit">' . self::symbol('zurueck') . 'Zurück zur Bearbeitung</button>', 'tf-form tf-breit');
            $o .= '</div></div>';
        }
        // Links lesen: Zusammenfassung, Angaben, Aufnahmen und der Verlauf (immer offen)
        $links = '';
        if (isset($v['fehler'])) {
            $links .= '<p class="error">' . $h($v['fehler']) . '</p>';
        } else {
            self::$ohneGeburt = $hatKarte;
            $links .= self::inhaltB($v, $nur, $formular);
            self::$ohneGeburt = false;
            // Verlauf (Wunsch des Nutzers 17.12.2026): Kommentare immer sichtbar, Ältestes zuerst; Frage und Antwort der Rücksprache sind gekennzeichnet.
            // KI-Zusammenfassung und KI-Text stehen oben beim Anliegen, nicht noch einmal hier.
            $kom = array_values(array_filter($v['kommentare'] ?? [], fn($x) => !in_array($x['art'] ?? '', ['ki', 'kitext', 'kisms'], true)));
            $zeilen = '';
            foreach ($kom as $x) {
                $art = ['frage' => 'Rücksprache: ', 'antwort' => 'Antwort: '][$x['art'] ?? ''] ?? '';
                $zeilen .= '<li' . ($art !== '' ? ' class="tf-k-' . $h((string)$x['art']) . '"' : '') . '><span class="tf-k-wer">' . $h((string)($x['name'] ?? '')) . ' · ' . $h(self::uhr((int)($x['zeit'] ?? 0))) . '</span>'
                    . '<span class="tf-k-text">' . ($art !== '' ? '<strong>' . $h($art) . '</strong>' : '') . nl2br($h((string)($x['text'] ?? ''))) . '</span></li>';
            }
            $links .= '<section class="tf-verlauf" aria-label="Verlauf"><h3>Verlauf' . ($kom ? ' <span class="zaehler">' . count($kom) . '</span>' : '') . '</h3>'
                . ($zeilen !== '' ? '<ol class="tf-verlauf-liste">' . $zeilen . '</ol>' : '<p class="muted">Noch hat niemand etwas dazugeschrieben.</p>')
                . ($nur ? '' : $formular('vorgang-kommentar', '<textarea name="text" rows="2" maxlength="2000" required aria-label="Kommentar" placeholder="Kommentar für das Team, z. B. „Rezept liegt am Empfang“"></textarea>'
                    . '<button class="small secondary" type="submit">Kommentar speichern</button>', 'tf-form tf-breit tf-verlauf-neu'))
                . '</section>';
        }
        // Rechts antworten: zuerst die SMS (Standardweg, nur mit Handynummer), dann Rückruf, Akte, Abschluss, Rücksprache
        // Akteneintrag beim Erledigen möglich (Wunsch des Nutzers 19.12.2026): Patient aus T2med passt oder eindeutiger Patient ohne Aufruf aus der Akte
        $ak = is_array($c['akte'] ?? null) ? $c['akte'] : [];
        $akteGeht = !$nur && !$fehlerfall && (is_array($ak['ohne'] ?? null)
            || (is_array($ak['patient'] ?? null) && Akte::passtZu($v, $ak['patient'], is_array($c['gewaehlt'] ?? null) ? $c['gewaehlt'] : null)));
        $zugeordnet = is_array($c['gewaehlt'] ?? null) ? $c['gewaehlt'] : (is_array($c['zugeordnet'] ?? null) ? $c['zugeordnet'] : null);
        // E-Mail-Anliegen werden per E-Mail beantwortet, nie per SMS (Wunsch des Nutzers 20.12.2026)
        if (!$nur && !$fehlerfall) $wege .= $istMail ? self::mailTeil($v, $bereich, $csrf, (array)($c['sms'] ?? []), $offen, $zugeordnet) : self::smsTeil($v, $bereich, $csrf, (array)($c['sms'] ?? []), $akteGeht, $zugeordnet);
        if (($c['waehlen'] ?? false) && $rueckruf !== null && !$nur) $wege .= $formular('anrufen', '<button class="' . (str_contains($wege, 'tf-weg tf-sms') ? 'secondary' : 'primary') . ' mit-icon" type="submit">'
            . self::symbol('/anrufe') . 'Zurückrufen <small>' . $h($rueckruf) . '</small></button>', 'tf-weg-knopf', ['nummer' => $rueckruf]);
        if (($c['akte'] ?? null) !== null && !$nur && !$fehlerfall) $wege .= self::akteTeil($v, (array)$c['akte'], $formular, (bool)($c['akte_neu'] ?? false), $offen, (string)($c['ich_name'] ?? ''), is_array($c['gewaehlt'] ?? null) ? $c['gewaehlt'] : null);
        if ($offen && !$nur) {
            $erledigtKnopf = $akteGeht
                ? $formular('vorgang-erledigt', self::haken('akte', 'Auch in die Akte', true, '', 'dokument') . '<button class="secondary mit-icon" type="submit">' . self::symbol('haken') . 'Erledigt</button>', 'tf-erledigt-akte')
                : $textKnopf('vorgang-erledigt', 'haken', 'Erledigt', 'secondary');
            $wege .= '<div class="tf-weg-zeile">' . $erledigtKnopf . (is_array($c['wv'] ?? null) ? self::wvKnopf((array)$c['wv'], $formular) : '') . '</div>';
            if ($istMail) $wege .= '<div class="tf-weg-zeile">' . (Vorgaenge::istSpam((string)$v['id'], $st)
                ? $textKnopf('vorgang-spam', 'haken', 'Kein Spam', 'secondary', ['an' => '0'])
                : $textKnopf('vorgang-spam', 'warnung', 'Als Spam einordnen', 'secondary', ['an' => '1'])) . '</div>';
        } elseif (!$nur) {
            $wege .= '<div class="tf-weg-zeile">' . $textKnopf('vorgang-offen', 'oeffnen', ($v['ort'] ?? '') === 'papierkorb' ? 'Wiederherstellen' : 'Wieder öffnen', 'secondary') . '</div>';
        }
        if ($offen && !$nur && $st['status'] !== 'ruecksprache' && !Vorgaenge::systemfehler($v)) {
            $aerzte = (array)($c['aerzte'] ?? []);
            $rs = '<details class="how tf-rs"><summary>' . self::symbol('arzt') . ' Rücksprache mit Arzt</summary>';
            if (!$aerzte) {
                $rs .= '<p class="muted">Niemand kann Rücksprachen bekommen. Ein Admin gibt Ärztinnen und Ärzten das Recht „Telefon: Anliegen zur Rücksprache bekommen“ unter Praxis → Benutzer und Gruppen.</p>';
            } else {
                $opt = '<option value="">– bitte wählen –</option>';
                foreach ($aerzte as $p) $opt .= '<option value="' . $h($p['login']) . '"' . (count($aerzte) === 1 ? ' selected' : '') . '>' . $h($p['name']) . '</option>';
                $rs .= $formular('vorgang-ruecksprache', '<label>An<select name="an" required>' . $opt . '</select></label>'
                    . '<label>Frage<textarea name="frage" rows="2" maxlength="2000" required placeholder="z. B. „Darf das Rezept ohne Termin raus?“"></textarea></label>'
                    . '<button class="primary mit-icon" type="submit">' . self::symbol('arzt') . 'Zur Rücksprache schicken</button>'
                    . '<small class="muted">Das Anliegen steht danach unter „Rücksprache“, bis es zurückkommt.</small>', 'tf-form tf-breit');
            }
            $wege .= $rs . '</details>';
        }
        return $o . '<div class="tf-zw' . ($wege !== '' ? '' : ' tf-zw-eins') . '"><div class="tf-zw-links">' . $links . '</div>' . ($wege !== '' ? '<aside class="tf-zw-wege" aria-label="Antworten und abschließen">' . $wege . '</aside>' : '') . '</div></section>';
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
                $o .= '<li>' . $h((string)($a['name'] ?? 'Anhang')) . ' <small class="muted">' . ($seiten > 0 ? $seiten . ($seiten === 1 ? ' Seite' : ' Seiten') . ' · ' : '') . $h((string)max(1, (int)round(((int)($a['groesse'] ?? 0)) / 1024))) . ' KB</small></li>';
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
            }
            $o .= '</section>';
        }
        return $o;
    }

    /**
     * Antwort auf ein E-Mail-Anliegen: geht als E-Mail an die Absenderadresse, nie als SMS. Größeres Feld als für die SMS, die Signatur
     * (Einstellungen → Antworttexte) hängt die Praxis an. Vorschläge der KI wie bei der SMS: antippen übernimmt, geschickt wird von Hand.
     */
    protected static function mailTeil(array $v, string $bereich, string $csrf, array $sms, bool $offen, ?array $patient = null): string {
        $h = 'tf_h';
        $d = $v['daten'];
        $st = $v['stand'];
        $an = self::wert($d['email'] ?? '');
        $o = '';
        foreach ((array)($st['mail']['antworten'] ?? []) as $x) if (is_array($x)) $o .= '<p class="tf-sms-stand">' . self::tag('ok', 'E-Mail geschickt') . ' <span class="muted">' . $h((string)($x['name'] ?? '')) . ', ' . $h(self::uhr((int)($x['zeit'] ?? 0))) . '</span></p>';
        if ($an === '') return $o;
        if (!($sms['mail_bereit'] ?? false)) return $o . '<section class="tf-weg tf-mail"><h3>' . self::sym('mail') . ' Antwort per E-Mail</h3><p class="muted">Zum Antworten fehlt die E-Mail-Verbindung. Ein Admin richtet sie unter Einrichtung → Verbindungen ein.</p></section>';
        if (Vorgaenge::istSpam((string)$v['id'], $st)) return $o;   // auf Spam wird nicht geantwortet
        $b = $h(tf_basis());
        $praxis = (string)($sms['praxis'] ?? '');
        $texte = Antworttexte::fuer($v, (array)($sms['praxis_daten'] ?? ['name' => $praxis]), $sms['antworttexte'] ?? null, $patient);
        $chips = '';
        foreach ($texte as $t) $chips .= '<button type="button" class="vg-chip" data-sms-text="' . $h(Vorgaenge::mailVorlage($v) . $t['text']) . '" title="' . $h($t['text']) . '">' . $h($t['titel']) . '</button>';
        $kiChips = '';
        foreach (Ki::antworten($v) as $t) $kiChips .= '<button type="button" class="vg-chip tf-ki-chip" data-sms-text="' . $h(Vorgaenge::mailVorlage($v) . $t) . '" title="' . $h($t) . '">' . self::sym('stern') . ' ' . $h(mb_strlen($t) > 46 ? mb_substr($t, 0, 44) . '…' : $t) . '</button>';
        $kiAn = Ki::zustand()['antwort'];
        $kiKnopf = $kiChips === '' && $offen && Ki::fuerAntwort($v) && $kiAn && Ki::teile($v, 'lokal');
        // Ohne eingeschaltete KI-Aufgabe gäbe es weder Knopf noch Vorschläge – dann sagen, wo man sie einschaltet
        $kiFehlt = $kiChips === '' && $offen && !$kiAn ? '<p class="tf-ki-vor muted">Vorschläge der KI zu dieser E-Mail: unter Einstellungen → KI „Antworten vorschlagen“ einschalten.</p>' : '';
        return $o . '<section class="tf-weg tf-mail"><h3>' . self::sym('mail') . ' Antwort per E-Mail</h3><form method="post" action="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" class="tf-form">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="vorgang-mail"><input type="hidden" name="id" value="' . $h((string)$v['id']) . '">'
            . self::mailAn(Vorgaenge::mailEmpfaenger($v, $patient)) . self::mailVon((array)($sms['mail_konten'] ?? []), (string)($sms['mail_von'] ?? ''))
            . ($chips !== '' ? '<div class="vg-chips tf-sms-texte" role="group" aria-label="Antworttexte">' . $chips . '</div>' : '')
            . ($kiChips !== '' ? '<p class="tf-ki-vor muted">Vorschläge der KI – bitte vor dem Senden prüfen:</p><div class="vg-chips tf-sms-texte tf-ki-chips" role="group" aria-label="Vorschläge der KI">' . $kiChips . '</div>' : '')
            . ($kiKnopf ? '<p class="tf-ki-vor"><button class="small secondary" type="submit" name="aktion" value="vorgang-ki-antwort" formnovalidate data-wartet="KI schlägt vor …">' . self::sym('stern') . ' Antworten vorschlagen (KI)</button></p>' : '')
            . $kiFehlt
            . '<textarea name="text" rows="12" maxlength="' . Vorgaenge::MAIL_MAX . '" required aria-label="Text der E-Mail">' . $h(Vorgaenge::mailVorlage($v)) . '</textarea>'
            . '<div class="tf-mail-sig" title="Signatur: Einstellungen → Antworttexte">' . nl2br($h(Vorgaenge::signatur($praxis))) . '</div>'
            . ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true, '', 'haken') : '')
            . '<button class="primary mit-icon" type="submit">' . self::sym('senden') . ($offen ? 'Senden und erledigt' : 'E-Mail senden') . '</button>'
            . '<small class="muted">Nicht verschlüsselt: keine Befunde oder Diagnosen.' . self::hilfe('Die Antwort geht an die Absenderadresse dieser Nachricht (oder an die Adresse des Patienten bzw. eine im Text genannte, wenn Sie sie unter „an“ wählen), mit „Re:“ vor dem Betreff. Darunter steht die Signatur; Sie ändern sie unter Einstellungen → Antworttexte. Der Text steht danach im Verlauf.') . '</small></form></section>';
    }

    /** Empfänger der Antwort: eine Adresse als Text, mehrere als Auswahl (vorgewählt der Absender). */
    protected static function mailAn(array $liste): string {
        if (count($liste) < 2) return '<p class="tf-mail-an">an <strong>' . tf_h((string)($liste[0]['adresse'] ?? '')) . '</strong></p>';
        $woher = ['absender' => 'Absender', 'patient' => 'im Patientenverzeichnis', 'text' => 'im Text genannt'];
        $opt = '';
        foreach ($liste as $i => $x) $opt .= '<option value="' . tf_h($x['adresse']) . '"' . ($i === 0 ? ' selected' : '') . '>' . tf_h($x['adresse'] . ' (' . ($woher[$x['grund']] ?? '') . ')') . '</option>';
        return '<label class="tf-mail-von tf-mail-an">an<select name="an" aria-label="Empfängeradresse">' . $opt . '</select></label>';
    }

    /** Absender der Antwort: bei mehreren Adressen der Basis eine Auswahl, vorgewählt nach der Regel (Vorgaenge::mailAbsender). */
    protected static function mailVon(array $konten, string $gewaehlt): string {
        if (count($konten) < 2) return '';
        $opt = '';
        foreach ($konten as $c) $opt .= '<option value="' . tf_h((string)$c['id']) . '"' . ((string)$c['id'] === $gewaehlt ? ' selected' : '') . '>' . tf_h((string)$c['absender']) . '</option>';
        return '<label class="tf-mail-von">von<select name="von" aria-label="Absenderadresse">' . $opt . '</select></label>';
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
        $kacheln = '';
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
            $kacheln .= self::kachel($label, $text, Welle::lesen($pfad), $b . '/vorgaenge/ton/' . $h((string)$v['id']) . '/' . $h($datei), (string)$v['id'] . '-' . $nr++);
        }
        $mail = ($d['quelle'] ?? '') === 'email' ? self::mailInhalt($v, $nur, $formular) : '';
        if ($mail !== '') $belegt['anliegen'] = true;
        foreach (Vorgaenge::FELDER as $f => $label) {
            if (isset($belegt[$f]) || in_array($f, ['vorname', 'nachname'], true)) continue;   // der Name steht im Kopf
            if ($f === 'geburtsdatum' && self::$ohneGeburt) continue;
            if ($f === 'telefon') continue;   // keine eigene Kachel (Wunsch des Nutzers 20.12.2026): die Nummer steht am Knopf „Zurückrufen“ bzw. im Kopf
            $w = self::wert($d[$f] ?? '');
            if ($w === '' || $w === 'unbekannt') continue;
            $kacheln .= self::kachel($label, $w, null, '', '');
        }
        $felder = '';
        foreach ((array)($d['anliegen_liste'] ?? []) as $i => $a) {
            if (!is_array($a)) continue;
            $ab = $st['anliegen'][(string)$i] ?? null;
            $haken = $nur ? '' : $formular('vorgang-anliegen', '<button type="submit" class="tf-haken' . ($ab ? ' an' : '') . '" aria-pressed="' . ($ab ? 'true' : 'false') . '" title="'
                . ($ab ? 'Erledigt – klicken, um den Haken zu entfernen' : 'Als erledigt abhaken') . '">' . ($ab ? '✓' : '') . '</button>', 'tf-inline', ['nr' => (int)$i, 'an' => $ab ? '0' : '1']);
            $felder .= '<dt>' . $haken . ' ' . $h((string)($i + 1) . '. ' . (Vorgaenge::TYPEN[(string)($a['typ'] ?? '')] ?? 'Anliegen')) . '</dt><dd' . ($ab ? ' class="tf-abgehakt"' : '') . '><dl class="tf-dl">' . self::felder($a) . '</dl>'
                . ($ab ? '<small class="muted">Erledigt von ' . $h((string)($ab['von'] ?? '')) . ', ' . $h(self::uhr((int)($ab['zeit'] ?? 0))) . '</small>' : '') . '</dd>';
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
        $links = $mail . ($kacheln !== '' ? '<div class="tf-kacheln">' . $kacheln . '</div>' : '');
        if ($felder !== '') $links .= '<dl class="tf-dl">' . $felder . '</dl>';
        if ($links === '') $links = '<p class="muted leerstand">Nichts verstanden. Bitte zurückrufen.</p>';
        // KI: Knöpfe nur, solange es kein Ergebnis gibt bzw. zum erneuten Umwandeln
        $kiZustand = Ki::zustand();
        $kiAn = !$nur && $v['typ'] !== 'kienzlefon_error' && $kiZustand['zusammen'];
        $ki = Akte::kiKommentar($v, 'ki');
        if (!$nur && $v['typ'] !== 'kienzlefon_error' && $kiZustand['umwandeln'] && Ki::aufnahmen($v, Ki::laden()["namen"]) && Akte::kiKommentar($v, 'kitext') === null) {
            $links .= $formular('vorgang-ki-text', '<button class="small secondary" type="submit" data-wartet="KI wandelt um …">' . self::sym('dokument') . ' Mit KI in Text umwandeln</button>', 'tf-form tf-ki');
        }
        $rechts = '';
        if ($ki !== null || $kiAn || $st['dringend']) {
            $rechts = '<aside class="tf-ki-box' . ($st['dringend'] ? ' tf-ki-dringend' : '') . '">'
                . ($st['dringend'] ? '<div class="tf-ki-marke">' . self::sym('flagge') . ' Dringend</div>' : '');
            if ($ki !== null) {
                $rechts .= '<div class="tf-ki-marke">' . self::sym('stern') . ' KI-Zusammenfassung</div><p class="tf-ki-text">' . Ki::alsHtml((string)$ki['text']) . '</p>';
            } elseif ($kiAn) {
                $rechts .= '<div class="tf-ki-marke">' . self::sym('stern') . ' KI-Zusammenfassung</div><p class="muted">Noch keine Zusammenfassung.</p>'
                    . $formular('vorgang-ki', '<button class="small secondary" type="submit" data-wartet="KI arbeitet …">' . self::sym('stern') . ' Mit KI zusammenfassen</button>', 'tf-form tf-ki');
            }
            $rueckruf = self::wert($d['telefon'] ?? '');
            if ($rueckruf !== '' && $rueckruf !== 'unbekannt') $rechts .= '<p class="muted tf-ki-rueckruf">Rückruf: ' . $h($rueckruf) . '</p>';
            $rechts .= '</aside>';
        }
        return $o . '<div class="tf-anl' . ($rechts !== '' ? ' tf-anl-zwei' : '') . '"><div class="tf-anl-links">' . $links
            . (Vorgaenge::aufnahmen($v) ? '<small class="muted">Aufnahmen werden 14 Tage nach dem Anruf gelöscht. Klick auf die Kurve springt an die Stelle.</small>' : '')
            . '</div>' . $rechts . '</div>';
    }

    /** Eine Kachel: Bezeichnung, Dauer, Text und – mit Aufnahme – Abspielknopf und Lautstärkekurve (telefon/app.js, [data-ton]). */
    protected static function kachel(string $label, string $text, ?array $welle, string $url, string $kennung): string {
        $h = 'tf_h';
        $mitTon = $url !== '';
        $dauer = $welle !== null ? Welle::zeit((float)$welle['dauer']) : '';
        $o = '<div class="tf-kachel' . ($mitTon ? '' : ' ohne-ton') . '"' . ($mitTon ? ' data-ton' . ($welle !== null ? ' data-dauer="' . $h((string)$welle['dauer']) . '"' : '') : '') . '>';
        if ($mitTon) $o .= '<button type="button" class="tf-play" data-ton-knopf title="' . $h($label . ' abspielen') . '" aria-label="' . $h($label . ' abspielen') . '">'
            . '<span class="an">' . self::sym('abspielen') . '</span><span class="aus">' . self::sym('anhalten') . '</span></button>';
        $o .= '<div class="tf-kachel-inhalt"><div class="tf-kachel-kopf">' . $h($label) . ($mitTon ? ' · <span data-ton-zeit>' . $h($dauer) . '</span>' : '') . '</div>'
            . '<div class="tf-kachel-text">' . ($text !== '' && $text !== 'unbekannt' ? nl2br($h($text)) : '<span class="muted">nicht verstanden – bitte anhören</span>') . '</div>';
        if ($mitTon) {
            $o .= '<div class="tf-welle-feld" data-ton-welle title="Klicken: an diese Stelle springen">' . ($welle !== null ? Welle::svg($welle['pegel'], $kennung) : '') . '</div>'
                . '<audio preload="none" src="' . $url . '" data-ton-audio></audio>';
        }
        return $o . '</div></div>';
    }

    /**
     * Akteneintrag in T2med: ohne aufgerufenen Patienten die Anleitung (Akte öffnen, in T2med „Akteneintrag aus Telefon“), mit passendem
     * Patienten das Textfeld mit Vorschlag und „In die Akte schreiben“, bei einem anderen Patienten eine Warnung.
     */
    protected static function akteTeil(array $v, array $akte, \Closure $formular, bool $neu, bool $offen = false, string $ichName = '', ?array $gewaehlt = null): string {
        $h = 'tf_h';
        $st = $v['stand'];
        // Auswahl der Bausteine (Wunsch des Nutzers 10.12.2026): KI-Zusammenfassung, Transkription, „Erledigt von wem und wann“; Vorschau zum Ändern.
        // Bei offenen Anliegen steht „Erledigt“ schon als Vorschau mit dem eigenen Namen bereit (ein Klick für Eintrag und Erledigt).
        $bs = Akte::bausteine($v, $offen ? $ichName : null);
        $namen = ['ki' => 'KI-Zusammenfassung', 'text' => 'Transkription', 'erledigt' => 'Erledigt, von wem und wann'];
        $symbole = ['ki' => 'stern', 'text' => 'notiz', 'erledigt' => 'haken'];
        $vorgabe = [isset($bs['ki']) ? 'ki' : 'text', 'erledigt'];
        $wahl = '';
        foreach ($namen as $n => $titel) {
            $da = isset($bs[$n]);
            $wahl .= '<label class="tf-ae-wahl' . ($da ? '' : ' muted') . '"><input type="checkbox" data-akte-teil="' . $n . '" data-text="' . $h($bs[$n] ?? '') . '"'
                . ($da && in_array($n, $vorgabe, true) ? ' checked' : '') . ($da ? '' : ' disabled') . '> <span class="tf-haken-sym" aria-hidden="true">' . self::sym($symbole[$n]) . '</span>' . $h($titel)
                . ($da ? '' : ' <small>(' . ($n === 'erledigt' ? 'erst nach „Erledigt“' : ($n === 'ki' ? 'noch keine' : 'leer')) . ')</small>') . '</label>';
        }
        $o = '<section class="tf-weg tf-ae" data-ae data-kopf="' . $h($bs['kopf']) . '"><h3>' . self::sym('dokument') . ' In die Akte</h3><div class="tf-ae-kopf">' . $wahl
            . (is_array($st['akte'] ?? null) ? ' ' . self::tag('ok', 'geschrieben von ' . (string)($st['akte']['name'] ?? '') . ', ' . self::uhr((int)($st['akte']['zeit'] ?? 0))) : '') . '</div>';
        $text = '<textarea name="text" rows="5" maxlength="2000" required data-akte-text aria-label="Text für die Akte">' . $h(Akte::zusammensetzen($bs, $vorgabe)) . '</textarea>';
        // Ein Knopf für beides: bei offenen Anliegen danach gleich erledigt (Haken vorbelegt, abwählbar)
        $knopf = ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true, '', 'haken') : '')
            . '<button class="secondary mit-icon" type="submit">' . self::sym('dokument') . ($offen ? 'In die Akte und erledigt' : 'In die Akte schreiben') . '</button>';
        $p = $akte['patient'] ?? null;
        $ohne = $akte['ohne'] ?? null;
        tf_modul();
        if (!is_array($p) && is_array($ohne)) {
            // ohne Aufruf aus der Akte (Einstellung): eindeutiger Patient aus dem Telefonbuch; T2med prüft Name, Geburtsdatum und Patientennummer noch einmal
            // der Patient steht oben in der Karte; hier nur, wohin der Eintrag geht (Wunsch des Nutzers 19.12.2026: nicht noch einmal anzeigen)
            $o .= '<p class="tf-ae-ziel">geht in die Akte von <strong>' . $h(trim($ohne['vorname'] . ' ' . $ohne['nachname'])) . '</strong>, Nr. ' . $h(ltrim((string)$ohne['nummer'], '0')) . '</p>';
            return $o . $formular('vorgang-akte', $text . $knopf, 'tf-form tf-breit', ['ohne' => (string)$ohne['nummer']]) . '</section>';
        }
        if (!is_array($p)) {
            return $o . '<textarea rows="5" readonly data-akte-text aria-label="Text für die Akte">' . $h(Akte::zusammensetzen($bs, $vorgabe)) . '</textarea>'
                . '<p class="muted tf-ae-ziel">Zum Schreiben die Akte in T2med öffnen und dort <b>„SMS an Patienten“</b> klicken.'
                . self::hilfe('Oben auf die Patientenkarte klicken öffnet die Akte in T2med. Dort in der Funktionsleiste „SMS an Patienten“ klicken – damit ist der Patient auch für den Akteneintrag gewählt. Den Knopf richtet ein Admin unter Einrichtung → T2med ein.') . '</p></section>';
        }
        $wer = trim($p['vorname'] . ' ' . $p['nachname']) . ($p['geburt'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '');
        // In T2med geöffneter Patient: eine Zeile mit der T2med-Marke statt einer zweiten Karte; „vergessen“ nimmt ihn heraus.
        $passt = Akte::passtZu($v, $p, $gewaehlt);
        $o .= '<p class="tf-ae-ziel">' . \PraxisherzModul::t2medMarke() . ' <strong>' . $h(trim($p['vorname'] . ' ' . $p['nachname'])) . '</strong>'
            . ($p['geburt'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '') . ' ' . $formular('akte-vergessen', '<button type="submit" class="link">vergessen</button>', 'tf-inline') . '</p>';
        if (!$passt) {
            return $o . '<p class="tf-akte-warnung">' . self::tag('warn', 'anderer Patient') . ' In T2med ist <b>' . $h($wer) . '</b> geöffnet – das passt nicht zu diesem Anliegen'
                . ($gewaehlt !== null ? ' (gewählt: ' . $h(Verzeichnis::name($gewaehlt)) . ', Nr. ' . $h(ltrim((string)$gewaehlt['nummer'], '0')) . ')' : '') . '. '
                . 'Bitte die richtige Akte öffnen und in T2med erneut „SMS an Patienten“ klicken.</p></section>';
        }
        return $o . $formular('vorgang-akte', $text . $knopf, 'tf-form tf-breit') . '</section>';
    }

    /**
     * Patient in T2med (wie die Middleware Kienzlefon-T2med): Treffer aus dem lokalen Telefonverzeichnis über Rückruf- und Anrufernummer
     * (gemeinsame Nummern: alle) und über Name/Geburtsdatum; „Akte“ öffnet über den Praxisherz-Agent die Akte in T2med.
     * Auswahl nach den gemeinsamen Regeln (docs/MODUL-GESTALTUNG.md „Patient wählen“): ist nichts eindeutig, wählt man einen Treffer oder sucht
     * im Telefonbuch (Praxisherz.telefonbuchSuche der Basis); die Wahl steht am Anliegen (Vorgaenge::patientWaehlen) und gilt vor den Treffern.
     */
    protected static function patientKasten(array $v, array $treffer, bool $verzeichnis, ?array $gewaehlt = null, bool $darf = false, ?\Closure $formular = null): string {
        $h = 'tf_h';
        tf_modul();
        $o = '<section class="tf-patient" data-meldung-hier><h3>' . self::sym('adressbuch') . ' Patient</h3>';
        if (!$verzeichnis) return $o . '<p class="muted">Das Telefonbuch ist noch leer (Praxis → Patienten → Liste einlesen).</p></section>';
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
            return $nr === '' ? '' : $formular('vorgang-nummer', '<button type="submit" class="small secondary mit-icon" title="Trägt die Nummer aus diesem Anliegen im Patientenverzeichnis bei diesem Patienten ein.">'
                . self::sym('plus') . ' ' . $h($nr) . ' beim Patienten speichern</button>', 'tf-inline tf-nr-merken');
        };
        $waehlenKnopf = static fn(string $nummer): string => $darf ? $formular('vorgang-patient', '<button type="submit" class="small primary">Diesen wählen</button>', 'tf-inline', ['nummer' => ltrim($nummer, '0')]) : '';
        $suche = '';
        if ($darf) {
            // ein Suchfeld wie in Dokumente; ohne Skript bleibt es aus (dann nur die Treffer oben)
            $suche = '<div class="tf-psuche" data-tf-psuche data-pfad="' . $h(tf_basis()) . '" hidden><label><span>Im Telefonbuch suchen</span><input type="search" data-tf-psuche-feld value="' . $h($name)
                . '" maxlength="100" placeholder="Name, Geburtsdatum oder Patientennummer"></label>'
                . $formular('vorgang-patient', '<input type="hidden" name="nummer" value="" data-tf-pnummer>', 'tf-inline') . '</div>';
        }
        // Patientenkarte der Basis (blau, „Telefonbuch“): Klick links oder auf den Namen öffnet die Akte über die Patientennummer
        $karte = static function (array $p, string $info, string $knopf = ''): string {
            $geb = $p['geburt'] !== '' ? 'geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '';
            $nr = ltrim((string)$p['nummer'], '0');
            return \PraxisherzModul::patientKarte(['name' => trim($p['vorname'] . ' ' . $p['nachname']), 'quelle' => 'telefonbuch', 'nummer' => $nr, 'modul' => 'telefon', 'csrf' => self::$csrf,
                'klasse' => 'tf-pk', 'info' => implode(' · ', array_filter([$geb, $nr !== '' ? 'Nr. ' . $nr : '', $info]))], $knopf);
        };
        if ($gewaehlt !== null) {
            $st = (array)($v['stand']['patient'] ?? []);
            $info = 'gewählt von ' . (string)($st['name'] ?? '') . (isset($st['zeit']) ? ', ' . self::uhr((int)$st['zeit']) : '');
            $o = '<section class="tf-patient mit-karte" data-meldung-hier>' . $karte($gewaehlt, $info, $darf ? $formular('vorgang-patient', \PraxisherzModul::patientWeg('Wahl aufheben', '', 'submit'), 'tf-inline', ['nummer' => '']) : '');
            return $o . $merken($gewaehlt) . ($suche !== '' ? '<details class="tf-panders"><summary>Anderen Patienten wählen</summary>' . $suche . '</details>' : '') . '</section>';
        }
        $z = Verzeichnis::zuordnen($treffer);
        if ($z['p'] !== null) {
            // eindeutig (ein sicherer Treffer oder überhaupt nur einer über Nummer oder Name): gilt von selbst (Wunsch des Nutzers 16.12.2026)
            $o = '<section class="tf-patient mit-karte" data-meldung-hier>' . $karte($z['p'], 'automatisch zugeordnet, passt: ' . self::gruende($z['p']['gruende'])) . $merken($z['p']);
            if ($suche !== '') $o .= '<details class="tf-panders"><summary>Anderen Patienten wählen</summary>' . $suche . '</details>';
            return $o . '</section>';
        }
        if (!$treffer) {
            $o .= '<p class="muted">Kein passender Patient gefunden.' . ($darf ? ' Bitte im Telefonbuch suchen.' : '') . '</p>';
        } elseif ($z['zuviele']) {
            $o .= '<p class="muted">Mehr als ' . Verzeichnis::VORSCHLAEGE . ' Patienten kommen in Frage – ' . ($darf ? 'bitte im Telefonbuch suchen.' : 'bitte die Akte in T2med suchen.') . '</p>';
        } else {
            $o .= '<p class="muted">Mehrere kommen in Frage – ' . ($darf ? 'bitte den richtigen wählen oder im Telefonbuch suchen.' : 'die Akte des richtigen öffnen.') . '</p>';
        }
        if ($z['vorschlaege']) {
            $o .= '<ul class="tf-kandidaten">';
            foreach ($z['vorschlaege'] as $p) $o .= $zeile($p, 'passt: ' . self::gruende($p['gruende']), $waehlenKnopf((string)$p['nummer']));
            $o .= '</ul>';
        }
        if ($suche !== '') $o .= $suche;
        elseif ($name !== '') $o .= '<button type="button" class="link tf-suchen" data-suche="' . $h($name) . '">Im Telefonverzeichnis suchen</button>';
        return $o . '</section>';
    }

    protected static function gruende(array $g): string {
        return implode(', ', array_map(fn($x) => ['nummer' => 'Telefonnummer', 'name' => 'Name', 'geburt' => 'Geburtsdatum'][$x] ?? $x, $g));
    }

    /** Seite „Rufgruppen“ (Entwurf C): je Gruppe eine Karte mit den Telefonen als Knöpfe; Standards zugeklappt (nur Admins). */
    public static function rufgruppen(array $d, string $csrf, bool $admin, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $o = '<div class="tf">' . self::kopfzeile('/rufgruppen') . self::meldungen($meldung, $fehler) . self::einstAuf('/rufgruppen');
        if (!($d['bereit'] ?? false)) {
            return $o . '<section class="card"><p>Die Rufgruppen sind noch nicht eingeschaltet.</p><p class="muted">Ein Admin schaltet sie unter Einstellungen → Sprachmenü und Stimme ein (das Sprachmenü muss an sein).</p></section>' . self::einstZu() . '</div>';
        }
        $o .= '<p class="muted">Ein Klick auf ein Telefon meldet es sofort an oder ab. Die Wahl wird gemerkt und gilt auch nach einem Neustart der Telefonanlage.' . ($admin ? ' Graue Telefone sind nicht zugelassen: Ein Klick lässt sie zu.' : '') . '</p>';
        if (!($d['bestaetigt'] ?? false)) $o .= '<p>' . self::tag('warn', 'Steuerung startet …') . ' <span class="muted">' . $h((string)(($d['grund'] ?? '') !== '' ? $d['grund'] : 'Die Anlage hat die Rufgruppen noch nicht bestätigt.')) . ' Bitte in einer Minute neu laden.</span></p>';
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
                    $o .= '<span class="tf-chip aus" title="Nicht zugelassen – ein Admin kann das Telefon unten bei den Standards aufnehmen.">' . $h($name) . '</span>';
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
            . '<p class="muted">' . ($mein !== '' ? 'Ihr Telefon jetzt: ' . $h($mein) . '.' : 'Sie haben gerade kein Telefon: Wählen Sie unter „Mein Konto“ den Arbeitsplatz und auf der Startseite des Telefons das Telefon dazu.') . '</p></section>';
        if ($admin) {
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
                '<p class="muted">Angehakte Telefone klingeln nach jedem Neustart der Anlage. Ein Klick oben auf ein Telefon setzt den Haken hier mit. '
                . ($stufen ? 'Rufstufe: 0 klingelt zuerst, höhere Stufen kommen dazu, wenn niemand abnimmt (alle 20 Sekunden die nächste). Sobald Sie oben „Klingeln“ speichern, gilt die Reihenfolge dort. ' : '')
                . 'Jede Gruppe braucht mindestens ein Telefon.</p><form method="post" action="' . $b . '/rufgruppen" class="tf-form tf-breit"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf)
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
            . '</h2><form method="post" action="' . $b . '/rufgruppen" class="tf-form tf-breit"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="klingeln-speichern">'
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

    /** Seite „Anrufe“ (Entwurf B): oben Wählen und „Mein Telefon“, darunter die Live-Übersicht (alle 3 Sekunden neu). */
    /** Auswahl „Mein Telefon“ bzw. „Telefon am Arbeitsplatz“ (Hot Desking); $ziel = Seite, an die das Formular geht. */
    protected static function meinTelefon(array $cfg, string $csrf, string $mein, ?array $platz, string $platzTelefon, string $ziel): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $verborgen = '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">';
        $o = '';
        $opt = '<option value="">– bitte wählen –</option>';
        foreach ($cfg['nebenstellen'] ?? [] as $n) $opt .= '<option value="' . $h((string)$n['nummer']) . '"' . ((string)$n['nummer'] === $mein ? ' selected' : '') . '>' . $h($n['nummer'] . ' ' . $n['name']) . '</option>';
        // Hot Desking: Mit gewähltem Arbeitsplatz (Mein Konto) gehört das Telefon zum Platz und gilt für alle, die dort arbeiten.
        if ($platz !== null && Anrufe::basisTelefone() !== null) {
            // Das Telefon eines PCs legen Admins unter Einrichtung → Arbeitsplätze fest (Wunsch des Nutzers 21.12.2026).
            $name = '';
            foreach ($cfg['nebenstellen'] ?? [] as $n) if ((string)$n['nummer'] === $platzTelefon) $name = $n['nummer'] . ' ' . $n['name'];
            $o .= '<p class="tf-inline tf-mein muted">' . ($name !== '' ? 'Telefon an diesem PC („' . $h($platz['name']) . '“): <strong>' . $h($name) . '</strong>' : 'Diesem PC („' . $h($platz['name']) . '“) ist kein Telefon zugeordnet.')
                . \PraxisherzModul::hilfe('Welches Telefon zu welchem PC gehört, legen Admins unter Einrichtung → Arbeitsplätze → PCs fest.') . '</p>';
        } elseif ($platz !== null) {
            $optP = '<option value="">– keines (jeder wählt selbst) –</option>';
            foreach ($cfg['nebenstellen'] ?? [] as $n) $optP .= '<option value="' . $h((string)$n['nummer']) . '"' . ((string)$n['nummer'] === $platzTelefon ? ' selected' : '') . '>' . $h($n['nummer'] . ' ' . $n['name']) . '</option>';
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-mein">' . $verborgen . '<input type="hidden" name="aktion" value="mein-telefon"><input type="hidden" name="platz" value="1">'
                . '<label>Telefon am Arbeitsplatz „' . $h($platz['name']) . '“ <select name="nummer">' . $optP . '</select></label><button class="small secondary" type="submit">Speichern</button>'
                . \PraxisherzModul::hilfe('Das Telefon gehört zum Arbeitsplatz: Wer sich an diesem PC anmeldet, wählt von selbst mit diesem Telefon – ohne etwas umzustellen. Den Arbeitsplatz wählt jede Person einmal unter „Mein Konto“.') . '</form>';
        }
        if ($platz === null || $platzTelefon === '') {
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-mein">' . $verborgen . '<input type="hidden" name="aktion" value="mein-telefon"><label>' . ($platz === null ? 'Mein Telefon' : 'Sonst mein Telefon') . ' <select name="nummer">' . $opt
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
            // Schalter (wie Ein/Aus in Listen): ein Klick meldet an bzw. ab; „aus“ = Telefon steht gar nicht in der Warteschlange
            $an = $schlange === 'an';
            $wort = match ($schlange) { 'an' => 'angemeldet', 'ab' => 'abgemeldet', default => 'nicht eingetragen' };
            $was = 'Telefon ' . $mein . ' ' . ($an ? 'von der Warteschlange abmelden' : 'an der Warteschlange anmelden');
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-ws">' . $verborgen . '<input type="hidden" name="aktion" value="warteschlange"><input type="hidden" name="an" value="' . ($an ? '0' : '1') . '">'
                . '<button class="schalter' . ($an ? ' an' : '') . '" type="submit" role="switch" aria-checked="' . ($an ? 'true' : 'false') . '" title="' . $h($was) . '" aria-label="' . $h($was) . '"></button>'
                . '<span class="tf-ws-wort"><strong>Warteschlange</strong> <span class="tag ' . ($an ? 'ok' : 'warn') . '">' . $wort . '</span></span>'
                . \PraxisherzModul::hilfe('Gilt für Telefon ' . $mein . '. Abgemeldet klingelt es bei Anrufen von außen nicht mehr; interne Anrufe und das Wählen gehen weiter. Dasselbe schaltet die Taste „Warteschlange an/ab“ am Telefon – ihre Lampe leuchtet, solange das Telefon abgemeldet ist.') . '</form>';
        }
        return $o;
    }

    public static function anrufe(array $stand, array $cfg, string $csrf, bool $waehlen, string $mein, ?string $meldung, ?string $fehler, ?array $platz = null, string $platzTelefon = '', string $schlange = ''): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $verborgen = '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">';
        $o = '<div class="tf">' . self::kopfzeile('/anrufe') . self::meldungen($meldung, $fehler) . '<div class="tf-waehlen">';
        // Ein Feld statt zwei (Hinweis des Nutzers 20.12.2026): Mit dem Suchfeld oben wird auch gewählt (Nummer eintippen, Enter); das eigene
        // Wählfeld gibt es nur noch ohne Suchfeld (kein Recht auf das Telefonbuch).
        if ($waehlen && !self::$patienten) {
            $o .= '<form method="post" action="' . $b . '/anrufe" class="tf-waehlfeld">' . $verborgen . '<input type="hidden" name="aktion" value="anrufen">'
                . '<input name="nummer" inputmode="tel" maxlength="30" required placeholder="Nummer wählen …" aria-label="Nummer"' . ($mein === '' ? ' disabled' : '') . '>'
                . '<button class="primary" type="submit"' . ($mein === '' ? ' disabled' : '') . '>Wählen</button></form>';
        }
        $o .= self::meinTelefon($cfg, $csrf, $mein, $platz, $platzTelefon, '/anrufe') . self::schlangeKnopf($csrf, $mein, $schlange, '/anrufe');
        $o .= '</div>';
        if ($platz === null) $o .= '<p class="muted">Tipp: Wählen Sie unter <a href="/konto">Mein Konto</a> Ihren Arbeitsplatz. Dann lässt sich hier das Telefon dem Arbeitsplatz zuordnen, und jede Person bekommt dort von selbst das richtige Telefon.</p>';
        if ($waehlen && $mein === '') $o .= '<p class="muted">Zum Wählen zuerst „Mein Telefon“ auswählen: Das Telefon klingelt, nach dem Abheben wird die Nummer gewählt.</p>';
        if (self::$statistik) {
            $hs = Statistik::heute();
            $teile = ['Heute <strong>' . (int)$hs['anrufe'] . '</strong> ' . ((int)$hs['anrufe'] === 1 ? 'Anruf' : 'Anrufe')];
            foreach ($hs['routen'] as $r => $n) $teile[] = $h($r) . ' ' . (int)$n;
            if ($hs['warten'] !== null) $teile[] = 'Ø Warten ' . Statistik::dauer($hs['warten']);
            $o .= '<div class="card tf-leiste"><span>' . implode(' · ', $teile) . '</span><a class="tf-leiste-link" href="' . $b . '/statistik">Statistik ▸</a></div>';
        }
        return $o . '<div id="tf-anrufe-live" data-quelle="' . $b . '/anrufe/stand">' . self::anrufeStand($stand, $csrf, $waehlen) . '</div></div>';
    }

    /** Live-Teil: links Warteschlange, rechts Telefone. */
    public static function anrufeStand(array $stand, string $csrf, bool $waehlen, string $ziel = '/anrufe'): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        if (!($stand['laeuft'] ?? false)) return '<section class="card"><p>' . self::tag('err', 'keine Verbindung') . ' <span class="muted">' . $h((string)($stand['fehler'] ?? 'Die Telefonanlage antwortet nicht.')) . '</span></p></section>';
        $rufen = static fn(string $nr, string $text) => $waehlen && $nr !== '' ? '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf)
            . '"><input type="hidden" name="aktion" value="anrufen"><input type="hidden" name="nummer" value="' . $h($nr) . '"><button type="submit" class="link" title="Zurückrufen">' . $h($text) . '</button></form>' : $h($text);
        $w = $stand['warteschlange'];
        $o = '<div class="tf-live"><section class="card"><h2>Warteschlange ' . self::tag($w ? 'warn' : 'ok', $w ? count($w) . ' ' . (count($w) === 1 ? 'wartet' : 'warten') : 'niemand wartet') . '</h2>';
        if ($w) {
            $o .= '<ol class="tf-zeilen">';
            foreach ($w as $x) $o .= '<li><span>' . ($x['schlange'] !== 'praxis' ? self::tag('err', 'ROT') . ' ' : '') . self::anrufer($x['wahl'], $rufen($x['wahl'], $x['nummer'])) . '</span><span class="muted">' . $h($x['warten']) . '</span></li>';
            $o .= '</ol>';
        }
        $o .= '<p class="muted">Im Sprachmenü: ' . (int)$stand['sprachmenue'] . '</p></section><section class="card"><h2>Telefone</h2>';
        if (!$stand['telefone']) return $o . '<p class="muted leerstand">Noch keine Telefone angelegt.</p></section></div>';
        $o .= '<ul class="tf-zeilen">';
        $text = ['frei' => 'frei', 'klingelt' => 'klingelt', 'belegt' => 'im Gespräch', 'aus' => 'nicht angemeldet'];
        foreach ($stand['telefone'] as $t) {
            $rechts = $t['art'] === 'belegt' && $t['partner'] !== '' ? self::anrufer($t['partner'], $h($t['partner'])) . ($t['dauer'] !== '' ? ' · ' . $h($t['dauer']) : '') : $h($text[$t['art']]);
            $o .= '<li class="tf-tel-' . $h($t['art']) . '"><span><span class="tf-punkt" aria-hidden="true"></span>' . $h($t['nummer'] . ' ' . $t['name']) . '</span><span>' . $rechts . '</span></li>';
        }
        return $o . '</ul></section></div>';
    }

    /**
     * Anrufer mit Namen aus dem Telefonverzeichnis (genau ein Patient) und Knopf „Akte“; unbekannt: Knopf „Im Verzeichnis suchen“.
     * Ohne Recht „patienten“ nur die Nummer.
     */
    protected static function anrufer(string $nummer, string $nummerHtml): string {
        if (!self::$patienten || $nummer === '' || preg_match('/^\d{2,4}$/D', $nummer)) return $nummerHtml;
        $p = Verzeichnis::nachNummer($nummer);
        if (!$p) return $nummerHtml . (Verzeichnis::stand()['anzahl'] > 0 ? ' <button type="button" class="link small tf-suchen" data-suche="' . tf_h($nummer) . '">Im Verzeichnis suchen</button>' : '');
        return '<strong>' . tf_h(Verzeichnis::name($p)) . '</strong> <span class="muted">' . $nummerHtml . '</span>'
            . ($p['nummer'] !== '' ? ' <button type="button" class="small tf-akte" data-akte="' . tf_h($p['nummer']) . '">Akte</button>' : '');
    }

    /** Felder eines Vorgangs (oder eines Anliegens) als Liste; leere Felder fallen weg. */
    protected static function felder(array $d): string {
        // Online-Anfrage mit fehlerhaften Angaben (Homepage beta.14): der Hinweis steht gut sichtbar oben.
        $pruefen = self::wert($d['pruefen'] ?? '');
        $o = $pruefen !== '' ? '<dt class="tf-pruefen">Achtung</dt><dd class="tf-pruefen">' . tf_h($pruefen) . '</dd>' : '';
        foreach (Vorgaenge::FELDER as $k => $label) {
            $v = self::wert($d[$k] ?? '');
            if ($v === '' || $v === 'unbekannt') continue;
            $o .= '<dt>' . tf_h($label) . '</dt><dd>' . nl2br(tf_h($v)) . '</dd>';
        }
        return $o;
    }

    protected static function wert(mixed $v): string { return is_scalar($v) ? trim((string)$v) : ''; }

    /** Gründe aus lib/telefon-ereignisse (STAND_GRUENDE), warum am PC kein Fenster „Akte öffnen“ kam. */
    public const ANRUF_GRUENDE = [
        'angeboten' => ['ok', 'Fenster angeboten'],
        'kein_platz' => ['warn', 'Telefon keinem Arbeitsplatz zugeordnet („Anrufe“ → „Mein Telefon“ am PC des Arbeitsplatzes)'],
        'kein_ordner' => ['err', 'Verbindung „Arbeitsplatz“ der Basis fehlt – einmal die Basis aktualisieren bzw. install.sh ausführen'],
        'unterdrueckt' => ['warn', 'Nummer unterdrückt oder nicht lesbar'],
        'unbekannt' => ['warn', 'Nummer zu keinem Patienten im Patientenverzeichnis'],
        'viele' => ['warn', 'Nummer gehört zu mehr als drei Patienten'],
        'ohne_nummer' => ['warn', 'Patient ohne Patientennummer (Liste aus T2med einlesen)'],
        'aus' => ['warn', '„Akte des Anrufers am PC anbieten“ ist aus'],
        'verzeichnis' => ['err', 'Patientenverzeichnis nicht lesbar'],
    ];

    /** Die letzten Anrufe an Telefonen mit dem Ergebnis für „Akte öffnen“ am PC – ohne Nummern und Namen (Wunsch des Nutzers 21.12.2026). */
    public static function anrufStand(): string {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/anruf-stand.json'), true);
        $zeilen = '';
        foreach (is_array($d) ? array_slice($d, 0, 15) : [] as $e) {
            if (!is_array($e) || !is_int($e['zeit'] ?? null) || !preg_match('/^\d{2,8}$/D', (string)($e['telefon'] ?? '')) || !isset(self::ANRUF_GRUENDE[$e['grund'] ?? ''])) continue;
            [$stufe, $text] = self::ANRUF_GRUENDE[$e['grund']];
            $zeilen .= '<tr><td>' . tf_h(date('d.m. H:i:s', $e['zeit'])) . '</td><td>' . tf_h((string)$e['telefon']) . '</td><td>' . self::tag($stufe, $stufe === 'ok' ? 'ja' : 'nein') . ' ' . tf_h($text) . '</td></tr>';
        }
        $kopf = '<h3>Letzte Anrufe: Fenster „Akte öffnen“ am PC?</h3>';
        if ($zeilen === '') return $kopf . '<p class="muted">Noch kein Anruf von außen an einem Telefon gesehen. Kommt auch nach einem Anruf nichts, läuft der Dienst „telefon-ereignisse“ nicht.</p>';
        return $kopf . '<p class="muted">Ohne Rufnummern und Namen. „Fenster angeboten“ heißt: Der Server hat es für den Arbeitsplatz bereitgestellt – kommt es am PC trotzdem nicht, '
            . 'läuft dort kein aktueller Praxisherz-Agent oder der PC ist nicht dieser Arbeitsplatz.</p><table class="tf-tabelle"><tr><th>Zeit</th><th>Telefon</th><th>Ergebnis</th></tr>' . $zeilen . '</table>';
    }

    /** Einstellungen → „T2med-Telefonverzeichnis“ (nur Admins). */
    protected static function verzeichnisFold(string $csrf, array $t2med): string {
        $h = 'tf_h';
        $st = Verzeichnis::stand();
        $e = Verzeichnis::einstellungen();
        $zustand = $st['patienten'] > 0 ? self::tag('ok', number_format($st['patienten'], 0, ',', '.') . ' Patienten') : self::tag('opt', 'leer');
        $i = '<p><strong>Das Telefonbuch steht zentral unter <a href="/verwaltung/patienten">Praxis → Patienten</a></strong> (Patienten, feste Nummern, Liste aus T2med einlesen, '
            . 'Ortsvorwahl). Das Telefon liest es für die Namen der Anrufer am Telefon und in „Anrufe“, die Patientensuche und die Zuordnung der Anliegen.</p>';
        if ($t2med['eingerichtet'] && ($t2med['ohne_schluessel'] ?? false)) $i .= '<p class="error">' . $h(T2med::OHNE_SCHLUESSEL) . '</p>';
        if ($st['zeit'] > 1) $i .= '<p>Liste aus T2med zuletzt eingelesen: ' . $h(date('d.m.Y H:i', $st['zeit'])) . '.</p>';
        $i .= '<p class="muted">Ortsvorwahl: ' . ($e['ortsvorwahl'] !== '' ? $h($e['ortsvorwahl']) : 'nicht eingetragen – mit Sprachmenü lehnt die Anlage Nummern ohne 0 dann ab') . ' (Praxis → Patienten → Einstellungen).</p>';
        $form = self::haken('anrufername', 'Namen am Telefon anzeigen', $e['anrufername'], 'Bei Anrufen von außen und beim Rauswählen (am Telefon und vom PC) zeigt das Telefon „Nachname, Vorname“, wenn die Nummer genau zu einem Eintrag im Patientenverzeichnis passt.')
            . self::haken('anrufakte', 'Akte des Anrufers am PC anbieten', $e['anrufakte'], 'Klingelt das Telefon eines Arbeitsplatzes (Zuordnung unter „Anrufe“ → „Mein Telefon“ für diesen Arbeitsplatz), zeigt der Praxisherz-Agent am PC ein kleines Fenster mit „Akte öffnen“: bei genau einem passenden Patienten diesen, bei zwei oder drei Patienten mit derselben Nummer alle zur Auswahl. Bei mehr Treffern oder unbekannter Nummer erscheint nichts.');
        $i .= self::formular($csrf, 'verzeichnis-speichern', $form, 'Speichern', 'tf-form tf-schmal') . self::anrufStand();
        return self::karte('verzeichnis', 'Telefonbuch (Praxis → Patienten)', $zustand, $i);
    }
}
