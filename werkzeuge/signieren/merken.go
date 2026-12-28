package main

import (
	"crypto/sha256"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

var codeForm = regexp.MustCompile(`^[0-9a-f]{4}(-[0-9a-f]{4}){4}$`)

// codeAusText findet den Prüfcode in einem kopierten Text. Stehen mehrere verschiedene darin, wählt das Programm keinen aus.
// Der Code kommt nur über die Zwischenablage, nie aus dem Netz: Läge er bei GitHub, ließe er sich dort zusammen mit der Version austauschen.
func codeAusText(t string) string {
	if len(t) > 4000 {
		return ""
	}
	code := ""
	for _, c := range strings.FieldsFunc(strings.ToLower(t), func(r rune) bool {
		return r != '-' && (r < '0' || r > '9') && (r < 'a' || r > 'z')
	}) {
		if !codeForm.MatchString(c) {
			continue
		}
		if code != "" && c != code {
			return ""
		}
		code = c
	}
	return code
}

// merkdatei: Hier liegt das gemerkte Passwort dieser Schlüsseldatei, verschlüsselt von Windows für dieses Windows-Konto an diesem PC (DPAPI).
// Nie neben dem Schlüssel: Wer den Stick findet, soll nicht beides haben.
func merkdatei(schluessel string) string {
	o, err := os.UserCacheDir() // unter Windows %LocalAppData%, wandert mit keinem Profil mit
	if err != nil || schluessel == "" {
		return ""
	}
	return filepath.Join(o, "Praxisherz-Signieren", fmt.Sprintf("%x", sha256.Sum256([]byte(merkname(schluessel))))[:16]+".bin")
}

// merkname: Der Stick hat nicht immer denselben Buchstaben, deshalb zählt nur der Dateiname.
func merkname(schluessel string) string {
	return "praxisherz-signieren|" + strings.ToLower(schluessel[strings.LastIndexAny(schluessel, `/\`)+1:])
}

func merkenAblegen(schluessel string, geheim []byte) error {
	p := merkdatei(schluessel)
	if p == "" {
		return os.ErrNotExist
	}
	if err := os.MkdirAll(filepath.Dir(p), 0o700); err != nil {
		return err
	}
	return os.WriteFile(p, geheim, 0o600)
}

func gemerkt(schluessel string) bool {
	_, err := os.Stat(merkdatei(schluessel))
	return err == nil
}

// vergessen meldet false, wenn die Datei danach noch da ist.
func vergessen(schluessel string) bool {
	_ = os.Remove(merkdatei(schluessel))
	return !gemerkt(schluessel)
}
