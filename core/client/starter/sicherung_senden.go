package main

// Weg der Lieferungen zu Praxisherz: verschlüsselt mit dem öffentlichen Schlüssel des Empfängers (docs/MODUL-SCHNITTSTELLE.md, „Paket“).

import (
	"bytes"
	"compress/gzip"
	"crypto/aes"
	"crypto/cipher"
	"crypto/ecdh"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/json"
	"errors"
	"net/http"
	"regexp"
)

const (
	sKlarMax  = 8_000_000
	sPaketMax = 700_000
	sInfo     = "praxisherz-auswertung-v1"
)

type sPaket struct {
	Epk string `json:"epk"`
	Iv  string `json:"iv"`
	Ct  string `json:"ct"`
}

// sAntwort auf „bereit“
type sAntwort struct {
	Weiter     bool   `json:"weiter"`
	Lauf       string `json:"lauf"`
	Platz      string `json:"platz"`
	Schluessel string `json:"schluessel"`
	Vorgaben   string `json:"vorgaben"`
}

var sLaufRe = regexp.MustCompile(`^[0-9a-f]{32}$`)

// paketBauen packt und verschlüsselt mit einem Einmalschlüssel; teil = „<Lieferung>|<nr>|<von>“ bei Lieferungen in Teilen, sonst leer.
func paketBauen(klar []byte, a sAntwort, teil string) (*sPaket, error) {
	var b bytes.Buffer
	g := gzip.NewWriter(&b)
	_, _ = g.Write(klar)
	if err := g.Close(); err != nil {
		return nil, err
	}
	einmal, err := ecdh.X25519().GenerateKey(rand.Reader)
	if err != nil {
		return nil, err
	}
	iv := make([]byte, 12)
	if _, err := rand.Read(iv); err != nil {
		return nil, err
	}
	return paketMit(b.Bytes(), a, teil, einmal, iv)
}

func paketMit(gepackt []byte, a sAntwort, teil string, einmal *ecdh.PrivateKey, iv []byte) (*sPaket, error) {
	roh, err := base64.RawURLEncoding.DecodeString(a.Schluessel)
	if err != nil {
		return nil, errors.New("Schlüssel des Moduls unlesbar")
	}
	ziel, err := ecdh.X25519().NewPublicKey(roh)
	if err != nil {
		return nil, errors.New("Schlüssel des Moduls unlesbar")
	}
	z, err := einmal.ECDH(ziel)
	if err != nil {
		return nil, errors.New("Schlüssel des Moduls unbrauchbar")
	}
	epk := einmal.PublicKey().Bytes()
	hash := func(schluessel, daten []byte) []byte {
		m := hmac.New(sha256.New, schluessel)
		m.Write(daten)
		return m.Sum(nil)
	}
	k := hash(hash(append(append([]byte{}, epk...), roh...), z), append([]byte(sInfo), 1)) // HKDF mit einem Block
	block, err := aes.NewCipher(k)
	if err != nil {
		return nil, err
	}
	gcm, err := cipher.NewGCM(block)
	if err != nil {
		return nil, err
	}
	b64 := base64.RawURLEncoding.EncodeToString
	zusatz := sInfo + "|" + a.Platz + "|" + a.Lauf
	if teil != "" {
		zusatz += "|" + teil
	}
	p := &sPaket{Epk: b64(epk), Iv: b64(iv), Ct: b64(gcm.Seal(nil, iv, gepackt, []byte(zusatz)))}
	if len(p.Ct) > sPaketMax {
		return nil, sGrenze
	}
	return p, nil
}

// sWegAngabe: ein eingeschalteter Weg in der Antwort auf /agent/abholen
type sWegAngabe struct {
	Pfad  string `json:"pfad"`
	Marke string `json:"marke"`
	// nur Verzeichnis: Kennungen der gewählten Pins; fehlt das Feld (ältere Basis), gehen keine Pins mit
	Pins *[]string `json:"pins"`
	// nur Verzeichnis: welche Patienten; fehlt das Feld, gehen alle mit
	Auswahl *sAuswahl `json:"auswahl"`
	// nur Hinweise: Der Wortlaut mit dem Stand der DMP-Dokumentation und dem Arztkürzel ist in Praxisherz bestätigt
	Dmp bool `json:"dmp"`
}

// sWeg: Verbindung zum Empfänger, wie sie die letzte Antwort der Basis erlaubt hat (nur mit eigenem Zertifikat).
type sWeg struct {
	client         *http.Client
	adresse, token string
	marke          string
	lieferung      string // leer = Summen
	pins           *[]string
	auswahl        *sAuswahl
	dmp2           bool // Stand der DMP-Dokumentation: in Praxisherz bestätigt; schritt() prüft dazu die Zuordnung
}

func (w *sWeg) senden(was map[string]any, ziel any) error {
	if w.lieferung != "" {
		was["lieferung"] = w.lieferung
	}
	b, err := json.Marshal(was)
	if err != nil {
		return err
	}
	return anfrage(w.client, http.MethodPost, w.adresse, "Bearer "+w.token, b, ziel)
}

func (w *sWeg) bereit(zuordnung, sicherung, stand string) (a sAntwort, err error) {
	was := map[string]any{"action": "bereit", "zuordnung": zuordnung, "sicherung": sicherung, "stand": stand, "marke": w.marke}
	if w.lieferung == "" || w.lieferung == "summen" {
		was["kann"] = []string{"dmp"} // nur dann stehen die Behandlungsprogramme in den Vorgaben, und nur dann schickt der Agent das Feld
	}
	if w.lieferung == "hinweise" {
		kann := []string{"termine", "vertretung"} // nur dann stehen die Terminarten und „vertretung“ in den Vorgaben; ein älterer Agent kennte die Felder nicht
		if w.dmp2 {
			kann = append(kann, "dmp2")
		}
		was["kann"] = kann
	}
	if w.lieferung == "verzeichnis" {
		was["kann"] = []string{"auswahl"} // ein älterer Agent schickte alle Patienten
	}
	err = w.senden(was, &a)
	if err == nil && a.Weiter && (!sLaufRe.MatchString(a.Lauf) || !platzRe.MatchString(a.Platz)) {
		err = errors.New("Antwort des Moduls Auswertung unlesbar")
	}
	return a, err
}

func (w *sWeg) summen(a sAntwort, klar []byte) error {
	p, err := paketBauen(klar, a, "")
	if err != nil {
		return err
	}
	var r struct{ Ok bool }
	if err := w.senden(map[string]any{"action": "summen", "lauf": a.Lauf, "paket": p}, &r); err != nil {
		return err
	}
	if !r.Ok {
		return errors.New("Das Modul Auswertung hat die Summen nicht angenommen")
	}
	return nil
}

// teile schickt eine Lieferung in Teilen; der Empfänger übernimmt sie erst, wenn alle da sind. nochErlaubt bricht dazwischen ab.
func (w *sWeg) teile(a sAntwort, pakete []*sPaket, nochErlaubt func() bool) error {
	for i, p := range pakete {
		if !nochErlaubt() {
			return errAus
		}
		var r struct{ Ok bool }
		if err := w.senden(map[string]any{"action": "teil", "lauf": a.Lauf, "nr": i + 1, "von": len(pakete), "paket": p}, &r); err != nil {
			return err
		}
		if !r.Ok {
			return errors.New("Praxisherz hat die Lieferung nicht angenommen")
		}
	}
	return nil
}

var errAus = errors.New("ausgeschaltet")

func (w *sWeg) abbruch(g sGrund) error {
	return w.senden(map[string]any{"action": "abbruch", "grund": string(g)}, nil)
}
