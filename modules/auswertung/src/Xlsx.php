<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Kleine Excel-Datei (Office Open XML) ohne Zusatzpakete: ein Blatt, Texte und Zahlen, eine ZIP-Datei ohne Kompression. Text bleibt Text, auch mit „=“ am Anfang. */
final class Xlsx {
    /** Formate: Text, Kopf, Euro mit Cent, ganze Zahl, eine Nachkommastelle, fetter Text */
    public const TEXT = 0, KOPF = 1, EURO = 2, GANZ = 3, EINS = 4, FETT = 5;

    /** @param list<list<array{0:string|int|float|null, 1:int}>> $zeilen je Zelle Wert und Format; null = leer @param list<int> $breiten */
    public static function bauen(string $blatt, array $zeilen, array $breiten): string {
        $kopf = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"; $ns = 'http://schemas.openxmlformats.org/'; $x = '';
        foreach ($zeilen as $r => $zellen) {
            $x .= '<row r="' . ($r + 1) . '">';
            foreach ($zellen as $i => [$w, $f]) if ($w !== null) $x .= '<c r="' . chr(65 + $i) . ($r + 1) . '" s="' . $f . '"' . (is_string($w) ? ' t="inlineStr"><is><t xml:space="preserve">' . self::xml($w) . '</t></is></c>' : '><v>' . (is_int($w) ? $w : sprintf('%.6F', $w)) . '</v></c>');
            $x .= '</row>';
        }
        $spalten = implode('', array_map(static fn(int $i, int $b): string => '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $b . '" customWidth="1"/>', array_keys($breiten), $breiten));
        $schrift = static fn(string $dazu): string => '<font>' . $dazu . '<sz val="11"/><name val="Calibri"/><family val="2"/></font>';
        $xf = static fn(int $zahl, int $schrift, int $fuell): string => '<xf numFmtId="' . $zahl . '" fontId="' . $schrift . '" fillId="' . $fuell . '" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>';
        return self::zip([
            '[Content_Types].xml' => $kopf . '<Types xmlns="' . $ns . 'package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels' => $kopf . '<Relationships xmlns="' . $ns . 'package/2006/relationships"><Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $kopf . '<workbook xmlns="' . $ns . 'spreadsheetml/2006/main" xmlns:r="' . $ns . 'officeDocument/2006/relationships"><sheets><sheet name="' . self::xml(mb_substr($blatt, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $kopf . '<Relationships xmlns="' . $ns . 'package/2006/relationships"><Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $ns . 'officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $kopf . '<styleSheet xmlns="' . $ns . 'spreadsheetml/2006/main"><numFmts count="2"><numFmt numFmtId="164" formatCode="#,##0.00\ &quot;€&quot;"/><numFmt numFmtId="165" formatCode="#,##0.0"/></numFmts><fonts count="2">' . $schrift('') . $schrift('<b/>') . '</fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE5F3ED"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="6">'
                . $xf(0, 0, 0) . $xf(0, 1, 2) . $xf(164, 0, 0) . $xf(3, 0, 0) . $xf(165, 0, 0) . $xf(0, 1, 0) . '</cellXfs><cellStyles count="1"><cellStyle name="Standard" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $kopf . '<worksheet xmlns="' . $ns . 'spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><cols>' . $spalten . '</cols><sheetData>' . $x . '</sheetData><pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>',
        ]);
    }
    private static function xml(string $t): string { return htmlspecialchars((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u', ' ', $t), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    /** @param array<string,string> $dateien */
    private static function zip(array $dateien): string {
        $aus = $ende = ''; $t = getdate(Quartal::jetzt()); $zeit = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2); $tag = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        foreach ($dateien as $n => $d) {
            $kern = pack('vvvvvVVVvv', 20, 0x0800, 0, $zeit, $tag, crc32($d), strlen($d), strlen($d), strlen($n), 0);
            $ende .= pack('Vv', 0x02014b50, 20) . $kern . pack('vvvVV', 0, 0, 0, 0, strlen($aus)) . $n; $aus .= pack('V', 0x04034b50) . $kern . $n . $d;
        }
        return $aus . $ende . pack('VvvvvVVv', 0x06054b50, 0, 0, count($dateien), count($dateien), strlen($ende), strlen($aus), 0);
    }
}
