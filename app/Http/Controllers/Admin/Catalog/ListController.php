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
        $search = trim($request->string('q')->toString());
        $status = $definition->hasSwitch && in_array($request->query('status'), ['active', 'inactive'], true) ? (string) $request->query('status') : null;
        $page = $definition->page($search, $status === null ? null : $status === 'active');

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
                'removes' => ! $definition->keepsArchived,
            ],
            'filters' => ['q' => $search, 'status' => $status],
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
        abort_unless($definition->hasSwitch, 404);
        $definition->find($id);
        $on = $request->boolean('on');
        $name = $definition->switch($id, $request->by(), $on);

        return self::done(Str::ucfirst($name).($on ? ' is on.' : ' is off.'));
    }

    public function archive(CatalogActionRequest $request, string $list, int $id): RedirectResponse
    {
        $definition = CatalogList::from($list)->definition();
        $definition->find($id);
        $name = $definition->archive($id, $request->by());

        return self::done(Str::ucfirst($name).($definition->keepsArchived ? ' archived.' : ' removed.'));
    }
}
