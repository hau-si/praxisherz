<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Antworttexte für SMS an Patienten (Telefon → Einstellungen → Antworttexte): je Text eine Art (Rezept, Überweisung, … oder alle),
 * Platzhalter wie {{anrede}} oder {{medikamente}}. An einem Anliegen stehen die passenden Texte als Knöpfe; ein Klick setzt den Text ein.
 * Dazu das Kürzel für Akteneinträge in T2med. Die Datei enthält keine Patientendaten (nur die Vorlagen).
 */
final class Antworttexte {
    public const ARTEN = ['alle' => 'Alle Anliegen', 'rezept' => 'Rezept', 'ueberweisung' => 'Überweisung', 'termin' => 'Termin', 'rueckruf' => 'Rückruf', 'sonstiges' => 'Sonstiges', 'email' => 'E-Mail'];
    public const PLATZHALTER = ['anrede' => '„Guten Tag Vorname Nachname“', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'medikamente' => 'Medikamente (in einer Zeile)',
        'fachrichtung' => 'Fachrichtung der Überweisung', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis', 'datum' => 'heutiges Datum'];
    public const MAX_TEXT = 320;
    private const MAX_ANZAHL = 40;

    private static function datei(): string { return Anlage::$data . '/antworttexte.json'; }

    /** Muster beim ersten Öffnen (frei änderbar). */
    public static function muster(): array {
        return [
            ['id' => 'm0000001', 'titel' => 'E-Rezept auf der Karte', 'art' => 'rezept', 'text' => '{{anrede}}, Ihr E-Rezept liegt auf Ihrer Versichertenkarte und kann in jeder Apotheke eingelöst werden. Ihre {{praxis}}'],
            ['id' => 'm0000007', 'titel' => 'Rezept versandt', 'art' => 'rezept', 'text' => '{{anrede}}, Ihr Rezept ist heute per Post an Sie abgeschickt worden. Ihre {{praxis}}'],
            ['id' => 'm0000002', 'titel' => 'Rezept zum Abholen', 'art' => 'rezept', 'text' => '{{anrede}}, Ihr Rezept liegt ab morgen am Empfang zur Abholung bereit. Ihre {{praxis}}'],
            ['id' => 'm0000003', 'titel' => 'Überweisung zum Abholen', 'art' => 'ueberweisung', 'text' => '{{anrede}}, Ihre Überweisung liegt ab morgen am Empfang zur Abholung bereit. Bitte bringen Sie Ihre Versichertenkarte mit. Ihre {{praxis}}'],
            ['id' => 'm0000006', 'titel' => 'Termin: bitte zurückrufen', 'art' => 'termin', 'text' => '{{anrede}}, bitte rufen Sie uns wegen Ihres Terminwunsches zurück{{praxis_telefon_satz}}. Ihre {{praxis}}'],
            ['id' => 'm0000004', 'titel' => 'Bitte zurückrufen', 'art' => 'alle', 'text' => '{{anrede}}, bitte rufen Sie uns wegen Ihres Anliegens zurück{{praxis_telefon_satz}}. Ihre {{praxis}}'],
            ['id' => 'm0000005', 'titel' => 'Erledigt', 'art' => 'alle', 'text' => '{{anrede}}, wir haben Ihr Anliegen erhalten und bearbeitet. Ihre {{praxis}}'],
        ];
    }

    /** @return array{kuerzel:string, texte:list<array{id:string,titel:string,art:string,text:string}>} */
    public static function laden(): array {
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        if (!is_array($d) || !is_array($d['texte'] ?? null)) return ['kuerzel' => 'TEL', 'texte' => self::muster()];
        $texte = [];
        foreach ($d['texte'] as $t) {
            if (is_array($t) && is_string($t['id'] ?? null) && isset(self::ARTEN[$t['art'] ?? '']) && is_string($t['titel'] ?? null) && is_string($t['text'] ?? null)) {
                $texte[] = ['id' => $t['id'], 'titel' => $t['titel'], 'art' => $t['art'], 'text' => $t['text']];
            }
        }
        return ['kuerzel' => is_string($d['kuerzel'] ?? null) && preg_match('/^[A-Za-z0-9]{1,8}$/D', $d['kuerzel']) ? $d['kuerzel'] : 'TEL', 'texte' => $texte];
    }

    /**
     * Speichern aus dem Formular: Felder titel[], art[], text[], id[] (gleich lang), weg[] (zu löschende IDs), kuerzel.
     * Unbekannte Platzhalter und zu lange Texte werden abgelehnt.
     */
    public static function speichern(array $in): void {
        // Ein einzelner Text (Feld „einzeln“): die übrigen und das Kürzel bleiben, wie sie sind
        if (!empty($in['einzeln'])) {
            $da = self::laden();
            $texte = array_column($da['texte'], null, 'id');
            foreach ((array)($in['text'] ?? []) as $i => $text) {
                $id = (string)(((array)($in['id'] ?? []))[$i] ?? '');
                $texte[isset($texte[$id]) ? $id : 'neu' . $i] = ['id' => $id, 'titel' => (string)(((array)($in['titel'] ?? []))[$i] ?? ''), 'art' => (string)(((array)($in['art'] ?? []))[$i] ?? 'alle'), 'text' => (string)$text];
            }
            $in = ['kuerzel' => $in['kuerzel'] ?? $da['kuerzel'], 'weg' => $in['weg'] ?? []];
            foreach ($texte as $t) foreach ($t as $f => $w) $in[$f][] = $w;
        }
        $kuerzel = trim((string)($in['kuerzel'] ?? 'TEL'));
        if (!preg_match('/^[A-Za-z0-9]{1,8}$/D', $kuerzel)) throw new \InvalidArgumentException('Kürzel für Akteneinträge: 1 bis 8 Buchstaben oder Ziffern, z. B. TEL.');
        $weg = array_flip(array_map('strval', is_array($in['weg'] ?? null) ? $in['weg'] : []));
        $texte = [];
        foreach ((array)($in['text'] ?? []) as $i => $text) {
            $id = (string)(($in['id'] ?? [])[$i] ?? '');
            $titel = trim((string)(($in['titel'] ?? [])[$i] ?? ''));
            $art = (string)(($in['art'] ?? [])[$i] ?? 'alle');
            $text = trim(str_replace(["\r\n", "\r"], "\n", (string)$text));
            if (isset($weg[$id]) && $id !== '') continue;
            if ($titel === '' && $text === '') continue;                 // leere Zeile „Neuer Text“
            if ($titel === '' || mb_strlen($titel) > 60) throw new \InvalidArgumentException('Jeder Antworttext braucht einen Namen (höchstens 60 Zeichen).');
            if ($text === '' || mb_strlen($text) > self::MAX_TEXT) throw new \InvalidArgumentException('„' . $titel . '“: Text fehlt oder ist länger als ' . self::MAX_TEXT . ' Zeichen.');
            if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('„' . $titel . '“: unbekannte Art.');
            if (preg_match('/[\x00-\x09\x0B-\x1F\x7F<>]/u', $titel . $text)) throw new \InvalidArgumentException('„' . $titel . '“: ungültige Zeichen.');
            preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $text, $m);
            foreach ($m[1] as $p) if (!isset(self::PLATZHALTER[$p]) && $p !== 'praxis_telefon_satz') throw new \InvalidArgumentException('„' . $titel . '“: unbekannter Platzhalter {{' . $p . '}}.');
            $texte[] = ['id' => preg_match('/^[a-z0-9]{8}$/D', $id) ? $id : bin2hex(random_bytes(4)), 'titel' => $titel, 'art' => $art, 'text' => $text];
        }
        if (count($texte) > self::MAX_ANZAHL) throw new \InvalidArgumentException('Höchstens ' . self::MAX_ANZAHL . ' Antworttexte.');
        $inhalt = (string)json_encode(['kuerzel' => $kuerzel, 'texte' => $texte], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $tmp = self::datei() . '.neu';
        if (file_put_contents($tmp, $inhalt) !== strlen($inhalt)) throw new \RuntimeException('Antworttexte ließen sich nicht speichern.');
        chmod($tmp, 0600);
        rename($tmp, self::datei());
    }

    /** Art eines Anliegens (Typ von Kienzlefon bzw. der Homepage). */
    public static function art(string $typ): string {
        return match (true) {
            $typ === 'rezeptbestellung' => 'rezept',
            $typ === 'ueb_req' => 'ueberweisung',
            $typ === 'termin' => 'termin',
            str_starts_with($typ, 'rueckruf') => 'rueckruf',
            $typ === 'email' => 'email',
            default => 'sonstiges',
        };
    }

    /** Texte für ein Anliegen: erst die der eigenen Art, dann „Alle“; Platzhalter eingesetzt. @return list<array{titel:string,text:string}> */
    public static function fuer(array $v, array $praxis, ?array $daten = null, ?array $patient = null): array {
        $art = self::art((string)($v['typ'] ?? ''));
        $texte = ($daten ?? self::laden())['texte'];
        // E-Mail-Anliegen: zuerst die Texte für E-Mails, dann die für „Sonstiges“
        $eigene = array_filter($texte, fn($t) => $t['art'] === $art);
        if ($art === 'email') $eigene = [...$eigene, ...array_filter($texte, fn($t) => $t['art'] === 'sonstiges')];
        $alle = array_filter($texte, fn($t) => $t['art'] === 'alle');
        return array_values(array_map(fn($t) => ['titel' => $t['titel'], 'text' => self::einsetzen($t['text'], $v, $praxis, null, $patient)], [...$eigene, ...$alle]));
    }

    /** Platzhalter einsetzen; leere Werte fallen weg (doppelte Leerzeichen und Satzzeichen werden bereinigt). */
    public static function einsetzen(string $text, array $v, array $praxis, ?int $jetzt = null, ?array $patient = null): string {
        $d = is_array($v['daten'] ?? null) ? $v['daten'] : [];
        // Zugeordneter Patient (gewählt oder sicher erkannt) gilt für den Namen: ohne Whisper steht im Anliegen sonst „(Aufnahme anhören)“ (Hinweis des Nutzers 20.12.2026)
        foreach (['vorname', 'nachname'] as $f) if (is_scalar($patient[$f] ?? null) && trim((string)$patient[$f]) !== '') $d[$f] = trim((string)$patient[$f]);
        $w = static fn(string $k): string => is_scalar($d[$k] ?? null) && !in_array(trim((string)$d[$k]), ['', 'unbekannt', Vorgaenge::OHNE_TEXT], true) ? trim((string)$d[$k]) : '';
        $name = trim($w('vorname') . ' ' . $w('nachname'));
        $telefon = self::praxisTelefon((string)($praxis['contact'] ?? ''));
        // Bei mehreren Anliegen (anliegen_liste) Medikamente und Fachrichtungen aus allen Anliegen zusammennehmen.
        $meds = [$w('medikamente')];
        $fach = [$w('fachrichtung')];
        foreach ((array)($d['anliegen_liste'] ?? []) as $a) {
            if (!is_array($a)) continue;
            $meds[] = is_scalar($a['medikamente'] ?? null) ? trim((string)$a['medikamente']) : '';
            $fach[] = is_scalar($a['fachrichtung'] ?? null) ? trim((string)$a['fachrichtung']) : '';
        }
        $med = implode(', ', array_filter(array_map('trim', preg_split('/\n+/', implode("\n", $meds)) ?: [])));
        $fachText = implode(', ', array_unique(array_filter($fach, fn($f) => $f !== '' && $f !== 'unbekannt')));
        $werte = ['anrede' => 'Guten Tag' . ($name !== '' ? ' ' . $name : ''), 'vorname' => $w('vorname'), 'nachname' => $w('nachname'), 'medikamente' => $med,
            'fachrichtung' => $fachText, 'praxis' => trim((string)($praxis['name'] ?? '')) ?: 'Praxis', 'praxis_telefon' => $telefon,
            'praxis_telefon_satz' => $telefon !== '' ? ' (' . $telefon . ')' : '', 'datum' => date('d.m.Y', $jetzt ?? time())];
        $out = (string)preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static fn($m) => $werte[$m[1]] ?? '', $text);
        $out = (string)preg_replace(['/[ \t]{2,}/', '/ ([,.!?])/'], [' ', '$1'], $out);
        return mb_substr(trim($out), 0, self::MAX_TEXT);
    }

    /** Erste Telefonnummer aus „Kontakt“ der Praxisdaten (z. B. „Tel. 01234 56789 · info@…“). */
    public static function praxisTelefon(string $kontakt): string {
        return preg_match('/\+?\d[\d \/()-]{4,}\d/', $kontakt, $m) ? trim($m[0]) : '';
    }
}
