package main

// Datensicherung lesen: Das Leseprogramm von T2med gibt je Tabelle ihre Zeilen aus, dieser Prozess behält nur die gebrauchten Spalten im
// Arbeitsspeicher. Nie eine Verbindung zur Datenbank, nie eine Zieldatei. Meldungen des Leseprogramms können Inhalte enthalten und werden
// deshalb nie weitergegeben, nur ein Kennwort.

import (
	"bufio"
	"bytes"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"runtime"
	"strconv"
	"strings"
	"time"
)

// sGrund: Kennwort für einen Abbruch (Liste in docs/MODUL-SCHNITTSTELLE.md).
type sGrund string

const (
	sKeine       sGrund = "keine"
	sAlt         sGrund = "alt"
	sBeschaedigt sGrund = "beschaedigt"
	sWerkzeug    sGrund = "werkzeug"
	sAufbau      sGrund = "aufbau"
	sWerte       sGrund = "werte"
	sGrenze      sGrund = "grenze"
	sVerboten    sGrund = "verboten" // nur Patientenverzeichnis und Hinweise
)

// sTexte: dasselbe in Worten, für Protokoll und Einrichtung.
var sTexte = map[sGrund]string{
	sKeine:       "Im eingetragenen Ordner liegt keine Datensicherung von T2med.",
	sAlt:         "Die neueste Datensicherung ist älter als 7 Tage. Bitte prüfen, ob T2med noch sichert.",
	sBeschaedigt: "Die Datensicherung ist unvollständig oder beschädigt. Bitte die Sicherung in T2med prüfen.",
	sWerkzeug:    "Das Leseprogramm von T2med fehlt, ist zu alt oder nicht geschützt. Was genau fehlt, steht in Praxisherz unter Einrichtung → T2med → Zahlen aus T2med.",
	sAufbau:      "T2med hat den Aufbau seiner Datenbank geändert. Es wird nichts mehr gelesen, bis eine neue Zuordnungsdatei eingespielt ist.",
	sWerte:       "Zu viele Angaben in der Sicherung passen nicht zur Zuordnungsdatei. Es wird nichts gelesen, bis eine neue eingespielt ist.",
	sGrenze:      "Das Lesen brauchte zu viel Speicher oder Zeit und wurde abgebrochen.",
	sVerboten:    "Die Zuordnungsdatei am T2med-Server erlaubt das nicht. Dafür ist eine Zuordnungsdatei nötig, die es erlaubt.",
}

func (g sGrund) Error() string { return sTexte[g] }

// Obergrenzen eines Laufs
const (
	sSpeicherMax = 512 << 20
	sDauerMax    = 15 * time.Minute
	sZeileMax    = 16 << 20
)

type sLeser struct {
	ctx      context.Context
	werkzeug string
	datei    string
	schema   string
}

// starten: feste Schalter, Umgebung ohne Angaben zu einer Datenbank.
func (l *sLeser) starten(args ...string) (*exec.Cmd, io.ReadCloser, *bytes.Buffer, error) {
	datei, err := filepath.Abs(l.datei) // nie als Schalter lesbar, unabhängig vom Arbeitsordner
	if err != nil {
		return nil, nil, nil, sBeschaedigt
	}
	cmd := exec.CommandContext(l.ctx, l.werkzeug, append(args, datei)...)
	cmd.Dir = filepath.Dir(l.werkzeug)
	for _, e := range os.Environ() {
		if u := strings.ToUpper(e); !strings.HasPrefix(u, "PG") && !strings.HasPrefix(u, "LC_") && !strings.HasPrefix(u, "LANG") {
			cmd.Env = append(cmd.Env, e)
		}
	}
	cmd.Env = append(cmd.Env, "LC_ALL=C")
	prozessLeise(cmd)
	cmd.WaitDelay = 5 * time.Second
	fehler := &bytes.Buffer{}
	cmd.Stderr = &begrenzt{b: fehler, rest: 4096}
	aus, err := cmd.StdoutPipe()
	if err == nil {
		err = cmd.Start()
	}
	if err != nil {
		if l.ctx.Err() != nil {
			return nil, nil, nil, l.ctx.Err()
		}
		return nil, nil, nil, sWerkzeug
	}
	return cmd, aus, fehler, nil
}

type begrenzt struct {
	b    *bytes.Buffer
	rest int
}

func (w *begrenzt) Write(p []byte) (int, error) {
	n := min(len(p), w.rest)
	w.b.Write(p[:n])
	w.rest -= n
	return len(p), nil
}

