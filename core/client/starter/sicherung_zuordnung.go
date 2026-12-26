package main

// Zahlen aus der Datensicherung von T2med: Zuordnung (welche Tabelle und Spalte enthält was) und Vorgaben (welche Zifferngruppen zählen).
// Beschreibung: docs/MODUL-SCHNITTSTELLE.md, „Summen aus der T2med-Sicherung“. Die Zuordnung liegt nur auf dem T2med-Server; Tabellen- und
// Spaltennamen von T2med gehören nie in dieses Programm.

import (
	"bytes"
	"crypto/sha256"
	_ "embed"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"regexp"
	"slices"
	"strconv"
	"strings"
	"unicode/utf8"
)

//go:embed testdaten/zuordnung.schema.json
var zuordnungSchema []byte

const zuordnungMax = 256 * 1024

// Tabelle der Sicherung: Spalten = logischer Name → Spalte, Nur = Spalte → erlaubte Werte, Aufbau = Prüfwert über alle Spaltennamen.
type sTabelle struct {
	Tabelle string              `json:"tabelle"`
	Spalten map[string]string   `json:"spalten"`
	Nur     map[string][]string `json:"nur"`
	Aufbau  string              `json:"aufbau"`
}

type sZuordnung struct {
	Name      string   `json:"name"`
	Fassung   string   `json:"fassung"`
	Erlaubt   []string `json:"erlaubt"`
	Sicherung struct {
		Ordner   string   `json:"ordner"`
		Muster   string   `json:"muster"`
		Werkzeug string   `json:"werkzeug"`
		Zeiten   []string `json:"zeiten"`
	} `json:"sicherung"`
	Schema       string                       `json:"schema"`
	Quartalszahl struct{ Mal, Plus int }      `json:"quartalszahl"`
	Tabellen     map[string]*sTabelle         `json:"tabellen"`
	Werte        map[string]map[string]string `json:"werte"`
	Eigen        sOrt                         `json:"-"` // Ordner und Programm, wie sie in der Datei stehen; „sicherung“ gilt danach für diesen Server (anwenden)
	EigenZeiten  []string                     `json:"-"`
	Fest         bool                         `json:"-"` // der Ordner darf keine Verknüpfung werden (sFreigabe)
	Kennung      string                       `json:"-"` // Pruef und Angaben dieses Servers: anders ⇒ noch einmal versuchen
	Pruef        string                       `json:"-"` // erste 16 Zeichen von SHA-256 über die Datei
}

// darf: Hat der Administrator an diesem Rechner diese Lieferung erlaubt (summen, verzeichnis, hinweise, rechnungen)?
func (z *sZuordnung) darf(lieferung string) bool { return slices.Contains(z.Erlaubt, lieferung) }

// Tabellen und Spalten, ohne die eine erlaubte Lieferung nicht geht. Was die Summen brauchen, verlangt schon das Schema.
var sPflicht = map[string]map[string][]string{
	"verzeichnis": {"patient": {"nummer", "vorname", "nachname"}, "teilnahme": nil},
	"hinweise":    {"patient": {"nummer"}, "teilnahme": nil, "diagnose": nil, "diagnose_im_fall": nil},
	"rechnungen":  {"privatrechnung": nil, "zahlung": nil},
}

// pflicht nennt, was für eine erlaubte Lieferung fehlt ("" = nichts).
func (z *sZuordnung) pflicht() string {
	for _, l := range z.Erlaubt {
		for t, spalten := range sPflicht[l] {
			if z.Tabellen[t] == nil {
				return t
			}
			for _, s := range spalten {
				if z.Tabellen[t].Spalten[s] == "" {
					return t + "." + s
				}
			}
		}
	}
	return ""
}

// pruef16: Prüfwert von Zuordnung und Vorgaben, auf beiden Seiten über dieselben Bytes.
func pruef16(b []byte) string {
	s := sha256.Sum256(b)
	return hex.EncodeToString(s[:])[:16]
}

