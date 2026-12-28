// praxisherz-starter: gemeinsamer Arbeitsplatz-Starter von Praxisherz.
//
// T2med ruft ihn über das URL-Schema praxisherz:// auf, z. B. praxisherz://?aktion=kasse&kontextId=…&fhirBasisUrl=…&oAuthToken=….
// Der Starter sucht die Aktion in client.json, schickt den Kontext per HTTPS an die dort
// eingetragene Adresse des Moduls (mit dem Starter-Schlüssel), öffnet den zurückgegebenen einmaligen Link im Browser
// und beendet sich. Es läuft kein Dienst. Das Serverzertifikat wird über den Fingerabdruck aus client.json geprüft.
package main

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"runtime"
	"strconv"
	"strings"
	"sync"
	"time"
)

func main() {
	// Praxisherz-Setup.exe (Programm mit angehängtem Paket) per Doppelklick: PC einrichten.
	if len(os.Args) == 1 && setupStart() {
		return
	}
	// Für das Symbol in der Menüleiste (macOS, symbol-macos.js): Zustand als JSON, Knöpfe als eigene Aufrufe.
	if len(os.Args) >= 2 && schutzBefehl(os.Args[1:], datenOrdner()) {
		return
	}
	if len(os.Args) >= 2 {
		switch os.Args[1] {
		case "--ansicht":
			fmt.Println(ansichtJSON(datenOrdner(), time.Now()))
			// macOS und Linux: Das Symbol fragt alle 5 Sekunden; dabei auch nach Aufträgen von T2med auf dem GDT-Weg sehen (gdt.go).
			if runtime.GOOS != "windows" {
				gdtPruefen(datenOrdner(), neuePlattform(datenOrdner()).GDTOrdner())
			}
			return
		case "--gdt":
			// Aufträge von T2med auf dem GDT-Weg jetzt abarbeiten (z. B. wenn T2med beim Gerät dieses Programm startet).
			gdtPruefen(datenOrdner(), neuePlattform(datenOrdner()).GDTOrdner())
			return
		case "--anruf-wahl":
			// Klick im Fenster „Anruf“ der Skripte (macOS, Linux): <Kennung> <Nr>; der Dienst öffnet die Akte (anruf.go).
			if len(os.Args) == 4 && anrufKennungRe.MatchString(os.Args[2]) {
				if nr, err := strconv.Atoi(os.Args[3]); err == nil && nr >= 0 && nr < AnrufDirekt {
					if err := AnrufWahlSchreiben(datenOrdner(), os.Args[2], nr); err != nil {
						fmt.Println("Nicht möglich: " + err.Error())
						os.Exit(1)
					}
					return
				}
			}
			os.Exit(2)
		case "--offen":
			// Fenster „Offene Ziffern“ der Skripte (macOS, Linux): Inhalt und Klicks (offen.go).
			if ende := offenBefehl(os.Args[2:], datenOrdner(), os.Stdout); ende != 0 {
				os.Exit(ende)
			}
			return
		case "--telefon":
			// Fenster „Praxisherz“ der Skripte (macOS, Linux): letzte Anrufer, Suche, Wählen, Akte (fenster.go). Antwort als JSON auf der Standardausgabe.
			data, _ := json.Marshal(telSkript(datenOrdner(), os.Args[2:], os.Stdin, browserOeffnen, nil))
			fmt.Println(string(data))
			return
		case "--notruf":
			// Notfallruf für die Skripte (macOS, Linux): Fenster und Klicks (notruf.go).
			if ende := notrufBefehl(os.Args[2:], datenOrdner(), nil, os.Stdout); ende != 0 {
				os.Exit(ende)
			}
			return
		case "--sicherung-lauf":
			// Eigener Prozess des Dienstes: Datensicherung von T2med lesen (sicherung.go), Auftrag über die Standardeingabe.
			sicherungLaufBefehl(datenOrdner(), os.Stdin, os.Stdout)
			return
		case "--sicherung-einrichten", "--sicherung-datei", "--sicherung-werte", "--sicherung-aus":
			if ende := sicherungBefehl(os.Args[1:], datenOrdner(), os.Stdin, os.Stdout); ende != 0 {
				os.Exit(ende)
			}
			return
		case automatikBefehlName:
			// Schalter auf dem T2med-Server (sicherung_schalter.go): nur hier am Rechner, nur Administratoren
			if ende := automatikBefehl(datenOrdner(), os.Stdin, os.Stdout); ende != 0 {
				os.Exit(ende)
			}
			return
		case agentBefehlName:
			// Neue Fassung auf dem T2med-Server bestätigen (agent_neu.go): nur hier am Rechner, nur Administratoren
			if ende := agentBefehl(datenOrdner(), os.Stdin, os.Stdout); ende != 0 {
				os.Exit(ende)
			}
			return
		case "--oeffnen":
			if cfg, err := loadConfig(filepath.Join(datenOrdner(), "client.json")); err == nil {
				_ = browserOeffnen(cfg, cfg.ServerAdresse+"/")
			}
			return
		case "--telefon-oeffnen":
			// „Telefon öffnen“ im Menü der Skripte (telefonfenster.go); Fehlertext auf der Standardausgabe
			if err := telFensterJetzt(datenOrdner()); err != nil {
				fmt.Print(err.Error())
			}
			return
		case "--protokoll":
			fmt.Print(protokollZeigen(datenOrdner()))
			return
		case "--anstoss":
			if err := anstossSchreiben(datenOrdner(), os.Args[2:]); err != nil {
				fmt.Println("Nicht möglich: " + err.Error() + " (Paket erneut installieren)")
			}
			return
		}
	}
	if len(os.Args) == 2 {
		switch os.Args[1] {
		case "--version":
			fmt.Println("praxisherz-starter", version, assetName)
			return
		case "--anmelden":
			// Einmal bei der Einrichtung (als Administrator): Agent mit dem Starter-Schlüssel anmelden, agent.json schreiben.
			ac, err := Anmelden(datenOrdner(), nil)
			if err != nil {
				fmt.Fprintln(os.Stderr, "Fehler:", err)
				os.Exit(1)
			}
			fmt.Println("Angemeldet als Arbeitsplatz", ac.Name)
			if ac.Wartet {
				fmt.Println("Noch ein Schritt: Dieser PC wartet auf die Freigabe.")
				fmt.Println("Ein Admin wählt in Praxisherz unter Einrichtung → Arbeitsplätze bei „" + ac.Name + "“ den Knopf „Freigeben“. Danach geht es hier von selbst weiter.")
			}
			return
		case "--tray":
			// Symbol in der Taskleiste mit Statusfenster (beim Anmelden gestartet, HKLM\…\Run).
			if err := tray(datenOrdner()); err != nil {
				fmt.Fprintln(os.Stderr, "Fehler:", err)
				os.Exit(1)
			}
			return
		case "--dienst":
			// Dauerbetrieb (geplante Aufgabe „Praxisherz-Agent“ mit Systemrechten). Nur ein Agent je PC: ein zweiter Start wartet
			// höchstens eine Minute, bis der erste endet (nach einer Aktualisierung), sonst beendet er sich.
			if !einzigerDienst() {
				if AndererAgentLebt(datenOrdner(), time.Now()) {
					return // der laufende Agent arbeitet: kein Fehler (Start der geplanten Aufgabe alle 5 Minuten)
				}
				// Nicht stumm beenden: Sonst sieht niemand, warum die Aktualisierung „hängt“ (z. B. läuft noch eine frühere Fassung
				// aus einem alten Ordner; das Installationsprogramm entfernt sie).
				logError(datenOrdner(), errors.New("ein anderer Agent läuft noch und gibt nicht frei; bitte das Paket von der Seite „Arbeitsplätze“ neu installieren"))
				return
			}
			exe, _ := os.Executable()
			_ = os.Remove(exe + ".alt")
			if reste, _ := filepath.Glob(exe + ".alt-*"); len(reste) > 0 { // Ausweichnamen früherer Aktualisierungen
				for _, r := range reste {
					_ = os.Remove(r)
				}
			}
			a := &Agent{Ordner: datenOrdner(), Programm: exe, Plattform: neuePlattform(datenOrdner()), Kartenleser: neuerKartenleser()}
			if err := a.Dienst(nil); err != nil {
				// Neues Programm eingespielt: selbst neu starten. Die geplante Aufgabe startet bei einem Ende mit Fehlercode
				// nicht neu (das hielt Agenten nach der ersten Aktualisierung an); zur Sicherheit startet sie zusätzlich alle 5 Minuten.
				neuStarten(exe)
				os.Exit(3)
			}
			return
		}
	}
	dir := configDir()
	if _, err := os.Stat(filepath.Join(datenOrdner(), "client.json")); err == nil {
		dir = datenOrdner() // eingerichtet mit Agent: Einstellungen im gemeinsamen Datenordner
	}
	arg := urlArgument(os.Args[1:])
	if arg == "" {
		fmt.Fprintln(os.Stderr, "Aufruf: praxisherz-starter --url \"praxisherz://?aktion=…&kontextId=…&fhirBasisUrl=…&oAuthToken=…\"")
		os.Exit(2)
	}
	cfg, err := loadConfig(filepath.Join(dir, "client.json"))
	if err == nil && istTelLink(arg) {
		// Link tel:… (z. B. „Anrufen“ in T2med): Das Telefon dieses Arbeitsplatzes wählt sofort. Die Nummer kommt nie ins Protokoll.
		var link string
		nummer, falsch := telNummer(arg)
		if falsch == nil {
			var da bool
			if da, err = tonWaehlen(nummer, ""); da { // dieser Rechner telefoniert selbst (ton.go)
				if err != nil {
					logError(dir, err)
					os.Exit(1)
				}
				return
			}
		}
		if link, err = telWaehlen(cfg, arg, nil); err == nil && link != "" {
			err = browserOeffnen(cfg, link)
		}
		if err != nil {
			logError(dir, err)
			os.Exit(1)
		}
		return
	}
	if err == nil {
		if fenster, e := offenAusLink(cfg, dir, arg); fenster { // Fenster an diesem PC statt Browser
			if e != nil {
				logError(dir, e)
				os.Exit(1)
			}
			return
		}
		offenSchliessen(dir) // womöglich ein anderer Patient
		var link string
		link, err = run(cfg, arg, nil)
		if err == nil {
			err = browserOeffnen(cfg, link)
		}
	}
	if err != nil {
		logError(dir, err)
		fmt.Fprintln(os.Stderr, "Fehler:", err)
		os.Exit(1)
	}
}

