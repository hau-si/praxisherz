<?php
declare(strict_types=1);

namespace PraxisherzSignatur;

/**
 * Antwort für die Patientenkarte der Basis (POST /signatur/patient-karte, PraxisherzKarte): offene Unterschriften dieses Patienten und der Stand der
 * Datenschutzerklärung. Die Einwilligung steht nur als Prüfwert des Patienten in der Datenbank; gesucht wird über dieselben Prüfwerte.
 */
final class Karte {
    /** Prüfwerte eines Patienten: über die Patientennummer und über alle Namensteile mit Geburtsdatum ('' = fehlt). @return array{0:string,1:string} */
    public static function werte(string $nummer, string $vorname, string $nachname, string $geburtsdatum): array {
        $v = \PraxisherzPatienten::verzeichnis();   // lädt die Klasse der Basis auch ohne Verzeichnis
        $k = $v ?? 'Praxisherz\\Core\\Verzeichnis';
        if (!class_exists($k, false)) return ['', ''];
        $a = $k::angaben(['nummer' => $nummer, 'vorname' => $vorname, 'nachname' => $nachname, 'geburtsdatum' => $geburtsdatum]);
        $teile = $k::namensTeile($a['vorname'], $a['nachname']);
        return [$a['nummer'] !== '' ? hash('sha256', 'nummer|' . $a['nummer']) : '', count($teile) > 1 && $a['geburtsdatum'] !== '' ? hash('sha256', 'person|' . implode(' ', $teile) . '|' . $a['geburtsdatum']) : ''];
    }

    /** Prüfwerte zu einem Vorgang. @return array{0:string,1:string} */
    public static function vomVorgang(array $v): array {
        $ganz = (string)($v['nachname'] ?? '') === '';
        return self::werte((string)($v['nummer'] ?? ''), $ganz ? '' : (string)($v['vorname'] ?? ''), $ganz ? (string)($v['patient'] ?? '') : (string)$v['nachname'], (string)($v['geburtsdatum'] ?? ''));
    }

    public static function zeilen(bool $darf, string $base, array $patient, string $vorgang): array {
        if (!$darf) return [];
        $out = [];
        foreach (Uebersicht::vorgaenge($patient) as $v) {
            if ((string)$v['id'] === $vorgang || (int)$v['archiviert'] || !in_array($v['status'], ['wartet', 'am_pad', 'fehler'], true)) continue;
            $was = $v['status'] === 'am_pad' ? 'Gerade am Pad: ' : ($v['status'] === 'fehler' ? 'Unterschrift fehlgeschlagen: ' : 'Unterschrift offen: ');
            $out[] = \PraxisherzKarte::zeile($was . mb_strimwidth((string)$v['titel'], 0, 45, '…'), $base . '/#v-' . (int)$v['id'], 'unterschrift', $v['status'] === 'fehler' ? 'err' : ($v['status'] === 'am_pad' ? 'warn' : ''),
                $v['status'] === 'am_pad' ? 'Gerade am Pad' : ($v['status'] === 'fehler' ? 'Unterschrift fehlgeschlagen' : 'Unterschrift'));
        }
        return $out;
    }

