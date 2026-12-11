<?php
declare(strict_types=1);
namespace KienzleTelefon;

/** HTML der Seiten des Moduls Telefon (Rahmen, Karten, Ausklappzeilen und Knöpfe kommen aus core.css). */
final class Ansicht {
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
    /** Recht „telefonbuch“: Telefonbuch bearbeiten und Liste aus T2med einlesen. */
    public static bool $telefonbuch = false;
    /** Recht „statistik“: Reiter „Statistik“ oben. */
    public static bool $statistik = false;
    /** CSRF-Marke des Moduls (für „Akte öffnen“ über die Basis und Wählen aus der Suche). */
    public static string $csrf = '';
    public static bool $waehlen = false;
    /** Verbindung „t2med“ der Basis vorhanden? (Einstellungen) */
    public static array $t2med = ['eingerichtet' => false];

    private static function tag(string $art, string $text): string { return '<span class="tag ' . $art . '">' . tf_h($text) . '</span>'; }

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
        'Geräte' => [['/einstellungen', 'telefone', 'Telefone', false], ['/einstellungen', 'einrichtung', 'Einrichtung der Telefone', true], ['/einstellungen', 'tasten', 'Tasten und Kurzwahlen', true], ['/rufgruppen', '', 'Rufgruppen', false],
            ['/anlage', '', 'Zustand der Anlage', false]],
        'Ansage' => [['/sprachmenue', '', 'Sprachablauf', false], ['/einstellungen', 'sprachmenue', 'Sprachmenü und Stimme', true]],
        'Anliegen' => [['/einstellungen', 'aufnahme', 'Aufnahme', true], ['/antworttexte', '', 'Antworttexte', false], ['/einstellungen', 'verzeichnis', 'Patienten aus T2med', true],
            ['/einstellungen', 'ki', 'KI-Zusammenfassung', true]],
    ];
    /** Bereich, in dem das Ergebnis einer Aktion steht (wenn die Adresse keinen nennt). */
    public const BEREICH_ZUR_AKTION = ['leitung-speichern' => 'leitungen', 'leitung-loeschen' => 'leitungen', 'zwecke-speichern' => 'rufnummern', 'kanaele-speichern' => 'kanaele', 'ws-abmelden' => 'kanaele', 'netz-speichern' => 'netz',
        'sprachmenue-speichern' => 'sprachmenue', 'piper-einrichten' => 'sprachmenue', 'piper-entfernen' => 'sprachmenue', 'kokoro-einrichten' => 'sprachmenue', 'kokoro-entfernen' => 'sprachmenue',
        'ansagen-erzeugen' => 'sprachmenue', 'whisper-einrichten' => 'aufnahme', 'whisper-entfernen' => 'aufnahme', 'ohne-whisper' => 'aufnahme', 'nebenstellen-anlegen' => 'telefone', 'nebenstelle-speichern' => 'telefone',
        'nebenstelle-mac' => 'telefone', 'nebenstelle-loeschen' => 'telefone', 'passwort-neu' => 'telefone', 'zugang-zeigen' => 'telefone', 'prov-speichern' => 'einrichtung', 'firmware-loeschen' => 'einrichtung', 'tasten-speichern' => 'tasten', 'nebenstelle-tasten' => 'tasten',
        'prov-schluessel-neu' => 'einrichtung', 'verzeichnis-speichern' => 'verzeichnis', 'verzeichnis-loeschen' => 'verzeichnis', 'wartemusik' => 'wartemusik', 'ki-speichern' => 'ki',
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

    /** Gemeinsame Symbole der Basis (KienzleModul::symbol, core_api 3): gleiche Bedeutung = gleiches Symbol in allen Modulen. */
    private static function sym(string $name): string { tf_modul(); return \KienzleModul::symbol($name); }

    /** Hilfe-Knopf „?“ der Basis (KienzleModul::hilfe, core_api 3): lange Erklärung erst auf Klick. */
    private static function hilfe(string $text): string { tf_modul(); return \KienzleModul::hilfe($text); }

    /** Symbole der Unterseiten und Knöpfe: eigener Name → Name in der gemeinsamen Tabelle. */
    public static function symbol(string $route): string {
        return self::sym(['/' => 'start', '/anrufe' => 'telefon', '/telefonbuch' => 'person', 'liste' => 'liste', '/anlage' => 'bildschirm', 'dreh' => 'aktualisieren', 'haken' => 'haken', 'person' => 'person', 'arzt' => 'arzt', 'zurueck' => 'rueckgaengig', 'flagge' => 'flagge',
            'oeffnen' => 'verlauf', '/rufgruppen' => 'team', '/sms' => 'sms', '/sprachmenue' => 'notiz', '/statistik' => 'statistik', '/einstellungen' => 'einstellungen'][$route] ?? '');
    }

    /** Runder Löschknopf (docs/MODUL-GESTALTUNG.md, Knöpfe A): fragt beim ersten Klick an der Stelle nach (core.js, data-loeschen). */
    private static function loeschKnopf(string $titel, string $frage = 'Wirklich löschen?'): string {
        return '<button class="ib rot" type="submit" title="' . tf_h($titel) . '" aria-label="' . tf_h($titel) . '" data-loeschen="' . tf_h($frage) . '">' . self::sym('loeschen') . '</button>';
    }

    /** Darf der Benutzer die Unterseite sehen (Knopf im Seitenkopf bzw. Reiter unter „Einstellungen“)? */
    private static function sichtbar(string $route): bool {
        return match ($route) {
            '/' => true, '/sms' => self::$antworttexte, '/anrufe' => self::$anrufe, '/telefonbuch' => self::$patienten || self::$telefonbuch, '/rufgruppen' => self::$rufgruppen, '/anlage' => self::$anlage,
            '/sprachmenue' => self::$sprachmenue, '/statistik' => self::$statistik,
            '/einstellungen' => self::$einstellungen, '/antworttexte' => self::$antworttexte, default => false,
        };
    }

    /** Ziel des Knopfs „Einstellungen“: die erste Unterseite, die der Benutzer sehen darf (null = Knopf nicht zeigen). */
    private static function einrichtungZiel(): ?string {
        foreach (array_keys(self::EINRICHTUNG) as $r) if (self::sichtbar($r)) return $r;
        return null;
    }

    /** Seitenkopf wie in Kasse, Signatur und Fax: auf jeder Seite dieselben Knöpfe mit Symbol, die aktuelle Seite ist hervorgehoben. */
    private static function kopfzeile(string $route, ?string $ueberschrift = null): string {
        $b = tf_h(tf_basis());
        $gruppe = isset(self::EINRICHTUNG[$route]);
        $links = '';
        foreach (self::SEITEN as $r => $titel) {
            $ziel = match ($r) {
                '/einstellungen' => $gruppe ? $route : self::einrichtungZiel(),
                '/anrufe' => self::$startseite && $route !== '/anrufe' ? null : '/anrufe',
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
            . '<nav class="start-tools" aria-label="Telefon">' . $links . '</nav>' . self::suchfeld() . '</header>' . $unter
            . '<div id="tf-laden" class="tf-laden" hidden role="status"></div>';
    }

    /** Sichtbare Bereiche der Einstellungen: Zwischenüberschrift → Einträge [Seite, Bereich, Titel]. */
    private static function bereiche(string $route = ''): array {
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
    private static function punkt(string $route, string $b): string {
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
    private static function ersterBereich(): string {
        $alle = [];
        foreach (self::bereiche() as $liste) foreach ($liste as [$r, $b]) if ($r === '/einstellungen') $alle[] = $b;
        foreach (['rot', 'gelb'] as $farbe) foreach ($alle as $b) if (self::punkt('/einstellungen', $b) === $farbe) return $b;
        return $alle[0] ?? 'telefone';
    }

    /** Beginn des Einstellungs-Gerüsts (gleiche Klassen wie [data-einst] der Basis, aber vom Server gebaut, weil die Bereiche auf mehreren Seiten liegen). */
    private static function einstAuf(string $route, string $bereich = ''): string {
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

    private static function einstZu(): string { return '</div></div>'; }

    /** Ein Bereich als Karte: Überschrift mit Zustand, darunter der Inhalt. */
    private static function karte(string $id, string $titel, string $zustand, string $inhalt): string {
        return '<section class="card tf-bereich" id="' . $id . '"><h2>' . tf_h($titel) . ' ' . $zustand . '</h2><div class="tf-body">' . $inhalt . '</div></section>';
    }

    /** Suchfeld (Entwurf C): Treffer klappen darunter auf; Pfeile und Enter = Akte des markierten Treffers. */
    private static function suchfeld(): string {
        if (!self::$patienten) return '';
        $b = tf_h(tf_basis());
        return '<div class="tf-suche" data-quelle="' . $b . '/patienten/suche" data-waehlen="' . (self::$waehlen ? $b . '/anrufe/waehlen' : '') . '" data-csrf="' . tf_h(self::$csrf) . '" data-modul="telefon">'
            . '<input type="search" id="tf-suche" autocomplete="off" maxlength="100" placeholder="Name oder Nummer suchen" aria-label="Patient suchen">'
            . '<div class="tf-treffer" hidden role="listbox"></div></div>';
    }

    private static function meldungen(?string $meldung, ?string $fehler): string {
        return ($meldung ? '<p class="notice" role="status">' . tf_h($meldung) . '</p>' : '') . ($fehler ? '<p class="error" role="alert">' . tf_h($fehler) . '</p>' : '');
    }

    private static function zweckeVon(array $cfg, string $id): array {
        $z = [];
        if ($cfg['fax']['leitung'] === $id) $z[] = 'Fax';
        if ($cfg['telefon']['leitung_ein'] === $id) $z[] = 'Telefon eingehend';
        if (($cfg['telefon']['leitung_aus'] ?: $cfg['telefon']['leitung_ein']) === $id && $cfg['telefon']['leitung_ein'] !== '') $z[] = 'Telefon ausgehend';
        if ($cfg['ueberlauf']['leitung'] === $id) $z[] = 'Überlauf';
        return $z;
    }

    private static function regTag(?string $s): string {
        return match ($s) {
            'Registered' => self::tag('ok', 'angemeldet'),
            null, '' => self::tag('warn', 'unbekannt'),
            'Rejected' => self::tag('err', 'abgelehnt (Zugangsdaten?)'),
            default => self::tag('err', 'nicht angemeldet'),
        };
    }

    /** Offene Kanäle der Anlage mit Knopf zum Beenden (nur Admins, Seite „Telefonanlage“): räumt hängengebliebene Gespräche auf. */
    private static function kanaeleTeil(array $kanaele, string $csrf): string {
        $h = 'tf_h';
        if (!$kanaele) return '<p class="muted leerstand">Keine offenen Kanäle.</p>';
        $o = '<details class="how"><summary>Offene Kanäle (' . count($kanaele) . ')</summary><table class="tf-tabelle"><tr><th>Kanal</th><th>Bereich</th><th>Zustand</th><th>Offen seit</th></tr>';
        foreach ($kanaele as $c) {
            $d = max(0, (int)($c['dauer'] ?? 0));
            $o .= '<tr><td><code>' . $h((string)($c['kanal'] ?? '')) . '</code></td><td>' . $h((string)($c['kontext'] ?? '')) . '</td><td>' . $h((string)($c['zustand'] ?? ''))
                . '</td><td>' . ($d >= 3600 ? intdiv($d, 3600) . ' Std. ' : '') . intdiv($d % 3600, 60) . ' Min.</td></tr>';
        }
        return $o . '</table></details>'
            . '<form method="post" class="tf-form"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="kanaele-beenden">'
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
            . '</p>' . ($laeuft ? '' : '<p class="muted">Prüfen auf dem Server: <code>sudo journalctl -u kienzle-telefon-asterisk -n 30 --no-pager</code></p>')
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
                . ($faxBereit ? self::tag('ok', 'Modul Fax verbunden') : self::tag('warn', 'Modul Fax fehlt (Einrichtung → Module)')) . '</p></section>';
        }
        return $o . ($einst ? self::einstZu() : '') . '</div>';
    }

    private static function feld(string $name, string $label, string $wert, string $hilfe = '', string $typ = 'text', string $extra = '', string $tipp = ''): string {
        // Lange Erklärungen stehen hinter dem „?“ (Hilfe-Knopf der Basis); „for“ hält das Feld als Ziel der Beschriftung, obwohl ein Knopf darin steht.
        $id = 'tf-f-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
        return '<label' . ($tipp !== '' ? ' for="' . $id . '"' : '') . '>' . ($tipp !== '' ? '<span>' . tf_h($label) . ' ' . self::hilfe($tipp) . '</span>' : tf_h($label))
            . '<input type="' . $typ . '" name="' . $name . '" value="' . tf_h($wert) . '"' . ($tipp !== '' ? ' id="' . $id . '"' : '') . $extra . '>'
            . ($hilfe !== '' ? '<small class="muted">' . tf_h($hilfe) . '</small>' : '') . '</label>';
    }

    /** Google-Stimme mit Knopf „Anhören“ (assets/app.js holt die Probe von /telefon/stimmprobe; Fehler stehen darunter). */
    private static function stimmeWahl(string $wert): string {
        return '<div class="tf-stimme" data-stimmprobe="' . tf_h(tf_basis() . '/stimmprobe') . '">' . self::auswahl('google_stimme', 'Stimme', Stimmprobe::auswahl($wert), $wert)
            . '<button type="button" class="mit-icon" data-stimme-hoeren>' . self::sym('play') . 'Anhören</button>'
            . '<small class="muted" data-stimme-stand>Kurzer Beispielsatz; an Google geht nur dieser Satz. Nach dem Speichern werden die Ansagen mit der neuen Stimme erzeugt.</small>'
            . '<audio data-stimme-ton preload="none"></audio></div>';
    }

    private static function auswahl(string $name, string $label, array $optionen, string $wert): string {
        $o = '<label>' . tf_h($label) . '<select name="' . $name . '">';
        foreach ($optionen as $k => $v) $o .= '<option value="' . tf_h((string)$k) . '"' . ((string)$k === $wert ? ' selected' : '') . '>' . tf_h($v) . '</option>';
        return $o . '</select></label>';
    }

    /** 12 Zeichen als 00:04:13:a1:b2:c3 anzeigen (gespeichert wird ohne Trennzeichen). */
    private static function macAnzeige(string $mac): string {
        return preg_match('/^[0-9a-f]{12}$/D', $mac) ? implode(':', str_split($mac, 2)) : $mac;
    }

    private static function haken(string $name, string $label, bool $an, string $tipp = ''): string {
        $id = 'tf-h-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
        return '<label class="check"' . ($tipp !== '' ? ' for="' . $id . '"' : '') . '><input type="checkbox" name="' . $name . '" value="1"' . ($tipp !== '' ? ' id="' . $id . '"' : '') . ($an ? ' checked' : '') . '> ' . tf_h($label)
            . ($tipp !== '' ? ' ' . self::hilfe($tipp) : '') . '</label>';
    }

    private static function formular(string $csrf, string $aktion, string $inhalt, string $knopf, string $klasse = 'tf-form'): string {
        return '<form method="post" class="' . $klasse . '"><input type="hidden" name="kienzle-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">'
            . $inhalt . '<button class="primary" type="submit">' . tf_h($knopf) . '</button></form>';
    }

    private static function fold(string $id, string $titel, string $zustand, string $inhalt, bool $offen = false): string {
        return '<details class="fold" id="' . $id . '"' . ($offen ? ' open' : '') . '><summary><h2>' . tf_h($titel) . '</h2> ' . $zustand . '</summary><div class="tf-body">' . $inhalt . '</div></details>';
    }

    /** Whisper (optional nachgeladen): Anrufer sprechen Rezept-, Überweisungs-, Termin- und Rückrufwünsche auf; ohne Whisper geht es in die Warteschlange. */
    private static function whisper(string $csrf, callable $knopf): string {
        $o = '<p>' . (Anlage::whisperBereit() ? self::tag('ok', 'Whisper eingerichtet') . ' '
            . (Anlage::whisperLaeuft() ? self::tag('ok', 'Verarbeitung läuft') : self::tag('warn', 'Verarbeitung startet …')) : self::tag('opt', 'nicht eingerichtet')) . '</p>'
            . '<p class="muted">Mit Whisper können Anrufer Rezept, Überweisung, Termin oder Rückruf aufsprechen; das Modul wandelt die Aufnahme auf diesem Server in Text um '
            . '(nichts geht ins Internet) und zeigt sie unter „Anliegen“. Ohne Whisper (und ohne die Wahl „Ohne Whisper“ unten) landen diese Anrufer in der Warteschlange. Braucht einen schnellen Prozessor und '
            . 'mindestens 8 GB Arbeitsspeicher; Whisper wird nur bei Bedarf geladen.</p><div class="tf-knoepfe tf-links">';
        if (!Anlage::whisperBereit()) {
            $o .= '<form method="post" data-frage="Whisper jetzt aus dem Internet laden? Das sind mehrere GB und kann lange dauern."><input type="hidden" name="kienzle-csrf" value="' . tf_h($csrf)
                . '"><input type="hidden" name="aktion" value="whisper-einrichten"><label class="check"><input type="checkbox" name="genau" value="1"> Namen genauer erkennen (zusätzlich etwa 3 GB, langsamer)</label> '
                . '<button class="primary" type="submit">Whisper einrichten</button></form>';
        } else {
            $o .= $knopf('whisper-entfernen', 'Whisper entfernen', 'danger', 'Whisper und die Modelle löschen? Anrufer werden dann wieder direkt mit der Praxis verbunden.');
        }
        $o .= '</div>';
        // Ohne Whisper: Worker ohne Sprachmodell, Anliegen nur als Aufnahme (Wunsch des Nutzers 10.12.2026)
        $ohne = Anlage::ohneWhisper();
        $o .= '<h3>Ohne Whisper</h3><p>' . ($ohne ? self::tag('ok', 'an') . ' ' . (Anlage::whisperLaeuft() ? self::tag('ok', 'Annahme läuft') : self::tag('warn', 'startet …')) : self::tag('opt', 'aus')) . '</p>'
            . '<p class="muted">Anliegen werden auch ohne Whisper angenommen: Sie erscheinen mit den Tonaufnahmen, statt Text steht „(Aufnahme anhören)“. Kein Download, kaum Last. '
            . 'Text gibt es bei Bedarf über den Knopf „Mit KI in Text umwandeln“ am Anliegen (Einstellungen → KI-Zusammenfassung); Name und Geburtsdatum gehen dabei nie an einen KI-Dienst. '
            . ($ohne && Anlage::whisperBereit() ? 'Whisper bleibt eingerichtet, wird aber nicht benutzt.' : '') . '</p><div class="tf-knoepfe tf-links">'
            . $knopf('ohne-whisper', $ohne ? 'Ohne Whisper ausschalten' : 'Ohne Whisper einschalten', $ohne ? 'secondary' : 'primary', '', $ohne ? [] : ['an' => '1']);
        return $o . '</div>';
    }

    /** Knopf für einen Auftrag (Laden, Entfernen, Erzeugen) als kleines Formular, wahlweise mit Rückfrage. */
    private static function auftragKnopf(string $csrf): callable {
        return static fn(string $aktion, string $text, string $klasse = '', string $frage = '', array $extra = []) => '<form method="post"' . ($frage !== '' ? ' data-frage="' . tf_h($frage) . '"' : '')
            . '><input type="hidden" name="kienzle-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">'
            . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . tf_h($v) . '">', array_keys($extra), $extra))
            . '<button class="' . $klasse . '" type="submit">' . tf_h($text) . '</button></form>';
    }

    /** Stand des letzten Auftrags (Laden, Entfernen, Erzeugen) als Zeile. */
    private static function auftragStand(): string {
        $st = Anlage::auftragStatus();
        $namen = ['piper-einrichten' => 'Piper einrichten', 'piper-entfernen' => 'Piper entfernen', 'kokoro-einrichten' => 'Kokoro einrichten', 'kokoro-entfernen' => 'Kokoro entfernen',
            'erzeugen' => 'Ansagen erzeugen', 'whisper-einrichten' => 'Whisper einrichten', 'whisper-entfernen' => 'Whisper entfernen', '' => 'Auftrag'];
        $stand = match ($st['stand'] ?? '') {
            'laeuft', 'wartet' => self::tag('warn', 'läuft'), 'fertig' => self::tag('ok', 'fertig'), 'fehler' => self::tag('err', 'Fehler'), default => '',
        };
        return $stand === '' ? '' : '<p>' . tf_h($namen[$st['aktion'] ?? ''] ?? 'Auftrag') . ': ' . $stand . ' <span class="muted">' . tf_h((string)($st['meldung'] ?? '')) . '</span></p>';
    }

    /** Ansagen: Piper (optional nachgeladen) einrichten/entfernen, Ansagen erzeugen, Stand des letzten Auftrags. */
    private static function ansagen(string $csrf, string $tts): string {
        $knopf = self::auftragKnopf($csrf);
        $o = '<h3>Ansagen</h3><p>' . (Anlage::piperBereit() ? self::tag('ok', 'Piper eingerichtet') : self::tag('opt', 'Piper nicht geladen'))
            . ' ' . (Anlage::kokoroBereit() ? self::tag('ok', 'Kokoro eingerichtet') : '') . (Anlage::googleBereit() ? ' ' . self::tag('ok', 'Google-Schlüssel gespeichert') : '')
            . (Anlage::googleErsatz() ? ' ' . self::tag('warn', 'Google spricht, solange Piper nicht eingerichtet ist') : '')
            . ' <span class="muted">Erzeugte Ansagen: ' . Anlage::ansagenAnzahl() . '</span></p>'
            . '<p class="muted">Piper wird nur bei Bedarf geladen (Python-Pakete mit festen Versionen und die Stimme „Thorsten“, zusammen etwa 200 MB), damit das Modul klein bleibt. '
            . 'Eigene Aufnahmen über die Nebenstelle 777 haben Vorrang vor erzeugten Ansagen.</p><div class="tf-knoepfe tf-links">';
        if (!Anlage::piperBereit()) $o .= $knopf('piper-einrichten', 'Piper einrichten', 'primary', 'Piper und die Stimme jetzt aus dem Internet laden (etwa 200 MB)?');
        else $o .= $knopf('piper-entfernen', 'Piper entfernen', 'danger', 'Piper und die Stimme löschen? Erzeugte Ansagen bleiben.');
        if ($tts === 'kokoro' || Anlage::kokoroBereit()) $o .= Anlage::kokoroBereit() ? $knopf('kokoro-entfernen', 'Kokoro entfernen', 'danger', 'Kokoro löschen? Erzeugte Ansagen bleiben.')
            : $knopf('kokoro-einrichten', 'Kokoro einrichten', 'primary', 'Kokoro-Thorsten jetzt laden? Das sind mehrere GB (PyTorch, Modell) und dauert lange.');
        if (Anlage::ttsBereit()) $o .= $knopf('ansagen-erzeugen', 'Geänderte Ansagen erzeugen', 'primary') . $knopf('ansagen-erzeugen', 'Alle neu erzeugen', 'secondary', 'Alle Ansagen neu erzeugen? Das dauert einige Minuten.', ['alle' => '1']);
        $o .= '</div>';
        return $o . self::auftragStand();
    }

    private const TAGE = ['montag' => 'Mo', 'dienstag' => 'Di', 'mittwoch' => 'Mi', 'donnerstag' => 'Do', 'freitag' => 'Fr', 'samstag' => 'Sa', 'sonntag' => 'So'];
    private const ZEIT_HILFE = [
        'oeffnungszeiten' => 'Wann die Praxis geöffnet ist. Danach richten sich Begrüßung und Ansage der Öffnungszeiten.',
        'telefonzeiten' => 'Wann Anrufer zur Praxis durchgestellt werden. Außerhalb nimmt das Sprachmenü nur Anliegen auf.',
        'apothekenzeiten' => 'Wann Apotheken und Pflegedienste die eigene Taste nutzen können.',
        'fachstellenzeiten' => 'Wann Krankenhäuser, Rettungsdienst, Notärzte und Kollegen das rote Telefon erreichen.',
    ];
    /** Abschnitte der Seite: Titel und die Gruppen bzw. Namen der Ansagen von Kienzlefon. */
    private const TEXTE = [
        'begruessung' => ['Begrüßung und Notfall', ['greeting_open', 'greeting_closed', 'emergency', 'urgent_help']],
        'menue' => ['Menü und Tasten', ['menu_open', 'menu_closed', 'opening_hours_choice', 'zeiten_und_menue']],
        'anliegen' => ['Aufnahme von Anliegen', ['datenerfassung', 'abschluss_und_fehler']],
        'warteschlange' => ['Warteschlange', ['warteschlange']],
        'verwaltung' => ['Ansagen-Telefon (777)', ['interne_verwaltung']],
        'weitere' => ['Weitere Texte', ['weitere_ansagen']],
    ];

    private static function verborgen(string $csrf, string $stand): string {
        return '<input type="hidden" name="kienzle-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="sprachmenue-texte"><input type="hidden" name="stand" value="' . tf_h($stand) . '">';
    }

    private static function ansageFeld(array $a, bool $anhoeren): string {
        $h = 'tf_h';
        $n = (string)$a['name'];
        $o = '<div class="tf-ansage"><label for="a-' . $h($n) . '">' . $h((string)$a['label']) . '</label>';
        if ($a['erzeugt']) {
            $o .= '<textarea id="a-' . $h($n) . '" rows="2" disabled>' . $h((string)$a['text']) . '</textarea><small class="muted">Wird aus den Menütasten erzeugt, weil die Tasten geändert sind.</small>';
        } else {
            $zeilen = max(1, min(6, (int)ceil(mb_strlen((string)$a['text']) / 90)));
            $o .= '<textarea id="a-' . $h($n) . '" name="ansage[' . $h($n) . ']" rows="' . $zeilen . '" maxlength="5000">' . $h((string)$a['text']) . '</textarea>';
            if ((string)$a['text'] !== (string)$a['standard']) $o .= '<small class="muted">Vorgabe: ' . $h((string)$a['standard']) . '</small>';
        }
        $o .= '<div class="tf-ansage-zeile">';
        if ($a['modus'] !== null) {
            $o .= '<label class="tf-inline">Spielen: <select name="modus[' . $h((string)$a['modus_name']) . ']">';
            foreach (Anlage::MODI as $k => $v) $o .= '<option value="' . $k . '"' . ($k === $a['modus'] ? ' selected' : '') . '>' . $h($v) . '</option>';
            $o .= '</select></label>';
        }
        $hoer = preg_replace('/^(opening_hours|phone_hours)_.*$/', '$1', $n);
        if ($anhoeren && Anlage::ansageDatei((string)$hoer) !== null) $o .= '<audio controls preload="none" src="' . $h(tf_basis()) . '/ansage/' . $h((string)$hoer) . '.wav"></audio>';
        return $o . '</div></div>';
    }

    /** Seite „Sprachmenü“: Zeiten, Ansagetexte und Menütasten als Ausklappzeilen. */
    /** Wartemusik: Klingelzeichen, Musik von Johannes Plachetka oder eigene Datei (Upload per fetch, assets/app.js). */
    private static function wartemusik(string $csrf, string $modus): string {
        $h = 'tf_h';
        $w = Anlage::wartemusik();
        $wahl = $modus === 'musik' && $w['bereit'] ? $w['quelle'] : 'klingelzeichen';
        $marke = match ($wahl) { 'plachetka' => self::tag('ok', 'Musik von Johannes Plachetka'), 'eigene' => self::tag('ok', 'eigene Musik'), default => self::tag('opt', 'Klingelzeichen') };
        $punkt = static fn(string $wert, string $text, bool $an = true) => $an ? '<label class="check"><input type="radio" name="wahl" value="' . $wert . '"' . ($wahl === $wert ? ' checked' : '') . '> ' . $text . '</label>' : '';
        $o = '<p class="muted">Was Anrufer in der Warteschlange hören. Am Telefon anhören: Nebenstelle 8805 (sobald Musik eingerichtet ist).</p>'
            . '<form method="post" class="tf-form">' . '<input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="wartemusik">'
            . $punkt('klingelzeichen', 'Klingelzeichen')
            . $punkt('plachetka', 'Wartemelodie von Johannes Plachetka (41 Sekunden, frei nutzbar unter MIT-Lizenz)')
            . $punkt('eigene', 'Eigene Musik (hochgeladen' . ($w['dauer'] ? ', ' . $h(gmdate($w['dauer'] >= 3600 ? 'G:i:s' : 'i:s', $w['dauer'])) . ' min' : '') . ')', $w['quelle'] === 'eigene')
            . '<button class="primary" type="submit">Speichern</button></form>';
        if ($w['bereit']) $o .= '<p class="tf-ansage-zeile">Eingerichtet: <audio controls preload="none" src="' . $h(tf_basis()) . '/wartemusik.wav"></audio></p>';
        $o .= '<h3>Eigene Musik hochladen</h3><p class="muted">MP3, WAV, OGG, FLAC oder M4A, höchstens 7 MB und 30 Minuten. Die Lautstärke wird angeglichen. '
            . '<strong>Nur Musik verwenden, für die die Praxis die Rechte hat</strong> (z. B. GEMA-freie Musik); urheberrechtlich geschützte Musik in der Warteschleife ist meldepflichtig.</p>'
            . '<div class="tf-ansage-zeile"><input type="file" id="wm-datei" accept="audio/*,.mp3,.wav,.ogg,.flac,.m4a"><button type="button" class="secondary" id="wm-los" data-ziel="' . $h(tf_basis()) . '/wartemusik" data-csrf="' . $h($csrf)
            . '" data-max="' . Anlage::WARTEMUSIK_MAX . '">Hochladen und einschalten</button></div><p class="muted" id="wm-status" role="status"></p>';
        if ($w['bereit']) $o .= '<form method="post"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf)
            . '"><input type="hidden" name="aktion" value="wartemusik"><input type="hidden" name="wahl" value="entfernen"><button class="small danger" type="submit" data-loeschen="Wartemusik löschen?" title="Danach hören Anrufer das Klingelzeichen.">Wartemusik löschen</button></form>';
        return self::karte('wartemusik', 'Wartemusik', $marke, $o);
    }

    /** Öffnungszeiten kommen aus der Basis (Verbindung „zeiten“): Öffnungs- und Telefonzeiten nur anzeigen. */
    public static bool $zeitenZentral = false;

    public static function sprachmenue(array $d, string $csrf, ?string $meldung, ?string $fehler, string $wartemusik = 'klingelzeichen'): string {
        $h = 'tf_h';
        $o = '<div class="tf">' . self::kopfzeile('/sprachmenue') . self::meldungen($meldung, $fehler) . self::einstAuf('/sprachmenue');
        if (!($d['bereit'] ?? false)) {
            return $o . '<section class="card"><p>Das Sprachmenü ist noch nicht eingeschaltet.</p><p class="muted">Ein Admin schaltet es unter Einstellungen → Sprachmenü und Stimme ein.</p></section>' . self::einstZu() . '</div>';
        }
        $st = Anlage::auftragStatus();
        $tts = Anlage::ttsBereit();
        $o .= '<p class="muted">So läuft ein Anruf ab. Ein Klick auf einen Baustein zeigt rechts seine Zeiten, Texte oder Tasten. Änderungen gelten sofort; geänderte Texte werden danach mit der Sprachausgabe neu erzeugt'
            . ($tts ? '' : ' – dafür muss sie zuerst unter Einstellungen → Sprachmenü und Stimme eingerichtet sein') . '. Platzhalter: {praxisname}.</p>';
        if (in_array($st['stand'] ?? '', ['laeuft', 'wartet'], true)) $o .= '<p>' . self::tag('warn', 'Ansagen werden erzeugt') . ' <span class="muted">' . $h((string)($st['meldung'] ?? '')) . '</span></p>';
        elseif (($st['stand'] ?? '') === 'fehler') $o .= '<p>' . self::tag('err', 'Fehler beim Erzeugen') . ' <span class="muted">' . $h((string)($st['meldung'] ?? '')) . '</span></p>';
        $stand = (string)$d['stand'];
        if (self::$zeitenZentral) {
            $zs = Anlage::zeitenStand();
            $o .= '<p class="muted">Öffnungs- und Telefonzeiten, Urlaube, Feiertage und Vertretungen kommen aus <a href="/verwaltung/zeiten">Praxis → Öffnungszeiten</a>. '
                . 'Für jede Schließung entsteht dort automatisch eine Ansage' . ($zs ? ' (zurzeit ' . (int)($zs['ansagen'] ?? 0) . ')' : '') . '.</p>';
        }
        // Bereiche (rechts) und ihr Kurztext für den Baustein (links): Kennung → HTML bzw. Text.
        $teile = $kurz = $titelVon = [];
        foreach ($d['zeiten'] as $s => $z) {
            $zentral = self::$zeitenZentral && in_array($s, ['oeffnungszeiten', 'telefonzeiten'], true);
            $tage = array_keys(array_filter($z['tage'], fn($v) => trim((string)$v) !== ''));
            $pflicht = in_array($s, ['oeffnungszeiten', 'telefonzeiten'], true);
            $marke = $tage ? self::tag('ok', implode(', ', array_map(fn($t) => self::TAGE[$t] ?? $t, $tage))) : ($pflicht ? self::tag('warn', 'keine Zeiten') : self::tag('opt', 'aus'));
            $kurz['z-' . $s] = $tage ? implode(', ', array_map(fn($t) => self::TAGE[$t] ?? $t, $tage)) : ($pflicht ? 'keine Zeiten eingetragen' : 'aus');
            $titelVon['z-' . $s] = (string)$z['titel'];
            $f = '<p class="muted">' . $h(self::ZEIT_HILFE[$s] ?? '') . ' Mehrere Zeiträume mit Komma trennen, z. B. 08:00-12:00, 14:00-18:00; leer = geschlossen.</p><div class="tf-zeiten">';
            foreach ($z['tage'] as $tag => $v) {
                $f .= '<label for="z-' . $h($s . '-' . $tag) . '">' . $h(ucfirst((string)$tag)) . '</label><input id="z-' . $h($s . '-' . $tag) . '" name="zeit[' . $h($s) . '][' . $h((string)$tag) . ']" value="' . $h((string)$v)
                    . '" maxlength="200" placeholder="geschlossen" pattern="[0-9:\-, ;]*" inputmode="numeric"' . ($zentral ? ' disabled' : '') . '>';
            }
            $f .= '</div>';
            if ($s !== 'oeffnungszeiten' && !$zentral) {
                $f .= '<p><button type="button" class="small secondary" data-zeiten-von="oeffnungszeiten" data-zeiten-werte="' . $h((string)json_encode($d['zeiten']['oeffnungszeiten']['tage'] ?? [], JSON_UNESCAPED_UNICODE))
                    . '" title="Kopiert die Zeiten aus „Öffnungszeiten“ der Praxis in dieses Schema (alle sieben Tage). Es wird noch nichts gespeichert: danach unten auf „Speichern“ drücken, vorher kann man einzelne Tage noch ändern.">Zeiten der Praxis übernehmen</button> <span class="muted" data-zeiten-status></span></p>';
            }
            $teile['z-' . $s] = $zentral
                ? self::karte('z-' . $s, (string)$z['titel'], $marke, '<p class="muted">Kommt aus <a href="/verwaltung/zeiten?ansicht=woche">Praxis → Öffnungszeiten</a> und wird dort geändert.</p>' . $f)
                : self::karte('z-' . $s, (string)$z['titel'], $marke, '<form method="post" class="tf-form tf-breit">' . self::verborgen($csrf, $stand) . $f . '<button class="primary" type="submit">Speichern</button></form>');
        }
        $gruppen = [];
        foreach ($d['ansagen'] as $a) $gruppen[$a['gruppe']][] = $a;
        $nachName = array_column($d['ansagen'], null, 'name');
        $vergeben = [];
        foreach (self::TEXTE as $id => [$titel, $namen]) {
            $liste = [];
            foreach ($namen as $t) {
                foreach (isset($nachName[$t]) ? [$nachName[$t]] : ($gruppen[$t] ?? []) as $a) {
                    if (isset($vergeben[$a['name']])) continue;
                    $vergeben[$a['name']] = true;
                    $liste[] = $a;
                }
            }
            if (!$liste && $id !== 'menue') continue;
            $f = '';
            if ($id === 'menue') {
                $f .= '<p class="muted">Tasten der Auswahlmenüs. Leer = Auswahl aus. Ändert man Tasten, werden die Menütexte daraus erzeugt.</p><div class="tf-tasten">';
                foreach ($d['tasten'] as $m) {
                    $f .= '<fieldset><legend>' . $h((string)$m['titel']) . '</legend>';
                    foreach ($m['tasten'] as $t) {
                        $f .= '<label>' . $h((string)$t['label']) . '<input name="taste[' . $h((string)$t['id']) . ']" value="' . $h((string)$t['taste']) . '" maxlength="1" pattern="[0-9*#]?" class="tf-taste" title="Vorgabe: '
                            . $h((string)$t['standard'] ?: 'keine') . '"></label>';
                    }
                    $f .= '</fieldset>';
                }
                $f .= '</div>';
            }
            $zahlen = array_filter($liste, fn($a) => str_starts_with((string)$a['name'], 'queue_digit_'));
            $haupt = array_filter($liste, fn($a) => !str_starts_with((string)$a['name'], 'queue_digit_'));
            foreach ($haupt as $a) $f .= self::ansageFeld($a, true);
            if ($zahlen) {
                $f .= '<details class="how"><summary>Zahlwörter für die Warteposition (' . count($zahlen) . ')</summary><div class="tf-zahlen">';
                foreach ($zahlen as $a) $f .= '<label>' . $h((string)$a['label']) . '<input name="ansage[' . $h((string)$a['name']) . ']" value="' . $h((string)$a['text']) . '" maxlength="200"></label>';
                $f .= '</div></details>';
            }
            $marke = self::tag('ok', count($liste) . ' ' . (count($liste) === 1 ? 'Text' : 'Texte'));
            $kurz['t-' . $id] = count($liste) . ' ' . (count($liste) === 1 ? 'Text' : 'Texte');
            $titelVon['t-' . $id] = $titel;
            $teile['t-' . $id] = self::karte('t-' . $id, $titel, $marke, '<form method="post" class="tf-form tf-breit">' . self::verborgen($csrf, $stand) . $f . '<button class="primary" type="submit">Speichern</button></form>');
        }
        $teile['wartemusik'] = self::wartemusik($csrf, $wartemusik);
        $w = Anlage::wartemusik();
        $kurz['wartemusik'] = $wartemusik === 'musik' && $w['bereit'] ? ($w['quelle'] === 'eigene' ? 'eigene Musik' : 'Musik von Johannes Plachetka') : 'Klingelzeichen';
        $e = Einfach::einstellungen(self::$cfg);
        foreach (self::einfachTeile($e, $csrf) as $id => [$titel, $knapp, $html]) { $teile[$id] = $html; $kurz[$id] = $knapp; $titelVon[$id] = $titel; }
        $b = isset($teile[self::$bereich]) ? self::$bereich : ($e['an'] ? 'e-menue' : (string)array_key_first($teile));
        $kette = $e['an'] ? self::ablaufEinfach($e, $teile, $kurz, $titelVon, $nachName, $b) : self::ablauf($d, $teile, $kurz, $titelVon, $nachName, $b);
        return $o . '<div class="tf-ablauf-seite">' . $kette . '<div id="tf-bereich">' . $teile[$b] . '</div></div>' . self::einstZu() . '</div>';
    }

    /**
     * Einstellungen → KI-Zusammenfassung (Wunsch des Nutzers 10.12.2026; keine Entwürfe gezeigt). Bei einem externen Dienst steht die
     * Datenschutz-Warnung über dem Formular; ohne Haken „gelesen und erfüllt“ lehnt Ki::speichern ab.
     */
    private static function kiKarte(string $csrf): string {
        $h = 'tf_h';
        $e = Ki::laden();
        $an = Ki::an();
        $bestaetigt = is_array($e['bestaetigt']);
        $marke = !$an ? self::tag('opt', 'aus') : (Ki::extern($e) ? self::tag('warn', 'extern: ' . (Ki::ANBIETER[$e['anbieter']] ?? '')) : self::tag('ok', 'im Praxisnetz'));
        $vorschlaege = static fn(string $id, array $l) => '<datalist id="' . $id . '">' . implode('', array_map(fn($m) => '<option value="' . $h($m) . '">', $l)) . '</datalist>';
        $o = '<p class="muted">Am Anliegen erscheint der Knopf „Mit KI zusammenfassen“. Dorthin geht nur das Anliegen selbst (Aufnahme bzw. Text von Medikamenten, Fachrichtung, Grund, Anliegen) – '
            . 'nie Name, Geburtsdatum, Rückruf- oder Anrufernummer. Das Ergebnis steht verschlüsselt als Kommentar am Anliegen.</p>';
        $warnung = '<div class="notice warn tf-ki-warnung" role="alert"><strong>Datenschutz: externer KI-Dienst</strong><p>' . $h(Ki::WARNUNG) . '</p></div>';
        if ($bestaetigt) {
            $o .= '<p>' . self::tag('warn', 'externer Dienst') . ' <span class="muted">Datenschutz-Hinweise bestätigt von ' . $h((string)($e['bestaetigt']['name'] ?? '')) . ' am '
                . $h(date('d.m.Y, H:i', (int)($e['bestaetigt']['zeit'] ?? 0))) . ' Uhr für ' . $h((string)($e['bestaetigt']['ziel'] ?? '')) . '.</span></p>'
                . '<details class="how"><summary>Datenschutz-Hinweise noch einmal lesen</summary>' . $warnung . '</details>';
        } else {
            $o .= '<details class="how" data-ki-warnung' . ($e['anbieter'] !== 'aus' ? ' open' : '') . '><summary>Vor dem Einschalten eines externen Dienstes lesen</summary>' . $warnung . '</details>';
        }
        $f = self::auswahl('anbieter', 'Anbieter', Ki::ANBIETER, $e['anbieter'])
            . self::feld('url', 'Adresse des eigenen KI-Servers (nur „Eigener KI-Server“)', $e['url'], 'OpenAI-kompatible Schnittstelle, z. B. http://192.0.2.20:11434/v1 (Ollama) oder http://192.0.2.20:1234/v1 (LM Studio).', 'url', ' maxlength="200"')
            . self::feld('schluessel', 'API-Schlüssel', '', $e['schluessel'] !== '' ? 'Gespeichert. Leer lassen, um ihn zu behalten.' : 'Für IONOS (Token aus dem IONOS-Konto) und OpenAI nötig, beim eigenen Server meist leer.', 'password', ' autocomplete="new-password"')
            . ($e['schluessel'] !== '' ? self::haken('schluessel_entfernen', 'Gespeicherten Schlüssel löschen', false) : '')
            . self::feld('modell_text', 'Modell für die Zusammenfassung', $e['modell_text'], 'Vorschläge: ' . implode(', ', Ki::MODELLE_LOKAL) . ' (eigener Server), ' . implode(', ', Ki::MODELLE_IONOS) . ' (IONOS, genauer Name in der Modellliste des IONOS-Kontos), '
                . implode(', ', Ki::MODELLE_TEXT) . ' (OpenAI).', 'text', ' list="tf-ki-modelle" maxlength="80"')
            . $vorschlaege('tf-ki-modelle', [...Ki::MODELLE_LOKAL, ...Ki::MODELLE_IONOS, ...Ki::MODELLE_TEXT])
            . self::auswahl('ton', 'Aufnahme in Text umwandeln', Ki::TON, $e['ton'])
            . self::feld('modell_ton', 'Modell für die Umwandlung in Text', $e['modell_ton'], 'Nur wenn die Aufnahme an den KI-Dienst geht. Vorschläge: ' . implode(', ', Ki::MODELLE_TON) . '.', 'text', ' list="tf-ki-ton" maxlength="80"')
            . $vorschlaege('tf-ki-ton', Ki::MODELLE_TON)
            . self::auswahl('automatisch', 'Automatisch an die KI senden', Ki::AUTOMATISCH, $e['automatisch'])
            . '<p class="muted">Automatisch: Neue Anliegen ab dem Einschalten gehen innerhalb etwa einer Minute an die KI, ohne Knopfdruck; das Ergebnis steht wie sonst als Kommentar am Anliegen. '
            . 'Klappt es nicht, wird es bis zu ' . Ki::AUTO_VERSUCHE . '-mal versucht; danach bleibt der Knopf am Anliegen.</p>'
            . '<label for="tf-ki-prompt">Anweisung an die KI (Prompt)<textarea id="tf-ki-prompt" name="prompt" rows="6" maxlength="' . Ki::MAX_PROMPT . '">' . $h(Ki::prompt($e)) . '</textarea>'
            . '<small class="muted">Leer = Vorgabe. Die KI bekommt danach die Art aus dem Telefonmenü und die Angaben zum Anliegen.</small></label>'
            . (!$bestaetigt ? self::haken('datenschutz', 'Ich habe die Datenschutz-Hinweise gelesen. Vertrag zur Auftragsverarbeitung, Rechtsgrundlage und Information der Patientinnen und Patienten liegen vor.', false) : '');
        return self::karte('ki', 'KI-Zusammenfassung', $marke, $o . self::formular($csrf, 'ki-speichern', $f, 'Speichern', 'tf-form tf-breit'));
    }

    /** Kopf eines Formulars des einfachen Ablaufs. */
    private static function einfachForm(string $csrf, string $innen): string {
        return '<form method="post" class="tf-form tf-breit"><input type="hidden" name="kienzle-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="einfach-speichern">'
            . $innen . '<button class="primary" type="submit">Speichern</button></form>';
    }

    /** Textfelder (Vorgabe als Platzhalter, eigener Text als Wert). */
    private static function einfachTexte(array $e, array $namen): string {
        $h = 'tf_h';
        $o = '';
        foreach ($namen as $n) {
            [$titel, $vorgabe] = Einfach::TEXTE[$n];
            $wert = (string)($e['texte'][$n] ?? '');
            $o .= '<div class="tf-ansage"><label for="e-' . $h($n) . '">' . $h($titel) . '</label><textarea id="e-' . $h($n) . '" name="text[' . $h($n) . ']" rows="2" maxlength="' . Einfach::MAX_TEXT
                . '" placeholder="' . $h($vorgabe) . '">' . $h($wert) . '</textarea>' . ($wert !== '' ? '<small class="muted">Leer = Vorgabe: „' . $h($vorgabe) . '“</small>' : '') . '</div>';
        }
        return $o;
    }

    /**
     * Bausteine des einfachen Ablaufs (Wunsch des Nutzers 10.12.2026; keine Entwürfe gezeigt): Kennung → [Titel, Kurztext, Bereich].
     * „e-ablauf“ (einfach oder ausführlich) gibt es immer, damit man zurückschalten kann.
     */
    private static function einfachTeile(array $e, string $csrf): array {
        $h = 'tf_h';
        $out = [];
        $bereit = Einfach::bereit($e);
        $hinweis = $e['an'] && !$bereit ? '<p>' . self::tag('warn', 'Ansagen fehlen noch') . ' <span class="muted">Bis sie erzeugt sind, spielt das Telefon das ausführliche Menü. '
            . (Anlage::ttsBereit() ? 'Sie entstehen nach dem Speichern von selbst.' : 'Dafür zuerst unter Einstellungen → Sprachmenü und Stimme die Sprachausgabe einrichten.') . '</span></p>' : '';
        $wahl = '';
        foreach (['einfach' => 'Einfach: 1 Rezept/Überweisung, 2 Termin, 3 Praxis, 9 Fachpersonal', 'ausfuehrlich' => 'Ausführlich: bisheriges Menü mit Untermenüs'] as $w => $l) {
            $wahl .= '<label class="tf-wahl"><input type="radio" name="ablauf" value="' . $w . '"' . (($w === 'einfach') === $e['an'] ? ' checked' : '') . '> ' . $h($l) . '</label>';
        }
        $out['e-ablauf'] = ['Art des Ablaufs', $e['an'] ? 'einfach' : 'ausführlich', self::karte('e-ablauf', 'Art des Ablaufs', self::tag('ok', $e['an'] ? 'einfach' : 'ausführlich'),
            $hinweis . self::einfachForm($csrf, '<p class="muted">Der einfache Ablauf fragt nur das Nötigste ab. Bei bekannter Nummer aus dem Telefonbuch nur den Namen, sonst Name und Geburtsdatum, '
                . 'dann das Anliegen als Aufnahme. Rezept und Termin gehen auch bei geschlossener Praxis.</p>' . $wahl))];
        if (!$e['an']) return $out;
        // Tasten
        $f = '<p class="muted">Leer = Funktion aus. Jede Ziffer nur einmal.</p><div class="tf-tasten"><fieldset><legend>Tasten</legend>';
        foreach (Einfach::FUNKTIONEN as $fn => $l) {
            $f .= '<label>' . $h($l) . '<input name="taste[' . $fn . ']" value="' . $h($e['tasten'][$fn]) . '" maxlength="1" pattern="[0-9]?" class="tf-taste" title="Vorgabe: ' . Einfach::TASTEN[$fn] . '"></label>';
        }
        $f .= '</fieldset></div><p class="muted">{taste} im Text wird durch die Taste ersetzt.</p>';
        $belegt = array_filter($e['tasten'], fn($t) => $t !== '');
        $out['e-menue'] = ['Auswahl mit Tasten', implode(' · ', array_map(fn($fn) => $e['tasten'][$fn] . ' ' . ['rezept' => 'Rezept/Überweisung', 'termin' => 'Termin', 'praxis' => 'Praxis', 'fach' => 'Fachpersonal'][$fn], array_keys($belegt))),
            self::karte('e-menue', 'Auswahl mit Tasten', $hinweis !== '' ? self::tag('warn', 'noch nicht aktiv') : self::tag('ok', count($belegt) . ' Tasten'), $hinweis . self::einfachForm($csrf, $f . self::einfachTexte($e, Einfach::BAUSTEINE['e-menue'][1])))];
        $hilfe = [
            'e-rezept' => 'Nach Name (und Geburtsdatum) spricht der Anrufer sein Rezept oder seine Überweisung auf. Das Anliegen steht danach unter „Anliegen“ als „Rezept/Überweisung“ mit Aufnahme; Whisper schreibt den Text dazu.',
            'e-termin' => 'Wie Rezept: Name (und Geburtsdatum), dann der Terminwunsch als Aufnahme. Steht unter „Anliegen“ als „Termin“.',
            'e-person' => 'Steht die Nummer des Anrufers im Telefonbuch (Patienten), fragt das Telefon nur Vor- und Nachnamen; sonst zusätzlich das Geburtsdatum. Ohne übertragene Nummer fragt es nach einer Rückrufnummer.',
            'e-praxis' => 'Zu Telefonzeiten geht der Anruf in die Warteschlange der Praxis. Außerhalb sagt das Telefon den Text unten und bietet die Tasten noch einmal an.',
            'e-zu' => 'Ist die Praxis geschlossen, sagt das Telefon nach der Begrüßung an, wer vertritt (Vertretungspraxis aus Praxis → Öffnungszeiten, sonst Bereitschaftsdienst) und wann die Praxis wieder öffnet. Danach gehen Rezept, Termin und Fachpersonal weiter.',
        ];
        $knapp = ['e-rezept' => 'Aufnahme → „Anliegen“', 'e-termin' => 'Aufnahme → „Anliegen“', 'e-person' => 'bekannt: Name · unbekannt: Name und Geburtsdatum',
            'e-praxis' => 'Warteschlange, nur zu Telefonzeiten', 'e-zu' => 'Vertretung bzw. Wiederöffnung'];
        foreach ($hilfe as $id => $text) {
            [$titel, $namen] = Einfach::BAUSTEINE[$id];
            $extra = '';
            if ($id === 'e-zu') {
                $zu = Einfach::zuAbschnitte();
                $extra = $zu ? '<details class="how" open><summary>So klingt es in den nächsten Tagen</summary><ul class="tf-zu">' . implode('', array_map(fn($x) => '<li><span class="muted">'
                    . $h(date('d.m. H:i', (int)strtotime($x['von'])) . ' – ' . date('d.m. H:i', (int)strtotime($x['bis']))) . '</span> ' . $h($x['text']) . '</li>', $zu)) . '</ul></details>'
                    : '<p class="muted">Die Ansagen entstehen aus Praxis → Öffnungszeiten, sobald die Sprachausgabe eingerichtet ist.</p>';
                $extra .= '<p class="muted">Vertretungen und Bereitschaftsdienst trägt man unter <a href="/verwaltung/zeiten">Praxis → Öffnungszeiten</a> ein.</p>';
            }
            $out[$id] = [$titel, $knapp[$id], self::karte($id, $titel, '', '<p class="muted">' . $h($text) . '</p>' . $extra . self::einfachForm($csrf, self::einfachTexte($e, $namen)))];
        }
        return $out;
    }

    /** Sprachablauf „einfach“ als Kette (wie ablauf): geöffnet Begrüßung → Tasten → …; geschlossen Ansage → Vertretung → Tasten 1, 2, 9. */
    private static function ablaufEinfach(array $e, array $teile, array $kurz, array $titelVon, array $nachName, string $aktuell): string {
        $h = 'tf_h';
        $base = $h(tf_basis());
        $gezeigt = [];
        $knoten = function (string $id, string $symbol, string $titel, string $text, string $farbe = '', string $ziel = '') use ($teile, $kurz, $aktuell, $base, $h, &$gezeigt): string {
            if ($id !== '' && !isset($teile[$id])) return '';
            if ($id !== '') $gezeigt[$id] = true;
            $klasse = 'tf-knoten' . ($farbe !== '' ? ' ' . $farbe : '') . ($id !== '' && $id === $aktuell ? ' an' : '');
            $innen = self::sym($symbol) . '<span><strong>' . $h($titel) . '</strong><small>' . $h($text !== '' ? $text : ($kurz[$id] ?? '')) . '</small></span>';
            if ($id !== '') return '<a class="' . $klasse . '" href="' . $base . '/sprachmenue?b=' . $id . '#tf-bereich"' . ($id === $aktuell ? ' aria-current="true"' : '') . '>' . $innen . '</a>';
            return $ziel !== '' ? '<a class="' . $klasse . '" href="' . $h($ziel) . '">' . $innen . '</a>' : '<div class="' . $klasse . ' fest">' . $innen . '</div>';
        };
        $pfeil = '<span class="tf-pfeil" aria-hidden="true">' . self::sym('runter') . '</span>';
        $kette = static fn(array $k) => implode($pfeil, array_values(array_filter($k, fn($x) => $x !== '')));
        $t = $e['tasten'];
        $taste = static fn(string $f, string $l) => $t[$f] !== '' ? 'Taste ' . $t[$f] . ': ' . $l : '';
        $ausschnitt = static function (string $name) use ($nachName): string {
            $x = trim((string)($nachName[$name]['text'] ?? ''));
            return $x === '' ? '' : '„' . (mb_strlen($x) > 58 ? mb_substr($x, 0, 56) . ' …' : $x) . '“';
        };
        $anliegen = static fn(string $farbe) => [
            $t['rezept'] !== '' ? $knoten('e-rezept', 'notiz', $taste('rezept', 'Rezept oder Überweisung'), '', $farbe) : '',
            $t['termin'] !== '' ? $knoten('e-termin', 'kalender', $taste('termin', 'Terminwunsch'), '', $farbe) : '',
            $knoten('e-person', 'person', 'Name, bei unbekannter Nummer Geburtsdatum', ''),
            $knoten('', 'notiz', 'Anliegen aufnehmen', 'steht danach unter „Anliegen“ mit Aufnahme und Text', '', tf_basis() . '/'),
        ];
        $nummer = trim((string)(self::$cfg['telefon']['nummer_ein'] ?? ''));
        $offen = $kette([
            $knoten('t-begruessung', 'ansage', 'Begrüßung', $ausschnitt('greeting_open'), 'gruen'),
            $knoten('e-menue', 'tasten', 'Auswahl mit Tasten', '', 'blau'),
            ...$anliegen(''),
        ]);
        $praxis = $t['praxis'] !== '' ? $kette([
            $knoten('e-praxis', 'wartet', $taste('praxis', 'Mit der Praxis sprechen'), ''),
            $knoten('z-telefonzeiten', 'uhr', 'Ist Telefonzeit?', ($kurz['z-telefonzeiten'] ?? ''), 'gelb'),
            $knoten('t-warteschlange', 'wartet', 'Warteschlange', 'Ansage der Warteposition'),
            $knoten('wartemusik', 'musik', 'Wartemusik', ''),
        ]) : '';
        $fach = $t['fach'] !== '' ? $knoten('z-fachstellenzeiten', 'flagge', $taste('fach', 'Medizinisches Fachpersonal'), 'rotes Telefon: ' . ($kurz['z-fachstellenzeiten'] ?? ''), 'rot') : '';
        $zu = $kette([
            $knoten('t-begruessung', 'ansage', 'Ansage', $ausschnitt('greeting_closed'), 'rot'),
            $knoten('e-zu', 'kalender', 'Vertretung und Wiederöffnung', '', 'gelb'),
            $knoten('e-menue', 'tasten', 'Auswahl mit Tasten', implode(' · ', array_filter([$t['rezept'] !== '' ? $t['rezept'] . ' Rezept' : '', $t['termin'] !== '' ? $t['termin'] . ' Termin' : '',
                $t['fach'] !== '' ? $t['fach'] . ' Fachpersonal' : ''])), 'blau'),
            ...$anliegen(''),
        ]);
        $o = '<nav class="tf-ablauf" aria-label="Sprachablauf">'
            . $kette([
                $knoten('e-ablauf', 'einstellungen', 'Einfacher Ablauf', 'umschalten auf ausführlich'),
                $knoten('', 'anruf', 'Anruf kommt', $nummer !== '' ? 'Telefonnummer ' . $nummer : 'Telefonnummer der Praxis', '', self::$admin ? tf_basis() . '/einstellungen?b=rufnummern' : ''),
                $knoten('z-oeffnungszeiten', 'uhr', 'Ist die Praxis geöffnet?', '', 'gelb'),
            ])
            . '<div class="tf-zweige"><div class="tf-zweig"><em>geöffnet</em>' . $offen . '</div><div class="tf-zweig"><em>geschlossen</em>' . $zu . '</div></div>';
        $neben = $praxis . $fach;
        foreach ($teile as $id => $x) {
            $id = (string)$id;
            if (isset($gezeigt[$id]) || str_starts_with($id, 't-') || in_array($id, ['z-apothekenzeiten'], true)) continue;
            $neben .= $knoten($id, str_starts_with($id, 'z-') ? 'uhr' : 'notiz', $titelVon[$id] ?? $id, '');
        }
        return $o . ($neben !== '' ? '<p class="tf-ablauf-titel">Weitere Tasten und Einstellungen</p><div class="tf-neben">' . $neben . '</div>' : '') . '</nav>';
    }

    /**
     * Sprachablauf als Kette von oben nach unten (Entwurf A, Wahl des Nutzers 02.12.2026): Jeder Baustein ist ein Link, der rechts seinen Bereich zeigt.
     * Die Reihenfolge ist fest (sie gehört zur Anlage); eingestellt werden Zeiten, Texte und Tasten.
     */
    private static function ablauf(array $d, array $teile, array $kurz, array $titelVon, array $nachName, string $aktuell): string {
        $h = 'tf_h';
        $base = $h(tf_basis());
        $gezeigt = [];
        $ausschnitt = static function (string $name) use ($nachName): string {
            $t = trim((string)($nachName[$name]['text'] ?? ''));
            return $t === '' ? '' : '„' . (mb_strlen($t) > 58 ? mb_substr($t, 0, 56) . ' …' : $t) . '“';
        };
        $knoten = function (string $id, string $symbol, string $titel, string $text, string $farbe = '', string $ziel = '') use ($teile, $kurz, $aktuell, $base, $h, &$gezeigt): string {
            if ($id !== '' && !isset($teile[$id])) return '';
            if ($id !== '') $gezeigt[$id] = true;
            $klasse = 'tf-knoten' . ($farbe !== '' ? ' ' . $farbe : '') . ($id !== '' && $id === $aktuell ? ' an' : '');
            $innen = self::sym($symbol) . '<span><strong>' . $h($titel) . '</strong><small>' . $h($text !== '' ? $text : ($kurz[$id] ?? '')) . '</small></span>';
            if ($id !== '') return '<a class="' . $klasse . '" href="' . $base . '/sprachmenue?b=' . $id . '#tf-bereich"' . ($id === $aktuell ? ' aria-current="true"' : '') . '>' . $innen . '</a>';
            return $ziel !== '' ? '<a class="' . $klasse . '" href="' . $h($ziel) . '">' . $innen . '</a>' : '<div class="' . $klasse . ' fest">' . $innen . '</div>';
        };
        $pfeil = '<span class="tf-pfeil" aria-hidden="true">' . self::sym('runter') . '</span>';
        $kette = static fn(array $k) => implode($pfeil, array_values(array_filter($k, fn($x) => $x !== '')));
        $tasten = [];
        foreach (($d['tasten'][0]['tasten'] ?? []) as $t) if ((string)$t['taste'] !== '') $tasten[] = $t['taste'] . ' ' . $t['label'];
        $tastenText = $tasten ? implode(' · ', array_slice($tasten, 0, 4)) . (count($tasten) > 4 ? ' …' : '') : 'Tasten der Auswahl';
        $nummer = trim((string)(self::$cfg['telefon']['nummer_ein'] ?? ''));
        $offen = $kette([
            $knoten('t-begruessung', 'ansage', 'Begrüßung', $ausschnitt('greeting_open'), 'gruen'),
            $knoten('t-menue', 'tasten', 'Auswahl mit Tasten', $tastenText, 'blau'),
            $knoten('z-telefonzeiten', 'uhr', 'Ist Telefonzeit?', ($kurz['z-telefonzeiten'] ?? '') . ' – sonst nur Anliegen', 'gelb'),
            $knoten('t-warteschlange', 'wartet', 'Warteschlange', 'Ansage der Warteposition'),
            $knoten('wartemusik', 'musik', 'Wartemusik', ''),
            self::$rufgruppen ? $knoten('', 'team', 'Telefone klingeln', 'Rufgruppen „Normal“ und „ROT“', '', tf_basis() . '/rufgruppen')
                : $knoten('', 'team', 'Telefone klingeln', 'alle Telefone der Warteschlange'),
        ]);
        $zu = $kette([
            $knoten('t-begruessung', 'ansage', 'Ansage', $ausschnitt('greeting_closed'), 'rot'),
            $knoten('t-anliegen', 'notiz', 'Anliegen aufnehmen', 'Rezept, Überweisung, Termin, Rückruf – steht danach unter „Anliegen“'),
        ]);
        $o = '<nav class="tf-ablauf" aria-label="Sprachablauf">'
            . $kette([
                $knoten('', 'anruf', 'Anruf kommt', $nummer !== '' ? 'Telefonnummer ' . $nummer : 'Telefonnummer der Praxis', '', self::$admin ? tf_basis() . '/einstellungen?b=rufnummern' : ''),
                $knoten('z-oeffnungszeiten', 'uhr', 'Ist die Praxis geöffnet?', '', 'gelb'),
            ])
            . '<div class="tf-zweige"><div class="tf-zweig"><em>geöffnet</em>' . $offen . '</div><div class="tf-zweig"><em>geschlossen</em>' . $zu . '</div></div>';
        $neben = $knoten('z-apothekenzeiten', 'uhr', 'Apotheken und Pflegedienste', 'eigene Taste: ' . ($kurz['z-apothekenzeiten'] ?? ''))
            . $knoten('z-fachstellenzeiten', 'flagge', 'Fachstellen (rotes Telefon)', 'Krankenhaus, Rettungsdienst, Kollegen: ' . ($kurz['z-fachstellenzeiten'] ?? ''), 'rot');
        foreach ($teile as $id => $x) if (!isset($gezeigt[$id])) $neben .= $knoten((string)$id, str_starts_with((string)$id, 'z-') ? 'uhr' : 'notiz', $titelVon[$id] ?? (string)$id, '');
        return $o . ($neben !== '' ? '<p class="tf-ablauf-titel">Eigene Wege und weitere Texte</p><div class="tf-neben">' . $neben . '</div>' : '') . '</nav>';
    }

    private static function wert(mixed $v): string { return is_scalar($v) ? trim((string)$v) : ''; }

    /** Felder eines Vorgangs (oder eines Anliegens) als Liste; leere Felder fallen weg. */
    private static function felder(array $d): string {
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

    /** SMS an den Anrufer (Nachrichten-Ausgang der Basis): Stand der letzten SMS und ein aufklappbares Formular mit Textvorschlag. */
    private static function smsTeil(array $v, string $bereich, string $csrf, array $sms): string {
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
        $b = $h(tf_basis());
        // Antworttexte (Telefon → Einstellungen → Antworttexte): passende als Knöpfe, ein Klick setzt den Text ein (app.js, data-sms-text).
        $texte = Antworttexte::fuer($v, (array)($sms['praxis_daten'] ?? ['name' => (string)($sms['praxis'] ?? '')]), $sms['antworttexte'] ?? null);
        $erster = $texte[0]['text'] ?? Vorgaenge::smsVorlage((string)$v['typ'], (string)($sms['praxis'] ?? ''));
        $chips = '';
        foreach ($texte as $i => $t) $chips .= '<button type="button" class="vg-chip' . ($i === 0 ? ' on' : '') . '" data-sms-text="' . $h($t['text']) . '" title="' . $h($t['text']) . '">' . $h($t['titel']) . '</button>';
        $offen = in_array($bereich, ['neu', 'bearbeitung', 'offen'], true);
        // aufgeklappt, sobald eine Handynummer bekannt ist (Text und „erledigt“ sind vorbelegt; gesendet wird erst per Knopf)
        return $o . '<details class="how tf-sms"' . (($d['quelle'] ?? '') === 'homepage' || $nr !== '' ? ' open' : '') . '><summary>Antwort per SMS</summary><form method="post" action="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" class="tf-form">'
            . '<input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="vorgang-sms"><input type="hidden" name="id" value="' . $h((string)$v['id']) . '">'
            . ($chips !== '' ? '<div class="vg-chips tf-sms-texte" role="group" aria-label="Antworttexte">' . $chips . '</div>' : '')
            . '<label>Text<textarea name="text" rows="3" maxlength="' . Antworttexte::MAX_TEXT . '" required>' . $h($erster) . '</textarea></label>'
            . '<label>Handynummer<input name="an" value="' . $h($nr) . '" inputmode="tel" maxlength="20" required placeholder="+491701234567"></label>'
            . ($nr === '' ? '<small class="muted">Die Rückrufnummer ist keine Handynummer oder unbekannt; bitte die Nummer aus der Akte eintragen.</small>' : '')
            . '<small class="muted">SMS sind nicht verschlüsselt: keine Befunde oder Diagnosen. Höchstens ' . Antworttexte::MAX_TEXT . ' Zeichen. Texte ändern unter Einstellungen → Antworttexte.</small>'
            . ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true) : '')
            . '<button class="primary" type="submit" data-handy="an">' . ($offen ? 'SMS senden und erledigt' : 'SMS senden') . '</button></form></details>';
    }

    /** Einstellungen → Antworttexte: Vorlagen für SMS mit Platzhaltern je Art, dazu das Kürzel für Akteneinträge. */
    public static function antworttexte(array $daten, string $csrf, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $o = '<div class="tf">' . self::kopfzeile('/antworttexte') . self::meldungen($meldung, $fehler) . self::einstAuf('/antworttexte')
            . '<section class="card"><h2>Antworttexte für SMS</h2><p class="muted">An jedem Anliegen stehen die Texte seiner Art und die für „Alle Anliegen“ als Knöpfe. '
            . 'Platzhalter werden beim Einsetzen ausgefüllt; leere Werte fallen weg. SMS sind nicht verschlüsselt – Medikamente oder Fachrichtung nur einsetzen, wenn die Praxis das so will.</p>'
            . '<p class="tf-platzhalter">';
        foreach (Antworttexte::PLATZHALTER as $p => $was) $o .= '<button type="button" class="vg-chip" data-platzhalter="{{' . $p . '}}" title="' . $h($was) . '">{{' . $p . '}}</button> ';
        $o .= '</p><form method="post" class="tf-form tf-antworttexte"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="antworttexte-speichern">';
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
        $o .= '<h3>Akteneintrag in T2med</h3><label>Kürzel für Akteneinträge<input name="kuerzel" maxlength="8" value="' . $h($daten['kuerzel']) . '" pattern="[A-Za-z0-9]{1,8}" required></label>'
            . '<small class="muted">Mit diesem Kürzel steht der Eintrag in der T2med-Akte (z. B. TEL).</small>'
            . (!empty($daten['admin']) ? '<label>Patient aus T2med merken<select name="patient_merken">'
                . implode('', array_map(fn ($w, $l) => '<option value="' . $w . '"' . (($daten['patient_merken'] ?? 'platz') === $w ? ' selected' : '') . '>' . $h($l) . '</option>', array_keys(Akte::MERKEN), Akte::MERKEN))
                . '</select></label><small class="muted">Gilt für „Akteneintrag aus Telefon“ und „SMS an Patienten“. Je Arbeitsplatz: Öffnet dieselbe Person an einem anderen PC '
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
        $csrf = '<input type="hidden" name="kienzle-csrf" value="' . $h((string)$c['csrf']) . '">';
        $o = '<div class="tf">' . self::kopfzeile('/sms') . self::meldungen($meldung, $fehler);
        if ($p !== null) {
            // Patientenkarte der Basis oben über der Seite (rot mit Herz „T2med“, Klick öffnet die Akte); Mülltonne = diesen Patienten vergessen
            tf_modul();
            $geb = (string)$p['geburt'] !== '' ? date('d.m.Y', (int)strtotime((string)$p['geburt'])) : '';
            $o .= \KienzleModul::patientKarte(['name' => trim($p['vorname'] . ' ' . $p['nachname']), 't2med' => true, 'nummer' => (string)$p['nummer'], 'modul' => 'telefon',
                'csrf' => (string)$c['csrf'], 'klasse' => 'tf-sms-pk', 'info' => implode(' · ', array_filter([$geb !== '' ? 'geb. ' . $geb : '', (string)$p['nummer'] !== '' ? 'Nr. ' . $p['nummer'] : '']))],
                '<form method="post" action="' . $b . '/sms">' . $csrf . '<input type="hidden" name="aktion" value="sms-vergessen">' . \KienzleModul::patientWeg('Patient vergessen', '', 'submit') . '</form>');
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

    /** Zeitangabe für die Liste wie in allen Modulen (KienzleModul::wann): „heute 08:45“, „gestern 08:45“, „26.11. 08:45“, anderes Jahr „26.11.2025 08:45“. */
    private static function kurzzeit(string $wert, ?int $jetzt = null): string {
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

    private static function uhr(string|int $wert): string {
        try {
            $t = is_int($wert) ? (new \DateTimeImmutable('@' . $wert)) : new \DateTimeImmutable($wert);
            return $t->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y, H:i') . ' Uhr';
        } catch (\Exception) {
            return '';
        }
    }

    private static function anzeigename(array $v): string {
        $d = $v['daten'];
        $name = trim(self::wert($d['vorname'] ?? '') . ' ' . self::wert($d['nachname'] ?? ''));
        return $name !== '' ? $name : (Vorgaenge::systemfehler($v) ? 'Meldung der Telefonanlage' : 'Name nicht verstanden');
    }

    /** Farbe und Marke einer Zeile in der linken Spalte (Bauteil vg-zeile aus core.css). */
    private static function zeilenArt(array $v, string $ich): array {
        $st = $v['stand'];
        if (($v['ort'] ?? 'offen') !== 'offen') return ['grau', '', ($v['ort'] ?? '') === 'papierkorb' ? 'gelöscht' : 'erledigt'];
        if ($st['status'] === 'ruecksprache') return [$st['dringend'] ? 'rot' : 'blau', 'warn', 'bei ' . (string)($st['rs']['an_name'] ?? 'Arzt')];
        if ($st['dringend']) return ['rot', 'err', 'dringend'];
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
            . ($nur ? '' : '<p class="tf-neu-hinweis" hidden role="status"><strong>Neues Anliegen eingegangen.</strong> <a href="' . $b . '/?bereich=neu">Jetzt anzeigen</a></p>') . '<div class="tf-arbeit tf-drei">';
        // Linke Spalte
        $o .= '<aside class="vg-spalte tf-spalte"><div class="vg-kopf"><h2>Anliegen</h2><a class="ib" href="' . $b . '/?bereich=' . $h($bereich) . '" title="Aktualisieren" aria-label="Aktualisieren">'
            . self::symbol('dreh') . '</a></div><nav class="vg-reiter" aria-label="Bereiche">';
        foreach (Vorgaenge::BEREICHE as $k => $titel) {
            if ($nur && $k !== 'ruecksprache') continue;
            $n = (int)($anzahl[$k] ?? 0);
            // Papierkorb nur als Symbol, damit die Reiter in die Spalte passen.
            $o .= '<a class="vg-tab' . ($bereich === $k ? ' on' : '') . '" href="' . $b . '/?bereich=' . $k . '"' . ($bereich === $k ? ' aria-current="page"' : '')
                . ($k === 'papierkorb' ? ' title="Papierkorb" aria-label="Papierkorb">' . self::sym('loeschen') . '' : '>' . $h($titel))
                . ($n > 0 || in_array($k, ['neu', 'bearbeitung'], true) ? '<span class="n">' . $n . '</span>' : '') . '</a>';
        }
        $o .= '</nav><input type="search" id="tf-filter" placeholder="Name oder Nummer suchen" aria-label="Anliegen durchsuchen" value="' . $h((string)($c['suche'] ?? '')) . '">';
        $arten = [];
        foreach ($liste as $v) {
            $t = isset(Vorgaenge::TYPEN[$v['typ']]) ? Vorgaenge::typText($v) : '';
            if ($t !== '' && $v['typ'] !== 'kienzlefon_error') $arten[$t] = true;
        }
        if (count($arten) > 1) {
            $o .= '<div class="vg-chips" role="group" aria-label="Art"><button type="button" class="vg-chip on" data-art="">Alle</button>';
            foreach (array_keys($arten) as $t) $o .= '<button type="button" class="vg-chip" data-art="' . $h($t) . '">' . $h($t) . '</button>';
            $o .= '</div>';
        }
        $o .= '<div class="vg-liste" id="tf-liste">';
        if (!$liste) $o .= '<p class="vg-leer">' . (['neu' => 'Keine neuen Anliegen.', 'bearbeitung' => 'Niemand bearbeitet gerade ein Anliegen.', 'ruecksprache' => 'Keine Anliegen zur Rücksprache.',
            'erledigt' => 'Keine erledigten Anliegen.', 'papierkorb' => 'Der Papierkorb ist leer.'][$bereich] ?? 'Keine Anliegen.') . '</p>';
        foreach ($liste as $v) {
            [$farbe, $marke, $text] = self::zeilenArt($v, (string)($c['ich'] ?? ''));
            $typ = Vorgaenge::typText($v);
            $name = self::anzeigename($v);
            $nummer = self::wert($v['daten']['telefon'] ?? '') ?: self::wert($v['daten']['id'] ?? '');
            $suche = mb_strtolower($name . ' ' . $nummer . ' ' . preg_replace('/\D/', '', $nummer) . ' ' . $typ);
            $aktiv = $auswahl !== null && $auswahl['id'] === $v['id'];
            $o .= '<a class="vg-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . $b . '/?bereich=' . $h($bereich) . '&amp;id=' . $h((string)$v['id']) . '" data-art="' . $h($typ) . '" data-suche="' . $h($suche) . '"'
                . ($aktiv ? ' aria-current="true"' : '') . '><span class="vg-zeile-kopf"><span><strong>' . $h($name) . '</strong><small>' . $h($typ . ' · ' . self::kurzzeit((string)$v['zeit']))
                . '</small></span>' . ($text !== '' ? '<span class="tag ' . $marke . '">' . $h($text) . '</span>' : '') . '</span></a>';
        }
        $o .= '<p class="leerstand" id="tf-filter-leer" hidden>Nichts gefunden.</p></div>';
        if ($bereich === 'erledigt') $o .= '<p class="vg-leer">Erledigte Anliegen werden 7 Tage nach dem Erledigen gelöscht.</p>';
        if ($bereich === 'papierkorb') $o .= '<p class="vg-leer">Gelöschte Anliegen bleiben hier 7 Tage und lassen sich wiederherstellen.</p>';
        $o .= '</aside><div class="tf-detail">';
        $o .= $auswahl !== null ? self::anliegen($auswahl, $bereich, $c) : '<section class="card"><p class="muted">' . ($liste ? 'Links ein Anliegen wählen.' : 'Hier erscheint das gewählte Anliegen.') . '</p></section>';
        return $o . '</div>' . self::liveSpalte($c) . '</div></div>';
    }

    /**
     * Live-Spalte der Startseite (Entwurf B, Wahl des Nutzers 11.12.2026): Wählfeld, „Mein Telefon“, Warteschlange und Telefone stehen dauerhaft
     * rechts neben dem Anliegen; die eigene Seite „Anrufe“ braucht es dafür nicht mehr. Ohne das Recht „anrufe“ nur der Zustand der Anlage.
     */
    private static function liveSpalte(array $c): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $o = '<aside class="tf-seite" aria-label="Telefon jetzt"><section class="card tf-seite-wahl">';
        $mein = (string)($c['mein'] ?? '');
        if ($c['waehlen'] ?? false) {
            $o .= '<form method="post" action="' . $b . '/" class="tf-waehlfeld"><input type="hidden" name="kienzle-csrf" value="' . $h((string)$c['csrf']) . '"><input type="hidden" name="aktion" value="anrufen">'
                . '<input name="nummer" inputmode="tel" maxlength="30" required placeholder="Nummer wählen …" aria-label="Nummer"' . ($mein === '' ? ' disabled' : '') . '>'
                . '<button class="primary" type="submit" title="Wählen" aria-label="Wählen"' . ($mein === '' ? ' disabled' : '') . '>' . self::symbol('/anrufe') . '</button></form>';
        }
        if (($c['waehlen'] ?? false) || ($c['anrufe'] ?? false) || ($c['darf_schlange'] ?? false)) {
            $o .= '<details class="tf-mein-wahl"' . ($mein === '' && ($c['waehlen'] ?? false) ? ' open' : '') . '><summary>' . ($mein !== '' ? 'Mein Telefon: ' . $h((string)($c['mein_name'] ?? $mein)) . ' · <u>ändern</u>' : 'Mein Telefon auswählen') . '</summary>'
                . self::meinTelefon((array)($c['cfg'] ?? []), (string)$c['csrf'], $mein, $c['platz'] ?? null, (string)($c['platz_telefon'] ?? ''), '/')
                . (($c['waehlen'] ?? false) ? '<small class="muted">Beim Wählen klingelt zuerst dieses Telefon; nach dem Abheben wird die Nummer gewählt.</small>' : '') . '</details>';
        }
        $o .= self::schlangeKnopf((string)$c['csrf'], $mein, (string)($c['schlange'] ?? ''), '/');
        $o .= '<p class="tf-seite-stand" id="tf-leiste-stand" data-quelle="' . $b . '/leiste">' . self::leisteStand((array)($c['status'] ?? [])) . '</p></section>';
        if ($c['anrufe'] ?? false) {
            $o .= '<div id="tf-anrufe-live" data-quelle="' . $b . '/anrufe/stand?ziel=start">' . self::anrufeStand((array)($c['stand'] ?? []), (string)$c['csrf'], (bool)($c['waehlen'] ?? false), '/') . '</div>';
        }
        if (self::$statistik) {
            $hs = Statistik::heute();
            $o .= '<p class="muted tf-seite-heute">Heute ' . (int)$hs['anrufe'] . ' ' . ((int)$hs['anrufe'] === 1 ? 'Anruf' : 'Anrufe') . ($hs['warten'] !== null ? ' · Ø Warten ' . Statistik::dauer($hs['warten']) : '')
                . ' · <a href="' . $b . '/statistik">Statistik</a></p>';
        }
        return $o . '</aside>';
    }

    /** Mittlere Spalte der Startseite: ein Anliegen mit allen Knöpfen. */
    private static function anliegen(array $v, string $bereich, array $c): string {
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
            . '><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $h((string)$v['id']) . '">'
            . implode('', array_map(fn($n, $w) => '<input type="hidden" name="' . $n . '" value="' . $h((string)$w) . '">', array_keys($extra), $extra)) . $inhalt . '</form>';
        $textKnopf = static fn(string $aktion, string $symbol, string $text, string $art, array $extra = []) => $formular($aktion,
            '<button class="' . $art . ' mit-icon" type="submit">' . self::symbol($symbol) . $h($text) . '</button>', '', $extra);
        $rund = static fn(string $aktion, string $symbol, string $titel, string $klasse = '', array $extra = []) => $formular($aktion,
            '<button class="ib' . ($klasse !== '' ? ' ' . $klasse : '') . '" type="submit" title="' . $h($titel) . '" aria-label="' . $h($titel) . '">' . self::symbol($symbol) . '</button>', 'inline', $extra);
        $typ = Vorgaenge::typText($v);
        $anrufer = self::wert($d['id'] ?? '');
        $kopf = '<div><div class="tf-marken">' . ($st['dringend'] ? self::tag('err', 'dringend') . ' ' : '')
            . '<span class="tag ' . ($v['typ'] === 'kienzlefon_error' || isset($v['fehler']) ? 'err' : 'ok') . '">' . $h($typ) . '</span></div><h2 class="tf-name">' . $h(self::anzeigename($v)) . '</h2>'
            . '<div class="muted">' . $h(self::uhr((string)$v['zeit'])) . ($anrufer !== '' && $anrufer !== 'unbekannt' ? ' · Anruf von ' . $h($anrufer) : '') . '</div></div>';
        // Knöpfe: Hauptaktion mit Text, Rest rund (docs/MODUL-GESTALTUNG.md, Knöpfe A)
        $k = '';
        $rueckruf = Anrufe::nummerNormal(self::wert($d['telefon'] ?? '')) ?? Anrufe::nummerNormal($anrufer);
        if (($c['waehlen'] ?? false) && $rueckruf !== null && !$nur) $k .= $textKnopf('anrufen', '/anrufe', 'Zurückrufen', 'primary', ['nummer' => $rueckruf]);
        if ($offen && !$nur) {
            $k .= $textKnopf('vorgang-erledigt', 'haken', 'Erledigt', 'secondary');
            $eigen = $st['status'] === 'bearbeitung' && $st['bearbeiter'] === $ich;
            if (!$eigen) $k .= $rund('vorgang-uebernehmen', 'person', $st['status'] === 'ruecksprache' ? 'Rücksprache zurückholen und selbst bearbeiten' : 'Übernehmen');
            $k .= $rund('vorgang-dringend', 'flagge', $st['dringend'] ? 'Nicht mehr dringend' : 'Als dringend markieren', $st['dringend'] ? 'haupt' : '', ['an' => $st['dringend'] ? '0' : '1']);
        } elseif (!$nur) {
            $k .= $textKnopf('vorgang-offen', 'oeffnen', ($v['ort'] ?? '') === 'papierkorb' ? 'Wiederherstellen' : 'Wieder öffnen', 'secondary');
        }
        if (!$nur) $k .= $formular('vorgang-loeschen', ($v['ort'] ?? '') === 'papierkorb' ? self::loeschKnopf('Endgültig löschen', 'Endgültig löschen?') : self::loeschKnopf('In den Papierkorb', 'In den Papierkorb?'), 'inline');
        // Patient oben über dem Anliegen (wie die Patientenkarte der anderen Module)
        $o = array_key_exists('patienten', $c) && $c['patienten'] !== null && !Vorgaenge::systemfehler($v) ? self::patientKasten($v, (array)$c['patienten'], (bool)($c['verzeichnis'] ?? false)) : '';
        $o .= '<section class="card tf-vorgang' . ($st['dringend'] ? ' tf-dringend' : '') . '"><header>' . $kopf . '<div class="tf-knoepfe">' . $k . '</div></header>';
        // Stand: in Bearbeitung, zur Rücksprache, Antwort zurück
        if ($offen && $st['status'] === 'bearbeitung') {
            $o .= '<div class="tf-bearbeiter">In Bearbeitung von <strong>' . $h($st['name']) . '</strong> seit ' . $h(self::uhr($st['seit']))
                . ($nur ? '' : ' ' . $formular('vorgang-freigeben', '<button type="submit" class="link">zurück zu „Neu“</button>', 'tf-inline')) . '</div>';
            if ($st['antwort'] !== null) $o .= '<p class="tf-rs-box">' . self::symbol('zurueck') . '<span>Von <strong>' . $h((string)($st['antwort']['von_name'] ?? '')) . '</strong> zurück zur Bearbeitung, '
                . $h(self::uhr((int)($st['antwort']['zeit'] ?? 0))) . '. Die Antwort steht unten bei den Kommentaren.</span></p>';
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
            $o .= '</div>';
        }
        // Die nächsten Schritte als Reiter unter dem Anliegen (Reiter aus Entwurf A): In die Akte, SMS, Rücksprache, Kommentare.
        $reiter = [];
        if ($offen && !$nur && $st['status'] !== 'ruecksprache' && !Vorgaenge::systemfehler($v)) {
            $aerzte = (array)($c['aerzte'] ?? []);
            $alt = $o;
            $o = '<details class="how tf-rs"><summary>Rücksprache mit Arzt</summary>';
            if (!$aerzte) {
                $o .= '<p class="muted">Niemand kann Rücksprachen bekommen. Ein Admin gibt Ärztinnen und Ärzten das Recht „Telefon: Anliegen zur Rücksprache bekommen“ unter Praxis → Benutzer und Gruppen.</p>';
            } else {
                $opt = '<option value="">– bitte wählen –</option>';
                foreach ($aerzte as $p) $opt .= '<option value="' . $h($p['login']) . '"' . (count($aerzte) === 1 ? ' selected' : '') . '>' . $h($p['name']) . '</option>';
                $o .= $formular('vorgang-ruecksprache', '<label>An<select name="an" required>' . $opt . '</select></label>'
                    . '<label>Frage<textarea name="frage" rows="2" maxlength="2000" required placeholder="z. B. „Darf das Rezept ohne Termin raus?“"></textarea></label>'
                    . '<button class="primary mit-icon" type="submit">' . self::symbol('arzt') . 'Zur Rücksprache schicken</button>'
                    . '<small class="muted">Das Anliegen steht danach unter „Rücksprache“, bis es zurückkommt.</small>', 'tf-form tf-breit');
            }
            $reiter['rs'] = ['Rücksprache', $o . '</details>'];
            $o = $alt;
        }
        if (isset($v['fehler'])) {
            $o .= '<p class="error">' . $h($v['fehler']) . '</p>';
        } else {
            $o .= self::inhaltB($v, $nur, $formular);
            if (!Vorgaenge::systemfehler($v) && !$nur) {
                // Stand der letzten SMS bleibt über den Reitern sichtbar; das Formular steht im Reiter.
                $sms = self::smsTeil($v, $bereich, $csrf, (array)($c['sms'] ?? []));
                $ab = strpos($sms, '<details class="how tf-sms"');
                $o .= $ab === false ? $sms : substr($sms, 0, $ab);
                if ($ab !== false) $reiter['sms'] = ['Antwort per SMS', substr($sms, $ab)];
            }
        }
        if (($c['akte'] ?? null) !== null && !$nur && !Vorgaenge::systemfehler($v) && !isset($v['fehler'])) $reiter = ['akte' => ['In die Akte', self::akteTeil($v, (array)$c['akte'], $formular, (bool)($c['akte_neu'] ?? false), $offen, (string)($c['ich_name'] ?? ''))]] + $reiter;
        // Kommentare (verschlüsselt gespeichert); Frage und Antwort der Rücksprache sind gekennzeichnet.
        // KI-Zusammenfassung und KI-Text stehen oben beim Anliegen, nicht noch einmal hier.
        $kom = array_values(array_filter($v['kommentare'] ?? [], fn($x) => !in_array($x['art'] ?? '', ['ki', 'kitext'], true)));
        $zeilen = '';
        foreach ($kom as $x) {
            $art = ['frage' => 'Rücksprache: ', 'antwort' => 'Antwort: ', 'ki' => 'KI-Zusammenfassung: ', 'kitext' => 'KI-Text: '][$x['art'] ?? ''] ?? '';
            $zeilen .= '<li' . ($art !== '' ? ' class="tf-k-' . $h((string)$x['art']) . '"' : '') . '><span class="muted">' . $h(in_array($x['art'] ?? '', ['ki', 'kitext'], true) ? 'KI' : (string)($x['name'] ?? '')) . ', ' . $h(self::uhr((int)($x['zeit'] ?? 0))) . ':</span> '
                . ($art !== '' ? '<strong>' . $h($art) . '</strong>' : '') . nl2br($h((string)($x['text'] ?? ''))) . '</li>';
        }
        $reiter['kom'] = ['Kommentare' . ($kom ? '<span class="n">' . count($kom) . '</span>' : ''), '<details class="how tf-kommentare"' . ($kom ? ' open' : '') . '><summary>Kommentare' . ($kom ? ' (' . count($kom) . ')' : '') . '</summary>' . ($zeilen !== '' ? '<ul>' . $zeilen . '</ul>' : '')
            . $formular('vorgang-kommentar', '<textarea name="text" rows="2" maxlength="2000" required placeholder="z. B. „Rezept liegt am Empfang“"></textarea><button class="small secondary" type="submit">Kommentar speichern</button>', 'tf-form tf-breit')
            . '</details>'];
        // Vorwahl: kam eine Antwort aus der Rücksprache zurück, die Kommentare; sonst der erste Reiter.
        $vor = $st['antwort'] !== null ? 'kom' : (string)array_key_first($reiter);
        $nav = '';
        $felder = '';
        foreach ($reiter as $id => [$titel, $html]) {
            $nav .= '<button type="button" class="tf-tabknopf" role="tab" data-tab="' . $id . '" aria-selected="' . ($id === $vor ? 'true' : 'false') . '">' . $titel . '</button>';
            $felder .= '<div class="tf-tabfeld" data-tab-feld="' . $id . '">' . $html . '</div>';
        }
        // Ohne Skript bleiben die Teile untereinander als Ausklappzeilen (die Reiterleiste zeigt erst app.js).
        return $o . '<div class="tf-tabs" data-tf-tabs data-vor="' . $vor . '"><div class="tf-tabnav" role="tablist" aria-label="Nächste Schritte" hidden>' . $nav . '</div>' . $felder . '</div></section>';
    }

    /**
     * Inhalt des Anliegens, Entwurf B (Wahl des Nutzers 10.12.2026): links je Angabe eine Kachel mit Text und – bei einer Aufnahme – Abspielknopf
     * und Lautstärkekurve (Klick auf die Kurve springt an die Stelle), rechts die KI-Zusammenfassung; dringend = roter Kasten.
     */
    private static function inhaltB(array $v, bool $nur, \Closure $formular): string {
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
        foreach (Vorgaenge::FELDER as $f => $label) {
            if (isset($belegt[$f]) || in_array($f, ['vorname', 'nachname'], true)) continue;   // der Name steht im Kopf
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
        $links = $kacheln !== '' ? '<div class="tf-kacheln">' . $kacheln . '</div>' : '';
        if ($felder !== '') $links .= '<dl class="tf-dl">' . $felder . '</dl>';
        if ($links === '') $links = '<p class="muted leerstand">Nichts verstanden. Bitte zurückrufen.</p>';
        // KI: Knöpfe nur, solange es kein Ergebnis gibt bzw. zum erneuten Umwandeln
        $kiAn = !$nur && $v['typ'] !== 'kienzlefon_error' && Ki::an();
        $ki = Akte::kiKommentar($v, 'ki');
        if ($kiAn && Ki::aufnahmen($v) && trim((string)Ki::laden()['modell_ton']) !== '' && Akte::kiKommentar($v, 'kitext') === null) {
            $links .= $formular('vorgang-ki-text', '<button class="small secondary" type="submit" data-wartet="KI wandelt um …">' . self::sym('dokument') . ' Mit KI in Text umwandeln</button>', 'tf-form tf-ki');
        }
        $rechts = '';
        if ($ki !== null || $kiAn || $st['dringend']) {
            $rechts = '<aside class="tf-ki-box' . ($st['dringend'] ? ' tf-ki-dringend' : '') . '">'
                . ($st['dringend'] ? '<div class="tf-ki-marke">' . self::sym('flagge') . ' Dringend</div>' : '');
            if ($ki !== null) {
                $rechts .= '<div class="tf-ki-marke">' . self::sym('stern') . ' KI-Zusammenfassung</div><p class="tf-ki-text">' . nl2br($h((string)$ki['text'])) . '</p>';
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
    private static function kachel(string $label, string $text, ?array $welle, string $url, string $kennung): string {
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
    private static function akteTeil(array $v, array $akte, \Closure $formular, bool $neu, bool $offen = false, string $ichName = ''): string {
        $h = 'tf_h';
        $st = $v['stand'];
        // Auswahl der Bausteine (Wunsch des Nutzers 10.12.2026): KI-Zusammenfassung, Transkription, „Erledigt von wem und wann“; Vorschau zum Ändern.
        // Bei offenen Anliegen steht „Erledigt“ schon als Vorschau mit dem eigenen Namen bereit (ein Klick für Eintrag und Erledigt).
        $bs = Akte::bausteine($v, $offen ? $ichName : null);
        $namen = ['ki' => 'KI-Zusammenfassung', 'text' => 'Transkription', 'erledigt' => 'Erledigt, von wem und wann'];
        $vorgabe = [isset($bs['ki']) ? 'ki' : 'text', 'erledigt'];
        $wahl = '';
        foreach ($namen as $n => $titel) {
            $da = isset($bs[$n]);
            $wahl .= '<label class="tf-ae-wahl' . ($da ? '' : ' muted') . '"><input type="checkbox" data-akte-teil="' . $n . '" data-text="' . $h($bs[$n] ?? '') . '"'
                . ($da && in_array($n, $vorgabe, true) ? ' checked' : '') . ($da ? '' : ' disabled') . '> ' . $h($titel)
                . ($da ? '' : ' <small>(' . ($n === 'erledigt' ? 'erst nach „Erledigt“' : ($n === 'ki' ? 'noch keine' : 'leer')) . ')</small>') . '</label>';
        }
        $o = '<section class="tf-ae" data-ae data-kopf="' . $h($bs['kopf']) . '"><div class="tf-ae-kopf"><strong>' . self::sym('dokument') . ' Akteneintrag</strong>' . $wahl
            . (is_array($st['akte'] ?? null) ? ' ' . self::tag('ok', 'geschrieben von ' . (string)($st['akte']['name'] ?? '') . ', ' . self::uhr((int)($st['akte']['zeit'] ?? 0))) : '') . '</div>';
        $text = '<textarea name="text" rows="4" maxlength="2000" required data-akte-text aria-label="Text für die Akte">' . $h(Akte::zusammensetzen($bs, $vorgabe)) . '</textarea>';
        // Ein Knopf für beides: bei offenen Anliegen danach gleich erledigt (Haken vorbelegt, abwählbar)
        $knopf = ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true) : '')
            . '<button class="primary mit-icon" type="submit">' . self::sym('dokument') . ($offen ? 'In die Akte schreiben und erledigt' : 'In die Akte schreiben') . '</button>';
        $p = $akte['patient'] ?? null;
        $ohne = $akte['ohne'] ?? null;
        tf_modul();
        if (!is_array($p) && is_array($ohne)) {
            // ohne Aufruf aus der Akte (Einstellung): eindeutiger Patient aus dem Telefonbuch; T2med prüft Name, Geburtsdatum und Patientennummer noch einmal
            $geb = $ohne['geburt'] !== '' ? 'geb. ' . date('d.m.Y', (int)strtotime($ohne['geburt'])) : '';
            $o .= \KienzleModul::patientKarte(['name' => trim($ohne['vorname'] . ' ' . $ohne['nachname']), 't2med' => true, 'nummer' => ltrim((string)$ohne['nummer'], '0'), 'modul' => 'telefon',
                'csrf' => self::$csrf, 'info' => implode(' · ', array_filter([$geb, 'Nr. ' . ltrim((string)$ohne['nummer'], '0'), 'aus dem Telefonbuch, passt zu diesem Anliegen']))]);
            return $o . $formular('vorgang-akte', $text . $knopf, 'tf-form tf-breit', ['ohne' => (string)$ohne['nummer']]) . '</section>';
        }
        if (!is_array($p)) {
            return $o . '<textarea rows="4" readonly data-akte-text aria-label="Text für die Akte">' . $h(Akte::zusammensetzen($bs, $vorgabe)) . '</textarea>'
                . '<p class="muted">Zum Schreiben: oben bei „Patient in T2med“ auf <b>Akte</b> klicken (oder die Akte in T2med öffnen), dann in T2med in der Funktionsleiste '
                . '<b>„Akteneintrag aus Telefon“</b> klicken. Den Knopf richtet ein Admin unter Einrichtung → T2med ein.</p></section>';
        }
        $wer = trim($p['vorname'] . ' ' . $p['nachname']) . ($p['geburt'] !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '');
        // Patientenkarte der Basis: der in T2med geöffnete Patient (rot mit Herz, Klick öffnet die Akte), Mülltonne = vergessen
        $passt = Akte::passt($v, $p);
        $o .= \KienzleModul::patientKarte(['name' => trim($p['vorname'] . ' ' . $p['nachname']), 't2med' => true, 'nummer' => (string)($p['nummer'] ?? ''), 'modul' => 'telefon',
            'csrf' => self::$csrf, 'info' => implode(' · ', array_filter([$p['geburt'] !== '' ? 'geb. ' . date('d.m.Y', (int)strtotime($p['geburt'])) : '',
            $passt ? 'passt zu diesem Anliegen' : 'passt nicht zu diesem Anliegen']))],
            $formular('akte-vergessen', \KienzleModul::patientWeg('Patient aus T2med vergessen', '', 'submit'), 'tf-inline'));
        if (!$passt) {
            return $o . '<p class="tf-akte-warnung">' . self::tag('warn', 'anderer Patient') . ' In T2med ist <b>' . $h($wer) . '</b> geöffnet – das passt nicht zu diesem Anliegen. '
                . 'Bitte die richtige Akte öffnen und in T2med erneut „Akteneintrag aus Telefon“ klicken.</p></section>';
        }
        return $o . $formular('vorgang-akte', $text . $knopf, 'tf-form tf-breit') . '</section>';
    }

    /**
     * Patient in T2med (wie die Middleware Kienzlefon-T2med): Treffer aus dem lokalen Telefonverzeichnis über Rückruf- und Anrufernummer
     * (gemeinsame Nummern: alle) und über Name/Geburtsdatum; „Akte“ öffnet über den Praxisherz-Agent die Akte in T2med.
     */
    private static function patientKasten(array $v, array $treffer, bool $verzeichnis): string {
        $h = 'tf_h';
        tf_modul();
        $o = '<section class="tf-patient"><h3>' . \KienzleModul::t2medMarke('Patient aus dem Telefonbuch (T2med)') . ' Patient in T2med</h3>';
        if (!$verzeichnis) return $o . '<p class="muted">Das Telefonbuch ist noch leer (Telefon → Telefonbuch → Liste aus T2med einlesen).</p></section>';
        $name = trim(self::wert($v['daten']['vorname'] ?? '') . ' ' . self::wert($v['daten']['nachname'] ?? ''));
        $sicher = array_values(array_filter($treffer, fn($p) => $p['sicher']));
        if (!$treffer) {
            $o .= '<p class="muted">Kein passender Patient gefunden.</p>';
        } elseif (count($sicher) === 1 && $sicher[0] === $treffer[0]) {
            $treffer = array_slice($treffer, 0, 1);   // eindeutig: eine Zeile, „passt: …“ steht am Patienten
        } else {
            $o .= '<p class="muted">Mehrere kommen in Frage – bitte den richtigen wählen.</p>';
        }
        if ($treffer) {
            $o .= '<ul class="tf-kandidaten">';
            foreach ($treffer as $p) {
                $geb = $p['geburt'] !== '' ? date('d.m.Y', (int)strtotime($p['geburt'])) : '';
                $o .= '<li><span><strong>' . $h(Verzeichnis::name($p)) . '</strong> <span class="muted">' . $h(trim(($geb !== '' ? '* ' . $geb : '') . ($p['nummer'] !== '' ? ' · Nr. ' . $p['nummer'] : ''), ' ·'))
                    . '</span><small class="muted">passt: ' . $h(self::gruende($p['gruende'])) . '</small></span>'
                    . ($p['nummer'] !== '' ? '<button type="button" class="small secondary tf-akte" data-akte="' . $h($p['nummer']) . '">Akte in T2med öffnen</button>' : '') . '</li>';
            }
            $o .= '</ul>';
        }
        if ($name !== '') $o .= '<button type="button" class="link tf-suchen" data-suche="' . $h($name) . '">Im Telefonverzeichnis suchen</button>';
        return $o . '</section>';
    }

    private static function gruende(array $g): string {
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
        $o .= '<p class="muted">Ein Klick auf ein Telefon meldet es sofort an oder ab. Das gilt bis zum nächsten Neustart der Telefonanlage; danach klingeln wieder die Standard-Telefone.</p>';
        if (!($d['bestaetigt'] ?? false)) $o .= '<p>' . self::tag('warn', 'Steuerung startet …') . ' <span class="muted">Die Anlage hat die Rufgruppen noch nicht bestätigt. Bitte in einer Minute neu laden.</span></p>';
        $o .= '<div class="tf-gruppen">';
        foreach (['normal' => ['Normal', 'Taste 1: Patienten und alle anderen Anrufer'], 'specialist' => ['ROT', 'Taste 9: Krankenhäuser, Notärzte, Rettungsdienst, Kollegen']] as $g => [$titel, $hilfe]) {
            $an = count(array_filter($d['telefone'], fn($t) => $t[$g]['jetzt']));
            $o .= '<section class="card tf-gruppe' . ($g === 'specialist' ? ' tf-rot' : '') . '"><h2>' . $h($titel) . ' ' . self::tag($an ? 'ok' : 'err', $an === 1 ? '1 klingelt' : "$an klingeln")
                . '</h2><p class="muted">' . $h($hilfe) . '</p><div class="tf-chips">';
            foreach ($d['telefone'] as $t) {
                $x = $t[$g];
                $name = $t['nummer'] . ' ' . $t['name'];
                if (!$x['zugelassen']) {
                    $o .= '<span class="tf-chip aus" title="Nicht zugelassen – ein Admin kann das Telefon unten bei den Standards aufnehmen.">' . $h($name) . '</span>';
                    continue;
                }
                $o .= '<form method="post" action="' . $b . '/rufgruppen"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="rufgruppe-schalten">'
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
            . '<form method="post" action="' . $b . '/rufgruppen" class="tf-inline"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="rufgruppen-folgen">'
            . '<label class="check"><input type="checkbox" name="normal" value="1"' . (!empty($f['normal']) ? ' checked' : '') . '> Normal</label>'
            . '<label class="check"><input type="checkbox" name="specialist" value="1"' . (!empty($f['specialist']) ? ' checked' : '') . '> ROT</label>'
            . '<button class="small secondary" type="submit">Speichern</button></form>'
            . '<p class="muted">' . ($mein !== '' ? 'Ihr Telefon jetzt: ' . $h($mein) . '.' : 'Sie haben gerade kein Telefon: Wählen Sie unter „Mein Konto“ den Arbeitsplatz und auf der Startseite des Telefons das Telefon dazu.') . '</p></section>';
        if ($admin) {
            $zeilen = '';
            foreach ($d['telefone'] as $t) {
                $n = $h($t['nummer']);
                $zeilen .= '<tr><td><strong>' . $n . '</strong> ' . $h($t['name']) . '</td>'
                    . '<td><input type="checkbox" name="tel[' . $n . '][normal]" value="1"' . ($t['normal']['standard'] ? ' checked' : '') . ' aria-label="Normal Standard ' . $n . '"></td>'
                    . '<td><input type="number" name="tel[' . $n . '][stufe]" min="0" max="1000" value="' . (int)$t['normal']['stufe'] . '" class="tf-taste" aria-label="Rufstufe ' . $n . '"></td>'
                    . '<td><input type="checkbox" name="tel[' . $n . '][specialist]" value="1"' . ($t['specialist']['standard'] ? ' checked' : '') . ' aria-label="ROT Standard ' . $n . '"></td></tr>';
            }
            $o .= self::fold('standards', 'Standards nach Neustart und Rufstufen', self::tag('ok', 'gespeichert'),
                '<p class="muted">Angehakte Telefone klingeln nach jedem Neustart der Anlage. Rufstufe: 0 klingelt zuerst, höhere Stufen kommen dazu, wenn niemand abnimmt (alle 20 Sekunden die nächste). '
                . 'Jede Gruppe braucht mindestens ein Telefon.</p><form method="post" action="' . $b . '/rufgruppen" class="tf-form tf-breit"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf)
                . '"><input type="hidden" name="aktion" value="rufgruppen-speichern"><input type="hidden" name="stand" value="' . $h((string)$d['stand']) . '">'
                . '<table class="tf-tabelle"><tr><th>Telefon</th><th>Normal</th><th>Rufstufe</th><th>ROT</th></tr>' . $zeilen . '</table><button class="primary" type="submit">Standards speichern</button></form>');
        }
        return $o . self::einstZu() . '</div>';
    }

    /** Seite „Anrufe“ (Entwurf B): oben Wählen und „Mein Telefon“, darunter die Live-Übersicht (alle 3 Sekunden neu). */
    /** Auswahl „Mein Telefon“ bzw. „Telefon am Arbeitsplatz“ (Hot Desking); $ziel = Seite, an die das Formular geht. */
    private static function meinTelefon(array $cfg, string $csrf, string $mein, ?array $platz, string $platzTelefon, string $ziel): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $verborgen = '<input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '">';
        $o = '';
        $opt = '<option value="">– bitte wählen –</option>';
        foreach ($cfg['nebenstellen'] ?? [] as $n) $opt .= '<option value="' . $h((string)$n['nummer']) . '"' . ((string)$n['nummer'] === $mein ? ' selected' : '') . '>' . $h($n['nummer'] . ' ' . $n['name']) . '</option>';
        // Hot Desking: Mit gewähltem Arbeitsplatz (Mein Konto) gehört das Telefon zum Platz und gilt für alle, die dort arbeiten.
        if ($platz !== null) {
            $optP = '<option value="">– keines (jeder wählt selbst) –</option>';
            foreach ($cfg['nebenstellen'] ?? [] as $n) $optP .= '<option value="' . $h((string)$n['nummer']) . '"' . ((string)$n['nummer'] === $platzTelefon ? ' selected' : '') . '>' . $h($n['nummer'] . ' ' . $n['name']) . '</option>';
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-mein">' . $verborgen . '<input type="hidden" name="aktion" value="mein-telefon"><input type="hidden" name="platz" value="1">'
                . '<label>Telefon am Arbeitsplatz „' . $h($platz['name']) . '“ <select name="nummer">' . $optP . '</select></label><button class="small secondary" type="submit">Speichern</button>'
                . \KienzleModul::hilfe('Das Telefon gehört zum Arbeitsplatz: Wer sich an diesem PC anmeldet, wählt von selbst mit diesem Telefon – ohne etwas umzustellen. Den Arbeitsplatz wählt jede Person einmal unter „Mein Konto“.') . '</form>';
        }
        if ($platz === null || $platzTelefon === '') {
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-mein">' . $verborgen . '<input type="hidden" name="aktion" value="mein-telefon"><label>' . ($platz === null ? 'Mein Telefon' : 'Sonst mein Telefon') . ' <select name="nummer">' . $opt
                . '</select></label><button class="small secondary" type="submit">Speichern</button></form>';
        }
        return $o;
    }

    /** Warteschlange an/ab für das eigene Telefon (Recht „warteschlange“; $schlange = an|ab, leer = nicht anbieten). */
    private static function schlangeKnopf(string $csrf, string $mein, string $schlange, string $ziel): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $verborgen = '<input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '">';
        $o = '';
        if ($mein !== '' && $schlange !== '') {
            $an = $schlange === 'an';
            $o .= '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline tf-ws">' . $verborgen . '<input type="hidden" name="aktion" value="warteschlange"><input type="hidden" name="an" value="' . ($an ? '0' : '1') . '">'
                . '<span class="tag ' . ($an ? 'ok' : 'warn') . '">Warteschlange: ' . ($an ? 'angemeldet' : 'abgemeldet') . '</span> <button class="small secondary" type="submit">' . ($an ? 'Abmelden' : 'Anmelden') . '</button>'
                . \KienzleModul::hilfe('Gilt für Telefon ' . $mein . '. Abgemeldet klingelt es bei Anrufen von außen nicht mehr; interne Anrufe und das Wählen gehen weiter. Dasselbe schaltet die Taste „Warteschlange an/ab“ am Telefon – ihre Lampe leuchtet, solange das Telefon abgemeldet ist.') . '</form>';
        }
        return $o;
    }

    public static function anrufe(array $stand, array $cfg, string $csrf, bool $waehlen, string $mein, ?string $meldung, ?string $fehler, ?array $platz = null, string $platzTelefon = '', string $schlange = ''): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $verborgen = '<input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '">';
        $o = '<div class="tf">' . self::kopfzeile('/anrufe') . self::meldungen($meldung, $fehler) . '<div class="tf-waehlen">';
        if ($waehlen) {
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
        $rufen = static fn(string $nr, string $text) => $waehlen && $nr !== '' ? '<form method="post" action="' . $b . $h($ziel) . '" class="tf-inline"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf)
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

    /** Seite „Statistik“: Kennzahlen, Verlauf der letzten 14 Tage, Anliegen und Wochenmuster (Uhrzeit × Wochentag). */
    public static function statistik(array $a, string $zeitraum): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $o = '<div class="tf">' . self::kopfzeile('/statistik');
        $o .= '<nav class="unter-reiter" aria-label="Zeitraum">';
        foreach (['woche' => 'Letzte 7 Tage', 'monat' => 'Letzte 30 Tage', 'quartal' => 'Letzte 3 Monate'] as $z => $t) {
            $o .= '<a href="' . $b . '/statistik?zeitraum=' . $z . '"' . ($z === $zeitraum ? ' aria-current="page"' : '') . '>' . $t . '</a>';
        }
        $o .= '</nav>';
        if (!$a['daten']) {
            return $o . '<section class="card"><p class="muted leerstand">Noch keine Anrufe erfasst. Die Statistik beginnt mit dem ersten Anruf nach dem Einrichten '
                . '(Dienst „Anrufstatistik“). Gespeichert werden nur Zeitpunkte, gewählte Anliegen und Wartezeiten – keine Nummern oder Namen.</p></section></div>';
        }
        $o .= '<div class="tf-kpi"><div class="card"><span class="muted">Heute</span><strong>' . (int)$a['heute'] . '</strong></div>'
            . '<div class="card"><span class="muted">Im Zeitraum</span><strong>' . (int)$a['zeitraum'] . '</strong></div>'
            . '<div class="card"><span class="muted">Angenommen</span><strong>' . ($a['angenommen'] === null ? '–' : (int)$a['angenommen'] . ' %') . '</strong>'
            . ($a['aufgelegt'] ? '<span class="muted klein">' . (int)$a['aufgelegt'] . ' vorher aufgelegt</span>' : '') . '</div>'
            . '<div class="card"><span class="muted">Ø Wartezeit</span><strong>' . Statistik::dauer($a['warten']) . '</strong></div></div>';
        $max = max(1, ...array_values($a['verlauf']));
        $o .= '<div class="tf-statgrid"><section class="card"><h2>Anrufe je Tag</h2><div class="tf-balken" role="img" aria-label="Anrufe je Tag, letzte 14 Tage">';
        foreach ($a['verlauf'] as $tag => $n) {
            $d = new \DateTimeImmutable($tag);
            $we = (int)$d->format('N') >= 6;
            $o .= '<div class="tf-bt' . ($we ? ' we' : '') . '" title="' . $h($d->format('d.m.') . ': ' . $n) . '"><span class="tf-bz">' . ($n ?: '') . '</span><span class="tf-b h' . (int)(5 * round(20 * $n / $max)) . '"></span><span class="tf-bl">' . ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)$d->format('N')] . '</span></div>';
        }
        $o .= '</div></section><section class="card"><h2>Anliegen</h2>';
        if (!$a['routen']) $o .= '<p class="muted leerstand">Keine Angaben (nur mit eingeschaltetem Sprachmenü).</p>';
        else {
            $rmax = max($a['routen']);
            $o .= '<table class="tf-anliegen">';
            foreach ($a['routen'] as $r => $n) $o .= '<tr><td>' . $h($r) . '</td><td><span class="tf-rb w' . (int)(5 * round(20 * $n / $rmax)) . '"></span></td><td>' . (int)$n . '</td></tr>';
            $o .= '</table>';
        }
        $o .= '</section></div><section class="card"><h2>Wann rufen die meisten an?</h2><p class="muted">Anrufe je Wochentag und Stunde im Zeitraum (dunkler = mehr).</p>';
        $mmax = 1;
        foreach ($a['muster'] as $st) $mmax = max($mmax, ...array_values($st));
        $o .= '<table class="tf-muster"><tr><th></th>';
        for ($std = 7; $std <= 18; $std++) $o .= '<th>' . $std . '</th>';
        $o .= '</tr>';
        foreach ([1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa'] as $wt => $name) {
            $o .= '<tr><th>' . $name . '</th>';
            for ($std = 7; $std <= 18; $std++) {
                $n = (int)($a['muster'][$wt][$std] ?? 0);
                $stufe = $n === 0 ? 0 : (int)min(4, ceil(4 * $n / $mmax));
                $o .= '<td class="s' . $stufe . '" title="' . $name . ' ' . $std . ' Uhr: ' . $n . '"></td>';
            }
            $o .= '</tr>';
        }
        return $o . '</table></section><p class="muted klein">Gespeichert werden nur Zeitpunkte, gewählte Anliegen und Wartezeiten, keine Nummern oder Namen; nach zwei Jahren gelöscht.</p></div>';
    }

    /**
     * Seite „Telefonbuch“ (Entwurf B, 03.12.2026): links Reiter „Feste Nummern“ | „Patienten“ mit Suche und Liste, rechts der gewählte
     * Eintrag zum Bearbeiten oder das Einlesen der Liste aus T2med. $d: art, q, gruppe, liste, gruppen, stand, eintrag (oder null), neu,
     * import (Vergleich oder null), darf (bearbeiten), csrf, waehlen.
     */
    public static function telefonbuch(array $d, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $art = $d['art'] === 'fest' ? 'fest' : 'patient';
        $st = $d['stand'];
        $zahl = static fn(int $n): string => number_format($n, 0, ',', '.');
        $adresse = static fn(array $mehr = []) => $b . '/telefonbuch?' . $h(http_build_query(array_filter(['art' => $art, 'q' => $d['q'], 'gruppe' => $d['gruppe']] + $mehr, fn($v) => $v !== '' && $v !== null)));
        $o = '<div class="tf">' . self::kopfzeile('/telefonbuch') . self::meldungen($meldung, $fehler) . '<div class="tf-arbeit">';
        $o .= '<aside class="vg-spalte tf-spalte"><div class="vg-kopf"><h2>Telefonbuch</h2></div><nav class="vg-reiter" aria-label="Art">';
        foreach (['fest' => ['Feste Nummern', $st['fest']], 'patient' => ['Patienten', $st['patienten']]] as $k => [$titel, $n]) {
            $o .= '<a class="vg-tab' . ($art === $k ? ' on' : '') . '" href="' . $b . '/telefonbuch?art=' . $k . '"' . ($art === $k ? ' aria-current="page"' : '') . '>' . $titel . '<span class="n">' . $zahl((int)$n) . '</span></a>';
        }
        $o .= '</nav><form method="get" action="' . $b . '/telefonbuch" class="tf-buch-suche"><input type="hidden" name="art" value="' . $art . '">'
            . '<input type="search" name="q" maxlength="100" value="' . $h($d['q']) . '" placeholder="' . ($art === 'fest' ? 'Name oder Nummer suchen' : 'Name, Nummer oder Patientennummer suchen') . '" aria-label="Im Telefonbuch suchen"></form>';
        if ($art === 'fest' && count($d['gruppen']) > 1) {
            $o .= '<div class="vg-chips" role="group" aria-label="Gruppe"><a class="vg-chip' . ($d['gruppe'] === '' ? ' on' : '') . '" href="' . $b . '/telefonbuch?art=fest">Alle</a>';
            foreach ($d['gruppen'] as $g => $n) $o .= '<a class="vg-chip' . ($d['gruppe'] === (string)$g ? ' on' : '') . '" href="' . $b . '/telefonbuch?' . $h(http_build_query(['art' => 'fest', 'gruppe' => (string)$g])) . '">' . $h((string)$g) . '</a>';
            $o .= '</div>';
        }
        $o .= '<div class="vg-liste">';
        $gewaehlt = (int)($d['eintrag']['rid'] ?? 0);
        foreach ($d['liste'] as $z) {
            $aktiv = (int)$z['rid'] === $gewaehlt;
            $unter = $art === 'fest' ? implode(' · ', $z['telefone']) : trim(($z['geburt'] !== '' ? '* ' . date('d.m.Y', (int)strtotime($z['geburt'])) : '') . ($z['telefone'] ? ' · ' . implode(' · ', $z['telefone']) : ''), ' ·');
            $marke = $art === 'fest' ? ($z['gruppe'] !== '' ? self::tag('', $z['gruppe']) : '') : ((int)$z['hand'] === 1 ? self::tag('warn', 'geändert') : ($z['quelle'] === 'hand' ? self::tag('opt', 'von Hand') : ''));
            $o .= '<a class="vg-zeile ' . ($art === 'fest' ? 'gruen' : ((int)$z['hand'] === 1 ? 'gelb' : 'grau')) . ($aktiv ? ' aktiv' : '') . '" href="' . $adresse(['id' => (int)$z['rid']]) . '"' . ($aktiv ? ' aria-current="true"' : '') . '>'
                . '<span class="vg-zeile-kopf"><span><strong>' . $h(Verzeichnis::name($z)) . '</strong><small>' . $h($unter) . '</small></span>' . $marke . '</span></a>';
        }
        if (!$d['liste']) $o .= '<p class="vg-leer">' . ($d['q'] !== '' ? 'Nichts gefunden.' : ($art === 'fest' ? 'Noch keine festen Nummern.' : 'Noch keine Patienten. Rechts die Liste aus T2med einlesen.')) . '</p>';
        elseif ($art === 'patient' && $d['q'] === '' && $st['patienten'] > count($d['liste'])) $o .= '<p class="vg-leer">Die ersten ' . count($d['liste']) . ' von ' . $zahl($st['patienten']) . '. Bitte suchen.</p>';
        $o .= '</div>';
        if ($d['darf']) {
            $o .= '<div class="vg-fuss tf-buch-fuss"><a class="button primary mit-icon" href="' . $adresse(['neu' => 1]) . '">' . self::sym('plus') . ($art === 'fest' ? 'Feste Nummer' : 'Patient von Hand') . '</a>'
                . ($art === 'patient' ? '<a class="button secondary" href="' . $b . '/telefonbuch?art=patient&amp;einlesen=1">Liste aus T2med einlesen …</a>' : '') . '</div>';
        }
        $o .= '</aside><div class="tf-detail">';
        if ($d['import'] !== null) $o .= self::buchImport($d['import'], $d['csrf']);
        elseif ($d['eintrag'] !== null || $d['neu']) $o .= self::buchEintrag($d['eintrag'], $art, $d);
        elseif ($art === 'patient' && $d['darf'] && ($d['einlesen'] || $st['patienten'] === 0)) $o .= self::buchEinlesen($d['csrf'], $st);
        else $o .= '<section class="card"><p class="muted">' . ($d['liste'] ? 'Links einen Eintrag wählen.' : 'Hier erscheint der gewählte Eintrag.') . '</p>'
            . ($art === 'patient' && $st['zeit'] > 1 ? '<p class="muted">Liste aus T2med zuletzt eingelesen am ' . date('d.m.Y, H:i', $st['zeit']) . ' Uhr.</p>' : '') . '</section>';
        return $o . '</div></div></div>';
    }

    /** Rechte Seite: ein Eintrag (feste Nummer oder Patient) ansehen, ändern, anrufen, löschen; ohne Recht nur lesen. */
    private static function buchEintrag(?array $e, string $art, array $d): string {
        $h = 'tf_h';
        $darf = (bool)$d['darf'];
        $aus = $darf ? '' : ' disabled';
        $titel = $e ? Verzeichnis::name($e) : ($art === 'fest' ? 'Neue feste Nummer' : 'Neuer Patient');
        $marke = '';
        if ($e && $art === 'patient') {
            tf_modul();
            $marke = $e['quelle'] === 't2med' ? ' ' . \KienzleModul::t2medMarke('Aus der Liste von T2med') . ((int)$e['hand'] === 1 ? ' ' . self::tag('warn', 'hier von Hand geändert') : '') : ' ' . self::tag('opt', 'von Hand angelegt');
        } elseif ($e && $e['gruppe'] !== '') $marke = ' ' . self::tag('', $e['gruppe']);
        $o = '<section class="card tf-buch"><h2>' . $h($titel) . $marke . '</h2>';
        $o .= '<form method="post" class="tf-form tf-buch-form"><input type="hidden" name="kienzle-csrf" value="' . $h($d['csrf']) . '"><input type="hidden" name="aktion" value="buch-speichern">'
            . '<input type="hidden" name="art" value="' . $art . '"><input type="hidden" name="rid" value="' . (int)($e['rid'] ?? 0) . '">';
        if ($art === 'fest') {
            $o .= '<div class="tf-buch-zwei">' . self::feld('name', 'Name', (string)($e['nachname'] ?? ''), '', 'text', ' maxlength="80" required' . $aus)
                . '<label>Gruppe<input type="text" name="gruppe" maxlength="40" list="tf-gruppen" value="' . $h((string)($e['gruppe'] ?? '')) . '" placeholder="z. B. Apotheke"' . $aus . '></label></div><datalist id="tf-gruppen">';
            foreach (array_keys($d['gruppen']) as $g) $o .= '<option value="' . $h((string)$g) . '">';
            $o .= '</datalist>';
        } else {
            $ausT2 = $e && $e['quelle'] === 't2med';
            $o .= '<div class="tf-buch-zwei">' . self::feld('vorname', 'Vorname', (string)($e['vorname'] ?? ''), '', 'text', ' maxlength="80"' . $aus) . self::feld('nachname', 'Nachname', (string)($e['nachname'] ?? ''), '', 'text', ' maxlength="80" required' . $aus)
                . self::feld('geburt', 'Geburtsdatum', ($e['geburt'] ?? '') !== '' ? date('d.m.Y', (int)strtotime((string)$e['geburt'])) : '', '', 'text', ' maxlength="10" placeholder="TT.MM.JJJJ" inputmode="numeric"' . $aus)
                . self::feld('nummer', 'Patientennummer in T2med', (string)($e['nummer'] ?? ''), $ausT2 ? 'Kommt aus T2med und bleibt.' : 'Für „Akte“ und das Einlesen der Liste; darf leer bleiben.', 'text', ' maxlength="12" inputmode="numeric"' . ($ausT2 ? ' readonly' : '') . $aus) . '</div>';
        }
        $nummern = $e['nummern'] ?? [];
        $zeilen = $darf ? min(Verzeichnis::MAX_TELEFONE, max(3, count($nummern) + 1)) : count($nummern);
        $o .= '<fieldset><legend>Telefonnummern</legend>';
        for ($i = 0; $i < $zeilen; $i++) {
            $n = $nummern[$i] ?? ['original' => '', 'art' => ''];
            $o .= '<div class="tf-buch-nr"><input type="tel" name="tel[]" maxlength="40" value="' . $h($n['original']) . '" placeholder="Nummer" aria-label="Telefonnummer ' . ($i + 1) . '"' . $aus . '>'
                . '<input type="text" name="tel_art[]" maxlength="30" value="' . $h($n['art']) . '" placeholder="' . ($art === 'fest' ? 'z. B. Fax, Durchwahl' : 'z. B. Mobil, Tochter') . '" aria-label="Art der Nummer ' . ($i + 1) . '"' . $aus . '>';
            if ($n['original'] !== '' && self::$waehlen && self::$patienten) $o .= '<button type="button" class="ib tf-tel-waehlen" data-nummer="' . $h($n['original']) . '" title="Anrufen (Ihr Telefon klingelt zuerst)" aria-label="' . $h($n['original']) . ' anrufen">' . self::sym('telefon') . '</button>';
            $o .= '</div>';
        }
        if (!$nummern && !$darf) $o .= '<p class="muted">Keine Nummer eingetragen.</p>';
        $o .= '</fieldset>' . self::feld('notiz', 'Bemerkung', (string)($e['notiz'] ?? ''), '', 'text', ' maxlength="200"' . $aus);
        if ($darf) $o .= '<button class="primary" type="submit">Speichern</button>';
        $o .= '</form>';
        if ($e && $art === 'patient' && $e['quelle'] === 't2med' && $darf) $o .= '<p class="muted">Änderungen hier bleiben beim nächsten Einlesen erhalten, solange der Patient in T2med unverändert ist. '
            . 'Ändert er sich dort ebenfalls, fragt das Einlesen: übernehmen, verwerfen oder zusammenführen. In T2med selbst ändert Praxisherz nichts.</p>';
        $o .= '<div class="tf-knoepfe">';
        if ($e && $art === 'patient' && $e['nummer'] !== '' && self::$patienten) $o .= '<button type="button" class="button secondary tf-akte" data-akte="' . $h((string)$e['nummer']) . '">Akte in T2med öffnen</button>';
        if ($e && $darf) $o .= '<form method="post" class="tf-inline"><input type="hidden" name="kienzle-csrf" value="' . $h($d['csrf']) . '"><input type="hidden" name="aktion" value="buch-loeschen"><input type="hidden" name="art" value="' . $art . '">'
            . '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '">' . self::loeschKnopf('Eintrag löschen', 'Eintrag löschen?') . '</form>';
        return $o . '</div></section>';
    }

    /** Rechte Seite: Datei aus T2med auswählen (wird roh hochgeladen, assets/app.js). */
    private static function buchEinlesen(string $csrf, array $st): string {
        $b = tf_h(tf_basis());
        return '<section class="card tf-buch"><h2>Liste aus T2med einlesen</h2>'
            . '<ol class="tf-schritte"><li>In T2med die Patientensuche so einstellen, dass sie alle Patienten zeigt, die das Telefon kennen soll, und das Ergebnis als Liste (CSV) ausgeben.</li>'
            . '<li>Die Datei hier auswählen oder auf die Fläche ziehen. Praxisherz zeigt zuerst, was sich ändern würde – eingelesen wird erst nach Ihrer Bestätigung.</li></ol>'
            . '<div class="tf-buch-ablage" id="tb-ablage" data-ziel="' . $b . '/telefonbuch/einlesen" data-weiter="' . $b . '/telefonbuch?art=patient&amp;pruefen=1" data-csrf="' . tf_h($csrf) . '" '
            . 'data-max="' . Verzeichnis::IMPORT_MAX . '" data-teil="' . Verzeichnis::TEIL_MAX . '"><p><strong>Datei hierher ziehen</strong> oder</p>'
            . '<p><button type="button" class="primary" id="tb-wahl">Datei auswählen</button><input type="file" id="tb-datei" accept=".csv,.txt,text/csv,text/plain" hidden></p>'
            . '<p class="muted">Auch große Listen (80 000 Patienten und mehr, bis ' . intdiv(Verzeichnis::IMPORT_MAX, 1_000_000) . ' MB).</p></div>'
            . '<div class="tf-buch-lauf" id="tb-lauf" hidden><progress class="progress" id="tb-balken" max="100" value="0"></progress><p id="tb-status" role="status" aria-live="polite"></p></div>'
            . '<p id="tb-fehler" class="error" role="alert" hidden></p>'
            . '<p class="muted">Gebraucht werden die Spalten Patientennummer, Vorname, Nachname, Geburtsdatum und „Telefon (…)“. Alles andere in der Datei (Anschrift, E-Mail, Hausarzt …) wird nicht gespeichert; '
            . 'die Datei selbst wird nach dem Einlesen gelöscht. Die Nummern bleiben, wie sie in T2med stehen.'
            . ($st['zeit'] > 1 ? ' Zuletzt eingelesen am ' . date('d.m.Y, H:i', $st['zeit']) . ' Uhr.' : '') . '</p></section>';
    }

    /** Rechte Seite: Vergleich der hochgeladenen Liste mit dem Telefonbuch und die Entscheidung für alle abweichenden Einträge. */
    private static function buchImport(array $v, string $csrf): string {
        $h = 'tf_h';
        $zahl = static fn(int $n): string => number_format($n, 0, ',', '.');
        $o = '<section class="card tf-buch"><h2>Liste aus T2med einlesen ' . self::tag('warn', 'Prüfen') . '</h2><p class="muted">' . $zahl($v['zeilen']) . ' Patienten in der Datei. Noch ist nichts geändert.</p>'
            . '<form method="post" class="tf-form tf-buch-import"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="art" value="patient"><table class="tf-buch-tab"><tbody>';
        $zeile = static fn(string $marke, int $n, string $text, string $rechts = '') => '<tr><td><span class="tag ' . $marke . '">' . $zahl($n) . '</span></td><td>' . $text . '</td><td>' . $rechts . '</td></tr>';
        $o .= $zeile('ok', $v['neu'], 'neue Patienten', 'werden ergänzt') . $zeile('', $v['gleich'], 'unverändert') . $zeile('opt', $v['geaendert'], 'in T2med geändert', 'werden übernommen');
        if ($v['abweichend'] > 0) {
            $o .= $zeile('warn', $v['abweichend'], 'hier von Hand geändert und in T2med anders', '<span class="tf-buch-wahl">'
                . '<label class="check"><input type="radio" name="wahl" value="t2med" required> T2med übernehmen</label><label class="check"><input type="radio" name="wahl" value="hand"> verwerfen (meine Fassung bleibt)</label>'
                . '<label class="check"><input type="radio" name="wahl" value="beide"> zusammenführen ' . self::hilfe('Name und Geburtsdatum kommen aus T2med, die Telefonnummern beider Seiten bleiben.') . '</label></span>');
        }
        if ($v['fehlen'] > 0) $o .= $zeile('err', $v['fehlen'], 'stehen im Telefonbuch, fehlen in der Datei', '<label class="check"><input type="checkbox" name="fehlende" value="1"> aus dem Telefonbuch entfernen</label>');
        $o .= '</tbody></table>';
        $neben = [];
        if ($v['verstorben'] > 0) $neben[] = $zahl($v['verstorben']) . ' Verstorbene werden ausgelassen';
        if ($v['ohne_nummer'] > 0) $neben[] = $zahl($v['ohne_nummer']) . ' Zeilen ohne Patientennummer werden ausgelassen';
        if ($v['doppelt'] > 0) $neben[] = $zahl($v['doppelt']) . ' Patientennummern stehen doppelt in der Datei (die letzte Zeile gilt)';
        if ($v['ohne_telefon'] > 0) $neben[] = $zahl($v['ohne_telefon']) . ' Patienten haben keine Telefonnummer (bleiben für Suche und „Akte“)';
        if ($v['unklar'] > 0) $neben[] = 'Nummern ohne Vorwahl oder ohne 0 am Anfang: ' . $zahl($v['unklar']) . ' – sie werden eingelesen, lassen sich aber keinem Anrufer zuordnen (berichtigen in T2med oder hier am Eintrag)';
        if ($neben) $o .= '<p class="muted">' . $h(implode('. ', $neben)) . '.</p>';
        if ($v['beispiele']) {
            $o .= '<details class="how"' . (count($v['beispiele']) <= 5 ? ' open' : '') . '><summary>Abweichende Einträge ansehen' . ($v['abweichend'] > count($v['beispiele']) ? ' (die ersten ' . count($v['beispiele']) . ')' : '') . '</summary><table class="tf-buch-tab"><thead><tr><th>Patient</th><th>Hier im Telefonbuch</th><th>In der Liste aus T2med</th></tr></thead><tbody>';
            $fassung = static fn(array $f) => $h(trim($f['nachname'] . ', ' . $f['vorname'], ', ')) . ($f['geburt'] !== '' ? ' · * ' . date('d.m.Y', (int)strtotime($f['geburt'])) : '') . '<br><span class="muted">' . $h(implode(' · ', $f['telefone']) ?: 'keine Nummer') . '</span>';
            foreach ($v['beispiele'] as $x) $o .= '<tr><td>Nr. ' . $h($x['nummer']) . '</td><td>' . $fassung($x['hier']) . '</td><td>' . $fassung($x['t2med']) . '</td></tr>';
            $o .= '</tbody></table></details>';
        }
        if ($v['fehlende']) {
            $o .= '<details class="how"><summary>Fehlende ansehen' . ($v['fehlen'] > count($v['fehlende']) ? ' (die ersten ' . count($v['fehlende']) . ')' : '') . '</summary><p>'
                . $h(implode(' · ', array_map(fn($x) => trim($x['nachname'] . ', ' . $x['vorname'], ', ') . ' (Nr. ' . $x['nummer'] . ')', $v['fehlende']))) . '</p></details>';
        }
        return $o . '<div class="tf-knoepfe"><button class="primary" type="submit" name="aktion" value="import-anwenden" data-wartet>Einlesen</button> '
            . '<button class="secondary" type="submit" name="aktion" value="import-abbrechen" formnovalidate>Abbrechen</button></div></form></section>';
    }

    /** Einstellungen → „T2med-Telefonverzeichnis“ (nur Admins). */
    private static function verzeichnisFold(string $csrf, array $t2med): string {
        $h = 'tf_h';
        $st = Verzeichnis::stand();
        $e = Verzeichnis::einstellungen();
        $laeuft = Verzeichnis::laden();
        $zustand = $st['patienten'] > 0 ? self::tag('ok', number_format($st['patienten'], 0, ',', '.') . ' Patienten') : self::tag('opt', 'nicht geladen');
        $i = '<p><strong>Patienten kommen über die Seite <a href="' . $h(tf_basis()) . '/telefonbuch?art=patient">Telefonbuch</a> hinein:</strong> in T2med die Patientensuche als CSV-Liste ausgeben und dort einlesen. '
            . 'Hier stehen Ortsvorwahl und Anrufername.</p><p class="muted">Namen der Anrufer am Telefon und in „Anrufe“, Patientensuche oben auf jeder Seite, „Akte öffnen“ in T2med am eigenen PC (Praxisherz-Agent). '
            . 'Das Verzeichnis enthält Name, Geburtsdatum, Telefonnummern und Patientennummer und bleibt auf diesem Server.</p>';
        if (Verzeichnis::$ausgesetzt) $i .= '<p class="muted">Das direkte Laden aus T2med (unten) ist vorübergehend ausgesetzt: T2med erlaubt laut Funktionsübersicht bei Patient nur die Suche über '
            . 'Kontext-Identifier, Name+Geburtsdatum oder das Lesen per ID – kein Auflisten aller Patienten. Das muss erst mit T2med geklärt werden, bevor hier weiter geladen wird. '
            . 'Bereits vorhandene Namen und die Suche funktionieren bis dahin unverändert weiter.</p>';
        $i .= '<details class="how"><summary>Direktes Laden aus T2med (ausgesetzt)</summary><ol class="tf-schritte"><li>In T2med unter Drittanbieter einen Eintrag (Programm/URL) anlegen. Alle Aufrufadressen stehen gesammelt unter <a href="/verwaltung/t2med?reiter=drittanbieter">Einrichtung → T2med → Drittanbieter-Anbindung</a>.'
            . '<details class="how"><summary>Adresse für diesen Eintrag</summary><code>praxisherz-telefonverzeichnis://?kontextId=${kontextId}&amp;fhirBasisUrl=${fhirBasisUrl}&amp;oAuthToken=${oAuthToken}</code></details></li>'
            . '<li>Der Arbeitsplatz braucht den Praxisherz-Agent (<a href="/hilfe/arbeitsplatz">Einrichtung → Arbeitsplätze</a>).</li>'
            . '<li>In T2med den Eintrag aufrufen: Praxisherz öffnet sich und lädt das Verzeichnis (Fortschritt oben auf der Seite). Bei neuen Patienten oder geänderten Nummern einfach wiederholen.</li></ol></details>';
        if ($t2med['eingerichtet'] && ($t2med['ohne_schluessel'] ?? false)) $i .= '<p class="error">' . $h(T2med::OHNE_SCHLUESSEL) . '</p>';
        $i .= '<p>' . ($st['zeit'] > 0 ? 'Zuletzt geladen: ' . $h(date('d.m.Y H:i', $st['zeit'])) . '. ' : '') . ($laeuft ? self::tag('warn', 'Laden läuft (' . (int)$laeuft['anzahl'] . ' bisher)') : '') . '</p>';
        $form = self::feld('ortsvorwahl', 'Ortsvorwahl der Praxis', $e['ortsvorwahl'], 'Für Telefonnummern ohne Vorwahl in T2med, z. B. 030. Gilt beim nächsten Laden. Mit Sprachmenü wählt auch die Telefonanlage Nummern ohne 0 mit dieser Vorwahl; ohne Eintrag lehnt sie solche Nummern ab.', 'text', ' maxlength="7" inputmode="tel"')
            . self::haken('anrufername', 'Name des Anrufers am Telefon anzeigen', $e['anrufername'], 'Bei eingehenden Anrufen zeigt das Telefon „Nachname, Vorname“, wenn die Nummer genau zu einem Patienten passt.');
        $i .= self::formular($csrf, 'verzeichnis-speichern', $form, 'Speichern', 'tf-form tf-schmal');
        if ($st['patienten'] > 0) $i .= '<form method="post" class="tf-inline"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="verzeichnis-loeschen">' . self::loeschKnopf('Patienten löschen', 'Alle Patienten löschen?') . ' <span class="muted">Alle Patienten aus dem Telefonbuch löschen (feste Nummern bleiben)</span></form>';
        return self::karte('verzeichnis', 'Patienten aus T2med (Telefonverzeichnis)', $zustand, $i);
    }

    /**
     * Anrufer mit Namen aus dem Telefonverzeichnis (genau ein Patient) und Knopf „Akte“; unbekannt: Knopf „Im Verzeichnis suchen“.
     * Ohne Recht „patienten“ nur die Nummer.
     */
    private static function anrufer(string $nummer, string $nummerHtml): string {
        if (!self::$patienten || $nummer === '' || preg_match('/^\d{2,4}$/D', $nummer)) return $nummerHtml;
        $p = Verzeichnis::nachNummer($nummer);
        if (!$p) return $nummerHtml . (Verzeichnis::stand()['anzahl'] > 0 ? ' <button type="button" class="link small tf-suchen" data-suche="' . tf_h($nummer) . '">Im Verzeichnis suchen</button>' : '');
        return '<strong>' . tf_h(Verzeichnis::name($p)) . '</strong> <span class="muted">' . $nummerHtml . '</span>'
            . ($p['nummer'] !== '' ? ' <button type="button" class="small tf-akte" data-akte="' . tf_h($p['nummer']) . '">Akte</button>' : '');
    }

    public static function einstellungen(array $cfg, array $status, string $csrf, bool $admin, ?string $leitung, ?array $zugang, string $server, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $o = '<div class="tf">' . self::kopfzeile('/einstellungen') . self::meldungen($meldung, $fehler);
        $teile = [];
        $leitungen = ['' => '– keine –'];
        foreach ($cfg['leitungen'] as $l) $leitungen[$l['id']] = $l['name'] ?: $l['id'];
        if ($admin) {
            // Leitungen
            $liste = '';
            foreach ($cfg['leitungen'] as $l) {
                $z = self::zweckeVon($cfg, $l['id']);
                $liste .= '<div class="tf-zeile"><div><strong>' . $h($l['name'] ?: $l['id']) . '</strong><div class="muted">' . $h(Anlage::ANBIETER[$l['anbieter']] ?? $l['anbieter'])
                    . ' · ' . $h($l['benutzer']) . ($z ? ' · ' . $h(implode(', ', $z)) : '') . '</div></div><div class="tf-knoepfe"><a class="ib" href="' . $h(tf_basis()) . '/einstellungen?b=leitungen&amp;leitung=' . $h($l['id']) . '" title="Bearbeiten" aria-label="Leitung bearbeiten">' . self::sym('bearbeiten') . '</a>'
                    . '<form method="post"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="leitung-loeschen"><input type="hidden" name="id" value="' . $h($l['id']) . '">' . self::loeschKnopf('Leitung löschen', 'Leitung „' . ($l['name'] ?: $l['id']) . '“ löschen?') . '</form></div></div>';
            }
            $e = ['id' => '', 'name' => '', 'anbieter' => '1und1', 'benutzer' => '', 'domain' => '', 'nummer' => '', 'proxy' => '', 'identify' => '', 'client_uri' => '', 'from_user' => '', 'ablauf' => ''];
            foreach ($cfg['leitungen'] as $l) if ($l['id'] === $leitung) $e = $l + $e;
            $neu = $e['id'] === '';
            $form = '<h3>' . ($neu ? 'Neue Leitung' : 'Leitung bearbeiten') . '</h3><input type="hidden" name="id" value="' . $h($e['id']) . '">'
                . self::feld('name', 'Name (z. B. „1&1 Hauptnummer“)', (string)$e['name'])
                . self::auswahl('anbieter', 'Anbieter', Anlage::ANBIETER, (string)$e['anbieter'])
                . self::feld('benutzer', 'SIP-Benutzername', (string)$e['benutzer'], 'Steht in den Zugangsdaten des Anbieters, oft die Rufnummer.', 'text', ' autocomplete="off"')
                . self::feld('passwort', 'SIP-Passwort', '', $neu ? '' : 'Leer lassen, um das gespeicherte Passwort zu behalten.', 'password', ' autocomplete="new-password"')
                . self::feld('nummer', 'Rufnummer der Leitung', (string)$e['nummer'], 'Für voip2gsm und Fonial Pflicht (z. B. 4930123456).')
                . '<details class="how"><summary>Weitere Angaben (nur bei Bedarf)</summary>'
                . self::feld('domain', 'SIP-Server', (string)$e['domain'], 'Leer = Vorgabe des Anbieters.')
                . self::feld('proxy', 'Outbound-Proxy', (string)$e['proxy'], 'Fonial: sbc.sip.plusnet.de (Vorgabe).')
                . self::feld('identify', 'Absender-Netz des Anbieters', (string)$e['identify'], 'Leer = Vorgabe; „-“ = keines.')
                . self::feld('client_uri', 'Client-URI', (string)$e['client_uri'], 'Leer = sip:<Benutzer>@<Server>.')
                . self::feld('from_user', 'From-User', (string)$e['from_user'], 'Leer = Benutzername.')
                . self::feld('ablauf', 'Registrierung erneuern nach (Sekunden)', (string)($e['ablauf'] ?? ''), 'Leer = 300.', 'number', ' min="60" max="3600"')
                . '</details>';
            $inhalt = ($liste !== '' ? '<div class="tf-liste">' . $liste . '</div>' : '<p class="muted leerstand">Noch keine Leitung.</p>')
                . self::formular($csrf, 'leitung-speichern', $form, $neu ? 'Leitung hinzufügen' : 'Leitung speichern')
                . (!$neu ? '<p><a href="' . $h(tf_basis()) . '/einstellungen?b=leitungen">Abbrechen</a></p>' : '');
            $teile['leitungen'] = self::karte('leitungen', 'Leitungen', $cfg['leitungen'] ? self::tag('ok', count($cfg['leitungen']) . ' eingetragen') : self::tag('err', 'fehlt'), $inhalt);

            // Rufnummern und Zwecke
            $f = $cfg['fax'];
            $t = $cfg['telefon'];
            $u = $cfg['ueberlauf'];
            $form = '<fieldset><legend>Telefon</legend>' . self::auswahl('tel_leitung_ein', 'Leitung für eingehende Anrufe', $leitungen, (string)$t['leitung_ein'])
                . self::feld('tel_nummer_ein', 'Telefonnummer der Praxis (wie der Anbieter sie schickt)', (string)$t['nummer_ein'], 'z. B. 4930123456')
                . self::auswahl('tel_leitung_aus', 'Leitung für ausgehende Anrufe', ['' => 'wie eingehend'] + array_slice($leitungen, 1, null, true), (string)$t['leitung_aus'])
                . self::feld('tel_kennung_aus', 'Absendernummer beim Anrufen', (string)$t['kennung_aus'], 'Leer = Telefonnummer der Praxis.')
                . self::haken('tel_aus_zaehlt', 'Ausgehende Gespräche zählen zur Kanalgrenze', (bool)$t['aus_zaehlt'])
                . self::haken('tel_ausland', 'Auslandsgespräche (00…) erlauben', (bool)$t['ausland'])
                . self::haken('tel_sonder', 'Sonderrufnummern (0900, 0137, 118…) erlauben', (bool)$t['sonderrufnummern']) . '</fieldset>'
                . '<fieldset><legend>Fax</legend>' . self::auswahl('fax_leitung', 'Leitung für Fax', $leitungen, (string)$f['leitung'])
                . self::feld('fax_nummer', 'Faxnummer (wie der Anbieter sie schickt)', (string)$f['nummer'], 'z. B. 4930123459')
                . self::feld('fax_kennung', 'Absendernummer für Faxe', (string)$f['kennung'], 'Leer = Faxnummer.')
                . self::feld('fax_name', 'Faxkennung (Absenderkennung im Faxkopf, Anzeige beim Empfänger)', (string)$f['name'], 'Leer = Praxisname aus Einrichtung → Praxisdaten. Bis 60 Zeichen; als Kopfzeile jeder Seite. Im Faxprotokoll (Stationskennung) sind technisch nur 20 Zeichen möglich, dort steht die gekürzte Form.') . '</fieldset>'
                . '<fieldset><legend>Überlauf (sipgate trunking, erprobt)</legend>' . self::auswahl('ueb_leitung', 'Leitung für den Überlauf', $leitungen, (string)$u['leitung'])
                . self::feld('ueb_nummer', 'Rufnummer des Überlaufs', (string)$u['nummer']) . '</fieldset>';
            $zweck = $t['leitung_ein'] !== '' || $f['leitung'] !== '';
            $teile['rufnummern'] = self::karte('rufnummern', 'Rufnummern', $zweck ? self::tag('ok', 'zugeordnet') : self::tag('err', 'fehlt'), self::formular($csrf, 'zwecke-speichern', $form, 'Rufnummern speichern'));

            // Kanäle und Warteschlange
            $k = $cfg['kanaele'];
            $form = self::feld('k_gesamt', 'Gleichzeitige Gespräche insgesamt (Hauptanschluss)', (string)$k['gesamt'], 'Empfehlung 4.', 'number', ' min="1" max="60"')
                . self::feld('k_telefon', 'davon höchstens Telefon', (string)$k['telefon'], 'Empfehlung 3.', 'number', ' min="1" max="60"')
                . self::feld('k_fax', 'davon höchstens Fax', (string)$k['fax'], 'Empfehlung 3.', 'number', ' min="1" max="60"')
                . self::feld('k_ueberlauf', 'Gespräche über den Überlauf', (string)$k['ueberlauf'], 'Zusätzlich zum Hauptanschluss, Empfehlung 2.', 'number', ' min="1" max="30"')
                . self::feld('max_wartend', 'Höchstens wartende Anrufer', (string)$cfg['warteschlange']['max_wartend'], 'Weitere Anrufer hören „besetzt“, Empfehlung 5.', 'number', ' min="1" max="50"');
            $teile['kanaele'] = self::karte('kanaele', 'Kanäle und Warteschlange', self::tag('ok', $k['gesamt'] . ' Kanäle'), '<p class="muted">Die Warteschlange ruft zuerst ein Telefon, alle 20 Sekunden kommt das nächste hinzu. Die Warteposition wird beim Eintritt und danach jede Minute angesagt.</p>'
                . self::formular($csrf, 'kanaele-speichern', $form, 'Speichern')
                . '<h3>Beim Abmelden am PC</h3>' . self::formular($csrf, 'ws-abmelden', '<label class="check"><input type="checkbox" name="abmelden" value="1"' . (Anrufe::abmeldenAn() ? ' checked' : '') . '> Telefon des Arbeitsplatzes von der Warteschlange abmelden</label>'
                    . '<small class="muted">Gilt für Personen mit dem Recht „eigenes Telefon an der Warteschlange an- und abmelden“: Bei „Abmelden“, „Benutzer wechseln“ und „Gehen stempeln und abmelden“ klingelt ihr Telefon (das des Arbeitsplatzes geht vor) bei Anrufen von außen nicht mehr. Meldet sich an diesem Telefon wieder jemand mit dem Recht an, ist es von selbst wieder angemeldet. Die Taste „Warteschlange an/ab“ am Telefon schaltet jederzeit um.</small>', 'Speichern'));
        }

        if ($admin) {
            // Sprachmenü (Kienzlefon 2.7)
            $kz = $cfg['kienzlefon'];
            $form = self::haken('aktiv', 'Sprachmenü einschalten (Anrufer hören Begrüßung und Menü, statt direkt in der Warteschlange zu landen)', (bool)$kz['aktiv'])
                . self::haken('rufgruppen', 'Rufgruppen: Telefone in „Normal“ (Taste 1) und „ROT“ (Taste 9) über die Seite „Rufgruppen“ an- und abmelden', (bool)($kz['rufgruppen'] ?? false))
                . self::auswahl('tts', 'Sprachausgabe der Ansagen', Anlage::SPRACHAUSGABE, (string)$kz['tts'])
                . '<details class="how"' . ($kz['tts'] === 'google' ? ' open' : '') . '><summary>Google (wahlweise)</summary><p class="muted">Nur die festen Ansagetexte der Praxis gehen an Google, keine Anrufer- oder Patientendaten. '
                . 'Schlüssel: Google Cloud Console → APIs & Dienste → Anmeldedaten (Text-to-Speech API freigeben).</p>'
                . self::feld('google_schluessel', 'Google-API-Schlüssel', '', ($kz['google']['schluessel'] ?? '') !== '' ? 'Gespeichert. Leer lassen, um ihn zu behalten.' : 'Noch keiner gespeichert.', 'password', ' autocomplete="new-password"')
                . (($kz['google']['schluessel'] ?? '') !== '' ? self::haken('google_entfernen', 'Gespeicherten Schlüssel löschen', false) : '')
                . self::stimmeWahl((string)($kz['google']['stimme'] ?? '') ?: Stimmprobe::VORGABE)
                . self::feld('google_tempo', 'Sprechtempo', (string)($kz['google']['tempo'] ?? ''), 'Leer = 0,93 (0,25 bis 2).') . '</details>';
            $teile['aufnahme'] = self::karte('aufnahme', 'Aufnahme von Anliegen', Anlage::ohneWhisper() ? self::tag('ok', 'ohne Whisper') : (Anlage::whisperBereit() ? self::tag('ok', 'eingerichtet') : self::tag('opt', 'aus')),
                self::whisper($csrf, self::auftragKnopf($csrf)) . self::auftragStand());
            $teile['sprachmenue'] = self::karte('sprachmenue', 'Sprachmenü und Stimme', $kz['aktiv'] ? self::tag('ok', 'an') : self::tag('opt', 'aus'),
                '<p class="muted">Sprachmenü: Öffnungs- und Telefonzeiten, Begrüßung, Menü (Praxis, Rezept, Überweisung, Termin), Apotheken- und Fachstellenweg. '
                . 'Erst einschalten, wenn die Ansagen erzeugt sind.</p>'
                . ($kz['aktiv'] ? '<p><a class="button secondary" href="' . $h(tf_basis()) . '/sprachmenue">Zum Sprachablauf: Zeiten, Ansagetexte, Menütasten und Wartemusik →</a></p>' : '')
                . self::formular($csrf, 'sprachmenue-speichern', $form, 'Speichern') . self::ansagen($csrf, (string)$kz['tts']));
        }

        // Telefone
        $liste = '<table class="tf-tabelle"><tr><th>Nr.</th><th>Name</th><th>Warteschlange</th><th>MAC-Adresse</th><th>Angemeldet</th><th></th></tr>';
        foreach ($cfg['nebenstellen'] as $n) {
            $s = $status['telefone'][$n['nummer']] ?? '';
            $liste .= '<tr><td>' . $h($n['nummer']) . '</td><td colspan="2"><form method="post" class="tf-inline"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="nebenstelle-speichern">'
                . '<input type="hidden" name="nummer" value="' . $h($n['nummer']) . '"><input name="name" value="' . $h($n['name']) . '" maxlength="30" aria-label="Name">'
                . '<label class="check"><input type="checkbox" name="warteschlange" value="1"' . ($n['warteschlange'] ? ' checked' : '') . '> ja</label><button class="small" type="submit">Speichern</button></form></td>'
                . '<td>' . ($admin
                    ? '<form method="post" class="tf-inline"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="nebenstelle-mac"><input type="hidden" name="nummer" value="' . $h($n['nummer']) . '">'
                        . '<input name="mac" value="' . $h(self::macAnzeige((string)($n['mac'] ?? ''))) . '" maxlength="17" placeholder="00:04:13:…" title="Hardware-Adresse (MAC) des Telefons: steht auf dem Aufkleber und im Webmenü des Telefons. Damit erkennt der Einrichtungsdienst, welche Einstellungen das Telefon bekommt. Leer = nicht automatisch einrichten." aria-label="MAC-Adresse von Telefon ' . $h($n['nummer']) . '" size="17"><button class="small" type="submit">Speichern</button></form>'
                    : $h(self::macAnzeige((string)($n['mac'] ?? '')))) . '</td>'
                . '<td>' . ($s === 'Avail' ? self::tag('ok', 'ja') : self::tag('warn', 'nein')) . '</td><td class="tf-knoepfe">';
            if ($admin) {
                foreach ([['zugang-zeigen', 'Zugang', 'small secondary', ''], ['passwort-neu', 'Neues Passwort', 'small', 'Neues Passwort für ' . $n['nummer'] . '? Das Telefon muss danach neu eingerichtet werden.']] as [$a, $t, $kl, $frage]) {
                    $liste .= '<form method="post"' . ($frage !== '' ? ' data-frage="' . $h($frage) . '"' : '') . '><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="' . $a . '">'
                        . '<input type="hidden" name="nummer" value="' . $h($n['nummer']) . '"><button class="' . $kl . '" type="submit">' . $t . '</button></form>';
                }
                $liste .= '<form method="post"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="nebenstelle-loeschen"><input type="hidden" name="nummer" value="' . $h($n['nummer']) . '">'
                    . self::loeschKnopf('Nebenstelle löschen', 'Nebenstelle ' . $n['nummer'] . ' löschen?') . '</form>';
            }
            $liste .= '</td></tr>';
        }
        $liste .= '</table>';
        $inhalt = ($cfg['nebenstellen'] ? $liste : '<p class="muted leerstand">Noch keine Telefone.</p>');
        if ($zugang) {
            $inhalt .= '<div class="card tf-zugang"><h3>Zugang für Telefon ' . $h($zugang['nummer']) . '</h3><dl><dt>Server (Registrar)</dt><dd><code>' . $h($server) . '</code>, Port 5060, UDP</dd>'
                . '<dt>Benutzer</dt><dd><code>' . $h($zugang['nummer']) . '</code></dd><dt>Passwort</dt><dd><code>' . $h($zugang['passwort']) . '</code></dd></dl>'
                . '<p class="muted">Nur hier sichtbar und nach dem Neuladen wieder verborgen. Nicht aufschreiben oder weitergeben.</p></div>';
        }
        if ($admin) {
            $inhalt .= self::formular($csrf, 'nebenstellen-anlegen', self::feld('anzahl', 'Neue Telefone anlegen (Anzahl)', '1', 'Nummern ab 201; jedes bekommt ein eigenes Passwort.', 'number', ' min="1" max="20"'), 'Anlegen', 'tf-form tf-schmal');
        }
        $teile['telefone'] = self::karte('telefone', 'Telefone', $cfg['nebenstellen'] ? self::tag('ok', count($cfg['nebenstellen']) . ' angelegt') : self::tag('err', 'fehlt'), $inhalt);

        if ($admin) {
            // Automatische Einrichtung der Telefone (Snom) über die MAC-Adresse
            $pv = $cfg['provisionierung'];
            $mitMac = count(array_filter($cfg['nebenstellen'], fn($n) => ($n['mac'] ?? '') !== ''));
            $adresse = 'http://' . $server . ':8780/' . $pv['schluessel'] . '/{mac}.xml';
            $form = self::haken('aktiv', 'Telefone mit eingetragener MAC-Adresse automatisch einrichten (Snom)', (bool)$pv['aktiv'], 'Schaltet den Einrichtungsdienst (Port 8780) ein: Telefone mit eingetragener MAC-Adresse und der richtigen Adresse holen sich Benutzer, Passwort, Server und Namen selbst. Aus = Dienst liefert nichts und alle Einstellungsdateien werden gelöscht.');
            $inhalt = '<p class="muted">Ein Snom-Telefon holt sich beim Start seine Zugangsdaten (Benutzer, Passwort, Server, Anzeigename) selbst. Dazu tragen Sie unter „Telefone“ bei jedem Telefon die MAC-Adresse ein '
                . '(steht auf dem Gerät und im Webmenü des Telefons) und geben dem Telefon einmal die Adresse unten. Der Dienst ist nur aus den Praxisnetzen erreichbar: '
                . 'Dazu den Port <code>8780</code> (TCP) unter Einrichtung → Sicherheit → Firewall für das Praxisnetz freigeben, nie für das Internet.</p>'
                . self::formular($csrf, 'prov-speichern', $form, 'Speichern', 'tf-form tf-schmal');
            if ($pv['aktiv']) {
                $inhalt .= '<div class="card"><h3>Adresse für die Telefone</h3><p><code>' . $h($adresse) . '</code></p>'
                    . '<p class="muted">Im Webmenü des Telefons als Adresse der Einstellungsdatei eintragen (Snom: Setup → Erweitert → Update → „Einstellungs-URL“, je nach Firmware leicht anders), '
                    . 'oder im DHCP-Server als Option 66. <code>{mac}</code> ersetzt das Telefon selbst. Die Adresse enthält einen geheimen Schlüssel: nicht weitergeben. '
                    . ($mitMac === 0 ? 'Noch bei keinem Telefon ist eine MAC-Adresse eingetragen.' : $mitMac . ' Telefon(e) mit MAC-Adresse.') . '</p>'
                    . '<form method="post" data-frage="Neuen Schlüssel vergeben? Die bisherige Adresse gilt dann nicht mehr; alle Telefone brauchen die neue Adresse."><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="prov-schluessel-neu"><button class="small secondary" type="submit">Neuen Schlüssel vergeben</button></form></div>';
            }
            // Firmware zentral bereitstellen (Wunsch des Nutzers 11.12.2026): je Modell eine Datei, die Telefone holen sie beim Start selbst.
            $fw = Anlage::firmwareListe();
            $modelle = array_values(array_unique(array_filter(array_map(fn($n) => (string)($n['modell'] ?? ''), $cfg['nebenstellen']))));
            $inhalt .= '<div class="card tf-firmware" data-tf-firmware="' . $h(tf_basis()) . '/firmware" data-csrf="' . $h($csrf) . '" data-teil="' . Anlage::FIRMWARE_TEIL . '" data-max="' . Anlage::FIRMWARE_MAX . '"><h3>Firmware der Telefone '
                . self::hilfe('Die Datei laden Sie beim Hersteller für genau Ihr Modell herunter (Snom: Service → Firmware). Praxisherz legt sie auf dem Server ab; jedes Telefon mit diesem Modell bekommt ihre Adresse in seine Einstellungen und aktualisiert sich beim nächsten Start selbst. Das Modell tragen Sie je Telefon unter „Tasten und Kurzwahlen“ ein. Während der Aktualisierung das Telefon nicht vom Strom trennen.') . '</h3>';
            if ($fw) {
                $inhalt .= '<table class="tf-tabelle"><tr><th>Modell</th><th>Datei</th><th>Größe</th><th>Hochgeladen</th><th>Telefone</th><th></th></tr>';
                foreach ($fw as $m => $f) {
                    $zahl = count(array_filter($cfg['nebenstellen'], fn($n) => (string)($n['modell'] ?? '') === $m && ($n['mac'] ?? '') !== ''));
                    $inhalt .= '<tr><td><strong>' . $h($m) . '</strong></td><td>' . $h($f['name'] !== '' ? $f['name'] : $m . '.bin') . ($f['sha256'] !== '' ? '<br><small class="muted" title="Prüfsumme SHA-256: ' . $h($f['sha256']) . '">SHA-256 ' . $h(substr($f['sha256'], 0, 16)) . '…</small>' : '')
                        . '</td><td>' . number_format($f['groesse'] / 1048576, 1, ',', '.') . ' MB</td><td>' . $h(date('d.m.Y H:i', $f['zeit'])) . '</td><td>' . ($zahl > 0 ? $zahl : self::tag('warn', 'keines')) . '</td><td>'
                        . '<form method="post"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="firmware-loeschen"><input type="hidden" name="modell" value="' . $h($m) . '">'
                        . self::loeschKnopf('Firmware löschen', 'Firmware für ' . $m . ' löschen?') . '</form></td></tr>';
                }
                $inhalt .= '</table>';
            } else {
                $inhalt .= '<p class="muted leerstand">Noch keine Firmware hochgeladen.</p>';
            }
            $opt = '';
            foreach ($modelle as $m) $opt .= '<option value="' . $h($m) . '">';
            $inhalt .= '<div class="tf-form tf-schmal"><label>Modell<input data-fw-modell list="tf-fw-modelle" maxlength="10" placeholder="z. B. D735" autocomplete="off"></label><datalist id="tf-fw-modelle">' . $opt . '</datalist>'
                . '<label>Firmware-Datei<input type="file" data-fw-datei></label><button type="button" class="primary" data-fw-senden>Hochladen</button>'
                . '<progress class="progress" data-fw-balken max="100" value="0" hidden></progress><p class="muted" data-fw-stand role="status"></p></div>'
                . (!$pv['aktiv'] ? '<p class="muted">Ausgeliefert wird die Firmware erst, wenn die automatische Einrichtung oben eingeschaltet ist.</p>' : '') . '</div>';
            $teile['einrichtung'] = self::karte('einrichtung', 'Einrichtung der Telefone (Snom)', $pv['aktiv'] ? self::tag('ok', $mitMac . ' mit MAC') : self::tag('opt', 'aus'), $inhalt);

            // Tasten und Kurzwahlen (Wunsch des Nutzers 11.12.2026): gemeinsame Belegung für alle, je Telefon auf Wunsch eine eigene
            $tel = is_string($_GET['tel'] ?? null) ? $_GET['tel'] : '';
            $gewaehlt = null;
            foreach ($cfg['nebenstellen'] as $n) if ((string)$n['nummer'] === $tel) $gewaehlt = $n;
            $liste = '<datalist id="tf-tasten-ziele">';
            foreach ($cfg['nebenstellen'] as $n) $liste .= '<option value="' . $h($n['nummer']) . '">' . $h($n['name']) . '</option>';
            $liste .= '</datalist>';
            $zeilen = static function (array $tasten) use ($h): string {
                $o = '<table class="tf-tabelle tf-tasten"><tr><th>Taste</th><th>Art</th><th>Nebenstelle oder Nummer</th><th>Beschriftung</th></tr>';
                $anzahl = min(Anlage::TASTEN_MAX, max(8, count($tasten) + 4));
                for ($i = 0; $i < $anzahl; $i++) {
                    $t = $tasten[$i] ?? ['art' => 'leer', 'ziel' => '', 'name' => ''];
                    $opt = '';
                    foreach (Anlage::TASTEN_ARTEN as $w => $text) $opt .= '<option value="' . $w . '"' . (($t['art'] ?? 'leer') === $w ? ' selected' : '') . '>' . $h($text) . '</option>';
                    $o .= '<tr><td>' . ($i + 1) . '</td><td><select name="art[]" aria-label="Art der Taste ' . ($i + 1) . '">' . $opt . '</select></td>'
                        . '<td><input name="ziel[]" value="' . $h((string)($t['ziel'] ?? '')) . '" maxlength="30" list="tf-tasten-ziele" inputmode="tel" aria-label="Ziel der Taste ' . ($i + 1) . '"></td>'
                        . '<td><input name="name[]" value="' . $h((string)($t['name'] ?? '')) . '" maxlength="20" aria-label="Beschriftung der Taste ' . ($i + 1) . '"></td></tr>';
                }
                return $o . '</table>';
            };
            $bt = $h(tf_basis()) . '/einstellungen?b=tasten';
            $wahl = '<nav class="vg-chips tf-tasten-wahl" aria-label="Telefon"><a class="vg-chip' . ($gewaehlt === null ? ' on' : '') . '" href="' . $bt . '">Alle Telefone</a>';
            foreach ($cfg['nebenstellen'] as $n) {
                $wahl .= '<a class="vg-chip' . ($gewaehlt !== null && $gewaehlt['nummer'] === $n['nummer'] ? ' on' : '') . '" href="' . $bt . '&amp;tel=' . $h($n['nummer']) . '">' . $h($n['nummer'] . ' ' . $n['name'])
                    . (is_array($n['tasten'] ?? null) ? ' ●' : '') . '</a>';
            }
            $wahl .= '</nav>';
            $erkl = '<p class="muted">Belegung der Funktionstasten der Snom-Telefone, in der Reihenfolge der Tasten am Gerät. <b>Lampe (BLF)</b> zeigt, ob eine Nebenstelle frei ist, klingelt oder spricht; ein Druck ruft sie an. '
                . '<b>Kurzwahl</b> wählt eine Nummer. <b>Warteschlange an/ab</b> und <b>Bitte nicht stören</b> schalten das eigene Telefon um (Lampe an = abgemeldet bzw. Ruhe); bei Ruhe hören interne Anrufer „besetzt“. '
                . '<b>Rufumleitung</b> leitet interne Anrufe an das Ziel im Feld daneben (Ziffern, z. B. eine andere Nebenstelle; Anrufe aus der Warteschlange leitet sie nicht um). <b>Heranholen</b> nimmt den Anruf an, der gerade an einem anderen Telefon klingelt. '
                . '<b>Parkplatz</b> (701–704 im Feld daneben): Ein Gespräch parken Sie, indem Sie es an 700 weiterleiten; die Lampe des belegten Parkplatzes leuchtet, ein Druck holt das Gespräch an dieses Telefon. Die Telefone übernehmen die Tasten beim nächsten Start (automatische Einrichtung mit MAC-Adresse). Ein Punkt ● am Telefon heißt: eigene Belegung.</p>';
            if ($gewaehlt === null) {
                $form = $liste . $zeilen((array)($cfg['tasten'] ?? []));
                $tInhalt = $erkl . $wahl . '<h3>Tasten für alle Telefone</h3>' . self::formular($csrf, 'tasten-speichern', $form, 'Speichern', 'tf-form tf-breit');
            } else {
                $eigene = is_array($gewaehlt['tasten'] ?? null);
                $form = '<input type="hidden" name="nummer" value="' . $h($gewaehlt['nummer']) . '">'
                    . self::feld('modell', 'Modell', (string)($gewaehlt['modell'] ?? ''), 'Für die Firmware, z. B. D735. Leer = dieses Telefon bekommt keine Firmware.', 'text', ' maxlength="10" list="tf-fw-modelle2"')
                    . '<datalist id="tf-fw-modelle2">' . implode('', array_map(fn($m) => '<option value="' . $h($m) . '">', array_keys($fw))) . '</datalist>'
                    . self::haken('eigene', 'Eigene Tasten für dieses Telefon (sonst gelten die Tasten für alle Telefone)', $eigene)
                    . $liste . $zeilen($eigene ? $gewaehlt['tasten'] : (array)($cfg['tasten'] ?? []));
                $tInhalt = $erkl . $wahl . '<h3>Telefon ' . $h($gewaehlt['nummer'] . ' ' . $gewaehlt['name']) . '</h3>'
                    . '<form method="post" action="' . $bt . '&amp;tel=' . $h($gewaehlt['nummer']) . '" class="tf-form tf-breit"><input type="hidden" name="kienzle-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="nebenstelle-tasten">'
                    . $form . '<button class="primary" type="submit">Speichern</button></form>';
            }
            $eigeneZahl = count(array_filter($cfg['nebenstellen'], fn($n) => is_array($n['tasten'] ?? null)));
            $teile['tasten'] = self::karte('tasten', 'Tasten und Kurzwahlen (Snom)', ($cfg['tasten'] ?? []) ? self::tag('ok', count($cfg['tasten']) . ' für alle' . ($eigeneZahl ? ', ' . $eigeneZahl . ' eigene' : '')) : ($eigeneZahl ? self::tag('ok', $eigeneZahl . ' eigene') : self::tag('opt', 'keine')), $tInhalt);
        }

        if ($admin) {
            $nz = $cfg['netz'];
            $form = self::feld('lokal', 'Netz der Telefone', (string)$nz['lokal'], 'Netz, in dem die Telefone stehen, z. B. 192.0.2.0/24. Mehrere (z. B. Praxisnetz und VPN) mit Komma trennen.', 'text', '',
                'Die Adressbereiche, in denen die Telefone stehen (Schreibweise 192.168.111.0/24). Asterisk weiß damit, welche Telefone im eigenen Netz sind und keine Adressumsetzung (NAT) brauchen. '
                . 'Ohne diese Angabe kann sich kein Telefon anmelden. Mehrere Netze, z. B. Praxisnetz und VPN, mit Komma trennen.')
                . self::feld('erlaubt', 'Anmelden erlaubt aus', (string)$nz['erlaubt'], 'Leer = nur aus dem Netz der Telefone. Mehrere mit Komma trennen. Bei Telefonen über VPN auch das Netz eintragen, aus dem sich das Telefon meldet (steht in dessen Anmeldung als Adresse). 0.0.0.0/0 nur mit VPN oder zusätzlichem Schutz.', 'text', '',
                'Aus welchen Adressbereichen sich Telefone anmelden dürfen. Geprüft werden die Absenderadresse der Anmeldung und die Adresse, die das Telefon als Kontakt angibt; beide müssen in einem dieser Netze liegen. '
                . 'Leer = nur das Netz der Telefone. Läuft ein Telefon über VPN, nennt es oft die Adresse seines eigenen Heimnetzes (z. B. 192.168.1.x) als Kontakt: Dieses Netz muss dann hier mit eingetragen werden. '
                . '0.0.0.0/0 erlaubt jeden und ist nur mit VPN oder anderem Schutz sinnvoll. Mehrere Netze mit Komma trennen.')
                . self::feld('extern', 'Öffentliche Adresse (nur bei Bedarf)', (string)$nz['extern'], 'Für Anbieter, die ohne sie keinen Ton haben (z. B. praxis.example.org).', 'text', '',
                'Name oder Adresse, unter der die Anlage aus dem Internet erreichbar ist. Nur nötig, wenn der Anbieter sonst keinen Ton liefert (Telefonanlage hinter einem Router mit Adressumsetzung). Im Praxisnetz allein leer lassen.');
            $teile['netz'] = self::karte('netz', 'Netz', $nz['lokal'] !== '' ? self::tag('ok', $nz['lokal']) : self::tag('warn', 'offen'), self::formular($csrf, 'netz-speichern', $form, 'Netz speichern')
                . '<p class="muted">Firewall: Unter Einrichtung → Sicherheit → Firewall die Einträge „Telefon: …“ freischalten (Telefone 5060/UDP aus dem Praxisnetz, Anbieter 5070/UDP und Sprache 12000–12999/UDP von überall).</p>');
            $teile['verzeichnis'] = self::verzeichnisFold($csrf, self::$t2med);
            $teile['ki'] = self::kiKarte($csrf);
        }
        $b = self::$bereich;
        if ($leitung !== null) $b = 'leitungen';
        if ($zugang !== null) $b = 'telefone';
        if (!isset($teile[$b])) $b = isset($teile[self::ersterBereich()]) ? self::ersterBereich() : (string)array_key_first($teile);
        return $o . self::einstAuf('/einstellungen', $b) . $teile[$b] . self::einstZu() . '</div>';
    }
}
