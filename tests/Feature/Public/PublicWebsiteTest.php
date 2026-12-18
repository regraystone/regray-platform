<?php

use App\Enums\LegalDocumentType;
use App\Enums\ProductType;
use App\Models\Brand;
use App\Models\FinishedProject;
use App\Models\LegalDocument;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LegalDocumentSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([CatalogSeeder::class, LegalDocumentSeeder::class]);
});

test('guests can open every page of the website', function (string $url, string $component) {
    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    'home' => ['/', 'public/home'],
    'our brands' => ['/brands', 'public/brands/index'],
    'a brand' => ['/brands/regray-stone', 'public/brands/show'],
    'company profile' => ['/brands/regray-stone/company-profile', 'public/brands/company-profile'],
    'blogs' => ['/blogs', 'public/blogs/index'],
    'showroom' => ['/showroom', 'public/showroom'],
    'about' => ['/about', 'public/about'],
    'rewards' => ['/rewards', 'public/rewards'],
    'contact' => ['/contact', 'public/contact'],
    'terms' => ['/terms', 'public/legal'],
    'privacy' => ['/privacy', 'public/legal'],
    'refund policy' => ['/refund-policy', 'public/legal'],
]);

test('signed-in users can open the website too', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/home'));
});

test('the home page shows the active brands and the six newest projects', function () {
    Brand::query()->where('slug', 'faer')->update(['is_active' => false]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->has('brands', Brand::query()->where('is_active', true)->count())
        ->where('brands', fn ($brands) => ! collect($brands)->contains('slug', 'faer'))
        ->has('projects', 6)
        ->where('projects.0.slug', 'core-wellness-hub'));
});

test('an inactive brand is not found', function () {
    Brand::query()->where('slug', 'faer')->update(['is_active' => false]);

    $this->get('/brands/faer')->assertNotFound();
});

test('a stone page shows the stone, and an inactive stone is not found', function () {
    $stone = Product::query()->where('type', ProductType::Stone)->where('is_active', true)->firstOrFail();

    $this->get("/stones/{$stone->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/stones/show')
            ->where('stone.name', $stone->name));

    $stone->update(['is_active' => false]);

    $this->get("/stones/{$stone->slug}")->assertNotFound();
});

test('a furniture page shows the piece, and a stone is not shown as furniture', function () {
    $furniture = Product::query()->where('type', ProductType::Furniture)->firstOrFail();
    $stone = Product::query()->where('type', ProductType::Stone)->firstOrFail();

    $this->get("/furniture/{$furniture->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/furniture/show'));

    $this->get("/furniture/{$stone->slug}")->assertNotFound();
});

test('published projects open as a blog post and a project page', function () {
    $project = FinishedProject::query()->published()->firstOrFail();

    $this->get("/blogs/{$project->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/blogs/show')
            ->where('post.slug', $project->slug));

    $this->get("/projects/{$project->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/projects/show'));
});

test('unpublished and scheduled projects stay hidden', function (?string $publishedAt) {
    $project = FinishedProject::query()->published()->firstOrFail();
    $project->update(['published_at' => $publishedAt === null ? null : now()->modify($publishedAt)]);

    $this->get("/blogs/{$project->slug}")->assertNotFound();
    $this->get("/projects/{$project->slug}")->assertNotFound();
    $this->get('/blogs')->assertInertia(fn (Assert $page) => $page
        ->where('posts', fn ($posts) => ! collect($posts)->contains('slug', $project->slug)));
})->with([
    'draft' => [null],
    'scheduled' => ['+1 day'],
]);

test('the showroom and about pages get their figures from the catalog', function () {
    $this->get('/showroom')->assertInertia(fn (Assert $page) => $page
        ->has('projects', FinishedProject::query()->published()->count()));

    $this->get('/about')->assertInertia(fn (Assert $page) => $page
        ->where('figures.brands', Brand::query()->where('is_active', true)->count())
        ->where('figures.stones', Product::query()->shown()->where('type', ProductType::Stone)->count())
        ->where('figures.projects', FinishedProject::query()->published()->count()));
});

test('a legal page shows the latest published version only', function () {
    $current = LegalDocument::current(LegalDocumentType::Terms);

    LegalDocument::create([
        'type' => LegalDocumentType::Terms,
        'version' => $current->version + 1,
        'body' => 'Not in force yet.',
        'published_at' => now()->addWeek(),
    ]);

    $this->get('/terms')->assertInertia(fn (Assert $page) => $page
        ->where('document.type', 'terms')
        ->where('document.version', $current->version)
        ->where('document.title', 'Terms & Conditions'));
});

test('an unknown page shows the custom not found page', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('public/not-found'));
});

test('an unknown url asked for as json gets a json 404', function () {
    $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message']);
});
