<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Seite „Einrichtung → Übersichten“: Was wird wann gelöscht, welche KI macht was, wer bekommt welche E-Mail.
 * Die Zeilen der Module kommen aus der freiwilligen „auskunft“ ihres Einrichtungs-Überblicks (docs/MODULE-TOML.md), die der Basis aus deren
 * eigenen Einstellungen. Nur Anzeige; geändert wird immer dort, wo der Knopf hinführt.
 */
final class UebersichtSeite {
    public const ANSICHTEN = ['fristen' => ['Löschfristen', 'uhr'], 'ki' => ['KI', 'ki'], 'mails' => ['E-Mails', 'mail']];
    /** So alt darf die Auskunft sein, bevor die Seite selbst neu fragt (Sekunden). */
    public const FRISCH = 120;

    /** @param list<array> $module aus Overview::auskunft(); $hausbesuche, $kontaktliste, $doku = Löschfrist in Tagen, $ausdruck in Monaten, null = nie benutzt */
    public function __construct(private array $module, private ?Connections $con, private ?array $sicherung, private string $csrf, private bool $mailBereit, private ?int $hausbesuche = null, private ?int $kontaktliste = null, private ?int $doku = null, private ?int $ausdruck = null) {}

    /** Löschfristen der Basis. */
    public function basisFristen(): array {
        $z = [];
        if ($this->sicherung !== null) {
            $a = (array)($this->sicherung['aufbewahren'] ?? []);
            $teile = [];
            foreach (['daily' => ['Tag', 'Tage'], 'weekly' => ['Woche', 'Wochen'], 'monthly' => ['Monat', 'Monate'], 'yearly' => ['Jahr', 'Jahre']] as $k => [$eins, $viele])
                if ((int)($a[$k] ?? 0) > 0) $teile[] = (int)$a[$k] . ' ' . ((int)$a[$k] === 1 ? $eins : $viele);
            $z[] = ['was' => 'Datensicherungen (Stände je Tag, Woche, Monat, Jahr)', 'nach' => implode(', ', $teile), 'link' => '/verwaltung/sicherung#aufbewahrung'];
        }
        $z[] = ['was' => 'Patientenverzeichnis und feste Nummern', 'nach' => '', 'link' => ''];
        if ($this->hausbesuche !== null) $z[] = ['was' => 'Erledigte Hausbesuche', 'nach' => $this->hausbesuche . ' Tage', 'link' => '/verwaltung/hausbesuche?ansicht=einstellungen#loeschen'];
        if ($this->ausdruck !== null) foreach (['Ausdrucke für Hausbesuche (Medikationsplan, Impfungen), ohne Hausbesuch' => $this->ausdruck === 1 ? '1 Monat' : $this->ausdruck . ' Monate', 'Ersetzte Ausdrucke für Hausbesuche' => Besuchsdruck::VORIGER_TAGE . ' Tage',
            'Ausdrucke für Hausbesuche ohne Patienten' => Besuchsdruck::WARTEN_TAGE . ' Tage'] as $was => $nach) $z[] = ['was' => $was, 'nach' => $nach, 'link' => '/verwaltung/hausbesuche?ansicht=einstellungen#ausdrucke'];
        if ($this->doku !== null) $z[] = ['was' => 'Dokumentation der Hausbesuche, sobald sie in der Akte steht (sonst nie)', 'nach' => $this->doku . ' Tage', 'link' => '/verwaltung/hausbesuche?ansicht=einstellungen#textbausteine'];
        if ($this->kontaktliste !== null) $z[] = ['was' => 'Erledigte Punkte „Für den nächsten Kontakt“', 'nach' => $this->kontaktliste . ' Tage', 'link' => '/verwaltung/patienten?ansicht=einstellungen#kontaktliste'];
        $z[] = ['was' => 'Änderungsprotokoll (Anmeldungen, Rechte)', 'nach' => 'älteste ab 1 MB', 'link' => ''];
        $z[] = ['was' => 'Protokoll der Mitarbeiterkarten (wer wann an welchem PC)', 'nach' => AuditLog::KARTEN_TAGE . ' Tage', 'link' => ''];
        $z[] = ['was' => 'Aufträge an die PCs („Akte öffnen“, Ergebnisse für T2med)', 'nach' => 'Übernahme durch den PC, sonst 1 Tag', 'link' => ''];
        $z[] = ['was' => 'Systemprotokoll des Servers', 'nach' => '7 Tage, höchstens 50 MB', 'link' => ''];
        $z[] = ['was' => 'Kopie der Moduldaten vor einem Update', 'nach' => $this->sicherung !== null ? '3 Tage und eine gelungene Sicherung danach' : 'bis zum nächsten Update', 'link' => ''];
        return $z;
    }

