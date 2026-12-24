<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Teil des Moduls an der Übersicht des Patienten (Praxis → Verzeichnis, PraxisherzKarte „uebersicht“): Dokumente und Post an den Patienten mit Art, Datum,
 * Stand und wer – nie Betreff, Zusammenfassung oder Diagnosen. Rechte wie in der Patientenkarte: Wer nur vidiert, sieht nur, was ihm vorgelegt ist oder
 * was er selbst vidiert hat.
 */
final class Uebersicht {
    private const ARTEN = ['facharzt' => 'Facharztbrief', 'krankenhaus' => 'Krankenhausbrief', 'pflegeheim' => 'Anfrage vom Pflegeheim', 'pflegedienst' => 'Schreiben vom Pflegedienst', 'labor' => 'Laborbericht', 'anfrage' => 'Anfrage von Kasse oder Amt'];

    /** Dokumente genau dieses Patienten (Nummer → Zeile), Dringendes und Neues zuerst; ist die KI beim Patienten nicht sicher, zählt es nicht. @return array<int, array> */
    public static function dokumente(array $patient): array {
        $s = Speicher::pdo()->prepare("SELECT id, quelle, art, kurz, status, arzt, arzt_name, dringend, wieder, eingang, vidiert_von, vidiert_name, vidiert_zeit, abgelegt, erledigt, erledigt_von,
            p_nummer, p_vorname, p_nachname, p_geb, p_stand, kern, mail_ordner, frist, frist_ki, beantwortet FROM dokumente WHERE status != 'papierkorb' AND (ltrim(p_nummer, '0') = ? OR p_geb = ?) ORDER BY dringend DESC, eingang DESC LIMIT 500");
        $s->execute([$patient['nummer'] ?: '-', $patient['geburtsdatum'] ?: '-']);
        $o = [];
        foreach ($s->fetchAll() as $d) {
            if (in_array('patient', Dokumente::unsicher($d), true) || !\PraxisherzKarte::passt($patient, ['nummer' => $d['p_nummer'], 'vorname' => $d['p_vorname'], 'nachname' => $d['p_nachname'], 'geburtsdatum' => $d['p_geb']])) continue;
            $o[(int)$d['id']] = $d;
        }
        return $o;
    }

    public static function daten(array $r, string $login, array $patient): array {
        $offen = $verlauf = [];
        $heute = date('Y-m-d');
        $wann = static fn(int $t): string => \PraxisherzKarte::wann($t);
        $meine = $r['eingang'] || $r['vidieren'] ? self::dokumente($patient) : [];
        foreach ($meine as $id => $d) {
            $mail = (int)$d['mail_ordner'] > 0;
            $st = (string)$d['status'];
            if ($d['art'] === 'werbung' || in_array($st, ['neu', 'lesen'], true)) continue;
            if (!$r['eingang'] && !($st === 'arzt' ? Vertretung::sieht($login, (string)$d['arzt']) : $d['vidiert_von'] === $login)) continue;
            // Eine E-Mail steht schon als Anliegen im Telefon; hier nur, wenn sie beim Arzt liegt, ärztlich gesehen oder in der Akte ist.
            if ($mail && $st !== 'arzt' && !(int)$d['vidiert_zeit'] && !(int)$d['abgelegt']) continue;
            $kurz = trim((string)$d['kurz']);
            $titel = $mail ? 'E-Mail' : (self::ARTEN[$d['art']] ?? 'Dokument') . ($kurz !== '' ? ' ' . mb_strimwidth($kurz, 0, 40, '…') : '');
            $gesehen = (int)$d['vidiert_zeit'] ? 'vidiert von ' . $d['vidiert_name'] : '';
            $link = dk_basis() . ($r['eingang'] ? '/?id=' : '/vidieren?id=') . $id;
            if ($st === 'erledigt' || (!$r['eingang'] && $st !== 'arzt')) {
                $akte = (int)$d['abgelegt'] > 0;
                // Ohne Recht auf den Posteingang lässt sich Erledigtes nicht öffnen: Zeile ohne Link
                $verlauf[] = \PraxisherzKarte::eintrag((int)$d['erledigt'] ?: ((int)$d['vidiert_zeit'] ?: (int)$d['eingang']), $titel, ['text' => $gesehen !== '' ? $gesehen : ((string)$d['erledigt_von'] !== '' ? 'erledigt von ' . $d['erledigt_von'] : ''),
                    'stand' => $akte ? 'in der Akte' : ($st === 'erledigt' ? 'erledigt' : 'vidiert'), 'stufe' => 'ok', 'symbol' => 'dokument', 'link' => $r['eingang'] ? $link : '', 'bereich' => 'Dokumente']);
                continue;
            }
            [$stand, $stufe] = match (true) {
                $st === 'arzt' => ['beim Arzt', 'info'],
                (string)$d['wieder'] > $heute => ['am ' . date('d.m.', (int)strtotime((string)$d['wieder'])), ''],
                $gesehen !== '' => ['vidiert', 'warn'],
                (string)$d['wieder'] !== '' => ['fällig', 'warn'],
                default => ['noch offen', ''],
            };
            if (Frist::laeuft($d)) { $stand = 'Frist ' . Frist::kurz((string)$d['frist']); $stufe = Frist::stufe((string)$d['frist']); }
            if ((int)$d['dringend'] && !(int)$d['vidiert_zeit']) { $stufe = 'err'; if ($stand === 'noch offen') $stand = 'dringend'; }
            $offen[] = \PraxisherzKarte::eintrag((int)$d['eingang'], $titel, ['text' => implode(' · ', array_filter([(Dokumente::QUELLEN[$d['quelle']] ?? 'Dokument') . ', ' . $wann((int)$d['eingang']), $st === 'arzt' ? ((string)$d['arzt_name'] !== '' ? 'bei ' . $d['arzt_name'] : '') : $gesehen])),
                'stand' => $stand, 'stufe' => $stufe, 'symbol' => 'dokument', 'link' => $link, 'bereich' => 'Dokumente']);
        }
        if ($meine) foreach (Dokumente::aufgabenOffen($login) as $a) {
            // Kollegen haben sie selbst geschrieben: mit Text, sonst wüsste niemand, was zu tun ist (wie im Telefon)
            if (!isset($meine[(int)$a['dokument']])) continue;
            $bis = max($a['faellig'], $a['bis']);
            $spaet = $bis !== '' && $bis < $heute;
            $offen[] = \PraxisherzKarte::eintrag((int)$meine[(int)$a['dokument']]['eingang'], mb_strimwidth((string)$a['text'], 0, 78, '…'), ['text' => 'Aufgabe zum Dokument' . ($a['fuer_name'] !== '' ? ' · für ' . $a['fuer_name'] : ''),
                'stand' => $spaet ? 'überfällig' : ($bis === $heute ? 'bis heute' : 'noch offen'), 'stufe' => $spaet || $bis === $heute ? 'warn' : '', 'symbol' => 'checkliste', 'link' => dk_basis() . ($r['eingang'] ? '/?id=' : '/vidieren?id=') . (int)$a['dokument'], 'bereich' => 'Dokumente']);
        }
        if ($r['fax']) foreach (self::post($patient) as $f) {
            $st = (string)$f['status'];
            $gesendet = $st === 'gesendet';
            $z = \PraxisherzKarte::eintrag((int)($gesendet ? $f['fertig'] : $f['erstellt']), ['fax' => 'Fax', 'kim' => 'KIM-Nachricht'][$f['weg']] ?? 'E-Mail an den Patienten', [
                'text' => $gesendet ? ((string)$f['von'] !== '' ? 'von ' . $f['von'] : '') : 'Ausgang, ' . $wann((int)$f['erstellt']) . ((string)$f['von'] !== '' ? ' · von ' . $f['von'] : ''),
                'stand' => ['gesendet' => 'gesendet', 'fehler' => 'nicht gesendet', 'wartet' => 'wird gesendet'][$st] ?? 'noch nicht gesendet', 'stufe' => ['gesendet' => 'ok', 'fehler' => 'err'][$st] ?? '', 'symbol' => 'senden',
                'link' => dk_basis() . '/ausgang?' . ($gesendet ? 'bereich=gesendet&' : '') . 'id=' . (int)$f['id'], 'bereich' => 'Dokumente']);
            if ($gesendet) $verlauf[] = $z; else $offen[] = $z;
        }
        usort($verlauf, static fn(array $a, array $b): int => $b['zeit'] <=> $a['zeit']);
        return ['offen' => $offen, 'verlauf' => $verlauf];
    }

    /** Ausgang mit eingetragenem Patienten (Spalte patient, JSON). @return list<array> */
    private static function post(array $patient): array {
        $s = Speicher::pdo()->prepare("SELECT id, status, weg, erstellt, fertig, von, patient FROM faxe WHERE id IN (SELECT rowid FROM faxe WHERE patient != '' AND (instr(patient, ?) OR instr(patient, ?)))
            AND status != 'abgebrochen' ORDER BY erstellt DESC LIMIT 200");
        $s->execute([$patient['nummer'] !== '' ? $patient['nummer'] . '"' : "\x01", $patient['geburtsdatum'] !== '' ? '"' . $patient['geburtsdatum'] . '"' : "\x01"]);
        return array_values(array_filter($s->fetchAll(), static fn(array $f): bool => \PraxisherzKarte::passt($patient, Patientenpost::patient($f))));
    }
}
