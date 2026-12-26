<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Arbeitsplätze mit Praxisherz-Agent (ein Programm am PC: Starter für T2med und Dienst mit Systemrechten).
 *
 * Der Agent meldet sich bei der Einrichtung mit dem Starter-Schlüssel an und bekommt eine eigene Kennung mit Zugang (nur der
 * SHA-256 liegt hier). Er gilt erst, wenn ein Admin den PC freigegeben hat (Einrichtung → Arbeitsplätze). Danach fragt er etwa alle zwei Sekunden nach Aufträgen (/agent/abholen) und bekommt dabei den Sollzustand
 * (Programmversion, Startkontexte, Drucker, Zertifizierungsstelle). Aufträge gibt es nur in festen Arten (zurzeit „gdt“: Akte in
 * T2med öffnen); der Agent führt nichts anderes aus.
 *
 * Zuordnung Browser → PC: gewählter Arbeitsplatz (Cookie) oder sonst der einzige Agent, der gerade von derselben Adresse fragt.
 */
final class Arbeitsplaetze {
    public const COOKIE = 'ph_platz';
    public const ONLINE = 120;          // Sekunden: so lange gilt ein Agent nach der letzten Abfrage als verbunden
    public const GDT_FRIST = 60;        // ein Aufruf „Akte öffnen“ verfällt, wenn der Agent ihn nicht in dieser Zeit abholt
    /** Lebenszeichen stehen im Arbeitsspeicher (frisch()); in die Datenbank kommen sie nur noch so oft (Sekunden) – für „zuletzt gesehen“ nach einem Neustart. */
    public const MERKEN = 3600;
    private const NAME = '/^[\p{L}\p{N} ._()-]{1,40}$/u';

    public function __construct(private Database $db) {}

    private static function hash(string $token): string { return hash('sha256', $token); }

    /** Zeile mit „zuletzt“ auf das letzte Lebenszeichen bringen. Jeder, der „zuletzt“ liest, geht hierüber. */
    public static function frisch(Database $db, ?array $p): ?array {
        if ($p !== null) $p['zuletzt'] = $db->fluechtig->gesehen('platz-' . $p['id'], (int)$p['zuletzt']);
        return $p;
    }

    /** Gewählter Arbeitsplatz aus dem Cookie des Browsers (auch unter dem früheren Namen). */
    public static function cookieWert(?Request $r): string { return (string)($r?->cookie(self::COOKIE) ?? ''); }

    // ---- Neue PCs: anmelden, warten, freigeben ------------------------------------------------------------------------------

    /** Höchstens so viele PCs warten zugleich, insgesamt und je Adresse (der Starter-Schlüssel steht in jedem Paket). */
    public const WARTEND_MAX = 20;
    public const WARTEND_JE_ADRESSE = 5;
    /** Meldet sich ein wartender PC so lange nicht mehr, verfällt seine Anmeldung. */
    public const WARTEND_TAGE = 7;
    /** „Mehrere PCs einrichten“: so lange nimmt der Server neue PCs ohne Rückfrage an. */
    public const ANNAHME = 3600;
    private const ANNAHME_KEY = 'arbeitsplatz.annahme';
    /** Ab dieser Fassung nennt der Agent bei Aufrufen aus T2med seinen PC (Kopf X-Praxisherz-Platz). */
    public const STARTER_AGENT = '2.32.0';
    private const UEBERGANG_TAGE = 30;

    /**
     * Neuer Agent (Starter-Schlüssel schon geprüft). Er bekommt seinen Zugang gleich, der gilt aber erst nach der Freigabe durch einen Admin („wartet“);
     * bis dahin steht der PC nur in arbeitsplaetze_wartend. Ohne Rückfrage geht es nur im Zeitfenster „Mehrere PCs einrichten“ und nur für wirklich
     * neue PCs: Einen vorhandenen Eintrag übernimmt nie jemand allein mit dem Schlüssel. Wer seinen bisherigen Zugang noch hat, meldet sich gar
     * nicht erst neu an (Anmelden in core/client/starter/agent.go).
     * @return array{id:string, token:string, name:string, wartet:bool}
     */
    public function anmelden(string $rechner, string $system, string $ip): array {
        $rechner = mb_substr(trim((string)preg_replace('/[^\p{L}\p{N}._-]/u', '', $rechner)), 0, 40) ?: 'PC';
        $system = in_array($system, ['windows', 'macos', 'linux'], true) ? $system : 'windows';
        $token = bin2hex(random_bytes(32));
        return $this->db->transaction(function () use ($rechner, $system, $ip, $token): array {
            $id = bin2hex(random_bytes(8));
            $neu = ['id' => $id, 'token' => $token, 'name' => $rechner];
            if ($this->annahmeBis() > 0 && !$this->bisheriger($rechner, $ip)) {
                $this->anlegen($id, $rechner, $system, self::hash($token), $ip, time());
                return $neu + ['wartet' => false];
            }
            // Derselbe PC noch einmal: Nur der jüngste Zugang zählt, mit neuer Kennung – ein Klick auf die alte Zeile gibt ihn nicht frei.
            $this->db->query('DELETE FROM arbeitsplaetze_wartend WHERE rechner=? AND ip=?', [$rechner, $ip]);
            $adressen = array_column($this->wartend(), 'ip');               // Verfallene sind damit weg
            if (count($adressen) >= self::WARTEND_MAX || count(array_keys($adressen, $ip, true)) >= self::WARTEND_JE_ADRESSE) {
                throw new Problem('Es warten schon zu viele neue PCs auf die Freigabe. Bitte zuerst in Praxisherz unter Einrichtung → Arbeitsplätze freigeben oder ablehnen.', 409);
            }
            $this->db->query('INSERT INTO arbeitsplaetze_wartend(id,rechner,system,token_hash,ip,zuletzt,erstellt) VALUES(?,?,?,?,?,?,?)', [$id, $rechner, $system, self::hash($token), $ip, time(), time()]);
            return $neu + ['wartet' => true];
        });
    }

