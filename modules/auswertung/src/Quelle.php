<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Woher die Zahlen kommen: liefert geprüfte Summen oder wirft InvalidArgumentException mit einem Satz für die Praxis. Alles dahinter kennt nur Statistik. */
interface Quelle { public function statistik(): Statistik; }
