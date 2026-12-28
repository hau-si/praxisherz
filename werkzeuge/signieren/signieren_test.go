package main

import (
	"bytes"
	"crypto/ed25519"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"testing"
)

// openssl legt einen Schlüssel an, genau wie scripts/schluessel-erzeugen.
func opensslSchluessel(t *testing.T, name, passwort string, mehr ...string) string {
	t.Helper()
	if _, err := exec.LookPath("openssl"); err != nil {
		t.Skip("openssl fehlt")
	}
	p := filepath.Join(t.TempDir(), name)
	arg := append([]string{"genpkey", "-algorithm", "ed25519", "-out", p}, mehr...)
	if passwort != "" {
		arg = append(arg, "-aes-256-cbc", "-pass", "pass:"+passwort)
	}
	if aus, err := exec.Command("openssl", arg...).CombinedOutput(); err != nil {
		t.Fatalf("openssl: %v %s", err, aus)
	}
	return p
}

func bekanntAus(k ed25519.PrivateKey) []Oeffentlich {
	return []Oeffentlich{{"probe", k.Public().(ed25519.PublicKey)}}
}

func TestSchluesselVonOpenSSL(t *testing.T) {
	for _, pw := range []string{"ein langes Passwort", "Größe über alles €", strings.Repeat("x", 200)} {
		p := opensslSchluessel(t, "probe.pem", pw)
		k, err := schluesselOeffnen(p, []byte(pw))
		if err != nil {
			t.Fatalf("%q: %v", pw, err)
		}
		// Gegenprobe mit openssl: Signatur aus Go ist dort gültig
		d := t.TempDir()
		os.WriteFile(filepath.Join(d, "m"), []byte("Inhalt"), 0o600)
		os.WriteFile(filepath.Join(d, "s"), ed25519.Sign(k, []byte("Inhalt")), 0o600)
		aus, err := exec.Command("openssl", "pkeyutl", "-verify", "-inkey", p, "-passin", "pass:"+pw, "-rawin", "-in", filepath.Join(d, "m"), "-sigfile", filepath.Join(d, "s")).CombinedOutput()
		if err != nil {
			t.Fatalf("openssl nimmt die Signatur nicht an: %s", aus)
		}
		for i := 0; i < 300; i++ { // falsches Auffüllen passt in einem von 256 Fällen zufällig
			if _, err := schluesselOeffnen(p, []byte(fmt.Sprint("falsch", i))); !errors.Is(err, errPasswort) {
				t.Fatalf("falsches Passwort: %v", err)
			}
		}
	}
}

func TestSchluesseldateiFalsch(t *testing.T) {
	d := t.TempDir()
	pub := filepath.Join("schluessel", "praxisherz-release-2027.pub.pem")
	if _, _, err := schluesselBlock(pub); !errors.Is(err, errDatei) {
		t.Fatal("öffentlicher Schlüssel angenommen")
	}
	gross := filepath.Join(d, "gross.pem")
	os.WriteFile(gross, make([]byte, maxSchluesseldatei+1), 0o600)
	for _, p := range []string{gross, d, filepath.Join(d, "fehlt.pem")} {
		if _, _, err := schluesselBlock(p); err == nil {
			t.Fatal(p)
		}
	}
	p := opensslSchluessel(t, "offen.pem", "")
	if _, ohne, err := schluesselBlock(p); err != nil || !ohne {
		t.Fatal("ungeschützter Schlüssel nicht erkannt", err)
	}
	if _, err := schluesselOeffnen(p, nil); err != nil {
		t.Fatal(err)
	}
	// Abgeschnittene und verdrehte Dateien: Fehler, nie ein Absturz
	roh, _ := os.ReadFile(opensslSchluessel(t, "ganz.pem", "abc"))
	b := filepath.Join(d, "b.pem")
	for i := 0; i < len(roh); i++ {
		x := bytes.Clone(roh)
		x[i] ^= 1
		os.WriteFile(b, x, 0o600)
		if k, err := schluesselOeffnen(b, []byte("abc")); err == nil && len(k) != ed25519.PrivateKeySize {
			t.Fatal(i)
		}
		os.WriteFile(b, roh[:i], 0o600)
		if _, err := schluesselOeffnen(b, []byte("abc")); err == nil && i < len(roh)-1 {
			t.Fatal("abgeschnitten angenommen", i)
		}
	}
}

func TestSchluesselSuchen(t *testing.T) {
	d := t.TempDir()
	for _, n := range []string{"praxisherz-reserve-2027.pem", "zz-release-2027.pem"} {
		roh, _ := os.ReadFile(opensslSchluessel(t, n, "abc"))
		os.WriteFile(filepath.Join(d, n), roh, 0o600)
	}
	os.WriteFile(filepath.Join(d, "a.pub.pem"), []byte("x"), 0o600)
	os.WriteFile(filepath.Join(d, "a.pem"), []byte("x"), 0o600)
	if p := schluesselSuchen(d); filepath.Base(p) != "zz-release-2027.pem" {
		t.Fatal(p)
	}
	if schluesselSuchen(t.TempDir()) != "" {
		t.Fatal("leer")
	}
}

