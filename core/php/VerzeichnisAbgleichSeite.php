<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/** Einrichtung → T2med → Zahlen aus T2med, zweiter Schalter: Patientenverzeichnis aus der Datensicherung (VerzeichnisAbgleich). Einschalten, ansehen, übernehmen, jede Nacht von selbst. Nur Admin. */
final class VerzeichnisAbgleichSeite {
    public const PFAD = '/verwaltung/t2med/verzeichnis';
    public const HIER = '/verwaltung/t2med?reiter=auswertung#verzeichnis';

    /** @param list<array> $pcs Arbeitsplaetze::liste() @param \Closure(string, array=):string $felder versteckte Felder (Marke, Aktion) */
    public function __construct(private VerzeichnisAbgleich $a, private array $pcs, private \Closure $felder, private string $neu) {}

    private static function zahl(int $n): string { return number_format($n, 0, ',', '.'); }
    private function knopf(string $aktion, string $text, string $attr = ''): string { return '<form method="post" action="' . self::PFAD . '" class="inline">' . ($this->felder)($aktion) . '<button class="secondary"' . $attr . '>' . $text . '</button></form>'; }

    public function html(): string {
        $c = $this->a->schalter()->conf(); $pc = null;
        foreach ($this->pcs as $p) if ($p['id'] === $c['pc']) $pc = $p;
        V::$status['Patientenverzeichnis'] = [$c['an'] && $pc !== null, 'eingeschaltet', $c['an'] ? 'Rechner fehlt' : 'aus'];
        return '<h2>Patientenverzeichnis</h2><span id="verzeichnis"></span>' . ($c['an'] ? $this->an($c, $pc) : $this->aus($c['pc']));
    }

