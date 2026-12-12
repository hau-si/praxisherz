<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/** Mitarbeitergespräche. Inhalt und Ziele liegen verschlüsselt in der Datenbank (Modulschlüssel, Zweck „gespraech“). */
final class Gespraeche {
    public const ARTEN = ['jahr' => 'Jahresgespräch', 'probezeit' => 'Probezeitgespräch', 'feedback' => 'Feedbackgespräch', 'gehalt' => 'Gehaltsgespräch', 'rueckkehr' => 'Rückkehrgespräch',
        'kritik' => 'Kritikgespräch', 'ausbildung' => 'Ausbildungsgespräch', 'sonst' => 'Sonstiges'];
    /**
     * Vorlagen je Gesprächsart: kurz = wofür, inhalt = Leitfragen als Gerüst, ziele = Gerüst für die Vereinbarungen,
     * monate = Vorschlag für das nächste Gespräch (0 = keiner). Nur Vorschlag im Formular, alles bleibt änderbar.
     */
    public const VORLAGEN = [
        'jahr' => ['kurz' => 'Rückblick auf das Jahr, Wünsche, Ziele', 'monate' => 12,
            'inhalt' => "Rückblick: Was lief gut, was war schwierig?\n\nZusammenarbeit im Team und mit der Praxisleitung:\n\nArbeitsbelastung und Arbeitszeit:\n\nWünsche (Aufgaben, Fortbildung, Stunden):\n\nRückmeldung der Praxisleitung:",
            'ziele' => "Ziele bis zum nächsten Gespräch:\n\nFortbildungen:\n\nWer erledigt was bis wann?"],
        'probezeit' => ['kurz' => 'Vor Ende der Probezeit: Einarbeitung, Übernahme', 'monate' => 0,
            'inhalt' => "Stand der Einarbeitung (was sitzt, was fehlt noch?):\n\nZusammenarbeit im Team:\n\nZuverlässigkeit, Umgang mit Patientinnen und Patienten:\n\nSicht der Mitarbeiterin oder des Mitarbeiters (Erwartungen erfüllt? Was fehlt?):\n\nEinschätzung der Praxisleitung:",
            'ziele' => "Entscheidung (Übernahme, Verlängerung der Probezeit, Trennung):\n\nNoch einzuarbeiten bis:"],
        'feedback' => ['kurz' => 'Kurze Rückmeldung zwischendurch, in beide Richtungen', 'monate' => 0,
            'inhalt' => "Anlass:\n\nWas läuft gut?\n\nWas soll anders werden?\n\nRückmeldung an die Praxisleitung:",
            'ziele' => "Vereinbart:"],
        'gehalt' => ['kurz' => 'Gehalt, Tätigkeitsgruppe, Zulagen', 'monate' => 0,
            'inhalt' => "Anlass (Wunsch, neue Aufgaben, Stufenaufstieg, Tarifänderung):\n\nAufgaben und Verantwortung heute:\n\nAbgeschlossene Fortbildungen (für die Tätigkeitsgruppe):\n\nVorstellung der Mitarbeiterin oder des Mitarbeiters:\n\nAngebot der Praxisleitung:",
            'ziele' => "Ergebnis (gilt ab):\n\nVertragsstand in der Akte anpassen: ja / nein\n\nWieder besprechen am:"],
        'rueckkehr' => ['kurz' => 'Nach längerer Abwesenheit: Wiedereinstieg', 'monate' => 0,
            'inhalt' => "Abwesend von – bis (ohne Diagnose; Gründe nur, wenn die Person sie von sich aus nennt):\n\nWas hat sich in der Praxis geändert (Abläufe, Geräte, Team)?\n\nWas braucht es für den Wiedereinstieg (Einarbeitung, Arbeitszeit, Entlastung)?\n\nHat die Arbeit zur Abwesenheit beigetragen? Was lässt sich ändern?",
            'ziele' => "Vereinbart für die ersten Wochen:\n\nNächste Rücksprache am:"],
        'kritik' => ['kurz' => 'Ein konkreter Anlass, sachlich, mit Vereinbarung', 'monate' => 0,
            'inhalt' => "Anlass (was, wann, wo – nur Beobachtetes):\n\nFolgen für Patienten, Team oder Praxis:\n\nSicht der Mitarbeiterin oder des Mitarbeiters:\n\nWas wird künftig erwartet?",
            'ziele' => "Vereinbart:\n\nUnterstützung durch die Praxis:\n\nKontrolle am:"],
        'ausbildung' => ['kurz' => 'Für Auszubildende: Lernstand, Berichtsheft, Prüfung', 'monate' => 6,
            'inhalt' => "Ausbildungsjahr und Stand nach Ausbildungsplan:\n\nBerichtsheft (geführt bis):\n\nBerufsschule (Noten, Fehlzeiten):\n\nWas kann sie oder er schon selbstständig?\n\nWas kommt als Nächstes (Bereiche, Prüfungsvorbereitung)?\n\nRückmeldung der oder des Auszubildenden:",
            'ziele' => "Lernziele bis zum nächsten Gespräch:\n\nAnsprechperson in der Praxis:"],
        'sonst' => ['kurz' => 'Leeres Blatt', 'monate' => 0, 'inhalt' => '', 'ziele' => ''],
    ];

