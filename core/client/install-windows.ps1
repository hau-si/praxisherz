$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
# Praxisherz-Agent einrichten (einmal je PC; erneutes Ausführen repariert). Danach hält der Agent Starter, Aufrufe aus T2med,
# Zertifikat und virtuelle Drucker selbst aktuell. Jede Zeile sagt „neu“, „aktualisiert“ oder „unverändert“.
function Say($state, $what) { Write-Host ('{0,-13} {1}' -f $state, $what) }
function Same($a, $b) { (Test-Path $b) -and ((Get-FileHash $a -Algorithm SHA256).Hash -eq (Get-FileHash $b -Algorithm SHA256).Hash) }
function Place($source, $dest, $label) {
    if (Same $source $dest) { Say 'unverändert' $label; return }
    $had = Test-Path $dest
    Copy-Item $source $dest -Force
    Say ($(if ($had) { 'aktualisiert' } else { 'neu' })) $label
}
# Systemrechte nötig (Dienst, Zertifikat für alle Benutzer, Drucker): Windows fragt einmal nach.
$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (!$admin) {
    Write-Host 'Für die Einrichtung fragt Windows jetzt nach Administratorrechten.'
    Start-Process powershell.exe -Verb RunAs -ArgumentList '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', ('"' + $PSCommandPath + '"')
    exit 0
}
# Protokoll für Rückfragen; bei einem Fehler bleibt das Fenster offen (sonst schlösse es sich sofort und man sähe nichts).
$log = Join-Path $env:TEMP 'praxisherz-einrichtung.log'
try { Start-Transcript -Path $log -Force | Out-Null } catch { }
trap {
    # Abbruch: Der Agent, den dieses Skript angehalten hat, soll weiterlaufen.
    if ($task -and (Get-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue)) { Enable-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue | Out-Null; Start-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue }
    Write-Host ''
    Write-Host ('FEHLER: ' + $_) -ForegroundColor Red
    Write-Host ('Protokoll: ' + $log)
    try { Stop-Transcript | Out-Null } catch { }
    Read-Host 'Zum Schließen die Eingabetaste drücken'
    exit 1
}
Write-Host ('Praxisherz-Agent wird eingerichtet (Protokoll: ' + $log + ') …')
if (!(Test-Path client.json) -or !(Test-Path schemas.txt) -or !(Test-Path ca.crt)) { throw 'client.json, schemas.txt und ca.crt aus dem Paket fehlen. Bitte das Paket auf dem Server neu laden.' }
# Prozessor: PROCESSOR_ARCHITEW6432 ist gesetzt, wenn eine 32-Bit-PowerShell auf 64-Bit-Windows läuft; sonst gilt PROCESSOR_ARCHITECTURE.
$arch = 'amd64'
foreach ($angabe in @($env:PROCESSOR_ARCHITEW6432, $env:PROCESSOR_ARCHITECTURE)) { if ($angabe -eq 'ARM64') { $arch = 'arm64' } }
$asset = "praxisherz-starter-windows-$arch.exe"
if (!(Test-Path $asset) -or !(Test-Path SHA256SUMS)) { throw "$asset oder SHA256SUMS fehlt im Paket. Bitte das Paket auf dem Server neu laden." }
# SHA256SUMS: je Zeile „<Prüfsumme>  <Datei>“. Der Vergleich mit -ne achtet nicht auf Groß-/Kleinschreibung.
$soll = $null
foreach ($eintrag in [IO.File]::ReadAllLines((Join-Path $PSScriptRoot 'SHA256SUMS'))) {
    $teile = $eintrag.Trim() -split '\s+', 2
    if ($teile.Count -eq 2 -and $teile[1] -eq $asset) { $soll = $teile[0] }
}
$ist = (Get-FileHash -LiteralPath $asset -Algorithm SHA256).Hash
if (!$soll -or $ist -ne $soll) { throw 'Prüfsumme stimmt nicht.' }

