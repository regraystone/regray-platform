<?php

namespace App\Http\Requests\Staff;

use App\Enums\AnswerType;
use App\Enums\ChoiceKind;
use App\Enums\DeliveryMethod;
use App\Enums\ProductType;
use App\Enums\PropertyType;
use App\Enums\QuestionScope;
use App\Enums\SizeKind;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\Inquiry;
use App\Models\InquiryAnswer;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Service;
use App\Models\StoneType;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\Measurement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The details of an inquiry: one to five projects at one site, asked the way
 * Regray's Inquire page asks them. What a project and the site must answer
 * comes from its services' settings and questions. Shared by recording one
 * and editing it.
 */
abstract class InquiryDetailsRequest extends FormRequest
{
    public const array SIZE_UNITS = ['cm', 'm', 'mm', 'in', 'ft'];

    public const array THICKNESS_UNITS = ['mm', 'cm', 'in'];

    /** The columns of a stone row that hold each stone question's answer. */
    private const array STONE_ANSWERS = [
        DetailField::QUANTITY => ['quantity'],
        DetailField::SLAB_SIZE => ['width', 'length', 'size_unit'],
        DetailField::THICKNESS => ['thickness', 'thickness_unit'],
        DetailField::EDGE_PROFILE => ['edge_profile_id'],
        DetailField::FINISH => ['finish_id'],
    ];

    /** @var Collection<int, Service>|null */
    private ?Collection $services = null;

    /** @var array<int, StoneType|null> The stone type of each stone asked about, by product id. */
    private array $typeOfProduct = [];

    /** @var array<string, SupportCollection<int, int>> The "advise me" finishes and edges, read once. */
    private array $advisory = [];

    /** @var Collection<int, InquiryProject>|null */
    private ?Collection $saved = null;

