<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Zusatzwerte zur Blutabnahme: Pakete aus Laborwerten, die der Patient auf eigenen Wunsch dazunimmt (Seite „Zusatzwerte zur Blutabnahme“).
 * Auf die Rechnung der Praxis dürfen nur Werte des Basislabors (Abschnitt M II der GOÄ, 3550 bis 3621, Höchstwert 3541.H). Für alles andere stellt
 * das Labor die Rechnung: Der Preis ist dann nur ein Richtwert und steht nie in einer Summe der Praxis.
 * Beträge entstehen nur hier (GoaeVerzeichnis, Hoechstwert). Keine Patientendaten: Alter, Geschlecht und Versicherung kommen als Frage herein und werden
 * nicht gespeichert. Welches Paket zu welchem Anlass gehört, steht in Laboranlaesse; die Kennung (id) bleibt dafür unveränderlich.
 */
final class Laborpakete {
    public const FAKTOR = '1.15';
    public const VERSICHERUNGEN = ['hzv' => 'Hausarztvertrag (HZV)', 'kasse' => 'Übrige gesetzliche Kasse', 'privat' => 'Privat', 'andere' => 'Patienten anderer Hausärzte'];
    /** Leistungen rund um die Blutabnahme: Feld → [Ziffer, Name]; der höchste Faktor ist der Schwellenwert (darüber bräuchte es eine Begründung je Patient). */
    public const GEBUEHREN = ['beratung' => ['1', 'Beratung'], 'blutabnahme' => ['250', 'Blutabnahme']];
    /** '' = nicht berechnen, sonst Faktor. */
    private const GEBUEHREN_VORGABE = [
        'hzv' => ['beratung' => '', 'blutabnahme' => ''], 'kasse' => ['beratung' => '', 'blutabnahme' => ''],
        'privat' => ['beratung' => '2.3', 'blutabnahme' => '1.8'], 'andere' => ['beratung' => '2.3', 'blutabnahme' => '1.8'],
    ];
    /** Texte für den Patienten: Schlüssel → [Beschriftung im Editor, Vorschlag, höchste Länge, Pflicht]. */
    public const TEXTE = [
        'frage' => ['Überschrift', 'Möchten Sie zusätzliche Werte?', 80, true],
        'einleitung' => ['Einleitung', 'Diese Werte sind freiwillig, und Sie bezahlen sie selbst.', 400, false],
        'beschwerden' => ['Hinweis bei Beschwerden', 'Neue Beschwerden? Bitte vereinbaren Sie zuerst einen Arzttermin. Der Arzt entscheidet, ob und welche Werte medizinisch notwendig sind.', 400, true],
        'titel_praxis' => ['Zwischenüberschrift Praxis', 'Rechnung von der Praxis', 80, true],
        'titel_labor' => ['Zwischenüberschrift Labor', 'Rechnung vom Labor, Richtwerte', 80, true],
        'laborhinweis' => ['Satz zu Werten mit Rechnung vom Labor', 'Richtwert ohne Gewähr. Die Rechnung stellt das Labor, es gilt dessen Preisliste.', 400, true],
        'gespraech' => ['Satz bei „nur nach Gespräch“', 'Nur nach einem Gespräch mit dem Arzt.', 160, true],
        'nein' => ['Knopf zum Ablehnen', 'Nein, danke', 40, true],
    ];
    /**
     * Mitgelieferte Pakete: Kennung → [Name, Erklärung, Ziffern, an, Rechnung, weitere Felder]. Die Reihenfolge ist die der Liste.
     * Omega-3-Index: steht nicht im Gebührenverzeichnis, deshalb ohne Ziffer und ohne Preis; einschaltbar erst mit eingetragenem Preis.
     */
    public const VORGABEN = [
        'leber-niere' => ['Leber und Niere', 'Fünf Werte, die etwas über Leber und Niere aussagen.', ['3595', '3592', '3585', '3583', '3557'], 1, 'praxis', []],
        'blutbild' => ['Blutbild', 'Zählt rote und weiße Blutkörperchen und Blutplättchen.', ['3550', '3551'], 1, 'praxis', []],
        'langzeitzucker' => ['Langzeitzucker', 'Zeigt den durchschnittlichen Blutzucker der letzten zwei bis drei Monate.', ['3561'], 1, 'praxis', []],
        'gu-plus' => ['GU plus', 'Leber und Niere, Blutbild und Langzeitzucker zusammen.', ['3595', '3592', '3585', '3583', '3557', '3550', '3551', '3561'], 1, 'praxis', []],
        'check-unter-35' => ['Check unter 35', 'Blutfette, Zucker, Leber, Niere und Blutbild für Jüngere.', ['3562', '3563', '3564', '3565', '3560', '3595', '3592', '3585', '3550'], 1, 'praxis', ['alter_bis' => 34]],
        'sport' => ['Sport', 'Muskeln, Mineralstoffe und Blutbild bei viel Training.', ['3590', '3594', '3585', '3557', '3621', '3555', '3550'], 1, 'praxis', ['hinweis' => '24 Stunden vorher bitte nicht trainieren.']],
        'mineralstoffe' => ['Mineralstoffe', 'Fünf Mineralstoffe im Blutserum.', ['3555', '3621', '3557', '3558', '3580'], 1, 'praxis', []],
        'eisen' => ['Eisen', 'Zeigt, wie viel Eisen gerade im Blut unterwegs ist.', ['3550', '3620', '3575'], 1, 'praxis', []],
        'knochen' => ['Knochen', 'Drei Werte aus dem Knochenstoffwechsel.', ['3555', '3580', '3587'], 0, 'praxis', []],
        'eiweiss' => ['Eiweiß', 'Menge und Verteilung der Eiweiße im Blut.', ['3573', '3570', '3574'], 0, 'praxis', []],
        'leber-ausfuehrlich' => ['Leber ausführlich', 'Fünf Werte zu Leber und Gallenwegen.', ['3595', '3592', '3594', '3587', '3581'], 0, 'praxis', []],
        'niere-salze' => ['Niere und Salze', 'Fünf Werte zu Niere und Salzhaushalt.', ['3585', '3583', '3584', '3557', '3558'], 0, 'praxis', []],
        'bauchspeicheldruese' => ['Bauchspeicheldrüse', 'Ein Wert der Bauchspeicheldrüse und der Blutzucker.', ['3598', '3560'], 0, 'praxis', []],
        'allergieneigung' => ['Allergieneigung', 'Ein Übersichtswert. Er sagt nicht, wogegen man allergisch ist.', ['3572'], 0, 'praxis', []],
        'vitamin-d' => ['Vitamin D', 'Zeigt, wie gut Sie mit Vitamin D versorgt sind.', ['4138'], 1, 'labor', []],
        'schilddruese' => ['Schilddrüse (TSH)', 'Steuerwert der Schilddrüse.', ['4030'], 1, 'labor', []],
        'psa' => ['PSA', 'Ein Eiweiß aus der Prostata. Vorteile und Nachteile bespricht der Arzt vorher mit Ihnen.', ['3908'], 1, 'labor', ['alter_von' => 45, 'geschlecht' => 'm', 'gespraech' => 1]],
        'lipoprotein-a' => ['Lipoprotein (a)', 'Ein Blutfett, dessen Höhe überwiegend erblich ist.', ['3730'], 0, 'labor', []],
        'eisenspeicher' => ['Eisenspeicher (Ferritin)', 'Zeigt, wie viel Eisen im Körper gespeichert ist.', ['3742'], 0, 'labor', []],
        'pflanzliche-ernaehrung' => ['Pflanzliche Ernährung', 'Vitamin B12 und Eisenspeicher.', ['4140', '3742'], 0, 'labor', []],
        'vitamin-b12' => ['Vitamin B12', 'Zeigt, wie viel Vitamin B12 im Blut ist.', ['4140'], 1, 'labor', []],
        'folsaeure' => ['Folsäure', 'Zeigt, wie viel Folsäure im Blut ist.', ['4140'], 1, 'labor', []],
        'roeteln' => ['Röteln', 'Zeigt, ob Antikörper gegen Röteln im Blut sind.', ['4387'], 1, 'labor', []],
        'windpocken' => ['Windpocken', 'Zeigt, ob Antikörper gegen Windpocken im Blut sind.', ['4388'], 1, 'labor', []],
        'hepatitis-b' => ['Hepatitis B', 'Zeigt, ob Antikörper gegen Hepatitis B im Blut sind.', ['4381'], 1, 'labor', []],
        'masern' => ['Masern', 'Zeigt, ob Antikörper gegen Masern im Blut sind.', ['4385'], 1, 'labor', ['hinweis' => 'Nach zwei dokumentierten Masern-Impfungen ist dieser Test laut Robert Koch-Institut nicht nötig.']],
        'omega-3-index' => ['Omega-3-Index', 'Anteil der Omega-3-Fettsäuren in den roten Blutkörperchen.', [], 0, 'labor', []],
    ];
    /** Kurze Namen und Wörter, unter denen man sucht: Ziffer → [Name, weitere Suchwörter]. Ohne Eintrag gilt der Anfang des Texts im Verzeichnis. */
    private const NAMEN = [
        '3550' => ['Blutbild', 'hämoglobin leukozyten erythrozyten thrombozyten'], '3551' => ['Differenzierung', 'differentialblutbild großes blutbild'], '3552' => ['Retikulozyten', ''],
        '3560' => ['Glukose', 'blutzucker zucker nüchternzucker'], '3561' => ['HbA1c', 'langzeitzucker blutzucker'], '3562' => ['Cholesterin', 'blutfette'],
        '3563' => ['HDL', 'blutfette'], '3564' => ['LDL', 'blutfette'], '3565' => ['Triglyceride', 'blutfette neutralfette'], '3570' => ['Albumin', 'eiweiß'],
        '3571' => ['Immunglobulin A, G oder M', ''], '3572' => ['Gesamt-IgE', 'allergie'], '3573' => ['Gesamteiweiß', 'protein'], '3574' => ['Elektrophorese', 'eiweiß'],
        '3575' => ['Transferrin', 'eisen'], '3580' => ['Phosphat', ''], '3581' => ['Bilirubin', 'leber'], '3582' => ['Bilirubin direkt', 'leber'], '3583' => ['Harnsäure', 'gicht'],
        '3584' => ['Harnstoff', 'niere'], '3585' => ['Kreatinin', 'niere'], '3587' => ['AP', 'knochen leber'], '3588' => ['Amylase', 'bauchspeicheldrüse'],
        '3589' => ['Cholinesterase', 'leber'], '3590' => ['CK', 'muskel'], '3591' => ['CK-MB', 'herz'], '3592' => ['Gamma-GT', 'ggt leber'], '3593' => ['GLDH', 'leber'],
        '3594' => ['GOT', 'ast leber'], '3595' => ['GPT', 'alt leber'], '3597' => ['LDH', ''], '3598' => ['Lipase', 'bauchspeicheldrüse'], '3605' => ['PTT', 'gerinnung'],
        '3607' => ['Quick', 'inr gerinnung'], '3620' => ['Eisen', ''], '3730' => ['Lipoprotein (a)', 'lp(a) lpa blutfette'], '3742' => ['Ferritin', 'eisenspeicher'],
        '3908' => ['PSA', 'prostata'], '4030' => ['TSH', 'schilddrüse'], '4138' => ['Vitamin D', '25-oh'], '4140' => ['Vitamin B12 oder Folsäure', 'folat'],
        '4381' => ['Hepatitis-B-Antikörper', 'anti-hbs impfschutz titer'], '4385' => ['Masern-Antikörper', 'impfschutz titer'], '4387' => ['Röteln-Antikörper', 'impfschutz titer'], '4388' => ['Windpocken-Antikörper', 'varizellen impfschutz titer'],
    ];
    /** Abkürzungen für den Patienten („Enthält: GPT, GGT, …“); ohne Eintrag gilt der Name von oben. */
    private const KURZ = ['3550' => 'kleines Blutbild (Hb, Hkt, Ery, Leuko, Thrombo)', '3551' => 'Differenzialblutbild', '3574' => 'Eiweiß-Elektrophorese', '3587' => 'AP (alkalische Phosphatase)', '3592' => 'GGT', '3730' => 'Lp(a)', '4138' => '25-OH-Vitamin D'];
    /** Eine Ziffer steht für mehrere Werte: welcher es ist, sagt das mitgelieferte Paket, solange es seinen Namen behält. */
    private const GENAU = ['vitamin-b12' => ['4140' => 'Vitamin B12'], 'folsaeure' => ['4140' => 'Folsäure'], 'pflanzliche-ernaehrung' => ['4140' => 'Vitamin B12']];
    private const HOECHSTENS = 60;
    private const HOECHSTPREIS = 100000;

