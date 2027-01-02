<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Ein Knopf „Antworten“ am Dokument für alle Wege zurück zum Absender: KIM, Fax, E-Mail, Anrufen. Gezeigt wird nur, was hinterlegt und eingerichtet ist. Vorgewählt ist
 * der Standardweg aus dem Verzeichnis, sonst der Weg, auf dem das Dokument kam (E-Mail), sonst KIM vor Fax. Ist es das Fax, führt der Klick wie immer gleich zum
 * Schreiben auf dem Fax (AntwortAnsicht::seite) mit der Auswahl darüber; alle anderen Wege öffnen das Schreibfeld (.ph-antwort der Basis) neben dem Dokument.
 * Bedienung: schreiben.js. Was geht, prüft der Server beim Senden noch einmal (KimAustausch::antworten, MailAntwort::senden, Antwort::senden).
 */
final class AntwortFeld extends Ansicht {
    public const FELD = 'dk-antwortfeld';
    public const NAMEN = ['kim' => 'KIM', 'fax' => 'Fax', 'mail' => 'E-Mail', 'telefon' => 'Anrufen'];
    public const MELDUNGEN = ['mail-antwort' => 'Die Antwort geht gleich per E-Mail hinaus. Das Ergebnis steht hier am Dokument.', 'mail-antwort-zurueck' => 'Die Antwort wurde nicht gesendet.', 'mail-antwort-weg' => 'Die Meldung ist weg.'];

    /** Fester Eintrag des Absenders mit allen Wegen zurück, nur über Faxnummer oder Adresse, nie über den Namen im Brief; null = unbekannt oder mehrdeutig. */
    public static function kontakt(array $d): ?array {
        $wert = match ((string)$d['quelle']) { 'fax' => Faxen::nummer((string)$d['herkunft']), 'kim', 'email' => Faxen::adresse((string)$d['herkunft']), default => '' };
        if ($wert === '') return null;
        if (!Faxen::$wege) { dk_modul(); return method_exists('PraxisherzPatienten', 'antwortKontakt') ? \PraxisherzPatienten::antwortKontakt($d['quelle'] === 'fax' ? Faxen::anzeige($wert) : $wert) : null; }
        // Nur in Tests: dasselbe aus den ersetzten Wegen
        $alle = Faxen::zentralWege() ?? [];
        $passt = static fn(array $w): bool => $d['quelle'] === 'fax' ? Faxen::nummer((string)($w['fax'] ?? '')) === $wert : in_array($wert, [mb_strtolower((string)($w['email'] ?? '')), mb_strtolower((string)($w['kim'] ?? ''))], true);
        $e = Faxen::eindeutig(array_filter($alle, $passt));
        if (!$e) return null;
        $o = ['rid' => $e['rid'], 'bid' => $e['bid'], 'name' => $e['name'], 'antwortweg' => ''];
        foreach (['telefon', 'fax', 'email', 'kim'] as $f) {
            $o[$f] = '';
            foreach ($alle as $w) if ((int)$w['rid'] === $e['rid'] && ((int)$w['bid'] === $e['bid'] || ((int)($w['pos'] ?? 0) === 0 && $o[$f] === '')) && ($w[$f] ?? '') !== '') $o[$f] = (string)$w[$f];
        }
        foreach ($alle as $w) if ((int)$w['rid'] === $e['rid']) $o['antwortweg'] = (string)($w['antwortweg'] ?? '');
        return $o;
    }

    /** Wer schriftlich antworten darf: Recht „fax“; was beim Arzt liegt, beantwortet nur, wer es dort ansehen darf. */
    public static function erlaubt(array $d): bool {
        return self::$r['fax'] && (self::$r['eingang'] || self::$r['vidieren']) && in_array($d['status'], ['lesen', 'offen', 'vidiert', 'arzt', 'erledigt'], true) && ($d['status'] !== 'arzt' || self::vidierbar($d));
    }

    private static function unterwegs(int $id): bool {
        foreach (KimAustausch::liste($id) as $a) if (in_array($a['stand'], ['wartet', 'sendet'], true)) return true;
        foreach (MailAntwort::liste($id) as $a) if ($a['stand'] === 'wartet') return true;
        foreach (Faxen::zumDokument($id) as $f) if ($f['antwort'] !== '' && $f['status'] === 'wartet') return true;
        return false;
    }

