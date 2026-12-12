<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Höchstwerte im Abschnitt M der GOÄ (Allgemeine Bestimmung 6): Laborziffern mit H1 bis H4 (z. B. „3562.H1“) dürfen zusammen
 * höchstens den Betrag der Höchstwert-Ziffer der Gruppe kosten (3541.H, 3630.H, 3631.H, 3633.H). Liegt die Summe darüber,
 * bleiben die Einzelleistungen in der Rechnung (Pflicht nach der GOÄ), werden aber mit 0 € berechnet, und die Höchstwert-Ziffer
 * kommt mit dem Höchstbetrag dazu. Der Höchstbetrag gilt mit dem niedrigsten Faktor der Gruppe (so wird nie zu viel berechnet).
 * Gleiche Rechnung im Browser: hoechstwerte() in assets/goae-calc.js (Test hält beide gleich).
 */
final class Hoechstwert {
    /** Gruppe → [Ziffer, Punktzahl, Text] laut Gebührenverzeichnis. */
    public const ZIFFERN = [
        'H1' => ['3541.H', 480, 'Höchstwert für die mit H1 gekennzeichneten Untersuchungen des Abschnitts M II'],
        'H2' => ['3630.H', 870, 'Höchstwert für die mit H2 gekennzeichneten Untersuchungen aus Abschnitt M III 8'],
        'H3' => ['3631.H', 1400, 'Höchstwert für die mit H3 gekennzeichneten Untersuchungen aus Abschnitt M III 10'],
        'H4' => ['3633.H', 550, 'Höchstwert für die mit H4 gekennzeichneten Untersuchungen aus Abschnitt M III 14'],
    ];

    /** Höchstwert-Gruppe einer GOÄ-Ziffer („H1“ … „H4“) oder ''. Kennt „3562.H1“ und „3562“ (über das Verzeichnis). */
    public static function gruppe(string $ziffer): string {
        $ziffer = strtolower(str_replace(' ', '', trim($ziffer)));
        if ($ziffer === '') return '';
        if (preg_match('/^\d{4}\.h([1-4])$/D', $ziffer, $m)) return 'H' . $m[1];
        $h = (string)(GoaeVerzeichnis::eintrag($ziffer)['hoechstwert'] ?? '');
        return preg_match('/^H[1-4]$/D', $h) ? $h : '';
    }

    /**
     * Wendet die Höchstwerte auf die Positionen einer Zahlung an. Gibt die Positionen zurück (gekappte mit price_cents 0,
     * einzeln_cents und hoechstwert = Ziffer, danach je Gruppe die Höchstwert-Ziffer).
     * @param list<array> $items
     * @return list<array>
     */
    public static function anwenden(array $items): array {
        $gruppen = [];
        foreach ($items as $i => $item) {
            if (($item['id'] ?? null) === null) continue; // freier Betrag
            $g = self::gruppe((string)($item['goae_code'] ?? ''));
            if ($g !== '') $gruppen[$g . '|' . (int)($item['vat_rate'] ?? 0)][] = $i;
        }
        ksort($gruppen);
        $neu = [];
        foreach ($gruppen as $schluessel => $nummern) {
            [$g, $satz] = explode('|', $schluessel);
            [$ziffer, $punkte, $text] = self::ZIFFERN[$g];
            $summe = 0; $faktor = null;
            foreach ($nummern as $i) {
                $summe += (int)$items[$i]['price_cents'];
                $f = (string)($items[$i]['factor'] ?? '') !== '' ? ServiceCatalog::units((string)$items[$i]['factor']) : ServiceCatalog::FEES['lab']['threshold'] * 100;
                $faktor = $faktor === null ? $f : min($faktor, $f);
            }
            $hoechst = GoaeVerzeichnis::gebuehr($punkte, (int)$faktor);
            if ($summe <= $hoechst) continue;
            foreach ($nummern as $i) $items[$i] = ['price_cents' => 0, 'einzeln_cents' => (int)$items[$i]['price_cents'], 'hoechstwert' => $ziffer] + $items[$i];
            $neu[] = ['id' => null, 'label' => $text, 'price_cents' => $hoechst, 'goae_code' => $ziffer, 'factor' => ServiceCatalog::text((int)$faktor),
                'fee_type' => 'lab', 'on_request' => 0, 'vat_rate' => (int)$satz, 'reason' => '', 'hoechstwert_fuer' => count($nummern)];
        }
        return [...$items, ...$neu];
    }

    /** Summe der Positionen nach Anwendung der Höchstwerte. */
    public static function summe(array $items): int {
        return array_sum(array_map(static fn($i) => (int)$i['price_cents'], $items));
    }
}
