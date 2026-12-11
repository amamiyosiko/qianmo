param(
    [Parameter(Mandatory = $true)][string]$Token,
    [string]$Url = "https://akiknewa.serv00.net/qianmo/wechat.php",
    [string]$Keyword = ""
)

# Windows PowerShell 5.1 defaults to old TLS; force 1.2 so https works
try {
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
} catch {
}

# Default keyword = "Yu Ren Jie" (Chinese, built from code points to keep this file pure ASCII)
if ([string]::IsNullOrEmpty($Keyword)) {
    $Keyword = -join ([char[]](0x611A, 0x4EBA, 0x8282))
}

$ts    = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds().ToString()
$nonce = "1234567890"

$arr = [string[]]@($Token, $ts, $nonce)
[Array]::Sort($arr, [System.StringComparer]::Ordinal)

$sha1 = [System.Security.Cryptography.SHA1]::Create()
$hash = $sha1.ComputeHash([System.Text.Encoding]::UTF8.GetBytes(($arr -join "")))
$sig  = -join ($hash | ForEach-Object { $_.ToString("x2") })

$body = "<xml><ToUserName><![CDATA[gh_test]]></ToUserName>" +
        "<FromUserName><![CDATA[o_test_user]]></FromUserName>" +
        "<CreateTime>" + $ts + "</CreateTime>" +
        "<MsgType><![CDATA[text]]></MsgType>" +
        "<Content><![CDATA[" + $Keyword + "]]></Content>" +
        "<MsgId>1234567890</MsgId></xml>"

$full = $Url + "?signature=" + $sig + "&timestamp=" + $ts + "&nonce=" + $nonce

$outFile = Join-Path $PSScriptRoot "test-result.xml"

Write-Host "POST $Url"
Write-Host "Sending fake WeChat message..."
Write-Host "---"

try {
    $resp = Invoke-WebRequest -Uri $full -Method Post `
        -Body ([System.Text.Encoding]::UTF8.GetBytes($body)) `
        -ContentType "text/xml; charset=utf-8" `
        -UseBasicParsing -TimeoutSec 20

    Write-Host ("HTTP " + $resp.StatusCode)
    Write-Host ("Body length: " + $resp.Content.Length)
    [System.IO.File]::WriteAllText($outFile, $resp.Content, [System.Text.Encoding]::UTF8)
    Write-Host ("Saved to: " + $outFile)
}
catch {
    Write-Host ("FAILED: " + $_.Exception.Message)
    try {
        $r = $_.Exception.Response
        Write-Host ("HTTP " + [int]$r.StatusCode)
        $sr = New-Object System.IO.StreamReader($r.GetResponseStream(), [System.Text.Encoding]::UTF8)
        $txt = $sr.ReadToEnd()
        [System.IO.File]::WriteAllText($outFile, $txt, [System.Text.Encoding]::UTF8)
        Write-Host ("Saved to: " + $outFile)
    }
    catch {
        Write-Host "(no response body)"
    }
}

Write-Host "---"
Write-Host "Open test-result.xml to see what the server returned."
