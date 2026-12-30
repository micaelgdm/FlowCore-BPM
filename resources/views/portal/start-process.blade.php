<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('shared.favicon')
    @include('shared.favicon')
    <title>Nova solicitação · {{ $process->name }} · FlowCore BPM</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flowcore-page">
    <div class="fc-list-page">
        <header class="fc-header">
            <a class="fc-brand" href="{{ route('portal.processes.index') }}">@include('shared.brand-logo')</a>
            <div class="fc-process-name"><span class="fc-eyebrow">NOVA SOLICITAÇÃO</span><h1>{{ $process->name }}</h1></div>
            <div class="fc-header-actions">@include('shared.portal-navigation')</div>
        </header>
        <main class="fc-list-content">
            <section class="fc-list-heading"><div><span class="fc-eyebrow">PREENCHIMENTO</span><h2>{{ $process->name }}</h2><p>{{ $process->description ?: 'Preencha os dados para iniciar esta solicitação.' }}</p></div></section>
            @error('flowable') <div class="fc-login-error" role="alert">{{ $message }}</div> @enderror
            <form method="POST" action="{{ route('portal.processes.start.submit', $process) }}" class="fc-start-form" enctype="multipart/form-data" data-conditional-form>
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
                @php($formCards = $process->form_schema[0]['form_cards'] ?? [])
                @if ($formCards)
                    @foreach ($formCards as $card)
                        @php($cardFields = collect($process->form_schema)->filter(fn (array $field): bool => ($field['form_card'] ?? null) === ($card['name'] ?? null)))
                        @if ($cardFields->isNotEmpty())
                            <section class="fc-start-card" data-conditional-card data-visibility-condition="{{ json_encode($card['visible_when'] ?? []) }}" @if (($card['visible_when']['mode'] ?? 'always') !== 'always') hidden @endif>
                                <h3>{{ $card['name'] }}</h3>
                                @foreach ($cardFields as $field)
                                    @include('portal.start-process-field', ['field' => $field])
                                @endforeach
                            </section>
                        @endif
                    @endforeach
                    @foreach ($process->form_schema as $field)
                        @if (! filled($field['form_card'] ?? null)) @include('portal.start-process-field', ['field' => $field]) @endif
                    @endforeach
                @else
                    @foreach ($process->form_schema as $field)
                        @include('portal.start-process-field', ['field' => $field])
                    @endforeach
                @endif
                <div class="fc-form-builder-actions"><a class="fc-button fc-button-secondary" href="{{ route('portal.processes.index') }}">Cancelar</a><button class="fc-button fc-button-primary" type="submit">Enviar solicitação</button></div>
            </form>
        </main>
    </div>
</body>
</html>
