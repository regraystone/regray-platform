<?php

namespace App\Http\Controllers\Project;

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProjectPresenter;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Queries\ProjectWork;
use App\Services\MaterialReleaseService;
use App\Services\PrivateFiles;
use App\Services\ProgressService;
use Illuminate\Database\Eloquent\Collection;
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
    public function __construct(private readonly ProjectWork $work) {}

    /**
     * Opens the first order that waits, else the first with the client. At its
     * own address, so a refresh never changes it to another order.
     */
    public function index(): Response|RedirectResponse
    {
        $lists = $this->work->lists();
        $first = $lists['waiting']->first() ?? $lists['with_client']->first();

        return $first === null ? $this->page(null, $lists) : to_route('project.projects.show', $first);
    }

    public function show(Inquiry $inquiry): Response
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);

        return $this->page($inquiry, $this->work->lists());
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
            'photos' => ['array', 'max:'.PrivateFiles::maxFiles(), function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                $bytes = array_sum(array_map(fn (UploadedFile $file): int => (int) $file->getSize(), array_filter((array) $request->file('photos'))));

                if ($bytes > PrivateFiles::maxTotalBytes()) {
                    $fail('The photos can be up to '.(PrivateFiles::maxTotalBytes() / 1024 / 1024).' MB together. Take some off, or add smaller ones.');
                }
            }],
            'photos.*' => ['file', 'mimes:png,jpg,jpeg', 'max:'.PrivateFiles::largestKilobytes()],
        ], [
            'photos.max' => 'Add up to '.PrivateFiles::maxFiles().' photos.',
            'photos.*.mimes' => 'Add JPG or PNG photos.',
            'photos.*.max' => 'Each photo can be up to '.(PrivateFiles::largestKilobytes() / 1024).' MB.',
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

    public function undoStart(Request $request, Inquiry $inquiry, InquiryProject $project, ProgressService $progress): RedirectResponse
    {
        $this->open($inquiry);
        abort_unless($project->inquiry_id === $inquiry->id, 404);

        $progress->undoStart($inquiry, $project, $request->user(), $this->reason($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$project->name} is not started again."]);

        return back(303);
    }

    public function undoFinish(Request $request, Inquiry $inquiry, InquiryProject $project, ProgressService $progress): RedirectResponse
    {
        $this->open($inquiry);
        abort_unless($project->inquiry_id === $inquiry->id, 404);

        $progress->undoFinish($inquiry, $project, $request->user(), $this->reason($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$project->name} is in progress again."]);

        return back(303);
    }

    public function complete(Request $request, Inquiry $inquiry, ProgressService $progress): RedirectResponse
    {
        $this->open($inquiry);

        $progress->complete($inquiry, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is completed. Accounting asks for any balance."]);

        return back(303);
    }

    /** Why a start or a finish is undone. */
    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why you undo this.'])['reason'];
    }

    private function open(Inquiry $inquiry): void
    {
        Gate::authorize(Permission::InquiriesStatusProject->value);
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
    }

    /** @param  array{waiting: Collection<int, Inquiry>, with_client: Collection<int, Inquiry>}  $lists */
    private function page(?Inquiry $inquiry, array $lists): Response
    {
        $inquiry?->load([...ProjectPresenter::LOAD, ...MaterialReleaseService::LOAD]);

        return Inertia::render('project/projects', [
            'waiting' => $lists['waiting']->map(fn (Inquiry $row): array => ProjectPresenter::card($row)),
            'with_client' => $lists['with_client']->map(fn (Inquiry $row): array => ProjectPresenter::card($row)),
            'order' => $inquiry === null ? null : ProjectPresenter::order($inquiry),
            'inquiry_url' => $inquiry === null ? null : route(request()->user()?->isAdministrator() ? 'owner.inquiries.show' : 'project.inquiries.show', $inquiry, absolute: false),
        ]);
    }
}
