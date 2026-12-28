<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Vertretung beim Vidieren: Ist die Ärztin oder der Arzt, dem ein Dokument vorgelegt wurde, heute abwesend, sieht es die Vertretung
 * unter „Zu vidieren“ und darf es vidieren. Wer abwesend ist, meldet das Modul Personal (Austauschordner dokumente_personal,
 * abwesend.json: je Tag nur Anmeldenamen, nie der Grund). Wer wen vertritt, steht an einer Stelle in der Basis (Einrichtung → Benutzer und Gruppen →
 * Vertretung, auch für die Rückfragen im Telefon) und kommt mit der Personenliste; ohne Eintrag sehen es alle mit dem Recht „vidieren“.
 */
final class Vertretung {
    public static string $austausch = '/var/spool/praxisherz/austausch/dokumente_personal';
    /** Nur für Tests: fester Tag (JJJJ-MM-TT). */
    public static ?string $heute = null;
    /** Anmeldenamen aller, die vidieren dürfen (setzt index.php); null = nicht geprüft. Eine Vertretung ohne Konto oder Recht zählt nicht – sonst sähe niemand die Vorlagen. @var list<string>|null */
    public static ?array $aerzte = null;
    /** @var array<string,string> Anmeldename → Anmeldename der Vertretung (aus der Personenliste der Basis) */
    private static array $plan = [];
    /** @var array<string,string>|null */
    private static ?array $weg = null;

    public static function vergessen(): void { self::$weg = null; }
    private static function heute(): string { return self::$heute ?? date('Y-m-d'); }

    /** Meldet das Modul Personal Abwesenheiten (Datei vorhanden und nicht veraltet)? */
    public static function bereit(): bool {
        $d = json_decode((string)@file_get_contents(self::$austausch . '/abwesend.json'), true);
        return is_array($d) && (int)($d['format'] ?? 0) === 1 && is_string($d['bis'] ?? null) && $d['bis'] >= self::heute();
    }

    /** Heute Abwesende: Anmeldename → letzter Tag der Abwesenheit am Stück (soweit gemeldet). @return array<string,string> */
    public static function abwesend(): array {
        if (self::$weg !== null) return self::$weg;
        self::$weg = [];
        $d = json_decode((string)@file_get_contents(self::$austausch . '/abwesend.json'), true);
        if (!is_array($d) || (int)($d['format'] ?? 0) !== 1 || !is_array($d['tage'] ?? null) || !is_string($d['bis'] ?? null) || $d['bis'] < self::heute()) return self::$weg;
        $heute = self::heute();
        foreach ((array)($d['tage'][$heute] ?? []) as $login) {
            if (!is_string($login) || !preg_match('/^[A-Za-z0-9._@-]{1,64}$/D', $login)) continue;
            $bis = $heute;
            for ($i = 1; $i < 40; $i++) {
                $t = date('Y-m-d', strtotime($heute . ' 12:00:00') + $i * 86400);
                if (!in_array($login, (array)($d['tage'][$t] ?? []), true)) break;
                $bis = $t;
            }
            self::$weg[$login] = $bis;
        }
        return self::$weg;
    }

    /** Personenliste der Basis übernehmen (index.php): wer vidieren darf und wer wen vertritt. @param list<array> $personen */
    public static function personen(array $personen): void {
        self::$aerzte = array_map('strval', array_column(Dokumente::aerzte($personen), 'login'));
        self::$plan = array_filter(array_column($personen, 'vertretung', 'login'), static fn($v): bool => is_string($v) && $v !== '');
    }

    /** Wer vertritt wen: Anmeldename → Anmeldename der Vertretung, nur wenn sie vidieren darf. @return array<string,string> */
    public static function plan(): array {
        return array_filter(self::$plan, static fn(string $v, string|int $k): bool => $v !== (string)$k && (self::$aerzte === null || in_array($v, self::$aerzte, true)), ARRAY_FILTER_USE_BOTH);
    }

    /** Zusatz hinter dem Namen in der Auswahl „An Arzt“: „ – fehlt heute, Vertretung Dr. …“; '' = da. Nie der Grund. @param list<array> $aerzte */
    public static function zusatz(string $login, array $aerzte): string {
        $weg = self::abwesend();
        if (!isset($weg[$login])) return '';
        $v = self::plan()[$login] ?? '';
        $name = $v !== '' && !isset($weg[$v]) ? (string)(array_column($aerzte, 'name', 'login')[$v] ?? '') : '';
        return ' – fehlt heute, ' . ($name !== '' ? 'Vertretung ' . $name : 'alle sehen das Dokument');
    }

    /** Abwesende, deren vorgelegte Dokumente $login heute sieht (eingetragene Vertretung; ohne Eintrag alle). @return list<string> */
    public static function fuer(string $login): array {
        $plan = self::plan();
        $weg = self::abwesend();
        $o = [];
        foreach ($weg as $arzt => $_) {
            if ($arzt === $login) continue;
            $v = $plan[$arzt] ?? '';
            // Ist auch die Vertretung abwesend, sehen es alle.
            if ($v === '' || $v === $login || isset($weg[$v])) $o[] = $arzt;
        }
        return $o;
    }

    /** Darf $login ein Dokument sehen und vidieren, das $arzt vorgelegt wurde ('' = allen)? */
    public static function sieht(string $login, string $arzt): bool {
        return $arzt === '' || $arzt === $login || in_array($arzt, self::fuer($login), true);
    }
}
