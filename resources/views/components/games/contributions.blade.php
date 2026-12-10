@props(['game'])
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <h2 class="card-header h5 mb-0">{{ __('app.awards') }}</h2>
            <ul class="list-group">
                @forelse($game->awards as $award)
                    @php
                        $complete = $award->cat && $award->page && $award->subcat
                            && (int) $award->cat->award_page_id === (int) $award->page->id
                            && (int) $award->subcat->cat_id === (int) $award->cat->id
                            && (int) $award->subcat->page_id === (int) $award->page->id;
                        $medal = [1=>'gold',2=>'silver',3=>'bronze'][(int) $award->place] ?? null;
                    @endphp
                    <li class="list-group-item" data-context-award="{{ $award->id }}">
                        @if($medal)<img src="/assets/medal_{{ $medal }}.png" alt="" aria-hidden="true">@endif
                        @if($complete)
                            ({{ $award->cat->year }}) {{ __('app.place') }} {{ $award->place }} – {{ $award->page->title }}
                            <a href="{{ url('awards', $award->cat->id) }}">{{ $award->cat->title }} – {{ $award->subcat->title }}</a>
                        @else
                            {{ __('app.place') }} {{ $award->place }} – <span class="text-muted" data-context-award-unavailable>{{ __('game_context.award_unavailable') }}</span>
                        @endif
                    </li>
                @empty
                    <li class="list-group-item">{{ __('app.game_no_awards') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <h2 class="card-header h5 mb-0">{{ __('app.user_credits') }}</h2>
            <ul class="list-group">
                @forelse($game->credits as $credit)
                    <li class="list-group-item" data-context-credit="{{ $credit->id }}">
                        @if($credit->user)
                            <a href="{{ url('users', $credit->user->id) }}" class="user"><img width="16" src="//{{ config('app.avatar_path') }}?gender=male&amp;id={{ $credit->user->id }}" alt="" class="avatar" aria-hidden="true"> {{ $credit->user->name }}</a>
                        @else
                            <span class="text-muted" data-context-credit-unknown>{{ __('game_context.contributor_unknown') }}</span>
                        @endif
                        [{{ $credit->type?->title ?? __('game_context.credit_type_unknown') }}]
                    </li>
                @empty
                    <li class="list-group-item">{{ __('app.no_user_credits_added') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
