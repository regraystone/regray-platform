<?php

namespace App\Http\Controllers\Installation;

use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InstallationPresenter;
use App\Models\Installer;
use App\Services\InstallerService;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The installer list. Installers have no login: these are records the Installation Coordinator keeps. */
class InstallerController extends Controller
{
    use ProfileValidationRules;

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $active = $request->string('tab')->toString() !== 'inactive';
        $query = fn (bool $isActive): Builder => Installer::query()->where('is_active', $isActive)
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"));

        return Inertia::render('installation/installers', [
            'filters' => ['tab' => $active ? 'active' : 'inactive', 'q' => $search],
            'tabs' => [
                ['value' => 'active', 'label' => 'Working with us', 'count' => $query(true)->count()],
                ['value' => 'inactive', 'label' => 'Not anymore', 'count' => $query(false)->count()],
            ],
            'installers' => InstallationPresenter::installers($query($active)->orderBy('name')->get()->toBase()),
        ]);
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
        $installers->update($installer, $request->user(), $name, $phone, $request->boolean('active'));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$name} saved."]);

        return back(303);
    }

    /** @return array{0: string, 1: string} */
    private function details(Request $request, ?Installer $installer = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => $this->phoneRules(),
            'active' => [$installer === null ? 'prohibited' : 'boolean'],
        ], [
            'name.required' => 'Enter their full name.',
            'phone.required' => 'Enter their cell phone number.',
        ]);

        return [trim($data['name']), PhoneNumber::normalize($data['phone'])];
    }
}