func zuordnungLesen(roh []byte) (*sZuordnung, error) {
	if len(roh) > zuordnungMax {
		return nil, errors.New("Die Datei ist zu groß für eine Zuordnung.")
	}
	pruef := pruef16(roh)
	roh = bytes.TrimPrefix(roh, []byte("\xef\xbb\xbf")) // der Windows-Editor stellt es beim Speichern oft voran
	d, err := jsonWert(roh)
	if err != nil {
		return nil, errors.New("Das ist keine Zuordnungsdatei (kein lesbares JSON).")
	}
	m, ok := d.(map[string]any)
	if ok && m["art"] == sSummenArt {
		return nil, errSummen
	}
	if !ok || m["art"] != "praxisherz-sicherung-zuordnung" {
		return nil, errors.New("Das ist keine Zuordnungsdatei für die T2med-Sicherung.")
	}
	if err := schemaPruefen(zuordnungSchema, d); err != nil {
		return nil, fmt.Errorf("Die Zuordnungsdatei ist unvollständig oder fehlerhaft: %w.", err)
	}
	// Weiter nur mit dem, was gerade geprüft wurde. Aus roh gelesen, mischte Go doppelte Namen: Das erste „tabellen“ käme ungeprüft mit, das Schema sieht nur das letzte.
	geprueft, err := json.Marshal(d)
	if err != nil {
		return nil, errors.New("Die Zuordnungsdatei ist nicht lesbar.")
	}
	var z sZuordnung
	if err := json.Unmarshal(geprueft, &z); err != nil {
		return nil, errors.New("Die Zuordnungsdatei ist nicht lesbar.")
	}
	if f := z.pflicht(); f != "" {
		return nil, fmt.Errorf("Die Zuordnungsdatei ist unvollständig: „%s“ fehlt für das, was sie erlaubt.", f)
	}
	z.Pruef, z.Kennung = pruef, pruef
	z.Eigen, z.EigenZeiten = sOrt{z.Sicherung.Ordner, z.Sicherung.Werkzeug}, z.Sicherung.Zeiten
	return &z, nil
}

// jsonWert: genau ein JSON-Wert, Zahlen bleiben Text.
func jsonWert(roh []byte) (any, error) {
	d := json.NewDecoder(bytes.NewReader(roh))
	d.UseNumber()
	var v any
	if err := d.Decode(&v); err != nil {
		return nil, err
	}
	if _, err := d.Token(); err != io.EOF {
		return nil, errors.New("mehr als ein Wert")
	}
	return v, nil
}

// ---- Kleiner Prüfer für JSON-Schemas: nur, was die Schemas hier benutzen; ein unbekanntes Schlüsselwort ist ein Fehler. ----

type sPruefer struct {
	defs map[string]any
	re   map[string]*regexp.Regexp
}

func schemaPruefen(schema []byte, wert any) error {
	s, err := jsonWert(schema)
	if err != nil {
		return err
	}
	w, _ := s.(map[string]any)
	defs, _ := w["$defs"].(map[string]any)
	p := &sPruefer{defs: defs, re: map[string]*regexp.Regexp{}}
	return p.pruefen(w, wert, "")
}

func sZahl(v any) int64 { n, _ := v.(json.Number); i, _ := n.Int64(); return i }

func (p *sPruefer) muster(m string) *regexp.Regexp {
	if p.re[m] == nil {
		p.re[m] = regexp.MustCompile(m)
	}
	return p.re[m]
}

