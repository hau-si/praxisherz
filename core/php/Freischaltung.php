<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Freischaltung beim Herausgeber für Zuordnungsdatei und Zusatzinhalte (docs/LIZENZ.md), zugleich der Zugang zum Forum: Kachel unter Einrichtung → Verbindungen. Anfragen, Code eingeben, laden,
 * von Zeit zu Zeit bestätigen, löschen. Die Arbeit macht der root-Dienst praxisherz-lizenz (core/lib/praxisherz/freischaltung.py, regelpakete.py); hier wird nur sein Stand gelesen
 * und ein Auftrag abgelegt. Module, Updates und die Sperre der Lizenz haben damit nichts zu tun.
 */
final class Freischaltung {
    public const PFAD = '/verwaltung/verbindungen/freischaltung';
    public const HIER = '/verwaltung/verbindungen?v=freischaltung';
    public const TITEL = 'Freischaltung und Forum';
    public const FORUM = 'https://praxisherz.de/forum/';
    /** Name => [Beschriftung, höchste Länge], gleich mit Freischaltungen::FELDER im Lizenzserver (Test) */
    public const FELDER = ['praxis' => ['Praxis, in der Sie arbeiten', 120], 'anschrift' => ['Anschrift', 200], 'name' => ['Ihr Name', 100], 'aufgabe' => ['Ihre Aufgabe', 80], 'email' => ['E-Mail der Praxis', 200], 'internet' => ['Internetseite (freiwillig)', 200]];
    public const GEHOERT = 'Die Praxis gehört Ärztinnen und Ärzten, die dort selbst arbeiten, oder einer Kommune. Kein Investor ist beteiligt, auch nicht über eine andere Firma.';
    public const MELDEN = 'Ändert sich das, melde ich es. Die Dateien gebe ich nicht weiter.';
    /** So lange vor der Fälligkeit bietet die Seite das Bestätigen an */
    private const VORHER = 30 * 86400;
    /** Fälligkeit ab 2100 heißt: Der Hersteller verlangt keine erneute Bestätigung (docs/LIZENZ.md) */
    private const NIE = 4102444800;
    /** Danach zählt ein Auftrag ohne Antwort als gescheitert */
    private const WARTEN = 300;
    private const GRUND = [
        'keine' => 'Es gibt noch keine Anfrage von diesem Server. Bitte füllen Sie das Formular aus.',
        'server-alt' => 'Der Lizenzserver kennt die Freischaltung noch nicht. Er muss zuerst vom Hersteller aktualisiert werden.',
        'netz' => 'Der Lizenzserver ist nicht erreichbar. Bitte die Internetverbindung prüfen und später noch einmal versuchen.',
        'zuviele' => 'Das war zu oft hintereinander. Bitte in einer Stunde noch einmal versuchen.',
        'unterschrift' => 'Die Unterschrift des Herstellers passt nicht. Geändert wurde nichts. Bitte wenden Sie sich an den Hersteller von Praxisherz.',
        'antwort' => 'Die Antwort des Lizenzservers passt nicht. Bitte noch einmal versuchen und die Uhrzeit des Servers prüfen.',
        'dauer' => 'Es kam keine Antwort. Bitte noch einmal versuchen.',
    ];
    /** Statt einer Fehlermeldung, wenn schon etwas geladen ist (auch Karte „Zuordnung“) */
    public const NUR_MIT = 'Neue Fassungen gibt es erst wieder mit aktiver Freischaltung. Was geladen ist, gilt weiter.';
    /** Was drin ist, in einem Satz */
    public const ZUSATZ = 'HZV-Verträge Ihres Bundeslands für die Auswertung (nicht für Mecklenburg-Vorpommern und Sachsen-Anhalt), HZV-Ziffern für Hausbesuche in Bayern und Baden-Württemberg, Regeln der KV Bayern und Fragebögen, deren Text anderen gehört.';
    private const GRUND_REGELN = [
        'lizenz' => 'Dafür braucht es eine aktive Freischaltung.',
        'server-alt' => 'Der Lizenzserver bietet noch keine Zusatzinhalte an. Er muss zuerst vom Hersteller aktualisiert werden.',
    ];

    public function __construct(private Database $db, private Lizenz $lizenz) {}

