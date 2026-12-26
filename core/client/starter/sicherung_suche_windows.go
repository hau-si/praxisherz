package main

import (
	"path/filepath"
	"slices"
	"syscall"
	"unsafe"
)

var (
	pGetDriveTypeW    = kernel32.NewProc("GetDriveTypeW")
	pGetLogicalDrives = kernel32.NewProc("GetLogicalDrives")
)

// localOrt: fest eingebautes Laufwerk; kein Netzlaufwerk, kein Wechseldatenträger
func localOrt(pfad string) bool {
	v := filepath.VolumeName(pfad)
	if len(v) != 2 {
		return false
	}
	r, _, _ := pGetDriveTypeW.Call(uintptr(unsafe.Pointer(w16(v + `\`))))
	return r == 3
}

func regOeffnen(pfad string) (syscall.Handle, bool) {
	var h syscall.Handle
	p, err := syscall.UTF16PtrFromString(pfad)
	return h, err == nil && syscall.RegOpenKeyEx(syscall.HKEY_LOCAL_MACHINE, p, 0, syscall.KEY_READ|syscall.KEY_WOW64_64KEY, &h) == nil
}

func regKinder(pfad string) (namen []string) {
	h, ok := regOeffnen(pfad)
	if !ok {
		return nil
	}
	defer syscall.RegCloseKey(h)
	for i := uint32(0); i < 5000; i++ {
		puffer := make([]uint16, 256)
		n := uint32(len(puffer))
		if syscall.RegEnumKeyEx(h, i, &puffer[0], &n, nil, nil, nil, nil) != nil {
			break
		}
		namen = append(namen, syscall.UTF16ToString(puffer[:n]))
	}
	return namen
}

func regText(pfad, name string) string {
	h, ok := regOeffnen(pfad)
	if !ok {
		return ""
	}
	defer syscall.RegCloseKey(h)
	puffer := make([]uint16, 2048)
	n, art := uint32(len(puffer)*2), uint32(0)
	p, _ := syscall.UTF16PtrFromString(name)
	if syscall.RegQueryValueEx(h, p, nil, &art, (*byte)(unsafe.Pointer(&puffer[0])), &n) != nil || art != syscall.REG_SZ && art != syscall.REG_EXPAND_SZ {
		return ""
	}
	return syscall.UTF16ToString(puffer[:min(int(n)/2, len(puffer))])
}

func suchOrte(b *sBremse) (programme, orte []string) {
	const datei = sLeseprogramm + ".exe"
	var andere, t2med []string
	// Windows-Dienste: Datenbankdienst, der von T2med zuerst
	const dienste = `SYSTEM\CurrentControlSet\Services`
	for _, d := range regKinder(dienste) {
		befehl := regText(dienste+`\`+d, "ImagePath")
		ordner, name := dienstProgramm(befehl)
		if ordner == "" {
			continue
		}
		t := sT2medOrdner(ordner)
		if t != "" {
			t2med = append(t2med, t)
		}
		if name == "pg_ctl" || name == "postgres" {
			if p := filepath.Join(ordner, datei); t != "" || sT2medRe.MatchString(d+befehl) {
				programme = append(programme, p)
			} else {
				andere = append(andere, p)
			}
		}
	}
	// installierte Programme
	for _, u := range []string{`SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall`, `SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall`} {
		for _, k := range regKinder(u) {
			if sT2medRe.MatchString(k + regText(u+`\`+k, "DisplayName")) {
				if o := regText(u+`\`+k, "InstallLocation"); pfadForm(o) && localOrt(o) {
					t2med = append(t2med, filepath.Clean(o))
				}
			}
		}
	}
	laufwerke, _, _ := pGetLogicalDrives.Call()
	for i := 0; i < 26; i++ {
		if laufwerke&(1<<i) != 0 {
			orte = append(orte, stichwortOrdner(string(rune('A'+i))+`:\`, 2, localOrt, b)...)
		}
	}
	for _, o := range orte {
		if sT2medRe.MatchString(filepath.Base(o)) {
			t2med = append(t2med, o)
		}
	}
	for _, o := range orteOhneDoppelte(slices.Clone(t2med)) { // mehrere Dienste liegen meist im selben Ordner
		programme = append(programme, leseprogrammIn(o, datei, localOrt, b)...)
	}
	return append(programme, andere...), append(orte, t2med...)
}
