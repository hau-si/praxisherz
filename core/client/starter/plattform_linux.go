//go:build linux

package main

// Linux: Der Agent läuft als systemd-Dienst „praxisherz-agent“ (root). Daten in /var/lib/praxisherz-agent (client.json, ca.crt,
// status.json für alle lesbar wie unter Windows; agent.json nur root). Drucker über CUPS (cups_system.go), Zertifikat im
// Zertifikatsspeicher des Systems und als Richtlinie für Chrome, Chromium und Firefox, Aufrufe aus T2med über einen Eintrag in
// /usr/share/applications, Kartenleser über pcscd (karte_linux.go), Symbol und Sichtschutz über tray_linux.go.
// Im Probelauf mit nachgestelltem System geprüft, nicht an einem Praxis-PC.

import (
	"encoding/base64"
	"encoding/json"
	"encoding/pem"
	"errors"
	"os"
	"path/filepath"
	"strings"
	"syscall"
	"time"
)

const linuxDaten = "/var/lib/praxisherz-agent"

// Für Tests umstellbar: Wurzel des Dateisystems (sonst „/“).
var linuxWurzel = "/"

func linuxPfad(p string) string { return filepath.Join(linuxWurzel, p) }

type linuxPlattform struct{ cupsSystem }

func neuePlattform(ordner string) Plattform { return &linuxPlattform{cupsSystem{ordner: ordner}} }

func datenOrdner() string { return linuxDaten }

func setupStart() bool { return false }

