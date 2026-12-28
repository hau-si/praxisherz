<?php
declare(strict_types=1);
/**
 * Praxisherz: Download-Seite (download.praxisherz.de). Eigener Zielordner der Subdomain, damit die Seite nicht vom Namen in der Adresse abhängt
 * (manche Webspaces geben ihn nicht weiter). Nutzt dasselbe Programm, dieselben Einstellungen (Ordner ../daten) und denselben GitHub-Zugang wie der
 * Lizenzserver, zeigt aber nur die Download-Seite und ihre Dateien – keine Verwaltung, keine Schnittstelle für Praxisserver.
 */
define('PRAXISHERZ_DOWNLOAD_SEITE', true);
require __DIR__ . '/../public/index.php';
