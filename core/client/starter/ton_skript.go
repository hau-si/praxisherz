package main

// Fenster der Skripte (symbol-macos.js, symbol-linux.py) ↔ Telefon im Agent (ton.go): Unix-Socket im privaten Ordner der Person (0700), angesprochen über
// „praxisherz-starter --telefon ton …“. Nummern, Tasten und Suchtexte kommen über die Standardeingabe, nie als Argument.

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"io"
	"log"
	"net"
	"net/http"
	"path/filepath"
	"time"
)

func (t *Ton) skriptKanal() error {
	l, err := kanalOeffnen(filepath.Join(t.eigen, "ton.sock"))
	if err != nil {
		return err
	}
	antwort := func(w http.ResponseWriter, was any, err error) {
		w.Header().Set("Content-Type", "application/json")
		if err != nil {
			was = map[string]any{"ok": false, "text": err.Error()}
		}
		_ = json.NewEncoder(w).Encode(was)
	}
	gut := map[string]any{"ok": true, "text": ""}
	m := http.NewServeMux()
	m.HandleFunc("/stand", func(w http.ResponseWriter, _ *http.Request) { antwort(w, t.Stand(), nil) })
	m.HandleFunc("/geraet", func(w http.ResponseWriter, r *http.Request) {
		roh, _ := io.ReadAll(io.LimitReader(r.Body, 20))
		if s := string(roh); s == "rechner" || s == "tisch" {
			antwort(w, gut, t.Geraet(s))
			return
		}
		antwort(w, nil, errors.New("unbekannter Aufruf"))
	})
	m.HandleFunc("/telefone", func(w http.ResponseWriter, _ *http.Request) {
		liste, err := t.Telefone()
		antwort(w, map[string]any{"ok": true, "telefone": liste}, err)
	})
	m.HandleFunc("/tun", func(w http.ResponseWriter, r *http.Request) {
		var b TonBefehl
		if json.NewDecoder(io.LimitReader(r.Body, 4<<10)).Decode(&b) != nil {
			antwort(w, nil, errors.New("unbekannter Aufruf"))
			return
		}
		antwort(w, gut, t.Tun(b))
	})
	s := &http.Server{Handler: m, ReadHeaderTimeout: 5 * time.Second, ErrorLog: log.New(io.Discard, "", 0)}
	go func() { _ = s.Serve(l) }()
	return nil
}

// tonUmgebung: Wo das Skript die Lage nachsieht (ton.go lageMelden); leer = kein Telefon im Agent.
func tonUmgebung(t *Ton) string {
	if t == nil {
		return "PRAXISHERZ_TON="
	}
	return "PRAXISHERZ_TON=" + filepath.Join(t.eigen, "lage")
}

var errKeinTon = errors.New("Das Telefon im Agent läuft an diesem Rechner nicht.")

// tonFragen: Frage an das laufende Programm am Symbol dieser Person.
func tonFragen(pfad string, roh []byte) (map[string]any, error) {
	eigen := tonOrdner()
	if eigen == "" {
		return nil, errKeinTon
	}
	c := &http.Client{Timeout: 50 * time.Second, Transport: &http.Transport{DisableKeepAlives: true,
		DialContext: func(context.Context, string, string) (net.Conn, error) {
			return kanalVerbinden(filepath.Join(eigen, "ton.sock"))
		}}}
	r, err := c.Post("http://praxisherz/"+pfad, "application/json", bytes.NewReader(roh))
	if err != nil {
		return nil, errKeinTon
	}
	defer r.Body.Close()
	var a map[string]any
	if json.NewDecoder(io.LimitReader(r.Body, 256<<10)).Decode(&a) != nil || a == nil {
		return nil, errKeinTon
	}
	if ok, _ := a["ok"].(bool); !ok {
		text, _ := a["text"].(string)
		return nil, errors.New(text)
	}
	return a, nil
}

// tonWaehlen: Telefoniert dieser Rechner im Agent, wählt er selbst; erledigt = false: der bisherige Weg über den Server gilt.
func tonWaehlen(nummer, id string) (erledigt bool, err error) {
	a, err := tonFragen("stand", nil)
	if err != nil || a["aktiv"] != "rechner" {
		return false, nil
	}
	roh, _ := json.Marshal(TonBefehl{Was: "waehlen", Nummer: nummer, ID: id})
	_, err = tonFragen("tun", roh)
	return true, err
}

// tonSkript: „--telefon ton stand | geraet <rechner|tisch> | telefone | tun“ (Auftrag als JSON über die Standardeingabe).
func tonSkript(args []string, eingabe io.Reader) (map[string]any, error) {
	switch {
	case len(args) == 1 && (args[0] == "stand" || args[0] == "telefone"):
		return tonFragen(args[0], nil)
	case len(args) == 2 && args[0] == "geraet":
		return tonFragen("geraet", []byte(args[1]))
	case len(args) == 1 && args[0] == "tun":
		roh, _ := io.ReadAll(io.LimitReader(eingabe, 4<<10))
		return tonFragen("tun", roh)
	}
	return nil, errors.New("unbekannter Aufruf")
}
