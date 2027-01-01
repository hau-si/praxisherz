<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Stellen ausschreiben und Bewerbungen bis zur Einstellung (Recht „bewerbungen“; Auftrag des Nutzers 13.12.2026, Übersicht Entwurf C,
 * einzelne Bewerbung Entwurf B). Schritte: Eingang → Gespräch → Probearbeiten → Angebot → Eingestellt; daneben Absage.
 * Stellen mit „auf der Homepage“ gehen über den Austauschordner homepage_personal an das Modul Homepage (stellen.json); Bewerbungen von der
 * Homepage (auch für die Lehrpraxis, `platz`) kommen dort als bewerbung/<kennung>.json mit PDFs zurück; Auffälliges liegt zuerst unter „Verdacht“. Abgesagte Bewerbungen werden nach der Löschfrist „bewerbungen“ gelöscht.
 */
final class Bewerbungen {
    public static string $austausch = '/var/spool/praxisherz/austausch/homepage_personal';
    /** Für Tests: fester Zeitpunkt. */
    public static ?int $jetzt = null;

    public const ARTEN = ['mfa' => 'Medizinische Fachangestellte (MFA)', 'wba' => 'Ärztin/Arzt in Weiterbildung', 'arzt' => 'Fachärztin/Facharzt', 'azubi' => 'Ausbildung MFA', 'sonst' => 'Sonstige Stelle'];
    /** Art der Stelle → Art der Personalakte beim Einstellen. */
    public const AKTE_ART = ['mfa' => 'mfa', 'wba' => 'arzt', 'arzt' => 'arzt', 'azubi' => 'azubi', 'sonst' => 'sonst'];
    public const UMFANG = ['voll' => 'Vollzeit', 'teil' => 'Teilzeit', 'voll_teil' => 'Vollzeit oder Teilzeit', 'minijob' => 'Minijob', 'ausbildung' => 'Ausbildung'];
    /** Für die Jobsuche (schema.org employmentType). */
    public const UMFANG_SCHEMA = ['voll' => ['FULL_TIME'], 'teil' => ['PART_TIME'], 'voll_teil' => ['FULL_TIME', 'PART_TIME'], 'minijob' => ['PART_TIME'], 'ausbildung' => ['FULL_TIME']];
    public const SCHRITTE = ['eingang' => 'Eingang', 'gespraech' => 'Gespräch', 'probe' => 'Probearbeiten', 'angebot' => 'Angebot', 'eingestellt' => 'Eingestellt'];
    public const QUELLEN = ['homepage' => 'Homepage', 'email' => 'E-Mail', 'post' => 'Post', 'hand' => 'persönlich'];
    public const MAX_DATEIEN = 10;
    public const MAX_STELLEN = 20;
    public const TEXT_MAX = 3000;
    public const KNOPF = 'Bewerbung schicken';
    public const KNOPF_MAX = 40;
    /** Stehen auf der Seite „Homepage“ von Anfang an ausgeschaltet in der Liste. */
    public const FERTIG = ['wba', 'arzt'];
    /** Zusätzliche freiwillige Angaben bei ärztlichen Stellen (Formular der Homepage) → höchste Länge; Umfang: voll | teil. */
    public const ANGABEN = ['fach' => 80, 'ab' => 60, 'ziele' => Lehrpraxis::ZIELE_MAX];
    public const MONATE_MAX = 240;

    /** Vorlagen zum Ausschreiben (eigene Texte, ohne Gewähr; die Praxis passt sie an). */
    public const VORLAGEN = [
        'mfa' => ['titel' => 'Medizinische Fachangestellte (m/w/d)', 'art' => 'mfa', 'umfang' => 'voll_teil',
            'text' => 'Wir suchen Verstärkung für unser Praxisteam: eine Medizinische Fachangestellte oder einen Medizinischen Fachangestellten – gern auch nach der Elternzeit oder zum Wiedereinstieg.',
            'aufgaben' => "Empfang, Terminvergabe und Telefon\nAssistenz in der Sprechstunde\nBlutentnahmen, EKG, Lungenfunktion, Impfungen nach Anweisung\nAbrechnung und Praxisorganisation",
            'profil' => "Abgeschlossene Ausbildung als MFA oder Arzthelferin/Arzthelfer\nFreundlicher Umgang mit Patientinnen und Patienten\nSorgfalt und Freude an der Arbeit im Team",
            'bieten' => "Bezahlung nach Tarifvertrag für MFA\nPlanbare Arbeitszeiten ohne Nachtdienste\nFortbildungen, die wir unterstützen\nEin herzliches, eingespieltes Team"],
        'wba' => ['titel' => 'Ärztin/Arzt in Weiterbildung Allgemeinmedizin (m/w/d)', 'art' => 'wba', 'umfang' => 'voll_teil',
            'text' => 'Für die ambulante Weiterbildung in der Allgemeinmedizin bieten wir eine Stelle in unserer Praxis. Eine Weiterbildungsbefugnis liegt vor.',
            'aufgaben' => "Eigene Sprechstunde mit Rückhalt durch erfahrene Kolleginnen und Kollegen\nHausbesuche und Betreuung in Pflegeheimen\nVorsorge, Impfungen, Chronikerprogramme\nSonographie und Funktionsdiagnostik",
            'profil' => "Approbation als Ärztin oder Arzt\nInteresse an der hausärztlichen Versorgung\nTeamgeist und Verantwortungsbewusstsein",
            'bieten' => "Strukturierte Weiterbildung mit festen Besprechungen\nVergütung angelehnt an den Tarifvertrag; Förderung der Weiterbildung Allgemeinmedizin\nFlexible Arbeitszeitmodelle\nFortbildungen und Kurse"],
        'arzt' => ['titel' => 'Fachärztin/Facharzt für Allgemeinmedizin oder Innere Medizin (m/w/d)', 'art' => 'arzt', 'umfang' => 'voll_teil',
            'text' => 'Für unsere Praxis suchen wir ärztliche Verstärkung. Zeitpunkt, Umfang und Schwerpunkte besprechen wir gern persönlich.',
            'aufgaben' => "Eigene Sprechstunde\nHausbesuche und Betreuung in Pflegeheimen\nVorsorge, Impfungen, Chronikerprogramme\nSonographie und Funktionsdiagnostik",
            'profil' => "Facharztanerkennung für Allgemeinmedizin oder Innere Medizin\nFreude an der hausärztlichen Versorgung\nKollegiale Zusammenarbeit im Team",
            'bieten' => "Ein eingespieltes Praxisteam\nKollegialer Austausch und gemeinsame Fallbesprechungen\nArbeitszeiten nach Absprache\nZeit für Fortbildungen"],
        'azubi' => ['titel' => 'Ausbildung zur/zum Medizinischen Fachangestellten (m/w/d)', 'art' => 'azubi', 'umfang' => 'ausbildung',
            'text' => 'Sie möchten einen Beruf mit Menschen und Medizin lernen? Wir bilden Medizinische Fachangestellte aus.',
            'aufgaben' => "Empfang und Terminvergabe kennenlernen\nAssistenz bei Untersuchungen\nLabor, Blutentnahmen und Hygiene\nPraxisorganisation und Abrechnung",
            'profil' => "Guter mittlerer Schulabschluss oder Abitur\nFreundlichkeit und Interesse an Medizin\nZuverlässigkeit",
            'bieten' => "Ausbildungsvergütung nach Tarifvertrag\nFeste Ansprechpartnerin während der ganzen Ausbildung\nGute Aussicht auf Übernahme"],
        'reinigung' => ['titel' => 'Reinigungskraft (m/w/d) auf Minijob-Basis', 'art' => 'sonst', 'umfang' => 'minijob',
            'text' => 'Für die Reinigung unserer Praxisräume suchen wir Unterstützung.',
            'aufgaben' => "Reinigung der Praxisräume nach Hygieneplan\nWäsche und Verbrauchsmaterial",
            'profil' => "Gründlichkeit und Zuverlässigkeit\nArbeit nach Sprechstundenende",
            'bieten' => "Feste Zeiten nach Absprache\nFaire Bezahlung"],
    ];

