# Runs a parity check: CI4 original vs Laravel port, on the SAME dev-DB data, READ-ONLY.
#
#   powershell -File tools\parity\run.ps1 -Cases tools\parity\cases_decoc.php
#
# 1. the cases script (read-only queries) writes tools/parity/cases.json
# 2. CI4 harness  -> out_ci4.json      (original controller, Check_Token bypassed)
# 3. Laravel harness -> out_laravel.json (real route + middleware)
# 4. compare.php prints SAME/DIFF per case, exit code 1 on any DIFF
param([Parameter(Mandatory = $true)][string]$Cases)

$ErrorActionPreference = 'Stop'
$here = $PSScriptRoot
$laravel = Resolve-Path "$here\..\.."
$ci4 = 'D:\Workspace\hanyack'

php (Resolve-Path $Cases)
if ($LASTEXITCODE -ne 0) { throw 'cases script failed' }

Push-Location $ci4
php vendor\bin\phpunit --no-configuration --bootstrap "$here\ci4_bootstrap.php" "$here\Ci4ParityTest.php"
$ciExit = $LASTEXITCODE
Pop-Location
if ($ciExit -ne 0) { throw 'CI4 harness failed' }

Push-Location $laravel
php vendor\bin\phpunit --bootstrap vendor\autoload.php "$here\LaravelParityTest.php"
$lvExit = $LASTEXITCODE
Pop-Location
if ($lvExit -ne 0) { throw 'Laravel harness failed' }

php "$here\compare.php"
exit $LASTEXITCODE
