<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Wunsch nach Zusatzwerten an einem Termin, aus dem Fragebogen „Blutabnahme“ (Terminbogen::annehmen). Ein Wunsch, kein Vertrag: Beträge und Rechnung sind Sache der Kasse, hier steht nur, was der Patient angekreuzt und
 * als Preis gelesen hat. Er folgt dem Termin (umziehen), ruht mit der Absage von selbst (es zählt der Stand des Termins) und gehört nie einem anderen Patienten (weg).
 */
final class Laborwunsch {
    private const ZWECK = 'labor';
    /** Noch nichts gewählt */
    public const LEER = ['stand' => '', 'anlass' => ['id' => '', 'name' => ''], 'versicherung' => '', 'pakete' => [], 'frei' => ''];
    private const VERSICHERUNG = ['', 'kasse', 'hzv', 'privat', 'andere'];

    /** Angaben aus der Antwort des Moduls Fragebogen: nur bekannte Felder in bekannter Form, sonst null. @return array{stand:string, anlass:array{id:string,name:string}, versicherung:string, pakete:list<array>, frei:string}|null */
    public static function pruefen(mixed $d): ?array {
        if (!is_array($d) || !is_array($d['anlass'] ?? null) || !is_array($d['pakete'] ?? null)) return null;
        $t = static fn(mixed $x, int $max): string => is_string($x) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $x)), 0, $max) : '';
        $id = static fn(mixed $x): string => is_string($x) && preg_match('/^[a-z0-9-]{1,40}$/D', $x) ? $x : '';
        $pakete = [];
        foreach (array_slice($d['pakete'], 0, 100) as $p) if (is_array($p) && ($i = $id($p['id'] ?? null)) !== '' && ($n = $t($p['name'] ?? null, 80)) !== '' && in_array($p['rechnung'] ?? '', ['praxis', 'labor'], true) && is_int($p['preis_cents'] ?? null) && $p['preis_cents'] >= 0)
            $pakete[$i] = ['id' => $i, 'name' => $n, 'rechnung' => $p['rechnung'], 'preis_cents' => $p['preis_cents']];
        return ['stand' => preg_match('/^[0-9a-f]{16}$/D', $t($d['stand'] ?? '', 20)) ? $d['stand'] : '', 'anlass' => ['id' => $id($d['anlass']['id'] ?? null), 'name' => $t($d['anlass']['name'] ?? '', 200)],
            'versicherung' => in_array($d['versicherung'] ?? '', self::VERSICHERUNG, true) ? (string)($d['versicherung'] ?? '') : '', 'pakete' => array_values($pakete), 'frei' => $t($d['frei'] ?? '', 500)];
    }

    public static function packen(\PraxisherzModul $k, array $d): string { return $k->verschluesseln(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::ZWECK); }

    /** Neueste Antwort des Patienten an den Termin (in der Schreibsperre). Ist schon unterschrieben, bleibt alles, wie es ist; eine ältere Antwort überholt nie eine neuere. Was das Team an Einzelwerten ergänzt hat, bleibt dabei. $d = pruefen() */
    public static function uebernehmen(\PraxisherzModul $k, int $termin, array $d, int $zeit): bool {
        // Hat die Kasse die Unterschrift schon gemeldet? Sonst überholte die Antwort einen Vertrag, von dem der Kalender noch nichts weiß.
        if ($da = self::am($k, $termin)) { Laborauftrag::einholen(true, $da['kennung']); $d += array_intersect_key($da, ['werte' => 1, 'laborwerte' => 1, 'gespraech' => 1]); }
        return Speicher::tun("INSERT INTO laborwuensche(termin, kennung, daten, quelle, geaendert) VALUES(CAST(? AS INTEGER), ?, ?, 'patient', CAST(? AS INTEGER))
            ON CONFLICT(termin) DO UPDATE SET daten = excluded.daten, quelle = 'patient', geaendert = excluded.geaendert, fassung = fassung + 1, gesehen = 0 WHERE vertrag = '' AND abgenommen = 0 AND geaendert <= excluded.geaendert",
            [$termin, bin2hex(random_bytes(16)), self::packen($k, $d), $zeit]) > 0;
    }

    /** Der Wunsch gehört zum Termin, der gerade gilt: verlegt, zurückgenommen oder nach einer Absage neu gebucht. Kennung und Fassung bleiben. */
    public static function umziehen(int $von, int $nach): void {
        if ($von === $nach || !Speicher::zahl('SELECT COUNT(*) FROM laborwuensche WHERE termin = ?', [$von])) return;
        self::weg($nach);
        Speicher::tun('UPDATE laborwuensche SET termin = CAST(? AS INTEGER) WHERE termin = ?', [$nach, $von]);
    }

    /**
     * Zuordnen am Termin: Ist es sicher noch derselbe Patient? Hier hängen Gesundheitsangaben, Vertrag und Geld daran, deshalb strenger als beim übrigen Bogen: gleiche Patientennummer, sonst gleicher Name
     * UND gleiches Geburtsdatum; nur ein bisher fehlendes Geburtsdatum darf dazukommen. Zwillinge und Namensvettern bekommen so nie den Wunsch des anderen.
     */
    public static function zugeordnet(int $termin, array $vorher, array $jetzt): void {
        if ($vorher['nachname'] === Angaben::OHNE_NAMEN) return;                                      // am Telefon gebucht, bisher ohne Namen
        $n = static fn(array $p): string => ltrim((string)$p['nummer'], '0');
        $name = static fn(array $p): string => mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $p['vorname'] . ' ' . $p['nachname'])));
        $gleich = $n($vorher) !== '' && $n($jetzt) !== '' ? $n($vorher) === $n($jetzt) : $name($vorher) === $name($jetzt) && in_array($vorher['geburtsdatum'], ['', $jetzt['geburtsdatum']], true);
        if (!$gleich) self::weg($termin);
    }

    /** Der Termin gehört jetzt jemand anderem: Was der eine angekreuzt hat, steht nie beim anderen. */
    public static function weg(int $termin): void { Speicher::tun('DELETE FROM laborwuensche WHERE termin = ?', [$termin]); }

    /** Mit dem Teil des Teams (Laborauftrag::team). @return array{kennung:string, fassung:int, quelle:string, gesehen:bool, vertrag:string, zahlung:string, abgenommen:int, abgenommen_von:string, ohne:bool, geaendert:int, stand:string, anlass:array{id:string,name:string}, versicherung:string, pakete:list<array>, frei:string, werte:list<string>, laborwerte:list<array>, gespraech:bool, eigene:list<string>}|null */
    public static function am(\PraxisherzModul $k, int $termin): ?array {
        $z = Speicher::zeile('SELECT * FROM laborwuensche WHERE termin = ?', [$termin]);
        try { $roh = $z ? json_decode($k->entschluesseln((string)$z['daten'], self::ZWECK), true) : null; $d = self::pruefen($roh); } catch (\Throwable) { $d = null; }
        return !$d ? null : ['kennung' => (string)$z['kennung'], 'fassung' => (int)$z['fassung'], 'quelle' => (string)$z['quelle'], 'gesehen' => (bool)$z['gesehen'], 'vertrag' => (string)$z['vertrag'], 'zahlung' => (string)$z['zahlung'], 'abgenommen' => (int)$z['abgenommen'],
            'abgenommen_von' => (string)$z['abgenommen_von'], 'ohne' => (bool)$z['ohne'], 'geaendert' => (int)$z['geaendert']] + $d + Laborauftrag::team($roh);
    }
}
