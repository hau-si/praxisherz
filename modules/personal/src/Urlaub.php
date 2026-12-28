<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Urlaub und Abwesenheiten: Antrag und Genehmigung, Urlaubskonto je Jahr (Anspruch aus dem Vertragsstand, Rest aus dem Vorjahr mit Verfall),
 * Feiertage und Schließtage aus Praxis → Öffnungszeiten der Basis (Verbindung „zeiten“, hier in „praxistage“ gemerkt, damit auch
 * vergangene Tage bekannt bleiben). Bei „krank“ wird nie ein Grund gespeichert.
 */
final class Urlaub {
    public const ARTEN = ['urlaub' => 'Urlaub', 'ausgleich' => 'Freizeitausgleich (FZA)', 'sonder' => 'Sonderurlaub', 'fortbildung' => 'Fortbildung', 'schule' => 'Berufsschule', 'krank' => 'Krank',
        'mutterschutz' => 'Mutterschutz / Beschäftigungsverbot', 'elternzeit' => 'Elternzeit'];
    /** Vermerk zur Arbeitsunfähigkeitsbescheinigung bei „krank“ (nie eine Diagnose). */
    public const AU = ['' => 'noch offen', 'eau' => 'elektronisch abgerufen (eAU)', 'papier' => 'liegt auf Papier vor', 'ohne' => 'nicht nötig'];
    /** Ab so vielen Kalendertagen Krankheit ohne Vermerk erinnert Praxisherz an die Bescheinigung (§ 5 EFZG: länger als drei Kalendertage). */
    public const AU_AB = 4;
    /** Entgeltfortzahlung im Krankheitsfall: sechs Wochen (§ 3 EFZG). */
    public const KRANK_LANG = 42;
    /** Arten, die Mitarbeiter selbst beantragen; alles andere trägt die Praxisleitung ein. */
    /** Über diesen Arten kann „krank“ liegen (der Eintrag darunter bleibt stehen). Urlaub kostet an diesen Tagen keine Tage; ein Freizeitausgleich bleibt verbraucht. */
    public const UNTER_KRANK = ['urlaub', 'ausgleich', 'sonder', 'fortbildung', 'schule'];
    public const SELBST = ['urlaub', 'ausgleich', 'sonder', 'fortbildung'];
    /** Arten, die Urlaubstage kosten bzw. nur an Arbeitstagen zählen. */
    public const STATUS = ['beantragt' => 'beantragt', 'genehmigt' => 'genehmigt', 'abgelehnt' => 'abgelehnt', 'zurueck' => 'zurückgezogen'];
    public const HALB = ['' => 'ganzer Tag', 'vm' => 'nur vormittags frei', 'nm' => 'nur nachmittags frei'];
    public const VORGABEN = ['urlaub_verfall' => '03-31', 'urlaub_verfall_hinweis' => '1', 'urlaub_mindest' => '0', 'urlaub_mindest_mfa' => '0', 'urlaub_mindest_azubi' => '0', 'urlaub_mindest_arzt' => '0', 'urlaub_mindest_sonst' => '0', 'urlaub_mail' => '1', 'urlaub_start' => '', 'urlaub_rundung' => 'auf', 'urlaub_alter' => '55', 'urlaub_alter_tage' => '2', 'urlaub_2412' => 'halb', 'urlaub_3112' => 'halb'];
    /** Heiligabend und Silvester: so viel Urlaub kostet der Tag (und so viel Soll hat er). Vorgabe „halb“: nach dem Manteltarifvertrag MFA sind beide Tage ab 12 Uhr frei. */
    public const HALBTAGE = ['ganz' => 'ganzer Urlaubstag (normaler Arbeitstag)', 'halb' => 'halber Urlaubstag (ab Mittag frei)', 'frei' => 'kein Urlaubstag (ganzer Tag frei)'];
    /** Auf so viele Arbeitstage je Woche beziehen sich die Urlaubstage eines Vertragsstands mit „umrechnen“. */
    public const VOLLWOCHE = 5;
    /** Umgang mit Bruchteilen von Urlaubstagen. „auf“ folgt § 5 Abs. 2 Bundesurlaubsgesetz: ab einem halben Tag ein ganzer, kleinere Bruchteile bleiben. */
    public const RUNDUNG = ['auf' => 'ab einem halben Tag aufrunden, kleinere Bruchteile bleiben', 'kauf' => 'ab einem halben Tag aufrunden, darunter abrunden', 'keine' => 'nicht runden'];
    public const WOCHENTAGE = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
    private const MAX_TAGE = 370;

    /** @var array<int,list<array>> Vertragsstände je Person, aufsteigend (nur für diesen Aufruf gemerkt) */
    private static array $staende = [];
    /** @var array<string,array<string,string>>|null Feiertage und Schließtage: art → Datum → Name */
    private static ?array $praxistage = null;

    private static function pdo(): \PDO { return Speicher::pdo(); }
    public static function heute(): string { return Zeiten::heute(); }
    public static function einstellung(string $name): string { return Speicher::einstellung($name, self::VORGABEN[$name]); }
    public static function vergessen(): void { self::$staende = []; self::$praxistage = null; }

    public static function tageText(float $t): string { return Personal::komma($t, 1) . ($t === 1.0 ? ' Tag' : ' Tage'); }

    /** „05.–16.07.2027“, „02.11.2027“, „27.12.2027–03.01.2028“ */
    public static function spanne(string $von, string $bis): string {
        if ($von === $bis) return Personal::d($von);
        if (substr($von, 0, 7) === substr($bis, 0, 7)) return substr($von, 8, 2) . '.–' . Personal::d($bis);
        if (substr($von, 0, 4) === substr($bis, 0, 4)) return substr($von, 8, 2) . '.' . substr($von, 5, 2) . '.–' . Personal::d($bis);
        return Personal::d($von) . '–' . Personal::d($bis);
    }

    // ---- Einstellungen ------------------------------------------------------------------------------------------------------

    /**
     * Erstes Jahr, das vollständig in Praxisherz geführt wird: erst aus diesem Jahr geht der Rest automatisch ins nächste.
     * Vorgabe: das laufende Jahr, wenn das Modul bis Ende März beginnt, sonst das nächste (das angebrochene Jahr ist unvollständig).
     */
    public static function startjahr(): int {
        $j = self::einstellung('urlaub_start');
        if ($j === '') { $j = (string)((int)substr(self::heute(), 0, 4) + ((int)substr(self::heute(), 5, 2) > 3 ? 1 : 0)); Speicher::einstellen('urlaub_start', $j); }
        return (int)$j;
    }

    public static function einstellungenSpeichern(array $d): void {
        $v = trim((string)($d['urlaub_verfall'] ?? ''));
        if ($v !== '') {
            if (!preg_match('/^([0-9]{1,2})\.\s?([0-9]{1,2})\.?$/D', $v, $m) || !checkdate((int)$m[2], (int)$m[1], 2027)) throw new InvalidArgumentException('Verfall des Resturlaubs bitte als Tag und Monat, zum Beispiel 31.03. (leer = verfällt nicht).');
            $v = sprintf('%02d-%02d', (int)$m[2], (int)$m[1]);
        }
        if (($d['urlaub_start'] ?? '') !== '') Speicher::einstellen('urlaub_start', (string)(int)Personal::zahl($d['urlaub_start'], 'Erstes vollständiges Jahr', 2000, 2100));
        Speicher::einstellen('urlaub_verfall', $v);
        Speicher::einstellen('urlaub_mail', ($d['urlaub_mail'] ?? '') === '1' ? '1' : '0');
        Speicher::einstellen('urlaub_verfall_hinweis', ($d['urlaub_verfall_hinweis'] ?? '') === '1' ? '1' : '0');
        if (isset($d['urlaub_rundung'])) {
            if (!is_string($d['urlaub_rundung']) || !isset(self::RUNDUNG[$d['urlaub_rundung']])) throw new InvalidArgumentException('Bitte wählen, wie Bruchteile von Urlaubstagen gerundet werden.');
            Speicher::einstellen('urlaub_rundung', $d['urlaub_rundung']);
        }
        foreach (['urlaub_2412' => 'Heiligabend', 'urlaub_3112' => 'Silvester'] as $n => $was) if (isset($d[$n])) {
            if (!is_string($d[$n]) || !isset(self::HALBTAGE[$d[$n]])) throw new InvalidArgumentException($was . ': bitte wählen, wie der Tag zählt.');
            Speicher::einstellen($n, $d[$n]);
        }
        if (isset($d['urlaub_alter'])) Speicher::einstellen('urlaub_alter', (string)(int)Personal::zahl($d['urlaub_alter'], 'Alter für den Zusatzurlaub', 18, 70));
        if (isset($d['urlaub_alter_tage'])) Speicher::einstellen('urlaub_alter_tage', (string)(int)Personal::zahl($d['urlaub_alter_tage'], 'Zusatztage ab diesem Alter', 0, 10));
        Besetzungsplan::melden();   // Heiligabend und Silvester: Arbeitstag oder frei
    }

    /** Mindestbesetzung insgesamt und je Berufsgruppe: eigenes Formular unter Einstellungen → Dienstplan; ändert nur mitgeschickte Zahlen. */
    public static function mindestSpeichern(array $d): void {
        $neu = [];
        foreach (['' => 'insgesamt'] + Personal::ARTEN as $art => $name) {
            $feld = 'urlaub_mindest' . ($art === '' ? '' : '_' . $art);
            if (isset($d[$feld])) $neu[$feld] = (int)Personal::zahl($d[$feld], 'Mindestbesetzung ' . $name, 0, 200);
        }
        foreach ($neu as $feld => $n) Speicher::einstellen($feld, (string)$n);
        Besetzungsplan::melden();
        Kalender::melden();   // „zu wenig Personal“ im Praxiskalender der Basis
    }

    // ---- Feiertage und Schließtage der Praxis ---------------------------------------------------------------------------------