func TestEingebauteSchluesselWieBeimServer(t *testing.T) {
	alle, err := oeffentliche()
	if err != nil || len(alle) < 1 {
		t.Fatal(err)
	}
	da, _ := filepath.Glob("../../installer/release-keys/*.pub.pem")
	if len(da) != len(alle) {
		t.Fatalf("installer/release-keys hat %d Schlüssel, das Programm %d", len(da), len(alle))
	}
	for _, p := range da {
		a, _ := os.ReadFile(p)
		b, _ := os.ReadFile(filepath.Join("schluessel", filepath.Base(p)))
		if !bytes.Equal(a, b) {
			t.Fatal(p)
		}
	}
}

var probeSchluessel = ed25519.NewKeyFromSeed(bytes.Repeat([]byte{7}, 32))
var probeBekannt = []Oeffentlich{{"probe", probeSchluessel.Public().(ed25519.PublicKey)}}

type ablageGithub struct {
	*httptest.Server
	dateien  map[string][]byte
	releases []map[string]any
}

func github(t *testing.T) *ablageGithub {
	g := &ablageGithub{dateien: map[string][]byte{}}
	g.Server = httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path == "/releases" {
			var s int
			fmt.Sscan(r.URL.Query().Get("page"), &s)
			von, bis := min((s-1)*100, len(g.releases)), min(s*100, len(g.releases))
			json.NewEncoder(w).Encode(g.releases[von:bis])
			return
		}
		b, da := g.dateien[r.URL.Path]
		if !da {
			w.WriteHeader(404)
			return
		}
		w.Write(b)
	}))
	alt := api
	api = g.URL + "/releases"
	t.Cleanup(func() { g.Close(); api = alt })
	return g
}

func (g *ablageGithub) neu(teil, version string, signiert bool, sicher string) {
	name := teil + "-" + version
	archiv := []byte("Archiv " + name)
	s := sha256.Sum256(archiv)
	m := map[string]any{"format": releaseFormat, "part": teil, "version": version, "channel": "beta",
		"archive": map[string]any{"name": name + ".tar.gz", "sha256": hex.EncodeToString(s[:]), "size": len(archiv)}, "files": map[string]any{}}
	if sicher != "" {
		m["sicherheit"] = []map[string]string{{"version": version, "text": sicher}}
	}
	roh, _ := json.Marshal(m)
	g.dateien["/"+name+".tar.gz"], g.dateien["/"+name+".manifest.json"] = archiv, roh
	if signiert {
		g.dateien["/"+name+".manifest.json.sig"] = ed25519.Sign(probeSchluessel, roh)
	}
	assets := []map[string]string{}
	for _, d := range []string{".tar.gz", ".manifest.json"} {
		assets = append(assets, map[string]string{"name": name + d, "browser_download_url": g.URL + "/" + name + d})
	}
	if signiert {
		assets = append(assets, map[string]string{"name": name + ".manifest.json.sig", "browser_download_url": g.URL + "/" + name + ".manifest.json.sig"})
	}
	g.releases = append(g.releases, map[string]any{"tag_name": teil + "-v" + version, "published_at": "2026-12-27T10:00:00Z", "assets": assets})
}

