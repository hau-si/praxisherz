//go:build !linux && !windows

package main

func localOrt(string) bool { return true }

func suchOrte() (programme, orte []string) { return nil, nil } // T2med-Server gibt es nur unter Windows und Linux
