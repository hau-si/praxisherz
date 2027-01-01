<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Freischaltungen für Zuordnungsdatei und Regelpakete (docs/LIZENZ.md): Eine Praxis fragt an, der Herausgeber prüft und schaltet frei, die Praxis löst den Code ein.
 *
 *   offen ─ freischalten ─▶ code ─ Code richtig ─▶ aktiv ─ beenden ─▶ beendet
 *     └──── ablehnen ─▶ abgelehnt    (code ─ neuer Code ─▶ code; code ─ Praxis fragt neu an ─▶ offen)
 *
 * Der Praxisserver weist sich mit einem zufälligen Zugangswert aus, der schon bei der Anfrage mitkommt. Gespeichert ist davon nur der Prüfwert, ebenso vom Code.
 * Der Code allein nützt deshalb niemandem. „Code abgelaufen“ und „ruht“ werden gerechnet, nie gespeichert. Aufgeräumt und erinnert wird nebenbei bei jeder Anfrage,
 * der Webspace braucht keinen Zeitdienst.
 */
final class Freischaltungen {
    public const FORMAT = 'praxisherz-freischaltung-1';
    public const ZWECK = 'freischaltung';
    /** Nummer des Wortlauts der beiden Haken. Ändert sich der Wortlaut, hier weiterzählen. */
    public const ERKLAERUNG = 1;
    public const FELDER = ['praxis' => ['Praxis', 120], 'anschrift' => ['Anschrift', 200], 'name' => ['Ihr Name', 100], 'aufgabe' => ['Ihre Aufgabe', 80], 'email' => ['E-Mail', 200], 'internet' => ['Internetseite', 200]];
    public const NOTIZ_MAX = 500;
    public const VERSUCHE = 5;
    public const OFFEN_MAX = 200;
    private const TAG = 86400;
    private const CODE_TAGE = 14, JAHR = 365, FRIST = 60, ERINNERN = 14;
    /** Nach so vielen Jahren soll eine Praxis ihre Angaben neu bestätigen. 0 = nie. Einstellbar in der Verwaltung, gilt für alle. */
    public const ABSTAENDE = [1, 2, 3, 5, 10, 0];
    public const ABSTAND = 3;
    /** „Nie“ als Zeitpunkt (1. Januar 2100). Nie 0 senden: Ältere Fassungen der Basis hielten die Bestätigung dann für überfällig. */
    public const NIE = 4102444800;
    /** So viele Tage darf eine Freischaltung ruhen, dann endet sie von selbst */
    public const RUHEN = 365;
    /** Löschen nach Tagen, gezählt ab dem letzten Wechsel des Stands (beim Code ab seinem Ablauf) */
    public const LOESCHEN = ['offen' => 180, 'code' => 30, 'abgelehnt' => 90, 'beendet' => 90];
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const ANGABEN = 'praxis, anschrift, name, aufgabe, email, internet, erklaerung, impressum, gesellschafter, notiz, kennung';
    private \PDO $db;

    public function __construct(string $datei, private string $salz) {
        $this->db = Lizenzen::verbindung($datei);
        $this->db->exec('PRAGMA secure_delete=ON');      // gelöschte Angaben stehen nicht mehr in der Datei
        $this->db->exec("CREATE TABLE IF NOT EXISTS freischaltungen (nr INTEGER PRIMARY KEY AUTOINCREMENT, zugang TEXT NOT NULL, server TEXT NOT NULL, stand TEXT NOT NULL,
            praxis TEXT NOT NULL, anschrift TEXT NOT NULL, name TEXT NOT NULL, aufgabe TEXT NOT NULL, email TEXT NOT NULL, internet TEXT NOT NULL DEFAULT '', erklaerung INTEGER NOT NULL,
            angefragt INTEGER NOT NULL, geaendert INTEGER NOT NULL, seit INTEGER NOT NULL DEFAULT 0, bestaetigt INTEGER NOT NULL DEFAULT 0, frist_ab INTEGER NOT NULL DEFAULT 0, erinnert INTEGER NOT NULL DEFAULT 0,
            code TEXT NOT NULL DEFAULT '', code_bis INTEGER NOT NULL DEFAULT 0, versuche INTEGER NOT NULL DEFAULT 0,
            impressum INTEGER NOT NULL DEFAULT 0, gesellschafter INTEGER NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT '', gemeldet INTEGER NOT NULL DEFAULT 0,
            kennung TEXT NOT NULL DEFAULT '', post_ab INTEGER NOT NULL DEFAULT 0)");
        $this->db->exec('CREATE TABLE IF NOT EXISTS werte (schluessel TEXT PRIMARY KEY, wert TEXT NOT NULL)');      // wie in Lizenzen; das Forum öffnet nur diese Klasse
        $this->db->exec("CREATE UNIQUE INDEX IF NOT EXISTS frei_laufend ON freischaltungen (zugang) WHERE stand IN ('offen','code')");
        $this->db->exec("CREATE UNIQUE INDEX IF NOT EXISTS frei_aktiv ON freischaltungen (zugang) WHERE stand='aktiv'");
    }

