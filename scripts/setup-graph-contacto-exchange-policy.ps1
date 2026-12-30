#Requires -Version 5.1
<#
.SYNOPSIS
  Configura Application Access Policy en Exchange Online para el formulario contacto (Graph Mail.Send).

.INSTRUCTIONS
  - Ejecutar PowerShell como administrador (recomendado) o al menos con permisos para instalar módulos.
  - Acepta el login de Microsoft cuando se abra el navegador o cuando pegues el código (device login).
  - Necesitas rol Exchange Administrator o Global Administrator en el tenant artecoin.es.
  - NO incluye secretos; solo usa el Application (client) ID público de la app Entra.

  Una línea (desde la raíz del repo backend):
    powershell -ExecutionPolicy Bypass -File ".\scripts\setup-graph-contacto-exchange-policy.ps1"
#>

$ErrorActionPreference = 'Stop'

$AppId = '2821cdd9-55d5-4f5a-9aa5-540eae363869'
$GroupName = 'GraphContactoSendAllowed'
$GroupPrimarySmtp = 'graph-contacto-send@artecoin.es'
$MailboxFrom = 'hola@artecoin.es'
$PolicyDescription = 'Artecoin web - formulario contacto (Graph app-only)'

Write-Host ''
Write-Host '=== Artecoin: Exchange Application Access Policy (contacto Graph) ===' -ForegroundColor Cyan
Write-Host "AppId: $AppId"
Write-Host "Buzón remitente: $MailboxFrom"
Write-Host ''

