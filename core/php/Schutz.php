<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Einrichtung → Sicherheit → „Schutz prüfen“: eine Liste mit Ampel, das Wichtigste zuerst, je Punkt ein Satz und ein Knopf zum Beheben.
 * Was der Einrichtungs-Überblick schon beurteilt (Admins, Sicherung, Schlüsselblatt, Firewall), kommt von dort und wird nicht noch einmal gerechnet;
 * Messwerte, die nur root sieht, stehen in schutz.json (core/lib/praxisherz/schutz.py). Was sich nicht feststellen lässt, ist nie grün: Dafür gibt es
 * Punkte zum Abhaken mit Name und Datum, die nach einem Jahr neu fragen. Die Seite verspricht nie, dass etwas „sicher“ ist.
 */
final class Schutz {
    public const HAND = [
        'platte' => 'Ja, der Rechner darunter ist verschlüsselt',
        'ausserhaus' => 'Ja, eine Sicherung liegt regelmäßig woanders',
        'rueckspiel' => 'Ja, vor Kurzem ausprobiert',
        'router' => 'Geprüft: keine Portfreigabe',
        'fristen' => 'Geprüft: das soll so bleiben',
    ];
    private const KEY = 'schutz.hand';
    private const JAHR = 365 * 86400;
    public const UNBENUTZT_TAGE = 90;
    /** Anmeldenamen, hinter denen meist mehrere Personen stehen. */
    private const GEMEINSAM = ['admin', 'administrator', 'praxis', 'empfang', 'anmeldung', 'team', 'mfa', 'labor', 'test', 'root', 'chef', 'buero', 'office', 'server', 'edv', 'it', 'pc', 'user', 'benutzer'];
    private const AMPEL = ['rot' => ['err', 'dringend'], 'gelb' => ['warn', 'ansehen'], 'grau' => ['opt', 'noch offen'], 'gruen' => ['ok', '✓ gut']];

    /** @param array $viren Stand des Virenschutzes (zustand), @param list<string> $adressen Adressen des Servers,
     *  @param ?array{0:string,1:string} $mail was für E-Mails der Basis fehlt [Satz, Link], ['', ''] = nichts, null = nicht geprüft */
    public function __construct(private readonly Database $db, private readonly Users $users, private readonly Overview $uebersicht, private readonly ?Updates $updates = null,
        private readonly ?Backup $sicherung = null, private readonly array $viren = [], private readonly array $adressen = [], private readonly ?ModuleAdmin $module = null, private readonly ?array $mail = null) {}

    // ---- Punkte zum Abhaken --------------------------------------------------------------------------------------
    /** @return array<string,array{zeit:int,wer:string}> nur Bestätigungen, die noch gelten */
    private function hand(): array {
        $d = json_decode((string)$this->db->setting(self::KEY), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $k => $v) if (isset(self::HAND[$k]) && is_array($v) && time() - (int)($v['zeit'] ?? 0) < self::JAHR) $out[$k] = ['zeit' => (int)$v['zeit'], 'wer' => mb_substr((string)($v['wer'] ?? ''), 0, 80)];
        return $out;
    }

