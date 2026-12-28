<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Sprachfassungen der Fragebögen mit DeepL (Verbindung „uebersetzung“ der Basis). Es gehen nur Texte der Vorlage an DeepL,
 * nie Antworten oder Patientendaten. Übersetzt wie im Modul Signatur (Platzhalter und Auszeichnung geschützt).
 */
class Deepl {
    /** DeepL-Zielsprachen (Englisch britisch). */
    public const ZIEL = ['en' => 'EN-GB', 'tr' => 'TR', 'ar' => 'AR', 'ru' => 'RU', 'uk' => 'UK', 'pl' => 'PL', 'ro' => 'RO', 'fr' => 'FR', 'it' => 'IT', 'es' => 'ES'];

    /** @param array<string,mixed> $v Verbindung „uebersetzung“ der Basis (api_key, url) */
    public function __construct(private array $v) {}

    public function bereit(): bool { return (string)($this->v['api_key'] ?? '') !== '' && str_starts_with((string)($this->v['url'] ?? ''), 'https://'); }

    /** Klartext mit Platzhaltern und Auszeichnung → XML für DeepL. */
    public static function schuetzen(string $s): string {
        $s = htmlspecialchars($s, ENT_NOQUOTES | ENT_XML1, 'UTF-8');
        $s = preg_replace('/\{\{\s*([a-z_]+)\s*\}\}/u', '<ph>{{$1}}</ph>', $s) ?? $s;
        $s = preg_replace('/\*\*(.+?)\*\*/us', '<b>$1</b>', $s) ?? $s;
        $s = preg_replace('/__(.+?)__/us', '<u>$1</u>', $s) ?? $s;
        return preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/us', '<i>$1</i>', $s) ?? $s;
    }

    /** Antwort von DeepL → wieder Klartext mit Platzhaltern und Auszeichnung. Unbekannte Marken fallen weg. */
    public static function zurueck(string $s): string {
        $s = preg_replace('#<ph>\s*(\{\{[a-z_]+\}\})\s*</ph>#u', '$1', $s) ?? $s;
        $s = str_replace(['<b>', '</b>', '<u>', '</u>', '<i>', '</i>'], ['**', '**', '__', '__', '*', '*'], $s);
        $s = strip_tags($s);
        return html_entity_decode($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Zeilenanfang (Überschrift, Aufzählung, Nummer) abtrennen: [Anfang, Rest]. */
    private static function anfang(string $zeile): array {
        return preg_match('/^(\s*(?:#\s+|[-•]\s+|\d{1,3}\.\s+))(.*)$/us', $zeile, $m) ? [$m[1], $m[2]] : ['', $zeile];
    }

    /**
     * Texte übersetzen (Reihenfolge bleibt). Leere Texte werden nicht geschickt.
     * @param list<string> $texte @return list<string>
     */
    public function texte(array $texte, string $sprache): array {
        if (!isset(self::ZIEL[$sprache])) throw new \InvalidArgumentException('Diese Sprache wird nicht angeboten.');
        if (!$this->bereit()) throw new \RuntimeException('Die Übersetzung ist nicht eingerichtet (Einrichtung → Verbindungen → Übersetzung (DeepL)).');
        $aus = $texte;
        $offen = [];
        foreach ($texte as $i => $t) if (trim($t) !== '') $offen[$i] = self::schuetzen($t);
        foreach (array_chunk($offen, 50, true) as $teil) {
            $felder = ['source_lang' => 'DE', 'target_lang' => self::ZIEL[$sprache], 'tag_handling' => 'xml', 'ignore_tags' => 'ph', 'formality' => 'prefer_more', 'preserve_formatting' => '1'];
            $koerper = http_build_query($felder, '', '&', PHP_QUERY_RFC3986);
            foreach ($teil as $t) $koerper .= '&text=' . rawurlencode($t);
            $a = $this->anfrage($koerper);
            $liste = is_array($a['body']['translations'] ?? null) ? $a['body']['translations'] : null;
            if ($a['status'] !== 200 || $liste === null || count($liste) !== count($teil)) {
                throw new \RuntimeException(match (true) {
                    $a['status'] === 403 => 'DeepL lehnt den Schlüssel ab. Bitte prüfen (Einrichtung → Verbindungen → Übersetzung).',
                    $a['status'] === 456 => 'Das Zeichenkontingent bei DeepL ist für diesen Monat aufgebraucht.',
                    $a['status'] === 429 => 'DeepL ist gerade ausgelastet. Bitte in einer Minute noch einmal versuchen.',
                    default => 'DeepL hat nicht wie erwartet geantwortet (HTTP ' . $a['status'] . ').',
                });
            }
            foreach (array_keys($teil) as $n => $i) $aus[$i] = self::zurueck((string)($liste[$n]['text'] ?? ''));
        }
        return $aus;
    }

    /** @return array{status:int,body:mixed} */
    protected function anfrage(string $koerper): array {
        $roh = '';
        $curl = curl_init(rtrim((string)$this->v['url'], '/') . '/translate');
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Authorization: DeepL-Auth-Key ' . $this->v['api_key'], 'Content-Type: application/x-www-form-urlencoded', 'Accept: application/json', 'User-Agent: praxisherz-fragebogen'],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $c) use (&$roh): int { if (strlen($roh) + strlen($c) > 4 * 1024 * 1024) return 0; $roh .= $c; return strlen($c); }]);
        curl_exec($curl);
        $fehler = curl_errno($curl); $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curl = null;
        if ($fehler) throw new \RuntimeException('DeepL ist nicht erreichbar (cURL ' . $fehler . ').');
        return ['status' => $status, 'body' => json_decode($roh, true)];
    }


    /**
     * Sprachfassung eines Fragebogens erzeugen (alle Texte des deutschen Bogens); die Praxis kann sie danach von Hand verbessern.
     * @return array{titel:string, einleitung:string, bausteine:array<string,array>}
     */
    public function bogen(array $bogen, string $titel, string $sprache): array {
        $texte = [$titel, (string)$bogen['einleitung']];
        $wo = [['titel'], ['einleitung']];
        foreach ($bogen['bausteine'] as $b) {
            if ($b['typ'] === 'ergebnis') continue;
            foreach (Boegen::UEBERSETZBAR as $f) if (($b[$f] ?? '') !== '' && !Abrechnung::luecke((string)$b[$f])) { $texte[] = (string)$b[$f]; $wo[] = [$b['id'], $f]; }
            foreach (Fachbaustein::bezeichnungen($b) as $i => $o) { $texte[] = $o; $wo[] = [$b['id'], 'optionen', $i]; }
        }
        foreach ($bogen['faelle'] ?? [] as $f => $x) foreach ($x as $feld => $t) { $texte[] = (string)$t; $wo[] = ['faelle', $f, $feld]; }
        $neu = $this->texte($texte, $sprache);
        $aus = ['titel' => '', 'einleitung' => '', 'bausteine' => []];
        foreach ($wo as $i => $pfad) {
            $t = trim($neu[$i]);
            if ($pfad[0] === 'titel' || $pfad[0] === 'einleitung') $aus[$pfad[0]] = $t;
            elseif ($pfad[0] === 'faelle') $aus['faelle'][$pfad[1]][$pfad[2]] = $pfad[2] === 'titel' ? mb_substr($t, 0, 80) : $t;
            elseif (isset($pfad[2])) $aus['bausteine'][$pfad[0]]['optionen'][$pfad[2]] = mb_substr($t, 0, 120);
            else $aus['bausteine'][$pfad[0]][$pfad[1]] = $t;
        }
        return $aus;
    }
}
