<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\DropdownList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DropdownListController extends Controller
{
    public function index(Request $request): View
    {
        $query = DropdownList::query()->orderBy('name');
        $term = trim((string) $request->query('q', ''));
        $status = $request->query('status', 'all');

        if ($term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'archived') {
            $query->where('is_active', false);
        } else {
            $status = 'all';
        }

        return view('dropdown-lists.index', [
            'lists' => $query->paginate(20)->withQueryString(),
            'term' => $term,
            'status' => $status,
            'totalCount' => DropdownList::query()->count(),
            'activeCount' => DropdownList::query()->where('is_active', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);

        DB::transaction(function () use ($request, $data): void {
            $list = DropdownList::query()->create([
                'name' => trim($data['name']),
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'options' => $this->normalizeOptions($data['options']),
                'is_active' => true,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->recordAudit($request, 'dropdown-list.created', $list, [
                'options_count' => count($list->options),
            ]);
        });

        return redirect()->route('master.dropdown-lists.index')->with('status', 'Lista suspensa cadastrada.');
    }

    public function update(Request $request, DropdownList $list): RedirectResponse
    {
        $data = $this->validatedData($request, $list);

        DB::transaction(function () use ($request, $data, $list): void {
            $previous = [
                'name' => $list->name,
                'description' => $list->description,
                'options' => $list->options,
            ];

            $list->forceFill([
                'name' => trim($data['name']),
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'options' => $this->normalizeOptions($data['options']),
                'updated_by' => $request->user()->id,
            ])->save();

            $this->recordAudit($request, 'dropdown-list.updated', $list, [
                'previous' => $previous,
                'options_count' => count($list->options),
            ]);
        });

        return redirect()->route('master.dropdown-lists.index', $request->only(['q', 'status', 'page']))
            ->with('status', "Lista {$list->name} atualizada.");
    }

    public function updateStatus(Request $request, DropdownList $list): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $wasActive = $list->is_active;
        $list->forceFill([
            'is_active' => (bool) $data['is_active'],
            'updated_by' => $request->user()->id,
        ])->save();

        $this->recordAudit($request, $list->is_active ? 'dropdown-list.activated' : 'dropdown-list.archived', $list, [
            'was_active' => $wasActive,
            'is_active' => $list->is_active,
        ]);

        return redirect()->route('master.dropdown-lists.index', $request->only(['q', 'status', 'page']))
            ->with('status', $list->is_active ? "Lista {$list->name} ativada." : "Lista {$list->name} arquivada.");
    }

    /** @return array{name: string, description?: ?string, options: string} */
    private function validatedData(Request $request, ?DropdownList $list = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name', ''))]);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120', Rule::unique('dropdown_lists', 'name')->ignore($list?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'options' => ['required', 'string', 'max:20000'],
        ]);

        $validator->after(function ($validator) use ($request): void {
            $options = $this->normalizeOptions((string) $request->input('options', ''));
            if (count($options) < 2) {
                $validator->errors()->add('options', 'Informe pelo menos duas opções diferentes, uma por linha.');
            }
            if (count($options) > 200) {
                $validator->errors()->add('options', 'Cada lista pode ter no máximo 200 opções.');
            }
            if (collect($options)->contains(fn (string $option): bool => mb_strlen($option) > 100)) {
                $validator->errors()->add('options', 'Cada opção pode ter até 100 caracteres.');
            }
            if (count(array_unique(array_map(fn (string $option): string => mb_strtolower($option), $options))) !== count($options)) {
                $validator->errors()->add('options', 'Remova opções repetidas. A comparação ignora maiúsculas e minúsculas.');
            }
        });

        return $validator->validate();
    }

    /** @return array<int, string> */
    private function normalizeOptions(string $value): array
    {
        $lines = preg_split('/\R/u', $value) ?: [];

        return array_values(array_filter(array_map(
            static fn (string $line): string => trim($line),
            $lines,
        ), static fn (string $line): bool => $line !== ''));
    }

    /** @param array<string, mixed> $details */
    private function recordAudit(Request $request, string $action, DropdownList $list, array $details): void
    {
        AuditEvent::query()->create([
            'actor_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'action' => $action,
            'subject' => $list->name,
            'details' => $details,
        ]);
    }
}
