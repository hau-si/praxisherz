package main

// Symbol in der Taskleiste (Entwurf B): Statusfenster mit Ampel je Bereich. Hier steht alles, was nicht von Windows abhängt
// (Zustand lesen, Zeilen und Farben, Bild des Symbols); das Fenster selbst steht in tray_windows.go.

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"time"
)

// Farben der Ampel. Blau ist kein Ampelzustand, sondern „Agent wird gerade aktualisiert, bitte warten“ – wird bei der
// Bestimmung der schlechtesten Farbe wie Grau behandelt (rein informativ, überschreibt nichts und wird nicht überschrieben).
const (
	Gruen = iota
	Gelb
	Rot
	Grau
	Blau
)

// Zeile im Statusfenster.
type Zeile struct {
	Titel string
	Wert  string
	Farbe int
}

// Ansicht ist der Inhalt des Statusfensters.
type Ansicht struct {
	Farbe   int    // Punkt am Symbol: schlechteste Ampel
	Kopf    string // „verbunden“ / „keine Verbindung“
	Unter   string // Arbeitsplatz · Server
	Zeilen  []Zeile
	Fuss    string // Version · zuletzt
	Tooltip string
	// Entfernen: alte Drucker dieses Servers; das Fenster bietet dann „Alte Drucker entfernen …“ mit Rückfrage an.
	Entfernen []string
	// Automatik: Hier lässt sich umschalten, was der Agent auf dem T2med-Server von selbst einspielt.
	Automatik bool
}

// AndererAgentLebt: Hat ein laufender Agent in den letzten 3 Minuten ein Lebenszeichen geschrieben (und aktualisiert sich nicht
// gerade)? Dann ist ein zweiter Start (die geplante Aufgabe startet zur Sicherheit alle 5 Minuten) kein Fehler und endet still.
func AndererAgentLebt(ordner string, jetzt time.Time) bool {
	s, ok := StatusLesen(ordner)
	// Auch während einer Aktualisierung: Beim Laden hält der Agent das Lebenszeichen frisch (seit 2.8.2); hängt er, veraltet es.
	return ok && s.Zeit > 0 && jetzt.Unix()-s.Zeit <= 180
}

// StatusLesen liest status.json; ok=false, wenn es (noch) keine gibt.
func StatusLesen(ordner string) (Status, bool) {
	var s Status
	data, err := os.ReadFile(filepath.Join(ordner, "status.json"))
	if err != nil || json.Unmarshal(data, &s) != nil {
		return Status{}, false
	}
	return s, true
}

// aktualisierenFrist: So lange gilt „wird aktualisiert“ (blau) statt „läuft nicht“ (rot) nach dem letzten Lebenszeichen
// mit gesetztem WirdAktualisiert. Länger als die 3-Minuten-Frist unten und als die 5-Minuten-Rückfallschiene der
// geplanten Aufgabe (beta.18): Eine Selbstaktualisierung, die dort hängen bleibt, zeigt sich am Ende trotzdem als Fehler.
const aktualisierenFrist = 6 * 60

// ladeProzent: „45 %“ oder leer, wenn die Größe unbekannt ist.
func ladeProzent(s Status) string {
	if s.LadenGesamt <= 0 {
		return ""
	}
	p := s.LadenBytes * 100 / s.LadenGesamt
	if p > 100 {
		p = 100
	}
	return fmt.Sprintf("%d %%", p)
}

// ladeText: Fortschritt beim Laden, z. B. „45 % (3,1 von 7,0 MB)“ oder „3,1 MB geladen“; leer, solange nichts gemeldet ist.
func ladeText(s Status) string {
	mb := func(n int64) string { return strings.Replace(fmt.Sprintf("%.1f", float64(n)/(1<<20)), ".", ",", 1) }
	switch {
	case s.LadenZeit == 0:
		return ""
	case s.LadenGesamt > 0:
		return ladeProzent(s) + " (" + mb(s.LadenBytes) + " von " + mb(s.LadenGesamt) + " MB)"
	default:
		return mb(s.LadenBytes) + " MB geladen"
	}
}

