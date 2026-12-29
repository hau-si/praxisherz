<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/** Schalter der Praxis, nur für Admins: Aufnahme beim Aufruf aus T2med von selbst beginnen (ab Werk aus) und die beiden Haken vor der Aufnahme und vor dem Übertragen. Ab Werk an; nur ein Admin schaltet sie für die ganze Praxis aus (Einstellungen → Bestätigungen). */
final class Bestaetigung {
    public const ARTEN = [
        'einverstanden' => ['Haken vor der Aufnahme', Aufnahmen::EINVERSTANDEN, 'Ohne Haken müssen Sie das Einverständnis trotzdem vorher einholen, zum Beispiel schriftlich. Doku hält dann nicht fest, wer es wann bestätigt hat. Heimliches Aufnehmen ist strafbar.'],
        'geprueft' => ['Haken vor dem Übertragen', 'Ich habe den Entwurf mit dem Gespräch verglichen.', 'Auch ohne Haken gilt: Eine KI macht Fehler. Verantwortlich für den Eintrag ist, wer ihn überträgt.'],
    ];

    /** Beginnt die Aufnahme beim Aufruf aus T2med von selbst? Unlesbares heißt nein. */
    public static function vonSelbst(): bool { return Speicher::wert('von_selbst') === '1'; }

    public static function vonSelbstSchalten(\PraxisherzModul $k, bool $an): void {
        if (!$k->istAdmin()) throw new \InvalidArgumentException('Das kann nur ein Admin ändern.');
        if (self::vonSelbst() !== $an) Speicher::setzen('von_selbst', $an ? '1' : '');
    }

    private static function laden(): array { $d = json_decode(Speicher::wert('bestaetigungen'), true); return is_array($d) ? $d : []; }

    /** Wer sie wann ausgeschaltet hat, null = wird verlangt (auch bei Unlesbarem). @return ?array{name:string,zeit:int} */
    public static function aus(string $art): ?array {
        $a = self::laden()[$art] ?? null;
        return is_array($a) && is_string($a['name'] ?? null) && is_int($a['zeit'] ?? null) ? $a : null;
    }

    public static function noetig(string $art): bool { return self::aus($art) === null; }

    public static function schalten(\PraxisherzModul $k, string $art, bool $an, string $wer): void {
        if (!$k->istAdmin()) throw new \InvalidArgumentException('Das kann nur ein Admin ändern.');
        if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Unbekannte Bestätigung.');
        Speicher::ganz(static function () use ($art, $an, $wer): void {
            if (self::noetig($art) === $an) return;
            $d = self::laden();
            if ($an) unset($d[$art]); else $d[$art] = ['name' => mb_substr($wer, 0, 80), 'zeit' => time()];
            Speicher::setzen('bestaetigungen', (string)json_encode((object)$d, JSON_UNESCAPED_UNICODE));
        });
    }
}
