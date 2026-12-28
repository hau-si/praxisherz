<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Karte „Dokumentation“ am Hausbesuch, Liste „Noch nicht in der Akte“, Textbausteine in den Einstellungen und Ausdruck. Nur Ausgabe; Regeln in Besuchsdoku, Aktionen „doku-*“ in
 * Web::hausbesuche(), Speichern beim Tippen und „In die Akte schreiben“ (über das Modul Telefon) in core.js (data-hb-doku).
 */
final class BesuchsdokuSeite {
    private const PFAD = HausbesuchSeite::PFAD;
    private const EINGABE = ['rr' => ['135/80', 'text'], 'puls' => ['', 'numeric'], 'spo2' => ['', 'numeric'], 'temp' => ['', 'decimal'], 'bz' => ['', 'decimal']];

    /** Eingaben, die nicht gespeichert werden konnten, und was inzwischen dort steht (DokuKonflikt); von Web gesetzt. */
    public array $eingabe = [];
    public array $andere = [];

    /** $akte = CSRF-Marke des Moduls Telefon, das in die Akte schreibt; '' = Modul oder Recht fehlt. $einheit = Blutzucker in dieser Praxis. */
    public function __construct(private Hausbesuche $h, private Besuchsdoku $d, private string $csrf, private string $akte, private string $einheit) {}

    private function form(string $aktion, array $felder, string $inhalt, string $extra = ''): string {
        $o = '<form method="post" action="' . self::PFAD . '"' . $extra . '>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . V::h($aktion) . '">';
        foreach ($felder as $k => $v) $o .= '<input type="hidden" name="' . $k . '" value="' . V::h((string)$v) . '">';
        return $o . $inhalt . '</form>';
    }

    private static function wann(int $zeit): string {
        $tag = date('Y-m-d', $zeit);
        return ($tag === Zeiten::heute() ? 'heute' : ($tag === Zeiten::plus(Zeiten::heute(), -1) ? 'gestern' : Zeiten::kurz($tag))) . ' ' . date('H:i', $zeit);
    }

    // ---- Am Besuch ------------------------------------------------------------------------------------------------------------

    public function karte(int $besuch): string {
        $fertig = $this->d->fertige($besuch);
        $z = $this->d->offen($besuch);
        $o = '<section class="card hb-doku" id="doku"><div class="kartenkopf"><h2>Dokumentation</h2>' . ($fertig || $z ? '<a class="ib" href="' . V::h(self::PFAD . '/druck?doku=' . $besuch) . '" target="_blank" rel="noopener" title="Dokumentation drucken" aria-label="Dokumentation drucken">' . V::icon('drucken') . '</a>' : '') . '</div>';
        foreach ($fertig as $f) $o .= $this->steht($f);
        if ($z && $z['stand'] !== 'offen') return $o . $this->gesperrt($z) . '</section>';
        $form = $this->felder($besuch, $z);
        // Nach dem Schreiben ist ein Nachtrag selten: zugeklappt, bis jemand ihn braucht
        if ($fertig && !$z && !$this->eingabe) $form = '<details class="hb-platzform"><summary>Nachtrag schreiben</summary>' . $form . '</details>';
        elseif ($fertig) $form = '<h3>Nachtrag</h3>' . $form;
        return $o . $form . '</section>';
    }

    private static function text(array $d): string {
        if (isset($d['unlesbar'])) return '<p class="error">Die Dokumentation ist nicht lesbar. Bitte dem Admin Bescheid geben.</p>';
        $o = '';
        foreach (Besuchsdoku::texte($d) as $k => $t) $o .= '<div class="hb-feld"><span class="hb-titel">' . Besuchsdoku::FELDER[$k] . '</span><p class="hb-text">' . nl2br(V::h($t)) . '</p></div>';
        return $o;
    }

    private static function kopieren(array $d): string { return '<button type="button" class="secondary" data-copy="' . V::h(Besuchsdoku::alsText($d)) . '">Text kopieren</button>'; }

    private function steht(array $f): string {
        return '<div class="hb-doku-fertig"><p class="hb-text"><span class="tag ok">in der Akte</span> <span class="muted">' . V::h(self::wann($f['seit']) . ($f['fertig_wer'] !== '' ? ' · ' . $f['fertig_wer'] : '') . ($f['weg'] === 'hand' ? ' · von Hand eingetragen' : '')) . '</span></p>'
            . ($f['meldung'] !== '' ? '<p class="uw-hinweis">' . V::h($f['meldung']) . '</p>' : '') . self::text($f['d'])
            . '<p class="muted">Wird hier am ' . Zeiten::lang(date('Y-m-d', $f['seit'] + $this->h->einstellungen()['doku'] * 86400)) . ' gelöscht.</p></div>';
    }

