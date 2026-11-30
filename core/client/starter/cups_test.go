package main

import (
	"reflect"
	"testing"
)

func TestLpstatGeraete(t *testing.T) {
	text := "device for vKasse: ipp://praxisherz.example.org:631/printers/vKasse\n" +
		"device for Buero_Laser: dnssd://Laser%20B%C3%BCro._ipp._tcp.local./?uuid=1\n" +
		"device for kaputt Name: ipp://x/printers/y\n" +
		"no system default destination\n"
	got := lpstatGeraete(text)
	want := map[string]string{"vKasse": "ipp://praxisherz.example.org:631/printers/vKasse", "Buero_Laser": "dnssd://Laser%20B%C3%BCro._ipp._tcp.local./?uuid=1"}
	if !reflect.DeepEqual(got, want) {
		t.Fatalf("%v", got)
	}
}

func TestCupsPlanUndAlt(t *testing.T) {
	soll := []Drucker{
		{Name: "vKasse", URL: "http://praxisherz.example.org:631/printers/vKasse", Papier: "A4"},
		{Name: "vTermine", URL: "http://praxisherz.example.org:631/printers/vTermine", Papier: "A5"},
		{Name: "vFax1", URL: "http://praxisherz.example.org:631/printers/vFax1"},
		{Name: "../boese", URL: "http://praxisherz.example.org:631/printers/x"},
	}
	ist := map[string]string{
		"vKasse":        "ipp://praxisherz.example.org:631/printers/vKasse", // schon richtig
		"vTermine":      "ipp://192.0.2.10:631/printers/vTermine",           // alte Adresse: umstellen
		"vKasse_Kopie":  "ipp://praxisherz.example.org:631/printers/vKasse", // doppelt: alt
		"vBriefversand": "ipp://192.0.2.10:631/printers/vBriefversand",      // nicht mehr in der Liste: alt (alte Server-IP)
		"Buero_Laser":   "ipp://192.0.2.77:631/printers/Laser",              // fremder Drucker: bleibt
	}
	schritte, gleich, falsch := cupsPlan(soll, ist, "")
	if !reflect.DeepEqual(gleich, []string{"vKasse"}) || !reflect.DeepEqual(falsch, []string{"../boese"}) {
		t.Fatalf("gleich %v falsch %v", gleich, falsch)
	}
	want := []CupsSchritt{
		{Name: "vTermine", URI: "ipp://praxisherz.example.org:631/printers/vTermine", Papier: "A5"},
		{Name: "vFax1", URI: "ipp://praxisherz.example.org:631/printers/vFax1", Neu: true},
	}
	if !reflect.DeepEqual(schritte, want) {
		t.Fatalf("%+v", schritte)
	}
	if alt := cupsAlt(soll, ist, []string{"praxisherz.example.org", "192.0.2.10"}); !reflect.DeepEqual(alt, []string{"vBriefversand", "vKasse_Kopie"}) {
		t.Fatalf("alt %v", alt)
	}
	// Servername am Mac unbekannt: Adresse mit der IP; der bisher richtige Drucker wird dann auf die IP umgestellt.
	schritte, _, _ = cupsPlan(soll[:1], ist, "192.0.2.10")
	if len(schritte) != 1 || schritte[0].URI != "ipp://192.0.2.10:631/printers/vKasse" || schritte[0].Neu {
		t.Fatalf("%+v", schritte)
	}
}
