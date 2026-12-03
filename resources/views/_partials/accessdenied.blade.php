@section('pagetitle', __('app.accessdenied'))
<x-common.page-heading :title="__('app.accessdenied')" :eyebrow="__('app.403_error')" icon="fa-lock" />
<x-common.state state="forbidden" :title="__('app.your_permissions_are_too_low')">
    <a class="btn btn-secondary" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
</x-common.state>
