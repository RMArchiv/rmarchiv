<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

Route::get('/', 'IndexController@index')->name('home');
Route::get('/discover/random', 'IndexController@random')->name('home.random');
Route::get('/robots.txt', 'RobotsController')->name('robots');
Route::get('/design-system', 'DesignSystemController')->name('design-system');


//Sonstige Seiten
Route::get('/impressum', function () {
    return View::make('_pages.impressum');
});
Route::get('/datenschutz', function() {
    return View::make('_pages.datenschutz');
});

route::get('/langeliste', 'HomeController@index');

Route::post('tako/downlbla', 'GameFileController@download_wo_count')->middleware('throttle:60,1');

//Administration
Route::group(['middleware' => ['permission:admin-user']], function () {
    Route::get('users/admin/{userid}', 'UserController@admin')->name('user.admin');
    Route::post('users/admin/{userid}', 'UserController@admin_store');
    Route::get('users/perm/role', 'UserPermissionController@createRole');
    Route::post('users/perm/role', 'UserPermissionController@storeRole')->name('user.perm.role.store');
    Route::get('users/perm/permissions', 'UserPermissionController@createPermission');
    Route::post('users/perm/permission', 'UserPermissionController@storePermission')->name('user.perm.perm.store');
    Route::get('users/perm/user', 'UserPermissionController@indexUserAssignments')->name('user.perm.user.index');
    Route::get('users/perm/user/{user}', 'UserPermissionController@editUserAssignments')->name('user.perm.user.edit');
    Route::post('users/perm/user/{user}', 'UserPermissionController@updateUserAssignments')->name('user.perm.user.update');
    Route::get('users/perm/role/{id}', 'UserPermissionController@showRole');
    Route::get('users/perm/permissions/{id}', 'UserPermissionController@showPermission');
    Route::post('users/perm/role/{roleid}', 'UserPermissionController@addPermToRole')->name('user.perm.permtorole');
    Route::post('users/perm/role/{roleid}/remove/{permid}', 'UserPermissionController@removePermFromRole')->name('user.perm.removefromrole');
    Route::get('banuser/{userid}', 'UserBanController@show');
    Route::post('banuser/{userid}/ban', 'UserBanController@ban');
    Route::post('banuser/{userid}/unban', 'UserBanController@unban');
    Route::get('/reference', function () { return View::make('_pages.reference'); });
});

//Benutzer und Authentifizierung
Route::auth();
Route::get('auth/oidc', 'Auth\OidcController@redirect')->name('oidc.redirect');
Route::get('auth/oidc/callback', 'Auth\OidcController@callback')->name('oidc.callback');
// Route::auth() provides POST logout; GET must never terminate a session.
// Restricted privacy delivery is never a normal web authentication guard.
Route::prefix('privacy-delivery')->group(function () {
    Route::get('/', 'PrivacyDeliveryController@show')->name('privacy-delivery.login');
    Route::post('login', 'PrivacyDeliveryController@login')->middleware('throttle:6,1,privacy-delivery-login')->name('privacy-delivery.authenticate');
    Route::get('download', 'PrivacyDeliveryController@ready')->middleware('throttle:30,1,privacy-delivery-read')->name('privacy-delivery.ready');
    Route::post('download', 'PrivacyDeliveryController@download')->middleware('throttle:6,1,privacy-delivery-download')->name('privacy-delivery.download');
    Route::get('operator', 'PrivacyDeliveryController@operator')->middleware('auth')->name('privacy-delivery.operator');
    Route::post('operator/issue', 'PrivacyDeliveryController@issue')->middleware(['auth','throttle:12,1,privacy-delivery-issue'])->name('privacy-delivery.issue');
    Route::post('operator/revoke', 'PrivacyDeliveryController@revoke')->middleware(['auth','throttle:12,1,privacy-delivery-revoke'])->name('privacy-delivery.revoke');
});
//Benutzereinstellungen
Route::get('user_settings', 'UserSettingsController@index')->middleware('auth')->name('user-settings');
Route::prefix('user_settings/backup')->middleware('auth')->group(function () {
    Route::get('/', 'BackupTokenController@show')->middleware('throttle:30,1,backup-token-read')->name('backup-token.show');
    Route::post('rotate', 'BackupTokenController@rotate')->middleware('throttle:6,1,backup-token-rotate')->name('backup-token.rotate');
    Route::post('revoke', 'BackupTokenController@revoke')->middleware('throttle:12,1,backup-token-revoke')->name('backup-token.revoke');
});
Route::post('user_settings/password', 'UserSettingsController@store_password')->middleware('auth');
Route::post('user_settings/change/{setting}/{value}', 'UserSettingsController@change_setting')->middleware('auth');
Route::post('user_settings/rowsperpage', 'UserSettingsController@store_rowsPerPage')->middleware('auth');
Route::post('user_settings/change_username', 'UserSettingsController@change_username')->middleware('auth');
Route::post('user_settings/change_language', 'UserSettingsController@change_language')->middleware('auth');
Route::post('user_settings/nsfw', 'UserSettingsController@change_nsfw')->middleware('auth')->name('user-settings.nsfw');
Route::post('user_Settings/change_download_template', 'UserSettingsController@change_download_template')->middleware('auth');
//Benutzerseiten
Route::get('users/{user_id}/comments', 'UserPagesController@show_comments')->name('users.comments');

