package main

import (
	"regexp"
	"strconv"
	"strings"
)

// Rechte an Dateien unter Windows, gelesen aus ihrer Beschreibung als Text (SDDL). Eigene Datei ohne Windows-Aufrufe, damit die Tests sie überall prüfen.

var sddlEintragRe = regexp.MustCompile(`\(([A-Z]+);([A-Z]*);([A-Za-z0-9]*);[^;]*;[^;]*;([^;)]+)[^)]*\)`)

// sddlVertraut: System, Administratoren (Gruppe, eingebautes Konto, der Domäne), Windows-Installationsdienst
func sddlVertraut(sid string) bool {
	switch sid {
	case "SY", "BA", "LA", "DA", "EA", "S-1-5-18", "S-1-5-32-544", "S-1-5-80-956008885-3418522649-1831038044-1853292631-2271478464":
		return true
	}
	return false
}

var sddlRechte = map[string]uint32{"CC": 1, "DC": 2, "LC": 4, "SW": 8, "RP": 0x10, "WP": 0x20, "DT": 0x40, "LO": 0x80, "CR": 0x100, "SD": 0x10000, "RC": 0x20000, "WD": 0x40000,
	"WO": 0x80000, "GA": 0x10000000, "GX": 0x20000000, "GW": 0x40000000, "GR": 0x80000000, "FA": 0x1f01ff, "FR": 0x120089, "FW": 0x120116, "FX": 0x1200a0, "KA": 0xf003f, "KR": 0x20019, "KW": 0x20006, "KX": 0x20019}

// sddlNurErben: Kennzeichen „IO“ (je zwei Zeichen): gilt nur für später angelegte Inhalte
func sddlNurErben(k string) bool {
	for ; len(k) >= 2; k = k[2:] {
		if k[:2] == "IO" {
			return true
		}
	}
	return false
}

const (
	sddlUebernehmen = 0x40 | 0x10000 | 0x40000 | 0x80000 | 0x10000000 // Inhalte löschen, löschen, Rechte oder Besitzer ändern, alles
	sddlSchreiben   = sddlUebernehmen | 0x2 | 0x4 | 0x40000000        // dazu ändern, anhängen, Dateien anlegen
)

// sddlGeschuetzt: Darf niemand außer den Vertrauten? maske = welche Rechte zählen. Unlesbares gilt als nicht geschützt.
func sddlGeschuetzt(sddl string, maske uint32) bool {
	o := strings.Index(sddl, "O:")
	d := strings.Index(sddl, "D:")
	if o != 0 || d < 0 {
		return false // ohne Liste darf jeder alles
	}
	besitzer := sddl[2:d]
	if g := strings.Index(besitzer, "G:"); g >= 0 {
		besitzer = besitzer[:g]
	}
	if !sddlVertraut(besitzer) {
		return false
	}
	rest := sddl[d+2:]
	eintraege := sddlEintragRe.FindAllStringSubmatch(rest, -1)
	if len(eintraege) != strings.Count(rest, "(") {
		return false
	}
	for _, e := range eintraege {
		if e[1] != "A" && e[1] != "OA" && e[1] != "XA" || sddlNurErben(e[2]) || sddlVertraut(e[4]) {
			continue // Verbote, nur für später angelegte Inhalte, Vertraute
		}
		var m uint32
		if strings.HasPrefix(e[3], "0x") {
			n, err := strconv.ParseUint(e[3][2:], 16, 32)
			if err != nil {
				return false
			}
			m = uint32(n)
		} else {
			for r := e[3]; r != ""; r = r[2:] {
				if len(r) < 2 || sddlRechte[r[:2]] == 0 {
					return false
				}
				m |= sddlRechte[r[:2]]
			}
		}
		if m&maske != 0 {
			return false
		}
	}
	return !strings.Contains(rest, "NO_ACCESS_CONTROL")
}
