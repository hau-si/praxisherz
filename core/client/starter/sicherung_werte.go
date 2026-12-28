package main

// Häufigkeiten der Werte, die eine Zuordnung noch übersetzen muss (Abstand der DMP-Dokumentation, Stand der Quittung), dazu der Versand je Monat, als Textdatei zum Weitergeben an den Hersteller.
// Nur auf ausdrücklichen Aufruf an diesem Rechner (--sicherung-werte), nie an Praxisherz, nie etwas je Patient.

import (
	"cmp"
	"context"
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strconv"
	"strings"
	"time"
)

const (
	sWerteLauf  = "werte" // Auftrag an den Leseprozess
	sWerteAb    = 10      // seltenere Werte nur als Summe
	sWertLaenge = 50      // wie im Schema der Zuordnung
	sWerteMax   = 5000    // verschiedene Werte: Mehr hat nur eine falsch zugeordnete Spalte
)

var sWerteSpalten = [][3]string{{"dmp", "intervall", "Abstand der Dokumentationen"}, {"dmp_versand", "status", "Stand der Quittung"}}

const sWerteHinweis = "Bitte ansehen und dann an den Hersteller geben. In Praxisherz wird die Datei nicht eingelesen."

func werteDateiName(jetzt time.Time) string {
	return "praxisherz-werte-" + jetzt.Format("20060102") + ".txt"
}

const sWertZeichen = `0-9A-Za-zÄÖÜäöüß!"#%&'()*+,./:;?@\[\\\]_{}-`

var (
	// genau das Muster des Schemas für dmp.intervall und dmp_versand.status (Test): Was die Datei zeigt, muss sich danach zuordnen lassen
	sWertRe  = regexp.MustCompile(`^[` + sWertZeichen + `]([ ` + sWertZeichen + `]{0,48}[` + sWertZeichen + `])?$`)
	sDatumRe = regexp.MustCompile(`[0-9] ?[./-] ?[0-9]{1,2} ?[./-]`)
)

// zeigbar: kurz, nur Buchstaben, Ziffern, Leer- und Satzzeichen, kein Datum und im Ganzen höchstens fünf Ziffern (keine Nummer, auch keine zerlegte)
func zeigbar(s string) bool {
	ziffern := 0
	for _, c := range s {
		if c >= '0' && c <= '9' {
			ziffern++
		}
	}
	return ziffern <= 5 && sWertRe.MatchString(s) && !sDatumRe.MatchString(s)
}

func werteText(titel string, zahl map[string]int64, leer, voll int64) string {
	var s strings.Builder
	selten, seltenZeilen, weg := 0, int64(0), int64(0)
	fmt.Fprintf(&s, "\n%s\n", titel)
	for _, w := range geordnet(zahl, func(a, b string) int { return cmp.Or(cmp.Compare(zahl[b], zahl[a]), strings.Compare(a, b)) }) {
		switch n := zahl[w]; {
		case n < sWerteAb:
			selten, seltenZeilen = selten+1, seltenZeilen+n
		case !zeigbar(w):
			weg += n
		default:
			fmt.Fprintf(&s, "%9d ×  %s\n", n, w)
		}
	}
	for _, x := range []struct {
		n    int64
		text string
	}{{leer, "ohne Wert"}, {weg, "nicht gezeigt (zu lang, ein Datum, mehr als fünf Ziffern oder besondere Zeichen)"}, {voll, "nicht gezählt (zu viele verschiedene Werte, vermutlich die falsche Spalte)"}} {
		if x.n > 0 {
			fmt.Fprintf(&s, "%9d ×  %s\n", x.n, x.text)
		}
	}
	if selten > 0 {
		fmt.Fprintf(&s, "%9d ×  seltener als %d-mal (%d verschiedene)\n", seltenZeilen, sWerteAb, selten)
	}
	return s.String()
}

func werteRechnen(ctx context.Context, werkzeug, datei string, z *sZuordnung, stand time.Time) (string, error) {
	r := neuerRechner(ctx, werkzeug, datei, z, stand)
	if err := r.pruefen(sWerteLauf); err != nil {
		return "", err
	}
	aus := ""
	for _, x := range sWerteSpalten {
		titel := x[2] + " (" + x[0] + "." + x[1] + ")"
		if t := z.Tabellen[x[0]]; t == nil || t.Spalten[x[1]] == "" {
			aus += "\n" + titel + "\n          nicht in der Zuordnung\n"
			continue
		}
		zahl, leer, voll := map[string]int64{}, int64(0), int64(0)
		da, err := r.freiwillig(x[0], x[1], func(z *sZeile) {
			w := strings.TrimSpace(z.text(0))
			_, bekannt := zahl[w]
			switch {
			case w == "":
				leer++
			case bekannt || len(zahl) < sWerteMax:
				if len(w) > 8*sWertLaenge {
					w = w[:8*sWertLaenge] // zu lang bleibt es, der Speicher aber klein
				}
				zahl[w]++
			default:
				voll++
			}
		})
		if err != nil {
			return "", err
		}
		if !da {
			aus += "\n" + titel + "\n          nicht lesbar: Die Tabelle fehlt oder sieht anders aus, als die Zuordnung sagt\n"
			continue
		}
		aus += werteText(titel, zahl, leer, voll)
	}
	wege, err := r.sendeWege()
	return aus + wege, err
}

// Was von einer exportierten Dokumentation in T2med steht
const (
	wSendung    uint8 = 1 << iota // gehört zu einer KIM-Sendung
	wBestaetigt                   // deren Versand ist bestätigt
	wQuittiert                    // Quittung empfangen
	wFehler
)

