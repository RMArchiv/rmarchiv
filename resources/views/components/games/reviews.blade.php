@props(['game','reviewData','votes'])
<section id="game-reviews" class="card mt-4 rm-detail-section" aria-labelledby="rm-review-heading" tabindex="-1">
    <h2 class="card-header h5 mb-0" id="rm-review-heading">{{ __('game_reviews.title') }}</h2>
    <div class="card-body">
        <p class="small text-muted">{{ __('game_reviews.intro') }}</p>
        <div class="rm-review-summary" data-review-up="{{ $votes['up'] }}" data-review-down="{{ $votes['down'] }}">
            <div><i class="fa fa-thumbs-up" aria-hidden="true"></i> <strong>{{ $votes['up'] }}</strong> {{ __('game_reviews.positive') }}</div>
            <div><i class="fa fa-thumbs-down" aria-hidden="true"></i> <strong>{{ $votes['down'] }}</strong> {{ __('game_reviews.negative') }}</div>
        </div>
        @forelse($reviewData['reviews'] as $review)
            <x-games.vote-entry :game="$game" :vote="$review" :has-comment="\App\Support\GameReviews::hasComment($review)" :current="in_array((int)$review->id,$reviewData['currentIds'],true)" />
        @empty
            <p class="text-muted mt-3 mb-0" data-reviews-empty>{{ __('game_reviews.empty') }}</p>
        @endforelse
        <div class="mt-4 border-top pt-3">
            <h3 class="h6">{{ __('game_reviews.add') }}</h3>
            @can('create',[\App\Models\Comment::class,'game'])
                @if($reviewData['viewerRated'])
                    <p class="mb-0 text-muted" data-review-already>{{ __('game_reviews.already') }}</p>
                @else
                    <form method="POST" action="{{ action('CommentController@add') }}" data-review-form>
                        @csrf
                        <input type="hidden" name="content_id" value="{{ $game->id }}">
                        <input type="hidden" name="content_type" value="game">
                        <input type="hidden" name="entry_kind" value="review">
                        <fieldset>
                            <legend class="h6">{{ __('game_reviews.choose') }}</legend>
                            <div class="d-flex flex-wrap gap-3">
                                <button class="btn btn-primary" type="submit" name="rating" value="up"><i class="fa fa-thumbs-up" aria-hidden="true"></i> {{ __('game_reviews.positive') }}</button>
                                <button class="btn btn-secondary" type="submit" name="rating" value="down"><i class="fa fa-thumbs-down" aria-hidden="true"></i> {{ __('game_reviews.negative') }}</button>
                            </div>
                        </fieldset>
                        <p class="small text-muted mt-2 mb-0">{{ __('game_reviews.vote_only') }} <a class="text-decoration-underline" href="#game-comments">{{ __('app.comments') }}</a></p>
                    </form>
                @endif
            @else
                @guest
                    <a class="btn btn-secondary" href="{{ route('login') }}">{{ __('game_reviews.login') }}</a>
                @else
                    <p class="text-muted mb-0">{{ __('app.your_permissions_are_too_low') }}</p>
                @endguest
            @endcan
        </div>
    </div>
</section>
