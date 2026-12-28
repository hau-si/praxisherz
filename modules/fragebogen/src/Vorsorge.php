<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Fertige Gruppe „Vorarzt und Vorsorge“ für gesetzlich Versicherte im Aufnahmebogen (Wunsch des Nutzers 26.12.2026): War jemand wegen einer Dauerkrankheit in einer anderen Hausarztpraxis, wann war die letzte
 * Gesundheitsuntersuchung und Hautkrebs-Vorsorge, gab es schon die einmaligen Leistungen? Alles freiwillig und bis auf den Namen der Praxis zum Antippen. Die Antworten stehen knapp im Akteneintrag; für die Praxis
 * entsteht daraus der Kasten „Für die Abrechnung prüfen“ (nie für Patienten, nie in PDF oder Akte), und das Modul Auswertung bekommt sie ohne Namen, Krankheit und freien Text (melden).
 * Erkannt werden die Fragen an ihrer Kennung (wie Lehranmeldung), die Antworten an ihrem Wortlaut, sonst an ihrer Stelle.
 */
final class Vorsorge {
    /** Austauschordner mit dem Modul Auswertung (Test: austauschbar) */
    public static string $austausch = '/var/spool/praxisherz/austausch/auswertung_fragebogen';
    public const NAME = 'Vorarzt und Vorsorge';
    public const IDS = ['chronkrank', 'vorarzt', 'vorarztname', 'checkup', 'hautkrebs', 'darmberat', 'darmspieg', 'aorta'];
    /** Eine Zeile je Gruppe im Akteneintrag */
    private const ZEILEN = [['chronkrank', 'vorarzt', 'vorarztname'], ['checkup', 'hautkrebs'], ['darmberat', 'darmspieg', 'aorta']];
    /** Ziffern der KV für den Kasten. Nur hier: Das Modul Auswertung mit seinen Regelpaketen kann fehlen. */
    private const ZIFFERN = ['vorarzt' => '03220H', 'versorgung' => '03100', 'checkup' => '01732', 'haut' => '01745, zusammen mit der Gesundheitsuntersuchung 01746', 'darm' => '01740', 'aorta' => '01747 und 01748'];
    /** Antworten auf „Wann war …?“: ohne Tippen, das Kalenderjahr genügt für jeden Abstand */
    private const WANN = ['Dieses Jahr', 'Letztes Jahr', 'Vorletztes Jahr', 'Länger her', 'Noch nie', 'Weiß nicht'];

