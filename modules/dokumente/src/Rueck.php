<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * „Rückgängig“ nach Gesehen, Erledigt, Papierkorb und „Mehrere wählen“ (24.12.2026): Praxisherz merkt sich je Klick, was vorher und nachher in den
 * betroffenen Spalten stand, und zeigt auf der nächsten Seite, was geschehen ist – mit Knopf, solange die Praxis es eingestellt hat
 * (Praxis → Texte und Signatur). In der Adresse steht nur die Nummer des Klicks, nie Name oder Titel. Zurückgenommen wird nur, was seitdem niemand
 * weiter bearbeitet hat; was in der T2med-Akte steht oder verschickt ist, bleibt.
 */
final class Rueck {
    public const SPALTEN = ['status', 'vor_papierkorb', 'vidiert_von', 'vidiert_name', 'vidiert_zeit', 'vidiert_notiz', 'erledigt', 'erledigt_von', 'wieder', 'wieder_notiz', 'arzt', 'arzt_zeit', 'beantwortet', 'beantwortet_von'];
    /** Arten: Anfang des Satzes, Eintrag im Verlauf. */
    private const ARTEN = ['beantwortet' => ['Beantwortet', '„Beantwortet“ zurückgenommen'], 'gesehen' => ['Gesehen', '„Gesehen“ zurückgenommen'], 'erledigt' => ['Erledigt', '„Erledigt“ zurückgenommen'], 'patient' => ['Patient', 'Zuordnung des Patienten zurückgenommen'], 'papierkorb' => ['In den Papierkorb gelegt', 'Aus dem Papierkorb zurückgeholt'],
        't2med' => ['An T2med gegeben', 'Freigabe für T2med zurückgenommen']];
    /** So lange (Sekunden) steht der Satz ohne Knopf noch da, wenn die Seite neu lädt, und so lange nimmt der Server den Klick an. */
    private const SATZ = 60;
    private const GILT = 900;
    /** Zwei Klicks auf dasselbe „Gesehen“ innerhalb so vieler Sekunden sind einer. */
    private const DOPPELT = 4;

    /** Stand vor der Aktion; bei $art „patient“ die Zuordnung (Geschwister). @param list<int> $ids @return array<int,array<string,string>> */
    public static function stand(array $ids, string $art = ''): array {
        $o = [];
        foreach (array_slice(array_unique(array_map('intval', $ids)), 0, 100) as $id) {
            $d = Dokumente::eins($id);
            if ($d) $o[$id] = $art === 'patient' ? self::spalten($d, $art) + ['telefon' => ''] : self::spalten($d) + ['telefon' => (int)$d['mail_ordner'] > 0 ? Mailarchiv::mail($d)['telefon'] : ''];
        }
        return $o;
    }

    private static function namen(string $art): array { return array_flip($art === 'patient' ? Geschwister::SPALTEN : self::SPALTEN); }

    private static function spalten(array $d, string $art = ''): array { return array_map('strval', array_intersect_key($d, self::namen($art))); }

