//go:build linux || darwin

package main

import "os"

func testPerson() uint32 { return uint32(os.Getuid()) }
