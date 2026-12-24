<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Warnzeichen („für den Arzt hervorheben“, Kurzfassung) gehen nicht unter: Ein ausgefüllter Bogen mit einem Warnzeichen steht in jedem Reiter ganz oben und
 * auf der Startseite unter „Jetzt wichtig“ (nur die Zahl), bis eine Ärztin oder ein Arzt „Gesehen“ tippt – auch wenn er schon in der Akte oder im Archiv liegt.
 * Das ist keine Überwachung: Bögen kommen auch nachts. Deshalb steht an jeder solchen Frage beim Patienten der Hinweis auf 112.
 *
 * einladungen.warn: 0 = kein Warnzeichen, OFFEN = noch nicht gesehen, GESEHEN = gesehen (warn_von, warn_zeit), PRUEFEN = aus der Zeit vor Fassung 21.
 */
final class Warnzeichen {
    public const OFFEN = 1, GESEHEN = 2, PRUEFEN = -1;
    public const MARKE_MAX = 90;
    /** Stopp-Hinweis, der beim Patienten gleich nach dem Antippen erscheint (Baustein-Feld stopp; Wortlaut in formular.js). */
    public const STOPP = ['112' => 'Sofort 112 anrufen', 'heute' => 'Heute in der Praxis anrufen, sonst 116117'];
    public const STOPP_TYPEN = ['janein', 'auswahl', 'mehrfach'];

    /**
     * Was der Briefkasten für den Stopp-Hinweis braucht: Art und auslösende Antworten – nicht, was die Praxis sonst hervorhebt. Antworten mit praxis = true warnen nur
     * die Praxis (dort rot wie jedes Warnzeichen), mit still = true sind sie nur ein Hinweis; ohne stopp am Baustein warnt die ganze Frage nur die Praxis. @return array{art:string, bei:list<int|string>}|null
     */
    public static function stopp(array $b): ?array {
        if (!isset($b['stopp']) || ($b['arzt'] ?? '') !== 'warnzeichen') return null;
        $bei = ($b['typ'] ?? '') === 'janein' ? [($b['arzt_nein'] ?? false) === true ? 'nein' : 'ja'] : array_keys(array_filter($b['optionen'] ?? [], static fn($o) => ($o['arzt'] ?? false) === true && !isset($o['praxis']) && !isset($o['still'])));
        return $bei ? ['art' => (string)$b['stopp'], 'bei' => $bei] : null;
    }

    /**
     * Beim Patienten warnt nur starke, plötzliche Luftnot, der Rest nur in der Praxis (Entscheidung des Nutzers 24.12.2026): Aus der früheren Antwort der mitgelieferten
     * Kurzfragebögen werden zwei, damit in der Praxis nichts verloren geht. Frage → früherer Text → [für Patient und Praxis, nur für die Praxis].
     */
    private const LUFTNOT = ['anjetzt' => ['Atemnot' => ['Starke, plötzliche Luftnot', 'Andere Luftnot']], 'atjetzt' => ['Atemnot in Ruhe oder beim Sprechen' => ['Starke, plötzliche Luftnot', 'Andere Luftnot in Ruhe oder beim Sprechen']],
        'drjetzt' => ['Atemnot' => ['Starke, plötzliche Luftnot', 'Andere Luftnot']], 'hajetzt' => ['Sehr schnelle Atmung oder Atemnot' => ['Starke, plötzliche Luftnot', 'Sehr schnelle Atmung oder andere Luftnot']],
        'majetzt' => ['Schmerzen in der Brust oder Atemnot' => ['Schmerzen in der Brust oder starke, plötzliche Luftnot', 'Andere Luftnot']]];

