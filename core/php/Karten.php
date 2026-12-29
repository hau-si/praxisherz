<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Anmeldung mit Mitarbeiterkarte (MIFARE DESFire) am Kartenleser eines Arbeitsplatzes.
 *
 * Ablauf: Der Praxisherz-Agent des PCs meldet „Karte aufgelegt“ und reicht danach nur Befehle zwischen Server und Karte durch
 * (/agent/karte). Der Server prüft die Karte mit ihrem Schlüssel (Desfire) und merkt sich „Karte von Person X liegt auf Arbeitsplatz Y“
 * (karten_lage). Ein Browser, den ein Admin einmal mit diesem Arbeitsplatz verbunden hat (Cookie ph_leser, hier nur als SHA-256),
 * wird auf der Anmeldeseite dann ohne Eingabe angemeldet. Nimmt jemand die Karte ab, enden diese Sitzungen sofort; der Agent sperrt
 * auf Wunsch den Rechner.
 *
 * Ohne Lebenszeichen des Agents (FRISCH Sekunden) gilt die Karte als abgenommen: lieber einmal zu viel abgemeldet.
 * Hier stehen keine Kartennummern im Klartext (nur ein Prüfwert) und keine Kartenschlüssel (sie werden berechnet).
 */
final class Karten {
    public const COOKIE = 'ph_leser';
    public const FRISCH = 90;            // Sekunden ohne Lebenszeichen des Agents, bis eine aufliegende Karte nicht mehr zählt
    public const VERZOEGERUNG_MAX = 1800; // Sekunden: längste Zeit zwischen Abnehmen und Sperren
    public const AUSSEHEN = ['a' => 'Schwarz mit Uhrzeit', 'c' => 'Praxisfarbe mit Praxisname'];   // Sichtschutz am PC
    public const AUSSEHEN_KURZ = ['a' => 'Schwarz', 'c' => 'Praxisfarbe'];   // in der schmalen Zeile je PC
    public const ANLERN_FRIST = 180;     // so lange wartet „Karte anlernen“ auf die Karte
    public const PASSWORT = ['taeglich' => 'Einmal am Tag auch das Passwort', 'nie' => 'Die Karte allein genügt', 'immer' => 'Immer Karte und Passwort'];
    private const VORGANG_FRIST = 30;
    private const SCHRITTE = 8;
    private const HAUPT = 'karte:hauptschluessel';
    private const NAME = '/^[\p{L}\p{N} ._()-]{0,40}$/u';

    public function __construct(private Database $db, private Secrets $secrets) {}

    private static function jetzt(): int { return Auth::$now ?? time(); }

    /** Anmeldung in T2med mit der Karte (Einstellungen und Zugangsdaten). */
    public function t2med(): T2medKarte { return new T2medKarte($this->db, $this->secrets); }

    // ---- Einstellungen ----------------------------------------------------------------------------------------------
    public function sperre(): Kartensperre { return new Kartensperre($this->db); }

    public function an(): bool { return $this->db->setting('karte.an') === '1'; }

    public function sperren(): bool { return ($this->db->setting('karte.sperren') ?? '1') === '1'; }

    public function passwort(): string {
        $p = (string)($this->db->setting('karte.passwort') ?? 'taeglich');
        return isset(self::PASSWORT[$p]) ? $p : 'taeglich';
    }

    /** Sekunden zwischen Abnehmen der Karte und Sperren des Rechners (Vorgabe für alle PCs). In dieser Zeit kann die nächste Person ihre Karte auflegen. */
    public function verzoegerung(): int { return max(0, min(self::VERZOEGERUNG_MAX, (int)($this->db->setting('karte.verzoegerung') ?? 0))); }

    /** Sichtschutz: Beim Abnehmen der Karte deckt der Agent den Bildschirm ab (Windows bleibt angemeldet). Vorgabe für alle PCs. */
    public function sichtschutz(): bool { return $this->db->setting('karte.schutz') === '1'; }

    /** Stempeln am Sichtschutz anbieten („Ausstempeln“, „Pause beginnen“); wirkt nur mit dem Modul Personal. Vorgabe aus. */
    public function stempel(): bool { return $this->db->setting('karte.stempel') === '1'; }

    public function aussehen(): string { $a = (string)$this->db->setting('karte.aussehen'); return isset(self::AUSSEHEN[$a]) ? $a : 'a'; }

    /**
     * Eigene Einstellung eines PCs: sperren und schutz '' (wie allgemein) | 'ja' | 'nein', verzoegerung null (wie allgemein) oder
     * Sekunden, aussehen '' (wie allgemein) oder Kennung, knoepfe = Schaltflächen „Abmelden“ und „Herunterfahren“ auf dem Sichtschutz
     * (nur je PC, Vorgabe aus). @return array{sperren:string, verzoegerung:?int, schutz:string, aussehen:string, knoepfe:bool}
     */
    public function platzRegel(string $platz): array {
        $d = json_decode((string)$this->db->setting('karte.platz.' . $platz), true);
        $d = is_array($d) ? $d : [];
        $jn = static fn(mixed $w): string => in_array($w, ['ja', 'nein'], true) ? $w : '';
        $v = is_int($d['verzoegerung'] ?? null) ? max(0, min(self::VERZOEGERUNG_MAX, $d['verzoegerung'])) : null;
        $a = is_string($d['aussehen'] ?? null) && isset(self::AUSSEHEN[$d['aussehen']]) ? $d['aussehen'] : '';
        return ['sperren' => $jn($d['sperren'] ?? ''), 'verzoegerung' => $v, 'schutz' => $jn($d['schutz'] ?? ''), 'aussehen' => $a, 'knoepfe' => ($d['knoepfe'] ?? false) === true,
            't2med' => ($d['t2med'] ?? false) === true, 't2med_vorn' => ($d['t2med_vorn'] ?? false) === true];
    }