    private function anlegen(string $id, string $rechner, string $system, string $hash, string $ip, int $zuletzt): void {
        if ((int)$this->db->one('SELECT COUNT(*) n FROM arbeitsplaetze')['n'] >= 200) throw new Problem('Zu viele Arbeitsplätze (höchstens 200). Bitte alte unter Arbeitsplätze entfernen.', 409);
        $this->db->query('INSERT INTO arbeitsplaetze(id,name,rechner,system,token_hash,ip,zuletzt,erstellt) VALUES(?,?,?,?,?,?,?,?)', [$id, $rechner, $rechner, $system, $hash, $ip, $zuletzt, time()]);
    }

    /** Freigegebener PC mit demselben Rechnernamen und derselben Adresse. */
    private function bisheriger(string $rechner, string $ip): ?array {
        return self::frisch($this->db, $this->db->one('SELECT id, name, zuletzt FROM arbeitsplaetze WHERE rechner=? AND ip=?', [$rechner, $ip]));
    }

    /** Der bisherige Eintrag, den dieser wartende PC bei der Freigabe weiterführt; null, wenn es keinen gibt oder dessen Agent danach noch gearbeitet hat (dann sind es zwei PCs). */
    private function fuehrtWeiter(array $w): ?array {
        $alt = $this->bisheriger((string)$w['rechner'], (string)$w['ip']);
        return $alt && (int)$alt['zuletzt'] <= (int)$w['erstellt'] ? $alt : null;
    }

    /** Alle wartenden PCs, der älteste zuerst; „ersetzt“ = Name des Eintrags, den er bei der Freigabe weiterführt. @return list<array> */
    public function wartend(): array {
        $out = [];
        foreach ($this->db->query('SELECT id, rechner, system, ip, version, zuletzt, erstellt FROM arbeitsplaetze_wartend ORDER BY erstellt, rowid')->fetchAll() as $w) {
            $w = (array)self::frisch($this->db, $w);
            if ((int)$w['zuletzt'] < time() - self::WARTEND_TAGE * 86400) $this->ablehnen((string)$w['id']);
            else $out[] = $w + ['ersetzt' => (string)($this->fuehrtWeiter($w)['name'] ?? '')];
        }
        return $out;
    }

    /** Wartender PC zum Zugang; merkt sich sein Lebenszeichen (Datenbank höchstens stündlich). */
    public function wartet(string $header, string $version = ''): ?array {
        if (!preg_match('/^Bearer ([0-9a-f]{64})$/D', $header, $m)) return null;
        $w = $this->db->one('SELECT id, rechner, version, zuletzt FROM arbeitsplaetze_wartend WHERE token_hash=?', [self::hash($m[1])]);
        if (!$w) return null;
        $version = mb_substr((string)preg_replace('/[^0-9A-Za-z.+-]/', '', $version), 0, 30);
        $jetzt = time();
        if (($version !== '' && $w['version'] !== $version) || abs($jetzt - (int)$w['zuletzt']) >= self::MERKEN) {
            $this->db->query('UPDATE arbeitsplaetze_wartend SET zuletzt=?, version=CASE WHEN ?=\'\' THEN version ELSE ? END WHERE id=?', [$jetzt, $version, $version, $w['id']]);
        } else $this->db->fluechtig->sehen('platz-' . $w['id'], (int)$w['zuletzt'], $jetzt);
        return $w;
    }

    /** Wartenden PC freigeben: Sein Zugang gilt ab sofort. Liefert den Namen; null, wenn er nicht (mehr) wartet und auch nicht schon freigegeben ist. */
    public function freigeben(string $id): ?string {
        return $this->db->transaction(function () use ($id): ?string {
            $w = $this->db->one('SELECT * FROM arbeitsplaetze_wartend WHERE id=?', [$id]);
            if (!$w) return $this->holen($id)['name'] ?? null;             // doppelt geklickt oder zwei Admins
            $w = (array)self::frisch($this->db, $w);
            if ($alt = $this->fuehrtWeiter($w)) {
                // Neu eingerichtet: Name, Bereich, Telefon und Drucker bleiben; der Agent erfährt seine alte Kennung mit der nächsten Antwort und trägt sein neues Zertifikat ein.
                $this->db->query('UPDATE arbeitsplaetze SET token_hash=?, system=?, zuletzt=? WHERE id=?', [$w['token_hash'], $w['system'], $w['zuletzt'], $alt['id']]);
                $this->db->query('DELETE FROM arbeitsplatz_zertifikate WHERE platz=?', [$alt['id']]);
            } else $this->anlegen((string)$w['id'], (string)$w['rechner'], (string)$w['system'], (string)$w['token_hash'], (string)$w['ip'], (int)$w['zuletzt']);
            $this->db->query('DELETE FROM arbeitsplaetze_wartend WHERE id=?', [$id]);
            return (string)($alt['name'] ?? $w['rechner']);
        });
    }

    /** Wartenden PC ablehnen: Sein Zugang ist damit ungültig. Liefert den Namen oder null, wenn er nicht mehr wartet. */
    public function ablehnen(string $id): ?string {
        $w = $this->db->one('SELECT rechner FROM arbeitsplaetze_wartend WHERE id=?', [$id]);
        if ($w) $this->db->query('DELETE FROM arbeitsplaetze_wartend WHERE id=?', [$id]);
        return $w ? (string)$w['rechner'] : null;
    }

    /** Ende des Zeitfensters „Mehrere PCs einrichten“ (0 = aus). Eine verstellte Uhr verlängert es nicht. */
    public function annahmeBis(?int $jetzt = null): int {
        $jetzt ??= time();
        $bis = (int)$this->db->setting(self::ANNAHME_KEY);
        return $bis > $jetzt && $bis <= $jetzt + self::ANNAHME ? $bis : 0;
    }

    public function annahme(bool $an): void { $this->db->store(self::ANNAHME_KEY, $an ? (string)(time() + self::ANNAHME) : '0'); }

