package main

import (
	"errors"
	"os"
	"syscall"
)

// sperreNehmen öffnet die Datei allein für sich (keine Freigabe für andere). Benutzer dürfen sie nicht einmal lesen, sonst könnten sie den Dienst damit aufhalten.
func sperreNehmen(pfad string) (func(), error) {
	const belegt = syscall.Errno(32) // ERROR_SHARING_VIOLATION
	if _, err := os.Lstat(pfad); errors.Is(err, os.ErrNotExist) {
		if err := schreibeGeheim(pfad, nil); err != nil {
			if _, da := os.Lstat(pfad); da == nil { // ein anderer war schneller
				return nil, errSperre
			}
			return nil, err
		}
		_ = besitzerAdmin(pfad)
	}
	name, err := syscall.UTF16PtrFromString(pfad)
	if err != nil {
		return nil, err
	}
	h, err := syscall.CreateFile(name, syscall.GENERIC_READ|syscall.GENERIC_WRITE, 0, nil, syscall.OPEN_EXISTING, syscall.FILE_ATTRIBUTE_NORMAL, 0)
	if errors.Is(err, belegt) || errors.Is(err, os.ErrNotExist) {
		return nil, errSperre
	}
	if err != nil {
		return nil, err
	}
	return func() { _ = syscall.CloseHandle(h) }, nil
}
