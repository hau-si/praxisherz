<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Handy oder Tablet verbinden: QR-Code am PC, Knöpfe und Schritte am Gerät selbst, Zertifikat als Profil für iPhone und iPad. Der Text steht nur einmal,
 * in core/hilfe/handy.md (Abschnitte „iphone“ und „android“); Einrichtung → Arbeitsplätze, Mein Konto und /hilfe/handy zeigen ihn daraus.
 * /hilfe/handy und das Profil sind ohne Anmeldung erreichbar: Das Handy vertraut Praxisherz da noch nicht. Beides enthält nichts Geheimes.
 */
final class HandySeite {
    public const PFAD = '/hilfe/handy';
    public const PROFIL = '/hilfe/praxisherz.mobileconfig';

    /**
     * @param string $adresse Adresse von Praxisherz mit dem Namen des Servers (https://praxisherz.praxis.internal)
     * @param string $ip dieselbe mit der IP-Adresse; '' = steht nicht im Zertifikat
     */
    public function __construct(private string $adresse, private string $ip = '') {}

    /** „iphone“ (auch iPad), „android“ oder „pc“. $wahl kommt aus ?geraet=; ein iPad gibt sich als Mac aus, das merkt core.js (data-handy-ipad). */
    public static function geraet(string $browser, string $wahl = ''): string {
        if (in_array($wahl, ['iphone', 'android', 'pc'], true)) return $wahl;
        return preg_match('/iPhone|iPad|iPod/', $browser) ? 'iphone' : (str_contains($browser, 'Android') ? 'android' : 'pc');
    }

    /** Adresse der Anleitung für den QR-Code: mit der IP-Adresse, weil ein neues Handy den Namen des Servers oft nicht findet. */
    public function ziel(): string { return ($this->ip !== '' ? $this->ip : $this->adresse) . self::PFAD; }

    /**
     * @param callable(string): ?string $qr Adresse → SVG
     * @param bool $schritte false = die Schritte stehen schon auf der Seite
     */
    public function qr(callable $qr, bool $schritte = true): string {
        $svg = $qr($this->ziel());
        return '<div class="handy-qr">' . ($svg ? '<img class="qr" alt="QR-Code: Anleitung am Handy öffnen" src="data:image/svg+xml;base64,' . base64_encode($svg) . '">' : '')
            . '<div>' . (!$schritte ? '<p>Mit der Kamera des Handys scannen. Die Schritte dazu stehen darunter.</p>' : '<p><strong>1. Handy ins WLAN der Praxis</strong> (nicht ins Gäste-WLAN).</p><p><strong>2. QR-Code mit der Kamera scannen</strong> und die Warnung einmal bestätigen (iPhone: „Details einblenden“, Android: „Erweitert“).</p>'
            . '<p><strong>3. Der Anleitung am Handy folgen.</strong></p>') . '<p class="muted">Ohne Kamera diese Adresse eintippen:<br><code>' . V::h($this->ziel()) . '</code></p></div></div>';
    }

    /** Knöpfe am Handy selbst. */
    public function knoepfe(string $geraet, string $browser = ''): string {
        $o = '';
        // Am iPhone kann nur Safari ein Profil laden.
        if ($geraet === 'iphone' && preg_match('/CriOS|FxiOS|EdgiOS|OPiOS|DuckDuckGo/', $browser)) $o .= '<p class="error" role="alert">Bitte öffnen Sie diese Seite in Safari. In diesem Browser lässt sich das Zertifikat nicht laden. '
            . '<button type="button" class="link" data-copy="' . V::h($this->ziel()) . '">Adresse kopieren</button></p>';
        // Firefox und Samsung Internet haben andere Menüs, und Firefox beachtet selbst installierte Zertifikate nicht von allein.
        if ($geraet === 'android' && preg_match('/SamsungBrowser|Firefox|EdgA|OPR/', $browser)) $o .= '<p class="error" role="alert">Bitte öffnen Sie diese Seite in Chrome. Die Schritte unten passen nur dort. '
            . '<button type="button" class="link" data-copy="' . V::h($this->ziel()) . '">Adresse kopieren</button></p>';
        return $o . '<p class="row-buttons handy-knoepfe"><a class="button primary mit-icon" href="' . ($geraet === 'iphone' ? self::PROFIL . '"' : '/ca.crt" download="praxisherz-ca.crt"') . '>' . V::icon('herunter') . 'Zertifikat laden</a> '
            . '<a class="button secondary mit-icon" href="' . V::h($this->adresse) . '/">' . V::icon('oeffnen') . 'Praxisherz öffnen</a></p>'
            . ($geraet === 'iphone' ? '<p class="muted">Klappt das Laden nicht: <a href="/ca.crt">Als Datei laden</a></p>' : '')
            . ($this->ip !== '' && $this->ip !== $this->adresse ? '<p class="muted">Wird der Server nicht gefunden: <a href="' . V::h($this->ip) . '/">' . V::h($this->ip) . '</a></p>' : '');
    }

