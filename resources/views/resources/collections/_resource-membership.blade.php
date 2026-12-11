<section class="card card-body mt-3" data-resource-collection-memberships>
    <h2 class="h5">{{ __('resource_collections.title') }}</h2>
    <p class="small text-muted">{{ __('resource_collections.private') }}</p>
    @forelse($collectionState['choices'] as $choice)
        <form method="POST" action="{{ route('resource-collections.replace-item',[$choice['id'],$resource->id]) }}" class="d-flex flex-wrap align-items-center gap-2 mb-2" data-resource-collection-choice="{{ $choice['id'] }}">
            @csrf
            <input type="hidden" name="generation" value="{{ $collectionState['generation'] }}">
            <input type="hidden" name="value" value="{{ $choice['selected'] ? '0' : '1' }}">
            <a class="text-break" style="min-width:0;max-width:100%" href="{{ route('resource-collections.show',[$choice['id']]) }}">{{ $choice['title'] }}</a>
            <button type="submit" class="btn btn-secondary" aria-label="{{ __('resource_collections.'.($choice['selected']?'remove_from':'add_to'),['title'=>$choice['title']]) }}">{{ __('resource_collections.'.($choice['selected']?'remove_item':'add_item')) }}</button>
        </form>
    @empty
        <p>{{ __('resource_collections.empty') }}</p>
    @endforelse
    <a class="btn btn-secondary align-self-start" href="{{ route('resource-collections.index') }}">{{ __('resource_collections.manage') }}</a>
</section>
