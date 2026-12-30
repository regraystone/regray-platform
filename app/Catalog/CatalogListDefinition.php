<?php

namespace App\Catalog;

use App\Exceptions\ActionBlocked;
use App\Models\User;
use App\Queries\ArchivedBy;
use App\Services\Catalog\CatalogAudit;
use App\Services\Catalog\CatalogFiles;
use App\Support\LocalTime;
use App\Support\Paging;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * One of the simple lists of the catalog (CatalogList), as its page shows it:
 * the columns of its table, the fields of its window, its rules, whether an
 * item may be archived, and its saves. Each save is one transaction with its
 * audit log entry, the same way for every list. The page and its saves reach
 * an item by its id, so any list is used alike.
 *
 * A field is `{name, label, type, width?, required?, hint?, max?, options?, showWhen?, locked?, default?}`.
 * Its type is text, textarea, number, select, multiselect (tick boxes),
 * check (one tick box), image or suggestions (an answer with a note, one per
 * row). Its width is half or third of the window, or all of it.
 * `showWhen: {field, in}` shows it only while another field has one of those
 * values. A field an item cannot change is in its row's `fixed`, and a
 * `locked` one is never changed in the window.
 *
 * @template TModel of Model
 */
abstract class CatalogListDefinition
{
    /** Whether its items have a switch (`is_active`). */
    public bool $hasSwitch = true;

    /** Whether they can be switched off here. One that is off can always be switched on. */
    public bool $canSwitchOff = true;

    /** Whether it is on the inquiry form, where on and off are visible and hidden. */
    public bool $isOnForm = false;

    /** Whether its window has room for three lists beside each other. */
    public bool $isWide = false;

    /** The count that "Most used" sorts by, or null when the page does not sort by it. */
    protected ?string $usedColumn = null;

    /** Whether its items have a display order (`sort_order`). */
    public bool $hasOrder = false;

    /** The column its slug is kept in, made from the name when it is added. */
    public ?string $slugColumn = null;

    /** What joins the words of its slug. */
    public string $slugSeparator = '-';

    /** The column of its picture, or null when it has none. */
    public ?string $imageColumn = null;

    /** The folder its pictures go in on the public disk. */
    public string $folder = 'catalog';

    /** Whether `live()` gives the archived items instead, for the page's Archived filter. */
    private bool $listsArchived = false;

    public function __construct(
        private readonly CatalogAudit $audit,
        private readonly CatalogFiles $files,
    ) {}

    /** The page's title, "Stone types". */
    abstract public function title(): string;

    /** One item, in a sentence: "stone type". */
    abstract public function singular(): string;

    /** What the page says the list is for. */
    abstract public function subtitle(): string;

    /** @return class-string<TModel> */
    abstract public function model(): string;

    /** @return list<string> The columns after the first, the item's name. */
    abstract public function columns(): array;

    /** @return list<array<string, mixed>> */
    abstract public function fields(): array;

    /** @return array<string, string> */
    public function messages(): array
    {
        return [];
    }

    /** @return list<array{value: string, label: string}> The orders beside its own one, which is first. */
    public function sorts(): array
    {
        return match (true) {
            $this->hasOrder => [['value' => '', 'label' => 'Shown order'], ['value' => 'name', 'label' => 'Name']],
            $this->usedColumn !== null => [['value' => '', 'label' => 'Name'], ['value' => 'used', 'label' => 'Most used']],
            default => [],
        };
    }

    /** @return list<array{key: string, label: string, all: string, options: list<array{value: string, label: string}>}> Its filters beside the status. */
    public function filters(): array
    {
        return [];
    }

    /** @return array<string, string> What the page calls its states and actions. */
    public function words(): array
    {
        return $this->isOnForm
            ? ['all' => 'All statuses', 'on' => 'Visible', 'off' => 'Hidden', 'switch_on' => 'Show on the form', 'switch_off' => 'Hide from the form', 'ask_off' => 'Hide', 'archive' => "Archive {$this->singular()}"]
            : ['all' => 'All', 'on' => 'On', 'off' => 'Off', 'switch_on' => 'Switch on', 'switch_off' => 'Switch off', 'ask_off' => 'Switch off', 'archive' => 'Archive'];
    }

    /** What the window that restores an item says. */
    public function restoreText(): string
    {
        return 'It returns to this page, switched off. Switch it on when it is ready.';
    }

