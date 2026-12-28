<?php
declare(strict_types=1);
// Frühere Quartale mit den Beträgen von damals, 0000 einmal je Patient und Quartal, nichts doppelt: rechnet mit den echten Beträgen der Verträge nach. Der Test liegt deshalb bei den Zusatzinhalten (.tests/auswertung/umsatz.php).
require __DIR__ . '/hilfe.php';
require zusatztest('Auswertung, Umsatz', __FILE__);
