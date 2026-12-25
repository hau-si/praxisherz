<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Befundbausteine je Untersuchungsart und der daraus zusammengeklickte Befund.
 *
 * Vorlage: Organe mit Textbausteinen. Schreibweise eines Bausteins: „+Text“ = gehört zum Normalbefund (vorgewählt), „!Text“ = auffällig
 * (erscheint in der Beurteilung), sonst neutral. Die mitgelieferten Vorlagen sind Vorschläge; die Praxis ändert sie unter „Bausteine“.
 * Befund (verschlüsselt an der Untersuchung): ['organe' => [id => ['c' => [Texte], 't' => freier Text]], 'werte' => [Schlüssel => ['w' => Text, 'g' => vom Gerät]],
 * 'beurteilung' => Text, 'hand' => Beurteilung von Hand geändert, 'dx_aus' => [abgewählte ICD-Codes], 'procedere' => Text,
 * 'schall' => gut|eingeschraenkt, 'leistung' => ['art' => ''|kasse|privat, 'seite' => re|li, 'text' => Leistungsziffern],
 * 'herde' => Knoten, Zysten usw. mit Maßen (Herde.php), 'lk' => Lymphknoten zu Schilddrüsenknoten (''|unauff|auff)].
 *
 * Diagnose an einem Baustein: „!Konkremente | K80.20 | Cholezystolithiasis | dauer“ (ICD-Code, Klartext, „dauer“ oder „akut“). Ist der Baustein
 * gewählt, steht die Diagnose im Befund (abwählbar) und geht als gesicherte Diagnose an T2med.
 */
final class Bausteine {
    public const ARTEN = ['abdomen' => 'Abdomen', 'urogenital' => 'Urogenital', 'carotis' => 'Carotis-Duplex', 'echo' => 'Echokardiographie', 'venen' => 'Beinvenen', 'schilddruese' => 'Schilddrüse', 'thorax' => 'Thoraxsonographie', 'aorta' => 'Aortenscreening', 'frei' => 'Freier Befund'];
    /** Symbol je Untersuchungsart (Tabelle der Basis; eine ältere Basis ohne diese Zeichen zeigt nur den Namen). */
    public const SYMBOLE = ['abdomen' => 'sono-abdomen', 'urogenital' => 'sono-urogenital', 'carotis' => 'sono-carotis', 'echo' => 'sono-echo', 'venen' => 'sono-venen', 'schilddruese' => 'sono-schilddruese', 'thorax' => 'sono-thorax', 'aorta' => 'sono-aorta', 'frei' => 'bearbeiten'];
    /** Schallbedingungen: bei jeder Untersuchung, unabhängig von den Bausteinen der Praxis; „gut“ ist vorgewählt. */
    public const SCHALL = ['gut' => 'gut', 'eingeschraenkt' => 'eingeschränkt beurteilbar'];
    /** Leistung: Abrechnungsart und Seite (nur wenn die Vorbelegung den Platzhalter {seite} enthält). */
    public const LEISTUNG_ARTEN = ['kasse' => 'Kasse', 'privat' => 'Privat'];
    public const SEITEN = ['re' => 're', 'li' => 'li'];
    public const LEISTUNG_MAX = 600;
    /** Kürzel der Freitextzeile für die Leistung in T2med (Angabe der Praxis: „Leistung“); leer gespeichert = Zeile im Sono-Eintrag. */
    public const LEISTUNG_KUERZEL = 'Leistung';
    /** Vorbelegte Leistungsziffern je Untersuchungsart (Angaben der Praxis vom 07.12.2026; je Art unter „Bausteine“ änderbar). */
    private const LEISTUNG = [
        'abdomen' => ['kasse' => '33042', 'privat' => '410 ( Organ: Aorta ), 420 ( Anzahl: 3 ) ( Faktor: 3,5 ) ( Organ: Leber, Gallenblase, Milz, Niere rechts, Niere links, Harnblase ) ( Freier Text: erhöhter Zeitaufwand bei 6 Organen ), 401 ( Freier Text: Aorta, V. porta ), 404 ( Freier Text: V. porta )'],
        // Urogenital und Thorax: von der Sitzung nachgeschlagen (EBM 33043 bzw. 33040; GOÄ 410 für das erste, 420 je weiteres Organ, höchstens dreimal), nicht von der Praxis genannt
        'urogenital' => ['kasse' => '33043', 'privat' => '410 ( Organ: Niere rechts ), 420 ( Anzahl: 2 ) ( Organ: Niere links, Harnblase )'],
        'thorax' => ['kasse' => '33040', 'privat' => '410 ( Organ: Pleura rechts ), 420 ( Anzahl: 3 ) ( Organ: Pleura links, Lunge rechts, Lunge links )'],
        'echo' => ['kasse' => '', 'privat' => '424, 404, 406, 410 ( Organ: Aorta ascendens ), 420 ( Anzahl: 2 ) ( Organ: Vena cava, Pleura links )'],
        'carotis' => ['kasse' => '', 'privat' => '410 ( Organ: Art. Carotis re. ), 420 ( Anzahl: 3 ) ( Organ: Art. Carotis li., Art. vertebralis re, Art. vertebralis li ), 645 ( Faktor: 2,5 ) ( Freier Text: Zusätzliche Frequenzspektrumanalyse )'],
        'schilddruese' => ['kasse' => '33012', 'privat' => '417, 401, 404, 420 ( Anzahl: 2 ) ( Organ: Erste Nebenschilddrüse, Zweite Nebenschilddrüse )'],
        'venen' => ['kasse' => '', 'privat' => '410 ( Organ: Leistenregion {seite} ), 420 ( Anzahl: 3 ) ( Organ: Oberschenkelregion {seite}, Knieregion {seite}, Unterschenkel und Fußbereich {seite} ), 401, 404'],
        'aorta' => ['kasse' => '01747, 01748', 'privat' => ''],   // 01747 = Beratung zum Screening
    ];
    public const MAX_ORGANE = 30;
    /** Abschnitt nur für ein Geschlecht (Angabe aus T2med bzw. GDT an der Untersuchung): '' = für alle. Ist das Geschlecht unbekannt, steht der Abschnitt da, aber ohne Vorwahl. */
    public const NUR = ['' => 'für alle', 'm' => 'nur männlich', 'w' => 'nur weiblich'];
    public const MAX_BAUSTEINE = 30;

    /** Abschnitt Darm im Abdomen; Datenbankfassung 10 ergänzt ihn auch in eigenen Bausteinen der Praxis. */
    public const DARM = ['id' => 'darm', 'name' => 'Darm', 'bausteine' => ['+keine Wandverdickung, soweit einsehbar', 'eingeschränkt einsehbar (Darmgas)', '!Wandverdickung | R93.3 | Wandverdickung des Darms | akut',
        '!Divertikel | K57.30 | Divertikulose des Dickdarms | dauer', '!Divertikulitis | K57.32 | Divertikulitis des Dickdarms | akut', '!Appendix verdickt | R93.3 | Verdickte Appendix | akut',
        '!dilatierte Schlingen | R93.3 | Dilatierte Darmschlingen | akut', '!Pendelperistaltik', '!Koprostase | K59.09 | Obstipation | akut', '!vergrößerte mesenteriale Lymphknoten', '!Raumforderung | R93.3 | Unklare Raumforderung des Darms | akut']];

    /** Symbol eines Abschnitts (Wortanfang im Namen => Symbol der Basis) für die Organauswahl am Befund. */
    private const ORGAN_SYMBOLE = ['leber' => 'leber', 'gallenblase' => 'gallenblase', 'gallenw' => 'gallenwege', 'pankreas' => 'pankreas', 'bauchspeichel' => 'pankreas', 'milz' => 'milz', 'niere' => 'niere', 'aorta' => 'sono-aorta',
        'darm' => 'darm', 'appendix' => 'darm', 'magen' => 'magen', 'harnblase' => 'harnblase', 'restharn' => 'harnblase', 'prostata' => 'prostata', 'uterus' => 'uterus', 'freie flüssigkeit' => 'tropfen', 'lunge' => 'lunge'];

    /** Symbol zum Namen eines Abschnitts, '' = keines. */
    public static function organSymbol(string $name): string {
        foreach (self::ORGAN_SYMBOLE as $wort => $symbol) if (preg_match('/(?<!\\pL)' . $wort . '/iu', $name)) return $symbol;
        return '';
    }

