<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Wir liegen zurück“: Das Team trägt den Verzug von heute ein (Spalten tage.verzug…), alle sehen ihn. Eine SMS geht nur auf Knopfdruck hinaus, für alle mit demselben neutralen
 * Text, und nur an Termine von heute, die noch kommen. Es zählt nur die Nummer, an die schon die SMS zu diesem Termin ging; wer keine bekommt, steht zum Anrufen da.
 * Tabelle verzug_info: wer für wie viele Minuten schon informiert ist.
 */
final class Verzug {
    public const MINUTEN = [15, 30, 45, 60];
    /** Kurz nach „Aufgeholt“ neu eingetragen (verklickt) zählt als derselbe Verzug: Niemand bekommt dieselbe SMS zweimal. */
    private const DERSELBE = 1800;
    /** So lange (Sekunden) darf eine SMS im Ausgang liegen, etwa weil schon 60 in dieser Stunde hinausgingen; spätestens bis zum Termin. Danach stimmt sie nicht mehr: bitte anrufen. */
    private const FRIST = 900;

    // ---- Schalter und Stand -----------------------------------------------------------------------------------------

    public static function an(): bool { return Speicher::wert('verzug_an', '1') === '1'; }
    public static function einschalten(bool $an): void { Speicher::setzen('verzug_an', $an ? '1' : '0'); }

    /** Verzug von heute. @return array{minuten:int, seit:int, wer:string}|null */
    public static function heute(): ?array {
        $z = self::an() ? Speicher::zeile('SELECT verzug, verzug_seit, verzug_wer FROM tage WHERE tag = ? AND verzug > 0', [Zeit::heute()]) : null;
        return $z ? ['minuten' => (int)$z['verzug'], 'seit' => (int)$z['verzug_seit'], 'wer' => (string)$z['verzug_wer']] : null;
    }

    /** Verzug eintragen oder ändern, 0 = aufgeholt. „seit“ bleibt beim Ändern stehen. SMS mit der früheren Angabe, die noch im Ausgang warten, bleiben hier. @return int so viele */
    public static function setzen(\PraxisherzModul $k, int $minuten, string $wer): int {
        if (!self::an()) throw new \InvalidArgumentException('„Wir liegen zurück“ ist ausgeschaltet.');
        if ($minuten !== 0 && !in_array($minuten, self::MINUTEN, true)) throw new \InvalidArgumentException('Bitte 15, 30, 45 oder 60 Minuten wählen.');
        $alt = Speicher::schreiben(static function () use ($minuten, $wer): int {
            $alt = self::heute();
            Speicher::tun('INSERT INTO tage(tag, verzug, verzug_seit, verzug_wer) VALUES(?, ?, ?, ?) ON CONFLICT(tag) DO UPDATE SET verzug = excluded.verzug, verzug_seit = excluded.verzug_seit, verzug_wer = excluded.verzug_wer',
                [Zeit::heute(), $minuten, $minuten ? ($alt['seit'] ?? Zeit::jetzt()) : 0, $minuten ? mb_substr($wer, 0, 120) : '']);
            return $alt['minuten'] ?? 0;
        });
        if ($alt === $minuten) return 0;
        $weg = count(array_filter(Speicher::zeilen("SELECT id FROM nachrichten WHERE art = 'verzug' AND stand = 'wartet' AND job <> ''"), static fn(array $n): bool => Nachricht::zurueck($k, (int)$n['id'])));
        if ($weg) Speicher::tun("DELETE FROM rueck WHERE aktion = 'verzug-sms'");                      // sonst stünde dort noch „Die SMS wird gleich verschickt“
        return $weg;
    }

