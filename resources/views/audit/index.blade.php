<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('shared.favicon')
    @include('shared.favicon')
    <title>Auditoria · FlowCore BPM</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flowcore-page">
    <div class="fc-list-page">
        <header class="fc-header">
            <a class="fc-brand" href="{{ route('master.processes.index') }}">@include('shared.brand-logo')</a>
            <div class="fc-process-name"><span class="fc-eyebrow">ÁREA MASTER</span><h1>Auditoria</h1></div>
            <div class="fc-header-actions">@include('shared.master-navigation')</div>
        </header>
        <main class="fc-list-content">
            <section class="fc-list-heading"><div><span class="fc-eyebrow">REGISTRO ADMINISTRATIVO</span><h2>Histórico de alterações</h2><p>Consulte publicações, versões e alterações de configuração feitas no sistema.</p></div></section>
            @if ($events->isEmpty())
                <div class="fc-empty-state"><strong>Nenhum evento registrado</strong><span>As próximas publicações e ativações de versões aparecerão aqui.</span></div>
            @else
                <div class="fc-audit-list">
                    @foreach ($events as $event)
                        <article class="fc-audit-event">
                            <span class="fc-audit-marker" aria-hidden="true"></span>
                            <div class="fc-audit-event-main">
                                <div class="fc-audit-event-heading"><strong>{{ match ($event->action) { 'process.version.published' => 'Versão publicada', 'process.version.activated' => 'Versão ativada', 'process.version.discarded' => 'Rascunho excluído', 'process.family.deleted' => 'Processo excluído', 'process.form.updated' => 'Formulário inicial alterado', 'process.tasks.updated' => 'Configuração das etapas alterada', 'process.access.updated' => 'Permissões de acesso alteradas', 'process.monitoring.updated' => 'Acompanhamento gerencial alterado', 'report.requests.exported' => 'Relatório de solicitações exportado', default => 'Alteração registrada' } }}</strong><time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->copy()->setTimezone(config('app.display_timezone'))->format('d/m/Y H:i:s') }}</time></div>
                                <p><strong>{{ $event->subject }}</strong> · {{ $event->actor_name }}</p>
                                @if ($event->action === 'process.version.activated' && filled($event->details['previous_version'] ?? null))
                                    <small>Versão anterior em uso: V{{ $event->details['previous_version'] }}</small>
                                @endif
                                @if ($event->action === 'process.family.deleted' && ! empty($event->details['versions']))
                                    <small>Versões removidas: {{ collect($event->details['versions'])->map(fn ($version) => 'V'.$version)->join(', ') }}</small>
                                @endif
                                @if ($event->action === 'process.tasks.updated' && ! empty($event->details['changed_sections']))
                                    <small>Alterado: {{ collect($event->details['changed_sections'])->map(fn ($section) => match ($section) { 'task_group_assignments', 'task_user_assignments' => 'roteamento de responsáveis', 'task_form_schemas' => 'formulários e prazos das etapas', 'gateway_routes' => 'saídas dos gateways', 'gateway_conditions' => 'regras de aprovação por formulário', default => $section })->join(', ') }}</small>
                                @endif
                                @if ($event->action === 'process.form.updated')
                                    <small>Campos do formulário: {{ count($event->details['fields'] ?? []) }}</small>
                                @endif
                                @if ($event->action === 'process.access.updated')
                                    <small>Contas autorizadas: {{ count($event->details['permissions'] ?? []) }}</small>
                                @endif
                                @if ($event->action === 'report.requests.exported')
                                    <small>Período: {{ $event->details['from'] ?? '—' }} a {{ $event->details['to'] ?? '—' }} · {{ number_format((int) ($event->details['record_count'] ?? 0), 0, ',', '.') }} solicitações</small>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="fc-pagination">{{ $events->onEachSide(2)->links() }}</div>
            @endif
        </main>
    </div>
</body>
</html>
