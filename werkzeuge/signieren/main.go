// Praxisherz signieren: kleines Fenster für den Windows-PC des Herausgebers.
//
// Es zeigt die neuesten Versionen ohne Signatur, prüft Manifest und Archiv, signiert mit der passwortgeschützten Schlüsseldatei und legt
// die Signaturen in einen Ordner. Hochgeladen wird im Browser (Ordner signaturen/ im Zweig „beta“), das Programm braucht keinen Zugang zu GitHub.
// Es verschickt nichts, speichert nie den Schlüssel und das Passwort nur auf Wunsch (merken.go), schreibt kein Protokoll und aktualisiert sich nie selbst.
// Anleitung: docs/SIGNIEREN.md. Ohne Windows: scripts/release-signieren.
package main

import (
	"os"
	"path/filepath"
	"sort"
	"strings"
)

const version = "1.1.0"

// schluesselSuchen findet die private Schlüsseldatei in den Ordnern, den Hauptschlüssel vor dem Reserveschlüssel.
func schluesselSuchen(ordner ...string) string {
	var alle []string
	for _, o := range ordner {
		hier, _ := filepath.Glob(filepath.Join(o, "*.pem"))
		alle = append(alle, hier...)
	}
	var gut []string
	for _, p := range alle {
		if strings.HasSuffix(strings.ToLower(p), ".pub.pem") {
			continue
		}
		if _, _, err := schluesselBlock(p); err == nil {
			gut = append(gut, p)
		}
	}
	if len(gut) == 0 {
		return ""
	}
	sort.SliceStable(gut, func(i, j int) bool {
		return !strings.Contains(filepath.Base(gut[i]), "reserve") && strings.Contains(filepath.Base(gut[j]), "reserve")
	})
	return gut[0]
}

// ablage ist der Ordner für die fertigen Signaturen (sie sind nicht geheim).
func ablage() string {
	heim, err := os.UserHomeDir()
	if err != nil {
		heim = os.TempDir()
	}
	if d := filepath.Join(heim, "Downloads"); ordnerDa(d) {
		heim = d
	}
	return filepath.Join(heim, "Praxisherz-Signaturen")
}

func ordnerDa(p string) bool { i, err := os.Stat(p); return err == nil && i.IsDir() }
