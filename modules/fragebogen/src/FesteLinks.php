<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Feste Links ohne Patientenbezug (Wahl des Nutzers 22.12.2026: Entwurf C): je Bogen eine Adresse <briefkasten>/n/<name>#<Abdruck> für Homepage,
 * Terminbestätigung oder Aushang. Der Patient gibt dort selbst an, wer er ist („Waren Sie schon einmal bei uns?“).
 *
 * Eingegangenes ist eine ausgefüllte Einladung mit dem Vermerk MARKE in „vertretung“: Sie steht nur unter „Ohne Patient“, wird nie von selbst zugeordnet, nie
 * abgelegt, und nichts daraus (Kontakt, Wünsche, Einwilligungen) geht ins Verzeichnis oder an die Kasse. Erst zuordnen() macht daraus einen gewöhnlichen
 * ausgefüllten Bogen. Vorgeschlagen wird ein Patient nur, wenn Name UND Geburtsdatum stimmen.
 *
 * Genauso wartet ein Fragebogen zu einem selbst gebuchten Termin (SELBST): Name, Geburtsdatum und Handynummer hat jemand auf der Homepage oder am Telefon angegeben,
 * und an genau diese Nummer ging der Link. Dass das Geburtsdatum passt, beweist dort nichts.
 */
final class FesteLinks {
    /** Vermerk an Einladungen ohne Patient (Spalte „vertretung“, wie Daten::MARKE). */
    public const MARKE = 'link';
    public const MAX = 60;
    /** Frühere Stände des Bogens bleiben so lange, wie im Briefkasten noch damit ausgefüllte Bögen liegen können. */
    private const STAND_TAGE = 45;

    /** Kann der verbundene Briefkasten feste Links (sagt er mit jedem Abgleich)? */
    public static function moeglich(): bool { return Postfach::eingerichtet() && Speicher::wert('bk_feste') === '1'; }

    // ---- Links ------------------------------------------------------------------------------------------------------------------

