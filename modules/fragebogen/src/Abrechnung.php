<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Einwilligung in die Abrechnung über die privatärztliche Verrechnungsstelle (PVS), Wunsch des Nutzers 22.12.2026: Der Privatpatient willigt in Datenweitergabe
 * und Abrechnung ein und entbindet von der Schweigepflicht. Der Text gehört der Verrechnungsstelle der Praxis; er steht in ihrem Fragebogen und wird hier nie
 * verändert oder gekürzt. Ein „Ja“ zählt nur mit Unterschrift: Hängt eine eigene Unterschrift an der Frage („wenn“ auf diese Frage), dann genau diese, sonst die
 * des Bogens. Der Stand geht als einwilligung_abrechnung ins Verzeichnis (Zentral::wahl). Den Text bekommt auch die Signatur („Daten prüfen“ am Pad) über den
 * Austauschordner fragebogen_signatur (docs/MODUL-SCHNITTSTELLE.md). Nie an KI-Dienste, nie ins Protokoll.
 */
final class Abrechnung {
    /** Bedeutung am Baustein: bei „auswahl“ eine Liste je Antwort (ja | nein | ''), bei „janein“ true | false; fehlt sie dort, entscheidet der Wortlaut. */
    public const FELD = 'einwilligung_abrechnung';
    public const DATEI = 'abrechnung-fragebogen.json';
    private const NAME = '/\bPVS\b|Verrechnungsstelle/iu';
    /** Wörter einer Einwilligungserklärung: Hinweise damit gehören zum Text, auch wenn erst ein späterer die Verrechnungsstelle nennt. */
    private const ERKLAERUNG = '/willig|entbind|schweigepflicht|abtret|abgetreten/iu';

    // ---- Am Bogen ------------------------------------------------------------------------------------------------------------

    /** Fragt dieser Baustein nach der Abrechnung über die Verrechnungsstelle? (gleich in bausteine.js, abrechnung) */
    public static function zaehlt(array $b): bool {
        if (($b['typ'] ?? '') === 'auswahl') return is_array($b[self::FELD] ?? null) && in_array('ja', $b[self::FELD], true);
        if (($b['typ'] ?? '') !== 'janein') return false;
        if (is_bool($b[self::FELD] ?? null)) return $b[self::FELD];
        $t = (string)($b['frage'] ?? '');
        return preg_match(self::NAME, $t) === 1 && preg_match('/willige/iu', $t) === 1;
    }

    /** Bedeutung der Antworten: Antwort (ja/nein bzw. Nummer) → ja | nein. */
    public static function werte(array $b): array {
        if (!self::zaehlt($b)) return [];
        return $b['typ'] === 'janein' ? ['ja' => 'ja', 'nein' => 'nein'] : array_filter($b[self::FELD], static fn($x) => in_array($x, ['ja', 'nein'], true));
    }

    /** ja | nein | '' (keine Antwort oder ohne Bedeutung). */
    public static function antwort(array $b, mixed $w): string {
        return ($b['typ'] ?? '') === 'auswahl' ? (is_int($w) ? (string)(self::werte($b)[$w] ?? '') : '') : (is_string($w) ? (string)(self::werte($b)[$w] ?? '') : '');
    }

    /** Eigene Unterschriften zu dieser Frage: Sie erscheinen nur bei einer bestimmten Antwort darauf. @return list<array> */
    public static function eigene(array $bausteine, string $id): array {
        return array_values(array_filter($bausteine, static fn($b) => ($b['typ'] ?? '') === 'unterschrift' && ($b['wenn']['id'] ?? '') === $id));
    }

    /** Gehört diese Unterschrift allein zu einer solchen Frage? Dann belegt sie keine andere Einwilligung. */
    public static function nurDafuer(array $bausteine, array $unterschrift): bool {
        $id = (string)($unterschrift['wenn']['id'] ?? '');
        foreach ($id !== '' ? $bausteine : [] as $b) if (($b['id'] ?? '') === $id) return self::zaehlt($b);
        return false;
    }

