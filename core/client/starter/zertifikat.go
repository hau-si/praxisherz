package main

// Eigenes Zertifikat des Agents (Basis 0.22.0-beta.232): Der Agent erzeugt einmal einen Schlüssel (ECDSA P-256) mit einem
// selbst unterschriebenen Zertifikat und trägt dessen Fingerabdruck über den Zertifikats-Port des Servers (AgentPort, nginx mit
// ssl_verify_client) einmal beim Server ein. Danach nimmt der Server Anfragen dieses Arbeitsplatzes nur noch an, wenn die
// Verbindung mit genau diesem Schlüssel aufgebaut wurde. Wer nur den Zugang (Token) kennt, kommt dann nicht mehr weiter;
// der Schlüssel selbst verlässt den PC nie (nur das Zertifikat geht im TLS-Handshake mit).
//
// Schlüssel und Zertifikat liegen mit dem Zugang in agent.json (geschützt wie bisher). Fehlt agent.json, meldet sich der Agent neu an;
// der Server löscht dabei den eingetragenen Fingerabdruck, und der Agent trägt seinen neuen ein.

import (
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/json"
	"encoding/pem"
	"errors"
	"fmt"
	"math/big"
	"net"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"time"
)

// AgentPort: Port des Servers für Agents mit eigenem Zertifikat (gleich AGENT_PORT in core/lib/praxisherz/nginx.py).
var AgentPort = "8444"

// BindenPause: so oft versucht der Agent höchstens, sein Zertifikat einzutragen (z. B. solange der Server den Port noch nicht kennt).
var BindenPause = 10 * time.Minute

// neuesAgentZertifikat erzeugt Schlüssel und Zertifikat (PEM). Gültig 30 Jahre: Es gilt nur über den eingetragenen Fingerabdruck.
func neuesAgentZertifikat(id string) (schluessel, zert string, err error) {
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return "", "", err
	}
	serie, err := rand.Int(rand.Reader, new(big.Int).Lsh(big.NewInt(1), 127))
	if err != nil {
		return "", "", err
	}
	jetzt := time.Now()
	vorlage := &x509.Certificate{
		SerialNumber:          serie,
		Subject:               pkix.Name{CommonName: "Praxisherz-Agent " + id},
		NotBefore:             jetzt.Add(-time.Hour),
		NotAfter:              jetzt.AddDate(30, 0, 0),
		KeyUsage:              x509.KeyUsageDigitalSignature,
		ExtKeyUsage:           []x509.ExtKeyUsage{x509.ExtKeyUsageClientAuth},
		BasicConstraintsValid: true,
	}
	der, err := x509.CreateCertificate(rand.Reader, vorlage, vorlage, &key.PublicKey, key)
	if err != nil {
		return "", "", err
	}
	roh, err := x509.MarshalPKCS8PrivateKey(key)
	if err != nil {
		return "", "", err
	}
	return string(pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: roh})), string(pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: der})), nil
}

// mtlsAdresse: Serveradresse mit dem Zertifikats-Port (Name bleibt, damit die Prüfung des Serverzertifikats gleich bleibt).
func mtlsAdresse(serverURL, port string) string {
	u, err := url.Parse(serverURL)
	if err != nil || u.Hostname() == "" {
		return serverURL
	}
	u.Host = net.JoinHostPort(u.Hostname(), port)
	u.Path, u.RawQuery, u.Fragment = "", "", ""
	return u.String()
}

// mtlsClient: derselbe Client (gleiche Prüfung des Servers), der zusätzlich das eigene Zertifikat vorlegt.
func mtlsClient(basis *http.Client, cert tls.Certificate) (*http.Client, error) {
	tr, ok := basis.Transport.(*http.Transport)
	if !ok || tr == nil {
		return nil, errors.New("Verbindung ohne eigenes Zertifikat")
	}
	neu := tr.Clone()
	if neu.TLSClientConfig == nil {
		neu.TLSClientConfig = &tls.Config{}
	}
	neu.TLSClientConfig = neu.TLSClientConfig.Clone()
	neu.TLSClientConfig.Certificates = []tls.Certificate{cert}
	neu.TLSClientConfig.MinVersion = tls.VersionTLS13
	c := *basis
	c.Transport = neu
	return &c, nil
}

