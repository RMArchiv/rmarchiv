@extends('layouts.app')
@section('pagetitle', __('app.changelog').' – '.$game->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.changelog').' – '.$game->title" :eyebrow="__('history_ui.eyebrow')" :description="__('history_ui.intro')" icon="fa-history">
        {!! Breadcrumbs::render('game.changelog', $game) !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('games.show', $game->id) }}">{{ __('history_ui.back') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p class="text-muted">{{ trans_choice('history_ui.count', $activity->total(), ['count'=>$activity->total()]) }}</p>
    <div class="d-grid gap-3">
        @forelse($activity as $a)
            @php
                $entry = \App\Support\GameHistory::publicEntry($a);
                $fields = array_unique(array_map(fn ($field) => __('history_ui.fields.'.$field), $entry['fields']));
                $actor = in_array($a->causer_type, $userTypes, true) ? $actors->get($a->causer_id) : null;
                $event = $entry['event'] === 'other' ? __('game_context.other_event') : __('history_ui.events.'.$entry['event']);
            @endphp
            <article class="card" data-history-entry="{{ $a->id }}">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <h2 class="h5 text-break mb-0">{{ $event }}</h2>
                        @if($a->created_at)<time class="text-muted" datetime="{{ $a->created_at->toAtomString() }}">{{ $a->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>@endif
                    </div>
                    <p class="mt-2 mb-2 text-break">{{ __('app.activity_by') }}:
                        @if($actor)
                            <a href="{{ action('UserController@show', $actor->id) }}">{{ $actor->name }}</a>
                        @else
                            {{ __('app.user_not_found') }}
                        @endif
                    </p>
                    @if($fields)
                        <p class="mb-1">{{ __('app.change') }}</p>
                        <ul class="list-unstyled d-flex flex-wrap gap-2 mb-0" data-history-fields>
                            @foreach($fields as $field)
                                <li class="border rounded px-2 py-1 text-break">{{ $field }}</li>
                            @endforeach
                        </ul>
                    @elseif($entry['event'] === 'updated')
                        <p class="text-muted mb-0">{{ __('history_ui.fields_unavailable') }}</p>
                    @endif
                </div>
            </article>
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('history_ui.empty')" /></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $activity->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
