package main

// Zuordnung, die ein Admin von Hand in Praxisherz hochgeladen hat (docs/LIZENZ.md, „Von Hand hochgeladen“). Sie trägt keine Unterschrift des Herstellers.
// Dass sie von Hand kommt, stellt dieser Rechner selbst fest: Unterschrieben ist nur, was paketOeffnen mit dem Schlüssel des Herstellers geprüft hat.
// Ein übernommener Praxisserver kann so eine Datei anbieten. Deshalb: nie Ordner oder Programme darin, immer nur ein Angebot, das Fenster öffnet nur ein Mensch hier,
// und eine abgelehnte Datei kommt nicht wieder.

import (
	"encoding/base64"
	"encoding/json"
	"errors"
	"path/filepath"
	"slices"
	"strings"
	"time"
)

const (
	sHandFormat      = "praxisherz-zuordnung-hand-1"
	sDateiAbgelehnt  = "sicherung-abgelehnt.json" // Prüfsummen der hier abgelehnten Dateien
	sAbgelehntPause  = time.Hour                  // danach frühestens die nächste, andere Datei
	sAbgelehntHoechs = 3                          // danach nimmt dieser Rechner keine mehr an, bis jemand hier selbst eine Datei auswählt
	sHandHolen       = time.Minute                // so oft höchstens holen, auch wenn Praxisherz ständig eine andere nennt
	sSummenArt       = "praxisherz-auswertung-summen"
)

// handOeffnen: nicht unterschrieben, aber derselbe Aufbau. Angaben zu diesem Rechner (Ordner, Programm, Uhrzeiten) sind hier nie erlaubt: Die gehen den eigenen,
// strenger geprüften Weg (sicherung_server.go).
func handOeffnen(inhalt64 string) (*sHPaket, error) {
	inhalt, err := base64.StdEncoding.DecodeString(inhalt64)
	if err != nil {
		return nil, errPaketAufbau
	}
	z, err := zuordnungLesen(inhalt)
	if err != nil || z.Eigen != (sOrt{}) || len(z.EigenZeiten) > 0 {
		return nil, errPaketAufbau
	}
	return &sHPaket{Hand: true, Fassung: z.Fassung, Pruef: pruefVoll(inhalt), roh: inhalt, z: z}, nil
}

// pruefKurz: wie auf der Seite in Praxisherz (ZuordnungDatei::kurz), zum Vergleichen
func pruefKurz(pruef string) string {
	return pruef[:4] + " " + pruef[4:8] + " " + pruef[8:12] + " " + pruef[12:16]
}

type sAbgelehnt struct {
	Pruef []string `json:"pruef"`
	Zeit  int64    `json:"zeit"`
}

func abgelehntLaden(ordner string) (n sAbgelehnt) {
	if b, err := dateiKlein(filepath.Join(ordner, sDateiAbgelehnt), 16*1024); err == nil {
		_ = json.Unmarshal(b, &n)
	}
	return n
}

// grund: warum diese Datei hier nicht angenommen wird; leer = sie darf
func (n sAbgelehnt) grund(pruef string, jetzt time.Time) string {
	seit := jetzt.Sub(time.Unix(n.Zeit, 0))
	switch {
	case slices.Contains(n.Pruef, pruef):
		return "abgelehnt"
	case len(n.Pruef) >= sAbgelehntHoechs:
		return "gesperrt"
	case len(n.Pruef) > 0 && seit >= 0 && seit < sAbgelehntPause:
		return "pause"
	}
	return ""
}

// ablehnbar: Bei einer Datei von Hand gibt es drei Antworten: Ja, Nein (wird gemerkt) und später.
func (v *sVorschlag) ablehnbar() bool { return v.paket != nil && v.paket.Hand }

// ablehnen merkt sich das Nein. Weg nimmt der Dienst die Datei bei der nächsten Abfrage; angeboten wird sie schon jetzt nicht mehr.
func (v *sVorschlag) ablehnen(jetzt time.Time) (string, error) {
	n := abgelehntLaden(v.ordner)
	if !slices.Contains(n.Pruef, v.paket.Pruef) {
		n.Pruef = append(n.Pruef, v.paket.Pruef)
	}
	n.Zeit = jetzt.Unix()
	b, _ := json.Marshal(n)
	if err := schreibeGeheim(filepath.Join(v.ordner, sDateiAbgelehnt), b); err != nil {
		return "", errors.New("Das Nein ließ sich nicht speichern. Eingespielt ist nichts.")
	}
	protokoll(v.ordner, "T2med-Sicherung: von Hand hochgeladene Zuordnung %s abgelehnt", v.paket.Pruef[:16])
	return "Abgelehnt, nichts geändert. Diese Datei wird hier nicht noch einmal angeboten.", nil
}

// handText steht im Fenster ganz oben, noch vor den Angaben zur Datensicherung.
func handText(p *sHPaket) string {
	return "ACHTUNG: Diese Zuordnung wurde VON HAND in Praxisherz hochgeladen. Sie ist NICHT vom Hersteller unterschrieben.\n\n" +
		"Fassung " + fassungText(p.Fassung) + ", Prüfsumme: " + pruefKurz(p.Pruef) + "\n\n" +
		"Stimmen Sie nur zu, wenn jemand aus Ihrer Praxis die Datei selbst hochgeladen hat und sie vom Hersteller von Praxisherz kommt. In Praxisherz muss dieselbe Prüfsumme stehen (Einrichtung → T2med → Zahlen aus T2med). " +
		"Eine falsche Datei kann andere Angaben aus T2med weitergeben, als unten steht.\n\n"
}

const sHandFrage = "Ja = einspielen. Nein = ablehnen, diese Datei wird hier nicht noch einmal angeboten. "

// istSummen: Verwechslung mit der Datei, die dieser Agent selbst speichert (--sicherung-datei)
func istSummen(anfang []byte) bool { return strings.Contains(string(anfang), `"`+sSummenArt+`"`) }

var errSummen = errors.New("Das ist die Datei mit den Summen, nicht die Zuordnungsdatei. Bitte in Praxisherz unter Auswertung → Einlesen hineinziehen.")
