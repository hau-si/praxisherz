<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Fehler;

/**
 * Anmeldung mit E-Mail und Code, Sitzungen, Eintritt des Herausgebers und Einsprung aus Praxisherz. Bei jedem Aufruf wird gefragt, ob die Praxis noch freigeschaltet ist;
 * sonst endet die Sitzung sofort. Nirgends erfährt man, ob eine Adresse bekannt ist, bevor der richtige Code eingetragen ist.
 */
final class Zugang {
    public const COOKIE = 'phforum', VOR = 'phforum_v', GERAET = 'phforum_g';
    /** Sekunden */
    public const CODE_ZEIT = 600, RUHE = 43200, BLEIBT = 90 * 86400;
    private const VERSUCHE = 5, HG_RUHE = 1800, HG_MAX = 28800, EINTRITT = 60, JE_STUNDE = 6;
    private const FALSCH = 'Der Code stimmt nicht oder ist abgelaufen. Bitte prüfen Sie ihn oder fordern Sie einen neuen an.';

    private string $vor = '';
    private string $sitzung = '';

    /** @param string $bindung Prüfwert über Passwort und zweiten Faktor der Verwaltung */
    public function __construct(private Daten $d, private Praxen $praxen, private string $pfad, private string $anschluss, private string $bindung, private bool $sicher) {}

    // ---- Cookies und Marken

    private function cookie(string $name, string $wert, int $bis): void {
        if (PHP_SAPI !== 'cli') setcookie($name, $wert, ['expires' => $bis, 'path' => $this->pfad === '' ? '/' : $this->pfad, 'secure' => $this->sicher, 'httponly' => true, 'samesite' => 'Lax']);
    }

    private static function lesen(string $name): string {
        $w = $_COOKIE[$name] ?? '';
        return is_string($w) && preg_match('/^[0-9a-f]{64}$/D', $w) ? $w : '';
    }

    /** Kennung dieses Browsers vor der Anmeldung */
    private function vor(): string {
        if ($this->vor === '' && ($this->vor = self::lesen(self::VOR)) === '') {
            $this->vor = bin2hex(random_bytes(32));
            $this->cookie(self::VOR, $this->vor, time() + 3600);
        }
        return $this->vor;
    }

    /** Marke gegen fremde Formulare: hängt an der Sitzung, davor an der Kennung des Browsers */
    public function marke(): string { return substr($this->d->pruefwert('marke', $this->sitzung !== '' ? 's' . $this->sitzung : 'v' . $this->vor()), 0, 32); }

    // ---- Code

    private function vorgang(): string { return $this->d->pruefwert('vorgang', $this->vor()); }

    /** Code vorbereiten. Liefert, was nach der Antwort zu tun ist: Erst dort zeigt sich, ob es die Adresse gibt. */
    public function anfordern(string $email, Boten $boten): \Closure {
        $email = Konten::mail($email);
        if (!Konten::mailGueltig($email)) throw new Fehler('Bitte eine gültige E-Mail-Adresse eintragen.');
        if (!$this->d->versuch('code:a:' . $this->anschluss, 20, 3600)) throw new Fehler('Gerade werden zu viele Codes angefordert. Bitte in einer Stunde noch einmal versuchen.');
        $geraet = $this->geraet($email);
        $code = str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $v = $this->vorgang();
        // Bis der Code wirklich verschickt wird, steht hier ein Zufallswert, den kein Code trifft
        $leer = bin2hex(random_bytes(32));
        // Kam die Person aus Praxisherz, entsteht mit dieser Anmeldung die Verknüpfung
        $mit = $this->d->eins('SELECT praxis, nutzer FROM anmeldungen WHERE vorgang=? AND bis>=?', $v, time()) ?? ['praxis' => 0, 'nutzer' => ''];
        $this->d->tun('INSERT OR REPLACE INTO anmeldungen (vorgang, mail, code, bis, praxis, nutzer) VALUES (?,?,?,?,?,?)', $v, $this->d->verschluesseln($email), $leer, time() + self::CODE_ZEIT, (int)$mit['praxis'], (string)$mit['nutzer']);
        return function () use ($geraet, $email, $code, $v, $leer, $boten): void {
            if (!$this->wege($email)) return;
            // Fremde sollen niemanden aussperren: Ein Gerät, auf dem diese Adresse schon angemeldet war, hat eigene Grenzen
            if (!($geraet !== '' ? $this->d->versuch('code:g:' . $geraet, self::JE_STUNDE, 3600) : $this->d->versuch('code:' . $email, self::JE_STUNDE, 3600) && $this->d->versuch('code:alle', 300, 3600))) return;
            if ($this->d->tun('UPDATE anmeldungen SET code=? WHERE vorgang=? AND code=?', $this->d->pruefwert('code', $v . '|' . $code), $v, $leer)) $boten->legen('code', 0, ['an' => $email, 'code' => $code]);
        };
    }

