<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Antwort für die Patientenkarte der Basis (POST /dokumente/patient-karte, PraxisherzKarte): Dokumente dieses Patienten, die noch bearbeitet werden,
 * und fällige Aufgaben. Nur sichere Zuordnung (Patientennummer oder Name und Geburtsdatum); ist sich die KI beim Patienten nicht sicher, zählt das
 * Dokument nicht. Wer nur vidiert, sieht nur, was ihm vorgelegt ist.
 */
final class Karte {
    public static function zeilen(array $r, string $login, array $patient, string $vorgang): array {
        if (!$r['eingang'] && !$r['vidieren']) return [];
        $s = Speicher::pdo()->prepare("SELECT id, art, status, arzt, dringend, wieder, eingang, p_nummer, p_vorname, p_nachname, p_geb, p_stand, kern, mail_ordner FROM dokumente
            WHERE status != 'papierkorb' AND (p_nummer = ? OR (p_geb != '' AND p_geb = ?)) ORDER BY dringend DESC, eingang DESC LIMIT 200");
        $s->execute([$patient['nummer'] !== '' ? $patient['nummer'] : '-', $patient['geburtsdatum']]);
        $meine = [];
        foreach ($s->fetchAll() as $d) {
            if (in_array('patient', Dokumente::unsicher($d), true) || !\PraxisherzKarte::passt($patient, ['nummer' => $d['p_nummer'], 'vorname' => $d['p_vorname'], 'nachname' => $d['p_nachname'], 'geburtsdatum' => $d['p_geb']])) continue;
            $meine[(int)$d['id']] = $d;
        }
        if (!$meine) return [];
        $out = [];
        $heute = date('Y-m-d');
        foreach ($meine as $id => $d) {
            if ((string)$id === $vorgang || $d['art'] === 'werbung' || !in_array($d['status'], ['offen', 'vidiert', 'arzt'], true) || ($d['wieder'] > $heute && $d['status'] !== 'arzt')) continue;
            $darf = $r['eingang'] || ($d['status'] === 'arzt' && Vertretung::sieht($login, (string)$d['arzt']));
            // E-Mails im Eingang stehen schon als Anliegen im Telefon
            if (!$darf || ((int)$d['mail_ordner'] > 0 && $d['status'] !== 'arzt')) continue;
            $was = ['facharzt' => 'Facharztbrief', 'krankenhaus' => 'Krankenhausbrief', 'pflegeheim' => 'Anfrage vom Pflegeheim', 'pflegedienst' => 'Schreiben vom Pflegedienst', 'labor' => 'Laborbericht'][$d['art']] ?? 'Dokument';
            $out[] = \PraxisherzKarte::zeile($was . ($d['status'] === 'arzt' ? ' beim Arzt' : ' im Posteingang') . ', ' . \PraxisherzKarte::wann((int)$d['eingang']),
                dk_basis() . ($r['eingang'] ? '/?id=' : '/vidieren?id=') . $id, 'dokument', (int)$d['dringend'] ? 'err' : ($d['wieder'] === $heute ? 'warn' : ''),
                (['facharzt' => 'Brief', 'krankenhaus' => 'Brief', 'pflegeheim' => 'Pflegeheim', 'pflegedienst' => 'Pflegedienst', 'labor' => 'Labor'][$d['art']] ?? 'Dokument') . ($d['status'] === 'arzt' ? ' beim Arzt' : ' ' . \PraxisherzKarte::wannKurz((int)$d['eingang'])));
        }
        $auf = array_values(array_filter(Dokumente::aufgabenOffen($login), static fn(array $a): bool => isset($meine[(int)$a['dokument']]) && (string)$a['dokument'] !== $vorgang));
        foreach ($auf as $a) $out[] = \PraxisherzKarte::zeile('Aufgabe: ' . mb_strimwidth((string)$a['text'], 0, 60, '…'), dk_basis() . ($r['eingang'] ? '/?id=' : '/vidieren?id=') . (int)$a['dokument'],
            'checkliste', $a['faellig'] !== '' && $a['faellig'] < $heute ? 'err' : ($a['faellig'] === $heute ? 'warn' : ''), 'Aufgabe');
        usort($out, static fn(array $a, array $b): int => ($b['stufe'] === 'err') <=> ($a['stufe'] === 'err'));
        return $out;
    }
}
