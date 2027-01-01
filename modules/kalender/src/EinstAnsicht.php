<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Einstellungen: Rahmen und Reihenfolge der elf Bereiche, rechts grau der Zustand. Jeder Bereich kommt als [Inhalt, Zustand] aus seiner Klasse, null = gibt es nicht.
 * Kein Teil des Moduls legt weitere Bereiche an.
 */
final class EinstAnsicht extends Ansicht {
    /** $wahl = Kennung der gezeigten Terminart, „neu“ = neue anlegen; $mehr = offene Zeile unter „Mehr zu dieser Terminart“; $zeile = Zeile unter „Wann?“, die gerade bearbeitet wird; $neu = „wahl“ oder die Art der neuen Zeile; $wochen = offenes Feld unter „Besondere Wochen“ */
    public static function seite(\PraxisherzModul $k, string $wahl, string $mehr = '', int $zeile = 0, string $neu = '', string $wochen = ''): string {
        $arten = Terminarten::liste(false);
        $erinnern = ErinnerungAnsicht::fold($k) . ErinnerungsanrufAnsicht::fold($k);
        return '<div data-einst>'
            . self::bereich('<details class="fold" id="zeiten" data-symbol="kalender" open><summary><h2>Terminzeiten</h2>', ZeitenAnsicht::bereich($k, $arten, $wahl, $mehr, $zeile, $neu, $wochen))
            . self::bereich('<details class="fold" id="online" data-symbol="bildschirm"><summary><h2>Online buchen</h2>', self::mitAnmeldung(EinstOnline::bereich($k, $mehr)))
            . self::bereich('<details class="fold" id="telefonmenue" data-symbol="telefon"><summary><h2>Am Telefon buchen</h2>', EinstMenue::bereich($k))
            . self::bereich($erinnern === '' ? '<details class="fold" id="erinnerung" data-symbol="sms"><summary><h2>SMS an Patienten</h2>' : '<details class="fold" id="erinnerung" data-symbol="sms"><summary><h2>Erinnerung und SMS</h2>', self::nachrichten($k, $erinnern))
            . self::bereich('<details class="fold" id="anlaesse" data-symbol="liste"><summary><h2>Anlässe</h2>', EinstWoerter::anlaesse($arten, $k))
            . self::bereich('<details class="fold" id="woerter" data-symbol="warnung"><summary><h2>Notfall- und Krisenwörter</h2>', EinstWoerter::woerter())
            . self::bereich('<details class="fold" id="gesperrt" data-symbol="schloss"><summary><h2>Gesperrte Zeiten</h2>', SperrAnsicht::bereich())
            . self::bereich('<details class="fold" id="personen" data-symbol="team"' . (PersonenAnsicht::$offen === '' ? '' : ' open') . '><summary><h2>Personen, Arbeitsplätze und Geräte</h2>', PersonenAnsicht::bereich($k))
            . self::bereich('<details class="fold" id="zaehler" data-symbol="flagge"><summary><h2>Verpasste Termine</h2>', ErinnerungAnsicht::verpasst($k))
            . self::bereich('<details class="fold" id="anzeige" data-symbol="ansehen"><summary><h2>Anzeige</h2>', self::anzeige())
            . self::bereich('<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2>', self::aufbewahrung()) . '</div>';
    }

    private static function mitAnmeldung(?array $b): ?array { return $b === null ? null : [$b[0] . WartendeAnsicht::einstellung(), $b[1]]; }

    /** @param array{0:string, 1:string}|null $b Inhalt, Zustand */
    private static function bereich(string $anfang, ?array $b): string { return $b === null ? '' : $anfang . '<span class="muted">' . self::h($b[1]) . '</span></summary>' . $b[0] . '</details>'; }

    /** Erinnerung und SMS: Terminerinnerung ($erinnern; '' = gibt es noch nicht, dann heißt der Bereich „SMS an Patienten“), Link zum Absagen, „Wir liegen zurück“. @return array{0:string, 1:string} */
    private static function nachrichten(\PraxisherzModul $k, string $erinnern): array {
        $text = Nachricht::verzugText($k, 30);
        return [$erinnern . WartelisteAnsicht::einstellung($k) . LaborAnsicht::einstellung() . self::absagelink($k)
            . self::schalter('verzug', Verzug::an(), 'Knopf „Wir liegen zurück“', 'Steht an der Tagesliste von heute. Der Verzug ist für alle zu sehen. Wer noch kommt, bekommt auf Knopfdruck eine SMS, nie von selbst; wer keine bekommen kann, steht zum Anrufen da.', self::wortlaut($text, mb_strlen($text)) . '<p><a href="/verwaltung/texte?id=verzug_sms#text">Text ändern</a></p>')
            . '<p class="muted">Ob Name und Terminart in der SMS stehen dürfen: <a href="/verwaltung/texte#nennen">Was Nachrichten nennen dürfen</a> (Praxis → Texte und Signatur).</p>',
            ErinnerungAnsicht::wert() ?: (Absagelink::an() ? 'mit Link zum Absagen' : 'ohne Link zum Absagen')];
    }

