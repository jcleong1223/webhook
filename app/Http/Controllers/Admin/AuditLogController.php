<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Webhooks\Models\InternalApiClient;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Domain\Webhooks\Enums\AuditLogAction;
use App\Domain\Webhooks\Enums\AuditLogModule;
use Carbon\Carbon;
use Yajra\DataTables\DataTables;

class AuditLogController extends Controller
{
    //
    protected $folder = '';
    public function __construct()
    {
        $this->folder = 'admin.audit-log';
    }

    public function index()
    {
        $clients = InternalApiClient::active()->get();

        $actions = array_column(AuditLogAction::cases(), 'value');

        $actors = Cache::remember('audit_logs.actors', now()->addMinutes(15), function () {
            return User::query()
                ->whereHas('auditLogs')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        });

        $moduleOptions = array_combine(
            array_column(AuditLogModule::cases(), 'value'),
            array_map(fn(AuditLogModule $case) => $case->fullModel(), AuditLogModule::cases())
        );

        return view($this->folder . '.index', compact('clients', 'actions', 'actors', 'moduleOptions'));
    }

    public function auditDatatable(Request $request)
    {
        $auditLog = AuditLog::query()
            ->select('audit_logs.*')
            ->leftJoin(
                'users',
                'audit_logs.actor',
                '=',
                'users.id'
            )
            ->leftJoin(
                'internal_api_clients',
                'audit_logs.internal_api_client_id',
                '=',
                'internal_api_clients.id'
            )
            ->with(['actorUser' => fn ($query) => $query->select('id', 'name')])
            ->when($request->tenant, function ($query) use ($request) {
                return $query->where(
                'audit_logs.internal_api_client_id',
                    $request->tenant
                );
            })
            ->when($request->log_action, function ($query) use ($request) {
                return $query->where('action', $request->log_action);
            })
            ->when($request->log_actor, function ($query) use ($request) {
                return $query->where('actor', $request->log_actor);
            })
            ->when($request->log_module, function ($query) use ($request) {
                return $query->where('targetable_type', $request->log_module);
            })
            ->when($request->date_type, function ($query) use ($request) {

                $dateColumn = match ($request->date_type) {
                    'created_at' => 'audit_logs.created_at',
                    default      => 'audit_logs.created_at',
                };

                return $query
                    ->when($request->start_date, function ($query) use ($request, $dateColumn) {
                        return $query->where(
                            $dateColumn,
                            '>=',
                            Carbon::parse($request->start_date)->startOfDay()
                        );
                    })
                    ->when($request->end_date, function ($query) use ($request, $dateColumn) {
                        return $query->where(
                            $dateColumn,
                            '<=',
                            Carbon::parse($request->end_date)->endOfDay()
                        );
                    });
            });

        return DataTables::of($auditLog)
            ->addIndexColumn()
            ->editColumn('client', function ($auditLog) {
                return $auditLog->internalApiClient ?  $auditLog->internalApiClient->name : '-';
            })
            ->editColumn('actor', function ($auditLog) {
                return $auditLog->actorUser ? $auditLog->actorUser->name : '-';
            })
            ->editColumn('targetable_type', function ($auditLog) {
                return str_replace('App\Domain\Webhooks\\', '', $auditLog->targetable_type) ?? '-';
            })
            ->editColumn('operation', function ($auditLog) {

                $action = $auditLog->action;

                switch ($action) {
                    case str_contains($action, 'created'):
                        return '<span class="badge badge-sm badge-success">' . $action . '</span>';
                    case str_contains($action, 'redelivered'):
                        return '<span class="badge badge-sm badge-success">' . $action . '</span>';
                    case str_contains($action, 'updated'):
                        return '<span class="badge badge-sm badge-warning">' . $action . '</span>';
                    case str_contains($action, 'cancelled'):
                        return '<span class="badge badge-sm badge-warning">' . $action . '</span>';
                    case str_contains($action, 'deleted'):
                        return '<span class="badge badge-sm badge-danger">' . $action . '</span>';
                    default:
                        return '<span class="badge badge-sm badge-info">' . $action . '</span>';
                }
            })
            ->editColumn('metadata', function ($auditLog) {
                $metadataJson = e(json_encode($auditLog->metadata));

                return sprintf(
                    '<a style="font-size: 14px; text-align: start;cursor: pointer; text-decoration: underline; color: #007bff;" class="btn audit-log-metadata-btn" data-log-metadata="%s" data-id="%s" data-bs-toggle="modal" data-bs-target="#auditLogMetadataModal">View metadata</a>',
                    $metadataJson,
                    $auditLog->id
                );
            })
            ->editColumn('created_at', function ($auditLog) {
                return $auditLog->created_at ? $auditLog->created_at->format('Y-m-d H:i:s') : '-';
            })
            ->addColumn('action', function ($webhookEvent) {

                $html = '';

                if (auth()->user()->can('webhook-event.view')) {
                    $html .= sprintf(
                    '<a style="font-size: 12px; cursor: pointer" class="btn-sm btn-primary audit-log-view-btn" data-id="%s" data-bs-toggle="modal" data-bs-target="#auditLogViewModal"><i class="fa fa-eye" aria-hidden="true"></i></a>',
                        $webhookEvent->id
                    );
                } else {
                    $html .= '-';
                }

                return $html;
            })
            ->rawColumns(['action', 'operation', 'metadata'])
            ->orderColumn('created_at', 'audit_logs.created_at $1')
            ->orderColumn('client', 'internal_api_clients.name $1')
            ->filterColumn('client', function ($query, $keyword) {
                $query->where('internal_api_clients.name', 'like', "%{$keyword}%");
            })
            ->filterColumn('operation', function ($query, $keyword) {
                $query->where('audit_logs.action', 'like', "%{$keyword}%");
            })
            ->make(true);
    }

    public function show(int $id)
    {
        $auditLog = AuditLog::with('actorUser', 'internalApiClient')->findOrFail($id);
        // dd($auditLog, $auditLog?->targetable);
        $relatedInfo = $auditLog?->targetable;
        return response()->json([
            'log' => $auditLog,
            'targetable' => $relatedInfo
        ]);
    }
}