    /** @return list<array> die Fragen mit dem mitgelieferten Wortlaut */
    public static function fragen(): array {
        $gkv = ['versicherung' => ['gesetzlich']];
        $wahl = static fn(array $t): array => array_map(static fn(string $x): array => ['text' => $x, 'punkte' => 0], $t);
        $f = [
            ['id' => 'chronkrank', 'typ' => 'janein', 'frage' => 'Haben Sie eine Krankheit, wegen der Sie regelmäßig zum Hausarzt müssen?', 'hilfe' => 'Zum Beispiel Bluthochdruck, Diabetes oder Asthma', 'kurz' => 'Dauerkrank'],
            ['id' => 'vorarzt', 'typ' => 'auswahl', 'frage' => 'Waren Sie deswegen in den letzten 12 Monaten in einer anderen Hausarztpraxis als unserer?', 'hilfe' => 'Auch bei Ihrem bisherigen Hausarzt. Bei Kindern zählt auch der Kinderarzt.', 'kurz' => 'Andere Hausarztpraxis in 12 Monaten',
                'optionen' => $wahl(['Ja, etwa alle drei Monate oder öfter', 'Ja, aber seltener', 'Nein', 'Weiß nicht']), 'wenn' => ['id' => 'chronkrank', 'wert' => 'ja']],
            ['id' => 'vorarztname', 'typ' => 'text', 'frage' => 'Welche Praxis war das, und wann waren Sie zuletzt dort?', 'hilfe' => 'Name, Ort und Monat, soweit Sie es wissen', 'kurz' => 'dort', 'wenn' => ['id' => 'vorarzt', 'wert' => 0]],
            ['id' => 'checkup', 'typ' => 'auswahl', 'frage' => 'Wann war Ihre letzte Gesundheitsuntersuchung (Check-up)?', 'hilfe' => 'Vorsorge beim Hausarzt mit Untersuchung und Gespräch, meist auch mit Blutabnahme', 'kurz' => 'Gesundheitsuntersuchung', 'optionen' => $wahl(self::WANN), 'nur' => ['alter_min' => 18]],
            ['id' => 'hautkrebs', 'typ' => 'auswahl', 'frage' => 'Wann war Ihre letzte Hautkrebs-Vorsorge?', 'hilfe' => 'Auch beim Hautarzt', 'kurz' => 'Hautkrebs-Vorsorge', 'optionen' => $wahl(self::WANN), 'nur' => ['alter_min' => 35]],
            ['id' => 'darmberat', 'typ' => 'auswahl', 'frage' => 'Hat Sie schon einmal ein Arzt zur Darmkrebs-Früherkennung beraten?', 'kurz' => 'Beratung Darmkrebs-Früherkennung', 'optionen' => $wahl(['Ja', 'Nein', 'Weiß nicht']), 'nur' => ['alter_min' => 50]],
            ['id' => 'darmspieg', 'typ' => 'auswahl', 'frage' => 'Hatten Sie schon eine Darmspiegelung?', 'kurz' => 'Darmspiegelung', 'optionen' => $wahl(['Ja, in den letzten 10 Jahren', 'Ja, länger her', 'Nein', 'Weiß nicht']), 'nur' => ['alter_min' => 50]],
            ['id' => 'aorta', 'typ' => 'auswahl', 'frage' => 'Wurde Ihre Bauchschlagader schon einmal mit Ultraschall untersucht?', 'hilfe' => 'Vorsorge für Männer ab 65 Jahren', 'kurz' => 'Ultraschall Bauchschlagader', 'optionen' => $wahl(['Ja', 'Nein', 'Weiß nicht']), 'nur' => ['geschlecht' => ['m'], 'alter_min' => 65]],
        ];
        return array_map(static fn(array $b): array => ['nur' => ($b['nur'] ?? []) + $gkv] + $b + ['pflicht' => false, 'akte' => true], $f);
    }

    /** Mitgelieferte Übersetzungen, gleiche Sprachen wie im „Aufnahmebogen (ausführlich)“: Kennung → [Frage, Hilfe, Antworten] */
    public const SPRACHEN = [
        'en' => ['chronkrank' => ['Do you have an illness for which you need to see your family doctor regularly?', 'For example high blood pressure, diabetes or asthma'],
            'vorarzt' => ['In the last 12 months, have you been to a family doctor’s practice (GP) other than ours for this?', 'This includes your previous family doctor. For children, a paediatrician counts too.', ['Yes, about every three months or more often', 'Yes, but less often', 'No', 'I don’t know']],
            'vorarztname' => ['Which practice was it, and when were you last there?', 'Name, town and month, as far as you know'],
            'checkup' => ['When was your last general health check (“Gesundheitsuntersuchung”, check-up)?', 'Preventive appointment with your family doctor with an examination and a talk, usually also a blood test', ['This year', 'Last year', 'The year before last', 'Longer ago', 'Never', 'I don’t know']],
            'hautkrebs' => ['When was your last skin cancer screening?', 'At a dermatologist counts too', ['This year', 'Last year', 'The year before last', 'Longer ago', 'Never', 'I don’t know']],
            'darmberat' => ['Has a doctor ever advised you about bowel cancer screening?', '', ['Yes', 'No', 'I don’t know']],
            'darmspieg' => ['Have you ever had a colonoscopy?', '', ['Yes, in the last 10 years', 'Yes, longer ago', 'No', 'I don’t know']],
            'aorta' => ['Has your abdominal aorta ever been examined by ultrasound?', 'Screening for men aged 65 and over', ['Yes', 'No', 'I don’t know']]],
        'uk' => ['chronkrank' => ['Чи маєте Ви захворювання, через яке Вам потрібно регулярно відвідувати сімейного лікаря?', 'Наприклад, високий артеріальний тиск, діабет або астма'],
            'vorarzt' => ['Чи були Ви з цього приводу протягом останніх 12 місяців в іншій практиці сімейного лікаря, не в нашій?', 'Також у Вашого попереднього сімейного лікаря. Для дітей враховується також педіатр.', ['Так, приблизно кожні три місяці або частіше', 'Так, але рідше', 'Ні', 'Не знаю']],
            'vorarztname' => ['Яка це була практика і коли Ви були там востаннє?', 'Назва, місто та місяць, наскільки Ви знаєте'],
            'checkup' => ['Коли був Ваш останній профілактичний огляд (Gesundheitsuntersuchung, Check-up)?', 'Профілактика в сімейного лікаря: огляд і розмова, зазвичай також аналіз крові', ['Цього року', 'Минулого року', 'Позаминулого року', 'Давніше', 'Ще ніколи', 'Не знаю']],
            'hautkrebs' => ['Коли був Ваш останній огляд для раннього виявлення раку шкіри?', 'Також у дерматолога', ['Цього року', 'Минулого року', 'Позаминулого року', 'Давніше', 'Ще ніколи', 'Не знаю']],
            'darmberat' => ['Чи консультував Вас коли-небудь лікар щодо раннього виявлення раку кишечника?', '', ['Так', 'Ні', 'Не знаю']],
            'darmspieg' => ['Чи робили Вам коли-небудь колоноскопію?', '', ['Так, за останні 10 років', 'Так, давніше', 'Ні', 'Не знаю']],
            'aorta' => ['Чи обстежували Вам коли-небудь черевну аорту за допомогою УЗД?', 'Профілактика для чоловіків від 65 років', ['Так', 'Ні', 'Не знаю']]]];

