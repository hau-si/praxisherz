<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * „Kontakt und Einwilligungen“ auf einer Seite (Wunsch des Nutzers 23.12.2026: „alle Abfragen im Erstaufnahmebogen, möglichst einfach“): Telefonnummer, E-Mail,
 * Weg der Rechnungen und Dokumente und die Einwilligungen rücken beim Schicken zusammen und stehen beim Patienten auf einem Bildschirm mit „Ja, mit allem
 * einverstanden“. Das gilt für jeden Bogen mit diesen Fragen, auch für schon vorhandene; an der Vorlage ändert sich nichts. Gespeichert, geprüft und ins
 * Verzeichnis gemeldet werden die Antworten weiter je Frage (Zentral, Bekannt, Rechnungsversand).
 *
 * Felder am Baustein (nur in der Einladung): seite = kontakt; ja = Antwort, die „mit allem einverstanden“ setzt; mail | tel = Antworten, für die der Patient
 * eine E-Mail-Adresse bzw. Telefonnummer angeben muss. formular.js zeichnet die Seite; ein älterer Briefkasten fragt wie bisher nacheinander.
 */
final class Kontaktseite {
    /** Bedeutungen je Antwort → der Wert, der „einverstanden“ heißt. */
    private const JA = Boegen::EINW_FELDER + ['dokversand' => 1];

    /** Bogen für einen Patienten (Ende von Boegen::fuerPatient): zusammengehörige Fragen hinter die letzte davon rücken und kennzeichnen. */
    public static function ordnen(array $bogen): array {
        $alle = self::einmal(array_values($bogen['bausteine'] ?? []));
        $wahl = self::waehlen($alle);
        foreach ($alle as &$b) unset($b['seite'], $b['ja'], $b['mail'], $b['tel']);
        unset($b);
        if ($wahl) {
            $letzte = max(array_keys($wahl));
            $davor = array_values(array_diff_key(array_slice($alle, 0, $letzte + 1), $wahl));
            // Telefonnummer und E-Mail zuerst: Darauf beziehen sich die Fragen danach
            $seite = array_map(self::kennzeichnen(...), array_values(array_intersect_key($alle, $wahl)));
            $feld = static fn(array $b): bool => $b['typ'] !== 'auswahl' && $b['typ'] !== 'info' && !isset($b['wenn']) && !isset($b['und']);
            $seite = [...array_filter($seite, $feld), ...array_filter($seite, static fn(array $b): bool => !$feld($b))];
            $alle = [...$davor, ...$seite, ...array_slice($alle, $letzte + 1)];
        }
        $bogen['bausteine'] = $alle;
        return $bogen;
    }

    /** Eigene Telefonnummer oder E-Mail des Patienten, die jeder gefragt wird (ohne Bedingung)? '' = nein, sonst telefon | email. */
    public static function kontaktfrage(array $b): string {
        $typ = (string)($b['typ'] ?? '');
        return ($typ === 'telefon' || $typ === 'email') && !Boegen::fremderKontakt($b) && !isset($b['wenn']) && !isset($b['und']) && empty($b['nur']) ? $typ : '';
    }

    /**
     * Telefonnummer und E-Mail nur einmal fragen (Wunsch des Nutzers 23.12.2026): Es bleibt die erste Frage, die jeder beantwortet; weitere eigene (z. B. „E-Mail
     * für die Rechnung“) fallen weg, Bedingungen darauf zeigen auf die gebliebene. Der Notfallkontakt ist eine andere Person und bleibt.
     */
    private static function einmal(array $alle): array {
        foreach (['telefon', 'email'] as $typ) {
            $eigene = array_filter($alle, static fn(array $b): bool => ($b['typ'] ?? '') === $typ && !Boegen::fremderKontakt($b));
            $bleibt = array_key_first(array_filter($eigene, static fn(array $b): bool => self::kontaktfrage($b) !== ''));
            if ($bleibt === null || count($eigene) < 2) continue;
            $b = $alle[$bleibt];
            foreach ($eigene as $x) if (self::kontaktfrage($x) !== '' && !empty($x['pflicht'])) $b['pflicht'] = true;
            $weg = array_diff(array_column($eigene, 'id'), [$b['id']]);
            $alle[array_key_first($eigene)] = $b;           // an der Stelle der ersten: Folgefragen kommen weiter danach
            foreach (array_keys($eigene) as $i) if ($i !== array_key_first($eigene)) unset($alle[$i]);
            foreach ($alle as &$x) foreach (['wenn', 'und'] as $w) if (in_array($x[$w]['id'] ?? null, $weg, true)) $x[$w]['id'] = $b['id'];
            unset($x);
            $alle = array_values($alle);
        }
        return $alle;
    }

