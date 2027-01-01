<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Startseite: oben der nächste freie Termin (für den Patienten im Kopf der Seite), darunter die Tagesliste und der nächste Termintag. */
final class TagAnsicht extends Ansicht {
    private static bool $sms = false;
    /** @var array<int,true> Termine, deren Patient vom Verzug schon weiß */
    private static array $informiert = [];
    /** @var array<int,bool> Termine, deren Patient auch ab morgen einen hat (Bon::amTag) */
    private static array $kommt = [];
    /** Nur der erste Wartende bekommt den grünen Knopf. */
    private static bool $erster = true;

    /** @var array<string, array<string, array<int, array<string,string>>>> Online::warum() für die gezeigten Tage */
    private static array $warum = [];

    /** $wahl = Termin, der hervorgehoben wird; $trotz = abgesagter Termin, dessen Zeit inzwischen vergeben ist; $sperren = Formular „Zeit sperren“ offen („1“ oder „10:20-10:40“), $von = woche: danach dorthin zurück. */
    public static function seite(\PraxisherzModul $k, string $tag, int $wahl = 0, int $trotz = 0, string $sperren = '', string $von = ''): string {
        self::$sms = $k->nachrichtenBereit()['sms'];
        Terminbogen::einsammeln($k);
        Einladung::einsammeln($k);
        Laborauftrag::abgleichen($k);
        $paket = Oeffnung::paket($k);
        $p = Tagesplan::tag($k, $tag, $paket);
        $leer = !self::mitZeiten();
        if ($leer && !Speicher::zahl('SELECT COUNT(*) FROM termine WHERE tag >= ?', [min($tag, Zeit::heute())])) return self::ohneZeiten();
        $danach = Tagesplan::naechsterTag($k, $tag, $paket);
        self::$warum = Online::warum($k, array_values(array_filter([$tag >= Zeit::heute() ? $tag : null, $danach])), $paket);
        $sperren = $sperren !== '' && SperrAnsicht::geht($p) ? SperrAnsicht::formular($paket, $tag, $sperren, $von) : '';
        return self::zuKlaeren($k, $tag) . RegelnAnsicht::ansprechen($k) . ($tag === Zeit::heute() ? WartendeAnsicht::kasten($k) : '') . ($leer ? self::ohneZeiten() : self::schnell($k, $paket))
            . '<div class="kal-tage' . ($danach ? '' : ' allein') . '">' . self::liste($k, $p, $wahl, $trotz, $sperren) . ($danach ? self::naechster(Tagesplan::tag($k, $danach, $paket)) : '') . '</div>'
            . '<p hidden data-kal-stand="' . self::a('/stand') . '" data-kal-jetzt="' . self::stand($k) . '"></p>';
    }

    /** Prüfwert über alle Termine, gesperrten Tage und Zeiten: Ändert ihn jemand an einem anderen PC, lädt die Liste neu. Ohne Angaben zum Patienten. */
    public static function stand(\PraxisherzModul $k): string {
        $z = Speicher::zeile('SELECT COUNT(*) AS n, COALESCE(MAX(id), 0) AS m, COALESCE(SUM(fassung), 0) AS f FROM termine');
        return substr(hash('sha256', implode('.', array_map('strval', (array)$z)) . '|' . Zeit::heute() . '|' . Tagessperre::stand() . '|' . Laborauftrag::pruefwert($k) . '|' . Zeitsperre::stand() . '|' . Online::pruefwert($k) . '|' . Menue::pruefwert() . '|' . Erinnerungsanruf::pruefwert() . '|' . Verzug::pruefwert() . Erinnerung::pruefwert() . TagZeiten::pruefwert() . Terminlink::pruefwert() . Terminbogen::pruefwert() . Einladung::pruefwert() . Warteliste::pruefwert() . Ausfall::stand() . Klaerung::stand()), 0, 16);
    }

    // ---- Oben -------------------------------------------------------------------------------------------------------

