<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Tablets der Praxis (z. B. im Wartezimmer): Die Praxis schickt einen Fragebogen direkt aufs Tablet, ohne QR-Code. Das Tablet zeigt
 * die Seite <briefkasten>/t/<kennung> und fragt dort alle paar Sekunden nach einem Auftrag.
 * Koppeln: Der QR-Code trägt hinter „#e.“ einen Code (32 Byte) und den Abdruck des Schlüssels der Bewertung. Er gilt CODE_MINUTEN und nur einmal: Das Tablet denkt sich
 * ein eigenes Geheimnis aus und schickt es, mit dem Code verschlüsselt, über den Briefkasten hierher (Spalte „geheim“ wechselt vom Code zum Geheimnis des Tablets).
 * Kann der Briefkasten das noch nicht oder läuft ein Tablet schon mit einem Code früherer Art, ist der Code selbst das Geheimnis. Aus dem Geheimnis
 * entstehen (HKDF-SHA-256) der Zugang für die Abfragen – der Briefkasten bekommt nur dessen SHA-256 – und der Schlüssel der Aufträge.
 * Ein Auftrag (Kennung und Abdruck der Einladung, Initialen, Titel, PBKDF2-Prüfwert des Geburtsdatums) ist mit AES-256-GCM für
 * genau dieses Tablet verschlüsselt: Der Briefkasten sieht weder Initialen noch Geburtsdatum, und der Schlüsselabdruck der Einladung
 * kommt wie beim QR-Code an ihm vorbei.
 */
final class Tablets {
    public const MAX = 10;
    public const AUFTRAG_MINUTEN = 60;
    public const CODE_MINUTEN = 60;
    public const RUNDEN = 60000;
    /** Feste Längen (Bytes) eines Auftrags: ein Fragebogen immer die erste, „Daten prüfen“ je nach Text. */
    private const STUFEN = [8192, 44900];
    private const ID = '/^[A-Za-z0-9_-]{22}$/D';

    private static function b64url(string $roh): string { return rtrim(strtr(base64_encode($roh), '+/', '-_'), '='); }

    /** @return list<array{id:string,name:string,geheim:string,erstellt:int,gesehen:int,auftrag:string}> */
    public static function liste(): array {
        return Speicher::pdo()->query('SELECT * FROM tablets ORDER BY name COLLATE NOCASE, erstellt')->fetchAll();
    }

