<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Arbeitszeugnis (auch Zwischenzeugnis) aus Klickvorlagen: je Abschnitt eine Stufe „sehr gut“, „gut“ oder „befriedigend“ in der üblichen
 * Zeugnissprache; der Text bleibt frei änderbar. Der Entwurf liegt verschlüsselt je Person (Zweck „zeugnis“). Gedruckt wird über eine eigene Seite.
 * Die Formulierungen sind Vorschläge und nicht rechtlich geprüft (Wunsch des Nutzers 12.12.2026).
 */
final class Zeugnis {
    public const ARTEN = ['zeugnis' => 'Arbeitszeugnis', 'zwischen' => 'Zwischenzeugnis', 'ausbildung' => 'Ausbildungszeugnis'];
    public const ANREDEN = ['w' => 'Frau', 'm' => 'Herr', 'x' => 'ohne Anrede (nur Name)'];
    public const STUFEN = [3 => 'sehr gut', 2 => 'gut', 1 => 'befriedigend'];
    /** Abschnitte mit Stufenwahl → Überschrift im Formular. */
    public const ABSCHNITTE = ['fachwissen' => 'Fachwissen', 'arbeitsweise' => 'Arbeitsweise und Einsatz', 'erfolg' => 'Arbeitserfolg', 'verhalten' => 'Verhalten im Team und zu Patienten', 'gesamt' => 'Gesamtbeurteilung'];
    public const GRUENDE = ['ohne' => 'ohne Angabe', 'eigen' => 'auf eigenen Wunsch', 'betrieb' => 'aus betrieblichen Gründen', 'befristet' => 'Ablauf der Befristung', 'einvernehmen' => 'im gegenseitigen Einvernehmen', 'ausbildung' => 'Ende der Ausbildung'];
    /** Platzhalter: {Person} = Frau Muster / Herr Beispiel / Anna Muster, {pron} sie/er, {Pron} am Satzanfang, {dat} ihr/ihm. */
    public const TEXTE = [
        'fachwissen' => [
            3 => '{Person} verfügt über ein hervorragendes und umfassendes Fachwissen, das {pron} stets sicher und gezielt in der täglichen Arbeit einsetzt. Neue Abläufe, Geräte und Vorgaben eignete {pron} sich schnell und mit großem Interesse an.',
            2 => '{Person} verfügt über ein gutes und fundiertes Fachwissen, das {pron} sicher in der täglichen Arbeit einsetzt. Neue Abläufe, Geräte und Vorgaben eignete {pron} sich schnell an.',
            1 => '{Person} verfügt über ein solides Fachwissen, das {pron} in der täglichen Arbeit einsetzt. Neue Abläufe und Vorgaben eignete {pron} sich an.'],
        'arbeitsweise' => [
            3 => '{Pron} arbeitet stets äußerst sorgfältig, zuverlässig und selbstständig. Auch bei hohem Patientenaufkommen behält {pron} jederzeit den Überblick, setzt Prioritäten richtig und bleibt belastbar und freundlich. {Pron} zeigt große Eigeninitiative und ein sehr hohes Engagement.',
            2 => '{Pron} arbeitet sorgfältig, zuverlässig und selbstständig. Auch bei hohem Patientenaufkommen behält {pron} den Überblick und bleibt belastbar. {Pron} zeigt Eigeninitiative und hohes Engagement.',
            1 => '{Pron} arbeitet sorgfältig und zuverlässig. Bei hohem Patientenaufkommen behält {pron} in der Regel den Überblick. {Pron} zeigt Engagement.'],
        'erfolg' => [
            3 => 'Die Arbeitsergebnisse waren stets von sehr guter Qualität. Auch anspruchsvolle Aufgaben erledigte {pron} termingerecht, umsichtig und mit sehr guten Ergebnissen.',
            2 => 'Die Arbeitsergebnisse waren stets von guter Qualität. Auch anspruchsvolle Aufgaben erledigte {pron} termingerecht und mit guten Ergebnissen.',
            1 => 'Die Arbeitsergebnisse waren von guter Qualität. Die übertragenen Aufgaben erledigte {pron} termingerecht.'],
        'verhalten' => [
            3 => 'Das Verhalten gegenüber Vorgesetzten, Kolleginnen und Kollegen sowie Patientinnen und Patienten war stets vorbildlich. {Person} war im Team hoch geschätzt und bei den Patientinnen und Patienten wegen der freundlichen, einfühlsamen und zugewandten Art sehr beliebt.',
            2 => 'Das Verhalten gegenüber Vorgesetzten, Kolleginnen und Kollegen sowie Patientinnen und Patienten war stets einwandfrei. {Person} war im Team geschätzt und bei den Patientinnen und Patienten wegen der freundlichen Art beliebt.',
            1 => 'Das Verhalten gegenüber Vorgesetzten, Kolleginnen und Kollegen sowie Patientinnen und Patienten war einwandfrei. {Person} war im Team geschätzt und ging freundlich auf die Patientinnen und Patienten zu.'],
        'gesamt' => [
            3 => '{Person} hat die übertragenen Aufgaben stets zu unserer vollsten Zufriedenheit erledigt.',
            2 => '{Person} hat die übertragenen Aufgaben stets zu unserer vollen Zufriedenheit erledigt.',
            1 => '{Person} hat die übertragenen Aufgaben zu unserer vollen Zufriedenheit erledigt.'],
        'schluss' => [
            3 => 'Wir bedauern das Ausscheiden von {Person} sehr, danken für die stets sehr gute Zusammenarbeit und wünschen {dat} für die berufliche und private Zukunft alles Gute und weiterhin viel Erfolg.',
            2 => 'Wir bedauern das Ausscheiden von {Person}, danken für die gute Zusammenarbeit und wünschen {dat} für die berufliche und private Zukunft alles Gute und viel Erfolg.',
            1 => 'Wir danken {Person} für die Zusammenarbeit und wünschen {dat} für die Zukunft alles Gute.'],
        'zwischen' => [
            3 => 'Dieses Zwischenzeugnis wird auf Wunsch von {Person} ausgestellt. Wir freuen uns sehr auf die weitere Zusammenarbeit.',
            2 => 'Dieses Zwischenzeugnis wird auf Wunsch von {Person} ausgestellt. Wir freuen uns auf die weitere Zusammenarbeit.',
            1 => 'Dieses Zwischenzeugnis wird auf Wunsch von {Person} ausgestellt.'],
    ];
    public const GRUND_TEXTE = ['ohne' => '', 'eigen' => '{Person} verlässt unsere Praxis auf eigenen Wunsch, um sich beruflich zu verändern.', 'betrieb' => 'Das Arbeitsverhältnis endet aus betrieblichen Gründen.',
        'befristet' => 'Das Arbeitsverhältnis endet mit Ablauf der vereinbarten Befristung.', 'einvernehmen' => 'Das Arbeitsverhältnis endet im gegenseitigen Einvernehmen.', 'ausbildung' => 'Das Ausbildungsverhältnis endet mit der bestandenen Abschlussprüfung.'];
    /** Vorschlag für den Aufgabenteil je Art der Akte (Personal::ARTEN); frei änderbar. */
    public const AUFGABEN = [
        'mfa' => "Zu den Aufgaben gehörten insbesondere:\n- Empfang, Terminvergabe, Patientenaufnahme und Abrechnung\n- Blutentnahmen, Injektionen, Impfungen, EKG und Lungenfunktion\n- Assistenz bei Untersuchungen und kleinen Eingriffen\n- Laborarbeiten, Hygiene und Aufbereitung der Instrumente\n- Dokumentation in der Praxissoftware, Vorbereitung von Rezepten und Überweisungen",
        'azubi' => "Während der Ausbildung lernte {Person} alle Bereiche der Praxis kennen:\n- Empfang, Terminvergabe und Patientenaufnahme\n- Blutentnahmen, Injektionen, EKG und Laborarbeiten\n- Assistenz bei Untersuchungen\n- Hygiene, Aufbereitung der Instrumente und Materialverwaltung\n- Dokumentation und Abrechnung in der Praxissoftware",
        'arzt' => "Zu den Aufgaben gehörten insbesondere:\n- eigenständige Sprechstunde mit Diagnostik und Therapie\n- Durchführung und Befundung von Untersuchungen (z. B. Sonographie, EKG, Lungenfunktion)\n- Hausbesuche und Betreuung chronisch kranker Patientinnen und Patienten\n- Anleitung des Praxisteams und Mitarbeit im Qualitätsmanagement",
        'sonst' => "Zu den Aufgaben gehörten insbesondere:\n- ",
    ];
    public const MAX_TEXT = 8000;

