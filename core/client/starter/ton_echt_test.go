//go:build linux

package main

// Das Telefon im Agent mit echter Anlage und echtem Browser: gestartet von modules/telefon/tests/test_pc_telefon.py (TestTonEcht läuft nur mit
// PRAXISHERZ_TON_ECHT). Dienst und Programm am Symbol laufen hier in einem Prozess, der Kanal dazwischen ist der echte.

import (
	"bufio"
	"crypto/tls"
	"io"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"syscall"
	"testing"
	"time"
)

func TestTonEcht(t *testing.T) {
	ordner := os.Getenv("PRAXISHERZ_TON_ECHT")
	if ordner == "" {
		t.Skip("nur aus test_pc_telefon.py")
	}
	PersonTakt = 200 * time.Millisecond
	l, err := kanalOeffnen(telefonSocket(ordner))
	if err != nil {
		t.Fatal(err)
	}
	k := &TelefonKanal{person: func() (uint32, bool) { return uint32(os.Getuid()), true }}
	k.Setzen(os.Getenv("TON_SERVER"), "/agent/telefon", "probe", &http.Client{Transport: &http.Transport{DisableKeepAlives: true, TLSClientConfig: &tls.Config{InsecureSkipVerify: true}}})
	k.starten(l, nil)
	eigen := filepath.Join(ordner, "eigen")
	if err := os.MkdirAll(eigen, 0o700); err != nil {
		t.Fatal(err)
	}
	ton := neuesTon(ordner, eigen)
	ton.fragen = func(aktion string, daten map[string]any) (map[string]any, error) {
		a, err := ton.dienstFragen(aktion, daten)
		if err != nil {
			t.Log(aktion, err)
		}
		return a, err
	}
	if r, err := dienstClient(ordner).Post("http://x/telefon", "application/json", strings.NewReader("{\"action\":\"stand\"}")); err != nil {
		t.Log(err)
	} else {
		roh, _ := io.ReadAll(r.Body)
		t.Log(r.StatusCode, string(roh))
	}
	var cmd *exec.Cmd
	ton.browser = func(adresse string) error {
		schalter, err := tonBrowserVorbereiten(filepath.Join(eigen, "profil"), adresse)
		if err != nil {
			return err
		}
		cmd = exec.Command(os.Getenv("TON_BROWSER"), append([]string{"--no-sandbox", "--use-fake-device-for-media-stream", "--use-file-for-fake-audio-capture=" + os.Getenv("TON_WAV")}, schalter...)...)
		cmd.SysProcAttr = &syscall.SysProcAttr{Setpgid: true}
		return cmd.Start()
	}
	ton.browserZu = func() {
		if cmd != nil {
			_ = syscall.Kill(-cmd.Process.Pid, syscall.SIGKILL)
			_ = cmd.Wait()
			cmd = nil
		}
	}
	if err := ton.skriptKanal(); err != nil {
		t.Fatal(err)
	}
	ende := make(chan struct{})
	go func() { bufio.NewScanner(os.Stdin).Scan(); close(ende) }()
	for {
		ton.schritt()
		select {
		case <-ende:
			ton.Schluss()
			return
		case <-ton.wecken:
		case <-time.After(time.Second):
		}
	}
}