    public function __construct(private Database $db) {}

    /** Mitgelieferte Pakete in die neue Tabelle legen (Database::migrate). */
    public static function anlegen(Database $db): void {
        $reihe = 0;
        foreach (array_keys(self::VORGABEN) as $k) self::einfuegen($db, $k, self::vorgabe($k), ++$reihe);
    }

    /** Alle Felder eines mitgelieferten Pakets. */
    private static function vorgabe(string $kennung): array {
        [$name, $satz, $werte, $an, $rechnung, $mehr] = self::VORGABEN[$kennung];
        return $mehr + ['vorlage' => $kennung, 'name' => $name, 'satz' => $satz, 'werte' => $werte, 'faktor' => self::FAKTOR, 'begruendung' => '', 'rechnung' => $rechnung, 'preis_cents' => null,
            'alter_von' => 18, 'alter_bis' => null, 'geschlecht' => '', 'gespraech' => 0, 'hinweis' => '', 'aktiv' => $an];
    }

    private const SPALTEN = ['vorlage', 'name', 'satz', 'werte', 'faktor', 'begruendung', 'rechnung', 'preis_cents', 'alter_von', 'alter_bis', 'geschlecht', 'gespraech', 'hinweis', 'aktiv'];

    private static function zeile(array $p): array {
        return array_map(static fn(string $s) => $s === 'werte' ? json_encode($p['werte'], JSON_THROW_ON_ERROR) : $p[$s], self::SPALTEN);
    }
    private static function einfuegen(Database $db, string $id, array $p, int $reihe): void {
        $db->query('INSERT INTO laborpakete(id,reihe,updated_at,' . implode(',', self::SPALTEN) . ') VALUES(?,?,?' . str_repeat(',?', count(self::SPALTEN)) . ')', [$id, $reihe, time(), ...self::zeile($p)]);
    }
    private function aendern(string $id, array $p): void {
        $this->db->query('UPDATE laborpakete SET ' . implode('=?,', self::SPALTEN) . '=?,updated_at=? WHERE id=?', [...self::zeile($p), time(), $id]);
    }

