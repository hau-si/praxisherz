<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Zeile „In die Akte“ am Termin (Klasse Akte): ab dem Termintag sichtbar, davor im Menü „Mehr“. '' = dort steht nichts. */
final class AkteAnsicht extends Ansicht {
    private static function knopf(array $t, array $l, string $text, string $klasse): string {
        return self::form('akte', ['id' => $t['id'], 'inhalt' => $l['inhalt'], 'von_tag' => $t['tag']], '<button class="' . $klasse . '" title="' . self::h(Akte::text($t)) . '">' . ($klasse === 'kal-eintrag' ? '' : self::ico('ordner')) . $text . '</button>', $klasse === 'kal-eintrag' ? '' : 'inline');
    }

    /** Unter dem Termin. @param array<string,mixed> $t Termine::eins() */
    public static function zeile(array $t): string {
        $l = Akte::lage(\kal_modul(), $t);
        if (!$l || ($l['stand'] === '' && $t['tag'] > Zeit::heute())) return '';
        $satz = static fn(string $s, string $art = 'muted'): string => '<small class="' . $art . '">' . $s . '</small>';
        $um = $l['zeit'] ? (($tag = Zeit::tagVon($l['zeit'])) === Zeit::heute() ? Zeit::uhrVon($l['zeit']) : Zeit::kurz($tag)) . ($l['wer'] !== '' ? ', ' . self::h($l['wer']) : '') : '';
        $noch = static fn(string $text): string => $l['geht'] ? self::knopf($t, $l, $text, 'secondary small mit-icon') : '';
        $o = match ($l['stand']) {
            'laeuft' => $satz('Wird gerade in die Akte geschrieben.'),
            'frage' => $satz('<strong>' . \PraxisherzMarke::FRAGE . '</strong> ' . \PraxisherzMarke::HINWEIS, 'kal-fehler') . self::antwort($t, $l, 'ja', \PraxisherzMarke::JA) . self::antwort($t, $l, 'nein', \PraxisherzMarke::NEIN),
            'da' => $satz(self::ico('haken') . 'An die Akte übergeben (' . $um . ')'),
            'wartet' => $satz('Für die Akte bereit, wartet auf den PC (' . $um . ')'),
            'fehler' => $satz('Am PC nicht für T2med geschrieben' . ($l['text'] !== '' ? ': ' . self::h(rtrim($l['text'], '.')) : ''), 'kal-fehler') . $noch('Noch einmal in die Akte'),
            'neu' => $satz('Angaben seit dem Eintrag in die Akte geändert') . $noch('Neu in die Akte'),
            default => $l['geht'] ? $noch('In die Akte') : (Akte::patient($t)['nummer'] === '' ? $satz('Für die Akte fehlt die Patientennummer.') : ''),
        };
        return $o === '' ? '' : '<div class="kal-lab kal-akte">' . $o . '</div>';
    }

    private static function antwort(array $t, array $l, string $wert, string $text): string {
        return self::form('akte-nachgesehen', ['id' => $t['id'], 'inhalt' => $l['inhalt'], 'kennung' => $l['kennung'], 'steht' => $wert, 'von_tag' => $t['tag']], '<button class="secondary small">' . $text . '</button>', 'inline');
    }

    /** Vor dem Termintag im Menü „Mehr“ */
    public static function menue(array $t): string {
        if ($t['tag'] <= Zeit::heute()) return '';
        $l = Akte::lage(\kal_modul(), $t);
        return $l && $l['stand'] === '' && $l['geht'] ? self::knopf($t, $l, 'Angaben in die Akte', 'kal-eintrag') : '';
    }
}