    private const VORGABE = [
        'abdomen' => ['titel' => 'Sonographie Abdomen', 'normal' => 'Unauffälliger sonographischer Befund des Abdomens.',
            'werte' => ['leber_mcl', 'pfortader', 'dhc', 'milz_l', 'niere_re_l', 'niere_li_l', 'aorta_d'],
            'organe' => [
                ['Leber', ['+normal groß', '+glatt begrenzt', '+homogenes Parenchym', '!vergrößert | R16.0 | Hepatomegalie | akut', '!Steatose I° | K76.0 | Fettleber | dauer', '!Steatose II° | K76.0 | Fettleber | dauer', '!Steatose III° | K76.0 | Fettleber | dauer', '!Zyste | K76.8 | Leberzyste | dauer', '!Hämangiom | D18.03 | Hämangiom der Leber | dauer', '!Raumforderung | R93.2 | Unklare Raumforderung der Leber | akut', '!höckrige Oberfläche']],
                ['Gallenblase', ['+unauffällig', '!Konkremente | K80.20 | Cholezystolithiasis | dauer', '!Wand verdickt | R93.2 | Wandverdickung der Gallenblase | akut', '!Polyp | K82.8 | Gallenblasenpolyp | dauer', 'Z. n. Cholezystektomie', 'nicht nüchtern, kontrahiert']],
                ['Gallenwege', ['+nicht erweitert', '!DHC erweitert | K83.8 | Erweiterung der Gallenwege | akut', '!intrahepatisch erweitert | K83.8 | Erweiterung der Gallenwege | akut']],
                ['Pankreas', ['+unauffällig, soweit einsehbar', 'teilweise einsehbar', 'nicht einsehbar (Darmgas)', '!lipomatös | K86.8 | Pankreaslipomatose | dauer', '!Raumforderung | R93.3 | Unklare Raumforderung des Pankreas | akut', '!Gang erweitert | K86.8 | Erweiterung des Pankreasgangs | akut']],
                ['Milz', ['+normal groß, homogen', '!vergrößert | R16.1 | Splenomegalie | akut', '!Nebenmilz | Q89.0 | Nebenmilz | dauer']],
                ['Niere rechts', ['+normal groß, Parenchym regelrecht, kein Stau', '!Zyste | N28.1 | Nierenzyste | dauer', '!Konkrement | N20.0 | Nierenstein | akut', '!Harnstau I° | N13.3 | Harnstauungsniere | akut', '!Harnstau II° | N13.3 | Harnstauungsniere | akut', '!Parenchym verschmälert | R93.4 | Parenchymverschmälerung der Niere | akut', '!Raumforderung | R93.4 | Unklare Raumforderung der Niere | akut']],
                ['Niere links', ['+normal groß, Parenchym regelrecht, kein Stau', '!Zyste | N28.1 | Nierenzyste | dauer', '!Konkrement | N20.0 | Nierenstein | akut', '!Harnstau I° | N13.3 | Harnstauungsniere | akut', '!Harnstau II° | N13.3 | Harnstauungsniere | akut', '!Parenchym verschmälert | R93.4 | Parenchymverschmälerung der Niere | akut', '!Raumforderung | R93.4 | Unklare Raumforderung der Niere | akut']],
                ['Aorta', ['+normal weit', '!Wandverkalkungen | I70.0 | Atherosklerose der Aorta | dauer', '!Ektasie', '!Aneurysma | I71.4 | Aneurysma der Aorta abdominalis | dauer', 'nicht einsehbar']],
// Darm (Wunsch des Nutzers, 23.12.2026); die Harnblase behält ihre frühere Kennung o9
                self::DARM,
                ['id' => 'o9', 'name' => 'Harnblase', 'bausteine' => ['+unauffällig', 'gering gefüllt', '!Wand verdickt | R93.4 | Wandverdickung der Harnblase | akut', '!Raumforderung | R93.4 | Unklare Raumforderung der Harnblase | akut']],
                // feste Kennungen: Befunde von früher (Abschnitte o1–o10 nach der Reihenfolge) bleiben zugeordnet
                ['id' => 'prostata', 'name' => 'Prostata', 'nur' => 'm', 'bausteine' => ['+normal groß, glatt begrenzt', '!vergrößert | N40 | Prostatahyperplasie | dauer', '!inhomogen', '!Verkalkungen', 'nicht einsehbar']],
                ['id' => 'uterus', 'name' => 'Uterus', 'nur' => 'w', 'bausteine' => ['+unauffällig, soweit einsehbar', '!Myom | D25.9 | Leiomyom des Uterus | dauer', '!vergrößert', '!Endometrium verdickt', 'Z. n. Hysterektomie', 'nicht einsehbar']],
                ['id' => 'o10', 'name' => 'Freie Flüssigkeit', 'bausteine' => ['+keine', '!gering im Douglas', '!perihepatisch | R18 | Aszites | akut', '!Aszites | R18 | Aszites | akut']],
            ]],
        'urogenital' => ['titel' => 'Sonographie Nieren und ableitende Harnwege', 'normal' => 'Unauffälliger sonographischer Befund der Nieren und der Harnblase.',
            'werte' => ['niere_re_l', 'niere_li_l', 'parenchym_re', 'parenchym_li', 'blase_vol', 'restharn', 'prostata_vol'],
            'organe' => [
                ['Niere rechts', ['+normal groß', '+Parenchym regelrecht', '+kein Stau', '+kein Konkrement', '!Zyste | N28.1 | Nierenzyste | dauer', '!Konkrement | N20.0 | Nierenstein | akut', '!Harnstau I° | N13.3 | Harnstauungsniere | akut', '!Harnstau II° | N13.3 | Harnstauungsniere | akut', '!Harnstau III° | N13.3 | Harnstauungsniere | akut', '!Parenchym verschmälert | R93.4 | Parenchymverschmälerung der Niere | akut', '!Raumforderung | R93.4 | Unklare Raumforderung der Niere | akut']],
                ['Niere links', ['+normal groß', '+Parenchym regelrecht', '+kein Stau', '+kein Konkrement', '!Zyste | N28.1 | Nierenzyste | dauer', '!Konkrement | N20.0 | Nierenstein | akut', '!Harnstau I° | N13.3 | Harnstauungsniere | akut', '!Harnstau II° | N13.3 | Harnstauungsniere | akut', '!Harnstau III° | N13.3 | Harnstauungsniere | akut', '!Parenchym verschmälert | R93.4 | Parenchymverschmälerung der Niere | akut', '!Raumforderung | R93.4 | Unklare Raumforderung der Niere | akut']],
                ['Harnblase', ['+gut gefüllt, glatt begrenzt', 'gering gefüllt', '!Wand verdickt | R93.4 | Wandverdickung der Harnblase | akut', '!Trabekulierung | N32.8 | Balkenblase | dauer', '!Konkrement | N21.0 | Harnblasenstein | akut', '!Raumforderung | R93.4 | Unklare Raumforderung der Harnblase | akut']],
                ['Restharn', ['+kein relevanter Restharn', '!Restharn']],
                ['Prostata', ['nicht beurteilt', 'normal groß', '!vergrößert | N40 | Prostatahyperplasie | dauer', '!inhomogen']],
            ]],
        'carotis' => ['titel' => 'Duplexsonographie der hirnversorgenden Arterien', 'normal' => 'Unauffälliger duplexsonographischer Befund der extrakraniellen hirnversorgenden Arterien.',
            'werte' => ['imt_re', 'imt_li', 'acc_re_vmax', 'aci_re_vmax', 'aci_re_edv', 'stenose_re', 'acc_li_vmax', 'aci_li_vmax', 'aci_li_edv', 'stenose_li'],
            'organe' => [
                ['A. carotis communis rechts', ['+glatte Wand', '+regelrechtes Flussprofil', '!Intima-Media verdickt', '!Plaque | I70.8 | Atherosklerose der A. carotis | dauer', '!Stenose | I65.2 | Stenose der A. carotis | dauer']],
                ['A. carotis interna rechts', ['+frei durchgängig, regelrechtes Flussprofil', '!Plaque ohne Stenose | I70.8 | Atherosklerose der A. carotis | dauer', '!Stenose geringgradig | I65.2 | Stenose der A. carotis | dauer', '!Stenose mittelgradig | I65.2 | Stenose der A. carotis | dauer', '!Stenose hochgradig | I65.2 | Stenose der A. carotis | dauer', '!Verschluss | I65.2 | Verschluss der A. carotis | dauer']],
                ['A. carotis externa rechts', ['+unauffällig', '!Plaque | I70.8 | Atherosklerose der A. carotis | dauer', '!Stenose | I65.2 | Stenose der A. carotis | dauer']],
                ['A. vertebralis rechts', ['+orthograder Fluss', '!hypoplastisch', '!retrograder Fluss', 'nicht darstellbar']],
                ['A. carotis communis links', ['+glatte Wand', '+regelrechtes Flussprofil', '!Intima-Media verdickt', '!Plaque | I70.8 | Atherosklerose der A. carotis | dauer', '!Stenose | I65.2 | Stenose der A. carotis | dauer']],
                ['A. carotis interna links', ['+frei durchgängig, regelrechtes Flussprofil', '!Plaque ohne Stenose | I70.8 | Atherosklerose der A. carotis | dauer', '!Stenose geringgradig | I65.2 | Stenose der A. carotis | dauer', '!Stenose mittelgradig | I65.2 | Stenose der A. carotis | dauer', '!Stenose hochgradig | I65.2 | Stenose der A. carotis | dauer', '!Verschluss | I65.2 | Verschluss der A. carotis | dauer']],
                ['A. carotis externa links', ['+unauffällig', '!Plaque | I70.8 | Atherosklerose der A. carotis | dauer', '!Stenose | I65.2 | Stenose der A. carotis | dauer']],
                ['A. vertebralis links', ['+orthograder Fluss', '!hypoplastisch', '!retrograder Fluss', 'nicht darstellbar']],
            ]],
        'echo' => ['titel' => 'Transthorakale Echokardiographie', 'normal' => 'Normal großer linker Ventrikel mit guter systolischer Funktion. Keine relevanten Klappenvitien.',
            'werte' => ['lvedd', 'lvesd', 'ivsd', 'lvpwd', 'ef', 'la', 'ao_wurzel', 'ao_asc', 'rvedd', 'tapse', 'e_a', 'e_e', 'spap', 'av_vmax', 'av_pmean', 'vci'],
            'organe' => [
                ['Linker Ventrikel', ['+normal groß', '+normale Wanddicken', '+gute systolische Funktion', '+keine regionalen Wandbewegungsstörungen', '!dilatiert | I51.7 | Kardiomegalie | dauer', '!konzentrische Hypertrophie | I51.7 | Linksventrikuläre Hypertrophie | dauer',
                    '!Funktion leichtgradig eingeschränkt', '!Funktion mittelgradig eingeschränkt | I50.19 | Linksherzinsuffizienz | dauer', '!Funktion hochgradig eingeschränkt | I50.19 | Linksherzinsuffizienz | dauer', '!regionale Wandbewegungsstörung']],
                ['Diastolische Funktion', ['+unauffällig', '!Relaxationsstörung', '!pseudonormales Füllungsmuster', '!restriktives Füllungsmuster', 'nicht beurteilbar']],
                ['Linker Vorhof', ['+normal groß', '!leichtgradig dilatiert | I51.7 | Dilatation des linken Vorhofs | dauer', '!deutlich dilatiert | I51.7 | Dilatation des linken Vorhofs | dauer']],
                ['Rechter Ventrikel und Vorhof', ['+normal groß, gute Funktion', '!RV dilatiert | I51.7 | Dilatation des rechten Ventrikels | dauer', '!RV-Funktion eingeschränkt', '!RA dilatiert | I51.7 | Dilatation des rechten Vorhofs | dauer']],
                ['Aortenklappe', ['+trikuspid, zart, gut öffnend', '!sklerosiert | I35.8 | Aortenklappensklerose | dauer', '!Stenose leichtgradig | I35.0 | Aortenklappenstenose | dauer', '!Stenose mittelgradig | I35.0 | Aortenklappenstenose | dauer', '!Stenose hochgradig | I35.0 | Aortenklappenstenose | dauer', '!Insuffizienz I° | I35.1 | Aortenklappeninsuffizienz | dauer', '!Insuffizienz II° | I35.1 | Aortenklappeninsuffizienz | dauer', '!Insuffizienz III° | I35.1 | Aortenklappeninsuffizienz | dauer']],
                ['Mitralklappe', ['+zart, gut öffnend', '!Insuffizienz I° | I34.0 | Mitralklappeninsuffizienz | dauer', '!Insuffizienz II° | I34.0 | Mitralklappeninsuffizienz | dauer', '!Insuffizienz III° | I34.0 | Mitralklappeninsuffizienz | dauer', '!Stenose | I34.2 | Mitralklappenstenose | dauer', '!Prolaps | I34.1 | Mitralklappenprolaps | dauer', '!Ringverkalkung']],
                ['Trikuspidalklappe', ['+unauffällig', 'physiologische Insuffizienz', '!Insuffizienz I° | I36.1 | Trikuspidalklappeninsuffizienz | dauer', '!Insuffizienz II° | I36.1 | Trikuspidalklappeninsuffizienz | dauer', '!Insuffizienz III° | I36.1 | Trikuspidalklappeninsuffizienz | dauer']],
                ['Pulmonalklappe', ['+unauffällig', '!Insuffizienz | I37.1 | Pulmonalklappeninsuffizienz | dauer', 'nicht einsehbar']],
                ['Aorta', ['+Wurzel und Aorta ascendens normal weit', '!Wurzel ektatisch', '!Aorta ascendens ektatisch']],
                ['Perikard', ['+kein Erguss', '!schmaler Erguss | I31.3 | Perikarderguss | akut', '!Erguss | I31.3 | Perikarderguss | akut']],
                ['V. cava inferior', ['+normal weit, atemvariabel', '!gestaut', 'nicht einsehbar']],
            ]],
        'venen' => ['titel' => 'Kompressions- und Duplexsonographie der Beinvenen', 'normal' => 'Kein Hinweis auf eine tiefe Beinvenenthrombose.',
            'werte' => ['vsm_re', 'vsm_li'],
            'organe' => [
                ['Tiefe Venen rechts', ['+V. femoralis communis, V. femoralis und V. poplitea frei komprimierbar', '+Unterschenkelvenen frei', 'nicht untersucht', '!Thrombose V. femoralis | I80.1 | Thrombose der V. femoralis | akut', '!Thrombose V. poplitea | I80.28 | Thrombose der V. poplitea | akut',
                    '!Thrombose Unterschenkelvenen | I80.28 | Thrombose der Unterschenkelvenen | akut', '!Muskelvenenthrombose | I80.28 | Muskelvenenthrombose | akut', '!postthrombotische Veränderungen | I87.00 | Postthrombotisches Syndrom | dauer']],
                ['Oberflächliche Venen rechts', ['+Crosse suffizient', '+keine Thrombophlebitis', 'nicht untersucht', '!Crosseninsuffizienz | I83.9 | Varikose der Beinvenen | dauer', '!Stammvarikose V. saphena magna | I83.9 | Stammvarikose der V. saphena magna | dauer', '!Stammvarikose V. saphena parva | I83.9 | Stammvarikose der V. saphena parva | dauer', '!Thrombophlebitis | I80.0 | Thrombophlebitis der oberflächlichen Beinvenen | akut']],
                ['Tiefe Venen links', ['+V. femoralis communis, V. femoralis und V. poplitea frei komprimierbar', '+Unterschenkelvenen frei', 'nicht untersucht', '!Thrombose V. femoralis | I80.1 | Thrombose der V. femoralis | akut', '!Thrombose V. poplitea | I80.28 | Thrombose der V. poplitea | akut',
                    '!Thrombose Unterschenkelvenen | I80.28 | Thrombose der Unterschenkelvenen | akut', '!Muskelvenenthrombose | I80.28 | Muskelvenenthrombose | akut', '!postthrombotische Veränderungen | I87.00 | Postthrombotisches Syndrom | dauer']],
                ['Oberflächliche Venen links', ['+Crosse suffizient', '+keine Thrombophlebitis', 'nicht untersucht', '!Crosseninsuffizienz | I83.9 | Varikose der Beinvenen | dauer', '!Stammvarikose V. saphena magna | I83.9 | Stammvarikose der V. saphena magna | dauer', '!Stammvarikose V. saphena parva | I83.9 | Stammvarikose der V. saphena parva | dauer', '!Thrombophlebitis | I80.0 | Thrombophlebitis der oberflächlichen Beinvenen | akut']],
                ['Sonstiges', ['!Baker-Zyste | M71.2 | Baker-Zyste | akut', '!Hämatom', '!Lymphödem']],
            ]],
        'schilddruese' => ['titel' => 'Sonographie der Schilddrüse', 'normal' => 'Unauffälliger sonographischer Befund der Schilddrüse.',
            'werte' => ['sd_re_vol', 'sd_li_vol', 'sd_vol', 'sd_isthmus'],
            'organe' => [
                ['Rechter Lappen', ['+normal groß', '+homogenes, echonormales Parenchym', '+kein Knoten', '!vergrößert | E04.0 | Struma diffusa | dauer', '!verkleinert', '!echoarm', '!inhomogen', '!Knoten echoarm | E04.1 | Schilddrüsenknoten | dauer', '!Knoten echogleich | E04.1 | Schilddrüsenknoten | dauer', '!Knoten echoreich | E04.1 | Schilddrüsenknoten | dauer',
                    '!Zyste | E04.1 | Schilddrüsenzyste | dauer', '!Verkalkung', '!Mikrokalk', 'Z. n. Resektion']],
                ['Linker Lappen', ['+normal groß', '+homogenes, echonormales Parenchym', '+kein Knoten', '!vergrößert | E04.0 | Struma diffusa | dauer', '!verkleinert', '!echoarm', '!inhomogen', '!Knoten echoarm | E04.1 | Schilddrüsenknoten | dauer', '!Knoten echogleich | E04.1 | Schilddrüsenknoten | dauer', '!Knoten echoreich | E04.1 | Schilddrüsenknoten | dauer',
                    '!Zyste | E04.1 | Schilddrüsenzyste | dauer', '!Verkalkung', '!Mikrokalk', 'Z. n. Resektion']],
                ['Isthmus', ['+nicht verdickt', '!verdickt', '!Knoten | E04.1 | Schilddrüsenknoten | dauer']],
                ['Durchblutung', ['+regelrecht', '!vermehrt', '!vermindert', 'nicht beurteilt']],
                ['Lage', ['+orthotop', '!retrosternaler Anteil', '!Trachea verlagert']],
                ['Halslymphknoten', ['+keine vergrößerten Lymphknoten', '!vergrößert rechts | R59.0 | Lymphknotenvergrößerung am Hals | akut', '!vergrößert links | R59.0 | Lymphknotenvergrößerung am Hals | akut', 'nicht beurteilt']],
                ['Nebenschilddrüsen', ['+nicht abgrenzbar', '!Raumforderung dorsal der Schilddrüse']],
            ]],
        'thorax' => ['titel' => 'Thoraxsonographie', 'normal' => 'Unauffälliger sonographischer Befund von Pleura und pleuranaher Lunge beidseits. Kein Pleuraerguss.',
            'werte' => ['erguss_re', 'erguss_li', 'erguss_re_vol', 'erguss_li_vol'],
            'organe' => [
                ['Pleura rechts', ['+glatte Pleuralinie', '+Lungengleiten vorhanden', '!Pleuralinie verdickt', '!Pleuralinie unregelmäßig, fragmentiert', '!Lungengleiten aufgehoben', '!Lungenpunkt nachweisbar | J93.9 | Pneumothorax | akut',
                    '!Pleuraschwiele | J94.1 | Pleuraschwiele | dauer', '!Pleuraplaques | J92.9 | Pleuraplaques | dauer', '!Raumforderung der Pleura | R91 | Unklare Raumforderung der Pleura | akut', 'eingeschränkt einsehbar']],
                ['Pleuraraum rechts', ['+kein Erguss', '!schmaler Randwinkelerguss | J90 | Pleuraerguss | akut', '!Erguss, echofrei | J90 | Pleuraerguss | akut', '!Erguss, septiert | J90 | Pleuraerguss | akut', '!Erguss, echogen | J90 | Pleuraerguss | akut', 'Z. n. Punktion']],
                ['Lunge rechts', ['+A-Linien, keine vermehrten B-Linien', '+keine Konsolidierung', '!vereinzelte B-Linien basal', '!multiple B-Linien (interstitielles Syndrom)', '!Konsolidierung mit Aerobronchogramm | J18.9 | Pneumonie | akut',
                    '!subpleurale Konsolidierung', '!Kompressionsatelektase | J98.1 | Atelektase | akut', '!Raumforderung, pleuraständig | R91 | Unklare Raumforderung der Lunge | akut']],
                ['Pleura links', ['+glatte Pleuralinie', '+Lungengleiten vorhanden', '!Pleuralinie verdickt', '!Pleuralinie unregelmäßig, fragmentiert', '!Lungengleiten aufgehoben', '!Lungenpunkt nachweisbar | J93.9 | Pneumothorax | akut',
                    '!Pleuraschwiele | J94.1 | Pleuraschwiele | dauer', '!Pleuraplaques | J92.9 | Pleuraplaques | dauer', '!Raumforderung der Pleura | R91 | Unklare Raumforderung der Pleura | akut', 'eingeschränkt einsehbar']],
                ['Pleuraraum links', ['+kein Erguss', '!schmaler Randwinkelerguss | J90 | Pleuraerguss | akut', '!Erguss, echofrei | J90 | Pleuraerguss | akut', '!Erguss, septiert | J90 | Pleuraerguss | akut', '!Erguss, echogen | J90 | Pleuraerguss | akut', 'Z. n. Punktion']],
                ['Lunge links', ['+A-Linien, keine vermehrten B-Linien', '+keine Konsolidierung', '!vereinzelte B-Linien basal', '!multiple B-Linien (interstitielles Syndrom)', '!Konsolidierung mit Aerobronchogramm | J18.9 | Pneumonie | akut',
                    '!subpleurale Konsolidierung', '!Kompressionsatelektase | J98.1 | Atelektase | akut', '!Raumforderung, pleuraständig | R91 | Unklare Raumforderung der Lunge | akut']],
                ['Zwerchfell', ['+beidseits gut atemverschieblich', '!rechts eingeschränkt beweglich', '!links eingeschränkt beweglich', '!Hochstand rechts | J98.6 | Zwerchfellhochstand | akut', '!Hochstand links | J98.6 | Zwerchfellhochstand | akut', '!paradoxe Bewegung | J98.6 | Zwerchfellparese | akut']],
                ['Thoraxwand', ['+unauffällig', '!Rippenfraktur (Kortikalisstufe) | S22.32 | Rippenfraktur | akut', '!Hämatom', '!Raumforderung | R22.2 | Unklare Raumforderung der Thoraxwand | akut', '!vergrößerter Lymphknoten | R59.0 | Lymphknotenvergrößerung | akut']],
                ['Herzbeutel (orientierend)', ['nicht beurteilt', 'kein Perikarderguss', '!Perikarderguss | I31.3 | Perikarderguss | akut']],
            ]],
        'aorta' => ['titel' => 'Ultraschallscreening auf Bauchaortenaneurysmen', 'normal' => 'Kein Hinweis auf ein Bauchaortenaneurysma.',
            'werte' => ['aorta_d'],
            'organe' => [
                ['id' => 'anam', 'name' => 'Anamnese', 'bausteine' => ['+Aufklärungsgespräch Aortenscreening erfolgt. Pat. stimmt Untersuchung zu']],
                ['id' => 'o1', 'name' => 'Aorta abdominalis infrarenal', 'bausteine' => ['+normal weit', '+glatte Wand', '!Wandverkalkungen | I70.0 | Atherosklerose der Aorta | dauer', '!Ektasie (25 bis 29 mm)', '!Aneurysma (ab 30 mm) | I71.4 | Aneurysma der Aorta abdominalis | dauer', '!wandständiger Thrombus | I74.0 | Thrombose der Aorta abdominalis | akut', 'nicht einsehbar']],
                ['id' => 'o2', 'name' => 'Aorta abdominalis suprarenal', 'bausteine' => ['+normal weit', '!Ektasie', '!Aneurysma | I71.4 | Aneurysma der Aorta abdominalis | dauer', 'nicht einsehbar']],
                ['id' => 'o3', 'name' => 'Beckenarterien', 'bausteine' => ['+Bifurkation und Aa. iliacae communes unauffällig', '!Aneurysma A. iliaca | I72.3 | Aneurysma der A. iliaca | dauer', 'nicht einsehbar']],
            ]],
        'frei' => ['titel' => 'Sonographie', 'normal' => '', 'werte' => [], 'organe' => [['Befund', []]]],
    ];