    /**
     * Wege zurück zum Absender. null = an diesem Dokument gibt es kein „Antworten“.
     * @return array{wege:array<string,mixed>,wahl:string,kontakt:?array,einrichten:bool,suche:bool}|null
     */
    public static function zu(array $d, \PraxisherzModul $k): ?array {
        if (!in_array($d['quelle'], ['fax', 'kim', 'email'], true) || !self::erlaubt($d) || self::unterwegs((int)$d['id'])) return null;
        $kontakt = self::kontakt($d);
        $wege = [];
        $q = KimAustausch::antwortbar($d);
        $bereit = Kim::bereit();
        if ($q && $bereit) $wege['kim'] = $q;
        if (Faxen::bereit() && Antwort::moeglich($d)) $wege['fax'] = true;
        if (!empty($k->nachrichtenBereit()['mail']) && ($m = MailAntwort::an($d, $kontakt))) $wege['mail'] = $m;
        // Fax ohne Modul Telefon: Der Antwortmodus sagt, was fehlt
        if (!$wege && $d['quelle'] === 'fax' && Antwort::moeglich($d)) $wege['fax'] = true;
        if (!$wege && !$q) return null;
        $tel = Faxen::nummer((string)($kontakt['telefon'] ?? ''));
        if ($wege && $tel !== '' && self::$r['eingang'] && isset($k->menue()['apps']['/telefon/'])) $wege['telefon'] = ['nummer' => $tel, 'name' => (string)$kontakt['name']];
        $eigene = array_values(array_intersect($d['quelle'] === 'email' ? ['mail', 'kim', 'fax', 'telefon'] : ['kim', 'fax', 'mail', 'telefon'], array_keys($wege)));
        $wunsch = (string)($kontakt['antwortweg'] ?? '');
        return ['wege' => $wege, 'wahl' => in_array($wunsch, $eigene, true) ? $wunsch : (string)($eigene[0] ?? ''), 'kontakt' => $kontakt, 'einrichten' => $q !== null && !$bereit,
            'suche' => $bereit && $kontakt !== null && Kim::adresse((string)$kontakt['kim']) === '' && !$q];
    }

    /** Der Knopf in der Knopfzeile ('' = keiner). $wunsch = Weg aus der Adresse (?antwort=): dann steht das Schreibfeld auch da, wenn sonst das Fax vorgewählt ist. */
    public static function knopf(array $d, \PraxisherzModul $k): string {
        $a = self::zu($d, $k);
        if (!$a) return '';
        if ($a['wahl'] === 'fax' && self::offen($a) === '')
            return '<a class="button secondary mit-icon" data-dk-antworten href="' . dk_h(self::hier($d, '1')) . '" title="Text direkt auf das Fax schreiben und zurückfaxen">' . self::ico('bearbeiten') . 'Antworten</a>';
        return '<button type="button" class="button secondary mit-icon" data-antwort-auf="' . self::FELD . '" aria-expanded="' . (self::offen($a) !== '' ? 'true' : 'false') . '" title="Dem Absender antworten">' . self::ico('bearbeiten') . 'Antworten</button>';
    }

    /** Weg, mit dem das Feld beim Laden schon offen ist ('' = geschlossen). */
    private static function offen(array $a): string { return self::$antwortWeg !== 'fax' && isset($a['wege'][self::$antwortWeg]) ? self::$antwortWeg : ''; }

    /** Adresse dieses Dokuments in der jetzigen Liste; $antwort: '' | '1' (auf das Fax schreiben) | kim | mail | telefon. */
    public static function hier(array $d, string $antwort): string {
        $z = (string)preg_replace('/(?<=[?&])antwort=[a-z0-9]*(&|$)/', '', self::$zurueck);
        $z = rtrim($z, '?&');
        if (!preg_match('/[?&]id=/', $z)) $z .= (str_contains($z, '?') ? '&' : '?') . 'id=' . (int)$d['id'];
        return $z . ($antwort !== '' ? '&antwort=' . $antwort : '');
    }

