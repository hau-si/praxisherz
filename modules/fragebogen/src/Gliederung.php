<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Abschnitte und Reihenfolge der mitgelieferten Bögen (Wunsch des Nutzers 23.12.2026): erst Anlass und Gesundheit, dann Lebensstil, zuletzt Kontakt mit
 * Einwilligungen, Freitext und Unterschrift. Gilt für die Muster selbst und für schon angelegte Bögen mit denselben Fragen (auch „(neues Muster)“).
 * Wortlaut, Antworten und Sprachfassungen bleiben unberührt; eigene Fragen der Praxis bleiben hinter der Frage, hinter der sie standen.
 */
final class Gliederung {
    private const EINW = ['einwinfo', 'einw', 'einwsms', 'einwerin'];
    private const RAUCHEN = ['rauch', 'bi5f19rs', 'rauchjahre', 'py', 'exzig', 'exjahre', 'pyex'];
    private const DMPRAUCH = ['rauch', 'zig', 'rauchjahre', 'py', 'rauchstopp', 'passiv'];
    private const KOERPER = ['groesse', 'gewicht', 'bmi'];
    private const ABSCHLUSS = ['ziel', 'sonst'];

    /** @return array<string, array<string, list<string>>> Muster → Abschnitt → Kennungen in ihrer Reihenfolge */
    public static function plaene(): array {
        $aufnahme = ['Anlass' => ['grund', 'hausarzt'], 'Erkrankungen und Operationen' => ['erkr', 'erkrw', 'op', 'opw', 'schw'], 'Medikamente und Allergien' => ['med', 'medw', 'blut', 'all', 'allw'],
            'Rauchen, Größe und Gewicht' => [...self::RAUCHEN, ...self::KOERPER]];
        $vorsorge = [Vorsorge::NAME => Vorsorge::IDS];      // nur für gesetzlich Versicherte
        $beruf = ['Beruf' => ['beruf', 'berufstd', 'berufhaltung', 'berufart']];
        $schulung = ['impf', 'schulung', 'schulungw'];
        return [
            'aufnahme' => $aufnahme + $vorsorge + ['Kontakt und Einwilligungen' => ['handy', 'mail', ...self::EINW], 'Abschluss' => ['sonst', 'unterschrift']],
            'aufnahmelang' => $aufnahme + $vorsorge + $beruf + ['Notfallkontakt' => ['notfallname', 'notfalltel'], 'Kontakt und Einwilligungen' => ['baszr34t', 'b78s7d2c', ...self::EINW], 'Abschluss' => ['sonst', 'unterschrift']],
            'privat' => $aufnahme + $beruf + ['Anschrift und Notfallkontakt' => ['strasse', 'plz', 'ort', 'notfallname', 'notfalltel'],
                'Versicherung und Rechnung' => ['kasse', 'versart', 'tarif', 'versperson', 'rechnungan', 'hinweisgoae'], 'Verrechnungsstelle' => ['pvsinfo', 'pvs', 'pvssign'],
                'Kontakt und Einwilligungen' => ['baszr34t', 'b78s7d2c', 'rgversand', 'dokversand', ...self::EINW], 'Abschluss' => ['sonst', 'unterschrift']],
            'vertretung' => ['Anlass' => ['grund', 'hausarzt'], 'Gesundheit' => ['erkr', 'erkrw', 'schw', 'med', 'medw', 'all', 'allw'], 'Kontakt' => ['baszr34t', 'b78s7d2c'], 'Abschluss' => ['sonst', 'biw8pu04', 'unterschrift']],
            'checkup' => ['Beschwerden' => ['beschw', 'beschww'], 'Familie' => ['fam'], 'Lebensstil' => ['rauch', 'alk', 'bew'], 'Vorsorge' => ['rr', 'impf'], 'Abschluss' => ['stim', 'fragen']],
            'reise' => ['Reise' => ['land', 'ziel', 'zielw', 'beginn', 'ende', 'art', 'zweck', 'umst', 'mit'], 'Gesundheit' => ['akut', 'erkr', 'erkrw', 'immun', 'schw'],
                'Medikamente und Allergien' => ['med', 'medw', 'gerinn', 'all', 'allw'], 'Impfungen' => ['pass', 'frueher', 'impfreakt', 'impfreaktw'], 'Beratungswünsche' => ['malaria', 'apotheke', 'sonst'],
                'Kosten und Vertrag' => ['kosten', 'vertrag', 'einv', 'unterschrift']],
            'kopfschmerz' => ['Häufigkeit und Dauer' => ['seit', 'tage', 'dauer', 'ausfall'], 'Schmerz' => ['ort', 'zeichnen', 'charakter', 'staerke'], 'Begleitzeichen und Auslöser' => ['begleit', 'warn', 'bewegung', 'ausloeser'],
                'Medikamente' => ['mittel', 'mittelw', 'vorbeug', 'vorbeugw', 'tagebuch'], 'Familie und Schlaf' => ['familie', 'schlaf'], 'Abschluss' => ['sonst']],
            'dmpasthma' => ['Beschwerden' => ['tag', 'nacht', 'bedarf', 'alltag'], 'Verschlechterungen' => ['khs', 'khsn', 'kortison', 'ausl', 'plan', 'peak'],
                'Medikamente und Inhalieren' => ['medtreu', 'medaend', 'mednw', 'mednww', 'spraynw', 'technik', 'medplan'], 'Rauchen' => self::DMPRAUCH, 'Bewegung und Gewicht' => ['bewegung', ...self::KOERPER],
                'Impfungen und Schulung' => $schulung, 'Abschluss' => self::ABSCHLUSS],
            'dmpcopd' => ['Beschwerden' => ['atemnot', 'husten', 'auswurf', 'beine', 'abnahme'], 'Verschlechterungen' => ['exaz', 'antib', 'khs', 'khsn'],
                'Medikamente und Inhalieren' => ['medtreu', 'medaend', 'mednw', 'mednww', 'technik', 'o2', 'medplan'], 'Rauchen' => self::DMPRAUCH, 'Bewegung und Gewicht' => ['bewegung', 'sport', ...self::KOERPER],
                'Stimmung' => ['stimmung'], 'Impfungen und Schulung' => $schulung, 'Abschluss' => self::ABSCHLUSS],
            'dmpkhk' => ['Beschwerden' => ['ap', 'apverlauf', 'nitro', 'atemnot', 'beine', 'schwindel', 'khs', 'khsn'], 'Medikamente' => ['medtreu', 'medaend', 'mednw', 'mednww', 'nwfrage', 'medplan'],
                'Blutdruck' => ['rrselbst', 'rrwerte'], 'Rauchen' => self::DMPRAUCH, 'Bewegung, Ernährung und Gewicht' => ['bewegung', 'sport', 'ernaehr', ...self::KOERPER],
                'Stimmung' => ['stimmung'], 'Impfungen und Schulung' => $schulung, 'Abschluss' => self::ABSCHLUSS],
            'dmpdm2' => ['Behandlung und Blutzucker' => ['therapie', 'bzselbst', 'bzwerte', 'hypo', 'hyposchwer', 'khs', 'khsn'], 'Medikamente' => ['medtreu', 'medaend', 'mednw', 'mednww', 'spritzst', 'medplan'],
                'Füße, Augen und Folgeerkrankungen' => ['fuss', 'fusspflege', 'auge', 'sehen', 'weitere', 'potenz'], 'Blutdruck' => ['rrselbst', 'rrwerte'], 'Rauchen' => self::DMPRAUCH,
                'Bewegung, Ernährung und Gewicht' => ['bewegung', 'ernaehr', ...self::KOERPER], 'Stimmung' => ['stimmung'], 'Impfungen und Schulung' => $schulung, 'Abschluss' => self::ABSCHLUSS],
            'dmposteo' => ['Stürze, Brüche und Schmerzen' => ['sturz', 'sturzrisiko', 'bruch', 'bruchw', 'ruecken', 'schmerz', 'kleiner'],
                'Medikamente' => ['therapie', 'medtreu', 'medaend', 'mednw', 'mednww', 'nwfrage', 'kortison', 'medplan', 'zahn'], 'Ernährung, Bewegung und Gewicht' => ['calc', 'milch', 'alkohol', 'bewegung', 'sport', ...self::KOERPER],
                'Rauchen' => self::DMPRAUCH, 'Schulung' => ['schulung', 'schulungw'], 'Abschluss' => self::ABSCHLUSS],
        ];
    }

