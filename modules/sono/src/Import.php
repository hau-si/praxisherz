<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Übernahme alter Bilderordner (z. B. aus einem früheren Programm, das Sonobilder je Patient in Ordnern abgelegt hat).
 *
 * Der Browser liest den gewählten Ordner und schickt jede Datei einzeln (roh, in Teilen) mit ihrem Pfad. Aus dem Pfad kommen die
 * Patientennummer (Ziffern im Namen der gewählten Ordnerebene) und, wenn vorhanden, das Datum; sonst gilt das Änderungsdatum der Datei.
 * GDT-Dateien liefern Name und Geburtsdatum. Übernommene Untersuchungen gelten als abgeschlossen (quelle „import“) und dienen dem Vergleich;
 * sie werden nicht noch einmal im Netzwerkordner abgelegt.
 */
final class Import {
    public const MAX_DATEI = 600 * 1024 * 1024;
    public const TEIL = 4 * 1024 * 1024;
    public const BILD = ['jpg', 'jpeg', 'png'];
    public const FILM = ['mp4'];
    public const ENDUNGEN = ['jpg', 'jpeg', 'png', 'mp4', 'dcm', 'gdt'];
    public static string $ffmpeg = '/usr/bin/ffmpeg';

    private static function sauber(string $w, int $laenge): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $w)), 0, $laenge); }

    /** Pfad aus dem Browser in Ordner und Dateiname zerlegen (ohne „.“/„..“, höchstens 12 Ebenen). @return list<string> */
    public static function teile(string $pfad): array {
        if (!mb_check_encoding($pfad, 'UTF-8')) $pfad = mb_convert_encoding($pfad, 'UTF-8', 'ISO-8859-1');
        $t = array_values(array_filter(array_map(static fn($x) => self::sauber($x, 120), explode('/', str_replace('\\', '/', $pfad))), static fn($x) => $x !== '' && $x !== '.' && $x !== '..'));
        return array_slice($t, 0, 12);
    }

    private static function tag(int $j, int $m, int $t): ?string {
        if ($j < 1990 || !checkdate($m, $t, $j)) return null;
        $d = sprintf('%04d-%02d-%02d', $j, $m, $t);
        return $d <= date('Y-m-d') ? $d : null;
    }

    /** Erstes Datum in einem Text (JJJJ-MM-TT, JJJJMMTT, TT.MM.JJJJ, TTMMJJJJ). */
    public static function datumIn(string $text): ?string {
        if (preg_match_all('/(?<!\d)(\d{4})[-_.]?(\d{2})[-_.]?(\d{2})(?!\d)/', $text, $m, PREG_SET_ORDER)) foreach ($m as $x) if (($d = self::tag((int)$x[1], (int)$x[2], (int)$x[3])) !== null) return $d;
        if (preg_match_all('/(?<!\d)(\d{2})[-_.]?(\d{2})[-_.]?(\d{4})(?!\d)/', $text, $m, PREG_SET_ORDER)) foreach ($m as $x) if (($d = self::tag((int)$x[3], (int)$x[2], (int)$x[1])) !== null) return $d;
        return null;
    }

    /**
     * Wohin gehört eine Datei? $ebene = welcher Ordner (1 = oberster im gewählten Ordner) die Patientennummer trägt.
     * @return array{nummer:string,name:string,datum:string,ordner:string}|null null = keine Patientennummer erkennbar
     */
    public static function ziel(string $pfad, int $ebene): ?array {
        $t = self::teile($pfad);
        // Dateiname „<Patientennummer>_<JJJJMMTT>-<HHMMSS>_<laufende Nummer>“: alles steht im Namen, die Ordnerebene spielt keine Rolle
        if ($t && preg_match('/^(\d{1,12})_(\d{4})(\d{2})(\d{2})-(\d{2})(\d{2})(\d{2})_(\d{1,4})\.[A-Za-z0-9]{2,4}$/D', (string)end($t), $m)) {
            $nummer = ltrim($m[1], '0');
            $datum = self::tag((int)$m[2], (int)$m[3], (int)$m[4]);
            if ($nummer !== '' && $datum !== null && (int)$m[5] < 24 && (int)$m[6] < 60 && (int)$m[7] < 60) {
                return ['nummer' => $nummer, 'name' => '', 'datum' => $datum, 'ordner' => $nummer, 'uhrzeit' => "$m[5]:$m[6]:$m[7]", 'lfd' => (int)$m[8]];
            }
        }
        $ordner = array_slice($t, 0, -1);
        $o = $ordner[max(1, min(6, $ebene)) - 1] ?? null;
        if ($o === null || !preg_match('/\d{1,12}/', $o, $m, PREG_OFFSET_CAPTURE)) return null;
        $nummer = ltrim($m[0][0], '0');
        if ($nummer === '') return null;
        $rest = substr($o, 0, $m[0][1]) . ' ' . substr($o, $m[0][1] + strlen($m[0][0]));
        $worte = array_filter(preg_split('/[\s_,.;()\-]+/u', $rest) ?: [], static fn($w) => preg_match('/^\p{L}[\p{L}\'’]+$/u', $w) === 1);
        $datum = null;
        foreach (array_reverse($t, true) as $i => $teil) {
            $datum = self::datumIn($i === $ebene - 1 ? $rest : (string)preg_replace('/\.[A-Za-z0-9]{2,4}$/', '', $teil));
            if ($datum !== null) break;
        }
        return ['nummer' => $nummer, 'name' => self::sauber(implode(' ', $worte), 120), 'datum' => $datum ?? '', 'ordner' => $o];
    }

    /** Vorschau: je Patientenordner Nummer, Name, Zahl der Dateien und der Untersuchungstage. $dateien: [[pfad, zeitMs], …]. */
    public static function vorschau(array $dateien, int $ebene): array {
        $aus = [];
        $ohne = $fremd = 0;
        foreach ($dateien as $d) {
            if (!is_array($d) || !is_string($d[0] ?? null)) continue;
            $endung = strtolower(pathinfo($d[0], PATHINFO_EXTENSION));
            if (!in_array($endung, self::ENDUNGEN, true)) { $fremd++; continue; }
            if ($endung === 'gdt') continue;
            $z = self::ziel($d[0], $ebene);
            if ($z === null) { $ohne++; continue; }
            $k = $z['ordner'];
            $aus[$k] ??= ['ordner' => $k, 'nummer' => $z['nummer'], 'name' => $z['name'], 'dateien' => 0, 'tage' => []];
            $aus[$k]['dateien']++;
            $aus[$k]['tage'][$z['datum'] !== '' ? $z['datum'] : date('Y-m-d', (int)(((float)($d[1] ?? 0)) / 1000))] = true;
        }
        $zeilen = array_map(static fn($a) => ['tage' => count($a['tage'])] + $a, array_values($aus));
        return ['ordner' => count($zeilen), 'zeilen' => array_slice($zeilen, 0, 12), 'ohne' => $ohne, 'fremd' => $fremd];
    }

    /** GDT-Datei lesen: Patientennummer (3000), Name (3101), Vorname (3102), Geburtsdatum (3103), Geschlecht (3110). */
    public static function gdt(string $roh): ?array {
        $f = [];
        foreach (preg_split('/\r\n|\r|\n/', substr($roh, 0, 200000)) ?: [] as $z) if (strlen($z) >= 7 && ctype_digit(substr($z, 0, 7))) $f[substr($z, 3, 4)] ??= substr($z, 7);
        $text = static function (string $w) use ($f): string {
            if (!mb_check_encoding($w, 'UTF-8')) $w = (string)mb_convert_encoding($w, 'UTF-8', ($f['9206'] ?? '') === '2' ? 'CP850' : 'ISO-8859-15');
            return self::sauber($w, 80);
        };
        $nummer = ltrim(trim($f['3000'] ?? ''), '0');
        if (!preg_match('/^[A-Za-z0-9]{1,32}$/D', $nummer) || trim($f['3101'] ?? '') === '') return null;
        $geb = preg_match('/^(\d{2})(\d{2})(\d{4})$/D', trim($f['3103'] ?? ''), $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? "$m[3]-$m[2]-$m[1]" : '';
        $nach = $text($f['3101']);
        $vor = $text($f['3102'] ?? '');
        return ['nummer' => $nummer, 'name' => trim($vor . ' ' . $nach), 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb, 'geschlecht' => ['1' => 'm', '2' => 'w', 'M' => 'm', 'W' => 'w', 'D' => 'd'][strtoupper(trim($f['3110'] ?? ''))] ?? ''];
    }

    private static function patientMerken(array $p): void {
        $pdo = Speicher::pdo();
        $pdo->prepare('INSERT OR REPLACE INTO import_patienten (nummer, name, vorname, nachname, geburtsdatum, geschlecht) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$p['nummer'], $p['name'], $p['vorname'], $p['nachname'], $p['geburtsdatum'], $p['geschlecht']]);
        // schon übernommene Untersuchungen ohne Namen nachtragen
        $pdo->prepare("UPDATE studien SET name = ?, vorname = ?, nachname = ?, geburtsdatum = CASE WHEN geburtsdatum = '' THEN ? ELSE geburtsdatum END, geschlecht = CASE WHEN geschlecht = '' THEN ? ELSE geschlecht END WHERE quelle = 'import' AND nummer = ? AND vorname = '' AND nachname = ''")
            ->execute([$p['name'], $p['vorname'], $p['nachname'], $p['geburtsdatum'], $p['geschlecht'], $p['nummer']]);
    }

    /**
     * Patient aus einem Aufruf aus T2med (Deep Link): übernommene Untersuchungen mit derselben Patientennummer (führende Nullen zählen
     * nicht) bekommen Name, Geburtsdatum und Geschlecht, soweit sie fehlen; spätere Übernahmen dieser Nummer ebenso. T2med erlaubt keine
     * Suche nach der Patientennummer, deshalb geht das nur, wenn der Patient einmal aus T2med in Sono geöffnet wird. Liefert die Zahl der
     * ergänzten Untersuchungen.
     */
    public static function ausT2med(array $p): int {
        $nummer = Studien::nummerGleich((string)($p['nummer'] ?? ''));
        $vor = self::sauber((string)($p['vorname'] ?? ''), 80);
        $nach = self::sauber((string)($p['nachname'] ?? ''), 80);
        if ($nummer === '' || !preg_match('/^[A-Za-z0-9]{1,32}$/D', $nummer) || ($vor === '' && $nach === '')) return 0;
        $name = self::sauber((string)($p['name'] ?? ''), 160);
        if ($name === '') $name = trim($vor . ' ' . $nach);
        $geb = Studien::datum((string)($p['geburtsdatum'] ?? '')) ?? '';
        $ges = in_array($p['geschlecht'] ?? '', ['m', 'w', 'd'], true) ? (string)$p['geschlecht'] : '';
        $pid = self::sauber((string)($p['pid'] ?? ''), 64);
        $pdo = Speicher::pdo();
        $ohne = "vorname = '' AND nachname = ''";
        $s = $pdo->prepare("UPDATE studien SET name = CASE WHEN $ohne THEN ? ELSE name END, vorname = CASE WHEN $ohne THEN ? ELSE vorname END,
            nachname = CASE WHEN $ohne THEN ? ELSE nachname END, geburtsdatum = CASE WHEN geburtsdatum = '' THEN ? ELSE geburtsdatum END,
            geschlecht = CASE WHEN geschlecht = '' THEN ? ELSE geschlecht END, pid = CASE WHEN pid = '' THEN ? ELSE pid END
            WHERE quelle = 'import' AND nummer != '' AND (CASE WHEN ltrim(nummer, '0') = '' THEN '0' ELSE ltrim(nummer, '0') END) = ?
              AND (($ohne) OR (geburtsdatum = '' AND ? != '') OR (geschlecht = '' AND ? != '') OR (pid = '' AND ? != ''))");
        $s->execute([$name, $vor, $nach, $geb, $ges, $pid, $nummer, $geb, $ges, $pid]);
        $pdo->prepare('INSERT OR REPLACE INTO import_patienten (nummer, name, vorname, nachname, geburtsdatum, geschlecht) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$nummer, $name, $vor, $nach, $geb, $ges]);
        return $s->rowCount();
    }

    /** Übernommene Untersuchung eines Patienten an einem Tag (anlegen, wenn es sie noch nicht gibt). */
    private static function studie(array $z, string $datum, int $jetzt): int {
        $pdo = Speicher::pdo();
        $uid = Studien::uid('import:' . $z['nummer'] . ':' . $datum);
        $s = $pdo->prepare('SELECT id FROM studien WHERE uid = ?');
        $s->execute([$uid]);
        $id = $s->fetchColumn();
        if ($id !== false) return (int)$id;
        $p = $pdo->prepare('SELECT * FROM import_patienten WHERE nummer IN (?, ?) ORDER BY nummer = ? DESC LIMIT 1');
        $p->execute([$z['nummer'], Studien::nummerGleich((string)$z['nummer']), $z['nummer']]);
        $pat = $p->fetch() ?: ['name' => $z['name'] !== '' ? $z['name'] : 'Patient ' . $z['nummer'], 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '', 'geschlecht' => ''];
        $zeit = (int)strtotime($datum . ' ' . ($z['uhrzeit'] ?? '12:00:00'));
        $pdo->beginTransaction();
        $lauf = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM studien')->fetchColumn();
        $pdo->prepare("INSERT INTO studien (nr, uid, art, geraet, quelle, nummer, name, vorname, nachname, geburtsdatum, geschlecht, status, erstellt, bilder_zeit, uebertragen, pdf_abgelegt) VALUES (?, ?, 'frei', 0, 'import', ?, ?, ?, ?, ?, ?, 'uebertragen', ?, ?, ?, ?)")
            ->execute([sprintf('PH%08d', $lauf), $uid, $z['nummer'], $pat['name'], $pat['vorname'], $pat['nachname'], $pat['geburtsdatum'], $pat['geschlecht'], $zeit, $zeit, $jetzt, $jetzt]);
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $id;
    }

    /** Vorschaubild (360 px) und Maße; null, wenn das Bild nicht lesbar ist. Schreibt bei PNG zusätzlich das JPEG. */
    private static function bildAblegen(string $roh, string $ordner, int $nr, bool $vollSchreiben): ?array {
        $i = function_exists('imagecreatefromstring') ? @imagecreatefromstring($roh) : false;
        if ($i === false) return null;
        $w = imagesx($i);
        $h = imagesy($i);
        if ($w < 16 || $h < 16 || $w > 12000 || $h > 12000) return null;
        if ($vollSchreiben) {
            $voll = imagecreatetruecolor($w, $h);
            imagefill($voll, 0, 0, imagecolorallocate($voll, 0, 0, 0));
            imagecopy($voll, $i, 0, 0, 0, 0, $w, $h);
            imagejpeg($voll, "$ordner/$nr.jpg", 90);
        }
        $f = min(1.0, 360 / max($w, $h));
        $k = imagecreatetruecolor(max(1, (int)round($w * $f)), max(1, (int)round($h * $f)));
        imagecopyresampled($k, $i, 0, 0, 0, 0, imagesx($k), imagesy($k), $w, $h);
        imagejpeg($k, "$ordner/k$nr.jpg", 80);
        @chmod("$ordner/$nr.jpg", 0600);
        @chmod("$ordner/k$nr.jpg", 0600);
        return [$w, $h];
    }

    /** Standbild eines Films über ffmpeg (nur Pipes, wegen open_basedir); '' wenn es nicht geht. */
    private static function standbild(string $film): string {
        if (!function_exists('proc_open')) return '';
        $p = @proc_open([self::$ffmpeg, '-nostdin', '-loglevel', 'error', '-i', $film, '-frames:v', '1', '-f', 'image2pipe', '-c:v', 'mjpeg', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) return '';
        fclose($pipes[0]);
        $aus = (string)stream_get_contents($pipes[1], 20 * 1024 * 1024);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return proc_close($p) === 0 ? $aus : '';
    }

    /**
     * Einen Teil einer Datei annehmen; mit dem letzten Teil wird sie eingeordnet.
     * @return array{stand:string} stand: weiter | bild | film | dicom | patient | doppelt | ohne (keine Patientennummer) | fehler
     */
    public static function teil(string $pfad, string $bytes, int $von, int $gesamt, int $zeitMs, int $ebene, ?int $jetzt = null): array {
        $jetzt ??= time();
        $endung = strtolower(pathinfo($pfad, PATHINFO_EXTENSION));
        if (!in_array($endung, self::ENDUNGEN, true)) return ['stand' => 'fehler'];
        if ($gesamt < 1 || $gesamt > self::MAX_DATEI || $von < 0 || strlen($bytes) > self::TEIL + 1024 || $von + strlen($bytes) > $gesamt) throw new \InvalidArgumentException('Die Datei ist zu groß oder unvollständig.');
        $dir = Speicher::$data . '/import';
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $tmp = $dir . '/teil-' . substr(hash('sha256', $pfad), 0, 24);
        if ($von === 0) file_put_contents($tmp, '');
        if (!is_file($tmp) || filesize($tmp) !== $von) { @unlink($tmp); throw new \InvalidArgumentException('Die Teile der Datei kamen nicht der Reihe nach an. Bitte erneut übernehmen.'); }
        file_put_contents($tmp, $bytes, FILE_APPEND);
        @chmod($tmp, 0600);
        clearstatcache(true, $tmp);
        if ($von + strlen($bytes) < $gesamt) return ['stand' => 'weiter'];
        try {
            return ['stand' => self::einordnen($pfad, $tmp, $endung, $zeitMs, $ebene, $jetzt)];
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }

    private static function einordnen(string $pfad, string $tmp, string $endung, int $zeitMs, int $ebene, int $jetzt): string {
        if ($endung === 'gdt') {
            $p = self::gdt((string)file_get_contents($tmp));
            if ($p === null) return 'fehler';
            self::patientMerken($p);
            return 'patient';
        }
        $z = self::ziel($pfad, $ebene);
        if ($endung === 'dcm') {
            // DICOM wandelt der Hintergrunddienst (Name, Geburtsdatum und Untersuchungstag stehen in der Datei)
            $kopf = (string)file_get_contents($tmp, false, null, 128, 4);
            if ($kopf !== 'DICM') return 'fehler';
            rename($tmp, Speicher::$data . '/import/' . ($z['nummer'] ?? '') . '_' . substr(hash_file('sha256', $tmp) ?: bin2hex(random_bytes(16)), 0, 32) . '.dcm');
            return 'dicom';
        }
        if ($z === null) return 'ohne';
        $pruef = 'imp:' . hash_file('sha256', $tmp);
        $pdo = Speicher::pdo();
        $d = $pdo->prepare('SELECT 1 FROM bilder WHERE sop = ?');
        $d->execute([$pruef]);
        if ($d->fetchColumn()) return 'doppelt';
        $datei = $zeitMs > 0 ? date('Y-m-d', intdiv($zeitMs, 1000)) : date('Y-m-d', $jetzt);
        $datum = $z['datum'] !== '' ? $z['datum'] : ($datei >= '1990-01-01' && $datei <= date('Y-m-d', $jetzt + 86400) ? $datei : date('Y-m-d', $jetzt));
        $studie = self::studie($z, $datum, $jetzt);
        $ordner = Studien::ordner($studie);
        if (!is_dir($ordner)) mkdir($ordner, 0700, true);
        $n = $pdo->prepare('SELECT COALESCE(MAX(nr), 0) + 1 FROM bilder WHERE studie = ?');
        $n->execute([$studie]);
        $nr = (int)$n->fetchColumn();
        // Laufende Nummer aus dem Dateinamen behalten (Reihenfolge der Serie), solange sie in dieser Untersuchung frei ist
        if (isset($z['lfd']) && $z['lfd'] > 0) {
            $frei = $pdo->prepare('SELECT 1 FROM bilder WHERE studie = ? AND nr = ?');
            $frei->execute([$studie, $z['lfd']]);
            if (!$frei->fetchColumn() && !is_file("$ordner/{$z['lfd']}.jpg")) $nr = $z['lfd'];
        }
        $aufnahme = isset($z['uhrzeit']) ? (int)strtotime($datum . ' ' . $z['uhrzeit']) : $jetzt;
        // Lässt sich die Datei nicht lesen, bleibt keine leere Untersuchung zurück
        $leer = static function () use ($pdo, $studie, $ordner): string {
            $z = $pdo->prepare('SELECT COUNT(*) FROM bilder WHERE studie = ?');
            $z->execute([$studie]);
            if ((int)$z->fetchColumn() === 0) { $pdo->prepare("DELETE FROM studien WHERE id = ? AND quelle = 'import'")->execute([$studie]); @rmdir($ordner); }
            return 'fehler';
        };
        $film = '';
        if (in_array($endung, self::FILM, true)) {
            $kopf = (string)file_get_contents($tmp, false, null, 4, 4);
            if ($kopf !== 'ftyp') return $leer();
            $stand = self::standbild($tmp);
            $mass = $stand !== '' ? self::bildAblegen($stand, $ordner, $nr, true) : null;
            if ($mass === null) return $leer();
            rename($tmp, "$ordner/$nr.mp4");
            @chmod("$ordner/$nr.mp4", 0600);
            $film = "$nr.mp4";
        } else {
            $roh = (string)file_get_contents($tmp);
            $jpeg = str_starts_with($roh, "\xFF\xD8");
            $mass = self::bildAblegen($roh, $ordner, $nr, !$jpeg);
            if ($mass === null) return $leer();
            if ($jpeg) { rename($tmp, "$ordner/$nr.jpg"); @chmod("$ordner/$nr.jpg", 0600); }
        }
        $pdo->prepare('INSERT INTO bilder (studie, nr, art, datei, film, sop, zeit, abgelegt, breite, hoehe) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$studie, $nr, $film !== '' ? 'clip' : 'bild', "$nr.jpg", $film, $pruef, $aufnahme, $jetzt, $mass[0], $mass[1]]);
        return $film !== '' ? 'film' : 'bild';
    }

    /** Zahl der übernommenen Untersuchungen und Bilder (für die Einstellungen). */
    public static function stand(): array {
        $pdo = Speicher::pdo();
        return ['studien' => (int)$pdo->query("SELECT COUNT(*) FROM studien WHERE quelle = 'import'")->fetchColumn(),
            'bilder' => (int)$pdo->query("SELECT COUNT(*) FROM bilder b JOIN studien s ON s.id = b.studie WHERE s.quelle = 'import'")->fetchColumn(),
            'wartend' => count(glob(Speicher::$data . '/import/*.dcm') ?: [])];
    }
}
