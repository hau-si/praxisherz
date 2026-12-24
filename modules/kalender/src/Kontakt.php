<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Handynummer des Patienten: Eine SMS geht nur an eine Nummer, die laut Verzeichnis ihm gehört oder die das Team selbst eingetragen hat. */
final class Kontakt {
    /** Eintrag im Verzeichnis der Basis oder null (nicht dort, nicht eindeutig oder kein Zugang). */
    public static function eintrag(array $p): ?array { return \PraxisherzPatienten::finden((string)($p['nummer'] ?? ''), (string)($p['vorname'] ?? ''), (string)($p['nachname'] ?? ''), (string)($p['geburtsdatum'] ?? '')); }

    /** Vorschlag für das Feld „Handynummer“: eigene Nummer laut Verzeichnis, nie die eines Heims. keine = möchte keine SMS. @return array{handy:string, keine:bool} */
    public static function vorschlag(array $p): array {
        $e = self::eintrag($p);
        return ['handy' => $e ? (string)\Praxisherz\Core\Verzeichnis::eigenerKontakt($e)['handy'] : '', 'keine' => ($e['einw_sms'] ?? '') === 'nein'];
    }

    private static function gehoert(?array $e, string $handy): bool {
        if (!$e) return false;
        $v = \Praxisherz\Core\Verzeichnis::class;
        return in_array($handy, array_map(static fn($n): string => $v::handy((string)$n), [(string)$e['handy'], ...(array)($e['telefone'] ?? [])]), true);
    }

    /** Nummer aus dem Formular prüfen und merken, woher sie kommt: verzeichnis | team | patient (online getippt, noch nicht bestätigt). @return array{handy:string, handy_von:string} */
    public static function angabe(array $patient, mixed $handy, string $quelle): array {
        $roh = is_string($handy) ? trim($handy) : '';
        if ($roh === '') return ['handy' => '', 'handy_von' => ''];
        $n = \PraxisherzModul::handy($roh);
        if ($n === '') throw new \InvalidArgumentException('Handynummer: Das ist keine gültige Handynummer. An Festnetz geht keine SMS.');
        return ['handy' => $n, 'handy_von' => self::gehoert(self::eintrag($patient), $n) ? 'verzeichnis' : ($quelle === 'team' ? 'team' : 'patient')];
    }

    /**
     * Darf an diesen Termin eine SMS? grund = warum nicht ('' = ja), keine = der Patient möchte keine SMS, fremd = Nummer gehört (auch) jemand anderem
     * (PraxisherzPatienten::fremd: Hinweis und Rückfrage im Formular). @param array<string,mixed> $t Termine::eins()
     * @return array{handy:string, grund:string, keine:bool, fremd:list<array<string,mixed>>, eintrag:?array}
     */
    public static function sms(array $t): array {
        $e = self::eintrag($t['patient']);
        $n = \PraxisherzModul::handy((string)$t['handy']);
        $grund = match (true) {
            $n === '' => 'Keine Handynummer eingetragen.',
            $t['handy_von'] === 'team' => '',
            $t['handy_von'] === 'verzeichnis' && self::gehoert($e, $n) => '',
            $t['handy_von'] === 'verzeichnis' => 'Die Nummer steht nicht mehr beim Patienten im Verzeichnis. Bitte prüfen und neu eintragen.',
            default => 'Die Nummer hat der Patient selbst eingetippt. Bitte erst prüfen und eintragen.',
        };
        return ['handy' => $n, 'grund' => $grund, 'keine' => ($e['einw_sms'] ?? '') === 'nein', 'fremd' => $n !== '' ? \PraxisherzPatienten::fremd($e, $n) : [], 'eintrag' => $e];
    }
}
