@extends('layouts.app')
@section('pagetitle', __('contribute.title'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('contribute.title')" :eyebrow="__('home.community_kicker')" :description="__('contribute.intro')" icon="fa-hands-helping" />
    <section class="rm-contribute-section" aria-labelledby="rm-contribute-add">
        <h2 id="rm-contribute-add">{{ __('contribute.add') }}</h2>
        <div class="rm-contribute-grid">
            @can('create', \App\Models\Game::class)
                @include('submit._action', ['path'=>'games/create','label'=>__('app.submit_game'),'description'=>__('contribute.game_desc'),'icon'=>'fa-gamepad'])
            @endcan
            @can('create', \App\Models\Resource::class)
                @include('submit._action', ['path'=>'resources/create','label'=>__('app.submit_resource'),'description'=>__('contribute.resource_desc'),'icon'=>'fa-folder-open'])
            @endcan
            @can('create', \App\Models\News::class)
                @include('submit._action', ['path'=>'news/create','label'=>__('app.submit_news'),'description'=>__('contribute.news_desc'),'icon'=>'fa-newspaper'])
            @endcan
            @include('submit._action', ['path'=>'submit/logo','label'=>__('app.submit_logo'),'description'=>__('contribute.logo_desc'),'icon'=>'fa-image'])
            @include('submit._action', ['path'=>'logo/vote','label'=>__('app.rate_logos'),'description'=>__('contribute.vote_desc'),'icon'=>'fa-star'])
        </div>
    </section>
    <section class="rm-contribute-section" aria-labelledby="rm-contribute-gaps">
        <h2 id="rm-contribute-gaps">{{ __('contribute.gaps') }}</h2>
        <p class="text-muted">{{ __('contribute.gaps_intro') }} <a href="{{ route('missing.index') }}">{{ __('contribute.all_gaps') }}</a></p>
        <div class="rm-contribute-grid">
            @foreach(['gamescreens'=>['app.missing_screenshots','fa-image'],'gamefiles'=>['app.missing_gamefiles','fa-file-archive'],'gamedesc'=>['app.missing_gamedescriptions','fa-align-left'],'notags'=>['app.games_without_tags','fa-tags']] as $kind=>$item)
                @include('submit._action', ['path'=>'missing/'.$kind,'label'=>__($item[0]),'description'=>__('contribute.'.$kind.'_desc'),'icon'=>$item[1]])
            @endforeach
        </div>
    </section>
    @php
        $viewer = Auth::user();
        $adminLinks = [];
        if ($viewer->can('managePermissions', \App\Models\User::class)) $adminLinks[] = ['users/perm/role','app.user_permissions','fa-users'];
        if ($viewer->hasPermission('admin-board')) $adminLinks[] = ['board/create','app.add_board_category','fa-comments'];
        if ($viewer->can('create', \App\Models\GamesCoupdecoeur::class)) $adminLinks[] = ['cdc/create','app.add_coupdecoeur','fa-star'];
        if ($viewer->hasPermission('create-faq')) $adminLinks[] = ['faq/create','app.add_faq','fa-question-circle'];
        if ($viewer->can('create', \App\Models\Game::class)) $adminLinks[] = ['awards/create','app.add_award','fa-trophy'];
        if ($viewer->can('create', \App\Models\Event::class)) $adminLinks[] = ['events/create','events.create','fa-calendar'];
        if (count(array_intersect(['comment','board_post'], app(\App\Policies\UserReportPolicy::class)->moderationTypes($viewer))) > 0) $adminLinks[] = ['reported/comments','app.reported_comments','fa-flag'];
    @endphp
    @if($adminLinks)
        <section class="rm-contribute-section" aria-labelledby="rm-contribute-admin">
            <h2 id="rm-contribute-admin">{{ __('navigation.administration') }}</h2>
            <div class="rm-contribute-grid">
                @foreach($adminLinks as [$path,$label,$icon])
                    @include('submit._action', ['path'=>$path,'label'=>__($label),'description'=>null,'icon'=>$icon])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
