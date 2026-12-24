<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Vertretungsanfrage der Basis (Praxis → Öffnungszeiten → Vertretung, Wunsch des Nutzers 17.12.2026): Die Basis legt Aufträge in das Paket
 * „zeiten“ (Feld `anfragen`: Praxis, E-Mail, Anschreiben, Urlaube mit Praxistagen). Der Fragebogen legt je Auftrag eine Einladung ohne
 * Geburtsdatum an (Antwortseite im Briefkasten: je Urlaub „ganz“, „an einzelnen Tagen“ oder „leider nicht“, Tage, Notiz, Name – kein Stempel),
 * schickt das Anschreiben mit dem Link per E-Mail und meldet Versand und Antwort als Datei an die Basis (Ordner der Verbindung „arbeitsplatz“:
 * `vertretung-<kennung>.stand.json`, `vertretung-<kennung>.json`). Ohne Briefkasten geht das Anschreiben ohne Link hinaus (Antwort per E-Mail).
 * Solche Einladungen erscheinen nicht in den Listen der Fragebögen. Format: docs/MODUL-SCHNITTSTELLE.md „Vertretungsanfrage“.
 */
final class Vertretung {
    public static ?string $ordner = null;     // nur Tests
    public const MAX_AUFTRAEGE = 20;
    public const MAX_URLAUBE = 12;
    public const MAX_TAGE = 40;
    public const ANTWORTEN = ['ganz', 'teil', 'nein'];

    public static function ordner(\PraxisherzModul $k): string {
        return self::$ordner ?? (string)($k->verbindung('arbeitsplatz')['ordner'] ?? '');
    }

