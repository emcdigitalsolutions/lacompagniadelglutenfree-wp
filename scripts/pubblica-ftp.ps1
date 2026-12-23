# Pubblica file di wp-content sul sito via FTP cifrato (FTPS), quando SSH non è disponibile.
#
#   -Azione Salva       chiede la password UNA volta e la salva cifrata per questo utente Windows
#   -Azione Prova       controlla l'accesso ed elenca mu-plugins
#   -Azione Pubblica    -File <percorsi sotto wp-content> [-Prima <commit atteso online>]
#                       -Nuovo se i file online non ci sono ancora
#   -Azione Ripristina  -Copia <cartella della copia>
#   -Azione Elimina     -File <percorsi> (prima ne scarica una copia)
#
# Pubblica: scarica una copia dei file online, si ferma se sono diversi da quelli del commit
# -Prima, carica la versione di HEAD con un nome provvisorio e la rinomina, la rilegge e controlla
# il sito. Se il sito non risponde rimette da solo la copia. La password non si stampa mai.
param(
  [Parameter(Mandatory)][ValidateSet('Salva', 'Prova', 'Pubblica', 'Ripristina', 'Elimina')][string]$Azione,
  [string[]]$File = @(),
  [string]$Prima = '',
  [string]$Copia = '',
  [switch]$Nuovo
)
$ErrorActionPreference = 'Stop'
$Server = 'web106.keliweb.com'
$Sito = 'https://www.lacompagniadelglutenfree.it'
$Repo = Split-Path $PSScriptRoot -Parent
$Segreto = Join-Path (Split-Path $Repo -Parent) 'vm_access_key\keliweb\ftp-pubblica.xml'
$Curl = Join-Path $env:SystemRoot 'System32\curl.exe'

