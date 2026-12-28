<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Arzt fällt aus“: Eine Person oder die ganze Praxis ist eine Zeit lang nicht da, ihre Termine sind abgesagt, und für neue Termine ist diese Zeit gesperrt. Ein Ausfall ist seine eigene Sperre:
 * „Früher zurück“ und „Länger weg“ ändern nur sein Ende, was jemand von Hand gesperrt hat, bleibt gesperrt. Warum jemand fehlt, wird nirgends gefragt und nirgends gespeichert.
 */
final class Ausfall {
    public const TAGE_MAX = 60;
    public const TERMINE_MAX = 300;
    /** So lange lässt sich alles zurücknehmen; genauso lange warten die Nachrichten. */
    private const RUECK = Absage::WARTEN;
    /** @var list<array<string,mixed>>|null laufende und gerade vergangene Ausfälle */
    private static ?array $alle = null;
    private static string $gilt = '';
    /** @var array<string,string> Ausfall → erster Termintag danach */
    private static array $danach = [];

    // ---- Sperre -----------------------------------------------------------------------------------------------------

    /** Einmal geladen; ändert jemand anders etwas an der Datenbank, wieder neu. @return list<array<string,mixed>> */
    private static function alle(): array {
        $jetzt = spl_object_id(Speicher::pdo()) . '.' . Speicher::zahl('PRAGMA data_version') . '.' . Zeit::heute();
        if (self::$alle === null || self::$gilt !== $jetzt) {
            self::$alle = Speicher::zeilen('SELECT * FROM ausfaelle WHERE bis > von AND bis > CAST(? AS INTEGER) ORDER BY von, id', [Zeit::jetzt() - Pflege::TAGE * 86400]);
            self::$gilt = $jetzt; self::$danach = [];
        }
        return self::$alle;
    }

    /** Alles Ändernde läuft hierüber: Danach gilt nichts Gemerktes mehr, auch wenn es scheiterte. */
    private static function schreiben(callable $tun): mixed { try { return Speicher::schreiben($tun); } finally { self::$alle = null; } }

    /**
     * Wer ist von … bis (Zeitpunkte) für neue Termine gesperrt? Nummern der Personen (ressourcen.id), 0 = ganze Praxis, [] = niemand. Einzige Stelle, an der Ausfälle freie Zeiten wegnehmen; alle
     * fragen sie über sperrt() und da(). @return list<int>
     */
    public static function trifft(int $beginn, int $ende): array {
        $o = [];
        foreach (self::alle() as $a) if ((int)$a['sperrt'] && $beginn < (int)$a['bis'] && $ende > (int)$a['von']) $o[(int)$a['ressource']] = (int)$a['ressource'];
        return array_values($o);
    }

    /** Gibt es in dieser Zeit wegen eines Ausfalls nichts Neues? $personen = wer sonst dafür da wäre, [] = es braucht niemanden Bestimmten. @param list<int> $personen */
    public static function sperrt(int $beginn, int $ende, array $personen): bool {
        $weg = self::trifft($beginn, $ende);
        return in_array(0, $weg, true) || ($personen && $weg && !array_diff($personen, $weg));
    }

    /** Wer von diesen Personen ist in der Zeit nicht ausgefallen? @param list<int> $personen @return list<int> */
    public static function da(int $beginn, int $ende, array $personen): array { return ($weg = self::trifft($beginn, $ende)) ? array_values(array_diff($personen, $weg)) : $personen; }

    /** Ausfälle an einem Tag, für Tagesliste und Druck (Tagesplan::tag, Feld ausfall). @return list<array{von:int, bis:int, person:int}> person 0 = ganze Praxis */
    public static function amTag(string $tag): array {
        [$von, $bis] = [(int)Zeit::punkt($tag, 0), (int)Zeit::punkt($tag, 1440)];
        $o = [];
        foreach (self::alle() as $a) if ((int)$a['von'] < $bis && (int)$a['bis'] > $von) $o[] = ['von' => (int)$a['von'] <= $von ? 0 : Zeit::minuteVon((int)$a['von']), 'bis' => (int)$a['bis'] >= $bis ? 1440 : Zeit::minuteVon((int)$a['bis']), 'person' => (int)$a['ressource']];
        return $o;
    }

    /**
     * Geht dieser Tag wegen eines Ausfalls davor schon jetzt online, statt erst zur eingestellten Zeit? Das gilt für den ersten Tag danach mit Terminzeiten: Wer abgesagt bekommt, soll gleich
     * eine neue Zeit wählen können. Anteil, Luft und Höchstzahl gelten weiter.
     */
    public static function freigegeben(string $tag): bool {
        foreach (self::alle() as $a) if ((int)$a['sperrt'] && self::tagDanach($a) === $tag) return true;
        return false;
    }

    /** Erster Tag nach diesem Ausfall, an dem es online Zeiten gibt, '' = keiner in Sicht. Fällt nur eine Person aus, zählt schon der nächste Tag, an dem jemand anders da ist. */
    private static function tagDanach(array $a): string {
        $schluessel = $a['id'] . '.' . $a['bis'];
        if (isset(self::$danach[$schluessel])) return self::$danach[$schluessel];
        self::$danach[$schluessel] = '';                                                             // während gerechnet wird
        $paket = Oeffnung::paket(\kal_modul());
        $ab = (int)$a['ressource'] ? (int)Zeit::punkt(Zeit::tagVon((int)$a['von']), 1440) : (int)$a['bis'];
        for ($i = 0, $tag = Zeit::tagVon($ab); $i <= Online::TAGE_MAX; $i++, $tag = Zeit::plus($tag, 1)) foreach (Online::arten() as $art) if (OnlineAngebot::mitZeit($art, $tag, $paket, $ab)) return self::$danach[$schluessel] = $tag;
        return '';
    }

    /** Für die Vorschau: Welcher Tag ginge gleich online, der es ohne den Ausfall noch nicht wäre? '' = keiner */
    public static function gehtOnline(array $paket, int $ressource, int $von, int $bis): string {
        $arten = Online::arten();
        if (!$arten || Online::halt() || !Online::ordnerDa()) return '';
        $ab = $ressource ? (int)Zeit::punkt(Zeit::tagVon($von), 1440) : $bis;
        for ($i = 0, $tag = Zeit::tagVon($ab); $i <= Online::TAGE_MAX; $i++, $tag = Zeit::plus($tag, 1)) foreach ($arten as $a) if (OnlineAngebot::mitZeit($a, $tag, $paket, $ab)) {
            // Bis dahin kommt die Online-Buchung nur, wenn nach dem Ausfall kein früherer Tag bleibt
            return OnlineAngebot::freigabe($a, $tag) > Zeit::jetzt() && ((int)$a['vorlauf_tage'] === 0 || Zeit::abstand(Zeit::heute(), $tag) <= (int)$a['vorlauf_tage']) ? $tag : '';
        }
        return '';
    }

    /** Für den Prüfwert der Tagesliste: ändert sich mit jedem Ausfall und jedem Schritt der Telefonliste. */
    public static function stand(): string {
        $z = Speicher::zeile("SELECT (SELECT COUNT(*) || '.' || COALESCE(SUM(fassung), 0) FROM ausfaelle) || '.' || (SELECT COUNT(*) || '.' || COALESCE(SUM(fassung), 0) FROM telefonliste) || '.' || (SELECT COUNT(*) || '.' || COALESCE(SUM(behalten), 0) || '.' || COUNT(neu) FROM ausfall_termine) AS s");
        return (string)$z['s'] === '0.0.0.0.0.0.0' ? '' : (string)$z['s'];
    }

    // ---- Aufrufe von Termine, Klaeren, Anliegen, Hinweise, Pflege -----------------------------------------------------

