<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminart für neue Patienten. Was sie dazu macht, ist allein die Eigenschaft terminarten.neu, nie der Name. Angelegt wird sie mit einem Klick, aber ausgeschaltet: Online geht sie erst, wenn Zeiten eingetragen
 * sind und jemand den Schalter setzt. Wer sie bucht, steht meist nicht im Verzeichnis; das ist kein Klärfall, und nach außen ändert es nie etwas.
 */
final class Erstvorstellung {
    public const DAUER = 30;
    private const NAME = 'Erstvorstellung';

    public static function fehlt(): bool { return !Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE neu = 1'); }

    /** Vorschlag für den Fragebogen: ein vorhandener Aufnahmebogen. */
    public static function bogen(): ?array {
        $l = Terminbogen::liste();
        foreach (['/^aufnahmebogen$/iu', '/^aufnahmebogen/iu', '/aufnahme/iu'] as $m) foreach ($l as $b) if (preg_match($m, $b['titel']) && !preg_match('/vertretung/iu', $b['titel'])) return $b;
        return null;
    }

    /** Anlegen; gibt es schon eine Terminart mit diesem Namen, bleibt sie, wie sie ist, und ist jetzt die für neue Patienten. @return array{0:string, 1:bool} Kennung, neu angelegt */
    public static function anlegen(\PraxisherzModul $k): array {
        if (!self::fehlt()) throw new \InvalidArgumentException('Eine Terminart für neue Patienten gibt es schon.');
        $da = Speicher::zeile('SELECT kennung, bogen FROM terminarten WHERE lower(name) = lower(?)', [self::NAME]);
        $art = $da ? (string)$da['kennung'] : Terminarten::speichern($k, '', ['name' => self::NAME, 'dauer' => (string)self::DAUER, 'farbe' => '3', 'symbol' => 'person', 'aktiv' => '1']);
        // Buchbar bis zum Vortag: Die Praxis soll den neuen Patienten vorher anlegen können
        if (!$da) Speicher::tun('UPDATE terminarten SET vorlauf_min = ?, vorlauf_tage = ?, online = 0, telefon = 0 WHERE kennung = ?', [OnlineArten::SPAETESTENS_VORGABE, OnlineArten::TAGE_VORGABE, $art]);
        Speicher::tun('UPDATE terminarten SET neu = 1 WHERE kennung = ?', [$art]);
        if (($da['bogen'] ?? null) === null && ($b = self::bogen())) self::bogenWaehlen($art, ['bogen' => (string)$b['id']]);
        return [$art, !$da];
    }

    /** Fragebogen der Terminart (bogen, '' = keiner) oder „geht von selbst mit“ (auto) speichern. @return string Meldung */
    public static function bogenWaehlen(string $art, array $in): string {
        $a = Terminarten::eine($art) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        if (array_key_exists('auto', $in)) {
            if ($a['bogen'] === null && !empty($in['auto'])) throw new \InvalidArgumentException('Bitte zuerst einen Fragebogen wählen.');
            Speicher::tun('UPDATE terminarten SET bogen_auto = CAST(? AS INTEGER) WHERE kennung = ?', [(int)!empty($in['auto']), $art]);
            return !empty($in['auto']) ? 'Der Fragebogen geht ab jetzt nach jeder Buchung von selbst mit.' : 'Der Fragebogen geht nur noch auf Klick hinaus.';
        }
        $w = is_scalar($in['bogen'] ?? null) ? (string)$in['bogen'] : '';
        if ($w === (string)$a['bogen']) return 'Gespeichert.';
        $b = $w === '' ? null : Terminbogen::liste()[(int)$w] ?? throw new \InvalidArgumentException('Diesen Fragebogen gibt es nicht mehr oder er ist ausgeschaltet.');
        Speicher::tun('UPDATE terminarten SET bogen = CAST(? AS INTEGER), bogen_titel = ?, bogen_auto = CASE WHEN CAST(? AS INTEGER) THEN bogen_auto ELSE 0 END WHERE kennung = ?', [$b['id'] ?? null, $b['titel'] ?? '', (int)($b !== null), $art]);
        return $b ? '„' . $b['titel'] . '“ gehört jetzt zu ' . $a['name'] . '.' : 'Kein Fragebogen mehr zu ' . $a['name'] . '.';
    }

    /** Was ist am Termin eines neuen Patienten zu tun? null = nichts. @param array<string,mixed> $t Termine::eins() @return array{text:string, zuordnen:bool, nummer:string}|null */
    public static function lage(array $t): ?array {
        if (!in_array($t['stand'], ['gebucht', 'vorgemerkt', 'da'], true) || !(int)(Terminarten::eine((string)$t['terminart'])['neu'] ?? 0) || $t['patient']['nachname'] === Angaben::OHNE_NAMEN || \PraxisherzPatienten::verzeichnis() === null) return null;
        $e = Kontakt::eintrag($t['patient']); $n = ltrim((string)($e['nummer'] ?? ''), '0');
        // Ohne Patientennummer steht er nur mit einer Angabe aus Praxisherz dort, zum Beispiel aus einem Fragebogen: In T2med fehlt er noch
        if ($n === '') return ['text' => 'Neuer Patient, bitte in T2med anlegen. Danach steht hier „Zuordnen“.', 'zuordnen' => false, 'nummer' => ''];
        return ['text' => 'Laut Verzeichnis schon Patient, Nr. ' . $n . '.', 'zuordnen' => $t['patient']['nummer'] === '' && $t['patient']['geburtsdatum'] !== '', 'nummer' => $n];
    }

    /** Klick auf „Zuordnen“: Der Termin gehört jetzt zu diesem Eintrag im Verzeichnis. $nummer = was der Knopf gezeigt hat; stimmt es nicht mehr, geschieht nichts. */
    public static function zuordnen(\PraxisherzModul $k, int $id, string $nummer, string $wer): void {
        $t = Termine::eins($k, $id); $l = $t ? self::lage($t) : null;
        if (!$l || !$l['zuordnen'] || $l['nummer'] !== $nummer) throw new \InvalidArgumentException('Das Verzeichnis hat sich inzwischen geändert. Bitte die Liste neu laden.');
        Speicher::schreiben(static fn() => Termine::zuordnen($k, $id, ['nummer' => $nummer] + $t['patient'], $wer));
    }
}