//News Routen
Route::resource('news', 'NewsController');
Route::group(['middleware' => ['permission:approve-news']], function () {
    Route::post('news/{id}/approve/{approve}', 'NewsController@approve')->middleware('permission:approve-news');
});

//Games Routen
Route::get('games/random/{orderby?}/{direction?}', 'GameController@random')->name('games.random');
Route::get('staff/archive', 'StaffArchiveController@index')->name('staff.archive');
Route::resource('games', 'GameController');
Route::get('games/{id}/edit', 'GameController@edit')->name('game.edit')->middleware('permission:create-games');
Route::post('games/{id}/developer', 'GameController@store_developer')->name('games.developer.store')->middleware('permission:create-games');
Route::post('games/{id}/developer/delete', 'GameController@destroy_developer')->name('games.developer.delete')->middleware('permission:create-games');
Route::post('games/{id}/visibility', 'GameController@change_visibility')->name('games.invisible');
Route::delete('games/{id}/delete', 'GameController@destroy')->name('games.destroy');

//Gamefiles routen
Route::get('preservation/lost-games/{game}/reviews', 'LostGameRecoveryReviewController@index')->whereNumber('game')->middleware(['auth','throttle:30,1,lost-recovery-read'])->name('preservation.lost-games.reviews');
Route::post('preservation/lost-games/{game}/reviews', 'LostGameRecoveryReviewController@propose')->whereNumber('game')->middleware(['auth','throttle:10,1,lost-recovery-write'])->name('preservation.lost-games.reviews.propose');
Route::post('preservation/lost-games/{game}/reviews/{review}', 'LostGameRecoveryReviewController@review')->whereNumber(['game','review'])->middleware(['auth','throttle:10,1,lost-recovery-write'])->name('preservation.lost-games.reviews.review');
Route::get('preservation/lost-games/{game}/hint', 'LostGameRecoveryHintController@create')->whereNumber('game')->middleware(['auth','throttle:30,1,lost-game-hint-read'])->name('preservation.lost-games.hint');
Route::post('preservation/lost-games/{game}/hint', 'LostGameRecoveryHintController@store')->whereNumber('game')->middleware(['auth','throttle:5,1,lost-game-hint-write'])->name('preservation.lost-games.hint.store');
Route::get('preservation/lost-games/{game}/hints', 'LostGameRecoveryHintController@index')->whereNumber('game')->middleware(['auth','throttle:30,1,lost-game-hint-review'])->name('preservation.lost-games.hints');
Route::get('preservation/lost-games', 'LostGameModerationController@index')->middleware(['auth','throttle:30,1,lost-game-moderation-read'])->name('preservation.lost-games');
Route::get('preservation/lost-games/{game}', 'LostGameModerationController@show')->whereNumber('game')->middleware(['auth','throttle:30,1,lost-game-moderation-read'])->name('preservation.lost-games.show');
Route::post('preservation/lost-games/{game}', 'LostGameModerationController@transition')->whereNumber('game')->middleware(['auth','throttle:10,1,lost-game-moderation-write'])->name('preservation.lost-games.transition');
Route::get('preservation/review-queue', 'ArchiveReviewQueueController@index')->middleware(['auth','throttle:30,1,archive-review-queue'])->name('preservation.queue');
Route::get('preservation/duplicates', 'ArchiveDuplicatesController@index')->middleware(['auth','throttle:20,1,archive-duplicates'])->name('preservation.duplicates');
Route::post('preservation/duplicates/{left}/{right}/review', 'ArchiveDuplicatesController@review')->whereNumber(['left','right'])->middleware(['auth','throttle:10,1,archive-duplicates-review'])->name('preservation.duplicates.review');
Route::get('preservation/games/{game}', 'ArchiveStatusController@show')->whereNumber('game')->middleware(['auth','throttle:30,1,archive-status'])->name('preservation.status');
Route::prefix('preservation/games/{game}/sources')->middleware('auth')->group(function () {
    Route::get('/', 'ArchiveProvenanceController@index')->whereNumber('game')->middleware('throttle:30,1,archive-source-read')->name('preservation.sources');
    Route::get('create', 'ArchiveProvenanceController@create')->whereNumber('game')->middleware('throttle:30,1,archive-source-read')->name('preservation.sources.create');
    Route::post('/', 'ArchiveProvenanceController@store')->whereNumber('game')->middleware('throttle:12,1,archive-source-write')->name('preservation.sources.store');
    Route::get('{source}/correct', 'ArchiveProvenanceController@correct')->whereNumber(['game','source'])->middleware('throttle:30,1,archive-source-read')->name('preservation.sources.correct');
    Route::post('{source}/correct', 'ArchiveProvenanceController@replace')->whereNumber(['game','source'])->middleware('throttle:12,1,archive-source-write')->name('preservation.sources.replace');
    Route::post('{source}/review', 'ArchiveProvenanceController@review')->whereNumber(['game','source'])->middleware('throttle:12,1,archive-source-write')->name('preservation.sources.review');
    Route::post('{source}/withdraw', 'ArchiveProvenanceController@withdraw')->whereNumber(['game','source'])->middleware('throttle:12,1,archive-source-write')->name('preservation.sources.withdraw');
});
Route::get('games/{id}/gamefiles', 'GameFileController@create')->name('gamefiles.index');
Route::post('games/{id}/gamefiles', 'GameFileController@store')->name('gamefiles.store')->middleware('permission:create-games');
Route::post('games/{id}/gamefiles/upload', 'FineUploaderController@endpoint')->name('gamefiles.upload')->middleware('permission:create-games')->middleware('throttle:10,1,staged-upload');
Route::post('games/{id}/gamefiles/delete/{fileid}', 'GameFileController@destroy')->name('gamefiles.delete')->whereNumber(['id', 'fileid'])->middleware('permission:admin-games');
Route::post('games/{id}/gamefiles/restore/{fileid}', 'GameFileController@restoreWithdrawn')->name('gamefiles.restore-withdrawn')->whereNumber(['id', 'fileid'])->middleware('permission:admin-games');
Route::get('games/{id}/gamefiles/edit/{gamefileid}', 'GameFileController@edit')->name('gamefiles.edit')->middleware('permission:create-games');
Route::post('games/{id}/gamefiles/edit/{gamefileid}/update', 'GameFileController@update')->name('gamefiles.update')->middleware('permission:create-games');
Route::get('games/download/{id}/{ts?}', 'GameFileController@download')->name('gamefiles.download');
Route::get('games/{gameid}/screenshot/show/{screenid}/{full?}', 'ScreenshotController@show')->name('screenshot.show');
Route::get('games/{gameid}/screenshot/preview/{screenid}/{size}', 'ScreenshotController@preview')
    ->whereIn('size', ['240', '480', '960'])->name('screenshot.preview');
