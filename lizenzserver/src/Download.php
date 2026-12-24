<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Öffentliche Download-Seite (download.praxisherz.de, Entwurf C vom 30.11.2026, beide Wege nach Wunsch des Nutzers): links die Dateien –
 * zuerst die fertige VM (empfohlen), dann die Start-ISO – mit Prüfsummen und Voraussetzungen, rechts die Anleitung je VM-Programm als Reiter
 * (reines CSS, kein JavaScript: die Seite läuft mit strenger Content-Security-Policy). Die Dateien kommen über Quelle::downloadDatei aus dem
 * privaten Repository (Releases „vm-abbild“ und „start-iso“, nur aus main gebaut); ein Lizenzschlüssel ist zum Herunterladen nicht nötig.
 */
final class Download {
    /** Vorbereitete Frage für „Mit Claude fragen“, gleich wie Diagnose::HILFE_FRAGE der Basis (Test). Läuft im Claude-Konto des Anwenders. */
    public const HILFE_FRAGE = 'Ich brauche Hilfe mit der Praxissoftware Praxisherz. Lies bitte zuerst im Repository https://github.com/hau-si/praxisherz die README, die Dateien unter docs und die README des Moduls, um das es geht, und bei Bedarf den Quelltext. Führe mich dann Schritt für Schritt in einfachem Deutsch mit den genauen Menünamen. Frag mich zuerst, was nicht klappt, und sag dazu, wenn du etwas nicht sicher weißt.';

    public const MINDEST = ['2 Prozessorkerne', '4 GB Arbeitsspeicher', '50 GB Festplatte'];
    public const EMPFOHLEN = ['4 Prozessorkerne', '8 GB Arbeitsspeicher', '200 GB Festplatte'];

    /** Knöpfe der Dateien: Name => [Beschriftung, für welche Programme]. */
    public const DATEIEN = [
        'praxisherz-vm.ova' => ['OVA-Datei', 'VMware, VirtualBox, Proxmox ab 8.3'],
        'praxisherz-vm-hyperv.zip' => ['Hyper-V (ZIP)', 'Festplatte für Hyper-V Generation 2'],
        'praxisherz-start.iso' => ['Start-ISO', 'jedes VM-Programm oder ein echter Rechner'],
    ];

    /** Fertige VM importieren, je Programm: Kennung => [Name, Schritte]. Menünamen der deutschen Oberflächen; nur feste Auszeichnung (b, code). */
    public const IMPORT = [
        'proxmox' => ['Proxmox', [
            '<b>Rechenzentrum</b> → <b>Speicher</b> → <b>local</b> → <b>Bearbeiten</b>: bei Inhalt zusätzlich <b>Import</b> auswählen (einmalig, ab Proxmox 8.3).',
            'Am Knoten den Speicher <b>local</b> → <b>Import</b> → <b>Hochladen</b>: <code>praxisherz-vm.ova</code>.',
            'Die Datei auswählen → <b>Importieren</b>: Name <code>praxisherz</code>, Speicher für die Festplatte wählen; im Reiter <b>Erweitert</b> die Brücke ins Praxisnetz (meist <code>vmbr0</code>).',
            'Vor dem ersten Start: <b>Hardware</b> → Festplatte → <b>Größe ändern</b>, empfohlen auf 200 GB. Dann <b>Start</b> und <b>Konsole</b>.',
        ]],
        'hyperv' => ['Hyper-V', [
            '<code>praxisherz-vm-hyperv.zip</code> entpacken und <code>praxisherz.vhdx</code> in den Ordner für virtuelle Festplatten legen.',
            'Hyper-V-Manager → <b>Neu</b> → <b>Virtueller Computer</b>: Name <code>praxisherz</code>, <b>Generation 2</b>, Arbeitsspeicher <b>8192 MB</b> ohne <b>Dynamischen Arbeitsspeicher</b>, <b>externer</b> virtueller Switch.',
            'Bei der Festplatte <b>Vorhandene virtuelle Festplatte verwenden</b> → <code>praxisherz.vhdx</code>.',
            'Vor dem ersten Start: <b>Einstellungen</b> → <b>Sicherheit</b> → Vorlage <b>Microsoft UEFI-Zertifizierungsstelle</b>; <b>Prozessor</b> → 4; Festplatte → <b>Bearbeiten</b> → <b>Erweitern</b> auf 200 GB (empfohlen). Dann <b>Starten</b>.',
        ]],
        'vmware' => ['VMware', [
            'Workstation: <b>Datei</b> → <b>Öffnen</b> → <code>praxisherz-vm.ova</code> → <b>Importieren</b>. ESXi: <b>VM erstellen/registrieren</b> → <b>Virtuelle Maschine aus einer OVF- oder OVA-Datei bereitstellen</b>.',
            'Netzwerk: <b>Bridged</b> (Workstation) bzw. die Portgruppe des Praxisnetzes (ESXi).',
            'Vor dem ersten Start die Festplatte vergrößern, empfohlen auf 200 GB. Dann einschalten.',
        ]],
        'virtualbox' => ['VirtualBox', [
            '<b>Datei</b> → <b>Appliance importieren</b> → <code>praxisherz-vm.ova</code> → <b>Fertigstellen</b>.',
            '<b>Ändern</b> → <b>Netzwerk</b> → angeschlossen an <b>Netzwerkbrücke</b>.',
            'Vor dem ersten Start im <b>Manager für virtuelle Medien</b> die Festplatte vergrößern, empfohlen auf 200 GB. Dann <b>Starten</b>.',
        ]],
    ];