func TestVomReleaseZurSignatur(t *testing.T) {
	g := github(t)
	g.neu("kalender", "0.1.0-beta.9", false, "")
	g.neu("kalender", "0.1.0-beta.10", false, "Schließt eine Lücke.")
	g.neu("core", "0.22.0-beta.504", false, "")
	g.neu("telefon", "0.1.0-beta.2", true, "")
	g.neu("telefon", "0.1.0-beta.1", false, "") // älter als eine signierte: nicht anbieten
	for i := 0; i < 120; i++ {
		g.releases = append(g.releases, map[string]any{"tag_name": "vm-abbild"})
	}
	g.neu("qm", "1.0.0", false, "") // steht auf der zweiten Seite
	vs, schlecht, err := offene(probeBekannt)
	if err != nil || len(schlecht) > 0 {
		t.Fatal(err)
	}
	var namen []string
	for _, v := range vs {
		namen = append(namen, v.name()+" "+v.Version+" "+v.Datum)
	}
	if strings.Join(namen, "|") != "Basis 0.22.0-beta.504 27.12.2026|Kalender 0.1.0-beta.10 27.12.2026|QM 1.0.0 27.12.2026" || vs[1].Sicherheit == "" || vs[0].Sicherheit != "" {
		t.Fatal(namen)
	}
	p := opensslSchluessel(t, "p.pem", "abc")
	k, err := schluesselOeffnen(p, []byte("abc"))
	if err != nil {
		t.Fatal(err)
	}
	ordner := filepath.Join(t.TempDir(), "neu", "Signaturen")
	still := func(string) {}
	echte, _ := oeffentliche()
	if err := signieren(vs, k, echte, ordner, still); err == nil || ordnerDa(ordner) {
		t.Fatal("fremder Schlüssel angenommen")
	}
	if err := signieren(vs, k, bekanntAus(k), ordner, still); err != nil {
		t.Fatal(err)
	}
	da, _ := os.ReadDir(ordner)
	if len(da) != 3 {
		t.Fatal(da)
	}
	for _, v := range vs {
		s, _ := os.ReadFile(filepath.Join(ordner, v.datei()+".sig"))
		if !ed25519.Verify(k.Public().(ed25519.PublicKey), g.dateien["/"+v.datei()], s) {
			t.Fatal(v.Teil)
		}
	}
	// Liegt etwas Fremdes im Ordner (womöglich der Schlüssel): nichts schreiben. Sonst verschwinden nur die alten Signaturen.
	notiz := filepath.Join(ordner, "praxisherz-release-2027.pem")
	os.WriteFile(notiz, []byte("x"), 0o600)
	if err := signieren(vs[:1], k, bekanntAus(k), ordner, still); err == nil || !strings.Contains(err.Error(), "praxisherz-release-2027.pem") {
		t.Fatal(err)
	}
	os.Remove(notiz)
	if err := signieren(vs[:1], k, bekanntAus(k), ordner, still); err != nil {
		t.Fatal(err)
	}
	if da, _ = os.ReadDir(ordner); len(da) != 1 {
		t.Fatal(da)
	}
	// Archiv ausgetauscht: nichts signieren, das Vorhandene bleibt
	g.dateien["/kalender-0.1.0-beta.10.tar.gz"] = []byte("anderes")
	if err := signieren(vs, k, bekanntAus(k), ordner, still); err == nil || !strings.Contains(err.Error(), "passt nicht zum Manifest") {
		t.Fatal(err)
	}
	if signieren(nil, k, bekanntAus(k), ordner, still) == nil {
		t.Fatal("nichts gewählt")
	}
}

func TestManifestGehoertZumRelease(t *testing.T) {
	g := github(t)
	g.neu("core", "1.0.0", false, "")
	g.neu("kasse", "1.0.0", false, "")
	roh := g.dateien["/core-1.0.0.manifest.json"]
	// Ein schlechtes Manifest hält die übrigen Teile nicht auf
	g.dateien["/core-1.0.0.manifest.json"] = bytes.Replace(roh, []byte(`"part":"core"`), []byte(`"part":"qm"`), 1)
	if vs, schlecht, err := offene(probeBekannt); err != nil || len(vs) != 1 || len(schlecht) != 1 || !strings.Contains(schlecht[0], "gehört nicht zu dieser Version") {
		t.Fatal(vs, schlecht, err)
	}
	// Andere Schreibweisen zählen nicht: Der Praxisserver läse sonst etwas anderes, als hier steht
	for _, falsch := range []string{`"Part":"core","part":"qm"`, `"part":"qm","PART":"core"`, `"verſion":"1.0.0","version":"99.0.0"`} {
		x := bytes.Replace(bytes.Replace(roh, []byte(`"part":"core"`), []byte(falsch), 1), []byte(`,"version":"1.0.0"`), nil, 1)
		if v := (Version{Teil: "core", Version: "1.0.0"}); v.lesen(x) == nil {
			t.Fatal(falsch)
		}
	}
	g.releases = nil
	if vs, schlecht, err := offene(probeBekannt); err != nil || len(vs)+len(schlecht) != 0 {
		t.Fatal(vs, err)
	}
	api = g.URL + "/fehlt"
	if _, _, err := offene(probeBekannt); err == nil || !strings.Contains(err.Error(), "privat") {
		t.Fatal(err)
	}
}

func TestFalscheSignaturWirdWiederAngeboten(t *testing.T) {
	g := github(t)
	g.neu("core", "1.0.0", true, "")
	if vs, _, err := offene(probeBekannt); err != nil || len(vs) != 0 {
		t.Fatal(vs, err)
	}
	g.dateien["/core-1.0.0.manifest.json.sig"][3] ^= 1
	if vs, _, err := offene(probeBekannt); err != nil || len(vs) != 1 || !vs[0].Ungueltig {
		t.Fatal(vs, err)
	}
}