    /**
     * Darf dieser Rechner mit dem gemeinsamen Starter-Schlüssel ein Modul aufrufen? Ja, wenn von seiner Adresse ein freigegebener PC arbeitet oder er dessen
     * Kennung nennt (Kopf X-Praxisherz-Platz; nötig, wenn Agent und Aufruf verschiedene Adressen nehmen, z. B. IPv4 und IPv6). Wartende und fremde Rechner nicht.
     * Eine Kennung, die es nicht (mehr) gibt, zählt wie keine: Direkt nach dem Neueinrichten nennt der PC kurz noch seine frühere.
     * Ausnahme: Solange noch ein freigegebener PC mit einem älteren Agent da ist, der seine Kennung nicht nennt, bleiben unbekannte Adressen ohne Kennung erlaubt.
     * Dafür zählen weder PCs, die sich UEBERGANG_TAGE nicht gemeldet haben, noch die T2med-Server, die sich absichtlich nicht selbst aktualisieren ($fest: Kennung → ja) –
     * sonst endete die Ausnahme nie.
     */
    public function starterDarf(string $ip, string $kennung, ?\Closure $fest = null): bool {
        if ($kennung !== '' && $this->holen($kennung) !== null) return true;
        $aelter = false;
        foreach ($this->db->query('SELECT id, ip, version, zuletzt FROM arbeitsplaetze')->fetchAll() as $p) {
            if (self::gleicheAdresse((string)$p['ip'], $ip)) return true;
            $aelter = $aelter || ((int)$p['zuletzt'] > time() - self::UEBERGANG_TAGE * 86400 && $p['version'] !== ''
                && version_compare((string)$p['version'], self::STARTER_AGENT, '<') && !($fest !== null && $fest((string)$p['id'])));
        }
        if ($kennung !== '') return false;
        foreach ($this->db->query('SELECT ip FROM arbeitsplaetze_wartend')->fetchAll() as $w) if (self::gleicheAdresse((string)$w['ip'], $ip)) return false;
        return $aelter;
    }

    /** Agent zu „Authorization: Bearer <Zugang>“; null, wenn unbekannt. */
    public function pruefen(string $header): ?array {
        if (!preg_match('/^Bearer ([0-9a-f]{64})$/D', $header, $m)) return null;
        return self::frisch($this->db, $this->db->one('SELECT * FROM arbeitsplaetze WHERE token_hash=?', [self::hash($m[1])]));
    }

    /**
     * Fingerabdruck (SHA-256 über DER, hex) des Zertifikats, das nginx am Zertifikats-Port weitergibt ($ssl_client_escaped_cert:
     * URL-kodiertes PEM). '' ohne oder bei unlesbarem Zertifikat. Gültigkeit und Aussteller zählen nicht: Es gilt nur der eingetragene
     * Abdruck; dass der Agent den Schlüssel dazu besitzt, hat der TLS-Handshake gezeigt.
     */
    public static function zertAbdruck(string $roh): string {
        if ($roh === '' || strlen($roh) > 16384) return '';
        if (!preg_match('/-----BEGIN CERTIFICATE-----([A-Za-z0-9+\/=\s]+)-----END CERTIFICATE-----/', rawurldecode($roh), $m)) return '';
        $der = base64_decode((string)preg_replace('/\s+/', '', $m[1]), true);
        return $der === false || $der === '' ? '' : hash('sha256', $der);
    }

    /** Eingetragener Abdruck des Arbeitsplatzes oder null. */
    public function zertifikat(string $platz): ?string {
        $z = $this->db->one('SELECT sha256 FROM arbeitsplatz_zertifikate WHERE platz=?', [$platz]);
        return $z ? (string)$z['sha256'] : null;
    }

    /** Zertifikat eintragen (nur, wenn noch keines eingetragen ist). true, wenn danach genau dieses gilt. */
    public function zertifikatEintragen(string $platz, string $abdruck): bool {
        if (!preg_match('/^[0-9a-f]{64}$/D', $abdruck)) return false;
        $this->db->query('INSERT OR IGNORE INTO arbeitsplatz_zertifikate(platz, sha256, seit) VALUES(?,?,?)', [$platz, $abdruck, time()]);
        return hash_equals((string)$this->zertifikat($platz), $abdruck);
    }

    /**
     * Abfrage eines Agents: Lebenszeichen merken (alle 20 Sekunden im Arbeitsspeicher; in der Datenbank sofort bei neuer Adresse, Version
     * oder Rückmeldung, sonst höchstens stündlich), offene Aufträge liefern und als abgeholt markieren. Verfallene Aufrufe werden verworfen.
     */
    public function abholen(array $platz, string $ip, string $version, string $zustand): array {
        $version = mb_substr((string)preg_replace('/[^0-9A-Za-z.+-]/', '', $version), 0, 30);
        $zustand = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', $zustand)), 0, 300);
        $jetzt = time();
        $stand = (int)($this->db->one('SELECT zuletzt FROM arbeitsplaetze WHERE id=?', [$platz['id']])['zuletzt'] ?? 0);
        $neu = $platz['ip'] !== $ip || $platz['version'] !== $version || ($zustand !== '' && $platz['zustand'] !== $zustand) || $jetzt - $stand >= self::MERKEN || $jetzt < $stand;
        if (!$neu && $jetzt - (int)$platz['zuletzt'] >= 20) $neu = !$this->db->fluechtig->sehen('platz-' . $platz['id'], $stand, $jetzt);
        if ($neu) {
            $this->db->query('UPDATE arbeitsplaetze SET zuletzt=?, ip=?, version=?, zustand=CASE WHEN ?=\'\' THEN zustand ELSE ? END WHERE id=?',
                [$jetzt, $ip, $version, $zustand, $zustand, $platz['id']]);
        }
        // Fast immer liegt nichts an: Dann keine Schreibsperre (alle zwei Sekunden je PC).
        if (!$this->db->one('SELECT 1 AS da FROM arbeitsplatz_auftraege WHERE (platz=? AND abgeholt=0) OR erstellt<?', [$platz['id'], $jetzt - 86400])) return [];
        return $this->db->transaction(function () use ($platz, $jetzt): array {
            $this->db->query("UPDATE arbeitsplatz_auftraege SET abgeholt=?, erledigt=?, ergebnis='verfallen', daten='' WHERE platz=? AND abgeholt=0 AND typ='gdt' AND erstellt<?",
                [$jetzt, $jetzt, $platz['id'], $jetzt - self::GDT_FRIST]);
            $offen = $this->db->query("SELECT id, typ, daten FROM arbeitsplatz_auftraege WHERE platz=? AND abgeholt=0 AND (typ<>'gdt2' OR ergebnis<>'wartet' OR erledigt<?) ORDER BY erstellt LIMIT 10",
                [$platz['id'], $jetzt - 30])->fetchAll();
            foreach ($offen as $a) $this->db->query('UPDATE arbeitsplatz_auftraege SET abgeholt=? WHERE id=?', [$jetzt, $a['id']]);
            // Einen Tag lang nicht losgeworden: Wer eine Quittung wollte, erfährt es
            foreach ($this->db->query("SELECT id FROM arbeitsplatz_auftraege WHERE typ='gdt2' AND ergebnis='wartet' AND erstellt<?", [$jetzt - 86400])->fetchAll() as $a) {
                $this->quittieren((string)$a['id'], 'fehler', 'T2med hat das vorige Ergebnis einen Tag lang nicht übernommen.');
            }
            $this->db->query('DELETE FROM arbeitsplatz_auftraege WHERE erstellt<?', [$jetzt - 86400]);
            return array_map(fn($a) => ['id' => $a['id'], 'typ' => $a['typ'], 'daten' => json_decode($a['daten'], true)], $offen);
        });
    }