    /** Sprachfassungen des Bogens um die mitgelieferten Übersetzungen ergänzen: nur vorhandene Sprachen, nur fehlende Fragen mit unverändertem Wortlaut. Andere Sprachen zeigen dort Deutsch, bis die Praxis übersetzt. */
    public static function uebersetzen(array $daten): array {
        $kern = static fn(array $b): array => [$b['frage'] ?? '', $b['hilfe'] ?? '', array_column($b['optionen'] ?? [], 'text')];
        $soll = array_map($kern, array_column(self::fragen(), null, 'id'));
        foreach (array_intersect_key(self::SPRACHEN, is_array($daten['sprachen'] ?? null) ? $daten['sprachen'] : []) as $code => $texte) {
            foreach ($daten['bausteine'] ?? [] as $b) {
                $id = (string)($b['id'] ?? '');
                if (!isset($texte[$id]) || !empty($daten['sprachen'][$code]['bausteine'][$id]['frage']) || $kern($b) !== $soll[$id]) continue;
                [$frage, $hilfe, $optionen] = $texte[$id] + ['', '', []];
                $daten['sprachen'][$code]['bausteine'][$id] = ['frage' => $frage] + ($hilfe !== '' ? ['hilfe' => $hilfe] : []) + ($optionen ? ['optionen' => $optionen] : []) + (array)($daten['sprachen'][$code]['bausteine'][$id] ?? []);
            }
        }
        return $daten;
    }

    // ---- „Fragen ergänzen“ in vorhandenen Aufnahmebögen ---------------------------------------------------------------------------

    /** Aufnahmebogen für gesetzlich Versicherte, in dem noch keine der Fragen steht, und niemand hat „Nicht nötig“ geklickt? $b = Zeile aus Boegen::alle, daten freiwillig aus dem Entwurf */
    public static function fehlt(array $b): bool {
        if (in_array($m = (string)($b['muster'] ?? ''), ['privat', 'vertretung'], true) || Boegen::versicherung($b) === 'privat') return false;
        if (!in_array($m, ['aufnahme', 'aufnahmelang'], true) && !self::aufnahme((string)($b['titel'] ?? ''))) return false;
        $l = $b['daten']['bausteine'] ?? [];
        return $l && !array_intersect(self::IDS, array_column($l, 'id')) && !in_array((int)($b['id'] ?? 0), self::abgelehnt(), true);
    }
    /** Klingt der Titel nach einem Aufnahmebogen? „Fotoaufnahmen“, „Tonaufnahme“ und Bögen für einen besonderen Zweck nicht. */
    private static function aufnahme(string $titel): bool {
        return preg_match('/(?<!\p{L})(erst|neu|patienten)?(aufnahme|anamnese)(bogen)?(?!\p{L})|(?<!\p{L})neu(e[rn]?\s+)?patient|^\s*(patienten)?anmeldung(sbogen)?\s*$/iu', $titel) === 1
            && preg_match('/vertretung|privat|selbstzahl|reise|igel|einwilligung|foto|video|bild|kopfschmerz|migräne/iu', $titel) !== 1;
    }
    /** @return list<int> Bögen, bei denen jemand „Nicht nötig“ geklickt hat */
    private static function abgelehnt(): array { return array_map(intval(...), (array)json_decode((string)Speicher::wert('vorsorge_nein', '[]'), true)); }
    public static function ablehnen(int $id): void {
        if (Boegen::eins($id) === null) throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
        Speicher::setzen('vorsorge_nein', (string)json_encode(array_values(array_unique([...self::abgelehnt(), $id]))));
    }

