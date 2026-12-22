<?php

namespace App\Services;

use App\Models\File;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Turns a view into a PDF, for the papers the system makes itself. */
class PdfRenderer
{
    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data): string
    {
        // The fonts are cached outside vendor, which is read-only on a server.
        $cache = storage_path('framework/cache/dompdf');

        if (! is_dir($cache)) {
            mkdir($cache, 0755, true);
        }

        $pdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'fontDir' => $cache,
            'fontCache' => $cache,
            'tempDir' => sys_get_temp_dir(),
            // The page's own files only. Photos are put in as data.
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
        ]));
        $pdf->setPaper('letter');
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->render();

        return (string) $pdf->output();
    }

    /** Keeps a PDF with the other private files. */
    public function store(string $bytes, string $folder, string $name): File
    {
        $path = "{$folder}/".Str::random(40).'.pdf';
        Storage::disk(PrivateFiles::DISK)->put($path, $bytes);

        return File::create([
            'disk' => PrivateFiles::DISK,
            'path' => $path,
            'original_name' => $name,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($bytes),
        ]);
    }
}
