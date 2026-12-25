<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Bondrucker (Epson TM-m10/TM-m30III): Beleg als Rasterbild in ESC/POS umsetzen
 * und über Samba-Freigabe oder CUPS-RAW-Warteschlange übergeben.
 */
class ReceiptPrinter {
    private const ESC_RESET = "\x1b\x40";
    private const GS_L = "\x1d\x28\x4c";
    /** Funktion 112: Rasterbild (Ton 0x30, 1×1, Farbe 1) in den Zwischenspeicher. */
    private const BILD_SPEICHERN = "\x30\x70\x30\x01\x01\x31";
    /** Funktion 50: gespeichertes Bild drucken (Länge 2). */
    private const BILD_DRUCKEN = "\x02\x00\x30\x32";
    private const SCHNITT = "\x1d\x56\x42\x00";
    private const VORSCHUB = "\x1b\x64\x03";
    private const STREIFEN = 128;
    private const SCHWELLE = 180;

    /** Drucker eines anderen PCs statt des Druckers aus den Einstellungen. */
    private string $anderer = '';
    private int $andereBreite = 0;

    public function __construct(private Config $config) {}

    /** Derselbe Drucker-Zugang, aber auf eine bestimmte Warteschlange mit ihrer Papierbreite (58 oder 80 mm). */
    public function an(string $warteschlange, int $mm): static {
        $neu = clone $this;
        $neu->anderer = $warteschlange;
        $neu->andereBreite = Config::PRINTER_MODELS[$mm === 80 ? 'tm-m30iii' : 'tm-m10']['width_dots'];
        return $neu;
    }

    public function label(): string { return $this->anderer !== '' ? $this->anderer : (string)$this->config->get('printing', 'queue', ''); }

    public function prepare(string $source): string {
        if (!extension_loaded('gd')) {
            throw new Problem('Für den Bondruck fehlt GD. Bitte das Modul unter Einrichtung → Module neu installieren (Paket php-gd).', 503);
        }
        $bild = ReceiptPdf::raster($source, $this->width());
        return self::escpos($bild, $this->config->get('printing', 'cut', true));
    }

    public static function escpos(string $png, bool $cut): string {
        $info = @getimagesizefromstring($png);
        $brauchbar = is_array($info) && $info[2] === IMAGETYPE_PNG
            && $info[0] >= 1 && $info[0] <= 576 && $info[1] >= 1 && $info[1] <= 12000;
        if (!$brauchbar) throw new Problem('Der Beleg ist für den Bondrucker zu groß oder unlesbar.', 502);
        $bild = @imagecreatefromstring($png);
        if ($bild === false) throw new Problem('Das Bild des Belegs ließ sich nicht öffnen.', 502);
        try {
            if (!imageistruecolor($bild)) imagepalettetotruecolor($bild);
            $breite = imagesx($bild);
            $hoehe = imagesy($bild);
            // Nur zurücksetzen; im Drucker gespeicherte Einstellungen bleiben unberührt.
            $befehle = self::ESC_RESET;
            for ($oben = 0; $oben < $hoehe; $oben += self::STREIFEN) {
                $zeilen = min(self::STREIFEN, $hoehe - $oben);
                $daten = self::BILD_SPEICHERN . pack('v2', $breite, $zeilen) . self::streifen($bild, $breite, $oben, $zeilen);
                $befehle .= self::GS_L . pack('v', strlen($daten)) . $daten;
                $befehle .= self::GS_L . self::BILD_DRUCKEN;
            }
            // Die RAW-Warteschlange schneidet nicht selbst, also hier höchstens einmal.
            return $befehle . ($cut ? self::SCHNITT : self::VORSCHUB);
        } finally {
            unset($bild);
        }
    }

