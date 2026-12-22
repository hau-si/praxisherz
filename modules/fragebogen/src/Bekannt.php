<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Schon Festgelegtes nur bestätigen (Wunsch des Nutzers 22.12.2026): Steht beim Patienten im Verzeichnis der Basis bereits „ja“ zu einer Einwilligung bzw. ein
 * Rechnungsweg, zeigt die Patientenseite statt der Frage nur den Stand mit „Ändern“; ohne Klick gilt er als bestätigt.
 *
 * Feld am Baustein der Einladung: bekannt = Nummer der Antwort (bei „janein“ das Wort ja), thema = email | sms | erinnerung | rechnung | abrechnung (Beschriftung der Zeile; mehrere mit Leerzeichen). Mehr erfährt der Briefkasten
 * nicht (dazu zu = Kennung der Frage an ihrem Einwilligungstext und ihrer eigenen Unterschrift: beides erscheint nur nach „Ändern“) – nie Name, Kontakt, Zeit oder Quelle. Im Paket stehen nur bestätigte Fragen zusätzlich in „bestaetigt“ (Liste der Kennungen); alles andere hat der Patient
 * bewusst beantwortet. Beim Abholen zählt eine bloße Bestätigung nur, wenn das Verzeichnis noch denselben Stand hat, sonst steht sie in „ueberholt“ (Kennung → Grund),
 * wird nicht gemeldet und ist in Ansicht, PDF und Akte vermerkt. Lässt sich das Verzeichnis gerade nicht lesen, steht sie in „ungeprueft“; der Abgleich holt es nach. Format: docs/MODUL-SCHNITTSTELLE.md.
 */
final class Bekannt {
    /** Verzeichnis (rechnung, passwort) → Bedeutung der Antwort (Boegen::VERSAND). */
    private const RECHNUNG = ['post' => ['' => 'post', 'sms' => 'post', 'geb' => 'post'], 'postdup' => ['' => 'postdup', 'sms' => 'postdup', 'geb' => 'postdup'],
        'mail' => ['' => 'email', 'sms' => 'emailsms', 'geb' => 'emailgeb']];
    /** Bedeutung → Einwilligung im Verzeichnis. */
    private const ARTEN = Boegen::EINW_FELDER + [Abrechnung::FELD => 'abrechnung'];
    private const UNLESBAR = 'Verzeichnis nicht erreichbar';
    private const STAND = ['ja' => 'zugestimmt', 'nein' => 'abgelehnt', '' => 'nichts festgelegt', 'geschickt' => 'nichts festgelegt'];

    /**
     * Eintrag des Verzeichnisses, nur bei einem sicheren Treffer: Patientennummer (und Geburtsdatum) bzw. Name und Geburtsdatum ohne Namensvetter.
     * $grund sagt, warum es keinen gibt. Was die Basis noch nicht übernommen hat (ein „Nein“ oder ein anderer Weg aus einem anderen Bogen), zählt schon.
     */
    private static function eintrag(?array $patient, ?string &$grund = null): ?array {
        $grund = self::UNLESBAR;
        if (!class_exists('PraxisherzPatienten')) return null;
        try {
            $v = \PraxisherzPatienten::verzeichnis();
            if (!$v || !method_exists($v, 'sicher') || !method_exists($v, 'einwilligungen') || (method_exists($v, 'bereit') && !$v::bereit())) return null;
            $wartend = $patient !== null && method_exists('PraxisherzPatienten', 'wartend') ? \PraxisherzPatienten::wartend($patient) : [];      // vor dem Verzeichnis lesen
            $e = $patient === null ? null : $v::sicher($patient);
            if ($e && (ltrim((string)$patient['nummer'], '0') === '' || (string)$e['nummer'] === '') && $v::mehrdeutig($patient)) $e = null;
            foreach ($e ? $wartend : [] as $m) {
                foreach (['rechnung', 'passwort', 'dokumente'] as $f) if (is_string($m[$f] ?? null) && $m[$f] !== '') $e[$f] = $m[$f];
                foreach (self::ARTEN as $feld => $art) if (($m[$feld] ?? null) === 'nein' && isset($v::EINW_ARTEN[$art])) $e[$v::EINW_ARTEN[$art][0]] = 'nein';
            }
        } catch (\Throwable) { return null; }
        $grund = $e ? '' : 'Patient im Verzeichnis nicht sicher gefunden';
        return $e;
    }

