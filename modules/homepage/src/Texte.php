<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Texte und Anzeige auf der Homepage (Wunsch des Nutzers 21.12.2026: Einstellungen aus WordPress ins Modul). Gespeichert werden nur Abweichungen
 * vom Standard; das Plugin (ab TEXTE_AB) prüft alles erneut und setzt für Fehlendes seinen eingebauten Standardtext ein. Nur reiner Text.
 * Angaben direkt am Kurzcode gehen in WordPress vor.
 */
final class Texte {
    /** Ab dieser Plugin-Version gelten die Texte und der Platz des Kastens aus Praxisherz. */
    public const TEXTE_AB = '0.12.0';
    /** Kürzeste Einwilligung in Zeichen (gleich PRAXISHERZ_TEXT_EINWILLIGUNG im Plugin). */
    public const EINWILLIGUNG_MIN = 20;
    /** Teil => [Überschrift, wo er erscheint]. */
    public const TEILE = [
        'anfrage' => ['Texte der Online-Anfrage', 'schwebender Knopf und [praxisherz_anfrage]'],
        'bewertung' => ['Texte zur Bewertung', 'schwebender Knopf und [praxisherz_bewertung]'],
        'oeffnung' => ['Texte der Öffnungszeiten', '[praxisherz_oeffnungszeiten]'],
        'urlaub' => ['Texte der Urlaubsliste', '[praxisherz_urlaube]'],
        'stellen' => ['Texte zu Stellen, Lehrpraxis und Bewerbung', '[praxisherz_stellen] und [praxisherz_lehrpraxis]'],
        'kasten' => ['Platz des Kastens', 'Mitteilungen auf der Startseite'],
    ];
    /**
     * Teil => Stelle auf der Homepage => Kennung => [Bezeichnung, Standardtext, höchste Länge, Art]. Art 0 = nie leer (leer = Standard),
     * 1 = darf leer sein, 2 = Einwilligung (nie leer). Kennungen, Standardtexte, Längen und Arten gleich PRAXISHERZ_TEXTE im Plugin (Test).
     */
    public const KATALOG = [
        'anfrage' => [
            'Schwebender Knopf und Fenster' => [
                'af_knopf' => ['Knopf unten rechts', '', 60, 1],
                'af_fenster' => ['Überschrift des Fensters', 'Anfrage an die Praxis', 80, 0],
            ],
            'Kacheln: Titel und kleine Zeile darunter' => [
                'af_frage' => ['Frage über den Kacheln', 'Wie können wir Ihnen helfen?', 100, 0],
                'af_frage_klein' => ['Zusatz zur Frage', 'Mehreres möglich.', 60, 1],
                'af_termin' => ['Termin', 'Termin buchen', 40, 0],
                'af_termin_klein' => ['Termin, kleine Zeile', 'öffnet die Terminbuchung in neuer Seite', 80, 1],
                'af_neu' => ['Neue Patienten', 'Ich bin neu in der Praxis', 40, 0],
                'af_neu_klein' => ['Neue Patienten, kleine Zeile', 'Termin zur Erstvorstellung', 80, 1],
                'af_rezept' => ['Rezept', 'Rezept', 40, 0],
                'af_rezept_klein' => ['Rezept, kleine Zeile', 'Folgerezept anfragen', 80, 1],
                'af_ueberweisung' => ['Überweisung', 'Überweisung', 40, 0],
                'af_ueberweisung_klein' => ['Überweisung, kleine Zeile', 'zu einer oder mehreren Fachrichtungen', 80, 1],
                'af_sonstiges' => ['Sonstiges', 'Sonstiges', 40, 0],
                'af_sonstiges_klein' => ['Sonstiges, kleine Zeile', 'Nachricht an die Praxis', 80, 1],
            ],
            'Im Formular' => [
                'af_rezept_frage' => ['Überschrift Rezept', 'Rezept – welche Medikamente?', 100, 0],
                'af_ueberweisung_frage' => ['Überschrift Überweisung', 'Überweisung – zu welcher Fachrichtung?', 100, 0],
                'af_sonstiges_frage' => ['Überschrift Sonstiges', 'Ihr Anliegen', 100, 0],
                'af_abgabe' => ['Frage zur Abgabe des Rezepts', 'Wie möchten Sie das Rezept?', 100, 0],
                'af_abgabe_karte' => ['Auswahl E-Rezept', 'E-Rezept auf die Versichertenkarte', 100, 0],
                'af_abgabe_abholen' => ['Auswahl Abholen', 'In der Praxis abholen', 100, 0],
                'af_ueberweisung_hinweis' => ['Hinweis zur Überweisung', 'Die Überweisung liegt dann zur Abholung in der Praxis bereit.', 200, 1],
                'af_hinweis' => ['Hinweis für Notfälle und Antwortzeit', 'Kein Notfallkontakt: Im Notfall 112, außerhalb der Sprechzeiten 116 117. Wir melden uns in der Regel am nächsten Werktag.', 400, 0],
                'af_einwilligung' => ['Einwilligung (am Pflichthaken)', 'Ich bin Patientin oder Patient der Praxis und willige ein, dass meine Angaben verschlüsselt an die Praxis übertragen und dort bearbeitet werden.', 800, 2],
                'af_einwilligung_termin' => ['Einwilligung beim Akuttermin (am Pflichthaken)', 'Ich willige ein, dass diese Angaben verschlüsselt an die Praxis übertragen und dort bearbeitet werden.', 800, 2],
                'af_senden' => ['Knopf zum Absenden', 'Anfrage senden', 40, 0],
                'af_senden_mehrere' => ['Knopf bei mehreren Anliegen ({n} = Anzahl)', '{n} Anliegen senden', 40, 0],
                'af_schloss' => ['Neben dem Knopf', 'verschlüsselt übertragen', 60, 1],
            ],
            'Nach dem Absenden' => [
                'af_fertig' => ['Bestätigung', 'Vielen Dank, Ihre Anfrage ist angekommen.', 150, 0],
                'af_nummer' => ['Vor der Vorgangsnummer', 'Ihre Vorgangsnummer:', 80, 0],
                'af_fertig_text' => ['Satz hinter der Vorgangsnummer', 'Wir melden uns, wenn sie bearbeitet ist.', 300, 1],
                'af_weiter' => ['Knopf für ein weiteres Anliegen', '+ Weiteres Anliegen', 40, 0],
                'af_weiter_klein' => ['Erklärung unter dem Knopf', '„Weiteres Anliegen“ behält Name, Geburtsdatum und Telefon – Sie füllen nur das neue Anliegen aus.', 200, 1],
            ],
            'Meldungen, wenn etwas nicht geht' => [
                'af_wahl' => ['Kein Anliegen angekreuzt', 'Bitte oben mindestens ein Anliegen ankreuzen.', 200, 0],
                'af_fehler' => ['Senden gescheitert', 'Die Anfrage ließ sich nicht senden. Bitte erneut versuchen oder rufen Sie uns an.', 300, 0],
                'af_voll' => ['Zu viele offene Anfragen', 'Zurzeit sind keine Online-Anfragen möglich. Bitte rufen Sie uns an.', 300, 0],
                'af_viele' => ['Zu viele Anfragen von einem Anschluss', 'Von diesem Anschluss kamen heute schon viele Anfragen. Bitte rufen Sie uns an.', 300, 0],
                'af_ohne_skript' => ['Browser ohne JavaScript', 'Für die Online-Anfrage bitte JavaScript einschalten oder rufen Sie uns an.', 300, 0],
            ],
        ],
        'bewertung' => [
            'Knopf auf der Homepage' => [
                'be_knopf' => ['Beschriftung', Bewertung::TEXT, Bewertung::TEXT_MAX, 0],
            ],
            'Kachel in der Online-Anfrage' => [
                'af_feedback' => ['Kachel', 'Praxis bewerten', 40, 0],
                'af_feedback_klein' => ['Kleine Zeile darunter', 'Lob, Kritik, Anregungen – anonym, öffnet in neuer Seite', 100, 1],
            ],
        ],
        'oeffnung' => [
            'Karte mit den Öffnungszeiten' => [
                'oe_titel' => ['Überschrift', 'Öffnungszeiten', 80, 1],
                'oe_offen' => ['Während der Sprechzeiten', 'Jetzt geöffnet', 60, 0],
                'oe_pause' => ['Zwischen zwei Sprechzeiten', 'Mittagspause', 60, 0],
                'oe_zu' => ['Außerhalb der Sprechzeiten', 'Gerade geschlossen', 60, 0],
                'oe_dienst' => ['Bereitschaftsdienst (danach folgt „jetzt“ oder „heute ab …“)', 'Ärztlicher Bereitschaftsdienst', 80, 0],
            ],
        ],
        'urlaub' => [
            'Liste der Praxisurlaube' => [
                'ur_titel' => ['Überschrift', 'Praxisurlaub', 80, 1],
                'ur_vertretung' => ['Vor den Vertretungspraxen', 'Vertretung:', 60, 0],
                'ur_leer' => ['Wenn kein Urlaub ansteht', 'Derzeit ist kein Urlaub geplant.', 200, 0],
            ],
        ],
        'stellen' => [
            'Liste der Stellen' => [
                'st_titel' => ['Überschrift', 'Offene Stellen', 80, 1],
                'st_leer' => ['Wenn keine Stelle frei ist', 'Zurzeit sind keine Stellen ausgeschrieben. Initiativbewerbungen sind willkommen.', 300, 0],
            ],
            'Lehrpraxis (Blockpraktikum, Famulatur, PJ)' => [
                'le_titel' => ['Überschrift', 'Lehrpraxis', 80, 1],
                'le_text' => ['Satz unter der Überschrift', 'Studierende sind bei uns herzlich willkommen.', 300, 1],
                'le_leer' => ['Wenn kein Lehrplatz angeboten wird (nur [praxisherz_lehrpraxis])', 'Zurzeit bieten wir keine Lehrplätze an.', 300, 0],
                'le_woche' => ['Wenn Wochen frei sind ({datum} = erster Tag)', 'nächste freie Woche ab {datum}', 80, 0],
                'le_anfrage' => ['Sonst', 'auf Anfrage', 60, 0],
                'le_alle' => ['Link zurück zur Liste', 'Zur Übersicht', 60, 0],
            ],
            'Seite einer Stelle' => [
                'st_aufgaben' => ['Überschrift Aufgaben', 'Ihre Aufgaben', 60, 0],
                'st_profil' => ['Überschrift Profil', 'Ihr Profil', 60, 0],
                'st_bieten' => ['Überschrift Angebot', 'Wir bieten', 60, 0],
                'st_kontakt' => ['Vor der Ansprechperson', 'Ihre Ansprechperson:', 60, 0],
                'st_alle' => ['Link zurück zur Liste', 'Alle Stellen', 60, 0],
            ],
            'Bewerbungsformular' => [
                'bw_titel' => ['Überschrift', 'Jetzt bewerben', 80, 0],
                'bw_senden' => ['Knopf zum Absenden', 'Bewerbung senden', 40, 0],
                'bw_einwilligung' => ['Einwilligung (am Pflichthaken)', 'Ich bin einverstanden, dass die Praxis meine Angaben und Unterlagen für dieses Bewerbungsverfahren verarbeitet. Bei einer Absage werden sie nach sechs Monaten gelöscht.', 800, 2],
                'bw_hinweis' => ['Hinweis zur Verschlüsselung', 'Ihre Bewerbung wird in Ihrem Browser verschlüsselt; nur die Praxis kann sie lesen.', 300, 1],
                'bw_fertig' => ['Bestätigung', 'Vielen Dank!', 80, 0],
                'bw_fertig_text' => ['Satz danach', 'Ihre Bewerbung ist bei uns angekommen. Wir melden uns bei Ihnen.', 300, 1],
            ],
            'Fragen im Formular' => [
                'bw_vorname' => ['Vorname', 'Vorname', 60, 0],
                'bw_nachname' => ['Nachname', 'Nachname', 60, 0],
                'bw_email' => ['E-Mail', 'E-Mail', 60, 0],
                'bw_telefon' => ['Telefon (Stellen)', 'Telefon', 60, 0],
                'bw_handy' => ['Handynummer (Lehrpraxis)', 'Handynummer', 60, 0],
                'bw_uni' => ['Universität', 'Universität', 60, 0],
                'bw_semester' => ['Semester', 'Semester', 60, 0],
                'bw_adresse' => ['Anschrift', 'Anschrift', 60, 0],
                'bw_famulatur' => ['Nur Famulatur', 'Die wievielte Famulatur ist es?', 100, 0],
                'bw_wochen' => ['Auswahl der Wochen', 'Wann möchten Sie kommen? (nur freie Wochen)', 100, 0],
                'bw_mehr' => ['Weitere Wochen aufklappen', 'Weitere Wochen', 60, 0],
                'bw_zeitraum' => ['Zeitraum als freier Text (PJ oder nichts frei)', 'Wann möchten Sie kommen?', 100, 0],
                'bw_fach' => ['Fachgebiet (ärztliche Stellen)', 'Fachgebiet', 60, 0],
                'bw_monate' => ['Bisherige Weiterbildung', 'Wie viele Monate Weiterbildung haben Sie schon?', 100, 0],
                'bw_ab' => ['Beginn (ärztliche Stellen)', 'Ab wann?', 60, 0],
                'bw_umfang' => ['Umfang (ärztliche Stellen)', 'Umfang', 60, 0],
                'bw_ziele' => ['Ziele (Famulatur, Blockpraktikum, Weiterbildung)', 'Ihre persönlichen Ziele', 100, 0],
                'bw_nachricht' => ['Nachricht', 'Ihre Nachricht', 100, 0],
                'bw_dateien' => ['Unterlagen zu einer Stelle', 'Lebenslauf und Zeugnisse', 100, 0],
                'bw_unterlagen' => ['Unterlagen zur Lehrpraxis', 'Unterlagen', 100, 0],
                'bw_freiwillig' => ['Zusatz an freiwilligen Fragen', '(freiwillig)', 30, 1],
            ],
            'Danke und Einwilligung bei der Lehrpraxis' => [
                'le_einwilligung' => ['Einwilligung (am Pflichthaken)', 'Ich bin einverstanden, dass die Praxis meine Angaben und Unterlagen für diese Bewerbung und die Planung des Lehrplatzes verarbeitet.', 800, 2],
                'le_fertig_text' => ['Satz nach dem Absenden', 'Ihre Bewerbung ist bei uns angekommen. Wir prüfen den Zeitraum und melden uns bei Ihnen.', 300, 1],
            ],
            'Meldungen, wenn etwas nicht geht' => [
                'bw_link' => ['Internetadresse in einem Textfeld', 'Bitte ohne Internetadressen.', 150, 0],
                'bw_woche_fehlt' => ['Keine Woche gewählt', 'Bitte mindestens eine Woche wählen.', 150, 0],
                'bw_woche_viele' => ['Zu viele Wochen gewählt ({zahl} = höchstens)', 'Bitte höchstens {zahl} Wochen wählen.', 150, 0],
                'bw_datei_link' => ['Internetadresse im Namen einer Datei', 'Bitte die Datei umbenennen, der Name sieht wie eine Internetadresse aus:', 150, 0],
                'bw_fehler' => ['Senden gescheitert', 'Die Bewerbung ließ sich nicht senden. Bitte erneut versuchen.', 300, 0],
                'bw_voll' => ['Zu viele offene Bewerbungen', 'Zurzeit sind keine Bewerbungen über die Homepage möglich. Bitte schicken Sie sie per E-Mail.', 300, 0],
                'bw_viele' => ['Zu viele Bewerbungen von einem Anschluss', 'Von diesem Anschluss kamen heute schon mehrere Bewerbungen. Bitte schicken Sie weitere per E-Mail.', 300, 0],
            ],
        ],
    ];
    public const LAGEN = ['vor' => 'vor dem Element', 'anfang' => 'am Anfang im Element', 'ende' => 'am Ende im Element', 'nach' => 'nach dem Element'];
    /** Erlaubter CSS-Selektor (gleich praxisherz_hinweise_ziel_gueltig im Plugin). */
    public const ZIEL = '/^[A-Za-z0-9#.\-_ >:\[\]=",*]{0,200}$/D';

