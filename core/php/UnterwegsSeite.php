<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * „Unterwegs“ in Praxisherz: Seite „Handy“ unter Praxis → Hausbesuche (koppeln, sperren), Karte „Vom Handy“ am Besuch, Schalter in den Einstellungen.
 * Nur Ausgabe; Regeln in Unterwegs und Handyberichte, Aktionen in Web::hausbesuche(). Die Web-App selbst liegt in core/public/unterwegs.
 */
final class UnterwegsSeite {
    private const PFAD = HausbesuchSeite::PFAD;

    /** $u = null: Schalter war noch nie an. $darf = diese Person darf Besuche mitnehmen. */
    public function __construct(private ?Unterwegs $u, private ?Handyberichte $b, private string $csrf, private int $uid, private bool $admin, private bool $an, private bool $darf) {}

    /** Eigener Knopf in der Kopfzeile: für alle, die mitnehmen dürfen, und für Admins, solange es Handys gibt. */
    public function reiter(): bool { return ($this->an && ($this->darf || $this->admin)) || ($this->u !== null && $this->u->handys($this->admin ? 0 : $this->uid) !== []); }

    private function form(string $aktion, array $felder, string $inhalt, string $extra = ''): string {
        $o = '<form method="post" action="' . self::PFAD . '"' . $extra . '>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . V::h($aktion) . '">';
        foreach ($felder as $k => $v) $o .= '<input type="hidden" name="' . $k . '" value="' . V::h((string)$v) . '">';
        return $o . $inhalt . '</form>';
    }

    private static function wann(int $zeit): string {
        $tag = date('Y-m-d', $zeit);
        return ($tag === Zeiten::heute() ? 'heute' : ($tag === Zeiten::plus(Zeiten::heute(), -1) ? 'gestern' : Zeiten::kurz($tag))) . ' ' . date('H:i', $zeit);
    }

    // ---- Seite „Handy“ --------------------------------------------------------------------------------------------------------

    /** $code = gerade angezeigter Kopplungscode oder ''; $url = https://<Servername>, $qr = QR-Code als SVG. */
    public function handy(string $code, string $url, callable $qr): string {
        $o = '';
        if (!$this->an) $o .= '<section class="card"><p>„Unterwegs“ ist ausgeschaltet. Was noch auf einem Handy liegt, kann es weiter abgeben.</p></section>';
        elseif ($this->darf) $o .= $this->koppeln($code, $url, $qr);
        $alle = $this->u?->handys($this->admin ? 0 : $this->uid) ?? [];
        if ($alle) {
            $o .= '<section class="card uw-handys"><h2>' . ($this->admin ? 'Gekoppelte Handys' : 'Ihre Handys') . '</h2><ul>';
            foreach ($alle as $h) $o .= $this->zeile($h);
            $o .= '</ul><p class="muted">Verloren? Hier sperren und zusätzlich über „Wo ist?“ von Apple bzw. „Mein Gerät finden“ von Google. Eine Sperre wirkt erst, wenn das Handy die Praxis erreicht.</p></section>';
        }
        return $o !== '' ? $o : '<section class="card"><p>Für das eigene Handy fehlt Ihnen das Recht „Hausbesuche aufs eigene Handy mitnehmen“ (Einrichtung → Benutzer und Gruppen).</p></section>';
    }