// AnsichtBauen macht aus dem Zustand die Zeilen des Fensters. Ein Zustand älter als 3 Minuten heißt: Der Agent läuft nicht –
// außer der Dienst hat sich laut status.json gerade erst selbst aktualisiert (dann „wird aktualisiert“, blau, bis zu 6 Minuten).
func AnsichtBauen(s Status, vorhanden bool, jetzt time.Time) Ansicht {
	v := Ansicht{Farbe: Gruen, Kopf: "verbunden"}
	alter := jetzt.Unix() - s.Zeit
	// Die Frist zählt ab Beginn der Aktualisierung, nicht ab dem letzten Lebenszeichen: sonst bliebe ein Agent, der immer
	// wieder neu lädt, für immer blau.
	seit := s.AktualisierungSeit
	if seit == 0 {
		seit = s.Zeit
	}
	// Kommen beim Laden noch Daten (langsame Leitung), hängt nichts – auch wenn es länger als die Frist dauert.
	laedt := vorhanden && s.WirdAktualisiert && s.LadenZeit > 0 && jetzt.Unix()-s.LadenZeit <= 90
	haengt := vorhanden && s.WirdAktualisiert && !laedt && alter <= 180 && jetzt.Unix()-seit > aktualisierenFrist
	wirdAktualisiert := vorhanden && s.WirdAktualisiert && !haengt && alter <= aktualisierenFrist
	alt := !wirdAktualisiert && !haengt && (!vorhanden || alter > 180)
	switch {
	case haengt:
		v.Farbe, v.Kopf = Rot, "Update hängt"
		v.Zeilen = append(v.Zeilen, Zeile{"Praxisherz-Agent", "Aktualisierung seit " + time.Unix(seit, 0).Format("15:04") +
			" nicht fertig – PC neu starten; hilft das nicht, Praxisherz-Setup erneut ausführen", Rot})
	case wirdAktualisiert:
		v.Farbe, v.Kopf = Blau, "wird aktualisiert …"
		text := "lädt die neue Fassung und startet gleich neu, bitte kurz warten"
		if p := ladeText(s); p != "" {
			if pr := ladeProzent(s); pr != "" {
				v.Kopf = "wird aktualisiert … " + pr
			}
			text = "lädt die neue Fassung: " + p + " – startet danach neu"
		}
		v.Zeilen = append(v.Zeilen, Zeile{"Praxisherz-Agent", text, Blau})
	case alt:
		v.Farbe, v.Kopf = Rot, "Agent läuft nicht"
		v.Zeilen = append(v.Zeilen, Zeile{"Praxisherz-Agent", "keine Rückmeldung – PC neu starten oder Paket erneut ausführen", Rot})
	case s.Wartet:
		v.Farbe, v.Kopf = Gelb, "wartet auf Freigabe"
		v.Zeilen = append(v.Zeilen, Zeile{"Freigabe", "In Praxisherz unter Einrichtung → Arbeitsplätze „Freigeben“ wählen; danach geht es von selbst weiter", Gelb})
		v.Unter, v.Tooltip = s.Server, "Praxisherz – "+v.Kopf
		v.Fuss = "Version " + s.Version + " · zuletzt " + time.Unix(s.Zeit, 0).Format("15:04")
		return v
	case !s.Verbunden:
		v.Farbe, v.Kopf = Rot, "keine Verbindung"
		v.Zeilen = append(v.Zeilen, Zeile{"Verbindung", kuerzen(s.Fehler, 90), Rot})
	}
	if vorhanden && s.AktualisierungFehler != "" && !wirdAktualisiert && !alt {
		danach := " – neuer Versuch in 10 Minuten"
		if s.AgentNeu != nil {
			danach = " – die bisherige Version läuft weiter, bitte noch einmal versuchen"
		}
		v.Zeilen = append(v.Zeilen, Zeile{"Aktualisierung", "gescheitert: " + kuerzen(s.AktualisierungFehler, 100) + danach, Gelb})
	}
	if vorhanden {
		if !wirdAktualisiert && !alt {
			v.Zeilen = append(v.Zeilen, agentZeile(s.AgentNeu, runtime.GOOS)...)
		}
		switch {
		case len(s.Drucker) == 0:
			v.Zeilen = append(v.Zeilen, Zeile{"Drucker", "keine virtuellen Drucker in Praxisherz", Grau})
		case s.DruckerOk && strings.HasPrefix(s.DruckerTxt, druckerServerText):
			v.Zeilen = append(v.Zeilen, Zeile{"Drucker", "nicht eingerichtet, auf einem Server normal", Grau})
		case s.DruckerOk:
			v.Zeilen = append(v.Zeilen, Zeile{"Drucker", strings.Join(s.Drucker, ", "), Gruen})
		default:
			t := s.DruckerTxt
			if t == "" {
				t = "werden eingerichtet …"
			}
			v.Zeilen = append(v.Zeilen, Zeile{"Drucker", kuerzen(t, 110), Gelb})
		}
		if len(s.AltDrucker) > 0 {
			wert := strings.Join(s.AltDrucker, ", ") + " – alt oder doppelt, zum Entfernen anklicken"
			if s.AltText != "" {
				wert += " (" + s.AltText + ")"
			}
			v.Zeilen = append(v.Zeilen, Zeile{"Alte Drucker", kuerzen(wert, 110), Gelb})
			v.Entfernen = append([]string(nil), s.AltDrucker...)
		}
		v.Zeilen = append(v.Zeilen, zuordnungZeilen(s)...)
		v.Zeilen = append(v.Zeilen, automatikZeile(s.Automatik)...)
		v.Automatik = s.Automatik != nil
		if s.Aufrufe > 0 {
			v.Zeilen = append(v.Zeilen, Zeile{"Aufrufe aus T2med", fmt.Sprintf("%d eingerichtet", s.Aufrufe), Gruen})
		} else {
			v.Zeilen = append(v.Zeilen, Zeile{"Aufrufe aus T2med", "noch nicht eingerichtet", Gelb})
		}
		if s.Zertifikat {
			v.Zeilen = append(v.Zeilen, Zeile{"Zertifikat", "vertrauenswürdig", Gruen})
		} else {
			v.Zeilen = append(v.Zeilen, Zeile{"Zertifikat", "noch nicht eingetragen", Gelb})
		}
		switch {
		case s.AkteZeit == 0:
			v.Zeilen = append(v.Zeilen, Zeile{"Akte öffnen", "bereit (" + gdtAnzeige() + ")", Gruen})
		case s.AkteOk:
			v.Zeilen = append(v.Zeilen, Zeile{"Akte öffnen", "zuletzt " + time.Unix(s.AkteZeit, 0).Format("15:04"), Gruen})
		default:
			v.Zeilen = append(v.Zeilen, Zeile{"Akte öffnen", "letzter Aufruf fehlgeschlagen (" + time.Unix(s.AkteZeit, 0).Format("15:04") + ")", Gelb})
		}
		teile := []string{}
		if s.Name != "" {
			teile = append(teile, "Arbeitsplatz „"+s.Name+"“")
		}
		if s.Server != "" {
			teile = append(teile, s.Server)
		}
		v.Unter = strings.Join(teile, " · ")
		v.Fuss = "Version " + s.Version + " · zuletzt " + time.Unix(s.Zeit, 0).Format("15:04")
	}
	for _, z := range v.Zeilen {
		if z.Farbe != Grau && z.Farbe != Blau && z.Farbe > v.Farbe {
			v.Farbe = z.Farbe
		}
	}
	v.Tooltip = kuerzen("Praxisherz – "+v.Kopf+map[bool]string{true: " (" + s.Name + ")", false: ""}[s.Name != "" && !alt], 120)
	return v
}

