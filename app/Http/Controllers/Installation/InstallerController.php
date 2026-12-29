<?php

namespace App\Http\Controllers\Installation;

use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InstallerPresenter;
use App\Models\Installer;
use App\Services\InstallerService;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The installer list. Installers have no login: these are records the Installation Coordinator keeps. */
class InstallerController extends Controller
{
    use ProfileValidationRules;

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $isActive = $request->string('status')->toString() !== 'inactive';
        $sort = $request->string('sort')->toString() === 'newest' ? 'newest' : 'name';

        $installers = Installer::query()->where('is_active', $isActive)
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->when($sort === 'newest', fn (Builder $query) => $query->latest('id'), fn (Builder $query) => $query->orderBy('name'))
            ->get();

        return Inertia::render('installation/installers', [
            'filters' => ['q' => $search, 'status' => $isActive ? 'active' : 'inactive', 'sort' => $sort],
            'installers' => InstallerPresenter::rows($installers->toBase()),
        ]);
    }

    public function show(Request $request, Installer $installer): Response
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;

        return Inertia::render('installation/installer', ['installer' => InstallerPresenter::of($installer, $month)]);
    }

    public function store(Request $request, InstallerService $installers): RedirectResponse
    {
        [$name, $phone] = $this->details($request);
        $installer = $installers->add($request->user(), $name, $phone);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$installer->name} added."]);

        return back(303);
    }

    public function update(Request $request, Installer $installer, InstallerService $installers): RedirectResponse
    {
        [$name, $phone] = $this->details($request, $installer);
        $was = $installer->is_active;
        $installers->update($installer, $request->user(), $name, $phone, $request->boolean('active'));
        Inertia::flash('toast', ['type' => 'success', 'message' => $name.($was === $request->boolean('active') ? ' saved.' : ($was ? ' deactivated.' : ' reactivated.'))]);

        return back(303);
    }

    /** @return array{0: string, 1: string|null} */
    private function details(Request $request, ?Installer $installer = null): array
    {
        // One saved without a number can still be turned off or on.
        $hasNone = $installer !== null && $installer->phone === null && blank($request->input('phone'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => $hasNone ? ['nullable'] : $this->phoneRules(),
            'active' => [$installer === null ? 'prohibited' : 'boolean'],
        ], [
            'name.required' => 'Enter their full name.',
            'phone.required' => 'Enter their cell phone number.',
        ]);

        if ($hasNone) {
            return [trim($data['name']), null];
        }

        $phone = PhoneNumber::normalize($data['phone']);
        $same = Installer::query()->where('phone', $phone)->whereKeyNot($installer?->id)->first();

        if ($same !== null) {
            throw ValidationException::withMessages(['phone' => $same->is_active
                ? "{$same->name} already has this number."
                : "{$same->name} already has this number, and is inactive. Reactivate them instead."]);
        }

        return [trim($data['name']), $phone];
    }
}
