param(
    [string] $BaseUrl = "http://localhost:8080",
    [string] $AdminUser = "admin",
    [string] $AdminPassword = "admin"
)

$ErrorActionPreference = "Stop"

function Assert-True {
    param(
        [bool] $Condition,
        [string] $Name,
        [string] $Detail = ""
    )

    if (-not $Condition) {
        throw "[FAIL] $Name $Detail"
    }

    Write-Host "[OK] $Name"
}

$cookieJar = Join-Path $env:TEMP "vinspe-http-smoke-cookies.txt"
if (Test-Path $cookieJar) {
    Remove-Item -LiteralPath $cookieJar -Force
}

curl.exe -s -c $cookieJar "$BaseUrl/wp-login.php" | Out-Null
$loginResponse = curl.exe -s -i -b $cookieJar -c $cookieJar `
    -d "log=$AdminUser&pwd=$([Uri]::EscapeDataString($AdminPassword))&wp-submit=Log+In&redirect_to=$([Uri]::EscapeDataString("$BaseUrl/wp-admin/"))&testcookie=1" `
    "$BaseUrl/wp-login.php"
$loginResponseText = $loginResponse -join "`n"

Assert-True ([bool]($loginResponseText -match "HTTP/1.1 302")) "admin_login_redirects"
Assert-True ([bool]($loginResponseText -match "/wp-admin/")) "admin_login_targets_wp_admin"

$adminPages = @(
    "/wp-admin/post-new.php?post_type=music_video",
    "/wp-admin/post-new.php?post_type=mv_artist",
    "/wp-admin/post-new.php?post_type=mv_director",
    "/wp-admin/post-new.php?post_type=mv_studio",
    "/wp-admin/edit.php?post_type=music_video",
    "/wp-admin/edit.php?post_type=mv_artist",
    "/wp-admin/edit.php?post_type=mv_director",
    "/wp-admin/edit.php?post_type=mv_studio",
    "/wp-admin/tools.php?page=mvp-importer"
)

foreach ($path in $adminPages) {
    $content = (curl.exe -s -L -b $cookieJar -c $cookieJar "$BaseUrl$path") -join "`n"
    Assert-True (-not [bool]($content -match "There has been a critical error")) "admin_no_critical_error $path"
    Assert-True (-not [bool]($content -match "<title>Log In")) "admin_authenticated $path"
}

$publicPages = @(
    "/",
    "/wp-json/",
    "/wp-json/mvp/v1/music-videos/?per_page=3",
    "/wp-json/mvp/v1/artists/?per_page=3",
    "/wp-json/mvp/v1/directors/?per_page=3",
    "/wp-json/mvp/v1/studios/?per_page=3",
    "/wp-json/mvp/v1/lists/?per_page=3",
    "/wp-json/mvp/v1/countries/"
)

foreach ($path in $publicPages) {
    $status = (curl.exe -s -L -o NUL -w "%{http_code}" "$BaseUrl$path") -join ""
    Assert-True ($status -eq "200") "public_status_200 $path" "status=$status"
}

$restBody = (curl.exe -s -L "$BaseUrl/wp-json/mvp/v1/music-videos/?per_page=2") -join "`n"
$restJson = $restBody | ConvertFrom-Json
Assert-True ($null -ne $restJson.data) "rest_has_data"
Assert-True ($null -ne $restJson.meta) "rest_has_meta"
Assert-True ($restJson.PSObject.Properties.Name -contains "errors") "rest_has_errors_key"

$notFoundResponse = curl.exe -s -i "$BaseUrl/wp-json/mvp/v1/music-videos/999999999"
$notFoundText = $notFoundResponse -join "`n"
Assert-True ([bool]($notFoundText -match "HTTP/1.1 404")) "rest_not_found_404"
Assert-True ([bool]($notFoundText -match '"errors"')) "rest_not_found_envelope"

$unauthenticatedResponse = curl.exe -s -i "$BaseUrl/wp-json/mvp/v1/users/me/favorites/"
$unauthenticatedText = $unauthenticatedResponse -join "`n"
Assert-True ([bool]($unauthenticatedText -match "HTTP/1.1 401")) "rest_unauthenticated_401"
Assert-True ([bool]($unauthenticatedText -match '"errors"')) "rest_unauthenticated_envelope"

$missingNonceHeaders = curl.exe -s -i -X POST `
    -H "Content-Type: application/json" `
    -d '{"music_video_id":1}' `
    "$BaseUrl/wp-json/mvp/v1/favorites/"
$missingNonceHeadersText = $missingNonceHeaders -join "`n"
Assert-True ([bool]($missingNonceHeadersText -match "HTTP/1.1 403")) "rest_missing_nonce_403"
Assert-True ([bool]($missingNonceHeadersText -match '"errors"')) "rest_missing_nonce_envelope"

$rateIp = "198.51.100.$(Get-Random -Minimum 10 -Maximum 240)"
for ($i = 0; $i -lt 60; $i++) {
    curl.exe -s -o NUL -H "X-Forwarded-For: $rateIp" "$BaseUrl/wp-json/mvp/v1/countries/" | Out-Null
}

$rateLimitResponse = curl.exe -s -i -H "X-Forwarded-For: $rateIp" "$BaseUrl/wp-json/mvp/v1/countries/"
$rateLimitText = $rateLimitResponse -join "`n"
Assert-True ([bool]($rateLimitText -match "HTTP/1.1 429")) "rest_rate_limit_429"
Assert-True ([bool]($rateLimitText -match "Retry-After:")) "rest_rate_limit_retry_after"
Assert-True ([bool]($rateLimitText -match '"errors"')) "rest_rate_limit_envelope"

Remove-Item -LiteralPath $cookieJar -Force
