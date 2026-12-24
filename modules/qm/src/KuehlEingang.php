<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Dateien der Messgeräte annehmen – hochgeladen oder als Anhang einer E-Mail, den das Modul Dokumente weiterreicht (Austauschordner
 * dokumente_qm, docs/MODUL-SCHNITTSTELLE.md). CSV wird eingelesen, PDF nur als Beleg zum Monat abgelegt. Nichts geht still verloren:
 * Was sich nicht lesen oder zuordnen lässt, wartet mit einer Meldung unter „Eingelesene Dateien“.
 */
final class KuehlEingang {
    public static string $austausch = '/var/spool/praxisherz/austausch/dokumente_qm';
    private const JE_LAUF = 12;
    private const WARTEN_MAX = 60;   // so viele ungeklärte Dateien bleiben höchstens liegen
    public const WEGE = ['mail' => 'aus der E-Mail', 'hochladen' => 'hochgeladen'];

    // ---- Ablage der Dateien ------------------------------------------------------------------------------------------

    public static function pfad(int $id): ?string {
        foreach (['csv', 'pdf'] as $e) { $p = Speicher::$data . '/kuehl/' . $id . '.' . $e; if (is_file($p)) return $p; }
        return null;
    }

    public static function dateiWeg(int $id): void { $p = self::pfad($id); if ($p) @unlink($p); }

    private static function ablegen(int $id, string $endung, string $bytes): void {
        $p = Speicher::ordner('kuehl') . '/' . $id . '.' . $endung;
        if (@file_put_contents($p . '.neu', $bytes) !== strlen($bytes) || !@rename($p . '.neu', $p)) { @unlink($p . '.neu'); throw new \RuntimeException('Datei nicht gespeichert.'); }
        @chmod($p, 0600);
    }

    public static function datei(int $id): ?array {
        $d = Kuehl::eine('SELECT * FROM kuehl_dateien WHERE id = ?', [$id]);
        if (!$d) return null;
        foreach (['id', 'zeit', 'kuehlschrank', 'wunsch', 'erste', 'letzte', 'gesamt', 'neu'] as $f) $d[$f] = (int)$d[$f];
        return $d;
    }

    /** Dateien, die jemand ansehen muss (Aufbau bestätigen, zuordnen oder nicht lesbar) */
    public static function wartende(): array { return Kuehl::zeilen("SELECT id, name, status, meldung, zeit FROM kuehl_dateien WHERE status IN ('wartet', 'fehler') ORDER BY id"); }
    public static function zuPruefen(): int { return (int)(Kuehl::eine("SELECT COUNT(*) AS n FROM kuehl_dateien WHERE status IN ('wartet', 'fehler')")['n'] ?? 0); }
    public static function verlauf(int $n = 30): array { return Kuehl::zeilen('SELECT d.*, k.name AS kname FROM kuehl_dateien d LEFT JOIN kuehlschraenke k ON k.id = d.kuehlschrank ORDER BY d.id DESC LIMIT ' . $n); }
    public static function letzte(int $k = 0): ?array { return Kuehl::eine("SELECT * FROM kuehl_dateien WHERE status = 'ok'" . ($k ? ' AND kuehlschrank = ' . $k : '') . ' ORDER BY id DESC LIMIT 1'); }
    public static function belege(int $k, string $monat): array { return Kuehl::zeilen("SELECT id, name, zeit FROM kuehl_dateien WHERE status = 'beleg' AND kuehlschrank = ? AND monat = ? ORDER BY id", [$k, $monat]); }

    public static function belegeAufraeumen(string $vor): void {
        foreach (Kuehl::zeilen("SELECT id FROM kuehl_dateien WHERE art = 'pdf' AND monat <> '' AND monat < ?", [$vor]) as $x) self::dateiWeg((int)$x['id']);
        Kuehl::tun("DELETE FROM kuehl_dateien WHERE art = 'pdf' AND monat <> '' AND monat < ?", [$vor]);
    }

