<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Belege der Kasse als SVG im Bonformat (420 Einheiten = 52,5 mm, 8 Einheiten je mm):
 * bezahlte und offene Rechnung, Quittung, Stornorechnung und Überweisungszettel. Alles entsteht
 * lokal; an SumUp geht dabei nichts.
 */
final class InvoiceReceipt {
    private const BREITE = 420;
    private const RAND = 12;
    private const RECHTS = 408;
    private const NUTZBAR = 396;
    /** Breite eines Zeichens der Monospace-Schrift im Verhältnis zur Schriftgröße. */
    private const ZEICHEN = 0.61;

    // ---- Satz -----------------------------------------------------------

    private static function neu(): array {
        return ['teile' => [], 'y' => 28];
    }

    private static function gewicht(bool $fett): string {
        return $fett ? 'bold' : 'normal';
    }

    /** Text links, bei Bedarf umbrochen (bevorzugt an einem Leerzeichen in der zweiten Zeilenhälfte). */
    private static function zeile(array &$bon, string $text, bool $fett = false, int $groesse = 22): void {
        $rest = preg_replace('/[\x00-\x1f\x7f]/u', ' ', $text);
        $passt = (int)floor(self::NUTZBAR / ($groesse * self::ZEICHEN));
        while ($rest !== '') {
            $stueck = mb_substr($rest, 0, $passt);
            if (mb_strlen($rest) > $passt) {
                $luecke = mb_strrpos($stueck, ' ');
                if ($luecke !== false && $luecke > intdiv($passt, 2)) $stueck = mb_substr($stueck, 0, $luecke);
            }
            $rest = ltrim(mb_substr($rest, mb_strlen($stueck)));
            $bon['teile'][] = sprintf('<text x="%d" y="%d" font-size="%d" font-weight="%s">%s</text>',
                self::RAND, $bon['y'], $groesse, self::gewicht($fett),
                htmlspecialchars($stueck, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            $bon['y'] += $groesse + 8;
        }
    }

    private static function linie(array &$bon): void {
        $bon['y'] += 4;
        $bon['teile'][] = sprintf('<path d="M%d %d H%d" stroke="black" stroke-width="1"/>', self::RAND, $bon['y'], self::RECHTS);
        $bon['y'] += 34;
    }

    private static function rechtsbuendig(array &$bon, string $text, int $groesse, bool $fett): void {
        $bon['teile'][] = sprintf('<text x="%d" y="%d" text-anchor="end" font-size="%d" font-weight="%s">%s</text>',
            self::RECHTS, $bon['y'], $groesse, self::gewicht($fett), htmlspecialchars($text, ENT_XML1, 'UTF-8'));
    }

    /** Bezeichnung links und Betrag rechts in einer Zeile; passt beides nicht, steht die Bezeichnung darüber. */
    private static function posten(array &$bon, string $bezeichnung, int $cent, bool $fett = false): void {
        $betrag = Money::format($cent);
        $platz = mb_strlen($bezeichnung) * 22 * self::ZEICHEN + mb_strlen($betrag) * 24 * self::ZEICHEN + 16;
        if ($platz > self::NUTZBAR) {
            self::zeile($bon, $bezeichnung, $fett);
        } else {
            $bon['teile'][] = sprintf('<text x="%d" y="%d" font-size="22" font-weight="%s">%s</text>',
                self::RAND, $bon['y'], self::gewicht($fett), htmlspecialchars($bezeichnung, ENT_XML1, 'UTF-8'));
        }
        self::rechtsbuendig($bon, $betrag, 24, $fett);
        $bon['y'] += 36;
    }

    /** Großer Betrag rechts unter einer Überschrift. */
    private static function grosserBetrag(array &$bon, int $cent): void {
        self::rechtsbuendig($bon, Money::format($cent), 30, true);
        $bon['y'] += 44;
    }

    private static function testhinweis(array &$bon): void {
        self::zeile($bon, 'TESTBELEG', true);
        self::zeile($bon, 'KEINE ECHTE ZAHLUNG');
        self::linie($bon);
    }

    private static function praxiskopf(array &$bon, array $praxis): void {
        self::zeile($bon, $praxis['name'], true, 24);
        foreach (['street', 'city', 'contact'] as $feld) self::zeile($bon, $praxis[$feld] ?? '');
    }

    private static function abstand(array &$bon, int $einheiten): void {
        $bon['y'] += $einheiten;
    }

    private static function fertig(array $bon): string {
        $hoehe = $bon['y'] + 4;
        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="52.5mm"'
            . ' height="' . ($hoehe / 8) . 'mm" viewBox="0 0 ' . self::BREITE . ' ' . $hoehe . '">'
            . '<rect width="' . self::BREITE . '" height="' . $hoehe . '" fill="white"/>'
            . '<g fill="black" font-family="DejaVu Sans Mono, monospace">' . implode('', $bon['teile']) . '</g></svg>';
    }

    private static function datum(string $iso): string {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $t) ? $t[3] . '.' . $t[2] . '.' . $t[1] : $iso;
    }

    // ---- Belege ---------------------------------------------------------

    /**
     * Legt den Bon mittig und vergrößert (90 mm breit) auf eine A4-Seite für den Praxisdrucker;
     * sehr lange Bons werden auf 267 mm Höhe begrenzt und dafür schmaler.
     */
    public static function a4(string $svg): string {
        if (!preg_match('/<svg\b[^>]*\bviewBox="0 0 (\d+) (\d+)"/', $svg, $vb)) {
            throw new Problem('Der Beleg lässt sich nicht für A4 aufbereiten.', 500);
        }
        $bonBreite = (int)$vb[1];
        $bonHoehe = (int)$vb[2];
        $breite = 90.0;
        $hoehe = $breite * $bonHoehe / $bonBreite;
        if ($hoehe > 267) {
            $hoehe = 267.0;
            $breite = $hoehe * $bonBreite / $bonHoehe;
        }
        $links = (210 - $breite) / 2;
        // Die Maße des Bons (width/height) entfallen; die Lage auf der Seite bestimmen x/y/width/height.
        $innen = preg_replace('/<svg\b([^>]*?)\s(width|height)="[^"]*"([^>]*?)\s(width|height)="[^"]*"/', '<svg$1$3', $svg, 1);
        $lage = sprintf('<svg x="%.2f" y="15" width="%.2f" height="%.2f"', $links, $breite, $hoehe);
        $innen = preg_replace('/<svg\b/', $lage, $innen, 1);
        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="210mm" height="297mm" viewBox="0 0 210 297">'
            . '<rect width="210" height="297" fill="white"/>' . $innen . '</svg>';
    }

    /** Rechnung mit Zahlungsbestätigung; mit $sumupReceipt folgt statt der Bestätigung der Originalbeleg als Bild. */
    public static function source(array $invoice, array $payment, ?string $sumupReceipt = null): string {
        if ($payment['status'] !== 'successful') throw new Problem('Als bezahlt lässt sich der Beleg erst nach bestätigter Zahlung ausgeben.', 409);
        $bon = self::neu();
        $art = $payment['method'] ?? 'card';
        $karte = $art === 'card';
        self::rechnungsteil($bon, $invoice, $payment['mock'], $karte && $invoice['number'] === ($payment['transaction_id'] ?? ''));
        if ($sumupReceipt === null) {
            self::zeile($bon, 'ZAHLUNGSBESTÄTIGUNG', true);
            [$wie, $stand] = match ($art) {
                'card' => ['Bezahlt per Karte', 'Status: ERFOLGREICH'],
                'transfer' => ['Überwiesen', 'Betrag per Überweisung erhalten'],
                default => ['Bar bezahlt', 'Betrag bar erhalten'],
            };
            self::posten($bon, $wie, $invoice['total_cents'], true);
            self::zeile($bon, $stand);
            self::zeile($bon, $payment['paid_date']);
            if ($karte) {
                foreach (['Zahlungsreferenz:' => $payment['reference'], 'SumUp-Transaktion:' => $payment['transaction_id']] as $titel => $wert) {
                    self::abstand($bon, 8);
                    self::zeile($bon, $titel, false, 20);
                    self::zeile($bon, $wert, false, 20);
                }
            }
            self::linie($bon);
        }
        self::zeile($bon, 'Vielen Dank.');
        if ($sumupReceipt !== null) self::originalbeleg($bon, $sumupReceipt);
        return self::fertig($bon);
    }

    /** Rechnung bis zur Summe: Praxis, Nummer, Datum, Patient, Leistungen, Steuer. */
    private static function rechnungsteil(array &$bon, array $invoice, bool $test, bool $sumupNummer = false): void {
        $steuer = $invoice['tax'] ?? null; // ältere Rechnungen kennen keine Steuerangaben
        if ($test) self::testhinweis($bon);
        self::praxiskopf($bon, $invoice['practice']);
        if ($steuer && ($steuer['tax_id'] ?? '') !== '') self::zeile($bon, 'St.-Nr./USt-IdNr.: ' . $steuer['tax_id'], false, 20);
        self::linie($bon);

        self::zeile($bon, $invoice['title'], true);
        self::zeile($bon, $sumupNummer ? 'Rechnungsnummer (SumUp):' : 'Rechnungsnummer:');
        self::zeile($bon, $invoice['number'], false, 20);
        self::zeile($bon, 'Rechnungsdatum:');
        self::zeile($bon, self::datum($invoice['issued_date']));
        self::abstand($bon, 10);

        $patient = $invoice['patient'];
        self::zeile($bon, 'Patient:', true);
        self::zeile($bon, $patient['name']);
        if ($patient['birthdate'] !== '') self::zeile($bon, 'Geb.: ' . self::datum($patient['birthdate']));
        foreach ($patient['address'] as $anschrift) self::zeile($bon, $anschrift);
        self::abstand($bon, 10);
        self::zeile($bon, 'Leistungsdatum:');
        self::zeile($bon, self::datum($invoice['service_date']));
        self::linie($bon);

        foreach ($invoice['items'] as $posten) self::leistung($bon, $posten);
        self::linie($bon);
        self::posten($bon, 'GESAMT', $invoice['total_cents'], true);
        if ($steuer) self::steuerteil($bon, $invoice['items'], $steuer);
        self::linie($bon);
    }

    private static function leistung(array &$bon, array $p): void {
        if (($p['goae_code'] ?? '') !== '') self::zeile($bon, 'GOÄ ' . $p['goae_code'], true);
        self::zeile($bon, $p['label']);
        $faktor = $p['factor'] ?? '';
        self::posten($bon, $faktor !== '' ? 'Faktor ' . str_replace('.', ',', $faktor) : 'Betrag', $p['price_cents']);
        if (($p['hoechstwert'] ?? '') !== '') self::zeile($bon, 'Einzeln ' . Money::format((int)($p['einzeln_cents'] ?? 0)) . ', im Höchstwert GOÄ ' . $p['hoechstwert'] . ' enthalten', false, 20);
        if (!empty($p['on_request'])) self::zeile($bon, 'Auf Verlangen', false, 20);
        $satz = (int)($p['vat_rate'] ?? 0);
        if ($satz > 0) self::zeile($bon, 'inkl. ' . Tax::percent($satz) . ' MwSt.', false, 20);
        if (!empty($p['reason'])) {
            self::zeile($bon, 'Begründung:', false, 20);
            self::zeile($bon, $p['reason'], false, 20);
        }
        self::abstand($bon, 14);
    }

    /** Netto/MwSt. je Satz (nur wenn irgendein Satz über 0 liegt) und der passende Steuerhinweis. */
    private static function steuerteil(array &$bon, array $posten, array $steuer): void {
        $summen = Tax::totals($posten);
        if (array_filter(array_keys($summen))) {
            foreach ($summen as $satz => $summe) {
                if ($satz === 0) {
                    self::posten($bon, 'Ohne MwSt.', $summe['gross']);
                    continue;
                }
                self::posten($bon, 'Netto ' . Tax::percent($satz), $summe['net']);
                self::posten($bon, 'MwSt. ' . Tax::percent($satz), $summe['vat']);
            }
        }
        if (!empty($steuer['small_business'])) {
            $hinweis = $steuer['small_business_note'] ?? '';
        } else {
            $hinweis = isset($summen[0]) ? ($steuer['exempt_note'] ?? '') : '';
        }
        if ($hinweis !== '') {
            self::abstand($bon, 6);
            self::zeile($bon, $hinweis, false, 20);
        }
    }

    /** SumUp-Beleg nur als fertig gerastertes PNG einfügen – fremdes SVG kommt nicht in unser Dokument. */
    private static function originalbeleg(array &$bon, string $beleg): void {
        $bild = ReceiptPdf::raster($beleg, self::BREITE);
        $mass = getimagesizefromstring($bild);
        if (!$mass || $mass[0] !== self::BREITE || $mass[1] < 1 || $mass[1] > 20000) {
            throw new Problem('Der Originalbeleg hat unbrauchbare Maße.', 502);
        }
        $bon['teile'][] = sprintf('<image x="0" y="%d" width="%d" height="%d" xlink:href="data:image/png;base64,%s"/>',
            $bon['y'], self::BREITE, $mass[1], base64_encode($bild));
        $bon['y'] += $mass[1];
    }

    /** Kopf für Quittung, Storno und Überweisung: Testhinweis und Praxis nur, wenn vorhanden. */
    private static function kopf(array &$bon, array $d): void {
        if (!empty($d['mock'])) self::testhinweis($bon);
        if (($d['practice']['name'] ?? '') === '') return;
        self::praxiskopf($bon, $d['practice']);
        self::linie($bon);
    }

    /** Beschriftung und Wert mit kleinem Abstand davor. */
    private static function feld(array &$bon, string $titel, string $wert, bool $fett = false, int $groesse = 22): void {
        self::abstand($bon, 6);
        self::zeile($bon, $titel);
        self::zeile($bon, $wert, $fett, $groesse);
    }

    /** Quittung für eine bar (oder per Überweisung) bezahlte T2med-Rechnung. */
    public static function quittung(array $d): string {
        $bon = self::neu();
        self::kopf($bon, $d);
        self::zeile($bon, 'QUITTUNG', true, 28);
        self::abstand($bon, 6);
        self::zeile($bon, 'Rechnungsnummer:');
        self::zeile($bon, $d['number'], true, 22);
        if (($d['invoice_date'] ?? '') !== '') self::feld($bon, 'Rechnungsdatum:', $d['invoice_date']);
        self::feld($bon, 'Name:', $d['patient'], true);
        self::feld($bon, 'Datum:', $d['paid_date']);
        self::linie($bon);
        self::zeile($bon, 'Rechnungsbetrag:');
        self::grosserBetrag($bon, $d['amount_cents']);
        $ueberwiesen = ($d['method'] ?? 'cash') === 'transfer';
        self::zeile($bon, $ueberwiesen ? 'Betrag per Überweisung erhalten.' : 'Betrag bar erhalten.', true);
        self::linie($bon);
        self::zeile($bon, 'Vielen Dank.');
        return self::fertig($bon);
    }

    /** Stornorechnung mit eigener Nummer, Bezug auf die ursprüngliche Rechnung und negativem Betrag. */
    public static function storno(array $d): string {
        $bon = self::neu();
        self::kopf($bon, $d);
        self::zeile($bon, 'STORNORECHNUNG', true, 26);
        self::abstand($bon, 6);
        self::zeile($bon, 'Stornonummer:');
        self::zeile($bon, $d['number'], true, 22);
        self::feld($bon, 'Datum:', $d['date']);
        self::feld($bon, 'Storno zu Rechnung:', $d['original_number'], true, 22);
        if (($d['original_date'] ?? '') !== '') self::zeile($bon, 'vom ' . $d['original_date']);
        if (($d['patient'] ?? '') !== '') self::feld($bon, 'Patient:', $d['patient'], true);
        if (($d['note'] ?? '') !== '') {
            self::abstand($bon, 6);
            self::zeile($bon, 'Grund:', false, 20);
            self::zeile($bon, $d['note'], false, 20);
        }
        self::linie($bon);
        self::zeile($bon, 'Stornobetrag:');
        self::grosserBetrag($bon, -(int)$d['amount_cents']);
        self::zeile($bon, 'Die ursprüngliche Rechnung wird hiermit storniert.', false, 20);
        self::linie($bon);
        return self::fertig($bon);
    }

    /** Zettel für eine offene Überweisung: Kontodaten und EPC-QR-Code (GiroCode). */
    public static function transferNote(array $d): string {
        $bon = self::neu();
        $konto = $d['bank'];
        self::kopf($bon, $d);
        self::zeile($bon, 'ÜBERWEISUNG', true, 28);
        self::abstand($bon, 6);
        self::zeile($bon, 'Betrag:');
        self::grosserBetrag($bon, $d['amount_cents']);
        self::feld($bon, 'Empfänger:', $konto['holder'], true);
        self::feld($bon, 'IBAN:', $konto['iban'], true, 20);
        if (($konto['bic'] ?? '') !== '') self::feld($bon, 'BIC:', $konto['bic']);
        if (($konto['bank'] ?? '') !== '') self::feld($bon, 'Bank:', $konto['bank']);
        self::feld($bon, 'Verwendungszweck:', $konto['purpose'], true);
        self::linie($bon);
        self::qrCode($bon, $d['epc']);
        return self::fertig($bon);
    }

    /**
     * Ausgestellte, noch nicht bezahlte Rechnung: dieselben Angaben wie die bezahlte, darunter Kontodaten und QR-Code statt der Zahlungsbestätigung.
     * Mit $storno (Stornonummer) nur der Vermerk, dass sie nicht mehr zu bezahlen ist.
     */
    public static function offen(array $invoice, ?array $konto, string $epc, string $storno = ''): string {
        $bon = self::neu();
        self::rechnungsteil($bon, $invoice, !empty($invoice['mock']));
        if ($konto === null) {
            self::zeile($bon, 'STORNIERT', true, 28);
            self::zeile($bon, 'mit Stornorechnung:');
            self::zeile($bon, $storno, true, 22);
            self::zeile($bon, 'Bitte nicht mehr bezahlen.');
            self::linie($bon);
            return self::fertig($bon);
        }
        self::zeile($bon, 'NOCH ZU BEZAHLEN', true);
        self::zeile($bon, 'Bitte per Überweisung:');
        self::grosserBetrag($bon, $invoice['total_cents']);
        self::feld($bon, 'Empfänger:', $konto['holder'], true);
        self::feld($bon, 'IBAN:', $konto['iban'], true, 20);
        if (($konto['bic'] ?? '') !== '') self::feld($bon, 'BIC:', $konto['bic']);
        if (($konto['bank'] ?? '') !== '') self::feld($bon, 'Bank:', $konto['bank']);
        self::feld($bon, 'Verwendungszweck:', $konto['purpose'], true);
        self::linie($bon);
        self::qrCode($bon, $epc);
        return self::fertig($bon);
    }

    private static function qrCode(array &$bon, string $epc): void {
        [$pfad, $module] = Qr::path($epc);
        $kante = 300;
        $seite = $module + 8; // vier Module Ruhezone je Seite
        $bon['teile'][] = '<g transform="translate(60 ' . $bon['y'] . ') scale(' . ($kante / $seite) . ')">'
            . '<rect width="' . $seite . '" height="' . $seite . '" fill="white"/>'
            . '<path transform="translate(4 4)" d="' . $pfad . '" fill="black" shape-rendering="crispEdges"/></g>';
        self::abstand($bon, $kante + 20);
        self::zeile($bon, 'QR-Code mit der Banking-App scannen: Betrag und Verwendungszweck sind eingetragen.', false, 20);
        self::abstand($bon, 6);
    }
}
