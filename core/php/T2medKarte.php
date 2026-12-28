<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Anmeldung in T2med mit der Mitarbeiterkarte (freiwillig, Vorgabe aus).
 *
 * Jede Person hinterlegt unter „Mein Konto“ selbst ihren T2med-Benutzernamen und ihr T2med-Passwort. Gespeichert wird beides doppelt
 * verschlüsselt: innen mit einem Schlüssel aus dem eigenen Praxisherz-Passwort (Argon2id), außen mit dem Schlüssel der Basis. Ohne das
 * Praxisherz-Passwort kann niemand die Daten lesen – kein Admin, keine kopierte Datenbank, keine Sicherung.
 *
 * Meldet sich die Person mit ihrem Passwort an, legt die Basis eine Tageskopie an (nur mit dem Schlüssel der Basis verschlüsselt, gilt bis
 * Mitternacht). Nur mit dieser Tageskopie und einer am Server geprüften Karte (DESFire, nicht nur die Kartennummer) bekommt der Agent des PCs
 * die Zugangsdaten über seine eigene, mit Zertifikat gesicherte Verbindung. Er hält sie nur im Arbeitsspeicher, solange die Karte liegt,
 * und tippt sie nur in das erkannte Anmeldefenster von T2med – das Passwort nur, wenn der Cursor nachweislich im Passwortfeld steht
 * (docs/KARTENANMELDUNG.md). Geheimnisse stehen nie im Protokoll.
 */
final class T2medKarte {
    /** Gibt der Server die Zugangsdaten an den Agent? (Ab Agent 2.11.0 erkennt er die Maske an Titel und Aussehen, ab 2.12.0 wechselt er bei Kartenwechsel.) Tests schalten es ab. */
    public static bool $agentBereit = true;
    public const TITEL_VORGABE = 'T2med';
    public const BENUTZER_MAX = 80;
    public const PASSWORT_MAX = 128;
    public const TITEL_MAX = 80;
    /** Steuerzeichen und Zeilenumbrüche nie (der Agent tippt sie Zeichen für Zeichen). */
    private const TEXT = '/^[^\x00-\x1f\x7f]+$/u';
    private const PROGRAMM = '/^[A-Za-z0-9 ._()-]{0,60}$/';

    public function __construct(private Database $db, private Secrets $secrets) {}

    private static function jetzt(): int { return Auth::$now ?? time(); }

    // ---- Einstellungen (Admin) ------------------------------------------------------------------------------------
    /** Grundsätzlich erlaubt? Zusätzlich muss es je PC eingeschaltet sein (Karten::platzRegel). */
    public function an(): bool { return $this->db->setting('karte.t2med') === '1'; }

    /** Titel des T2med-Fensters, genau (Groß-/Kleinschreibung egal). Anmeldemaske und Hauptfenster heißen beide „T2med“; der Agent unterscheidet am Aussehen. */
    public function titel(): string { return (string)($this->db->setting('karte.t2med.titel') ?? self::TITEL_VORGABE); }

    /** Auch wechseln, wenn unbekannt ist, wer in T2med angemeldet ist (Strg+Umschalt+Q im Hauptfenster). Vorgabe aus. Bei Kartenwechsel wechselt der Agent immer. */
    public function wechseln(): bool { return $this->db->setting('karte.t2med.wechseln') === '1'; }

    /** Name des Programms (z. B. „javaw.exe“), leer = beliebig. */
    public function programm(): string { return (string)($this->db->setting('karte.t2med.programm') ?? ''); }

    public function einstellen(bool $an, string $titel, string $programm, bool $wechseln = false): void {
        $titel = trim($titel);
        $programm = trim($programm);
        if ($titel !== '' && (mb_strlen($titel) > self::TITEL_MAX || !preg_match(self::TEXT, $titel))) throw new Problem('Fenstertitel: höchstens ' . self::TITEL_MAX . ' Zeichen, ohne Zeilenumbruch.', 422);
        if (!preg_match(self::PROGRAMM, $programm)) throw new Problem('Programmname: nur Buchstaben, Ziffern, Punkt, Bindestrich (z. B. javaw.exe).', 422);
        if ($an && mb_strlen($titel) < 3) throw new Problem('Bitte den Titel des T2med-Fensters eintragen (mindestens 3 Zeichen, Vorgabe „T2med“).', 422);
        $this->db->store('karte.t2med.titel', $titel);
        $this->db->store('karte.t2med.programm', $programm);
        $this->db->store('karte.t2med.wechseln', $wechseln ? '1' : '0');
        $this->db->store('karte.t2med', $an ? '1' : '0');
        if (!$an) $this->db->query("DELETE FROM settings WHERE key LIKE 't2med.heute.%'");
    }

    // ---- Zugangsdaten je Person -------------------------------------------------------------------------------------
    public function hinterlegt(int $uid): bool { return $this->db->setting('t2med.anm.' . $uid) !== null; }

    /** Zeitpunkt des Hinterlegens oder 0. */
    public function seit(int $uid): int {
        $s = $this->db->setting('t2med.anm.' . $uid);
        if ($s === null) return 0;
        try { return (int)(json_decode($this->secrets->decrypt($s, 't2med-anm:' . $uid), true)['seit'] ?? 0); } catch (\RuntimeException) { return 0; }
    }