    public static ?\Closure $zu = null;
    public static ?\Closure $auf = null;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** Prüft die Angaben des Formulars und liefert sie bereinigt. */
    public static function pruefen(array $d, array $m): array {
        $art = (string)($d['art'] ?? 'zeugnis');
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte die Art des Zeugnisses wählen.');
        $anrede = (string)($d['anrede'] ?? 'x');
        if (!isset(self::ANREDEN[$anrede])) throw new InvalidArgumentException('Bitte die Anrede wählen.');
        $stufen = [];
        foreach (self::ABSCHNITTE as $k => $titel) {
            $s = (int)($d['stufe_' . $k] ?? 2);
            if (!isset(self::STUFEN[$s])) throw new InvalidArgumentException($titel . ': bitte eine Stufe wählen.');
            $stufen[$k] = $s;
        }
        $grund = (string)($d['grund'] ?? 'ohne');
        if (!isset(self::GRUENDE[$grund])) throw new InvalidArgumentException('Bitte den Grund des Ausscheidens wählen.');
        return ['art' => $art, 'anrede' => $anrede, 'taetigkeit' => Personal::zeile($d['taetigkeit'] ?? '', 'Tätigkeit', 100, true), 'aufgaben' => Personal::text($d['aufgaben'] ?? '', 'Aufgaben', 3000), 'staerken' => Personal::text($d['staerken'] ?? '', 'Besondere Stärken', 1500),
            'stufen' => $stufen, 'grund' => $grund, 'fortbildungen' => ($d['fortbildungen'] ?? '') === '1', 'ort' => Personal::zeile($d['ort'] ?? '', 'Ort', 80, true), 'datum' => Personal::datum($d['datum'] ?? '', 'Datum'),
            'unterschrift' => Personal::zeile($d['unterschrift'] ?? '', 'Unterschrift', 120, true), 'text' => Personal::text($d['text'] ?? '', 'Zeugnistext', self::MAX_TEXT), 'von' => Personal::datum($d['von'] ?? '', 'Beginn'), 'bis' => Personal::datum($d['bis'] ?? '', 'Ende')];
    }

