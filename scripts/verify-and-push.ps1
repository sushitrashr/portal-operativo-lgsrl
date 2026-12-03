param(
    [string]$CommitMessage = "",
    [switch]$DryRun
)

$ErrorActionPreference = "Stop"

Write-Host "== Verificacion previa del repositorio ==" -ForegroundColor Cyan

# 1. Verificar que no existan archivos sensibles rastreados o por subir
$trackedSensitive = git ls-files .env .env.local .env.production
if ($trackedSensitive) {
    Write-Error "[BLOQUEADO] Archivo .env rastreado en Git: $trackedSensitive"
    exit 1
}

$stagedFiles = git diff --cached --name-only
foreach ($f in $stagedFiles) {
    if ($f -match '^\.env(\.|$)' -or ($f -like 'storage/uploads/*' -and $f -notin @('storage/uploads/.gitkeep', 'storage/uploads/.htaccess'))) {
        Write-Error "[BLOQUEADO] Archivo sensible preparado para commit: $f"
        exit 1
    }
}

# 2. Verificar sintaxis PHP en todos los archivos .php del proyecto
$phpBin = if (Get-Command php -ErrorAction SilentlyContinue) {
    "php"
} elseif (Test-Path "C:\xampp\php\php.exe") {
    "C:\xampp\php\php.exe"
} else {
    ""
}

if ($phpBin) {
    $phpFiles = Get-ChildItem -Recurse -Filter *.php -File | Where-Object { $_.FullName -notmatch '\\(vendor|node_modules)\\' }
    foreach ($file in $phpFiles) {
        $null = & $phpBin -l $file.FullName
        if ($LASTEXITCODE -ne 0) {
            Write-Error "[ERROR PHP] Error de sintaxis en $($file.FullName)"
            exit 1
        }
    }
    Write-Host "OK: Sintaxis PHP verificada en $($phpFiles.Count) archivo(s)." -ForegroundColor Green
} else {
    Write-Warning "PHP no encontrado en PATH ni en C:\xampp\php\php.exe; se omite php -l."
}

git status -s

if ($DryRun) {
    Write-Host "DryRun completado sin cambios ni push." -ForegroundColor Yellow
    exit 0
}

if ($CommitMessage -ne "") {
    git add -A
    # Re-verificar staged despues de git add -A
    $postStage = git diff --cached --name-only
    foreach ($f in $postStage) {
        if ($f -match '^\.env(\.|$)' -or ($f -like 'storage/uploads/*' -and $f -notin @('storage/uploads/.gitkeep', 'storage/uploads/.htaccess'))) {
            git reset HEAD -- $f | Out-Null
            Write-Error "[BLOQUEADO] Se desmarco archivo sensible: $f"
            exit 1
        }
    }
    git commit -m $CommitMessage
}

git push -u origin main
Write-Host "OK: Push completado en origin/main." -ForegroundColor Green