    /** Welcher Messwert zu welchem Abschnitt gehört (nach dem Namen des Abschnitts); was nirgends passt, steht am Ende der Übersicht. */
    private const WERT_ORGAN = [
        'leber_mcl' => '/^leber/iu', 'pfortader' => '/^leber|pfortader/iu', 'dhc' => '/gallenwege|dhc/iu', 'gb_wand' => '/gallenblase/iu', 'milz_l' => '/milz/iu', 'milz_d' => '/milz/iu', 'aorta_d' => '/^aorta/iu',
        'niere_re_l' => '/niere.*recht|rechte niere/iu', 'parenchym_re' => '/niere.*recht|rechte niere/iu', 'niere_li_l' => '/niere.*link|linke niere/iu', 'parenchym_li' => '/niere.*link|linke niere/iu',
        'blase_vol' => '/harnblase/iu', 'restharn' => '/restharn/iu', 'prostata_vol' => '/prostata/iu',
        'imt_re' => '/communis.*recht/iu', 'acc_re_vmax' => '/communis.*recht/iu', 'aci_re_vmax' => '/interna.*recht/iu', 'aci_re_edv' => '/interna.*recht/iu', 'stenose_re' => '/interna.*recht/iu',
        'imt_li' => '/communis.*link/iu', 'acc_li_vmax' => '/communis.*link/iu', 'aci_li_vmax' => '/interna.*link/iu', 'aci_li_edv' => '/interna.*link/iu', 'stenose_li' => '/interna.*link/iu',
        'lvedd' => '/linker ventrikel/iu', 'lvesd' => '/linker ventrikel/iu', 'ivsd' => '/linker ventrikel/iu', 'lvpwd' => '/linker ventrikel/iu', 'ef' => '/linker ventrikel/iu', 'fs' => '/linker ventrikel/iu',
        'la' => '/linker vorhof/iu', 'lavi' => '/linker vorhof/iu', 'ao_wurzel' => '/^aorta/iu', 'ao_asc' => '/^aorta/iu', 'rvedd' => '/rechter ventrikel/iu', 'tapse' => '/rechter ventrikel/iu', 'spap' => '/rechter ventrikel/iu',
        'e_a' => '/diastol/iu', 'e_e' => '/diastol/iu', 'av_vmax' => '/aortenklappe/iu', 'av_pmean' => '/aortenklappe/iu', 'av_koef' => '/aortenklappe/iu', 'vci' => '/cava/iu',
        'vsm_re' => '/oberfl.*recht/iu', 'vsm_li' => '/oberfl.*link/iu', 'sd_re_vol' => '/rechter lappen/iu', 'sd_li_vol' => '/linker lappen/iu', 'sd_isthmus' => '/isthmus/iu',
        'erguss_re' => '/pleuraraum.*recht/iu', 'erguss_re_vol' => '/pleuraraum.*recht/iu', 'erguss_li' => '/pleuraraum.*link/iu', 'erguss_li_vol' => '/pleuraraum.*link/iu',
    ];

