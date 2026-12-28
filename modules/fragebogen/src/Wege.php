<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Ein Bogen für mehrere Fälle (Wahl des Nutzers 22.12.2026): Versicherung gesetzlich oder privat, dazu der Zusatz „Vertretung“, der zu beiden passt.
 * Je Baustein steht unter „nur“, für wen er gilt (versicherung = [gesetzlich] oder [privat], vertretung = ja | nein; fehlt = immer). Beim Schicken entscheidet
 * der Praxisserver (Boegen::fuerPatient). Nur bei „Patient fragen“ stellt der Bogen zuerst die Frage nach der Versicherung; die Bausteine hängen dann an der
 * Antwort – als „wenn“ oder, wenn sie schon eine eigene Bedingung haben, als zweite Bedingung „und“ (formular.js rechnet gleich).
 */
final class Wege {
    public const VERSICHERUNG = ['gesetzlich' => 'Gesetzlich', 'privat' => 'Privat'];
    /** Der Patient beantwortet die Frage nach der Versicherung selbst. */
    public const FRAGEN = 'fragen';
    /** Titel und Einleitung je Fall (Feld „faelle“ des Bogens). Vertretung privat ohne eigene Angaben: wie Vertretung. */
    public const FAELLE = ['gesetzlich' => 'Gesetzlich', 'privat' => 'Privat', 'vertretung' => 'Vertretung', 'vertretungprivat' => 'Vertretung und Privat'];
    /** Kennung der Frage nach der Versicherung (Feld „versfrage“ kennzeichnet sie; die Kennung weicht aus, wenn der Bogen sie schon benutzt). */
    public const FRAGE_ID = 'versfrage';
    private const TEXTE = ['de' => ['Wie sind Sie versichert?', 'Gesetzlich', 'Privat oder Selbstzahler'],
        'en' => ['What kind of health insurance do you have?', 'Statutory (public) insurance', 'Private insurance or self-paying'],
        'tr' => ['Sağlık sigortanız nasıl?', 'Yasal (kamu) sağlık sigortası', 'Özel sigorta veya kendim ödüyorum'],
        'ar' => ['ما نوع تأمينك الصحي؟', 'تأمين صحي حكومي', 'تأمين خاص أو على نفقتي الخاصة'],
        'ru' => ['Как Вы застрахованы?', 'Государственная медицинская страховка', 'Частная страховка или оплата самостоятельно'],
        'uk' => ['Як Ви застраховані?', 'Державне медичне страхування', 'Приватне страхування або самостійна оплата'],
        'pl' => ['Jak jest Pani ubezpieczona / Pan ubezpieczony?', 'Ubezpieczenie ustawowe', 'Ubezpieczenie prywatne lub płatność własna'],
        'ro' => ['Ce fel de asigurare de sănătate aveți?', 'Asigurare publică', 'Asigurare privată sau plătesc singur'],
        'fr' => ['Comment êtes-vous assuré(e) ?', 'Assurance maladie publique', 'Assurance privée ou paiement direct'],
        'it' => ['Che tipo di assicurazione sanitaria ha?', 'Assicurazione pubblica', 'Assicurazione privata o pagamento in proprio'],
        'es' => ['¿Qué tipo de seguro médico tiene?', 'Seguro público', 'Seguro privado o pago por cuenta propia']];

    // ---- Vorlage --------------------------------------------------------------------------------------------------------------

    /** Feld „nur“ um Versicherung und Vertretung ergänzen (Boegen::pruefen); beide Versicherungen oder keine = keine Einschränkung. */
    public static function nur(array $nur): array {
        $v = array_values(array_intersect(array_keys(self::VERSICHERUNG), array_map('strval', is_array($nur['versicherung'] ?? null) ? $nur['versicherung'] : [])));
        return (count($v) === 1 ? ['versicherung' => $v] : []) + (in_array($nur['vertretung'] ?? '', ['ja', 'nein'], true) ? ['vertretung' => $nur['vertretung']] : []);
    }

    /** Titel und Einleitung je Fall prüfen; leere Angaben fallen weg (dann gilt die des Bogens). */
    public static function faelle(mixed $roh): array {
        $o = [];
        foreach (array_keys(self::FAELLE) as $f) {
            $x = array_filter(['titel' => Boegen::text($roh[$f]['titel'] ?? '', 80), 'einleitung' => Boegen::text($roh[$f]['einleitung'] ?? '', 3000, true)], static fn($t) => $t !== '');
            if ($x) $o[$f] = $x;
        }
        return $o;
    }

