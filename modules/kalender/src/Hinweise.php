<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Meldungen für Seitenleiste und Startseite der Basis (GET /kalender/hinweise): nur Zahlen, Tage und Uhrzeiten, nie ein Patient. */
final class Hinweise {
    /** @param array<string,bool> $r Rechte der Person @return list<array<string,mixed>> */
    public static function liste(\PraxisherzModul $k, array $r, string $base): array {
        $o = [];
        $n = static fn(int $z): string => $z === 1 ? '1 Termin' : $z . ' Termine';
        if ((!empty($r['kalender']) || !empty($r['einstellen'])) && Sicherungshalt::was()) $o[] = ['titel' => 'Versand im Kalender angehalten', 'text' => Sicherungshalt::TEXT . ' Ein Admin bestätigt im Kalender.', 'marke' => 'angehalten', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . (!empty($r['kalender']) ? '/' : '/einstellungen')];
        if (!empty($r['kalender'])) {
            Nachricht::abgleichen($k);
            Anliegen::abgleichen($k);
            Terminbogen::einsammeln($k);
            if ($z = Termine::klaeren($k)) $o[] = ['titel' => 'Termine klären', 'text' => $n(count($z)) . ': ' . Zeit::kurz($z[0]['tag']) . ', ' . $z[0]['uhr'] . ' Uhr – ' . $z[0]['grund'], 'marke' => 'klären', 'stufe' => 'err', 'zahl' => count($z), 'link' => $base . '/klaeren'];
            if ($z = Klaeren::offen()) $o[] = ['titel' => array_filter($z, Klaeren::vomAnruf(...)) === $z ? 'Nach dem automatischen Anruf klären' : (array_filter($z, static fn(array $x): bool => $x['grund'] !== 'telefon' && !Klaeren::vomAnruf($x)) ? 'Online-Buchung klären' : 'Am Telefon gebucht: Patient zuordnen'), 'text' => $n(count($z)) . ', zuerst ' . Zeit::kurz($z[0]['tag']) . ', ' . $z[0]['uhr'] . ' Uhr', 'marke' => 'klären', 'stufe' => 'err', 'zahl' => count($z), 'link' => $base . '/'];
            if (in_array(($z = Online::zustand($k))['art'], ['halt', 'gelb', 'rot'], true)) $o[] = ['titel' => $z['art'] === 'halt' ? 'Online-Buchung angehalten' : 'Homepage antwortet nicht', 'text' => mb_substr($z['text'], 0, 200), 'marke' => 'online', 'stufe' => $z['art'] === 'rot' ? 'err' : 'warn', 'zahl' => $z['art'] === 'rot' ? 1 : 0, 'link' => $base . '/'];
            // Erst nach zehn Minuten: Ein Update oder Neustart ist keine Störung
            if (Menue::eingeschaltet() && ($z = Menue::zustand($k))['art'] === 'rot' && $z['grund'] !== 'ausfall' && Zeit::jetzt() - $z['seit'] >= 600) $o[] = ['titel' => mb_substr(Menue::name(), 0, 40) . ' am Telefon geht nicht', 'text' => mb_substr($z['text'], 0, 200), 'marke' => 'Telefon', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/'];
            if ($z = Nachricht::gescheitert()) $o[] = ['titel' => 'SMS nicht verschickt', 'text' => $n(count($z)) . ' ohne SMS. Bitte anrufen oder noch einmal senden.', 'marke' => 'SMS', 'stufe' => 'err', 'zahl' => count($z),
                'link' => $base . '/?tag=' . Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$z[0]])['tag']];
            if ($z = Speicher::zeilen('SELECT t.tag, t.id, COUNT(*) OVER () AS n FROM terminboegen b JOIN termine t ON t.id = b.termin WHERE b.warn = 1 AND b.gesehen = 0 AND b.stand = \'da\' AND t.tag >= ? ORDER BY t.beginn LIMIT 1', [Zeit::heute()])) $o[] = ['titel' => 'Warnzeichen im Fragebogen', 'text' => $n((int)$z[0]['n']) . ', zuerst ' . Zeit::kurz((string)$z[0]['tag']) . '. Bitte ansehen.', 'marke' => 'Fragebogen', 'stufe' => 'err', 'zahl' => (int)$z[0]['n'], 'link' => $base . '/?tag=' . $z[0]['tag'] . '&id=' . $z[0]['id']];
            array_push($o, ...Erinnerung::hinweise($k, $base), ...Terminlink::hinweise($k, $base), ...EinladungAnsicht::hinweise($k, $base), ...Ausfall::hinweise($k, $base), ...WartelisteFrist::hinweise($base));
            $heute = Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = ? AND stand IN ('vorgemerkt', 'gebucht', 'da')", [Zeit::heute()]);
            $da = Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = ? AND stand = 'da'", [Zeit::heute()]);
            if ($heute) $o[] = ['titel' => 'Termine heute', 'text' => 'Noch ' . $n($heute) . ($da ? ', davon ' . $da . ' schon da' : ''), 'marke' => 'heute', 'stufe' => '', 'zahl' => $heute, 'link' => $base . '/'];
        }
        if (!empty($r['einstellen']) && ($z = Dienstplan::fehlend())) $o[] = ['titel' => 'Arbeitsplatz im Kalender fehlt', 'text' => mb_substr($z[0], 0, 200), 'marke' => 'Arbeitsplatz', 'stufe' => 'err', 'zahl' => count($z), 'link' => $base . '/einstellungen#personen'];
        if (!empty($r['einstellen']) && ($t = T2medSperre::hinweis(Oeffnung::paket($k))) !== '') $o[] = ['titel' => 'Terminzeiten in T2med', 'text' => mb_substr($t, 0, 200), 'marke' => 'T2med', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/einstellungen#zeiten'];
        return $o;
    }
}