    /** Messwerte der Untersuchung auf die Abschnitte verteilt: Kennung des Abschnitts → Schlüssel; '' = ohne passenden Abschnitt. */
    public static function werteJeOrgan(array $vorlage, array $befund): array {
        $alle = $vorlage['werte'];
        foreach (array_keys($befund['werte'] ?? []) as $k) if (!in_array($k, $alle, true)) $alle[] = (string)$k;
        $aus = [];
        foreach ($alle as $k) {
            $ort = '';
            foreach ($vorlage['organe'] as $o) if (isset(self::WERT_ORGAN[$k]) && preg_match(self::WERT_ORGAN[$k], $o['name'])) { $ort = $o['id']; break; }
            $aus[$ort][] = $k;
        }
        return $aus;
    }

    private static function sauber(mixed $w, int $laenge): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_scalar($w) ? (string)$w : '')), 0, $laenge); }

    /** Baustein aus der Schreibweise „+Text“/„!Text“/„Text“. */
    public const ZEILE_MAX = 300;
    public const MAX_PROCEDERE = 12;
    /** Vorschläge für die Indikation je Untersuchungsart (Klick setzt sie ins Feld; Praxis kann sie unter „Bausteine“ ändern). */
    public const INDIKATION = [
        'abdomen' => ['Kontrolle', 'Bauchschmerzen', 'Erhöhte Leberwerte'],
        'urogenital' => ['Kontrolle', 'Flankenschmerzen', 'Hämaturie'],
        'carotis' => ['Kontrolle', 'Hypercholesterinämie', 'Schwindel'],
        'echo' => ['Kontrolle', 'Dyspnoe', 'Herzgeräusch'],
        'venen' => ['Kontrolle', 'Beinschmerzen', 'Beinschwellung'],
        'schilddruese' => ['Kontrolle', 'Hypothyreose', 'Hyperthyreose', 'Knoten'],
        'thorax' => ['Kontrolle', 'Dyspnoe', 'Pleuraerguss'],
        'aorta' => ['Screening', 'Kontrolle'],
        'frei' => ['Kontrolle'],
    ];
    public const INDIKATION_MAX = 200;
    public const PROCEDERE_MAX = 300;
    public const RELEVANZ = ['akut' => 'akut', 'dauerhaft' => 'Dauerdiagnose'];
    /** Seitenangabe einer Diagnose (Seitenlokalisation der ICD-Kodierung). */
    public const DX_SEITEN = ['R' => 'rechts', 'L' => 'links', 'B' => 'beidseits'];

    public static function icd(string $roh): string {
        $c = strtoupper(rtrim(trim($roh), '!*+ GVAZ'));
        return preg_match('/^[A-Z]\d{2}(\.\d{1,2})?$/D', $c) ? $c : '';
    }

    public static function baustein(string $roh): ?array {
        $teile = array_map('trim', explode('|', self::sauber($roh, self::ZEILE_MAX)));
        $roh = $teile[0];
        $art = $roh !== '' ? $roh[0] : '';
        $t = self::sauber(in_array($art, ['+', '!'], true) ? substr($roh, 1) : $roh, 120);
        if ($t === '') return null;
        $b = ['t' => $t, 'n' => $art === '+', 'a' => $art === '!'];
        $icd = self::icd($teile[1] ?? '');
        if ($icd !== '') $b['d'] = ['icd' => $icd, 'text' => self::sauber($teile[2] ?? '', 120) ?: $t, 'rel' => str_starts_with(mb_strtolower($teile[3] ?? ''), 'd') ? 'dauerhaft' : 'akut'];
        $seite = strtoupper(substr($teile[4] ?? '', 0, 1));
        if ($icd !== '' && isset(self::DX_SEITEN[$seite])) $b['d']['seite'] = $seite;
        return $b;
    }

    /** Vorschläge für das Procedere, wenn die Praxis keine eigenen hinterlegt hat. */
    public static function procedereVorgabe(string $art): array {
        $was = match ($art) { 'echo' => 'Echokardiographie', 'carotis' => 'Carotis-Duplex', 'thorax' => 'Thoraxsonographie', 'aorta' => 'Sono Aorta', 'frei' => 'Sono', default => 'Sono ' . (self::ARTEN[$art] ?? '') };
        return ['Kontrolle ' . trim($was) . ' in 3 Monaten', 'Kontrolle ' . trim($was) . ' in 6 Monaten', 'Kontrolle ' . trim($was) . ' in 12 Monaten'];
    }

    private static function aufbereiten(array $roh): array {
        $organe = [];
        foreach ($roh['organe'] as $i => $o) {
            $id = isset($o['id']) ? (string)$o['id'] : 'o' . ($i + 1);
            $nur = (string)($o['nur'] ?? '');
            $organe[] = ['id' => $id, 'name' => (string)($o['name'] ?? $o[0]), 'nur' => isset(self::NUR[$nur]) ? $nur : '', 'bausteine' => array_values(array_filter(array_map([self::class, 'baustein'], $o['bausteine'] ?? $o[1])))];
        }
        return ['titel' => (string)$roh['titel'], 'normal' => (string)$roh['normal'], 'werte' => array_values(array_filter((array)$roh['werte'], static fn($w) => isset(Messwerte::STANDARD[$w]))), 'organe' => $organe];
    }

    /** Vorschläge für die Indikation, wenn die Praxis keine eigenen hinterlegt hat. */
    public static function indikationVorgabe(string $art): array { return self::INDIKATION[$art] ?? self::INDIKATION['frei']; }

    private static function procedereListe(mixed $roh): ?array {
        if (!is_array($roh)) return null;
        return array_slice(array_values(array_unique(array_filter(array_map(static fn($z) => self::sauber($z, 160), $roh), static fn($z) => $z !== ''))), 0, self::MAX_PROCEDERE);
    }

    /** Vorlage einer Untersuchungsart: ['titel', 'normal', 'werte' => [Schlüssel], 'organe' => [['id', 'name', 'bausteine' => [['t', 'n', 'a', 'd'? => ['icd', 'text', 'rel']]]]], 'procedere' => [Vorschläge], 'eigen' => von der Praxis geändert]. */
    public static function vorlage(string $art, ?string $geschlecht = null): array {
        $v = self::vorlageAlle($art);
        // Abschnitte für das andere Geschlecht entfallen; bei unbekanntem Geschlecht bleiben alle
        if (in_array($geschlecht, ['m', 'w'], true)) $v['organe'] = array_values(array_filter($v['organe'], static fn($o) => $o['nur'] === '' || $o['nur'] === $geschlecht));
        return $v;
    }

    private static function vorlageAlle(string $art): array {
        if (!isset(self::ARTEN[$art])) $art = 'frei';
        $s = Speicher::pdo()->prepare('SELECT daten FROM bausteine WHERE art = ?');
        $s->execute([$art]);
        $d = json_decode((string)$s->fetchColumn(), true);
        if (is_array($d) && is_array($d['organe'] ?? null) && $d['organe']) return self::aufbereiten($d) + ['procedere' => self::procedereListe($d['procedere'] ?? null) ?? self::procedereVorgabe($art), 'indikation' => self::procedereListe($d['indikation'] ?? null) ?? self::indikationVorgabe($art), 'leistung' => self::leistungVorgabe($art, $d['leistung'] ?? null), 'selbst' => Weiter::pruefen($d['selbst'] ?? null), 'eigen' => true];
        return self::aufbereiten(self::VORGABE[$art]) + ['procedere' => self::procedereVorgabe($art), 'indikation' => self::indikationVorgabe($art), 'leistung' => self::leistungVorgabe($art, null), 'selbst' => [], 'eigen' => false];
    }

    /** Vorbelegte Leistungsziffern einer Untersuchungsart: eigene der Praxis, sonst die mitgelieferten. @return array{kasse:string,privat:string} */
    public static function leistungVorgabe(string $art, mixed $eigen): array {
        $v = self::LEISTUNG[$art] ?? ['kasse' => '', 'privat' => ''];
        if (is_array($eigen)) foreach ($v as $k => $_) $v[$k] = self::sauber($eigen[$k] ?? '', self::LEISTUNG_MAX);
        return $v;
    }

    /** Vorbelegung als Text: der Platzhalter {seite} wird durch „re“ bzw. „li“ ersetzt. */
    public static function leistungText(array $vorlage, string $art, string $seite): string {
        return str_replace('{seite}', self::SEITEN[$seite] ?? 're', (string)($vorlage['leistung'][$art] ?? ''));
    }

    /** Text eines Organs für das Bearbeiten: je Zeile ein Baustein in der Schreibweise +/!/ohne. */
    public static function alsText(array $organ): string {
        return implode("\n", array_map(static fn($b) => ($b['n'] ? '+' : ($b['a'] ? '!' : '')) . $b['t'] . (isset($b['d']) ? ' | ' . $b['d']['icd'] . ' | ' . $b['d']['text'] . ' | ' . ($b['d']['rel'] === 'dauerhaft' ? 'dauer' : 'akut') . (isset($b['d']['seite']) ? ' | ' . $b['d']['seite'] : '') : ''), $organ['bausteine']));
    }

    /** Vorlage aus dem Formular speichern: titel, normal, werte[], organ[i][id|name|text]. Organe ohne Namen entfallen. */
    public static function speichern(string $art, array $e, string $wer, ?int $jetzt = null): void {
        if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Unbekannte Untersuchungsart.');
        $titel = self::sauber($e['titel'] ?? '', 80);
        if ($titel === '') throw new \InvalidArgumentException('Bitte eine Überschrift für den Befund eintragen.');
        $organe = [];
        $ids = [];
        foreach (is_array($e['organ'] ?? null) ? $e['organ'] : [] as $o) {
            if (!is_array($o)) continue;
            $name = self::sauber($o['name'] ?? '', 60);
            if ($name === '') continue;
            if (count($organe) >= self::MAX_ORGANE) throw new \InvalidArgumentException('Mehr als ' . self::MAX_ORGANE . ' Abschnitte sind nicht vorgesehen.');
            $id = preg_match('/^[a-z][a-z0-9]{0,11}$/D', (string)($o['id'] ?? '')) && !isset($ids[(string)$o['id']]) ? (string)$o['id'] : '';
            $zeilen = array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)($o['text'] ?? '')) ?: []), static fn($z) => $z !== '')), 0, self::MAX_BAUSTEINE);
            $nur = is_string($o['nur'] ?? null) && isset(self::NUR[$o['nur']]) ? $o['nur'] : '';
            $organe[] = ['id' => $id, 'name' => $name, 'nur' => $nur, 'bausteine' => array_map(static fn($z) => self::sauber($z, self::ZEILE_MAX), $zeilen)];
            if ($id !== '') $ids[$id] = true;
        }
        if (!$organe) throw new \InvalidArgumentException('Mindestens ein Abschnitt (z. B. ein Organ) ist nötig.');
        $n = 1;
        foreach ($organe as &$o) {
            if ($o['id'] !== '') continue;
            while (isset($ids['n' . $n])) $n++;
            $o['id'] = 'n' . $n;
            $ids[$o['id']] = true;
        }
        unset($o);
        $werte = array_values(array_filter(array_map('strval', is_array($e['werte'] ?? null) ? $e['werte'] : []), static fn($w) => isset(Messwerte::STANDARD[$w])));
        $daten = ['titel' => $titel, 'normal' => self::sauber($e['normal'] ?? '', 400), 'werte' => array_values(array_unique($werte)), 'organe' => $organe,
            'procedere' => self::procedereListe(preg_split('/\R/u', (string)($e['procedere'] ?? '')) ?: []) ?? [],
            'indikation' => self::procedereListe(preg_split('/\R/u', (string)($e['indikation'] ?? '')) ?: []) ?? [],
            'leistung' => ['kasse' => self::sauber($e['leistung_kasse'] ?? '', self::LEISTUNG_MAX), 'privat' => self::sauber($e['leistung_privat'] ?? '', self::LEISTUNG_MAX)],
            'selbst' => isset($e['selbst_da']) ? Weiter::pruefen($e['selbst'] ?? null) : self::vorlageAlle($art)['selbst']];      // ohne Kasse steht die Auswahl nicht auf der Seite
        Speicher::pdo()->prepare('INSERT INTO bausteine (art, daten, geaendert, geaendert_von) VALUES (?, ?, ?, ?) ON CONFLICT(art) DO UPDATE SET daten = excluded.daten, geaendert = excluded.geaendert, geaendert_von = excluded.geaendert_von')
            ->execute([$art, (string)json_encode($daten, JSON_UNESCAPED_UNICODE), $jetzt ?? time(), mb_substr($wer, 0, 80)]);
    }

    /** Zurück zur mitgelieferten Fassung. */
    public static function zuruecksetzen(string $art): void { Speicher::pdo()->prepare('DELETE FROM bausteine WHERE art = ?')->execute([$art]); }

    /** Normalbefund: alle „+“-Bausteine gewählt, Beurteilung aus der Vorlage. Damit beginnt jeder Befund. */
    public static function normalbefund(string $art, string $geschlecht = ''): array {
        $v = self::vorlage($art, $geschlecht);
        $bekannt = in_array($geschlecht, ['m', 'w'], true);
        $organe = [];
        // Abschnitt nur für ein Geschlecht bei unbekanntem Geschlecht: ohne Vorwahl
        foreach ($v['organe'] as $o) $organe[$o['id']] = ['c' => $o['nur'] !== '' && !$bekannt ? [] : array_values(array_map(static fn($b) => $b['t'], array_filter($o['bausteine'], static fn($b) => $b['n']))), 't' => ''];
        return ['organe' => $organe, 'werte' => [], 'beurteilung' => $v['normal'], 'hand' => false, 'dx_aus' => [], 'procedere' => '', 'indikation' => '', 'schall' => 'gut', 'leistung' => ['art' => '', 'seite' => 're', 'text' => ''], 'herde' => [], 'lk' => '', 'recall' => Recall::LEER];
    }

    /**
     * Befund prüfen (Texte begrenzen, nur Organe der Vorlage für dieses Geschlecht, nur bekannte Standardwerte).
     * $bekannt = schon vorhandene Herde (Herde::pruefen). $gespeichert = eigene Daten aus der Datenbank (nur dann gelten Übernahmen und der Stand der letzten Untersuchung an den Herden).
     */
    public static function pruefen(string $art, array $e, string $geschlecht = '', bool $gespeichert = false, array $bekannt = []): array {
        $v = self::vorlage($art, $geschlecht);
        $aus = ['organe' => [], 'werte' => [], 'beurteilung' => '', 'hand' => !empty($e['hand']), 'dx_aus' => [], 'procedere' => self::sauber($e['procedere'] ?? '', self::PROCEDERE_MAX),
            'indikation' => self::sauber($e['indikation'] ?? '', self::INDIKATION_MAX),
            // ohne Angabe (Befund aus der Zeit davor) bleibt es leer: ein alter Befund bekommt nachträglich keine Schallbedingungen
            'schall' => is_string($e['schall'] ?? null) && isset(self::SCHALL[$e['schall']]) ? $e['schall'] : (array_key_exists('schall', $e) ? 'gut' : ''),
            'recall' => Recall::pruefen($e['recall'] ?? null)];
        $l = is_array($e['leistung'] ?? null) ? $e['leistung'] : [];
        $la = is_string($l['art'] ?? null) && isset(self::LEISTUNG_ARTEN[$l['art']]) ? $l['art'] : '';
        $aus['leistung'] = ['art' => $la, 'seite' => is_string($l['seite'] ?? null) && isset(self::SEITEN[$l['seite']]) ? $l['seite'] : 're', 'text' => $la === '' ? '' : self::sauber($l['text'] ?? '', self::LEISTUNG_MAX)];
        foreach (is_array($e['dx_aus'] ?? null) ? $e['dx_aus'] : [] as $c) {
            $c = self::icd(is_string($c) ? $c : '');
            if ($c !== '' && !in_array($c, $aus['dx_aus'], true) && count($aus['dx_aus']) < 40) $aus['dx_aus'][] = $c;
        }
        foreach ($v['organe'] as $o) {
            $roh = is_array($e['organe'][$o['id']] ?? null) ? $e['organe'][$o['id']] : [];
            $c = [];
            foreach (is_array($roh['c'] ?? null) ? $roh['c'] : [] as $t) {
                $t = self::sauber($t, 120);
                if ($t !== '' && !in_array($t, $c, true) && count($c) < self::MAX_BAUSTEINE) $c[] = $t;
            }
            $aus['organe'][$o['id']] = ['c' => $c, 't' => mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]+/u', ' ', is_string($roh['t'] ?? null) ? $roh['t'] : '')), 0, 1500)];
        }
        $aus['herde'] = Herde::pruefen($art, $v, $e['herde'] ?? null, $gespeichert, $bekannt);
        $aus['lk'] = $aus['herde'] && is_string($e['lk'] ?? null) && isset(Herde::LYMPH[$e['lk']]) ? $e['lk'] : '';
        // Auffällige Lymphknoten beim Knoten angegeben: Der Normalbaustein „keine vergrößerten Lymphknoten“ gilt nicht mehr
        if ($aus['lk'] === 'auff' && ($lo = self::lymphOrgan($v))) {
            $normal = array_column(array_filter($lo['bausteine'], static fn($b) => $b['n']), 't');
            $aus['organe'][$lo['id']]['c'] = array_values(array_diff($aus['organe'][$lo['id']]['c'], $normal));
        }
        foreach (is_array($e['werte'] ?? null) ? $e['werte'] : [] as $k => $w) {
            if (!isset(Messwerte::STANDARD[$k]) || !is_array($w)) continue;
            $zahl = Messwerte::eingabe((string)($w['w'] ?? ''));
            if ($zahl !== '') $aus['werte'][$k] = ['w' => $zahl, 'g' => !empty($w['g'])];
        }
        $b = mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]+/u', ' ', is_string($e['beurteilung'] ?? null) ? $e['beurteilung'] : '')), 0, 2000);
        $aus['beurteilung'] = $aus['hand'] ? $b : self::beurteilung($v, $aus);
        return $aus;
    }

    /** Abschnitt „Halslymphknoten“ einer Vorlage (nach dem Namen, damit es auch mit eigenen Abschnitten passt). */
    public static function lymphOrgan(array $vorlage): ?array {
        foreach ($vorlage['organe'] as $o) if (preg_match('/lymphknoten/iu', $o['name'])) return $o;
        return null;
    }
    /** Ist am Abschnitt „Halslymphknoten“ Auffälliges gewählt? */
    public static function lymphAuffaellig(array $vorlage, array $befund): bool {
        $o = self::lymphOrgan($vorlage);
        return $o !== null && self::auffaellig($o, $befund['organe'][$o['id']]['c'] ?? []) !== [];
    }

    /** Ist am Abschnitt der Baustein „Mikrokalk“ gewählt, aber bei keinem Herd dort Mikrokalk angegeben? */
    public static function mikrokalkOffen(array $befund, string $organ): bool {
        foreach (Herde::amOrgan($befund, $organ) as $h) if (($h['kalk'] ?? '') === 'ja') return false;
        return preg_grep('/^(?!kein).*mikro(verkalk|kalk)/iu', $befund['organe'][$organ]['c'] ?? []) !== [];
    }

    /**
     * Zustand der Seite aus den Formularfeldern (gleicher Weg für das Skript und für das Absenden ohne Skript) → Befund für pruefen().
     */
    public static function ausFormular(array $f, array $vorlage): array {
        $text = static fn(string $n): string => is_string($f[$n] ?? null) ? $f[$n] : '';
        $feld = static fn(string $n): array => is_array($f[$n] ?? null) ? $f[$n] : [];
        $b = ['organe' => [], 'werte' => [], 'herde' => [], 'dx_aus' => [], 'procedere' => $text('procedere'), 'indikation' => $text('indikation'), 'schall' => $text('schall') ?: 'gut'];
        foreach ($vorlage['organe'] as $o) $b['organe'][$o['id']] = ['c' => is_array($feld('c')[$o['id']] ?? null) ? $feld('c')[$o['id']] : [], 't' => is_string($feld('t')[$o['id']] ?? null) ? $feld('t')[$o['id']] : ''];
        // „vom Gerät“ gilt nur, solange der Wert noch der des Geräts ist (wg = Wert des Geräts)
        foreach ($feld('w') as $k => $w) if (is_string($w) && trim($w) !== '') $b['werte'][$k] = ['w' => $w, 'g' => is_string($feld('wg')[$k] ?? null) && trim($feld('wg')[$k]) === trim($w)];
        // Beurteilung gilt als eigener Text, sobald sie vom gezeigten Vorschlag abweicht
        $zeilen = static fn(string $t): string => trim(str_replace("\r\n", "\n", $t));
        $b['beurteilung'] = $zeilen($text('beurteilung'));
        $b['beu_teil'] = $zeilen($text('beu_auto'));   // Vorschlag, auf dem der Text beruht: Steht er unverändert darin, wird nur dieser Teil nachgeführt
        $b['hand'] = $b['beurteilung'] !== $b['beu_teil'] && !isset($f['beu_neu']);
        $b['dx_aus'] = array_values(array_diff(array_filter($feld('dx_da'), 'is_string'), array_filter($feld('dx'), 'is_string')));
        $art = $text('leistung_art');
        $seite = $text('leistung_seite') ?: 're';
        $b['leistung'] = ['art' => $art, 'seite' => $seite, 'text' => $text('leistung')];
        if ($art !== '' && trim($text('leistung')) === '' && $text('leistung_alt') !== $art) $b['leistung']['text'] = self::leistungText($vorlage, $art, $seite);
        foreach ($feld('h') as $id => $h) if (is_array($h)) $b['herde'][] = ['id' => (string)$id] + $h;
        // Lymphknoten stehen an jedem Knoten, gelten aber für alle: es zählt die geänderte Angabe
        $b['recall'] = Recall::ausFormular($f);
        $b['lk'] = $text('lk');
        foreach ($feld('lkh') as $l) if (is_string($l) && $l !== $text('lk')) { $b['lk'] = $l; break; }
        return $b;
    }

    /**
     * Diagnosen des Befunds: aus den gewählten Bausteinen mit hinterlegter Diagnose, je ICD-Code einmal.
     * @return list<array{icd:string,text:string,rel:string,an:bool}> „an“ = nicht abgewählt
     */
    public static function diagnosen(string $art, array $befund): array {
        $aus = [];
        foreach (self::vorlage($art)['organe'] as $o) {
            $c = $befund['organe'][$o['id']]['c'] ?? [];
            foreach ($o['bausteine'] as $b) {
                if (!isset($b['d']) || !in_array($b['t'], $c, true) || isset($aus[$b['d']['icd']])) continue;
                $aus[$b['d']['icd']] = $b['d'] + ['an' => !in_array($b['d']['icd'], $befund['dx_aus'] ?? [], true)];
            }
            foreach (Herde::amOrgan($befund, $o['id']) as $h) {   // Diagnose zum vermessenen Herd, auch wenn der Baustein nicht gewählt ist
                $d = Herde::diagnose($o, $h);
                if ($d && !isset($aus[$d['icd']])) $aus[$d['icd']] = $d + ['an' => !in_array($d['icd'], $befund['dx_aus'] ?? [], true)];
            }
        }
        return array_values($aus);
    }

    /** Auffällige Bausteine eines Organs (laut Vorlage mit „!“ gekennzeichnet). */
    public static function auffaellig(array $organ, array $gewaehlt): array {
        $a = array_map(static fn($b) => $b['t'], array_filter($organ['bausteine'], static fn($b) => $b['a']));
        return array_values(array_filter($gewaehlt, static fn($t) => in_array($t, $a, true)));
    }

    /** Vorschlag für die Beurteilung: ohne Auffälligkeiten der Normaltext der Vorlage, sonst die auffälligen Bausteine je Organ. */
    public static function beurteilung(array $vorlage, array $befund): string {
        $teile = [];
        $frei = false;
        foreach ($vorlage['organe'] as $o) {
            $b = $befund['organe'][$o['id']] ?? ['c' => [], 't' => ''];
            $herde = Herde::amOrgan($befund, $o['id']);
            $a = Herde::ohneDoppelte(self::auffaellig($o, $b['c']), $herde);
            foreach ($herde as $h) $a[] = Herde::kurz($h, $befund['herde']);
            if (($befund['lk'] ?? '') === 'auff' && !$a && ($lo = self::lymphOrgan($vorlage)) && $lo['id'] === $o['id']) $a[] = 'auffällig';
            if ($a) $teile[] = $o['name'] . ': ' . implode(', ', $a) . '.';
            if (trim($b['t']) !== '') $frei = true;
        }
        if (!$teile) return $frei ? '' : $vorlage['normal'];
        return implode(' ', $teile) . ' Sonst unauffälliger Befund.';
    }

    /**
     * Fertiger Text des Befunds. @return array{titel:string,werte:list<array{0:string,1:string}>,zeilen:list<array{0:string,1:string}>,beurteilung:string,diagnosen:list<string>,procedere:string}
     */
    /** Abschnitt „Anamnese“ einer Vorlage (feste Kennung `anam` oder dieser Name): geht als eigene Anamnese-Zeile in die Akte. */
    public static function istAnamnese(array $abschnitt): bool {
        return ($abschnitt['id'] ?? '') === 'anam' || mb_strtolower(trim((string)($abschnitt['name'] ?? ''))) === 'anamnese';
    }

    public static function text(string $art, array $befund): array {
        $v = self::vorlage($art);
        $zeilen = [];
        $anamnese = [];
        $ind = trim((string)($befund['indikation'] ?? ''));
        if ($ind !== '') $zeilen[] = ['Indikation', preg_match('/[.!?]$/u', $ind) ? $ind : $ind . '.'];
        $schall = (string)($befund['schall'] ?? '');
        if (isset(self::SCHALL[$schall])) $zeilen[] = ['Schallbedingungen', self::SCHALL[$schall] . '.'];
        foreach ($v['organe'] as $o) {
            $b = $befund['organe'][$o['id']] ?? ['c' => [], 't' => ''];
            $herde = Herde::amOrgan($befund, $o['id']);
            $t = implode(', ', Herde::ohneDoppelte($b['c'], $herde));
            if (($befund['lk'] ?? '') === 'auff' && !self::auffaellig($o, $b['c']) && ($lo = self::lymphOrgan($v)) && $lo['id'] === $o['id']) $t = $t === '' ? 'auffällig' : $t . ', auffällig';
            foreach ($herde as $h) $t .= ($t !== '' ? '. ' : '') . Herde::text($h, $befund['herde']);
            $frei = trim((string)$b['t']);
            if ($frei !== '') $t = ($t !== '' ? rtrim($t, '.') . '. ' : '') . $frei;
            if ($t === '') continue;
            $zeilen[] = [$o['name'], preg_match('/[.!?]$/u', $t) ? $t : $t . '.'];
            if (self::istAnamnese($o)) $anamnese[] = end($zeilen)[1];
        }
        $werte = [];
        foreach ($v['werte'] as $k) if (isset($befund['werte'][$k])) $werte[] = [Messwerte::name($k), trim($befund['werte'][$k]['w'] . ' ' . Messwerte::einheit($k))];
        foreach ($befund['werte'] ?? [] as $k => $w) if (!in_array($k, $v['werte'], true)) $werte[] = [Messwerte::name((string)$k), trim($w['w'] . ' ' . Messwerte::einheit((string)$k))];
        $dx = [];
        foreach (self::diagnosen($art, $befund) as $d) if ($d['an']) $dx[] = $d['text'] . ' (' . $d['icd'] . ' G' . (isset($d['seite']) ? ' ' . $d['seite'] : '') . ($d['rel'] === 'dauerhaft' ? ', Dauerdiagnose' : '') . ')';
        return ['titel' => $v['titel'], 'werte' => $werte, 'zeilen' => $zeilen, 'beurteilung' => trim((string)($befund['beurteilung'] ?? '')), 'diagnosen' => $dx, 'procedere' => trim((string)($befund['procedere'] ?? '')), 'anamnese' => implode(' ', $anamnese),
            'leistung' => isset(self::LEISTUNG_ARTEN[$befund['leistung']['art'] ?? '']) && trim((string)($befund['leistung']['text'] ?? '')) !== '' ? ['art' => self::LEISTUNG_ARTEN[$befund['leistung']['art']], 'text' => trim((string)$befund['leistung']['text'])] : null];
    }

    /**
     * Befund als Text für den Akteneintrag: 'kurz' = nur Beurteilung in einer Zeile; 'voll' = Überschrift, nach einer Leerzeile Schallbedingungen,
     * Messwerte und je Organ eine eigene Zeile, nach einer weiteren Leerzeile die Beurteilung. Gilt für alle Untersuchungsarten und Vorlagen.
     */
    public static function akte(string $art, array $befund, string $umfang, string $datum, bool $mitLeistung = true, bool $mitAnamnese = true): string {
        $t = self::text($art, $befund);
        if (!$mitAnamnese && $t['anamnese'] !== '') {   // Anamnese steht als eigene Zeile in der Akte
            $namen = [];
            foreach (self::vorlage($art)['organe'] as $o) if (self::istAnamnese($o)) $namen[] = $o['name'];
            $t['zeilen'] = array_values(array_filter($t['zeilen'], static fn($z) => !in_array($z[0], $namen, true)));
        }
        $kopf = $t['titel'] . ' vom ' . $datum . ':';
        // Leistung: nur hier, wenn sie nicht als eigener Eintrag geht
        $leistung = $mitLeistung && $t['leistung'] ? "\n\nLeistung (" . $t['leistung']['art'] . '): ' . $t['leistung']['text'] : '';
        if ($umfang === 'kurz') return $kopf . ' ' . ($t['beurteilung'] !== '' ? $t['beurteilung'] : 'Befund siehe Dokument.') . $leistung;
        $zeilen = [];
        foreach ($t['zeilen'] as [$name, $text]) {
            $zeilen[] = $name . ': ' . trim((string)preg_replace('/\s*\R\s*/u', ' ', $text));
            if ($name === 'Schallbedingungen' && $t['werte']) { $zeilen[] = 'Messwerte: ' . implode(', ', array_map(static fn($w) => $w[0] . ' ' . $w[1], $t['werte'])) . '.'; $t['werte'] = []; }
        }
        if ($t['werte']) array_splice($zeilen, ($t['zeilen'][0][0] ?? '') === 'Indikation' ? 1 : 0, 0, 'Messwerte: ' . implode(', ', array_map(static fn($w) => $w[0] . ' ' . $w[1], $t['werte'])) . '.');
        $teile = [$kopf];
        if ($zeilen) $teile[] = implode("\n", $zeilen);
        if ($t['beurteilung'] !== '') $teile[] = 'Beurteilung: ' . $t['beurteilung'];
        return mb_substr(implode("\n\n", $teile), 0, 4000 - mb_strlen($leistung)) . $leistung;
    }
}