    /** @return list<array> Pakete, zuerst Rechnung der Praxis, dann vom Labor */
    private function pakete(): array {
        return array_map(self::ausZeile(...), $this->db->query("SELECT * FROM laborpakete ORDER BY rechnung='labor', reihe, name, id")->fetchAll());
    }
    private static function ausZeile(array $z): array {
        $z['werte'] = json_decode((string)$z['werte'], true, 4, JSON_THROW_ON_ERROR);
        foreach (['preis_cents', 'alter_von', 'alter_bis'] as $f) $z[$f] = $z[$f] === null ? null : (int)$z[$f];
        foreach (['gespraech', 'aktiv', 'reihe'] as $f) $z[$f] = (int)$z[$f];
        return $z;
    }
    /** @return list<string> Kennungen in der Reihenfolge der Liste */
    public function reihe(): array { return array_column($this->pakete(), 'id'); }
    /** Eingeschaltete Pakete mit Preis, Werte nur als Text, ohne Ziffern (Laboranlaesse::austausch). */
    public function fuerPatienten(): array {
        $o = [];
        foreach ($this->pakete() as $p) if ($p['aktiv'] && ($preis = self::preis($p)) !== null) $o[] = ['id' => $p['id'], 'name' => $p['name'], 'satz' => $p['satz'], 'enthaelt' => self::enthaelt($p), 'hinweis' => $p['hinweis'], 'rechnung' => $p['rechnung'], 'preis_cents' => $preis,
            'alter_von' => $p['alter_von'], 'alter_bis' => $p['alter_bis'], 'geschlecht' => $p['geschlecht'], 'gespraech' => (bool)$p['gespraech']];
        return $o;
    }
    /** Betrag für Beratung und Blutabnahme je Versicherung. @return array<string,int> */
    public function dazu(): array {
        return array_map(static fn(array $g): int => array_sum(array_map(static fn(string $art): int => $g[$art] === '' ? 0 : Hoechstwert::summe(self::positionen([self::GEBUEHREN[$art][0] => $g[$art]]) ?? []), array_keys($g))), $this->gebuehren());
    }
    /** Wofür dieser Betrag steht, je Versicherung: „Beratung“, „Blutabnahme“, „Beratung und Blutabnahme“ oder ''. @return array<string,string> */
    public function dazuWas(): array {
        return array_map(static fn(array $g): string => implode(' und ', array_map(static fn(string $art): string => self::GEBUEHREN[$art][1], array_keys(array_filter($g, static fn(string $f): bool => $f !== '')))), $this->gebuehren());
    }
    private function eins(string $id): array {
        $z = $this->db->one('SELECT * FROM laborpakete WHERE id=?', [$id]) ?? throw new Problem('Dieses Paket gibt es nicht mehr. Bitte die Seite neu laden.', 404);
        return self::ausZeile($z);
    }

    // ---- Werte und Beträge ----