    /** Was beim Schicken zu wählen ist. Ein Bogen, der nur für Private oder nur für gesetzlich Versicherte ist, hat die Versicherung schon. */
    public static function wahl(array $daten): array {
        $v = $x = false;
        foreach ($daten['bausteine'] ?? [] as $b) { $v = $v || isset($b['nur']['versicherung']); $x = $x || isset($b['nur']['vertretung']); }
        $f = $daten['faelle'] ?? [];
        return ['versicherung' => ($daten['versicherung'] ?? '') === '' && ($v || isset($f['gesetzlich']) || isset($f['privat']) || isset($f['vertretungprivat'])),
            'vertretung' => $x || isset($f['vertretung']) || isset($f['vertretungprivat'])];
    }

    /** Geprüfte Wahl für diesen Bogen: versicherung gesetzlich|privat|fragen|'' (hier ohne Bedeutung) und vertretung. */
    public static function pruefen(array $daten, mixed $roh, string $vorgabe = self::FRAGEN): array {
        $w = self::wahl($daten);
        $v = (string)($roh['versicherung'] ?? '');
        if (!isset(self::VERSICHERUNG[$v]) && $v !== self::FRAGEN) $v = $vorgabe;
        return ['versicherung' => $w['versicherung'] ? $v : (isset(self::VERSICHERUNG[$daten['versicherung'] ?? '']) ? $daten['versicherung'] : ''), 'vertretung' => $w['vertretung'] && !empty($roh['vertretung'])];
    }

    /** Wortlaut für Ansicht und Liste, z. B. „Privat · Vertretung“. */
    public static function text(array $weg): string {
        $v = (string)($weg['versicherung'] ?? '');
        return implode(' · ', array_filter([$v === self::FRAGEN ? 'Patient wird nach der Versicherung gefragt' : (self::VERSICHERUNG[$v] ?? ''), !empty($weg['vertretung']) ? 'Vertretung' : '']));
    }

    /**
     * Geschützte Fragen („immer bei Privat“), die nicht jeder Privatpatient bekäme – mit oder ohne Vertretung, wegen Alter, Geschlecht oder einer Bedingung, auch weil die
     * Frage davor fehlt. Eine Folgefrage zu einer selbst geschützten Frage (z. B. die Unterschrift nach „Ja“) ist keine Lücke. Gleiche Regel: schutzFehlt in editor.js.
     * @return list<string> Fragen
     */
    public static function luecken(array $daten): array {
        $o = [];
        if (($daten['versicherung'] ?? '') === 'gesetzlich') return [];
        foreach ([false, true] as $x) {
            $da = array_column(Boegen::fuerPatient($daten, '', null, ['versicherung' => 'privat', 'vertretung' => $x])['bausteine'], 'id');
            foreach ($daten['bausteine'] ?? [] as $b) if (($b['immer_privat'] ?? false) && !in_array($b['id'], $da, true)) $o[$b['id']] = $b['frage'];
        }
        $alle = array_column($daten['bausteine'] ?? [], null, 'id');
        foreach ($alle as $id => $b) {
            if (!($b['immer_privat'] ?? false)) continue;
            for ($x = $b, $n = 0; $x && $n < 80; $x = $alle[$x['wenn']['id'] ?? ''] ?? null, $n++) {
                if (array_intersect_key($x['nur'] ?? [], ['geschlecht' => 1, 'alter_min' => 1, 'alter_max' => 1]) || !($x['immer_privat'] ?? false)) { $o[$id] = $b['frage']; break; }
            }
        }
        return array_values($o);
    }

    /** Zahl der Fragen je Wahl für die Zeile beim Schicken: Schlüssel „<versicherung>|<0 oder 1>“. */
    public static function zahlen(array $daten): array {
        $w = self::wahl($daten);
        $o = [];
        foreach ($w['versicherung'] ? [...array_keys(self::VERSICHERUNG), self::FRAGEN] : [(string)($daten['versicherung'] ?? '')] as $v) foreach ($w['vertretung'] ? [0, 1] : [0] as $x) {
            $o[$v . '|' . $x] = count(array_filter(Boegen::fuerPatient($daten, '', null, ['versicherung' => $v, 'vertretung' => (bool)$x])['bausteine'], static fn($b) => !in_array($b['typ'], ['info', 'ergebnis'], true)));
        }
        return $o;
    }

