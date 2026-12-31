<?php
declare(strict_types=1);
// Vorschau-Daten des QM-Moduls: Schwarzes Brett, Diskussion mit Umfrage, Wissen, Markierungen, Gefährdungsbeurteilung, Fortbildung mit Lesepfad, Wundstandard und T2med-Vorlage.
// Wird von init.php geladen. Alles erfunden; die Wundauflagen sind Platzhalter ohne fachliche Aussage.
use PraxisherzQm\{Brett, Diskussion, Dokumente, Gefaehrdung, Kuehl, Lektionen, Lesepfade, Teamecke, Vorlagen, Wissen, Wunde};

$qnZone = date_default_timezone_get();
date_default_timezone_set('Europe/Berlin');   // wie im Betrieb
if (Wissen::liste() === []) {
    $qnTag = static fn(int $in): string => date('Y-m-d', (int)strtotime(($in >= 0 ? '+' : '') . $in . ' days'));
    $qnEB = ['login' => 'anna', 'name' => 'Dr. med. Erika Beispiel'];
    $qnBen = ['login' => 'ben', 'name' => 'Ben Beispiel'];
    $qnLeute = [$qnEB, $qnBen, ['login' => 'carla', 'name' => 'Carla Muster'], ['login' => 'dana', 'name' => 'Dana Beispiel'], ['login' => 'emil', 'name' => 'Emil Muster']];
    $qnLeute = array_map(static fn(array $p): array => $p + ['gruppen' => []], $qnLeute);
    Brett::anlegen(['titel' => 'Weihnachtsfeier am 18.', 'text' => 'Treffpunkt 18 Uhr vor der Praxis. Bitte bis Freitag sagen, wer mitkommt.', 'bis' => $qnTag(20)], $qnEB, true);
    Brett::anlegen(['titel' => 'Neue Schließzeiten der Tiefgarage', 'text' => 'Ab sofort schließt das Tor um 20 Uhr.', 'bis' => $qnTag(30), 'lesen' => '1', 'lesen_bis' => $qnTag(5)], $qnEB, true);
    Brett::anlegen(['titel' => 'Obstkorb für die Teeküche?', 'text' => 'Ich würde mich darum kümmern.', 'bis' => $qnTag(14)], $qnBen, false);
    $qnVon = static fn(string $l): array => array_values(array_filter($qnLeute, static fn(array $p): bool => $p['login'] === $l))[0];
    foreach ([['carla', 'dana', 'für die Ruhe am vollen Montag'], ['ben', 'g:alle', 'für das schnelle Aufräumen nach dem Wasserschaden'], ['dana', 'ben', 'fürs Reparieren der Kaffeemaschine'], ['emil', 'carla', 'fürs geduldige Erklären im Labor'], ['ben', 'anna', 'für den Kuchen']] as [$a, $b, $c]) Teamecke::danken(['an' => $b, 'text' => $c], $qnLeute, $qnVon($a));
    Teamecke::amtSetzen(['login' => 'dana', 'bis' => $qnTag(120)], $qnLeute);
    Teamecke::wocheNeu(['frage' => 'Welcher Ort in der Nähe wird völlig unterschätzt?'], $qnVon('dana'));
    foreach (['ben' => 'Der kleine See hinter dem Bahnhof.', 'emil' => 'Die Eisdiele am Markt.'] as $a => $b) Teamecke::antworten((int)Teamecke::aktuelle('woche')['id'], $b, $qnVon($a));
    Teamecke::ratenNeu(['vorrat' => (string)array_values(array_filter(Teamecke::vorrat(), static fn(array $v): bool => $v['art'] === 'wissen'))[0]['id'], 'gewinn' => 'ein Kaffee nach Wahl', 'bis' => $qnTag(9)], $qnVon('dana'));
    Teamecke::antworten((int)Teamecke::aktuelle('raten')['id'], '180', $qnVon('ben'));
    Teamecke::zielNeu(['titel' => 'Alle Mitteilungen rechtzeitig gelesen', 'belohnung' => 'Pizza am Freitag', 'art' => 'lesen']);
    Teamecke::steckSpeichern(['als' => 'Auszubildender seit August', 'freue' => 'Blutdruck messen und mit Leuten reden', 'weiss' => 'Ich spiele Tuba.'], $qnVon('emil'));
    $qnD = Diskussion::beginnen(['titel' => 'Blutabnahme schon ab 7 Uhr?', 'text' => 'Viele fragen nach Terminen vor der Arbeit. Lohnt sich das für uns?'], $qnBen);
    Diskussion::schreiben($qnD, 'Ich könnte dienstags und donnerstags früher anfangen.', ['login' => 'carla', 'name' => 'Carla Muster']);
    Diskussion::umfrageNeu($qnD, ['frage' => 'An welchen Tagen?', 'antworten' => "Dienstag und Donnerstag\nJeden Tag\nGar nicht"], 'ben', false);
    Wissen::speichern(0, ['titel' => 'Neue Empfehlung zur Händedesinfektion', 'text' => 'Beispieltext: Die Fachgesellschaft hat ihre Empfehlung überarbeitet.', 'fuer_uns' => 'Wir ändern nichts am Ablauf. Der Aushang wird ausgetauscht.', 'quelle' => 'Beispiel-Fachgesellschaft', 'link' => 'https://example.org/hygiene', 'pruefen' => $qnTag(200)], $qnBen);
    Wissen::speichern(0, ['titel' => 'Änderung bei Heilmitteln', 'text' => 'Beispieltext: Ab dem nächsten Quartal gilt ein neues Formular.', 'fuer_uns' => 'Alte Formulare aufbrauchen, neue sind bestellt.', 'quelle' => 'Beispiel-Rundschreiben', 'pruefen' => $qnTag(-3)], $qnBen);
    foreach ([['Rückruf', 'Wenn jemand zurückgerufen werden will', 'Nach dem Gespräch', 'alle'], ['Formular fehlt', 'Wenn eine Unterschrift fehlt', 'Sobald sie da ist', 'Empfang']] as [$n, $a, $b, $c]) Wissen::markierungSpeichern(0, ['name' => $n, 'wann' => $a, 'weg' => $b, 'wer' => $c]);
    $qnG = Gefaehrdung::speichern(0, ['titel' => 'Labor und Blutabnahme'], $qnBen, ['gefaehrdung' => true]);
    foreach ([['Stich an benutzten Kanülen', 3, 'Abwurfbehälter an jedem Platz'], ['Spritzer von Desinfektionsmittel', 2, 'Schutzbrille hängt am Spülplatz'], ['Kabel am Boden', 1, 'Kabelbrücke verlegt']] as [$n, $x, $y]) Gefaehrdung::punktSpeichern($qnG, 0, ['gefaehrdung' => $n, 'risiko' => (string)$x, 'getan' => $y], $qnBen, ['gefaehrdung' => true]);
    $qnP = array_values(array_filter(Gefaehrdung::punkte(Gefaehrdung::eine($qnG)), static fn(array $p): bool => (int)$p['risiko'] === 3))[0];
    Gefaehrdung::massnahme((int)$qnP['id'], 0, ['titel' => 'Sicherheitskanülen für alle Räume bestellen', 'zustaendig' => 'Ben Beispiel', 'pruefung' => $qnTag(10)], $qnBen, ['gefaehrdung' => true]);
    Gefaehrdung::freigeben($qnG, $qnTag(365), Gefaehrdung::stand(Gefaehrdung::eine($qnG)), $qnEB, ['vidieren' => true]);
    $qnL = Lektionen::speichern(0, ['titel' => 'Blutabnahme vorbereiten', 'text' => "Vor jeder Abnahme zwei Merkmale abfragen: Name und Geburtsdatum.\n\nErst danach Röhrchen beschriften.", 'praxis' => '1', 'monate' => '12'], $qnBen);
    Lektionen::frageSpeichern($qnL, ['frage' => 'Wie viele Merkmale fragen Sie ab?', 'antwort' => ['eines', 'zwei', 'keines'], 'richtig' => ['1']]);
    Lektionen::frageSpeichern($qnL, ['frage' => 'Was gehört aufs Röhrchen?', 'antwort' => ['Name', 'Geburtsdatum', 'Telefonnummer'], 'richtig' => ['0', '1']]);
    Lektionen::freischalten($qnL, true);
    Lektionen::freischalten($qnT = Lektionen::speichern(0, ['titel' => 'Am Telefon freundlich bleiben', 'text' => 'Beispieltext mit drei Sätzen für den Anfang eines Gesprächs.', 'monate' => '0'], $qnBen), true);
    Lektionen::theorie($qnT, [], Lektionen::marke([]), ['login' => 'carla', 'name' => 'Carla Muster']);
    Lektionen::praxis($qnL, 'dana', $qnLeute, $qnBen);
    $qnW = Lesepfade::speichern(0, ['titel' => 'Die ersten vier Wochen', 'gruppe' => 'azubi', 'hinweis' => 'Der Reihe nach. Fragen sammeln wir freitags.']);
    foreach (array_slice(Dokumente::liste([], false), 0, 3) as $d) Lesepfade::schrittDazu($qnW, 'dokument-' . $d['id'], $qnLeute, $qnBen);
    Lesepfade::schrittDazu($qnW, 'lektion-' . $qnL, $qnLeute, $qnBen);
    Lesepfade::zuweisen($qnW, 'emil', $qnTag(28), $qnLeute, $qnBen);
    Kuehl::einstSetzen('wunde_an', '1');
    foreach ([['Auflage A (Beispiel)', ['schwarz', 'gelb'], ['wenig'], 'täglich'], ['Auflage B (Beispiel)', ['gelb', 'rot'], ['mittel', 'viel'], 'alle 2 Tage'], ['Auflage C (Beispiel)', ['rot', 'rosa'], ['wenig', 'mittel'], 'alle 3 Tage']] as $i => [$n, $g, $x, $z])
        Wunde::speichern(0, ['name' => $n, 'grund' => $g, 'exsudat' => $x, 'wechsel' => $z, 'produkt' => 'Beispielprodukt ' . ($i + 1), 'pzn' => $i === 0 ? '12345678' : '', 'begruendung' => 'Wundgrund {grund}, Exsudat {exsudat}: {auflage}, {produkt}.']);
    Wunde::warnSpeichern("Beispiel:\nFieber oder Schüttelfrost\nRötung breitet sich aus\nstarke neue Schmerzen", Wunde::vorher(['text' => ''], ['text']));
    Wunde::freigeben(Wunde::stand(), $qnEB);
    $qnV = Vorlagen::anlegen(['titel' => 'Kurzbrief an die Facharztpraxis', 'anfang' => 'arzt'], $qnBen);
    Vorlagen::freigeben($qnV, Vorlagen::stand(Vorlagen::eine($qnV)), $qnEB);
    Vorlagen::anlegen(['titel' => 'Brief zum Recall', 'anfang' => 'patient'], $qnBen);
}
date_default_timezone_set($qnZone);
