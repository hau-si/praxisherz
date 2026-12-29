<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Nach dem Arbeitstag gilt die Mitarbeiterkarte erst wieder mit Passwort: für die Anmeldung („Einmal am Tag auch das Passwort“) und für die
 * Anmeldung in T2med. Gilt nur für Personen mit angelernter Karte und nur, solange die Kartenanmeldung an ist (Einstellung karte.feierabend, ab Werk an):
 *
 *  - ausgestempelt (Modul Personal: ausgestempelt.json; am Sichtschutz sofort): Karte gesperrt. Offene Seiten bleiben, bis zehn Minuten niemand etwas tut.
 *  - Dienst im veröffentlichten Dienstplan: zwei Stunden nach dem letzten Dienstende Karte gesperrt und abgemeldet. Wer dann noch arbeitet, wird
 *    nicht mitten heraus abgemeldet, sondern nach zehn Minuten Ruhe.
 *  - an dem Tag kein Dienst (oder nach diesem Zeitpunkt neu angemeldet): zwei Stunden ohne Aktivität.
 *
 * Gesperrt heißt: gemerktes Passwort des Tages und Tageskopie für T2med sind gelöscht; erst eine volle Anmeldung legt sie neu an. Gemerkte Geräte
 * („Angemeldet bleiben“, z. B. das eigene Handy) bleiben angemeldet und zählen auch nicht als Aktivität in der Praxis.
 * Ohne eigenen Zeitgeber: Web ruft durchgang() bei jeder Anfrage auf, gerechnet wird höchstens einmal je Minute und gleich nach jedem Stempeln.
 */
final class Kartensperre {
    public const NACH_DIENST = 7200;
    public const OHNE_AKTIVITAET = 7200;
    public const RUHE = 600;
    private const TAKT = 60;
    private const MAX_BYTES = 262144;
    /** Nur für Tests: anderer Ordner. */
    public static ?string $ordner = null;

    public function __construct(private Database $db) {}

    private static function jetzt(): int { return Auth::$now ?? time(); }

    public function an(): bool { return ($this->db->setting('karte.feierabend') ?? '1') === '1'; }

    public static function datei(): string {
        return (self::$ordner ?? (((string)getenv('PRAXISHERZ_ARBEITSPLATZ_SPOOL') ?: '/var/spool/praxisherz/arbeitsplatz') . '/personal')) . '/ausgestempelt.json';
    }

    /** Diese Person hat gerade etwas getan (Seite geöffnet, Karte aufgelegt oder abgenommen). Nur im Arbeitsspeicher; fehlt es, gilt die Zeit der Sitzung. */
    public static function aktiv(Database $db, int $uid): void { $db->fluechtig->schreiben('aktiv-' . $uid, (string)self::jetzt()); }

    /** Karte sperren: Anmeldung und T2med erst wieder nach einer vollen Anmeldung. @return bool ob es etwas zu sperren gab */
    public function sperren(int $uid): bool {
        return $this->db->query('DELETE FROM settings WHERE key IN (?,?)', ['karte.pw.' . $uid, 't2med.heute.' . $uid])->rowCount() > 0;
    }

    private function abmelden(int $uid): bool {
        $this->db->query("DELETE FROM karten_sitzungen WHERE token_hash IN (SELECT token_hash FROM sessions WHERE user_id=? AND remember=0 AND stage='full')", [$uid]);
        $weg = $this->db->query("DELETE FROM sessions WHERE user_id=? AND remember=0 AND stage='full'", [$uid])->rowCount() > 0;
        // Genügt die Karte allein, meldete die liegende Karte sonst nach zwei Sekunden wieder an
        if ($weg && $this->db->setting('karte.passwort') === 'nie') $this->db->query('UPDATE karten_lage SET abgemeldet=1 WHERE karte IN (SELECT id FROM karten WHERE user_id=?)', [$uid]);
        return $weg;
    }

