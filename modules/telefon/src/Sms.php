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
        foreach ([...(array)($patient['telefone'] ?? []), FertigAnsicht::nummerLesbar((string)($patient['handy'] ?? ''))] as $t) {       // handy: im Verzeichnis ein eigenes Feld
            $n = self::nummer((string)$t);
            if ($n !== '' && !isset($o[$n])) $o[$n] = ['nummer' => $n, 'anzeige' => trim((string)$t), 'mobil' => self::mobil($n)];
        }
        $o = array_values($o);
        usort($o, static fn($a, $b) => (int)$b['mobil'] <=> (int)$a['mobil']);
        return $o;
    }

    /** Eintrag im Verzeichnis der Basis zum Patienten der Seite SMS: aus T2med, sonst der gewählte (?nr=, nur mit Recht); null = keiner. */
    public static function eintrag(\PraxisherzModul $k): ?array {
        if (($a = Akte::aktuell($k)) !== null) {
            $v = \PraxisherzPatienten::verzeichnis();
            try { return $v ? $v::sicher(['nummer' => (string)$a['patient']['nummer'], 'vorname' => (string)$a['patient']['vorname'], 'nachname' => (string)$a['patient']['nachname'], 'geburtsdatum' => (string)$a['patient']['geburt']]) : null; } catch (\PDOException) { return null; }
        }
        $nr = is_string($_GET['nr'] ?? null) ? $_GET['nr'] : '';
        return $nr !== '' && $k->recht('patienten') ? Verzeichnis::nachPatientennummer($nr) : null;
    }

    /** Gehört die Nummer dem Patienten der Seite SMS? $akte = aus T2med aufgerufen (dort stehen seine Nummern), $eintrag = im Verzeichnis (Verzeichnis::seine). */
    public static function hinterlegt(?array $akte, ?array $eintrag, string $nr): bool {
        if ($akte !== null && in_array($nr, array_column(self::nummern($akte), 'nummer'), true)) return true;
        return Verzeichnis::seine($eintrag, $nr);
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

    private static function listeSchreiben(\PraxisherzModul $k, array $liste): void {
        $inhalt = $k->verschluesseln((string)json_encode(array_slice(array_values($liste), 0, self::MAX), JSON_UNESCAPED_UNICODE), 'akte');
        $tmp = self::datei($k) . '.neu';
        if (file_put_contents($tmp, $inhalt) === strlen($inhalt)) { chmod($tmp, 0600); rename($tmp, self::datei($k)); }
    }

    /**
     * Eben verschickte eigene SMS zurücknehmen, solange die Basis sie noch nicht verschickt; sie verschwindet aus „Zuletzt gesendet“.
     * true = dazu steht schon ein Eintrag in der T2med-Akte (der bleibt dort). $schon: war bereits zurückgenommen (Seite neu geladen, zweiter Klick).
     */
    public static function zuruecknehmen(\PraxisherzModul $k, string $job, ?int $jetzt = null, ?bool &$schon = null): bool {
        $schon = false;
        return Anlage::gesperrt(self::SPERRE, static function () use ($k, $job, $jetzt, &$schon): bool {
            $alt = self::schonZurueck($k, $job);
            if ($alt !== null) { $schon = true; return $alt['akte']; }
            $liste = self::liste($k, $jetzt);
            $e = null;
            foreach ($liste as $x) if ($job !== '' && $x['job'] === $job) $e = $x;
            if ($e === null || !method_exists($k, 'nachrichtZurueck') || !$k->nachrichtZurueck($job)) throw new \InvalidArgumentException('Zu spät: Die SMS ist schon unterwegs.');
            self::zurueckMerken($k, $job, '', 'sms', !empty($e['akte']));
            try { Kurzverlauf::vergessen($k, ['s:' . $job]); } catch (\Throwable $x) { error_log('telefon: Kurzverlauf: ' . get_class($x)); }
            try { self::listeSchreiben($k, array_filter($liste, static fn($x) => $x['job'] !== $job)); } catch (\Throwable $x) { error_log('telefon sms-liste: ' . get_class($x)); }
            return !empty($e['akte']);
        });
    }

    /** Meldung nach dem Zurücknehmen; $schon = es war schon zurückgenommen – nie „zu spät“, denn verschickt wurde nichts. */
    public static function zurueckMeldung(string $art, bool $schon): string {
        $was = self::wort($art);
        return $schon ? 'Schon zurückgenommen: Diese ' . $was . ' wurde nicht verschickt.' : 'Zurückgenommen: Die ' . $was . ' wurde nicht verschickt.';
    }

    /** „E-Mail“, „KIM-Nachricht“ oder „SMS“ zur Art eines Auftrags. */
    public static function wort(string $art): string { return ['mail' => 'E-Mail', 'kim' => 'KIM-Nachricht'][$art] ?? 'SMS'; }

    private const SPERRE = 'smszurueck';
    private static function zurueckDatei(): string { return Anlage::$data . '/senden-zurueck.json'; }

    /** Zurückgenommene Aufträge (SMS und E-Mail) einen Tag lang merken: Auftrag → Prüfwert der Person, Anliegen, Art, Zeit; keine Nummer, kein Text. */
    public static function zurueckMerken(\PraxisherzModul $k, string $job, string $id, string $art, bool $akte): void {
        try {
            Anlage::gesperrt(self::SPERRE, static function () use ($k, $job, $id, $art, $akte): void {
                $alle = json_decode((string)@file_get_contents(self::zurueckDatei()), true);
                $alle = array_filter(is_array($alle) ? $alle : [], static fn($x) => is_array($x) && (int)($x['zeit'] ?? 0) > time() - self::MERKEN);
                $alle[$job] = ['wer' => hash('sha256', $k->benutzer()), 'id' => $id, 'art' => $art, 'akte' => $akte, 'zeit' => time()];
                Anlage::atomar(self::zurueckDatei(), (string)json_encode($alle), 0600);
            });
        } catch (\Throwable $x) { error_log('telefon senden-zurueck: ' . get_class($x)); }
    }

    /** Hat diese Person den Auftrag schon zurückgenommen ($id = Anliegen, '' = Seite „SMS“ und Patientenkarte)? @return ?array{art: string, akte: bool} */
    public static function schonZurueck(\PraxisherzModul $k, string $job, string $id = ''): ?array {
        $alle = json_decode((string)@file_get_contents(self::zurueckDatei()), true);
        $x = is_array($alle) ? ($alle[$job] ?? null) : null;
        return is_array($x) && ($x['wer'] ?? '') === hash('sha256', $k->benutzer()) && ($x['id'] ?? '') === $id ? ['art' => (string)($x['art'] ?? ''), 'akte' => !empty($x['akte'])] : null;
    }

    /**
     * Wartezeit einer SMS, nach der in derselben Anfrage noch der Eintrag in die T2med-Akte folgt: T2med darf dafür bis zu 30 Sekunden brauchen,
     * und erst danach sieht die Person den Knopf. Deshalb bleibt die SMS so viel länger liegen (Höchstwert der Basis: 60 Sekunden).
     */
    public static function haltezeit(int $warten, bool $akte): int { return $warten > 0 && $akte ? max($warten, min(60, $warten + 30)) : $warten; }

    /** Sekunden, die „Rückgängig“ ab jetzt dasteht. $g: zeit = Knopf ab, ab = Beginn des Versands; endet früh genug, dass ein Klick im letzten Augenblick ankommt. */
    public static function knopfRest(\PraxisherzModul $k, array $g, ?int $jetzt = null): int {
        return max(0, min($k->rueckRest((int)$g['zeit'], $jetzt), (int)$g['ab'] - 6 - ($jetzt ?? time())));
    }

    /**
     * SMS verschicken. Mit $akte kommt ein Eintrag in die T2med-Akte des aufgerufenen Patienten (nur wenn die Nummer zu ihm gehört
     * oder ausdrücklich $fremd gesetzt ist). $empfaenger: Name für „Zuletzt gesendet“ (Patientenkarte). Liefert die Meldung für die Oberfläche.
     * $warten: so viele Sekunden lässt sie sich noch zurücknehmen; $job bekommt die Kennung des Auftrags.
     */
    public static function senden(\PraxisherzModul $k, T2med $t2med, string $an, string $text, bool $akte, string $kuerzel, ?int $jetzt = null, string $empfaenger = '', int $warten = 0, ?string &$job = null): string {
        $jetzt ??= time();
        $nummer = self::handy($an);
        if ($nummer === '') throw new \InvalidArgumentException('Bitte eine gültige Handynummer eingeben, z. B. 0170 1234567. An Festnetznummern geht keine SMS.');
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '' || mb_strlen($text) > Antworttexte::MAX_TEXT) throw new \InvalidArgumentException('Der SMS-Text fehlt oder ist länger als ' . Antworttexte::MAX_TEXT . ' Zeichen.');
        $s = Akte::aktuell($k, $jetzt);
        $eigene = $s !== null && in_array($nummer, array_column(self::nummern($s['patient']), 'nummer'), true);
        $job = $k->smsSenden($nummer, $text, $warten);
        $name = $eigene ? trim($s['patient']['vorname'] . ' ' . $s['patient']['nachname']) : mb_substr($empfaenger, 0, 120);
        // Die SMS ist schon im Ausgang: Scheitert nur die Liste „Zuletzt gesendet“, darf das nicht wie ein gescheiterter Versand aussehen.
        try {
            $liste = self::liste($k, $jetzt);
            array_unshift($liste, ['job' => $job, 'zeit' => $jetzt, 'name' => $name]);
            self::listeSchreiben($k, $liste);
        } catch (\Throwable $x) { error_log('telefon sms-liste: ' . get_class($x)); }
        if ($eigene) { $p = $s['patient']; Kurzverlauf::sms($k, $job, ['nummer' => (string)($p['nummer'] ?? ''), 'vorname' => (string)$p['vorname'], 'nachname' => (string)$p['nachname'], 'geburtsdatum' => (string)($p['geburt'] ?? '')], $jetzt); }
        $meldung = $warten > 0 ? 'SMS wird gleich verschickt.' : 'SMS wird verschickt (innerhalb einer Minute).';
        if (!$akte) return $meldung;
        if ($s === null) return $meldung . ' Kein Akteneintrag: Es ist kein Patient aus T2med aufgerufen.';
        if (!$eigene) return $meldung . ' Kein Akteneintrag: Die Nummer steht nicht in der Akte des aufgerufenen Patienten.';
        try {
            $t2med->eintragSchreiben((string)$s['basis'], (string)$s['kontext'], (string)$s['token'], $kuerzel, 'SMS an Patient (' . $nummer . '): ' . preg_replace('/\s*\n\s*/', ' ', $text), $jetzt);
        } catch (\PraxisherzUnklar) {
            return $meldung . ' ' . \PraxisherzMarke::FRAGE . ' ' . \PraxisherzMarke::HINWEIS;
        } catch (\RuntimeException $e) {
            return $meldung . ' Der Akteneintrag ist nicht gelungen: ' . $e->getMessage();
        }
        // Für „Rückgängig“ merken: Der Eintrag steht schon in der Akte
        if ($warten > 0) try { self::listeSchreiben($k, array_map(static fn($x) => $x['job'] === $job ? ['akte' => true] + $x : $x, self::liste($k, $jetzt))); } catch (\Throwable $x) { error_log('telefon sms-liste: ' . get_class($x)); }
        return $meldung . ' In die T2med-Akte eingetragen.';
    }
}
