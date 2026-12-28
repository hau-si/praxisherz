package main

// Der private Schlüssel: eine mit Passwort geschützte Datei von „openssl genpkey … -aes-256-cbc“ (PKCS#8 mit PBES2, PBKDF2 und AES-CBC).
// Er wird nur zum Signieren entschlüsselt und nie gespeichert. Danach wird überschrieben, was sich überschreiben lässt; ganz weg ist er erst,
// wenn das Programm geschlossen ist (Go hält beim Signieren eine eigene Kopie).

import (
	"bytes"
	"crypto/aes"
	"crypto/cipher"
	"crypto/ed25519"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha256"
	"crypto/x509"
	"crypto/x509/pkix"
	"embed"
	"encoding/asn1"
	"encoding/binary"
	"encoding/pem"
	"errors"
	"io/fs"
	"os"
	"strings"
)

//go:embed schluessel/*.pub.pem
var oeffentlicheDateien embed.FS

// Öffentlich ist ein Schlüssel, dem die Praxisserver vertrauen (gleich installer/release-keys, ein Test vergleicht beide Ordner).
type Oeffentlich struct {
	Name string
	Key  ed25519.PublicKey
}

func oeffentliche() ([]Oeffentlich, error) {
	namen, err := fs.Glob(oeffentlicheDateien, "schluessel/*.pub.pem")
	if err != nil {
		return nil, err
	}
	var aus []Oeffentlich
	for _, n := range namen {
		roh, err := oeffentlicheDateien.ReadFile(n)
		if err != nil {
			return nil, err
		}
		b, _ := pem.Decode(roh)
		if b == nil {
			return nil, errors.New("eingebauter Schlüssel unlesbar: " + n)
		}
		k, err := x509.ParsePKIXPublicKey(b.Bytes)
		ed, ok := k.(ed25519.PublicKey)
		if err != nil || !ok {
			return nil, errors.New("eingebauter Schlüssel ist kein Ed25519-Schlüssel: " + n)
		}
		aus = append(aus, Oeffentlich{strings.TrimSuffix(strings.TrimPrefix(n, "schluessel/"), ".pub.pem"), ed})
	}
	return aus, nil
}

// passtZu nennt den Namen des Schlüssels, wenn die Praxisserver ihm vertrauen.
func passtZu(k ed25519.PrivateKey, bekannt []Oeffentlich) (string, bool) {
	pub, _ := k.Public().(ed25519.PublicKey)
	for _, o := range bekannt {
		if bytes.Equal(o.Key, pub) {
			return o.Name, true
		}
	}
	return "", false
}

var (
	errPasswort = errors.New("Das Passwort passt nicht zu diesem Schlüssel.")
	errDatei    = errors.New("Das ist keine private Schlüsseldatei. Gesucht ist die Datei ohne „.pub“ im Namen.")
)

const maxSchluesseldatei = 64 * 1024

// schluesselBlock liest die Datei. ohne = der Schlüssel ist nicht mit einem Passwort geschützt.
func schluesselBlock(pfad string) (block *pem.Block, ohne bool, err error) {
	info, err := os.Stat(pfad)
	if err != nil {
		return nil, false, errors.New("Die Schlüsseldatei ist nicht lesbar. Steckt der Stick?")
	}
	if !info.Mode().IsRegular() || info.Size() > maxSchluesseldatei {
		return nil, false, errDatei
	}
	roh, err := os.ReadFile(pfad)
	if err != nil {
		return nil, false, errors.New("Die Schlüsseldatei ist nicht lesbar. Steckt der Stick?")
	}
	defer loeschen(roh)
	for {
		var b *pem.Block
		b, roh = pem.Decode(roh)
		if b == nil {
			return nil, false, errDatei
		}
		switch b.Type {
		case "ENCRYPTED PRIVATE KEY":
			return b, false, nil
		case "PRIVATE KEY":
			return b, true, nil
		}
	}
}