    /** @return array<string,array{0:string,1:string,2:int,3:int}> alle Texte eines Teils bzw. aller Teile */
    public static function felder(string $teil = ''): array {
        $o = [];
        foreach (self::KATALOG as $t => $stellen) if ($teil === '' || $teil === $t) foreach ($stellen as $f) $o += $f;
        return $o;
    }

    /** Liste, wie sie im Plugin steht (ohne die Beschriftung der Bewertung, die mit der Bewertung selbst übertragen wird). */
    public static function fuerPlugin(): array {
        return array_map(static fn(array $f): array => array_slice($f, 1), array_diff_key(self::felder(), ['be_knopf' => 1]));
    }

    /** @return array<string,string> gespeicherte Abweichungen */
    private static function eigene(): array {
        $d = json_decode(Speicher::wert('texte'), true);
        return is_array($d) ? array_filter(array_intersect_key($d, self::felder()), 'is_string') : [];
    }

    public static function text(string $k): string {
        return $k === 'be_knopf' ? Bewertung::einstellungen()['text'] : (self::eigene()[$k] ?? self::felder()[$k][1]);
    }

    /** Neben dem Akuttermin und neben „Termin buchen“ steht statt des Standardtexts dies (gleich praxisherz_anfrage_termin_link im Plugin, Test). */
    public const NEBEN_AKUT = ['af_termin' => 'Andere Termine', 'af_termin_klein' => 'z. B. Vorsorge oder Impfung, öffnet neue Seite'];

