@php
    $eligible = collect($users)->concat($latestUsers)->concat($preselect)->unique('id');
    $oldRecipients = old('recipients');
    $selectedRecipients = is_array($oldRecipients)
        ? $eligible->filter(fn ($user) => in_array((string) $user->id, array_map('strval', array_filter($oldRecipients, 'is_scalar')), true))
        : collect($preselect);
    $selectedIds = $selectedRecipients->pluck('id')->map(fn ($id) => (string) $id)->all();
@endphp
<div class="recipient-section">
    <div class="mb-2" role="group" aria-labelledby="rm-recipient-label">
        <span class="form-label d-block" id="rm-recipient-label">{{ __('app.recipients') }}</span>
        <div id="recipient-list" class="form-control d-flex gap-1 flex-wrap">
        @foreach ($selectedRecipients as $user)
            <button type="button" data-userid="{{ $user->id }}" data-username="{{ $user->name }}"
            onclick="removeRecipient(event)"
            class="btn-group btn btn-secondary d-flex flex-shrink gap-2 align-items-center"
            data-toggle="buttons">
                <input type="hidden" name="recipients[]" value="{{ $user->id }}">
                <i class="fa fa-xmark" aria-hidden="true"></i>
                <span class="rm-recipient-name">{{ $user->name }}</span>
                <span class="visually-hidden">{{ __('app.delete') }}</span>
            </button>
        @endforeach
        </div>

    </div>
    {{-- template for recipient button --}}
    <template id="rm-recipient-template">
        <button data-userid="0" data-username=""
            class="btn-group btn btn-secondary d-flex flex-shrink gap-2 align-items-center"
            type="button"
            data-toggle="buttons">
            <input type="hidden" name="recipients[]" value="0">
            <i class="fa fa-xmark" aria-hidden="true"></i>
            <span class="rm-recipient-name"></span>
            <span class="visually-hidden">{{ __('app.delete') }}</span>
        </button>
    </template>

    <div class="form-horizontal">
        <fieldset>
            <div class="form-group">
                <div class="" id="row_user">
                    <input autocomplete="off" type="text"
                        class="d-none form-control auto" id="user" name="user">
                    <div class="searchbar"></div>
                </div>
            </div>
        </fieldset>
        <script type="module">
            createAutocomplete({
                apiPath: () => {
                    return "ac_user"
                },
                placeholder: "{{ trans('app.search') }}",
                searchbarSelector: "#row_user .searchbar",
                noResults: '{{ trans('app.user_not_found') }}',
                type: "list",
                action: "custom",
                selectionFunction: (a, b) => selectedRecipient(a, b),
                inputSelector: "#row_user .auto",
                limit: 5,
                additionalProps: {}
            });
        </script>
    </div>

    <div class="latest-overview">
        @if (count($latestUsers) > 0)
        <div class="fa fa-history w-auto ms-3 me-3"></div>
        @foreach ($latestUsers as $user)
            <div data-userid="{{ $user->id }}" data-username="{{ $user->name }}"
                class="btn-group mb-1" data-toggle="buttons">
                <label class="btn btn-secondary d-flex gap-2 align-items-center lh-1">
                    <input class="form-check-input" type="checkbox" autocomplete="off" name="recipients[]"
                        value="{{ $user->id }}" @if(in_array((string) $user->id, $selectedIds, true)) checked disabled @endif> {{ $user->name }}
                </label>
            </div>
        @endforeach
        @endif
    </div>
</div>
<script type="module">
    setupCheckBoxes(".total-overview");
    setupCheckBoxes(".latest-overview");
</script>