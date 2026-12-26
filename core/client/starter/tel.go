package main

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"regexp"
	"strings"
	"unicode"
)

// telLinks: Der Server hat ein Telefon-Modul; das Programm meldet sich dann zusätzlich für Links tel:… an (Plattform.Schemata).
var telLinks bool

var telNummerRe = regexp.MustCompile(`^\+?[0-9]{3,20}$`)

func istTelLink(arg string) bool {
	return len(arg) > 4 && strings.EqualFold(arg[:4], "tel:")
}

// telNummer liest die Nummer aus einem Link tel:… (RFC 3966): ohne Parameter hinter „;“, ohne Leerzeichen, Klammern, Striche und
// Punkte; ein „+“ nur am Anfang. Alles andere (Buchstaben, *, #) wird abgelehnt – gewählt wird nur eine gewöhnliche Rufnummer.
func telNummer(arg string) (string, error) {
	if !istTelLink(arg) {
		return "", errors.New("kein Telefon-Link")
	}
	roh := strings.TrimPrefix(arg[4:], "//")
	if i := strings.IndexAny(roh, ";?"); i >= 0 {
		roh = roh[:i]
	}
	if u, err := url.PathUnescape(roh); err == nil {
		roh = u
	}
	roh = strings.NewReplacer(" ", "", "-", "", ".", "", "(", "", ")", "", "/", "", "\u00a0", "").Replace(strings.TrimSpace(roh))
	if !telNummerRe.MatchString(roh) {
		return "", errors.New("der Link enthält keine gültige Telefonnummer")
	}
	return roh, nil
}

// nummerAusText: Telefonnummer aus markiertem Text oder der Zwischenablage. Erlaubt sind nur Ziffern und die üblichen Trennzeichen
// (Leerzeichen, - / . ( ) und ein „+“ vorn), dazu ein Vorsatz wie „Tel.:“ oder „Mobil“; „(0)“ hinter der Ländervorwahl fällt weg.
// Mindestens fünf Ziffern – ein beliebiger Text mit Zahlen (Datum, Betrag, Patientennummer mit Text) wird nicht gewählt.
var telVorsatzRe = regexp.MustCompile(`(?i)^(tel(efon)?|fon|mobil|handy|festnetz|privat|dienstlich|praxis|fax)\.?\s*:?\s*`)

func nummerAusText(text string) (string, bool) {
	t := strings.TrimSpace(strings.NewReplacer("\u00a0", " ", "\u202f", " ", "\t", " ", "\r", " ", "\n", " ").Replace(text))
	if len(t) > 60 {
		return "", false
	}
	t = telVorsatzRe.ReplaceAllString(t, "")
	if strings.HasPrefix(t, "+") {
		t = strings.Replace(t, "(0)", "", 1)
	}
	var b strings.Builder
	for i, r := range t {
		switch {
		case r >= '0' && r <= '9':
			b.WriteRune(r)
		case r == '+' && i == 0:
			b.WriteRune(r)
		case strings.ContainsRune(" -/.()", r):
		default:
			return "", false
		}
	}
	nr := b.String()
	if !telNummerRe.MatchString(nr) || len(strings.TrimPrefix(nr, "+")) < 5 {
		return "", false
	}
	return nr, true
}

// Favorit: eine Zeile der Liste „Favoriten am PC“ des Telefon-Moduls (Name und Nummer einer Praxis, Klinik, Apotheke – nie Patienten).
type Favorit struct {
	Name   string `json:"name"`
	Nummer string `json:"nummer"`
}

// telAnfrage: POST an das Telefon-Modul mit dem Starter-Schlüssel (Kopf X-Praxisherz-Weg: tel).
func telAnfrage(cfg *Config, daten map[string]any, client *http.Client) (int, []byte, error) {
	if cfg.Tel == "" {
		return 0, nil, errors.New("Telefon: auf dem Praxisherz-Server ist kein Telefon-Modul bekannt")
	}
	if client == nil {
		client = pinnedClient(cfg)
	}
	daten["arbeitsplatz"] = cfg.Arbeitsplatz
	payload, _ := json.Marshal(daten)
	anfrage, err := http.NewRequest(http.MethodPost, strings.TrimRight(cfg.ServerAdresse, "/")+cfg.Tel, bytes.NewReader(payload))
	if err != nil {
		return 0, nil, err
	}
	anfrage.Header = http.Header{"Content-Type": {"application/json"}, "Authorization": {"Bearer " + cfg.StarterSchluessel}, "X-Praxisherz-Weg": {"tel"}}
	platzNennen(anfrage.Header, cfg)
	antwort, err := client.Do(anfrage)
	if err != nil {
		return 0, nil, errors.New("Telefon: der Server ist nicht erreichbar")
	}
	defer antwort.Body.Close()
	roh, _ := io.ReadAll(io.LimitReader(antwort.Body, 64<<10))
	return antwort.StatusCode, roh, nil
}

// telFavoriten holt die Favoriten und die Einstellung „markierte Nummer mit Tastenkürzel wählen“ vom Telefon-Modul. Ungültige Zeilen
// fallen weg; höchstens 20 Favoriten. Ein älteres Telefon-Modul kennt die Abfrage nicht: dann keine Favoriten, Tastenkürzel an.
func telFavoriten(cfg *Config, client *http.Client) ([]Favorit, bool, error) {
	code, roh, err := telAnfrage(cfg, map[string]any{"action": "favoriten"}, client)
	if err != nil {
		return nil, true, err
	}
	if code != http.StatusOK {
		return nil, true, fmt.Errorf("Telefon: Antwort %d", code)
	}
	var e struct {
		Favoriten []Favorit `json:"favoriten"`
		Kurztaste *bool     `json:"kurztaste"`
	}
	if json.Unmarshal(roh, &e) != nil {
		return nil, true, errors.New("Telefon: unerwartete Antwort")
	}
	aus := []Favorit{}
	for _, f := range e.Favoriten {
		name := strings.TrimSpace(strings.Map(func(r rune) rune {
			if r < 0x20 || r == 0x7f {
				return -1
			}
			return r
		}, f.Name))
		if name == "" || len([]rune(name)) > 40 || !telNummerRe.MatchString(f.Nummer) || len(aus) >= 20 {
			continue
		}
		aus = append(aus, Favorit{name, f.Nummer})
	}
	return aus, e.Kurztaste == nil || *e.Kurztaste, nil
}