    /** Passendes Muster zu einem Bogen: seine Kennung, sonst (Kopie, „neues Muster“) das mit den meisten gemeinsamen Fragen, mindestens vier von fünf. '' = keines. */
    public static function muster(array $bausteine, string $muster = ''): string {
        $da = array_column($bausteine, 'id');
        $beste = ''; $best = 0.0;
        foreach (self::plaene() as $k => $plan) {
            $ids = array_merge(...array_values($plan));
            $gemeinsam = count(array_intersect($ids, $da));
            // An beiden gemessen: Ein kurzer Bogen steckt sonst in jedem langen
            $anteil = min($gemeinsam / count(array_intersect($ids, self::kennungen($k))), $gemeinsam / max(1, count($da)));
            if ($k === $muster && $anteil >= 0.5) return $k;
            if ($anteil >= 0.8 && $anteil > $best) { $beste = $k; $best = $anteil; }
        }
        return $beste;
    }

    /** Fragen neu ordnen und Abschnitte setzen. null = geht nicht, weil danach eine Folgefrage vor ihrer Frage stünde. */
    public static function anwenden(array $bausteine, string $muster): ?array {
        $plan = self::plaene()[$muster] ?? null;
        if ($plan === null) return $bausteine;
        $alle = [];
        foreach ($bausteine as $b) { unset($b['abschnitt']); $alle[(string)($b['id'] ?? '')] = $b; }
        if (count($alle) !== count($bausteine)) return null;
        $bekannt = array_flip(array_merge(...array_values($plan)));
        // Eigene Fragen hängen an der bekannten Frage davor ('' = ganz am Anfang)
        $eigene = []; $davor = '';
        foreach (array_keys($alle) as $id) if (isset($bekannt[$id])) $davor = (string)$id; else $eigene[$davor][] = (string)$id;
        $aus = [];
        foreach ($eigene[''] ?? [] as $id) $aus[$id] = $alle[$id];
        foreach ($plan as $name => $ids) {
            $erste = true;
            foreach ($ids as $id) {
                if (!isset($alle[$id])) continue;
                $aus[$id] = $erste ? ['abschnitt' => $name] + $alle[$id] : $alle[$id];
                $erste = false;
                foreach ($eigene[$id] ?? [] as $x) $aus[$x] = $alle[$x];
            }
        }
        $gesehen = [];
        foreach ($aus as $id => $b) {
            foreach (['wenn', 'und'] as $w) if (isset($b[$w]['id']) && isset($alle[$b[$w]['id']]) && !isset($gesehen[$b[$w]['id']])) return null;
            $gesehen[$id] = true;
        }
        return array_values($aus);
    }

