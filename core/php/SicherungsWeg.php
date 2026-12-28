<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Schalter „Zahlen aus der T2med-Sicherung“ (Einrichtung → T2med → Zahlen aus T2med): welcher eine Rechner liefern darf. Je Lieferung ein eigener Schalter mit eigener Warnung:
 * „auswertung“ = Summen für das Modul (die Basis sieht keine Zahlen und keine Pakete, sie nennt dem Agent nur den Weg), „verzeichnis“ = Stammdaten für das Patientenverzeichnis (VerzeichnisAbgleich),
 * „hinweise“ = Angaben je Patient, „rechnungen“ = Zahlungsstand der Privatrechnungen, beide für das Modul Auswertung (derselbe Eingang wie die Summen; auch diese Pakete sieht die Basis nicht).
 * Ab Werk aus (docs/MODUL-SCHNITTSTELLE.md, „Summen aus der T2med-Sicherung“).
 * Gespeichert wird nur bei einem Knopfdruck; Abfragen des Agents schreiben nichts.
 */
final class SicherungsWeg {
    public const MODUL = 'auswertung';
    /** Zweimal kurz nacheinander ist ein Doppelklick, auch wenn der Agent schon geantwortet hat. */
    private const PAUSE = 20;

    /** Gleich wie Ansicht::HAFTUNG im Modul (Test) */
    public const HAFTUNG = 'Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.';
    /** Wortlaut der Warnung: Mit dem Einschalten wird festgehalten, welcher galt. */
    public const WARNUNG = [
        'Der Agent öffnet auf dem T2med-Server die Datei der letzten Datensicherung, nur zum Lesen. Die laufende Datenbank von T2med berührt er nicht.',
        'In der Sicherung stehen alle Patientendaten. Beim Zählen laufen Namen, Geburtsdaten, Diagnosen und Freitexte kurz durch den Arbeitsspeicher des T2med-Servers und werden dort verworfen.',
        'An Praxisherz gehen nur Summen: Anzahl und Betrag je Quartal, Ziffer, Vertrag und Arztkürzel, dazu Fallzahlen und die Zahl der DMP-Dokumentationen je Programm: erste und folgende, Abstand zur vorigen und ob rechtzeitig verschickt. Keine Namen, Geburtsdaten, Diagnosen, Patientennummern, LANR oder BSNR.',
        'T2med bietet diesen Weg nicht an. Nach einem Update von T2med kann er anhalten. Ob Ihr Vertrag mit T2med ihn erlaubt, klären Sie bitte selbst.',
    ];

    public const WARNUNG_VERZEICHNIS = [
        'Der Agent liest auf dem T2med-Server die Datei der letzten Datensicherung, nur zum Lesen. Die laufende Datenbank von T2med berührt er nicht.',
        'An Praxisherz gehen Angaben zu jedem einzelnen Patienten: Name, Geburtsdatum, Geschlecht, Telefon, E-Mail, Anschrift, Versicherung, HZV-Vertrag, Chronisch, Pflegegrad und Sterbedatum. Pins nur, wenn Sie das unten eigens einschalten: zuerst nur ihre Namen mit der Zahl der Patienten, danach je Patient nur, ob er einen der gewählten trägt. Diagnosen und Leistungen gehen nicht mit.',
        'Unter „Welche Patienten?“ können Sie Altpatienten ausschließen. Dann liest der Agent auf dem T2med-Server auch Leistungstage, Fälle und Termine. Nach Praxisherz kommen daraus nur Zahlen und, wenn Sie nach Ärzten auswählen, die Arztkürzel mit der Zahl ihrer Patienten. Wer ausgelassen ist, verlässt den T2med-Server nicht.',
        'Der Weg ist verschlüsselt, und Praxisherz ändert nie etwas in T2med. Vor dem ersten Übernehmen sehen Sie, was sich im Verzeichnis ändern würde.',
        'T2med bietet diesen Weg nicht an. Ob Ihr Vertrag mit T2med ihn erlaubt und was dazu in Ihr Verzeichnis der Verarbeitungstätigkeiten gehört, klären Sie bitte selbst.',
    ];

