package main

// Fenster „Anruf“ bei mehr als drei passenden Patienten: Welche Zeilen der Liste passen zum Suchtext? Dieselbe Regel steht in
// symbol-linux.py (anruf_passt), symbol-macos.js (anrufPasst) und im Telefonfenster (passt in fenster.js des Moduls Telefon); gemeinsame
// Beispiele: modules/telefon/tests/filter-faelle.json.

import (
	"regexp"
	"strconv"
	"strings"
)

var (
	anrufZahlRe = regexp.MustCompile(`^[0-9.]+$`)
	anrufGebRe  = regexp.MustCompile(`^(\d\d)\.(\d\d)\.(\d{4})$`)
)

// anrufGrund: Grundbuchstabe zu Buchstaben mit Akzent.
var anrufGrund = func() map[rune]rune {
	m := map[rune]rune{}
	for grund, alle := range map[rune]string{'a': "àáâãåāăą", 'c': "çćĉċč", 'd': "ď", 'e': "èéêëēĕėęě", 'g': "ĝğġģ", 'i': "ìíîïĩīĭį", 'k': "ķ", 'l': "ĺļľ",
		'n': "ñńņň", 'o': "òóôõōŏő", 'r': "ŕŗř", 's': "śŝşšș", 't': "ţťț", 'u': "ùúûũūŭůűų", 'w': "ŵ", 'y': "ýÿŷ", 'z': "źżž"} {
		for _, r := range alle {
			m[r] = grund
		}
	}
	return m
}()

func anrufNorm(s string) string {
	s = strings.NewReplacer("ä", "ae", "ö", "oe", "ü", "ue", "ß", "ss").Replace(strings.ToLower(s))
	return strings.Map(func(r rune) rune {
		if r >= 0x300 && r <= 0x36f {
			return -1
		}
		if g, ok := anrufGrund[r]; ok {
			return g
		}
		return r
	}, s)
}

// AnrufPasst: Kommt jedes Wort im Namen vor? Ziffern gelten für das Geburtsdatum (4.5.61, 04.05., 1961, 61, 04051961).
func AnrufPasst(text, suche string) bool {
	name, geburt := nameGeburt(text)
	name = anrufNorm(name)
	d := anrufGebRe.FindStringSubmatch(geburt)
	for _, w := range strings.FieldsFunc(anrufNorm(suche), func(r rune) bool { return r == ' ' || r == ',' || r == ';' || r == '\t' || r == 0xa0 }) {
		if anrufZahlRe.MatchString(w) {
			if d == nil || !anrufGebPasst(d[1], d[2], d[3], w) {
				return false
			}
		} else if !strings.Contains(name, w) {
			return false
		}
	}
	return true
}

func anrufGebPasst(tag, monat, jahr, w string) bool {
	gleich := func(a, b string) bool {
		x, e1 := strconv.Atoi(a)
		y, e2 := strconv.Atoi(b)
		return e1 == nil && e2 == nil && x == y
	}
	if !strings.Contains(w, ".") {
		if len(w) == 8 {
			return w == tag+monat+jahr
		}
		return strings.HasPrefix(jahr, w) || (len(w) == 2 && jahr[2:] == w) || (len(w) < 3 && gleich(w, tag))
	}
	t := strings.Split(w, ".")
	return gleich(t[0], tag) && (t[1] == "" || gleich(t[1], monat) || (len(t) == 2 && strings.HasPrefix(monat, t[1]))) &&
		(len(t) < 3 || t[2] == "" || strings.HasPrefix(jahr, t[2]) || jahr[2:] == t[2])
}

// AnrufTreffer: Stellen der passenden Patienten in ihrer Reihenfolge.
func AnrufTreffer(a AnrufAnzeige, suche string) []int {
	t := []int{}
	for i, p := range a.Patienten {
		if AnrufPasst(p, suche) {
			t = append(t, i)
		}
	}
	return t
}
