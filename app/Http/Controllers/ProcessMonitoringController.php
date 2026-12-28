<?php

namespace App\Http\Controllers;

use App\Models\ProcessFamilyMonitor;
use App\Models\ProcessInstance;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProcessMonitoringController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $instances = ProcessInstance::query()
            ->with(['processDefinition:id,family_uuid,name,version', 'starter:id,name'])
            ->when($user->role !== 'master', function ($query) use ($user): void {
                $familyUuids = ProcessFamilyMonitor::familyUuidsFor($user);
                $query->whereHas('processDefinition', fn ($definitions) => $definitions->whereIn('family_uuid', $familyUuids));
            })
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('portal.monitoring', [
            'instances' => $instances,
            'hasMonitoringAccess' => $user->role === 'master' || ProcessFamilyMonitor::assignmentsFor($user)->exists(),
        ]);
    }
}