    private static function datei(string $name): array { $s = json_decode((string)@file_get_contents(Lizenz::$state . '/' . $name), true); return is_array($s) ? $s : []; }

    /** Gibt es auch ohne Freischaltung neue Fassungen? Fällt die Lizenz später weg, entfällt nur das hier. */
    private function mitLizenz(): bool { $l = $this->lizenz->stand(); return ($l['status'] ?? '') === 'gueltig' && $l['zustand'] === 'ok'; }

    /** @return array{stand:string,neu:string,angaben:string,neu_angaben:string,code_bis:int,faellig:int,frist_bis:int,darf:bool,fehler:string,text:string} */
    public function stand(): array {
        $s = self::datei('freischaltung-stand.json'); $f = is_string($s['fehler'] ?? null) ? $s['fehler'] : '';
        $k = static fn(string $n): string => is_string($s[$n] ?? null) ? $s[$n] : '';
        return ['angaben' => $k('angaben'), 'neu_angaben' => $k('neu_angaben'), 'stand' => in_array($s['stand'] ?? '', ['offen', 'code', 'aktiv', 'abgelehnt', 'beendet'], true) ? $s['stand'] : 'keine', 'neu' => in_array($s['neu'] ?? '', ['offen', 'code', 'abgelehnt'], true) ? $s['neu'] : '',
            'code_bis' => (int)($s['code_bis'] ?? 0), 'faellig' => (int)($s['faellig'] ?? 0), 'frist_bis' => (int)($s['frist_bis'] ?? 0), 'darf' => ($s['darf'] ?? false) === true,
            'fehler' => $f === '' || $f === 'text' || isset(self::GRUND[$f]) ? $f : 'antwort', 'text' => mb_substr(is_string($s['text'] ?? null) ? $s['text'] : '', 0, 200)];
    }

    /** Läuft noch ein Auftrag dieser Karte? Fertig ist er, wenn seine Kennung in einem der Stände steht. */
    public function wartet(): bool { return $this->auftragStand() === 'laeuft'; }

    /** laeuft | dauer (keine Antwort) | fertig */
    private function auftragStand(): string {
        $a = json_decode((string)$this->db->setting('freischaltung.auftrag'), true);
        if (!is_array($a) || !is_string($a['id'] ?? null)) return 'fertig';
        foreach (['freischaltung-stand.json', 'regelpakete-stand.json'] as $f) if ((self::datei($f)['auftrag']['id'] ?? null) === $a['id']) return 'fertig';
        return time() - (int)($a['zeit'] ?? 0) < self::WARTEN ? 'laeuft' : 'dauer';
    }

    /** Abgeschickte Angaben je Anfrage, die letzte zuletzt. Welche davon gilt, sagt der Lizenzserver mit der Kennung (stand: angaben, neu_angaben). @return array<string,array<string,string>> */
    private function alleAngaben(): array { $l = json_decode((string)$this->db->setting('freischaltung.angaben'), true); return is_array($l) ? array_map(static fn(array $a): array => array_filter(array_intersect_key($a, self::FELDER), is_string(...)), array_filter($l, is_array(...))) : []; }

    // ---- Aufträge
    private function senden(array $auftrag): string {
        if ($this->wartet()) throw new Problem('Die letzte Anfrage wird noch bearbeitet. Bitte kurz warten.', 409);
        $id = bin2hex(random_bytes(8));
        $this->lizenz->auftrag($auftrag + ['id' => $id]);
        $this->db->store('freischaltung.auftrag', (string)json_encode(['id' => $id, 'zeit' => time()]));
        return $id;
    }