    private static function zuKlaeren(\PraxisherzModul $k, string $tag): string {
        $o = AusfallAnsicht::kasten($k);
        $liste = static fn(array $z, callable $text): string => implode('', array_map(static fn(array $t): string => '<a href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id'] . '">' . self::h($text($t)) . '</a>', array_slice($z, 0, 6))) . (count($z) > 6 ? '<span>und ' . (count($z) - 6) . ' weitere</span>' : '');
        if (!empty(self::$r['kalender']) && Menue::nimmtAn() && Menue::eben() >= Menue::VIELE) $o .= '<div class="kal-hinweis err" role="note">' . self::ico('warnung') . '<div><strong>Ungewöhnlich viele Buchungen über das Telefonmenü.</strong> Bitte prüfen, ob sie echt sind.</div>' . self::menueKnopf(['von_tag' => Zeit::heute()]) . '</div>';
        $o .= self::klaeren($k);
        $o .= KlaerungAnsicht::tag($k, $tag);
        if ($ids = Nachricht::gescheitert()) {
            $z = array_map(static fn(int $i): array => (array)Speicher::zeile('SELECT id, tag, beginn FROM termine WHERE id = ?', [$i]), $ids);
            $o .= '<div class="kal-hinweis err" role="note">' . self::ico('sms') . '<div><strong>' . self::n(count($z), 'SMS', 'SMS') . ' nicht verschickt.</strong> Bitte anrufen oder noch einmal senden.<p class="kal-links">' . $liste($z, static fn(array $t): string => Zeit::kurz((string)$t['tag']) . ', ' . Zeit::uhrVon((int)$t['beginn'])) . '</p></div></div>';
        }
        if (!Oeffnung::paket($k)) $o .= '<div class="kal-hinweis" role="note">' . self::ico('warnung') . '<div>Urlaub, Feiertage und geschlossene Stunden sind hier nicht bekannt. Bitte selbst darauf achten und unter Praxis → Öffnungszeiten einmal speichern.</div></div>';
        if (!empty(self::$r['einstellen'])) $o .= ZeitenAnsicht::t2med(Oeffnung::paket($k), Zeit::heute());
        return $o;
    }

    /** Fälle nach einer Buchung auf der Homepage oder am Telefon und Terminlinks, die niemand benutzt hat: je Fall eine Zeile und ein Knopf. */
    private static function klaeren(\PraxisherzModul $k): string {
        $o = ''; $woher = [];
        foreach (Klaeren::offen() as $z) {
            $t = $z['termin'] ? Termine::eins($k, $z['termin']) : null;
            $text = self::h(Klaeren::text($z));
            if ($t && $z['grund'] === 'doppelt') {
                $andere = array_filter(Termine::fuerPatient($k, $t['patient'], true), static fn(array $x): bool => $x['id'] !== $t['id']);
                if (!$andere) { Klaeren::erledigt($z['id'], 'Praxisherz'); continue; }                // der andere ist abgesagt oder vorbei
                $text .= ': ' . implode(', ', array_map(static fn(array $x): string => '<a href="' . self::a('/?tag=' . $x['tag'] . '&id=' . $x['id']) . '#t' . $x['id'] . '">' . Zeit::kurz($x['tag']) . ', ' . $x['uhr'] . '</a>', $andere)) . '. Absagen geht am Termin.';
            }
            $wann = Zeit::kurz($z['tag']) . ', ' . $z['uhr'];
            $anruf = Klaeren::vomAnruf($z);
            if (!$anruf) $woher[$t && $t['menue'] ? 'Telefon' : 'der Homepage'] = true;
            $nr = $t ? ($anruf ? Erinnerungsanruf::ziel($k, $t + ['sicher' => 1])['nummer'] ?? '' : '') ?: ($t['handy'] ?: ($t['menue'] ? $t['rueckruf'] : '')) : '';
            $hoeren = $z['grund'] === 'telefon' && $t ? self::aufnahme($k, $t, 'button small') : '';
            $o .= '<li id="k' . $z['id'] . '"><div>' . ($t ? '<a href="' . self::a('/?tag=' . $z['tag'] . '&id=' . $t['id']) . '#t' . $t['id'] . '"><strong>' . $wann . '</strong></a> ' . self::name($t['name'], 'span') . ' ' : '<strong>Online gebucht um ' . $wann . ' Uhr.</strong> ') . $text . ($nr !== '' ? ' <span class="kal-nr" data-kal-p>' . ($t['handy'] !== '' && !$anruf ? 'Handynummer' : 'Nummer') . ': ' . self::h(self::nr($nr)) . '</span>' : '') . '</div><div class="kal-knoepfe">' . $hoeren
                . ($t ? (in_array($z['grund'], ['abstand', 'anruf_verlegen'], true) || str_starts_with($z['grund'], 'verschieben') ? ($z['grund'] === 'abstand' && Mehrere::mitDavor($t['id']) ? self::form('davor-verlegen', ['id' => $t['id'], 'von_tag' => $z['tag']], '<button class="small">Termin davor verlegen</button>', 'inline') : '<a class="button small" href="' . self::a('/verlegen?id=' . $t['id']) . '">Verlegen</a>') : '') : '<a class="button small" href="' . self::a('/vergeben?beginn=' . Zeit::punkt($z['tag'], (int)substr($z['uhr'], 0, 2) * 60 + (int)substr($z['uhr'], 3)) . '&trotz=einschieben') . '">Termin von Hand eintragen</a>' . self::form('klaeren-frei', ['id' => $z['id'], 'von_tag' => $z['tag']], '<button class="secondary small" data-frage="Hat sich niemand gemeldet?">Zeit freigeben</button>', 'inline'))
                . self::form('klaeren-erledigt', ['id' => $z['id'], 'von_tag' => $z['tag']], '<button class="secondary small">' . ($z['grund'] === 'doppelt' ? 'Beide so lassen' : (in_array($z['grund'], ['abstand', 'regel'], true) ? 'So lassen' : 'Erledigt')) . '</button>', 'inline') . '</div></li>';
        }
        $links = EinladungAnsicht::klaeren($k) . BuchungAnsicht::linkZeilen($k);
        return ($o . $links === '' ? '' : '<section class="kal-klaeren" id="klaeren"><h2>' . self::ico('warnung') . 'Bitte klären</h2>' . ($woher === [] ? '' : '<p>' . (!isset($woher['Telefon']) ? 'Von der Homepage.' : (count($woher) > 1 ? 'Von Homepage und Telefon.' : 'Vom Telefonmenü.')) . ' Am Telefon nie bestätigen, ob jemand Patient ist.</p>') . '<ul>' . $o . $links . '</ul></section>') . BuchungAnsicht::unterwegs();
    }

    /** Zeile „Online buchbar“ mit dem Notschalter: ein Klick, ohne Rückfrage. */
    public static function online(\PraxisherzModul $k, string $tag = ''): string {
        $z = Online::zustand($k);
        if ($z['art'] === 'aus') return '';
        $h = Online::halt();
        $felder = $tag !== '' ? ['von_tag' => $tag] : ['zurueck' => 'einstellungen'];
        $knopf = !$h ? (empty(self::$r['kalender']) ? '' : self::form('online-anhalten', $felder, '<button class="secondary small" title="Ab sofort bucht niemand mehr online. Schon gebuchte Termine bleiben.">Anhalten</button>', 'inline'))
            : ($h['grund'] === '' ? (empty(self::$r['kalender']) ? '' : self::form('online-weiter', $felder, '<button class="small">Wieder einschalten</button>', 'inline')) : (empty(self::$r['einstellen']) ? '<small>Einschalten kann, wer die Einstellungen ändern darf.</small>' : self::form('online-geprueft', $felder, '<button class="small">Geprüft, weiter</button>', 'inline')));
        return '<div class="kal-online ' . $z['art'] . '" role="note">' . self::ico($h ? 'anhalten' : 'bildschirm') . '<span>' . self::h($z['text']) . '</span>' . $knopf . '</div>';
    }

    /** Zeile „am Telefon buchbar“ mit dem Notschalter, wie online() */
    public static function menueZustand(\PraxisherzModul $k, string $tag = '', ?array $z = null): string {
        $z ??= Menue::zustand($k);
        if ($z['art'] === 'aus') return '';
        $link = self::telefonZiel($k, $z['ziel']);
        return '<div class="kal-online ' . $z['art'] . '" role="note">' . self::ico($z['art'] === 'halt' ? 'anhalten' : 'telefon') . '<span>' . self::h(($tag !== '' ? Menue::name() . ' am Telefon: ' : '') . $z['text']) . ($link !== '' ? ' <a href="' . self::h($link) . '">Im Telefon öffnen</a>' : '') . '</span>' . self::menueKnopf($tag !== '' ? ['von_tag' => $tag] : ['zurueck' => 'einstellungen']) . '</div>';
    }

    /** Notschalter für das Telefonmenü: ein Klick, ohne Rückfrage. */
    private static function menueKnopf(array $felder): string {
        if (empty(self::$r['kalender'])) return '';
        return Menue::halt() ? self::form('menue-weiter', $felder, '<button class="small">Wieder einschalten</button>', 'inline')
            : self::form('menue-anhalten', $felder, '<button class="secondary small" title="Ab sofort bucht niemand mehr am Telefon. Schon gebuchte Termine bleiben.">Anhalten</button>', 'inline');
    }

    /** Seite im Modul Telefon, die bei einem Zustand weiterhilft; '' = keine, oder diese Person öffnet das Telefon nicht */
    public static function telefonZiel(\PraxisherzModul $k, string $ziel): string {
        if ($ziel !== '') foreach ((array)($k->menue()['ids'] ?? []) as $href => $id) if ($id === 'telefon') return rtrim((string)$href, '/') . (['ablauf' => '/sprachmenue?b=e-akut#tf-bereich', 'start' => '/'][$ziel] ?? '/einstellungen');
        return '';
    }

    /** Online angebotene Zeit in der Woche: ein Klick holt sie und führt zum Vergeben. */
    public static function holenWoche(string $art, array $p, string $text): string {
        return str_replace('class="online"', 'class="online" title="' . $p['uhr'] . ' online angeboten: holen und vergeben" aria-label="' . $p['uhr'] . ' online angeboten, holen und vergeben"', self::holen($art, $p['beginn'], $text, '/vergeben?art=' . $art . '&beginn=' . $p['beginn'], 'online'));
    }

    /** Knopf, der eine online angebotene Zeit holt (kalender.js); $ziel = Seite danach, '' = die Zeit steht auf dieser Seite zur Wahl. */
    public static function holen(string $art, int $beginn, string $text, string $ziel = '', string $klasse = 'secondary small'): string {
        return '<button type="button" class="' . $klasse . '" data-kal-holen="' . self::a('/online/') . '" data-csrf="' . self::h(self::$csrf) . '" data-art="' . self::h($art) . '" data-beginn="' . $beginn . '" data-uhr="' . Zeit::uhrVon($beginn) . '" data-tag="' . Zeit::tagVon($beginn) . '"' . ($ziel !== '' ? ' data-ziel="' . self::a($ziel) . '"' : '') . '>' . $text . '</button>';
    }

    /** „Nächster freier …“: ein Klick für den Patienten im Kopf. Je Terminart ein Formular. */
    private static function schnell(\PraxisherzModul $k, array $paket): string {
        $arten = array_values(array_filter(Terminarten::liste(), static fn(array $a): bool => Zeitplan::hatZeiten((string)$a['kennung'])));
        $o = '<section class="card kal-schnell" data-kal-schnell>';
        if (count($arten) > 1) {
            $o .= '<div class="vg-chips kal-arten" role="group" aria-label="Terminart">';
            foreach ($arten as $i => $a) $o .= self::chip('radio', 'kal-art', (string)$a['kennung'], self::ico((string)$a['symbol']) . self::h((string)$a['name']), $i === 0, ' data-kal-art');
            $o .= '</div>';
        }
        $formulare = '';
        foreach ($arten as $i => $a) {
            $art = (string)$a['kennung'];
            $frei = Frei::naechste($art, $paket, 1);
            $anders = $frei ? Frei::naechste($art, $paket, 1, Zeit::plus($frei[0]['tag'], 1)) : [];
            $zu = $i ? ' hidden' : '';
            $o .= '<div class="kal-wann" data-kal-fuer="' . $art . '"' . $zu . '><small>Nächster freier Termin: ' . self::h((string)$a['name']) . '</small><strong>' . ($frei ? Zeit::nah($frei[0]['tag']) . ', ' . $frei[0]['uhr'] : 'In den nächsten 3 Monaten ist nichts frei') . '</strong></div>';
            $knopf = $frei ? '<div class="kal-knoepfe"><button class="primary mit-icon" name="beginn" value="' . $frei[0]['beginn'] . '">' . self::ico('plus') . ($frei[0]['tag'] === Zeit::heute() ? '' : Zeit::kurz($frei[0]['tag']) . ' ') . $frei[0]['uhr'] . ' eintragen</button>'
                . ($anders ? '<button class="secondary" name="beginn" value="' . $anders[0]['beginn'] . '">Lieber ' . (Zeit::abstand(Zeit::heute(), $anders[0]['tag']) < 7 ? strtok(Zeit::kurz($anders[0]['tag']), ' ') : Zeit::kurz($anders[0]['tag'])) . ' ' . $anders[0]['uhr'] . '</button>' : '') . '</div>' : '';
            if ($vorher = Online::fruehere($art, $frei ? $frei[0]['beginn'] : 0)) $o .= '<p class="kal-frueher" data-kal-fuer="' . $art . '"' . $zu . '>' . self::holen($art, $vorher['beginn'], 'Früher: ' . (($nah = Zeit::nah($vorher['tag'])) === 'heute' || $nah === 'Heute' ? '' : $nah . ', ') . $vorher['uhr'], '/vergeben?art=' . $art . '&beginn=' . $vorher['beginn'], 'link') . ' <small class="muted">online angeboten, wird erst geholt</small></p>';
            $chips = '';
            foreach (Terminarten::anliegen($art) as $x) $chips .= self::chip('checkbox', 'anliegen[]', (string)$x['id'], self::h((string)$x['name']));
            $formulare .= self::form('vergeben', ['terminart' => $art, 'kennung' => bin2hex(random_bytes(16))], VergebenAnsicht::patientFelder() . $knopf
                . '<div class="kal-dazu" data-kal-dazu hidden>' . ($chips !== '' ? '<div class="vg-chips" role="group" aria-label="Anlass (freiwillig)"><span class="muted">Anlass, freiwillig:</span>' . $chips . '</div>' : '')
                . '<div class="kal-dazu-zeile">' . (self::$sms ? VergebenAnsicht::smsHaken() : '') . '<a href="' . self::a('/vergeben?art=' . $art) . '">Mehr angeben (AU, Rezept, andere Zeit)</a></div>' . (self::$sms ? '<div data-kal-nummer></div>' : '') . '<div data-kal-meldungen></div></div>', 'kal-los', ' data-kal-fuer="' . $art . '" data-kal-form' . $zu);
        }
        return $o . $formulare . '</section>';
    }

    // ---- Tagesliste -------------------------------------------------------------------------------------------------

    /** Terminzeiten aller Terminarten zusammen, der Reihe nach. @param array<string,string> $zeiten */
    private static function zeiten(array $zeiten): string { return count($zeiten) < 2 ? implode('', $zeiten) : Zeit::zeitraeumeText(Zeitplan::verschmolzen(array_merge(...array_values(array_map(Zeit::zeitraeume(...), $zeiten))))); }

    private static function zahlen(array $p): string {
        $z = $p['zahlen'];
        $kein = count(array_filter($p['zeilen'], static fn(array $t): bool => $t['typ'] === 'termin' && $t['stand'] === 'nicht_erschienen' && Anruf::istAnruf($t)));      // „nicht erreicht“ ist kein verpasster Termin
        return implode(' · ', array_filter([self::zeiten($p['zeiten']) . ($p['zeiten'] ? ' Uhr' : ''), TagZeiten::ausnahme($p['tag'], $p), $p['zeiten'] ? '<strong>' . $z['frei'] . ' frei</strong>' : '', $z['luft'] ? $z['luft'] . ' Luft' : '', $z['online'] ? $z['online'] . ' online angeboten' : '', $z['fertig'] ? $z['fertig'] . ' fertig' : '', $z['da'] ? $z['da'] . ($z['da'] === 1 ? ' wartet' : ' warten') : '', $z['offen'] ? $z['offen'] . ' vergeben' : '', $z['weg'] > $kein ? $z['weg'] - $kein . ' nicht erschienen' : '', $kein ? $kein . ' nicht erreicht' : '']));
    }

    private static function zu(array $p): string {
        $o = '';
        foreach (array_filter([$p['zu'], ...$p['gesperrt']]) as $s) $o .= '<p class="kal-zu"><span class="tag warn">Geschlossen</span> ' . self::h($s) . '</p>';
        return $o;
    }

    /** Streifen „Für neue Termine gesperrt“ mit einem Klick zum Aufheben; bewusst einschieben geht weiter. */
    private static function sperre(array $p, array $paket): string {
        if (!$p['sperre'] || $p['tag'] < Zeit::heute()) return '';
        $erste = null;
        foreach (Terminarten::liste() as $a) foreach (Frei::tag((string)$a['kennung'], $p['tag'], $paket)['plaetze'] as $x) if ($x['grund'] === Tagessperre::GRUND && ($erste === null || $x['beginn'] < $erste[0])) $erste = [$x['beginn'], (string)$a['kennung']];
        return '<div class="kal-sperre" role="note">' . self::ico('schloss') . '<strong>' . Tagessperre::GRUND . '</strong>' . ($erste ? '<a href="' . self::a('/vergeben?art=' . $erste[1] . '&beginn=' . $erste[0] . '&trotz=einschieben') . '">Trotzdem einschieben</a>' : '')
            . self::form('tag-freigeben', ['tag' => $p['tag'], 'von_tag' => $p['tag']], '<button class="secondary small">Aufheben</button>', 'inline') . SperrAnsicht::draussen($p['haengt'], $p['haengt_bis']) . '</div>';
    }

    /** Die vier Zeiten als Knöpfe; ein Klick trägt den Verzug ein. */
    private static function verzugMinuten(int $jetzt = 0): string {
        $o = '';
        foreach (Verzug::MINUTEN as $m) $o .= $m === $jetzt ? '' : '<button class="vg-chip" name="minuten" value="' . $m . '">' . $m . '</button>';
        return self::form('verzug', ['von_tag' => Zeit::heute()], '<div class="vg-chips" role="group" aria-label="Minuten">' . $o . '<span>Minuten</span></div>');
    }

    /** „Wir liegen zurück“, solange heute noch jemand kommt. */
    private static function verzugKnopf(): string {
        if (empty(self::$r['kalender']) || !Verzug::an() || Verzug::heute() || !Verzug::kommtNoch()) return '';
        return '<details class="kal-verzug-wahl"><summary class="button secondary small mit-icon">' . self::ico('uhr') . 'Wir liegen zurück</summary><div><p>Wie lange etwa? Es geht noch keine SMS hinaus.</p>' . self::verzugMinuten() . '</div></details>';
    }

    /** Gelber Streifen: wie viel, seit wann, wer; darin die SMS an alle, die noch kommen, und wer angerufen werden muss. */
    private static function verzug(\PraxisherzModul $k): string {
        if (!($v = Verzug::heute())) return '';
        $darf = !empty(self::$r['kalender']);
        $l = Verzug::lage($k);
        self::$informiert = array_fill_keys($l['informiert'], true);
        $o = '<div class="kal-sperre kal-verzug" id="verzug" role="status">' . self::ico('uhr') . '<span><strong>Etwa ' . $v['minuten'] . ' Minuten Verzug</strong> seit ' . Zeit::uhrVon($v['seit']) . ($v['wer'] !== '' ? ' <small>(' . self::h($v['wer']) . ')</small>' : '') . '</span>'
            . ($darf ? '<div class="kal-knoepfe"><details class="kal-verzug-wahl"><summary class="button secondary small">Ändern</summary><div>' . self::verzugMinuten($v['minuten']) . '</div></details>' . self::form('verzug', ['minuten' => 0], '<button class="small">Aufgeholt</button>', 'inline') . '</div>' : '');
        $n = count($l['sms']);
        $schon = count($l['informiert']);
        $teile = '';
        if ($n && $darf) $teile .= '<details class="kal-verzug-sms"><summary>' . self::ico('sms') . ($n === 1 ? ($schon ? 'Noch einen' : 'Einen') : $n . ($schon ? ' weitere' : '')) . ' Patienten per SMS informieren</summary><div><p>' . ($n === 1 ? 'Text der SMS:' : 'Alle bekommen denselben Text:') . '</p><blockquote class="kal-wortlaut">' . self::h(Nachricht::verzugText($k, $v['minuten'])) . '</blockquote>'
            . '<p class="muted">An ' . implode(', ', array_map(static fn(array $t): string => $t['uhr'] . ' ' . self::name($t['name'], 'span'), $l['sms'])) . '</p>'
            . self::form('verzug-sms', ['minuten' => $v['minuten'], 'ids' => implode(',', array_column($l['sms'], 'id'))], '<button class="primary mit-icon">' . self::ico('senden') . self::n($n, 'SMS', 'SMS') . ' schicken</button>') . '</div></details>';
        if ($l['anrufen']) {
            $teile .= '<details class="kal-verzug-anruf"><summary>' . self::ico('anruf') . 'Bitte anrufen: ' . count($l['anrufen']) . '</summary><ul>';
            foreach ($l['anrufen'] as $z) {
                $t = $z['termin'];
                $nr = $t['handy'] !== '' ? $t['handy'] : (string)(((array)(Kontakt::eintrag($t['patient'])['telefone'] ?? []))[0] ?? '');
                $teile .= '<li><strong>' . $t['uhr'] . '</strong> ' . self::name($t['name'], 'span') . ($nr !== '' ? ' <a class="kal-nr" data-kal-p href="tel:' . self::h((string)preg_replace('/[^0-9+]/', '', $nr)) . '">' . self::h(self::nr($nr)) . '</a>' : '') . ' <small>' . self::h($nr === '' ? 'keine Telefonnummer' : $z['grund']) . '</small></li>';
            }
            $teile .= '</ul></details>';
        }
        if ($schon) $teile .= '<span class="kal-verzug-ok">' . self::ico('haken') . $schon . ' informiert</span>';
        return $o . ($teile !== '' ? '<div class="kal-verzug-teile">' . $teile . '</div>' : '') . '</div>';
    }

    /** Im Kopf des Tages: die Laborliste mit einem Klick, heute gleich die für den nächsten Praxistag (Laborliste::vorgabe); '' ohne Terminart zur Blutabnahme. */
    private static function laborliste(string $tag): string {
        if (Blutabnahme::fehlt()) return '';
        $heute = $tag === Zeit::heute(); $text = $heute ? 'Laborliste für den nächsten Praxistag' : 'Laborliste für diesen Tag';
        return '<a class="ib kal-zur-laborliste" href="' . self::a('/laborliste' . ($heute ? '' : '?tag=' . $tag)) . '" title="' . $text . '" aria-label="' . $text . '">' . self::ico('tropfen') . '</a>';
    }

    private static function liste(\PraxisherzModul $k, array $p, int $wahl, int $trotz, string $sperren): string {
        $tag = $p['tag'];
        $paket = Oeffnung::paket($k);
        $heute = Zeit::heute();
        if ($sperren !== '') self::$erster = false;      // ein grüner Knopf je Karte: hier „Sperren“, nicht „Fertig“
        $verzug = $tag === $heute ? self::verzug($k) : '';
        // Höchstens zwei Streifen stehen offen da, das Wichtigste zuerst; weitere als eine Zeile zum Aufklappen. „Online buchbar“ ist nur dann wichtig, wenn etwas nicht geht
        $online = $tag >= $heute && ($html = self::online($k, $tag)) !== '' ? [['satz' => Online::zustand($k)['text'], 'html' => $html]] : [];
        $laeuft = $online && Online::zustand($k)['art'] === 'an';
        if ($tag >= $heute && ($m = Menue::zustand($k))['art'] !== 'aus') {
            $html = self::menueZustand($k, $tag, $m); $s = [['satz' => Menue::name() . ' am Telefon: ' . $m['text'], 'html' => $html]];
            if (in_array($m['art'], ['an', 'grau'], true)) $ruhig = $s; else { if ($laeuft) { $ruhig = $online; $online = []; } $laeuft = false; $online = [...$s, ...$online]; }
        }
        $gesperrt = ($html = self::sperre($p, $paket)) !== '' ? [['satz' => Tagessperre::GRUND, 'html' => $html]] : [];
        $streifen = '';
        foreach ([...($laeuft ? [] : $online), ...$gesperrt, ...TagZeiten::streifen($k, $p), ...($laeuft ? $online : []), ...($ruhig ?? [])] as $i => $s) $streifen .= ($verzug === '' ? 0 : 1) + $i < 2 ? $s['html'] : '<details class="kal-streifen-zu"><summary>' . self::h($s['satz']) . '</summary>' . $s['html'] . '</details>';
        $o = '<section class="card kal-tag"><div class="zeitkopf"><h2>' . self::h(Zeit::titel($tag)) . '</h2>'
            . '<a class="ib" href="' . self::a('/?tag=' . Zeit::plus($tag, -1)) . '" title="Tag davor" aria-label="Tag davor">' . self::ico('zurueck') . '</a><a class="ib" href="' . self::a('/?tag=' . Zeit::plus($tag, 1)) . '" title="Tag danach" aria-label="Tag danach">' . self::ico('weiter') . '</a>'
            . ($tag !== $heute ? '<a class="button secondary small" href="' . self::a('/') . '">Heute</a>' : '')
            . '<form method="get" action="' . self::a('/') . '" class="kal-datum"><input type="date" name="tag" value="' . $tag . '" aria-label="Tag wählen" title="Tag wählen" data-kal-datum></form>'
            . '<a class="ib" href="' . self::a('/druck?tag=' . $tag) . '" target="_blank" rel="noopener" title="Tagesliste drucken" aria-label="Tagesliste drucken" data-tasten-druck>' . self::ico('drucken') . '</a>' . self::laborliste($tag) . self::auge() . '</div>'
            . '<div data-meldung-hier><div class="kal-zahlen-zeile">' . (($z = self::zahlen($p)) !== '' ? '<p class="kal-zahlen">' . $z . '</p>' : '') . ($tag === $heute ? self::verzugKnopf() : '') . AusfallAnsicht::knopf($p) . '</div>' . $verzug . '</div>' . self::tagesmarken(Mitanzeige::marken($paket, $tag, 'tag', $p['zu'] !== '', str_contains($streifen, 'nterbesetzt'))) . self::zu($p) . $streifen . $sperren;
        if (!$p['zeilen']) $o .= \PraxisherzModul::leer('kalender', $p['zu'] !== '' ? 'An diesem Tag gibt es keine Termine.' : ($p['zeiten'] ? (($p['sperre'] || $p['ausfall']) && $tag >= $heute ? 'An diesem Tag ist kein Termin vergeben.' : 'Alle Zeiten dieses Tages sind vorbei.') : 'An diesem Tag gibt es keine Terminzeiten.'));
        else {
            self::$kommt = Bon::amTag($k, $tag, array_values(array_filter($p['zeilen'], static fn(array $z): bool => $z['typ'] === 'termin')));
            $o .= '<ul class="kal-liste">';
            $linie = $tag !== $heute;
            $jetzt = Zeit::jetzt();
            $strich = '<li class="kal-jetzt"><span>' . Zeit::uhrVon($jetzt) . '</span></li>';
            foreach (Tagesplan::gebuendelt($p['zeilen']) as $i => $z) {
                if (!$linie && $z['beginn'] > $jetzt) { if ($i) $o .= $strich; $linie = true; }
                $o .= match ($z['typ']) { 'frei' => self::frei($z, $tag), 'online' => self::angeboten($z), 'telefon' => self::amTelefon($z), 'sperre' => SperrAnsicht::zeile($z, $tag, false, $paket), default => self::zeile($z, $wahl) };
            }
            $o .= '</ul>';
        }
        $weg = array_filter(Termine::amTag($k, $tag, true), static fn(array $t): bool => $t['stand'] === 'abgesagt');
        if ($weg) {
            $selbst = array_filter($weg, self::vomPatienten(...));
            $o .= '<details class="kal-weg"' . ($trotz || in_array($wahl, array_column($weg, 'id'), true) ? ' open' : '') . '><summary>' . count($weg) . ' abgesagt' . ($selbst ? ', ' . (count($selbst) === count($weg) ? '' : count($selbst) . ' davon ') . 'vom Patienten' : '') . '</summary><ul class="kal-liste">';
            foreach ($weg as $i => $t) {
                $kann = $t['ende'] > Zeit::jetzt();
                $sms = $t['sms'] && $t['sms']['stand'] === 'fehler' && $kann ? Kontakt::sms($t) : null;
                $o .= '<li class="kal-z weg" id="t' . $t['id'] . '"><span class="kal-uhr">' . $t['uhr'] . '</span><div class="kal-wer">' . self::name($t['name']) . self::smsZeile($t) . ($kann && !isset($selbst[$i]) && (($t['sms']['art'] ?? '') !== 'absage' || $t['sms']['stand'] === 'zurueck') && (!$t['verbund'] || BuchungAnsicht::smsAlle($t) === '') ? '<small class="muted">Absage ohne SMS</small>' : '') . (isset($selbst[$i]) ? '<small class="muted">vom Patienten abgesagt</small>' : '') . '</div><div class="kal-knoepfe">'
                    . ($sms && $sms['grund'] === '' ? self::form('sms', ['id' => $t['id'], 'nochmal' => 1], self::nummerHinweis($sms) . '<button class="secondary small"' . (($f = self::nummerFrage($sms)) !== '' ? ' data-frage="' . self::h($f) . '"' : '') . '>Absage noch einmal per SMS</button>', 'inline') : '')
                    . ($kann ? self::form('zurueckholen', ['id' => $t['id'], 'von_tag' => $tag] + ($trotz === $t['id'] ? ['einschieben' => 1] : []), '<button class="secondary small">' . ($trotz === $t['id'] ? 'Trotzdem einschieben' : 'Zurückholen') . '</button>', 'inline') : '') . '</div></li>';
            }
            $o .= '</ul></details>';
        }
        $geht = SperrAnsicht::geht($p);
        // Fußzeile: oben, was man öfter braucht, darunter das Seltene
        $oben = ($geht && $sperren === '' ? '<a class="button secondary small mit-icon" href="' . SperrAnsicht::adresse($tag) . '">' . self::ico('schloss') . 'Zeit sperren</a>' : '') . TagZeiten::fuss($k, $p);
        $unten = !$p['sperre'] && $p['zu'] === '' && $p['zeiten'] && ($tag > $heute || $geht) ? self::form('tag-sperren', ['tag' => $tag, 'von_tag' => $tag], '<button class="link" title="Freie Zeiten dieses Tages nicht mehr anbieten. Vergebene Termine bleiben.">Tag für neue Termine sperren</button>', 'kal-sperren') : '';
        return $o . ($oben !== '' ? '<div class="kal-unten">' . $oben . '</div>' : '') . ($unten !== '' ? '<div class="kal-unten selten">' . $unten . '</div>' : '') . '</section>';
    }

    /** Hat der Patient den Termin selbst abgesagt, über den Link oder in der Praxis? */
    private static function vomPatienten(array $t): bool { return Speicher::zahl("SELECT COUNT(*) FROM online_eingang WHERE termin = ? AND art = 'absage'", [$t['id']]) > 0 || Termine::aufWunsch($t['id']); }

    /** Grund, warum diese freie Zeit nicht online steht; bei Luft und Höchstzahl steht er schon da */
    private static function nichtOnline(array $z, string $tag): ?array {
        if (!$z['mehr']) foreach ($z['arten'] as $art) if (isset(self::$warum[$tag][$art][$z['beginn']])) return self::$warum[$tag][$art][$z['beginn']];
        return null;
    }

    private static function frei(array $z, string $tag): string {
        $ziel = '/vergeben?beginn=' . $z['beginn'] . (count(Terminarten::liste()) > 1 ? '&art=' . $z['arten'][0] : '');
        if ($z['mehr'] && !$z['luft'] && ($z['knapp'] || $z['voll'])) return TagZeiten::entfaellt($z, $ziel);
        return '<li class="kal-z frei"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer muted">' . ($z['mehr'] ? ($z['luft'] ? 'Luft <small>soll frei bleiben</small>' : Frei::VOLL) : 'frei') . self::dazu($z) . self::warum(self::nichtOnline($z, $tag)) . '</div><div class="kal-knoepfe"><a class="button secondary small mit-icon" href="' . self::a($ziel) . '">' . ($z['mehr'] ? 'Trotzdem' : self::ico('plus') . 'Eintragen') . '</a>'
            . '<details class="plus-menue"><summary class="ib" title="Mehr" aria-label="Mehr zu ' . $z['uhr'] . '">' . self::ico('mehr') . '</summary><div class="plus-menue-liste"><a href="' . SperrAnsicht::adresse($tag, $z['uhr'] . '-' . Zeit::uhrVon($z['ende'])) . '">Zeit sperren</a></div></details></div></li>';
    }

    /** Hinter „frei“: wofür (nur, wenn es nicht die erste Terminart ist), bei wem, von welcher Terminart, auch online */
    public static function dazu(array $z): string {
        return ($z['nur'] !== '' ? ' für ' . self::h($z['nur']) : '') . ($z['bei'] ? ' bei ' . self::h(implode(', ', $z['bei'])) : '') . ($z['von'] !== '' ? ' <small>von ' . self::h($z['von']) . '</small>' : '') . ($z['draussen'] ? ' <small>auch online angeboten</small>' : '');
    }

    /** Zeit, die gerade auf der Homepage steht */
    private static function angeboten(array $z): string {
        return '<li class="kal-z frei online"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer muted">' . ($z['geht'] ? 'wird gerade geholt' : 'online angeboten') . '</div><div class="kal-knoepfe">' . self::holen($z['arten'][0], $z['beginn'], 'Holen und vergeben', '/vergeben?art=' . $z['arten'][0] . '&beginn=' . $z['beginn']) . '</div></li>';
    }

    /** Zeit, die gerade jemand am Telefonmenü wählt; höchstens fünf Minuten, deshalb ohne Knopf */
    private static function amTelefon(array $z): string { return '<li class="kal-z frei"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer muted">' . Frei::TELEFON . '</div></li>'; }

    private static function marken(array $t): string {
        $o = '';
        foreach (array_filter(['blau  ' => $t['menue'] ? 'am Telefon gebucht' : ($t['quelle'] === 'homepage' ? 'online' : ''), 'opt  ' => match ($t['fuer']) { 'kind' => 'für das Kind', 'andere' => 'für jemand anderen', default => '' }, (AnrufAnsicht::fremd($t) ? 'warn  ' : 'opt   ') => Termine::selbstGebucht($t) && $t['handy_von'] === 'patient' && $t['handy'] !== '' && !self::nurAufBand($t) ? 'Nummer vom Patienten angegeben' : '', 'blau' => $t['au'] ? Angaben::auText($t['au']) : '', 'warn' => $t['au_fragen'] ? 'AU-Wunsch erfragen' : '', 'ok' => $t['rezept'] ? 'Rezept' : '', 'warn ' => $t['eingeschoben'] ? 'eingeschoben' : '']) as $f => $x) $o .= ' <span class="tag ' . trim($f) . '">' . self::h($x) . '</span>';
        return $o;
    }

    private static function smsZeile(array $t): string {
        if ($t['verbund'] && ($alle = BuchungAnsicht::smsAlle($t)) !== '') return $alle;
        if (!$t['sms'] || $t['sms']['stand'] === 'zurueck') return '';
        $weg = $t['sms']['weg'] === 'mail' ? 'E-Mail' : 'SMS';
        return $t['sms']['stand'] === 'fehler' ? '<small class="kal-fehler">' . $weg . ' nicht verschickt' . ($t['sms']['meldung'] !== '' ? '<span data-kal-p>: ' . self::h((string)$t['sms']['meldung']) . '</span>' : '') . '</small>'
            : '<small class="muted">' . (Nachricht::ARTEN[$t['sms']['art']] ?? 'SMS') . ' per ' . $weg . ' ' . ($t['sms']['stand'] === 'gesendet' ? 'verschickt' : 'wird verschickt') . '</small>';
    }

    private static function zeile(array $t, int $wahl): string {
        $knopf = static fn(string $stand, string $text, string $art = 'secondary'): string => self::form('stand', ['id' => $t['id'], 'stand' => $stand, 'von_tag' => $t['tag']], '<button class="' . $art . ' small">' . $text . '</button>', 'inline');
        $jetzt = $t['tag'] <= Zeit::heute();
        $haken = static fn(string $text): string => '<span class="kal-ist">' . self::ico('haken') . $text . '</span>';
        $zurueck = self::form('stand-zurueck', ['id' => $t['id'], 'von_tag' => $t['tag']], '<button class="ib" title="Zurücknehmen" aria-label="Zurücknehmen">' . self::ico('rueckgaengig') . '</button>', 'inline');
        $art = $t['stand'] === 'da' && self::$erster ? 'primary' : 'secondary';
        if ($t['stand'] === 'da') self::$erster = false;
        $menue = static fn(array $t): string => self::alleDrucken($t) . self::menue($t);
        $k = BuchungAnsicht::knoepfe($t, $menue) ?: match ($t['stand']) {
            'gebucht', 'vorgemerkt' => ($jetzt ? $knopf('da', 'Ist da') . $knopf('fertig', 'Fertig') : '') . $menue($t),
            'da' => $haken('da ' . ($t['da'] ? Zeit::uhrVon($t['da']) : '')) . $knopf('fertig', 'Fertig', $art) . $menue($t),
            'fertig' => $haken('fertig ' . ($t['fertig'] ? Zeit::uhrVon($t['fertig']) : '')) . self::alleDrucken($t) . $zurueck,
            'nicht_erschienen' => '<span class="kal-ist weg">nicht erschienen</span>' . $zurueck,
            default => '',
        };
        $anlass = self::anlass($t);
        $klein = in_array($t['stand'], ['fertig', 'nicht_erschienen'], true);
        $viele = count(Terminarten::liste()) > 1;
        return '<li class="kal-z ' . $t['stand'] . ($t['id'] === $wahl ? ' wahl' : '') . ' pf-' . $t['farbe'] . '" id="t' . $t['id'] . '"><span class="kal-uhr">' . BuchungAnsicht::vorUhr($t) . $t['uhr'] . '</span><div class="kal-wer">' . (Anruf::istAnruf($t) ? '<span class="kal-tel" title="Die Praxis ruft an">' . self::ico('telefon') . '</span>' : '') . self::name($t['name']) . ($t['bei'] !== '' ? ' <small class="kal-bei">' . self::h($t['bei']) . '</small>' : '')
            . ($klein ? ' <span class="muted" data-kal-p>' . self::h($anlass) . '</span>' : ' <span class="muted kal-geb" data-kal-p>' . self::geb($t['patient']['geburtsdatum']) . '</span>' . ($viele ? '<span class="kal-statt kal-artname">' . self::h($t['art_name']) . '</span>' : '') . '<div data-kal-p>' . ($viele ? '<span class="kal-artname">' . self::h($t['art_name']) . '</span> ' : '') . ($anlass !== '' ? self::h($anlass) : (Terminarten::anliegen((string)$t['terminart']) && !self::nurAufBand($t) ? '<span class="muted">Kein Anlass angegeben</span>' : '')) . self::marken($t) . BesuchAnsicht::marken($t) . WartelisteAnsicht::marke($t['id']) . BuchungAnsicht::marke($t) . (self::nurAufBand($t) ? ' ' . self::aufnahme(\kal_modul(), $t, 'kal-hoeren') : '') . '</div>'
                . ($t['notiz'] !== '' ? '<small class="kal-notiz" data-kal-p>' . self::ico('notiz') . self::h($t['notiz']) . '</small>' : '') . ($t['trotz'] !== '' ? '<small class="muted">eingeschoben trotz: ' . self::h($t['trotz']) . '</small>' : '') . self::smsZeile($t) . (isset(self::$informiert[$t['id']]) ? '<small class="muted">weiß vom Verzug</small>' : '') . ErinnerungAnsicht::zeile($t) . Zaehler::zeile(\kal_modul(), $t['patient']) . BesuchAnsicht::neu($t) . EinladungAnsicht::zeile($t) . LaborAnsicht::zeile($t) . LaborAnsicht::schritte($t) . AnlassAnsicht::boegen(\kal_modul(), $t)) . AkteAnsicht::zeile($t) . '</div><div class="kal-knoepfe">' . $k . '</div></li>';
    }

    /** Runder Knopf direkt an der Zeile: ein Zettel mit allen Terminen ab morgen; nur, wenn es welche gibt. */
    private static function alleDrucken(array $t): string {
        if (!isset(self::$kommt[$t['id']])) return '';
        $da = self::$kommt[$t['id']]; $text = 'Zettel mit allen kommenden Terminen drucken';
        return self::form('zettel-alle', ['id' => $t['id'], 'von_tag' => $t['tag']] + ($da ? ['nochmal' => 1] : []), '<button class="ib" title="' . $text . '" aria-label="' . $text . '"' . ($da ? ' data-frage="Noch einmal drucken?"' : '') . '>' . self::ico('drucken') . '</button>', 'inline');
    }

    /** „…“ am Termin: verlegen, Angaben, SMS, nicht erschienen, absagen. */
    private static function menue(array $t): string {
        $o = '';
        $aenderbar = in_array($t['stand'], ['gebucht', 'vorgemerkt'], true);
        if ($aenderbar) $o .= '<a href="' . self::a('/verlegen?id=' . $t['id']) . '">Verlegen</a>';
        if ($t['stand'] === 'da') $o .= self::form('stand', ['id' => $t['id'], 'stand' => 'gebucht', 'von_tag' => $t['tag']], '<button class="kal-eintrag">Doch nicht da</button>');
        $o .= '<a href="' . self::a('/angaben?id=' . $t['id']) . '">Angaben ändern</a>';
        $sms = self::$sms && $aenderbar && $t['ende'] > Zeit::jetzt() ? Kontakt::sms($t) : null;
        $hinweis = $sms && $sms['grund'] === '' ? self::nummerHinweis($sms) : '';
        if ($sms && $sms['grund'] === '' && ($t['sms']['stand'] ?? '') !== 'wartet') {
            $da = ($t['sms']['stand'] ?? '') === 'gesendet';
            $frage = self::nummerFrage($sms) ?: ($sms['keine'] ? 'Möchte keine SMS. Trotzdem?' : ($da ? 'Noch einmal schicken?' : ''));
            $o .= self::form('sms', ['id' => $t['id'], 'von_tag' => $t['tag']] + ($da ? ['nochmal' => 1] : []), $hinweis . '<button class="kal-eintrag"' . ($frage !== '' ? ' data-frage="' . self::h($frage) . '"' : '') . ' title="' . self::h('Text: ' . Nachricht::text(\kal_modul(), $t, 'neu', $sms['eigen'])) . '" data-kal-kurz="Text der SMS">' . ($da ? 'SMS noch einmal schicken' : 'SMS schicken') . '<small data-kal-p>an ' . self::h(self::nr($sms['handy'])) . '</small></button>');
        }
        if ($aenderbar && $t['ende'] > Zeit::jetzt() && Bon::drucker(\kal_modul()) !== '') $o .= self::form('zettel', ['id' => $t['id'], 'von_tag' => $t['tag']] + (($da = Bon::gedruckt($t['id'])) ? ['nochmal' => 1] : []), '<button class="kal-eintrag"' . (($am = \kal_modul()->amDrucker('bon')) !== '' ? ' title="Druckt' . \htmlspecialchars($am, ENT_QUOTES) . '"' : '') . ($da ? ' data-frage="Noch einmal drucken?"' : '') . '>Zettel für diesen Termin' . ($da ? ' noch einmal' : '') . ' drucken</button>');
        if ($aenderbar && $t['beginn'] <= Zeit::jetzt()) $o .= self::form('stand', ['id' => $t['id'], 'stand' => 'nicht_erschienen', 'von_tag' => $t['tag']], '<button class="kal-eintrag">' . (Anruf::istAnruf($t) ? 'Nicht erreicht, abschließen' : 'Nicht erschienen') . '</button>');
        $o .= AnlassAnsicht::menue($t) . AkteAnsicht::menue($t) . ErinnerungAnsicht::menue($t) . BuchungAnsicht::menue($t);
        if ($aenderbar) $o .= self::form('absagen', ['id' => $t['id'], 'fassung' => $t['fassung'], 'von_tag' => $t['tag']], '<p class="kal-ab-wer">Wer sagt ab?</p><div class="kal-schieber" role="radiogroup" aria-label="Wer sagt ab?"><label><input type="radio" name="von" value="patient" checked><span>Patient</span></label><label><input type="radio" name="von" value="praxis"><span>Praxis</span></label></div>'
            . '<div class="kal-ab-patient">' . ($sms && $sms['grund'] === '' ? $hinweis . '<label class="check"><input type="checkbox" name="sms" value="1"' . ($sms['keine'] || $sms['fremd'] || $sms['anders'] !== '' ? '' : ' checked') . '> Bestätigung per SMS</label>' : '') . ErinnerungAnsicht::absagen($t) . '</div>'
            . '<div class="kal-ab-praxis">' . ($t['beginn'] > Zeit::jetzt() ? '<p class="kal-ab-wer">Wie erfährt es der Patient?</p><div class="vg-chips" role="group" aria-label="Wie erfährt es der Patient?">' . self::chip('radio', 'weg', '', 'Automatisch', true) . self::chip('radio', 'weg', 'sms', 'SMS') . self::chip('radio', 'weg', 'mail', 'E-Mail') . self::chip('radio', 'weg', 'anruf', 'Ich rufe an') . '</div>'
                . '<p class="kal-ab-satz">Automatisch: SMS, sonst E-Mail. Geht beides nicht, steht er in der Telefonliste.</p>' : '<p class="kal-ab-satz">Die Uhrzeit ist schon vorbei. Der Patient bekommt keine Nachricht.</p>') . '</div>'
            . BuchungAnsicht::absagen($t) . '<button class="kal-eintrag rot" data-loeschen="' . (Mehrere::mitDavor($t['id']) ? 'Beide absagen?' : 'Termin absagen?') . '">Termin absagen</button>', 'kal-absagen');
        return '<details class="plus-menue"><summary class="ib" title="Mehr" aria-label="Mehr">' . self::ico('mehr') . '</summary><div class="plus-menue-liste">' . $o . '</div></details>';
    }

    /** Schmale Karte rechts: nächster Termintag. */
    private static function naechster(array $p): string {
        $o = '<section class="card kal-naechster"><h2><a href="' . self::a('/?tag=' . $p['tag']) . '">' . self::h(Zeit::titel($p['tag'])) . '</a></h2><p class="kal-zahlen">' . self::zahlen($p) . '</p>' . self::zu($p) . ($p['sperre'] ? '<p class="kal-zu"><span class="tag warn">Gesperrt</span> ' . Tagessperre::GRUND . '</p>' : '') . '<ul class="kal-liste kurz">';
        foreach ($p['zeilen'] as $z) {
            if ($z['typ'] === 'online') $o .= '<li class="kal-z frei online"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer muted">' . ($z['geht'] ? 'wird gerade geholt' : 'online angeboten') . '</div></li>';
            elseif ($z['typ'] === 'telefon') $o .= self::amTelefon($z);
            elseif ($z['typ'] === 'sperre') $o .= SperrAnsicht::zeile($z, $p['tag'], true);
            elseif ($z['typ'] === 'frei') {
                if ($z['mehr']) continue;
                $o .= '<li class="kal-z frei"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer muted">frei' . self::dazu($z) . (($w = self::nichtOnline($z, $p['tag'])) && $w['wort'] !== 'nur mit Terminlink' ? '<small title="' . self::h($w['satz']) . '">' . self::h($w['wort']) . '</small>' : '') . '</div><a class="ib" href="' . self::a('/vergeben?beginn=' . $z['beginn'] . '&art=' . $z['arten'][0]) . '" title="Um ' . $z['uhr'] . ' eintragen" aria-label="Um ' . $z['uhr'] . ' eintragen">' . self::ico('plus') . '</a></li>';
            } else {
                $was = implode(' · ', array_filter([$z['menue'] ? 'am Telefon gebucht' : ($z['quelle'] === 'homepage' ? 'online' : ''), self::anlass($z), $z['au'] ? 'AU' : ($z['au_fragen'] ? 'AU-Wunsch erfragen' : ''), $z['rezept'] ? 'Rezept' : '']));
                $o .= '<li class="kal-z"><span class="kal-uhr">' . BuchungAnsicht::vorUhr($z) . $z['uhr'] . '</span><div class="kal-wer"><a href="' . self::a('/?tag=' . $p['tag'] . '&id=' . $z['id']) . '#t' . $z['id'] . '">' . self::name($z['name']) . '</a>' . ($z['bei'] !== '' ? ' <small class="kal-bei">' . self::h($z['bei']) . '</small>' : '') . ($was !== '' ? '<small class="muted" data-kal-p>' . self::h($was) . '</small>' : '') . '</div></li>';
            }
        }
        return $o . '</ul></section>';
    }
}