    /** Automatische E-Mails der Basis. */
    private function basisMails(): array {
        $g = (array)($this->con?->status()['grenzen'] ?? []) + ['sms' => 0, 'ki' => 0, 'briefe' => 0, 'mail' => '', 'guthaben_sms' => 0, 'guthaben_briefe' => 0];
        $grenze = array_values(array_filter([(string)$g['mail']]));
        $sich = $this->sicherung !== null ? (array)($this->sicherung['mail_an'] ?? []) : [];
        $begrenzt = (int)$g['sms'] > 0 || (int)$g['ki'] > 0 || (int)$g['briefe'] > 0;
        $guthaben = (int)$g['guthaben_sms'] > 0 || (int)$g['guthaben_briefe'] > 0;
        $z = [];
        if ($this->sicherung !== null) $z[] = ['was' => 'Fehler bei der Datensicherung', 'an' => $sich, 'noetig' => true, 'hinweis' => '', 'link' => '/verwaltung/sicherung#benachrichtigung'];
        $z[] = ['was' => 'Speicherplatz wird knapp', 'an' => $sich ?: $grenze, 'noetig' => true, 'hinweis' => $sich ? 'wie bei der Datensicherung' : '',
            'link' => $this->sicherung !== null ? '/verwaltung/sicherung#benachrichtigung' : '/verwaltung/verbindungen?v=grenzen'];
        $z[] = ['was' => 'Sicherheitsupdate wartet oder eingespielt, Neustart des Servers', 'an' => $sich ?: $grenze, 'noetig' => true, 'hinweis' => $sich ? 'wie bei der Datensicherung' : '',
            'link' => $this->sicherung !== null ? '/verwaltung/sicherung#benachrichtigung' : '/verwaltung/verbindungen?v=grenzen'];
        $z[] = ['was' => 'Monatsgrenze für SMS, Briefe oder KI', 'an' => $begrenzt ? $grenze : [], 'noetig' => $begrenzt, 'hinweis' => $begrenzt ? '' : 'keine Grenze eingestellt', 'link' => '/verwaltung/verbindungen?v=grenzen'];
        $z[] = ['was' => 'Guthaben beim Anbieter wird knapp', 'an' => $guthaben ? $grenze : [], 'noetig' => $guthaben, 'hinweis' => $guthaben ? '' : 'keine Schwelle eingestellt', 'link' => '/verwaltung/verbindungen?v=grenzen#guthaben'];
        return $z;
    }

    /** @return list<array{0:string,1:array}> [Modulname, Zeile] */
    private function zeilen(string $art): array {
        $aus = [];
        foreach (match ($art) { 'fristen' => $this->basisFristen(), 'mails' => $this->basisMails(), default => [] } as $z) $aus[] = ['Praxisherz', $z];
        foreach ($this->module as $m) foreach ((array)($m['auskunft'][$art] ?? []) as $z) $aus[] = [$m['name'], $z];
        return $aus;
    }

    /** E-Mails ohne Empfänger, obwohl sie gebraucht werden (Zähler am Reiter). */
    public function ohneEmpfaenger(): int { return count(array_filter($this->zeilen('mails'), static fn($z) => $z[1]['noetig'] && !$z[1]['an'])); }

    /** $offen = noch nicht geprüfte Verarbeitungstätigkeiten (Zähler am vierten Reiter, eine eigene Seite: VerarbeitungenSeite). */
    public function werkzeuge(string $ansicht, int $offen = 0): string {
        $o = '';
        foreach (self::ANSICHTEN as $id => [$name, $icon])
            $o .= V::reiter('/verwaltung/uebersichten' . ($id === 'fristen' ? '' : '?ansicht=' . $id), $name, $icon, $id === $ansicht, $id === 'mails' ? $this->ohneEmpfaenger() : 0);
        $o .= V::reiter(VerarbeitungenSeite::PFAD, 'Verarbeitungen', 'liste', !isset(self::ANSICHTEN[$ansicht]), $offen, true);   // freiwillig, deshalb grau
        return $o . (isset(self::ANSICHTEN[$ansicht]) ? V::drehpfeil('/verwaltung/uebersichten?ansicht=' . $ansicht, 'neu', 'Neu prüfen', V::csrf($this->csrf)) : '');
    }

    public function body(string $ansicht, bool $fragt): string {
        $alt = [];
        $stand = 0;
        foreach ($this->module as $m) {
            if ($m['auskunft'] === null) $alt[] = $m['name'];
            elseif ($stand === 0 || $m['zeit'] < $stand) $stand = $m['zeit'];
        }
        return match ($ansicht) { 'ki' => $this->ki(), 'mails' => $this->mails(), default => $this->fristen() }
            . ($alt ? '<p class="hint">' . ($fragt ? 'Wird gerade geprüft: ' : 'Ohne Angaben: ') . V::h(implode(', ', $alt)) . ($fragt ? ' …' : '. Bitte das Modul aktualisieren oder mit dem Drehpfeil neu prüfen.') . '</p>' : '')
            . ($stand > 0 ? '<p class="muted small">Angaben der Module vom ' . V::date($stand) . '</p>' : '');
    }

    private function knopf(string $link, string $text = 'Ändern'): string {
        return '<a class="button secondary mit-icon" href="' . V::h($link) . '">' . V::icon('bearbeiten') . V::h($text) . '</a>';
    }

