<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Fehler;

/**
 * Themen und Beiträge: Liste, Suche, passende Themen, Schreiben, Ändern, Löschen, Lösung, Stimmen, Folgen, Melden, Moderation.
 * $wer ist immer das Konto aus Zugang::person(). Jede Methode prüft selbst, ob es das darf.
 */
final class Themen {
    /** Stimmen je Praxis und Wunsch */
    public const STIMMEN = 3;
    /** Kennung => [Name, kurz in der Liste] */
    public const BEREICHE = ['neuigkeiten' => ['Neuigkeiten', 'Neuigkeiten'], 'hilfe' => ['Hilfe', 'Hilfe'], 'fehler' => ['Fehler melden', 'Fehler'], 'wuensche' => ['Wünsche', 'Wünsche'], 'vorlagen' => ['Vorlagen tauschen', 'Vorlagen']];
    public const FILTER = ['ungelesen' => 'Ungelesen', 'offen' => 'Offen', 'eigene' => 'Meine'];
    /** Hier gibt es eine Lösung */
    public const FRAGEN = ['hilfe', 'fehler'];
    public const GRUENDE = ['patient' => 'Patientendaten', 'ton' => 'Ton oder Beleidigung', 'werbung' => 'Werbung', 'recht' => 'Rechte anderer verletzt', 'sonst' => 'Etwas anderes'];
    public const JE_SEITE = 30, BEITRAEGE = 50, TITEL_MAX = 120, TEXT_MAX = 10000, GRUND_MAX = 300;
    private const FUELL = ['als', 'auch', 'auf', 'aus', 'bei', 'bin', 'bis', 'das', 'den', 'der', 'des', 'die', 'ein', 'geht', 'hat', 'ich', 'ihr', 'ist', 'man', 'mit', 'neu', 'per', 'sie', 'und', 'uns', 'von', 'vor', 'war', 'was', 'wer', 'wir', 'zum', 'zur',
        'aber', 'alle', 'beim', 'bitte', 'dann', 'dass', 'dem', 'denn', 'diese', 'dieser', 'eine', 'einem', 'einen', 'einer', 'fuer', 'gibt', 'habe', 'haben', 'hallo', 'hilfe', 'immer', 'jemand', 'kann',
        'kein', 'keine', 'mehr', 'nach', 'nicht', 'noch', 'nur', 'oder', 'ohne', 'praxis', 'praxisherz', 'sein', 'seit', 'sich', 'sind', 'ueber', 'unter', 'vom', 'wann', 'warum', 'wenn', 'werden', 'wie', 'wird', 'wurde', 'zwei'];

    public function __construct(private Daten $d, private ?Boten $boten = null) {}

    public static function darfSchreiben(array $wer, string $bereich): bool { return $bereich !== 'neuigkeiten' || $wer['herausgeber']; }

    private static function hg(array $wer): void { if (!$wer['herausgeber']) throw new Fehler('Das kann nur der Herausgeber.', 403); }

    // ---- Lesen

