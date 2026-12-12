<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/** PDF-Dokumente der Personalakte; Dateien unter <daten>/dokumente/<sha256>.pdf (nur für das Modul lesbar). */
final class Dokumente {
    public const KATEGORIEN = ['vertrag' => 'Arbeitsvertrag und Nachträge', 'zeugnis' => 'Zeugnisse und Abschlüsse', 'zertifikat' => 'Zertifikate und Fortbildungen', 'rechnung' => 'Rechnungen und Belege', 'nachweis' => 'Pflichtnachweise',
        'erklaerung' => 'Erklärungen (Schweigepflicht, Datenschutz)', 'abmahnung' => 'Abmahnung und Schriftverkehr', 'sonst' => 'Sonstiges'];
    /** Gesprächsprotokolle: eigene Art, nur für das Recht „gespraeche“ sichtbar; nicht in der Auswahl beim Ablegen. */
    public const GESPRAECH = 'gespraech';
    public const KATEGORIEN_ALLE = self::KATEGORIEN + [self::GESPRAECH => 'Gesprächsprotokolle'];
    public const MAX = 7 * 1024 * 1024;
    public const JE_PERSON = 100;

    private static function pdo(): \PDO { return Speicher::pdo(); }
    public static function ordner(): string { return Speicher::$data . '/dokumente'; }

    /**
     * Dokumente einer Person; bei Bezug zu einem Fortbildungseintrag mit `nachweis_name` und `nachweis_datum`. Gesprächsprotokolle und PDFs noch
     * nicht bestätigter Meldungen fehlen (die Protokolle nur mit $gespraeche = Recht „gespraeche“).
     */
    public static function liste(int $mitarbeiter, bool $gespraeche = false): array {
        $st = self::pdo()->prepare('SELECT d.id, d.kategorie, d.titel, d.groesse, d.name, d.zeit, d.nachweis, d.gespraech, a.name AS nachweis_name, n.datum AS nachweis_datum FROM dokumente d '
            . 'LEFT JOIN nachweise n ON n.id = d.nachweis LEFT JOIN arten a ON a.id = n.art WHERE d.mitarbeiter = ? AND d.meldung = 0' . ($gespraeche ? '' : ' AND d.kategorie <> ' . self::pdo()->quote(self::GESPRAECH)) . ' ORDER BY d.kategorie, d.zeit DESC, d.id DESC');
        $st->execute([$mitarbeiter]);
        return $st->fetchAll();
    }

    /** Protokolle je Gespräch einer Person: gespraeche.id → Liste. */
    public static function fuerGespraeche(int $mitarbeiter): array {
        $st = self::pdo()->prepare('SELECT id, kategorie, titel, groesse, gespraech FROM dokumente WHERE mitarbeiter = ? AND gespraech > 0 ORDER BY zeit, id');
        $st->execute([$mitarbeiter]);
        $out = [];
        foreach ($st->fetchAll() as $d) $out[(int)$d['gespraech']][] = $d;
        return $out;
    }

    /** PDFs je offener Fortbildungsmeldung einer Person: meldung → Liste. */
    public static function fuerMeldungen(int $mitarbeiter): array {
        $st = self::pdo()->prepare('SELECT id, kategorie, titel, groesse, meldung FROM dokumente WHERE mitarbeiter = ? AND meldung > 0 ORDER BY zeit, id');
        $st->execute([$mitarbeiter]);
        $out = [];
        foreach ($st->fetchAll() as $d) $out[(int)$d['meldung']][] = $d;
        return $out;
    }

    /** Meldung bestätigt: ihre PDFs gehören jetzt zum Eintrag. */
    public static function meldungUebernehmen(int $meldung, int $nachweis): void {
        self::pdo()->prepare('UPDATE dokumente SET nachweis = ?, meldung = 0 WHERE meldung = ?')->execute([$nachweis, $meldung]);
    }

    /** Meldung abgelehnt oder zurückgezogen: ihre PDFs werden gelöscht. */
    public static function meldungLoeschen(int $meldung): void {
        $st = self::pdo()->prepare('SELECT id FROM dokumente WHERE meldung = ?');
        $st->execute([$meldung]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $id) self::loeschen((int)$id);
    }

    /** Ein Gespräch wurde gelöscht: seine Protokolle bleiben unter den Gesprächsprotokollen, nur ohne Bezug. */
    public static function loesenGespraech(int $gespraech): void {
        self::pdo()->prepare('UPDATE dokumente SET gespraech = 0 WHERE gespraech = ?')->execute([$gespraech]);
    }

