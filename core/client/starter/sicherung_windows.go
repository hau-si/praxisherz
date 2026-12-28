package main

import (
	"context"
	"errors"
	"fmt"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"runtime"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

var (
	comdlg32              = syscall.NewLazyDLL("comdlg32.dll")
	pGetOpenFileNameW     = comdlg32.NewProc("GetOpenFileNameW")
	pGetSaveFileNameW     = comdlg32.NewProc("GetSaveFileNameW")
	pGetNamedSecurityInfo = advapi32.NewProc("GetNamedSecurityInfoW")
	pSddlVon              = advapi32.NewProc("ConvertSecurityDescriptorToStringSecurityDescriptorW")
	pLocalFreeS           = kernel32.NewProc("LocalFree")
	pSetPriorityClass     = kernel32.NewProc("SetPriorityClass")
)

func prozessLeise(cmd *exec.Cmd) { versteckt(cmd) }

// prozessNiedrig: „Niedriger als normal“; das Leseprogramm erbt es.
func prozessNiedrig() {
	ich, _ := syscall.GetCurrentProcess()
	_, _, _ = pSetPriorityClass.Call(uintptr(ich), 0x4000)
}

func prozessNamen() []string {
	bild, err := syscall.CreateToolhelp32Snapshot(syscall.TH32CS_SNAPPROCESS, 0)
	if err != nil {
		return nil
	}
	defer syscall.CloseHandle(bild)
	var namen []string
	var e syscall.ProcessEntry32
	e.Size = uint32(unsafe.Sizeof(e))
	for err = syscall.Process32First(bild, &e); err == nil; err = syscall.Process32Next(bild, &e) {
		namen = append(namen, syscall.UTF16ToString(e.ExeFile[:]))
	}
	return namen
}

// dateiFrei: Schreibt noch jemand daran? Dann lehnt Windows ein Öffnen ab, das Schreiben durch andere ausschließt.
func dateiFrei(pfad string) bool {
	p, err := syscall.UTF16PtrFromString(pfad)
	if err != nil {
		return false
	}
	h, err := syscall.CreateFile(p, syscall.GENERIC_READ, syscall.FILE_SHARE_READ|syscall.FILE_SHARE_DELETE, nil, syscall.OPEN_EXISTING, 0, 0)
	if err != nil {
		return false
	}
	_ = syscall.CloseHandle(h)
	return true
}

func sddlVon(pfad string) string {
	p, err := syscall.UTF16PtrFromString(pfad)
	if err != nil {
		return ""
	}
	var sd uintptr
	if r, _, _ := pGetNamedSecurityInfo.Call(uintptr(unsafe.Pointer(p)), 1 /* Datei */, 1|4 /* Besitzer, Rechte */, 0, 0, 0, 0, uintptr(unsafe.Pointer(&sd))); r != 0 {
		return ""
	}
	defer pLocalFreeS.Call(sd)
	var text *uint16
	if r, _, _ := pSddlVon.Call(sd, 1, 1|4, uintptr(unsafe.Pointer(&text)), 0); r == 0 {
		return ""
	}
	defer pLocalFreeS.Call(uintptr(unsafe.Pointer(text)))
	return syscall.UTF16ToString(unsafe.Slice(text, 1<<15))
}

// nurAdminAendert: Datei und Ordner dürfen nur System und Administratoren ändern, die Ordner darüber nur sie umbenennen oder ersetzen.
func nurAdminAendert(pfad string) bool {
	p, err := filepath.EvalSymlinks(pfad)
	if err != nil || !sddlGeschuetzt(sddlVon(p), sddlSchreiben) || !sddlGeschuetzt(sddlVon(filepath.Dir(p)), sddlSchreiben) {
		return false
	}
	for p = filepath.Dir(filepath.Dir(p)); p != filepath.Dir(p); p = filepath.Dir(p) { // Laufwerk selbst lässt sich nicht umbenennen
		if !sddlGeschuetzt(sddlVon(p), sddlUebernehmen) {
			return false
		}
	}
	return true
}

func besitzerAdmin(pfad string) error {
	return versteckt(exec.Command("icacls.exe", pfad, "/setowner", "*S-1-5-32-544", "/Q")).Run()
}

// werkzeugOrt: der echte Ort. Geprüft und gestartet wird damit derselbe Pfad, auch wenn jemand eine Verknüpfung auf dem Weg dorthin austauscht.
func werkzeugOrt(pfad string) string {
	if p, err := filepath.EvalSymlinks(pfad); err == nil {
		return p
	}
	return pfad
}

// werkzeugErlaubt: Wo Benutzer ändern dürfen, legt werkzeugVorbereiten eine geschützte Kopie an.
func werkzeugErlaubt(string) bool { return true }

// werkzeugVorbereiten: Liegt das Leseprogramm in einem Ordner, in dem auch Benutzer ändern dürfen (üblich auf einem zweiten Laufwerk), bekommt der
// Agent eine eigene, geschützte Kopie samt Bibliotheken. So kann niemand dem Agent, der mit Systemrechten läuft, ein anderes Programm unterschieben.
func werkzeugVorbereiten(ordner, werkzeug string) error {
	if st, err := os.Stat(werkzeug); err != nil || !st.Mode().IsRegular() {
		return fmt.Errorf("Das Leseprogramm %s fehlt auf diesem Rechner. Ist das der T2med-Server? Sonst bitte den Ort prüfen (Praxisherz: Einrichtung → T2med → Zahlen aus T2med).", werkzeug)
	}
	kopie := filepath.Join(ordner, sWerkzeugOrdner)
	if eintraege, err := os.ReadDir(kopie); err == nil {
		for _, e := range eintraege {
			if err := os.Remove(filepath.Join(kopie, e.Name())); err != nil {
				return errors.New("Die alte Kopie des Leseprogramms ist gerade in Benutzung. Bitte in einigen Minuten noch einmal versuchen.")
			}
		}
		_ = os.Remove(kopie)
	}
	if nurAdminAendert(werkzeug) {
		return nil
	}
	nein := errors.New("Das Leseprogramm ließ sich nicht geschützt ablegen. Bitte als Administrator ausführen.")
	if os.Mkdir(kopie, 0o700) != nil || besitzerAdmin(kopie) != nil {
		return nein
	}
	// Rechte vor dem Kopieren: nur System und Administratoren, die Dateien erben sie
	if versteckt(exec.Command("icacls.exe", kopie, "/inheritance:r", "/grant:r", "*S-1-5-18:(OI)(CI)F", "*S-1-5-32-544:(OI)(CI)F")).Run() != nil {
		return nein
	}
	dateien, _ := filepath.Glob(filepath.Join(filepath.Dir(werkzeug), "*.dll"))
	var summe int64
	for _, d := range append([]string{werkzeug}, dateien...) {
		n, err := kopieren(d, filepath.Join(kopie, filepath.Base(d)))
		if summe += n; err != nil || summe > 300<<20 {
			return nein
		}
	}
	if ziel := filepath.Join(kopie, filepath.Base(werkzeug)); besitzerAdmin(ziel) != nil || !nurAdminAendert(ziel) {
		return nein
	}
	return nil
}

func kopieren(von, nach string) (int64, error) {
	q, err := os.Open(von)
	if err != nil {
		return 0, err
	}
	defer q.Close()
	z, err := os.OpenFile(nach, os.O_WRONLY|os.O_CREATE|os.O_EXCL, 0o600)
	if err != nil {
		return 0, err
	}
	n, err := io.Copy(z, q)
	if e := z.Close(); err == nil {
		err = e
	}
	return n, err
}

// ---- Fenster ----

type openFileName struct {
	size                      uint32
	owner, instance           uintptr
	filter, customFilter      *uint16
	maxCustom, filterIndex    uint32
	file                      *uint16
	maxFile                   uint32
	fileTitle                 *uint16
	maxTitle                  uint32
	initialDir, title         *uint16
	flags                     uint32
	fileOffset, fileExtension uint16
	defExt                    *uint16
	custData, hook            uintptr
	template                  *uint16
	reserved                  uintptr
	reserved2, flagsEx        uint32
}

func dateiFenster(titel, vorgabe string, speichern bool) string {
	runtime.LockOSThread()
	defer runtime.UnlockOSThread()
	puffer := make([]uint16, 1024)
	copy(puffer, syscall.StringToUTF16(vorgabe))
	filter := []uint16{}
	for _, t := range []string{"Dateien von Praxisherz (*.json)", "*.json"} {
		filter = append(filter, syscall.StringToUTF16(t)...)
	}
	filter = append(filter, 0)
	o := openFileName{filter: &filter[0], file: &puffer[0], maxFile: uint32(len(puffer)), title: w16(titel), defExt: w16("json"), flags: 0x80000 | 0x8 | 0x800} // Explorer, Ordner behalten, Pfad muss da sein
	o.size = uint32(unsafe.Sizeof(o))
	ruf := pGetOpenFileNameW
	if speichern {
		ruf = pGetSaveFileNameW
		o.flags |= 0x2 // vor dem Überschreiben fragen
	} else {
		o.flags |= 0x1000 // Datei muss da sein
	}
	r, _, _ := ruf.Call(uintptr(unsafe.Pointer(&o)))
	runtime.KeepAlive(filter)
	if r == 0 {
		return ""
	}
	return syscall.UTF16ToString(puffer)
}

func sFenster(text string, art uintptr) int {
	return fensterMit("Praxisherz: T2med-Sicherung", text, art)
}
func agentFenster(text string, art uintptr) int {
	return fensterMit("Praxisherz-Agent aktualisieren", text, art)
}

func fensterMit(titel, text string, art uintptr) int {
	r, _, _ := pMessageBoxSetupW.Call(0, uintptr(unsafe.Pointer(w16(text))), uintptr(unsafe.Pointer(w16(titel))), art|0x10000)
	return int(r)
}

const (
	sInfoFenster   = 0x40
	sFehlerFenster = 0x10
	sJa, sNein     = 6, 7
)

// alsAdmin: Ohne Administratorrechte fragt Windows danach und startet denselben Aufruf neu; dieser hier endet dann.
func alsAdmin(args []string) (ende int, weiter bool) {
	if r, _, _ := pIsUserAnAdmin.Call(); r != 0 {
		return 0, true
	}
	exe, _ := os.Executable()
	teile := make([]string, len(args))
	for i, a := range args {
		teile[i] = syscall.EscapeArg(a)
	}
	if r, _, _ := pShellExecuteSetW.Call(0, uintptr(unsafe.Pointer(w16("runas"))), uintptr(unsafe.Pointer(w16(exe))), uintptr(unsafe.Pointer(w16(strings.Join(teile, " ")))), 0, 1); r <= 32 {
		sFenster("Dafür sind Administratorrechte nötig.", sFehlerFenster)
		return 1, false
	}
	return 0, false
}

// agentBefehl: --agent-aktualisieren, vom Symbol gestartet. Ja = jetzt aktualisieren, Nein = später (Vorgabe).
func agentBefehl(ordner string, _ io.Reader, _ io.Writer) int {
	if ende, weiter := alsAdmin([]string{agentBefehlName}); !weiter {
		return ende
	}
	n, err := agentWartet(ordner, time.Now())
	if err != nil {
		agentFenster(err.Error(), sInfoFenster)
		return 1
	}
	if agentFenster(agentFrageText(n)+"\n\nJa = jetzt aktualisieren. Nein = später.", 0x134) != sJa {
		return 0
	}
	if err := agentZustimmen(ordner, n, time.Now()); err != nil {
		agentFenster(err.Error(), sFehlerFenster)
		return 1
	}
	agentFenster(agentFertigText, sInfoFenster)
	return 0
}

// automatikBefehl: --automatik, je Schalter ein Fenster, mit Administratorrechten
func automatikBefehl(ordner string, _ io.Reader, _ io.Writer) int {
	if ende, weiter := alsAdmin([]string{automatikBefehlName}); !weiter {
		return ende
	}
	text, err := automatikDialog(ordner, func(t string, an bool) bool {
		if an {
			return automatikFenster(t+"\n\nAusschalten?", 0x124) == sJa // Ja/Nein, Vorgabe Nein
		}
		return automatikFenster(t+"\n\nEinschalten?", 0x134) == sJa // dazu das Warnzeichen
	})
	if err != nil {
		automatikFenster(err.Error(), sFehlerFenster)
		return 1
	}
	automatikFenster(text, sInfoFenster)
	return 0
}

func automatikFenster(text string, art uintptr) int {
	return fensterMit("Praxisherz: von selbst einspielen", text, art)
}

// sicherungBefehl: --sicherung-einrichten [Zuordnungsdatei] (ohne Datei zuerst die geladene des Herstellers), --sicherung-datei [Ziel], --sicherung-werte [Ziel], --sicherung-aus, alles mit Fenstern und Administratorrechten.
func sicherungBefehl(args []string, ordner string, _ io.Reader, _ io.Writer) int {
	if ende, weiter := alsAdmin(args); !weiter {
		return ende
	}
	fehler := func(err error) int { sFenster(err.Error(), sFehlerFenster); return 1 }
	angabe := ""
	if len(args) > 1 {
		angabe = args[1]
	}
	switch args[0] {
	case "--sicherung-einrichten":
		if angabe == "" { // zuerst, was auf Zustimmung wartet
			v, err := vorschlagBereit(ordner)
			if err != nil {
				return fehler(err)
			}
			if v != nil {
				if v.ablehnbar() { // von Hand hochgeladen: Ja/Nein/Abbrechen, Warnung, Vorgabe Nein
					switch sFenster(v.text()+"\n\n"+sHandFrage+"Abbrechen = später entscheiden.\n\nZustimmen?", 0x133) {
					case sJa:
					case sNein:
						text, err := v.ablehnen(time.Now())
						if err != nil {
							return fehler(err)
						}
						sFenster(text, sInfoFenster)
						return 0
					default:
						return 0
					}
				} else if sFenster(v.text()+"\n\nZustimmen?", 0x134) != sJa {
					return 0
				}
				text, err := v.uebernehmen(time.Now())
				if err != nil {
					return fehler(err)
				}
				sFenster(text, sInfoFenster)
				return 0
			}
		}
		if angabe == "" && zuordnungDa(ordner) {
			switch sFenster("Auf diesem Server ist schon eine Zuordnung eingespielt.\n\nJa: eine neue Zuordnungsdatei einspielen\nNein: die Zahlen der letzten Sicherung als Datei speichern (zum Einlesen von Hand)", 0x23) {
			case sJa:
			case sNein:
				return sicherungBefehl([]string{"--sicherung-datei"}, ordner, nil, nil)
			default:
				return 0
			}
		}
		if angabe == "" {
			if sFenster(sDateiHinweis+"\n\nEine solche Datei jetzt auswählen?", 0x124) != sJa {
				return 0
			}
			if angabe = dateiFenster("Zuordnungsdatei vom Hersteller auswählen (.json)", "", false); angabe == "" {
				return 0
			}
		}
		roh, z, err := zuordnungOeffnen(angabe)
		if err != nil {
			return fehler(err)
		}
		v := vorschlagMit(ordner, roh, z)
		if sFenster(v.text()+"\n\nZustimmen?", 0x134) != sJa { // Ja/Nein, Warnung, Vorgabe Nein
			return 0
		}
		text, err := v.uebernehmen(time.Now())
		if err != nil {
			return fehler(err)
		}
		sFenster(text, sInfoFenster)
	case "--sicherung-datei":
		if angabe == "" {
			if angabe = dateiFenster("Summen speichern", summenDateiName(time.Now()), true); angabe == "" {
				return 0
			}
		}
		if sFenster("Die letzte Datensicherung wird jetzt gelesen. Das dauert einige Minuten; am Ende erscheint eine Meldung.", sInfoFenster|1) != 1 {
			return 0
		}
		if err := summenDatei(context.Background(), ordner, angabe, time.Now(), prozessNamen); err != nil {
			return fehler(err)
		}
		sFenster("Gespeichert:\n"+angabe+"\n\nDiese Datei in Praxisherz unter Auswertung → Einlesen hineinziehen.", sInfoFenster)
	case "--sicherung-werte":
		if angabe == "" {
			if angabe = dateiFenster("Häufigkeiten speichern", werteDateiName(time.Now()), true); angabe == "" {
				return 0
			}
		}
		if sFenster("Die letzte Datensicherung wird jetzt gelesen. Das dauert einige Minuten; am Ende erscheint eine Meldung.", sInfoFenster|1) != 1 {
			return 0
		}
		if err := werteDatei(context.Background(), ordner, angabe, time.Now(), prozessNamen); err != nil {
			return fehler(err)
		}
		sFenster("Gespeichert:\n"+angabe+"\n\n"+sWerteHinweis, sInfoFenster)
	case "--sicherung-aus":
		if sFenster("Zuordnung entfernen und die Datensicherung nicht mehr lesen? Der Agent aktualisiert sich danach wieder von selbst.", 0x124) != sJa {
			return 0
		}
		if err := sicherungAus(ordner); err != nil {
			return fehler(err)
		}
		sFenster("Entfernt.", sInfoFenster)
	}
	return 0
}
