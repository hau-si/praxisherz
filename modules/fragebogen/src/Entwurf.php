<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Entwürfe des Editors (Wahl des Nutzers 22.12.2026): Jede Änderung wird von selbst als Entwurf gespeichert, auch halbfertig. Verschickt, übersetzt und exportiert
 * wird immer der übernommene Bogen (Tabelle boegen); erst „Übernehmen“ prüft den Entwurf und ersetzt ihn. Je Bogen gibt es einen Entwurf für das ganze Team; „stand“
 * zählt jede Speicherung, damit zwei Personen sich nichts überschreiben. Neue Bögen haben die Bogennummer 0, bis sie übernommen sind.
 */
final class Entwurf {
    /** Höchstens so viele Zeichen (eigene Bilder liegen als Data-URL im Bogen). */
    public const MAX = 4000000;

    /**
     * Felder des Editor-Formulars als Bogen, ungeprüft und ohne Sprachfassungen (die gehören zum übernommenen Bogen).
     * aktiv_vorher = Stand des Schalters, den der Editor zuletzt kannte (null = unbekannt).
     * @return array{titel:string, kurz:string, aktiv:bool, aktiv_vorher:?bool, daten:array}
     */
    public static function ausFormular(array $p): array {
        $t = static fn(string $f, string $vorgabe = ''): string => is_string($p[$f] ?? null) ? mb_scrub($p[$f], 'UTF-8') : $vorgabe;
        $d = json_decode($t('daten'), true);
        $stufen = [];
        foreach (preg_split('/\R/', $t('stufen')) ?: [] as $zeile) {
            if (preg_match('/^\s*(-?\d{1,3})\s*[:=]\s*(.+)$/u', $zeile, $m)) $stufen[] = ['ab' => (int)$m[1], 'text' => trim($m[2])];
        }
        $faelle = [];
        foreach (array_keys(Wege::FAELLE) as $f) foreach (['titel', 'einleitung'] as $x) if (is_string($p['faelle'][$f][$x] ?? null)) $faelle[$f][$x] = mb_scrub($p['faelle'][$f][$x], 'UTF-8');
        return ['titel' => $t('titel'), 'kurz' => $t('kurz'), 'aktiv' => $t('aktiv') === '1', 'aktiv_vorher' => isset($p['aktiv_vorher']) ? $t('aktiv_vorher') === '1' : null, 'daten' => ['einleitung' => $t('einleitung'),
            'bausteine' => array_values(array_filter(is_array($d['bausteine'] ?? null) ? $d['bausteine'] : [], 'is_array')), 'wertung' => ['aktiv' => $t('wertung') === '1', 'stufen' => $stufen],
            'kuerzel' => $t('kuerzel', 'FB'), 'akte' => $t('akte') === '1', 'kategorie' => $t('kategorie'), 'anrede' => $t('anrede'), 'kurzbogen' => $t('kurzbogen'), 'link_tage' => $t('link_tage'), 'versicherung' => is_string($p['versicherung'] ?? null) ? $p['versicherung'] : null,   // „-“ = noch nicht festgelegt
            'faelle' => $faelle, 'symbol' => $t('symbol'), 'farbe' => $t('farbe', '0')]];
    }

    private static function zeile(array|false $z): ?array {
        if (!$z) return null;
        $d = (array)json_decode((string)$z['daten'], true);
        return ['id' => (int)$z['id'], 'bogen' => (int)$z['bogen_id'], 'stand' => (int)$z['stand'], 'geaendert' => (int)$z['geaendert'], 'von' => (string)$z['geaendert_von']] + $d + ['titel' => '', 'kurz' => '', 'aktiv' => true, 'daten' => []];
    }

    public static function eins(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM entwuerfe WHERE id = ?');
        $s->execute([$id]);
        return self::zeile($s->fetch());
    }

    public static function zumBogen(int $bogenId): ?array {
        if ($bogenId < 1) return null;
        $s = Speicher::pdo()->prepare('SELECT * FROM entwuerfe WHERE bogen_id = ?');
        $s->execute([$bogenId]);
        return self::zeile($s->fetch());
    }

    /** @return list<array> alle Entwürfe, neue Bögen und zuletzt geänderte zuerst */
    public static function alle(): array {
        return array_map(self::zeile(...), Speicher::pdo()->query('SELECT * FROM entwuerfe ORDER BY bogen_id = 0 DESC, geaendert DESC')->fetchAll());
    }