    /**
     * A page of its items, searched, filtered and sorted, or the archived ones.
     *
     * @param  array<string, string|null>  $filters  Its status (active, inactive, used or archived), sort and own filters.
     * @return array{paging: array{page: int, last: int, from: int|null, to: int|null, total: int}, rows: list<array<string, mixed>>}
     */
    public function page(string $search, array $filters): array
    {
        $status = $filters['status'] ?? null;
        $sort = $filters['sort'] ?? null;
        $this->listsArchived = $status === 'archived';
        $query = $this->query($search);
        $this->listsArchived = false;
        $this->filter($query, $filters);
        $rows = Paging::of($query->when($status === 'active' || $status === 'inactive', fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->when($sort === 'name', fn (Builder $query) => $query->reorder('name'))
            ->when($sort === 'used' && $this->usedColumn !== null, fn (Builder $query) => $query->reorder((string) $this->usedColumn, 'desc')->orderBy('id')));
        $archivedBy = ArchivedBy::names($this->model(), $rows->getCollection()->toBase());

        return ['paging' => Paging::present($rows), 'rows' => array_values($rows->getCollection()
            ->map(fn (Model $item): array => $this->present($item, $archivedBy->get((int) $item->getKey())))->all())];
    }

    /**
     * The rules of the drawer, for the item with this id or a new one.
     *
     * @return array<string, mixed>
     */
    public function rulesFor(?int $id): array
    {
        return $this->rules($id === null ? null : $this->find($id));
    }

    /** The checks the rules cannot make alone. */
    public function checkFor(Validator $validator, ?int $id): void
    {
        $this->after($validator, $id === null ? null : $this->find($id));
    }

    /**
     * Adds an item, and gives back its name.
     *
     * @param  array<string, mixed>  $data  The drawer's checked values.
     */
    public function create(User $by, array $data, ?UploadedFile $image): string
    {
        return DB::transaction(function () use ($by, $data, $image): string {
            $class = $this->model();
            $item = new $class;
            $this->fill($item, $data);

            if ($this->slugColumn !== null) {
                $item->setAttribute($this->slugColumn, CatalogNames::freeSlug($class, $this->name($item), separator: $this->slugSeparator));
            }

            $this->picture($item, $by, $data, $image);
            $item->save();
            $this->sync($item, $data);
            $this->audit->created($by, $item, ['name' => $this->name($item), ...$this->snapshot($item)]);

            return $this->name($item);
        });
    }

    /**
     * Changes an item, and gives back its name.
     *
     * @param  array<string, mixed>  $data  The drawer's checked values.
     */
    public function update(int $id, User $by, array $data, ?UploadedFile $image): string
    {
        return DB::transaction(function () use ($id, $by, $data, $image): string {
            $item = $this->lock($id);
            $before = $this->snapshot($item);
            $this->fill($item, $data);
            $this->picture($item, $by, $data, $image);
            $item->save();
            $this->sync($item, $data);
            $this->audit->updated($by, $item, $before, $this->snapshot($item->refresh()));

            return $this->name($item);
        });
    }

    /** Switches an item on or off, and gives back its name. */
    public function switch(int $id, User $by, bool $on): string
    {
        return DB::transaction(function () use ($id, $by, $on): string {
            $item = $this->lock($id);

            if ((bool) $item->getAttribute('is_active') !== $on) {
                $item->setAttribute('is_active', $on);
                $item->save();
                $this->audit->switched($by, $item, $on, $this->name($item));
            }

            return $this->name($item);
        });
    }

    /**
     * Archives an item nothing uses, and gives back its name. One in use is
     * refused, and should be switched off instead.
     */
    public function archive(int $id, User $by): string
    {
        return DB::transaction(function () use ($id, $by): string {
            $item = $this->lock($id);
            $name = $this->name($item);
            $busy = $this->busy($this->query('')->findOrFail($id));

            if ($busy !== null) {
                throw new ActionBlocked($busy);
            }

            $this->audit->archived($by, $item, $name);
            $this->archiving($item);

            $item->setAttribute('archived_at', now());
            $item->save();

            return $name;
        });
    }

    /**
     * The item with this id, still on the page, or a 404.
     *
     * @return TModel
     */
    public function find(int $id): Model
    {
        return $this->live()->findOrFail($id);
    }

    /**
     * Its items still on the page, with everything their rows and `usage` read, in its order.
     *
     * @return Builder<TModel>
     */
    abstract protected function query(string $search): Builder;

    /**
     * @param  TModel|null  $item  Null while one is being added.
     * @return array<string, mixed>
     */
    abstract protected function rules(?Model $item): array;

    /**
     * Its name, as the page and its messages write it.
     *
     * @param  TModel  $item
     */
    abstract protected function name(Model $item): string;

    /**
     * Its row: the cells after the name, what its view shows under the status,
     * the window's values, its picture and the fields it cannot change.
     *
     * @param  TModel  $item
     * @return array{cells: list<string>, facts: list<array{string, string|null}>, values: array<string, mixed>, image?: string|null, fixed?: list<string>}
     */
    abstract protected function row(Model $item): array;

    /**
     * Its own columns from the drawer's checked values.
     *
     * @param  TModel  $item
     * @param  array<string, mixed>  $data
     */
    abstract protected function fill(Model $item, array $data): void;

    /**
     * Why it cannot be archived, such as "3 stone types use it", or null when nothing uses it.
     *
     * @param  TModel  $item  From `query`.
     */
    abstract protected function usage(Model $item): ?string;

    /**
     * What the audit log compares before and after a save.
     *
     * @param  TModel  $item
     * @return array<string, mixed>
     */
    abstract protected function snapshot(Model $item): array;

    /**
     * The rest of the drawer, once the item is saved, such as its lists.
     *
     * @param  TModel  $item
     * @param  array<string, mixed>  $data
     */
    protected function sync(Model $item, array $data): void {}

    /**
     * Narrows its page by its own filters, or to what is in use.
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string|null>  $filters
     */
    protected function filter(Builder $query, array $filters): void {}

    /**
     * What else changes when it is archived.
     *
     * @param  TModel  $item
     */
    protected function archiving(Model $item): void {}

    /**
     * The line under its name in its view.
     *
     * @param  TModel  $item
     */
    protected function about(Model $item): string
    {
        return $this->title();
    }

    /**
     * What archiving it does, in the window that asks.
     *
     * @param  TModel  $item
     */
    protected function archiveText(Model $item): string
    {
        return 'Nothing uses it. It leaves this list.';
    }

    /**
     * What switching it off does, in the window that asks.
     *
     * @param  TModel  $item
     */
    protected function offText(Model $item): string
    {
        return 'It cannot be picked any more. What already uses it keeps it.';
    }

    /**
     * The button of that window.
     *
     * @param  TModel  $item
     */
    protected function offButton(Model $item): string
    {
        return $this->words()['ask_off'];
    }

    /** "1 stone type uses it", or null when nothing does. */
    protected static function uses(int $count, string $what): ?string
    {
        return $count === 0 ? null : self::count($count, $what).($count === 1 ? ' uses it' : ' use it');
    }

    /**
     * A check the rules cannot make alone.
     *
     * @param  TModel|null  $item
     */
    protected function after(Validator $validator, ?Model $item): void {}

    /**
     * An item as its page shows it.
     *
     * @param  TModel  $item
     * @return array<string, mixed>
     */
    private function present(Model $item, ?string $archivedBy): array
    {
        $row = $this->row($item);

        return [
            'id' => (int) $item->getKey(),
            'name' => $this->name($item),
            'image' => $row['image'] ?? null,
            'cells' => $row['cells'],
            'active' => $this->hasSwitch ? (bool) $item->getAttribute('is_active') : null,
            'archived' => $item->getAttribute('archived_at') === null ? null : LocalTime::from($item->getAttribute('archived_at'))->format('M j, Y'),
            'archived_by' => $archivedBy,
            'about' => $this->about($item),
            'facts' => $row['facts'],
            'busy' => $this->busy($item),
            'archive_text' => $this->archiveText($item),
            'off_text' => $this->offText($item),
            'off_button' => $this->offButton($item),
            'values' => $row['values'],
            'fixed' => $row['fixed'] ?? [],
        ];
    }

    /**
     * Why the page does not archive it, or null when it can.
     *
     * @param  TModel  $item  From `query`.
     */
    private function busy(Model $item): ?string
    {
        $usage = $this->usage($item);

        return $usage === null ? null : Str::ucfirst($usage).', so it cannot be archived.'
            .($this->hasSwitch && $this->canSwitchOff && $item->getAttribute('is_active') ? ' Switch it off instead.' : '');
    }

    /**
     * The item again, held until the save ends, so two saves wait for each other.
     *
     * @return TModel
     */
    private function lock(int $id): Model
    {
        $item = $this->live()->lockForUpdate()->find($id);

        if ($item === null) {
            throw new ActionBlocked('This '.$this->singular().' is archived.');
        }

        return $item;
    }

    /**
     * A new picture, or none when it was taken off.
     *
     * @param  TModel  $item
     * @param  array<string, mixed>  $data
     */
    private function picture(Model $item, User $by, array $data, ?UploadedFile $image): void
    {
        if ($this->imageColumn === null) {
            return;
        }

        if ($image !== null) {
            $item->setAttribute($this->imageColumn, $this->files->store($image, $this->folder, $by)->id);
        } elseif ((bool) ($data['remove_image'] ?? false)) {
            $item->setAttribute($this->imageColumn, null);
        }
    }

    /**
     * The items still on the page.
     *
     * @return Builder<TModel>
     */
    public function live(): Builder
    {
        return $this->model()::query()->whereNull('archived_at', not: $this->listsArchived);
    }

    /** "1 stone", "12 stones". */
    protected static function count(int $count, string $one, string $many = ''): string
    {
        return $count.' '.($count === 1 ? $one : ($many ?: Str::plural($one)));
    }

    /**
     * A search for any of these columns, ignoring case.
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    protected static function search(Builder $query, string $search, array $columns = ['name']): Builder
    {
        if ($search === '') {
            return $query;
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        return $query->where(function (Builder $any) use ($columns, $like): void {
            foreach ($columns as $column) {
                $any->orWhere($column, 'ilike', $like);
            }
        });
    }

    /**
     * A rule that no other item, archived ones too, has this name, ignoring case.
     *
     * @param  TModel|null  $item
     * @param  literal-string  $column
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    protected function uniqueName(?Model $item, string $column = 'name'): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($item, $column): void {
            if (is_string($value) && CatalogNames::taken($this->model(), $value, $item?->getKey(), $column)) {
                $fail('Another '.$this->singular().' already has this name, maybe an archived one.');
            }
        };
    }

    /** @return array<string, mixed> The display order field. */
    protected static function orderField(): array
    {
        return ['name' => 'sort_order', 'label' => 'Display order', 'type' => 'number', 'width' => 'half'];
    }

    /** @return array<string, list<string>> The rules of the display order and the switch. */
    protected function displayRules(): array
    {
        return [
            ...($this->hasOrder ? ['sort_order' => ['nullable', 'integer', 'min:0', 'max:32000']] : []),
            ...($this->hasSwitch ? ['is_active' => ['sometimes', 'boolean']] : []),
        ];
    }

    /**
     * The display order and the switch. Left empty, a new item goes last and
     * one already listed keeps its place. A new one is on.
     *
     * @param  TModel  $item
     * @param  array<string, mixed>  $data
     */
    protected function fillDisplay(Model $item, array $data): void
    {
        if ($this->hasOrder) {
            $order = $data['sort_order'] ?? null;
            $item->setAttribute('sort_order', is_numeric($order)
                ? (int) $order
                : ($item->exists ? $item->getAttribute('sort_order') : (int) $this->model()::query()->max('sort_order') + 1));
        }

        if ($this->hasSwitch) {
            $item->setAttribute('is_active', (bool) ($data['is_active'] ?? ($item->exists ? $item->getAttribute('is_active') : true)));
        }
    }

    /**
     * Puts the picked items of a list in this order, such as a stone type's finishes.
     *
     * @param  list<int>  $ids
     */
    protected static function syncOrdered(string $pivot, string $ownKey, int $ownId, string $otherKey, array $ids): void
    {
        DB::table($pivot)->where($ownKey, $ownId)->delete();
        DB::table($pivot)->insert(array_map(fn (int $id, int $order): array => [$ownKey => $ownId, $otherKey => $id, 'sort_order' => $order], $ids, array_keys($ids)));
    }

    /**
     * The ids picked in a multiselect, as numbers.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    protected static function ids(array $data, string $key): array
    {
        $ids = $data[$key] ?? [];

        return is_array($ids) ? array_values(array_map(intval(...), array_filter($ids, is_numeric(...)))) : [];
    }

    /**
     * Text from the drawer, or null when it was left empty.
     *
     * @param  array<string, mixed>  $data
     */
    protected static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
