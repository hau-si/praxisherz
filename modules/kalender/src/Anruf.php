<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Telefontermin „Die Praxis ruft an“ (terminarten.anruf). Hier stehen Nummer und Wortlaut dafür; '' oder [] = wie bei jedem anderen Termin. Was davon auf den Seiten steht, sagt BuchungAnsicht.
 * Die Nummer steht nur verschlüsselt am Termin (Termine::eins, rueckruf), nie in einer Adresse, einem Protokoll oder im Verzeichnis. Die Uhrzeit heißt überall „ab“.
 */
final class Anruf {
    /** Zweimal „Nicht erreicht“ in dieser Zeit (Sekunden) war derselbe Klick */
    private const DERSELBE = 60;
    /** So früh (Sekunden) vor seiner Uhrzeit ist ein Telefontermin dran */
    private const VORHER = 300;
    /** Notruf und Bereitschaftsdienst: gehört nie einem Patienten */
    private const NIE = ['110', '112', '116117'];

    /** @param array<string,mixed> $a Terminart oder Termin (Termine::eins) */
    public static function istAnruf(array $a): bool { return !empty($a['anruf']); }

    /** Haken aus „Name, Dauer und Hinweise“ speichern (in der Schreibsperre von Terminarten::speichern); fehlt er in $in, bleibt alles. */
    public static function speichern(string $kennung, array $in): void {
        if (array_key_exists('anruf', $in)) Speicher::tun('UPDATE terminarten SET anruf = ? WHERE kennung = ?', [empty($in['anruf']) ? 0 : 1, $kennung]);
    }

    /** Künftige Termine dieser Art, die ein Umstellen des Hakens mit umstellt. @return array{termine:int, sms:int} sms = davon weiß der Patient es schon anders */
    public static function betroffen(string $kennung): array {
        $z = Speicher::zeile("SELECT COUNT(*) AS n, COALESCE(SUM(EXISTS(SELECT 1 FROM nachrichten WHERE termin = t.id AND art IN ('neu', 'verlegt') AND stand IN ('wartet', 'gesendet'))), 0) AS s FROM termine t WHERE t.terminart = ? AND t.stand IN ('halten', 'vorgemerkt', 'gebucht') AND t.ende > CAST(? AS INTEGER)", [$kennung, Zeit::jetzt()]);
        return ['termine' => (int)($z['n'] ?? 0), 'sms' => (int)($z['s'] ?? 0)];
    }

    // ---- Nummer für den Anruf ---------------------------------------------------------------------------------------

    /** Nummer ohne Leerzeichen, Schrägstriche und Bindestriche; '' = keine Telefonnummer (oder Notruf) */
    public static function sauber(string $roh): string {
        $n = (string)preg_replace('~[\s/().\-–]+~u', '', $roh);
        return preg_match('/^\+?\d{5,20}$/D', $n) && !in_array(preg_replace('/^(\+|00)49/', '', $n), self::NIE, true) ? $n : '';
    }

    /** Festnetz oder Handy; wirft, wenn die Nummer fehlt oder keine ist */
    public static function pruefen(mixed $roh): string {
        if (!is_string($roh) || trim($roh) === '') throw new \InvalidArgumentException('Bitte die Nummer eintragen, unter der wir anrufen.');
        return self::sauber($roh) ?: throw new \InvalidArgumentException('Bitte die Nummer des Patienten eintragen.');
    }

    /** Vorschlag für das Feld: eigene Handynummer laut Verzeichnis, sonst seine erste Telefonnummer; nie die eines Heims. */
    public static function vorschlag(array $patient): string {
        $e = Kontakt::eintrag($patient);
        if (!$e) return '';
        if (($h = Kontakt::vorschlag($patient)['handy']) !== '') return $h;
        foreach ((array)($e['telefone'] ?? []) as $n) if (($n = self::sauber((string)$n)) !== '' && \PraxisherzPatienten::fremd($e, $n) === []) return $n;
        return '';
    }

