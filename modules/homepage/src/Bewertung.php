<?php
declare(strict_types=1);

namespace PraxisherzHomepage;

/**
 * Knopf „Praxis bewerten“ auf der Internetseite. Die anonyme Bewertung gehört dem Modul Fragebogen (Fragen, Schlüssel, Auswertung);
 * dieses Modul bekommt von dort nur den Link (bewertung.json im Austauschordner) und reicht ihn an das WordPress-Plugin weiter.
 * Auf der Homepage entsteht kein Formular: der Knopf führt auf die Bewertungsseite des Briefkastens.
 */
final class Bewertung {
    /** Austauschordner mit dem Modul Fragebogen. */
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_homepage';
    public const TEXT = 'Praxis bewerten';
    public const TEXT_MAX = 40;

    /** Link aus dem Modul Fragebogen, oder '' (Fragebogen fehlt, Bewertung aus, Briefkasten nicht verbunden). */
    public static function link(): string {
        $d = json_decode((string)@file_get_contents(self::$austausch . '/bewertung.json'), true);
        $link = is_array($d) && ($d['an'] ?? false) === true && is_string($d['link'] ?? null) ? $d['link'] : '';
        return self::linkGueltig($link) ? $link : '';
    }

    /** Nur https (außer 127.0.0.1 für Tests), Seite /b, dahinter der Schlüsselabdruck mit der Herkunft „.h“. */
    public static function linkGueltig(string $link): bool {
        return strlen($link) <= 300 && preg_match('~^(https://[a-z0-9.-]{1,200}|http://127\.0\.0\.1(:[0-9]{1,5})?)(/[A-Za-z0-9._/-]{0,100})?/b#[A-Za-z0-9_-]{22}\.h$~D', $link) === 1;
    }

    /** @return array{aktiv:bool, knopf:bool, text:string} */
    public static function einstellungen(): array {
        $d = json_decode(Speicher::wert('bewertung'), true);
        $text = is_string($d['text'] ?? null) && $d['text'] !== '' ? $d['text'] : self::TEXT;
        return ['aktiv' => ($d['aktiv'] ?? false) === true, 'knopf' => ($d['knopf'] ?? true) === true, 'text' => $text];
    }

    /** Nur die Beschriftung ändern (Einstellungen → Texte auf der Homepage). */
    public static function beschriften(string $text): void {
        $e = self::einstellungen();
        Speicher::setzen('bewertung', (string)json_encode(['text' => $text === '' ? self::TEXT : $text] + $e, JSON_UNESCAPED_UNICODE));
    }

    /** $text null = Beschriftung behalten (sie steht unter „Texte auf der Homepage“). */
    public static function speichern(bool $aktiv, bool $knopf, ?string $text = null): void {
        $text ??= self::einstellungen()['text'];
        $text = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', $text)));
        if (mb_strlen($text) > self::TEXT_MAX) throw new \InvalidArgumentException('Die Beschriftung darf höchstens ' . self::TEXT_MAX . ' Zeichen haben.');
        if ($aktiv && self::link() === '') throw new \InvalidArgumentException('Die Bewertung ist im Modul Fragebogen noch nicht eingeschaltet (Fragebogen → Bewertung).');
        Speicher::setzen('bewertung', (string)json_encode(['aktiv' => $aktiv, 'knopf' => $knopf, 'text' => $text === '' ? self::TEXT : $text], JSON_UNESCAPED_UNICODE));
    }

    /** Für die Übertragung an WordPress, oder null (aus bzw. kein Link). */
    public static function fuerHomepage(): ?array {
        $e = self::einstellungen();
        $link = self::link();
        if (!$e['aktiv'] || $link === '') return null;
        return ['link' => $link, 'text' => $e['text'], 'knopf' => $e['knopf']];
    }
}