    /** The inquiry being edited, if there is one. */
    protected function inquiry(): ?Inquiry
    {
        return null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $target = $this->inquiry()?->target_date?->format('Y-m-d');
        $today = LocalTime::now();
        $earliest = $today->addDays($this->leadDays())->format('Y-m-d');
        // A service the inquiry already asks for stays, even once it is hidden or archived.
        $held = $this->saved()->flatMap(fn (InquiryProject $project): array => [$project->service_id, $project->application_id])->filter()->values();
        $isOffered = fn (Builder $query) => $query->where(fn (Builder $live) => $live->where('is_active', true)->whereNull('archived_at'))->orWhereIn('id', $held);

        return [
            'property_type' => ['nullable', Rule::enum(PropertyType::class)],
            'delivery_method' => ['nullable', Rule::enum(DeliveryMethod::class)],
            // A date already on the inquiry can stay, even once it has passed.
            'target_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->addYears(Inquiry::TARGET_YEARS_AHEAD)->format('Y-m-d'), ...($target !== null && $this->input('target_date') === $target ? [] : ["after_or_equal:{$earliest}"])],

            'address' => ['nullable', 'array:barangay_code,postal_code,house_number,street,landmark,latitude,longitude,contact_name,contact_phone'],
            'address.barangay_code' => ['nullable', Rule::exists('ph_barangays', 'code')],
            'address.postal_code' => ['nullable', 'digits:4'],
            'address.house_number' => ['nullable', 'string', 'max:100'],
            'address.street' => ['nullable', 'string', 'max:150'],
            'address.landmark' => ['nullable', 'string', 'max:255'],
            'address.latitude' => ['nullable', 'numeric', 'between:4,22'],
            'address.longitude' => ['nullable', 'numeric', 'between:116,127'],
            'address.contact_name' => ['nullable', 'string', 'max:255'],
            'address.contact_phone' => ['nullable', 'string', 'max:20'],

            'projects' => ['required', 'array', 'min:1', 'max:'.Inquiry::MAX_PROJECTS],
            'projects.*.name' => ['required', 'string', 'max:100'],
            'projects.*.service_id' => ['required', 'integer', Rule::exists('services', 'id')->where($isOffered)->where('is_application', false)],
            'projects.*.application_id' => ['nullable', 'integer', Rule::exists('services', 'id')->where($isOffered)->where('is_application', true)],
            'projects.*.wants_stone_advice' => ['boolean'],
            'projects.*.notes' => ['nullable', 'string', 'max:1000'],
            'projects.*.brand_no_preference' => ['boolean'],
            'projects.*.brand_ids' => ['array'],
            'projects.*.brand_ids.*' => ['integer', 'distinct', Rule::exists('brands', 'id')],
            'projects.*.items' => ['array', 'max:'.Inquiry::MAX_STONE_ROWS],
            'projects.*.items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'projects.*.items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'projects.*.items.*.width' => ['nullable', 'numeric', 'gt:0', 'max:999999.99'],
            'projects.*.items.*.length' => ['nullable', 'numeric', 'gt:0', 'max:999999.99'],
            'projects.*.items.*.size_unit' => ['nullable', Rule::in(self::SIZE_UNITS)],
            'projects.*.items.*.thickness' => ['nullable', 'numeric', 'gt:0', 'max:9999.99'],
            'projects.*.items.*.thickness_unit' => ['nullable', Rule::in(self::THICKNESS_UNITS)],
            'projects.*.items.*.edge_profile_id' => ['nullable', 'integer'],
            'projects.*.items.*.finish_id' => ['nullable', 'integer'],
            'projects.*.items.*.is_backlit' => ['nullable', 'boolean'],
            // Keyed by the question's id.
            'projects.*.answers' => ['array'],
            'projects.*.answers.*.option_id' => ['nullable', 'integer'],
            'projects.*.answers.*.value' => ['nullable', 'string', 'max:255'],
            'projects.*.files' => ['array', 'max:'.PrivateFiles::maxFiles()],
            'projects.*.files.*' => PrivateFiles::rules(),
            // How many files were sent, since PHP drops those past its limit without a word.
            'projects.*.new_files' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'target_date.required' => 'Enter when they need it.',
            'target_date.after_or_equal' => 'Pick :date or later, to give each service its lead time.',
            'target_date.before_or_equal' => 'Pick a date within '.Inquiry::TARGET_YEARS_AHEAD.' years.',
        ];
    }

