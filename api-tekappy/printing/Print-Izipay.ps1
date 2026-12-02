param([string]$PreviewDirectory = '')
$ErrorActionPreference = 'Stop'
[Console]::InputEncoding = New-Object System.Text.UTF8Encoding($false)
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false)
try {
    $inputText = [Console]::In.ReadToEnd()
    if ($inputText.Length -gt 1000000) { throw 'Solicitud demasiado grande.' }
    $request = $inputText | ConvertFrom-Json
    Add-Type -AssemblyName System.Drawing
    Add-Type -Path (Join-Path $PSScriptRoot 'IzipayPrinter.cs') -ReferencedAssemblies System.Drawing
    $logo = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../plugins/izipay/DCCOK.BMP'))
    $printer = New-Object IzipayPrinter([string]$request.print_data, [string]$request.imagen_id, $logo)
    if ($PreviewDirectory) {
        # CLI-only QA path. Api.php never accepts or passes this option from a request.
        $printer.Preview($PreviewDirectory, [int]$request.paper_width_mm)
        $result = @{estado='ok'; preview=$true; pages=$printer.PageCount}
    } else {
        $selected = $printer.Print([string]$request.printer_name, [int]$request.paper_width_mm)
        $result = @{estado='ok'; printer=$selected; pages=$printer.PageCount; msg='Voucher enviado a la cola de Windows.'}
    }
    [Console]::Out.WriteLine(($result | ConvertTo-Json -Compress))
    exit 0
} catch {
    # Show the actual parser/driver error, not PowerShell's .ctor wrapper.
    $message = $_.Exception.GetBaseException().Message
    [Console]::Out.WriteLine((@{estado='error'; msg=$message} | ConvertTo-Json -Compress))
    exit 1
}