    /** Stellen der Bausteine, die auf die Seite gehören; [] = keine Einwilligung oder kein Versandweg, oder nur eine einzige Frage. @return array<int,true> */
    private static function waehlen(array $alle): array {
        $wahl = [];
        foreach ($alle as $i => $b) {
            $typ = (string)($b['typ'] ?? '');
            $frage = $typ === 'auswahl' && empty($b['sonstiges']) && array_filter(array_intersect_key($b, Boegen::EINW_FELDER + ['versand' => 1, 'dokversand' => 1]), 'is_array');
            if ($frage || (($typ === 'telefon' || $typ === 'email') && !Boegen::fremderKontakt($b))) $wahl[$i] = true;
        }
        $einw = array_filter(array_keys($wahl), static fn(int $i): bool => $alle[$i]['typ'] === 'auswahl');
        if (!$einw) return [];
        // Der Hinweistext unmittelbar vor der ersten Einwilligung gehört dazu
        $erste = array_filter($einw, static fn(int $i): bool => array_intersect_key($alle[$i], Boegen::EINW_FELDER) !== []);
        if ($erste && ($alle[min($erste) - 1]['typ'] ?? '') === 'info') $wahl[min($erste) - 1] = true;
        // Hängt eine Frage dazwischen von einer der Antworten ab, bleibt diese an ihrer Stelle: Folgefragen kommen nie vor ihrer Frage
        do {
            $letzte = max(array_keys($wahl));
            $gebraucht = [];
            foreach ($alle as $i => $b) if ($i < $letzte && !isset($wahl[$i])) foreach (['wenn', 'und'] as $w) if (isset($b[$w]['id'])) $gebraucht[(string)$b[$w]['id']] = true;
            $weg = array_filter(array_keys($wahl), static fn(int $i): bool => isset($gebraucht[(string)$alle[$i]['id']]));
            foreach ($weg as $i) unset($wahl[$i]);
        } while ($weg && $wahl);
        $fragen = array_filter(array_keys($wahl), static fn(int $i): bool => $alle[$i]['typ'] !== 'info');
        return count($fragen) >= 2 && array_intersect($fragen, $einw) ? $wahl : [];
    }

    private static function kennzeichnen(array $b): array {
        $b['seite'] = 'kontakt';
        if (($b['typ'] ?? '') !== 'auswahl') return $b;
        $ja = $mail = $tel = [];
        foreach (array_keys($b['optionen'] ?? []) as $n) {
            $v = (string)($b['versand'][$n] ?? '');
            $stimmt = [];
            foreach (array_intersect_key(self::JA, array_filter($b, 'is_array')) as $feld => $_) $stimmt[] = ($b[$feld][$n] ?? '') === ($feld === 'dokversand' ? 'mail' : 'ja');
            if (is_array($b['versand'] ?? null)) $stimmt[] = str_starts_with($v, 'email');
            if ($stimmt && !in_array(false, $stimmt, true)) $ja[] = $n;
            if (str_starts_with($v, 'email') || ($b['dokversand'][$n] ?? '') === 'mail' || ($b['einwilligung'][$n] ?? '') === 'ja') $mail[] = $n;
            if ($v === 'emailsms' || ($b['einwilligung_sms'][$n] ?? '') === 'ja') $tel[] = $n;
        }
        if ($ja) $b['ja'] = in_array($b['vorwahl'] ?? null, $ja, true) ? $b['vorwahl'] : $ja[0];
        if ($mail) $b['mail'] = $mail;
        if ($tel) $b['tel'] = $tel;
        return $b;
    }
}