Route::get('games/{gameid}/screenshot/create/{screenid}', 'ScreenshotController@create')->name('screenshot.create')->middleware('permission:create-game-screenshots');
Route::post('games/{gameid}/screenshot/upload/{screenid}', 'ScreenshotController@upload')->name('screenshot.upload')->middleware('permission:create-game-screenshots')->middleware('throttle:30,1,image-upload');
Route::get('games/index/{orderby?}/{direction?}', 'GameController@index')->name('games.index.sorted');
Route::post('games/restoregamefile/{gamefileid}', 'GameFileController@restore')->name('gamefiles.restore');

Route::post('gameupload', 'LegacyUploadController@upload')->middleware('permission:create-games')->middleware('throttle:120,1,legacy-upload');
Route::delete('gameupload/delete/{uuid}', 'LegacyUploadController@delete')->middleware('permission:create-games');
Route::get('gameupload/session', 'LegacyUploadController@session')->middleware('permission:create-games');
Route::get('gameupload/thumbnail/{uuid}', 'LegacyUploadController@thumbnail')->middleware('permission:create-games')->name('legacy-upload.thumbnail');

//History Routen
Route::get('history/game/{id}', 'HistoryController@index')->name('history.game.index');

//Routen für Maker Seiten
Route::get('makers/{orderby?}/{direction?}', 'MakerController@index')->name('maker.index.sorted');
Route::get('maker/{makerid}/{orderby?}/{direction?}', 'MakerController@show')->name('maker.show');

//Reporting Routen
Route::get('reports/add/game/{gameid}', 'ReportController@create_game_report')->middleware('auth');
Route::post('reports/add/game/{gameid}', 'ReportController@store_game_report')->name('game-report.store')->middleware('auth');
Route::get('reports', 'ReportController@index_user')->middleware('auth');
Route::post('reports/close/{id}', 'ReportController@close_ticket')->middleware('auth');
Route::post('reports/open/{id}', 'ReportController@open_ticket')->middleware('auth');
Route::post('reports/remark/{id}', 'ReportController@remark_ticket')->middleware('auth');
Route::post('reports/content', 'ReportController@store_content_report')->name('reports.content.store')->middleware('auth');
Route::get('reported/comments', 'ReportController@reported_comments')->name('reports.comments.index')->middleware('auth');
Route::post('reported/comments/{id}/status', 'ReportController@update_report_status')->name('reports.comments.status')->middleware('auth');
Route::post('reported/comments/{id}/note', 'ReportController@update_report_note')->name('reports.comments.note')->middleware('auth');

//Gamecredits routen
Route::post('games/{id}/credit', 'UserCreditsController@store')->name('gamecredits.store')->middleware('permission:create-games');
Route::post('games/{id}/credit/{credit_id}/delete', 'UserCreditsController@destroy')->name('gamecredits-delete')->middleware('permission:create-games');

//Suchrouten
Route::get('search', 'SearchController@index')->middleware('throttle:120,1,global-search');
Route::get('search/{orderby?}/{direction?}/{query?}', 'SearchController@index')->middleware('throttle:120,1,global-search')->name('search.index.sorted');
Route::post('search', 'SearchController@search')->middleware('throttle:120,1,global-search');

//Entwickler Routen
Route::resource('developer', 'DeveloperController')->only(['index', 'show']);
Route::get('developer/index/{orderby?}/{direction?}', 'DeveloperController@index')->name('developer.index.sorted');
Route::get('developer/{id}/{orderby?}/{direction?}', 'DeveloperController@show')->name('developer.show.sorted');