# Frühere Fassung des Agents (vor der Umbenennung, eigene Aufgabe, eigener Ordner) vollständig entfernen. Läuft sie noch, hält sie
# die Einzelstart-Sperre des Agents, und der neue Agent beendet sich nach einer Minute wieder (Aktualisierung „hängt“).
function FruehereFassungEntfernen {
    $alt = 'Kienzle-Agent'
    if (Get-ScheduledTask -TaskName $alt -ErrorAction SilentlyContinue) {
        Stop-ScheduledTask -TaskName $alt -ErrorAction SilentlyContinue
        Unregister-ScheduledTask -TaskName $alt -Confirm:$false -ErrorAction SilentlyContinue
        Say 'entfernt' 'Aufgabe der früheren Fassung'
    }
    Get-Process kienzle-starter -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
    foreach ($v in @('KienzleSuite', 'Kienzle')) {
        if (Get-ItemProperty 'HKLM:\Software\Microsoft\Windows\CurrentVersion\Run' -Name $v -ErrorAction SilentlyContinue) {
            Remove-ItemProperty 'HKLM:\Software\Microsoft\Windows\CurrentVersion\Run' -Name $v -ErrorAction SilentlyContinue
            Say 'entfernt' 'Autostart der früheren Fassung'
        }
    }
    Remove-Item -Recurse -Force 'HKLM:\Software\Microsoft\Windows\CurrentVersion\Uninstall\Kienzle-Agent' -ErrorAction SilentlyContinue
    foreach ($o in @((Join-Path $env:ProgramFiles 'Kienzle'), (Join-Path $env:ProgramData 'Kienzle'), (Join-Path $env:LOCALAPPDATA 'Kienzle-Starter'))) {
        if (Test-Path $o) {
            Remove-Item -Recurse -Force $o -ErrorAction SilentlyContinue
            if (Test-Path $o) { Say 'Hinweis' "$o ließ sich nicht ganz entfernen (bitte nach einem Neustart von Hand löschen)" } else { Say 'entfernt' 'Ordner der früheren Fassung' }
        }
    }
}

# Laufenden Agent anhalten, damit das Programm ersetzt werden kann. Abschalten: Sonst startet ihn die Aufgabe (alle 5 Minuten) mitten in
# der Einrichtung, und er meldet sich gleichzeitig mit ihr an. Register-ScheduledTask weiter unten schaltet sie wieder ein.
$task = 'Praxisherz-Agent'
if (Get-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue) {
    Write-Host 'Bitte dieses Fenster offen lassen, bis „eingerichtet“ dort steht.'
    Disable-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue | Out-Null
    Stop-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue
}
Get-Process praxisherz-starter -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
FruehereFassungEntfernen

# Programm: C:\Program Files\Praxisherz (nur Administratoren dürfen ändern).
$prog = Join-Path $env:ProgramFiles 'Praxisherz'
New-Item -ItemType Directory -Force $prog | Out-Null
$exe = Join-Path $prog 'praxisherz-starter.exe'
Place $asset $exe 'Programm (Starter und Agent)'
# Aus dem Browser heruntergeladene Dateien tragen eine Kennzeichnung „aus dem Internet“ (Zone.Identifier), die beim
# Kopieren erhalten bleibt: Windows würde sonst bei jedem Start des Symbols (bei jeder Anmeldung) erneut fragen, ob das
# unsignierte Programm ausgeführt werden darf. Einmal entfernen reicht; harmlos, wenn die Kennzeichnung schon fehlt.
Unblock-File $exe -ErrorAction SilentlyContinue

