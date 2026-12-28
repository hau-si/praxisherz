<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Mitgelieferte Fragebögen (eigene Texte, in Vorlagen frei änderbar). Der CAT-Test ist nur als Gerüst dabei: Sein Wortlaut ist
 * urheberrechtlich geschützt; die Praxis trägt ihn selbst ein, wenn sie ihn verwenden darf. Bis dahin ist das Muster ausgeschaltet.
 */
final class Muster {
    private static function wahl(array $texte): array { return array_map(static fn($t) => ['text' => $t, 'punkte' => 0], $texte); }

    /** Hinweis und die drei Fragen mit dem Wortlaut der Basis (auch für den Editor: „Einwilligungen einfügen“). Ein „Ja“ gilt nur mit Unterschrift. @return list<array> */
    public static function einwilligungen(): array {
        if (!class_exists('PraxisherzDaten')) return [];
        $o = [['id' => 'einwinfo', 'typ' => 'info', 'frage' => 'E-Mail, SMS und Erinnerungen', 'text' => \PraxisherzDaten::HINWEIS]];
        foreach (['einw' => ['einwilligung', 'E-Mail'], 'einwsms' => ['einwilligung_sms', 'SMS'], 'einwerin' => ['einwilligung_erinnerung', 'Erinnerungen']] as $id => [$feld, $kurz])
            $o[] = ['id' => $id, 'typ' => 'auswahl', 'frage' => \PraxisherzDaten::FRAGEN[Boegen::EINW_FELDER[$feld]], 'pflicht' => false, 'kurz' => 'Einwilligung ' . $kurz, 'akte' => true, 'optionen' => self::wahl(['Ja', 'Nein']), $feld => ['ja', 'nein']];
        return $o;
    }

    /**
     * Fertige Gruppen für den Editor: bewährte Fragen aus den mitgelieferten Bögen (gleicher Wortlaut), Rauchen und Größe/Gewicht als eigene Karten.
     * @return list<array{name:string, bausteine:list<array>}>
     */
    public static function gruppen(): array {
        $alle = self::dateien();
        $aus = static fn(string $muster, array $ids): array => array_map(static function (array $b): array { unset($b['eintrag'], $b['abschnitt']); return $b; },
            array_values(array_filter($alle[$muster]['bausteine'] ?? [], static fn($b) => in_array($b['id'] ?? '', $ids, true))));
        $g = ['Einwilligungen (E-Mail, SMS, Erinnerungen)' => self::einwilligungen(), 'Telefon und E-Mail' => $aus('aufnahmelang', ['baszr34t', 'b78s7d2c']), 'Anschrift' => $aus('privat', ['strasse', 'plz', 'ort']),
            'Notfallkontakt' => $aus('aufnahmelang', ['notfallname', 'notfalltel']), 'Beruf' => $aus('aufnahmelang', ['beruf', 'berufstd', 'berufhaltung']),
            'Erkrankungen und Operationen' => $aus('aufnahmelang', ['erkr', 'erkrw', 'op', 'opw']), 'Medikamente' => $aus('aufnahmelang', ['med', 'medw']), 'Allergien' => $aus('aufnahmelang', ['all', 'allw']),
            'Schwangerschaft' => $aus('aufnahmelang', ['schw']), 'Rauchen' => [['id' => 'rauchen', 'typ' => 'rauchen']], 'Größe und Gewicht' => [['id' => 'koerper', 'typ' => 'koerper']], Vorsorge::NAME => Vorsorge::fragen(),
            'Unterschrift' => $aus('aufnahmelang', ['unterschrift'])];
        $o = [];
        foreach ($g as $name => $liste) if ($liste) $o[] = ['name' => $name, 'bausteine' => $liste];
        return $o;
    }

    /** @return array<string, array{titel:string, kurz:string, aktiv:bool, einleitung:string, bausteine:list<array>, wertung:array}> */
    public static function alle(): array {
        return self::gegliedert(self::eingebaut()) + self::dateien();
    }

    /** Alle Muster in der früher ausgelieferten Reihenfolge, ohne Abschnitte (Gliederung). */
    public static function roh(): array { return self::eingebaut() + self::ausDateien(); }