// Private personal library, independent of historical public lists.
Route::middleware(['auth','throttle:60,1,private-library'])->prefix('library')->group(function () {
    Route::get('/', 'LibraryController@index')->name('library.index');
    Route::get('export', 'LibraryController@export')->name('library.export');
    Route::get('privacy', 'LibraryController@privacy')->name('library.privacy');
    Route::get('privacy/all', 'P04PrivacyController@show')->name('library.all-privacy');
    Route::get('privacy/all/export', 'P04PrivacyController@export')->middleware('throttle:6,1,p04-export')->name('library.all-export');
    Route::post('privacy/all/erase', 'P04PrivacyController@erase')->middleware('throttle:3,1,p04-erase')->name('library.all-erase');
    Route::get('year', 'LibraryController@year')->middleware('throttle:30,1,library-year')->name('library.year');
    Route::get('resume/{save}', 'LibraryController@resume')->whereNumber('save')->middleware('throttle:12,1,library-resume')->name('library.resume');
    Route::get('games/{game}', 'LibraryController@edit')->whereNumber('game')->name('library.edit');
    Route::post('games/{game}', 'LibraryController@store')->whereNumber('game')->name('library.store');
    Route::post('games/{game}/remove', 'LibraryController@remove')->whereNumber('game')->name('library.remove');
    Route::post('games/{game}/mark', 'LibraryController@mark')->whereNumber('game')->name('library.mark');
    // Candidate resource favorites: hard-disabled outside the isolated test database.
    Route::get('resource-favorites', 'ResourceFavoriteController@index')->name('resource-favorites.index');
    Route::post('resource-favorites/{resource}', 'ResourceFavoriteController@replace')->whereNumber('resource')->middleware('throttle:30,1,resource-favorites-write')->name('resource-favorites.replace');
    // Independently disabled private resource collections candidate.
    Route::get('resource-collections', 'ResourceCollectionController@index')->name('resource-collections.index');
    Route::get('resource-collections/{collection}', 'ResourceCollectionController@show')->whereNumber('collection')->name('resource-collections.show');
    Route::middleware('throttle:30,1,resource-collections-write')->prefix('resource-collections')->group(function () {
        Route::post('/', 'ResourceCollectionController@create')->name('resource-collections.create');
        Route::post('{collection}/rename', 'ResourceCollectionController@rename')->whereNumber('collection')->name('resource-collections.rename');
        Route::post('{collection}/remove', 'ResourceCollectionController@remove')->whereNumber('collection')->name('resource-collections.remove');
        Route::post('{collection}/items/{resource}', 'ResourceCollectionController@replaceItem')->whereNumber(['collection','resource'])->name('resource-collections.replace-item');
    });
});

// Private curation of historical alternate names, independent of public profile URLs.
Route::get('archive-aliases/{kind}/{id}', 'AliasController@index')->whereIn('kind', ['game', 'developer'])->whereNumber('id')->name('archive-aliases.index');
Route::post('archive-aliases/{kind}/{id}', 'AliasController@store')->whereIn('kind', ['game', 'developer'])->whereNumber('id')->middleware('throttle:30,1,alias-curation')->name('archive-aliases.store');

//CDC Routen
Route::resource('cdc', 'CDCController')->only(['index', 'create', 'store']);

//Ressource Routen
Route::get('resources', 'ResourceController@index')->name('resources');
Route::get('resources/gfx', 'ResourceController@index_gfx')->name('resources.gfx');
Route::get('resources/gfx/{cat}', 'ResourceController@index_gfx_cat')->name('resources.gfx.cat');
Route::get('resources/sfx', 'ResourceController@index_sfx')->name('resources.sfx');
Route::get('resources/sfx/{cat}', 'ResourceController@index_sfx_cat')->name('resources.sfx.cat');
Route::get('resources/scripts', 'ResourceController@index_scripts')->name('resources.scripts');
Route::get('resources/scripts/{cat}', 'ResourceController@index_scripts_cat')->name('resources.scripts.cat');
Route::get('resources/tools', 'ResourceController@index_tools')->name('resources.tools');
Route::get('resources/tools/{cat}', 'ResourceController@index_tools_cat')->name('resources.tools.cat');
Route::get('resources/{type}/{cat}/{id}', 'ResourceController@show')->name('resources.show');
Route::post('resources/create', 'ResourceController@create_steps')->name('resources.create_steps')->middleware('permission:create-games');
Route::get('resources/create', 'ResourceController@create')->name('resources.create')->middleware('permission:create-games');
Route::post('resources/create/store', 'ResourceController@store')->name('resources.store')->middleware('permission:create-games');

Route::post('resources/upload', 'FineUploaderController@endpoint')->name('resources.upload')->middleware('permission:create-games')->middleware('throttle:10,1,staged-upload');

//User Routings
Route::get('users', 'UserController@index');
Route::get('users/activity', 'UserController@activity_index');
Route::get('users/online', 'UserController@users_online');
Route::get('users/{id}', 'UserController@show')->name('users.show');

