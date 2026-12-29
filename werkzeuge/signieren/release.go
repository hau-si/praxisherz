package main

// Releases lesen, prüfen und signieren. Die Regeln sind dieselben wie auf dem Praxisserver (core/lib/praxisherz/release.py).

import (
	"bytes"
	"crypto/ed25519"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"
)

const (
	repo          = "hau-si/praxisherz"
	hochladeSeite = "https://github.com/" + repo + "/upload/beta/signaturen"
	releaseFormat = "praxisherz-release-1"
	seiten        = 5 // je 100 Releases
	maxListe      = 20 << 20
	maxManifest   = 10 << 20
	maxArchiv     = 100 << 20
)

// Nur für Tests beim Bauen gesetzt (-ldflags "-X main.api=…"); im fertigen Programm fest.
var api = "https://api.github.com/repos/" + repo + "/releases"

var (
	tagForm     = regexp.MustCompile(`^(core|[a-z][a-z0-9]*(?:-[a-z0-9]+)*)-v(\d[0-9A-Za-z.-]*)$`)
	versionForm = regexp.MustCompile(`^(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})(?:-([0-9A-Za-z]+(?:\.[0-9A-Za-z]+)*))?$`)
	hexForm     = regexp.MustCompile(`^[0-9a-f]{64}$`)
)

// Version ist ein Release, das noch keine Signatur hat.
type Version struct {
	Teil, Version, Datum string
	Manifest             []byte
	Archiv               string // SHA-256 laut Manifest
	ArchivGroesse        int64
	Sicherheit           string // Text, wenn genau diese Version ein Sicherheitsupdate ist
	Ungueltig            bool   // es gibt eine Signatur, aber sie stimmt nicht
	archivURL            string
}

func (v Version) datei() string { return v.Teil + "-" + v.Version + ".manifest.json" }

var namen = map[string]string{"core": "Basis", "auswertung": "Auswertung", "doku": "Doku", "dokumente": "Dokumente", "fragebogen": "Fragebogen", "homepage": "Homepage", "kalender": "Kalender",
	"kasse": "Kasse", "personal": "Personal", "qm": "QM", "signatur": "Signatur", "sono": "Sono", "tasks": "Aufgaben", "telefon": "Telefon", "terminzettel": "Terminzettel"}

// Name, wie ihn die Praxis kennt; Unbekanntes steht so da, wie es heißt.
func (v Version) name() string {
	if n := namen[v.Teil]; n != "" {
		return n
	}
	return "unbekannt: " + v.Teil
}

type githubRelease struct {
	Tag     string `json:"tag_name"`
	Entwurf bool   `json:"draft"`
	Datum   string `json:"published_at"`
	Dateien []struct {
		Name string `json:"name"`
		URL  string `json:"browser_download_url"`
	} `json:"assets"`
}

func holen(url string, grenze int64) ([]byte, error) {
	k := &http.Client{Timeout: 10 * time.Minute, CheckRedirect: func(r *http.Request, davor []*http.Request) error {
		if r.URL.Scheme != "https" || len(davor) > 5 {
			return errors.New("Weiterleitung abgelehnt")
		}
		return nil
	}}
	a, err := http.NewRequest("GET", url, nil)
	if err != nil {
		return nil, err
	}
	a.Header.Set("User-Agent", "praxisherz-signieren")
	if strings.HasPrefix(url, api) {
		a.Header.Set("Accept", "application/vnd.github+json")
	}
	r, err := k.Do(a)
	if err != nil {
		return nil, errors.New("GitHub ist nicht erreichbar. Bitte die Internetverbindung prüfen.")
	}
	defer r.Body.Close()
	switch {
	case r.StatusCode == 403 || r.StatusCode == 429:
		return nil, errors.New("GitHub nimmt gerade keine weiteren Anfragen an. Bitte in einer Stunde noch einmal versuchen.")
	case r.StatusCode == 404:
		return nil, errors.New("GitHub zeigt die Versionen nicht (404). Ist das Repository inzwischen privat?")
	case r.StatusCode != 200:
		return nil, fmt.Errorf("GitHub antwortet mit Fehler %d.", r.StatusCode)
	}
	b, err := io.ReadAll(io.LimitReader(r.Body, grenze+1))
	if err != nil {
		return nil, errors.New("Der Download ist abgebrochen. Bitte noch einmal versuchen.")
	}
	if int64(len(b)) > grenze {
		return nil, errors.New("Eine Datei bei GitHub ist unerwartet groß.")
	}
	return b, nil
}