    /** Liegt eine geladene Fassung dieses Musters bereit (Zusatz)? Für den Hinweis im Editor. */
    public static function geladen(string $schluessel): bool { return Zusatz::muster($schluessel) !== null; }

    private static function gegliedert(array $muster): array {
        foreach ($muster as $k => &$m) $m['bausteine'] = Gliederung::anwenden($m['bausteine'], (string)$k) ?? $m['bausteine'];
        return $muster;
    }

    public static function dateien(): array { return self::gegliedert(self::ausDateien()); }

    /**
     * Muster aus dem Ordner „muster“ des Moduls (Dateien im Austauschformat „praxisherz-fragebogen“, wie sie der Export unter Vorlagen
     * erzeugt). Sie werden ausgeschaltet angelegt: Die Praxis sieht sie durch, passt sie an (z. B. den Text ihrer Verrechnungsstelle) und
     * schaltet sie dann ein. Unlesbare Dateien werden übergangen. Eine geladene Fassung (Zusatz) geht vor.
     */
    private static function ausDateien(): array {
        $aus = [];
        foreach (self::DATEIEN as $schluessel) {
            $d = Zusatz::muster($schluessel) ?? json_decode((string)@file_get_contents(dirname(__DIR__) . '/muster/' . $schluessel . '.json'), true);
            if (!is_array($d) || ($d['format'] ?? '') !== 'praxisherz-fragebogen' || !is_array($d['daten'] ?? null)) continue;
            // Ausgeschaltet, außer die Datei sagt es anders (Versand und Einwilligung: wird auf Anforderung von selbst verschickt).
            $aus[$schluessel] = ['titel' => (string)($d['titel'] ?? ''), 'kurz' => (string)($d['kurz'] ?? ''), 'aktiv' => ($d['aktiv'] ?? false) === true] + $d['daten'];
        }
        return $aus;
    }
    public const DATEIEN = ['aufnahmelang', 'privat', 'rgversand', 'reise', 'kopfschmerz', 'act', 'dmpasthma', 'dmpcopd', 'dmpkhk', 'dmpdm2', 'dmposteo', 'vertretung', 'lehrpraxis', 'einwilligung', 'blutabnahme',
        'kurzatem', 'kurzharn', 'kurzruecken', 'kurzmagen', 'kurzdruck', 'kurzandere'];