    // ---- Lesestelle für das Forum (praxisherz.de/forum auf demselben Webspace; bindet nur Lizenzen.php und diese Datei ein). Bewusst ohne Adresse im Internet.

    /** Alle freigeschalteten Praxen. Die Nummer bleibt gleich, auch wenn die Praxis ihre Angaben ändert. „ruht“: Die Bestätigung der Angaben fehlt; ob das im Forum zählt, entscheidet das Forum.
     *  @return list<array{nr:int,praxis:string,email:string,seit:int,ruht:bool}> */
    public function aktive(): array { return array_map($this->fuerForum(...), $this->db->query("SELECT * FROM freischaltungen WHERE stand='aktiv' ORDER BY nr")->fetchAll()); }

    /** @return array{nr:int,praxis:string,email:string,seit:int,ruht:bool}|null */
    public function aktiv(int $nr): ?array {
        $z = $this->eine($nr);
        return $z && $z['stand'] === 'aktiv' ? $this->fuerForum($z) : null;
    }

    private function fuerForum(array $z): array { return ['nr' => (int)$z['nr'], 'praxis' => $z['praxis'], 'email' => $z['email'], 'seit' => (int)$z['seit'], 'ruht' => $this->ruht($z)]; }

    // ---- Anfragen der Praxisserver

    /** Prüfwert des Zugangswerts */
    public static function zugang(string $wert): string { return preg_match('/^[0-9a-f]{64}$/D', $wert) ? hash('sha256', 'praxisherz-freischaltung:' . $wert) : ''; }

