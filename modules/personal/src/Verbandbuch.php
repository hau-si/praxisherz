<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Verbandbuch: Erste-Hilfe-Leistungen nach DGUV Vorschrift 1 § 24 Abs. 6 (Dokumentation, fünf Jahre verfügbar, vertraulich).
 * Alles Inhaltliche – auch wen es betrifft und welche Unfallart – liegt verschlüsselt in der Datenbank (Modulschlüssel, Zweck „verbandbuch“); offen stehen nur
 * die laufende Nummer, die Zeit des Eintrags (Löschfrist) und eine Zufallsmarke gegen doppeltes Absenden. Ein Eintrag wird nie geändert: Nachträge,
 * abgehakte Schritte und Tage kommen als eigene Zeile mit Name und Zeit dazu. Nichts davon in Verlauf, Protokoll, E-Mail, Austausch oder Adresse.
 */
final class Verbandbuch {
    /** Unfallart → [Name, Symbol] */
    public const ARTEN = ['nadel' => ['Nadelstich', 'spritze'], 'schnitt' => ['Schnitt', 'schere'], 'sturz' => ['Sturz', 'sturz'], 'auge' => ['Spritzer ins Auge', 'tropfen'], 'anderes' => ['Anderes', 'mehr']];
    /** Aufbewahrung; danach löscht aufraeumen() von selbst. */
    public const JAHRE = 5;
    public const MAX_SCHRITTE = 10;
    public const TEXT_MAX = 100;
    /**
     * Vorgabe der „Nächsten Schritte“ je Unfallart: [Text, mit Tag]. Nur Meldewege und Organisation, keine medizinische Anweisung; jede Praxis passt sie an.
     * Grundlage: DGUV Vorschrift 1 § 24 (ärztliche Versorgung, Durchgangsarzt), SGB VII § 193 (Anzeige bei mehr als drei Tagen Arbeitsunfähigkeit),
     * Empfehlungen der BGW nach Nadelstich (Durchgangs- oder Betriebsarzt, Meldung, Ursache klären).
     */
    public const VORGABE = [
        'nadel' => [['Praxisleitung informiert', false], ['Durchgangsarzt oder Betriebsarzt angerufen', false], ['Der Berufsgenossenschaft gemeldet', false], ['1. Nachkontrolle', true], ['2. Nachkontrolle', true], ['Ursache besprochen', false]],
        'schnitt' => [['Praxisleitung informiert', false], ['Geklärt, ob ein Durchgangsarzt nötig ist', false], ['Geklärt, ob die Berufsgenossenschaft eine Meldung braucht', false], ['Ursache besprochen', false]],
        'sturz' => [['Praxisleitung informiert', false], ['Geklärt, ob ein Durchgangsarzt nötig ist', false], ['Geklärt, ob die Berufsgenossenschaft eine Meldung braucht', false], ['Ursache besprochen', false]],
        'auge' => [['Praxisleitung informiert', false], ['Durchgangsarzt oder Betriebsarzt angerufen', false], ['Geklärt, ob die Berufsgenossenschaft eine Meldung braucht', false], ['Nachkontrolle', true], ['Ursache besprochen', false]],
        'anderes' => [['Praxisleitung informiert', false], ['Geklärt, ob ein Durchgangsarzt nötig ist', false], ['Geklärt, ob die Berufsgenossenschaft eine Meldung braucht', false]],
    ];

