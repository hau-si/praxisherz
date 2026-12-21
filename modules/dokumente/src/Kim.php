<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Ausgang, Weg „kim“ (Wunsch des Nutzers 19.12.2026): ein Dokument als PDF per KIM senden – an eine KIM-Adresse aus dem Verzeichnis der
 * Praxis (feste Nummern) oder von Hand. Gesendet wird per SMTP an das KIM-Clientmodul des eingerichteten KIM-Postfachs (Post::kimSenden);
 * das Clientmodul signiert und verschlüsselt. Freie Nachricht mit Anhang, kein eArztbrief. Angaben in faxe.kim (JSON: an, name, betreff,
 * text, kennung = Message-ID). Betreff und Text sind Vorgaben ohne Patientendaten; was die Praxis dazuschreibt, geht verschlüsselt mit.
 * Nicht an einem echten Clientmodul geprüft.
 */
final class Kim {
    public const PDF_MAX = 10 * 1024 * 1024;       // die Nachricht darf 15 MB haben; Base64 macht die PDF um ein Drittel größer
    public const TEXT_MAX = 2000;

    public static function bereit(): bool { return Post::kimSendefach() !== null; }

    public static function adresse(string $roh): string {
        $a = strtolower(trim($roh));
        return preg_match('/^[a-z0-9._+-]{1,64}@[a-z0-9.-]{3,100}\.kim\.telematik$/D', $a) ? $a : '';
    }

    /** Angaben eines Eintrags: an, name, betreff, text, kennung. */
    public static function daten(array $f): array {
        $d = json_decode((string)($f['kim'] ?? ''), true);
        $d = is_array($d) ? $d : [];
        return ['an' => (string)($d['an'] ?? ''), 'name' => (string)($d['name'] ?? ''), 'betreff' => (string)($d['betreff'] ?? ''), 'text' => (string)($d['text'] ?? ''), 'kennung' => (string)($d['kennung'] ?? '')];
    }

    /** Empfänger mit KIM-Adresse aus dem Verzeichnis der Praxis: [[name, kim, symbol]]. */
    public static function empfaenger(): array {
        $o = [];
        foreach (Faxen::zentralWege() ?? [] as $w) {
            $a = self::adresse((string)($w['kim'] ?? ''));
            if ($a === '' || isset($o[$a])) continue;
            $o[$a] = ['name' => trim((string)$w['name'] . ((string)($w['bereich'] ?? '') !== '' ? ' · ' . $w['bereich'] : '')), 'kim' => $a, 'symbol' => (string)($w['symbol'] ?? '')];
        }
        return array_values($o);
    }

    public static function vorgabeBetreff(string $praxis): string { return 'Dokument' . ($praxis !== '' ? ' von ' . mb_substr($praxis, 0, 80) : ' aus der Praxis'); }
    public static function vorgabeText(string $praxis): string {
        return "Guten Tag,\n\nanbei erhalten Sie ein Dokument" . ($praxis !== '' ? " von $praxis" : '') . ".\n\nMit freundlichen Grüßen";
    }

    private static function entwurf(int $id): array {
        $f = Faxen::eins($id) ?? throw new \InvalidArgumentException('Entwurf nicht gefunden.');
        if ($f['status'] !== 'entwurf') throw new \InvalidArgumentException('Dieser Eintrag ist schon gesendet.');
        return $f;
    }

    private static function schreiben(int $id, array $felder): void {
        $felder['geaendert'] = time();
        Speicher::pdo()->prepare('UPDATE faxe SET ' . implode(', ', array_map(fn($f) => "$f = ?", array_keys($felder))) . ' WHERE id = ?')->execute([...array_values($felder), $id]);
    }

    private static function vermerk(array $f, string $wer, string $text): string {
        $v = Faxen::verlauf($f);
        $v[] = ['z' => time(), 'w' => mb_substr($wer, 0, 80), 't' => mb_substr($text, 0, 200)];
        return (string)json_encode(array_slice($v, -40), JSON_UNESCAPED_UNICODE);
    }

    /** Entwurf auf den Weg „kim“ stellen bzw. zurück (Patientenpost::wegSetzen ruft das für kim). */
    public static function wegSetzen(int $id, string $wer): void {
        $f = self::entwurf($id);
        if ($f['weg'] === 'kim') return;
        if (!self::bereit()) throw new \InvalidArgumentException('Zum Senden per KIM fehlen beim KIM-Postfach der SMTP-Port und der Mailserver für den Versand (Einrichtung → Verbindungen → KIM).');
        $d = self::daten($f);
        self::schreiben($id, ['weg' => 'kim', 'sofort' => 0, 'nummer' => '', 'name' => $d['name'] !== '' ? $d['name'] : $d['an'], 'verlauf' => self::vermerk($f, $wer, 'Weg: KIM')]);
    }

