#Requires -Version 5.1
<#
.SYNOPSIS
  Prepara `.env` para contacto por SMTP Office 365 (sin tocar Git).

.DESCRIPTION
  - Fija CONTACT_MAIL_TRANSPORT=smtp, usuario hola@, host/puerto TLS.
  - Abre enlaces útiles en el navegador (admin M365, contraseñas de aplicación).
  - Si CONTACT_SMTP_PASSWORD está vacío y no pasas -SkipPasswordPrompt, pide la contraseña
    en consola (SecureString) y la guarda solo en `.env` local.

  Ejecutar en PowerShell en el PC de Antonio:
    powershell -ExecutionPolicy Bypass -File ".\scripts\contacto-smtp-setup-env.ps1"

  Modo automático (agente / sin prompt):
    powershell -ExecutionPolicy Bypass -File ".\scripts\contacto-smtp-setup-env.ps1" -SkipPasswordPrompt
#>
param(
    [switch]$SkipPasswordPrompt,
    [string]$EnvFile = '',
    [string]$Mailbox = 'hola@artecoin.es'
)

$ErrorActionPreference = 'Stop'
$BackendRoot = Split-Path -Parent $PSScriptRoot
if ($EnvFile -eq '') {
    $EnvFile = Join-Path $BackendRoot '.env'
}

if (-not (Test-Path -LiteralPath $EnvFile)) {
    Write-Host "No existe .env en $EnvFile — copia .env.example primero." -ForegroundColor Red
    exit 1
}

$settings = @{
    'CONTACT_MAIL_TRANSPORT'  = 'smtp'
    'CONTACT_SMTP_USERNAME'   = $Mailbox
    'CONTACT_MAIL_FROM'       = $Mailbox
    'CONTACT_SMTP_HOST'       = 'smtp.office365.com'
    'CONTACT_SMTP_PORT'       = '587'
    'CONTACT_SMTP_ENCRYPTION' = 'tls'
}

function Set-DotEnvValue {
    param(
        [string]$Path,
        [string]$Key,
        [string]$Value
    )
    $lines = @(Get-Content -LiteralPath $Path -Encoding UTF8)
    $pattern = "^\s*$([regex]::Escape($Key))\s*="
    $newLine = "$Key=$Value"
    $found = $false
    $out = foreach ($line in $lines) {
        if ($line -match $pattern) {
            $found = $true
            $newLine
        } else {
            $line
        }
    }
    if (-not $found) {
        $out = $out + $newLine
    }
    Set-Content -LiteralPath $Path -Value $out -Encoding UTF8
}

function Get-DotEnvValue {
    param([string]$Path, [string]$Key)
    $pattern = "^\s*$([regex]::Escape($Key))\s*=\s*(.*)\s*$"
    foreach ($line in Get-Content -LiteralPath $Path -Encoding UTF8) {
        if ($line -match $pattern) {
            return $Matches[1].Trim().Trim('"').Trim("'")
        }
    }
    return ''
}

Write-Host ''
Write-Host '=== Artecoin: preparar .env SMTP contacto ===' -ForegroundColor Cyan
Write-Host "Archivo: $EnvFile"
Write-Host ''

foreach ($kv in $settings.GetEnumerator()) {
    Set-DotEnvValue -Path $EnvFile -Key $kv.Key -Value $kv.Value
    Write-Host "[OK] $($kv.Key)=$($kv.Value)" -ForegroundColor Green
}

$existingPassword = Get-DotEnvValue -Path $EnvFile -Key 'CONTACT_SMTP_PASSWORD'
if ($existingPassword -ne '') {
    Write-Host '[OK] CONTACT_SMTP_PASSWORD ya tiene valor en .env (no se muestra).' -ForegroundColor Green
} elseif ($SkipPasswordPrompt) {
    Write-Host '[--] CONTACT_SMTP_PASSWORD vacío — ejecuta el script sin -SkipPasswordPrompt para pegarlo en el prompt.' -ForegroundColor Yellow
} else {
    Write-Host ''
    Write-Host 'Pega la contraseña de aplicación de Office 365 (no se mostrará al escribir):' -ForegroundColor Yellow
    $secure = Read-Host -AsSecureString 'CONTACT_SMTP_PASSWORD'
    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
    try {
        $plain = [Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr) | Out-Null
    }
    if ([string]::IsNullOrWhiteSpace($plain)) {
        Write-Host '[--] Password vacío; no se escribió CONTACT_SMTP_PASSWORD.' -ForegroundColor Yellow
    } else {
        Set-DotEnvValue -Path $EnvFile -Key 'CONTACT_SMTP_PASSWORD' -Value $plain
        Write-Host '[OK] CONTACT_SMTP_PASSWORD guardado en .env (solo en disco).' -ForegroundColor Green
        $plain = $null
    }
}

Write-Host ''
Write-Host 'Abriendo enlaces de ayuda en el navegador...' -ForegroundColor Cyan
$urls = @(
    'https://admin.microsoft.com/#/users',
    'https://mysignins.microsoft.com/security-info'
)
foreach ($u in $urls) {
    try {
        Start-Process $u | Out-Null
    } catch {
        Write-Host "  (no se pudo abrir $u)" -ForegroundColor DarkGray
    }
}

Write-Host ''
Write-Host 'Siguiente: reinicia php artisan serve y prueba /escontacto o POST /api/contacto.' -ForegroundColor Cyan
Write-Host ''