# LAB14 - Génère du trafic (normal + erreurs) sur les 3 API depuis Windows PowerShell
# Usage : powershell -ExecutionPolicy Bypass -File .\scripts\generate-traffic.ps1 -Iterations 200 -ErrorEvery 5
param(
    [int]$Iterations = 200,
    [int]$ErrorEvery = 10
)

$targets = @(
    @{ Name = "spring";  Base = "http://localhost:8080" },
    @{ Name = "nodejs";  Base = "http://localhost:3001" },
    @{ Name = "laravel"; Base = "http://localhost:8000" }
)
$routes = @("/api/hello", "/api/products", "/api/report", "/api/users", "/api/slow")

for ($i = 1; $i -le $Iterations; $i++) {
    foreach ($t in $targets) {
        $route = $routes | Get-Random
        if ($ErrorEvery -gt 0 -and ($i % $ErrorEvery) -eq 0) { $route = "/api/error" }
        try {
            $r = Invoke-WebRequest -Uri ($t.Base + $route) -UseBasicParsing -TimeoutSec 5
            $code = $r.StatusCode
        } catch {
            $code = $_.Exception.Response.StatusCode.value__
        }
        Write-Host ("[{0,4}] {1,-8} {2,-14} -> {3}" -f $i, $t.Name, $route, $code)
    }
}