    /** Kennungen eines Musters in der Reihenfolge, in der es früher ausgeliefert wurde, also ohne die später dazugekommene Gruppe „Vorarzt und Vorsorge“. @return list<string> */
    private static function kennungen(string $muster): array {
        static $o = null;
        $o ??= array_map(static fn(array $m): array => array_values(array_diff(array_column($m['bausteine'], 'id'), Vorsorge::IDS)), Muster::roh());
        return $o[$muster] ?? [];
    }

    /**
     * Schon angelegte Bögen einmal gliedern (Haken update). Nur, wenn die Praxis weder Abschnitte gesetzt noch die mitgelieferte Reihenfolge geändert hat;
     * sonst bleibt der Bogen, wie er ist, und der Editor bietet „In Abschnitte gliedern“ an. @return int geänderte Bögen
     */
    public static function nachtragen(): int {
        if (Speicher::wert('gliederung', '') === '1') return 0;
        $n = 0;
        foreach (Boegen::alle() as $b) {
            $alt = array_values($b['daten']['bausteine'] ?? []);
            $k = self::muster($alt, (string)$b['muster']);
            if ($k === '' || array_filter($alt, static fn(array $x): bool => ($x['abschnitt'] ?? '') !== '')) continue;
            $da = array_column($alt, 'id');
            if (array_values(array_intersect($da, self::kennungen($k))) !== array_values(array_intersect(self::kennungen($k), $da))) continue;
            $neu = self::anwenden($alt, $k);
            if ($neu === null) continue;
            try { Boegen::gliederungSetzen((int)$b['id'], $neu); $n++; } catch (\InvalidArgumentException) { /* bleibt, wie er ist */ }
        }
        Speicher::setzen('gliederung', '1');
        return $n;
    }