    /** Unterwegs in die Akte: nur ansehen. core.js fragt das Modul nach dem Stand (data-hb-akte-stand). */
    private function gesperrt(array $z): string {
        $unklar = $z['stand'] === 'unklar' || ($this->akte === '' && $z['stand'] === 'schreibt' && time() - $z['seit'] > Besuchsdoku::FRIST);
        $o = '<div data-hb-akte-stand="' . V::h($z['stand']) . '" data-doku="' . V::h($z['kennung']) . '" data-n="' . $z['n'] . '" data-alter="' . max(0, time() - $z['seit']) . '" data-id="' . $z['besuch'] . '" data-csrf="' . V::h($this->csrf) . '" data-modul="' . V::h($this->akte) . '">';
        if ($unklar) {
            $o .= '<div class="hb-frage" role="group" aria-label="Steht der Eintrag in T2med?"><p><strong>Steht der Eintrag in T2med?</strong></p><p>' . V::h($z['meldung'] !== '' ? $z['meldung'] : 'Ob T2med gespeichert hat, ist nicht sicher. Bitte in der Akte nachsehen, sonst steht es dort doppelt.') . '</p><div class="uw-knoepfe">'
                . ($this->akte !== '' ? '<button type="button" class="primary" data-hb-akte-antwort="ja">Ja</button><button type="button" class="secondary" data-hb-akte-antwort="nein">Nein, erneut schreiben</button>'
                    : $this->form('doku-stand', ['id' => $z['besuch'], 'doku' => $z['kennung'], 'stand' => 'fertig'], '<button class="primary">Ja</button>') . $this->form('doku-stand', ['id' => $z['besuch'], 'doku' => $z['kennung'], 'stand' => 'offen'], '<button class="secondary">Nein</button>')) . '</div></div>';
        } else $o .= '<p class="hb-text"><span class="tag warn">' . ($z['stand'] === 'unterwegs' ? 'unterwegs in die Akte' : 'wird geschrieben') . '</span> <span class="muted">seit ' . V::h(self::wann($z['seit'])) . '</span></p>' . ($z['meldung'] !== '' ? '<p class="muted">' . V::h($z['meldung']) . '</p>' : '');
        $klemmt = !$unklar && time() - $z['seit'] > Besuchsdoku::FRIST ? '<details class="hb-platzform"><summary>Dauert zu lange?</summary><p class="muted">Bitte in T2med nachsehen und hier antworten.</p><div class="uw-knoepfe">' . $this->form('doku-stand', ['id' => $z['besuch'], 'doku' => $z['kennung'], 'stand' => 'fertig'], '<button class="secondary">Steht in T2med</button>')
            . $this->form('doku-stand', ['id' => $z['besuch'], 'doku' => $z['kennung'], 'stand' => 'offen', 'text' => 'Bitte noch einmal in die Akte schreiben.'], '<button class="secondary" data-frage="Steht sicher nicht in T2med?">Steht nicht dort</button>') . '</div></details>' : '';
        return $o . '<p class="hb-stand" role="status" data-hb-stand></p>' . self::text($z['d']) . '<div class="uw-knoepfe">' . self::kopieren($z['d']) . '</div>' . $klemmt . '</div>';
    }

