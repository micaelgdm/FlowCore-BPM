document.querySelectorAll('[data-form-fields]').forEach((fieldList) => {
    const wrapper = fieldList.closest('[data-field-builder]') || fieldList.parentElement;
    const template = wrapper.querySelector('[data-form-field-template]') || document.querySelector('#form-field-template');
    const addButton = wrapper.querySelector('[data-add-form-field]') || document.querySelector('#add-form-field');

    const existingIndices = [...fieldList.querySelectorAll('[data-form-index]')]
        .map((field) => Number.parseInt(field.dataset.formIndex, 10))
        .filter(Number.isInteger);
    let nextIndex = existingIndices.length ? Math.max(...existingIndices) + 1 : 0;
    let nextConditionIndex = [...fieldList.querySelectorAll('[name*="[conditions]"]')]
        .map((input) => Number.parseInt(input.name.match(/\[conditions\]\[(\d+)\]/)?.[1] ?? '', 10))
        .filter(Number.isInteger)
        .reduce((max, index) => Math.max(max, index + 1), 0);
    const cardsEnabled = fieldList.hasAttribute('data-form-cards');
    let formCards = [];
    try {
        formCards = cardsEnabled ? JSON.parse(fieldList.dataset.formCardNames || '[]').map((item) => {
            const card = typeof item === 'string' ? { name: item } : item;
            const condition = card.visible_when || {};
            return {
                name: card.name || '',
                visible_when_mode: card.visible_when_mode || condition.mode || 'always',
                visible_when_match: card.visible_when_match || condition.match || 'all',
                conditions: Array.isArray(card.conditions) ? card.conditions : (Array.isArray(condition.conditions) ? condition.conditions : []),
            };
        }) : [];
    } catch {
        formCards = [];
    }
    const cardInputs = fieldList.querySelector('[data-form-card-inputs]');
    const cardNameInput = wrapper.querySelector('[data-new-form-card]');
    const addCardButton = wrapper.querySelector('[data-add-form-card]');

    const updateOptionsVisibility = (field) => {
        const selector = field.querySelector('[data-field-type]');
        const options = field.querySelector('[data-field-options]');
        const optionList = field.querySelector('[data-field-option-list]');
        const optionListSelect = field.querySelector('[data-option-list]');
        const sourceNote = field.querySelector('[data-field-source-note]');
        const sourceCopy = field.querySelector('[data-field-source-copy]');
        const calculation = field.querySelector('[data-field-calculation]');
        const supportsOptions = ['select', 'multiselect'].includes(selector?.value);
        if (selector && options) options.hidden = !supportsOptions || Boolean(optionListSelect?.value);
        if (selector && optionList) optionList.hidden = !supportsOptions;
        if (selector && sourceNote) sourceNote.hidden = !['user', 'group'].includes(selector.value);
        if (selector && sourceCopy) sourceCopy.textContent = selector.value === 'user'
            ? 'As opções vêm dos usuários ativos.'
            : 'As opções vêm dos grupos cadastrados.';
        if (selector && calculation) calculation.hidden = selector.value !== 'calculated';
    };

    const updateConditionVisibility = (field) => {
        const editor = field.querySelector('[data-condition-editor]');
        const mode = field.querySelector('[data-condition-mode]');
        if (editor && mode) editor.hidden = mode.value === 'always';
    };

    const updateConditionLimit = (field) => {
        const count = field.querySelectorAll('[data-condition-row]').length;
        const button = field.querySelector('[data-add-condition]');
        if (button) {
            button.disabled = count >= 10;
            button.title = count >= 10 ? 'Limite de 10 condições por campo.' : '';
        }
    };

    const summarizeField = (field) => {
        const key = field.querySelector('[data-field-key]')?.value.trim() || '';
        const label = field.querySelector('[data-field-label]')?.value.trim() || '';
        const type = field.querySelector('[data-field-type]')?.selectedOptions[0]?.textContent.trim() || 'Campo';
        const required = Boolean(field.querySelector('[data-field-required]')?.checked);
        const conditional = (field.querySelector('[data-condition-mode]')?.value || 'always') !== 'always';
        const labelNode = field.querySelector('[data-field-summary-label]');
        const metaNode = field.querySelector('[data-field-summary-meta]');
        const requiredNode = field.querySelector('[data-field-summary-required]');
        const conditionalNode = field.querySelector('[data-field-summary-condition]');
        if (labelNode) labelNode.textContent = label || 'Novo campo';
        if (metaNode) metaNode.textContent = `${key || 'Defina um identificador'} · ${type}`;
        if (requiredNode) requiredNode.hidden = !required;
        if (conditionalNode) conditionalNode.hidden = !conditional;
        field.dataset.fieldKeyValue = key;
    };

    const syncFormCards = () => {
        if (!cardsEnabled) return;
        if (cardInputs) {
            cardInputs.replaceChildren(...formCards.map((card, index) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `cards[${index}][name]`;
                input.value = card.name;
                return input;
            }));
        }
        fieldList.querySelectorAll('[data-form-card-select]').forEach((select) => {
            const selected = select.value;
            select.replaceChildren(new Option('Sem card', ''));
            formCards.forEach((card) => select.add(new Option(card.name, card.name)));
            select.value = formCards.some((card) => card.name === selected) ? selected : '';
        });
        formCards.forEach((card, index) => {
            const group = [...fieldList.querySelectorAll('[data-form-field-group]')].find((item) => item.dataset.formFieldGroup === card.name);
            if (!group) return;
            group.dataset.formCardIndex = String(index);
            group.querySelectorAll('[data-card-control]').forEach((control) => {
                control.name = control.name.replace(/^cards\[\d+\]/, `cards[${index}]`);
            });
        });
    };

    const cardConditionRow = (condition, cardIndex, conditionIndex) => {
        const row = document.createElement('div');
        row.className = 'fc-form-card-condition-row';
        row.dataset.cardConditionRow = '';
        const fieldLabel = document.createElement('label');
        fieldLabel.className = 'fc-form-field';
        fieldLabel.innerHTML = '<span>Campo para avaliar</span>';
        const fieldSelect = document.createElement('select');
        fieldSelect.dataset.cardConditionField = '';
        fieldSelect.dataset.cardControl = '';
        fieldSelect.name = `cards[${cardIndex}][conditions][${conditionIndex}][field]`;
        fieldSelect.add(new Option('Selecione um campo', ''));
        fieldSelect.value = condition.field || '';
        fieldLabel.append(fieldSelect);

        const operatorLabel = document.createElement('label');
        operatorLabel.className = 'fc-form-field';
        operatorLabel.innerHTML = '<span>Operador</span>';
        const operatorSelect = document.createElement('select');
        operatorSelect.dataset.cardControl = '';
        operatorSelect.name = `cards[${cardIndex}][conditions][${conditionIndex}][operator]`;
        [['eq', 'Igual a (=)'], ['neq', 'Diferente de (≠)'], ['contains', 'Contém'], ['not_contains', 'Não contém']]
            .forEach(([value, label]) => operatorSelect.add(new Option(label, value)));
        operatorSelect.value = condition.operator || 'eq';
        operatorLabel.append(operatorSelect);

        const valueLabel = document.createElement('label');
        valueLabel.className = 'fc-form-field';
        valueLabel.innerHTML = '<span>Valor</span>';
        const valueInput = document.createElement('input');
        valueInput.type = 'text';
        valueInput.maxLength = 255;
        valueInput.placeholder = 'Informe o valor';
        valueInput.dataset.cardControl = '';
        valueInput.name = `cards[${cardIndex}][conditions][${conditionIndex}][value]`;
        valueInput.value = condition.value || '';
        valueLabel.append(valueInput);

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'fc-button fc-button-secondary fc-form-card-condition-remove';
        remove.dataset.removeCardCondition = '';
        remove.setAttribute('aria-label', 'Remover condição');
        remove.textContent = '−';
        row.append(fieldLabel, operatorLabel, valueLabel, remove);
        return row;
    };

    const refreshFormCardConditionFields = () => {
        const eligible = [...fieldList.querySelectorAll('[data-form-field]')].map((field) => ({
            key: field.querySelector('[data-field-key]')?.value.trim() || '',
            label: field.querySelector('[data-field-label]')?.value.trim() || '',
            type: field.querySelector('[data-field-type]')?.value || '',
            card: field.querySelector('[data-form-card-select]')?.value || '',
        })).filter((field) => field.key && field.type !== 'file' && field.type !== 'calculated');
        fieldList.querySelectorAll('[data-card-condition-field]').forEach((select) => {
            const wanted = select.value;
            const cardName = select.closest('[data-form-field-group]')?.dataset.formFieldGroup;
            const candidates = eligible.filter((field) => field.card !== cardName);
            select.replaceChildren(new Option('Selecione um campo', ''));
            candidates.forEach((field) => select.add(new Option(`${field.label || field.key} · ${field.key}`, field.key)));
            select.value = candidates.some((field) => field.key === wanted) ? wanted : '';
        });
    };

    const renderCardSettings = (group, card, cardIndex) => {
        const settings = document.createElement('div');
        settings.className = 'fc-form-card-settings';
        settings.dataset.formCardSettings = '';
        const modeLabel = document.createElement('label');
        modeLabel.className = 'fc-form-field';
        modeLabel.innerHTML = '<span>Condição para exibir este card</span>';
        const mode = document.createElement('select');
        mode.dataset.cardConditionMode = '';
        mode.dataset.cardControl = '';
        mode.name = `cards[${cardIndex}][visible_when_mode]`;
        [['always', 'Sempre exibido'], ['hidden_unless', 'Escondido a menos que'], ['shown_unless', 'Exibido a menos que']]
            .forEach(([value, label]) => mode.add(new Option(label, value)));
        mode.value = card.visible_when_mode || 'always';
        modeLabel.append(mode);
        settings.append(modeLabel);

        const editor = document.createElement('div');
        editor.className = 'fc-form-card-condition-editor';
        editor.dataset.cardConditionEditor = '';
        editor.hidden = mode.value === 'always';
        const matchLabel = document.createElement('label');
        matchLabel.className = 'fc-form-field';
        matchLabel.innerHTML = '<span>Combinar condições</span>';
        const match = document.createElement('select');
        match.dataset.cardControl = '';
        match.name = `cards[${cardIndex}][visible_when_match]`;
        match.add(new Option('Todas as condições (E)', 'all'));
        match.add(new Option('Qualquer condição (OU)', 'any'));
        match.value = card.visible_when_match || 'all';
        matchLabel.append(match);
        editor.append(matchLabel);

        const rows = document.createElement('div');
        rows.className = 'fc-form-card-condition-list';
        rows.dataset.cardConditionList = '';
        const conditions = card.conditions.length ? card.conditions : [{ field: '', operator: 'eq', value: '' }];
        conditions.forEach((condition, index) => rows.append(cardConditionRow(condition, cardIndex, index)));
        editor.append(rows);
        const addCondition = document.createElement('button');
        addCondition.type = 'button';
        addCondition.className = 'fc-button fc-button-secondary';
        addCondition.dataset.addCardCondition = '';
        addCondition.textContent = '+ Adicionar condição';
        editor.append(addCondition);
        settings.append(editor);
        group.querySelector('[data-form-field-group-content]').append(settings);
        refreshFormCardConditionFields();
    };

    const makeFormCard = (card, cardIndex) => {
        const name = card.name;
        const group = document.createElement('section');
        group.className = 'fc-form-field-group';
        group.dataset.formFieldGroup = name;
        group.dataset.formCardIndex = String(cardIndex);
        const header = document.createElement('div');
        header.className = 'fc-form-field-group-header';
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'fc-form-field-group-toggle';
        toggle.dataset.toggleFormFieldGroup = '';
        toggle.setAttribute('aria-expanded', 'false');
        const chevron = document.createElement('span');
        chevron.className = 'fc-form-field-group-chevron';
        chevron.setAttribute('aria-hidden', 'true');
        chevron.textContent = '⌄';
        const title = document.createElement('span');
        const heading = document.createElement('strong');
        heading.textContent = name;
        const count = document.createElement('small');
        count.dataset.formFieldGroupCount = '';
        title.append(heading, count);
        toggle.append(chevron, title);
        if (name !== 'Sem card') {
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'fc-button fc-button-secondary fc-form-card-remove fc-form-field-group-remove';
            remove.dataset.removeFormCard = '';
            remove.textContent = 'Excluir card';
            header.append(toggle, remove);
        } else {
            header.append(toggle);
        }
        group.append(header);
        const content = document.createElement('div');
        content.className = 'fc-form-field-group-content';
        content.dataset.formFieldGroupContent = '';
        content.hidden = true;
        group.append(content);
        if (cardIndex >= 0) {
            const addField = document.createElement('button');
            addField.type = 'button';
            addField.className = 'fc-button fc-button-secondary fc-form-card-add-field';
            addField.dataset.addFieldToCard = '';
            addField.textContent = '+ Adicionar campo neste card';
            content.append(addField);
            renderCardSettings(group, card, cardIndex);
        }
        return group;
    };

    const organizeGroups = () => {
        if (!cardsEnabled) return;
        const fields = [...fieldList.querySelectorAll('[data-form-field]')];
        const names = formCards.map((card) => card.name);
        if (fields.some((field) => !field.querySelector('[data-form-card-select]')?.value)) names.push('Sem card');
        const firstGroup = names[0];
        const currentGroups = new Map([...fieldList.querySelectorAll(':scope > [data-form-field-group]')].map((group) => [group.dataset.formFieldGroup, group]));
        names.forEach((name) => {
            const cardIndex = formCards.findIndex((card) => card.name === name);
            const group = currentGroups.get(name) || (cardIndex >= 0 ? makeFormCard(formCards[cardIndex], cardIndex) : makeFormCard({ name }, -1));
            const content = group.querySelector('[data-form-field-group-content]');
            content.querySelectorAll(':scope > [data-form-field]').forEach((field) => field.remove());
            const insertionPoint = content.querySelector('[data-add-field-to-card]') || content.querySelector('[data-form-card-settings]');
            fields.filter((field) => (field.querySelector('[data-form-card-select]')?.value || 'Sem card') === name)
                .forEach((field) => content.insertBefore(field, insertionPoint));
            const count = content.querySelectorAll('[data-form-field]').length;
            group.querySelector('[data-form-field-group-count]').textContent = `${count} ${count === 1 ? 'campo' : 'campos'}`;
            if (!group.isConnected) fieldList.append(group);
            currentGroups.delete(name);
            if (name === firstGroup && !group.dataset.groupInitialized) {
                group.querySelector('[data-form-field-group-content]').hidden = false;
                group.querySelector('[data-toggle-form-field-group]').setAttribute('aria-expanded', 'true');
                group.dataset.groupInitialized = 'true';
            }
        });
        currentGroups.forEach((group) => group.remove());
        refreshFormCardConditionFields();
    };

    const createFormCard = () => {
        const name = cardNameInput?.value.trim() || '';
        if (!name) { cardNameInput?.focus(); return; }
        if (formCards.length >= 20) {
            cardNameInput.setCustomValidity('O limite é de 20 cards por formulário.');
            cardNameInput.reportValidity();
            return;
        }
        if (formCards.some((card) => card.name.toLocaleLowerCase() === name.toLocaleLowerCase())) {
            cardNameInput.setCustomValidity('Já existe um card com esse nome.');
            cardNameInput.reportValidity();
            return;
        }
        cardNameInput.setCustomValidity('');
        formCards.push({ name, visible_when_mode: 'always', visible_when_match: 'all', conditions: [] });
        cardNameInput.value = '';
        syncFormCards();
        organizeGroups();
        const group = [...fieldList.querySelectorAll('[data-form-field-group]')].find((item) => item.dataset.formFieldGroup === name);
        group?.querySelector('[data-form-field-group-content]')?.removeAttribute('hidden');
        group?.querySelector('[data-toggle-form-field-group]')?.setAttribute('aria-expanded', 'true');
    };

    const setFieldOpen = (field, open) => {
        const content = field.querySelector('[data-form-field-content]');
        const toggle = field.querySelector('[data-toggle-form-field]');
        if (!content || !toggle) return;
        if (open) {
            fieldList.querySelectorAll('[data-form-field-content]').forEach((item) => { item.hidden = true; });
            fieldList.querySelectorAll('[data-toggle-form-field]').forEach((item) => item.setAttribute('aria-expanded', 'false'));
            content.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            field.closest('[data-form-field-group-content]')?.removeAttribute('hidden');
            field.closest('[data-form-field-group]')?.querySelector('[data-toggle-form-field-group]')?.setAttribute('aria-expanded', 'true');
        } else {
            content.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
        }
    };

    const syncPicker = (picker) => {
        const select = picker.querySelector('[data-condition-field-select]');
        const label = picker.querySelector('[data-field-picker-label]');
        const options = picker.querySelector('[data-field-picker-options]');
        if (!select || !label || !options) return;
        const selected = select.selectedOptions[0];
        label.textContent = selected?.value ? selected.textContent : 'Selecione um campo';
        options.replaceChildren(...[...select.options].filter((option) => option.value).map((option) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'fc-condition-field-option';
            button.dataset.pickerValue = option.value;
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', String(select.value === option.value));
            button.textContent = option.textContent;
            return button;
        }));
    };

    const refreshConditionFields = () => {
        const cards = [...fieldList.querySelectorAll('[data-form-field]')];
        cards.forEach((card, cardIndex) => {
            const previousCards = cards.slice(0, cardIndex).map((candidate) => ({
                key: candidate.querySelector('[data-field-key]')?.value.trim() || '',
                label: candidate.querySelector('[data-field-label]')?.value.trim() || '',
                type: candidate.querySelector('[data-field-type]')?.value || '',
            })).filter((candidate) => candidate.key && candidate.type !== 'file' && candidate.type !== 'calculated');
            const eligible = previousCards;

            card.querySelectorAll('[data-condition-field-select]').forEach((select) => {
                const wanted = select.value || select.dataset.selectedField || '';
                select.replaceChildren(new Option('Selecione um campo', ''));
                eligible.forEach((candidate) => {
                    select.add(new Option(`${candidate.label || candidate.key} · ${candidate.key}`, candidate.key));
                });
                select.value = eligible.some((candidate) => candidate.key === wanted) ? wanted : '';
                select.dataset.selectedField = select.value;
                syncPicker(select.closest('[data-condition-field-picker]'));
            });

            const numericFields = previousCards.filter((candidate) => candidate.type === 'number');
            card.querySelectorAll('[data-calculation-source]').forEach((select) => {
                const wanted = select.value;
                select.replaceChildren(new Option('Selecione um campo numérico anterior', ''));
                numericFields.forEach((candidate) => {
                    select.add(new Option(`${candidate.label || candidate.key} · ${candidate.key}`, candidate.key));
                });
                select.value = numericFields.some((candidate) => candidate.key === wanted) ? wanted : '';
            });
        });
    };

    const initializeField = (field) => {
        updateOptionsVisibility(field);
        updateConditionVisibility(field);
        updateConditionLimit(field);
        summarizeField(field);
        if (field.querySelector('[data-form-error], .fc-form-error')) setFieldOpen(field, true);
    };

    syncFormCards();
    fieldList.querySelectorAll('[data-form-field]').forEach(initializeField);
    organizeGroups();
    refreshConditionFields();

    fieldList.addEventListener('input', (event) => {
        if (event.target.matches('[data-field-key], [data-field-label]')) {
            refreshConditionFields();
            refreshFormCardConditionFields();
            const field = event.target.closest('[data-form-field]');
            if (field) summarizeField(field);
        }
        if (event.target.matches('[data-field-picker-search]')) {
            const query = event.target.value.trim().toLocaleLowerCase();
            event.target.closest('[data-field-picker-menu]')?.querySelectorAll('[data-picker-value]').forEach((option) => {
                option.hidden = !option.textContent.toLocaleLowerCase().includes(query);
            });
        }
    });

    fieldList.addEventListener('change', (event) => {
        if (event.target.matches('[data-card-condition-mode]')) {
            const group = event.target.closest('[data-form-field-group]');
            const editor = group?.querySelector('[data-card-condition-editor]');
            if (editor) editor.hidden = event.target.value === 'always';
            return;
        }
        const field = event.target.closest('[data-form-field]');
        if (!field) return;
        if (event.target.matches('[data-field-type], [data-option-list]')) updateOptionsVisibility(field);
        if (event.target.matches('[data-condition-mode]')) updateConditionVisibility(field);
        if (event.target.matches('[data-condition-field-select]')) event.target.dataset.selectedField = event.target.value;
        if (event.target.matches('[data-condition-field-select]')) syncPicker(event.target.closest('[data-condition-field-picker]'));
        if (event.target.matches('[data-field-type], [data-field-key], [data-field-label]')) {
            refreshConditionFields();
            refreshFormCardConditionFields();
        }
        if (event.target.matches('[data-field-type], [data-field-key], [data-field-label], [data-condition-mode], [data-field-required]')) summarizeField(field);
        if (event.target.matches('[data-field-key]')) organizeGroups();
        if (event.target.matches('[data-form-card-select]')) organizeGroups();
    });

    fieldList.addEventListener('click', (event) => {
        const addFieldToCard = event.target.closest('[data-add-field-to-card]');
        if (addFieldToCard) {
            const name = addFieldToCard.closest('[data-form-field-group]')?.dataset.formFieldGroup;
            const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
            fieldList.insertAdjacentHTML('beforeend', html);
            const addedField = fieldList.lastElementChild;
            if (!(addedField instanceof HTMLElement)) return;
            syncFormCards();
            const cardSelect = addedField.querySelector('[data-form-card-select]');
            if (cardSelect) cardSelect.value = name || '';
            initializeField(addedField);
            organizeGroups();
            refreshConditionFields();
            return;
        }
        const addCardCondition = event.target.closest('[data-add-card-condition]');
        if (addCardCondition) {
            const group = addCardCondition.closest('[data-form-field-group]');
            const rows = group?.querySelector('[data-card-condition-list]');
            const source = rows?.querySelector('[data-card-condition-row]');
            if (!group || !rows || !source || rows.children.length >= 10) return;
            const conditionIndex = rows.children.length;
            const row = source.cloneNode(true);
            row.querySelectorAll('input').forEach((input) => { input.value = ''; });
            row.querySelectorAll('select').forEach((select) => { select.selectedIndex = 0; });
            row.querySelectorAll('[name]').forEach((control) => {
                control.name = control.name.replace(/\[conditions\]\[\d+\]/, `[conditions][${conditionIndex}]`);
            });
            rows.append(row);
            const button = group.querySelector('[data-add-card-condition]');
            if (button) button.disabled = rows.children.length >= 10;
            refreshFormCardConditionFields();
            return;
        }
        const removeCardCondition = event.target.closest('[data-remove-card-condition]');
        if (removeCardCondition) {
            const group = removeCardCondition.closest('[data-form-field-group]');
            const rows = group?.querySelector('[data-card-condition-list]');
            const row = removeCardCondition.closest('[data-card-condition-row]');
            if (!group || !rows || !row) return;
            if (rows.children.length === 1) {
                row.querySelectorAll('input').forEach((input) => { input.value = ''; });
                row.querySelectorAll('select').forEach((select) => { select.selectedIndex = 0; });
            } else {
                row.remove();
                rows.querySelectorAll('[data-card-condition-row]').forEach((conditionRow, index) => {
                    conditionRow.querySelectorAll('[name]').forEach((control) => {
                        control.name = control.name.replace(/\[conditions\]\[\d+\]/, `[conditions][${index}]`);
                    });
                });
            }
            const button = group.querySelector('[data-add-card-condition]');
            if (button) button.disabled = rows.children.length >= 10;
            return;
        }
        const removeFormCard = event.target.closest('[data-remove-form-card]');
        if (removeFormCard) {
            const group = removeFormCard.closest('[data-form-field-group]');
            const name = group?.dataset.formFieldGroup;
            if (!name || !window.confirm(`Excluir o card “${name}”? Os campos passarão para “Sem card”.`)) return;
            formCards = formCards.filter((card) => card.name !== name);
            fieldList.querySelectorAll('[data-form-card-select]').forEach((select) => {
                if (select.value === name) select.value = '';
            });
            syncFormCards();
            organizeGroups();
            return;
        }
        const fieldToggle = event.target.closest('[data-toggle-form-field]');
        if (fieldToggle) {
            const field = fieldToggle.closest('[data-form-field]');
            setFieldOpen(field, fieldToggle.getAttribute('aria-expanded') !== 'true');
            return;
        }
        const groupToggle = event.target.closest('[data-toggle-form-field-group]');
        if (groupToggle) {
            const group = groupToggle.closest('[data-form-field-group]');
            const content = group?.querySelector('[data-form-field-group-content]');
            const opening = content?.hidden;
            if (content) content.hidden = !opening;
            groupToggle.setAttribute('aria-expanded', String(Boolean(opening)));
            return;
        }
        const togglePicker = event.target.closest('[data-field-picker-toggle]');
        if (togglePicker) {
            const picker = togglePicker.closest('[data-condition-field-picker]');
            const menu = picker?.querySelector('[data-field-picker-menu]');
            const opening = menu?.hidden;
            fieldList.querySelectorAll('[data-field-picker-menu]').forEach((item) => { item.hidden = true; });
            fieldList.querySelectorAll('[data-field-picker-toggle]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
            if (menu && opening) {
                menu.hidden = false;
                togglePicker.setAttribute('aria-expanded', 'true');
                const search = menu.querySelector('[data-field-picker-search]');
                if (search) { search.value = ''; search.dispatchEvent(new Event('input', { bubbles: true })); search.focus(); }
            }
            return;
        }

        const pickerOption = event.target.closest('[data-picker-value]');
        if (pickerOption) {
            const picker = pickerOption.closest('[data-condition-field-picker]');
            const select = picker?.querySelector('[data-condition-field-select]');
            if (select) {
                select.value = pickerOption.dataset.pickerValue;
                select.dataset.selectedField = select.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                const menu = picker.querySelector('[data-field-picker-menu]');
                if (menu) menu.hidden = true;
                picker.querySelector('[data-field-picker-toggle]')?.setAttribute('aria-expanded', 'false');
            }
            return;
        }

        const removeCondition = event.target.closest('[data-remove-condition]');
        if (removeCondition) {
            const field = removeCondition.closest('[data-form-field]');
            const row = removeCondition.closest('[data-condition-row]');
            const list = row?.parentElement;
            if (field && row && list?.children.length === 1) {
                row.querySelectorAll('input').forEach((input) => { input.value = ''; });
                row.querySelectorAll('select').forEach((select) => { select.selectedIndex = 0; });
                const picker = row.querySelector('[data-condition-field-picker]');
                if (picker) {
                    const menu = picker.querySelector('[data-field-picker-menu]');
                    if (menu) menu.hidden = true;
                    picker.querySelector('[data-field-picker-toggle]')?.setAttribute('aria-expanded', 'false');
                    syncPicker(picker);
                }
            } else {
                row?.remove();
            }
            if (field) updateConditionLimit(field);
            return;
        }

        const addCondition = event.target.closest('[data-add-condition]');
        if (addCondition) {
            const field = addCondition.closest('[data-form-field]');
            const list = field?.querySelector('[data-condition-list]');
            const source = list?.querySelector('[data-condition-row]');
            if (!field || !list || !source) return;
            if (list.children.length >= 10) return;
            const index = nextConditionIndex++;
            const row = source.cloneNode(true);
            row.querySelectorAll('input').forEach((input) => { input.value = ''; });
            row.querySelectorAll('select').forEach((select) => { select.selectedIndex = 0; });
            const search = row.querySelector('[data-field-picker-search]');
            if (search) search.value = '';
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/\[conditions\]\[\d+\]/, `[conditions][${index}]`);
                if (input.matches('[data-condition-field-select]')) input.dataset.selectedField = '';
            });
            list.append(row);
            refreshConditionFields();
            updateConditionLimit(field);
            return;
        }

        const remove = event.target.closest('[data-remove-field]');
        if (remove) {
            remove.closest('[data-form-field]')?.remove();
            refreshConditionFields();
            organizeGroups();
        }
    });

    addButton?.addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
        fieldList.insertAdjacentHTML('beforeend', html);
        const addedField = fieldList.lastElementChild;
        if (addedField instanceof HTMLElement) initializeField(addedField);
        syncFormCards();
        organizeGroups();
        refreshConditionFields();
    });

    addCardButton?.addEventListener('click', createFormCard);
    cardNameInput?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            createFormCard();
        }
    });
    cardNameInput?.addEventListener('input', () => cardNameInput.setCustomValidity(''));
});