    /** Auswahl der Wege. $ziel: Diese Knöpfe führen auf eine andere Seite (zum Fax bzw. vom Fax weg); schreiben.js nimmt den Text mit. */
    private static function leiste(array $d, array $a, string $wahl, bool $fax): string {
        $o = '<div class="ph-aw-wege" role="group" aria-label="Weg">';
        foreach (self::NAMEN as $w => $name) if (isset($a['wege'][$w])) $o .= '<button type="button" data-weg="' . $w . '" aria-pressed="' . ($w === $wahl ? 'true' : 'false') . '"'
            . ($fax !== ($w === 'fax') ? ' data-dk-wegziel="' . dk_h(self::hier($d, $w === 'fax' ? '1' : $w)) . '"' : '') . '>' . $name . '</button>';
        return $o . '</div>' . self::suche($d, $a) . ($a['einrichten'] ? self::einrichten($d) : '');
    }

    /** Auswahl über dem Schreiben auf dem Fax. */
    public static function faxLeiste(array $d, \PraxisherzModul $k): string {
        $a = self::zu($d, $k);
        return $a && isset($a['wege']['fax']) ? '<div class="dk-faxwege" data-dk-faxwege="' . (int)$d['id'] . '">' . self::leiste($d, $a, 'fax', true) . '</div>' : '';
    }

    private static function einrichten(array $d): string {
        $fach = current(array_filter(Post::alle(), static fn(array $p): bool => $p['art'] === 'kim'));
        return '<p class="dk-klein">Senden per KIM ist noch nicht eingerichtet: Es fehlen der SMTP-Port des KIM-Clientmoduls und der Mailserver des Anbieters. <a class="ziel" href="' . dk_h(Post::basisLink('kim', (string)($fach['id'] ?? ''))) . '">Einrichtung → Verbindungen → KIM</a></p>';
    }

    /** Absender steht im Verzeichnis, aber ohne KIM-Adresse: im KIM-Verzeichnis suchen (Dialog der Basis, Praxisherz zeigt den Knopf nur, wenn das geht). */
    private static function suche(array $d, array $a): string {
        if (!$a['suche']) return '';
        return '<p class="dk-kimsuche" data-dk-kimziel="' . dk_h(self::hier($d, 'kim')) . '">' . self::sucheKnopf('KIM-Adresse suchen', ['name' => $a['kontakt']['name'], 'rid' => $a['kontakt']['rid'], 'bid' => $a['kontakt']['bid']]) . '</p>';
    }

    /** @param array<string,string|int> $angaben data-… für den Dialog */
    public static function sucheKnopf(string $text, array $angaben): string {
        $o = '<button type="button" class="button secondary small mit-icon" data-kim-suche';
        foreach ($angaben as $n => $w) if ((string)$w !== '' && $w !== 0) $o .= ' data-' . $n . '="' . dk_h((string)$w) . '"';
        return $o . ' hidden>' . self::ico('suche') . dk_h($text) . '</button>';
    }

    /**
     * Anhänge als Schilder mit „✕“ und „PDF anhängen“ (mehrere, auch durch Ziehen). $fest = was der Vorgang selbst mitbringt: {name, groesse, feld}; feld = Name des
     * Schalters, mit dem es abwählbar ist ('' = immer dabei). @param list<array> $da schon angehängt (KimAnhang::liste)
     */
    public static function anhaenge(array $da = [], ?array $fest = null): string {
        $schild = static fn(string $name, string $innen, string $attr = ''): string => '<li' . $attr . '>' . $innen . '<span>' . dk_h($name) . '</span><button type="button" data-dk-anhangweg title="Nicht mitschicken" aria-label="' . dk_h($name) . ' nicht mitschicken">✕</button></li>';
        $o = '<input type="hidden" name="anhaenge" value="1"><ul class="ph-aw-anhang" data-dk-anhaenge="' . dk_h(self::u('/kim/anhang')) . '" data-max="' . Kim::PDF_MAX . '" data-zahl="' . KimAnhang::ZAHL . '">';
        if ($fest && $fest['feld'] !== '') $o .= $schild($fest['name'], '<input type="hidden" name="' . $fest['feld'] . '" value="1">', ' data-dk-anhangfest data-groesse="' . (int)$fest['groesse'] . '"');
        elseif ($fest) $o .= '<li data-groesse="' . (int)$fest['groesse'] . '"><span>' . dk_h($fest['name']) . '</span></li>';
        foreach ($da as $a) $o .= $schild((string)$a['name'], '<input type="hidden" name="anhang[]" value="' . dk_h((string)$a['kennung']) . '">', ' data-groesse="' . (int)$a['groesse'] . '"');
        return $o . '<li class="dk-anhangneu"><label class="button secondary small mit-icon">' . self::ico('plus') . 'PDF anhängen<input type="file" class="dk-datei" accept="application/pdf,.pdf" multiple data-dk-anhang></label></li></ul>'
            . '<p class="dk-klein" role="status" data-dk-anhangstand hidden></p><p class="error" role="alert" data-dk-anhangfehler hidden></p>';
    }

