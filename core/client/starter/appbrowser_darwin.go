package main

import "os/exec"

func appBrowser() []string {
	out, _ := exec.Command("/usr/bin/defaults", "read", "com.apple.LaunchServices/com.apple.launchservices.secure", "LSHandlers").Output()
	if name := macAppBrowser(string(out)); name != "" {
		return []string{"/usr/bin/open", "-na", name, "--args"}
	}
	return nil
}