    /** Neuer Termin, gleich von wem vergeben oder gebucht (in der Schreibsperre von Termine::anlegen; auch beim Verlegen, dann steht termine.ersetzt): Wer abgesagt wurde und jetzt wieder einen hat, muss nicht mehr angerufen werden. */
    public static function neuerTermin(int $person, string $art, int $id): void {
        if (!Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine')) return;
        $ersetzt = (int)(Speicher::zeile('SELECT ersetzt FROM termine WHERE id = ?', [$id])['ersetzt'] ?? 0);
        // Der neue Termin wurde verlegt, oder der Patient hat über seinen Link gewählt
        if ($ersetzt && Speicher::tun('UPDATE ausfall_termine SET neu = ? WHERE neu = ? AND termin <> ?', [$id, $ersetzt, $id])) return;
        $z = $ersetzt ? Speicher::zeile('SELECT termin, ausfall, zeile FROM ausfall_termine WHERE termin = ? AND behalten = 0', [$ersetzt])
            : Speicher::zeile("SELECT x.termin, x.ausfall, x.zeile FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN termine n ON n.id = x.neu WHERE t.person = ? AND t.terminart = ? AND x.behalten = 0 AND t.stand = 'abgesagt' AND (x.neu IS NULL OR n.stand = 'abgesagt') ORDER BY t.beginn, t.id LIMIT 1", [$person, $art]);
        if (!$z) return;
        Speicher::tun('UPDATE ausfall_termine SET neu = ? WHERE termin = ?', [$id, $z['termin']]);
        if (!$ersetzt) {
            Speicher::tun("UPDATE termine SET link_hash = NULL, link_kennung = '' WHERE id = ?", [$z['termin']]);      // über den Link der Absage gäbe es sonst noch einen
            Mehrere::umziehen((int)$z['termin'], $id);                                               // in einer Reihe nimmt er dessen Platz ein, wie beim Verlegen
        }
        self::zeileFertig((int)$z['zeile'], 'termin');
    }

    /** Über den Terminlink aus der Absage gebucht (in der Schreibsperre, nach neuerTermin): Das Anliegen im Telefon zieht auf den neuen Termin um, wie beim eigenen Link. */
    public static function anliegenFolgt(int $neu): void {
        if ($alt = (int)(Speicher::zeile('SELECT termin FROM ausfall_termine WHERE neu = ?', [$neu])['termin'] ?? 0)) Speicher::tun('UPDATE vorgaenge SET termin = ? WHERE termin = ?', [$neu, $alt]);
    }

    /**
     * Ein eben vergebener neuer Termin wurde zurückgenommen (in der Schreibsperre): Der Patient ist wieder ohne. Seine Zeile steht wieder in der Telefonliste; wartete seine Absage nur noch auf
     * den Versand, geht sie jetzt doch hinaus.
     */
    public static function neuZurueck(int $id): void {
        foreach (Speicher::zeilen('SELECT termin, zeile, nachricht FROM ausfall_termine WHERE neu = ? AND (zeile IS NULL OR zeile NOT IN (SELECT id FROM telefonliste WHERE sagen = 1))', [$id]) as $z) {
            Speicher::tun('UPDATE ausfall_termine SET neu = NULL WHERE termin = ?', [$z['termin']]);
            if (Speicher::zahl('SELECT COUNT(*) FROM termine WHERE id = ? AND verbund IS NULL', [$z['termin']])) Mehrere::umziehen($id, (int)$z['termin']);
            if (Speicher::zahl("SELECT COUNT(*) FROM telefonliste WHERE id = ? AND stand = 'termin'", [(int)$z['zeile']])) Telefonliste::wiederOffen((int)$z['zeile']);
            Absage::doch((int)$z['nachricht']);
        }
    }

    /** Hat jeder Termin dieser Zeile einen neuen oder steht wieder, muss niemand mehr anrufen. */
    private static function zeileFertig(int $zeile, string $stand): void {
        if ($zeile && !Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine WHERE zeile = ? AND behalten = 0 AND neu IS NULL', [$zeile])) Speicher::tun("UPDATE telefonliste SET stand = ?, ruft_login = '', ruft_name = '', ruft_seit = 0, fassung = fassung + 1 WHERE id = ? AND stand = 'offen' AND sagen = 0", [$stand, $zeile]);
    }

    /** Abgesagter Termin zurückgeholt (in der Schreibsperre): Er bleibt trotz des Ausfalls stehen. */
    public static function behalten(int $id): void {
        $z = Speicher::zeile('SELECT zeile, nachricht FROM ausfall_termine WHERE termin = ?', [$id]);
        if ($z && (int)$z['nachricht']) Terminlink::absageEndet((int)$z['nachricht']);               // sonst hätte er bald zwei
        if ($z) { Speicher::tun('UPDATE ausfall_termine SET behalten = 1, neu = NULL WHERE termin = ?', [$id]); self::zeileFertig((int)$z['zeile'], 'abgeschlossen'); return; }
        $t = Speicher::zeile('SELECT beginn, ende FROM termine WHERE id = ?', [$id]);
        if ($t) foreach (self::laufende() as $a) if ((int)$t['beginn'] < $a['bis'] && (int)$t['ende'] > $a['von']) { self::merken($id, $a['id'], 1); return; }
    }

    private static function merken(int $termin, int $ausfall, int $behalten): void {
        Speicher::tun('INSERT INTO ausfall_termine(termin, ausfall, behalten) VALUES(?, ?, CAST(? AS INTEGER)) ON CONFLICT(termin) DO UPDATE SET ausfall = excluded.ausfall, behalten = excluded.behalten, nachricht = 0, zeile = NULL, neu = NULL', [$termin, $ausfall, $behalten]);
    }

    /** Termine in der Zeit eines Ausfalls, über die schon entschieden ist („Behalten“): Sie stehen nicht noch einmal unter „Termine klären“. @return list<int> */
    public static function geklaert(): array { return array_map('intval', array_column(Speicher::zeilen('SELECT termin FROM ausfall_termine WHERE behalten = 1'), 'termin')); }

    /** Termine, um die sich schon jemand über die Telefonliste kümmert: Sie stehen nicht noch einmal unter „Bitte klären“. @return list<int> */
    public static function inListe(): array { return array_map('intval', array_column(Speicher::zeilen("SELECT x.termin FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE l.stand = 'offen'"), 'termin')); }

    /** Hat die Praxis diesen Termin abgesagt, und die Telefonliste kümmert sich darum? Dann öffnet sich sein Anliegen im Telefon nicht wieder (Feld still der Standdatei). */
    public static function still(int $termin): bool {
        // Einzeln abgesagt (von = bis) und der Patient hat seine Nachricht: Es ist nichts zu klären, im Telefon steht wie immer „abgesagt von …“
        return Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine x JOIN ausfaelle a ON a.id = x.ausfall WHERE x.termin = ? AND x.behalten = 0 AND (a.bis > a.von OR x.zeile IS NOT NULL)', [$termin]) > 0;
    }

    /** Zeilen für Seitenleiste und Startseite, nie mit Patient. @return list<array<string,mixed>> */
    public static function hinweise(\PraxisherzModul $k, string $base): array {
        $z = Telefonliste::zahlen();
        $o = [];
        if ($z['offen']) $o[] = ['titel' => 'Bitte anrufen', 'text' => match (true) { $z['sagen'] === $z['offen'] => $z['offen'] === 1 ? 'Ein Patient weiß noch nichts von seiner neuen Zeit.' : $z['offen'] . ' Patienten wissen noch nichts von ihrer neuen Zeit.', $z['sagen'] > 0 => $z['offen'] . ' Patienten wissen noch nicht Bescheid.', $z['offen'] === 1 => 'Ein Patient weiß noch nichts von seiner Absage.', default => $z['offen'] . ' Patienten wissen noch nichts von ihrer Absage.' }, 'marke' => 'anrufen', 'stufe' => $z['heute'] ? 'err' : 'warn', 'zahl' => $z['offen'], 'link' => $base . '/telefonliste'];
        if ($n = count(self::stehtNoch())) $o[] = ['titel' => 'Termine stehen noch', 'text' => ($n === 1 ? 'Ein Termin steht' : $n . ' Termine stehen') . ' in einer Zeit, in der niemand da ist.', 'marke' => 'klären', 'stufe' => 'err', 'zahl' => $n, 'link' => $base . '/telefonliste'];
        return $o;
    }

    /**
     * Alte Ausfälle löschen (stündliche Pflege, in der Schreibsperre, bevor Termine und Nachrichten gelöscht werden). Ein Ausfall geht mit seinem letzten Termin, sonst 14 Tage nach seinem Ende: Er
     * sagt, wann jemand fehlte. @param string $termine SELECT der Termine, die gleich gelöscht werden @param list<mixed> $w
     */
    public static function loeschen(string $termine, array $w): void {
        $ids = json_encode(array_map('intval', array_column(Speicher::zeilen($termine, $w), 'id')));      // jetzt: Mit den Zeilen hier ändert sich auch, was $termine findet
        $grenze = Zeit::jetzt() - Pflege::TAGE * 86400;
        Speicher::tun('UPDATE ausfall_termine SET neu = NULL, behalten = 1 WHERE neu IN (SELECT value FROM json_each(?))', [$ids]);
        Speicher::tun('DELETE FROM ausfall_termine WHERE termin IN (SELECT value FROM json_each(?))', [$ids]);
        Speicher::tun('DELETE FROM telefonliste WHERE id NOT IN (SELECT zeile FROM ausfall_termine WHERE zeile IS NOT NULL)');
        Speicher::tun('DELETE FROM ausfaelle WHERE bis < CAST(? AS INTEGER) AND id NOT IN (SELECT ausfall FROM ausfall_termine) AND id NOT IN (SELECT ausfall FROM telefonliste)', [Zeit::jetzt()]);
        // Spätestens 14 Tage nach seinem Ende geht auch, was noch an künftigen Terminen hing
        Speicher::tun('DELETE FROM ausfall_termine WHERE ausfall IN (SELECT id FROM ausfaelle WHERE bis > von AND bis < CAST(? AS INTEGER)) AND termin NOT IN (SELECT x.termin FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile)', [$grenze]);
        Speicher::tun("DELETE FROM einstellungen WHERE name LIKE 'ausfall_rueck.%' AND CAST(json_extract(wert, '$.zeit') AS INTEGER) < CAST(? AS INTEGER)", [Zeit::jetzt() - 3600]);
        self::$alle = null;
    }

    // ---- Zeitraum und Vorschau ----------------------------------------------------------------------------------------

    /** Laufende und kommende Ausfälle. @return list<array{id:int, ressource:int, von:int, bis:int, sperrt:bool, weiter:string, vertretung:string, wer:string, zeit:int}> */
    public static function laufende(): array {
        return array_values(array_map(static fn(array $a): array => ['id' => (int)$a['id'], 'ressource' => (int)$a['ressource'], 'von' => (int)$a['von'], 'bis' => (int)$a['bis'], 'sperrt' => (int)$a['sperrt'] === 1, 'weiter' => (string)$a['weiter'], 'vertretung' => (string)$a['vertretung'], 'wer' => (string)$a['wer'], 'zeit' => (int)$a['zeit']],
            array_filter(self::alle(), static fn(array $a): bool => (int)$a['bis'] > Zeit::jetzt())));
    }

    /** @return array{id:int, ressource:int, von:int, bis:int, sperrt:bool, weiter:string, vertretung:string, wer:string, zeit:int} */
    public static function einer(int $id): array { foreach (self::laufende() as $a) if ($a['id'] === $id) return $a; throw new \InvalidArgumentException('Das ist schon vorbei oder wurde zurückgenommen.'); }

    /** „Mi 13.01.“ oder „Mi 13.01., 12:00“: bis einschließlich */
    public static function bisText(int $bis): string { return Zeit::minuteVon($bis) === 0 ? Zeit::kurz(Zeit::tagVon($bis - 1)) : Zeit::kurz(Zeit::tagVon($bis)) . ', ' . Zeit::uhrVon($bis); }
    public static function vonText(int $von): string { return Zeit::kurz(Zeit::tagVon($von)) . (Zeit::minuteVon($von) === 0 ? '' : ', ab ' . Zeit::uhrVon($von)); }

    /** „Dr. Muster ist bis Mi 13.01. nicht da.“ @param array{ressource:int, von:int, bis:int} $a */
    public static function satz(array $a): string {
        $name = $a['ressource'] ? Ressourcen::namen([$a['ressource']])[0] ?? '' : '';
        $wann = $a['von'] > Zeit::jetzt() ? (Zeit::tagVon($a['von']) === Zeit::tagVon($a['bis'] - 1) && Zeit::minuteVon($a['von']) === 0 && Zeit::minuteVon($a['bis']) === 0 ? 'am ' . Zeit::kurz(Zeit::tagVon($a['von'])) : 'von ' . self::vonText($a['von']) . ' bis ' . self::bisText($a['bis'])) : 'bis ' . self::bisText($a['bis']);
        if ($a['von'] <= Zeit::jetzt() && $a['bis'] === (int)Zeit::punkt(Zeit::heute(), 1440)) return $name !== '' ? $name . ' ist heute nicht mehr da.' : 'Ganze Praxis: heute keine Termine mehr.';
        return $name !== '' ? $name . ' ist ' . $wann . ' nicht da.' : 'Ganze Praxis: ' . $wann . ' keine Termine.';
    }

    /**
     * Zeitraum aus der Adresse oder dem Formular: wann = heute | morgen | freitag | tag | eigen; bei „tag“ gilt der Tag in „von“, bei „eigen“ von_tag, von_uhr, bis_tag, bis_uhr (leere Uhrzeit = ganzer Tag).
     * @return array{wann:string, von:int, bis:int, fehler:string}
     */
    public static function zeitraum(\PraxisherzModul $k, array $in, int $ab = 0): array {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? trim($in[$n]) : '';
        $heute = Zeit::heute(); $jetzt = intdiv(Zeit::jetzt(), 60) * 60;
        $tag = Zeit::tag($f('von')) ?? $heute;
        $wann = in_array($f('wann'), ['heute', 'morgen', 'freitag', 'tag', 'eigen'], true) ? $f('wann') : ($ab ? 'morgen' : ($tag > $heute ? 'tag' : 'heute'));
        $letzter = $ab ? Zeit::tagVon($ab - 1) : $heute;                                             // „Länger weg“ rechnet vom bisherigen Ende
        $ganz = static fn(string $von, string $bis): array => [(int)Zeit::punkt($von, 0), (int)Zeit::punkt($bis, 1440)];
        $fehler = '';
        if ($wann === 'heute') [$von, $bis] = [$jetzt, (int)Zeit::punkt($heute, 1440)];
        elseif ($wann === 'morgen') [$von, $bis] = $ganz($m = self::morgen($k, $letzter), $m);
        elseif ($wann === 'freitag') [$von, $bis] = [$jetzt, (int)Zeit::punkt(self::freitag($letzter) ?: $heute, 1440)];
        elseif ($wann === 'tag') [$von, $bis] = $ganz(max($tag, $heute), max($tag, $heute));
        else {
            $punkt = static function (string $t, string $u, int $sonst) use (&$fehler): int {
                if (($d = Zeit::tag($t)) === null) { $fehler = 'Bitte Anfang und Ende angeben.'; return 0; }
                if ($u === '') return (int)Zeit::punkt($d, $sonst);
                if (!preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/D', $u, $m)) { $fehler = 'Uhrzeit bitte wie 10:20 eintragen.'; return 0; }
                return Zeit::punkt($d, $min = (int)$m[1] * 60 + (int)$m[2]) ?? (int)Zeit::punkt($d, $min + 60);
            };
            $von = $punkt($f('von_tag'), $f('von_uhr'), 0); $bis = $punkt($f('bis_tag'), $f('bis_uhr'), 1440);
        }
        if ($ab) $von = $ab;                                                                         // „Länger weg“: Der Anfang steht fest
        $von = max($von, $jetzt);
        if ($fehler === '' && $bis <= $von) $fehler = $ab ? 'Bitte ein späteres Ende wählen.' : 'Das Ende muss nach dem Anfang liegen.';
        if ($fehler === '' && $bis - $von > self::TAGE_MAX * 86400 + 7200) $fehler = 'Höchstens ' . self::TAGE_MAX . ' Tage. Bitte in zwei Schritten eintragen.';
        return ['wann' => $wann, 'von' => $von, 'bis' => $bis, 'fehler' => $fehler];
    }

    /** Nächster Tag nach diesem mit Terminzeiten oder Terminen, sonst einfach der nächste */
    public static function morgen(\PraxisherzModul $k, string $nach = ''): string { $nach = max($nach, Zeit::heute()); return Tagesplan::naechsterTag($k, $nach) ?? Zeit::plus($nach, 1); }
    /** Freitag der Woche dieses Tages, am Wochenende der nächste; '' = es ist schon Freitag */
    public static function freitag(string $tag = ''): string { $tag = max($tag, Zeit::heute()); $w = Zeit::wochentag($tag); return $w === 5 ? '' : Zeit::plus($tag, $w < 5 ? 5 - $w : 12 - $w); }

    /**
     * Offene Termine in dieser Zeit. genau = sie gehören der Person (oder es geht um die ganze Praxis), unklar = eingeschoben und keiner Person zugeordnet, da = so viele sind schon da oder müssten es sein.
     * @return array{genau:list<int>, unklar:list<int>, da:int}
     */
    public static function termine(int $ressource, int $von, int $bis): array {
        $o = ['genau' => [], 'unklar' => [], 'da' => 0]; $wer = [];
        // Gehört eine Terminart nur zu einem Arbeitsplatz, trifft sie der Ausfall einer Person nicht: Ob dort noch jemand ist, sagt der Dienstplan
        $ohne = $ressource ? array_column(Speicher::zeilen('SELECT terminart FROM bedarf GROUP BY terminart HAVING MIN(gruppe) > 1'), 'terminart') : [];
        foreach (Speicher::zeilen("SELECT id, terminart, tag, beginn, stand FROM termine WHERE stand IN ('vorgemerkt', 'gebucht', 'da') AND beginn < CAST(? AS INTEGER) AND ende > CAST(? AS INTEGER) ORDER BY beginn, id", [$bis, $von]) as $t) {
            $id = (int)$t['id'];
            if (in_array($t['terminart'], $ohne, true)) continue;
            $bei = $ressource ? ($wer[$t['tag']] ??= Ressourcen::jeTermin((string)$t['tag']))[$id]['id'] ?? 0 : 0;
            if ($ressource && $bei !== $ressource && $bei !== 0) continue;
            if ($t['stand'] === 'da' || (int)$t['beginn'] <= Zeit::jetzt()) { if ($bei === $ressource) $o['da']++; continue; }
            $o[$bei === $ressource ? 'genau' : 'unklar'][] = $id;
        }
        return $o;
    }

    /** Wer hat in dieser Zeit Termine? @return array<int, int> Person → Zahl */
    public static function personen(int $von, int $bis): array {
        $o = [];
        foreach (Speicher::zeilen("SELECT z.ressource, COUNT(DISTINCT t.id) AS n FROM termine t JOIN zellen z ON z.termin = t.id JOIN ressourcen r ON r.id = z.ressource WHERE r.art IN ('praxis', 'person') AND t.stand IN ('vorgemerkt', 'gebucht') AND t.beginn < CAST(? AS INTEGER) AND t.ende > CAST(? AS INTEGER) GROUP BY z.ressource ORDER BY z.ressource", [$bis, $von]) as $z) $o[(int)$z['ressource']] = (int)$z['n'];
        return $o;
    }

    /** Wer ist an diesen Tagen laut Modul Personal nicht da? Nummer der Person, 0 = niemand oder nicht eindeutig */
    public static function lautPersonal(int $von, int $bis): int {
        $o = [];
        for ($tag = Zeit::tagVon($von), $i = 0; $tag <= Zeit::tagVon($bis - 1) && $i <= self::TAGE_MAX; $tag = Zeit::plus($tag, 1), $i++) foreach (Ressourcen::weg(array_keys(Ressourcen::personen()), $tag) as $id => $_) $o[$id] = $id;
        return count($o) === 1 ? (int)reset($o) : 0;
    }

    /**
     * Alles für die Seite, schreibt nichts. $in: Zeitraum (siehe zeitraum()), wer (Nummer, 0 = ganze Praxis), weiter, vertretung, laenger = Nummer des Ausfalls, der länger dauert.
     * @return array<string,mixed>
     */
    public static function vorschau(\PraxisherzModul $k, array $in): array {
        $paket = Oeffnung::paket($k);
        $alt = is_string($in['laenger'] ?? null) && ctype_digit($in['laenger']) ? self::einer((int)$in['laenger']) : null;
        $z = self::zeitraum($k, $in, $alt['bis'] ?? 0);
        $o = $z + ['laenger' => $alt['id'] ?? 0, 'alt' => $alt, 'wahl' => [], 'laut' => 0, 'wer' => $alt['ressource'] ?? null, 'termine' => [], 'da' => 0, 'schon' => null, 'online' => '', 'knapp' => 0, 'praxen' => Absage::praxen($paket)];
        $leute = Ressourcen::personen();
        if (!$alt && $z['fehler'] === '') {
            $mit = self::personen($z['von'], $z['bis']);
            if (count($leute) > 1) {
                $o['laut'] = self::lautPersonal($z['von'], $z['bis']);
                $o['wahl'] = array_intersect_key($leute, $mit + ($o['laut'] ? [$o['laut'] => 1] : []));
                if (count($o['wahl']) < 2 && !$o['laut'] && !isset($in['wer'])) $o['wahl'] = [];
                $w = is_string($in['wer'] ?? null) && ctype_digit($in['wer']) ? (int)$in['wer'] : null;
                $o['wer'] = $w !== null && ($w === 0 || isset($leute[$w])) ? $w : ($o['laut'] ?: (count($mit) === 1 ? (int)array_key_first($mit) : ($mit ? null : 0)));
                if ($o['wer'] && !isset($o['wahl'][$o['wer']])) $o['wahl'][$o['wer']] = $leute[$o['wer']];
            } else $o['wer'] = 0;
            if ($o['wer'] !== null) foreach (self::laufende() as $a) if ($a['ressource'] === $o['wer'] && $a['von'] < $z['bis'] && $a['bis'] > $z['von']) $o['schon'] = $a;
        }
        $o['vertretung'] = isset($o['praxen'][$in['vertretung'] ?? '']) ? $in['vertretung'] : ($alt && isset($o['praxen'][$alt['vertretung']]) ? $alt['vertretung'] : ($z['fehler'] === '' ? Absage::vertretungAm($paket, Zeit::tagVon($z['von'])) : ''));
        $o['weiter'] = isset(Absage::WEITER[$in['weiter'] ?? '']) ? $in['weiter'] : ($alt['weiter'] ?? 'link');
        if ($o['weiter'] === 'vertretung' && !$o['praxen']) $o['weiter'] = 'link';
        if ($o['weiter'] === 'vertretung' && $o['vertretung'] === '') $o['vertretung'] = (string)array_key_first($o['praxen']);
        if ($z['fehler'] !== '' || $o['wer'] === null || $o['schon']) return $o;
        $t = self::termine($o['wer'], $z['von'], $z['bis']);
        $o['da'] = $t['da'];
        // Beim Verlängern steht nicht noch einmal da, was schon entschieden ist
        $fest = $alt ? self::geklaert() : [];
        $ids = array_values(array_diff([...$t['genau'], ...$t['unklar']], $fest));
        if (count($ids) > self::TERMINE_MAX) { $o['fehler'] = 'Das sind mehr als ' . self::TERMINE_MAX . ' Termine. Bitte in zwei Schritten eintragen.'; return $o; }
        foreach ($ids as $id) if ($x = Termine::eins($k, $id)) $o['termine'][] = ['unklar' => in_array($id, $t['unklar'], true), 'weg' => Absage::weg($k, $x), 'link' => Absage::mitLink($k, $x)] + $x;
        usort($o['termine'], static fn(array $a, array $b): int => [$a['beginn'], $a['id']] <=> [$b['beginn'], $b['id']]);
        foreach (Absage::einWeg($o['termine'], array_map(static fn(array $t): array => $t['weg'], $o['termine'])) as $i => $w) $o['termine'][$i]['weg'] = $w;
        $l = Absage::terminlinks($k, array_values(array_map(static fn(array $t): array => ['termin' => $t, 'weg' => $t['weg']], array_filter($o['termine'], static fn(array $t): bool => !$t['unklar']))), self::linkAb($z['bis']));
        foreach ($o['termine'] as $i => $t) if (isset($l['links'][$t['id']])) $o['termine'][$i] = ['link' => true, 'terminlink' => true] + $t;
        $o['knapp'] = $l['knapp'];
        $o['online'] = $o['termine'] ? self::gehtOnline($paket, $o['wer'], $z['von'], $z['bis']) : '';
        return $o;
    }

    /** Ab diesem Tag zählen freie Zeiten für die Terminlinks: der erste ganze Tag nach dem Ausfall */
    private static function linkAb(int $bis): string { return Zeit::minuteVon($bis) === 0 ? Zeit::tagVon($bis) : Zeit::plus(Zeit::tagVon($bis), 1); }

    // ---- Eintragen, zurücknehmen ----------------------------------------------------------------------------------------

    /**
     * Sperren, absagen, Telefonliste und Nachrichten vormerken: alles in einem Schritt oder gar nichts. Abgesagt wird nur, was gezeigt wurde ($gezeigt), angekreuzt ist ($ids) und noch steht.
     * $marke = einmalige Kennung des Formulars: Der zweite Klick zeigt nur das Ergebnis. $laenger = Nummer des Ausfalls, der länger dauert (dann gilt nur $bis).
     * @param list<int> $gezeigt @param list<int> $ids @return array{id:int, neu:bool, abgesagt:int, geaendert:int, anrufen:int}
     */
    public static function eintragen(\PraxisherzModul $k, string $marke, int $ressource, int $von, int $bis, bool $sperren, string $weiter, string $vertretung, array $gezeigt, array $ids, string $wer, int $laenger = 0): array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $marke)) throw new \InvalidArgumentException('Bitte die Seite neu laden.');
        if (!isset(Absage::WEITER[$weiter])) throw new \InvalidArgumentException('Bitte wählen, was in der Nachricht steht.');
        $praxen = Absage::praxen(Oeffnung::paket($k));
        if ($weiter === 'vertretung' && !isset($praxen[$vertretung])) throw new \InvalidArgumentException('Diese Vertretung gibt es nicht mehr. Bitte neu wählen.');
        if (count($gezeigt) > self::TERMINE_MAX || $bis - $von > self::TAGE_MAX * 86400 + 7200) throw new \InvalidArgumentException('Bitte in zwei Schritten eintragen.');
        if ($ressource && !isset(Ressourcen::personen()[$ressource])) throw new \InvalidArgumentException('Diese Person gibt es nicht mehr. Bitte neu wählen.');
        // Wer welche Nachricht bekommt, vor der Schreibsperre: Das Verzeichnis gehört der Basis
        $wege = $frage = [];
        $termine = [];
        foreach (array_intersect($gezeigt, $ids) as $id) if ($t = Termine::eins($k, $id)) { $termine[$id] = $t; $wege[$id] = Absage::weg($k, $t); }
        $wege = Absage::einWeg($termine, $wege);
        foreach ($termine as $id => $t) if (Absage::weiterFuer($t, $weiter) === 'link') $frage[] = ['termin' => $t, 'weg' => $wege[$id]];
        $links = Absage::terminlinks($k, $frage, self::linkAb($bis))['links'];
        $e = self::schreiben(static function () use ($links, $k, $marke, $ressource, $von, $bis, $sperren, $weiter, $vertretung, $gezeigt, $wege, $wer, $laenger): array {
            $jetzt = Zeit::jetzt();
            $da = Speicher::zeile("SELECT id FROM ausfaelle WHERE marke = ? OR id = (SELECT CAST(substr(name, 15) AS INTEGER) FROM einstellungen WHERE name LIKE 'ausfall_rueck.%' AND json_extract(wert, '$.marke') = ?)", [$marke, $marke]);
            if ($da) return ['id' => (int)$da['id'], 'neu' => false, 'abgesagt' => 0, 'geaendert' => 0, 'anrufen' => 0];
            if ($bis <= $jetzt || $bis <= $von) throw new \InvalidArgumentException('Diese Zeit ist schon vorbei.');
            self::$alle = null;
            if ($laenger) {
                $a = self::einer($laenger);
                if ($bis < $a['bis']) throw new \InvalidArgumentException('Bitte ein späteres Ende wählen.');
                $ausfall = $laenger; $altBis = $a['bis'];
                Speicher::tun('UPDATE ausfaelle SET bis = CAST(? AS INTEGER), weiter = ?, vertretung = ?, geaendert = ?, fassung = fassung + 1 WHERE id = ?', [$bis, $weiter, $vertretung, $jetzt, $ausfall]);
            } else {
                foreach (self::laufende() as $a) if ($a['ressource'] === $ressource && $a['von'] < $bis && $a['bis'] > $von) throw new \InvalidArgumentException(self::satz($a) . ' Das ist schon eingetragen.');
                Speicher::tun('INSERT INTO ausfaelle(marke, ressource, von, bis, sperrt, weiter, vertretung, wer, zeit, geaendert) VALUES(?, CAST(? AS INTEGER), CAST(? AS INTEGER), CAST(? AS INTEGER), CAST(? AS INTEGER), ?, ?, ?, ?, ?)', [$marke, $ressource, $von, $bis, (int)$sperren, $weiter, $weiter === 'vertretung' ? $vertretung : '', mb_substr($wer, 0, 120), $jetzt, $jetzt]);
                $ausfall = (int)Speicher::pdo()->lastInsertId(); $altBis = 0;
            }
            self::$alle = null;
            $liste = []; $behalten = []; $geaendert = 0;
            foreach ($gezeigt as $id) {
                $t = Speicher::zeile('SELECT id, stand, beginn, ende, person FROM termine WHERE id = ?', [$id]);
                if (!$t || !in_array($t['stand'], ['vorgemerkt', 'gebucht'], true) || (int)$t['beginn'] <= $jetzt || (int)$t['beginn'] >= $bis || $t['person'] === null) { $geaendert++; continue; }
                if (!isset($wege[$id])) { self::merken($id, $ausfall, 1); $behalten[] = $id; continue; }
                Termine::absagen($k, $id, $wer);
                self::merken($id, $ausfall, 0);
                $liste[] = ['termin' => (array)Termine::eins($k, $id), 'person' => (int)$t['person'], 'weg' => $wege[$id]];
            }
            Absage::vormerken($k, $ausfall, $liste, $weiter, $wer, $links);
            Speicher::setzen('ausfall_rueck.' . $ausfall, (string)json_encode(['marke' => $marke, 'zeit' => $jetzt, 'bis' => $altBis, 'termine' => array_map(static fn(array $x): int => $x['termin']['id'], $liste), 'behalten' => $behalten]));
            if (!$ressource && Zeit::tagVon($von) === Zeit::heute() && Verzug::heute()) Speicher::tun("UPDATE tage SET verzug = 0, verzug_seit = 0, verzug_wer = '' WHERE tag = ?", [Zeit::heute()]);
            // Die Zeiten des ersten Termintags danach sollen auf der Homepage stehen, bevor die Nachrichten hinausgehen
            Speicher::setzen('online_sammel', '0');
            return ['id' => $ausfall, 'neu' => true, 'abgesagt' => count($liste), 'geaendert' => $geaendert, 'anrufen' => Telefonliste::zahlen($ausfall)['offen']];
        });
        return $e;
    }

