//go:build !windows && !darwin

package main

import "os/exec"

func appBrowser() []string {
	out, _ := exec.Command("xdg-settings", "get", "default-web-browser").Output()
	if name := linuxAppBrowser(string(out)); name != "" {
		if pfad, err := exec.LookPath(name); err == nil {
			return []string{pfad}
		}
	}
	return nil
}