    public const WARNUNG_HINWEISE = [
        'Der Agent liest auf dem T2med-Server die Datei der letzten Datensicherung, nur zum Lesen. Die laufende Datenbank von T2med berührt er nicht.',
        'An Praxisherz gehen Gesundheitsdaten zu einzelnen Patienten: Patientennummer, Tage und Ziffern der letzten Quartale, HZV- und DMP-Teilnahme, zu den letzten DMP-Dokumentationen auch Tag, vereinbarter Abstand, Arztkürzel und ob sie unterschrieben, verschickt, von der Datenstelle quittiert oder fehlerhaft sind, und die Diagnosen, die eine Regel braucht (zum Beispiel chronische und geriatrische, Palliativbehandlung). Darunter können auch psychische sein. Den Tag des nächsten Termins und die Namen der Terminarten nur, wenn Sie das in der Auswertung eigens einschalten. Suchterkrankungen außer Tabak gehen nie mit.',
        'Gespeichert wird verschlüsselt und nur der letzte Stand, höchstens 30 Tage. In der Datensicherung von Praxisherz ist er nicht. Ausschalten löscht sofort.',
        'Jeder Hinweis ist nur eine Frage. Eingetragen werden darf nur, was gemacht und dokumentiert ist.',
        'T2med bietet diesen Weg nicht an. Ob Ihr Vertrag mit T2med ihn erlaubt und was dazu in Ihr Verzeichnis der Verarbeitungstätigkeiten und in eine Datenschutz-Folgenabschätzung gehört, klären Sie bitte selbst.',
    ];

    public const WARNUNG_RECHNUNGEN = [
        'Der Agent liest auf dem T2med-Server die Datei der letzten Datensicherung, nur zum Lesen. Die laufende Datenbank von T2med berührt er nicht.',
        'An Praxisherz gehen alle Privatrechnungen der letzten 24 Monate: Rechnungsnummer, Betrag, Datum, ob bezahlt, teilweise bezahlt (und was noch fehlt), offen oder storniert, und der Tag der letzten Zahlung. Keine Namen, keine Patientennummern, keine Ziffern und keine Diagnosen.',
        'Die Kasse erkennt daran Rechnungen, die in T2med schon bezahlt sind. Von selbst abhaken tut sie erst, wenn Sie das dort eigens einschalten. In T2med wird nichts geändert.',
        'T2med bietet diesen Weg nicht an. Ob Ihr Vertrag mit T2med ihn erlaubt und was dazu in Ihr Verzeichnis der Verarbeitungstätigkeiten gehört, klären Sie bitte selbst.',
    ];

    /** @param string $art auswertung | verzeichnis | hinweise | rechnungen */
    public function __construct(private Database $db, private string $art = self::MODUL) {}

    /** @return list<string> Warnung zu diesem Schalter */
    public function warnung(): array { return ['verzeichnis' => self::WARNUNG_VERZEICHNIS, 'hinweise' => self::WARNUNG_HINWEISE, 'rechnungen' => self::WARNUNG_RECHNUNGEN][$this->art] ?? self::WARNUNG; }

    /** @return array{an:bool, pc:string, wer:string, zeit:int, warnung:string, marke:string, lesen:int, gestellt:int} gestellt = wann zuletzt um eine Lieferung gebeten wurde (neue Marke) */
    public function conf(): array {
        $c = json_decode((string)$this->db->setting($this->art . '.sicherung'), true);
        $c = is_array($c) ? $c : [];
        return ['an' => ($c['an'] ?? false) === true, 'pc' => (string)($c['pc'] ?? ''), 'wer' => (string)($c['wer'] ?? ''), 'zeit' => (int)($c['zeit'] ?? 0), 'warnung' => (string)($c['warnung'] ?? ''),
            'marke' => (string)($c['marke'] ?? ''), 'lesen' => (int)($c['lesen'] ?? 0), 'gestellt' => (int)($c['gestellt'] ?? max((int)($c['lesen'] ?? 0), (int)($c['zeit'] ?? 0)))];
    }

