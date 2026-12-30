<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use App\Models\ProcessDefinition;
use App\Models\ProcessFamilyMonitor;
use App\Models\ProcessGroup;
use App\Models\ProcessInstance;
use App\Models\TaskDelegationTransfer;
use App\Models\User;
use App\Services\FlowableClient;
use App\Services\TaskAssignmentNotificationService;
use App\Services\FormAttachmentService;
use App\Support\FormFieldCondition;
use App\Support\FormFieldCalculation;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class PortalProcessController extends Controller
{
    public function index(Request $request, FlowableClient $flowable): View
    {
        $pendingTaskCount = null;

        try {
            $pendingTaskCount = ProcessTaskController::pendingCountFor($request->user(), $flowable);
        } catch (ConnectionException|RequestException|RuntimeException $exception) {
            report($exception);
        }

        return view('portal.processes', [
            'pendingTaskCount' => $pendingTaskCount,
            'processes' => $request->user()
                ->accessibleProcesses()
                ->with('authorizedUsers')
                ->wherePivot('can_view', true)
                ->where('status', 'published')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function requestsIndex(Request $request, FlowableClient $flowable): View
    {
        $instances = $request->user()
            ->initiatedProcessInstances()
            ->with('processDefinition')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        foreach ($instances->getCollection()->where('status', 'running')->take(5) as $instance) {
            try {
                $this->synchronizeInstanceStatus($instance, $flowable);
            } catch (ConnectionException|RequestException|RuntimeException $exception) {
                report($exception);
                break;
            }
        }

        return view('portal.requests', [
            'instances' => $instances,
        ]);
    }

    public function startForm(Request $request, ProcessDefinition $process): View
    {
        $this->ensureCanStart($request, $process);
        abort_unless(is_array($process->form_schema) && count($process->form_schema) > 0, 409, 'Este processo ainda não tem um formulário publicado.');
        abort_unless($this->hasTaskGroupAssignments($process) || $process->authorizedUsers()->wherePivot('can_approve', true)->exists(), 409, 'O processo ainda não tem um grupo responsável configurado.');

        return view('portal.start-process', [
            'process' => $process,
            'idempotencyKey' => (string) Str::uuid(),
            'formUsers' => User::query()->where('is_active', true)->where('role', '!=', 'master')->orderBy('name')->get(['id', 'name', 'email']),
            'formGroups' => ProcessGroup::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function start(Request $request, ProcessDefinition $process, FlowableClient $flowable, TaskAssignmentNotificationService $notifications, FormAttachmentService $attachments): RedirectResponse
    {
        $this->ensureCanStart($request, $process);
        abort_unless(is_array($process->form_schema) && count($process->form_schema) > 0, 409, 'Este processo ainda não tem um formulário publicado.');
        abort_unless(is_string($process->flowable_process_definition_id) && $process->flowable_process_definition_id !== '', 409, 'A definição publicada não está disponível no motor de processos.');

        $legacyApprover = $process->authorizedUsers()->wherePivot('can_approve', true)->first();
        $hasTaskGroups = $this->hasTaskGroupAssignments($process);
        abort_unless($legacyApprover || $hasTaskGroups, 409, 'O processo ainda não tem um grupo responsável configurado.');

        $rules = ['idempotency_key' => ['required', 'uuid']];
        $submitted = array_replace($request->all(), FormFieldCalculation::calculate($process->form_schema, $request->all()));
        $formCards = collect($process->form_schema[0]['form_cards'] ?? [])->keyBy('name');

        foreach ($process->form_schema as $field) {
            $card = filled($field['form_card'] ?? null) ? $formCards->get($field['form_card']) : null;
            if (($card && ! FormFieldCondition::isVisible($card, $submitted)) || ! FormFieldCondition::isVisible($field, $submitted)) {
                $rules[$field['key']] = ['prohibited'];
                continue;
            }

            $presence = ($field['required'] ?? false) ? 'required' : 'nullable';
            $typeRules = match ($field['type']) {
                'text' => ['string', 'max:2000'],
                'textarea' => ['string', 'max:10000'],
                'number' => ['numeric', 'between:-999999999999,999999999999'],
                'date' => ['date_format:Y-m-d'],
                'select' => [Rule::in($field['options'] ?? [])],
                'multiselect' => ['array', ...((($field['required'] ?? false) ? ['min:1'] : []))],
                'user' => ['integer', Rule::exists('users', 'id')->where('is_active', true)->where('role', '!=', 'master')],
                'group' => ['integer', Rule::exists('process_groups', 'id')],
                'calculated' => ['numeric', 'between:-999999999999,999999999999'],
                'boolean' => ['boolean'],
                'file' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,csv,txt,jpg,jpeg,png,webp'],
                default => ['prohibited'],
            };
            $rules[$field['key']] = [$presence, ...$typeRules];
            if ($field['type'] === 'multiselect') {
                $rules[$field['key'].'.*'] = ['string', Rule::in($field['options'] ?? [])];
            }
        }

        $data = Validator::make($submitted, $rules)->validate();
        $idempotencyKey = (string) $data['idempotency_key'];
        $formData = [];

        foreach ($process->form_schema as $field) {
            $value = $data[$field['key']] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            if ($field['type'] === 'user') {
                $selectedUser = User::query()->findOrFail($value);
                $formData[$field['key']] = ['id' => $selectedUser->id, 'label' => $selectedUser->name.' · '.$selectedUser->email];
                continue;
            }
            if ($field['type'] === 'group') {
                $selectedGroup = ProcessGroup::query()->findOrFail($value);
                $formData[$field['key']] = ['id' => $selectedGroup->id, 'label' => $selectedGroup->name];
                continue;
            }

            $formData[$field['key']] = $field['type'] === 'file' && $value instanceof UploadedFile
                ? $attachments->store($value, "process-{$process->id}-{$idempotencyKey}", $field['key'])
                : match ($field['type']) {
                'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'number' => str_contains((string) $value, '.') ? (float) $value : (int) $value,
                'calculated' => (float) $value,
                'multiselect' => array_values($value),
                default => $value,
            };
        }

        $fileFieldKeys = collect($process->form_schema)->where('type', 'file')->pluck('key')->all();
        $flowableFormData = collect($formData)->except($fileFieldKeys)->map(function ($value) {
            if (is_array($value) && isset($value['id'], $value['label'])) {
                return (int) $value['id'];
            }
            if (is_array($value) && array_is_list($value)) {
                return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
            return $value;
        })->all();

        try {
            $instance = DB::transaction(function () use ($request, $process, $flowable, $legacyApprover, $hasTaskGroups, $idempotencyKey, $formData, $flowableFormData): ProcessInstance {
                $instance = ProcessInstance::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($instance) {
                    abort_unless($instance->started_by === $request->user()->id && $instance->process_definition_id === $process->id, 409);
                    abort_unless($instance->form_data === $formData, 409, 'Esta chave já foi usada para outra resposta. Reabra o formulário para criar uma nova solicitação.');

                    if (in_array($instance->status, ['running', 'completed'], true)) {
                        return $instance;
                    }
                } else {
                    $instance = ProcessInstance::query()->create([
                        'uuid' => (string) Str::uuid(),
                        'idempotency_key' => $idempotencyKey,
                        'process_definition_id' => $process->id,
                        'started_by' => $request->user()->id,
                        'status' => 'starting',
                        'form_data' => $formData,
                    ]);
                }

                try {
                    $started = $flowable->startProcessInstance(
                        $process->flowable_process_definition_id,
                        $idempotencyKey,
                        $flowableFormData,
                    );
                    if (! $hasTaskGroups && $legacyApprover) {
                        $flowable->assignUnassignedTasks($started['process_instance_id'], self::flowableAssignee($legacyApprover->id));
                    }
                    $instance->forceFill([
                        'flowable_process_instance_id' => $started['process_instance_id'],
                        'status' => $flowable->processInstanceIsActive($started['process_instance_id']) ? 'running' : 'completed',
                    ])->save();
                } catch (ConnectionException|RequestException|RuntimeException $exception) {
                    report($exception);
                    $instance->forceFill(['status' => 'failed'])->save();
                }

                return $instance;
            });
        } catch (QueryException $exception) {
            $instance = ProcessInstance::query()->where('idempotency_key', $idempotencyKey)->first();

            if (! $instance) {
                throw $exception;
            }
        }

        if ($instance->status !== 'running') {
            return back()->withInput()->withErrors([
                'flowable' => 'Não foi possível iniciar o processo. O formulário ficou salvo nesta página; confira se o motor está ligado e tente novamente.',
            ]);
        }

        try {
            // Route newly created tasks to active substitutes before notifying anyone.
            Artisan::call('flowcore:apply-task-delegations');
        } catch (\Throwable $exception) {
            report($exception);
        }

        try {
            $notifications->notifyNewTasks($instance, $flowable);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return redirect()->route('portal.requests.show', $instance->uuid)->with('status', 'Solicitação enviada ao fluxo de aprovação.');
    }

    public function show(Request $request, string $uuid, FlowableClient $flowable): View
    {
        $instance = ProcessInstance::query()
            ->with(['processDefinition', 'starter:id,name', 'decisions.actor', 'decisions.delegatedFromUser'])
            ->where('uuid', $uuid)
            ->firstOrFail();
        abort_unless($instance->started_by === $request->user()->id
            || ProcessFamilyMonitor::userCanMonitor($request->user(), $instance->processDefinition->family_uuid), 404);
        $isMonitorView = $instance->started_by !== $request->user()->id;

        try {
            $this->synchronizeInstanceStatus($instance, $flowable);
        } catch (ConnectionException|RequestException|RuntimeException $exception) {
            report($exception);
        }

        $currentActivities = [];
        $activityLookupAvailable = $instance->status !== 'running';

        if ($instance->status === 'running' && filled($instance->flowable_process_instance_id)) {
            try {
                $engineTasks = $flowable->tasksForProcessInstance($instance->flowable_process_instance_id);
                $assignments = $instance->processDefinition->task_group_assignments ?? [];
                $groupIds = collect($assignments)->values()->map(fn ($id): int => (int) $id)->filter()->unique()->values();
                $groups = ProcessGroup::query()->whereIn('id', $groupIds)->get()->keyBy('id');
                $userAssignments = $instance->processDefinition->task_user_assignments ?? [];
                $currentAssigneeIds = collect($engineTasks)
                    ->map(function (array $task): ?int {
                        return preg_match('/^flowcore_user_(\d+)$/', (string) ($task['assignee'] ?? ''), $matches)
                            ? (int) $matches[1]
                            : null;
                    })
                    ->filter()
                    ->all();
                $assignedUserIds = collect(array_values($userAssignments))->merge($currentAssigneeIds)->unique()->values();
                $assignedUsers = User::query()->whereIn('id', $assignedUserIds)->get()->keyBy('id');
                $taskIds = collect($engineTasks)->pluck('id')->filter(fn ($id) => is_string($id))->values();
                $delegationTransfers = TaskDelegationTransfer::query()
                    ->with('originalUser')
                    ->whereIn('flowable_task_id', $taskIds)
                    ->get()
                    ->keyBy('flowable_task_id');

                $currentActivities = collect($engineTasks)
                    ->filter(fn (array $task): bool => is_string($task['id'] ?? null))
                    ->map(function (array $task) use ($assignments, $groups, $userAssignments, $assignedUsers, $delegationTransfers): array {
                        $taskKey = $task['taskDefinitionKey'] ?? null;
                        $groupId = is_string($taskKey) ? ($assignments[$taskKey] ?? null) : null;
                        $group = is_numeric($groupId) ? $groups->get((int) $groupId) : null;
                        $userId = is_string($taskKey) ? ($userAssignments[$taskKey] ?? null) : null;
                        $assignedUser = is_numeric($userId) ? $assignedUsers->get((int) $userId) : null;
                        $assigneeId = preg_match('/^flowcore_user_(\d+)$/', (string) ($task['assignee'] ?? ''), $matches)
                            ? (int) $matches[1]
                            : null;
                        $claimingUser = $group && $assigneeId ? $assignedUsers->get($assigneeId) : null;
                        $delegationTransfer = $delegationTransfers->get($task['id']);
                        $currentAssignee = $assigneeId ? $assignedUsers->get($assigneeId) : null;
                        $stageTiming = self::stageTiming($task['createTime'] ?? null);

                        return [
                            'name' => $task['name'] ?? 'Atividade em andamento',
                            'group' => $group?->name ?? ($assignedUser ? $assignedUser->name : null),
                            'state' => filled($task['assignee'] ?? null) ? 'Em atendimento' : ($assignedUser ? 'Aguardando usuário' : 'Aguardando o grupo'),
                            'claimed_by' => ($claimingUser ?? ($delegationTransfer ? $currentAssignee : null))?->name,
                            'delegated_from' => $delegationTransfer?->originalUser?->name,
                            'elapsed' => $stageTiming['elapsed'] ?? null,
                            'started_at' => $stageTiming['started_at'] ?? null,
                        ];
                    })
                    ->values()
                    ->all();
                $activityLookupAvailable = true;
            } catch (ConnectionException|RequestException|RuntimeException $exception) {
                report($exception);
            }
        }

        $decisionHistory = $instance->decisions->map(function ($decision) use ($instance): array {
            $formData = $decision->form_data ?? [];
            $returnTaskIds = Arr::wrap($formData['return_to'] ?? []);
            $availableReturnTasks = ProcessTaskAssignmentController::userTasks($instance->processDefinition->bpmn_xml ?? '');

            return [
                'decision' => $decision,
                'field_labels' => collect($instance->processDefinition->task_form_schemas[$decision->task_definition_key]['fields'] ?? [])->keyBy('key'),
                'return_task' => collect($returnTaskIds)
                    ->map(fn ($taskId) => $availableReturnTasks[$taskId]['name'] ?? $taskId)
                    ->filter(fn ($name): bool => is_string($name) && $name !== '')
                    ->join(', '),
                'return_task_count' => count($returnTaskIds),
            ];
        });

        return view('portal.request', [
            'instance' => $instance,
            'currentActivities' => $currentActivities,
            'activityLookupAvailable' => $activityLookupAvailable,
            'decisionHistory' => $decisionHistory,
            'isMonitorView' => $isMonitorView,
        ]);
    }

    /** @return array{elapsed: string, started_at: string}|null */
    private static function stageTiming(mixed $createTime): ?array
    {
        if (! is_string($createTime) || trim($createTime) === '') {
            return null;
        }

        try {
            $startedAt = Carbon::parse($createTime);
            $elapsedSeconds = max(0, now()->getTimestamp() - $startedAt->getTimestamp());
        } catch (\Throwable) {
            return null;
        }

        $days = intdiv($elapsedSeconds, 86400);
        $hours = intdiv($elapsedSeconds % 86400, 3600);
        $minutes = intdiv($elapsedSeconds % 3600, 60);
        $parts = [];

        if ($days > 0) {
            $parts[] = $days.' '.($days === 1 ? 'dia' : 'dias');
        }
        if ($hours > 0) {
            $parts[] = $hours.' h';
        }
        if ($minutes > 0 && $days === 0) {
            $parts[] = $minutes.' min';
        }

        return [
            'elapsed' => $parts === [] ? 'menos de 1 min' : implode(' e ', $parts),
            'started_at' => $startedAt->setTimezone(config('app.display_timezone'))->format('d/m/Y H:i'),
        ];
    }

    private function synchronizeInstanceStatus(ProcessInstance $instance, FlowableClient $flowable): void
    {
        if ($instance->status !== 'running' || blank($instance->flowable_process_instance_id)) {
            return;
        }

        $engineStatus = $flowable->processInstanceStatus($instance->flowable_process_instance_id);

        if (in_array($engineStatus, ['running', 'completed', 'cancelled'], true)) {
            ProcessInstance::query()
                ->whereKey($instance->id)
                ->where('status', 'running')
                ->update([
                    'status' => $engineStatus,
                    'flowable_status_checked_at' => now(),
                ]);

            $instance->refresh();
        }
    }

    private function ensureAccessible(Request $request, ProcessDefinition $process): void
    {
        abort_unless($process->status === 'published'
            && $request->user()->accessibleProcesses()->wherePivot('can_view', true)->whereKey($process->id)->exists(), 404);
    }

    private function ensureCanStart(Request $request, ProcessDefinition $process): void
    {
        abort_unless($process->status === 'published'
            && $process->is_active
            && $request->user()->role !== 'master'
            && $request->user()->accessibleProcesses()->wherePivot('can_start', true)->whereKey($process->id)->exists(), 404);
    }

    public static function flowableAssignee(int $userId): string
    {
        return "flowcore_user_{$userId}";
    }

    private function hasTaskGroupAssignments(ProcessDefinition $process): bool
    {
        $userTasks = ProcessTaskAssignmentController::userTasks($process->bpmn_xml ?? '');
        $assignments = array_merge($process->task_group_assignments ?? [], $process->task_user_assignments ?? []);

        if ($userTasks === []) {
            return true;
        }

        if (count($userTasks) !== count($assignments)) {
            return false;
        }

        foreach (array_keys($userTasks) as $taskId) {
            if (! isset($assignments[$taskId])) {
                return false;
            }
        }

        return true;
    }
}