    private function felder(int $besuch, ?array $z): string {
        $d = $z['d'] ?? Besuchsdoku::leer();
        if (isset($d['unlesbar'])) return self::text($d);
        $war = Besuchsdoku::flach($d);
        $wert = fn(string $k): string => is_string($this->eingabe[$k] ?? null) ? $this->eingabe[$k] : $war[$k];
        $anders = fn(string $k): string => isset($this->andere[$k]) ? '<p class="uw-hinweis">Inzwischen steht hier: ' . ($this->andere[$k] === '' ? '(leer)' : nl2br(V::h($this->andere[$k]))) . '<br>Beim Speichern gilt Ihr Text.</p>' : '';
        $bausteine = $this->h->einstellungen();
        $o = '';
        foreach ($war as $k => $w) $o .= '<input type="hidden" name="vorher[' . $k . ']" value="' . V::h($w) . '">';
        $feld = function (string $k, int $zeilen) use ($wert, $anders, $bausteine): string {
            $f = '<div class="hb-feld" data-hb-dokufeld="' . $k . '"><label class="hb-titel" for="hb-d-' . $k . '">' . Besuchsdoku::FELDER[$k] . '</label><textarea id="hb-d-' . $k . '" name="' . $k . '" rows="' . $zeilen . '" maxlength="' . Besuchsdoku::TEXT_MAX . '">' . V::h($wert($k)) . '</textarea>' . $anders($k);
            $chips = '';
            foreach (in_array($k, Besuchsdoku::BAUSTEINE, true) ? Besuchsdoku::bausteine($bausteine[$k]) : [] as [$kurz, $text]) $chips .= '<button type="button" class="vg-chip" data-hb-baustein="hb-d-' . $k . '" data-text="' . V::h($text) . '" title="' . V::h($text) . '">' . V::h($kurz) . '</button>';
            return $f . ($chips !== '' ? '<span class="vg-chips" role="group" aria-label="Textbausteine ' . Besuchsdoku::FELDER[$k] . '">' . $chips . '</span>' : '') . '</div>';
        };
        $o .= $feld('anamnese', 3) . '<fieldset class="hb-feld"><legend class="hb-titel">Werte</legend><div class="hb-werte">';
        foreach (Handyberichte::WERTE as $k => [$name, $einheit]) $o .= '<label data-hb-dokufeld="' . $k . '">' . $name . ' <small>' . ($k === 'bz' ? ($war['bz'] !== '' ? $d['einheit'] : $this->einheit) : $einheit) . '</small><input name="' . $k . '" maxlength="12" autocomplete="off" inputmode="' . self::EINGABE[$k][1] . '" placeholder="' . self::EINGABE[$k][0] . '" value="' . V::h($wert($k)) . '"></label>' . $anders($k);
        $o .= '</div></fieldset>' . $feld('befund', 4) . $feld('therapie', 3) . $feld('notiz', 2);
        $o .= '<div class="uw-knoepfe hb-doku-fuss"><button type="submit" class="secondary">Speichern</button>'
            . ($this->akte !== '' ? '<button type="button" class="primary mit-icon" data-hb-akte="' . V::h($this->akte) . '">' . V::icon('herz') . 'In die Akte schreiben</button>' : '') . '<span class="hb-stand muted" role="status" data-hb-stand>' . ($z && $z['meldung'] === '' ? V::h('Gespeichert ' . self::wann($z['zeit']) . ($z['wer'] !== '' ? ' · ' . $z['wer'] : '')) : '') . '</span></div>'
            . ($z && $z['meldung'] !== '' ? '<p class="error">Noch nicht in der Akte. ' . V::h($z['meldung']) . '</p>' : '');
        $o = $this->form('doku-speichern', ['id' => $besuch, 'doku' => $z['kennung'] ?? '', 'n' => $z['n'] ?? 0], $o, ' class="hb-form" data-hb-doku data-nicht-merken');
        if ($this->akte === '') $o .= '<p class="muted">In die Akte schreibt das Modul Telefon. Dafür brauchen Sie dort das Recht für Anliegen.</p>';
        if (!$z || implode('', $war) === '') return $o;
        return $o . '<details class="hb-platzform"><summary>Von Hand eintragen oder verwerfen</summary><div class="uw-knoepfe">' . self::kopieren($d)
            . $this->form('doku-hand', ['id' => $besuch, 'doku' => $z['kennung'], 'n' => $z['n']], '<button class="secondary" data-frage="Schon in T2med eingetragen?">Steht in T2med</button>')
            . $this->form('doku-weg', ['id' => $besuch, 'doku' => $z['kennung'], 'n' => $z['n']], '<button class="danger" data-loeschen="Dokumentation verwerfen?">Verwerfen</button>') . '</div></details>';
    }

    // ---- Übersicht ------------------------------------------------------------------------------------------------------------

    /** Oben auf der Seite: was nach dem Besuch noch nicht in der Akte steht. Steht der Besuch gerade offen da ($besuch), fehlt er hier. */
    public function liegen(int $besuch): string {
        $l = array_values(array_filter($this->d->liegen(), static fn(array $z): bool => $z['besuch'] === 0 || $z['besuch'] !== $besuch));
        if (!$l) return '';
        $o = '<section class="card uw-offen" id="akte"><h2>Noch nicht in der Akte <span class="badge">' . count($l) . '</span></h2>';
        foreach ($l as $z) {
            $klein = ' <span class="muted">' . V::h(self::wann($z['zeit']) . ($z['wer'] !== '' ? ' · ' . $z['wer'] : '')) . '</span>' . ($z['stand'] === 'unklar' ? ' <span class="tag err">bitte nachsehen</span>' : '');
            $name = V::h($z['d']['name'] !== '' ? $z['d']['name'] : 'Besuch');
            if ($z['besuch'] > 0) { $o .= '<p class="uw-kurz"><a href="' . V::h(self::PFAD . '?id=' . $z['besuch'] . '&ansicht=erledigt#doku') . '">' . $name . '</a>' . $klein . '</p>'; continue; }
            $o .= '<div><p class="uw-kurz"><strong>' . $name . '</strong>' . ($z['d']['geb'] !== '' ? ', geb. ' . Zeiten::lang($z['d']['geb']) : '') . $klein . '<br><span class="muted">Diesen Besuch gibt es nicht mehr. Bitte von Hand in T2med eintragen.</span></p>' . self::text($z['d']) . '<div class="uw-knoepfe">' . self::kopieren($z['d'])
                . ($z['stand'] === 'offen' ? $this->form('doku-hand', ['doku' => $z['kennung'], 'n' => $z['n']], '<button class="primary">Steht in T2med</button>') . $this->form('doku-weg', ['doku' => $z['kennung'], 'n' => $z['n']], '<button class="danger" data-loeschen="Dokumentation verwerfen?">Verwerfen</button>')
                    : $this->form('doku-stand', ['doku' => $z['kennung'], 'stand' => 'fertig'], '<button class="primary">Steht in T2med</button>') . $this->form('doku-stand', ['doku' => $z['kennung'], 'stand' => 'offen'], '<button class="secondary">Steht nicht dort</button>')) . '</div></div>';
        }
        return $o . '</section>';
    }