    /**
     * Diese Termine absagen, ohne eine Zeit zu sperren („Termine klären“): derselbe Weg wie eintragen(), ein Schritt, drei Minuten rückgängig. Was inzwischen nicht mehr offen ist, bleibt, wie es ist.
     * $marke = einmalige Kennung des Formulars. @param list<int> $ids @return array{id:int, neu:bool, abgesagt:int} id 0 = nichts geschehen
     */
    public static function absagen(\PraxisherzModul $k, string $marke, array $ids, string $wer): array {
        if (!preg_match('/^[0-9a-f]{32}$/D', $marke)) throw new \InvalidArgumentException('Bitte die Seite neu laden.');
        if (count($ids) > self::TERMINE_MAX) throw new \InvalidArgumentException('Das sind mehr als ' . self::TERMINE_MAX . ' Termine. Bitte in zwei Schritten.');
        $termine = $wege = $frage = [];
        foreach ($ids as $id) if ($t = Termine::eins($k, $id)) { $termine[$id] = $t; $wege[$id] = Absage::weg($k, $t); }
        $wege = Absage::einWeg($termine, $wege);
        foreach ($termine as $id => $t) $frage[] = ['termin' => $t, 'weg' => $wege[$id]];
        $links = Absage::terminlinks($k, $frage)['links'];
        return self::schreiben(static function () use ($k, $marke, $ids, $wege, $links, $wer): array {
            $jetzt = Zeit::jetzt();
            if ($da = Speicher::zeile('SELECT id FROM ausfaelle WHERE marke = ?', [$marke])) return ['id' => (int)$da['id'], 'neu' => false, 'abgesagt' => 0];
            $offen = [];
            foreach ($ids as $id) if (isset($wege[$id]) && ($t = Speicher::zeile("SELECT id, beginn, person FROM termine WHERE id = ? AND stand IN ('vorgemerkt', 'gebucht') AND beginn > CAST(? AS INTEGER) AND person IS NOT NULL", [$id, $jetzt]))) $offen[] = $t;
            if (!$offen) return ['id' => 0, 'neu' => true, 'abgesagt' => 0];
            $von = min(array_map(static fn(array $t): int => (int)$t['beginn'], $offen));
            Speicher::tun("INSERT INTO ausfaelle(marke, ressource, von, bis, sperrt, weiter, wer, zeit, geaendert) VALUES(?, 0, CAST(? AS INTEGER), CAST(? AS INTEGER), 0, 'link', ?, ?, ?)", [$marke, $von, $von, mb_substr($wer, 0, 120), $jetzt, $jetzt]);
            $ausfall = (int)Speicher::pdo()->lastInsertId();
            $liste = [];
            foreach ($offen as $t) {
                $id = (int)$t['id'];
                Termine::absagen($k, $id, $wer);
                self::merken($id, $ausfall, 0);
                $liste[] = ['termin' => (array)Termine::eins($k, $id), 'person' => (int)$t['person'], 'weg' => $wege[$id]];
            }
            Absage::vormerken($k, $ausfall, $liste, 'link', $wer, $links);
            Speicher::setzen('ausfall_rueck.' . $ausfall, (string)json_encode(['marke' => $marke, 'zeit' => $jetzt, 'bis' => 0, 'einzeln' => true, 'termine' => array_map(static fn(array $t): int => (int)$t['id'], $offen), 'behalten' => []]));
            Speicher::setzen('online_sammel', '0');
            return ['id' => $ausfall, 'neu' => true, 'abgesagt' => count($liste)];
        });
    }