    /** @param array<string,string> $a Eingaben des Formulars @throws Problem */
    public function anfragen(array $a, bool $gehoert, bool $melden): void {
        $aus = [];
        foreach (self::FELDER as $k => [$titel, $max]) {
            $titel = preg_replace('/ \(.*/', '', $titel);
            $w = trim((string)preg_replace('/\p{Zs}+/u', ' ', $a[$k] ?? ''));
            if (preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $w) !== 0) throw new Problem("In „{$titel}“ stehen Zeichen, die nicht erlaubt sind. Bitte neu eintippen.", 422);
            if (mb_strlen($w) > $max) throw new Problem("„{$titel}“ ist zu lang (höchstens $max Zeichen).", 422);
            if ($w === '' && $k !== 'internet') throw new Problem("Bitte „{$titel}“ ausfüllen.", 422);
            $aus[$k] = $w;
        }
        if (filter_var($aus['email'], FILTER_VALIDATE_EMAIL) === false) throw new Problem('Die E-Mail-Adresse stimmt nicht. Bitte prüfen.', 422);
        if (!$gehoert || !$melden) throw new Problem('Bitte beide Punkte bestätigen. Trifft einer nicht zu, ist keine Freischaltung möglich.', 422);
        $s = $this->stand(); $alt = array_intersect_key($this->alleAngaben(), [$s['angaben'] => 1, $s['neu_angaben'] => 1]);      // was gilt, bleibt, bis das Neue freigeschaltet ist
        $id = $this->senden(['action' => 'freischaltung', 'art' => 'anfrage', 'angaben' => $aus + ['gehoert' => true, 'melden' => true]]);
        $this->db->store('freischaltung.angaben', (string)json_encode($alt + [$id => $aus], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function code(string $code): void {
        $c = strtoupper((string)preg_replace('/[\s\p{Pd}]+/u', '', $code));
        if (!preg_match('/^[A-HJ-NP-Z2-9]{12}$/D', $c)) throw new Problem('Der Code hat 12 Zeichen, zum Beispiel K7PM-4XRT-9HDW. Die Ziffern 0 und 1 und die Buchstaben O und I kommen nicht vor.', 422);
        $this->senden(['action' => 'freischaltung', 'art' => 'code', 'code' => $c, 'land' => $this->land()]);
    }

    /** stand | bestaetigen | loeschen */
    public function einfach(string $art): void {
        if (!in_array($art, ['stand', 'bestaetigen', 'loeschen'], true)) throw new Problem('Unbekannte Aktion.');
        $this->senden(['action' => 'freischaltung', 'art' => $art]);
    }

    public function regelpakete(bool $laden): void { $this->senden(['action' => 'regelpakete', 'art' => $laden ? 'laden' : 'stand', 'land' => $this->land()]); }

    /** Bundesland aus Praxis → Öffnungszeiten, '' = keins eingetragen. Danach wählt der Lizenzserver die Dateien aus. */
    private function land(): string { return (new Zeiten($this->db))->feiertage()['land']; }

    // ---- Einsprung ins Forum („Forum öffnen“, für jede angemeldete Person; docs/LIZENZ.md)
    /** So lange wartet die Seite auf den Lizenz-Dienst; die Marke gilt im Forum 60 Sekunden ab Anlage */
    private const EINSPRUNG_WARTEN = 25;

    /** Gibt es das Forum für diese Praxis? (Ob eine ruhende Freischaltung reicht, entscheidet das Forum.) */
    public function forumDa(): bool { return $this->lizenz->aktiv() && $this->stand()['stand'] === 'aktiv'; }

    /**
     * Marke anlegen und den Lizenz-Dienst beauftragen. Die Marke bleibt hier (settings, bis sie gelesen ist), zum Lizenzserver geht nur ihr SHA-256-Wert.
     * $nutzer: Zufallswert je Benutzer in Praxisherz; das Forum verknüpft ihn beim ersten Mal per E-Mail-Code mit einem Konto. @return string Kennung des Auftrags
     */
    public function einsprung(int $benutzer, string $ablage): string {
        if (!$this->forumDa()) throw new Problem('Ihre Praxis ist nicht freigeschaltet. Die Freischaltung fragt ein Admin unter Einrichtung → Verbindungen → „Freischaltung und Forum“ an.', 409);
        if (($salz = (string)$this->db->setting('forum.nutzer_salz')) === '') $this->db->store('forum.nutzer_salz', $salz = bin2hex(random_bytes(32)));
        // Mit dem Zeitpunkt der Anlage: SQLite vergibt die Nummer eines gelöschten Benutzers wieder, sein Nachfolger darf nicht in dessen Konto kommen
        $seit = (int)$this->db->query('SELECT created_at FROM users WHERE id=?', [$benutzer])->fetchColumn();
        $marke = bin2hex(random_bytes(32)); $id = bin2hex(random_bytes(8));
        $this->lizenz->auftrag(['action' => 'forum', 'id' => $id, 'marke' => hash('sha256', $marke), 'nutzer' => hash_hmac('sha256', 'forum-nutzer|' . $benutzer . '|' . $seit, $salz)]);
        $this->db->store($ablage, (string)json_encode(['id' => $id, 'marke' => $marke, 'zeit' => time()]));
        return $id;
    }

    /** null = wartet noch; ['marke' => …] gibt die Marke genau einmal heraus; sonst ['fehler' => Text] */
    public function einsprungStand(string $ablage, string $id): ?array {
        $w = json_decode((string)$this->db->setting($ablage), true);
        if (!is_array($w) || !is_string($w['id'] ?? null) || !hash_equals($w['id'], $id)) return ['fehler' => 'Dieser Weg ist abgelaufen. Bitte noch einmal auf „Forum öffnen“ klicken.'];
        $s = self::datei('forum-stand.json');
        $fertig = ($s['id'] ?? null) === $id;
        if (!$fertig && time() - (int)$w['zeit'] < self::EINSPRUNG_WARTEN) return null;
        $this->db->query('DELETE FROM settings WHERE key=?', [$ablage]);
        if (!$fertig) return ['fehler' => self::GRUND['dauer']];
        if (($s['ok'] ?? false) === true) return ['marke' => (string)$w['marke']];
        $f = is_string($s['fehler'] ?? null) ? $s['fehler'] : '';
        if ($f === 'server-alt') return ['fehler' => 'Der Lizenzserver kann die automatische Anmeldung noch nicht.'];
        return ['fehler' => $f === 'text' ? mb_substr(is_string($s['text'] ?? null) ? $s['text'] : '', 0, 200) : (self::GRUND[$f] ?? self::GRUND['antwort'])];
    }

    // ---- Überblick
    /** Offener Punkt der Einrichtung: nur wenn die Praxis etwas tun muss, sonst ''. */
    public function offen(): string {
        $s = $this->stand();
        if ($s['stand'] !== 'aktiv' || $this->mitLizenz()) return '';
        if (!$s['darf']) return 'Bitte bestätigen Sie Ihre Angaben. Bis dahin gibt es keine neuen Fassungen von Zuordnung und Zusatzinhalten. Was geladen ist, läuft weiter';
        return $s['faellig'] <= time() ? 'Bitte bestätigen, dass Ihre Angaben noch stimmen. Es ist ein Klick' : '';
    }

    // ---- Karte
    /** @param array{praxis:string,anschrift:string} $vor aus den Praxisdaten @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) */
    public function html(array $vor, \Closure $felder, bool $vonHand): string {
        if (!$this->lizenz->aktiv()) return '';      // ohne Lizenzserver gibt es nichts anzufragen
        $s = $this->stand(); $lauf = $this->auftragStand(); $wartet = $lauf === 'laeuft'; $lizenz = $this->mitLizenz();
        $letzte = self::datei('freischaltung-stand.json')['auftrag'] ?? [];
        $ich = json_decode((string)$this->db->setting('freischaltung.auftrag'), true)['id'] ?? '';
        // Eigene Angaben verschwinden erst, wenn der Lizenzserver das Löschen bestätigt hat
        if ($s['stand'] === 'keine' && $s['fehler'] === '' && ($letzte['art'] ?? '') === 'loeschen' && ($letzte['id'] ?? null) === $ich && $this->alleAngaben()) $this->db->query('DELETE FROM settings WHERE key=?', ['freischaltung.angaben']);
        $alle = $this->alleAngaben(); $a = $alle ? end($alle) : [];      // $a: zuletzt eingetippt, fürs Formular
        $frei = $s['stand'] === 'aktiv'; $jetzt = time(); $codeAus = $s['code_bis'] < $jetzt;
        $gilt = $alle[$s['angaben']] ?? []; $neu = $alle[$s['neu_angaben']] ?? [];
        $form = static fn(string $aktion, string $innen, string $klasse = ' class="inline"'): string => '<form method="post" action="' . self::PFAD . '"' . $klasse . '>' . $felder($aktion) . $innen . '</form>';
        $aus = $wartet ? ' disabled' : ''; $tag = static fn(int $z): string => date('d.m.Y', $z);
        V::$status[self::TITEL] = match (true) {
            $frei && $lizenz => [true, 'aktiv', ''], $frei && !$s['darf'] => [false, '', 'bitte bestätigen'], $frei && $s['faellig'] <= $jetzt => [false, '', 'bitte bestätigen'], $frei => [true, 'aktiv', ''],
            $s['stand'] === 'offen' => [false, '', 'wartet auf Freischaltung'], $s['stand'] === 'code' => [false, '', $codeAus ? 'Code gilt nicht mehr' : 'Code eingeben'], $s['stand'] === 'keine' && $lizenz => [true, 'mit Lizenz', ''],
            $s['stand'] === 'abgelehnt' => [false, '', 'abgelehnt'], $s['stand'] === 'beendet' => [false, '', 'beendet'], default => [false, '', 'noch nicht angefragt'],
        };
        $o = '<h2>' . self::TITEL . '</h2>';
        // Meldungen gehören zum letzten Klick
        if ($wartet) $o .= '<p role="status">Praxisherz fragt beim Hersteller nach …</p>';
        elseif ($lauf === 'dauer') $o .= '<p class="error" role="alert">' . self::GRUND['dauer'] . '</p>';
        elseif ($s['fehler'] !== '') $o .= '<p class="error" role="alert">' . ($s['fehler'] === 'text' ? V::h($s['text']) : self::GRUND[$s['fehler']]) . '</p>';

        $codefeld = $form('code', '<label>Code aus der E-Mail<input name="code" required autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" placeholder="K7PM-4XRT-9HDW"></label>'
            . ($vonHand && !$s['darf'] ? '<p class="muted">Danach gilt die Zuordnung vom Hersteller, nicht mehr Ihre hochgeladene Datei.</p>' : '') . '<button class="primary"' . $aus . '>Laden</button>', ' class="box"');
        $nachsehen = $form('stand', '<button class="secondary"' . $aus . '>Nachsehen</button>');
        $weg = static fn(string $frage, string $knopf): string => $form('loeschen', '<button class="secondary" data-loeschen="' . $frage . '"' . $aus . '>' . $knopf . '</button>');

        $verbraucht = ($s['code_bis'] ? 'Der Code ist am ' . $tag($s['code_bis']) . ' abgelaufen.' : 'Der Code ist gesperrt, weil er zu oft falsch eingegeben wurde.') . ' Fragen Sie hier noch einmal an. Der Hersteller schickt Ihnen dann einen neuen.';
        $neuerCode = fn(): string => $this->formular($a, $vor, $form, $aus, 'Neuen Code anfragen');
        if ($s['stand'] === 'offen' || $s['stand'] === 'code') {
            $alt = $s['stand'] === 'code' && $codeAus;
            $o .= $s['stand'] === 'offen' ? '<p>Ihre Anfrage ist angekommen. Der Hersteller prüft sie persönlich und schickt den Code an Ihre E-Mail-Adresse.</p>'
                : ($alt ? '<div class="notice warn" role="note">' . $verbraucht . '</div>'
                    : '<p>Ihre Praxis ist freigeschaltet. Der Code steht in der E-Mail an Ihre Praxis und gilt bis ' . $tag($s['code_bis']) . '. Nichts da? Bitte auch im Spam-Ordner nachsehen.</p>');
            $o .= ($alt ? '' : $codefeld) . $this->angabenHtml($gilt) . ($alt ? $neuerCode() : '') . '<div class="row-buttons">' . $nachsehen . $weg('Anfrage zurückziehen?', 'Zurückziehen und Angaben löschen') . '</div>';
            if ($s['stand'] === 'code' && !$alt) $o .= '<details class="how"><summary>Die E-Mail kommt nicht an</summary><p>Stimmt die E-Mail-Adresse oben nicht? Dann berichtigen Sie sie hier und fragen Sie neu an. Der Hersteller prüft die Anfrage noch einmal, der alte Code gilt danach nicht mehr. Stimmt sie, warten Sie bitte einen Tag, bevor Sie einen neuen Code anfragen.</p>' . $neuerCode() . '</details>';
            if ($s['stand'] === 'offen') $o .= '<details class="how"><summary>Angaben ändern</summary>' . $this->formular($a, $vor, $form, $aus) . '</details>';
        } elseif ($frei) {
            $bald = $s['faellig'] - self::VORHER <= $jetzt;
            if ($lizenz && $s['faellig'] <= $jetzt) $o .= '<p>Bitte bestätigen Sie, dass Ihre Angaben noch stimmen. Neue Fassungen bekommen Sie mit Ihrer Lizenz auch ohne Bestätigung.</p>';
            elseif (!$s['darf']) $o .= '<div class="notice warn" role="note">Bitte bestätigen Sie Ihre Angaben. Bis dahin gibt es keine neuen Fassungen. Was geladen ist, läuft weiter.</div>';
            elseif ($s['faellig'] <= $jetzt) $o .= '<div class="notice warn" role="note">Bitte bestätigen Sie, dass Ihre Angaben noch stimmen. Ohne Bestätigung gibt es ab ' . $tag($s['frist_bis']) . ' keine neuen Fassungen. Was geladen ist, läuft weiter.</div>';
            else $o .= '<p>Ihre Praxis ist freigeschaltet. Neue Fassungen bekommen Sie ohne neuen Code. ' . ($s['faellig'] >= self::NIE ? 'Ihre Freischaltung gilt unbegrenzt.' : 'Ihre Angaben bestätigen Sie das nächste Mal zum ' . $tag($s['faellig']) . '.') . '</p>';
            $o .= $this->angabenHtml($gilt);
            if ($s['darf']) $o .= '<h3>Praxisherz Forum</h3><p>Beim ersten Mal melden Sie sich dort einmal mit Ihrer E-Mail-Adresse und einem Code an, ' . (($gilt['email'] ?? '') !== '' ? 'als Leitung mit <strong>' . V::h($gilt['email']) . '</strong>' : 'als Leitung mit der E-Mail-Adresse Ihrer Freischaltung') . '. Danach geht es auf Wunsch ohne Code, für jeden Benutzer in Praxisherz einzeln. Den Knopf hat jede Person unter Hilfe.</p>'
                . '<form method="post" action="/forum" target="_blank">' . $felder('forum') . '<button class="primary">Forum öffnen</button></form>';
            if ($bald) $o .= '<p>' . V::h(self::GEHOERT) . ' ' . V::h(self::MELDEN) . '</p>' . $form('bestaetigen', '<button class="primary"' . $aus . '>Alles stimmt noch</button>');
            if ($s['neu'] === 'offen') $o .= '<p><span class="tag warn">Geänderte Angaben werden geprüft</span> Bis dahin gilt Ihre bisherige Freischaltung.</p>' . $this->angabenHtml($neu, 'Neue Angaben') . '<div class="row-buttons">' . $nachsehen . '</div>';
            elseif ($s['neu'] === 'code') $o .= '<h3>Geänderte Angaben</h3>' . ($codeAus ? '<p>' . $verbraucht . ' Bis dahin gilt Ihre bisherige Freischaltung.</p>' . $this->angabenHtml($neu, 'Neue Angaben') . $neuerCode() . '<div class="row-buttons">' . $nachsehen . '</div>'
                : '<p>Der Code dafür steht in der E-Mail an Ihre Praxis und gilt bis ' . $tag($s['code_bis']) . '. Bis dahin gilt Ihre bisherige Freischaltung.</p>' . $this->angabenHtml($neu, 'Neue Angaben') . $codefeld);
            elseif ($s['neu'] === 'abgelehnt') $o .= '<div class="notice warn" role="note">Ihre geänderten Angaben wurden abgelehnt. Die Begründung steht in der E-Mail an Ihre Praxis. Ihre bisherige Freischaltung gilt weiter.</div>';
        } else {
            if ($s['stand'] === 'abgelehnt') $o .= '<div class="notice warn" role="note">Ihre Anfrage wurde abgelehnt. Die Begründung steht in der E-Mail an Ihre Praxis. Haben sich Ihre Angaben geändert, können Sie neu anfragen.</div>';
            if ($s['stand'] === 'beendet') $o .= '<div class="notice warn" role="note">Ihre Freischaltung ist beendet. Was geladen ist, bleibt und läuft weiter.' . ($lizenz ? '' : ' Neue Fassungen gibt es nicht mehr.') . '</div>';
            if ($lizenz) $o .= '<p>Mit Ihrer Lizenz bekommen Sie Zuordnung und Zusatzinhalte auch ohne Freischaltung. Sie müssen nichts anfragen.</p>';
            else $o .= '<p>Eine Freischaltung für alles: Zugang zum Praxisherz Forum, die Zuordnungsdatei für „Zahlen aus T2med“ und Zusatzinhalte. Das sind ' . self::ZUSATZ . ' Sie ist für Praxen in ärztlicher Hand oder kommunaler Trägerschaft. Alles andere läuft auch ohne.</p>'
                . '<ol class="steps"><li>Anfrage hier ausfüllen und senden.</li><li>Der Hersteller prüft sie persönlich und schickt einen Code an die E-Mail-Adresse der Praxis.</li><li>Den Code hier eintragen. Danach können Sie sich mit derselben E-Mail-Adresse im Forum anmelden.</li></ol>';
            $f = $this->formular($a, $vor, $form, $aus);
            $o .= $lizenz ? '<details class="how"><summary>Trotzdem anfragen</summary>' . $f . '</details>' : $f;
            if ($s['stand'] !== 'keine') $o .= '<div class="row-buttons">' . $weg('Angaben löschen?', 'Angaben beim Hersteller löschen') . '</div>';
        }
        if ($s['darf'] || $lizenz || (self::datei('regelpakete-stand.json')['geladen'] ?? null)) $o .= $this->zusatzHtml($form, $aus, $s['darf'] || $lizenz);
        if ($frei) $o .= ($s['neu'] === 'code' && $codeAus ? '' : '<details class="how"><summary>Angaben haben sich geändert</summary><p>Der Hersteller prüft sie neu. Bis dahin gilt Ihre bisherige Freischaltung.' . ($s['neu'] === 'code' ? ' Der Code, der schon unterwegs ist, gilt danach nicht mehr.' : '') . '</p>' . $this->formular($a, $vor, $form, $aus) . '</details>')
            . '<div class="row-buttons">' . $weg('Freischaltung löschen?', 'Freischaltung und Angaben löschen') . '</div><p class="muted">' . ($lizenz ? 'Neue Fassungen bekommen Sie danach weiter mit Ihrer Lizenz.' : 'Danach gibt es keine neuen Fassungen. Was geladen ist, läuft weiter.') . '</p>';
        return $o;
    }

    private function angabenHtml(array $a, string $titel = 'Ihre Angaben'): string {
        if (!$a) return '';
        $z = array_map(V::h(...), array_filter([$a['praxis'] ?? '', $a['anschrift'] ?? '', implode(', ', array_filter([$a['name'] ?? '', $a['aufgabe'] ?? ''])), $a['email'] ?? '', $a['internet'] ?? ''], static fn(string $x): bool => $x !== ''));
        return '<p class="muted">' . $titel . ': ' . implode(' · ', $z) . '</p>';
    }

    /** Die beiden Haken sind immer leer: Bestätigt wird jedes Mal neu. */
    private function formular(array $a, array $vor, \Closure $form, string $aus, string $knopf = 'Anfrage senden'): string {
        $typ = ['email' => 'email']; $auto = ['name' => 'name', 'aufgabe' => 'organization-title', 'email' => 'email']; $feld = [];
        foreach (self::FELDER as $k => [$titel, $max]) $feld[$k] = V::input($k, $titel, $typ[$k] ?? 'text', mb_substr($a[$k] ?? $vor[$k] ?? '', 0, $max), 'maxlength="' . $max . '"' . ($k === 'internet' ? ' placeholder="example.org"' : ' required') . ' autocomplete="' . ($auto[$k] ?? 'off') . '"');
        return $form('anfrage', $feld['praxis'] . $feld['anschrift'] . '<div class="form-zwei">' . $feld['name'] . $feld['aufgabe'] . $feld['email'] . $feld['internet'] . '</div>'
            . '<label class="check"><input type="checkbox" name="gehoert" value="1" required> <span>' . V::h(self::GEHOERT) . '</span></label><label class="check"><input type="checkbox" name="melden" value="1" required> <span>' . V::h(self::MELDEN) . '</span></label>'
            . '<p class="muted">Diese Angaben gehen an den Hersteller von Praxisherz. Er prüft damit Ihre Anfrage und schickt Ihnen den Code. Abgelehnte Anfragen und beendete Freischaltungen löscht er nach 90 Tagen, nie bearbeitete Anfragen nach 180 Tagen. Benutzen Sie den Code nicht, löscht er Ihre Angaben 30 Tage nach dessen Ablauf. Sie können Ihre Angaben jederzeit hier löschen. Mit der Freischaltung können Sie auch das Forum auf praxisherz.de nutzen; dafür verwendet er Praxisname und E-Mail-Adresse. Ein Konto dort entsteht erst, wenn Sie sich anmelden. Patientendaten werden nie übertragen.</p>'
            . '<button class="primary"' . $aus . '>' . $knopf . '</button>', ' class="box wide"');
    }

    /** Alles, was über die Freischaltung nachkommt, mit einem Knopf: Regelpakete für die Auswertung, Scores und Bögen für den Fragebogen */
    private function zusatzHtml(\Closure $form, string $aus, bool $darf): string {
        $s = self::datei('regelpakete-stand.json'); $g = is_array($s['geladen'] ?? null) ? $s['geladen'] : null; $f = is_string($s['fehler'] ?? null) ? $s['fehler'] : ''; $neu = ($s['neu'] ?? false) === true; $land = $this->land();
        $anders = $land !== '' && isset($g['land']) && $g['land'] !== $land; $neu = $neu || $anders;      // der tägliche Lauf kennt das Land nicht
        $n = static fn(int $z): string => $z === 1 ? 'eine Datei' : $z . ' Dateien'; $w = (int)($g['wartet'] ?? 0); $x = (int)($g['abgelehnt'] ?? 0);
        $o = '<h3 id="zusatzinhalte">Zusatzinhalte</h3><p>' . self::ZUSATZ . '</p><p>' . ($g === null ? 'Noch nicht geladen. Es gilt, was mit den Modulen kam.' : 'Zuletzt geladen am ' . V::h(V::date((int)($g['zeit'] ?? 0))) . ', ' . $n((int)($g['anzahl'] ?? 0) + (int)($g['zusatz'] ?? 0)) . '. Die Module prüfen jede Datei noch einmal. Passt eine nicht, gilt weiter, was vorher galt.') . '</p>';
        if ($w) $o .= '<p class="muted">' . ucfirst($n($w)) . ($w === 1 ? ' braucht' : ' brauchen') . ' eine neuere Version der Auswertung. Bitte zuerst das Modul aktualisieren, dann noch einmal laden.</p>';
        if ($x) $o .= '<p class="error" role="alert">' . ucfirst($n($x)) . ($x === 1 ? ' war' : ' waren') . ' fehlerhaft und wurde' . ($x === 1 ? '' : 'n') . ' nicht übernommen. Dafür gilt, was vorher galt.</p>';
        if ($f === 'keine') $o .= '<p class="muted">Beim Hersteller liegen gerade keine Zusatzinhalte.</p>';
        elseif ($f === 'lizenz' && $g !== null) $o .= '<p class="muted">' . self::NUR_MIT . '</p>';      // kein Fehler: Es läuft ja weiter
        elseif ($f !== '') $o .= '<p class="error" role="alert">' . (self::GRUND_REGELN[$f] ?? self::GRUND[$f] ?? self::GRUND['antwort']) . '</p>';
        elseif ($anders) $o .= '<p>Ihr Bundesland ist jetzt ' . V::h(Feiertage::LAENDER[$land]) . '. Bitte laden Sie die Zusatzinhalte dafür.</p>';
        elseif ($neu && $g !== null) $o .= '<p><span class="tag warn">Neue Fassung verfügbar</span></p>';
        elseif ($g !== null && (int)($s['geprueft'] ?? 0) > 0) $o .= '<p class="muted">Aktuell, nachgesehen am ' . V::h(V::date((int)$s['geprueft'])) . '.</p>';
        return $o . ($darf ? '<div class="row-buttons">' . ($neu || $g === null ? $form('regeln-laden', '<button class="primary"' . $aus . '>Zusatzinhalte laden</button>') : $form('regeln-stand', '<button class="secondary"' . $aus . '>Nach neuen Zusatzinhalten sehen</button>')) . '</div>' : '');
    }
}
