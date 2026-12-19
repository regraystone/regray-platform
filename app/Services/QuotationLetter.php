<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Quotation;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\QuotationTotals;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The quotation letter as a PDF, laid out like Regray's template: cover, scope, costs, terms and signatures. */
class QuotationLetter
{
    /** Photos are made this small, so the letter stays easy to send. */
    private const int PHOTO_WIDTH = 480;

    public function render(Quotation $quotation): string
    {
        $inquiry = $quotation->inquiry->loadMissing([
            'client', 'staff.user', 'address.barangay.city.province', 'projects.items.product.images.file',
        ]);
        $quotation->loadMissing(['items', 'fees', 'terms']);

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
        $pdf->loadHtml(view('pdf.quotation-letter', [
            'quotation' => $quotation,
            'inquiry' => $inquiry,
            'totals' => QuotationTotals::of($quotation),
            'sales' => $inquiry->assigned(Role::Sales)?->name,
            'draftsman' => $inquiry->assigned(Role::Draftsman)?->name,
            'owner' => User::role(Role::Owner->value)->active()->orderBy('id')->first()?->name,
            'location' => $this->location($inquiry),
            'date' => LocalTime::from($quotation->submitted_at ?? now())->format('F j, Y'),
            'projects' => $quotation->items->groupBy('inquiry_project_id'),
            'photos' => $inquiry->projects->mapWithKeys(fn (InquiryProject $project): array => [$project->id => $this->photo($project)]),
        ])->render());
        $pdf->render();

        return (string) $pdf->output();
    }

    public function store(Quotation $quotation): File
    {
        $bytes = $this->render($quotation);
        $path = 'quotations/'.Str::random(40).'.pdf';
        Storage::disk(PrivateFiles::DISK)->put($path, $bytes);

        return File::create([
            'disk' => PrivateFiles::DISK,
            'path' => $path,
            'original_name' => self::name($quotation),
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($bytes),
        ]);
    }

    /** "INQ-1162 Quotation R2.pdf" */
    public static function name(Quotation $quotation): string
    {
        return "{$quotation->inquiry->reference} Quotation {$quotation->name()}.pdf";
    }

    private function location(Inquiry $inquiry): string
    {
        return $inquiry->address?->line() ?? 'For pickup at the Regray showroom';
    }

    /** The first stone or furniture of the project that has a photo. */
    private function photo(InquiryProject $project): ?string
    {
        $file = $project->items->map(fn ($item) => $item->product->images->first()?->file)->filter()->first();
        $bytes = $file === null ? null : Storage::disk($file->disk)->get($file->path);
        $image = $bytes === null ? false : @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $small = imagescale($image, min(self::PHOTO_WIDTH, imagesx($image)));

        ob_start();
        imagejpeg($small === false ? $image : $small, null, 80);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }
}