// offene liefert je Teil die neueste Version, wenn sie noch keine gültige Signatur hat; die Basis zuerst. Ist ein Teil nicht lesbar, fehlt nur
// er, der Grund steht in schlecht.
func offene(bekannt []Oeffentlich) (aus []Version, schlecht []string, err error) {
	type stand struct {
		v   Version
		roh githubRelease
	}
	neueste := map[string]stand{}
	for s := 1; s <= seiten; s++ {
		roh, err := holen(fmt.Sprintf("%s?per_page=100&page=%d", api, s), maxListe)
		if err != nil {
			return nil, nil, err
		}
		var liste []githubRelease
		if json.Unmarshal(roh, &liste) != nil {
			return nil, nil, errors.New("Die Antwort von GitHub ist nicht lesbar.")
		}
		for _, r := range liste {
			m := tagForm.FindStringSubmatch(r.Tag)
			if m == nil || r.Entwurf || !versionForm.MatchString(m[2]) {
				continue
			}
			if alt, da := neueste[m[1]]; da && !neuer(m[2], alt.v.Version) {
				continue
			}
			n := stand{v: Version{Teil: m[1], Version: m[2]}, roh: r}
			if len(r.Datum) >= 10 {
				n.v.Datum = r.Datum[8:10] + "." + r.Datum[5:7] + "." + r.Datum[:4]
			}
			neueste[m[1]] = n
		}
		if len(liste) < 100 {
			break
		}
	}
	for _, n := range neueste {
		v, manifest, sig := n.v, "", ""
		for _, d := range n.roh.Dateien {
			switch d.Name {
			case v.datei():
				manifest = d.URL
			case v.datei() + ".sig":
				sig = d.URL
			case v.Teil + "-" + v.Version + ".tar.gz":
				v.archivURL = d.URL
			}
		}
		if manifest == "" || v.archivURL == "" {
			continue // kein vollständiges Release (zum Beispiel aus der Anfangszeit)
		}
		roh, err := holen(manifest, maxManifest)
		if err == nil && sig != "" {
			var s []byte
			if s, err = holen(sig, 1024); err == nil {
				if gueltig(roh, s, bekannt) {
					continue
				}
				v.Ungueltig = true
			}
		}
		if err == nil {
			err = v.lesen(roh)
		}
		if err != nil {
			schlecht = append(schlecht, fmt.Sprintf("%s %s: %v", v.name(), v.Version, err))
			continue
		}
		aus = append(aus, v)
	}
	sort.Strings(schlecht)
	sort.Slice(aus, func(i, j int) bool {
		if (aus[i].Teil == "core") != (aus[j].Teil == "core") {
			return aus[i].Teil == "core"
		}
		return aus[i].Teil < aus[j].Teil
	})
	return aus, schlecht, nil
}

func gueltig(manifest, sig []byte, bekannt []Oeffentlich) bool {
	for _, o := range bekannt {
		if len(sig) == ed25519.SignatureSize && ed25519.Verify(o.Key, manifest, sig) {
			return true
		}
	}
	return false
}

