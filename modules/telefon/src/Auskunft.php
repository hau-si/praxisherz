<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $hier = '/telefon/einstellungen';
        $e = Ki::laden();
        $k = tf_modul();
        $z = Ki::zustand($k);
        $ki = [];
        foreach (Ki::AUFGABEN as $aufgabe => $titel) {
            $a = $z['anbieter'][$aufgabe];
            // Gleiche Wahl wie beim Senden (Ki::zusammenfassen, umwandeln, vorschlagen)
            $modell = match ($aufgabe) { 'umwandeln' => [$e['modell_ton'], 'ton'], 'zusammen' => [$e['modell_text'], 'kurz'], default => ['', 'kurz'] };
            $x = Ki::ersatz($k, $aufgabe, $e);      // springt bei Ausfall ein; extern nur mit Zustimmung
            $ki[] = ['aufgabe' => $titel, 'anbieter' => ($a['name'] ?? '') . (is_array($x) ? ' (Ersatz: ' . $a['ersatz']['name'] . ')' : ''), 'modell' => $a ? Ki::modellWirksam($k, $e[$aufgabe], ...$modell) : '', 'extern' => $a ? $a['extern'] || ($x['extern'] ?? false) : null,
                'an' => $z[$aufgabe], 'grund' => $z['gruende'][$aufgabe], 'link' => $hier . '?b=ki'];
        }
        // Kurzes fasst der Dienst nicht zusammen, prüft es aber mit derselben KI auf Dringlichkeit (Art „kidring“)
        $auto = in_array($e['automatisch'], ['zusammenfassen', 'beides'], true);
        $a = $auto ? $z['anbieter']['zusammen'] : null;
        $x = $a ? Ki::ersatz($k, 'zusammen', $e) : null;
        $ki[] = ['aufgabe' => 'Kurze Anliegen auf Dringlichkeit prüfen (automatisch)', 'anbieter' => ($a['name'] ?? '') . (is_array($x) ? ' (Ersatz: ' . $a['ersatz']['name'] . ')' : ''), 'modell' => $a ? Ki::modellWirksam($k, $e['zusammen'], $e['modell_text'], 'kurz') : '',
            'extern' => $a ? $a['extern'] || ($x['extern'] ?? false) : null, 'an' => $auto && $z['zusammen'], 'grund' => $auto ? $z['gruende']['zusammen'] : '', 'link' => $hier . '?b=ki'];
        if (Anlage::whisperBereit()) $ki[] = ['aufgabe' => 'Sprache in Text (Whisper)', 'anbieter' => 'Dieser Server', 'modell' => '', 'extern' => false, 'an' => true, 'grund' => '', 'link' => ''];
        $l = Live::laden();
        $grund = $l['an'] ? Live::grund($k) : '';
        $extern = $l['an'] ? Live::externe($l, $k) + array_map(static fn($n) => $n . ' (Ersatz)', array_intersect_key(Live::ersatzExterne($l, $k), $l['ersatz_ja'])) : [];
        $namen = $l['an'] ? array_map(static fn($id) => (string)(($k->kiAnbieterMit($id) ?? [])['name'] ?? ''), array_filter([$l['anbieter'], $l['anbieter_ton']])) : [];
        $modelle = $l['an'] ? array_unique(array_filter([Ki::modellWirksam($k, $l['anbieter'], $l['modell'], 'gespraech'), Ki::modellWirksam($k, $l['anbieter_ton'], $l['modell_ton'], 'ton')])) : [];
        $ki[] = ['aufgabe' => 'Gespräch mit der KI am Telefon', 'anbieter' => implode(', ', array_unique(array_filter(array_merge($namen, array_values($extern))))), 'modell' => implode(', ', $modelle), 'extern' => $l['an'] ? $extern !== [] : null,
            'an' => $l['an'] && $grund === '', 'grund' => $grund, 'link' => $hier . '?b=ki'];
        $f = $k->fristen();
        return (($t = Antworttexte::uebergabe()) !== null ? ['texte' => $t] : []) + ['fristen' => [
            $f->auskunft('erledigt', null, static fn() => Vorgaenge::posten('erledigt')),
            $f->auskunft('papierkorb', null, static fn() => Vorgaenge::posten('papierkorb')),
            $f->auskunft('ton', null, static fn() => Vorgaenge::posten('ton')),
            $f->auskunft('wahlprotokoll', null, self::wahlprotokoll(...)),
            $f->auskunft('statistik', null, Statistik::posten(...)),
            $f->auskunft('anmeldungen'),
            ['was' => 'Tagesliste der Anrufer (Rufnummern)', 'nach' => Anrufer::LOESCHEN_AB . ' Uhr am nächsten Praxistag', 'link' => ''],
            Kurzverlauf::an() ? $f->auskunft('kurzverlauf', Kurzverlauf::bisher(), Kurzverlauf::posten(...)) : ['was' => 'Kurzer Verlauf je Patient (nur Zeit, Art, wer)', 'nach' => 'nicht gespeichert', 'link' => $hier . '?b=verlauf'],
            ['was' => 'PDFs zu KIM-Nachrichten, die noch nicht abgeschickt sind', 'nach' => 'nach dem Senden, sonst nach 1 Tag', 'link' => ''],
            ['was' => 'Offene Anliegen, auch Rückrufliste „Hat aufgelegt“', 'nach' => '', 'link' => $hier . '?b=rueckruf']], 'ki' => $ki, 'mails' => []];
    }

    /** Zeilen der Wahlprotokolle von Kienzlefon, je Zeile [Zeit, Bytes]. */
    private static function wahlprotokoll(): \Generator {
        foreach (['telefonie-audit.jsonl', 'ansagen-ivr-audit.jsonl'] as $n) {
            if (!is_file($d = Anlage::$data . '/kienzlefon/' . $n)) continue;
            foreach (new \SplFileObject($d) as $z) if (is_string($z) && ($t = strtotime((string)(json_decode($z, true)['zeit'] ?? ''))) !== false) yield [$t, strlen($z)];
        }
    }
}
