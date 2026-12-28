<?php
// Regelpakete, die nicht im Repository liegen (HZV-Verträge, KV Bayern): Die Vorschau nimmt den Ordner aus PRAXISHERZ_ZUSATZ, sonst die kleinen erfundenen Beispiele.
// Ganz ohne: PRAXISHERZ_REGELPAKETE_BESTAND=/keine. Vor modules/auswertung/src/bootstrap.php einbinden.
if ((string)getenv('PRAXISHERZ_REGELPAKETE_BESTAND') === '') {
    $zusatzOrdner = rtrim((string)getenv('PRAXISHERZ_ZUSATZ'), '/');
    putenv('PRAXISHERZ_REGELPAKETE_BESTAND=' . ($zusatzOrdner !== '' && is_dir("$zusatzOrdner/pakete") ? (string)realpath("$zusatzOrdner/pakete") : dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel/pakete'));
}
