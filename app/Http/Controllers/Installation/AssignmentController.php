<?php

namespace App\Http\Controllers\Installation;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InstallationPresenter;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Queries\InstallationWork;
use App\Services\InstallerService;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The Installation Coordinator's orders: who installs each project, and the materials list the installers give. */
class AssignmentController extends Controller
{
    private const array TABS = ['waiting' => 'To do', 'listed' => 'Submitted', 'all' => 'All'];

    public function __construct(private readonly InstallationWork $work) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'waiting';

        $inquiries = $this->tab($tab)->when($search !== '', fn (Builder $query) => $query->search($search));
        $rows = Paging::of($inquiries->with([...InstallerService::LOAD, 'client'])
            ->orderByRaw(InstallationWork::ISSUED_AT.($tab === 'waiting' ? ' asc' : ' desc').' nulls last')->orderBy('id'));

        return Inertia::render('installation/assignments', [
            'filters' => ['tab' => $tab, 'q' => $search],
            'tabs' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'count' => $this->tab($value)->count()], array_keys(self::TABS), self::TABS),
            'paging' => Paging::present($rows),
            'assignments' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => InstallationPresenter::row($inquiry)),
        ]);
    }

    public function show(Inquiry $inquiry): Response
    {
        $this->open($inquiry);

        return Inertia::render('installation/assign', [
            'order' => InstallationPresenter::of($inquiry),
            'installers' => InstallationPresenter::choices($inquiry),
            'inquiry_url' => route('installation.inquiries.show', $inquiry, absolute: false),
        ]);
    }

    public function materials(Inquiry $inquiry): Response
    {
        Gate::authorize('materials.request');
        $this->open($inquiry);

        return Inertia::render('installation/materials', [
            'order' => InstallationPresenter::of($inquiry),
            'supplies' => Product::query()->where('type', ProductType::Supply)->where('is_active', true)->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name'])->map(fn (Product $product): array => ['value' => (string) $product->id, 'label' => $product->name])->all(),
            'inquiry_url' => route('installation.inquiries.show', $inquiry, absolute: false),
        ]);
    }

    public function assign(Request $request, Inquiry $inquiry, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('inquiry_projects', 'id')->where('inquiry_id', $inquiry->id)],
            'installer_id' => ['required', 'integer', Rule::exists('installers', 'id')],
            'lead' => ['boolean'],
        ], [
            'installer_id.required' => 'Choose an installer.',
        ]);

        $installer = Installer::query()->findOrFail($request->integer('installer_id'));
        $project = InquiryProject::query()->findOrFail($request->integer('project_id'));
        $installers->assign($inquiry, $project, $installer, $request->user(), (bool) ($data['lead'] ?? false));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$installer->name} is on {$project->name}."]);

        return back(303);
    }

    public function lead(Request $request, Inquiry $inquiry, InstallerAssignment $assignment, InstallerService $installers): RedirectResponse
    {
        $this->owned($inquiry, $assignment);

        $installers->makeLead($inquiry, $assignment, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$assignment->installer->name} leads {$assignment->project->name}."]);

        return back(303);
    }

    public function replace(Request $request, Inquiry $inquiry, InstallerAssignment $assignment, InstallerService $installers): RedirectResponse
    {
        $this->owned($inquiry, $assignment);

        $data = $request->validate([
            'installer_id' => ['required', 'integer', Rule::exists('installers', 'id')],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'installer_id.required' => 'Choose who takes their place.',
            'reason.required' => 'Say why they are replaced.',
        ]);

        $installer = Installer::query()->findOrFail($request->integer('installer_id'));
        $installers->replace($inquiry, $assignment, $installer, $request->user(), trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$installer->name} replaced {$assignment->installer->name} on {$assignment->project->name}."]);

        return back(303);
    }

    public function remove(Request $request, Inquiry $inquiry, InstallerAssignment $assignment, InstallerService $installers): RedirectResponse
    {
        $this->owned($inquiry, $assignment);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $installers->remove($inquiry, $assignment, $request->user(), $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$assignment->installer->name} is off {$assignment->project->name}."]);

        return back(303);
    }

    public function addSupply(Request $request, Inquiry $inquiry, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('inquiry_projects', 'id')->where('inquiry_id', $inquiry->id)],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('type', ProductType::Supply->value)->where('is_active', true)],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
        ], [
            'product_id.required' => 'Choose a supply.',
            'product_id.exists' => 'Choose a supply from the inventory.',
            'quantity.required' => 'Say how many.',
            'quantity.gt' => 'Say how many.',
        ]);

        $product = Product::query()->findOrFail($request->integer('product_id'));
        $project = InquiryProject::query()->findOrFail($request->integer('project_id'));
        $installers->addSupply($inquiry, $project, $product, (string) $data['quantity'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$product->name} added to {$project->name}."]);

        return back(303);
    }

    public function removeSupply(Request $request, Inquiry $inquiry, ProjectSupply $supply, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);
        abort_unless($supply->project->inquiry_id === $inquiry->id, 404);

        $installers->removeSupply($inquiry, $supply, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$supply->product->name} removed."]);

        return back(303);
    }

    public function submit(Request $request, Inquiry $inquiry, InstallerService $installers): RedirectResponse
    {
        Gate::authorize('materials.request');
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'checked' => ['array'],
            'checked.*' => ['integer'],
        ]);

        $installers->submit($inquiry, $request->user(), array_values(array_map('intval', $data['checked'] ?? [])));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Materials list submitted. {$inquiry->reference} moved to Preparing materials."]);

        return to_route('installation.assignments');
    }

    /** The page reads every installer and supply of the order. */
    private function open(Inquiry $inquiry): void
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        $inquiry->load(InstallationPresenter::LOAD);
    }

    private function owned(Inquiry $inquiry, InstallerAssignment $assignment): void
    {
        Gate::authorize('view', $inquiry);
        abort_unless($assignment->project->inquiry_id === $inquiry->id, 404);
    }

    /** @return Builder<Inquiry> */
    private function tab(string $tab): Builder
    {
        $reached = fn (Builder $row) => $row->where('status', InquiryStatus::AssigningInstallers);

        return match ($tab) {
            'waiting' => $this->work->toAssign()->reorder(),
            'listed' => Inquiry::query()->whereHas('statusHistory', $reached)
                ->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::PreparingMaterials)),
            default => Inquiry::query()->whereHas('statusHistory', $reached),
        };
    }
}