// pruefen: Fehler nennen die Stelle, nie den Wert.
func (p *sPruefer) pruefen(s map[string]any, v any, ort string) error {
	nein := func(was string) error {
		if ort == "" {
			return errors.New(was)
		}
		return errors.New(was + " bei „" + strings.TrimPrefix(ort, ".") + "“")
	}
	for k, x := range s {
		switch k {
		case "$schema", "$defs", "title", "description", "properties", "required", "propertyNames":
		case "$ref":
			d, ok := p.defs[strings.TrimPrefix(x.(string), "#/$defs/")].(map[string]any)
			if !ok {
				return nein("Schema unvollständig")
			}
			if err := p.pruefen(d, v, ort); err != nil {
				return err
			}
		case "type":
			ok := false
			switch x {
			case "object":
				_, ok = v.(map[string]any)
			case "array":
				_, ok = v.([]any)
			case "string":
				_, ok = v.(string)
			case "integer":
				var n json.Number
				if n, ok = v.(json.Number); ok {
					_, err := n.Int64()
					ok = err == nil
				}
			}
			if !ok {
				return nein("falsche Art der Angabe")
			}
		case "const":
			if v != x {
				return nein("unerwarteter Wert")
			}
		case "enum":
			ok := false
			for _, e := range x.([]any) {
				ok = ok || e == v
			}
			if !ok {
				return nein("unerwarteter Wert")
			}
		case "pattern", "minLength", "maxLength":
			t, ist := v.(string)
			if !ist {
				continue
			}
			n := int64(utf8.RuneCountInString(t))
			if k == "pattern" && !p.muster(x.(string)).MatchString(t) || k == "minLength" && n < sZahl(x) || k == "maxLength" && n > sZahl(x) {
				return nein("unpassender Text")
			}
		case "minimum", "maximum":
			if n, ist := v.(json.Number); ist && (k == "minimum" && sZahl(n) < sZahl(x) || k == "maximum" && sZahl(n) > sZahl(x)) {
				return nein("Zahl außerhalb des Bereichs")
			}
		case "minItems", "maxItems", "items":
			l, ist := v.([]any)
			if !ist {
				continue
			}
			if k == "minItems" && int64(len(l)) < sZahl(x) || k == "maxItems" && int64(len(l)) > sZahl(x) {
				return nein("unpassende Zahl von Einträgen")
			}
			if k == "items" {
				for i, e := range l {
					if err := p.pruefen(x.(map[string]any), e, ort+"."+strconv.Itoa(i+1)); err != nil {
						return err
					}
				}
			}
		case "prefixItems": // feste Plätze einer Liste: [Tag, Nummer, …]
			l, _ := v.([]any)
			for i, e := range x.([]any) {
				if i < len(l) {
					if err := p.pruefen(e.(map[string]any), l[i], ort+"."+strconv.Itoa(i+1)); err != nil {
						return err
					}
				}
			}
		case "minProperties", "maxProperties":
			if m, ist := v.(map[string]any); ist && (k == "minProperties" && int64(len(m)) < sZahl(x) || k == "maxProperties" && int64(len(m)) > sZahl(x)) {
				return nein("unpassende Zahl von Einträgen")
			}
		case "not":
			if p.pruefen(x.(map[string]any), v, "") == nil {
				return nein("unerlaubte Angabe")
			}
		case "anyOf":
			ok := false
			for _, e := range x.([]any) {
				ok = ok || p.pruefen(e.(map[string]any), v, "") == nil
			}
			if !ok {
				return nein("unpassende Angabe")
			}
		case "additionalProperties":
			m, ist := v.(map[string]any)
			if !ist {
				continue
			}
			bekannt, _ := s["properties"].(map[string]any)
			for n, e := range m {
				if _, da := bekannt[n]; da {
					continue
				}
				t, erlaubt := x.(map[string]any)
				if !erlaubt {
					return nein("unbekannte Angabe")
				}
				if err := p.pruefen(t, e, ort+"."+kuerzen(n, 40)); err != nil {
					return err
				}
			}
		default:
			return nein("Schema mit unbekanntem Schlüsselwort")
		}
	}
	m, ist := v.(map[string]any)
	if !ist {
		return nil
	}
	pflicht, _ := s["required"].([]any)
	for _, n := range pflicht {
		if _, da := m[n.(string)]; !da {
			return nein("es fehlt „" + n.(string) + "“")
		}
	}
	bekannt, _ := s["properties"].(map[string]any)
	namen, _ := s["propertyNames"].(map[string]any)
	for n, e := range m {
		if namen != nil && p.pruefen(namen, n, "") != nil {
			return nein("unpassender Name")
		}
		if t, da := bekannt[n].(map[string]any); da {
			if err := p.pruefen(t, e, ort+"."+n); err != nil {
				return err
			}
		}
	}
	return nil
}

// ---- Vorgaben aus dem Modul: nur Ziffern und Zahlen, sie können nie ein neues Feld erzeugen. ----

type sGruppe struct {
	ID      string   `json:"id"`
	B       string   `json:"b"`
	Ziffern []string `json:"ziffern"`
	Alter   []int    `json:"alter"`
}

type sVorgaben struct {
	Format   int       `json:"format"`
	Quartale []string  `json:"quartale"`
	Gruppen  []sGruppe `json:"gruppen"`
	Zeit     *struct {
		Grenze  int            `json:"grenze"`
		Minuten map[string]int `json:"minuten"`
	} `json:"zeit"`
	Dmp   *sDmpVorgabe `json:"dmp"` // nil = das Modul kennt das Feld nicht, also nie schicken
	Pruef string       `json:"-"`
}

