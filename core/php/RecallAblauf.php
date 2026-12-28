<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Teil von Recall: was nach dem Vormerken von selbst weitergeht. Nichts davon verschickt etwas, solange der Schalter „von selbst“ am Anlass aus ist (Vorgabe).
 *
 * Tagesliste: Am Morgen eines Praxistags kommen die Fälligen der eingeschalteten Anlässe in die Warteliste, dürfen aber erst Stunden später hinaus (posten.frei). Bis dahin
 * lassen sich Einzelne abwählen (posten.hand = 1: nie mehr von selbst) oder alle anhalten. Einwilligung, Weg und Abmeldelink prüft wie immer naechste().
 * Nachfassen: Wer sich nach einigen Wochen (anlaesse.nachfassen) nicht gemeldet hat, ist noch einmal fällig; nach der zweiten Nachricht heißt es „Bitte anrufen“.
 * Unzustellbar: Dokumente meldet eine zurückgekommene E-Mail über ihre Marke; an diese Adresse geht dann nichts mehr, bis im Verzeichnis eine andere steht.
 * Termin: Mit einer Terminart am Anlass (anlaesse.terminart) bekommt jeder Patient einen eigenen Link vom Modul Kalender. Ein vergebener Termin erledigt die Erinnerung.
 * Warteliste: Wer im Kalender über die Warteliste einen Termin bekommt, wird hier nur abgehakt, wenn der Anlass genau diese Terminart hat (wartelisteMeldung).
 * Vorschläge: Wer nach Alter und Geschlecht zu einem Anlass passt und dort noch nie stand; vorgemerkt wird nur, wen jemand anhakt. Aus der Akte liest das nichts.
 */
trait RecallAblauf {
    private const SELBST = 'Von selbst';
    public const KALENDER = 'Kalender';
    public const OHNE_ANTWORT = 'Zweimal erinnert, noch kein Termin.';
    public const MAIL_ZURUECK = 'Die E-Mail kam zurück.';
    /** Hinweise statt Fehler: Auf der Seite steht davor kein „Nicht verschickt“. */
    public const HINWEISE = [self::OHNE_ANTWORT, self::MAIL_ZURUECK];
    private const LINK_WARTEN = 900;           // so lange (Sekunden) wartet eine Nachricht auf ihren Terminlink, dann geht sie ohne ihn hinaus
    private const TERMIN_FRUEHER = 28;         // Tage: Wird die Erinnerung spätestens so lange nach dem Termin fällig, ist sie mit ihm gemeint
    private const ZURUECK_WARTEN = 300;        // Sekunden: So lange könnte der Nachrichten-Dienst eine zurückgeholte Nachricht noch in der Hand haben
    /** Anlässe, zu denen der Kalender nach einem Link gefragt wird: mit Terminart, und die DMP-Kontrolle auch ohne (Terminart und Fragebogen hat ihm die Auswertung verschlüsselt genannt) */
    private const MIT_LINK = "(a.terminart <> '' OR a.quelle = 'dmp')";
    private const LINK_VORAUS = 5;             // so viele Patienten im Voraus

    // ---- Von selbst: die Tagesliste --------------------------------------------------------------------------------------------

    /** Einmal je Praxistag die Fälligen der eingeschalteten Anlässe einreihen. @return int Einträge */
    private function tagesliste(int $jetzt): int {
        $heute = date('Y-m-d', $jetzt);
        if ((string)$this->db->setting('recall.tagesliste') === $heute || !($an = array_filter($this->anlaesse(), static fn($a) => (int)$a['auto'] === 1))) return 0;
        $e = $this->einstellungen();
        if (!$this->imFenster($jetzt, $e) || $this->angehalten() !== '' || self::briefkasten($jetzt)['url'] === '') return 0;
        $this->db->store('recall.tagesliste', $heute);
        $n = 0;
        $frei = $this->frei($jetzt + 3600 * $e['stunden'], $e);
        foreach ($an as $id => $a) $n += $this->schicken((int)$id, self::SELBST, 0, $frei);
        return $n;
    }