    /** Ver- und Entschlüsselung; der Einstieg setzt den Modulschlüssel der Basis, Tests ein eigenes Paar. */
    public static ?\Closure $zu = null;
    public static ?\Closure $auf = null;
    /** Einträge, deren Schlüssel nicht passt (gezählt von alle()). */
    public static int $unlesbar = 0;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    private static function zu(array $d): string {
        if (!self::$zu) throw new \RuntimeException('Schlüssel des Moduls fehlt.');
        return (self::$zu)(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function auf(string $wert): ?array {
        if (!self::$auf) return null;
        try { $d = json_decode((string)(self::$auf)($wert), true, 16, JSON_THROW_ON_ERROR); } catch (\Throwable) { return null; }
        return is_array($d) ? $d : null;
    }

    // ---- Nächste Schritte (Einstellung der Praxis) ---------------------------------------------------------------------------

    /** @return list<array{text:string, nummer:string, tag:bool}> Schritte einer Unfallart */
    public static function schritte(string $art): array {
        $d = json_decode(Speicher::einstellung('verband_schritte', ''), true);
        if (is_array($d[$art] ?? null)) return array_map(static fn(array $s): array => ['text' => (string)$s['text'], 'nummer' => (string)$s['nummer'], 'tag' => (bool)$s['tag']], array_values($d[$art]));
        return array_map(static fn(array $s): array => ['text' => $s[0], 'nummer' => '', 'tag' => $s[1]], self::VORGABE[$art] ?? []);
    }

    public static function eigeneSchritte(string $art): bool { return is_array((json_decode(Speicher::einstellung('verband_schritte', ''), true) ?: [])[$art] ?? null); }

    /** Marke der Liste im Formular: Ändert jemand die Schritte, während ein anderer einträgt, landet kein Haken am falschen Schritt. */
    public static function listenMarke(string $art): string { return substr(hash('sha256', (string)json_encode(self::schritte($art))), 0, 12); }

    /** Felder text[], nummer[], tag[] in der Reihenfolge der Seite; leerer Text = Schritt entfällt. $vorgabe: wieder die mitgelieferte Liste. */
    public static function schritteSpeichern(string $art, array $d, bool $vorgabe = false): void {
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Diese Unfallart gibt es nicht.');
        $neu = null;
        if (!$vorgabe) {
            $neu = [];
            foreach (is_array($d['text'] ?? null) ? array_values($d['text']) : [] as $i => $text) {
                $text = Personal::zeile($text, 'Schritt', self::TEXT_MAX, true);
                if ($text === '') continue;
                $nr = Personal::zeile(array_values((array)($d['nummer'] ?? []))[$i] ?? '', 'Telefonnummer', 30, true);
                if ($nr !== '' && !preg_match('/^\+?[0-9][0-9 \/()-]{2,28}$/D', $nr)) throw new InvalidArgumentException('Telefonnummer: bitte nur Ziffern, zum Beispiel 01234 000020.');
                $neu[] = ['text' => $text, 'nummer' => $nr, 'tag' => (array_values((array)($d['tag'] ?? []))[$i] ?? '') === '1'];
            }
            if (count($neu) > self::MAX_SCHRITTE) throw new InvalidArgumentException('Höchstens ' . self::MAX_SCHRITTE . ' Schritte.');
        }
        // Alle Unfallarten stehen in einer Einstellung: unter der Schreibsperre frisch lesen, sonst überschriebe, wer gleichzeitig eine andere Unfallart speichert.
        Speicher::gesperrt(static function () use ($art, $neu): void {
            $alle = json_decode(Speicher::einstellung('verband_schritte', ''), true) ?: [];
            if ($neu === null) unset($alle[$art]); else $alle[$art] = $neu;
            Speicher::einstellen('verband_schritte', $alle ? (string)json_encode($alle, JSON_UNESCAPED_UNICODE) : '');
        });
    }

    // ---- Eintragen -----------------------------------------------------------------------------------------------------------

    /**
     * Personen zur Auswahl: aktive Akten, dazu Konten der Basis ohne Akte. Schlüssel „ma:<Nummer>“ bzw. „k:<Anmeldename>“.
     * @param list<array{login:string, name:string}> $konten @return array<string,string>
     */
    public static function personen(array $konten): array {
        $o = [];
        $mitAkte = [];
        foreach (Personal::liste(null, Zeiten::heute()) as $m) { if ($m['login'] !== '') $mitAkte[$m['login']] = true; if ($m['aktiv']) $o['ma:' . $m['id']] = $m['name']; }
        // Konten, die nur das Stempel-Terminal bedienen, sind keine Personen
        foreach ($konten as $p) if (!isset($mitAkte[$p['login']]) && ($p['rechte'] ?? []) !== ['terminal']) $o['k:' . $p['login']] = $p['name'];
        asort($o, SORT_FLAG_CASE | SORT_STRING);
        return $o;
    }

    /** Uhrzeit der Ersten Hilfe; war sie erst am nächsten Tag, mit Datum. */
    public static function hilfeZeit(array $e): string {
        return $e['hilfe_um'] . ' Uhr' . ($e['hilfe_um'] < $e['um'] ? ' am ' . date('d.m.Y', (int)strtotime($e['tag'] . ' 12:00 +1 day')) : '');
    }

    /** Schlüssel der angemeldeten Person in personen(). */
    public static function ich(string $login): string { $m = Personal::zumLogin($login, Zeiten::heute()); return $m ? 'ma:' . $m['id'] : 'k:' . $login; }

    /**
     * Prüft das Formular und speichert. @param array<string,string> $personen aus personen() @param array{login:string,name:string} $wer
     * @return int Nummer; dasselbe Formular unverändert ein zweites Mal (Doppelklick, neu geladen) liefert die Nummer des ersten.
     */
    public static function eintragen(array $d, array $personen, array $wer): int {
        $art = is_string($d['art'] ?? null) ? $d['art'] : '';
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte wählen, was passiert ist.');
        $marke = is_string($d['marke'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $d['marke']) ? $d['marke'] : throw new InvalidArgumentException('Bitte die Seite neu laden.');
        [$name, $ma, $login] = self::person($d['wem'] ?? '', $d['wem_name'] ?? '', $personen, 'Bitte wählen, wem es passiert ist.');
        $tag = Personal::datum($d['tag'] ?? '', 'Tag', false);
        $um = self::uhr($d['um'] ?? '', 'Uhrzeit');
        $hilfeUm = self::uhr($d['hilfe_um'] ?? '', 'Erste Hilfe um');
        $jetzt = Zeiten::jetzt();
        if (strtotime("$tag $um") > $jetzt + 120) throw new InvalidArgumentException('Der Unfall kann nicht in der Zukunft liegen.');
        if ($tag < date('Y-m-d', (int)strtotime(Zeiten::heute() . ' 12:00 -' . self::JAHRE . ' years'))) throw new InvalidArgumentException('Tag: bitte prüfen, er liegt mehr als fünf Jahre zurück.');
        // Kleinere Uhrzeit = am nächsten Tag geholfen (Sturz am Abend, versorgt am Morgen). Läge das in der Zukunft, ist es ein Tippfehler.
        $folgetag = $hilfeUm < $um;
        if (strtotime("$tag $hilfeUm" . ($folgetag ? ' +1 day' : '')) > $jetzt + 120) throw new InvalidArgumentException('Die Erste Hilfe kann nicht ' . ($folgetag ? 'vor dem Unfall' : 'in der Zukunft') . ' liegen.');
        $ort = is_string($d['ort'] ?? null) && $d['ort'] !== '' && $d['ort'] !== '-' ? Personal::zeile($d['ort'], 'Ort', 60) : Personal::zeile($d['ort_name'] ?? '', 'Ort', 60, true);
        if ($ort === '') throw new InvalidArgumentException('Bitte eintragen, wo es passiert ist.');
        $pflicht = static function (string $feld, string $was, int $max) use ($d): string { $t = Personal::text($d[$feld] ?? '', $was, $max); if ($t === '') throw new InvalidArgumentException($was . ' fehlt.'); return $t; };
        $e = ['art' => $art, 'name' => $name, 'ma' => $ma, 'login' => $login, 'tag' => $tag, 'um' => $um, 'ort' => $ort, 'hergang' => $pflicht('hergang', 'Wie ist es passiert', 2000), 'verletzung' => $pflicht('verletzung', 'Welche Verletzung', 300),
            'hilfe_um' => $hilfeUm, 'hilfe' => $pflicht('hilfe', 'Was wurde getan', 500), 'helfer' => self::person($d['helfer'] ?? '', $d['helfer_name'] ?? '', $personen, 'Bitte wählen, wer geholfen hat.')[0],
            'zeugen' => Personal::zeile($d['zeugen'] ?? '', 'Zeugen', 200, true), 'von' => ['login' => (string)$wer['login'], 'name' => (string)$wer['name']], 'schritte' => []];
        $s = is_array($d['s'][$art] ?? null) ? $d['s'][$art] : [];
        $t = is_array($d['t'][$art] ?? null) ? $d['t'][$art] : [];
        if (($d['liste'][$art] ?? '') !== self::listenMarke($art)) throw new InvalidArgumentException('Die nächsten Schritte wurden gerade geändert. Bitte noch einmal prüfen und eintragen.');
        foreach (self::schritte($art) as $i => $x) {
            $wann = $x['tag'] ? Personal::datum($t[$i] ?? '', $x['text']) : '';
            if ($wann !== '' && $wann < $tag) throw new InvalidArgumentException('Ein Schritt kann nicht vor dem Unfall liegen.');
            $e['schritte'][] = $x + ['wann' => $wann, 'erledigt' => ($s[$i] ?? '') === '1' ? ['zeit' => $jetzt, 'name' => (string)$wer['name']] : null];
        }
        return Speicher::gesperrt(static function () use ($marke, $jetzt, $e): int {
            $p = self::pdo();
            $st = $p->prepare('SELECT id, inhalt FROM verbandbuch WHERE marke = ?');
            $st->execute([$marke]);
            if ($schon = $st->fetch()) {
                // Mit „Zurück“ dasselbe Formular neu ausgefüllt: ein weiterer Eintrag, sonst ginge er still verloren
                if (self::kern((array)self::auf((string)$schon['inhalt'])) === self::kern($e)) return (int)$schon['id'];
                $marke = bin2hex(random_bytes(16));
            }
            $p->prepare('INSERT INTO verbandbuch (marke, erstellt, inhalt) VALUES (?, ?, ?)')->execute([$marke, $jetzt, self::zu($e)]);
            return (int)$p->lastInsertId();
        });
    }

    /** Alles, was jemand ausgefüllt hat (ohne die Uhrzeit des Speicherns), zum Vergleich zweier Absendungen. */
    private static function kern(array $e): string {
        foreach ($e['schritte'] ?? [] as $i => $s) $e['schritte'][$i]['erledigt'] = !empty($s['erledigt']);
        return (string)json_encode($e);
    }

    /** @return array{0:string, 1:int, 2:string} Name, Nummer der Akte (0 = keine), Anmeldename ('' = Akte ohne Konto oder freier Name) */
    private static function person(mixed $schluessel, mixed $name, array $personen, string $fehlt): array {
        $schluessel = is_string($schluessel) ? $schluessel : '';
        if (isset($personen[$schluessel])) {
            $ma = str_starts_with($schluessel, 'ma:') ? (int)substr($schluessel, 3) : 0;
            return [$personen[$schluessel], $ma, $ma > 0 ? (string)(Personal::mitarbeiter($ma)['login'] ?? '') : substr($schluessel, 2)];
        }
        $name = Personal::zeile($name, 'Name', 100, true);
        if ($schluessel !== '-' || $name === '') throw new InvalidArgumentException($fehlt);
        return [$name, 0, ''];
    }

    private static function uhr(mixed $w, string $was): string {
        if (!is_string($w) || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:\d\d)?$/D', trim($w), $m)) throw new InvalidArgumentException($was . ': bitte eine Uhrzeit wie 10:50.');
        return sprintf('%02d:%02d', $m[1], $m[2]);
    }

    /** Gleich nach dem Eintragen „Rückgängig“ (nur wer eingetragen hat, nur in den zentralen Sekunden, nie nach einem Nachtrag); liefert den Inhalt fürs Formular. */
    public static function zuruecknehmen(int $id, string $login, int $sekunden): array {
        return Speicher::gesperrt(static function () use ($id, $login, $sekunden): array {
            $e = self::eintrag($id);
            if (!$e || $e['von']['login'] !== $login || $sekunden <= 0 || $e['erstellt'] < Zeiten::jetzt() - $sekunden || $e['nachtraege'] || $e['bewegt']) throw new InvalidArgumentException('Der Eintrag lässt sich nicht mehr zurücknehmen. Bitte einen Nachtrag schreiben.');
            self::weg([$id]);
            return $e;
        });
    }

    // ---- Lesen ---------------------------------------------------------------------------------------------------------------

    /** Einträge mit Nachträgen und Stand der Schritte, neueste (Unfallzeit) zuerst; was die Frist überschritten hat, ist schon nicht mehr dabei. @return list<array> */
    public static function alle(?int $id = null): array {
        self::$unlesbar = 0;
        $st = self::pdo()->prepare('SELECT id, erstellt, inhalt FROM verbandbuch WHERE erstellt >= ?' . ($id !== null ? ' AND id = ' . $id : ''));
        $st->execute([self::grenze()]);
        $zeilen = $st->fetchAll();
        if (!$zeilen) return [];
        $mehr = [];
        foreach (self::pdo()->query('SELECT eintrag, inhalt FROM verbandbuch_zusatz' . ($id !== null ? ' WHERE eintrag = ' . $id : '') . ' ORDER BY id')->fetchAll() as $z) if ($x = self::auf((string)$z['inhalt'])) $mehr[(int)$z['eintrag']][] = $x;
        $o = [];
        foreach ($zeilen as $z) {
            $e = self::auf((string)$z['inhalt']);
            if (!$e) { self::$unlesbar++; continue; }
            $e = ['id' => (int)$z['id'], 'erstellt' => (int)$z['erstellt'], 'nachtraege' => [], 'bewegt' => false] + $e;
            foreach ($mehr[$e['id']] ?? [] as $x) {
                if ($x['was'] === 'nachtrag') { $e['nachtraege'][] = $x; continue; }
                if (!isset($e['schritte'][$x['s']])) continue;
                $e['bewegt'] = true;
                if ($x['was'] === 'tag') $e['schritte'][$x['s']]['wann'] = $x['wann'];
                else { $e['schritte'][$x['s']]['erledigt'] = $x['an'] ? ['zeit' => $x['zeit'], 'name' => $x['name']] : null; $e['schritte'][$x['s']]['wieder'] = $x['an'] ? null : ['zeit' => $x['zeit'], 'name' => $x['name']]; }
            }
            $e['offen'] = count(array_filter($e['schritte'], static fn(array $s): bool => !$s['erledigt']));
            // Ein Schritt mit künftigem Tag wartet: Er ist offen, erinnert aber erst an diesem Tag.
            $e['faellig'] = count(array_filter($e['schritte'], static fn(array $s): bool => !$s['erledigt'] && $s['wann'] <= Zeiten::heute()));
            $o[] = $e;
        }
        usort($o, static fn(array $a, array $b): int => [$b['tag'], $b['um'], $b['id']] <=> [$a['tag'], $a['um'], $a['id']]);
        return $o;
    }

    public static function eintrag(int $id): ?array { return self::alle($id)[0] ?? null; }

    /**
     * Betrifft der Eintrag diese Person? Ohne Akte zählt das Konto nur mit demselben Namen (ein Anmeldename kann später neu vergeben werden). Mit Akte zählt
     * außerdem das Konto, das beim Eintragen zur Akte gehörte: Wer Akten pflegt, soll nicht durch Umhängen eines Kontos an fremde Einträge kommen.
     * Hatte die Akte damals kein Konto, muss der Name des Kontos passen.
     */
    public static function eigener(array $e, array $wer): bool {
        $m = Personal::zumLogin((string)$wer['login'], Zeiten::heute());
        if ($e['ma'] > 0) return $m !== null && $m['id'] === $e['ma'] && ($e['login'] !== '' ? $e['login'] === $wer['login'] : $e['name'] === $wer['name']);
        return $e['login'] !== '' && $e['login'] === $wer['login'] && ($e['name'] === $wer['name'] || ($m !== null && $e['name'] === $m['name']));
    }

    /** Was diese Person sehen darf: eigene Einträge, mit dem Recht „Verbandbuch“ alle. @return list<array> */
    public static function sichtbar(array $wer, bool $recht): array { return $recht ? self::alle() : array_values(array_filter(self::alle(), static fn(array $e): bool => self::eigener($e, $wer))); }

    /** Ein sichtbarer Eintrag; fremde und gelöschte Nummern unterscheiden sich nicht. */
    public static function lesen(int $id, array $wer, bool $recht): array {
        $e = self::eintrag($id);
        if (!$e || (!$recht && !self::eigener($e, $wer))) throw new InvalidArgumentException('Diesen Eintrag gibt es hier nicht.');
        return $e;
    }

    /** Einträge, an denen heute ein Schritt zu tun ist. */
    public static function faellig(array $wer, bool $recht): int { return count(array_filter(self::sichtbar($wer, $recht), static fn(array $e): bool => $e['faellig'] > 0)); }

    // ---- Danach: nur dazu, nie ändern ------------------------------------------------------------------------------------------

    private static function dazu(int $id, array $x, array $wer): void {
        self::pdo()->prepare('INSERT INTO verbandbuch_zusatz (eintrag, inhalt) VALUES (?, ?)')->execute([$id, self::zu($x + ['zeit' => Zeiten::jetzt(), 'name' => (string)$wer['name'], 'login' => (string)$wer['login']])]);
    }

    /** Dasselbe gleich noch einmal (Doppelklick) legt keinen zweiten Nachtrag an; später schon („Kontrolle ohne Befund“ nach Wochen erneut). */
    public static function nachtrag(int $id, mixed $text, array $wer, bool $recht): void {
        $text = Personal::text($text, 'Nachtrag', 2000);
        if ($text === '') throw new InvalidArgumentException('Bitte den Nachtrag schreiben.');
        Speicher::gesperrt(static function () use ($id, $text, $wer, $recht): void {
            $letzter = self::lesen($id, $wer, $recht)['nachtraege'];
            $letzter = end($letzter);
            if ($letzter && $letzter['text'] === $text && $letzter['login'] === $wer['login'] && $letzter['zeit'] > Zeiten::jetzt() - 120) return;
            self::dazu($id, ['was' => 'nachtrag', 'text' => $text], $wer);
        });
    }

    /** Schritt abhaken oder wieder öffnen; $an ist der gewünschte Stand (ein zweiter Klick auf derselben alten Seite ändert nichts). */
    public static function abhaken(int $id, int $s, bool $an, array $wer, bool $recht): void {
        Speicher::gesperrt(static function () use ($id, $s, $an, $wer, $recht): void {
            $x = self::lesen($id, $wer, $recht)['schritte'][$s] ?? throw new InvalidArgumentException('Diesen Schritt gibt es nicht.');
            if (($x['erledigt'] !== null) !== $an) self::dazu($id, ['was' => 'haken', 's' => $s, 'an' => $an], $wer);
        });
    }

    /** Tag eines Schritts (Nachkontrolle); leer = wieder ohne Tag. */
    public static function tagSetzen(int $id, int $s, mixed $wann, array $wer, bool $recht): void {
        Speicher::gesperrt(static function () use ($id, $s, $wann, $wer, $recht): void {
            $e = self::lesen($id, $wer, $recht);
            $x = $e['schritte'][$s] ?? null;
            if (!$x || !$x['tag']) throw new InvalidArgumentException('Diesen Schritt gibt es nicht.');
            $wann = Personal::datum($wann, 'Tag');
            if ($wann !== '' && $wann < $e['tag']) throw new InvalidArgumentException('Ein Schritt kann nicht vor dem Unfall liegen.');
            if ($wann !== $x['wann']) self::dazu($id, ['was' => 'tag', 's' => $s, 'wann' => $wann], $wer);
        });
    }

    // ---- Löschfrist ------------------------------------------------------------------------------------------------------------

    /** Einträge vor diesem Augenblick haben ihre fünf Jahre hinter sich; gerechnet in ganzen Tagen, damit der letzte Tag (bis) noch voll zählt. */
    private static function grenze(): int { return (int)strtotime(Zeiten::heute() . ' -' . self::JAHRE . ' years'); }

    /** Letzter Tag, an dem der Eintrag noch da ist (JJJJ-MM-TT). */
    public static function bis(array $e): string {
        $tag = date('m-d', $e['erstellt']);
        return ((int)date('Y', $e['erstellt']) + self::JAHRE) . '-' . ($tag === '02-29' ? '02-28' : $tag);
    }

    /** Einmal am Tag (Haken „erinnern“): löscht, was fünf Jahre alt ist, samt Nachträgen. Braucht keinen Schlüssel. @return int Zahl der gelöschten Einträge */
    public static function aufraeumen(): int {
        return Speicher::gesperrt(static function (): int {
            $st = self::pdo()->prepare('SELECT id FROM verbandbuch WHERE erstellt < ?');
            $st->execute([self::grenze()]);
            $ids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
            self::weg($ids);
            return count($ids);
        });
    }

    /** @param list<int> $ids */
    private static function weg(array $ids): void {
        $p = self::pdo();
        $p->exec('PRAGMA secure_delete = ON');
        foreach ($ids as $id) { $p->exec('DELETE FROM verbandbuch_zusatz WHERE eintrag = ' . $id); $p->exec('DELETE FROM verbandbuch WHERE id = ' . $id); }
    }
}
