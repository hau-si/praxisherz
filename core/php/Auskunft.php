<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Auskunftspersonen am Patienten („Wer darf Auskunft bekommen?“, Praxis → Verzeichnis): Bereich auf der Seite des Patienten, Hochladen des unterschriebenen
 * PDFs in Teilen und der Auftrag ans Unterschriftenpad. Gespeichert und geprüft wird in Verzeichnis (Abschnitt „Auskunftspersonen“), Routen in Web::patienten().
 * Ohne Unterschrift ist nichts gesperrt. Nie Namen oder Nummern in Adressen, Protokolle oder den Speicher des Browsers (data-nicht-merken).
 */
final class Auskunft {
    /** Ein Teil beim Hochladen (roh); die Basis nimmt Anfragen bis 1 MB an. */
    public const TEIL = 512 * 1024;
    /** Ordner der Signatur für Aufträge der Basis (Verbindung „arbeitsplatz“); Tests setzen ihn. */
    public static ?string $ordner = null;

    public static function ordner(): string { return self::$ordner ?? Bereiche::ordner('signatur'); }

    private static function tag(string $iso): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m) ? "$m[3].$m[2].$m[1]" : ''; }

    /**
     * Ein Teil des unterschriebenen PDFs. `von` muss genau anschließen; der letzte Teil prüft und übernimmt die Datei. $wessen = Sitzung, damit zwei Personen
     * sich nicht in dieselbe Datei schreiben. true = fertig.
     */
    public static function teil(int $rid, int $aid, int $von, int $gesamt, string $daten, string $wer, string $wessen): bool {
        if ($gesamt < 20 || $gesamt > Verzeichnis::AUSKUNFT_PDF_MAX) throw new \InvalidArgumentException('Das PDF darf höchstens ' . (Verzeichnis::AUSKUNFT_PDF_MAX >> 20) . ' MB groß sein.');
        if ($daten === '' || strlen($daten) > self::TEIL || $von < 0 || $von + strlen($daten) > $gesamt) throw new \InvalidArgumentException('Ungültiger Teil der Datei.');
        if ($von === 0 && !str_starts_with($daten, '%PDF-')) throw new \InvalidArgumentException('Bitte ein PDF wählen.');
        if (!in_array($aid, array_column(Verzeichnis::auskunftVon($rid), 'aid'), true)) throw new \InvalidArgumentException('Diese Auskunftsperson gibt es nicht mehr. Bitte die Seite neu laden.');
        $ordner = Verzeichnis::auskunftOrdner();
        if (!is_dir($ordner) && !@mkdir($ordner, 0700) && !is_dir($ordner)) throw new \RuntimeException('Der Ordner für unterschriebene PDFs lässt sich nicht anlegen.');
        $teil = "$ordner/" . substr(hash('sha256', "$wessen|$rid|$aid"), 0, 32) . '.teil';
        if ($von === 0) @unlink($teil);
        clearstatcache(true, $teil);
        if ((is_file($teil) ? (int)filesize($teil) : 0) !== $von) throw new \InvalidArgumentException('Die Übertragung wurde unterbrochen. Bitte die Datei erneut wählen.');
        $alt = umask(0077);
        $ok = @file_put_contents($teil, $daten, FILE_APPEND) === strlen($daten);
        umask($alt);
        if (!$ok) throw new \RuntimeException('Die Datei konnte nicht gespeichert werden.');
        if ($von + strlen($daten) < $gesamt) return false;
        try { Verzeichnis::auskunftPdf($rid, $aid, $teil, $wer); } finally { @unlink($teil); }
        return true;
    }

    /** Hat die Signatur ein eingerichtetes Pad gemeldet (pruefgeraete.json) und nimmt sie Aufträge an (auskunft)? */
    public static function padDa(): bool {
        $datei = self::ordner() . '/pruefgeraete.json';
        $d = @is_file($datei) && !is_link($datei) && (int)@filesize($datei) <= 65536 ? json_decode((string)@file_get_contents($datei), true) : null;
        if (!is_array($d) || ($d['auskunft'] ?? false) !== true) return false;
        foreach ((array)($d['geraete'] ?? []) as $g) if (is_array($g) && is_string($g['id'] ?? null) && str_starts_with($g['id'], 'pad:')) return true;
        return false;
    }

    /**
     * Auftrag ans Unterschriftenpad: Datei für die Signatur ablegen (Format in docs/MODUL-SCHNITTSTELLE.md, „Auskunft am Pad“) und ihre Kennung liefern.
     * Unterschrieben wird nur am Pad; das PDF kommt als Meldung ans Verzeichnis zurück.
     */
    public static function padAuftrag(int $rid, int $aid, string $wer): string {
        if (!self::padDa()) throw new \InvalidArgumentException('Es ist kein Unterschriftenpad eingerichtet (Signatur → Einstellungen → Unterschriftenpads).');
        $e = Verzeichnis::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es im Verzeichnis nicht mehr.');
        $k = bin2hex(random_bytes(8));
        $a = Verzeichnis::auskunftAuftrag($rid, $aid, $k, $wer);
        $datei = self::ordner() . '/auskunft-' . $k . '.json';
        $json = (string)json_encode(['format' => 1, 'kennung' => $k, 'zeit' => time(),
            'patient' => ['nummer' => (string)$e['nummer'], 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => (string)$e['geburt']],
            'person' => ['name' => (string)$a['name'], 'verhaeltnis' => (string)$a['wer'], 'umfang' => (string)$a['umfang'], 'ab' => (string)$a['ab'], 'bis' => (string)$a['bis']]], JSON_UNESCAPED_UNICODE);
        // Der Ordner gehört der Signatur (2770, Gruppe ph-core): nur sie und die Basis kommen hinein; lesbar für beide, die Signatur löscht die Datei.
        if (@file_put_contents($datei . '.neu', $json) !== strlen($json) || !@chmod($datei . '.neu', 0644) || !@rename($datei . '.neu', $datei)) {
            @unlink($datei . '.neu');
            Verzeichnis::auskunftAuftrag($rid, $aid, '', $wer);
            throw new \InvalidArgumentException('Der Auftrag ließ sich nicht an die Signatur geben. Bitte später erneut versuchen.');
        }
        return $k;
    }

    // ---- Bereich auf der Seite des Patienten ------------------------------------------------------------------------------
    /**
     * @param array $e Eintrag des Patienten
     * @param bool $pad „Am Pad unterschreiben lassen“ anbieten
     * @param array{aid:int,werte:array}|null $eingabe abgelehnte Eingabe: das Formular bleibt offen und behält sie
     */
    public static function karte(array $e, string $csrf, bool $pad, int $offen = 0, ?array $eingabe = null): string {
        $rid = (int)$e['rid'];
        $liste = Verzeichnis::auskunftVon($rid);
        $neuAuf = $eingabe !== null && $eingabe['aid'] === 0;
        $neu = count($liste) >= Verzeichnis::AUSKUNFT_MAX ? '<p class="muted small">Mehr als ' . Verzeichnis::AUSKUNFT_MAX . ' Einträge gehen nicht. Bitte erst einen alten löschen.</p>'
            : '<details class="vz-apneu"' . ($neuAuf ? ' open' : '') . '><summary>' . V::icon('plus') . '<span>Auskunftsperson</span></summary>'
                . self::formular($rid, null, $csrf, $neuAuf ? $eingabe['werte'] : null) . '</details>';
        if (!$liste) return '<section class="card vz-apleer" id="auskunft">' . $neu . '</section>';
        $o = '<section class="card" id="auskunft"><h3>Wer darf Auskunft bekommen? ' . V::hilfe('Ruft eine dieser Personen von ihrer Nummer an, zeigt das Telefon „ruft an für …“. Ohne Unterschrift ist nichts gesperrt; ob Sie Auskunft geben, entscheiden Sie.') . '</h3><div class="vz-aps">';
        foreach ($liste as $a) $o .= self::person($rid, $a, $csrf, $pad, $offen === $a['aid'] || ($eingabe !== null && $eingabe['aid'] === $a['aid']), $eingabe !== null && $eingabe['aid'] === $a['aid'] ? $eingabe['werte'] : null);
        return $o . '</div>' . $neu . '</section>';
    }

    /** Marken einer Person: [Klasse, Text], erst was die Auskunft einschränkt, dann die Unterschrift. @return list<array{string,string}> */
    private static function marken(array $a): array {
        $o = [];
        if ($a['stand'] === 'widerrufen') $o[] = ['err', 'Keine Auskunft, widerrufen am ' . self::tag($a['widerrufen'])];
        elseif ($a['stand'] === 'abgelaufen') $o[] = ['err', 'Abgelaufen am ' . self::tag($a['bis'])];
        elseif ($a['stand'] === 'kuenftig') $o[] = ['warn', 'Erst ab ' . self::tag($a['ab'])];
        elseif ($a['bis'] !== '') $o[] = ['', 'Bis ' . self::tag($a['bis'])];
        if ($a['umfang'] === 'termine') $o[] = ['warn', Verzeichnis::AUSKUNFT_UMFANG['termine']];
        if ($a['stand'] !== 'widerrufen') $o[] = $a['passt'] ? ['ok', 'Unterschrieben'] : ['', $a['nachweis'] !== '' ? 'Nach der Unterschrift geändert' : 'Nicht unterschrieben'];
        return $o;
    }

    private static function person(int $rid, array $a, string $csrf, bool $pad, bool $auf, ?array $werte): string {
        $aid = $a['aid'];
        $o = '<details class="vz-ap' . (in_array($a['stand'], ['widerrufen', 'abgelaufen'], true) ? ' aus' : '') . '"' . ($auf ? ' open' : '') . '><summary><span class="vz-apname"><strong>' . V::h($a['name']) . '</strong> ' . V::h($a['wer']) . '</span><span class="vz-apmarken">';
        foreach (self::marken($a) as [$klasse, $text]) $o .= '<span class="tag' . ($klasse !== '' ? ' ' . $klasse : '') . '">' . V::h($text) . '</span>';
        $o .= '</span></summary><div class="vz-apinhalt">' . self::nachweis($rid, $a, $csrf, $pad) . self::formular($rid, $a, $csrf, $werte) . '<div class="vz-reihe vz-apende">';
        if ($a['stand'] === 'widerrufen') $o .= self::form('auskunft-zurueck', $rid, $aid, $csrf, '<button class="secondary" title="Der Widerruf war ein Versehen" data-frage="Wieder Auskunft geben?">Widerruf zurücknehmen</button>', 'inline');
        else $o .= self::form('auskunft-widerrufen', $rid, $aid, $csrf, '<label class="vz-apwid">Widerrufen am<input type="text" name="tag" maxlength="10" inputmode="numeric" value="' . date('d.m.Y') . '"></label><button class="secondary" data-frage="Keine Auskunft mehr geben?">Widerrufen</button>', 'inline');
        return $o . self::form('auskunft-loeschen', $rid, $aid, $csrf, '<button class="ib rot" title="Eintrag ganz löschen, auch das PDF" aria-label="Auskunftsperson löschen" data-loeschen="Eintrag löschen?">' . V::icon('loeschen') . '</button>', 'inline') . '</div></div></details>';
    }

    /** Nachweis: am Pad unterschreiben lassen oder unterschriebenes PDF hochladen; ansehen, ersetzen, löschen. */
    private static function nachweis(int $rid, array $a, string $csrf, bool $pad): string {
        $aid = $a['aid'];
        $gilt = !in_array($a['stand'], ['widerrufen', 'abgelaufen'], true);
        $hoch = '<label class="button secondary mit-icon vz-aphoch">' . V::icon('export') . '<span>' . ($a['nachweis'] !== '' ? 'PDF ersetzen' : 'Unterschriebenes PDF hochladen') . '</span>'
            . '<input type="file" accept="application/pdf,.pdf" hidden data-ap-hochladen="' . $aid . '" data-rid="' . $rid . '" data-teil="' . self::TEIL . '" data-max="' . Verzeichnis::AUSKUNFT_PDF_MAX . '" data-csrf="' . V::h($csrf) . '"></label>';
        $o = '<div class="vz-apnachweis"><p>';
        if ($a['nachweis'] !== '') $o .= V::h(ucfirst(Verzeichnis::AUSKUNFT_NACHWEIS[$a['nachweis']] ?? 'unterschrieben')) . ', hinterlegt am ' . date('d.m.Y', (int)$a['nachweis_zeit']) . '.'
            . (!$a['passt'] ? ' Danach wurden Name, „Auskunft über“ oder „Gültig bis“ geändert. Bitte neu unterschreiben lassen.' : '');
        else $o .= 'Nicht unterschrieben.';
        if ($a['wartet']) $o .= ' Wartet seit ' . date('d.m.Y, H:i', (int)$a['auftrag_zeit']) . ' Uhr auf die Unterschrift am Pad.';
        $o .= '</p><div class="vz-reihe">';
        if ($a['nachweis'] !== '') $o .= '<a class="button secondary mit-icon" href="' . PatientenSeite::PFAD . '/auskunft?id=' . $rid . '&amp;a=' . $aid . '" target="_blank" rel="noopener">' . V::icon('pdf') . '<span>Ansehen</span></a>';
        if ($pad && $gilt) $o .= self::form('auskunft-pad', $rid, $aid, $csrf, '<button class="' . ($a['nachweis'] === '' ? 'primary' : 'secondary') . ' mit-icon">' . V::icon('unterschrift') . '<span>' . ($a['wartet'] ? 'Erneut ans Pad geben' : 'Am Pad unterschreiben lassen') . '</span></button>', 'inline');
        $o .= $hoch;
        if ($a['nachweis'] !== '') $o .= self::form('auskunft-pdf-loeschen', $rid, $aid, $csrf, '<button class="ib rot" title="Unterschriebenes PDF löschen" aria-label="Unterschriebenes PDF löschen" data-loeschen="PDF löschen?">' . V::icon('loeschen') . '</button>', 'inline');
        return $o . '</div><p class="small" data-ap-meldung="' . $aid . '" role="status" hidden></p></div>';
    }

    private static function formular(int $rid, ?array $a, string $csrf, ?array $werte): string {
        $w = static fn(string $f): string => $werte !== null ? (is_string($werte[$f] ?? null) ? $werte[$f] : '') : (in_array($f, ['ab', 'bis'], true) ? self::tag((string)($a[$f] ?? '')) : (string)($a[$f] ?? ''));
        $arten = '<option value="">Bitte wählen</option>';
        foreach (Verzeichnis::AUSKUNFT_ARTEN as $k => $text) $arten .= '<option value="' . $k . '"' . ($w('art') === $k ? ' selected' : '') . '>' . V::h($text) . '</option>';
        $umfang = '';
        foreach (Verzeichnis::AUSKUNFT_UMFANG as $k => $text) $umfang .= '<label><input type="radio" name="umfang" value="' . $k . '"' . (($w('umfang') ?: 'alles') === $k ? ' checked' : '') . '><span>' . V::h($text) . '</span></label>';
        return self::form('auskunft-speichern', $rid, (int)($a['aid'] ?? 0), $csrf, ($a ? '' : '<input type="hidden" name="sendung" value="' . bin2hex(random_bytes(16)) . '">') . '<div class="vz-zwei">'
            . V::input('name', 'Name', 'text', $w('name'), 'maxlength="80" required autocomplete="off"')
            . '<label>Verhältnis zum Patienten<select name="art" required>' . $arten . '</select></label>'
            . V::input('art_text', 'In eigenen Worten (freiwillig)', 'text', $w('art_text'), 'maxlength="40" autocomplete="off" placeholder="z. B. Ehefrau, Nachbar"')
            . V::input('telefon', 'Telefon', 'tel', $w('telefon'), 'maxlength="40" autocomplete="off" placeholder="0170 1234567"')
            . '<div class="vz-apumfang"><span class="vz-wt">Auskunft über</span><div class="vz-seg" role="radiogroup" aria-label="Auskunft über">' . $umfang . '</div></div>'
            . V::input('notiz', 'Bemerkung', 'text', $w('notiz'), 'maxlength="120" autocomplete="off"')
            . V::input('ab', 'Gültig ab', 'text', $w('ab') ?: ($werte === null && !$a ? date('d.m.Y') : ''), 'maxlength="10" placeholder="TT.MM.JJJJ" inputmode="numeric"')
            . V::input('bis', 'Gültig bis (freiwillig)', 'text', $w('bis'), 'maxlength="10" placeholder="TT.MM.JJJJ" inputmode="numeric"') . '</div>'
            . '<button class="' . ($a ? 'secondary' : 'primary') . '">' . ($a ? 'Änderungen speichern' : 'Hinzufügen') . '</button>', 'vz-form');
    }

    private static function form(string $aktion, int $rid, int $aid, string $csrf, string $inhalt, string $klasse): string {
        return '<form method="post" action="' . PatientenSeite::PFAD . '" class="' . $klasse . '" data-nicht-merken autocomplete="off">' . V::csrf($csrf) . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="rid" value="' . $rid . '">'
            . '<input type="hidden" name="aid" value="' . $aid . '">' . $inhalt . '</form>';
    }

    /** Zeile der Patientenkarte: nur, was man für „darf ich Auskunft geben?“ braucht. @return list<array{name:string,wer:string,stand:string,hinweis:string,telefon:string,unterschrieben:bool}> */
    public static function fuerKarte(int $rid): array {
        return array_map(static fn(array $a): array => ['name' => (string)$a['name'], 'wer' => $a['wer'], 'stand' => $a['stand'], 'hinweis' => implode(', ', array_filter([
            match ($a['stand']) { 'widerrufen' => 'widerrufen am ' . self::tag($a['widerrufen']), 'abgelaufen' => 'abgelaufen am ' . self::tag($a['bis']), 'kuenftig' => 'erst ab ' . self::tag($a['ab']), default => '' },
            $a['umfang'] === 'termine' && $a['stand'] !== 'widerrufen' ? 'nur Termine und Rezepte' : ''], 'strlen')), 'telefon' => (string)$a['telefon'], 'unterschrieben' => $a['passt']], Verzeichnis::auskunftVon($rid));
    }
}
