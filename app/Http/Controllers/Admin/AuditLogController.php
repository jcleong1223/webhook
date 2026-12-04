<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Webhooks\Models\InternalApiClient;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

        $logActions = Cache::remember('audit_logs.distinct_actions', now()->addMinutes(15), function () {
            return AuditLog::query()
                ->whereNotNull('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action');
        });

        $actors = Cache::remember('audit_logs.actors', now()->addMinutes(15), function () {
            return User::query()
                ->whereHas('auditLogs')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        });

        $modules = Cache::remember('audit_logs.modules', now()->addMinutes(15), function () {
            return AuditLog::query()
                ->whereNotNull('targetable_type')
                ->distinct()
                ->orderBy('targetable_type')
                ->pluck('targetable_type')
                ->map(fn($module) => str_replace('App\Domain\Webhooks\\', '', $module));
        });

        return view($this->folder . '.index', compact('clients', 'logActions', 'actors', 'modules'));
    }
}