//PN Routen
Route::group(['prefix' => 'messages', 'middleware' => ['auth']], function () {
    Route::get('/', ['as' => 'messages', 'uses' => 'MessagesController@index']);
    Route::get('create', ['as' => 'messages.create', 'uses' => 'MessagesController@create']);
    Route::post('/', ['as' => 'messages.store', 'uses' => 'MessagesController@store']);
    Route::get('{id}', ['as' => 'messages.show', 'uses' => 'MessagesController@show']);
    Route::put('{id}', ['as' => 'messages.update', 'uses' => 'MessagesController@update']);
});

//Comment routings
Route::post('comment', 'CommentController@add')->middleware('permission:create-news-comments|create-game-comments');
Route::post('comment/delete/{comment_id}', 'CommentController@delete')->middleware('permission:admin-comments');
Route::post('comment/restore/{comment_id}', 'CommentController@restore')->middleware('permission:admin-comments');

//Logo Voting
Route::get('logo/vote', 'LogoController@vote_get')->name('logo.vote')->middleware('auth');
Route::post('logo/vote/{userid}', 'LogoController@vote_add')->middleware('auth');

//Logo Admin
Route::get('logo/admin', 'LogoController@admin')->middleware('permission:admin-games');
Route::post('logo/admin/delete/{id}', 'LogoController@delete')->middleware('permission:admin-games');

//Submit Routen
Route::get('submit', 'SubmitController@index')->middleware('auth');

//Logo Routen
Route::get('submit/logo', 'SubmitController@logo_index')->middleware('auth');
Route::post('submit/logo', 'SubmitController@logo_add')->middleware('auth')->middleware('throttle:30,1,image-upload');
Route::get('logo/get/{id}', 'LogoController@show_logo')->name('logo.show');

//Shoutbox Routen
Route::post('shoutbox', 'ShoutboxController@store')->middleware('permission:create-shoutbox');
Route::get('shoutbox', 'ShoutboxController@index');

//Routen für Forum/Board
Route::get('board', 'BoardController@index')->name('board.show');
Route::get('board/search', 'BoardController@search')->middleware('throttle:60,1,forum-search')->name('board.search');
Route::get('board/create', 'BoardController@create_cat')->name('board.cat.create')->middleware('permission:admin-board');
Route::post('board/create', 'BoardController@store_cat')->name('board.cat.store')->middleware('permission:admin-board');
Route::get('board/cat/{catid}', 'BoardController@show_cat')->name('board.cat.show');
Route::post('board/cat/{catid}/{direction}', 'BoardController@order_cat')->name('board.cat.order')->middleware('permission:admin-board');
Route::delete('board/cat/{catid}', 'BoardController@delete_cat')->name('board.cat.delete')->middleware('permission:admin-board');
Route::get('board/cat/{catid}/thread/create', 'BoardController@create_thread')->name('board.thread.create')->middleware('permission:create-threads');
Route::post('board/thread/create', 'BoardController@store_thread')->name('board.thread.store')->middleware('permission:create-threads');
Route::get('board/thread/{threadid}/edit/{postid}', 'BoardController@post_edit')->name('board.post.edit')->middleware('permission:create-posts');
Route::post('board/thread/{threadid}/edit/{postid}', 'BoardController@post_update')->name('board.post.update')->middleware('permission:create-posts');
Route::get('board/subscriptions', 'BoardController@subscriptions')->middleware('auth')->name('board.subscriptions');
Route::post('board/thread/{threadid}/subscription', 'BoardController@subscribe')
    ->where('threadid', '[1-9][0-9]{0,9}')->middleware(['auth', 'throttle:60,1,forum-subscription'])->name('board.thread.subscription');
Route::get('board/thread/{threadid}', 'BoardController@show_thread')->name('board.thread.show');
Route::post('board/thread/{threadid}', 'BoardController@store_post')->name('board.post.store')->middleware('permission:create-posts');
Route::post('board/thread/{threadid}/reaction/{postid}', 'BoardController@react')
    ->where(['threadid' => '[1-9][0-9]{0,9}', 'postid' => '[1-9][0-9]{0,9}'])
    ->middleware(['auth', 'throttle:60,1,forum-reaction'])->name('board.post.reaction');
Route::post('board/thread/{id}/switchclosestate/{state}', 'BoardController@thread_close_switch')->name('board.thread.switch.close')->middleware('permission:mod-threads');
Route::post('board/thread/{id}/move', 'BoardController@thread_move')->name('board.thread.move')->middleware('permission:mod-threads');
Route::get('board/thread/{threadid}/vote/create', 'BoardController@create_vote')->name('board.vote.create')->middleware('permission:create-threads');
Route::post('board/thread/{threadid}/vote/store', 'BoardController@store_vote')->name('board.vote.store')->middleware('permission:create-threads');
Route::post('board/thread/{threadid}/vote/update', 'BoardController@update_vote')->name('board.vote.update')->middleware('permission:create-threads');
Route::post('board/thread/vote/add', 'BoardController@add_vote')->name('board.vote.add')->middleware('permission:create-threads');

//Routen für FAQ
Route::get('faq', 'FaqController@index');
Route::get('faq/create', 'FaqController@create')->middleware('permission:create-faq');
Route::post('faq', 'FaqController@store')->middleware('permission:create-faq');
Route::get('faq/{id}/edit', 'FaqController@edit')->middleware('permission:create-faq')->name('faq.edit');
Route::post('faq/{id}', 'FaqController@update')->middleware('permission:create-faq')->name('faq.update');

