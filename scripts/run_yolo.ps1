param(
    [Parameter(Mandatory = $true)][string]$Python,
    [Parameter(Mandatory = $true)][string]$Script,
    [Parameter(Mandatory = $true)][string]$Video,
    [Parameter(Mandatory = $true)][string]$Model,
    [Parameter(Mandatory = $true)][string]$GridSize,
    [Parameter(Mandatory = $true)][string]$FrameSampleRate,
    [Parameter(Mandatory = $true)][string]$ConfidenceThreshold
)

$outputFile = [System.IO.Path]::GetTempFileName()
$errorFile = [System.IO.Path]::GetTempFileName()
$arguments = @($Script, '--video', $Video, '--model', $Model, '--grid-size', $GridSize, '--frame-sample-rate', $FrameSampleRate, '--confidence-threshold', $ConfidenceThreshold)
try {
    $process = Start-Process -FilePath $Python -ArgumentList $arguments -WindowStyle Hidden -Wait -PassThru -RedirectStandardOutput $outputFile -RedirectStandardError $errorFile
    if ($process.ExitCode -ne 0) {
        throw (Get-Content $errorFile -Raw)
    }
    Get-Content $outputFile -Raw
} finally {
    Remove-Item $outputFile, $errorFile -Force -ErrorAction SilentlyContinue
}