    private static function stand(int $id, string $status, string $meldung, array $mehr = []): array {
        $f = ['status' => $status, 'meldung' => mb_substr($meldung, 0, 300)] + $mehr;
        Kuehl::tun('UPDATE kuehl_dateien SET ' . implode(', ', array_map(static fn(string $k): string => $k . ' = ?', array_keys($f))) . ' WHERE id = ?', [...array_values($f), $id]);
        return ['id' => $id, 'status' => $status, 'text' => $meldung, 'kuehlschrank' => (int)($mehr['kuehlschrank'] ?? 0), 'letzte' => (int)($mehr['letzte'] ?? 0), 'monat' => (string)($mehr['monat'] ?? '')];
    }

    // ---- Annehmen ----------------------------------------------------------------------------------------------------

    /**
     * Eine Datei annehmen.
     * @param array{weg:string,von?:string,betreff?:string,wunsch?:int,monat?:string,echt?:string,zeit?:int} $h wunsch = Kühlschrank, auf dessen Seite hochgeladen wurde
     * @return array{id:int,status:string,text:string,kuehlschrank:int,letzte:int,monat:string}
     */
    public static function annehmen(string $bytes, string $name, array $h): array {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', mb_check_encoding($name, 'UTF-8') ? $name : 'Datei') ?? '');
        $name = mb_substr($name !== '' ? $name : 'Datei', -150);
        if ($bytes === '') throw new \InvalidArgumentException('Die Datei ist leer.');
        if (strlen($bytes) > KuehlDatei::MAX_BYTES) throw new \InvalidArgumentException('Die Datei ist zu groß (höchstens 7 MB). Bitte einen kürzeren Zeitraum ausgeben lassen.');
        $pdf = str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-');
        $sha = hash('sha256', $bytes);
        foreach (Kuehl::zeilen("SELECT id, status, kuehlschrank FROM kuehl_dateien WHERE sha256 = ? AND status IN ('ok', 'beleg', 'wartet', 'fehler') ORDER BY id DESC", [$sha]) as $x) {
            if (in_array($x['status'], ['ok', 'beleg'], true)) return ['id' => (int)$x['id'], 'status' => 'doppelt', 'text' => 'Diese Datei ist schon ' . (($kn = Kuehl::kuehlschrank((int)$x['kuehlschrank'])) ? 'für „' . $kn['name'] . '“ ' : '') . 'eingelesen, es war nichts Neues dabei.', 'kuehlschrank' => (int)$x['kuehlschrank'], 'letzte' => 0, 'monat' => ''];
            if ($h['weg'] === 'mail') return ['id' => (int)$x['id'], 'status' => (string)$x['status'], 'text' => '', 'kuehlschrank' => 0, 'letzte' => 0, 'monat' => ''];
            self::verwerfen((int)$x['id']);   // dieselbe Datei noch einmal hochgeladen: neu versuchen, die alte Fassung geht darin auf
        }
        if ($h['weg'] === 'mail' && self::zuPruefen() >= self::WARTEN_MAX) throw new \RuntimeException('Zu viele ungeklärte Dateien.');
        Kuehl::tun("INSERT INTO kuehl_dateien (zeit, name, art, weg, von, betreff, sha256, status, meldung, wunsch, monat) VALUES (?, ?, ?, ?, ?, ?, ?, 'fehler', 'Die Datei wurde noch nicht gelesen.', ?, ?)",
            [Kuehl::jetzt(), $name, $pdf ? 'pdf' : 'csv', isset(self::WEGE[$h['weg']]) ? $h['weg'] : 'hochladen', mb_substr((string)($h['von'] ?? ''), 0, 200), mb_substr((string)($h['betreff'] ?? ''), 0, 200), $sha,
                (int)($h['wunsch'] ?? 0), Kuehl::monatGueltig($h['monat'] ?? null) ? $h['monat'] : '']);
        $id = (int)Speicher::pdo()->lastInsertId();
        self::ablegen($id, $pdf ? 'pdf' : 'csv', $bytes);
        if (!Kuehl::liste()) return self::stand($id, 'wartet', 'Es ist noch kein Kühlschrank angelegt.');
        if (($h['echt'] ?? '') === 'nein') return self::stand($id, 'wartet', 'Der Absender dieser E-Mail ist nicht bestätigt. Bitte prüfen, ob sie wirklich vom Messgerät kommt.');
        if ($h['weg'] === 'mail' && !array_filter(Kuehl::liste(), static fn(array $k): bool => in_array(mb_strtolower((string)($h['von'] ?? '')), explode(', ', $k['absender']), true))) return self::stand($id, 'wartet', 'Der Absender dieser E-Mail ist bei keinem Kühlschrank eingetragen.');
        return $pdf ? self::beleg($id) : self::einlesen($id);
    }

