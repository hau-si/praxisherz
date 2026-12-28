<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Morgenübersicht oben auf der Startseite (Wahl des Nutzers 21.12.2026: am PC drei Spalten „Jetzt wichtig | Team | Zu tun“, am Handy eine Liste nach
 * Wichtigkeit). Hier entstehen Begrüßung, Sprechzeit von heute, wer fehlt, der eigene Arbeitsplatz und die Störungen der Basis; was in den Modulen
 * ansteht, holt core.js mit denselben Abfragen wie für die Zähler der Seitenleiste (GET <pfad>/hinweise) und fügt es ein.
 * Die Startseite ist am Empfang einsehbar: keine Patientennamen, bei Abwesenden nur der Name, nie der Grund.
 */
final class StartSeite {
    /** Nur für Tests und Bilder: fester Zeitpunkt „JJJJ-MM-TT HH:MM“. */
    public static ?string $jetzt = null;
    private const MONATE = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const WOCHENTAGE = ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    /** @var ?list<array> Störungen des Servers, einmal je Seite gelesen */
    private ?array $server = null;
    /** Wortlaut je Druckerrolle der Basis (Einrichtung → Drucker → Zuordnung). */
    private const DRUCKER = ['bon' => 'Bondrucker', 'buero' => 'Bürodrucker', 'etikett' => 'Etikettendrucker'];

    /**
     * @param array<string,string> $rollen Druckerrollen (Rolle → Warteschlange)
     */
    public function __construct(private Database $db, private string $login, private bool $admin, private array $rollen = [],
        private ?Printers $printers = null, private ?Connections $connections = null, private ?Backup $backup = null, private ?SystemStatus $system = null) {}

    /** Kommt der nächste Urlaub überall an? Nur für Personen, die die Öffnungszeiten pflegen; von Web gesetzt. */
    public ?Schliessungsstand $schliessung = null;

    /** Zahlen der Hausbesuche (Hausbesuche::stand) oder null ohne das Recht; von Web gesetzt. */
    public ?array $hausbesuche = null;

    /** Überfällige Punkte „Für den nächsten Kontakt“ (Kontaktliste::stand), nur mit dem Recht auf das Verzeichnis; von Web gesetzt. */
    public int $kontaktliste = 0;

    /** Drucker je PC: mit mehreren Druckern je Rolle nennt die Störung den Drucker und wer dort druckt; von Web gesetzt. */
    public ?Druckplatz $druckplatz = null;
    public ?string $pc = null;
    /** @var array<string,string> PC → Name */
    public array $pcNamen = [];

    private static function zeit(): \DateTimeImmutable {
        $z = new \DateTimeZone('Europe/Berlin');
        if (self::$jetzt !== null) return new \DateTimeImmutable(self::$jetzt, $z);
        $n = new \DateTimeImmutable('now', $z);
        return Zeiten::$heute !== null ? new \DateTimeImmutable(Zeiten::$heute . $n->format(' H:i'), $z) : $n;
    }

    /** „Guten Morgen, Carla“ nach Tageszeit; mit Titel im Namen der ganze Name („Guten Tag, Dr. Erika Beispiel“). */
    public static function gruss(string $name): string {
        $h = (int)self::zeit()->format('G');
        $g = $h >= 4 && $h < 11 ? 'Guten Morgen' : ($h >= 11 && $h < 18 ? 'Guten Tag' : 'Guten Abend');
        $name = trim($name);
        $teile = preg_split('/\s+/u', $name) ?: [];
        $anrede = str_contains($teile[0] ?? '', '.') ? $name : ($teile[0] ?? '');
        return $anrede === '' ? $g : $g . ', ' . $anrede;
    }

    private static function fenster(string $f): string {
        return implode('–', array_map(static fn(string $x): string => ltrim(substr($x, 0, 2), '0') === '' ? '0' . substr($x, 2) : ltrim($x, '0'), explode('-', $f)));
    }