    public function platzSpeichern(string $platz, string $sperren, string $verzoegerung, string $schutz = '', string $aussehen = '', bool $knoepfe = false, bool $t2med = false, bool $vorn = false): void {
        if (!$this->db->one('SELECT id FROM arbeitsplaetze WHERE id=?', [$platz])) throw new Problem('Arbeitsplatz nicht gefunden.', 404);
        if (!in_array($sperren, ['', 'ja', 'nein'], true)) throw new Problem('Unbekannte Auswahl beim Sperren.', 422);
        if (!in_array($schutz, ['', 'ja', 'nein'], true)) throw new Problem('Unbekannte Auswahl beim Sichtschutz.', 422);
        if ($aussehen !== '' && !isset(self::AUSSEHEN[$aussehen])) throw new Problem('Unbekanntes Aussehen.', 422);
        $verzoegerung = trim($verzoegerung);
        if ($verzoegerung !== '' && (!ctype_digit($verzoegerung) || (int)$verzoegerung > self::VERZOEGERUNG_MAX)) throw new Problem('Verzögerung: 0 bis ' . self::VERZOEGERUNG_MAX . ' Sekunden (leer = wie allgemein).', 422);
        if ($sperren === '' && $verzoegerung === '' && $schutz === '' && $aussehen === '' && !$knoepfe && !$t2med && !$vorn) { $this->db->query('DELETE FROM settings WHERE key=?', ['karte.platz.' . $platz]); return; }
        $this->db->store('karte.platz.' . $platz, (string)json_encode(['sperren' => $sperren, 'verzoegerung' => $verzoegerung === '' ? null : (int)$verzoegerung, 'schutz' => $schutz, 'aussehen' => $aussehen, 'knoepfe' => $knoepfe, 't2med' => $t2med, 't2med_vorn' => $vorn]));
    }

    /** Sichtschutz an diesem PC. @return array{0:bool,1:string,2:bool} an, Aussehen, Schaltflächen „Abmelden“ und „Herunterfahren“ */
    public function schutzRegel(string $platz): array {
        $r = $this->platzRegel($platz);
        return [$r['schutz'] === '' ? $this->sichtschutz() : $r['schutz'] === 'ja', $r['aussehen'] !== '' ? $r['aussehen'] : $this->aussehen(), $r['knoepfe']];
    }

    // ---- Sichtschutz: zweiter Weg mit Passwort ------------------------------------------------------------------------
    // Mit jeder anerkannten Karte bekommt der Agent eine Marke für diesen PC. Liegt der Sichtschutz, kann eine Person ihn mit
    // Anmeldename und Passwort aufheben: Das Fenster am PC schickt Marke und Eingaben (POST /agent/sichtschutz), der Agent
    // erfährt das Ergebnis bei seiner nächsten Abfrage. Hier liegt nur die Prüfsumme der Marke.
    private function schutzMarke(string $platz, string $login = ''): string {
        $marke = bin2hex(random_bytes(16));
        $this->db->store('karte.schutzstand.' . $platz, (string)json_encode(['t' => hash('sha256', $marke), 'offen' => 0, 'login' => $login, 'stempel' => []]));
        return $marke;
    }

    // ---- Stempeln am Sichtschutz ----------------------------------------------------------------------------------------
    // Das Fenster am PC hat keinen Browser und keine Sitzung. Es schickt die Marke des PCs und den Wunsch (POST /agent/stempel);
    // er gilt für die Person, deren Karte zuletzt an diesem PC anerkannt wurde. Die Basis merkt ihn nur vor: Das Modul Personal
    // bekommt die Liste mit seiner nächsten Anfrage (Kopf X-Praxisherz-Karte) und stempelt mit der gemerkten Uhrzeit.
    public const STEMPEL = ['geht' => 'Ausstempeln', 'pause' => 'Pause'];
    /** Modul, das die vorgemerkten Stempel bekommt (Tests setzen ein anderes). */
    public static string $stempelModul = 'personal';
    public const STEMPEL_TAGE = 7;
    public const STEMPEL_MAX = 40;

    /** @return array{zeit:int,art:string,login:string,platz:string} */
    public function stempelWunsch(string $marke, string $art): array {
        if (!isset(self::STEMPEL[$art])) throw new Problem('Unbekannte Auswahl.', 422);
        $platz = $this->schutzPlatz($marke);
        if ($platz === null || !$this->an() || !$this->stempel()) throw new Problem('Hier nicht möglich.', 403);
        $d = json_decode((string)$this->db->setting('karte.schutzstand.' . $platz), true);
        $login = is_array($d) ? (string)($d['login'] ?? '') : '';
        if ($login === '' || ($d['offen'] ?? 0) === 1) throw new Problem('Hier nicht möglich. Bitte die Karte auflegen.', 403);
        $schon = is_array($d['stempel'] ?? null) ? $d['stempel'] : [];
        if (in_array('geht', $schon, true)) throw new Problem('Ausstempeln ist schon gemerkt.', 409);
        if (in_array($art, $schon, true)) throw new Problem('Die Pause ist schon gemerkt.', 409);
        $jetzt = self::jetzt();
        $d['stempel'] = array_merge($schon, [$art]);
        $liste = $this->stempelWuensche();
        $liste[] = ['id' => bin2hex(random_bytes(8)), 'login' => $login, 'art' => $art, 'zeit' => $jetzt];
        $this->db->transaction(function () use ($platz, $d, $liste, $art, $login): void {
            $this->db->store('karte.schutzstand.' . $platz, (string)json_encode($d));
            $this->db->store('karte.stempelwuensche', (string)json_encode(array_slice($liste, -self::STEMPEL_MAX)));
            // Die Meldung des Moduls Personal kommt erst mit seiner nächsten Anfrage: hier gleich sperren
            if ($art === 'geht' && $this->sperre()->an() && ($u = $this->db->one('SELECT id FROM users WHERE login=?', [$login]))) $this->sperre()->sperren((int)$u['id']);
        });
        return ['zeit' => $jetzt, 'art' => $art, 'login' => $login, 'platz' => $platz];
    }