    /**
     * „Nummer für den Anruf“ beim Vergeben und Ändern prüfen; sie steht danach verschlüsselt am Termin (Termine::eins, rueckruf). Wirft InvalidArgumentException, wenn sie fehlt.
     * Ohne das Feld (Schnellleiste, Klick am Anliegen) gilt beim Vergeben die Handynummer des Formulars, sonst der Vorschlag.
     * @param array<string,mixed> $in Felder des Formulars @return array{}|array{rueckruf:string} [] = kein Telefontermin oder beim Ändern nicht mitgeschickt
     */
    public static function angabe(array $art, array $in): array {
        if (!self::istAnruf($art)) return [];
        if (!array_key_exists('rueckruf', $in)) {
            if (!is_array($in['patient'] ?? null)) return [];
            $in['rueckruf'] = is_string($in['handy'] ?? null) && trim($in['handy']) !== '' ? $in['handy'] : self::vorschlag(Angaben::patient($in['patient']));
        }
        return ['rueckruf' => self::pruefen($in['rueckruf'])];
    }

    /** Nummer, unter der wir diesen Termin anrufen: die eingetragene, sonst die Handynummer (online gebucht oder erst später zum Telefontermin geworden) */
    public static function ziel(array $t): string { return $t['rueckruf'] !== '' ? $t['rueckruf'] : (string)$t['handy']; }

    // ---- Wortlaut ---------------------------------------------------------------------------------------------------

    /** Steht im Satz dort, wo die Terminart genannt werden darf */
    public const WAS = "\x01";

    /** Satz für SMS und E-Mail, klein begonnen (davor steht „Guten Tag, “). $wann aus Zeit::satz(…, true). @param string $art neu | verlegt | absage | abgesagt (vom Patienten) */
    public static function satz(string $art, string $wann): string {
        return match ($art) {
            'verlegt' => 'wir rufen Sie jetzt am ' . $wann . ' an' . self::WAS . '.',
            'absage' => 'unser Anruf' . self::WAS . ' am ' . $wann . ' entfällt leider. Bitte rufen Sie uns an.',
            'abgesagt' => 'unser Anruf' . self::WAS . ' am ' . $wann . ' ist abgesagt.',
            default => 'wir rufen Sie am ' . $wann . ' an' . self::WAS . '.',
        };
    }

    // ---- Der Tag ----------------------------------------------------------------------------------------------------

    /** Wie ein Stand am Telefontermin heißt */
    public static function stand(string $stand): string { return ['fertig' => 'erreicht', 'nicht_erschienen' => 'nicht erreicht'][$stand] ?? Termine::STAENDE[$stand]; }

    /** Welcher Telefontermin ist jetzt dran? Der früheste von heute, bei dem es noch niemand versucht hat; 0 = keiner. */
    public static function dran(): int {
        return (int)(Speicher::zeile("SELECT t.id FROM termine t JOIN terminarten a ON a.kennung = t.terminart WHERE a.anruf = 1 AND t.tag = ? AND t.stand IN ('gebucht', 'vorgemerkt') AND t.versuche = 0 AND t.beginn <= CAST(? AS INTEGER) ORDER BY t.beginn, t.id LIMIT 1", [Zeit::heute(), Zeit::jetzt() + self::VORHER])['id'] ?? 0);
    }

    /** „Nicht erreicht“: merken, wie oft und wann zuletzt; der Termin bleibt offen. $fassung = Stand der Anzeige. */
    public static function nichtErreicht(\PraxisherzModul $k, int $id, ?int $fassung, string $wer): void {
        Speicher::schreiben(static function () use ($k, $id, $fassung, $wer): void {
            $t = Speicher::zeile('SELECT t.*, a.anruf FROM termine t JOIN terminarten a ON a.kennung = t.terminart WHERE t.id = ?', [$id]);
            if (!$t || !self::istAnruf($t)) throw new \InvalidArgumentException('Das ist kein Telefontermin mehr.');
            if ((int)$t['versuch_zeit'] > Zeit::jetzt() - self::DERSELBE) return;
            if (!in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) throw new \InvalidArgumentException('Der Termin ist schon ' . self::stand((string)$t['stand']) . '.');
            if ($fassung !== null && $fassung !== (int)$t['fassung']) throw new \InvalidArgumentException('Diesen Termin hat gerade jemand geändert. Bitte noch einmal ansehen.');
            if ($t['tag'] > Zeit::heute()) throw new \InvalidArgumentException('Der Termin ist erst am ' . Zeit::datum((string)$t['tag']));
            Speicher::tun('UPDATE termine SET versuche = versuche + 1, versuch_zeit = ?, fassung = fassung + 1 WHERE id = ?', [Zeit::jetzt(), $id]);
            Speicher::verlauf($k, $id, (int)$t['person'], 'nicht erreicht', $wer);
        });
    }
}