    /** Laborwert (Abschnitt M ab 3550, ohne die Höchstwert-Ziffern) aus dem Gebührenverzeichnis oder null. */
    private static function wert(string $ziffer): ?array {
        $e = preg_match('/^\d{4}$/D', $ziffer) && (int)$ziffer >= 3550 ? GoaeVerzeichnis::eintrag($ziffer) : null;
        return $e !== null && $e['abschnitt'] === 'M' && !str_starts_with($e['hoechstwert'], '=') ? $e : null;
    }
    /** Basislabor (M II): Nur diese Werte darf die Praxis selbst berechnen. */
    public static function basislabor(string $ziffer): bool { return self::wert($ziffer) !== null && (int)$ziffer <= 3621; }

    public static function wertName(string $ziffer): string {
        if (isset(self::NAMEN[$ziffer])) return self::NAMEN[$ziffer][0];
        $text = (string)(self::wert($ziffer)['text'] ?? $ziffer);
        return mb_strimwidth(trim((string)preg_split('/, | \(| [-–]/u', $text, 2)[0]), 0, 60, '…', 'UTF-8');
    }

    /** Alle Werte des Pakets für den Patienten, meist abgekürzt und immer aus der Auswahl selbst; '' = keine Ziffer oder nur, was der Name schon sagt. */
    public static function enthaelt(array $p): string {
        $genau = ($p['name'] ?? '') === (self::VORGABEN[$p['vorlage'] ?? ''][0] ?? null) ? self::GENAU[$p['vorlage']] ?? [] : [];
        $o = array_map(static fn(string $z): string => $genau[$z] ?? self::KURZ[$z] ?? self::wertName($z), $p['werte']);
        return $o === [$p['name'] ?? ''] ? '' : implode(', ', $o);
    }

    /** Alle Werte für die Suche: [Ziffer, Name, Text und Suchwörter, Basislabor]. */
    public static function werte(): array {
        $daten = json_decode((string)file_get_contents(GoaeVerzeichnis::datei()), true, 8, JSON_THROW_ON_ERROR);
        $o = [];
        foreach ($daten['eintraege'] as $e) {
            $z = (string)preg_replace('/\.H[1-4]$/D', '', (string)$e[0]);
            if (self::wert($z) !== null) $o[] = [$z, self::wertName($z), trim($e[5] . ' ' . (self::NAMEN[$z][1] ?? '')), self::basislabor($z)];
        }
        return $o;
    }

    /** Einzelne Werte des Basislabors mit Preis, für die Suche im Kalender (Laboranlaesse::kalender). @return list<array{ziffer:string,name:string,preis_cents:int}> */
    public static function einzelwerte(): array {
        $o = [];
        foreach (self::werte() as [$z, $name, , $basis]) if ($basis) $o[] = ['ziffer' => $z, 'name' => $name, 'preis_cents' => Hoechstwert::summe(self::positionen([$z => self::FAKTOR]) ?? [])];
        return $o;
    }

    /** Rechnungspositionen für Ziffer → Faktor, mit Höchstwert. $gruende: Ziffer → Begründung (Faktor über dem Schwellenwert). Unbekannte Ziffer: null. */
    private static function positionen(array $faktoren, array $gruende = []): ?array {
        $items = [];
        foreach ($faktoren as $ziffer => $faktor) {
            $ziffer = (string)$ziffer;
            $e = in_array($ziffer, array_column(self::GEBUEHREN, 0), true) ? GoaeVerzeichnis::eintrag($ziffer) : self::wert($ziffer);
            if ($e === null) return null;
            $items[] = ['id' => $ziffer, 'label' => self::GEBUEHREN[['1' => 'beratung', '250' => 'blutabnahme'][$ziffer] ?? ''][1] ?? self::wertName($ziffer),
                'goae_code' => $e['nummer'], 'factor' => $faktor, 'fee_type' => $e['rahmen'], 'vat_rate' => 0, 'reason' => $gruende[$ziffer] ?? '',
                'price_cents' => GoaeVerzeichnis::gebuehr($e['punkte'], ServiceCatalog::units($faktor))];
        }
        return Hoechstwert::anwenden($items);
    }

    /** Preis eines Pakets in Cent; null, solange keiner feststeht. Beim Labor gilt ein eingetragener Preis vor dem gerechneten. */
    public static function preis(array $p): ?int {
        if ($p['rechnung'] === 'labor' && $p['preis_cents'] !== null) return $p['preis_cents'];
        $pos = $p['werte'] === [] ? null : self::positionen(array_fill_keys($p['werte'], $p['faktor']));
        return $pos === null ? null : Hoechstwert::summe($pos);
    }

