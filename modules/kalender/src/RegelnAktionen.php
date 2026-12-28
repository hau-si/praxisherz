<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für Fragebogen am Termin, KI-Suche und Regeln je Patient. Form und Regeln: Aktionen::EIGENE. */
final class RegelnAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['bogen-schicken' => 'kalender', 'bogen-gesehen' => 'kalender', 'anlass-ki' => 'einstellen',
        'art-patienten' => 'einstellen', 'schwellen-speichern' => 'einstellen', 'gesprochen' => 'kalender', 'online-sperren' => 'sperren', 'sperre-aufheben' => 'sperren', 'patient-zuordnen' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = ['bogen-schicken' => 'Fragebogen wird gleich verschickt'];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $id = ctype_digit($f('id')) ? (int)$f('id') : (is_int($in['id'] ?? null) ? $in['id'] : 0);
        $heim = '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . '&id=' . $id;
        switch ($f('aktion')) {
            case 'bogen-schicken':
                Terminbogen::schicken($k, $id, $k->rueckWarten(), $wer);
                if ($k->rueckSekunden() > 0) Rueckgaengig::merkenEigen($login, 'bogen-schicken', (string)$id);
                return ['Fragebogen wird gleich verschickt.', $heim];
            case 'patient-zuordnen': Erstvorstellung::zuordnen($k, $id, $f('nummer'), $wer); return ['Patient zugeordnet.', $heim];
            case 'bogen-gesehen': Terminbogen::gesehen($f('auftrag')); return ['', $heim];
            case 'anlass-ki': return [AnlassKi::speichern($k, $f('anbieter'), !empty($in['ja']), $wer), '/einstellungen#anlaesse'];
            case 'art-patienten': Regeln::speichern($f('art'), $in); return ['Gespeichert.', Aktionen::artSeite($f('art'), ['mehr' => 'patienten'])];
            case 'schwellen-speichern': Regeln::schwellenSpeichern($in); return ['Gespeichert.', '/einstellungen#zaehler'];
            case 'gesprochen': Regeln::gesprochen($k, $id, $in, $wer, false); return ['Vermerkt. Der Hinweis kommt erst wieder, wenn etwas dazukommt.', '/'];
            case 'online-sperren': Regeln::gesprochen($k, $id, $in, $wer, true); return ['Online-Sperre eingetragen. Aufheben geht unter Einstellungen → Verpasste Termine.', '/'];
            case 'sperre-aufheben': Regeln::aufheben($id, $wer); return ['Online-Sperre aufgehoben.', $f('seite') === 'einstellungen' ? '/einstellungen#zaehler' : '/'];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string { $art = is_string($in['art'] ?? null) && preg_match('/^[a-z0-9]{1,30}$/D', $in['art']) ? $in['art'] : '';
        return match ($in['aktion'] ?? '') { 'anlass-ki' => '/einstellungen#anlaesse', 'art-patienten' => Aktionen::artSeite($art, ['mehr' => 'patienten']), 'schwellen-speichern' => '/einstellungen#zaehler', default => '' }; }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string {
        if (!Terminbogen::zuruecknehmen((int)$daten)) throw new \InvalidArgumentException('Zu spät: Die SMS mit dem Fragebogen ist schon unterwegs.');
        return 'Zurückgenommen. Es ging kein Fragebogen hinaus.';
    }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        $t = Termine::eins($k, $termin);
        $o = $t ? Regeln::hinweise($k, $t['patient'], (string)$t['terminart'], (string)$t['tag'], $termin) : [];
        // Stand der Haken schon im Formular, geht der Bogen nicht zweimal in 30 Tagen an denselben Patienten; wer ihn selbst setzt, will ihn schicken
        if (!empty($in['bogen'])) try { Terminbogen::schicken($k, $termin, $k->rueckWarten(), $wer, '', (int)!empty($in['bogen_vor'])); $o[] = 'Der Fragebogen wird gleich verschickt.'; }
        catch (\InvalidArgumentException $e) { $o[] = 'Kein Fragebogen: ' . $e->getMessage(); }
        elseif (Terminbogen::offen($termin) !== '') { Terminbogen::nachholen($k); $o[] = ($grund = Terminbogen::offen($termin)) === '' ? 'Der Fragebogen wird gleich verschickt.' : 'Noch kein Fragebogen: ' . $grund; }
        return implode(' ', $o);
    }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
