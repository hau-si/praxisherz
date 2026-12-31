<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Strichverlauf der Unterschrift (Weg, Tempo, bei einem Stift auch Druck): biometrische Angaben, ab Werk an, abschaltbar. Der Browser zeichnet ihn nur auf, wenn der Bogen
 * „stift“ trägt; am Feld steht davon nichts, es gehört in die Datenschutzinformation der Praxis. Er kommt wie alle Antworten verschlüsselt hierher und wird vor dem ersten Speichern mit dem öffentlichen
 * Schlüssel vom Schlüsselblatt verschlüsselt; lesbar steht er nirgends. Im PDF liegt er als Anhang.
 * Format und Schlüssel wie im Modul Signatur (modules/signatur/lib/padnachweis.py), geöffnet mit assets/stiftdaten.js (dieselbe Datei wie dort, Test).
 */
final class Stiftdaten {
    /** Öffentlicher Teil des Schlüssels; schreibt die Basis, sobald die Datensicherung eingerichtet ist. */
    public static string $datei = '/var/lib/praxisherz/sicherung/stiftdaten.json';
    public const FORMAT = 'praxisherz-stiftdaten-1';
    public const NAME = 'unterschriftsdaten.json';
    /** Höchstens so viele Punkte je Unterschrift – gleich wie in formular.js (Test). */
    public const PUNKTE_MAX = 4000;
    private const SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function gewuenscht(): bool { return Speicher::wert('stift_im_pdf', '1') === '1'; }

    /** @return array{pub:string, kennung:string}|null null = Datensicherung nicht eingerichtet */
    public static function schluessel(): ?array {
        $d = json_decode((string)@file_get_contents(self::$datei), true);
        $pub = is_array($d) && is_string($d['schluessel'] ?? null) ? base64_decode($d['schluessel'], true) : false;
        return is_string($pub) && strlen($pub) === 65 && $pub[0] === "\x04" && is_string($d['kennung'] ?? null) ? ['pub' => $pub, 'kennung' => substr($d['kennung'], 0, 20)] : null;
    }

    /** Wird aufgezeichnet? Nur, wenn die Praxis es will und es sich gleich verschlüsseln lässt. */
    public static function an(): bool { return self::gewuenscht() && self::schluessel() !== null; }

    /** Feld für den Bogen, den der Patient lädt. @return array{stift?:true} */
    public static function fuerBogen(array $bogen): array {
        return array_filter($bogen['bausteine'] ?? [], static fn($b) => ($b['typ'] ?? '') === 'unterschrift') && self::an() ? ['stift' => true] : [];
    }

    /**
     * Verläufe aus dem Browser prüfen: nur zu vorhandenen Unterschriften, nur Zahlen in Grenzen. Was nicht passt, fehlt; die Unterschrift selbst gilt trotzdem.
     * Punkt = [Millisekunden seit dem ersten Punkt, x, y, (Druck 0–1000)], x und y in Zehntel-Bildpunkten. @return array<string,array>
     */
    public static function pruefen(array $bogen, array $antworten, mixed $roh): array {
        if (!is_array($roh) || !self::an()) return [];
        $o = [];
        $zahl = static fn(mixed $w, int $max): bool => is_int($w) && $w >= 0 && $w <= $max;
        foreach ($bogen['bausteine'] as $b) {
            $s = $roh[$b['id']] ?? null;
            if ($b['typ'] !== 'unterschrift' || !isset($antworten[$b['id']]) || !is_array($s) || !$zahl($s['breite'] ?? null, 5000) || !$zahl($s['hoehe'] ?? null, 5000)
                || !in_array($s['art'] ?? null, ['touch', 'pen', 'mouse'], true) || !is_array($s['striche'] ?? null) || !$s['striche'] || !array_is_list($s['striche'])) continue;
            $n = 0;
            foreach ($s['striche'] as $strich) {
                if (!is_array($strich) || !$strich || !array_is_list($strich) || ($n += count($strich)) > self::PUNKTE_MAX) continue 2;
                foreach ($strich as $p) {
                    if (!is_array($p) || !array_is_list($p) || !in_array(count($p), [3, 4], true) || !$zahl($p[0], 86400000) || !is_int($p[1]) || !is_int($p[2])
                        || abs($p[1]) > 50000 || abs($p[2]) > 50000 || isset($p[3]) && !$zahl($p[3], 1000) || count($p) === 4 && $p[3] === null) continue 3;
                }
            }
            $o[$b['id']] = ['art' => $s['art'], 'breite' => $s['breite'], 'hoehe' => $s['hoehe'], 'gekuerzt' => ($s['gekuerzt'] ?? false) === true, 'striche' => $s['striche']];
        }
        return $o;
    }