    /**
     * Pakete für einen Patienten samt Betrag. Ohne Angabe zu Alter oder Geschlecht fehlen Pakete, die danach unterscheiden.
     * @param list<string> $gewaehlt Kennungen der gewählten Pakete; nicht passende oder ausgeschaltete zählen nicht
     * @param string $versicherung Schlüssel aus VERSICHERUNGEN
     * @param list<string> $werte einzelne Werte des Basislabors (Ziffern), die das Team für diesen Termin dazunimmt; anderes zählt nicht
     * @param bool $weitere weitere Werte mit Rechnung vom Labor sind gewählt (ohne Betrag hier): Beratung und Blutabnahme fallen dann auch an
     * @return array{pakete:list<array>,werte:list<array{ziffer:string,name:string,preis_cents:int}>,labor:list<array>,positionen:list<array>,dazu:list<array>,abzug_cents:int,doppelt:bool,hoechstwert:bool,summe_cents:int}
     *   pakete: id, name, satz, enthaelt, hinweis, gespraech, rechnung, preis_cents (Labor: Richtwert), gewaehlt; labor: siehe laborRichtwerte(); positionen: GOÄ-Zeilen der Praxis; dazu: Beratung und Blutabnahme;
     *   summe_cents: nur, was die Praxis berechnet. Ein Wert in zwei Paketen zählt einmal (mit dem niedrigeren Faktor).
     */
    public function auswahl(array $gewaehlt, ?int $alter, string $geschlecht, string $versicherung, array $werte = [], bool $weitere = false): array {
        if (!isset(self::VERSICHERUNGEN[$versicherung])) throw new Problem('Diese Versicherung gibt es nicht.');
        $pakete = []; $faktoren = []; $gruende = []; $labor = []; $einzeln = 0; $doppelt = false; $an = $weitere; $dazuwerte = [];
        foreach ($this->pakete() as $p) {
            $preis = self::preis($p);
            if (!$p['aktiv'] || $preis === null || !self::passt($p, $alter, $geschlecht)) continue;
            $ja = in_array($p['id'], $gewaehlt, true);
            $pakete[] = array_intersect_key($p, array_flip(['id', 'name', 'satz', 'hinweis', 'rechnung'])) + ['enthaelt' => self::enthaelt($p), 'gespraech' => (bool)$p['gespraech'], 'preis_cents' => $preis, 'gewaehlt' => $ja];
            if (!$ja) continue;
            $an = true;
            if ($p['rechnung'] !== 'praxis') { $labor[] = $p; continue; }
            $einzeln += $preis;
            foreach ($p['werte'] as $z) {
                if (isset($faktoren[$z])) $doppelt = true;
                if (!isset($faktoren[$z]) || ServiceCatalog::units($p['faktor']) < ServiceCatalog::units($faktoren[$z])) { $faktoren[$z] = $p['faktor']; $gruende[$z] = $p['begruendung']; }
            }
        }
        foreach (array_unique($werte) as $z) {
            if (!is_string($z) || !self::basislabor($z)) continue;
            $an = true;
            $einzeln += $preis = Hoechstwert::summe(self::positionen([$z => self::FAKTOR]) ?? []);
            $dazuwerte[] = ['ziffer' => $z, 'name' => self::wertName($z), 'preis_cents' => $preis];
            if (isset($faktoren[$z])) $doppelt = true;
            if (!isset($faktoren[$z]) || ServiceCatalog::units(self::FAKTOR) < ServiceCatalog::units($faktoren[$z])) { $faktoren[$z] = self::FAKTOR; $gruende[$z] = ''; }
        }
        ksort($faktoren, SORT_STRING);
        $positionen = self::positionen($faktoren, $gruende) ?? [];
        $betrag = Hoechstwert::summe($positionen);
        $dazu = [];
        if ($an) foreach ($this->gebuehren()[$versicherung] as $art => $faktor) if ($faktor !== '') $dazu[self::GEBUEHREN[$art][0]] = $faktor;
        $dazu = self::positionen($dazu) ?? [];
        return ['pakete' => $pakete, 'werte' => $dazuwerte, 'labor' => self::laborRichtwerte($labor, array_keys($faktoren)), 'positionen' => [...$dazu, ...$positionen], 'dazu' => $dazu, 'abzug_cents' => $einzeln - $betrag, 'doppelt' => $doppelt,
            'hoechstwert' => array_filter($positionen, static fn(array $i): bool => isset($i['hoechstwert_fuer'])) !== [], 'summe_cents' => $betrag + Hoechstwert::summe($dazu)];
    }

    /**
     * Richtwerte der gewählten Pakete mit Rechnung vom Labor. Ein Wert, den die Praxis schon berechnet oder der in einem anderen dieser Pakete steckt, zählt nicht
     * noch einmal. Ein eingetragener Preis bleibt, wie er ist: Woraus er besteht, weiß nur das Labor.
     * @param list<array> $pakete
     * @param list<int|string> $schon Ziffern auf der Rechnung der Praxis
     * @return list<array{id:string,name:string,preis_cents:int,fest:bool,doppelt:bool}> preis_cents 0: alles schon enthalten
     */
    private static function laborRichtwerte(array $pakete, array $schon): array {
        $o = []; $faktoren = [];
        $schon = array_fill_keys($schon, true);
        foreach ($pakete as $p) if ($p['preis_cents'] === null) foreach ($p['werte'] as $z) {
            if (!isset($faktoren[$z]) || ServiceCatalog::units($p['faktor']) < ServiceCatalog::units($faktoren[$z])) $faktoren[$z] = $p['faktor'];
        }
        // Eingetragene Preise zuerst: Ihre Werte sind damit bezahlt
        foreach ([true, false] as $fest) foreach ($pakete as $i => $p) {
            if (($p['preis_cents'] !== null) !== $fest) continue;
            $rest = array_values(array_filter($p['werte'], static fn(string $z): bool => !isset($schon[$z])));
            $preis = $fest ? $p['preis_cents'] : Hoechstwert::summe(self::positionen(array_intersect_key($faktoren, array_flip($rest))) ?? []);
            $o[$i] = ['id' => $p['id'], 'name' => $p['name'], 'preis_cents' => $preis, 'fest' => $fest, 'doppelt' => $rest !== $p['werte']];
            $schon += array_fill_keys($p['werte'], true);
        }
        ksort($o);
        return array_values($o);
    }

    private static function passt(array $p, ?int $alter, string $geschlecht): bool {
        if ($p['geschlecht'] !== '' && $p['geschlecht'] !== $geschlecht) return false;
        if ($p['alter_von'] === null && $p['alter_bis'] === null) return true;
        return $alter !== null && $alter >= ($p['alter_von'] ?? 0) && $alter <= ($p['alter_bis'] ?? 999);
    }

    // ---- Texte und Gebühren ----

    private function gemerkt(string $name): array {
        $d = json_decode((string)($this->db->one('SELECT value FROM settings WHERE key=?', ['labor.' . $name])['value'] ?? ''), true);
        return is_array($d) ? $d : [];
    }
    private function merken(string $name, array $wert): void {
        $this->db->query('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at',
            ['labor.' . $name, json_encode($wert, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), time()]);
    }
    /** @return array<string,string> */
    public function texte(): array { return array_intersect_key($this->gemerkt('texte'), self::TEXTE) + array_map(static fn(array $t): string => $t[1], self::TEXTE); }
    /** @return array<string,array{beratung:string,blutabnahme:string}> */
    public function gebuehren(): array {
        $d = $this->gemerkt('gebuehren');
        $o = [];
        foreach (self::GEBUEHREN_VORGABE as $v => $vorgabe) $o[$v] = array_replace($vorgabe, array_intersect_key(is_array($d[$v] ?? null) ? $d[$v] : [], $vorgabe));
        return $o;
    }

