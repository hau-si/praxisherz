<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Lehrpraxis: Blockpraktikum, Famulatur und Praktisches Jahr. Bewusst getrennt von den Personalakten (eigene Tabellen `lehr_*`): Praktikantinnen
 * und Praktikanten stehen nie in Team, Dienstplan, Urlaubsplan oder Stempeluhr und stempeln nicht. Zeiträume je Person (auch mehrere, z. B. 2 × 1
 * Woche), Höchstzahl gleichzeitig (Einstellung `lehr_max`, Vorgabe 1), gesperrte Zeiträume, Dokumente (PDF) und ein Archiv.
 */
final class Lehrpraxis {
    public const ARTEN = ['block' => 'Blockpraktikum', 'famulatur' => 'Famulatur', 'pj' => 'Praktisches Jahr (PJ)'];
    public const KURZ = ['block' => 'Block', 'famulatur' => 'Famulatur', 'pj' => 'PJ'];
    /** Übliche Dauer in Wochen (Vorbelegung beim Eintragen und Länge der Wahl im Fragebogen). */
    public const WOCHEN = ['block' => 1, 'famulatur' => 4, 'pj' => 13];
    public const STATUS = ['anfrage' => 'Anfrage', 'geplant' => 'geplant', 'geleistet' => 'geleistet', 'abgesagt' => 'abgesagt'];
    public const KATEGORIEN = ['datenschutz' => 'Datenschutz und Schweigepflicht', 'bewertung' => 'Bewertungsbogen', 'rechnung' => 'Rechnung', 'bescheinigung' => 'Bescheinigung', 'bewerbung' => 'Bewerbungsunterlagen', 'sonstiges' => 'Sonstiges'];
    public const VORGABEN = ['lehr_max' => '1', 'lehr_voraus' => '12'];
    public const MAX_ZEITRAEUME = 12;
    public const MAX_DOKUMENTE = 30;
    public const MAX_TAGE = 200;   // längster einzelner Zeitraum

    /** Die wievielte Famulatur es ist (0 = keine Angabe). */
    public const FAMULATUR = [0 => 'keine Angabe', 1 => '1. Famulatur', 2 => '2. Famulatur', 3 => '3. Famulatur', 4 => '4. Famulatur', 5 => 'weitere Famulatur'];
    public const ZIELE_MAX = 1000;
    /** Höchstens so viele freie Wochen gehen an die Homepage. */
    public const MAX_WAHL = 60;
    /** Höchstens so viele Wochen je Bewerbung über die Homepage werden Anfragen (gleich PRAXISHERZ_LEHRE_WAHL im Plugin); beim PJ gilt der freie Text. */
    public const MAX_WUNSCH = ['block' => 2, 'famulatur' => 6, 'pj' => 0];
    /** Nie bearbeitete Bewerbung ohne Wunschzeitraum: so viele Tage nach dem Eingang. Alle anderen Fristen stehen in fristen.json (lehrpraxis, lehre_ohne_zusage). */
    public const LOESCHEN_OFFEN = 365;
    /** Mitgelieferte Texte je Lehrplatz (Vorgabe, bis die Praxis eigene speichert). */
    public const PLATZ_TEXTE = [
        'block' => 'Im Blockpraktikum lernen Sie den Alltag in unserer Praxis kennen: Sie begleiten die Sprechstunde, untersuchen selbst und besprechen die Befunde mit uns.',
        'famulatur' => 'Sie begleiten die Sprechstunde, untersuchen selbst und üben Blutentnahmen, EKG und Sonographie. Was Sie lernen möchten, besprechen wir am ersten Tag.',
        'pj' => 'Im Praktischen Jahr betreuen Sie unter Anleitung eigene Patientinnen und Patienten, von der Anamnese bis zum Behandlungsplan, mit festen Besprechungen und Zeit zum Lernen.',
    ];

    public static ?string $heute = null;   // nur Tests

    private static function pdo(): \PDO { return Speicher::pdo(); }
    public static function heute(): string { return self::$heute ?? Zeiten::heute(); }
    public static function ordner(): string { return Speicher::$data . '/lehrpraxis'; }

    public static function max(): int { return max(1, min(5, (int)Speicher::einstellung('lehr_max', self::VORGABEN['lehr_max']))); }
    /** So viele Monate im Voraus sind Zeiträume buchbar (Fragebogen und Eintragen). */
    public static function voraus(): int { return max(1, min(36, (int)Speicher::einstellung('lehr_voraus', self::VORGABEN['lehr_voraus']))); }

    public static function einstellungenSpeichern(array $e): void {
        $max = (int)($e['lehr_max'] ?? 0);
        $voraus = (int)($e['lehr_voraus'] ?? 0);
        if ($max < 1 || $max > 5) throw new InvalidArgumentException('Gleichzeitig: bitte 1 bis 5.');
        if ($voraus < 1 || $voraus > 36) throw new InvalidArgumentException('Buchbar im Voraus: bitte 1 bis 36 Monate.');
        Speicher::einstellen('lehr_max', (string)$max);
        Speicher::einstellen('lehr_voraus', (string)$voraus);
    }