    /** Merker, dass diese Adresse auf diesem Gerät schon angemeldet war: Zufallswert und Prüfwert, sonst nichts */
    private function geraetMerken(string $email): void {
        $n = bin2hex(random_bytes(16));
        $this->cookie(self::GERAET, $n . substr($this->d->pruefwert('geraet', $n . '|' . $email), 0, 32), time() + self::BLEIBT);
    }

    private function geraet(string $email): string {
        $c = self::lesen(self::GERAET);
        $n = substr($c, 0, 32);
        return $c !== '' && hash_equals(substr($this->d->pruefwert('geraet', $n . '|' . $email), 0, 32), substr($c, 32)) ? $n : '';
    }

    /** Laufende Anmeldung dieses Browsers: ['mail', 'ok', 'praxis', 'nutzer']; nur die Verknüpfung aus Praxisherz ohne Adresse zählt nicht */
    public function laufend(): ?array {
        $z = $this->d->eins('SELECT * FROM anmeldungen WHERE vorgang=? AND bis>=?', $this->vorgang(), time());
        $mail = $z ? $this->d->entschluesseln($z['mail']) : '';
        return $mail !== '' ? ['mail' => $mail, 'ok' => (bool)$z['ok'], 'praxis' => (int)$z['praxis'], 'nutzer' => (string)$z['nutzer']] : null;
    }

    /** Kam dieser Browser aus Praxisherz und muss sich einmal mit Code anmelden? */
    public function verknuepfen(): bool { return $this->d->eins("SELECT 1 FROM anmeldungen WHERE vorgang=? AND bis>=? AND nutzer<>''", $this->vorgang(), time()) !== null; }

    /** Andere Adresse oder neuer Code: Woher die Person kam, bleibt gemerkt */
    public function zurueck(): void {
        $this->d->tun("DELETE FROM anmeldungen WHERE vorgang=? AND nutzer=''", $this->vorgang());
        $this->d->tun('UPDATE anmeldungen SET mail=?, code=?, ok=0 WHERE vorgang=?', $this->d->verschluesseln(''), bin2hex(random_bytes(32)), $this->vorgang());
    }

    public function abbrechen(): void { $this->d->tun('DELETE FROM anmeldungen WHERE vorgang=?', $this->vorgang()); }

    /**
     * Wohin eine Adresse führt: vorhandene Konten und Praxen, deren hinterlegte Adresse es ist.
     * @return array<int,array{praxis:string,konto:?array,leitung:bool}> nach Nummer der Praxis
     */
    private function wege(string $email): array {
        $aus = [];
        foreach ($this->d->alle("SELECT * FROM konten WHERE email=? AND herausgeber=0 AND stand<>'weg'", $email) as $k) {
            $p = $this->praxen->aktiv((int)$k['praxis']);
            if ($p) $aus[$p['nr']] = ['praxis' => $p['praxis'], 'konto' => $k, 'leitung' => Konten::mail($p['email']) === $email];
        }
        foreach ($this->praxen->aktive() as $p) if (Konten::mail($p['email']) === $email) $aus[$p['nr']] ??= ['praxis' => $p['praxis'], 'konto' => null, 'leitung' => true];
        return $aus;
    }

