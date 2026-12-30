<?php

use App\Enums\Role;
use App\Http\Presenters\AuditPresenter;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\Finish;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Size;
use App\Models\StoneType;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // The pages are checked by their Inertia props, not their built scripts.
    $this->withoutVite();
    $this->admin = staff(Role::Administrator, 'Nina Valdez');
    $this->actingAs($this->admin);
});

test('only someone who manages the catalog opens and changes the lists', function () {
    $this->actingAs(staff(Role::Sales));

    $this->get(route('admin.catalog.list', 'finishes'))->assertForbidden();
    $this->post(route('admin.catalog.list.store', 'finishes'), ['name' => 'Honed', 'is_advisory' => false, 'is_active' => true])->assertForbidden();

    $this->actingAs(staff(Role::SupplyOperations));
    $this->get(route('admin.catalog.products'))->assertForbidden();

    expect(Finish::query()->count())->toBe(0);
});

test('every list opens for the Administrator', function (string $list) {
    $this->get(route('admin.catalog.list', $list))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/catalog/list')
        ->where('list.key', $list));
})->with(['stone-types', 'sizes', 'thicknesses', 'finishes', 'edge-profiles', 'furniture-types', 'applications', 'care-tips', 'service-types', 'questions', 'choices']);

test('a list shows 10 rows a page', function () {
    foreach (range(1, 12) as $number) {
        Application::create(['name' => sprintf('Use %02d', $number)]);
    }

    $this->get(route('admin.catalog.list', 'applications'))->assertInertia(fn (Assert $page) => $page
        ->has('rows', 10)
        ->where('paging', ['page' => 1, 'last' => 2, 'from' => 1, 'to' => 10, 'total' => 12])
        ->where('rows.0.name', 'Use 01'));

    $this->get(route('admin.catalog.list', ['applications', 'page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('rows', 2)
        ->where('paging.from', 11)
        ->where('rows.1.name', 'Use 12'));
});

test('an item is added with its audit entry, and names are unique ignoring case', function () {
    $this->post(route('admin.catalog.list.store', 'finishes'), ['name' => 'Polished', 'description' => 'Glossy.', 'is_advisory' => false, 'is_active' => true])
        ->assertRedirect()->assertSessionHasNoErrors();

    $finish = Finish::query()->sole();
    expect($finish->name)->toBe('Polished')->and($finish->is_active)->toBeTrue();

    $log = AuditLog::query()->where('event', 'catalog.created')->sole();
    expect($log->subject_id)->toBe($finish->id)
        ->and($log->user_id)->toBe($this->admin->id)
        ->and($log->values()->where('field', 'name')->value('new_value'))->toBe('Polished');

    $this->post(route('admin.catalog.list.store', 'finishes'), ['name' => 'POLISHED', 'is_advisory' => false, 'is_active' => true])
        ->assertSessionHasErrors('name');
    expect(Finish::query()->count())->toBe(1);
});

test('a slug is made from the name once and stays when the name changes', function () {
    $this->post(route('admin.catalog.list.store', 'stone-types'), [
        'name' => 'Onyx', 'description' => 'Translucent.', 'is_backlit' => true, 'is_active' => true,
    ])->assertSessionHasNoErrors();

    $type = StoneType::query()->sole();
    expect($type->slug)->toBe('onyx');

    $this->post(route('admin.catalog.list.update', ['stone-types', $type->id]), [
        'name' => 'Onyx Stone', 'description' => 'Translucent.', 'is_backlit' => true, 'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect($type->refresh())->name->toBe('Onyx Stone')->slug->toBe('onyx');

    $log = AuditLog::query()->where('event', 'catalog.updated')->sole();
    expect($log->values()->pluck('field')->all())->toBe(['name']);
});

test('the switch turns an item on and off, with its audit entry', function () {
    $finish = Finish::create(['name' => 'Honed']);

    $this->patch(route('admin.catalog.list.switch', ['finishes', $finish->id]), ['on' => false])->assertRedirect();

    expect($finish->refresh()->is_active)->toBeFalse();
    $log = AuditLog::query()->where('event', 'catalog.switched')->sole();
    expect($log->values()->where('field', 'is_active')->first())->old_value->toBe('1')->new_value->toBe('0')
        ->and(AuditPresenter::describe($log->load('values', 'subject')))->toBe(['Switched off', 'Honed'])
        ->and(collect(AuditPresenter::values($log))->pluck('label')->all())->toBe(['Item', 'Switched on']);
});

test('an item in use cannot be archived, and an unused one is', function () {
    $finish = Finish::create(['name' => 'Leathered']);
    $type = StoneType::create(['slug' => 'granite', 'name' => 'Granite', 'description' => 'Hard.']);
    $type->finishes()->attach($finish->id, ['sort_order' => 0]);

    $this->delete(route('admin.catalog.list.archive', ['finishes', $finish->id]))->assertRedirect();
    expect($finish->refresh()->archived_at)->toBeNull()
        ->and(AuditLog::query()->where('event', 'catalog.archived')->exists())->toBeFalse();

    $type->finishes()->detach();
    $this->delete(route('admin.catalog.list.archive', ['finishes', $finish->id]))->assertRedirect();

    expect($finish->refresh()->archived_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event', 'catalog.archived')->where('subject_id', $finish->id)->exists())->toBeTrue();

    // Archived items leave the page.
    $this->get(route('admin.catalog.list', 'finishes'))->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    $this->patch(route('admin.catalog.list.switch', ['finishes', $finish->id]), ['on' => true])->assertNotFound();
});

test('a size nothing uses is removed when it is archived', function () {
    $size = Size::create(['width' => 120, 'length' => 240, 'unit' => 'cm']);

    $this->post(route('admin.catalog.list.store', 'sizes'), ['width' => '120', 'length' => '240', 'unit' => 'cm'])->assertSessionHasErrors('width');
    $this->post(route('admin.catalog.list.store', 'sizes'), ['width' => '320', 'length' => '160', 'unit' => 'm'])->assertSessionHasErrors(['width' => 'A slab cannot be this size. Check the unit.']);
    $this->post(route('admin.catalog.list.store', 'thicknesses'), ['value' => '20', 'unit' => 'mm'])->assertSessionHasNoErrors();
    $this->post(route('admin.catalog.list.store', 'thicknesses'), ['value' => '0.04', 'unit' => 'mm'])->assertSessionHasErrors(['value' => 'A slab cannot be this thick. Check the unit.']);

    $this->delete(route('admin.catalog.list.archive', ['sizes', $size->id]))->assertRedirect();

    expect($size->refresh()->archived_at)->not->toBeNull();
});

test('a list without a switch before has one now, and says who archived an item', function () {
    $size = Size::create(['width' => 120, 'length' => 240, 'unit' => 'cm']);
    $this->patch(route('admin.catalog.list.switch', ['sizes', $size->id]), ['on' => false])->assertRedirect();
    expect($size->refresh()->is_active)->toBeFalse();

    // Its window has no switch, so an edit leaves it off.
    $this->post(route('admin.catalog.list.update', ['sizes', $size->id]), ['width' => '130', 'length' => '240', 'unit' => 'cm'])->assertSessionHasNoErrors();
    expect($size->refresh())->is_active->toBeFalse()->width->toEqual('130.00');

    $this->delete(route('admin.catalog.list.archive', ['sizes', $size->id]))->assertRedirect();
    $this->get(route('admin.catalog.list', ['sizes', 'status' => 'archived']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.archived_by', 'Nina Valdez'));
});

test('an archived question leaves the services that asked it, unless stones or the shape need it', function () {
    $type = ServiceType::create(['slug' => 'stone-work', 'name' => 'Stone work']);
    $service = Service::create(['service_type_id' => $type->id, 'slug' => 'cladding', 'name' => 'Cladding', 'description' => 'Walls.', 'fulfillment' => 'installed']);
    $area = DetailField::create(['slug' => 'wall-area', 'name' => 'Wall area', 'scope' => 'project', 'answer_type' => 'number']);
    $shape = DetailField::create(['slug' => DetailField::TABLE_SHAPE, 'name' => 'Table shape', 'scope' => 'project', 'answer_type' => 'text']);
    $asks = fn (DetailField $question): bool => DB::table('service_detail_fields')->where(['service_id' => $service->id, 'detail_field_id' => $question->id])->exists();
    DB::table('service_detail_fields')->insert([
        ['service_id' => $service->id, 'detail_field_id' => $area->id, 'is_required' => true, 'sort_order' => 0],
        ['service_id' => $service->id, 'detail_field_id' => $shape->id, 'is_required' => true, 'sort_order' => 1],
    ]);

    foreach ([$area, $shape] as $question) {
        $this->delete(route('admin.catalog.list.archive', ['questions', $question->id]))->assertRedirect();
    }

    expect($area->refresh()->archived_at)->not->toBeNull()->and($asks($area))->toBeFalse()
        ->and($shape->refresh()->archived_at)->toBeNull()->and($asks($shape))->toBeTrue();
});

test('a choice cannot be archived while a question would be left with fewer than two', function () {
    $question = DetailField::create(['slug' => 'cut', 'name' => 'Cut', 'scope' => 'project', 'answer_type' => 'choice']);
    $choices = collect(['Round', 'Square', 'Oval'])->map(fn (string $name): Choice => Choice::create(['slug' => strtolower($name), 'name' => $name]));
    $choices->each(fn (Choice $choice, int $order) => DetailFieldOption::create(['detail_field_id' => $question->id, 'choice_id' => $choice->id, 'sort_order' => $order]));

    $choices->each(fn (Choice $choice) => $this->delete(route('admin.catalog.list.archive', ['choices', $choice->id]))->assertRedirect());
    expect($choices->map(fn (Choice $choice): bool => $choice->refresh()->archived_at !== null)->all())->toBe([true, false, false]);

    // Every choice is offered, so it has no switch.
    $this->patch(route('admin.catalog.list.switch', ['choices', $choices[1]->id]), ['on' => false])->assertNotFound();
});
