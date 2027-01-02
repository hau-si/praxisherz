<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * „Antworten“ am Anliegen: ein Schreibfeld (.ph-antwort der Basis) mit den Wegen KIM, SMS und E-Mail. Gezeigt wird nur, was hinterlegt und eingerichtet ist. Jeder Weg
 * hat sein eigenes Formular mit seinen Regeln (smsTeil, mailTeil, kim); app.js nimmt den Text beim Wechsel mit. Ob und an wen es hinausgeht, entscheidet allein der Server.
 */
final class AntwortAnsicht extends Ansicht {
    public const WEGE = ['kim' => 'KIM', 'sms' => 'SMS', 'mail' => 'E-Mail'];
    private const ID = 'tf-schreiben';

    /** Der Knopf heißt überall gleich. $warten = erst zu sehen, wenn es einen Weg gibt (KIM-Adresse eben übernommen, app.js). */
    public static function knopf(bool $kraeftig, bool $auf, bool $warten = false): string {
        return '<button type="button" class="' . ($kraeftig ? 'primary' : 'secondary') . ' mit-icon" data-antwort-auf="' . self::ID . '" aria-controls="' . self::ID . '" aria-expanded="' . ($auf ? 'true' : 'false') . '"' . ($warten ? ' hidden' : '') . '>' . self::sym('sms') . 'Antworten</button>';
    }

    /** Standardweg aus dem Verzeichnis: der des festen Eintrags, von dem das Anliegen kam, sonst der des sicher zugeordneten Patienten. */
    public static function wunsch(?array $kontakt, ?array $patient, string $herkunft = ''): string {
        if ($kontakt !== null) return (string)($kontakt['antwortweg'] ?? '');
        if ($patient === null) return '';
        $e = isset($patient['antwortweg']) ? $patient : ((int)($patient['rid'] ?? 0) > 0 ? Verzeichnis::eintrag((int)$patient['rid']) : Verzeichnis::nachPatientennummer((string)($patient['nummer'] ?? '')));
        $w = (string)($e['antwortweg'] ?? '');
        // Ohne eigenen Weg gilt die Voreinstellung der Praxis; auf eine E-Mail bleibt E-Mail vorgewählt
        return $w !== '' || $herkunft === 'email' || !method_exists('PraxisherzPatienten', 'antwortVorgabe') ? $w : \PraxisherzPatienten::antwortVorgabe();
    }

    /** Eigene Reihenfolge des Telefons, der erste Weg ist vorgewählt: auf eine E-Mail per E-Mail, an eine Praxis oder ein Heim per KIM, sonst SMS. @return list<string> */
    public static function reihenfolge(string $herkunft, array $da): array {
        return array_values(array_intersect($herkunft === 'email' ? ['mail', 'kim', 'sms'] : ['kim', 'sms', 'mail'], $da));
    }