    /** Steht auf der Homepage etwas, das sich gleich dort buchen lässt? */
    public static function neben(): bool { return Termine::sichtbar() || Termine::arten(); }

    /** Text der Kachel zur Terminbuchung, wie er gerade auf der Homepage steht. */
    public static function terminKachel(): string {
        $t = self::text('af_termin');
        return self::neben() && $t === self::felder()['af_termin'][1] ? self::NEBEN_AKUT['af_termin'] : $t;
    }

    /** Zahl der Abweichungen vom Standard in einem Teil. */
    public static function geaendert(string $teil): int {
        $n = 0;
        foreach (self::felder($teil) as $k => $f) if (self::text($k) !== $f[1]) $n++;
        if ($teil === 'urlaub' && self::urlaub() !== ['monate' => 12, 'vertretung' => true]) $n++;
        if ($teil === 'kasten' && !in_array(self::kasten(), [null, ['ziel' => '', 'lage' => 'anfang']], true)) $n++;
        return $n;
    }

    /** Eingabe prüfen: eine Zeile reiner Text; leer = Standard (Art 0), leer (Art 1) oder Fehler (Einwilligung). */
    public static function pruefen(string $k, string $w): string {
        [$name, $standard, $max, $art] = self::felder()[$k];
        if (!mb_check_encoding($w, 'UTF-8')) throw new \InvalidArgumentException('„' . $name . '“ enthält ungültige Zeichen.');
        $w = (string)preg_replace('/[\x00-\x1F\x7F\x{0080}-\x{009F}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]+/u', ' ', $w);
        $w = trim((string)preg_replace('/\s+/u', ' ', $w));
        if (preg_match('/[<>]/', $w)) throw new \InvalidArgumentException('„' . $name . '“: nur reiner Text, ohne < und >.');
        if (mb_strlen($w) > $max) throw new \InvalidArgumentException('„' . $name . '“ darf höchstens ' . $max . ' Zeichen haben.');
        $leer = !preg_match('/[\p{L}\p{N}]/u', $w);
        if ($art === 2 && ($leer || strlen($w) < self::EINWILLIGUNG_MIN)) throw new \InvalidArgumentException('Die Einwilligung darf nicht leer sein (mindestens ' . self::EINWILLIGUNG_MIN . ' Zeichen).');
        return $leer ? ($art === 1 ? '' : $standard) : $w;
    }