    /** Für den Prüfwert der Tagesliste: Ändert jemand den Verzug oder informiert die Patienten, laden die anderen PCs neu. */
    public static function pruefwert(): string {
        $v = self::heute();
        return $v ? $v['minuten'] . '.' . $v['seit'] . '.' . implode(',', array_map('strval', (array)Speicher::zeile('SELECT COUNT(*) AS n, COALESCE(MAX(i.zeit), 0) AS z, COALESCE(SUM(n.stand = \'fehler\'), 0) AS f FROM verzug_info i LEFT JOIN nachrichten n ON n.id = i.nachricht'))) : (self::an() ? '' : 'aus');
    }

    /** Kommt heute noch jemand in die Praxis? Wer angerufen wird, wartet zu Hause; dafür heißt es „ab“. */
    public static function kommtNoch(): bool { return Speicher::zahl("SELECT COUNT(*) FROM termine t JOIN terminarten a ON a.kennung = t.terminart WHERE t.tag = ? AND t.stand IN ('gebucht', 'vorgemerkt') AND a.anruf = 0 AND t.beginn > CAST(? AS INTEGER)", [Zeit::heute(), Zeit::jetzt()]) > 0; }

    // ---- Wer erfährt es wie -----------------------------------------------------------------------------------------

    /**
     * Termine von heute, die noch kommen (nicht „ist da“, abgesagt oder vorbei), ohne Telefontermine.
     * @return array{sms:list<array<string,mixed>>, anrufen:list<array{termin:array<string,mixed>, grund:string}>, informiert:list<int>}
     */
    public static function lage(\PraxisherzModul $k): array {
        $o = ['sms' => [], 'anrufen' => [], 'informiert' => []];
        $v = self::heute();
        if (!$v) return $o;
        Nachricht::abgleichen($k);
        $geht = $k->nachrichtenBereit()['sms'];
        foreach (Termine::amTag($k, Zeit::heute()) as $t) {
            if (!in_array($t['stand'], ['gebucht', 'vorgemerkt'], true) || $t['beginn'] <= Zeit::jetzt() || Anruf::istAnruf($t)) continue;
            $da = self::informiert($t['id'], $v);
            if ($da === 'ja') { $o['informiert'][] = $t['id']; continue; }
            $grund = $da !== '' ? $da : ($geht ? self::ohneSms($k, $t) : 'SMS ist nicht eingerichtet');
            if ($grund === '') $o['sms'][] = $t; else $o['anrufen'][] = ['termin' => $t, 'grund' => $grund];
        }
        return $o;
    }

    /** „ja“ = weiß es schon (mindestens so viele Minuten), '' = noch nicht, sonst der Grund, warum die SMS nicht ankam. */
    private static function informiert(int $termin, array $v): string {
        $z = Speicher::zeile('SELECT n.stand FROM verzug_info i LEFT JOIN nachrichten n ON n.id = i.nachricht WHERE i.termin = ? AND i.minuten >= CAST(? AS INTEGER) AND i.zeit >= CAST(? AS INTEGER) ORDER BY i.zeit DESC LIMIT 1',
            [$termin, $v['minuten'], min($v['seit'], Zeit::jetzt() - self::DERSELBE)]);
        return !$z ? '' : ($z['stand'] === 'fehler' ? 'SMS nicht verschickt' : 'ja');
    }

    /** Warum dieser Termin keine SMS bekommt, '' = er bekommt eine: nur an die Nummer, an die schon die SMS zu diesem Termin ging. */
    private static function ohneSms(\PraxisherzModul $k, array $t): string {
        if ($t['handy'] === '') return 'keine Handynummer';
        // Wie bei der Bestätigung (Nachricht::vormerken): Online eingetippt und nicht als seine Nummer bekannt – bliebe die SMS aus, wüsste ein Fremder, dass der Genannte hier Patient ist
        $e = Kontakt::eintrag($t['patient']);
        if (($e['einw_sms'] ?? '') === 'nein' && ($t['handy_von'] !== 'patient' || \PraxisherzPatienten::seine($e, $t['handy']))) return 'möchte keine SMS';
        $n = Speicher::zeile("SELECT id, stand, zeit, nummer FROM nachrichten WHERE termin = ? AND art IN ('neu', 'verlegt') AND stand <> 'zurueck' ORDER BY id DESC LIMIT 1", [$t['id']]);
        if (!$n) return 'hat keine SMS zum Termin bekommen';
        if ($n['stand'] !== 'gesendet') return $n['stand'] === 'fehler' ? 'die SMS zum Termin kam nicht an' : 'die SMS zum Termin ist noch unterwegs';
        // SMS von früher haben noch keinen Prüfwert: Sie gelten, solange niemand die Angaben geändert hat
        $gleich = $n['nummer'] !== '' ? hash_equals((string)$n['nummer'], Nachricht::nummer($k, $t['handy'])) : !Speicher::zahl("SELECT COUNT(*) FROM verlauf WHERE termin = ? AND was = 'Angaben geändert' AND zeit >= CAST(? AS INTEGER)", [$t['id'], $n['zeit']]);
        return $gleich ? '' : 'neue Handynummer, noch ohne SMS';
    }

