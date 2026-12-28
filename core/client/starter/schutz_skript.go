package main

import (
	"bufio"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"runtime"
	"strings"
	"time"
)

// Sichtschutz unter macOS und Linux: Das Fenster zeichnet ein kleines Skript des Symbol-Programms (symbol-macos.js über osascript,
// symbol-linux.py mit GTK). Inhalt und alles, was den Server braucht, kommen von diesem Programm – über die Aufrufe
//   --schutz                    Zustand und Texte als JSON (SchutzAnsicht)
//   --schutz-anmelden           Anmeldename und Passwort je eine Zeile über die Standardeingabe; Ausgabe: Meldung, leer = angenommen
//   --schutz-stempel pause|geht Stempeln vormerken; Ausgabe: Meldung (Ende 0 = gemerkt)
//   --schutz-knopf abmelden|aus Sitzung beenden bzw. PC herunterfahren
// So bleibt das Passwort in diesem Programm (Zertifikat des Servers geprüft wie beim Starter); die Skripte zeichnen nur.

// SchutzAnsicht: was die Skripte zeigen. Anmelden = zweiter Weg mit Passwort möglich (der Server kennt die Marke).
type SchutzAnsicht struct {
	An       bool
	Seit     int64
	Aussehen string
	Uhr      string
	Datum    string
	Kopf     string
	Zeile    string
	Anmelden bool
	Stempel  bool
	Knoepfe  bool
	Kacheln  []SchutzKachel   // Aussehen der Schaltflächen (schutz.go)
	Ruf      []SchutzRufKnopf // „Notfall“ und „Leise“ oben rechts (schutz_ruf.go); ob sie da sind und den Raum sagt „--notruf“
}

func schutzAnsicht(ordner string, jetzt time.Time) SchutzAnsicht {
	s := SichtschutzLesen(ordner)
	if !s.An {
		return SchutzAnsicht{}
	}
	t := schutzTexte(s, jetzt)
	grund := uint32(0)
	if s.Aussehen == "c" {
		grund = 0x12695d // wie in den Skripten
	}
	return SchutzAnsicht{Ruf: schutzRufKnoepfe(grund), An: true, Seit: s.Seit, Aussehen: s.Aussehen, Uhr: t.Uhr, Datum: t.Datum, Kopf: t.Kopf, Zeile: t.Zeile,
		Anmelden: s.Marke != "", Stempel: s.Stempel && s.Marke != "", Knoepfe: s.Knoepfe, Kacheln: schutzKacheln(s)}
}

// schutzAnmeldenLesen: zwei Zeilen (Anmeldename, Passwort), begrenzt wie das Anmeldefeld unter Windows.
func schutzAnmeldenLesen(eingabe io.Reader) (string, string, error) {
	r := bufio.NewReader(io.LimitReader(eingabe, 4096))
	name, _ := r.ReadString('\n')
	passwort, _ := r.ReadString('\n')
	name, passwort = strings.TrimSpace(strings.TrimRight(name, "\r\n")), strings.TrimRight(passwort, "\r\n")
	if name == "" || passwort == "" {
		return "", "", errors.New("Bitte Anmeldename und Passwort eingeben.")
	}
	if len([]rune(name)) > schutzNameMax || len([]rune(passwort)) > schutzPasswortMax {
		return "", "", errors.New("Eingabe zu lang.")
	}
	return name, passwort, nil
}

func schutzFehlerText(err error) string { return strings.TrimPrefix(err.Error(), "Server: ") }

// schutzBefehl bearbeitet die Aufrufe der Skripte. Liefert false, wenn der Aufruf keiner davon ist.
func schutzBefehl(args []string, ordner string) bool {
	if len(args) == 0 || !strings.HasPrefix(args[0], "--schutz") {
		return false
	}
	jetzt := time.Now()
	ende := func(text string, code int) {
		if text != "" {
			fmt.Println(text)
		}
		if code != 0 {
			os.Exit(code)
		}
	}
	s := SichtschutzLesen(ordner)
	switch {
	case args[0] == "--schutz" && len(args) == 1:
		data, _ := json.Marshal(schutzAnsicht(ordner, jetzt))
		fmt.Println(string(data))
	case args[0] == "--schutz-anmelden" && len(args) == 1:
		name, passwort, err := schutzAnmeldenLesen(os.Stdin)
		if err == nil && !s.An {
			return true // inzwischen aufgehoben (Karte aufgelegt)
		}
		var cfg *Config
		if err == nil {
			cfg, err = loadConfig(filepath.Join(ordner, "client.json"))
		}
		if err == nil {
			err = schutzPruefen(pinnedClient(cfg), cfg.ServerAdresse, s.Marke, name, passwort)
		}
		if err != nil {
			ende(schutzFehlerText(err), 1)
		}
	case args[0] == "--schutz-stempel" && len(args) == 2:
		a := &SchutzAktion{}
		cfg, err := loadConfig(filepath.Join(ordner, "client.json"))
		zeit := ""
		if err == nil && !(s.An && s.Stempel) {
			err = errors.New("Hier nicht möglich.")
		}
		if err == nil {
			zeit, err = schutzStempeln(pinnedClient(cfg), cfg.ServerAdresse, s.Marke, args[1])
		}
		a.Ergebnis(args[1], zeit, err, jetzt)
		if err != nil {
			ende(a.Meldung, 1)
		}
		ende(a.Meldung, 0)
	case args[0] == "--schutz-knopf" && len(args) == 2:
		if !(s.An && s.Knoepfe) {
			ende("Hier nicht möglich.", 1)
		}
		if err := sitzungBefehl(args[1]); err != nil {
			protokoll(ordner, "Sichtschutz: %s nicht möglich: %v", args[1], err)
			ende(map[string]string{"abmelden": "Abmelden", "aus": "Herunterfahren"}[args[1]]+" war nicht möglich.", 1)
		}
	default:
		ende("Unbekannter Aufruf.", 2)
	}
	return true
}

// sitzungBefehl: die Sitzung der angemeldeten Person beenden (abmelden) oder den PC herunterfahren (aus) – ohne Zwang, Programme
// mit ungespeicherter Arbeit dürfen nachfragen. Unter Windows erledigt das Fenster selbst (schutz_windows.go).
func sitzungBefehl(was string) error {
	var cmd *exec.Cmd
	switch {
	case runtime.GOOS == "darwin" && was == "abmelden":
		cmd = exec.Command("/usr/bin/osascript", "-e", `tell application "System Events" to log out`)
	case runtime.GOOS == "darwin" && was == "aus":
		cmd = exec.Command("/usr/bin/osascript", "-e", `tell application "System Events" to shut down`)
	case runtime.GOOS == "linux" && was == "abmelden":
		sitzung := os.Getenv("XDG_SESSION_ID")
		if sitzung == "" {
			return errors.New("Sitzung unbekannt")
		}
		cmd = exec.Command("loginctl", "terminate-session", sitzung)
	case runtime.GOOS == "linux" && was == "aus":
		cmd = exec.Command("systemctl", "poweroff")
	default:
		return errors.New("hier nicht möglich")
	}
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("%v %s", err, kuerzen(einzeilig(string(out)), 200))
	}
	return nil
}
