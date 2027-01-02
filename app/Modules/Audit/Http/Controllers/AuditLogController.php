<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $clinicId = $request->user()->clinic_id;
        $tab = (string) $request->query('tab', 'activity');
        if (! in_array($tab, ['activity', 'access', 'rme_access'], true)) {
            $tab = 'activity';
        }

        $from = (string) $request->query('from', now()->subDays(7)->toDateString());
        $to = (string) $request->query('to', now()->toDateString());
        $module = trim((string) $request->query('module', ''));
        $search = trim((string) $request->query('search', ''));

        $fromAt = "{$from} 00:00:00";
        $toAt = "{$to} 23:59:59";

        $activityLogs = [];
        $accessLogs = [];
        $rmeAccessLogs = [];

        if ($tab === 'activity') {
            $activityLogs = DB::table('activity_logs')
                ->leftJoin('users', 'users.id', '=', 'activity_logs.actor_user_id')
                ->where('activity_logs.clinic_id', $clinicId)
                ->whereBetween('activity_logs.created_at', [$fromAt, $toAt])
                ->when($module !== '', fn ($q) => $q->where('activity_logs.module', $module))
                ->when($search !== '', function ($q) use ($search): void {
                    $like = "%{$search}%";
                    $q->where(function ($sub) use ($like): void {
                        $sub->where('activity_logs.action', 'like', $like)
                            ->orWhere('activity_logs.record_type', 'like', $like)
                            ->orWhere('activity_logs.reason', 'like', $like)
                            ->orWhere('users.name', 'like', $like);
                    });
                })
                ->orderByDesc('activity_logs.created_at')
                ->paginate(25, [
                    'activity_logs.id',
                    'activity_logs.module',
                    'activity_logs.action',
                    'activity_logs.record_type',
                    'activity_logs.record_id',
                    'activity_logs.reason',
                    'activity_logs.ip_address',
                    'activity_logs.created_at',
                    'users.name as actor_name',
                ])
                ->withQueryString();
        } elseif ($tab === 'access') {
            $accessLogs = DB::table('access_logs')
                ->leftJoin('users', 'users.id', '=', 'access_logs.user_id')
                ->where('access_logs.clinic_id', $clinicId)
                ->whereBetween('access_logs.created_at', [$fromAt, $toAt])
                ->when($module !== '', fn ($q) => $q->where('access_logs.accessed_module', $module))
                ->when($search !== '', function ($q) use ($search): void {
                    $like = "%{$search}%";
                    $q->where(function ($sub) use ($like): void {
                        $sub->where('access_logs.action', 'like', $like)
                            ->orWhere('access_logs.denial_reason', 'like', $like)
                            ->orWhere('users.name', 'like', $like);
                    });
                })
                ->orderByDesc('access_logs.created_at')
                ->paginate(25, [
                    'access_logs.id',
                    'access_logs.accessed_module',
                    'access_logs.action',
                    'access_logs.access_granted',
                    'access_logs.denial_reason',
                    'access_logs.ip_address',
                    'access_logs.created_at',
                    'users.name as actor_name',
                ])
                ->withQueryString();
        } else {
            // Metadata akses RME saja, TIDAK pernah menampilkan isi catatan klinis SOAP
            $rmeAccessLogs = DB::table('medical_record_access_logs')
                ->join('patients', 'patients.id', '=', 'medical_record_access_logs.patient_id')
                ->leftJoin('users', 'users.id', '=', 'medical_record_access_logs.user_id')
                ->where('medical_record_access_logs.clinic_id', $clinicId)
                ->whereBetween('medical_record_access_logs.accessed_at', [$fromAt, $toAt])
                ->when($search !== '', function ($q) use ($search): void {
                    $like = "%{$search}%";
                    $q->where(function ($sub) use ($like): void {
                        $sub->where('medical_record_access_logs.action', 'like', $like)
                            ->orWhere('patients.patient_number', 'like', $like)
                            ->orWhere('users.name', 'like', $like);
                    });
                })
                ->orderByDesc('medical_record_access_logs.accessed_at')
                ->paginate(25, [
                    'medical_record_access_logs.id',
                    'medical_record_access_logs.action',
                    'medical_record_access_logs.purpose',
                    'medical_record_access_logs.access_granted',
                    'medical_record_access_logs.ip_address',
                    'medical_record_access_logs.accessed_at',
                    'patients.patient_number',
                    'users.name as actor_name',
                ])
                ->withQueryString();
        }

        $modules = DB::table('activity_logs')
            ->where('clinic_id', $clinicId)
            ->distinct()
            ->orderBy('module')
            ->pluck('module');

        return Inertia::render('Audit::AuditIndex', [
            'filters' => [
                'tab' => $tab,
                'from' => $from,
                'to' => $to,
                'module' => $module,
                'search' => $search,
            ],
            'modules' => $modules,
            'activityLogs' => $activityLogs,
            'accessLogs' => $accessLogs,
            'rmeAccessLogs' => $rmeAccessLogs,
        ]);
    }
}
