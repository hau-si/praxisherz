<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/** Leistungskatalog: einzelne (GOÄ-)Leistungen und Kombinationen anlegen, ändern und löschen. Gemeinsam für Kassenseite und Adminpanel. */
final class Catalog {
    private const SPALTEN = ['label', 'category', 'price_cents', 'goae_code', 'factor', 'fee_type', 'on_request', 'vat', 'base_cents', 'default_reason', 'signature'];

    public function __construct(private Database $db, private Config $config) {}

    private function hoechstbetrag(): int {
        return $this->config->get('app', 'max_amount_cents');
    }

    /** Katalog für die Verwaltung im Adminpanel. */
    public function overview(): array {
        $leistungen = [];
        $sql = 'SELECT id,' . implode(',', self::SPALTEN) . ' FROM services WHERE active=1'
            . ' ORDER BY LENGTH(category)=0, category COLLATE NOCASE, label COLLATE NOCASE';
        foreach ($this->db->query($sql)->fetchAll() as $zeile) {
            $schalter = ['vat' => (bool)$zeile['vat'], 'on_request' => (bool)$zeile['on_request'], 'signature' => (bool)$zeile['signature']];
            $leistungen[] = $schalter + $zeile;
        }
        $kombinationen = [];
        foreach ($this->db->query('SELECT * FROM service_groups WHERE active=1 ORDER BY label COLLATE NOCASE')->fetchAll() as $zeile) {
            $kombinationen[] = [
                'id' => $zeile['id'],
                'label' => $zeile['label'],
                'services' => json_decode($zeile['service_ids_json'], true, 32, JSON_THROW_ON_ERROR),
            ];
        }
        $steuer = Tax::settings($this->config);
        return [
            'services' => $leistungen,
            'groups' => $kombinationen,
            'fee_types' => ServiceCatalog::FEES,
            'tax' => array_intersect_key($steuer, array_flip(['small_business', 'rate', 'manual_vat'])),
            'max_amount_cents' => $this->hoechstbetrag(),
        ];
    }

    private static function jaNein(array $eingabe, string $feld, string $fehler): bool {
        $wert = $eingabe[$feld] ?? false;
        if (!is_bool($wert)) throw new Problem($fehler);
        return $wert;
    }

    public function saveService(array $input): void {
        $id = App::string($input, 'id', 32, false);
        $werte = [
            'label' => App::string($input, 'label', 160),
            'price_cents' => Money::cents($input['price'] ?? '', $this->hoechstbetrag()),
            'category' => App::string($input, 'category', 40, false),
            'goae_code' => App::string($input, 'goae_code', 20, false),
            'fee_type' => 'standard',
            'factor' => '',
            'default_reason' => '',
            'base_cents' => 0,
        ];
        $goae = $werte['goae_code'] !== '';
        if ($goae) {
            $werte['fee_type'] = App::string($input, 'fee_type', 16, false) ?: 'standard';
            $werte['factor'] = ServiceCatalog::factor(App::string($input, 'factor', 10), $werte['fee_type']);
            $werte['default_reason'] = App::string($input, 'default_reason', 800, false);
        }
        $werte['on_request'] = (int)self::jaNein($input, 'on_request', 'Die Angabe „auf Verlangen“ ist ungültig.');
        $werte['vat'] = (int)self::jaNein($input, 'vat', 'Ungültige Angabe zur Mehrwertsteuer.');
        $werte['signature'] = (int)self::jaNein($input, 'signature', 'Ungültige Angabe zur Unterschrift.');
        $einfach = $goae ? App::string($input, 'base', 16, false) : '';
        if ($einfach !== '') $werte['base_cents'] = Money::cents($einfach, $this->hoechstbetrag());
        if ($werte['base_cents'] > 0) self::einfachsatzPruefen($werte);

        $felder = array_map(static fn(string $s) => $werte[$s], self::SPALTEN);
        if ($id === '') {
            $sql = 'INSERT INTO services(id,' . implode(',', self::SPALTEN) . ',updated_at) VALUES(' . str_repeat('?,', count(self::SPALTEN) + 1) . '?)';
            $this->db->query($sql, [App::id(), ...$felder, time()]);
            return;
        }
        $sql = 'UPDATE services SET ' . implode('=?,', self::SPALTEN) . '=?,updated_at=? WHERE id=? AND active=1';
        $geaendert = $this->db->query($sql, [...$felder, time(), $id])->rowCount();
        if ($geaendert !== 1) throw new Problem('Diese Leistung gibt es nicht (mehr).', 404);
    }