    // ---- Seite ----

    /** Alles, was die Seite braucht. */
    public function uebersicht(): array {
        $pakete = array_map(self::sicht(...), $this->pakete());
        $da = array_column($pakete, 'vorlage');
        $fehlt = [];
        foreach (self::VORGABEN as $k => $v) if (!in_array($k, $da, true)) $fehlt[] = ['id' => $k, 'name' => $v[0]];
        $gebuehren = [];
        foreach ($this->gebuehren() as $v => $g) foreach ($g as $art => $faktor) {
            $gebuehren[$v][$art] = ['faktor' => strtr($faktor, '.', ','), 'cent' => $faktor === '' ? null : Hoechstwert::summe(self::positionen([self::GEBUEHREN[$art][0] => $faktor]) ?? [])];
        }
        return ['pakete' => $pakete, 'fehlt' => $fehlt, 'texte' => $this->texte(), 'gebuehren' => $gebuehren,
            'stand' => ['texte' => self::stand($this->texte()), 'gebuehren' => self::stand($this->gebuehren())]] + (new Laboranlaesse($this->db))->uebersicht();
    }
    private static function sicht(array $p): array {
        return ['werte' => array_map(static fn(string $z): array => ['ziffer' => $z, 'name' => self::wertName($z), 'basis' => self::basislabor($z)], $p['werte']),
            'enthaelt' => self::enthaelt($p), 'faktor' => strtr($p['faktor'], '.', ','), 'preis' => self::preis($p), 'stand' => self::paketStand($p), 'eigener_preis' => $p['preis_cents'] === null ? '' : strtr(Money::format($p['preis_cents']), ['.' => '', ' €' => ''])]
            + array_diff_key($p, ['preis_cents' => 1, 'updated_at' => 1]);
    }

    /** Prüfwert über den Inhalt: Damit merkt das Speichern, wenn inzwischen ein anderer Arbeitsplatz geändert hat. */
    private static function stand(array $inhalt): string { return substr(hash('sha256', json_encode($inhalt, JSON_THROW_ON_ERROR)), 0, 16); }
    /** Ohne Reihenfolge und Schalter: Beide ändert das Formular nicht. */
    private static function paketStand(array $p): string { return self::stand(self::zeile(['aktiv' => 0] + $p)); }
    private static function unveraendert(array $in, string $ist): void {
        if (($in['stand'] ?? null) !== $ist) throw new Problem('Inzwischen hat jemand an einem anderen Platz etwas geändert. Ihre Änderung ist nicht gespeichert. Bitte die Seite neu laden.', 409);
    }

    /** Lesende Aufrufe der Seite (ändern nichts). */
    public function lesen(array $in): array {
        return match (App::string($in, 'was', 20)) {
            'uebersicht' => $this->uebersicht(),
            'werte' => ['werte' => self::werte()],
            'rechnen' => $this->rechnen($in),
            'auswahl' => $this->vorschau($in),
            default => throw new Problem('Unbekannte Aktion.', 404),
        };
    }

    /** Auswahl für die Vorschau; „weitere“ = gehört nicht zum gewählten Anlass (steht hinter „Weitere Pakete ansehen“). Ein Anlass ohne Pakete macht kein Angebot. */
    private function vorschau(array $in): array {
        $a = ($in['anlass'] ?? '') === '' ? null : (new Laboranlaesse($this->db))->eins(App::string($in, 'anlass', 40));
        $o = $this->auswahl($a && !$a['pakete'] ? [] : self::kennungen($in['ids'] ?? []), self::alter($in['alter'] ?? '', 'Das Alter'), self::geschlecht($in['geschlecht'] ?? ''), App::string($in, 'versicherung', 10));
        foreach ($o['pakete'] as &$p) $p['weitere'] = $a !== null && !in_array($p['id'], $a['pakete'], true);
        unset($p);
        $angebot = $a === null || array_filter($o['pakete'], static fn(array $p): bool => !$p['weitere']) !== [];
        // Dasselbe, was der Fragebogen vor den Paketen sagt (Laborwahl::fragen)
        $v = (string)$in['versicherung'];
        return ['vorab' => ['was' => $this->dazuWas()[$v], 'cent' => $this->dazu()[$v]], 'pakete' => $angebot ? $o['pakete'] : [], 'angebot' => $angebot, 'frei' => $a === null || $a['frei']] + $o;
    }

    /** Preis zu den Eingaben im Formular; $meldung nennt, was so nicht geht. */
    private function rechnen(array $in): array {
        try { $p = self::pruefen(['name' => 'Preis', 'satz' => 'Preis', 'aktiv' => false, 'begruendung' => 'Preis'] + $in); } catch (Problem $e) { return ['preis' => null, 'gerechnet' => null, 'enthaelt' => '', 'meldung' => $e->getMessage()]; }
        return ['preis' => self::preis($p), 'gerechnet' => self::preis(['preis_cents' => null] + $p), 'enthaelt' => self::enthaelt(['name' => $in['name'] ?? '', 'vorlage' => is_string($in['vorlage'] ?? null) ? $in['vorlage'] : ''] + $p), 'meldung' => ''];
    }

