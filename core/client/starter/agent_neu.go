package main

// Neue Fassung des Agents auf dem T2med-Server. Dort (Zuordnung eingespielt) aktualisiert er sich nicht von selbst: Ein übernommener Praxisserver soll ihm kein Programm
// unterschieben können. Der Dienst zeigt die neue Fassung nur an. Ein Administrator bestätigt sie an diesem Rechner (Symbol neben der Uhr, Linux: --agent-aktualisieren),
// danach geht der Dienst seinen gewöhnlichen Weg (aktualisieren). Die Zustimmung gilt für genau eine Prüfsumme, einmal und höchstens eine Stunde. Praxisherz kann sie nicht geben:
// Sie entsteht nur hier, in einer Datei, die nur Administratoren und das System schreiben dürfen.

import (
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"runtime"
	"strconv"
	"strings"
	"time"
)

const (
	sDateiAgent       = "sicherung-agent.json" // Zustimmung; der Name beginnt mit „sicherung-“, damit die Setup-Datei sie wie die Zuordnung behandelt
	agentZustimmFrist = time.Hour
	agentZeileTitel   = "Neue Agent-Version"
	agentBefehlName   = "--agent-aktualisieren"
)

var (
	agentVersionRe = regexp.MustCompile(`^\d{1,4}\.\d{1,4}\.\d{1,4}$`)
	agentPruefRe   = regexp.MustCompile(`^[0-9a-f]{64}$`)
)

// AgentNeu: Fassung in Praxisherz, die neuer ist als diese (in status.json)
type AgentNeu struct {
	Version string `json:"version"`
	Pruef   string `json:"pruef"`            // Prüfsumme des Programms für dieses System
	Noetig  bool   `json:"noetig,omitempty"` // die Zuordnung in Praxisherz ließ sich mit dieser Fassung nicht lesen
}

func (n *AgentNeu) ok() bool {
	return n != nil && agentVersionRe.MatchString(n.Version) && agentPruefRe.MatchString(n.Pruef)
}

// versionNeuer: a neuer als b? Unlesbares ist nie neuer.
func versionNeuer(a, b string) bool {
	if !agentVersionRe.MatchString(a) || !agentVersionRe.MatchString(b) {
		return false
	}
	x, y := strings.Split(a, "."), strings.Split(b, ".")
	for i := range x {
		m, _ := strconv.Atoi(x[i])
		n, _ := strconv.Atoi(y[i])
		if m != n {
			return m > n
		}
	}
	return false
}

type agentZustimmung struct {
	Pruef   string `json:"pruef"`
	Version string `json:"version"`
	Zeit    int64  `json:"zeit"`
}

// ---- Dienst ----

// agentAngebot: Liegt in Praxisherz eine neuere Fassung? Nur auf Rechnern mit Zuordnung; alle anderen aktualisieren sich selbst.
func (a *Agent) agentAngebot(s *Soll) {
	if s == nil {
		if a.status.AgentNeu != nil && !zuordnungDa(a.Ordner) { // Zuordnung entfernt: ab jetzt wieder von selbst
			a.status.AgentNeu, a.stand = nil, ""
		}
		return
	}
	vorher := a.status.AgentNeu
	a.status.AgentNeu = nil
	neu := &AgentNeu{Version: s.AgentVersion, Pruef: s.Programme[assetName]}
	if !zuordnungDa(a.Ordner) || !neu.ok() || !versionNeuer(neu.Version, version) {
		return
	}
	if ist, err := dateiHash(a.Programm); err != nil || ist == neu.Pruef {
		return
	}
	a.status.AgentNeu = neu
	if vorher == nil || vorher.Pruef != neu.Pruef {
		protokoll(a.Ordner, "Neue Agent-Version %s bereit (hier läuft %s). %s", neu.Version, version, agentWeg())
	}
}