// AgentAktualisiert meldet, ob sich der Agent (Dienst) seit dem Start dieses Symbol-Prozesses bereits selbst
// aktualisiert hat: status.json nennt dann eine andere Programmversion als die dieses laufenden Prozesses. Das Symbol
// startet sich in dem Fall neu (tray_windows.go), statt auf dem alten Stand stehen zu bleiben.
func AgentAktualisiert(s Status, vorhanden bool, eigeneVersion string) bool {
	return vorhanden && s.Version != "" && s.Version != eigeneVersion
}

func kuerzen(s string, n int) string {
	r := []rune(strings.TrimSpace(s))
	if len(r) <= n {
		return string(r)
	}
	return string(r[:n-1]) + "…"
}

// SymbolBild: n×n Bildpunkte (0xAARRGGBB): grünes Quadrat mit abgerundeten Ecken, weißes „K“, Punkt unten rechts in der Ampelfarbe.
func SymbolBild(n int, farbe int) []uint32 {
	px := make([]uint32, n*n)
	f := float64(n) / 32
	teal := uint32(0xFF12695D)
	punkt := map[int]uint32{Gruen: 0xFF2FB36B, Gelb: 0xFFE0A400, Rot: 0xFFD4473A, Grau: 0xFF9AA5A2, Blau: 0xFF2E7DD1}[farbe]
	r := 6 * f
	for y := 0; y < n; y++ {
		for x := 0; x < n; x++ {
			fx, fy := float64(x)+0.5, float64(y)+0.5
			// abgerundetes Quadrat (Ecken mit Radius r)
			cx, cy := klemmen(fx, r, float64(n)-r), klemmen(fy, r, float64(n)-r)
			if (fx-cx)*(fx-cx)+(fy-cy)*(fy-cy) <= r*r {
				px[y*n+x] = teal
			}
			// Herz (wie das Logo von Praxisherz): (X²+Y²-1)³ - X²·Y³ ≤ 0
			u, w := fx/f, fy/f
			hx, hy := (u-15)/7.5, -(w-14)/7.5
			if q := hx*hx + hy*hy - 1; q*q*q-hx*hx*hy*hy*hy <= 0 {
				px[y*n+x] = 0xFFFFFFFF
			}
			// Punkt unten rechts mit weißem Rand (größer als früher, damit die Farbe auch bei 16 Bildpunkten zu sehen ist)
			dx, dy := u-24.5, w-24.5
			if dx*dx+dy*dy <= 72 {
				px[y*n+x] = 0xFFFFFFFF
			}
			if dx*dx+dy*dy <= 42 {
				px[y*n+x] = punkt
			}
		}
	}
	return px
}

func klemmen(v, lo, hi float64) float64 {
	if v < lo {
		return lo
	}
	if v > hi {
		return hi
	}
	return v
}

// naheLinie: Abstand des Punkts (u,w) zur Strecke (x1,y1)–(x2,y2) höchstens d.
func naheLinie(u, w, x1, y1, x2, y2, d float64) bool {
	vx, vy := x2-x1, y2-y1
	t := klemmen(((u-x1)*vx+(w-y1)*vy)/(vx*vx+vy*vy), 0, 1)
	px, py := x1+t*vx-u, y1+t*vy-w
	return px*px+py*py <= d*d
}

// gdtAnzeige: Ordner der GDT-Datei für „Akte öffnen“, wie er am Arbeitsplatz heißt.
func gdtAnzeige() string {
	if runtime.GOOS == "darwin" {
		return "/Users/Shared/Praxisherz/GDT"
	}
	return `C:\Praxisherz\GDT`
}

// druckerServerText: Anfang der Meldung von drucker-agent.ps1 auf einem Windows Server ohne „Internetdruckclient“.
const druckerServerText = "Drucker: auf diesem Windows Server nicht eingerichtet"