//Routen für Awards
Route::get('awards', 'AwardController@index')->name('awards.index');
Route::get('awards/create', 'AwardController@create')->name('awards.create')->middleware('permission:create-games');
Route::get('awards/gameadd/{subcatid}', 'AwardController@gameadd')->name('awards.gameadd')->middleware('permission:create-games');
Route::get('awards/{awardid}', 'AwardController@show')->name('awards.show');
Route::post('awards/store/page', 'AwardController@store_page')->middleware('permission:create-games');
Route::post('awards/store/cat', 'AwardController@store_cat')->middleware('permission:create-games');
Route::post('awards/store/subcat', 'AwardController@store_subcat')->middleware('permission:create-games');
Route::post('awards/gameadd/', 'AwardController@gameadd_store')->middleware('permission:create-games');

//Routen für Userlisten
Route::get('lists/export', 'UserListController@export')->middleware(['auth','throttle:6,1,collection-export'])->name('lists.export');
Route::get('lists/create', 'UserListController@create')->middleware('auth');
Route::post('lists/create', 'UserListController@store')->middleware('auth');
Route::get('lists/{listid}/edit', 'UserListController@edit')->whereNumber('listid')->middleware('auth')->name('lists.edit');
Route::post('lists/{listid}/edit', 'UserListController@update')->whereNumber('listid')->middleware(['auth','throttle:30,1,collection-edit'])->name('lists.update');
Route::post('lists/{listid}/move/{gameid}', 'UserListController@move')->whereNumber(['listid','gameid'])->middleware(['auth','throttle:60,1,collection-order'])->name('lists.move');
Route::post('lists/{listid}/visibility', 'UserListController@visibility')->whereNumber('listid')->middleware(['auth','throttle:30,1,list-visibility'])->name('lists.visibility');
Route::get('lists/{userid}', 'UserListController@index');
Route::post('lists/{listid}/add_game/{gameid}', 'UserListController@add_game')->whereNumber(['listid','gameid'])->name('lists.add_game')->middleware('auth');
Route::get('lists/{userid}/show/{listid}', 'UserListController@show')->name('userlist.show');
Route::post('lists/{listid}/delete/game/{itemid}', 'UserListController@delete_game')->whereNumber(['listid','itemid'])->name('lists.delete_game')->middleware('auth');
Route::post('lists/delete/{listid}', 'UserListController@delete')->whereNumber('listid')->middleware('auth');

//Autocomplete Routen
Route::get('ac_developer/{term}', 'AutocompleteController@developer');
Route::get('ac_games/{term}', 'AutocompleteController@game');
Route::get('ac_faqcat/{term}', 'AutocompleteController@faqcat');
Route::get('ac_award_page/{term}', 'AutocompleteController@awardpage');
Route::get('ac_award_cat/{term}', 'AutocompleteController@awardcat');
Route::get('ac_award_subcat/{term}', 'AutocompleteController@awardsubcat');
Route::get('ac_user/{term}', 'AutocompleteController@user');
Route::get('ac_tag/{term}', 'AutocompleteController@tag');
Route::get('ac_search/{term}', 'AutocompleteController@search')->middleware('throttle:240,1,global-search-suggestions');
Route::get('ac_search_new/{term?}', 'AutocompleteController@searchNew')->middleware('throttle:240,1,global-search-suggestions');

//Routen für Messageboxen
Route::get('submit/logo/success', 'MsgBoxController@submit_logo')->name('submit.logo.success');
Route::get('comment/success/{type}/{id}', 'MsgBoxController@comment_add')->name('news.comment.add.success');
Route::get('games/success/{id}', 'MsgBoxController@game_add')->name('game.add.success');
Route::get('screenshot/upload/success/{gameid}', 'MsgBoxController@screenshot_add')->name('screenshot.upload.success');
Route::get('cdc/success/{gameid}', 'MsgBoxController@cdc_add');

//Routen für Fehlendes oder Statistiken
Route::get('missing/gamescreens/{orderby?}/{direction?}', 'MissingController@index_gamescreens');
Route::get('missing/gamefiles/{orderby?}/{direction?}', 'MissingController@index_gamefiles');
Route::get('missing/gamedesc/{orderby?}/{direction?}', 'MissingController@index_gamedesc');
Route::get('missing/notags/{orderby?}/{direction?}', 'MissingController@index_notags');
Route::get('missing/lost-games', 'LostGameRegisterController@index')->middleware('throttle:60,1,lost-games')->name('missing.lost-games');
Route::get('missing/{orderby?}/{direction?}', 'MissingController@index')->name('missing.index');


Route::get('/gratz', function () {
    return View::make('_pages.gratz');
});

//Routen für Sitemap
Route::get('sitemap', 'SitemapController@index')->name('sitemap.index');
Route::get('sitemap/users', 'SitemapController@users')->name('sitemap.users');
Route::get('sitemap/games', 'SitemapController@games')->name('sitemap.games');
Route::get('sitemap/developer', 'SitemapController@developer')->name('sitemap.developer');
Route::get('sitemap/board', 'SitemapController@board')->name('sitemap.board');
Route::get('sitemap/news', 'SitemapController@news')->name('sitemap.news');

