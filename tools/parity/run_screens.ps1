# Screen (HTML) parity: CI4 screen controller vs Laravel route, SAME dev-DB data, READ-ONLY (GET screens).
#
#   powershell -ExecutionPolicy Bypass -File tools\parity\run_screens.ps1 -Cases tools\parity\screen_cases_pharm.php [-Dump]
param([Parameter(Mandatory = $true)][string]$Cases, [switch]$Dump)

$ErrorActionPreference = 'Stop'
$here = $PSScriptRoot
$laravel = Resolve-Path "$here\..\.."
$ci4 = 'D:\Workspace\hanyack'

php (Resolve-Path $Cases)
if ($LASTEXITCODE -ne 0) { throw 'cases script failed' }

Push-Location $ci4
php vendor\bin\phpunit --no-configuration --bootstrap "$here\ci4_bootstrap.php" "$here\Ci4ScreenParityTest.php"
$ciExit = $LASTEXITCODE
Pop-Location
if ($ciExit -ne 0) { throw 'CI4 harness failed' }

Push-Location $laravel
php vendor\bin\phpunit --bootstrap vendor\autoload.php "$here\LaravelScreenParityTest.php"
$lvExit = $LASTEXITCODE
Pop-Location
if ($lvExit -ne 0) { throw 'Laravel harness failed' }

if ($Dump) { php "$here\compare_screens.php" --dump } else { php "$here\compare_screens.php" }
exit $LASTEXITCODE
