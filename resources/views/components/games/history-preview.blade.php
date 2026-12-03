@props(['game','entries'])
<section id="game-history" class="card mt-4 rm-detail-section" aria-labelledby="rm-detail-history-heading" tabindex="-1">
    <h2 class="card-header h5 mb-0" id="rm-detail-history-heading">{{ __('history_ui.eyebrow') }}</h2>
    <div class="card-body">
        <p class="small text-muted">{{ __('game_context.history_intro') }}</p>
        @if($entries->isEmpty())
            <p class="text-muted" data-history-empty>{{ __('history_ui.empty') }}</p>
        @else
            <ol class="list-unstyled mb-3 rm-history-preview">
                @foreach($entries as $entry)
                    <li class="rm-history-preview-item" data-history-preview="{{ $entry['id'] }}">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <strong>{{ $entry['event'] === 'other' ? __('game_context.other_event') : __('history_ui.events.'.$entry['event']) }}</strong>
                            @if($entry['date'])<time class="small text-muted" datetime="{{ $entry['date']->toAtomString() }}">{{ $entry['date']->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>@endif
                        </div>
                        @if($entry['fields'])
                            <p class="small mb-0">{{ implode(' · ', array_unique(array_map(fn ($field) => __('history_ui.fields.'.$field), $entry['fields']))) }}</p>
                        @elseif($entry['event'] === 'updated')
                            <p class="small text-muted mb-0">{{ __('history_ui.fields_unavailable') }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
        <a class="btn btn-secondary" data-full-history href="{{ route('history.game.index',$game->id) }}">{{ __('game_context.full_history') }}</a>
    </div>
</section>
