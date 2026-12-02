@extends('layouts.app')
@section('pagetitle', $award->title.' – '.$award->year)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$award->title.' – '.$award->year" :eyebrow="$award->awardpage?->title ?? __('app.awards')" icon="fa-trophy">
            {!! Breadcrumbs::render('awards.show', $award) !!}
            @if($award->month >= 1 && $award->month <= 12)<p class="mb-0">{{ __('app.month.'.$award->month) }}</p>@endif
        </x-common.page-heading>
        <div class="rm-award-sections">
            @forelse($award->subcats as $category)
                <section class="card" aria-labelledby="rm-award-category-{{ $category->id }}">
                    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <h2 class="h5 mb-0" id="rm-award-category-{{ $category->id }}">{{ $category->title }}</h2>
                        @can('create', \App\Models\Game::class)
                            <a class="btn btn-sm btn-primary" href="{{ route('awards.gameadd', $category->id) }}">{{ __('app.add_game_to_award') }}</a>
                        @endcan
                    </div>
                    <ul class="list-group list-group-flush">
                        @forelse($category->game_awards as $entry)
                            @include('_partials.tables.game_table_row', ['game' => $entry->game, 'awardEntry' => $entry])
                        @empty
                            <li class="list-group-item"><x-common.state state="empty" :title="__('awards.no_games')" /></li>
                        @endforelse
                    </ul>
                </section>
            @empty
                <x-common.state state="empty" :title="__('awards.no_categories')" />
            @endforelse
        </div>
    </div>
@endsection