    /**
     * Unterschrift des Bogens, die auch diese Frage deckt (ohne eigene Unterschrift dazu): nennt sie die Verrechnungsstelle, immer; sonst weder eine zum Datenschutz
     * noch eine, die an einer anderen Frage hängt (z. B. „Rechnung per E-Mail“). Dieselbe Bedingung wie die Frage selbst schadet nicht.
     */
    private static function deckt(array $bausteine, array $frage, array $u): bool {
        if (($u['typ'] ?? '') !== 'unterschrift' || self::nurDafuer($bausteine, $u)) return false;
        if (preg_match(self::NAME, (string)($u['frage'] ?? '')) === 1) return true;
        if (Boegen::zaehltDatenschutz($u)) return false;
        foreach (['wenn', 'und'] as $f) if (isset($u[$f]) && $u[$f] != ($frage['wenn'] ?? null) && $u[$f] != ($frage['und'] ?? null)) return false;
        return true;
    }

    /** Ist das „Ja“ auf diese Frage unterschrieben? */
    public static function unterschrieben(array $bausteine, array $antworten, string $id): bool {
        $frage = array_values(array_filter($bausteine, static fn($b) => ($b['id'] ?? '') === $id))[0] ?? [];
        foreach (self::eigene($bausteine, $id) ?: array_filter($bausteine, static fn($b) => self::deckt($bausteine, $frage, $b)) as $u) {
            $w = $antworten[$u['id'] ?? ''] ?? null;
            if (is_string($w) && Boegen::png($w) !== null) return true;
        }
        return false;
    }

    /** Alle Hinweise unmittelbar vor der Frage. @return list<array> */
    private static function davor(array $bausteine, string $id): array {
        $o = [];
        foreach ($bausteine as $b) {
            if (($b['id'] ?? '') === $id) break;
            if (($b['typ'] ?? '') === 'info') $o[] = $b; else $o = [];
        }
        return $o;
    }

    /**
     * Hinweise mit dem Einwilligungstext: die Info-Bausteine direkt vor der Frage, ab dem ersten, der die Verrechnungsstelle nennt oder schon zur Erklärung gehört
     * (Einwilligung, Entbindung, Abtretung); dahinter fällt nie einer weg. Nennt keiner die Verrechnungsstelle, ist es kein Einwilligungstext: leer. Trägt ein
     * Hinweis „zu“ = Kennung der Frage („Daten prüfen“), gelten genau diese. @return list<array>
     */
    public static function texte(array $bausteine, string $id): array {
        if ($zu = array_values(array_filter($bausteine, static fn($b) => ($b['typ'] ?? '') === 'info' && ($b['zu'] ?? '') === $id))) return $zu;
        $davor = self::davor($bausteine, $id);
        $wort = static fn(array $b): string => ($b['frage'] ?? '') . ' ' . ($b['text'] ?? '');
        if (!array_filter($davor, static fn($b) => preg_match(self::NAME, $wort($b)) === 1)) return [];
        foreach ($davor as $n => $b) if (preg_match(self::NAME, $wort($b)) === 1 || preg_match(self::ERKLAERUNG, $wort($b)) === 1) return array_slice($davor, $n);
        return [];
    }

    /** Stand aus einem ausgefüllten Bogen: ja (unterschrieben) | nein | ''. Nur Bestätigtes („Bekannt“) ist keine neue Erklärung. */
    public static function ausBogen(array $bogen, array $inhalt): string {
        $bausteine = is_array($bogen['bausteine'] ?? null) ? $bogen['bausteine'] : [];
        $antworten = is_array($inhalt['antworten'] ?? null) ? $inhalt['antworten'] : [];
        foreach ($bausteine as $b) {
            if (($x = self::antwort($b, $antworten[$b['id'] ?? ''] ?? null)) === '' || in_array($b['id'], is_array($inhalt['bestaetigt'] ?? null) ? $inhalt['bestaetigt'] : [], true)) continue;
            if ($x === 'nein' || self::unterschrieben($bausteine, $antworten, (string)$b['id'])) return $x;
        }
        return '';
    }

