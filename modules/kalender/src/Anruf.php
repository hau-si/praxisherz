<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Telefontermin „Die Praxis ruft an“ (terminarten.anruf). Hier stehen Nummer und Wortlaut dafür; '' oder [] = wie bei jedem anderen Termin. Was davon auf den Seiten steht, sagt BuchungAnsicht.
 */
final class Anruf {
    /** @param array<string,mixed> $a Terminart oder Termin (Termine::eins) */
    public static function istAnruf(array $a): bool { return !empty($a['anruf']); }

    /** Haken aus „Name, Dauer und Hinweise“ speichern (in der Schreibsperre von Terminarten::speichern); fehlt er in $in, bleibt alles. */
    public static function speichern(string $kennung, array $in): void { }

    /**
     * „Nummer für den Anruf“ beim Vergeben und Ändern prüfen; sie steht danach verschlüsselt am Termin (Termine::eins, rueckruf). Wirft InvalidArgumentException, wenn sie fehlt.
     * @param array<string,mixed> $in Felder des Formulars @return array{}|array{rueckruf:string} [] = kein Telefontermin oder Feld nicht mitgeschickt
     */
    public static function angabe(array $art, array $in): array { return []; }
}
