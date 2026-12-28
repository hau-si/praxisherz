<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für andere Zeiten, Pausen, Höchstzahl, Abgeben, Personen, Arbeitsplätze und Geräte, unterbesetzt und „In T2med gesperrt“. Form und Regeln: Aktionen::EIGENE. */
final class ZeitenAktionen {
    /** Aktion → nötiges Recht. Andere Zeiten an einem Tag trägt ein, wer auch Zeiten sperren darf; online gehen sie erst, wenn jemand mit „einstellen“ sie bestätigt. */
    public const RECHTE = ['zeitplan-speichern' => 'einstellen', 'zeitplan-loeschen' => 'einstellen', 'woche-speichern' => 'einstellen', 'art-puffer' => 'einstellen', 'art-hoechstzahl' => 'einstellen', 'art-knapp' => 'einstellen', 'art-abgeben' => 'einstellen', 'art-bedarf' => 'einstellen',
        'personen-waehlen' => 'einstellen', 'person-speichern' => 'einstellen', 'person-schalten' => 'einstellen', 'person-loeschen' => 'einstellen', 't2med-gesperrt' => 'einstellen', 'art-schalter' => 'einstellen', 'art-bogen' => 'einstellen', 'erstvorstellung' => 'einstellen', 'blutabnahme' => 'einstellen',
        'tag-zeiten' => 'kalender', 'tag-wie-immer' => 'kalender', 'tag-besetzung' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $art = $f('art');
        $am = str_starts_with($f('aktion'), 'tag-') ? Zeit::tag($f('tag')) ?? throw new \InvalidArgumentException('Bitte den Tag angeben.') : '';
        $vorher = count(Termine::klaeren($k));
        switch ($f('aktion')) {
            case 'zeitplan-speichern':
                Zeitplaene::speichern($k, $art, $f('regel'), $in, $wer, ctype_digit($f('zeile')) ? (int)$f('zeile') : 0);
                return ['Andere Zeiten gespeichert.' . self::klaeren($k, $vorher), '/einstellungen?art=' . $art . '#zeiten'];
            case 'zeitplan-loeschen':
                $art = Zeitplaene::loeschen($k, ctype_digit($f('zeile')) ? (int)$f('zeile') : 0);
                return ['Zeile gelöscht. Vergebene Termine bleiben.' . self::klaeren($k, $vorher), '/einstellungen?art=' . $art . '#zeiten'];
            case 'woche-speichern':
                $was = self::besondereWoche($k, $in, $wer);
                return [$was . self::klaeren($k, $vorher), '/einstellungen#wochen'];
            case 'art-puffer':
                Terminarten::speichern($k, $art, self::pausen($in));
                return ['Gespeichert. Vergebene Termine bleiben, wie sie sind.', Aktionen::artSeite($art, $in)];
            case 'art-knapp':
                Besetzung::speichern($art, $in['knapp'] ?? null);
                return ['Gespeichert.', Aktionen::artSeite($art, $in)];
            case 'art-hoechstzahl':
                Obergrenze::speichern($art, $in);
                return ['Gespeichert. Vergebene Termine bleiben.', Aktionen::artSeite($art, $in)];
            case 'art-abgeben':
                Abgeben::speichern($art, $in);
                return ['Gespeichert. Vergebene Termine bleiben.', Aktionen::artSeite($art, $in)];
            case 'art-bedarf':
                Speicher::schreiben(static function () use ($k, $art, $in): void {
                    [$personen, $dazu, $bereich] = self::bedarf($in);
                    Ressourcen::bedarfSpeichern($k, $art, $personen, $dazu, !empty($in['je_person']), $bereich ? self::arbeitsplatz($bereich) : 0);
                });
                return ['Gespeichert. Vergebene Termine bleiben.' . self::klaeren($k, $vorher), Aktionen::artSeite($art, $in)];
            case 'art-schalter': return [ArtenListe::schalten($k, $in, $wer), '/einstellungen?art=' . $art . '#terminarten'];
            case 'art-bogen': return [Erstvorstellung::bogenWaehlen($art, $in), '/einstellungen?art=' . $art . '#terminarten'];
            case 'erstvorstellung':
                [$art, $neu] = Erstvorstellung::anlegen($k);
                return [$neu ? 'Erstvorstellung angelegt. Bitte jetzt die Zeiten eintragen.' : '„Erstvorstellung“ gab es schon. Sie ist jetzt für neue Patienten.', '/einstellungen?art=' . $art . '#wann'];
            case 'blutabnahme':
                [$art, $neu] = Blutabnahme::anlegen($k);
                return [$neu ? 'Blutabnahme angelegt, noch ausgeschaltet. Bitte die Zeiten eintragen und danach einschalten.' : '„Blutabnahme“ gab es schon. Dazu gehören jetzt die Zusatzwerte.', '/einstellungen?art=' . $art . '#wann'];
            case 'personen-waehlen':
                $logins = array_values(array_filter(is_array($in['logins'] ?? null) ? $in['logins'] : [], 'is_string'));
                if (!$logins) throw new \InvalidArgumentException('Bitte mindestens eine Person wählen.');
                $n = Ressourcen::ausKonten($logins, $k->personen());
                return [($n['neu'] ? 'Hinzugefügt: ' . Ressourcen::und($n['neu']) . '. Welche Terminart sie braucht, wählen Sie dort unter „Wer oder was gebraucht wird“.' : '') . ($n['nicht'] ? ' Nicht hinzugefügt: ' . Ressourcen::und($n['nicht']) . '. Diesen Namen gibt es hier schon.' : '') ?: 'Es hat sich nichts geändert.', '/einstellungen#personen'];
            case 'person-speichern':
                $neu = !ctype_digit($f('person'));
                Ressourcen::speichern($neu ? 0 : (int)$f('person'), $in, array_column($k->personen(), 'login'));
                return [($neu ? 'Hinzugefügt. Welche Terminart das braucht, wählen Sie dort unter „Wer oder was gebraucht wird“.' : 'Gespeichert.') . self::klaeren($k, $vorher), '/einstellungen#personen'];
            case 'person-schalten':
                $n = Ressourcen::schalten((int)$f('person'), $f('an') === '1');
                return [$f('an') === '1' ? 'Eingeschaltet.' : 'Ausgeschaltet.' . ($n ? ($n === 1 ? ' Ein vergebener Termin dort bleibt.' : ' ' . $n . ' vergebene Termine dort bleiben.') : ''), '/einstellungen#personen'];
            case 'person-loeschen':
                Ressourcen::loeschen((int)$f('person'));
                return ['Eintrag gelöscht.', '/einstellungen#personen'];
            case 't2med-gesperrt':
                T2medSperre::bestaetigenPosten(array_values(array_filter(is_array($in['posten'] ?? null) ? $in['posten'] : [], 'is_string')), $wer, Oeffnung::paket($k));
                return ['Gemerkt: in T2med gesperrt.', Zeit::tag($f('von_tag')) !== null ? '/?tag=' . $f('von_tag') : '/einstellungen#zeiten'];
            case 'tag-zeiten':
                $n = Zeitplaene::tagSetzen($k, $am, is_array($in['zeiten'] ?? null) ? $in['zeiten'] : [], $wer);
                return [$n ? 'Zeiten für diesen Tag gespeichert.' . self::klaeren($k, $vorher) : 'Es hat sich nichts geändert.', '/?tag=' . $am];
            case 'tag-wie-immer':
                Zeitplaene::tagWieImmer($k, $am);
                return ['Es gelten wieder die gewohnten Zeiten.' . self::klaeren($k, $vorher), '/?tag=' . $am];
            case 'tag-besetzung':
                Besetzung::setzen($am, $f('wie'), $wer);
                return ['', '/?tag=' . $am];                                                       // der Streifen sagt es selbst
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Eintrag zum gewählten Bereich der Basis; einen gelöschten darf nur behalten, wer ihn schon hat. */
    private static function arbeitsplatz(int $bereich): int {
        $name = Dienstplan::bereiche()[$bereich] ?? null;
        if ($name === null && !Speicher::zahl('SELECT COUNT(*) FROM ressourcen WHERE bereich = CAST(? AS INTEGER)', [$bereich])) throw new \InvalidArgumentException('Diesen Arbeitsplatz gibt es nicht mehr. Bitte die Seite neu laden.');
        return Ressourcen::arbeitsplatz($bereich, (string)$name);
    }

    /** Auswahl unter „Wer oder was gebraucht wird“. @return array{0:list<int>, 1:list<int>, 2:int} Personen, Räume und Geräte, Arbeitsplatz als Nummer des Bereichs in der Basis (0 = keiner) */
    public static function bedarf(array $in): array {
        $ids = static fn(string $f): array => array_values(array_map('intval', array_filter(is_array($in[$f] ?? null) ? $in[$f] : [], static fn(mixed $x): bool => is_string($x) && ctype_digit($x) && strlen($x) < 9)));
        return [$ids('personen'), $ids('dazu'), is_string($in['platz'] ?? null) && ctype_digit($in['platz']) && strlen($in['platz']) < 9 ? (int)$in['platz'] : 0];
    }

    /** Angaben aus „Pausen und Luft“; auch für die Vorschau. @return array<string,mixed> */
    public static function pausen(array $in): array {
        $o = array_intersect_key($in, ['puffer_vor' => 1, 'puffer_nach' => 1, 'takt' => 1]);
        if (array_key_exists('luft', $in)) $o['luft'] = empty($in['luft_an']) ? '0' : $in['luft'];
        return $o;
    }

    /** Ein Feld der Tabelle „Besondere Wochen“; gespeichert wird immer die Zeile dieser Terminart (Zeitplaene). @return string Meldung */
    private static function besondereWoche(\PraxisherzModul $k, array $in, string $wer): string {
        [$art, $regel, $wie] = BesondereWochenAnsicht::angaben($in);
        $name = '„' . $art['name'] . '“ ' . BesondereWochenAnsicht::WANN[$regel] . ': ';
        if ($wie !== 'immer') { Zeitplaene::speichern($k, (string)$art['kennung'], $regel, BesondereWochenAnsicht::felder($in, $wie), $wer); return $name . ($wie === 'keine' ? 'keine Termine.' : 'andere Zeiten.') . ' Vergebene Termine bleiben.'; }
        if ($id = BesondereWochenAnsicht::zeileVon((string)$art['kennung'], $regel)) Zeitplaene::loeschen($k, $id);
        return $name . 'wie immer.' . ($id ? ' Vergebene Termine bleiben.' : '');
    }

    private static function klaeren(\PraxisherzModul $k, int $vorher): string {
        $n = count(Termine::klaeren($k));
        return $n > $vorher ? ' Bitte klären: ' . ($n === 1 ? 'Ein vergebener Termin passt' : $n . ' vergebene Termine passen') . ' nicht mehr dazu.' : '';
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen: Das Formular steht wieder offen da, die Eingaben trägt die Basis wieder ein. */
    public static function zurueck(array $in, \Throwable $e): string {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        if ($f('aktion') === 'tag-zeiten' && Zeit::tag($f('tag')) !== null) return '/?tag=' . $f('tag') . '&andere=1#andere';
        if ($f('aktion') === 'personen-waehlen') return '/einstellungen?person=neu#person';
        if (str_starts_with($f('aktion'), 'person-')) return '/einstellungen' . ($f('aktion') === 'person-speichern' ? '?person=' . (ctype_digit($f('person')) ? $f('person') : 'neu') . '#person' : '#personen');
        if (Zeit::tag($f('von_tag')) !== null || !preg_match('/^[a-z0-9]{1,30}$/D', $f('art'))) return '';
        if ($f('aktion') === 'woche-speichern') return isset(Zeitplan::WIEDER[$f('regel')]) ? '/einstellungen?wochen=' . $f('art') . '.' . $f('regel') . '#woche' : '/einstellungen#wochen';
        if ($f('aktion') === 'art-bogen') return '/einstellungen?art=' . $f('art') . '#terminarten';
        if ($f('aktion') === 'art-schalter') return '/einstellungen?art=' . $f('art') . (isset(ArtenListe::WO[$f('wo')]) ? '&schritt=' . $f('wo') : '') . '#terminarten';
        if ($f('aktion') !== 'zeitplan-speichern') return Aktionen::artSeite($f('art'), $in);
        $neu = $f('regel') === 'normal' ? 'ab' : $f('regel');
        return '/einstellungen?art=' . $f('art') . (ctype_digit($f('zeile')) && $f('zeile') !== '0' ? '&zeile=' . $f('zeile') : (preg_match('/^[a-z_]{1,20}$/D', $neu) ? '&neu=' . $neu : '')) . '#zeile';
    }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