    /** Sicher erkannte Kühlschränke zu einer Datei: Kennung des Geräts geht vor, sonst der einzige, der Absender oder die offene Seite. */
    private static function zuordnen(array $d, string $text): array {
        $alle = Kuehl::liste();
        $suche = mb_strtolower($d['name'] . "\n" . $d['betreff'] . "\n" . $text);
        $k = array_values(array_filter($alle, static fn(array $x): bool => $x['kennung'] !== '' && str_contains($suche, mb_strtolower($x['kennung']))));
        if ($k) return $k;
        if (count($alle) === 1) return $alle;
        if ($d['weg'] === 'mail') {
            $k = array_values(array_filter($alle, static fn(array $x): bool => in_array(mb_strtolower($d['von']), explode(', ', $x['absender']), true)));
            return count($k) === 1 ? $k : [];
        }
        return array_values(array_filter($alle, static fn(array $x): bool => $x['id'] === $d['wunsch']));
    }

    /** CSV einlesen, soweit der Aufbau bestätigt und der Kühlschrank klar ist; sonst wartet sie auf „Datei prüfen“. */
    private static function einlesen(int $id): array {
        $d = self::datei($id);
        $pfad = self::pfad($id);
        if (!$d || !$pfad) throw new \InvalidArgumentException('Diese Datei gibt es nicht mehr.');
        try {
            $csv = KuehlDatei::lesen((string)file_get_contents($pfad));
            $kopf = implode(' ', $csv['kopf']);
            $aufbau = Kuehl::zeilen('SELECT a.* FROM kuehl_aufbau a JOIN kuehlschraenke k ON k.id = a.kuehlschrank WHERE a.schluessel = ? AND k.aus = 0', [$csv['schluessel']]);
            $reihen = array_unique(array_column($aufbau, 'reihe'));
            if (!$aufbau) return self::stand($id, 'wartet', 'So eine Datei kommt zum ersten Mal: Bitte einmal bestätigen, welcher Wert der Fühler im Kühlschrank ist.');
            $gelesen = KuehlDatei::reihen($csv, null, Kuehl::jetzt());
            $namen = implode("\n", array_map(static fn(array $r): string => $r['fuehler'], $gelesen['reihen']));
            $ziel = [];
            if (count($aufbau) > 1 && count($reihen) === count($aufbau)) foreach ($aufbau as $a) $ziel[(int)$a['kuehlschrank']] = $a['reihe'];   // eine Datei für mehrere Kühlschränke
            else {
                $wer = self::zuordnen($d, $csv['vorspann'] . "\n" . $kopf . "\n" . $namen);
                foreach ($wer as $k) foreach ($aufbau as $a) if ((int)$a['kuehlschrank'] === $k['id']) $ziel[$k['id']] = $a['reihe'];
                if (count(array_unique($ziel)) < count($ziel)) $ziel = $wer = [];
                if (!$ziel) return self::stand($id, 'wartet', $wer ? 'So eine Datei kommt für „' . $wer[0]['name'] . '“ zum ersten Mal: Bitte einmal bestätigen.' : 'Nicht eindeutig: Zu welchem Kühlschrank gehört diese Datei?');
            }
            foreach ($ziel as $k => $r) {
                if (!isset($gelesen['reihen'][$r])) {
                    if (count($ziel) > 1) { unset($ziel[$k]); continue; }
                    return self::stand($id, 'wartet', 'Der bestätigte Fühler kommt in dieser Datei nicht vor. Bitte neu auswählen.');
                }
                [$gleich, $anders] = Kuehl::vergleich($k, $gelesen['reihen'][$r]['zeit'], $gelesen['reihen'][$r]['wert']);
                if ($gleich >= 5 && $anders > $gleich / 2) return self::stand($id, 'wartet', 'Die Werte passen nicht zu den schon vorhandenen. Ist das der richtige Kühlschrank?');
            }
            if (!$ziel) return self::stand($id, 'wartet', 'Die bestätigten Fühler kommen in dieser Datei nicht vor. Bitte neu auswählen.');
            return self::uebernehmen($id, $ziel, $gelesen);
        } catch (\InvalidArgumentException $e) {
            return self::stand($id, 'fehler', $e->getMessage());
        }
    }