    /** Dokumente je Fortbildungseintrag einer Person: nachweise.id → Liste. */
    public static function fuerNachweise(int $mitarbeiter): array {
        $st = self::pdo()->prepare('SELECT id, kategorie, titel, groesse, nachweis FROM dokumente WHERE mitarbeiter = ? AND nachweis > 0 ORDER BY zeit, id');
        $st->execute([$mitarbeiter]);
        $out = [];
        foreach ($st->fetchAll() as $d) $out[(int)$d['nachweis']][] = $d;
        return $out;
    }

    /** Ein Fortbildungseintrag wurde gelöscht: seine Dokumente bleiben, nur ohne Bezug. */
    public static function loesen(int $nachweis): void {
        self::pdo()->prepare('UPDATE dokumente SET nachweis = 0 WHERE nachweis = ?')->execute([$nachweis]);
    }

    /**
     * $nachweis > 0: das PDF gehört zu diesem Fortbildungseintrag derselben Person (Zertifikat, Rechnung). $gespraech > 0: Protokoll zu diesem
     * Gespräch (Art wird „Gesprächsprotokolle“). $meldung > 0: Beleg zu einer noch nicht bestätigten Fortbildungsmeldung der Person.
     */
    public static function speichern(int $mitarbeiter, string $kategorie, mixed $titel, string $inhalt, array $wer, int $nachweis = 0, int $gespraech = 0, int $meldung = 0): int {
        if (!Personal::mitarbeiter($mitarbeiter)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        if ($gespraech > 0) {
            $g = Gespraeche::gespraech($gespraech);
            if (!$g || (int)$g['mitarbeiter'] !== $mitarbeiter) throw new InvalidArgumentException('Dieses Gespräch gibt es nicht mehr.');
            $kategorie = self::GESPRAECH;
        } elseif ($meldung > 0) {
            $g = Nachweise::meldung($meldung);
            if (!$g || $g['mitarbeiter'] !== $mitarbeiter || $g['status'] !== 'offen') throw new InvalidArgumentException('Diese Meldung gibt es nicht mehr.');
            if (!isset(self::KATEGORIEN[$kategorie])) $kategorie = 'zertifikat';
        }
        if (!isset(self::KATEGORIEN_ALLE[$kategorie]) || ($kategorie === self::GESPRAECH && $gespraech === 0)) throw new InvalidArgumentException('Bitte die Art des Dokuments wählen.');
        $n = $nachweis > 0 ? Nachweise::eintrag($nachweis) : null;
        if ($nachweis > 0 && (!$n || (int)$n['mitarbeiter'] !== $mitarbeiter)) throw new InvalidArgumentException('Diesen Fortbildungseintrag gibt es nicht mehr.');
        $titel = Personal::zeile(preg_replace('/\.pdf$/i', '', is_string($titel) ? basename(str_replace('\\', '/', $titel)) : ''), 'Titel des Dokuments', 100);
        if ($inhalt === '') throw new InvalidArgumentException('Die Datei ist leer.');
        if (strlen($inhalt) > self::MAX) throw new InvalidArgumentException('Die Datei ist zu groß (höchstens 7 MB).');
        if (!str_starts_with($inhalt, '%PDF-')) throw new InvalidArgumentException('Nur PDF-Dateien. Andere Dokumente bitte zuerst als PDF speichern.');
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM dokumente WHERE mitarbeiter = ?');
        $st->execute([$mitarbeiter]);
        if ((int)$st->fetchColumn() >= self::JE_PERSON) throw new InvalidArgumentException('Höchstens ' . self::JE_PERSON . ' Dokumente je Person.');
        $dir = self::ordner();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Ablage nicht anlegbar.');
        $datei = hash('sha256', $inhalt) . '.pdf';
        if (file_put_contents($dir . '/' . $datei, $inhalt, LOCK_EX) !== strlen($inhalt)) throw new \RuntimeException('Datei nicht speicherbar.');
        @chmod($dir . '/' . $datei, 0600);
        self::pdo()->prepare('INSERT INTO dokumente (mitarbeiter, kategorie, titel, datei, groesse, login, name, zeit, nachweis, gespraech, meldung) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$mitarbeiter, $kategorie, $titel, $datei, strlen($inhalt), (string)$wer['login'], (string)$wer['name'], time(), $n ? (int)$n['id'] : 0, $gespraech, $meldung]);
        $id = (int)self::pdo()->lastInsertId();
        Personal::merken($mitarbeiter, $wer, ($gespraech > 0 ? 'Gesprächsprotokoll' : 'Dokument') . ' „' . $titel . '“ abgelegt' . ($n ? ' (zu ' . $n['art_name'] . ' vom ' . Personal::d((string)$n['datum']) . ')' : ($meldung > 0 ? ' (zu einer gemeldeten Fortbildung)' : '')));
        return $id;
    }

    /** Titel und Art eines Dokuments ändern (die Datei bleibt). Liefert die Akte (Mitarbeiter-ID). */
    /**
     * Titel, Art und Bezug zu einem Fortbildungseintrag ändern. $nachweis null = Bezug lassen, 0 = Bezug entfernen, sonst Eintrag derselben Person.
     * @return int Mitarbeiter
     */
    public static function aendern(int $id, mixed $titel, mixed $kategorie, array $wer, ?int $nachweis = null): int {
        $st = self::pdo()->prepare('SELECT titel, kategorie, mitarbeiter, nachweis FROM dokumente WHERE id = ?');
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d) throw new InvalidArgumentException('Dieses Dokument gibt es nicht mehr.');
        if ($d['kategorie'] === self::GESPRAECH) throw new InvalidArgumentException('Gesprächsprotokolle lassen sich nicht umbenennen oder verschieben.');
        if (!is_string($kategorie) || !isset(self::KATEGORIEN[$kategorie])) throw new InvalidArgumentException('Bitte die Art des Dokuments wählen.');
        $titel = Personal::zeile($titel, 'Titel des Dokuments', 100);
        $nachweis ??= (int)$d['nachweis'];
        $eintrag = null;
        if ($nachweis > 0) {
            $eintrag = Nachweise::eintrag($nachweis);
            if (!$eintrag || (int)$eintrag['mitarbeiter'] !== (int)$d['mitarbeiter']) throw new InvalidArgumentException('Diesen Fortbildungseintrag gibt es nicht mehr.');
        }
        if ($titel === $d['titel'] && $kategorie === $d['kategorie'] && $nachweis === (int)$d['nachweis']) return (int)$d['mitarbeiter'];
        self::pdo()->prepare('UPDATE dokumente SET titel = ?, kategorie = ?, nachweis = ? WHERE id = ?')->execute([$titel, $kategorie, $nachweis, $id]);
        $was = [];
        if ($titel !== $d['titel']) $was[] = 'umbenannt in „' . $titel . '“';
        if ($kategorie !== $d['kategorie']) $was[] = 'verschoben nach „' . self::KATEGORIEN[$kategorie] . '“';
        if ($nachweis !== (int)$d['nachweis']) $was[] = $eintrag ? 'zugeordnet zu ' . $eintrag['art_name'] . ' vom ' . Personal::d((string)$eintrag['datum']) : 'vom Fortbildungseintrag gelöst';
        Personal::merken((int)$d['mitarbeiter'], $wer, 'Dokument „' . $d['titel'] . '“ ' . implode(' und ', $was));
        return (int)$d['mitarbeiter'];
    }

    /** @return array{titel:string,pfad:string,mitarbeiter:int,nachweis:int,gespraech:int,meldung:int,kategorie:string}|null */
    public static function dokument(int $id): ?array {
        $st = self::pdo()->prepare('SELECT titel, datei, mitarbeiter, nachweis, gespraech, meldung, kategorie FROM dokumente WHERE id = ?');
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d || !preg_match('/^[0-9a-f]{64}\.pdf$/D', (string)$d['datei']) || !is_file(self::ordner() . '/' . $d['datei'])) return null;
        return ['titel' => (string)$d['titel'], 'pfad' => self::ordner() . '/' . $d['datei'], 'mitarbeiter' => (int)$d['mitarbeiter'], 'nachweis' => (int)$d['nachweis'], 'gespraech' => (int)$d['gespraech'], 'meldung' => (int)$d['meldung'], 'kategorie' => (string)$d['kategorie']];
    }

    /** Löscht den Eintrag; die Datei nur, wenn kein anderer Eintrag sie nutzt (gleicher Inhalt = gleiche Datei). */
    public static function loeschen(int $id, ?array $wer = null): int {
        $st = self::pdo()->prepare('SELECT titel, datei, mitarbeiter FROM dokumente WHERE id = ?');
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d) throw new InvalidArgumentException('Dieses Dokument gibt es nicht mehr.');
        self::pdo()->prepare('DELETE FROM dokumente WHERE id = ?')->execute([$id]);
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM dokumente WHERE datei = ?');
        $st->execute([$d['datei']]);
        if ((int)$st->fetchColumn() === 0 && preg_match('/^[0-9a-f]{64}\.pdf$/D', (string)$d['datei'])) @unlink(self::ordner() . '/' . $d['datei']);
        if ($wer) Personal::merken((int)$d['mitarbeiter'], $wer, 'Dokument „' . $d['titel'] . '“ gelöscht');
        return (int)$d['mitarbeiter'];
    }
}
