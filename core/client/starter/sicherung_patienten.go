package main

// Lieferungen in Teilen aus der Datensicherung: „verzeichnis“ (sicherung_verzeichnis.go), „hinweise“ (sicherung_hinweise.go), „rechnungen“ (sicherung_rechnungen.go). Hier steht, was sie brauchen:
// Teile und Verschlüsselung, Stand der HZV-Teilnahme, bereinigte Texte. Patientendaten verlassen den Leseprozess nur verschlüsselt.
// Formate: core/t2med/verzeichnis.schema.json, modules/auswertung/lib/hinweise.schema.json; Regeln: docs/MODUL-SCHNITTSTELLE.md.

import (
	"cmp"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"maps"
	"slices"
	"strconv"
	"strings"
	"time"
	"unicode"
	"unicode/utf8"
)

const (
	sTeileMax    = 200
	sTeilGroesse = 900_000  // Bytes vor dem Packen; hält jedes Paket unter sPaketMax
	sPaketeMax   = 48 << 20 // Zeichen aller Pakete zusammen
)

// sLieferung: Kopf jedes Teils, Zusätze nur im ersten und ein fertiges JSON-Objekt je Patient, nach Nummer geordnet.
type sLieferung struct {
	art       string // wie in „erlaubt“
	feld      string // Name der Liste, leer = patienten
	kopf      map[string]any
	erster    map[string]any
	patienten []json.RawMessage
	jeTeil    int
}

// ergebnis: Prüfwert des Inhalts ohne den Zeitpunkt der Sicherung. Gleich heißt: Es hat sich nichts geändert.
func (l *sLieferung) ergebnis(quartal string) string {
	k := maps.Clone(l.kopf)
	delete(k, "stand")
	k["quartal"] = quartal                      // im neuen Quartal gilt auch Gleiches als neu
	kopf, _ := json.Marshal([]any{k, l.erster}) // Schlüssel sortiert
	h := sha256.New()
	h.Write(kopf)
	for _, p := range l.patienten {
		h.Write([]byte("\n"))
		h.Write(p)
	}
	return hex.EncodeToString(h.Sum(nil))[:16]
}

// schneiden teilt die Patienten auf: höchstens jeTeil und nicht zu groß für ein Paket.
func (l *sLieferung) schneiden() ([][]json.RawMessage, error) {
	kopf, _ := json.Marshal(l.erster)
	je, von, groesse := [][]json.RawMessage{}, 0, len(kopf)
	for i, p := range l.patienten {
		if i-von == l.jeTeil || i > von && groesse+len(p) > sTeilGroesse {
			je = append(je, l.patienten[von:i])
			von, groesse = i, 0
		}
		groesse += len(p) + 1
	}
	if je = append(je, l.patienten[von:]); len(je) > sTeileMax {
		return nil, sGrenze
	}
	return je, nil
}

// teil: das fertige JSON des Teils nr
func (l *sLieferung) teil(je [][]json.RawMessage, nr int) ([]byte, error) {
	k := maps.Clone(l.kopf)
	feld := l.feld
	if feld == "" {
		feld = "patienten"
	}
	k["nr"], k["von"], k[feld] = nr, len(je), append([]json.RawMessage{}, je[nr-1]...)
	if nr == 1 {
		maps.Copy(k, l.erster)
	}
	b, err := json.Marshal(k)
	if err != nil {
		return nil, sWerte
	}
	if len(b) > sKlarMax {
		return nil, sGrenze
	}
	return b, nil
}

// pakete verschlüsselt alle Teile für genau diesen Lauf.
func (l *sLieferung) pakete(a sAntwort) ([]*sPaket, error) {
	je, err := l.schneiden()
	if err != nil {
		return nil, err
	}
	aus, gesamt := make([]*sPaket, len(je)), 0
	for i := range je {
		b, err := l.teil(je, i+1)
		if err != nil {
			return nil, err
		}
		if aus[i], err = paketBauen(b, a, fmt.Sprintf("%s|%d|%d", l.art, i+1, len(je))); err != nil {
			return nil, sGrenze
		}
		if gesamt += len(aus[i].Ct); gesamt > sPaketeMax {
			return nil, sGrenze
		}
	}
	return aus, nil
}

// geordnet: Schlüssel in fester Reihenfolge, nie nil
func geordnet[K comparable, V any](m map[K]V, vor func(a, b K) int) []K {
	l := make([]K, 0, len(m))
	for k := range m {
		l = append(l, k)
	}
	slices.SortFunc(l, vor)
	return l
}

func standText(t time.Time) string { return t.UTC().Format("2006-01-02T15:04:05Z") }
func tagText(t int32) string       { return fmt.Sprintf("%04d-%02d-%02d", t/10000, t/100%100, t%100) }