    /** @param array<int,string> $ziel Kühlschrank → Messreihe */
    private static function uebernehmen(int $id, array $ziel, array $gelesen): array {
        $neu = $ges = $erste = $letzte = $anders = 0;
        $namen = [];
        $haupt = (int)array_key_first($ziel);
        foreach ($ziel as $k => $r) {
            $anders += Kuehl::vergleich($k, $gelesen['reihen'][$r]['zeit'], $gelesen['reihen'][$r]['wert'])[1];
            $x = Kuehl::aufnehmen($k, $gelesen['reihen'][$r]['zeit'], $gelesen['reihen'][$r]['wert'], $id);
            $neu += $x['neu']; $ges += $x['gesamt'];
            if ($x['erste'] && ($erste === 0 || $x['erste'] < $erste)) $erste = $x['erste'];
            $letzte = max($letzte, $x['letzte']);
            $namen[] = (string)(Kuehl::kuehlschrank($k)['name'] ?? '');
        }
        if ($ges === 0) return self::stand($id, 'fehler', $gelesen['zukunft'] > 0 ? 'Die Zeiten in der Datei liegen in der Zukunft. Bitte Datum und Uhrzeit am Messgerät prüfen.' : 'In der Datei stehen keine verwendbaren Messwerte (leer oder älter als die Aufbewahrungsfrist).');
        $text = number_format($neu, 0, ',', '.') . ($neu === 1 ? ' neuer Wert' : ' neue Werte') . ' für ' . implode(' und ', $namen) . ' eingelesen.';
        if ($neu === 0) $text = $anders > 0 ? 'Zu allen Zeiten dieser Datei gibt es schon Werte.' : 'Alle Werte dieser Datei waren schon da.';
        if ($anders > 0) $text .= ' ' . number_format($anders, 0, ',', '.') . ($anders === 1 ? ' Wert weicht' : ' Werte weichen') . ' von schon vorhandenen ab; die vorhandenen gelten weiter.';
        $weg = $gelesen['unlesbar'] + $gelesen['zukunft'];
        if ($weg > 0) $text .= ' ' . $weg . ($weg === 1 ? ' Zeile war' : ' Zeilen waren') . ' nicht lesbar oder lag' . ($weg === 1 ? '' : 'en') . ' in der Zukunft.';
        self::dateiWeg($id);   // die Werte stehen in der Datenbank, die Datei selbst wird nicht mehr gebraucht
        return self::stand($id, 'ok', $text, ['kuehlschrank' => $haupt, 'erste' => $erste, 'letzte' => $letzte, 'gesamt' => $ges, 'neu' => $neu]);
    }

