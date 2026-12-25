<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Telefontermin auf den Seiten: Haken in den Einstellungen, „Nummer für den Anruf“, Knöpfe in der Tagesliste. Eingehängt über BuchungAnsicht. */
final class AnrufAnsicht extends Ansicht {
    /** Mitarbeitende verlassen sich auf diese Zeile: Am Telefon erfährt sonst jemand anderes, dass der Patient hier behandelt wird. */
    public const FRAGEN = 'Zuerst fragen, wer am Apparat ist.';
    /** Online gebucht unter einer Nummer, die nicht beim Patienten steht: Abheben kann, wer nur Name und Geburtsdatum kennt */
    public const FREMD = 'Diese Nummer steht nicht beim Patienten. Nichts Vertrauliches sagen, bis klar ist, wer am Apparat ist.';

    /** Haken mit dem Wortlaut der SMS und, wenn schon Termine vergeben sind, was das Umstellen für sie heißt */
    public static function haken(array $a): string {
        $an = Anruf::istAnruf($a);
        $text = Nachricht::text(\kal_modul(), ['tag' => Zeit::plus(Zeit::heute(), 7), 'uhr' => '10:20', 'hinweis' => '', 'art_name' => (string)$a['name'], 'terminart' => (string)$a['kennung'], 'anruf' => true, 'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Max']], 'neu', false);
        $b = Anruf::betroffen((string)$a['kennung']);
        $warnen = '';
        if ($n = $b['termine']) {
            $wer = $b['sms'] === 0 ? '' : ($b['sms'] === $n ? ($n === 1 ? 'Dieser Patient hat' : 'Diese Patienten haben') : ($b['sms'] === 1 ? 'Einer dieser Patienten hat' : $b['sms'] . ' dieser Patienten haben')) . ' schon eine SMS mit ' . ($an ? 'einem Anruf' : 'einem Termin in der Praxis') . ' bekommen. ';
            $warnen = '<p class="kal-warn">' . ($an ? ($n === 1 ? 'Ein vergebener Termin wird damit zum Termin in der Praxis. ' : $n . ' vergebene Termine werden damit zu Terminen in der Praxis. ') : ($n === 1 ? 'Ein vergebener Termin wird damit zum Telefontermin. ' : $n . ' vergebene Termine werden damit zu Telefonterminen. ')) . $wer . 'Bitte selbst Bescheid geben.</p>';
        }
        return '<div class="kal-anrufwahl"' . ($n ? ' data-kal-umstellen="Trotzdem umstellen?"' : '') . '><input type="hidden" name="anruf" value=""><label class="check"><input type="checkbox" name="anruf" value="1"' . ($an ? ' checked' : '') . ' data-kal-anruf> Die Praxis ruft den Patienten an</label>'
            . ($an ? '<div class="kal-nur-aus">' . $warnen . '</div>' : '') . '<div class="kal-nur-an">' . ($an ? '' : $warnen) . '<p>So lautet die SMS (' . mb_strlen($text) . ' Zeichen):</p><blockquote class="kal-wortlaut">' . self::vorschau($text) . '</blockquote><small class="muted">Die Uhrzeit heißt überall „ab“, damit Sie nicht auf die Minute anrufen müssen.</small></div></div>';
    }

    /** Pflichtfeld über der Handynummer; ohne Angabe füllt es buchung.js aus der Antwort zum Patienten */
    public static function nummer(string $nr): string {
        return '<label>Nummer für den Anruf <small class="muted">Festnetz oder Handy</small><input name="rueckruf" type="tel" maxlength="30" autocomplete="off" form="kal-form" aria-required="true" data-kal-rueckruf' . ($nr !== '' ? ' value="' . self::h(self::lesbar($nr)) . '" data-wieder' : '') . '></label>';
    }

    /** +4989123 → 089123, Handynummern mit Lücke */
    public static function lesbar(string $nr): string { return (string)preg_replace('/^\+49(?=[1-9])/', '0', self::nr($nr)); }

    /** Gibt es das Modul Telefon für diese Person? Nur dann wählt ihr Telefon mit einem Klick. */
    private static function telefon(): bool { return in_array('telefon', (array)(\kal_modul()->menue()['ids'] ?? []), true); }

    public static function knoepfe(array $t, callable $menue): string {
        $zurueck = self::form('stand-zurueck', ['id' => $t['id'], 'von_tag' => $t['tag']], '<button class="ib" title="Zurücknehmen" aria-label="Zurücknehmen">' . self::ico('rueckgaengig') . '</button>', 'inline');
        if ($t['stand'] === 'fertig') return '<span class="kal-ist">' . self::ico('haken') . 'erreicht ' . ($t['fertig'] ? Zeit::uhrVon($t['fertig']) : '') . '</span>' . $zurueck;
        if ($t['stand'] === 'nicht_erschienen') return '<span class="kal-ist weg">nicht erreicht</span>' . $zurueck;
        if (!in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) return '';                       // „ist da“ von früher: wie bei jedem Termin
        if ($t['tag'] > Zeit::heute()) return $menue($t);
        $nr = Anruf::ziel($t);
        $o = '';
        if ($nr !== '') $o = self::telefon() ? '<button type="button" class="' . (Anruf::dran() === $t['id'] ? 'primary' : 'secondary') . ' small mit-icon" data-kal-anrufen="' . self::h($nr) . '">' . self::ico('anruf') . ($t['versuche'] ? 'Noch einmal anrufen' : 'Anrufen') . '</button>' : '<strong class="kal-nr kal-rufnr" data-kal-p>' . self::h(self::lesbar($nr)) . '</strong>';
        else $o = '<a class="button secondary small" href="' . self::a('/angaben?id=' . $t['id']) . '">Nummer eintragen</a>';
        return $o . self::form('stand', ['id' => $t['id'], 'stand' => 'fertig', 'von_tag' => $t['tag']], '<button class="secondary small">Erreicht</button>', 'inline')
            . self::form('nicht-erreicht', ['id' => $t['id'], 'fassung' => $t['fassung'], 'von_tag' => $t['tag']], '<button class="secondary small">Nicht erreicht</button>', 'inline') . $menue($t)
            . ($nr !== '' && self::telefon() ? '<small class="kal-apparat" hidden><span data-kal-p>' . self::h(self::lesbar($nr)) . ' · </span>' . (self::fremd($t) ? self::FREMD : self::FRAGEN) . '</small>' : '');
    }

    /** Ruft die Praxis eine Nummer an, die nur aus der Online-Buchung stammt? */
    public static function fremd(array $t): bool { return Anruf::istAnruf($t) && $t['quelle'] === 'homepage' && $t['rueckruf'] === '' && $t['handy_von'] === 'patient'; }

    /** „1 × nicht erreicht, zuletzt 10:24“ */
    public static function marke(array $t): string {
        if (!$t['versuche'] || !in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) return '';
        $tag = Zeit::tagVon($t['versuch_zeit']);
        return ' <span class="tag warn">' . $t['versuche'] . ' × nicht erreicht, zuletzt ' . ($tag !== Zeit::heute() ? Zeit::kurz($tag) . ' ' : '') . Zeit::uhrVon($t['versuch_zeit']) . '</span>';
    }
}