    /** „Montag, 21. Dezember · Sprechzeit 8:00–12:00 und 15:00–18:00“; geschlossen mit dem Grund (Feiertag, Praxisurlaub …) und dem nächsten Öffnen. */
    public function tag(): string {
        $jetzt = self::zeit();
        $heute = $jetzt->format('Y-m-d');
        $text = self::WOCHENTAGE[(int)$jetzt->format('N')] . ', ' . $jetzt->format('j') . '. ' . self::MONATE[(int)$jetzt->format('n')];
        try {
            $z = new Zeiten($this->db);
            if (!array_filter($z->woche()['sprech'])) return $text;   // noch keine Zeiten eingetragen
            $offen = $z->offenAm($heute);
            $grund = '';
            foreach ($z->feiertagsliste((int)substr($heute, 0, 4)) as $f) if ($f['aktiv'] && $f['datum'] === $heute) $grund = (string)$f['name'];
            foreach ($z->ereignisse() as $e) {
                if ($heute < $e['von'] || $heute > $e['bis'] || !in_array($e['art'], Zeiten::SCHLIESSUNGEN, true)) continue;
                $grund = ($e['art'] === 'urlaub' && $e['titel'] === '' ? 'Praxisurlaub' : Zeiten::titel($e)) . ($e['stunden'] !== '' ? ' ' . Zeiten::stundenText($e['stunden']) : '');
            }
            if ($offen) return $text . ' · Sprechzeit ' . implode(' und ', array_map(self::fenster(...), $offen)) . ($grund !== '' ? ' (' . $grund . ')' : '');
            return $text . ' · ' . ($grund !== '' ? 'geschlossen: ' . $grund : 'keine Sprechzeit');
        } catch (\Throwable) {
            return $text;
        }
    }