// ende: Ergebnis des Leseprogramms als Kennwort.
func (l *sLeser) ende(cmd *exec.Cmd, fehler *bytes.Buffer) error {
	err := cmd.Wait()
	if l.ctx.Err() != nil {
		return l.ctx.Err()
	}
	if err == nil {
		return nil
	}
	if strings.Contains(fehler.String(), "unsupported version") {
		return sWerkzeug // Sicherung mit einer neueren Fassung geschrieben
	}
	return sBeschaedigt
}

var (
	sInhaltRe = regexp.MustCompile(`^\d+; \d+ \d+ TABLE DATA (\S+) (\S+)`)
	sStandRe  = regexp.MustCompile(`^;\s+Archive created at (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})`)
)

// inhalt: Tabellen der Sicherung in ihrer Reihenfolge („schema.tabelle“) und wann sie entstand (Ortszeit des Servers, 0 = unbekannt).
func (l *sLeser) inhalt() (tabellen [][2]string, stand time.Time, err error) {
	cmd, aus, fehler, err := l.starten("--list")
	if err != nil {
		return nil, stand, err
	}
	r := bufio.NewReaderSize(aus, 1<<16)
	for {
		z, e := r.ReadSlice('\n')
		if m := sInhaltRe.FindSubmatch(z); m != nil {
			tabellen = append(tabellen, [2]string{string(m[1]), string(m[2])})
		} else if m := sStandRe.FindSubmatch(z); m != nil {
			stand, _ = time.ParseInLocation("2006-01-02 15:04:05", string(m[1]), time.Local)
		}
		if e != nil && !errors.Is(e, bufio.ErrBufferFull) {
			break
		}
	}
	if err := l.ende(cmd, fehler); err != nil {
		return nil, stand, err
	}
	if len(tabellen) == 0 {
		return nil, stand, sBeschaedigt
	}
	return tabellen, stand, nil
}

// sZeile: eine Zeile der Ausgabe; Spalten[i] = Stelle der i-ten gewünschten Spalte (−1 = in der Zuordnung nicht angegeben).
type sZeile struct {
	roh     []byte
	start   []int
	spalten []int
	passt   bool // erfüllt die Bedingungen „nur“
}

func (z *sZeile) feld(c int) []byte {
	if c < 0 {
		return nil
	}
	f := z.roh[z.start[c] : z.start[c+1]-1]
	if len(f) == 2 && f[0] == '\\' && f[1] == 'N' {
		return nil
	}
	return f
}

// b: roher Inhalt, nil = ohne Wert. Nur bis zur nächsten Zeile gültig.
func (z *sZeile) b(i int) []byte { return z.feld(z.spalten[i]) }

// hat: Gibt es die Spalte?
func (z *sZeile) hat(i int) bool { return z.spalten[i] >= 0 }

func (z *sZeile) text(i int) string { return sEntschluesselt(z.b(i)) }
func (z *sZeile) wahr(i int) bool   { b := z.b(i); return len(b) == 1 && b[0] == 't' }

// ganz: ganze Zahl; da = Wert vorhanden, ok = lesbar
func (z *sZeile) ganz(i int) (n int64, da, ok bool) {
	b := z.b(i)
	if b == nil {
		return 0, false, true
	}
	n, err := strconv.ParseInt(string(b), 10, 64)
	return n, true, err == nil
}

// sEntschluesselt: Sonderzeichen der Ausgabe (Tab, Umbruch) werden Leerzeichen.
func sEntschluesselt(b []byte) string {
	if bytes.IndexByte(b, '\\') < 0 {
		return string(b)
	}
	aus := make([]byte, 0, len(b))
	for i := 0; i < len(b); i++ {
		if b[i] != '\\' || i+1 == len(b) {
			aus = append(aus, b[i])
			continue
		}
		i++
		if bytes.IndexByte([]byte("nrtbfv"), b[i]) >= 0 {
			aus = append(aus, ' ')
		} else {
			aus = append(aus, b[i])
		}
	}
	return string(aus)
}

// durchlesen: Tabelle bis zum Ende lesen und verwerfen (Prüfung, ob die Datei vollständig ist).
func (l *sLeser) durchlesen(schema, tabelle string) error {
	return l.lesen(schema, tabelle, nil, nil, false, nil)
}

// tabelle liest die gewünschten Spalten (logische Namen, Leerzeichen dazwischen; „?“ am Ende = darf in der Tabelle fehlen). alle = auch Zeilen melden, die „nur“ ausschließt.
func (l *sLeser) tabelle(t *sTabelle, spalten string, alle bool, fn func(*sZeile)) error {
	return l.lesen(l.schema, t.Tabelle, t, strings.Fields(spalten), alle, fn)
}