    private function koppeln(string $code, string $url, callable $qr): string {
        $ziel = $url . Unterwegs::PFAD;
        if ($code === '') return '<section class="card uw-koppeln"><h2>Hausbesuche aufs Handy</h2><p>Die Besuche von heute mitnehmen, auch ohne Netz. Notizen und Haken kommen in die Praxis, sobald das Handy sie wieder erreicht.</p>'
            . $this->form('handy-koppeln', [], '<button class="primary mit-icon">' . V::icon('qr') . 'Handy koppeln</button>', ' data-nicht-merken') . '<p class="muted"><a class="ziel" href="/hilfe/unterwegs">Anleitung</a></p></section>';
        $svg = $qr($ziel);
        return '<section class="card uw-koppeln"><h2>Handy koppeln</h2><ol class="uw-schritte"><li><strong>Handy ins WLAN der Praxis.</strong></li>'
            . '<li><strong>Diese Seite am Handy öffnen.</strong> Mit der Kamera scannen oder eintippen: <code>' . V::h($ziel) . '</code>' . ($svg ? '<br><img class="qr" alt="QR-Code: Unterwegs am Handy öffnen" src="data:image/svg+xml;base64,' . base64_encode($svg) . '">' : '') . '</li>'
            . '<li><strong>Am iPhone: Teilen → „Zum Home-Bildschirm“.</strong> Danach das Symbol „Unterwegs“ öffnen.</li>'
            . '<li><strong>Dort diesen Code eintippen.</strong><p class="uw-code" data-uw-code>' . V::h($code) . '</p><p class="muted">Gilt 10 Minuten und nur einmal.</p></li>'
            . '<li><strong>Einen eigenen Code festlegen.</strong> Nicht den Code des iPhones nehmen. Acht Ziffern sind besser als sechs.</li></ol>'
            . '<p class="muted">Der Code schützt, wenn jemand Ihr entsperrtes Handy nimmt. Gegen Profis schützt er allein nicht. Ein verlorenes Handy deshalb sofort hier sperren.</p><p><a class="button secondary" href="' . self::PFAD . '?ansicht=handy">Fertig</a></p></section>';
    }

    private function zeile(array $h): string {
        $t = $h['tour'];
        $klein = ['gekoppelt ' . Zeiten::lang(date('Y-m-d', $h['seit'])), 'zuletzt gemeldet ' . self::wann($h['zuletzt'])];
        if ($t) $klein[] = $t['ablauf'] < time() ? 'vom Handy noch nichts zurück' : ($t['anzahl'] === 1 ? '1 Besuch' : $t['anzahl'] . ' Besuche') . ' darauf bis ' . self::wann($t['ablauf']);
        $marke = $h['stand'] === 'gesperrt' ? '<span class="tag err">gesperrt</span>' : ($t && $t['ablauf'] < time() ? '<span class="tag warn">nichts zurück</span>' : '');
        return '<li><span><strong>' . V::h($h['name'] . ($this->admin ? ' von ' . $h['wer'] : '')) . '</strong> ' . $marke . '<small>' . V::h(implode(' · ', $klein)) . '</small>'
            . ($h['stand'] === 'gesperrt' ? '<small>Gelöscht wird, sobald das Handy die Praxis erreicht.</small>' : '')
            . ($h['unlesbar'] > 0 ? '<small class="uw-warnung">' . ($h['unlesbar'] === 1 ? '1 Eintrag' : $h['unlesbar'] . ' Einträge') . ' nicht lesbar. Bitte am Handy nachsehen.</small>' : '') . '</span>'
            . ($h['stand'] === 'aktiv' ? $this->form('handy-sperren', ['handy' => $h['id']], '<button class="danger" data-loeschen="Handy sperren?">Sperren</button>') : '') . '</li>';
    }

    // ---- Vom Handy ------------------------------------------------------------------------------------------------------------

    /** Am Besuch: wer ihn gerade dabei hat. */
    public function dabei(int $besuch): string {
        $o = '';
        foreach ($this->u?->dabei($besuch) ?? [] as $d) $o .= '<p class="uw-dabei' . ($d['fehlt'] ? ' uw-warnung' : '') . '">' . V::icon('hausbesuch') . V::h($d['text']) . '</p>';
        return $o;
    }

