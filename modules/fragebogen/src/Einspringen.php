<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * „Können Sie einspringen?“ des Moduls Personal: je Auftrag (`fragebogen_personal/einspringen/<kennung>.json`) eine Antwortseite im Briefkasten mit
 * „Ja“ und „Nein“ ohne Geburtsdatum, der Link dazu per SMS oder E-Mail; Versand und Antwort gehen als Datei zurück (`einspringen-antwort/`).
 * Solche Einladungen stehen in keiner Liste. Hier kommen weder der Name der gefragten noch der fehlenden Person an. Format: docs/MODUL-SCHNITTSTELLE.md.
 */
final class Einspringen {
    public const TITEL = 'Können Sie einspringen?';
    private const MAX = 20;

    /** Auftrag prüfen; null = unbrauchbar. */
    public static function auftrag(mixed $a): ?array {
        if (!is_array($a) || ($a['format'] ?? 0) !== 1 || !is_string($a['kennung'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $a['kennung'])) return null;
        foreach (['an' => 254, 'wann' => 200, 'betreff' => 150, 'text' => 400] as $f => $max) if (!is_string($a[$f] ?? null) || trim($a[$f]) === '' || mb_strlen($a[$f]) > $max) return null;
        $per = $a['per'] ?? '';
        if (!($per === 'sms' && \PraxisherzModul::handy($a['an']) === $a['an']) && !($per === 'mail' && filter_var($a['an'], FILTER_VALIDATE_EMAIL))) return null;
        return is_int($a['bis'] ?? null) && $a['bis'] > time() && $a['bis'] < time() + 100 * 86400 && str_contains($a['text'], '{{link}}') ? $a : null;
    }

    public static function bogen(array $a): array {
        return Boegen::pruefen(['titel' => self::TITEL, 'kurz' => '', 'einleitung' => '', 'kuerzel' => 'ES', 'bausteine' => [
            ['id' => 'esja', 'typ' => 'auswahl', 'frage' => self::TITEL, 'hilfe' => $a['wann'] . '. Das ist freiwillig. Fest ist es erst, wenn die Praxis Sie einträgt; Sie bekommen dann eine Nachricht.', 'pflicht' => true,
                'optionen' => [['text' => 'Ja, ich kann'], ['text' => 'Leider nicht']]]]]);
    }

    /** Im Abgleich: melden, dass Antwortseiten möglich sind, und neue Aufträge verschicken. */
    public static function auftraege(\PraxisherzModul $k): void {
        $ordner = Lehranmeldung::$austausch;
        if (!Postfach::eingerichtet() || !@is_dir($ordner)) return;
        $b = $k->nachrichtenBereit();
        self::schreiben($ordner . '/einspringen-bereit.json', ['format' => 1, 'zeit' => time(), 'sms' => $b['sms'], 'mail' => $b['mail']]);
        foreach (array_slice(@glob($ordner . '/einspringen/*.json') ?: [], 0, self::MAX) as $datei) {
            $a = self::auftrag(json_decode((string)@file_get_contents($datei, false, null, 0, 8000), true));
            // Wegnehmen, bevor etwas hinausgeht: jeder Auftrag nur einmal. Hat Personal ihn gerade zurückgezogen, ist er schon weg.
            if (!@unlink($datei)) continue;
            if ($a === null) {   // unbrauchbar oder der Dienst ist schon vorbei: sagen statt still verwerfen
                if (preg_match('/^([0-9a-f]{16})\.json$/D', basename($datei), $t)) self::melden($t[1], 'stand', ['ok' => false, 'meldung' => 'Die Anfrage war nicht mehr gültig.']);
                continue;
            }
            try {
                $e = Einladungen::anlegenOhnePatient($k, self::TITEL, self::bogen($a), self::TITEL, '', (string)json_encode(['einspringen' => $a['kennung']]), $a['bis'], time());
                $text = str_replace('{{link}}', Einladungen::link($k, $e), $a['text']);
                if ($a['per'] === 'sms') $k->smsSenden($a['an'], $text, 0, 7200);
                else $k->mailSenden($a['an'], $a['betreff'], "Guten Tag,\n\n" . $text . "\n\n" . $k->signatur());
                self::melden($a['kennung'], 'stand', ['ok' => true]);
            } catch (\Throwable $f) {
                self::melden($a['kennung'], 'stand', ['ok' => false, 'meldung' => mb_substr($f->getMessage(), 0, 200)]);
            }
        }
    }

    /** Antwort an Personal; false = diese Einladung ist keine solche Frage. */
    public static function antwort(array $e, array $antworten): bool {
        $v = json_decode((string)$e['vertretung'], true);
        if (!is_array($v) || !is_string($v['einspringen'] ?? null)) return false;
        if (in_array($antworten['esja'] ?? null, [0, 1], true)) self::melden($v['einspringen'], 'antwort', ['ja' => $antworten['esja'] === 0]);
        return true;
    }

    private static function melden(string $kennung, string $art, array $d): void {
        $ordner = Lehranmeldung::$austausch . '/einspringen-antwort';
        if (!is_dir($ordner)) { @mkdir($ordner, 0770); @chmod($ordner, 0770); }
        self::schreiben($ordner . '/' . $kennung . '.' . $art . '.json', ['format' => 1, 'kennung' => $kennung, 'zeit' => time()] + $d);
    }

    private static function schreiben(string $datei, array $d): void {
        $neu = $datei . '.neu';
        if (@file_put_contents($neu, (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) throw new \RuntimeException('Meldung an Personal nicht möglich.');
        @chmod($neu, 0660);
        rename($neu, $datei);
    }
}
