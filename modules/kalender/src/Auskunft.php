<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen aus den echten Einstellungen (Format: docs/MODULE-TOML.md). Nie Patientendaten. */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $f = \kal_modul()->fristen();
        $mit = static fn(string $name, string $sql, array $w = [], ?int $bisher = null): array => $f->auskunft($name, $bisher, static fn(): array => self::posten($sql, $w));
        return ['fristen' => [
            $mit('termine', "SELECT t.tag, SUM(300 + LENGTH(COALESCE(t.daten, '')) + COALESCE((SELECT SUM(100 + LENGTH(COALESCE(v.inhalt, ''))) FROM verlauf v WHERE v.termin = t.id), 0)), COUNT(*) FROM termine t WHERE t.tag < ? GROUP BY t.tag", [Zeit::heute()], Pflege::bisher()),
            $mit('online_kennungen', 'SELECT MAX(zeit), 200 * COUNT(*), COUNT(*) FROM online_eingang GROUP BY zeit / 86400'),
            ...(Zaehler::an() ? [$mit('zaehler', "SELECT tag, 200 * COUNT(*), COUNT(*) FROM zaehler WHERE was <> 'termin' GROUP BY tag")] : []),
            $mit('warteliste', "SELECT beendet, 300 + LENGTH(COALESCE(daten, '')) FROM warteliste WHERE stand IN ('fertig', 'weg')"),
            $mit('sperren', 'SELECT COALESCE(aufgehoben, bis), 300 + LENGTH(begruendung) FROM sperren WHERE aufgehoben IS NOT NULL OR bis < ?', [Zeit::heute()]),
            $mit('anruf_ja', 'SELECT zeit, 200 FROM anruf_ja'),
            $mit('wochenzahlen', 'SELECT montag, 100 * COUNT(*), COUNT(*) FROM wochen GROUP BY montag'),
            $mit('terminlinks', 'SELECT geaendert, 400 FROM terminlinks WHERE stand NOT IN ' . Terminlink::OFFEN),
            $mit('einladungen', 'SELECT bogen_zeit, 300 FROM einladungen WHERE bogen_zeit > 0'),
            $mit('ausfaelle', 'SELECT bis, 300 FROM ausfaelle WHERE bis > 0 AND bis < CAST(? AS INTEGER)', [Zeit::jetzt()]),
            ['was' => 'Terminarten, Zeiten und Anlässe (ohne Patienten)', 'nach' => '', 'link' => '']], 'ki' => [self::ki()], 'mails' => []];
    }

    /** Für den Platzbedarf: [Zeit, Bytes, Anzahl] je Zeile. Ein Tag zählt bis zu seinem Ende, weil erst danach die Tage der Löschfrist voll sind. @return list<array{0:int, 1:int, 2:int}> */
    private static function posten(string $sql, array $w): array {
        return array_map(static function (array $z): array {
            [$zeit, $bytes, $n] = array_values($z) + [2 => 1];
            return [is_string($zeit) && str_contains($zeit, '-') ? (int)Zeit::punkt($zeit, 1440) - 1 : (int)$zeit, (int)$bytes, (int)$n];
        }, Speicher::zeilen($sql, $w));
    }

    /** KI-Suche nach dem Anlass (Vorgabe aus); „an“ heißt: Sie darf gerade wirklich fragen. */
    private static function ki(): array {
        $k = \kal_modul(); $id = AnlassKi::einstellung()['anbieter'];
        $a = $id !== '' ? $k->kiAnbieterMit($id) : null; $an = AnlassKi::anbieter($k) !== null;
        return ['aufgabe' => 'Anlass zu einem Stichwort finden (ohne Angaben zum Patienten)', 'anbieter' => (string)($a['name'] ?? ''), 'modell' => $a ? \PraxisherzModul::kiModell('', $a, 'kurz') : '', 'extern' => $a ? (bool)$a['extern'] : null,
            'an' => $an, 'grund' => match (true) { $id === '' || $an => '', !$a => 'Der Anbieter ist in der Basis entfernt.', !$a['bereit'] => 'Der Anbieter ist nicht bereit.', default => 'Die Zustimmung zum externen Anbieter fehlt.' }, 'link' => '/kalender/einstellungen#anlass-ki'];
    }
}