    /** E-Mail-Vorlagen je Schritt; Platzhalter {vorname} {nachname} {stelle} {termin} {praxis}. */
    public const MAILS = [
        'eingang' => ['Ihre Bewerbung: {stelle}', "Guten Tag {vorname} {nachname},\n\nvielen Dank für Ihre Bewerbung als {stelle}. Ihre Unterlagen sind bei uns angekommen. Wir melden uns, sobald wir sie gesichtet haben.\n\nMit freundlichen Grüßen\n{praxis}"],
        'gespraech' => ['Einladung zum Gespräch: {stelle}', "Guten Tag {vorname} {nachname},\n\nwir möchten Sie gern kennenlernen und laden Sie zu einem Gespräch ein: {termin}.\n\nBitte geben Sie uns kurz Bescheid, ob der Termin passt.\n\nMit freundlichen Grüßen\n{praxis}"],
        'probe' => ['Einladung zum Probearbeiten: {stelle}', "Guten Tag {vorname} {nachname},\n\nvielen Dank für das angenehme Gespräch. Wir laden Sie herzlich zum Probearbeiten ein: {termin}.\n\nMit freundlichen Grüßen\n{praxis}"],
        'angebot' => ['Unser Angebot: {stelle}', "Guten Tag {vorname} {nachname},\n\nwir freuen uns, Ihnen die Stelle als {stelle} anbieten zu können. Den Vertrag besprechen wir gern persönlich.\n\nMit freundlichen Grüßen\n{praxis}"],
        'absage' => ['Ihre Bewerbung: {stelle}', "Guten Tag {vorname} {nachname},\n\nvielen Dank für Ihr Interesse an unserer Praxis. Wir haben uns für eine andere Bewerbung entschieden. Ihre Unterlagen löschen wir nach Ablauf der gesetzlichen Frist.\n\nWir wünschen Ihnen für Ihren weiteren Weg alles Gute.\n\nMit freundlichen Grüßen\n{praxis}"],
    ];

    private static function pdo(): \PDO { return Speicher::pdo(); }
    public static function jetzt(): int { return self::$jetzt ?? time(); }
    public static function ordner(): string { return Speicher::$data . '/bewerbungen'; }
    public static function homepageDa(): bool { return @is_dir(self::$austausch); }

    // ---- Stellen -----------------------------------------------------------------------------------------------------------

