<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Handynummer des Patienten: Eine SMS geht nur an eine Nummer, die laut Verzeichnis ihm gehört oder die das Team selbst eingetragen hat. Was als hinterlegt gilt,
 * entscheidet allein die Basis (PraxisherzPatienten::seine); davon hängt ab, was die SMS nennen darf (Nachricht::text).
 */
final class Kontakt {
    /** Eintrag im Verzeichnis der Basis oder null (nicht dort, nicht eindeutig oder kein Zugang). */
    public static function eintrag(array $p): ?array { return \PraxisherzPatienten::finden((string)($p['nummer'] ?? ''), (string)($p['vorname'] ?? ''), (string)($p['nachname'] ?? ''), (string)($p['geburtsdatum'] ?? '')); }

    /** Vorschlag für das Feld „Handynummer“: eigene Nummer laut Verzeichnis, nie die eines Heims. keine = möchte keine SMS. @return array{handy:string, keine:bool} */
    public static function vorschlag(array $p): array {
        $e = self::eintrag($p);
        return ['handy' => $e ? (string)\Praxisherz\Core\Verzeichnis::eigenerKontakt($e)['handy'] : '', 'keine' => ($e['einw_sms'] ?? '') === 'nein'];
    }

    /**
     * Wie steht diese Nummer zum Eintrag im Verzeichnis? eigen = beim Patienten hinterlegt. anders = dort steht eine andere Handynummer (diese). eintragen = sie lässt sich
     * dort mit einem Klick eintragen: Es steht noch keine da (oder dieselbe, noch nicht bestätigt), und sie gehört niemand anderem. marke = das Team hat genau diese
     * Abweichung gesehen (Feld „anders“). Ohne Eintrag gilt jede Nummer als nicht hinterlegt. @return array{eigen:bool, anders:string, eintragen:bool, marke:string}
     */
    public static function lage(?array $e, string $handy): array {
        $o = ['eigen' => $handy !== '' && \PraxisherzPatienten::seine($e, $handy), 'anders' => '', 'eintragen' => false, 'marke' => ''];
        if ($o['eigen'] || $handy === '' || !$e) return $o;
        $nummer = ltrim((string)($e['nummer'] ?? ''), '0');
        $da = \PraxisherzModul::handy((string)($e['handy'] ?? ''));
        // Eben gemeldet, die Basis trägt es gerade ein. Dieselbe Nummer unbestätigt (z. B. aus einem Anliegen) verdeckt nie die andere, die schon dort steht.
        foreach ($nummer !== '' ? \PraxisherzPatienten::wartend(['nummer' => (string)$e['nummer']]) : [] as $m) if (is_string($m['handy'] ?? null) && ($x = \PraxisherzModul::handy($m['handy'])) !== '' && ($x !== $handy || $da === '')) $da = $x;
        foreach ($da === '' ? (array)($e['telefone'] ?? []) : [] as $t) if (($da = \PraxisherzModul::handy((string)$t)) !== '') break;
        if ($da !== '' && $da !== $handy) return ['anders' => $da, 'marke' => substr(hash('sha256', $da . '|' . $handy), 0, 16)] + $o;
        return ['eintragen' => $nummer !== '' && !\PraxisherzPatienten::fremd($e, $handy)] + $o;
    }

    /**
     * „Nummer stimmt, beim Patienten eintragen“: vom Team bestätigt an das Verzeichnis melden. Eine andere Nummer, die dort steht, wird nie ersetzt; das geschieht
     * nur im Verzeichnis selbst. @return string Meldung für das Team (ohne Nummer), '' = sie steht schon dort
     */
    public static function bestaetigen(array $patient, string $handy, string $wer): string {
        $e = self::eintrag($patient);
        $l = self::lage($e, $handy);
        if ($l['eigen']) return '';
        if ($l['anders'] !== '') return 'Beim Patienten steht inzwischen eine andere Handynummer. Sie wurde nicht geändert.';
        $geb = (string)($e['geburt'] ?? '');
        return $l['eintragen'] && \PraxisherzPatienten::melden(['patient' => ['nummer' => (string)$e['nummer'], 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : ''],
            'kontakt_bestaetigt' => true, 'wer' => mb_substr($wer, 0, 80), 'telefon' => $handy, 'handy' => $handy]) ? 'Handynummer beim Patienten eingetragen.' : 'Die Handynummer ließ sich nicht beim Patienten eintragen.';
    }