    // ---- Beim Schicken ----------------------------------------------------------------------------------------------------------

    /** Passt der Baustein zur Wahl? „Patient fragen“ schließt nach der Versicherung nichts aus. */
    public static function passt(array $nur, array $weg): bool {
        $v = (string)($weg['versicherung'] ?? '');
        if (isset($nur['versicherung']) && isset(self::VERSICHERUNG[$v]) && !in_array($v, $nur['versicherung'], true)) return false;
        return !isset($nur['vertretung']) || ($nur['vertretung'] === 'ja') === !empty($weg['vertretung']);
    }

    /** Titel, Einleitung und – bei „Patient fragen“ – die Frage nach der Versicherung einsetzen (nach der Auswahl der Bausteine). */
    public static function anwenden(array $bogen, array $weg): array {
        $v = (string)($weg['versicherung'] ?? '');
        $faelle = !empty($weg['vertretung']) ? ($v === 'privat' ? ['vertretungprivat', 'vertretung'] : ['vertretung']) : (isset(self::VERSICHERUNG[$v]) ? [$v] : []);
        foreach (['titel', 'einleitung'] as $feld) {
            foreach ($faelle as $f) {
                if (!isset($bogen['faelle'][$f][$feld])) continue;
                $bogen[$feld] = $bogen['faelle'][$f][$feld];
                foreach ($bogen['sprachen'] ?? [] as $code => $sp) if (($t = (string)($sp['faelle'][$f][$feld] ?? '')) !== '') $bogen['sprachen'][$code][$feld] = $t;
                break;
            }
        }
        unset($bogen['faelle']);
        foreach (array_keys($bogen['sprachen'] ?? []) as $code) unset($bogen['sprachen'][$code]['faelle']);
        if ($v !== '' || !empty($weg['vertretung'])) $bogen['weg'] = ['versicherung' => $v, 'vertretung' => !empty($weg['vertretung'])];
        return $v === self::FRAGEN ? self::fragen($bogen) : $bogen;
    }

    private static function fragen(array $bogen): array {
        $id = self::FRAGE_ID;
        $da = array_column($bogen['bausteine'], 'id');
        for ($i = 2; in_array($id, $da, true); $i++) $id = self::FRAGE_ID . $i;
        foreach ($bogen['bausteine'] as &$b) {
            if (!isset($b['nur']['versicherung']) || $b['typ'] === 'ergebnis') continue;
            $b[isset($b['wenn']) ? 'und' : 'wenn'] = ['id' => $id, 'wert' => $b['nur']['versicherung'][0] === 'privat' ? 1 : 0];
        }
        unset($b);
        array_unshift($bogen['bausteine'], ['id' => $id, 'typ' => 'auswahl', 'frage' => self::TEXTE['de'][0], 'pflicht' => true, 'kurz' => 'Versicherung', 'akte' => true,
            'optionen' => [['text' => self::TEXTE['de'][1], 'punkte' => 0], ['text' => self::TEXTE['de'][2], 'punkte' => 0]], 'versfrage' => true]);
        foreach (array_keys($bogen['sprachen'] ?? []) as $code) if (isset(self::TEXTE[$code])) $bogen['sprachen'][$code]['bausteine'][$id] = ['frage' => self::TEXTE[$code][0], 'optionen' => array_slice(self::TEXTE[$code], 1)];
        return $bogen;
    }

    // ---- Nach dem Ausfüllen -------------------------------------------------------------------------------------------------------

    /** Versicherung des ausgefüllten Bogens fürs Verzeichnis: die Wahl der Praxis oder die Antwort des Patienten ('' = unbekannt). */
    public static function versicherung(array $bogen, array $antworten): string {
        foreach ($bogen['bausteine'] ?? [] as $b) if ($b['versfrage'] ?? false) return match ($antworten[$b['id']] ?? null) { 0 => 'gesetzlich', 1 => 'privat', default => '' };
        $v = (string)($bogen['versicherung'] ?? '');
        return isset(self::VERSICHERUNG[$v]) ? $v : '';
    }
}
