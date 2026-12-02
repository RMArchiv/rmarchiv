@extends('layouts.app')
@section('pagetitle', __('shoutbox.history'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('shoutbox.history')" :eyebrow="__('app.shoutbox')" icon="fa-comments">
            {!! Breadcrumbs::render('shoutbox') !!}
        </x-common.page-heading>
        <section class="card rm-shout-history" aria-labelledby="rm-shout-history-heading">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h2 class="h5 mb-0" id="rm-shout-history-heading">{{ __('app.shouts') }}</h2>
                <span class="text-muted">{{ number_format($shoutbox->total(), 0, ',', '.') }}</span>
            </div>
            @include('shoutbox._entries')
            @if($shoutbox->hasPages())
                <div class="card-footer">
                    {{ $shoutbox->links('vendor.pagination.bootstrap-4') }}
                </div>
            @endif
        </section>
    </div>
@endsection
