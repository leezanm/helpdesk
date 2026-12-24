<?php


use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

function convertDateFormat($date, $format)
{
	if(blank($date)){
		return '';
	}
    // return Carbon::parse($date)->format($format);
    return Carbon::parse($date)->locale('ms')->isoFormat($format);
}

/**
 * Generate a QR code (SVG) for the given URL/text as a base64 data-URI, so it
 * can be dropped straight into an <img src="...">. Uses BaconQrCode's SVG
 * backend (no imagick dependency). Returns '' on failure so the caller can
 * simply hide the element.
 */
function qrCodeDataUri($text, $size = 160)
{
    try {
        $writer = new \BaconQrCode\Writer(
            new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle((int) $size, 1),
                new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
            )
        );

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($text));
    } catch (\Throwable $e) {
        return '';
    }
}

function formatBytes($bytes, $precision = 2)
{

	$units = array('B', 'KB', 'MB', 'GB', 'TB');

	$bytes = max($bytes, 0);
	$pow = floor(($bytes ? log($bytes) : 0) / log(1024));
	$pow = min($pow, count($units) - 1);

	$bytes /= pow(1024, $pow);

	return round($bytes, $precision) . ' ' . $units[$pow];
}

// Durasi aduan (hari bekerja, tolak semua tempoh KIV) sebagai badge.
// Pengiraan dalam App\Support\ReportDuration::days(), setara dengan ungkapan SQL
// yang dipakai oleh filter Durasi.
function getDuration($report, ?iterable $kivTrails = null)
{
	$diff = \App\Support\ReportDuration::days($report, $kivTrails);

	if ($diff === null) {
		return '';
	}

	return "<span class='".\App\Support\ReportDuration::badgeClass($diff)." font-size-11'> ".$diff." </span>";
}