func TestStaerkerSchuetzen(t *testing.T) {
	pw := "Größe über alles €"
	p := opensslSchluessel(t, "p.pem", pw)
	b, _, _ := schluesselBlock(p)
	if n := schutzRunden(b.Bytes); n < 1 || n >= wenigRunden {
		t.Skip("openssl schützt hier schon stärker: ", n)
	}
	k, _ := schluesselOeffnen(p, []byte(pw))
	if err := staerkerSchuetzen(p, []byte(pw), k); err != nil {
		t.Fatal(err)
	}
	b, _, _ = schluesselBlock(p)
	neu, err := schluesselOeffnen(p, []byte(pw))
	if err != nil || !bytes.Equal(neu, k) || schutzRunden(b.Bytes) != vieleRunden {
		t.Fatal(err)
	}
	if _, err := schluesselOeffnen(p, []byte("falsch")); !errors.Is(err, errPasswort) {
		t.Fatal(err)
	}
	if aus, err := exec.Command("openssl", "pkey", "-in", p, "-passin", "pass:"+pw, "-noout").CombinedOutput(); err != nil {
		t.Fatalf("openssl liest die neue Datei nicht: %s", aus)
	}
	if da, _ := os.ReadDir(filepath.Dir(p)); len(da) != 1 {
		t.Fatal(da)
	}
}

// Der Code muss mit scripts/release-pruefcode übereinstimmen; dieselben Werte prüft tests/core/test_signieren.py.
func TestPruefcode(t *testing.T) {
	a, b := Version{Teil: "core", Version: "1.0.0", Manifest: []byte("eins")}, Version{Teil: "qm", Version: "2.0.0-beta.1", Manifest: []byte("zwei")}
	c := pruefcode([]Version{a, b})
	if c != "03b8-9fb4-de0c-e9c0-83c2" || c != pruefcode([]Version{b, a}) || c == pruefcode([]Version{a}) || pruefcode(nil) != "" {
		t.Fatal(c)
	}
	for _, gut := range []string{c, " " + strings.ToUpper(c) + "\r\n", strings.ReplaceAll(c, "-", ""), strings.ReplaceAll(c, "-", " ")} {
		if !gleicherCode(gut, c) {
			t.Fatal(gut)
		}
	}
	for _, schlecht := range []string{"", " ", c[1:], c + "0", "x" + c, strings.Replace(c, "-", "–", 1)} {
		if gleicherCode(schlecht, c) {
			t.Fatal(schlecht)
		}
	}
}

func TestNeuer(t *testing.T) {
	reihe := []string{"0.9.0", "0.10.0-beta.2", "0.10.0-beta.10", "0.10.0-beta.10.1", "0.10.0-rc", "0.10.0", "0.10.1", "1.0.0"}
	for i := range reihe {
		for j := range reihe {
			if neuer(reihe[i], reihe[j]) != (i > j) {
				t.Fatal(reihe[i], reihe[j])
			}
		}
	}
}

func TestPruefcodeAusKopiertemText(t *testing.T) {
	for text, soll := range map[string]string{
		"f63b-dd76-b90d-d2a2-92e6":                                          "f63b-dd76-b90d-d2a2-92e6",
		"Prüfcode (14 Teile): `F63B-dd76-b90d-d2a2-92e6`\r\n":               "f63b-dd76-b90d-d2a2-92e6",
		"f63b-dd76-b90d-d2a2-92e6 und noch einmal f63b-dd76-b90d-d2a2-92e6": "f63b-dd76-b90d-d2a2-92e6",
		"f63b-dd76-b90d-d2a2-92e6 1111-2222-3333-4444-5555":                 "",
		"f63b-dd76-b90d-d2a2-92e6-0000":                                     "",
		"mein geheimes Passwort":                                            "",
		"":                                                                  "",
		strings.Repeat("x", 5000) + " f63b-dd76-b90d-d2a2-92e6":             "",
	} {
		if ist := codeAusText(text); ist != soll {
			t.Errorf("%.60q: %q statt %q", text, ist, soll)
		}
	}
}

func TestGemerktesPasswortNieBeimSchluessel(t *testing.T) {
	heim := t.TempDir()
	t.Setenv("XDG_CACHE_HOME", heim)
	t.Setenv("LocalAppData", heim)
	a, b := `E:\praxisherz-release-2027.pem`, `F:\Kopie\praxisherz-release-2027.pem`
	if merkdatei(a) != merkdatei(b) || merkdatei(a) == merkdatei(`E:\praxisherz-reserve-2027.pem`) || !strings.HasPrefix(merkdatei(a), heim) || merkdatei("") != "" {
		t.Fatal(merkdatei(a), merkdatei(b))
	}
	if gemerkt(a) || merkenAblegen(a, []byte("verschlüsselt")) != nil || !gemerkt(b) || !vergessen(b) || gemerkt(a) || !vergessen(a) {
		t.Fatal("merken und vergessen")
	}
}