function Ensure-ExchangeOnlineModule {
    if (Get-Module -ListAvailable -Name ExchangeOnlineManagement) {
        Write-Host '[OK] Módulo ExchangeOnlineManagement ya instalado.' -ForegroundColor Green
        Import-Module ExchangeOnlineManagement -ErrorAction Stop
        return
    }
    Write-Host '[...] Instalando ExchangeOnlineManagement (Scope CurrentUser)...' -ForegroundColor Yellow
    if (-not (Get-PackageProvider -Name NuGet -ErrorAction SilentlyContinue)) {
        [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
        Install-PackageProvider -Name NuGet -MinimumVersion 2.8.5.201 -Force -Scope CurrentUser | Out-Null
    }
    Install-Module ExchangeOnlineManagement -Scope CurrentUser -Force -AllowClobber -ErrorAction Stop
    Import-Module ExchangeOnlineManagement -ErrorAction Stop
    Write-Host '[OK] Módulo instalado.' -ForegroundColor Green
}

function Connect-ExchangeInteractive {
    $session = Get-ConnectionInformation -ErrorAction SilentlyContinue
    if ($session) {
        Write-Host '[OK] Ya hay sesión Exchange Online activa.' -ForegroundColor Green
        return
    }

    Write-Host '[...] Conectando a Exchange Online...' -ForegroundColor Yellow
    Write-Host '    Sigue las instrucciones en pantalla (código + https://microsoft.com/devicelogin o ventana de login).' -ForegroundColor DarkGray

    $interactiveDesktop = [Environment]::UserInteractive -and -not $env:CI
    if ($interactiveDesktop) {
        try {
            Connect-ExchangeOnline -Device -ShowBanner:$false -ErrorAction Stop
        } catch {
            Write-Host '[...] Device code falló; abriendo login interactivo (navegador)...' -ForegroundColor Yellow
            Connect-ExchangeOnline -ShowBanner:$false -ErrorAction Stop
        }
    } else {
        Connect-ExchangeOnline -Device -ShowBanner:$false -ErrorAction Stop
    }
    Write-Host '[OK] Conectado a Exchange Online.' -ForegroundColor Green
}

function Ensure-MailEnabledSecurityGroup {
    param([string]$Name, [string]$PrimarySmtp)

    $existing = Get-DistributionGroup -Identity $Name -ErrorAction SilentlyContinue
    if ($existing) {
        Write-Host "[OK] Grupo '$Name' ya existe." -ForegroundColor Green
        return $existing
    }

    Write-Host "[...] Creando grupo de seguridad '$Name' ($PrimarySmtp)..." -ForegroundColor Yellow
    $dg = New-DistributionGroup `
        -Name $Name `
        -Type Security `
        -PrimarySmtpAddress $PrimarySmtp `
        -Description 'Buzones autorizados para envío Graph app-only (contacto web Artecoin)'
    Write-Host '[OK] Grupo creado.' -ForegroundColor Green
    return $dg
}

function Ensure-GroupMember {
    param([string]$GroupName, [string]$MemberSmtp)

    $members = Get-DistributionGroupMember -Identity $GroupName -ErrorAction SilentlyContinue |
        ForEach-Object { $_.PrimarySmtpAddress.ToString().ToLowerInvariant() }

    if ($members -contains $MemberSmtp.ToLowerInvariant()) {
        Write-Host "[OK] '$MemberSmtp' ya es miembro de '$GroupName'." -ForegroundColor Green
        return
    }

    Write-Host "[...] Añadiendo '$MemberSmtp' al grupo '$GroupName'..." -ForegroundColor Yellow
    Add-DistributionGroupMember -Identity $GroupName -Member $MemberSmtp -BypassSecurityGroupManagerCheck -ErrorAction Stop
    Write-Host '[OK] Miembro añadido.' -ForegroundColor Green
}

function Ensure-ApplicationAccessPolicy {
    param([string]$AppGuid, [string]$ScopeGroupName, [string]$Description)

    $policies = @(Get-ApplicationAccessPolicy -ErrorAction SilentlyContinue | Where-Object { $_.AppId.Guid -eq $AppGuid })
    if ($policies.Count -gt 0) {
        Write-Host "[OK] Ya existe ApplicationAccessPolicy para AppId $AppGuid (Id: $($policies[0].Identity))." -ForegroundColor Green
        return $policies[0]
    }

    Write-Host '[...] Creando ApplicationAccessPolicy (RestrictAccess)...' -ForegroundColor Yellow
    $policy = New-ApplicationAccessPolicy `
        -AppId $AppGuid `
        -PolicyScopeGroupId $ScopeGroupName `
        -AccessRight RestrictAccess `
        -Description $Description
    Write-Host '[OK] Política creada.' -ForegroundColor Green
    return $policy
}

function Show-AccessTest {
    param([string]$Mailbox, [string]$AppGuid)

    Write-Host ''
    Write-Host "=== Test-ApplicationAccessPolicy: $Mailbox ===" -ForegroundColor Cyan
    $result = Test-ApplicationAccessPolicy -Identity $Mailbox -AppId $AppGuid
    $result | Format-List | Out-String | Write-Host

    $granted = @($result | Where-Object { $_.AccessCheckResult -eq 'Granted' })
    if ($granted.Count -gt 0) {
        Write-Host 'RESULTADO: Granted — la app puede enviar desde este buzón (tras propagación, ~minutos).' -ForegroundColor Green
    } else {
        Write-Host 'RESULTADO: Denied o pendiente — revisa grupo, policy y espera propagación (hasta 30 min).' -ForegroundColor Red
    }
}

try {
    Ensure-ExchangeOnlineModule
    Connect-ExchangeInteractive

    Ensure-MailEnabledSecurityGroup -Name $GroupName -PrimarySmtp $GroupPrimarySmtp | Out-Null
    Ensure-GroupMember -GroupName $GroupName -MemberSmtp $MailboxFrom
    Ensure-ApplicationAccessPolicy -AppGuid $AppId -ScopeGroupName $GroupName -Description $PolicyDescription | Out-Null

    Show-AccessTest -Mailbox $MailboxFrom -AppGuid $AppId

    Write-Host ''
    Write-Host 'Siguiente paso: reinicia php artisan serve y prueba POST /api/contacto o /escontacto.' -ForegroundColor Cyan
    Write-Host ''
} catch {
    Write-Host ''
    Write-Host "ERROR: $($_.Exception.Message)" -ForegroundColor Red
    if ($_.ScriptStackTrace) {
        Write-Host $_.ScriptStackTrace -ForegroundColor DarkGray
    }
    Write-Host ''
    Write-Host 'Si falló el login, ejecuta TÚ este script en PowerShell en tu PC y completa el inicio de sesión Microsoft.' -ForegroundColor Yellow
    exit 1
}