# Daten: C:\ProgramData\Praxisherz. Benutzer dürfen nur lesen (der Agent läuft mit Systemrechten und führt dort ein Skript aus).
$daten = Join-Path $env:ProgramData 'Praxisherz'
# In C:\ProgramData darf jeder Benutzer Ordner anlegen. Gab es den Ordner schon, gehört er vielleicht einem Benutzer (der sich als
# Besitzer jederzeit Schreibrechte geben könnte) oder ist eine Verknüpfung auf einen anderen Ordner. Deshalb: Verknüpfung entfernen,
# Besitzer = Administratoren, Rechte vollständig ersetzen (nicht nur ergänzen), auch für alles, was schon darin liegt.
$vorhanden = Get-Item -LiteralPath $daten -Force -ErrorAction SilentlyContinue
if ($vorhanden -and ($vorhanden.Attributes -band [IO.FileAttributes]::ReparsePoint)) { [IO.Directory]::Delete($daten, $false); $vorhanden = $null }
if ($vorhanden -and -not $vorhanden.PSIsContainer) { Remove-Item -LiteralPath $daten -Force }
New-Item -ItemType Directory -Force $daten | Out-Null
$rechte = New-Object System.Security.AccessControl.DirectorySecurity
$rechte.SetOwner((New-Object System.Security.Principal.SecurityIdentifier 'S-1-5-32-544'))
$rechte.SetAccessRuleProtection($true, $false)
foreach ($eintrag in @(@('S-1-5-18', 'FullControl'), @('S-1-5-32-544', 'FullControl'), @('S-1-5-32-545', 'ReadAndExecute'))) {
    $rechte.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule((New-Object System.Security.Principal.SecurityIdentifier $eintrag[0]), $eintrag[1], 'ContainerInherit,ObjectInherit', 'None', 'Allow')))
}
[IO.Directory]::SetAccessControl($daten, $rechte)
$agentDatei = Join-Path $daten 'agent.json'
Get-ChildItem -LiteralPath $daten -Force | ForEach-Object {
    if ($_.Attributes -band [IO.FileAttributes]::ReparsePoint) { $_.Delete(); return }
    # T2med-Sicherung lesen (sicherung-…, eingespielt mit --sicherung-einrichten): gilt nur, wenn ein Administrator es angelegt hat.
    if ($_.Name -like 'sicherung-*') {
        $wem = try { (Get-Acl -LiteralPath $_.FullName).GetOwner([System.Security.Principal.SecurityIdentifier]).Value } catch { '' }
        if ($wem -ne 'S-1-5-32-544' -and $wem -ne 'S-1-5-18') {
            if ($_.PSIsContainer) { [IO.Directory]::Delete($_.FullName, $true) } else { $_.Delete() }  # folgt keinen Verknüpfungen
            return
        }
    }
    & icacls.exe $_.FullName /setowner '*S-1-5-32-544' /T /C /L /Q | Out-Null
    # Der Zugang des Agents behält seine engeren Rechte (nur System und Administratoren); alles andere erbt wieder vom Ordner.
    # Ebenso der Ordner „anstoss“ (dort dürfen Benutzer für „Drucker prüfen“ eine leere Datei ablegen).
    if ($_.FullName -ne $agentDatei -and $_.Name -ne 'anstoss' -and $_.Name -notlike 'sicherung-*') { & icacls.exe $_.FullName /reset /T /C /L /Q | Out-Null }
}
$besitzer = (Get-Acl -LiteralPath $daten).GetOwner([System.Security.Principal.SecurityIdentifier]).Value
if ($besitzer -ne 'S-1-5-32-544' -and $besitzer -ne 'S-1-5-18') { throw 'Die Zugriffsrechte des Datenordners ließen sich nicht setzen.' }
Place client.json (Join-Path $daten 'client.json') 'Einstellungen und Schlüssel'
Place ca.crt (Join-Path $daten 'ca.crt') 'Zertifizierungsstelle von Praxisherz (Datei)'
if (Test-Path server.crt) { Copy-Item server.crt (Join-Path $daten 'server.crt') -Force }

