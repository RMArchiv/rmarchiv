@php
    $viewer = Auth::user();
    $unread = $viewer ? $viewer->unreadMessagesCount() : 0;
    $canStaffArchive = \App\Support\GameVisibility::allowsInternalQa($viewer);
    $canManage = $viewer && $viewer->can('managePermissions', \App\Models\User::class);
    $canBoard = $viewer && $viewer->hasPermission('admin-board');
    $canCdc = $viewer && $viewer->can('create', \App\Models\GamesCoupdecoeur::class);
    $canEvents = $viewer && $viewer->can('viewAny', \App\Models\Event::class);
    $canFaq = $viewer && $viewer->hasPermission('create-faq');
    $canGames = $viewer && $viewer->can('create', \App\Models\Game::class);
    $canReports = $viewer && count(array_intersect(['comment', 'board_post'], app(\App\Policies\UserReportPolicy::class)->moderationTypes($viewer))) > 0;
@endphp
<header class="rm-site-header">
    <a class="rm-skip-link" href="#rm-main-content">{{ __('navigation.skip') }}</a>
    <div class="rm-header-inner">
    <div class="rm-header-row">
        @include('_partials.header')
        <form method="POST" action="{{ url('/search') }}" class="rm-global-search" role="search" aria-label="{{ __('app.search') }}" data-rm-global-search data-suggest-category="all" data-labelgames="{{ __('discovery_ui.category_games') }}" data-labeldevelopers="{{ __('discovery_ui.category_developers') }}" data-labelresources="{{ __('discovery_ui.category_resources') }}" data-labelforum="{{ __('discovery_ui.category_forum') }}" data-suggest-url="{{ url('/ac_search_new') }}" data-no-results="{{ __('app.search_nothing_found') }}" data-unavailable="{{ __('navigation.suggestions_unavailable') }}">
            @csrf
            <label class="visually-hidden" for="rm-global-term">{{ __('app.search') }}</label>
            <div class="rm-search-line">
                <input id="rm-global-term" type="search" name="term" class="form-control" maxlength="255" autocomplete="off" placeholder="{{ __('app.search') }}">
                <button class="btn btn-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i><span class="visually-hidden">{{ __('app.search') }}</span></button>
            </div>
            <ul id="rm-global-results" class="rm-search-results" role="listbox" aria-label="{{ __('navigation.suggestions') }}" hidden></ul>
            <span class="visually-hidden" data-rm-search-status role="status"></span>
        </form>
        <div class="rm-header-actions">
            @guest
                <x-common.nav-link class="rm-login-action" path="/login" :label="__('app.login')" />
            @else
                <a class="rm-nav-link rm-message-shortcut" href="{{ url('/messages') }}" aria-label="{{ trans_choice('navigation.unread_messages', $unread, ['count' => $unread]) }}" title="{{ trans_choice('navigation.unread_messages', $unread, ['count' => $unread]) }}" @if(request()->is('messages', 'messages/*')) aria-current="page" @endif>
                    <i class="fa fa-envelope" aria-hidden="true"></i>
                    @if($unread > 0)<span class="badge rm-message-count" aria-hidden="true">{{ $unread }}</span>@endif
                </a>
            @endguest
            <button type="button" class="btn btn-secondary rm-nav-toggle" data-bs-toggle="offcanvas" data-bs-target="#rm-navigation" aria-controls="rm-navigation" aria-label="{{ __('navigation.menu') }}"><i class="fa fa-bars" aria-hidden="true"></i> <span class="rm-menu-label">{{ __('navigation.menu') }}</span></button>
        </div>
    </div>
    <nav aria-label="{{ __('navigation.primary') }}" class="rm-nav-shell">
        <div class="offcanvas-lg offcanvas-end rm-navigation" tabindex="-1" id="rm-navigation" aria-labelledby="rm-navigation-title">
            <div class="offcanvas-header">
                <h2 class="h5 mb-0" id="rm-navigation-title">{{ __('navigation.menu') }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#rm-navigation" aria-label="{{ __('navigation.close') }}"></button>
            </div>
            <div class="offcanvas-body">
                <ul class="rm-nav-groups">
                    <li><x-common.nav-link path="/" :label="__('navigation.home')" /></li>
                    <li><x-common.nav-link path="/games" :label="__('app.games')" /></li>
                    <li><details class="rm-nav-group"><summary>{{ __('navigation.discover') }}</summary>
                        <div class="rm-nav-panel">
                            <x-common.nav-link path="/makers" :label="__('app.makers')" />
                            <x-common.nav-link path="/developer" :label="__('app.developers')" />
                            <x-common.nav-link path="/awards" :label="__('app.awards')" />
                            <x-common.nav-link path="/tags" :label="__('navigation.tags')" />
                            <x-common.nav-link path="/cdc" :label="__('app.coupdecoeur')" />
                            <x-common.nav-link path="/stats" :label="__('navigation.statistics')" />
                            <x-common.nav-link path="/search" :label="__('app.search')" />
                        </div>
                    </details></li>
                    <li><x-common.nav-link path="/resources" :label="__('app.resources')" /></li>
                    <li><details class="rm-nav-group"><summary>{{ __('navigation.community') }}</summary>
                        <div class="rm-nav-panel">
                            <x-common.nav-link path="/news" :label="__('app.news')" />
                            <x-common.nav-link path="/board" :label="__('app.board')" />
                            @if($canEvents)<x-common.nav-link path="/events" :label="__('events.title')" />@endif
                            <x-common.nav-link path="/users" :label="__('app.users')" />
                            <x-common.nav-link path="/faq" :label="__('app.faq')" />
                        </div>
                    </details></li>
                    @auth
                    <li><details class="rm-nav-group"><summary>{{ __('navigation.contribute') }}</summary>
                        <div class="rm-nav-panel">
                            <x-common.nav-link path="/submit" :label="__('contribute.title')" />
                            @if($canGames)
                                <x-common.nav-link path="/games/create" :label="__('app.submit_game')" />
                                <x-common.nav-link path="/resources/create" :label="__('app.submit_resource')" />
                            @endif
                            @can('create', \App\Models\News::class)<x-common.nav-link path="/news/create" :label="__('app.submit_news')" />@endcan
                            <x-common.nav-link path="/submit/logo" :label="__('app.submit_logo')" />
                            <x-common.nav-link path="/logo/vote" :label="__('app.rate_logos')" />
                            <x-common.nav-link path="/missing" :label="__('contribute.all_gaps')" />
                            <x-common.nav-link path="/missing/gamescreens" :label="__('app.missing_screenshots')" />
                            <x-common.nav-link path="/missing/gamefiles" :label="__('app.missing_gamefiles')" />
                            <x-common.nav-link path="/missing/gamedesc" :label="__('app.missing_gamedescriptions')" />
                            <x-common.nav-link path="/missing/notags" :label="__('app.games_without_tags')" />
                        </div>
                    </details></li>
                    <li class="rm-nav-personal"><details class="rm-nav-group" id="rm-account-menu"><summary><i class="fa fa-user-circle" aria-hidden="true"></i><span class="visually-hidden">{{ __('navigation.account') }}:</span><span class="rm-account-name">{{ $viewer->name }}</span></summary>
                        <div class="rm-nav-panel">
                            <x-common.nav-link :path="'/users/'.$viewer->id" :label="__('navigation.profile')" />
                            <x-common.nav-link path="/messages" :label="__('app.unreaded_pms')"> <span class="badge">{{ $unread }}</span></x-common.nav-link>
                            <x-common.nav-link path="/messages/create" :label="__('app.create_new_pm')" />
                            @can('viewAny', \App\Models\UserGameState::class)
                                <x-common.nav-link path="/library" :label="__('library.title')" />
                                @if(config('playtime.enabled') === true)<x-common.nav-link path="/playtime" :label="__('playtime.overview')" />@endif
                            @endcan
                            <x-common.nav-link :path="'/lists/'.$viewer->id" :label="__('app.userlists')" />
                            <x-common.nav-link path="/savegames/manager" :label="__('app.savegame_manager')" />
                            <x-common.nav-link path="/reports" :label="__('navigation.reported_games')" />
                            <x-common.nav-link path="/user_settings" :label="__('app.user_settings')" />
                            <x-common.nav-link path="/playtime/privacy" :label="__('playtime.privacy_title')" />
                            <form method="POST" action="{{ route('logout') }}" class="m-0">@csrf<button type="submit" class="rm-nav-link">{{ __('app.logout') }}</button></form>
                        </div>
                    </details></li>
                    @if($canStaffArchive || $canManage || $canBoard || $canCdc || $canFaq || $canGames || $canEvents || $canReports || $viewer->hasPermission('admin-games'))
                    <li><details class="rm-nav-group" id="rm-admin-menu"><summary><i class="fa fa-cog" aria-hidden="true"></i> {{ __('navigation.administration') }}</summary>
                        <div class="rm-nav-panel">
                            @if($canStaffArchive)<x-common.nav-link path="/staff/archive" :label="__('staff_archive.title')" />@endif
                            @if($canManage)<x-common.nav-link path="/users/perm/role" :label="__('app.user_permissions')" />@endif
                            @if($canBoard)<x-common.nav-link path="/board/create" :label="__('app.add_board_category')" />@endif
                            @if($canCdc)<x-common.nav-link path="/cdc/create" :label="__('app.add_coupdecoeur')" />@endif
                            @if($canEvents)<x-common.nav-link path="/events/create" :label="__('events.create')" />@endif
                            @if($canFaq)<x-common.nav-link path="/faq/create" :label="__('app.add_faq')" />@endif
                            @if($canGames)<x-common.nav-link path="/awards/create" :label="__('app.add_award')" />@endif
                            @if($canReports)<x-common.nav-link path="/reported/comments" :label="__('app.reported_comments')" />@endif
                            @if($viewer->hasPermission('admin-games'))<x-common.nav-link path="/logo/admin" :label="__('navigation.manage_logos')" />@endif
                            @can('manage-genre-taxonomy')<x-common.nav-link path="/admin/genre-taxonomy" :label="__('genre_taxonomy.title')" />@endcan
                        </div>
                    </details></li>
                    @endif
                    @else
                        <li class="rm-nav-personal"><x-common.nav-link path="/register" :label="__('app.register')" /></li>
                    @endauth
                </ul>
            </div>
        </div>
    </nav>
    </div>
</header>
