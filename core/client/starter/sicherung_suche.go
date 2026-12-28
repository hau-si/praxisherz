package main

// Suche nach der Datensicherung auf dem T2med-Server, nur auf Knopfdruck in Praxisherz und einmal nach dem Einschalten: Leseprogramm neben dem Datenbankdienst von
// T2med, Ordner mit passenden Sicherungen an festen, begrenzten Orten. Nie der ganze Datenträger, nie ein Netzlaufwerk, Verknüpfungen werden nicht verfolgt.
// Gefundenes ist nur ein Vorschlag. An Praxisherz gehen Ordner, Pfad des Programms, Uhrzeiten, Zahl und Zeit der Dateien, nie ein Dateiname.

import (
	"io"
	"io/fs"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"sort"
	"strings"
	"time"
)

// sBremse hält die Suche klein: höchstens die halbe Zeit arbeiten, höchstens eine Minute, und solange T2med gerade sichert gar nicht.
type sBremse struct {
	ende, los, geschaut time.Time
	prozesse            func() []string
	warten              time.Duration
}

func neueBremse() *sBremse {
	return &sBremse{ende: time.Now().Add(sSucheDauer), los: time.Now(), prozesse: prozessNamen, warten: 10 * time.Second}
}

// weiter: false = Zeit um. Vor jedem Ordner und jeder Datei gefragt.
func (b *sBremse) weiter() bool {
	if b == nil {
		return true
	}
	if jetzt := time.Now(); jetzt.Sub(b.geschaut) > 2*time.Second {
		for sichertGerade(b.prozesse()) {
			time.Sleep(b.warten)
		}
		b.ende, b.los, b.geschaut = b.ende.Add(time.Since(jetzt)), time.Now(), time.Now() // die Wartezeit zählt nicht
	}
	if arbeit := time.Since(b.los); arbeit > 20*time.Millisecond {
		time.Sleep(min(arbeit, time.Second))
		b.los = time.Now()
	}
	return time.Now().Before(b.ende)
}

const (
	sSucheTief    = 4 // Ordner unter einem Ort
	sSucheOrte    = 30
	sSucheOrdner  = 4000 // je Ort
	sSucheDateien = 20000
	sSucheDauer   = time.Minute
	sFundMax      = 3
	sZeitenTage   = 14
)

type sFundOrdner struct {
	Ordner  string   `json:"ordner"`
	Zahl    int      `json:"zahl"`
	Neueste int64    `json:"neueste"`
	Zeiten  []string `json:"zeiten"`
}

type sFund struct {
	Marke     string        `json:"marke"`
	Programme []string      `json:"programme"`
	Ordner    []sFundOrdner `json:"ordner"`
}

var (
	sStichwortRe = regexp.MustCompile(`(?i)t2med|sicherung|backup|bkup|dump`)
	sT2medRe     = regexp.MustCompile(`(?i)t2med`)
	// Ordner je Tag oder je Sicherung: ein Datum im Namen oder nur eine Zahl (Jahr, Monat, Tag)
	sTagOrdnerRe = regexp.MustCompile(`(19|20)[0-9]{2}[-_.]?[01][0-9][-_.]?[0-3][0-9]|[0-3][0-9][-_.][01][0-9][-_.](19|20)?[0-9]{2}|^[0-9]{1,4}$`)
	// nie nach Stichwörtern durchsehen
	sNieRe = regexp.MustCompile(`(?i)^([$.].*|windows|users|benutzer|system volume information|recovery|proc|sys|dev|run|tmp|lost\+found)$`)
)

func sicherungSuchen(muster string) sFund {
	b := neueBremse()
	programme, orte := suchOrte(b)
	return fundBauen(programme, orte, muster, localOrt, time.Now(), b)
}

func fundBauen(programme, orte []string, muster string, lokal func(string) bool, jetzt time.Time, b *sBremse) sFund {
	f := sFund{Programme: []string{}, Ordner: []sFundOrdner{}}
	for _, p := range programme {
		if len(f.Programme) >= sFundMax || !pfadForm(p) || slices.Contains(f.Programme, p) || !lokal(p) || !ohneVerknuepfung(p) {
			continue // erst die Form und der Ort, dann hinsehen: nie über das Netzwerk
		}
		if st, err := os.Stat(p); err == nil && st.Mode().IsRegular() {
			f.Programme = append(f.Programme, p)
		}
	}
	s := &sSucher{muster: strings.ToLower(muster), lokal: lokal, tief: sSucheTief, bremse: b}
	var alle []sFundOrdner
	for _, o := range orteOhneDoppelte(orte) {
		for ordner, dateien := range gruppieren(s.dateien(o), o) {
			sort.Slice(dateien, func(a, b int) bool { return dateien[a].zeit.After(dateien[b].zeit) })
			if pfadForm(ordner) {
				alle = append(alle, sFundOrdner{ordner, len(dateien), dateien[0].zeit.Unix(), zeitenAus(dateien, jetzt)})
			}
		}
	}
	// Frische zuerst, darunter der Ordner mit den meisten; alte nur, wenn es nichts Frisches gibt.
	frisch := func(o sFundOrdner) bool { return jetzt.Sub(time.Unix(o.Neueste, 0)) <= sAltNach }
	sort.Slice(alle, func(a, b int) bool {
		x, y := alle[a], alle[b]
		if frisch(x) != frisch(y) {
			return frisch(x)
		}
		if x.Zahl != y.Zahl && frisch(x) {
			return x.Zahl > y.Zahl
		}
		if x.Neueste != y.Neueste {
			return x.Neueste > y.Neueste
		}
		return x.Ordner < y.Ordner
	})
	for _, o := range alle {
		if len(f.Ordner) < sFundMax && (frisch(o) || len(f.Ordner) == 0) {
			f.Ordner = append(f.Ordner, o)
		}
	}
	return f
}

