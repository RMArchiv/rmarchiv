@props(['action', 'buttonClass' => 'btn btn-sm btn-outline-danger'])

<details class="d-inline-block">
    <summary class="{{ $buttonClass }}">{{ trans('app.delete') }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2">
        @csrf
        <button type="submit" class="btn btn-sm btn-danger">{{ trans('app.confirm_delete') }}</button>
    </form>
</details>