    /**
     * Vorhandene Kurzfragebögen und ihre Entwürfe auf die Stufen der mitgelieferten Muster bringen (Speicher, Fassung 22). Erkannt an der Kennung der Frage und am
     * unveränderten Text der Antwort; was die Praxis selbst geschrieben oder anders eingestellt hat, bleibt. Einladungen behalten ihren Bogen.
     */
    public static function stufenNachtragen(\PDO $pdo): void {
        $soll = [];
        foreach (Muster::dateien() as $m) if (Kurzbogen::ist($m)) foreach ($m['bausteine'] as $b) if (($b['arzt'] ?? '') === 'warnzeichen') $soll[$b['id']] = array_column($b['optionen'] ?? [], null, 'text');
        foreach (['boegen' => 'version', 'entwuerfe' => 'stand'] as $tab => $zaehler) foreach ($pdo->query("SELECT id, daten FROM $tab")->fetchAll() as $z) {
            $d = json_decode((string)$z['daten'], true);
            $bogen = is_array($d) ? ($tab === 'boegen' ? $d : ($d['daten'] ?? null)) : null;
            if (!is_array($bogen) || empty($bogen['kurzbogen']) || !is_array($bogen['bausteine'] ?? null)) continue;
            $vorher = $bogen['bausteine'];
            foreach ($vorher as $i => $b) if (is_array($b) && isset($soll[$b['id'] ?? ''])) $bogen = self::stufenSetzen($bogen, $i, $soll[$b['id']]);
            if ($bogen['bausteine'] === $vorher) continue;
            if ($tab === 'boegen') $d = $bogen; else $d['daten'] = $bogen;
            $neu = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            // Zähler erhöhen: Ein Editor, der noch die alte Fassung zeigt, überschreibt nichts
            if ($neu !== '') $pdo->prepare("UPDATE $tab SET daten = ?, $zaehler = $zaehler + 1 WHERE id = ?")->execute([$neu, $z['id']]);
        }
    }

    /** @param array<string,array> $soll Antworten des Musters nach ihrem Text */
    private static function stufenSetzen(array $bogen, int $nr, array $soll): array {
        $b = $bogen['bausteine'][$nr];
        if (($b['arzt'] ?? '') !== 'warnzeichen' || !is_array($b['optionen'] ?? null)) return $bogen;
        $aus = [];
        foreach (array_values($b['optionen']) as $o) {
            if (!is_array($o) || ($o['arzt'] ?? false) !== true) { $aus[] = $o; continue; }
            [$text, $dazu] = self::LUFTNOT[$b['id']][$o['text'] ?? ''] ?? [$o['text'] ?? '', ''];
            $o['text'] = $text;
            foreach (['praxis', 'still'] as $stufe) if (isset($soll[$text][$stufe]) && !isset($o['praxis']) && !isset($o['still'])) $o[$stufe] = true;
            $aus[] = $o;
            if ($dazu === '') continue;
            $aus[] = array_diff_key(['text' => $dazu] + $o, ['praxis' => 1]) + (isset($o['still']) ? [] : ['praxis' => true]);      // hat die Praxis „nur Hinweis“ gewählt, gilt das für beide
            $bogen = self::antwortDazu($bogen, (string)$b['id'], count($aus) - 1);
        }
        $b['optionen'] = $aus;
        if (self::stopp($b) === null) unset($b['stopp']);      // keine Antwort warnt mehr den Patienten
        $bogen['bausteine'][$nr] = $b;
        return $bogen;
    }

    /** Vor der neuen Antwort $stelle stand die frühere: Bedingungen anderer Fragen und Übersetzungen zählen die Antworten durch und rücken mit. */
    private static function antwortDazu(array $bogen, string $id, int $stelle): array {
        foreach ($bogen['bausteine'] as &$b) if (is_array($b) && ($b['wenn']['id'] ?? '') === $id && is_numeric($b['wenn']['wert'] ?? null) && (int)$b['wenn']['wert'] >= $stelle) $b['wenn']['wert'] = (int)$b['wenn']['wert'] + 1;
        unset($b);
        if (is_array($bogen['sprachen'] ?? null)) foreach ($bogen['sprachen'] as &$s) if (is_array($s) && is_array($o = $s['bausteine'][$id]['optionen'] ?? null)) {
            array_splice($o, $stelle, 0, ['']);      // noch nicht übersetzt: Der Patient liest diese Antwort auf Deutsch
            $s['bausteine'][$id]['optionen'] = $o;
        }
        unset($s);
        return $bogen;
    }

