@php($fieldNamePrefix = $namePrefix ?? 'fields')
@php($fieldErrorPrefix = $errorPrefix ?? 'fields')
@php($savedCondition = $field['visible_when'] ?? [])
@php($legacyCondition = is_array($savedCondition) && isset($savedCondition['field']))
@php($conditionMode = old("{$fieldErrorPrefix}.{$index}.visible_when_mode", $legacyCondition ? 'hidden_unless' : ($savedCondition['mode'] ?? 'always')))
@php($conditionMatch = old("{$fieldErrorPrefix}.{$index}.visible_when_match", $savedCondition['match'] ?? 'all'))
@php($conditionRows = $legacyCondition ? [['field' => $savedCondition['field'], 'operator' => 'eq', 'value' => $savedCondition['equals'] ?? '']] : ($savedCondition['conditions'] ?? []))
@php($conditionRows = old("{$fieldErrorPrefix}.{$index}.conditions", $conditionRows ?: [['field' => '', 'operator' => 'eq', 'value' => '']]))
<fieldset class="fc-form-field-card" data-form-field data-form-index="{{ $index }}" data-field-key-value="{{ $field['key'] ?? '' }}">
    <div class="fc-form-field-heading">
        <button type="button" class="fc-form-field-toggle" data-toggle-form-field aria-expanded="false">
            <span class="fc-form-field-toggle-icon" aria-hidden="true">⌄</span>
            <span class="fc-form-field-summary"><strong data-field-summary-label>{{ $field['label'] ?? 'Novo campo' }}</strong><small data-field-summary-meta>{{ filled($field['key'] ?? null) ? $field['key'] : 'Defina um identificador' }} · {{ ($field['type'] ?? 'text') }}</small></span>
            <span class="fc-form-field-summary-badges"><span data-field-summary-required @if (! ($field['required'] ?? false)) hidden @endif>Obrigatório</span><span data-field-summary-condition @if (($conditionMode ?? 'always') === 'always') hidden @endif>Com condição</span></span>
        </button>
        <button type="button" class="fc-button fc-button-secondary" data-remove-field>Remover</button>
    </div>
    <div class="fc-form-field-content" data-form-field-content hidden>
    <div class="fc-form-field-grid">
        <label class="fc-form-field"><span>Identificador (sem espaços)</span><input name="{{ $fieldNamePrefix }}[{{ $index }}][key]" value="{{ $field['key'] ?? '' }}" placeholder="centro_custo" pattern="[a-z][a-z0-9_]{0,49}" data-field-key><small>Use letras minúsculas, números e _.</small></label>
        <label class="fc-form-field"><span>Nome exibido</span><input name="{{ $fieldNamePrefix }}[{{ $index }}][label]" value="{{ $field['label'] ?? '' }}" placeholder="Centro de custo" maxlength="100" data-field-label></label>
        <label class="fc-form-field"><span>Tipo de campo</span><select name="{{ $fieldNamePrefix }}[{{ $index }}][type]" data-field-type>
            @foreach (['text' => 'Texto curto', 'textarea' => 'Texto longo', 'number' => 'Número', 'date' => 'Data', 'select' => 'Lista de opções', 'multiselect' => 'Seleção múltipla', 'user' => 'Usuário', 'group' => 'Grupo', 'calculated' => 'Número calculado', 'boolean' => 'Sim ou não', 'file' => 'Anexo'] as $value => $label)
                <option value="{{ $value }}" @selected(($field['type'] ?? 'text') === $value)>{{ $label }}</option>
            @endforeach
        </select></label>
        @if ($allowFormCards ?? false)
            <label class="fc-form-field fc-form-card-assignment"><span>Card de organização</span><select name="{{ $fieldNamePrefix }}[{{ $index }}][form_card]" data-form-card-select><option value="">Sem card</option>@foreach (($formCards ?? []) as $formCard)@php($formCardName = is_array($formCard) ? ($formCard['name'] ?? '') : $formCard)<option value="{{ $formCardName }}" @selected(($field['form_card'] ?? '') === $formCardName)>{{ $formCardName }}</option>@endforeach</select><small>O card organiza o formulário e pode ter condição própria de exibição.</small></label>
        @endif
        @if ($allowDropdownLists ?? false)
            <label class="fc-form-field fc-form-option-list" data-field-option-list @if (! in_array(($field['type'] ?? 'text'), ['select', 'multiselect'], true)) hidden @endif>
                <span>Lista cadastrada <span>(opcional)</span></span>
                <select name="{{ $fieldNamePrefix }}[{{ $index }}][option_list_id]" data-option-list>
                    <option value="">Digitar opções manualmente</option>
                    @foreach (($optionLists ?? collect()) as $optionList)
                        <option value="{{ $optionList->id }}" @selected((string) ($field['option_list_id'] ?? '') === (string) $optionList->id)>{{ $optionList->name }}{{ $optionList->is_active ? '' : ' · arquivada' }}</option>
                    @endforeach
                </select>
                <small>As opções serão copiadas para este formulário quando você salvar.</small>
            </label>
        @endif
        <label class="fc-form-required"><input type="checkbox" name="{{ $fieldNamePrefix }}[{{ $index }}][required]" value="1" data-field-required @checked($field['required'] ?? false)> Obrigatório</label>
        @if ($allowEditability ?? false)
            <input type="hidden" name="{{ $fieldNamePrefix }}[{{ $index }}][editable]" value="0">
            <label class="fc-form-required"><input type="checkbox" name="{{ $fieldNamePrefix }}[{{ $index }}][editable]" value="1" @checked($field['editable'] ?? true)> Pode editar nesta etapa</label>
            <small class="fc-field-editability-hint">Se desmarcado, usa o valor com o mesmo identificador enviado na solicitação ou em uma etapa anterior.</small>
        @endif
        <label class="fc-form-field fc-form-field-options" data-field-options @if (! in_array(($field['type'] ?? 'text'), ['select', 'multiselect'], true) || filled($field['option_list_id'] ?? null)) hidden @endif><span>Opções manuais (uma por linha)</span><textarea name="{{ $fieldNamePrefix }}[{{ $index }}][options]" rows="4" maxlength="2000" placeholder="Operações&#10;Financeiro&#10;Tecnologia">{{ is_array($field['options'] ?? null) ? implode("\n", $field['options']) : ($field['options'] ?? '') }}</textarea></label>
        <div class="fc-form-field fc-form-source-note" data-field-source-note @if (! in_array(($field['type'] ?? 'text'), ['user', 'group'], true)) hidden @endif><span>Origem das opções</span><small data-field-source-copy>As opções vêm dos cadastros ativos do sistema.</small></div>
        @php($calculation = $field['calculation'] ?? [])
        <div class="fc-form-calculation" data-field-calculation @if (($field['type'] ?? 'text') !== 'calculated') hidden @endif>
            <label class="fc-form-field"><span>Primeiro número</span><select name="{{ $fieldNamePrefix }}[{{ $index }}][calculation][left]" data-calculation-source data-calculation-left><option value="">Selecione um campo numérico anterior</option>@if (filled($calculation['left'] ?? null))<option value="{{ $calculation['left'] }}" selected>{{ $calculation['left'] }}</option>@endif</select></label>
            <label class="fc-form-field"><span>Operação</span><select name="{{ $fieldNamePrefix }}[{{ $index }}][calculation][operation]" data-calculation-operation><option value="add" @selected(($calculation['operation'] ?? 'add') === 'add')>Somar (+)</option><option value="subtract" @selected(($calculation['operation'] ?? '') === 'subtract')>Subtrair (−)</option><option value="multiply" @selected(($calculation['operation'] ?? '') === 'multiply')>Multiplicar (×)</option><option value="divide" @selected(($calculation['operation'] ?? '') === 'divide')>Dividir (÷)</option></select></label>
            <label class="fc-form-field"><span>Segundo número</span><select name="{{ $fieldNamePrefix }}[{{ $index }}][calculation][right]" data-calculation-source data-calculation-right><option value="">Selecione um campo numérico anterior</option>@if (filled($calculation['right'] ?? null))<option value="{{ $calculation['right'] }}" selected>{{ $calculation['right'] }}</option>@endif</select></label>
            <small>O resultado é calculado no formulário e conferido novamente ao salvar.</small>
        </div>
    </div>
    <section class="fc-visibility-rules" data-visibility-rules>
        <label class="fc-form-field"><span>Condições de exibição do campo</span>
            <select name="{{ $fieldNamePrefix }}[{{ $index }}][visible_when_mode]" data-condition-mode>
                <option value="always" @selected($conditionMode === 'always')>Sempre exibido</option>
                <option value="hidden_unless" @selected($conditionMode === 'hidden_unless')>Escondido a menos que</option>
                <option value="shown_unless" @selected($conditionMode === 'shown_unless')>Exibido a menos que</option>
            </select>
        </label>
        <div data-condition-editor @if ($conditionMode === 'always') hidden @endif>
            <div class="fc-condition-match"><label class="fc-form-field"><span>Combinar condições</span><select name="{{ $fieldNamePrefix }}[{{ $index }}][visible_when_match]" data-condition-match><option value="all" @selected($conditionMatch === 'all')>AND — todas</option><option value="any" @selected($conditionMatch === 'any')>OR — qualquer uma</option></select></label></div>
            <div class="fc-condition-list" data-condition-list>
                @foreach ($conditionRows as $conditionIndex => $condition)
                    <div class="fc-condition-row" data-condition-row>
                        <label class="fc-form-field"><span>Campo anterior</span><div class="fc-condition-field-picker" data-condition-field-picker>
                            <button type="button" class="fc-condition-field-trigger" data-field-picker-toggle aria-expanded="false"><span data-field-picker-label>Selecione um campo</span><span aria-hidden="true">⌄</span></button>
                            <div class="fc-condition-field-menu" data-field-picker-menu hidden><input type="search" placeholder="Pesquisar campo" aria-label="Pesquisar campo" data-field-picker-search><div data-field-picker-options role="listbox"></div></div>
                            <select class="fc-condition-field-native" name="{{ $fieldNamePrefix }}[{{ $index }}][conditions][{{ $conditionIndex }}][field]" data-condition-field-select data-selected-field="{{ $condition['field'] ?? '' }}" aria-label="Campo anterior"><option value="">Selecione um campo</option></select>
                        </div></label>
                        <label class="fc-form-field"><span>Operador</span><select name="{{ $fieldNamePrefix }}[{{ $index }}][conditions][{{ $conditionIndex }}][operator]"><option value="eq" @selected(($condition['operator'] ?? 'eq') === 'eq')>Igual a (=)</option><option value="neq" @selected(($condition['operator'] ?? '') === 'neq')>Diferente de (≠)</option><option value="contains" @selected(($condition['operator'] ?? '') === 'contains')>Contém</option><option value="not_contains" @selected(($condition['operator'] ?? '') === 'not_contains')>Não contém</option></select></label>
                        <label class="fc-form-field"><span>Valor</span><input name="{{ $fieldNamePrefix }}[{{ $index }}][conditions][{{ $conditionIndex }}][value]" value="{{ $condition['value'] ?? '' }}" maxlength="255" placeholder="Informe o valor"></label>
                        <button type="button" class="fc-button fc-button-secondary fc-condition-remove" data-remove-condition aria-label="Remover condição">−</button>
                        @foreach (['field', 'operator', 'value'] as $conditionErrorField)
                            @error("{$fieldErrorPrefix}.{$index}.conditions.{$conditionIndex}.{$conditionErrorField}") <small class="fc-form-error">{{ $message }}</small> @enderror
                        @endforeach
                    </div>
                @endforeach
            </div>
            <button type="button" class="fc-button fc-button-secondary" data-add-condition>+ Adicionar condição</button>
        </div>
    </section>
    @foreach (['key', 'label', 'type', 'required', 'options', 'option_list_id', 'visible_when_mode', 'visible_when_match'] as $errorField)
        @error("{$fieldErrorPrefix}.{$index}.{$errorField}") <small class="fc-form-error">{{ $message }}</small> @enderror
    @endforeach
    @foreach (['left', 'right', 'operation'] as $calculationErrorField)
        @error("{$fieldErrorPrefix}.{$index}.calculation.{$calculationErrorField}") <small class="fc-form-error">{{ $message }}</small> @enderror
    @endforeach
    @error("{$fieldErrorPrefix}.{$index}.conditions") <small class="fc-form-error">{{ $message }}</small> @enderror
    </div>
</fieldset>
