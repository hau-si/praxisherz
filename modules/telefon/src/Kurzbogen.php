<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * „Kurzfragebogen schicken“ am Anliegen: Der Patient beantwortet vor dem Rückruf oder Termin wenige Fragen, die Antworten stehen danach hier am Anliegen,
 * Warnzeichen oben in Rot. Bögen, Versand und Antwortseite gehören dem Modul Fragebogen (dort Kurzbogen.php); ausgetauscht wird über den Ordner
 * fragebogen_telefon (docs/MODUL-SCHNITTSTELLE.md), Angaben zum Patienten und Antworten darin immer verschlüsselt.
 *
 * Im Stand (Klartext) steht nur kurz = {auftrag, zeit, stand, warn, gesehen, von}; Titel, Antworten, Warnzeichen und Fehlergrund liegen verschlüsselt neben den
 * Kommentaren (Art „kurz“). Alles, was hier ankommt, darf zweimal ankommen.
 */
final class Kurzbogen {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_telefon';
    /** Die Liste der Bögen gilt eine Stunde; der Abgleich im Modul Fragebogen erneuert sie alle zehn Minuten. */
    public const FRISCH = 3600;
    /** Stände, die jemand ansehen muss (bis dahin Marke in der Liste und Hinweis auf der Startseite). */
    private const ANSEHEN = ['da', 'pruefen', 'fehler'];
    private const FERTIG = ['da', 'zurueck', 'fehler'];
    private const MAX = 400000;

    private static function da(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** Eingeschaltete Kurzbögen und Schlüssel des Moduls Fragebogen; [] = nicht installiert, nichts eingeschaltet oder der Abgleich dort steht. */
    private static function angebotDatei(?int $jetzt = null): array {
        if (!self::da()) return [];
        $d = json_decode((string)@file_get_contents(self::$austausch . '/kurzboegen.json'), true);
        $jetzt ??= time();
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_int($d['zeit'] ?? null) || abs($jetzt - $d['zeit']) > self::FRISCH) return [];
        $schluessel = base64_decode((string)($d['schluessel'] ?? ''), true);
        if (!is_string($schluessel) || strlen($schluessel) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) return [];
        $boegen = [];
        foreach (array_slice((array)($d['boegen'] ?? []), 0, 40) as $b) {
            if (!is_array($b) || !is_int($b['id'] ?? null) || !is_string($b['titel'] ?? null) || $b['titel'] === '') continue;
            $boegen[$b['id']] = ['id' => $b['id'], 'titel' => mb_substr($b['titel'], 0, 80), 'symbol' => is_string($b['symbol'] ?? null) && preg_match('/^[a-z0-9-]{1,40}$/D', $b['symbol']) ? $b['symbol'] : 'dokument', 'ab' => max(0, (int)($b['ab'] ?? 0))];
        }
        return ['boegen' => $boegen, 'schluessel' => $schluessel];
    }

