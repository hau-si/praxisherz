<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * SMS an einen Patienten (Seite /telefon/sms). Hauptweg: in T2med in der geöffneten Akte „SMS an Patienten“ klicken
 * (Aufruf praxisherz://?aktion=telefon-sms, Starter) → das Modul liest den Patienten samt Telefonnummern über FHIR und merkt ihn sich wie beim
 * Akteneintrag (Akte.php, verschlüsselt, höchstens 3 Stunden, je Person). Verschickt wird über den Nachrichten-Ausgang der Basis.
 * Die Liste „Zuletzt gesendet“ liegt je Person verschlüsselt vor und wird nach einem Tag gelöscht; Texte werden nicht aufbewahrt.
 */
final class Sms {
    public const AKTION = 'telefon-sms';
    private const MERKEN = 86400;
    private const MAX = 10;

    /** Nummer in der Form +491701234567 (deutsche Nummern mit 0 werden ergänzt); '' wenn unbrauchbar. */
    public static function nummer(string $roh): string {
        $n = preg_replace('/[\s\/().-]/', '', trim($roh)) ?? '';
        if (str_starts_with($n, '00')) $n = '+' . substr($n, 2);
        elseif (str_starts_with($n, '0')) $n = '+49' . substr($n, 1);
        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $n) ? $n : '';
    }

    /** Nummer für den Versand: wie nummer(), aber '' wenn sie der Form nach keine Handynummer ist. */
    public static function handy(string $roh): string { return self::mobil($roh) ? self::nummer($roh) : ''; }

    /** Handynummer? Deutsche Mobilvorwahlen 015x/016x/017x; ausländische Nummern werden nicht beurteilt (gelten als möglich). */
    public static function mobil(string $roh): bool {
        $n = self::nummer($roh);
        return $n !== '' && (!str_starts_with($n, '+49') || preg_match('/^\+491[567]/', $n) === 1);
    }

    /** Nummern des Patienten für die Auswahl: Handynummern zuerst, Festnetz dahinter (dorthin kommt eine SMS meist nicht an). @return list<array{nummer:string,anzeige:string,mobil:bool}> */
    public static function nummern(array $patient): array {
        $o = [];
        foreach ((array)($patient['telefone'] ?? []) as $t) {
            $n = self::nummer((string)$t);
            if ($n !== '' && !isset($o[$n])) $o[$n] = ['nummer' => $n, 'anzeige' => trim((string)$t), 'mobil' => self::mobil($n)];
        }
        $o = array_values($o);
        usort($o, static fn($a, $b) => (int)$b['mobil'] <=> (int)$a['mobil']);
        return $o;
    }

    /** Werte für die Platzhalter der Antworttexte aus dem Patienten (wie ein Anliegen). */
    public static function alsAnliegen(?array $patient): array {
        return ['typ' => '', 'daten' => ['vorname' => (string)($patient['vorname'] ?? ''), 'nachname' => (string)($patient['nachname'] ?? '')]];
    }

    private static function datei(\PraxisherzModul $k): string {
        $o = Anlage::$data . '/akte';
        if (!is_dir($o)) mkdir($o, 0700, true);
        return $o . '/sms-' . hash('sha256', 'sms:' . $k->benutzer()) . '.json';
    }

    /** Zuletzt von dieser Person gesendete SMS (höchstens ein Tag): Zeit, Empfängername, Auftrag. @return list<array{job:string,zeit:int,name:string}> */
    public static function liste(\PraxisherzModul $k, ?int $jetzt = null): array {
        $roh = @file_get_contents(self::datei($k));
        if (!is_string($roh)) return [];
        try { $d = json_decode($k->entschluesseln(trim($roh), 'akte'), true); } catch (\Throwable) { return []; }
        $jetzt ??= time();
        return array_values(array_filter(is_array($d) ? $d : [], static fn($e) => is_array($e) && is_string($e['job'] ?? null) && (int)($e['zeit'] ?? 0) > $jetzt - self::MERKEN));
    }

    /**
     * SMS verschicken. Mit $akte kommt ein Eintrag in die T2med-Akte des aufgerufenen Patienten (nur wenn die Nummer zu ihm gehört
     * oder ausdrücklich $fremd gesetzt ist). $empfaenger: Name für „Zuletzt gesendet“ (Patientenkarte). Liefert die Meldung für die Oberfläche.
     */
    public static function senden(\PraxisherzModul $k, T2med $t2med, string $an, string $text, bool $akte, string $kuerzel, ?int $jetzt = null, string $empfaenger = ''): string {
        $jetzt ??= time();
        $nummer = self::handy($an);
        if ($nummer === '') throw new \InvalidArgumentException('Bitte eine gültige Handynummer eingeben, z. B. 0170 1234567. An Festnetznummern geht keine SMS.');
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '' || mb_strlen($text) > Antworttexte::MAX_TEXT) throw new \InvalidArgumentException('Der SMS-Text fehlt oder ist länger als ' . Antworttexte::MAX_TEXT . ' Zeichen.');
        $s = Akte::aktuell($k, $jetzt);
        $eigene = $s !== null && in_array($nummer, array_column(self::nummern($s['patient']), 'nummer'), true);
        $job = $k->smsSenden($nummer, $text);
        $name = $eigene ? trim($s['patient']['vorname'] . ' ' . $s['patient']['nachname']) : mb_substr($empfaenger, 0, 120);
        // Die SMS ist schon im Ausgang: Scheitert nur die Liste „Zuletzt gesendet“, darf das nicht wie ein gescheiterter Versand aussehen.
        try {
            $liste = self::liste($k, $jetzt);
            array_unshift($liste, ['job' => $job, 'zeit' => $jetzt, 'name' => $name]);
            $inhalt = $k->verschluesseln((string)json_encode(array_slice($liste, 0, self::MAX), JSON_UNESCAPED_UNICODE), 'akte');
            $tmp = self::datei($k) . '.neu';
            if (file_put_contents($tmp, $inhalt) === strlen($inhalt)) { chmod($tmp, 0600); rename($tmp, self::datei($k)); }
        } catch (\Throwable $x) { error_log('telefon sms-liste: ' . get_class($x)); }
        $meldung = 'SMS wird verschickt (innerhalb einer Minute).';
        if (!$akte) return $meldung;
        if ($s === null) return $meldung . ' Kein Akteneintrag: Es ist kein Patient aus T2med aufgerufen.';
        if (!$eigene) return $meldung . ' Kein Akteneintrag: Die Nummer steht nicht in der Akte des aufgerufenen Patienten.';
        try {
            $t2med->eintragSchreiben((string)$s['basis'], (string)$s['kontext'], (string)$s['token'], $kuerzel, 'SMS an Patient (' . $nummer . '): ' . preg_replace('/\s*\n\s*/', ' ', $text), $jetzt);
        } catch (\RuntimeException $e) {
            return $meldung . ' Der Akteneintrag ist nicht gelungen: ' . $e->getMessage();
        }
        return $meldung . ' In die T2med-Akte eingetragen.';
    }
}