    /**
     * Vorschau für „Datei prüfen“: Messreihen mit Vorschlag je Kühlschrank.
     * @return array{reihen:array,wahl:array<int,string>,utc:bool,mittel:bool,fahrenheit:bool,unlesbar:int,zukunft:int}
     */
    public static function vorschau(array $d): array {
        $csv = KuehlDatei::lesen((string)@file_get_contents((string)self::pfad($d['id'])));
        $gelesen = KuehlDatei::reihen($csv, null, Kuehl::jetzt());
        $alle = Kuehl::liste();
        $v = KuehlDatei::vorschlag($csv, $gelesen['reihen'], $alle[0]['min'] ?? 200, $alle[0]['max'] ?? 800);
        if (!$v) throw new \InvalidArgumentException($gelesen['zukunft'] ? 'Die Zeiten in der Datei liegen in der Zukunft. Bitte Datum und Uhrzeit am Messgerät prüfen.' : 'In der Datei stehen keine verwendbaren Messwerte.');
        foreach ($v as $key => &$r) $r['letzter'] = (int)end($gelesen['reihen'][$key]['wert']);
        unset($r);
        $wahl = $frei = [];
        $aufbau = array_column(Kuehl::zeilen('SELECT kuehlschrank, reihe FROM kuehl_aufbau WHERE schluessel = ?', [$csv['schluessel']]), 'reihe', 'kuehlschrank');
        foreach ($alle as $k) {
            $wahl[$k['id']] = '';
            // Name oder Kennung des Kühlschranks steht in der Bezeichnung des Fühlers: klarer Fall
            foreach ($v as $key => $r) foreach ([$k['kennung'], $k['name']] as $wort) if ($wort !== '' && mb_stripos($r['name'], $wort) !== false && !in_array($key, $wahl, true)) { $wahl[$k['id']] = $key; break 2; }
        }
        $wer = self::zuordnen($d, $csv['vorspann'] . "\n" . implode(' ', $csv['kopf']));
        foreach ($wer as $k) if ($wahl[$k['id']] === '') $wahl[$k['id']] = isset($aufbau[$k['id']], $v[$aufbau[$k['id']]]) ? $aufbau[$k['id']] : (string)(array_values(array_diff(array_keys($v), $wahl))[0] ?? '');
        return ['reihen' => $v, 'wahl' => $wahl, 'utc' => $csv['utc'], 'mittel' => $csv['mittel'], 'fahrenheit' => $csv['fahrenheit'] || array_filter(array_column($v, 'name'), KuehlDatei::fahrenheit(...)), 'unlesbar' => $gelesen['unlesbar'], 'zukunft' => $gelesen['zukunft']];
    }

    /** Der Mensch bestätigt: welche Messreihe zu welchem Kühlschrank gehört. Danach geht derselbe Aufbau von selbst. */
    public static function bestaetigen(int $id, array $wahl, array $wer): array {
        $d = self::datei($id);
        if (!$d || !in_array($d['status'], ['wartet', 'fehler'], true) || !self::pfad($id)) throw new \InvalidArgumentException('Diese Datei ist schon erledigt.');
        if ($d['art'] === 'pdf') return self::beleg($id, (int)($wahl['kuehlschrank'] ?? 0), (string)($wahl['monat'] ?? ''));
        $csv = KuehlDatei::lesen((string)file_get_contents((string)self::pfad($id)));
        $gelesen = KuehlDatei::reihen($csv, null, Kuehl::jetzt());
        $ziel = [];
        foreach (Kuehl::liste() as $k) {
            $r = $wahl[$k['id']] ?? '';
            if (!is_string($r) || $r === '') continue;
            if (!isset($gelesen['reihen'][$r])) throw new \InvalidArgumentException('Diese Auswahl passt nicht zur Datei. Bitte die Seite neu laden.');
            if (in_array($r, $ziel, true)) throw new \InvalidArgumentException('Ein Fühler kann nur zu einem Kühlschrank gehören.');
            $ziel[$k['id']] = $r;
        }
        if (!$ziel) throw new \InvalidArgumentException('Bitte auswählen, welcher Wert der Fühler im Kühlschrank ist.');
        foreach ($ziel as $k => $r) Kuehl::tun('INSERT INTO kuehl_aufbau (schluessel, kuehlschrank, reihe, zeit, wer) VALUES (?, ?, ?, ?, ?) ON CONFLICT (schluessel, kuehlschrank) DO UPDATE SET reihe = excluded.reihe, zeit = excluded.zeit, wer = excluded.wer',
            [$csv['schluessel'], $k, $r, Kuehl::jetzt(), $wer['login']]);
        $erg = self::uebernehmen($id, $ziel, $gelesen);
        // Andere wartende Dateien mit demselben Aufbau gehen jetzt oft von selbst.
        $n = 0;
        foreach (self::wartende() as $x) if ((int)$x['id'] !== $id && $x['status'] === 'wartet' && $n++ < 20 && ($y = self::datei((int)$x['id'])) && $y['art'] === 'csv' && !preg_match('/^Der Absender/', $y['meldung'])) self::einlesen($y['id']);
        return $erg;
    }