// configDir ist der Ordner des Programms: dort liegen client.json und server.crt.
func configDir() string {
	exe, err := os.Executable()
	if err != nil {
		return "."
	}
	return filepath.Dir(exe)
}

func urlArgument(args []string) string {
	for i, a := range args {
		if a == "--url" && i+1 < len(args) {
			return args[i+1]
		}
	}
	if len(args) == 1 {
		return args[0]
	}
	return ""
}

func openBrowser(link string) error {
	var cmd *exec.Cmd
	switch runtime.GOOS {
	case "windows":
		cmd = exec.Command("rundll32", "url.dll,FileProtocolHandler", link)
	case "darwin":
		cmd = exec.Command("open", link)
	default:
		cmd = exec.Command("xdg-open", link)
	}
	return cmd.Start()
}

// logError schreibt den Fehler (ohne Zugangsdaten) ins Protokoll starter.log.
func logError(dir string, err error) { protokoll(dir, "Fehler: %v", err) }

// ProtokollGroesse: wird starter.log größer, beginnt es neu (die vorige Fassung bleibt als starter.log.1).
const ProtokollGroesse = 512 * 1024

// protokoll schreibt eine Zeile (ohne Zugangsdaten und Patientendaten) nach starter.log im Ordner dir. Darf der Benutzer dort nicht
// schreiben (Datenordner des Agents, nur für das System beschreibbar), landet die Zeile im eigenen Ordner des Benutzers.
func protokoll(dir, format string, args ...any) {
	zeile := fmt.Sprintf("%s %s\n", nowString(), strings.TrimSpace(fmt.Sprintf(format, args...)))
	for i, d := range []string{dir, ""} {
		if i == 1 {
			d = benutzerOrdner() // erst, wenn der Datenordner nicht beschreibbar ist
		}
		if d == "" {
			continue
		}
		datei := filepath.Join(d, "starter.log")
		protokollPflegen(d, time.Now())
		if st, err := os.Stat(datei); err == nil && st.Size() > ProtokollGroesse {
			_ = os.Rename(datei, datei+".1")
		}
		f, err := os.OpenFile(datei, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0o644)
		if err != nil {
			continue
		}
		_, err = f.WriteString(zeile)
		f.Close()
		if err == nil {
			return
		}
	}
}