    /** Angaben aus dem Formular prüfen. @return array<string,string> @throws Fehler 422 */
    public static function pruefen(mixed $a): array {
        if (!is_array($a)) throw new Fehler('Die Angaben fehlen.', 422);
        $aus = [];
        foreach (self::FELDER as $k => [$titel, $max]) {
            $w = $a[$k] ?? '';
            if (!is_string($w)) throw new Fehler("Bitte „{$titel}“ prüfen.", 422);
            $w = trim((string)preg_replace('/\p{Zs}+/u', ' ', $w));
            // Steuerzeichen, Zeilenumbrüche und unsichtbare Zeichen: Sie könnten in E-Mails und auf der Seite etwas vortäuschen
            if (preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $w) !== 0) throw new Fehler("In „{$titel}“ stehen Zeichen, die nicht erlaubt sind. Bitte neu eintippen.", 422);
            if (mb_strlen($w) > $max) throw new Fehler("„{$titel}“ ist zu lang (höchstens $max Zeichen).", 422);
            if ($w === '' && $k !== 'internet') throw new Fehler("Bitte „{$titel}“ ausfüllen.", 422);
            // Die Angaben stehen in der E-Mail an den Herausgeber: Ein Link darin sähe dort aus wie der echte zur Verwaltung
            if ($k !== 'internet' && $k !== 'email' && preg_match('~://|\bwww\.~i', $w) !== 0) throw new Fehler("In „{$titel}“ bitte keine Internetadresse. Dafür gibt es ein eigenes Feld.", 422);
            $aus[$k] = $w;
        }
        if (!Post::adresse($aus['email'])) throw new Fehler('Die E-Mail-Adresse stimmt nicht. Bitte prüfen.', 422);
        if ($aus['internet'] !== '') {
            if (!preg_match('~^https?://~i', $aus['internet'])) $aus['internet'] = 'https://' . $aus['internet'];
            if (mb_strlen($aus['internet']) > self::FELDER['internet'][1] || !preg_match('~^https?://[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)+(:\d{1,5})?([/?#][^\s<>"\'\\\\]*)?$~iuD', $aus['internet'])) throw new Fehler('Die Internetseite stimmt nicht. Bitte prüfen, zum Beispiel example.org.', 422);
        }
        if (($a['gehoert'] ?? null) !== true || ($a['melden'] ?? null) !== true) throw new Fehler('Bitte beide Punkte bestätigen.', 422);
        return $aus;
    }

    /** Läuft schon eine Anfrage dieses Zugangs? Sie wird dann nur überschrieben. */
    public function laeuft(string $zugang): bool { return $this->zeile($zugang, "stand IN ('offen','code')") !== null; }

    /**
     * Neue Anfrage; eine laufende desselben Zugangs wird ersetzt. Ist der Code schon verschickt, gilt er danach nicht mehr, und der Herausgeber prüft neu. Nur wer mit denselben Angaben
     * gleich noch einmal anfragt, behält seinen Code. Ob Praxis oder E-Mail schon bekannt sind, erfährt nur der Herausgeber.
     * $kennung: Zufallswert des Praxisservers, an dem er wiedererkennt, welche Angaben gelten (auskunft). @return int Nummer @throws Fehler
     */
    public function anfragen(string $zugang, string $server, array $angaben, string $kennung): int {
        $nr = 0;
        $this->schreibend(function () use ($zugang, $server, $angaben, $kennung, &$nr): void {
            $jetzt = time();
            if ($alt = $this->zeile($zugang, "stand IN ('offen','code')")) {
                // Geänderte Angaben: Die Haken des Herausgebers gelten nicht mehr
                $gleich = self::merkmal($alt) === self::merkmal($angaben);
                if ($alt['stand'] === 'code' && $gleich && self::codeGilt($alt) && (int)$alt['geaendert'] > $jetzt - self::TAG)
                    throw new Fehler('Der Code ist schon unterwegs. Bitte sehen Sie in Ihre E-Mails, auch im Spam-Ordner. Fehlt er morgen noch, fragen Sie bitte noch einmal an.', 409);
                $this->db->prepare('UPDATE freischaltungen SET server=?, praxis=?, anschrift=?, name=?, aufgabe=?, email=?, internet=?, erklaerung=?, angefragt=?, geaendert=?, kennung=?' . ($gleich ? '' : ', impressum=0, gesellschafter=0')
                    . ($alt['stand'] === 'code' ? ", stand='offen', code='', code_bis=0, versuche=0, gemeldet=0, post_ab=0" : '') . ' WHERE nr=?')
                    ->execute([$server, ...array_values($angaben), self::ERKLAERUNG, $jetzt, $jetzt, $kennung, $nr = (int)$alt['nr']]);
                return;
            }
            if ((int)$this->db->query("SELECT COUNT(*) FROM freischaltungen WHERE stand='offen'")->fetchColumn() >= self::OFFEN_MAX) throw new Fehler('Gerade liegen sehr viele Anfragen vor. Bitte in einigen Tagen erneut versuchen.', 429);
            $this->db->prepare("INSERT INTO freischaltungen (zugang, server, stand, praxis, anschrift, name, aufgabe, email, internet, erklaerung, angefragt, geaendert, kennung) VALUES (?,?,'offen',?,?,?,?,?,?,?,?,?,?)")
                ->execute([$zugang, $server, ...array_values($angaben), self::ERKLAERUNG, $jetzt, $jetzt, $kennung]);
            $nr = (int)$this->db->lastInsertId();
        });
        return $nr;
    }

    /**
     * Code einlösen. Falsch, abgelaufen, verbraucht und unbekannt ergeben dieselbe Meldung. Hat die Praxis schon eine Freischaltung, übernimmt diese die neuen Angaben
     * und behält ihre Nummer. @return int Nummer der Freischaltung @throws Fehler 422
     */
    public function einloesen(string $zugang, string $server, string $code): int {
        $nein = new Fehler('Der Code stimmt nicht oder gilt nicht mehr. Nach ' . self::VERSUCHE . ' falschen Versuchen brauchen Sie einen neuen Code.', 422);
        $code = strtoupper((string)preg_replace('/[\s\p{Pd}]+/u', '', $code));
        $z = $this->zeile($zugang, "stand='code' AND server=?", [$server]);
        if (!$z || !preg_match('/^[A-HJ-NP-Z2-9]{12}$/D', $code)) throw $nein;
        // Erst zählen, dann vergleichen: Gleichzeitige Versuche zählen einzeln
        $q = $this->db->prepare("UPDATE freischaltungen SET versuche=versuche+1 WHERE nr=? AND stand='code' AND versuche<" . self::VERSUCHE . ' AND code_bis>=CAST(? AS INTEGER)');
        $q->execute([$z['nr'], time()]);
        if ($q->rowCount() !== 1 || !hash_equals($z['code'], $this->codeWert((int)$z['nr'], $code))) throw $nein;
        $nr = 0;
        $this->schreibend(function () use ($z, $nein, &$nr): void {
            $jetzt = time();
            $nr = (int)$z['nr'];
            $q = $this->db->prepare("SELECT 1 FROM freischaltungen WHERE nr=? AND stand='code' AND code=?");
            $q->execute([$nr, $z['code']]);
            if (!$q->fetch()) throw $nein;
            if ($alt = $this->zeile($z['zugang'], "stand='aktiv'")) {
                if ($z['notiz'] === '') $z['notiz'] = $alt['notiz'];
                $this->db->prepare('DELETE FROM freischaltungen WHERE nr=?')->execute([$nr]);
                $this->db->prepare('UPDATE freischaltungen SET server=?, geaendert=?, bestaetigt=?, frist_ab=0, erinnert=0, post_ab=0, ' . str_replace(', ', '=?, ', self::ANGABEN) . '=? WHERE nr=?')
                    ->execute([$z['server'], $jetzt, $jetzt, ...array_map(static fn(string $k): mixed => $z[$k], explode(', ', self::ANGABEN)), $alt['nr']]);
                $nr = (int)$alt['nr'];
                return;
            }
            $this->db->prepare("UPDATE freischaltungen SET stand='aktiv', geaendert=?, seit=?, bestaetigt=?, code='', code_bis=0, versuche=0, post_ab=0 WHERE nr=?")->execute([$jetzt, $jetzt, $jetzt, $nr]);
        });
        return $nr;
    }

    /** Die Praxis bestätigt ihre Angaben. @return int Nummer @throws Fehler 422 */
    public function bestaetigen(string $zugang, string $server): int {
        $z = $this->zeile($zugang, "stand='aktiv' AND server=?", [$server]) ?? throw new Fehler('Gerade gibt es nichts zu bestätigen.', 422);
        $this->db->prepare("UPDATE freischaltungen SET bestaetigt=?, frist_ab=0, erinnert=0, post_ab=0 WHERE nr=? AND stand='aktiv'")->execute([time(), $z['nr']]);
        return (int)$z['nr'];
    }

    /** Die Praxis löscht alles, was zu ihrem Zugang gespeichert ist. @return list<int> gelöschte Nummern */
    public function vergessen(string $zugang): array {
        $q = $this->db->prepare('SELECT nr FROM freischaltungen WHERE zugang=? ORDER BY nr');
        $q->execute([$zugang]);
        $nr = array_map(intval(...), $q->fetchAll(\PDO::FETCH_COLUMN));
        $this->db->prepare('DELETE FROM freischaltungen WHERE zugang=?')->execute([$zugang]);
        return $nr;
    }

    /**
     * Was der Praxisserver über seinen eigenen Zugang erfährt. Nie Angaben, Nummer, Notiz oder Begründung. „angaben“ und „neu_angaben“ sind nur die Kennungen, die er selbst mitgeschickt hat.
     * code_bis 0 bei Stand „code“: Der Code ist gesperrt.
     */
    public function auskunft(string $zugang, string $server): array {
        $q = $this->db->prepare('SELECT * FROM freischaltungen WHERE zugang=? AND server=? ORDER BY nr DESC');
        $q->execute([$zugang, $server]);
        $alle = $q->fetchAll();
        $aktiv = array_values(array_filter($alle, static fn(array $z): bool => $z['stand'] === 'aktiv'))[0] ?? null;
        $neu = $aktiv ? array_values(array_filter($alle, static fn(array $z): bool => $z['nr'] > $aktiv['nr'] && $z['stand'] !== 'beendet' && ($z['stand'] !== 'abgelehnt' || (int)$z['geaendert'] > (int)$aktiv['geaendert'])))[0] ?? null : null;
        // Ohne aktive zählt, was gerade läuft, sonst der letzte Wechsel: Wird eine Freischaltung nach einer abgelehnten Änderung beendet, ist sie „beendet“
        $rang = static fn(array $z): array => [in_array($z['stand'], ['offen', 'code'], true), (int)$z['geaendert'], (int)$z['nr']];
        usort($alle, static fn(array $x, array $y): int => $rang($y) <=> $rang($x));
        $z = $aktiv ?? $alle[0] ?? null;
        $laeuft = $neu ?? $z;
        return ['stand' => $z['stand'] ?? 'keine', 'neu' => $neu['stand'] ?? '', 'angaben' => $z['kennung'] ?? '', 'neu_angaben' => $neu['kennung'] ?? '',
            'code_bis' => ($laeuft['stand'] ?? '') === 'code' && (int)$laeuft['versuche'] < self::VERSUCHE ? (int)$laeuft['code_bis'] : 0,
            'faellig' => $aktiv ? $this->faellig($aktiv) : 0, 'frist_bis' => $aktiv ? $this->fristBis($aktiv) : 0, 'darf' => $aktiv !== null && !$this->ruht($aktiv)];
    }

    /** Nummer der Freischaltung, die gerade Dateien bekommt, sonst 0. Nur für Zugang::fuer(). */
    public function berechtigt(string $zugang, string $server): int {
        if ($zugang === '') return 0;
        $this->fristen();
        $z = $this->zeile($zugang, "stand='aktiv' AND server=?", [$server]);
        return $z && !$this->ruht($z) ? (int)$z['nr'] : 0;
    }

    /** Nummer der aktiven Freischaltung dieses Servers, auch wenn sie ruht (ob das im Forum zählt, entscheidet das Forum), sonst 0. Für den Einsprung ins Forum. */
    public function aktivNr(string $zugang, string $server): int {
        if ($zugang === '') return 0;
        $z = $this->zeile($zugang, "stand='aktiv' AND server=?", [$server]);
        return $z ? (int)$z['nr'] : 0;
    }

    // ---- Verwaltung

    public function eine(int $nr): ?array {
        $q = $this->db->prepare('SELECT * FROM freischaltungen WHERE nr=?');
        $q->execute([$nr]);
        $z = $q->fetch() ?: null;
        $q->closeCursor();
        return $z;
    }

    public function liste(): array { return $this->db->query('SELECT * FROM freischaltungen ORDER BY geaendert DESC, nr DESC')->fetchAll(); }

    public function offene(): int { return (int)$this->db->query("SELECT COUNT(*) FROM freischaltungen WHERE stand='offen'")->fetchColumn(); }

    /** Kennzeichen der Angaben: Freigeschaltet wird nur, was der Herausgeber gerade gesehen hat. */
    public static function merkmal(array $z): string { return hash('sha256', json_encode(array_map(static fn(string $k): string => (string)$z[$k], array_keys(self::FELDER)), JSON_THROW_ON_ERROR)); }

    /** Die Notiz gilt immer, die Haken nur für die Angaben, die der Herausgeber gerade gesehen hat. @throws Fehler */
    public function merken(int $nr, string $merkmal, bool $impressum, bool $gesellschafter, string $notiz): void {
        $this->db->prepare('UPDATE freischaltungen SET notiz=? WHERE nr=?')->execute([mb_substr(trim($notiz), 0, self::NOTIZ_MAX), $nr]);
        $z = $this->gesehen($nr, $merkmal, ' Die Haken sind deshalb nicht gemerkt, die Notiz schon.');
        $q = $this->db->prepare('UPDATE freischaltungen SET impressum=?, gesellschafter=? WHERE nr=?' . self::GLEICH);
        $q->execute([(int)$impressum, (int)$gesellschafter, $nr, ...self::werte($z)]);
        if ($q->rowCount() !== 1) throw new Fehler('Gerade hat sich etwas geändert. Bitte noch einmal ansehen.');
    }

    /** Die Zeile, wenn sie noch so aussieht wie beim Herausgeber auf der Seite. @throws Fehler */
    private function gesehen(int $nr, string $merkmal, string $dazu = ''): array {
        $z = $this->eine($nr) ?? throw new Fehler('Diese Anfrage gibt es nicht mehr.');
        if (!hash_equals(self::merkmal($z), $merkmal)) throw new Fehler('Die Praxis hat ihre Angaben gerade geändert. Bitte noch einmal ansehen.' . $dazu);
        return $z;
    }

    /** Bedingung und Werte für „die Angaben sind noch dieselben“, auch wenn die Praxis sie genau jetzt ändert */
    private const GLEICH = ' AND praxis=? AND anschrift=? AND name=? AND aufgabe=? AND email=? AND internet=?';
    private static function werte(array $z): array { return array_map(static fn(string $k): string => $z[$k], array_keys(self::FELDER)); }

    /** Freischalten oder einen neuen Code schicken. $schicken(Zeile, Code, gültig bis) verschickt ihn; scheitert das, bleibt alles, wie es war. @throws Fehler */
    public function codeSchicken(int $nr, string $merkmal, \Closure $schicken): void {
        $alt = $this->eine($nr);
        if (!$alt || !in_array($alt['stand'], ['offen', 'code'], true)) throw new Fehler('Diese Anfrage ist nicht mehr offen.');
        $this->gesehen($nr, $merkmal);
        $code = '';
        for ($i = 0; $i < 12; $i++) $code .= self::ALPHABET[random_int(0, 31)];
        $jetzt = time(); $bis = $jetzt + self::CODE_TAGE * self::TAG; $wert = $this->codeWert($nr, $code);
        // Der alte Code und die Angaben gehören zur Bedingung: Hat sich inzwischen etwas geändert, gilt der Klick nicht
        $q = $this->db->prepare("UPDATE freischaltungen SET stand='code', geaendert=?, code=?, code_bis=?, versuche=0 WHERE nr=? AND stand=? AND code=?" . self::GLEICH);
        $q->execute([$jetzt, $wert, $bis, $nr, $alt['stand'], $alt['code'], ...self::werte($alt)]);
        if ($q->rowCount() !== 1) throw new Fehler('Gerade hat sich etwas geändert. Bitte noch einmal ansehen.');
        try {
            $schicken($alt, implode('-', str_split($code, 4)), $bis);
        } catch (\Throwable $e) {
            $this->db->prepare("UPDATE freischaltungen SET stand=?, geaendert=?, code=?, code_bis=?, versuche=? WHERE nr=? AND stand='code' AND code=?")
                ->execute([$alt['stand'], $alt['geaendert'], $alt['code'], $alt['code_bis'], $alt['versuche'], $nr, $wert]);
            throw $e;
        }
    }

    /** Ablehnen. Die Begründung wird nur verschickt, nie gespeichert. @throws Fehler */
    public function ablehnen(int $nr, string $merkmal, \Closure $schicken): void {
        $alt = $this->gesehen($nr, $merkmal);
        if (!$this->wechseln($nr, 'offen', 'abgelehnt', $alt)) throw new Fehler('Diese Anfrage ist nicht mehr offen.');
        try {
            $schicken($alt);
        } catch (\Throwable $e) {
            // Hat die Praxis in der Zwischenzeit neu angefragt, bleibt es beim Ablehnen dieser Anfrage
            try { $this->db->prepare("UPDATE freischaltungen SET stand='offen', geaendert=? WHERE nr=? AND stand='abgelehnt'")->execute([$alt['geaendert'], $nr]); } catch (\PDOException) {}
            throw $e;
        }
    }

    /** Zugang beenden, auch bevor der Code benutzt ist. Was die Praxis geladen hat, bleibt bei ihr. @return array die Zeile davor @throws Fehler */
    public function beenden(int $nr): array {
        $z = $this->eine($nr);
        if (!$z || !in_array($z['stand'], ['aktiv', 'code'], true) || !$this->wechseln($nr, $z['stand'], 'beendet')) throw new Fehler('Diese Freischaltung läuft nicht mehr.');
        // Ein Code für geänderte Angaben, der noch unterwegs ist, würde sie sonst wieder öffnen
        if ($z['stand'] === 'aktiv' && $code = $this->zeile($z['zugang'], "stand='code'")) $this->wechseln((int)$code['nr'], 'code', 'beendet');
        return $z;
    }

    /** Angaben löschen. Bei einer aktiven Freischaltung geht alles aus demselben Zugang mit, sonst öffnete ein Code für geänderte Angaben den Zugang wieder. @return list<int> gelöschte Nummern @throws Fehler */
    public function loeschen(int $nr): array {
        $weg = [];
        $this->schreibend(function () use ($nr, &$weg): void {
            $z = $this->eine($nr) ?? throw new Fehler('Diese Angaben sind schon gelöscht.');
            $weg = $z['stand'] === 'aktiv' ? $this->vergessen($z['zugang']) : [$nr];
            $this->db->prepare('DELETE FROM freischaltungen WHERE nr=?')->execute([$nr]);
        });
        return $weg;
    }

    /** Mehrere noch offene Anfragen auf einmal löschen, zum Beispiel nach einer Flut. @param list<int> $nr @return int wie viele es waren */
    public function offeneLoeschen(array $nr): int {
        $q = $this->db->prepare("DELETE FROM freischaltungen WHERE nr=? AND stand='offen'");
        $n = 0;
        $this->schreibend(function () use ($q, $nr, &$n): void { foreach ($nr as $x) { $q->execute([$x]); $n += $q->rowCount(); } });
        return $n;
    }

    /** @param array|null $gesehen nur, solange die Angaben noch diese sind */
    private function wechseln(int $nr, string $von, string $nach, ?array $gesehen = null): bool {
        $q = $this->db->prepare("UPDATE freischaltungen SET stand=?, geaendert=?, code='', code_bis=0, versuche=0 WHERE nr=? AND stand=?" . ($gesehen ? self::GLEICH : ''));
        $q->execute([$nach, time(), $nr, $von, ...($gesehen ? self::werte($gesehen) : [])]);
        return $q->rowCount() === 1;
    }

    // ---- Fristen

    /** Abstand der Bestätigungen in Jahren, 0 = nie */
    public function abstand(): int {
        $w = $this->db->query("SELECT wert FROM werte WHERE schluessel='frei:abstand'")->fetchColumn();
        return is_string($w) && ctype_digit($w) && in_array((int)$w, self::ABSTAENDE, true) ? (int)$w : self::ABSTAND;
    }

    /** Gilt sofort für alle. Wer dadurch nicht mehr fällig ist, ist wieder frei; wer es dadurch wird, bekommt die volle Frist. @throws Fehler */
    public function abstandSetzen(int $jahre): void {
        if (!in_array($jahre, self::ABSTAENDE, true)) throw new Fehler('Bitte einen Abstand aus der Liste wählen.');
        $this->db->prepare("INSERT INTO werte (schluessel, wert) VALUES ('frei:abstand',?) ON CONFLICT(schluessel) DO UPDATE SET wert=excluded.wert")->execute([(string)$jahre]);
        $this->fristen();
    }

    public static function abstandText(int $jahre): string { return match ($jahre) { 0 => 'nie', 1 => 'einmal im Jahr', default => 'alle ' . $jahre . ' Jahre' }; }

    /** Tag, an dem die Praxis ihre Angaben wieder bestätigen soll, oder NIE */
    public function faellig(array $z): int { $j = $this->abstand(); return $j ? (int)$z['bestaetigt'] + $j * self::JAHR * self::TAG : self::NIE; }
    /** Bis dahin gibt es auch ohne Bestätigung neue Fassungen. Die Frist beginnt erst, wenn der Lizenzserver die Fälligkeit bemerkt und erinnert, nie rückwirkend. */
    public function fristBis(array $z): int {
        $f = $this->faellig($z);
        return $f >= self::NIE ? self::NIE : ($f <= time() && (int)$z['frist_ab'] ? (int)$z['frist_ab'] : $f) + self::FRIST * self::TAG;
    }
    public function ruht(array $z): bool { return $z['stand'] === 'aktiv' && (int)$z['frist_ab'] > 0 && $this->faellig($z) <= time() && time() > $this->fristBis($z); }
    public function endetAm(array $z): int { return $this->fristBis($z) + self::RUHEN * self::TAG; }
    /** Kann der verschickte Code noch eingelöst werden? */
    public static function codeGilt(array $z): bool { return (int)$z['code_bis'] >= time() && (int)$z['versuche'] < self::VERSUCHE; }
    public static function loeschtAm(array $z): int { return ($z['stand'] === 'code' ? (int)$z['code_bis'] : (int)$z['geaendert']) + (self::LOESCHEN[$z['stand']] ?? 0) * self::TAG; }

    private function fristen(): void {
        $j = $this->abstand(); $grenze = $j ? time() - $j * self::JAHR * self::TAG : -1;       // -1: niemand ist fällig
        $this->db->prepare("UPDATE freischaltungen SET frist_ab=? WHERE stand='aktiv' AND frist_ab=0 AND bestaetigt<=CAST(? AS INTEGER)")->execute([time(), $grenze]);
        // Nach einem längeren Abstand ist die Bestätigung nicht mehr fällig: Frist und Erinnerungen beginnen beim nächsten Mal von vorn
        $this->db->prepare("UPDATE freischaltungen SET frist_ab=0, erinnert=0, post_ab=0 WHERE stand='aktiv' AND frist_ab>0 AND bestaetigt>CAST(? AS INTEGER)")->execute([$grenze]);
    }

    /** Fristen anstoßen, zu lange ruhende beenden und löschen, was nicht mehr gebraucht wird. @return list<string> fürs Protokoll */
    public function aufraeumen(): array {
        $this->fristen();
        $n = 0; $aus = [];
        $q = $this->db->prepare("SELECT nr FROM freischaltungen WHERE stand='aktiv' AND frist_ab>0 AND frist_ab<CAST(? AS INTEGER)");
        $q->execute([time() - (self::FRIST + self::RUHEN) * self::TAG]);
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $nr) try { $this->beenden((int)$nr); $aus[] = 'Freischaltung Nr. ' . $nr . ': Bestätigung ein Jahr überfällig, beendet.'; } catch (Fehler) {}
        foreach (self::LOESCHEN as $stand => $tage) {
            $q = $this->db->prepare('DELETE FROM freischaltungen WHERE stand=? AND ' . ($stand === 'code' ? 'code_bis' : 'geaendert') . '<CAST(? AS INTEGER)');
            $q->execute([$stand, time() - $tage * self::TAG]);
            $n += $q->rowCount();
        }
        return $n ? [...$aus, $n . ' alte Anfrage(n) auf Freischaltung gelöscht.'] : $aus;
    }

    /** Höchstens eine offene Meldung an den Herausgeber verschicken. Scheitert sie, kommt sie in einer Stunde wieder dran. */
    public function melden(\Closure $schicken): bool {
        $q = $this->db->prepare("SELECT * FROM freischaltungen WHERE stand='offen' AND gemeldet=0 AND post_ab<=CAST(? AS INTEGER) ORDER BY nr LIMIT 1");
        $q->execute([time()]);
        $z = $q->fetchAll()[0] ?? null;
        return $z !== null && $this->einmal($z, 'gemeldet', 1, 3600, $schicken);
    }

    /** Höchstens eine Erinnerung an die Bestätigung: am Tag der Fälligkeit und noch einmal 14 Tage vor Ende der Frist. Scheitert sie, kommt diese Praxis erst morgen wieder dran; die anderen warten nicht darauf. */
    public function erinnern(\Closure $schicken): bool {
        $q = $this->db->prepare("SELECT * FROM freischaltungen WHERE stand='aktiv' AND frist_ab>0 AND (erinnert=0 OR (erinnert=1 AND frist_ab<=CAST(? AS INTEGER))) AND post_ab<=CAST(? AS INTEGER) ORDER BY frist_ab LIMIT 1");
        $q->execute([time() - (self::FRIST - self::ERINNERN) * self::TAG, time()]);
        $z = $q->fetchAll()[0] ?? null;
        return $z !== null && $this->einmal($z, 'erinnert', (int)$z['frist_ab'] <= time() - (self::FRIST - self::ERINNERN) * self::TAG ? 2 : 1, self::TAG, $schicken);
    }

    /** Erst vermerken, dann verschicken: Gleichzeitige Aufrufe verschicken nie doppelt. Nach einem Fehler wartet diese Zeile $pause Sekunden (post_ab). */
    private function einmal(array $z, string $feld, int $wert, int $pause, \Closure $schicken): bool {
        $q = $this->db->prepare("UPDATE freischaltungen SET $feld=?, post_ab=0 WHERE nr=? AND stand=? AND $feld=?");
        $q->execute([$wert, $z['nr'], $z['stand'], $z[$feld]]);
        if ($q->rowCount() !== 1) return false;
        try {
            $schicken($z);
            return true;
        } catch (\Throwable $e) {
            $this->db->prepare("UPDATE freischaltungen SET $feld=?, post_ab=? WHERE nr=? AND $feld=?")->execute([$z[$feld], time() + $pause, $z['nr'], $wert]);
            throw $e;
        }
    }

    // ---- intern

    private function codeWert(int $nr, string $code): string { return hash_hmac('sha256', 'freischaltcode|' . $nr . '|' . $code, $this->salz); }

    private function zeile(string $zugang, string $wo, array $werte = []): ?array {
        $q = $this->db->prepare("SELECT * FROM freischaltungen WHERE zugang=? AND $wo");
        $q->execute([$zugang, ...$werte]);
        return $q->fetchAll()[0] ?? null;
    }

    private function schreibend(\Closure $tun): void {
        $this->db->beginTransaction();
        try {
            $this->db->exec('UPDATE freischaltungen SET nr=nr WHERE 0');     // gleich zum Schreiben sperren (wartet), siehe Zuordnung::umschalten
            $tun();
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
