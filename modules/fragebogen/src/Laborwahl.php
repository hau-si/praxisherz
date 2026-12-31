<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Zusatzwerte zur Blutabnahme im Fragebogen: Ein Baustein mit `quelle: labor` wird beim Anlegen der Einladung durch fertige Fragen ersetzt: Grund, Versicherung, je Grund die Pakete mit Preis,
 * „Weitere Pakete ansehen?“ und ein anderer Wert. Pakete, Preise und Texte kommen fertig aus der Kasse (fragebogen_kasse/labor.json, docs/MODUL-SCHNITTSTELLE.md); gerechnet wird hier nie.
 * Alter und Geschlecht entscheiden schon hier, welche Pakete dastehen; der Briefkasten erfährt beides nie. Kein Paket ist vorausgewählt: „Nein, danke“ steht oben und ist vorbelegt (vorbelegt ab Briefkasten 0.1.2).
 * Was der Patient angekreuzt hat, liest wunsch() aus dem verschickten Bogen: Namen und Preise, wie er sie gesehen hat, auch wenn die Kasse sie inzwischen geändert hat.
 */
final class Laborwahl {
    public const QUELLE = 'labor';
    public const NEUTRAL = 'Fragebogen zu Ihrem Termin';
    public const VERSICHERUNG = ['kasse' => 'Gesetzlich', 'hzv' => 'Gesetzlich, mit Hausarztvertrag (HZV) in dieser Praxis', 'privat' => 'Privat', 'andere' => 'Meine Hausarztpraxis ist eine andere'];
    public const BESCHWERDEN = 'Neue Beschwerden? Bitte vereinbaren Sie zuerst einen Arzttermin. Der Arzt entscheidet, ob und welche Werte medizinisch notwendig sind.';
    public const WUNSCH = 'Das ist ein Wunsch, noch kein Vertrag. Sie unterschreiben erst in der Praxis.';
    public const ERSETZT = 'Haben Sie diese Fragen schon beantwortet und möchten nichts ändern, müssen Sie nichts tun. Schicken Sie den Bogen noch einmal ab, gelten nur die neuen Antworten: Bitte wählen Sie dann alles aus, was Sie möchten.';
    private const MAX = 300000;

    public static function hat(array $bogen): bool {
        foreach (is_array($bogen['bausteine'] ?? null) ? $bogen['bausteine'] : [] as $b) if (($b['quelle'] ?? '') === self::QUELLE) return true;
        return false;
    }

    /** Warum geht dieser Bogen gerade nicht hinaus? '' = er geht. Der Webspace darf Gründe und Pakete nie lesen: nur mit verschlüsseltem Umschlag. */
    public static function sperre(array $bogen): string {
        return !self::hat($bogen) || Umschlag::kann() ? '' : (Postfach::eingerichtet() ? Fachbaustein::ZU_ALT . ': Den Fragebogen zur Blutabnahme gibt es nur verschlüsselt (Einstellungen → Briefkasten).' : 'Bitte zuerst den Briefkasten verbinden (Einstellungen → Briefkasten).');
    }