    /** Auftrag aus dem Paket prüfen; null = unbrauchbar. */
    public static function auftrag(mixed $a): ?array {
        if (!is_array($a) || !is_string($a['kennung'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $a['kennung'])) return null;
        $mail = is_string($a['email'] ?? null) ? trim($a['email']) : '';
        if ($mail === '' || strlen($mail) > 254 || !filter_var($mail, FILTER_VALIDATE_EMAIL)) return null;
        $text = static fn(mixed $v, int $max): string => is_string($v) && mb_check_encoding($v, 'UTF-8') ? mb_substr(str_replace("\r", '', $v), 0, $max) : '';
        $urlaube = [];
        foreach (array_slice(is_array($a['urlaube'] ?? null) ? $a['urlaube'] : [], 0, self::MAX_URLAUBE) as $u) {
            if (!is_array($u) || !is_string($u['id'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $u['id'])) continue;
            $tage = array_values(array_filter(is_array($u['tage'] ?? null) ? $u['tage'] : [], static fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d)));
            $urlaube[] = ['id' => $u['id'], 'titel' => $text($u['titel'] ?? '', 120), 'zeitraum' => $text($u['zeitraum'] ?? '', 80), 'notiz' => $text($u['notiz'] ?? '', 200),
                'tage' => array_slice($tage, 0, self::MAX_TAGE)];
        }
        if (!$urlaube) return null;
        $o = ['kennung' => $a['kennung'], 'email' => $mail, 'praxis' => $text($a['praxis'] ?? '', 100), 'von' => $text($a['von'] ?? '', 100), 'betreff' => $text($a['betreff'] ?? '', 200),
            'text' => $text($a['text'] ?? '', 8000), 'text_online' => $text($a['text_online'] ?? '', 8000), 'urlaube' => $urlaube];
        return $o['betreff'] !== '' && $o['text'] !== '' ? $o : null;
    }

    /** „Mi 23.12.“ */
    public static function tag(string $d): string {
        $t = (int)strtotime($d . ' 12:00:00');
        return ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)date('N', $t) - 1] . ' ' . date('d.m.', $t);
    }

    /** Antwortseite: je Urlaub Auswahl, bei „an einzelnen Tagen“ die Praxistage, dann Notiz und Name. */
    public static function bogen(array $a): array {
        $b = [['id' => 'vtinfo', 'typ' => 'info', 'frage' => 'Vertretungsanfrage', 'text' => 'Danke, dass Sie sich die Zeit nehmen! Bitte wählen Sie je Zeitraum, ob Sie uns vertreten können. Ein Stempel ist nicht nötig, Ihr Name genügt.']];
        foreach ($a['urlaube'] as $i => $u) {
            $b[] = ['id' => 'vu' . $i, 'typ' => 'auswahl', 'frage' => trim(($u['titel'] !== '' ? $u['titel'] . ': ' : '') . $u['zeitraum']), 'hilfe' => $u['notiz'] !== '' ? 'Hinweis: ' . $u['notiz'] : '',
                'pflicht' => true, 'optionen' => [['text' => 'Ja, den ganzen Zeitraum'], ['text' => 'An einzelnen Tagen'], ['text' => 'Leider nicht möglich']]];
            if ($u['tage']) $b[] = ['id' => 'vt' . $i, 'typ' => 'mehrfach', 'frage' => 'An welchen Tagen?', 'pflicht' => true, 'wenn' => ['id' => 'vu' . $i, 'wert' => 1],
                'optionen' => array_map(static fn($d) => ['text' => self::tag($d)], $u['tage'])];
        }
        $b[] = ['id' => 'vnotiz', 'typ' => 'textlang', 'frage' => 'Möchten Sie uns noch etwas mitteilen?', 'hilfe' => 'z. B. Sprechzeiten in der Vertretung', 'pflicht' => false];
        $b[] = ['id' => 'vname', 'typ' => 'text', 'frage' => 'Ihr Name', 'pflicht' => true];
        return Boegen::pruefen(['titel' => 'Vertretungsanfrage', 'kurz' => '', 'einleitung' => '', 'bausteine' => $b, 'kuerzel' => 'VT']);
    }

    /**
     * Aufträge abarbeiten (im Abgleich): je neuem Auftrag Einladung anlegen (mit Briefkasten) und Anschreiben per E-Mail schicken; danach
     * den Stand an die Basis melden. Jeder Auftrag nur einmal (Merkliste `vt_erledigt`, 60 Tage). @return int verschickte Anschreiben
     */
    public static function auftraege(\PraxisherzModul $k, string $praxis): int {
        $z = $k->verbindung('zeiten');
        $liste = is_array($z['anfragen'] ?? null) ? $z['anfragen'] : [];
        $ordner = self::ordner($k);
        if (!$liste || $ordner === '' || !@is_dir($ordner)) return 0;
        $erledigt = json_decode(Speicher::wert('vt_erledigt'), true);
        $erledigt = is_array($erledigt) ? array_filter($erledigt, 'is_int') : [];
        $n = 0;
        foreach (array_slice($liste, 0, self::MAX_AUFTRAEGE) as $roh) {
            $a = self::auftrag($roh);
            if ($a === null || isset($erledigt[$a['kennung']])) continue;
            $erledigt[$a['kennung']] = time();
            Speicher::setzen('vt_erledigt', (string)json_encode($erledigt));
            try {
                if (!$k->nachrichtenBereit()['mail']) throw new \RuntimeException('E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).');
                $online = Postfach::eingerichtet() && $a['text_online'] !== '';
                $text = $a['text'];
                if ($online) {
                    $e = Einladungen::anlegenVertretung($k, $a);
                    $text = str_replace('{{link}}', Einladungen::link($k, $e), $a['text_online']);
                }
                $k->mailSenden($a['email'], $a['betreff'], $text);
                self::melden($ordner, $a['kennung'] . '.stand', ['format' => 1, 'kennung' => $a['kennung'], 'ok' => true, 'online' => $online, 'zeit' => time()]);
                $n++;
            } catch (\Throwable $f) {
                self::melden($ordner, $a['kennung'] . '.stand', ['format' => 1, 'kennung' => $a['kennung'], 'ok' => false, 'meldung' => mb_substr($f->getMessage(), 0, 200), 'zeit' => time()]);
            }
        }
        $grenze = time() - 60 * 86400;
        Speicher::setzen('vt_erledigt', (string)json_encode(array_filter($erledigt, static fn($t) => $t > $grenze)));
        return $n;
    }

    private static function melden(string $ordner, string $name, array $d): void {
        $ziel = $ordner . '/vertretung-' . $name . '.json';
        $neu = $ziel . '.neu';
        if (@file_put_contents($neu, (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) throw new \RuntimeException('Meldung an die Basis nicht möglich.');
        @chmod($neu, 0660);
        rename($neu, $ziel);
    }

    /**
     * Antwort einer Praxis an die Basis (aus Einladungen::uebernehmen): je Urlaub ganz | teil (mit Tagen) | nein, Notiz, Name.
     * Ungültiges fällt weg; die Basis prüft noch einmal gegen den Urlaub.
     */
    public static function antwort(\PraxisherzModul $k, array $e, array $antworten): void {
        $v = json_decode((string)$e['vertretung'], true);
        if (!is_array($v) || !is_string($v['kennung'] ?? null)) return;
        $o = ['format' => 1, 'kennung' => $v['kennung'], 'antworten' => [], 'notiz' => '', 'name' => '', 'zeit' => time()];
        foreach (is_array($v['urlaube'] ?? null) ? $v['urlaube'] : [] as $i => $u) {
            $w = $antworten['vu' . $i] ?? null;
            if (!is_int($w) || !isset(self::ANTWORTEN[$w])) continue;
            $tage = [];
            if ($w === 1) foreach (is_array($antworten['vt' . $i] ?? null) ? $antworten['vt' . $i] : [] as $t) if (is_int($t) && isset($u['tage'][$t])) $tage[] = $u['tage'][$t];
            $o['antworten'][] = ['urlaub' => (string)$u['id'], 'stand' => self::ANTWORTEN[$w], 'tage' => $tage];
        }
        $o['notiz'] = is_string($antworten['vnotiz'] ?? null) ? mb_substr(trim($antworten['vnotiz']), 0, 300) : '';
        $o['name'] = is_string($antworten['vname'] ?? null) ? mb_substr(trim($antworten['vname']), 0, 80) : '';
        $ordner = self::ordner($k);
        if ($ordner !== '' && @is_dir($ordner)) self::melden($ordner, $v['kennung'], $o);
    }
}
