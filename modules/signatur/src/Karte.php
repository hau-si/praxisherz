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
        foreach (Seite::vorgaenge(true, 1000) as $v) {
            if ((string)$v['id'] === $vorgang || (int)($v['archiviert'] ?? 0) || $v['status'] === 'unterschrieben' || $v['quelle'] === 'personal') continue;
            $ganz = (string)($v['nachname'] ?? '') === '';
            if (!\PraxisherzKarte::passt($patient, ['nummer' => (string)($v['nummer'] ?? ''), 'vorname' => $ganz ? '' : (string)$v['vorname'], 'nachname' => $ganz ? (string)$v['patient'] : (string)$v['nachname'], 'geburtsdatum' => (string)($v['geburtsdatum'] ?? '')])) continue;
            $was = $v['status'] === 'am_pad' ? 'Gerade am Pad: ' : ($v['status'] === 'fehler' ? 'Unterschrift fehlgeschlagen: ' : 'Unterschrift offen: ');
            $out[] = \PraxisherzKarte::zeile($was . mb_strimwidth((string)$v['titel'], 0, 45, '…'), $base . '/#v-' . (int)$v['id'], 'unterschrift', $v['status'] === 'fehler' ? 'err' : 'warn');
        }
        return $out;
    }

    /** Letzte Datenschutzerklärung dieses Patienten (Prüfwert der Nummer entscheidet, sonst Name mit Geburtsdatum). */
    private static function letzte(array $patient): ?array {
        [$nr, $person] = self::werte($patient['nummer'], $patient['vorname'], $patient['nachname'], $patient['geburtsdatum']);
        if ($nr === '' && $person === '') return null;
        $s = Seite::pdo()->prepare("SELECT e.* FROM einwilligungen e JOIN vorlagen v ON v.id = e.original WHERE v.art = 'datenschutz' AND ((? != '' AND e.nummer_hash = ?) OR (? != '' AND e.person_hash = ? AND (e.nummer_hash = '' OR ? = '')))
            ORDER BY e.unterschrieben DESC LIMIT 1");
        $s->execute([$nr, $nr, $person, $person, $nr]);
        return $s->fetch() ?: null;
    }

    /** Feld „datenschutz“ der Karte; ohne eingeschaltete Vorlage dafür fehlt es. */
    public static function mehr(bool $darf, string $base, array $patient): array {
        if (!$darf || !(int)Seite::pdo()->query("SELECT COUNT(*) FROM vorlagen WHERE art = 'datenschutz' AND ablauf = 1 AND aktiv = 1")->fetchColumn()) return [];
        $e = self::letzte($patient);
        $tag = static fn(int $z): string => date('d.m.Y', $z);
        $zurueck = (int)($e['widerrufen'] ?? 0);
        $gilt = $e !== null && $zurueck === 0 && (int)$e['bis'] > time();
        $pdf = $e !== null && Seite::pdfPfad((int)$e['vorgang_id']) !== null;
        return ['datenschutz' => ['stufe' => $gilt ? 'ok' : 'warn',
            'marke' => $gilt ? 'Datenschutz unterschrieben' : ($zurueck ? 'Datenschutz widerrufen' : ($e ? 'Datenschutz abgelaufen' : 'Datenschutz offen')),
            'text' => $gilt ? 'Gültig bis ' . $tag((int)$e['bis']) . ($pdf ? '' : ' – das PDF ist hier nicht mehr gespeichert') : ($zurueck ? 'Widerrufen am ' . $tag($zurueck) : ($e ? 'Abgelaufen am ' . $tag((int)$e['bis']) : 'Keine Unterschrift bekannt')),
            'seit' => $e ? $tag((int)$e['unterschrieben']) : '', 'quelle' => $e ? 'Unterschrift am Pad' : '', 'ansehen' => $pdf ? $base . '/ansehen/' . (int)$e['vorgang_id'] : '',
            'anfragen' => $gilt ? '' : $base . '/', 'widerrufen' => $gilt]];
    }

    public static function widerrufen(bool $darf, array $patient): string {
        if (!$darf) throw new \InvalidArgumentException('Dafür fehlt das Recht „Vorgänge“ in der Signatur.');
        $e = self::letzte($patient);
        if (!$e || (int)$e['widerrufen'] || (int)$e['bis'] <= time()) throw new \InvalidArgumentException('Es gibt keine gültige Datenschutzerklärung.');
        // „bis“ bleibt nicht in der Zukunft: auch die Dokumentliste zeigt sie danach nicht mehr als gültig.
        [$nr, $person] = self::werte($patient['nummer'], $patient['vorname'], $patient['nachname'], $patient['geburtsdatum']);
        Seite::pdo()->prepare("UPDATE einwilligungen SET widerrufen = ?, bis = ? WHERE original IN (SELECT id FROM vorlagen WHERE art = 'datenschutz') AND bis > CAST(? AS INTEGER)
            AND ((? != '' AND nummer_hash = ?) OR (? != '' AND person_hash = ? AND (nummer_hash = '' OR ? = '')))")->execute([time(), time() - 1, time(), $nr, $nr, $person, $person, $nr]);
        return 'Widerruf der Datenschutzerklärung vermerkt.';
    }
}
