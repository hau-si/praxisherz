<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Stellen und Bewerbungen über die Homepage (Plugin ab 0.11.0). Die Stellen schreibt das Modul Personal in den Austauschordner
 * (stellen.json); dieses Modul gibt sie mit der Übertragung an WordPress (Kurzcode [praxisherz_stellen], mit maschinenlesbaren Angaben für
 * die Jobsuche), ebenso die Lehrplätze mit freien Wochen ([praxisherz_lehrpraxis]). Bewerbungen verschlüsselt der Browser: Die PDFs mit einem zufälligen AES-256-GCM-Schlüssel, Angaben und dieser Schlüssel mit
 * dem öffentlichen Schlüssel dieses Moduls (gleiches Verfahren wie die Online-Anfrage, eigenes Paar „bewerbung“). WordPress speichert nur
 * Geheimtext. Der Praxisserver holt ab, entschlüsselt, prüft und legt sie dem Modul Personal hin (bewerbung/<kennung>.json + PDFs).
 */
final class Bewerbungen {
    public const INFO = 'praxisherz-bewerbung-v1';
    public const INFO2 = 'praxisherz-bewerbung-v2';
    /** Zusatzdaten der verschlüsselten Dateien (+ „|<Nummer>“). */
    public const DATEI_INFO = 'praxisherz-bewerbung-datei-v1';
    public const ROUTE = '/?rest_route=/praxisherz/v1/bewerbungen';
    /** Gleich PRAXISHERZ_BEWERBUNG_* im Plugin. */
    public const MAX_DATEIEN = 3;
    public const MAX_DATEI = 5 * 1024 * 1024;
    public const TEIL = 1024 * 1024;
    public const MAX_STELLEN = 20;
    public const ARTEN = ['mfa', 'wba', 'arzt', 'azubi', 'sonst'];
    public const ARBEITSZEIT = ['FULL_TIME', 'PART_TIME'];
    public const UMFANG = ['voll' => 'Vollzeit', 'teil' => 'Teilzeit', 'voll_teil' => 'Vollzeit oder Teilzeit', 'minijob' => 'Minijob', 'ausbildung' => 'Ausbildung'];
    public const KNOPF = 'Bewerbung schicken';
    public const PLAETZE = ['block', 'famulatur', 'pj'];
    public const MAX_WOCHEN = 60;

    /** Austauschordner mit dem Modul Personal. */
    public static string $austausch = '/var/spool/praxisherz/austausch/homepage_personal';

    public static function da(): bool { return @is_dir(self::$austausch); }

    // ---- Stellen -------------------------------------------------------------------------------------------------------------

