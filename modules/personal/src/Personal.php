<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/** Mitarbeiter (Stammdaten), Vertragsstände mit „gültig ab“ und der Verlauf der Akte. */
final class Personal {
    public const ARTEN = ['mfa' => 'MFA', 'azubi' => 'Auszubildende/r', 'arzt' => 'Ärztin/Arzt', 'sonst' => 'Sonstige'];
    public const MODI = ['tarif' => 'nach Tarif', 'azubi' => 'Ausbildungsvergütung nach Tarif', 'frei' => 'frei vereinbart', 'stunde' => 'Stundenlohn (Bezahlung nach gearbeiteten Stunden)', 'ohne' => 'ohne Gehalt (z. B. Gesellschafterin oder Gesellschafter)'];
    public const SONDER = ['tarif' => 'nach Tarif', 'keine' => 'keine', 'betrag' => 'fester Betrag im Jahr'];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** @var array<string,array{email:string,handy:string}> Kontaktdaten der Konten der Basis (Anmeldename → bestätigte E-Mail-Adresse, Handynummer), siehe kontakte(). */
    public static array $konten = [];
    /** Anmeldename => Farbe der Person (1 … 10) aus dem Benutzerkonto, für die Avatare. */
    public static array $farben = [];

    /**
     * E-Mail-Adresse und Handynummer gehören zum Benutzerkonto (Mein Konto in Praxisherz). Übernimmt sie in die verknüpften Akten
     * (Handynummer ins Feld „Telefon“); ein im Konto leerer Wert lässt den Eintrag der Akte stehen. Liefert die Zahl geänderter Akten.
     * @param list<array> $personen Personenliste der Basis mit „email“ und „handy“ (personen = "kontakt"); ältere Basis ohne diese Felder ändert nichts
     */
    public static function kontakte(array $personen): int {
        self::$konten = [];
        self::$farben = [];
        foreach ($personen as $x) if (is_array($x) && is_string($x['login'] ?? null) && is_int($x['farbe'] ?? null) && $x['farbe'] >= 1 && $x['farbe'] <= 20) self::$farben[$x['login']] = $x['farbe'];
        foreach ($personen as $x) if (is_array($x) && is_string($x['login'] ?? null) && isset($x['email'], $x['handy'])) self::$konten[$x['login']] = ['email' => (string)$x['email'], 'handy' => (string)$x['handy']];
        if (!self::$konten) return 0;
        $n = 0;
        foreach (self::pdo()->query('SELECT id, login, email, telefon FROM mitarbeiter WHERE login <> \'\'')->fetchAll() as $m) {
            $k = self::$konten[$m['login']] ?? null;
            if (!$k) continue;
            $email = $k['email'] !== '' ? $k['email'] : (string)$m['email'];
            $tel = $k['handy'] !== '' ? $k['handy'] : (string)$m['telefon'];
            if ($email === (string)$m['email'] && $tel === (string)$m['telefon']) continue;
            self::pdo()->prepare('UPDATE mitarbeiter SET email = ?, telefon = ? WHERE id = ?')->execute([$email, $tel, (int)$m['id']]);
            self::merken((int)$m['id'], ['login' => (string)$m['login'], 'name' => 'Benutzerkonto'], 'Kontaktdaten aus dem Benutzerkonto übernommen');
            $n++;
        }
        return $n;
    }

    /** Welche Kontaktfelder dieser Akte das Benutzerkonto vorgibt (dort hinterlegt): ['email' => bool, 'telefon' => bool]. */
    public static function ausKonto(string $login): array {
        $k = $login !== '' ? (self::$konten[$login] ?? null) : null;
        return ['email' => $k !== null && $k['email'] !== '', 'telefon' => $k !== null && $k['handy'] !== ''];
    }

    // ---- Eingaben prüfen -------------------------------------------------------------------------------------------------

    /** Einzeilige Angabe, gekürzt geprüft; leer nur mit $leer. */
    public static function zeile(mixed $w, string $was, int $max = 100, bool $leer = false): string {
        $w = is_string($w) ? trim(preg_replace('/\s+/u', ' ', $w) ?? '') : '';
        if (!mb_check_encoding($w, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $w)) throw new InvalidArgumentException($was . ': unzulässige Zeichen.');
        if ($w === '' && !$leer) throw new InvalidArgumentException($was . ' fehlt.');
        if (mb_strlen($w) > $max) throw new InvalidArgumentException($was . ': höchstens ' . $max . ' Zeichen.');
        return $w;
    }