    /** Verlegt, aber der Patient bekommt keine Nachricht: „Neue Zeit sagen“ in der Telefonliste (in der Schreibsperre, nach Termine::verlegen). @return int Nummer der Zeile */
    public static function sagen(int $alt, int $neu, string $grund, string $wer): int {
        $t = (array)Speicher::zeile('SELECT person, MIN(beginn) AS b FROM termine WHERE id IN (CAST(? AS INTEGER), CAST(? AS INTEGER))', [$alt, $neu]);
        Speicher::tun("INSERT INTO ausfaelle(marke, ressource, von, bis, sperrt, weiter, wer, zeit, geaendert) VALUES(?, 0, CAST(? AS INTEGER), CAST(? AS INTEGER), 0, 'wir', ?, ?, ?)", [bin2hex(random_bytes(16)), $t['b'], $t['b'], mb_substr($wer, 0, 120), Zeit::jetzt(), Zeit::jetzt()]);
        $ausfall = (int)Speicher::pdo()->lastInsertId();
        self::merken($alt, $ausfall, 0);
        return Telefonliste::sagen($ausfall, (int)$t['person'], $alt, $neu, (int)$t['b'], $grund);
    }

    /**
     * „Neue Zeit sagen“ gilt nicht mehr, weil die Verlegung zurückgenommen wird (in der Schreibsperre, vor Termine::verlegenZurueck). Nur die Zeile dieses Schritts verschwindet; $mit = Zeile eines früheren
     * Schritts, die nur mit umzog: Sie bleibt, dann wieder mit der Zeit davor. false = der Patient weiß es schon, oder jemand ruft gerade an.
     */
    public static function sagenZurueck(int $neu, int $mit = 0): bool {
        foreach (Speicher::zeilen('SELECT x.termin, x.ausfall, l.id, l.stand, l.ruft_login, l.ruft_seit FROM ausfall_termine x JOIN telefonliste l ON l.id = x.zeile WHERE x.neu = ? AND l.sagen = 1 AND (l.id = CAST(? AS INTEGER) OR x.termin = (SELECT ersetzt FROM termine WHERE id = ?))', [$neu, $mit, $neu]) as $z) {
            if ($z['stand'] !== 'offen' || ($z['ruft_login'] !== '' && (int)$z['ruft_seit'] > Zeit::jetzt() - Telefonliste::RUFT)) return false;
            if ((int)$z['id'] === $mit) continue;
            self::loesen((int)$z['termin']);
            Speicher::tun('DELETE FROM ausfaelle WHERE id = ? AND id NOT IN (SELECT ausfall FROM ausfall_termine) AND id NOT IN (SELECT ausfall FROM telefonliste)', [$z['ausfall']]);
        }
        return true;
    }