//Routen für Statistiken
Route::get('stats', 'StatisticsController@show');

//Routen für Tags
Route::post('tags/create', 'TaggingController@store')->middleware('permission:create-games');
Route::get('tags/game/{id}/{orderby?}/{direction?}', 'TaggingController@showGames');
Route::get('admin/genre-taxonomy', 'GenreTaxonomyController@index')->middleware('auth')->name('genre-taxonomy.index');
Route::post('admin/genre-taxonomy', 'GenreTaxonomyController@store')->middleware(['auth','throttle:30,1,genre-taxonomy'])->name('genre-taxonomy.store');
Route::get('tags', 'TaggingController@index');
Route::get('tags/{orderby?}/{direction?}', 'TaggingController@index')->name('tags.index.sorted');
Route::post('tags/delete/game/{gameid}/{tagid}', 'TaggingController@delete_gametag')->middleware('permission:create-games');

//Routen für Events -> blocked unused/untested section for admin only
Route::group(['prefix' => 'events', 'middleware' => ['permission:admin-user']], function () {
    Route::get('/', ['as' => 'events', 'uses' => 'EventController@index']);
    Route::get('create', ['as' => 'events.create', 'uses' => 'EventController@create']);
    Route::post('/', ['as' => 'events.store', 'uses' => 'EventController@store']);
    Route::get('{id}', ['as' => 'events.show', 'uses' => 'EventController@show']);
    Route::get('{id}/edit', ['as' => 'events.edit', 'uses' => 'EventController@edit']);
    Route::put('{id}', ['as' => 'events.update', 'uses' => 'EventController@update']);
    Route::get('register/{eventid}', ['as' => 'events.register', 'uses' => 'EventController@register']);
    Route::post('register/{eventid}', ['as' => 'events.register.store', 'uses' => 'EventController@register_store']);




});

// TODO check for auth to reduce harm
//Attachment Routen
Route::post('attachment/upload', 'SubmitController@attachment_submit')->middleware('auth')->middleware('throttle:30,1,image-upload');
Route::post('attachment/content/{context}', 'SubmitController@content_attachment_submit')->whereIn('context', ['news', 'report', 'game', 'event', 'comment', 'list'])->middleware('auth')->middleware('throttle:30,1,image-upload')->name('attachment.content');
Route::get('storage/content-attachments/{filename}', 'StoredContentController@contentAttachment')->name('storage.content-attachment');
Route::post('attachment/message', 'SubmitController@message_attachment_submit')->middleware('auth')->middleware('throttle:30,1,image-upload')->name('attachment.message');
Route::get('storage/message-attachments/{filename}', 'StoredContentController@messageAttachment')->name('storage.message-attachment');
Route::get('storage/message-attachments/historical/{key}', 'StoredContentController@historicalMessageAttachment')->name('storage.historical-message-attachment');
Route::get('storage/attachments/{filename}', 'StoredContentController@attachment')->name('storage.attachment');
Route::get('storage/resources/{filename}', 'StoredContentController@resource')->name('storage.resource');
Route::get('storage/resource-preview/{id}/{size}', 'StoredContentController@resourcePreview')
    ->where('id', '[1-9][0-9]{0,9}')->whereIn('size', ['240', '480', '960'])
    ->middleware('throttle:120,1,resource-preview')->name('storage.resource.preview');
Route::get('storage/resource-audio/{id}', 'StoredContentController@resourceAudio')
    ->where('id', '[1-9][0-9]{0,9}')->middleware('throttle:30,1,resource-audio')->name('storage.resource.audio');

//Spezialrouten
Route::group(['middleware' => ['permission:admin-user']], function () {
    Route::get('test', 'TestController@index');
});
Route::post('tlg/webhook', 'TestController@webhook');



Route::get('easyrpg/download/{hash}', 'GameFileController@downloadHash')->where('hash', '[a-f0-9]{40}');
// Waavi was deinstalled - translations are file based now
// Route::group(['middleware' => 'permission:translate-page'], function () {
//     Route::get('translation', 'TranslationController@index')->name('trans.index');
//     Route::get('translation/{loc1}/{loc2?}/{viewtype?}/{searchterm?}', 'TranslationController@edit')->name('trans.edit');
//     Route::post('translation/save', 'TranslationController@savestring')->name('trans.save');
// });

// EasyRPG Player (2k/2k3) Routen
Route::get('player/{gamefileid}/games/default/index.json', 'Player2kController@deliver_indexjson')->name('player.deliverindex')->middleware('auth');
Route::get('player/{gamefileid}/games/default/{fileid}', 'Player2kController@deliver_files')->name('player.files')->middleware('auth');
Route::get('player/{gamefileid}/games/default/rtp/{filename}', 'Player2kController@deliver_rtp')->name('player.rtp')->middleware('auth');
Route::get('player/{gamefileid}/play', 'Player2kController@index')->name('player.run')->middleware('auth');

// RPG Maker MV Player Routen
Route::get('playermv/{gamefileid}/play', 'PlayerMvController@index')->name('playermv.run')->middleware('auth');
Route::post('mv-player/{gamefileid}/resource', 'PlayerMvController@resource')
    ->name('playermv.resource')->where('gamefileid', '[0-9]+')->middleware(['auth', 'throttle:600,1,mv-resource']);