    /** Leerer Entwurf mit Vorbelegung aus der Akte. */
    public static function vorgabe(array $m, string $heute): array {
        $d = ['art' => $m['art'] === 'azubi' ? 'ausbildung' : ($m['aktiv'] && $m['austritt'] === '' ? 'zwischen' : 'zeugnis'), 'anrede' => 'x', 'taetigkeit' => $m['beruf'] !== '' ? (string)$m['beruf'] : ($m['art'] === 'mfa' ? 'Medizinische Fachangestellte' : ''),
            'aufgaben' => self::AUFGABEN[$m['art']] ?? self::AUFGABEN['sonst'], 'staerken' => '', 'stufen' => array_fill_keys(array_keys(self::ABSCHNITTE), 2), 'grund' => $m['art'] === 'azubi' ? 'ausbildung' : 'ohne', 'fortbildungen' => true,
            'ort' => '', 'datum' => $heute, 'unterschrift' => '', 'text' => '', 'von' => (string)$m['eintritt'], 'bis' => (string)$m['austritt']];
        return $d;
    }

    /** Platzhalter für eine Person. */
    private static function platzhalter(array $m, string $anrede): array {
        $person = $anrede === 'w' ? 'Frau ' . $m['nachname'] : ($anrede === 'm' ? 'Herr ' . $m['nachname'] : $m['name']);
        return ['{Person}' => $person, '{pron}' => $anrede === 'w' ? 'sie' : ($anrede === 'm' ? 'er' : $person), '{Pron}' => $anrede === 'w' ? 'Sie' : ($anrede === 'm' ? 'Er' : $person), '{dat}' => $anrede === 'w' ? 'ihr' : ($anrede === 'm' ? 'ihm' : $person)];
    }