    /** Start-ISO statt fertiger VM, je Programm: VM anlegen und die ISO als CD einlegen. */
    public const ISO = [
        'proxmox' => 'Speicher <b>local</b> → <b>ISO-Images</b> → <b>Hochladen</b>; <b>VM erstellen</b> mit dieser ISO, Typ <b>Linux</b>, Festplatte 200 GB, 4 Kerne, <b>8192 MB</b>, Brücke ins Praxisnetz.',
        'hyperv' => '<b>Neu</b> → <b>Virtueller Computer</b>, <b>Generation 2</b>, <b>8192 MB</b> ohne dynamischen Arbeitsspeicher, externer Switch, neue Festplatte 200 GB, <b>Betriebssystem von startfähiger Imagedatei installieren</b>; Sicherheit: <b>Microsoft UEFI-Zertifizierungsstelle</b>.',
        'vmware' => 'Neue VM, bei einfacher Installation <b>Betriebssystem später installieren</b>; <b>Linux</b>, <b>Ubuntu 64-Bit</b>; 4 Kerne, <b>8 GB</b>, 200 GB; ISO als CD einlegen.',
        'virtualbox' => '<b>Neu</b> mit der ISO, Typ <b>Linux</b>, <b>Ubuntu (64-bit)</b>, Haken bei <b>Unbeaufsichtigte Installation überspringen</b>; <b>8192 MB</b>, 4 Prozessoren, 200 GB; Netzwerkbrücke.',
    ];

    /** Erster Start der fertigen VM. */
    public const ERSTSTART = [
        'Nichts eingeben: Der Server richtet Praxisherz von selbst ein (Praxisherz liegt schon in der VM, kein Download; einige Minuten). Eine vergrößerte Festplatte übernimmt er dabei von selbst.',
        'Am Bildschirm steht das Passwort für den Wartungszugang (Benutzer <code>praxisadmin</code>, nur für Wartung an der Konsole oder per SSH). Es muss nicht geändert werden und steht später auch auf dem Schlüsselblatt der Sicherung.',
        'Gibt es noch keine signierte Endversion, erscheint eine <b>Warnung</b>, und die neueste Vorabversion wird installiert, die nicht signiert ist.',
        'Die Adresse für den Browser steht danach am Bildschirm (<code>https://…</code>). Dort im Browser eines Praxis-PCs die Zertifikatswarnung bestätigen und '
        . 'den <b>ersten Admin anlegen</b> (ohne Code, in den ersten 3 Tagen); dort tragen Sie auch den <b>Lizenzschlüssel</b> ein (Einrichtung → Updates → Lizenz, innerhalb von 21 Tagen).',
    ];

