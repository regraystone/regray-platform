<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Catalog\CatalogList;
use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Http\Requests\Admin\Catalog\ListItemRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The simple lists of the catalog, such as Stone types or Choices, on one
 * page: the list's items in its order, and their saves.
 */
class ListController extends CatalogController
{
    public function index(Request $request, string $list): Response
    {
        $catalogList = CatalogList::from($list);
        $definition = $catalogList->definition();
        $words = $definition->words();
        $statuses = [
            ...($definition->hasSwitch && $definition->canSwitchOff
                ? [['value' => 'active', 'label' => $words['on']], ['value' => 'inactive', 'label' => $words['off']]]
                : [['value' => 'used', 'label' => 'In use']]),
            ['value' => 'archived', 'label' => 'Archived'],
        ];
        $search = trim($request->string('q')->toString());
        $status = in_array($request->query('status'), array_column($statuses, 'value'), true) ? (string) $request->query('status') : null;
        $pick = fn (string $key, array $options): ?string => in_array($request->query($key), array_column($options, 'value'), true) && $request->query($key) !== '' ? (string) $request->query($key) : null;
        $filters = ['status' => $status, 'sort' => $pick('sort', $definition->sorts())];

        foreach ($definition->filters() as $filter) {
            $filters[$filter['key']] = $pick($filter['key'], $filter['options']);
        }

        $page = $definition->page($search, $filters);

        return Inertia::render('admin/catalog/list', [
            'list' => [
                'key' => $catalogList->value,
                'section' => $catalogList->section(),
                'title' => $definition->title(),
                'singular' => $definition->singular(),
                'subtitle' => $definition->subtitle(),
                'columns' => $definition->columns(),
                'fields' => $definition->fields(),
                'has_switch' => $definition->hasSwitch,
                'can_switch_off' => $definition->canSwitchOff,
                'is_wide' => $definition->isWide,
                'has_image' => $definition->imageColumn !== null,
                'words' => $words,
                'statuses' => $statuses,
                'sorts' => $definition->sorts(),
                'filters' => $definition->filters(),
                'restore_text' => $definition->restoreText(),
            ],
            'filters' => ['q' => $search, ...$filters],
            'paging' => $page['paging'],
            'rows' => $page['rows'],
        ]);
    }

    public function store(ListItemRequest $request, string $list): RedirectResponse
    {
        $name = $request->list()->create($request->by(), $request->validated(), $request->upload('image'));

        return self::done(Str::ucfirst($name).' added.');
    }

    public function update(ListItemRequest $request, string $list, int $id): RedirectResponse
    {
        $name = $request->list()->update($id, $request->by(), $request->validated(), $request->upload('image'));

        return self::done(Str::ucfirst($name).' saved.');
    }

    public function switch(CatalogActionRequest $request, string $list, int $id): RedirectResponse
    {
        $definition = CatalogList::from($list)->definition();
        $on = $request->boolean('on');
        abort_unless($definition->hasSwitch && ($on || $definition->canSwitchOff), 404);
        $definition->find($id);
        $name = $definition->switch($id, $request->by(), $on);

        return self::done(Str::ucfirst($name).' is '.Str::lower($definition->words()[$on ? 'on' : 'off']).'.');
    }

    public function archive(CatalogActionRequest $request, string $list, int $id): RedirectResponse
    {
        $definition = CatalogList::from($list)->definition();
        $definition->find($id);
        $name = $definition->archive($id, $request->by());

        return self::done(Str::ucfirst($name).' archived.');
    }
}
