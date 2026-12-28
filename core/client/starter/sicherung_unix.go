//go:build !windows

package main

import (
	"bufio"
	"context"
	"fmt"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"syscall"
	"time"
)

var aufServer = func() bool { return false } // nur für Windows Server (Zeilen im Protokoll); Tests setzen es

func prozessLeise(*exec.Cmd)     {}
func besitzerAdmin(string) error { return nil } // gehört schon root (sudo)
func dateiFrei(pfad string) bool { return true }

// sBesitzer: Kennung, der Programm und Ordner gehören müssen (root; Tests setzen die eigene)
var sBesitzer uint32

// nurAdminAendert: Datei und alle Ordner darüber gehören root, niemand sonst darf schreiben. Das gilt auch für Verknüpfungen auf dem Weg dorthin.
func nurAdminAendert(pfad string) bool {
	p, err := filepath.EvalSymlinks(pfad)
	return err == nil && filepath.IsAbs(pfad) && nurRoot(p) && nurRoot(filepath.Clean(pfad))
}

func nurRoot(p string) bool {
	for {
		st, err := os.Lstat(p)
		if err != nil {
			return false
		}
		s, ok := st.Sys().(*syscall.Stat_t)
		if !ok || s.Uid != 0 && s.Uid != sBesitzer || st.Mode()&os.ModeSymlink == 0 && st.Mode().Perm()&0o022 != 0 && (sBesitzer == 0 || st.Mode()&os.ModeSticky == 0) {
			return false
		}
		if p == filepath.Dir(p) {
			return true
		}
		p = filepath.Dir(p)
	}
}

// werkzeugOrt: wie angegeben. Manche Programme erkennen an ihrem Namen, was sie tun sollen; die Verknüpfungen selbst prüft nurAdminAendert.
func werkzeugOrt(pfad string) string { return pfad }

// werkzeugErlaubt: Hier gibt es keine geschützte Kopie, das Programm muss an seinem Ort sicher sein.
func werkzeugErlaubt(pfad string) bool { return nurAdminAendert(pfad) }

func werkzeugVorbereiten(_, werkzeug string) error {
	if st, err := os.Stat(werkzeug); err != nil || !st.Mode().IsRegular() {
		return fmt.Errorf("Das Leseprogramm %s fehlt auf diesem Rechner. Bitte den Ort prüfen (Praxisherz: Einrichtung → T2med → Zahlen aus T2med).", werkzeug)
	}
	if !nurAdminAendert(werkzeug) {
		return fmt.Errorf("Das Leseprogramm %s oder ein Ordner darüber gehört nicht root oder darf von anderen geändert werden. So wird es nicht benutzt.", werkzeug)
	}
	return nil
}

// sFrage zeigt eine von Hand hochgeladene Zuordnung: „ja“, „nein“ (wird gemerkt), alles andere = später
func sFrage(text string, ein io.Reader, aus io.Writer) string {
	fmt.Fprintf(aus, "%s\n\n%sAlles andere = später entscheiden.\nBitte „ja“ oder „nein“ eingeben: ", text, sHandFrage)
	zeile, _ := bufio.NewReader(ein).ReadString('\n')
	return strings.ToLower(strings.TrimSpace(zeile))
}

// sZustimmung zeigt, was erlaubt wird; nur ein ausgeschriebenes „ja“ zählt.
func sZustimmung(text string, ein io.Reader, aus io.Writer) bool {
	fmt.Fprintf(aus, "%s\n\nZustimmen? Bitte „ja“ eingeben: ", text)
	if zeile, _ := bufio.NewReader(ein).ReadString('\n'); !strings.EqualFold(strings.TrimSpace(zeile), "ja") {
		fmt.Fprintln(aus, "Abgebrochen, nichts geändert.")
		return false
	}
	return true
}

// agentBefehl: --agent-aktualisieren. Zeigt die alte und die neue Fassung; nur ein ausgeschriebenes „ja“ zählt.
func agentBefehl(ordner string, ein io.Reader, aus io.Writer) int {
	fehler := func(err error) int { fmt.Fprintln(aus, err); return 1 }
	if os.Geteuid() != 0 && sBesitzer == 0 {
		fmt.Fprintln(aus, "Bitte mit sudo ausführen.")
		return 1
	}
	n, err := agentWartet(ordner, time.Now())
	if err != nil {
		return fehler(err)
	}
	fmt.Fprintf(aus, "%s\n\nJetzt aktualisieren? Bitte „ja“ eingeben, alles andere = später: ", agentFrageText(n))
	if zeile, _ := bufio.NewReader(ein).ReadString('\n'); !strings.EqualFold(strings.TrimSpace(zeile), "ja") {
		fmt.Fprintln(aus, "Nichts geändert.")
		return 1
	}
	if err := agentZustimmen(ordner, n, time.Now()); err != nil {
		return fehler(err)
	}
	fmt.Fprintln(aus, agentFertigText)
	return 0
}