# Zertifizierungsstelle für alle Benutzer vertrauenswürdig (Browser zeigen dann kein „Nicht sicher“).
$cert = New-Object System.Security.Cryptography.X509Certificates.X509Certificate2((Join-Path $daten 'ca.crt'))
if (Get-ChildItem Cert:\LocalMachine\Root | Where-Object { $_.Thumbprint -eq $cert.Thumbprint }) { Say 'unverändert' 'Zertifikat von Praxisherz (vertrauenswürdig)' }
else { Import-Certificate -FilePath (Join-Path $daten 'ca.crt') -CertStoreLocation Cert:\LocalMachine\Root | Out-Null; Say 'neu' 'Zertifikat von Praxisherz (vertrauenswürdig)' }

# Aufrufe aus T2med für alle Benutzer (der Agent hält sie später selbst aktuell).
$command = '"' + $exe + '" --url "%1"'
# Nur das Schema praxisherz:// (welches Modul, sagt der Parameter „aktion“); frühere Schemata praxisherz-…:// je Modul werden entfernt.
Get-ChildItem -Path 'HKLM:\Software\Classes' -ErrorAction SilentlyContinue | Where-Object { $_.PSChildName -match '^praxisherz-[a-z0-9-]+$' } | ForEach-Object {
    Remove-Item -LiteralPath $_.PSPath -Recurse -Force
    Say 'entfernt' ('früherer Aufruf ' + $_.PSChildName)
}
foreach ($scheme in (Get-Content schemas.txt | Where-Object { $_ -match '^praxisherz$' })) {
    $reg = "HKLM:\Software\Classes\$scheme"
    $current = try { (Get-ItemProperty "$reg\shell\open\command" -ErrorAction Stop).'(default)' } catch { $null }
    if ($current -ne $command) {
        # Schlüssel HKLM:\Software\Classes\<Schema>\shell\open\command der Reihe nach anlegen, soweit sie fehlen.
        $schluessel = $reg
        foreach ($teil in @('', 'shell', 'open', 'command')) {
            if ($teil) { $schluessel = Join-Path $schluessel $teil }
            if (!(Test-Path -LiteralPath $schluessel)) { New-Item -Path $schluessel | Out-Null }
        }
        # Standardwert „URL:<Schema>“ und leerer Wert „URL Protocol“ kennzeichnen den Schlüssel als Aufrufadresse.
        Set-ItemProperty -LiteralPath $reg -Name '(default)' -Value "URL:$scheme"
        Set-ItemProperty -LiteralPath $reg -Name 'URL Protocol' -Value '' -Type String
        Set-ItemProperty -LiteralPath $schluessel -Name '(default)' -Value $command
        Say ($(if ($current) { 'aktualisiert' } else { 'neu' })) "Aufruf $scheme"
    } else { Say 'unverändert' "Aufruf $scheme" }
}

