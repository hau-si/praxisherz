<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Akuttermin im Telefonmenü buchen (Wunsch des Nutzers 25.12.2026; Ablauf am Telefon: lib/kzf_akut.py). Ein- und ausgeschaltet wird es im Modul Kalender, er allein
 * vergibt die Zeiten. Hier: Texte der Ansagen (anlage.json unter kienzlefon.akut), der Zustand für den Kalender (menue/telefon.json) und die Zuordnung des
 * Patienten zum gebuchten Termin (menue/patient/<Vorgang>.json, versiegelt mit dem öffentlichen Schlüssel des Kalenders). Austausch: docs/MODUL-SCHNITTSTELLE.md.
 */
final class Akut {
    /** Name → [Titel, Vorgabe]; gleich TEXTE in lib/kzf_akut.py (Test). */
    public const TEXTE = [
        'akut_frage' => ['Frage: akut krank?', 'Sind Sie akut krank? Für einen Akuttermin drücken Sie die 1. Er ist nur für akute Beschwerden. Für alle anderen Termine drücken Sie die 2.'],
        'akut_notfall' => ['Hinweis auf den Notruf', 'Bei Brustschmerzen oder plötzlicher starker Luftnot legen Sie bitte auf und wählen Sie die 1 1 2.'],
        'akut_frei' => ['Vor den freien Zeiten', 'Frei ist:'],
        'akut_t1' => ['Nach der ersten Zeit', 'Dafür drücken Sie die 1.'],
        'akut_t2' => ['Nach der zweiten Zeit', 'Dafür die 2.'],
        'akut_t3' => ['Nach der dritten Zeit', 'Dafür die 3.'],
        'akut_sonst' => ['Nach allen Zeiten', 'Passt nichts davon, drücken Sie die 4. Noch einmal hören: die 0.'],
        'akut_erst' => ['Nach der Wahl', 'Bitte bleiben Sie dran. Fest ist der Termin erst, wenn wir es Ihnen sagen.'],
        'akut_name' => ['Name war nicht zu hören', 'Ich habe nichts gehört. Bitte sagen Sie Ihren Vor- und Nachnamen.'],
        'akut_moment' => ['Während der Kalender bucht', 'Einen Moment bitte.'],
        'akut_gebucht' => ['Gebucht, danach die Uhrzeit', 'Ihr Akuttermin ist gebucht.'],
        'akut_sms' => ['Bestätigung bei einer Handynummer', 'Eine Bestätigung kommt per SMS an die Nummer, von der Sie anrufen.'],
        'akut_ohne_sms' => ['Statt der SMS bei einer Festnetznummer', 'Bitte merken Sie sich die Zeit.'],
        'akut_beschwerden' => ['Frage: Beschwerden', 'Welche Beschwerden haben Sie? Sprechen Sie kurz oder legen Sie auf.'],
        'akut_ende' => ['Am Ende, danach noch einmal die Uhrzeit', 'Zur Erinnerung:'],
        'akut_tschuess' => ['Abschied', 'Auf Wiederhören.'],
        'akut_voll' => ['Keine Zeit frei', 'Zurzeit können wir keinen Akuttermin vergeben. Bitte sprechen Sie Ihr Anliegen auf, wir melden uns.'],
        'akut_aufnahme' => ['Keine Zeit gewählt', 'Dann sprechen Sie Ihr Anliegen bitte auf, wir melden uns.'],
        'akut_weg' => ['Zeit inzwischen vergeben', 'Diese Zeit konnten wir leider nicht buchen. Wir melden uns bei Ihnen.'],
        'akut_unklar' => ['Der Kalender antwortet nicht', 'Ihr Terminwunsch ist aufgenommen. Wir melden uns bei Ihnen.'],
    ];
    /** Diese Ziffern muss der Text nennen (gleich lib/kzf_akut.py). */
    public const ZIFFERN = ['akut_frage' => '12', 'akut_t1' => '1', 'akut_t2' => '2', 'akut_t3' => '3', 'akut_sonst' => '4'];
    /** Uhrzeiten nur für die Hörprobe. */
    public const BEISPIELE = ['beispiel1', 'beispiel2'];
    public const MAX_TEXT = 300;
    /** „Ablauf anhören“: so hört ihn jemand, der eine Zeit wählt und eine Handynummer hat. */
    public const PROBE = ['akut_frage', 'akut_notfall', 'akut_frei', 'beispiel1', 'akut_t1', 'beispiel2', 'akut_t2', 'akut_sonst', 'akut_erst', 'akut_moment', 'akut_gebucht', 'beispiel1', 'akut_sms', 'akut_beschwerden', 'akut_ende', 'beispiel1', 'akut_tschuess'];
    /** Zustand für den Kalender → Satz für diese Seite, Ziel zum Beheben. */
    public const ZUSTAND = [
        'ok' => ['Läuft.', ''],
        'ki' => ['Läuft. Solange die KI Gespräche führt, kommt das Menü erst nach einem Tastendruck.', ''],
        'ablauf' => ['Das Telefon nutzt das ausführliche Menü. Bitte auf „Einfach“ stellen.', '/sprachmenue?b=e-ablauf#tf-bereich'],
        'taste' => ['Im Telefonmenü hat „Termin“ keine Taste.', '/sprachmenue?b=e-menue#tf-bereich'],
        'stimme' => ['Es ist noch keine Stimme eingerichtet.', '/einstellungen?b=sprachmenue'],
        'aufnahme' => ['Das Telefon kann gerade nichts aufnehmen.', '/einstellungen?b=aufnahme'],
        'ordner' => ['Das Telefon kann dem Kalender nichts übergeben. Bitte unter Einrichtung → Module das Modul Telefon neu starten.', ''],
        'ansagen' => ['Die Ansagen entstehen gerade. Das dauert ein paar Minuten.', ''],
    ];
    private const MAX_DATEI = 20000;
    private const LEBT = 45;              // so alt darf bereit.json sein (gleich BEREIT_ALT in lib/kzf_akut.py)
    private const NOCHMAL = 3600;         // fehlende Ansagen je Stand höchstens so oft neu anstoßen
    private const LIEGT = 120;            // so lange darf eine Zuordnung liegen, bevor es am Anliegen steht
    private const INFO = 'praxisherz-menue-v1';