var (
	sQuartalRe = regexp.MustCompile(`^20[0-9]{2}-[1-4]$`)
	sGruppeRe  = regexp.MustCompile(`^[a-z][a-z0-9_]{0,29}$`)
	sMusterRe  = regexp.MustCompile(`^([0-9]{1,5}|[0-9]{1,5}[A-Z]{1,2}|[0-9]{1,5}-[0-9]{1,5}|[0-9]{1,4}[*])$`)
	sMinutenRe = regexp.MustCompile(`^[0-9]{5}[A-Z]?$`)
	sZifferRe  = regexp.MustCompile(`^([0-9]+)([A-Za-z]{0,2})$`)
)

// vorgabenLesen: gleiche Regeln wie modules/auswertung/lib/vorgaben.schema.json (der Test vergleicht beide).
func vorgabenLesen(roh []byte) (*sVorgaben, error) {
	falsch := errors.New("Vorgaben ungültig")
	d := json.NewDecoder(bytes.NewReader(roh))
	d.DisallowUnknownFields()
	var v sVorgaben
	if len(roh) > 256*1024 || d.Decode(&v) != nil || v.Format != 1 || v.Gruppen == nil || len(v.Quartale) < 1 || len(v.Quartale) > 9 || len(v.Gruppen) > 40 {
		return nil, falsch
	}
	if _, err := d.Token(); err != io.EOF {
		return nil, falsch
	}
	da := map[string]bool{}
	for _, q := range v.Quartale {
		if !sQuartalRe.MatchString(q) || da[q] {
			return nil, falsch
		}
		da[q] = true
	}
	for _, g := range v.Gruppen {
		if !sGruppeRe.MatchString(g.ID) || da[g.ID] || g.B != "ebm" && g.B != "hzv" || len(g.Ziffern) < 1 || len(g.Ziffern) > 100 {
			return nil, falsch
		}
		da[g.ID] = true
		for _, m := range g.Ziffern {
			if !sMusterRe.MatchString(m) {
				return nil, falsch
			}
		}
		if g.Alter != nil && (len(g.Alter) != 2 || g.Alter[0] < 0 || g.Alter[1] > 150 || g.Alter[0] > g.Alter[1]) {
			return nil, falsch
		}
	}
	if z := v.Zeit; z != nil {
		if z.Grenze < 60 || z.Grenze > 1440 || z.Minuten == nil || len(z.Minuten) > 400 {
			return nil, falsch
		}
		for k, n := range z.Minuten {
			if !sMinutenRe.MatchString(k) || n < 1 || n > 600 {
				return nil, falsch
			}
		}
	}
	if v.Dmp != nil && !v.Dmp.gueltig() {
		return nil, falsch
	}
	v.Pruef = pruef16(roh)
	return &v, nil
}

// sKern: In der HZV zählen führende Nullen nicht (Ziffer 01410 = 1410), wie im Modul.
func sKern(bereich, z string) string {
	if bereich != "hzv" {
		return z
	}
	if o := strings.TrimLeft(z, "0"); o != "" {
		return o
	}
	return "0"
}

// zifferPasst rechnet wie die Klasse Zaehler des Moduls (gemeinsame Fälle in tests/beispiele/sicherung/muster.json).
func zifferPasst(bereich, ziffer, muster string) bool {
	m := sZifferRe.FindStringSubmatch(ziffer)
	if m == nil {
		return false
	}
	n, b := sKern(bereich, m[1]), strings.ToUpper(m[2])
	letzte := muster[len(muster)-1]
	von, bis, spanne := strings.Cut(muster, "-")
	switch {
	case letzte >= 'A' && letzte <= 'Z':
		return n+b == muster
	case letzte == '*':
		return strings.HasPrefix(n, muster[:len(muster)-1])
	case spanne:
		return len(n) == len(von) && n >= von && n <= bis
	}
	return n == sKern(bereich, muster)
}

func dateiKlein(pfad string, max int64) ([]byte, error) {
	f, err := os.Open(pfad)
	if err != nil {
		return nil, err
	}
	defer f.Close()
	b, err := io.ReadAll(io.LimitReader(f, max+1))
	if err == nil && int64(len(b)) > max {
		err = errors.New("Datei zu groß")
	}
	return b, err
}
