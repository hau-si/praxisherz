<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Öffentliche Download-Seite (download.praxisherz.de, Entwurf C vom 30.11.2026): links die Start-ISO mit Prüfsumme und Voraussetzungen,
 * rechts die Anleitung je VM-Programm als Reiter (reines CSS, kein JavaScript – die Seite läuft mit strenger Content-Security-Policy).
 * Die ISO selbst kommt über Quelle::startIsoDatei aus dem privaten Repository; ein Lizenzschlüssel ist zum Herunterladen nicht nötig.
 */
final class Download {
    public const MINDEST = ['2 Prozessorkerne', '4 GB Arbeitsspeicher', '50 GB Festplatte'];
    public const EMPFOHLEN = ['4 Prozessorkerne', '8 GB Arbeitsspeicher', '200 GB Festplatte'];

    /** Anleitung je VM-Programm: Kennung => [Name, Schritte]. Texte mit Menünamen der deutschen Oberflächen. */
    public const PROGRAMME = [
        'proxmox' => ['Proxmox', [
            'Im Rechenzentrum den Speicher <b>local</b> wählen → <b>ISO-Images</b> → <b>Hochladen</b> und <code>praxisherz-start.iso</code> hochladen.',
            '<b>VM erstellen</b>: Name <code>praxisherz</code>.',
            'Betriebssystem: als ISO-Image <code>praxisherz-start.iso</code> wählen, Typ <b>Linux</b>. System: Vorgaben lassen.',
            'Festplatte: <b>200 GB</b> (mindestens 50 GB). CPU: <b>4 Kerne</b> (mindestens 2), Typ <b>host</b>. Speicher: <b>8192 MB</b>.',
            'Netzwerk: die Brücke ins Praxisnetz (meist <code>vmbr0</code>), Modell <b>VirtIO</b>. <b>Fertigstellen</b>, VM starten und <b>Konsole</b> öffnen.',
        ]],
        'hyperv' => ['Hyper-V', [
            'Hyper-V-Manager → <b>Neu</b> → <b>Virtueller Computer</b>, Name <code>praxisherz</code>, <b>Generation 2</b>.',
            'Arbeitsspeicher <b>8192 MB</b>, Haken bei <b>Dynamischen Arbeitsspeicher verwenden</b> entfernen.',
            'Netzwerk: einen <b>externen</b> virtuellen Switch ins Praxisnetz wählen.',
            'Festplatte <b>200 GB</b> (mindestens 50 GB); bei Installationsoptionen <b>Betriebssystem von startfähiger Imagedatei installieren</b> und die ISO wählen.',
            'Vor dem ersten Start: <b>Einstellungen</b> → <b>Sicherheit</b> → Vorlage <b>Microsoft UEFI-Zertifizierungsstelle</b>; <b>Prozessor</b> → 4 virtuelle Prozessoren. Dann <b>Verbinden</b> und <b>Starten</b>.',
        ]],
        'vmware' => ['VMware', [
            'Neue virtuelle Maschine anlegen; bietet das Programm eine einfache bzw. automatische Installation an, <b>Betriebssystem später installieren</b> wählen.',
            'Gastbetriebssystem: <b>Linux</b>, <b>Ubuntu 64-Bit</b>. Name <code>praxisherz</code>.',
            '<b>4 Prozessorkerne</b>, <b>8 GB</b> Arbeitsspeicher, Festplatte <b>200 GB</b> (mindestens 50 GB).',
            'Netzwerk: <b>Bridged</b> (Workstation) bzw. die Portgruppe des Praxisnetzes (ESXi).',
            'CD/DVD-Laufwerk: <code>praxisherz-start.iso</code> einlegen, <b>Beim Einschalten verbinden</b> anhaken, Maschine starten.',
        ]],
        'virtualbox' => ['VirtualBox', [
            '<b>Neu</b>: Name <code>praxisherz</code>, ISO-Abbild <code>praxisherz-start.iso</code>, Typ <b>Linux</b>, Version <b>Ubuntu (64-bit)</b>.',
            'Haken bei <b>Unbeaufsichtigte Installation überspringen</b> setzen (sonst installiert VirtualBox ein normales Ubuntu).',
            'Hauptspeicher <b>8192 MB</b>, <b>4 Prozessoren</b>, Festplatte <b>200 GB</b> (mindestens 50 GB).',
            'Nach dem Anlegen: <b>Ändern</b> → <b>Netzwerk</b> → angeschlossen an <b>Netzwerkbrücke</b>. Dann <b>Starten</b>.',
        ]],
    ];

    /** Für alle Programme gleich: was nach dem Start passiert. */
    public const DANACH = [
        'Im Startmenü beginnt nach 15 Sekunden <b>Praxisherz installieren (Beta)</b>. Ubuntu wird geladen (rund 3 GB, je nach Leitung bis zu 15 Minuten, mit Fortschrittsbalken).',
        'Drei Fragen beantworten: Netzwerk (meist so lassen), Festplatte (ganze Platte verwenden), Name des Servers <code>praxisherz</code>, Benutzer und Passwort.',
        'Nach dem Neustart fragt der Server am Bildschirm nach dem <b>Lizenzschlüssel</b> und lädt Praxisherz. Die Adresse für den Browser steht danach am Bildschirm.',
        'Nach der Installation lässt sich der Arbeitsspeicher auf 4 GB senken.',
    ];