    /** Gehört zum Schluss eines Bogens: Kontakt, Notfallkontakt, Anschrift, Einwilligungen, Hinweistexte, „Sonst noch etwas?“, Unterschrift */
    private static function schluss(array $b): bool {
        return in_array($b['typ'] ?? '', ['unterschrift', 'email', 'telefon', 'info'], true) || Abrechnung::zaehlt($b) || array_intersect_key($b, Boegen::EINW_FELDER + ['versand' => 1, 'dokversand' => 1])
            || in_array($b['id'] ?? '', ['sonst', 'notfallname', 'strasse', 'plz', 'ort'], true);
    }
    /** Was wo eingesetzt wird: vor das, womit der Bogen schließt (Kontakt, Einwilligungen, Unterschrift), nie zwischen eine Frage und ihre Folgefrage. Kontaktfragen am Anfang zählen nicht. @return array{0:int, 1:list<array>} Stelle, Fragen */
    public static function einsatz(array $bausteine): array {
        $l = array_values($bausteine); $n = count($l); $i = $n; $neu = self::fragen(); $da = array_column($l, null, 'id');
        $ende = static fn(array $b): bool => self::schluss($b) || (isset($b['wenn']['id'], $da[$b['wenn']['id']]) && self::schluss($da[$b['wenn']['id']]));
        while ($i > 0 && $ende($l[$i - 1])) $i--;
        while ($i > 0 && $i < $n && isset($l[$i]['wenn'])) $i--;
        $abschnitte = array_keys(array_filter(array_map(static fn(array $b): string => (string)($b['abschnitt'] ?? ''), $l)));
        if ($abschnitte) {
            // Ein eigener Abschnitt geht nur vor dem Anfang eines anderen, sonst gehörten dessen letzte Fragen mit dazu
            $j = $i === $n ? $n : max([-1, ...array_filter($abschnitte, static fn(int $x): bool => $x <= $i)]);
            if ($j > 0) { $i = $j; $neu[0] = ['abschnitt' => self::NAME] + $neu[0]; }
        }
        if (array_filter($l, static fn(array $b): bool => isset($b['nur']['vertretung']))) $neu = array_map(static fn(array $b): array => ['nur' => $b['nur'] + ['vertretung' => 'nein']] + $b, $neu);
        return [$i, $neu];
    }

    /** Fragen in einen Bogen einsetzen (ein Klick auf der Seite Vorlagen); stehen sie schon da, bleibt er, wie er ist. */
    public static function ergaenzen(array $daten): array {
        $l = array_values($daten['bausteine'] ?? []);
        if (array_intersect(self::IDS, array_column($l, 'id'))) return $daten;
        [$i, $neu] = self::einsatz($l);
        array_splice($l, $i, 0, $neu);
        return self::uebersetzen(['bausteine' => $l] + $daten);
    }

    /** Klick auf „Fragen ergänzen“. Ein offener Entwurf ginge sonst verloren oder überschriebe es: dann im Editor. */
    public static function speichern(int $id, string $wer): void {
        $b = Boegen::eins($id) ?? throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
        if (Entwurf::zumBogen($id)) throw new \InvalidArgumentException('Zu diesem Fragebogen gibt es einen offenen Entwurf. Bitte öffnen Sie ihn; dort steht derselbe Knopf.');
        if (!self::fehlt($b)) throw new \InvalidArgumentException('Die Fragen stehen schon in diesem Fragebogen.');
        Boegen::speichern($id, $b['titel'], $b['kurz'], (bool)$b['aktiv'], self::ergaenzen($b['daten'] + (($v = Boegen::versicherung($b)) === null ? [] : ['versicherung' => $v])), $wer);
    }