// lesen prüft das Manifest: Format, Teil und Version müssen zum Release passen, die Angaben zum Archiv vollständig sein.
func (v *Version) lesen(roh []byte) error {
	// Nur genau geschriebene Namen zählen, wie auf dem Praxisserver: In eine Go-Struktur gelesen, gälte auch „Part“ für „part“.
	type objekt = map[string]json.RawMessage
	wort := func(o objekt, name string) (s string) { _ = json.Unmarshal(o[name], &s); return }
	var m, archiv objekt
	if json.Unmarshal(roh, &m) != nil {
		return errors.New("Das Manifest ist nicht lesbar.")
	}
	if kanal := wort(m, "channel"); wort(m, "format") != releaseFormat || wort(m, "part") != v.Teil || wort(m, "version") != v.Version || (kanal != "beta" && kanal != "stabil") {
		return errors.New("Das Manifest gehört nicht zu dieser Version. Bitte nicht signieren und melden.")
	}
	var groesse int64
	if json.Unmarshal(m["archive"], &archiv) != nil || json.Unmarshal(archiv["size"], &groesse) != nil || wort(archiv, "name") != v.Teil+"-"+v.Version+".tar.gz" ||
		!hexForm.MatchString(wort(archiv, "sha256")) || groesse < 1 || groesse > maxArchiv {
		return errors.New("Die Angaben zum Archiv fehlen.")
	}
	v.Manifest, v.Archiv, v.ArchivGroesse = roh, wort(archiv, "sha256"), groesse
	var sicher []objekt
	_ = json.Unmarshal(m["sicherheit"], &sicher)
	for _, s := range sicher {
		if wort(s, "version") == v.Version {
			v.Sicherheit = wort(s, "text")
		}
	}
	return nil
}

// archivPruefen lädt das Archiv und vergleicht es mit dem Manifest: Signiert wird nur, was es genau so gibt.
func (v Version) archivPruefen() error {
	b, err := holen(v.archivURL, maxArchiv)
	if err != nil {
		return err
	}
	s := sha256.Sum256(b)
	if int64(len(b)) != v.ArchivGroesse || hex.EncodeToString(s[:]) != v.Archiv {
		return errors.New("Das Archiv passt nicht zum Manifest. Nichts wurde signiert.")
	}
	return nil
}

// pruefcode fasst die gewählten Versionen in einer Zahl zusammen, zum Vergleich mit der Angabe aus einem unabhängigen Nachbau
// (scripts/release-pruefcode rechnet genauso): SHA-256 über die sortierten Zeilen „<SHA-256 des Manifests>  <Datei>“, die ersten 80 Bit.
func pruefcode(vs []Version) string {
	if len(vs) == 0 {
		return ""
	}
	var z []string
	for _, v := range vs {
		z = append(z, fmt.Sprintf("%x  %s\n", sha256.Sum256(v.Manifest), v.datei()))
	}
	sort.Slice(z, func(i, j int) bool { return z[i][66:] < z[j][66:] })
	s := sha256.Sum256([]byte(strings.Join(z, "")))
	h := hex.EncodeToString(s[:10])
	return h[:4] + "-" + h[4:8] + "-" + h[8:12] + "-" + h[12:16] + "-" + h[16:]
}

// gleicherCode vergleicht ohne Rücksicht auf Leerzeichen, Striche und Großschreibung.
func gleicherCode(a, b string) bool {
	nur := func(s string) string {
		return strings.Map(func(r rune) rune {
			if strings.ContainsRune("0123456789abcdef", r) {
				return r
			}
			if strings.ContainsRune(" -\t\r\n\u00a0", r) {
				return -1
			}
			return '?'
		}, strings.ToLower(s))
	}
	return nur(a) != "" && nur(a) == nur(b)
}