    /**
     * Rückmeldung des Agents. Liefert true, wenn ein GDT-Ergebnis (gdt2) endgültig gescheitert ist (für das Protokoll).
     * Nach „ok“ oder einem endgültigen Fehler ist der Inhalt (Text, PDF) weg; die Zeile mit dem Ausgang bleibt den Tag über für die Anzeige und damit
     * die Kennung nicht zweimal vergeben wird. Eine zweite Rückmeldung zum selben Auftrag ändert nichts mehr.
     */
    public function ergebnis(array $platz, string $auftrag, bool $ok, string $text): bool {
        $text = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', $text)), 0, 200);
        // GDT-Ergebnis, dessen voriges T2med noch nicht übernommen hat: in 30 Sekunden erneut geben (höchstens einen Tag lang;
        // erledigt = Zeitpunkt des letzten Versuchs, solange ergebnis „wartet“ ist).
        if (!$ok && str_starts_with($text, 'belegt')) {
            $n = $this->db->query("UPDATE arbeitsplatz_auftraege SET abgeholt=0, erledigt=?, ergebnis='wartet' WHERE id=? AND platz=? AND typ='gdt2' AND daten<>'' AND erstellt>=?",
                [time(), $auftrag, $platz['id'], time() - 86400])->rowCount();
            if ($n > 0) {
                $this->quittieren($auftrag, 'wartet', '');
                return false;
            }
        }
        $n = $this->db->query('UPDATE arbeitsplatz_auftraege SET erledigt=?, ergebnis=?, daten=\'\' WHERE id=? AND platz=? AND daten<>\'\'', [time(), ($ok ? 'ok' : 'fehler') . ($text !== '' ? ': ' . $text : ''), $auftrag, $platz['id']])->rowCount();
        if ($n > 0) $this->quittieren($auftrag, $ok ? 'ok' : 'fehler', $ok ? '' : $text);
        return !$ok && $n > 0 && $this->db->one("SELECT 1 FROM arbeitsplatz_auftraege WHERE id=? AND typ='gdt2'", [$auftrag]) !== null;
    }

    /** Auftrag für einen PC anlegen. Liefert die Kennung. */
    public function auftrag(string $platz, string $typ, array $daten): string {
        if (!in_array($typ, ['gdt', 'gdt2'], true)) throw new Problem('Unbekannte Auftragsart.', 400);
        $id = bin2hex(random_bytes(8));
        $this->db->query('INSERT INTO arbeitsplatz_auftraege(id,platz,typ,daten,erstellt) VALUES(?,?,?,?,?)', [$id, $platz, $typ, json_encode($daten, JSON_UNESCAPED_UNICODE), time()]);
        return $id;
    }

    /** Stand eines Auftrags: offen, abgeholt, ok…, fehler…, verfallen. */
    public function stand(string $id, string $platz): string {
        $a = $this->db->one('SELECT abgeholt, erledigt, ergebnis FROM arbeitsplatz_auftraege WHERE id=? AND platz=?', [$id, $platz]);
        if (!$a) return 'unbekannt';
        if ($a['ergebnis'] === 'wartet') return 'wartet';
        if ((int)$a['erledigt'] > 0) return (string)$a['ergebnis'];
        return (int)$a['abgeholt'] > 0 ? 'abgeholt' : 'offen';
    }

    /** @return list<array> alle Arbeitsplätze, Name sortiert, mit „online“. */
    public function liste(): array {
        $out = $this->db->query('SELECT a.id, a.name, a.rechner, a.system, a.version, a.ip, a.zuletzt, a.zustand, a.erstellt, z.seit AS zert_seit FROM arbeitsplaetze a '
            . 'LEFT JOIN arbeitsplatz_zertifikate z ON z.platz=a.id ORDER BY a.name COLLATE NOCASE')->fetchAll();
        foreach ($out as &$p) {
            $p = self::frisch($this->db, $p);
            $p['online'] = time() - (int)$p['zuletzt'] <= self::ONLINE;
            $p['zertifikat'] = $p['zert_seit'] !== null;
            unset($p['zert_seit']);
        }
        return $out;
    }

    public function holen(string $id): ?array {
        if (!preg_match('/^[0-9a-f]{16}$/D', $id)) return null;
        return self::frisch($this->db, $this->db->one('SELECT id, name, rechner, system, version, ip, zuletzt, zustand FROM arbeitsplaetze WHERE id=?', [$id]));
    }

    // ---- Arbeitsplatz des Browsers vom Agent (Starterprogramm) -----------------------------------------------------------

    /** So lange gilt ein Code für „/arbeitsplatz/koppeln“ (Sekunden; das Starterprogramm öffnet den Browser sofort danach). */
    public const KOPPEL_FRIST = 120;
    private const KOPPEL_KEY = 'arbeitsplatz.kopplung';