    /** Alle Personen mit Karte prüfen. @return list<string> Anmeldenamen, für die jetzt gesperrt oder abgemeldet wurde */
    public function durchgang(): array {
        if (!$this->an()) return [];
        $jetzt = self::jetzt();
        $datei = self::datei();
        clearstatcache(true, $datei);
        $s = Qualifikationen::$modul ? @stat($datei) : false;
        $kennung = $s ? $s['ino'] . '-' . $s['mtime'] . '-' . $s['size'] : '-';
        $alt = explode('|', (string)$this->db->fluechtig->lesen('kartensperre'));
        if (count($alt) === 2 && $alt[1] === $kennung && abs($jetzt - (int)$alt[0]) < self::TAKT) return [];
        $this->db->fluechtig->schreiben('kartensperre', $jetzt . '|' . $kennung);
        $personen = $this->db->query("SELECT u.id, u.login,
                (SELECT value FROM settings WHERE key='karte.pw.'||u.id) AS pw,
                EXISTS(SELECT 1 FROM settings WHERE key='t2med.heute.'||u.id) AS t2med,
                (SELECT MAX(created_at) FROM sessions WHERE user_id=u.id AND remember=0 AND stage='full') AS seit,
                (SELECT MAX(last_used) FROM sessions WHERE user_id=u.id AND remember=0 AND stage='full') AS benutzt
            FROM users u WHERE u.id IN (SELECT user_id FROM karten)")->fetchAll();
        $gestempelt = $s ? self::lesen($datei) : [];
        $out = [];
        foreach ($personen as $p) if ($this->pruefen($p, $gestempelt[(string)$p['login']] ?? null, $jetzt)) $out[] = (string)$p['login'];
        return $out;
    }

    /** @param ?array{geht:int,da:bool} $stempel */
    private function pruefen(array $p, ?array $stempel, int $jetzt): bool {
        $uid = (int)$p['id'];
        $pw = (int)$p['pw'];
        $seit = (int)$p['seit'];
        if ($pw === 0 && $seit === 0 && !$p['t2med']) return false;
        $getan = false;
        $ruhe = $jetzt - max($pw, $seit, (int)$p['benutzt'], (int)$this->db->fluechtig->lesen('aktiv-' . $uid));
        if ($stempel !== null && $stempel['geht'] <= $jetzt) {
            if ($stempel['geht'] >= $pw) $getan = $this->sperren($uid);
            if (!$stempel['da'] && $stempel['geht'] >= $seit && $ruhe >= self::RUHE) $getan = $this->abmelden($uid) || $getan;
            if ($getan) return true;
        }
        if ($ruhe < self::RUHE) return false;
        // Der letzte Dienst des Tages, an dem sich die Person zuletzt angemeldet hat. Wer sich nach Ablauf neu anmeldet, fällt unter „zwei Stunden ohne Aktivität“.
        $anker = max($pw, $seit);
        $ende = $anker > 0 ? self::dienstende((string)$p['login'], date('Y-m-d', $anker)) : 0;
        $faellig = $ende > 0 && $anker < $ende + self::NACH_DIENST ? $jetzt >= $ende + self::NACH_DIENST : $ruhe >= self::OHNE_AKTIVITAET;
        if (!$faellig) return false;
        $gesperrt = $this->sperren($uid);
        return $this->abmelden($uid) || $gesperrt;
    }

    /** Ende des letzten veröffentlichten Dienstes an diesem Tag, 0 = kein Dienst (oder kein Modul Personal). */
    private static function dienstende(string $login, string $tag): int {
        $bis = 0;
        foreach (Qualifikationen::$modul ? Kalenderebenen::lesen($tag)['dienste'] ?? [] : [] as $d) if ($d['login'] === $login) $bis = max($bis, $d['bis']);
        return $bis > 0 ? (int)strtotime($tag . sprintf(' %02d:%02d:00', intdiv($bis, 60), $bis % 60)) : 0;   // Uhrzeit statt Minuten seit Mitternacht (Zeitumstellung); 24:00 = nächster Tag
    }

    /** ausgestempelt.json: je Person der letzte Augenblick des Ausstempelns und ob sie wieder da ist. @return array<string,array{geht:int,da:bool}> */
    private static function lesen(string $datei): array {
        if ((int)@filesize($datei) > self::MAX_BYTES) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        $o = [];
        foreach (is_array($d) && ($d['format'] ?? 0) === 1 && is_array($d['personen'] ?? null) ? array_slice($d['personen'], 0, 300) : [] as $z) {
            if (!is_array($z) || !is_string($z['login'] ?? null) || !preg_match('/^[a-z0-9._-]{1,64}$/D', $z['login']) || !is_int($z['geht'] ?? null) || $z['geht'] <= 0) continue;
            $o[$z['login']] = ['geht' => $z['geht'], 'da' => ($z['da'] ?? false) === true];
        }
        return $o;
    }
}