# Servername: Kennt dieser PC den Namen des Servers nicht (kein Eintrag im Router/DNS), scheitern Anmeldung, Browser und Drucker.
# Dann trägt das Skript ihn in die hosts-Datei von Windows ein – mit der Adresse, unter der der Server gerade antwortet
# (aus dem Zertifikat bzw. die Adresse, über die das Paket geladen wurde). Eigene Zeilen tragen die Marke „# Praxisherz“.
function ServerAntwortet($ip) {
    $c = New-Object Net.Sockets.TcpClient
    try { $w = $c.BeginConnect($ip, 443, $null, $null); return ($w.AsyncWaitHandle.WaitOne(3000) -and $c.Connected) } catch { return $false } finally { $c.Close() }
}
function NameBekannt($name) { try { return [bool]([Net.Dns]::GetHostAddresses($name) | Where-Object { $_.AddressFamily -eq 'InterNetwork' }) } catch { return $false } }
function ServernameSichern {
    $cfg = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'client.json') -Raw | ConvertFrom-Json
    $name = ([Uri]$cfg.server_url).Host
    $ip = $null
    if ([Net.IPAddress]::TryParse($name, [ref]$ip)) { return }
    $hosts = Join-Path $env:SystemRoot 'System32\drivers\etc\hosts'
    $marke = '# Praxisherz'
    $muster = '^\s*(\d+\.\d+\.\d+\.\d+)\s+' + [regex]::Escape($name) + '\s+' + [regex]::Escape($marke) + '\s*$'
    $zeilen = @(); if (Test-Path -LiteralPath $hosts) { $zeilen = @([IO.File]::ReadAllLines($hosts, [Text.Encoding]::Default)) }
    # Eigener früherer Eintrag, dessen Adresse nicht mehr antwortet (Server hat eine neue Adresse): entfernen und neu bestimmen.
    $bleibt = @(); $geaendert = $false
    foreach ($z in $zeilen) {
        if ($z -match $muster -and -not (ServerAntwortet $Matches[1])) { $geaendert = $true; continue }
        $bleibt += $z
    }
    if ($geaendert) { [IO.File]::WriteAllLines($hosts, [string[]]$bleibt, [Text.Encoding]::Default); & ipconfig.exe /flushdns | Out-Null }
    if (NameBekannt $name) { Say 'unverändert' "Servername $name (dieser PC kennt ihn)"; return }
    $kandidaten = @(); foreach ($k in @($cfg.server_ips) + @($cfg.hosts_ip)) { if ($k -and ($k -match '^\d+\.\d+\.\d+\.\d+$') -and ($kandidaten -notcontains $k)) { $kandidaten += $k } }
    foreach ($k in $kandidaten) {
        if (ServerAntwortet $k) {
            [IO.File]::AppendAllText($hosts, "`r`n$k`t$name`t$marke`r`n", [Text.Encoding]::Default)
            & ipconfig.exe /flushdns | Out-Null
            Say 'neu' "Servername $name in der hosts-Datei von Windows ($k)"
            return
        }
    }
    throw ("Dieser PC kennt den Servernamen $name nicht, und unter keiner bekannten Adresse antwortet der Server. Bitte Praxisherz an diesem PC im Browser über die IP-Adresse des Servers öffnen (https://<IP-Adresse>), dort unter Einrichtung → Arbeitsplätze das Paket neu laden und erneut ausführen – oder den Namen im Router eintragen.")
}
ServernameSichern

# Agent bei Praxisherz anmelden (eigener Zugang für diesen PC, nur für System und Administratoren lesbar).
# Das Programm hat kein Konsolenfenster: PowerShell wartet mit „&“ nicht auf sein Ende und kennt weder Ausgabe noch Ergebnis. Deshalb so:
function StarterRufen($argument) {
    $aus = [IO.Path]::GetTempFileName(); $fehl = [IO.Path]::GetTempFileName()
    try {
        $p = Start-Process -FilePath $exe -ArgumentList $argument -Wait -PassThru -RedirectStandardOutput $aus -RedirectStandardError $fehl
        return @{ Code = $p.ExitCode; Text = (@([IO.File]::ReadAllText($aus), [IO.File]::ReadAllText($fehl)) -join ' ').Trim() }
    } finally { Remove-Item -LiteralPath $aus, $fehl -Force -ErrorAction SilentlyContinue }
}
$anmelden = StarterRufen '--anmelden'
if ($anmelden.Code -ne 0) { throw ('Anmelden bei Praxisherz fehlgeschlagen: ' + $anmelden.Text) }
if (!(Test-Path -LiteralPath $agentDatei)) { throw 'Anmelden bei Praxisherz fehlgeschlagen: Der Zugang dieses PCs (agent.json) wurde nicht gespeichert.' }
$out = @($anmelden.Text -split '\r?\n')
& icacls.exe $agentDatei /inheritance:r /grant:r '*S-1-5-18:F' '*S-1-5-32-544:F' | Out-Null
Say 'ok' ($out -join ' ')
$wartet = $anmelden.Text -match 'Noch ein Schritt'   # neuer PC: ein Admin muss ihn freigeben

