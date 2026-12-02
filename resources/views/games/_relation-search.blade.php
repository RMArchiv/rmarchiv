<div id="rm-relation-{{ $target }}" class="rm-edit-search mb-3" hidden>
    <label class="form-label" for="rm-relation-{{ $target }}-input">{{ $searchLabel }}</label>
    <div class="searchbar"></div>
    <p class="form-text">{{ __('game_edit_ui.search_help') }}</p>
</div>
<script type="module">
    const target = @json($target);
    const container = document.getElementById('rm-relation-'+target);
    createAutocomplete({
        apiPath: () => @json($endpoint),
        placeholder: @json(__('app.search')),
        searchbarSelector: '#'+container.id+' .searchbar',
        noResults: @json($noResults),
        type: 'list',
        action: 'find',
        inputSelector: '#'+target,
        changeInputOnChange: false,
        limit: 5,
        additionalProps: {detachedMediaQuery:'none',id:container.id+'-input'}
    });
    const input=container.querySelector('input');
    if(input){container.querySelector('label').htmlFor=input.id;container.hidden=false;}
</script>