    /**
     * Vor dem Speichern: $inhalt['stift'] (geprüft) durch den verschlüsselten Nachweis ersetzen: ['roh' => JSON für den Anhang, 'kennung', 'summen' => [Baustein => Prüfsumme]].
     * Gelingt es nicht, entfällt der Verlauf; lesbar gespeichert wird er nie.
     */
    public static function versiegeln(array $inhalt, array $bogen, string $titel, string $name, string $geburtsdatum, int $zeit): array {
        $stift = $inhalt['stift'] ?? [];
        unset($inhalt['stift']);
        if (!$stift) return $inhalt;
        try {
            $s = self::schluessel() ?? throw new \RuntimeException('Schlüssel fehlt');
            $unterschriften = $summen = $text = [];
            foreach ($bogen['bausteine'] as $b) {
                $id = $b['id'];
                if (isset($stift[$id])) {
                    $daten = (string)json_encode($stift[$id], JSON_THROW_ON_ERROR);
                    $h = hash('sha256', $daten);
                    $summen[$id] = substr($h, 0, 16) . '…' . substr($h, -8);
                    $unterschriften[] = ['wer' => mb_substr((string)$b['frage'], 0, 80), 'art' => 'strichverlauf', 'sha256' => $h, 'sdb' => base64_encode($daten)];
                }
                // Was der Patient vor sich hatte und geantwortet hat
                if ($b['typ'] === 'info') $text[] = trim(($b['frage'] ?? '') . "\n" . ($b['text'] ?? ''));
                elseif (array_key_exists($id, $inhalt['antworten'])) $text[] = $b['frage'] . "\n" . ($b['typ'] === 'unterschrift' ? trim(($b['hilfe'] ?? '') . "\nunterschrieben") : Boegen::antwortText($b, $inhalt['antworten'][$id]));
            }
            if (!$unterschriften) return $inhalt;
            $klar = json_encode(['vorgang' => '', 'zeit' => $zeit, 'titel' => $titel, 'patient' => $name, 'geburtsdatum' => $geburtsdatum !== '' ? date('d.m.Y', (int)strtotime($geburtsdatum)) : '',
                'pad' => '', 'text' => implode("\n\n", array_filter($text, static fn($t) => $t !== '')), 'unterschriften' => $unterschriften], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $inhalt['nachweis'] = ['roh' => self::verschluesseln($s, $klar, reset($summen)), 'kennung' => $s['kennung'], 'summen' => $summen];
        } catch (\Throwable $e) {
            error_log('Fragebogen: Strichverlauf nicht verschlüsselt (' . $e::class . '), die Unterschrift ist gespeichert.');
        }
        return $inhalt;
    }

    private static function verschluesseln(array $s, string $klar, string $pruefsumme): string {
        $eigen = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $empf = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::SPKI) . $s['pub']), 64, "\n") . "-----END PUBLIC KEY-----\n");
        if (!$eigen || !$empf) throw new \RuntimeException('Schlüssel');
        $ec = openssl_pkey_get_details($eigen)['ec'];
        $einmal = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $gemeinsam = openssl_pkey_derive($empf, $eigen, 32);
        if ($gemeinsam === false || strlen($gemeinsam) !== 32) throw new \RuntimeException('ECDH');
        $nonce = random_bytes(12);
        $ct = openssl_encrypt($klar, 'aes-256-gcm', hash_hkdf('sha256', $gemeinsam, 32, self::FORMAT . $einmal . $s['pub']), OPENSSL_RAW_DATA, $nonce, $tag, self::FORMAT);
        if ($ct === false) throw new \RuntimeException('AES');
        // „format“ steht vorn und nichts ist verschachtelt: Daran findet stiftdaten.js den Anhang im PDF
        return json_encode(['format' => self::FORMAT, 'kennung' => $s['kennung'], 'pruefsumme' => $pruefsumme, 'empfaenger' => base64_encode($s['pub']), 'einmal' => base64_encode($einmal),
            'nonce' => base64_encode($nonce), 'daten' => base64_encode($ct . $tag)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** Zeile unter der Unterschrift im PDF, '' ohne Nachweis. */
    public static function zeile(array $inhalt, string $id): string {
        $n = $inhalt['nachweis'] ?? null;
        return isset($n['summen'][$id]) ? 'Strichverlauf: verschlüsselt im PDF, Kennung ' . $n['kennung'] . ', Prüfsumme ' . $n['summen'][$id] : '';
    }
}