func (l *sLeser) lesen(schema, tabelle string, t *sTabelle, spalten []string, alle bool, fn func(*sZeile)) error {
	cmd, aus, fehler, err := l.starten("--data-only", "--schema="+schema, "--table="+tabelle, "--file=-")
	if err != nil {
		return err
	}
	err = l.zeilen(aus, t, spalten, alle, fn)
	if err != nil {
		_ = cmd.Process.Kill()
		_, _ = io.Copy(io.Discard, aus)
		_ = cmd.Wait()
		if l.ctx.Err() != nil {
			return l.ctx.Err()
		}
		var g sGrund
		if errors.As(err, &g) && g != sBeschaedigt {
			return err
		}
	}
	if err == nil {
		return l.ende(cmd, fehler)
	}
	if strings.Contains(fehler.String(), "unsupported version") {
		return sWerkzeug
	}
	return err
}

func (l *sLeser) zeilen(aus io.Reader, t *sTabelle, spalten []string, alle bool, fn func(*sZeile)) error {
	r := bufio.NewReaderSize(aus, 1<<18)
	var lang []byte
	naechste := func() ([]byte, error) {
		z, err := r.ReadSlice('\n')
		if errors.Is(err, bufio.ErrBufferFull) {
			lang = append(lang[:0], z...)
			for errors.Is(err, bufio.ErrBufferFull) {
				if len(lang) > sZeileMax {
					return nil, sGrenze
				}
				z, err = r.ReadSlice('\n')
				lang = append(lang, z...)
			}
			z = lang
		}
		if err != nil && len(z) == 0 {
			return nil, err
		}
		z = bytes.TrimSuffix(z, []byte("\n"))
		return bytes.TrimSuffix(z, []byte("\r")), nil // Windows schreibt CRLF; ein echtes CR im Inhalt steht als \r da
	}
	z := &sZeile{}
	type bedingung struct {
		spalte int
		werte  []string
	}
	var nur []bedingung
	zahl, kopf, ende := 0, false, false
	for n := 0; ; n++ {
		s, err := naechste()
		if err == io.EOF {
			break
		}
		if err != nil {
			return err
		}
		if n&0x3FFF == 0 {
			if l.ctx.Err() != nil {
				return l.ctx.Err()
			}
			if n&0xFFFF == 0 && sSpeicherVoll() {
				return sGrenze
			}
		}
		if !kopf || ende {
			if !bytes.HasPrefix(s, []byte("COPY ")) {
				continue
			}
			a, b := bytes.IndexByte(s, '('), bytes.LastIndex(s, []byte(") FROM stdin;"))
			if ende || a < 0 || b < a {
				return sAufbau
			}
			namen := strings.Split(strings.ReplaceAll(string(s[a+1:b]), `"`, ""), ",")
			for i := range namen {
				namen[i] = strings.TrimSpace(namen[i])
			}
			zahl, kopf = len(namen), true
			if t == nil {
				continue
			}
			h := sha256.Sum256([]byte(strings.Join(namen, ",")))
			if hex.EncodeToString(h[:]) != t.Aufbau {
				return sAufbau
			}
			stelle := map[string]int{}
			for i, x := range namen {
				stelle[x] = i
			}
			for _, x := range spalten {
				c := -1
				x, darfFehlen := strings.CutSuffix(x, "?")
				if name := t.Spalten[x]; name != "" {
					if n, da := stelle[name]; da {
						c = n
					} else if !darfFehlen {
						return sAufbau
					}
				}
				z.spalten = append(z.spalten, c)
			}
			for name, werte := range t.Nur {
				c, da := stelle[name]
				if !da {
					return sAufbau
				}
				nur = append(nur, bedingung{c, werte})
			}
			continue
		}
		if len(s) == 2 && s[0] == '\\' && s[1] == '.' {
			ende = true
			continue
		}
		if fn == nil {
			continue
		}
		z.roh, z.start = s, append(z.start[:0], 0)
		for i, c := range s {
			if c == '\t' {
				z.start = append(z.start, i+1)
			}
		}
		if len(z.start) != zahl {
			return sBeschaedigt
		}
		z.start = append(z.start, len(s)+1)
		z.passt = true
		for _, b := range nur {
			w := z.feld(b.spalte) // ohne Wert = leerer Text
			ok := false
			for _, x := range b.werte {
				ok = ok || string(w) == x
			}
			z.passt = z.passt && ok
		}
		if z.passt || alle {
			fn(z)
		}
	}
	if !kopf || !ende {
		return sBeschaedigt
	}
	return nil
}

func sSpeicherVoll() bool {
	var m runtime.MemStats
	runtime.ReadMemStats(&m)
	return m.HeapAlloc > sSpeicherMax
}

