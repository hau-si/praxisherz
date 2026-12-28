package main

// Eine Sperre für alles, was Zuordnung, Angaben und Schalter auf dem T2med-Server ändert. Der Dienst und die Befehle eines Administrators laufen in verschiedenen
// Prozessen: Ohne sie könnte der Dienst eine Zuordnung zurückbringen, die gerade entfernt wurde, oder eine frische Zustimmung überschreiben.
// Das Betriebssystem gibt sie frei, wenn der Prozess endet; die Datei selbst bleibt liegen und bedeutet nichts.

import (
	"errors"
	"os"
	"path/filepath"
	"time"
)

const sDateiSperre = "sicherung-sperre"

// sSperreWarten: so lange wartet ein Befehl am Rechner auf den Dienst. Der Dienst wartet nie, er kommt alle zwei Sekunden wieder vorbei.
var sSperreWarten = 30 * time.Second

var errSperre = errors.New("Auf diesem Rechner wird gerade schon etwas an der Zuordnung geändert. Bitte gleich noch einmal versuchen.")

func mitSperre(ordner string, warten time.Duration, tu func() error) error {
	for ende := time.Now().Add(warten); ; time.Sleep(50 * time.Millisecond) {
		frei, err := sperreNehmen(filepath.Join(ordner, sDateiSperre))
		if err == nil {
			defer frei()
			return tu()
		}
		if errors.Is(err, os.ErrNotExist) { // kein Datenordner, also nichts zu schützen; was fehlt, sagt der Befehl selbst
			return tu()
		}
		if !errors.Is(err, errSperre) {
			return errors.New("Nicht gespeichert. Bitte als Administrator ausführen.")
		}
		if !time.Now().Before(ende) {
			return err
		}
	}
}
