package main

import "os/exec"

// appBrowser: Programm des Standardbrowsers, wenn er Seiten als eigenes kleines Fenster zeigen kann (Chrome, Edge, Chromium); sonst leer.
func appBrowser() []string {
	out, _ := versteckt(exec.Command("reg.exe", "query", `HKCU\Software\Microsoft\Windows\Shell\Associations\UrlAssociations\https\UserChoice`, "/v", "ProgId")).CombinedOutput()
	id := progIdRe.FindSubmatch(out)
	if id == nil {
		return nil
	}
	out, _ = versteckt(exec.Command("reg.exe", "query", `HKCR\`+string(id[1])+`\shell\open\command`, "/ve")).CombinedOutput()
	if m := browserExeRe.FindSubmatch(out); m != nil {
		return []string{string(m[1])}
	}
	return nil
}