    /** Bedeutungen dieser Frage: Feld → Antworten, z. B. einwilligung → [ja, nein]. */
    private static function felder(array $b): array {
        $o = ($b['typ'] ?? '') === 'auswahl' ? array_filter(array_intersect_key($b, Boegen::EINW_FELDER + ['versand' => 1]), 'is_array') : [];
        return $o + (Abrechnung::zaehlt($b) ? [Abrechnung::FELD => Abrechnung::werte($b)] : []);
    }

    /** Stand im Verzeichnis zu einem Feld, in den Worten des Bausteins ('' = nichts). */
    private static function stand(string $feld, array $eintrag): string {
        if ($feld === 'versand') return self::RECHNUNG[(string)($eintrag['rechnung'] ?? '')][(string)($eintrag['passwort'] ?? '')] ?? '';
        $v = \PraxisherzPatienten::verzeichnis();
        return $v ? (string)($v::einwilligungen($eintrag)[self::ARTEN[$feld]]['stand'] ?? '') : '';
    }

    /**
     * Nummer der Antwort (bei „janein“ das Wort ja), die beim Patienten schon gilt, oder null = normale Frage. Einwilligungen nur bei „ja“, der Rechnungsweg nur, wenn genau eine Antwort passt.
     * Hat eine Frage mehrere Bedeutungen, müssen alle zu derselben Antwort passen; sagt sie auch etwas über Dokumente, muss auch das stimmen.
     */
    private static function nummer(array $b, array $eintrag): int|string|null {
        $treffer = null;
        foreach (self::felder($b) as $feld => $werte) {
            $stand = self::stand($feld, $eintrag);
            if ($stand === '' || ($feld !== 'versand' && $stand !== 'ja')) return null;
            $passt = array_keys($werte, $stand, true);
            if (count($passt) !== 1 || ($treffer !== null && $treffer !== $passt[0])) return null;
            $treffer = $passt[0];
        }
        if ($treffer === null || ($b['typ'] === 'auswahl' && !isset($b['optionen'][$treffer]))) return null;
        $dok = (string)($b['dokversand'][$treffer] ?? '');
        return $dok !== '' && $dok !== (string)($eintrag['dokumente'] ?? '') ? null : $treffer;
    }

    /** Bogen für diesen Patienten (Einladungen::anlegen): bekannte Punkte kennzeichnen. $patient wie Zentral::patient; unbekannt = Bogen bleibt, wie er ist. */
    public static function setzen(array $bogen, ?array $patient): array {
        $fragen = array_filter($bogen['bausteine'], static fn($b) => self::felder($b) !== []);
        if (!$fragen || $patient === null || ($e = self::eintrag($patient)) === null) return $bogen;
        foreach ($fragen as $i => $b) {
            if (($n = self::nummer($b, $e)) === null) continue;
            $f = array_keys(self::felder($b));
            $bogen['bausteine'][$i]['bekannt'] = $n;
            $bogen['bausteine'][$i]['thema'] = implode(' ', array_map(static fn(string $x): string => $x === 'versand' ? 'rechnung' : self::ARTEN[$x], $f));
            if (!in_array(Abrechnung::FELD, $f, true)) continue;
            // Text und eigene Unterschrift zur Verrechnungsstelle nicht noch einmal verlangen
            $zu = array_column([...Abrechnung::texte($bogen['bausteine'], (string)$b['id']), ...Abrechnung::eigene($bogen['bausteine'], (string)$b['id'])], 'id');
            foreach ($bogen['bausteine'] as $j => $x) if (in_array($x['id'], $zu, true)) $bogen['bausteine'][$j]['zu'] = (string)$b['id'];
        }
        return $bogen;
    }