    /**
     * What a project and the site need depends on the services.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $projects = $this->input('projects');

            if (! is_array($projects) || $validator->errors()->has('projects.*.service_id')) {
                return;
            }

            $this->checkSite($validator);

            $this->checkFilesArrived($validator, $projects);

            $products = Product::query()->with(['stone', 'variants.size', 'variants.thickness'])
                ->whereIn('id', collect($projects)->flatMap(fn (mixed $project): array => array_column((array) ($project['items'] ?? []), 'product_id'))->filter(fn (mixed $id): bool => is_numeric($id)))
                ->get()->keyBy('id');
            $shown = Product::query()->shown()->whereKey($products->modelKeys())->pluck('id');
            $stoneTypes = StoneType::query()->with(['finishes', 'edgeProfiles'])->get()->keyBy('id');

            foreach (array_values($projects) as $index => $project) {
                $this->checkProject($validator, $index, (array) $project, $products, $shown, $stoneTypes);
            }
        }];
    }

    /**
     * The details as the service saves them. A question the service does not
     * ask, and a site question no project asks, is left empty, so an answer
     * left over from another service is not saved. What the inquiry already
     * answered to a question its own service has stopped asking stays.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $data = $this->validated();
        $services = $this->services();

        foreach ($data['projects'] as &$project) {
            $service = $services->get((int) $project['service_id']);
            $application = $this->applicationOf($project);
            $saved = $this->savedProject($project);
            $project['application_id'] = $application?->id;
            $stoneQuestions = $this->questionsOf($service, QuestionScope::Stone)->keyBy('slug');
            $asked = $this->questionsOf($application ?? $service, QuestionScope::Project);

            if (! $service->requires_stones) {
                $project['items'] = [];
                $project['wants_stone_advice'] = false;
            }

            foreach ($project['items'] ?? [] as $position => &$item) {
                $item['position'] = $position;
                $item['quantity'] = $stoneQuestions->has(DetailField::QUANTITY) ? ($item['quantity'] ?? null) : null;
                $asksSize = $stoneQuestions->has(DetailField::SLAB_SIZE) && filled($item['width'] ?? null) && filled($item['length'] ?? null);
                $item['width'] = $asksSize ? $item['width'] : null;
                $item['length'] = $asksSize ? $item['length'] : null;
                $item['size_unit'] = $asksSize ? ($item['size_unit'] ?? 'cm') : null;
                $asksThickness = $stoneQuestions->has(DetailField::THICKNESS) && filled($item['thickness'] ?? null);
                $item['thickness'] = $asksThickness ? $item['thickness'] : null;
                $item['thickness_unit'] = $asksThickness ? ($item['thickness_unit'] ?? 'mm') : null;
                $item['edge_profile_id'] = $stoneQuestions->has(DetailField::EDGE_PROFILE) ? ($item['edge_profile_id'] ?? null) : null;
                $item['finish_id'] = $stoneQuestions->has(DetailField::FINISH) ? ($item['finish_id'] ?? null) : null;
                $kept = $saved?->items->first(fn (InquiryItem $one): bool => $one->id === (int) ($item['id'] ?? 0) && $one->product_id === (int) $item['product_id']);
                $item['is_backlit'] = $this->asksBacklit($service, $application, $item) ? (bool) ($item['is_backlit'] ?? false) : $kept?->is_backlit;

                foreach (self::STONE_ANSWERS as $slug => $fields) {
                    foreach ($stoneQuestions->has($slug) ? [] : $fields as $field) {
                        $item[$field] = $kept?->getAttribute($field);
                    }
                }
            }
            unset($item);

            $answers = $project['answers'] ?? [];
            $project['answers'] = [];

            // Kept in the order the service asks them.
            foreach ($asked as $question) {
                if (isset($answers[$question->id])) {
                    $project['answers'][$question->id] = $answers[$question->id];
                }
            }

            foreach ($saved?->answers->whereNotIn('detail_field_id', $asked->modelKeys()) ?? [] as $answer) {
                $project['answers'][$answer->detail_field_id] = $answer->only(['option_id', 'value']);
            }

            $project['brand_ids'] = filter_var($project['brand_no_preference'] ?? false, FILTER_VALIDATE_BOOLEAN) ? [] : ($project['brand_ids'] ?? []);
        }
        unset($project);

        $projectServices = $this->projectServices();
        $asksMethod = $projectServices->contains(fn (Service $service): bool => ! $service->isInstalled());
        $data['delivery_method'] = $asksMethod ? ($data['delivery_method'] ?? null) : null;
        $data['property_type'] = $projectServices->contains('asks_property_type', true) ? ($data['property_type'] ?? null) : null;
        $data['address'] = $this->needsAddress() ? ($data['address'] ?? null) : null;

        return $data;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'address.barangay_code' => 'barangay',
            'address.street' => 'street',
            'address.postal_code' => 'postal code',
            'projects.*.name' => 'project name',
            'projects.*.service_id' => 'service',
            'projects.*.items.*.product_id' => 'stone',
            'projects.*.items.*.quantity' => 'number of pieces',
            'projects.*.items.*.width' => 'width',
            'projects.*.items.*.length' => 'length',
            'projects.*.items.*.thickness' => 'thickness',
            'projects.*.files.*' => 'file',
        ];
    }

    /** Residential or commercial, the date, how they get it, and the address, as the projects' services ask them. */
    private function checkSite(Validator $validator): void
    {
        $services = $this->projectServices();

        if ($services->contains('asks_property_type', true) && blank($this->input('property_type'))) {
            $validator->errors()->add('property_type', 'Pick residential or commercial.');
        }

        if ($services->contains(fn (Service $service): bool => ! $service->isInstalled()) && blank($this->input('delivery_method'))) {
            $validator->errors()->add('delivery_method', 'Pick delivery or pickup.');
        }

        if ($this->needsAddress()) {
            foreach (['barangay_code' => 'Pick the barangay.', 'street' => 'Enter the street.'] as $field => $message) {
                if (blank($this->input("address.{$field}"))) {
                    $validator->errors()->add("address.{$field}", $message);
                }
            }
        }
    }