    /** Ändernde Aufrufe der Seite; Antwort mit „message“ und der neuen Übersicht. */
    public function handeln(array $in): array {
        $id = App::string($in, 'id', 40, false);
        $was = App::string($in, 'was', 20);
        $gewaehlt = $id;
        $text = $this->db->transaction(function () use ($was, $id, $in, &$gewaehlt): string {
            if (($t = (new Laboranlaesse($this->db))->handeln($was, $in)) !== null) return $t;
            switch ($was) {
                case 'speichern':
                    $p = self::pruefen($in);
                    if ($id === '') { $gewaehlt = $this->neu($p + ['vorlage' => '']); return 'Paket angelegt.'; }
                    $alt = $this->eins($id);
                    self::unveraendert($in, self::paketStand($alt));
                    $p = ['aktiv' => $alt['aktiv'], 'vorlage' => $alt['vorlage']] + $p;   // an und aus nur über den Schalter
                    self::einschaltbar($p);
                    $this->aendern($id, $p);
                    if ($alt['rechnung'] !== $p['rechnung']) $this->db->query('UPDATE laborpakete SET reihe=? WHERE id=?', [$this->ende(), $id]);
                    return 'Paket gespeichert.';
                case 'schalten':
                    $p = $this->eins($id);
                    $p['aktiv'] = (int)(($in['an'] ?? null) === true);
                    self::einschaltbar($p);
                    $this->db->query('UPDATE laborpakete SET aktiv=?, updated_at=? WHERE id=?', [$p['aktiv'], time(), $id]);
                    return '„' . $p['name'] . '“ ist ' . ($p['aktiv'] ? 'eingeschaltet.' : 'ausgeschaltet.');
                case 'ordnen': $this->ordnen(self::kennungen($in['ids'] ?? [])); return 'Reihenfolge gespeichert.';
                case 'kopieren':
                    $p = $this->eins($id);
                    $gewaehlt = $this->neu(['name' => mb_strcut($p['name'], 0, 60, 'UTF-8') . ' (Kopie)', 'vorlage' => '', 'aktiv' => 0] + $p, $id);
                    return 'Kopie angelegt. Sie ist noch ausgeschaltet.';
                case 'loeschen':
                    self::unveraendert($in, self::paketStand($this->eins($id)));
                    $this->db->query('DELETE FROM laborpakete WHERE id=?', [$id]); $gewaehlt = '';
                    return 'Paket gelöscht.';
                case 'zuruecksetzen':
                    $p = $this->eins($id);
                    self::unveraendert($in, self::paketStand($p));
                    if (!isset(self::VORGABEN[$p['vorlage']])) throw new Problem('Zu diesem Paket gibt es keinen Vorschlag.');
                    $neu = ['aktiv' => $p['aktiv']] + self::vorgabe($p['vorlage']);
                    if (self::preis($neu) === null) $neu['aktiv'] = 0;
                    $this->aendern($id, $neu);
                    if ($p['rechnung'] !== $neu['rechnung']) $this->db->query('UPDATE laborpakete SET reihe=? WHERE id=?', [$this->ende(), $id]);
                    return 'Auf den Vorschlag zurückgesetzt.';
                case 'holen':
                    if (!isset(self::VORGABEN[$id]) || $this->db->one('SELECT id FROM laborpakete WHERE vorlage=?', [$id]) !== null) throw new Problem('Dieses Paket ist schon in der Liste.', 409);
                    self::einfuegen($this->db, $id, self::vorgabe($id), $this->ende());
                    return 'Paket wieder in der Liste.';
                case 'texte': self::unveraendert($in, self::stand($this->texte())); $this->merken('texte', self::textePruefen($in['texte'] ?? null)); return 'Texte gespeichert.';
                case 'texte_vorschlag': self::unveraendert($in, self::stand($this->texte())); $this->db->query("DELETE FROM settings WHERE key='labor.texte'"); return 'Alle Texte stehen wieder auf dem Vorschlag.';
                case 'gebuehren': self::unveraendert($in, self::stand($this->gebuehren())); $this->merken('gebuehren', self::gebuehrenPruefen($in['gebuehren'] ?? null)); return 'Beratung und Blutabnahme gespeichert.';
                default: throw new Problem('Unbekannte Aktion.', 404);
            }
        });
        Laboranlaesse::listeSchreiben($this->db);
        return $this->uebersicht() + ['message' => $text, 'gewaehlt' => $gewaehlt];
    }

    private function ende(): int { return (int)$this->db->one('SELECT COALESCE(MAX(reihe),0)+1 AS n FROM laborpakete')['n']; }

    /** Neues Paket ans Ende oder gleich hinter $nach. */
    private function neu(array $p, string $nach = ''): string {
        if ((int)$this->db->one('SELECT COUNT(*) AS n FROM laborpakete')['n'] >= self::HOECHSTENS) throw new Problem('Mehr als ' . self::HOECHSTENS . ' Pakete gehen nicht. Bitte zuerst eines löschen.', 409);
        $id = App::id();
        self::einfuegen($this->db, $id, $p, $this->ende());
        if ($nach !== '') {
            $ids = array_values(array_diff(array_column($this->pakete(), 'id'), [$id]));
            array_splice($ids, (int)array_search($nach, $ids, true) + 1, 0, [$id]);
            $this->ordnen($ids);
        }
        return $id;
    }
    /** Nicht genannte (inzwischen angelegte) Pakete kommen dahinter. */
    private function ordnen(array $ids): void {
        $da = array_column($this->pakete(), 'id');
        $ids = array_values(array_intersect($ids, $da));
        foreach ([...$ids, ...array_diff($da, $ids)] as $i => $id) $this->db->query('UPDATE laborpakete SET reihe=? WHERE id=?', [$i + 1, $id]);
    }

    // ---- Eingaben prüfen ----

