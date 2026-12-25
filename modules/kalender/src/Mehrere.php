<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Mehrere Termine in einem Zug (nur Team): „Wiederholen“ und „Zweiter Termin danach“. Zusammen gehören sie über termine.verbund und verbund_nr. */
final class Mehrere {
    /** Vorschlag (POST /kalender/mehrere), schreibt nie. @param array<string,mixed> $in @return list<array<string,mixed>> */
    public static function vorschlag(\PraxisherzModul $k, array $in): array { return []; }

    /** Aktion „vergeben“ mit einer Liste im Feld mehr[] = Beginn je Termin: alle oder keiner. @param array<string,mixed> $in @return array{0:string, 1:string} wie Aktionen::tun() */
    public static function vergeben(\PraxisherzModul $k, array $in, string $login, string $wer): array { throw new \InvalidArgumentException('Mehrere Termine auf einmal gehen hier nicht. Es wurde nichts vergeben.'); }

    /** Aktion „absagen“ mit dem Feld ab_hier: dieser und alle späteren, die dazugehören. @param array<string,mixed> $in @return array{0:string, 1:string} wie Aktionen::tun() */
    public static function absagen(\PraxisherzModul $k, int $id, array $in, string $login, string $wer): array { throw new \InvalidArgumentException('Zu diesem Termin gehören keine weiteren. Es wurde nichts abgesagt.'); }

    /** Verlegt oder verschoben: Die Zugehörigkeit zieht auf den neuen Termin um (in der Schreibsperre), beim Zurücknehmen auf den alten. */
    public static function umziehen(int $von, int $nach): void { }

    /** Nach dem Verlegen durch das Team: Passt der Abstand zu den anderen noch? @return list<string> Hinweise für die Meldung */
    public static function hinweise(int $id): array { return []; }

    /** „Rückgängig“ nach dem Vergeben mehrerer: alle oder keiner. @param list<int> $termine @param list<int> $nachrichten @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, array $termine, array $nachrichten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }
}