    /** Ver- und Entschlüsselung; der Einstieg setzt den Modulschlüssel der Basis, Tests ein eigenes Paar. */
    public static ?\Closure $zu = null;
    public static ?\Closure $auf = null;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    private static function zu(string $klar): string {
        if ($klar === '') return '';
        if (!self::$zu) throw new \RuntimeException('Schlüssel des Moduls fehlt.');
        return (self::$zu)($klar);
    }

    private static function auf(string $wert): string {
        if ($wert === '') return '';
        if (!self::$auf) throw new \RuntimeException('Schlüssel des Moduls fehlt.');
        try { return (string)(self::$auf)($wert); } catch (\Throwable) { return '(nicht lesbar – der Schlüssel des Moduls passt nicht zu diesem Eintrag)'; }
    }

    /** @return list<array> Gespräche einer Person, jüngstes zuerst; $inhalt = false: ohne Inhalt und Ziele (für „Mein Bereich“) */
    public static function liste(int $mitarbeiter, bool $inhalt = true): array {
        $st = self::pdo()->prepare('SELECT * FROM gespraeche WHERE mitarbeiter = ? ORDER BY datum DESC, id DESC');
        $st->execute([$mitarbeiter]);
        $r = $st->fetchAll();
        foreach ($r as &$g) {
            $g['inhalt'] = $inhalt ? self::auf((string)$g['inhalt']) : '';
            $g['ziele'] = $inhalt ? self::auf((string)$g['ziele']) : '';
        }
        return $r;
    }

    public static function gespraech(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM gespraeche WHERE id = ?');
        $st->execute([$id]);
        $g = $st->fetch();
        if (!$g) return null;
        $g['inhalt'] = self::auf((string)$g['inhalt']);
        $g['ziele'] = self::auf((string)$g['ziele']);
        return $g;
    }

    public static function speichern(int $mitarbeiter, int $id, array $d, array $wer): int {
        if (!Personal::mitarbeiter($mitarbeiter)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $art = (string)($d['art'] ?? '');
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte die Art des Gesprächs wählen.');
        $datum = Personal::datum($d['datum'] ?? '', 'Datum', false);
        $naechstes = Personal::datum($d['naechstes'] ?? '', 'Nächstes Gespräch');
        if ($naechstes !== '' && $naechstes <= $datum) throw new InvalidArgumentException('Das nächste Gespräch muss nach diesem Gespräch liegen.');
        $w = [$datum, $art, Personal::zeile($d['mit'] ?? '', 'Geführt von', 100, true), self::zu(Personal::text($d['inhalt'] ?? '', 'Inhalt', 8000)), self::zu(Personal::text($d['ziele'] ?? '', 'Vereinbarungen', 4000)),
            $naechstes, (string)$wer['login'], (string)$wer['name'], time()];
        if ($id > 0) {
            $st = self::pdo()->prepare('UPDATE gespraeche SET datum = ?, art = ?, mit = ?, inhalt = ?, ziele = ?, naechstes = ?, login = ?, name = ?, zeit = ? WHERE id = ? AND mitarbeiter = ?');
            $st->execute([...$w, $id, $mitarbeiter]);
            if ($st->rowCount() === 0) throw new InvalidArgumentException('Dieses Gespräch gibt es nicht mehr.');
            Personal::merken($mitarbeiter, $wer, self::ARTEN[$art] . ' vom ' . Personal::d($datum) . ' geändert');
            return $id;
        }
        self::pdo()->prepare('INSERT INTO gespraeche (datum, art, mit, inhalt, ziele, naechstes, login, name, zeit, mitarbeiter) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([...$w, $mitarbeiter]);
        $neu = (int)self::pdo()->lastInsertId();
        Personal::merken($mitarbeiter, $wer, self::ARTEN[$art] . ' vom ' . Personal::d($datum) . ' eingetragen');
        return $neu;
    }

    public static function loeschen(int $id, array $wer): int {
        $st = self::pdo()->prepare('SELECT mitarbeiter, datum, art FROM gespraeche WHERE id = ?');
        $st->execute([$id]);
        $g = $st->fetch();
        if (!$g) throw new InvalidArgumentException('Dieses Gespräch gibt es nicht mehr.');
        self::pdo()->prepare('DELETE FROM gespraeche WHERE id = ?')->execute([$id]);
        Dokumente::loesenGespraech($id);   // Protokolle bleiben unter den Gesprächsprotokollen, nur ohne Bezug
        Personal::merken((int)$g['mitarbeiter'], $wer, (self::ARTEN[$g['art']] ?? 'Gespräch') . ' vom ' . Personal::d((string)$g['datum']) . ' gelöscht');
        return (int)$g['mitarbeiter'];
    }

    /** Jüngstes Gespräch und das dort vereinbarte nächste Datum: ['letztes' => Datum|'', 'naechstes' => Datum|'']. */
    public static function stand(int $mitarbeiter): array {
        $st = self::pdo()->prepare('SELECT datum, naechstes FROM gespraeche WHERE mitarbeiter = ? ORDER BY datum DESC, id DESC LIMIT 1');
        $st->execute([$mitarbeiter]);
        $g = $st->fetch();
        return ['letztes' => $g ? (string)$g['datum'] : '', 'naechstes' => $g ? (string)$g['naechstes'] : ''];
    }
}