    // ---- Einstellungen, Druck -------------------------------------------------------------------------------------------------

    public function einstellung(array $eingabe): string {
        $e = $this->h->einstellungen();
        $w = static fn(string $k, string $sonst): string => is_string($eingabe[$k] ?? null) ? $eingabe[$k] : $sonst;
        $o = '<div class="form-zwei">';
        foreach (Besuchsdoku::BAUSTEINE as $k) $o .= '<label>' . Besuchsdoku::FELDER[$k] . ', je Zeile einer<textarea name="' . $k . '" rows="9">' . V::h($w($k, implode("\n", $e[$k]))) . '</textarea></label>';
        return '<section class="card hb-neu" id="textbausteine"><h2>Textbausteine beim Hausbesuch</h2><p>So schreiben: <strong>Kurz | Text</strong>. Auf dem Knopf steht das Kurze, in die Dokumentation kommt der Text. Am Handy gelten sie nach dem nächsten Holen der Besuche.</p>'
            . $this->form('doku-einst', [], $o . '<label>Dokumentation löschen, nachdem sie in der Akte steht (Tage)<input type="number" name="doku" min="14" max="365" required value="' . V::h($w('doku', (string)$e['doku'])) . '"></label></div>'
            . '<p class="muted">Was noch nicht in der Akte steht, wird nie von selbst gelöscht. Diese Vorschläge hat niemand fachlich geprüft, bitte an Ihre Praxis anpassen.</p><button class="primary" type="submit">Speichern</button>') . '</section>';
    }

    /** Ausdruck der Dokumentation eines Besuchs. */
    public function druck(int $besuch, string $praxis): string {
        $b = $this->h->besuch($besuch) ?? throw new Problem('Diesen Besuch gibt es nicht mehr.', 404);
        $z = $this->d->offen($besuch);
        $alle = [...$this->d->fertige($besuch), ...($z ? [$z] : [])];
        $o = '';
        foreach ($alle as $i => $x) {
            $t = Besuchsdoku::texte($x['d']);
            if (!$t) continue;
            $o .= '<section>' . ($i > 0 ? '<h2>Nachtrag</h2>' : '');
            foreach ($t as $k => $text) $o .= '<h3>' . Besuchsdoku::FELDER[$k] . '</h3><p>' . nl2br(V::h($text)) . '</p>';
            $o .= '<p class="klein">' . V::h(($x['wer'] !== '' ? $x['wer'] . ', ' : '') . date('d.m.Y H:i', $x['zeit']) . ($x['stand'] === 'fertig' ? ' · in der Akte' : ' · noch nicht in der Akte')) . '</p></section>';
        }
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Hausbesuch – ' . V::h($praxis !== '' ? $praxis : 'Praxisherz') . '</title><link rel="stylesheet" href="' . V::datei('hausbesuche-druck.css') . '"><script src="' . V::datei('core.js') . '" defer></script></head><body>'
            . '<p class="leiste"><button type="button" data-print>Drucken</button> <a href="' . V::h(self::PFAD . '?id=' . $besuch . ($b['stand'] === 'offen' ? '' : '&ansicht=erledigt')) . '">Zurück</a></p>'
            . '<h1>Hausbesuch ' . ($b['stand'] === 'erledigt' ? date('d.m.Y H:i', Hausbesuche::besuchtAm($b)) : 'bei') . '</h1><p><strong>' . V::h($b['name']) . '</strong>' . ($b['e']['geburt'] !== '' ? ', geb. ' . Zeiten::lang($b['e']['geburt']) : '') . '</p>' . ($o !== '' ? $o : '<p>Es steht noch nichts da.</p>') . '</body></html>';
    }
}
