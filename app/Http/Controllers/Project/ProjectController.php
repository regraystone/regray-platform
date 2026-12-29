<?php

namespace App\Http\Controllers\Project;

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProjectPresenter;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Queries\ProjectWork;
use App\Services\PrivateFiles;
use App\Services\ProgressService;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The Project Coordinator's orders, from their schedule to the last finished project. */
class ProjectController extends Controller
{
    private const array TABS = ['open' => 'Open', 'completed' => 'Completed'];

    public function __construct(private readonly ProjectWork $work) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'open';

        $rows = Paging::of($this->tab($tab)
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with([...ProjectPresenter::LOAD, 'client'])
            ->when(
                $tab === 'open',
                // What needs the coordinator first: delays, then the longest waiting.
                fn (Builder $query) => $query->orderByRaw('case when status = ? then 0 when status = ? then 1 else 2 end', [InquiryStatus::Delayed->value, InquiryStatus::OnHold->value])->orderByRaw(ProjectWork::READY_AT.' asc nulls last'),
                fn (Builder $query) => $query->latest('updated_at'),
            )
            ->orderBy('id'));

        return Inertia::render('project/projects', [
            'filters' => ['tab' => $tab, 'q' => $search],
            'tabs' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'count' => $this->tab($value)->count()], array_keys(self::TABS), self::TABS),
            'paging' => Paging::present($rows),
            'projects' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => ProjectPresenter::row($inquiry)),
        ]);
    }

    public function show(Inquiry $inquiry): Response
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        $inquiry->load(ProjectPresenter::LOAD);

        return Inertia::render('project/project', [
            'project' => ProjectPresenter::progress($inquiry),
            'schedule_url' => route('project.schedule', $inquiry, absolute: false),
            'inquiry_url' => route('project.inquiries.show', $inquiry, absolute: false),
        ]);
    }

    public function status(Request $request, Inquiry $inquiry, ProgressService $progress): RedirectResponse
    {
        $this->open($inquiry);

        $data = $request->validate([
            'status' => ['required', Rule::enum(InquiryStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['status.*' => 'Choose the new status.']);

        $status = InquiryStatus::from($data['status']);
        $progress->setStatus($inquiry, $request->user(), $status, $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} moved to {$status->label()}."]);

        return back(303);
    }

    public function start(Request $request, Inquiry $inquiry, InquiryProject $project, ProgressService $progress): RedirectResponse
    {
        $this->open($inquiry);
        abort_unless($project->inquiry_id === $inquiry->id, 404);

        $progress->start($inquiry, $project, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$project->name} started."]);

        return back(303);
    }

    public function finish(Request $request, Inquiry $inquiry, InquiryProject $project, ProgressService $progress): RedirectResponse
    {
        $this->open($inquiry);
        abort_unless($project->inquiry_id === $inquiry->id, 404);

        $request->validate([
            'photos' => ['array', 'max:'.PrivateFiles::maxFiles()],
            'photos.*' => ['file', 'mimes:png,jpg,jpeg', 'max:'.PrivateFiles::largestKilobytes()],
        ], [
            'photos.max' => 'Add up to '.PrivateFiles::maxFiles().' photos.',
            'photos.*.mimes' => 'Add JPG or PNG photos.',
            'photos.*.max' => 'Each photo can be up to 10 MB.',
        ]);

        $photos = [];

        foreach ((array) $request->file('photos', []) as $file) {
            if ($file instanceof UploadedFile) {
                $photos[] = $file;
            }
        }
        $progress->finish($inquiry, $project, $request->user(), $photos);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$project->name} is finished."]);

        return back(303);
    }

    public function complete(Request $request, Inquiry $inquiry, ProgressService $progress): RedirectResponse
    {
        $this->open($inquiry);

        $progress->complete($inquiry, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is completed. Accounting asks for any balance."]);

        return back(303);
    }

    private function open(Inquiry $inquiry): void
    {
        Gate::authorize(Permission::InquiriesStatusProject->value);
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
    }

    /** @return Builder<Inquiry> */
    private function tab(string $tab): Builder
    {
        return $tab === 'completed'
            ? $this->work->reached()->where('status', InquiryStatus::Completed)
            : $this->work->open();
    }
}
