@extends('layouts.app')
@section('pagetitle', trans('app.edit_game'))
@section('content')
    <div class="container rm-game-edit">
        <x-common.page-heading :title="$game->title" :description="$game->subtitle" :eyebrow="__('app.edit_game')" icon="fa-edit">
            <x-slot:actions>
                <x-common.iconbutton icon="fa fa-arrow-left" :href="url('games', $game->id)">{{ __('design.back_to_game') }}</x-common.iconbutton>
                <a class="btn btn-secondary" href="{{ route('gamefiles.index', $game->id) }}">{{ __('app.gamefiles') }}</a>
                @if(Auth::user()->hasPermission('create-game-screenshots') && !Auth::user()->isBanned())
                    <a class="btn btn-secondary" href="{{ route('screenshot.create', [$game->id,1]) }}">{{ __('game_edit_ui.screenshots') }}</a>
                @endif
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
                        @include('_partials.markdown_editor', ['edit_text' => $game->desc_md, 'editorError'=>$errors->has('msg'), 'uploadUrl' => route('attachment.content', ['context' => 'game'], false)])
                        <p class="form-text">{{ __('content_media.game_help') }}</p>
                        @error('msg')<div class="invalid-feedback d-block" id="msg-error">{{ $message }}</div>@enderror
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
        <section class="card mt-3 rm-edit-relations" aria-labelledby="edit-developers">
            <h2 class="card-header h5 mb-0" id="edit-developers">{{ __('app.developers') }}</h2>
            <div class="card-body">
                <ul class="rm-edit-relation-list">
                    @forelse($game->developers as $dev)
                        @if($dev->developer)
                        <li id="row_dev_{{ $dev->developer->id }}">
                            <a href="{{ url('developer', $dev->developer->id) }}">{{ $dev->developer->name }}</a>
                            <form method="POST" action="{{ route('games.developer.delete', $game->id) }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ __('app.confirm_delete') }}">
                                @csrf
                                <input type="hidden" name="devid" value="{{ $dev->developer->id }}">
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="{{ __('app.delete') }}: {{ $dev->developer->name }}">{{ __('app.delete') }}</button>
                            </form>
                        </li>
                        @endif
                    @empty
                        <li class="text-muted">{{ __('game_edit_ui.no_developers') }}</li>
                    @endforelse
                </ul>
                @include('games._relation-search', ['target'=>'developer','endpoint'=>'ac_developer','searchLabel'=>__('game_submission.search_label'),'noResults'=>__('app.developer_not_found')])
                <form method="POST" action="{{ route('games.developer.store', $game->id) }}" class="rm-edit-relation-form">
                    @csrf
                    <x-common.field name="developer" :label="__('app.developer')" :help="__('game_submission.developer_help')" required maxlength="255" autocomplete="off" />
                    <button class="btn btn-primary" type="submit">{{ __('app.add_developer') }}</button>
                </form>
            </div>
        </section>
        <section class="card mt-3" aria-labelledby="edit-tags">
            <h2 class="card-header h5 mb-0" id="edit-tags">{{ __('app.added_tags') }}</h2>
            <div class="card-body">
                <ul class="rm-edit-relation-list">
                    @forelse($game->tags as $t)
                        @if($t->tag)
                            <li><span>{{ $t->tag->title }}</span><x-common.confirm-delete :action="action('TaggingController@delete_gametag', [$game->id, $t->tag->id])" /></li>
                        @endif
                    @empty
                        <li class="text-muted">{{ __('game_edit_ui.no_tags') }}</li>
                    @endforelse
                </ul>
            </div>
        </section>
        <section class="card mt-3 rm-edit-relations" aria-labelledby="edit-credits">
            <h2 class="card-header h5 mb-0" id="edit-credits">{{ __('app.user_credits') }}</h2>
            <div class="card-body">
                <ul class="rm-edit-relation-list">
                    @forelse($game->credits as $credit)
                        <li><div>
                            @if($credit->user)<a href="{{ url('users', $credit->user_id) }}">{{ $credit->user->name }}</a>@else #{{ $credit->user_id }} @endif
                            <small class="d-block text-muted">{{ $credit->type?->title ?? '–' }}</small>
                        </div><x-common.confirm-delete :action="route('gamecredits-delete', [$game->id, $credit->id])" /></li>
                    @empty
                        <li class="text-muted">{{ __('game_edit_ui.no_credits') }}</li>
                    @endforelse
                </ul>
                @include('games._relation-search', ['target'=>'user','endpoint'=>'ac_user','searchLabel'=>__('game_edit_ui.search_user'),'noResults'=>__('app.user_not_found')])
                <form method="POST" action="{{ route('gamecredits.store', $game->id) }}" class="rm-edit-relation-form">
                    @csrf
                    <x-common.field name="user" :label="__('app.username')" :help="__('game_edit_ui.user_help')" required autocomplete="off" />
                    <x-common.select-field name="credit" :label="__('app.credits_type')" required>
                        <option value="">{{ __('app.choose_credits_type') }}</option>
                        @foreach($credittypes as $ct)
                            <option value="{{ $ct->id }}" @selected(is_scalar(old('credit')) && (string)old('credit') === (string)$ct->id)>{{ $ct->title }}</option>
                        @endforeach
                    </x-common.select-field>
                    <button type="submit" class="btn btn-primary">{{ __('app.add_credits') }}</button>
                </form>
            </div>
        </section>
        @can('changeVisibility', $game)
        <section class="card mt-3" aria-labelledby="edit-visibility">
            <h2 class="card-header h5 mb-0" id="edit-visibility">{{ __('game_edit_ui.visibility') }}</h2>
            <form method="POST" action="{{ route('games.invisible', $game->id) }}">
                @csrf
                <div class="card-body">
                    <x-common.select-field name="invisible" :label="__('game_edit_ui.visibility')" :help="__('game_edit_ui.visibility_help')">
                        <option value="0" @selected((int)$game->invisible_on_start_page === 0)>{{ __('game_edit_ui.visible') }}</option>
                        <option value="1" @selected((int)$game->invisible_on_start_page === 1)>{{ __('game_edit_ui.hidden') }}</option>
                    </x-common.select-field>
                </div>
                <div class="card-footer rm-form-actions"><button type="submit" class="btn btn-primary">{{ __('app.submit') }}</button></div>
            </form>
        </section>
        @endcan
        @can('delete', $game)
        <section class="card mt-3 border-danger" aria-labelledby="edit-delete">
            <h2 class="card-header h5 mb-0" id="edit-delete">{{ __('app.delete_game') }}</h2>
            @if($registerBlocksDelete)
                <p class="card-body mb-0" data-register-delete-blocked>{{ __('app.delete_game_register_blocked') }}</p>
            @else
            <form method="POST" action="{{ route('games.destroy', $game->id) }}">
                @method('DELETE')
                @csrf
                <div class="card-body">
                    <x-common.field name="confirm" :label="__('app.enter_confirm_plus_id')" :placeholder="'CONFIRM+'.$game->id" :restore="false" required />
                </div>
                <div class="card-footer rm-form-actions"><button type="submit" class="btn btn-danger">{{ __('app.delete_game') }}</button></div>
            </form>
            @endif
        </section>
        @endcan
    </div>
@endsection
