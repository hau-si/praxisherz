//go:build !linux && !darwin && !windows

package main

// Übrige Systeme: kein Telefon im Agent.
const tonGeht = false

const tonMikrofonHilfe = "Das Mikrofon ist gesperrt. Bitte unter Einstellungen → Datenschutz → Mikrofon erlauben."

func tonBrowserStarten(string, string) error { return errTonBrowser }
func tonBrowserBeenden(string)               {}
