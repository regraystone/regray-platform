<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One project of an inquiry, such as a kitchen counter.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $position
 * @property string $name
 * @property int $service_id
 * @property int|null $application_id
 * @property bool $wants_stone_advice
 * @property string|null $notes
 * @property Carbon|null $started_at When the work on it actually began
 * @property Carbon|null $finished_at When the Project Coordinator marked it finished
 * @property-read Inquiry $inquiry
 * @property-read Service $service
 * @property-read Service|null $application
 * @property-read Collection<int, Brand> $brands
 * @property-read Collection<int, InquiryItem> $items
 * @property-read Collection<int, File> $files
 * @property-read Collection<int, File> $photos
 * @property-read Collection<int, InquiryAnswer> $answers
 * @property int|null $checked_assignment_id
 * @property-read InstallerAssignment|null $checkedAssignment
 * @property-read Collection<int, ProjectSupply> $supplies
 */
#[Fillable(['inquiry_id', 'position', 'name', 'service_id', 'application_id', 'wants_stone_advice', 'notes', 'started_at', 'finished_at', 'checked_assignment_id'])]
class InquiryProject extends Model
{
    /** A file the client gave, such as a plan or a photo of the site. */
    public const string CLIENT_FILE = 'client_file';

    /** A photo of the finished work, which the Project Coordinator adds. */
    public const string FINISHED_PHOTO = 'finished_photo';

    protected function casts(): array
    {
        return ['wants_stone_advice' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'application_id');
    }

    /** @return BelongsToMany<Brand, $this> */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'inquiry_project_brands');
    }

    /** @return HasMany<InquiryItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InquiryItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<InquiryAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(InquiryAnswer::class)->orderBy('id');
    }

    /**
     * The installer who checked its stone and furniture on the job order.
     *
     * @return BelongsTo<InstallerAssignment, $this>
     */
    public function checkedAssignment(): BelongsTo
    {
        return $this->belongsTo(InstallerAssignment::class, 'checked_assignment_id');
    }

    /**
     * Those on its materials list now, without the ones removed after they went out. Reads supplies.
     *
     * @return Collection<int, ProjectSupply>
     */
    public function neededSupplies(): Collection
    {
        return $this->supplies->filter(fn (ProjectSupply $supply): bool => $supply->isNeeded())->values();
    }

    /** @return HasMany<ProjectSupply, $this> */
    public function supplies(): HasMany
    {
        return $this->hasMany(ProjectSupply::class)->orderBy('id');
    }

    /**
     * The files the client gave.
     *
     * @return BelongsToMany<File, $this>
     */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'inquiry_project_files')->wherePivot('type', self::CLIENT_FILE)->withPivot('type')->withTimestamps();
    }

    /**
     * The photos of the finished work.
     *
     * @return BelongsToMany<File, $this>
     */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'inquiry_project_files')->wherePivot('type', self::FINISHED_PHOTO)->withPivot('type')->withTimestamps()->orderBy('files.id');
    }
}