    /** Endet die Bedenkzeit erst nach der Versandzeit, geht es am nächsten Praxistag zu Beginn weiter: So steht auf der Seite die richtige Uhrzeit. */
    private function frei(int $t, array $e): int {
        for ($i = 0, $z = $t; $i < 120 && !$this->imFenster($z, $e); $i++) $z = (int)strtotime(date('Y-m-d', $z) . ((int)date('G', $z) < $e['von'] ? '' : ' +1 day') . sprintf(' %02d:00', $e['von']));
        return $i < 120 ? $z : $t;
    }

    /** Was heute von selbst hinausgeht und noch angehalten werden kann. @return list<array> wie liste() */
    public function heuteVonSelbst(?int $jetzt = null): array {
        return array_values(array_filter($this->liste(0, 'warte', 2000), static fn($x) => $x['stand'] === 'warte' && (int)$x['frei'] > ($jetzt ?? time())));
    }

    /** „Heute nicht“: Die Tagesliste zurücknehmen; am nächsten Praxistag stehen dieselben wieder darauf. */
    public function heuteNicht(?int $jetzt = null): int { return $this->tun("UPDATE posten SET stand = 'offen', frei = 0 WHERE stand = 'warte' AND frei > CAST(? AS INTEGER)", [$jetzt ?? time()]); }

    /**
     * Wer inzwischen keine Erinnerung mehr bekommt (Verzeichnis::OHNE_ANGEBOT), geht gleich von der Warteliste: Sonst stünde er bis zu seiner Reihe unter „geht von selbst hinaus“ und in den Zahlen.
     * Der Eintrag bleibt und ist nach dem Zurücknehmen wieder fällig. @return int Einträge
     */
    public function ruhen(): int {
        return $this->verzeichnisDa() ? $this->tun("UPDATE posten SET stand = 'offen', frei = 0 WHERE stand = 'warte' AND rid IN (SELECT p.rid FROM v.patienten p WHERE " . Verzeichnis::OHNE_ANGEBOT . ')') : 0;
    }

    // ---- Zweite Erinnerung, dann anrufen ---------------------------------------------------------------------------------------