    /**
     * @param ?array $patient sicher zugeordneter Patient
     * @return array{hinweis:string, feld:string, wege:list<string>, telefon:bool, suche:string, kontakt:?array} hinweis = Stand der letzten SMS bzw. was fehlt; wege = [] heißt:
     *   noch kein Weg (dann gibt es höchstens das Feld für eine KIM-Adresse, die erst übernommen wird); telefon = Standardweg ist der Anruf; suche = Knopf ins KIM-Verzeichnis
     */
    public static function bauen(array $v, string $bereich, string $csrf, array $sms, bool $offen, bool $akteGeht, ?array $patient, bool $unbekannt, bool $auf): array {
        $quelle = (string)($v['daten']['quelle'] ?? '');
        $aus = ['hinweis' => '', 'feld' => '', 'wege' => [], 'telefon' => false, 'suche' => '', 'kontakt' => null];
        $kann = Kim::kann();
        $teile = [];
        if ($quelle === 'kim') $teile['kim'] = self::kim($v, $bereich, $csrf, $offen, null);
        elseif (!Vorgaenge::istSpam((string)$v['id'], $v['stand'])) {          // auf Spam wird nicht geantwortet
            $aus['kontakt'] = Vorgaenge::kontaktFest($v);
            $teil = self::smsTeil($v, $bereich, $csrf, $sms, $akteGeht, $patient);
            $ab = strpos($teil, '<section class="tf-weg');
            [$aus['hinweis'], $teile['sms']] = $ab === false ? [$teil, ''] : [substr($teil, 0, $ab), substr($teil, $ab)];
            if ($quelle === 'email') $teile['mail'] = self::mailTeil($v, $bereich, $csrf, $sms, $offen, $patient);
            $hatKim = ($aus['kontakt']['kim'] ?? '') !== '';
            // Ohne KIM-Adresse steht das Feld schon bereit, aber verborgen: Kommt sie aus dem KIM-Verzeichnis dazu (ph-kim-kontakt), füllt app.js es aus
            if ($kann['neu'] && ($aus['kontakt'] !== null || $unbekannt)) $teile[$hatKim ? 'kim' : 'kim-fehlt'] = self::kim($v, $bereich, $csrf, $offen, $hatKim ? $aus['kontakt'] : []);
        }
        $teile = array_filter($teile, 'strlen');
        // Der Hinweis „E-Mail-Adresse der Praxis fehlt“ steht nur da, wenn es sonst keinen Weg gibt
        if (isset($teile['mail']) && !str_contains($teile['mail'], '<form') && count($teile) > 1) unset($teile['mail']);
        $wunsch = self::wunsch($aus['kontakt'], $patient, $quelle);
        $aus['telefon'] = $wunsch === 'telefon';
        $aus['wege'] = self::reihenfolge($quelle, array_keys($teile));
        if ($aus['kontakt'] !== null && !isset($teile['kim']) && $quelle !== 'kim' && $kann['neu']) $aus['suche'] = '<button type="button" class="secondary mit-icon" data-kim-suche data-name="' . tf_h((string)$aus['kontakt']['name'])
            . '" data-rid="' . (int)$aus['kontakt']['rid'] . '" data-bid="' . (int)$aus['kontakt']['bid'] . '" hidden>' . self::sym('suche') . 'KIM-Adresse suchen</button>';
        if (!$teile) return $aus;
        $weg = self::entwurf($v, 'weg');
        if (!in_array($weg, $aus['wege'], true)) $weg = class_exists('PraxisherzPatienten') && method_exists('PraxisherzPatienten', 'antwortWeg') ? \PraxisherzPatienten::antwortWeg($aus['wege'], $wunsch) : ($aus['wege'][0] ?? '');
        $knoepfe = $felder = '';
        foreach (self::WEGE as $w => $name) {
            $fehlt = $w === 'kim' && isset($teile['kim-fehlt']);
            $teil = $teile[$w] ?? ($fehlt ? $teile['kim-fehlt'] : '');
            if ($teil === '') continue;
            $knoepfe .= '<button type="button" data-weg="' . $w . '" aria-pressed="' . ($w === $weg ? 'true' : 'false') . '"' . ($fehlt ? ' hidden' : '') . '>' . $name . '</button>';
            $felder .= (string)preg_replace('/^<section /', '<section data-weg-teil="' . $w . '"' . ($w === $weg ? '' : ' hidden') . ($fehlt ? ' data-tf-kim-fehlt' : '') . ' ', $teil);
        }
        $aus['feld'] = '<section class="ph-antwort tf-schreiben" id="' . self::ID . '" aria-label="Antworten"' . ($auf ? '' : ' hidden') . '><header><h3>Antworten</h3><button type="button" class="ph-aw-zu">✕ schließen</button></header>'
            . '<div class="ph-aw-wege" role="group" aria-label="Weg">' . $knoepfe . '</div>' . $felder . ($aus['wege'] && $aus['suche'] !== '' ? '<div class="tf-kim-suche">' . $aus['suche'] . '</div>' : '') . '</section>';
        return $aus;
    }