    /** Bogen zum Prüfen der Antworten: ohne Text und Unterschrift zu Fragen, die der Patient nur bestätigt hat (sonst fehlte eine Pflichtunterschrift). */
    public static function ohneEntfallenes(array $bogen, array $paket): array {
        $nur = self::ausPaket($bogen, is_array($paket['antworten'] ?? null) ? $paket['antworten'] : [], $paket['bestaetigt'] ?? null);
        if ($nur) $bogen['bausteine'] = array_values(array_filter($bogen['bausteine'], static fn($b) => !in_array($b['zu'] ?? null, $nur, true)));
        return $bogen;
    }

    /** Nur bestätigte Fragen aus dem Paket: gilt nur, wo der Bogen einen Stand gezeigt hat und genau diese Antwort im Paket steht. @return list<string> */
    public static function ausPaket(array $bogen, array $antworten, mixed $roh): array {
        if (!is_array($roh)) return [];
        $aus = [];
        foreach ($bogen['bausteine'] as $b) if (isset($b['bekannt']) && in_array($b['id'], $roh, true) && ($antworten[$b['id']] ?? null) === $b['bekannt']) $aus[] = (string)$b['id'];
        return $aus;
    }

    /**
     * Bestätigungen gegen den heutigen Stand im Verzeichnis und gegen die bewussten Antworten desselben Bogens halten (beim Abholen, vor der Freigabe und vor jeder
     * Meldung). Liefert den Inhalt mit „ueberholt“ bzw. „ungeprueft“ (Verzeichnis nicht lesbar). Bewusst Beantwortetes bleibt unberührt.
     */
    public static function pruefen(array $e, array $inhalt): array {
        unset($inhalt['ueberholt'], $inhalt['ungeprueft']);
        $nur = is_array($inhalt['bestaetigt'] ?? null) ? $inhalt['bestaetigt'] : [];
        if (!$nur) return $inhalt;
        $grund = '';
        $v = self::eintrag(Zentral::patient($e), $grund);
        foreach ($e['bogen']['bausteine'] ?? [] as $b) {
            if (!in_array($b['id'], $nur, true)) continue;
            if (self::widersprochen($b, $e['bogen']['bausteine'], $inhalt)) { $inhalt['ueberholt'][$b['id']] = 'an anderer Stelle im Bogen anders beantwortet'; continue; }
            if ($v === null && $grund === self::UNLESBAR) { $inhalt['ungeprueft'][] = $b['id']; continue; }
            if ($v !== null && self::nummer($b, $v) === $b['bekannt']) continue;
            $inhalt['ueberholt'][$b['id']] = $v === null ? $grund : 'im Verzeichnis steht inzwischen: ' . implode(', ', array_map(static function (string $feld) use ($v): string {
                $s = self::stand($feld, $v);
                return $feld === 'versand' ? (Boegen::VERSAND[$s] ?? 'nichts festgelegt') : (self::STAND[$s] ?? 'nichts festgelegt');
            }, array_keys(self::felder($b))));
        }
        return $inhalt;
    }

    /** Hat der Patient dieselbe Sache in einer anderen Frage bewusst anders beantwortet? */
    private static function widersprochen(array $b, array $bausteine, array $inhalt): bool {
        foreach ($bausteine as $x) {
            $w = $inhalt['antworten'][$x['id']] ?? null;
            if (!(is_int($w) || ($x['typ'] === 'janein' && is_string($w))) || in_array($x['id'], $inhalt['bestaetigt'], true)) continue;
            foreach (array_intersect_key(self::felder($x), self::felder($b)) as $feld => $werte) if (($werte[$w] ?? '') !== '' && $werte[$w] !== ($b[$feld][$b['bekannt']] ?? '')) return true;
        }
        return false;
    }

