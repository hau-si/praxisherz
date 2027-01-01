<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $hier = '/personal/einstellungen';
        $f = pe_modul()->fristen();
        $pdo = Speicher::pdo();
        $sql = static fn(string $s): \Closure => static fn() => $pdo->query($s, \PDO::FETCH_NUM);
        $jahre = $f->wert('zeiten', Zeiten::fristBisher());
        $monate = $f->wert('lehre_ohne_zusage') === 183 ? '6 Monaten' : $f->text('lehre_ohne_zusage', null, true);      // wie im Einwilligungstext der Homepage
        $an = Fristen::mailAdressen();
        $urlaub = Urlaub::einstellung('urlaub_mail') === '1';
        return ['fristen' => [
            $f->auskunft('zeiten', Zeiten::fristBisher(), static fn() => self::zeiten($pdo), null, $jahre === null ? null : $jahre . ' vollen Jahren'),
            $f->auskunft('bewerbungen', null, $sql("SELECT b.abgesagt, 1000 + LENGTH(b.nachricht) + (SELECT COALESCE(SUM(d.groesse), 0) FROM bewerbung_dateien d WHERE d.bewerbung = b.id) FROM bewerbungen b WHERE b.stand = 'abgesagt' AND b.abgesagt > 0"),
                null, Bewerbungen::fristText()),
            $f->auskunft('lehrpraxis', null, static fn() => self::lehre(true)),
            $f->auskunft('lehre_ohne_zusage', null, static fn() => self::lehre(false), null, $monate . ' (ab Absage oder Wunschzeitraum), sonst 1 Jahr'),
            $f->auskunft('verdacht', null, self::verdacht(...)),
            $f->auskunft('antraege', null, $sql("SELECT e_zeit, 300 + LENGTH(was) + LENGTH(antwort) FROM antraege WHERE status <> 'offen'"), null, $f->wert('antraege') === 1 ? 'einem Jahr (ab der Entscheidung)' : null),
            $f->auskunft('verbandbuch', null, $sql('SELECT v.erstellt, 200 + LENGTH(v.inhalt) + (SELECT COALESCE(SUM(200 + LENGTH(z.inhalt)), 0) FROM verbandbuch_zusatz z WHERE z.eintrag = v.id) FROM verbandbuch v')),
            ['was' => 'Meldung an Telefon und Dokumente, wer fehlt (nur Anmeldename)', 'nach' => 'dem jeweiligen Tag', 'link' => ''],
            ['was' => 'Meldung an die Basis: Qualifikationen für Hausbesuche (nur Anmeldename)', 'nach' => 'dem Austritt', 'link' => ''],
            ['was' => 'Personalakten, Verträge, Dokumente', 'nach' => '', 'link' => '']], 'ki' => [],
            'mails' => [['was' => 'Fristen (Nachweise, Verträge, Gespräche)', 'an' => $an, 'noetig' => true, 'link' => $hier . '#erinnerungen'],
                ['was' => 'Neuer Urlaubsantrag', 'an' => $urlaub ? $an : [], 'noetig' => $urlaub, 'hinweis' => $urlaub ? '' : 'ausgeschaltet', 'link' => $hier . '#urlaub'],
                ['was' => 'Eingangsbestätigung einer Bewerbung', 'an' => [], 'noetig' => false, 'hinweis' => Bewerbungen::autoEingang() ? 'geht an die Person, die sich bewirbt' : 'ausgeschaltet', 'link' => '/personal/team?ansicht=bewerbungen']]];
    }

    /** Platzbedarf der Zeiterfassung: gezählt werden die Arbeitszeiten, zum Platz gehören auch Pausen, Rohbuchungen und Änderungsprotokoll. */
    private static function zeiten(\PDO $pdo): \Generator {
        yield from $pdo->query("SELECT CAST(strftime('%s', tag) AS INTEGER), 300 * COUNT(*), COUNT(*) FROM zeiten GROUP BY tag", \PDO::FETCH_NUM);
        foreach (['zeit_roh' => ['wann', '250'], 'zeit_aenderungen' => ['wann', '300 + LENGTH(grund) + LENGTH(vorher) + LENGTH(nachher)']] as $t => [$wann, $b]) {
            yield from $pdo->query("SELECT MIN($wann), SUM($b), 0 FROM $t GROUP BY $wann / 86400", \PDO::FETCH_NUM);
        }
    }

    /**
     * Personen der Lehrpraxis, die von selbst gelöscht werden, mit ihren Dokumenten: $zusage = nach einem geplanten oder geleisteten Praktikum, sonst Bewerbungen ohne Zusage.
     * Was nie gelöscht wird (von Hand eingetragen, ohne Zeitraum), zählt nicht mit. Gezählt wird ab dem Ende des Zeitraums, der Absage oder dem Eingang.
     */
    private static function lehre(bool $zusage): \Generator {
        foreach (Speicher::pdo()->query("SELECT p.id, p.quelle, p.login, p.name, p.zeit, p.zusage, p.geschlossen, (SELECT MAX(bis) FROM lehr_zeiten z WHERE z.person = p.id AND z.status IN ('geplant', 'geleistet')) AS fest,
            (SELECT MAX(bis) FROM lehr_zeiten z WHERE z.person = p.id AND z.status = 'anfrage') AS wunsch, (SELECT COALESCE(SUM(groesse), 0) FROM lehr_dokumente d WHERE d.person = p.id) AS b FROM lehr_personen p", \PDO::FETCH_ASSOC) as $p) {
            $fest = (string)($p['fest'] ?? '') !== '' ? (string)$p['fest'] : ((int)$p['zusage'] > 0 ? (string)($p['wunsch'] ?? '') : '');
            if (($fest !== '') !== $zusage || (!$zusage && Lehrpraxis::herkunft($p) === '')) continue;
            $ab = $zusage ? $fest : (string)($p['wunsch'] ?? '');
            yield [max($zusage ? 0 : (int)$p['zeit'], (int)$p['geschlossen'] * ($zusage ? 0 : 1), $ab === '' ? 0 : (int)strtotime($ab . ' 12:00:00')), 1000 + (int)$p['b']];
        }
    }

    private static function verdacht(): \Generator {
        foreach (Speicher::pdo()->query('SELECT zeit, 300 + LENGTH(daten), kennung, dateien FROM verdacht', \PDO::FETCH_NUM) as [$zeit, $b, $kennung, $dateien]) {
            foreach (array_keys(json_decode((string)$dateien, true) ?: []) as $i) $b += (int)@filesize(Verdacht::ordner() . '/' . $kennung . '-' . $i . '.pdf');
            yield [(int)$zeit, $b];
        }
    }
}
