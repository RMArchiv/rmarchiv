<p class="mb-3" data-forum-thread-state="{{ $thread->closed ? 'closed' : 'open' }}">
    <i class="fa {{ $thread->closed ? 'fa-lock' : 'fa-unlock' }}" aria-hidden="true"></i>
    {{ $thread->closed ? __('forum_moderation.closed') : __('forum_moderation.open') }}
</p>
@can('moderate', $thread)
    @if(in_array(session('forum_moderation_status'), ['closed_success', 'opened_success', 'moved_success'], true))
        <div class="alert alert-success" role="status" data-forum-moderation-status>{{ __('forum_moderation.'.session('forum_moderation_status')) }}</div>
    @endif
    <details class="card mb-3" data-forum-moderation @if($errors->moveThread->any()) open @endif>
        <summary class="card-header fw-bold">{{ __('forum_moderation.actions') }}</summary>
        <div class="card-body">
            <section aria-labelledby="forum-state-heading" class="mb-3">
                <h2 class="h6" id="forum-state-heading">{{ $thread->closed ? __('app.thread_reopen') : __('app.thread_close') }}</h2>
                <p id="forum-state-help">{{ $thread->closed ? __('forum_moderation.reopen_help') : __('forum_moderation.close_help') }}</p>
                <form method="POST" action="{{ route('board.thread.switch.close', [$thread->id, $thread->closed ? 0 : 1]) }}" data-forum-state-form>
                    @csrf
                    <button type="submit" class="btn btn-outline-primary" aria-describedby="forum-state-help">{{ $thread->closed ? __('app.thread_reopen') : __('app.thread_close') }}</button>
                </form>
            </section>
            <section aria-labelledby="forum-move-heading">
                <h2 class="h6" id="forum-move-heading">{{ __('app.move_thread') }}</h2>
                <p>{{ __('forum_moderation.current_category', ['category' => $thread->cat?->title ?? '']) }}</p>
                @if($moveCategories->isEmpty())
                    <p class="mb-0">{{ __('forum_moderation.no_destination') }}</p>
                @else
                    <form method="POST" action="{{ route('board.thread.move', $thread->id) }}" data-forum-move-form>
                        @csrf
                        <label for="new_cat_id" class="form-label">{{ __('app.choose_target_forum') }}</label>
                        <select name="new_cat_id" id="new_cat_id" class="form-select mb-2" required aria-describedby="forum-move-help{{ $errors->moveThread->has('new_cat_id') ? ' forum-move-error' : '' }}" @if($errors->moveThread->has('new_cat_id')) aria-invalid="true" @endif>
                            <option value="">{{ __('forum_moderation.select_destination') }}</option>
                            @foreach($moveCategories as $moveCategory)
                                <option value="{{ $moveCategory->id }}" @selected(is_scalar(old('new_cat_id')) && (string) old('new_cat_id') === (string) $moveCategory->id)>{{ $moveCategory->title }}</option>
                            @endforeach
                        </select>
                        @if($errors->moveThread->has('new_cat_id'))
                            <div id="forum-move-error" class="alert alert-warning" role="alert">{{ $errors->moveThread->first('new_cat_id') }}</div>
                        @endif
                        <p id="forum-move-help">{{ __('forum_moderation.move_help') }}</p>
                        <button type="submit" class="btn btn-outline-primary">{{ __('app.move_thread') }}</button>
                    </form>
                @endif
            </section>
        </div>
    </details>
@endcan