    /**
     * Bedingung für die Datenschutzerklärungen dieses Patienten: Prüfwert der Nummer, sonst Name mit Geburtsdatum. Ältere Einträge ohne Prüfwerte (ihr
     * Vorgang war bei der Umstellung schon gelöscht) finden sich über den früheren Schlüssel: Name und Geburtsdatum oder die T2med-ID aus dem Verzeichnis.
     * @return array{0:string,1:list<string>}|null
     */
    private static function wo(array $patient, bool $alle = false): ?array {
        [$nr, $person] = self::werte($patient['nummer'], $patient['vorname'], $patient['nachname'], $patient['geburtsdatum']);
        if ($patient['nur_nummer'] ?? false) $person = '';            // Namensvetter mit gleichem Geburtsdatum: nur die Nummer zählt
        if ($nr === '' && $person === '') return null;
        $teil = []; $werte = [];
        // Ging die Nummer inzwischen an jemand anderen, zählt nur, was er selbst unterschrieben hat (method_exists: ältere Basis)
        $seit = $nr !== '' && method_exists('PraxisherzPatienten', 'nummerSeit') ? \PraxisherzPatienten::nummerSeit($patient['nummer']) : 0;
        if ($seit > 0) { $teil[] = 'e.nummer_hash = ? AND (e.unterschrieben >= CAST(? AS INTEGER) OR e.person_hash = ?)'; array_push($werte, $nr, $seit, $person !== '' ? $person : '-'); }
        elseif ($nr !== '') { $teil[] = 'e.nummer_hash = ?'; $werte[] = $nr; }
        if ($person !== '') { $teil[] = 'e.person_hash = ?' . ($nr !== '' ? " AND e.nummer_hash = ''" : ''); $werte[] = $person; }
        $alt = [];
        if ($person !== '') {
            $geb = implode('.', array_reverse(explode('-', $patient['geburtsdatum'])));
            $namen = [$patient['vorname'] . ' ' . $patient['nachname'], $patient['nachname'] . ', ' . $patient['vorname'], $patient['nachname'] . ' ' . $patient['vorname']];
            foreach ($patient['vorname'] === '' ? [$patient['nachname']] : $namen as $n) $alt[] = Seite::patientSchluessel('', $n, $geb);
        }
        if ($nr !== '' && ($v = \PraxisherzPatienten::verzeichnis())) {
            try { $id = (string)($v::sicher($patient)['id'] ?? ''); } catch (\PDOException) { $id = ''; }
            if ($id !== '' && !str_contains($id, ':')) $alt[] = Seite::patientSchluessel($id, '', '');
        }
        if ($alt) { $teil[] = "e.nummer_hash = '' AND e.person_hash = '' AND e.schluessel IN (" . implode(', ', array_fill(0, count($alt), '?')) . ')'; $werte = [...$werte, ...$alt]; }
        return [($alle ? '' : "e.original IN (SELECT id FROM vorlagen WHERE art = 'datenschutz') AND ") . '((' . implode(') OR (', $teil) . '))', $werte];
    }

    /** Alle gemerkten Einwilligungen dieses Patienten (Titel und Tag, auch wenn der Vorgang schon gelöscht ist), neueste zuerst. @return list<array> */
    public static function einwilligungen(array $patient): array {
        $wo = self::wo($patient, true);
        if ($wo === null) return [];
        $s = Seite::pdo()->prepare('SELECT e.vorgang_id, e.titel, e.unterschrieben, e.widerrufen FROM einwilligungen e WHERE ' . $wo[0] . ' ORDER BY e.unterschrieben DESC LIMIT ' . \PraxisherzKarte::MAX_VERLAUF);
        $s->execute($wo[1]);
        return $s->fetchAll();
    }