const sWegeMonate = 9

// sendeWege: je Monat des Exports, wie viele Dokumentationen in einer KIM-Sendung stehen, bestätigt, quittiert oder gescheitert sind. T2med verschickt inzwischen einzeln;
// daran sieht der Hersteller, ob Sendungen und Quittungen noch an derselben Stelle stehen. Kleine Zahlen nur als „unter 10“.
func (r *sRechner) sendeWege() (string, error) {
	const titel = "\nVersand der Dokumentationen je Monat\n"
	t := r.z.Tabellen["dmp"]
	if t == nil || t.Spalten["versand"] == "" || t.Spalten["id"] == "" || r.z.Tabellen["dmp_versand"] == nil || r.z.Tabellen["dmp_versand_dok"] == nil {
		return titel + "          nicht in der Zuordnung\n", nil
	}
	sendung, je := map[sKennung]uint8{}, map[sKennung]int{}
	da, err := r.freiwillig("dmp_versand", "id bestaetigung? fehler? quittung?", func(z *sZeile) {
		if k, ok := kennungAus(z.b(0)); ok {
			w := wSendung
			for i, x := range []uint8{wBestaetigt, wFehler, wQuittiert} {
				if gesetzt(z.b(i + 1)) {
					w |= x
				}
			}
			sendung[k] = w
		}
	})
	if err != nil {
		return "", err
	}
	dok := map[sKennung]uint8{}
	if da {
		if da, err = r.freiwillig("dmp_versand_dok", "versand dok", func(z *sZeile) {
			v, ok := kennungAus(z.b(0))
			d, auch := kennungAus(z.b(1))
			if ok && auch {
				dok[d] |= sendung[v]
				je[v]++
			}
		}); err != nil {
			return "", err
		}
	}
	if !da {
		return titel + "          nicht lesbar: Die Tabelle fehlt oder sieht anders aus, als die Zuordnung sagt\n", nil
	}
	monate, ohne := map[int32]*[5]int64{}, int64(0)
	if da, err = r.freiwillig("dmp", "id versand versandfehler?", func(z *sZeile) {
		if !gesetzt(z.b(1)) {
			ohne++
			return
		}
		m := hTag(z.b(1)) / 100
		if monate[m] == nil {
			monate[m] = new([5]int64)
		}
		k, _ := kennungAus(z.b(0))
		w := dok[k]
		if gesetzt(z.b(2)) {
			w |= wFehler
		}
		monate[m][0]++
		for i, x := range []uint8{wSendung, wBestaetigt, wQuittiert, wFehler} {
			if w&x != 0 {
				monate[m][i+1]++
			}
		}
	}); err != nil || !da {
		return titel + "          nicht lesbar\n", err
	}
	zahl := func(n int64) string {
		if n > 0 && n < sWerteAb {
			return "unter " + strconv.Itoa(sWerteAb)
		}
		return strconv.FormatInt(n, 10)
	}
	var s strings.Builder
	s.WriteString(titel + "  Monat    exportiert  in Sendung   bestätigt    quittiert   mit Fehler\n")
	for i, m := range geordnet(monate, func(a, b int32) int { return cmp.Compare(b, a) }) {
		if i == sWegeMonate {
			break
		}
		monat := "unbekannt"
		if m > 0 {
			monat = fmt.Sprintf("%02d/%d", m%100, m/100)
		}
		x := monate[m]
		fmt.Fprintf(&s, "  %-9s%10s  %10s  %10s  %11s  %11s\n", monat, zahl(x[0]), zahl(x[1]), zahl(x[2]), zahl(x[3]), zahl(x[4]))
	}
	einzeln, mehrere := int64(0), int64(0)
	for _, n := range je {
		if n == 1 {
			einzeln++
		} else {
			mehrere++
		}
	}
	fmt.Fprintf(&s, "  Sendungen mit einer Dokumentation: %s, mit mehreren: %s, nie exportierte Dokumentationen: %s\n", zahl(einzeln), zahl(mehrere), zahl(ohne))
	return s.String(), nil
}

// werteDatei: Häufigkeiten der letzten Sicherung in eine Textdatei
func werteDatei(ctx context.Context, ordner, ziel string, jetzt time.Time, prozesse func() []string) error {
	e, err := letzteLesen(ctx, ordner, sAuftrag{Lieferung: sWerteLauf}, jetzt, prozesse)
	if err != nil {
		return err
	}
	text := ""
	if json.Unmarshal(e.Summen, &text) != nil {
		return sBeschaedigt
	}
	kopf := "Praxisherz-Agent " + version + ", Häufigkeiten vom " + jetzt.Format("02.01.2006") + "\nNur Werte, die mindestens " + strconv.Itoa(sWerteAb) + "-mal vorkommen. Keine Angaben zu einzelnen Patienten.\n"
	if err := schreibeAtomar(ziel, []byte(strings.ReplaceAll(kopf+text, "\n", "\r\n")), 0o600); err != nil {
		return errDateiZiel
	}
	return nil
}

// alsPersonZurueck: Mit sudo gestartet, gehört die Datei der Person, sonst könnte sie sie nicht öffnen.
func alsPersonZurueck(ziel string) bool {
	uid, e1 := strconv.Atoi(os.Getenv("SUDO_UID"))
	gid, e2 := strconv.Atoi(os.Getenv("SUDO_GID"))
	return e1 != nil || e2 != nil || os.Lchown(ziel, uid, gid) == nil
}
