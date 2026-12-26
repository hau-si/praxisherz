# Prüfung auf einem echten Windows (.github/workflows/pruefung.yml): Die Einrichtung wartet auf das Starterprogramm (gebaut ohne
# Konsolenfenster) und kennt danach dessen Ausgabe und Ergebnis. Aufgerufen im Ordner core/client/starter; läuft in Windows PowerShell 5.1.
$ErrorActionPreference = 'Stop'
$skript = [IO.File]::ReadAllText((Join-Path $PSScriptRoot '..\core\client\install-windows.ps1'), [Text.Encoding]::UTF8)
$fehler = $null
$baum = [Management.Automation.Language.Parser]::ParseInput($skript, [ref]$null, [ref]$fehler)
if ($fehler) { throw "install-windows.ps1 ist fehlerhaft: $($fehler[0])" }
$f = $baum.Find({ param($k) $k -is [Management.Automation.Language.FunctionDefinitionAst] -and $k.Name -eq 'StarterRufen' }, $true)
if (!$f) { throw 'StarterRufen fehlt in install-windows.ps1' }
. ([scriptblock]::Create($f.Extent.Text))
$exe = Join-Path $env:TEMP 'praxisherz-starter-probe.exe'
& go build -ldflags '-H=windowsgui' -o $exe .
if ($LASTEXITCODE -ne 0) { throw 'Bauen gescheitert' }
$v = StarterRufen '--version'
if ($v.Code -ne 0 -or ($v.Text -split '\s+')[1] -notmatch '^\d+\.\d+\.\d+$') { throw "Ausgabe fehlt: Code $($v.Code), $($v.Text)" }
# Ohne client.json scheitert die Anmeldung: Das muss als Fehler mit Text ankommen.
if (Test-Path (Join-Path $env:ProgramData 'Praxisherz\client.json')) { throw 'Auf diesem Rechner ist Praxisherz eingerichtet.' }
$a = StarterRufen '--anmelden'
if ($a.Code -ne 1 -or $a.Text -notmatch 'Fehler:') { throw "Fehler nicht gemeldet: Code $($a.Code), $($a.Text)" }
Write-Host 'Einrichtung wartet auf das Starterprogramm und kennt Ausgabe und Ergebnis.'
