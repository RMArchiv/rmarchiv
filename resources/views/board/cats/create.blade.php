@extends('layouts.app')
@section('pagetitle', __('forum_admin.categories'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('forum_admin.categories')" :eyebrow="__('navigation.administration')" :description="__('forum_admin.category_intro')" icon="fa-folder-open">
        <x-slot:actions><a class="btn btn-secondary" href="{{ url('/board') }}">{{ __('app.board') }}</a></x-slot:actions>
    </x-common.page-heading>
    <x-common.form-errors />
    <div class="row g-3">
        <section class="col-lg-7">
            <div class="card card-body">
                <h2 class="h5">{{ __('forum_admin.existing') }} ({{ $cats->count() }})</h2>
                <div class="d-grid gap-2">
                    @forelse($cats as $cat)
                        <article class="border rounded p-3 text-break" data-forum-category="{{ $cat->catid }}">
                            <h3 class="h6"><a href="{{ route('board.cat.show', $cat->catid) }}">{{ $cat->cattitle }}</a></h3>
                            <p class="text-muted mb-2">{{ __('forum_admin.order') }}: <span data-category-order>{{ $cat->catorder }}</span> · {{ __('forum_admin.threads') }}: {{ $cat->catthreads }} · {{ __('forum_admin.posts') }}: {{ $cat->catposts }}
                                @if($cat->catdate) · <time datetime="{{ \Carbon\Carbon::parse($cat->catdate)->toAtomString() }}">{{ \Carbon\Carbon::parse($cat->catdate)->locale(app()->getLocale())->isoFormat('LL') }}</time>@endif
                            </p>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach(['down'=>['fa-arrow-up','app.category_move_up'],'up'=>['fa-arrow-down','app.category_move_down']] as $direction=>[$icon,$label])
                                    <form method="POST" action="{{ route('board.cat.order', [$cat->catid, $direction]) }}">
                                        @csrf
                                        <button class="btn btn-secondary btn-sm" type="submit"><i class="fa {{ $icon }}" aria-hidden="true"></i> {{ __($label) }}</button>
                                    </form>
                                @endforeach
                            </div>
                            @if((int) $cat->catthreads === 0 && (int) $cat->catposts === 0)
                                <details class="mt-3" data-forum-category-delete>
                                    <summary class="text-break">{{ __('forum_admin.delete_category') }}</summary>
                                    <form method="POST" action="{{ route('board.cat.delete', $cat->catid) }}" class="mt-2 d-grid gap-2">
                                        @csrf
                                        @method('DELETE')
                                        <p class="mb-0">{{ __('forum_admin.delete_warning', ['name' => $cat->cattitle]) }}</p>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="confirm" value="1" id="delete-category-{{ $cat->catid }}" required>
                                            <label class="form-check-label" for="delete-category-{{ $cat->catid }}">{{ __('forum_admin.confirm_delete') }}</label>
                                        </div>
                                        <div><button class="btn btn-danger btn-sm" type="submit">{{ __('forum_admin.delete_category') }}</button></div>
                                    </form>
                                </details>
                            @endif
                        </article>
                    @empty
                        <x-common.state state="empty" :title="__('forum_admin.no_categories')" />
                    @endforelse
                </div>
            </div>
        </section>
        <section class="col-lg-5">
            <form method="POST" action="{{ route('board.cat.store') }}" class="card" data-forum-category-form>
                @csrf
                <div class="card-body d-grid gap-3">
                    <h2 class="h5">{{ __('forum_admin.create_category') }}</h2>
                    <x-common.field name="name" :label="__('forum_admin.name')" maxlength="255" required />
                    <x-common.field name="desc" :label="__('app.description')" maxlength="1024" required />
                </div>
                <div class="card-footer rm-form-actions"><button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button></div>
            </form>
        </section>
    </div>
</div>
@endsection