    /**
     * Übernimmt Feiertage und ganztägige Schließungen aus dem Paket „zeiten“ der Basis, dazu für den Dienstplan Sonderöffnungen (Art `sonder`, Name = Uhrzeiten) und
     * stundenweise Schließungen (Art `teil`, Name = geschlossene Stunden); diese beiden zählen für Urlaub und Stundenkonto nicht. Vergangene Tage bleiben stehen,
     * heutige und künftige werden ersetzt. Schreibt nur, wenn sich das Paket oder der Tag geändert hat.
     */
    public static function abgleich(?array $paket): void {
        if (!$paket || ($paket['format'] ?? 0) !== 1 || !is_array($paket['ereignisse'] ?? null)) return;
        self::feiertageUebernehmen($paket['feiertage'] ?? null);
        self::praxisurlaub($paket['ereignisse']);
        $heute = self::heute();
        $ganz = Speicher::einstellung('feiertage_stand') !== '';   // die Basis liefert die vollständige Feiertagsliste: Feiertage dann nur von dort
        $neu = [];
        foreach ($paket['ereignisse'] as $e) {
            if (!is_array($e) || !is_string($e['von'] ?? null) || !is_string($e['bis'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['von']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['bis'])) continue;
            $art = ($e['art'] ?? '') === 'feiertag' ? 'feiertag' : (($e['art'] ?? '') === 'sonder' ? 'sonder' : (!empty($e['stunden']) ? 'teil' : 'zu'));
            if ($ganz && $art === 'feiertag') continue;
            $name = in_array($art, ['sonder', 'teil'], true) ? self::uhrzeiten($e[$art === 'sonder' ? 'zeiten' : 'stunden'] ?? null) : mb_substr(is_string($e['titel'] ?? null) ? $e['titel'] : '', 0, 80);
            if ($name === '' && $art === 'teil') continue;
            for ($d = max($e['von'], $heute), $n = 0; $d <= $e['bis'] && $n < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $n++) $neu[$art . '|' . $d] = [$d, $art, $name];
        }
        // Wir vertreten andere Praxen (Basis ab 0.22.0-beta.374): Tage mit den Namen der Praxen, im Urlaubs- und Dienstplan blau „V“.
        $vt = [];
        foreach (is_array($paket['vertreten'] ?? null) ? $paket['vertreten'] : [] as $v) {
            if (!is_array($v) || !is_string($v['von'] ?? null) || !is_string($v['bis'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v['von']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v['bis'])) continue;
            $name = mb_substr(is_string($v['praxis'] ?? null) ? $v['praxis'] : '', 0, 80);
            for ($d = max($v['von'], $heute), $n = 0; $d <= $v['bis'] && $n < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $n++) $vt[$d][] = $name;
        }
        foreach ($vt as $d => $namen) $neu['vertreten|' . $d] = [$d, 'vertreten', mb_substr(implode(', ', array_unique($namen)), 0, 200)];
        ksort($neu);
        $stand = $heute . ':' . sha1((string)json_encode(array_values($neu)));
        if ($stand === Speicher::einstellung('praxistage_stand')) return;
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('DELETE FROM praxistage WHERE datum >= ?' . ($ganz ? " AND art <> 'feiertag'" : ''))->execute([$heute]);
        $st = $p->prepare('INSERT OR REPLACE INTO praxistage (datum, art, name) VALUES (?, ?, ?)');
        foreach ($neu as $z) $st->execute($z);
        $p->commit();
        Speicher::einstellen('praxistage_stand', $stand);
        self::$praxistage = null;
        Besetzungsplan::melden();   // an Schließtagen ist niemand „unterbesetzt“
    }

    /** „9–12, 15–17:30“ aus der Liste der Basis ["09:00-12:00", "15:00-17:30"]; '' = nichts Lesbares. */
    private static function uhrzeiten(mixed $liste): string {
        $o = [];
        foreach (is_array($liste) ? $liste : [] as $f) if (is_string($f) && preg_match('/^([0-2]?\d):([0-5]\d)-([0-2]?\d):([0-5]\d)$/D', $f, $m)) $o[] = (int)$m[1] . ($m[2] === '00' ? '' : ':' . $m[2]) . '–' . (int)$m[3] . ($m[4] === '00' ? '' : ':' . $m[4]);
        return mb_substr(implode(', ', $o), 0, 80);
    }

    /**
     * Praxisurlaub: Schließungen der Art „Urlaub“ mit dem Haken „bei allen Mitarbeitern eintragen“ (Feld personal im Paket) stehen bei jeder
     * Person als genehmigter Urlaub (Spalte praxis = Kennung des Eintrags der Basis). Gezählt werden wie immer nur die Arbeitstage laut Vertrag.
     * Tage, an denen schon etwas anderes eingetragen ist, bleiben unberührt; was die Praxisleitung bei einer Person gestrichen hat
     * (Status „zurueck“), kommt nicht wieder. Fällt der Eintrag in der Basis weg, verschwinden heutige und künftige Tage, vergangene bleiben.
     * Rechnet nur neu, wenn sich Paket, Tag, Personen, Verträge oder Abwesenheiten geändert haben.
     */
    public static function praxisurlaub(array $ereignisse): void {
        $heute = self::heute();
        $dat = '/^\d{4}-\d{2}-\d{2}$/D';
        $ev = [];
        foreach ($ereignisse as $e) {
            if (!is_array($e) || ($e['personal'] ?? false) !== true || ($e['art'] ?? '') !== 'urlaub' || !empty($e['stunden'])) continue;
            if (!is_string($e['id'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $e['id']) || !is_string($e['von'] ?? null) || !is_string($e['bis'] ?? null)
                || !preg_match($dat, $e['von']) || !preg_match($dat, $e['bis']) || $e['bis'] < $e['von'] || $e['bis'] > Zeiten::plus($e['von'], self::MAX_TAGE)) continue;
            $titel = trim(mb_substr(is_string($e['titel'] ?? null) ? $e['titel'] : '', 0, 80));
            $ev[$e['id']] = ['von' => $e['von'], 'bis' => $e['bis'], 'notiz' => 'Praxisurlaub' . (in_array($titel, ['', 'Urlaub', 'Praxisurlaub'], true) ? '' : ': ' . $titel)];
        }
        uasort($ev, fn($a, $b) => [$a['von'], $a['bis']] <=> [$b['von'], $b['bis']]);
        $p = self::pdo();
        $st = $p->prepare('SELECT COUNT(*) FROM abwesenheiten WHERE praxis != \'\' AND bis >= ?');
        $st->execute([$heute]);
        if (!$ev && !(int)$st->fetchColumn()) return;
        $ab = $heute;
        foreach ($ev as $e) $ab = min($ab, $e['von']);
        $stand = static function () use ($p, $heute, $ev, $ab): string {
            $a = $p->prepare('SELECT id, mitarbeiter, status, von, bis, praxis FROM abwesenheiten WHERE bis >= ? ORDER BY id');
            $a->execute([$ab]);
            return $heute . ':' . sha1((string)json_encode([$ev, $p->query('SELECT id, eintritt, austritt FROM mitarbeiter ORDER BY id')->fetchAll(\PDO::FETCH_NUM),
                $p->query('SELECT * FROM vertraege ORDER BY id')->fetchAll(\PDO::FETCH_NUM), $a->fetchAll(\PDO::FETCH_NUM)]));
        };
        if ($stand() === Speicher::einstellung('praxisurlaub_stand')) return;
        $wer = ['login' => '', 'name' => 'Öffnungszeiten'];
        // Unter der Schreibsperre: Der Dienstplan geht erst nach dem Speichern an die anderen Module, ein Fehler nimmt alles zurück
        self::gesperrt(static function () use ($p, $heute, $ev, $ab, $wer): void {
            $dienste = 0; $erster = '9999-12-31';   // weggefallene minus zurückgeholte Dienste, erster betroffener Tag
            $holen = static function (int $id) use (&$dienste, &$erster): void {
                $erster = min($erster, (string)(Dienst::weggefallen($id)['dienste'][0]['datum'] ?? $erster));
                $dienste -= Dienst::zurueckholen($id);
            };
            // Einträge, deren Schließung es nicht mehr gibt (gelöscht oder Haken entfernt): Künftiges weg, Laufendes endet gestern.
            $st = $p->prepare('SELECT * FROM abwesenheiten WHERE praxis != \'\' AND bis >= ?');
            $st->execute([$heute]);
            foreach ($st->fetchAll() as $a) {
                if (isset($ev[$a['praxis']])) continue;
                if ($a['von'] >= $heute) $p->prepare('DELETE FROM abwesenheiten WHERE id = ?')->execute([(int)$a['id']]);
                elseif ($a['status'] === 'genehmigt') $p->prepare('UPDATE abwesenheiten SET bis = ? WHERE id = ?')->execute([Zeiten::plus($heute, -1), (int)$a['id']]);
                else continue;
                $holen((int)$a['id']);
                if ($a['status'] === 'genehmigt') Personal::merken((int)$a['mitarbeiter'], $wer, 'Praxisurlaub ' . self::spanne(max((string)$a['von'], $heute), (string)$a['bis']) . ' entfällt');
            }
            if ($ev) {
                $bis = max(array_column($ev, 'bis'));
                $ein = $p->prepare('INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, halb, status, notiz, login, name, zeit, e_login, e_name, e_zeit, gesehen, praxis) VALUES (?, \'urlaub\', ?, ?, \'\', \'genehmigt\', ?, \'\', ?, ?, \'\', \'Praxisurlaub\', ?, 0, ?)');
                foreach (Personal::liste(null, $heute) as $m) {
                    if ($m['austritt'] !== '' && $m['austritt'] < $heute) continue;
                    $belegt = []; $weg = []; $alt = [];
                    $st = $p->prepare('SELECT * FROM abwesenheiten WHERE mitarbeiter = ? AND ((von <= ? AND bis >= ?) OR praxis != \'\') AND status IN (\'beantragt\', \'genehmigt\', \'zurueck\')');
                    $st->execute([(int)$m['id'], $bis, $ab]);
                    foreach ($st->fetchAll() as $a) {
                        $eigen = isset($ev[$a['praxis']]);
                        if ($eigen && $a['status'] === 'genehmigt') { $alt[$a['praxis'] . '|' . $a['von'] . '|' . $a['bis']] = $a; continue; }
                        if ($a['status'] === 'zurueck' && !$eigen) continue;
                        if ($a['art'] === 'krank') continue;   // Krankheit liegt über dem Praxisurlaub und teilt ihn nicht (die Tage zählen dann nicht als Urlaub)
                        for ($d = max((string)$a['von'], $ab), $i = 0; $d <= min((string)$a['bis'], $bis) && $i < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) {
                            if ($a['status'] === 'zurueck') $weg[$a['praxis']][$d] = true; else $belegt[$d] = true;
                        }
                    }
                    $soll = [];
                    foreach ($ev as $id => $e) {
                        $von = $m['eintritt'] !== '' ? max($e['von'], (string)$m['eintritt']) : $e['von'];
                        $ende = $m['austritt'] !== '' ? min($e['bis'], (string)$m['austritt']) : $e['bis'];
                        $lauf = null;   // [erster, letzter Arbeitstag] des laufenden Abschnitts
                        for ($d = $von, $i = 0; $i <= self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) {
                            $frei = $d <= $ende && !isset($belegt[$d]) && !isset($weg[$id][$d]);
                            if ($frei && self::arbeitstag($m, $d)) { $lauf = [$lauf[0] ?? $d, $d]; $belegt[$d] = true; }
                            if (!$frei && $lauf) { $soll[$id . '|' . $lauf[0] . '|' . $lauf[1]] = [$id, $lauf[0], $lauf[1]]; $lauf = null; }
                            if ($d > $ende) break;
                        }
                    }
                    foreach (array_diff_key($alt, $soll) as $a) {
                        $p->prepare('DELETE FROM abwesenheiten WHERE id = ?')->execute([(int)$a['id']]);
                        $holen((int)$a['id']);   // bleibt ein Teil bestehen, nimmt ihn der neue Eintrag gleich wieder heraus und merkt ihn
                        if (!array_filter($soll, fn($s) => $s[0] === $a['praxis'])) Personal::merken((int)$m['id'], $wer, 'Praxisurlaub ' . self::spanne((string)$a['von'], (string)$a['bis']) . ' entfällt');
                    }
                    foreach (array_diff_key($soll, $alt) as [$id, $von, $ende]) {
                        $ein->execute([(int)$m['id'], $von, $ende, $ev[$id]['notiz'], $wer['name'], time(), time(), $id]);
                        // geplante Dienste dieser Tage fallen weg, wie bei jedem genehmigten Urlaub; gemerkt, falls die Schließung wieder entfällt
                        $eintrag = (int)$p->lastInsertId();
                        if (($n = Dienst::abwesenheit((int)$m['id'], $von, $ende, $eintrag)) > 0) {
                            $dienste += $n;
                            $erster = min($erster, (string)(Dienst::weggefallen($eintrag)['dienste'][0]['datum'] ?? $erster));
                        }
                        Personal::merken((int)$m['id'], $wer, 'Praxisurlaub ' . self::spanne($von, $ende) . ' eingetragen (' . self::tageText(self::tage($m, $von, $ende)) . ')');
                    }
                }
            }
            Dienst::praxisurlaubMerken($dienste, $erster);
        });
        Speicher::einstellen('praxisurlaub_stand', $stand());
        Besetzungsplan::melden();   // der Praxisurlaub fehlt im Standarddienstplan
    }

    /**
     * Vollständige Feiertagsliste der Basis (Feld „feiertage“ des Pakets: von, bis, tage): ersetzt im genannten Zeitraum alle Feiertage,
     * auch vergangene und solche, die in einem Praxisurlaub liegen. So zählt an keinem Feiertag aus Praxis → Öffnungszeiten ein Urlaubstag.
     * Ältere Basis ohne das Feld: nichts tun (Feiertage kommen dann wie bisher aus den Einträgen).
     */
    private static function feiertageUebernehmen(mixed $f): void {
        $datum = static fn(mixed $x): bool => is_string($x) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $x) === 1;
        if (!is_array($f) || !$datum($f['von'] ?? null) || !$datum($f['bis'] ?? null) || $f['von'] > $f['bis'] || !is_array($f['tage'] ?? null)) return;
        $neu = [];
        foreach (array_slice($f['tage'], 0, 400) as $t) {
            if (!is_array($t) || !$datum($t['datum'] ?? null) || $t['datum'] < $f['von'] || $t['datum'] > $f['bis']) continue;
            $neu[$t['datum']] = mb_substr(is_string($t['name'] ?? null) ? $t['name'] : '', 0, 80);
        }
        ksort($neu);
        $stand = sha1((string)json_encode([$f['von'], $f['bis'], $neu]));
        if ($stand === Speicher::einstellung('feiertage_stand')) return;
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare("DELETE FROM praxistage WHERE art = 'feiertag' AND datum >= ? AND datum <= ?")->execute([$f['von'], $f['bis']]);
        $st = $p->prepare("INSERT OR REPLACE INTO praxistage (datum, art, name) VALUES (?, 'feiertag', ?)");
        foreach ($neu as $d => $n) $st->execute([$d, $n]);
        $p->commit();
        Speicher::einstellen('feiertage_stand', $stand);
        Speicher::einstellen('feiertage_zeitraum', $f['von'] . '|' . $f['bis']);
        self::$praxistage = null;
        self::$staende = [];
        Besetzungsplan::melden();
    }

    /** @return array{feiertag:array<string,string>, zu:array<string,string>, vertreten:array<string,string>, sonder:array<string,string>, teil:array<string,string>} */
    public static function praxistage(): array {
        if (self::$praxistage === null) {
            self::$praxistage = ['feiertag' => [], 'zu' => [], 'vertreten' => [], 'sonder' => [], 'teil' => []];
            foreach (self::pdo()->query('SELECT datum, art, name FROM praxistage') as $z) self::$praxistage[$z['art']][$z['datum']] = (string)$z['name'];
        }
        return self::$praxistage;
    }

    public static function feiertag(string $tag): bool { return isset(self::praxistage()['feiertag'][$tag]); }

    /**
     * Feiertage eines Jahres aus Praxis → Öffnungszeiten (Datum => Name), oder null, wenn die Liste der Basis das Jahr nicht ganz abdeckt
     * (ältere Basis, noch kein Abgleich). Eine leere Liste heißt: bekannt, aber kein Feiertag gewählt.
     * @return array<string,string>|null
     */
    public static function feiertageImJahr(int $jahr): ?array {
        $z = explode('|', Speicher::einstellung('feiertage_zeitraum'));
        if (count($z) !== 2 || $z[0] > $jahr . '-01-01' || $z[1] < $jahr . '-12-31') return null;
        $out = array_filter(self::praxistage()['feiertag'], fn($d) => str_starts_with((string)$d, $jahr . '-'), ARRAY_FILTER_USE_KEY);
        ksort($out);
        return $out;
    }

    /** Feiertage des Jahres, die auf Montag bis Freitag fallen (für den Gehaltsrechner), oder null, wenn die Liste das Jahr nicht abdeckt. */
    public static function feiertageWerktags(int $jahr): ?int {
        $f = self::feiertageImJahr($jahr);
        return $f === null ? null : count(array_filter(array_keys($f), fn($d) => (int)date('N', strtotime($d . ' 12:00:00')) <= 5));
    }

    // ---- Arbeitstage und Soll -------------------------------------------------------------------------------------------------

    /** Feste Stunden je Wochentag eines Vertragsstands: Wochentag → Minuten; leer = gleichmäßig verteilt. Unlesbares gilt als leer. */
    public static function tagstunden(array $v): array {
        $out = [];
        foreach (explode(',', (string)($v['tagstunden'] ?? '')) as $teil) {
            if (!preg_match('/^([1-7]):([0-9]{1,3})$/D', $teil, $m) || (int)$m[2] < 1 || (int)$m[2] > 960) return [];
            $out[(int)$m[1]] = (int)$m[2];
        }
        ksort($out);
        return $out;
    }

    /** Wochentage (1 = Mo … 7 = So) eines Vertragsstands; ohne Auswahl die ersten „tage“ Tage ab Montag. */
    public static function wochentage(array $v): array {
        if ($ts = self::tagstunden($v)) return array_keys($ts);
        $w = array_values(array_filter(array_map('intval', explode(',', (string)($v['wochentage'] ?? ''))), fn($t) => $t >= 1 && $t <= 7));
        return $w ?: range(1, max(1, min(7, (int)$v['tage'])));
    }

    /** Vertragsstand, der an diesem Tag gilt (aus dem Zwischenspeicher dieses Aufrufs), dazu „woche“ = Soll-Minuten je Wochentag. */
    public static function stand(int $ma, string $tag): ?array {
        if (!isset(self::$staende[$ma])) {
            $l = Personal::vertraege($ma);
            usort($l, fn($a, $b) => strcmp((string)$a['ab'], (string)$b['ab']));
            self::$staende[$ma] = array_map(static fn(array $v): array => $v + ['woche' => self::wochensoll($v)], $l);
        }
        $treffer = null;
        foreach (self::$staende[$ma] as $v) if ($v['ab'] <= $tag) $treffer = $v;
        return $treffer;
    }

    /** Soll-Minuten eines Tages aus dem Vertrag (0 = kein Arbeitstag, außerhalb der Beschäftigung oder Feiertag). */
    public static function soll(array $m, string $tag): int {
        if (($m['eintritt'] !== '' && $tag < $m['eintritt']) || ($m['austritt'] !== '' && $tag > $m['austritt'])) return 0;
        return self::feiertag($tag) ? 0 : (int)round(self::tagSoll($m, $tag) * self::anteil($tag, $m));
    }

    /**
     * Anteil eines Tages als Arbeits- und Urlaubstag: 1, am 24.12. und 31.12. je nach Vertragsstand 1, 0,5 oder 0.
     * Ohne Person oder ohne Vertragsstand gilt die Einstellung der Praxis.
     */
    public static function anteil(string $tag, ?array $m = null): float {
        $n = ['12-24' => 'h2412', '12-31' => 'h3112'][substr($tag, 5)] ?? null;
        if ($n === null) return 1.0;
        return ['ganz' => 1.0, 'halb' => 0.5, 'frei' => 0.0][self::halbtag($m && isset($m['id']) ? self::stand((int)$m['id'], $tag) : null, $n)] ?? 1.0;
    }

    /** Wie Heiligabend ($n = h2412) bzw. Silvester (h3112) für einen Vertragsstand zählt: ganz | halb | frei – eigene Wahl des Stands, sonst die Vorgabe. */
    public static function halbtag(?array $v, string $n): string {
        $w = (string)($v[$n] ?? '');
        return isset(self::HALBTAGE[$w]) ? $w : self::halbtagVorgabe($v, $n);
    }

    /**
     * Vorgabe ohne eigene Wahl im Vertragsstand: nach TV-Ärzte/VKA (§ 7 Abs. 3: am 24. und 31. Dezember unter Fortzahlung des Entgelts freigestellt,
     * soweit der Betrieb es zulässt) der ganze Tag frei, sonst die Einstellung der Praxis (Vorgabe halb, nach dem Manteltarifvertrag MFA ab 12 Uhr frei).
     */
    public static function halbtagVorgabe(?array $v, string $n): string {
        if ($v && (string)($v['modus'] ?? '') === 'tarif' && (string)($v['tarif'] ?? '') === 'aerzte') return 'frei';
        $w = self::einstellung(['h2412' => 'urlaub_2412', 'h3112' => 'urlaub_3112'][$n] ?? 'urlaub_2412');
        return isset(self::HALBTAGE[$w]) ? $w : 'ganz';
    }

    /** Soll-Minuten, die der Wochentag laut Vertrag hat – auch wenn er auf einen Feiertag fällt (feste Stunden je Tag, sonst Wochenstunden geteilt durch die Arbeitstage). */
    public static function tagSoll(array $m, string $tag): int {
        if (($m['eintritt'] !== '' && $tag < $m['eintritt']) || ($m['austritt'] !== '' && $tag > $m['austritt'])) return 0;
        $v = self::stand((int)$m['id'], $tag);
        if (!$v) return 0;
        return $v['woche'][(int)date('N', strtotime($tag . ' 12:00:00'))] ?? 0;
    }

    /** Soll-Minuten je Wochentag eines Vertragsstands (Wochentag → Minuten). @return array<int,int> */
    private static function wochensoll(array $v): array {
        if ($ts = self::tagstunden($v)) return $ts;
        $w = self::wochentage($v);
        return array_fill_keys($w, (int)round((float)$v['stunden'] * 60 / count($w)));
    }

    /** Arbeitet die Person an diesem Tag? Ohne Vertragsstand gilt Montag bis Freitag (für Plan und Urlaubstage; ein Soll gibt es dann nicht). */
    public static function arbeitstag(array $m, string $tag): bool {
        if (self::stand((int)$m['id'], $tag)) return self::soll($m, $tag) > 0;
        if (($m['eintritt'] !== '' && $tag < $m['eintritt']) || ($m['austritt'] !== '' && $tag > $m['austritt']) || self::feiertag($tag)) return false;
        return (int)date('N', strtotime($tag . ' 12:00:00')) <= 5;
    }

    /** Arbeitstage einer Abwesenheit im Zeitraum (halber Tag = 0,5). */
    /** Eingetragene Krankheitstage (nur Arbeitstage) im Zeitraum – für den Rechner „mit Krankheitstagen“. */
    public static function krankTage(array $m, string $von, string $bis): float {
        $st = self::pdo()->prepare('SELECT von, bis, halb FROM abwesenheiten WHERE mitarbeiter = ? AND art = \'krank\' AND status = \'genehmigt\' AND von <= ? AND bis >= ?');
        $st->execute([(int)$m['id'], $bis, $von]);
        $n = 0.0;
        foreach ($st->fetchAll() as $a) $n += self::tage($m, (string)$a['von'], (string)$a['bis'], (string)$a['halb'], $von, $bis);
        return $n;
    }

    /** @param array<string,true> $ohne Tage, die nicht zählen (Krankheitstage im Urlaub, {@see krankSatz}) */
    public static function tage(array $m, string $von, string $bis, string $halb = '', ?string $ab = null, ?string $ende = null, array $ohne = []): float {
        $n = 0.0;
        $von = $ab !== null ? max($von, $ab) : $von;
        $bis = $ende !== null ? min($bis, $ende) : $bis;
        for ($d = $von, $i = 0; $d <= $bis && $i < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) if (!isset($ohne[$d]) && self::arbeitstag($m, $d)) $n += min($halb !== '' ? 0.5 : 1.0, self::anteil($d, $m));
        return $n;
    }

    /**
     * Tage im Zeitraum, an denen die Person krank eingetragen ist. Krankheit kann über genehmigtem oder beantragtem Urlaub liegen
     * ({@see beantragen}); diese Tage kosten dann keinen Urlaub (§ 9 Bundesurlaubsgesetz), der Urlaubseintrag selbst bleibt unverändert.
     * @return array<string,true>
     */
    public static function krankSatz(int $ma, string $von, string $bis): array {
        $st = self::pdo()->prepare('SELECT von, bis FROM abwesenheiten WHERE mitarbeiter = ? AND art = \'krank\' AND status = \'genehmigt\' AND von <= ? AND bis >= ?');
        $st->execute([$ma, $bis, $von]);
        $out = [];
        foreach ($st->fetchAll() as $a) for ($d = max((string)$a['von'], $von), $i = 0; $d <= min((string)$a['bis'], $bis) && $i < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) $out[$d] = true;
        return $out;
    }

    /** Arbeitstage eines Eintrags, wie sie zählen: bei Urlaub ohne die Tage, an denen die Person krank eingetragen ist. */
    public static function tageVon(array $m, array $a): float {
        $ohne = $a['art'] === 'urlaub' ? self::krankSatz((int)$m['id'], (string)$a['von'], (string)$a['bis']) : [];
        return self::tage($m, (string)$a['von'], (string)$a['bis'], (string)$a['halb'], null, null, $ohne);
    }

    /**
     * Prüfen und Eintragen als ein Schritt: Die Datenbank ist für andere Schreibende gesperrt, bis $f fertig ist. So legt ein Doppelklick
     * (zwei gleichzeitige Anfragen) nicht zwei gleiche Anträge an – die zweite Anfrage sieht den ersten Eintrag und wird abgelehnt.
     */
    private static function gesperrt(callable $f): mixed { return Speicher::gesperrt($f); }

    // ---- Abwesenheiten --------------------------------------------------------------------------------------------------------

    /**
     * @param list<string> $status
     * @return list<array> Abwesenheiten, die den Zeitraum berühren, nach Beginn
     */
    public static function liste(?int $ma, string $von, string $bis, array $status = ['beantragt', 'genehmigt']): array {
        $status = array_values(array_intersect(array_keys(self::STATUS), $status));
        if (!$status) return [];
        $sql = 'SELECT * FROM abwesenheiten WHERE von <= ? AND bis >= ? AND status IN (' . implode(',', array_fill(0, count($status), '?')) . ')' . ($ma !== null ? ' AND mitarbeiter = ?' : '') . ' ORDER BY von, id';
        $st = self::pdo()->prepare($sql);
        $st->execute(array_merge([$bis, $von], $status, $ma !== null ? [$ma] : []));
        return $st->fetchAll();
    }

    public static function eintrag(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM abwesenheiten WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @param list<string> $status @return array<int,array<string,array>> Person → Tag → Abwesenheit (beantragt oder genehmigt) */
    public static function belegung(string $von, string $bis, array $status = ['beantragt', 'genehmigt']): array {
        $out = [];
        foreach (self::liste(null, $von, $bis, $status) as $a) {
            for ($d = max($a['von'], $von), $i = 0; $d <= min($a['bis'], $bis) && $i < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) {
                // Krank im Urlaub: An dem Tag gilt „krank“; der Urlaub darunter steht in „unter“ (wer „krank“ nicht sehen darf, sieht weiter den Urlaub).
                $da = $out[(int)$a['mitarbeiter']][$d] ?? null;
                if ($da && $da['art'] === 'krank' && $a['art'] !== 'krank') { $out[(int)$a['mitarbeiter']][$d]['unter'] ??= $a; continue; }
                $out[(int)$a['mitarbeiter']][$d] = $da && $a['art'] === 'krank' ? $a + ['unter' => $da] : $a;
            }
        }
        return $out;
    }

    /** Austauschordner mit dem Modul Dokumente (Tests und Vorschau setzen einen eigenen). */
    public static string $austauschDokumente = '/var/spool/praxisherz/austausch/dokumente_personal';
    /** Austauschordner mit dem Modul Telefon: dieselbe Datei für Rückfragen an Ärzte und Anliegen fehlender Personen. */
    public static string $austauschTelefon = '/var/spool/praxisherz/austausch/personal_telefon';
    /** Austauschordner mit dem Modul QM: für die Teambesprechung zusätzlich die letzten Tage, weil ein Protokoll oft erst später fertig wird. */
    public static string $austauschQm = '/var/spool/praxisherz/austausch/personal_qm';
    public const ABWESEND_TAGE = 21;
    public const ABWESEND_ZURUECK = 14;

    /**
     * Für die Vertretung beim Vidieren im Modul Dokumente, bei Rückfragen im Modul Telefon und für die Teambesprechung im QM: wer an welchem Tag ganztägig genehmigt abwesend ist
     * (heute bis in drei Wochen; im QM auch die zwei Wochen davor).
     * In die Datei kommen nur Anmeldenamen je Tag – nie die Art der Abwesenheit (Urlaub, krank …) und nie ein Grund. Wirft nie.
     */
    public static function abwesendMelden(): void {
        Kalender::melden();   // Ebene „Team“ im Praxiskalender der Basis
        Besetzungsplan::melden();   // Modul Kalender: unterbesetzte Tage und wer fehlt
        try {
            $ziele = array_filter([self::$austauschDokumente, self::$austauschTelefon, self::$austauschQm], static fn(string $o): bool => @is_dir($o));
            if (!$ziele) return;
            $heute = self::heute();
            $ab = in_array(self::$austauschQm, $ziele, true) ? Zeiten::plus($heute, -self::ABWESEND_ZURUECK) : $heute;
            $bis = Zeiten::plus($heute, self::ABWESEND_TAGE);
            $st = self::pdo()->prepare('SELECT a.von, a.bis, m.login FROM abwesenheiten a JOIN mitarbeiter m ON m.id = a.mitarbeiter
                WHERE a.status = \'genehmigt\' AND a.halb = \'\' AND a.von <= ? AND a.bis >= ? AND m.login <> \'\' ORDER BY m.login');
            $st->execute([$bis, $ab]);
            $tage = [];
            foreach ($st->fetchAll() as $a) {
                for ($d = max((string)$a['von'], $ab), $i = 0; $d <= min((string)$a['bis'], $bis) && $i <= self::ABWESEND_TAGE + self::ABWESEND_ZURUECK; $d = Zeiten::plus($d, 1), $i++) {
                    if (!in_array($a['login'], $tage[$d] ?? [], true)) $tage[$d][] = (string)$a['login'];
                }
            }
            ksort($tage);
            foreach ($ziele as $ordner) {
                $von = $ordner === self::$austauschQm ? $ab : $heute;
                $je = array_filter($tage, static fn(string $d): bool => $d >= $von, ARRAY_FILTER_USE_KEY);
                $neu = json_encode(['format' => 1, 'von' => $von, 'bis' => $bis, 'tage' => $je ?: new \stdClass()], JSON_UNESCAPED_UNICODE);
                $datei = $ordner . '/abwesend.json';
                if ((string)@file_get_contents($datei) === $neu) continue;
                $tmp = $datei . '.neu';
                if (@file_put_contents($tmp, $neu) === false) continue;
                @chmod($tmp, 0660);
                @rename($tmp, $datei);
            }
        } catch (\Throwable) { /* Dokumente, Telefon und QM rechnen dann mit dem letzten Stand */ }
    }

    /**
     * Antrag stellen (Mitarbeiter: Status „beantragt“) oder eintragen (Praxisleitung: sofort „genehmigt“).
     * @param array{login:string,name:string} $wer
     */
    public static function beantragen(array $m, array $d, array $wer, bool $leitung): int {
        $art = (string)($d['art'] ?? '');
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte die Art wählen.');
        if (!$leitung && !in_array($art, self::SELBST, true)) throw new InvalidArgumentException('Das trägt die Praxisleitung ein.');
        if (!$m['aktiv'] && !$leitung) throw new InvalidArgumentException('Diese Akte ist nicht mehr aktiv.');
        $von = Personal::datum($d['von'] ?? '', 'Erster Tag', false);
        $bis = Personal::datum(($d['bis'] ?? '') !== '' ? $d['bis'] : $von, 'Letzter Tag', false);
        if ($bis < $von) throw new InvalidArgumentException('Der letzte Tag liegt vor dem ersten.');
        if ((strtotime($bis . ' 12:00:00') - strtotime($von . ' 12:00:00')) / 86400 > 365) throw new InvalidArgumentException('Höchstens ein Jahr am Stück.');
        if (!$leitung && $von < self::heute()) throw new InvalidArgumentException('Vergangene Tage trägt die Praxisleitung ein.');
        $halb = (string)($d['halb'] ?? '');
        if (!isset(self::HALB[$halb])) $halb = '';
        if ($halb !== '' && ($von !== $bis || !in_array($art, ['urlaub', 'ausgleich'], true))) throw new InvalidArgumentException('Ein halber Tag geht nur für einen einzelnen Urlaubs- oder Ausgleichstag.');
        $notiz = in_array($art, ['krank', 'mutterschutz'], true) ? '' : Personal::zeile($d['notiz'] ?? '', 'Notiz', 200, true);   // bei „krank“ und Mutterschutz nie ein Grund
        $au = $art === 'krank' && is_string($d['au'] ?? null) && isset(self::AU[$d['au']]) ? $d['au'] : '';
        $tage = self::tage($m, $von, $bis, $halb);
        if (in_array($art, ['urlaub', 'ausgleich'], true) && $tage <= 0) throw new InvalidArgumentException('In diesem Zeitraum liegt kein Arbeitstag. Bitte den Vertragsstand (Arbeitstage) und die Daten prüfen.');
        if (!$leitung && in_array($art, ['urlaub', 'ausgleich'], true) && ($s = self::sperreFuer($m, $von, $bis))) {
            throw new InvalidArgumentException('Vom ' . self::spanne((string)$s['von'], (string)$s['bis']) . ' gilt eine Urlaubssperre' . ($s['grund'] !== '' ? ' (' . $s['grund'] . ')' : '') . '. Bitte wenden Sie sich an die Praxisleitung.');
        }
        // Prüfungen und Eintragen zusammen (siehe gesperrt): zwei gleichzeitige Anfragen ergeben nie zwei Einträge für dieselben Tage.
        $id = self::gesperrt(function () use ($m, $art, $von, $bis, $halb, $notiz, $wer, $leitung, $au): int {
            foreach (self::liste((int)$m['id'], $von, $bis) as $a) {
                // Krank über Urlaub, Freizeitausgleich, Sonderurlaub, Fortbildung oder Berufsschule: Die Krankheit wird darübergelegt, der Eintrag darunter bleibt.
                // Urlaubstage dieser Tage sind dann nicht verbraucht; ein Freizeitausgleich bleibt verbraucht (siehe Konto::monat).
                if ($art === 'krank' && in_array($a['art'], self::UNTER_KRANK, true)) continue;
                throw new InvalidArgumentException('In diesem Zeitraum ist schon etwas eingetragen: ' . self::ARTEN[$a['art']] . ' ' . self::spanne((string)$a['von'], (string)$a['bis']) . '.');
            }
            if ($art === 'urlaub' && !$leitung) {
                for ($j = (int)substr($von, 0, 4); $j <= (int)substr($bis, 0, 4); $j++) {
                    $braucht = self::tage($m, $von, $bis, $halb, "$j-01-01", "$j-12-31");
                    $k = self::konto($m, $j);
                    $frei = $k['frei'];
                    if ($braucht > $frei + 0.001) throw new InvalidArgumentException('Dafür reichen Ihre Urlaubstage ' . $j . ' nicht: ' . self::tageText($braucht) . ' gebraucht, ' . self::tageText(max(0.0, $frei)) . ' frei.');
                    // Rest aus dem Vorjahr, der am Verfallstag wegfällt, zählt nur für Tage bis dahin. Für Tage danach bleibt, was nach dem Verfall noch frei ist.
                    if ($k['verfaellt'] > 0) {
                        $vor = self::tage($m, $von, $bis, $halb, "$j-01-01", $k['verfall']);
                        $nach = $braucht - $vor;
                        $danach = $frei - $vor - max(0.0, $k['verfaellt'] - $vor);
                        if ($nach > $danach + 0.001) {
                            throw new InvalidArgumentException('Dafür reichen Ihre Urlaubstage ' . $j . ' nicht: Für Tage nach dem ' . Personal::d($k['verfall']) . ' werden ' . self::tageText($nach) . ' gebraucht, frei sind dann '
                                . self::tageText(max(0.0, $danach)) . '. Resturlaub aus ' . ($j - 1) . ' (' . self::tageText($k['verfaellt']) . ') verfällt am ' . Personal::d($k['verfall']) . ' und lässt sich nur bis dahin nehmen.');
                        }
                    }
                }
            }
            self::pdo()->prepare('INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, halb, status, notiz, login, name, zeit, e_login, e_name, e_zeit, au) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([(int)$m['id'], $art, $von, $bis, $halb, $leitung ? 'genehmigt' : 'beantragt', $notiz, (string)$wer['login'], (string)$wer['name'], time(),
                    $leitung ? (string)$wer['login'] : '', $leitung ? (string)$wer['name'] : '', $leitung ? time() : 0, $au]);
            return (int)self::pdo()->lastInsertId();
        });
        if (!in_array($art, ['krank', 'mutterschutz'], true)) Personal::merken((int)$m['id'], $wer, self::ARTEN[$art] . ' ' . self::spanne($von, $bis) . ($leitung ? ' eingetragen' : ' beantragt'));
        if ($leitung) self::abwesendMelden();
        else Kalender::melden();   // offener Antrag: nur im Praxiskalender der Basis („beantragt“)
        return $id;
    }

    // ---- Urlaubssperren ------------------------------------------------------------------------------------------------------------

    public const SPERREN_MAX = 60;

    /** Urlaubssperren, die heute oder später enden (mit $alle auch vergangene), nach Beginn sortiert. @return list<array{id:int,von:string,bis:string,grund:string,fuer:string,name:string}> */
    public static function sperren(bool $alle = false): array {
        $st = self::pdo()->prepare('SELECT id, von, bis, grund, fuer, name FROM urlaubssperren WHERE bis >= ? ORDER BY von, id');
        $st->execute([$alle ? '' : self::heute()]);
        return array_map(static fn(array $x): array => ['id' => (int)$x['id']] + array_map('strval', $x), $st->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** Urlaubssperre anlegen. In ihr beantragt niemand Urlaub oder Freizeitausgleich; die Praxisleitung trägt weiter ein. Genehmigtes bleibt. */
    public static function sperreSpeichern(array $d, array $wer): int {
        $von = Personal::datum($d['von'] ?? '', 'Erster Tag', false);
        $bis = Personal::datum(($d['bis'] ?? '') !== '' ? $d['bis'] : $von, 'Letzter Tag', false);
        if ($bis < $von) throw new InvalidArgumentException('Der letzte Tag liegt vor dem ersten.');
        if ($bis < self::heute()) throw new InvalidArgumentException('Die Urlaubssperre liegt in der Vergangenheit.');
        if ((strtotime($bis . ' 12:00:00') - strtotime($von . ' 12:00:00')) / 86400 > 365) throw new InvalidArgumentException('Höchstens ein Jahr am Stück.');
        $grund = Personal::zeile($d['grund'] ?? '', 'Grund', 80, true);
        $fuer = is_string($d['fuer'] ?? null) && isset(Personal::ARTEN[$d['fuer']]) ? $d['fuer'] : '';
        if (count(self::sperren()) >= self::SPERREN_MAX) throw new InvalidArgumentException('Höchstens ' . self::SPERREN_MAX . ' Urlaubssperren. Bitte alte löschen.');
        self::pdo()->prepare('INSERT INTO urlaubssperren (von, bis, grund, fuer, zeit, name) VALUES (?, ?, ?, ?, ?, ?)')->execute([$von, $bis, $grund, $fuer, time(), (string)$wer['name']]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function sperreLoeschen(int $id): void {
        self::pdo()->prepare('DELETE FROM urlaubssperren WHERE id = ?')->execute([$id]);
    }

    /** Gilt die Sperre für diese Person (alle oder ihre Art)? */
    private static function sperreGilt(array $s, array $m): bool { return $s['fuer'] === '' || $s['fuer'] === (string)($m['art'] ?? ''); }

    /** Die erste Urlaubssperre, in die ein Arbeitstag der Person im Zeitraum fällt; sonst null. */
    public static function sperreFuer(array $m, string $von, string $bis): ?array {
        foreach (self::sperren(true) as $s) {
            if ($s['bis'] < $von || $s['von'] > $bis || !self::sperreGilt($s, $m)) continue;
            for ($d = max($s['von'], $von), $i = 0; $d <= min($s['bis'], $bis) && $i < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) if (self::arbeitstag($m, $d)) return $s;
        }
        return null;
    }

    /** Gesperrte Kalendertage der Person im Zeitraum: Tag => Grund (für die Kalender). @return array<string,string> */
    public static function sperrtage(array $m, string $von, string $bis): array {
        $out = [];
        foreach (self::sperren(true) as $s) {
            if ($s['bis'] < $von || $s['von'] > $bis || !self::sperreGilt($s, $m)) continue;
            for ($d = max($s['von'], $von), $i = 0; $d <= min($s['bis'], $bis) && $i < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) $out[$d] ??= $s['grund'];
        }
        return $out;
    }

    /**
     * Mindestbesetzung (Einstellung urlaub_mindest): Arbeitstage der Person im Zeitraum, an denen ohne sie weniger Personen anwesend wären als verlangt.
     * Offene Anträge anderer zählen schon als abwesend. Geprüft werden die Zahl für alle und die der eigenen Berufsgruppe. Ohne Einstellung leer. @return list<array{tag:string,da:int,knapp:list<array{art:string,da:int,mind:int}>}>
     */
    public static function unterbesetzt(array $m, string $von, string $bis, ?array $team = null): array {
        $mind = self::mindest();
        if (!$mind) return [];
        $team ??= Personal::liste(true, self::heute());
        $bel = self::belegung($von, $bis);
        $pt = self::praxistage();
        $out = [];
        for ($d = $von, $i = 0; $d <= $bis && $i < self::MAX_TAGE; $d = Zeiten::plus($d, 1), $i++) {
            if (!self::arbeitstag($m, $d) || isset($pt['feiertag'][$d]) || isset($pt['zu'][$d])) continue;
            $b = self::besetzung($team, $d, $bel);
            $k = self::knapp($b, $mind, $m);
            if ($k) $out[] = ['tag' => $d, 'da' => $k[0]['da'], 'knapp' => $k];
        }
        return $out;
    }

    /** „03.08., 04.08. und 3 weitere“ */
    public static function tageKurz(array $tage, int $max = 4): string {
        $t = array_map(static fn(string $d): string => substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.', array_slice($tage, 0, $max));
        return implode(', ', $t) . (count($tage) > $max ? ' und ' . (count($tage) - $max) . ' weitere' : '');
    }

    /** Vermerk zur Bescheinigung an einem Krankheitseintrag setzen (nur Praxisleitung). */
    public static function auSetzen(int $id, mixed $au): void {
        $a = self::eintrag($id);
        if (!$a || $a['art'] !== 'krank') throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if (!is_string($au) || !isset(self::AU[$au])) throw new InvalidArgumentException('Bitte den Vermerk wählen.');
        self::pdo()->prepare('UPDATE abwesenheiten SET au = ? WHERE id = ?')->execute([$au, $id]);
    }

    /**
     * Krankheit, die jemand ansehen sollte: Bescheinigung fehlt (ab dem vierten Kalendertag ohne Vermerk) und Krankheit von mehr als sechs Wochen
     * am Stück (aufeinanderfolgende Einträge, höchstens drei Kalendertage Abstand, zählen zusammen). Ob es dieselbe Krankheit ist, weiß Praxisherz nicht.
     * @return list<array{m:array,art:string,von:string,bis:string,tage:int,id:int}>
     */
    public static function krankHinweise(array $team, ?string $heute = null): array {
        $heute ??= self::heute();
        $ab = Zeiten::plus($heute, -200);
        $out = [];
        foreach ($team as $m) {
            $l = array_values(array_filter(self::liste((int)$m['id'], $ab, $heute, ['genehmigt']), fn($a) => $a['art'] === 'krank'));
            $kette = null;
            foreach ($l as $a) {
                $dauer = (int)round((strtotime(min((string)$a['bis'], $heute) . ' 12:00:00') - strtotime((string)$a['von'] . ' 12:00:00')) / 86400) + 1;
                if ((string)$a['au'] === '' && $dauer >= self::AU_AB && $a['von'] >= Zeiten::plus($heute, -60)) $out[] = ['m' => $m, 'art' => 'au', 'von' => (string)$a['von'], 'bis' => (string)$a['bis'], 'tage' => $dauer, 'id' => (int)$a['id']];
                if ($kette && $a['von'] <= Zeiten::plus($kette['bis'], 4)) $kette['bis'] = max($kette['bis'], (string)$a['bis']);
                else $kette = ['von' => (string)$a['von'], 'bis' => (string)$a['bis'], 'id' => (int)$a['id']];
            }
            if ($kette && $kette['bis'] >= Zeiten::plus($heute, -14)) {
                $tage = (int)round((strtotime(min($kette['bis'], $heute) . ' 12:00:00') - strtotime($kette['von'] . ' 12:00:00')) / 86400) + 1;
                if ($tage > self::KRANK_LANG) $out[] = ['m' => $m, 'art' => 'lang', 'von' => $kette['von'], 'bis' => $kette['bis'], 'tage' => $tage, 'id' => $kette['id']];
            }
        }
        return $out;
    }

    /** Genehmigen oder ablehnen (nur offene Anträge). Die Person sieht das Ergebnis als Hinweis, bis sie die Urlaubsseite öffnet. */
    public static function entscheiden(int $id, bool $ja, mixed $antwort, array $wer): array {
        $a = self::eintrag($id);
        if (!$a || $a['status'] !== 'beantragt') throw new InvalidArgumentException('Diesen Antrag gibt es nicht mehr, oder er ist schon entschieden.');
        $antwort = Personal::zeile($antwort, 'Antwort', 200, true);
        $st = self::pdo()->prepare('UPDATE abwesenheiten SET status = ?, antwort = ?, e_login = ?, e_name = ?, e_zeit = ?, gesehen = ? WHERE id = ? AND status = \'beantragt\'');
        $st->execute([$ja ? 'genehmigt' : 'abgelehnt', $antwort, (string)$wer['login'], (string)$wer['name'], time(), $a['login'] === $wer['login'] ? 1 : 0, $id]);
        // Zwei Entscheidungen im selben Augenblick: nur die erste gilt (und steht im Verlauf).
        if ($st->rowCount() !== 1) throw new InvalidArgumentException('Diesen Antrag gibt es nicht mehr, oder er ist schon entschieden.');
        $fehlt = $ja && ($m = Personal::mitarbeiter((int)$a['mitarbeiter'])) ? self::fehlt($m, $a) : 0.0;
        Personal::merken((int)$a['mitarbeiter'], $wer, self::ARTEN[$a['art']] . ' ' . self::spanne((string)$a['von'], (string)$a['bis']) . ($ja ? ' genehmigt' : ' abgelehnt')
            . ($fehlt > 0 ? ' (Urlaubskonto damit um ' . self::tageText($fehlt) . ' überzogen)' : ''));
        self::abwesendMelden();
        return $a;
    }

    /**
     * Reichen die Urlaubstage für diesen Urlaub (beantragt oder genehmigt, er ist im Konto schon abgezogen)? Liefert, wie viele Tage fehlen
     * – das Jahr mit dem größten Fehlbetrag –, sonst 0. Seit dem Antrag kann sich das Konto geändert haben (anderer Urlaub, Vertragsstand, Korrektur).
     */
    public static function fehlt(array $m, array $a): float {
        if ($a['art'] !== 'urlaub') return 0.0;
        $f = 0.0;
        for ($j = (int)substr((string)$a['von'], 0, 4); $j <= (int)substr((string)$a['bis'], 0, 4) && $j < (int)substr((string)$a['von'], 0, 4) + 3; $j++) $f = max($f, -self::konto($m, $j)['frei']);
        return $f > 0.001 ? $f : 0.0;
    }

    /** Genehmigung bzw. Eintrag gleich wieder zurücknehmen: ein Antrag ist danach wieder offen, ein direkt eingetragener Eintrag gestrichen; seine Dienste kommen zurück. */
    public static function zuruecknehmen(int $id, array $wer): int {
        $a = self::eintrag($id);
        $weg = Dienst::weggefallen($id);
        if (!$a || $a['status'] !== 'genehmigt' || !$weg) throw new InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        if ($weg['antrag'] ?? false) {
            self::pdo()->prepare('UPDATE abwesenheiten SET status = \'beantragt\', antwort = \'\', e_login = \'\', e_name = \'\', e_zeit = 0, gesehen = 0 WHERE id = ? AND status = \'genehmigt\'')->execute([$id]);
            Personal::merken((int)$a['mitarbeiter'], $wer, self::ARTEN[$a['art']] . ' ' . self::spanne((string)$a['von'], (string)$a['bis']) . ': Genehmigung zurückgenommen');
            self::abwesendMelden();
        } else self::loeschen($id, $wer);
        return Dienst::zurueckholen($id);
    }

    /** Eigenen Antrag zurückziehen, solange er nicht entschieden ist. */
    public static function zurueckziehen(int $id, int $eigene, array $wer): void {
        $a = self::eintrag($id);
        if (!$a || (int)$a['mitarbeiter'] !== $eigene || $a['status'] !== 'beantragt') throw new InvalidArgumentException('Zurückziehen geht nur bei eigenen, noch offenen Anträgen. Genehmigtes streicht die Praxisleitung.');
        self::pdo()->prepare('UPDATE abwesenheiten SET status = \'zurueck\', e_zeit = ? WHERE id = ?')->execute([time(), $id]);
        Personal::merken($eigene, $wer, self::ARTEN[$a['art']] . ' ' . self::spanne((string)$a['von'], (string)$a['bis']) . ' zurückgezogen');
        Kalender::melden();
    }

    /** Streichen durch die Praxisleitung (auch Genehmigtes). */
    public static function loeschen(int $id, array $wer): array {
        $a = self::eintrag($id);
        if (!$a) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        // Praxisurlaub bleibt als „zurueck“ gemerkt, sonst trüge ihn der nächste Abgleich mit den Öffnungszeiten wieder ein.
        if ((string)($a['praxis'] ?? '') !== '' && $a['status'] === 'genehmigt') self::pdo()->prepare('UPDATE abwesenheiten SET status = \'zurueck\', e_login = ?, e_name = ?, e_zeit = ?, gesehen = 1 WHERE id = ?')->execute([(string)$wer['login'], (string)$wer['name'], time(), $id]);
        else self::pdo()->prepare('DELETE FROM abwesenheiten WHERE id = ?')->execute([$id]);
        if (!in_array($a['art'], ['krank', 'mutterschutz'], true)) Personal::merken((int)$a['mitarbeiter'], $wer, self::ARTEN[$a['art']] . ' ' . self::spanne((string)$a['von'], (string)$a['bis']) . ' gestrichen');
        self::abwesendMelden();
        return $a;
    }

    /** Entscheidungen, die die Person noch nicht gesehen hat; $merken = true hakt sie ab. */
    public static function ungesehen(int $ma, bool $merken = false): array {
        $st = self::pdo()->prepare('SELECT * FROM abwesenheiten WHERE mitarbeiter = ? AND gesehen = 0 AND status IN (\'genehmigt\', \'abgelehnt\') ORDER BY e_zeit DESC');
        $st->execute([$ma]);
        $l = $st->fetchAll();
        if ($merken && $l) self::pdo()->prepare('UPDATE abwesenheiten SET gesehen = 1 WHERE mitarbeiter = ?')->execute([$ma]);
        return $l;
    }

    /** @return list<array> offene Anträge aller, ältester zuerst */
    public static function offene(): array {
        return self::pdo()->query('SELECT * FROM abwesenheiten WHERE status = \'beantragt\' ORDER BY zeit, id')->fetchAll();
    }

    // ---- Urlaubskonto ---------------------------------------------------------------------------------------------------------

    /** Jahresurlaub eines Vertragsstands im laufenden Jahr als Text („17,4“). */
    public static function jahrText(array $m, array $v): string { return Personal::komma(self::jahresurlaub($m, $v, (int)substr(self::heute(), 0, 4))['tage'], 2); }

    /** Bruchteile von Urlaubstagen nach der Einstellung „urlaub_rundung“ runden. */
    public static function runden(float $tage): float {
        $tage = round($tage, 4);
        $art = self::einstellung('urlaub_rundung');
        $ganz = floor($tage);
        if ($art === 'keine' || $tage - $ganz < 0.0001) return round($tage, 2);
        if ($tage - $ganz >= 0.5) return $ganz + 1;
        return $art === 'kauf' ? $ganz : round($tage, 2);
    }

    /**
     * Gesetzlicher Mindesturlaub in Werktagen (Montag bis Samstag): 24 nach § 3 Bundesurlaubsgesetz; für Jugendliche nach § 19 Jugendarbeitsschutzgesetz
     * 30, 27 oder 25 – je nachdem, ob sie zu Beginn des Kalenderjahrs noch nicht 16, 17 oder 18 Jahre alt sind. Ohne Geburtsdatum gilt die Regel für Erwachsene.
     */
    public static function mindestWerktage(array $m, int $jahr): int {
        $g = (string)($m['geburt'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $g)) return 24;
        $alter = $jahr - (int)substr($g, 0, 4) - (substr($g, 5) > '01-01' ? 1 : 0);   // Alter am 1. Januar
        return $alter < 16 ? 30 : ($alter < 17 ? 27 : ($alter < 18 ? 25 : 24));
    }

    /**
     * Urlaub eines Vertragsstands für ein ganzes Jahr: Standardurlaub + Zuschlag wegen Alter + weitere Urlaubstage. Mit „umrechnen“ (urlaub_voll) gelten diese
     * Tage für die 5-Tage-Woche: Summe × Arbeitstage ÷ 5, gerundet nach der Einstellung; ohne den Haken zählen sie wie eingetragen. Der Zuschlag wegen Alter ist
     * entweder fest eingetragen (urlaub_alter ≥ 0) oder kommt automatisch ab dem Jahr, in dem das eingestellte Alter erreicht wird (nur mit „umrechnen“ –
     * so rechneten alle Stände bisher). Der Zuschlag wegen Behinderung (Tage der 5-Tage-Woche, § 208 SGB IX) wird immer auf die Arbeitstage umgerechnet und für
     * sich gerundet. Der gesetzliche Mindesturlaub (4 Wochen, Jugendliche mehr) ist die Untergrenze; „gesetzlich“ und „vertraglich“ teilen den Jahresurlaub auf.
     * @return array{tage: float, voll: bool, grund: int, alter: int, extra: int, sb: float, arbeitstage: int, gesetzlich: float, vertraglich: float, zeilen: list<array{t:string,w:string,k:string}>}
     */
    public static function jahresurlaub(array $m, array $v, int $jahr): array {
        $n = count(self::wochentage($v));
        $voll = (int)($v['urlaub_voll'] ?? 0) === 1;
        $grund = (int)$v['urlaub'];
        $fest = (int)($v['urlaub_alter'] ?? -1);
        $ab = (int)self::einstellung('urlaub_alter');
        $geburt = (string)($m['geburt'] ?? '');
        $alter = max(0, $fest);
        if ($fest < 0 && $voll && $geburt !== '' && $ab > 0 && $jahr - (int)substr($geburt, 0, 4) >= $ab) $alter = (int)self::einstellung('urlaub_alter_tage');
        $extra = (int)($v['urlaub_extra'] ?? 0);
        $summe = $grund + $alter + $extra;
        $roh = $voll ? $summe * $n / self::VOLLWOCHE : (float)$summe;
        $basis = $voll ? self::runden($roh) : (float)$summe;
        $sbVoll = (int)($v['urlaub_sb'] ?? 0);
        $sb = $sbVoll > 0 ? self::runden($sbVoll * $n / self::VOLLWOCHE) : 0.0;
        $werktage = self::mindestWerktage($m, $jahr);
        $mindest = self::runden($werktage * $n / 6);
        $k = static fn(float $x): string => Personal::komma($x, 2);
        $z = [['t' => 'Standardurlaub', 'w' => (string)$grund, 'k' => '']];
        if ($alter > 0) $z[] = ['t' => 'Zuschlag wegen Alter' . ($fest < 0 ? ' (ab ' . $ab . ' Jahren)' : ''), 'w' => '+ ' . $alter, 'k' => ''];
        if ($extra > 0) $z[] = ['t' => (string)($v['urlaub_extra_text'] ?? '') !== '' ? (string)$v['urlaub_extra_text'] : 'Weitere Urlaubstage', 'w' => '+ ' . $extra, 'k' => ''];
        if ($summe !== $grund) $z[] = ['t' => $voll ? 'Zusammen bei ' . self::VOLLWOCHE . ' Arbeitstagen je Woche' : 'Zusammen', 'w' => (string)$summe, 'k' => 'zw'];
        if ($voll && $n !== self::VOLLWOCHE) {
            $z[] = ['t' => 'Bei ' . $n . ' Arbeitstagen je Woche: ' . $summe . ' × ' . $n . ' ÷ ' . self::VOLLWOCHE, 'w' => $k($roh), 'k' => ''];
            if ($basis !== round($roh, 2)) $z[] = ['t' => 'Gerundet', 'w' => $k($basis), 'k' => ''];
        }
        if ($sb > 0) $z[] = ['t' => 'Zuschlag wegen Behinderung' . ($n !== self::VOLLWOCHE ? ': ' . $sbVoll . ' × ' . $n . ' ÷ ' . self::VOLLWOCHE : ''), 'w' => '+ ' . $k($sb), 'k' => ''];
        if ($basis < $mindest) {
            $basis = $mindest;
            $z[] = ['t' => 'Weniger als der gesetzliche Mindesturlaub – es gilt der gesetzliche', 'w' => $k($mindest + $sb), 'k' => 'hin'];
        }
        $tage = $basis + $sb;
        $z[] = ['t' => 'Jahresurlaub', 'w' => $k($tage), 'k' => 'sum'];
        $wie = $werktage === 24 ? '4 Wochen × ' . $n . ($n === 1 ? ' Arbeitstag' : ' Arbeitstage') : 'unter 18 Jahren: ' . $werktage . ' Werktage × ' . $n . ' ÷ 6';
        $z[] = ['t' => 'davon gesetzlicher Mindesturlaub (' . $wie . ($sb > 0 ? ', dazu der Zuschlag wegen Behinderung' : '') . ')', 'w' => $k($mindest + $sb), 'k' => 'teil'];
        $z[] = ['t' => 'davon vertraglicher Zusatzurlaub', 'w' => $k($tage - $mindest - $sb), 'k' => 'teil'];
        return ['tage' => $tage, 'voll' => $voll, 'grund' => $grund, 'alter' => $alter, 'extra' => $extra, 'sb' => $sb, 'arbeitstage' => $n,
            'gesetzlich' => $mindest + $sb, 'vertraglich' => round($tage - $mindest - $sb, 2), 'zeilen' => $z];
    }

    /** Anspruch im Jahr in Tagen (siehe anspruchInfo). */
    public static function anspruch(array $m, int $jahr): float { return self::anspruchInfo($m, $jahr)['tage']; }

    /**
     * Anspruch im Jahr. Je vollem Monat der Beschäftigung ein Zwölftel des Jahresurlaubs des dann geltenden Vertragsstands (bei Eintritt oder Austritt im Jahr
     * zählen die Monate ab dem Eintrittstag, § 5 Abs. 1 Bundesurlaubsgesetz). Mindestens aber der gesetzliche Anspruch: Ist die Wartezeit von sechs Monaten
     * erfüllt und endet die Beschäftigung nicht bis zum 30. Juni, steht der gesetzliche Mindesturlaub ungekürzt zu (§ 4, § 5 Abs. 1 c); gekürzt wird dann nur
     * der vertragliche Zusatzurlaub. Gerundet nach der Einstellung (§ 5 Abs. 2). Urlaub aus einem früheren Arbeitsverhältnis (§ 6) kennt Praxisherz nicht.
     * @return array{tage: float, gesetzlich: float, vertraglich: float, monate: int, ganz: bool, zeilen: list<array{t:string,w:string,k:string}>}
     */
    public static function anspruchInfo(array $m, int $jahr): array {
        $erster = "$jahr-01-01";
        $letzter = "$jahr-12-31";
        $ein = (string)$m['eintritt'];
        $aus = (string)$m['austritt'];
        $von = $ein > $erster ? $ein : $erster;
        $bis = $aus !== '' && $aus < $letzter ? $aus : $letzter;
        $leer = ['tage' => 0.0, 'gesetzlich' => 0.0, 'vertraglich' => 0.0, 'monate' => 0, 'ganz' => false, 'zeilen' => []];
        if ($von > $bis) return $leer;
        $ganz = $von === $erster && $bis === $letzter;
        $teil = $gesTeil = 0.0;
        $monate = 0;
        $werte = [];
        for ($i = 0; $i < 12; $i++) {
            $ende = Zeiten::plus(Nachweise::plusMonate($von, $i + 1), -1);
            if ($ende > $bis) break;
            $monate++;
            $v = self::stand((int)$m['id'], $ende);
            if (!$v) continue;
            $j = self::jahresurlaub($m, $v, $jahr);
            $teil += $j['tage'] / 12;
            $gesTeil += $j['gesetzlich'] / 12;
            $werte[(string)$j['tage']] = true;
        }
        $v = self::stand((int)$m['id'], $bis);
        if (!$v) return $leer;
        $j = self::jahresurlaub($m, $v, $jahr);
        // Voller gesetzlicher Urlaub: Wartezeit im Jahr abgelaufen (der Tag danach liegt noch in der Beschäftigung) und kein Ausscheiden in der ersten Jahreshälfte.
        $ungekuerzt = !$ganz && ($ein === '' || Nachweise::plusMonate($ein, 6) <= $bis) && !($aus !== '' && $aus <= "$jahr-06-30");
        $ges = $ungekuerzt ? $j['gesetzlich'] : $gesTeil;
        $tage = self::runden(max($teil, $ges));
        $gesetzlich = min($tage, self::runden($ges));
        $k = static fn(float $x): string => Personal::komma($x, 2);
        $z = [];
        if (!$ganz) {
            $wann = implode(', ', array_filter([$ein > $erster ? 'Eintritt ' . Personal::d($ein) : '', $aus !== '' && $aus < $letzter ? 'Austritt ' . Personal::d($aus) : '']));
            $z[] = ['t' => $wann . ': ' . $monate . ($monate === 1 ? ' voller Monat' : ' volle Monate') . ' – ' . (count($werte) > 1 ? 'je Monat ein Zwölftel' : $k($j['tage']) . ' × ' . $monate . ' ÷ 12'), 'w' => $k($teil), 'k' => ''];
            $z[] = $ungekuerzt
                ? ['t' => 'Gesetzlicher Mindesturlaub ungekürzt (Wartezeit von 6 Monaten erfüllt' . ($aus !== '' && $aus < $letzter ? ', Austritt nach dem 30.06.' : '') . ')', 'w' => $k($ges), 'k' => '']
                : ['t' => 'Gesetzlicher Mindesturlaub anteilig', 'w' => $k($gesTeil), 'k' => ''];
        } elseif (count($werte) > 1) $z[] = ['t' => 'Vertragsstand wechselt im Jahr: je Monat ein Zwölftel', 'w' => $k($teil), 'k' => ''];
        if ($z && $tage !== round(max($teil, $ges), 2)) $z[] = ['t' => 'Gerundet', 'w' => $k($tage), 'k' => ''];
        if ($z) {
            $z[] = ['t' => 'Anspruch ' . $jahr, 'w' => $k($tage), 'k' => 'sum'];
            $z[] = ['t' => 'davon gesetzlicher Mindesturlaub', 'w' => $k($gesetzlich), 'k' => 'teil'];
            $z[] = ['t' => 'davon vertraglicher Zusatzurlaub', 'w' => $k($tage - $gesetzlich), 'k' => 'teil'];
        }
        return ['tage' => $tage, 'gesetzlich' => $gesetzlich, 'vertraglich' => round($tage - $gesetzlich, 2), 'monate' => $monate, 'ganz' => $ganz, 'zeilen' => $z];
    }

    private static function jahrZeile(int $ma, int $jahr): ?array {
        $st = self::pdo()->prepare('SELECT * FROM urlaub_jahr WHERE mitarbeiter = ? AND jahr = ?');
        $st->execute([$ma, $jahr]);
        return $st->fetch() ?: null;
    }

    /** Übertrag und Korrektur eines Jahres festlegen (Übertrag leer = wieder automatisch aus dem Vorjahr). */
    public static function jahrSpeichern(int $ma, int $jahr, array $d, array $wer): void {
        if (!Personal::mitarbeiter($ma)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        if ($jahr < 2000 || $jahr > 2100) throw new InvalidArgumentException('Bitte ein Jahr wählen.');
        $u = trim((string)($d['uebertrag'] ?? ''));
        $u = str_replace('−', '-', $u);
        // Mit Minus: Im Vorjahr wurde mehr Urlaub genommen, als zustand; das geht vom neuen Jahr ab.
        $ueber = $u === '' ? null : round(Personal::zahl(ltrim($u, '+-'), 'Rest aus dem Vorjahr', 0, 200) * 2) / 2 * (str_starts_with($u, '-') ? -1 : 1);
        $z = is_string($d['zusatz'] ?? null) ? str_replace('−', '-', trim($d['zusatz'])) : '';
        $minus = str_starts_with($z, '-');
        $zusatz = $z === '' ? 0.0 : round(Personal::zahl(ltrim($z, '+-'), 'Korrektur', 0, 100) * 2) / 2 * ($minus ? -1 : 1);
        $notiz = Personal::zeile($d['notiz'] ?? '', 'Notiz', 200, true);
        self::pdo()->prepare('INSERT INTO urlaub_jahr (mitarbeiter, jahr, uebertrag, zusatz, notiz) VALUES (?, ?, ?, ?, ?) ON CONFLICT(mitarbeiter, jahr) DO UPDATE SET uebertrag = excluded.uebertrag, zusatz = excluded.zusatz, notiz = excluded.notiz')
            ->execute([$ma, $jahr, $ueber, $zusatz, $notiz]);
        Personal::merken($ma, $wer, 'Urlaubskonto ' . $jahr . ' geändert');
    }

    /** Verfallstag des Resturlaubs im Jahr ('' = verfällt nicht). */
    public static function verfall(int $jahr): string {
        $v = self::einstellung('urlaub_verfall');
        return $v === '' ? '' : $jahr . '-' . $v;
    }

    /**
     * Urlaubskonto eines Jahres.
     * @return array{jahr:int, anspruch:float, uebertrag:float, uebertrag_fest:bool, zusatz:float, notiz:string, genommen:float, geplant:float, beantragt:float,
     *   verfallen:float, verfaellt:float, verfall:string, gesamt:float, frei:float, gesetzlich:float, vertraglich:float, monate:int, ganz:bool}
     *   bleibt = Rest, der am Verfallstag nicht verfallen ist, weil der Hinweis nicht bestätigt war; hinweis = der Hinweis dieses Jahres ist bestätigt (oder nicht nötig);
     *   verfallen = schon verfallener Rest; verfaellt = Rest, der am Verfallstag wegfällt, wenn nichts mehr dazukommt (nur vor dem Verfallstag)
     */
    public static function konto(array $m, int $jahr, ?string $heute = null): array {
        $heute ??= self::heute();
        $ma = (int)$m['id'];
        $z = self::jahrZeile($ma, $jahr);
        $fest = $z !== null && $z['uebertrag'] !== null;
        $ueber = $fest ? (float)$z['uebertrag'] : 0.0;
        if (!$fest && $jahr > self::startjahr() && ($m['eintritt'] === '' || (int)substr((string)$m['eintritt'], 0, 4) < $jahr)) {
            $vor = self::konto($m, $jahr - 1, $heute);
            // Auch ein Minus geht ins neue Jahr: Wer im Vorjahr mehr Urlaub genommen hat, als zustand, hat entsprechend weniger.
            $ueber = $vor['frei'] + $vor['beantragt'];
        }
        $erster = "$jahr-01-01";
        $letzter = "$jahr-12-31";
        $verfall = self::verfall($jahr);
        $genommen = $geplant = $beantragt = $bisVerfall = 0.0;
        $krank = self::krankSatz($ma, $erster, $letzter);   // krank im Urlaub: diese Tage kosten keinen Urlaub
        foreach (self::liste($ma, $erster, $letzter) as $a) {
            if ($a['art'] !== 'urlaub') continue;
            $t = self::tage($m, (string)$a['von'], (string)$a['bis'], (string)$a['halb'], $erster, $letzter, $krank);
            if ($verfall !== '') $bisVerfall += self::tage($m, (string)$a['von'], (string)$a['bis'], (string)$a['halb'], $erster, $verfall, $krank);
            if ($a['status'] === 'beantragt') $beantragt += $t;
            else {
                $vorbei = self::tage($m, (string)$a['von'], (string)$a['bis'], (string)$a['halb'], $erster, min($letzter, $heute), $krank);
                $genommen += $vorbei;
                $geplant += $t - $vorbei;
            }
        }
        $rest = $verfall === '' ? 0.0 : max(0.0, $ueber - $bisVerfall);
        $nach = $verfall !== '' && $heute > $verfall;
        // Rest aus dem Vorjahr verfällt nur, wenn die Person vorher auf den Verfall hingewiesen wurde und das festgehalten ist (Einstellung „urlaub_verfall_hinweis“).
        $hinweis = self::einstellung('urlaub_verfall_hinweis') !== '1' || self::kenntnis($ma, $jahr);
        $vorbei = $nach && $hinweis;
        $info = self::anspruchInfo($m, $jahr);
        $anspruch = $info['tage'];
        $zusatz = $z ? (float)$z['zusatz'] : 0.0;
        $gesamt = $anspruch + $ueber + $zusatz - ($vorbei ? $rest : 0.0);
        return ['jahr' => $jahr, 'anspruch' => $anspruch, 'uebertrag' => $ueber, 'uebertrag_fest' => $fest, 'zusatz' => $zusatz, 'notiz' => $z ? (string)$z['notiz'] : '',
            'genommen' => $genommen, 'geplant' => $geplant, 'beantragt' => $beantragt, 'verfallen' => $vorbei ? $rest : 0.0, 'verfaellt' => $nach ? 0.0 : $rest, 'bleibt' => $nach && !$hinweis ? $rest : 0.0, 'hinweis' => $hinweis, 'verfall' => $verfall,
            'gesamt' => $gesamt, 'frei' => $gesamt - $genommen - $geplant - $beantragt,
            'gesetzlich' => $info['gesetzlich'], 'vertraglich' => $info['vertraglich'], 'monate' => $info['monate'], 'ganz' => $info['ganz']];
    }

    // ---- Hinweis: Resturlaub verfällt -----------------------------------------------------------------------------------------

    /**
     * Hinweis an eine Person, dass Resturlaub aus dem Vorjahr am Verfallstag wegfällt – nur wenn es sie betrifft: es gibt einen Verfallstag,
     * er liegt noch vor ihr, vom Rest ist bis dahin nicht alles genommen, geplant oder beantragt, und der Hinweis dieses Jahres ist noch nicht bestätigt.
     * @return ?array{jahr:int, aus:int, tage:float, verfall:string, text:string}
     */
    public static function resthinweis(array $m, ?string $heute = null): ?array {
        $heute ??= self::heute();
        $jahr = (int)substr($heute, 0, 4);
        $verfall = self::verfall($jahr);
        if ($verfall === '' || $heute > $verfall || ($m['austritt'] !== '' && $m['austritt'] < $heute)) return null;
        $st = self::pdo()->prepare('SELECT 1 FROM urlaub_kenntnis WHERE mitarbeiter = ? AND jahr = ?');
        $st->execute([(int)$m['id'], $jahr]);
        if ($st->fetchColumn() !== false) return null;
        $tage = self::konto($m, $jahr, $heute)['verfaellt'];
        if ($tage <= 0) return null;
        return ['jahr' => $jahr, 'aus' => $jahr - 1, 'tage' => $tage, 'verfall' => $verfall, 'text' => 'Sie haben noch ' . self::tageText($tage) . ' Urlaub aus ' . ($jahr - 1)
            . ', für die bis zum ' . Personal::d($verfall) . ' kein Urlaub eingetragen ist. Bitte beantragen Sie diesen Urlaub rechtzeitig und nehmen Sie ihn bis zum ' . Personal::d($verfall)
            . '. Urlaub aus ' . ($jahr - 1) . ', der bis dahin nicht genommen ist, verfällt ersatzlos.'];
    }

    /**
     * Hält dauerhaft fest, dass die Person den Hinweis erhalten hat. $leitung = die Praxisleitung vermerkt es für sie (z. B. auf Papier übergeben).
     * Steht danach in der Tabelle und im Verlauf der Akte; je Person und Jahr einmal.
     */
    public static function kenntnisBestaetigen(array $m, array $wer, bool $leitung = false): void {
        $h = self::resthinweis($m);
        if (!$h) throw new InvalidArgumentException('Dazu gibt es keinen offenen Hinweis mehr.');
        self::pdo()->prepare('INSERT INTO urlaub_kenntnis (mitarbeiter, jahr, tage, verfall, text, art, zeit, login, name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$m['id'], $h['jahr'], $h['tage'], $h['verfall'], $h['text'], $leitung ? 'leitung' : 'selbst', time(), (string)$wer['login'], (string)$wer['name']]);
        Personal::merken((int)$m['id'], $wer, 'Hinweis „' . self::tageText($h['tage']) . ' Resturlaub aus ' . $h['aus'] . ' verfallen am ' . Personal::d($h['verfall']) . '“ '
            . ($leitung ? 'übergeben (von der Praxisleitung vermerkt)' : 'erhalten und bestätigt'));
    }

    /** Ist der Hinweis „Resturlaub verfällt“ dieses Jahres für die Person festgehalten? (Bestätigen geht nur bis zum Verfallstag.) */
    public static function kenntnis(int $ma, int $jahr): bool {
        $st = self::pdo()->prepare('SELECT 1 FROM urlaub_kenntnis WHERE mitarbeiter = ? AND jahr = ?');
        $st->execute([$ma, $jahr]);
        return $st->fetchColumn() !== false;
    }

    /** @return list<array> bestätigte Hinweise einer Person, neuester zuerst */
    public static function kenntnisse(int $ma): array {
        $st = self::pdo()->prepare('SELECT * FROM urlaub_kenntnis WHERE mitarbeiter = ? ORDER BY jahr DESC');
        $st->execute([$ma]);
        return $st->fetchAll();
    }

    /** @return list<array{m:array, h:array}> Personen, deren Hinweis noch nicht bestätigt ist (für die Praxisleitung) */
    public static function kenntnisOffen(array $team): array {
        $o = [];
        foreach ($team as $m) if ($h = self::resthinweis($m)) $o[] = ['m' => $m, 'h' => $h];
        return $o;
    }

    // ---- Besetzung ------------------------------------------------------------------------------------------------------------

    /**
     * Wer ist an einem Tag da? Zählt aktive Personen, für die der Tag ein Arbeitstag ist und die nicht ganztägig abwesend sind
     * (Beantragtes zählt als abwesend, damit die Vorschau beim Genehmigen stimmt).
     * @param list<array> $team
     * „je“ = Anwesende je Art der Beschäftigung.
     * @return array{da:int, soll:int, weg:list<int>, je:array<string,int>}
     */
    public static function besetzung(array $team, string $tag, array $belegung): array {
        $da = $soll = 0;
        $weg = $je = [];
        foreach ($team as $m) {
            if (!self::arbeitstag($m, $tag)) continue;
            $soll++;
            $a = $belegung[(int)$m['id']][$tag] ?? null;
            if ($a && $a['halb'] === '') $weg[] = (int)$m['id'];
            else { $da++; $je[(string)$m['art']] = ($je[(string)$m['art']] ?? 0) + 1; }
        }
        return ['da' => $da, 'soll' => $soll, 'weg' => $weg, 'je' => $je];
    }

    /** Eingestellte Mindestbesetzung, nur Werte über 0: '' = alle zusammen, sonst je Art der Beschäftigung. @return array<string,int> */
    public static function mindest(): array {
        $out = [];
        foreach (['' => 'urlaub_mindest'] + array_combine(array_keys(Personal::ARTEN), array_map(static fn(string $a): string => 'urlaub_mindest_' . $a, array_keys(Personal::ARTEN))) as $art => $name) {
            $n = (int)self::einstellung($name);
            if ($n > 0) $out[(string)$art] = $n;
        }
        return $out;
    }

    /**
     * Unterschrittene Grenzen eines Tages aus besetzung(). Mit $ohne: so, als fehlte diese Person zusätzlich –
     * dann nur die Zahl für alle und die ihrer eigenen Berufsgruppe (an den anderen ändert sie nichts).
     * @param array<string,int> $mind @return list<array{art:string,da:int,mind:int}>
     */
    public static function knapp(array $b, array $mind, ?array $ohne = null): array {
        $ab = $ohne && !in_array((int)$ohne['id'], $b['weg'], true) ? 1 : 0;
        $out = [];
        foreach ($mind as $art => $n) {
            $art = (string)$art;
            if ($ohne && $art !== '' && $art !== (string)$ohne['art']) continue;
            $da = ($art === '' ? $b['da'] : ($b['je'][$art] ?? 0)) - $ab;
            if ($da < $n) $out[] = ['art' => $art, 'da' => max(0, $da), 'mind' => $n];
        }
        return $out;
    }

    /** „MFA 1 von 2, insgesamt 3 von 4“ @param list<array{art:string,da:int,mind:int}> $knapp */
    public static function knappText(array $knapp): string {
        return implode(', ', array_map(static fn(array $k): string => ($k['art'] === '' ? 'insgesamt' : Personal::ARTEN[$k['art']]) . ' ' . $k['da'] . ' von ' . $k['mind'], $knapp));
    }

    /** „insgesamt 4, MFA 2“ – die eingestellten Zahlen für Hinweistexte */
    public static function mindestText(): string {
        return implode(', ', array_map(static fn($art, int $n): string => ((string)$art === '' ? 'insgesamt' : Personal::ARTEN[$art]) . ' ' . $n, array_keys(self::mindest()), self::mindest()));
    }
}