    /** Das Schreibfeld neben dem Dokument ('' = an diesem Dokument nicht nötig). */
    public static function schreibfeld(array $d, \PraxisherzModul $k): string {
        $a = self::zu($d, $k);
        if (!$a || ($a['wahl'] === 'fax' && self::offen($a) === '')) return '';
        $id = (int)$d['id'];
        $wege = $a['wege'];
        $wahl = self::offen($a) ?: $a['wahl'];
        $o = '<section class="ph-antwort dk-antwortfeld" id="' . self::FELD . '" aria-label="Antworten" data-dk-antwortfeld="' . $id . '"' . (self::offen($a) !== '' ? '' : ' hidden') . '><header><h3>Antworten</h3><button type="button" class="ph-aw-zu">✕ schließen</button></header>';
        if (!$wege) return $o . self::einrichten($d) . '</section>';
        $o .= self::leiste($d, $a, $wahl, false);
        $schriftlich = implode(' ', array_intersect(['kim', 'mail'], array_keys($wege)));
        if ($schriftlich !== '') $o .= '<div data-weg-teil="' . $schriftlich . '">' . self::formular($d, $k, $wege, $wahl) . '</div>';
        if (isset($wege['telefon'])) {
            $nr = Faxen::anzeige($wege['telefon']['nummer']);
            $o .= '<div data-weg-teil="telefon"><div class="ph-aw-an"><strong>' . dk_h($wege['telefon']['name']) . '</strong><small>' . dk_h($nr) . '</small></div>'
                . self::form('telefonat', $id, '<input type="hidden" name="an" value="' . dk_h(mb_substr($wege['telefon']['name'], 0, 80)) . '"><button type="button" class="button primary mit-icon" data-dk-anrufen="' . dk_h($nr) . '">' . self::ico('anruf') . 'Anrufen</button>')
                . '<p class="dk-klein">Ihr Telefon wählt sofort. Die Notiz zum Gespräch steht danach am Dokument.</p></div>';
        }
        return $o . '</section>';
    }