    public static function eins(string $id): ?array {
        if (!preg_match(self::ID, $id)) return null;
        $s = Speicher::pdo()->prepare('SELECT * FROM tablets WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    private static function name(string $name): string {
        $name = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name));
        if ($name === '' || mb_strlen($name) > 40) throw new \InvalidArgumentException('Bitte einen Namen für das Tablet angeben (höchstens 40 Zeichen), z. B. „Wartezimmer“.');
        return $name;
    }

    public static function anlegen(\PraxisherzModul $k, string $name): string {
        $name = self::name($name);
        if (count(self::liste()) >= self::MAX) throw new \InvalidArgumentException('Mehr als ' . self::MAX . ' Tablets sind nicht vorgesehen.');
        $id = self::b64url(random_bytes(16));
        Speicher::pdo()->prepare('INSERT INTO tablets (id, name, geheim, erstellt, koppel_bis) VALUES (?, ?, ?, ?, ?)')->execute([$id, $name, $k->verschluesseln(random_bytes(32), 'tablet'), time(), time() + self::CODE_MINUTEN * 60]);
        return $id;
    }

    public static function umbenennen(string $id, string $name): void {
        Speicher::pdo()->prepare('UPDATE tablets SET name = ? WHERE id = ?')->execute([self::name($name), $id]);
    }

    /** Nimmt der Briefkasten Codes an, die nur einmal gelten? Steht in jeder Antwort des Abgleichs. */
    public static function einmal(): bool { return Speicher::wert('bk_koppeln') === '1'; }

    /** Läuft das Tablet noch mit einem Code früherer Art (der Code ist selbst das Geheimnis und gilt weiter)? */
    public static function frueher(array $t): bool { return (int)$t['gekoppelt'] === 0 && (int)$t['gesehen'] > 0; }

    /** Wartet das Tablet noch darauf, dass jemand den Code scannt? Ein Auftrag käme dann nirgends an. */
    public static function wartet(array $t): bool { return self::einmal() && (int)$t['gekoppelt'] === 0 && !self::frueher($t); }

    /** Neuer Code: Das bisher gekoppelte Gerät kommt nicht mehr hinein, der QR-Code muss neu gescannt werden. */
    public static function neuKoppeln(\PraxisherzModul $k, string $id): void {
        if (!self::eins($id)) throw new \InvalidArgumentException('Dieses Tablet gibt es nicht mehr.');
        Speicher::pdo()->prepare('UPDATE tablets SET geheim = ?, gesehen = 0, geraete = 1, auftrag = \'\', gekoppelt = 0, koppel_bis = ? WHERE id = ?')->execute([$k->verschluesseln(random_bytes(32), 'tablet'), time() + self::CODE_MINUTEN * 60, $id]);
        // Noch nicht abgeholte Aufträge sind für das alte Gerät verschlüsselt
        foreach (Speicher::pdo()->query('SELECT nr, daten FROM tablet_post WHERE art = \'auftrag\'')->fetchAll() as $p) {
            if ((json_decode($p['daten'], true)['tablet'] ?? '') === $id) Speicher::pdo()->prepare('DELETE FROM tablet_post WHERE nr = ?')->execute([$p['nr']]);
        }
        Speicher::pdo()->prepare('UPDATE einladungen SET tablet = \'\' WHERE tablet = ?')->execute([$id]);
    }

    public static function loeschen(string $id): void {
        Speicher::pdo()->prepare('DELETE FROM tablets WHERE id = ?')->execute([$id]);
        Speicher::pdo()->prepare('UPDATE einladungen SET tablet = \'\' WHERE tablet = ?')->execute([$id]);
    }

    private static function geheim(\PraxisherzModul $k, array $t): string {
        $g = $k->entschluesseln((string)$t['geheim'], 'tablet');
        if (strlen($g) !== 32) throw new \RuntimeException('Das Geheimnis des Tablets ist nicht lesbar. Bitte neu koppeln.');
        return $g;
    }

    /** Zugang des Tablets für die Abfragen am Briefkasten (43 Zeichen); dort liegt nur SHA-256 davon. */
    public static function zugang(string $geheim): string { return self::b64url(hash_hkdf('sha256', $geheim, 32, 'praxisherz-tablet-zugang')); }

    /** Adresse für den Koppel-QR-Code. „e.“ = gilt nur einmal; ohne ist der Code selbst das Geheimnis (Briefkasten kann es noch nicht). */
    public static function koppelLink(\PraxisherzModul $k, array $t): string {
        return Postfach::adresse() . '/t/' . $t['id'] . '#' . (self::einmal() ? 'e.' : '') . self::b64url(self::geheim($k, $t)) . '.' . Einladungen::abdruck(Bewertung::schluessel($k));
    }

    /** Liste für den Abgleich (ohne Geheimnisse). */
    public static function fuerBriefkasten(\PraxisherzModul $k, string $praxis): array {
        $o = [];
        try { $bw = Einladungen::abdruck(Bewertung::schluessel($k)); } catch (\Throwable) { $bw = ''; }
        foreach (self::liste() as $t) {
            try {
                $g = self::geheim($k, $t);
                $o[] = ['id' => $t['id'], 'name' => $t['name'], 'praxis' => $praxis, 'pruef' => hash('sha256', self::zugang($g))]
                    + (self::wartet($t) ? ['koppeln' => ['bis' => max(1, (int)$t['koppel_bis'])]] : [])
                    + ($bw !== '' ? ['bw' => self::bewertungPaket($g, (string)$t['id'], $bw)] : []);
            } catch (\Throwable) {
                continue;      // Geheimnis nicht lesbar: Tablet bleibt bis zum neuen Koppeln draußen
            }
        }
        return $o;
    }

    /**
     * Aktueller Abdruck des Bewertungsschlüssels, nur für dieses Tablet lesbar (AES-256-GCM, eigener Schlüssel aus dem Geheimnis).
     * Wechselt der Schlüssel der Bewertung (z. B. Umstellung auf die nachquantensichere Verschlüsselung), lernt das Tablet den neuen
     * Abdruck so, ohne neu gekoppelt zu werden. Die Nonce hängt nur vom Abdruck ab: gleicher Inhalt = gleiches Paket, der Briefkasten
     * schreibt dann nichts neu. Der Briefkasten kann den Abdruck weder lesen noch fälschen.
     * @return array{iv:string, ct:string}
     */
    public static function bewertungPaket(string $geheim, string $tabletId, string $abdruck): array {
        $schluessel = hash_hkdf('sha256', $geheim, 32, 'praxisherz-tablet-bewertung');
        $iv = substr(hash_hmac('sha256', 'iv|' . $abdruck, $schluessel, true), 0, 12);
        $ct = openssl_encrypt($abdruck, 'aes-256-gcm', $schluessel, OPENSSL_RAW_DATA, $iv, $marke, 'praxisherz-tablet-bewertung-v1|' . $tabletId);
        if ($ct === false) throw new \RuntimeException('Der Abdruck ließ sich nicht verschlüsseln.');
        return ['iv' => base64_encode($iv), 'ct' => base64_encode($ct . $marke)];
    }

    /** „Max Mustermann“ und „Mustermann, Max“ → „M. M.“ */
    public static function initialen(string $name): string {
        if (str_contains($name, ',')) { [$nach, $vor] = array_map('trim', explode(',', $name, 2)); $name = $vor . ' ' . $nach; }
        $w = array_values(array_filter(preg_split('/[\s]+/u', trim($name)) ?: [], static fn($x) => preg_match('/^\p{L}/u', $x) === 1 && !preg_match('/^(dr|prof|med|von|van|de|der|zu)\.?$/iu', $x)));
        if (!$w) return '';
        $erste = mb_strtoupper(mb_substr($w[0], 0, 1));
        return count($w) > 1 ? $erste . '. ' . mb_strtoupper(mb_substr($w[count($w) - 1], 0, 1)) . '.' : $erste . '.';
    }

    /** Auftrag für ein Tablet verschlüsseln. @return array{iv:string, ct:string} */
    public static function auftrag(string $geheim, string $tabletId, array $e, string $anhang): array {
        $salz = random_bytes(16);
        // „Daten prüfen“: Die Angaben stehen noch einmal mit einem Schlüssel aus dem Geburtsdatum verschlüsselt darin (Daten::paket).
        $daten = isset($e['daten_tablet']) ? ['art' => 'daten', 'daten' => Daten::paket($e['daten_tablet'], $tabletId, (string)$e['id'], (string)$e['geburtsdatum'])] : [];
        // Ohne Titel: Vor dem Geburtsdatum steht am Tablet nicht, worum es geht. „abdruck“ = was im Link hinter „#“ steht (Einladungen::anhang).
        $klar = ['v' => 1, 'abdruck' => $anhang, 'initialen' => self::initialen((string)$e['name']),
            'salz' => base64_encode($salz), 'runden' => self::RUNDEN, 'pruef' => base64_encode(hash_pbkdf2('sha256', (string)$e['geburtsdatum'], $salz, self::RUNDEN, 32, true))] + $daten;
        // Auf eine feste Länge, sobald der Briefkasten so große Aufträge nimmt (dort höchstens 60 000 Zeichen Geheimtext)
        $klar = Umschlag::auffuellen($klar, Umschlag::kann() ? self::STUFEN : []);
        $iv = random_bytes(12);
        $ct = openssl_encrypt($klar, 'aes-256-gcm', hash_hkdf('sha256', $geheim, 32, 'praxisherz-tablet-auftrag'), OPENSSL_RAW_DATA, $iv, $marke, 'praxisherz-tablet-v1|' . $tabletId . '|' . $e['id']);
        if ($ct === false) throw new \RuntimeException('Der Auftrag ließ sich nicht verschlüsseln.');
        return ['iv' => base64_encode($iv), 'ct' => base64_encode($ct . $marke)];
    }

    /** Fragebogen ans Tablet schicken: Der Auftrag geht mit dem nächsten Abgleich (gleich danach) in den Briefkasten. */
    public static function schicken(\PraxisherzModul $k, string $tabletId, array $e, ?int $jetzt = null): array {
        $jetzt ??= time();
        if ((string)$e['geburtsdatum'] === '') throw new \InvalidArgumentException(Einladungen::gebFehlte($e) ? 'Am Tablet tippt der Patient sein Geburtsdatum ein. Bitte erst das Geburtsdatum nachtragen.'
            : 'Ohne Geburtsdatum (z. B. Anmeldung zur Lehrpraxis) geht der Fragebogen nicht ans Tablet – bitte per E-Mail schicken.');
        $t = self::eins($tabletId);
        if (!$t) throw new \InvalidArgumentException('Dieses Tablet gibt es nicht mehr.');
        if (self::wartet($t)) throw new \InvalidArgumentException('Das Tablet „' . $t['name'] . '“ ist noch nicht gekoppelt (Fragebogen → Einstellungen → Tablets).');
        if (!in_array($e['status'], ['neu', 'offen'], true)) throw new \InvalidArgumentException('Die Einladung ist nicht mehr offen.');
        $pdo = Speicher::pdo();
        // Je Tablet nur ein Auftrag: ein früherer Fragebogen auf diesem Tablet gilt als weggenommen.
        $pdo->prepare('UPDATE einladungen SET tablet = \'\' WHERE tablet = ?')->execute([$tabletId]);
        if ((string)$e['tablet'] !== '' && $e['tablet'] !== $tabletId) self::post('weg', ['tablet' => $e['tablet'], 'einladung' => $e['id']]);
        self::post('auftrag', ['tablet' => $tabletId, 'einladung' => $e['id'], 'paket' => self::auftrag(self::geheim($k, $t), $tabletId, $e, Einladungen::anhang($k, $e)),
            'bis' => min((int)$e['ablauf'], $jetzt + self::AUFTRAG_MINUTEN * 60)]);
        $pdo->prepare('UPDATE einladungen SET tablet = ?, geaendert = ? WHERE id = ?')->execute([$tabletId, $jetzt, $e['id']]);
        Einladungen::wegMerken((string)$e['id'], 'tablet');
        return $t;
    }

    public static function wegnehmen(array $e): void {
        if ((string)$e['tablet'] === '') return;
        self::post('weg', ['tablet' => $e['tablet'], 'einladung' => $e['id']]);
        Speicher::pdo()->prepare('UPDATE einladungen SET tablet = \'\' WHERE id = ?')->execute([$e['id']]);
    }

    private static function post(string $art, array $daten): void {
        Speicher::pdo()->prepare('INSERT INTO tablet_post (art, daten) VALUES (?, ?)')->execute([$art, (string)json_encode($daten, JSON_UNESCAPED_SLASHES)]);
    }

    /** Wartende Post für den Abgleich. @return array{auftrag:list<array>, weg:list<array>, bis:int} */
    public static function wartend(int $jetzt): array {
        $o = ['auftrag' => [], 'weg' => [], 'bis' => 0];
        foreach (Speicher::pdo()->query('SELECT nr, art, daten FROM tablet_post ORDER BY nr LIMIT 100') as $p) {
            $o['bis'] = (int)$p['nr'];
            $d = json_decode($p['daten'], true);
            if (!is_array($d) || !isset($o[$p['art']])) continue;
            if ($p['art'] === 'auftrag' && (int)($d['bis'] ?? 0) <= $jetzt + 5) continue;       // inzwischen abgelaufen
            $o[$p['art']][] = $d;
        }
        return $o;
    }

    public static function erledigt(int $bis): void {
        Speicher::pdo()->prepare('DELETE FROM tablet_post WHERE nr <= ?')->execute([$bis]);
    }

    /**
     * Ein Tablet hat seinen Code eingelöst: eigenes Geheimnis entschlüsseln, prüfen und ab jetzt verwenden. false = gehört nicht zum aktuellen Code oder ist unlesbar
     * (dann bleibt das Tablet ungekoppelt, ein neuer Code hilft).
     */
    private static function kopplungUebernehmen(\PraxisherzModul $k, string $id, mixed $p): bool {
        $t = self::eins($id);
        if (!$t || !is_array($p) || !is_array($p['paket'] ?? null)) return false;
        try { $code = self::geheim($k, $t); } catch (\RuntimeException) { return false; }
        if ((int)$t['gekoppelt'] > 0 || !hash_equals(hash('sha256', self::zugang($code)), (string)($p['code'] ?? ''))) return false;
        $iv = base64_decode((string)($p['paket']['iv'] ?? ''), true);
        $ct = base64_decode((string)($p['paket']['ct'] ?? ''), true);
        $neu = $iv !== false && strlen($iv) === 12 && $ct !== false && strlen($ct) === 48
            ? openssl_decrypt(substr($ct, 0, 32), 'aes-256-gcm', hash_hkdf('sha256', $code, 32, 'praxisherz-tablet-koppeln'), OPENSSL_RAW_DATA, $iv, substr($ct, 32), 'praxisherz-tablet-koppeln-v1|' . $id) : false;
        if ($neu === false || strlen($neu) !== 32) {
            Speicher::pdo()->prepare('UPDATE tablets SET koppel_bis = 0 WHERE id = ? AND koppel_bis <> 0')->execute([$id]);
            return false;
        }
        // Nur, solange noch derselbe Code gilt (inzwischen „Neuen Code zeigen“ geklickt?)
        $s = Speicher::pdo()->prepare('UPDATE tablets SET geheim = ?, gekoppelt = ?, koppel_bis = 0 WHERE id = ? AND geheim = ? AND gekoppelt = 0');
        $s->execute([$k->verschluesseln($neu, 'tablet'), time(), $id, $t['geheim']]);
        return $s->rowCount() === 1;
    }

    /** Was der Briefkasten über die Tablets meldet: zuletzt gesehen, welcher Fragebogen dort gerade steht.
     *  @param list<array> $gesendet was in diesem Abgleich hinausging (fuerBriefkasten): Wurde inzwischen neu gekoppelt, gilt die Antwort nicht mehr.
     *  @return bool hat ein Tablet seinen Code eingelöst (dann gleich noch eine Runde: Der Briefkasten löscht das Paket, das Tablet bekommt den Abdruck der Bewertung) */
    public static function standMerken(\PraxisherzModul $k, mixed $tablets, array $gesendet): bool {
        if (!is_array($tablets)) return false;
        $gekoppelt = false;
        $pdo = Speicher::pdo();
        $wartet = (int)$pdo->query('SELECT COUNT(*) FROM tablet_post')->fetchColumn() > 0;
        $soll = array_column(self::fuerBriefkasten($k, ''), 'pruef', 'id');
        $war = array_column($gesendet, 'pruef', 'id');
        foreach ($tablets as $t) {
            if (!is_array($t) || !is_string($t['id'] ?? null)) continue;
            if (!isset($soll[$t['id']]) || $soll[$t['id']] !== ($war[$t['id']] ?? null)) continue;
            // Mit einem eingelösten Code, der hier nicht (mehr) passt, gilt das Tablet nicht als gesehen – sonst sähe es aus wie eines mit einem Code früherer Art.
            if (isset($t['kopplung'])) {
                if (!self::kopplungUebernehmen($k, $t['id'], $t['kopplung'])) continue;
                $gekoppelt = true;
            }
            $auftrag = is_string($t['auftrag'] ?? null) && preg_match(self::ID, $t['auftrag']) ? $t['auftrag'] : '';
            $pdo->prepare('UPDATE tablets SET gesehen = MAX(gesehen, CAST(? AS INTEGER)), auftrag = ? WHERE id = ?')->execute([max(0, min(time() + 300, (int)($t['gesehen'] ?? 0))), $auftrag, $t['id']]);
            if (is_int($t['geraete'] ?? null)) $pdo->prepare('UPDATE tablets SET geraete = CAST(? AS INTEGER) WHERE id = ? AND geraete <> CAST(? AS INTEGER)')->execute([$g = max(1, min(99, $t['geraete'])), $t['id'], $g]);
            // Steht der Fragebogen nicht mehr am Tablet (ausgefüllt, abgelaufen, zu oft falsches Geburtsdatum), die Marke an der Einladung lösen.
            if (!$wartet) $pdo->prepare('UPDATE einladungen SET tablet = \'\' WHERE tablet = ? AND id <> ?')->execute([$t['id'], $auftrag]);
        }
        return $gekoppelt;
    }

    /** Nutzt neben dem Tablet der Praxis noch ein anderes Gerät denselben Koppel-Code? */
    public static function mehrere(array $t): bool { return (int)($t['geraete'] ?? 1) > 1; }

    /** Hat das Tablet in den letzten zwei Minuten nachgefragt? */
    public static function verbunden(array $t, ?int $jetzt = null): bool { return (int)$t['gesehen'] > ($jetzt ?? time()) - 120; }
}
