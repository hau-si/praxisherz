<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** „Ausnahme: an T2med geben“ an einem Dokument, dessen KIM-Nachricht der KIM-Filter vor T2med verbirgt (KimFilter::amDokument). Gilt für die ganze Nachricht. */
final class KimFreiAnsicht extends Ansicht {
    public const MELDUNGEN = ['t2med-frei' => 'Für T2med freigegeben. T2med holt die Nachricht beim nächsten Abruf.', 't2med-geholt' => 'T2med hat die Nachricht schon abgeholt.', 't2med-zurueck' => 'Zurückgenommen. T2med bekommt die Nachricht nicht.'];

    /** Letzte Zeile im Menü „Mehr“ (nur notfalls, deshalb nirgends sonst). Geht es nicht, fehlt sie ohne ein Wort. @return list<string> */
    public static function zeile(array $d): array {
        if (!self::$r['eingang'] || in_array($d['status'], ['neu', 'papierkorb'], true)) return [];
        $m = KimFilter::amDokument($d);
        if (($m['lage'] ?? '') !== 'geht') return [];
        return [self::form('an-t2med', (int)$d['id'], '<button data-frage="Nur nötig, wenn die Nachricht für T2med bestimmt war, etwa eine Rückmeldung zur eAU. Arztbriefe und Befunde legen Sie wie gewohnt mit „In die Akte“ ab. '
            . self::zusatz(KimFilter::dokumente($m['postfach'], $m['kennung'])) . 'Ganze Nachricht mit allen Anhängen an T2med geben?">' . self::ico('weiter') . 'Ausnahme: an T2med geben …</button>', 'inline')];
    }

    /** Was die Rückfrage außerdem sagen muss: Etwas stünde doppelt in T2med, oder jemand arbeitet noch daran. */
    private static function zusatz(array $alle): string {
        foreach ($alle as $d) if ((int)$d['abgelegt'] || (int)$d['dok_ok'] || (int)$d['eintrag_ok'] || $d['akte_unklar'] !== '' || Uebergabe::laufend((int)$d['id']) !== null) return 'Achtung: Ein Dokument daraus steht schon in der T2med-Akte und käme dort doppelt an. ';
        foreach ($alle as $d) if (Geschwister::offen($d)) {
            if ($d['status'] === 'arzt') return 'Achtung: Es liegt noch beim Arzt. ';
            if (Dokumente::dringendOffen($d)) return 'Achtung: Es ist dringend und noch nicht ärztlich gesehen. ';
            if (Dokumente::aufgabeOffen((int)$d['id'])) return 'Achtung: Eine Aufgabe dazu ist noch offen. ';
        }
        return '';
    }

    /** Was aus der Freigabe wurde, mit dem Weg zurück, solange T2med die Nachricht nicht hat. */
    public static function stand(array $d): string {
        $m = KimFilter::amDokument($d);
        if ($m === null || $m['lage'] === 'geht') return '';
        if ($m['lage'] === 'geholt') return '<p class="dk-hin dk-doppelt">' . self::ico('haken') . '<span><strong>An T2med gegeben</strong> T2med hat die Nachricht abgeholt.</span></p>';
        return '<div class="dk-hin dk-doppelt">' . self::ico('uhr') . '<span><strong>An T2med gegeben</strong> T2med holt die Nachricht beim nächsten Abruf.</span>'
            . (self::$r['eingang'] ? self::form('an-t2med-zurueck', (int)$d['id'], '<button class="button secondary small mit-icon" title="Geht, solange T2med sie nicht abgeholt hat.">' . self::ico('rueckgaengig') . 'Doch nicht an T2med</button>', 'inline') : '') . '</div>';
    }
}