    /** Unbrauchbare Datei weglegen (sie bleibt mit Namen im Verlauf stehen). */
    public static function verwerfen(int $id): void {
        self::dateiWeg($id);
        Kuehl::tun("UPDATE kuehl_dateien SET status = 'verworfen' WHERE id = ? AND status IN ('wartet', 'fehler')", [$id]);
    }

    /** Eingelesene Datei zurücknehmen (falscher Kühlschrank oder Fühler): Ihre Werte und die Bestätigung des Aufbaus verschwinden. */
    public static function zuruecknehmen(int $id, array $wer): int {
        $d = self::datei($id);
        if (!$d || $d['status'] !== 'ok') throw new \InvalidArgumentException('Diese Datei lässt sich nicht mehr zurücknehmen.');
        $n = 0;
        foreach (Kuehl::zeilen('SELECT DISTINCT kuehlschrank FROM kuehl_werte WHERE datei = CAST(? AS INTEGER)', [$id]) as $x) {
            $n += Kuehl::herausnehmen($id, (int)$x['kuehlschrank']);
            Kuehl::tun('DELETE FROM kuehl_aufbau WHERE kuehlschrank = ?', [(int)$x['kuehlschrank']]);
            // Andere Dateien über denselben Zeitraum haben ihre Werte vielleicht gar nicht untergebracht: Sie dürfen noch einmal kommen.
            Kuehl::tun("UPDATE kuehl_dateien SET sha256 = '' WHERE id <> CAST(? AS INTEGER) AND status = 'ok' AND neu < gesamt AND erste <= CAST(? AS INTEGER) AND letzte >= CAST(? AS INTEGER)", [$id, $d['letzte'], $d['erste']]);
        }
        self::stand($id, 'zurueck', 'Zurückgenommen von ' . $wer['name'] . ' am ' . date('d.m.Y', Kuehl::jetzt()) . ' (' . $n . ' Werte).');
        return $n;
    }

    // ---- PDF als Beleg -----------------------------------------------------------------------------------------------

    private static function beleg(int $id, int $k = 0, string $monat = ''): array {
        $d = self::datei($id);
        $alle = Kuehl::liste();
        if ($k === 0) $k = (int)(count($w = self::zuordnen($d, '')) === 1 ? $w[0]['id'] : 0);
        if (!Kuehl::monatGueltig($monat)) {
            $monat = '';
            // „20260601_20260701…“ oder „2026-06“ im Dateinamen, sonst der gerade gezeigte Monat bzw. bei E-Mail der abgelaufene
            if (preg_match('/(?<!\d)(20\d{2})[-_.]?(0[1-9]|1[0-2])(?:[-_.]?(?:0[1-9]|[12]\d|3[01]))?(?!\d)/', $d['name'], $m)) $monat = $m[1] . '-' . $m[2];
            elseif ($d['monat'] !== '') $monat = $d['monat'];
            else $monat = Kuehl::monatDazu(date('Y-m', Kuehl::jetzt()), (int)date('j', Kuehl::jetzt()) <= 15 ? -1 : 0);
        }
        if (!in_array($k, array_column($alle, 'id'), true)) return self::stand($id, 'wartet', 'PDF-Beleg: Zu welchem Kühlschrank gehört er?', ['monat' => $monat]);
        return self::stand($id, 'beleg', 'Als Beleg zu ' . Kuehl::monatText($monat) . ' abgelegt. Eingelesen werden nur CSV-Dateien.', ['kuehlschrank' => $k, 'monat' => $monat]);
    }