    /** Was sich gerade noch zurücknehmen lässt, das letzte zuerst. @return array{id:int, rest:int, laenger:bool, zahl:int, wartet:int, einzeln:bool}|null */
    public static function rueck(): ?array { return self::ruecks()[0] ?? null; }

    /** Alles, was sich gerade noch zurücknehmen lässt, höchstens fünf Schritte. einzeln = aus „Termine klären“, ohne Sperre. @return list<array{id:int, rest:int, laenger:bool, zahl:int, wartet:int, einzeln:bool}> */
    public static function ruecks(): array {
        $o = [];
        foreach (Speicher::zeilen("SELECT CAST(substr(name, 15) AS INTEGER) AS id, wert FROM einstellungen WHERE name LIKE 'ausfall_rueck.%' ORDER BY json_extract(wert, '$.zeit') DESC, id DESC") as $z) {
            $d = (array)json_decode((string)$z['wert'], true); $id = (int)$z['id'];
            $rest = (int)($d['zeit'] ?? 0) + self::RUECK - Zeit::jetzt();
            if ($rest <= 0 || $rest > self::RUECK || self::unterwegs($d)) continue;
            $o[] = ['id' => $id, 'rest' => $rest, 'einzeln' => !empty($d['einzeln']), 'laenger' => (int)$d['bis'] > 0, 'zahl' => count($d['termine']), 'wartet' => Speicher::zahl("SELECT COUNT(DISTINCT n.id) FROM nachrichten n JOIN ausfall_termine x ON x.nachricht = n.id WHERE x.ausfall = ? AND n.stand = 'wartet' AND n.job = ''", [$id])];
            if (count($o) === 5) break;
        }
        return $o;
    }

