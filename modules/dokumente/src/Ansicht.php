<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Oberfläche des Moduls: links die Liste (Bauteil vg-* der Basis), in der Mitte das Dokument als Seitenbilder, rechts das Ergebnis der
 * Erfassung und die Aktionen. Keine Inline-Styles (CSP), Symbole nur aus der Basis.
 */
class Ansicht {
    /** @var array{eingang:bool,vidieren:bool,fax:bool,admin:bool} */
    public static array $r = ['eingang' => false, 'vidieren' => false, 'fax' => false, 'admin' => false];
    public static string $csrf = '';
    public static string $login = '';

    public const MELDUNGEN = ['gespeichert' => 'Gespeichert.', 'absender' => 'Absender übernommen.', 'absender-neu' => 'Der Absender kommt ins Verzeichnis. Beim nächsten Mal erkennt Praxisherz ihn.', 'vorgelegt' => 'Vorgelegt.', 'vorgelegt-ablage' => 'Vorgelegt und in die T2med-Akte gelegt.', 'vorgelegt-unterwegs' => 'Vorgelegt. Das Dokument geht gerade an T2med.', 'vorgelegt-patient' => 'Vorgelegt, aber noch nicht in der Akte: Der Patient fehlt oder ist nicht bestätigt.',
        'vorgelegt-fehler' => 'Vorgelegt, aber die Ablage in T2med hat nicht geklappt. Der Grund steht am Dokument.', 'zurueck' => 'Die Vorlage ist zurückgeholt.', 'uebernahme-zurueck' => 'Rückgängig gemacht.', 'rueck' => 'Rückgängig gemacht.', 'rueck-teil' => 'Rückgängig gemacht. Was inzwischen weiter bearbeitet ist, bleibt, wie es ist.', 'knoepfe' => 'Gespeichert. Die Knöpfe gelten ab sofort.',
        'geoeffnet' => 'Das Dokument ist wieder offen.', 'wieder' => 'Wiederhergestellt.', 'geloescht' => 'Endgültig gelöscht.',
        'aufgabe' => 'Aufgabe angelegt.', 'akte-nochmal' => 'Erneut an T2med geschickt. Bitte dort nachsehen.', 'aufgabe-geplant' => 'Aufgabe angelegt – sie erscheint erst am Tag der Fälligkeit unter „Aufgaben“.', 'foto' => 'Das Foto liegt im Posteingang und wird jetzt aufbereitet.', 'aufgabe-ok' => 'Aufgabe geändert.', 'gedreht' => 'Seite gedreht.', 'seite-weg' => 'Seite entfernt.', 'abgelegt' => 'Das Dokument liegt in der T2med-Akte.', 'unterwegs' => 'Das Dokument geht an T2med. Sobald es am PC geschrieben ist, gilt es als erledigt.', 'akte-teil' => 'Vermerkt. Der Rest fehlt noch in der Akte: bitte den Knopf oben drücken.', 'akte-text' => 'Text für die Akte gespeichert.', 'telefonat' => 'Telefonat vermerkt. Notiz bitte rechts eintragen.', 'telefonat-notiz' => 'Notiz zum Telefonat gespeichert.',
        'gefunden' => 'Patient in T2med gefunden.', 'mehrdeutig' => 'Mehrere Patienten passen. Bitte wählen Sie.', 'unbekannt' => 'Kein passender Patient in T2med gefunden.',
        'nachricht-geloest' => 'Dieses Dokument steht jetzt für sich. Eine andere Zuordnung gilt nur noch hier.', 'gewaehlt' => 'Patient zugeordnet.', 'patient-stimmt' => 'Patient bestätigt.', 'neu-lesen' => 'Das Dokument wird neu gelesen.', 'neu-lesen-spaeter' => 'Die KI ist gerade nicht da. Das Dokument wartet auf sie und wird von selbst neu gelesen.', 'hochgeladen' => 'Hochgeladen. Das Dokument wird jetzt aufbereitet.',
        'geteilt' => 'Geteilt. Die abgetrennten Seiten stehen als eigenes Dokument in der Liste und werden neu gelesen.', 'angehaengt' => 'Zusammengefügt. Das angehängte Dokument liegt noch im Papierkorb.',
        'regel-weg' => 'Regel gelöscht.',
        'wiedervorlage' => 'Wird wieder vorgelegt. Bis dahin steht das Dokument unter „Später“.', 'wiedervorlage-weg' => 'Die Wiedervorlage ist aufgehoben.',
        'erinnert' => 'Im Recall vorgemerkt. Verschickt wird erst von dort (Praxis → Recall).', 'erinnert-weg' => 'Zurückgenommen: Es ist nichts mehr vorgemerkt.',
        'frist' => 'Frist eingetragen.', 'frist-ohne' => 'Keine Frist.', 'mitgeteilt' => 'Die Nachricht ist unterwegs.', 'mitteilen-weg' => 'Zurückgenommen: Es wurde nichts verschickt.', 'mitteilen-bogen' => 'Der Fragebogen zur Einwilligung ist unterwegs.', 'geklaert' => 'Vermerkt.',
        'mb-neu' => 'Hochgeladen. Mit dem Stift ergänzen Sie Namen, Stichwörter und einen Link.', 'mb-ersetzt' => 'Neue Fassung gespeichert.', 'mb-druck' => 'Wird gedruckt.', 'mb-weg' => 'Merkblatt gelöscht.',
        'scan-weg' => 'Die Datei ist gelöscht.', 'scan-nochmal' => 'Die Datei liegt wieder im Scaneingang und wird in der nächsten Minute noch einmal eingelesen.'];

    public const ZEITRAEUME = [7 => 'Letzte 7 Tage', 30 => 'Letzte 30 Tage', 90 => 'Letzte 90 Tage', 365 => 'Letztes Jahr'];
    public const STATUS_TEXT = ['neu' => 'Offen', 'lesen' => 'Offen', 'offen' => 'Offen', 'vidiert' => 'Offen', 'arzt' => 'Beim Arzt', 'erledigt' => 'Erledigt', 'papierkorb' => 'Papierkorb'];

    /** Pfad → [Knopftext, Titel, Symbol, Recht] */
    /** „Merkblätter“ steht als Reiter unter „Ausgang“; wer nicht faxen darf, hat dafür den Knopf im Kopf (kopfzeile). */
    public const SEITEN = ['/' => ['Posteingang', 'Posteingang', 'start', 'eingang'], '/emails' => ['E-Mails', 'E-Mails', 'mail', 'eingang'], '/ausgang' => ['Ausgang', 'Ausgang', 'fax', 'fax'], '/vidieren' => ['Zu vidieren', 'Zu vidieren', 'arzt', 'vidieren'],
        '/aufgaben' => ['Aufgaben', 'Aufgaben', 'checkliste', 'alle'], '/merkblaetter' => ['Merkblätter', 'Merkblätter', 'dokument', 'alle'], '/einstellungen' => ['Einstellungen', 'Einstellungen', 'einstellungen', 'admin']];

    public static function kopf(string $base, string $csrf): string {
        dk_modul();
        $v = static fn(string $f): string => '?v=' . \PraxisherzDatei::pruefsumme(dirname(__DIR__) . '/public/assets/' . $f);
        return '<meta name="praxisherz-csrf" content="' . dk_h($csrf) . '"><link rel="stylesheet" href="' . dk_h($base) . '/assets/dokumente.css' . $v('dokumente.css') . '">'
            . '<script src="' . dk_h($base) . '/assets/dokumente.js' . $v('dokumente.js') . '" defer></script><script src="' . dk_h($base) . '/assets/antwort.js' . $v('antwort.js') . '" defer></script><script src="' . dk_h($base) . '/assets/schreiben.js' . $v('schreiben.js') . '" defer></script>';
    }

