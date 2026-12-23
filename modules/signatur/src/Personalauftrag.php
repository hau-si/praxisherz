<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Erklärung für Team und Praktikum (Datenschutz, Schweigepflicht) am Pad, ausgelöst im Modul Personal.
 * Austauschordner personal_signatur (Format in docs/MODUL-SCHNITTSTELLE.md):
 *  - Personal legt auftrag/<16 Hex>.json ab {format 1, kennung, name, vorname, nachname, zeit} und öffnet /signatur/?personal=<kennung>.
 *  - Signatur legt daraus einen Vorgang mit der ersten aktiven Vorlage der Art „team“ an (quelle „personal“, Verweis = Kennung).
 *  - Nach der Unterschrift schreibt die Ablage fertig/<kennung>.pdf und danach fertig/<kennung>.json {format 1, kennung, titel, zeit};
 *    Personal legt das PDF in der Akte ab. Nie in T2med.
 */
final class Personalauftrag {
    public static string $austausch = '/var/spool/praxisherz/austausch/personal_signatur';
    /** Aufträge, die niemand geöffnet hat, verfallen nach dieser Zeit (Sekunden). */
    public const FRIST = 3600;

    public static function da(): bool { return @is_dir(self::$austausch); }

    /** Vorlage für Erklärungen des Teams: erste aktive der Art „team“ (0 = keine). */
    public static function vorlage(): int {
        foreach (Seite::vorlagen(true) as $v) if ($v['art'] === 'team') return (int)$v['id'];
        return 0;
    }

    /**
     * Auftrag mit dieser Kennung einlösen: Vorgang anlegen und gleich ans Pad geben ($pad = Pad des Arbeitsplatzes, 0 = das erste aktive).
     * @return array{int,string} Vorgang und Meldung für die Seite
     */
    public static function einloesen(string $kennung, string $benutzer, array $praxis, ?int $jetzt = null, int $pad = 0): array {
        $jetzt ??= time();
        if (!preg_match('/^[0-9a-f]{16}$/D', $kennung)) throw new \InvalidArgumentException('Ungültiger Auftrag aus dem Modul Personal.');
        $datei = self::$austausch . '/auftrag/' . $kennung . '.json';
        if (!@is_file($datei) || is_link($datei) || filesize($datei) > 4096) throw new \InvalidArgumentException('Diesen Auftrag gibt es nicht (mehr). Bitte im Modul Personal erneut auf „Am Pad unterschreiben“ klicken.');
        $d = json_decode((string)file_get_contents($datei), true);
        @unlink($datei);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['kennung'] ?? '') !== $kennung || !is_int($d['zeit'] ?? null)) throw new \InvalidArgumentException('Der Auftrag aus dem Modul Personal ist unlesbar.');
        if ($d['zeit'] < $jetzt - self::FRIST) throw new \InvalidArgumentException('Der Auftrag ist abgelaufen. Bitte im Modul Personal erneut auf „Am Pad unterschreiben“ klicken.');
        $vorlage = self::vorlage();
        if ($vorlage === 0) throw new \InvalidArgumentException('Es gibt keine eingeschaltete Vorlage der Art „' . Seite::ARTEN['team'] . '“. Bitte im Editor eine anlegen oder einschalten.');
        $txt = static fn(string $f): string => is_string($d[$f] ?? null) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $d[$f])), 0, 80) : '';
        $name = $txt('name');
        if ($name === '') throw new \InvalidArgumentException('Im Auftrag fehlt der Name.');
        $id = Seite::vorgangAnlegen(['vorlage_id' => $vorlage, 'patient' => $name, 'vorname' => $txt('vorname'), 'nachname' => $txt('nachname'),
            'pad_id' => $pad > 0 ? $pad : (int)(Seite::pads(true)[0]['id'] ?? 0)], $benutzer, $praxis, '', $jetzt);
        Speicher::pdo()->prepare('UPDATE vorgaenge SET quelle = "personal", quelle_ref = ? WHERE id = ?')->execute([$kennung, $id]);
        return [$id, Seite::gleichAnsPad($id)];
    }

    /** Unterschriebenes PDF an Personal (die JSON-Datei zuletzt: Sie ist das Zeichen für Personal). */
    public static function abgeben(array $v, string $pdf, int $jetzt): bool {
        if (!self::da() || !preg_match('/^[0-9a-f]{16}$/D', (string)$v['quelle_ref'])) return false;
        $ordner = self::$austausch . '/fertig';
        if (!is_dir($ordner) && !@mkdir($ordner, 0770)) return false;
        @chmod($ordner, 0770);
        $k = (string)$v['quelle_ref'];
        self::schreiben("$ordner/$k.pdf", $pdf);
        self::schreiben("$ordner/$k.json", json_encode(['format' => 1, 'kennung' => $k, 'titel' => mb_substr((string)$v['titel'], 0, 100),
            'zeit' => (int)$v['unterschrieben'] ?: $jetzt], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return true;
    }

    /** Liegengebliebene Aufträge (nie geöffnet) entfernen. */
    public static function aufraeumen(?int $jetzt = null): void {
        $grenze = ($jetzt ?? time()) - self::FRIST;
        foreach (glob(self::$austausch . '/auftrag/*.json') ?: [] as $f) if (@filemtime($f) < $grenze) @unlink($f);
    }

    private static function schreiben(string $ziel, string $inhalt): void {
        $tmp = dirname($ziel) . '/.' . basename($ziel) . '.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
        chmod($tmp, 0660);
        if (!rename($tmp, $ziel)) { @unlink($tmp); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
    }
}