// telWaehlen: Link tel:… wählen (siehe telSenden).
func telWaehlen(cfg *Config, arg string, client *http.Client) (string, error) {
	nummer, err := telNummer(arg)
	if err != nil {
		return "", err
	}
	return telSenden(cfg, nummer, client)
}

// telSenden schickt die Nummer mit der Kennung dieses PCs an das Telefon-Modul (Starter-Schlüssel, Kopf X-Praxisherz-Weg: tel).
// Das Modul lässt das Telefon des Arbeitsplatzes wählen. Hat der PC kein Telefon, antwortet es mit einem Link auf die Seite des
// Telefons (Nummer im Wählfeld); der wird zurückgegeben und im Browser geöffnet. Fehlermeldungen nennen die Nummer nie.
func telSenden(cfg *Config, nummer string, client *http.Client) (string, error) {
	if !telNummerRe.MatchString(nummer) {
		return "", errors.New("keine gültige Telefonnummer")
	}
	return telErgebnis(cfg, map[string]any{"action": "waehlen", "nummer": nummer}, client)
}

// telErgebnis schickt einen Auftrag (wählen, Akte) und liest die Antwort: ” = erledigt, sonst ein Link auf den eigenen Server.
func telErgebnis(cfg *Config, daten map[string]any, client *http.Client) (string, error) {
	code, roh, err := telAnfrage(cfg, daten, client)
	if err != nil {
		return "", errors.New(strings.Replace(err.Error(), "Telefon:", "Telefon-Link:", 1))
	}
	var e struct {
		Ok     bool   `json:"ok"`
		Link   string `json:"url"`
		Fehler string `json:"error"`
	}
	_ = json.Unmarshal(roh, &e)
	if code != http.StatusOK || (!e.Ok && e.Link == "") {
		grund := e.Fehler
		if grund == "" {
			grund = fmt.Sprintf("Antwort %d", code)
		}
		return "", fmt.Errorf("Telefon-Link: der Server lehnt ab: %s", grund)
	}
	if e.Link == "" {
		return "", nil
	}
	link, err := url.Parse(e.Link)
	server, _ := url.Parse(cfg.ServerAdresse)
	if err != nil || link.Scheme != "https" || link.Host != server.Host {
		return "", errors.New("Telefon-Link: der Server hat einen unerwarteten Link geschickt")
	}
	return e.Link, nil
}

// Treffer der Suche am Symbol (Name, Telefonnummer, Art der Nummer wie „Mobil“ oder ein Bereich eines festen Eintrags).
type Treffer struct {
	Name   string `json:"name"`
	Nummer string `json:"nummer"`
	Art    string `json:"art"`
}

// telSuchtextOk: lohnt die Suche schon? Mindestens zwei Buchstaben oder drei Ziffern (gleich Anrufe::pcSuche im Telefon-Modul).
func telSuchtextOk(q string) bool {
	buchstaben, ziffern := 0, 0
	for _, r := range q {
		switch {
		case r >= '0' && r <= '9':
			ziffern++
		case unicode.IsLetter(r):
			buchstaben++
		}
	}
	return buchstaben >= 2 || ziffern >= 3
}

// telSuche fragt das Telefon-Modul nach Namen und Nummern aus dem Patientenverzeichnis (Suchfeld am Symbol, Wunsch des Nutzers
// 21.12.2026). Der Server antwortet nur, wenn diesem PC ein Telefon zugeordnet ist. Ungültige Zeilen fallen weg; höchstens 12 Treffer.
// Suchtext und Treffer stehen nie im Protokoll.
func telSuche(cfg *Config, q string, client *http.Client) ([]Treffer, error) {
	q = strings.TrimSpace(q)
	if len([]rune(q)) > 60 {
		q = string([]rune(q)[:60])
	}
	if !telSuchtextOk(q) {
		return nil, nil
	}
	code, roh, err := telAnfrage(cfg, map[string]any{"action": "suche", "q": q}, client)
	if err != nil {
		return nil, err
	}
	var e struct {
		Treffer []Treffer `json:"treffer"`
		Fehler  string    `json:"error"`
	}
	if json.Unmarshal(roh, &e) != nil {
		return nil, errors.New("Telefon: unerwartete Antwort")
	}
	if code != http.StatusOK {
		if e.Fehler != "" {
			return nil, errors.New(kuerzen(e.Fehler, 200))
		}
		return nil, fmt.Errorf("Telefon: Antwort %d", code)
	}
	sauber := func(s string, n int) string {
		s = strings.TrimSpace(strings.Map(func(r rune) rune {
			if r < 0x20 || r == 0x7f {
				return -1
			}
			return r
		}, s))
		if len([]rune(s)) > n {
			s = string([]rune(s)[:n])
		}
		return s
	}
	aus := []Treffer{}
	for _, t := range e.Treffer {
		name := sauber(t.Name, 60)
		if name == "" || !telNummerRe.MatchString(t.Nummer) || len(aus) >= 12 {
			continue
		}
		aus = append(aus, Treffer{name, t.Nummer, sauber(t.Art, 30)})
	}
	return aus, nil
}