    /**
     * GOÄ-Rechner: Mit Einfachsatz muss der Preis Einfachsatz × Faktor entsprechen (±1 Cent).
     * Steht die Ziffer mit passendem Einfachsatz im GOÄ-Verzeichnis, gilt die genaue Rechnung
     * nach § 5 GOÄ (Punktzahl × Punktwert × Faktor).
     */
    private static function einfachsatzPruefen(array $w): void {
        $faktor = ServiceCatalog::units($w['factor']);
        $punkte = GoaeVerzeichnis::punkte($w['goae_code'], $w['base_cents']);
        $soll = $punkte > 0 ? GoaeVerzeichnis::gebuehr($punkte, $faktor) : ServiceCatalog::feeUnits($w['base_cents'], $faktor);
        if (abs($soll - $w['price_cents']) <= 1) return;
        throw new Problem('Einfachsatz × Faktor ergibt ' . Money::format($soll) . ', eingetragen sind ' . Money::format($w['price_cents'])
            . '. Bitte den Preis anpassen oder den GOÄ-Rechner verwenden.');
    }

    /** Leistung ausblenden – aber nur, wenn keine Kombination sie noch enthält. */
    public function deleteService(string $id): void {
        $this->db->transaction(function () use ($id): void {
            $kombinationen = $this->db->query('SELECT label, service_ids_json FROM service_groups WHERE active = 1')->fetchAll();
            foreach ($kombinationen as $k) {
                $enthalten = json_decode($k['service_ids_json'], true);
                if (in_array($id, $enthalten, true)) {
                    throw new Problem('Die Leistung steckt noch in der Kombination „' . $k['label'] . '“. Bitte sie dort zuerst entfernen.', 409);
                }
            }
            $this->db->query('UPDATE services SET active = 0, updated_at = ? WHERE id = ?', [time(), $id]);
        });
    }

    public function saveGroup(array $input): void {
        $id = App::string($input, 'id', 32, false);
        $name = App::string($input, 'label', 160);
        $auswahl = ServiceCatalog::ids($input['services'] ?? []);
        if ($auswahl === []) throw new Problem('Eine Kombination braucht mindestens eine Einzelleistung.');
        $this->db->transaction(function () use ($id, $name, $auswahl): void {
            foreach ($auswahl as $leistung) {
                if ($this->db->one('SELECT id FROM services WHERE active = 1 AND id = ?', [$leistung]) === null) {
                    throw new Problem('Eine Leistung dieser Kombination wurde inzwischen gelöscht. Bitte die Kombination neu zusammenstellen.');
                }
            }
            $liste = json_encode($auswahl, JSON_THROW_ON_ERROR);
            if ($id === '') {
                $this->db->query('INSERT INTO service_groups(id, label, service_ids_json, updated_at) VALUES(?, ?, ?, ?)', [App::id(), $name, $liste, time()]);
                return;
            }
            $treffer = $this->db->query('UPDATE service_groups SET label = ?, service_ids_json = ?, updated_at = ? WHERE active = 1 AND id = ?', [$name, $liste, time(), $id])->rowCount();
            if ($treffer !== 1) throw new Problem('Diese Kombination gibt es nicht (mehr).', 404);
        });
    }

    public function deleteGroup(string $id): void {
        $this->db->query('UPDATE service_groups SET active = 0, updated_at = ? WHERE id = ?', [time(), $id]);
    }
}