    /** @return list<array> Stellen, offene zuerst; mit Zahl der laufenden Bewerbungen. */
    public static function stellen(bool $archiv = false): array {
        $st = self::pdo()->prepare("SELECT s.*, (SELECT COUNT(*) FROM bewerbungen b WHERE b.stelle = s.id AND b.stand NOT IN ('abgesagt', 'eingestellt')) AS laufend
            FROM stellen s WHERE s.archiv = ? ORDER BY s.online DESC, s.geaendert DESC, s.id DESC");
        $st->execute([$archiv ? 1 : 0]);
        return array_map(self::stelleForm(...), $st->fetchAll());
    }

    public static function stelle(int $id): ?array {
        $st = self::pdo()->prepare('SELECT s.*, 0 AS laufend FROM stellen s WHERE s.id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? self::stelleForm($r) : null;
    }

    private static function stelleForm(array $r): array {
        foreach (['id', 'online', 'archiv', 'erstellt', 'geaendert', 'laufend'] as $f) $r[$f] = (int)($r[$f] ?? 0);
        return $r;
    }

    public static function stelleSpeichern(int $id, array $d): int {
        if ($id > 0 && !self::stelle($id)) throw new InvalidArgumentException('Diese Stelle gibt es nicht mehr.');
        $art = (string)($d['art'] ?? '');
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte die Art der Stelle wählen.');
        $umfang = (string)($d['umfang'] ?? '');
        if (!isset(self::UMFANG[$umfang])) throw new InvalidArgumentException('Bitte den Umfang wählen.');
        $w = ['titel' => Personal::zeile($d['titel'] ?? '', 'Titel der Stelle', 100), 'art' => $art, 'umfang' => $umfang,
            'stunden' => Personal::zeile($d['stunden'] ?? '', 'Stunden', 40, true), 'beginn' => Personal::datum($d['beginn'] ?? '', 'Beginn'),
            'bis' => Personal::datum($d['bis'] ?? '', 'Ausgeschrieben bis'), 'text' => Personal::text($d['text'] ?? '', 'Einleitung', self::TEXT_MAX),
            'aufgaben' => Personal::text($d['aufgaben'] ?? '', 'Aufgaben', self::TEXT_MAX), 'profil' => Personal::text($d['profil'] ?? '', 'Profil', self::TEXT_MAX),
            'bieten' => Personal::text($d['bieten'] ?? '', 'Wir bieten', self::TEXT_MAX), 'kontakt' => Personal::zeile($d['kontakt'] ?? '', 'Ansprechperson', 150, true),
            'knopf' => Personal::zeile($d['knopf'] ?? '', 'Knopf', self::KNOPF_MAX, true),
            'online' => array_key_exists('online', $d) || $id === 0 ? (int)!empty($d['online']) : self::stelle($id)['online']];
        if ($w['text'] === '' && $w['aufgaben'] === '') throw new InvalidArgumentException('Bitte eine Einleitung oder die Aufgaben beschreiben.');
        if ($w['bis'] !== '' && $w['bis'] < date('Y-m-d', self::jetzt())) throw new InvalidArgumentException('„Ausgeschrieben bis“ liegt in der Vergangenheit.');
        if ($id === 0 && count(self::stellen()) >= self::MAX_STELLEN) throw new InvalidArgumentException('Höchstens ' . self::MAX_STELLEN . ' offene Stellen. Bitte alte ins Archiv legen.');
        $jetzt = self::jetzt();
        if ($id > 0) {
            $alt = self::stelle($id);
            $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($w)));
            // „Online seit“ nur beim Einschalten neu setzen (Google wertet das Datum der Veröffentlichung).
            self::pdo()->prepare("UPDATE stellen SET $set, geaendert = ?, online_seit = ? WHERE id = ?")
                ->execute([...array_values($w), $jetzt, $w['online'] && !$alt['online'] ? $jetzt : (int)$alt['online_seit'], $id]);
        } else {
            self::pdo()->prepare('INSERT INTO stellen (' . implode(', ', array_keys($w)) . ', archiv, erstellt, geaendert, online_seit) VALUES (' . str_repeat('?, ', count($w)) . '0, ?, ?, ?)')
                ->execute([...array_values($w), $jetzt, $jetzt, $w['online'] ? $jetzt : 0]);
            $id = (int)self::pdo()->lastInsertId();
        }
        self::stellenMelden();
        return $id;
    }

    /** Stellen aus FERTIG einmal ausgeschaltet anlegen; nicht, wenn es schon eine dieser Art gibt. Gelöschte kommen nicht wieder. */
    public static function fertigeStellen(): void {
        if (Speicher::einstellung('stellen_fertig', '') !== '') return;
        Speicher::einstellen('stellen_fertig', '1');
        $da = self::pdo()->query('SELECT DISTINCT art FROM stellen')->fetchAll(\PDO::FETCH_COLUMN);
        foreach (array_diff(self::FERTIG, $da) as $art) if (count(self::stellen()) < self::MAX_STELLEN) self::stelleSpeichern(0, self::VORLAGEN[$art]);
    }

    public static function stelleOnline(int $id, bool $an): void {
        $s = self::stelle($id);
        if (!$s) throw new InvalidArgumentException('Diese Stelle gibt es nicht mehr.');
        if ($s['archiv']) throw new InvalidArgumentException('Die Stelle liegt im Archiv.');
        self::pdo()->prepare('UPDATE stellen SET online = ?, online_seit = ?, geaendert = ? WHERE id = ?')->execute([$an ? 1 : 0, $an && !$s['online'] ? self::jetzt() : (int)$s['online_seit'], self::jetzt(), $id]);
        self::stellenMelden();
    }

    public static function stelleArchiv(int $id, bool $archiv): void {
        if (!self::stelle($id)) throw new InvalidArgumentException('Diese Stelle gibt es nicht mehr.');
        self::pdo()->prepare('UPDATE stellen SET archiv = ?, online = ?, geaendert = ? WHERE id = ?')->execute([$archiv ? 1 : 0, $archiv ? 0 : self::stelle($id)['online'], self::jetzt(), $id]);
        self::stellenMelden();
    }

    public static function stelleLoeschen(int $id): void {
        if (!self::stelle($id)) throw new InvalidArgumentException('Diese Stelle gibt es nicht mehr.');
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM bewerbungen WHERE stelle = ?');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) throw new InvalidArgumentException('Zu dieser Stelle gibt es Bewerbungen. Bitte die Stelle ins Archiv legen.');
        self::pdo()->prepare('DELETE FROM stellen WHERE id = ?')->execute([$id]);
        self::stellenMelden();
    }

    /** Was in einer Liste steht (Aufgaben, Profil, Wir bieten): eine Zeile je Punkt, führende Striche weg. @return list<string> */
    public static function punkte(string $text): array {
        $o = [];
        foreach (explode("\n", $text) as $z) if (($z = trim(ltrim(trim($z), '-–•* '))) !== '') $o[] = $z;
        return array_slice($o, 0, 20);
    }