    /**
     * Nachricht per KIM. $an = null: Antwort auf eine KIM-Nachricht, Empfänger und Betreff stehen fest. Sonst der feste Eintrag mit seiner Adresse ([] = füllt app.js, sobald
     * sie aus dem KIM-Verzeichnis übernommen ist). '' = Senden per KIM ist nicht eingerichtet (der Weg steht dann unter der Nachricht).
     */
    private static function kim(array $v, string $bereich, string $csrf, bool $offen, ?array $an): string {
        $kann = Kim::kann();
        if (!$kann['senden'] || ($an === null && self::kimVon($v['daten']) === '')) return '';
        $h = 'tf_h';
        $k = tf_modul();
        $id = (string)$v['id'];
        $entwurf = self::entwurf($v, 'weg') === 'kim';
        // Ein abgelehntes Formular behält seine Nummer und damit seine Anhänge; ein zurückgenommenes schickt nie wieder, seine Anhänge ziehen ins neue um
        $alt = $entwurf ? self::entwurf($v, 'auftrag') : '';
        $verbraucht = in_array($alt, array_column(Kim::auftraege($v['stand']), 'job'), true) || ($alt !== '' && Sms::schonZurueck($k, $alt, $id) !== null);
        $job = Kim::auftragsnummer($alt) && !$verbraucht ? $alt : bin2hex(random_bytes(16));
        $pdfs = $alt === $job ? KimAnhang::liste($k, $job, $id) : ($alt !== '' ? KimAnhang::umziehen($k, $alt, $job, $id) : []);
        $betreff = self::wert($v['daten']['betreff'] ?? '');
        $signatur = trim(Antworttexte::signatur());
        $neu = $an !== null;
        $o = '<section class="tf-weg tf-mail tf-kim" aria-label="KIM"><form method="post" action="' . $h(tf_basis()) . '/?bereich=' . $h($bereich) . '&amp;id=' . $h($id) . '" class="tf-form">'
            . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">' . self::naechstesFeld() . '<input type="hidden" name="aktion" value="vorgang-kim"><input type="hidden" name="id" value="' . $h($id) . '"><input type="hidden" name="weg" value="kim">'
            . '<input type="hidden" name="auftrag" value="' . $job . '"><input type="hidden" name="stand" value="' . count(Kim::antworten($v['stand'])) . '">';
        if ($neu) {
            $o .= '<input type="hidden" name="kim_an" value="' . $h((string)($an['kim'] ?? '')) . '"><input type="hidden" name="kim_rid" value="' . (int)($an['rid'] ?? 0) . '">'
                . '<div class="ph-aw-an"><strong data-tf-kim-name>' . $h((string)($an['name'] ?? '')) . '</strong><small><span data-tf-kim-adr>' . $h((string)($an['kim'] ?? '')) . '</span>, KIM-Adresse aus dem Verzeichnis</small></div>'
                . '<label class="tf-kim-betreff">Betreff<input name="betreff" value="' . $h(($entwurf ? self::entwurf($v, 'betreff') : '') ?: Kim::BETREFF) . '" maxlength="' . Kim::BETREFF_MAX . '" required></label><small class="muted">Bitte keine Namen oder Befunde in den Betreff.</small>';
        } else {
            $name = self::wert($v['daten']['absender'] ?? '');
            $adr = self::wert($v['daten']['kim'] ?? '');
            $o .= '<div class="ph-aw-an"><strong>' . $h($name !== '' ? $name : $adr) . '</strong>' . ($name !== '' && $adr !== '' && strcasecmp($name, $adr) !== 0 ? '<small>' . $h($adr) . '</small>' : '') . '</div>';
        }
        return $o . '<textarea name="text" rows="10" maxlength="' . Kim::TEXT_MAX . '" required aria-label="Text der ' . ($neu ? 'KIM-Nachricht' : 'Antwort per KIM') . '">' . $h(self::entwurf($v, 'text')) . '</textarea>'
            . ($signatur !== '' ? '<div class="tf-mail-sig">' . nl2br($h($signatur)) . '<br>' . self::texteLink('Signatur ändern', 'signatur') . '</div>' : '')
            . ($kann['anhaenge'] > 0 ? self::anhaenge($id, $job, $pdfs, $kann) : '')
            . ($offen ? self::haken('erledigt', 'Danach als erledigt markieren', true, '') : '')
            . '<button class="primary mit-icon" type="submit" data-tf-senden>' . self::sym('senden') . '<span data-senden-text>' . ($offen ? 'Per KIM senden und erledigt' : 'Per KIM senden') . '</span></button>'
            . '<small class="muted">Geht verschlüsselt an ' . ($neu ? 'diesen Empfänger.' : 'den Absender dieser Nachricht.') . self::hilfe('Absender ist die KIM-Adresse der Praxis. ' . ($neu ? 'Die Adresse des Empfängers steht im Verzeichnis und lässt sich nur dort ändern.'
                : 'Empfänger und Betreff (' . ($betreff !== '' ? '„Re: …“' : '„Re:“') . ') stehen fest.') . ' Der Text steht danach unter „Bearbeitung“.') . '</small></form></section>';
    }