    /**
     * Karte „Handy oder Tablet verbinden“ (Einrichtung → Arbeitsplätze): am PC QR-Code und beide Anleitungen, am Handy nur die für dieses Gerät.
     * @param callable(string): ?string $qr
     */
    public function karte(HilfeSeite $h, string $geraet, callable $qr, string $browser = ''): string {
        $o = '<section class="card handy-karte" id="handy"><h2>Handy oder Tablet verbinden</h2>';
        if ($geraet !== 'pc') return $o . $this->knoepfe($geraet, $browser) . '<div class="hilfe-text">' . $h->abschnitt('handy', $geraet) . '</div>' . self::mehr() . '</section>';
        $o .= $this->qr($qr);
        foreach (['iphone' => 'iPhone und iPad: alle Schritte', 'android' => 'Android: alle Schritte'] as $id => $titel) $o .= '<details class="how"><summary>' . $titel . '</summary><div class="hilfe-text">' . $h->abschnitt('handy', $id) . '</div></details>';
        return $o . self::mehr() . '</section>';
    }

    private static function mehr(): string {
        return '<p class="muted">Von unterwegs, wenn etwas nicht klappt oder ein Handy verloren ging: <a href="' . self::PFAD . '">ganze Anleitung öffnen</a>.</p>';
    }

    /**
     * Seite /hilfe/handy: am PC die ganze Anleitung mit dem QR-Code davor, am Handy die Knöpfe und nur die Schritte für dieses Gerät.
     * @param array<string,mixed> $s aus Hilfe::seite('handy')
     * @param callable(string): ?string $qr
     */
    public function seite(HilfeSeite $h, array $s, string $geraet, callable $qr, string $browser = ''): string {
        if ($geraet === 'pc') return '<section class="card handy-karte" id="handy" data-handy-ipad="' . self::PFAD . '?geraet=iphone"><h2>QR-Code für das Handy</h2>' . $this->qr($qr, false) . '</section>' . $h->anleitung($s);
        $anderes = $geraet === 'iphone' ? 'android' : 'iphone';
        $s['abschnitte'] = array_values(array_filter($s['abschnitte'], static fn(array $a): bool => !in_array($a['id'], ['oeffnen', $anderes], true)));
        // In „Wenn etwas nicht klappt“ nur die Zeilen, die dieses Gerät betreffen
        $fremd = $geraet === 'iphone' ? 'Android' : 'iPhone';
        foreach ($s['abschnitte'] as &$a) foreach ($a['bloecke'] as &$b) if ($b['art'] === 'tabelle') $b['zeilen'] = array_values(array_filter($b['zeilen'],
            static fn(array $z): bool => !str_contains(implode(' ', array_map(Hilfe::text(...), $z)), $fremd)));
        unset($a, $b);
        return '<section class="card handy-karte" id="handy">' . $this->knoepfe($geraet, $browser) . '<p class="muted">' . ($geraet === 'iphone' ? 'Kein iPhone oder iPad?' : 'Kein Android-Gerät?')
            . ' <a href="' . self::PFAD . '?geraet=' . $anderes . '">Anleitung für ' . ($geraet === 'iphone' ? 'Android' : 'iPhone und iPad') . '</a></p></section>' . $h->anleitung($s);
    }

    /**
     * Profil für iPhone und iPad (Configuration Profile mit einem Stammzertifikat). Safari bietet bei application/x-apple-aspen-config an, es zu laden;
     * das volle Vertrauen schaltet der Mensch danach selbst ein (Apple 102390). Die Kennungen hängen am Zertifikat: noch einmal laden ersetzt das alte.
     * @return string|null null = kein Zertifikat da
     */
    public static function profil(string $pem, string $praxis): ?string {
        if (!preg_match('/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s', $pem, $m)) return null;
        $der = base64_decode((string)preg_replace('/\s+/', '', $m[1]), true);
        if ($der === false || $der === '') return null;
        $uuid = static function (string $wozu) use ($der): string {
            $h = hash('sha256', $wozu . $der);
            return strtoupper(substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-5' . substr($h, 13, 3) . '-8' . substr($h, 17, 3) . '-' . substr($h, 20, 12));
        };
        $x = static fn(string $t): string => htmlspecialchars((string)preg_replace('/[\x00-\x1f\x7f]+/', ' ', $t), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = static fn(string $k, string $v): string => "<key>$k</key><string>" . $x($v) . "</string>\n";
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n<plist version=\"1.0\"><dict>\n"
            . "<key>PayloadContent</key><array><dict>\n" . $text('PayloadCertificateFileName', 'praxisherz-ca.crt') . '<key>PayloadContent</key><data>' . "\n" . chunk_split(base64_encode($der), 64, "\n") . "</data>\n"
            . $text('PayloadDisplayName', 'Praxisherz') . $text('PayloadIdentifier', 'de.praxisherz.profil.zertifikat') . $text('PayloadType', 'com.apple.security.root') . $text('PayloadUUID', $uuid('zertifikat')) . "<key>PayloadVersion</key><integer>1</integer>\n</dict></array>\n"
            . $text('PayloadDescription', 'Damit dieses Gerät Praxisherz in Ihrer Praxis erkennt. Enthält nur das Zertifikat.') . $text('PayloadDisplayName', 'Praxisherz') . $text('PayloadIdentifier', 'de.praxisherz.profil')
            . ($praxis !== '' ? $text('PayloadOrganization', $praxis) : '') . $text('PayloadType', 'Configuration') . $text('PayloadUUID', $uuid('profil')) . "<key>PayloadVersion</key><integer>1</integer>\n</dict></plist>\n";
    }
}
