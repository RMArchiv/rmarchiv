@extends('layouts.app')
@section('pagetitle', __('app.maker'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.maker')" :eyebrow="__('home.archive')" icon="fa-code">
            {!! Breadcrumbs::render('maker') !!}
        </x-common.page-heading>
        <section class="card rm-directory" aria-labelledby="rm-directory-heading">
            <div class="card-header d-flex align-items-center justify-content-between gap-2">
                <h2 class="h5 mb-0" id="rm-directory-heading">{{ __('app.maker') }}</h2>
                <span class="text-muted">{{ __('app.games') }}</span>
            </div>
            <ul class="list-group list-group-flush">
                @forelse($makers as $mk)
                    <li class="list-group-item rm-directory-row">
                        <a class="rm-directory-name" href="{{ route('maker.show', [$mk->id]) }}">{{ $mk->title }}</a>
                        <span class="rm-directory-count">{{ $mk->games_count }}</span>
                    </li>
                @empty
                    <li class="list-group-item"><x-common.state state="empty" :title="__('app.search_nothing_found')" /></li>
                @endforelse
            </ul>
            @if($makers instanceof \Illuminate\Pagination\LengthAwarePaginator && $makers->hasPages())
                <div class="card-footer">{{ $makers->links('vendor.pagination.bootstrap-4') }}</div>
            @endif
        </section>
    </div>
@endsection