    /** Bausteine in der Reihenfolge, in der ihre Antworten zählen: bewusst Beantwortetes vor nur Bestätigtem. */
    public static function reihenfolge(array $bausteine, array $inhalt): array {
        $nur = is_array($inhalt['bestaetigt'] ?? null) ? $inhalt['bestaetigt'] : [];
        if ($nur) usort($bausteine, static fn($a, $b) => in_array($a['id'] ?? '', $nur, true) <=> in_array($b['id'] ?? '', $nur, true));
        return $bausteine;
    }

    /**
     * Wie pruefen(), vor Freigabe und Nachholen; das Ergebnis wird an der Einladung gespeichert. Einmal Überholtes bleibt überholt. $erneut = schon einmal
     * gemeldet: Das Ergebnis gilt nur für diese Meldung, der Bogen behält den Vermerk von damals (Nachweis).
     */
    public static function auffrischen(\PraxisherzModul $k, array $e, array $inhalt, bool $erneut = false): array {
        if (empty($inhalt['bestaetigt'])) return $inhalt;
        $neu = self::pruefen($e, $inhalt);
        foreach ($inhalt['ueberholt'] ?? [] as $id => $grund) {
            $neu['ueberholt'][$id] = $grund;
            if (isset($neu['ungeprueft']) && !($neu['ungeprueft'] = array_values(array_diff($neu['ungeprueft'], [$id])))) unset($neu['ungeprueft']);
        }
        if (!$erneut && $neu != $inhalt) Einladungen::inhaltSpeichern($k, (string)$e['id'], $neu);
        return $neu;
    }

    /** Zählt diese Antwort nicht, weil sie nur bestätigt war und das Verzeichnis inzwischen etwas anderes sagt (ueberholt) oder nicht lesbar war (ungeprueft)? */
    public static function zaehltNicht(array $inhalt, string $id): bool { return isset($inhalt['ueberholt'][$id]) || in_array($id, $inhalt['ungeprueft'] ?? [], true); }

    /** Zusatz hinter der Antwort in Ansicht, PDF, Akte und Kurzfassung: '' | „ (bestätigt)“ | „ (bestätigt, nicht übernommen: …)“. */
    public static function zusatz(array $inhalt, string $id): string {
        if (!in_array($id, is_array($inhalt['bestaetigt'] ?? null) ? $inhalt['bestaetigt'] : [], true)) return '';
        if (in_array($id, $inhalt['ungeprueft'] ?? [], true)) return ' (bestätigt, noch nicht übernommen: ' . self::UNLESBAR . ')';
        return is_string($inhalt['ueberholt'][$id] ?? null) ? ' (bestätigt, nicht übernommen: ' . $inhalt['ueberholt'][$id] . ')' : ' (bestätigt)';
    }

    /** Hinweis oben in der Ansicht der Praxis, '' = alles in Ordnung. */
    public static function hinweis(array $e, array $inhalt): string {
        $was = $offen = [];
        foreach ($e['bogen']['bausteine'] ?? [] as $b) {
            $name = '„' . (string)($b['kurz'] ?? $b['frage']) . '“';
            if (isset($inhalt['ueberholt'][$b['id']])) $was[] = $name . ' (' . $inhalt['ueberholt'][$b['id']] . ')';
            elseif (self::zaehltNicht($inhalt, (string)$b['id'])) $offen[] = $name;
        }
        return trim(($was ? 'Der Patient hat nur den gezeigten Stand bestätigt; er gilt nicht mehr und wurde nicht übernommen: ' . implode('; ', $was) . '. ' : '')
            . ($offen ? 'Noch nicht übernommen, weil das Verzeichnis gerade nicht lesbar ist: ' . implode('; ', $offen) . '. ' . ((int)($e['geb_ok'] ?? 0) === 1 ? 'Das wird von selbst nachgeholt.' : '') : ''));
    }
}