    private static function datum(mixed $w, string $was): string {
        $w = is_string($w) ? trim($w) : '';
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $w, $m)) $w = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $w, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new InvalidArgumentException($was . ': bitte ein Datum angeben.');
        return $w;
    }
    public static function plus(string $tag, int $tage): string { return date('Y-m-d', (int)strtotime($tag . ' 12:00:00 ' . ($tage >= 0 ? '+' : '') . $tage . ' days')); }

    // ---- Personen ---------------------------------------------------------------------------------------------------------------------

    /** @param array<string,mixed> $e vorname, nachname, art, uni, telefon, email, notiz */
    public const ADRESSE_MAX = 200;

    public static function personSpeichern(int $id, array $e, array $wer): int {
        $vor = Personal::zeile($e['vorname'] ?? '', 'Vorname', 60);
        $nach = Personal::zeile($e['nachname'] ?? '', 'Nachname', 60);
        $art = is_string($e['art'] ?? null) && isset(self::ARTEN[$e['art']]) ? $e['art'] : throw new InvalidArgumentException('Bitte die Art wählen (Blockpraktikum, Famulatur oder PJ).');
        $frei = static function (mixed $w, int $max): string { $w = is_string($w) ? trim(preg_replace('/\s+/u', ' ', $w)) : ''; return mb_substr($w, 0, $max); };
        $uni = $frei($e['uni'] ?? '', 120);
        $tel = $frei($e['telefon'] ?? '', 40);
        if ($tel !== '' && !preg_match('/^\+?[0-9 ()\/-]{4,40}$/D', $tel)) throw new InvalidArgumentException('Telefonnummer: nur Ziffern, Leerzeichen, + ( ) / -.');
        $mail = $frei($e['email'] ?? '', 120);
        if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) === false) throw new InvalidArgumentException('Die E-Mail-Adresse ist nicht gültig.');
        $notiz = mb_substr(is_string($e['notiz'] ?? null) ? trim($e['notiz']) : '', 0, 1000);
        $famulatur = $art === 'famulatur' ? (int)($e['famulatur'] ?? 0) : 0;
        if (!isset(self::FAMULATUR[$famulatur])) throw new InvalidArgumentException('Bitte wählen, die wievielte Famulatur es ist.');
        $ziele = Personal::text($e['ziele'] ?? '', 'Persönliche Ziele', self::ZIELE_MAX);
        $adresse = mb_substr(is_string($e['adresse'] ?? null) ? trim((string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', str_replace("\r", '', $e['adresse']))) : '', 0, self::ADRESSE_MAX);
        if ($id > 0) {
            if (!self::person($id)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            self::pdo()->prepare('UPDATE lehr_personen SET vorname = ?, nachname = ?, art = ?, uni = ?, telefon = ?, email = ?, notiz = ?, adresse = ?, famulatur = ?, ziele = ? WHERE id = ?')
                ->execute([$vor, $nach, $art, $uni, $tel, $mail, $notiz, $adresse, $famulatur, $ziele, $id]);
            return $id;
        }
        self::pdo()->prepare('INSERT INTO lehr_personen (vorname, nachname, art, uni, telefon, email, notiz, adresse, famulatur, ziele, login, name, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$vor, $nach, $art, $uni, $tel, $mail, $notiz, $adresse, $famulatur, $ziele, (string)$wer['login'], (string)$wer['name'], time()]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function person(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM lehr_personen WHERE id = ?');
        $st->execute([$id]);
        $p = $st->fetch();
        if (!$p) return null;
        foreach (['id', 'archiv', 'famulatur', 'offen', 'bestaetigt', 'geschlossen', 'zusage', 'zeit'] as $f) $p[$f] = (int)$p[$f];
        $p['zeiten'] = self::zeiten($p['id']);
        return $p;
    }

    /** @return list<array> Zeiträume einer Person, nach Beginn */
    public static function zeiten(int $person): array {
        $st = self::pdo()->prepare('SELECT id, person, von, bis, status FROM lehr_zeiten WHERE person = ? ORDER BY von, id');
        $st->execute([$person]);
        return array_map(static fn($z) => ['id' => (int)$z['id'], 'person' => (int)$z['person'], 'von' => (string)$z['von'], 'bis' => (string)$z['bis'], 'status' => (string)$z['status']], $st->fetchAll());
    }

    /**
     * Aktuelle Liste (Anfragen zuerst, dann nach dem nächsten Zeitraum) oder Archiv (neueste zuerst; `q` sucht in Name und Uni).
     * @return list<array>
     */
    public static function liste(bool $archiv = false, string $q = ''): array {
        self::archivLauf();
        $o = [];
        foreach (self::pdo()->query('SELECT id FROM lehr_personen WHERE archiv = ' . ($archiv ? 1 : 0))->fetchAll() as $z) {
            $p = self::person((int)$z['id']);
            if ($q !== '' && mb_stripos($p['vorname'] . ' ' . $p['nachname'] . ' ' . $p['uni'], $q) === false) continue;
            $gueltig = array_values(array_filter($p['zeiten'], static fn($t) => $t['status'] !== 'abgesagt'));
            $p['anfrage'] = ($p['offen'] === 1 && !$p['zeiten']) || array_filter($gueltig, static fn($t) => $t['status'] === 'anfrage');
            $p['erster'] = $gueltig ? min(array_column($gueltig, 'von')) : '';
            $p['letzter'] = $gueltig ? max(array_column($gueltig, 'bis')) : '';
            $offen = array_values(array_filter($gueltig, static fn($t) => $t['bis'] >= self::heute()));
            $p['naechster'] = $offen ? $offen[0]['von'] : '';
            $o[] = $p;
        }
        usort($o, $archiv ? static fn($a, $b) => [$b['letzter'], $b['id']] <=> [$a['letzter'], $a['id']]
            : static fn($a, $b) => [!$a['anfrage'], $a['naechster'] === '' ? '9' : $a['naechster'], $a['nachname']] <=> [!$b['anfrage'], $b['naechster'] === '' ? '9' : $b['naechster'], $b['nachname']]);
        return $o;
    }

    /** Vergangene Zeiträume gelten als geleistet; wer nur noch vergangene oder abgesagte Zeiträume hat, wandert ins Archiv. */
    public static function archivLauf(): void {
        $heute = self::heute();
        self::pdo()->prepare("UPDATE lehr_zeiten SET status = 'geleistet' WHERE status = 'geplant' AND bis < ?")->execute([$heute]);
        self::pdo()->prepare("UPDATE lehr_personen SET archiv = 1 WHERE archiv = 0 AND EXISTS (SELECT 1 FROM lehr_zeiten z WHERE z.person = lehr_personen.id AND z.status = 'geleistet')
            AND NOT EXISTS (SELECT 1 FROM lehr_zeiten z WHERE z.person = lehr_personen.id AND z.status IN ('anfrage', 'geplant') AND z.bis >= ?)")->execute([$heute]);
    }

    public static function archivieren(int $id, bool $archiv): void {
        if (!self::person($id)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        self::pdo()->prepare('UPDATE lehr_personen SET archiv = ?, offen = 0, geschlossen = ? WHERE id = ?')->execute([$archiv ? 1 : 0, Bewerbungen::jetzt(), $id]);
    }

    private const FRAGEBOGEN = ['login' => 'fragebogen', 'name' => 'Anmeldung über den Fragebogen'];

    /** homepage | fragebogen | '' = von Hand. Anmeldungen aus dem Fragebogen von vor dem Feld `quelle` (Datenbank 24) erkennt man am Vermerk, wer sie angelegt hat. */
    public static function herkunft(array $p): string {
        if (in_array($p['quelle'], ['homepage', 'fragebogen'], true)) return $p['quelle'];
        return $p['login'] === self::FRAGEBOGEN['login'] && $p['name'] === self::FRAGEBOGEN['name'] ? 'fragebogen' : '';
    }

    /** Brauchbares Datum? Vertipptes wie „0027-03-05“ darf nie zum Löschen führen. */
    private static function tagGut(string $tag): bool {
        return preg_match('/^(2\d{3})-(\d{2})-(\d{2})$/D', $tag, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }
    private static function zeitGut(int $zeit): bool { return $zeit >= 946684800; }   // ab dem Jahr 2000

    /** Beginn des Tages nach $tag: Der Tag selbst zählt noch ganz zum Praktikum. */
    private static function danach(string $tag): int { return (int)strtotime($tag . ' +1 day'); }

    /**
     * Wann die Person mit allen Dokumenten von selbst gelöscht wird (`zeit` = Unix-Zeit, null = nie) und der Satz dazu für die Karte. Das Löschen ist
     * unwiderruflich: Was sich nicht sicher berechnen lässt (ungültiges Datum, Zusage ohne Zeitraum, Fristen der Basis fehlen oder ruhen), bleibt.
     * - geplant oder geleistet (jede Herkunft), auch zugesagte Anfragen: Frist „lehrpraxis“ nach dem spätesten Ende
     * - sonst nur Homepage und Fragebogen: Absage oder Archiv ⇒ Frist „lehre_ohne_zusage“ danach, Anfrage ohne Entscheidung ⇒ dieselbe Frist nach dem gewünschten
     *   Zeitraum, ohne Zeitraum ⇒ LOESCHEN_OFFEN Tage nach dem Eingang
     * - eine Rechnung hält alles, bis die Frist „lehrpraxis“ vorbei ist, gerechnet ab dem Hochladen
     * $f: einmal gelesene Fristen, wenn viele Personen auf einmal geprüft werden.
     * @return array{zeit:?int, text:string}
     */
    public static function loeschStand(array $p, ?\PraxisherzFristen $f = null): array {
        $nie = static fn(string $text): array => ['zeit' => null, 'text' => 'Wird nicht von selbst gelöscht: ' . $text];
        $mit = static fn(string ...$status): array => array_values(array_filter($p['zeiten'], static fn($z) => in_array($z['status'], $status, true)));
        $anfragen = $mit('anfrage');
        $fest = $mit('geplant', 'geleistet');
        if (!$fest && $p['zusage'] > 0) $fest = $anfragen;   // zugesagt, der Zeitraum steht nur noch als Anfrage da
        if (!$fest && self::herkunft($p) === '') return $nie('kein Zeitraum geplant oder geleistet.');
        foreach ($p['zeiten'] as $z) {
            if (!isset(self::STATUS[$z['status']]) || ($z['status'] !== 'abgesagt' && (!self::tagGut($z['von']) || !self::tagGut($z['bis']) || $z['bis'] < $z['von']))) return $nie('Ein Zeitraum hat kein gültiges Datum. Bitte neu eintragen.');
        }
        $f ??= pe_modul()->fristen();
        $jetzt = Bewerbungen::jetzt();
        if (!$f->sicher('lehrpraxis') || !$f->sicher('lehre_ohne_zusage')) return $nie($f->ruht() ? 'Nach dem Zurückspielen einer Sicherung ruhen die Löschfristen (Einrichtung → Übersichten).' : 'Die Löschfristen der Basis sind gerade nicht lesbar.');
        // Ohne Zusage hat die Frist immer eine Obergrenze; käme trotzdem „nie“, bleibt die Person.
        $ohne = static fn(int $seit): int => $f->endet('lehre_ohne_zusage', $seit, null, $jetzt) ?? PHP_INT_MAX;
        $jahre = static fn(string $tag): int => $f->endet('lehrpraxis', self::danach($tag), null, $jetzt) ?? PHP_INT_MAX;
        $wunsch = $anfragen ? $ohne((int)strtotime(max(array_column($anfragen, 'bis')) . ' 12:00:00')) : 0;
        if ($fest) {
            $weg = max($jahre(max(array_column($fest, 'bis'))), $wunsch);
            $text = 'Wird mit allen Dokumenten am %s von selbst gelöscht, ' . $f->text('lehrpraxis') . ' nach dem Ende des Praktikums.';
        } else {
            if (!self::zeitGut($p['zeit'])) return $nie('Das Datum des Eingangs fehlt.');
            $zu = $p['geschlossen'] > 0 ? $ohne($p['geschlossen']) : 0;
            $text = 'Wird ohne Zusage am %s von selbst gelöscht.';
            if ($anfragen) $weg = max($ohne($p['zeit']), $wunsch, $zu);
            elseif ($p['zusage'] > 0 && (!$p['zeiten'] || ($p['geschlossen'] > 0 && $p['geschlossen'] < $p['zusage']))) return $nie('Zur Zusage fehlt der Zeitraum. Bitte eintragen.');
            elseif ($p['zeiten']) {
                // Alles abgesagt. Wann, ist bei Einträgen von vor Datenbank 24 nicht vermerkt: dann zählt der abgesagte Zeitraum.
                $bis = max(array_column($p['zeiten'], 'bis'));
                if ($zu === 0 && !self::tagGut($bis)) return $nie('Ein Zeitraum hat kein gültiges Datum. Bitte neu eintragen.');
                $weg = max($ohne(max($p['zeit'], $p['zusage'])), $zu ?: $ohne((int)strtotime($bis . ' 12:00:00')));
                $text = 'Wird nach der Absage am %s von selbst gelöscht.';
            } else $weg = $p['offen'] === 1 || $zu === 0 ? max($p['zeit'] + self::LOESCHEN_OFFEN * 86400, $zu) : max($ohne($p['zeit']), $zu);
        }
        $rechnungen = array_column(array_filter(self::dokumente($p['id']), static fn($d) => $d['kategorie'] === 'rechnung'), 'zeit');
        if ($rechnungen) {
            if (!self::zeitGut(min($rechnungen))) return $nie('Bei einer Rechnung fehlt das Datum.');
            $r = $jahre(date('Y-m-d', max($rechnungen)));
            if ($r > $weg) { $weg = $r; $text = 'Wird mit allen Dokumenten am %s von selbst gelöscht, ' . $f->text('lehrpraxis') . ' nach der letzten Rechnung.'; }
        }
        if ($weg === PHP_INT_MAX) return $nie('Die Löschfrist steht auf „unbegrenzt“.');
        return ['zeit' => $weg, 'text' => $weg < $jetzt ? 'Die Löschfrist ist abgelaufen. Wird beim nächsten täglichen Aufräumen von selbst gelöscht.' : sprintf($text, date('d.m.Y', $weg))];
    }

    /** Unix-Zeit aus loeschStand; null = nie. */
    public static function loeschZeit(array $p, ?\PraxisherzFristen $f = null): ?int { return self::loeschStand($p, $f)['zeit']; }

    /**
     * Personen nach Ablauf ihrer Frist samt Zeiträumen und Dokumenten löschen (täglich im Haken „erinnern“). Jede für sich und unter der Schreibsperre
     * neu geprüft: Ein Fehler hält die anderen nicht auf, morgen folgt der nächste Versuch. Ins Protokoll nur die Art des Fehlers. @return int Zahl
     */
    public static function aufraeumen(): int {
        $n = 0;
        $f = pe_modul()->fristen();
        if (!$f->sicher('lehrpraxis') || !$f->sicher('lehre_ohne_zusage')) return 0;
        foreach (self::pdo()->query('SELECT id FROM lehr_personen ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            try {
                $faellig = static function () use ($id, $f): bool { $p = self::person((int)$id); $weg = $p ? self::loeschZeit($p, $f) : null; return $weg !== null && $weg < Bewerbungen::jetzt(); };
                if (!$faellig()) continue;
                $n += Speicher::gesperrt(static function () use ($id, $faellig): int { if (!$faellig()) return 0; self::personLoeschen((int)$id); return 1; });
            } catch (\Throwable $e) { error_log('personal: Löschfrist Lehrpraxis: ' . get_class($e)); }
        }
        return $n;
    }

    /**
     * Löscht Person, Zeiträume und Dokumente (Dateien nur, wenn sonst niemand sie nutzt). Alles oder nichts: Lässt sich eine Datei nicht löschen,
     * bleibt der Eintrag, damit sie nicht unbemerkt liegen bleibt.
     */
    public static function personLoeschen(int $id): void {
        Speicher::gesperrt(static function () use ($id): void {
            if (!self::person($id)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            self::pdo()->exec('PRAGMA secure_delete = ON');
            $st = self::pdo()->prepare('SELECT DISTINCT datei FROM lehr_dokumente WHERE person = ?');
            $st->execute([$id]);
            $dateien = $st->fetchAll(\PDO::FETCH_COLUMN);
            foreach (['lehr_dokumente WHERE person', 'lehr_zeiten WHERE person', 'lehr_personen WHERE id'] as $wo) self::pdo()->prepare("DELETE FROM $wo = ?")->execute([$id]);
            $st = self::pdo()->prepare('SELECT COUNT(*) FROM lehr_dokumente WHERE datei = ?');
            foreach ($dateien as $datei) {
                $st->execute([$datei]);
                if ((int)$st->fetchColumn() > 0 || !preg_match('/^[0-9a-f]{64}\.pdf$/D', (string)$datei)) continue;
                $pfad = self::ordner() . '/' . $datei;
                if (is_file($pfad) && !@unlink($pfad)) throw new InvalidArgumentException('Ein Dokument ließ sich nicht löschen. Es wurde nichts entfernt.');
            }
        });
    }

    // ---- Zeiträume, Sperren, Belegung ---------------------------------------------------------------------------------------------------

    /** @return array<string,string> Tage, an denen die Praxis wegen Urlaub oder Schließung zu ist (Datum → Name); Feiertage zählen nicht. */
    public static function praxisurlaub(): array { return Urlaub::praxistage()['zu'] ?? []; }

    /** @return list<array{id:int,von:string,bis:string,grund:string}> */
    public static function sperren(): array {
        return array_map(static fn($z) => ['id' => (int)$z['id'], 'von' => (string)$z['von'], 'bis' => (string)$z['bis'], 'grund' => (string)$z['grund']],
            self::pdo()->query('SELECT id, von, bis, grund FROM lehr_sperren ORDER BY von, id')->fetchAll());
    }

    public static function sperreSpeichern(mixed $von, mixed $bis, mixed $grund): int {
        $von = self::datum($von, 'Von');
        $bis = self::datum($bis === '' || $bis === null ? $von : $bis, 'Bis');
        if ($bis < $von) throw new InvalidArgumentException('Das Ende liegt vor dem Beginn.');
        if ((strtotime($bis) - strtotime($von)) / 86400 > 366) throw new InvalidArgumentException('Höchstens ein Jahr je Sperre.');
        $grund = mb_substr(is_string($grund) ? trim(preg_replace('/\s+/u', ' ', $grund)) : '', 0, 80);
        self::pdo()->prepare('INSERT INTO lehr_sperren (von, bis, grund) VALUES (?, ?, ?)')->execute([$von, $bis, $grund]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function sperreLoeschen(int $id): void { self::pdo()->prepare('DELETE FROM lehr_sperren WHERE id = ?')->execute([$id]); }

    /**
     * Belegung je Werktag im Zeitraum: Datum → ['zu' => Name des Praxisurlaubs|null, 'sperre' => Grund|null, 'fest' => [Personen-ID …], 'anfrage' => [Personen-ID …]].
     * @return array<string,array{zu:?string,sperre:?string,fest:list<int>,anfrage:list<int>}>
     */
    /**
     * Bestätigte Zeiträume (geplant, geleistet) zwischen $von und $bis für die zuschaltbaren Zeilen im Urlaubsplan.
     * @return list<array{id: int, name: string, art: string, zeiten: list<array{string,string}>}>
     */
    public static function imPlan(string $von, string $bis): array {
        $st = self::pdo()->prepare("SELECT p.id, p.vorname, p.nachname, p.art, z.von, z.bis FROM lehr_zeiten z JOIN lehr_personen p ON p.id = z.person
            WHERE z.status IN ('geplant', 'geleistet') AND z.bis >= ? AND z.von <= ? ORDER BY z.von, p.nachname, p.id");
        $st->execute([$von, $bis]);
        $o = [];
        foreach ($st->fetchAll() as $r) {
            $id = (int)$r['id'];
            $o[$id] ??= ['id' => $id, 'name' => trim($r['vorname'] . ' ' . $r['nachname']), 'art' => (string)$r['art'], 'zeiten' => []];
            $o[$id]['zeiten'][] = [(string)$r['von'], (string)$r['bis']];
        }
        return array_values($o);
    }

    public static function belegung(string $von, string $bis, int $ohneZeitraum = 0): array {
        $zu = self::praxisurlaub();
        $sperren = self::sperren();
        $st = self::pdo()->prepare("SELECT id, person, von, bis, status FROM lehr_zeiten WHERE status <> 'abgesagt' AND bis >= ? AND von <= ? AND id <> ?");
        $st->execute([$von, $bis, $ohneZeitraum]);
        $zeiten = $st->fetchAll();
        $o = [];
        for ($t = $von, $n = 0; $t <= $bis && $n < 800; $t = self::plus($t, 1), $n++) {
            if ((int)date('N', (int)strtotime($t . ' 12:00:00')) > 5) continue;
            $e = ['zu' => $zu[$t] ?? null, 'sperre' => null, 'fest' => [], 'anfrage' => []];
            foreach ($sperren as $s) if ($s['von'] <= $t && $t <= $s['bis']) $e['sperre'] = $s['grund'] !== '' ? $s['grund'] : 'gesperrt';
            foreach ($zeiten as $z) if ($z['von'] <= $t && $t <= $z['bis']) $e[$z['status'] === 'anfrage' ? 'anfrage' : 'fest'][] = (int)$z['person'];
            $o[$t] = $e;
        }
        return $o;
    }

    /**
     * Was gegen einen Zeitraum spricht. `sperrt` = nicht eintragbar (Höchstzahl erreicht, gesperrt, ganz im Praxisurlaub), `hinweise` = nur zur Kenntnis.
     * @return array{sperrt:list<string>,hinweise:list<string>}
     */
    public static function pruefen(string $von, string $bis, int $ohneZeitraum = 0): array {
        $b = self::belegung($von, $bis, $ohneZeitraum);
        $sperrt = $hinweise = [];
        if (!$b) return ['sperrt' => ['Im Zeitraum liegt kein Werktag.'], 'hinweise' => []];
        $max = self::max();
        $voll = array_keys(array_filter($b, static fn($e) => count($e['fest']) >= $max));
        if ($voll) $sperrt[] = 'Schon belegt ab ' . Personal::d($voll[0]) . ' (höchstens ' . $max . ' gleichzeitig).';
        $ges = array_keys(array_filter($b, static fn($e) => $e['sperre'] !== null));
        if ($ges) $sperrt[] = 'Gesperrter Zeitraum ab ' . Personal::d($ges[0]) . ' (' . $b[$ges[0]]['sperre'] . ').';
        $zu = array_filter($b, static fn($e) => $e['zu'] !== null);
        if (count($zu) === count($b)) $sperrt[] = 'Die Praxis ist im ganzen Zeitraum geschlossen.';
        elseif ($zu) $hinweise[] = count($zu) . (count($zu) === 1 ? ' Tag' : ' Tage') . ' davon ist die Praxis geschlossen (ab ' . Personal::d((string)array_key_first($zu)) . ').';
        if (!$voll && array_filter($b, static fn($e) => count($e['fest']) + count($e['anfrage']) >= $max && $e['anfrage'])) $hinweise[] = 'Für diese Zeit liegt schon eine Anfrage vor.';
        return ['sperrt' => $sperrt, 'hinweise' => $hinweise];
    }

    /** Zeitraum eintragen oder ändern ($id > 0). Status anfrage|geplant|geleistet|abgesagt; „abgesagt“ wird nicht geprüft. Liefert die ID. */
    public static function zeitraumSpeichern(int $id, int $person, mixed $von, mixed $bis, string $status = 'geplant'): int {
        if (!self::person($person)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if (!isset(self::STATUS[$status])) throw new InvalidArgumentException('Unbekannter Stand.');
        $von = self::datum($von, 'Von');
        $bis = self::datum($bis, 'Bis');
        if ($bis < $von) throw new InvalidArgumentException('Das Ende liegt vor dem Beginn.');
        if ((strtotime($bis) - strtotime($von)) / 86400 > self::MAX_TAGE) throw new InvalidArgumentException('Ein Zeitraum darf höchstens ' . self::MAX_TAGE . ' Tage lang sein. Längere Zeiten bitte teilen.');
        if ($status !== 'abgesagt') {
            // Vertipptes Jahr (2017 statt 2027): Die Person wäre beim nächsten Aufräumen unwiderruflich weg.
            $jahre = pe_modul()->fristen()->wert('lehrpraxis');
            if ($jahre !== null && (int)strtotime($bis . ' +' . $jahre . ' years +1 day') <= (int)strtotime(self::heute() . ' 12:00:00')) throw new InvalidArgumentException('Das Ende liegt mehr als ' . $jahre . ' Jahre zurück. Bitte das Jahr prüfen; so alte Einträge löscht Praxisherz sofort.');
            foreach (self::zeiten($person) as $z) {
                if ($z['id'] !== $id && $z['status'] !== 'abgesagt' && $z['von'] <= $bis && $von <= $z['bis']) throw new InvalidArgumentException('Für diese Person ist die Zeit schon eingetragen.');
            }
            $p = self::pruefen($von, $bis, $id);
            if ($p['sperrt']) throw new InvalidArgumentException($p['sperrt'][0]);
        }
        if ($id > 0) {
            $st = self::pdo()->prepare('UPDATE lehr_zeiten SET von = ?, bis = ?, status = ? WHERE id = ? AND person = ?');
            $st->execute([$von, $bis, $status, $id, $person]);
            if ($st->rowCount() === 0) throw new InvalidArgumentException('Diesen Zeitraum gibt es nicht mehr.');
        } else {
            if (count(self::zeiten($person)) >= self::MAX_ZEITRAEUME) throw new InvalidArgumentException('Höchstens ' . self::MAX_ZEITRAEUME . ' Zeiträume je Person.');
            self::pdo()->prepare('INSERT INTO lehr_zeiten (person, von, bis, status) VALUES (?, ?, ?, ?)')->execute([$person, $von, $bis, $status]);
            $id = (int)self::pdo()->lastInsertId();
        }
        if ($status === 'abgesagt') self::pdo()->prepare('UPDATE lehr_personen SET geschlossen = ? WHERE id = ?')->execute([Bewerbungen::jetzt(), $person]);
        if ($status === 'anfrage' || $status === 'geplant') self::pdo()->prepare('UPDATE lehr_personen SET archiv = 0 WHERE id = ?')->execute([$person]);
        return $id;
    }

    /** Ab dem Löschen eines nicht abgesagten Zeitraums zählt die Löschfrist wie nach einer Absage, sonst wäre eine ältere Bewerbung sofort fällig. */
    public static function zeitraumLoeschen(int $id): void {
        self::pdo()->prepare("UPDATE lehr_personen SET geschlossen = ? WHERE id = (SELECT person FROM lehr_zeiten WHERE id = ? AND status <> 'abgesagt')")->execute([Bewerbungen::jetzt(), $id]);
        self::pdo()->prepare('DELETE FROM lehr_zeiten WHERE id = ?')->execute([$id]);
    }

    /**
     * Freie Wochen (Montag bis Freitag) ab dem nächsten Montag bis `voraus()` Monate: nicht voll, nicht gesperrt, kein Praxisurlaub in der
     * Woche. Anfragen zählen mit, außer unbestätigten von der Homepage: Dort kann sich jeder eintragen und sonst alle Wochen blockieren. Für die Wahl im Fragebogen – enthält nie Namen. @return list<string> Montage
     */
    public static function freieWochen(): array {
        $heute = self::heute();
        $mo = self::plus($heute, 8 - (int)date('N', (int)strtotime($heute . ' 12:00:00')));
        $ende = date('Y-m-d', (int)strtotime($heute . ' 12:00:00 +' . self::voraus() . ' months'));
        $b = self::belegung($mo, $ende);
        $max = self::max();
        $fremd = array_flip(self::pdo()->query("SELECT id FROM lehr_personen WHERE quelle = 'homepage'")->fetchAll(\PDO::FETCH_COLUMN));
        $o = [];
        for (; self::plus($mo, 4) <= $ende; $mo = self::plus($mo, 7)) {
            $frei = true;
            for ($i = 0; $i < 5 && $frei; $i++) {
                $e = $b[self::plus($mo, $i)] ?? null;
                $frei = $e !== null && $e['zu'] === null && $e['sperre'] === null && count($e['fest']) + count(array_filter($e['anfrage'], static fn($id) => !isset($fremd[$id]))) < $max;
            }
            if ($frei) $o[] = $mo;
        }
        return $o;
    }

    /** „01.–05.03.2027 und 17.–21.05.2027“ aus den geleisteten (sonst allen nicht abgesagten) Zeiträumen */
    public static function zeitraumText(array $zeiten): string {
        $z = array_filter($zeiten, static fn($t) => $t['status'] === 'geleistet') ?: array_filter($zeiten, static fn($t) => $t['status'] !== 'abgesagt');
        return implode(' und ', array_map(static fn($t) => Urlaub::spanne($t['von'], $t['bis']), array_values($z)));
    }

    // ---- Anmeldung über den Fragebogen (Austauschordner fragebogen_personal) ---------------------------------------------------------------

    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_personal';

    /** Ist das Modul Fragebogen installiert (gemeinsamer Austauschordner vorhanden)? */
    public static function fragebogenDa(): bool { return @is_dir(self::$austausch); }

    /** Freie Wochen für den Fragebogen bereitstellen (`freie-wochen.json`: nur Montage, nie Namen). Schreibt nur bei Änderung. */
    public static function wochenMelden(): void {
        Kalender::melden();   // Ebene „Lehrpraxis“ im Praxiskalender der Basis
        Besetzungsplan::melden();   // Praktikanten im Modul Kalender
        Bewerbungen::stellenMelden();   // Lehrplätze und freie Wochen auf der Homepage
        if (!self::fragebogenDa()) return;
        $wochen = self::freieWochen();
        $datei = self::$austausch . '/freie-wochen.json';
        $alt = json_decode((string)@file_get_contents($datei), true);
        if (is_array($alt) && ($alt['wochen'] ?? null) === $wochen && ($alt['tag'] ?? '') === self::heute()) return;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, (string)json_encode(['format' => 1, 'tag' => self::heute(), 'zeit' => time(), 'wochen' => $wochen])) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    /**
     * Ausgefüllte Anmeldungen aus dem Fragebogen übernehmen: je Datei eine Person mit den gewünschten Wochen als Anfrage (aufeinanderfolgende
     * Wochen werden ein Zeitraum). Nicht mehr freie Wochen stehen in der Notiz. Jede Datei wird gelöscht. @return int übernommene Anmeldungen
     */
    public static function anmeldungenUebernehmen(): int {
        $n = 0;
        foreach (glob(self::$austausch . '/anmeldung/*.json') ?: [] as $datei) {
            if (!preg_match('#/[0-9a-f]{16}\.json$#D', $datei) || filesize($datei) > 20000) { @unlink($datei); continue; }
            $d = json_decode((string)@file_get_contents($datei), true);
            @unlink($datei);
            if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_string($d['name'] ?? null) || trim($d['name']) === '') continue;
            $name = preg_split('/\s+/u', trim($d['name'])) ?: [];
            $nach = (string)array_pop($name);
            $text = static fn(string $f, int $max): string => is_string($d[$f] ?? null) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $d[$f])), 0, $max) : '';
            $tel = $text('telefon', 40);
            $mail = $text('email', 120);
            $notiz = array_filter([$text('semester', 40) !== '' ? 'Semester: ' . $text('semester', 40) : '', $text('notiz', 600)]);
            $wer = self::FRAGEBOGEN;
            try {
                $id = self::personSpeichern(0, ['vorname' => $name ? implode(' ', $name) : '–', 'nachname' => $nach, 'art' => isset(self::ARTEN[$d['art'] ?? '']) ? $d['art'] : 'block', 'uni' => $text('uni', 120),
                    'telefon' => preg_match('/^\+?[0-9 ()\/-]{4,40}$/D', $tel) ? $tel : '', 'email' => filter_var($mail, FILTER_VALIDATE_EMAIL) !== false ? $mail : '',
                    'adresse' => is_string($d['adresse'] ?? null) ? $d['adresse'] : '', 'famulatur' => is_int($d['famulatur'] ?? null) && isset(self::FAMULATUR[$d['famulatur']]) ? $d['famulatur'] : 0,
                    'ziele' => is_string($d['ziele'] ?? null) ? mb_substr((string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', str_replace("\r", '', $d['ziele'])), 0, self::ZIELE_MAX) : ''], $wer);
            } catch (InvalidArgumentException) { continue; }
            self::pdo()->prepare("UPDATE lehr_personen SET quelle = 'fragebogen', offen = 1 WHERE id = ?")->execute([$id]);
            array_push($notiz, ...self::wuenscheEintragen($id, is_array($d['wochen'] ?? null) ? $d['wochen'] : []));
            if ($notiz) self::pdo()->prepare('UPDATE lehr_personen SET notiz = ? WHERE id = ?')->execute([mb_substr(implode("\n", $notiz), 0, 1000), $id]);
            $n++;
        }
        if ($n > 0) self::wochenMelden();
        return $n;
    }

    /**
     * Gewünschte Wochen (Montage) als Anfrage eintragen, höchstens $hoechstens; jede Woche wird einzeln geprüft, aufeinanderfolgende freie werden
     * ein Zeitraum. Liefert für nicht mehr freie und überzählige Wünsche Sätze für die Notiz. @return list<string>
     */
    private static function wuenscheEintragen(int $id, array $wochen, int $hoechstens = 30): array {
        $wochen = array_values(array_unique(array_filter($wochen, static fn($w) => is_string($w) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $w, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])
            && date('N', (int)strtotime($w . ' 12:00:00')) === '1')));
        sort($wochen);
        $bloecke = $offen = [];
        foreach (array_slice($wochen, 0, $hoechstens) as $w) {
            $frei = !self::pruefen($w, self::plus($w, 4))['sperrt'];
            $i = count($bloecke) - 1;
            if ($i >= 0 && $bloecke[$i][2] === $frei && self::plus($bloecke[$i][1], 3) === $w) $bloecke[$i][1] = self::plus($w, 4); else $bloecke[] = [$w, self::plus($w, 4), $frei];
        }
        foreach ($bloecke as [$von, $bis]) {
            try { self::zeitraumSpeichern(0, $id, $von, $bis, 'anfrage'); }
            catch (InvalidArgumentException $e) { $offen[] = 'Wunsch ' . Urlaub::spanne($von, $bis) . ' nicht eingetragen: ' . $e->getMessage(); }
        }
        if ($mehr = array_slice($wochen, $hoechstens, 12)) $offen[] = 'Weitere Wunschwochen: ' . implode(', ', array_map(static fn($w) => Urlaub::spanne($w, self::plus($w, 4)), $mehr))
            . (count($wochen) > $hoechstens + 12 ? ' und ' . (count($wochen) - $hoechstens - 12) . ' weitere' : '');
        return $offen;
    }

    /** Offene Anfragen: Personen mit einem Zeitraum im Stand „Anfrage“ oder einer noch unbearbeiteten Bewerbung ohne Zeitraum. */
    private const OFFEN = "p.archiv = 0 AND (EXISTS (SELECT 1 FROM lehr_zeiten z WHERE z.person = p.id AND z.status = 'anfrage') OR (p.offen = 1 AND NOT EXISTS (SELECT 1 FROM lehr_zeiten z WHERE z.person = p.id)))";

    public static function anfragen(): int { return array_sum(self::anfragenJeArt()); }

    /** @return array<string,int> offene Anfragen je Art */
    public static function anfragenJeArt(): array {
        return array_map('intval', self::pdo()->query('SELECT p.art, COUNT(*) FROM lehr_personen p WHERE ' . self::OFFEN . ' GROUP BY p.art')->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    // ---- Lehrplätze auf der Homepage (Austauschordner homepage_personal, zusammen mit den Stellen) -------------------------------------------

    /** @return array{art:string, titel:string, an:bool, text:string, knopf:string} */
    public static function platz(string $art): array {
        $d = json_decode(Speicher::einstellung('lehr_platz_' . $art, ''), true);
        $d = is_array($d) ? $d : [];
        return ['art' => $art, 'titel' => self::ARTEN[$art], 'an' => ($d['an'] ?? false) === true, 'text' => is_string($d['text'] ?? null) ? $d['text'] : self::PLATZ_TEXTE[$art],
            'knopf' => is_string($d['knopf'] ?? null) && $d['knopf'] !== '' ? $d['knopf'] : Bewerbungen::KNOPF];
    }

    private static function platzSchreiben(array $p): void {
        Speicher::einstellen('lehr_platz_' . $p['art'], json_encode(['an' => $p['an'], 'text' => $p['text'], 'knopf' => $p['knopf']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        Bewerbungen::stellenMelden();
    }

    public static function platzSpeichern(string $art, array $d): void {
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Diesen Lehrplatz gibt es nicht.');
        $text = Personal::text($d['text'] ?? '', 'Einleitung', Bewerbungen::TEXT_MAX);
        if ($text === '') throw new InvalidArgumentException('Bitte eine Einleitung schreiben.');
        self::platzSchreiben(['text' => $text, 'knopf' => Personal::zeile($d['knopf'] ?? '', 'Knopf', Bewerbungen::KNOPF_MAX, true)] + self::platz($art));
    }

    public static function platzAn(string $art, bool $an): void {
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Diesen Lehrplatz gibt es nicht.');
        self::platzSchreiben(['an' => $an] + self::platz($art));
    }

    /**
     * Wie die Bewerbung nach dem Zeitraum fragt: „wochen“ = Auswahl aus den freien Wochen, „text“ = freies Feld (PJ dauert zu lange für einzelne
     * Wochen; auch wenn gerade nichts frei ist). @param list<string> $wochen
     */
    public static function platzZeitraum(string $art, array $wochen): string { return $art === 'pj' || !$wochen ? 'text' : 'wochen'; }

    /** Eingeschaltete Lehrplätze und freie Wochen für stellen.json – nie Namen. @return array{plaetze:list<array>, wochen:list<string>} */
    public static function fuerHomepage(): array {
        $an = array_values(array_filter(array_map(self::platz(...), array_keys(self::ARTEN)), static fn($p) => $p['an']));
        $wochen = $an ? array_slice(self::freieWochen(), 0, self::MAX_WAHL) : [];
        return ['plaetze' => array_map(static fn($p) => ['art' => $p['art'], 'titel' => $p['titel'], 'text' => $p['text'], 'knopf' => $p['knopf'], 'zeitraum' => self::platzZeitraum($p['art'], $wochen)], $an), 'wochen' => $wochen];
    }

    /**
     * Bewerbung über die Homepage eintragen (geprüfte Angaben aus Verdacht::felder): Person mit gewünschten Wochen als Anfrage, PDFs, auf Wunsch
     * die Eingangsbestätigung. @param list<array{name:string, inhalt:string}> $unterlagen
     */
    public static function bewerbungUebernehmen(string $k, array $d, array $unterlagen, ?callable $senden, string $praxis): int {
        $wer = ['login' => 'homepage', 'name' => 'Homepage'];
        $telOk = $d['telefon'] === '' || preg_match('/^\+?[0-9 ()\/-]{4,40}$/D', $d['telefon']);
        $mailOk = $d['email'] === '' || filter_var($d['email'], FILTER_VALIDATE_EMAIL) !== false;
        $notiz = array_filter([$d['semester'] !== '' ? 'Semester: ' . $d['semester'] : '', $d['zeitraum'] !== '' ? 'Wunschzeitraum: ' . $d['zeitraum'] : '',
            $telOk ? '' : 'Telefon laut Bewerbung: ' . $d['telefon'], $mailOk ? '' : 'E-Mail laut Bewerbung: ' . $d['email']]);
        $an = self::platz($d['platz'])['an'];
        if (!$an) $notiz[] = self::ARTEN[$d['platz']] . ' ist auf der Homepage ausgeschaltet; gewünschte Wochen sind nicht eingetragen.';
        self::pdo()->beginTransaction();
        try {
            $id = self::personSpeichern(0, ['art' => $d['platz'], 'telefon' => $telOk ? $d['telefon'] : '', 'email' => $mailOk ? $d['email'] : ''] + $d, $wer);
            array_push($notiz, ...self::wuenscheEintragen($id, $d['wochen'], $an ? self::MAX_WUNSCH[$d['platz']] : 0));
            foreach ($unterlagen as $f) {
                try { self::dokumentSpeichern($id, 'bewerbung', $f['name'], $f['inhalt'], $wer); } catch (InvalidArgumentException) { $notiz[] = 'Eine Datei war kein lesbares PDF und wurde verworfen.'; }
            }
            self::pdo()->prepare("UPDATE lehr_personen SET notiz = ?, nachricht = ?, quelle = 'homepage', offen = 1, extern = ?, pruef = ? WHERE id = ?")
                ->execute([mb_substr(implode("\n", $notiz), 0, 1000), $d['nachricht'], $k, Verdacht::pruefwert($d), $id]);
            self::pdo()->commit();
        } catch (\Throwable $e) {
            if (self::pdo()->inTransaction()) self::pdo()->rollBack();
            throw $e;
        }
        self::wochenMelden();
        $p = self::person($id);
        if ($senden !== null && self::autoEingang() && $p['email'] !== '') {
            try {
                $m = self::eingang($p, $praxis);
                $senden($p['email'], $m['betreff'], $m['text']);
                self::pdo()->prepare('UPDATE lehr_personen SET bestaetigt = ? WHERE id = ?')->execute([time(), $id]);
            } catch (\Throwable) { /* steht bei der Person als „nicht bestätigt“ */ }
        }
        return $id;
    }

    // Die Lehrpraxis duzt (Wunsch des Nutzers 24.12.2026); die Fassungen mit „Sie“ bleiben als zweite mitgelieferte Vorlage (Textvorlagen).
    public const EINGANG_BETREFF = 'Deine Bewerbung: {art}';
    public const EINGANG_TEXT = "Hallo {vorname},\n\nvielen Dank für deine Bewerbung ({art}). Deine Angaben sind bei uns angekommen. Wir prüfen den Zeitraum und melden uns bei dir.\n\nViele Grüße\n{praxis}";
    public const EINGANG_BETREFF_SIE = 'Ihre Bewerbung: {art}';
    public const EINGANG_TEXT_SIE = "Guten Tag {vorname} {nachname},\n\nvielen Dank für Ihre Bewerbung ({art}). Ihre Angaben sind bei uns angekommen. Wir prüfen den Zeitraum und melden uns bei Ihnen.\n\nMit freundlichen Grüßen\n{praxis}";

    /** Automatische Eingangsbestätigung für Bewerbungen über die Homepage (Vorgabe an). */
    public static function autoEingang(): bool { return Speicher::einstellung('lehr_auto_eingang', '1') === '1'; }

    /** @return array{betreff:string,text:string} */
    public static function eingangVorlage(): array {
        return ['betreff' => Speicher::einstellung('lehr_eingang_betreff', self::EINGANG_BETREFF), 'text' => Speicher::einstellung('lehr_eingang_text', self::EINGANG_TEXT)];
    }

    // ---- Antwortschreiben bei Zusage ----------------------------------------------------------------------------------------------------

    public const ZUSAGE_MAX = 6000;
    public const ZUSAGE_BETREFF = 'Zusage: {art} in der {praxis}';
    public const ZUSAGE_TEXT = "Hallo {vorname},\n\nwir freuen uns, dir folgenden Zeitraum zusagen zu können ({art}):\n\n{zeitraum}\n\n"
        . "Wichtiges für den ersten Tag:\n- Beginn: 7:45 Uhr, bitte melde dich an der Anmeldung.\n- Bitte mitbringen: Stethoskop, Namensschild, Nachweis über den Masernschutz.\n"
        . "- Kleidung: weiße Oberteile stellen wir, bitte bequeme helle Schuhe.\n- Am ersten Tag unterschreibst du bei uns die Erklärung zu Datenschutz und Schweigepflicht.\n\n"
        . "Wenn du verhindert bist, gib uns bitte früh Bescheid.\n\nViele Grüße\n{praxis}";
    public const ZUSAGE_TEXT_SIE = "Guten Tag {vorname} {nachname},\n\nwir freuen uns, Ihnen folgenden Zeitraum für Ihr {art} zusagen zu können:\n\n{zeitraum}\n\n"
        . "Wichtiges für den ersten Tag:\n- Beginn: 7:45 Uhr, bitte melden Sie sich an der Anmeldung.\n- Bitte mitbringen: Stethoskop, Namensschild, Nachweis über den Masernschutz.\n"
        . "- Kleidung: weiße Oberteile stellen wir, bitte bequeme helle Schuhe.\n- Am ersten Tag unterschreiben Sie bei uns die Erklärung zu Datenschutz und Schweigepflicht.\n\n"
        . "Wenn Sie verhindert sind, geben Sie uns bitte früh Bescheid.\n\nMit freundlichen Grüßen\n{praxis}";

    /** @return array{betreff:string,text:string} Vorlage der Praxis (Platzhalter {vorname} {nachname} {art} {zeitraum} {praxis}) */
    public static function zusageVorlage(): array {
        return ['betreff' => Speicher::einstellung('lehr_zusage_betreff', self::ZUSAGE_BETREFF), 'text' => Speicher::einstellung('lehr_zusage_text', self::ZUSAGE_TEXT)];
    }

    public static function zusageVorlageSpeichern(mixed $betreff, mixed $text): void { self::mailSpeichern('zusage', $betreff, $text); }
    public static function eingangVorlageSpeichern(mixed $betreff, mixed $text): void { self::mailSpeichern('eingang', $betreff, $text); }

    private static function mailSpeichern(string $art, mixed $betreff, mixed $text): void {
        $betreff = is_string($betreff) ? trim(preg_replace('/\s+/u', ' ', $betreff)) : '';
        $text = is_string($text) ? trim(str_replace("\r", '', $text)) : '';
        if ($betreff === '' || mb_strlen($betreff) > 120) throw new InvalidArgumentException('Betreff: bitte 1 bis 120 Zeichen.');
        if ($text === '' || mb_strlen($text) > self::ZUSAGE_MAX) throw new InvalidArgumentException('Text: bitte 1 bis ' . self::ZUSAGE_MAX . ' Zeichen.');
        Speicher::einstellen('lehr_' . $art . '_betreff', $betreff);
        Speicher::einstellen('lehr_' . $art . '_text', $text);
    }

    /** Vorlage für diese Person ausgefüllt (kommende, nicht abgesagte Zeiträume je Zeile). @return array{betreff:string,text:string} */
    public static function zusage(array $person, string $praxis): array { return self::ausfuellen(self::zusageVorlage(), $person, $praxis, self::ZEITRAUM_FEHLT); }
    /** Steht in der Zusage, solange kein Zeitraum eingetragen ist (PJ über die Homepage); so lange wird sie nicht verschickt. */
    public const ZEITRAUM_FEHLT = '(Zeitraum bitte eintragen)';
    public static function eingang(array $person, string $praxis): array { return self::ausfuellen(self::eingangVorlage(), $person, $praxis); }

    /** @param array{betreff:string,text:string} $v $ohne = Text für {zeitraum}, wenn keiner eingetragen ist */
    public static function ausfuellen(array $v, array $person, string $praxis, string $ohne = ''): array {
        $z = array_filter($person['zeiten'], static fn($t) => $t['status'] !== 'abgesagt' && $t['bis'] >= self::heute());
        $ein = ['{vorname}' => (string)$person['vorname'], '{nachname}' => (string)$person['nachname'], '{art}' => self::ARTEN[$person['art']] ?? '', '{praxis}' => $praxis !== '' ? $praxis : 'Praxis',
            '{zeitraum}' => implode("\n", array_map(static fn($t) => Urlaub::spanne($t['von'], $t['bis']), array_values($z))) ?: $ohne];
        return ['betreff' => mb_substr(strtr($v['betreff'], $ein), 0, 150), 'text' => strtr($v['text'], $ein)];
    }

    /** Merkt, dass die Zusage verschickt wurde (Zeit und wer); eine Bewerbung ohne Zeitraum ist damit keine offene Anfrage mehr. */
    public static function zusageGemerkt(int $person, array $wer): void {
        self::pdo()->prepare('UPDATE lehr_personen SET zusage = ?, zusage_name = ?, offen = 0 WHERE id = ?')->execute([time(), (string)$wer['name'], $person]);
    }

    // ---- Dokumente (PDF: Datenschutzerklärung, Bewertungsbogen, Rechnung …) -----------------------------------------------------------------

    /** @return list<array{id:int,kategorie:string,titel:string,groesse:int,name:string,zeit:int}> */
    public static function dokumente(int $person): array {
        $st = self::pdo()->prepare('SELECT id, kategorie, titel, groesse, name, zeit FROM lehr_dokumente WHERE person = ? ORDER BY zeit DESC, id DESC');
        $st->execute([$person]);
        return array_map(static fn($d) => ['id' => (int)$d['id'], 'kategorie' => (string)$d['kategorie'], 'titel' => (string)$d['titel'], 'groesse' => (int)$d['groesse'], 'name' => (string)$d['name'], 'zeit' => (int)$d['zeit']], $st->fetchAll());
    }

    public static function dokumentSpeichern(int $person, string $kategorie, mixed $titel, string $inhalt, array $wer): int {
        if (!isset(self::KATEGORIEN[$kategorie])) throw new InvalidArgumentException('Bitte die Art des Dokuments wählen.');
        $titel = Personal::zeile(preg_replace('/\.pdf$/i', '', is_string($titel) ? basename(str_replace('\\', '/', $titel)) : ''), 'Titel des Dokuments', 100);
        if ($inhalt === '') throw new InvalidArgumentException('Die Datei ist leer.');
        if (strlen($inhalt) > Dokumente::MAX) throw new InvalidArgumentException('Die Datei ist zu groß (höchstens 7 MB).');
        if (!str_starts_with($inhalt, '%PDF-')) throw new InvalidArgumentException('Nur PDF-Dateien. Andere Dokumente bitte zuerst als PDF speichern.');
        if (count(self::dokumente($person)) >= self::MAX_DOKUMENTE) throw new InvalidArgumentException('Höchstens ' . self::MAX_DOKUMENTE . ' Dokumente je Person.');
        $dir = self::ordner();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Ablage nicht anlegbar.');
        $datei = hash('sha256', $inhalt) . '.pdf';
        // Datei und Eintrag gehören zusammen: Sonst könnte das Löschen einer anderen Person die gleiche Datei dazwischen entfernen.
        return Speicher::gesperrt(static function () use ($dir, $datei, $inhalt, $person, $kategorie, $titel, $wer): int {
            if (!self::person($person)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            if (file_put_contents($dir . '/' . $datei, $inhalt, LOCK_EX) !== strlen($inhalt)) throw new \RuntimeException('Datei nicht speicherbar.');
            @chmod($dir . '/' . $datei, 0600);
            self::pdo()->prepare('INSERT INTO lehr_dokumente (person, kategorie, titel, datei, groesse, login, name, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$person, $kategorie, $titel, $datei, strlen($inhalt), (string)$wer['login'], (string)$wer['name'], time()]);
            return (int)self::pdo()->lastInsertId();
        });
    }

    /** @return array{titel:string,pfad:string,person:int}|null */
    public static function dokument(int $id): ?array {
        $st = self::pdo()->prepare('SELECT titel, datei, person FROM lehr_dokumente WHERE id = ?');
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d || !preg_match('/^[0-9a-f]{64}\.pdf$/D', (string)$d['datei']) || !is_file(self::ordner() . '/' . $d['datei'])) return null;
        return ['titel' => (string)$d['titel'], 'pfad' => self::ordner() . '/' . $d['datei'], 'person' => (int)$d['person']];
    }

    public static function dokumentLoeschen(int $id): void {
        // Unter der Schreibsperre: Sonst könnte die gleiche Datei zwischen Zählen und Löschen bei einer anderen Person dazukommen.
        Speicher::gesperrt(static function () use ($id): void {
            $st = self::pdo()->prepare('SELECT datei FROM lehr_dokumente WHERE id = ?');
            $st->execute([$id]);
            $datei = $st->fetchColumn();
            if ($datei === false) throw new InvalidArgumentException('Dieses Dokument gibt es nicht mehr.');
            self::pdo()->prepare('DELETE FROM lehr_dokumente WHERE id = ?')->execute([$id]);
            $st = self::pdo()->prepare('SELECT COUNT(*) FROM lehr_dokumente WHERE datei = ?');
            $st->execute([$datei]);
            if ((int)$st->fetchColumn() === 0 && preg_match('/^[0-9a-f]{64}\.pdf$/D', (string)$datei)) @unlink(self::ordner() . '/' . $datei);
        });
    }
}