    /** Empfänger, Betreff und Text eines Entwurfs speichern. */
    public static function setzen(int $id, array $p, string $wer): void {
        $f = self::entwurf($id);
        if ($f['weg'] !== 'kim') throw new \InvalidArgumentException('Dieser Entwurf geht nicht per KIM.');
        $roh = trim((string)(is_scalar($p['an'] ?? null) ? $p['an'] : ''));
        $name = '';
        // Auswahl aus dem Verzeichnis: der Name steht für die Adresse
        foreach (self::empfaenger() as $e) if ($roh === $e['name'] || strtolower($roh) === $e['kim']) { $name = $e['name']; $roh = $e['kim']; break; }
        $an = self::adresse($roh);
        if ($roh !== '' && $an === '') throw new \InvalidArgumentException('Das ist keine KIM-Adresse (sie endet auf .kim.telematik). Empfänger aus dem Verzeichnis wählen oder die Adresse vollständig eintragen.');
        $zeile = fn(string $k, int $max) => mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)(is_scalar($p[$k] ?? null) ? $p[$k] : ''))), 0, $max);
        $text = mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', (string)(is_scalar($p['text'] ?? null) ? $p['text'] : '')))), 0, self::TEXT_MAX);
        $alt = self::daten($f);
        $d = ['an' => $an, 'name' => $name, 'betreff' => $zeile('betreff', 120), 'text' => $text, 'kennung' => ''];
        if ($d === $alt) return;
        self::schreiben($id, ['kim' => (string)json_encode($d, JSON_UNESCAPED_UNICODE), 'name' => $name !== '' ? $name : $an,
            'verlauf' => $an !== $alt['an'] ? self::vermerk($f, $wer, 'Empfänger gewählt') : (string)$f['verlauf']]);
    }

    /** Senden: sofort, über das Clientmodul. Fehler bleiben am Eintrag stehen (Status fehler) und lassen sich als Entwurf erneut senden. */
    public static function senden(int $id, \PraxisherzModul $k, array $wer, string $praxis = ''): void {
        $f = self::entwurf($id);
        if ($f['weg'] !== 'kim') throw new \InvalidArgumentException('Dieser Entwurf geht nicht per KIM.');
        $fach = Post::kimSendefach() ?? throw new \InvalidArgumentException('Zum Senden per KIM fehlen beim KIM-Postfach der SMTP-Port und der Mailserver für den Versand.');
        $d = self::daten($f);
        if ($d['an'] === '') throw new \InvalidArgumentException('Bitte einen Empfänger mit KIM-Adresse wählen.');
        $pdf = Faxen::pfad($f);
        if (!is_file($pdf)) throw new \InvalidArgumentException('Das Dokument ist nicht mehr gespeichert.');
        if ((int)filesize($pdf) > self::PDF_MAX) throw new \InvalidArgumentException('Das Dokument ist für KIM zu groß (' . round(filesize($pdf) / 1048576, 1) . ' MB, höchstens 10 MB).');
        $name = (string)($wer['name'] ?? '');
        $jetzt = time();
        try {
            $kennung = Post::kimSenden($fach, ['an' => $d['an'], 'betreff' => $d['betreff'] !== '' ? $d['betreff'] : self::vorgabeBetreff($praxis),
                'text' => $d['text'] !== '' ? $d['text'] : self::vorgabeText($praxis), 'datei' => $pdf, 'datei_name' => 'Dokument.pdf'], $k);
        } catch (\RuntimeException $e) {
            self::schreiben($id, ['status' => 'fehler', 'grund' => 'KIM', 'fehlertext' => mb_substr($e->getMessage(), 0, 300), 'auftrag_zeit' => $jetzt, 'fertig' => $jetzt, 'von' => mb_substr($name, 0, 80),
                'verlauf' => self::vermerk($f, $name, 'KIM: nicht gesendet')]);
            throw new \InvalidArgumentException($e->getMessage());
        }
        $d['kennung'] = mb_substr($kennung, 0, 200);
        self::schreiben($id, ['status' => 'gesendet', 'stand' => '', 'grund' => '', 'fehlertext' => '', 'auftrag_zeit' => $jetzt, 'fertig' => $jetzt, 'von' => mb_substr($name, 0, 80),
            'kim' => (string)json_encode($d, JSON_UNESCAPED_UNICODE), 'verlauf' => self::vermerk($f, $name, 'Per KIM an das Clientmodul übergeben')]);
    }

    /** Gescheiterten Versand zurück zu den Entwürfen. */
    public static function nochmal(int $id, string $wer): void {
        $f = Faxen::eins($id) ?? throw new \InvalidArgumentException('Eintrag nicht gefunden.');
        if ($f['weg'] !== 'kim' || $f['status'] !== 'fehler' || !is_file(Faxen::pfad($f))) throw new \InvalidArgumentException('Dieser Eintrag lässt sich nicht erneut senden.');
        self::schreiben($id, ['status' => 'entwurf', 'stand' => '', 'grund' => '', 'fehlertext' => '', 'verlauf' => self::vermerk($f, $wer, 'Zurück zu den Entwürfen')]);
    }
}