    /**
     * Code prüfen. true = angemeldet, false = die Adresse gehört zu mehreren Praxen, bitte wählen.
     * $verknuepfen: nur mit eigenem Haken. Ein anderer kann den Weg aus Praxisherz in diesem Browser begonnen haben (gemeinsamer PC) und käme sonst ohne Code in dieses Konto.
     */
    public function einloesen(string $code, bool $bleibt, bool $verknuepfen = false): bool {
        $code = (string)preg_replace('/\D/', '', $code);
        $v = $this->vorgang();
        if (!$this->d->versuch('einloesen:' . $this->anschluss, 60, 3600)) throw new Fehler('Zu viele Versuche. Bitte in einer Stunde noch einmal versuchen.');
        // Erst zählen, dann vergleichen: gleichzeitige Versuche zählen einzeln
        if ($this->d->tun('UPDATE anmeldungen SET versuche=versuche+1 WHERE vorgang=? AND bis>=? AND versuche<? AND ok=0', $v, time(), self::VERSUCHE) !== 1) throw new Fehler(self::FALSCH);
        $z = $this->d->eins('SELECT * FROM anmeldungen WHERE vorgang=?', $v);
        if (strlen($code) !== 8 || !hash_equals($z['code'], $this->d->pruefwert('code', $v . '|' . $code))) throw new Fehler(self::FALSCH);
        // Der Code gilt einmal
        if ($this->d->tun("UPDATE anmeldungen SET ok=1, code='' WHERE vorgang=? AND ok=0", $v) !== 1) throw new Fehler(self::FALSCH);
        if (!$verknuepfen) $this->d->tun("UPDATE anmeldungen SET praxis=0, nutzer='' WHERE vorgang=?", $v);
        $wege = $this->wege($this->d->entschluesseln($z['mail']));
        if (count($wege) > 1) return false;
        $this->hinein((int)(array_key_first($wege) ?? 0), $wege, $bleibt);
        return true;
    }

    /** Auswahl nach richtigem Code, noch nicht angenommene Einladungen zuletzt. @return array<int,array{praxis:string,einladung:bool}> */
    public function auswahl(): array {
        $l = $this->laufend();
        if (!$l || !$l['ok']) return [];
        $aus = array_map(static fn(array $w): array => ['praxis' => $w['praxis'], 'einladung' => ($w['konto']['stand'] ?? '') === 'eingeladen' && !$w['leitung']], $this->wege($l['mail']));
        uasort($aus, static fn(array $a, array $b): int => $a['einladung'] <=> $b['einladung']);
        return $aus;
    }

    public function ablehnen(int $praxis): void {
        if (empty($this->auswahl()[$praxis]['einladung'])) throw new Fehler(self::FALSCH);
        $this->d->tun("DELETE FROM konten WHERE praxis=? AND email=? AND stand='eingeladen'", $praxis, $this->laufend()['mail']);
    }

    public function waehlen(int $praxis, bool $bleibt): void {
        $l = $this->laufend();
        if (!$l || !$l['ok']) throw new Fehler(self::FALSCH);
        $this->hinein($praxis, $this->wege($l['mail']), $bleibt);
    }