    /**
     * PHP keeps only so many files of one request and drops the rest without
     * an error, so what arrived is counted against what was sent.
     *
     * @param  array<int|string, mixed>  $projects
     */
    private function checkFilesArrived(Validator $validator, array $projects): void
    {
        foreach ($projects as $index => $project) {
            if (count((array) $this->file("projects.{$index}.files")) < (int) (((array) $project)['new_files'] ?? 0)) {
                $validator->errors()->add("projects.{$index}.files", 'Only '.PrivateFiles::mostAtOnce().' new files can be saved at once. Take some off, save, then add the rest.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $project
     * @param  Collection<int, Product>  $products
     * @param  SupportCollection<int, int>  $shown  Those that can still be picked.
     * @param  Collection<int, StoneType>  $stoneTypes
     */
    private function checkProject(Validator $validator, int $index, array $project, Collection $products, SupportCollection $shown, Collection $stoneTypes): void
    {
        $key = "projects.{$index}";
        $service = $this->services()->get((int) ($project['service_id'] ?? 0));

        if ($service === null) {
            return;
        }

        $application = $this->applicationOf($project);

        if ($service->has_applications && $application === null) {
            $validator->errors()->add("{$key}.application_id", 'Pick the application.');
        }

        $noPreference = filter_var($project['brand_no_preference'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $brands = array_map('intval', (array) ($project['brand_ids'] ?? []));

        if (! $noPreference && $brands === []) {
            $validator->errors()->add("{$key}.brand_ids", 'Pick at least one brand, or No preference.');
        }

        $items = (array) ($project['items'] ?? []);
        $wantsAdvice = filter_var($project['wants_stone_advice'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $this->checkAnswers($validator, $key, $application ?? $service, (array) ($project['answers'] ?? []), $this->savedProject($project));

        if (! $service->requires_stones) {
            return;
        }

        if ($items === [] && ! $wantsAdvice) {
            $validator->errors()->add("{$key}.items", 'Add a stone, or ask Regray to recommend one.');
        }

        // An application is made from its own stone types, where it lists any.
        $madeFrom = $application !== null && $application->stoneTypes->isNotEmpty() ? $application : $service;
        $stoneQuestions = $this->questionsOf($service, QuestionScope::Stone)->keyBy('slug');
        $held = $this->heldProducts();
        $rows = [];

        foreach (array_values($items) as $row => $item) {
            $itemKey = "{$key}.items.{$row}";
            $product = $products->get((int) ($item['product_id'] ?? 0));

            if ($product === null) {
                continue;
            }

            $type = $stoneTypes->get((int) $product->stone?->stone_type_id);

            if (! in_array($product->id, $held, true)) {
                if ($product->type !== ProductType::Stone || ! $shown->contains($product->id) || $type === null) {
                    $validator->errors()->add("{$itemKey}.product_id", 'That stone is no longer available.');

                    continue;
                }

                if (! $madeFrom->stoneTypes->contains($type)) {
                    $validator->errors()->add("{$itemKey}.product_id", 'That stone is not offered for this service.');
                } elseif (! $noPreference && ! in_array($product->brand_id, $brands, true)) {
                    $validator->errors()->add("{$itemKey}.product_id", 'That stone is not from the brands picked.');
                }
            }

            $this->typeOfProduct[$product->id] = $type;
            $this->checkStoneRow($validator, $itemKey, $item, $product, $type, $stoneQuestions, $this->asksBacklit($service, $application, $item, $type));

            $same = implode('|', [$product->id, ...array_map(fn (string $field): string => (string) ($item[$field] ?? ''), ['finish_id', 'edge_profile_id', 'width', 'length', 'size_unit', 'thickness', 'thickness_unit', 'is_backlit'])]);

            if (in_array($same, $rows, true)) {
                $validator->errors()->add("{$itemKey}.product_id", 'This stone is already added the same way. Change its finish, edge or size.');
            }

            $rows[] = $same;
        }
    }

    /**
     * The stone-row questions the service asks, each from what the stone
     * comes in.
     *
     * @param  array<string, mixed>  $item
     * @param  Collection<string, DetailField>  $asked
     */
    private function checkStoneRow(Validator $validator, string $key, array $item, Product $product, ?StoneType $type, Collection $asked, bool $asksBacklit): void
    {
        $required = fn (string $slug): bool => (bool) $asked->get($slug)?->getRelationValue('pivot')->is_required;

        if ($required(DetailField::QUANTITY) && blank($item['quantity'] ?? null)) {
            $validator->errors()->add("{$key}.quantity", 'Enter how many pieces.');
        }

        if ($asked->has(DetailField::SLAB_SIZE)) {
            $given = filled($item['width'] ?? null) || filled($item['length'] ?? null);

            if (($required(DetailField::SLAB_SIZE) || $given) && (blank($item['width'] ?? null) || blank($item['length'] ?? null) || blank($item['size_unit'] ?? null))) {
                $validator->errors()->add("{$key}.width", 'Pick a slab size, or enter the width, length and unit.');
            }
        }

        if ($asked->has(DetailField::THICKNESS)) {
            $thicknesses = $product->variants->map(fn (ProductVariant $variant): ?string => $variant->thickness === null ? null : $this->measure($variant->thickness->value, $variant->thickness->unit))->filter()->unique();
            $given = filled($item['thickness'] ?? null);

            // A stone sold in no set thickness is left to Regray to advise.
            if ($given && ! $thicknesses->contains($this->measure($item['thickness'], $item['thickness_unit'] ?? ''))) {
                $validator->errors()->add("{$key}.thickness", 'Pick one of the thicknesses this stone comes in.');
            } elseif (! $given && $required(DetailField::THICKNESS) && $thicknesses->isNotEmpty()) {
                $validator->errors()->add("{$key}.thickness", 'Pick the thickness.');
            }
        }

        foreach ([DetailField::EDGE_PROFILE => ['edge_profile_id', 'edgeProfiles', 'Pick the edge profile.'], DetailField::FINISH => ['finish_id', 'finishes', 'Pick the finish.']] as $slug => [$field, $relation, $message]) {
            if (! $asked->has($slug)) {
                continue;
            }

            $id = (int) ($item[$field] ?? 0);

            if ($id === 0) {
                if ($required($slug)) {
                    $validator->errors()->add("{$key}.{$field}", $message);
                }
            } elseif (! $this->offeredFor($relation, $type)->contains($id)) {
                $validator->errors()->add("{$key}.{$field}", 'Pick one this stone comes in.');
            }
        }

        if ($asksBacklit && ! in_array((string) ($item['is_backlit'] ?? ''), ['0', '1', 'true', 'false'], true)) {
            $validator->errors()->add("{$key}.is_backlit", 'Say whether it is backlit.');
        }
    }

    /**
     * The project questions the service (or its application) asks. A choice
     * the inquiry already picked stays, even one no longer offered.
     *
     * @param  array<int|string, mixed>  $answers
     */
    private function checkAnswers(Validator $validator, string $key, Service $asker, array $answers, ?InquiryProject $saved): void
    {
        $questions = $this->questionsOf($asker, QuestionScope::Project);
        $shape = $questions->firstWhere('slug', DetailField::TABLE_SHAPE);
        $optionOf = function (DetailField $question) use ($asker, $answers, $saved): ?DetailFieldOption {
            $id = (int) ($answers[$question->id]['option_id'] ?? 0);

            return $question->options->first(fn (DetailFieldOption $option): bool => $option->id === $id && $option->choice->isOfferedFor($asker->id))
                ?? $saved?->answers->first(fn (InquiryAnswer $answer): bool => $answer->detail_field_id === $question->id && $answer->option_id === $id)?->option;
        };
        $shapeOption = $shape === null ? null : $optionOf($shape);

        foreach ($questions as $question) {
            $answer = (array) ($answers[$question->id] ?? []);
            $value = trim((string) ($answer['value'] ?? ''));
            $field = "{$key}.answers.{$question->id}";
            $isChoice = $question->answer_type === AnswerType::Choice;
            $option = $isChoice ? $optionOf($question) : null;
            $answered = $isChoice ? filled($answer['option_id'] ?? null) : $value !== '';

            if (! $answered) {
                if ($question->getRelationValue('pivot')->is_required) {
                    $validator->errors()->add($field, $isChoice || $question->answer_type === AnswerType::Boolean ? 'Pick one.' : 'Answer this question.');
                }

                continue;
            }

            $suggested = $question->suggestions->pluck('value')->contains($value);
            $problem = match (true) {
                $isChoice && $option === null => 'Pick one of the choices listed.',
                $isChoice => $option->choice->kind === ChoiceKind::Custom && $value === '' ? 'Describe what they have in mind.' : null,
                $question->answer_type === AnswerType::Boolean => in_array($value, ['0', '1'], true) ? null : 'Pick yes or no.',
                ! $question->allows_custom && ! $suggested => 'Pick one of the answers listed.',
                $question->answer_type === AnswerType::Number => is_numeric($value) && $value > 0 && $value <= 9999999999.99 ? null : 'Enter a number greater than 0.',
                $question->slug === DetailField::SIZE && ! $suggested => $this->sizeProblem($shapeOption?->choice->size_kind, $value),
                default => null,
            };

            if ($problem !== null) {
                $validator->errors()->add($field, $problem);
            }
        }
    }

    /** Why a table's size does not fit how its shape is measured, or null. */
    private function sizeProblem(?SizeKind $kind, string $value): ?string
    {
        $number = '\d+(\.\d{1,2})?';
        $units = implode('|', self::SIZE_UNITS);

        return match ($kind) {
            SizeKind::Diameter => preg_match("/^Ø\\s*{$number}\\s*({$units})$/iu", $value) === 1 ? null : 'Enter the diameter and a unit, like Ø 120 cm.',
            SizeKind::WidthLength => preg_match("/^{$number}\\s*x\\s*{$number}\\s*({$units})$/i", $value) === 1 ? null : 'Enter the size as width x length and a unit, like 120 x 80 cm.',
            null => null,
        };
    }

    /**
     * Whether the row asks Backlit?: its service (and application) offers it
     * and its stone's type can be.
     *
     * @param  array<string, mixed>  $item
     */
    private function asksBacklit(Service $service, ?Service $application, array $item, ?StoneType $type = null): bool
    {
        $productId = (int) ($item['product_id'] ?? 0);

        if ($type === null && ! array_key_exists($productId, $this->typeOfProduct)) {
            $this->typeOfProduct[$productId] = StoneType::query()->whereHas('stones', fn ($stone) => $stone->where('product_id', $productId))->first();
        }

        $type ??= $this->typeOfProduct[$productId];

        return $service->offers_backlit && ($application === null || $application->offers_backlit) && (bool) $type?->is_backlit;
    }

    /**
     * The finishes or edge profiles a stone row may pick: its type's, and the
     * "advise me" ones, and what the inquiry already has on that type.
     *
     * @return SupportCollection<int, int>
     */
    private function offeredFor(string $relation, ?StoneType $type): SupportCollection
    {
        $model = $relation === 'finishes' ? Finish::class : EdgeProfile::class;

        $this->advisory[$relation] ??= $model::query()->where('is_active', true)->where('is_advisory', true)->pluck('id');

        $own = $relation === 'finishes' ? $type?->finishes : $type?->edgeProfiles;

        $held = $this->saved()->flatMap(fn (InquiryProject $project) => $project->items)
            ->filter(fn (InquiryItem $item): bool => $item->product->stone?->stone_type_id === $type?->id)
            ->pluck($relation === 'finishes' ? 'finish_id' : 'edge_profile_id')->filter();

        return $this->advisory[$relation]->merge($own?->where('is_active', true)->modelKeys() ?? [])->merge($held);
    }

    /** "20 mm", to compare a thickness however it was typed. */
    private function measure(mixed $value, string $unit): string
    {
        return is_numeric($value) ? Measurement::number($value).' '.$unit : '';
    }

    /**
     * The questions a service asks of one scope, in its order.
     *
     * @return Collection<int, DetailField>
     */
    private function questionsOf(Service $service, QuestionScope $scope): Collection
    {
        return $service->questions->filter(fn (DetailField $question): bool => $question->scope === $scope)->values();
    }

    /** @param  array<string, mixed>  $project */
    private function applicationOf(array $project): ?Service
    {
        $service = $this->services()->get((int) ($project['service_id'] ?? 0));
        $application = $this->services()->get((int) ($project['application_id'] ?? 0));

        return $service?->has_applications && $application?->is_application && $application->service_type_id === $service->service_type_id ? $application : null;
    }

    /** @return SupportCollection<int, Service> */
    private function projectServices(): SupportCollection
    {
        return collect((array) $this->input('projects'))
            ->map(fn (mixed $project): ?Service => $this->services()->get((int) (((array) $project)['service_id'] ?? 0)))
            ->filter()
            ->values();
    }

    /** Whether a project is installed at the site, or the rest is delivered to it. */
    private function needsAddress(): bool
    {
        $services = $this->projectServices();

        return $services->contains(fn (Service $service): bool => $service->isInstalled())
            || ($services->contains(fn (Service $service): bool => ! $service->isInstalled()) && $this->input('delivery_method') === DeliveryMethod::Delivery->value);
    }

    /** The longest lead time of the projects' services and applications. */
    private function leadDays(): int
    {
        return (int) collect((array) $this->input('projects'))
            ->flatMap(fn (mixed $project): array => [((array) $project)['service_id'] ?? 0, ((array) $project)['application_id'] ?? 0])
            ->map(fn (mixed $id): int => $this->services()->get((int) $id)->lead_days ?? 0)
            ->max();
    }

    /**
     * The stones the inquiry being edited already has, which stay even if they
     * are no longer offered.
     *
     * @return list<int>
     */
    private function heldProducts(): array
    {
        return array_values($this->saved()->flatMap(fn (InquiryProject $project) => $project->items->map(fn (InquiryItem $item): int => $item->product_id))->unique()->all());
    }

    /**
     * The project as it is saved, or null for a new one or when it asks for
     * another service or application now.
     *
     * @param  array<string, mixed>  $project
     */
    private function savedProject(array $project): ?InquiryProject
    {
        $saved = $this->saved()->get((int) ($project['id'] ?? 0));

        return $saved !== null && $saved->service_id === (int) ($project['service_id'] ?? 0) && (int) $saved->application_id === (int) ($project['application_id'] ?? 0) ? $saved : null;
    }

    /** @return Collection<int, InquiryProject> The projects of the inquiry being edited, by id. */
    private function saved(): Collection
    {
        return $this->saved ??= $this->inquiry()?->projects()->with(['items.product.stone', 'answers.option.choice'])->get()->keyBy('id') ?? new Collection;
    }

    /** @return Collection<int, Service> */
    private function services(): Collection
    {
        return $this->services ??= Service::query()->with(['stoneTypes', 'questions.options.choice.services', 'questions.suggestions'])->get()->keyBy('id');
    }
}