    /** Baut den Zeugnistext aus den Angaben (Absätze durch Leerzeilen getrennt). $fortbildungen = Einträge aus der Akte (Nachweise::liste). */
    public static function text(array $m, array $d, array $fortbildungen = []): string {
        $ph = self::platzhalter($m, $d['anrede']);
        $e = static fn(string $t): string => strtr($t, $ph);
        $voll = $d['anrede'] === 'w' ? 'Frau ' . $m['name'] : ($d['anrede'] === 'm' ? 'Herr ' . $m['name'] : $m['name']);
        $von = $d['von'] !== '' ? Personal::d($d['von']) : '…';
        $bis = $d['bis'] !== '' ? Personal::d($d['bis']) : '…';
        $als = $d['taetigkeit'] !== '' ? ' als ' . $d['taetigkeit'] : '';
        $geb = $m['geburt'] !== '' ? ', geboren am ' . Personal::d((string)$m['geburt']) : '';
        $teile = [];
        if ($d['art'] === 'zwischen') $teile[] = $voll . $geb . ', ist seit dem ' . $von . ' in unserer Praxis' . $als . ' beschäftigt.';
        elseif ($d['art'] === 'ausbildung') $teile[] = $voll . $geb . ', hat vom ' . $von . ' bis zum ' . $bis . ' in unserer Praxis die Ausbildung' . ($d['taetigkeit'] !== '' ? ' zur ' . $d['taetigkeit'] : '') . ' absolviert.';
        else $teile[] = $voll . $geb . ', war vom ' . $von . ' bis zum ' . $bis . ' in unserer Praxis' . $als . ' beschäftigt.';
        if ($d['aufgaben'] !== '') $teile[] = $e($d['aufgaben']);
        foreach (['fachwissen', 'arbeitsweise', 'erfolg'] as $k) $teile[] = $e(self::TEXTE[$k][$d['stufen'][$k]]);
        if ($d['staerken'] !== '') $teile[] = $e($d['staerken']);
        if ($d['fortbildungen'] && $fortbildungen) {
            $liste = [];
            foreach ($fortbildungen as $n) $liste[] = $n['art_name'] . ' (' . substr(Personal::d((string)$n['datum']), 6) . ')';
            $teile[] = 'Während der Beschäftigung hat ' . $ph['{Person}'] . ' folgende Fortbildungen besucht: ' . implode(', ', $liste) . '.';
        }
        $teile[] = $e(self::TEXTE['gesamt'][$d['stufen']['gesamt']]);
        $teile[] = $e(self::TEXTE['verhalten'][$d['stufen']['verhalten']]);
        if ($d['art'] === 'zwischen') $teile[] = $e(self::TEXTE['zwischen'][$d['stufen']['gesamt']]);
        else {
            $grund = $e(self::GRUND_TEXTE[$d['grund']]);
            $teile[] = trim($grund . ' ' . $e(self::TEXTE['schluss'][$d['stufen']['gesamt']]));
        }
        return implode("\n\n", array_filter($teile, fn($t) => $t !== ''));
    }

    /** Fortbildungen (Bereich Fortbildung) im Zeitraum der Beschäftigung, älteste zuerst, höchstens 12. */
    public static function fortbildungen(array $m, array $d): array {
        $out = array_values(array_filter(Nachweise::liste((int)$m['id']), fn($n) => $n['bereich'] === 'fortbildung' && ($d['von'] === '' || (string)$n['datum'] >= $d['von']) && ($d['bis'] === '' || (string)$n['datum'] <= $d['bis'])));
        return array_slice(array_reverse($out), 0, 12);
    }

    private static function zu(string $klar): string {
        if (!self::$zu) throw new \RuntimeException('Schlüssel des Moduls fehlt.');
        return (self::$zu)($klar);
    }

    /** Entwurf speichern (einer je Person). */
    public static function speichern(array $m, array $d, array $wer): void {
        self::pdo()->prepare('INSERT INTO zeugnisse (mitarbeiter, daten, zeit, name) VALUES (?, ?, ?, ?) ON CONFLICT(mitarbeiter) DO UPDATE SET daten = excluded.daten, zeit = excluded.zeit, name = excluded.name')
            ->execute([(int)$m['id'], self::zu(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), time(), (string)$wer['name']]);
        Personal::merken((int)$m['id'], $wer, self::ARTEN[$d['art']] . ' als Entwurf gespeichert');
    }

