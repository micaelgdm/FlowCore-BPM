<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('shared.favicon')
    <title>Acompanhamento · FlowCore BPM</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flowcore-page">
    <div class="fc-list-page">
        <header class="fc-header">
            <a class="fc-brand" href="{{ route('portal.processes.index') }}">@include('shared.brand-logo')</a>
            <div class="fc-process-name"><span class="fc-eyebrow">PORTAL</span><h1>Acompanhamento</h1></div>
            <div class="fc-header-actions">@include('shared.portal-navigation')</div>
        </header>
        <main class="fc-list-content">
            <section class="fc-list-heading">
                <div>
                    <span class="fc-eyebrow">VISUALIZAÇÃO GERENCIAL</span>
                    <h2>Solicitações acompanhadas</h2>
                    <p>Consulte as solicitações dos processos liberados para seu acompanhamento. Abra uma solicitação para ver os dados, a etapa atual, o histórico e os anexos.</p>
                </div>
            </section>
            <section class="fc-process-list">
                <div class="fc-list-title"><h3>Todas as solicitações</h3><span>{{ number_format($instances->total(), 0, ',', '.') }}</span></div>
                @forelse ($instances as $instance)
                    <a class="fc-process-row" href="{{ route('portal.requests.show', ['uuid' => $instance->uuid, 'from' => 'monitoring']) }}">
                        <span class="fc-process-row-main">
                            <strong>{{ $instance->processDefinition->name }}</strong>
                            <small>{{ $instance->starter?->name ?? 'Solicitante indisponível' }} · ID {{ $instance->displayId() }} · Enviada {{ $instance->created_at->copy()->setTimezone(config('app.display_timezone'))->format('d/m/Y H:i') }} · V{{ $instance->processDefinition->version }}</small>
                        </span>
                        <span @class(['fc-status-pill', 'is-published' => in_array($instance->status, ['running', 'completed'], true)])>{{ match ($instance->status) { 'running' => 'Em andamento', 'completed' => 'Concluída', 'cancelled' => 'Encerrada', default => 'Falha ao iniciar' } }}</span>
                        <span class="fc-monitoring-open">Ver solicitação</span>
                    </a>
                @empty
                    <div class="fc-empty-state">
                        <strong>{{ $hasMonitoringAccess ? 'Nenhuma solicitação encontrada' : 'Nenhum processo liberado para acompanhamento' }}</strong>
                        <span>{{ $hasMonitoringAccess ? 'As solicitações dos processos atribuídos aparecerão aqui.' : 'O administrador do processo pode liberar este acesso na configuração do formulário.' }}</span>
                    </div>
                @endforelse
                @if ($instances->hasPages())
                    <div class="fc-pagination">{{ $instances->onEachSide(1)->links() }}</div>
                @endif
            </section>
        </main>
    </div>
</body>
</html>