// agentZustimmungSehen: Liegt eine Zustimmung da, den Sollzustand neu holen, damit sie sich an der Fassung misst, die jetzt gilt.
func (a *Agent) agentZustimmungSehen(jetzt time.Time) {
	pfad := filepath.Join(a.Ordner, sDateiAgent)
	if _, err := os.Lstat(pfad); err != nil {
		return
	}
	if _, err := agentZustimmungLesen(pfad, jetzt); err != nil {
		if os.Remove(pfad) == nil {
			protokoll(a.Ordner, "Agent-Aktualisierung: %s", err)
		}
		return
	}
	a.stand = ""
}

func agentZustimmungLesen(pfad string, jetzt time.Time) (z agentZustimmung, err error) {
	st, err := os.Lstat(pfad)
	if err != nil {
		return z, err
	}
	if !st.Mode().IsRegular() || !nurAdminAendert(pfad) {
		return z, errors.New("Die Zustimmung stammt nicht von einem Administrator und gilt nicht.")
	}
	roh, err := dateiKlein(pfad, 1024)
	if err != nil || json.Unmarshal(roh, &z) != nil || !agentPruefRe.MatchString(z.Pruef) {
		return z, errors.New("Die Zustimmung ist nicht lesbar. Bitte noch einmal bestätigen.")
	}
	if alter := jetzt.Sub(time.Unix(z.Zeit, 0)); alter >= agentZustimmFrist || alter < -time.Minute {
		return z, errors.New("Die Zustimmung ist abgelaufen. Bitte noch einmal bestätigen.")
	}
	return z, nil
}

// agentZugestimmt: Hat ein Administrator genau dieser Prüfsumme zugestimmt? Die Zustimmung ist danach verbraucht, auch wenn sie nicht passt.
func (a *Agent) agentZugestimmt(soll string, jetzt time.Time) bool {
	pfad := filepath.Join(a.Ordner, sDateiAgent)
	if _, err := os.Lstat(pfad); err != nil {
		return false
	}
	z, err := agentZustimmungLesen(pfad, jetzt)
	if e := os.Remove(pfad); e != nil { // sonst gälte sie noch einmal
		protokoll(a.Ordner, "Agent-Aktualisierung: Die Zustimmung ließ sich nicht verbrauchen und gilt deshalb nicht.")
		return false
	}
	if err == nil && soll == "" {
		err = errors.New("In Praxisherz liegt gerade kein Programm für diesen Rechner. Bitte zuerst Praxisherz aktualisieren.")
	} else if err == nil && z.Pruef != soll {
		err = errors.New("Inzwischen liegt in Praxisherz eine andere Fassung. Bitte die neue bestätigen.")
	}
	if err != nil {
		protokoll(a.Ordner, "Agent-Aktualisierung: %s", err)
		return false
	}
	protokoll(a.Ordner, "Agent-Aktualisierung auf %s: von einem Administrator an diesem Rechner bestätigt", z.Version)
	return true
}

// aufbauText: Zeile im Protokoll, wenn der Agent eine Zuordnung nicht lesen kann, mit dem nächsten Schritt
func (a *Agent) aufbauText() string {
	const t = "Diese Zuordnung kann der Agent nicht lesen. "
	switch {
	case a.status.AgentNeu != nil:
		return t + "Meist ist er zu alt. " + agentWeg()
	case !zuordnungDa(a.Ordner):
		return t + "Meist ist er zu alt. Liegt in Praxisherz eine neue Fassung, aktualisiert er sich hier gleich von selbst."
	}
	return t + "In Praxisherz liegt keine neuere Fassung für ihn. Bitte zuerst Praxisherz aktualisieren oder sich die Datei noch einmal geben lassen."
}

// ---- Anzeige ----

func agentWeg() string { return agentWegText(runtime.GOOS) }

func agentWegText(system string) string {
	if system == "windows" {
		return "Bitte am Symbol neben der Uhr „Neue Agent-Version bereit“ anklicken."
	}
	return "Bitte im Terminal ausführen: " + agentTerminal
}

const agentTerminal = "sudo /opt/praxisherz-agent/praxisherz-starter " + agentBefehlName