    /** Lesen und Schreiben unter einer Sperre: Sonst schaltete eine geänderte Auswahl wieder ein, was jemand im selben Augenblick ausgeschaltet hat. */
    private function speichern(array $neu): void { $this->db->transaction(fn() => $this->db->store($this->art . '.sicherung', (string)json_encode($neu + $this->conf(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))); }
    private static function marke(): string { return bin2hex(random_bytes(4)); }

    /** Prüfsumme des Wortlauts, der jetzt gilt; steht als Feld „wortlaut“ im Formular der Hinweise */
    public function wortlaut(): string { return substr(hash('sha256', implode("\n", $this->warnung())), 0, 16); }
    /** Hat jemand dem Wortlaut zugestimmt, der jetzt gilt? Sonst liefert der Agent nur, was vorher schon ging. */
    public function bestaetigt(): bool { $c = $this->conf(); return $c['an'] && hash_equals($this->wortlaut(), $c['warnung']); }

    /** @param ?array $platz Arbeitsplaetze::holen() @param ?string $gezeigt Wortlaut, den das Formular zeigte: Eine vor dem Update geöffnete Seite ist keine Zustimmung zum neuen. null = nicht geprüft */
    public function einschalten(?array $platz, bool $gelesen, string $wer, ?string $gezeigt = null): void {
        if ($platz === null) throw new Problem('Bitte den T2med-Server auswählen.');
        if (!$gelesen) throw new Problem('Bitte zuerst den Haken unter dem Hinweis setzen.');
        $warnung = $this->wortlaut();
        if ($gezeigt !== null && !hash_equals($warnung, $gezeigt)) throw new Problem('Der Text hat sich geändert, seit Sie die Seite geöffnet haben. Bitte neu lesen und den Haken noch einmal setzen.');
        $this->db->transaction(function () use ($platz, $wer, $warnung): void {
            // Doppelklick oder eine alte Seite: Es ist schon an, der Agent soll nicht noch einmal lesen
            $c = $this->conf(); if ($c['an'] && $c['pc'] === (string)$platz['id'] && $c['warnung'] === $warnung) return;
            $this->speichern(['an' => true, 'pc' => (string)$platz['id'], 'wer' => $wer, 'zeit' => time(), 'warnung' => $warnung, 'marke' => self::marke(), 'lesen' => 0, 'gestellt' => time()]);
        });
    }

    public function ausschalten(): void { $this->speichern(['an' => false, 'marke' => '', 'lesen' => 0]); }

    /** Eine neue Marke genügt, der Agent holt sie bei seiner nächsten Abfrage. Ob gerade schon gelesen wird, prüft T2medLesen::bitte(). false = eben erst gewünscht */
    public function lesen(?int $jetzt = null): bool {
        $c = $this->conf(); $jetzt ??= time();
        if (!$c['an']) throw new Problem('Das Lesen aus der Sicherung ist ausgeschaltet.', 409);
        if ($jetzt - $c['lesen'] < self::PAUSE) return false;
        $this->speichern(['marke' => self::marke(), 'lesen' => $jetzt, 'gestellt' => $jetzt]);
        return true;
    }

    /** Andere Auswahl: Der Agent liest dieselbe Sicherung noch einmal. */
    public function neu(): void { $this->speichern(['marke' => self::marke(), 'gestellt' => time()]); }

    public function darf(string $platz): bool { $c = $this->conf(); return $c['an'] && $platz !== '' && hash_equals($c['pc'], $platz); }

    /** Feld „auswertung“, „verzeichnis“, „hinweise“ bzw. „rechnungen“ in der Antwort auf /agent/abholen: nur für den gewählten Rechner, sonst null. */
    public function fuerAgent(string $platz): ?array {
        $c = $this->conf();
        return $c['an'] && $c['pc'] === $platz ? ['pfad' => '/agent/' . (in_array($this->art, ['hinweise', 'rechnungen'], true) ? self::MODUL : $this->art), 'marke' => $c['marke']] + ($this->art === 'hinweise' ? ['dmp' => $this->bestaetigt()] : []) : null;
    }

    /** Agent älter als der auf diesem Server? $neu = '' (unbekannt) heißt nein. */
    public static function alt(string $ist, string $neu): bool { return $ist !== '' && $neu !== '' && version_compare($ist, $neu, '<'); }

    /** Was das Modul zu sehen bekommt (Kopfzeile Arbeitsplatz, nur für das Modul Auswertung). */
    public function kopf(?array $platz, string $neu): array {
        $c = $this->conf();
        if (!$c['an']) return ['an' => false];
        $v = (string)($platz['version'] ?? '');
        return ['an' => true, 'pc' => (string)($platz['name'] ?? ''), 'da' => $platz !== null, 'online' => $platz !== null && time() - (int)$platz['zuletzt'] <= Arbeitsplaetze::ONLINE, 'zuletzt' => (int)($platz['zuletzt'] ?? 0),
            'system' => (string)($platz['system'] ?? ''), 'version' => $v, 'neu' => $neu, 'alt' => self::alt($v, $neu), 'marke' => $c['marke'], 'lesen' => $c['lesen'], 'seit' => $c['zeit']];
    }
}