    public static function kennungen(mixed $ids): array {
        if (!is_array($ids) || count($ids) > 2 * self::HOECHSTENS) throw new Problem('Die Auswahl der Pakete ist ungültig.');
        foreach ($ids as $id) if (!is_string($id) || !preg_match('/^[a-z0-9-]{1,40}$/D', $id)) throw new Problem('Die Auswahl der Pakete ist ungültig.');
        return array_values(array_unique($ids));
    }
    private static function alter(mixed $wert, string $feld): ?int {
        $wert = is_int($wert) ? (string)$wert : (is_string($wert) ? trim($wert) : 'x');
        if ($wert === '') return null;
        if (!preg_match('/^\d{1,3}$/D', $wert) || (int)$wert > 120) throw new Problem($feld . ' liegt zwischen 0 und 120 Jahren.');
        return (int)$wert;
    }
    private static function geschlecht(mixed $wert): string {
        return in_array($wert, ['', 'm', 'w', 'd'], true) ? $wert : throw new Problem('Das Geschlecht ist ungültig.');
    }
    /** Einzeiliger Text; die Länge zählt in Zeichen. */
    public static function text(array $in, string $feld, string $name, int $max, bool $pflicht): string {
        $w = $in[$feld] ?? '';
        if (!is_string($w) || !mb_check_encoding($w, 'UTF-8')) throw new Problem('„' . $name . '“ ist ungültig.');
        $w = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f]/', ' ', $w)));
        if ($pflicht && $w === '') throw new Problem('„' . $name . '“ fehlt.');
        if (mb_strlen($w) > $max) throw new Problem('„' . $name . '“ ist zu lang (höchstens ' . $max . ' Zeichen).');
        return $w;
    }

    private static function einschaltbar(array $p): void {
        if ($p['aktiv'] && self::preis($p) === null) throw new Problem($p['rechnung'] === 'labor' ? 'Bitte zuerst einen Preis eintragen. Ohne Preis lässt sich „' . $p['name'] . '“ nicht einschalten.' : 'Bitte zuerst Werte auswählen.');
    }

    private static function pruefen(array $in): array {
        $werte = $in['werte'] ?? null;
        if (!is_array($werte) || !array_is_list($werte) || count($werte) > 40 || array_filter($werte, 'is_string') !== $werte) throw new Problem('Die Auswahl der Werte ist ungültig.');
        $werte = array_values(array_unique($werte));
        foreach ($werte as $z) if (self::wert($z) === null) throw new Problem('Die Ziffer ' . (preg_match('/^[0-9A-Za-z.]{1,8}$/D', $z) ? $z : '') . ' ist kein Laborwert der GOÄ.');
        if (in_array('3551', $werte, true) && !in_array('3550', $werte, true)) throw new Problem('Die Differenzierung (3551) gibt es nur zusammen mit dem Blutbild (3550).');
        $rechnung = $in['rechnung'] ?? '';
        if (!in_array($rechnung, ['praxis', 'labor'], true)) throw new Problem('Bitte wählen, wer die Rechnung stellt.');
        if ($rechnung === 'praxis') {
            if ($werte === []) throw new Problem('Bitte mindestens einen Wert auswählen.');
            foreach ($werte as $z) if (!self::basislabor($z)) throw new Problem(self::wertName($z) . ' (' . $z . ') gehört nicht zum Basislabor. Die Rechnung dafür stellt das Labor.');
        }
        $faktor = $in['faktor'] ?? '';
        $faktor = ServiceCatalog::factor(is_string($faktor) ? trim($faktor) : '', 'lab');
        $begruendung = self::text($in, 'begruendung', 'Begründung', 200, false);
        if (ServiceCatalog::units($faktor) <= ServiceCatalog::FEES['lab']['threshold'] * 100) $begruendung = '';
        elseif ($begruendung === '') throw new Problem('Über dem Faktor 1,15 verlangt die GOÄ eine Begründung.');
        $eigen = $in['eigener_preis'] ?? '';
        $von = self::alter($in['alter_von'] ?? '', 'Das Alter'); $bis = self::alter($in['alter_bis'] ?? '', 'Das Alter');
        if ($von !== null && $bis !== null && $bis < $von) throw new Problem('„bis“ muss mindestens so hoch sein wie „von“.');
        $geschlecht = self::geschlecht($in['geschlecht'] ?? '');
        $p = ['name' => self::text($in, 'name', 'Name', 80, true), 'satz' => self::text($in, 'satz', 'Kurze Erklärung', 160, true), 'werte' => $werte, 'faktor' => $faktor, 'begruendung' => $begruendung,
            'rechnung' => $rechnung, 'preis_cents' => $rechnung === 'praxis' || $eigen === '' ? null : Money::cents($eigen, self::HOECHSTPREIS), 'alter_von' => $von, 'alter_bis' => $bis,
            'geschlecht' => $geschlecht === 'd' ? '' : $geschlecht, 'gespraech' => (int)(($in['gespraech'] ?? false) === true), 'hinweis' => self::text($in, 'hinweis', 'Hinweis', 200, false), 'aktiv' => (int)(($in['aktiv'] ?? false) === true)];
        self::einschaltbar($p);
        return $p;
    }

    /** Gespeichert wird nur, was vom Vorschlag abweicht. */
    private static function textePruefen(mixed $in): array {
        if (!is_array($in)) throw new Problem('Die Texte sind ungültig.');
        $o = [];
        foreach (self::TEXTE as $k => [$name, $vorschlag, $max, $pflicht]) {
            $t = self::text($in, $k, $name, $max, $pflicht);
            if ($t !== $vorschlag) $o[$k] = $t;
        }
        return $o;
    }
    private static function gebuehrenPruefen(mixed $in): array {
        $o = [];
        foreach (self::GEBUEHREN_VORGABE as $v => $arten) foreach (array_keys($arten) as $art) {
            [$ziffer, $name] = self::GEBUEHREN[$art];
            $f = is_array($in) && is_array($in[$v] ?? null) ? ($in[$v][$art] ?? null) : null;
            if (!is_string($f)) throw new Problem('Die Angaben zu Beratung und Blutabnahme sind ungültig.');
            if (trim($f) !== '') {
                $rahmen = (string)(GoaeVerzeichnis::eintrag($ziffer)['rahmen'] ?? '');
                $f = ServiceCatalog::factor(trim($f), $rahmen);
                $hoechst = ServiceCatalog::FEES[$rahmen]['threshold'];
                if (ServiceCatalog::units($f) > $hoechst * 100) throw new Problem($name . ': höchstens Faktor ' . strtr(ServiceCatalog::text($hoechst * 100), '.', ',') . '. Darüber verlangt die GOÄ eine Begründung für jeden Patienten.');
            }
            $o[$v][$art] = trim($f);
        }
        return $o;
    }
}