    public static function belegLoeschen(int $id): void {
        if (Kuehl::tun("DELETE FROM kuehl_dateien WHERE id = ? AND status = 'beleg'", [$id])) self::dateiWeg($id);
    }

    // ---- Austausch mit dem Modul Dokumente (E-Mail) ------------------------------------------------------------------

    /** Adressen, von denen Dokumente CSV und PDF weiterreichen soll; täglich aufgefrischt, damit eine alte Liste nicht ewig gilt. */
    public static function melden(): void {
        if (!@is_dir(self::$austausch)) return;
        $a = [];
        foreach (Kuehl::liste() as $k) foreach (array_filter(explode(', ', $k['absender'])) as $x) $a[$x] = true;
        $a = array_map('strval', array_keys($a));
        sort($a);
        $datei = self::$austausch . '/absender.json';
        $alt = is_file($datei) ? json_decode((string)@file_get_contents($datei, false, null, 0, 20000), true) : null;
        if (is_array($alt) && ($alt['absender'] ?? null) === $a && (int)($alt['zeit'] ?? 0) > time() - 43200) return;
        if (!$a && !is_array($alt)) return;
        $neu = self::$austausch . '/.absender-' . bin2hex(random_bytes(4));
        if (@file_put_contents($neu, json_encode(['format' => 1, 'zeit' => time(), 'absender' => $a], JSON_UNESCAPED_SLASHES)) === false) return;
        @chmod($neu, 0660);
        @rename($neu, $datei) || @unlink($neu);
    }