    // ---- Antworten ----------------------------------------------------------------------------------------------------------------

    /** Zeile im Akteneintrag, zu der diese Antwort gehört (Nummer der Gruppe); null = eigene Zeile wie jede andere Frage */
    public static function zeile(array $b): ?int {
        foreach (self::ZEILEN as $n => $ids) if (in_array($b['id'] ?? '', $ids, true)) return $n;
        return null;
    }

    /** Welche der mitgelieferten Antworten ist das? Am Wortlaut; von der Praxis umformuliert an der Stelle, solange die übrigen an ihrer stehen; null = nicht beantwortet oder nicht zu erkennen. */
    private static function stelle(array $bogen, array $antworten, string $id): ?int {
        static $soll = null; $soll ??= array_map(static fn(array $b): array => array_column($b['optionen'] ?? [], 'text'), array_column(self::fragen(), null, 'id'));
        foreach ($bogen['bausteine'] ?? [] as $b) {
            if (($b['id'] ?? '') !== $id || ($b['typ'] ?? '') !== 'auswahl' || !is_int($w = $antworten[$id] ?? null)) continue;
            $da = array_column($b['optionen'] ?? [], 'text'); $n = array_search($da[$w] ?? '', $soll[$id], true);
            if ($n !== false) return $n;
            foreach ($da as $i => $t) if (($j = array_search($t, $soll[$id], true)) !== false && $j !== $i) return null;
            return count($da) === count($soll[$id]) ? $w : null;
        }
        return null;
    }
    /** Antwort auf „Wann war …?“ als Kalenderjahr: JJJJ, -JJJJ (in diesem Jahr oder früher) oder nie; '' = nicht bekannt. $tag = Tag des Ausfüllens */
    private static function wann(?int $stelle, string $tag): string {
        return match (true) { $stelle === null || $stelle > 4 => '', $stelle === 4 => 'nie', default => ($stelle === 3 ? '-' : '') . ((int)$tag - $stelle) };
    }
    private static function tag(array $e): string { return date('Y-m-d', (int)($e['ausgefuellt'] ?? 0) ?: time()); }

    /**
     * Antworten in fester Form, gleich wie in der Datei für die Auswertung; was „weiß nicht“ oder nicht beantwortet ist, fehlt. @return array<string,string> vorarzt = quartale | seltener | nein, checkup und haut = JJJJ | -JJJJ | nie,
     * darm und aorta = ja | nein, spiegelung = 10jahre | aelter | nein
     */
    public static function werte(array $e, array $inhalt): array {
        $b = $e['bogen'] ?? []; $a = (array)($inhalt['antworten'] ?? []); if (Wege::versicherung($b, $a) === 'privat') return [];
        $n = static fn(string $id): ?int => self::stelle($b, $a, $id); $aus = static fn(array $l, string $id): string => $l[$n($id) ?? 99] ?? '';
        return array_filter(['vorarzt' => $aus(['quartale', 'seltener', 'nein'], 'vorarzt'), 'checkup' => self::wann($n('checkup'), self::tag($e)), 'haut' => self::wann($n('hautkrebs'), self::tag($e)),
            'darm' => $aus(['ja', 'nein'], 'darmberat'), 'spiegelung' => $aus(['10jahre', 'aelter', 'nein'], 'darmspieg'), 'aorta' => $aus(['ja', 'nein'], 'aorta')], static fn(string $x): bool => $x !== '');
    }
    /** Akteneintrag: „Letztes Jahr“ als Jahr, damit es auch später noch stimmt; $tag = Tag des Ausfüllens. null = Wortlaut der Antwort */
    public static function jahr(array $bogen, array $antworten, string $id, string $tag): ?string {
        if ($tag === '' || !in_array($id, ['checkup', 'hautkrebs'], true) || ($w = self::wann(self::stelle($bogen, $antworten, $id), $tag)) === '' || $w === 'nie') return null;
        return self::datum($w);
    }
    private static function datum(string $w): string { return $w[0] === '-' ? substr($w, 1) . ' oder früher' : $w; }