    /** Ist heute schon entsperrt (Anmeldung mit Passwort)? */
    public function entsperrt(int $uid): bool { return $this->heute($uid) !== null; }

    /** Der Aufrufer hat $eigenes (Praxisherz-Passwort) schon geprüft. */
    public function speichern(int $uid, string $benutzer, string $passwort, string $eigenes): void {
        $benutzer = trim($benutzer);
        if ($benutzer === '' || mb_strlen($benutzer) > self::BENUTZER_MAX || !preg_match(self::TEXT, $benutzer)) throw new Problem('T2med-Benutzername fehlt oder ist zu lang.', 422);
        if ($passwort === '' || mb_strlen($passwort) > self::PASSWORT_MAX || !preg_match(self::TEXT, $passwort)) throw new Problem('T2med-Passwort fehlt oder enthält Zeichen, die sich nicht tippen lassen.', 422);
        $this->ablegen($uid, ['b' => $benutzer, 'p' => $passwort], $eigenes, self::jetzt());
        $this->heuteMerken($uid, $benutzer, $passwort);   // gerade mit Passwort bestätigt: gilt heute schon
    }

    public function loeschen(int $uid): void {
        $this->db->query('DELETE FROM settings WHERE key IN (?,?)', ['t2med.anm.' . $uid, 't2med.heute.' . $uid]);
    }

    /** Nach der Anmeldung mit Passwort: Tageskopie anlegen. Falsches Passwort oder beschädigte Daten: still nichts. */
    public function entsperren(int $uid, string $passwort): bool {
        $d = $this->oeffnen($uid, $passwort);
        if ($d === null) return false;
        $this->heuteMerken($uid, $d['b'], $d['p']);
        return true;
    }

    /** Neues Praxisherz-Passwort: neu verschlüsseln (das alte ist geprüft). Geht das nicht, werden die Daten gelöscht. */
    public function umschluesseln(int $uid, string $alt, string $neu): void {
        if (!$this->hinterlegt($uid)) return;
        $d = $this->oeffnen($uid, $alt);
        if ($d === null) { $this->loeschen($uid); return; }
        $this->ablegen($uid, ['b' => $d['b'], 'p' => $d['p']], $neu, (int)$d['seit']);
    }

    /**
     * Zugangsdaten für den Agent, nur mit heutiger Tageskopie. @return array{benutzer:string, passwort:string}|null
     */
    public function heute(int $uid): ?array {
        $s = $this->db->setting('t2med.heute.' . $uid);
        if ($s === null) return null;
        try { $d = json_decode($this->secrets->decrypt($s, 't2med-heute:' . $uid), true); } catch (\RuntimeException) { $d = null; }
        if (!is_array($d) || ($d['tag'] ?? '') !== date('Y-m-d', self::jetzt()) || !is_string($d['b'] ?? null) || !is_string($d['p'] ?? null)) {
            $this->db->query('DELETE FROM settings WHERE key=?', ['t2med.heute.' . $uid]);
            return null;
        }
        return ['benutzer' => $d['b'], 'passwort' => $d['p']];
    }

    private function heuteMerken(int $uid, string $benutzer, string $passwort): void {
        $this->db->store('t2med.heute.' . $uid, $this->secrets->encrypt((string)json_encode(['tag' => date('Y-m-d', self::jetzt()), 'b' => $benutzer, 'p' => $passwort]), 't2med-heute:' . $uid));
    }

    private function ablegen(int $uid, array $daten, string $eigenes, int $seit): void {
        $salz = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $key = self::schluessel($eigenes, $salz);
        $innen = sodium_crypto_secretbox((string)json_encode($daten), $nonce, $key);
        sodium_memzero($key);
        $this->db->store('t2med.anm.' . $uid, $this->secrets->encrypt((string)json_encode(['s' => base64_encode($salz), 'n' => base64_encode($nonce), 'c' => base64_encode($innen), 'seit' => $seit]), 't2med-anm:' . $uid));
    }

    /** @return array{b:string,p:string,seit:int}|null */
    private function oeffnen(int $uid, string $eigenes): ?array {
        $s = $this->db->setting('t2med.anm.' . $uid);
        if ($s === null) return null;
        try { $a = json_decode($this->secrets->decrypt($s, 't2med-anm:' . $uid), true); } catch (\RuntimeException) { return null; }
        $salz = base64_decode((string)($a['s'] ?? ''), true);
        $nonce = base64_decode((string)($a['n'] ?? ''), true);
        $c = base64_decode((string)($a['c'] ?? ''), true);
        if (!is_string($salz) || strlen($salz) !== SODIUM_CRYPTO_PWHASH_SALTBYTES || !is_string($nonce) || strlen($nonce) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES || !is_string($c)) return null;
        $key = self::schluessel($eigenes, $salz);
        $klar = sodium_crypto_secretbox_open($c, $nonce, $key);
        sodium_memzero($key);
        $d = $klar === false ? null : json_decode($klar, true);
        if (!is_array($d) || !is_string($d['b'] ?? null) || !is_string($d['p'] ?? null)) return null;
        return ['b' => $d['b'], 'p' => $d['p'], 'seit' => (int)($a['seit'] ?? 0)];
    }

    private static function schluessel(string $passwort, string $salz): string {
        return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $passwort, $salz, SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    }
}