    /** Ist zu diesem Schritt schon eine Nachricht unterwegs? */
    private static function unterwegs(array $d): bool { return Speicher::zahl("SELECT COUNT(*) FROM nachrichten n JOIN ausfall_termine x ON x.nachricht = n.id WHERE n.job <> '' AND x.termin IN (SELECT value FROM json_each(?))", [json_encode($d['termine'] ?? [])]) > 0; }

    /**
     * „Rückgängig“, solange nichts hinausging: Nachrichten zurück, Termine zurück, Sperre auf (nach „Länger weg“ nur die Verlängerung). Wer schon angerufen wurde oder einen neuen Termin hat, bleibt
     * abgesagt. @return string Meldung
     */
    public static function rueckgaengig(\PraxisherzModul $k, int $id, string $wer, bool $einzeln = false): string {
        return self::schreiben(static function () use ($k, $id, $wer, $einzeln): string {
            $d = json_decode(Speicher::wert('ausfall_rueck.' . $id), true);
            if ($einzeln && is_array($d) && empty($d['einzeln'])) throw new \InvalidArgumentException('Dafür fehlt das Recht.');
            $dann = $einzeln ? '' : ' Bitte „Früher zurück“ nehmen.';
            if (!is_array($d) || (int)$d['zeit'] + 2 * self::RUECK < Zeit::jetzt()) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.' . $dann);
            if (self::unterwegs($d)) throw new \InvalidArgumentException('Die Nachrichten gehen schon hinaus.' . $dann);
            // Zuerst die Sperre: Sonst fände der Termin niemanden, bei dem er wieder sein könnte
            if ((int)$d['bis'] > 0) Speicher::tun('UPDATE ausfaelle SET bis = CAST(? AS INTEGER), geaendert = ?, fassung = fassung + 1 WHERE id = ?', [$d['bis'], Zeit::jetzt(), $id]);
            else Speicher::tun('UPDATE ausfaelle SET bis = von, geaendert = ?, fassung = fassung + 1 WHERE id = ?', [Zeit::jetzt(), $id]);
            self::$alle = null;
            $gut = $neu = $weg = 0;
            foreach ($d['termine'] as $t) {
                $x = Speicher::zeile('SELECT x.neu, t.stand, l.stand AS zeile, l.ruft_login, l.ruft_seit FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN telefonliste l ON l.id = x.zeile WHERE x.termin = ? AND x.ausfall = ?', [$t, $id]);
                if (!$x || $x['stand'] !== 'abgesagt') { $weg += (int)($x !== null); $neu += (int)($x !== null && $x['neu'] !== null); continue; }
                if ($x['neu'] !== null) { $neu++; $weg++; continue; }
                if (in_array($x['zeile'], ['erreicht', 'abgeschlossen'], true) || ($x['ruft_login'] ?? '') !== '' && (int)$x['ruft_seit'] > Zeit::jetzt() - Telefonliste::RUFT) { $weg++; continue; }
                try { Termine::zurueckholen($k, (int)$t, $wer, false, false); } catch (Belegt) { $weg++; continue; }
                self::loesen((int)$t);
                $gut++;
            }
            foreach ($d['behalten'] as $t) Speicher::tun('DELETE FROM ausfall_termine WHERE termin = ? AND behalten = 1 AND ausfall = ?', [$t, $id]);
            Absage::anhalten($k);
            Speicher::tun('DELETE FROM einstellungen WHERE name = ?', ['ausfall_rueck.' . $id]);
            Speicher::setzen('online_sammel', '0');
            if (!(int)$d['bis'] && !Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine WHERE ausfall = ?', [$id])) Speicher::tun('DELETE FROM ausfaelle WHERE id = ?', [$id]);
            return ($gut ? ($gut === 1 ? 'Der Termin steht wieder.' : $gut . ' Termine stehen wieder.') . ' Es ging keine Nachricht hinaus.' : 'Zurückgenommen.')
                . ($neu ? ($neu === 1 ? ' 1 Patient hat schon einen neuen Termin.' : ' ' . $neu . ' Patienten haben schon einen neuen Termin.') : '') . (($weg -= $neu) ? ($weg === 1 ? ' 1 Termin bleibt abgesagt: Der Patient weiß es schon, oder die Zeit ist vergeben.' : ' ' . $weg . ' Termine bleiben abgesagt: Die Patienten wissen es schon, oder die Zeit ist vergeben.') : '');
        });
    }

    /** Termin steht wieder oder verschwindet (Termine::verlegenZurueck) und gehört nicht mehr zu diesem Ausfall; eine Zeile ohne Termine verschwindet. */
    public static function loesen(int $termin): void {
        $zeile = (int)(Speicher::zeile('SELECT zeile FROM ausfall_termine WHERE termin = ?', [$termin])['zeile'] ?? 0);
        Speicher::tun('DELETE FROM ausfall_termine WHERE termin = ?', [$termin]);
        if ($zeile && !Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine WHERE zeile = ?', [$zeile])) Speicher::tun('DELETE FROM telefonliste WHERE id = ?', [$zeile]);
    }

    // ---- Früher zurück ------------------------------------------------------------------------------------------------

    /**
     * Wem wurde ab diesem Zeitpunkt abgesagt? still = weiß es noch nicht (Nachricht wartet noch, oder niemand hat ihn erreicht), weiss = hat die Absage schon, neu = davon mit neuem Termin.
     * @return array{still:list<int>, weiss:list<int>, neu:list<int>} Nummern der Termine
     */
    public static function abWann(int $id, int $ab): array {
        $o = ['still' => [], 'weiss' => [], 'neu' => []];
        foreach (Speicher::zeilen("SELECT x.termin, x.neu, m.stand AS neu_stand, n.stand AS nachricht, n.job, l.stand AS zeile, l.ruft_login, l.ruft_seit, l.grund FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN termine m ON m.id = x.neu LEFT JOIN nachrichten n ON n.id = x.nachricht LEFT JOIN telefonliste l ON l.id = x.zeile
            WHERE x.ausfall = ? AND x.behalten = 0 AND t.stand IN ('abgesagt', 'verlegt') AND t.beginn >= CAST(? AS INTEGER) AND t.beginn > CAST(? AS INTEGER) ORDER BY t.beginn, t.id", [$id, $ab, Zeit::jetzt()]) as $z) {
            $ruft = ($z['ruft_login'] ?? '') !== '' && (int)$z['ruft_seit'] > Zeit::jetzt() - Telefonliste::RUFT;
            $hinaus = $z['nachricht'] === 'gesendet' || ($z['nachricht'] === 'wartet' && $z['job'] !== '') || str_starts_with((string)$z['grund'], 'Nicht sicher');
            $was = $z['neu'] !== null && $z['neu_stand'] !== 'abgesagt' ? 'neu' : ($hinaus || $ruft || in_array($z['zeile'], ['erreicht', 'abgeschlossen', 'kommt_nicht'], true) ? 'weiss' : 'still');
            if ($was !== 'still') $o['weiss'][] = (int)$z['termin'];
            if ($was !== 'weiss') $o[$was][] = (int)$z['termin'];
        }
        return $o;
    }

    /** Ab $ab ist wieder jemand da. Wer es noch nicht weiß, behält seinen Termin; wer die Absage schon hat, kommt nie von selbst zurück. $fragen = diese auf die Telefonliste setzen. @return string Meldung */
    public static function frueher(\PraxisherzModul $k, int $id, int $ab, bool $fragen, string $wer): string {
        return self::schreiben(static function () use ($k, $id, $ab, $fragen, $wer): string {
            self::$alle = null;
            $a = self::einer($id);
            $ab = max($ab, intdiv(Zeit::jetzt(), 60) * 60);
            if ($ab >= $a['bis']) throw new \InvalidArgumentException('Bitte eine frühere Zeit wählen: Eingetragen ist bis ' . rtrim(self::bisText($a['bis']), '.') . '.');
            $l = self::abWann($id, $ab);
            Speicher::tun('UPDATE ausfaelle SET bis = MAX(von, CAST(? AS INTEGER)), geaendert = ?, fassung = fassung + 1 WHERE id = ?', [$ab, Zeit::jetzt(), $id]);
            self::$alle = null;
            $gut = 0; $belegt = [];
            foreach ($l['still'] as $t) try { Termine::zurueckholen($k, $t, $wer, false, false); self::loesen($t); $gut++; } catch (Belegt) { $belegt[] = $t; }
            foreach (Speicher::zeilen('SELECT x.termin FROM ausfall_termine x JOIN termine t ON t.id = x.termin WHERE x.ausfall = ? AND x.behalten = 1 AND t.beginn >= CAST(? AS INTEGER)', [$id, $ab]) as $z) self::loesen((int)$z['termin']);
            $n = 0;
            if ($fragen) {
                $je = [];
                foreach (array_diff($l['weiss'], $l['neu']) as $t) $je[(int)Speicher::zeile('SELECT person FROM termine WHERE id = ?', [$t])['person']][] = $t;
                foreach ($je as $person => $ids) { Telefonliste::setzen($id, $person, $ids, 'Könnte wieder stattfinden', 'doch'); $n++; }
            }
            Absage::anhalten($k);
            Speicher::tun('DELETE FROM einstellungen WHERE name = ?', ['ausfall_rueck.' . $id]);
            Speicher::setzen('online_sammel', '0');
            return implode(' ', array_filter([$ab <= Zeit::jetzt() + 60 ? 'Ab jetzt sind wieder Termine möglich.' : 'Ab ' . Zeit::kurz(Zeit::tagVon($ab)) . (Zeit::minuteVon($ab) ? ', ' . Zeit::uhrVon($ab) : '') . ' sind wieder Termine möglich.',
                $gut ? ($gut === 1 ? '1 Termin steht wieder, der Patient wusste noch nichts.' : $gut . ' Termine stehen wieder, die Patienten wussten noch nichts.') : '', $belegt ? count($belegt) . ' bleiben abgesagt, ihre Zeit ist vergeben.' : '', $n ? 'Bitte ' . ($n === 1 ? '1 Patienten' : $n . ' Patienten') . ' anrufen und fragen.' : '']));
        });
    }

    // ---- Dazugekommen ---------------------------------------------------------------------------------------------------

    /** Offene Termine, die in der Zeit eines Ausfalls noch stehen und über die niemand entschieden hat. Von selbst wird keiner abgesagt: Diesen Termin hat niemand gesehen. @return list<array{id:int, ausfall:int, tag:string, uhr:string}> */
    public static function stehtNoch(): array {
        $o = []; $fest = null;
        foreach (self::laufende() as $a) {
            $fest ??= self::geklaert();
            foreach (array_diff(self::termine($a['ressource'], max($a['von'], Zeit::jetzt()), $a['bis'])['genau'], $fest) as $id) {
                $t = Speicher::zeile('SELECT tag, beginn, (SELECT MIN(zeit) FROM verlauf WHERE termin = termine.id) AS seit FROM termine WHERE id = ?', [$id]);
                if (!$a['sperrt'] && (int)$t['seit'] >= $a['zeit']) continue;                             // neue Termine waren ausdrücklich weiter erlaubt
                $o[$id] ??= ['id' => $id, 'ausfall' => $a['id'], 'tag' => (string)$t['tag'], 'uhr' => Zeit::uhrVon((int)$t['beginn'])];
            }
        }
        return array_values($o);
    }

    /** „Behalten“ an einem Termin, der noch in dieser Zeit steht */
    public static function lassen(int $id): void {
        self::schreiben(static function () use ($id): void { foreach (self::stehtNoch() as $t) if ($t['id'] === $id) self::merken($id, $t['ausfall'], 1); });
    }

    /** „Auch absagen“: ein Termin, der noch in dieser Zeit steht. „Rückgängig“ nimmt nur ihn zurück, oder den ganzen Schritt, solange der noch offen ist. */
    public static function auch(\PraxisherzModul $k, int $id, string $wer): void {
        $t = Termine::eins($k, $id);
        $weg = $t ? Absage::weg($k, $t) : null;
        $links = $weg ? Absage::terminlinks($k, [['termin' => $t, 'weg' => $weg]])['links'] : [];
        self::schreiben(static function () use ($k, $id, $weg, $links, $wer): void {
            self::$alle = null;
            $z = array_values(array_filter(self::stehtNoch(), static fn(array $x): bool => $x['id'] === $id))[0] ?? null;
            if (!$z || !$weg) throw new \InvalidArgumentException('Dieser Termin hat sich inzwischen geändert.');
            $a = self::einer($z['ausfall']);
            Termine::absagen($k, $id, $wer);
            self::merken($id, $a['id'], 0);
            Absage::vormerken($k, $a['id'], [['termin' => (array)Termine::eins($k, $id), 'person' => (int)Speicher::zeile('SELECT person FROM termine WHERE id = ?', [$id])['person'], 'weg' => $weg]], $a['weiter'], $wer, $links);
            $da = json_decode(Speicher::wert('ausfall_rueck.' . $a['id']), true);
            $neu = !is_array($da) || (int)$da['zeit'] + self::RUECK <= Zeit::jetzt() || self::unterwegs($da) ? ['marke' => '', 'zeit' => Zeit::jetzt(), 'bis' => $a['bis'], 'termine' => [$id], 'behalten' => []] : ['termine' => [...$da['termine'], $id]] + $da;
            Speicher::setzen('ausfall_rueck.' . $a['id'], (string)json_encode($neu));
        });
    }

    /**
     * Einzeln abgesagt von der Praxis, ein Patient, ein oder mehrere zusammengehörige Termine (Absage::praxis): derselbe Weg wie bei „Arzt fällt aus“, nur ohne Sperre. Wer keine Nachricht
     * bekommt, steht in der Telefonliste; scheitert sie, kommt der nächste Weg. $n = SMS, die schon im Ausgang liegt, 0 = noch keine. @param non-empty-list<array<string,mixed>> $termine
     * Termine::eins(), frühester zuerst @param array{weg:string, an:string, grund:string} $weg @param array<int,true> $links @return int Nummer der Nachricht, 0 = keine
     */
    public static function einzeln(\PraxisherzModul $k, array $termine, array $weg, array $links, int $n, string $wer): int {
        return self::schreiben(static function () use ($k, $termine, $weg, $links, $n, $wer): int {
            $ids = array_map(static fn(array $t): int => $t['id'], $termine);
            $z = Speicher::zeilen("SELECT id, person FROM termine WHERE id IN (SELECT value FROM json_each(?)) AND stand = 'abgesagt' AND person IS NOT NULL AND id NOT IN (SELECT termin FROM ausfall_termine WHERE behalten = 0)", [json_encode($ids)]);
            if (count($z) !== count($ids)) return $n;                                                 // inzwischen zurückgeholt oder schon über einen Ausfall abgesagt
            Speicher::tun("INSERT INTO ausfaelle(marke, ressource, von, bis, sperrt, weiter, wer, zeit, geaendert) VALUES(?, 0, CAST(? AS INTEGER), CAST(? AS INTEGER), 0, 'link', ?, ?, ?)", [bin2hex(random_bytes(16)), $termine[0]['beginn'], $termine[0]['beginn'], mb_substr($wer, 0, 120), Zeit::jetzt(), Zeit::jetzt()]);
            $ausfall = (int)Speicher::pdo()->lastInsertId();
            foreach ($ids as $id) self::merken($id, $ausfall, 0);
            if ($n) {
                Speicher::tun("UPDATE nachrichten SET takt = 'absage' WHERE id = ?", [$n]);
                Speicher::tun('UPDATE ausfall_termine SET nachricht = ? WHERE ausfall = ?', [$n, $ausfall]);
                Absage::markeSetzen();                                                                 // der Dienst sieht nach, ob sie hinausging
                return $n;
            }
            Absage::vormerken($k, $ausfall, array_map(static fn(array $t): array => ['termin' => $t, 'person' => (int)$z[0]['person'], 'weg' => $weg], $termine), 'link', $wer, $links, $k->rueckWarten());
            return (int)Speicher::zeile('SELECT MAX(nachricht) AS n FROM ausfall_termine WHERE ausfall = ?', [$ausfall])['n'];
        });
    }
}