    /**
     * Speichern: $id 0 und $stand 0 = noch kein Entwurf; sonst müssen beide zum gespeicherten passen. $version = Fassung des Bogens, die dieser Editor geladen hat.
     * aktiv in der Antwort = Schalter, wie er jetzt gilt (siehe schalter()).
     * @return array{id:int, stand:int, aktiv:bool}
     */
    public static function speichern(int $id, int $bogenId, int $stand, int $version, array $inhalt, string $wer): array {
        $inhalt = self::schalter($inhalt, $id > 0 ? self::eins($id) : null, $bogenId);
        $json = json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || strlen($json) > self::MAX) throw new \InvalidArgumentException('Der Fragebogen ist zu groß.');
        $pdo = Speicher::pdo();
        $wer = mb_substr($wer, 0, 80);
        if ($id > 0) {
            $s = $pdo->prepare('UPDATE entwuerfe SET daten = ?, stand = stand + 1, geaendert = ?, geaendert_von = ? WHERE id = ? AND bogen_id = ? AND stand = ?');
            $s->execute([$json, time(), $wer, $id, $bogenId, $stand]);
            if ($s->rowCount() !== 1) throw self::konflikt(self::eins($id), $wer);
            return ['id' => $id, 'stand' => $stand + 1, 'aktiv' => $inhalt['aktiv']];
        }
        if ($bogenId > 0) {
            $s = $pdo->prepare('SELECT version FROM boegen WHERE id = ?');
            $s->execute([$bogenId]);
            $jetzt = $s->fetchColumn();
            if ($jetzt === false) throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
            if ((int)$jetzt !== $version) throw self::konflikt(null, $wer);
        }
        $s = $pdo->prepare('INSERT OR IGNORE INTO entwuerfe (bogen_id, daten, geaendert, geaendert_von) VALUES (?, ?, ?, ?)');
        $s->execute([$bogenId, $json, time(), $wer]);
        if ($s->rowCount() !== 1) throw self::konflikt(self::zumBogen($bogenId), $wer);
        return ['id' => (int)$pdo->lastInsertId(), 'stand' => 1, 'aktiv' => $inhalt['aktiv']];
    }

    /**
     * „Eingeschaltet“ zusammenführen: Wurde der Schalter im Editor nicht angefasst, gilt der gespeicherte – jemand kann den Bogen inzwischen in der Liste
     * ein- oder ausgeschaltet haben.
     */
    private static function schalter(array $inhalt, ?array $da, int $bogenId): array {
        $vorher = $inhalt['aktiv_vorher'] ?? null;
        unset($inhalt['aktiv_vorher']);
        if ($vorher === null || $inhalt['aktiv'] !== $vorher) return $inhalt;
        $da ??= $bogenId > 0 ? Boegen::eins($bogenId) : null;
        if ($da) $inhalt['aktiv'] = (bool)$da['aktiv'];
        return $inhalt;
    }

    private static function konflikt(?array $da, string $wer): \RuntimeException {
        // Eigene Änderung: ein zweites Fenster, oder kurz vor dem Neuladen getippt und erst danach hier angekommen
        if ($da && $da['von'] !== '' && $da['von'] === $wer) return new \RuntimeException('Es gibt schon eine neuere Fassung von Ihnen, z. B. aus einem anderen Fenster. Bitte die Seite neu laden.');
        return new \RuntimeException(($da && $da['von'] !== '' ? $da['von'] . ' hat' : 'Jemand hat') . ' diesen Fragebogen inzwischen geändert. Bitte die Seite neu laden.');
    }

    /** Entwurf prüfen und als gültigen Bogen speichern. @return int Nummer des Bogens */
    public static function uebernehmen(int $id, int $bogenId, int $stand, array $inhalt, string $wer): int {
        $e = $id > 0 ? self::eins($id) : self::zumBogen($bogenId);
        // Ohne Angabe des Entwurfs (kein Skript, ältere Seite) gilt das Formular; ein Entwurf einer anderen Person geht dabei nie verloren.
        if ($id > 0 ? !$e || $e['bogen'] !== $bogenId || $e['stand'] !== $stand : $e !== null) throw new \InvalidArgumentException(self::konflikt($e, $wer)->getMessage());
        $inhalt = self::schalter($inhalt, $e, $bogenId);
        $sprachen = $bogenId > 0 ? (Boegen::eins($bogenId)['daten']['sprachen'] ?? []) : [];
        $neu = Boegen::speichern($bogenId, $inhalt['titel'], $inhalt['kurz'], $inhalt['aktiv'], $inhalt['daten'] + ['sprachen' => $sprachen], $wer);
        if ($e) self::loeschen($e['id']);
        return $neu;
    }

    public static function loeschen(int $id): void { Speicher::pdo()->prepare('DELETE FROM entwuerfe WHERE id = ?')->execute([$id]); }
    public static function bogenWeg(int $bogenId): void { if ($bogenId > 0) Speicher::pdo()->prepare('DELETE FROM entwuerfe WHERE bogen_id = ?')->execute([$bogenId]); }

    /** Der Schalter in der Liste gilt sofort; ein offener Entwurf soll ihn beim Übernehmen nicht zurückstellen. Der Stand zählt dabei nicht weiter: Wer den Bogen offen hat, arbeitet weiter. */
    public static function einschalten(int $bogenId, bool $an): void {
        $e = self::zumBogen($bogenId);
        if (!$e || $e['aktiv'] === $an) return;
        $inhalt = ['aktiv' => $an] + array_intersect_key($e, ['titel' => 1, 'kurz' => 1, 'daten' => 1]);
        Speicher::pdo()->prepare('UPDATE entwuerfe SET daten = ? WHERE id = ? AND stand = ?')->execute([json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $e['id'], $e['stand']]);
    }

    /**
     * Bogen, wie ihn der Patient auf diesem Weg bekommt – dieselben Schritte wie beim Schicken. Halbfertige Fragen (noch ohne Text, zu wenige Antworten) sind dafür
     * ergänzt; „fehler“ nennt, was vor dem Übernehmen noch fehlt.
     * @return array{titel:string, bogen:?array, fehler:string}
     */
    public static function vorschau(array $inhalt, array $sprachen, array $weg): array {
        $fehler = trim($inhalt['titel']) === '' ? 'Bitte einen Titel eintragen.' : '';
        $d = $inhalt['daten'] + ['sprachen' => $sprachen];
        try {
            $g = Boegen::pruefen($d);
        } catch (\InvalidArgumentException $x) {
            $fehler = $x->getMessage();
            $d['bausteine'] = self::ergaenzen($d['bausteine']);
            $d['kuerzel'] = 'FB';
            try { $g = Boegen::pruefen($d); } catch (\InvalidArgumentException) { return ['titel' => '', 'bogen' => null, 'fehler' => $fehler]; }
        }
        $f = Laborwahl::einsetzen(Boegen::fuerPatient($g, '', null, Wege::pruefen($g, $weg, 'gesetzlich')), 50, '');       // Zusatzwerte: Beispiel mit 50 Jahren
        return ['titel' => (string)($f['titel'] ?? $inhalt['titel']), 'bogen' => Boegen::fuerBriefkasten($f), 'fehler' => $fehler];
    }

    /** Nur für die Vorschau: Lücken füllen und weglassen, was sich noch nicht prüfen lässt. */
    private static function ergaenzen(array $liste): array {
        $o = [];
        foreach ($liste as $b) {
            if (($b['typ'] ?? '') === 'ergebnis') continue;
            if (trim((string)(is_scalar($b['frage'] ?? '') ? $b['frage'] ?? '' : '')) === '' && (($b['typ'] ?? '') !== 'info' || ($b['text'] ?? '') === '')) $b['frage'] = ($b['typ'] ?? '') === 'info' ? '(noch ohne Text)' : '(noch ohne Frage)';
            unset($b['eintrag']);
            if (in_array($b['typ'] ?? '', ['auswahl', 'mehrfach'], true)) {
                $b['optionen'] = array_map(static fn($x) => is_array($x) && trim((string)($x['text'] ?? '')) !== '' ? $x : ['text' => '…'], is_array($b['optionen'] ?? null) ? $b['optionen'] : []);
                while (count($b['optionen']) < 2) $b['optionen'][] = ['text' => '…'];
            }
            // Nur behalten, was für sich besteht: Eine unfertige Bedingung oder Angabe soll nicht die ganze Vorschau verhindern.
            foreach ([$b, array_diff_key($b, ['wenn' => 1, 'nur' => 1, 'min' => 1, 'max' => 1])] as $x) {
                try { Boegen::pruefen(['bausteine' => [...$o, $x]]); $o[] = $x; break; } catch (\InvalidArgumentException) { continue; }
            }
        }
        return $o;
    }
}