    private static function formular(array $d, \PraxisherzModul $k, array $wege, string $wahl): string {
        $id = (int)$d['id'];
        $o = '<input type="hidden" name="schluessel" value="' . bin2hex(random_bytes(16)) . '"><input type="hidden" name="weg" data-weg-wahl value="' . dk_h($wahl) . '">';
        $fest = null;
        $gross = '';
        if ($q = $wege['kim'] ?? null) {
            $liste = $d['quelle'] === 'kim' ? [] : KimAustausch::kimWege($d);
            $von = KimAustausch::absender((string)$q['von'], (string)$q['name']);
            $o .= '<div data-weg-teil="kim"><div class="ph-aw-an"><strong data-dk-anname>' . dk_h($von !== '' ? $von : (string)$q['von']) . '</strong><small data-dk-anadresse>' . ($von !== '' ? dk_h((string)$q['von']) : '') . '</small>';
            if (count($liste) > 1) {
                $o .= '<button type="button" class="dk-link" data-dk-anaendern>ändern</button></div><label class="dk-feld" data-dk-anwahl hidden><span>An</span><select name="an">';
                foreach ($liste as $w) $o .= '<option value="' . dk_h($w['kim']) . '" data-name="' . dk_h($w['name']) . '">' . dk_h($w['name'] . ' (' . $w['kim'] . ')') . '</option>';
                $o .= '</select></label>';
            } else $o .= '</div><input type="hidden" name="an" value="' . dk_h((string)$q['von']) . '">';
            $o .= '</div>';
            if ($d['quelle'] !== 'kim' && KimAustausch::faxGehtMit($d)) $fest = ['name' => KimAustausch::dokName($d), 'groesse' => (int)@filesize(Dokumente::pfad($d)), 'feld' => 'mit_dok'];
            elseif ($d['quelle'] !== 'kim') $gross = '<p class="dk-klein">Das ' . ($d['quelle'] === 'fax' ? 'Fax' : 'Dokument') . ' ist für KIM zu groß und geht nicht mit.</p>';
        }
        $frage = '';
        if ($m = $wege['mail'] ?? null) {
            $o .= '<div class="ph-aw-an" data-weg-teil="mail"><strong>' . dk_h($m['name'] !== '' ? $m['name'] : $m['adresse']) . '</strong><small>' . ($m['name'] !== '' ? dk_h($m['adresse']) : '') . '</small><input type="hidden" name="mailan" value="' . dk_h($m['adresse']) . '"></div>';
            if (!$m['hinterlegt']) $frage = ' data-frage="Adresse nicht hinterlegt – senden?"';
        }
        $signatur = trim($k->signatur());
        $o .= '<label class="dk-feld"><span>Nachricht</span><textarea name="text" rows="8" maxlength="' . (KimAustausch::TEXT_MAX - 1000) . '" required></textarea></label>' . ($signatur !== '' ? '<div class="ph-aw-signatur">' . dk_h($signatur) . '</div>' : '');
        if ($q) $o .= '<div data-weg-teil="kim">' . self::anhaenge([], $fest) . $gross . ($d['quelle'] === 'fax' && Akte::an() ? '<p class="dk-klein">In die Akte wird die Antwort nicht geschrieben.</p>' : '') . '</div>';
        if ($m) $o .= '<p class="dk-klein" data-weg-teil="mail">Nicht verschlüsselt: keine Befunde oder Diagnosen. Der Betreff ist immer „' . dk_h(MailAntwort::betreff(trim((string)($k->praxis()['name'] ?? '')))) . '“.</p>';
        // „Senden und erledigt“ nur, wenn das Dokument danach wirklich erledigt wird; sonst steht der Grund da
        $erledigt = self::$r['eingang'] && in_array($d['status'], ['offen', 'vidiert'], true);
        $grund = $erledigt ? Faxen::bleibtOffen($d) : '';
        foreach (['kim' => ['Per KIM senden', ''], 'mail' => ['Per E-Mail senden', $frage]] as $w => [$text, $f]) if (isset($wege[$w])) $o .= '<div class="ph-aw-senden" data-weg-teil="' . $w . '"><button class="button primary mit-icon"' . $f . '>' . self::ico('senden') . $text . '</button>'
            . ($erledigt && $grund === '' ? '<button class="button secondary" name="erledigt" value="1"' . $f . '>Senden und erledigt</button>' : '') . '</div>';
        if ($grund !== '') $o .= '<p class="dk-klein">Das Dokument bleibt danach offen: ' . dk_h($grund) . '.</p>';
        return self::form('antworten', $id, $o, '', 'data-nicht-merken data-dk-schreiben');
    }

    /** Was aus den Antworten per E-Mail wurde. */
    public static function mailStand(array $d): string {
        $o = '';
        $id = (int)$d['id'];
        foreach (MailAntwort::liste($id) as $a) {
            $text = '<details class="dk-unter"><summary>' . self::ico('mail') . 'Ihre Antwort per E-Mail vom ' . dk_h(self::zeit((int)$a['zeit'])) . '</summary><div>' . nl2br(dk_h((string)$a['text'])) . '</div></details>';
            if ($a['stand'] === 'wartet') $o .= '<p class="dk-faxweg">' . self::ico('senden') . '<span>Ihre Antwort per E-Mail wird gesendet.</span></p>';
            elseif (in_array($a['stand'], ['fehler', 'unklar'], true)) $o .= '<div class="dk-faxfehler" role="alert"><strong>' . self::ico('warnung') . ($a['stand'] === 'fehler' ? 'Antwort per E-Mail nicht gesendet' : 'Antwort per E-Mail: Ausgang ungeklärt') . '</strong><p>'
                . dk_h($a['stand'] === 'fehler' ? (string)$a['meldung'] : 'Ob sie angekommen ist, steht nicht fest. Bitte beim Empfänger nachfragen.') . '</p>'
                . (self::erlaubt($d) ? '<div class="dk-faxschritte">' . self::form('mail-antwort-weg', $id, '<input type="hidden" name="nr" value="' . (int)$a['id'] . '"><button class="dk-link">Meldung schließen</button>', 'inline') . '</div>' : '') . $text . '</div>';
            else $o .= $text;
        }
        return $o;
    }
}