    /** Notruf und „wird nicht sofort gelesen“ in allen Sprachen des Briefkastens. */
    private const NOTRUF = ['de' => 'Im Notfall rufen Sie bitte 112.', 'en' => 'In an emergency, please call 112.', 'tr' => 'Acil durumda lütfen 112’yi arayın.', 'ar' => 'في حالة الطوارئ يرجى الاتصال بالرقم 112.',
        'ru' => 'В экстренном случае звоните 112.', 'uk' => 'В екстреному випадку телефонуйте 112.', 'pl' => 'W nagłym przypadku proszę dzwonić pod numer 112.', 'ro' => 'În caz de urgență, sunați la 112.',
        'fr' => 'En cas d’urgence, appelez le 112.', 'it' => 'In caso di emergenza chiami il 112.', 'es' => 'En caso de emergencia, llame al 112.'];
    private const SPAETER = ['de' => 'Ihre Antworten werden nicht sofort gelesen.', 'en' => 'Your answers are not read immediately.', 'tr' => 'Yanıtlarınız hemen okunmaz.', 'ar' => 'لا تُقرأ إجاباتكم على الفور.',
        'ru' => 'Ваши ответы читают не сразу.', 'uk' => 'Ваші відповіді читають не одразу.', 'pl' => 'Państwa odpowiedzi nie są czytane od razu.', 'ro' => 'Răspunsurile dumneavoastră nu sunt citite imediat.',
        'fr' => 'Vos réponses ne sont pas lues immédiatement.', 'it' => 'Le Sue risposte non vengono lette subito.', 'es' => 'Sus respuestas no se leen de inmediato.'];

    /** Stand für die Spalte warn eines gerade ausgefüllten Bogens. */
    public static function stand(array $bogen, array $inhalt): int { return Kurzfassung::warnzeichen($bogen, $inhalt) ? self::OFFEN : 0; }

    /** An jede Frage mit Warnzeichen den Hinweis auf den Notruf setzen (Boegen::fuerPatient), in jeder Sprache des Bogens; was schon dasteht, nicht doppelt. */
    public static function einsetzen(array $bogen): array {
        foreach ($bogen['bausteine'] as $i => $b) {
            if (($b['arzt'] ?? '') !== 'warnzeichen') continue;
            $deutsch = (string)($b['hilfe'] ?? '');
            $bogen['bausteine'][$i]['hilfe'] = self::mitHinweis($deutsch, 'de');
            foreach (array_keys($bogen['sprachen'] ?? []) as $s)
                $bogen['sprachen'][$s]['bausteine'][$b['id']]['hilfe'] = self::mitHinweis((string)($bogen['sprachen'][$s]['bausteine'][$b['id']]['hilfe'] ?? $deutsch), (string)$s);
        }
        return $bogen;
    }

    private static function mitHinweis(string $hilfe, string $sprache): string {
        $teile = $hilfe !== '' ? [$hilfe] : [];
        if (preg_match('/(?<!\d)112(?!\d)/', $hilfe) !== 1) $teile[] = self::NOTRUF[$sprache] ?? self::NOTRUF['de'];
        $s = self::SPAETER[$sprache] ?? self::SPAETER['de'];
        if (!str_contains($hilfe, $s)) $teile[] = $s;
        return implode(' ', $teile);
    }

    /** Bedingung für das Aufräumen nach den Fristen: nie vor „Gesehen“, danach noch einen Tag. */
    public static function loeschbar(int $jetzt): string { return 'warn NOT IN (' . self::OFFEN . ', ' . self::PRUEFEN . ') AND warn_zeit < ' . ($jetzt - 86400); }

