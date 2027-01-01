<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Zusatzwerte zur Blutabnahme an einem Termin (docs/MODUL-SCHNITTSTELLE.md, „Laborauftrag am Termin“): Der Kalender legt den Wunsch verschlüsselt in den
 * Austauschordner, die Kasse rechnet (allein Laborpakete::auswahl), lässt unterschreiben und kassiert. Zurück geht nur der Stand, ohne Namen, Werte und Beträge.
 *
 * Ein Wunsch ist kein Vertrag. Was zur Unterschrift geht, wird mit den Preisen dieses Tages festgehalten (Angebot); kassiert wird genau das. Ändert sich danach
 * die Auswahl, braucht es eine neue Unterschrift. Werte, die das Labor berechnet, stehen im Angebot, nie in Summe, Rechnung oder Zahlung der Praxis.
 * Der Zahlungsstand kommt immer aus den Zahlungen (payments.labor): Ein Storno gibt den Schritt damit von selbst wieder frei.
 */
final class Laborauftraege {
    public static string $austausch = '/var/spool/praxisherz/austausch/kalender_kasse';
    /** In der Spalte bis steht der Termin und so viele Tage dazu. Wie lange ein Auftrag wirklich bleibt, sagt die Löschfrist „laborauftraege“ (weg()). Abgesagt und nie bezahlt: Name und Werte sind sofort weg. */
    public const BEHALTEN_TAGE = 90;
    /** Mehr Zeilen nimmt der Vertrag nicht (Seite::MAX_LEISTUNGEN im Modul Signatur) */
    public const ZEILEN_MAX = 60;
    /** Leistung „code“ im Vertrag aus Signatur: nur ein Verweis auf ein Angebot, nie eine Leistung des Katalogs */
    public const CODE = 'labor';
    private const MAX_BYTES = 32768;
    private const MAX_ANGEBOTE = 12;
    private const HEX32 = '/^[a-f0-9]{32}$/D';

    public function __construct(private Config $config, private Database $db, private Vertraege $vertraege) {}

    // ---- Verschlüsselung -------------------------------------------------------------------------------------------------------------

