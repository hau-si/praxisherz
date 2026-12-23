<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Einfacher Telefonablauf (Wunsch des Nutzers 10.12.2026): 1 = Rezept oder Überweisung, 2 = Terminwunsch (beide auch bei geschlossener Praxis;
 * bekannte Nummer nur Name, sonst Name und Geburtsdatum, dann das Anliegen), 3 = Warteschlange, 9 = medizinisches Fachpersonal; geschlossen:
 * Vertretung, Bereitschaftsdienst bzw. Wiederöffnung aus Praxis → Öffnungszeiten. Ablauf im Telefon: lib/kzf_einfach.py.
 * Tasten und Texte stehen in anlage.json unter kienzlefon.einfach; TEXTE und TASTEN müssen gleich lib/kzf_einfach.py bleiben (Test).
 */
final class Einfach {
    public const FUNKTIONEN = ['rezept' => 'Rezept oder Überweisung', 'termin' => 'Terminwunsch', 'praxis' => 'Mit der Praxis sprechen', 'fach' => 'Medizinisches Fachpersonal'];
    public const TASTEN = ['rezept' => '1', 'termin' => '2', 'praxis' => '3', 'fach' => '9'];
    public const TEXTE = [
        'rezept_menue' => ['Menü: Rezept oder Überweisung', 'Rezept oder Überweisung: die {taste}.'],
        'termin_menue' => ['Menü: Terminwunsch', 'Termin: die {taste}.'],
        'praxis_menue' => ['Menü: Mit der Praxis sprechen', 'Persönlich sprechen: die {taste}.'],
        'fach_menue' => ['Menü: Medizinisches Fachpersonal', 'Fachpersonal und Rettungsdienst: die {taste}.'],
        'fach_hinweis' => ['Ansage nach der Taste, bevor das rote Telefon klingelt', 'Diese Leitung ist nur für Arztpraxen, Kliniken, Apotheken, Pflege und Rettungsdienst. Missbräuchliche Nutzung wird nicht bearbeitet.'],
        'hinweis' => ['Hinweis auf die Aufnahme (vor den Fragen)', 'Ihre Angaben werden aufgezeichnet, sonst bitte auflegen. Sprechen Sie jeweils nach der Frage.'],
        'name' => ['Frage: Name', 'Ihr Vor- und Nachname?'],
        'geburtsdatum' => ['Frage: Geburtsdatum (nur bei unbekannter Nummer)', 'Ihr Geburtsdatum?'],
        'rueckrufnummer' => ['Frage: Rückrufnummer (nur ohne übertragene Nummer)', 'Bitte nennen Sie eine Rückrufnummer.'],
        'rezept_frage' => ['Frage: Rezept oder Überweisung', 'Welches Rezept oder welche Überweisung brauchen Sie?'],
        'termin_frage' => ['Frage: Terminwunsch', 'Worum geht es, und wann passt es Ihnen?'],
        'praxis_zu' => ['Taste „Praxis“ außerhalb der Telefonzeit', 'Leider sind wir gerade telefonisch nicht erreichbar.'],
        'danke' => ['Abschluss', 'Vielen Dank, auf Wiederhören.'],
        'ungueltig' => ['Falsche Taste', 'Diese Taste ist nicht belegt.'],
        'zu_notruf' => ['Geschlossen: Notfälle', 'In dringenden Fällen erreichen Sie den ärztlichen Bereitschaftsdienst unter 1 1 6, 1 1 7. Bei Lebensgefahr wählen Sie 1 1 2.'],
    ];
    /** Bausteine des Sprachablaufs (Kennung → Titel, Texte). */
    public const BAUSTEINE = [
        'e-menue' => ['Auswahl mit Tasten', ['rezept_menue', 'termin_menue', 'praxis_menue', 'fach_menue', 'ungueltig']],
        'e-rezept' => ['Rezept oder Überweisung', ['rezept_frage']],
        'e-termin' => ['Terminwunsch', ['termin_frage']],
        'e-person' => ['Name und Geburtsdatum', ['hinweis', 'name', 'geburtsdatum', 'rueckrufnummer', 'danke']],
        'e-praxis' => ['Mit der Praxis sprechen', ['praxis_zu']],
        'e-fach' => ['Rotes Telefon (Fachpersonal)', ['fach_hinweis']],
        'e-zu' => ['Vertretung und Wiederöffnung', ['zu_notruf']],
    ];
    public const MAX_TEXT = 600;