    private function hinein(int $praxis, array $wege, bool $bleibt): void {
        $w = $wege[$praxis] ?? throw new Fehler(self::FALSCH);
        $l = $this->laufend();
        $k = $w['konto'];
        $konten = new Konten($this->d);
        // Die Sperre gilt der Person, nicht dem Konto: auch in einer anderen oder neu freigeschalteten Praxis
        if (($grund = $konten->gesperrt((string)($l['mail'] ?? ''))) !== null) {
            // Die Leitung einer neuen Praxis soll der Herausgeber in der Verwaltung sehen
            if (!$k) $this->d->schreibend(function () use ($konten, $praxis, $w, $l, $grund): void {
                $this->d->tun('INSERT INTO praxen (nr, name) VALUES (?,?) ON CONFLICT(nr) DO UPDATE SET name=excluded.name, weg_seit=0', $praxis, $w['praxis']);
                $this->d->tun('UPDATE konten SET grund=? WHERE id=?', $grund, $konten->anlegen($praxis, (string)$l['mail'], 'gesperrt'));
            });
            $this->abbrechen();
            throw new Fehler('Ihr Zugang ist gesperrt. Grund: ' . $grund . ' Sie sehen das anders? Den Weg nennt die Seite „Kontakt“.');
        }
        $id = $this->d->schreibend(function () use ($k, $praxis, $w, $l, $konten): int {
            $this->d->tun('INSERT INTO praxen (nr, name) VALUES (?,?) ON CONFLICT(nr) DO UPDATE SET name=excluded.name, weg_seit=0', $praxis, $w['praxis']);
            $id = $k ? (int)$k['id'] : $konten->anlegen($praxis, (string)$l['mail'], 'aktiv');
            $this->d->tun("UPDATE konten SET stand='aktiv', angemeldet=? WHERE id=?", date('Y-m'), $id);
            // Einsprung aus Praxisherz: Ein Benutzer dort gehört zu genau einem Konto hier, nur in der Praxis, aus der er kam
            if (($l['nutzer'] ?? '') !== '' && (int)$l['praxis'] === $praxis) {
                $this->d->tun("UPDATE konten SET nutzer='' WHERE nutzer=?", $l['nutzer']);
                $this->d->tun('UPDATE konten SET nutzer=? WHERE id=?', $l['nutzer'], $id);
            }
            return $id;
        });
        $this->abbrechen();
        $this->geraetMerken((string)$l['mail']);
        $this->oeffnen($id, $bleibt, '');
    }

    // ---- Sitzung

    private function oeffnen(int $konto, bool $bleibt, string $bindung): void {
        $alt = self::lesen(self::COOKIE);
        if ($alt !== '') $this->d->tun('DELETE FROM sitzungen WHERE id=?', $this->d->pruefwert('sitzung', $alt));
        $neu = bin2hex(random_bytes(32));
        $this->d->tun('INSERT INTO sitzungen (id, konto, bleibt, erstellt, zuletzt, bindung) VALUES (?,?,?,?,?,?)', $this->d->pruefwert('sitzung', $neu), $konto, $bleibt, time(), time(), $bindung);
        $this->cookie(self::COOKIE, $neu, $bleibt ? time() + self::BLEIBT : 0);
        $this->cookie(self::VOR, '', 1);
    }

    /**
     * Wer ist da? Liefert das Konto mit praxisname, leitung, herausgeber oder null.
     * Endet Freischaltung oder Konto, ist die Sitzung mit diesem Aufruf weg.
     */
    public function person(): ?array {
        $c = self::lesen(self::COOKIE);
        if ($c === '') return null;
        $id = $this->d->pruefwert('sitzung', $c);
        $s = $this->d->eins('SELECT * FROM sitzungen WHERE id=?', $id);
        $k = $s ? $this->d->eins("SELECT * FROM konten WHERE id=? AND stand='aktiv'", (int)$s['konto']) : null;
        $t = time();
        $ok = false;
        if ($k && $k['herausgeber']) {
            $ok = $s['zuletzt'] > $t - self::HG_RUHE && $s['erstellt'] > $t - self::HG_MAX && $s['bindung'] !== '' && hash_equals($s['bindung'], $this->bindung);
            $k += ['praxisname' => 'Herausgeber', 'leitung' => false];
        } elseif ($k && $s['erstellt'] > $t - self::BLEIBT && ($s['bleibt'] || $s['zuletzt'] > $t - self::RUHE)) {
            $p = $this->praxen->aktiv((int)$k['praxis']);
            $ok = $p !== null;
            if ($p) {
                $this->d->tun('UPDATE praxen SET name=?, weg_seit=0 WHERE nr=? AND (name<>? OR weg_seit<>0)', $p['praxis'], $p['nr'], $p['praxis']);
                $k += ['praxisname' => $p['praxis'], 'leitung' => Konten::mail($p['email']) === $k['email']];
                if ($k['leitung'] && !$k['war_leitung']) $this->d->tun('UPDATE konten SET war_leitung=1 WHERE id=?', $k['id']);
            }
        }
        if (!$ok) {
            if ($s) $this->d->tun('DELETE FROM sitzungen WHERE id=?', $id);
            $this->cookie(self::COOKIE, '', 1);
            return null;
        }
        if ($s['zuletzt'] < $t - 60) $this->d->tun('UPDATE sitzungen SET zuletzt=? WHERE id=?', $t, $id);
        $this->sitzung = $id;
        return $k;
    }

