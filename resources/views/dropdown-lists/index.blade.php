<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('shared.favicon')
    <title>Listas suspensas · FlowCore BPM</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flowcore-page">
    <div class="fc-list-page">
        <header class="fc-header">
            <a class="fc-brand" href="{{ route('master.processes.index') }}">@include('shared.brand-logo')</a>
            <div class="fc-process-name"><span class="fc-eyebrow">ÁREA MASTER</span><h1>Listas suspensas</h1></div>
            <div class="fc-header-actions">@include('shared.master-navigation')</div>
        </header>
        <main class="fc-list-content">
            <section class="fc-list-heading"><div><span class="fc-eyebrow">CONFIGURAÇÃO DE FORMULÁRIOS</span><h2>Listas suspensas</h2><p>Cadastre opções reutilizáveis e selecione uma lista ao configurar campos de seleção nos formulários dos processos.</p></div></section>
            @if (session('status'))<div class="fc-flash-success" role="status">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="fc-login-error" role="alert">{{ $errors->first() }}</div>@endif

            <section class="fc-create-card fc-dropdown-create">
                <div class="fc-dropdown-section-heading"><div><h3>Nova lista</h3><p>Informe cada opção em uma linha. Cadastros existentes podem ser arquivados sem afetar formulários já publicados.</p></div></div>
                <form method="POST" action="{{ route('master.dropdown-lists.store') }}" class="fc-dropdown-form">
                    @csrf
                    <label class="fc-form-field"><span>Nome da lista</span><input name="name" value="{{ old('name') }}" maxlength="120" placeholder="Ex.: Motivo da solicitação" required>@error('name')<small class="fc-form-error">{{ $message }}</small>@enderror</label>
                    <label class="fc-form-field"><span>Descrição <span>(opcional)</span></span><input name="description" value="{{ old('description') }}" maxlength="500" placeholder="Quando esta lista deve ser usada">@error('description')<small class="fc-form-error">{{ $message }}</small>@enderror</label>
                    <label class="fc-form-field fc-dropdown-options"><span>Opções</span><textarea name="options" rows="6" maxlength="500000" placeholder="Uma opção por linha" required>{{ old('options') }}</textarea><small>Mínimo de 2 opções; cada opção pode ter até 100 caracteres.</small>@error('options')<small class="fc-form-error">{{ $message }}</small>@enderror</label>
                    <div class="fc-dropdown-form-actions"><button class="fc-button fc-button-primary" type="submit">Cadastrar lista</button></div>
                </form>
            </section>

            <section class="fc-process-list fc-dropdown-list">
                <div class="fc-list-title"><h3>Listas cadastradas</h3><span>{{ $totalCount }}</span></div>
                <form method="GET" action="{{ route('master.dropdown-lists.index') }}" class="fc-outbox-filters fc-dropdown-filters">
                    <label class="fc-form-field"><span>Buscar por nome ou descrição</span><input type="search" name="q" value="{{ $term }}" placeholder="Digite para buscar" autocomplete="off"></label>
                    <label class="fc-form-field"><span>Status</span><select name="status"><option value="all" @selected($status === 'all')>Todas</option><option value="active" @selected($status === 'active')>Ativas</option><option value="archived" @selected($status === 'archived')>Arquivadas</option></select></label>
                    <button class="fc-button fc-button-secondary" type="submit">Filtrar</button>
                </form>
                <div class="fc-dropdown-list-meta">{{ $activeCount }} {{ $activeCount === 1 ? 'lista ativa' : 'listas ativas' }}</div>
                @forelse ($lists as $list)
                    <details class="fc-dropdown-list-card">
                        <summary class="fc-dropdown-list-summary">
                            <span class="fc-dropdown-list-copy"><strong>{{ $list->name }}</strong><small>{{ $list->description ?: 'Sem descrição' }}</small></span>
                            <span class="fc-dropdown-list-count">{{ count($list->options ?? []) }} {{ count($list->options ?? []) === 1 ? 'opção' : 'opções' }}</span>
                            <span class="fc-status-pill {{ $list->is_active ? 'is-published' : '' }}">{{ $list->is_active ? 'Ativa' : 'Arquivada' }}</span>
                            <span class="fc-group-summary-toggle" aria-hidden="true"></span>
                        </summary>
                        <div class="fc-dropdown-list-edit">
                            <form method="POST" action="{{ route('master.dropdown-lists.update', ['list' => $list] + request()->only(['q', 'status', 'page'])) }}" class="fc-dropdown-form">
                                @csrf @method('PUT')
                                <label class="fc-form-field"><span>Nome da lista</span><input name="name" value="{{ $list->name }}" maxlength="120" required></label>
                                <label class="fc-form-field"><span>Descrição <span>(opcional)</span></span><input name="description" value="{{ $list->description }}" maxlength="500"></label>
                                <label class="fc-form-field fc-dropdown-options"><span>Opções, uma por linha</span><textarea name="options" rows="7" maxlength="500000" required>{{ implode("\n", $list->options ?? []) }}</textarea><small>Alterar a lista não altera campos de processos já salvos. Para usar as opções novas, selecione novamente a lista no rascunho do processo.</small></label>
                                <div class="fc-dropdown-form-actions"><button class="fc-button fc-button-secondary" type="submit">Salvar alterações</button></div>
                            </form>
                            <form method="POST" action="{{ route('master.dropdown-lists.status.update', ['list' => $list] + request()->only(['q', 'status', 'page'])) }}" class="fc-dropdown-status-form">
                                @csrf @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $list->is_active ? '0' : '1' }}">
                                <button class="fc-button {{ $list->is_active ? 'fc-button-danger' : 'fc-button-secondary' }}" type="submit">{{ $list->is_active ? 'Arquivar lista' : 'Ativar lista' }}</button>
                                @if ($list->is_active)<small>A lista deixará de aparecer para novos campos de formulário.</small>@else<small>Uma lista arquivada pode ser reativada a qualquer momento.</small>@endif
                            </form>
                        </div>
                    </details>
                @empty
                    <div class="fc-empty-state"><strong>Nenhuma lista encontrada</strong><span>Cadastre uma lista ou ajuste os filtros.</span></div>
                @endforelse
                @if ($lists->hasPages())<div class="fc-pagination">{{ $lists->onEachSide(2)->links() }}</div>@endif
            </section>
        </main>
    </div>
</body>
</html>