    /** Ältere Datenschutzerklärungen ohne Prüfwerte bekommen sie, sobald sie über den früheren Schlüssel gefunden sind: Nur damit gelten Widerrufe zwischen Signatur und Fragebogen. */
    private static function zuordnen(array $patient): void {
        $wo = self::wo($patient);
        if ($wo === null) return;
        $s = Seite::pdo()->prepare("SELECT e.vorgang_id FROM einwilligungen e WHERE e.nummer_hash = '' AND e.person_hash = '' AND " . $wo[0]);      // erst lesen: Schreiben sperrt die Datenbank
        $s->execute($wo[1]);
        [$nr, $person] = self::werte($patient['nummer'], $patient['vorname'], $patient['nachname'], $patient['geburtsdatum']);
        if ($patient['nur_nummer'] ?? false) $person = '';
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) Seite::pdo()->prepare('UPDATE einwilligungen SET nummer_hash = ?, person_hash = ? WHERE vorgang_id = ?')->execute([$nr, $person, (int)$id]);
    }

    /** Letzte Datenschutzerklärung dieses Patienten. */
    private static function letzte(array $patient): ?array {
        $wo = self::wo($patient);
        if ($wo === null) return null;
        $s = Seite::pdo()->prepare('SELECT e.* FROM einwilligungen e WHERE ' . $wo[0] . ' ORDER BY e.unterschrieben DESC LIMIT 1');
        $s->execute($wo[1]);
        return $s->fetch() ?: null;
    }

    /** Gibt es noch gültige Datenschutzerklärungen, die sich keinem Patienten zuordnen lassen (nur alte T2med-ID)? Dann ist „nichts bekannt“ nicht sicher. */
    private static function altbestand(): bool {
        $s = Seite::pdo()->prepare("SELECT 1 FROM einwilligungen e JOIN vorlagen v ON v.id = e.original WHERE v.art = 'datenschutz' AND e.nummer_hash = '' AND e.person_hash = '' AND e.schluessel LIKE 'p:%' AND e.bis > CAST(? AS INTEGER) LIMIT 1");
        $s->execute([time()]);
        return (bool)$s->fetchColumn();
    }

    /** Feld „datenschutz“ der Karte; ohne eingeschaltete Vorlage dafür fehlt es. */
    public static function mehr(bool $darf, string $base, array $patient): array {
        self::zuordnen($patient);             // vor den Rückwegen: Der Fragebogen braucht Gültigkeit und Widerrufe auch ohne Recht hier und ohne eingeschaltete Vorlage
        Datenschutz::abgleichen();
        if (!$darf || !(int)Seite::pdo()->query("SELECT COUNT(*) FROM vorlagen WHERE art = 'datenschutz' AND ablauf = 1 AND aktiv = 1")->fetchColumn()) return [];
        $e = self::letzte($patient);
        $tag = static fn(int $z): string => date('d.m.Y', $z);
        $zurueck = (int)($e['widerrufen'] ?? 0);
        $gilt = $e !== null && $zurueck === 0 && (int)$e['bis'] > time();
        $unklar = $e === null && (($patient['nur_nummer'] ?? false) || self::altbestand());
        $pdf = $e !== null && Seite::pdfPfad((int)$e['vorgang_id']) !== null;
        return ['datenschutz' => ['stufe' => $gilt ? 'ok' : 'warn',
            'marke' => $gilt ? 'Datenschutz unterschrieben' : ($zurueck ? 'Datenschutz widerrufen' : ($e ? 'Datenschutz abgelaufen' : ($unklar ? 'Datenschutz prüfen' : 'Datenschutz offen'))),
            'kurz' => $gilt ? 'Datenschutz' : '',
            'text' => $gilt ? 'Gültig bis ' . $tag((int)$e['bis']) . ($pdf ? '' : ' – das PDF ist hier nicht mehr gespeichert') : ($zurueck ? 'Widerrufen am ' . $tag($zurueck) : ($e ? 'Abgelaufen am ' . $tag((int)$e['bis']) : ($unklar ? 'Nicht zugeordnet – eine ältere Unterschrift zeigt die Signatur, wenn der Patient aus T2med aufgerufen wird' : 'Keine Unterschrift bekannt'))),
            'seit' => $e ? $tag((int)$e['unterschrieben']) : '', 'quelle' => $e ? 'Unterschrift am Pad' : '', 'ansehen' => $pdf ? $base . '/ansehen/' . (int)$e['vorgang_id'] : '',
            'anfragen' => $gilt ? '' : $base . '/', 'widerrufen' => $gilt, 'zeit' => (int)($e['unterschrieben'] ?? 0), 'ende' => $zurueck]];
    }

    public static function widerrufen(bool $darf, array $patient): string {
        if (!$darf) throw new \InvalidArgumentException('Dafür fehlt das Recht „Vorgänge“ in der Signatur.');
        self::zuordnen($patient);
        $e = self::letzte($patient);
        if (!$e || (int)$e['widerrufen'] || (int)$e['bis'] <= time()) throw new \InvalidArgumentException('Es gibt keine gültige Datenschutzerklärung.');
        // „bis“ bleibt nicht in der Zukunft: auch die Dokumentliste zeigt sie danach nicht mehr als gültig.
        [$wo, $werte] = self::wo($patient);
        Seite::pdo()->prepare('UPDATE einwilligungen AS e SET widerrufen = ?, bis = ? WHERE e.bis > CAST(? AS INTEGER) AND ' . $wo)->execute([time(), time() - 1, time(), ...$werte]);
        Datenschutz::melden();
        return 'Widerruf der Datenschutzerklärung vermerkt.';
    }
}