function Invoke-Ftp([pscredential]$Accesso, [string[]]$Argomenti) {
  # La password passa dallo standard input, non dalla riga di comando.
  $p = $Accesso.GetNetworkCredential().Password.Replace('\', '\\').Replace('"', '\"')
  $riga = 'user = "' + $Accesso.UserName + ':' + $p + '"'
  $riga | & $Curl -K - --ssl-reqd --ftp-method nocwd --silent --show-error --connect-timeout 15 --max-time 120 @Argomenti
  if ($LASTEXITCODE -ne 0) { throw "FTP non riuscito (codice $LASTEXITCODE)" }
}
function Get-Remoto($Accesso, [string]$Percorso, [string]$Dove) {
  New-Item -ItemType Directory -Force (Split-Path $Dove) | Out-Null
  Invoke-Ftp $Accesso @('-o', $Dove, "ftp://$Server/$Percorso")
}
function Set-Remoto($Accesso, [string]$Locale, [string]$Percorso) {
  Invoke-Ftp $Accesso @('-T', $Locale, "ftp://$Server/$Percorso.nuovo", '-Q', "-RNFR /$Percorso.nuovo", '-Q', "-RNTO /$Percorso")
}
function Remove-Remoto($Accesso, [string]$Percorso) {
  Invoke-Ftp $Accesso @('--list-only', '-o', 'NUL', "ftp://$Server/mu-plugins/", '-Q', "-DELE /$Percorso")
}
function Get-Impronta([string]$F) { (Get-FileHash -Algorithm SHA256 -LiteralPath $F).Hash }
function Export-Commit([string]$Commit, [string[]]$Percorsi, [string]$Dove) {
  New-Item -ItemType Directory -Force $Dove | Out-Null
  $zip = "$Dove.zip"
  & git -C $Repo -c core.autocrlf=false archive --format=zip -o $zip $Commit @($Percorsi | ForEach-Object { "wp-content/$_" })
  if ($LASTEXITCODE -ne 0) { throw 'git archive non riuscito' }
  Expand-Archive -LiteralPath $zip -DestinationPath $Dove -Force
  Remove-Item -LiteralPath $zip
}
function Test-Sito {
  foreach ($u in '/', '/negozio/', '/carrello/', '/en/') {
    $url = $Sito + $u + '?controllo=' + [guid]::NewGuid().ToString('N').Substring(0, 8)
    $c = & $Curl -s -L -o NUL --max-time 60 -w '%{http_code}' $url
    Write-Output "  $u $c" | Out-Host
    if ($c -ne '200') { return $false }
  }
  return $true
}

if ($Azione -eq 'Salva') {
  Write-Host "Accesso FTP di La Compagnia del Gluten Free`n"
  $utente = 'pubblica@lacompagniadelglutenfree.it'
  Write-Host "Utente: $utente"
  $accesso = New-Object pscredential($utente, (Read-Host 'Password (non si vede mentre scrivi)' -AsSecureString))
  Invoke-Ftp $accesso @('--list-only', "ftp://$Server/mu-plugins/") | Out-Null
  $accesso | Export-Clixml -LiteralPath $Segreto
  Write-Host "`nAccesso riuscito. Password salvata, cifrata per questo utente Windows." -ForegroundColor Green
  return
}
if (-not (Test-Path -LiteralPath $Segreto)) { throw 'Password non ancora salvata: avvia scripts\salva-password-ftp.cmd' }
$accesso = Import-Clixml -LiteralPath $Segreto

if ($Azione -eq 'Prova') { Invoke-Ftp $accesso @('--list-only', "ftp://$Server/mu-plugins/"); return }

if ($Azione -eq 'Ripristina') {
  $radice = (Resolve-Path -LiteralPath $Copia).Path
  Get-ChildItem -LiteralPath $radice -Recurse -File | ForEach-Object {
    $f = $_.FullName.Substring($radice.Length + 1).Replace('\', '/')
    Set-Remoto $accesso $_.FullName $f; Write-Host "rimesso $f"
  }
  [void](Test-Sito); return
}

if ($File.Count -eq 0) { throw 'Manca -File' }
$giro = Get-Date -Format 'yyyyMMdd-HHmmss'
$copie = Join-Path $Repo 'copie-ftp'
New-Item -ItemType Directory -Force $copie | Out-Null
Set-Content -LiteralPath (Join-Path $copie '.gitignore') -Value '*' -Encoding ascii
$online = Join-Path $copie $giro
$tmp = Join-Path ([IO.Path]::GetTempPath()) "lcgf-$giro"
if ($Azione -eq 'Elimina') {
  foreach ($f in $File) { Get-Remoto $accesso $f (Join-Path $online $f); Remove-Remoto $accesso $f; Write-Host "eliminato $f (copia in $online)" }
  [void](Test-Sito); return
}
Export-Commit 'HEAD' $File "$tmp\nuovi"
if ($Nuovo) {
  $presenti = Invoke-Ftp $accesso @('--list-only', "ftp://$Server/mu-plugins/")
  foreach ($f in $File) { if ($presenti -contains $f) { throw "$f c'è già online: togli -Nuovo." } }
} else { foreach ($f in $File) { Get-Remoto $accesso $f (Join-Path $online $f) } }
Write-Host "Copia dei file online: $online"
if ($Prima) {
  Export-Commit $Prima $File "$tmp\prima"
  foreach ($f in $File) {
    # Conta il testo, non il tipo di a capo.
    $a = [IO.File]::ReadAllText((Join-Path $online $f)).Replace("`r`n", "`n")
    $b = [IO.File]::ReadAllText("$tmp\prima\wp-content\$f").Replace("`r`n", "`n")
    if ($a -cne $b) { throw "Online $f è diverso dal commit ${Prima}: non ho caricato nulla." }
  }
  Write-Host "I file online sono quelli attesi ($Prima)."
}
try {
  foreach ($f in $File) {
    $sorgente = "$tmp\nuovi\wp-content\$f"
    Set-Remoto $accesso $sorgente $f
    Get-Remoto $accesso $f "$tmp\riletti\$f"
    if ((Get-Impronta $sorgente) -ne (Get-Impronta "$tmp\riletti\$f")) { throw "$f riletto diverso" }
    Write-Host "caricato e verificato $f"
  }
  if (-not (Test-Sito)) { throw 'il sito non risponde bene' }
  Write-Host 'Pubblicazione riuscita.' -ForegroundColor Green
} catch {
  Write-Host "Errore: $_. Rimetto i file di prima." -ForegroundColor Red
  foreach ($f in $File) { if ($Nuovo) { try { Remove-Remoto $accesso $f } catch { Write-Host "$f non era ancora online" } } else { Set-Remoto $accesso (Join-Path $online $f) $f } }
  [void](Test-Sito)
  throw
}