    /** Kennungen der Hinweise, die in den Nachweis (PDF) gehören: Text zu jeder Frage, die der Patient hier selbst mit „ja“ beantwortet hat. @return list<string> */
    public static function imNachweis(array $bogen, array $inhalt): array {
        $o = [];
        foreach ($bogen['bausteine'] ?? [] as $b) {
            if (self::antwort($b, $inhalt['antworten'][$b['id'] ?? ''] ?? null) !== 'ja' || in_array($b['id'], $inhalt['bestaetigt'] ?? [], true)) continue;
            // Ohne erkennbaren Einwilligungstext steht lieber alles im Nachweis, was unmittelbar vor der Frage stand
            foreach (self::texte($bogen['bausteine'], (string)$b['id']) ?: self::davor($bogen['bausteine'], (string)$b['id']) as $t) $o[] = (string)$t['id'];
        }
        return $o;
    }

    // ---- Text der Praxis für „Daten prüfen“ ------------------------------------------------------------------------------------

    /** Wozu der Patient bei „Daten prüfen“ Ja oder Nein sagt: die Frage; bei einer Auswahlfrage samt Wortlaut der zustimmenden Antwort. '' = nicht eindeutig (mehrere). */
    private static function jaSatz(array $b): string {
        $frage = trim((string)($b['frage'] ?? ''));
        if ($b['typ'] !== 'auswahl') return $frage;
        $ja = array_keys(self::werte($b), 'ja', true);
        if (count($ja) !== 1) return '';
        $t = trim((string)($b['optionen'][$ja[0]]['text'] ?? ''));
        if (preg_match('/^ja[.!]?$/iu', $t) === 1) return $frage;
        return $frage === '' ? $t : $frage . (preg_match('/[.:?!]$/u', $frage) === 1 ? ' ' : ': ') . $t;
    }

    /** Einwilligungstext eines Bogens (Zeile aus Boegen::alle|eins): titel, text, frage – wörtlich; null = keiner. */
    public static function text(?array $bogen): ?array {
        $alle = is_array($bogen['daten']['bausteine'] ?? null) ? $bogen['daten']['bausteine'] : [];
        foreach ($alle as $b) {
            if (!self::zaehlt($b) || !($t = self::texte($alle, (string)$b['id']))) continue;
            $text = [];
            foreach ($t as $n => $i) $text[] = ($n > 0 && trim((string)($i['frage'] ?? '')) !== '' ? trim((string)$i['frage']) . "\n\n" : '') . trim((string)($i['text'] ?? ''));
            $roh = ['titel' => trim((string)($t[0]['frage'] ?? '')) ?: 'Einwilligung', 'text' => trim(implode("\n\n", $text)), 'frage' => self::jaSatz($b)];
            if (class_exists('PraxisherzDaten') && method_exists('PraxisherzDaten', 'abrechnungText') && ($gut = \PraxisherzDaten::abrechnungText($roh))) return $gut;
        }
        return null;
    }

    /** Eingestellter Bogen: 0 = automatisch. */
    public static function wahl(): int { return max(0, (int)Speicher::wert('pvs_bogen', '0')); }

    public static function wahlSetzen(int $id): void {
        if ($id !== 0 && self::text(Boegen::eins($id)) === null) throw new \InvalidArgumentException('Dieser Fragebogen hat keinen Einwilligungstext für die Verrechnungsstelle.');
        Speicher::setzen('pvs_bogen', (string)max(0, $id));
    }

