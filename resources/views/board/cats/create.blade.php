@extends('layouts.app')
@section('pagetitle', 'forenkategorie hinzufügen')
@section('content')
    <div id="content">
        @if (count($errors) > 0)
            <div class="rmarchivtbl errorbox">
                <h2>board kategorie hinzufügen fehlgeschlagen</h2>
                <div class="content">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li><strong>{{ $error }}</strong></li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

            @if($cats->count() <> 0)
                <h2>vorhandene kategorien</h2>
                <table id='rmarchivbox_prodlist' class='boxtable pagedtable'>
                    <thead>
                    <tr class='sortable'>
                        <th>titel</th>
                        <th>sortierung</th>
                        <th>erstellt am</th>
                        <th>threads</th>
                        <th>posts</th>
                        <th>aktionen</th>
                    </tr>
                    </thead>
                    @foreach($cats as $cat)
                        <tr>
                            <td>{{ $cat->cattitle }}</td>
                            <td>{{ $cat->catorder }}</td>
                            <td>{{ $cat->catdate }}</td>
                            <td>{{ $cat->catthreads }}</td>
                            <td>{{ $cat->catposts }}</td>
                            <td>
                                <form method="POST" action="{{ route('board.cat.order', [$cat->catid, 'down']) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-secondary" aria-label="{{ trans('app.category_move_up') }}" title="{{ trans('app.category_move_up') }}"><img src="/assets/sort_up.png" alt=""></button>
                                </form>
                                <form method="POST" action="{{ route('board.cat.order', [$cat->catid, 'up']) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-secondary" aria-label="{{ trans('app.category_move_down') }}" title="{{ trans('app.category_move_down') }}"><img src="/assets/sort_down.png" alt=""></button>
                                </form>
                                @if($cat->catthreads == 0 and $cat->catposts == 0)
                                    <a href="#">[löschen]</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            @else
                <h2>bisher sind keine kategorien vorhanden.</h2>
            @endif

            <form method="POST" action="{{ route('board.cat.create') }}">
                @csrf
            <div class="rmarchivtbl" id="rmarchivbox_submitprod">
                <h2>hinzufügen einer forenkategorie</h2>

                <div class="content">
                    <div class="formifier">
                        <div class='row' id='row_name'>
                            <label for="name">kategorie name:</label>
                            <input name="name" id="name" value="" placeholder="allgemein"/>
                            <span> [<span class="req">req</span>]</span>
                        </div>
                        <div class="row" id="row_desc">
                            <label for="desc">kategorie beschreibung:</label>
                            <input name="desc" id="desc" value="" placeholder="alles tolle kommt hier rein"/>
                            <span> [<span class="req">req</span>]</span>
                        </div>
                    </div>
                </div>

                <div class="foot">
                    <input type="submit" value="senden">
                </div>
            </div>
            </form>
    </div>
@endsection