    /** Adressen vergleichen (IPv4 auch in der Schreibweise ::ffff:a.b.c.d). */
    public static function gleicheAdresse(string $a, string $b): bool {
        $n = static function (string $x): string {
            $x = strtolower(trim($x));
            if (str_starts_with($x, '::ffff:') && filter_var(substr($x, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return substr($x, 7);
            $bin = @inet_pton($x);
            return $bin === false ? $x : (string)inet_ntop($bin);
        };
        return $a !== '' && $b !== '' && $n($a) === $n($b);
    }

    /** @return array<string,array{0:string,1:int}> Prüfwert des Codes → [Arbeitsplatz, gültig bis] (nur noch gültige) */
    private function koppelListe(int $jetzt): array {
        $l = json_decode((string)$this->db->setting(self::KOPPEL_KEY), true);
        $out = [];
        foreach (is_array($l) ? $l : [] as $h => $e) {
            if (is_string($h) && is_array($e) && is_string($e[0] ?? null) && is_int($e[1] ?? null) && $e[1] >= $jetzt) $out[$h] = [$e[0], $e[1]];
        }
        return $out;
    }

    /**
     * Einmaliger Code, mit dem ein Browser an diesem PC seinen Arbeitsplatz erfährt. Nur für einen verbundenen Agent und nur, wenn die
     * Anfrage (Starterprogramm mit dem Starter-Schlüssel) von derselben Adresse kommt wie der Agent – sonst null.
     */
    public function koppelCode(string $platzId, string $ip, ?int $jetzt = null): ?string {
        $jetzt ??= time();
        $p = $this->holen($platzId);
        if (!$p || $jetzt - (int)$p['zuletzt'] > self::ONLINE || !self::gleicheAdresse((string)$p['ip'], $ip)) return null;
        $code = bin2hex(random_bytes(16));
        $this->db->transaction(function () use ($p, $code, $jetzt): void {
            $l = $this->koppelListe($jetzt);
            $l[self::hash($code)] = [(string)$p['id'], $jetzt + self::KOPPEL_FRIST];
            $this->db->store(self::KOPPEL_KEY, (string)json_encode(array_slice($l, -100, null, true)));
        });
        return $code;
    }

    /**
     * Code einlösen (einmal). Liefert den Arbeitsplatz, wenn der Code gilt und der Browser von derselben Adresse kommt wie der Agent
     * (so kann niemand einem anderen Browser per Link einen fremden PC unterschieben); sonst null.
     */
    public function koppeln(string $code, string $ip, ?int $jetzt = null): ?array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $code)) return null;
        $jetzt ??= time();
        $platz = $this->db->transaction(function () use ($code, $jetzt): ?string {
            $l = $this->koppelListe($jetzt);
            $e = $l[self::hash($code)] ?? null;
            if ($e === null) return null;
            unset($l[self::hash($code)]);
            $this->db->store(self::KOPPEL_KEY, (string)json_encode($l));
            return $e[0];
        });
        $p = $platz === null ? null : $this->holen($platz);
        return $p && self::gleicheAdresse((string)$p['ip'], $ip) ? $p : null;
    }

    /** Sitzt der Browser wirklich an diesem PC? Der Agent ist verbunden und meldet sich von derselben Adresse (das Cookie allein kann jeder auf jeden PC stellen). */
    public static function erkannt(array $p, string $ip): bool { return time() - (int)$p['zuletzt'] <= self::ONLINE && $ip !== '' && self::gleicheAdresse((string)$p['ip'], $ip); }

    /** Kennungen der Rechner, deren Agent gerade von dieser Adresse aus verbunden ist. @return list<string> */
    public function vonAdresse(string $ip): array {
        $aus = [];
        foreach ($this->db->query('SELECT id, ip, zuletzt FROM arbeitsplaetze')->fetchAll() as $p) if (self::erkannt((array)self::frisch($this->db, $p), $ip)) $aus[] = (string)$p['id'];
        return $aus;
    }

    public function umbenennen(string $id, string $name): void {
        $name = trim($name);
        if (!preg_match(self::NAME, $name)) throw new Problem('Name: 1 bis 40 Zeichen (Buchstaben, Ziffern, Leerzeichen, . _ ( ) -).', 400);
        $this->db->query('UPDATE arbeitsplaetze SET name=? WHERE id=?', [$name, $id]);
    }

    public function entfernen(string $id): void { $this->db->query('DELETE FROM arbeitsplaetze WHERE id=?', [$id]); }

    /**
     * PC des Browsers: der gewählte Arbeitsplatz (Cookie), sonst der einzige verbundene Agent mit derselben Adresse. null, wenn das
     * nicht eindeutig ist (dann wählt der Benutzer einmal „Mein Arbeitsplatz“).
     */
    public function fuerBrowser(string $ip, string $cookie): ?array {
        if ($cookie !== '' && ($p = $this->holen($cookie))) return $p;
        if ($ip === '') return null;
        $treffer = array_values(array_filter($this->db->query('SELECT id, zuletzt FROM arbeitsplaetze WHERE ip=?', [$ip])->fetchAll(),
            fn(array $p): bool => self::frisch($this->db, $p)['zuletzt'] >= time() - self::ONLINE));
        return count($treffer) === 1 ? $this->holen($treffer[0]['id']) : null;
    }