type sSucher struct {
	muster          string // Dateiname laut Zuordnung; leer = am Anfang der Datei erkennen
	lokal           func(string) bool
	tief            int
	bremse          *sBremse
	ordner, gesehen int
}

func (s *sSucher) dateien(ort string) (liste []sDatei) {
	if !filepath.IsAbs(ort) || filepath.Dir(ort) == ort || !ohneVerknuepfung(ort) {
		return nil
	}
	s.ordner, s.gesehen = 0, 0
	_ = filepath.WalkDir(ort, func(pfad string, d fs.DirEntry, err error) error {
		if s.ordner >= sSucheOrdner || s.gesehen >= sSucheDateien || !s.bremse.weiter() {
			return filepath.SkipAll
		}
		if d == nil || err != nil && !d.IsDir() {
			return nil
		}
		if d.IsDir() {
			s.ordner++
			rest, r := filepath.Rel(ort, pfad)
			if err != nil || r != nil || rest != "." && strings.Count(rest, string(filepath.Separator)) >= s.tief || !s.lokal(pfad) {
				return filepath.SkipDir
			}
			if _, err := os.Lstat(filepath.Join(pfad, "PG_VERSION")); err == nil {
				return filepath.SkipDir // laufende Datenbank
			}
			return nil
		}
		s.gesehen++
		if !d.Type().IsRegular() {
			return nil
		}
		if s.muster != "" {
			if passt, _ := filepath.Match(s.muster, strings.ToLower(d.Name())); !passt {
				return nil
			}
		} else if !istSicherung(pfad) {
			return nil
		}
		if st, err := d.Info(); err == nil && st.Size() > 0 {
			liste = append(liste, sDatei{pfad, st.ModTime(), st.Size()})
		}
		return nil
	})
	return liste
}

// istSicherung: Solange keine Zuordnung den Dateinamen nennt, zählt der feste Anfang einer Datenbanksicherung.
func istSicherung(pfad string) bool {
	f, err := os.Open(pfad)
	if err != nil {
		return false
	}
	defer f.Close()
	b := make([]byte, 5)
	_, err = io.ReadFull(f, b)
	return err == nil && string(b) == "PGDMP"
}

// orteOhneDoppelte: was schon in einem anderen Ort liegt, nicht noch einmal
func orteOhneDoppelte(orte []string) (out []string) {
	sort.Slice(orte, func(a, b int) bool { return len(orte[a]) < len(orte[b]) })
	for _, o := range orte {
		o = filepath.Clean(o)
		if !slices.ContainsFunc(out, func(d string) bool {
			return strings.EqualFold(o, d) || strings.HasPrefix(strings.ToLower(o), strings.ToLower(d)+string(filepath.Separator))
		}) {
			out = append(out, o)
		}
	}
	return out[:min(len(out), sSucheOrte)]
}

// gruppieren: T2med legt je Vollsicherung einen eigenen Ordner an. Eingetragen gehört dann der darüber, sonst fehlt jede neue.
func gruppieren(dateien []sDatei, ort string) map[string][]sDatei {
	je := map[string][]sDatei{}
	for _, d := range dateien {
		je[filepath.Dir(d.pfad)] = append(je[filepath.Dir(d.pfad)], d)
	}
	for i := 0; i < sOrdnerTief; i++ {
		kinder := map[string]int{}
		for o := range je {
			if o != ort {
				kinder[filepath.Dir(o)]++
			}
		}
		neu := map[string][]sDatei{}
		for o, l := range je {
			if p := filepath.Dir(o); o != ort && (kinder[p] > 1 || je[p] != nil || sTagOrdnerRe.MatchString(filepath.Base(o))) {
				o = p
			}
			neu[o] = append(neu[o], l...)
		}
		if len(neu) == len(je) && i > 0 && gleicheOrdner(neu, je) {
			break
		}
		je = neu
	}
	return je
}

func gleicheOrdner(a, b map[string][]sDatei) bool {
	for o := range a {
		if b[o] == nil {
			return false
		}
	}
	return true
}