    public static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null && $w !== 0 && $w !== false);
        return dk_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }

    public static function ico(string $name): string { dk_modul(); return \PraxisherzModul::symbol($name); }
    public static function hilfe(string $text): string { dk_modul(); return \PraxisherzModul::hilfe($text); }
    public static function zeit(int $t): string { dk_modul(); return $t > 0 ? \PraxisherzModul::wann($t) : '–'; }
    public static function groesse(int $b): string { return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int)round($b / 1024)) . ' KB'; }

    /** Kurze Zeitangabe für die Liste: heute nur die Uhrzeit, sonst der Tag (Format der Basis). */
    public static function kurz(int $t): string {
        if ($t <= 0) return '';
        dk_modul();
        return date('Y-m-d', $t) === date('Y-m-d') ? date('H:i', $t) : \PraxisherzModul::wann($t, false);
    }

    /**
     * „Rückgängig“ gleich nach dem Verschicken an Patienten, oben auf der nächsten Seite: im Ausgang für den gezeigten Eintrag, bei den E-Mails für die
     * eben beantwortete (?rueck=) – auch wenn schon die nächste offen ist. '' = nichts mehr zurückzunehmen.
     */
    public static function rueck(\PraxisherzModul $k, string $rel, array $q): string {
        $zahl = static fn(string $n): int => is_string($q[$n] ?? null) && ctype_digit($q[$n]) ? (int)$q[$n] : 0;
        $felder = static fn(string $aktion, int $id, string $zurueck): array => ['csrf' => self::$csrf, 'aktion' => $aktion, 'id' => $id, 'zurueck' => $zurueck];
        if (in_array($rel, ['/', '/vidieren', '/emails'], true) && ($rg = $zahl('rg')) > 0) {
            $l = Rueck::leiste($k, $rg, self::$login, self::$csrf, self::u($rel, ($q['ansicht'] ?? '') === 'uebersicht' ? ['ansicht' => 'uebersicht'] : []));
            if ($l !== '') return $l;
        }
        // Eben mitgeteilter Befund (?mt=): steht oben, bis die Nachricht hinausgeht
        if (in_array($rel, ['/', '/vidieren'], true) && ($nr = $zahl('mt')) > 0 && ($m = Mitteilen::eigene($nr, self::$login)) !== null && ($rest = $k->rueckRest((int)$m['zeit'])) > 0)
            return '<div class="dk-rueck" data-stelle-neu>' . $k->rueckLeiste($rest, self::u('/aktion'), $felder('mitteilen-zurueck', $nr, self::u($rel, ['id' => (int)$m['dokument']])), $m['weg'] === 'bogen' ? 'Fragebogen wird gleich verschickt.' : Mitteilen::WEGE[$m['weg']] . ' „' . Mitteilen::TEXTE[$m['text']] . '“ wird gleich verschickt.') . '</div>';
        // Eben geschriebene Antwort per KIM (?ka=)
        if (in_array($rel, ['/', '/vidieren'], true) && ($nr = $zahl('ka')) > 0 && ($a = KimAustausch::eine($nr)) !== null && $a['stand'] === 'wartet' && $a['dokument'] !== null && $a['login'] === self::$login && ($rest = $k->rueckRest((int)$a['zeit'])) > 0)
            return '<div class="dk-rueck" data-stelle-neu>' . $k->rueckLeiste($rest, self::u('/aktion'), $felder('kim-antwort-zurueck', $nr, self::u($rel, ['id' => (int)$a['dokument']])), 'Antwort per KIM wird gleich verschickt.') . '</div>';
        // Eben geschriebene Antwort per E-Mail (?ma=)
        if (in_array($rel, ['/', '/vidieren'], true) && ($nr = $zahl('ma')) > 0 && ($a = MailAntwort::eine($nr)) !== null && $a['stand'] === 'wartet' && $a['login'] === self::$login && ($rest = $k->rueckRest((int)$a['zeit'])) > 0)
            return '<div class="dk-rueck" data-stelle-neu>' . $k->rueckLeiste($rest, self::u('/aktion'), $felder('mail-antworten-zurueck', $nr, self::u($rel, ['id' => (int)$a['dokument']])), 'Antwort per E-Mail wird gleich verschickt.') . '</div>';
        if ($rel === '/ausgang' && self::$r['fax'] && ($id = $zahl('id')) > 0) {
            $f = Faxen::eins($id);
            $hier = self::u('/ausgang', ['id' => $id]);
            if (($rest = Patientenpost::rueckRest($k, $f)) > 0) return $k->rueckLeiste($rest, self::u('/aktion'), $felder('pp-senden-zurueck', $id, $hier), 'E-Mail wird gleich verschickt.');
            if (($rest = Patientenpost::anforderungRest($k, $f)) > 0) return $k->rueckLeiste($rest, self::u('/aktion'), $felder('pp-einwilligung-zurueck', $id, $hier), 'Fragebogen wird gleich verschickt.');
        }
        if ($rel === '/emails' && self::$r['eingang'] && ($id = $zahl('rueck')) > 0) {
            ['rest' => $rest, 'job' => $job] = Mailarchiv::antwortRest($k, $id);
            if ($rest > 0) return $k->rueckLeiste($rest, self::u('/aktion'), $felder('mail-antwort-zurueck', $id, self::u('/emails', ['id' => $id])) + ['kennung' => $job], 'Antwort wird gleich verschickt.');
        }
        return '';
    }

    public static function meldung(?string $ok, ?string $fehler): string {
        if ($fehler !== null && $fehler !== '') return '<p class="error" role="alert">' . dk_h($fehler) . '</p>';
        $text = $ok !== null ? (self::MELDUNGEN[$ok] ?? FaxAnsicht::MELDUNGEN[$ok] ?? PostAnsicht::MELDUNGEN[$ok] ?? MailAnsicht::MELDUNGEN[$ok] ?? AntwortAnsicht::MELDUNGEN[$ok] ?? KimAnsicht::MELDUNGEN[$ok] ?? AntwortFeld::MELDUNGEN[$ok] ?? KimFreiAnsicht::MELDUNGEN[$ok] ?? null) : null;
        if ($text === null) return '';
        // Rund ums Faxen steht das Ergebnis schon am Dokument: Die Meldung bleibt oben (core.js rückt nur p.notice zum Knopf und springt dorthin)
        if (isset(AntwortAnsicht::MELDUNGEN[$ok]) && $ok !== 'bausteine') return '<div class="notice" role="status">' . dk_h($text) . '</div>';
        return '<p class="notice" role="status">' . dk_h($text) . '</p>';
    }

    protected static function darf(string $recht): bool {
        return match ($recht) { 'alle' => self::$r['eingang'] || self::$r['vidieren'], default => self::$r[$recht] ?? false };
    }

    /** Was fehlt, mit direktem Link zur Einstellung (nur Admins kommen dorthin; alle anderen lesen, wen sie fragen). */
    public static function fehlt(string $text, string $link, string $knopf = 'Einrichten'): string {
        return dk_h($text) . ' ' . (self::$r['admin'] ? '<a href="' . dk_h($link) . '">' . dk_h($knopf) . '</a>' : '<span class="ziel-fragen">Bitte den Admin fragen.</span>');
    }

    /** Seitenkopf: auf jeder Seite dieselbe Knopfleiste. */
    public static function kopfzeile(string $route, array $z): string {
        $mz = self::darf('eingang') ? Mailarchiv::zaehler(dk_modul()) : ['eingang' => 0, 'dringend' => 0];
        $fz = self::darf('fax') ? Faxen::zahlen() : ['fehler' => 0, 'vergessen' => 0];
        $zaehler = ['/' => [$z['offen'], $z['dringend'] > 0], '/emails' => [$mz['eingang'], $mz['dringend'] > 0], '/ausgang' => [$fz['fehler'] + $fz['vergessen'], $fz['fehler'] > 0], '/vidieren' => [$z['vidieren'], true], '/aufgaben' => [$z['aufgaben'] ?? 0, false]];
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Dokumente</p><h1>' . dk_h(self::SEITEN[$route][1]) . '</h1></div><nav class="start-tools" aria-label="Dokumente">';
        foreach (self::SEITEN as $pfad => [$text, , $symbol, $recht]) {
            if (!self::darf($recht) || ($pfad === '/merkblaetter' && self::darf('fax'))) continue;
            if ($route === '/merkblaetter' && self::darf('fax') && $pfad === '/ausgang') $route = '/ausgang';      // der Knopf „Ausgang“ bleibt gewählt
            [$n, $rot] = $zaehler[$pfad] ?? [0, false];
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . dk_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . dk_h($text)
                . ($n > 0 ? '<span class="zaehler' . ($rot ? '' : ' leise') . '">' . (int)$n . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
    }

    public static function form(string $aktion, int $id, string $innen, string $klasse = '', string $attr = ''): string {
        return '<form method="post" action="' . dk_h(self::u('/aktion')) . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($attr !== '' ? ' ' . $attr : '') . '><input type="hidden" name="csrf" value="' . dk_h(self::$csrf) . '">'
            . '<input type="hidden" name="aktion" value="' . dk_h($aktion) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="zurueck" value="' . dk_h(self::$zurueck) . '">' . $innen . '</form>';
    }

    /** Adresse der aktuellen Ansicht (ohne Meldung), dorthin geht es nach einer Aktion zurück. */
    public static string $zurueck = '';
    /** Adressen des Dokuments davor und danach in der Liste ('' = keins), Stelle und Zahl; gesetzt von eingang(). @var array<string,mixed> */
    protected static array $nachbarn = ['davor' => '', 'danach' => '', 'stelle' => 0, 'zahl' => 0, 'ohne' => ''];

    /** Wird das gewählte Fax gerade beantwortet (AntwortAnsicht)? */
    protected static bool $antwort = false;
    /** Weg, mit dem das Schreibfeld beim Laden offen ist (?antwort=kim|mail|telefon; '' = zu). */
    protected static string $antwortWeg = '';

    // ---- Posteingang und „Zu vidieren“ ---------------------------------------------------------------------------
    public const BEREICHE = ['offen' => 'Offen', 'frist' => 'Fristen', 'spaeter' => 'Später', 'arzt' => 'Beim Arzt', 'erledigt' => 'Erledigt', 'papierkorb' => 'Papierkorb'];
    /** Stehen als „Ablage: …“ unter den Reitern (wie in allen Modulen): keine Arbeit, aber einen Klick entfernt. */
    public const ABLAGE = ['erledigt' => true, 'papierkorb' => true];

    /**
     * Eine Zeile der Liste: Titel, darunter eine ruhige graue Zeile (Patient, Weg, Zeit und der normale Stand). Schilder nur für das, worauf jemand
     * achten muss (Dringend, Ohne Patient, Doppelt?, fällig, Fax nicht angekommen) und für den Vermerk der Ärztin („Vidiert“); der Streifen trägt die Farbe.
     */
    private static function zeile(array $d, bool $aktiv, string $ziel, bool $mitStatus = false, ?array $platz = null): string {
        $dringend = (int)$d['dringend'] === 1 && $d['status'] !== 'papierkorb' && ($d['status'] !== 'erledigt' || Dokumente::dringendOffen($d));
        $vidiert = $d['status'] === 'vidiert' || ($d['vidiert_zeit'] && $d['status'] === 'offen');
        $farbe = $dringend ? 'rot' : match ($d['status']) { 'arzt' => 'blau', 'vidiert' => 'gruen', default => 'grau' };
        $patient = Dokumente::patientName($d);
        $wird = in_array($d['status'], ['neu', 'lesen'], true);
        $offen = in_array($d['status'], ['offen', 'vidiert'], true);
        $titel = $wird && $d['absender'] === '' && $d['art'] === '' ? ($d['status'] === 'neu' ? 'Wird aufbereitet …' : 'Wird gelesen …') : Dokumente::titel($d);
        $info = [$patient, (Dokumente::QUELLEN[$d['quelle']] ?? 'Dokument') . ' ' . self::kurz((int)$d['eingang'])];
        if ($platz !== null) $info[] = 'Anhang ' . $platz[0] . '/' . $platz[1];          // mehrere Anhänge derselben Nachricht (Geschwister)
        if ($mitStatus && !in_array($d['status'], Dokumente::OFFEN, true)) $info[] = mb_strtolower(self::STATUS_TEXT[$d['status']]);
        $unterwegs = (int)($d['unterwegs'] ?? 0) === 1 && $offen;
        if ($unterwegs) $info[] = 'geht an T2med';
        $marken = $dringend ? '<span class="tag err">Dringend</span>' : '';
        $marken .= FristAnsicht::marke($d);
        if (str_contains((string)($d['vorgabe'] ?? ''), '"warnung"')) $marken .= '<span class="tag err">Signatur ungültig</span>';
        $fax = (string)($d['fax_stand'] ?? '');
        if ($fax === 'fehler') $marken .= '<span class="tag err">Fax nicht angekommen</span>';
        if ((int)($d['kim_fehler'] ?? 0) === 1) $marken .= '<span class="tag err">Antwort prüfen</span>';
        if ($offen && !$unterwegs && $d['fehler'] !== '') $marken .= '<span class="tag err">Nicht in T2med</span>';
        if ((int)($d['gleich'] ?? 0) > 0 && !in_array($d['status'], ['erledigt', 'papierkorb'], true)) $marken .= '<span class="tag warn">Doppelt?</span>';
        if (($d['wieder'] ?? '') !== '' && $offen) { if (Dokumente::wiederFaellig($d)) $marken .= '<span class="tag warn">Wiedervorlage</span>'; else $info[] = 'ab ' . substr(Dokumente::datumText((string)$d['wieder']), 0, 6); }
        if ($d['status'] === 'arzt') {
            $bei = self::$login !== '' && $d['arzt'] === self::$login ? 'bei Ihnen' : ($d['arzt_name'] !== '' ? 'bei ' . $d['arzt_name'] : 'bei den Ärzten');
            $info[] = $bei . (Dokumente::wartetBeimArzt($d) ? '' : ' ' . Praxistage::seitText((int)$d['arzt_zeit']));
            $marken .= self::wartet($d);
        }
        if ($vidiert) $marken .= '<span class="tag ok">Vidiert</span>';
        if ($d['p_stand'] !== 'gefunden') {
            if ($patient === '' && $d['ki_stand'] === 'wartet' && in_array($d['status'], ['offen', 'vidiert', 'arzt'], true)) $info[] = 'KI folgt';
            elseif (!$wird && $d['art'] !== 'werbung' && $d['status'] !== 'erledigt') $marken .= '<span class="tag warn">' . ($patient === '' ? 'Ohne Patient' : 'Patient prüfen') . '</span>';
        }
        // Vom Arzt zurück: der Auftrag steht in der Zeile, die Aufgabe daraus nicht noch einmal als Zahl
        $auftrag = '';
        if ((int)($d['vom_arzt'] ?? 0)) {
            $texte = (array)($d['auftraege'] ?? []);
            $auftrag = implode('; ', array_unique(array_filter([(string)$d['vidiert_notiz'], ...$texte])));
            $d['aufgaben_offen'] = max(0, (int)($d['aufgaben_offen'] ?? 0) - count($texte));
        }
        if ((int)($d['aufgaben_offen'] ?? 0) > 0) $info[] = (int)$d['aufgaben_offen'] . ((int)$d['aufgaben_offen'] === 1 ? ' Aufgabe' : ' Aufgaben');
        if ((int)$d['abgelegt'] && $offen) $info[] = 'in der Akte';
        if ($fax === 'wartet' || $fax === 'gesendet') $info[] = $fax === 'wartet' ? 'Fax unterwegs' : 'Fax angekommen';
        return '<a class="vg-zeile dk-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . dk_h($ziel) . '" data-id="' . (int)$d['id'] . '"' . ($unterwegs ? ' data-dk-gdt' : '') . ' data-dringend="' . ($dringend ? 1 : 0) . '"' . (Dokumente::dringendOffen($d) ? ' data-ungesehen' : '') . ' data-quelle="' . dk_h($d['quelle']) . '" data-ohne="' . (in_array($d['p_stand'], ['gefunden', 'telefonbuch', 'hand'], true) ? 0 : 1) . '"'
            . ' data-suche="' . dk_h(mb_strtolower(implode(' ', [$patient, $titel, (string)$d['absender'], (string)$d['herkunft'], (string)$d['p_nummer'], Dokumente::datumText((string)$d['p_geb'])]))) . '"'
            . ($aktiv ? ' aria-current="true"' : '') . '><strong>' . FaxAnsicht::kontaktSymbol(Faxen::vonWem($d) ?? []) . '<span data-dk-zeilentitel>' . dk_h($titel) . '</span></strong><small>' . dk_h(self::infozeile($info)) . self::aufListe((int)$d['id'], ' · ') . '</small>'
            . ($auftrag !== '' ? '<span class="dk-auftrag">' . self::ico('arzt') . '<span><b>' . dk_h((string)$d['vidiert_name']) . ':</b> ' . dk_h($auftrag) . '</span></span>' : '')
            . ($marken !== '' ? '<span class="vg-marken">' . $marken . '</span>' : '') . '</a>';
    }

    /** Marke „seit gestern“, wenn es seit mehr als einem Praxistag bei Ärztin oder Arzt liegt. */
    private static function wartet(array $d): string {
        return Dokumente::wartetBeimArzt($d) ? '<span class="tag warn" title="Vorgelegt ' . dk_h(self::zeit((int)$d['arzt_zeit'])) . ', noch nicht vidiert">' . dk_h(Praxistage::seitText((int)$d['arzt_zeit'])) . '</span>' : '';
    }

    /** Graue Zeile einer Liste: Teile mit „ · “; kurze Teile („1 Aufgabe“, „Fax 09:12“) brechen nicht um. */
    public static function infozeile(array $teile): string {
        return implode(' · ', array_map(static fn(string $x): string => mb_strlen($x) <= 24 ? str_replace(' ', "\u{a0}", $x) : $x, array_filter($teile)));
    }

    /**
     * $modus: eingang (Reiter der Anmeldung) oder vidieren (nur was die angemeldete Person ärztlich ansehen soll).
     * @param array<int,array<string,mixed>> $personen
     */
    public static function eingang(string $meldung, array $q, array $personen, \PraxisherzModul $k, string $modus): string {
        $route = $modus === 'vidieren' ? '/vidieren' : '/';
        $bereich = $modus === 'vidieren' ? 'vidieren' : (isset(self::BEREICHE[(string)($q['bereich'] ?? '')]) ? (string)$q['bereich'] : 'offen');
        $suche = is_string($q['q'] ?? null) ? mb_substr(trim($q['q']), 0, 80) : '';
        $z = Dokumente::zahlen(self::$login) + ['aufgaben' => count(Dokumente::aufgabenOffen(self::$login))];
        $filter = [];
        if ($modus === 'eingang') {
            if (isset(Dokumente::ARTEN[(string)($q['art'] ?? '')])) $filter['art'] = (string)$q['art'];
            if (isset(Dokumente::QUELLEN[(string)($q['quelle'] ?? '')])) $filter['quelle'] = (string)$q['quelle'];
            if (isset(self::ZEITRAEUME[(int)($q['tage'] ?? 0)])) $filter['tage'] = (int)$q['tage'];
        }
        $ueberall = ($suche !== '' || $filter) && in_array($bereich, ['offen', 'spaeter', 'arzt', 'frist', 'erledigt'], true);
        // Sortierung: neueste oder älteste zuerst; die Wahl gilt für diesen Browser (Cookie), bis man sie wieder umstellt
        $alt = in_array($q['sort'] ?? '', ['neu', 'alt'], true) ? $q['sort'] === 'alt' : (($_COOKIE['dk_sort'] ?? '') === 'alt');
        if (in_array($q['sort'] ?? '', ['neu', 'alt'], true) && !headers_sent()) {
            setcookie('dk_sort', $alt ? 'alt' : 'neu', ['expires' => time() + 365 * 86400, 'path' => '/dokumente', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        }
        $liste = Dokumente::liste($bereich, $suche, self::$login, 300, $filter, $alt);
        $plaetze = Geschwister::plaetze($liste);
        $offeneAufgaben = [];
        foreach (Speicher::pdo()->query('SELECT dokument, COUNT(*) n FROM aufgaben WHERE erledigt = 0 GROUP BY dokument') as $a) $offeneAufgaben[(int)$a['dokument']] = (int)$a['n'];
        $auftraege = $bereich === 'offen' || $ueberall ? Dokumente::auftraege() : [];
        $id = self::ausWahl($q, $liste);
        $d = $id > 0 ? Dokumente::eins($id) : null;
        // Link aus der Liste, einer Aufgabe oder einem Hausbesuch auf ein inzwischen gelöschtes Dokument: sagen, sonst hielte man das erste der Liste dafür
        if ($id > 0 && $d === null && $meldung === '') $meldung = '<p class="error" role="alert">Dieses Dokument gibt es nicht mehr.</p>';
        $gewaehlt = $d !== null && !self::auto($q);                      // am Handy: ohne Wahl nur die Liste, mit Wahl nur das Dokument
        if ($d === null && $liste) $d = Dokumente::eins((int)$liste[0]['id']);
        $param = fn(array $mehr) => array_filter(['bereich' => $bereich !== 'offen' && $modus !== 'vidieren' ? $bereich : '', 'q' => $suche] + $filter + $mehr, fn($x) => $x !== '' && $x !== 0);
        self::$zurueck = self::u($route, $param(['id' => $d ? (int)$d['id'] : 0]));
        // Nachbarn in der Liste: für „‹ ›“ und „Gesehen und weiter“ im Lesemodus
        $stelle = -1;
        foreach ($liste as $i => $zeile) if ($d !== null && (int)$zeile['id'] === (int)$d['id']) $stelle = $i;
        $nach = fn(int $i) => isset($liste[$i]) && $stelle >= 0 ? self::u($route, $param(['id' => (int)$liste[$i]['id']])) : '';
        self::$nachbarn = ['davor' => $nach($stelle - 1), 'danach' => $nach($stelle + 1), 'stelle' => $stelle + 1, 'zahl' => count($liste), 'ohne' => self::u($route, $param([]))];

        self::$antwort = $gewaehlt && ($q['antwort'] ?? '') === '1' && AntwortAnsicht::darfAntworten($d);
        if (self::$antwort) self::$zurueck = self::u($route, $param(['id' => (int)$d['id'], 'antwort' => '1']));
        self::$antwortWeg = $gewaehlt && in_array($q['antwort'] ?? '', ['kim', 'mail', 'telefon'], true) ? $q['antwort'] : '';
        if ($gewaehlt && $d['quelle'] !== 'mail') try { MailAntwort::abgleichen($k, (int)$d['id']); } catch (\Throwable) { /* der Dienst holt es nach */ }

        // Der Patient des gewählten Dokuments ist der Kopf der Seite (pk-platz, in jedem Modul an derselben Stelle), darunter Liste und Dokument
        $kopf = $d === null ? self::leereKarte('Kein Dokument gewählt', $liste ? 'Links ein Dokument wählen.' : '') : '<div class="pk-platz dk-pk"' . ($gewaehlt ? self::tabPatient($d) : '') . '>' . self::patientBereich($d, $k) . '</div>';
        // Linke Spalte
        $o = '<main class="modul dk dk-weit">' . self::kopfzeile($route, $z) . $meldung . $kopf . self::uebrig($q) . ($modus === 'vidieren' ? self::vidierReiter(false) : '') . '<div class="dk-raster ' . ($gewaehlt ? 'dk-mit' : 'dk-nur') . '" data-dk-stand="' . dk_h(Dokumente::stand()) . '"' . (Uebergabe::nummern() ? ' data-dk-eilig' : '') . ' data-dk-standurl="' . dk_h(self::u('/stand')) . '">';
        $o .= '<aside class="vg-spalte"><div class="vg-kopf"><h2>' . ($modus === 'vidieren' ? 'Zur Ansicht' : 'Dokumente') . '</h2><span class="vg-kopf-knoepfe">';
        if ($modus === 'eingang' && self::$r['eingang']) $o .= '<label class="ib haupt" title="Dokument hochladen (PDF oder Bild)" aria-label="Dokument hochladen">' . self::ico('plus')
            . '<input type="file" class="dk-datei" accept="application/pdf,image/png,image/jpeg" multiple data-dk-hochladen="' . dk_h(self::u('/hochladen')) . '"></label>'
            . '<a class="ib" href="' . dk_h(self::u('/foto')) . '" title="Dokument fotografieren (am Handy)" aria-label="Dokument fotografieren">' . self::ico('bild') . '</a>';
        if ($modus === 'eingang' && self::$r['eingang'] && $bereich !== 'papierkorb') $o .= '<button type="button" class="ib" data-dk-mehrere title="Mehrere Dokumente wählen (erledigen oder in den Papierkorb)" aria-label="Mehrere Dokumente wählen" aria-pressed="false">' . self::ico('checkliste') . '</button>';
        $o .= '<a class="ib' . ($alt ? ' an' : '') . '" href="' . dk_h(self::u($route, $param(['sort' => $alt ? 'neu' : 'alt']))) . '" data-dk-sort="' . ($alt ? 'alt' : 'neu') . '" title="'
            . ($alt ? 'Älteste zuerst – klicken für neueste zuerst' : 'Neueste zuerst – klicken für älteste zuerst') . '" aria-label="Sortierung: ' . ($alt ? 'älteste zuerst' : 'neueste zuerst') . '">' . self::ico('sortieren') . '</a>';
        $o .= self::aktualisieren(self::u($route, $param(['id' => $gewaehlt ? (int)$d['id'] : 0]))) . '</span></div>';
        if ($modus === 'eingang') {
            $o .= '<nav class="vg-reiter" aria-label="Bereich">';
            foreach (array_diff_key(self::BEREICHE, self::ABLAGE) as $b => $text) if ($b !== 'frist' || $z['frist'] > 0 || $bereich === 'frist') $o .= '<a class="vg-tab' . ($b === $bereich ? ' on' : '') . '" href="' . dk_h(self::u('/', ['bereich' => $b === 'offen' ? '' : $b])) . '">' . $text . '<span class="n">' . (int)$z[$b] . '</span></a>';
            $o .= '</nav>' . self::ablage($bereich, $z);
        }
        $o .= '<form method="get" action="' . dk_h(self::u($route)) . '" role="search">' . ($bereich !== 'offen' && $modus === 'eingang' ? '<input type="hidden" name="bereich" value="' . dk_h($bereich) . '">' : '')
            . '<input type="search" name="q" value="' . dk_h($suche) . '" data-dk-q="' . dk_h($suche) . '" placeholder="Dokumente suchen" title="Filtert beim Tippen nach Patient, Absender und Titel; Enter durchsucht auch den Text aller Dokumente (Offen, Beim Arzt, Erledigt)" aria-label="Dokumente durchsuchen">' . ($modus === 'eingang' ? self::filter($filter) : '') . '</form>';
        if ($ueberall) $o .= '<p class="dk-klein dk-ueberall">' . count($liste) . (count($liste) === 1 ? ' Treffer' : ' Treffer') . ' aus Offen, Beim Arzt und Erledigt · <a href="' . dk_h(self::u($route, ['bereich' => $bereich !== 'offen' ? $bereich : ''])) . '">Suche beenden</a></p>';
        // Filterblasen nur, wo es etwas zu filtern gibt
        $gibt = array_count_values(array_map(fn($x) => (string)$x['quelle'], $liste));
        $blasen = array_filter($liste, fn($x) => (int)$x['dringend'] === 1) ? ['dringend' => 'Dringend'] : [];
        if (count($gibt) > 1) foreach (['fax' => 'Fax', 'scan' => 'Scan', 'kim' => 'KIM', 'email' => 'E-Mail'] as $c => $text) if (isset($gibt[$c])) $blasen[$c] = $text;
        if (array_filter($liste, fn($x) => !in_array($x['p_stand'], ['gefunden', 'telefonbuch', 'hand'], true))) $blasen['ohne'] = 'Ohne Patient';
        if (count($liste) > 1 && $blasen) {
            $o .= '<div class="vg-chips" data-dk-chips>';
            foreach ($blasen as $c => $text) $o .= '<button type="button" class="vg-chip" data-dk-chip="' . $c . '">' . $text . '</button>';
            $o .= '</div>';
        }
        if ($modus === 'eingang' && self::$r['eingang'] && $bereich !== 'papierkorb') $o .= '<form method="post" action="' . dk_h(self::u('/aktion')) . '" class="dk-stapel" data-dk-stapel hidden><input type="hidden" name="csrf" value="' . dk_h(self::$csrf) . '">'
            . '<input type="hidden" name="aktion" value="stapel"><strong data-dk-stapelzahl>0 gewählt</strong><button type="button" class="dk-link" data-dk-alle>Alle</button><input type="hidden" name="was" value=""><button class="button secondary" data-dk-was="erledigen" data-frage="Gewählte erledigen?">Erledigt</button>'
            . '<button class="button secondary" data-dk-was="papierkorb" data-loeschen="Gewählte in den Papierkorb?">Papierkorb</button><button type="button" class="dk-link" data-dk-wahlaus>Abbrechen</button></form>';
        if ($modus === 'eingang' && self::$r['eingang'] && $bereich === 'offen') $o .= self::scanFehler();
        if ($modus === 'vidieren' || in_array($bereich, ['offen', 'arzt'], true)) $o .= self::fehltHeute($personen, $param([]) ? self::u($route, $param([])) : self::u($route));
        $o .= '<p class="dk-hochstand" data-dk-hochstand hidden></p><div class="vg-liste">';
        // „Offen“: Dringendes und Fälliges, dann „Vom Arzt zurück“ (mit Auftrag), dann der Rest. Überschriften nur, wenn etwas zurück ist.
        $gruppe = '';
        $vomArzt = (bool)array_filter($liste, static fn(array $x): bool => self::gruppe($x) === 'arzt');
        $gruppieren = $modus === 'eingang' && $bereich === 'offen' && !$ueberall && array_filter($liste, static fn(array $x): bool => in_array(self::gruppe($x), ['arzt', 'gdt'], true));
        foreach ($liste as $zeile) {
            $zeile['aufgaben_offen'] = $offeneAufgaben[(int)$zeile['id']] ?? 0;
            $zeile['auftraege'] = $auftraege[(int)$zeile['id']] ?? [];
            if ($gruppieren && ($g = self::gruppe($zeile)) !== $gruppe) {
                $gruppe = $g;
                if ($g === 'gdt' || ($g !== 'oben' && $vomArzt)) $o .= '<h3 class="dk-gruppe" data-dk-gruppe="' . $g . '">' . ['arzt' => 'Vom Arzt zurück', 'gdt' => 'Geht gerade an T2med', 'rest' => 'Übrige Post'][$g] . '</h3>';
            }
            $o .= self::zeile($zeile, $d !== null && (int)$zeile['id'] === (int)$d['id'], self::u($route, $param(['id' => (int)$zeile['id']])), $ueberall, $plaetze[(int)$zeile['id']] ?? null);
        }
        if (!$liste) $o .= '<p class="leerstand">' . self::ico($suche !== '' ? 'suche' : 'haken') . dk_h($suche !== '' ? 'Nichts gefunden.' : match ($bereich) {
            'vidieren' => 'Nichts zu vidieren.', 'frist' => 'Keine Anfrage mit Frist.', 'spaeter' => 'Nichts liegt auf Wiedervorlage.', 'arzt' => 'Nichts liegt bei Ärztin oder Arzt.', 'erledigt' => 'Noch nichts erledigt.', 'papierkorb' => 'Der Papierkorb ist leer.', default => 'Der Posteingang ist leer.' }) . '</p>';
        $o .= '<p class="leerstand" data-dk-keine hidden>' . self::ico('filter') . '<span>Kein Dokument passt zu dieser Auswahl.<span data-dk-enter hidden> Mit Enter wird auch der Text aller Dokumente durchsucht.</span></span></p></div></aside>';

        if ($d === null) {
            return $o . '<section class="card dk-leer dk-arbeit"><h2>So kommt Post hierher</h2><p class="muted">Empfangene Faxe und gescannte Post erscheinen von selbst in der Liste links. '
                . 'Gescannt wird in den Netzwerkordner „Scaneingang“; einzelne Dateien laden Sie mit dem „+“ über der Liste hoch.' . (self::$r['admin'] ? ' <a href="' . dk_h(self::u('/einstellungen')) . '#eingaenge">Eingänge einrichten</a>' : '') . '</p></section></div></main>';
        }
        return $o . '<div class="dk-arbeit">' . self::zurListe() . (self::$antwort ? '' : self::lesekopf($d)) . (self::$antwort ? AntwortAnsicht::seite($d, $k) : self::dokument($d, $personen, $k, $modus) . AntwortFeld::schreibfeld($d, $k)) . '</div></div></main>';
    }

    /** Gruppe einer Zeile unter „Offen“, wie in Dokumente::liste sortiert: oben (dringend, Wiedervorlage fällig, Frist nah, nicht in T2med angekommen) | arzt (mit Auftrag zurück) | rest | gdt (geht gerade an T2med). */
    private static function gruppe(array $d): string {
        if ((int)($d['unterwegs'] ?? 0) === 1) return 'gdt';
        return (int)$d['dringend'] === 1 || $d['fehler'] !== '' || Dokumente::wiederFaellig($d) || Frist::nah($d) ? 'oben' : ((int)($d['vom_arzt'] ?? 0) ? 'arzt' : 'rest');
    }

    /** Zeile „Ablage: Erledigt 1 · Papierkorb 0“ unter den Reitern (Bauteil vg-ablage, wie in allen Modulen). */
    private static function ablage(string $bereich, array $z): string {
        $l = [];
        foreach (array_intersect_key(self::BEREICHE, self::ABLAGE) as $b => $text) $l[] = '<a href="' . dk_h(self::u('/', ['bereich' => $b])) . '"' . ($b === $bereich ? ' aria-current="page"' : '') . '>' . $text . "\u{a0}" . '<span class="n">' . (int)$z[$b] . '</span></a>';
        return '<p class="vg-ablage">Ablage: ' . implode('<span>·</span>', $l) . '</p>';
    }

    /** Nach „Liste aktualisieren“ (dokumente.js): Das Dokument war nur von selbst gezeigt, niemand hat es geöffnet (sein Patient gilt dann nicht für den Tab). */
    public static function auto(array $q): bool { return ($q['auto'] ?? '') === '1'; }

    /** Nummer aus der Adresse; eine nur von selbst gezeigte gilt, solange sie noch in der Liste steht (sonst zeigt die Seite wieder die erste). */
    public static function ausWahl(array $q, array $liste): int {
        $id = (int)($q['id'] ?? 0);
        return self::auto($q) && !in_array($id, array_map('intval', array_column($liste, 'id')), true) ? 0 : $id;
    }

    /** Runder Drehpfeil ganz rechts im Listenkopf. $ziel enthält das Dokument nur nach einer Wahl (sonst zeigt das Handy die Liste); am PC behält dokumente.js auch das von selbst gezeigte. */
    public static function aktualisieren(string $ziel): string {
        return '<a class="ib" href="' . dk_h($ziel) . '" data-dk-aktualisieren title="Liste aktualisieren" aria-label="Liste aktualisieren">' . self::ico('aktualisieren') . '</a>';
    }

    /** Nach „Mehrere erledigen“: was wegen einer offenen Aufgabe oder laufenden Frist liegen blieb (die Adresse nennt nur Nummern, nie Titel). */
    private static function uebrig(array $q): string {
        $o = [];
        foreach (array_slice(explode(',', is_string($q['uebrig'] ?? null) ? $q['uebrig'] : ''), 0, 100) as $id) {
            $d = ctype_digit($id) && Dokumente::haelt((int)$id) ? Dokumente::eins((int)$id) : null;
            if ($d) $o[] = '<a href="' . dk_h(self::u('/', ['id' => (int)$d['id']])) . '">' . dk_h(trim(Dokumente::patientName($d) . ' · ' . Dokumente::titel($d), ' ·')) . '</a>';
        }
        return $o ? '<p class="error" role="alert">Nicht erledigt, weil noch eine Aufgabe offen ist oder eine Frist läuft: ' . implode('; ', array_slice($o, 0, 8)) . (count($o) > 8 ? ' und ' . (count($o) - 8) . ' weitere' : '') . '.</p>' : '';
    }

    /** Am Handy und Tablet steht Liste oder Eintrag, nie beides untereinander: der Weg zurück. */
    public static function zurListe(string $ziel = ''): string {
        return '<a class="dk-zurliste" href="' . dk_h($ziel !== '' ? $ziel : (string)self::$nachbarn['ohne']) . '">' . self::ico('zurueck') . 'Zur Liste</a>';
    }

    /**
     * Patient dieses Tabs (Praxisherz.patient, Entscheidung des Nutzers 21.12.2026): wer ein Dokument eines sicher zugeordneten Patienten öffnet, nimmt ihn
     * in die anderen Module mit (dokumente.js). Ohne sicheren Patienten bleibt der gemerkte, wie er ist.
     */
    protected static function tabPatient(array $d): string {
        if (!in_array($d['p_stand'], ['gefunden', 'telefonbuch'], true) || $d['p_nummer'] === '' || $d['p_nachname'] === '' || $d['status'] === 'papierkorb') return '';
        return ' data-dk-patient="' . dk_h((string)json_encode(['nachname' => (string)$d['p_nachname'], 'vorname' => (string)$d['p_vorname'], 'geburtsdatum' => (string)$d['p_geb'], 'nummer' => (string)$d['p_nummer']], JSON_UNESCAPED_UNICODE)) . '"';
    }

    /** Unter „Ausgang“: Verschicktes und die Merkblätter der Praxis. */
    public static function ausgangReiter(bool $merkblaetter): string {
        if (!self::darf('fax')) return '';
        $o = '<nav class="unter-reiter" aria-label="Ausgang">';
        foreach ([['/ausgang', 'senden', 'Fax, E-Mail und KIM', !$merkblaetter], ['/merkblaetter', 'dokument', 'Merkblätter', $merkblaetter]] as [$pfad, $sym, $text, $an])
            $o .= '<a href="' . dk_h(self::u($pfad)) . '"' . ($an ? ' aria-current="page"' : '') . '>' . self::ico($sym) . $text . '</a>';
        return $o . '</nav>';
    }

    /** „Zu vidieren“: alles auf einer Seite oder eins nach dem anderen. */
    private static function vidierReiter(bool $uebersicht): string {
        $o = '<nav class="unter-reiter" aria-label="Ansichten">';
        foreach ([['uebersicht', 'liste', 'Übersicht', $uebersicht], ['', 'dokument', 'Einzeln lesen', !$uebersicht]] as [$a, $sym, $text, $an])
            $o .= '<a href="' . dk_h(self::u('/vidieren', ['ansicht' => $a])) . '"' . ($an ? ' aria-current="page"' : '') . '>' . self::ico($sym) . $text . '</a>';
        return $o . '</nav>';
    }

    /**
     * Eine Kollegin fehlt heute (wie im Telefon): ihre offenen Aufgaben zu Dokumenten mit einem Klick übernehmen, nie mit Grund. Vorlagen übernimmt die
     * ärztliche Vertretung; die Anmeldung sieht nur, wo sie liegen. Nach der Übernahme eine Viertelstunde lang „Rückgängig“.
     */
    private static function fehltHeute(array $personen, string $zurueck): string {
        $merk = self::$zurueck;
        self::$zurueck = $zurueck;                    // zurück in die Liste, nicht zum gerade offenen Dokument
        $o = '';
        foreach (Uebernahme::letzte(self::$login) as $u) $o .= '<div class="dk-fehlt da" role="status">' . self::ico('haken') . '<span>Von <strong>' . dk_h($u['name']) . '</strong> übernommen: '
            . dk_h($u['text']) . (str_contains($u['text'], 'Aufgabe') ? ' · <a href="' . dk_h(self::u('/aufgaben')) . '">ansehen</a>' : '') . '</span>' . self::form('uebernehmen-zurueck', $u['id'], '<button class="small secondary">Rückgängig</button>', 'inline') . '</div>';
        $weg = Vertretung::abwesend();
        foreach (Uebernahme::offen(self::$login, self::$r, $personen) as $login => $p) {
            $meins = Uebernahme::zahl(count($p['aufgaben']), count($p['vorlagen']));
            $v = Vertretung::plan()[$login] ?? '';
            $v = $v !== '' && !isset($weg[$v]) ? (string)(array_column($personen, 'name', 'login')[$v] ?? '') : '';
            $satz = $p['vertretung'] ? Uebernahme::zahl(0, $p['vertretung']) . ' bei ' . ($v !== '' ? $v . ' (Vertretung)' : 'den anderen Ärzten') : '';
            $o .= '<div class="dk-fehlt" id="' . dk_h(Uebernahme::anker((string)$login)) . '"><span><strong>' . dk_h($p['name']) . '</strong> fehlt heute: ' . dk_h($meins !== '' ? $meins : $satz)
                . ($meins !== '' && $satz !== '' ? '<small>' . dk_h($satz) . '</small>' : '') . '</span>'
                . ($meins !== '' ? self::form('uebernehmen', 0, '<input type="hidden" name="von" value="' . dk_h((string)$login) . '"><button class="small secondary">Ich übernehme</button>', 'inline') : '') . '</div>';
        }
        self::$zurueck = $merk;
        return $o === '' ? '' : '<div class="dk-fehlt-alle" data-meldung-hier>' . $o . '</div>';     // Meldungen („nichts mehr zu übernehmen“) unter den Zeilen, nicht in einer
    }

    /** Dateien aus dem Scaneingang, die sich nicht übernehmen ließen: ansehen, noch einmal einlesen oder löschen. */
    private static function scanFehler(): string {
        $l = Verarbeitung::scanFehler();
        if (!$l) return '';
        $o = '<details class="dk-scanfehler" id="scan-fehler"><summary>' . self::ico('warnung') . (count($l) === 1 ? '1 Scan nicht lesbar' : count($l) . ' Scans nicht lesbar') . '</summary><p class="dk-klein">Diese Dateien ließen sich nicht übernehmen (keine PDF-, PNG- oder JPEG-Datei oder beschädigt). Bitte ansehen oder neu scannen.</p><ul>';
        foreach (array_slice($l, 0, 30) as $f) {
            $feld = '<input type="hidden" name="datei" value="' . dk_h($f['name']) . '">';
            $o .= '<li><span><strong>' . dk_h((string)preg_replace('/^\d{8}-\d{6}-/', '', $f['name'])) . '</strong><small>' . dk_h(self::zeit($f['zeit']) . ' · ' . self::groesse($f['groesse'])) . '</small></span>'
                . '<a class="ib klein" href="' . dk_h(self::u('/scan-fehler/' . rawurlencode($f['name']))) . '" title="Datei herunterladen und ansehen" aria-label="Datei herunterladen">' . self::ico('herunter') . '</a>'
                . self::form('scan-fehler-nochmal', 0, $feld . '<button class="ib klein" title="Noch einmal einlesen" aria-label="Noch einmal einlesen">' . self::ico('aktualisieren') . '</button>', 'inline')
                . self::form('scan-fehler-weg', 0, $feld . '<button class="ib klein rot" title="Datei löschen" aria-label="Datei löschen" data-loeschen="Endgültig löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</li>';
        }
        return $o . '</ul></details>';
    }

    /** Filter unter dem Suchfeld: Art, Eingang, Zeitraum. Gilt wie die Suche für Offen, Beim Arzt und Erledigt zusammen. */
    private static function filter(array $f): string {
        $wahl = static function (string $name, string $alle, array $werte, string|int $ist): string {
            $o = '<select name="' . $name . '" aria-label="' . $alle . '" data-dk-filter><option value="">' . $alle . '</option>';
            foreach ($werte as $w => $text) $o .= '<option value="' . dk_h((string)$w) . '"' . ((string)$w === (string)$ist ? ' selected' : '') . '>' . dk_h($text) . '</option>';
            return $o . '</select>';
        };
        return '<details class="dk-filter"' . ($f ? ' open' : '') . '><summary title="Filter: Art, Eingang, Zeitraum"><span class="ib klein">' . self::ico('filter') . '</span><span class="dk-nurlesen">Filter</span>' . ($f ? ' <span class="tag opt">' . count($f) . '</span>' : '') . '</summary><div>'
            . $wahl('art', 'Alle Arten', Dokumente::ARTEN, $f['art'] ?? '') . $wahl('quelle', 'Alle Eingänge', Dokumente::QUELLEN, $f['quelle'] ?? '') . $wahl('tage', 'Jederzeit', self::ZEITRAEUME, $f['tage'] ?? '')
            . '<button class="button secondary">Anwenden</button></div></details>';
    }

    /** Kopf der Seite ohne Patient: ein kurzer Titel und ein Satz, an derselben Stelle wie sonst die Patientenkarte. */
    public static function leereKarte(string $titel, string $satz): string {
        dk_modul();
        return '<div class="pk-platz dk-pk">' . \PraxisherzModul::patientKarte(['name' => $titel, 'info' => $satz]) . '</div>';
    }

    /** Leere Karte mit Suche im Verzeichnis (wie Praxisherz.patientWahl), „Von Hand“ öffnet $formular im Streifen darunter (dokumente.js; ohne Skript ist es offen). */
    public static function patientSuche(string $satz, string $formular): string {
        return '<section class="patient-karte ph-wahl" aria-label="Patient wählen"><div class="pk-marke neutral">' . self::ico('suche') . '<span>Patient</span></div>'
            . '<div class="pk-text ph-suche" data-dk-psuche><input type="search" data-dk-psuche-feld value="" maxlength="100" autocomplete="off" placeholder="Patient suchen: Name, Geburtsdatum oder Patientennummer" aria-label="Patient im Verzeichnis suchen">'
            . '<span class="muted ph-wahl-hinweis" data-dk-pstand aria-live="polite">' . dk_h($satz) . '</span></div>'
            . '<div class="pk-knoepfe"><button type="button" class="pk-knopf secondary mit-icon" data-dk-phand aria-expanded="false" title="Patient von Hand eingeben">' . self::ico('plus') . '<span>Von Hand</span></button></div></section>'
            . '<ul class="ph-treffer" data-dk-ptreffer hidden></ul><div class="pk-anhang dk-pkform" data-dk-pkform>' . $formular . '</div>';
    }

    /** „Anderer Patient“ rechts in der Karte (Lupe) klappt den Streifen darunter auf; der Stift daneben gehört dem Verzeichnis (core.js). */
    public static function anderer(): string {
        return '<button type="button" class="pk-knopf secondary" title="Anderer Patient" aria-label="Anderer Patient" data-dk-pkauf aria-expanded="false">' . self::ico('suche') . '<span>Anderer Patient</span></button>';
    }

    /** „Anderer Patient“ im Streifen unter der Karte: Suche im Verzeichnis, sonst $formular von Hand. Ohne Skript bleiben die Felder sichtbar. */
    public static function patientAendern(string $vorbelegt, string $formular): string {
        return '<div class="pk-anhang dk-pkform" data-dk-pkform hidden><div class="dk-psuche" data-dk-psuche hidden><label class="dk-feld"><span>Anderen Patienten im Verzeichnis suchen</span><input type="search" data-dk-psuche-feld value="' . dk_h($vorbelegt)
            . '" maxlength="100" autocomplete="off" placeholder="Name, Geburtsdatum oder Patientennummer"></label><p class="dk-klein" data-dk-pstand aria-live="polite"></p>'
            . '<button type="button" class="dk-link" data-dk-phand>Von Hand eintragen</button></div>' . $formular . '</div>';
    }

    /**
     * Patientenkarte der Basis über Liste und Dokument (gleich in allen Modulen, docs/MODUL-GESTALTUNG.md): rot mit Herz, wenn der Patient
     * in T2med gefunden ist; blau, wenn er im Verzeichnis gewählt wurde; sonst grau, und der Stand steht vor den Angaben. Mit Patientennummer öffnet ein
     * Klick auf Zeichen oder Namen die Akte. $weg = Mülltonne rechts (Patient vom Dokument nehmen).
     */
    private static function patientKarte(array $d, string $mehr = '', string $weg = ''): string {
        $name = Dokumente::patientName($d);
        dk_modul();
        $stand = (string)$d['p_stand'];
        $wort = ['ki' => 'Von der KI', 'mehrdeutig' => 'Mehrere Treffer', 'unbekannt' => 'Nicht in T2med'][$stand] ?? '';
        $info = implode(' · ', array_filter([$name !== '' ? $wort : '', $d['p_geb'] !== '' ? 'geb. ' . Dokumente::datumText((string)$d['p_geb']) : '', $d['p_nummer'] !== '' ? 'Nr. ' . $d['p_nummer'] : '']));
        // Fax aus einem Pflegeheim des Verzeichnisses: Die Karte bietet „Wohnt in …?“ an, wenn beim Patienten noch kein Heim steht
        $c = $d['quelle'] === 'fax' && $d['status'] !== 'papierkorb' && Faxen::patientSicher($d) ? Faxen::zurFaxnummer((string)$d['herkunft']) : null;
        $wohnt = $c && $c['symbol'] === 'pflegeheim' ? ['wohnt' => ['heim' => $c['rid'], 'bereich' => $c['pos'] > 0 ? $c['bid'] : 0, 'text' => $c['name']]] : [];
        return \PraxisherzModul::patientKarte($wohnt + (($name !== '' ? ['nachname' => (string)$d['p_nachname'], 'vorname' => (string)$d['p_vorname']] : ['name' => $d['p_geb'] !== '' ? 'Name unbekannt' : 'Kein Patient erkannt'])) + ['info' => $info, 't2med' => $stand === 'gefunden',
            'quelle' => $stand === 'telefonbuch' ? 'telefonbuch' : ($stand === 'hand' ? 'hand' : ''), 'akte' => $d['p_nummer'] !== '' && $d['status'] !== 'papierkorb',
            'nummer' => (string)$d['p_nummer'], 'modul' => 'dokumente', 'csrf' => self::$csrf, 'geburtsdatum' => (string)$d['p_geb'], 'vorgang' => (string)$d['id'],
            'besuch' => ['grund' => trim((string)$d['zusammenfassung']) !== '' ? (string)$d['zusammenfassung'] : Dokumente::titel($d), 'dringend' => (int)$d['dringend'] === 1],      // Knopf „Hausbesuch“ der Basis
            'liste' => Liste::vorschlag($d) + (self::vidierbar($d) ? ['eigener' => true] : []),                                                                               // „Auf die Liste“ für den nächsten Kontakt
            // Nur geraten (KI unsicher, mehrere Treffer) oder Papierkorb: nichts aus anderen Modulen zeigen
            'sicher' => $d['status'] !== 'papierkorb' && $stand !== 'mehrdeutig' && !in_array('patient', Dokumente::unsicher($d), true),
            'etikett' => $wort !== '' ? $wort : (['hand' => 'Von Hand', 'telefonbuch' => 'Verzeichnis'][$stand] ?? 'Patient')], $mehr . $weg);
    }

    /** Kopf der Seite: Patientenkarte mit „Patient stimmt“ und „Anderer Patient“, darunter Warnungen und die Auswahl bei mehreren Treffern; ohne Patient die Suche. */
    protected static function patientBereich(array $d, \PraxisherzModul $k): string {
        $id = (int)$d['id'];
        $status = (string)$d['status'];
        $name = Dokumente::patientName($d);
        $darf = self::$r['eingang'] && $status !== 'papierkorb' && !(int)$d['dok_ok'];
        $hindernis = Akte::an() ? Akte::hindernis($k) : '';
        $mehr = '';
        $erneut = in_array($d['p_stand'], ['mehrdeutig', 'unbekannt'], true);
        $suchen = $darf && Akte::an() && $hindernis === '' && $d['p_nachname'] !== '' && $d['p_geb'] !== '' && $d['p_stand'] !== 'gefunden';
        // Unklar, bis jemand „Patient stimmt“ anklickt (gilt dann für das ganze Dokument, Akte::zweifel) oder einen anderen Patienten wählt.
        // Schon vor der Suche in T2med warnen, damit der Klick mit offenen Augen geschieht.
        $passt = $status !== 'papierkorb' && $d['p_nachname'] !== '' && !$erneut ? Akte::zweifel($d) : '';
        // Kaum lesbar ist nur vor der Ablage eine Frage: nicht an Erledigtem oder ohne Weg nach T2med; bei kurzen E-Mails fragt erst „In die Akte“
        $kaum = Akte::an() && $d['quelle'] !== 'mail' && in_array($status, ['lesen', 'offen', 'arzt', 'vidiert'], true) ? Wissen::kaumLesbar($d) : '';
        if ($passt !== $kaum && $passt === Wissen::kaumLesbar($d)) $passt = '';
        $unklar = $passt !== '' || ($status !== 'papierkorb' && !$erneut && in_array('patient', Dokumente::unsicher($d), true));
        if ($passt === '' && $unklar) $passt = 'Die KI war sich beim Patienten nicht sicher. Bitte mit dem Dokument vergleichen.';
        $gesehen = '<input type="hidden" name="gesehen" value="' . dk_h(Akte::patientMarke($d)) . '">';
        if ($suchen) {
            $mehr .= self::form('patient-suchen', $id, ($erneut ? '' : $gesehen) . '<button class="button ' . ($d['p_stand'] === 'mehrdeutig' || self::vidierbar($d) ? 'secondary' : 'primary') . ' pk-knopf pk-wort" title="' . (Akte::gdt($k) ? 'Der Patient wird für das Ablegen in T2med übernommen (mit Patientennummer).' : 'Praxisherz sucht genau diesen Patienten in T2med.') . '">'
                . self::ico($erneut ? 'suche' : 'haken') . ($erneut ? 'Noch einmal suchen' : 'Patient stimmt') . '</button>', 'inline');
        } elseif ($unklar && (self::$r['eingang'] || self::$r['vidieren'])) {
            $mehr .= self::form('patient-stimmt', $id, $gesehen . '<button class="button ' . (self::vidierbar($d) ? 'secondary' : 'primary') . ' pk-knopf pk-wort" title="Danach fragt Praxisherz an diesem Dokument nicht mehr.">' . self::ico('haken') . 'Patient stimmt</button>', 'inline');
        }
        $wahlHinweis = $kaum === '' ? '' : '<p class="dk-grund">' . self::ico('info') . '<span>' . dk_h(Wissen::KAUM_WAHL) . '</span></p>';
        $formular = self::form('patient', $id, ($kaum === '' ? '' : '<input type="hidden" name="kaum" value="1">') . '<input type="hidden" name="quelle" value="" data-dk-pquelle><div data-dk-phandfelder><div class="dk-vier">' . self::feld('Nachname', 'nachname', (string)$d['p_nachname'], 'maxlength="80"') . self::feld('Vorname', 'vorname', (string)$d['p_vorname'], 'maxlength="80"')
                . self::feld('Geburtsdatum', 'geburtsdatum', Dokumente::datumText((string)$d['p_geb']), 'placeholder="TT.MM.JJJJ" maxlength="10" inputmode="numeric"') . self::feld('Patientennummer', 'nummer', (string)$d['p_nummer'], 'maxlength="12" inputmode="numeric"') . '</div>'
                . '<button class="button secondary">Speichern' . (Akte::an() && $hindernis === '' ? ' und suchen' : '') . '</button></div>');
        // Noch kein Patient: an derselben Stelle die Suche im Verzeichnis (dokumente.js); Teile, die schon erkannt sind, stehen dabei und im Formular
        if ($darf && $name === '') {
            $da = implode(' · ', array_filter([$d['p_geb'] !== '' ? 'geb. ' . Dokumente::datumText((string)$d['p_geb']) : '', $d['p_nummer'] !== '' ? 'Nr. ' . $d['p_nummer'] : '']));
            return self::patientSuche($da !== '' ? 'Name nicht erkannt, nur ' . $da : 'Kein Patient erkannt', $formular) . ($wahlHinweis !== '' ? '<div class="pk-anhang">' . $wahlHinweis . '</div>' : '');
        }
        if ($darf) $mehr .= self::anderer();
        // Mülltonne rechts: Patient vom Dokument nehmen (leeres Formular „patient“ = entfernt; danach kann neu gewählt werden)
        $weg = $darf && $name !== '' ? self::form('patient', $id, '<input type="hidden" name="nachname" value=""><input type="hidden" name="vorname" value=""><input type="hidden" name="geburtsdatum" value=""><input type="hidden" name="nummer" value="">'
            . \PraxisherzModul::patientWeg('Patient vom Dokument nehmen', 'data-loeschen="Patient entfernen?"', 'submit'), 'inline') : '';
        $o = self::patientKarte($d, $mehr, $weg);
        // „Anrufen“ steht in der Karte (core.js); ein Anruf dort wird wie bisher als Telefonat am Dokument vermerkt (dokumente.js, ph-angerufen)
        if (isset($k->menue()['apps']['/telefon/']) && $status !== 'papierkorb' && self::patientTelefon($d) !== '')
            $o .= self::form('telefonat', $id, '<input type="hidden" name="an" value="' . dk_h(mb_substr($name, 0, 80)) . '">', 'dk-telefonat');
        if ($passt !== '') $o .= '<div class="pk-anhang dk-pruefen" role="alert"><p><strong>' . self::ico('warnung') . 'Bitte prüfen</strong> ' . dk_h($passt) . '</p></div>';
        if (!$darf) return $o;
        if ($d['p_stand'] === 'mehrdeutig') {
            $wahl = '';
            foreach ((array)json_decode((string)$d['p_treffer'], true) as $p) {
                if (!is_array($p)) continue;
                $wahl .= '<label class="dk-treffer"><input type="radio" name="pid" value="' . dk_h((string)($p['id'] ?? '')) . '" required><span><strong>' . dk_h(trim(($p['nachname'] ?? '') . ', ' . ($p['vorname'] ?? ''), ', ')) . '</strong> · geb. ' . dk_h(Dokumente::datumText((string)($p['geburtsdatum'] ?? '')))
                    . ' · Nr. ' . dk_h((string)($p['nummer'] ?? '')) . ($p['adresse'] ?? '' ? '<br><small>' . dk_h((string)$p['adresse']) . '</small>' : '') . '</span></label>';
            }
            $o .= '<div class="pk-anhang dk-pkwahl"><h3>Mehrere Treffer in T2med</h3>' . $wahlHinweis . self::form('patient-waehlen', $id, $wahl . '<button class="button primary">Diesen Patienten nehmen</button>') . '</div>';
        }
        // Ein Suchfeld über das Telefonbuch des Moduls Telefon (dokumente.js, nur wenn es das Modul gibt); nichts gefunden ⇒ von Hand eintragen.
        // Ohne Skript oder ohne Telefon bleiben die Felder sichtbar.
        return $o . self::patientAendern(trim($d['p_nachname'] . ' ' . $d['p_vorname']), $wahlHinweis . $formular);
    }

    /** Darf die angemeldete Person dieses Dokument jetzt vidieren? */
    protected static function vidierbar(array $d): bool {
        return self::$r['vidieren'] && ($d['status'] === 'arzt' ? Vertretung::sieht(self::$login, (string)$d['arzt']) || Dokumente::dringendFuerAlle($d) : Dokumente::dringendOffen($d));
    }

    /** Dasselbe für eine Nummer (public/index.php). */
    public static function darfVidieren(int $id): bool { $d = Dokumente::eins($id); return $d !== null && self::vidierbar($d); }

    /** Lässt sich das Dokument von hier aus in die Akte legen (Knopf und Text für die Akte sichtbar)? */
    private static function ablegbar(array $d): bool {
        return self::$r['eingang'] && in_array($d['status'], ['offen', 'vidiert'], true) && Akte::an() && !(int)$d['abgelegt'];
    }

    /** Zeile „Gesehen“ für Ärztin oder Arzt, ganz oben am Dokument; dieselben Knöpfe stehen noch einmal unter dem Brief (gesehenUnten). */
    protected static function gesehenZeile(array $d): string {
        if (!self::vidierbar($d)) return '';
        $n = self::$nachbarn;
        return '<form method="post" action="' . dk_h(self::u('/aktion')) . '" class="dk-gesehen" id="dk-gesehen"><input type="hidden" name="csrf" value="' . dk_h(self::$csrf) . '"><input type="hidden" name="aktion" value="vidieren"><input type="hidden" name="id" value="' . (int)$d['id'] . '">'
            . '<input type="hidden" name="weiter" value="1"><input type="hidden" name="zurueck" value="' . dk_h($n['danach'] ?: ($n['davor'] ?: $n['ohne'])) . '">'
            . '<input name="notiz" maxlength="400" data-dk-notizfeld aria-label="Text zur Aufgabe oder Vermerk für die Anmeldung" title="Erst schreiben, zum Beispiel „Medikament halbieren“, dann unten die Aufgabe anklicken: Der Text steht dann in der Aufgabe. Mit „Gesehen“ ist er ein Vermerk für die Anmeldung." placeholder="Text zur Aufgabe oder Vermerk (freiwillig)"><button class="button primary mit-icon">' . self::ico('haken') . 'Gesehen</button>' . self::schnellKnoepfe($d) . self::listeKnopf() . '</form>';
    }

    /** Dieselben Knöpfe nach der letzten Seite: Wer den Brief gelesen hat, ist hier. Sie gehören zum Formular oben, ein getippter Vermerk geht mit. */
    private static function gesehenUnten(array $d): string {
        return self::vidierbar($d) ? '<div class="dk-gesehen unten"><button class="button secondary mit-icon" form="dk-gesehen">' . self::ico('haken') . 'Gesehen</button>' . self::schnellKnoepfe($d, 'dk-gesehen') . '</div>' . self::mitteilenLesen($d) . self::listeKnopf(' unten') : '';
    }

    /** „Patient informieren …“ im Lesemodus auf Handy und Tablet: nach der letzten Seite, weil der Text der Nachricht nicht in die schmale Leiste unten passt. */
    private static function mitteilenLesen(array $d): string {
        $o = '';
        foreach (Vidierknoepfe::alle() as $b) if (Vidierknoepfe::nachricht($b['art']) !== '') $o .= MitteilenAnsicht::vidierKnopf($d, $b, ' form="dk-gesehen-lesen"');
        return $o === '' ? '' : '<div class="dk-schnell dk-mtlesen" role="group" aria-label="Gesehen und Patient informieren"><span class="dk-mtreihe">' . $o . '</span></div>';
    }

    /**
     * Knöpfe der Praxis (Vidierknoepfe) in Reihen (Entscheidung des Nutzers 2.1.2027, Entwurf A): ein Tipp = gesehen, Aufgabe, Nachricht oder Vermerk, nächster Brief. Im Formular immer hinter „Gesehen“, damit Enter im
     * Vermerkfeld „Gesehen“ auslöst.
     */
    private static function schnellKnoepfe(array $d, string $form = ''): string {
        $attr = $form !== '' ? ' form="' . $form . '"' : '';
        $reihen = ['Aufgabe' => '', 'Nachricht' => '', 'ohne' => ''];
        $statt = '';                                                            // Aufgabe, weil keine Nachricht hinausgehen darf: ans Ende der Reihe
        foreach (Vidierknoepfe::alle() as $b) {
            if (Vidierknoepfe::nachricht($b['art']) !== '') {
                $knopf = MitteilenAnsicht::vidierKnopf($d, $b, $attr, $aufgabe);
                if ($aufgabe) $statt .= $knopf; else $reihen['Nachricht'] .= $knopf;
                continue;
            }
            $frist = Vidierknoepfe::fristText($b);
            $reihen[$b['art'] === 'aufgabe' ? 'Aufgabe' : 'ohne'] .= '<button class="button secondary mit-icon" name="knopf" value="' . dk_h($b['id']) . '"' . $attr . ' title="' . ($b['art'] === 'aufgabe' ? 'Gesehen, als Aufgabe an die Anmeldung' . ($frist !== '' ? ', Frist ' . $frist : '') : 'Gesehen, mit diesem Vermerk') . '">'
                . self::ico($b['art'] === 'aufgabe' ? 'checkliste' : 'notiz') . dk_h($b['text']) . ($frist !== '' ? ' <small>' . dk_h($frist) . '</small>' : '') . '</button>';
        }
        // Punkte aus „Zu tun“ des Briefs: ebenfalls ein Klick
        foreach (Dokumente::kern($d)['zu_tun'] as $nr => $t) if (!Dokumente::aufgabeGibtEs((int)$d['id'], $t))
            $reihen['Aufgabe'] .= '<button class="button secondary mit-icon" name="tun[]" value="' . (int)$nr . '"' . $attr . ' title="Gesehen, als Aufgabe an die Anmeldung (aus dem Brief)">' . self::ico('checkliste') . '<span>' . dk_h($t) . '</span></button>';
        $reihen['Aufgabe'] .= $statt;
        $o = '';
        foreach (['Aufgabe' => 'Gesehen und Aufgabe', 'Nachricht' => 'Gesehen und Nachricht', 'ohne' => 'Gesehen ohne Aufgabe'] as $art => $titel) if ($reihen[$art] !== '')
            $o .= '<div class="dk-sreihe" role="group" aria-label="' . $titel . '"><span class="dk-klein">' . $titel . '</span><div class="dk-sk' . ($art === 'Nachricht' ? ' dk-mtreihe' : '') . '">' . $reihen[$art] . '</div></div>';
        return $o === '' ? '' : '<div class="dk-schnell">' . $o . '</div>';
    }

    /** Lesemodus und Übersicht haben den Knopf „Aufgabe“ nicht: Dort wird der eigene Vermerk mit diesem Haken zur Aufgabe. */
    private static function vermerkHaken(): string {
        return '<div class="dk-tun"><label class="dk-haken" title="Der Vermerk wird eine Aufgabe für alle an der Anmeldung"><input type="checkbox" name="vermerk_aufgabe" value="1"> Vermerk als Aufgabe</label></div>';
    }

    /**
     * „Auf die Liste“ beim Vidieren (für den nächsten Kontakt): derselbe Vorschlag wie an der Patientenkarte, hier zum Ändern an Ort und Stelle (dokumente.js setzt ihn über
     * die Karte auf die Liste der Basis; dort steht dann nur „Liste“ mit der Zahl). Das Dokument bleibt offen, „Gesehen“ ist ein eigener Klick. Sichtbar nur, wenn die Karte
     * die Liste zeigt (Recht, sicherer Patient) und das Dokument noch nicht darauf steht – das sagt die Marke am Titel (aufListe).
     */
    private static function listeKnopf(string $klasse = ''): string {
        return '<div class="dk-nk' . $klasse . '" data-dk-nk hidden><span class="dk-klein">Beim nächsten Kontakt:</span><button type="button" class="button secondary mit-icon" data-dk-nkauf aria-expanded="false" title="Für den nächsten Kontakt aufschreiben">' . self::ico('liste') . 'Auf die Liste</button>'
            . '<div class="dk-nkfeld" hidden></div></div>';
    }

    /** Ruhige Marke „auf der Liste“ in einer grauen Zeile am Dokument und in den Listen links; dokumente.js zieht sie nach jedem Schritt an der Liste nach. */
    protected static function aufListe(int $id, string $davor, string $tag = 'span'): string {
        return "<$tag data-dk-aufliste=\"$id\"" . (Liste::offen($id) ? '' : ' hidden') . ' title="Steht auf der Liste für den nächsten Kontakt">' . $davor . "auf\u{a0}der\u{a0}Liste</$tag>";
    }

    /** Der Patient des Dokuments wurde geändert, der Punkt steht noch beim früheren: dokumente.js zeigt das, sobald die Liste dieses Patienten da ist; ohne Patient gleich. */
    private static function listeAndersWo(array $d): string {
        if (!Liste::offen((int)$d['id']) || $d['status'] === 'papierkorb') return '';
        $ohne = Dokumente::patientName($d) === '';
        return '<p class="dk-hin dk-unklar" role="alert" data-dk-listefremd' . ($ohne ? '' : ' hidden') . '>' . self::ico('warnung') . '<span><strong>Steht auf der Liste eines anderen Patienten</strong> '
            . ($ohne ? 'Mit dem richtigen Patienten bitte neu „Auf die Liste“ setzen.' : '„Auf die Liste“ holt es zu diesem Patienten.') . '</span></p>';
    }

    /** Frage vor „In den Papierkorb“: Dringendes, das noch niemand ärztlich gesehen hat, geht nur nach einem deutlichen Hinweis weg. */
    private static function papierkorbFrage(array $d, string $sonst): string {
        return Dokumente::dringendOffen($d) ? 'Noch nicht ärztlich gesehen. Trotzdem?' : $sonst;
    }

    /**
     * Leiste des Lesemodus (nur dort sichtbar, dokumente.css): Patient, Dringend, Zusammenfassung, Blättern zum Dokument davor und danach,
     * „Gesehen und weiter“ für Ärztin oder Arzt. Der Lesemodus selbst ist nur eine Klasse am Dokument der Seite (dokumente.js).
     */
    protected static function lesekopf(array $d): string {
        $n = self::$nachbarn;
        $name = Dokumente::patientName($d);
        $dringend = (int)$d['dringend'] === 1 && ($d['status'] !== 'erledigt' || Dokumente::dringendOffen($d)) && $d['status'] !== 'papierkorb';
        $pfeil = fn(string $ziel, string $symbol, string $text, string $marke) => $ziel !== ''
            ? '<a class="ib" href="' . dk_h($ziel) . '" ' . $marke . ' title="' . $text . '" aria-label="' . $text . '">' . self::ico($symbol) . '</a>'
            : '<span class="ib dk-aus" aria-hidden="true">' . self::ico($symbol) . '</span>';
        $gesehen = '';
        if (self::vidierbar($d)) {
            $ziel = $n['danach'] !== '' ? $n['danach'] : ($n['davor'] !== '' ? $n['davor'] : $n['ohne']);
            $gesehen = '<form method="post" action="' . dk_h(self::u('/aktion')) . '" id="dk-gesehen-lesen"><input type="hidden" name="csrf" value="' . dk_h(self::$csrf) . '"><input type="hidden" name="aktion" value="vidieren"><input type="hidden" name="punkt" value="lesen">'
                . '<input type="hidden" name="id" value="' . (int)$d['id'] . '"><input type="hidden" name="zurueck" value="' . dk_h($ziel) . '"><input type="hidden" name="weiter" value="1"><button class="button primary mit-icon" data-dk-gesehen>' . self::ico('haken') . 'Gesehen und weiter</button>'
                . '<details class="dk-akt rechts dk-lk-vermerk"><summary class="dk-aktknopf" title="Text zur Aufgabe oder Vermerk für die Anmeldung">' . self::ico('bearbeiten') . 'Vermerk</summary><div class="dk-aktfeld"><label class="dk-feld"><span>Text zur Aufgabe oder Vermerk (geht mit jedem Knopf mit)</span><input name="notiz" maxlength="400" data-dk-notizfeld></label>' . self::vermerkHaken() . '</div></details></form>';
        }
        return '<div class="dk-lesekopf" data-dk-lesekopf><div class="dk-lk-wer"><strong>' . dk_h($name !== '' ? $name : 'Ohne Patient') . '</strong>'
            . '<small>' . dk_h(implode(' · ', array_filter([$d['p_geb'] !== '' ? 'geb. ' . Dokumente::datumText((string)$d['p_geb']) : '', $d['p_nummer'] !== '' ? 'Nr. ' . $d['p_nummer'] : '']))) . '</small>'
            . '<small data-dk-lesetitel>' . dk_h(Dokumente::titel($d)) . '</small>' . self::aufListe((int)$d['id'], '', 'small') . ($dringend ? '<span class="tag err">' . dk_h('Dringend' . ($d['dringend_grund'] !== '' ? ': ' . $d['dringend_grund'] : '')) . '</span>' : '') . '</div>'
            . '<div class="dk-lk-zus">' . ($d['zusammenfassung'] !== '' ? nl2br(dk_h((string)$d['zusammenfassung'])) : '<span class="muted">Keine Zusammenfassung.</span>') . '</div>'
            . '<div class="dk-lk-nav">' . ($n['stelle'] > 0 ? '<small>Dokument ' . (int)$n['stelle'] . ' von ' . (int)$n['zahl'] . '</small>' : '')
            . '<div class="dk-lk-knoepfe">' . $pfeil((string)$n['davor'], 'zurueck', 'Dokument davor', 'data-dk-davor') . $gesehen . $pfeil((string)$n['danach'], 'weiter', 'Nächstes Dokument', 'data-dk-danach')
            . '<button type="button" class="ib" data-dk-lesen title="Lesemodus beenden (Esc)" aria-label="Lesemodus beenden">' . self::ico('schliessen') . '</button>' . '</div>'
            . '<small class="dk-lk-tasten"><kbd>←</kbd> <kbd>→</kbd> blättern' . ($gesehen !== '' ? ' · <kbd>Enter</kbd> gesehen' : '') . ' · <kbd>Esc</kbd> zur Liste</small></div>' . ($gesehen !== '' ? self::schnellKnoepfe($d, 'dk-gesehen-lesen') . self::listeKnopf(' lesen') : '') . '</div>';
    }

    /** Karte des Dokuments (Entwurf Dokumente A, 21.12.2026): Titel groß und änderbar, Knopfzeile, Hinweise; darunter links die Seiten, rechts die Zusammenfassung. */
    protected static function dokument(array $d, array $personen, \PraxisherzModul $k, string $modus): string {
        $id = (int)$d['id'];
        $neu = $d['status'] === 'neu';
        $stellen = [];
        if (!$neu) { try { $stellen = Stellen::finden($d); } catch (\Throwable) { $stellen = []; } }
        $titel = Dokumente::titel($d);
        $aendern = self::$r['eingang'] && !in_array($d['status'], ['neu', 'papierkorb'], true);
        $kopf = $aendern
            ? '<h2 data-dk-titel="' . dk_h(self::u('/titel')) . '" data-id="' . $id . '" data-vorschlag="' . dk_h(Dokumente::titelVorschlag($d)) . '" data-max="' . Dokumente::TITEL_MAX . '"><button type="button" class="dk-titel" title="Titel ändern (anklicken)">' . dk_h($titel) . '</button></h2>'
                . '<button type="button" class="ib klein" data-dk-titelstift title="Titel ändern" aria-label="Titel ändern">' . self::ico('bearbeiten') . '</button>'
            : '<h2>' . dk_h($neu ? 'Wird aufbereitet …' : $titel) . '</h2>';
        $quelle = Dokumente::QUELLEN[$d['quelle']] ?? 'Dokument';
        $zeile = implode(' · ', array_filter([(string)$d['absender'], Dokumente::datumText((string)$d['datum']), $quelle . ' ' . self::zeit((int)$d['eingang']), (int)$d['seiten'] . ((int)$d['seiten'] === 1 ? ' Seite' : ' Seiten')]));
        $o = '<section class="card dk-dok"><header class="dk-dokkopf"><button type="button" class="ib" data-dk-listeknopf title="Liste aus- oder einblenden" aria-label="Liste aus- oder einblenden">' . self::ico('liste') . '</button>'
            . '<div class="dk-dokname"><div class="dk-titelzeile">' . $kopf . '</div><p class="muted" title="' . dk_h(($d['herkunft'] !== '' ? 'von ' . $d['herkunft'] . ' · ' : '') . self::groesse((int)$d['groesse'])) . '">' . ($d['absender'] !== '' ? FaxAnsicht::kontaktSymbol(Faxen::vonWem($d) ?? []) : '') . dk_h($zeile) . self::aufListe($id, ' · ') . '</p></div>'
            . (!$neu ? '<button type="button" class="button secondary mit-icon" data-dk-lesen title="Dokument über die ganze Breite, Zusammenfassung oben (Taste L)">' . self::ico('bildschirm') . 'Lesen</button>' : '') . '</header>';
        $o .= self::gesehenZeile($d) . self::aktionen($d, $personen, $k, (bool)$stellen) . self::hinweise($d, $personen);
        if ($neu) return $o . '<p class="leerstand">' . self::ico('wartet') . 'Das Dokument wird gerade aufbereitet (leere Seiten, Drehen, Texterkennung). Die Seite lädt von selbst neu.</p></section>';
        return $o . '<div class="dk-innen">' . self::seiten($d, $stellen, self::gesehenUnten($d)) . self::seitenleiste($d, $personen, $k, $modus) . '</div></section>';
    }

    /** Die Seitenbilder mit Werkzeugen je Seite. */
    protected static function seiten(array $d, array $stellen = [], string $unten = ''): string {
        $id = (int)$d['id'];
        $bearbeiten = self::$r['eingang'] && in_array($d['status'], ['lesen', 'offen', 'vidiert', 'arzt'], true) && !(int)$d['dok_ok'] && $d['quelle'] !== 'mail';   // eine E-Mail wird nicht gedreht oder geteilt
        $pdf = Dokumente::pfad($d);
        $v = is_file($pdf) ? substr(sha1(filemtime($pdf) . '|' . filesize($pdf) . '|150'), 0, 8) : '0';
        $o = '<div class="dk-seiten' . ((int)$d['seiten'] <= 1 ? ' eine' : '') . '">';
        for ($s = 1; $s <= max(1, (int)$d['seiten']); $s++) {
            $o .= '<figure class="dk-seite"><div class="dk-blatt"><img src="' . dk_h(self::u('/seite/' . $id . '/' . $s . '.png', ['v' => $v])) . '" alt="Seite ' . $s . '" loading="lazy">' . Stellen::svg($stellen[$s] ?? []) . '</div><figcaption><span>Seite ' . $s . '</span>';
            if ($bearbeiten) {
                $o .= '<span class="dk-seitenknoepfe">'
                    . self::form('drehen', $id, '<input type="hidden" name="seite" value="' . $s . '"><input type="hidden" name="grad" value="270"><button class="ib klein" title="Nach links drehen" aria-label="Seite ' . $s . ' nach links drehen">' . self::ico('rueckgaengig') . '</button>', 'inline')
                    . self::form('drehen', $id, '<input type="hidden" name="seite" value="' . $s . '"><input type="hidden" name="grad" value="90"><button class="ib klein dk-spiegel" title="Nach rechts drehen" aria-label="Seite ' . $s . ' nach rechts drehen">' . self::ico('rueckgaengig') . '</button>', 'inline')
                    . ((int)$d['seiten'] > 1 ? self::form('seite-loeschen', $id, '<input type="hidden" name="seite" value="' . $s . '"><button class="ib klein rot" data-loeschen="Seite ' . $s . ' entfernen?" title="Seite entfernen" aria-label="Seite ' . $s . ' entfernen">' . self::ico('loeschen') . '</button>', 'inline') : '')
                    . ($s > 1 ? self::form('teilen', $id, '<input type="hidden" name="seite" value="' . $s . '"><button class="ib klein" data-frage="Ab Seite ' . $s . ' abtrennen?" title="Ab hier neues Dokument: Diese und die folgenden Seiten werden ein eigenes Dokument (bei Sammelscans)." aria-label="Ab Seite ' . $s . ' als neues Dokument abtrennen">' . self::ico('kopieren') . '</button>', 'inline') : '')
                    . '</span>';
            }
            $o .= '</figcaption></figure>';
        }
        return $o . $unten . '</div>';
    }

    public static function feld(string $text, string $name, string $wert, string $attr = ''): string {
        return '<label class="dk-feld"><span>' . dk_h($text) . '</span><input name="' . $name . '" value="' . dk_h($wert) . '"' . ($attr !== '' ? ' ' . $attr : '') . '></label>';
    }

    /** Ruhiger Vermerk an einem Dokument, das auf die KI wartet: Es lässt sich ganz normal bearbeiten. */
    protected static function kiFolgt(): string {
        return '<p class="dk-klein dk-kifolgt">' . self::ico('uhr') . dk_h(dk_modul()->kiFolgt(Ki::laden()['anbieter'], Ki::ersatz(dk_modul()))) . ' Was Sie selbst eintragen, bleibt.</p>';
    }

    /** Hinweise über die ganze Breite: was jetzt zählt (Dringend, Vorlage, Wiedervorlage, Vidiert, Doppelt, Fehler). */
    protected static function hinweise(array $d, array $personen): string {
        $id = (int)$d['id'];
        $mfa = self::$r['eingang'];
        $status = (string)$d['status'];
        $o = '';
        if ($status === 'lesen') $o .= '<p class="notice dk-kasten">' . ((int)$d['ki_versuche'] > 0 && $d['ki_fehler'] !== '' ? 'Die KI hat das Dokument noch nicht gelesen (' . dk_h($d['ki_fehler']) . '). Nächster Versuch in Kürze.' : 'Die KI liest das Dokument gerade. Sie können schon damit arbeiten.') . '</p>';
        elseif ($d['ki_stand'] === 'wartet' && in_array($status, ['offen', 'vidiert', 'arzt'], true)) $o .= self::kiFolgt();
        // Was die Nachricht (E-Mail, KIM) außer der Datei mitbrachte
        $bei = json_decode((string)($d['vorgabe'] ?? ''), true);
        if (is_string($bei['warnung'] ?? null)) $o .= '<p class="dk-hin dk-unklar" role="alert">' . self::ico('warnung') . '<span><strong>Signatur nicht gültig</strong> ' . dk_h($bei['warnung']) . '</span></p>';
        if (is_string($bei['text'] ?? null)) $o .= $d['quelle'] === 'kim' ? KimAnsicht::text($d, $bei['text']) : '<details class="dk-unter dk-nachricht"><summary>' . self::ico('mail') . 'Text der Nachricht</summary><div>' . nl2br(dk_h($bei['text'])) . '</div></details>';
        $o .= Beilagen::ansicht($d);
        if ((int)$d['dringend'] === 1 && $status !== 'papierkorb' && ($status !== 'erledigt' || Dokumente::dringendOffen($d))) {
            $o .= '<p class="dk-hin dk-dringend" role="alert">' . self::ico('warnung') . '<span><strong>Dringend</strong> ' . dk_h($d['dringend_grund'] !== '' ? $d['dringend_grund'] : '') . ' '
                . ($d['vidiert_zeit'] ? ($d['vidiert_notiz'] !== '' ? '' : '<small>gesehen von ' . dk_h($d['vidiert_name']) . ', ' . dk_h(self::zeit((int)$d['vidiert_zeit'])) . '</small>') : (Speicher::wert('dringend_arzt') === '1' ? '<small title="Noch von keiner Ärztin, keinem Arzt gesehen – steht bis dahin unter „Zu vidieren“.">noch nicht ärztlich gesehen</small>' : '')) . '</span></p>';
        }
        if ($status === 'arzt') $o .= '<p class="dk-hin dk-vorlage">' . self::ico('arzt') . '<span><strong>' . dk_h($d['arzt_name'] !== '' ? 'Liegt bei ' . $d['arzt_name'] : 'Liegt bei den Ärztinnen und Ärzten') . '</strong>'
            . ($d['arzt_frage'] !== '' ? ' „' . dk_h($d['arzt_frage']) . '“' : '') . ' <small>vorgelegt von ' . dk_h($d['arzt_von']) . ', ' . dk_h(self::zeit((int)$d['arzt_zeit'])) . '</small></span>' . ((int)$d['dok_ok'] && Uebergabe::laufend($id) === null ? '<span class="tag ok">In der Akte</span>' : '') . '</p>' . self::vertretungHinweis($d, $personen);
        if (($d['wieder'] ?? '') !== '' && in_array($status, ['offen', 'vidiert'], true)) $o .= '<div class="dk-hin dk-wieder' . (Dokumente::wiederFaellig($d) ? ' faellig' : '') . '">' . self::ico('kalender') . '<span><strong>' . (Dokumente::wiederFaellig($d) ? 'Wiedervorlage fällig' : 'Wiedervorlage am ' . dk_h(Dokumente::datumText((string)$d['wieder']))) . '</strong>'
            . ($d['wieder_notiz'] !== '' ? ' ' . dk_h((string)$d['wieder_notiz']) : '') . '</span>' . ($mfa ? self::form('wiedervorlage-weg', $id, '<button class="dk-link">' . (Dokumente::wiederFaellig($d) ? 'Wiedervorlage abhaken' : 'Aufheben') . '</button>', 'inline') : '') . '</div>';
        // Vermerk der Ärztin, des Arztes: Auftrag an die Anmeldung. Ohne Vermerk steht „Vidiert“ nur rechts unter „Bearbeitung“.
        if ($d['vidiert_zeit'] && $d['vidiert_notiz'] !== '') $o .= '<p class="dk-hin dk-vidiert">' . self::ico('haken') . '<span><strong>Vidiert von ' . dk_h($d['vidiert_name']) . '</strong> „' . dk_h($d['vidiert_notiz']) . '“</span></p>';
        $gleich = (int)($d['gleich'] ?? 0) > 0 && !in_array($status, ['erledigt', 'papierkorb'], true) ? Dokumente::eins((int)$d['gleich']) : null;
        if ($gleich !== null && $gleich['status'] !== 'papierkorb') {
            $o .= '<div class="dk-hin dk-doppelt">' . self::ico('kopieren') . '<span><strong>Vermutlich doppelt</strong> mit <a href="' . dk_h(self::u('/', ['id' => (int)$gleich['id'], 'bereich' => $gleich['status'] === 'erledigt' ? 'erledigt' : ($gleich['status'] === 'arzt' ? 'arzt' : '')])) . '" title="Fast derselbe Inhalt: ' . dk_h((Dokumente::QUELLEN[$gleich['quelle']] ?? 'Dokument') . ', eingegangen ' . self::zeit((int)$gleich['eingang']) . (isset(self::STATUS_TEXT[$gleich['status']]) ? ', ' . mb_strtolower(self::STATUS_TEXT[$gleich['status']]) : '')) . '">'
                . dk_h(Dokumente::titel($gleich)) . '</a></span>'
                . ($mfa && $status !== 'neu' ? self::form('papierkorb', $id, '<button class="button secondary small mit-icon" data-loeschen="' . self::papierkorbFrage($d, 'Dieses in den Papierkorb?') . '">' . self::ico('loeschen') . 'In den Papierkorb</button>', 'inline') : '') . '</div>';
        }
        $o .= self::nachrichtZeile($d) . Uebergabe::hinweis($d) . self::listeAndersWo($d) . FristAnsicht::kasten($d) . AntwortAnsicht::faxHinweise($d) . KimAnsicht::stand($d) . AntwortFeld::mailStand($d) . KimFreiAnsicht::stand($d) . MitteilenAnsicht::stand($d, dk_modul());
        if (($u = Akte::unklar($d)) !== null && !$u['frisch'] && in_array($status, ['offen', 'vidiert'], true)) $o .= '<div class="dk-hin dk-unklar" role="alert">' . self::ico('warnung') . '<span><strong>' . \PraxisherzMarke::FRAGE . '</strong> Gemeint ist: ' . ($u['teil'] === 'eintrag_ok' ? 'der Eintrag' : 'das Dokument') . '. ' . dk_h($d['fehler'] !== '' ? $d['fehler'] : Akte::DOK_UNKLAR)
            . (self::$r['eingang'] ? '</span>' . self::form('akte-steht', $id, '<button class="button secondary small mit-icon">' . self::ico('haken') . \PraxisherzMarke::JA . '</button>', 'inline') : '</span>') . '</div>';
        elseif ($d['fehler'] !== '') $o .= '<p class="error dk-kasten">Das Dokument kam nicht in T2med an: ' . dk_h($d['fehler']) . ($status !== 'papierkorb' && !(int)$d['abgelegt'] ? ' Bitte noch einmal „In die Akte“ drücken.' : '') . '</p>';
        return $o === '' ? '' : '<div class="dk-hinweise">' . $o . '</div>';
    }

    /** „Anhang 1 von 3 derselben Nachricht“ mit den anderen und dem Ausweg, wenn dieser hier doch jemand anderem gehört (Geschwister). */
    private static function nachrichtZeile(array $d): string {
        $alle = Geschwister::alle($d);
        $nr = array_search((int)$d['id'], array_map('intval', array_column($alle, 'id')), true);
        if ($nr === false) return '';
        $l = [];
        foreach ($alle as $i => $s) {
            if ($i === $nr) continue;
            $titel = Dokumente::titel($s);
            // Der Absender ist bei allen derselbe: der Betreff unterscheidet sie
            $text = ($i + 1) . (count($alle) > 5 ? '' : ': ' . mb_strimwidth($s['titel_hand'] === '' && $s['betreff'] !== '' ? (string)$s['betreff'] : $titel, 0, 40, '…'));
            $ziel = (int)$s['mail_ordner'] > 0 && self::$r['eingang'] ? self::u('/emails', ['id' => (int)$s['id']]) : (self::$r['eingang']
                ? self::u('/', ['id' => (int)$s['id'], 'bereich' => in_array($s['status'], ['erledigt', 'arzt'], true) ? $s['status'] : '']) : self::u('/vidieren', ['id' => (int)$s['id']]));
            $l[] = '<a href="' . dk_h($ziel) . '" title="' . dk_h('Anhang ' . ($i + 1) . ': ' . $titel) . '">' . dk_h($text) . '</a>' . (Geschwister::verschieden($s, $d) ? ' (anderer Patient)' : '');
        }
        return '<div class="dk-hin dk-doppelt dk-anhaenge">' . self::ico('dokument') . '<span><strong>Anhang ' . ($nr + 1) . ' von ' . count($alle) . ' derselben Nachricht</strong> ' . implode(' · ', $l) . '</span>'
            . (self::$r['eingang'] && Geschwister::offen($d) ? self::form('nachricht-loesen', (int)$d['id'], '<button class="dk-link" title="Der Patient gilt sonst für alle Anhänge der Nachricht. Gehört dieser jemand anderem, hier trennen und dann den Patienten wählen.">Nur dieses Dokument</button>', 'inline') : '') . '</div>';
    }

    /**
     * Absender und Verzeichnis der Praxis, ein Klick: Vorschlag bei Scans (nur bei genau einem Treffer) oder einen unbekannten Absender eintragen. Offen zu sehen nur,
     * wo etwas zu tun ist – bei Briefen von Einrichtungen; sonst steht der Weg unter „Angaben“.
     */
    private static function absenderZeile(array $d): string {
        $id = (int)$d['id'];
        if ($d['status'] === 'erledigt') return '';
        if ($v = Wissen::vorschlag($d)) {
            return '<div class="dk-absender">' . self::ico('adressbuch') . '<span>' . ($v['woher'] === 'verzeichnis' ? 'Absender laut Verzeichnis: ' : 'Absender wie beim letzten Mal: ') . '<strong>' . dk_h($v['absender']) . '</strong></span>'
                . self::form('absender-nehmen', $id, '<input type="hidden" name="absender" value="' . dk_h($v['absender']) . '"><button class="small secondary">Übernehmen</button>', 'inline') . '</div>';
        }
        $kim = $d['quelle'] === 'kim';           // per KIM schreibt nie ein Patient: auch ohne typischen Brief anbieten
        $stand = $kim || isset(Wissen::SYMBOL[$d['art']]) ? Wissen::neuerAbsender($d) : 'nein';
        if ($stand === 'gemeldet') return '<div class="dk-absender">' . self::ico('haken') . '<span><strong>' . dk_h((string)$d['absender']) . '</strong> wird ins Verzeichnis eingetragen.</span></div>';
        if ($stand !== '') return '';
        return '<div class="dk-absender">' . self::ico('adressbuch') . '<span><strong>' . dk_h((string)$d['absender']) . '</strong> steht noch nicht im Verzeichnis.<small>' . dk_h(self::absenderAdresse($d)) . '</small></span>'
            . self::form('absender-verzeichnis', $id, '<button class="small secondary" title="Legt die Einrichtung mit dieser Nummer oder Adresse an. Beim nächsten Mal erkennt Praxisherz sie daran.">' . ($kim ? 'Als Kontakt anlegen' : 'Ins Verzeichnis') . '</button>', 'inline')
            . ($kim ? AntwortFeld::sucheKnopf('Im KIM-Verzeichnis nachsehen', ['name' => (string)$d['absender'], 'kim' => self::absenderAdresse($d)]) : '') . '</div>';
    }

    /** Faxnummer oder Adresse, mit der ein neuer Absender ins Verzeichnis kommt: sichtbar, damit niemand einen Faxdienst als Klinik einträgt. */
    private static function absenderAdresse(array $d): string { return $d['quelle'] === 'fax' ? 'Fax ' . Faxen::anzeige(Faxen::nummer((string)$d['herkunft'])) : Faxen::adresse((string)$d['herkunft']); }

    /** Rechts: Zusammenfassung (direkt änderbar), Angaben, Bearbeitung (offen), Aufgaben, Text für die Akte, frühere Dokumente. Leeres entfällt. */
    protected static function seitenleiste(array $d, array $personen, \PraxisherzModul $k, string $modus): string {
        $id = (int)$d['id'];
        $mfa = self::$r['eingang'];
        $status = (string)$d['status'];
        $o = '<aside class="dk-rechts">' . self::zusammenfassung($d) . self::telefonatKarte($d);
        $o .= $absender = $mfa && !in_array($status, ['neu', 'lesen', 'papierkorb'], true) ? self::absenderZeile($d) : '';

        // Angaben: zugeklappt mit Kurzinfo (offen, solange noch nichts erfasst ist)
        $unsicher = $status !== 'papierkorb' ? Dokumente::unsicher($d) : [];
        $frag = static fn(string $f): string => in_array($f, $unsicher, true) ? ' <span class="tag warn" title="Die KI war sich bei dieser Angabe nicht sicher. Bitte mit dem Dokument vergleichen.">bitte prüfen</span>' : '';
        $leer = $d['art'] === '' && $d['absender'] === '' && $d['zusammenfassung'] === '' && $status !== 'lesen';
        $o .= '<details class="dk-fold" data-dk-angaben' . ($leer && $mfa && $status !== 'papierkorb' ? ' open' : '') . '><summary><h3>Angaben' . (array_intersect(['absender', 'datum'], $unsicher) ? ' <span class="tag warn">bitte prüfen</span>' : '') . '</h3><span class="dk-foldinfo">' . dk_h(implode(' · ', array_filter([Dokumente::ARTEN[$d['art']] ?? '', Dokumente::datumText((string)$d['datum'])]))) . '</span></summary>';
        $o .= '<dl class="dk-dl"><dt>Art</dt><dd>' . dk_h(Dokumente::ARTEN[$d['art']] ?? '–') . '</dd><dt>Absender</dt><dd>' . dk_h($d['absender'] !== '' ? $d['absender'] : '–') . $frag('absender') . '</dd><dt>Datum</dt><dd>' . dk_h(Dokumente::datumText((string)$d['datum']) ?: '–') . $frag('datum') . '</dd></dl>';
        if ($d['herkunft'] !== '') $o .= '<p class="dk-klein">Eingegangen von ' . dk_h((string)$d['herkunft']) . '</p>'
            . ($mfa && $absender === '' && $status !== 'papierkorb' && Wissen::neuerAbsender($d) === '' ? self::form('absender-verzeichnis', $id, '<button class="dk-link" title="Legt „' . dk_h((string)$d['absender']) . '“ mit dieser Adresse als feste Einrichtung im Verzeichnis der Praxis an. Nur für Einrichtungen, nicht für Patienten.">Als Einrichtung ins Verzeichnis</button>', 'inline') : '');
        if ($mfa && $status !== 'papierkorb') {
            $arten = '';
            foreach (Dokumente::ARTEN as $a => $text) $arten .= '<option value="' . $a . '"' . ($d['art'] === $a || ($d['art'] === '' && $a === 'sonstiges') ? ' selected' : '') . '>' . dk_h($text) . '</option>';
            $o .= self::form('angaben', $id, '<label class="dk-feld"><span>Art</span><select name="art">' . $arten . '</select></label>' . self::feld('Absender', 'absender', (string)$d['absender'], 'maxlength="120" list="dk-absender" autocomplete="off" data-dk-absender="' . dk_h(self::u('/absender')) . '"') . '<datalist id="dk-absender"></datalist>'
                . self::feld('Kurzname für die Benennung (Fachrichtung, Ort oder Name)', 'kurz', (string)$d['kurz'], 'maxlength="40" placeholder="z. B. Neurologie"')
                . '<div class="dk-zwei">' . self::feld('Datum des Dokuments', 'datum', (string)$d['datum'] !== '' ? (string)$d['datum'] : date('Y-m-d'), 'type="date" min="1900-01-01" max="' . date('Y-m-d', time() + 86400) . '" title="h = heute, g = gestern, m = morgen, + und − = einen Tag weiter bzw. zurück"') . self::feld('Betreff', 'betreff', (string)$d['betreff'], 'maxlength="' . Dokumente::BETREFF_MAX . '"') . '</div>'
                . '<label class="dk-haken"><input type="checkbox" name="dringend" value="1"' . ((int)$d['dringend'] ? ' checked' : '') . '> Dringend</label>'
                . self::feld('Warum dringend', 'dringend_grund', (string)$d['dringend_grund'], 'maxlength="160"')
                . '<button class="button secondary">Speichern</button>');
        }
        if ($mfa && Ki::an() && in_array($status, ['offen', 'vidiert'], true) && $d['ki_stand'] !== 'wartet') $o .= self::form('neu-lesen', $id, '<button class="dk-link" data-frage="Neu lesen lassen?" title="Die KI liest das Dokument neu und überschreibt Art, Absender und Zusammenfassung.">Von der KI neu lesen lassen</button>');
        $o .= '</details>';
        $o .= self::bearbeitung($d);
        $aufgaben = Dokumente::aufgaben($id);
        if ($aufgaben) {
            $offen = count(array_filter($aufgaben, static fn($a) => !(int)$a['erledigt']));
            $o .= '<details class="dk-fold" data-dk-aufgaben' . ($offen > 0 ? ' open' : '') . '><summary><h3>Aufgaben</h3><span class="dk-foldinfo">' . ($offen > 0 ? '<span class="tag warn">' . $offen . ' offen</span>' : 'alle erledigt') . '</span></summary><ul class="dk-aufgaben">';
            foreach ($aufgaben as $a) $o .= self::aufgabe($a, $id);
            $o .= '</ul></details>';
        }
        if (self::ablegbar($d)) $o .= self::akteKarte($d, $k);
        return $o . self::fruehereKarte($d) . '</aside>';
    }

    /**
     * Zusammenfassung mit den Kernaussagen. Der Text lässt sich an Ort und Stelle ändern (anklicken, tippen, Feld verlassen = gespeichert, dokumente.js);
     * was die KI geschrieben hatte, bleibt aufgehoben und kommt mit einem Klick zurück.
     */
    private static function zusammenfassung(array $d): string {
        $kern = self::kernKarte($d) . ErinnernAnsicht::liste($d);
        $text = (string)$d['zusammenfassung'];
        $aendern = self::$r['eingang'] && !in_array($d['status'], ['neu', 'papierkorb'], true);
        if ($text === '' && $kern === '' && !$aendern) return '';
        $eigen = (string)$d['zus_von'] !== '';
        $marke = $eigen ? '<span class="tag" data-dk-zusmarke>geändert von ' . dk_h((string)$d['zus_von']) . '</span>' : ($d['ki_stand'] === 'ok' && $text !== '' ? '<span class="tag opt" data-dk-zusmarke>KI</span>' : '<span class="tag" data-dk-zusmarke hidden></span>');
        $o = '<section class="dk-zusk"><div class="dk-zuskopf"><h3>Zusammenfassung</h3>' . $marke
            . ($aendern ? '<button type="button" class="ib klein" data-dk-zusstift title="Zusammenfassung ändern" aria-label="Zusammenfassung ändern">' . self::ico('bearbeiten') . '</button>' : '') . '</div>';
        if (!$aendern) return $o . ($text !== '' ? '<p class="dk-zus">' . dk_h($text) . '</p>' : '') . $kern . '</section>';
        $akte = !self::ablegbar($d) ? '' : ((string)$d['akte_text'] !== '' ? ' In die Akte geht Ihr eigener „Text für die Akte“ weiter unten.' : ' Dieser Text geht so in die Akte.');
        return $o . '<div data-dk-zus="' . dk_h(self::u('/zusammenfassung')) . '" data-id="' . (int)$d['id'] . '" data-max="' . Dokumente::ZUS_MAX . '"><p class="dk-zus' . ($text === '' ? ' leer' : '') . '" data-dk-zustext title="Anklicken und ändern">' . ($text !== '' ? dk_h($text) : 'Zusammenfassung schreiben …') . '</p>'
            . '<div data-dk-zusfeld hidden><textarea maxlength="' . Dokumente::ZUS_MAX . '" rows="5" aria-label="Zusammenfassung" data-nicht-merken>' . dk_h($text) . '</textarea><p class="dk-klein">Speichert von selbst beim Verlassen des Feldes.' . $akte . '</p></div>'
            . '<button type="button" class="dk-link" data-dk-zuski' . ((string)$d['zus_ki'] !== '' ? '' : ' hidden') . '>' . self::ico('rueckgaengig') . 'KI-Text wiederherstellen</button></div>' . $kern . '</section>';
    }

    /** „Bearbeitung“: was Anmeldung und Ärztinnen, Ärzte mit dem Dokument gemacht haben, das Neueste zuerst. Technisches steht nur unter „Mehr“ → „Technischer Verlauf“. */
    private static function bearbeitung(array $d): string {
        $l = Dokumente::bearbeitung($d);
        if (!$l) return '';
        $o = '<section class="dk-bearb"><h3>Bearbeitung</h3><ol>';
        foreach ($l as $v) $o .= '<li><p><strong>' . dk_h((string)$v['wer']) . ':</strong> ' . dk_h((string)$v['text']) . '</p><small>' . dk_h(self::zeit((int)$v['zeit'])) . '</small></li>';
        return $o . '</ol></section>';
    }

    /** Zeile „Technischer Verlauf“ im Menü „Mehr“: jeder Eintrag, auch Eingang, KI und Aufbereitung. */
    private static function verlaufZeile(array $d): string {
        $verlauf = Dokumente::verlauf((int)$d['id']);
        $o = '';
        foreach ($verlauf as $v) $o .= '<li><span>' . dk_h(self::zeit((int)$v['zeit'])) . '</span> ' . dk_h($v['text']) . ($v['wer'] !== '' ? ' <small>(' . dk_h($v['wer']) . ')</small>' : '') . '</li>';
        $schritte = array_filter(explode("\n", (string)$d['schritte']));
        if ($schritte) $o .= '<li><span>Aufbereitung</span> ' . dk_h(implode(', ', $schritte)) . '</li>';
        return $o === '' ? '' : '<details class="dk-unter dk-verlauf"><summary>' . self::ico('uhr') . 'Technischer Verlauf</summary><div><ul>' . $o . '</ul></div></details>';
    }

    /** Aktionen als Leiste unter dem Titel; was Angaben braucht, klappt als Feld darunter auf. */
    protected static function aktionen(array $d, array $personen, \PraxisherzModul $k, bool $stellen = false, string $vorn = '', array $extra = []): string {
        $id = (int)$d['id'];
        $status = (string)$d['status'];
        $istMail = $d['quelle'] === 'mail';
        $pdf = '<a href="' . dk_h(self::u('/datei/' . $id)) . '" title="' . dk_h(Dokumente::dateiname($d)) . '">' . self::ico('herunter') . 'Als PDF herunterladen</a>';
        if ($stellen) $pdf = '<button type="button" data-dk-stellen aria-pressed="true" title="Gelb = Patient, blau = Datum des Schreibens, grün = Diagnose und Medikation">' . self::ico('suche') . '<span data-dk-stellentext>Fundstellen ausblenden</span></button>' . $pdf;
        $antworten = AntwortFeld::knopf($d, $k);          // ein Knopf für alle Wege zum Absender
        $senden = AntwortAnsicht::senden($d);
        $technik = array_filter([$pdf, self::verlaufZeile($d)]);
        // Im Menü „Mehr“: was Angaben braucht, klappt an Ort und Stelle auf
        $unter = static fn(string $symbol, string $titel, string $innen): string => '<details class="dk-unter"><summary>' . self::ico($symbol) . $titel . '</summary><div>' . $innen . '</div></details>';
        $merken = !$istMail && ErinnernAnsicht::an($d) ? [$unter('glocke', 'Patient erinnern', ErinnernAnsicht::menue($d))] : [];          // auch beim Arzt und nach „Erledigt“
        // „Befund mitteilen“: häufig, deshalb in der Knopfzeile und nicht unter „Mehr“
        $mt = MitteilenAnsicht::feld($d, $k);
        $mitteilen = $mt === null ? '' : '<details class="dk-akt dk-mtfeld"><summary class="dk-aktknopf" title="Dem Patienten eine kurze Nachricht zum Befund schicken">' . self::ico('sms') . '<span class="dk-aktwort">Mitteilen</span></summary><div class="dk-aktfeld"><h3>Befund mitteilen</h3>' . $mt . '</div></details>';
        if (!self::$r['eingang']) return $status === 'neu' ? '' : '<div class="dk-aktionen" data-dk-aktionen>' . $antworten . $mitteilen . '<span class="dk-aktende">' . $senden . self::mehrMenue($merken, $technik) . '</span></div>';
        $aktiv = in_array($status, ['offen', 'vidiert'], true);
        $ohnePatient = $istMail && Dokumente::patientName($d) === '' && in_array(Mailarchiv::mail($d)['art'], MailAnsicht::OHNE_PATIENT, true);
        $auf = static fn(string $symbol, string $titel, string $innen, string $klasse = ''): string =>
            '<details class="dk-akt' . $klasse . '"><summary class="dk-aktknopf" title="' . $titel . '" aria-label="' . $titel . '">' . self::ico($symbol) . '<span class="dk-aktwort">' . $titel . '</span></summary><div class="dk-aktfeld">' . $innen . '</div></details>';
        // Knopfzeile (Entscheidung des Nutzers 21.12.2026, Entwurf Dokumente A; ersetzt die runden Knöpfe vom 20.12.): links die drei täglichen Schritte,
        // rechts „Aufgabe“ und „Mehr“ mit allem Seltenen, jeweils mit Symbol und Wort.
        $o = $vorn . $antworten;                     // z. B. „Antworten“ an einer E-Mail
        $aufgabe = $grund = $leise = '';
        $weiter = $rest = [];
        if ($aktiv) {
            if ((int)$d['abgelegt']) $o .= '<span class="tag ok" title="In der Akte seit ' . dk_h(self::zeit((int)$d['abgelegt'])) . '">In der Akte</span>';
            elseif (($lauf = Uebergabe::laufend($id)) !== null && $lauf['art'] !== 'arzt') $o .= '<span class="tag opt">Geht an T2med</span>';
            elseif ($ohnePatient) { /* Rechnung, Werbung …: gehört in keine Patientenakte */ }
            elseif (Akte::an()) {
                $fehlt = Akte::hinweis($k);
                $geht = $fehlt === null && $d['p_stand'] === 'gefunden';
                // Gehört noch eine angekommene Antwort in die Akte, ist deren Knopf im Kasten der nächste Schritt, nicht dieser
                $antwortFehlt = (bool)array_filter(Faxen::zumDokument($id), Faxen::akteOffen(...));
                // Ein Klick (Wunsch des Nutzers 21.12.2026): der Knopf schickt das Formular „Text für die Akte“ rechts ab – mit dem Text, der dort steht.
                $o .= '<button form="dk-akte-form" class="button ' . ($geht && !$antwortFehlt && !self::vidierbar($d) ? 'primary' : 'secondary') . ' mit-icon"' . ($geht ? '' : ' disabled') . (($uf = Akte::unklar($d)) !== null ? ' data-frage="In T2med nachgesehen?"' : ($geht && $istMail && Akte::zweifel($d) === Wissen::KURZE_MAIL ? ' name="trotzdem" value="1" data-frage="E-Mail gehört zum Patienten?" title="' . dk_h(Wissen::KURZE_MAIL) . '"' : '')) . '>' . self::ico('ordner') . ($uf !== null ? \PraxisherzMarke::NEIN : ((int)$d['dok_ok'] ? 'Eintrag in die Akte' : 'In die Akte')) . '</button>';
                if ($fehlt !== null) $grund = self::fehlt($fehlt['text'], $fehlt['link'], $fehlt['knopf']);
                elseif (!$geht) $grund = Dokumente::patientName($d) === '' || $d['p_geb'] === '' ? 'Zum Ablegen fehlt noch der Patient. <button type="button" class="dk-link" data-dk-pkauf>Patient eintragen</button>'
                    : ($d['p_stand'] === 'unbekannt' ? 'Zum Ablegen fehlt der Patient aus T2med. <button type="button" class="dk-link" data-dk-pkauf>Anderer Patient</button>' : ($d['p_stand'] === 'mehrdeutig' ? 'Für die Akte bitte oben den richtigen Patienten wählen.' : 'Für die Akte bitte oben „Patient stimmt“ drücken.'));
            } elseif (($fehlt = Akte::hinweis($k)) !== null) { $grund = self::fehlt($fehlt['text'], $fehlt['link'], $fehlt['knopf']); $leise = ' leise'; }       // in Praxen ohne Freischaltung an jedem Dokument
            $aerzte = '<option value="">Alle Ärztinnen und Ärzte</option>';
            $liste = Dokumente::aerzte($personen);
            foreach ($liste as $p) $aerzte .= '<option value="' . dk_h($p['login']) . '">' . dk_h($p['name'] . Vertretung::zusatz((string)$p['login'], $liste)) . '</option>';
            $o .= $auf('arzt', 'An Arzt', ($liste ? '' : '<p class="dk-klein">' . self::fehlt('Noch darf niemand Dokumente vidieren.', '/verwaltung/gruppen', 'Recht vergeben') . '</p>') . self::form('an-arzt', $id, '<label class="dk-feld"><span>An</span><select name="arzt">' . $aerzte . '</select></label>'
                . '<label class="dk-feld"><span>Frage oder Hinweis (freiwillig)</span><input name="frage" maxlength="300" placeholder="z. B. Termin vorziehen?"></label><button class="button primary">Vorlegen</button>'));
            $erledigtFrage = Dokumente::dringendOffen($d) ? 'Noch nicht ärztlich gesehen. Trotzdem?' : (Dokumente::aufgabeOffen($id) ? 'Aufgabe noch offen. Trotzdem?' : (Frist::laeuft($d) ? 'Anfrage beantwortet?' : ''));
            $o .= $mitteilen; $mitteilen = '';
            // Wer vidiert, schließt mit „Gesehen“ ab: dann steht „Erledigt“ unter „Mehr“
            $beimArzt = self::vidierbar($d);
            $erledigt = self::form('erledigen', $id, '<button' . ($beimArzt ? '' : ' class="button secondary mit-icon"') . ' data-dk-erledigt title="' . (Akte::an() && !(int)$d['abgelegt'] ? 'Erledigt, ohne es in die Akte zu legen (Taste E)' : 'Taste E') . '"' . ($erledigtFrage !== '' ? ' data-frage="' . $erledigtFrage . '"' : '') . '>' . self::ico('haken') . 'Erledigt</button>', 'inline');
            if ($beimArzt) $merken[] = $erledigt; else $o .= $erledigt;
            if (($d['wieder'] ?? '') === '') $merken[] = $unter('kalender', 'Wieder vorlegen', self::form('wiedervorlage', $id, '<label class="dk-feld"><span>Wieder vorlegen am</span><input type="date" name="wieder" required min="' . date('Y-m-d', time() + 86400) . '"></label>'
                . '<label class="dk-feld"><span>Warum (freiwillig)</span><input name="wieder_notiz" maxlength="200" placeholder="z. B. Befund nachfragen"></label><p class="dk-klein">Bis dahin steht ' . ($istMail ? 'die E-Mail im Ordner mit dem Datum.' : 'das Dokument unter „Später“, am Tag selbst wieder oben im Posteingang.') . '</p><button class="button secondary">Wieder vorlegen</button>'));
        }
        if ($status === 'arzt') $o .= self::form('zurueckholen', $id, '<button class="button secondary mit-icon">' . self::ico('zurueck') . 'Vorlage zurückholen</button>', 'inline');
        if ($status !== 'papierkorb') {
            $fuer = '<option value="">Alle</option>';
            $plaetze = AufgabenModul::plaetze();
            if ($plaetze) {
                $fuer .= '<optgroup label="Arbeitsplatz">';
                foreach ($plaetze as $pid => $pname) $fuer .= '<option value="p:' . (int)$pid . '">' . dk_h($pname) . '</option>';
                $fuer .= '</optgroup><optgroup label="Person">';
            }
            foreach ($personen as $p) $fuer .= '<option value="' . dk_h($p['login']) . '">' . dk_h($p['name']) . '</option>';
            if ($plaetze) $fuer .= '</optgroup>';
            $aufgabe = $auf('checkliste', 'Aufgabe', self::form('aufgabe', $id, '<label class="dk-feld"><span>Was ist zu tun?</span><input name="text" maxlength="' . Dokumente::AUFGABE_MAX . '" required placeholder="z. B. Patient anrufen, Termin vereinbaren"></label>'
                . '<div class="dk-zwei"><label class="dk-feld"><span>Für</span><select name="fuer">' . $fuer . '</select></label><label class="dk-feld"><span>Fällig</span><input type="date" name="faellig"></label></div><button class="button primary">Anlegen</button>'), ' rechts');
        }
        if (self::$r['fax'] && !in_array($status, ['neu', 'papierkorb'], true)) {
            $weiter[] = self::form('fax-entwurf', $id, '<button title="Legt eine Kopie als Entwurf in den Ausgang: für mehrere Empfänger, weitere Anhänge oder KIM.">' . self::ico('fax') . 'In den Ausgang legen</button>', 'inline');
            $weiter[] = self::form('fax-entwurf', $id, '<input type="hidden" name="weg" value="mail"><button title="Legt eine Kopie als Entwurf in den Ausgang, verschlüsselt per E-Mail an den Patienten (Passwort per SMS oder Geburtsdatum).">' . self::ico('person') . 'An den Patienten schicken</button>', 'inline');
        }
        if ($aktiv && !(int)$d['dok_ok'] && !$istMail) {
            $andere = '';
            foreach (Dokumente::liste('offen', '', '', 60) as $x) if ((int)$x['id'] !== $id && in_array($x['status'], ['lesen', 'offen', 'vidiert'], true) && !(int)$x['dok_ok'])
                $andere .= '<option value="' . (int)$x['id'] . '">' . dk_h(mb_substr(trim(Dokumente::patientName($x) . ' · ' . Dokumente::titel($x), ' ·'), 0, 70) . ' (' . self::kurz((int)$x['eingang']) . ', ' . (int)$x['seiten'] . ' S.)') . '</option>';
            if ($andere !== '') $merken[] = $unter('plus', 'Anderes Dokument anhängen', self::form('anhaengen', $id, '<label class="dk-feld"><span>Dieses Dokument kommt hinten dran</span><select name="anderes" required><option value="">Bitte wählen</option>' . $andere . '</select></label>'
                . '<p class="dk-klein">Für Sendungen, die in mehreren Teilen ankamen. Das angehängte Dokument wandert in den Papierkorb.</p><button class="button secondary" data-frage="Zusammenfügen?">Zusammenfügen</button>'));
        }
        // „Absender anrufen“ (Wunsch des Nutzers 19.12.2026): nie an die Faxnummer. Gewählt wird die Telefonnummer, die im Verzeichnis beim Absender steht;
        // fehlt sie, führt der Knopf zum Eintrag (oder zu einem neuen, mit Name und Faxnummer vorbelegt).
        $telefon = isset($k->menue()['apps']['/telefon/']) && $status !== 'papierkorb';
        $faxnr = $d['quelle'] === 'fax' && preg_match('/^\+?[0-9]{5,20}$/D', (string)$d['herkunft']) ? (string)$d['herkunft'] : '';
        $kontakt = $status !== 'papierkorb' ? Wissen::einrichtung($d) : null;
        if (($faxnr !== '' || $kontakt) && $status !== 'papierkorb') {
            $tel = (string)($kontakt['telefon'] ?? '');
            if ($tel !== '' && $telefon) {
                $weiter[] = self::anrufKnopf(Faxen::anzeige($tel), (string)$kontakt['name'], 'Absender anrufen', $id);
            } elseif ($tel === '' && $k->recht('fax')) {
                // Die Telefonnummer steht im Verzeichnis der Praxis: beim Eintrag bzw. Bereich, sonst ein neuer Eintrag mit Name und Faxnummer
                $adresse = FaxAnsicht::ZENTRAL . '?' . http_build_query($kontakt ? ['art' => 'fest', 'id' => $kontakt['rid']] + ($kontakt['pos'] > 0 ? ['b' => $kontakt['bid']] : [])
                    : ['art' => 'fest', 'neu' => 1, 'name' => mb_substr(trim((string)($d['absender'] ?? '')), 0, 80), 'fax' => Faxen::anzeige(Faxen::nummer($faxnr))]);
                $weiter[] = '<a href="' . dk_h($adresse) . '" title="Zum Anrufen fehlt eine Telefonnummer' . ($faxnr !== '' ? ': Die Faxnummer des Absenders (' . dk_h($faxnr) . ') wird nicht gewählt' : '') . '. Hier im Verzeichnis eine Telefonnummer eintragen.">'
                    . self::ico('anruf') . 'Telefonnummer des Absenders hinterlegen</a>';
            }
        }
        // Kam der GDT-Auftrag in T2med nicht an: noch einmal schicken, nur nach Rückfrage (Wunsch des Nutzers 23.12.2026)
        if (Akte::nochmalMoeglich($k, $d)) $weiter[] = self::form('akte-nochmal', $id, '<button data-frage="Wirklich neu schicken?" title="Wenn das Dokument in T2med nicht angekommen ist: schickt es noch einmal per GDT an diesen PC. '
            . 'Ist es dort doch angekommen, liegt es danach doppelt in der Akte.">' . self::ico('senden') . 'Erneut an T2med schicken</button>', 'inline');
        $o .= $mitteilen;
        if ($status === 'erledigt') $o .= self::form('oeffnen', $id, '<button class="button secondary mit-icon">' . self::ico('rueckgaengig') . 'Wieder öffnen</button>', 'inline');
        if ($status === 'papierkorb') $o .= self::form('wiederherstellen', $id, '<button class="button secondary mit-icon">' . self::ico('rueckgaengig') . 'Wiederherstellen</button>', 'inline')
            . self::form('loeschen', $id, '<button class="button secondary" data-loeschen="Endgültig löschen?">Endgültig löschen</button>', 'inline');
        elseif ($status !== 'neu') $rest[] = self::form('papierkorb', $id, '<button class="rot" data-loeschen="' . self::papierkorbFrage($d, 'In den Papierkorb legen?') . '">' . self::ico('loeschen') . 'In den Papierkorb</button>', 'inline');
        if ($status !== 'neu') $o .= '<span class="dk-aktende">' . $senden . $aufgabe . self::mehrMenue($extra, $merken, $weiter, $technik, $rest, KimFreiAnsicht::zeile($d)) . '</span>';
        return $o === '' ? '' : '<div class="dk-aktionen" data-dk-aktionen>' . $o . '</div>' . ($grund !== '' ? '<p class="dk-grund' . $leise . '">' . self::ico('info') . '<span>' . $grund . '</span></p>' : '');
    }

    /** Menü „Mehr“: Gruppen fertiger Zeilen (Knopf, Link oder Aufklappzeile), leere Gruppen entfallen. */
    protected static function mehrMenue(array ...$gruppen): string {
        $teile = array_map(static fn(array $g): string => '<li>' . implode('</li><li>', $g) . '</li>', array_filter($gruppen));
        return $teile ? '<details class="dk-akt rechts dk-mehr"><summary class="dk-aktknopf">' . self::ico('mehr') . 'Mehr</summary><div class="dk-aktfeld"><ul class="dk-menu">' . implode('<li class="dk-mtrenn" role="separator"></li>', $teile) . '</ul></div></details>' : '';
    }

    /**
     * Zeile „anrufen“ im Menü „Mehr“: wählt sofort am Telefon dieses Arbeitsplatzes (dokumente.js → Praxisherz.anrufen, ohne Umweg über die Seite des Telefons)
     * und vermerkt danach das Telefonat am Dokument (Feld für die Notiz rechts). Die Nummer steht nur im Knopf, nie im Verlauf.
     */
    private static function anrufKnopf(string $nummer, string $an, string $titel, int $id): string {
        return self::form('telefonat', $id, '<input type="hidden" name="an" value="' . dk_h(mb_substr($an, 0, 80)) . '"><button type="button" data-dk-anrufen="' . dk_h($nummer) . '" title="'
            . dk_h($titel . ($an !== '' ? ': ' . $an : '') . ' (' . $nummer . ') – Ihr Telefon wählt sofort.') . '">' . self::ico('anruf') . dk_h($titel) . '</button>', 'inline');
    }

    /** Telefonnummer des Patienten aus dem Patientenverzeichnis der Basis (erste Nummer, sonst Handy), '' = keine. */
    private static function patientTelefon(array $d): string {
        if ($d['p_nachname'] === '' || !in_array($d['p_stand'], ['gefunden', 'telefonbuch', 'hand'], true)) return '';
        $z = Patientenpost::zentral(['nachname' => (string)$d['p_nachname'], 'vorname' => (string)$d['p_vorname'], 'geburtsdatum' => (string)$d['p_geb'], 'nummer' => (string)$d['p_nummer']]);
        foreach ([...(array)($z['telefone'] ?? []), (string)($z['handy'] ?? '')] as $n) {
            $n = preg_replace('/[^0-9+]/', '', (string)$n) ?? '';
            if (preg_match('/^\+?[0-9]{5,20}$/D', $n)) return $n;
        }
        return '';
    }

    /** Text des Karteieintrags, änderbar; abgelegt wird mit dem Knopf „In die Akte“ oben (er schickt dieses Formular ab). */
    private static function akteKarte(array $d, \PraxisherzModul $k): string {
        $id = (int)$d['id'];
        $eigen = (string)$d['akte_text'] !== '';
        $o = '<details class="dk-fold dk-aktek" id="dk-akte"><summary><h3>Text für die Akte' . ($eigen ? ' <span class="tag opt">geändert</span>' : '') . '</h3></summary>'
            . '<p class="dk-klein">Dieser Text wird zum Karteieintrag in T2med, zusammen mit dem Dokument. Telefonate mit Notiz kommen von selbst dazu.</p>';
        $o .= self::form('ablegen', $id, '<label class="dk-feld"><span>Karteieintrag</span><textarea name="akte_text" rows="8" maxlength="' . Dokumente::AKTE_TEXT_MAX . '"' . ($eigen ? '' : ' data-dk-aktetext') . '>' . dk_h(Akte::eintragText($d)) . '</textarea></label>'
            . ((int)$d['eintrag_ok'] ? '<p class="dk-klein">Der Eintrag liegt schon in der Akte.</p>' : '<label class="dk-haken"><input type="checkbox" name="eintrag" value="1" checked> Text als Karteieintrag mitschicken</label>')
            . '<button class="button secondary" name="nur" value="speichern" formnovalidate>Text speichern</button>' . (($u = Akte::unklar($d)) !== null ? '<input type="hidden" name="nachgesehen" value="' . $u['zeit'] . '">' : ''), 'dk-ablegen', 'id="dk-akte-form"');
        if ($eigen) $o .= self::form('akte-vorschlag', $id, '<button class="dk-link" data-frage="Vorschlag wiederherstellen?">Vorschlag wiederherstellen</button>');
        return $o . '</details>';
    }

    /** Telefonate zum Dokument; das jüngste ohne Notiz bekommt das Feld dafür (mit Schnellnotizen). */
    private static function telefonatKarte(array $d): string {
        $l = Dokumente::telefonate($d);
        if (!$l) return '';
        $id = (int)$d['id'];
        $offen = -1;
        foreach ($l as $nr => $t) if ($t['notiz'] === '') $offen = $nr;
        $o = '<section class="dk-telk" id="dk-telefonat"><h3>' . self::ico('anruf') . 'Telefonate</h3><ul class="dk-tel">';
        foreach ($l as $nr => $t) {
            if ($nr === $offen) continue;
            $o .= '<li><span>' . dk_h(self::zeit($t['zeit'])) . ($t['an'] !== '' ? ' · ' . dk_h($t['an']) : '') . '</span>' . ($t['notiz'] !== '' ? '<strong>' . dk_h($t['notiz']) . '</strong>' : '<em>ohne Notiz</em>')
                . ($t['wer'] !== '' ? ' <small>(' . dk_h($t['wer']) . ')</small>' : '') . '</li>';
        }
        $o .= '</ul>';
        if ($offen >= 0 && self::$r['eingang']) {
            $t = $l[$offen];
            $chips = '';
            foreach (Dokumente::NOTIZ_VORSCHLAEGE as $v) $chips .= '<button type="button" class="vg-chip" data-dk-notiz="' . dk_h($v) . '">' . dk_h($v) . '</button>';
            $o .= self::form('telefonat-notiz', $id, '<input type="hidden" name="nr" value="' . $offen . '"><p class="dk-klein">Angerufen ' . dk_h(self::zeit($t['zeit'])) . ($t['an'] !== '' ? ' · ' . dk_h($t['an']) : '') . '</p>'
                . '<div class="vg-chips">' . $chips . '</div><label class="dk-feld"><span>Notiz zum Telefonat</span><textarea name="notiz" rows="3" maxlength="' . Dokumente::NOTIZ_MAX . '" required data-dk-notizfeld placeholder="z. B. Nicht erreicht, Termin für Dienstag vereinbart"></textarea></label>'
                . '<button class="button primary">Notiz speichern</button><p class="dk-klein">Die Notiz kommt mit in den Karteieintrag.</p>');
        }
        return $o . '</section>';
    }

    /** Kernaussagen der KI als Listen (Diagnosen, Medikation, Zu tun); '' ohne Inhalt. */
    private static function kernKarte(array $d, bool $karte = true): string {
        $kern = Dokumente::kern($d);
        $o = '';
        foreach (Dokumente::KERN_LISTEN as $f => $titel) {
            if (!$kern[$f]) continue;
            $o .= '<h4>' . $titel . '</h4><ul class="dk-kern ' . $f . '">';
            if ($f === 'medikation') {
                foreach (Dokumente::medikation($kern) as $art => $zeilen) foreach ($zeilen as $z) $o .= '<li' . ($art !== '' ? ' class="' . $art . '"><span class="dk-medart">' . Dokumente::MED_ARTEN[$art] . '</span>' : '>') . '<span>' . dk_h($z) . '</span></li>';
            } else {
                // „Zu tun“: jeder Punkt wird mit einem Klick zur Aufgabe am Dokument (nur in der Karte, nie innerhalb eines anderen Formulars).
                $knopf = $karte && $f === 'zu_tun' && self::$r['eingang'] && !in_array($d['status'], ['papierkorb', 'neu'], true);
                foreach ($kern[$f] as $z) {
                    $o .= '<li><span>' . dk_h($z) . '</span>';
                    if ($knopf) $o .= Dokumente::aufgabeGibtEs((int)$d['id'], $z) ? '<span class="tag ok" title="Dazu gibt es schon eine Aufgabe.">Aufgabe</span>'
                        : self::form('aufgabe', (int)$d['id'], '<input type="hidden" name="text" value="' . dk_h($z) . '"><input type="hidden" name="fuer" value=""><input type="hidden" name="faellig" value="">'
                            . '<button class="ib klein" title="Als Aufgabe anlegen (für alle)" aria-label="Als Aufgabe anlegen">' . self::ico('checkliste') . '</button>', 'inline');
                    if ($f === 'zu_tun') $o .= ErinnernAnsicht::punkt($d, $z);          // Vorschlag für den Recall, vorgemerkt nur auf Klick
                    $o .= '</li>';
                }
            }
            $o .= '</ul>';
        }
        if ($o === '') return '';
        return '<div class="dk-kernk">' . $o . '</div>';
    }

    /** Ist die Person abwesend, der das Dokument vorgelegt wurde: wer es stattdessen sieht. */
    private static function vertretungHinweis(array $d, array $personen): string {
        $weg = Vertretung::abwesend();
        if ($d['arzt'] === '' || !isset($weg[$d['arzt']])) return '';
        $v = Vertretung::plan()[$d['arzt']] ?? '';
        $name = '';
        foreach ($personen as $p) if ($p['login'] === $v) $name = (string)$p['name'];
        return '<p class="dk-hin dk-vertretung">' . self::ico('info') . '<span>' . dk_h($d['arzt_name'] . ' ist bis ' . Dokumente::datumText($weg[$d['arzt']]) . ' abwesend. '
            . ($name !== '' && !isset($weg[$v]) ? 'Die Vertretung (' . $name . ') sieht das Dokument unter „Zu vidieren“.' : 'Alle Ärztinnen und Ärzte sehen das Dokument unter „Zu vidieren“.')) . '</span></p>';
    }

    /** Frühere Dokumente desselben Patienten, die vom selben Absender zuerst. */
    private static function fruehereKarte(array $d): string {
        $liste = Dokumente::fruehere($d);
        if (!$liste) return '';
        $o = '<details class="dk-fold dk-frueher"><summary><h3>Frühere Dokumente</h3><span class="dk-foldinfo">' . count($liste) . '</span></summary><ul>';
        foreach ($liste as $x) {
            $bereich = $x['status'] === 'erledigt' ? 'erledigt' : ($x['status'] === 'arzt' ? 'arzt' : (($x['wieder'] ?? '') > date('Y-m-d') ? 'spaeter' : ''));
            $o .= '<li><a href="' . dk_h(self::u('/', ['id' => (int)$x['id'], 'bereich' => $bereich])) . '">' . dk_h(Dokumente::titel($x)) . '</a><small>' . dk_h(Dokumente::datumText($x['datum'] !== '' ? (string)$x['datum'] : date('Y-m-d', (int)$x['eingang'])))
                . ($x['absender'] !== '' && $x['absender'] === $d['absender'] ? ' · gleicher Absender' : '') . ' · ' . mb_strtolower(self::STATUS_TEXT[$x['status']] ?? '') . '</small>'
                . ($x['zusammenfassung'] !== '' ? '<p class="dk-klein">' . dk_h(mb_strimwidth((string)$x['zusammenfassung'], 0, 180, '…')) . '</p>' : '') . '</li>';
        }
        return $o . '</ul></details>';
    }

    // ---- Tagesübersicht für Ärztin oder Arzt ---------------------------------------------------------------------
    /** Alles, was die angemeldete Person vidieren soll, mit Zusammenfassung und Kernaussagen auf einer Seite; „Gesehen“ je Dokument. */
    public static function uebersicht(string $meldung, array $personen): string {
        $liste = array_map(static fn(array $x): array => Dokumente::eins((int)$x['id']) ?? $x, Dokumente::liste('vidieren', '', self::$login, 100));
        $z = Dokumente::zahlen(self::$login) + ['aufgaben' => count(Dokumente::aufgabenOffen(self::$login))];
        self::$zurueck = self::u('/vidieren', ['ansicht' => 'uebersicht']);
        $o = '<main class="modul dk">' . self::kopfzeile('/vidieren', $z) . $meldung . self::vidierReiter(true) . '<section class="card dk-uebersicht"><header class="dk-uekopf"><div><h2>Neu für Sie</h2><p class="muted">'
            . ($liste ? count($liste) . (count($liste) === 1 ? ' Dokument' : ' Dokumente') . ' zur Ansicht, Dringendes zuerst.' : '') . '</p></div>'
            . '</header>';
        if (!$liste) return $o . '<p class="leerstand">' . self::ico('haken') . 'Nichts zu vidieren.</p></section></main>';
        $o .= '<ol class="dk-ueliste">';
        foreach ($liste as $nr => $d) {
            $id = (int)$d['id'];
            $dringend = (int)$d['dringend'] === 1;
            $name = Dokumente::patientName($d);
            $fremd = $d['status'] === 'arzt' && $d['arzt'] !== '' && $d['arzt'] !== self::$login;
            $vertritt = $fremd && Vertretung::sieht(self::$login, (string)$d['arzt']);
            $o .= '<li id="ue-' . $id . '" class="dk-uezeile' . ($dringend ? ' rot' : '') . '"><div class="dk-uewer"><strong>' . dk_h($name !== '' ? $name : 'Ohne Patient') . '</strong>'
                . ($d['p_geb'] !== '' ? '<small>geb. ' . dk_h(Dokumente::datumText((string)$d['p_geb'])) . '</small>' : '') . '<small>' . dk_h(Dokumente::titel($d)) . '</small><small>' . dk_h(Dokumente::QUELLEN[$d['quelle']] ?? '') . ', ' . dk_h(self::zeit((int)$d['eingang'])) . '</small>'
                . ($dringend ? '<span class="tag err">' . dk_h('Dringend' . ($d['dringend_grund'] !== '' ? ': ' . $d['dringend_grund'] : '')) . '</span>' : '')
                . FristAnsicht::marke($d) . (Liste::offen($id) ? '<span class="tag opt">Auf der Liste</span>' : '') . self::wartet($d) . ($vertritt ? '<span class="tag opt">in Vertretung für ' . dk_h((string)$d['arzt_name']) . '</span>' : ($fremd ? '<span class="tag opt">vorgelegt: ' . dk_h((string)$d['arzt_name']) . '</span>' : '')) . '</div>'
                . '<div class="dk-uetext">' . ($d['arzt_frage'] !== '' ? '<p class="dk-hin dk-uefrage">' . dk_h($d['arzt_von']) . ': „' . dk_h($d['arzt_frage']) . '“</p>' : '')
                . ($d['zusammenfassung'] !== '' ? '<p class="dk-zus">' . dk_h((string)$d['zusammenfassung']) . '</p>' : '<p class="muted">Keine Zusammenfassung.</p>') . self::kernKarte($d, false) . ErinnernAnsicht::liste($d) . '</div>'
                . '<div class="dk-ueknoepfe">' . self::form('vidieren', $id, '<input type="hidden" name="weiter" value="1"><input type="hidden" name="danach" value="' . (int)($liste[$nr + 1]['id'] ?? ($liste[$nr - 1]['id'] ?? 0)) . '"><label class="dk-feld"><span>Vermerk (freiwillig)</span><input name="notiz" maxlength="400" data-dk-notizfeld></label>'
                    . '<button class="button primary mit-icon">' . self::ico('haken') . 'Gesehen</button>' . self::vermerkHaken() . self::schnellKnoepfe($d))
                . '<a class="button secondary mit-icon" href="' . dk_h(self::u('/vidieren', ['id' => $id])) . '">' . self::ico('oeffnen') . 'Dokument öffnen</a></div></li>';
        }
        return $o . '</ol></section></main>';
    }

    /** Link zum Dokument einer Aufgabe: die Anmeldung in den Posteingang, wer nur vidiert, zu „Zu vidieren“. */
    private static function zumDokument(array $a): string {
        $id = (int)$a['dokument'];
        return self::$r['eingang'] ? self::u('/', ['id' => $id, 'bereich' => $a['d_status'] === 'erledigt' ? 'erledigt' : ($a['d_status'] === 'arzt' ? 'arzt' : '')]) : self::u('/vidieren', ['id' => $id]);
    }

    private static function aufgabe(array $a, int $dok, bool $mitLink = false): string {
        $fertig = (int)$a['erledigt'] > 0;
        $heute = date('Y-m-d');
        $ueber = !$fertig && (($a['faellig'] !== '' && $a['faellig'] < $heute) || ($a['bis'] !== '' && $a['bis'] < $heute));
        $geplant = !$fertig && $a['faellig'] > $heute;
        return '<li class="dk-aufgabe' . ($fertig ? ' fertig' : '') . '">' . self::form('aufgabe-erledigt', $dok, '<input type="hidden" name="aufgabe" value="' . (int)$a['id'] . '"><input type="hidden" name="erledigt" value="' . ($fertig ? 0 : 1) . '">'
            . '<button class="ib klein' . ($fertig ? ' haupt' : '') . '" title="' . ($fertig ? 'Wieder offen' : 'Erledigt') . '" aria-label="' . ($fertig ? 'Aufgabe wieder öffnen' : 'Aufgabe erledigen') . '">' . self::ico('haken') . '</button>', 'inline')
            . '<span class="dk-aufgabentext">' . ($mitLink ? '<a href="' . dk_h(self::zumDokument($a)) . '">' . dk_h($a['text']) . '</a>' : dk_h($a['text']))
            . '<small>' . dk_h($a['fuer_name'] !== '' ? $a['fuer_name'] : 'Alle') . ($a['faellig'] !== '' ? ' · fällig ' . dk_h(Dokumente::datumText($a['faellig'])) : '') . ($a['bis'] !== '' ? ' · bis ' . dk_h(Dokumente::datumText($a['bis'])) : '') . ' · von ' . dk_h($a['von']) . ($fertig ? ' · erledigt von ' . dk_h($a['erledigt_von']) : '') . '</small></span>'
            . ($ueber ? '<span class="tag err">überfällig</span>' : '') . ($geplant ? '<span class="tag opt" title="Erscheint erst ab diesem Tag unter „Aufgaben“.">ab ' . dk_h(Dokumente::datumText($a['faellig'])) . '</span>' : '')
            . (self::$r['eingang'] ? self::form('aufgabe-loeschen', $dok, '<input type="hidden" name="aufgabe" value="' . (int)$a['id'] . '"><button class="ib klein rot" title="Aufgabe löschen" aria-label="Aufgabe löschen" data-loeschen="Aufgabe löschen?">' . self::ico('loeschen') . '</button>', 'inline') : '') . '</li>';
    }

    /**
     * Karte „Von mir vergeben“: was die angemeldete Person angeordnet hat. Offen mit „seit …“, zu lange Offenes markiert, darunter Erledigtes der letzten
     * Tage mit Name und Zeit. Nur zum Nachsehen: abgehakt wird dort, wo die Aufgabe liegt.
     */
    private static function vergeben(string $name): string {
        $v = Dokumente::aufgabenVergeben($name, self::$login);
        $heute = date('Y-m-d');
        $zeile = static function (array $a) use ($heute): string {
            $fertig = (int)$a['erledigt'] > 0;
            $geplant = !$fertig && $a['faellig'] > $heute;
            $an = $a['fuer_name'] !== '' ? (string)$a['fuer_name'] : 'Anmeldung';
            $stand = $fertig ? ((int)$a['weg'] ? 'gelöscht' : 'erledigt') . ($a['erledigt_von'] !== '' ? ' von ' . $a['erledigt_von'] : '') . ', ' . self::zeit((int)$a['erledigt'])
                : ($geplant ? 'ab ' . Dokumente::datumText((string)$a['faellig']) : Praxistage::seitText((int)$a['erstellt'])) . ($a['bis'] !== '' ? ', bis ' . Dokumente::datumText((string)$a['bis']) : '');
            $wer = Dokumente::patientName($a);
            return '<li class="dk-auf' . ($fertig ? ' fertig' : '') . '"><span class="dk-aufzeichen' . ($fertig && !(int)$a['weg'] ? ' ok' : '') . '">' . self::ico($fertig ? ((int)$a['weg'] ? 'loeschen' : 'haken') : ($geplant ? 'kalender' : 'wartet')) . '</span>'
                . '<span class="dk-aufgabentext"><a href="' . dk_h(self::zumDokument($a)) . '">' . dk_h((string)$a['text']) . '</a><small>' . dk_h(($wer !== '' ? $wer : 'Ohne Patient') . ' · ' . $an . ' · ' . $stand) . '</small></span>'
                . (!$fertig && $a['lange'] ? '<span class="tag warn">' . ($a['bis'] !== '' ? 'Frist vorbei' : 'lange offen') . '</span>' : (!$fertig && (int)$a['dringend'] === 1 ? '<span class="tag err">Dringend</span>' : '')) . '</li>';
        };
        $o = '<section class="card dk-vergeben" id="vergeben"><h2>Von mir vergeben' . ($v['offen'] ? ' <span class="zaehler leise">' . count($v['offen']) . '</span>' : '') . '</h2>';
        if (!$v['offen']) $o .= '<p class="leerstand">' . self::ico('haken') . ($v['fertig'] ? 'Alles erledigt, was Sie vergeben haben.' : 'Sie haben nichts vergeben. Hier steht, was aus Ihren Aufgaben und Vermerken wird.') . '</p>';
        else $o .= '<ul class="dk-aufgaben">' . implode('', array_map($zeile, $v['offen'])) . '</ul>';
        if ($v['fertig']) $o .= '<h3 class="dk-gruppe">Erledigt in den letzten ' . Dokumente::VERGEBEN_TAGE . ' Tagen</h3><ul class="dk-aufgaben">' . implode('', array_map($zeile, $v['fertig'])) . '</ul>';
        return $o . '</section>';
    }

    // ---- Aufgaben ------------------------------------------------------------------------------------------------
    /** Dokument mit dem Handy fotografieren: Seite für Seite aufnehmen, dann als ein Dokument in den Posteingang. */
    public static function foto(string $meldung, string $login): string {
        $z = Dokumente::zahlen(self::$login) + ['aufgaben' => count(Dokumente::aufgabenOffen(self::$login))];
        $n = count(Foto::seiten($login));
        return '<main class="modul dk">' . self::kopfzeile('/', $z) . $meldung . '<section class="card dk-foto" data-dk-foto data-seite="' . dk_h(self::u('/foto/seite')) . '" data-fertig="' . dk_h(self::u('/foto/fertig'))
            . '" data-weg="' . dk_h(self::u('/foto/weg')) . '" data-danach="' . dk_h(self::u('/', ['ok' => 'foto'])) . '" data-zahl="' . $n . '" data-max="' . Foto::MAX_SEITEN . '">'
            . '<h2>Dokument fotografieren</h2><p class="muted">Legen Sie das Blatt auf einen dunklen Untergrund und nehmen Sie es gerade von oben auf. Praxisherz schneidet den Rand ab, dreht die Seite gerade und hellt sie auf. '
            . 'Mehrere Seiten nacheinander aufnehmen, dann „Fertig“.</p>'
            . '<div class="dk-fotoseiten" data-dk-fotoseiten></div><p class="dk-fotostand" data-dk-fotostand>' . ($n > 0 ? $n . ($n === 1 ? ' Seite liegt' : ' Seiten liegen') . ' noch von vorhin bereit.' : 'Noch keine Seite aufgenommen.') . '</p>'
            . '<div class="dk-fotoknoepfe"><button type="button" class="button ' . ($n > 0 ? 'secondary' : 'primary') . ' mit-icon" data-dk-fotoknopf>' . self::ico('bild') . 'Seite fotografieren</button><input type="file" class="dk-datei" accept="image/*" capture="environment" aria-label="Seite fotografieren" tabindex="-1" data-dk-fotofeld>'
            . '<button type="button" class="button secondary" data-dk-fotoknopf>Aus den Bildern wählen</button><input type="file" class="dk-datei" accept="image/jpeg,image/png" multiple aria-label="Aus den Bildern wählen" tabindex="-1" data-dk-fotofeld></div>'
            . '<div class="dk-fotoknoepfe"><button type="button" class="button ' . ($n > 0 ? 'primary' : 'secondary') . '" data-dk-fotofertig' . ($n > 0 ? '' : ' disabled') . '>Fertig – in den Posteingang</button>'
            . '<button type="button" class="button secondary" data-dk-fotoweg' . ($n > 0 ? '' : ' disabled') . '>Verwerfen</button>'
            . '<a class="button secondary" href="' . dk_h(self::u('/')) . '">Zurück</a></div><p class="dk-klein dk-fotogrund" data-dk-fotogrund' . ($n > 0 ? ' hidden' : '') . '>„Fertig“ und „Verwerfen“ gehen ab der ersten Seite.</p></section></main>';
    }

    public static function aufgaben(string $meldung, string $name = ''): string {
        $liste = Dokumente::aufgabenOffen(self::$login);
        $geplant = Dokumente::aufgabenGeplant(self::$login);
        $z = Dokumente::zahlen(self::$login) + ['aufgaben' => count($liste)];
        self::$zurueck = self::u('/aufgaben');
        $o = '<main class="modul dk">' . self::kopfzeile('/aufgaben', $z) . $meldung . '<div class="dk-zweispaltig"><div><section class="card"><h2>Offen für mich und für alle' . ($liste ? ' <span class="zaehler leise">' . count($liste) . '</span>' : '') . '</h2>';
        if (!$liste) $o .= '<p class="leerstand">' . self::ico('haken') . 'Keine offenen Aufgaben. Aufgaben legen Sie im Posteingang am Dokument an.</p>';
        else {
            $o .= '<ul class="dk-aufgaben">';
            foreach ($liste as $a) $o .= self::aufgabe($a, (int)$a['dokument'], true);
            $o .= '</ul>';
        }
        $o .= '</section>';
        if ($geplant) {
            // Später fällige Aufgaben („Kontrolle in 6 Monaten“): erst am Tag der Fälligkeit offen, bis dahin hier eingeklappt.
            $o .= '<details class="fold" id="geplant"><summary><h2>Geplant</h2><span class="tag">' . count($geplant) . '</span></summary><div class="fold-body"><ul class="dk-aufgaben">';
            foreach ($geplant as $a) $o .= self::aufgabe($a, (int)$a['dokument'], true);
            $o .= '</ul></div></details>';
        }
        return $o . '</div>' . self::vergeben($name) . '</div></main>';
    }

    // ---- Einstellungen (nur Admin) -------------------------------------------------------------------------------
    public static function einstForm(string $aktion, string $innen): string {
        return '<form method="post" action="' . dk_h(self::u('/aktion')) . '" class="dk-einstform"><input type="hidden" name="csrf" value="' . dk_h(self::$csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">'
            . '<input type="hidden" name="zurueck" value="' . dk_h(self::u('/einstellungen')) . '">' . $innen . '</form>';
    }

    public static function haken(string $name, string $text, bool $an, string $tipp = ''): string {
        return '<label class="dk-haken"><input type="checkbox" name="' . $name . '" value="1"' . ($an ? ' checked' : '') . '> ' . dk_h($text) . ($tipp !== '' ? ' ' . self::hilfe($tipp) : '') . '</label>';
    }

    /** Einstellungen → Benennung: Muster, Kürzel je Art, Abkürzungen und Beispiele nach den gespeicherten Regeln. */
    public static function benennung(): string {
        $b = Benennung::laden();
        $kz = '';
        foreach (Benennung::KUERZEL as $art => $_) $kz .= self::feld(Dokumente::ARTEN[$art], 'kz[' . $art . ']', (string)$b['kuerzel'][$art], 'maxlength="' . Benennung::KUERZEL_MAX . '"');
        $platz = '';
        foreach (Benennung::PLATZHALTER as $n => $text) $platz .= '<li><code>{' . $n . '}</code> ' . dk_h($text) . '</li>';
        $bsp = '';
        foreach (Benennung::BEISPIELE as $d) $bsp .= '<li><strong>' . dk_h(Benennung::name($d, $b)) . '</strong> <small class="dk-klein">' . dk_h(Dokumente::ARTEN[$d['art']] . ' · ' . $d['absender']) . '</small></li>';
        return '<details class="fold" id="benennung" data-symbol="etikett"><summary><h2>Benennung</h2>' . ($b['an'] ? '<span class="tag ok">an</span>' : '<span class="tag">aus</span>') . '</summary><div class="fold-body">'
            . '<p>So heißen Dokumente in der Liste, in der T2med-Akte und im Karteieintrag, zum Beispiel „FA Neurologie: Kontrolle Epilepsie - Levetiracetam erhöht auf 1000mg 1-0-1“. '
            . 'Ausgeschaltet gilt „Art Absender Datum“.</p>'
            . self::einstForm('benennung', self::haken('an', 'Dokumente nach diesen Regeln benennen', $b['an'])
                . self::feld('Muster', 'muster', (string)$b['muster'], 'maxlength="' . Benennung::MUSTER_MAX . '" spellcheck="false"')
                . '<ul class="dk-platz">' . $platz . '</ul><p class="dk-klein">Fehlt ein Teil (z. B. kein Betreff), fällt er samt Trennzeichen am Rand weg.</p>'
                . '<h3>Kürzel je Art</h3><div class="dk-kuerzel">' . $kz . '</div>'
                . '<label class="dk-feld"><span>Abkürzungen für Absender (je Zeile „Langform = Kurzform“) ' . self::hilfe('Kommt die Langform im Absender oder im Kurznamen vor, steht im Namen die Kurzform – z. B. wird aus „Klinikum Bad Musterstadt“ mit „Musterstadt = MUS“ der Name „KH MUS: …“. Die KI bekommt die Liste ebenfalls.') . '</span>'
                . '<textarea name="abk" rows="5" spellcheck="false" placeholder="Musterstadt = MUS">' . dk_h(Benennung::abkText($b['abk'])) . '</textarea></label>'
                . '<div class="dk-zeile"><button class="button secondary">Speichern</button> ' . self::haken('vorgabe', 'Muster und Kürzel auf die Vorgabe zurückstellen', false) . '</div>')
            . '<h3>Beispiele mit den gespeicherten Regeln</h3><ul class="dk-bsp">' . $bsp . '</ul>'
            . '<p class="dk-klein">Den Kurznamen (Fachrichtung, Ort, Name) und den Betreff schlägt die KI vor; beides lässt sich an jedem Dokument unter „Angaben“ ändern. Wie die KI den Betreff bildet, steht unter <a href="#ki">KI</a> → „Anweisung an die KI ansehen und ändern“.</p></div></details>';
    }

    /** Thema der Einstellungen (core.js, .einst-thema): links ein Eintrag, rechts seine Teile untereinander. Leere Teile entfallen. */
    private static function thema(string $id, string $titel, string $symbol, string ...$teile): string {
        return '<section class="einst-thema" id="' . $id . '" data-titel="' . dk_h($titel) . '" data-symbol="' . $symbol . '">' . implode('', $teile) . '</section>';
    }

    /** Einstellungen nach Thema (Wunsch des Nutzers 22.12.2026): Die Kennungen der Teile bleiben, damit Links von außen gelten. */
    public static function einstellungen(string $meldung, \PraxisherzModul $k): string {
        Post::abgleichen();
        $z = Dokumente::zahlen(self::$login) + ['aufgaben' => count(Dokumente::aufgabenOffen(self::$login))];
        $personen = $k->personen();
        return '<main class="modul dk">' . self::kopfzeile('/einstellungen', $z) . $meldung . '<div data-einst>'
            . self::thema('g-eingaenge', 'Eingänge', 'eingang', self::einstEingang($k), PostAnsicht::fold(is_string($_GET['post'] ?? null) && preg_match('/^([0-9a-f]{8})$/D', $_GET['post']) ? $_GET['post'] : ''))
            . self::thema('g-erkennen', 'Erkennen und benennen', 'ki', self::einstAufbereitung(), self::einstKi($k), self::benennung())
            . self::thema('g-regeln', 'Sortieren und Regeln', 'filter', MailAnsicht::einstFold($k), MailAnsicht::regelnFold(),
                self::regeln(is_string($_GET['regel'] ?? null) && preg_match('/^(neu|[0-9a-f]{8})$/D', $_GET['regel']) ? $_GET['regel'] : '', $personen), MailAnsicht::rechnungenFold($k))
            . self::thema('g-arzt', 'Arzt und Akte', 'arzt', self::einstKnoepfe(), self::einstVidieren(), self::vertretung($personen, $k), self::einstT2med($k))
            . self::thema('g-versand', 'Fax und Versand', 'senden', FaxAnsicht::einstellungen($k), FaxAnsicht::druckerFold(), AntwortAnsicht::einstFold(), PatientenpostAnsicht::einstFold($k))
            . self::aufbewahrung() . self::auswertung() . '</div></main>';
    }

    /** Einstellungen → Eingänge: Scanner und woher Faxe kommen. */
    private static function einstEingang(\PraxisherzModul $k): string {
        return '<details class="fold" id="eingaenge" data-symbol="eingang" open><summary><h2>Scaneingang</h2></summary><div class="fold-body"><p>Stellen Sie am Scanner oder Multifunktionsgerät als Ziel den Netzwerkordner <strong>„Scaneingang“</strong> dieses Servers ein '
            . '(einschalten, Benutzer, Kennwort und der Pfad mit der IP-Adresse des Servers zum Kopieren: <a href="/verwaltung/drucker#ablage">Einrichtung → Drucker → Ordner zum Ablegen</a>). '
            . 'Am Scanner als Server die <strong>IP-Adresse</strong> eintragen, nicht den Servernamen, und als Anmeldung NTLMv2 wählen. Jede PDF-, PNG- oder JPEG-Datei darin wird übernommen und danach aus dem Ordner entfernt.</p>'
            . '<h3>Faxe</h3><p>' . (Faxen::bereit() ? 'Empfangene Faxe kommen von der Telefonanlage (Modul Telefon) direkt in den Posteingang. Alles Weitere: <a href="#fax">Fax</a>.' : 'Zum Empfangen von Faxen fehlt das Modul Telefon. ' . $k->ziel('modul', 'telefon', 'Telefon installieren')) . '</p></div></details>';
    }

    private static function einstAufbereitung(): string {
        $w = static fn(string $s): bool => Speicher::wert($s) === '1';
        return '<details class="fold" id="aufbereitung" data-symbol="pdf"><summary><h2>Aufbereitung</h2></summary><div class="fold-body">' . self::einstForm('aufbereitung',
            self::haken('leer', 'Leere Seiten entfernen', $w('leer'), 'Seiten fast ohne dunkle Bildpunkte (z. B. Rückseiten beim beidseitigen Scannen). Die letzte Seite bleibt immer.')
            . self::haken('ocr', 'Text erkennen, wenn das Dokument keinen Text enthält', $w('ocr'), 'Der erkannte Text liegt danach unsichtbar über dem Bild: Das PDF lässt sich durchsuchen und markieren.')
            . self::haken('drehen', 'Seiten gerade drehen', $w('drehen'), 'Nur wenn die Texterkennung die Richtung sicher erkennt.')
            . self::haken('verkleinern', 'Große Dateien verkleinern', $w('verkleinern'), 'Nur bei mehr als 400 KB je Seite und nur, wenn die Datei dadurch mindestens ein Fünftel kleiner wird. Verkleinert wird nach der Texterkennung, damit der Text gut erkannt wird.')
            . '<button class="button secondary">Speichern</button>') . '</div></details>';
    }

    /** Einstellungen → KI: Anbieter kommen aus der Basis (Einrichtung → Verbindungen → KI); hier nur die Wahl für diese Aufgabe. */
    private static function einstKi(\PraxisherzModul $k): string {
        $ki = Ki::laden();
        $zustand = Ki::zustand($k);
        $liste = $k->kiAnbieter();
        $anbieter = '<label class="dk-haken"><input type="radio" name="anbieter" value=""' . ($ki['anbieter'] === '' ? ' checked' : '') . '> Aus (Angaben von Hand eintragen)</label>';
        $extern = false;
        foreach ($liste as $a) {
            $extern = $extern || $a['extern'];
            $anbieter .= '<label class="dk-haken"><input type="radio" name="anbieter" value="' . dk_h($a['id']) . '"' . ($ki['anbieter'] === $a['id'] ? ' checked' : '') . '> ' . dk_h($a['name'])
                . ' <span class="tag' . ($a['extern'] ? ' warn">extern' : ' ok">im Praxisnetz') . '</span>' . ($a['bereit'] ? '' : ' <span class="tag warn">in der Basis noch nicht bestätigt</span>')
                . ' <small class="dk-klein">Modell ' . dk_h($a['modell']) . '</small></label>';
        }
        $zu = $ki['zugestimmt'];
        return '<details class="fold" id="ki" data-symbol="ki"><summary><h2>KI</h2>' . ($zustand['an'] ? '<span class="tag ok">an</span>' : ($zustand['grund'] !== '' ? '<span class="tag warn">nicht bereit</span>' : '<span class="tag">aus</span>')) . '</summary><div class="fold-body">'
            . '<p>Die KI liest den Text jedes Dokuments und schlägt Art, Absender, Zusammenfassung, Patient und Dringlichkeit vor. Sie entscheidet nichts: Alles lässt sich ändern, und abgelegt wird nur auf Knopfdruck.</p>'
            . ($zustand['grund'] !== '' ? '<p class="error">' . dk_h($zustand['grund']) . '</p>' : '')
            . ($zustand['an'] && ($x = Ki::ersatzHinweis($k)) !== '' ? '<p class="notice warn">' . dk_h($x) . '</p>' : '')
            . (!$liste ? '<p class="dk-klein">Noch ist kein KI-Anbieter eingerichtet. Tragen Sie ihn zuerst ein: <a href="/verwaltung/verbindungen?v=ki">Einrichtung → Verbindungen → KI</a> '
                . '(eigener Server im Praxisnetz, IONOS, STACKIT, noirdoc oder OpenAI); danach lässt er sich hier wählen.</p>'
                : '<p class="dk-klein">Anbieter, Adresse und Schlüssel stehen unter <a href="/verwaltung/verbindungen?v=ki">Einrichtung → Verbindungen → KI</a>. '
                . 'Dort steht auch, welches Modul zuerst bedient wird, wenn mehrere gleichzeitig etwas von der KI wollen.</p>')
            . self::einstForm('ki', '<h3>Dokumente erfassen mit</h3>' . $anbieter
                . self::haken('nur_lokal', 'Nur KI im Praxisnetz erlauben', (bool)$ki['nur_lokal'], 'Eingeschaltet lässt sich für Dokumente kein externer Anbieter wählen; ein schon gewählter wird nicht mehr benutzt. Kein Text eines Dokuments verlässt dann die Praxis.')
                . self::feld('Anderes Modell für diese Aufgabe (freiwillig)', 'modell', (string)$ki['modell'], 'maxlength="80" list="dk-ki-modelle"')
                . (method_exists(\PraxisherzModul::class, 'kiVorschlagsliste') ? \PraxisherzModul::kiVorschlagsliste('dk-ki-modelle', 'text')
                    . '<p class="dk-klein">' . dk_h(\PraxisherzModul::kiLeerText('lang')) . '</p>' : '<p class="dk-klein">Leer = das Modell des Anbieters.</p>')
                . '<details class="dk-prompt"><summary>Anweisung an die KI ansehen und ändern</summary><label class="dk-feld"><span>Anweisung (Prompt)' . ($ki['prompt'] !== '' ? ' <span class="tag warn">geändert</span>' : ' <span class="tag">Vorgabe</span>') . '</span>'
                . '<textarea name="prompt" rows="16" maxlength="' . Ki::PROMPT_MAX . '" spellcheck="false">' . dk_h($ki['prompt'] !== '' ? (string)$ki['prompt'] : Ki::PROMPT) . '</textarea></label>'
                . '<p class="dk-klein">Die Feldnamen in Anführungszeichen ("art", "kurz", "betreff" …) und die Werte der Art müssen so bleiben, sonst kann Praxisherz die Antwort nicht lesen. '
                . 'Immer angehängt wird: „' . dk_h(Ki::FEST) . '“ Eine geänderte Anweisung bekommt Verbesserungen späterer Versionen nicht von selbst.</p>'
                . self::haken('prompt_vorgabe', 'Vorgabe wiederherstellen', false) . '</details>'
                . '<label class="dk-feld"><span>Zusätzliche Anweisung für diese Praxis (freiwillig)</span><textarea name="zusatz" rows="3" maxlength="' . Ki::ZUSATZ_MAX . '" placeholder="z. B. Befunde des Labors Beispielstadt sind nie dringend.">' . dk_h((string)$ki['zusatz']) . '</textarea></label>'
                . ($extern ? '<div class="dk-warnung"><strong>Externer Dienst</strong><p>' . dk_h(Ki::WARNUNG) . '</p>' . self::haken('datenschutz', 'Ich habe die Hinweise gelesen und bin für die Praxis berechtigt, das zu entscheiden (nötig, wenn ein externer Anbieter gewählt ist).', false)
                    . (is_array($zu) ? '<p class="dk-klein">Zugestimmt von ' . dk_h((string)($zu['name'] ?? '')) . ' am ' . dk_h(self::zeit((int)($zu['zeit'] ?? 0))) . ' für „' . dk_h((string)($zu['anbieter_name'] ?? '')) . '“.</p>' : '')
                    . implode('', array_map(fn($x) => '<label class="dk-haken"><input type="checkbox" name="ersatz_ja[]" value="' . dk_h($x['id']) . '"' . ($x['an'] ? ' checked' : '') . '> ' . dk_h($x['text']) . '</label>',
                        \PraxisherzModul::kiErsatzHaken(Ki::ersatzExterne($k, $ki), $ki['ersatz_ja']))) . '</div>' : '')
                . '<button class="button secondary">Speichern</button>') . '</div></details>';
    }

    /** Einstellungen → Arzt und Akte: was mit Dringendem geschieht. */
    private static function einstVidieren(): string {
        return '<details class="fold" id="ablauf" data-symbol="arzt"><summary><h2>Vidieren und Dringendes</h2></summary><div class="fold-body">' . self::einstForm('ablauf',
            self::haken('dringend_arzt', 'Dringende Dokumente von selbst zusätzlich den Ärztinnen und Ärzten zeigen', Speicher::wert('dringend_arzt') === '1', 'Sie erscheinen unter „Zu vidieren“, bis eine Ärztin oder ein Arzt sie gesehen hat. Die Anmeldung kann schon damit arbeiten.')
            . self::feld('Hinweis, wenn Dringendes länger als so viele Stunden niemand ärztlich gesehen hat (0 = kein Hinweis)', 'dringend_stunden', (string)Wissen::dringendStunden(), 'inputmode="numeric" maxlength="2"')
            . '<button class="button secondary">Speichern</button>') . '</div></details>';
    }

    /** Einstellungen → Arzt und Akte: die Knöpfe unter dem Brief (Vidierknoepfe); jede Zeile ein Knopf, leer = keiner. */
    private static function einstKnoepfe(): string {
        $zeilen = '';
        $alle = Vidierknoepfe::alle();
        $wahl = static function (string $name, array $werte, string $ist, string $titel): string {
            $o = '<select name="' . $name . '[]" aria-label="' . dk_h($titel) . '">';
            foreach ($werte as $w => $t) $o .= '<option value="' . $w . '"' . ($w === $ist ? ' selected' : '') . '>' . dk_h($t) . '</option>';
            return $o . '</select>';
        };
        for ($i = 0; $i < min(Vidierknoepfe::MAX, count($alle) + 2); $i++) {
            $b = $alle[$i] ?? ['id' => '', 'text' => '', 'art' => 'aufgabe', 'frist' => 0, 'einheit' => 'tage'];
            $zeilen .= '<li class="dk-kzeile"><input type="hidden" name="kennung[]" value="' . dk_h($b['id']) . '"><input name="text[]" maxlength="' . Vidierknoepfe::TEXT_MAX . '" value="' . dk_h($b['text']) . '" aria-label="Text des Knopfs ' . ($i + 1) . '" placeholder="' . ($b['text'] === '' ? 'z. B. Rezept erstellen' : 'Leer = Knopf entfällt') . '">'
                . $wahl('art', Vidierknoepfe::ARTEN, $b['art'], 'Aufgabe oder Vermerk') . '<span class="dk-kfrist"><span class="dk-klein">Frist</span><input name="frist[]" inputmode="numeric" maxlength="2" value="' . ($b['frist'] > 0 ? $b['frist'] : '') . '" placeholder="–" aria-label="Frist (Zahl, leer = keine)">'
                . $wahl('einheit', Vidierknoepfe::EINHEITEN, $b['einheit'], 'Frist in Tagen oder Wochen') . '</span></li>';
        }
        return '<details class="fold" id="vidierknoepfe" data-symbol="haken"><summary><h2>Knöpfe beim Vidieren</h2><span class="tag">' . count($alle) . '</span></summary><div class="fold-body">'
            . '<p class="hilfe-zeile">Ein Tipp unter dem Brief: gesehen, Aufgabe an die Anmeldung, nächster Brief.' . self::hilfe('„Aufgabe für die Anmeldung“ legt eine Aufgabe an, die alle an der Anmeldung sehen. „Nur Vermerk“ schreibt den Text an den Brief. Mit einer Frist steht an der Aufgabe, bis wann sie erledigt sein soll. Ist ein Vermerk eingetippt, geht er mit dem Knopf mit.') . '</p>'
            . self::einstForm('vidierknoepfe', '<ol class="dk-knoepfliste" data-dk-knoepfe>' . $zeilen . '</ol><p class="dk-klein">Zeile leeren und speichern entfernt den Knopf. Höchstens ' . Vidierknoepfe::MAX . '.</p><button class="button secondary">Speichern</button>') . '</div></details>';
    }

    private static function einstT2med(\PraxisherzModul $k): string {
        $w = static fn(string $s): bool => Speicher::wert($s) === '1';
        $fehlt = Akte::hinweis($k);
        return '<details class="fold" id="t2med" data-symbol="herz"><summary><h2>Ablage in T2med</h2>' . ($fehlt === null ? '<span class="tag ok">an</span>' : (Akte::an($k) ? '<span class="tag warn">nicht angemeldet</span>' : '<span class="tag">aus</span>')) . '</summary><div class="fold-body">'
            . $k->akteQuellen() . '<p>Mit dem Zugang zu T2med legt „In die Akte“ das Dokument samt Karteieintrag beim Patienten ab. Ein- und ausgeschaltet wird das für alle Module an einer Stelle: '
            . '<a href="' . Akte::ZUGANG . '">Zugang je Modul öffnen</a>. ' . self::hilfe('GDT braucht keine Freigabe, aber die Patientennummer. Der Device Flow sucht den Patienten in T2med und legt direkt ab; dafür tragen Sie dort das Datum der Freigabe durch T2med ein. Sind beide an, nimmt Praxisherz den Device Flow und nur ersatzweise GDT.') . '</p>'
            . ($fehlt !== null ? '<p class="error">' . self::fehlt($fehlt['text'], $fehlt['link'], $fehlt['knopf']) . '</p>' : '')
            . self::einstForm('t2med', self::haken('eintrag', 'Haken „mit KI-Zusammenfassung im Eintrag“ vorwählen', $w('eintrag'))
                . self::haken('arzt_ablage', 'Beim Vorlegen („An Arzt“) gleich in die Akte legen', $w('arzt_ablage'), 'Das Dokument geht sofort in die Akte, wenn der Patient in T2med gefunden ist und zum Text passt; sonst (auch bei kaum lesbarem Text) wird es nur vorgelegt, bis jemand „Patient stimmt“ klickt. Der Karteieintrag folgt nach dem Vidieren, dann steht der Vermerk der Ärztin oder des Arztes mit darin. Von einer Regel Vorgelegtes geht erst danach in die Akte.')
                . self::haken('auto_ablage', 'Vidierte Dokumente von selbst in die Akte legen', $w('auto_ablage'), 'Nur wenn alles eindeutig ist: Das Dokument wurde vorgelegt und ohne Vermerk oder mit „Nur ablegen“ vidiert, der Patient ist in T2med gefunden, Name und Geburtsdatum stehen im Text (war er kaum lesbar, muss schon jemand „Patient stimmt“ geklickt haben), die KI war sich bei Absender und Datum sicher und es gibt keine offene Aufgabe. Alles andere bleibt bei der Anmeldung.')
                . self::feld('Kürzel des Karteieintrags', 'kuerzel', Speicher::wert('kuerzel'), 'maxlength="12"') . '<p class="dk-klein">Das Kürzel muss ein Karteikartentyp von T2med sein (z. B. „n“ für Notiz), sonst steht der Eintrag unter „Sonstige“.</p>'
                . '<button class="button secondary">Speichern</button>') . '</div></details>';
    }

    /** Einstellungen → Aufbewahrung: was gerade gilt; eingestellt wird in der Basis. */
    private static function aufbewahrung(): string {
        $f = dk_modul()->fristen();
        $o = '';
        $akte = Speicher::fristBisher('aufbewahren');
        foreach (['akte' => $akte, 'erledigt' => $akte, 'papierkorb' => null, 'faxe' => Speicher::fristBisher('fax_tage'), 'entwuerfe' => null, 'werbung' => Speicher::fristBisher('mail_werbung_tage')] as $name => $bisher)
            $o .= '<li>' . dk_h($f->regel($name)['was']) . ': ' . dk_h($f->text($name, $bisher)) . '</li>';
        return '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2></summary><div class="fold-body"><p>Die Löschfristen stellt ein Admin unter Einrichtung → Übersichten ein. Im Moment gilt:</p><ul>' . $o . '</ul>'
            . '<p class="dk-klein">Dokumente mit offener Aufgabe oder laufender Frist und ungesehenes Dringendes bleiben immer. Alle anderen E-Mails im Archiv bleiben. Einzelnes früher wegräumen: <a href="#regeln">Regeln für Dokumente</a>.</p></div></details>';
    }

    /** Einstellungen → Regeln für Dokumente: feste Vorgaben ohne KI und was die Praxis an Absendern schon korrigiert hat. */
    public static function regeln(string $wahl, array $personen): string {
        $regeln = Wissen::regeln();
        $o = '<details class="fold" id="regeln" data-symbol="filter"' . ($wahl !== '' ? ' open' : '') . '><summary><h2>Regeln für Dokumente</h2>' . ($regeln ? '<span class="tag ok">' . count($regeln) . '</span>' : '') . '</summary><div class="fold-body">'
            . '<p>Für Faxe, Scans und Anhänge im Posteingang. Regeln gelten sofort nach der Aufbereitung, auch ohne KI, und gehen den Vorschlägen der KI vor – zum Beispiel „Faxe von der Nummer der Kreisklinik sind immer ein Krankenhausbrief und gehen zur Ansicht an die Ärztin“ oder „Was das Wort Newsletter enthält, ist Werbung und kommt nach 3 Tagen in den Papierkorb“.</p>';
        if ($regeln) {
            $o .= '<ul class="dk-regeln">';
            foreach ($regeln as $r) {
                $wenn = array_filter([($r['quelle'] ?? '') !== '' ? 'Eingang ' . (Dokumente::QUELLEN[$r['quelle']] ?? '') : '', ($r['herkunft'] ?? '') !== '' ? 'Absender enthält „' . $r['herkunft'] . '“' : '', ($r['wort'] ?? '') !== '' ? 'Text enthält „' . $r['wort'] . '“' : '']);
                $dann = array_filter([($r['art'] ?? '') !== '' ? 'Art ' . (Dokumente::ARTEN[$r['art']] ?? '') : '', ($r['absender'] ?? '') !== '' ? 'Absender „' . $r['absender'] . '“' : '', ($r['kurz'] ?? '') !== '' ? 'Kurzname „' . $r['kurz'] . '“' : '',
                    ($r['arzt'] ?? '') === '*' ? 'allen Ärztinnen und Ärzten vorlegen' : (($r['arzt'] ?? '') !== '' ? ($r['arzt_name'] ?? '') . ' vorlegen' : ''), (int)($r['papierkorb'] ?? 0) > 0 ? 'nach ' . (int)$r['papierkorb'] . ' Tagen in den Papierkorb' : '']);
                $o .= '<li><span><strong>' . dk_h((string)$r['name']) . '</strong><small class="dk-klein">Wenn ' . dk_h(implode(' und ', $wenn)) . ' → ' . dk_h(implode(', ', $dann)) . '</small></span>'
                    . '<a class="ib" href="' . dk_h(self::u('/einstellungen', ['regel' => $r['id']])) . '#regeln" title="Regel ändern" aria-label="Regel ' . dk_h((string)$r['name']) . ' ändern">' . self::ico('bearbeiten') . '</a>'
                    . self::einstForm('regel-loeschen', '<input type="hidden" name="regel" value="' . dk_h($r['id']) . '"><button class="ib rot" title="Regel löschen" aria-label="Regel ' . dk_h((string)$r['name']) . ' löschen" data-loeschen="Regel löschen?">' . self::ico('loeschen') . '</button>') . '</li>';
            }
            $o .= '</ul>';
        } else $o .= '<p class="leerstand">' . self::ico('filter') . 'Noch keine Regel.</p>';
        $r = null;
        foreach ($regeln as $x) if ($x['id'] === $wahl) $r = $x;
        if ($wahl === 'neu' || $r !== null) {
            $r ??= ['id' => '', 'name' => '', 'quelle' => '', 'herkunft' => '', 'wort' => '', 'art' => '', 'kurz' => '', 'absender' => '', 'arzt' => '', 'papierkorb' => 0];
            $opt = static function (array $werte, string $ist, string $leer): string {
                $o = '<option value="">' . $leer . '</option>';
                foreach ($werte as $w => $text) $o .= '<option value="' . dk_h((string)$w) . '"' . ((string)$w === $ist ? ' selected' : '') . '>' . dk_h($text) . '</option>';
                return $o;
            };
            $aerzte = ['*' => 'Allen Ärztinnen und Ärzten'];
            foreach (Dokumente::aerzte($personen) as $p) $aerzte[$p['login']] = $p['name'];
            $o .= '<section class="dk-regelform"><h3>' . ($r['id'] === '' ? 'Neue Regel' : 'Regel ändern') . '</h3>' . self::einstForm('regel-speichern', '<input type="hidden" name="regel" value="' . dk_h((string)$r['id']) . '"><input type="hidden" name="wahl" value="' . dk_h($wahl) . '">'
                . self::feld('Name der Regel', 'name', (string)$r['name'], 'maxlength="60" required placeholder="z. B. Labor Beispielstadt"')
                . '<h3>Wenn</h3><p class="dk-klein">Alles Ausgefüllte muss zutreffen. Mindestens eine Angabe.</p><div class="dk-drei"><label class="dk-feld"><span>Eingang</span><select name="quelle">' . $opt(Dokumente::QUELLEN, (string)$r['quelle'], 'Jeder') . '</select></label>'
                . self::feld('Absender enthält (Faxnummer, E-Mail- oder KIM-Adresse)', 'herkunft', (string)$r['herkunft'], 'maxlength="80" placeholder="z. B. +4930123456 oder labor@example.org"')
                . self::feld('Text enthält (mind. 4 Zeichen)', 'wort', (string)$r['wort'], 'maxlength="80" placeholder="z. B. Newsletter"') . '</div>'
                . '<h3>Dann</h3><div class="dk-drei"><label class="dk-feld"><span>Art</span><select name="art">' . $opt(Dokumente::ARTEN, (string)$r['art'], 'Nicht festlegen') . '</select></label>'
                . self::feld('Absender', 'absender', (string)$r['absender'], 'maxlength="120" placeholder="z. B. Labor Beispielstadt"') . self::feld('Kurzname für die Benennung', 'kurz', (string)$r['kurz'], 'maxlength="40"') . '</div>'
                . '<div class="dk-drei"><label class="dk-feld"><span>Immer zur Ansicht vorlegen</span><select name="arzt">' . $opt($aerzte, (string)$r['arzt'], 'Nein') . '</select></label>'
                . self::feld('Nach so vielen Tagen in den Papierkorb (0 = nie)', 'papierkorb', (string)(int)$r['papierkorb'], 'inputmode="numeric" maxlength="3"') . '</div>'
                . '<p class="dk-klein">Dringendes, Vidiertes und Dokumente mit offener Aufgabe wandern nie von selbst in den Papierkorb.</p>'
                . '<div class="dk-zeile"><button class="button primary">Speichern</button> <a class="button secondary" href="' . dk_h(self::u('/einstellungen')) . '#regeln">Abbrechen</a></div>') . '</section>';
        } elseif (count($regeln) < Wissen::REGELN_MAX) $o .= '<p><a class="button secondary mit-icon" href="' . dk_h(self::u('/einstellungen', ['regel' => 'neu'])) . '#regeln">' . self::ico('plus') . 'Regel hinzufügen</a></p>';
        $n = Wissen::gelerntZahl();
        return $o . '<h3>Absender lernen</h3><p>Korrigieren Sie bei einem Fax, einer E-Mail oder einer KIM-Nachricht Art, Absender oder Kurzname, merkt sich Praxisherz das für diese Nummer oder Adresse und setzt es beim nächsten Dokument von dort gleich richtig ein. '
            . 'Bei einem Scan gibt es keine Nummer: Dort schlägt Praxisherz den Absender vor, wenn die KI ihn wieder genauso liest. Steht der Absender im Verzeichnis der Praxis, geht das Verzeichnis vor. Gemerkt wird nur die Zuordnung, nie etwas über Patienten. ' . (($w = dk_modul()->fristen())->wert('absender') === null ? '' : 'Kommt ' . $w->text('absender') . ' lang nichts mehr von dort, wird sie gelöscht.') . '</p>'
            . self::einstForm('lernen', self::haken('lernen', 'Aus Korrekturen lernen', Wissen::lernenAn()) . '<p class="dk-klein">Bisher gelernt: ' . $n . ($n === 1 ? ' Absender.' : ' Absender.') . '</p>'
                . ($n > 0 ? self::haken('vergessen', 'Alles Gelernte vergessen', false) : '') . '<button class="button secondary">Speichern</button>') . '</div></details>';
    }

    /** Einstellungen → Vertretung: nur ansehen; eingetragen wird sie einmal für Briefe und Rückfragen in der Basis. */
    private static function vertretung(array $personen, \PraxisherzModul $k): string {
        $namen = array_column($personen, 'name', 'login');
        $zeilen = '';
        foreach (Vertretung::plan() as $wer => $v) if (isset($namen[$wer], $namen[$v])) $zeilen .= '<li>' . dk_h($namen[$wer] . ' wird vertreten von ' . $namen[$v]) . '</li>';
        return '<details class="fold" id="vertretung" data-symbol="arzt"><summary><h2>Vertretung beim Vidieren</h2></summary><div class="fold-body"><p>Fehlt die Ärztin oder der Arzt, dem ein Dokument vorgelegt wurde, sieht es die Vertretung unter „Zu vidieren“, ohne Eintrag alle.</p>'
            . ($zeilen !== '' ? '<ul>' . $zeilen . '</ul>' : '<p class="muted leerstand">Noch keine Vertretung eingetragen.</p>') . '<p>Eingetragen wird sie einmal für Briefe und Rückfragen: ' . $k->ziel('vertretung') . '</p>'
            . '<p class="dk-klein">' . (Vertretung::bereit() ? 'Das Modul Personal meldet, wer fehlt.' . (Vertretung::abwesend() ? ' Heute abwesend: ' . count(Vertretung::abwesend()) . '.' : '')
                : 'Wer fehlt, meldet das Modul Personal. Es hat noch nichts gemeldet; bis dahin wirkt die Vertretung nicht.' . (in_array('personal', array_values($k->menue()['ids'] ?? []), true) ? '' : ' ' . $k->ziel('modul', 'personal'))) . '</p></div></details>';
    }

    /** Einstellungen → Auswertung: Zahlen der letzten 30 Tage, nie Namen oder Inhalte. */
    public static function auswertung(): string {
        $a = Wissen::auswertung(30);
        $quellen = [];
        foreach ($a['quellen'] as $q => $n) $quellen[] = (Dokumente::QUELLEN[$q] ?? $q) . ' ' . $n;
        $zeile = static fn(string $t, string $w): string => '<dt>' . dk_h($t) . '</dt><dd>' . dk_h($w) . '</dd>';
        $ueber = Wissen::dringendUeberfaellig();
        return '<details class="fold" id="auswertung" data-symbol="statistik"><summary><h2>Auswertung</h2></summary><div class="fold-body"><p>Die letzten 30 Tage, soweit die Dokumente noch aufbewahrt sind.</p><dl class="dk-dl dk-auswertung">'
            . $zeile('Eingegangen', $a['gesamt'] . ($quellen ? ' (' . implode(', ', $quellen) . ')' : ''))
            . $zeile('Erledigt', (string)$a['erledigt']) . $zeile('Davon in die T2med-Akte gelegt', (string)$a['abgelegt'])
            . $zeile('Übliche Zeit vom Eingang bis erledigt', Wissen::dauerText($a['dauer']))
            . $zeile('Noch offen', $a['offen'] . ($a['offen_alt'] > 0 ? ', davon ' . $a['offen_alt'] . ' älter als 3 Tage' : ''))
            . $zeile('Dringend', (string)$a['dringend']) . $zeile('Übliche Zeit, bis Dringendes ärztlich gesehen ist', Wissen::dauerText($a['dringend_dauer']))
            . '</dl>' . ($ueber > 0 ? '<p class="error">' . $ueber . ($ueber === 1 ? ' dringendes Dokument wartet' : ' dringende Dokumente warten') . ' länger als ' . Wissen::dringendStunden() . ' Stunden.</p>' : '')
            . '<p class="dk-klein">„Üblich“ ist der mittlere Wert (Median): Die Hälfte ging schneller, die Hälfte langsamer.</p></div></details>';
    }
}
