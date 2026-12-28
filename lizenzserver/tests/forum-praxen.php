<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

/** Nachbau der freigeschalteten Praxen für Tests: liest eine JSON-Datei [{nr, praxis, email, seit}]. Fehlt sie, wirft er wie eine gestörte Datenbank. */
final class PraxenNachbau implements Praxen {
    public function __construct(private string $datei) {}

    public function aktive(): array {
        if (!is_file($this->datei)) throw new \RuntimeException('Nachbau: nicht lesbar');
        return json_decode((string)file_get_contents($this->datei), true, 8, JSON_THROW_ON_ERROR);
    }

    public function aktiv(int $nr): ?array {
        foreach ($this->aktive() as $p) if ($p['nr'] === $nr) return $p;
        return null;
    }
}