    /** Einen Teil speichern: erst alles prüfen, dann schreiben. Nicht mitgeschickte Texte bleiben. Liefert true, wenn sich eine Einwilligung geändert hat. */
    public static function speichern(string $teil, array $in): bool {
        if ($teil === 'kasten') { self::kastenSpeichern((string)($in['ziel'] ?? ''), (string)($in['lage'] ?? '')); return false; }
        if (!isset(self::KATALOG[$teil])) throw new \InvalidArgumentException('Unbekannter Bereich.');
        $eigene = self::eigene();
        $texte = is_array($in['t'] ?? null) ? $in['t'] : [];
        $recht = false;
        $knopf = null;
        foreach (self::felder($teil) as $k => $f) {
            if (!is_string($texte[$k] ?? null)) continue;
            $w = self::pruefen($k, $texte[$k]);
            if ($k === 'be_knopf') { $knopf = $w; continue; }
            if ($f[3] === 2 && $w !== $f[1] && $w !== self::text($k)) $recht = true;
            if ($w === $f[1]) unset($eigene[$k]); else $eigene[$k] = $w;
        }
        $urlaub = null;
        if ($teil === 'urlaub' && isset($in['monate'])) {     // ohne Zeitraum bleibt auch das Häkchen, wie es ist
            $m = (string)$in['monate'];
            if (!preg_match('/^[0-9]{1,2}$/D', $m) || (int)$m < 1 || (int)$m > 24) throw new \InvalidArgumentException('Der Zeitraum muss zwischen 1 und 24 Monaten liegen.');
            $urlaub = ['monate' => (int)$m, 'vertretung' => !empty($in['vertretung'])];
        }
        if ($knopf !== null) Bewertung::beschriften($knopf);
        if ($urlaub !== null) Speicher::setzen('urlaub_anzeige', (string)json_encode($urlaub));
        Speicher::setzen('texte', (string)json_encode((object)$eigene, JSON_UNESCAPED_UNICODE));
        return $recht;
    }