    private function geheim(array $d): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox(json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $nonce, (string)hex2bin((string)$this->config->get('app', 'encryption_key'))));
    }
    /** null = nicht lesbar */
    private function klar(string $text): ?array {
        $roh = base64_decode($text, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($roh === false || strlen($roh) < $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES) return null;
        $k = sodium_crypto_secretbox_open(substr($roh, $n), substr($roh, 0, $n), (string)hex2bin((string)$this->config->get('app', 'encryption_key')));
        $d = $k === false ? null : json_decode($k, true);
        return is_array($d) ? $d : null;
    }

    /** Schlüsselpaar, mit dem der Kalender für die Kasse verschlüsselt; der geheime Teil liegt nur verschlüsselt in der eigenen Datenbank. */
    private function paar(): string {
        $lesen = fn(): string => (string)hex2bin((string)($this->klar((string)($this->db->one("SELECT value FROM settings WHERE key='labor.schluessel'")['value'] ?? ''))['paar'] ?? ''));
        if (strlen($p = $lesen()) === SODIUM_CRYPTO_BOX_KEYPAIRBYTES) return $p;
        return $this->db->transaction(function () use ($lesen): string {
            if (strlen($p = $lesen()) === SODIUM_CRYPTO_BOX_KEYPAIRBYTES) return $p;
            $p = sodium_crypto_box_keypair();
            $this->db->query("INSERT INTO settings(key,value,updated_at) VALUES('labor.schluessel',?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at", [$this->geheim(['paar' => bin2hex($p)]), time()]);
            return $p;
        });
    }

    // ---- Austausch mit dem Kalender --------------------------------------------------------------------------------------------------

    /** Schlüssel hinlegen, Wünsche einlesen, Stand melden (jede Minute und beim Öffnen). Fehlt der Kalender, passiert nichts. Wirft nie. */
    public function abgleichen(): void {
        $this->loeschen();
        try {
            if (!@is_dir(self::$austausch) || is_link(self::$austausch)) return;
            $paar = $this->paar();
            Laboranlaesse::schreiben(self::$austausch . '/schluessel', base64_encode(sodium_crypto_box_publickey($paar)));
            foreach (array_slice(glob(self::$austausch . '/wunsch/*.json') ?: [], 0, 2000) as $datei) $this->einlesen($datei, $paar);
            $this->leeren();
            foreach ($this->db->query('SELECT kennung FROM laborauftraege')->fetchAll() as $z) $this->melden((string)$z['kennung']);
        } catch (\Throwable) {
            // Der Austausch darf die Kasse nie aufhalten.
        }
    }

    /** Vor Vertrag und Zahlung: Hat der Kalender an genau diesem Auftrag gerade etwas geändert oder ihn abgesagt? Nie in einer Transaktion, die Datei einer Absage ist danach weg. Wirft nie. */
    public function auffrischen(string $kennung): void {
        $datei = self::$austausch . '/wunsch/' . $kennung . '.json';
        try { if (preg_match(self::HEX32, $kennung) === 1 && @is_file($datei) && !is_link(self::$austausch)) $this->einlesen($datei, $this->paar()); } catch (\Throwable) {}
    }

    private function einlesen(string $datei, string $paar): void {
        $kennung = basename($datei, '.json');
        if (preg_match(self::HEX32, $kennung) !== 1 || is_link($datei) || (int)@filesize($datei) > self::MAX_BYTES) return;
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || ($d['kennung'] ?? null) !== $kennung || !is_string($d['box'] ?? null) || !is_string($d['pruef'] ?? null) || preg_match('/^[a-f0-9]{16,64}$/D', $d['pruef']) !== 1) return;
        $da = $this->db->one('SELECT pruef FROM laborauftraege WHERE kennung=?', [$kennung]);
        if ($da !== null && $da['pruef'] === $d['pruef']) return;
        // Für einen früheren Schlüssel verschlüsselt: Der Kalender schreibt die Datei beim nächsten Lauf neu.
        $klar = sodium_crypto_box_seal_open((string)base64_decode($d['box'], true), $paar);
        $w = $klar === false ? null : self::pruefen(json_decode($klar, true), $kennung);
        if ($w === null) return;
        if (!$w['gilt']) {
            $this->db->query('UPDATE laborauftraege SET gilt=0, pruef=? WHERE kennung=?', [$d['pruef'], $kennung]);
            @unlink($datei);
            return;
        }
        $bis = (new \DateTimeImmutable($w['termin']['tag']))->modify('+' . self::BEHALTEN_TAGE . ' days')->format('Y-m-d');
        if (($weg = $this->weg()) !== null && $bis < $weg) return;
        $this->db->query('INSERT INTO laborauftraege(kennung,fassung,pruef,daten,gilt,bis) VALUES(?,?,?,?,1,?)
            ON CONFLICT(kennung) DO UPDATE SET fassung=excluded.fassung,pruef=excluded.pruef,daten=excluded.daten,gilt=1,bis=excluded.bis', [$kennung, $w['fassung'], $d['pruef'], $this->geheim($w), $bis]);
    }

    /** Was in der Spalte bis davor liegt, ist über die Löschfrist hinaus; null = nichts löschen */
    private function weg(): ?string {
        $tag = Aufbewahrung::tag('laborauftraege');
        return $tag === null ? null : (new \DateTimeImmutable($tag))->modify('+' . self::BEHALTEN_TAGE . ' days')->format('Y-m-d');
    }

    /** Nach Ablauf der Frist verschwindet der Auftrag, auch wenn es das Modul Kalender nicht mehr gibt. Wirft nie. */
    private function loeschen(): void {
        try {
            if (($weg = $this->weg()) === null) return;
            foreach ($this->db->query('SELECT kennung FROM laborauftraege WHERE bis < ?', [$weg])->fetchAll() as $z) {
                @unlink(self::$austausch . '/stand/' . $z['kennung'] . '.json');
                $this->db->query('DELETE FROM laborauftraege WHERE kennung=?', [$z['kennung']]);
            }
        } catch (\Throwable) {}
    }

    /**
     * Abgesagt oder jetzt bei jemand anderem, und nichts bezahlt oder berechnet: Name, Werte und Angebote sind sofort weg. Wird die Absage zurückgenommen, schreibt der Kalender den Wunsch neu;
     * eine Unterschrift zählt dann wieder, solange das Angebot dasselbe ist (vertrag).
     */
    private function leeren(): void {
        foreach ($this->db->query("SELECT kennung FROM laborauftraege WHERE gilt=0")->fetchAll() as $z) {
            $a = $this->eins((string)$z['kennung']);
            if ($a === null || self::leer($a) || $this->zahlung((string)$z['kennung']) !== 'offen') continue;
            $w = ['patient' => ['nummer' => '', 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '', 'geschlecht' => ''], 'versicherung' => '', 'pakete' => [], 'werte' => [], 'laborwerte' => [], 'gespraech' => false] + $a['w'];
            $this->db->query("UPDATE laborauftraege SET daten=?, angebote='' WHERE kennung=? AND gilt=0", [$this->geheim($w), $z['kennung']]);
        }
    }
    /** Schon geleert: Der Termin gilt nicht mehr, Angaben stehen keine mehr da */
    public static function leer(array $a): bool { return !$a['gilt'] && $a['angebote'] === [] && $a['w']['patient']['nachname'] === '' && $a['w']['pakete'] === []; }

    /** Wunsch aus dem Kalender prüfen; null = unbrauchbar. */
    private static function pruefen(mixed $d, string $kennung): ?array {
        if (!is_array($d) || ($d['kennung'] ?? null) !== $kennung || !is_int($d['fassung'] ?? null) || !is_bool($d['gilt'] ?? null)) return null;
        if (!$d['gilt']) return ['gilt' => false];
        $text = static fn(mixed $w, int $max): string => is_string($w) && mb_check_encoding($w, 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', $w)), 0, $max) : '';
        $preis = static fn(mixed $w): ?int => is_int($w) && $w >= 0 && $w <= 1000000 ? $w : null;
        $tag = static fn(mixed $w): string => is_string($w) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $w, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $w : '';
        $t = is_array($d['termin'] ?? null) ? $d['termin'] : []; $p = is_array($d['patient'] ?? null) ? $d['patient'] : [];
        if ($tag($t['tag'] ?? null) === '' || !is_int($t['id'] ?? null) || $t['id'] < 1) return null;
        $liste = static fn(string $feld, int $max): array => array_slice(is_array($d[$feld] ?? null) ? array_values($d[$feld]) : [], 0, $max);
        $pakete = $werte = $labor = [];
        foreach ($liste('pakete', 100) as $x) if (is_array($x) && is_string($x['id'] ?? null) && preg_match('/^[a-z0-9-]{1,40}$/D', $x['id']) === 1) $pakete[$x['id']] = ['id' => $x['id'], 'name' => $text($x['name'] ?? '', 80), 'preis_cents' => $preis($x['preis_cents'] ?? null)];
        foreach ($liste('werte', 40) as $x) if (is_string($x) && preg_match('/^[0-9A-Za-z.]{1,12}$/D', $x) === 1) $werte[$x] = $x;
        foreach ($liste('laborwerte', 20) as $x) if (is_array($x) && ($n = $text($x['name'] ?? '', 80)) !== '') $labor[mb_strtolower($n)] = ['name' => $n, 'preis_cents' => $preis($x['preis_cents'] ?? null)];
        $nummer = ltrim($text($p['nummer'] ?? '', 12), '0');
        return ['gilt' => true, 'fassung' => $d['fassung'], 'termin' => ['id' => $t['id'], 'tag' => $t['tag'], 'uhr' => is_string($t['uhr'] ?? null) && preg_match('/^\d{2}:\d{2}$/D', $t['uhr']) ? $t['uhr'] : ''],
            'abgenommen' => is_int($d['abgenommen'] ?? null) ? max(0, $d['abgenommen']) : 0,
            'patient' => ['nummer' => preg_match('/^[1-9][0-9]{0,11}$/D', $nummer) === 1 ? $nummer : '', 'vorname' => $text($p['vorname'] ?? '', 80), 'nachname' => $text($p['nachname'] ?? '', 80), 'geburtsdatum' => $tag($p['geburtsdatum'] ?? null),
                'geschlecht' => in_array($p['geschlecht'] ?? '', ['m', 'w'], true) ? $p['geschlecht'] : ''],
            'versicherung' => isset(Laborpakete::VERSICHERUNGEN[$d['versicherung'] ?? '']) ? $d['versicherung'] : '', 'pakete' => array_values($pakete), 'werte' => array_values(array_map('strval', $werte)), 'laborwerte' => array_values($labor),
            'gespraech' => ($d['gespraech'] ?? null) === true, 'ohne' => ($d['ohne'] ?? null) === true];
    }

    /** Stand an den Kalender: nur Fassung, Vertrag und Zahlung. Geschrieben wird nur bei Änderung. Wirft nie. */
    public function melden(string $kennung): void {
        try {
            $a = $this->eins($kennung);
            if ($a === null || !@is_dir(self::$austausch)) return;
            $ordner = self::$austausch . '/stand';
            if (is_link($ordner)) return;
            if (!is_dir($ordner)) { @mkdir($ordner, 0770); @chmod($ordner, 0770); }
            $vertrag = $this->vertrag($a);
            if ($vertrag !== null && $a['angebote'] === []) $this->db->query("UPDATE laborauftraege SET angebote=? WHERE kennung=? AND angebote=''", [$this->geheim([$vertrag['angebot']]), $kennung]);
            $zahlung = $this->zahlung($kennung);
            $summe = $vertrag !== null ? $vertrag['angebot']['summe'] : $this->rechnung($a)['summe_cents'];
            $neu = ['format' => 1, 'kennung' => $kennung, 'fassung' => (int)$a['fassung'], 'vertrag' => $vertrag !== null ? 'unterschrieben' : 'offen', 'zahlung' => $zahlung === 'offen' && $summe === 0 ? 'keine' : $zahlung];
            $alt = json_decode((string)@file_get_contents($ordner . '/' . $kennung . '.json'), true);
            if (is_array($alt) && array_diff_key($alt, ['am' => 1]) === $neu) return;
            Laboranlaesse::schreiben($ordner . '/' . $kennung . '.json', json_encode($neu + ['am' => time()], JSON_THROW_ON_ERROR));
        } catch (\Throwable) {}
    }

    // ---- Auftrag ---------------------------------------------------------------------------------------------------------------------

    /** Auftrag mit gelesenen Daten (w = Wunsch, angebote = Liste); null = gibt es nicht (mehr). */
    public function eins(string $kennung): ?array {
        $z = preg_match(self::HEX32, $kennung) === 1 ? $this->db->one('SELECT * FROM laborauftraege WHERE kennung=?', [$kennung]) : null;
        if ($z === null || ($w = $this->klar((string)$z['daten'])) === null) return null;
        return ['w' => $w, 'angebote' => $z['angebote'] === '' ? [] : ($this->klar((string)$z['angebote']) ?? []), 'papier' => json_decode((string)$z['papier'], true) ?: null, 'gilt' => (bool)$z['gilt']] + $z;
    }
    public function zumBesuch(string $visit): ?array {
        $z = $visit === '' ? null : $this->db->one('SELECT kennung FROM laborauftraege WHERE visit_id=?', [$visit]);
        return $z === null ? null : $this->eins((string)$z['kennung']);
    }
    public function besuchMerken(string $kennung, string $visit): void { $this->db->query('UPDATE laborauftraege SET visit_id=? WHERE kennung=?', [$visit, $kennung]); }
    /** Name, wie ihn die Kasse schreibt */
    public static function name(array $a): string { return trim($a['w']['patient']['vorname'] . ' ' . $a['w']['patient']['nachname']); }

    /** Was heute zu berechnen wäre: allein aus Laborpakete::auswahl. laborwerte = alles mit Rechnung vom Labor (Pakete als Richtwert, dazu die freien Werte). */
    private function rechnung(array $a): array {
        $w = $a['w'];
        $alter = $w['patient']['geburtsdatum'] === '' ? null : (new \DateTimeImmutable($w['patient']['geburtsdatum']))->diff(new \DateTimeImmutable($w['termin']['tag']))->y;
        // Ohne Versicherung kommt kein Vertrag zustande (hindernis); gerechnet wird bis dahin ohne Beratung und Blutabnahme.
        $o = (new Laborpakete($this->db))->auswahl(array_column($w['pakete'], 'id'), $alter, $w['patient']['geschlecht'], $w['versicherung'] ?: 'kasse', $w['werte'], $w['laborwerte'] !== []);
        $o['laborwerte'] = [...array_map(static fn(array $x): array => ['name' => $x['name'], 'preis_cents' => $x['preis_cents'], 'schon' => $x['preis_cents'] === 0], $o['labor']),
            ...array_map(static fn(array $x): array => $x + ['schon' => false], $w['laborwerte'])];
        // Ein freier Wert, der unter demselben Namen schon in der Auswahl steht, zählt nur dort: nie zweimal im Vertrag, nie zwei Rechnungen dafür
        $namen = array_map(static fn(string $n): string => mb_strtolower(trim($n)), [...array_column(array_filter($o['pakete'], static fn(array $x): bool => $x['gewaehlt']), 'name'), ...array_column($o['positionen'], 'label'), ...array_column($o['labor'], 'name')]);
        $frei = count($o['labor']); $o['doppelt'] = [];
        foreach ($o['laborwerte'] as $i => $x) if ($i >= $frei && in_array(mb_strtolower($x['name']), $namen, true)) { $o['doppelt'][] = $x['name']; unset($o['laborwerte'][$i]); }
        $o['laborwerte'] = array_values($o['laborwerte']);
        return $o;
    }

    /** Prüfwert der Auswahl: Nur wenn sie dieselbe ist, zählt eine Unterschrift noch. Ohne Patientennummer: Kommt sie erst später dazu, bleibt es derselbe Patient. */
    private static function wahl(array $a): string {
        $w = $a['w'];
        $p = array_column($w['pakete'], 'id'); $z = $w['werte']; sort($p, SORT_STRING); sort($z, SORT_STRING);
        $l = array_map(static fn(array $x): array => [mb_strtolower($x['name']), $x['preis_cents']], $w['laborwerte']); sort($l);
        return substr(hash('sha256', json_encode([$w['versicherung'], $p, $z, $l, $w['patient']['geburtsdatum'], mb_strtolower(self::name($a))], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 32);
    }

    /** Warum noch kein Vertrag möglich ist; '' = nichts im Weg. */
    private function hindernis(array $a, array $o): string {
        $w = $a['w']; $p = $w['patient'];
        if (($s = self::sperre($a)) !== '') return $s;
        if ($p['vorname'] === '' || $p['nachname'] === '' || $p['geburtsdatum'] === '') return 'Für den Vertrag fehlen Name oder Geburtsdatum. Bitte am Termin eintragen.';
        if ($w['versicherung'] === '') return 'Bitte zuerst am Termin die Versicherung wählen.';
        $reden = array_column(array_filter($o['pakete'], static fn(array $x): bool => $x['gewaehlt'] && $x['gespraech']), 'name');
        if ($reden && !$w['gespraech']) return 'Vor „' . implode('“, „', $reden) . '“ steht ein Gespräch mit dem Arzt. Bitte am Termin „Gespräch geführt“ ankreuzen.';
        if (!$o['positionen'] && !$o['laborwerte']) return 'Es sind keine Zusatzwerte gewählt.';
        if (count($o['positionen']) > self::ZEILEN_MAX || count($o['laborwerte']) > self::ZEILEN_MAX) return 'Das sind zu viele Werte für einen Vertrag, höchstens ' . self::ZEILEN_MAX . ' Zeilen. Bitte am Termin weniger wählen.';
        return '';
    }
    /** Geht an diesem Auftrag gar nichts mehr, auch mit Unterschrift nicht? '' = doch */
    private static function sperre(array $a): string {
        if (!$a['gilt']) return 'Der Termin ist abgesagt oder gehört jetzt jemand anderem. Es ist nichts zu bezahlen.';
        return ($a['w']['ohne'] ?? false) ? 'Das Blut wurde ohne die Zusatzwerte abgenommen. Werden sie doch bestimmt, bitte am Termin „Doch angefordert“ wählen.' : '';
    }

    private static function posten(array $o): array { return array_map(static fn(array $i): array => ['on_request' => 1] + $i, $o['positionen']); }

    /** Angebot aus dem heutigen Stand; die Kennung steht über Auftrag, Positionen, Preisen und Laborwerten. */
    private function angebot(array $a, array $o): array {
        $d = ['posten' => self::posten($o), 'summe' => $o['summe_cents'], 'laborwerte' => $o['laborwerte']];
        return ['id' => substr(hash('sha256', json_encode([$a['kennung'], $d, self::wahl($a)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 32), 'wahl' => self::wahl($a), 'am' => time()] + $d;
    }

    /** Heutiges Angebot festhalten (geht gleich zur Unterschrift). Nur in einer Transaktion. */
    private function festhalten(string $kennung, mixed $fassung): array {
        $a = $this->offen($kennung, $fassung);
        $o = $this->rechnung($a);
        if (($h = $this->hindernis($a, $o)) !== '') throw new Problem($h, 409);
        if ($this->vertrag($a) !== null) throw new Problem('Dieser Vertrag ist schon unterschrieben.', 409);
        $n = $this->angebot($a, $o);
        $alle = array_values(array_filter($a['angebote'], static fn(array $x): bool => $x['id'] !== $n['id']));
        $this->db->query('UPDATE laborauftraege SET angebote=? WHERE kennung=?', [$this->geheim([$n, ...array_slice($alle, 0, self::MAX_ANGEBOTE - 1)]), $kennung]);
        return $n;
    }

    /** Auftrag mit passender Fassung; sonst hat jemand am Termin etwas geändert. */
    private function offen(string $kennung, mixed $fassung): array {
        $a = $this->eins($kennung) ?? throw new Problem('Dieser Auftrag ist nicht mehr da. Bitte die Seite neu laden.', 409);
        if (!is_int($fassung) || $fassung !== (int)$a['fassung']) throw new Problem('Am Termin wurde inzwischen etwas geändert. Bitte neu laden.', 409);
        if (($s = self::sperre($a)) !== '') throw new Problem($s, 409);
        $z = $this->zahlung($kennung);
        if ($z === 'laeuft') throw new Problem('Die Kartenzahlung läuft gerade. Bitte abwarten oder zuerst abbrechen.', 409);
        if ($z !== 'offen') throw new Problem('Dazu gibt es schon eine Rechnung. Bitte diese zuerst stornieren.', 409);
        return $a;
    }

    /**
     * Unterschriebenes Angebot zur jetzigen Auswahl: am Pad (Vertrag aus Signatur mit der Kennung des Angebots) oder auf Papier. null = fehlt noch.
     * @return array{angebot:array,am:int,papier:string}|null papier = wer es vermerkt hat
     */
    public function vertrag(array $a): ?array {
        $wahl = self::wahl($a); $p = $a['w']['patient'];
        // Nach einer zurückgenommenen Absage ist die Liste leer (leeren): Steht heute noch dasselbe Angebot da, gilt die Unterschrift weiter.
        foreach ($a['angebote'] ?: ($a['gilt'] ? [$this->angebot($a, $this->rechnung($a))] : []) as $x) {
            if ($x['wahl'] !== $wahl) continue;
            if (($a['papier']['id'] ?? '') === $x['id']) return ['angebot' => $x, 'am' => (int)$a['papier']['am'], 'papier' => (string)$a['papier']['von']];
            $am = $this->vertraege->laborUnterschrieben($x['id'], $x['summe'], $p['nummer'], self::name($a), $p['geburtsdatum']);
            if ($am !== null) return ['angebot' => $x, 'am' => $am, 'papier' => ''];
        }
        return null;
    }

    /** offen | laeuft (Karte am Terminal) | bezahlt | rechnung (Überweisung steht aus), allein aus den Zahlungen */
    public function zahlung(string $kennung): string {
        $p = array_column($this->db->query('SELECT payment_status FROM payments WHERE labor=? AND storno_at IS NULL AND voided_at IS NULL AND payment_status IN (' . App::AKTIV_SQL . ",'transfer_open')", [$kennung])->fetchAll(), 'payment_status');
        return match (true) { !$p => 'offen', in_array('successful', $p, true) => 'bezahlt', in_array('transfer_open', $p, true) => 'rechnung', default => 'laeuft' };
    }

    /**
     * Darf ein gescheiterter oder abgebrochener Versuch noch einmal kassiert werden (andere Zahlungsart, gleicher Betrag)? Nur, wenn er genau dem entspricht, was heute unterschrieben ist.
     * Steht zum Auftrag schon eine Rechnung aus, bleibt es bei deren Inhalt.
     */
    public function nochGueltig(array $versuch): void {
        $a = $this->eins((string)$versuch['labor']) ?? throw new Problem('Dieser Auftrag ist nicht mehr da. Bitte die Seite neu laden.', 409);
        if ($this->zahlung($a['kennung']) === 'rechnung') return;
        $x = $this->zurZahlung($a['kennung'], (int)$a['fassung']);
        $p = json_decode((string)($versuch['invoice_json'] ?? ''), true)['patient'] ?? [];
        $person = $a['w']['patient'];
        if ($x['summe'] !== (int)$versuch['amount_cents'] || json_encode($x['posten']) !== json_encode(json_decode((string)$versuch['services_json'], true))
            || mb_strtolower(trim((string)($p['name'] ?? ''))) !== mb_strtolower(self::name($a)) || (string)($p['birthdate'] ?? '') !== $person['geburtsdatum']) throw new Problem('Seit diesem Versuch wurde am Termin etwas geändert. Bitte neu laden und die Zahlung neu starten.', 409);
    }

    /** Für App::start: das unterschriebene Angebot. Ohne Unterschrift, vor der Blutabnahme oder mit alter Fassung gibt es keine Zahlung. @return array{posten:list<array>,summe:int,tag:string} */
    public function zurZahlung(string $kennung, mixed $fassung): array {
        $a = $this->offen($kennung, $fassung);
        $v = $this->vertrag($a) ?? throw new Problem('Für die Zusatzwerte fehlt die Unterschrift. Ohne sie wird nichts berechnet.', 409);
        if (!$a['w']['abgenommen']) throw new Problem('Kassiert wird erst nach der Blutabnahme. Bitte am Termin „Blut abgenommen“ wählen.', 409);
        if ($v['angebot']['summe'] <= 0) throw new Problem('Hier berechnet nur das Labor. An der Kasse ist nichts zu bezahlen.', 409);
        return ['posten' => $v['angebot']['posten'], 'summe' => $v['angebot']['summe'], 'tag' => $this->zeit($a['w']['abgenommen'])->format('Y-m-d')];
    }

    // ---- Aktionen der Kassenansicht --------------------------------------------------------------------------------------------------

    /** Vertrag für Signatur: Angebot mit den Preisen von heute. Den Text setzt Signatur aus ihrer Vorlage zusammen. */
    public function zurUnterschrift(string $kennung, mixed $fassung): array {
        return $this->db->transaction(function () use ($kennung, $fassung): array {
            $n = $this->festhalten($kennung, $fassung);
            return ['id' => $n['id'], 'posten' => self::zeilen($n['posten']), 'summe_cents' => $n['summe'], 'laborwerte' => $n['laborwerte'], 'patient' => $this->eins($kennung)['w']['patient']];
        });
    }

    /** „Auf Papier unterschrieben“: mit Person und Zeit, für genau das Angebot, das auf dem Bildschirm stand ($angebot = seine Kennung). */
    public function papier(string $kennung, mixed $fassung, mixed $angebot, string $wer): void {
        $this->db->transaction(function () use ($kennung, $fassung, $angebot, $wer): void {
            $n = $this->festhalten($kennung, $fassung);
            if ($angebot !== $n['id']) throw new Problem('Der Preis hat sich inzwischen geändert. Bitte neu laden und den Betrag mit dem Papier vergleichen.', 409);
            $this->db->query('UPDATE laborauftraege SET papier=? WHERE kennung=?', [json_encode(['id' => $n['id'], 'von' => $wer, 'am' => time()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $kennung]);
        });
    }
    public function papierWeg(string $kennung, mixed $fassung): void {
        $this->db->transaction(function () use ($kennung, $fassung): void { $this->offen($kennung, $fassung); $this->db->query("UPDATE laborauftraege SET papier='' WHERE kennung=?", [$kennung]); });
    }

    /** GOÄ-Zeilen für die Anzeige und den Vertrag @return list<array{name:string,code:string,faktor:string,preis_cents:int,grund:string}> */
    private static function zeilen(array $posten): array {
        return array_map(static fn(array $i): array => ['name' => (string)$i['label'], 'code' => (string)$i['goae_code'], 'faktor' => strtr((string)$i['factor'], '.', ','), 'preis_cents' => (int)$i['price_cents'], 'grund' => (string)($i['reason'] ?? ''),
            'gekappt' => isset($i['hoechstwert'])], $posten);
    }

    /** Alles für die Karte in der Kassenansicht. */
    public function karte(array $a): array {
        $w = $a['w']; $o = $this->rechnung($a); $v = $this->vertrag($a); $zahlung = $this->zahlung($a['kennung']);
        $hinweise = [];
        $da = array_column(array_filter($o['pakete'], static fn(array $x): bool => $x['gewaehlt']), null, 'id');
        $gibt = array_column((new Laborpakete($this->db))->fuerPatienten(), 'id');
        if ($v === null) foreach ($w['pakete'] as $p) {
            $name = '„' . ($p['name'] ?: $p['id']) . '“';
            if (!isset($da[$p['id']])) $hinweise[] = in_array($p['id'], $gibt, true) ? $name . ' passt nicht zu Alter oder Geschlecht, oder am Patienten fehlt die Angabe.' : $name . ': Gibt es nicht mehr.';
            elseif ($p['preis_cents'] !== null && $p['preis_cents'] !== $da[$p['id']]['preis_cents']) $hinweise[] = $name . ' kostet jetzt ' . self::euro($da[$p['id']]['preis_cents']) . '. Der Patient hat ' . self::euro($p['preis_cents']) . ' gelesen.';
        }
        if ($v === null) foreach ($o['doppelt'] as $n) $hinweise[] = '„' . $n . '“ steht schon in der Auswahl und zählt nur einmal.';
        // Schon einmal ausgedruckt oder ans Pad geschickt, seither ein anderer Preis: Das alte Blatt gilt nicht
        $wahl = self::wahl($a); $alt = $v === null ? (array_values(array_filter($a['angebote'], static fn(array $x): bool => $x['wahl'] === $wahl))[0] ?? null) : null;
        if ($alt !== null && $alt['summe'] !== $o['summe_cents']) $hinweise[] = 'Der Preis hat sich geändert: Der letzte Vertrag nannte ' . self::euro($alt['summe']) . ', jetzt sind es ' . self::euro($o['summe_cents']) . '. Bitte neu ausdrucken.';
        foreach ($w['werte'] as $z) if ($v === null && !in_array($z, array_column($o['werte'], 'ziffer'), true)) $hinweise[] = 'Der Wert mit der Ziffer ' . $z . ' gehört nicht mehr zum Basislabor.';
        if (!$a['gilt'] && $zahlung === 'bezahlt') $hinweise[] = 'Der Termin ist abgesagt, bezahlt ist schon. Bitte Rückzahlung prüfen.';
        if (!$a['gilt'] && $zahlung === 'rechnung') $hinweise[] = 'Der Termin ist abgesagt, die Rechnung ist noch offen. Bitte prüfen.';
        $x = $v['angebot'] ?? $this->angebot($a, $o);
        $sperre = self::sperre($a);
        $ab = $w['abgenommen'] > 0 ? $this->zeit($w['abgenommen']) : null;
        return ['kennung' => $a['kennung'], 'fassung' => (int)$a['fassung'], 'gilt' => $a['gilt'], 'angebot' => $x['id'], 'gesperrt' => $sperre !== '', 'termin' => $w['termin'] + ['text' => (new \DateTimeImmutable($w['termin']['tag']))->format('d.m.Y') . ($w['termin']['uhr'] !== '' ? ', ' . $w['termin']['uhr'] . ' Uhr' : '')],
            'versicherung' => Laborpakete::VERSICHERUNGEN[$w['versicherung']] ?? '', 'abgenommen' => $ab === null ? '' : $ab->format($ab->format('Y-m-d') === $this->heute() ? 'H:i' : 'd.m., H:i'),
            'posten' => self::zeilen($x['posten']), 'summe_cents' => $x['summe'], 'laborwerte' => $x['laborwerte'], 'hinweise' => $hinweise, 'hindernis' => $v !== null || in_array($zahlung, ['bezahlt', 'rechnung', 'laeuft'], true) ? ($zahlung === 'offen' ? $sperre : '') : $this->hindernis($a, $o),
            'vertrag' => $v === null ? null : ['am' => $this->zeit($v['am'])->format('d.m.Y, H:i'), 'papier' => $v['papier']], 'neu_noetig' => $v === null && $this->fruehere($a), 'zahlung' => $zahlung];
    }
    /** Unterschrieben war schon einmal etwas anderes: Die Auswahl hat sich seither geändert. */
    private function fruehere(array $a): bool {
        $p = $a['w']['patient'];
        foreach ($a['angebote'] as $x) if (($a['papier']['id'] ?? '') === $x['id'] || $this->vertraege->laborUnterschrieben($x['id'], $x['summe'], $p['nummer'], self::name($a), $p['geburtsdatum']) !== null) return true;
        return false;
    }

    private static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.') . ' €'; }
    private function zeit(int $zeit): \DateTimeImmutable { return (new \DateTimeImmutable('@' . $zeit))->setTimezone(new \DateTimeZone((string)$this->config->get('app', 'timezone'))); }
    private function heute(): string { return $this->zeit(time())->format('Y-m-d'); }
}