    /** Gespeicherter Entwurf mit `zeit` und `name`, sonst null. */
    public static function laden(int $mitarbeiter): ?array {
        $st = self::pdo()->prepare('SELECT daten, zeit, name FROM zeugnisse WHERE mitarbeiter = ?');
        $st->execute([$mitarbeiter]);
        $z = $st->fetch();
        if (!$z) return null;
        if (!self::$auf) throw new \RuntimeException('Schlüssel des Moduls fehlt.');
        try { $d = json_decode((string)(self::$auf)((string)$z['daten']), true, 8, JSON_THROW_ON_ERROR); } catch (\Throwable) { return null; }
        if (!is_array($d) || !isset($d['stufen'])) return null;
        $d['zeit'] = (int)$z['zeit'];
        $d['name'] = (string)$z['name'];
        return $d;
    }

    public static function loeschen(int $mitarbeiter, array $wer): void {
        self::pdo()->prepare('DELETE FROM zeugnisse WHERE mitarbeiter = ?')->execute([$mitarbeiter]);
        Personal::merken($mitarbeiter, $wer, 'Zeugnisentwurf gelöscht');
    }

    /** Der endgültige Text: der frei geänderte, sonst der aus den Vorlagen gebaute. */
    public static function endtext(array $m, array $d): string {
        return $d['text'] !== '' ? $d['text'] : self::text($m, $d, $d['fortbildungen'] ? self::fortbildungen($m, $d) : []);
    }

    /** Druckseite (eigenes HTML ohne Rahmen, wie der Arbeitszeitnachweis). */
    public static function seite(array $m, array $d, string $praxis): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . pe_h(self::ARTEN[$d['art']] . ' – ' . $m['name']) . '</title>'
            . '<link rel="stylesheet" href="' . pe_h(pe_basis()) . '/assets/nachweis.css' . $v('nachweis.css') . '"><script src="' . pe_h(pe_basis()) . '/assets/nachweis.js' . $v('nachweis.js') . '" defer></script></head><body class="zg">'
            . '<p class="nw-leiste"><button type="button" data-nw-drucken>Drucken oder als PDF speichern</button> <span class="nw-klein">Danach das PDF unter „Dokumente“ der Akte ablegen (Art „Zeugnisse und Abschlüsse“).</span></p>'
            . '<header><p class="nw-praxis">' . pe_h($praxis) . '</p><h1>' . pe_h(self::ARTEN[$d['art']]) . '</h1></header><div class="zg-text">';
        foreach (preg_split('/\n{2,}/', self::endtext($m, $d)) ?: [] as $abs) {
            $zeilen = explode("\n", trim($abs));
            if (count($zeilen) > 1 && count(array_filter($zeilen, fn($z) => str_starts_with(trim($z), '- '))) > 0) {
                $o .= '<p>';
                $inListe = false;
                foreach ($zeilen as $z) {
                    if (str_starts_with(trim($z), '- ')) { $o .= ($inListe ? '' : '</p><ul>') . '<li>' . pe_h(trim(substr(trim($z), 2))) . '</li>'; $inListe = true; }
                    else { $o .= ($inListe ? '</ul><p>' : '') . pe_h($z) . ' '; $inListe = false; }
                }
                $o .= $inListe ? '</ul>' : '</p>';
            } else $o .= '<p>' . nl2br(pe_h($abs)) . '</p>';
        }
        $o .= '</div><p class="zg-ort">' . pe_h(trim($d['ort'] . ($d['ort'] !== '' && $d['datum'] !== '' ? ', ' : '') . ($d['datum'] !== '' ? 'den ' . Personal::d($d['datum']) : ''))) . '</p>'
            . '<div class="nw-unterschrift"><p>' . pe_h($d['unterschrift'] !== '' ? $d['unterschrift'] : $praxis) . '</p></div>'
            . '</body></html>';
        return str_replace('<p></p>', '', $o);
    }
}