    private static function eingebaut(): array {
        return [
            'aufnahme' => ['titel' => 'Aufnahmebogen', 'kurz' => 'Für neue Patientinnen und Patienten, etwa 10 Minuten', 'aktiv' => true, 'kuerzel' => 'ANAM', 'versicherung' => 'gesetzlich',
                'einleitung' => "Herzlich willkommen in unserer Praxis!\n\nDamit wir uns gut auf Ihren Besuch vorbereiten können, bitten wir Sie um einige Angaben zu Ihrer Gesundheit. Fragen, die Sie nicht beantworten möchten, können Sie überspringen.",
                'wertung' => ['aktiv' => false, 'stufen' => []],
                'bausteine' => [
                    ['id' => 'grund', 'typ' => 'textlang', 'frage' => 'Weshalb kommen Sie zu uns?', 'hilfe' => 'Beschwerden, Wunsch nach Vorsorge, Überweisung …', 'pflicht' => true, 'kurz' => 'Anlass'],
                    ['id' => 'hausarzt', 'typ' => 'text', 'frage' => 'Wer ist Ihre Hausärztin oder Ihr Hausarzt?', 'hilfe' => 'Name und Ort', 'kurz' => 'HA'],
                    ['id' => 'erkr', 'typ' => 'mehrfach', 'frage' => 'Welche Erkrankungen sind bei Ihnen bekannt?', 'hilfe' => 'Mehrere Antworten möglich.', 'kurz' => 'Vorerkrankungen',
                        'optionen' => self::wahl(['Bluthochdruck', 'Zuckerkrankheit (Diabetes)', 'Herzerkrankung', 'Asthma oder COPD', 'Schilddrüsenerkrankung', 'Krebserkrankung', 'Depression oder Angsterkrankung', 'Keine davon'])],
                    ['id' => 'erkrw', 'typ' => 'textlang', 'frage' => 'Weitere Erkrankungen', 'kurz' => 'weitere Erkr.'],
                    ['id' => 'op', 'typ' => 'janein', 'frage' => 'Wurden Sie schon einmal operiert?', 'kurz' => 'OPs', 'akte' => false],
                    ['id' => 'opw', 'typ' => 'textlang', 'frage' => 'Welche Operationen (mit Jahr)?', 'wenn' => ['id' => 'op', 'wert' => 'ja'], 'kurz' => 'OPs'],
                    ['id' => 'med', 'typ' => 'janein', 'frage' => 'Nehmen Sie regelmäßig Medikamente ein?', 'pflicht' => true, 'kurz' => 'Dauermedikation'],
                    ['id' => 'medw', 'typ' => 'textlang', 'frage' => 'Welche Medikamente nehmen Sie ein?', 'hilfe' => 'Name, Stärke und wie oft, z. B. „Ramipril 5 mg, morgens 1“', 'wenn' => ['id' => 'med', 'wert' => 'ja'], 'kurz' => 'Medikation', 'arzt' => 'blutverduenner'],
                    ['id' => 'all', 'typ' => 'janein', 'frage' => 'Haben Sie Allergien oder Unverträglichkeiten?', 'pflicht' => true, 'kurz' => 'Allergien', 'arzt' => 'allergie'],
                    ['id' => 'allw', 'typ' => 'text', 'frage' => 'Welche Allergien oder Unverträglichkeiten?', 'hilfe' => 'Auch Medikamente, Pflaster, Latex', 'wenn' => ['id' => 'all', 'wert' => 'ja'], 'kurz' => 'Allergien', 'arzt' => 'allergie'],
                    ['id' => 'blut', 'typ' => 'janein', 'frage' => 'Nehmen Sie blutverdünnende Medikamente ein?', 'kurz' => 'Antikoagulation', 'arzt' => 'hinweis'],
                    ['id' => 'rauch', 'typ' => 'auswahl', 'frage' => 'Rauchen Sie?', 'kurz' => 'Raucher', 'optionen' => self::wahl(['Nein, nie', 'Früher', 'Ja'])],
                    ['id' => 'groesse', 'typ' => 'zahl', 'frage' => 'Wie groß sind Sie?', 'einheit' => 'cm', 'min' => 50, 'max' => 250, 'kurz' => 'Größe', 't2med' => 'groesse'],
                    ['id' => 'gewicht', 'typ' => 'zahl', 'frage' => 'Wie viel wiegen Sie?', 'einheit' => 'kg', 'min' => 2, 'max' => 400, 'kurz' => 'Gewicht', 't2med' => 'gewicht'],
                    ['id' => 'bmi', 'typ' => 'ergebnis', 'frage' => 'BMI', 'rechnung' => 'bmi', 'groesse' => 'groesse', 'gewicht' => 'gewicht',
                        'stufen' => [['ab' => 0, 'text' => 'Untergewicht'], ['ab' => 18.5, 'text' => 'Normalgewicht'], ['ab' => 25, 'text' => 'Übergewicht'], ['ab' => 30, 'text' => 'Adipositas']]],
                    ...Vorsorge::fragen(),
                    ['id' => 'schw', 'typ' => 'auswahl', 'frage' => 'Sind Sie schwanger oder könnten Sie schwanger sein?', 'kurz' => 'Schwangerschaft', 'arzt' => 'hinweis',
                        'optionen' => [['text' => 'Nein', 'punkte' => 0], ['text' => 'Ja', 'punkte' => 0, 'arzt' => true], ['text' => 'Unsicher', 'punkte' => 0, 'arzt' => true]],
                        'nur' => ['geschlecht' => ['w', 'd'], 'alter_min' => 12, 'alter_max' => 55]],
                    ['id' => 'sonst', 'typ' => 'textlang', 'frage' => 'Möchten Sie uns noch etwas mitteilen?', 'kurz' => 'Sonstiges'],
                    ['id' => 'handy', 'typ' => 'telefon', 'frage' => 'Unter welcher Handynummer erreichen wir Sie?', 'hilfe' => 'Für Rückfragen und Terminerinnerungen', 'kurz' => 'Handy', 'akte' => false],
                    ['id' => 'mail', 'typ' => 'email', 'frage' => 'Ihre E-Mail-Adresse', 'kurz' => 'E-Mail', 'akte' => false],
                    ...self::einwilligungen(),
                    ['id' => 'unterschrift', 'typ' => 'unterschrift', 'frage' => 'Bitte bestätigen Sie Ihre Angaben mit Ihrer Unterschrift', 'pflicht' => true],
                ]],
            'datenschutz' => ['titel' => 'Datenschutzerklärung', 'kurz' => 'Information nach DSGVO mit Einwilligungen und Unterschrift', 'aktiv' => true,
                'einleitung' => "Bitte lesen Sie unsere Datenschutzinformation und bestätigen Sie mit Ihrer Unterschrift, dass Sie sie erhalten haben.",
                'wertung' => ['aktiv' => false, 'stufen' => []],
                'bausteine' => [
                    ['id' => 'info', 'typ' => 'info', 'frage' => 'Datenschutzinformation', 'text' => "Wir verarbeiten Ihre Daten, um Sie ärztlich zu behandeln und die Behandlung abzurechnen (Art. 9 Abs. 2 lit. h DSGVO). Ihre Daten werden vertraulich behandelt und unterliegen der ärztlichen Schweigepflicht.\n\nDaten geben wir nur weiter, wenn ein Gesetz es erlaubt oder Sie eingewilligt haben, zum Beispiel an Ihre Krankenkasse, die Kassenärztliche Vereinigung oder an mitbehandelnde Ärztinnen und Ärzte.\n\nWir bewahren Ihre Behandlungsunterlagen grundsätzlich zehn Jahre nach Abschluss der Behandlung auf.\n\nSie haben das Recht auf Auskunft, Berichtigung, Löschung im Rahmen der Aufbewahrungspflichten, Einschränkung der Verarbeitung und Datenübertragbarkeit sowie das Recht auf Beschwerde bei der Aufsichtsbehörde.\n\n(Bitte diesen Text in Fragebogen → Vorlagen an Ihre Praxis anpassen: Name, Anschrift, Datenschutzbeauftragte.)"],
                    ['id' => 'gelesen', 'typ' => 'mehrfach', 'frage' => 'Bestätigung', 'pflicht' => true, 'optionen' => self::wahl(['Ich habe die Datenschutzinformation gelesen.'])],
                    ['id' => 'befund', 'typ' => 'janein', 'frage' => 'Dürfen wir Befunde und Arztbriefe mit Ihrer Hausärztin bzw. Ihrem Hausarzt austauschen?', 'pflicht' => true],
                    ['id' => 'erinnern', 'typ' => 'janein', 'frage' => 'Möchten Sie an Termine per SMS oder E-Mail erinnert werden?'],
                    ['id' => 'ort', 'typ' => 'text', 'frage' => 'Ort', 'pflicht' => true],
                    ['id' => 'unterschrift', 'typ' => 'unterschrift', 'frage' => 'Ihre Unterschrift', 'hilfe' => 'Bitte mit dem Finger oder der Maus im Feld unterschreiben.', 'pflicht' => true, 'datenschutz' => true],
                ]],
            'checkup' => ['titel' => 'Gesundheitsuntersuchung', 'kurz' => 'Fragen zur Vorsorge (Check-up), etwa 8 Minuten', 'aktiv' => true,
                'einleitung' => "Bitte beantworten Sie vor Ihrer Gesundheitsuntersuchung diese Fragen. So bleibt im Gespräch mehr Zeit für Ihre Anliegen.",
                'wertung' => ['aktiv' => false, 'stufen' => []],
                'bausteine' => [
                    ['id' => 'fam', 'typ' => 'mehrfach', 'frage' => 'Gab es bei Eltern oder Geschwistern eine dieser Erkrankungen?', 'hilfe' => 'Mehrere Antworten möglich.',
                        'optionen' => self::wahl(['Herzinfarkt oder Schlaganfall vor dem 60. Lebensjahr', 'Zuckerkrankheit (Diabetes)', 'Darmkrebs', 'Brustkrebs', 'Andere Krebserkrankung', 'Keine davon / weiß nicht'])],
                    ['id' => 'beschw', 'typ' => 'janein', 'frage' => 'Haben Sie zurzeit Beschwerden?', 'pflicht' => true],
                    ['id' => 'beschww', 'typ' => 'textlang', 'frage' => 'Welche Beschwerden haben Sie?', 'wenn' => ['id' => 'beschw', 'wert' => 'ja']],
                    ['id' => 'rauch', 'typ' => 'auswahl', 'frage' => 'Rauchen Sie?', 'optionen' => self::wahl(['Nein, nie', 'Früher', 'Ja, gelegentlich', 'Ja, täglich'])],
                    ['id' => 'alk', 'typ' => 'auswahl', 'frage' => 'Wie oft trinken Sie Alkohol?', 'optionen' => self::wahl(['Nie', 'Einmal im Monat oder seltener', '2- bis 4-mal im Monat', '2- bis 3-mal in der Woche', '4-mal in der Woche oder öfter'])],
                    ['id' => 'bew', 'typ' => 'auswahl', 'frage' => 'Wie oft bewegen Sie sich so, dass Sie ins Schwitzen kommen?', 'optionen' => self::wahl(['Selten oder nie', '1- bis 2-mal in der Woche', '3-mal in der Woche oder öfter'])],
                    ['id' => 'rr', 'typ' => 'auswahl', 'frage' => 'Ist bei Ihnen ein erhöhter Blutdruck bekannt?', 'optionen' => self::wahl(['Nein', 'Ja, wird behandelt', 'Ja, wird nicht behandelt', 'Weiß nicht'])],
                    ['id' => 'impf', 'typ' => 'auswahl', 'frage' => 'Ist Ihr Impfschutz (z. B. Tetanus) aktuell?', 'hilfe' => 'Bitte bringen Sie Ihren Impfpass mit.', 'optionen' => self::wahl(['Ja', 'Nein', 'Weiß nicht'])],
                    ['id' => 'stim', 'typ' => 'skala', 'frage' => 'Wie fühlen Sie sich insgesamt?', 'min' => 0, 'max' => 5, 'links' => 'sehr schlecht', 'rechts' => 'sehr gut'],
                    ['id' => 'fragen', 'typ' => 'textlang', 'frage' => 'Welche Fragen möchten Sie im Gespräch klären?'],
                ]],
            'cat' => ['titel' => 'CAT-Test (COPD)', 'kurz' => 'Wortlaut bitte selbst eintragen (Nutzungsrecht klären), danach einschalten', 'aktiv' => false,
                'einleitung' => 'Bitte geben Sie bei jeder Frage an, was am besten auf Sie zutrifft.',
                'wertung' => ['aktiv' => false, 'stufen' => []], 'kuerzel' => 'CAT',
                'bausteine' => array_merge(array_map(static fn(int $i) => ['id' => 'c' . $i, 'typ' => 'skala', 'frage' => 'Frage ' . $i . ' (Wortlaut aus der Vorlage eintragen)', 'min' => 0, 'max' => 5,
                    'links' => 'Aussage für 0 eintragen', 'rechts' => 'Aussage für 5 eintragen', 'pflicht' => true, 'kurz' => 'CAT ' . $i, 'akte' => false], range(1, 8)),
                    [['id' => 'catwert', 'typ' => 'ergebnis', 'frage' => 'CAT-Wert', 'kurz' => 'CAT', 'rechnung' => 'summe', 'felder' => array_map(static fn(int $i) => 'c' . $i, range(1, 8)),
                        'stufen' => [['ab' => 0, 'text' => 'geringe Auswirkung'], ['ab' => 10, 'text' => 'mittlere Auswirkung'], ['ab' => 21, 'text' => 'hohe Auswirkung'], ['ab' => 31, 'text' => 'sehr hohe Auswirkung']]]])],
        ];
    }
}