    private static function text(mixed $w, int $max, bool $zeilen = false): string {
        if (!is_string($w) || !mb_check_encoding($w, 'UTF-8')) return '';
        $w = (string)preg_replace($zeilen ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', $zeilen ? '' : ' ', str_replace("\r", '', $w));
        return trim(mb_substr($w, 0, $max));
    }

    private static function datum(mixed $w): string {
        return is_string($w) && preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/D', $w, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $w : '';
    }

    /** @return list<string> */
    private static function punkte(mixed $l): array {
        $o = [];
        foreach (array_slice(is_array($l) ? $l : [], 0, 20) as $p) if (($p = self::text($p, 300)) !== '') $o[] = $p;
        return $o;
    }

    /** Inhalt von stellen.json oder []. */
    private static function melden(): array {
        $datei = self::$austausch . '/stellen.json';
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 500000) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? null) === 1 ? $d : [];
    }

    private static function knopf(array $s): string { $k = self::text($s['knopf'] ?? '', 40); return $k !== '' ? $k : self::KNOPF; }

    /** Stellen aus dem Austauschordner, jeder Wert geprüft. @return list<array> */
    public static function stellen(): array {
        $d = self::melden();
        $o = [];
        foreach (array_slice(is_array($d['stellen'] ?? null) ? $d['stellen'] : [], 0, self::MAX_STELLEN) as $s) {
            if (!is_array($s) || !is_int($s['id'] ?? null) || $s['id'] < 1 || !in_array($s['art'] ?? '', self::ARTEN, true)) continue;
            $titel = self::text($s['titel'] ?? '', 100);
            if ($titel === '') continue;
            $zeit = array_values(array_intersect(self::ARBEITSZEIT, is_array($s['arbeitszeit'] ?? null) ? $s['arbeitszeit'] : []));
            $o[] = ['id' => $s['id'], 'titel' => $titel, 'art' => $s['art'], 'umfang' => is_string($s['umfang'] ?? null) ? self::UMFANG[$s['umfang']] ?? '' : '', 'arbeitszeit' => $zeit ?: ['FULL_TIME'],
                'stunden' => self::text($s['stunden'] ?? '', 40), 'beginn' => self::datum($s['beginn'] ?? ''), 'bis' => self::datum($s['bis'] ?? ''), 'seit' => self::datum($s['seit'] ?? ''),
                'text' => self::text($s['text'] ?? '', 3000, true), 'aufgaben' => self::punkte($s['aufgaben'] ?? null), 'profil' => self::punkte($s['profil'] ?? null),
                'bieten' => self::punkte($s['bieten'] ?? null), 'kontakt' => self::text($s['kontakt'] ?? '', 150), 'knopf' => self::knopf($s)];
        }
        return $o;
    }

    /** Eingeschaltete Lehrplätze und freie Wochen (Montage), jeder Wert geprüft. @return array{plaetze:list<array>, wochen:list<string>} */
    public static function lehre(): array {
        $l = self::melden()['lehre'] ?? null;
        $plaetze = [];
        foreach (is_array($l['plaetze'] ?? null) ? array_slice($l['plaetze'], 0, 3) : [] as $p) {
            if (!is_array($p) || !in_array($p['art'] ?? '', self::PLAETZE, true) || isset($plaetze[$p['art']]) || ($titel = self::text($p['titel'] ?? '', 60)) === '') continue;
            $plaetze[$p['art']] = ['art' => $p['art'], 'titel' => $titel, 'text' => self::text($p['text'] ?? '', 3000, true), 'knopf' => self::knopf($p), 'zeitraum' => ($p['zeitraum'] ?? '') === 'wochen' ? 'wochen' : 'text'];
        }
        return ['plaetze' => array_values($plaetze), 'wochen' => $plaetze ? self::montage($l['wochen'] ?? null) : []];
    }

    /** @return list<string> gültige Montage, aufsteigend, jeder einmal */
    private static function montage(mixed $l): array {
        $o = [];
        foreach (is_array($l) ? array_slice($l, 0, self::MAX_WOCHEN) : [] as $w) if (($w = self::datum($w)) !== '' && gmdate('N', (int)strtotime($w . ' 12:00:00 UTC')) === '1') $o[$w] = $w;
        sort($o);
        return $o;
    }

    /** Praxis für die Angaben der Jobsuche (Name und Anschrift aus der Basis; im Hintergrund aus dem letzten Seitenaufruf gemerkt). */
    public static function praxisMerken(array $p): void {
        $w = (string)json_encode(['name' => (string)($p['name'] ?? ''), 'street' => (string)($p['street'] ?? ''), 'city' => (string)($p['city'] ?? '')], JSON_UNESCAPED_UNICODE);
        if (($p['name'] ?? '') !== '' && Speicher::wert('praxis') !== $w) Speicher::setzen('praxis', $w);
    }

    /** @return array{name:string, strasse:string, plz:string, ort:string} */
    public static function praxis(): array {
        $p = json_decode(Speicher::wert('praxis'), true);
        $p = is_array($p) ? $p : [];
        $city = self::text($p['city'] ?? '', 120);
        $plz = preg_match('/^(\d{5})\s+(.+)$/u', $city, $m) ? $m[1] : '';
        return ['name' => self::text($p['name'] ?? '', 150), 'strasse' => self::text($p['street'] ?? '', 150), 'plz' => $plz, 'ort' => $plz !== '' ? $m[2] : $city];
    }

    /** Für die Übertragung an WordPress: Schlüssel, Stellen, Lehrplätze, Praxis; null = weder noch (Kurzcode zeigt dann „keine offenen Stellen“). */
    public static function fuerHomepage(\PraxisherzModul $k): ?array {
        if (!self::da()) return null;
        $stellen = self::stellen();
        $lehre = self::lehre();
        if (!$stellen && !$lehre['plaetze']) return null;
        return ['schluessel' => Anfragen::schluessel($k, 'bewerbung')['oeffentlich'], 'stellen' => $stellen, 'lehre' => $lehre, 'praxis' => self::praxis()];
    }

    /** Prüfwert der Stellen: ändert er sich, überträgt der Dienst neu (Haken „anfragen“, jede Minute). */
    public static function pruefwert(): string { return hash('sha256', (string)json_encode([self::stellen(), self::lehre(), self::praxis()])); }

    /** Neue oder geänderte Stellen übertragen (im Haken). */
    public static function abgleich(\PraxisherzModul $k): string {
        $p = self::pruefwert();
        if ($p === Speicher::wert('stellen.stand')) return 'unverändert';
        if (!Homepage::eingerichtet()) { Speicher::setzen('stellen.stand', $p); return 'Homepage nicht eingerichtet'; }
        $s = Homepage::nachAenderung($k);
        if ($s && $s['ok']) Speicher::setzen('stellen.stand', $p);
        return $s && $s['ok'] ? 'übertragen' : 'Übertragung fehlgeschlagen';
    }

    // ---- Bewerbungen abholen ---------------------------------------------------------------------------------------------------

    /** @return array{zeit:int, ok:bool, meldung:string, neu:int, verworfen:int}|null */
    public static function stand(): ?array {
        $s = json_decode(Speicher::wert('bewerbung_stand'), true);
        return is_array($s) && isset($s['zeit'], $s['ok']) ? $s : null;
    }

    private static function festhalten(bool $ok, string $meldung, int $neu = 0, int $verworfen = 0): array {
        $s = ['zeit' => time(), 'ok' => $ok, 'meldung' => $meldung, 'neu' => $neu, 'verworfen' => $verworfen];
        Speicher::setzen('bewerbung_stand', (string)json_encode($s, JSON_UNESCAPED_UNICODE));
        return $s;
    }

    /**
     * Angaben aus dem Browser prüfen. Internetadressen und Werbung werden nicht hier verworfen: Das Modul Personal legt sie unter „Verdacht“ ab. @return array{meta:array, k:string, dateien:list<array{name:string, iv:string, groesse:int}>}
     * @throws \InvalidArgumentException bei Unsinn (wird verworfen)
     */
    public static function pruefen(array $d): array {
        if (($d['einwilligung'] ?? false) !== true) throw new \InvalidArgumentException('Einwilligung');
        $k = base64_decode((string)($d['k'] ?? ''), true);
        if ($k === false || strlen($k) !== 32) throw new \InvalidArgumentException('Schlüssel');
        $vorname = self::text($d['vorname'] ?? '', 60);
        $nachname = self::text($d['nachname'] ?? '', 60);
        if ($vorname === '' || $nachname === '') throw new \InvalidArgumentException('Name');
        $email = self::text($d['email'] ?? '', 254);
        // Eine ungültige Adresse geht mit: Personal verwendet sie nicht, hält sie aber an der Bewerbung fest (Tippfehler sind sonst nicht zu finden).
        $telefon = self::text($d['telefon'] ?? '', 40);
        $platz = in_array($d['platz'] ?? '', self::PLAETZE, true) ? $d['platz'] : '';
        // Bei Lehrplätzen hält Personal eine unlesbare Nummer in der Notiz fest; eine Bewerbung auf eine Stelle nähme es damit nicht an.
        if ($platz === '' && $telefon !== '' && !preg_match('/^[0-9 +()\/.-]{3,40}$/D', $telefon)) $telefon = '';
        $nachricht = self::text($d['nachricht'] ?? '', 4000, true);
        $dateien = [];
        foreach (array_slice(is_array($d['dateien'] ?? null) ? $d['dateien'] : [], 0, self::MAX_DATEIEN) as $f) {
            $iv = is_array($f) ? base64_decode((string)($f['iv'] ?? ''), true) : false;
            $g = is_array($f) ? (int)($f['groesse'] ?? 0) : 0;
            if ($iv === false || strlen($iv) !== 12 || $g < 5 || $g > self::MAX_DATEI) throw new \InvalidArgumentException('Datei');
            $name = self::text($f['name'] ?? '', 100);
            $dateien[] = ['name' => $name !== '' ? $name : 'Unterlagen', 'iv' => $iv, 'groesse' => $g];
        }
        $stelle = $platz === '' && is_int($d['stelle'] ?? null) && $d['stelle'] > 0 ? $d['stelle'] : 0;
        $ziele = $platz !== 'pj' ? self::text($d['ziele'] ?? '', 1000, true) : '';
        $zahl = static fn(string $f, int $von, int $bis): ?int => is_int($d[$f] ?? null) && $d[$f] >= $von && $d[$f] <= $bis ? $d[$f] : null;
        $mehr = $platz !== ''
            ? ['uni' => self::text($d['uni'] ?? '', 120), 'semester' => self::text($d['semester'] ?? '', 40), 'adresse' => self::text($d['adresse'] ?? '', 200, true),
                'famulatur' => $platz === 'famulatur' ? $zahl('famulatur', 1, 5) ?? 0 : 0, 'ziele' => $ziele, 'wochen' => self::montage($d['wochen'] ?? null), 'zeitraum' => self::text($d['zeitraum'] ?? '', 200)]
            : array_filter(['fach' => self::text($d['fach'] ?? '', 80), 'monate' => $zahl('monate', 0, 240), 'ab' => self::text($d['ab'] ?? '', 60),
                'umfang' => in_array($d['umfang'] ?? '', ['voll', 'teil'], true) ? $d['umfang'] : '', 'ziele' => $ziele], static fn($w) => $w !== '' && $w !== null);
        return ['meta' => ['platz' => $platz, 'stelle' => $stelle, 'vorname' => $vorname, 'nachname' => $nachname, 'email' => $email, 'telefon' => $telefon, 'nachricht' => $nachricht] + $mehr, 'k' => $k, 'dateien' => $dateien];
    }

    /** Eine Datei entschlüsseln und prüfen (PDF, Größe). */
    public static function datei(string $roh, array $f, string $k, int $nr): string {
        if (strlen($roh) < 17) throw new \InvalidArgumentException('Datei');
        $klar = openssl_decrypt(substr($roh, 0, -16), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $f['iv'], substr($roh, -16), self::DATEI_INFO . '|' . $nr);
        if ($klar === false || strlen($klar) !== $f['groesse'] || !str_starts_with($klar, '%PDF-')) throw new \InvalidArgumentException('Datei');
        return $klar;
    }

    /**
     * Bewerbungen bei WordPress abholen (Haken „anfragen“, jede Minute): fertige Bewerbungen holen, Teile der Dateien einzeln laden,
     * entschlüsseln und dem Modul Personal hinlegen; danach quittieren (WordPress löscht). Ohne Modul Personal bleibt alles verschlüsselt liegen.
     */
    public static function abholen(\PraxisherzModul $k): array {
        if (!Homepage::eingerichtet() || Speicher::wert('bewerbung_geheim') === '') return ['zeit' => time(), 'ok' => true, 'meldung' => 'aus', 'neu' => 0, 'verworfen' => 0];
        if (!self::da()) return self::festhalten(false, 'Das Modul Personal fehlt; Bewerbungen bleiben verschlüsselt auf der Homepage.');
        // Den Unterordner legt an, wer zuerst etwas hineinlegt: dieses Modul (die Rechte beider Module erbt er vom Austauschordner)
        $ordner = self::$austausch . '/bewerbung';
        if (!@is_dir($ordner)) { @mkdir($ordner, 0770); @chmod($ordner, 0770); clearstatcache(); }
        if (!@is_dir($ordner) || !@is_writable($ordner)) return self::festhalten(false, 'Der Ordner für die Übergabe an das Modul Personal ist nicht beschreibbar; Bewerbungen bleiben verschlüsselt auf der Homepage.');
        try {
            $geheim = $k->entschluesseln(Speicher::wert('bewerbung_geheim'), 'bewerbung');
        } catch (\Throwable) {
            return self::festhalten(false, 'Der Schlüssel der Bewerbungen ist nicht lesbar.');
        }
        $quittung = json_decode(Speicher::wert('bewerbung_quittung'), true);
        $quittung = is_array($quittung) ? array_values(array_filter($quittung, 'is_string')) : [];
        $neu = $verworfen = 0;
        for ($runde = 0; $runde < 3; $runde++) {
            [$ok, $antwort, $meldung] = Homepage::rest($k, self::ROUTE, ['format' => 1, 'quittung' => $quittung]);
            if (!$ok) return self::festhalten(false, $meldung, $neu, $verworfen);
            $quittung = [];
            Speicher::setzen('bewerbung_quittung', '[]');
            $liste = is_array($antwort['bewerbungen'] ?? null) ? array_slice($antwort['bewerbungen'], 0, 10) : [];
            if (!$liste || $runde === 2) break;
            foreach ($liste as $b) {
                $id = is_array($b) && is_string($b['id'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $b['id']) ? $b['id'] : null;
                if ($id === null) continue;
                try {
                    $p = self::pruefen(Anfragen::entschluesseln(is_array($b['paket'] ?? null) ? $b['paket'] : [], $geheim, self::INFO, self::INFO2));
                    $teile = is_array($b['teile'] ?? null) ? array_values($b['teile']) : [];
                    if (count($teile) !== count($p['dateien'])) throw new \InvalidArgumentException('Datei');
                    $pdfs = [];
                    foreach ($p['dateien'] as $i => $f) {
                        $n = (int)$teile[$i];
                        if ($n < 1 || $n > 7) throw new \InvalidArgumentException('Datei');
                        $roh = '';
                        for ($j = 0; $j < $n; $j++) {
                            [$ok, $a, $meldung] = Homepage::rest($k, self::ROUTE, ['format' => 1, 'holen' => ['id' => $id, 'datei' => $i, 'teil' => $j]]);
                            if (!$ok) return self::festhalten(false, $meldung, $neu, $verworfen);
                            $stueck = base64_decode((string)($a['daten'] ?? ''), true);
                            if ($stueck === false) throw new \InvalidArgumentException('Datei');
                            $roh .= $stueck;
                            if (strlen($roh) > self::MAX_DATEI + 16) throw new \InvalidArgumentException('Datei');
                        }
                        $pdfs[] = ['name' => $p['dateien'][$i]['name'], 'inhalt' => self::datei($roh, $f, $p['k'], $i)];
                    }
                    self::anPersonal($id, $p['meta'], $pdfs);
                    $neu++;
                } catch (\InvalidArgumentException) {
                    $verworfen++;     // unlesbar oder Unsinn: löschen (ohne Inhalt zu merken)
                } catch (\Throwable) {
                    continue;         // Austauschordner gerade nicht beschreibbar: liegen lassen
                }
                $quittung[] = $id;
                Speicher::setzen('bewerbung_quittung', (string)json_encode($quittung));
            }
        }
        Homepage::schluesselPruefen($k, 'bewerbung', $antwort);
        return self::festhalten(true, '', $neu, $verworfen);
    }

    /** In den Austauschordner: erst die PDFs, zuletzt die Angaben (das Modul Personal nimmt nur, wozu es die .json gibt). */
    public static function anPersonal(string $id, array $meta, array $pdfs): void {
        $ordner = self::$austausch . '/bewerbung';
        $schreiben = static function (string $name, string $inhalt) use ($ordner): void {
            $tmp = $ordner . '/.' . bin2hex(random_bytes(6));
            if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); throw new \RuntimeException('Austauschordner'); }
            @chmod($tmp, 0660);
            if (!@rename($tmp, $ordner . '/' . $name)) { @unlink($tmp); throw new \RuntimeException('Austauschordner'); }
        };
        $dateien = [];
        foreach ($pdfs as $i => $f) { $schreiben($id . '-' . $i . '.pdf', $f['inhalt']); $dateien[] = ['name' => $f['name']]; }
        $schreiben($id . '.json', (string)json_encode(['format' => 1, 'kennung' => $id] + $meta + ['dateien' => $dateien], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Was ansteht: nur wenn das Abholen scheitert. */
    public static function hinweise(string $base): array {
        if (!Homepage::eingerichtet() || Speicher::wert('bewerbung_geheim') === '') return [];
        $s = self::stand();
        if ($s && !$s['ok'] && time() - (int)$s['zeit'] < 3600) return [['titel' => 'Bewerbungen: Abholen gestört', 'text' => mb_substr((string)$s['meldung'], 0, 200),
            'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/einrichtung#stellen']];
        return [];
    }
}
