@php
    $marker = $libraryMarkers[$game->id] ?? ['status'=>null,'favorite'=>false];
@endphp
<div id="library-marker-{{ $game->id }}" class="rm-library-markers d-flex flex-wrap gap-2 align-items-center" data-library-markers="{{ $game->id }}" data-library-status="{{ $marker['status'] ?? 'none' }}" data-library-favorite="{{ (int)$marker['favorite'] }}">
    <form method="POST" action="{{ route('library.mark',$game->id) }}" class="m-0">
        @csrf
        <input type="hidden" name="return_to" value="{{ $libraryReturn }}">
        <input type="hidden" name="field" value="favorite">
        <button type="submit" name="value" value="{{ $marker['favorite'] ? '0' : '1' }}" class="btn btn-sm {{ $marker['favorite'] ? 'btn-primary' : 'btn-secondary' }}" aria-pressed="{{ $marker['favorite'] ? 'true' : 'false' }}" aria-label="{{ __('library.favorite') }}: {{ $game->title }}" data-library-favorite-button><i class="fa {{ $marker['favorite'] ? 'fa-star' : 'fa-star-o' }}" aria-hidden="true"></i> {{ __('library.favorite') }}</button>
    </form>
    <form method="POST" action="{{ route('library.mark',$game->id) }}" class="d-flex flex-wrap gap-1 align-items-center m-0">
        @csrf
        <input type="hidden" name="return_to" value="{{ $libraryReturn }}">
        <input type="hidden" name="field" value="status">
        <label class="visually-hidden" for="library-status-{{ $game->id }}">{{ __('library.status') }}: {{ $game->title }}</label>
        <select name="value" id="library-status-{{ $game->id }}" class="form-select form-select-sm" data-library-status-select>
            <option value="none">{{ __('library.statuses.none') }}</option>
            @foreach(\App\Models\UserGameState::STATUSES as $status)
                <option value="{{ $status }}" @selected($marker['status']===$status)>{{ __('library.statuses.'.$status) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-sm btn-secondary" aria-label="{{ __('library.save') }}: {{ $game->title }}" data-library-status-save>{{ __('library.save') }}</button>
    </form>
    @if((int)session('library_marker_saved') === (int)$game->id)
        <span role="status" class="small">{{ __('library.saved') }}</span>
    @endif
</div>