    /**
     * Störungen der Basis: Drucker der Praxis sehen alle, Technik (Server, Sicherung, Versand) nur Basis-Admins – je Störung eine Zeile mit Link.
     * @return list<array{titel:string,text:string,icon:string,link:string}>
     */
    public function stoerungen(): array {
        $out = [];
        try {
            foreach ($this->printers?->status()['queues'] ?? [] as $q) {
                if ($q['state'] !== 'gestoppt' || $q['modul'] !== '') continue;
                $rolle = array_search($q['name'], $this->rollen, true);
                $d = $this->druckplatz;
                if ($d !== null && $d->gibtWahl()) {
                    // Mehrere Drucker: Name und wer dort druckt; am eigenen Drucker führt die Zeile zu „Heute woanders drucken“.
                    $wer = $d->nutzung((string)$q['name'], $this->pcNamen);
                    if ($rolle === false && !$wer && !$this->admin) continue;
                    $weiter = $rolle !== false && $this->pc !== null && in_array($rolle, $d->mehrere(), true);
                    $out[] = ['titel' => ($rolle !== false ? (self::DRUCKER[$rolle] ?? 'Drucker') . ' „' . $q['name'] . '“' : 'Drucker „' . $q['name'] . '“'),
                        'text' => 'druckt nicht – Strom, Papier und Kabel prüfen' . ($weiter ? ' oder heute woanders drucken' : ($rolle === false && $wer ? ' (' . implode('; ', $wer) . ')' : '')),
                        'icon' => '/verwaltung/drucker', 'link' => $weiter ? '/konto#drucken' : ($this->admin ? '/verwaltung/drucker' : '')];
                    continue;
                }
                if ($rolle === false && !$this->admin) continue;
                $out[] = ['titel' => $rolle !== false ? (self::DRUCKER[$rolle] ?? 'Drucker') : 'Drucker ' . $q['name'], 'text' => 'druckt nicht – Strom, Papier und Kabel prüfen',
                    'icon' => '/verwaltung/drucker', 'link' => $this->admin ? '/verwaltung/drucker' : ''];
            }
        } catch (\Throwable) { /* ohne Druckerliste keine Zeile */ }
        try {
            // Urlaub oder Schließung kommt in höchstens zwei Praxistagen und Telefonansage, Homepage oder Google fehlt noch (nur mit Recht „Öffnungszeiten“)
            foreach ($this->schliessung?->offen() ?? [] as $s) $out[] = ['titel' => $s['titel'], 'text' => $s['text'], 'icon' => 'st:kalender', 'link' => $s['link']];
        } catch (\Throwable) { /* ohne Stand keine Zeile */ }
        if (!$this->admin) return $out;
        array_push($out, ...$this->serverStoerung());
        if ($n = ServerNeustart::offen()) $out[] = ['titel' => $n[0], 'text' => $n[1], 'icon' => 'st:neustart', 'link' => '/verwaltung/server?bereich=neustart#sicherheitsupdates'];
        try {
            $b = $this->backup?->status();
            $l = $b['letzte_sicherung'] ?? null;
            if ($b && $b['eingerichtet'] && $l && ($l['ok'] ?? false) !== true) $out[] = ['titel' => 'Letzte Sicherung fehlgeschlagen', 'text' => 'am ' . View::date((int)($l['zeit'] ?? 0)), 'icon' => '/verwaltung/sicherung', 'link' => '/verwaltung/sicherung'];
            elseif ($b && $b['eingerichtet'] && $l && time() - (int)($l['zeit'] ?? 0) > 3 * 86400) $out[] = ['titel' => 'Sicherung ist älter als drei Tage', 'text' => 'zuletzt ' . View::date((int)$l['zeit']), 'icon' => '/verwaltung/sicherung', 'link' => '/verwaltung/sicherung'];
        } catch (\Throwable) { /* ohne Sicherung keine Zeile */ }
        try {
            foreach ($this->connections?->versandFehler() ?? [] as $art => $f) {
                $out[] = ['titel' => ['mail' => 'E-Mail-Versand', 'sms' => 'SMS-Versand', 'geraet' => 'SMS-Gerät'][$art] . ' gestört', 'text' => $f['seit'] ? 'seit ' . View::date($f['seit']) : 'Verbindung prüfen', 'icon' => $art === 'mail' ? 'mail' : 'st:sms', 'link' => '/verwaltung/verbindungen?v=' . ($art === 'geraet' ? 'sms' : $art)];
            }
            foreach ($this->connections ? $this->connections->guthabenNiedrig($this->connections->status()) : [] as $art => $g) {
                $out[] = ['titel' => 'Guthaben ' . ($art === 'sms' ? 'für SMS' : 'für Briefe') . ' fast leer', 'text' => 'unter ' . $g['schwelle'] . ' € – bitte aufladen', 'icon' => $art === 'sms' ? 'st:sms' : 'st:post', 'link' => '/verwaltung/verbindungen?v=' . $art];
            }
        } catch (\Throwable) { /* ohne Verbindungen keine Zeile */ }
        return $out;
    }

    /** Störungen des Servers (Speicher, Arbeitsspeicher, Temperatur). Die Zeilen sehen nur Admins; für alle anderen fällt bei einer Störung nur „Server“ aus „… laufen“ weg. */
    private function serverStoerung(): array {
        if ($this->server !== null) return $this->server;
        $out = [];
        $zustand = '/verwaltung/server?bereich=zustand';
        try {
            $s = ($this->system ?? new SystemStatus())->read();
            $s['disk'] = Overview::$platte ?? $s['disk'];          // wie im Überblick; Tests hängen so nicht an der Festplatte des Prüfrechners
            if ($s['disk'] && SystemStatus::knapp($s['disk']['frei'], $s['disk']['gesamt'])) $out[] = ['titel' => 'Festplatte des Servers fast voll', 'text' => 'nur noch ' . SystemStatus::bytes($s['disk']['frei']) . ' frei', 'icon' => 'st:disk', 'link' => $zustand];
            if ($s['ram'] && $s['ram']['frei'] < $s['ram']['gesamt'] * 0.05) $out[] = ['titel' => 'Arbeitsspeicher des Servers fast voll', 'text' => 'nur noch ' . SystemStatus::bytes($s['ram']['frei']) . ' verfügbar', 'icon' => 'st:ram', 'link' => $zustand];
            if (($s['temp'] ?? 0) >= 85) $out[] = ['titel' => 'Server ist zu heiß', 'text' => number_format((float)$s['temp'], 0, ',', '') . ' °C – Lüftung prüfen', 'icon' => 'st:temp', 'link' => $zustand];
        } catch (\Throwable) { /* ohne Werte keine Zeile */ }
        return $this->server = $out;
    }