    /** Mehrzeiliger Text (Notizen, Gesprächsinhalt). */
    public static function text(mixed $w, string $was, int $max = 4000): string {
        $w = is_string($w) ? trim(str_replace(["\r\n", "\r"], "\n", $w)) : '';
        if (!mb_check_encoding($w, 'UTF-8') || preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $w)) throw new InvalidArgumentException($was . ': unzulässige Zeichen.');
        if (mb_strlen($w) > $max) throw new InvalidArgumentException($was . ': höchstens ' . $max . ' Zeichen.');
        return $w;
    }

    /** Datum JJJJ-MM-TT oder TT.MM.JJJJ → JJJJ-MM-TT; leer nur mit $leer. */
    public static function datum(mixed $w, string $was, bool $leer = true): string {
        $w = is_string($w) ? trim($w) : '';
        if ($w === '') { if ($leer) return ''; throw new InvalidArgumentException($was . ' fehlt.'); }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $w, $m)) $w = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $w, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 1900 || (int)$m[1] > 2200) throw new InvalidArgumentException($was . ': bitte ein gültiges Datum.');
        return $w;
    }

    /** Betrag „2.540,00“ oder „2540.5“ → Cent. */
    public static function cent(mixed $w, string $was, int $max = 5000000): int {
        $w = is_string($w) ? str_replace([' ', '€', "\u{a0}"], '', trim($w)) : (is_int($w) || is_float($w) ? (string)$w : '');
        if ($w === '') return 0;
        if (str_contains($w, ',')) $w = str_replace(',', '.', str_replace('.', '', $w));
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $w)) throw new InvalidArgumentException($was . ': bitte einen Betrag wie 2540,00.');
        $c = (int)round((float)$w * 100);
        if ($c > $max) throw new InvalidArgumentException($was . ': der Betrag ist zu hoch.');
        return $c;
    }

    /** Zahl mit Komma („38,5“) in Grenzen. */
    public static function zahl(mixed $w, string $was, float $min, float $max): float {
        $w = is_string($w) ? str_replace(',', '.', trim($w)) : (is_int($w) || is_float($w) ? (string)$w : '');
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/D', $w)) throw new InvalidArgumentException($was . ': bitte eine Zahl.');
        $z = (float)$w;
        if ($z < $min || $z > $max) throw new InvalidArgumentException($was . ': zwischen ' . self::komma($min) . ' und ' . self::komma($max) . '.');
        return $z;
    }

    public static function komma(float $z, int $stellen = 2): string { return rtrim(rtrim(number_format($z, $stellen, ',', '.'), '0'), ','); }
    public static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.') . ' €'; }
    public static function d(string $datum): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $datum, $m) ? "$m[3].$m[2].$m[1]" : ''; }

    /** Akademische Titel, die nicht zu den Initialen zählen. Gleich wie View::TITEL der Basis (Test). */
    public const TITEL = '/^(?:(?:dr|prof|priv|doz|pd|dipl|univ|habil|med|dent|vet|rer|nat|phil|psych|mag|medic|physiol|biol|hum|oec|ing|h\.\s?c)[.\-]+)+(?:med|psych|dent)?$|^(?:dr|prof|pd|med)$|^(?-i:[hc])\.$/iu';

    public static function kuerzel(array $m): string {
        // Steht der Titel im Vornamen („Dr. med. Erika“), zählt er nicht
        $vor = array_values(array_filter(preg_split('/\s+/u', trim((string)$m['vorname'])) ?: [], static fn(string $w): bool => $w !== '' && preg_match(self::TITEL, $w) !== 1));
        return mb_strtoupper(mb_substr($vor[0] ?? (string)$m['vorname'], 0, 1) . mb_substr((string)$m['nachname'], 0, 1));
    }

    // ---- Mitarbeiter -----------------------------------------------------------------------------------------------------

    /** @return list<array> alle Mitarbeiter, nach Nachname; $aktiv: true = ohne Ausgeschiedene, false = nur Ausgeschiedene, null = alle */
    public static function liste(?bool $aktiv = true, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $alle = self::pdo()->query('SELECT * FROM mitarbeiter ORDER BY nachname COLLATE NOCASE, vorname COLLATE NOCASE, id')->fetchAll();
        foreach ($alle as &$m) $m = self::ergaenzen($m, $heute);
        unset($m);
        return $aktiv === null ? $alle : array_values(array_filter($alle, fn($m) => $m['aktiv'] === $aktiv));
    }

    public static function mitarbeiter(int $id, ?string $heute = null): ?array {
        $st = self::pdo()->prepare('SELECT * FROM mitarbeiter WHERE id = ?');
        $st->execute([$id]);
        $m = $st->fetch();
        return $m ? self::ergaenzen($m, $heute ?? date('Y-m-d')) : null;
    }

    /** Akte zum Konto der Basis (für „Mein Bereich“). */
    public static function zumLogin(string $login, ?string $heute = null): ?array {
        if ($login === '') return null;
        $st = self::pdo()->prepare('SELECT * FROM mitarbeiter WHERE login = ?');
        $st->execute([$login]);
        $m = $st->fetch();
        return $m ? self::ergaenzen($m, $heute ?? date('Y-m-d')) : null;
    }

    private static function ergaenzen(array $m, string $heute): array {
        $m['id'] = (int)$m['id'];
        $m['name'] = trim($m['vorname'] . ' ' . $m['nachname']);
        $m['aktiv'] = $m['austritt'] === '' || $m['austritt'] >= $heute;
        return $m;
    }

    /**
     * Legt an (id 0) oder ändert die Stammdaten. $logins: Konten der Basis, die verknüpft werden dürfen.
     * $gehalt: Die handelnde Person darf Gehälter sehen. Ohne dieses Recht kann sie ihr eigenes Konto mit keiner Akte verknüpfen –
     * sonst zeigte ihr „Mein Bereich“ das Gehalt und die Unterlagen der fremden Akte.
     */
    public static function speichern(int $id, array $d, array $logins, array $wer, bool $gehalt = true): int {
        $alt = $id > 0 ? self::mitarbeiter($id) : null;
        if ($id > 0 && !$alt) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $art = (string)($d['art'] ?? 'mfa');
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte die Art der Beschäftigung wählen.');
        $login = is_string($d['login'] ?? null) ? trim($d['login']) : '';
        if ($login !== '' && !in_array($login, $logins, true)) throw new InvalidArgumentException('Dieses Konto gibt es in Praxisherz nicht.');
        if (!$gehalt && $login !== '' && $login === (string)($wer['login'] ?? '') && $login !== (string)($alt['login'] ?? ''))
            throw new InvalidArgumentException('Das eigene Konto können Sie nicht selbst mit einer Akte verknüpfen. Bitte eine Person mit dem Recht „Gehalt“ darum bitten.');
        $email = self::zeile($d['email'] ?? '', 'E-Mail', 254, true);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('E-Mail: bitte eine gültige Adresse.');
        $w = [
            'login' => $login, 'vorname' => self::zeile($d['vorname'] ?? '', 'Vorname', 60), 'nachname' => self::zeile($d['nachname'] ?? '', 'Nachname', 60), 'art' => $art,
            'beruf' => self::zeile($d['beruf'] ?? '', 'Tätigkeit', 80, true), 'personalnr' => self::zeile($d['personalnr'] ?? '', 'Personalnummer', 20, true),
            'geburt' => self::datum($d['geburt'] ?? '', 'Geburtsdatum'), 'eintritt' => self::datum($d['eintritt'] ?? '', 'Eintritt'), 'austritt' => self::datum($d['austritt'] ?? '', 'Austritt'),
            'probezeit_bis' => self::datum($d['probezeit_bis'] ?? '', 'Ende der Probezeit'), 'befristet_bis' => self::datum($d['befristet_bis'] ?? '', 'Befristet bis'),
            'berufsjahre_ab' => self::datum($d['berufsjahre_ab'] ?? '', 'Beginn der Berufsjahre'),
            'strasse' => self::zeile($d['strasse'] ?? '', 'Straße', 100, true), 'ort' => self::zeile($d['ort'] ?? '', 'PLZ und Ort', 100, true),
            'telefon' => self::zeile($d['telefon'] ?? '', 'Telefon', 40, true), 'email' => $email, 'notfall' => self::zeile($d['notfall'] ?? '', 'Notfallkontakt', 150, true),
            'notiz' => self::text($d['notiz'] ?? '', 'Notiz', 2000),
        ];
        // Mit einem Konto verknüpft: was dort hinterlegt ist, gilt (die Person pflegt es unter „Mein Konto“); die Akte kann es nicht überschreiben.
        if (($k = $login !== '' ? (self::$konten[$login] ?? null) : null)) {
            if ($k['email'] !== '') $w['email'] = $k['email'];
            if ($k['handy'] !== '') $w['telefon'] = $k['handy'];
        }
        if ($w['austritt'] !== '' && $w['eintritt'] !== '' && $w['austritt'] < $w['eintritt']) throw new InvalidArgumentException('Der Austritt liegt vor dem Eintritt.');
        if ($w['geburt'] !== '' && $w['geburt'] > date('Y-m-d')) throw new InvalidArgumentException('Das Geburtsdatum liegt in der Zukunft.');
        $p = self::pdo();
        if ($login !== '') {
            $st = $p->prepare('SELECT id FROM mitarbeiter WHERE login = ? AND id <> ?');
            $st->execute([$login, $id]);
            if ($st->fetchColumn() !== false) throw new InvalidArgumentException('Dieses Konto ist schon mit einer anderen Akte verknüpft.');
        }
        if ($id > 0) {
            $p->prepare('UPDATE mitarbeiter SET ' . implode(', ', array_map(fn($k) => "$k = :$k", array_keys($w))) . ' WHERE id = :id')->execute($w + ['id' => $id]);
            $geaendert = array_keys(array_filter($w, fn($v, $k) => (string)$alt[$k] !== (string)$v, ARRAY_FILTER_USE_BOTH));
            if ($geaendert) self::merken($id, $wer, 'Stammdaten geändert (' . implode(', ', $geaendert) . ')');
            if ($geaendert) { Besetzungsplan::melden(); Qualifikationen::melden(); }   // Konto, Berufsgruppe, Eintritt oder Austritt
            return $id;
        }
        $p->prepare('INSERT INTO mitarbeiter (' . implode(', ', array_keys($w)) . ', erstellt) VALUES (:' . implode(', :', array_keys($w)) . ', :erstellt)')->execute($w + ['erstellt' => time()]);
        $id = (int)$p->lastInsertId();
        self::merken($id, $wer, 'Akte angelegt');
        Besetzungsplan::melden();
        return $id;
    }

    /** Löscht die Akte samt Verträgen, Nachweisen, Gesprächen, Fristen und Dokumenten (Dateien eingeschlossen). */
    public static function loeschen(int $id): void {
        if (!self::mitarbeiter($id)) return;
        foreach (Dokumente::liste($id) as $d) Dokumente::loeschen((int)$d['id']);
        $p = self::pdo();
        // Änderungsprotokoll und Rohbuchungen der Zeiterfassung bleiben (Nachweis der Arbeitszeit, bis zur eingestellten Aufbewahrungsfrist); dafür den Namen merken.
        $m = self::mitarbeiter($id);
        if ((int)$p->query('SELECT (SELECT COUNT(*) FROM zeit_roh WHERE mitarbeiter = ' . $id . ') + (SELECT COUNT(*) FROM zeit_aenderungen WHERE mitarbeiter = ' . $id . ')')->fetchColumn() > 0)
            $p->prepare('INSERT OR REPLACE INTO zeit_personen (id, name, nummer, geloescht) VALUES (?, ?, ?, ?)')->execute([$id, (string)$m['name'], (string)($m['personalnr'] ?? ''), time()]);
        $p->prepare('DELETE FROM mitarbeiter WHERE id = ?')->execute([$id]);
        $p->prepare('DELETE FROM verlauf WHERE mitarbeiter = ?')->execute([$id]);
        $p->prepare('DELETE FROM werdegang WHERE mitarbeiter = ?')->execute([$id]);
        $p->prepare('DELETE FROM gemeldet WHERE schluessel LIKE ?')->execute(['%:' . $id . ':%']);
        Dienst::personVergessen($id);
        Besetzungsplan::melden();
        Qualifikationen::melden();
    }

    // ---- Verlauf ---------------------------------------------------------------------------------------------------------

    public static function merken(int $mitarbeiter, array $wer, string $text): void {
        self::pdo()->prepare('INSERT INTO verlauf (mitarbeiter, zeit, login, name, text) VALUES (?, ?, ?, ?, ?)')->execute([$mitarbeiter, time(), (string)$wer['login'], (string)$wer['name'], mb_substr($text, 0, 300)]);
    }

    public static function verlauf(int $mitarbeiter, int $max = 200): array {
        $st = self::pdo()->prepare('SELECT zeit, name, text FROM verlauf WHERE mitarbeiter = ? ORDER BY zeit DESC, id DESC LIMIT ' . $max);
        $st->execute([$mitarbeiter]);
        return $st->fetchAll();
    }

    // ---- Vertragsstände --------------------------------------------------------------------------------------------------

    /** @return list<array> alle Stände, jüngster zuerst */
    public static function vertraege(int $mitarbeiter): array {
        $st = self::pdo()->prepare('SELECT * FROM vertraege WHERE mitarbeiter = ? ORDER BY ab DESC');
        $st->execute([$mitarbeiter]);
        return $st->fetchAll();
    }

    /** Der am Stichtag gültige Stand (jüngster mit ab ≤ Stichtag) oder null. */
    public static function vertrag(int $mitarbeiter, ?string $tag = null): ?array {
        $st = self::pdo()->prepare('SELECT * FROM vertraege WHERE mitarbeiter = ? AND ab <= ? ORDER BY ab DESC LIMIT 1');
        $st->execute([$mitarbeiter, $tag ?? date('Y-m-d')]);
        return $st->fetch() ?: null;
    }

    /** Der nächste künftige Stand nach dem Stichtag oder null. */
    public static function vertragKuenftig(int $mitarbeiter, ?string $tag = null): ?array {
        $st = self::pdo()->prepare('SELECT * FROM vertraege WHERE mitarbeiter = ? AND ab > ? ORDER BY ab LIMIT 1');
        $st->execute([$mitarbeiter, $tag ?? date('Y-m-d')]);
        return $st->fetch() ?: null;
    }

    /** Legt einen Stand an oder ändert ihn (id > 0). Je Person und Datum gibt es höchstens einen Stand. */
    public static function vertragSpeichern(int $mitarbeiter, int $id, array $d, array $wer): int {
        $m = self::mitarbeiter($mitarbeiter);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $modus = (string)($d['modus'] ?? 'tarif');
        if (!isset(self::MODI[$modus])) throw new InvalidArgumentException('Bitte wählen, wie das Gehalt bestimmt wird.');
        $sonder = (string)($d['sonder'] ?? 'tarif');
        if (!isset(self::SONDER[$sonder])) throw new InvalidArgumentException('Bitte die Sonderzahlung wählen.');
        // Tarif und Gruppe in einem Feld („aerzte:2“); ohne dieses Feld wie bisher die Tätigkeitsgruppe des MFA-Tarifs
        $bereich = 'mfa';
        if (is_string($d['tg'] ?? null) && preg_match('/^([a-z]{2,10}):(\d{1,2})$/D', $d['tg'], $tg)) { $bereich = $tg[1]; $d['gruppe'] = $tg[2]; }
        if (!isset(Tarif::BEREICHE[$bereich])) throw new InvalidArgumentException('Diesen Tarif gibt es nicht.');
        if ($modus !== 'tarif') $bereich = 'mfa';
        $gruppenMax = $modus === 'tarif' ? Tarif::gruppen(Tarif::gueltig(null, $bereich)) : Tarif::GRUPPEN;
        $w = [
            'tarif' => $bereich,
            'ab' => self::datum($d['ab'] ?? '', 'Gültig ab', false), 'stunden' => self::zahl($d['stunden'] ?? '', 'Wochenstunden', 0.5, 60),
            'tage' => (int)self::zahl($d['tage'] ?? '5', 'Arbeitstage je Woche', 1, 7), 'urlaub' => (int)self::zahl($d['urlaub'] ?? '0', 'Urlaubstage', 0, 60),
            'modus' => $modus, 'gruppe' => (int)self::zahl($d['gruppe'] ?? '1', 'Gruppe', 1, $gruppenMax),
            'gehalt_cent' => $modus === 'frei' ? self::cent($d['gehalt'] ?? '', 'Monatsgehalt') : 0, 'lohn_cent' => $modus === 'stunde' ? self::cent($d['lohn'] ?? '', 'Stundenlohn', 50000) : 0, 'zulage_cent' => self::cent($d['zulage'] ?? '', 'Zulage', 1000000),
            'sonder' => $sonder, 'sonder_cent' => $sonder === 'betrag' ? self::cent($d['sonder_betrag'] ?? '', 'Sonderzahlung') : 0,
            'minijob' => ($d['minijob'] ?? '') === '1' ? 1 : 0, 'notiz' => self::zeile($d['notiz'] ?? '', 'Notiz', 200, true),
            'urlaub_voll' => ($d['urlaub_voll'] ?? '') === '1' ? 1 : 0,
            'urlaub_sb' => trim((string)($d['urlaub_sb'] ?? '')) === '' ? 0 : (int)self::zahl($d['urlaub_sb'], 'Zuschlag wegen Behinderung', 0, 10),
            'urlaub_alter' => trim((string)($d['urlaub_alter'] ?? '')) === '' ? -1 : (int)self::zahl($d['urlaub_alter'], 'Zuschlag wegen Alter', 0, 10),
            'urlaub_extra' => trim((string)($d['urlaub_extra'] ?? '')) === '' ? 0 : (int)self::zahl($d['urlaub_extra'], 'Weitere Urlaubstage', 0, 30),
            'urlaub_extra_text' => self::zeile($d['urlaub_extra_text'] ?? '', 'Bezeichnung der weiteren Urlaubstage', 60, true),
        ];
        // Heiligabend und Silvester: leer = Vorgabe (nach Tarif, sonst Einstellung der Praxis)
        foreach (['h2412' => 'Heiligabend', 'h3112' => 'Silvester'] as $n => $was) {
            $x = is_string($d[$n] ?? '') ? (string)($d[$n] ?? '') : '?';
            if ($x !== '' && !isset(Urlaub::HALBTAGE[$x])) throw new InvalidArgumentException($was . ': bitte wählen, wie der Tag zählt.');
            $w[$n] = $x;
        }
        // Ohne Gehalt (Gesellschafterin/Gesellschafter): nur Stunden, Arbeitstage und Urlaub – keine Beträge, keine Sonderzahlung
        if ($modus === 'ohne') $w = ['zulage_cent' => 0, 'sonder' => 'keine', 'sonder_cent' => 0, 'minijob' => 0] + $w;
        // Arbeitstage als Wochentage (1 = Mo); sind welche gewählt, bestimmen sie die Zahl der Arbeitstage.
        $wt = array_values(array_unique(array_filter(array_map('intval', is_array($d['wt'] ?? null) ? $d['wt'] : []), fn($t) => $t >= 1 && $t <= 7)));
        sort($wt);
        $w['wochentage'] = implode(',', $wt);
        if ($wt) $w['tage'] = count($wt);
        // Feste Stunden je Wochentag (z. B. Mo 8, Di 6): sie bestimmen dann die Arbeitstage und müssen zusammen die Wochenstunden ergeben.
        $ts = [];
        foreach (is_array($d['ts'] ?? null) ? $d['ts'] : [] as $n => $roh) {
            $n = (int)$n;
            $t = is_string($roh) ? trim($roh) : '';
            if ($n < 1 || $n > 7 || $t === '') continue;
            if (preg_match('/^([0-9]{1,2}):([0-5][0-9])$/D', $t, $x)) $min = (int)$x[1] * 60 + (int)$x[2];
            elseif (preg_match('/^[0-9]{1,2}(?:[.,][0-9]{1,2})?$/D', $t)) $min = (int)round((float)str_replace(',', '.', $t) * 60);
            else throw new InvalidArgumentException('Stunden am ' . Urlaub::WOCHENTAGE[$n] . ' bitte als 8 oder 7,5 oder 7:30 eintragen.');
            if ($min > 960) throw new InvalidArgumentException('Stunden am ' . Urlaub::WOCHENTAGE[$n] . ': höchstens 16.');
            if ($min > 0) $ts[$n] = $min;
        }
        ksort($ts);
        if ($ts && array_sum($ts) !== (int)round($w['stunden'] * 60)) {
            throw new InvalidArgumentException('Die Stunden je Tag ergeben zusammen ' . self::komma(array_sum($ts) / 60) . ' Stunden, eingetragen sind ' . self::komma($w['stunden']) . ' Wochenstunden. Bitte angleichen.');
        }
        $w['tagstunden'] = implode(',', array_map(fn($n, $min) => $n . ':' . $min, array_keys($ts), $ts));
        if ($ts) { $w['wochentage'] = implode(',', array_keys($ts)); $w['tage'] = count($ts); }
        if ($modus === 'frei' && $w['gehalt_cent'] <= 0) throw new InvalidArgumentException('Bitte das vereinbarte Monatsgehalt eintragen.');
        if ($modus === 'stunde' && $w['lohn_cent'] <= 0) throw new InvalidArgumentException('Bitte den vereinbarten Stundenlohn eintragen.');
        if ($modus === 'tarif' && $m['berufsjahre_ab'] === '') throw new InvalidArgumentException('Für das Tarifgehalt fehlt in den Stammdaten der Beginn der Berufsjahre.');
        if ($modus === 'azubi' && $m['eintritt'] === '') throw new InvalidArgumentException('Für die Ausbildungsvergütung fehlt in den Stammdaten der Eintritt (Beginn der Ausbildung).');
        $p = self::pdo();
        $st = $p->prepare('SELECT id FROM vertraege WHERE mitarbeiter = ? AND ab = ? AND id <> ?');
        $st->execute([$mitarbeiter, $w['ab'], $id]);
        if ($st->fetchColumn() !== false) throw new InvalidArgumentException('Zu diesem Datum gibt es schon einen Stand. Bitte diesen ändern.');
        $w += ['login' => (string)$wer['login'], 'name' => (string)$wer['name'], 'zeit' => time()];
        if ($id > 0) {
            $st = $p->prepare('UPDATE vertraege SET ' . implode(', ', array_map(fn($k) => "$k = :$k", array_keys($w))) . ' WHERE id = :id AND mitarbeiter = :ma');
            $st->execute($w + ['id' => $id, 'ma' => $mitarbeiter]);
            if ($st->rowCount() === 0) throw new InvalidArgumentException('Diesen Stand gibt es nicht mehr.');
            self::merken($mitarbeiter, $wer, 'Vertragsstand ab ' . self::d($w['ab']) . ' geändert');
            Besetzungsplan::melden();   // Arbeitstage
            return $id;
        }
        $p->prepare('INSERT INTO vertraege (mitarbeiter, ' . implode(', ', array_keys($w)) . ') VALUES (:ma, :' . implode(', :', array_keys($w)) . ')')->execute($w + ['ma' => $mitarbeiter]);
        $neu = (int)$p->lastInsertId();
        self::merken($mitarbeiter, $wer, 'Vertragsstand ab ' . self::d($w['ab']) . ' angelegt (' . self::komma($w['stunden']) . ' Std./Woche)');
        Besetzungsplan::melden();
        return $neu;
    }

    public static function vertragLoeschen(int $id, array $wer): int {
        $st = self::pdo()->prepare('SELECT mitarbeiter, ab FROM vertraege WHERE id = ?');
        $st->execute([$id]);
        $v = $st->fetch();
        if (!$v) throw new InvalidArgumentException('Diesen Stand gibt es nicht mehr.');
        self::pdo()->prepare('DELETE FROM vertraege WHERE id = ?')->execute([$id]);
        self::merken((int)$v['mitarbeiter'], $wer, 'Vertragsstand ab ' . self::d((string)$v['ab']) . ' gelöscht');
        Besetzungsplan::melden();
        return (int)$v['mitarbeiter'];
    }
}