    /** Nummer aus dem Formular prüfen und merken, woher sie kommt: verzeichnis | team | patient (online getippt, noch nicht bestätigt). @return array{handy:string, handy_von:string} */
    public static function angabe(array $patient, mixed $handy, string $quelle): array {
        $roh = is_string($handy) ? trim($handy) : '';
        if ($roh === '') return ['handy' => '', 'handy_von' => ''];
        $n = \PraxisherzModul::handy($roh);
        if ($n === '') throw new \InvalidArgumentException('Handynummer: Das ist keine gültige Handynummer. An Festnetz geht keine SMS.');
        return ['handy' => $n, 'handy_von' => \PraxisherzPatienten::seine(self::eintrag($patient), $n) ? 'verzeichnis' : ($quelle === 'team' ? 'team' : 'patient')];
    }

    /**
     * Darf an diesen Termin eine SMS? grund = warum nicht ('' = ja), keine = der Patient möchte keine SMS, fremd = Nummer gehört (auch) jemand anderem
     * (PraxisherzPatienten::fremd: Hinweis und Rückfrage im Formular), dazu lage(): eigen, anders, eintragen, marke. @param array<string,mixed> $t Termine::eins()
     * @return array{handy:string, grund:string, keine:bool, fremd:list<array<string,mixed>>, eintrag:?array, eigen:bool, anders:string, eintragen:bool, marke:string}
     */
    public static function sms(array $t): array {
        $e = self::eintrag($t['patient']);
        $n = \PraxisherzModul::handy((string)$t['handy']);
        $l = self::lage($e, $n);
        $grund = match (true) {
            $n === '' => 'Keine Handynummer eingetragen.',
            $t['handy_von'] === 'team', $l['eigen'] => '',
            $t['handy_von'] === 'verzeichnis' => 'Die Nummer steht nicht mehr beim Patienten im Verzeichnis. Bitte prüfen und neu eintragen.',
            default => 'Die Nummer hat der Patient selbst eingetippt. Bitte erst prüfen und eintragen.',
        };
        return ['handy' => $n, 'grund' => $grund, 'keine' => ($e['einw_sms'] ?? '') === 'nein', 'fremd' => $n !== '' ? \PraxisherzPatienten::fremd($e, $n) : [], 'eintrag' => $e] + $l;
    }

    /**
     * Wohin geht die Antwort auf einen Klick hinter dem Link der SMS? Hat er selbst gebucht (Homepage, Telefonmenü), immer an die Nummer, die er eingetippt oder mit der er angerufen hat: Dort ist für alle alles gleich.
     * Sonst an die Nummer am Termin, ohne sie an die hinterlegte; nie an jemanden, der keine SMS möchte. '' = es geht keine. @param array<string,mixed> $t Termine::eins()
     */
    public static function antwort(array $t): string {
        if (Termine::selbstGebucht($t) && $t['handy'] !== '') return $t['handy'];
        if ($t['handy'] !== '') return self::sms($t)['keine'] ? '' : $t['handy'];
        $s = ($e = self::eintrag($t['patient'])) ? self::sms(['handy' => (string)\Praxisherz\Core\Verzeichnis::eigenerKontakt($e)['handy'], 'handy_von' => 'verzeichnis'] + $t) : null;
        return $s && $s['eigen'] && self::vonSelbst($s) ? $s['handy'] : '';
    }

    /**
     * Darf an diesen Termin eine E-Mail? Nur an die Adresse, die beim Patienten im Verzeichnis steht und ihm allein gehört (Verzeichnis::seineAdresse), nie an ein Heim oder
     * jemand anderen. $nurJa = er muss E-Mails ausdrücklich zugestimmt haben; sonst genügt, dass er sie nicht ablehnt. grund = warum nicht ('' = ja).
     * @param array<string,mixed> $t Termine::eins() @return array{mail:string, grund:string}
     */
    public static function mail(array $t, bool $nurJa = false): array {
        $e = self::eintrag($t['patient']);
        $a = trim((string)($e['email'] ?? ''));
        $grund = match (true) {
            $a === '' => 'Keine E-Mail-Adresse im Verzeichnis.',
            ($e['einw'] ?? '') === 'nein' => 'Möchte keine E-Mails.',
            \PraxisherzPatienten::fremd($e, $a) !== [] => 'Die E-Mail-Adresse gehört nicht nur dem Patienten.',
            !\PraxisherzPatienten::seine($e, $a) => 'Die E-Mail-Adresse ist noch nicht geprüft.',
            $nurJa && ($e['einw'] ?? '') !== 'ja' => 'Hat E-Mails noch nicht zugestimmt.',
            default => '',
        };
        return ['mail' => $grund === '' ? $a : '', 'grund' => $grund];
    }

    /** Darf die SMS auch ohne Nachfrage hinaus („Arzt fällt aus“, Erinnerung)? Nicht, wenn der Patient keine möchte, die Nummer jemand anderem gehört oder beim Patienten eine andere steht. */
    public static function vonSelbst(array $sms): bool { return $sms['grund'] === '' && !$sms['keine'] && $sms['anders'] === '' && \PraxisherzPatienten::fremdFrage($sms['fremd']) === ''; }
}