    /** Kurzbögen für dieses Alter. @return list<array{id:int, titel:string, symbol:string, ab:int}> */
    public static function liste(string $geburt, ?int $jetzt = null): array {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburt)) return [];
        $alter = (int)(new \DateTimeImmutable($geburt))->diff(new \DateTimeImmutable(date('Y-m-d', $jetzt ?? time())))->y;
        return array_values(array_filter(self::angebotDatei($jetzt)['boegen'] ?? [], static fn(array $b): bool => $b['ab'] <= $alter));
    }

    /**
     * Was der Knopf am Anliegen anbietet: nur mit sicher zugeordnetem Patienten (Name und Geburtsdatum), auf dem Weg SMS, und nie zwei zugleich.
     * $weg = Sofort::weg. @return array{boegen:list<array>, text:string}
     */
    public static function angebot(\PraxisherzModul $k, array $v, ?array $patient, ?array $weg): array {
        $leer = ['boegen' => [], 'text' => ''];
        if ($patient === null || $weg === null || $weg['weg'] !== 'sms' || (!($weg['hinterlegt'] ?? true) && ($weg['stimmt'] ?? '') === '') || ($v['ort'] ?? '') !== 'offen' || self::unterwegs($v['stand']) || trim(self::name($patient)) === '') return $leer;
        $boegen = self::liste((string)($patient['geburt'] ?? ''));
        return $boegen ? ['boegen' => $boegen, 'text' => self::smsText($k)] : $leer;
    }

    /** Text der SMS zum Lesen vor dem Klick; verschickt wird sie vom Modul Fragebogen mit demselben Text (Praxis → Texte und Signatur). */
    private static function smsText(\PraxisherzModul $k): string {
        try { return $k->festerText('kurzbogen_sms', ['link' => '[Link zum Fragebogen]'])['text']; } catch (\Throwable) { return ''; }
    }

    private static function name(array $p): string { return trim((string)($p['vorname'] ?? '') . ' ' . (string)($p['nachname'] ?? '')); }

    /** Der Link gilt zwei Tage, danach meldet sich das Modul Fragebogen; bleibt es stumm, sperrt der alte Bogen keinen neuen mehr. */
    private const STUMM = 5 * 86400;
    /** Ist noch einer offen? Auch ein beantworteter, den im Modul Fragebogen noch jemand freigeben muss (Geburtsdatum passt nicht): Seine Antworten kommen erst noch. */
    public static function unterwegs(array $st): bool { return in_array($st['kurz']['stand'] ?? '', ['unterwegs', 'pruefen'], true) && time() - $st['kurz']['zeit'] < self::STUMM; }

    /** Ist etwas angekommen, das noch niemand gesehen hat? '' | da | warn | pruefen | fehler (nicht gesehen, obwohl der neueste noch läuft: Antwort auf einen früheren) */
    public static function neu(array $st): string {
        $x = $st['kurz'] ?? null;
        if ($x === null || $x['gesehen']) return '';
        return $x['warn'] ? 'warn' : (in_array($x['stand'], self::ANSEHEN, true) ? $x['stand'] : 'da');
    }

    /** Steht in einem der Kurzfragebögen dieses Anliegens ein Warnzeichen (auch wenn danach ein weiterer hinausging)? */
    public static function warnzeichen(array $v): bool { return array_filter(self::daten($v), static fn(array $x): bool => $x['warn'] !== [] || $x['achtung']) !== []; }

    /**
     * Gehört dieser Bogen noch zum Patienten am Anliegen? Name und Geburtsdatum von damals, wenn dort inzwischen jemand anderes oder niemand mehr zugeordnet ist, sonst ''.
     * Die Antworten sind immer die von damals.
     */
    public static function andere(array $x, ?array $patient): string {
        $f = is_array($x['fuer'] ?? null) ? $x['fuer'] : [];
        if (($f['name'] ?? '') === '') return '';
        $nr = [ltrim((string)($f['nummer'] ?? ''), '0'), ltrim((string)($patient['nummer'] ?? ''), '0')];
        if ($patient !== null && ($nr[0] !== '' && $nr[1] !== '' ? $nr[0] === $nr[1] : self::name($patient) === $f['name'] && (string)($patient['geburt'] ?? '') === ($f['geburt'] ?? ''))) return '';
        return $f['name'] . ', geb. ' . implode('.', array_reverse(explode('-', (string)($f['geburt'] ?? ''))));
    }

    /**
     * Kurzfragebogen schicken: Auftrag an das Modul Fragebogen. Das Anliegen liegt bis zur Antwort unter „Später“, spätestens am nächsten Praxistag ist es wieder
     * oben; Dringendes, Rückfragen beim Arzt und ein schon vereinbarter Zeitpunkt bleiben, wo sie sind. $kennung bekommt die Kennung für „Rückgängig“.
     */
    public static function schicken(\PraxisherzModul $k, string $id, int $bogen, int $warten, int $sekunden, mixed $gezeigt = '', ?string &$kennung = null, mixed $stimmt = ''): string {
        $kennung = '';
        return Anlage::gesperrt('sofort', static function () use ($k, $id, $bogen, $warten, $sekunden, $gezeigt, $stimmt, &$kennung): string {
            $v = Sofort::offenes($k, $id);
            if (self::unterwegs($v['stand'])) throw new \InvalidArgumentException('Zu diesem Anliegen ist schon ein Kurzfragebogen unterwegs.');
            $p = Sofort::patient($k, $v);
            $weg = Sofort::weg($v, $p, Sofort::lage($k));
            $b = array_column(self::angebot($k, $v, $p, $weg)['boegen'], null, 'id')[$bogen] ?? null;
            if ($b === null) throw new \InvalidArgumentException('Dieser Kurzfragebogen lässt sich hier nicht schicken. Nötig sind ein zugeordneter Patient mit Geburtsdatum und seine Handynummer.');
            Sofort::hinweisPruefen($k, $id, $weg['an'], $gezeigt);
            Sofort::bestaetigen($k, $v, $p, $weg['an'], $stimmt);
            Vorgaenge::schluesselSicherstellen($k);
            if (!Vorgaenge::schluesselBereitstellen(self::$austausch)) throw new \InvalidArgumentException('Der Kurzfragebogen ließ sich nicht ablegen. Bitte noch einmal versuchen.');
            $auftrag = bin2hex(random_bytes(16));
            $jetzt = time();
            // Zuerst der Stand, dann der Auftrag: So findet jede Antwort ihr Anliegen
            $kennung = Vorgaenge::kurzBeginnen($k, $id, $auftrag, $b['titel'], $sekunden, ['name' => self::name($p), 'geburt' => (string)$p['geburt'], 'nummer' => (string)($p['nummer'] ?? '')]);
            $klar = (string)json_encode(['auftrag' => $auftrag, 'anliegen' => $id, 'bogen' => $b['id'], 'name' => self::name($p), 'geburtsdatum' => (string)$p['geburt'], 'nummer' => (string)($p['nummer'] ?? ''),
                'geschlecht' => (string)($p['geschlecht'] ?? ''), 'telefon' => $weg['an'], 'wer' => $k->name() ?: $k->benutzer()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            try {
                $o = self::$austausch . '/auftraege';
                if (!is_dir($o)) { @mkdir($o, 0770); @chmod($o, 0770); }
                Anlage::atomar($o . '/' . $auftrag . '.json', (string)json_encode(['format' => 1, 'anliegen' => $id, 'ab' => $jetzt + $warten,
                    'box' => base64_encode(sodium_crypto_box_seal($klar, self::angebotDatei()['schluessel']))]), 0660);
            } catch (\Throwable $e) {
                Vorgaenge::kurzVerwerfen($k, $id, $auftrag);
                $kennung = '';
                error_log('telefon: Kurzfragebogen: ' . get_class($e));
                throw new \InvalidArgumentException('Der Kurzfragebogen ließ sich nicht ablegen. Es ging nichts hinaus.');
            }
            return 'Kurzfragebogen „' . $b['titel'] . '“' . ($warten > 0 ? ' wird gleich verschickt.' : ' wird verschickt.');
        });
    }

    /** „Rückgängig“: Auftrag wieder wegnehmen. false = das Modul Fragebogen hat ihn schon, die SMS ist unterwegs. */
    public static function zuruecknehmen(string $auftrag): bool {
        return preg_match('/^[0-9a-f]{32}$/D', $auftrag) === 1 && @unlink(self::$austausch . '/auftraege/' . $auftrag . '.json');
    }

    /**
     * Antworten und Stände abholen (bei jedem Blick auf die Liste). Unlesbares wird verworfen, was gerade nicht geht, bleibt liegen. Liefert die Zahl der Änderungen.
     */
    public static function einsammeln(?\PraxisherzModul $k = null): int {
        if (!self::da()) return 0;
        Vorgaenge::schluesselBereitstellen(self::$austausch);
        $n = 0;
        $dateien = @glob(self::$austausch . '/antworten/*.json.enc') ?: [];
        // älteste zuerst, damit „bitte prüfen“ vor den freigegebenen Antworten drankommt
        usort($dateien, static fn($a, $b) => ((int)@filemtime($a) <=> (int)@filemtime($b)) ?: strcmp($a, $b));
        foreach ($dateien as $f) {
            if (!preg_match('/^[0-9a-f]{32}-[0-9a-f]{6}\.json\.enc$/D', basename($f)) || is_link($f) || (int)@filesize($f) > self::MAX) { @unlink($f); continue; }
            $roh = @file_get_contents($f);
            if (!is_string($roh)) continue;
            try { $d = Vorgaenge::oeffnen($k ??= tf_modul(), $roh); }
            catch (\RuntimeException $e) { error_log('telefon: Antwort zum Kurzfragebogen: ' . get_class($e)); if (time() - (int)@filemtime($f) > 7 * 86400) @unlink($f); continue; }
            catch (\Throwable) { continue; }
            $x = self::pruefen($d);
            if ($x === null || $x['auftrag'] !== substr(basename($f), 0, 32)) { @unlink($f); continue; }
            try { if (Vorgaenge::kurzAngekommen($k, $x)) $n++; } catch (\Throwable $e) { error_log('telefon: Kurzfragebogen: ' . get_class($e)); continue; }
            @unlink($f);
        }
        return $n;
    }

    /** Nur bekannte Felder in bekannter Form übernehmen. */
    private static function pruefen(array $d): ?array {
        $t = static fn($x, int $max): string => is_string($x) ? mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]+/u', ' ', $x)), 0, $max) : '';
        if (($d['format'] ?? 0) !== 1 || !preg_match('/^[0-9a-f]{32}$/D', (string)($d['auftrag'] ?? '')) || !is_string($d['anliegen'] ?? null) || !in_array($d['stand'] ?? '', ['da', 'pruefen', 'fehler', 'abgelaufen', 'zurueck'], true)) return null;
        $zeilen = [];
        foreach (array_slice((array)($d['zeilen'] ?? []), 0, 60) as $z) {
            if (is_array($z) && $t($z['frage'] ?? '', 160) !== '') $zeilen[] = ['frage' => $t($z['frage'], 160), 'text' => $t($z['text'] ?? '', 3000)] + (($z['hinweis'] ?? false) === true ? ['hinweis' => true] : []);
        }
        return ['auftrag' => $d['auftrag'], 'anliegen' => $d['anliegen'], 'stand' => $d['stand'], 'zeit' => is_int($d['zeit'] ?? null) ? $d['zeit'] : time(), 'titel' => $t($d['titel'] ?? '', 120),
            'einladung' => preg_match('/^[0-9A-Za-z_-]{8,60}$/D', (string)($d['einladung'] ?? '')) ? $d['einladung'] : '', 'warn' => array_values(array_filter(array_map(static fn($w) => $t($w, 300), array_slice((array)($d['warn'] ?? []), 0, 40)))),
            'achtung' => ($d['achtung'] ?? false) === true, 'zeilen' => $zeilen, 'grund' => $t($d['grund'] ?? '', 300)];
    }

    /** Darf ein Anliegen mit diesem Stand diese Meldung noch bekommen? Zweimal Angekommenes und Überholtes ändert nichts. */
    public static function gilt(?array $kurz, array $x): bool {
        return $kurz !== null && $kurz['auftrag'] === $x['auftrag'] && $kurz['stand'] !== $x['stand'] && !in_array($kurz['stand'], self::FERTIG, true);
    }

    /** Kurzfragebögen des Anliegens zum Anzeigen, neuester zuerst (auftrag, stand, titel, zeit, dazu Antworten, Warnzeichen oder Grund). @return list<array> */
    public static function daten(array $v): array {
        $o = [];
        foreach (array_reverse((array)($v['kommentare'] ?? [])) as $x) if (is_array($x) && ($x['art'] ?? '') === 'kurz' && is_array($x['kurz'] ?? null)) $o[] = $x['kurz'] + ['zeit' => (int)$x['zeit'], 'titel' => '', 'einladung' => '', 'warn' => [], 'zeilen' => [], 'grund' => '', 'achtung' => false];
        return $o;
    }

    /** Pfad des Moduls Fragebogen in der Seitenleiste dieser Person, '' = kein Zugang. */
    public static function pfad(\PraxisherzModul $k): string {
        $m = $k->menue();
        foreach ((array)($m['ids'] ?? []) as $href => $id) if ($id === 'fragebogen') return (string)$href;
        return '';
    }
}
