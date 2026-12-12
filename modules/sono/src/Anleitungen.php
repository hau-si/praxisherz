<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Einrichtung am Sonogerät je Hersteller. Die Menüwege stammen aus den Bedienungsanleitungen der Hersteller und sind hier NICHT am Gerät
 * geprüft; je nach Softwarestand heißen Menüpunkte etwas anders. Die einzutragenden Werte sind bei allen Geräten gleich (siehe werte()).
 */
final class Anleitungen {
    public const HINWEIS = 'Die Menünamen können je nach Softwarestand des Geräts abweichen. Die DICOM-Funktion muss am Gerät freigeschaltet sein (bei manchen Herstellern eine kostenpflichtige Option) – im Zweifel hilft der Gerätetechniker; er braucht nur die Werte aus der Tabelle oben.';

    public const HERSTELLER = [
        'samsung' => ['Samsung (HS40, HS50, HS60, HS70, RS80, V-Serie)', [
            'Am Gerät die Taste „Setup“ drücken (bei manchen Modellen „Utility“ → „Setup“), dann den Reiter „Connectivity“ (Verbindungen) und darin „DICOM“ öffnen.',
            'Oben bei „AE Title“ den Namen des Geräts eintragen (siehe Tabelle, z. B. HS40) und bei „Station Name“ dasselbe. „Port No.“ des Geräts bleibt, wie er ist (meist 104).',
            'Netzwerk prüfen: Reiter „Connectivity“ → „TCP/IP“ bzw. „Network“: Das Gerät braucht eine feste Adresse im Praxisnetz (oder DHCP mit fester Zuteilung im Router).',
            'Unter „DICOM“ auf „Add“ (Hinzufügen) tippen. Bei „Services“ den Dienst „Worklist“ wählen. „Alias“: Praxisherz Warteliste; „AE Title“, „IP Address“ und „Port No.“ aus der Zeile „Warteliste“ der Tabelle. Mit „Save“ speichern.',
            'Noch einmal „Add“: Dienst „Storage“. „Alias“: Praxisherz Bilder; Werte aus der Zeile „Bilder“. „Transfer Mode“: „Send As You Go“ (jedes Bild sofort) oder „Batch“ (alles beim Beenden der Untersuchung). „Compression“: JPEG Baseline, wenn angeboten. „Send Cine Loops“ einschalten, wenn Clips übertragen werden sollen.',
            'Für Messwerte (z. B. Echo): noch einmal „Add“: Dienst „Storage SR“ mit denselben Werten wie „Bilder“. Das Gerät schickt die Messungen dann als Messbericht mit.',
            'Jeden Eintrag in der Liste markieren und „Test“ bzw. „Verify“ antippen: Es muss „Success“ bzw. „Normal“ erscheinen. Dann „Close“.',
            'Untersuchung beginnen: Taste „Patient“ → Reiter „Worklist“ → „Search“ (Suchen). Der Patient aus Praxisherz erscheint in der Liste; auswählen und „Apply“.',
            'Bilder kommen mit der Taste, die mit „Store“ belegt ist (Vorgabe: „Freeze“, dann „Store“ bzw. P1). Welche Taste an den DICOM-Speicher schickt, steht unter „Setup“ → „Peripherals“ bzw. „User Defined Key“.',
        ]],
        'siemens' => ['Siemens Healthineers (Acuson Juniper, Redwood, Sequoia, NX2/NX3, X-Serie, P-Serie)', [
            'Am Gerät die Systemeinstellungen öffnen (Taste bzw. Symbol „System Config“ / Zahnrad), dann „Network“ bzw. „DICOM“.',
            'Unter „Local Host“ bzw. „This System“ bei „AE Title“ den Namen des Geräts eintragen (siehe Tabelle). Netzwerkadresse unter „TCP/IP“ fest eintragen.',
            'Unter „Worklist Server“ einen neuen Server anlegen („New“/„Add“): Alias Praxisherz Warteliste, dazu AE Title, IP-Adresse (Host) und Port aus der Zeile „Warteliste“.',
            'Unter „Storage Server“ bzw. „Store“ einen neuen Server anlegen: Werte aus der Zeile „Bilder“. Als Bildformat JPEG (lossy/Baseline) wählen, wenn angeboten; „Store Clips“ einschalten, wenn Clips gewünscht sind.',
            'Für Messwerte: „Structured Report“ bzw. „SR Storage“ für denselben Server einschalten.',
            'Mit „Verify“, „Echo“ oder „Ping“ jeden Eintrag prüfen, dann speichern. Manche Geräte verlangen einen Neustart.',
            'Untersuchung beginnen: Patientenfenster öffnen → „Worklist“ → „Search“/„Query“. Patienten auswählen.',
        ]],
        'ge' => ['GE HealthCare (Logiq, Vivid, Voluson, Versana, Venue)', [
            'Am Gerät „Utility“ (bzw. „Config“ beim Vivid) drücken, dann den Reiter „Connectivity“ öffnen (dafür ist meist die Anmeldung als Administrator „ADM“ nötig).',
            'Reiter „TCP/IP“: „Computer Name“ und „AE Title“ des Geräts eintragen (siehe Tabelle), feste IP-Adresse eintragen. Speichern; das Gerät startet eventuell neu.',
            'Reiter „Device“: mit „Add“ ein Ziel anlegen, Name Praxisherz, IP-Adresse des Praxisherz-Servers.',
            'Reiter „Service“: Ziel „Praxisherz“ wählen, Dienst „Worklist“ hinzufügen („Add“): AE Title und Port aus der Zeile „Warteliste“. Dann Dienst „DICOM Image Storage“ hinzufügen: AE Title und Port aus der Zeile „Bilder“; „Compression“: JPEG; „Allow Multiframe“ bzw. „Allow Clips“ für Clips einschalten. Für Messwerte „Enable Structured Reporting“ bzw. „Allow SR“ einschalten.',
            'Jeden Dienst mit „Verify“ prüfen (grüner Haken bzw. Smiley).',
            'Reiter „Dataflow“: einen Datenfluss wählen oder anlegen (z. B. „Worklist/Local Archive/DICOM Server“), die beiden Dienste hineinlegen und als „Default“ setzen.',
            'Reiter „Button“: der Taste „P1“ den Dienst „DICOM Image Storage“ zuordnen.',
            'Untersuchung beginnen: „Patient“ → „Worklist“ → „Query“.',
        ]],
        'philips' => ['Philips (Affiniti, EPIQ, ClearVue, Compact 5000)', [
            'Am Gerät „Support“ bzw. „Setups“ antippen, dann „System Settings“ → „Network/DICOM“ (bei manchen Ständen „Utilities“ → „Setups“ → „DICOM“).',
            'Unter „This System“ bzw. „DICOM Setup“ den „AE Title“ des Geräts eintragen (siehe Tabelle) und eine feste IP-Adresse einstellen.',
            'Unter „Servers & Roles“ bzw. „Server Configuration“ einen neuen Server anlegen: Name Praxisherz Bilder, IP-Adresse, Port und AE Title aus der Zeile „Bilder“. Einen zweiten Server Praxisherz Warteliste mit den Werten der Zeile „Warteliste“.',
            'Bei „Roles“ zuordnen: „Primary Storage Server“ = Praxisherz Bilder, „Modality Worklist Server“ = Praxisherz Warteliste. Für Messwerte „Structured Report Server“ = Praxisherz Bilder.',
            'Bildformat: „JPEG Lossy“ bzw. „Palette/RGB“ – beides wird angenommen. „Send images after each print/acquire“ für sofortiges Senden.',
            'Mit „Ping“ und „DICOM Verify“ prüfen und speichern.',
            'Untersuchung beginnen: „Patient“ → „Worklist“ → Patienten wählen.',
        ]],
        'canon' => ['Canon / Toshiba (Aplio, Xario)', [
            'Am Gerät das Menü für die Voreinstellungen öffnen („Preset“ bzw. „Maintenance“/„System Setting“), dann „DICOM“. Bei manchen Ständen ist dieser Bereich dem Service vorbehalten.',
            'Unter „Own System“/„Station“ den AE Title des Geräts eintragen (siehe Tabelle).',
            'Unter „Storage“ („Image Storage Server“) einen Server mit den Werten der Zeile „Bilder“ anlegen, unter „MWM“ (Modality Worklist) einen Server mit den Werten der Zeile „Warteliste“.',
            'Für Messwerte „SR“ bzw. „Structured Report“ für den Storage-Server einschalten.',
            'Mit „Echo“/„Verify“ prüfen, speichern, Gerät neu starten, wenn es das verlangt.',
            'Untersuchung beginnen: Patientenanmeldung → „Worklist“ → „Search“.',
        ]],
        'mindray' => ['Mindray (DC-, Resona-, M-, TE-Serie, Consona, Imagyn)', [
            'Am Gerät „Setup“ (F10 bzw. Taste „Setup“) → „Network Preset“ öffnen.',
            'Reiter „Local TCP/IP“: feste IP-Adresse des Geräts. Reiter „DICOM Local“: „AE Title“ des Geräts eintragen (siehe Tabelle), Port bleibt.',
            'Reiter „DICOM Server Setting“: „Device“ Praxisherz, „IP Address“ des Praxisherz-Servers, „Add“.',
            'Reiter „DICOM Service Preset“ → „Storage“: Device Praxisherz, „Service Name“ Bilder, AE Title und Port aus der Zeile „Bilder“, „Compression Mode“: JPEG, „Allow Multiframe“ für Clips, dann „Add“ und als „Default“ setzen. Für Messwerte „SR Storage Option“: „Attach SR When Store Images“.',
            'Reiter „Worklist“: Device Praxisherz, AE Title und Port aus der Zeile „Warteliste“, „Add“, „Default“.',
            'Jeden Dienst mit „Verify“ prüfen, dann „Save“.',
            'Untersuchung beginnen: „Patient“ → „Worklist“ → „Query“. Bilder mit der Taste „Save“ senden (Zuordnung unter „Setup“ → „System Preset“ → „Key Config“: „Send image to DICOM storage“).',
        ]],
        'esaote' => ['Esaote (MyLab)', [
            'Am Gerät „Menu“ → „DICOM Configuration“ öffnen.',
            'Reiter „General“: AE Title des Geräts eintragen (siehe Tabelle); die Netzwerkadresse steht unter „Menu“ → „Network“.',
            'Reiter „Storage Server“: Werte aus der Zeile „Bilder“ eintragen; „Structured Report“ für Messwerte einschalten. Reiter „Worklist“: Werte aus der Zeile „Warteliste“.',
            'Mit „Test“ prüfen und speichern.',
            'Untersuchung beginnen: „Start/End“ → „Worklist“ → „Query“.',
        ]],
        'andere' => ['Anderes Gerät', [
            'Im Einstellungsmenü des Geräts den Bereich „DICOM“ bzw. „Network“/„Connectivity“ suchen.',
            'Dem Gerät einen eigenen Namen („AE Title“) geben – genau den, der hier in Praxisherz beim Gerät eingetragen ist – und eine feste IP-Adresse.',
            'Einen Server für die Warteliste anlegen („Worklist“, „MWL“ oder „Modality Worklist“) mit den Werten der Zeile „Warteliste“.',
            'Einen Server für die Bilder anlegen („Storage“, „Store“ oder „Image Storage“) mit den Werten der Zeile „Bilder“. Bildformat JPEG, wenn wählbar.',
            'Für Messwerte „Structured Report“ („SR“) für denselben Server einschalten, wenn das Gerät es anbietet.',
            'Beide Einträge mit „Verify“, „Echo“ oder „Test“ prüfen.',
        ]],
    ];

    /** Werte, die am Gerät einzutragen sind. @return list<array{0:string,1:string,2:string,3:string}> Zeile, AE Title, IP, Port */
    public static function werte(array $geraet, string $server, array $ports): array {
        return [['Warteliste (Worklist)', (string)$geraet['server_ae'], $server, (string)$ports['warteliste']], ['Bilder und Messwerte (Storage)', (string)$geraet['server_ae'], $server, (string)$ports['bilder']]];
    }

    /** Anleitung als Text (für docs/GERAETE.md und Tests). */
    public static function text(string $hersteller): string {
        [$titel, $schritte] = self::HERSTELLER[$hersteller];
        $o = '## ' . $titel . "\n\n";
        foreach ($schritte as $i => $s) $o .= ($i + 1) . '. ' . $s . "\n";
        return $o;
    }
}