// KartenzeilenTage: So lange bleiben Zeilen zur Mitarbeiterkarte (aufgelegt, abgenommen, Sichtschutz, Anmeldung in T2med) in starter.log.
const KartenzeilenTage = 7

// kartenzeile: Zeile mit Zeitpunkt, die zur Mitarbeiterkarte gehört (auch die Meldungen des Symbols dazu).
var kartenzeile = regexp.MustCompile(`^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d) (?:Symbol: )?(?:Karte|Kartenwechsel|Sichtschutz|Rechner sperren|T2med-Anmeldung)\b`)

var (
	pflegeMu    sync.Mutex
	pflegeStand = map[string]string{} // Ordner → Tag, an dem dort zuletzt aufgeräumt wurde
)

// protokollPflegen entfernt einmal am Tag die alten Kartenzeilen aus starter.log und starter.log.1 im Ordner d. Alle anderen Zeilen bleiben.
func protokollPflegen(d string, jetzt time.Time) {
	pflegeMu.Lock()
	defer pflegeMu.Unlock()
	tag := jetzt.Format("2006-01-02")
	if pflegeStand[d] == tag {
		return
	}
	pflegeStand[d] = tag
	grenze := jetzt.AddDate(0, 0, -KartenzeilenTage).Format("2006-01-02 15:04:05")
	for _, name := range []string{"starter.log", "starter.log.1"} {
		datei := filepath.Join(d, name)
		alt, err := os.ReadFile(datei)
		if err != nil {
			continue
		}
		neu := kartenzeilenOhne(alt, grenze)
		if len(neu) == len(alt) {
			continue
		}
		// Erst daneben schreiben, dann tauschen: Bricht es ab oder fehlt das Recht dazu, bleibt das Protokoll, wie es ist (morgen wieder).
		tmp := datei + ".neu"
		if os.WriteFile(tmp, neu, 0o644) != nil || os.Rename(tmp, datei) != nil {
			_ = os.Remove(tmp)
		}
	}
}

