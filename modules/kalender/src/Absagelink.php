<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Link „Absagen: …“ in der SMS zu Terminen, die das Team vergibt oder verlegt; dürfen Patienten die Terminart selbst verschieben, heißt er „Ändern oder absagen: …“. Er führt auf
 * dieselbe Seite der Homepage wie bei einer Online-Buchung und geht denselben Weg zurück (OnlineEingang::annehmen, Termine::absagenPerLink, Verschieben); nach außen ist alles
 * gleich. Er geht auch, wenn „Online buchen“ aus ist. Die Adresse baut Aenderlink.
 */
final class Absagelink {
    private const NAME = 'absage_link';
    /** Ab dieser Fassung nimmt das Plugin Absagen auch an, wenn dort weder Akuttermin noch Online-Anfrage eingeschaltet ist. */
    private const PLUGIN_ALLEIN = '0.17.0';
    /** Meldet sich die Homepage so lange nicht (Sekunden), steht kein Link mehr in der SMS: Dort ginge die Absage ins Leere. */
    private const STILL = 86400;
    public const PLATZ = Aenderlink::PLATZ;
    /** Länger darf der Link nicht sein; sonst passte die SMS bei niemandem mehr. */
    private const LAENGE = 180;

    /** Schalter unter Einstellungen → Erinnerung und SMS; Vorgabe an. */
    public static function an(): bool { return Speicher::wert(self::NAME, '1') === '1'; }
    public static function setzen(bool $an): void { Speicher::setzen(self::NAME, $an ? '1' : '0'); }

    /** Braucht es dafür den Weg zur Homepage? Nur, wenn überhaupt Termine vergeben werden. */
    public static function braucht(): bool { return self::an() && Speicher::zahl('SELECT COUNT(*) FROM fenster') > 0; }

    /** Warum steht gerade kein Link in der SMS? '' = es geht (der Schalter zählt hier nicht). */
    public static function fehlt(\PraxisherzModul $k): string {
        if (!Online::ordnerDa()) return 'Dafür braucht es das Modul Homepage (Einrichtung → Module).';
        if (!$k->nachrichtenBereit()['sms']) return 'Dafür braucht es SMS (Einrichtung → Verbindungen).';
        $ist = Online::ist();
        $s = Online::kontakt($ist);
        return match (true) {
            $ist && $ist['plugin'] !== '' && version_compare($ist['plugin'], Online::arten() ? Online::PLUGIN : self::PLUGIN_ALLEIN, '<') => 'Das Plugin auf der Homepage wird noch aktualisiert. Danach geht es von selbst los.',
            $s === null => 'Noch kein Kontakt zur Homepage.' . ($ist && $ist['meldung'] !== '' ? ' ' . $ist['meldung'] : ' Bitte die Homepage im Modul Homepage verbinden.'),
            $s > self::STILL => 'Die Homepage antwortet seit mehr als einem Tag nicht.',
            !$ist['tabellen'] || $ist['plugin'] === '' => trim('Die Homepage kann keine Absagen annehmen. ' . $ist['meldung']),
            Speicher::wert('online_adresse') === '' => 'Die Adresse der Homepage fehlt noch. Das dauert etwa eine Minute.',
            mb_strlen(self::text(self::PLATZ)) > self::LAENGE => 'Die Adresse der Homepage ist zu lang für eine SMS.',
            default => '',
        };
    }

    /** Kommt der Link in die SMS zu Terminen des Teams? */
    public static function gilt(\PraxisherzModul $k): bool { return self::an() && self::fehlt($k) === ''; }

    /** „ Absagen: https://www.example.org/?pt#<Code>“, mit $aendern „ Ändern oder absagen: …“; dahinter nie ein Punkt. '' = Adresse unbekannt */
    public static function text(string $code, bool $aendern = false): string { return ($l = Aenderlink::mitCode($code)) !== '' ? ($aendern ? ' Ändern oder absagen: ' : ' Absagen: ') . $l : ''; }

    /** Derselbe Link für die Bestätigung einer Online-Buchung; ist er zu lang, fehlt er bei allen. */
    public static function online(\PraxisherzModul $k, array $t, bool $aendern = false): string { $l = self::text(Aenderlink::code($k, $t), $aendern); return mb_strlen($l) > self::LAENGE ? '' : $l; }

    /**
     * Kann der Patient nach einer Absage der Praxis über seinen Link gleich eine neue Zeit wählen? Dafür müssen die Zeiten der Terminart dort für alle stehen (nicht „nur mit Terminlink“) und das Plugin den
     * Link verstehen. Das hängt nie am Patienten, sonst verriete die SMS, wer hier bekannt ist; auch nicht am Schalter für den Link zum Absagen. @param array<string,mixed> $t Termine::eins()
     */
    public static function neueZeit(\PraxisherzModul $k, array $t): bool {
        $a = Terminarten::eine((string)($t['terminart'] ?? ''));
        $s = Online::kontakt($ist = Online::ist());
        return $a && Verschieben::an() && (int)$a['online'] === 1 && $a['online_weg'] === 'alle' && (int)$a['aktiv'] === 1 && !Online::halt() && $k->nachrichtenBereit()['sms'] && $s !== null && $s <= self::STILL && $ist['tabellen']
            && Aenderlink::lang() && Aenderlink::nummer($a) > 0 && (int)$t['beginn'] % 300 === 0 && ($l = Aenderlink::mitCode(Aenderlink::platz($t, true))) !== '' && mb_strlen($l) <= self::LAENGE;
    }
}
