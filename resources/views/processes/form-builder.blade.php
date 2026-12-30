<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('shared.favicon')
    <title>Formulário · {{ $process->name }} · FlowCore BPM</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flowcore-page">
    <div class="fc-list-page">
        <header class="fc-header">
            <a class="fc-brand" href="{{ route('master.processes.index') }}">@include('shared.brand-logo')</a>
            <div class="fc-process-name"><span class="fc-eyebrow">{{ $readOnly ? 'PUBLICADO · SOMENTE LEITURA' : 'RASCUNHO' }} · V{{ $process->version }}</span><h1>{{ $process->name }}</h1></div>
            <div class="fc-header-actions">
                @include('shared.process-actions-menu', ['process' => $process, 'currentPage' => 'form'])
                @include('shared.master-navigation')
            </div>
        </header>
        <main class="fc-list-content">
            <section class="fc-list-heading"><div><span class="fc-eyebrow">{{ $readOnly ? 'CONSULTA DA VERSÃO PUBLICADA' : 'CONFIGURAÇÃO' }}</span><h2>Formulário da solicitação</h2><p>Os campos abaixo são exibidos a quem inicia este processo. {{ $readOnly ? 'Esta publicação pode ser consultada; para alterá-la, crie uma nova versão.' : 'Organize os campos em cards. Você também pode definir condições para exibir cada card conforme as respostas. A definição fica imutável ao publicar a versão.' }}</p></div></section>
            @if (session('status')) <div class="fc-flash-success" role="status">{{ session('status') }}</div> @endif
            @if ($errors->any()) <div class="fc-login-error" role="alert">Revise os campos destacados e tente salvar novamente.</div> @endif
            @foreach ($errors->getMessages() as $errorKey => $messages)
                @if (str_starts_with($errorKey, 'cards.')) <div class="fc-login-error" role="alert">{{ $messages[0] }}</div> @endif
            @endforeach
            <form method="POST" action="{{ route('master.processes.form.update', $process) }}" class="fc-form-builder">
                @csrf @method('PUT')
                <fieldset class="fc-readonly-fieldset" @disabled($readOnly) aria-label="Campos do formulário">
                <div id="form-fields" data-form-fields data-form-cards data-form-card-names="{{ json_encode($cards) }}">
                    <div data-form-card-inputs></div>
                    @foreach (old('fields', $fields ?: [[]]) as $index => $field)
                        @include('processes.partials.form-field', ['field' => $field, 'index' => $index, 'allowDropdownLists' => true, 'allowFormCards' => true, 'formCards' => $cards, 'optionLists' => $optionLists])
                    @endforeach
                </div>
                @if (! $readOnly)
                    <div class="fc-form-builder-actions">
                        <button type="button" id="add-form-field" data-add-form-field class="fc-button fc-button-secondary">Adicionar campo</button>
                        <div class="fc-form-card-create"><input type="text" data-new-form-card maxlength="80" aria-label="Nome do novo card" placeholder="Nome do card"><button type="button" data-add-form-card class="fc-button fc-button-secondary">Criar card</button></div>
                        <button type="submit" class="fc-button fc-button-primary">Salvar formulário</button>
                    </div>
                @endif
                </fieldset>
                @if ($readOnly)
                    <div class="fc-form-builder-actions"><a class="fc-button fc-button-secondary" href="{{ route('master.processes.editor', $process) }}">Voltar ao processo</a></div>
                @endif
            </form>
            @php
                $selectedMonitorUserIds = array_map('intval', old('monitoring_user_ids', $monitorUserIds));
                $selectedMonitorGroupIds = array_map('intval', old('monitoring_group_ids', $monitorGroupIds));
                $monitoringIsEnabled = (bool) old('monitoring_enabled', $monitoringEnabled);
            @endphp
            <details class="fc-create-card fc-monitoring-settings" @if ($monitoringIsEnabled || collect($errors->keys())->contains(fn (string $key): bool => str_starts_with($key, 'monitoring_'))) open @endif>
                <summary class="fc-monitoring-summary">
                    <span class="fc-monitoring-summary-copy"><strong>Acompanhamento gerencial</strong><small>Configure quem pode consultar todas as solicitações deste processo.</small></span>
                    <span class="fc-form-field-group-chevron fc-monitoring-chevron" aria-hidden="true">⌄</span>
                </summary>
                <div class="fc-monitoring-panel">
                    <div class="fc-dropdown-section-heading">
                        <p>Libere uma visão somente para leitura das solicitações deste processo, incluindo todas as versões, dados enviados, etapa atual, histórico e anexos.</p>
                    </div>
                    <form method="POST" action="{{ route('master.processes.form.monitoring.update', $process) }}" class="fc-monitoring-setup">
                        @csrf @method('PUT')
                        <label class="fc-monitoring-enable">
                            <input type="checkbox" name="monitoring_enabled" value="1" data-monitoring-enabled @checked($monitoringIsEnabled)>
                            <span><strong>Permitir acompanhamento das solicitações</strong><small>Quem for selecionado poderá consultar solicitações iniciadas por outras pessoas, sem aprovar nem executar etapas.</small></span>
                        </label>
                        @error('monitoring_access') <small class="fc-form-error" role="alert">{{ $message }}</small> @enderror
                        @if (collect($errors->keys())->contains(fn (string $key): bool => str_starts_with($key, 'monitoring_') && $key !== 'monitoring_access'))
                            <small class="fc-form-error" role="alert">Revise a seleção de usuários e grupos do acompanhamento.</small>
                        @endif
                        <fieldset class="fc-monitoring-options" data-monitoring-options @disabled(! $monitoringIsEnabled)>
                            <legend class="fc-monitoring-legend">Pessoas e grupos autorizados</legend>
                            <label class="fc-monitoring-search"><span>Filtrar usuários e grupos</span><input type="search" data-monitoring-search placeholder="Digite um nome ou e-mail" autocomplete="off"></label>
                            <div class="fc-monitoring-choice-grid">
                                <section class="fc-monitoring-choice-section" aria-labelledby="fc-monitor-users-title">
                                    <div class="fc-monitoring-choice-heading"><h4 id="fc-monitor-users-title">Usuários</h4><span>{{ $monitorUsers->count() }}</span></div>
                                    <div class="fc-monitoring-choice-list">
                                        @forelse ($monitorUsers as $user)
                                            <label class="fc-monitoring-option" data-monitoring-option>
                                                <input type="checkbox" name="monitoring_user_ids[]" value="{{ $user->id }}" @checked(in_array($user->id, $selectedMonitorUserIds, true))>
                                                <span><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></span>
                                            </label>
                                        @empty
                                            <p class="fc-monitoring-empty">Nenhum usuário ativo disponível.</p>
                                        @endforelse
                                    </div>
                                </section>
                                <section class="fc-monitoring-choice-section" aria-labelledby="fc-monitor-groups-title">
                                    <div class="fc-monitoring-choice-heading"><h4 id="fc-monitor-groups-title">Grupos</h4><span>{{ $monitorGroups->count() }}</span></div>
                                    <div class="fc-monitoring-choice-list">
                                        @forelse ($monitorGroups as $group)
                                            <label class="fc-monitoring-option" data-monitoring-option>
                                                <input type="checkbox" name="monitoring_group_ids[]" value="{{ $group->id }}" @checked(in_array($group->id, $selectedMonitorGroupIds, true))>
                                                <span><strong>{{ $group->name }}</strong><small>{{ $group->users_count }} {{ $group->users_count === 1 ? 'integrante' : 'integrantes' }}{{ $group->description ? ' · '.$group->description : '' }}</small></span>
                                            </label>
                                        @empty
                                            <p class="fc-monitoring-empty">Nenhum grupo cadastrado.</p>
                                        @endforelse
                                    </div>
                                </section>
                            </div>
                        </fieldset>
                        <div class="fc-form-builder-actions"><button type="submit" class="fc-button fc-button-primary">Salvar acompanhamento</button></div>
                    </form>
                </div>
            </details>
            @unless ($readOnly)
                <template id="form-field-template" data-form-field-template>@include('processes.partials.form-field', ['field' => [], 'index' => '__INDEX__', 'allowDropdownLists' => true, 'allowFormCards' => true, 'formCards' => $cards, 'optionLists' => $optionLists])</template>
            @endunless
        </main>
    </div>
</body>
</html>