// kartenzeilenOhne: Inhalt ohne die Kartenzeilen vor grenze (Zeitpunkt wie in nowString).
func kartenzeilenOhne(b []byte, grenze string) []byte {
	neu := make([]byte, 0, len(b))
	for _, z := range bytes.SplitAfter(b, []byte("\n")) {
		if m := kartenzeile.FindSubmatch(z); m != nil && string(m[1]) < grenze {
			continue
		}
		neu = append(neu, z...)
	}
	return neu
}

// protokollDatei: starter.log des Agents im Datenordner, sonst das des Benutzers; "" wenn es keins gibt.
func protokollDatei(ordner string) string {
	for i, d := range []string{ordner, ""} {
		if i == 1 {
			d = benutzerOrdner()
		}
		if d == "" {
			continue
		}
		if st, err := os.Stat(filepath.Join(d, "starter.log")); err == nil && st.Mode().IsRegular() {
			return filepath.Join(d, "starter.log")
		}
	}
	return ""
}

// benutzerOrdner: eigener Ordner des angemeldeten Benutzers für das Protokoll (%LOCALAPPDATA%\Praxisherz), "" wenn unbekannt.
func benutzerOrdner() string {
	d, err := os.UserCacheDir()
	if err != nil || d == "" {
		return ""
	}
	d = filepath.Join(d, "Praxisherz")
	if os.MkdirAll(d, 0o700) != nil {
		return ""
	}
	return d
}

// ansichtJSON: Inhalt des Symbols (wie das Statusfenster unter Windows) und ob sich der Agent inzwischen aktualisiert hat.
func ansichtJSON(ordner string, jetzt time.Time) string {
	s, ok := StatusLesen(ordner)
	// Tel: Der Server hat ein Telefon-Modul (client.json) – das Mac-Symbol macht die Hilfs-App dann einmal je Benutzer zum Programm für tel-Links.
	tel := false
	if cfg, err := loadConfig(filepath.Join(ordner, "client.json")); err == nil {
		tel = cfg.Tel != ""
	}
	v := AnsichtBauen(s, ok, jetzt)
	data, _ := json.Marshal(struct {
		Ansicht
		Neustart bool
		Tel      bool
		Hoerer   bool // dieser Rechner ist selbst das Telefon: „Telefon öffnen“ im Menü
		Kurz     Kurzfassung
	}{v, AgentAktualisiert(s, ok, version), tel, tel && telFensterDa(), AnsichtKurz(v)})
	return string(data)
}

var anstossName = regexp.MustCompile(`^[^\n\r/\\]{1,80}$`)

// anstossSchreiben: „drucker-pruefen“ (leer) oder „drucker-entfernen“ mit den bestätigten Namen; der Agent liest die Datei.
func anstossSchreiben(ordner string, args []string) error {
	if len(args) == 0 || (args[0] != "drucker-pruefen" && args[0] != "drucker-entfernen") {
		return errors.New("unbekannter Anstoß")
	}
	namen := args[1:]
	if args[0] == "drucker-pruefen" {
		namen = nil
	} else if len(namen) == 0 || len(namen) > 20 {
		return errors.New("keine Drucker gewählt")
	}
	for _, n := range namen {
		if !anstossName.MatchString(n) {
			return errors.New("ungültiger Druckername")
		}
	}
	return os.WriteFile(filepath.Join(ordner, "anstoss", args[0]), []byte(strings.Join(namen, "\n")), 0o666)
}
