<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Automatischer Anruf vor einem Termin (Ablauf am Telefon: lib/kzf_terminanruf.py). Wen, wann und wie oft entscheidet das Modul Kalender, dort wird er auch eingeschaltet. Hier: jede Minute
 * der Zustand für den Kalender (ansage/telefon.json), fehlende Ansagen anstoßen und einen fälligen Anruf beginnen. Austausch: docs/MODUL-SCHNITTSTELLE.md, „Erinnerungsanruf“.
 */
final class Terminanruf {
    /** Feste Ansagen; gleich TEXTE in lib/kzf_terminanruf.py (Test) */
    public const ANSAGEN = ['gruss', 'geburt', 'geburt_nochmal', 'falsch', 'termin', 'wahl', 'ungueltig', 'sicher', 'moment', 'ende_1', 'ende_2', 'ende_3', 'ende_9', 'offen', 'schluss'];
    private const MAX_DATEI = 20000;
    private const NOCHMAL = 3600;         // fehlende Ansagen je Stand höchstens so oft neu anstoßen
    private const ERNEUERN = 600;         // telefon.json auch ohne Änderung so oft
    private const MAX_FEHLT = 200;
    private const MAX_ART = 60;           // gleich MAX_ART in lib/kzf_terminanruf.py

    private static function ordner(): string { return Kalendertermin::$austausch . '/ansage'; }

    private static function lesen(string $name): ?array {
        $f = self::ordner() . '/' . $name;
        if (!@is_file($f) || is_link($f) || (int)@filesize($f) > self::MAX_DATEI) return null;
        $d = json_decode((string)@file_get_contents($f), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 ? $d : null;
    }

    private static function ansagen(): string { return Anlage::$data . '/kienzlefon/terminanruf'; }
    private static function da(string $name): bool { return is_file(self::ansagen() . '/' . $name . '.ulaw'); }

    /**
     * Fehlende Ansagen: feste; Uhrzeiten getrennt, denn andere Anrufe gehen schon; Terminarten ohne Ansage oder noch mit altem Namen (ohne sie geht der Anruf auch, er nennt die Art dann nicht).
     * @return array{fest:list<string>, zeiten:list<string>, arten:list<string>}
     */
    public static function fehlende(array $bereit): array {
        $arten = [];
        foreach (is_array($bereit['arten'] ?? null) ? $bereit['arten'] : [] as $k => $name)
            if (preg_match('/^[a-z0-9]{1,30}$/D', (string)$k) && is_string($name) && ($name = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', $name)), 0, self::MAX_ART)) !== '') $arten['art-' . $k] = 'Terminart: ' . $name . '.';
        $zeiten = array_filter(is_array($bereit['ansagen'] ?? null) ? $bereit['ansagen'] : [], static fn($x): bool => is_string($x) && preg_match('/^(morgen|[1-5])-(0\d|1[0-4])\d\d$/D', $x) && !self::da('z-' . $x));
        return ['fest' => array_values(array_filter(self::ANSAGEN, static fn(string $n): bool => !self::da($n))), 'zeiten' => array_slice(array_values($zeiten), 0, self::MAX_FEHLT), 'arten' => Akut::veraltet(self::ansagen(), $arten)];
    }

    /** Der erste Grund, aus dem nicht angerufen werden kann; sonst ok */
    private static function zustand(array $cfg, array $fehlt): string {
        return match (true) {
            !($cfg['kienzlefon']['aktiv'] ?? false) || !Einfach::einstellungen($cfg)['an'] => 'ablauf',
            ($fehlt['fest'] || $fehlt['zeiten']) && !Anlage::ttsBereit() => 'stimme',
            ($cfg['leitungen'] ?? []) === [] => 'leitung',
            $fehlt['fest'] !== [] || $fehlt['zeiten'] !== [] => 'ansagen',
            default => 'ok',
        };
    }

    /** Jede Minute (Haken anrufliste). Ohne den Ordner des Kalenders geschieht nichts; solange dort nichts eingeschaltet ist, stehen dort nur die eigenen Geräte für den Probeanruf, geschrieben bei Änderungen. */
    public static function lauf(): void {
        $b = !is_link(self::ordner()) && @is_dir(self::ordner()) ? self::lesen('bereit.json') : null;
        if ($b === null) return;
        $an = ($b['an'] ?? false) === true;
        $cfg = Anlage::laden();
        $fehlt = $an ? self::fehlende($b) : ['fest' => [], 'zeiten' => [], 'arten' => []];
        $stand = self::zustand($cfg, $fehlt);
        // Fehlt etwas Festes, geht noch kein Anruf: dann ohne Liste
        $neu = (string)json_encode(['format' => 1, 'stand' => $stand, 'bereit' => hash('sha256', (string)@file_get_contents(self::ordner() . '/bereit.json')), 'fehlt' => $fehlt['fest'] ? [] : $fehlt['zeiten'],
            'telefone' => array_map(static fn(array $x): array => ['nummer' => (string)$x['nummer'], 'name' => (string)($x['name'] ?? '')], array_values(array_filter($cfg['nebenstellen'] ?? [], static fn($x): bool => is_array($x) && !empty($x['nummer']))))], JSON_UNESCAPED_UNICODE);
        $f = self::ordner() . '/telefon.json';
        clearstatcache(true, $f);
        if (@file_get_contents($f) !== $neu || ($an && abs(time() - (int)@filemtime($f)) > self::ERNEUERN)) Anlage::atomar($f, $neu, 0660);
        if (!$an) return;
        if ($stand === 'ansagen' || ($stand === 'ok' && $fehlt['arten'] && Anlage::ttsBereit())) self::ansagenNachholen($fehlt);
        self::anrufen();
    }

    /** Ist ein Anruf fällig? Jede Kennung höchstens einmal; gemerkt vor dem Wählen. */
    private static function anrufen(): void {
        $d = self::lesen('ruf.json');
        $ruf = $d['ruf'] ?? null; $bis = $d['bis'] ?? null;
        if (!is_string($ruf) || !preg_match('/^[0-9a-f]{32}$/D', $ruf) || !is_int($bis) || $bis < time() || $bis > time() + 600) return;
        $merk = Anlage::$data . '/terminanruf.json';
        if ((json_decode((string)@file_get_contents($merk), true)['ruf'] ?? '') === $ruf) return;
        Anlage::atomar($merk, (string)json_encode(['ruf' => $ruf]), 0600);
        if ((Anlage::python('termin-anruf', ['ruf' => $ruf])['ok'] ?? false) !== true) throw new \RuntimeException('Die Telefonanlage hat den Anruf nicht begonnen.');
    }

    private static function ansagenNachholen(array $fehlt): void {
        $merk = Anlage::$data . '/kienzlefon/terminanruf-anstoss.json';
        $alt = json_decode((string)@file_get_contents($merk), true);
        $stand = hash('sha256', (string)json_encode($fehlt));
        if (is_array($alt) && ($alt['stand'] ?? '') === $stand && time() - (int)($alt['zeit'] ?? 0) < self::NOCHMAL) return;
        try { Anlage::auftrag('erzeugen'); } catch (\InvalidArgumentException) { return; }       // es läuft schon einer: nächste Minute
        Anlage::atomar($merk, (string)json_encode(['zeit' => time(), 'stand' => $stand]), 0600);
    }
}
