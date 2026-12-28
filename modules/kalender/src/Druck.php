<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Tagesliste zum Ausdrucken: eigene Seite ohne Rahmen, mit leeren Zeilen für freie Zeiten zum Eintragen von Hand. Dazu die Termine eines Patienten auf A4, wenn es keinen Bondrucker gibt. */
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
            $was = array_filter([$viele ? $z['art_name'] : '', ($anruf = Anruf::istAnruf($z)) ? 'Anruf' : '', self::nurAufBand($z) ? 'am Telefon gebucht, Name auf der Aufnahme' : '', self::anlass($z), $z['rezept'] ? 'Rezept' : '', $z['au'] ? Angaben::auText($z['au']) : '', $z['au_fragen'] ? 'AU-Wunsch erfragen' : '', $z['stand'] === 'nicht_erschienen' ? ($anruf ? 'nicht erreicht' : 'nicht erschienen') : '']);
            $o .= '<tr><td>' . ($anruf ? 'ab ' : '') . '<strong>' . $z['uhr'] . '</strong></td><td><strong>' . self::h($z['name']) . '</strong>' . ($z['bei'] !== '' ? ' (' . self::h($z['bei']) . ')' : '') . '<br>' . self::geb($z['patient']['geburtsdatum']) . '</td><td>' . self::h(implode(' · ', $was)) . ($z['notiz'] !== '' ? ($was ? '<br>' : '') . '<em>' . self::h($z['notiz']) . '</em>' : '')
                . '</td><td>' . ($z['da'] ? Zeit::uhrVon($z['da']) : '') . '</td><td>' . ($z['fertig'] ? Zeit::uhrVon($z['fertig']) : '') . '</td></tr>';
        }
        return $kopf . $o . '</tbody></table></body></html>';
    }

    /** Alle Termine ab morgen des Patienten, dem dieser Termin gehört, oder $nur dieser. Wie auf dem Zettel ohne Name, Terminart und Anlass; der Patient steht nie in der Adresse. */
    public static function fuerPatient(\PraxisherzModul $k, int $id, bool $nur): string {
        $t = Termine::eins($k, $id);
        $p = $t && !$nur ? \PraxisherzKarte::patient($t['patient']) : null;
        $termine = $nur ? ($t && in_array($t['stand'], ['gebucht', 'vorgemerkt'], true) ? [$t] : []) : ($p ? Bon::kommende($k, $p) : []);
        $praxis = $k->praxis();
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Terminliste</title><link rel="stylesheet" href="' . self::datei('druck.css') . '"><script src="' . self::datei('kalender.js') . '" defer></script></head><body class="kal-druck kal-termine">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken</button> <a href="' . self::a($t ? '/?tag=' . $t['tag'] . '&id=' . $t['id'] : '/') . '">Zum Kalender</a></p>'
            . '<p class="kopf"><span>' . self::h(implode(', ', array_filter([$praxis['name'] ?? '', $praxis['street'] ?? '', $praxis['city'] ?? '', $praxis['contact'] ?? '']))) . '</span><span>Stand ' . Zeit::kurz(Zeit::heute()) . '</span></p>';
        if (!$termine) return $o . '<h1>Kein Termin zum Drucken</h1><p>' . ($nur ? 'Der Termin gilt nicht mehr.' : 'Ab morgen gibt es keinen Termin.') . '</p></body></html>';
        $o .= '<h1>' . (count($termine) === 1 ? 'Ihr Termin' : 'Ihre Termine') . '</h1><table><tbody>';
        $vor = [];
        foreach ($termine as $x) {
            $o .= '<tr><td>' . self::h(Zeit::lang($x['tag'])) . '</td><td><strong>' . (Anruf::istAnruf($x) ? 'ab ' : '') . $x['uhr'] . ' Uhr</strong>' . (Anruf::istAnruf($x) ? ', wir rufen Sie an' : '') . '</td></tr>';
            if (($v = trim((string)(Terminarten::eine($x['terminart'])['vorbereitung'] ?? ''))) !== '') $vor[$x['terminart']] ??= [$x['tag'], $v];
        }
        $o .= '</tbody></table>';
        foreach ($vor as [$tag, $v]) $o .= '<p>Bitte beachten' . (count(array_unique(array_column($termine, 'terminart'))) > 1 ? ' am ' . Zeit::kurz($tag) : '') . ': ' . self::h($v) . '</p>';
        try { $link = Aenderlink::zettel($k, $termine); } catch (\Throwable) { $link = null; }
        if ($link) { [$oben, $unten] = Bon::beschriftung($link, count($termine)); $o .= '<div class="code"><strong>' . self::h($oben) . '</strong>' . Qr::svg($link['adresse'], 'role="img" aria-label="QR-Code"') . ($unten !== '' ? '<small>' . self::h($unten) . '</small>' : '') . '</div>'; }
        return $o . '</body></html>';
    }
}