func schluesselOeffnen(pfad string, passwort []byte) (ed25519.PrivateKey, error) {
	b, ohne, err := schluesselBlock(pfad)
	if err != nil {
		return nil, err
	}
	klar := b.Bytes
	if !ohne {
		if klar, err = pbes2(b.Bytes, passwort); err != nil {
			return nil, err
		}
	}
	defer loeschen(klar)
	k, err := x509.ParsePKCS8PrivateKey(klar)
	if err != nil {
		if ohne {
			return nil, errDatei
		}
		return nil, errPasswort // falsch entschlüsselt, das Auffüllen passte nur zufällig
	}
	ed, ok := k.(ed25519.PrivateKey)
	if !ok {
		return nil, errors.New("Das ist kein Ed25519-Schlüssel.")
	}
	return ed, nil
}

var (
	oidPBES2  = asn1.ObjectIdentifier{1, 2, 840, 113549, 1, 5, 13}
	oidPBKDF2 = asn1.ObjectIdentifier{1, 2, 840, 113549, 1, 5, 12}
	oidSHA256 = asn1.ObjectIdentifier{1, 2, 840, 113549, 2, 9}
	oidAES256 = asn1.ObjectIdentifier{2, 16, 840, 1, 101, 3, 4, 1, 42}
)

type verschluesselt struct {
	Verfahren pkix.AlgorithmIdentifier
	Daten     []byte
}
type pbes2Angaben struct {
	Ableitung pkix.AlgorithmIdentifier
	Chiffre   pkix.AlgorithmIdentifier
}
type pbkdf2Angaben struct {
	Salz    []byte
	Runden  int
	Laenge  int                      `asn1:"optional"`
	Prüfung pkix.AlgorithmIdentifier `asn1:"optional"`
}

var errVerfahren = errors.New("Der Schlüssel ist mit einem Verfahren geschützt, das dieses Programm nicht kennt.")

// wenigRunden: OpenSSL schützt eine Schlüsseldatei von sich aus nur mit 2048 Runden. Wer sie hat, probiert Passwörter dann sehr schnell durch.
const (
	wenigRunden = 100_000
	vieleRunden = 1_000_000
)

func schutzRunden(der []byte) int {
	_, k, _, err := pbes2Lesen(der)
	if err != nil {
		return 0
	}
	return k.Runden
}

func pbes2(der, passwort []byte) ([]byte, error) {
	daten, k, iv, err := pbes2Lesen(der)
	if err != nil {
		return nil, err
	}
	s := pbkdf2(passwort, k.Salz, k.Runden)
	defer loeschen(s)
	c, err := aes.NewCipher(s)
	if err != nil {
		return nil, err
	}
	klar := make([]byte, len(daten))
	cipher.NewCBCDecrypter(c, iv).CryptBlocks(klar, daten)
	n := int(klar[len(klar)-1])
	if n < 1 || n > aes.BlockSize || !bytes.Equal(klar[len(klar)-n:], bytes.Repeat([]byte{byte(n)}, n)) {
		loeschen(klar)
		return nil, errPasswort
	}
	return klar[:len(klar)-n], nil
}

func pbes2Lesen(der []byte) (daten []byte, k pbkdf2Angaben, iv []byte, err error) {
	var v verschluesselt
	if rest, err := asn1.Unmarshal(der, &v); err != nil || len(rest) > 0 {
		return nil, k, nil, errDatei
	}
	var a pbes2Angaben
	if !v.Verfahren.Algorithm.Equal(oidPBES2) {
		return nil, k, nil, errVerfahren
	}
	if _, err := asn1.Unmarshal(v.Verfahren.Parameters.FullBytes, &a); err != nil || !a.Ableitung.Algorithm.Equal(oidPBKDF2) || !a.Chiffre.Algorithm.Equal(oidAES256) {
		return nil, k, nil, errVerfahren
	}
	if _, err := asn1.Unmarshal(a.Ableitung.Parameters.FullBytes, &k); err != nil || !k.Prüfung.Algorithm.Equal(oidSHA256) || k.Runden < 1 || k.Runden > 20_000_000 {
		return nil, k, nil, errVerfahren
	}
	if _, err := asn1.Unmarshal(a.Chiffre.Parameters.FullBytes, &iv); err != nil || len(iv) != aes.BlockSize {
		return nil, k, nil, errVerfahren
	}
	if len(v.Daten) == 0 || len(v.Daten)%aes.BlockSize != 0 {
		return nil, k, nil, errDatei
	}
	return v.Daten, k, iv, nil
}