    private static function muster(string $wort): string { return '%' . strtr($wort, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%'; }

    /** @return array{0:list<array>,1:bool} Themen und ob es weitere gibt */
    public function liste(array $wer, string $bereich, string $filter, string $suche, int $seite): array {
        $wo = [];
        $w = [(int)$wer['id'], (int)$wer['gelesen_ab']];
        if (isset(self::BEREICHE[$bereich])) { $wo[] = 't.bereich=?'; $w[] = $bereich; }
        if ($filter === 'ungelesen') $wo[] = 'neu=1';
        elseif ($filter === 'offen') $wo[] = "t.bereich IN ('hilfe','fehler') AND t.loesung=0 AND t.zu=0 AND t.such<>''";        // leer = die Frage selbst ist gelöscht
        elseif ($filter === 'eigene') { $wo[] = '(t.konto=? OR EXISTS (SELECT 1 FROM beitraege b WHERE b.thema=t.id AND b.konto=?))'; array_push($w, (int)$wer['id'], (int)$wer['id']); }
        foreach (array_slice(Text::woerter($suche), 0, 8) as $wort) {
            $wo[] = "(t.such LIKE ? ESCAPE '\\' OR EXISTS (SELECT 1 FROM beitraege b WHERE b.thema=t.id AND b.such LIKE ? ESCAPE '\\'))";
            array_push($w, self::muster($wort), self::muster($wort));
        }
        array_push($w, self::JE_SEITE + 1, max(0, $seite - 1) * self::JE_SEITE);
        $z = $this->d->alle('SELECT t.*, k.stand AS kstand, k.herausgeber AS khg, k.name AS kname, p.name AS praxis,
                (SELECT COUNT(*) FROM beitraege b WHERE b.thema=t.id) - 1 AS antworten, (SELECT COUNT(*) FROM stimmen s WHERE s.thema=t.id) AS stimmen,
                EXISTS (SELECT 1 FROM dateien d JOIN beitraege b ON b.id=d.beitrag WHERE b.thema=t.id) AS datei
            FROM (SELECT t.*, CASE WHEN t.letzter > MAX(COALESCE((SELECT bis FROM gelesen g WHERE g.thema=t.id AND g.konto=?), 0), ?) THEN 1 ELSE 0 END AS neu FROM themen t) t
            JOIN konten k ON k.id=t.konto LEFT JOIN praxen p ON p.nr=k.praxis' . ($wo ? ' WHERE ' . implode(' AND ', $wo) : '')
            . ' ORDER BY t.oben DESC, ' . ($bereich === 'wuensche' ? 'stimmen DESC, ' : '') . 't.letzte_zeit DESC, t.id DESC LIMIT ? OFFSET ?', ...$w);
        return [array_slice($z, 0, self::JE_SEITE), count($z) > self::JE_SEITE];
    }

    public function thema(int $id): ?array { return $this->d->eins('SELECT t.*, (SELECT MIN(id) FROM beitraege WHERE thema=t.id) AS erster, (SELECT COUNT(*) FROM beitraege WHERE thema=t.id) AS zahl FROM themen t WHERE t.id=?', $id); }

    public function beitrag(int $id): ?array { return $this->d->eins('SELECT b.*, t.titel, t.bereich, t.zu, (SELECT MIN(id) FROM beitraege WHERE thema=b.thema) AS erster FROM beitraege b JOIN themen t ON t.id=b.thema WHERE b.id=?', $id); }

    public function beitraege(int $thema, int $seite): array {
        return $this->d->alle('SELECT b.*, k.name, k.stand AS kstand, k.herausgeber, p.name AS praxis FROM beitraege b JOIN konten k ON k.id=b.konto LEFT JOIN praxen p ON p.nr=k.praxis WHERE b.thema=? ORDER BY b.id LIMIT ? OFFSET ?',
            $thema, self::BEITRAEGE, ($seite - 1) * self::BEITRAEGE);
    }

    public function seiteVon(int $thema, int $beitrag): int { return intdiv(max(0, $this->d->zahl('SELECT COUNT(*) FROM beitraege WHERE thema=? AND id<=?', $thema, $beitrag) - 1), self::BEITRAEGE) + 1; }

    /** Letzter gelesener Beitrag */
    public function gelesenBis(int $thema, array $wer): int { return max((int)$wer['gelesen_ab'], (int)($this->d->eins('SELECT bis FROM gelesen WHERE thema=? AND konto=?', $thema, (int)$wer['id'])['bis'] ?? 0)); }

    /** Erster ungelesener Beitrag von anderen, 0 = keiner */
    public function ersterNeue(int $thema, array $wer): int { return $this->d->zahl("SELECT COALESCE(MIN(id),0) FROM beitraege WHERE thema=? AND id>? AND konto<>? AND weg=''", $thema, $this->gelesenBis($thema, $wer), (int)$wer['id']); }

    /** Seite mit dem ersten ungelesenen Beitrag, sonst die letzte */
    public function neueSeite(int $thema, array $wer): int {
        $neu = (int)($this->d->eins('SELECT MIN(id) AS n FROM beitraege WHERE thema=? AND id>?', $thema, $this->gelesenBis($thema, $wer))['n'] ?? 0);
        return $this->seiteVon($thema, $neu ?: PHP_INT_MAX);
    }

    public function gelesen(int $thema, int $bis, int $konto): void {
        $this->d->tun('INSERT INTO gelesen (thema, konto, bis) VALUES (?,?,?) ON CONFLICT(thema, konto) DO UPDATE SET bis=MAX(bis, excluded.bis)', $thema, $konto, $bis);
        $this->d->tun('UPDATE folgen SET gemeldet=0 WHERE thema=? AND konto=? AND gemeldet=1 AND (SELECT letzter FROM themen WHERE id=folgen.thema)<=?', $thema, $konto, $bis);
    }

    public function allesGelesen(int $konto): void {
        $this->d->schreibend(function () use ($konto): void {
            $this->d->tun('UPDATE konten SET gelesen_ab=(SELECT COALESCE(MAX(id),0) FROM beitraege) WHERE id=?', $konto);
            $this->d->tun('DELETE FROM gelesen WHERE konto=?', $konto);
            $this->d->tun('UPDATE folgen SET gemeldet=0 WHERE konto=?', $konto);
        });
    }

    /** Themen, die zu Titel und Text passen: Wörter ab drei Buchstaben (drei nur als ganzes Wort: Fax, SMS, EBM), Titel zählt dreifach. @return list<array{nr:int,titel:string,geloest:bool,antworten:int}> */
    public function aehnlich(string $titel, string $text = ''): array {
        $woerter = [];
        foreach (Text::woerter($titel . ' ' . mb_substr($text, 0, 500)) as $x) {
            if (in_array($x, self::FUELL, true) || mb_strlen($x) < 3) continue;
            // Endungen weg, damit „druckt“ auch „drucken“ findet
            $woerter[mb_strlen($x) === 3 ? "*[^a-z0-9]{$x}[^a-z0-9]*" : '*' . mb_substr($x, 0, max(4, mb_strlen($x) - 2)) . '*'] = true;
        }
        $woerter = array_slice(array_keys($woerter), 0, 12);
        if (!$woerter) return [];
        // Punkte in der Abfrage, damit bei vielen Themen auch ein altes, genau passendes gewinnt
        $punkte = implode('+', array_fill(0, count($woerter), "3*((' '||t.such||' ') GLOB ?)+((' '||b.such||' ') GLOB ?)"));
        $w = [];
        foreach ($woerter as $x) array_push($w, $x, $x);
        $z = $this->d->alle("SELECT * FROM (SELECT t.id, t.titel, t.loesung>0 AS geloest, t.letzte_zeit, $punkte AS punkte, (SELECT COUNT(*) FROM beitraege x WHERE x.thema=t.id) - 1 AS antworten
            FROM themen t JOIN beitraege b ON b.id=(SELECT MIN(id) FROM beitraege WHERE thema=t.id) WHERE b.weg='') WHERE punkte>=2 ORDER BY punkte DESC, geloest DESC, letzte_zeit DESC LIMIT 5", ...$w);
        return array_map(static fn(array $t): array => ['nr' => (int)$t['id'], 'titel' => $t['titel'], 'geloest' => $t['geloest'] > 0, 'antworten' => (int)$t['antworten']], $z);
    }

    // ---- Schreiben

    public static function titelPruefen(string $titel): string {
        $titel = Text::zeile($titel);
        if (mb_strlen($titel) < 5 || mb_strlen($titel) > self::TITEL_MAX) throw new Fehler('Bitte einen Titel mit 5 bis ' . self::TITEL_MAX . ' Zeichen eintragen.');
        return $titel;
    }

    public static function textPruefen(string $text): string {
        $text = Text::sauber($text);
        if (mb_strlen($text) < 2) throw new Fehler('Bitte einen Text eintragen.');
        if (mb_strlen($text) > self::TEXT_MAX) throw new Fehler('Der Text ist zu lang (höchstens ' . number_format(self::TEXT_MAX, 0, ',', '.') . ' Zeichen).');
        return $text;
    }

    private function beitragAnlegen(int $thema, int $konto, string $text, bool $gelesen = true): int {
        $this->d->tun('INSERT INTO beitraege (thema, konto, text, such, zeit) VALUES (?,?,?,?,?)', $thema, $konto, $text, Text::norm($text), time());
        $id = $this->d->neu();
        $this->d->tun('UPDATE themen SET letzter=?, letzte_zeit=? WHERE id=?', $id, time(), $thema);
        if ($gelesen) $this->gelesen($thema, $id, $konto);
        return $id;
    }

    /** @param list<array> $dateien aus Dateien::pruefen @return int Nummer des Themas */
    public function anlegen(array $wer, string $bereich, string $titel, string $text, bool $folgen, array $dateien = []): int {
        if (!isset(self::BEREICHE[$bereich])) throw new Fehler('Bitte einen Bereich wählen.');
        if (!self::darfSchreiben($wer, $bereich)) throw new Fehler('Neuigkeiten schreibt nur der Herausgeber.', 403);
        $titel = self::titelPruefen($titel);
        $text = self::textPruefen($text);
        $konto = (int)$wer['id'];
        return $this->d->schreibend(function () use ($wer, $konto, $bereich, $titel, $text, $folgen, $dateien): int {
            $da = $this->d->eins('SELECT t.id, b.id AS beitrag FROM themen t JOIN beitraege b ON b.thema=t.id WHERE t.konto=? AND t.titel=? AND b.text=? AND t.zeit>? ORDER BY t.id DESC', $konto, $titel, $text, time() - 60);
            if ($da && (new Dateien($this->d))->gleich((int)$da['beitrag'], $dateien)) return (int)$da['id'];
            // Je Praxis zusätzlich: Wer sein Konto löscht und neu beginnt, bekommt keine neue Grenze
            if (!$this->d->versuch('thema:' . $konto, 10, 86400) || !$this->d->versuch('thema:p' . $wer['praxis'], 30, 86400)) throw new Fehler('Heute sind keine weiteren Themen möglich. Bitte morgen wieder.');
            $this->d->tun('INSERT INTO themen (bereich, titel, such, konto, zeit, letzte_zeit) VALUES (?,?,?,?,?,?)', $bereich, $titel, Text::norm($titel), $konto, time(), time());
            $id = $this->d->neu();
            (new Dateien($this->d))->anhaengen($wer, $this->beitragAnlegen($id, $konto, $text), $dateien);
            if ($folgen) $this->folgen($id, $konto, true);
            if ($bereich === 'neuigkeiten') foreach ($this->d->alle("SELECT id FROM konten WHERE news_mail=1 AND stand='aktiv' AND id<>?", $konto) as $k) $this->boten?->legen('neuigkeit', (int)$k['id'], ['thema' => $id]);
            return $id;
        });
    }

    /** @param list<array> $dateien aus Dateien::pruefen @return int Nummer des Beitrags */
    public function antworten(array $wer, int $thema, string $text, bool $folgen, array $dateien = []): int {
        $text = self::textPruefen($text);
        $konto = (int)$wer['id'];
        return $this->d->schreibend(function () use ($wer, $konto, $thema, $text, $folgen, $dateien): int {
            $t = $this->thema($thema) ?? throw new Fehler('Dieses Thema gibt es nicht mehr.', 404);
            if (!self::darfSchreiben($wer, $t['bereich'])) throw new Fehler('Neuigkeiten schreibt nur der Herausgeber.', 403);
            if ($t['zu'] && !$wer['herausgeber']) throw new Fehler('Dieses Thema ist geschlossen.');
            $da = $this->d->eins('SELECT id FROM beitraege WHERE thema=? AND konto=? AND text=? AND zeit>? ORDER BY id DESC', $thema, $konto, $text, time() - 60);
            if ($da && (new Dateien($this->d))->gleich((int)$da['id'], $dateien)) return (int)$da['id'];
            if (!$this->d->versuch('antwort:' . $konto, 30, 3600) || !$this->d->versuch('antwort:p' . $wer['praxis'], 120, 3600)) throw new Fehler('Gerade sind keine weiteren Antworten möglich. Bitte in einer Stunde wieder.');
            // Hat inzwischen jemand anderes geschrieben, bleibt das ungelesen
            $id = $this->beitragAnlegen($thema, $konto, $text, $this->ersterNeue($thema, $wer) === 0);
            (new Dateien($this->d))->anhaengen($wer, $id, $dateien);
            if ($folgen) $this->folgen($thema, $konto, true);
            foreach ($this->d->alle('SELECT konto FROM folgen WHERE thema=? AND konto<>? AND gemeldet=0', $thema, $konto) as $f) {
                $this->d->tun('UPDATE folgen SET gemeldet=1 WHERE thema=? AND konto=?', $thema, (int)$f['konto']);
                if (!$this->d->eins('SELECT 1 FROM konten WHERE id=? AND herausgeber=1', (int)$f['konto'])) $this->boten?->legen('antwort', (int)$f['konto'], ['thema' => $thema]);
            }
            return $id;
        });
    }

    /** Eigener, noch sichtbarer Beitrag */
    public function eigener(array $wer, int $beitrag): array {
        $b = $this->beitrag($beitrag);
        if (!$b || $b['konto'] !== $wer['id'] || $b['weg'] !== '') throw new Fehler('Diesen Beitrag können Sie nicht ändern.', 403);
        if ($b['zu'] && !$wer['herausgeber']) throw new Fehler('Dieses Thema ist geschlossen.');
        return $b;
    }

    /** $stand: Zeit der letzten Änderung, die beim Öffnen galt. $titel null = nur Text; $weg = Nummern der Dateien, die gehen sollen */
    public function aendern(array $wer, int $beitrag, ?string $titel, string $text, int $stand, array $dateien = [], array $weg = []): array {
        $b = $this->eigener($wer, $beitrag);
        $text = self::textPruefen($text);
        $titel = $b['id'] === $b['erster'] ? self::titelPruefen((string)$titel) : null;
        $n = 0;
        $this->d->schreibend(function () use ($wer, $b, $titel, $text, $stand, $dateien, $weg, &$n): void {
            if ($this->d->tun("UPDATE beitraege SET text=?, such=?, geaendert=MAX(?, geaendert+1) WHERE id=? AND geaendert=? AND weg=''", $text, Text::norm($text), time(), (int)$b['id'], $stand) === 0)
                throw new Fehler('Der Beitrag wurde inzwischen an anderer Stelle geändert. Ihr Text steht noch im Feld. Bitte kopieren Sie ihn und öffnen Sie den Beitrag neu.');
            if ($titel !== null) $this->d->tun('UPDATE themen SET titel=?, such=? WHERE id=?', $titel, Text::norm($titel), (int)$b['thema']);
            $n = (new Dateien($this->d))->weg((int)$b['id'], $weg);
            (new Dateien($this->d))->anhaengen($wer, (int)$b['id'], $dateien);
        });
        if ($n) $this->d->leeren();
        return $b;
    }

    /** @return bool true = das Thema gibt es noch */
    public function loeschen(array $wer, int $beitrag): bool {
        $b = $this->beitrag($beitrag);
        if (!$b || $b['konto'] !== $wer['id'] || $b['weg'] !== '') throw new Fehler('Diesen Beitrag können Sie nicht löschen.', 403);
        $this->leeren($beitrag, 'selbst');
        $this->d->leeren();
        return $this->thema((int)$b['thema']) !== null;
    }

    /** Text und Dateien wirklich entfernen. $art selbst | moderation. Eigene letzte Beiträge verschwinden ganz, sonst bleibt eine leere Zeile, damit das Gespräch verständlich bleibt. */
    public function leeren(int $beitrag, string $art, string $vermerk = ''): void {
        $this->d->schreibend(function () use ($beitrag, $art, $vermerk): void {
            $b = $this->beitrag($beitrag);
            if (!$b) return;
            $t = (int)$b['thema'];
            $erster = $b['id'] === $b['erster'];
            $letzter = (int)$this->thema($t)['letzter'];
            $this->d->tun('UPDATE themen SET loesung=0 WHERE id=? AND loesung=?', $t, $beitrag);
            $this->d->tun('DELETE FROM dateien WHERE beitrag=?', $beitrag);
            if ($erster && $letzter === $beitrag && $art === 'selbst') {
                $this->themaWeg($t);
                return;
            }
            if ($art === 'selbst' && $letzter === $beitrag) {
                $this->d->tun('DELETE FROM beitraege WHERE id=?', $beitrag);
                // Nur noch gelöschte Zeilen übrig: Das ganze Thema geht mit
                if (!$this->d->eins("SELECT 1 FROM beitraege WHERE thema=? AND weg<>'selbst'", $t)) {
                    $this->themaWeg($t);
                    return;
                }
                $v = $this->d->eins('SELECT id, zeit FROM beitraege WHERE thema=? ORDER BY id DESC LIMIT 1', $t);
                $this->d->tun('UPDATE themen SET letzter=?, letzte_zeit=? WHERE id=?', (int)$v['id'], (int)$v['zeit'], $t);
                return;
            }
            $this->d->tun("UPDATE beitraege SET text='', such='', weg=?, vermerk=? WHERE id=?", $art, $vermerk, $beitrag);
            if ($erster) $this->d->tun('UPDATE themen SET titel=?, such=? WHERE id=?', $art === 'selbst' ? 'Gelöschtes Thema' : 'Entferntes Thema', '', $t);
        });
    }

    private function themaWeg(int $t): void {
        $this->d->tun('DELETE FROM dateien WHERE beitrag IN (SELECT id FROM beitraege WHERE thema=?)', $t);
        foreach (['stimmen', 'folgen', 'gelesen', 'beitraege'] as $x) $this->d->tun("DELETE FROM $x WHERE thema=?", $t);
        $this->d->tun('DELETE FROM themen WHERE id=?', $t);
    }

    public function loesung(array $wer, int $beitrag): int {
        $b = $this->beitrag($beitrag);
        $t = $b ? $this->thema((int)$b['thema']) : null;
        if (!$t || ($t['konto'] !== $wer['id'] && !$wer['herausgeber']) || !in_array($t['bereich'], self::FRAGEN, true) || $b['id'] === $b['erster'] || $b['weg'] !== '') throw new Fehler('Das geht nur bei einer Antwort in Ihrem eigenen Thema.', 403);
        $this->d->tun('UPDATE themen SET loesung=CASE WHEN loesung=? THEN 0 ELSE ? END WHERE id=?', $beitrag, $beitrag, (int)$t['id']);
        return (int)$t['id'];
    }

    // ---- Stimmen (je Person, höchstens STIMMEN je Praxis und Thema) und Folgen

    /** @return array{0:int,1:bool,2:int} Zahl aller Stimmen, eigene Stimme dabei, Stimmen der eigenen Praxis */
    public function stimmen(int $thema, array $wer): array {
        return [$this->d->zahl('SELECT COUNT(*) FROM stimmen WHERE thema=?', $thema), $this->d->eins('SELECT 1 FROM stimmen WHERE thema=? AND konto=?', $thema, (int)$wer['id']) !== null,
            $this->d->zahl('SELECT COUNT(*) FROM stimmen WHERE thema=? AND praxis=?', $thema, (int)$wer['praxis'])];
    }

    public function stimme(array $wer, int $thema, bool $an): void {
        $t = $this->thema($thema);
        if (!$t || $t['bereich'] !== 'wuensche' || $wer['herausgeber']) throw new Fehler('Das geht nur bei Wünschen.', 403);
        $this->d->schreibend(function () use ($wer, $thema, $an): void {
            if (!$an) { $this->d->tun('DELETE FROM stimmen WHERE thema=? AND konto=?', $thema, (int)$wer['id']); return; }
            if ($this->d->eins('SELECT 1 FROM stimmen WHERE thema=? AND konto=?', $thema, (int)$wer['id'])) return;
            if ($this->d->zahl('SELECT COUNT(*) FROM stimmen WHERE thema=? AND praxis=?', $thema, (int)$wer['praxis']) >= self::STIMMEN) throw new Fehler('Ihre Praxis hat bei diesem Wunsch schon ' . self::STIMMEN . ' Stimmen.', 409);
            $this->d->tun('INSERT INTO stimmen (thema, praxis, konto) VALUES (?,?,?)', $thema, (int)$wer['praxis'], (int)$wer['id']);
        });
    }

    public function folgt(int $thema, int $konto): bool { return $this->d->eins('SELECT 1 FROM folgen WHERE thema=? AND konto=?', $thema, $konto) !== null; }

    public function folgen(int $thema, int $konto, bool $an): void {
        if (!$an) $this->d->tun('DELETE FROM folgen WHERE thema=? AND konto=?', $thema, $konto);
        elseif ($this->thema($thema)) $this->d->tun('INSERT OR IGNORE INTO folgen (thema, konto) VALUES (?,?)', $thema, $konto);
    }

    public function gefolgt(int $konto): array { return $this->d->alle('SELECT t.id, t.titel FROM folgen f JOIN themen t ON t.id=f.thema WHERE f.konto=? ORDER BY t.letzte_zeit DESC', $konto); }

    // ---- Melden und Moderation

    public function melden(array $wer, int $beitrag, string $grund, string $text): void {
        $b = $this->beitrag($beitrag);
        if (!$b || $b['weg'] !== '') throw new Fehler('Diesen Beitrag gibt es nicht mehr.', 404);
        if (!isset(self::GRUENDE[$grund])) throw new Fehler('Bitte einen Grund wählen.');
        $text = Text::sauber($text);
        if (mb_strlen($text) > 1000) throw new Fehler('Bitte höchstens 1.000 Zeichen.');
        $this->d->schreibend(function () use ($wer, $beitrag, $grund, $text): void {
            if ($this->d->eins('SELECT 1 FROM meldungen WHERE beitrag=? AND konto=? AND erledigt=0', $beitrag, (int)$wer['id'])) return;
            if (!$this->d->versuch('melden:' . $wer['id'], 20, 86400)) throw new Fehler('Heute sind keine weiteren Meldungen möglich.');
            $this->d->tun('INSERT INTO meldungen (beitrag, konto, grund, text, zeit) VALUES (?,?,?,?,?)', $beitrag, (int)$wer['id'], $grund, $text, time());
            $nr = $this->d->neu();
            if ($this->d->versuch('meldung-mail', 20, 86400)) $this->boten?->legen('meldung', 0, ['nr' => $nr]);
        });
    }

    public function meldungen(): array {
        return $this->d->alle("SELECT m.*, b.thema, b.weg, b.text AS beitragstext, t.titel, k.name, k.stand AS kstand, p.name AS praxis FROM meldungen m LEFT JOIN beitraege b ON b.id=m.beitrag LEFT JOIN themen t ON t.id=b.thema
            JOIN konten k ON k.id=m.konto LEFT JOIN praxen p ON p.nr=k.praxis WHERE m.erledigt=0 ORDER BY m.grund<>'patient', m.id");
    }

    public function offeneMeldungen(): int { return $this->d->zahl('SELECT COUNT(*) FROM meldungen WHERE erledigt=0'); }

    public function meldungErledigen(array $wer, int $nr, string $ergebnis): void {
        self::hg($wer);
        $ergebnis = $this->grund($ergebnis, 'Bitte kurz das Ergebnis eintragen. Wer gemeldet hat, bekommt es per E-Mail.');
        $this->d->schreibend(function () use ($nr, $ergebnis): void {
            $m = $this->d->eins('SELECT * FROM meldungen WHERE id=? AND erledigt=0', $nr) ?? throw new Fehler('Diese Meldung ist schon erledigt.');
            $this->d->tun('UPDATE meldungen SET erledigt=?, ergebnis=? WHERE id=?', time(), $ergebnis, $nr);
            $this->boten?->legen('erledigt', (int)$m['konto'], ['grund' => $ergebnis]);
        });
    }

    private function grund(string $g, string $fehlt): string {
        $g = Text::zeile($g);
        if ($g === '') throw new Fehler($fehlt);
        if (mb_strlen($g) > self::GRUND_MAX) throw new Fehler('Bitte höchstens ' . self::GRUND_MAX . ' Zeichen.');
        return $g;
    }

    /** Beitrag entfernen. $patient: endgültig, sonst bleibt der Text 30 Tage nur für den Herausgeber; Dateien gehen immer sofort */
    public function modLoeschen(array $wer, int $beitrag, string $grund, bool $patient): void {
        self::hg($wer);
        $grund = $patient ? 'Patientendaten' : $this->grund($grund, 'Bitte einen Grund angeben. Er steht dann am Beitrag.');
        $this->d->schreibend(function () use ($beitrag, $grund, $patient): void {
            $b = $this->beitrag($beitrag);
            if (!$b || $b['weg'] !== '') throw new Fehler('Diesen Beitrag gibt es nicht mehr.', 404);
            $auf = $patient ? '' : ($b['id'] === $b['erster'] ? $b['titel'] . "\n\n" : '') . $b['text'];
            $namen = array_column((new Dateien($this->d))->zu([$beitrag])[$beitrag] ?? [], 'name');
            if ($auf !== '' && $namen) $auf .= "\n\nDateien (gelöscht): " . implode(', ', $namen);
            $this->leeren($beitrag, 'moderation', $grund);
            $this->d->tun("INSERT INTO moderation (zeit, was, thema, beitrag, konto, grund, aufgehoben) VALUES (?,'entfernt',?,?,?,?,?)", time(), (int)$b['thema'], $beitrag, (int)$b['konto'], $grund, $auf);
            $this->boten?->legen('entfernt', (int)$b['konto'], ['grund' => $grund]);
        });
        $this->d->leeren();
    }

    /** $was zu | oben | bereich:<kennung> */
    public function modThema(array $wer, int $thema, string $was): void {
        self::hg($wer);
        if (!$this->thema($thema)) throw new Fehler('Dieses Thema gibt es nicht mehr.', 404);
        if ($was === 'zu' || $was === 'oben') $this->d->tun("UPDATE themen SET $was=1-$was WHERE id=?", $thema);
        elseif (isset(self::BEREICHE[$b = substr($was, 8)]) && str_starts_with($was, 'bereich:')) $this->d->tun("UPDATE themen SET bereich=?, loesung=CASE WHEN ? THEN loesung ELSE 0 END WHERE id=?", $b, in_array($b, self::FRAGEN, true), $thema);
        else throw new Fehler('Das geht nicht.');
        $this->d->tun('INSERT INTO moderation (zeit, was, thema) VALUES (?,?,?)', time(), $was, $thema);
    }
}