    /**
     * Bogen, aus dem der Text kommt, und der Text; ohne Text steht in „grund“, was fehlt. Automatisch: ein eingeschalteter Aufnahmebogen vor den anderen.
     * @return array{bogen:?array, text:?array, grund:string}
     */
    public static function quelle(): array {
        if (($id = self::wahl()) > 0) {
            $b = Boegen::eins($id);
            $grund = match (true) { !$b => 'Der gewählte Fragebogen ist gelöscht.', !$b['aktiv'] => 'Der gewählte Fragebogen „' . $b['titel'] . '“ ist ausgeschaltet.',
                default => 'Im gewählten Fragebogen „' . $b['titel'] . '“ fehlt der Einwilligungstext: ein Hinweis direkt vor der Frage, der die PVS oder Verrechnungsstelle nennt.' };
            $t = $b && $b['aktiv'] ? self::text($b) : null;
            return ['bogen' => $b, 'text' => $t, 'grund' => $t ? '' : $grund];
        }
        $beste = null; $aus = '';
        foreach (Boegen::alle() as $b) {
            if (($t = self::text($b)) === null) continue;
            if (!$b['aktiv']) { $aus = (string)$b['titel']; continue; }
            $rang = (preg_match('/aufnahme/iu', (string)$b['titel']) === 1 ? 2 : 0) + (Boegen::versicherung($b) === 'privat' ? 1 : 0);
            if ($beste === null || $rang > $beste[0]) $beste = [$rang, $b, $t];
        }
        if ($beste) return ['bogen' => $beste[1], 'text' => $beste[2], 'grund' => ''];
        return ['bogen' => null, 'text' => null, 'grund' => $aus !== '' ? 'Der Fragebogen „' . $aus . '“ hat einen passenden Text, ist aber ausgeschaltet.'
            : 'Kein Fragebogen hat eine Ja/Nein-Frage zur Verrechnungsstelle mit dem Einwilligungstext als Hinweis direkt davor, der die PVS oder Verrechnungsstelle nennt.'];
    }

    /** Text für die Signatur bereitstellen; schreibt nur bei einer Änderung, ohne Text verschwindet die Datei. */
    public static function bereitstellen(): void {
        if (!@is_dir(Pad::$austausch)) return;
        $datei = Pad::$austausch . '/' . self::DATEI;
        $t = self::quelle()['text'];
        if ($t === null) { if (@is_file($datei)) @unlink($datei); return; }
        $neu = (string)json_encode(['format' => 1] + $t, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $neu) !== strlen($neu)) { @unlink($tmp); return; }
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    // ---- Nachtrag ----------------------------------------------------------------------------------------------------------------

    /**
     * Noch gespeicherte, schon ausgefüllte Bögen einmal nachtragen (nach dem Update): nur geprüfte Patienten, die im Verzeichnis sicher zu finden sind. Die Meldung
     * trägt die Zeit des Ausfüllens; das Verzeichnis übernimmt sie nie über einen neueren Stand. @return int gemeldete Bögen
     */
    public static function nachtragen(\PraxisherzModul $k, int $max = 200): int {
        $v = class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null;
        if (!$v || !method_exists($v, 'sicher') || !isset($v::EINW_ARTEN['abrechnung']) || (method_exists($v, 'bereit') && !$v::bereit())) return 0;      // Basis noch nicht so weit: später
        $pdo = Speicher::pdo();
        $s = $pdo->prepare("SELECT id FROM einladungen WHERE pvs_offen = 1 AND status IN ('ausgefuellt', 'abgelegt') AND geb_ok = 1 AND vertretung = '' AND antworten <> '' ORDER BY ausgefuellt LIMIT ?");
        $s->bindValue(1, $max, \PDO::PARAM_INT);
        $s->execute();
        $n = 0;
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $e = Einladungen::eins((string)$id);
            if ($e && array_filter((array)($e['bogen']['bausteine'] ?? []), self::zaehlt(...))) {
                try { $inhalt = Einladungen::antworten($k, $e); } catch (\Throwable) { continue; }       // Schlüssel gerade nicht lesbar: beim nächsten Mal
                $stand = self::ausBogen($e['bogen'], $inhalt);
                $p = $stand !== '' && (int)$e['ausgefuellt'] > 0 ? Zentral::patient($e, $inhalt) : null;
                if ($p) {
                    try { $da = $v::sicher($p) !== null && !((string)$p['nummer'] === '' && $v::mehrdeutig($p)); } catch (\PDOException) { return $n; }
                    if ($da && !\PraxisherzPatienten::melden(['patient' => $p, 'wer' => 'Patient (Fragebogen)', self::FELD => $stand, 'zeit' => (int)$e['ausgefuellt']])) return $n;    // Meldeordner nicht erreichbar
                    if ($da) $n++;
                }
            }
            $pdo->prepare('UPDATE einladungen SET pvs_offen = 0 WHERE id = ?')->execute([$id]);
        }
        return $n;
    }
}