    /**
     * Nach der Aktion merken: Dokumente aus $vorher, die sich geändert haben, und die dabei angelegten Aufgaben. $ziel = Seite, auf der es wieder zu sehen
     * ist, $kim = [Postfach, Kennung] bei „An T2med geben“. Liefert die Nummer für die Adresse (0 = nichts geändert).
     */
    public static function merken(string $art, array $vorher, array $wer, string $ziel, array $aufgaben = [], string $zusatz = '', int $mitteilung = 0, array $kim = []): int {
        $dok = [];
        foreach (self::stand(array_keys($vorher), $art) as $id => $nach) if ($nach !== $vorher[$id]) $dok[$id] = ['v' => $vorher[$id], 'n' => $nach];
        if (!$dok || !isset(self::ARTEN[$art])) return 0;
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM rueck WHERE zeit < ?')->execute([time() - 86400]);
        $pdo->prepare('INSERT INTO rueck (wer, zeit, art, posten) VALUES (?, ?, ?, ?)')->execute([$wer['login'], time(), $art,
            (string)json_encode(['dok' => $dok, 'aufgaben' => array_values(array_map('intval', $aufgaben)), 'ziel' => $ziel, 'zusatz' => $zusatz] + ($mitteilung > 0 ? ['mitteilung' => $mitteilung] : []) + ($kim ? ['kim' => $kim] : []), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
        return (int)$pdo->lastInsertId();
    }

    /** Hat Praxisherz das Dokument danach selbst weiterbewegt (GDT-Datei am PC geschrieben: erledigt), bleibt der Klick davor rücknehmbar. $vor = Stand davor. */
    public static function nachziehen(array $vor): void {
        $id = (int)$vor['id'];
        $nach = Dokumente::eins($id);
        $s = Speicher::pdo()->prepare('SELECT id, posten FROM rueck WHERE zeit > ? AND weg = 0');
        $s->execute([time() - self::GILT]);
        foreach ($s->fetchAll() as $r) {
            $p = json_decode((string)$r['posten'], true);
            $n = $p['dok'][$id]['n'] ?? null;
            if (!$nach || !is_array($n) || array_diff_key($n, ['telefon' => 1]) != self::spalten($vor)) continue;
            $p['dok'][$id]['n'] = self::spalten($nach) + $n;
            Speicher::pdo()->prepare('UPDATE rueck SET posten = ? WHERE id = ?')->execute([(string)json_encode($p, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $r['id']]);
        }
    }

    private static function eins(int $id, string $login): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM rueck WHERE id = ? AND wer = ?');
        $s->execute([$id, $login]);
        $r = $s->fetch();
        $p = $r ? json_decode((string)$r['posten'], true) : null;
        return is_array($p) && is_array($p['dok'] ?? null) ? $r + ['p' => $p] : null;
    }

    /** Hat diese Person das Dokument eben erst als gesehen vermerkt? Dann ist es ein doppelter Klick (in gesperrt() fragen: auch gleichzeitige Klicks). */
    public static function doppelt(int $id, string $login): bool {
        $d = Dokumente::eins($id);
        return $d !== null && $d['vidiert_von'] === $login && (int)$d['vidiert_zeit'] >= time() - self::DOPPELT;
    }

    /** Nummer zu dem Klick davor; ist der noch nicht ganz fertig (Ablage in T2med), kurz warten. 0 = keine. */
    public static function ebenGesehen(int $id, string $login): int {
        for ($i = 0; $i < 10; $i++) {
            if (($nr = self::zuletztGesehen($id, $login)) > 0) return $nr;
            usleep(200000);
        }
        return 0;
    }

    private static function zuletztGesehen(int $id, string $login): int {
        $s = Speicher::pdo()->prepare("SELECT id FROM rueck WHERE wer = ? AND art = 'gesehen' AND zeit >= ? AND weg = 0 ORDER BY id DESC LIMIT 3");
        $s->execute([$login, time() - self::SATZ]);
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $nr) if (isset(self::eins((int)$nr, $login)['p']['dok'][$id])) return (int)$nr;
        return 0;
    }

    /** Satz und Knopf oben auf der nächsten Seite; '' = nichts (mehr) zu zeigen. */
    public static function leiste(\PraxisherzModul $k, int $id, string $login, string $csrf, string $zurueck): string {
        $r = $id > 0 ? self::eins($id, $login) : null;
        if (!$r || (int)$r['weg'] > 0) return '';
        $rest = method_exists($k, 'rueckRest') ? $k->rueckRest((int)$r['zeit']) : 0;       // ältere Basis: nur der Satz
        $text = $rest > 0 || (int)$r['zeit'] >= time() - self::SATZ ? self::satz($r) : '';
        if ($text === '') return '';
        if ($rest <= 0) return '<div class="notice" role="status">' . dk_h($text) . '</div>';
        // Läuft die Zeit ab, bleibt der Satz stehen (dokumente.js): Unter dem Finger soll nichts verrutschen
        return '<div class="dk-rueck" data-dk-rueck>' . $k->rueckLeiste($rest, Ansicht::u('/aktion'), ['csrf' => $csrf, 'aktion' => 'rueck', 'id' => $id, 'zurueck' => $zurueck], $text) . '</div>';
    }

    /** „Erledigt: Max Mustermann, Rezept. In der T2med-Akte bleibt es.“ */
    private static function satz(array $r): string {
        if ($r['art'] === 'patient') return (string)($r['p']['zusatz'] ?? '');
        $doks = array_filter(array_map(static fn(int|string $i): ?array => Dokumente::eins((int)$i), array_keys($r['p']['dok'])));
        if (!$doks) return '';
        $akte = $versand = false;
        foreach ($doks as $d) {
            $akte = $akte || (int)$d['abgelegt'] || (int)$d['dok_ok'] || (int)$d['eintrag_ok'];
            $versand = $versand || in_array((string)$d['fax_stand'], ['wartet', 'gesendet'], true) || ((int)$d['mail_ordner'] > 0 && Mailarchiv::mail($d)['verlauf']);
        }
        $anfang = self::ARTEN[$r['art']][0];
        $n = count($doks);
        $was = $n === 1 ? self::name(reset($doks)) : $n . ' Dokumente';
        $satz = $anfang . ': ' . $was . ((string)($r['p']['zusatz'] ?? '') !== '' ? ' – ' . $r['p']['zusatz'] : '') . '.';
        $bleibt = $n === 1 ? ($akte ? ' In der T2med-Akte bleibt es.' : '') . ($versand ? ' Was verschickt ist, bleibt verschickt.' : '')
            : ($akte || $versand ? ' Was in der T2med-Akte steht oder verschickt ist, bleibt.' : '');
        if ($r['art'] === 't2med') $bleibt = ' T2med holt die Nachricht beim nächsten Abruf.';
        return (string)preg_replace('/([.!?…])\.( |$)/u', '$1$2', $satz) . $bleibt;
    }

    /** „Max Mustermann, Facharztbrief Kardiologie“ */
    public static function name(array $d): string {
        return implode(', ', array_filter([trim($d['p_vorname'] . ' ' . $d['p_nachname']), mb_strimwidth(Dokumente::titel($d), 0, 50, '…')]));
    }

    /** Zurücknehmen: nur der eigene Klick und nur, was seitdem niemand geändert hat. @return array{ziel:string,n:int,rest:int} */
    public static function zurueck(int $id, array $wer): array {
        // „An T2med geben“: erst das KIM-Postfach belegen, dann die Datenbank (dieselbe Reihenfolge wie Abruf und KIM-Filter)
        $kim = self::eins($id, $wer['login'])['p']['kim'] ?? null;
        return $kim ? Post::unterSperre((string)$kim[0], static fn(): array => self::zuruecknehmen($id, $wer)) : self::zuruecknehmen($id, $wer);
    }

    private static function zuruecknehmen(int $id, array $wer): array {
        return self::gesperrt(static function (\PDO $pdo) use ($id, $wer): array {
            $r = self::eins($id, $wer['login']);
            if (!$r || (int)$r['zeit'] < time() - self::GILT) throw new \InvalidArgumentException('Das lässt sich nicht mehr rückgängig machen.');
            if ((int)$r['weg'] > 0) throw new \InvalidArgumentException('Das ist schon rückgängig gemacht.');
            $aufgaben = (array)($r['p']['aufgaben'] ?? []);
            foreach ($aufgaben as $a) {
                $s = $pdo->prepare('SELECT 1 FROM aufgaben WHERE id = ? AND erledigt = 0');
                $s->execute([(int)$a]);
                if (!$s->fetchColumn()) throw new \InvalidArgumentException('Die Aufgabe ist schon erledigt. Es bleibt, wie es ist.');
            }
            $jetzt = self::stand(array_map('intval', array_keys($r['p']['dok'])), $r['art']);
            $n = 0;
            foreach ($r['p']['dok'] as $dok => $w) {
                // Der Stand im Telefon ändert sich von selbst und hindert nicht
                if (!isset($jetzt[(int)$dok]) || ['telefon' => ''] + $jetzt[(int)$dok] != ['telefon' => ''] + $w['n']) continue;
                if ($r['art'] === 'patient' && !Geschwister::offen(Dokumente::eins((int)$dok) ?? ['status' => ''])) continue;       // in der Akte, unterwegs oder erledigt
                $v = array_intersect_key($w['v'], self::namen($r['art']));
                Dokumente::setzen((int)$dok, $r['art'] === 'patient' ? Geschwister::zurueckgenommen($v) : $v);
                if ($w['v']['telefon'] !== $w['n']['telefon']) Mailarchiv::telefonDoch((int)$dok);
                Dokumente::vermerken((int)$dok, (string)$wer['name'], self::ARTEN[$r['art']][1]);
                $n++;
            }
            if ($n === 0) throw new \InvalidArgumentException(count($r['p']['dok']) === 1 ? 'Das Dokument ist inzwischen weiter bearbeitet. Es bleibt, wie es ist.' : 'Die Dokumente sind inzwischen weiter bearbeitet. Es bleibt, wie es ist.');
            $mit = $fertig = 0;
            $anders = static fn(array $w): bool => array_filter(['p_nachname', 'p_vorname', 'p_geb', 'p_nummer', 'p_pid'], static fn(string $f): bool => $w['n'][$f] !== $w['v'][$f]) !== [];
            if ($r['art'] === 'patient') foreach ($r['p']['dok'] as $w) if ($w['n']['nachricht'] !== '' && $w['n']['p_nachname'] !== '' && $anders($w)) {
                [$mit, $fertig] = Geschwister::nachzuegler($w['n']['nachricht'], $w['n'], array_map('intval', array_keys($r['p']['dok'])));
                break;                                     // alle gemerkten gehören zu einer Nachricht
            }
            // Beim Vidieren ging eine Nachricht an den Patienten: erst sie zurückholen; ist sie schon unterwegs, bleibt alles, wie es ist
            if ((int)($r['p']['mitteilung'] ?? 0) > 0) Mitteilen::zurueckInSperre(dk_modul(), (int)$r['p']['mitteilung'], $wer);
            if ($r['art'] === 't2med') {
                [$fach, $kennung] = $r['p']['kim'];
                if (!KimFilter::haelt()) throw new \InvalidArgumentException('Der KIM-Filter hält nichts mehr zurück. Die Freigabe lässt sich nicht mehr zurücknehmen.');
                $stand = KimFilter::zurueckInSperre($pdo, (string)$fach, (string)$kennung);
                if ($stand !== 'zurueck') throw new \InvalidArgumentException($stand === 'abgeholt' ? KimFilter::GEHOLT : 'Die Nachricht liegt nicht mehr im KIM-Postfach, vermutlich hat T2med sie abgeholt. Es bleibt, wie es ist.');
                $pdo->prepare('UPDATE kim_dokumente SET gegeben = 0 WHERE postfach = ? AND kennung = ?')->execute([$fach, $kennung]);
            }
            foreach ($aufgaben as $a) $pdo->prepare('DELETE FROM aufgaben WHERE id = ?')->execute([(int)$a]);
            $pdo->prepare('UPDATE rueck SET weg = ? WHERE id = ?')->execute([time(), $id]);
            return ['ziel' => (string)$r['p']['ziel'], 'n' => $n + $mit, 'rest' => count($r['p']['dok']) - $n + $fertig];
        });
    }

    /** Schreibsperre von Anfang an: Zwei schnelle Klicks nehmen nur einmal zurück. */
    public static function gesperrt(callable $f): mixed {
        $pdo = Speicher::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $o = $f($pdo);
            $pdo->exec('COMMIT');
            return $o;
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }
}