    /** Ein Streifen als 1-Bit-Raster, Zeile für Zeile, links beginnend mit dem höchsten Bit. */
    private static function streifen(\GdImage $bild, int $breite, int $oben, int $zeilen): string {
        $ergebnis = '';
        for ($y = $oben, $bis = $oben + $zeilen; $y < $bis; $y++) {
            $byte = 0;
            for ($x = 0; $x < $breite; $x++) {
                if (self::dunkel(imagecolorat($bild, $x, $y))) $byte |= 0x80 >> ($x % 8);
                if ($x % 8 === 7) {
                    $ergebnis .= chr($byte);
                    $byte = 0;
                }
            }
            if ($breite % 8 !== 0) $ergebnis .= chr($byte); // rechts mit weißen Bits aufgefüllt
        }
        return $ergebnis;
    }

    /** Helligkeit nach ITU-R 601; Transparenz zählt anteilig als Weiß. */
    private static function dunkel(int $farbe): bool {
        $rot = ($farbe >> 16) & 0xff;
        $gruen = ($farbe >> 8) & 0xff;
        $blau = $farbe & 0xff;
        $durchsicht = (($farbe >> 24) & 0x7f) / 127;
        $hell = ($rot * 299 + $gruen * 587 + $blau * 114) / 1000;
        return $hell + (255 - $hell) * $durchsicht < self::SCHWELLE;
    }

    public function width(): int {
        if ($this->andereBreite > 0) return $this->andereBreite;
        $geraet = $this->config->get('printing', 'model', 'tm-m10');
        $vorgabe = Config::PRINTER_MODELS[$geraet]['width_dots'] ?? 420;
        return $this->config->get('printing', 'width_dots', $vorgabe);
    }

    public function send(string $data): void {
        if (!$this->config->get('printing', 'enabled', false)) throw new Problem('Direktdruck ist deaktiviert.', 409);
        try {
            if ($this->config->get('printing', 'transport', 'samba') === 'cups') {
                $this->ueberCups($data);
            } else {
                $this->ueberSamba($data);
            }
        } catch (Problem $p) {
            error_log('praxisherz-kasse: Druckübergabe: ' . $p->getMessage());
            throw new Problem('Druckübergabe nicht bestätigt. ' . $p->getMessage() . ' Bitte Drucker und Warteschlange prüfen, bevor erneut gedruckt wird.', $p->http);
        }
    }

    /** CUPS-RAW (z. B. TM-m30III im Netz): die ESC/POS-Daten gehen unverändert durch. */
    private function ueberCups(string $daten): void {
        $server = $this->config->get('printing', 'cups_server', '');
        $warteschlange = $this->label();
        Cups::submit($server, $warteschlange, 'Praxisherz Beleg', ['-o', 'raw'], $daten,
            fn(array $argumente, string $eingabe) => $this->cups($argumente, $eingabe));
    }

    private function ueberSamba(string $daten): void {
        $ergebnis = $this->transfer($daten);
        if ($ergebnis['code'] === 0) return;
        // In die Meldung kommen nur NT_STATUS-Kennungen, nie Rohtext oder Inhalte des Belegs.
        $text = $ergebnis['output'] . "\n" . $ergebnis['stderr'];
        $kennungen = preg_match_all('/\bNT_STATUS_[A-Z0-9_]{1,64}\b/', $text, $treffer) ? array_values(array_unique($treffer[0])) : [];
        $grund = $kennungen !== [] ? implode(', ', array_slice($kennungen, 0, 3)) : 'Exit-Code ' . (int)$ergebnis['code'];
        throw new Problem("Samba: $grund.", 502);
    }

    protected function cups(array $args, string $data): array {
        return Cups::run($args, $data, 20);
    }

    protected function transfer(string $data): array {
        $programm = '/usr/bin/smbclient';
        if (!is_executable($programm)) throw new Problem('smbclient für den Druck über Samba ist nicht installiert. Bitte den Installer mit eingeschaltetem Direktdruck erneut ausführen.', 503);
        $aufruf = [$programm, $this->config->get('printing', 'share'), '-N', '-U', 'guest',
            '--option=client min protocol=SMB2', '--timeout=15', '-c', 'print -'];
        return Command::run($aufruf, $data, 20, 65536);
    }
}
