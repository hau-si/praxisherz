//go:build linux

package main

import (
	"os"
	"path/filepath"
	"strconv"
	"testing"
	"time"
)

// Die Auftragsdatei nimmt nur, wer am Bildschirm sitzt; eine alte wird weggeräumt, ohne etwas zu zeigen.
func TestOffenDatei(t *testing.T) {
	if os.Getuid() == 0 {
		t.Skip("root sitzt nie am Bildschirm")
	}
	s, _, _, ordner := offenProbe(t)
	alt := linuxWurzel
	linuxWurzel = t.TempDir()
	defer func() { linuxWurzel = alt }()
	sitz := func(uid int) {
		_ = os.MkdirAll(filepath.Join(linuxWurzel, "run/systemd/seats"), 0o755)
		_ = os.WriteFile(filepath.Join(linuxWurzel, "run/systemd/seats/seat0"), []byte("ACTIVE_UID="+strconv.Itoa(uid)+"\n"), 0o644)
	}
	gdt := t.TempDir()
	datei := filepath.Join(gdt, "PHAOT2MD.gdt")
	legen := func() { _ = os.WriteFile(datei, []byte("x"), 0o644) }
	legen()
	sitz(os.Getuid() + 1)
	if da, _ := offenAusDatei(ordner, gdt, "PHAOT2MD.gdt", "auswertung-offen", time.Now()); da {
		t.Fatal("nicht am Bildschirm")
	}
	sitz(os.Getuid())
	if da, err := offenAusDatei(ordner, gdt, "PHAOT2MD.gdt", "auswertung-offen", time.Now().Add(2*OffenAlt)); da || err == nil || len(s.fragen) != 0 {
		t.Fatal("alte Datei")
	}
	if _, err := os.Lstat(datei); err == nil {
		t.Fatal("alte Datei bleibt liegen")
	}
	legen()
	if da, err := offenAusDatei(ordner, gdt, "PHAOT2MD.gdt", "auswertung-offen", time.Now()); !da || err != nil || len(s.fragen) != 1 {
		t.Fatal(da, err, len(s.fragen))
	}
	if da, _ := offenAusDatei(ordner, gdt, "PHAOT2MD.gdt", "auswertung-offen", time.Now()); da {
		t.Fatal("jede Datei einmal")
	}
}