    public static function ordner(): string { return Kalendertermin::$austausch . '/menue'; }
    public static function ansagen(): string { return Anlage::$data . '/kienzlefon/akut'; }

    // ---- Texte ------------------------------------------------------------------------------------------------------
    public static function einstellungen(?array $cfg = null): array {
        $t = ($cfg ?? Anlage::laden())['kienzlefon']['akut']['texte'] ?? [];
        return ['texte' => is_array($t) ? array_filter(array_intersect_key($t, self::TEXTE), 'is_string') : []];
    }

    public static function text(array $e, string $name): string { return trim((string)($e['texte'][$name] ?? '')) ?: self::TEXTE[$name][1]; }

    /** Geänderte Texte übernehmen; leer oder gleich der Vorgabe = Vorgabe. Prüfung wie lib/kzf_akut.py pruefen (das prüft beim Speichern der Anlage noch einmal). */
    public static function speichern(array $cfg, array $p): array {
        $e = self::einstellungen($cfg);
        foreach (is_array($p['text'] ?? null) ? $p['text'] : [] as $name => $v) {
            if (!is_string($name) || !isset(self::TEXTE[$name]) || !is_string($v)) continue;
            [$titel, $vorgabe] = self::TEXTE[$name];
            $v = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $v));
            if ($v === '' || $v === $vorgabe) { unset($e['texte'][$name]); continue; }
            if (mb_strlen($v) > self::MAX_TEXT) throw new \InvalidArgumentException($titel . ': höchstens ' . self::MAX_TEXT . ' Zeichen.');
            $fehlt = array_filter(str_split(self::ZIFFERN[$name] ?? ''), static fn(string $z): bool => $z !== '' && !preg_match('/(?<!\d)' . $z . '(?!\d)/', $v));
            if ($fehlt) throw new \InvalidArgumentException($titel . ': Der Text muss die ' . implode(' und die ', $fehlt) . ' nennen.');
            if ($name === 'akut_notfall' && !preg_match('/1\s?1\s?2/', $v)) throw new \InvalidArgumentException($titel . ': Der Text muss die 1 1 2 nennen.');
            $e['texte'][$name] = $v;
        }
        $cfg['kienzlefon']['akut'] = $e;
        return $cfg;
    }

    /** Tondatei einer Ansage für die Hörprobe; nur Namen aus der festen Liste, null = gibt es (noch) nicht. */
    public static function tondatei(string $name): ?string {
        if (!isset(self::TEXTE[$name]) && !in_array($name, self::BEISPIELE, true)) return null;
        $f = self::ansagen() . '/' . $name . '.wav';
        return is_file($f) && !is_link($f) ? $f : null;
    }

    // ---- Zustand ----------------------------------------------------------------------------------------------------
    private static function lesen(string $name): ?array {
        $f = self::ordner() . '/' . $name;
        if (!@is_file($f) || is_link($f) || (int)@filesize($f) > self::MAX_DATEI) return null;
        $d = json_decode((string)@file_get_contents($f), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 ? $d : null;
    }

    /** Ist ein Kalender da, der das kann? */
    public static function da(): bool { return @is_dir(self::ordner()) && !is_link(self::ordner()); }

    /** Bietet der Kalender das Buchen gerade an (eingeschaltet, nicht angehalten, sein Dienst läuft)? */
    public static function an(): bool {
        clearstatcache(true, self::ordner() . '/bereit.json');
        return (self::lesen('bereit.json')['an'] ?? false) === true && abs(time() - (int)@filemtime(self::ordner() . '/bereit.json')) <= self::LEBT;
    }

    /** Ansagen, die noch fehlen: feste immer, Uhrzeiten nur, wenn eingeschaltet ist (wie fehlende() und uhrzeiten() in lib/kzf_akut.py). @return list<string> */
    public static function fehlende(): array {
        $namen = array_keys(self::TEXTE);
        $b = self::lesen('bereit.json');
        if (($b['an'] ?? false) === true) foreach ((array)($b['ansagen'] ?? []) as $x) {
            if (is_string($x) && preg_match('/^([1-7])-(\d{4})$/D', $x, $m)) array_push($namen, 'z-heute-' . $m[2], 'z-morgen-' . $m[2], 'z-' . $m[1] . '-' . $m[2]);
        }
        return array_values(array_filter(array_unique($namen), static fn(string $n): bool => !is_file(self::ansagen() . '/' . $n . '.ulaw')));
    }

    /** Der erste Grund, aus dem am Telefon nicht gebucht werden kann; sonst ok bzw. ki. */
    public static function zustand(?array $cfg = null): string {
        $cfg ??= Anlage::laden();
        $e = Einfach::einstellungen($cfg);
        $marke = @filemtime(Anlage::$data . '/kienzlefon/run/akut-ordner');
        // Die Marke setzt die Anlage beim Anruf; nach einem Neustart zählt sie nicht mehr
        $ordner = ($marke !== false && $marke >= (int)@filemtime(Anlage::$data . '/asterisk/run/asterisk.ctl')) || !@is_dir(self::ordner() . '/auftraege');
        $fehlt = self::fehlende() !== [];
        return match (true) {
            !($cfg['kienzlefon']['aktiv'] ?? false) || !$e['an'] => 'ablauf',
            $e['tasten']['termin'] === '' => 'taste',
            $fehlt && !Anlage::ttsBereit() => 'stimme',
            !Anlage::aufnahmeAn() || !Anlage::whisperLaeuft() => 'aufnahme',
            $ordner => 'ordner',
            $fehlt || !Einfach::bereit($e) => 'ansagen',
            Live::laden()['an'] => 'ki',
            default => 'ok',
        };
    }

    /** Jede Minute (Haken anrufliste): Zustand an den Kalender, fehlende Ansagen anstoßen, liegen gebliebene Zuordnungen nachholen. */
    public static function melden(\PraxisherzModul $k): void {
        if (!self::da()) return;
        $cfg = Anlage::laden();
        try { Anlage::atomar(self::ordner() . '/telefon.json', (string)json_encode(['format' => 1, 'zeit' => time(), 'stand' => self::zustand($cfg)]), 0660); }
        catch (\Throwable $e) { error_log('telefon: Zustand für den Kalender: ' . get_class($e)); }
        self::ansagenNachholen($cfg);
        foreach (self::offen() as $id) try { self::zuordnen($k, $id); } catch (\Throwable $e) { error_log('telefon: Zuordnung für den Kalender: ' . get_class($e)); }
    }

    private static function ansagenNachholen(array $cfg): void {
        if (!($cfg['kienzlefon']['aktiv'] ?? false) || !Einfach::einstellungen($cfg)['an'] || !Anlage::ttsBereit() || !($fehlt = self::fehlende())) return;
        $merk = Anlage::$data . '/kienzlefon/akut-anstoss.json';
        $alt = json_decode((string)@file_get_contents($merk), true);
        $stand = hash('sha256', implode('|', $fehlt));
        if (is_array($alt) && ($alt['stand'] ?? '') === $stand && time() - (int)($alt['zeit'] ?? 0) < self::NOCHMAL) return;
        try { Anlage::auftrag('erzeugen'); } catch (\InvalidArgumentException) { return; }       // es läuft schon einer: nächste Minute
        Anlage::atomar($merk, (string)json_encode(['zeit' => time(), 'stand' => $stand]), 0600);
    }

    // ---- Am Anliegen ------------------------------------------------------------------------------------------------
    /** Marke des Anrufs aus call.json (lib/kzf_akut.py), geprüft; null = kein Akutwunsch über das Menü. $r = call.json bzw. Inhalt des Anliegens. */
    public static function marke(mixed $r): ?array {
        $a = is_array($r) ? $r['_kienzlefon']['akut'] ?? null : null;
        if (!is_array($a) || !in_array($a['stand'] ?? '', ['wunsch', 'abgebrochen', 'gebucht', 'weg', 'unklar'], true)) return null;
        return ['stand' => $a['stand'], 'beginn' => is_int($a['beginn'] ?? null) ? $a['beginn'] : 0, 'gesagt' => ($a['gesagt'] ?? false) === true, 'sms' => ($a['sms'] ?? false) === true];
    }

    /** Hat dieser Anruf (vielleicht) einen Termin gebucht? Dann verschwindet er nie von selbst, auch nicht mit leerer Aufnahme. */
    public static function fest(?array $a): bool { return in_array($a['stand'] ?? '', ['gebucht', 'unklar'], true); }

    /** Muss sich gleich jemand kümmern? Unklar, ob der Termin steht, oder er steht und der Anrufer hat die Zeit weder gehört noch per SMS bekommen. */
    public static function dringend(?array $a): bool { return ($a['stand'] ?? '') === 'unklar' || (($a['stand'] ?? '') === 'gebucht' && !$a['gesagt'] && !$a['sms']); }

    /** Der am Telefon selbst gebuchte Termin, solange er gilt, sonst null. */
    public static function termin(array $stand): ?array { $t = Kalendertermin::gilt($stand); return ($t['menue'] ?? false) === true ? $t : null; }

    /** Weiß der Kalender schon, wessen Termin es ist? */
    public static function zugeordnet(array $stand): bool { return ($stand['zuordnung']['da'] ?? false) === true; }

    /** Steht ein am Telefon gebuchter Termin, der im Kalender noch keinen Namen hat? */
    public static function ohneNamen(array $v): bool {
        return !self::zugeordnet($v['stand']) && !isset($v['fehler']) && (self::termin($v['stand']) !== null || (($v['stand']['termin'] ?? null) === null && self::fest(self::marke($v['daten'] ?? null))));
    }

    // ---- Zuordnung an den Kalender ----------------------------------------------------------------------------------
    private static function offenDatei(): string { return Anlage::$data . '/akut-zuordnungen.json'; }

    /** Kennungen, deren Zuordnung sich nicht ablegen ließ. @return list<string> */
    private static function offen(): array { $d = json_decode((string)@file_get_contents(self::offenDatei()), true); return is_array($d) ? array_values(array_filter($d, 'is_string')) : []; }

    private static function offenSetzen(string $id, bool $offen): void {
        $l = self::offen();
        if (in_array($id, $l, true) === $offen) return;
        $l = $offen ? [...$l, $id] : array_values(array_diff($l, [$id]));
        Anlage::atomar(self::offenDatei(), (string)json_encode($l), 0600);
    }

    /** Liegt die Zuordnung noch immer beim Telefon? */
    public static function wartet(string $id): bool {
        $f = self::ordner() . '/patient/' . $id . '.json';
        clearstatcache(true, $f);
        return in_array($id, self::offen(), true) || (@is_file($f) && time() - (int)@filemtime($f) > self::LIEGT);
    }

    /**
     * Gewählten Patienten oder den von Hand eingetragenen Namen zum Termin an den Kalender geben; niemand mehr gewählt ⇒ dort wieder „ohne Namen“. Nach jeder Wahl
     * am Anliegen; ohne Termin aus dem Telefonmenü geschieht nichts. Lässt sich nichts ablegen, holt melden() es nach.
     */
    public static function zuordnen(\PraxisherzModul $k, string $id): void {
        $v = Vorgaenge::eins($k, $id);
        if ($v === null || isset($v['fehler'])) { self::offenSetzen($id, false); return; }
        $s = $v['stand'];
        if (self::termin($s) === null && !(($s['termin'] ?? null) === null && self::fest(self::marke($v['daten'])))) { self::offenSetzen($id, false); return; }
        $p = self::patient($k, $v);
        if ($p === null && $s['zuordnung'] === null) return;
        $fassung = max((int)(microtime(true) * 1000), (int)($s['zuordnung']['fassung'] ?? 0) + 1);
        $ok = self::ablegen($id, ['format' => 1, 'vorgang' => $id, 'fassung' => $fassung, 'patient' => $p, 'wer' => $k->name() ?: $k->benutzer()]);
        Vorgaenge::zuordnungSetzen($id, ['fassung' => $fassung, 'da' => $p !== null]);
        self::offenSetzen($id, !$ok);
    }

    /** @return ?array{nummer:string, vorname:string, nachname:string, geburtsdatum:string} */
    private static function patient(\PraxisherzModul $k, array $v): ?array {
        if ($v['stand']['patient'] !== null) {
            $p = Vorgaenge::gewaehlt($k, $v);
            return $p === null || trim((string)$p['nachname']) === '' ? null : ['nummer' => ltrim((string)$p['nummer'], '0'), 'vorname' => trim((string)$p['vorname']), 'nachname' => trim((string)$p['nachname']), 'geburtsdatum' => (string)$p['geburt']];
        }
        $woerter = preg_split('/\s+/u', trim(Vorgaenge::hand($k, $v['stand'])['name']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$woerter) return null;
        $nach = (string)array_pop($woerter);
        return ['nummer' => '', 'vorname' => implode(' ', $woerter), 'nachname' => $nach, 'geburtsdatum' => ''];
    }

    private static function ablegen(string $id, array $klar): bool {
        $o = self::ordner() . '/patient';
        $pk = self::roh((string)(self::lesen('schluessel.json')['pk'] ?? ''));
        if ($pk === null || !@is_dir($o) || is_link($o)) return false;
        try { Anlage::atomar($o . '/' . $id . '.json', (string)json_encode(self::versiegeln((string)json_encode($klar, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $pk, 'patient', $id)), 0660); }
        catch (\Throwable $e) { error_log('telefon: Zuordnung für den Kalender: ' . get_class($e)); return false; }
        return true;
    }

    private static function roh(string $b64): ?string {
        try { $r = sodium_base642bin($b64, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING); } catch (\SodiumException) { return null; }
        return strlen($r) === 32 ? $r : null;
    }

    /** Hülle wie versiegeln() in lib/kzf_akut.py; $esk und $nonce nur für die gemeinsame Prüfdatei (tests/menue-beispiel.json). */
    public static function versiegeln(string $klartext, string $pk, string $art, string $name, ?string $esk = null, ?string $nonce = null): array {
        $esk ??= random_bytes(SODIUM_CRYPTO_SCALARMULT_SCALARBYTES);
        $nonce ??= random_bytes(SODIUM_CRYPTO_AEAD_CHACHA20POLY1305_IETF_NPUBBYTES);
        $epk = sodium_crypto_scalarmult_base($esk);
        $schluessel = hash_hkdf('sha256', sodium_crypto_scalarmult($esk, $pk), 32, self::INFO, $epk . $pk);
        $ct = sodium_crypto_aead_chacha20poly1305_ietf_encrypt($klartext, self::INFO . '|' . $art . '|' . $name, $nonce, $schluessel);
        $b = static fn(string $s): string => sodium_bin2base64($s, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        return ['format' => 1, 'epk' => $b($epk), 'nonce' => $b($nonce), 'ct' => $b($ct)];
    }
}