    /** Adresse eines Kontos, das gerade Zugang hat (für E-Mails) */
    public function adresse(int $konto): ?string {
        $k = $this->d->eins("SELECT praxis, email FROM konten WHERE id=? AND stand='aktiv' AND herausgeber=0", $konto);
        return $k && (new Konten($this->d))->gesperrt($k['email']) === null && $this->praxen->aktiv((int)$k['praxis']) ? $k['email'] : null;
    }

    public function abmelden(): void {
        if ($this->sitzung !== '') $this->d->tun('DELETE FROM sitzungen WHERE id=?', $this->sitzung);
        $this->sitzung = '';
        $this->cookie(self::COOKIE, '', 1);
    }

    /** Auch der Weg aus Praxisherz ohne Code endet */
    public function ueberallAbmelden(int $konto): void {
        $this->loesen($konto);
        $this->d->tun('DELETE FROM sitzungen WHERE konto=?', $konto);
        $this->abmelden();
    }

    /** Verknüpfung mit Praxisherz aufheben: „Forum öffnen“ verlangt danach wieder einen Code */
    public function loesen(int $konto): void { $this->d->tun("UPDATE konten SET nutzer='' WHERE id=? AND nutzer<>''", $konto); }

    // ---- Herausgeber (Anmeldung in der Verwaltung des Lizenzservers)

    /** Marke für den Eintritt: 60 Sekunden, einmal gültig. Aufgerufen von der Verwaltung nach Anmeldung mit zweitem Faktor. */
    public static function eintrittAnlegen(Daten $d): string {
        $m = bin2hex(random_bytes(32));
        $d->tun('DELETE FROM eintritte WHERE bis<?', time());
        $d->tun('INSERT INTO eintritte (id, bis) VALUES (?,?)', $d->pruefwert('eintritt', $m), time() + self::EINTRITT);
        return $m;
    }

    public function eintreten(string $marke): void {
        if (!$this->d->versuch('eintritt:' . $this->anschluss, 20, 3600)) throw new Fehler('Zu viele Versuche.');
        if ($this->bindung === '' || !preg_match('/^[0-9a-f]{64}$/D', $marke) || $this->d->tun('DELETE FROM eintritte WHERE id=? AND bis>=? AND praxis=0', $this->d->pruefwert('eintritt', $marke), time()) !== 1)
            throw new Fehler('Dieser Weg ist abgelaufen. Bitte in der Verwaltung noch einmal auf „Forum als Herausgeber öffnen“ klicken.');
        $id = $this->d->schreibend(function (): int {
            $k = $this->d->eins('SELECT id FROM konten WHERE herausgeber=1');
            if ($k) return (int)$k['id'];
            $this->d->tun("INSERT INTO konten (praxis, email, name, stand, herausgeber, seit) VALUES (0,'','Praxisherz','aktiv',1,?)", time());
            return $this->d->neu();
        });
        $this->oeffnen($id, false, $this->bindung);
    }

