//go:build windows

package main

// Unsichtbarer Browser unter Windows: Chrome oder Edge mit eigenem Profil in einem „Job“ – endet das Programm am Symbol, endet er mit.

import (
	"os"
	"os/exec"
	"path/filepath"
	"sync"
	"syscall"
	"unsafe"
)

const tonGeht = true

const tonMikrofonHilfe = "Das Mikrofon ist gesperrt. Bitte unter Einstellungen → Datenschutz → Mikrofon für Desktop-Apps erlauben."

var (
	pCreateJobObjectW         = k32.NewProc("CreateJobObjectW")
	pSetInformationJobObject  = k32.NewProc("SetInformationJobObject")
	pAssignProcessToJobObject = k32.NewProc("AssignProcessToJobObject")
	pTerminateJobObject       = k32.NewProc("TerminateJobObject")
	pNtResumeProcess          = syscall.NewLazyDLL("ntdll.dll").NewProc("NtResumeProcess")
)

type jobGrenzen struct { // JOBOBJECT_EXTENDED_LIMIT_INFORMATION
	ZeitProzess, ZeitJob int64
	Flags                uint32
	Min, Max             uintptr
	Prozesse             uint32
	Affinitaet           uintptr
	Prioritaet, Planung  uint32
	IO                   [6]uint64
	Speicher             [4]uintptr
}

var tonJob struct {
	sync.Mutex
	h uintptr
}

var tonBrowserFinden = func() string { // Tests: Ersatz
	for _, b := range []string{`Google\Chrome\Application\chrome.exe`, `Microsoft\Edge\Application\msedge.exe`, `Chromium\Application\chrome.exe`} {
		for _, o := range []string{"ProgramFiles", "ProgramFiles(x86)", "LocalAppData"} {
			if w := os.Getenv(o); w != "" {
				if st, err := os.Stat(filepath.Join(w, b)); err == nil && !st.IsDir() {
					return filepath.Join(w, b)
				}
			}
		}
	}
	return ""
}

func tonBrowserStarten(eigen, adresse string) error {
	programm := tonBrowserFinden()
	if programm == "" {
		return errTonBrowser
	}
	tonBrowserBeenden(eigen)
	schalter, err := tonBrowserVorbereiten(filepath.Join(eigen, "profil"), adresse)
	if err != nil {
		return err
	}
	job, _, _ := pCreateJobObjectW.Call(0, 0)
	if job == 0 {
		return errTonBrowser
	}
	g := jobGrenzen{Flags: 0x2000} // JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE
	if r, _, _ := pSetInformationJobObject.Call(job, 9, uintptr(unsafe.Pointer(&g)), unsafe.Sizeof(g)); r == 0 {
		pCloseHandle.Call(job)
		return errTonBrowser
	}
	cmd := exec.Command(programm, schalter...)
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true, CreationFlags: 0x08000004} // CREATE_NO_WINDOW, CREATE_SUSPENDED: erst in den Job, dann los
	if err := cmd.Start(); err != nil {
		pCloseHandle.Call(job)
		return errTonBrowser
	}
	ok := false
	if p, _, _ := pOpenProcess.Call(0x1F0FFF, 0, uintptr(cmd.Process.Pid)); p != 0 { // PROCESS_ALL_ACCESS
		if r, _, _ := pAssignProcessToJobObject.Call(job, p); r != 0 {
			r, _, _ = pNtResumeProcess.Call(p)
			ok = r == 0
		}
		pCloseHandle.Call(p)
	}
	if !ok {
		_ = cmd.Process.Kill()
		_ = cmd.Wait()
		pCloseHandle.Call(job)
		return errTonBrowser
	}
	tonJob.Lock()
	tonJob.h = job
	tonJob.Unlock()
	go func() { _ = cmd.Wait() }()
	return nil
}

func tonBrowserBeenden(eigen string) {
	tonJob.Lock()
	h := tonJob.h
	tonJob.h = 0
	tonJob.Unlock()
	if h != 0 {
		pTerminateJobObject.Call(h, 0)
		pCloseHandle.Call(h)
	}
	_ = os.Remove(filepath.Join(eigen, "profil", "start.html"))
}