    /**
     * Kasten „Für die Abrechnung prüfen“: Fragen an die Praxis, nie eine Aufforderung. Gesundheitsuntersuchung nach G-BA: zwischen 18 und 34 einmal, ab 35 nach dem Jahr der Untersuchung zwei Kalenderjahre Pause.
     * @return list<string>
     */
    public static function hinweise(array $e, array $inhalt): array {
        if ((int)($e['geb_ok'] ?? 0) !== 1 || !($w = self::werte($e, $inhalt))) return [];
        $zeit = (int)($e['ausgefuellt'] ?? 0) ?: time(); $alter = Boegen::alter((string)($e['geburtsdatum'] ?? ''), $zeit) ?? 0; $jahr = (int)date('Y', $zeit); $z = self::ZIFFERN; $o = [];
        if (isset($w['vorarzt']) && self::zurVertretung($e, $inhalt)) unset($w['vorarzt']);      // das H zur Chronikerziffer ist Sache seiner eigenen Praxis
        $wann = static fn(string $x): string => $x === 'nie' ? 'laut Patient noch nie' : 'zuletzt ' . self::datum($x);
        $o[] = match ($w['vorarzt'] ?? '') {
            'quartale' => 'Kontakte beim Vorarzt in der Akte festhalten. Dann kann die ' . $z['vorarzt'] . ' gelten (KV, nicht HZV). Nicht, wenn der Vorarzt in diesem oder im vorigen Quartal die ' . $z['versorgung'] . ' abgerechnet hat.',
            'seltener' => 'War beim Vorarzt, aber seltener als alle drei Monate. Gab es mit diesem Quartal Kontakte in drei von vier Quartalen? Nur dann kann die ' . $z['vorarzt'] . ' gelten (KV, nicht HZV).',
            default => ''};
        if ($alter >= 18 && isset($w['checkup'])) {
            $ab = (int)ltrim($w['checkup'], '-') + 3; $nie = $w['checkup'] === 'nie';
            $o[] = 'Gesundheitsuntersuchung: ' . $wann($w['checkup']) . '. ' . match (true) {
                $alter < 35 => $nie ? 'Sie steht zwischen 18 und 34 Jahren einmal zu' : 'Zwischen 18 und 34 Jahren steht sie nur einmal zu',
                $nie => 'Sie steht ab 35 Jahren in jedem dritten Kalenderjahr zu',
                default => 'Sie steht ' . ($ab <= $jahr ? 'wieder zu' : 'ab ' . $ab . ' wieder zu')} . ' (KV: ' . $z['checkup'] . ').';
        }
        if ($alter >= 35 && isset($w['haut']) && ($w['haut'] === 'nie' || (int)ltrim($w['haut'], '-') + 2 <= $jahr)) $o[] = 'Hautkrebs-Screening: ' . $wann($w['haut']) . '. Es steht ab 35 Jahren alle zwei Jahre zu (KV, mit Genehmigung: ' . $z['haut'] . ').';
        if ($alter >= 50 && ($w['darm'] ?? '') === 'nein') $o[] = 'Beratung zur Darmkrebs-Früherkennung steht einmal zu (' . $z['darm'] . ').';
        if ($alter >= 65 && ($w['aorta'] ?? '') === 'nein' && in_array($e['geschlecht'] ?? '', ['m', ''], true)) $o[] = 'Früherkennung an der Bauchschlagader steht Männern ab 65 Jahren einmal zu (' . $z['aorta'] . ').';
        return array_values(array_filter($o));
    }

    /** Kasten für die Ansicht der Praxis, '' = nichts zu sagen */
    public static function kasten(array $e, array $inhalt): string {
        if (!$l = self::hinweise($e, $inhalt)) return '';
        return '<div class="fb-hinweis fb-abrechnung"><b>Für die Abrechnung prüfen</b><ul>' . implode('', array_map(static fn(string $t): string => '<li>' . fb_h($t) . '</li>', $l))
            . '</ul><small class="muted">Nach Angaben des Patienten. In der HZV gelten Abstände und Ziffern des Vertrags' . (self::gewuenscht() ? '; sie stehen im Modul Auswertung' : '') . '. Dieser Kasten steht weder im PDF noch in der Akte.</small></div>';
    }

    // ---- An das Modul Auswertung --------------------------------------------------------------------------------------------------

