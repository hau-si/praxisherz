package main

import (
	"os"
	"path/filepath"
	"slices"
	"sort"
	"syscall"
)

// Dateisysteme im Netz: NFS, SMB/CIFS, FUSE (auch sshfs), 9p, AFS, Ceph
var sNetz = []uint32{0x6969, 0xFF534D42, 0x517B, 0xFE534D42, 0x65735546, 0x01021997, 0x5346414F, 0x00C36400}

func localOrt(pfad string) bool {
	var s syscall.Statfs_t
	return syscall.Statfs(pfad, &s) == nil && !slices.Contains(sNetz, uint32(s.Type))
}

func suchOrte(b *sBremse) (programme, orte []string) {
	for _, x := range []struct {
		basis string
		tief  int
	}{{"/", 1}, {"/srv", 2}, {"/opt", 2}, {"/var", 2}, {"/home", 2}, {"/mnt", 2}, {"/media", 3}} {
		orte = append(orte, stichwortOrdner(x.basis, x.tief, localOrt, b)...)
	}
	// laufender Datenbankdienst, der von T2med zuerst
	laeuft, _ := filepath.Glob("/proc/[0-9]*/exe")
	var andere []string
	for _, l := range laeuft {
		exe, err := os.Readlink(l)
		if err != nil || filepath.Base(exe) != "postgres" {
			continue
		}
		p := filepath.Join(filepath.Dir(exe), sLeseprogramm)
		if t := sT2medOrdner(exe); t != "" {
			programme, orte = append(programme, p), append(orte, t)
		} else {
			andere = append(andere, p)
		}
	}
	for _, o := range orte {
		if sT2medRe.MatchString(filepath.Base(o)) {
			programme = append(programme, leseprogrammIn(o, sLeseprogramm, localOrt, b)...)
		}
	}
	paket, _ := filepath.Glob("/usr/lib/postgresql/*/bin/" + sLeseprogramm)
	sort.Slice(paket, func(a, b int) bool {
		return len(paket[a]) > len(paket[b]) || len(paket[a]) == len(paket[b]) && paket[a] > paket[b]
	})
	return append(append(programme, andere...), paket...), orte
}