    /** Was gerade läuft, für die Zeile unter der Übersicht (ohne gestörte Teile). @return list<string> */
    private function laeuft(): array {
        $out = [];
        try {
            $l = $this->backup?->status()['letzte_sicherung'] ?? null;
            if ($l && ($l['ok'] ?? false) === true && time() - (int)($l['zeit'] ?? 0) < 36 * 3600) $out[] = 'Sicherung';
        } catch (\Throwable) { /* dann ohne Sicherung */ }
        if (!$this->serverStoerung()) $out[] = 'Server';
        return $out;
    }

    /**
     * Wer heute fehlt, aus dem Kalender des Moduls Personal (Kalenderebenen); ohne die eigene Person. Nur Name und halber Tag, nie der Grund.
     * @return ?list<array{login:string,name:string,wann:string}> null = kein Modul Personal
     */
    public function fehlt(): ?array {
        $heute = self::zeit()->format('Y-m-d');
        $e = Kalenderebenen::lesen($heute);
        if ($e === null) return null;
        $je = [];
        foreach (Kalenderebenen::tage($e, $heute, $heute)[$heute]['team'] ?? [] as $z) {
            if ($z['login'] !== '' && $z['login'] === $this->login) continue;
            $k = $z['login'] !== '' ? $z['login'] : $z['name'];
            $je[$k] = ['login' => $z['login'], 'name' => $z['name'], 'halb' => isset($je[$k]) && $je[$k]['halb'] !== $z['halb'] ? '' : $z['halb']];
        }
        usort($je, static fn(array $a, array $b): int => strcoll($a['name'], $b['name']));
        return array_map(static fn(array $z): array => ['login' => $z['login'], 'name' => $z['name'], 'wann' => ['vm' => 'vormittags', 'nm' => 'nachmittags'][$z['halb']] ?? ''], array_values($je));
    }