// signieren prüft zuerst alles, signiert dann und prüft jede Signatur mit dem öffentlichen Schlüssel gegen. Geschrieben wird erst am Ende.
func signieren(vs []Version, k ed25519.PrivateKey, bekannt []Oeffentlich, ordner string, melden func(string)) error {
	if len(vs) == 0 {
		return errors.New("Bitte mindestens eine Version ankreuzen.")
	}
	if _, ok := passtZu(k, bekannt); !ok {
		return errors.New("Diesem Schlüssel vertrauen die Praxisserver nicht. Es ist vermutlich die falsche Schlüsseldatei.")
	}
	sigs := make([][]byte, len(vs))
	for i, v := range vs {
		melden(fmt.Sprintf("Prüfe %s %s (%d von %d) …", v.name(), v.Version, i+1, len(vs)))
		if err := v.archivPruefen(); err != nil {
			return fmt.Errorf("%s %s: %w", v.name(), v.Version, err)
		}
		sigs[i] = ed25519.Sign(k, v.Manifest)
	}
	for i, v := range vs {
		if !gueltig(v.Manifest, sigs[i], bekannt) {
			return errors.New("Die Gegenprüfung der Signatur ist fehlgeschlagen. Nichts wurde gespeichert.")
		}
	}
	return ablegen(vs, sigs, ordner)
}

// fertige nennt die Signaturen im Ordner und, falls vorhanden, eine Datei, die dort nicht hingehört.
func fertige(ordner string) (sigs []string, fremd string) {
	da, _ := os.ReadDir(ordner)
	for _, d := range da {
		i, err := d.Info()
		if err == nil && i.Mode().IsRegular() && i.Size() == ed25519.SignatureSize && strings.HasSuffix(d.Name(), ".manifest.json.sig") {
			sigs = append(sigs, filepath.Join(ordner, d.Name()))
		} else if n := strings.ToLower(d.Name()); n != "desktop.ini" && n != "thumbs.db" {
			fremd = d.Name()
		}
	}
	return sigs, fremd
}

// ablegen: Der Ordner enthält danach genau die Signaturen dieses Durchgangs, damit man alles auf einmal hochladen kann.
func ablegen(vs []Version, sigs [][]byte, ordner string) error {
	if err := os.MkdirAll(ordner, 0o755); err != nil {
		return errors.New("Der Ordner für die Signaturen lässt sich nicht anlegen: " + ordner)
	}
	alt, fremd := fertige(ordner)
	if fremd != "" {
		return errors.New("Im Ordner " + ordner + " liegt noch etwas anderes (" + fremd + "). Bitte dort entfernen, damit nichts Falsches hochgeladen wird.")
	}
	for _, a := range alt {
		_ = os.Remove(a)
	}
	for i, v := range vs {
		ziel := filepath.Join(ordner, v.datei()+".sig")
		if err := os.WriteFile(ziel, sigs[i], 0o644); err != nil {
			return errors.New("Die Signatur lässt sich nicht speichern: " + ziel)
		}
		if da, err := os.ReadFile(ziel); err != nil || !bytes.Equal(da, sigs[i]) {
			return errors.New("Die gespeicherte Signatur ist beschädigt. Bitte noch einmal signieren.")
		}
	}
	return nil
}

// neuer vergleicht wie SemVer: Vorabversion < Endversion, Zahlen als Zahlen.
func neuer(a, b string) bool { return vergleichen(a, b) > 0 }

func vergleichen(a, b string) int {
	x, y := versionForm.FindStringSubmatch(a), versionForm.FindStringSubmatch(b)
	if x == nil || y == nil {
		return 0
	}
	for i := 1; i <= 3; i++ {
		p, _ := strconv.Atoi(x[i])
		q, _ := strconv.Atoi(y[i])
		if p != q {
			return p - q
		}
	}
	if x[4] == "" || y[4] == "" {
		return len(y[4]) - len(x[4]) // ohne Vorabteil ist neuer
	}
	s, t := strings.Split(x[4], "."), strings.Split(y[4], ".")
	for i := 0; i < len(s) && i < len(t); i++ {
		p, e1 := strconv.Atoi(s[i])
		q, e2 := strconv.Atoi(t[i])
		switch {
		case e1 == nil && e2 == nil && p != q:
			return p - q
		case e1 == nil && e2 != nil:
			return -1
		case e1 != nil && e2 == nil:
			return 1
		case e1 != nil && s[i] != t[i]:
			return strings.Compare(s[i], t[i])
		}
	}
	return len(s) - len(t)
}