    /** @return array{monate:int,vertretung:bool} Vorgabe der Urlaubsliste */
    public static function urlaub(): array {
        $d = json_decode(Speicher::wert('urlaub_anzeige'), true);
        return ['monate' => max(1, min(24, (int)($d['monate'] ?? 12))), 'vertretung' => ($d['vertretung'] ?? true) !== false];
    }

    /** Platz des Kastens, oder null, solange WordPress ihn noch nicht gemeldet hat (dann gilt der dort eingestellte). @return ?array{ziel:string,lage:string} */
    public static function kasten(): ?array {
        return self::kastenPruefen(json_decode(Speicher::wert('kasten'), true));
    }

    private static function kastenPruefen(mixed $d): ?array {
        return is_array($d) && is_string($d['ziel'] ?? null) && preg_match(self::ZIEL, $d['ziel']) && is_string($d['lage'] ?? null) && isset(self::LAGEN[$d['lage']])
            ? ['ziel' => $d['ziel'], 'lage' => $d['lage']] : null;
    }

    private static function kastenSpeichern(string $ziel, string $lage): void {
        if (self::kasten() === null) throw new \InvalidArgumentException('Der Platz steht noch in WordPress. Er wird mit Plugin ' . self::TEXTE_AB . ' bei der nächsten Übertragung übernommen.');
        $k = self::kastenPruefen(['ziel' => trim($ziel), 'lage' => $lage]);
        if ($k === null) throw new \InvalidArgumentException('Diese Stelle ist ungültig. Beispiel: #aktuelles (höchstens 200 Zeichen).');
        Speicher::setzen('kasten', (string)json_encode($k));
    }

    /** Beim ersten Mal den in WordPress eingestellten Platz übernehmen (das Plugin meldet ihn in jeder Antwort); danach gilt nur Praxisherz. */
    public static function kastenUebernehmen(mixed $gemeldet): bool {
        $k = self::kastenPruefen($gemeldet);
        if ($k === null || self::kasten() !== null) return false;
        Speicher::setzen('kasten', (string)json_encode($k));
        return true;
    }

    /** Für die Übertragung: nur Abweichungen vom Standard, Urlaubsliste und (sobald übernommen) der Platz des Kastens. */
    public static function fuerHomepage(): array {
        $k = self::kasten();
        return ['texte' => (object)self::eigene(), 'urlaub_anzeige' => self::urlaub()] + ($k !== null ? ['kasten' => $k] : []);
    }

    /** Plugin-Version in WordPress, wenn sie zu alt für die Texte ist ('?' = unbekannt), sonst ''. */
    public static function pluginZuAlt(): string {
        if (!Homepage::eingerichtet()) return '';
        $v = (string)(Homepage::pluginStand()['version'] ?? '');
        return $v === '' ? '?' : (version_compare($v, self::TEXTE_AB, '<') ? $v : '');
    }
}