    // ---- SMS --------------------------------------------------------------------------------------------------------

    /**
     * Den gezeigten Terminen die SMS schicken. $minuten = der Verzug, der auf der Seite stand: Hat ihn inzwischen jemand geändert, geht nichts hinaus.
     * Je Termin erst vermerken, dann ablegen: Zwei Klicks im selben Augenblick ergeben eine SMS. @param list<int> $ids @return array{termine:list<int>, nachrichten:list<int>, ohne:int}
     */
    public static function informieren(\PraxisherzModul $k, int $minuten, array $ids, string $wer): array {
        $o = ['termine' => [], 'nachrichten' => [], 'ohne' => 0];
        $wer = mb_substr($wer, 0, 120);
        $darf = array_column(self::lage($k)['sms'], null, 'id');                                       // prüft auch das Verzeichnis; nicht in der Schreibsperre
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if (!isset($darf[$id])) continue;
            $n = Speicher::schreiben(static function () use ($k, $minuten, $id, $wer, $darf): int {
                $v = self::heute();
                if (!$v || $v['minuten'] !== $minuten) throw new \InvalidArgumentException('Der Verzug wurde gerade geändert. Es ging keine weitere SMS hinaus. Bitte noch einmal ansehen.');
                $t = Speicher::zeile("SELECT fassung FROM termine WHERE id = ? AND stand IN ('gebucht', 'vorgemerkt') AND beginn > CAST(? AS INTEGER)", [$id, Zeit::jetzt()]);
                if (!$t || (int)$t['fassung'] !== $darf[$id]['fassung'] || self::informiert($id, $v) !== '') return 0;
                Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, wer, nummer) VALUES(?, 'verzug', ?, 'wartet', ?, ?, ?)", [$id, $t['fassung'], Zeit::jetzt(), $wer, Nachricht::nummer($k, $darf[$id]['handy'])]);
                $n = (int)Speicher::pdo()->lastInsertId();
                Speicher::tun('INSERT OR REPLACE INTO verzug_info(termin, minuten, zeit, nachricht, wer) VALUES(?, ?, ?, ?, ?)', [$id, $minuten, Zeit::jetzt(), $n, $wer]);
                return $n;
            });
            if (!$n) continue;
            if (Nachricht::ablegen($k, $n, $darf[$id]['handy'], Nachricht::verzugText($k, $minuten), max(1, min(self::FRIST, $darf[$id]['beginn'] - Zeit::jetzt()))) !== '') { $o['ohne']++; continue; }
            // Sagte in genau diesem Augenblick jemand ab, verlegte oder änderte den Verzug, sah er sie noch nicht im Ausgang liegen
            if (((self::heute()['minuten'] ?? 0) !== $minuten || !Speicher::zahl("SELECT COUNT(*) FROM termine WHERE id = ? AND stand IN ('gebucht', 'vorgemerkt')", [$id])) && Nachricht::zurueck($k, $n)) continue;
            $o['termine'][] = $id; $o['nachrichten'][] = $n;
        }
        return $o;
    }
}