    /** Text zum Kopieren für Stellenbörsen (Arbeitsagentur, Indeed): reiner Text. */
    public static function textFuerBoersen(array $s, string $praxis): string {
        $abschnitt = static function (string $titel, string $text): string {
            $p = self::punkte($text);
            return $p ? "\n\n" . $titel . "\n- " . implode("\n- ", $p) : '';
        };
        $kopf = $s['titel'] . "\n" . self::UMFANG[$s['umfang']] . ($s['stunden'] !== '' ? ', ' . $s['stunden'] : '') . ($s['beginn'] !== '' ? ', ab ' . Personal::d($s['beginn']) : ', ab sofort')
            . ($praxis !== '' ? "\n" . $praxis : '');
        return trim($kopf . ($s['text'] !== '' ? "\n\n" . $s['text'] : '') . $abschnitt('Ihre Aufgaben', $s['aufgaben']) . $abschnitt('Ihr Profil', $s['profil'])
            . $abschnitt('Wir bieten', $s['bieten']) . ($s['kontakt'] !== '' ? "\n\nIhre Ansprechperson: " . $s['kontakt'] : ''));
    }

    /**
     * Offene Stellen mit „auf der Homepage“ an das Modul Homepage melden (stellen.json, nur wenn sich etwas geändert hat). Nur Texte der
     * Ausschreibung, nie Bewerbungen. Dazu die eingeschalteten Lehrplätze mit den freien Wochen (nur Montage, nie Namen).
     */
    public static function stellenMelden(): void {
        if (!self::homepageDa()) return;
        $heute = date('Y-m-d', self::jetzt());
        $liste = [];
        foreach (self::stellen() as $s) {
            if (!$s['online'] || ($s['bis'] !== '' && $s['bis'] < $heute)) continue;
            $liste[] = ['id' => $s['id'], 'titel' => $s['titel'], 'art' => $s['art'], 'umfang' => $s['umfang'], 'arbeitszeit' => self::UMFANG_SCHEMA[$s['umfang']],
                'stunden' => $s['stunden'], 'beginn' => $s['beginn'], 'bis' => $s['bis'], 'seit' => date('Y-m-d', (int)$s['online_seit'] ?: self::jetzt()),
                'text' => $s['text'], 'aufgaben' => self::punkte($s['aufgaben']), 'profil' => self::punkte($s['profil']), 'bieten' => self::punkte($s['bieten']), 'kontakt' => $s['kontakt'],
                'knopf' => $s['knopf'] !== '' ? $s['knopf'] : self::KNOPF];
        }
        $inhalt = json_encode(['format' => 1, 'stellen' => $liste, 'lehre' => Lehrpraxis::fuerHomepage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $datei = self::$austausch . '/stellen.json';
        if (@is_file($datei) && (string)@file_get_contents($datei) === $inhalt) return;
        $tmp = self::$austausch . '/.stellen.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); return; }
        @chmod($tmp, 0660);
        if (!@rename($tmp, $datei)) @unlink($tmp);
    }

    // ---- Bewerbungen --------------------------------------------------------------------------------------------------------

    /** @return list<array> laufende (ohne $abgeschlossen) bzw. eingestellte und abgesagte; neueste zuerst. */
    public static function liste(?int $stelle = null, bool $abgeschlossen = false): array {
        $sql = "SELECT b.*, s.titel AS stelle_titel, (SELECT COUNT(*) FROM bewerbung_dateien d WHERE d.bewerbung = b.id) AS dateien FROM bewerbungen b LEFT JOIN stellen s ON s.id = b.stelle
            WHERE b.stand " . ($abgeschlossen ? "IN ('abgesagt', 'eingestellt')" : "NOT IN ('abgesagt', 'eingestellt')") . ($stelle !== null ? ' AND b.stelle = ?' : '') . ' ORDER BY b.eingang DESC, b.id DESC';
        $st = self::pdo()->prepare($sql);
        $st->execute($stelle !== null ? [$stelle] : []);
        return array_map(self::form(...), $st->fetchAll());
    }

    public static function bewerbung(int $id): ?array {
        $st = self::pdo()->prepare('SELECT b.*, s.titel AS stelle_titel, 0 AS dateien FROM bewerbungen b LEFT JOIN stellen s ON s.id = b.stelle WHERE b.id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? self::form($r) : null;
    }

    private static function form(array $r): array {
        foreach (['id', 'stelle', 'eingang', 'bestaetigt', 'bewertung', 'akte', 'abgesagt', 'dateien'] as $f) $r[$f] = (int)($r[$f] ?? 0);
        $r['angaben'] = (array)json_decode((string)($r['angaben'] ?? ''), true);
        $r['name'] = trim($r['vorname'] . ' ' . $r['nachname']);
        $r['stelle_titel'] = (string)($r['stelle_titel'] ?? '') !== '' ? (string)$r['stelle_titel'] : 'Initiativbewerbung';
        return $r;
    }

    /** @return array<int,int> neue Bewerbungen je Stelle */
    public static function neueJeStelle(): array {
        return array_map('intval', self::pdo()->query("SELECT stelle, COUNT(*) FROM bewerbungen WHERE stand = 'eingang' AND gesehen = 0 GROUP BY stelle")->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /** Angaben zu ärztlichen Stellen als [Bezeichnung => Text], nur Ausgefülltes. */
    public static function angabenText(array $a): array {
        return array_filter(['Fachgebiet' => (string)($a['fach'] ?? ''), 'Bisherige Weiterbildung' => is_int($a['monate'] ?? null) ? $a['monate'] . ($a['monate'] === 1 ? ' Monat' : ' Monate') : '',
            'Ab wann' => (string)($a['ab'] ?? ''), 'Umfang' => self::UMFANG[$a['umfang'] ?? ''] ?? '', 'Persönliche Ziele' => (string)($a['ziele'] ?? '')], static fn($t) => $t !== '');
    }

    /** Genannter Beginn als JJJJ-MM-TT, wenn er ein Datum ist („01.04.2027“), sonst ''. */
    public static function eintrittVorschlag(array $a): string {
        return preg_match('/(?<!\d)(\d{1,2})\.(\d{1,2})\.(20\d{2})(?!\d)/', (string)($a['ab'] ?? ''), $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? sprintf('%s-%02d-%02d', $m[3], $m[2], $m[1]) : '';
    }

    /** Neue (unbestätigte) Bewerbungen für Zähler und Hinweise. */
    public static function neue(): int {
        return (int)self::pdo()->query("SELECT COUNT(*) FROM bewerbungen WHERE stand = 'eingang' AND gesehen = 0")->fetchColumn();
    }

    public static function gesehen(int $id): void { self::pdo()->prepare('UPDATE bewerbungen SET gesehen = 1 WHERE id = ?')->execute([$id]); }

    /** Bewerbung von Hand eintragen (E-Mail, Post, persönlich) oder aus dem Austauschordner. */
    public static function anlegen(array $d, array $wer, string $quelle = 'hand', string $extern = ''): int {
        if (!isset(self::QUELLEN[$quelle])) throw new InvalidArgumentException('Unbekannte Herkunft.');
        $stelle = (int)($d['stelle'] ?? 0);
        if ($stelle > 0 && !self::stelle($stelle)) $stelle = 0;
        $email = Personal::zeile($d['email'] ?? '', 'E-Mail', 254, true);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('E-Mail: bitte eine gültige Adresse.');
        $telefon = Personal::zeile($d['telefon'] ?? '', 'Telefon', 40, true);
        if ($telefon !== '' && !preg_match('/^[0-9 +()\/.-]{3,40}$/D', $telefon)) throw new InvalidArgumentException('Telefon: nur Ziffern, Leerzeichen und + ( ) / . -');
        $jetzt = self::jetzt();
        self::pdo()->prepare('INSERT INTO bewerbungen (stelle, vorname, nachname, email, telefon, nachricht, quelle, stand, eingang, extern, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$stelle, Personal::zeile($d['vorname'] ?? '', 'Vorname', 60), Personal::zeile($d['nachname'] ?? '', 'Nachname', 60), $email, $telefon,
                Personal::text($d['nachricht'] ?? '', 'Nachricht', 4000), $quelle, 'eingang', $jetzt, $extern, '']);
        $id = (int)self::pdo()->lastInsertId();
        self::verlauf($id, 'Bewerbung eingegangen (' . self::QUELLEN[$quelle] . ')', $wer);
        return $id;
    }

    public static function verlauf(int $id, string $text, array $wer): void {
        self::pdo()->prepare('INSERT INTO bewerbung_verlauf (bewerbung, zeit, text, name) VALUES (?, ?, ?, ?)')->execute([$id, self::jetzt(), mb_substr($text, 0, 300), (string)($wer['name'] ?? '')]);
    }

    /** @return list<array{zeit:int,text:string,name:string}> */
    public static function verlaufListe(int $id): array {
        $st = self::pdo()->prepare('SELECT zeit, text, name FROM bewerbung_verlauf WHERE bewerbung = ? ORDER BY zeit, id');
        $st->execute([$id]);
        return array_map(static fn($r) => ['zeit' => (int)$r['zeit'], 'text' => (string)$r['text'], 'name' => (string)$r['name']], $st->fetchAll());
    }

    /** E-Mail und Telefon ändern (fehlte beim Eintragen, Tippfehler); im Verlauf steht nur, dass etwas geändert wurde. */
    public static function kontakt(int $id, array $d, array $wer): void {
        $b = self::bewerbung($id) ?? throw new InvalidArgumentException('Diese Bewerbung gibt es nicht mehr.');
        if ($b['stand'] === 'eingestellt') throw new InvalidArgumentException('Diese Person ist eingestellt; die Kontaktdaten stehen jetzt in der Personalakte.');
        $email = Personal::zeile($d['email'] ?? '', 'E-Mail', 254, true);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('E-Mail: bitte eine gültige Adresse.');
        $telefon = Personal::zeile($d['telefon'] ?? '', 'Telefon', 40, true);
        if ($email === $b['email'] && $telefon === $b['telefon']) return;
        self::pdo()->prepare('UPDATE bewerbungen SET email = ?, telefon = ? WHERE id = ?')->execute([$email, $telefon, $id]);
        self::verlauf($id, 'Kontaktdaten geändert', $wer);
    }

    public static function notiz(int $id, mixed $notiz, mixed $bewertung, array $wer): void {
        if (!self::bewerbung($id)) throw new InvalidArgumentException('Diese Bewerbung gibt es nicht mehr.');
        $b = (int)$bewertung;
        if ($b < 0 || $b > 5) throw new InvalidArgumentException('Bewertung: 0 bis 5 Sterne.');
        self::pdo()->prepare('UPDATE bewerbungen SET notiz = ?, bewertung = ? WHERE id = ?')->execute([Personal::text($notiz, 'Notiz', 4000), $b, $id]);
    }

    /** Termin (Gespräch, Probearbeiten) aus JJJJ-MM-TTTHH:MM; leer erlaubt. */
    public static function termin(mixed $w): string {
        $w = is_string($w) ? trim($w) : '';
        if ($w === '') return '';
        if (!preg_match('/^(20\d{2})-(\d{2})-(\d{2})T([01]\d|2[0-3]):([0-5]\d)$/D', $w, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new InvalidArgumentException('Termin: bitte Datum und Uhrzeit wählen.');
        return $w;
    }

    public static function terminText(string $t): string {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2})$/D', $t, $m)) return '';
        return ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)date('N', (int)strtotime("$m[1]-$m[2]-$m[3] 12:00:00"))] . " $m[3].$m[2].$m[1], $m[4] Uhr";
    }

    /** Mailvorlage (oder $v = [Betreff, Text]) mit eingesetzten Platzhaltern: [Betreff, Text]. */
    public static function mail(string $art, array $b, string $praxis, string $termin = '', ?array $v = null): array {
        $v ??= self::vorlagen()[$art] ?? self::MAILS['eingang'];
        $ersetzen = ['{vorname}' => $b['vorname'], '{nachname}' => $b['nachname'], '{stelle}' => $b['stelle_titel'] === 'Initiativbewerbung' ? 'Initiativbewerbung' : $b['stelle_titel'],
            '{termin}' => $termin !== '' ? self::terminText($termin) : '(Termin folgt)', '{praxis}' => $praxis !== '' ? $praxis : 'Ihre Praxis'];
        return [mb_substr(strtr($v[0], $ersetzen), 0, 150), strtr($v[1], $ersetzen)];
    }

    /** @return array<string, array{0:string,1:string}> gespeicherte oder mitgelieferte Mailvorlagen. */
    public static function vorlagen(): array {
        $d = json_decode(Speicher::einstellung('bw_mails', ''), true);
        $o = self::MAILS;
        foreach (is_array($d) ? $d : [] as $k => $v) if (isset($o[$k]) && is_array($v) && is_string($v[0] ?? null) && is_string($v[1] ?? null)) $o[$k] = [$v[0], $v[1]];
        return $o;
    }

    public static function mailSpeichern(string $art, mixed $betreff, mixed $text): void {
        if (!isset(self::MAILS[$art])) throw new InvalidArgumentException('Diese E-Mail gibt es nicht.');
        $betreff = Personal::zeile($betreff, 'Betreff', 150);
        $text = Personal::text($text, 'Text', 6000);
        if ($text === '') throw new InvalidArgumentException('Der Text der E-Mail fehlt.');
        Speicher::einstellen('bw_mails', json_encode([$art => [$betreff, $text]] + self::vorlagen(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Automatische Eingangsbestätigung per E-Mail (Vorgabe an). */
    public static function autoEingang(): bool { return Speicher::einstellung('bw_auto_eingang', '1') === '1'; }

    /**
     * Nächster Schritt: Stand setzen, Termin merken, auf Wunsch E-Mail. $senden(an, betreff, text) verschickt (null = kein Versand).
     * Liefert eine Meldung für die Seite.
     */
    public static function schritt(int $id, string $ziel, array $d, array $wer, ?callable $senden): string {
        $b = self::bewerbung($id);
        if (!$b) throw new InvalidArgumentException('Diese Bewerbung gibt es nicht mehr.');
        if ($b['stand'] === 'abgesagt' || $b['stand'] === 'eingestellt') throw new InvalidArgumentException('Diese Bewerbung ist abgeschlossen.');
        if (!in_array($ziel, ['eingang', 'gespraech', 'probe', 'angebot', 'absage'], true)) throw new InvalidArgumentException('Unbekannter Schritt.');
        $termin = in_array($ziel, ['gespraech', 'probe'], true) ? self::termin($d['termin'] ?? '') : (string)$b['termin'];
        $meldung = '';
        if (!empty($d['mail'])) {
            if ($senden === null) throw new InvalidArgumentException('Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail). Bitte ohne E-Mail weiter.');
            if ($b['email'] === '') throw new InvalidArgumentException('Für diese Bewerbung ist keine E-Mail-Adresse eingetragen.');
            $betreff = Personal::zeile($d['betreff'] ?? '', 'Betreff', 150);
            $text = Personal::text($d['text'] ?? '', 'Text', 6000);
            if ($text === '') throw new InvalidArgumentException('Der Text der E-Mail fehlt.');
            if ($termin !== '') { $betreff = str_replace('(Termin folgt)', self::terminText($termin), $betreff); $text = str_replace('(Termin folgt)', self::terminText($termin), $text); }
            $senden($b['email'], $betreff, $text);
            $meldung = ' E-Mail an ' . $b['email'] . ' verschickt.';
        }
        $jetzt = self::jetzt();
        if ($ziel === 'absage') {
            self::pdo()->prepare("UPDATE bewerbungen SET stand = 'abgesagt', abgesagt = ?, gesehen = 1 WHERE id = ?")->execute([$jetzt, $id]);
            self::verlauf($id, 'Abgesagt' . ($meldung !== '' ? ' (E-Mail)' : ''), $wer);
            return 'Bewerbung abgesagt. Sie wird nach ' . self::fristText() . ' gelöscht.' . $meldung;
        }
        if ($ziel === 'eingang') {
            self::pdo()->prepare('UPDATE bewerbungen SET bestaetigt = ?, gesehen = 1 WHERE id = ?')->execute([$jetzt, $id]);
            self::verlauf($id, 'Eingang bestätigt' . ($meldung !== '' ? ' (E-Mail)' : ''), $wer);
            return 'Eingang bestätigt.' . $meldung;
        }
        self::pdo()->prepare('UPDATE bewerbungen SET stand = ?, termin = ?, gesehen = 1 WHERE id = ?')->execute([$ziel, $termin, $id]);
        self::verlauf($id, self::SCHRITTE[$ziel] . ($termin !== '' && $ziel !== 'angebot' ? ' am ' . self::terminText($termin) : '') . ($meldung !== '' ? ' (E-Mail)' : ''), $wer);
        return self::SCHRITTE[$ziel] . ' eingetragen.' . $meldung;
    }

    /** Eingestellt: Personalakte anlegen (Name, Kontakt, Art aus der Stelle, Eintritt) und die Bewerbung abschließen. @return int Akte */
    public static function einstellen(int $id, mixed $eintritt, array $wer): int {
        $b = self::bewerbung($id);
        if (!$b) throw new InvalidArgumentException('Diese Bewerbung gibt es nicht mehr.');
        if ($b['stand'] === 'abgesagt' || $b['stand'] === 'eingestellt') throw new InvalidArgumentException('Diese Bewerbung ist abgeschlossen.');
        $s = $b['stelle'] > 0 ? self::stelle($b['stelle']) : null;
        $akte = Personal::speichern(0, ['vorname' => $b['vorname'], 'nachname' => $b['nachname'], 'art' => self::AKTE_ART[$s['art'] ?? 'sonst'] ?? 'sonst',
            'beruf' => $s ? mb_substr((string)preg_replace('/\s*\(m\/w\/d\)\s*/u', '', $s['titel']), 0, 80) : '', 'email' => $b['email'], 'telefon' => $b['telefon'],
            'eintritt' => $eintritt], [], $wer);
        self::pdo()->prepare("UPDATE bewerbungen SET stand = 'eingestellt', akte = ?, gesehen = 1 WHERE id = ?")->execute([$akte, $id]);
        // Unterlagen wandern in die Personalakte (Lebenslauf, Zeugnisse); die Bewerbung behält nur Name und Verlauf.
        foreach (self::dateien($id) as $f) {
            $inhalt = (string)@file_get_contents(self::ordner() . '/' . $f['datei']);
            if ($inhalt !== '') { try { Dokumente::speichern($akte, 'zeugnis', $f['titel'], $inhalt, $wer); } catch (InvalidArgumentException) { /* Akte voll: bleibt an der Bewerbung */ continue; } }
            self::dateiLoeschen((int)$f['id']);
        }
        self::verlauf($id, 'Eingestellt – Personalakte angelegt', $wer);
        return $akte;
    }

    public static function loeschen(int $id): void {
        foreach (self::dateien($id) as $f) self::dateiLoeschen((int)$f['id']);
        self::pdo()->prepare('DELETE FROM bewerbung_verlauf WHERE bewerbung = ?')->execute([$id]);
        self::pdo()->prepare('DELETE FROM bewerbungen WHERE id = ?')->execute([$id]);
    }

    /** „6 Monaten“ wie im Einwilligungstext, sonst in Tagen (für „nach …“). */
    public static function fristText(): string {
        $f = pe_modul()->fristen();
        return $f->wert('bewerbungen') === 183 ? '6 Monaten' : $f->text('bewerbungen', null, true);
    }

    /** Abgesagte Bewerbungen nach Ablauf der Löschfrist löschen (Haken „erinnern“ und Seitenaufruf). @return int Zahl */
    public static function aufraeumen(): int {
        Verdacht::aufraeumen();
        Lehrpraxis::aufraeumen();
        $grenze = pe_modul()->fristen()->grenze('bewerbungen', null, self::jetzt());
        if ($grenze === null) return 0;
        $st = self::pdo()->prepare("SELECT id FROM bewerbungen WHERE stand = 'abgesagt' AND abgesagt > 0 AND abgesagt < ?");
        $st->execute([$grenze]);
        $ids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        foreach ($ids as $id) self::loeschen($id);
        return count($ids);
    }

    // ---- Unterlagen --------------------------------------------------------------------------------------------------------

    /** @return list<array{id:int,titel:string,datei:string,groesse:int,zeit:int}> */
    public static function dateien(int $bewerbung): array {
        $st = self::pdo()->prepare('SELECT id, titel, datei, groesse, zeit FROM bewerbung_dateien WHERE bewerbung = ? ORDER BY id');
        $st->execute([$bewerbung]);
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'titel' => (string)$r['titel'], 'datei' => (string)$r['datei'], 'groesse' => (int)$r['groesse'], 'zeit' => (int)$r['zeit']], $st->fetchAll());
    }

    public static function datei(int $id): ?array {
        $st = self::pdo()->prepare('SELECT id, bewerbung, titel, datei FROM bewerbung_dateien WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? ['id' => (int)$r['id'], 'bewerbung' => (int)$r['bewerbung'], 'titel' => (string)$r['titel'], 'pfad' => self::ordner() . '/' . $r['datei']] : null;
    }

    public static function dateiSpeichern(int $bewerbung, mixed $titel, string $inhalt): int {
        if (!self::bewerbung($bewerbung)) throw new InvalidArgumentException('Diese Bewerbung gibt es nicht mehr.');
        $titel = Personal::zeile(preg_replace('/\.pdf$/i', '', is_string($titel) ? basename(str_replace('\\', '/', $titel)) : ''), 'Titel des Dokuments', 100);
        if ($inhalt === '') throw new InvalidArgumentException('Die Datei ist leer.');
        if (strlen($inhalt) > Dokumente::MAX) throw new InvalidArgumentException('Die Datei ist zu groß (höchstens 7 MB).');
        if (!str_starts_with($inhalt, '%PDF-')) throw new InvalidArgumentException('Nur PDF-Dateien.');
        if (count(self::dateien($bewerbung)) >= self::MAX_DATEIEN) throw new InvalidArgumentException('Höchstens ' . self::MAX_DATEIEN . ' Dokumente je Bewerbung.');
        $dir = self::ordner();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Ablage nicht anlegbar.');
        $datei = hash('sha256', $inhalt) . '.pdf';
        if (file_put_contents($dir . '/' . $datei, $inhalt, LOCK_EX) !== strlen($inhalt)) throw new \RuntimeException('Datei nicht speicherbar.');
        @chmod($dir . '/' . $datei, 0600);
        self::pdo()->prepare('INSERT INTO bewerbung_dateien (bewerbung, titel, datei, groesse, zeit) VALUES (?, ?, ?, ?, ?)')->execute([$bewerbung, $titel, $datei, strlen($inhalt), self::jetzt()]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function dateiLoeschen(int $id): void {
        $st = self::pdo()->prepare('SELECT datei FROM bewerbung_dateien WHERE id = ?');
        $st->execute([$id]);
        $datei = $st->fetchColumn();
        if ($datei === false) return;
        self::pdo()->prepare('DELETE FROM bewerbung_dateien WHERE id = ?')->execute([$id]);
        $n = self::pdo()->prepare('SELECT COUNT(*) FROM bewerbung_dateien WHERE datei = ?');
        $n->execute([$datei]);
        if ((int)$n->fetchColumn() === 0) @unlink(self::ordner() . '/' . $datei);
    }

    // ---- Von der Homepage --------------------------------------------------------------------------------------------------

    /**
     * Bewerbungen aus dem Austauschordner übernehmen (bewerbung/<kennung>.json zuletzt geschrieben, PDFs daneben). Jeder Wert wird geprüft;
     * Unlesbares wird verworfen, Auffälliges (Internetadressen, Werbung …) landet ohne Bestätigung unter „Verdacht“. Sonst auf Wunsch die
     * Eingangsbestätigung per E-Mail ($senden). @return int Zahl der neuen Bewerbungen (Stellen und Lehrpraxis, ohne Verdacht)
     */
    public static function einsammeln(?callable $senden = null, string $praxis = ''): int {
        if (!self::homepageDa() || !glob(self::$austausch . '/bewerbung/*.json')) return 0;
        // Jede Hinweis-Abfrage ruft das auf: Arbeitet schon jemand daran, ist hier nichts zu tun (sonst doppelte Bewerbungen und Bestätigungen).
        return (int)self::gesperrt(static fn(): int => self::einsammelnOhneSperre($senden, $praxis), false);
    }

    /** Nur einer gleichzeitig übernimmt Bewerbungen. Ohne $warten: null, wenn gerade jemand dabei ist. */
    public static function gesperrt(callable $f, bool $warten = true): mixed {
        self::pdo();   // legt den Datenordner an
        $h = fopen(Speicher::$data . '/bewerbungen.sperre', 'c');
        if ($h === false) throw new \RuntimeException('Sperre nicht anlegbar.');
        try {
            if (!flock($h, $warten ? LOCK_EX : LOCK_EX | LOCK_NB)) return null;
            return $f();
        } finally { fclose($h); }
    }

    private static function einsammelnOhneSperre(?callable $senden, string $praxis): int {
        $n = 0;
        foreach (array_slice(glob(self::$austausch . '/bewerbung/*.json') ?: [], 0, 20) as $datei) {
            $k = basename($datei, '.json');
            $d = preg_match('/^[0-9a-f]{16}$/D', $k) && !is_link($datei) && filesize($datei) <= 65536 ? json_decode((string)file_get_contents($datei), true) : null;
            $pdfs = glob(self::$austausch . '/bewerbung/' . $k . '-*.pdf') ?: [];
            $weg = static function () use ($datei, $pdfs): void { @unlink($datei); foreach ($pdfs as $p) @unlink($p); };
            if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['kennung'] ?? '') !== $k || self::bekannt($k)) { $weg(); continue; }
            $d = Verdacht::felder($d);
            $unterlagen = [];
            foreach ($d['dateien'] as $i => $name) {
                $pfad = self::$austausch . '/bewerbung/' . $k . '-' . $i . '.pdf';
                if (@is_file($pfad) && !is_link($pfad) && filesize($pfad) <= Dokumente::MAX) $unterlagen[] = ['name' => $name, 'inhalt' => (string)file_get_contents($pfad)];
            }
            try {
                if ($gruende = Verdacht::gruende($d)) Verdacht::ablegen($k, $d, $gruende, $unterlagen);
                else { self::uebernehmen($k, $d, $unterlagen, $senden, $praxis); $n++; }
            } catch (InvalidArgumentException) {
                error_log('personal: Bewerbung von der Homepage verworfen');
            }
            $weg();
        }
        return $n;
    }

    private static function bekannt(string $k): bool {
        $st = self::pdo()->prepare('SELECT 1 FROM bewerbungen WHERE extern = :k UNION SELECT 1 FROM lehr_personen WHERE extern = :k UNION SELECT 1 FROM verdacht WHERE kennung = :k');
        $st->execute(['k' => $k]);
        return $st->fetchColumn() !== false;
    }

    /**
     * Geprüfte Angaben (Verdacht::felder) eintragen: `platz` = Lehrplatz → Lehrpraxis, sonst Bewerbung auf eine Stelle; mit Eingangsbestätigung.
     * @param list<array{name:string, inhalt:string}> $unterlagen
     */
    public static function uebernehmen(string $k, array $d, array $unterlagen, ?callable $senden, string $praxis): void {
        if ($d['platz'] !== '') { Lehrpraxis::bewerbungUebernehmen($k, $d, $unterlagen, $senden, $praxis); return; }
        $wer = ['login' => 'homepage', 'name' => 'Homepage'];
        self::pdo()->beginTransaction();
        try {
            $mailOk = $d['email'] === '' || filter_var($d['email'], FILTER_VALIDATE_EMAIL) !== false;
            $id = self::anlegen(['email' => $mailOk ? $d['email'] : ''] + $d, $wer, 'homepage', $k);
            if (!$mailOk) self::verlauf($id, 'E-Mail laut Bewerbung nicht gültig: ' . $d['email'], $wer);
            $angaben = array_filter(array_intersect_key($d, self::ANGABEN + ['monate' => 1, 'umfang' => 1]), static fn($w) => $w !== '' && $w !== null);
            self::pdo()->prepare('UPDATE bewerbungen SET pruef = ?, angaben = ? WHERE id = ?')->execute([Verdacht::pruefwert($d), $angaben ? json_encode($angaben, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : '', $id]);
            foreach ($unterlagen as $f) {
                try { self::dateiSpeichern($id, $f['name'], $f['inhalt']); } catch (InvalidArgumentException) { self::verlauf($id, 'Eine Datei war kein lesbares PDF und wurde verworfen', $wer); }
            }
            self::pdo()->commit();
        } catch (\Throwable $e) {
            if (self::pdo()->inTransaction()) self::pdo()->rollBack();
            throw $e;
        }
        $b = self::bewerbung($id);
        if ($senden === null || !self::autoEingang() || $b['email'] === '') return;
        try {
            [$betreff, $text] = self::mail('eingang', $b, $praxis);
            $senden($b['email'], $betreff, $text);
            self::pdo()->prepare('UPDATE bewerbungen SET bestaetigt = ? WHERE id = ?')->execute([self::jetzt(), $id]);
            self::verlauf($id, 'Eingang automatisch per E-Mail bestätigt', $wer);
        } catch (\Throwable) {
            self::verlauf($id, 'Eingangsbestätigung nicht verschickt (E-Mail-Versand)', $wer);
        }
    }
}