    private static function h(string $t): string { return htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    public static function megabyte(int $bytes): string { return number_format($bytes / 1048576, 0, ',', '.') . ' MB'; }

    /** Datum aus GitHub (2026-11-30T19:47:31Z) als 30.11.2026. */
    public static function datum(string $iso): string {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) ? "$m[3].$m[2].$m[1]" : '';
    }

    /** Ganze Seite. $iso aus Quelle::startIso (null = gerade keine ISO), $basis = Pfad der Seite (z. B. '' oder '/download'). */
    public static function seite(?array $iso, string $basis, string $meldung = ''): string {
        $h = self::h(...);
        $herz = '<svg viewBox="0 0 64 64" width="26" height="26" aria-hidden="true"><path d="M32 57C10 41 5 29 5 20 5 12 11 6 19 6c5 0 10 3 13 8 3-5 8-8 13-8 8 0 14 6 14 14 0 9-5 21-27 37z" fill="#fff"/>'
            . '<path d="M13 31h11l4-8 7 16 4-8h12" fill="none" stroke="#12695d" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $pfeil = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12M6 11l6 6 6-6M4 20h16"/></svg>';
        $liste = static fn(array $p): string => '<ul class="chk">' . implode('', array_map(fn($t) => '<li>' . $h($t) . '</li>', $p)) . '</ul>';

        if ($iso) {
            $info = 'Stand ' . $h(self::datum($iso['datum'])) . ' · ' . $h(self::megabyte((int)$iso['groesse']));
            $links = '<span class="tag">Aktuell</span><h2>Start-ISO</h2><p class="klein">' . $info . '</p>'
                . '<a class="btn" href="' . $h($basis) . '/' . Quelle::ISO_NAME . '" download>' . $pfeil . ' Herunterladen</a>'
                . ($iso['sha256'] !== '' ? '<p class="pruef"><span class="klein">Prüfsumme (SHA-256)</span><code class="sha">' . $h($iso['sha256']) . '</code></p>' : '');
        } else {
            $links = '<h2>Start-ISO</h2><p class="hinweis">Die Start-ISO ist gerade nicht verfügbar. Bitte später erneut versuchen.</p>';
        }
        $links .= '<hr><h3>Voraussetzungen</h3><div class="zwei"><div><p class="unter">Mindestens</p>' . $liste(self::MINDEST) . '</div>'
            . '<div><p class="unter">Empfohlen</p>' . $liste(self::EMPFOHLEN) . '</div></div>'
            . '<p class="hinweis"><b>Zum Installieren 8 GB Arbeitsspeicher:</b> Die Start-ISO lädt Ubuntu beim Start in den Speicher. '
            . 'Mit weniger bricht sie mit „Unable to find a live file system“ ab. Danach genügen 4 GB.</p>'
            . $liste(['Internet per DHCP beim Installieren', 'Lizenzschlüssel (fragt der Server nach der Installation ab)']);

        $reiter = $inhalte = '';
        $i = 0;
        foreach (self::PROGRAMME as $id => [$name, $schritte]) {
            $reiter .= '<input type="radio" name="vm" id="vm-' . $id . '"' . ($i++ === 0 ? ' checked' : '') . '><label for="vm-' . $id . '">' . $h($name) . '</label>';
            // Schritte enthalten nur feste Auszeichnung aus dieser Klasse (b, code), keine Eingaben.
            $inhalte .= '<ol class="schritte" data-vm="' . $id . '">' . implode('', array_map(fn($t) => '<li>' . $t . '</li>', $schritte)) . '</ol>';
        }
        $rechts = '<h2>Virtuelle Maschine anlegen</h2><div class="reiter">' . $reiter . '<div class="inhalte">' . $inhalte . '</div></div>'
            . '<h3>Danach (bei allen Programmen gleich)</h3><ol class="schritte immer">' . implode('', array_map(fn($t) => '<li>' . $t . '</li>', self::DANACH)) . '</ol>';

        $css = $h($basis) . '/download.css';
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Praxisherz – Download</title><meta name="description" content="Start-ISO von Praxisherz: Server für die Arztpraxis in einer virtuellen Maschine einrichten.">'
            . '<link rel="stylesheet" href="' . $css . '"></head><body>'
            . '<header class="kopf"><span class="mark">' . $herz . '</span><span><b>Praxisherz</b><span class="sub">Download</span></span></header>'
            . '<main><h1>Download</h1><p class="lead">Start-ISO für Ubuntu Server 26.04 mit Praxisherz.</p>'
            . ($meldung !== '' ? '<p class="hinweis" role="alert">' . $h($meldung) . '</p>' : '')
            . '<div class="raster"><section class="karte">' . $links . '</section><section class="karte">' . $rechts . '</section></div></main></body></html>';
    }
}