// zeitenAus: Uhrzeiten, zu denen in den letzten zwei Wochen gesichert wurde. Was höchstens eine halbe Stunde auseinander liegt, gehört zusammen; einmalige
// Sicherungen von Hand zählen nicht, solange es regelmäßige gibt.
func zeitenAus(dateien []sDatei, jetzt time.Time) []string {
	type gruppe struct {
		von, bis int
		tage     map[string]bool
	}
	type punkt struct {
		minute int
		tag    string
	}
	var punkte []punkt
	for _, d := range dateien {
		if alt := jetzt.Sub(d.zeit); alt <= sZeitenTage*24*time.Hour {
			punkte = append(punkte, punkt{d.zeit.Hour()*60 + d.zeit.Minute(), d.zeit.Format("2006-01-02")})
		}
	}
	sort.Slice(punkte, func(a, b int) bool { return punkte[a].minute < punkte[b].minute })
	var g []*gruppe
	for _, p := range punkte {
		if n := len(g); n == 0 || p.minute-g[n-1].bis > 30 {
			g = append(g, &gruppe{p.minute, p.minute, map[string]bool{}})
		}
		x := g[len(g)-1]
		x.bis, x.tage[p.tag] = p.minute, true
	}
	if n := len(g); n > 1 && g[0].von+1440-g[n-1].bis <= 30 { // rund um Mitternacht
		for t := range g[0].tage {
			g[n-1].tage[t] = true
		}
		g = g[1:]
	}
	mehr := slices.ContainsFunc(g, func(x *gruppe) bool { return len(x.tage) > 1 })
	sort.SliceStable(g, func(a, b int) bool { return len(g[a].tage) > len(g[b].tage) })
	zeiten := []string{}
	for _, x := range g {
		if (!mehr || len(x.tage) > 1) && len(zeiten) < 12 {
			m := x.von - x.von%5
			zeiten = append(zeiten, time.Date(2000, 1, 1, 0, m, 0, 0, time.UTC).Format("15:04"))
		}
	}
	sort.Strings(zeiten)
	return zeiten
}

// ---- Orte ----

// stichwortOrdner: Ordner unter basis, deren Name nach T2med oder Sicherung klingt; tief = 2 sieht auch eine Ebene darunter nach.
func stichwortOrdner(basis string, tief int, lokal func(string) bool, b *sBremse) (out []string) {
	if !b.weiter() || !lokal(basis) {
		return nil
	}
	eintraege, _ := os.ReadDir(basis)
	for i, e := range eintraege {
		if i >= 500 {
			break
		}
		p := filepath.Join(basis, e.Name())
		if !e.IsDir() || sNieRe.MatchString(e.Name()) {
			continue
		}
		if sStichwortRe.MatchString(e.Name()) {
			out = append(out, p)
		} else if tief > 1 {
			out = append(out, stichwortOrdner(p, tief-1, lokal, b)...)
		}
	}
	return out
}

// dienstProgramm: Ordner und Name (klein, ohne .exe) des Programms aus der Befehlszeile eines Dienstes
func dienstProgramm(befehl string) (ordner, name string) {
	befehl = strings.TrimSpace(befehl)
	if strings.HasPrefix(befehl, `"`) {
		befehl, _, _ = strings.Cut(befehl[1:], `"`)
	} else if i := strings.Index(strings.ToLower(befehl), ".exe"); i >= 0 {
		befehl = befehl[:i+4]
	}
	i := strings.LastIndexAny(befehl, `\/`)
	if i < 1 {
		return "", ""
	}
	return befehl[:i], sProgrammName(befehl)
}

// sT2medOrdner: der Teil eines Pfads bis zum obersten Ordner mit „T2med“ im Namen, sonst leer
func sT2medOrdner(pfad string) string {
	for i, c := range pfad + `\` {
		if (c == '\\' || c == '/') && i > 2 && sT2medRe.MatchString(pfad[:i]) {
			return pfad[:i]
		}
	}
	return ""
}

// leseprogrammIn sucht unter einem Ordner von T2med, höchstens vier Ebenen tief, das Programm im Ordner „bin“; flach liegende zuerst.
func leseprogrammIn(ordner, datei string, lokal func(string) bool, b *sBremse) (out []string) {
	ebenen := func(p string) int { return strings.Count(p, string(filepath.Separator)) }
	ordner, gesehen := filepath.Clean(ordner), 0
	if !filepath.IsAbs(ordner) || filepath.Dir(ordner) == ordner || !lokal(ordner) || !ohneVerknuepfung(ordner) {
		return nil
	}
	_ = filepath.WalkDir(ordner, func(pfad string, d fs.DirEntry, err error) error {
		if !b.weiter() || gesehen >= sSucheDateien {
			return filepath.SkipAll
		}
		gesehen++
		switch {
		case d == nil:
		case !d.IsDir():
			if d.Type().IsRegular() && strings.EqualFold(d.Name(), datei) && strings.EqualFold(filepath.Base(filepath.Dir(pfad)), "bin") {
				out = append(out, pfad)
			}
		case err != nil || ebenen(pfad)-ebenen(ordner) > sSucheTief || !lokal(pfad):
			return filepath.SkipDir
		default:
			if _, err := os.Lstat(filepath.Join(pfad, "PG_VERSION")); err == nil {
				return filepath.SkipDir // laufende Datenbank
			}
		}
		return nil
	})
	sort.SliceStable(out, func(a, c int) bool { return ebenen(out[a]) < ebenen(out[c]) })
	return out
}