# Dienst: geplante Aufgabe mit Systemrechten beim Start des PCs, startet nach Ende oder Aktualisierung neu.
$action = New-ScheduledTaskAction -Execute $exe -Argument '--dienst'
# Beim Start des PCs und zusätzlich alle 5 Minuten (läuft der Agent schon, beendet sich der zweite Start sofort).
$trigger = @((New-ScheduledTaskTrigger -AtStartup), (New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 5)))
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
$settings = New-ScheduledTaskSettingsSet -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 9999 -RestartInterval (New-TimeSpan -Minutes 1) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew
Register-ScheduledTask -TaskName $task -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description 'Praxisherz: hält Starter, Zertifikat und Drucker aktuell, öffnet Akten in T2med.' -Force | Out-Null
Start-ScheduledTask -TaskName $task
# Eintrag unter Einstellungen → Apps mit „Deinstallieren“ (Skript liegt beim Programm).
Copy-Item deinstallieren.ps1 (Join-Path $prog 'deinstallieren.ps1') -Force
$ver = try { ((StarterRufen '--version').Text -split '\s+')[1] } catch { '' }
$un = 'HKLM:\Software\Microsoft\Windows\CurrentVersion\Uninstall\Praxisherz-Agent'
New-Item -Force $un | Out-Null
$werte = @{ DisplayName = 'Praxisherz-Agent'; DisplayVersion = [string]$ver; Publisher = 'Praxisherz'; DisplayIcon = $exe; InstallLocation = $prog
    UninstallString = ('powershell.exe -NoProfile -ExecutionPolicy Bypass -File "' + (Join-Path $prog 'deinstallieren.ps1') + '"') }
foreach ($k in $werte.Keys) { New-ItemProperty $un -Name $k -Value $werte[$k] -PropertyType String -Force | Out-Null }
foreach ($k in @('NoModify', 'NoRepair')) { New-ItemProperty $un -Name $k -Value 1 -PropertyType DWord -Force | Out-Null }
Say 'ok' 'Eintrag unter Einstellungen → Apps (dort auch „Deinstallieren“)'
Say 'läuft' 'Praxisherz-Agent (Drucker richtet er in den nächsten Minuten selbst ein)'
# Symbol in der Taskleiste (Statusfenster): startet künftig bei jeder Anmeldung (trägt der Agent ein), jetzt einmal sofort.
Start-Process -FilePath $exe -ArgumentList '--tray' | Out-Null  # läuft es schon, beendet sich der zweite Start sofort
Say 'läuft' 'Symbol in der Taskleiste (bei ausgeblendeten Symbolen über den Pfeil neben der Uhr)'
Write-Host ''
if (Test-Path -LiteralPath (Join-Path $daten 'sicherung-zuordnung.json')) { Write-Host 'Eingerichtet. Dieser Rechner liest die T2med-Sicherung. Neue Versionen des Agents bestätigen Sie hier selbst am Symbol neben der Uhr, außer Sie haben das dort umgestellt.' }
else { Write-Host 'Arbeitsplatz eingerichtet. Das Paket kann gelöscht werden; künftig aktualisiert sich alles selbst.' }
Write-Host 'Für „Akte öffnen“: in T2med beim GDT-Gerät „Telefonaufruf“ als Importdatei C:\Praxisherz\GDT\AUFRUFi.gdt eintragen.'
if ($wartet) { Write-Host ''; Write-Host "Noch ein Schritt: Dieser PC ($env:COMPUTERNAME) wartet auf die Freigabe. In Praxisherz unter Einrichtung → Arbeitsplätze auf „Freigeben“ klicken; danach geht es hier von selbst weiter." -ForegroundColor Yellow }
try { Stop-Transcript | Out-Null } catch { }
# Marke für Praxisherz-Setup.exe: Ab hier darf das Fenster auch mit dem X geschlossen werden.
try { [IO.File]::WriteAllText((Join-Path $PSScriptRoot 'fertig'), 'ok') } catch { }
Read-Host 'Zum Schließen die Eingabetaste drücken'
