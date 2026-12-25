<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für Erinnerung, Verschieben, Zähler. Form und Regeln: Aktionen::EIGENE. */
final class ErinnerungAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['erinnerung-speichern' => 'einstellen', 'aendern-speichern' => 'einstellen', 'zaehler-speichern' => 'einstellen', 'erinnerung-ja' => 'kalender', 'zaehler-entschuldigt' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = ['zaehler-entschuldigt' => 'Eintrag entschuldigt'];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $aktion = (string)$in['aktion'];
        $id = is_scalar($in['id'] ?? null) ? (int)$in['id'] : 0;
        $tag = '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . ($id ? '&id=' . $id : '');
        switch ($aktion) {
            case 'erinnerung-speichern':
                $neu = Erinnerung::speichern($k, $in);
                Erinnerungsanruf::markeSetzen();
                ErinnerungsanrufDienst::bereitstellen($k);
                return [$neu ? 'Die Erinnerung ist an. Sie gilt auch für Termine, die schon vergeben sind.' : (Erinnerung::an() ? 'Gespeichert.' : 'Die Erinnerung ist aus.'), '/einstellungen#erinnerung'];
            case 'aendern-speichern':
                $art = is_string($in['art'] ?? null) ? $in['art'] : '';
                Verschieben::regeln($art, $in);
                Online::schritt($k);
                return ['Gespeichert. Auf der Homepage gilt es in etwa einer Minute.', self::zeile($art)];
            case 'zaehler-speichern':
                if (empty($in['an'])) Zaehler::ausschalten(); else Zaehler::einschalten();
                Online::schritt($k);                                                                  // die Homepage sagt dazu einen Satz (texte.vermerk)
                return [empty($in['an']) ? 'Der Zähler ist gelöscht und aus.' : 'Gezählt wird ab heute.', '/einstellungen#zaehler'];
            case 'erinnerung-ja':
                $t = Termine::eins($k, $id) ?? throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
                return [Erinnerung::zustimmen($k, $t['patient'], $wer) ?: 'Die Zustimmung zu Erinnerungen steht schon beim Patienten.', $tag];
            default:
                $z = Zaehler::entschuldigt($k, is_scalar($in['eintrag'] ?? null) ? (int)$in['eintrag'] : 0, $wer);
                if (!$z) return ['Der Eintrag ist schon gelöscht.', $tag];
                Rueckgaengig::merkenEigen($login, $aktion, (string)json_encode($z));
                return [self::RUECK[$aktion] . '.', $tag];
        }
    }

    /** Beim Akuttermin steht die Zeile unter „Online buchen“, sonst unter „Terminzeiten“. */
    private static function zeile(string $art): string { return $art === Online::art() ? '/einstellungen?mehr=aendern#aendern' : Aktionen::artSeite($art, ['mehr' => 'absagen']); }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string {
        $art = is_string($in['art'] ?? null) && preg_match('/^[a-z0-9]{1,30}$/D', $in['art']) ? $in['art'] : '';
        return match ($in['aktion'] ?? '') { 'erinnerung-speichern' => '/einstellungen#erinnerung', 'zaehler-speichern' => '/einstellungen#zaehler', 'aendern-speichern' => $art !== '' ? self::zeile($art) : '/einstellungen#online', default => '' };
    }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string {
        $z = json_decode($daten, true);
        if ($aktion !== 'zaehler-entschuldigt' || !is_array($z) || !Zaehler::zurueck($k, $z, $wer)) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        return 'Zurückgenommen. Der Eintrag steht wieder da.';
    }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Zustimmung zur Erinnerung eintragen, Vorbereitung noch einmal nennen. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        $t = Termine::eins($k, $termin);
        if (!$t) return '';
        $v = trim((string)(Terminarten::eine($t['terminart'])['vorbereitung'] ?? ''));
        return implode(' ', array_filter([!empty($in['erinnern_ja']) && Erinnerung::an() ? Erinnerung::zustimmen($k, $t['patient'], $wer) : '', $v !== '' ? 'Bitte sagen: ' . $v . (preg_match('/[.!?]$/', $v) ? '' : '.') : '']));
    }

    /** Nach „Absagen“ am einzelnen Termin: Haken „Als kurzfristig abgesagt zählen“. Was die Praxis absagt, zählt nie. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        if (!empty($in['selbst']) && !Aktionen::vonPraxis($in) && ($t = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$termin]))) Zaehler::eintragen($t, 'abgesagt_kurz', Zeit::jetzt());
        return '';
    }
}
