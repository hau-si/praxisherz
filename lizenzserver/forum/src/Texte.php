<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Fehler;

/** Texte, die der Herausgeber in der Verwaltung ändern kann. Solange irgendwo eine eckige Klammer steht, fehlt eine Angabe, und das Forum bleibt zu. */
final class Texte {
    public const MAX = 20000;
    public const NAMEN = ['regeln' => 'Forumsregeln', 'datenschutz' => 'Datenschutzhinweis', 'kontakt' => 'Kontakt und Meldungen', 'begruessung' => 'Begrüßung'];

    private const VORGABE = [
        'regeln' => "1. Keine Patientendaten. Auch keine Kürzel, Geburtsdaten oder Fälle, an denen man jemanden erkennt. Das gilt auch für Dateien und Bilder.\n"
            . "2. Keine Zugangsdaten, Schlüssel oder Adressen Ihres Servers.\n"
            . "3. Freundlich bleiben. Fragen dürfen einfach sein.\n"
            . "4. Keine Werbung.\n"
            . "5. Nur Texte und Dateien weitergeben, die Sie weitergeben dürfen.\n"
            . "6. Was hier steht, bleibt hier. Bitte nichts ohne Erlaubnis weitergeben.\n"
            . "7. Hinweise im Forum sind Erfahrungen anderer Praxen. Sie ersetzen keine ärztliche, rechtliche oder steuerliche Beratung.\n"
            . '8. Der Herausgeber kann Beiträge entfernen und Personen sperren. Er nennt den Grund. Sie können widersprechen: Seite „Kontakt“.',
        'datenschutz' => "Verantwortlich: [Name und Anschrift].\n\n"
            . "Wir speichern:\n- Ihre E-Mail-Adresse, Ihren Anzeigenamen und Ihre Praxis,\n- Ihre Beiträge samt Dateien, Stimmen und Meldungen,\n- welche Themen Sie gelesen haben und welchen Sie folgen,\n- ob Sie das Forum direkt aus Praxisherz öffnen (nur ein Prüfwert, keine Daten aus Praxisherz),\n- in welchem Monat Sie sich zuletzt angemeldet haben,\n- wann Sie Regeln und Datenschutzhinweis bestätigt haben.\n\n"
            . "Wer sieht was: Anzeigename, Praxis, Beiträge und Dateien sehen alle angemeldeten Praxen. Ihre E-Mail-Adresse sehen nur die Leitung Ihrer Praxis und der Herausgeber.\n\n"
            . "Wozu: für den Betrieb des Forums und den Schutz vor Missbrauch. Keine Werbung, keine Auswertung, keine fremden Dienste auf diesen Seiten.\n\n"
            . "Cookies: einer für die Anmeldung, einer kurz beim Eingeben des Codes und einer, der dieses Gerät nach einer Anmeldung 90 Tage wiedererkennt. Er verhindert, dass Fremde Sie durch viele Anfragen aussperren.\n\n"
            . "Ihre Internetadresse speichert das Forum nur als Prüfwert. Er wird nach 24 Stunden beim nächsten Aufräumen gelöscht. Der Webspace ([Webspace-Anbieter]) führt eigene Zugriffsprotokolle. Darin können auch Suchwörter stehen.\n\n"
            . "Wie lange: bis Sie Ihr Konto löschen. Endet die Freischaltung Ihrer Praxis, löschen wir die Konten nach 180 Tagen. Ihre Beiträge bleiben dann ohne Namen und Praxis stehen, wenn Sie sie nicht vorher löschen. Von uns entfernte Texte heben wir 30 Tage auf, Dateien und Patientendaten nicht. Haben wir eine Person gesperrt, behalten wir von ihrer E-Mail-Adresse einen Prüfwert und den Grund bis zu zwei Jahre, damit die Sperre hält. Sicherungen können gelöschte Daten noch einige Zeit enthalten.\n\n"
            . 'Ihre Rechte: Auskunft und Herunterladen unter „Mein Konto“, ohne Zugang über die Seite „Kontakt“, Berichtigen, Löschen, Widerspruch, Beschwerde bei einer Datenschutzaufsicht.',
        'kontakt' => "Etwas melden: Am Beitrag auf „Mehr“ und „Melden“ klicken.\n\nOhne Konto schreiben Sie bitte an [E-Mail-Adresse]. Nennen Sie den Beitrag und den Grund. Wir antworten so schnell wie möglich.\n\nStehen Patientendaten im Forum? Bitte melden Sie das sofort.",
        'begruessung' => 'Schön, dass Sie da sind. Hier helfen sich Praxen, die mit Praxisherz arbeiten.',
    ];

    public function __construct(private Daten $d) {}

    public function text(string $name): string {
        if (!isset(self::NAMEN[$name])) return '';
        return $this->d->eins('SELECT text FROM texte WHERE name=?', $name)['text'] ?? self::VORGABE[$name];
    }

    public function geaendert(string $name): bool { return $this->d->eins('SELECT 1 FROM texte WHERE name=?', $name) !== null; }

    /** Titel der Texte, in denen noch eine Angabe fehlt */
    public function offen(): array { return array_values(array_filter(self::NAMEN, fn(string $n): bool => (bool)preg_match('/[\[\]]/', $this->text($n)), ARRAY_FILTER_USE_KEY)); }

    /** Leerer Text = Vorgabe wiederherstellen */
    public function setzen(string $name, string $text, bool $an): void {
        if (!isset(self::NAMEN[$name])) throw new Fehler('Diesen Text gibt es nicht.');
        $text = Text::sauber($text);
        if (mb_strlen($text) > self::MAX) throw new Fehler('Der Text ist zu lang.');
        if ($an && str_contains($text === '' ? self::VORGABE[$name] : $text, '[')) throw new Fehler('Im Text steht noch eine eckige Klammer. Bitte erst ausfüllen, das Forum ist eingeschaltet.');
        if ($text === '' || $text === self::VORGABE[$name]) $this->d->tun('DELETE FROM texte WHERE name=?', $name);
        else $this->d->tun('INSERT INTO texte (name, text, zeit) VALUES (?,?,?) ON CONFLICT(name) DO UPDATE SET text=excluded.text, zeit=excluded.zeit', $name, $text, time());
    }

    /** Nummer der Fassung, die bestätigt sein muss */
    public function fassung(): int { return $this->d->wert('regeln', 1); }

    public function neuBestaetigen(): void { $this->d->wertSetzen('regeln', $this->fassung() + 1); }
}