    public static function anzahl(): int { return (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen WHERE warn = ' . self::OFFEN)->fetchColumn(); }

    /** Offene Warnzeichen je Reiter der Liste. @return array<string,int> */
    public static function jeReiter(): array {
        $o = [];
        foreach (Speicher::pdo()->query('SELECT status, archiviert, vertretung, COUNT(*) AS n FROM einladungen WHERE warn = ' . self::OFFEN . ' GROUP BY status, archiviert, vertretung')->fetchAll() as $z) {
            $r = Einladungen::reiter((string)$z['status'], (int)$z['archiviert'], (string)$z['vertretung']);
            $o[$r] = ($o[$r] ?? 0) + (int)$z['n'];
        }
        return $o;
    }

    /** @return list<array> alle noch nicht gesehenen Bögen mit Warnzeichen, Neueste zuerst (mit Bogen und Antworten). */
    public static function offene(): array { return Speicher::pdo()->query('SELECT * FROM einladungen WHERE warn = ' . self::OFFEN . ' ORDER BY ausgefuellt DESC LIMIT 200')->fetchAll(); }

    /** Die Warnzeichen einer Zeile aus der Datenbank, gekürzt für die Liste; '' = gerade nicht lesbar. */
    public static function text(\PraxisherzModul $k, array $e): string {
        try {
            $t = implode('; ', Kurzfassung::warnzeichen(is_array($e['bogen']) ? $e['bogen'] : (array)json_decode((string)$e['bogen'], true), Einladungen::antworten($k, $e)));
        } catch (\Throwable) { return ''; }
        return mb_strlen($t) > self::MARKE_MAX ? mb_substr($t, 0, self::MARKE_MAX - 2) . ' …' : $t;
    }

    public static function gesehen(string $id, string $wer): void {
        $s = Speicher::pdo()->prepare('UPDATE einladungen SET warn = ?, warn_von = ?, warn_zeit = ? WHERE id = ? AND warn = ?');
        $s->execute([self::GESEHEN, $wer, time(), $id, self::OFFEN]);
        if ($s->rowCount() === 1) return;
        $e = Einladungen::eins($id);
        throw new \InvalidArgumentException($e && (int)$e['warn'] === self::GESEHEN ? 'Schon als gesehen vermerkt, von ' . $e['warn_von'] . '.' : 'Zu diesem Fragebogen gibt es kein offenes Warnzeichen.');
    }

    /** „Rückgängig“ gleich nach „Gesehen“, nur durch dieselbe Person. */
    public static function zurueck(\PraxisherzModul $k, string $id, string $wer): void {
        $s = Speicher::pdo()->prepare('UPDATE einladungen SET warn = ?, warn_von = \'\', warn_zeit = 0 WHERE id = ? AND warn = ? AND warn_von = ? AND warn_zeit > ?');
        $s->execute([self::OFFEN, $id, self::GESEHEN, $wer, time() - max(1, $k->rueckWarten())]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
    }

    /** Bögen von vor Fassung 21 einmal prüfen (dazu müssen die Antworten entschlüsselt werden); aus dem Abgleich. */
    public static function nachtragen(\PraxisherzModul $k, int $hoechstens = 100): void {
        $pdo = Speicher::pdo();
        $setzen = $pdo->prepare('UPDATE einladungen SET warn = ? WHERE id = ? AND warn = ' . self::PRUEFEN);
        foreach ($pdo->query('SELECT id, bogen, antworten FROM einladungen WHERE warn = ' . self::PRUEFEN . ' LIMIT ' . $hoechstens)->fetchAll() as $e) {
            try { $warn = self::stand((array)json_decode((string)$e['bogen'], true), Einladungen::antworten($k, $e)); } catch (\Throwable) { $warn = 0; }
            $setzen->execute([$warn, $e['id']]);
        }
    }
}
