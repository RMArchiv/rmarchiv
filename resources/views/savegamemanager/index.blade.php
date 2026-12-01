@extends('layouts.app')
@section('pagetitle', trans('app.savegame_manager'))
@section('content')
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="page-header">
                    <h1>{{ trans('app.savegame_manager') }}</h1>
                    {!! Breadcrumbs::render('savegamemanager.index') !!}
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        {{ trans('app.list_with_savegames_newest_on_top') }}
                    </div>
                    <ul class="list-group">
                        @foreach($games as $g)
                            <li class="list-group-item">
                                <div class="float-end">
                                <span class="badge">
                                    {{ $g->save_count }} {{ trans('app.savegames') }}
                                </span>
                                </div>
                                <a href="{{ action('SavegameManagerController@show', [$g->exportGamefile->id]) }}">
                                <span class="typeiconlist">
                                    <span class="typei type_{{ $g->exportGamefile->gamefiletype->short }}" title="{{$g->exportGamefile->gamefiletype->title}}">{{ $g->exportGamefile->gamefiletype->title }}</span>
                                </span>
                                    <span class="platformiconlist">
                                    <span class="typei type_{{ $g->exportGamefile->game->maker->short }}" title="{{ $g->exportGamefile->game->maker->title }}">
                                        {{ $g->exportGamefile->game->maker->title }}
                                    </span>
                                </span>
                                    {{ $g->exportGamefile->game->title }}
                                    @if($g->exportGamefile->game->subtitle)
                                        -
                                        <small>{{ $g->exportGamefile->game->subtitle }}</small>
                                    @endif
                                    -
                                    {{ $g->exportGamefile->release_version }}
                                    @if ($g->exportGamefile->trashed())
                                        <span class="text-muted">({{ trans('app.archive_withdrawn_heading') }})</span>
                                    @endif
                                </a>

                                <span class="text-muted"> :: {{ trans('app.last_savegame') }} {{ \Carbon\Carbon::parse($g->updated_at)->diffForHumans() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>

@endsection