    public static function herausgeberAbmelden(Daten $d): void {
        $d->tun('DELETE FROM sitzungen WHERE konto IN (SELECT id FROM konten WHERE herausgeber=1)');
        $d->tun('DELETE FROM eintritte WHERE praxis=0');
    }

    // ---- Einsprung aus Praxisherz (docs/LIZENZ.md, „Forum öffnen“)

    /**
     * Vom Lizenzserver, nachdem sich der Praxisserver mit seiner Freischaltung ausgewiesen hat. Der Praxisserver behält die Marke selbst und schickt nur ihren SHA-256-Wert;
     * $nutzer ist sein Zufallswert für einen Benutzer in Praxisherz. 60 Sekunden, einmal gültig.
     */
    public static function einsprungAnlegen(Daten $d, int $praxis, string $markeHash, string $nutzer): void {
        if ($praxis < 1 || !preg_match('/^[0-9a-f]{64}$/D', $markeHash) || !preg_match('/^[0-9a-f]{64}$/D', $nutzer)) throw new Fehler('Anfrage ungültig.', 400);
        $d->tun('DELETE FROM eintritte WHERE bis<?', time());
        $d->tun('INSERT OR REPLACE INTO eintritte (id, bis, praxis, nutzer) VALUES (?,?,?,?)', $d->pruefwert('einsprung', $markeHash), time() + self::EINTRITT, $praxis, $d->pruefwert('nutzer', $praxis . '|' . $nutzer));
    }

    /** Marke aus Praxisherz einlösen. true = angemeldet; false = diese Person muss sich einmal mit Code anmelden, danach geht es ohne. */
    public function einspringen(string $marke): bool {
        if (!$this->d->versuch('einsprung:' . $this->anschluss, 30, 3600)) throw new Fehler('Zu viele Versuche. Bitte in einer Stunde noch einmal versuchen.');
        $id = preg_match('/^[0-9a-f]{64}$/D', $marke) ? $this->d->pruefwert('einsprung', hash('sha256', $marke)) : '';
        $e = $id !== '' ? $this->d->eins('SELECT * FROM eintritte WHERE id=? AND bis>=? AND praxis>0', $id, time()) : null;
        if (!$e || $this->d->tun('DELETE FROM eintritte WHERE id=?', $id) !== 1) throw new Fehler('Dieser Weg ist abgelaufen. Bitte in Praxisherz noch einmal auf „Forum öffnen“ klicken.');
        $praxis = (int)$e['praxis'];
        if (!$this->praxen->aktiv($praxis)) throw new Fehler('Ihre Praxis ist gerade nicht freigeschaltet.', 403);
        $k = $this->d->eins("SELECT * FROM konten WHERE praxis=? AND nutzer=? AND stand='aktiv' AND herausgeber=0", $praxis, $e['nutzer']);
        if ($k && (new Konten($this->d))->gesperrt($k['email']) === null) {
            $this->d->tun('UPDATE konten SET angemeldet=? WHERE id=?', date('Y-m'), (int)$k['id']);
            $this->abbrechen();
            $this->oeffnen((int)$k['id'], false, '');
            return true;
        }
        // Ist in diesem Browser noch jemand anderes angemeldet, soll die Person nicht in dessen Konto landen. Die Anfrage kommt von einer fremden Seite, der Browser schickt das Cookie also nicht mit
        $this->cookie(self::COOKIE, '', 1);
        // Noch nicht verknüpft: die Anmeldung mit Code merkt sich, woher die Person kam
        $this->d->tun('INSERT OR REPLACE INTO anmeldungen (vorgang, mail, code, bis, praxis, nutzer) VALUES (?,?,?,?,?,?)', $this->vorgang(), $this->d->verschluesseln(''), bin2hex(random_bytes(32)), time() + self::CODE_ZEIT, $praxis, $e['nutzer']);
        return false;
    }
}
