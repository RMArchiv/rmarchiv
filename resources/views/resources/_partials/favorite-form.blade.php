<form method="POST" action="{{ route('resource-favorites.replace',$favoriteId) }}" data-resource-favorite-form="{{ $favoriteId }}" class="m-0">
    @csrf
    <input type="hidden" name="value" value="{{ $favoriteSelected ? '0' : '1' }}">
    <input type="hidden" name="generation" value="{{ $favoriteGeneration }}">
    <button type="submit" class="btn btn-secondary text-wrap" data-resource-favorite-state="{{ $favoriteSelected ? 'saved' : 'unsaved' }}" aria-label="{{ __('resource_favorites.'.($favoriteSelected ? 'remove_named' : 'add_named'), ['title'=>$favoriteTitle]) }}">
        <i class="fa {{ $favoriteSelected ? 'fa-star' : 'fa-star-o' }}" aria-hidden="true"></i> {{ __('resource_favorites.'.($favoriteSelected ? 'remove' : 'add')) }}
    </button>
</form>