    /** Karte mit Tabelle; am Handy stehen die Zellen untereinander (Überschrift aus data-t). $spalten = Überschriften, letzte Spalte ohne. */
    private function karte(string $titel, string $icon, string $hilfe, array $spalten, array $zeilen): string {
        $o = '<section class="card"><div class="kartenkopf"><h2 class="ueb-kopf">' . V::icon($icon) . V::h($titel) . '</h2>' . V::hilfe($hilfe) . '</div>';
        if (!$zeilen) return $o . '<p class="leerstand">Noch keine Angaben.</p></section>';
        $o .= '<table class="ueb-tab"><thead><tr>';
        foreach ($spalten as $s) $o .= '<th>' . ($s === '' ? '<span class="sr-only">Ändern</span>' : V::h($s)) . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach ($zeilen as $z) {
            $o .= '<tr>';
            foreach ($z as $i => $zelle) $o .= '<td' . ($spalten[$i] !== '' ? ' data-t="' . V::h($spalten[$i]) . '"' : ' class="ende"') . '>' . $zelle . '</td>';
            $o .= '</tr>';
        }
        return $o . '</tbody></table></section>';
    }

    private function fristen(): string {
        $r = [];
        foreach ($this->zeilen('fristen') as [$modul, $z])
            $r[] = [V::h($modul), V::h($z['was']), $z['nach'] !== '' ? V::h($z['nach']) : 'nie gelöscht', $z['link'] !== '' ? $this->knopf($z['link']) : ($z['nach'] !== '' ? '<span class="muted">fest</span>' : '')];
        return $this->karte('Was wird wann gelöscht?', 'uhr', 'Praxisherz löscht nach diesen Fristen von selbst. „fest“ heißt: Die Frist ist im Programm festgelegt. Die Akte in T2med ist davon nicht betroffen.',
            ['Modul', 'Was', 'Nach', ''], $r);
    }

    private function ki(): string {
        $r = [];
        foreach ($this->zeilen('ki') as [$modul, $z]) {
            $wer = $z['anbieter'] === '' ? 'aus' : V::h($z['anbieter']) . ($z['modell'] !== '' ? ' <small class="muted">' . V::h($z['modell']) . '</small>' : '');
            if ($z['grund'] !== '') $wer .= '<small class="ueb-grund">' . V::h($z['grund']) . '</small>';
            $raus = $z['anbieter'] === '' ? '–' : match (true) {
                $z['extern'] === null => 'je nach Wahl',
                !$z['extern'] => '<span class="tag ok">nein</span>',
                $z['an'] => '<span class="tag warn">ja, zugestimmt</span>',
                default => '<span class="tag opt">ja, aber noch nicht aktiv</span>',
            };
            $r[] = [V::h($modul . ': ' . $z['aufgabe']), $wer, $raus, $z['link'] !== '' ? $this->knopf($z['link'], $z['anbieter'] === '' ? 'Einschalten' : 'Ändern') : ''];
        }
        $n = count((array)($this->con?->status()['ki']['anbieter'] ?? []));
        return $this->karte('Welche KI macht was?', 'ki', '„nein“ heißt: Der KI-Dienst läuft auf einem Rechner der Praxis. „ja“ heißt: Der Text geht an einen Anbieter außerhalb; das geht nur nach Zustimmung.',
            ['Aufgabe', 'Anbieter', 'Daten verlassen die Praxis?', ''], $r)
            . '<p><a class="button secondary mit-icon" href="/verwaltung/verbindungen?v=ki">' . V::icon('einstellungen') . 'KI-Anbieter (' . $n . ')</a></p>';
    }

    private function mails(): string {
        $r = [];
        foreach ($this->zeilen('mails') as [$modul, $z]) {
            $an = $z['an'] ? V::h(implode(', ', $z['an'])) : ($z['noetig'] ? '<span class="tag err">niemand</span>' : ($z['hinweis'] !== '' ? '' : 'niemand'));
            if ($z['hinweis'] !== '') $an .= ($an !== '' ? '<small class="ueb-grund">' : '<span class="muted">') . V::h($z['hinweis']) . ($an !== '' ? '</small>' : '</span>');
            $r[] = [V::h($modul), V::h($z['was']), $an, $z['link'] !== '' ? $this->knopf($z['link'], $z['an'] || !$z['noetig'] ? 'Ändern' : 'Eintragen') : ''];
        }
        return ($this->mailBereit ? '' : '<p class="error">Es ist kein E-Mail-Versand eingerichtet. Bis dahin kommt keine dieser Nachrichten an. <a href="/verwaltung/verbindungen?v=mail">E-Mail einrichten</a></p>')
            . $this->karte('Wer bekommt welche E-Mail?', 'mail', 'Nur Nachrichten, die Praxisherz von selbst verschickt. E-Mails an Patienten stehen hier nicht.', ['Modul', 'Nachricht', 'Empfänger', ''], $r);
    }
}