// ---- Werte ----

// sKennung: Kennung eines Datensatzes, nur im Speicher. 36 Hex-Zeichen passen genau hinein, alles andere wird zum Prüfwert.
type sKennung [19]byte

func kennungAus(b []byte) (k sKennung, da bool) {
	if b == nil {
		return k, false
	}
	if len(b) == 36 {
		if _, err := hex.Decode(k[:18], b); err == nil {
			return k, true
		}
	}
	s := sha256.Sum256(b)
	copy(k[:18], s[:])
	k[18] = 1
	return k, true
}

const milliarde = 1_000_000_000

// sDezimal: Dezimalzahl in Milliardsteln, gerundet; ok = lesbar und klein genug.
func sDezimal(b []byte) (int64, bool) {
	neg := len(b) > 0 && b[0] == '-'
	if neg {
		b = b[1:]
	}
	var n int64
	nach, ziffern := -1, 0
	auf := false
	for _, c := range b {
		if c == '.' && nach < 0 {
			nach = 0
			continue
		}
		if c < '0' || c > '9' {
			return 0, false
		}
		ziffern++
		if nach >= 9 {
			if nach == 9 {
				auf = c >= '5'
			}
			nach++
			continue
		}
		if n > (1<<63-1-9)/10 {
			return 0, false
		}
		n = n*10 + int64(c-'0')
		if nach >= 0 {
			nach++
		}
	}
	if ziffern == 0 {
		return 0, false
	}
	for i := max(nach, 0); i < 9; i++ {
		if n > (1<<63-1)/10 {
			return 0, false
		}
		n *= 10
	}
	if auf {
		n++
	}
	if neg {
		n = -n
	}
	return n, true
}

// sTag: „2026-12-23…“ → 20261223; 0 = ohne oder unbegrenzt
func sTag(b []byte) (tag int32, ok bool) {
	if b == nil || string(b) == "infinity" || string(b) == "-infinity" {
		return 0, true
	}
	if len(b) < 10 || b[4] != '-' || b[7] != '-' || bytes.HasSuffix(b, []byte("BC")) {
		return 0, false
	}
	n := int32(0)
	for i := 0; i < 10; i++ {
		if i == 4 || i == 7 {
			continue
		}
		if b[i] < '0' || b[i] > '9' {
			return 0, false
		}
		n = n*10 + int32(b[i]-'0')
	}
	return n, true
}

// sZeitpunkt: Zeitpunkt mit Zeitzone → Tag und Sekunde des Tages in deutscher Zeit
func sZeitpunkt(b []byte) (tag, sekunde int32, ok bool) {
	s := string(b)
	for _, form := range []string{"2006-01-02 15:04:05.999999-07", "2006-01-02 15:04:05.999999-07:00"} {
		if t, err := time.Parse(form, s); err == nil {
			t = deutscheZeit(t)
			return tagZahl(t), int32(t.Hour()*3600 + t.Minute()*60 + t.Second()), true
		}
	}
	return 0, 0, false
}

func sZeitTag(b []byte) (int32, bool) {
	tag, _, ok := sZeitpunkt(b)
	return tag, ok
}

func tagZahl(t time.Time) int32      { return int32(t.Year()*10000 + int(t.Month())*100 + t.Day()) }
func deutscherTag(t time.Time) int32 { return tagZahl(deutscheZeit(t)) }

// deutscheZeit rechnet selbst um: Windows bringt Go keine Zeitzonen mit.
func deutscheZeit(t time.Time) time.Time {
	t = t.UTC()
	wechsel := func(m time.Month) time.Time { // letzter Sonntag, 1 Uhr UTC
		d := time.Date(t.Year(), m, 31, 1, 0, 0, 0, time.UTC)
		return d.AddDate(0, 0, -int(d.Weekday()))
	}
	plus := time.Hour
	if !t.Before(wechsel(time.March)) && t.Before(wechsel(time.October)) {
		plus = 2 * time.Hour
	}
	return t.Add(plus)
}

// Quartale als laufende Zahl: Jahr × 4 + Quartal − 1
func quartalVon(tag int32) int32 {
	if tag == 0 {
		return 0
	}
	return tag/10000*4 + (tag/100%100-1)/3
}
func quartalText(q int32) string { return strconv.Itoa(int(q/4)) + "-" + strconv.Itoa(int(q%4+1)) }
func quartalAus(s string) int32 {
	j, _ := strconv.Atoi(s[:4])
	return int32(j*4) + int32(s[5]-'1')
}
func quartalBeginn(q int32) int32 { return q/4*10000 + (q%4*3+1)*100 + 1 }