    /** Nach Ablauf der Frist: einmal wieder fällig, nach der zweiten Nachricht „Bitte anrufen“. @return int Einträge */
    private function nachfassen(int $jetzt): int {
        $l = $this->alle("SELECT x.id, x.versuch, a.nachfassen, EXISTS (SELECT 1 FROM posten y WHERE y.rid = x.rid AND y.anlass = x.anlass AND y.zusatz = x.zusatz AND y.id <> x.id AND (y.id > x.id OR y.stand IN ('offen', 'warte', 'unterwegs'))) AS neuer
            FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.stand = 'gesendet' AND x.nach <> '' AND x.nach <= ?", [date('Y-m-d', $jetzt)]);
        if (!$l) return 0;
        return $this->sperre(function () use ($l): int {
            $n = 0;
            foreach ($l as $x) {
                if ((int)$x['neuer'] || (int)$x['nachfassen'] === 0) { $this->tun("UPDATE posten SET nach = '' WHERE id = CAST(? AS INTEGER)", [$x['id']]); continue; }
                $n += $this->tun("UPDATE OR IGNORE posten SET stand = 'offen', nach = '', fehler = ? WHERE id = CAST(? AS INTEGER) AND stand = 'gesendet'", [(int)$x['versuch'] >= 2 ? self::OHNE_ANTWORT : '', $x['id']]);
            }
            return $n;
        });
    }

    // ---- Zurückgekommene E-Mails -----------------------------------------------------------------------------------------------

    /** Marke einer Nachricht (steht in der Message-ID) aus ihrer Kennung; verrät die Kennung nicht. */
    private static function marke(string $kennung): string { return substr(hash('sha256', 'recall-marke|' . $kennung), 0, 16); }
    private static function adressWert(string $mail): string { return hash('sha256', mb_strtolower(trim($mail))); }

    /** Meldungen aus Dokumente (zustellfehler-<Marke>.json: Marke, Statuscode, Zeit – nie Adresse oder Text). Was nicht zum Recall gehört, wird gelöscht. @return int zugeordnet */
    private function unzustellbar(int $jetzt): int {
        $n = 0;
        foreach (array_slice(@glob(self::$dokumente . '/zustellfehler-*.json') ?: [], 0, 500) as $f) {
            $marke = preg_match('/^zustellfehler-([0-9a-f]{16})\.json$/D', basename($f), $m) && !is_link($f) ? $m[1] : '';
            $x = $marke !== '' ? $this->alle("SELECT rid, an, stand FROM posten WHERE marke = ? AND weg = 'mail' LIMIT 1", [$marke])[0] ?? null : null;
            if ($x && $x['stand'] === 'unterwegs') continue;                                      // das Ergebnis des Versands kommt gleich
            if ($x) {
                $this->sperre(function () use ($x, $marke, $jetzt): void {
                    $mail = (string)(Verzeichnis::eintrag((int)$x['rid'])['email'] ?? '');
                    $gleich = $mail !== '' && self::adressWert($mail) === $x['an'];                // inzwischen steht dort eine andere: einfach noch einmal
                    $this->bogenFehlt('marke', $marke, $jetzt);
                    if ($gleich) $this->tun('INSERT OR REPLACE INTO unzustellbar (rid, adresse, zeit) VALUES (?, ?, ?)', [$x['rid'], $mail, $jetzt]);
                    $this->tun("UPDATE OR IGNORE posten SET stand = 'offen', nach = '', versuch = MAX(0, versuch - 1), fehler = ? WHERE marke = ? AND stand = 'gesendet'
                        AND NOT EXISTS (SELECT 1 FROM posten y WHERE y.rid = posten.rid AND y.anlass = posten.anlass AND y.zusatz = posten.zusatz AND y.id > posten.id)", [$gleich ? self::MAIL_ZURUECK : '', $marke]);
                });
                $n++;
            }
            @unlink($f);
        }
        return $n;
    }

    // ---- Termin im Kalender ----------------------------------------------------------------------------------------------------

    /** Terminarten, für die der Kalender gerade einen Link verschicken kann: Kennung → Name. @return array<string,string> */
    public static function terminarten(bool $nurLink = false): array {
        return array_column(array_filter(Terminzeiten::lesen() ?? [], static fn($a) => !$nurLink || $a['link']), 'name', 'kennung');
    }

    /**
     * Für die nächsten Patienten der Warteliste einen eigenen Terminlink anfordern (recall-link-<Kennung>.json im Ordner des Kalenders: Terminart, Patientennummer und
     * Geburtsdatum; nie der Anlass). Geht es nicht, geht die Nachricht ohne ihn hinaus.
     */
    private function linksAnfordern(int $jetzt): void {
        // Nur für die, die als Nächste dran sind: Bei einer langen Warteliste wären sonst alle Links lange vor ihrer Nachricht vergeben
        $l = $this->alle("SELECT x.rid, a.terminart FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.stand = 'warte' AND x.termin_zeit = 0 AND " . self::MIT_LINK . "
            AND x.rid IN (SELECT x.rid FROM posten x WHERE x.stand = 'warte' GROUP BY x.rid HAVING MAX(x.frei) <= CAST(? AS INTEGER) ORDER BY " . self::DRAN_ZUERST . ' LIMIT ' . self::LINK_VORAUS . ') GROUP BY x.rid, a.terminart ORDER BY ' . self::DRAN_ZUERST, [$jetzt]);
        if (!$l) return;
        $arten = @is_dir(self::$kalender) && !is_link(self::$kalender) ? self::terminarten(true) : [];
        foreach ($l as $x) {
            $e = Verzeichnis::eintrag((int)$x['rid']);
            $k = bin2hex(random_bytes(16));
            $geht = (isset($arten[$x['terminart']]) || ($x['terminart'] === '' && @is_dir(self::$kalender) && !is_link(self::$kalender))) && $e && Verzeichnis::ohneAngebot($e) === '' && $e['nummer'] !== '' && $e['geburt'] !== '' && Bereiche::hinlegen(self::$kalender . '/recall-link-' . $k . '.json',
                (string)json_encode(['format' => 1, 'kennung' => $k, 'art' => $x['terminart'], 'nummer' => (string)$e['nummer'], 'geburt' => (string)$e['geburt'], 'zeit' => $jetzt]));
            $this->tun("UPDATE posten SET termin_k = CASE WHEN ? <> '' THEN ? ELSE termin_k END, termin_zeit = CAST(? AS INTEGER) WHERE rid = CAST(? AS INTEGER) AND stand = 'warte' AND anlass IN (SELECT a.id FROM anlaesse a WHERE a.terminart = ? AND " . self::MIT_LINK . ')', [$geht ? $k : '', $k, $geht ? $jetzt : 1, $x['rid'], $x['terminart']]);
        }
    }

    /**
     * Meldungen des Kalenders (recall-<Kennung>.json, docs/MODUL-SCHNITTSTELLE.md „Termin aus dem Recall“): „link“ = der Terminlink steht bereit oder geht nicht,
     * „termin“ = zu dieser Erinnerung ist ein Termin vergeben, verlegt oder abgesagt; sein Tag bestimmt die nächste Erinnerung. Zugeordnet wird über die Kennung des Links, die Nummer der Erinnerung oder die Kennung
     * der Untersuchung aus Sono; bei beiden müssen Patientennummer und Geburtsdatum passen. @return int erledigte Erinnerungen
     */
    private function kalenderMeldungen(int $jetzt): int {
        $n = 0;
        foreach (self::meldungsDateien(self::$kalender, 'json') as $f) {
            if (preg_match('/^recall-(link|bogen)-/', basename($f))) { if (@filemtime($f) < $jetzt - 86400) @unlink($f); continue; }      // eigene Anforderung, die niemand abgeholt hat
            $nr = @fileinode($f);
            $d = is_link($f) ? null : (self::meldungLesen($f)[1] ?? null);
            if ($d === null) { @unlink($f); continue; }
            $ok = ($d['was'] ?? '') === 'link' ? $this->linkMeldung($d) : $this->terminMeldung($d, $jetzt);
            if ($ok === null) { if ((int)($d['zeit'] ?? 0) < $jetzt - self::SONO_WARTEN) @unlink($f); continue; }                    // später noch einmal
            $n += (int)$ok;
            clearstatcache(true, $f);
            if (@fileinode($f) === $nr) @unlink($f);          // sonst hat der Kalender inzwischen etwas Neueres hingelegt (abgesagt): im nächsten Lauf
        }
        return $n;
    }

    private function linkMeldung(array $d): bool {
        $k = is_string($d['link'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $d['link']) ? $d['link'] : '';
        if ($k === '') return false;
        $a = is_string($d['adresse'] ?? null) && strlen($d['adresse']) <= 200 && preg_match('#^https://[A-Za-z0-9./:_?=&%\#-]+$#D', $d['adresse']) ? $d['adresse'] : '';
        $b = is_string($d['bogen'] ?? null) && strlen($d['bogen']) <= 200 && preg_match('#^https://[A-Za-z0-9./:_?=&%\#-]+$#D', $d['bogen']) ? $d['bogen'] : '';
        if ($b !== '') $this->tun("UPDATE posten SET bogen_url = ? WHERE termin_k = ? AND stand = 'warte'", [$b, $k]);
        // „1“ = es gibt keinen: Die Nachricht wartet nicht länger
        $this->tun($a !== '' ? "UPDATE posten SET termin_url = ? WHERE termin_k = ? AND stand = 'warte'" : "UPDATE posten SET termin_url = ?, termin_zeit = 1 WHERE termin_k = ? AND stand = 'warte'", [$a, $k]);
        return false;
    }

    /** Dem Kalender sagen, ob der Link zum Fragebogen wirklich in der Nachricht stand. Sonst schickt er ihn nach der Buchung selbst; das tut er auch, wenn diese Meldung fehlt. */
    private function bogenMelden(string $k, bool $mit, int $jetzt): void {
        if ($k !== '') Bereiche::hinlegen(self::$kalender . '/recall-bogen-' . $k . '.json', (string)json_encode(['format' => 1, 'kennung' => $k, 'mit' => $mit, 'zeit' => $jetzt]));
    }

    /** Steht statt des Links in bogen_url, sobald die Nachricht mit ihm verschickt ist. */
    private const BOGEN_DABEI = 'dabei';

    /** Diese Nachricht kam nicht an oder ging doch nicht hinaus: Dann hat der Patient auch den Fragebogen nicht. $spalte = kennung | marke */
    private function bogenFehlt(string $spalte, string $wert, int $jetzt): void {
        foreach ($this->alle("SELECT DISTINCT termin_k FROM posten WHERE $spalte = ? AND bogen_url <> ''", [$wert]) as $x) $this->bogenMelden((string)$x['termin_k'], false, $jetzt);
    }

    /** true = eine Erinnerung ist damit erledigt, null = später noch einmal. */
    private function terminMeldung(array $d, int $jetzt): ?bool {
        if (($d['warteliste'] ?? false) === true) return $this->wartelisteMeldung($d, $jetzt);
        $wo = null;
        if (is_string($d['link'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $d['link'])) $wo = ['termin_k = ?', [$d['link']]];
        elseif (is_string($d['nummer'] ?? null) && ($e = Verzeichnis::nachPatientennummer($d['nummer'])) && (string)$e['geburt'] === ($d['geburt'] ?? '')) {
            if (is_string($d['sono'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $d['sono'])) $wo = ['quelle = ? AND rid = CAST(? AS INTEGER)', [$d['sono'], $e['rid']]];
            elseif (is_int($d['posten'] ?? null)) $wo = ['id = CAST(? AS INTEGER) AND rid = CAST(? AS INTEGER)', [$d['posten'], $e['rid']]];
        }
        if ($wo === null) return false;
        $l = $this->alle('SELECT id, stand, wer, kennung, termin_ab FROM posten WHERE ' . $wo[0], $wo[1]);
        if (!$l) return isset($d['sono']) && ($d['stand'] ?? '') === 'vergeben' ? null : false;        // Sono meldet die Kontrolle erst mit dem Abschluss der Untersuchung
        $tag = self::istTag($d['tag'] ?? null) ? $d['tag'] : '';
        if (($d['stand'] ?? '') === 'verlegt') {                                                      // nur der Tag ist neu; was jemand zurückgenommen hat, bleibt offen
            if ($tag !== '') foreach ($l as $x) if ($x['stand'] === 'erledigt' && $x['wer'] === self::KALENDER && (int)$x['termin_ab'] === 0) $this->terminVerlegt((int)$x['id'], $tag);
            return false;
        }
        if (in_array('unterwegs', array_column($l, 'stand'), true)) { if (($d['stand'] ?? '') === 'vergeben') $this->zurueckholen($l, $jetzt); return null; }
        $n = 0;
        foreach ($l as $x) try {
            // Zwei Termine zu einer Erinnerung (einer über die Warteliste, termin_ab): Erst wenn beide weg sind, ist sie wieder offen
            if ($x['stand'] === 'erledigt' && $x['wer'] === self::KALENDER && (int)$x['termin_ab'] === (($d['stand'] ?? '') === 'vergeben' ? 1 : 2)) $this->tun('UPDATE posten SET termin_ab = 3 - termin_ab WHERE id = CAST(? AS INTEGER)', [$x['id']]);
            elseif (($d['stand'] ?? '') === 'vergeben' && $x['stand'] !== 'erledigt') { $this->schritt((int)$x['id'], 'erledigt', self::KALENDER, $tag); $n++; }
            elseif (($d['stand'] ?? '') === 'vergeben' && $tag !== '' && $x['wer'] === self::KALENDER && (int)$x['termin_ab'] === 0) $this->terminVerlegt((int)$x['id'], $tag);
            elseif (($d['stand'] ?? '') === 'abgesagt' && $x['stand'] === 'erledigt' && $x['wer'] === self::KALENDER) $this->schritt((int)$x['id'], 'offen', self::KALENDER);
        } catch (\InvalidArgumentException) { /* inzwischen steht dort etwas Neueres: Das gilt */ }
        return $n > 0;
    }

    /**
     * Ein Patient hat über die Warteliste des Kalenders einen Termin bekommen (Patientennummer, Geburtsdatum, Terminart und Tag). Abgehakt wird nur die eine offene Erinnerung, deren
     * Anlass genau diese Terminart hat – nie nach Ähnlichkeit der Namen. Hat ein Anlass keine Terminart oder passen mehrere, steht dort nur „hat Termin am …“ mit einem Klick zum Abhaken.
     * Verlegt der Patient, kommt dieselbe Kennung mit neuem Tag; abgesagt oder nicht erschienen: wieder offen, auch wenn jemand über den Hinweis abgehakt hat. true = von selbst abgehakt
     */
    private function wartelisteMeldung(array $d, int $jetzt): ?bool {
        $t = static fn(string $k): string => is_string($d[$k] ?? null) ? $d[$k] : '';
        [$k, $art, $tag] = [$t('kennung'), $t('art'), $t('tag')];
        $gilt = $t('stand') === 'vergeben' && preg_match('/^[a-z0-9-]{1,40}$/D', $art) && self::istTag($tag);
        $da = $this->alle('SELECT x.id, x.stand, x.termin_ab, a.terminart FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.termin_m = ?', [$k]);
        if ($gilt && $da && !array_diff(array_column($da, 'terminart'), ['', $art])) {               // nur der Tag ist neu; was jemand zurückgenommen hat, bleibt offen
            $this->tun('UPDATE posten SET termin_tag = ? WHERE termin_m = ?', [$tag, $k]);
            foreach ($da as $x) if ((int)$x['termin_ab'] === 1) $this->terminVerlegt((int)$x['id'], $tag);
            return false;
        }
        foreach ($da as $x) {
            if ($x['stand'] === 'erledigt' && (int)$x['termin_ab'] === 1) try { $this->schritt((int)$x['id'], 'offen', self::KALENDER); } catch (\InvalidArgumentException) { /* inzwischen steht dort etwas Neueres: Das gilt */ }
            $this->tun("UPDATE posten SET termin_m = '', termin_tag = '', termin_ab = 0 WHERE id = CAST(? AS INTEGER)", [$x['id']]);
        }
        $e = $gilt && $t('nummer') !== '' ? Verzeichnis::nachPatientennummer($t('nummer')) : null;
        if (!$e || $t('geburt') === '' || (string)$e['geburt'] !== $t('geburt')) return false;
        $je = [];                                                                                    // je Anlass und Untersuchung gilt der jüngste Eintrag
        foreach ($this->alle("SELECT x.id, x.anlass, x.zusatz, x.stand, x.kennung, x.faellig, a.vorlauf, a.terminart FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.rid = CAST(? AS INTEGER) AND a.terminart IN ('', ?)
            AND (x.stand IN ('offen', 'warte', 'unterwegs') OR (x.stand = 'gesendet' AND x.gesendet > CAST(? AS INTEGER))) ORDER BY x.id", [$e['rid'], $art, $jetzt - 366 * 86400]) as $x) $je[$x['anlass'] . '|' . $x['zusatz']] = $x;
        $bis = Zeiten::plus($tag, self::TERMIN_FRUEHER);
        $je = array_filter($je, static fn(array $x): bool => self::ab((string)$x['faellig'], (int)$x['vorlauf']) <= $bis);
        $passt = array_values(array_filter($je, static fn(array $x): bool => $x['terminart'] === $art));
        if (count($passt) === 1 && $passt[0]['stand'] === 'unterwegs') { $this->zurueckholen($passt, $jetzt); return null; }
        foreach ($je as $x) $this->tun('UPDATE posten SET termin_m = ?, termin_tag = ? WHERE id = CAST(? AS INTEGER)', [$k, $tag, $x['id']]);
        if (!$passt) $this->auchDieser((int)$e['rid'], $art, $k, $tag);
        if (count($passt) !== 1) return false;
        try { $this->schritt((int)$passt[0]['id'], 'termin', self::KALENDER); } catch (\InvalidArgumentException) { return false; }
        return true;
    }

    /**
     * Die Erinnerung ist schon wegen eines anderen Termins abgehakt, und jetzt kommt über die Warteliste noch einer dazu, meist ein früherer: Wird danach der andere abgesagt, bleibt sie erledigt.
     * termin_ab: 1 = nur wegen des Termins über die Warteliste, 2 = auch wegen eines anderen. Von zweien über die Warteliste zählt der letzte.
     */
    private function auchDieser(int $rid, string $art, string $k, string $tag): void {
        $je = [];
        foreach ($this->alle("SELECT x.id, x.anlass, x.zusatz FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.rid = CAST(? AS INTEGER) AND a.terminart = ? AND x.stand = 'erledigt' AND x.wer = ?
            AND (x.termin_ab = 0 OR x.termin_tag >= ?) ORDER BY x.id", [$rid, $art, self::KALENDER, Zeiten::heute()]) as $x) $je[$x['anlass'] . '|' . $x['zusatz']] = $x['id'];
        if (count($je) === 1) $this->tun('UPDATE posten SET termin_m = ?, termin_tag = ?, termin_ab = CASE termin_ab WHEN 0 THEN 2 ELSE termin_ab END WHERE id = CAST(? AS INTEGER)', [$k, $tag, reset($je)]);
    }

    /**
     * Nachricht zurückholen, die im Ausgang noch wartet: Der Auftrag wird umbenannt, damit ihn der Nachrichten-Dienst nicht mehr findet. Hatte er sie gerade in der Hand, meldet er kurz darauf
     * das Ergebnis, und es gilt wie immer. Sonst stehen ihre Erinnerungen nach ZURUECK_WARTEN wieder in der Warteliste (zurueckgeholteFreigeben). @param list<array> $posten
     */
    private function zurueckholen(array $posten, int $jetzt): void {
        foreach (array_unique(array_column(array_filter($posten, static fn(array $x): bool => $x['stand'] === 'unterwegs'), 'kennung')) as $kennung) {
            $basis = self::$ausgang . '/' . self::datei((string)$kennung);
            if (is_file($basis . '.json') && !is_file($basis . '.ergebnis') && @rename($basis . '.json', $basis . '.zurueck')) @touch($basis . '.zurueck', $jetzt);
        }
    }

    /** Zurückgeholte Nachrichten, die sicher nicht hinausgingen: zurück in die Warteliste. Vor den Meldungen des Kalenders, damit die passende Erinnerung erledigt ist, bevor es weitergeht. */
    private function zurueckgeholteFreigeben(int $jetzt): void {
        clearstatcache();
        foreach (@glob(self::$ausgang . '/*.zurueck') ?: [] as $f) {
            if ((int)@filemtime($f) > $jetzt - self::ZURUECK_WARTEN || is_file(substr($f, 0, -8) . '.ergebnis')) continue;
            foreach ($this->alle("SELECT DISTINCT kennung FROM posten WHERE stand = 'unterwegs'") as $x) if (self::datei((string)$x['kennung']) === basename($f, '.zurueck')) {
                $this->bogenFehlt('kennung', (string)$x['kennung'], $jetzt);
                $this->tun("UPDATE posten SET stand = 'erledigt', erledigt = CAST(? AS INTEGER) WHERE kennung = ? AND stand = 'unterwegs' AND hand = 2", [$jetzt, $x['kennung']]) || $this->tun("UPDATE posten SET stand = 'warte', kennung = '', marke = '', an = '', weg = '', uebergeben = 0 WHERE kennung = ? AND stand = 'unterwegs'", [$x['kennung']]);
            }
            @unlink($f);
        }
    }

    /** Der Recall wurde nie benutzt (praxisherz-recall): Niemand liest die Meldungen des Kalenders, nach einem Tag weg damit. */
    public static function reste(?int $jetzt = null): void {
        foreach (self::meldungsDateien(self::$kalender, 'json') as $f) if ((int)@filemtime($f) < ($jetzt ?? time()) - 86400) @unlink($f);
    }

    // ---- Vorschläge nach Alter und Geschlecht ------------------------------------------------------------------------------------

    /** Bedingung für v.patienten p zum Anlass $a: passt nach Alter und Geschlecht, ist weder verstorben noch „nicht mehr bei uns“ noch Vertretungspatient, stand dort noch nie und ist nicht ausgeblendet. @return array{string, list<mixed>} */
    private function passt(array $a, string $heute): array {
        $jahr = (int)substr($heute, 0, 4) - (int)$a['ab_alter'];
        $g = (string)$a['geschlecht'];
        return ["p.art = 'patient' AND p.geburt <> '' AND p.geburt <= ? AND p.einw_erinnerung <> 'nein' AND NOT " . Verzeichnis::OHNE_ANGEBOT . ($g !== '' ? ' AND p.geschlecht = ?' : '')
            . ' AND p.rid NOT IN (SELECT rid FROM posten WHERE anlass = CAST(? AS INTEGER)) AND p.rid NOT IN (SELECT rid FROM vorschlag_weg WHERE anlass = CAST(? AS INTEGER))',
            [sprintf('%04d', $jahr) . substr($heute, 4), ...($g !== '' ? [$g] : []), $a['id'], $a['id']]];
    }

    /** So viele Patienten passen zu diesem Anlass und standen dort noch nie. */
    public function vorschlagZahl(array $a, ?string $heute = null): int {
        if ((int)$a['ab_alter'] < 1 || !$this->verzeichnisDa()) return 0;
        [$wo, $w] = $this->passt($a, $heute ?? Zeiten::heute());
        return (int)$this->eins("SELECT COUNT(*) FROM v.patienten p WHERE $wo", $w);
    }

    /** Zum Durchsehen, wer Erinnerungen möchte zuerst. @return list<array{rid:int,nummer:string,vorname:string,nachname:string,geburt:string,einw_erinnerung:string}> */
    public function vorschlagListe(array $a, int $max = 50, ?string $heute = null): array {
        if ((int)$a['ab_alter'] < 1 || !$this->verzeichnisDa()) return [];
        [$wo, $w] = $this->passt($a, $heute ?? Zeiten::heute());
        return $this->alle("SELECT p.rid, p.nummer, p.vorname, p.nachname, p.geburt, p.einw_erinnerung FROM v.patienten p WHERE $wo ORDER BY p.einw_erinnerung <> 'ja', p.nachname COLLATE NOCASE, p.vorname COLLATE NOCASE, p.rid LIMIT " . $max, $w);
    }

    /** Anlässe, die nach Alter und Geschlecht zu diesem Patienten passen und bei ihm noch nie standen. @return list<int> */
    public function passtZu(int $rid, ?string $heute = null): array {
        $o = [];
        foreach ($this->verzeichnisDa() ? $this->anlaesse() : [] as $id => $a) if ((int)$a['ab_alter'] > 0) {
            [$wo, $w] = $this->passt($a, $heute ?? Zeiten::heute());
            if ($this->eins("SELECT 1 FROM v.patienten p WHERE p.rid = CAST(? AS INTEGER) AND $wo", [$rid, ...$w])) $o[] = (int)$id;
        }
        return $o;
    }

    /** Angehakte vormerken; wer inzwischen schon vorgemerkt ist (Doppelklick, zweiter Platz), bleibt, wie er ist. @param list<int> $rids @return int */
    public function vorschlagVormerken(int $anlass, array $rids, string $faellig, string $wer): int {
        if (!$rids) throw new \InvalidArgumentException('Bitte zuerst Patienten anhaken.');
        $faellig = self::datum($faellig);
        $a = $this->anlaesse()[$anlass] ?? throw new \InvalidArgumentException('Diesen Anlass gibt es nicht mehr.');
        if (!$this->verzeichnisDa()) return 0;
        [$wo, $w] = $this->passt($a, Zeiten::heute());
        return $this->sperre(function () use ($rids, $anlass, $faellig, $wer, $wo, $w): int {
            $n = 0;
            foreach ($rids as $rid) $n += $this->tun("INSERT OR IGNORE INTO posten (rid, anlass, faellig, wer, erstellt) SELECT p.rid, CAST(? AS INTEGER), ?, ?, CAST(? AS INTEGER) FROM v.patienten p WHERE p.rid = CAST(? AS INTEGER) AND $wo", [$anlass, $faellig, $wer, time(), (int)$rid, ...$w]);
            return $n;
        });
    }

    /** „Nicht vorschlagen“: für diesen Anlass nicht mehr zeigen, zum Beispiel weil die Untersuchung schon war. @param list<int> $rids */
    public function vorschlagWeg(int $anlass, array $rids): int {
        if (!$rids) throw new \InvalidArgumentException('Bitte zuerst Patienten anhaken.');
        return $this->sperre(function () use ($anlass, $rids): int { $n = 0; foreach ($rids as $rid) $n += $this->tun('INSERT OR IGNORE INTO vorschlag_weg (anlass, rid) VALUES (?, ?)', [$anlass, (int)$rid]); return $n; });
    }
}
