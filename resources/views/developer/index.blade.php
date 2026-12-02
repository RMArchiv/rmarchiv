@extends('layouts.app')
@section('pagetitle', __('app.developers'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.developers')" :eyebrow="__('home.archive')" icon="fa-users">
            {!! Breadcrumbs::render('developers') !!}
        </x-common.page-heading>
        <section class="card rm-directory" aria-labelledby="rm-directory-heading">
            <div class="card-header">
                <h2 class="h5 mb-0" id="rm-directory-heading">{{ __('app.developers') }}</h2>
            </div>
            <div class="rm-scroll-table" role="region" aria-labelledby="rm-directory-heading" tabindex="0">
                <table class="table table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            @foreach(['devname'=>'app.developer', 'gamecount'=>'app.games'] as $key => $label)
                                <th scope="col" @if($orderby === $key) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    <a class="rm-directory-sort" href="{{ route('developer.index.sorted', [$key, $orderby === $key && $direction === 'asc' ? 'desc' : 'asc']) }}">
                                        {{ __($label) }}
                                        @if($orderby === $key)
                                            <i class="fa {{ $direction === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down' }}" aria-hidden="true"></i>
                                        @endif
                                    </a>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($developer as $dev)
                            <tr>
                                <td><a class="rm-directory-name" href="{{ url('developer', $dev->devid) }}">{{ $dev->devname }}</a></td>
                                <td><span class="rm-directory-count">{{ $dev->gamecount }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="2"><x-common.state state="empty" :title="__('app.search_nothing_found')" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($developer instanceof \Illuminate\Pagination\LengthAwarePaginator && $developer->hasPages())
                <div class="card-footer">{{ $developer->links('vendor.pagination.bootstrap-4') }}</div>
            @endif
        </section>
    </div>
@endsection