    /** Oben auf der Seite Hausbesuche: was noch niemand angesehen hat. Berichte des Besuchs, der gerade offen ist ($besuch), stehen dort. */
    public function offene(int $besuch): string {
        $l = array_values(array_filter($this->b?->offene() ?? [], static fn(array $b): bool => $b['besuch'] === 0 || $b['besuch'] !== $besuch));
        $fehlt = $this->u?->ueberfaellig() ?? 0;
        $o = $fehlt > 0 ? '<p class="uw-dabei uw-warnung">' . ($fehlt === 1 ? '1 Handy hat' : $fehlt . ' Handys haben') . ' Besuche von gestern noch nicht zurückgemeldet.' . ($this->reiter() ? ' <a href="' . self::PFAD . '?ansicht=handy">Ansehen</a>' : '') . '</p>' : '';
        if (!$l) return $o;
        $o .= '<section class="card uw-offen"><h2>Vom Handy <span class="badge">' . count($l) . '</span></h2>';
        foreach ($l as $b) $o .= $b['besuch'] === 0 ? $this->bericht($b, true)
            : '<p class="uw-kurz"><a href="' . V::h(self::PFAD . '?id=' . $b['besuch']) . '">' . V::h($b['m']['besuch']['name'] ?? 'Besuch') . '</a> <span class="muted">' . V::h($b['wer'] . ' · ' . self::wann($b['zeit'])) . '</span></p>';
        return $o . '</section>';
    }

    /** Karten „Vom Handy“ an einem Besuch. */
    public function amBesuch(int $besuch): string {
        $o = '';
        foreach ($this->b?->zumBesuch($besuch) ?? [] as $b) $o .= '<section class="card uw-bericht">' . $this->bericht($b, false) . '</section>';
        return $o;
    }

    private function bericht(array $b, bool $ohne): string {
        $m = $b['m'];
        $o = '<div class="uw-kopf"><strong>' . ($ohne ? 'Vom Handy, ohne Besuch' : 'Vom Handy') . '</strong> <span class="muted">' . V::h($b['wer'] . ' · ' . self::wann($b['zeit'])) . '</span>'
            . ($b['stand'] === 'uebernommen' ? ' <span class="tag ok">übernommen</span>' : '') . '</div>';
        if (!$m) return $o . '<p class="error">Der Eintrag ist nicht lesbar.</p>';
        if ($ohne) $o .= '<p><strong>' . V::h($m['besuch']['name']) . '</strong>' . ($m['besuch']['geb'] !== '' ? ', geb. ' . Zeiten::lang($m['besuch']['geb']) : '') . '<br><span class="muted">Diesen Besuch gibt es in der Praxis nicht mehr.' . ($m['erledigt'] > 0 ? ' Am Handy erledigt ' . self::wann($m['erledigt']) . '.' : '') . '</span></p>';
        if ($b['gesperrt']) $o .= '<p class="uw-warnung">Vom gesperrten oder neu gekoppelten Handy, bitte prüfen. Am Besuch wurde nichts geändert.' . ($m['erledigt'] > 0 && !$ohne ? ' Am Handy erledigt ' . self::wann($m['erledigt']) . '.' : '') . '</p>';
        foreach ($b['hinweise'] as $h) $o .= '<p class="uw-hinweis">' . V::h($h) . '</p>';
        foreach ($b['frueher'] as $f) $o .= '<div class="uw-frueher">' . $this->teile($f['m'] ?? []) . '<p class="muted">Übernommen ' . V::h(self::wann((int)($f['zeit'] ?? 0)) . (($f['wer'] ?? '') !== '' ? ' · ' . $f['wer'] : '')) . '</p></div>';
        $o .= ($b['frueher'] ? '<h3>Nachtrag</h3>' : '') . $this->teile($m);
        if ($b['wunsch'] === 'erledigt') $o .= '<p class="muted">Für die Anmeldung: erledigt ' . V::h(self::wann($b['wunsch_zeit']) . ' · ' . $b['wunsch_wer']) . '</p>';
        $knoepfe = ($kopie = Handyberichte::kopie($m)) !== '' ? '<button type="button" class="secondary" data-copy="' . V::h($kopie) . '">Text kopieren</button>' : '';
        $doku = $b['besuch'] > 0 && Handyberichte::fuerDoku($m);
        $felder = ['bericht' => $b['id'], 'n' => $b['n'], 'id' => $b['besuch']];
        if ($b['stand'] !== 'uebernommen' && $doku) $knoepfe = $this->form('bericht-doku', $felder, '<button class="primary mit-icon">' . V::icon('bearbeiten') . 'In die Dokumentation</button>') . $knoepfe . $this->form('bericht-uebernommen', $felder, '<button class="secondary">Nur abhaken</button>');
        elseif ($b['stand'] !== 'uebernommen') $knoepfe .= $this->form('bericht-uebernommen', $felder, '<button class="primary mit-icon">' . V::icon('haken') . 'Übernommen</button>');
        else $o .= '<p class="muted">Übernommen ' . V::h(self::wann($b['geprueft_zeit']) . ($b['geprueft_wer'] !== '' ? ' · ' . $b['geprueft_wer'] : '')) . '</p>';
        foreach ($b['passende'] as $p) $knoepfe .= $this->form('bericht-zuordnen', ['bericht' => $b['id'], 'id' => $p['id']], '<button class="secondary">Zu: ' . V::h($p['text']) . '</button>');
        return $o . ($knoepfe !== '' ? '<div class="uw-knoepfe">' . $knoepfe . '</div>' : '');
    }

