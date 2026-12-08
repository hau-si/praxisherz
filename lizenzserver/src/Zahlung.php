<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Anbindung des Zahlungsdienstes. Die Abo-Logik (Abos.php) kennt nur diese Schnittstelle; welcher Dienst dahintersteht, entscheidet
 * `zahlung` in daten/config.php: '' = keine Bezahlung eingerichtet, 'test' = nachgestellter Zahlungsdienst (nur zum Ausprobieren und für Tests).
 * Ein echter Zahlungsdienst kommt als weitere Klasse dazu (docs/ABO.md); er meldet Zahlungen an /zahlung/meldung.
 */
interface Zahlung {
    /** Bezahlvorgang für ein begonnenes Abo anlegen; liefert die Adresse der Bezahlseite. $zurueck: Adresse der Lizenzseite des Praxisservers. */
    public function start(array $lizenz, array $abo, string $zurueck): string;
    /** Stückzahlen eines laufenden Abos beim Zahlungsdienst ändern (anteilige Verrechnung dort). */
    public function aendern(array $abo): void;
    /** Abbuchung aussetzen bzw. wieder aufnehmen. */
    public function pausieren(array $abo, bool $pause): void;
    /** Adresse des Kundenportals (Zahlungsart, Rechnungen, Kündigung). */
    public function portal(array $abo, string $zurueck): string;
    /** Einen Monatspreis gutschreiben (Praxis wirbt Praxis). */
    public function gutschrift(array $abo, int $cent, string $kennung = ''): void;
}

/**
 * Nachgestellter Zahlungsdienst: Die „Bezahlseite“ liegt auf dem Lizenzserver selbst (/zahlung/test) und bucht kein Geld. Jeder Klick auf
 * „Zahlung bestätigen“ zählt als bezahlte Rechnung. Die Adresse ist mit einem Prüfwert versehen, damit niemand fremde Lizenzen „bezahlt“.
 */
final class ZahlungTest implements Zahlung {
    public function __construct(private string $basis, private string $salz) {}

    public function pruefwert(int $lizenz): string { return substr(hash_hmac('sha256', 'zahlung-test:' . $lizenz, $this->salz), 0, 32); }

    private function seite(array $abo, string $zurueck, string $art): string {
        return $this->basis . '/zahlung/test?' . http_build_query(['l' => $abo['lizenz'], 'p' => $this->pruefwert((int)$abo['lizenz']), 'art' => $art, 'zurueck' => $zurueck]);
    }

    public function start(array $lizenz, array $abo, string $zurueck): string { return $this->seite($abo, $zurueck, 'start'); }
    public function aendern(array $abo): void {}
    public function pausieren(array $abo, bool $pause): void {}
    public function portal(array $abo, string $zurueck): string { return $this->seite($abo, $zurueck, 'portal'); }
    public function gutschrift(array $abo, int $cent, string $kennung = ''): void {}
}

/** Gemeinsame Abläufe für die Anfragen der Praxisserver (/v1/abo/…) und die Meldungen des Zahlungsdienstes. */
final class AboDienst {
    public function __construct(private Abos $abos, private ?Zahlung $zahlung) {}

    private function dienst(): Zahlung { return $this->zahlung ?? throw new Fehler('Die Bezahlung ist auf dem Lizenzserver noch nicht eingerichtet.', 503); }

    /** Adresse der Lizenzseite des Praxisservers: nur https, ohne Zugangsdaten, als Rücksprungziel der Bezahlseite. */
    public static function zurueck(string $adresse): string {
        return preg_match('#^https://[A-Za-z0-9.-]{1,200}(:\d{1,5})?/[A-Za-z0-9/._-]{0,100}$#D', $adresse) ? $adresse : '';
    }

    public function start(array $lizenz, array $anfrage): array {
        $dienst = $this->dienst();
        $abo = $this->abos->beginnen((int)$lizenz['id'], (array)($anfrage['stellen'] ?? []), (string)($anfrage['zahlweise'] ?? 'monat'), (string)($anfrage['code'] ?? ''));
        return ['url' => $dienst->start($lizenz, $abo, self::zurueck((string)($anfrage['zurueck'] ?? '')))];
    }

    public function aendern(array $lizenz, array $anfrage): array {
        $dienst = $this->dienst();
        $dienst->aendern($this->abos->aendern((int)$lizenz['id'], (array)($anfrage['stellen'] ?? [])));
        return ['ok' => true];
    }

    public function pause(array $lizenz, array $anfrage): array {
        $dienst = $this->dienst();
        $pause = ($anfrage['pause'] ?? null) === true;
        $dienst->pausieren($this->abos->pausieren((int)$lizenz['id'], $pause), $pause);
        return ['ok' => true];
    }

    public function portal(array $lizenz, array $anfrage): array {
        $abo = $this->abos->von((int)$lizenz['id']);
        if (!in_array($abo['stand'], ['aktiv', 'pausiert'], true)) throw new Fehler('Es läuft kein Abo.');
        return ['url' => $this->dienst()->portal($abo, self::zurueck((string)($anfrage['zurueck'] ?? '')))];
    }

    /** Bezahlte Rechnung verbuchen, Werbe-Gutschriften an den Zahlungsdienst weitergeben. Liefert die Lizenzen mit neuer Gutschrift. */
    public function bezahlt(int $lizenz, int $bis = 0, int $nettoCent = -1, string $beleg = ''): array {
        $gut = $this->abos->bezahlt($lizenz, $bis, $nettoCent, $beleg);
        foreach ($gut as $wer) {
            $abo = $this->abos->von($wer);
            // Kennung je geworbener Lizenz und Empfänger: Wird die Meldung wiederholt, schreibt der Zahlungsdienst nicht doppelt gut.
            if ($abo['stellen'] !== [] && $this->zahlung) $this->zahlung->gutschrift($abo, $this->abos->monatspreis($abo), 'werbung-' . $lizenz . '-' . $wer);
        }
        return $gut;
    }

    /** Tarif einer Lizenz von Hand setzen; bei laufendem Abo auch beim Zahlungsdienst (anteilig ab sofort). */
    public function tarifSetzen(int $lizenz, int $tarif): void {
        $abo = $this->abos->tarifSetzen($lizenz, $tarif);
        if (in_array($abo['stand'], ['aktiv', 'pausiert'], true) && $this->zahlung) $this->zahlung->aendern($abo);
    }
}
