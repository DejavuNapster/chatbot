# Menguraikan sebuah perintah tanpa menjalankannya, supaya aplikasi bisa menandai bagian yang berisiko.
$ErrorActionPreference = 'Stop'

$text = ([Console]::In.ReadToEnd() | ConvertFrom-Json).command
$tokens = $null
$mistakes = $null
$tree = [Management.Automation.Language.Parser]::ParseInput($text, [ref] $tokens, [ref] $mistakes)

function Find-All([type] $type) {
    $tree.FindAll({ $args[0] -is $type }.GetNewClosure(), $true)
}

function Get-Text($part) {
    if ($part -is [Management.Automation.Language.StringConstantExpressionAst]) { $part.Value } else { $part.Extent.Text }
}

$members = New-Object Collections.Generic.List[string]

$commands = @(Find-All ([Management.Automation.Language.CommandAst]) | ForEach-Object {
    $name = $_.GetCommandName()
    if ($name) {
        # Nama singkat seperti rm atau ? diganti nama aslinya. Alamat harfiah, karena ? adalah tanda khusus.
        $alias = Get-Item -LiteralPath "Alias:$name" -ErrorAction Ignore
        if ($alias) { $name = $alias.Definition }
    }

    $words = @($_.CommandElements | Select-Object -Skip 1 | ForEach-Object { Get-Text $_ })
    # "| ForEach-Object Delete" memanggil Delete pada setiap benda.
    if ($name -eq 'ForEach-Object' -and $words.Count) { $members.Add('$_.' + $words[0]) }

    @{ name = $name; arguments = $words }
})

Find-All ([Management.Automation.Language.InvokeMemberExpressionAst]) | ForEach-Object {
    $separator = if ($_.Static) { '::' } else { '.' }
    $members.Add($_.Expression.Extent.Text + $separator + (Get-Text $_.Member))
}

$redirects = @(Find-All ([Management.Automation.Language.FileRedirectionAst]) | Where-Object { $_.Location.Extent.Text -ne '$null' })
$user = New-Object Security.Principal.WindowsPrincipal ([Security.Principal.WindowsIdentity]::GetCurrent())

$bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -Compress -Depth 5 @{
    problems = @($mistakes | Select-Object -First 5 | ForEach-Object { "Baris $($_.Extent.StartLineNumber): $($_.Message)" })
    elevated = $user.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
    commands = $commands
    members = $members.ToArray()
    redirects = $redirects.Count -gt 0
}))
[Console]::OpenStandardOutput().Write($bytes, 0, $bytes.Length)