// automatikBefehl: --automatik. Beide Schalter ansehen und umschalten.
func automatikBefehl(ordner string, ein io.Reader, aus io.Writer) int {
	if os.Geteuid() != 0 && sBesitzer == 0 {
		fmt.Fprintln(aus, "Bitte mit sudo ausführen.")
		return 1
	}
	return automatikText(ordner, ein, aus)
}

// sicherungBefehl: --sicherung-einrichten [Zuordnungsdatei] (ohne Datei: was auf Zustimmung wartet), --sicherung-datei [Ziel], --sicherung-werte [Ziel], --sicherung-aus. Rückgabe: Ende-Code
func sicherungBefehl(args []string, ordner string, ein io.Reader, aus io.Writer) int {
	fehler := func(err error) int { fmt.Fprintln(aus, "Fehler:", err); return 1 }
	if os.Geteuid() != 0 && sBesitzer == 0 {
		fmt.Fprintln(aus, "Bitte mit sudo ausführen.")
		return 1
	}
	switch {
	case args[0] == "--sicherung-einrichten" && len(args) == 1: // die geladene des Herstellers
		v, err := vorschlagBereit(ordner)
		if err != nil {
			return fehler(err)
		}
		if v == nil {
			if zuordnungDa(ordner) {
				fmt.Fprintln(aus, "Es wartet keine neue Zuordnung. Die eingespielte gilt weiter.")
				return 1
			}
			fmt.Fprintln(aus, sDateiHinweis+"\n\nMit einer solchen Datei: --sicherung-einrichten <Datei>")
			return 1
		}
		if v.ablehnbar() {
			switch sFrage(v.text(), ein, aus) {
			case "ja":
			case "nein":
				text, err := v.ablehnen(time.Now())
				if err != nil {
					return fehler(err)
				}
				fmt.Fprintln(aus, text)
				return 1
			default:
				fmt.Fprintln(aus, "Abgebrochen, nichts geändert. Die Datei wartet weiter.")
				return 1
			}
		} else if !sZustimmung(v.text(), ein, aus) {
			return 1
		}
		text, err := v.uebernehmen(time.Now())
		if err != nil {
			return fehler(err)
		}
		fmt.Fprintln(aus, text)
	case args[0] == "--sicherung-einrichten" && len(args) == 2:
		roh, z, err := zuordnungOeffnen(args[1])
		if err != nil {
			return fehler(err)
		}
		v := vorschlagMit(ordner, roh, z)
		if !sZustimmung(v.text(), ein, aus) {
			return 1
		}
		text, err := v.uebernehmen(time.Now())
		if err != nil {
			return fehler(err)
		}
		fmt.Fprintln(aus, text)
	case args[0] == "--sicherung-datei" && len(args) <= 2:
		ziel := summenDateiName(time.Now())
		if len(args) == 2 {
			ziel = args[1]
		}
		fmt.Fprintln(aus, "Die letzte Datensicherung wird gelesen, das kann einige Minuten dauern …")
		if err := summenDatei(context.Background(), ordner, ziel, time.Now(), prozessNamen); err != nil {
			return fehler(err)
		}
		if !alsPersonZurueck(ziel) {
			fmt.Fprintln(aus, "Hinweis: Die Datei gehört root. Bitte beim Einlesen darauf achten.")
		}
		fmt.Fprintln(aus, "Gespeichert:", ziel)
		fmt.Fprintln(aus, "Diese Datei in Praxisherz unter Auswertung → Einlesen hineinziehen.")
	case args[0] == "--sicherung-werte" && len(args) <= 2:
		ziel := werteDateiName(time.Now())
		if len(args) == 2 {
			ziel = args[1]
		}
		fmt.Fprintln(aus, "Die letzte Datensicherung wird gelesen, das kann einige Minuten dauern …")
		if err := werteDatei(context.Background(), ordner, ziel, time.Now(), prozessNamen); err != nil {
			return fehler(err)
		}
		alsPersonZurueck(ziel)
		fmt.Fprintln(aus, "Gespeichert:", ziel)
		fmt.Fprintln(aus, sWerteHinweis)
	case args[0] == "--sicherung-aus" && len(args) == 1:
		if err := sicherungAus(ordner); err != nil {
			return fehler(err)
		}
		fmt.Fprintln(aus, "Entfernt. Der Agent aktualisiert sich wieder von selbst.")
	default:
		fmt.Fprintln(aus, "Aufruf: --sicherung-einrichten [Zuordnungsdatei] | --sicherung-datei [Ziel] | --sicherung-werte [Ziel] | --sicherung-aus")
		return 2
	}
	return 0
}