    private function teile(array $m): string {
        $o = '';
        foreach (Handyberichte::teile($m) as [$titel, $text]) $o .= '<div class="hb-feld' . ($titel === 'Bitte prüfen' ? ' uw-warnung' : '') . '"><span class="hb-titel">' . V::h($titel) . '</span><p class="hb-text">' . nl2br(V::h($text)) . '</p></div>';
        return $o !== '' ? $o : '<p class="muted">Ohne Text.</p>';
    }

    /** Wünsche vom Handy für die Liste „Für die Anmeldung“. @return list<string> Zeilen */
    public function wuensche(): array {
        $o = [];
        foreach ($this->b?->wunschliste() ?? [] as $b) $o[] = '<li><span><strong>' . V::h(implode(' · ', Handyberichte::wuensche($b['m']))) . '</strong><small>' . ($b['besuch'] > 0 ? '<a href="' . V::h(self::PFAD . '?id=' . $b['besuch']) . '">' . V::h($b['m']['besuch']['name'] ?? '') . '</a>' : V::h($b['m']['besuch']['name'] ?? ''))
            . ' · vom Handy ' . V::h(self::wann($b['zeit']) . ' · ' . $b['wer']) . '</small></span>' . $this->form('wunsch-erledigt', ['bericht' => $b['id']], '<button class="secondary mit-icon">' . V::icon('haken') . 'Erledigt</button>') . '</li>';
        return $o;
    }

    // ---- Einstellungen (nur Admin) --------------------------------------------------------------------------------------------

    public function einstellungen(string $einheit): string {
        if (!$this->admin) return '';
        $n = $this->u?->gekoppelt() ?? 0;
        return '<section class="card hb-neu" id="unterwegs"><h2>Unterwegs am Handy</h2><p>Hausbesuche von heute aufs eigene Handy mitnehmen, auch ohne Netz. Mitnehmen darf, wer unter Einrichtung → Benutzer und Gruppen das Recht dazu hat. Bitte vor der ersten Fahrt <a href="/hilfe/unterwegs#probe">einmal im Flugmodus ausprobieren</a>.</p>'
            . $this->form('unterwegs', [], V::checkbox('an', '1', 'Eingeschaltet', $this->an) . '<label>Blutzucker in<select name="einheit">' . implode('', array_map(static fn(string $e): string => '<option' . ($e === $einheit ? ' selected' : '') . '>' . $e . '</option>', ['mg/dl', 'mmol/l'])) . '</select></label>'
            . '<p class="muted">Ausschalten sperrt alle Handys' . ($n > 0 ? ' (jetzt ' . $n . ')' : '') . '. Was noch darauf liegt, kommt weiter in die Praxis.</p><button class="primary" type="submit">Speichern</button>') . '</section>';
    }
}
