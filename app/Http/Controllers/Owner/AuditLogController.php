<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use App\Models\User;
use App\Queries\AuditTrail;
use App\Services\AuditExport;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Every change in the system. It can only be read. */
class AuditLogController extends Controller
{
    private const int PAGE = 20;

    public function __construct(private readonly AuditTrail $trail) {}

    public function index(Request $request): Response
    {
        $filters = AuditTrail::filters($request);
        $entries = $this->trail->entries($filters);
        $total = $entries->clone()->count();
        $page = max(1, min((int) ceil($total / self::PAGE), $request->integer('page', 1)));

        return Inertia::render('owner/audit-log', [
            'filters' => $filters,
            'histories' => AuditPresenter::KINDS,
            'people' => [
                ['value' => AuditTrail::SYSTEM, 'label' => 'System'],
                ['value' => AuditTrail::CLIENTS, 'label' => 'Any client'],
                ...User::query()
                    ->whereHas('roles', fn (Builder $role) => $role->where('name', '!=', 'client'))
                    ->orderBy('name')
                    ->get()
                    ->map(fn (User $person): array => ['value' => (string) $person->id, 'label' => $person->name]),
            ],
            'total' => $total,
            'page' => $page,
            'first' => $total === 0 ? 0 : ($page - 1) * self::PAGE + 1,
            'pages' => (int) ceil($total / self::PAGE),
            'entries' => $entries->forPage($page, self::PAGE)->get()->map(fn (AuditLog $log): array => AuditPresenter::row($log)),
        ]);
    }

    /** What the filters show, as an Excel file. */
    public function export(Request $request, AuditExport $export): BinaryFileResponse
    {
        $path = $export->write($this->trail->entries(AuditTrail::filters($request)));

        return response()->download($path, 'audit-log-'.LocalTime::now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }
}
