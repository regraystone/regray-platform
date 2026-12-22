<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Quotation;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\PaymentLedger;
use App\Support\QuotationTotals;
use Illuminate\Support\Facades\Storage;

/** The quotation letter as a PDF, laid out like Regray's template: cover, scope, costs, terms and signatures. */
class QuotationLetter
{
    /** Photos are made this small, so the letter stays easy to send. */
    private const int PHOTO_WIDTH = 480;

    public function __construct(private readonly PdfRenderer $pdf) {}

    public function render(Quotation $quotation): string
    {
        $inquiry = $quotation->inquiry->loadMissing([
            'client', 'staff.user', 'address.barangay.city.province', 'projects.items.product.images.file',
        ]);
        $quotation->loadMissing(['items', 'fees', 'terms']);

        return $this->pdf->render('pdf.quotation-letter', [
            'quotation' => $quotation,
            'inquiry' => $inquiry,
            'totals' => QuotationTotals::of($quotation),
            // For a revision after the client paid: what they add or get back.
            'change' => PaymentLedger::of($inquiry->loadMissing(PaymentLedger::LOAD))->changeTo($quotation),
            'sales' => $inquiry->assigned(Role::Sales)?->name,
            'draftsman' => $inquiry->assigned(Role::Draftsman)?->name,
            'owner' => User::role(Role::Owner->value)->active()->orderBy('id')->first()?->name,
            'location' => $this->location($inquiry),
            'date' => LocalTime::from($quotation->submitted_at ?? now())->format('F j, Y'),
            'projects' => $quotation->items->groupBy('inquiry_project_id'),
            'photos' => $inquiry->projects->mapWithKeys(fn (InquiryProject $project): array => [$project->id => $this->photo($project)]),
        ]);
    }

    public function store(Quotation $quotation): File
    {
        return $this->pdf->store($this->render($quotation), 'quotations', self::name($quotation));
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
