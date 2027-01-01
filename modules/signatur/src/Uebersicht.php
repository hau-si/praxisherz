<?php
declare(strict_types=1);

namespace PraxisherzSignatur;

/**
 * Teil des Moduls an der Übersicht des Patienten (Praxis → Verzeichnis, PraxisherzKarte „uebersicht“): Dokumente zur Unterschrift mit Titel, Datum und
 * Stand – nie der Text oder die Antworten. Vorgänge werden nach ihrer Löschfrist (Vorgabe 30 Tage) gelöscht; danach bleibt nur, was die Einwilligungen ohnehin merken (Titel, Tag).
 */
final class Uebersicht {
    /** Vorgänge genau dieses Patienten, neueste zuerst; ohne Mitarbeiter-Erklärungen und „Daten prüfen“. @return list<array> */
    public static function vorgaenge(array $patient): array {
        $geb = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $patient['geburtsdatum'], $m) ? ["$m[3].$m[2].$m[1]", (int)$m[3] . '.' . (int)$m[2] . '.' . $m[1], $patient['geburtsdatum']] : ['-', '-', '-'];
        $s = Seite::pdo()->prepare("SELECT id, titel, quelle, nummer, vorname, nachname, patient, geburtsdatum, status, ablage, archiviert, erstellt, erstellt_von, unterschrieben FROM vorgaenge
            WHERE (ltrim(nummer, '0') = ? OR geburtsdatum IN (?, ?, ?)) AND quelle NOT IN ('personal', '" . Daten::ART . "') ORDER BY erstellt DESC, id DESC LIMIT 500");
        $s->execute([$patient['nummer'] ?: '-', ...$geb]);
        return array_values(array_filter($s->fetchAll(), static function (array $v) use ($patient): bool {
            $ganz = (string)$v['nachname'] === '';
            return \PraxisherzKarte::passt($patient, ['nummer' => (string)$v['nummer'], 'vorname' => $ganz ? '' : (string)$v['vorname'], 'nachname' => $ganz ? (string)$v['patient'] : (string)$v['nachname'], 'geburtsdatum' => (string)$v['geburtsdatum']]);
        }));
    }

    public static function daten(bool $darf, string $base, array $patient): array {
        if (!$darf) return ['offen' => [], 'verlauf' => []];
        $offen = $verlauf = $da = [];
        foreach (self::vorgaenge($patient) as $v) {
            $id = (int)$v['id'];
            $da[$id] = true;
            $wann = \PraxisherzKarte::wann((int)$v['erstellt']) . ((string)$v['erstellt_von'] !== '' ? ' · von ' . $v['erstellt_von'] : '');
            $mach = static fn(int $zeit, string $stand, string $stufe, string $text, string $link): array => \PraxisherzKarte::eintrag($zeit, (string)$v['titel'], ['text' => $text, 'stand' => $stand, 'stufe' => $stufe,
                'symbol' => 'unterschrift', 'link' => $link, 'bereich' => 'Unterschriften']);
            if (in_array($v['status'], ['wartet', 'am_pad', 'fehler'], true)) {
                if ((int)$v['archiviert']) continue;
                [$stand, $stufe] = ['wartet' => ['noch offen', ''], 'am_pad' => ['gerade am Pad', 'info'], 'fehler' => ['fehlgeschlagen', 'err']][$v['status']];
                // Die Startseite zeigt die letzten sieben Tage, ältere stehen in der Liste „Vorgänge“
                $offen[] = $mach((int)$v['erstellt'], $stand, $stufe, $wann, $base . ((int)$v['erstellt'] >= time() - 7 * 86400 ? '/#v-' . $id : '/vorgaenge'));
            } elseif (in_array($v['status'], ['unterschrieben', 'uebertragen'], true)) {
                $akte = $v['status'] === 'uebertragen' || $v['ablage'] === 'hand';
                $verlauf[] = $mach((int)$v['unterschrieben'] ?: (int)$v['erstellt'], $akte ? 'in der Akte' : 'unterschrieben', 'ok', $akte ? 'unterschrieben' : ($v['ablage'] === '' ? '' : 'noch nicht in der Akte'), $base . '/ansehen/' . $id);
            }
        }
        foreach (Karte::einwilligungen($patient) as $e) {
            if (isset($da[(int)$e['vorgang_id']])) continue;
            $verlauf[] = \PraxisherzKarte::eintrag((int)$e['unterschrieben'], (string)$e['titel'], ['stand' => (int)$e['widerrufen'] ? 'widerrufen' : 'unterschrieben', 'stufe' => (int)$e['widerrufen'] ? 'warn' : 'ok', 'symbol' => 'unterschrift', 'bereich' => 'Unterschriften']);
        }
        usort($verlauf, static fn(array $a, array $b): int => $b['zeit'] <=> $a['zeit']);
        return ['offen' => $offen, 'verlauf' => $verlauf];
    }
}
