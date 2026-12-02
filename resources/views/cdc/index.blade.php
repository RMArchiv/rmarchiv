@extends('layouts.app')
@section('pagetitle', __('cdc.history'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('cdc.history')" :eyebrow="__('home.community_kicker')" icon="fa-star">
            {!! Breadcrumbs::render('cdc.index') !!}
            @can('create', \App\Models\GamesCoupdecoeur::class)
                <x-slot:actions>
                    <a class="btn btn-primary" href="{{ route('cdc.create') }}">{{ __('app.add_coupdecoeur') }}</a>
                </x-slot:actions>
            @endcan
        </x-common.page-heading>
        <section class="card rm-cdc-history" aria-labelledby="rm-cdc-history">
            <h2 class="card-header h5 mb-0" id="rm-cdc-history">{{ __('app.coupdecoeur') }}</h2>
            <ul class="list-group list-group-flush">
                @forelse($cdcs->reverse() as $c)
                    @include('_partials.tables.game_table_row', ['game' => $c->game, 'awardedAt' => $c->created_at])
                @empty
                    <li class="list-group-item"><x-common.state state="empty" :title="__('cdc.empty')" /></li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