    /** Je Angabe und Ansicht ein Schalter. @return array{0:string, 1:string} */
    private static function anzeige(): array {
        $aus = 0;
        $o = '<div data-meldung-hier><h3>Was der Kalender mit anzeigt</h3><table class="kal-anzeige"><thead><tr><th scope="col"><span class="kal-nurlesen">Angabe</span></th>';
        foreach (Mitanzeige::WO as $name) $o .= '<th scope="col">' . $name . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach (Mitanzeige::ARTEN as $art => $titel) {
            $o .= '<tr><th scope="row">' . $titel . '</th>';
            foreach (Mitanzeige::WO as $wo => $name) {
                $an = Mitanzeige::an($art, $wo); $aus += $an ? 0 : 1;
                $o .= '<td>' . self::form('schalter', ['was' => "anzeige-$art-$wo", 'an' => $an ? 0 : 1], '<button class="schalter' . ($an ? ' an' : '') . '" title="' . ($an ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . "$titel, $name" . ($an ? ' ausschalten' : ' einschalten') . '"></button>', 'kal-schaltform') . '</td>';
            }
            $o .= '</tr>';
        }
        return [$o . '</tbody></table><p class="muted">Von Abwesenden steht nur „abwesend“ da, nie der Grund. ' . (Mitanzeige::lesen() === null ? 'Praktikanten, Abwesenheiten und weniger Personal kommen aus dem Modul Personal. Von dort liegt zurzeit nichts vor.' : 'Praktikanten, Abwesenheiten und weniger Personal kommen aus dem Modul Personal.')
            . ' Praxisvertretungen kommen aus Praxis → Öffnungszeiten.</p></div>', $aus ? ($aus === count(Mitanzeige::ARTEN) * count(Mitanzeige::WO) ? 'nichts' : 'teilweise') : 'alles'];
    }

    /** @return array{0:string, 1:string} */
    private static function aufbewahrung(): array {
        return ['<p>Vergangene Termine ' . (($f = kal_modul()->fristen())->wert('termine', Pflege::bisher()) === null ? 'bleiben, sie werden nicht von selbst gelöscht.' : 'werden nach ' . $f->text('termine', Pflege::bisher(), true) . ' mit Patient, Anlass und Verlauf von selbst gelöscht.') . ' In der Akte in T2med steht davon nichts.</p>'
            . '<p>Alle Löschfristen des Kalenders stellt ein Admin ein: <a href="/verwaltung/uebersichten">Einrichtung → Übersichten</a>.</p>', $f->text('termine', Pflege::bisher())];
    }

    /** Link zum Absagen auch in der SMS zu Terminen, die das Team vergibt; geht auch ohne Online-Buchung. */
    private static function absagelink(\PraxisherzModul $k): string {
        if (!Online::ordnerDa()) return '';                                                              // dass das Modul Homepage fehlt, steht schon da
        $an = Absagelink::an(); $fehlt = Absagelink::fehlt($k);
        $dazu = '';
        if ($an && $fehlt !== '') $dazu = '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>Zurzeit geht die SMS ohne Link hinaus. ' . self::h($fehlt) . '</div></div>';
        elseif ($an) {
            $a = Terminarten::liste()[0] ?? null;
            $text = Nachricht::text($k, ['tag' => $tag = Zeit::plus(Zeit::heute(), 1), 'uhr' => '10:30', 'hinweis' => (string)($a['hinweis'] ?? ''), 'art_name' => (string)($a['name'] ?? ''), 'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Max']], 'neu', true);
            $dazu = self::wortlaut($text, mb_strlen($text));
        }
        return self::schalter('absagelink', $an, 'Link zum Absagen in jeder Termin-SMS', 'Die SMS zu Terminen, die Sie selbst vergeben oder verlegen, enthält dann den Link „Absagen“. Sagt der Patient dort ab, ist die Zeit sofort wieder frei. Das geht auch, wenn die Online-Buchung aus ist.', $dazu);
    }
}