    /** Postabruf in Dokumente: null = Modul oder Postfach fehlt, sonst Zeit des letzten Abrufs */
    public static function postabruf(): ?int {
        $d = json_decode((string)@file_get_contents(self::$austausch . '/stand.json', false, null, 0, 5000), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 && !empty($d['postfach']) && is_int($d['zeit'] ?? null) ? $d['zeit'] : null;
    }

    /** Weitergereichte E-Mails einlesen; je Aufruf nur einige, zwei Aufrufe nie gleichzeitig. */
    public static function einsammeln(): int {
        if (!@is_dir(self::$austausch)) return 0;
        $dateien = glob(self::$austausch . '/mail-*.json') ?: [];
        if (!$dateien) return 0;
        $sperre = @fopen(Speicher::ordner('') . '/kuehl-einsammeln.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return 0;
        $n = 0;
        sort($dateien);
        foreach (array_slice($dateien, 0, self::JE_LAUF) as $j) {
            if (!preg_match('#/mail-[0-9]{8}_[0-9]{6}-[0-9a-f]{12}\.json$#D', $j) || is_link($j)) continue;
            // Brach PHP beim letzten Versuch mitten in dieser Nachricht ab (Speicher, Zeit), darf sie nicht jeden Aufruf wieder abbrechen.
            $abbruch = Kuehl::einst('kuehl_versuch') === basename($j);
            Kuehl::einstSetzen('kuehl_versuch', basename($j));
            $d = json_decode((string)@file_get_contents($j, false, null, 0, 40000), true);
            $anh = is_array($d) && ($d['format'] ?? 0) === 1 && is_array($d['dateien'] ?? null) ? array_slice($d['dateien'], 0, 10) : [];
            $text = static fn(mixed $x, int $l): string => is_string($x) && mb_check_encoding($x, 'UTF-8') ? mb_substr($x, 0, $l) : '';
            $weg = [$j];
            foreach ($anh as $a) {
                $f = is_array($a) ? $text($a['datei'] ?? null, 80) : '';
                if (!preg_match('/^mail-[0-9]{8}_[0-9]{6}-[0-9a-f]{12}-\d{1,2}\.(csv|pdf)$/D', $f)) continue;
                $p = self::$austausch . '/' . $f;
                if (is_link($p) || !is_file($p)) continue;
                $weg[] = $p;
                $kopf = ['weg' => 'mail', 'von' => $text($d['von'] ?? null, 200), 'betreff' => $text($d['betreff'] ?? null, 200), 'echt' => $text($d['bestaetigt'] ?? null, 10)];
                if ($abbruch) { self::melde($kopf, $text($a['name'] ?? null, 200) ?: $f, 'Die Datei ließ sich nicht einlesen. Bitte einen kürzeren Zeitraum schicken lassen.'); continue; }
                try { self::annehmen((string)@file_get_contents($p, false, null, 0, KuehlDatei::MAX_BYTES + 1), $text($a['name'] ?? null, 200) ?: $f, $kopf); $n++; }
                catch (\InvalidArgumentException $e) { self::melde($kopf, $text($a['name'] ?? null, 200) ?: $f, $e->getMessage()); }
                catch (\Throwable $e) { error_log('qm kuehlschrank: ' . get_class($e)); Kuehl::einstSetzen('kuehl_versuch', ''); continue 2; }   // bleibt liegen, nächster Versuch beim nächsten Aufruf
            }
            foreach (is_array($d['zu_gross'] ?? null) ? array_slice($d['zu_gross'], 0, 5) : [] as $x) self::melde(['von' => $text($d['von'] ?? null, 200), 'betreff' => ''], $text($x, 150) ?: 'Anhang', 'Der Anhang ist zu groß (höchstens 7 MB). Bitte einen kürzeren Zeitraum schicken lassen oder die Datei hochladen.');
            foreach (is_array($d['andere'] ?? null) ? array_slice($d['andere'], 0, 5) : [] as $x) self::melde(['von' => $text($d['von'] ?? null, 200), 'betreff' => ''], $text($x, 150) ?: 'Anhang', 'Dieses Format kann Praxisherz nicht lesen. Bitte am Messgerät oder in seinem Portal CSV wählen.');
            foreach (array_reverse($weg) as $p) @unlink($p);
            Kuehl::einstSetzen('kuehl_versuch', '');
        }
        flock($sperre, LOCK_UN);
        fclose($sperre);
        return $n;
    }

    /** Ein Anhang, der sich gar nicht annehmen ließ, steht trotzdem mit Grund in der Liste. */
    private static function melde(array $h, string $name, string $grund): void {
        $sha = hash('sha256', 'melden:' . $name . '|' . $grund . '|' . date('Y-m-d', Kuehl::jetzt()));
        if (Kuehl::eine('SELECT 1 FROM kuehl_dateien WHERE sha256 = ?', [$sha])) return;
        Kuehl::tun("INSERT INTO kuehl_dateien (zeit, name, art, weg, von, betreff, sha256, status, meldung) VALUES (?, ?, 'csv', 'mail', ?, ?, ?, 'fehler', ?)", [Kuehl::jetzt(), mb_substr($name, -150), $h['von'], $h['betreff'], $sha, mb_substr($grund, 0, 300)]);
    }

    /** Bei jedem Seitenaufruf: E-Mails einlesen, Absender melden, einmal am Tag aufräumen. Stört nie die Seite. */
    public static function lauf(): void {
        try { self::melden(); self::einsammeln(); Kuehl::aufraeumen(); } catch (\Throwable $e) { error_log('qm kuehlschrank: ' . get_class($e) . ': ' . $e->getMessage()); }
    }
}
