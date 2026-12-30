<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** OpenDocument-Text (ODT): einfache Vorlagen schreiben und den Text samt Tabellennamen einer hochgeladenen Vorlage lesen. Ohne fremde Bibliothek. */
final class Odt {
    public const MAX_DATEI = 7_000_000;
    private const MAX_XML = 20_000_000;
    private const TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    private const TABELLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    private const NS = ' xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="' . self::TEXT . '" xmlns:table="' . self::TABELLE . '" xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" office:version="1.2"';

    private static function x(string $s): string { return htmlspecialchars((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8'); }

    /** Absatz; Zeilenumbrüche bleiben. $stil: Standard, Titel, Abschnitt, Klein oder Fett. */
    public static function absatz(string $text, string $stil = 'Standard'): string { return '<text:p text:style-name="' . $stil . '">' . str_replace("\n", '<text:line-break/>', self::x($text)) . '</text:p>'; }

    /** Leere Tabelle mit Namen: T2med füllt sie über ihren Namen. */
    public static function tabelle(string $name, int $spalten, int $zeilen = 1): string {
        $zeile = '<table:table-row>' . str_repeat('<table:table-cell table:style-name="Zelle" office:value-type="string"><text:p text:style-name="Standard"/></table:table-cell>', $spalten) . '</table:table-row>';
        return '<table:table table:name="' . self::x($name) . '" table:style-name="Tabelle"><table:table-column table:number-columns-repeated="' . $spalten . '"/>' . str_repeat($zeile, $zeilen) . '</table:table>' . self::absatz('', 'Klein');
    }

    /** Fertige Datei. @return string Bytes */
    public static function bauen(string $titel, string $inhalt): string {
        $stil = static fn(string $name, string $absatz, string $schrift, string $eltern = ' style:parent-style-name="Standard"'): string => '<style:style style:name="' . $name . '" style:family="paragraph"' . ($name === 'Standard' ? '' : $eltern) . '><style:paragraph-properties ' . $absatz . '/><style:text-properties ' . $schrift . '/></style:style>';
        $kopf = '<?xml version="1.0" encoding="UTF-8"?>';
        $teile = ['content.xml' => $kopf . '<office:document-content' . self::NS . '><office:automatic-styles><style:style style:name="Tabelle" style:family="table"><style:table-properties style:width="17cm" table:align="left"/></style:style>'
            . '<style:style style:name="Zelle" style:family="table-cell"><style:table-cell-properties fo:padding="0.1cm" fo:border="0.05pt solid #8a9b96"/></style:style></office:automatic-styles><office:body><office:text>' . $inhalt . '</office:text></office:body></office:document-content>',
            'styles.xml' => $kopf . '<office:document-styles' . self::NS . '><office:styles>' . $stil('Standard', 'fo:margin-bottom="0.1cm" fo:line-height="115%"', 'fo:font-family="Arial" fo:font-size="11pt" fo:language="de" fo:country="DE"')
            . $stil('Titel', 'fo:margin-bottom="0.4cm" fo:keep-with-next="always"', 'fo:font-size="16pt" fo:font-weight="bold"') . $stil('Abschnitt', 'fo:margin-top="0.4cm" fo:margin-bottom="0.15cm" fo:keep-with-next="always"', 'fo:font-size="12pt" fo:font-weight="bold"')
            . $stil('Klein', 'fo:margin-bottom="0.05cm"', 'fo:font-size="8pt" fo:color="#5c6e69"') . $stil('Fett', 'fo:margin-top="0.4cm" fo:margin-bottom="0.4cm"', 'fo:font-weight="bold"')
            . '</office:styles><office:automatic-styles><style:page-layout style:name="Seite"><style:page-layout-properties fo:page-width="21cm" fo:page-height="29.7cm" fo:margin-top="2cm" fo:margin-bottom="2cm" fo:margin-left="2cm" fo:margin-right="2cm"/></style:page-layout></office:automatic-styles>'
            . '<office:master-styles><style:master-page style:name="Standard" style:page-layout-name="Seite"/></office:master-styles></office:document-styles>',
            'meta.xml' => $kopf . '<office:document-meta' . self::NS . ' xmlns:dc="http://purl.org/dc/elements/1.1/"><office:meta><dc:title>' . self::x($titel) . '</dc:title></office:meta></office:document-meta>'];
        $eintrag = static fn(string $pfad, string $typ): string => '<manifest:file-entry manifest:full-path="' . $pfad . '" manifest:media-type="' . $typ . '"/>';
        $teile['META-INF/manifest.xml'] = $kopf . '<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2">' . $eintrag('/', 'application/vnd.oasis.opendocument.text') . $eintrag('content.xml', 'text/xml') . $eintrag('styles.xml', 'text/xml') . $eintrag('meta.xml', 'text/xml') . '</manifest:manifest>';
        return self::zwischendatei('', static function (string $datei) use ($teile): string {
            $z = new \ZipArchive();
            if ($z->open($datei, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Die Datei lässt sich nicht schreiben.');
            $z->addFromString('mimetype', 'application/vnd.oasis.opendocument.text');   // steht vorn und ungepackt, so verlangt es das Format
            $z->setCompressionName('mimetype', \ZipArchive::CM_STORE);
            foreach ($teile as $name => $xml) $z->addFromString($name, $xml);
            if (!$z->close()) throw new \RuntimeException('Die Datei lässt sich nicht schreiben.');
            return (string)file_get_contents($datei);
        });
    }

    /**
     * Vorlage lesen: Text aus Inhalt, Kopf- und Fußzeilen, je Absatz eine Zeile.
     * @return array{text:string,tabellen:array<string,int>,doppelt:list<string>,geteilt:list<string>} geteilt = Platzhalter, in denen die Formatierung wechselt
     */
    public static function lesen(string $bytes): array {
        if (strlen($bytes) > self::MAX_DATEI) throw new \InvalidArgumentException('Die Datei ist größer als 7 MB.');
        if (!str_starts_with($bytes, "PK\x03\x04")) throw new \InvalidArgumentException('Das ist keine ODT-Datei. DOC und DOCX bitte zuerst in LibreOffice als ODT speichern.');
        return self::zwischendatei($bytes, static function (string $datei): array {
            $z = new \ZipArchive();
            if ($z->open($datei, \ZipArchive::RDONLY) !== true) throw new \InvalidArgumentException('Die Datei ist beschädigt.');
            try {
                $typ = (string)$z->getFromName('mimetype', 100);
                if (!str_starts_with($typ, 'application/vnd.oasis.opendocument.text')) throw new \InvalidArgumentException('Das ist keine ODT-Datei. DOC und DOCX bitte zuerst in LibreOffice als ODT speichern.');
                $o = ['text' => '', 'tabellen' => [], 'doppelt' => [], 'geteilt' => []];
                foreach (['content.xml', 'styles.xml'] as $name) {
                    $xml = $z->getFromName($name, self::MAX_XML + 1);
                    if (!is_string($xml) || $xml === '') { if ($name === 'content.xml') throw new \InvalidArgumentException('Die Datei ist beschädigt oder mit einem Kennwort geschützt.'); continue; }
                    if (strlen($xml) > self::MAX_XML) throw new \InvalidArgumentException('Die Vorlage ist zu umfangreich.');
                    self::teil($xml, $o);
                }
                return $o;
            } finally { $z->close(); }
        });
    }

    private static function teil(string $xml, array &$o): void {
        $d = new \DOMDocument();
        $alt = libxml_use_internal_errors(true);
        $ok = !preg_match('/<!(DOCTYPE|ENTITY)/i', $xml) && $d->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($alt);
        if (!$ok) throw new \InvalidArgumentException('Der Inhalt der Datei ist nicht lesbar. Eine verschlüsselte Vorlage bitte ohne Kennwort speichern.');
        $p = new \DOMXPath($d);
        $p->registerNamespace('text', self::TEXT);
        $p->registerNamespace('table', self::TABELLE);
        foreach ($p->query('//text:p | //text:h') as $absatz) {
            $zeile = '';
            $stuecke = [];
            foreach ($p->query('.//text() | .//text:s | .//text:tab | .//text:line-break', $absatz) as $k) {
                if (!$p->query('ancestor::*[self::text:p or self::text:h][1]', $k)->item(0)?->isSameNode($absatz)) continue;   // Text eines Rahmens hat eigene Absätze
                $t = $k instanceof \DOMElement ? match ($k->localName) { 's' => str_repeat(' ', max(1, min(100, (int)$k->getAttributeNS(self::TEXT, 'c')))), 'tab' => ' ', default => "\n" } : (string)$k->nodeValue;
                if (!$k instanceof \DOMElement) $stuecke[] = $t;
                $zeile .= $t;
            }
            $o['text'] .= $zeile . "\n";
            preg_match_all('/\$\{[^{}\n]*\}/u', $zeile, $m);
            foreach ($m[0] as $ph) if (!array_filter($stuecke, static fn(string $s): bool => str_contains($s, $ph)) && !in_array($ph, $o['geteilt'], true)) $o['geteilt'][] = $ph;
        }
        foreach ($p->query('//table:table') as $t) {
            $name = $t->getAttributeNS(self::TABELLE, 'name');
            $n = 0;
            foreach ($p->query('table:table-column | table:table-columns/table:table-column | table:table-header-columns/table:table-column', $t) as $s) $n += max(1, min(1000, (int)$s->getAttributeNS(self::TABELLE, 'number-columns-repeated')));
            if (isset($o['tabellen'][$name])) $o['doppelt'][] = $name;
            $o['tabellen'][$name] = $n;
        }
    }

    /** ZipArchive arbeitet nur mit Dateien: kurz ablegen, immer wieder löschen. */
    private static function zwischendatei(string $bytes, callable $f): mixed {
        $datei = Speicher::ordner('tmp') . '/odt-' . bin2hex(random_bytes(12));
        if ($bytes !== '' && file_put_contents($datei, $bytes) !== strlen($bytes)) throw new \RuntimeException('Zwischenablage nicht beschreibbar.');
        try { return $f($datei); } finally { @unlink($datei); }
    }
}
