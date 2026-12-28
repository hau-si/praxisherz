//go:build !windows

package main

// Die Anmeldung in T2med mit der Karte gibt es nur unter Windows (Kartenleser, Pipe, Tastatureingaben).
func t2medPipeStarten(*T2medAblage, string, <-chan struct{}) {}