    public static function einstellungen(?array $cfg = null): array {
        $e = ($cfg ?? Anlage::laden())['kienzlefon']['einfach'] ?? [];
        $e = is_array($e) ? $e : [];
        $t = is_array($e['tasten'] ?? null) ? $e['tasten'] : [];
        $tasten = [];
        foreach (self::TASTEN as $f => $v) $tasten[$f] = array_key_exists($f, $t) && is_string($t[$f]) ? $t[$f] : $v;
        return ['an' => ($e['an'] ?? true) !== false, 'tasten' => $tasten, 'texte' => is_array($e['texte'] ?? null) ? array_filter($e['texte'], 'is_string') : []];
    }

    public static function text(array $e, string $name): string { return trim((string)($e['texte'][$name] ?? '')) ?: self::TEXTE[$name][1]; }

    /**
     * Formular eines Bausteins übernehmen: nur die gesendeten Teile (ablauf, taste[…], text[…]). Text gleich der Vorgabe = Vorgabe (leer).
     * Prüfung wie lib/kzf_einfach.py pruefen (das prüft beim Speichern der Anlage noch einmal).
     */
    public static function speichern(array $cfg, array $p): array {
        $e = self::einstellungen($cfg);
        if (isset($p['ablauf'])) $e['an'] = $p['ablauf'] === 'einfach';
        if (is_array($p['taste'] ?? null)) {
            foreach (self::TASTEN as $f => $_) {
                if (!array_key_exists($f, $p['taste'])) continue;
                $t = trim((string)$p['taste'][$f]);
                if ($t !== '' && !preg_match('/^[0-9]$/D', $t)) throw new \InvalidArgumentException('Taste für „' . self::FUNKTIONEN[$f] . '“: eine Ziffer von 0 bis 9 oder leer (= aus).');
                $e['tasten'][$f] = $t;
            }
            $belegt = array_values(array_filter($e['tasten'], fn($t) => $t !== ''));
            if (count($belegt) !== count(array_unique($belegt))) throw new \InvalidArgumentException('Jede Taste darf im Menü nur einmal vorkommen.');
            if ($e['tasten']['rezept'] === '' && $e['tasten']['termin'] === '') throw new \InvalidArgumentException('Mindestens „Rezept oder Überweisung“ oder „Terminwunsch“ braucht eine Taste.');
        }
        if (is_array($p['text'] ?? null)) {
            foreach ($p['text'] as $name => $v) {
                if (!is_string($name) || !isset(self::TEXTE[$name])) continue;
                $v = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)$v) ?? '');
                if (mb_strlen($v) > self::MAX_TEXT) throw new \InvalidArgumentException(self::TEXTE[$name][0] . ': höchstens ' . self::MAX_TEXT . ' Zeichen.');
                if ($v === '' || $v === self::TEXTE[$name][1]) unset($e['texte'][$name]); else $e['texte'][$name] = $v;
            }
        }
        $cfg['kienzlefon']['einfach'] = $e;
        return $cfg;
    }

    /** Vorab erzeugte Ansagen „geschlossen“ (lib/kzf_einfach.py): [{von, bis, text}] ab jetzt, höchstens $n. */
    public static function zuAbschnitte(int $n = 6): array {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/kienzlefon/einfach/zu.json'), true);
        $out = [];
        $jetzt = date('Y-m-d\TH:i');
        foreach ((array)($d['abschnitte'] ?? []) as $x) {
            if (!is_array($x) || !is_string($x['bis'] ?? null) || !is_string($x['von'] ?? null) || substr($x['bis'], 0, 16) <= $jetzt) continue;
            $out[] = ['von' => substr($x['von'], 0, 16), 'bis' => substr($x['bis'], 0, 16), 'text' => (string)($x['text'] ?? '')];
            if (count($out) >= $n) break;
        }
        return $out;
    }

    /** Sind die festen Ansagen erzeugt (sonst spielt das Telefon noch das bisherige Menü)? */
    public static function bereit(array $e): bool {
        foreach (self::TEXTE as $name => $_) {
            $f = str_ends_with($name, '_menue') ? substr($name, 0, -6) : '';
            if ($f !== '' && ($e['tasten'][$f] ?? '') === '') continue;
            if ($name === 'fach_hinweis') continue;      // darf fehlen (gleich bereit in lib/kzf_einfach.py)
            if (!is_file(Anlage::$data . '/kienzlefon/einfach/' . $name . '.ulaw')) return false;
        }
        return true;
    }
}
