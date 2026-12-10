<form method="POST" class="m-0" data-forum-subscription="{{ $subscriptionId }}" action="{{ route('board.thread.subscription', $subscriptionId) }}">
    @csrf
    <input type="hidden" name="enabled" value="{{ $subscribed ? 0 : 1 }}">
    <button class="btn btn-secondary" type="submit" aria-pressed="{{ $subscribed ? 'true' : 'false' }}" aria-label="{{ __('forum_subscription.action_label', ['action' => $subscribed ? __('forum_subscription.remove') : __('forum_subscription.add'), 'thread' => $subscriptionId]) }}">
        {{ $subscribed ? __('forum_subscription.remove') : __('forum_subscription.add') }}
    </button>
</form>
