@props(['paginator' => null])

@if ($paginator && method_exists($paginator, 'hasPages') && $paginator->hasPages())
    <nav class="hse-pagination" aria-label="{{ __('ui.common.pagination') }}">
        <p class="hse-pagination__summary small text-body-secondary mb-2">
            {{ __('ui.common.showing', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}
        </p>
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item @if ($paginator->onFirstPage()) disabled @endif">
                <a class="page-link" href="{{ $paginator->previousPageUrl() ?? '#' }}" rel="prev" @if ($paginator->onFirstPage()) tabindex="-1" aria-disabled="true" @endif>
                    <span aria-hidden="true">&laquo;</span>
                    <span class="visually-hidden">{{ __('ui.common.previous') }}</span>
                </a>
            </li>
            @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
                <li class="page-item @if ($page === $paginator->currentPage()) active @endif">
                    <a class="page-link" href="{{ $url }}" @if ($page === $paginator->currentPage()) aria-current="page" @endif>
                        <span class="visually-hidden">{{ __('ui.common.page', ['page' => $page]) }}</span>
                        <span aria-hidden="true">{{ $page }}</span>
                    </a>
                </li>
            @endforeach
            <li class="page-item @if (! $paginator->hasMorePages()) disabled @endif">
                <a class="page-link" href="{{ $paginator->nextPageUrl() ?? '#' }}" rel="next" @if (! $paginator->hasMorePages()) tabindex="-1" aria-disabled="true" @endif>
                    <span aria-hidden="true">&raquo;</span>
                    <span class="visually-hidden">{{ __('ui.common.next') }}</span>
                </a>
            </li>
        </ul>
    </nav>
@endif
