<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Freischaltungen;

/** Öffnet die Freischaltungen des Lizenzservers (Forum und Verwaltung). */
final class Praxenquelle {
    /** Tests lesen stattdessen eine Datei */
    private static function nachbau(): string { return getenv('LIZENZSERVER_TEST') ? (string)getenv('FORUM_PRAXEN') : ''; }

    public static function vorhanden(): bool { return self::nachbau() !== '' || class_exists(Freischaltungen::class); }

    public static function oeffnen(string $ordner, string $salz): Praxen {
        if (self::nachbau() !== '') {
            require_once dirname(__DIR__, 2) . '/tests/forum-praxen.php';
            return new PraxenNachbau(self::nachbau());
        }
        // Ohne vorhandene Datei nichts anlegen: „keine Praxis“ würde Zugänge beenden und Löschfristen starten
        if (!self::vorhanden() || !is_file($ordner . '/lizenzen.sqlite')) throw new \RuntimeException('Freischaltungen fehlen');
        return new PraxenFreischaltung(new Freischaltungen($ordner . '/lizenzen.sqlite', $salz));
    }
}

/** Die freigeschalteten Praxen: mehr weiß das Forum über sie nicht. Scheitert das Lesen, muss es werfen und nie „keine“ melden. */
interface Praxen {
    /** @return list<array{nr:int,praxis:string,email:string,seit:int}> */
    public function aktive(): array;

    /** @return array{nr:int,praxis:string,email:string,seit:int}|null */
    public function aktiv(int $nr): ?array;
}

/** Hülle um die Freischaltungen des Lizenzservers. Eine ruhende Freischaltung (jährliche Bestätigung fehlt) gilt hier als beendet. */
final class PraxenFreischaltung implements Praxen {
    public function __construct(private Freischaltungen $f) {}

    public function aktive(): array { return array_values(array_filter($this->f->aktive(), fn(array $p): bool => !$this->ruht($p['nr']))); }

    public function aktiv(int $nr): ?array { return $this->ruht($nr) ? null : $this->f->aktiv($nr); }

    private function ruht(int $nr): bool {
        $z = $this->f->eine($nr);
        return $z !== null && Freischaltungen::ruht($z);
    }
}