    /** Das Modul Auswertung ist da und zeigt Hinweise je Patient? Nur dann liegt „gewuenscht“ im Austauschordner, und nur dann wird etwas geschrieben. */
    public static function gewuenscht(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch) && @is_file(self::$austausch . '/gewuenscht'); }
    private static function datei(string $id): string { return self::$austausch . '/' . substr(hash('sha256', $id), 0, 16) . '.json'; }
    private static function schreiben(string $id, array $d): bool {
        $datei = self::datei($id); $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp'; $t = (string)json_encode(['format' => 1] + $d);
        if (@file_put_contents($tmp, $t) === strlen($t) && @chmod($tmp, 0660) && @rename($tmp, $datei)) return true;
        @unlink($tmp); return false;
    }

    /** Nummer aus dem Bogen, sonst aus dem Verzeichnis (nur ein einziger Patient mit genau diesem Namen und Geburtsdatum); '' = noch keine */
    private static function nummer(array $e, array $inhalt): string {
        $nr = ltrim(trim((string)($e['nummer'] ?? '')), '0');
        if ($nr === '' && class_exists('PraxisherzPatienten') && ($p = Zentral::patient($e, $inhalt)) !== null && ($v = \PraxisherzPatienten::verzeichnis()) !== null) {
            try { $nr = $v::mehrdeutig($p) ? '' : ltrim((string)($v::sicher($p)['nummer'] ?? ''), '0'); } catch (\Throwable) { $nr = ''; }
        }
        return preg_match('/^[1-9][0-9]{0,11}$/D', $nr) === 1 ? $nr : '';
    }

    /** Steht der Patient im Verzeichnis der Basis als Vertretungspatient? Nur bei Nummer und passendem Geburtsdatum. */
    private static function zurVertretung(array $e, array $inhalt): bool {
        if (!class_exists('PraxisherzPatienten') || ($nr = self::nummer($e, $inhalt)) === '' || ($v = \PraxisherzPatienten::verzeichnis()) === null) return false;
        try { $p = $v::nachPatientennummer($nr); } catch (\Throwable) { return false; }
        return $p !== null && (int)($p['vertretung'] ?? 0) === 1 && (string)$p['geburt'] === (string)(($e['geburtsdatum'] ?? '') ?: ($inhalt['geburtsdatum'] ?? ''));
    }

    /**
     * Antworten in fester Form an die Auswertung geben, nur mit Patientennummer und richtigem Geburtsdatum (Aufruf an denselben Stellen wie Rechnungsversand::melden, dazu beim Ablegen und beim Wählen des Patienten).
     * Nie Name, Krankheit, Praxis des Vorarztes oder freier Text. Fehlt die Nummer (neue Patienten) oder ruht die Auswertung, wird nur die Kennung des Bogens gemerkt und später nachgeholt; ist der Bogen gelöscht, ist
     * auch das vorbei. Derselbe Bogen mit anderer Nummer zieht dort um. Stört nie, was davor geschah.
     */
    public static function melden(array $e, array $inhalt): bool {
        try {
            if ((int)($e['geb_ok'] ?? 0) !== 1 || ($e['vertretung'] ?? '') !== '') return false;
            $w = self::werte($e, $inhalt); $nr = $w && self::gewuenscht() ? self::nummer($e, $inhalt) : '';
            $ok = $nr !== '' && self::schreiben((string)$e['id'], ['nummer' => $nr, 'tag' => self::tag($e)] + $w);
            self::offen((string)$e['id'], $w && !$ok);
            return $ok;
        } catch (\Throwable) { return false; }
    }
    /** Ausgefüllter Bogen vor der Ablage verworfen: Seine Angaben gelten auch in der Auswertung nicht mehr. */
    public static function zuruecknehmen(array $e): void {
        self::offen((string)$e['id'], false);
        if (self::gewuenscht() && array_intersect(self::IDS, array_column($e['bogen']['bausteine'] ?? [], 'id'))) self::schreiben((string)$e['id'], ['weg' => true]);
    }

    /** Merkliste: Kennungen der Bögen, die noch warten (nie ihre Angaben) */
    private static function offen(string $id, bool $wartet): void {
        $l = (array)json_decode((string)Speicher::wert('vorsorge_offen', '[]'), true); $neu = array_values(array_diff($l, [$id])); if ($wartet) $neu[] = $id;
        if ($wartet ? !in_array($id, $l, true) : $neu !== $l) Speicher::setzen('vorsorge_offen', (string)json_encode(array_slice($neu, -2000)));
    }

    /** Einmal in der Stunde aus dem Abgleich: Hat ein neuer Patient inzwischen eine Nummer, will die Auswertung wieder etwas wissen? @return int gemeldete Bögen */
    public static function nachholen(\PraxisherzModul $k, ?int $jetzt = null): int {
        $jetzt ??= time(); $l = (array)json_decode((string)Speicher::wert('vorsorge_offen', '[]'), true); $n = 0;
        if (!$l || (int)Speicher::wert('vorsorge_lauf', '0') > $jetzt - 3600) return 0;
        Speicher::setzen('vorsorge_lauf', (string)$jetzt);
        foreach ($l as $id) {
            $e = Einladungen::eins((string)$id);
            try { $in = $e === null ? null : Einladungen::antworten($k, $e); } catch (\Throwable) { $in = null; }
            if ($in === null) self::offen((string)$id, false); elseif (self::melden($e, $in)) $n++;
        }
        return $n;
    }

    /** Wie steht es um die Übergabe? '' = nichts zu übergeben, wartet = noch ohne Patientennummer, mehrere = im Verzeichnis passen mehrere, sonst die Nummer */
    public static function lage(array $e, array $inhalt): string {
        if (!self::gewuenscht() || (int)($e['geb_ok'] ?? 0) !== 1 || ($e['vertretung'] ?? '') !== '' || !self::werte($e, $inhalt)) return '';
        if (($nr = self::nummer($e, $inhalt)) !== '') return $nr;
        $p = Zentral::patient($e, $inhalt); $v = class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null;
        try { return $p !== null && $v !== null && $v::mehrdeutig($p) ? 'mehrere' : 'wartet'; } catch (\Throwable) { return 'wartet'; }
    }
    /** Lässt sich der Patient am Bogen (noch) wählen? Nicht aus einem Aufruf aus T2med, und nicht, solange von diesem Bogen etwas in eine Akte unterwegs ist. */
    public static function waehlbar(array $e): bool {
        return ($e['pid'] ?? '') === '' && in_array($e['status'] ?? '', ['ausgefuellt', 'abgelegt'], true) && (int)($e['unklar'] ?? 0) === 0 && ($e['kontakt_offen'] ?? '') === ''
            && !($m = Uebertragung::marke($e))->unklar() && !$m->fehlt();
    }
    /** Patient am Bogen gewählt oder geändert: Es zählt die Nummer, und das Geburtsdatum muss passen. Hatte der Bogen schon eine, ziehen seine Angaben in der Auswertung um. */
    public static function waehlen(\PraxisherzModul $k, string $id, string $nummer): void {
        $e = Einladungen::eins($id); $nr = ltrim(trim($nummer), '0');
        if (!$e || (int)$e['geb_ok'] !== 1 || ($e['vertretung'] ?? '') !== '' || !self::waehlbar($e)) throw new \InvalidArgumentException('Hier lässt sich der Patient gerade nicht ändern.');
        $v = class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null; $z = $v !== null && preg_match('/^[1-9][0-9]{0,11}$/D', $nr) ? $v::nachPatientennummer($nr) : null;
        if (!$z) throw new \InvalidArgumentException('Bitte einen Patienten aus dem Verzeichnis wählen.');
        if ((string)$z['geburt'] !== (string)$e['geburtsdatum']) throw new \InvalidArgumentException('Das Geburtsdatum passt nicht zu diesem Fragebogen.');
        self::nummerSetzen($k, $e, $nr);
    }
    /** Die Nummer steht jetzt fest (gewählt oder beim Ablegen aus T2med): am Bogen merken und melden */
    public static function nummerSetzen(\PraxisherzModul $k, array $e, string $nummer): void {
        $nr = ltrim(trim($nummer), '0'); if (!preg_match('/^[1-9][0-9]{0,11}$/D', $nr) || $nr === ltrim((string)$e['nummer'], '0')) return;
        Speicher::pdo()->prepare('UPDATE einladungen SET nummer = ? WHERE id = ?')->execute([$nr, (string)$e['id']]);
        self::melden(['nummer' => $nr] + $e, Einladungen::antworten($k, $e));
    }
}