// pbkdf2 mit HMAC-SHA-256 und 32 Byte Ergebnis (RFC 8018): genau ein Block.
func pbkdf2(passwort, salz []byte, runden int) []byte {
	h := hmac.New(sha256.New, passwort)
	h.Write(salz)
	h.Write(binary.BigEndian.AppendUint32(nil, 1))
	u := h.Sum(nil)
	aus := append([]byte(nil), u...)
	for i := 1; i < runden; i++ {
		h.Reset()
		h.Write(u)
		u = h.Sum(u[:0])
		for j := range aus {
			aus[j] ^= u[j]
		}
	}
	return aus
}

func loeschen(b []byte) {
	for i := range b {
		b[i] = 0
	}
}

// staerkerSchuetzen schreibt die Schlüsseldatei mit demselben Passwort und vielen Runden neu. Die neue Datei wird erst zurückgelesen und
// verglichen, dann ersetzt sie die alte.
func staerkerSchuetzen(pfad string, passwort []byte, k ed25519.PrivateKey) error {
	klar, err := x509.MarshalPKCS8PrivateKey(k)
	if err != nil {
		return err
	}
	defer loeschen(klar)
	zufall := make([]byte, 16+aes.BlockSize)
	if _, err := rand.Read(zufall); err != nil {
		return err
	}
	salz, iv := zufall[:16], zufall[16:]
	n := aes.BlockSize - len(klar)%aes.BlockSize
	klar = append(klar, bytes.Repeat([]byte{byte(n)}, n)...)
	s := pbkdf2(passwort, salz, vieleRunden)
	defer loeschen(s)
	c, err := aes.NewCipher(s)
	if err != nil {
		return err
	}
	geheim := make([]byte, len(klar))
	cipher.NewCBCEncrypter(c, iv).CryptBlocks(geheim, klar)
	teil := func(v any) asn1.RawValue {
		b, e := asn1.Marshal(v)
		if e != nil && err == nil {
			err = e
		}
		return asn1.RawValue{FullBytes: b}
	}
	null := asn1.RawValue{FullBytes: []byte{5, 0}}
	ableitung := pkix.AlgorithmIdentifier{Algorithm: oidPBKDF2, Parameters: teil(pbkdf2Angaben{Salz: salz, Runden: vieleRunden, Prüfung: pkix.AlgorithmIdentifier{Algorithm: oidSHA256, Parameters: null}})}
	chiffre := pkix.AlgorithmIdentifier{Algorithm: oidAES256, Parameters: teil(iv)}
	der := teil(verschluesselt{pkix.AlgorithmIdentifier{Algorithm: oidPBES2, Parameters: teil(pbes2Angaben{ableitung, chiffre})}, geheim}).FullBytes
	if err != nil {
		return err
	}
	neu := pfad + ".neu"
	if err := schreiben(neu, pem.EncodeToMemory(&pem.Block{Type: "ENCRYPTED PRIVATE KEY", Bytes: der})); err != nil {
		_ = os.Remove(neu)
		return errors.New("Die Schlüsseldatei lässt sich nicht neu schreiben. Die alte gilt weiter.")
	}
	probe, err := schluesselOeffnen(neu, passwort)
	if err != nil || !bytes.Equal(probe, k) {
		_ = os.Remove(neu)
		return errors.New("Die neue Schlüsseldatei war nicht lesbar. Die alte gilt weiter.")
	}
	if err := os.Rename(neu, pfad); err != nil {
		_ = os.Remove(neu)
		return errors.New("Die Schlüsseldatei lässt sich nicht ersetzen. Die alte gilt weiter.")
	}
	return nil
}

func schreiben(pfad string, b []byte) error {
	f, err := os.OpenFile(pfad, os.O_WRONLY|os.O_CREATE|os.O_TRUNC, 0o600)
	if err != nil {
		return err
	}
	if _, err = f.Write(b); err == nil {
		err = f.Sync()
	}
	if e := f.Close(); err == nil {
		err = e
	}
	return err
}