    /** PDFs zur KIM-Nachricht: Liste mit ✕ und „+ PDF anhängen“; hochgeladen wird sofort (app.js), das Feld „anhaenge“ nennt, was gerade zu sehen ist. */
    private static function anhaenge(string $id, string $job, array $pdfs, array $kann): string {
        $o = '';
        foreach ($pdfs as $x) $o .= '<li data-nr="' . tf_h($x['nr']) . '">' . tf_h($x['name']) . '<button type="button" aria-label="' . tf_h($x['name']) . ' entfernen">✕</button></li>';
        return '<div class="tf-pdf" data-tf-pdf data-ziel="' . tf_h(tf_basis()) . '/kim-anhang?auftrag=' . $job . '&amp;id=' . tf_h($id) . '" data-zahl="' . $kann['anhaenge'] . '" data-max="' . min(KimAnhang::DATEI_MAX, $kann['anhang_max']) . '">'
            . '<input type="hidden" name="anhaenge" value="' . tf_h(KimAnhang::marken($pdfs)) . '" data-tf-pdf-marken><ul class="ph-aw-anhang" aria-label="Angehängte PDFs">' . $o . '<li class="tf-pdf-dazu"><button type="button" class="small secondary">+ PDF anhängen</button></li></ul>'
            . '<input type="file" accept="application/pdf,.pdf" multiple hidden aria-label="PDF auswählen"><p class="error" hidden></p></div>';
    }

    /** „Als Kontakt anlegen“: Der Anrufer oder Absender steht weder als Patient noch als fester Eintrag im Verzeichnis. Den Dialog zeigt die Basis nur, wenn die Suche eingerichtet ist. */
    public static function anlegen(array $v): string {
        $w = static fn(string $f): string => self::wert($v['daten'][$f] ?? '');
        $kim = ($v['daten']['quelle'] ?? '') === 'kim';
        $tel = $kim ? '' : (Anrufe::nummerNormal($w('telefon')) ?? Anrufe::nummerNormal($w('id')) ?? '');
        $felder = array_filter(['telefon' => $tel, 'email' => ($v['daten']['quelle'] ?? '') === 'email' ? $w('email') : '', 'kim' => $kim ? $w('kim') : '', 'name' => $kim ? $w('absender') : ''], 'strlen');
        if (!array_diff_key($felder, ['name' => 1])) return '';
        $o = '<button type="button" class="link tf-kontakt-neu" data-kim-suche';
        foreach ($felder as $f => $x) $o .= ' data-' . $f . '="' . tf_h($x) . '"';
        return $o . ' title="Praxis, Heim oder Klinik im KIM-Verzeichnis suchen und ins Verzeichnis übernehmen" hidden>Als Kontakt anlegen</button>';
    }
}