    /** Anmeldenamen aller, die heute den ganzen Tag fehlen (für Module: Personenliste, Feld „fehlt“). @return list<string> */
    public static function ganztagsWeg(): array {
        try {
            $heute = self::zeit()->format('Y-m-d');
            $e = Kalenderebenen::lesen($heute);
            if ($e === null) return [];
            $out = [];
            foreach (Kalenderebenen::tage($e, $heute, $heute)[$heute]['team'] ?? [] as $z) if ($z['login'] !== '' && $z['halb'] === '') $out[] = $z['login'];
            return array_values(array_unique($out));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Eigener Arbeitsplatz heute laut veröffentlichtem Dienstplan: jetziger (sonst nächster) Block und was danach kommt.
     * @return ?array{platz:string,text:string}
     */
    public function arbeitsplatz(): ?array {
        $jetzt = self::zeit();
        $e = $this->login !== '' ? Kalenderebenen::lesen($jetzt->format('Y-m-d')) : null;
        if ($e === null) return null;
        $m = (int)$jetzt->format('G') * 60 + (int)$jetzt->format('i');
        $bloecke = [];
        foreach ($e['dienste'] as $d) if ($d['login'] === $this->login && $d['tag'] === $jetzt->format('Y-m-d') && $d['bis'] > $m) $bloecke[] = $d;
        usort($bloecke, static fn(array $a, array $b): int => $a['von'] <=> $b['von']);
        if (!$bloecke) return null;
        // Blöcke am selben Arbeitsplatz zusammenfassen (eine Pause dazwischen ändert den Platz nicht).
        $lauf = [];
        foreach ($bloecke as $b) {
            if ($lauf && end($lauf)['platz'] === $b['platz']) $lauf[count($lauf) - 1]['bis'] = $b['bis'];
            else $lauf[] = ['platz' => $b['platz'], 'von' => $b['von'], 'bis' => $b['bis']];
        }
        $uhr = static fn(int $x): string => Kalenderebenen::uhr($x);
        $text = ($lauf[0]['von'] > $m ? 'ab ' . $uhr($lauf[0]['von']) . ' ' : '') . 'bis ' . $uhr($lauf[0]['bis']);
        if (isset($lauf[1])) $text .= ', dann ' . ($lauf[1]['platz'] !== '' ? $lauf[1]['platz'] : 'im Dienst') . ($lauf[1]['von'] > $lauf[0]['bis'] ? ' ab ' . $uhr($lauf[1]['von']) : '');
        return ['platz' => $lauf[0]['platz'] !== '' ? $lauf[0]['platz'] : 'im Dienst', 'text' => $text];
    }

    /** Eine Zeile; $link '' = nur Text. Aufbau wie in core.js (heuteZeile), damit am Handy alles eine Liste ergibt. */
    private static function zeile(string $klasse, string $icon, string $titel, string $text, string $link = '', string $attr = '', string $knopf = 'Öffnen'): string {
        $innen = '<span class="u-ico">' . View::icon($icon) . '</span><span class="u-text"><strong>' . View::h($titel) . '</strong>' . ($text !== '' ? '<small>' . View::h($text) . '</small>' : '') . '</span>';
        return '<li class="hz ' . $klasse . '"' . $attr . '>' . ($link !== '' ? '<a href="' . View::h($link) . '">' . $innen . '<span class="hz-knopf" aria-hidden="true">' . $knopf . '</span></a>' : '<div>' . $innen . '</div>') . '</li>';
    }

    /** Übersicht als HTML. $meldet: Es gibt Module, die Hinweise liefern (core.js füllt sie nach). */
    public function html(bool $meldet): string {
        $stoer = $this->stoerungen();
        $wichtig = '';
        foreach ($stoer as $s) $wichtig .= self::zeile('err', $s['icon'], $s['titel'], $s['text'], $s['link'], ' data-basis="1"');
        // Hausbesuche von heute in einer Zeile, nie mit Namen; mit Dringendem unter „Jetzt wichtig“. Aufgaben daraus für die Anmeldung stehen für sich.
        $tun = '';
        if (($n = (int)($this->hausbesuche['heute'] ?? 0)) > 0) {
            $eilt = (int)$this->hausbesuche['dringend'];
            $z = self::zeile($eilt > 0 ? 'err' : 'warn', 'hausbesuch', $n === 1 ? '1 Hausbesuch heute' : $n . ' Hausbesuche heute', $eilt > 0 ? ($eilt === $n ? 'dringend' : $eilt . ' dringend') : '', '/verwaltung/hausbesuche', ' data-basis="1"');
            if ($eilt > 0) $wichtig .= $z; else $tun .= $z;
        }
        if (($n = (int)($this->hausbesuche['danach'] ?? 0)) > 0) $tun .= self::zeile('warn', 'hausbesuch', $n === 1 ? '1 Aufgabe nach dem Hausbesuch' : $n . ' Aufgaben nach dem Hausbesuch', 'für die Anmeldung', '/verwaltung/hausbesuche#danach', ' data-basis="1"');
        if (($n = (int)($this->hausbesuche['akte'] ?? 0)) > 0) $tun .= self::zeile('warn', 'hausbesuch', $n === 1 ? '1 Hausbesuch noch nicht in der Akte' : $n . ' Hausbesuche noch nicht in der Akte', 'Dokumentation fertig machen', '/verwaltung/hausbesuche#akte', ' data-basis="1"');
        if (($n = (int)($this->hausbesuche['handy'] ?? 0)) > 0) $tun .= self::zeile('warn', 'hausbesuch', $n === 1 ? '1 Bericht vom Handy' : $n . ' Berichte vom Handy', 'nach dem Hausbesuch', '/verwaltung/hausbesuche', ' data-basis="1"');
        if (($n = (int)($this->hausbesuche['druck'] ?? 0)) > 0) $tun .= self::zeile('warn', 'drucken', $n === 1 ? '1 Ausdruck ohne Patienten' : $n . ' Ausdrucke ohne Patienten', ($this->hausbesuche['druck_bald'] ?? 0) > 0 ? 'werden bald gelöscht' : 'für den Hausbesuch zuordnen', '/verwaltung/hausbesuche?ansicht=ausdrucke', ' data-basis="1"');
        if (($n = $this->kontaktliste) > 0) $tun .= self::zeile('warn', 'liste', $n === 1 ? '1 Punkt überfällig' : $n . ' Punkte überfällig', 'für den nächsten Kontakt', '/verwaltung/patienten?ansicht=ueberfaellig', ' data-basis="1"');
        $fehlt = $this->fehlt();
        $platz = $this->arbeitsplatz();
        $team = '';
        foreach ($fehlt ?? [] as $p) $team .= self::zeile('fehlt', 'person', $p['name'] . ' fehlt', $p['wann'] !== '' ? $p['wann'] : 'heute', '', $p['wann'] === '' && $p['login'] !== '' ? ' data-fehlt="' . View::h($p['login']) . '"' : '');
        if ($platz !== null) $team .= self::zeile('platz', 'person', 'Sie: ' . $platz['platz'], $platz['text'], '', ' data-platz="1"');
        if ($fehlt === [] ) $team .= '<li class="hz-leer">Heute fehlt niemand.</li>';
        // Ohne Modul Personal und ohne Meldung der Module bleibt die Spalte „Team“ weg (core.js zeigt sie, sobald ein Modul etwas dazu liefert).
        $spalte = static fn(string $id, string $titel, string $zeilen, bool $aus = false): string => '<section class="heute-sp" id="heute-' . $id . '"' . ($aus ? ' hidden' : '') . '><h2>' . $titel . '</h2><ul>' . $zeilen . '</ul></section>';
        $o = '<div class="heute" id="heute" data-laeuft="' . View::h(implode('|', $this->laeuft())) . '"' . ($this->admin ? ' data-admin' : '') . ($meldet ? ' aria-busy="true"' : '') . '>'
            . $spalte('wichtig', 'Jetzt wichtig', $wichtig . '<li class="hz-leer"' . ($wichtig !== '' ? ' hidden' : '') . ' data-leer="wichtig">' . ($meldet ? 'Wird geladen …' : 'Nichts Dringendes.') . '</li>')
            . $spalte('team', 'Team', $team, $team === '')
            . $spalte('tun', 'Zu tun', $tun . '<li class="hz-leer"' . ($tun !== '' ? ' hidden' : '') . ' data-leer="tun">' . ($meldet ? 'Wird geladen …' : 'Alles erledigt.') . '</li>') . '</div>';
        // Aufträge und Nachrichten im Team: Eingabe und „Von Ihnen“, gefüllt von core.js aus dem Feld „auftraege“ (Modul Aufgaben); ohne das Modul verborgen.
        if ($meldet) $o .= '<section class="auftrag-box" id="auftraege" aria-label="Aufträge und Nachrichten" hidden></section>';
        $l = $this->laeuft();
        return $o . '<p class="heute-laeuft" id="heute-laeuft"' . ($l ? '' : ' hidden') . '><span class="pkt an" aria-hidden="true"></span><span>' . View::h(self::aufzaehlung($l)) . '</span></p><p class="heute-stumm muted" id="heute-stumm" role="status" hidden></p>';
    }

    /** „Telefon, Sicherung und Server laufen“ (gleich in core.js). @param list<string> $l */
    public static function aufzaehlung(array $l): string {
        if (!$l) return '';
        $letzte = array_pop($l);
        return ($l ? implode(', ', $l) . ' und ' : '') . $letzte . ($l ? ' laufen' : ' läuft');
    }
}
