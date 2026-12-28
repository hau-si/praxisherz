# Nur für die Prüfung auf GitHub (Wegwerf-Rechner): lokaler Kanal des Agents mit echtem SYSTEM-Dienst und gewöhnlichem Benutzer (TestKanalProbe).
$ErrorActionPreference = 'Stop'
if (-not $env:GITHUB_ACTIONS) { throw 'Legt ein Benutzerkonto an, deshalb nur auf GitHub.' }
$o = 'C:\kanalprobe'
New-Item -ItemType Directory -Force $o | Out-Null
icacls $o /grant '*S-1-1-0:(OI)(CI)M' | Out-Null
go test -c -o "$o\probe.exe" .
if ($LASTEXITCODE -ne 0) { throw 'Bauen' }
foreach ($art in 'dienst', 'person') {
  @('@echo off', "set PRAXISHERZ_KANAL_PROBE=$art", "set PRAXISHERZ_KANAL_ORDNER=$o", "`"$o\probe.exe`" -test.v -test.run TestKanalProbe > $o\$art.log 2>&1", 'exit /b %errorlevel%') | Set-Content -Encoding ascii "$o\$art.cmd"
}
schtasks /create /tn kanalprobe /sc once /st 00:00 /ru SYSTEM /tr "$o\dienst.cmd" /f | Out-Null
schtasks /run /tn kanalprobe | Out-Null
Start-Sleep 3
$wort = 'Pr0be-' + [guid]::NewGuid().ToString('N').Substring(0, 8)     # höchstens 14 Zeichen, sonst fragt „net user“ nach
net user kanalprobe $wort /add | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Benutzer anlegen' }
$konto = New-Object System.Management.Automation.PSCredential "$env:COMPUTERNAME\kanalprobe", (ConvertTo-SecureString $wort -AsPlainText -Force)
$p = Start-Process -FilePath "$env:SystemRoot\System32\cmd.exe" -ArgumentList '/c', "$o\person.cmd" -Credential $konto -WorkingDirectory $o -WindowStyle Hidden -PassThru -Wait
schtasks /end /tn kanalprobe | Out-Null
foreach ($art in 'dienst', 'person') { Write-Host "== $art"; Get-Content "$o\$art.log" -ErrorAction SilentlyContinue }
$text = Get-Content "$o\person.log" -Raw -ErrorAction SilentlyContinue
if ($text -notmatch '--- PASS: TestKanalProbe') { throw "Probe gescheitert (Ende $($p.ExitCode))" }