    public function bestaetigen(string $punkt, bool $an, string $wer): void {
        if (!isset(self::HAND[$punkt])) throw new Problem('Unbekannter Punkt.', 422);
        $d = $this->hand();
        unset($d[$punkt]);
        if ($an) $d[$punkt] = ['zeit' => time(), 'wer' => mb_substr($wer, 0, 80)];
        $this->db->store(self::KEY, json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    // ---- Zuletzt angemeldet --------------------------------------------------------------------------------------
    /** Nur der Tag, je Konto höchstens einmal am Tag geschrieben (Auth::open). */
    public static function angemeldet(Database $db, int $uid): void {
        $heute = date('Y-m-d');
        if ($db->setting('zuletzt.' . $uid) !== $heute) $db->store('zuletzt.' . $uid, $heute);
        if ((string)$db->setting('zuletzt.seit') === '') $db->store('zuletzt.seit', $heute);
    }

    /** Satz, solange noch nicht lange genug gezählt wird (dann ist nichts festgestellt, also auch nichts grün); sonst ''. */
    private function zaehltNoch(): string {
        $seit = (string)$this->db->setting('zuletzt.seit');
        if ($seit === '') return 'Gezählt wird ab der nächsten Anmeldung.';
        $ab = strtotime($seit . ' +' . self::UNBENUTZT_TAGE . ' days');
        return date('Y-m-d', $ab) <= date('Y-m-d') ? '' : 'Gezählt wird seit ' . date('d.m.', strtotime($seit)) . ', das Ergebnis steht ab ' . date('d.m.Y', $ab) . ' hier.';
    }

    /** Aktive Konten, die seit UNBENUTZT_TAGE niemand benutzt hat; leer, solange noch nicht so lange gezählt wird (zaehltNoch). @return list<array{login:string,admin:bool}> */
    public function unbenutzt(): array {
        $grenze = date('Y-m-d', time() - self::UNBENUTZT_TAGE * 86400);
        $seit = (string)$this->db->setting('zuletzt.seit');
        if ($seit === '' || $seit > $grenze) return [];
        $sitzung = [];
        foreach ($this->db->query('SELECT user_id, MAX(last_used) AS t FROM sessions GROUP BY user_id')->fetchAll() as $z) $sitzung[(int)$z['user_id']] = date('Y-m-d', (int)$z['t']);
        $out = [];
        foreach ($this->db->query('SELECT id,login,admin,created_at FROM users WHERE active=1 ORDER BY login')->fetchAll() as $u) {
            $letzter = max((string)$this->db->setting('zuletzt.' . $u['id']), $sitzung[(int)$u['id']] ?? '', date('Y-m-d', (int)$u['created_at']));
            if ($letzter < $grenze) $out[] = ['login' => (string)$u['login'], 'admin' => (int)$u['admin'] === 1];
        }
        return $out;
    }

    // ---- Die Liste -----------------------------------------------------------------------------------------------
    public static function messwerte(): array {
        $d = json_decode((string)@file_get_contents(ServerNeustart::$ordner . '/schutz.json'), true);
        $d = is_array($d) ? $d : [];
        $u = is_array($d['ubuntu'] ?? null) ? $d['ubuntu'] : [];
        return ['zeit' => (int)($d['zeit'] ?? 0), 'verschluesselt' => is_bool($d['verschluesselt'] ?? null) ? $d['verschluesselt'] : null,
            'an' => is_bool($u['an'] ?? null) ? $u['an'] : null, 'lauf' => is_int($u['lauf'] ?? null) ? $u['lauf'] : null, 'offen' => is_int($u['offen'] ?? null) ? $u['offen'] : null];
    }

    /** @return list<array{id:string,ampel:string,titel:string,text:string,link:string,knopf:string,hand:string,bestaetigt:?array,frei:bool}> */
    public function punkte(): array {
        $hand = $this->hand();
        $aus = [];
        $p = static function (string $id, string $ampel, string $titel, string $text, string $link = '', string $knopf = '', string $h = '', bool $frei = false) use (&$aus, $hand): void {
            $aus[] = ['id' => $id, 'ampel' => $ampel, 'titel' => $titel, 'text' => $text, 'link' => $link, 'knopf' => $knopf, 'hand' => $h, 'bestaetigt' => $h !== '' ? ($hand[$h] ?? null) : null, 'frei' => $frei];
        };
        $kern = [];
        foreach ($this->uebersicht->core() as $i) foreach (['Admin mit Authenticator-App' => 'app', 'Datensicherung eingerichtet' => 'ziel', 'Letzte Sicherung' => 'letzte', 'Schlüsselblatt' => 'blatt', 'Firewall' => 'firewall', 'Probe-Wiederherstellung' => 'probe'] as $start => $k)
            if (str_starts_with($i['title'], $start)) $kern[$k] = $i;
        $fertig = static fn(string $k): bool => ($kern[$k]['state'] ?? '') === 'done';

        if (isset($kern['app'])) $p('app', $fertig('app') ? 'gruen' : 'rot', 'Admins mit Authenticator-App', $fertig('app') ? 'Ein erratenes Passwort reicht bei Admins nicht.' : $kern['app']['hint'] . '.', '/verwaltung/benutzer', 'Benutzer ansehen');
        $pflicht = $this->users->otpPflichtAn();
        $p('pflicht', $pflicht ? 'gruen' : 'gelb', 'App ist für Admins Pflicht', $pflicht ? 'Neue Admins richten sie bei der ersten Anmeldung ein.' : 'Ein neuer Admin könnte sie sonst weglassen.', '/verwaltung/sicherheit?bereich=zugang', 'Zur Einstellung');

        $m = self::messwerte();
        $nachgetragen = isset($hand['platte']);
        $p('platte', $m['verschluesselt'] === true || $nachgetragen ? 'gruen' : 'gelb', 'Festplatte verschlüsselt', $m['verschluesselt'] === true ? 'Ohne Schlüssel lassen sich die Daten nicht lesen.'
            : ($nachgetragen ? 'Der Rechner darunter ist nach Ihrer Angabe verschlüsselt.' : 'Wird der Rechner gestohlen, wären die Daten sonst lesbar. ' . ($m['verschluesselt'] === null ? 'Praxisherz konnte es nicht feststellen. ' : 'Dieser Server selbst ist nicht verschlüsselt. ') . 'Ist der Rechner darunter verschlüsselt (z. B. mit BitLocker)?'),
            '', '', $m['verschluesselt'] === true ? '' : 'platte');

        if ($this->sicherung) {
            $b = $this->sicherung->status();
            $gut = $fertig('ziel') && $fertig('letzte');
            $p('sicherung', $gut ? 'gruen' : 'rot', 'Datensicherung gelungen und frisch', !$fertig('ziel') ? 'Ohne Sicherung sind nach einem Defekt alle Daten weg.' : ($gut ? 'Zuletzt ' . $kern['letzte']['hint'] . '.' : 'Die letzte ist gescheitert oder älter als 36 Stunden (' . $kern['letzte']['hint'] . ').'), '/verwaltung/sicherung', $gut ? '' : 'Zur Sicherung');
            $o = $b['online_sicherung'];
            $da = $b['online'] !== null;
            $frisch = $da && ($o['ok'] ?? false) === true && time() - (int)($o['zeit'] ?? 0) < 8 * 86400;
            $p('ausserhaus', $da ? ($frisch ? 'gruen' : 'rot') : (isset($hand['ausserhaus']) ? 'gruen' : 'gelb'), 'Zweite Sicherung außer Haus', $da ? ($frisch ? 'Zuletzt ' . V::date((int)$o['zeit']) . '.' : 'Sie ist eingerichtet, aber zuletzt nicht gelungen.')
                : 'Brand, Einbruch oder ein Verschlüsselungstrojaner treffen oft Server und Netzwerkspeicher zugleich.', '/verwaltung/sicherung#online', $frisch ? '' : ($da ? 'Ansehen' : 'Einrichten'), $da ? '' : 'ausserhaus');
            $p('blatt', $fertig('blatt') ? 'gruen' : 'rot', 'Schlüsselblatt gedruckt', $fertig('blatt') ? 'Ohne das Blatt lässt sich die Sicherung nicht öffnen; es gehört in den Tresor.' : 'Ohne das Blatt lässt sich die Sicherung nach einem Defekt nicht mehr öffnen.', '/verwaltung/sicherung#blatt', $fertig('blatt') ? '' : 'Blatt drucken');
            $probe = $b['letzte_probe'];
            $probiert = $probe && ($probe['ok'] ?? false) === true && time() - (int)($probe['zeit'] ?? 0) < self::JAHR;
            $p('rueckspiel', $probiert || isset($hand['rueckspiel']) ? 'gruen' : 'gelb', 'Zurückspielen im letzten Jahr ausprobiert', $probiert ? 'Probe am ' . V::date((int)$probe['zeit']) . '.' : 'Nur eine Sicherung, die sich zurückspielen lässt, hilft im Ernstfall.', '/verwaltung/sicherung', $probiert ? '' : 'Probe starten', $probiert ? '' : 'rueckspiel');
        } else $p('sicherung', 'rot', 'Datensicherung gelungen und frisch', 'Die Datensicherung ist auf diesem Server nicht eingerichtet.', '/verwaltung/sicherung', 'Zur Sicherung');

        if (isset($kern['firewall'])) $p('firewall', $fertig('firewall') ? 'gruen' : ($kern['firewall']['state'] === 'open' ? 'gelb' : 'rot'), 'Firewall eingeschaltet', $fertig('firewall') ? 'Nur die Netze der Praxis erreichen den Server.' : 'Sonst nimmt der Server Verbindungen aus jedem Netz an, das ihn erreicht.', '/verwaltung/sicherheit?bereich=firewall', $fertig('firewall') ? '' : 'Zur Firewall');

        // Praxisherz selbst
        $sicher = (new Sicherheitsupdate($this->updates, $this->module))->offen();
        if ($this->updates) {
            $u = $this->updates->status();
            [$ampel, $text] = $sicher ? ['rot', 'Ein Sicherheitsupdate wartet. ' . $sicher[0]['grund']] : ($u['available'] ? ['gelb', 'Es gibt eine neuere Version.'] : ($u['error'] || $u['checked_at'] < time() - 3 * 86400 ? ['gelb', 'Seit Längerem konnte nicht nach Updates gesehen werden.']
                : (!$u['sicherheit_auto'] ? ['gelb', 'Sicherheitsupdates werden nur gemeldet, nicht von selbst eingespielt.'] : ['gruen', 'Keine neuere Version.'])));
            $p('praxisherz', $ampel, 'Praxisherz auf dem neuesten Stand', $text, $sicher ? $sicher[0]['link'] : '/verwaltung/updates', $ampel === 'gruen' ? '' : 'Zu den Updates');
        }
        // Ubuntu
        [$ampel, $text] = $m['an'] === null ? ['gelb', 'Noch nicht festgestellt. Mit dem Drehpfeil oben neu prüfen.'] : (!$m['an'] ? ['rot', 'Sie sind ausgeschaltet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).']
            : ($m['lauf'] === null || $m['lauf'] < time() - 4 * 86400 ? ['gelb', 'Sie sind an, liefen aber zuletzt nicht. Hat der Server Internet?'] : (($m['offen'] ?? 0) > 0 ? ['gelb', ($m['offen'] === 1 ? 'Eines steht noch aus und kommt' : $m['offen'] . ' stehen noch aus und kommen') . ' meist in der nächsten Nacht.'] : ['gruen', 'Sie werden täglich von selbst eingespielt.'])));
        $p('ubuntu', $ampel, 'Sicherheitsupdates von Ubuntu', $text, '/verwaltung/server?bereich=neustart#installer', $ampel === 'rot' ? 'Zum Installer' : '');
        $n = ServerNeustart::stand();
        $faellig = $n['noetig'] && $n['sicherheit'];
        $schlecht = $n['nach'] !== null && !$n['nach']['ok'];
        if (!is_file(ServerNeustart::$unit)) $p('neustart', 'rot', 'Neustart nach Sicherheitsupdates', 'Der Dienst dafür ist noch nicht eingerichtet. Bitte den Installer ausführen.', '/verwaltung/server?bereich=neustart#installer', 'Zum Installer');
        elseif (!$schlecht && !$faellig && $m['zeit'] === 0) $p('neustart', 'gelb', 'Neustart nach Sicherheitsupdates', 'Noch nicht festgestellt. Mit dem Drehpfeil oben neu prüfen.');
        else $p('neustart', $schlecht || ($faellig && ($n['wahl'] === 'nie' || $n['seit'] < time() - 3 * 86400)) ? 'rot' : ($faellig ? 'gelb' : 'gruen'), 'Neustart nach Sicherheitsupdates', $schlecht ? 'Nach dem letzten Neustart läuft etwas nicht: ' . implode(', ', $n['nach']['fehler']) . '.' : ($faellig ? 'Eingespielte Sicherheitsupdates wirken erst nach einem Neustart.' : 'Eingespielte Sicherheitsupdates wirken.'),
            '/verwaltung/server?bereich=neustart#sicherheitsupdates', $schlecht || $faellig ? 'Zum Neustart' : '');

        // Aus dem Internet erreichbar?
        $offen = array_filter($this->adressen, static fn(string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false && !Network::isPrivate($ip . '/32'));
        $p('router', $offen ? 'rot' : (isset($hand['router']) ? 'gruen' : 'gelb'), 'Aus dem Internet nicht erreichbar', $offen ? 'Der Server hat eine öffentliche Adresse. Er gehört hinter den Router der Praxis.' : (isset($hand['router']) ? 'Nach Ihrer Angabe zeigt im Router keine Portfreigabe auf den Server.' : 'Praxisherz gehört nie direkt ins Internet. Ob der Router etwas durchlässt, ist von hier nicht zu sehen: Dort darf keine Portfreigabe auf den Server zeigen.'), '', '', $offen ? '' : 'router');

        // Konten
        $lange = $this->unbenutzt();
        $zaehlt = $this->zaehltNoch();
        $namen = static fn(array $l): string => implode(', ', array_slice(array_column($l, 'login'), 0, 8)) . (count($l) > 8 ? ' …' : '');
        $admins = array_values(array_filter($lange, static fn($u) => $u['admin']));
        $gemeinsam = [];
        foreach ($this->db->query('SELECT login FROM users WHERE admin=1 AND active=1 ORDER BY login')->fetchAll() as $u) if (in_array(rtrim((string)$u['login'], '0123456789-_.'), self::GEMEINSAM, true)) $gemeinsam[] = ['login' => (string)$u['login']];
        $p('admins', $admins || $gemeinsam ? 'gelb' : ($zaehlt !== '' ? 'grau' : 'gruen'), 'Eigenes Konto für jeden Admin', $gemeinsam ? 'Sieht nach einem gemeinsamen Konto aus: ' . $namen($gemeinsam) . '. Dann ist nicht zu erkennen, wer etwas geändert hat.'
            : ($admins ? 'Seit ' . self::UNBENUTZT_TAGE . ' Tagen nicht benutzt: ' . $namen($admins) . '. Bitte die Admin-Rechte entziehen.' : ($zaehlt !== '' ? 'Kein gemeinsames Konto gefunden. Ungenutzte Konten: ' . $zaehlt : 'Keine gemeinsamen oder ungenutzten Admin-Konten gefunden.')), '/verwaltung/benutzer', $admins || $gemeinsam ? 'Benutzer ansehen' : '');
        $sonst = array_values(array_filter($lange, static fn($u) => !$u['admin']));
        $p('konten', $sonst ? 'gelb' : ($zaehlt !== '' ? 'grau' : 'gruen'), 'Unbenutzte Konten', $sonst ? 'Seit ' . self::UNBENUTZT_TAGE . ' Tagen nicht benutzt: ' . $namen($sonst) . '. Wer nicht mehr da ist, braucht kein Konto.' : ($zaehlt !== '' ? $zaehlt : 'Alle Konten wurden in den letzten ' . self::UNBENUTZT_TAGE . ' Tagen benutzt oder sind neu.'), '/verwaltung/benutzer', $sonst ? 'Benutzer ansehen' : '');

        // Löschfristen aus der Auskunft der Module (Einrichtung → Übersichten)
        // Gezählt wird nur, was sich einstellen lässt (mit Link) und kein offener Vorgang ist: Belege, Befunde und Personalakten bleiben mit Absicht.
        $ohne = $unbekannt = [];
        $auskunft = $this->uebersicht->auskunft();
        foreach ($auskunft as $mod) {
            if ($mod['auskunft'] === null) $unbekannt[] = $mod['name'];
            foreach ((array)($mod['auskunft']['fristen'] ?? []) as $f) if (trim((string)$f['nach']) === '' && ($f['link'] !== '' || (isset($f['kennung']) && $f['fest'] === '' && $f['wie'] === '' && $f['unbegrenzt'] && $f['vorgabe'] > 0)) && !str_starts_with($f['was'], 'Offene ')) $ohne[$mod['name']] = true;
        }
        $bleibt = $ohne && isset($hand['fristen']);
        if ($unbekannt && !$ohne) $p('fristen', 'gelb', 'Löschfristen gesetzt', 'Noch nicht festgestellt bei: ' . implode(', ', $unbekannt) . '. Mit dem Drehpfeil oben neu prüfen.');
        elseif ($auskunft) $p('fristen', $ohne && !$bleibt ? 'gelb' : 'gruen', 'Löschfristen gesetzt', $ohne ? 'Auf „nie löschen“ steht etwas in: ' . implode(', ', array_keys($ohne)) . '. ' . ($bleibt ? 'Das ist so gewollt.' : 'Bitte ansehen, ob das so bleiben soll.')
            : 'Wo sich eine Frist einstellen lässt, ist sie gesetzt. Belege, Befunde und Akten bleiben.', '/verwaltung/uebersichten', $ohne && !$bleibt ? 'Fristen ansehen' : '', $ohne ? 'fristen' : '');
        if ($this->mail !== null) $p('meldung', $this->mail[0] !== '' ? 'gelb' : 'gruen', 'E-Mail bei Störungen und Sicherheitsupdates', $this->mail[0] !== '' ? $this->mail[0] : 'Praxisherz meldet sich an die Adresse der Sicherungsmeldungen.', $this->mail[1], $this->mail[0] !== '' ? 'Einrichten' : '');

        $z = (string)($this->viren['zustand'] ?? 'aus');
        $p('viren', $z === 'bereit' ? 'gruen' : 'gelb', 'Virenschutz für Anhänge', $z === 'bereit' ? 'Anhänge aus E-Mails und Dokumente aus Fragebögen werden vor dem Öffnen geprüft.' : ($z === 'gestoert' ? 'Er ist eingerichtet, antwortet aber nicht.' : 'Freiwillig. Gefährliche Dateiarten sperrt Praxisherz auch ohne ihn.'), '/verwaltung/sicherheit?bereich=viren', $z === 'bereit' ? '' : 'Ansehen', '', true);
        return $aus;
    }

    /** Zahl der roten Punkte (Punkt am Reiter). */
    public static function rot(array $punkte): int { return count(array_filter($punkte, static fn($p) => $p['ampel'] === 'rot')); }

    /** Für das Diagnose-Paket: nur Ampel und Titel, nie die Sätze (darin stehen Kontonamen). @return list<string> */
    public static function ampeln(array $punkte): array {
        return array_map(static fn($p): string => ['rot' => 'ROT', 'gelb' => 'GELB', 'grau' => 'offen', 'gruen' => 'grün'][$p['ampel']] . ': ' . $p['titel'], $punkte);
    }

    public static function karte(array $punkte, string $csrf, bool $prueft): string {
        // Freiwilliges zählt nicht mit, solange es fehlt: „0 zum Ansehen“ muss ohne es erreichbar sein.
        $zahl = array_count_values(array_column(array_filter($punkte, static fn($p) => !$p['frei'] || $p['ampel'] === 'gruen'), 'ampel')) + ['rot' => 0, 'gelb' => 0, 'grau' => 0, 'gruen' => 0];
        $form = static fn(string $aktion, string $punkt, string $knopf): string => '<form method="post" action="/verwaltung/schutz" class="inline">' . $csrf . '<input type="hidden" name="aktion" value="' . $aktion . '">'
            . ($punkt !== '' ? '<input type="hidden" name="punkt" value="' . $punkt . '">' : '') . $knopf . '</form>';
        $o = '<div class="sp-kopf"><p class="hilfe-zeile"><span>' . ($zahl['rot'] ? '<strong>' . $zahl['rot'] . ' dringend</strong>, ' : '') . $zahl['gelb'] . ' zum Ansehen, ' . ($zahl['grau'] ? $zahl['grau'] . ' noch offen, ' : '') . $zahl['gruen'] . ' gut.</span> ' . V::hilfe('Die Liste zeigt, was Praxisherz von hier aus erkennen kann, das Wichtigste zuerst. '
            . 'Sie ersetzt keine Prüfung durch Ihre IT-Betreuung. Punkte zum Abhaken fragen nach einem Jahr neu.') . '</p>' . $form('neu', '', '<button class="ib" title="Neu prüfen" aria-label="Neu prüfen"' . ($prueft ? ' disabled' : '') . '>' . V::icon('st:aktualisieren') . '</button>') . '</div><ul class="sp-liste">';
        foreach ($punkte as $p) {
            [$klasse, $wort] = self::AMPEL[$p['ampel']];
            if ($p['frei'] && $p['ampel'] !== 'gruen') [$klasse, $wort] = ['opt', 'freiwillig'];
            $b = $p['bestaetigt'];
            $knopf = $p['knopf'] !== '' ? '<a class="button ' . ($p['ampel'] === 'rot' ? 'primary' : 'secondary') . ' small" href="' . V::h($p['link']) . '">' . V::h($p['knopf']) . '</a>' : '';
            if ($p['hand'] !== '') $knopf .= $b ? $form('zuruecknehmen', $p['hand'], '<button class="link">Zurücknehmen</button>') : $form('bestaetigen', $p['hand'], '<button class="secondary small">' . V::icon('st:haken') . V::h(self::HAND[$p['hand']]) . '</button>');
            $o .= '<li id="sp-' . $p['id'] . '"><span class="tag ' . $klasse . '">' . $wort . '</span><div><strong>' . V::h($p['titel']) . '</strong><small>' . V::h($p['text']) . ($b ? ' Bestätigt von ' . V::h($b['wer']) . ' am ' . date('d.m.Y', $b['zeit']) . '.' : '') . '</small></div><span class="sp-knoepfe">' . $knopf . '</span></li>';
        }
        $stand = self::messwerte()['zeit'];
        return $o . '</ul>' . ($stand ? '<p class="muted small">Festplatte und Ubuntu zuletzt geprüft: ' . V::date($stand) . '</p>' : '')
            . '<details class="how" id="vorfall"><summary>Was tun bei einer Sicherheitslücke oder einem Verdacht?</summary><ol class="steps"><li><strong>Lücke gemeldet, sonst nichts auffällig:</strong> Sicherheitsupdate unter <a href="/verwaltung/updates">Einrichtung → Updates</a> einspielen.</li>'
            . '<li><strong>Verdacht, dass jemand Fremdes Zugriff hatte:</strong> den betroffenen Rechner vom Netz trennen (Kabel ziehen), aber eingeschaltet lassen. Nichts löschen.</li><li>IT-Betreuung anrufen. Passwörter von einem anderen Gerät aus ändern, zuerst die der Admins.</li>'
            . '<li>Aufschreiben: was, wann, wer hat es bemerkt.</li><li><strong>Könnten Patientendaten betroffen sein:</strong> innerhalb von 72 Stunden bei der Datenschutzaufsicht melden (Art. 33 DSGVO), in Bayern beim BayLDA. Im Zweifel melden.</li></ol>'
            . '<p>Ausführlich in der Hilfe: <a href="/hilfe/schutz">Schutz prüfen</a>.</p></details>';
    }
}