    /** Nach dem Start der ISO. */
    public const ISO_DANACH = 'Im Startmenü beginnt nach 15 Sekunden die Installation; Ubuntu wird geladen (rund 3 GB, bis zu 15 Minuten). Netzwerk, Festplatte (ganze Platte) '
        . 'und Name <code>praxisherz</code> mit Benutzer und Passwort angeben. Nach dem Neustart richtet der Server Praxisherz ein; den <b>Lizenzschlüssel</b> tragen Sie danach im Browser ein (Einrichtung → Updates → Lizenz).';

    private static function h(string $t): string { return htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    public static function megabyte(int $bytes): string { return number_format($bytes / 1048576, 0, ',', '.') . ' MB'; }

    /** Datum aus GitHub (2026-11-30T19:47:31Z) als 30.11.2026. */
    /** Datum und Uhrzeit in deutscher Zeit (GitHub liefert UTC: ein Bau um 0:56 Uhr stand sonst mit dem Vortag da, Meldung des Nutzers 17.12.2026). */
    public static function datum(string $iso): string {
        if ($iso === '') return '';
        try {
            $t = new \DateTimeImmutable($iso);
        } catch (\Exception) {
            return '';
        }
        return $t->setTimezone(new \DateTimeZone('Europe/Berlin'))->format(strlen($iso) > 10 ? 'd.m.Y, H:i \\U\\h\\r' : 'd.m.Y');
    }

    /**
     * Ganze Seite. $dateien aus Quelle::downloads (fehlende Dateien = gerade nicht verfügbar), $basis = Pfad der Seite (z. B. '' oder '/download').
     * $empfehlung: Name und Code eines Vertriebspartners (Link …?ref=<code>), sonst null.
     */
    public static function seite(array $dateien, string $basis, ?array $empfehlung = null): string {
        $h = self::h(...);
        $herz = '<svg viewBox="0 0 64 64" width="26" height="26" aria-hidden="true"><path d="M32 57C10 41 5 29 5 20 5 12 11 6 19 6c5 0 10 3 13 8 3-5 8-8 13-8 8 0 14 6 14 14 0 9-5 21-27 37z" fill="#fff"/>'
            . '<path d="M13 31h11l4-8 7 16 4-8h12" fill="none" stroke="#12695d" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $pfeil = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12M6 11l6 6 6-6M4 20h16"/></svg>';
        $liste = static fn(array $p): string => '<ul class="chk">' . implode('', array_map(fn($t) => '<li>' . $h($t) . '</li>', $p)) . '</ul>';
        $knopf = static function (string $name, bool $haupt) use ($dateien, $basis, $h, $pfeil): string {
            [$titel, $wofuer] = self::DATEIEN[$name];
            if (!isset($dateien[$name])) return '<div class="datei"><b>' . $h($titel) . '</b><span class="klein">gerade nicht verfügbar</span></div>';
            $d = $dateien[$name];
            return '<div class="datei"><a class="btn' . ($haupt ? '' : ' leise') . '" href="' . $h($basis) . '/' . $h($name) . '" download>' . $pfeil . ' ' . $h($titel) . '</a>'
                . '<span class="klein">' . $h($wofuer) . ' · ' . $h(self::megabyte((int)$d['groesse'])) . ($d['datum'] !== '' ? ' · Stand ' . $h(self::datum($d['datum'])) : '') . '</span>'
                . ($d['sha256'] !== '' ? '<details class="pruef"><summary>Prüfsumme (SHA-256)</summary><code class="sha">' . $h($d['sha256']) . '</code></details>' : '') . '</div>';
        };

        $links = '<span class="tag">Empfohlen</span><h2>Fertige VM</h2><p class="klein">Importieren, starten, im Browser einrichten – ohne Installationsmasken.</p>'
            . $knopf('praxisherz-vm.ova', true) . $knopf('praxisherz-vm-hyperv.zip', true)
            . '<hr><h2>Start-ISO</h2><p class="klein">Installiert Ubuntu Server und Praxisherz in einer neuen VM oder auf einem Rechner.</p>'
            . $knopf('praxisherz-start.iso', false)
            . '<p class="hinweis"><b>Zum Installieren mit der Start-ISO 8 GB Arbeitsspeicher:</b> Sie lädt Ubuntu beim Start in den Speicher; mit weniger bricht sie mit '
            . '„Unable to find a live file system“ ab. Danach genügen 4 GB. Die fertige VM braucht das nicht.</p>'
            . '<hr><h3>Voraussetzungen</h3><div class="zwei"><div><p class="unter">Mindestens</p>' . $liste(self::MINDEST) . '</div>'
            . '<div><p class="unter">Empfohlen</p>' . $liste(self::EMPFOHLEN) . '</div></div>'
            . $liste(['Internet per DHCP beim ersten Start', 'Lizenzschlüssel (nach der Installation im Browser)']);

        $reiter = $inhalte = '';
        $i = 0;
        foreach (self::IMPORT as $id => [$name, $schritte]) {
            $reiter .= '<input type="radio" name="vm" id="vm-' . $id . '"' . ($i++ === 0 ? ' checked' : '') . '><label for="vm-' . $id . '">' . $h($name) . '</label>';
            $inhalte .= '<div class="programm" data-vm="' . $id . '"><h3>Fertige VM importieren</h3><ol class="schritte">' . implode('', array_map(fn($t) => '<li>' . $t . '</li>', $schritte)) . '</ol>'
                . '<details class="iso"><summary>Stattdessen mit der Start-ISO installieren</summary><p>' . self::ISO[$id] . '</p><p>' . self::ISO_DANACH . '</p></details></div>';
        }
        $rechts = '<h2>So geht es</h2><div class="reiter">' . $reiter . '<div class="inhalte">' . $inhalte . '</div></div>'
            . '<h3>Beim ersten Start (fertige VM)</h3><ol class="schritte immer">' . implode('', array_map(fn($t) => '<li>' . $t . '</li>', self::ERSTSTART)) . '</ol>';

        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Praxisherz – Download</title><meta name="description" content="Praxisherz als fertige VM oder Start-ISO: Server für die Arztpraxis einrichten.">'
            . '<link rel="stylesheet" href="' . $h($basis) . '/download.css"></head><body>'
            . '<header class="kopf"><span class="mark">' . $herz . '</span><span><b>Praxisherz</b><span class="sub">Download</span></span></header>'
            . '<main><h1>Download</h1><p class="lead">Praxisherz für Ihren Praxisserver: als fertige virtuelle Maschine oder als Start-ISO (Ubuntu Server 26.04 LTS).</p>'
            . ($empfehlung ? '<p class="empfehlung">Empfohlen von <b>' . $h((string)$empfehlung['name']) . '</b>. Ihr Empfehlungscode: <code>' . $h((string)$empfehlung['code']) . '</code> – '
                . 'bitte beim Abschluss des Abos angeben (Praxisherz → Einrichtung → Updates → Lizenz).</p>' : '')
            . '<div class="raster"><section class="karte">' . $links . '</section><section class="karte">' . $rechts . '</section></div>'
            . '<section class="karte" id="hilfe"><h2>Es klemmt?</h2><p>Fragen Sie Claude: Der Knopf öffnet claude.ai in Ihrem eigenen Konto mit einer vorbereiteten Frage. Claude liest Anleitung und Quelltext von Praxisherz nach und '
            . 'führt Sie durch die Schritte. Dafür muss dort die Websuche eingeschaltet sein. Bitte keine Patientendaten oder Passwörter eingeben; Antworten können falsch sein.</p>'
            . '<p><a class="btn leise" href="' . $h('https://claude.ai/new?q=' . rawurlencode(self::HILFE_FRAGE)) . '" target="_blank" rel="noopener noreferrer">Mit Claude fragen</a></p></section></main></body></html>';
    }
}
