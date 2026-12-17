@if ($paginator->hasPages())
    <nav class="fc-user-pagination" role="navigation" aria-label="Paginação de contas">
        <p class="fc-user-pagination-summary">Exibindo <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> de <strong>{{ number_format($paginator->total(), 0, ',', '.') }}</strong> contas</p>
        <div class="fc-user-pagination-links">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true">Anterior</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev">Anterior</a>
            @endif
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="fc-user-page-ellipsis" aria-hidden="true">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next">Próxima</a>
            @else
                <span aria-disabled="true">Próxima</span>
            @endif
        </div>
    </nav>
@endif
