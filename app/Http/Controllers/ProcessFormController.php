<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\DropdownList;
use App\Models\ProcessFamilyMonitor;
use App\Models\ProcessDefinition;
use App\Models\ProcessGroup;
use App\Models\User;
use App\Support\FormFieldCalculation;
use App\Support\FormVisibilityRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class ProcessFormController extends Controller
{
    public function edit(ProcessDefinition $process): View
    {
        $fields = $process->form_schema ?? [];
        $usedListIds = collect($fields)->pluck('option_list_id')->filter()->map(fn ($id): int => (int) $id)->all();
        $optionLists = DropdownList::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $usedListIds))
            ->orderBy('name')
            ->get();
        $monitorAssignments = ProcessFamilyMonitor::query()
            ->where('family_uuid', $process->family_uuid)
            ->get();

        return view('processes.form-builder', [
            'process' => $process,
            'fields' => $fields,
            'optionLists' => $optionLists,
            'monitoringEnabled' => $monitorAssignments->isNotEmpty(),
            'monitorUserIds' => $monitorAssignments->pluck('user_id')->filter()->map(fn ($id): int => (int) $id)->all(),
            'monitorGroupIds' => $monitorAssignments->pluck('process_group_id')->filter()->map(fn ($id): int => (int) $id)->all(),
            'monitorUsers' => User::query()->where('is_active', true)->where('role', '!=', 'master')->orderBy('name')->get(['id', 'name', 'email']),
            'monitorGroups' => ProcessGroup::query()->withCount('users')->orderBy('name')->get(['id', 'name', 'description']),
            'readOnly' => $process->status !== 'draft',
        ]);
    }

    public function updateMonitoring(Request $request, ProcessDefinition $process): RedirectResponse
    {
        $data = $request->validate([
            'monitoring_enabled' => ['nullable', 'boolean'],
            'monitoring_user_ids' => ['nullable', 'array'],
            'monitoring_user_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
            'monitoring_group_ids' => ['nullable', 'array'],
            'monitoring_group_ids.*' => ['required', 'integer', 'distinct', 'exists:process_groups,id'],
        ]);

        $enabled = (bool) ($data['monitoring_enabled'] ?? false);
        $userIds = $enabled ? array_map('intval', $data['monitoring_user_ids'] ?? []) : [];
        $groupIds = $enabled ? array_map('intval', $data['monitoring_group_ids'] ?? []) : [];

        if ($enabled && $userIds === [] && $groupIds === []) {
            return back()->withErrors(['monitoring_access' => 'Selecione pelo menos um usuário ou grupo para acompanhar as solicitações.'])->withInput();
        }

        $users = User::query()
            ->whereIn('id', $userIds)
            ->where('is_active', true)
            ->where('role', '!=', 'master')
            ->orderBy('name')
            ->get(['id', 'name']);
        $groups = ProcessGroup::query()->whereIn('id', $groupIds)->orderBy('name')->get(['id', 'name']);

        if ($users->count() !== count($userIds)) {
            return back()->withErrors(['monitoring_access' => 'A lista contém uma conta inativa ou sem permissão para receber este acesso.'])->withInput();
        }
        if ($groups->count() !== count($groupIds)) {
            return back()->withErrors(['monitoring_access' => 'A lista contém um grupo que não está mais disponível.'])->withInput();
        }

        $previous = ProcessFamilyMonitor::query()
            ->with(['user:id,name', 'group:id,name'])
            ->where('family_uuid', $process->family_uuid)
            ->get();
        $previousUserIds = $previous->pluck('user_id')->filter()->map(fn ($id): int => (int) $id)->sort()->values()->all();
        $previousGroupIds = $previous->pluck('process_group_id')->filter()->map(fn ($id): int => (int) $id)->sort()->values()->all();
        sort($userIds);
        sort($groupIds);

        DB::transaction(function () use ($process, $request, $users, $groups, $userIds, $groupIds, $previousUserIds, $previousGroupIds): void {
            ProcessFamilyMonitor::query()->where('family_uuid', $process->family_uuid)->delete();

            foreach ($userIds as $userId) {
                ProcessFamilyMonitor::query()->create(['family_uuid' => $process->family_uuid, 'user_id' => $userId]);
            }
            foreach ($groupIds as $groupId) {
                ProcessFamilyMonitor::query()->create(['family_uuid' => $process->family_uuid, 'process_group_id' => $groupId]);
            }

            if ($previousUserIds !== $userIds || $previousGroupIds !== $groupIds) {
                AuditEvent::query()->create([
                    'actor_id' => $request->user()->id,
                    'actor_name' => $request->user()->name,
                    'action' => 'process.monitoring.updated',
                    'subject' => "{$process->name} · acompanhamento gerencial",
                    'details' => [
                        'family_uuid' => $process->family_uuid,
                        'users' => $users->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->values()->all(),
                        'groups' => $groups->map(fn (ProcessGroup $group): array => ['id' => $group->id, 'name' => $group->name])->values()->all(),
                    ],
                ]);
            }
        });

        return redirect()->route('master.processes.form.edit', $process)->with('status', $userIds === [] && $groupIds === []
            ? 'Acompanhamento gerencial desativado para este processo.'
            : 'Acompanhamento gerencial salvo para todas as versões deste processo.');
    }

    public function update(Request $request, ProcessDefinition $process): RedirectResponse
    {
        abort_unless($process->status === 'draft', 409, 'O formulário de uma versão publicada é imutável.');

        $validator = Validator::make($request->all(), [
            'fields' => ['required', 'array', 'min:1', 'max:30'],
            'fields.*.key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,49}$/', 'not_in:idempotency_key,_token,_method', 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', 'in:text,textarea,number,date,select,multiselect,user,group,calculated,boolean,file'],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.options' => ['nullable', 'string', 'max:2000'],
            'fields.*.option_list_id' => ['nullable', 'integer', 'exists:dropdown_lists,id'],
            'fields.*.calculation' => ['nullable', 'array'],
            'fields.*.calculation.left' => ['nullable', 'string', 'max:50'],
            'fields.*.calculation.right' => ['nullable', 'string', 'max:50'],
            'fields.*.calculation.operation' => ['nullable', 'in:add,subtract,multiply,divide'],
            'fields.*.visible_when_mode' => ['nullable', 'in:always,hidden_unless,shown_unless'],
            'fields.*.visible_when_match' => ['nullable', 'in:all,any'],
            'fields.*.conditions' => ['nullable', 'array', 'max:10'],
            'fields.*.conditions.*.field' => ['nullable', 'string', 'max:50'],
            'fields.*.conditions.*.operator' => ['nullable', 'in:eq,neq,contains,not_contains'],
            'fields.*.conditions.*.value' => ['nullable', 'string', 'max:255'],
        ]);

        $previousListIds = collect($process->form_schema ?? [])
            ->pluck('option_list_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->all();

        $validator->after(function ($validator) use ($request, $previousListIds): void {
            $fields = (array) $request->input('fields', []);
            FormVisibilityRule::validateFields($fields, 'fields', function (string $key, string $message) use ($validator): void {
                $validator->errors()->add($key, $message);
            });

            foreach ($fields as $index => $field) {
                if (! is_array($field)) {
                    continue;
                }

                if (in_array($field['type'] ?? null, ['select', 'multiselect'], true)) {
                    $listId = is_numeric($field['option_list_id'] ?? null) ? (int) $field['option_list_id'] : 0;
                    if ($listId > 0) {
                        $optionList = DropdownList::query()->find($listId);
                        if (! $optionList || (! $optionList->is_active && ! in_array($listId, $previousListIds, true))) {
                            $validator->errors()->add("fields.{$index}.option_list_id", 'Selecione uma lista ativa do cadastro.');
                            $options = [];
                        } else {
                            $options = $optionList->options ?? [];
                        }
                    } else {
                        $options = preg_split('/\R/u', trim((string) ($field['options'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                        $options = array_values(array_unique(array_map('trim', $options)));
                    }

                    if (count($options) < 2 || collect($options)->contains(fn ($option): bool => ! is_string($option) || mb_strlen($option) > 100)) {
                        $validator->errors()->add("fields.{$index}.options", 'Informe pelo menos duas opções, uma por linha, com até 100 caracteres cada.');
                    }
                }

                if (($field['type'] ?? null) === 'calculated') {
                    $formula = $field['calculation'] ?? [];
                    foreach (['left', 'right'] as $operand) {
                        $key = $formula[$operand] ?? null;
                        $sourceIndex = null;
                        $sourceType = null;
                        foreach ($fields as $candidateIndex => $candidate) {
                            if (is_array($candidate) && ($candidate['key'] ?? null) === $key) {
                                $sourceIndex = $candidateIndex;
                                $sourceType = $candidate['type'] ?? null;
                                break;
                            }
                        }
                        if (! is_string($key) || $key === '' || $sourceIndex === null || $sourceIndex >= $index || $sourceType !== 'number') {
                            $validator->errors()->add("fields.{$index}.calculation.{$operand}", 'Selecione um campo numérico anterior.');
                        }
                    }
                    if (! in_array($formula['operation'] ?? null, ['add', 'subtract', 'multiply', 'divide'], true)) {
                        $validator->errors()->add("fields.{$index}.calculation.operation", 'Escolha uma operação válida.');
                    }
                }
            }
        });

        $data = $validator->validate();
        $fields = collect($data['fields'])->map(function (array $field): array {
            $normalized = [
                'key' => $field['key'],
                'label' => trim($field['label']),
                'type' => $field['type'],
                'required' => (bool) ($field['required'] ?? false),
            ];

            if (in_array($field['type'], ['select', 'multiselect'], true)) {
                $listId = is_numeric($field['option_list_id'] ?? null) ? (int) $field['option_list_id'] : 0;
                if ($listId > 0) {
                    $optionList = DropdownList::query()->findOrFail($listId);
                    $normalized['options'] = $optionList->options ?? [];
                    $normalized['option_list_id'] = $optionList->id;
                } else {
                    $options = preg_split('/\R/u', trim((string) ($field['options'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $normalized['options'] = array_values(array_unique(array_map('trim', $options)));
                }
            }

            if ($field['type'] === 'calculated') {
                $normalized['calculation'] = [
                    'left' => $field['calculation']['left'],
                    'operation' => $field['calculation']['operation'],
                    'right' => $field['calculation']['right'],
                ];
            }

            if ($condition = FormVisibilityRule::normalize($field)) {
                $normalized['visible_when'] = $condition;
            }

            return $normalized;
        })->values()->all();

        $previousFields = $process->form_schema ?? [];
        DB::transaction(function () use ($process, $request, $previousFields, $fields): void {
            $process->forceFill([
                'form_schema' => $fields,
                'updated_by' => $request->user()->id,
            ])->save();

            if ($previousFields !== $fields) {
                AuditEvent::query()->create([
                    'actor_id' => $request->user()->id,
                    'actor_name' => $request->user()->name,
                    'action' => 'process.form.updated',
                    'subject' => "{$process->name} · V{$process->version}",
                    'details' => ['previous_fields' => $previousFields, 'fields' => $fields],
                ]);
            }
        });

        return redirect()->route('master.processes.form.edit', $process)->with('status', 'Formulário salvo. Ele será publicado junto com esta versão do processo.');
    }
}
