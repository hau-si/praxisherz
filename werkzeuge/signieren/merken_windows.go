//go:build windows

package main

import (
	"errors"
	"os"
	"runtime"
	"syscall"
	"unsafe"
)

var (
	crypt32         = syscall.NewLazyDLL("crypt32.dll")
	pProtect        = crypt32.NewProc("CryptProtectData")
	pUnprotect      = crypt32.NewProc("CryptUnprotectData")
	pLocalFree      = kernel32.NewProc("LocalFree")
	pOpenClipboard  = user32.NewProc("OpenClipboard")
	pCloseClipboard = user32.NewProc("CloseClipboard")
	pGetClipboard   = user32.NewProc("GetClipboardData")
	pClipboardHat   = user32.NewProc("IsClipboardFormatAvailable")
	pGlobalLock     = kernel32.NewProc("GlobalLock")
	pGlobalUnlock   = kernel32.NewProc("GlobalUnlock")
	pGlobalSize     = kernel32.NewProc("GlobalSize")
	pMoveMemory     = kernel32.NewProc("RtlMoveMemory")
)

type dpapi struct {
	N uint32
	P *byte
}

func dpapiDaten(b []byte) dpapi {
	if len(b) == 0 {
		return dpapi{}
	}
	return dpapi{uint32(len(b)), &b[0]}
}

func windowsSchutz(p *syscall.LazyProc, b, dazu []byte) ([]byte, error) {
	ein, mehr := dpapiDaten(b), dpapiDaten(dazu)
	var aus dpapi
	r, _, _ := p.Call(uintptr(unsafe.Pointer(&ein)), 0, uintptr(unsafe.Pointer(&mehr)), 0, 0, 1, uintptr(unsafe.Pointer(&aus))) // 1: ohne Fenster
	runtime.KeepAlive(b)
	runtime.KeepAlive(dazu)
	if r == 0 || aus.P == nil {
		return nil, errors.New("Windows lehnt ab")
	}
	da := unsafe.Slice(aus.P, aus.N)
	kopie := append([]byte(nil), da...)
	loeschen(da)
	pLocalFree.Call(uintptr(unsafe.Pointer(aus.P)))
	return kopie, nil
}

func passwortMerken(schluessel string, pw []byte) error {
	g, err := windowsSchutz(pProtect, pw, []byte(merkname(schluessel)))
	if err != nil {
		return err
	}
	return merkenAblegen(schluessel, g)
}

func passwortHolen(schluessel string) ([]byte, error) {
	g, err := os.ReadFile(merkdatei(schluessel))
	if err != nil {
		return nil, err
	}
	return windowsSchutz(pUnprotect, g, []byte(merkname(schluessel)))
}

// zwischenablage liest nur Text, höchstens 4000 Zeichen.
func zwischenablage() string {
	if r, _, _ := pClipboardHat.Call(13); r == 0 {
		return ""
	}
	if r, _, _ := pOpenClipboard.Call(f.hwnd); r == 0 {
		return ""
	}
	defer pCloseClipboard.Call()
	h, _, _ := pGetClipboard.Call(13)
	if h == 0 {
		return ""
	}
	n, _, _ := pGlobalSize.Call(h)
	z, _, _ := pGlobalLock.Call(h)
	if z == 0 || n < 2 {
		return ""
	}
	defer pGlobalUnlock.Call(h)
	b := make([]uint16, min(n/2, 4001))
	pMoveMemory.Call(uintptr(unsafe.Pointer(&b[0])), z, uintptr(len(b)*2))
	return syscall.UTF16ToString(b)
}
