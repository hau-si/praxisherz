<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was die übrigen Buchungswege (Telefontermin, weitere Terminarten online, Terminlink, mehrere Termine) auf den Seiten zeigen. Eingehängt sind die Stellen schon; '' = dort steht nichts. */
final class BuchungAnsicht extends Ansicht {
    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    /** Haken „Die Praxis ruft den Patienten an“ in „Name, Dauer und Hinweise“; gespeichert mit dem Knopf der Zeile (Anruf::speichern) */
    public static function anruf(array $a): string { return AnrufAnsicht::haken($a); }
    /** Oben in „Online buchen und absagen“, nicht beim Akuttermin: Aus, nur mit Terminlink, für alle, dazu die Frage; mit eigenen Formularen */
    public static function online(array $a): string { return ''; }
    /** Grauer Wert dazu, '' = es bleibt beim Wert von „Wenn Patienten absagen oder verschieben“ */
    public static function onlineWert(array $a): string { return ''; }
    /** Zeile „Zweiter Termin danach“; '' = die Zeile fehlt */
    public static function zweiter(array $a): string { return MehrereAnsicht::zweiter($a); }
    public static function zweiterWert(array $a): string { return MehrereAnsicht::zweiterWert($a); }
    /** „Online buchen“ (Akuttermin), Zeile „Frage vor der Buchung“; '' = die Zeile fehlt */
    public static function frage(array $a): string { return ''; }
    public static function frageWert(array $a): string { return ''; }
    /** „Online buchen“, ganz unten: je weiterer Terminart eine Zeile. Sie ersetzt den Satz „Andere Terminarten kommen später.“ */
    public static function weitere(): string { return ''; }

    // ---- Termin vergeben, verlegen, Angaben ändern ------------------------------------------------------------------

    /** Unter den Zeiten von „Termin vergeben“ und „Verlegen“ ($ohne = Termin, der verlegt wird, sonst 0): „Mehrere Termine“ */
    public static function unterZeiten(\PraxisherzModul $k, string $art, int $ohne): string { return $ohne ? '' : MehrereAnsicht::unterZeiten($art); }
    /** Über der Handynummer: „Nummer für den Anruf“. $nr = steht schon am Termin oder am Anliegen */
    public static function nummer(array $art, string $nr = ''): string { return Anruf::istAnruf($art) ? AnrufAnsicht::nummer($nr) : ''; }
    /** Unter dem Knopf „Termin vergeben“: „Patient wählt selbst“. $vorgang = Kennung aus „Andere Zeit“ des Telefons, sonst '' */
    public static function waehltSelbst(\PraxisherzModul $k, array $art, string $vorgang = ''): string { return ''; }
    /** Zusätzliche Felder der Antwort auf die Wahl des Patienten (POST /kalender/patient), im Skript als Ereignis kal:patient. @return array<string,mixed> */
    public static function auskunft(\PraxisherzModul $k, array $patient, string $art, int $termin): array {
        return Anruf::istAnruf((array)Terminarten::eine($art)) ? ['rueckruf' => AnrufAnsicht::lesbar(Anruf::vorschlag($patient))] : [];
    }

    // ---- Tagesliste -------------------------------------------------------------------------------------------------

    /** Knöpfe am Telefontermin statt „Ist da“ und „Fertig“; '' = wie bei jedem Termin. $menue liefert dazu das Menü „…“ */
    public static function knoepfe(array $t, callable $menue): string { return Anruf::istAnruf($t) ? AnrufAnsicht::knoepfe($t, $menue) : ''; }
    /** Vor der Uhrzeit: „ab“ */
    public static function vorUhr(array $t): string { return Anruf::istAnruf($t) ? '<small class="kal-ab">ab</small> ' : ''; }
    /** Hinter den Marken des Termins: „2 von 6“, „1 × nicht erreicht“ */
    public static function marke(array $t): string { return ($t['verbund'] ? MehrereAnsicht::marke($t) : '') . (Anruf::istAnruf($t) ? AnrufAnsicht::marke($t) : ''); }
    /** Im Menü „…“ des Termins, vor „Absagen“: „Alle 6 Termine zeigen“ */
    public static function menue(array $t): string { return $t['verbund'] ? MehrereAnsicht::menue($t) : ''; }
    /** Im Formular „Absagen“: „nur dieser“, „ab hier alle 4“ (Feld ab_hier) */
    public static function absagen(array $t): string { return $t['verbund'] ? MehrereAnsicht::absagen($t) : ''; }
    /** Statt der eigenen Zeile zur SMS: „in der SMS zu Mo 11.01.“, wenn eine SMS für mehrere Termine gilt; '' = die eigene */
    public static function smsAlle(array $t): string { return $t['verbund'] && !$t['sms'] ? MehrereAnsicht::sms($t) : ''; }
    /** „Bitte klären“: je Terminlink, den niemand benutzt hat, eine Zeile (li) */
    public static function linkZeilen(\PraxisherzModul $k): string { return ''; }
    /** Darunter klein: „3 Terminlinks unterwegs“ */
    public static function unterwegs(): string { return ''; }

    // ---- Seite „Terminlinks“ ----------------------------------------------------------------------------------------

    public static function links(\PraxisherzModul $k): string { return '<section class="card">' . \PraxisherzModul::leer('sms', 'In den letzten 30 Tagen wurde kein Terminlink verschickt.') . '</section>'; }
}