    /** Link eines Bogens (auch ausgeschaltet) oder null. */
    public static function zumBogen(int $bogenId): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM feste_links WHERE bogen_id = ?');
        $s->execute([$bogenId]);
        return $s->fetch() ?: null;
    }

    /** @return list<array> eingeschaltete Links mit Titel des Bogens und Eingängen in diesem Monat (Feld „monat_zahl“) */
    public static function liste(?int $jetzt = null): array {
        $monat = date('Y-m', $jetzt ?? time());
        $o = [];
        foreach (Speicher::pdo()->query('SELECT l.*, b.titel, b.aktiv FROM feste_links l JOIN boegen b ON b.id = l.bogen_id WHERE l.an = 1 ORDER BY b.titel COLLATE NOCASE')->fetchAll() as $l) {
            $o[] = $l + ['monat_zahl' => $l['monat'] === $monat ? (int)$l['zahl'] : 0];
        }
        return $o;
    }

    public static function url(array $l): string { return Postfach::adresse() . '/n/' . $l['name'] . '#' . Einladungen::abdruck((string)$l['schluessel']); }

    /** Name in der Adresse aus dem Titel des Bogens („Reisemedizin (Kurz)“ → „reisemedizin-kurz“); vergebene bekommen eine Zahl. */
    public static function name(string $titel): string {
        $t = strtr(mb_strtolower($titel), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $n = trim(substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', $t), '-'), 0, 34), '-');
        if (strlen($n) < 2) $n = 'fragebogen';
        $da = Speicher::pdo()->query('SELECT name FROM feste_links')->fetchAll(\PDO::FETCH_COLUMN);
        for ($i = 2, $frei = $n; in_array($frei, $da, true); $i++) $frei = $n . '-' . $i;
        return $frei;
    }

    /** Link ein- oder ausschalten. Ausgeschaltet nimmt der Briefkasten nichts mehr an; wieder eingeschaltet gilt dieselbe Adresse (gedruckte QR-Codes). */
    public static function schalten(\PraxisherzModul $k, int $bogenId, bool $an): void {
        $b = Boegen::eins($bogenId);
        if (!$b) throw new \InvalidArgumentException('Diesen Fragebogen gibt es nicht mehr.');
        $l = self::zumBogen($bogenId);
        if ($an) {
            if (!Postfach::eingerichtet()) throw new \InvalidArgumentException('Bitte zuerst den Briefkasten verbinden (Einstellungen → Briefkasten).');
            if (!self::moeglich()) throw new \InvalidArgumentException(Fachbaustein::ZU_ALT . ': Feste Links kann er noch nicht (Einstellungen → Briefkasten).');
            if (!$b['aktiv']) throw new \InvalidArgumentException('Bitte den Fragebogen zuerst einschalten.');
            if (Lehranmeldung::hat($b['daten'])) throw new \InvalidArgumentException('Die Anmeldung zur Lehrpraxis fragt nach Namen und Anschrift selbst und wird weiter per E-Mail verschickt.');
            if (!array_filter($b['daten']['bausteine'], static fn(array $x): bool => !in_array($x['typ'], ['dokumente', 'info'], true))) throw new \InvalidArgumentException('Dokumente hochladen geht nur mit einer Einladung, nicht über einen festen Link. Dieser Fragebogen hätte dort keine Frage.');
            if (Laborwahl::hat($b['daten'])) throw new \InvalidArgumentException('Welche Zusatzwerte passen, hängt vom Alter ab. Diesen Fragebogen gibt es deshalb nur als Einladung für einen Patienten.');
            if (($sperre = Fachbaustein::sperre($b['daten'])) !== '') throw new \InvalidArgumentException($sperre);
            if (!$l && count(self::liste()) >= self::MAX) throw new \InvalidArgumentException('Mehr als ' . self::MAX . ' feste Links gehen nicht. Bitte einen ausschalten.');
        }
        if ($l) { Speicher::pdo()->prepare('UPDATE feste_links SET an = ? WHERE id = ?')->execute([$an ? 1 : 0, $l['id']]); return; }
        if (!$an) return;
        [$schluessel, $geheim] = Einladungen::schluesselPaar();
        Speicher::pdo()->prepare('INSERT INTO feste_links (id, bogen_id, name, schluessel, geheim, an, erstellt) VALUES (?, ?, ?, ?, ?, 1, ?)')
            ->execute([rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), $bogenId, self::name($b['titel']), $schluessel, $k->verschluesseln($geheim, 'fester-link'), time()]);
    }

    // ---- Bogen für den Briefkasten ------------------------------------------------------------------------------------------------

    /**
     * Bogen eines festen Links: Wer ihn öffnet, ist unbekannt – nach der Versicherung fragt er wie bei „Patient fragen“, Vertretung zählt nicht.
     * @return array{titel:string, bogen:array}
     */
    private static function bogen(array $b): array {
        $daten = $b['daten'];
        // Dokumente nimmt der Briefkasten nur zu einer Einladung an: Den festen Link kann jeder öffnen und Dateien schicken
        $daten['bausteine'] = array_values(array_filter($daten['bausteine'], static fn(array $x): bool => $x['typ'] !== 'dokumente'));
        $daten['versicherung'] = Boegen::versicherung($b) ?? '';
        $weg = Wege::pruefen($daten, []);
        $bogen = Boegen::fuerPatient($daten, '', null, $weg);
        if ($weg['versicherung'] === Wege::FRAGEN) $bogen['versicherung'] = '';
        $titel = (string)($bogen['titel'] ?? $b['titel']);
        unset($bogen['titel']);
        return ['titel' => $titel, 'bogen' => $bogen];
    }

    /** Fragt der Bogen selbst nach der Versicherung oder steht sie fest? Sonst fragt die Seite neue Patienten danach. */
    private static function versicherungOffen(array $bogen): bool {
        return ($bogen['versicherung'] ?? '') === '' && !array_filter($bogen['bausteine'], static fn($x) => !empty($x['versfrage']));
    }

    /** Was der Patient lädt: wie jede Einladung, dazu Geschlecht und Alter je Frage (die Seite wendet sie nach den Angaben zur Person an) und Vorbelegungen. */
    public static function fuerSeite(array $bogen): array {
        $aus = Boegen::fuerBriefkasten($bogen);
        $nur = [];
        $vor = [];
        foreach ($bogen['bausteine'] as $b) {
            if ($n = array_intersect_key($b['nur'] ?? [], ['geschlecht' => 1, 'alter_min' => 1, 'alter_max' => 1])) $nur[$b['id']] = $n;
            $feld = match (true) {
                $b['typ'] === 'telefon' && !Boegen::fremderKontakt($b) => 'handy',
                $b['typ'] === 'email' && !Boegen::fremderKontakt($b) => 'email',
                $b['typ'] === 'text' && in_array($b['id'], ['strasse', 'plz', 'ort'], true) => $b['id'],
                default => '',
            };
            if ($feld !== '' && !isset($vor[$feld])) $vor[$feld] = $b['id'];
        }
        foreach ($aus['bausteine'] as &$b) if (isset($nur[$b['id']])) $b['nur'] = $nur[$b['id']];
        unset($b);
        return $aus + ['vorbelegen' => (object)$vor, 'versicherung_fragen' => self::versicherungOffen($bogen)];
    }

    /** Aktueller Stand eines Links; neue Stände werden gemerkt, damit auch Bögen passen, die vor einer Änderung geöffnet wurden. */
    private static function stand(array $l, array $b, string $praxis, string $bewertung): array {
        $x = self::bogen($b);
        $json = (string)json_encode($x['bogen'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stand = substr(hash('sha256', $praxis . "\n" . $x['titel'] . "\n" . $json . ($bewertung !== '' ? "\n" . $bewertung : '') . (Stiftdaten::fuerBogen($x['bogen']) ? "\nstift" : '')), 0, 16);
        Speicher::pdo()->prepare('INSERT INTO feste_staende (link, stand, titel, bogen, gesehen) VALUES (?, ?, ?, ?, ?) ON CONFLICT(link, stand) DO UPDATE SET gesehen = excluded.gesehen WHERE excluded.gesehen > gesehen + 3600')
            ->execute([$l['id'], $stand, $x['titel'], $json, time()]);
        return $x + ['stand' => $stand];
    }

    /**
     * Liste der festen Links für den Abgleich (immer ganz, damit ein neu eingerichteter Briefkasten von selbst stimmt); den Bogen selbst nur, wenn dort ein
     * anderer Stand liegt.
     */
    public static function fuerBriefkasten(string $praxis, string $bewertung = ''): array {
        $dort = json_decode(Speicher::wert('bk_feste_stand', '{}'), true);
        $dort = is_array($dort) ? $dort : [];
        $o = [];
        $gross = 0;
        foreach (self::liste() as $l) {
            $b = $l['aktiv'] ? Boegen::eins((int)$l['bogen_id']) : null;
            if (!$b || Fachbaustein::sperre($b['daten']) !== '') continue;      // ausgeschalteter Bogen: Link zu, bis er wieder an ist
            $x = self::stand($l, $b, $praxis, $bewertung);
            $z = ['id' => $l['id'], 'name' => $l['name'], 'stand' => $x['stand']];
            if (self::moeglich() && ($dort[$l['id']] ?? '') !== $x['stand'] && $gross < Einladungen::ABGLEICH_MAX / 2) {
                $z += ['schluessel' => $l['schluessel'], 'inhalt' => ['praxis' => $praxis, 'titel' => $x['titel'], 'bogen' => self::fuerSeite($x['bogen']) + ($bewertung !== '' ? ['bewertung' => $bewertung] : []) + Stiftdaten::fuerBogen($x['bogen'])]];
                $gross += strlen((string)json_encode($z));
            }
            $o[] = $z;
        }
        return $o;
    }

    /** Antwort des Briefkastens merken: ob er feste Links kann und welche Stände dort liegen. @return bool muss noch ein Bogen hinauf? */
    public static function standMerken(mixed $feste, array $liste): bool {
        $kann = is_array($feste);
        if (Speicher::wert('bk_feste') !== ($kann ? '1' : '')) Speicher::setzen('bk_feste', $kann ? '1' : '');
        // Nur die eigenen Links und nur Stände in der erwarteten Form
        $dort = $kann ? array_filter(array_intersect_key($feste, array_column(self::liste(), 'id', 'id')), static fn($s) => is_string($s) && preg_match('/^[0-9a-f]{16}$/D', $s)) : [];
        $json = (string)json_encode((object)$dort);
        if (Speicher::wert('bk_feste_stand', '{}') !== $json) Speicher::setzen('bk_feste_stand', $json);
        return $kann && (bool)array_filter($liste, static fn($l) => ($dort[$l['id']] ?? '') !== $l['stand']);
    }

    // ---- Eingang --------------------------------------------------------------------------------------------------------------------

    /** So viele Bögen dürfen höchstens unter „Ohne Patient“ warten. */
    public const OFFEN_MAX = 1000;

    /**
     * Abgeholte Bögen prüfen und unter „Ohne Patient“ legen. Unlesbares wird verworfen und quittiert, Unklares (Schlüssel gerade nicht lesbar) bleibt liegen.
     * Warten schon OFFEN_MAX, bleibt der Rest im Briefkasten (voll), und das Team bekommt einen roten Hinweis.
     * @return array{quittung:list<string>, neu:int, verworfen:int, voll:bool}
     */
    public static function uebernehmen(\PraxisherzModul $k, mixed $liste): array {
        $o = ['quittung' => [], 'neu' => 0, 'verworfen' => 0, 'voll' => false];
        $platz = self::OFFEN_MAX - self::anzahl();
        foreach (is_array($liste) ? array_slice($liste, 0, 100) : [] as $a) {
            if ($o['neu'] >= $platz) { $o['voll'] = true; break; }
            if (!is_array($a) || !is_string($a['kennung'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{22}$/D', $a['kennung'])) continue;
            try {
                if (self::eintragen($k, $a)) $o['neu']++;
            } catch (\InvalidArgumentException | \TypeError | \ValueError) {
                $o['verworfen']++;      // unlesbar oder falsche Angaben: Liegengeblieben hielte es sonst die nächsten auf
            } catch (\Throwable) {
                continue;
            }
            $o['quittung'][] = $a['kennung'];
        }
        return $o;
    }

    private static function eintragen(\PraxisherzModul $k, array $a): bool {
        $pdo = Speicher::pdo();
        $da = $pdo->prepare('SELECT 1 FROM einladungen WHERE id = ?');
        $da->execute([$a['kennung']]);
        if ($da->fetchColumn() !== false) return false;                  // Quittung ging verloren: nicht doppelt
        $s = $pdo->prepare('SELECT * FROM feste_links WHERE id = ?');
        $s->execute([is_string($a['link'] ?? null) ? $a['link'] : '']);
        $l = $s->fetch();
        if (!$l) throw new \InvalidArgumentException('unbekannt');
        $d = Einladungen::entschluesseln(is_array($a['paket'] ?? null) ? $a['paket'] : [], $k->entschluesseln($l['geheim'], 'fester-link'), $l['id']);
        if (($d['id'] ?? '') !== $l['id']) throw new \InvalidArgumentException('Kennung passt nicht.');
        $s = $pdo->prepare('SELECT * FROM feste_staende WHERE link = ? AND stand = ?');
        $s->execute([$l['id'], is_string($d['stand'] ?? null) ? $d['stand'] : '']);
        $x = $s->fetch();
        if (!$x) throw new \InvalidArgumentException('Stand des Bogens unbekannt.');
        $zeit = max(0, min(time(), (int)($a['zeit'] ?? time())));
        $stamm = self::stammPruefen($d['stamm'] ?? null, $zeit);
        $bogen = Boegen::fuerPatient((array)json_decode($x['bogen'], true), $stamm['geschlecht'], Boegen::alter($stamm['geburtsdatum'], $zeit));
        if (($stamm['versicherung'] ?? '') !== '' && self::versicherungOffen($bogen)) $bogen['versicherung'] = $stamm['versicherung'];
        $unklar = [];
        try {
            $antworten = Boegen::antwortenPruefen($bogen, $d['antworten'] ?? null, $unklar);
        } catch (\InvalidArgumentException) {
            // Fehlt nur eine Pflichtantwort (z. B. Geburtstag um Mitternacht: andere Altersfragen), geht der Bogen nicht verloren; die Lücke sieht die Praxis.
            $ohne = $bogen;
            foreach ($ohne['bausteine'] as &$b) $b['pflicht'] = false;
            unset($b);
            $unklar = [];
            $antworten = Boegen::antwortenPruefen($ohne, $d['antworten'] ?? null, $unklar);
        }
        $sprache = is_string($d['sprache'] ?? null) ? $d['sprache'] : 'de';
        $inhalt = ['antworten' => $antworten, 'geburtsdatum' => $stamm['geburtsdatum'], 'sprache' => isset($bogen['sprachen'][$sprache]) ? $sprache : 'de', 'stamm' => $stamm] + ($unklar ? ['unklar' => $unklar] : []) + ['stift' => Stiftdaten::pruefen($bogen, $antworten, $d['stift'] ?? null)];
        $inhalt = Stiftdaten::versiegeln($inhalt, $bogen, (string)$x['titel'], $stamm['vorname'] . ' ' . $stamm['nachname'], $stamm['geburtsdatum'], $zeit);
        // Dasselbe Paket unter einer anderen Nummer: nicht noch einmal. Vermerk und Bogen entstehen zusammen.
        $neu = false;
        Speicher::zusammen(static function () use ($pdo, $k, $a, $l, $x, $bogen, $stamm, $inhalt, $antworten, $zeit, &$neu): void {
            if (!($neu = Speicher::paketNeu($a['paket']))) return;
            $pdo->prepare('INSERT INTO einladungen (id, bogen_id, titel, bogen, pid, name, geburtsdatum, telefon, email, schluessel, geheim, sms_hash, status, wege, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, punkte,
                geaendert, geschlecht, vertretung, fest, warn) VALUES (?, ?, ?, ?, \'\', ?, ?, ?, ?, \'\', \'\', \'\', \'ausgefuellt\', \'link\', ?, ?, \'Fester Link\', ?, ?, -1, ?, ?, ?, ?, ?, ?)')
                ->execute([$a['kennung'], (int)$l['bogen_id'], $x['titel'], (string)json_encode($bogen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), mb_substr($stamm['vorname'] . ' ' . $stamm['nachname'], 0, 121),
                    $stamm['geburtsdatum'], $stamm['handy'], $stamm['email'], $zeit, $zeit, $zeit, $k->verschluesseln((string)json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'antworten'),
                    Boegen::punkte($bogen, $antworten), time(), $stamm['geschlecht'], self::MARKE, (string)json_encode(['neu' => $stamm['neu']]), Warnzeichen::stand($bogen, $inhalt)]);
            $monat = date('Y-m', $zeit);
            $pdo->prepare('UPDATE feste_links SET zahl = CASE WHEN monat = ? THEN zahl + 1 ELSE 1 END, monat = ? WHERE id = ? AND monat <= ?')->execute([$monat, $monat, $l['id'], $monat]);
        });
        return $neu;
    }

    /** Angaben zur Person prüfen. Ohne Namen und Geburtsdatum ist der Bogen niemandem zuzuordnen und wird verworfen; alles Übrige fehlt sonst einfach. */
    public static function stammPruefen(mixed $s, int $jetzt): array {
        $t = static fn(string $f, int $max): string => is_array($s) && is_string($s[$f] ?? null) ? trim(Boegen::text(mb_substr($s[$f], 0, $max), $max)) : '';
        $geb = $t('geburtsdatum', 10);
        $o = ['neu' => is_array($s) && ($s['neu'] ?? null) === true, 'vorname' => $t('vorname', 60), 'nachname' => $t('nachname', 60), 'geburtsdatum' => $geb];
        if ($o['vorname'] === '' || $o['nachname'] === '' || !preg_match('/^(19|20)\d{2}-\d{2}-\d{2}$/D', $geb) || !checkdate((int)substr($geb, 5, 2), (int)substr($geb, 8, 2), (int)substr($geb, 0, 4))
            || $geb > date('Y-m-d', $jetzt + 86400)) throw new \InvalidArgumentException('Name oder Geburtsdatum fehlt.');
        $handy = $t('handy', 30);
        $mail = $t('email', 254);
        return $o + ['geschlecht' => Boegen::geschlecht($t('geschlecht', 1)), 'strasse' => $t('strasse', 100), 'plz' => $t('plz', 10), 'ort' => $t('ort', 60),
            'handy' => preg_match('/^\+?[0-9 ()\/.-]{6,30}$/D', $handy) ? $handy : '', 'email' => filter_var($mail, FILTER_VALIDATE_EMAIL) !== false ? $mail : '',
            'versicherung' => isset(Wege::VERSICHERUNG[$t('versicherung', 12)]) ? $t('versicherung', 12) : ''];
    }

    // ---- Zuordnen ------------------------------------------------------------------------------------------------------------------

    /** Offener Eingang ohne Patient oder null. */
    public static function eins(string $id): ?array {
        $e = Einladungen::eins($id);
        return $e && $e['vertretung'] === self::MARKE && $e['status'] === 'ausgefuellt' ? $e : null;
    }

    /** Kennung eines Patienten für „Nein, gehört nicht dazu“ (nur an diesem Bogen gemerkt). */
    private static function merkmal(array $p): string {
        $nr = ltrim((string)($p['nummer'] ?? ''), '0');
        return $nr !== '' ? 'n:' . $nr : 'h:' . substr(hash('sha256', mb_strtolower(trim((string)($p['name'] ?? ''))) . '|' . ($p['geburtsdatum'] ?? '')), 0, 16);
    }

    private static function abgelehnt(array $e, array $p): bool {
        $f = json_decode((string)$e['fest'], true);
        return in_array(self::merkmal($p), is_array($f['nein'] ?? null) ? $f['nein'] : [], true);
    }

    /** Gleicher Name UND gleiches Geburtsdatum? Titel und Reihenfolge der Namen sind egal (dieselbePerson der Basis), ähnlich genügt nie. */
    private static function gleich(array $e, array $p): bool {
        if (($p['geburtsdatum'] ?? '') === '' || $p['geburtsdatum'] !== $e['geburtsdatum']) return false;
        if (class_exists('PraxisherzPatienten')) \PraxisherzPatienten::verzeichnis();
        $v = 'Praxisherz\\Core\\Verzeichnis';
        $a = ['nachname' => (string)($p['name'] ?? ''), 'geburtsdatum' => $p['geburtsdatum']];
        $b = ['nachname' => (string)$e['name'], 'geburtsdatum' => $e['geburtsdatum']];
        if (class_exists($v, false)) return $v::dieselbePerson($a, $b);
        $n = static fn(string $s): string => mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $s)));
        return $n($a['nachname']) === $n($b['nachname']);
    }

    /** Wartende Bögen, deren Name und Geburtsdatum zu diesem Patienten passen (Karte unter der Patientenkarte). @return list<array> */
    public static function fuerPatient(array $p): array {
        $s = Speicher::pdo()->prepare("SELECT * FROM einladungen WHERE vertretung = ? AND status = 'ausgefuellt' AND geburtsdatum = ? AND geburtsdatum <> '' ORDER BY ausgefuellt DESC LIMIT 50");
        $s->execute([self::MARKE, (string)($p['geburtsdatum'] ?? '')]);
        return array_values(array_filter($s->fetchAll(), static fn($e) => self::gleich($e, $p) && !self::abgelehnt($e, $p)));
    }

    /**
     * Vorschlag aus dem Verzeichnis: genau ein Patient mit diesem Namen und Geburtsdatum, sonst null (keiner, mehrere, abgelehnt oder kein Verzeichnis).
     * @return array{nummer:string, name:string, vorname:string, nachname:string, geburtsdatum:string}|null
     */
    public static function vorschlag(array $e): ?array {
        if (!class_exists('PraxisherzPatienten')) return null;
        // Hat das Team den Termin im Kalender schon zugeordnet, steht seine Patientennummer an der Einladung
        try { $z = \PraxisherzPatienten::finden((string)($e['nummer'] ?? ''), '', (string)$e['name'], (string)$e['geburtsdatum']); } catch (\Throwable) { return null; }
        if (!$z) return null;
        $p = ['nummer' => ltrim((string)$z['nummer'], '0'), 'vorname' => (string)$z['vorname'], 'nachname' => (string)$z['nachname'], 'geburtsdatum' => (string)$z['geburt']];
        $p['name'] = trim($p['vorname'] . ' ' . $p['nachname']);
        return self::gleich($e, $p) && !self::abgelehnt($e, $p) ? $p : null;
    }

    /**
     * E-Mail-Adresse und Handynummer des Bogens gegen das Verzeichnis. Den festen Link kann jeder ausfüllen, der Name und Geburtsdatum kennt – was abweicht, sieht die
     * Praxis deshalb vor dem Zuordnen. stand: gleich | anders | neu (der Patient hat dort noch keine) | '' (steht nicht im Verzeichnis). klaeren = auch Neues gilt erst nach
     * dem Haken (unbelegt). Leer: der Bogen nennt keinen Kontakt. @return list<array{feld:string, wert:string, da:string, stand:string, klaeren?:bool}>
     */
    public static function kontaktVergleich(\PraxisherzModul $k, array $e, array $p): array {
        $bogen = Zentral::wahl(['fest' => ''] + $e, Einladungen::antworten($k, $e));
        if (!isset($bogen['email']) && !isset($bogen['handy'])) return [];
        $z = class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::finden(ltrim((string)($p['nummer'] ?? ''), '0'), '', (string)($p['name'] ?? ''), (string)($p['geburtsdatum'] ?? '')) : null;
        $o = [];
        if (isset($bogen['email'])) {
            $da = trim((string)($z['email'] ?? ''));
            $o[] = ['feld' => 'E-Mail', 'wert' => $bogen['email'], 'da' => $da, 'stand' => !$z ? '' : ($da === '' ? 'neu' : (mb_strtolower($da) === mb_strtolower(trim($bogen['email'])) ? 'gleich' : 'anders'))];
        }
        if (isset($bogen['handy'])) {
            $alle = $z ? array_values(array_filter(array_map(static fn($t) => Einladungen::handy((string)$t), [$z['handy'] ?? '', ...array_values((array)($z['telefone'] ?? []))]))) : [];
            $o[] = ['feld' => 'Handynummer', 'wert' => $bogen['handy'], 'da' => $alle[0] ?? '', 'stand' => !$z ? '' : (!$alle ? 'neu' : (in_array(Einladungen::handy($bogen['handy']), $alle, true) ? 'gleich' : 'anders'))];
        }
        if (self::unbelegt($e, $p)) foreach ($o as $i => $x) if ($x['stand'] !== 'gleich') $o[$i]['klaeren'] = true;
        return $o;
    }

    /** Muss das Team etwas klären, weil es vom Verzeichnis abweicht oder durch nichts belegt ist? */
    public static function weichtAb(array $vergleich): bool { return in_array('anders', array_column($vergleich, 'stand'), true) || in_array(true, array_column($vergleich, 'klaeren'), true); }

    /**
     * Was nach dem Zuordnen ans Verzeichnis geht (am Ende von Zentral::wahl). kontakt = nein: abweichender Kontakt ohne Bestätigung – weder er noch Einwilligungen oder
     * Wünsche zum Versand per E-Mail gehen weiter. muendlich: Kontakt nicht durch das Verzeichnis belegt – eine Einwilligung gilt nicht als schriftlich.
     */
    public static function filtern(array $e, array $m): array {
        $f = json_decode((string)($e['fest'] ?? ''), true);
        if (!is_array($f)) return $m;
        $ja = array_filter(array_keys(Boegen::EINW_FELDER), static fn($x) => ($m[$x] ?? '') === 'ja');
        if (($f['kontakt'] ?? '') === 'nein') {
            if (($m[Abrechnung::FELD] ?? '') === 'ja') $ja[] = Abrechnung::FELD;
            foreach (['email', 'handy', 'passwort', 'geprueft', ...$ja] as $x) unset($m[$x]);
            foreach (['rechnung', 'dokumente'] as $x) if (($m[$x] ?? '') === 'mail') unset($m[$x]);
        } elseif ($ja && ($f['muendlich'] ?? false) === true) $m['einw_quelle'] = 'muendlich';
        // „Mit dem Patienten geklärt“ beim Zuordnen: Das Team hat Nummer und Adresse bestätigt, im Verzeichnis gelten sie damit als hinterlegt
        if (($f['kontakt'] ?? '') === 'ja' && (isset($m['handy']) || isset($m['email']))) $m['kontakt_bestaetigt'] = true;
        return $m;
    }

    /** Wurde ein abweichender Kontakt beim Zuordnen nicht übernommen? */
    public static function ohneKontakt(array $e): bool { return (json_decode((string)($e['fest'] ?? ''), true)['kontakt'] ?? '') === 'nein'; }

    /** Hält filtern() aus diesem Bogen gerade etwas zurück? „Daten geprüft“ allein zählt nicht. */
    public static function zurueckgehalten(array $e, array $inhalt): bool {
        $alles = Zentral::wahl(['fest' => ''] + $e, $inhalt);
        unset($alles['geprueft']);
        return array_diff_key($alles, self::filtern($e, $alles)) !== [];
    }

    // Einladungen an eine Nummer oder Adresse, die nicht beim Patienten steht (Zentral::hinterlegt), laufen über denselben Vermerk „fest“ wie die festen Links:
    // kontakt = nein bis zur Bestätigung durch das Team, ziel = daher kommt es; bekannt = der Bogen zeigt schon Gespeichertes und darf nur an Hinterlegtes gehen.
    public const FREMDES_ZIEL = ['kontakt' => 'nein', 'muendlich' => true, 'ziel' => true];
    /** Vermerk in „fest“: Termin selbst gebucht, Nummer nicht hinterlegt. Ausgefüllt wartet der Bogen unter „Ohne Patient“. */
    public const SELBST = 'selbst';

    public static function selbst(array $e): bool { return (json_decode((string)($e['fest'] ?? ''), true)[self::SELBST] ?? false) === true; }

    /** Bogen zu einem selbst gebuchten Termin ist ausgefüllt: unter „Ohne Patient“ legen. $passt = das eingegebene Geburtsdatum ist das der Buchung. */
    public static function warten(\PraxisherzModul $k, array $e, array $inhalt, bool $passt, int $zeit): void {
        $teile = preg_split('/\s+/u', trim((string)$e['name'])) ?: [];
        $nach = (string)array_pop($teile);
        $inhalt['stamm'] = ['neu' => true, 'vorname' => implode(' ', $teile), 'nachname' => $nach, 'geburtsdatum' => (string)$e['geburtsdatum'], 'geschlecht' => (string)$e['geschlecht'], 'handy' => (string)$e['telefon']];
        Speicher::pdo()->prepare("UPDATE einladungen SET vertretung = ?, status = 'ausgefuellt', ausgefuellt = ?, antworten = ?, geb_ok = ?, punkte = ?, geheim = '', anhang = '', sms_hash = '', tablet = '', geaendert = ?, warn = ? WHERE id = ?")
            ->execute([self::MARKE, $zeit, $k->verschluesseln((string)json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'antworten'), $passt ? -1 : 0, Boegen::punkte($e['bogen'], $inhalt['antworten']), time(), Warnzeichen::stand($e['bogen'], $inhalt), $e['id']]);
    }

    /** Selbst gebucht, und die Nummer, an die der Link ging, steht auch bei diesem Patienten nicht: Erst das Team klärt den Kontakt. */
    private static function unbelegt(array $e, array $p): bool {
        return self::selbst($e) && Zentral::hinterlegt((string)($p['nummer'] ?? ''), (string)($p['name'] ?? ''), (string)($p['geburtsdatum'] ?? ''), (string)$e['telefon'], '') !== true;
    }

    public static function fremdesZiel(array $e): bool { return (json_decode((string)($e['fest'] ?? ''), true)['ziel'] ?? false) === true; }

    /** Zeigt der Bogen dieser Einladung etwas, das nur der Patient selbst sehen soll (bekannter Stand, Versicherung aus dem Verzeichnis)? */
    public static function zeigtBekanntes(array $e): bool {
        return (json_decode((string)($e['fest'] ?? ''), true)['bekannt'] ?? false) === true || array_filter($e['bogen']['bausteine'] ?? [], static fn($b) => isset($b['bekannt'])) !== [];
    }

    /**
     * Das Team hat Kontakt und Einwilligungen eines ausgefüllten Bogens mit dem Patienten geklärt: Jetzt gehen sie ans Verzeichnis. Eine Einwilligung gilt dort wie bei
     * den festen Links als mündlich bestätigt, nicht als schriftlich.
     */
    public static function bestaetigen(\PraxisherzModul $k, string $id, string $wer): void {
        $e = Einladungen::eins($id);
        if (!$e || $e['vertretung'] !== '' || !in_array($e['status'], ['ausgefuellt', 'abgelegt'], true) || !self::ohneKontakt($e)) throw new \InvalidArgumentException('Hier ist nichts (mehr) zu bestätigen.');
        if ((int)$e['geb_ok'] !== 1) throw new \InvalidArgumentException('Erst das Geburtsdatum prüfen und freigeben.');
        $f = (array)json_decode((string)$e['fest'], true);
        unset($f['kontakt']);
        $f['muendlich'] = true;
        $f['bestaetigt'] = mb_substr($wer, 0, 80);
        $s = Speicher::pdo()->prepare('UPDATE einladungen SET fest = ?, geaendert = ? WHERE id = ? AND fest = ?');
        $s->execute([(string)json_encode($f, JSON_UNESCAPED_UNICODE), time(), $id, $e['fest']]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Hier ist nichts (mehr) zu bestätigen.');
        $e = Einladungen::eins($id);
        $inhalt = Bekannt::auffrischen($k, $e, Einladungen::antworten($k, $e));
        Zentral::meldenMerken($e, $inhalt);
        Uebertragung::kontaktNachholen($k, $e, $inhalt);
    }

    /** Wahl zum Rechnungsversand direkt an die Kasse? Dort gilt sie als schriftlich, deshalb nur mit belegtem Kontakt; sonst liest die Kasse das Verzeichnis. */
    public static function anKasse(array $e): bool {
        $f = json_decode((string)($e['fest'] ?? ''), true);
        return !is_array($f) || (($f['kontakt'] ?? '') !== 'nein' && ($f['muendlich'] ?? false) !== true);
    }

    /** „Nein“: dieser Patient wird für diesen Bogen nicht mehr vorgeschlagen. */
    public static function ablehnen(string $id, array $p): void {
        $e = self::eins($id) ?? throw new \InvalidArgumentException('Dieser Fragebogen ist schon zugeordnet oder gelöscht.');
        $f = json_decode((string)$e['fest'], true);
        $f = is_array($f) ? $f : [];
        $f['nein'] = array_slice(array_values(array_unique([...(is_array($f['nein'] ?? null) ? $f['nein'] : []), self::merkmal($p)])), -20);
        Speicher::pdo()->prepare('UPDATE einladungen SET fest = ?, geaendert = ? WHERE id = ?')->execute([(string)json_encode($f), time(), $id]);
    }

    /**
     * Einem Patienten zuordnen (immer eine Entscheidung der Praxis). Ab jetzt ist es ein gewöhnlicher ausgefüllter Bogen dieses Patienten: Er steht unter
     * „Ausgefüllt“, lässt sich ablegen, und erst jetzt gehen Kontakt, Wünsche und Einwilligungen ans Verzeichnis und an die Kasse.
     * $p: pid, nummer, name, geburtsdatum. $kontakt: abweichende E-Mail-Adresse und Handynummer ausdrücklich bestätigt.
     * @return bool false: Der Kontakt weicht vom Verzeichnis ab und wurde nicht übernommen
     */
    public static function zuordnen(\PraxisherzModul $k, string $id, array $p, string $wer, bool $kontakt = false): bool {
        $e = self::eins($id) ?? throw new \InvalidArgumentException('Dieser Fragebogen ist schon zugeordnet oder gelöscht.');
        $name = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($p['name'] ?? '')));
        $geb = (string)($p['geburtsdatum'] ?? '');
        $nummer = ltrim(trim((string)($p['nummer'] ?? '')), '0');
        $pid = (string)($p['pid'] ?? '');
        if ($name === '' || mb_strlen($name) > 160 || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb)) throw new \InvalidArgumentException('Bitte einen Patienten mit Name und Geburtsdatum wählen.');
        if ($nummer !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer)) $nummer = '';
        if (!preg_match('/^[A-Za-z0-9._-]{0,64}$/D', $pid)) $pid = '';
        // Andere Angaben als im Bogen (Geburtsname, Tippfehler): wer zugeordnet hat, steht wie bei „Geprüft – freigeben“ am Bogen.
        $v = self::kontaktVergleich($k, $e, ['nummer' => $nummer, 'name' => $name, 'geburtsdatum' => $geb]);
        $ohne = self::weichtAb($v) && !$kontakt;
        $fest = (array)json_decode((string)$e['fest'], true);
        if (self::selbst($e)) { unset($fest['kontakt']); if (!self::unbelegt($e, ['nummer' => $nummer, 'name' => $name, 'geburtsdatum' => $geb])) unset($fest['muendlich'], $fest['ziel']); }
        if ($ohne) $fest['kontakt'] = 'nein';
        elseif ($kontakt) $fest['kontakt'] = 'ja';
        if (array_intersect(['anders', 'neu'], array_column($v, 'stand'))) $fest['muendlich'] = true;
        // Hat der Patient im Bogen kein Geschlecht angegeben: aus T2med, sonst aus dem Verzeichnis
        $g = Boegen::geschlecht((string)($p['geschlecht'] ?? '')) ?: Zentral::geschlecht($nummer, $name, $geb);
        $s = Speicher::pdo()->prepare("UPDATE einladungen SET vertretung = '', geschlecht = CASE WHEN geschlecht = '' THEN ? ELSE geschlecht END, name = ?, geburtsdatum = ?, nummer = ?, pid = ?, geb_ok = 1, freigegeben_von = ?, geaendert = ?, fest = ? WHERE id = ? AND vertretung = ?");
        $s->execute([$g, $name, $geb, $nummer, $pid, $geb === $e['geburtsdatum'] ? '' : $wer, time(), (string)json_encode($fest), $id, self::MARKE]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Dieser Fragebogen ist schon zugeordnet oder gelöscht.');
        $e = Einladungen::eins($id);
        $inhalt = Einladungen::antworten($k, $e);
        Rechnungsversand::melden($e, $inhalt);
        Vertrag::melden($e, $inhalt);
        Zentral::meldenMerken($e, $inhalt);
        Vorsorge::melden($e, $inhalt);
        return !$ohne;
    }

    // ---- Fristen ---------------------------------------------------------------------------------------------------------------------

    /** $ohneWarnzeichen: ohne die Bögen, die schon als Warnzeichen gemeldet werden. */
    public static function anzahl(bool $ohneWarnzeichen = false): int {
        $s = Speicher::pdo()->prepare("SELECT COUNT(*) FROM einladungen WHERE vertretung = ? AND status = 'ausgefuellt'" . ($ohneWarnzeichen ? ' AND warn <> ' . Warnzeichen::OFFEN : ''));
        $s->execute([self::MARKE]);
        return (int)$s->fetchColumn();
    }

    public static function aufraeumen(int $jetzt): void {
        $pdo = Speicher::pdo();
        if (($g = Aufbewahrung::grenze('ohne_patient', $jetzt)) !== null) $pdo->prepare('DELETE FROM einladungen WHERE vertretung = ? AND ausgefuellt < ? AND ' . Warnzeichen::loeschbar($jetzt))->execute([self::MARKE, $g]);
        $pdo->prepare('DELETE FROM pakete WHERE zeit < ?')->execute([$jetzt - 400 * 86400]);
        $pdo->prepare('DELETE FROM feste_staende WHERE gesehen < ?')->execute([$jetzt - self::STAND_TAGE * 86400]);
        // Gelöschter Bogen: Schlüssel und Adresse erst weg, wenn im Briefkasten nichts mehr davon liegen kann
        $pdo->exec('DELETE FROM feste_links WHERE bogen_id NOT IN (SELECT id FROM boegen) AND id NOT IN (SELECT link FROM feste_staende)');
    }
}
