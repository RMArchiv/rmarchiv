<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

//Routen für API
$api = app('Dingo\Api\Routing\Router');

$api->version('v1', function ($api) {
    $api->get('games', 'App\Http\Controllers\Api\v1\GameController@index');
    $api->get('games/{id}', ['uses' => 'App\Http\Controllers\Api\v1\GameController@show', 'controller' => 'App\Http\Controllers\Api\v1\GameController@show', 'conditionalRequest' => false]);
    $api->get('games_app', 'App\Http\Controllers\Api\v1\GameController@show_app');

    $api->get('developer/{id}', ['uses' => 'App\Http\Controllers\Api\v1\DeveloperController@show', 'controller' => 'App\Http\Controllers\Api\v1\DeveloperController@show', 'conditionalRequest' => false]);


    $api->get('tako/filelist', ['uses' => 'App\Http\Controllers\Api\v1\TakoController@filelist', 'controller' => 'App\Http\Controllers\Api\v1\TakoController@filelist', 'conditionalRequest' => false]);
    $api->get('tako/filelist2', ['uses' => 'App\Http\Controllers\Api\v1\TakoController@filelist2', 'controller' => 'App\Http\Controllers\Api\v1\TakoController@filelist2', 'conditionalRequest' => false]);
    $api->get('tako/makers', 'App\Http\Controllers\Api\v1\TakoController@getMakers');
    $api->get('tako/dev/{gameid}', ['uses' => 'App\Http\Controllers\Api\v1\TakoController@getdevelopers', 'controller' => 'App\Http\Controllers\Api\v1\TakoController@getdevelopers', 'conditionalRequest' => false]);

    //GameClient API
    $api->get('client/games/{datetime}', 'App\Http\Controllers\Api\Client\GamesController@index');

    $api->get('client/screenshots/{id}', 'App\Http\Controllers\Api\Client\ScreenshotsController@get_screens');

    $api->get('client/developers', 'App\Http\Controllers\Api\Client\DeveloperController@index');


    //EasyRPG Hash API
    $api->get('easyrpg', ['uses' => 'App\Http\Controllers\Api\v1\EasyRPGController@index', 'controller' => 'App\Http\Controllers\Api\v1\EasyRPGController@index', 'conditionalRequest' => false]);
    $api->get('easyrpg/{ldbhash}', ['uses' => 'App\Http\Controllers\Api\v1\EasyRPGController@show', 'controller' => 'App\Http\Controllers\Api\v1\EasyRPGController@show', 'conditionalRequest' => false]);

    $api->group(['prefix' => 'v2'], function ($api) { // Use this route group for v2

        $api->get('test', ['uses' => 'App\Http\Controllers\Api\v2\TestController@show', 'controller' => 'App\Http\Controllers\Api\v2\TestController@show', 'conditionalRequest' => false]);

        $api->group(['prefix' => 'auth'], function (\Dingo\Api\Routing\Router $api) {
            $api->post('login', 'App\Http\Controllers\Api\v2\AuthenticationController@login');
        });

        $api->group(['prefix' => 'games'], function (\Dingo\Api\Routing\Router $api) {
            $api->get('/', 'App\Http\Controllers\Api\v2\GamesController@index');
        });
    });

    $api->group(['prefix' => 'v3'], function (\Dingo\Api\Routing\Router $api) {
        $api->group(['prefix' => 'auth'], function (\Dingo\Api\Routing\Router $api) {
            $api->post('login', ['uses' => 'App\Http\Controllers\Api\v3\AuthController@login', 'controller' => 'App\Http\Controllers\Api\v3\AuthController@login', 'conditionalRequest' => false]);
        });

        $api->get('games', 'App\Http\Controllers\Api\v3\GamesController@index');
        $api->get('games/search', 'App\Http\Controllers\Api\v3\GamesController@search');
        $api->get('games/{id}', ['uses' => 'App\Http\Controllers\Api\v3\GamesController@show', 'controller' => 'App\Http\Controllers\Api\v3\GamesController@show', 'conditionalRequest' => false]);
        $api->get('games/{id}/screenshots', 'App\Http\Controllers\Api\v3\ScreenshotsController@index');
        $api->get('games/{id}/gamefiles', ['uses' => 'App\Http\Controllers\Api\v3\GamefilesController@index', 'controller' => 'App\Http\Controllers\Api\v3\GamefilesController@index', 'conditionalRequest' => false]);
        $api->get('games/{id}/awards', 'App\Http\Controllers\Api\v3\AwardsController@gameAwards');
        $api->get('games/{id}/cdcs', 'App\Http\Controllers\Api\v3\AwardsController@gameCdcs');

        $api->post('games/{id}/ratings', ['uses' => 'App\Http\Controllers\Api\v3\RatingsController@store', 'controller' => 'App\Http\Controllers\Api\v3\RatingsController@store', 'conditionalRequest' => false]);

        $api->get('gamefiles/{gamefileId}/savegames', ['uses' => 'App\Http\Controllers\Api\v3\SavegamesController@index', 'controller' => 'App\Http\Controllers\Api\v3\SavegamesController@index', 'conditionalRequest' => false]);
        $api->put('gamefiles/{gamefileId}/savegames', ['uses' => 'App\Http\Controllers\Api\v3\SavegamesController@store', 'controller' => 'App\Http\Controllers\Api\v3\SavegamesController@store', 'conditionalRequest' => false]);
        $api->put('gamefiles/{gamefileId}/savegames/{slotId}', ['uses' => 'App\Http\Controllers\Api\v3\SavegamesController@storeSlot', 'controller' => 'App\Http\Controllers\Api\v3\SavegamesController@storeSlot', 'conditionalRequest' => false]);

        $api->get('users', 'App\Http\Controllers\Api\v3\UsersController@index');
        $api->get('users/me', ['uses' => 'App\Http\Controllers\Api\v3\UsersController@me', 'controller' => 'App\Http\Controllers\Api\v3\UsersController@me', 'conditionalRequest' => false]);
        $api->get('users/online', 'App\Http\Controllers\Api\v3\UsersController@online');
        $api->get('users/{id}', 'App\Http\Controllers\Api\v3\UsersController@show');
        $api->get('users/{id}/lists', 'App\Http\Controllers\Api\v3\UserListsController@index');
        $api->get('lists/{id}', 'App\Http\Controllers\Api\v3\UserListsController@show');
        $api->post('users/me/lists', ['uses' => 'App\Http\Controllers\Api\v3\UserListsController@store', 'controller' => 'App\Http\Controllers\Api\v3\UserListsController@store', 'conditionalRequest' => false]);
        $api->put('users/me/lists/{id}', ['uses' => 'App\Http\Controllers\Api\v3\UserListsController@update', 'controller' => 'App\Http\Controllers\Api\v3\UserListsController@update', 'conditionalRequest' => false]);
        $api->delete('users/me/lists/{id}', ['uses' => 'App\Http\Controllers\Api\v3\UserListsController@destroy', 'controller' => 'App\Http\Controllers\Api\v3\UserListsController@destroy', 'conditionalRequest' => false]);
        $api->post('users/me/lists/{id}/items', ['uses' => 'App\Http\Controllers\Api\v3\UserListsController@addItem', 'controller' => 'App\Http\Controllers\Api\v3\UserListsController@addItem', 'conditionalRequest' => false]);
        $api->delete('users/me/lists/{id}/items/{itemId}', ['uses' => 'App\Http\Controllers\Api\v3\UserListsController@removeItem', 'controller' => 'App\Http\Controllers\Api\v3\UserListsController@removeItem', 'conditionalRequest' => false]);
        $api->get('users/me/downloads', ['uses' => 'App\Http\Controllers\Api\v3\UsersController@downloads', 'controller' => 'App\Http\Controllers\Api\v3\UsersController@downloads', 'conditionalRequest' => false]);

        $api->get('comments', 'App\Http\Controllers\Api\v3\CommentsController@index');
        $api->post('comments', ['uses' => 'App\Http\Controllers\Api\v3\CommentsController@store', 'controller' => 'App\Http\Controllers\Api\v3\CommentsController@store', 'conditionalRequest' => false]);

        $api->get('forum/categories', 'App\Http\Controllers\Api\v3\ForumController@categories');
        $api->get('forum/threads', 'App\Http\Controllers\Api\v3\ForumController@threads');
        $api->get('forum/threads/{id}', 'App\Http\Controllers\Api\v3\ForumController@thread');
        $api->get('forum/threads/{id}/posts', 'App\Http\Controllers\Api\v3\ForumController@posts');
        $api->post('forum/threads', ['uses' => 'App\Http\Controllers\Api\v3\ForumController@storeThread', 'controller' => 'App\Http\Controllers\Api\v3\ForumController@storeThread', 'conditionalRequest' => false]);
        $api->post('forum/threads/{id}/posts', ['uses' => 'App\Http\Controllers\Api\v3\ForumController@storePost', 'controller' => 'App\Http\Controllers\Api\v3\ForumController@storePost', 'conditionalRequest' => false]);

        $api->get('news', 'App\Http\Controllers\Api\v3\NewsController@index');
        $api->get('news/{id}', 'App\Http\Controllers\Api\v3\NewsController@show');

        $api->get('resources', 'App\Http\Controllers\Api\v3\ResourcesController@index');
        $api->get('resources/{id}', 'App\Http\Controllers\Api\v3\ResourcesController@show');

        $api->get('developers', 'App\Http\Controllers\Api\v3\DevelopersController@index');
        $api->get('developers/{id}', 'App\Http\Controllers\Api\v3\DevelopersController@show');

        $api->get('meta/tags', ['uses' => 'App\Http\Controllers\Api\v3\MetaController@tags', 'controller' => 'App\Http\Controllers\Api\v3\MetaController@tags', 'conditionalRequest' => false]);
        $api->get('meta/makers', 'App\Http\Controllers\Api\v3\MetaController@makers');
        $api->get('meta/languages', 'App\Http\Controllers\Api\v3\MetaController@languages');
        $api->get('meta/licenses', 'App\Http\Controllers\Api\v3\MetaController@licenses');

        $api->get('awards/pages', 'App\Http\Controllers\Api\v3\AwardsController@pages');
        $api->get('awards/cats', 'App\Http\Controllers\Api\v3\AwardsController@cats');
        $api->get('awards/subcats', 'App\Http\Controllers\Api\v3\AwardsController@subcats');

        $api->get('events', ['uses' => 'App\Http\Controllers\Api\v3\EventsController@index', 'controller' => 'App\Http\Controllers\Api\v3\EventsController@index', 'conditionalRequest' => false]);
        $api->get('events/{id}', ['uses' => 'App\Http\Controllers\Api\v3\EventsController@show', 'controller' => 'App\Http\Controllers\Api\v3\EventsController@show', 'conditionalRequest' => false]);

        $api->get('messages/threads', ['uses' => 'App\Http\Controllers\Api\v3\MessagesController@threads', 'controller' => 'App\Http\Controllers\Api\v3\MessagesController@threads', 'conditionalRequest' => false]);
        $api->get('messages/threads/{id}', ['uses' => 'App\Http\Controllers\Api\v3\MessagesController@thread', 'controller' => 'App\Http\Controllers\Api\v3\MessagesController@thread', 'conditionalRequest' => false]);
        $api->get('messages/threads/{id}/messages', ['uses' => 'App\Http\Controllers\Api\v3\MessagesController@messages', 'controller' => 'App\Http\Controllers\Api\v3\MessagesController@messages', 'conditionalRequest' => false]);

        $api->get('reports', ['uses' => 'App\Http\Controllers\Api\v3\ReportsController@index', 'controller' => 'App\Http\Controllers\Api\v3\ReportsController@index', 'conditionalRequest' => false]);
        $api->post('reports', ['uses' => 'App\Http\Controllers\Api\v3\ReportsController@store', 'controller' => 'App\Http\Controllers\Api\v3\ReportsController@store', 'conditionalRequest' => false]);

        $api->get('logos', 'App\Http\Controllers\Api\v3\LogosController@index');
        $api->get('logos/{id}', 'App\Http\Controllers\Api\v3\LogosController@show');
    });
});