// desktopEintrag: Aufrufadresse praxisherz:// → dieses Programm mit --url (Pfad für die Exec-Zeile maskiert).
func desktopEintrag(programm string) string {
	exec := programm
	for _, z := range []string{`\`, `"`, `$`, "`"} {
		exec = strings.ReplaceAll(exec, z, `\`+z)
	}
	exec = strings.ReplaceAll(exec, "%", "%%")
	return "[Desktop Entry]\nType=Application\nName=Praxisherz-Starter\nExec=\"" + exec + "\" --url %u\nTerminal=false\nNoDisplay=true\nMimeType=x-scheme-handler/" + Schema + ";" + map[bool]string{true: "x-scheme-handler/tel;"}[telLinks] + "\n"
}

// schreibeWennAnders: Datei nur ersetzen, wenn sich der Inhalt ändert; liefert, ob geschrieben wurde.
func schreibeWennAnders(pfad string, daten []byte, modus os.FileMode) (bool, error) {
	if alt, err := os.ReadFile(pfad); err == nil && string(alt) == string(daten) {
		return false, nil
	}
	if err := os.MkdirAll(filepath.Dir(pfad), 0o755); err != nil {
		return false, err
	}
	return true, schreibeAtomar(pfad, daten, modus)
}

// Schemata: Eintrag für alle Benutzer; er ist der einzige für praxisherz:// und damit von selbst der Standard.
func (p *linuxPlattform) Schemata(programm string) error {
	neu, err := schreibeWennAnders(linuxPfad("/usr/share/applications/praxisherz-starter.desktop"), []byte(desktopEintrag(programm)), 0o644)
	if err != nil {
		return err
	}
	if neu && linuxWurzel == "/" {
		_, _ = befehl("update-desktop-database", "/usr/share/applications")
	}
	// Links tel:… – Vorgabe für alle Benutzer in /etc/xdg/mimeapps.list, aber nur, solange dort nichts anderes für tel steht
	// (die Wahl einer Person in ihrem eigenen Konto geht ohnehin vor). Ohne Telefon-Modul fällt nur die eigene Zeile wieder weg.
	liste := linuxPfad("/etc/xdg/mimeapps.list")
	alt, _ := os.ReadFile(liste)
	if inhalt, anders := mimeappsTel(string(alt), telLinks); anders {
		if _, err := schreibeWennAnders(liste, []byte(inhalt), 0o644); err != nil {
			return err
		}
	}
	return nil
}

const telMimeZeile = "x-scheme-handler/tel=praxisherz-starter.desktop"

// mimeappsTel: Inhalt von mimeapps.list mit (an) bzw. ohne die eigene Vorgabe für tel-Links; alles andere bleibt Zeichen für Zeichen.
// Steht dort schon ein anderes Programm für tel, wird nichts geändert. Liefert den neuen Inhalt und ob er sich geändert hat.
func mimeappsTel(alt string, an bool) (string, bool) {
	zeilen := strings.Split(alt, "\n")
	abschnitt, kopf, eigene, fremd := "", -1, -1, false
	for i, z := range zeilen {
		t := strings.TrimSpace(z)
		if strings.HasPrefix(t, "[") {
			abschnitt = t
			if t == "[Default Applications]" && kopf < 0 {
				kopf = i
			}
			continue
		}
		if abschnitt == "[Default Applications]" && strings.HasPrefix(t, "x-scheme-handler/tel=") {
			if t == telMimeZeile {
				eigene = i
			} else {
				fremd = true
			}
		}
	}
	switch {
	case an && (eigene >= 0 || fremd), !an && eigene < 0:
		return alt, false
	case !an:
		zeilen = append(zeilen[:eigene], zeilen[eigene+1:]...)
	case kopf >= 0:
		zeilen = append(zeilen[:kopf+1], append([]string{telMimeZeile}, zeilen[kopf+1:]...)...)
	default:
		vor := strings.TrimRight(alt, "\n")
		if vor != "" {
			vor += "\n\n"
		}
		return vor + "[Default Applications]\n" + telMimeZeile + "\n", true
	}
	return strings.Join(zeilen, "\n"), true
}

// Zertifizierungsstelle: (1) Zertifikatsspeicher des Systems (Debian/Ubuntu bzw. Fedora/openSUSE), (2) Richtlinie für Chrome und
// Chromium (CACertificates) und (3) für Firefox (Certificates → Install) – die Browser lesen den Speicher des Systems nicht.
// Eine vorhandene fremde Firefox-Richtlinie bleibt unangetastet.
func (p *linuxPlattform) Zertifizierungsstelle(daten []byte) error {
	block, _ := pem.Decode(daten)
	if block == nil || block.Type != "CERTIFICATE" {
		return errors.New("Zertifizierungsstelle nicht lesbar")
	}
	datei := filepath.Join(p.ordner, "ca.crt")
	if _, err := schreibeWennAnders(datei, daten, 0o644); err != nil {
		return err
	}
	var fehler []string
	for _, ziel := range [][2]string{{"/usr/local/share/ca-certificates", "update-ca-certificates"}, {"/etc/pki/ca-trust/source/anchors", "update-ca-trust"}} {
		if _, err := os.Stat(linuxPfad(ziel[0])); err != nil {
			continue
		}
		neu, err := schreibeWennAnders(linuxPfad(filepath.Join(ziel[0], "praxisherz-ca.crt")), daten, 0o644)
		if err != nil {
			fehler = append(fehler, err.Error())
		} else if neu && linuxWurzel == "/" {
			if _, err := befehl(ziel[1]); err != nil {
				fehler = append(fehler, ziel[1]+": "+err.Error())
			}
		}
	}
	chrome, _ := json.Marshal(map[string][]string{"CACertificates": {base64.StdEncoding.EncodeToString(block.Bytes)}})
	for _, ordner := range []string{"/etc/opt/chrome/policies/managed", "/etc/chromium/policies/managed"} {
		if _, err := schreibeWennAnders(linuxPfad(filepath.Join(ordner, "praxisherz.json")), append(chrome, '\n'), 0o644); err != nil {
			fehler = append(fehler, err.Error())
		}
	}
	firefox := linuxPfad("/etc/firefox/policies/policies.json")
	if alt, err := os.ReadFile(firefox); err != nil || strings.Contains(string(alt), `"praxisherz"`) {
		// Eigene Datei (Marke „praxisherz“) oder noch keine: schreiben. Der Pfad ist der im Datenordner (für alle lesbar).
		richtlinie, _ := json.MarshalIndent(map[string]any{"praxisherz": "Zertifizierungsstelle von Praxisherz (vom Praxisherz-Agent geschrieben)",
			"policies": map[string]any{"Certificates": map[string]any{"Install": []string{filepath.Join(linuxDaten, "ca.crt")}}}}, "", "  ")
		if _, err := schreibeWennAnders(firefox, append(richtlinie, '\n'), 0o644); err != nil {
			fehler = append(fehler, err.Error())
		}
	}
	if len(fehler) > 0 {
		return errors.New("Zertifikat: " + strings.Join(fehler, "; "))
	}
	return nil
}

// GDTOrdner: T2med (als Benutzer) liest und löscht die Datei.
func (p *linuxPlattform) GDTOrdner() string {
	ordner := filepath.Join(p.ordner, "GDT")
	_ = os.MkdirAll(ordner, 0o777)
	_ = os.Chmod(ordner, 0o777)
	return ordner
}

// autostartEintrag: startet das Symbol-Programm (Symbol in der Leiste und Sichtschutz, tray_linux.go) bei jeder grafischen Anmeldung.
func autostartEintrag(programm string) string {
	return strings.Replace(desktopEintrag(programm), "--url %u\nTerminal=false\nNoDisplay=true\nMimeType=x-scheme-handler/"+Schema+";\n",
		"--tray\nTerminal=false\nNoDisplay=true\nX-GNOME-Autostart-enabled=true\n", 1)
}

// Symbol: Anstoß-Ordner für alle Benutzer beschreibbar (wie unter Windows) und Autostart des Symbol-Programms für alle Benutzer.
func (p *linuxPlattform) Symbol(programm string) error {
	anstoss := filepath.Join(p.ordner, "anstoss")
	if err := os.MkdirAll(anstoss, 0o755); err != nil {
		return err
	}
	if err := os.Chmod(anstoss, 0o1777); err != nil {
		return err
	}
	_, err := schreibeWennAnders(linuxPfad("/etc/xdg/autostart/praxisherz-symbol.desktop"), []byte(autostartEintrag(programm)), 0o644)
	return err
}

// einzigerDienst: Sperrdatei; ein zweiter Agent wartet höchstens eine Minute (nach einer Aktualisierung endet der alte gleich).
var dienstSperre *os.File

func einzigerDienst() bool {
	f, err := os.OpenFile(filepath.Join(linuxDaten, "dienst.lock"), os.O_CREATE|os.O_RDWR, 0o600)
	if err != nil {
		return true
	}
	ende := time.Now().Add(time.Minute)
	for {
		if syscall.Flock(int(f.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) == nil {
			dienstSperre = f
			return true
		}
		if time.Now().After(ende) {
			_ = f.Close()
			return false
		}
		time.Sleep(2 * time.Second)
	}
}

// neuStarten: systemd startet den Dienst nach dem Ende selbst neu (Restart=always).
func neuStarten(string) {}