    /** Vorgemerkte Stempel der letzten Tage (älteste zuerst). @return list<array{id:string,login:string,art:string,zeit:int}> */
    public function stempelWuensche(): array {
        $roh = json_decode((string)$this->db->setting('karte.stempelwuensche'), true);
        $out = [];
        foreach (is_array($roh) ? $roh : [] as $w) {
            if (!is_array($w) || !is_string($w['id'] ?? null) || !is_string($w['login'] ?? null) || !isset(self::STEMPEL[$w['art'] ?? '']) || !is_int($w['zeit'] ?? null)) continue;
            if ($w['zeit'] < self::jetzt() - self::STEMPEL_TAGE * 86400) continue;
            $out[] = ['id' => $w['id'], 'login' => $w['login'], 'art' => $w['art'], 'zeit' => $w['zeit']];
        }
        return $out;
    }

    /** Sichtschutz per Passwort aufgehoben (Passwort ist schon geprüft). Liefert den PC oder null, wenn die Marke nicht (mehr) gilt. */
    public function schutzPlatz(string $marke): ?string {
        if (!preg_match('/^[0-9a-f]{32}$/D', $marke)) return null;
        $h = hash('sha256', $marke);
        foreach ($this->db->query("SELECT key, value FROM settings WHERE key LIKE 'karte.schutzstand.%'")->fetchAll() as $z) {
            $d = json_decode((string)$z['value'], true);
            if (is_array($d) && hash_equals((string)($d['t'] ?? ''), $h)) return substr((string)$z['key'], strlen('karte.schutzstand.'));
        }
        return null;
    }

    public function schutzOeffnen(string $platz): void {
        $d = json_decode((string)$this->db->setting('karte.schutzstand.' . $platz), true);
        if (!is_array($d)) return;
        $d['offen'] = 1;
        $this->db->store('karte.schutzstand.' . $platz, (string)json_encode($d));
    }

    /** Für die Abfrage des Agents: Wurde der Sichtschutz dieses PCs per Passwort aufgehoben? Gilt bis zur nächsten anerkannten Karte. */
    public function schutzOffen(string $platz): bool {
        $s = $this->db->setting('karte.schutzstand.' . $platz);
        return $s !== null && (json_decode($s, true)['offen'] ?? 0) === 1;
    }

    /** Was für diesen PC gilt. @return array{0:bool,1:int} sperren, Sekunden Verzögerung */
    public function sperrRegel(string $platz): array {
        $r = $this->platzRegel($platz);
        return [$r['sperren'] === '' ? $this->sperren() : $r['sperren'] === 'ja', $r['verzoegerung'] ?? $this->verzoegerung()];
    }

    public function speichern(bool $an, bool $sperren, string $passwort, int $verzoegerung = 0, bool $schutz = false, string $aussehen = 'a', bool $stempel = false, bool $feierabend = true): void {
        if (!isset(self::PASSWORT[$passwort])) throw new Problem('Unbekannte Auswahl beim Passwort.', 422);
        if (!isset(self::AUSSEHEN[$aussehen])) throw new Problem('Unbekanntes Aussehen.', 422);
        if ($verzoegerung < 0 || $verzoegerung > self::VERZOEGERUNG_MAX) throw new Problem('Verzögerung: 0 bis ' . self::VERZOEGERUNG_MAX . ' Sekunden.', 422);
        $this->db->store('karte.verzoegerung', (string)$verzoegerung);
        $this->db->store('karte.schutz', $schutz ? '1' : '0');
        $this->db->store('karte.aussehen', $aussehen);
        $this->db->store('karte.stempel', $stempel ? '1' : '0');
        $this->db->store('karte.feierabend', $feierabend ? '1' : '0');
        $this->db->store('karte.an', $an ? '1' : '0');
        $this->db->store('karte.sperren', $sperren ? '1' : '0');
        $this->db->store('karte.passwort', $passwort);
        if (!$an) $this->alleAbmelden();
    }

    /** Darf diese Person jetzt allein mit der Karte hinein? Admins brauchen mindestens einmal am Tag die volle Anmeldung (Passwort und Code oder Passkey). */
    public function ohnePasswort(int $uid, bool $admin): bool {
        $art = $this->passwort();
        if ($admin && $art === 'nie') $art = 'taeglich';
        if ($art === 'nie') return true;
        if ($art === 'immer') return false;
        return (int)$this->db->setting('karte.pw.' . $uid) >= (int)strtotime(date('Y-m-d 00:00:00', self::jetzt()));
    }

    /** Nach einer vollen Anmeldung (Passwort, bei Admins mit Code, oder Passkey). */
    public function passwortGemerkt(int $uid): void { $this->db->store('karte.pw.' . $uid, (string)self::jetzt()); }

    private function haupt(): string {
        $s = $this->db->setting(self::HAUPT);
        if ($s !== null) return (string)hex2bin($this->secrets->decrypt($s, self::HAUPT));
        $neu = random_bytes(32);
        $this->db->store(self::HAUPT, $this->secrets->encrypt(bin2hex($neu), self::HAUPT));
        return $neu;
    }

    private function uidHash(string $uid): string { return hash_hmac('sha256', 'uid:' . $uid, $this->haupt()); }

