<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Tagesliste zum Ausdrucken: eigene Seite ohne Rahmen, mit leeren Zeilen für freie Zeiten zum Eintragen von Hand. */
final class Druck extends Ansicht {
    public static function seite(\PraxisherzModul $k, string $tag): string {
        $p = Tagesplan::tag($k, $tag);
        $viele = count(Terminarten::liste()) > 1;
        $kopf = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tagesliste ' . Zeit::kurz($tag) . '</title><link rel="stylesheet" href="' . self::datei('druck.css') . '"><script src="' . self::datei('kalender.js') . '" defer></script></head><body class="kal-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken</button> <a href="' . self::a('/?tag=' . $tag) . '">Zurück</a> Der Ausdruck enthält Patientendaten. Bitte nicht offen liegen lassen und danach schreddern.</p>'
            . '<p class="kopf"><span>' . self::h($k->praxis()['name']) . '</span><span>Stand ' . Zeit::kurz(Zeit::heute()) . ', ' . Zeit::uhrVon(Zeit::jetzt()) . ' Uhr</span></p><h1>Termine am ' . self::h(Zeit::lang($tag)) . '</h1>';
        foreach (array_filter([$p['zu'], ...$p['gesperrt']]) as $g) $kopf .= '<p><strong>Geschlossen:</strong> ' . self::h($g) . '</p>';
        if ($p['sperre']) $kopf .= '<p><strong>' . Tagessperre::GRUND . '</strong></p>';
        if (!$p['zeilen']) return $kopf . '<p>An diesem Tag stehen keine Termine.</p></body></html>';
        $o = '<table><thead><tr><th>Uhr</th><th>Patient</th><th>Anlass und Wünsche</th><th class="h">da</th><th class="h">fertig</th></tr></thead><tbody>';
        foreach ($p['zeilen'] as $z) {
            if ($z['typ'] === 'sperre') { $o .= '<tr class="frei"><td>' . $z['uhr'] . '</td><td colspan="4">gesperrt bis ' . substr($z['spanne'], -5) . ($z['fuer'] !== '' ? ', nur ' . self::h($z['fuer']) : '') . ($z['grund'] !== '' ? ': ' . self::h($z['grund']) : '') . '</td></tr>'; continue; }
            if ($z['typ'] === 'telefon') { $o .= '<tr class="frei"><td>' . $z['uhr'] . '</td><td colspan="4">' . Frei::TELEFON . '</td></tr>'; continue; }
            if ($z['typ'] !== 'termin') { $o .= '<tr class="frei"><td>' . $z['uhr'] . '</td><td>' . self::h(implode(', ', array_filter([!empty($z['mehr']) && !empty($z['knapp']) ? 'unterbesetzt' : (!empty($z['luft']) ? 'Luft' : (!empty($z['mehr']) && !empty($z['voll']) ? Frei::VOLL : '')), $z['nur'] ?? '', ...($z['bei'] ?? [])]))) . '</td><td></td><td></td><td></td></tr>'; continue; }
            $was = array_filter([$viele ? $z['art_name'] : '', ($anruf = Anruf::istAnruf($z)) ? 'Anruf' : '', self::nurAufBand($z) ? 'am Telefon gebucht, Name auf der Aufnahme' : '', self::anlass($z), $z['beratung'] ? 'Beratung' : '', $z['rezept'] ? 'Rezept' : '', $z['au'] ? Angaben::auText($z['au']) : '', $z['au_fragen'] ? 'AU-Wunsch erfragen' : '', $z['stand'] === 'nicht_erschienen' ? ($anruf ? 'nicht erreicht' : 'nicht erschienen') : '']);
            $o .= '<tr><td>' . ($anruf ? 'ab ' : '') . '<strong>' . $z['uhr'] . '</strong></td><td><strong>' . self::h($z['name']) . '</strong>' . ($z['bei'] !== '' ? ' (' . self::h($z['bei']) . ')' : '') . '<br>' . self::geb($z['patient']['geburtsdatum']) . '</td><td>' . self::h(implode(' · ', $was)) . ($z['notiz'] !== '' ? ($was ? '<br>' : '') . '<em>' . self::h($z['notiz']) . '</em>' : '')
                . '</td><td>' . ($z['da'] ? Zeit::uhrVon($z['da']) : '') . '</td><td>' . ($z['fertig'] ? Zeit::uhrVon($z['fertig']) : '') . '</td></tr>';
        }
        return $kopf . $o . '</tbody></table></body></html>';
    }
}