    /**
     * GDT-Satz 6301 („Stammdaten übermitteln“, wie kienzlefon-t2med src/Gdt.php): öffnet in T2med den Patienten mit dieser Nummer.
     * Zeile = drei Ziffern Länge (Wert + 9) + vier Ziffern Feldkennung + Wert + CRLF; nur ASCII, Zeichensatz 2.
     */
    public static function gdt(string $patientennummer, string $empfaenger = 'T2MED_PX', string $absender = 'AUFRUF'): string {
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $patientennummer)) throw new Problem('Patientennummer ungültig.', 400);
        foreach ([$empfaenger, $absender] as $id) if (!preg_match('/^[A-Z0-9_]{1,8}$/D', $id)) throw new Problem('GDT-Kennung ungültig.', 400);
        $zeile = static fn(string $feld, string $wert): string => sprintf('%03d', strlen($wert) + 9) . $feld . $wert . "\r\n";
        $rest = $zeile('8315', $empfaenger) . $zeile('8316', $absender) . $zeile('9206', '2') . $zeile('9218', '02.10') . $zeile('3000', $patientennummer);
        $kopf = $zeile('8000', '6301');
        $gesamt = strlen($kopf) + strlen($zeile('8100', '00000')) + strlen($rest);      // Länge des ganzen Satzes einschließlich Zeile 8100
        return $kopf . $zeile('8100', sprintf('%05d', $gesamt)) . $rest;
    }

    // ---- Ergebnisse auf dem GDT-Weg (PraxisherzRueckweg der Modulhilfe) ------------------------------------------

    /** So lange darf ein GDT-Ergebnis warten (auf seinen Arbeitsplatz bzw. bis T2med das vorige übernommen hat). */
    public const GDT_ERGEBNIS_FRIST = 7 * 86400;
    /** Größe einer Ergebnisdatei im Ordner (PDF bis 8 MB in Base64). */
    public const GDT_ERGEBNIS_MAX = 12 * 1024 * 1024;
    /** Agent, der Ergebnisse auf dem GDT-Weg schreiben kann. */
    public const GDT_AGENT = '2.10.1';

    /**
     * Liegende Ergebnisse für diesen Arbeitsplatz (ohne Angabe nur, wenn er der einzige ist) als Aufträge „gdt2“ übernehmen und gleich als abgeholt liefern.
     * $bauen(array $ergebnis, string $modul, string $system): Auftragsdaten (T2medZugang::ergebnisAuftrag) oder null = nicht erlaubt.
     * Die Datei wird vor dem Eintragen gelöscht (wer sie löschen konnte, hat sie); höchstens drei je Abfrage.
     * @return list<array{id:string,typ:string,daten:array,modul:string}>
     */
    public function gdtErgebnisse(array $platz, callable $bauen, ?int $jetzt = null, ?callable $melden = null): array {
        $jetzt ??= time();
        $out = [];
        // Was nicht beim Agent ankommt, meldet $melden(Modul, Dateiname, Grund) – nie still verwerfen (Basis beta.339).
        $melden ??= static function (string $m, string $d, string $g): void {};
        // Erst Agents ab 2.10.1 kennen den Auftrag „gdt2“ (ältere würden ihn verwerfen): bis dahin bleiben die Ergebnisse liegen.
        if (version_compare((string)($platz['version'] ?? ''), self::GDT_AGENT, '<')) return [];
        foreach (@glob(self::anrufOrdner() . '/*/gdt-*.json') ?: [] as $datei) {
            if (count($out) >= 3) break;
            $modul = basename(dirname($datei));
            if (!preg_match('/^[a-z][a-z0-9-]{1,28}$/D', $modul) || !preg_match('/\/gdt-[0-9a-f]{16}\.json$/D', $datei) || is_link($datei) || is_link(dirname($datei)) || !is_file($datei)) continue;
            $mtime = (int)@filemtime($datei);
            $name = basename($datei);
            if ($mtime < $jetzt - self::GDT_ERGEBNIS_FRIST) { @unlink($datei); $melden($modul, $name, 'verfallen (nach 7 Tagen nicht abgeholt)'); continue; }
            if ((int)@filesize($datei) > self::GDT_ERGEBNIS_MAX) { @unlink($datei); $melden($modul, $name, 'zu groß'); continue; }
            $j = json_decode((string)@file_get_contents($datei), true);
            if (!is_array($j) || ($j['format'] ?? null) !== 1 || ($j['art'] ?? '') !== 'gdt') { @unlink($datei); $melden($modul, $name, 'unlesbar'); continue; }
            $ziel = (string)($j['platz'] ?? '');
            // Ohne Arbeitsplatz nur, wenn es keinen zweiten gibt: Sonst bekäme irgendein Rechner den Befund, und am richtigen fehlte er.
            if ($ziel === '' && $this->db->one('SELECT 1 AS da FROM arbeitsplaetze WHERE id<>? LIMIT 1', [$platz['id']])) { $melden($modul, $name, 'wartet: Der PC dieses Vorgangs ist nicht bekannt'); continue; }
            if ($ziel !== '' && $ziel !== $platz['id']) continue;
            $grund = '';
            try {
                $daten = $bauen($j, $modul, (string)($platz['system'] ?? 'windows'));
                if ($daten === null) $grund = 'Modul ist nicht auf dem Zugang GDT';
            } catch (Problem $e) {
                $daten = null;
                $grund = $e->getMessage();
            }
            $kennung = substr($name, 4, 16);
            $quittung = ($j['quittung'] ?? false) === true;
            // Quittung vor dem Löschen: Sonst sähe das Modul dazwischen keine Spur mehr und hielte eine lange wartende Datei für verloren
            if ($quittung) self::quittungSchreiben($modul, $kennung, 'unterwegs', '');
            // Übernehmen = Datei löschen; geht das nicht, bleibt sie liegen (sonst bekäme der Agent sie bei jedem Abruf erneut).
            if (!@unlink($datei)) { $melden($modul, $name, 'Datei lässt sich nicht übernehmen (keine Schreibrechte am Ordner – install.sh ausführen)'); continue; }
            if ($daten === null) {
                if ($quittung) self::quittungSchreiben($modul, $kennung, 'fehler', $grund);
                $melden($modul, $name, 'verworfen: ' . $grund);
                continue;
            }
            // Der Auftrag trägt die Kennung der Datei: daran findet die Rückmeldung des Agents die Quittung
            $id = $this->db->one('SELECT 1 FROM arbeitsplatz_auftraege WHERE id=?', [$kennung]) ? bin2hex(random_bytes(8)) : $kennung;
            $this->db->query('INSERT INTO arbeitsplatz_auftraege(id,platz,typ,daten,erstellt,abgeholt) VALUES(?,?,?,?,?,?)',
                [$id, $platz['id'], 'gdt2', json_encode($daten, JSON_UNESCAPED_SLASHES), $jetzt, $jetzt]);
            $out[] = ['id' => $id, 'typ' => 'gdt2', 'daten' => $daten, 'modul' => $modul];
        }
        return $out;
    }

    /**
     * Quittung für das Modul: quittung-<Kennung>.json {format 1, stand unterwegs|wartet|ok|fehler, text, zeit} neben den Ergebnissen, nur wenn die
     * GDT-Datei `quittung: true` trug. „ok“ gibt es erst, wenn der Agent die Datei am PC geschrieben hat. Nie Patientendaten; gelesen und gelöscht
     * wird sie vom Modul (PraxisherzGdt::quittung). 0644: Der Ordner selbst lässt nur das Modul und die Basis hinein.
     */
    private static function quittungSchreiben(string $modul, string $kennung, string $stand, string $text): void {
        $ordner = self::anrufOrdner() . '/' . $modul;
        if (is_link($ordner) || !is_dir($ordner) || !preg_match('/^[0-9a-f]{16}$/D', $kennung)) return;
        Bereiche::hinlegen($ordner . '/quittung-' . $kennung . '.json',
            (string)json_encode(['format' => 1, 'stand' => $stand, 'text' => $text, 'zeit' => time()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Stand eines Auftrags weitergeben, wenn ein Modul auf die Quittung wartet (die Datei liegt seit der Übernahme dort). */
    private function quittieren(string $auftrag, string $stand, string $text): void {
        if (!preg_match('/^[0-9a-f]{16}$/D', $auftrag)) return;
        foreach (@glob(self::anrufOrdner() . '/*/quittung-' . $auftrag . '.json') ?: [] as $datei) {
            $modul = basename(dirname($datei));
            if (preg_match('/^[a-z][a-z0-9-]{1,28}$/D', $modul)) self::quittungSchreiben($modul, $auftrag, $stand, $text);
        }
    }

    // ---- Anruf am Telefon des Arbeitsplatzes (Verbindung „arbeitsplatz“) ------------------------------------------------------

    /** Ältere Agents zeigen höchstens drei Patienten (und bei mehr gar nichts). */
    public const ANRUF_MAX = 3;
    /** So viele stehen höchstens in der Liste mit Suchfeld (gleich AnrufMax im Agent und ANRUF_MAX im Modul Telefon), ab dieser Agent-Version. */
    public const ANRUF_LISTE = 50;
    public const ANRUF_AGENT = '2.22.0';
    /** Größte Datei eines Anrufs (gleich Anrufer::ANRUF_BYTES im Modul Telefon). */
    private const ANRUF_BYTES = 32768;
    /** So lange gilt „Akte öffnen“ aus dem Fenster des Agenten (Sekunden) – danach säße vielleicht schon jemand anderes davor. */
    public const AKTE_FRIST = 60;

    /**
     * „Akte öffnen“ aus dem Fenster „Praxisherz“ des Agenten: Das Modul Telefon legt akte-<16 Hex>.json {format 1, art akte, platz, nummer, zeit} ab
     * (nur für einen Anrufer seiner Tagesliste); hier wird daraus der GDT-Aufruf für genau diesen PC. Jede Datei gilt einmal. @return list<array{id:string,typ:string,daten:array}>
     */
    public function akten(string $platz, string $modul, ?int $jetzt = null): array {
        $jetzt ??= time();
        $out = [];
        foreach (@glob(self::anrufOrdner() . '/' . $modul . '/akte-*.json') ?: [] as $datei) {
            if (!preg_match('/\/akte-[0-9a-f]{16}\.json$/D', $datei) || is_link($datei) || is_link(dirname($datei)) || !is_file($datei)) continue;
            $d = (int)@filesize($datei) <= 1024 ? json_decode((string)@file_get_contents($datei), true) : null;
            $zeit = is_array($d) ? ($d['zeit'] ?? null) : null;
            $gut = is_array($d) && ($d['format'] ?? null) === 1 && ($d['art'] ?? '') === 'akte' && is_int($zeit) && $zeit <= $jetzt + 5 && $zeit > $jetzt - self::AKTE_FRIST
                && preg_match('/^[1-9][0-9]{0,11}$/D', (string)($d['nummer'] ?? '')) === 1;
            if ($gut && ($d['platz'] ?? '') !== $platz) continue;
            if (!@unlink($datei) || !$gut || count($out) >= 3) continue;
            $daten = ['datei' => 'AUFRUFi.gdt', 'inhalt' => self::gdt((string)$d['nummer'])];
            $id = bin2hex(random_bytes(8));
            $this->db->query('INSERT INTO arbeitsplatz_auftraege(id,platz,typ,daten,erstellt,abgeholt) VALUES(?,?,?,?,?,?)', [$id, $platz, 'gdt', json_encode($daten, JSON_UNESCAPED_SLASHES), $jetzt, $jetzt]);
            $out[] = ['id' => $id, 'typ' => 'gdt', 'daten' => $daten];
        }
        return $out;
    }

    /** „Ist da“ im Kalender: offen-<16 Hex>.json {format 1, art offen, platz, nummer, zeit}. Die jüngste für diesen PC gilt; jede Datei ist mit dem Lesen weg, alte auch. Patientennummer oder null */
    public function istDa(string $platz, string $modul, ?int $jetzt = null): ?string {
        $jetzt ??= time(); $aus = null; $neu = 0;
        foreach (@glob(self::anrufOrdner() . '/' . $modul . '/offen-*.json') ?: [] as $datei) {
            if (!preg_match('/\/offen-[0-9a-f]{16}\.json$/D', $datei) || is_link($datei) || is_link(dirname($datei)) || !is_file($datei)) continue;
            $d = (int)@filesize($datei) <= 1024 ? json_decode((string)@file_get_contents($datei), true) : null;
            $gut = is_array($d) && ($d['format'] ?? null) === 1 && ($d['art'] ?? '') === 'offen' && is_int($d['zeit'] ?? null) && $d['zeit'] <= $jetzt + 5 && $d['zeit'] > $jetzt - OffeneZiffern::FRIST
                && is_string($d['nummer'] ?? null) && preg_match('/^[1-9][0-9]{0,11}$/D', $d['nummer']) === 1;
            if ($gut && ($d['platz'] ?? '') !== $platz) continue;
            if (@unlink($datei) && $gut && $d['zeit'] >= $neu) { $aus = $d['nummer']; $neu = $d['zeit']; }
        }
        return $aus;
    }

    /** Ordner der Verbindung „arbeitsplatz“: je Modul ein Unterordner, darin <Arbeitsplatz>.json (Tests setzen einen eigenen). */
    public static ?string $anrufOrdner = null;

    private static function anrufOrdner(): string {
        return self::$anrufOrdner ?? ((string)getenv('PRAXISHERZ_ARBEITSPLATZ_SPOOL') ?: '/var/spool/praxisherz/arbeitsplatz');
    }

    /**
     * Klingelt gerade das Telefon dieses Arbeitsplatzes mit einem bekannten Anrufer? Liefert für den Agent Kennung, Titel und je Patient
     * Anzeigetext und GDT-Satz (leer ohne Patientennummer; nur, wenn das Modul „In Praxisherz öffnen“ kennt: praxisherz = true), sonst null. Bei mehr als drei
     * Patienten geht kein GDT-Satz mit (server = true, je Patient t2med): Der Klick holt ihn über das Modul. An einem Tischtelefon dazu telefon {lage, annehmen}. Liest nur, prüft jedes Feld; was nicht passt, gilt als nicht vorhanden.
     * zeile = kurzer Satz im Fenster: „Wartet in der Warteschlange“ (noch ohne eigenes Telefon) oder „Wartet: Muster, Eva“ neben dem eigenen Anruf.
     * auskunft = Name der Auskunftsperson, der die Nummer gehört („Anna Beispiel ruft an für“; '' = mehrere), umfang „termine“ steht dann beim Patienten.
     */
    public function anruf(string $platz, ?int $jetzt = null, string $version = ''): ?array {
        $neu = version_compare($version !== '' ? $version : '0', self::ANRUF_AGENT, '>=');
        if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $platz)) return null;
        $jetzt ??= time();
        $beste = null;
        foreach (@glob(self::anrufOrdner() . '/*/' . $platz . '.json') ?: [] as $datei) {
            if (is_link($datei) || is_link(dirname($datei)) || !is_file($datei) || (int)@filesize($datei) > self::ANRUF_BYTES) continue;
            $d = json_decode((string)@file_get_contents($datei), true);
            if (!is_array($d) || ($d['format'] ?? null) !== 1 || ($d['art'] ?? '') !== 'anruf' || !preg_match('/^[0-9a-f]{16}$/D', (string)($d['kennung'] ?? ''))) continue;
            $zeit = $d['zeit'] ?? null; $bis = $d['bis'] ?? null;
            if (!is_int($zeit) || !is_int($bis) || $zeit > $jetzt + 60 || $bis <= $jetzt || $bis > $zeit + 3600) continue;
            $nummer = (string)($d['nummer'] ?? '');
            $p = $d['patienten'] ?? null;
            $t = $d['telefon'] ?? null;
            $telefon = $neu && is_array($t) && in_array($t['lage'] ?? null, ['klingelt', 'gespraech'], true) ? ['lage' => $t['lage'], 'annehmen' => ($t['annehmen'] ?? false) === true] : null;
            if (!is_array($p) || !array_is_list($p) || count($p) > ($neu ? self::ANRUF_LISTE : self::ANRUF_MAX)) continue;
            // Ohne bekannten Patienten nur, wenn es am Tischtelefon etwas zu klicken gibt (dann auch bei unterdrückter Nummer)
            // oder wenn der Anrufer in der Warteschlange wartet (zeile; ältere Agents zeigen ein Fenster ganz ohne Patienten dann nicht an).
            $z = $d['zeile'] ?? '';
            $zeile = is_string($z) && mb_check_encoding($z, 'UTF-8') && mb_strlen($z) <= 120 && !preg_match('/[\x00-\x1f\x7f]/', $z) ? trim($z) : '';
            if (!preg_match('/^\+?[0-9]{3,20}$/D', $nummer) && !($nummer === '' && !$p && ($telefon || $zeile !== ''))) continue;
            if (!$p && !$telefon && $zeile === '') continue;
            $server = count($p) > self::ANRUF_MAX;
            $ausk = $p && is_string($d['auskunft'] ?? null) && mb_check_encoding($d['auskunft'], 'UTF-8') && mb_strlen($d['auskunft']) <= 60 && !preg_match('/[\x00-\x1f\x7f]/', $d['auskunft']) ? trim($d['auskunft']) : null;
            $liste = [];
            $oeffnen = ($d['oeffnen'] ?? false) === true;
            foreach ($p as $x) {
                $nr = is_array($x) ? (string)($x['nummer'] ?? '') : '';
                $name = is_array($x) ? (string)($x['name'] ?? '') : '';
                $geb = is_array($x) ? (string)($x['geburtsdatum'] ?? '') : '';
                if ((!preg_match('/^[1-9][0-9]{0,11}$/D', $nr) && !($oeffnen && $nr === '')) || $name === '' || mb_strlen($name) > 60 || preg_match('/[\x00-\x1f\x7f]/', $name) || !mb_check_encoding($name, 'UTF-8')
                    || ($geb !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb))) { $liste = null; break; }
                $liste[] = ['text' => $name . ($geb !== '' ? ' · geb. ' . substr($geb, 8, 2) . '.' . substr($geb, 5, 2) . '.' . substr($geb, 0, 4) : '') . ($ausk !== null && ($x['umfang'] ?? '') === 'termine' ? ' · nur Termine und Rezepte' : ''), 'gdt' => $nr !== '' && !$server ? self::gdt($nr) : ''] + ($server ? ['t2med' => $nr !== ''] : []);
            }
            if ($liste === null || ($beste !== null && $beste[0] >= $zeit)) continue;
            $beste = [$zeit, ['kennung' => (string)$d['kennung'], 'titel' => $ausk !== null ? ($ausk !== '' ? $ausk . ' ruft an für' : $nummer . ' ruft an für') : ($nummer !== '' ? 'Anruf von ' . $nummer : 'Anruf – Nummer unterdrückt'), 'patienten' => $liste]
                + ($oeffnen ? ['praxisherz' => true] : []) + ($server ? ['server' => true] : []) + ($telefon ? ['telefon' => $telefon] : []) + ($zeile !== '' ? ['zeile' => $zeile] : [])];
        }
        return $beste[1] ?? null;
    }
}