// zertVorbereiten: Schlüssel und Zertifikat laden oder (einmal) erzeugen und mit dem Zugang speichern; baut den Client dazu.
func (a *Agent) zertVorbereiten() error {
	cert, err := tls.X509KeyPair([]byte(a.ac.Zertifikat), []byte(a.ac.Schluessel))
	if a.ac.Schluessel == "" || err != nil {
		s, z, e := neuesAgentZertifikat(a.ac.ID)
		if e != nil {
			return e
		}
		a.ac.Schluessel, a.ac.Zertifikat, a.ac.Gebunden = s, z, false
		if e := a.zugangSpeichern(); e != nil {
			return fmt.Errorf("eigenes Zertifikat nicht gespeichert: %w", e)
		}
		if cert, err = tls.X509KeyPair([]byte(z), []byte(s)); err != nil {
			return err
		}
	}
	c, err := mtlsClient(a.Client, cert)
	if err != nil {
		return err
	}
	a.mtls = c
	return nil
}

// zugangNeu: In agent.json steht inzwischen ein anderer Zugang (das Paket wurde noch einmal ausgeführt). Der im Speicher gilt dann nicht mehr.
func (a *Agent) zugangNeu() bool {
	data, err := os.ReadFile(filepath.Join(a.Ordner, "agent.json"))
	var ac AgentConfig
	return err == nil && json.Unmarshal(data, &ac) == nil && idRe.MatchString(ac.ID) && tokenRe.MatchString(ac.Token) &&
		a.ac.Token != "" && ac.Token != a.ac.Token
}

func (a *Agent) zugangSpeichern() error {
	if a.zugangNeu() {
		return errors.New("dieser PC wurde inzwischen neu angemeldet") // den neuen Zugang nicht mit dem alten überschreiben
	}
	data, _ := json.MarshalIndent(a.ac, "", "  ")
	return schreibeGeheim(filepath.Join(a.Ordner, "agent.json"), data)
}

// verbindung: Adresse und Client für Anfragen des Agents – nach dem Eintragen nur noch über den Zertifikats-Port.
func (a *Agent) verbindung() (string, *http.Client) {
	if a.ac.Gebunden && a.mtls != nil {
		return mtlsAdresse(a.cfg.ServerAdresse, AgentPort), a.mtls
	}
	return a.cfg.ServerAdresse, a.Client
}

// zertBinden trägt das Zertifikat beim Server ein (höchstens alle BindenPause). Ältere Server ohne Zertifikats-Port: Der Agent
// arbeitet wie bisher weiter und versucht es später erneut.
func (a *Agent) zertBinden() {
	if a.ac.Gebunden || a.cfg == nil {
		return
	}
	if !a.bindenVersuch.IsZero() && time.Since(a.bindenVersuch) < BindenPause {
		return
	}
	a.bindenVersuch = time.Now()
	if a.mtls == nil {
		if err := a.zertVorbereiten(); err != nil {
			protokoll(a.Ordner, "Eigenes Zertifikat: %v", err)
			return
		}
	}
	if err := anfrage(a.mtls, http.MethodPost, mtlsAdresse(a.cfg.ServerAdresse, AgentPort)+"/agent/zertifikat", "Bearer "+a.ac.Token, []byte("{}"), nil); err != nil {
		if errors.Is(err, errWartet) {
			return // steht schon im Protokoll (Dienst)
		}
		protokoll(a.Ordner, "Eigenes Zertifikat noch nicht eingetragen: %v", err)
		return
	}
	a.ac.Gebunden = true
	if err := a.zugangSpeichern(); err != nil {
		protokoll(a.Ordner, "Eigenes Zertifikat: %v", err)
	}
	protokoll(a.Ordner, "Eigenes Zertifikat beim Server eingetragen; Verbindung ab jetzt über Port %s", AgentPort)
}