func agentZeile(n *AgentNeu, system string) []Zeile {
	if !n.ok() {
		return nil
	}
	if system == "windows" {
		return []Zeile{{agentZeileTitel, n.Version + " bereit – hier klicken", Gelb}}
	}
	return []Zeile{{agentZeileTitel, n.Version + " bereit – im Terminal: " + agentTerminal, Gelb}}
}

// ---- Zustimmung an diesem Rechner ----

// agentWartet: die Fassung, die der Dienst gerade anbietet, oder warum es nichts zu bestätigen gibt
func agentWartet(ordner string, jetzt time.Time) (*AgentNeu, error) {
	s, da := StatusLesen(ordner)
	if !da || jetzt.Unix()-s.Zeit > 180 {
		return nil, errors.New("Der Praxisherz-Agent läuft gerade nicht. Bitte den Rechner neu starten und es dann noch einmal versuchen.")
	}
	if s.WirdAktualisiert {
		return nil, errors.New("Der Agent wird gerade schon aktualisiert. Bitte kurz warten.")
	}
	if !zuordnungDa(ordner) {
		return nil, fmt.Errorf("Auf diesem Rechner aktualisiert sich der Agent von selbst. Hier läuft Version %s.", s.Version)
	}
	if !s.Verbunden { // auch mit Angebot: Laden kann er jetzt nichts, und die Zustimmung verfiele
		return nil, errors.New("Der Agent erreicht Praxisherz gerade nicht. Bitte später noch einmal versuchen.")
	}
	if !s.AgentNeu.ok() {
		return nil, fmt.Errorf("Es wartet keine neue Agent-Version. Hier läuft Version %s.", s.Version)
	}
	return s.AgentNeu, nil
}

func agentFrageText(n *AgentNeu) string {
	t := "NEUE VERSION DES PRAXISHERZ-AGENTS\n\nHier läuft: " + version + "\nNeu: " + n.Version + "\n\n"
	if n.Noetig {
		t += "Die Zuordnung, die in Praxisherz bereitliegt, kann erst eine neuere Version lesen. Nach der Aktualisierung holt der Agent sie von selbst.\n\n"
	}
	return t + "Der Agent auf diesem Rechner liest die Datensicherung von T2med. Deshalb aktualisiert er sich hier nicht ohne Ihre Zustimmung. " +
		"Das neue Programm kommt von Ihrem Praxisherz-Server und läuft hier mit Systemrechten.\n\n" +
		"Stimmen Sie nur zu, wenn Praxisherz bei Ihnen gerade aktualisiert wurde. Zuordnung und Einstellungen bleiben. T2med läuft weiter."
}

const agentFertigText = "Der Agent lädt die neue Version jetzt und startet dann neu. Das dauert meist unter einer Minute.\n\nKlappt es nicht, bleibt die bisherige Version, und der Grund steht am Symbol und im Protokoll."

// agentZustimmen speichert die Zustimmung für genau die gezeigte Fassung.
func agentZustimmen(ordner string, n *AgentNeu, jetzt time.Time) error {
	jetztWartet, err := agentWartet(ordner, jetzt)
	if err != nil {
		return err
	}
	if jetztWartet.Pruef != n.Pruef {
		return fmt.Errorf("Inzwischen liegt eine andere Version bereit (%s). Bitte noch einmal aufrufen und diese bestätigen.", jetztWartet.Version)
	}
	pfad := filepath.Join(ordner, sDateiAgent)
	b, _ := json.Marshal(agentZustimmung{Pruef: n.Pruef, Version: n.Version, Zeit: jetzt.Unix()})
	vorab := filepath.Join(ordner, "sicherung-agent-vorab.json") // erst mit dem richtigen Besitzer an ihren Platz: Der Dienst sieht alle zwei Sekunden nach
	if schreibeGeheim(vorab, b) != nil || besitzerAdmin(vorab) != nil || os.Rename(vorab, pfad) != nil {
		_ = os.Remove(vorab)
		return errors.New("Die Zustimmung ließ sich nicht geschützt speichern. Bitte als Administrator ausführen.")
	}
	return nil
}
