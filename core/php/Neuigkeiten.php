<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * „Was ist neu“ auf der Startseite: kurze, von Hand geschriebene Hinweise in Alltagssprache (core/neuigkeiten.json, neueste zuerst),
 * nicht die technischen Release-Notizen. Je Konto merkt sich die Basis die zuletzt gelesene Version.
 */
final class Neuigkeiten {
    /** @var list<array{version:string,punkte:list<array{titel:string,text:string,link:string,modul:string}>}> */
    private array $liste = [];

    public function __construct(string $datei) {
        $roh = json_decode((string)@file_get_contents($datei), true);
        foreach (is_array($roh) ? $roh : [] as $e) {
            $version = is_string($e['version'] ?? null) ? $e['version'] : '';
            if (!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(-beta\.[0-9]+)?$/D', $version)) continue;
            $punkte = [];
            foreach (is_array($e['punkte'] ?? null) ? $e['punkte'] : [] as $p) {
                $titel = is_string($p['titel'] ?? null) ? trim($p['titel']) : '';
                if ($titel === '') continue;
                $link = is_string($p['link'] ?? null) && preg_match('#^/[A-Za-z0-9/_?=&\#.-]{0,120}$#D', $p['link']) && !str_starts_with($p['link'], '//') ? $p['link'] : '';
                $punkte[] = ['titel' => mb_substr($titel, 0, 80), 'text' => mb_substr(is_string($p['text'] ?? null) ? trim($p['text']) : '', 0, 300), 'link' => $link,
                    'modul' => is_string($p['modul'] ?? null) ? $p['modul'] : ''];
            }
            if ($punkte) $this->liste[] = ['version' => $version, 'punkte' => $punkte];
        }
        usort($this->liste, fn($a, $b) => version_compare($b['version'], $a['version']));
    }

    /** Neueste Version mit Hinweisen (leer, wenn es keine gibt). */
    public function stand(): string { return $this->liste[0]['version'] ?? ''; }

    /**
     * Hinweise, die nach $gelesen dazukamen (ohne Angabe nur die der jüngsten Version mit passenden Hinweisen), höchstens $max. $module: Modul-IDs, auf die das Konto
     * Zugriff hat; dazu seine Rechte der Basis als „core:<recht>“; Punkte mit modul = „admin“ sieht nur die Verwaltung, Punkte ohne Modul alle.
     * @param list<string> $module
     * @return list<array{titel:string,text:string,link:string,modul:string}>
     */
    public function seit(?string $gelesen, array $module, bool $admin, int $max = 8): array {
        $out = [];
        $ohne = $gelesen === null || $gelesen === '';
        foreach ($this->liste as $e) {
            // Ohne Merker: die jüngste Version, die für dieses Konto überhaupt etwas enthält (nicht die ganze Geschichte).
            if ($ohne ? $out !== [] : version_compare($e['version'], $gelesen, '<=')) break;
            foreach ($e['punkte'] as $p) {
                if ($p['modul'] === 'admin' ? !$admin : ($p['modul'] !== '' && !in_array($p['modul'], $module, true))) continue;
                $out[] = $p;
                if (count($out) >= $max) return $out;
            }
        }
        return $out;
    }
}
