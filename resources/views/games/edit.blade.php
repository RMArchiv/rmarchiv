@extends('layouts.app')
@section('pagetitle', trans('app.edit_game'))
@section('content')
    <div class="container rm-game-edit">
        <x-common.page-heading :title="$game->title" :description="$game->subtitle" :eyebrow="__('app.edit_game')" icon="fa-edit">
            <x-slot:actions>
                <x-common.iconbutton icon="fa fa-arrow-left" :href="url('games', $game->id)">{{ __('design.back_to_game') }}</x-common.iconbutton>
            </x-slot:actions>
            {!! Breadcrumbs::render('game-edit', $game) !!}
        </x-common.page-heading>
        <x-common.form-errors />
        <nav class="rm-game-section-nav" aria-label="{{ __('design.game_sections') }}">
            <a href="#edit-general">{{ __('app.general_information') }}</a>
            <a href="#edit-description">{{ __('app.description') }}</a>
            <a href="#edit-links">{{ __('app.links') }}</a>
            <a href="#edit-developers">{{ __('app.developers') }}</a>
            <a href="#edit-tags">{{ __('app.added_tags') }}</a>
            <a href="#edit-credits">{{ __('app.user_credits') }}</a>
        </nav>
        <form method="POST" action="{{route('games.update', $game->id)}}">
            @method("PUT")
            @csrf
        <div class="row">
            <div class="col-md-12">
                <div class="card form rm-edit-form">
                    <div class="card-header" id="edit-general">
                        {{trans('app.general_information')}}
                    </div>
                    <div class="card-body">
                        <div class="rm-edit-grid">
                            <x-common.field name="title" :label="__('app.gametitle')" :value="$game->title" required maxlength="255" />
                            <x-common.field name="subtitle" :label="__('app.gamesubtitle')" :value="$game->subtitle" maxlength="255" />
                            @php($selectedMaker = is_scalar(old('maker', $game->maker_id)) ? old('maker', $game->maker_id) : '0')
                            <x-common.select-field name="maker" :label="__('app.maker')" required>
                                <option value="0" @selected((string) $selectedMaker === '0')>{{ __('app.choose_maker') }}</option>
                                @foreach($makers as $maker)
                                    <option value="{{ $maker->id }}" @selected((string) $selectedMaker === (string) $maker->id)>{{ $maker->title }}</option>
                                @endforeach
                            </x-common.select-field>
                            @php($selectedLanguage = is_scalar(old('language', $langs->firstWhere('id', $game->lang_id)?->short)) ? old('language', $langs->firstWhere('id', $game->lang_id)?->short) : '0')
                            <x-common.select-field name="language" :label="__('app.language')" required>
                                <option value="0" @selected((string) $selectedLanguage === '0')>{{ __('app.choose_language') }}</option>
                                @foreach($langs as $lang)
                                    <option value="{{ $lang->short }}" @selected((string) $selectedLanguage === (string) $lang->short)>{{ $lang->name }}</option>
                                @endforeach
                            </x-common.select-field>
                            <fieldset class="rm-edit-wide">
                                <legend class="form-label">{{ __('app.release_date') }}</legend>
                                @php($reldate = $game->release_date ? \Carbon\Carbon::parse($game->release_date) : null)
                                <div class="rm-edit-date">
                                    @foreach(['day' => 31, 'month' => 12, 'year' => (int) date('Y')] as $part => $last)
                                        <div class="rm-field">
                                            <label class="form-label" for="releasedate_{{ $part }}">{{ __('app.release_date_'.$part) }}</label>
                                            @php($chosen = old('releasedate_'.$part, $reldate && $reldate->year !== -1 ? $reldate->{$part} : 0))
                                            <select name="releasedate_{{ $part }}" id="releasedate_{{ $part }}" class="form-select @error('releasedate_'.$part) is-invalid @enderror" @error('releasedate_'.$part) aria-invalid="true" aria-describedby="releasedate_{{ $part }}-error" @enderror>
                                                <option value="0">{{ __('app.release_date_'.$part) }}</option>
                                                @for($i = $part === 'year' ? 1990 : 1; $i <= $last; $i++)
                                                    <option value="{{ $i }}" @selected(is_scalar($chosen) && (string) $chosen === (string) $i)>{{ $part === 'month' ? __('app.month.'.$i) : $i }}</option>
                                                @endfor
                                            </select>
                                            @error('releasedate_'.$part)<div class="invalid-feedback" id="releasedate_{{ $part }}-error">{{ $message }}</div>@enderror
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                            <x-common.field name="atelier_id" :label="__('app.atelier_id')" :value="$game->atelier_id" />
                            <x-common.field name="makerpendium_article" :label="__('design.makerpendium_url')" :value="$game->makerpendium_article" />
                            <div class="rm-edit-wide">
                                @php($selectedLicense = is_scalar(old('license', $game->license_id)) ? old('license', $game->license_id) : '0')
                                <x-common.select-field name="license" :label="__('app.license')">
                                    <option value="0" @selected((string) $selectedLicense === '0')>{{ __('app.choose_license') }}</option>
                                    @foreach($licenses as $license)
                                        <option value="{{ $license->id }}" @selected((string) $selectedLicense === (string) $license->id)>{{ $license->title }}</option>
                                    @endforeach
                                </x-common.select-field>
                            </div>
                        </div>
                    </div>

                    <div class="card-header" id="edit-description">
                        {{trans('app.description')}}
                    </div>
                    <div class="card-body">
                        <label class="form-label" for="msg">{{ __('app.description') }}</label>
                        @include('_partials.markdown_editor', ['edit_text' => $game->desc_md, 'uploadUrl' => route('attachment.content', ['context' => 'game'], false)])
                        <p class="form-text">{{ __('content_media.game_help') }}</p>
                        @error('msg')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="card-header" id="edit-links">{{ __('app.links') }}</div>
                    <div class="card-body rm-edit-grid">
                        <x-common.field name="websiteurl" :label="__('app.website')" :value="$game->website_url" />
                        <div id="trailer"><x-common.field name="youtube" :label="__('app.trailer')" :value="$game->youtube" /></div>
                    </div>

                    <div class="card-footer">
                        <input type="submit" value="{{trans('app.submit')}}" class="btn btn-primary">
                    </div>
                </div>
            </div>
        </div>
        </form>
        <div class="row">
            <div class="col-md-12 mt-3">
                <div class="card">
                    <div class="card-header" id="edit-developers">
                        {{trans('app.developers')}}
                    </div>
                    <div class="card-body">
                        <div class="form-horizontal">
                            @foreach($game->developers as $dev)
                                <div id="row_dev_{{ $dev->developer->id }}">
                                    <form method="POST" action="{{ route('games.developer.delete', $game->id) }}">
                                        @csrf
                                        <input type="hidden" name="devid" value="{{$dev->developer->id}}">
                                        <span>{{$dev->developer->name}}</span>
                                        <input type="submit" class="btn btn-secondary" aria-label="{{trans('app.delete')}}: {{ $dev->developer->name }}" value="{{trans('app.delete')}}">
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="card-header">
                        {{trans('app.add_developer')}}
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('games.developer.store', $game->id) }}">
                            @csrf
                            <div class="form-group" id="row_developer">
                                <label for="developer" class="col-lg-2 col-form-label">{{trans('app.developer')}}</label>
                                <div class="col-lg-10 autocomplete">
                                    <input autocomplete="off" type="text" class="d-none auto form-control" id="developer" name="developer" value="">
                                    <div id="searchbar"></div>
                                    <div id="searchcontainer"></div>
                                </div>
                            </div>
                            <input class="btn btn-primary" type="submit" value="{{trans('app.submit')}}">

                            <script type="module">
                                createAutocomplete({
                                    apiPath: ()=>{return "ac_developer"},
                                    placeholder: "{{ trans('app.search') }}",
                                    searchbarSelector:"#row_developer #searchbar",
                                    panelSelector:"#searchcontainer",
                                    noResults:'{{ trans('app.developer_not_found') }}',
                                    type:"list",
                                    action:"find",
                                    limit:5,
                                    inputSelector:".autocomplete #developer",
                                    additionalProps:{}})
                            </script>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12 mt-3">
                <div class="card">
                    <div class="card-header" id="edit-tags">
                        {{ trans('app.added_tags') }}
                    </div>
                    <ul class="list-group">
                        @foreach($game->tags as $t)
                            <li class="list-group-item">
                                {{ $t->tag->title }}
                                <div class="badge">
                                    <x-common.confirm-delete :action="action('TaggingController@delete_gametag', [$game->id, $t->tag->id])" button-class="btn btn-sm btn-secondary" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12 mt-3">
                <div class="card">
                    <div class="card-header" id="edit-credits">
                        {{trans('app.user_credits')}}
                    </div>
                    <ul class="list-group">
                        @foreach($game->credits as $credit)
                            <li class="list-group-item">
                                <a class='usera' href='{{ url('users', $credit->user_id) }}' title="{{ $credit->user->name }}">
                                    <img alt="{{ $credit->user->name }}" class='avatar' src='//{{ config('app.avatar_path') }}?gender=male&id={{ $credit->user_id }}'>
                                </a>
                                <span class='prod'><a href='{{ url('users', $credit->user_id) }}' class='user'>{{ $credit->user->name }}</a></span>
                                - {{ $credit->type->title }}
                                <div class="badge">
                                    <x-common.confirm-delete :action="route('gamecredits-delete', [$game->id, $credit->id])" button-class="btn btn-sm btn-primary" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="card-header">
                        {{trans('app.add_credits')}}
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('gamecredits.store', $game->id) }}" class="form-horizontal">
                            @csrf
                            <div class="form-group" id="row_user">
                                <label for="user" class="col-lg-2 col-form-label">{{trans('app.username')}}:</label>
                                <div class="col-lg-10 autocomplete">
                                    <input autocomplete="off" class="d-none auto form-control" name="user" id="user" placeholder="{{trans('app.username')}}" value=""/>
                                    <div id="user-searchbar"></div>
                                    <div id="user-searchcontainer"></div>
                                </div>
                            </div>
                            <div class="form-group" id="row_credittype">
                                <label for="credit" class="col-lg-2 col-form-label">{{trans('app.credits_type')}}:</label>
                                <div class="col-lg-10">
                                    <select name='credit' id='credit' class="form-select">
                                        <option value="0">{{trans('app.choose_credits_type')}}</option>
                                        @foreach(\App\Models\UserCreditType::get() as $ct)
                                            <option value="{{ $ct->id }}">{{$ct->title}}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <input class="btn btn-primary" type="submit" value="{{trans('app.submit')}}">
                            <script type="module">
                                createAutocomplete({
                                    apiPath: ()=>{return "ac_user"},
                                    placeholder: "{{ trans('app.search') }}",
                                    searchbarSelector:"#user-searchbar",
                                    panelSelector:"#user-searchcontainer",
                                    noResults:'{{ trans('app.user_not_found') }}',
                                    type:"list",
                                    action:"find",
                                    limit:5,
                                    inputSelector:".autocomplete #user",
                                    additionalProps:{}})
                            </script>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        @can('changeVisibility', $game)
        <div class="row">
            <div class="col-md-12 mt-3">
                <div class="card">
                    <form method="POST" action="{{ route('games.invisible', $game->id) }}">
                        @csrf
                        <div class="card-header">
                            {{ __('Invisible on Start Page') }}
                        </div>
                        <div class="card-body">
                            <div class="form-group" id="row_invisible">
                                <label for="invisible" class="col-lg-2 col-form-label">{{ __('Unsichtbar auf Startseite') }}:</label>
                                <div class="col-lg-10">
                                    <select name='invisible' id='invisible' class="form-select">
                                        @if($game->invisible_on_start_page == 1)
                                            <option value="0">Sichtbar</option>
                                            <option selected="selected" value="1">Unsichtbar</option>
                                        @else
                                            <option selected="selected" value="0">Sichtbar</option>
                                            <option value="1">Unsichtbar</option>
                                        @endif

                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer">
                            <input class="btn btn-primary" type="submit" value="{{trans('app.submit')}}">
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endcan
        @can('delete', $game)
        <div class="row">
            <div class="col-md-12 mt-3">
                <div class="card">
                    <form method="POST" action="{{ route('games.destroy', $game->id) }}">
                        @method("DELETE")
                        @csrf
                        <div class="card-header">
                            {{trans('app.delete_game')}}
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="confirm" class="col-lg-2 col-form-label">{{trans('app.enter_confirm_plus_id')}}</label>
                                <div class="col-lg-10">
                                    <input class="form-control" name="confirm" id="confirm" placeholder="CONFIRM+1014" value=""/>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer">
                            <input class="btn btn-primary" type="submit" value="{{trans('app.submit')}}">
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endcan
    </div>
@endsection