    private function aus(string $zuletzt): string {
        $o = '<p>Der Agent auf dem T2med-Server gleicht das Verzeichnis mit der nächtlichen Datensicherung ab: neue Patienten, geänderte Telefonnummern und Anschriften, HZV-Verträge, Verstorbene. Die Liste müssen Sie dann nicht mehr von Hand einlesen.</p>';
        if (!$this->pcs) return $o . '<p>Zuerst den Agent auf dem T2med-Server installieren: <a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a>.</p>';
        $wahl = '<option value="">Bitte wählen</option>';
        foreach ($this->pcs as $p) $wahl .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $zuletzt ? ' selected' : '') . '>' . V::h($p['name'] . ($p['online'] ? '' : ', nicht verbunden')) . '</option>';
        return $o . $this->auswahl(false) . '<form method="post" action="' . self::PFAD . '" class="box">' . ($this->felder)('an') . '<label>T2med-Server<select name="pc" required>' . $wahl . '</select></label>'
            . '<div class="error" role="note"><p><strong>Bitte vor dem Einschalten lesen:</strong></p><ul>' . implode('', array_map(static fn(string $t): string => '<li>' . V::h($t) . '</li>', $this->a->schalter()->warnung())) . '</ul></div>'
            . '<label class="check"><input type="checkbox" name="gelesen" value="1" required> Ich habe das gelesen und will es einschalten.</label><button class="primary">Einschalten</button></form>'
            . '<p class="muted small">Auch die Zuordnungsdatei auf dem T2med-Server muss das Patientenverzeichnis erlauben.</p>';
    }

    private function an(array $c, ?array $pc): string {
        $s = $this->a->stand(); $v = $this->a->vorschau(); $l = $s['letzte'];
        if ($pc === null) $o = '<p class="error">Der gewählte Rechner ist nicht mehr eingerichtet. Bitte ausschalten und den T2med-Server neu wählen.</p>';
        else $o = '<p>Eingeschaltet für <strong>' . V::h($pc['name']) . '</strong> <span class="tag ' . ($pc['online'] ? 'ok">verbunden' : 'warn">nicht verbunden') . '</span></p>'
            . (SicherungsWeg::alt((string)$pc['version'], $this->neu) ? '<p class="error">Der Agent auf dem T2med-Server ist älter (Version ' . V::h($pc['version']) . ', neu: ' . V::h($this->neu) . ').</p><details class="how"><summary>So aktualisieren Sie ihn</summary>' . SicherungsSeite::anleitung() . '</details>' : '');
        if ($s['fehler'] !== null) $o .= '<p class="error">' . V::h(VerzeichnisAbgleich::GRUENDE[$s['fehler']['grund']] ?? '') . ' <span class="muted small">(' . V::h(V::date($s['fehler']['zeit'])) . ')</span> Das Verzeichnis bleibt, wie es ist.</p>';
        if ($l !== null && empty($l['verworfen'])) {
            $z = $l['zahlen'];
            $o .= '<p>Zuletzt übernommen ' . V::h(V::date($l['zeit'])) . ($l['wer'] === VerzeichnisAbgleich::WER ? ' von selbst' : ' von ' . V::h($l['wer'])) . ': ' . self::zahl($z['zeilen']) . ' Patienten, ' . self::zahl($z['neu']) . ' neu, ' . self::zahl($z['geaendert']) . ' geändert, '
                . self::zahl($z['mehr']) . ' mit anderer Versicherung, Anschrift oder Sterbedatum.' . (isset($z['alt']) ? ' ' . self::zahl($z['alt']) . ' Altpatienten ausgelassen.' : '') . '</p>'
                . ($z['lebt'] > 0 ? '<p><span class="tag warn">Prüfen</span> ' . self::zahl($z['lebt']) . ($z['lebt'] === 1 ? ' Patient steht' : ' Patienten stehen') . ' hier als verstorben, in T2med steht kein Sterbedatum mehr. <a href="' . PatientenSeite::PFAD . '?filter=gestorben">Ansehen</a></p>' : '');
        } elseif ($l !== null) $o .= '<p>Die letzte Lieferung (' . V::h(V::date($l['zeit'])) . ') haben Sie nicht übernommen.</p>';
        elseif ($v === null) $o .= '<p>Es ist noch nichts angekommen. Der Agent liest nach der nächsten Datensicherung, oder sofort mit „Jetzt lesen“.</p>';
        if ($v !== null) $o .= $this->pruefen($s, $v);
        $o .= '<p class="row-buttons">' . $this->knopf('lesen', 'Jetzt lesen')
            . ($s['bestaetigt'] ? $this->knopf($s['nachts'] ? 'nacht-aus' : 'nacht-an', $s['nachts'] ? 'Nicht mehr von selbst' : 'Jede Nacht von selbst') : '') . $this->knopf('aus', 'Ausschalten') . '</p>';
        return $o . '<p class="muted small">' . ($s['nachts'] ? 'Abgeglichen wird jede Nacht von selbst nach den <a href="' . PatientenSeite::PFAD . '?ansicht=einstellungen#regeln">Regeln fürs Einlesen</a>. Ändert sich auffällig viel, fragt Praxisherz vorher hier.'
            : 'Übernommen wird nur, was Sie hier bestätigen. Es gelten die <a href="' . PatientenSeite::PFAD . '?ansicht=einstellungen#regeln">Regeln fürs Einlesen</a>.') . ' Ausschalten löscht sofort alles, was noch nicht übernommen ist. Das Verzeichnis bleibt, nur Kennzeichen aus Pins enden.</p>' . $this->auswahl(true) . $this->pins();
    }

    /** Welche Patienten kommen mit? Ab Werk alle. Vor dem Einschalten geht nur das Datum, die Ärzte zählt erst der T2med-Server. */
    private function auswahl(bool $laeuft): string {
        $a = $this->a->auswahl->stand();
        $radio = static fn(string $w, bool $an, string $text): string => '<label class="check"><input type="radio" name="patienten" value="' . $w . '"' . ($an ? ' checked' : '') . '> ' . $text . '</label>';
        $o = '<details class="fold" id="auswahl"' . ($a['an'] || $a['holen'] || $a['liste'] ? ' open' : '') . '><summary><strong>Welche Patienten?</strong> <span class="tag ' . ($a['an'] ? 'ok">Auswahl' : 'opt">alle') . '</span></summary><div class="fold-body">'
            . '<p>Stehen in T2med noch viele Altpatienten, etwa von einem Vorgänger? Dann nehmen Sie nur die mit einer Abrechnungsziffer. Die anderen bleiben auf dem T2med-Server.</p>'
            . '<form method="post" action="' . self::PFAD . '">' . ($this->felder)('auswahl') . $radio('alle', !$a['an'], 'alle Patienten') . $radio('ziffer', $a['an'], 'nur Patienten mit mindestens einer Abrechnungsziffer')
            . '<fieldset class="box"><legend>Dabei zählen nur Ziffern</legend><label>seit <input type="date" name="seit" value="' . V::h($a['seit']) . '" min="1980-01-01" max="' . Zeiten::heute() . '"></label><p class="muted small">Leer heißt: egal wann. Der Tag selbst zählt mit.</p>';
        $aerzte = $a['liste']; foreach ($a['aerzte'] as $k) if (!in_array($k, array_column($aerzte, 'a'), true)) $aerzte[] = ['a' => $k, 'n' => 0];
        if ($aerzte) {
            $o .= '<p><strong>von diesen Ärzten</strong> <span class="muted small">Keiner angekreuzt heißt: alle.' . ($a['zeit'] ? ' Patienten mit einer Ziffer, gezählt ' . V::h(V::date($a['zeit'])) . '.' : '') . '</span></p>';
            foreach ($aerzte as $x) $o .= '<label class="check"><input type="checkbox" name="aerzte[]" value="' . V::h($x['a']) . '"' . (in_array($x['a'], $a['aerzte'], true) ? ' checked' : '') . '> ' . V::h(Patientenauswahl::arztText($x['a'])) . ' <span class="muted">' . ((int)$x['n'] > 0 ? self::zahl((int)$x['n']) : 'unter 5 oder nicht gezählt') . '</span></label>';
        }
        $o .= '</fieldset>' . ($a['aerzte'] ? '<p class="muted small">Kommt ein Arzt neu in die Praxis, kreuzen Sie ihn hier auch an. Sonst fehlen später Patienten, die nur bei ihm sind.</p>' : '') . '<p class="muted small">Es zählen alle Ziffern: Kasse, HZV, privat und BG. Wer einen künftigen Termin, eine laufende HZV-Teilnahme oder einen Fall in diesem oder dem vorigen Quartal hat, kommt immer mit. Kommt ein Altpatient wieder, ist er nach der nächsten Sicherung von selbst dabei.</p>'
            . '<button class="primary">Auswahl speichern</button></form>';
        if ($laeuft) $o .= $a['holen'] ? '<p class="muted">Die Ärzte stehen hier nach dem nächsten Lesen. Kommt nichts, ist der Agent auf dem T2med-Server zu alt.</p>' : '<p>' . $this->knopf('auswahl-liste', $a['liste'] ? 'Ärzte neu zählen' : 'Nach Ärzten auswählen', ' data-frage="Ärzte zählen lassen?"') . '</p><p class="muted small">Dafür kommen nur die Kürzel mit der Zahl ihrer Patienten, ab fünf.</p>' . ($a['zeit'] && !$a['liste'] ? '<p class="muted small">Beim letzten Lesen ließ sich kein Arzt zählen.</p>' : '');
        else $o .= '<p class="muted small">Nach Ärzten auswählen können Sie, sobald der Abgleich eingeschaltet ist.</p>';
        return $o . ($laeuft ? $this->alt() : '') . '</div></details>';
    }

    /** Wer schon im Verzeichnis steht und nach der Auswahl nicht mehr mitkommt. Entfernt wird nur mit diesem Knopf. */
    private function alt(): string {
        if (!$this->a->auswahl->stand()['an']) return '';
        $z = $this->a->auswahl->altZahlen();
        if ($z === null) return '<p class="error">Praxisherz kann gerade nicht prüfen, wer Altpatient ist. Bitte laden Sie die Seite später neu.</p>';
        if ($z['alle'] === 0) return '';
        $n = self::zahl($z['frei']); $bleibt = $z['alle'] - $z['frei'];
        return '<h3>Altpatienten im Verzeichnis</h3><p>' . ($z['alle'] === 1 ? 'Ein Patient steht' : self::zahl($z['alle']) . ' Patienten stehen') . ' noch im Verzeichnis, ' . ($z['alle'] === 1 ? 'kommt' : 'kommen') . ' mit Ihrer Auswahl aber nicht mehr mit. Ihre Angaben werden nicht mehr aktualisiert.</p>'
            . ($bleibt > 0 ? '<p>' . ($bleibt === 1 ? 'Einer davon bleibt' : self::zahl($bleibt) . ' davon bleiben') . ' in jedem Fall: Dort ist etwas von Hand eingetragen, oder es gibt einen Wunsch, eine Einwilligung, ein Heim, einen Recall, einen Hausbesuch, einen Rückruf oder Notizen.</p>' : '')
            . ($z['frei'] > 0 ? '<p>' . $this->knopf('altpatienten', $n . ' Altpatienten aus dem Verzeichnis entfernen', ' data-loeschen="' . $n . ' Altpatienten entfernen?"') . '</p><p class="muted small">In T2med ändert sich nichts. Offenes in einem Modul, etwa ein Anliegen oder ein Dokument, prüft Praxisherz hier nicht. Es bleibt dort, nur ohne Eintrag im Verzeichnis. Ruft einer an, zeigt das Telefon nur seine Nummer; auch sein kurzer Verlauf dort endet.</p>' : '');
    }

    /** Welche Pins heißen „nicht mehr bei uns“? Ab Werk aus, nichts vorangekreuzt. */
    private function pins(): string {
        $p = $this->a->pins();
        $o = '<details class="fold" id="pins"' . ($p['an'] ? ' open' : '') . '><summary><strong>Pins aus T2med: nicht mehr bei uns</strong></summary><div class="fold-body">'
            . '<p>Markieren Sie in T2med Patienten mit einem Pin, die nicht mehr kommen? Dann lässt Praxisherz sie in Recall, Anrufliste und den Listen der Auswertung aus. Termine, Rechnungen und Befunde gehen weiter.</p>';
        if (!$p['an']) return $o . '<p class="muted">Zuerst kommen nur die Namen der Pins mit der Zahl der Patienten, ab fünf. Welche zählen, wählen Sie danach hier.</p>' . $this->knopf('pins-an', 'Pins lesen', ' data-frage="Pins aus T2med lesen?"') . '</div></details>';
        if (!$p['liste']) return $o . '<p>Die Namen stehen hier nach dem nächsten Lesen.</p>' . $this->knopf('pins-aus', 'Pins nicht mehr lesen') . '</div></details>';
        $h = ''; $stop = '';
        foreach ($p['liste'] as $x) {
            $an = in_array($x['k'], $p['wahl'], true); if (!$an && preg_match('/\bstop+\b/iu', $x['name'])) $stop = $x['name'];
            $h .= '<label class="check"><input type="checkbox" name="pins[]" value="' . V::h($x['k']) . '"' . ($an ? ' checked' : '') . '> ' . V::h($x['name']) . ' <span class="muted">' . ((int)$x['n'] > 0 ? self::zahl((int)$x['n']) : 'unter 5') . '</span></label>';
        }
        return $o . '<form method="post" action="' . self::PFAD . '">' . ($this->felder)('pins-wahl') . '<p><strong>Diese Pins bedeuten „nicht mehr bei uns“:</strong></p>' . $h
            . ($stop !== '' ? '<p class="muted">Vorschlag: „' . V::h($stop) . '“ könnte das sein. Ankreuzen müssen Sie selbst.</p>' : '') . '<button class="primary">Speichern</button></form>'
            . '<p class="muted small">Verschwindet der Pin in T2med, endet das Kennzeichen mit der nächsten Sicherung. Von Hand eingetragene bleiben.</p>' . $this->knopf('pins-aus', 'Pins nicht mehr lesen', ' data-frage="Kennzeichen aus Pins entfernen?"') . '</div></details>';
    }

    /** Was sich ändern würde, mit Beispielen und der Entscheidung. */
    private function pruefen(array $s, array $v): string {
        $m = $v['mehr']; $regel = Verzeichnis::regeln(); $rest = $s['lauf']['stopp'] === ['rest'];
        $zeile = static fn(string $marke, int $n, string $text, string $rechts = ''): string => $n === 0 ? '' : '<tr><td><span class="tag ' . $marke . '">' . self::zahl($n) . '</span></td><td>' . $text . '</td><td>' . $rechts . '</td></tr>';
        $o = '<div class="box"><h3>' . ($rest ? 'Noch zu entscheiden' : 'Das würde sich ändern') . ' <span class="tag warn">Prüfen</span></h3><p class="muted">' . self::zahl($v['zeilen']) . ' Patienten, Stand der Sicherung ' . V::h(date('d.m.Y, H:i', (int)strtotime($v['stand']))) . ' Uhr. '
            . ($rest ? 'Diese Angaben sind hier von Hand anders eingetragen und noch unverändert.' : 'Noch ist nichts geändert.') . '</p>';
        $gruende = array_diff($s['lauf']['stopp'], ['rest', 'erstes']);
        if ($gruende) $o .= '<div class="error" role="note"><p><strong>Praxisherz hat angehalten und fragt:</strong></p><ul>' . implode('', array_map(static fn(string $g): string => '<li>' . V::h(VerzeichnisAbgleich::STOPP[$g] ?? '') . '</li>', $gruende)) . '</ul></div>';
        $offen = $v['abweichend'] + $m['offen']; $w = $v['auswahl'] ?? null;
        $radio = static fn(string $w, string $text): string => '<label class="check"><input type="radio" name="wahl" value="' . $w . '" required' . ($regel['abweichend'] === $w ? ' checked' : '') . '> ' . $text . '</label>';
        $o .= '<form method="post" action="' . self::PFAD . '">' . ($this->felder)('uebernehmen', ['lauf' => (string)$s['lauf']['lauf']]) . '<table class="vz-tab"><tbody>'
            . ($w === null ? '' : $zeile('ok', $w['alle'] - $w['weg'], 'Patienten kommen mit', V::h($this->a->auswahl->text())) . $zeile('', $w['weg'], 'Altpatienten ausgelassen', $w['ohne'] > 0 ? 'davon ' . self::zahl($w['ohne']) . ' ganz ohne Abrechnungsziffer' : '')
                . $zeile('', $w['trotzdem'], 'ohne passende Ziffer trotzdem dabei', ($w['termine'] ? 'künftiger Termin, ' : '') . 'laufende HZV oder Fall in diesem oder dem vorigen Quartal' . ($w['termine'] ? '' : '. Termine kennt die Zuordnungsdatei nicht, sie zählen nicht')))
            . $zeile('ok', $v['neu'], 'neue Patienten', 'werden ergänzt') . $zeile('opt', $v['geaendert'], 'Name, Geburtsdatum, Telefon oder E-Mail geändert', 'werden übernommen')
            . $zeile('ok', $m['hzv_neu'], 'jetzt mit HZV-Vertrag', 'Versicherung „HZV“') . $zeile('opt', $m['hzv_ende'], 'HZV beendet', 'der Vertrag wird entfernt') . $zeile('opt', $m['vertrag'], 'anderer HZV-Vertrag', 'wird geändert')
            . $zeile('opt', $m['versicherung'] - $m['hzv_neu'] - $m['hzv_ende'] - $m['vertrag'], 'Versicherung sonst anders oder neu', 'wird eingetragen')
            . $zeile('opt', $m['anschrift'], 'Anschrift neu oder anders', 'wird eingetragen') . $zeile('', $m['anschrift_bleibt'], 'Anschrift hier von Hand anders', 'bleibt (Regel „In Praxisherz eingetragene Adresse behalten“)')
            . $zeile('err', $m['gestorben'], 'mit neuem Sterbedatum', 'bekommen nichts mehr von selbst')
            . $zeile('opt', $m['pin_neu'] ?? 0, 'mit einem der gewählten Pins', 'gelten als „nicht mehr bei uns“') . $zeile('ok', $m['pin_weg'] ?? 0, 'tragen den Pin nicht mehr', 'gelten wieder als Patienten der Praxis')
            . $zeile('err', $v['andere'], 'andere Person hinter derselben Patientennummer', 'Alles zur früheren Person wird entfernt, damit keine Post an die falsche Person geht')
            . $zeile('warn', $offen, 'hier von Hand geändert und in T2med anders', '<span class="vz-wahl">' . $radio('t2med', 'T2med übernehmen') . $radio('hand', 'meine Fassung bleibt') . $radio('beide', 'zusammenführen (Telefonnummern beider Seiten)') . $radio('offen', 'noch offen lassen') . '</span>')
            . $zeile('err', $v['andere_eigen'], 'davon andere Person hinter derselben Patientennummer', 'nur bei „meine Fassung bleibt“ und „noch offen lassen“ bleibt der Eintrag')
            . ($w !== null ? $zeile('opt', $v['fehlen'], 'stehen im Verzeichnis, kommen aber nicht mehr mit', 'bleiben, bis Sie sie unter „Welche Patienten?“ entfernen') : $zeile('err', $v['fehlen'], 'stehen im Verzeichnis, fehlen in der Sicherung', V::checkbox('fehlende', '1', 'aus dem Verzeichnis entfernen', $regel['fehlende'] === 'entfernen')))
            . '</tbody></table>' . ($offen === 0 ? '<input type="hidden" name="wahl" value="offen">' : '');
        $o .= '<p class="muted small">HZV in der Sicherung: ' . self::zahl($m['aktiv']) . ' für dieses Quartal bestätigt, ' . self::zahl($m['bestaetigt']) . ' zuletzt in einem früheren Quartal bestätigt, ' . self::zahl($m['vertretung']) . ' bei einer anderen Praxis (Vertretung).'
            . ($v['verstorben'] > 0 ? ' ' . self::zahl($v['verstorben']) . ' Verstorbene, die hier nicht stehen, werden ausgelassen.' : '') . '</p>';
        $o .= $this->beispiele($v);
        if (!$s['nachts']) $o .= V::checkbox('nacht', '1', 'Danach jede Nacht von selbst abgleichen', false);
        return $o . '<div class="vz-reihe"><button class="primary" data-wartet>Übernehmen</button></div></form>' . $this->knopf('verwerfen', 'Nicht übernehmen') . '</div>';
    }

    private function beispiele(array $v): string {
        $tag = static fn(string $iso): string => $iso === '' ? '' : ' · * ' . Zeiten::lang($iso); $o = '';
        $fassung = static fn(array $f): string => V::h(Verzeichnis::name($f)) . V::h($tag((string)$f['geburt'])) . '<br><span class="muted">' . V::h(implode(' · ', [...$f['telefone'], ...($f['email'] !== '' ? [$f['email']] : [])]) ?: 'keine Nummer') . '</span>';
        $tab = static fn(string $titel, string $zeilen): string => $zeilen === '' ? '' : '<details class="how"><summary>' . $titel . '</summary><div class="tabelle-rahmen"><table class="vz-tab"><thead><tr><th>Patient</th><th>Hier</th><th>In T2med</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div></details>';
        foreach (['andere_liste' => 'Andere Person hinter derselben Nummer ansehen', 'beispiele' => 'Von Hand geänderte Einträge ansehen'] as $k => $titel)
            $o .= $tab($titel, implode('', array_map(static fn(array $x): string => '<tr><td>Nr. ' . V::h($x['nummer']) . '</td><td>' . $fassung($x['hier']) . '</td><td>' . $fassung($x['t2med']) . '</td></tr>', $v[$k])));
        $o .= $tab('Versicherung und Sterbedatum von Hand anders ansehen', implode('', array_map(static fn(array $x): string => '<tr><td>' . V::h($x['name']) . '<br><span class="muted">Nr. ' . V::h($x['nummer']) . '</span></td><td>' . V::h($x['was'] . ': ' . $x['hier']) . '</td><td>' . V::h($x['t2med']) . '</td></tr>', $v['mehr']['liste'])));
        if ($v['fehlende']) $o .= '<details class="how"><summary>' . (isset($v['auswahl']) ? 'Beispiele ansehen, die nicht mehr mitkommen' : 'Fehlende ansehen') . '</summary><ul class="vz-verlauf">' . implode('', array_map(static fn(array $p): string => '<li>Nr. ' . V::h((string)$p['nummer']) . ' · ' . V::h(Verzeichnis::name($p)) . '</li>', $v['fehlende'])) . '</ul></details>';
        return $o;
    }
}