// kasse7: letzte sieben Stellen einer Kassennummer (mit neun oder sieben Stellen gespeichert), 0 = keine
func kasse7(b []byte) int32 {
	if len(b) < 7 || len(b) > 9 {
		return 0
	}
	n, err := strconv.ParseInt(string(b[len(b)-7:]), 10, 32)
	if err != nil || n < 0 {
		return 0
	}
	return int32(n)
}

// saubererText: Umbrüche und mehrfache Leerzeichen weg; zu lang oder unlesbar = leer
func saubererText(s string, max int) string {
	if !utf8.ValidString(s) {
		return ""
	}
	s = strings.Join(strings.FieldsFunc(s, func(c rune) bool { return unicode.IsSpace(c) || unicode.IsControl(c) }), " ")
	if utf8.RuneCountInString(s) > max {
		return ""
	}
	return s
}

// sNummern: Patientennummern; eine doppelt vergebene gilt für niemanden.
type sNummern struct {
	nr         map[int32]int64
	wem        map[int64]int32
	doppelt    map[int64]bool
	fehl, zahl int64
}

func neueNummern() *sNummern {
	return &sNummern{nr: map[int32]int64{}, wem: map[int64]int32{}, doppelt: map[int64]bool{}}
}

// text: für die Meldung, wenn zu vieles nicht passt
func (n *sNummern) fehlText() string {
	return fmt.Sprintf("%d × Patientennummer doppelt oder unlesbar (von %d)", n.fehl, n.zahl)
}

func (n *sNummern) dazu(p int32, z *sZeile, spalte int) bool {
	n.zahl++
	x, da, ok := z.ganz(spalte)
	if !da {
		return false
	}
	if !ok || x < 1 || x > 999_999_999_999 {
		n.fehl++
		return false
	}
	if alt, da := n.wem[x]; da || n.doppelt[x] {
		if da {
			delete(n.nr, alt)
			delete(n.wem, x)
		}
		n.doppelt[x] = true
		n.fehl++
		return false
	}
	n.nr[p], n.wem[x] = x, p
	return true
}

func (n *sNummern) text(p int32) string { return strconv.FormatInt(n.nr[p], 10) }

// ---- HZV-Teilnahme ----

type sHzvStand struct {
	v, stand      string // aktiv | vertretung | bestaetigt | nicht
	quartal, seit int32  // seit = erstes Quartal der ununterbrochenen Reihe (nur aktiv)
	beginn, ende  int32
}

type sMeldung struct {
	patient int32
	v       string // Vertrag ohne Fassung, leer = unbekannt
	q       int32
	stand   uint8
}

// Rang bei mehreren Fassungen desselben Vertrags im selben Quartal: der größere gilt.
const (
	mNicht uint8 = iota + 1
	mOffen
	mVertretung
	mAktiv
)

type sTeilnahmen struct {
	r        *sRechner
	quartal  int32
	meldung  map[int32][]sMeldung // je Patient, nach Vertrag und Quartal
	vertrage map[int32][]int32    // Patient → seine Verhältnisse
}

// teilnahmenLesen: gespeicherter Stand je Quartal. Ein laufender Vertrag allein ist keine Teilnahme.
func (r *sRechner) teilnahmenLesen() (*sTeilnahmen, error) {
	name := map[string]string{}
	if err := r.lesen("hzvname", "nummer name", func(z *sZeile) {
		if s := sFassungRe.ReplaceAllString(z.text(1), ""); len(s) <= 40 && sVertragRe.MatchString(s) {
			name[z.text(0)] = s
		}
	}); err != nil {
		return nil, err
	}
	t := &sTeilnahmen{r: r, quartal: quartalVon(r.heute), meldung: map[int32][]sMeldung{}, vertrage: map[int32][]int32{}}
	for i := range r.vertrag {
		if p := r.vertrag[i].patient; p >= 0 {
			t.vertrage[p] = append(t.vertrage[p], int32(i))
		}
	}
	stand := map[string]uint8{"aktiv": mAktiv, "vertretung": mVertretung, "nicht": mNicht}
	err := r.lesen("teilnahme", "patient quartal nummer stand", func(z *sZeile) {
		k, da := kennungAus(z.b(0))
		q := r.quartalAusZahl(z, 1)
		if !da || q == 0 || q > t.quartal {
			return
		}
		m := sMeldung{patient: r.patientNr(k), v: name[z.text(2)], q: q, stand: mOffen}
		if s := stand[r.z.Werte["teilnahme.stand"][z.text(3)]]; s > 0 {
			m.stand = s
		}
		t.meldung[m.patient] = append(t.meldung[m.patient], m)
	})
	return t, err
}

