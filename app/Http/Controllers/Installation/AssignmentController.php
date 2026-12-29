<?php

namespace App\Http\Controllers\Installation;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InstallationPresenter;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Queries\InstallationWork;
use App\Services\InstallerService;
use App\Services\ScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The Installation Coordinator's orders: who installs each project, and the materials list the installers give. */
class AssignmentController extends Controller
{
    public function __construct(private readonly InstallationWork $work) {}

    /** The first order that waits, or none. Installers to reassign come first, then orders to check again, since other staff already work on those. */
    public function index(Request $request): Response
    {
        return $this->page($this->work->toReassign()->first() ?? $this->work->toCheckAgain()->first() ?? $this->work->toAssign()->first(), $request);
    }

    public function show(Request $request, Inquiry $inquiry): Response
    {
        Gate::authorize('view', $inquiry);

        return $this->page($inquiry, $request);
    }

    /** Assigns the installer, or changes who it is. After the materials are released that needs a reason. */
    public function assign(Request $request, Inquiry $inquiry, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'installer_id' => ['required', 'integer', Rule::exists('installers', 'id')],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'installer_id.required' => 'Choose an installer.',
        ]);

        $installer = Installer::query()->findOrFail($request->integer('installer_id'));
        $installers->assign($inquiry, $installer, $request->user(), $data['reason'] ?? null);
        $clash = ScheduleService::clash($inquiry->refresh()->load(ScheduleService::LOAD));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$installer->name} is on {$inquiry->reference}.".($clash === null
            ? ''
            : " They are also booked on {$clash['days']} for {$clash['reference']}, so the Project Coordinator has to move the dates.")]);

        return back(303);
    }

    /** Ticks the installer's check of a project's stone and furniture, or takes it off. */
    public function check(Request $request, Inquiry $inquiry, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);

        $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('inquiry_projects', 'id')->where('inquiry_id', $inquiry->id)],
            'checked' => ['required', 'boolean'],
        ]);

        $project = InquiryProject::query()->findOrFail($request->integer('project_id'));
        $installers->check($inquiry, $project, $request->boolean('checked'), $request->user());

        return back(303);
    }

    public function addSupply(Request $request, Inquiry $inquiry, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);

        $request->validate(['project_id' => ['required', 'integer', Rule::exists('inquiry_projects', 'id')->where('inquiry_id', $inquiry->id)]]);
        [$product, $quantity, $reason] = $this->material($request);

        $project = InquiryProject::query()->findOrFail($request->integer('project_id'));
        $installers->addSupply($inquiry, $project, $product, $quantity, $request->user(), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$product->name} added to {$project->name}."]);

        return back(303);
    }

    public function updateSupply(Request $request, Inquiry $inquiry, ProjectSupply $supply, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);
        abort_unless($supply->project->inquiry_id === $inquiry->id, 404);

        [$product, $quantity, $reason] = $this->material($request);
        $installers->updateSupply($inquiry, $supply, $product, $quantity, $request->user(), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$product->name} saved."]);

        return back(303);
    }

    public function removeSupply(Request $request, Inquiry $inquiry, ProjectSupply $supply, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);
        abort_unless($supply->project->inquiry_id === $inquiry->id, 404);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $installers->removeSupply($inquiry, $supply, $request->user(), $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$supply->product->name} removed."]);

        return back(303);
    }

    public function submit(Request $request, Inquiry $inquiry, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);

        $installers->submit($inquiry, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Materials list submitted. {$inquiry->reference} moved to Preparing materials."]);

        return to_route('installation.assignments');
    }

    /** @return array{Product, string, string|null} */
    private function material(Request $request): array
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('type', ProductType::Supply->value)->where('is_active', true)],
            'quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'product_id.required' => 'Choose a material.',
            'product_id.exists' => 'Choose a material from the inventory.',
            'quantity.required' => 'Say how many.',
            'quantity.min' => 'Say how many.',
            'quantity.decimal' => 'Use up to two decimals.',
        ]);

        return [Product::query()->findOrFail($request->integer('product_id')), (string) $data['quantity'], $data['reason'] ?? null];
    }

    private function page(?Inquiry $inquiry, Request $request): Response
    {
        $inquiry?->load(InstallationPresenter::LOAD);

        return Inertia::render('installation/assignments', [
            'waiting' => $this->work->toReassign()->with([...InstallerService::LOAD, 'client'])->get()
                ->concat($this->work->toCheckAgain()->with([...InstallerService::LOAD, 'client'])->get())
                ->concat($this->work->toAssign()->with([...InstallerService::LOAD, 'client'])->get())
                // One can wait for both a new installer and a check.
                ->unique('id')->values()->map(fn (Inquiry $row): array => InstallationPresenter::card($row)),
            'order' => $inquiry === null ? null : InstallationPresenter::of($inquiry, $request->user()),
            'installers' => $inquiry === null ? [] : InstallationPresenter::choices($inquiry),
            'materials' => $inquiry === null ? [] : Product::query()->where('type', ProductType::Supply)->where('is_active', true)->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name'])->map(fn (Product $product): array => ['value' => (string) $product->id, 'label' => $product->name])->all(),
            'inquiry_url' => $inquiry === null ? null : route(request()->user()?->isAdministrator() ? 'owner.inquiries.show' : 'installation.inquiries.show', $inquiry, absolute: false),
        ]);
    }
}