    /** Liste der Kasse, jede Angabe geprüft; null = es gibt keine. @return array{stand:string, anlaesse:list<array>, pakete:array<string,array>, dazu:array<string,int>, was:array<string,string>, texte:array<string,string>}|null */
    public static function angebot(): ?array {
        $f = Rechnungsversand::$austausch . '/labor.json';
        if (!@is_file($f) || is_link($f) || (int)@filesize($f) > self::MAX) return null;
        $d = json_decode((string)@file_get_contents($f), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_string($d['stand'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $d['stand'])) return null;
        $id = static fn(mixed $x): bool => is_string($x) && (bool)preg_match('/^[a-z0-9-]{1,40}$/D', $x);
        $liste = static fn(mixed $x): array => is_array($x) ? array_filter($x, 'is_array') : [];
        $pakete = $anlaesse = $dazu = $was = $texte = [];
        foreach (array_slice($liste($d['pakete'] ?? null), 0, 100) as $p) {
            if (!$id($p['id'] ?? null) || !in_array($p['rechnung'] ?? '', ['praxis', 'labor'], true) || !is_int($p['preis_cents'] ?? null) || $p['preis_cents'] < 0 || ($name = Boegen::text($p['name'] ?? '', 80)) === '') continue;
            $pakete[$p['id']] = ['id' => $p['id'], 'name' => $name, 'satz' => Boegen::text($p['satz'] ?? '', 160), 'enthaelt' => Boegen::text(mb_substr(is_string($p['enthaelt'] ?? null) ? $p['enthaelt'] : '', 0, 1200), 1200), 'hinweis' => Boegen::text($p['hinweis'] ?? '', 200), 'rechnung' => $p['rechnung'], 'preis_cents' => $p['preis_cents'],
                'alter_von' => is_int($p['alter_von'] ?? null) ? $p['alter_von'] : null, 'alter_bis' => is_int($p['alter_bis'] ?? null) ? $p['alter_bis'] : null, 'geschlecht' => in_array($p['geschlecht'] ?? '', ['m', 'w'], true) ? $p['geschlecht'] : '', 'gespraech' => ($p['gespraech'] ?? false) === true];
        }
        foreach (array_slice($liste($d['anlaesse'] ?? null), 0, 12) as $a) if ($id($a['id'] ?? null) && ($name = Boegen::text($a['name'] ?? '', 60)) !== '')
            $anlaesse[] = ['id' => $a['id'], 'name' => $name, 'pakete' => array_values(array_intersect(array_keys($pakete), array_filter((array)($a['pakete'] ?? []), $id))), 'frei' => ($a['frei'] ?? false) === true];
        foreach (array_keys(self::VERSICHERUNG) as $v) $dazu[$v] = is_int($d['dazu'][$v] ?? null) ? max(0, $d['dazu'][$v]) : 0;
        foreach (array_keys(self::VERSICHERUNG) as $v) $was[$v] = in_array($d['dazu_was'][$v] ?? null, ['Beratung', 'Blutabnahme'], true) ? $d['dazu_was'][$v] : 'Beratung und Blutabnahme';
        foreach (['frage' => 'Möchten Sie zusätzliche Werte?', 'einleitung' => '', 'beschwerden' => self::BESCHWERDEN, 'titel_praxis' => 'Rechnung von der Praxis', 'titel_labor' => 'Rechnung vom Labor, Richtwerte', 'laborhinweis' => '', 'gespraech' => 'Nur nach einem Gespräch mit dem Arzt.', 'nein' => 'Nein, danke'] as $k => $vor)
            $texte[$k] = is_string($d['texte'][$k] ?? null) && (trim($d['texte'][$k]) !== '' || $k === 'einleitung') ? Boegen::text($d['texte'][$k], 400) : $vor;
        return ['stand' => $d['stand'], 'anlaesse' => $anlaesse, 'pakete' => $pakete, 'dazu' => $dazu, 'was' => $was, 'texte' => $texte];
    }

    public static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.') . "\u{a0}€"; }

    private static function passt(array $p, ?int $alter, string $geschlecht): bool {
        if ($p['geschlecht'] !== '' && $p['geschlecht'] !== $geschlecht) return false;
        return $p['alter_von'] === null && $p['alter_bis'] === null || $alter !== null && $alter >= ($p['alter_von'] ?? 0) && $alter <= ($p['alter_bis'] ?? 999);
    }

    /** Fragen einsetzen; Bögen ohne den Baustein bleiben, wie sie sind. Ohne Liste der Kasse bleibt die Frage nach dem Grund. $ersetzt = der Patient hat ihn schon einmal bekommen: Es gilt nur die neue Antwort. */
    public static function einsetzen(array $bogen, ?int $alter, string $geschlecht, bool $ersetzt = false): array {
        if (!self::hat($bogen)) return $bogen;
        $da = array_column($bogen['bausteine'], 'id'); $vor = 'lb';
        while (array_filter($da, static fn($i): bool => str_starts_with((string)$i, $vor))) $vor = $vor === 'lb' ? 'lbx' : $vor . 'x';
        $aus = []; $drin = false;
        foreach ($bogen['bausteine'] as $b) {
            if (($b['quelle'] ?? '') !== self::QUELLE) { $aus[] = $b; continue; }
            foreach (array_keys($bogen['sprachen'] ?? []) as $s) unset($bogen['sprachen'][$s]['bausteine'][$b['id']]);
            if (!$drin && $ersetzt) $aus[] = ['id' => $vor . 'neu', 'typ' => 'info', 'frage' => 'Möchten Sie noch etwas ergänzen?', 'text' => self::ERSETZT];
            if (!$drin) array_push($aus, ...self::fragen(self::angebot(), $alter, $geschlecht, $vor, !$ersetzt));
            $drin = true;
        }
        return ['bausteine' => $aus] + $bogen;
    }

    /** @return list<array> */
    private static function fragen(?array $a, ?int $alter, string $geschlecht, string $vor, bool $vorbelegt): array {
        $nein = ['pflicht' => false, 'akte' => false];
        $t = $a['texte'] ?? ['beschwerden' => self::BESCHWERDEN];
        $grund = ['id' => $vor . 'grund', 'frage' => 'Wofür ist die Blutabnahme?', 'hilfe' => $t['beschwerden'], 'kurz' => 'Grund', 'labor' => 'grund', 'pflicht' => true, 'akte' => false];
        if (!$a || !$a['anlaesse']) return [['typ' => 'text'] + $grund, ['typ' => 'text', 'id' => $vor . 'frei', 'frage' => 'Möchten Sie einen bestimmten Wert?', 'hilfe' => 'Freiwillig. Wir sagen Ihnen vorher, ob es geht und was es kostet.', 'kurz' => 'Anderer Wert', 'labor' => 'frei'] + $nein];
        $o = [$grund + ['typ' => 'auswahl', 'laborstand' => $a['stand'], 'optionen' => array_map(static fn(array $x): array => ['text' => $x['name'], 'punkte' => 0, 'anlass' => $x['id']], $a['anlaesse'])],
            ['id' => $vor . 'vers', 'typ' => 'auswahl', 'frage' => 'Wie sind Sie versichert?', 'kurz' => 'Versicherung', 'labor' => 'versicherung', 'pflicht' => true, 'akte' => false,
                'optionen' => array_map(static fn(string $v, string $x): array => ['text' => $x, 'punkte' => 0, 'versicherung' => $v], array_keys(self::VERSICHERUNG), self::VERSICHERUNG)]];
        $passend = array_filter($a['pakete'], static fn(array $p): bool => self::passt($p, $alter, $geschlecht));
        foreach ($a['anlaesse'] as $i => $x) {
            $hier = array_intersect_key($passend, array_flip($x['pakete']));
            if (!$hier) continue;                                                // ohne Paket kein Angebot
            // Beratung und Blutabnahme nur dort, wo auch etwas zu wählen ist („und“ kennt jeder Briefkasten, der diesen Bogen annimmt)
            foreach (array_keys(self::VERSICHERUNG) as $n => $v) if ($a['dazu'][$v] > 0) $o[] = ['id' => $vor . 'd' . $i . 'v' . $n, 'typ' => 'info', 'frage' => $a['was'][$v],
                'text' => 'Wählen Sie zusätzliche Werte, kommen einmal ' . self::euro($a['dazu'][$v]) . ' für ' . $a['was'][$v] . ' dazu. Die Rechnung darüber stellt unsere Praxis.', 'wenn' => ['id' => $vor . 'grund', 'wert' => $i], 'und' => ['id' => $vor . 'vers', 'wert' => $n]];
            array_push($o, ...self::pakete($t, $hier, $vor . 'a' . $i, ['id' => $vor . 'grund', 'wert' => $i], $vorbelegt));
            if (!($mehr = array_diff_key($passend, $hier))) continue;
            $o[] = ['id' => $vor . 'm' . $i, 'typ' => 'janein', 'frage' => 'Weitere Pakete ansehen?', 'kurz' => 'Weitere Pakete', 'wenn' => ['id' => $vor . 'grund', 'wert' => $i]] + $nein;
            array_push($o, ...self::pakete($t, $mehr, $vor . 'b' . $i, ['id' => $vor . 'm' . $i, 'wert' => 'ja'], $vorbelegt));
        }
        $alle = !array_filter($a['anlaesse'], static fn(array $x): bool => !$x['frei']);
        $frei = ['typ' => 'text', 'frage' => 'Möchten Sie einen anderen Wert?', 'hilfe' => 'Freiwillig. Wir sagen Ihnen vorher, ob es geht und was es kostet.', 'kurz' => 'Anderer Wert', 'labor' => 'frei'] + $nein;
        if ($alle) $o[] = ['id' => $vor . 'frei'] + $frei;
        else foreach ($a['anlaesse'] as $i => $x) if ($x['frei']) $o[] = ['id' => $vor . 'f' . $i, 'wenn' => ['id' => $vor . 'grund', 'wert' => $i]] + $frei;
        $o[] = ['id' => $vor . 'ende', 'typ' => 'info', 'frage' => 'Ihr Wunsch', 'text' => self::WUNSCH];
        return $o;
    }

    /** Je Rechnung eine Frage: zuerst die der Praxis, dann die des Labors. $vorbelegt: „Nein, danke“ ist schon gewählt; nie beim Ergänzen, dort löschte bloßes Weitertippen den früheren Wunsch. @return list<array> */
    private static function pakete(array $t, array $pakete, string $id, array $wenn, bool $vorbelegt): array {
        $o = [];
        foreach (['praxis' => [$t['titel_praxis'], trim($t['einleitung'] . ' Doppelte Werte zählen nur einmal. Den genauen Betrag lesen Sie vor der Unterschrift.')], 'labor' => [$t['titel_labor'], $t['laborhinweis']]] as $r => [$titel, $hilfe]) {
            $hier = array_filter($pakete, static fn(array $p): bool => $p['rechnung'] === $r);
            if (!$hier) continue;
            $opt = [['text' => $t['nein'], 'punkte' => 0, 'allein' => true]];      // oben und vorbelegt (Wahl des Herausgebers): Wer nichts möchte, geht einfach weiter
            foreach ($hier as $p) {
                $preis = ($r === 'labor' ? 'ca. ' : '') . self::euro($p['preis_cents']);
                $opt[] = ['text' => $p['name'] . ', ' . $preis . ".\n" . implode(' ', array_filter([$p['satz'], $p['enthaelt'] !== '' ? 'Enthält: ' . $p['enthaelt'] . '.' : '', $p['gespraech'] ? $t['gespraech'] : '', $p['hinweis']])), 'kurz' => mb_substr($p['name'], 0, 40), 'punkte' => 0, 'paket' => ['id' => $p['id'], 'name' => $p['name'], 'rechnung' => $r, 'preis_cents' => $p['preis_cents']]];
            }
            $o[] = ['id' => $id . $r[0], 'typ' => 'mehrfach', 'frage' => $t['frage'] . ' ' . $titel, 'hilfe' => $hilfe, 'kurz' => $titel, 'labor' => 'pakete', 'pflicht' => true, 'akte' => false, 'optionen' => $opt, 'wenn' => $wenn] + ($vorbelegt ? ['vorwahl' => 0] : []);
        }
        return $o;
    }

    /**
     * Wunsch aus dem ausgefüllten Bogen für den Kalender (Kurzbogen::was); null = kein Bogen zur Blutabnahme. pakete leer = „Nein, danke“ oder kein Angebot.
     * @return array{stand:string, anlass:array{id:string,name:string}, versicherung:string, pakete:list<array{id:string,name:string,rechnung:string,preis_cents:int}>, frei:string}|null
     */
    public static function wunsch(array $bogen, array $inhalt): ?array {
        $w = (array)($inhalt['antworten'] ?? []); $ist = false;
        $o = ['stand' => '', 'anlass' => ['id' => '', 'name' => ''], 'versicherung' => '', 'pakete' => [], 'frei' => ''];
        foreach ($bogen['bausteine'] ?? [] as $b) {
            if (!isset($b['labor'])) continue;
            $ist = true; $x = $w[$b['id']] ?? null;
            if ($b['labor'] === 'grund') { $o['stand'] = (string)($b['laborstand'] ?? ''); $o['anlass'] = is_int($x) && isset($b['optionen'][$x]['anlass']) ? ['id' => $b['optionen'][$x]['anlass'], 'name' => $b['optionen'][$x]['text']] : ['id' => '', 'name' => is_string($x) ? mb_substr($x, 0, 200) : '']; }
            elseif ($b['labor'] === 'versicherung') $o['versicherung'] = is_int($x) ? (string)($b['optionen'][$x]['versicherung'] ?? '') : '';
            elseif ($b['labor'] === 'frei' && is_string($x)) $o['frei'] = trim($x);
            elseif ($b['labor'] === 'pakete') foreach (is_array($x) ? $x : [] as $i) if (is_int($i) && isset($b['optionen'][$i]['paket'])) $o['pakete'][$b['optionen'][$i]['paket']['id']] = $b['optionen'][$i]['paket'];
        }
        $o['pakete'] = array_values($o['pakete']);
        return $ist ? $o : null;
    }
}