// fuer: Stand je Vertrag; ok = false: beantragt oder nicht zu deuten, dann ist die Angabe nicht bekannt.
func (t *sTeilnahmen) fuer(p int32) (aus []sHzvStand, ok bool) {
	r := t.r
	je := map[string]*sHzvStand{} // Vertrag → sein Verhältnis: das laufende, sonst das jüngste
	laeuft := map[string]bool{}
	fremd := map[string]bool{}
	for _, i := range t.vertrage[p] {
		v := &r.vertrag[i]
		if v.hzv < 0 {
			continue
		}
		s := r.hzv[v.hzv].stamm
		jetzt := v.ende == 0 || v.ende >= r.heute // auch, wenn er erst noch beginnt
		if s == "" {
			if jetzt {
				return nil, false
			}
			continue
		}
		if a := je[s]; a == nil || jetzt && !laeuft[s] || jetzt == laeuft[s] && cmp.Or(cmp.Compare(v.beginn, a.beginn), cmp.Compare(v.ende, a.ende)) > 0 {
			je[s] = &sHzvStand{beginn: v.beginn, ende: v.ende}
			fremd[s] = v.vertretung
		}
		laeuft[s] = laeuft[s] || jetzt
	}
	liste := t.meldung[p]
	slices.SortFunc(liste, func(a, b sMeldung) int {
		return cmp.Or(strings.Compare(a.v, b.v), cmp.Compare(a.q, b.q), cmp.Compare(a.stand, b.stand))
	})
	namen := map[string]bool{}
	for i := 0; i < len(liste); {
		j := i
		for j < len(liste) && liste[j].v == liste[i].v {
			j++
		}
		reihe := liste[i:j]
		i = j
		letzte := reihe[len(reihe)-1] // jüngstes Quartal, darin der höchste Rang
		if letzte.v == "" {
			if letzte.q == t.quartal {
				return nil, false
			}
			continue
		}
		namen[letzte.v] = true
		h := sHzvStand{v: letzte.v, quartal: letzte.q}
		v := je[letzte.v]
		if v != nil {
			h.beginn, h.ende = v.beginn, v.ende
		}
		switch {
		case letzte.stand == mNicht || letzte.q < t.quartal && v != nil && !laeuft[letzte.v]:
			h.stand = "nicht"
		case letzte.q == t.quartal && letzte.stand == mVertretung:
			h.stand = "vertretung"
		case letzte.q == t.quartal && letzte.stand == mAktiv:
			h.stand, h.seit = "aktiv", letzte.q
			for k := len(reihe) - 1; k >= 0 && reihe[k].q >= h.seit-1; k-- {
				if reihe[k].stand == mAktiv {
					h.seit = reihe[k].q
				}
			}
		case letzte.q < t.quartal && letzte.stand == mAktiv && v != nil && v.beginn <= r.heute && !fremd[letzte.v]:
			h.stand = "bestaetigt"
		default:
			return nil, false
		}
		aus = append(aus, h)
	}
	for s := range je {
		if laeuft[s] && !namen[s] {
			return nil, false // läuft, aber es steht nirgends ein Stand
		}
	}
	return aus, true // nach Vertrag geordnet
}

// inVertretung: für welche Verträge und Quartale seit „ab“ hier „in Vertretung“ eingetragen ist. Sagt nur, dass es eingetragen ist, nie, dass jemand eingeschrieben ist; das sagt fuer.
func (t *sTeilnahmen) inVertretung(p, ab int32) (aus [][2]string) {
	da := map[[2]string]bool{}
	for _, i := range t.vertrage[p] {
		v := &t.r.vertrag[i]
		if !v.vertretung || v.hzv < 0 || t.r.hzv[v.hzv].stamm == "" {
			continue
		}
		for q := ab; q <= t.quartal; q++ {
			if v.beginn != 0 && v.beginn < quartalBeginn(q+1) && v.beginn <= t.r.heute && (v.ende == 0 || v.ende >= quartalBeginn(q)) {
				da[[2]string{t.r.hzv[v.hzv].stamm, quartalText(q)}] = true
			}
		}
	}
	for _, x := range geordnet(da, func(a, b [2]string) int { return cmp.Or(strings.Compare(a[1], b[1]), strings.Compare(a[0], b[0])) }) {
		aus = append(aus, x)
	}
	return aus[max(0, len(aus)-25):]
}

// quartalAusZahl: Quartal, wie es in der Sicherung als Zahl steht; 0 = ohne oder unlesbar
func (r *sRechner) quartalAusZahl(z *sZeile, spalte int) int32 {
	q, ok := r.quartalLesen(z, spalte)
	if !ok {
		r.falschWert(z.b(spalte))
	}
	return q
}

// quartalLesen: ok = false, wenn etwas dasteht, das kein Quartal sein kann
func (r *sRechner) quartalLesen(z *sZeile, spalte int) (int32, bool) {
	n, da, ok := z.ganz(spalte)
	if !da {
		return 0, true
	}
	if ok {
		mal := int64(r.z.Quartalszahl.Mal)
		x := n - int64(r.z.Quartalszahl.Plus) - 1
		if q := x % mal; x > 0 && q < 4 && x/mal > 1900 && x/mal < 2200 {
			return int32(x/mal*4 + q), true
		}
	}
	return 0, false
}