    // ---- Karten -----------------------------------------------------------------------------------------------------
    /** @return list<array> Karten mit Person, zuletzt benutzt und Arbeitsplatz */
    public function liste(): array {
        return $this->db->query('SELECT k.id, k.name, k.erstellt, k.zuletzt, k.user_id, u.login, u.display, u.active, COALESCE(a.name, \'\') AS platz
            FROM karten k JOIN users u ON u.id=k.user_id LEFT JOIN arbeitsplaetze a ON a.id=k.zuletzt_platz ORDER BY u.login COLLATE NOCASE, k.erstellt')->fetchAll();
    }

    public function loeschen(string $id): ?array {
        $k = $this->db->one('SELECT k.id, k.name, u.login FROM karten k JOIN users u ON u.id=k.user_id WHERE k.id=?', [$id]);
        if (!$k) return null;
        $this->db->transaction(function () use ($id): void {
            $this->db->query('DELETE FROM sessions WHERE token_hash IN (SELECT token_hash FROM karten_sitzungen WHERE karte=?)', [$id]);
            $this->db->query('DELETE FROM karten WHERE id=?', [$id]);
        });
        return $k;
    }

    // ---- Anlernen ---------------------------------------------------------------------------------------------------
    /** Stand des Anlernens: null oder [platz, user_id, name, bis, ergebnis?]. Abgelaufenes ohne Ergebnis zählt nicht mehr. */
    public function anlernen(): ?array {
        $a = json_decode((string)$this->db->setting('karte.anlernen'), true);
        if (!is_array($a)) return null;
        if (!isset($a['ergebnis']) && (int)($a['bis'] ?? 0) < self::jetzt()) return null;
        return $a;
    }

    public function anlernenStarten(int $uid, string $platz, string $name): void {
        $name = trim($name);
        if (!preg_match(self::NAME, $name)) throw new Problem('Bezeichnung der Karte: höchstens 40 Zeichen (Buchstaben, Ziffern, Leerzeichen, . _ ( ) -).', 422);
        if (!$this->db->one('SELECT id FROM users WHERE id=? AND active=1', [$uid])) throw new Problem('Person nicht gefunden oder nicht aktiv.', 404);
        $p = Arbeitsplaetze::frisch($this->db, $this->db->one('SELECT id, zuletzt FROM arbeitsplaetze WHERE id=?', [$platz])) ?? throw new Problem('Arbeitsplatz nicht gefunden.', 404);
        if (time() - (int)$p['zuletzt'] > Arbeitsplaetze::ONLINE) throw new Problem('Der Agent dieses Arbeitsplatzes ist gerade nicht verbunden.', 409);
        if ((int)$this->db->one('SELECT COUNT(*) n FROM karten')['n'] >= 500) throw new Problem('Zu viele Karten (höchstens 500).', 409);
        $this->db->store('karte.anlernen', (string)json_encode(['platz' => $platz, 'user_id' => $uid, 'name' => $name, 'bis' => self::jetzt() + self::ANLERN_FRIST]));
    }

    public function anlernenBeenden(): void { $this->db->query("DELETE FROM settings WHERE key='karte.anlernen'"); }

    private function anlernErgebnis(array $a, bool $ok, string $text): void {
        $this->db->store('karte.anlernen', (string)json_encode($a + ['ergebnis' => ['ok' => $ok, 'text' => $text]], JSON_UNESCAPED_UNICODE));
    }

    // ---- Gespräch mit dem Agent ---------------------------------------------------------------------------------------
    /**
     * Eine Meldung des Agents. Antwort: vorgang + apdus (Befehle für die Karte, Hex) oder fertig mit ok, meldung, sperren.
     * „_protokoll“ = [Ereignis, Text] für das Protokoll der Basis (der Aufrufer nimmt es heraus).
     */
    public function agent(array $platz, array $json): array {
        $ereignis = (string)($json['ereignis'] ?? '');
        if ($ereignis === 'entfernt') {
            $wer = $this->entfernt((string)$platz['id']);
            return ['fertig' => true, 'ok' => true] + ($wer !== null ? ['_protokoll' => ['karte-abgenommen', $wer . ' an ' . $platz['name']]] : []);
        }
        if (!$this->an()) return ['fertig' => true, 'ok' => false, 'meldung' => 'Die Anmeldung mit Karte ist ausgeschaltet.'];
        if ($ereignis === 'aufgelegt') {
            $this->vorgangWeg((string)$platz['id']);
            $atr = self::hex((string)($json['atr'] ?? ''), 40);
            if ($atr === null || !Desfire::kontaktlos($atr)) return ['fertig' => true, 'ok' => false, 'meldung' => 'Keine kontaktlose Karte.'];
            $lernen = $this->anlernen();
            $art = $lernen && !isset($lernen['ergebnis']) && $lernen['platz'] === $platz['id'] ? 'anlernen' : 'anmelden';
            $id = bin2hex(random_bytes(8));
            $befehle = [Desfire::UID_LESEN, Desfire::apdu(0x5a, Desfire::AID)];
            if ($art === 'anmelden') $befehle[] = Desfire::apdu(0xaa, "\0");
            return $this->weiter($id, (string)$platz['id'], ['art' => $art, 'schritt' => 'start', 'n' => 0], $befehle);
        }
        if ($ereignis !== 'antwort') return ['fertig' => true, 'ok' => false, 'meldung' => 'Unbekannte Meldung.'];
        $id = (string)($json['vorgang'] ?? '');
        $v = preg_match('/^[0-9a-f]{16}$/D', $id) ? $this->vorgangLesen($id, (string)$platz['id']) : null;
        if ($v === null) return ['fertig' => true, 'ok' => false, 'meldung' => 'Vorgang abgelaufen. Bitte die Karte neu auflegen.'];
        try { $z = json_decode($this->secrets->decrypt($v, 'karte:vorgang'), true); } catch (\RuntimeException) { $z = null; }
        if (!is_array($z)) return $this->ende($id, [], $platz, false, 'Vorgang unlesbar. Bitte die Karte neu auflegen.');
        $antworten = [];
        foreach (array_slice(is_array($json['antworten'] ?? null) ? $json['antworten'] : [], 0, 8) as $a) {
            $b = is_string($a) ? self::hex($a, 300) : null;
            if ($b === null) return $this->ende($id, $z, $platz, false, 'Antwort der Karte unlesbar.');
            $antworten[] = $b;
        }
        if (++$z['n'] > self::SCHRITTE) return $this->ende($id, $z, $platz, false, 'Zu viele Schritte.');
        try {
            return $z['art'] === 'anlernen' ? $this->lernSchritt($id, $z, $platz, $antworten) : $this->anmeldeSchritt($id, $z, $platz, $antworten);
        } catch (Problem $e) {
            return $this->ende($id, $z, $platz, false, $e->getMessage());
        }
    }

    private static function hex(string $s, int $max): ?string {
        if ($s === '' || strlen($s) > 2 * $max || strlen($s) % 2 !== 0 || !ctype_xdigit($s)) return null;
        return (string)hex2bin($s);
    }

    // Laufende Prüfung: verschlüsselter Zwischenstand, je PC höchstens einer (VORGANG_FRIST Sekunden gültig), im Arbeitsspeicher. Nur wenn das
    // Schreiben dort nicht geht, in der Datenbank. Nach einem Neustart mitten im Auflegen legt man die Karte neu auf.
    private function vorgangMerken(string $id, string $platz, string $daten): void {
        $f = $this->db->fluechtig;
        if ($f->schreiben('kartenvorgang-' . $platz, $id . ':' . self::jetzt() . ':' . $daten)) return;
        $f->verwerfen('kartenvorgang-' . $platz);
        $this->db->query('INSERT INTO karten_vorgaenge(id,platz,daten,erstellt) VALUES(?,?,?,?) ON CONFLICT(id) DO UPDATE SET daten=excluded.daten', [$id, $platz, $daten, self::jetzt()]);
    }

    private function vorgangLesen(string $id, string $platz): ?string {
        $ab = self::jetzt() - self::VORGANG_FRIST;
        $t = explode(':', (string)$this->db->fluechtig->lesen('kartenvorgang-' . $platz), 3);
        if (count($t) === 3 && $t[0] === $id) return (int)$t[1] >= $ab ? $t[2] : null;
        $v = $this->db->one('SELECT daten FROM karten_vorgaenge WHERE id=? AND platz=? AND erstellt>=?', [$id, $platz, $ab]);
        return $v ? (string)$v['daten'] : null;
    }

    private function vorgangWeg(string $platz): void {
        $this->db->fluechtig->verwerfen('kartenvorgang-' . $platz);
        // Nur nach einem Rückfall auf die Datenbank steht dort etwas.
        $ab = self::jetzt() - self::VORGANG_FRIST;
        if ($this->db->one('SELECT 1 AS da FROM karten_vorgaenge WHERE platz=? OR erstellt<?', [$platz, $ab])) $this->db->query('DELETE FROM karten_vorgaenge WHERE platz=? OR erstellt<?', [$platz, $ab]);
    }

    private function weiter(string $id, string $platz, array $z, array $befehle): array {
        $this->vorgangMerken($id, $platz, $this->secrets->encrypt((string)json_encode($z), 'karte:vorgang'));
        return ['vorgang' => $id, 'apdus' => array_map('bin2hex', $befehle), 'fertig' => false];
    }

    private function ende(string $id, array $z, array $platz, bool $ok, string $meldung, array $mehr = []): array {
        $this->vorgangWeg((string)$platz['id']);
        if (($z['art'] ?? '') === 'anlernen' && ($a = $this->anlernen()) && !isset($a['ergebnis'])) $this->anlernErgebnis($a, $ok, $meldung);
        return ['fertig' => true, 'ok' => $ok, 'meldung' => $meldung] + $mehr;
    }

    /** Kartennummer aus der Antwort des Lesers (4, 7 oder 10 Byte). */
    private static function uid(string $antwort): string {
        [$uid, $st] = Desfire::teilen($antwort);
        if ($st !== "\x90\x00" || !in_array(strlen($uid), [4, 7, 10], true)) throw new Problem('Der Leser hat keine Kartennummer geliefert.', 422);
        if (strlen($uid) === 4 && $uid[0] === "\x08") throw new Problem('Diese Karte meldet jedes Mal eine andere Nummer (zufällige Kennung); das wird nicht unterstützt.', 422);
        return $uid;
    }

    /** Erste Antwort der Karte auf „Prüfung beginnen“: 16 Byte und „weiter“. */
    private static function beginn(string $antwort): string {
        [$d, $st] = Desfire::teilen($antwort);
        if ($st !== Desfire::WEITER || strlen($d) !== 16) throw new Problem('Die Karte hat die Prüfung nicht begonnen. Ist es eine DESFire-Karte?', 422);
        return $d;
    }

    private function pruefungSenden(string $id, array $z, array $platz, string $schluessel, string $vonKarte): array {
        $a = random_bytes(16);
        $r = Desfire::antwort($schluessel, $vonKarte, $a);
        $z['a'] = bin2hex($a); $z['b'] = bin2hex($r['b']); $z['gesendet'] = bin2hex($r['daten']);
        return $this->weiter($id, (string)$platz['id'], $z, [Desfire::apdu(0xaf, $r['daten'])]);
    }

    private static function bestaetigt(array $z, string $schluessel, string $antwort): bool {
        [$d, $st] = Desfire::teilen($antwort);
        return $st === Desfire::OK && Desfire::bestaetigt($schluessel, $d, (string)hex2bin((string)$z['gesendet']), (string)hex2bin((string)$z['a']));
    }

    private function anmeldeSchritt(string $id, array $z, array $platz, array $antworten): array {
        if ($z['schritt'] === 'start') {
            if (count($antworten) !== 3) throw new Problem('Die Karte hat nicht geantwortet. Bitte neu auflegen.', 422);
            $uid = self::uid($antworten[0]);
            if (Desfire::teilen($antworten[1])[1] !== Desfire::OK) throw new Problem('Diese Karte ist nicht angelernt.', 404);
            $karte = $this->db->one('SELECT k.id FROM karten k JOIN users u ON u.id=k.user_id WHERE k.uid_hash=? AND u.active=1', [$this->uidHash($uid)]);
            if (!$karte) throw new Problem('Diese Karte ist nicht angelernt.', 404);
            $z['schritt'] = 'pruefung'; $z['uid'] = bin2hex($uid); $z['karte'] = $karte['id'];
            return $this->pruefungSenden($id, $z, $platz, Desfire::schluessel($this->haupt(), $uid), self::beginn($antworten[2]));
        }
        $uid = (string)hex2bin((string)$z['uid']);
        if (count($antworten) !== 1 || !self::bestaetigt($z, Desfire::schluessel($this->haupt(), $uid), $antworten[0])) {
            return $this->ende($id, $z, $platz, false, 'Die Karte ist nicht echt oder wurde anderswo angelernt.', ['_protokoll' => ['karte-abgelehnt', (string)$platz['name']]]);
        }
        $wer = $this->db->one('SELECT u.id, u.login, u.display FROM karten k JOIN users u ON u.id=k.user_id WHERE k.id=?', [$z['karte']]);
        if (!$wer) throw new Problem('Diese Karte ist nicht angelernt.', 404);
        $jetzt = self::jetzt();
        $this->db->transaction(function () use ($z, $platz, $jetzt): void {
            $alt = $this->db->one('SELECT karte FROM karten_lage WHERE platz=?', [$platz['id']]);
            if ($alt && $alt['karte'] !== $z['karte']) $this->sitzungenBeenden((string)$platz['id']);
            $this->db->query('INSERT INTO karten_lage(platz,karte,seit,gesehen,abgemeldet) VALUES(?,?,?,?,0) ON CONFLICT(platz) DO UPDATE SET karte=excluded.karte, seit=excluded.seit, gesehen=excluded.gesehen, abgemeldet=0',
                [$platz['id'], $z['karte'], $jetzt, $jetzt]);
            // „Zuletzt benutzt“ auf den Tag genau: nur die erste Benutzung des Tages und der Wechsel an einen anderen PC
            $this->db->query('UPDATE karten SET zuletzt=?, zuletzt_platz=? WHERE id=? AND (zuletzt<? OR zuletzt_platz IS NOT ?)',
                [$jetzt, $platz['id'], $z['karte'], (int)strtotime(date('Y-m-d 00:00:00', $jetzt)), $platz['id']]);
        });
        Kartensperre::aktiv($this->db, (int)$wer['id']);
        $name = (string)($wer['display'] !== '' ? $wer['display'] : $wer['login']);
        [$sperren, $nach] = $this->sperrRegel((string)$platz['id']);
        [$schutz, $aussehen, $knoepfe] = $this->schutzRegel((string)$platz['id']);
        $mehr = [];
        if ($schutz) $mehr['schutz'] = ['aussehen' => $aussehen, 'marke' => $this->schutzMarke((string)$platz['id'], (string)$wer['login']), 'knoepfe' => $knoepfe, 'stempel' => $this->stempel()];
        else $this->db->query('DELETE FROM settings WHERE key=?', ['karte.schutzstand.' . $platz['id']]);
        $t2 = $this->t2medFuer((int)$wer['id'], (string)$platz['id']);
        if ($t2 !== null) $mehr['t2med'] = $t2;
        return $this->ende($id, $z, $platz, true, $name, $mehr + ['sperren' => $sperren, 'sperren_nach' => $nach,
            '_protokoll' => ['karte-aufgelegt', $wer['login'] . ' an ' . $platz['name'] . ($t2 !== null ? ' (T2med-Anmeldung freigegeben)' : '')]]);
    }

    /**
     * Zugangsdaten für die Anmeldung in T2med, wenn allgemein und an diesem PC eingeschaltet und die Person heute mit Passwort angemeldet war.
     * Gilt für den Agent höchstens bis Mitternacht (bis) und nur, solange die Karte liegt. @return array|null
     */
    private function t2medFuer(int $uid, string $platz): ?array {
        $t = $this->t2med();
        $regel = $this->platzRegel($platz);
        if (!T2medKarte::$agentBereit || !$t->an() || !$regel['t2med'] || $t->titel() === '') return null;
        $d = $t->heute($uid);
        if ($d === null) return null;
        // vorn: Beim Auflegen holt der Agent das T2med-Fenster selbst nach vorn (je PC, Vorgabe aus).
        return $d + ['titel' => $t->titel(), 'programm' => $t->programm(), 'wechseln' => $t->wechseln(), 'vorn' => $regel['t2med_vorn'],
            'bis' => (int)strtotime(date('Y-m-d 23:59:59', self::jetzt()))];
    }

    /** Liegt an diesem PC eine Karte, deren Zugangsdaten für T2med nicht (mehr) freigegeben sind? Dann vergisst sie auch der Agent (ab 2.40.0). */
    public function t2medWeg(string $platz): bool {
        return $this->t2med()->an() && $this->db->one("SELECT 1 AS da FROM karten_lage l JOIN karten k ON k.id=l.karte WHERE l.platz=? AND NOT EXISTS (SELECT 1 FROM settings WHERE key='t2med.heute.'||k.user_id)", [$platz]) !== null;
    }

    /**
     * Anlernen: Anwendung anlegen (neue Karte) oder wiederfinden, mit dem Auslieferungsschlüssel (Nullen) prüfen, den Schlüssel dieser Praxis
     * schreiben und zur Kontrolle damit erneut prüfen. Eine früher hier angelernte Karte wird am eigenen Schlüssel wiedererkannt.
     */
    private function lernSchritt(string $id, array $z, array $platz, array $antworten): array {
        $lernen = $this->anlernen();
        if (!$lernen || isset($lernen['ergebnis'])) throw new Problem('Das Anlernen wurde beendet.', 409);
        $eigen = static fn(array $z): bool => ($z['schluessel'] ?? '') === 'eigen';
        if ($z['schritt'] === 'start') {
            if (count($antworten) !== 2) throw new Problem('Die Karte hat nicht geantwortet. Bitte neu auflegen.', 422);
            $uid = self::uid($antworten[0]);
            $schon = $this->db->one('SELECT u.login FROM karten k JOIN users u ON u.id=k.user_id WHERE k.uid_hash=?', [$this->uidHash($uid)]);
            if ($schon) throw new Problem('Diese Karte gehört schon zu „' . $schon['login'] . '“. Bitte dort zuerst entfernen.', 409);
            $z['uid'] = bin2hex($uid); $z['schritt'] = 'beginn';
            $st = Desfire::teilen($antworten[1])[1];
            if ($st === Desfire::OK) { $z['schluessel'] = 'eigen'; return $this->weiter($id, (string)$platz['id'], $z, [Desfire::apdu(0xaa, "\0")]); }
            if ($st !== Desfire::UNBEKANNT) throw new Problem('Die Karte antwortet nicht wie eine DESFire-Karte.', 422);
            // Neue Karte: Anwendung mit einem AES-Schlüssel anlegen (nur mit Schlüssel änderbar), auswählen, Prüfung beginnen.
            $z['schluessel'] = 'null'; $z['angelegt'] = true;
            return $this->weiter($id, (string)$platz['id'], $z, [Desfire::apdu(0x5a, "\0\0\0"), Desfire::apdu(0xca, Desfire::AID . "\x09\x81"), Desfire::apdu(0x5a, Desfire::AID), Desfire::apdu(0xaa, "\0")]);
        }
        $uid = (string)hex2bin((string)$z['uid']);
        $ziel = Desfire::schluessel($this->haupt(), $uid);
        $schluessel = $eigen($z) ? $ziel : Desfire::NULL_SCHLUESSEL;
        if ($z['schritt'] === 'beginn') {
            if (!$antworten) throw new Problem('Die Karte hat nicht geantwortet. Bitte neu auflegen.', 422);
            foreach (array_slice($antworten, 0, -1) as $a) {
                if (Desfire::teilen($a)[1] === Desfire::OK) continue;
                throw new Problem(!empty($z['gewechselt']) ? 'Der Schlüssel ließ sich nicht auf die Karte schreiben.'
                    : 'Auf dieser Karte lässt sich nichts anlegen. Sie ist vermutlich nicht mehr im Auslieferungszustand; bitte eine neue Karte nehmen.', 422);
            }
            $z['schritt'] = 'pruefung';
            return $this->pruefungSenden($id, $z, $platz, $schluessel, self::beginn($antworten[count($antworten) - 1]));
        }
        $ok = count($antworten) === 1 && self::bestaetigt($z, $schluessel, $antworten[0]);
        $z['schritt'] = 'beginn';
        if ($ok && $eigen($z)) {
            $this->db->query('INSERT INTO karten(id,user_id,uid_hash,name,erstellt) VALUES(?,?,?,?,?)', [bin2hex(random_bytes(8)), (int)$lernen['user_id'], $this->uidHash($uid), (string)$lernen['name'], self::jetzt()]);
            $wer = $this->db->one('SELECT login FROM users WHERE id=?', [(int)$lernen['user_id']]);
            return $this->ende($id, $z, $platz, true, 'Karte angelernt. Bitte abnehmen; zum Anmelden neu auflegen.', ['angelernt' => true, '_protokoll' => ['karte-angelernt', (string)($wer['login'] ?? '')]]);
        }
        if ($ok) {
            // Mit dem Auslieferungsschlüssel geprüft: jetzt den Schlüssel dieser Praxis schreiben und damit zur Kontrolle erneut prüfen.
            $sitzung = Desfire::sitzung((string)hex2bin((string)$z['a']), (string)hex2bin((string)$z['b']));
            $z['schluessel'] = 'eigen'; $z['gewechselt'] = true;
            return $this->weiter($id, (string)$platz['id'], $z, [Desfire::apdu(0xc4, Desfire::wechsel($sitzung, $ziel)), Desfire::apdu(0xaa, "\0")]);
        }
        if ($eigen($z) && empty($z['gewechselt']) && empty($z['null_versucht'])) {
            // Anwendung da, aber nicht unser Schlüssel: vielleicht wurde ein früheres Anlernen unterbrochen (noch Auslieferungsschlüssel).
            $z['schluessel'] = 'null'; $z['null_versucht'] = true;
            return $this->weiter($id, (string)$platz['id'], $z, [Desfire::apdu(0x5a, Desfire::AID), Desfire::apdu(0xaa, "\0")]);
        }
        throw new Problem(!empty($z['gewechselt']) ? 'Der neue Schlüssel wurde von der Karte nicht bestätigt. Bitte erneut anlernen.'
            : 'Diese Karte wurde schon an einem anderen Praxisherz-Server angelernt. Bitte eine neue Karte nehmen.', 409);
    }

    // ---- Aufliegende Karte --------------------------------------------------------------------------------------------
    /** Karte, die gerade auf dem Leser dieses Arbeitsplatzes liegt (geprüft, Agent meldet sich), mit Person. */
    public function lage(string $platz): ?array {
        $l = $this->db->one('SELECT l.platz, l.karte, l.seit, l.gesehen, l.abgemeldet, u.id AS user_id, u.login, u.display, u.admin FROM karten_lage l JOIN karten k ON k.id=l.karte JOIN users u ON u.id=k.user_id
            WHERE l.platz=? AND u.active=1', [$platz]);
        if (!$l || self::liegtSeit($this->db, $platz, (int)$l['gesehen']) < self::jetzt() - self::FRISCH) return null;
        unset($l['gesehen']);
        return $l;
    }

    /**
     * Letztes Lebenszeichen der aufliegenden Karte: aus dem Arbeitsspeicher, $stand ist der Wert der Datenbank. Fehlt es (Neustart des Servers), gilt
     * der ältere Stand der Datenbank – im Zweifel also „liegt nicht auf“, bis sich der Agent wenige Sekunden später meldet.
     */
    public static function liegtSeit(Database $db, string $platz, int $stand): int { return $db->fluechtig->gesehen('karte-' . $platz, $stand); }

    /** Nur für den Ablauf oben: Lebenszeichen merken, in der Datenbank höchstens stündlich. */
    private function liegtMerken(string $platz, int $stand): void {
        $jetzt = self::jetzt();
        if ($jetzt - self::liegtSeit($this->db, $platz, $stand) < 15 && $jetzt >= $stand) return;
        if ($jetzt - $stand < Arbeitsplaetze::MERKEN && $jetzt >= $stand && $this->db->fluechtig->sehen('karte-' . $platz, $stand, $jetzt)) return;
        $this->db->query('UPDATE karten_lage SET gesehen=? WHERE platz=?', [$jetzt, $platz]);
    }

    /** Lebenszeichen des Agents (bei jeder Abfrage): liegt die geprüfte Karte noch? Merkt es höchstens alle 15 Sekunden. */
    public function gesehen(string $platz, bool $liegt): ?string {
        $l = $this->db->one('SELECT gesehen FROM karten_lage WHERE platz=?', [$platz]);
        if (!$l) return null;
        if (!$liegt) return $this->entfernt($platz);
        $this->liegtMerken($platz, (int)$l['gesehen']);
        return null;
    }

    /** Karte abgenommen: Sitzungen dieses Lesers beenden. Liefert den Anmeldenamen, wenn eine Karte lag. */
    public function entfernt(string $platz): ?string {
        return $this->db->transaction(function () use ($platz): ?string {
            $l = $this->db->one('SELECT u.id, u.login FROM karten_lage l JOIN karten k ON k.id=l.karte JOIN users u ON u.id=k.user_id WHERE l.platz=?', [$platz]);
            $this->sitzungenBeenden($platz);
            $this->db->query('DELETE FROM karten_lage WHERE platz=?', [$platz]);
            if ($l) Kartensperre::aktiv($this->db, (int)$l['id']);
            return $l ? (string)$l['login'] : null;
        });
    }

    private function sitzungenBeenden(string $platz): void {
        $this->db->query('DELETE FROM sessions WHERE token_hash IN (SELECT token_hash FROM karten_sitzungen WHERE platz=?)', [$platz]);
        $this->db->query('DELETE FROM karten_sitzungen WHERE platz=?', [$platz]);
    }

    private function alleAbmelden(): void {
        $this->db->query('DELETE FROM sessions WHERE token_hash IN (SELECT token_hash FROM karten_sitzungen)');
        $this->db->query('DELETE FROM karten_sitzungen');
        $this->db->query('DELETE FROM karten_lage');
    }

    /** Sitzung an die aufliegende Karte binden: Sie endet, sobald die Karte abgenommen wird. */
    public function sitzungBinden(string $token, array $lage): void {
        $this->db->query('INSERT OR REPLACE INTO karten_sitzungen(token_hash,platz,karte) VALUES(?,?,?)', [hash('sha256', $token), $lage['platz'], $lage['karte']]);
    }

    /**
     * Sitzung ohne Karte in einem Browser am Leser (z. B. mit Passwort angemeldet, bevor die Karte lag): Liegt dort die Karte derselben
     * Person, wird die Sitzung jetzt an sie gebunden (endet beim Abnehmen oder Wechsel). Hat nach dieser Anmeldung eine andere Person ihre
     * Karte aufgelegt, endet die Sitzung; die Anmeldeseite meldet dann die neue Person an – aber nur, wenn die angemeldete Person selbst eine
     * Karte hat (ein Stempel-Terminal ohne eigene Karte bleibt angemeldet, während dort Karten aufgelegt werden). Eine von Hand abgemeldete
     * Karte zählt nicht.
     */
    public function sitzungAbgleichen(string $token, string $platz): void {
        $h = hash('sha256', $token);
        if ($this->db->one('SELECT 1 AS da FROM karten_sitzungen WHERE token_hash=?', [$h])) return;
        $s = $this->db->one("SELECT user_id, created_at FROM sessions WHERE token_hash=? AND stage='full'", [$h]);
        if (!$s) return;
        $l = $this->lage($platz);
        if (!$l || (int)$l['abgemeldet'] === 1) return;
        if ((int)$l['user_id'] === (int)$s['user_id']) { $this->sitzungBinden($token, $l); return; }
        if ((int)$l['seit'] < (int)$s['created_at'] || !$this->db->one('SELECT 1 AS da FROM karten WHERE user_id=?', [(int)$s['user_id']])) return;
        $this->db->query('DELETE FROM sessions WHERE token_hash=?', [$h]);
    }

    /** Von Hand abgemeldet, während die Karte noch liegt: nicht sofort wieder anmelden (erst nach Abnehmen und Auflegen oder auf Knopfdruck). */
    public function abgemeldet(?string $token): void {
        if (!$token) return;
        $s = $this->db->one('SELECT platz FROM karten_sitzungen WHERE token_hash=?', [hash('sha256', $token)]);
        if ($s) $this->db->query('UPDATE karten_lage SET abgemeldet=1 WHERE platz=?', [$s['platz']]);
    }

    public function wiederAnmelden(string $platz): void { $this->db->query('UPDATE karten_lage SET abgemeldet=0 WHERE platz=?', [$platz]); }

    // ---- Browser am Leser ---------------------------------------------------------------------------------------------
    /** Diesen Browser mit dem Leser eines Arbeitsplatzes verbinden. Liefert den Wert für das Cookie (steht hier nur als SHA-256). */
    public function browserVerbinden(string $platz): string {
        if (!$this->db->one('SELECT id FROM arbeitsplaetze WHERE id=?', [$platz])) throw new Problem('Arbeitsplatz nicht gefunden.', 404);
        $wert = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->db->query('INSERT INTO karten_browser(hash,platz,erstellt) VALUES(?,?,?)', [hash('sha256', $wert), $platz, time()]);
        return $wert;
    }

    public function browserPlatz(string $cookie): ?string {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $cookie)) return null;
        $b = $this->db->one('SELECT platz FROM karten_browser WHERE hash=?', [hash('sha256', $cookie)]);
        return $b ? (string)$b['platz'] : null;
    }

    public function browserTrennen(string $platz): void { $this->db->query('DELETE FROM karten_browser WHERE platz=?', [$platz]); }

    /** @return array<string,int> Arbeitsplatz → Zahl der verbundenen Browser */
    public function browserZahl(): array {
        $out = [];
        foreach ($this->db->query('SELECT platz, COUNT(*) n FROM karten_browser GROUP BY platz')->fetchAll() as $r) $out[(string)$r['platz']] = (int)$r['n'];
        return $out;
    }

    public static function cookie(string $wert): string {
        return self::COOKIE . '=' . $wert . '; Path=/; Secure; HttpOnly; SameSite=Strict; Max-Age=' . ($wert === '' ? 0 : 63072000);
    }
}