    /** Abschnittsnamen der Muster mit Sprachfassung; die Übersetzung der Praxis (Sprachfassung, Feld „abschnitt“) geht vor. */
    public const SPRACHEN = [
        'en' => ['Anlass' => 'Reason for your visit', 'Erkrankungen und Operationen' => 'Illnesses and operations', 'Medikamente und Allergien' => 'Medication and allergies', 'Rauchen, Größe und Gewicht' => 'Smoking, height and weight', 'Vorarzt und Vorsorge' => 'Previous doctor and check-ups',
            'Beruf' => 'Occupation', 'Notfallkontakt' => 'Emergency contact', 'Anschrift und Notfallkontakt' => 'Address and emergency contact', 'Versicherung und Rechnung' => 'Insurance and invoice', 'Verrechnungsstelle' => 'Billing service',
            'Kontakt und Einwilligungen' => 'Contact and consent', 'Kontakt' => 'Contact', 'Gesundheit' => 'Health', 'Abschluss' => 'Final questions'],
        'uk' => ['Anlass' => 'Причина візиту', 'Erkrankungen und Operationen' => 'Захворювання та операції', 'Medikamente und Allergien' => 'Ліки та алергії', 'Rauchen, Größe und Gewicht' => 'Куріння, зріст і вага', 'Vorarzt und Vorsorge' => 'Попередній лікар і профілактика',
            'Beruf' => 'Професія', 'Notfallkontakt' => 'Контакт на випадок надзвичайної ситуації', 'Anschrift und Notfallkontakt' => 'Адреса та контакт на випадок надзвичайної ситуації', 'Versicherung und Rechnung' => 'Страхування та рахунок',
            'Verrechnungsstelle' => 'Розрахункова служба', 'Kontakt und Einwilligungen' => 'Контакти та згоди', 'Kontakt' => 'Контакти', 'Gesundheit' => 'Здоров’я', 'Abschluss' => 'Завершення'],
    ];

    /**
     * Name des Abschnitts an jede Frage schreiben („ab“), bevor Fragen wegfallen oder zusammenrücken: So bleibt er richtig, auch wenn die erste Frage des
     * Abschnitts für diesen Patienten nicht gilt. Übersetzt in jeder Sprachfassung; ohne Übersetzung zeigt formular.js dort keinen Namen. Erst ab zwei Abschnitten.
     */
    public static function fuerPatient(array $bogen): array {
        $alle = $bogen['bausteine'] ?? [];
        if (array_filter($alle, static fn(array $b): bool => isset($b['ab']))) return $bogen;       // fester Link: schon beim Bereitstellen geschehen
        $namen = array_diff(array_unique(array_filter(array_column($alle, 'abschnitt'))), ['Neuer Abschnitt']);
        if (count($namen) < 2) return $bogen;
        $name = ''; $erste = '';
        foreach ($bogen['bausteine'] as &$b) {
            if (($b['abschnitt'] ?? '') !== '') { $name = in_array($b['abschnitt'], $namen, true) ? $b['abschnitt'] : ''; $erste = $b['id']; }
            if ($name === '') continue;
            $b['ab'] = $name;
            foreach ($bogen['sprachen'] ?? [] as $code => $sp) {
                $t = (string)($sp['bausteine'][$erste]['abschnitt'] ?? '') ?: (self::SPRACHEN[$code][$name] ?? '');
                if ($t !== '') $bogen['sprachen'][$code]['bausteine'][$b['id']]['ab'] = $t;
            }
        }
        unset($b);
        return $bogen;
    }

    /** Für den Editor („In Abschnitte gliedern“): [[Kennung, Abschnitt], …] oder [] ohne passendes Muster. @return list<array{0:string,1:string}> */
    public static function vorschlag(array $bausteine, string $muster): array {
        $k = self::muster($bausteine, $muster);
        $neu = $k === '' ? null : self::anwenden($bausteine, $k);
        return $neu === null ? [] : array_map(static fn(array $b): array => [(string)$b['id'], (string)($b['abschnitt'] ?? '')], $neu);
    }
}