Route::post('mv-player/{gamefileid}/saves', 'PlayerMvController@loadSaves')
    ->name('playermv.saves')->middleware(['auth', 'throttle:60,1,mv-save']);
Route::post('mv-player/{gamefileid}/saves/{slot}', 'PlayerMvController@saveSlot')
    ->name('playermv.save')->middleware(['auth', 'throttle:60,1,mv-save']);
Route::get('playermv/{gamefileid}/{filename}', 'PlayerMvController@deliver')->name('playermv.deliver')->middleware('auth')->where('filename', '.*');

//EasyRPG Player Ticketsystem
Route::post('easyticket/storeconsole', 'EasyTicketController@store_consolelog')->middleware('auth');

//Savegame Management
Route::get('savegames/manager', 'SavegameManagerController@index')->middleware('auth');
Route::get('savegames/manager/game/{gamefile_id}', 'SavegameManagerController@show')->middleware('auth');
Route::post('savegames/manager/save/{savegame_id}/delete', 'SavegameManagerController@delete')->middleware('auth');
Route::get('savegames/manager/save/{savegame_id}/download', 'SavegameManagerController@download')->middleware('auth');
Route::post('savegame/manager/save/upload', 'SavegameManagerController@store')->middleware('auth');

// Web Player Savegame API
Route::get('savegames/{gamefileid}', 'SavegameController@api_load')->middleware('auth');
Route::post('savegames/{gamefileid}', 'SavegameController@api_save')->middleware('auth');
Route::post('savegames/{gamefileid}/{slot}', 'SavegameController@api_save_slot')->middleware('auth');

// Private JSON contract. Legacy HTML routes remain unchanged until UI acceptance.
Route::middleware('auth')->prefix('playtime/data')->group(function () {
    Route::get('privacy', 'PlaytimeDataController@privacy')->middleware('throttle:30,1,playtime-privacy')->name('playtime.data.privacy');
    Route::post('privacy/erase', 'PlaytimeDataController@erase')->middleware('throttle:3,1,playtime-erase')->name('playtime.data.erase');
    Route::get('export', 'PlaytimeDataController@export')->middleware('throttle:6,1,playtime-export')->name('playtime.data.export');
    Route::get('games/{game}', 'PlaytimeDataController@show')->whereNumber('game')->middleware('throttle:60,1,playtime-read')->name('playtime.data.show');
    Route::post('games/{game}/manual', 'PlaytimeDataController@manual')->whereNumber('game')->middleware('throttle:30,1,playtime-manual')->name('playtime.data.manual');
    Route::post('sessions/start', 'PlaytimeDataController@start')->middleware('throttle:12,1,playtime-start')->name('playtime.data.start');
    Route::post('sessions/event', 'PlaytimeDataController@event')->middleware('throttle:60,1,playtime-event')->name('playtime.data.event');
    Route::post('sessions/close', 'PlaytimeDataController@close')->middleware('throttle:60,1,playtime-event')->name('playtime.data.close');
    Route::post('mv/{file}/start', 'PlaytimeDataController@mvStart')->whereNumber('file')->middleware('throttle:12,1,playtime-start')->name('playtime.data.mv.start');
    Route::post('mv/{file}/event', 'PlaytimeDataController@mvEvent')->whereNumber('file')->middleware('throttle:60,1,playtime-event')->name('playtime.data.mv.event');
    Route::post('mv/{file}/close', 'PlaytimeDataController@mvClose')->whereNumber('file')->middleware('throttle:60,1,playtime-event')->name('playtime.data.mv.close');
});

Route::get('playtime/privacy', 'PlaytimePrivacyController@show')->middleware(['auth','throttle:30,1,playtime-privacy'])->name('playtime.privacy');
Route::post('playtime/privacy/community', 'CommunityPlaytimeConsentController@store')->middleware(['auth','throttle:6,1,playtime-consent'])->name('playtime.privacy.community');
Route::post('playtime/privacy/erase', 'PlaytimePrivacyController@erase')->middleware(['auth','throttle:3,1,playtime-erase'])->name('playtime.privacy.erase');

//Playtime Routen
Route::get('playtime', [\App\Http\Controllers\PlaytimeController::class, 'index'])->middleware(['auth','throttle:60,1,playtime-view'])->name('playtime.index');
Route::get('playtime/game/{game_id}', [\App\Http\Controllers\PlaytimeController::class, 'show'])->middleware(['auth','throttle:60,1,playtime-view'])->name('playtime.show');
Route::get('playtime/game/{game_id}/add', [\App\Http\Controllers\PlaytimeController::class, 'add'])->middleware(['auth','throttle:60,1,playtime-view'])->name('playtime.add');
Route::post('playtime/game/{game_id}/store', [\App\Http\Controllers\PlaytimeController::class, 'store'])->middleware(['auth','throttle:30,1,playtime-manual-form'])->name('playtime.store');

//Test Routen
Route::post('data/on', 'TestController@on')->middleware('permission:admin-user');
Route::post('data/off', 'TestController@off')->middleware('permission:admin-user');
Route::get('data/onoff', 'TestController@onoff')->middleware('permission:admin-user');
