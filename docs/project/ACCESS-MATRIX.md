# P01-02 — Routeninventar und Zugriffsmatrix (2026-12-01)

Status: IN_PROGRESS. Runtime-Inventar aus dev.rmarchiv.de-Container (artisan route:list --json; artisan api:routes --json): 265 Web-/Framework-Routen und 70 Dingo-API-Routen. Die Middleware-Spalte gibt registrierte Routen-Middleware wieder, nicht sämtliche Controller-/Gate-Prüfungen; Dingo zeigt Controller-Middleware nicht zuverlässig an. REVIEW_PENDING bedeutet ausdrücklich nicht sicher/freigegeben. Keine Produktionsdaten.

## Zielregeln für die ersten umgesetzten Bereiche

| Aktion | Gast | Mitglied ohne Recht | Eigentümer | Redakteur create-games | Moderation/Administration |
|---|---|---|---|---|---|
| Öffentliche Benutzerliste lesen | ja | ja | ja | ja | ja; passende Owner-ID im Webpfad |
| Liste ändern / Einträge hinzufügen/entfernen | nein | nein | ja | nur eigene | nur eigene |
| Liste löschen (Web) | nein | nein | ja | nur eigene | admin-Rolle erlaubt; API bleibt Owner-only |
| Spiel anlegen / gemeinsame Metadaten bearbeiten | nein | nein | nur mit create-games | ja | mit create-games |
| Startseiten-Sichtbarkeit ändern | nein | nein | nur mit delete-games | nein ohne delete-games | mit delete-games |
| Spiel löschen | nein | nein | nein ohne Rechte | nein | delete-games UND bisheriges is_admin-Flag, Bestätigung |
| Spieldateien verwalten/bearbeiten | nein | nein | nur mit create-games | ja | mit create-games |
| Dateisperre ändern / wiederherstellen | nein | nein | nein ohne Rolle | nein ohne Rolle | admin oder owner (Update zusätzlich create-games) |
| Spieldatei löschen | nein | nein | nein ohne admin-games | nein ohne admin-games | admin-games; Datei gehört zum Spiel |
| Legacy-Upload lesen/löschen | nein | nein ohne create-games | ja mit create-games | nur eigene | nur eigene |

Gebannte Benutzer werden jetzt global im Web-Middleware-Stack nach Session/Locale (Logout ausgenommen), beim OIDC-Login und in API-v3-Token-Middleware/Token-Ausgabe abgewiesen. Ältere API-Versionen und übrige Controller bleiben zu prüfen. Bestehende GET-Schreibaktionen bleiben bis P01-03 erhalten; keine Aussage über CSRF-Sicherheit dieser Aktionen.

## Nächste Review-Blöcke

- News, Developer, CDC resource-Routen; Board/Threads/Post-Ownership; Tags und Gamecredits; Meldungen; Savegame-Manager und Player-API; Messages; Benutzer-/Rollenverwaltung; Kommentare/Logo; Events und externe Webhooks; API v1/v2/v3 einschließlich fehlender Privatzugriffschecks.
- Backup-Download, Attachment-/Screenshot-Upload, EasyRPG/Player-Dateien und aktive Upload-Verbrauchsprüfungen in P01-04. Öffentliche Sichtbarkeit/NSFW für Web und API in P01-05. GET-Schreibaktionen vollständig in P01-03 umstellen.
- Für jeden REVIEW_PENDING-Eintrag Verb/Ownership/Rolle/Validation im Controller prüfen und Zielregel plus Test belegen. Inventar ist keine abschließende Freigabe.

## Web-Routen

| Methode | URI | Controller/Aktion | Registrierte Middleware | Aktueller Review |
|---|---|---|---|---|
| GET\|HEAD | `/` | `IndexController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_award_cat/{term}` | `AutocompleteController@awardcat` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_award_page/{term}` | `AutocompleteController@awardpage` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_award_subcat/{term}` | `AutocompleteController@awardsubcat` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_developer/{term}` | `AutocompleteController@developer` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_faqcat/{term}` | `AutocompleteController@faqcat` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_games/{term}` | `AutocompleteController@game` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_search/{term}` | `AutocompleteController@search` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_search_new/{term}` | `AutocompleteController@searchNew` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_tag/{term}` | `AutocompleteController@tag` | web | REVIEW_PENDING |
| GET\|HEAD | `ac_user/{term}` | `AutocompleteController@user` | web | REVIEW_PENDING |
| POST | `attachment/upload` | `SubmitController@attachment_submit` | web | REVIEW_PENDING |
| GET\|HEAD | `auth/oidc` | `Auth\OidcController@redirect` | web | REVIEW_PENDING |
| GET\|HEAD | `auth/oidc/callback` | `Auth\OidcController@callback` | web | REVIEW_PENDING |
| GET\|HEAD | `awards` | `AwardController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `awards/create` | `AwardController@create` | web, permission:create-games | REVIEW_PENDING |
| POST | `awards/gameadd` | `AwardController@gameadd_store` | web, permission:create-games | REVIEW_PENDING |
| GET\|HEAD | `awards/gameadd/{subcatid}` | `AwardController@gameadd` | web, permission:create-games | REVIEW_PENDING |
| POST | `awards/store/cat` | `AwardController@store_cat` | web, permission:create-games | REVIEW_PENDING |
| POST | `awards/store/page` | `AwardController@store_page` | web, permission:create-games | REVIEW_PENDING |
| POST | `awards/store/subcat` | `AwardController@store_subcat` | web, permission:create-games | REVIEW_PENDING |
| GET\|HEAD | `awards/{awardid}` | `AwardController@show` | web | REVIEW_PENDING |
| GET\|HEAD | `banuser/{userid}` | `UserBanController@show` | web, permission:admin-user | REVIEW_PENDING |
| POST | `banuser/{userid}/ban` | `UserBanController@ban` | web, permission:admin-user | REVIEW_PENDING |
| POST | `banuser/{userid}/unban` | `UserBanController@unban` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `board` | `BoardController@index` | web | public read |
| GET\|HEAD | `board/cat/{catid}` | `BoardController@show_cat` | web | public; category must exist |
| GET\|HEAD | `board/cat/{catid}/thread/create` | `BoardController@create_thread` | web, permission:create-threads | create-threads; category exists; redirect to existing form |
| GET\|HEAD | `board/cat/{catid}/{direction}` | `BoardController@order_cat` | web, permission:admin-board | admin-board + admin/owner/moderator; exact direction; GET P01-03 |
| GET\|HEAD | `board/create` | `BoardController@create_cat` | web, permission:admin-board | admin-board + admin/owner/moderator |
| POST | `board/create` | `BoardController@store_cat` | web, permission:admin-board | admin-board + admin/owner/moderator; valid inputs |
| POST | `board/thread/create` | `BoardController@store_thread` | web, permission:create-threads | create-threads; valid category/title/body; transaction |
| POST | `board/thread/vote/add` | `BoardController@add_vote` | web, permission:create-threads | create-threads; open thread; scoped poll/answer; own vote only |
| POST | `board/thread/{id}/move` | `BoardController@thread_move` | web, permission:mod-threads | mod-threads; valid destination; thread/post transaction |
| GET\|HEAD | `board/thread/{id}/switchclosestate/{state}` | `BoardController@thread_close_switch` | web, permission:mod-threads | mod-threads; state 0/1; GET P01-03 |
| GET\|HEAD | `board/thread/{threadid}` | `BoardController@show_thread` | web | public; thread exists; read tracker only own user; empty page 404 |
| POST | `board/thread/{threadid}` | `BoardController@store_post` | web, permission:create-posts | create-posts; open thread; category relation; transaction |
| GET\|HEAD | `board/thread/{threadid}/edit/{postid}` | `BoardController@post_edit` | web, permission:create-posts | create-posts + author/mod-threads; parent scope |
| POST | `board/thread/{threadid}/edit/{postid}` | `BoardController@post_update` | web, permission:create-posts | create-posts + author/mod-threads; URL/body IDs; thread rename author/mod |
| GET\|HEAD | `board/thread/{threadid}/vote/create` | `BoardController@create_vote` | web, permission:create-threads | create-threads + thread owner/mod; open thread; one poll |
| POST | `board/thread/{threadid}/vote/store` | `BoardController@store_vote` | web, permission:create-threads | create-threads + thread owner/mod; valid answer strings; transaction; one poll |
| POST | `board/thread/{threadid}/vote/update` | `BoardController@update_vote` | web, permission:create-threads | owner/mod + create-threads; formerly empty; explicit 405; no mutation |
| GET\|HEAD | `captcha/api/{config?}` | `Mews\Captcha\CaptchaController@getCaptchaApi` | web | REVIEW_PENDING |
| GET\|HEAD | `captcha/{config?}` | `Mews\Captcha\CaptchaController@getCaptcha` | web | REVIEW_PENDING |
| GET\|HEAD | `cdc` | `CDCController@index` | web | REVIEW_PENDING |
| POST | `cdc` | `CDCController@store` | web | REVIEW_PENDING |
| GET\|HEAD | `cdc/create` | `CDCController@create` | web | REVIEW_PENDING |
| GET\|HEAD | `cdc/success/{gameid}` | `MsgBoxController@cdc_add` | web | REVIEW_PENDING |
| GET\|HEAD | `cdc/{cdc}` | `CDCController@show` | web | REVIEW_PENDING |
| PUT\|PATCH | `cdc/{cdc}` | `CDCController@update` | web | REVIEW_PENDING |
| DELETE | `cdc/{cdc}` | `CDCController@destroy` | web | REVIEW_PENDING |
| GET\|HEAD | `cdc/{cdc}/edit` | `CDCController@edit` | web | REVIEW_PENDING |
| POST | `comment` | `CommentController@add` | web, permission:create-news-comments\|create-game-comments | REVIEW_PENDING |
| POST | `comment/delete/{comment_id}` | `CommentController@delete` | web, permission:admin-comments | REVIEW_PENDING |
| POST | `comment/restore/{comment_id}` | `CommentController@restore` | web, permission:admin-comments | REVIEW_PENDING |
| GET\|HEAD | `comment/success/{type}/{id}` | `MsgBoxController@comment_add` | web | REVIEW_PENDING |
| GET\|HEAD | `data/off` | `TestController@off` | web | REVIEW_PENDING |
| GET\|HEAD | `data/on` | `TestController@on` | web | REVIEW_PENDING |
| GET\|HEAD | `data/onoff` | `TestController@onoff` | web | REVIEW_PENDING |
| GET\|HEAD | `datenschutz` | `Closure` | web | REVIEW_PENDING |
| GET\|HEAD | `developer` | `DeveloperController@index` | web | REVIEW_PENDING |
| POST | `developer` | `DeveloperController@store` | web | REVIEW_PENDING |
| GET\|HEAD | `developer/create` | `DeveloperController@create` | web | REVIEW_PENDING |
| GET\|HEAD | `developer/index/{orderby?}/{direction?}` | `DeveloperController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `developer/{developer}` | `DeveloperController@show` | web | REVIEW_PENDING |
| PUT\|PATCH | `developer/{developer}` | `DeveloperController@update` | web | REVIEW_PENDING |
| DELETE | `developer/{developer}` | `DeveloperController@destroy` | web | REVIEW_PENDING |
| GET\|HEAD | `developer/{developer}/edit` | `DeveloperController@edit` | web | REVIEW_PENDING |
| GET\|HEAD | `developer/{id}/{orderby?}/{direction?}` | `DeveloperController@show` | web | REVIEW_PENDING |
| GET\|HEAD | `easyrpg/download/{hash}` | `Closure` | web | REVIEW_PENDING |
| POST | `easyticket/storeconsole` | `EasyTicketController@store_consolelog` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `events` | `EventController@index` | web, permission:admin-user | REVIEW_PENDING |
| POST | `events` | `EventController@store` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/create` | `EventController@create` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/meetings` | `EventController@meeting_index` | web, permission:admin-user | REVIEW_PENDING |
| POST | `events/meetings` | `EventController@meeting_store` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/meetings/create` | `EventController@meeting_create` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/meetings/{id}` | `EventController@meeting_show` | web, permission:admin-user | REVIEW_PENDING |
| PUT | `events/meetings/{id}` | `EventController@meeting_update` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/meetings/{id}/edit` | `EventController@meeting_edit` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/pictures` | `EventController@picture_index` | web, permission:admin-user | REVIEW_PENDING |
| POST | `events/pictures` | `EventController@picture_store` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/pictures/create` | `EventController@picture_create` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/pictures/{id}` | `EventController@picture_show` | web, permission:admin-user | REVIEW_PENDING |
| PUT | `events/pictures/{id}` | `EventController@picture_update` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/pictures/{id}/edit` | `EventController@picture_edit` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/register/{eventid}` | `EventController@register` | web, permission:admin-user | REVIEW_PENDING |
| POST | `events/register/{eventid}` | `EventController@register_store` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/{id}` | `EventController@show` | web, permission:admin-user | REVIEW_PENDING |
| PUT | `events/{id}` | `EventController@update` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `events/{id}/edit` | `EventController@edit` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `faq` | `FaqController@index` | web | REVIEW_PENDING |
| POST | `faq` | `FaqController@store` | web, permission:create-faq | REVIEW_PENDING |
| GET\|HEAD | `faq/create` | `FaqController@create` | web, permission:create-faq | REVIEW_PENDING |
| POST | `faq/{id}` | `FaqController@update` | web, permission:create-faq | REVIEW_PENDING |
| GET\|HEAD | `faq/{id}/edit` | `FaqController@edit` | web, permission:create-faq | REVIEW_PENDING |
| GET\|HEAD | `games` | `GameController@index` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `games` | `GameController@store` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/create` | `GameController@create` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/download/{id}/{ts?}` | `GameFileController@download` | web | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| GET\|HEAD | `games/index/{orderby?}/{direction?}` | `GameController@index` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/restoregamefile/{gamefileid}` | `GameFileController@restore` | web | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| GET\|HEAD | `games/success/{id}` | `MsgBoxController@game_add` | web | REVIEW_PENDING |
| GET\|HEAD | `games/{gameid}/screenshot/create/{screenid}` | `ScreenshotController@create` | web, permission:create-game-screenshots | REVIEW_PENDING |
| GET\|HEAD | `games/{gameid}/screenshot/show/{screenid}/{full?}` | `ScreenshotController@show` | web | REVIEW_PENDING |
| POST | `games/{gameid}/screenshot/upload/{screenid}` | `ScreenshotController@upload` | web, permission:create-game-screenshots | REVIEW_PENDING |
| GET\|HEAD | `games/{game}` | `GameController@show` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| PUT\|PATCH | `games/{game}` | `GameController@update` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| DELETE | `games/{game}` | `GameController@destroy` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/{game}/edit` | `GameController@edit` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `games/{id}/credit` | `UserCreditsController@store` | web, permission:create-games | create-games; valid game/user/credit type; dedup normal requests |
| GET\|HEAD | `games/{id}/credit/{credit_id}/delete` | `UserCreditsController@destroy` | web, permission:create-games | create-games; credit belongs to game; GET P01-03 |
| DELETE | `games/{id}/delete` | `GameController@destroy` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `games/{id}/developer` | `GameController@store_developer` | web, permission:create-games | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `games/{id}/developer/delete` | `GameController@destroy_developer` | web, permission:create-games | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/{id}/edit` | `GameController@edit` | web, permission:create-games | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/{id}/gamefiles` | `GameFileController@create` | web | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| POST | `games/{id}/gamefiles` | `GameFileController@store` | web, permission:create-games | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| GET\|HEAD | `games/{id}/gamefiles/delete/{fileid}` | `GameFileController@destroy` | web, permission:admin-games | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| GET\|HEAD | `games/{id}/gamefiles/edit/{gamefileid}` | `GameFileController@edit` | web, permission:create-games | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| POST | `games/{id}/gamefiles/edit/{gamefileid}/update` | `GameFileController@update` | web, permission:create-games | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| POST | `games/{id}/gamefiles/upload` | `FineUploaderController@endpoint` | web, permission:create-games | REVIEW_PENDING |
| POST | `games/{id}/visibility` | `GameController@change_visibility` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `gameupload` | `LegacyUploadController@upload` | web, permission:create-games | create-games; per-owner storage; upload limits |
| DELETE | `gameupload/delete/{uuid}` | `LegacyUploadController@delete` | web, permission:create-games | create-games; per-owner storage; upload limits |
| GET\|HEAD | `gameupload/session` | `LegacyUploadController@session` | web, permission:create-games | create-games; per-owner storage; upload limits |
| GET\|HEAD | `gameupload/thumbnail/{uuid}` | `LegacyUploadController@thumbnail` | web, permission:create-games | create-games; per-owner storage; upload limits |
| GET\|HEAD | `gratz` | `Closure` | web | REVIEW_PENDING |
| GET\|HEAD | `history/game/{id}` | `HistoryController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `impressum` | `Closure` | web | REVIEW_PENDING |
| GET\|HEAD | `langeliste` | `HomeController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `lists/create` | `UserListController@create` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| POST | `lists/create` | `UserListController@store` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| GET\|HEAD | `lists/delete/{listid}` | `UserListController@delete` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| GET\|HEAD | `lists/{listid}/add_game/{gameid}` | `UserListController@add_game` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| GET\|HEAD | `lists/{listid}/delete/game/{itemid}` | `UserListController@delete_game` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| GET\|HEAD | `lists/{userid}` | `UserListController@index` | web | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| GET\|HEAD | `lists/{userid}/show/{listid}` | `UserListController@show` | web | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| GET\|HEAD | `login` | `Auth\LoginController@showLoginForm` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| POST | `login` | `Auth\LoginController@login` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| GET\|HEAD | `logo/admin` | `LogoController@admin` | web, permission:admin-games | REVIEW_PENDING |
| GET\|HEAD | `logo/admin/delete/{id}` | `LogoController@delete` | web, permission:admin-games | REVIEW_PENDING |
| GET\|HEAD | `logo/get/{id}` | `LogoController@show_logo` | web | REVIEW_PENDING |
| GET\|HEAD | `logo/vote` | `LogoController@vote_get` | web, auth | REVIEW_PENDING |
| POST | `logo/vote/{userid}` | `LogoController@vote_add` | web, auth | REVIEW_PENDING |
| POST | `logout` | `Auth\LoginController@logout` | web | REVIEW_PENDING |
| GET\|HEAD | `logout` | `Auth\LoginController@logout` | web | REVIEW_PENDING |
| GET\|HEAD | `maker/{makerid}/{orderby?}/{direction?}` | `MakerController@show` | web | REVIEW_PENDING |
| GET\|HEAD | `makers/{orderby?}/{direction?}` | `MakerController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `messages` | `MessagesController@index` | web, auth | REVIEW_PENDING |
| POST | `messages` | `MessagesController@store` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `messages/create` | `MessagesController@create` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `messages/{id}` | `MessagesController@show` | web, auth | REVIEW_PENDING |
| PUT | `messages/{id}` | `MessagesController@update` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `missing/gamedesc/{orderby?}/{direction?}` | `MissingController@index_gamedesc` | web | REVIEW_PENDING |
| GET\|HEAD | `missing/gamefiles/{orderby?}/{direction?}` | `MissingController@index_gamefiles` | web | REVIEW_PENDING |
| GET\|HEAD | `missing/gamescreens/{orderby?}/{direction?}` | `MissingController@index_gamescreens` | web | REVIEW_PENDING |
| GET\|HEAD | `missing/notags/{orderby?}/{direction?}` | `MissingController@index_notags` | web | REVIEW_PENDING |
| GET\|HEAD | `news` | `NewsController@index` | web | REVIEW_PENDING |
| POST | `news` | `NewsController@store` | web | REVIEW_PENDING |
| GET\|HEAD | `news/create` | `NewsController@create` | web | REVIEW_PENDING |
| GET\|HEAD | `news/{id}/approve/{approve}` | `NewsController@approve` | web, permission:approve-news | REVIEW_PENDING |
| GET\|HEAD | `news/{news}` | `NewsController@show` | web | REVIEW_PENDING |
| PUT\|PATCH | `news/{news}` | `NewsController@update` | web | REVIEW_PENDING |
| DELETE | `news/{news}` | `NewsController@destroy` | web | REVIEW_PENDING |
| GET\|HEAD | `news/{news}/edit` | `NewsController@edit` | web | REVIEW_PENDING |
| POST | `password/email` | `Auth\ForgotPasswordController@sendResetLinkEmail` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| GET\|HEAD | `password/reset` | `Auth\ForgotPasswordController@showLinkRequestForm` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| POST | `password/reset` | `Auth\ResetPasswordController@reset` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| GET\|HEAD | `password/reset/{token}` | `Auth\ResetPasswordController@showResetForm` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| GET\|HEAD | `player/{gamefileid}/games/default/index.json` | `Player2kController@deliver_indexjson` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `player/{gamefileid}/games/default/rtp/{filename}` | `Player2kController@deliver_rtp` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `player/{gamefileid}/games/default/{fileid}` | `Player2kController@deliver_files` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `player/{gamefileid}/play` | `Player2kController@index` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `playermv/{gamefileid}/play` | `PlayerMvController@index` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `playermv/{gamefileid}/{filename}` | `PlayerMvController@deliver` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `playtime` | `PlaytimeController@index` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `playtime/game/{game_id}` | `PlaytimeController@show` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `playtime/game/{game_id}/add` | `PlaytimeController@add` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `playtime/game/{game_id}/store` | `PlaytimeController@store` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `reference` | `Closure` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `register` | `Auth\RegisterController@showRegistrationForm` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| POST | `register` | `Auth\RegisterController@register` | web, App\Http\Middleware\RedirectIfAuthenticated | REVIEW_PENDING |
| GET\|HEAD | `reported/comments` | `ReportController@reported_comments` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| POST | `reported/comments/{id}/note` | `ReportController@update_report_note` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| POST | `reported/comments/{id}/status` | `ReportController@update_report_status` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| GET\|HEAD | `reports` | `ReportController@index_user` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; GET mutations P01-03 |
| GET\|HEAD | `reports/add/game/{gameid}` | `ReportController@create_game_report` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; GET mutations P01-03 |
| POST | `reports/add/game/{gameid}` | `ReportController@store_game_report` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; GET mutations P01-03 |
| GET\|HEAD | `reports/close/{id}` | `ReportController@close_ticket` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; GET mutations P01-03 |
| POST | `reports/content` | `ReportController@store_content_report` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| GET\|HEAD | `reports/open/{id}` | `ReportController@open_ticket` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; GET mutations P01-03 |
| GET\|HEAD | `reports/remark/{id}` | `ReportController@remark_ticket` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; GET mutations P01-03 |
| GET\|HEAD | `resources` | `ResourceController@index` | web | REVIEW_PENDING |
| POST | `resources/create` | `ResourceController@create_steps` | web, permission:create-games | REVIEW_PENDING |
| GET\|HEAD | `resources/create` | `ResourceController@create` | web, permission:create-games | REVIEW_PENDING |
| POST | `resources/create/store` | `ResourceController@store` | web, permission:create-games | REVIEW_PENDING |
| GET\|HEAD | `resources/gfx` | `ResourceController@index_gfx` | web | REVIEW_PENDING |
| GET\|HEAD | `resources/gfx/{cat}` | `ResourceController@index_gfx_cat` | web | REVIEW_PENDING |
| GET\|HEAD | `resources/scripts` | `ResourceController@index_scripts` | web | REVIEW_PENDING |
| GET\|HEAD | `resources/scripts/{cat}` | `ResourceController@index_scripts_cat` | web | REVIEW_PENDING |
| GET\|HEAD | `resources/sfx` | `ResourceController@index_sfx` | web | REVIEW_PENDING |
| GET\|HEAD | `resources/sfx/{cat}` | `ResourceController@index_sfx_cat` | web | REVIEW_PENDING |
| GET\|HEAD | `resources/tools` | `ResourceController@index_tools` | web | REVIEW_PENDING |
| GET\|HEAD | `resources/tools/{cat}` | `ResourceController@index_tools_cat` | web | REVIEW_PENDING |
| POST | `resources/upload` | `FineUploaderController@endpoint` | web, permission:create-games | REVIEW_PENDING |
| GET\|HEAD | `resources/{type}/{cat}/{id}` | `ResourceController@show` | web | REVIEW_PENDING |
| POST | `savegame/manager/save/upload` | `SavegameManagerController@store` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/manager` | `SavegameManagerController@index` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/manager/game/{gamefile_id}` | `SavegameManagerController@show` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/manager/save/{savegame_id}/delete` | `SavegameManagerController@delete` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/manager/save/{savegame_id}/download` | `SavegameManagerController@download` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/{gamefileid}` | `SavegameController@api_load` | web, auth | auth; own slots only; file exists; payload validation |
| POST | `savegames/{gamefileid}` | `SavegameController@api_save` | web, auth | auth; own slots only; file exists; payload validation |
| POST | `savegames/{gamefileid}/{slot}` | `SavegameController@api_save_slot` | web, auth | auth; own slots only; file exists; payload validation |
| GET\|HEAD | `screenshot/upload/success/{gameid}` | `MsgBoxController@screenshot_add` | web | REVIEW_PENDING |
| GET\|HEAD | `search` | `SearchController@index` | web | REVIEW_PENDING |
| POST | `search` | `SearchController@search` | web | REVIEW_PENDING |
| GET\|HEAD | `search/{orderby?}/{direction?}/{query?}` | `SearchController@index` | web | REVIEW_PENDING |
| POST | `shoutbox` | `ShoutboxController@store` | web, permission:create-shoutbox | REVIEW_PENDING |
| GET\|HEAD | `shoutbox` | `ShoutboxController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `sitemap` | `SitemapController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `sitemap/board` | `SitemapController@board` | web | REVIEW_PENDING |
| GET\|HEAD | `sitemap/developer` | `SitemapController@developer` | web | REVIEW_PENDING |
| GET\|HEAD | `sitemap/games` | `SitemapController@games` | web | REVIEW_PENDING |
| GET\|HEAD | `sitemap/news` | `SitemapController@news` | web | REVIEW_PENDING |
| GET\|HEAD | `sitemap/users` | `SitemapController@users` | web | REVIEW_PENDING |
| GET\|HEAD | `stats` | `StatisticsController@show` | web | REVIEW_PENDING |
| GET\|HEAD | `submit` | `SubmitController@index` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `submit/logo` | `SubmitController@logo_index` | web, auth | REVIEW_PENDING |
| POST | `submit/logo` | `SubmitController@logo_add` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `submit/logo/success` | `MsgBoxController@submit_logo` | web | REVIEW_PENDING |
| GET\|HEAD | `tags` | `TaggingController@index` | web | REVIEW_PENDING |
| POST | `tags/create` | `TaggingController@store` | web, permission:create-games | create-games; allowlisted type and existing target; dedup normal requests |
| GET\|HEAD | `tags/delete/game/{gameid}/{tagid}` | `TaggingController@delete_gametag` | web, permission:create-games | create-games; existing game+tag relation; GET P01-03 |
| GET\|HEAD | `tags/game/{id}/{orderby?}/{direction?}` | `TaggingController@showGames` | web | REVIEW_PENDING |
| GET\|HEAD | `tags/{orderby?}/{direction?}` | `TaggingController@index` | web | REVIEW_PENDING |
| POST | `tako/downlbla` | `GameFileController@download_wo_count` | web | GamesFilePolicy (update/moderate/delete); GamePolicy on create/store; downloads pending |
| GET\|HEAD | `test` | `TestController@index` | web, permission:admin-user | REVIEW_PENDING |
| POST | `tlg/webhook` | `TestController@webhook` | web | REVIEW_PENDING |
| POST | `user_Settings/change_download_template` | `UserSettingsController@change_download_template` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `user_settings` | `UserSettingsController@index` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `user_settings/change/{setting}/{value}` | `UserSettingsController@change_setting` | web, auth | REVIEW_PENDING |
| POST | `user_settings/change_language` | `UserSettingsController@change_language` | web, auth | REVIEW_PENDING |
| POST | `user_settings/change_username` | `UserSettingsController@change_username` | web, auth | REVIEW_PENDING |
| POST | `user_settings/password` | `UserSettingsController@store_password` | web, auth | REVIEW_PENDING |
| POST | `user_settings/rowsperpage` | `UserSettingsController@store_rowsPerPage` | web, auth | REVIEW_PENDING |
| GET\|HEAD | `users` | `UserController@index` | web | REVIEW_PENDING |
| GET\|HEAD | `users/activity` | `UserController@activity_index` | web | REVIEW_PENDING |
| GET\|HEAD | `users/admin/{userid}` | `UserController@admin` | web, permission:admin-user | REVIEW_PENDING |
| POST | `users/admin/{userid}` | `UserController@admin_store` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/online` | `UserController@users_online` | web | REVIEW_PENDING |
| POST | `users/perm/permission` | `UserPermissionController@storePermission` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/perm/permissions` | `UserPermissionController@createPermission` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/perm/permissions/{id}` | `UserPermissionController@showPermission` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/perm/role` | `UserPermissionController@createRole` | web, permission:admin-user | REVIEW_PENDING |
| POST | `users/perm/role` | `UserPermissionController@storeRole` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/perm/role/{id}` | `UserPermissionController@showRole` | web, permission:admin-user | REVIEW_PENDING |
| POST | `users/perm/role/{roleid}` | `UserPermissionController@addPermToRole` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/perm/role/{roleid}/remove/{permid}` | `UserPermissionController@removePermFromRole` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/perm/user` | `UserPermissionController@indexUserAssignments` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/perm/user/{user}` | `UserPermissionController@editUserAssignments` | web, permission:admin-user | REVIEW_PENDING |
| POST | `users/perm/user/{user}` | `UserPermissionController@updateUserAssignments` | web, permission:admin-user | REVIEW_PENDING |
| GET\|HEAD | `users/{id}` | `UserController@show` | web | REVIEW_PENDING |
| GET\|HEAD | `users/{user_id}/comments` | `UserPagesController@show_comments` | web | REVIEW_PENDING |

## Dingo-API-Routen

| Methode | URI | Controller/Aktion | Registrierte Middleware | Aktueller Review |
|---|---|---|---|---|
| GET\|HEAD | `api/games` | `Api\v1\GameController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/games/{id}` | `Api\v1\GameController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/games_app` | `Api\v1\GameController@show_app` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/developer/{id}` | `Api\v1\DeveloperController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/tako/filelist` | `Api\v1\TakoController@filelist` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/tako/filelist2` | `Api\v1\TakoController@filelist2` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/tako/makers` | `Api\v1\TakoController@getMakers` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/tako/dev/{gameid}` | `Api\v1\TakoController@getdevelopers` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/client/games/{datetime}` | `Api\Client\GamesController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/client/screenshots/{id}` | `Api\Client\ScreenshotsController@get_screens` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/client/developers` | `Api\Client\DeveloperController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/easyrpg` | `Api\v1\EasyRPGController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/easyrpg/{ldbhash}` | `Api\v1\EasyRPGController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v2/test` | `Api\v2\TestController@show` | [] | REVIEW_PENDING |
| POST | `api/v2/auth/login` | `Api\v2\AuthenticationController@login` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v2/games` | `Api\v2\GamesController@index` | [] | REVIEW_PENDING |
| POST | `api/v3/auth/login` | `Api\v3\AuthController@login` | [] | login credentials; ban guard before token issuance |
| GET\|HEAD | `api/v3/games` | `Api\v3\GamesController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/games/search` | `Api\v3\GamesController@search` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/games/{id}` | `Api\v3\GamesController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/games/{id}/screenshots` | `Api\v3\ScreenshotsController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/games/{id}/gamefiles` | `Api\v3\GamefilesController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/games/{id}/awards` | `Api\v3\AwardsController@gameAwards` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/games/{id}/cdcs` | `Api\v3\AwardsController@gameCdcs` | [] | REVIEW_PENDING |
| POST | `api/v3/games/{id}/ratings` | `Api\v3\RatingsController@store` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/gamefiles/{gamefileId}/savegames` | `Api\v3\SavegamesController@index` | [] | api.token; own slots only; file exists; payload validation |
| PUT | `api/v3/gamefiles/{gamefileId}/savegames` | `Api\v3\SavegamesController@store` | [] | api.token; own slots only; file exists; payload validation |
| PUT | `api/v3/gamefiles/{gamefileId}/savegames/{slotId}` | `Api\v3\SavegamesController@storeSlot` | [] | api.token; own slots only; file exists; payload validation |
| GET\|HEAD | `api/v3/users` | `Api\v3\UsersController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/users/me` | `Api\v3\UsersController@me` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/users/online` | `Api\v3\UsersController@online` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/users/{id}` | `Api\v3\UsersController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/users/{id}/lists` | `Api\v3\UserListsController@index` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| GET\|HEAD | `api/v3/lists/{id}` | `Api\v3\UserListsController@show` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| POST | `api/v3/users/me/lists` | `Api\v3\UserListsController@store` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| PUT | `api/v3/users/me/lists/{id}` | `Api\v3\UserListsController@update` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| DELETE | `api/v3/users/me/lists/{id}` | `Api\v3\UserListsController@destroy` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| POST | `api/v3/users/me/lists/{id}/items` | `Api\v3\UserListsController@addItem` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| DELETE | `api/v3/users/me/lists/{id}/items/{itemId}` | `Api\v3\UserListsController@removeItem` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| GET\|HEAD | `api/v3/users/me/downloads` | `Api\v3\UsersController@downloads` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/comments` | `Api\v3\CommentsController@index` | [] | REVIEW_PENDING |
| POST | `api/v3/comments` | `Api\v3\CommentsController@store` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/forum/categories` | `Api\v3\ForumController@categories` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/forum/threads` | `Api\v3\ForumController@threads` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/forum/threads/{id}` | `Api\v3\ForumController@thread` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/forum/threads/{id}/posts` | `Api\v3\ForumController@posts` | [] | REVIEW_PENDING |
| POST | `api/v3/forum/threads` | `Api\v3\ForumController@storeThread` | [] | REVIEW_PENDING |
| POST | `api/v3/forum/threads/{id}/posts` | `Api\v3\ForumController@storePost` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/news` | `Api\v3\NewsController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/news/{id}` | `Api\v3\NewsController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/resources` | `Api\v3\ResourcesController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/resources/{id}` | `Api\v3\ResourcesController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/developers` | `Api\v3\DevelopersController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/developers/{id}` | `Api\v3\DevelopersController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/meta/tags` | `Api\v3\MetaController@tags` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/meta/makers` | `Api\v3\MetaController@makers` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/meta/languages` | `Api\v3\MetaController@languages` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/meta/licenses` | `Api\v3\MetaController@licenses` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/awards/pages` | `Api\v3\AwardsController@pages` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/awards/cats` | `Api\v3\AwardsController@cats` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/awards/subcats` | `Api\v3\AwardsController@subcats` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/events` | `Api\v3\EventsController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/events/{id}` | `Api\v3\EventsController@show` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/messages/threads` | `Api\v3\MessagesController@threads` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/messages/threads/{id}` | `Api\v3\MessagesController@thread` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/messages/threads/{id}/messages` | `Api\v3\MessagesController@messages` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/reports` | `Api\v3\ReportsController@index` | [] | api.token; own reports only; target and reason validated |
| POST | `api/v3/reports` | `Api\v3\ReportsController@store` | [] | api.token; own reports only; target and reason validated |
| GET\|HEAD | `api/v3/logos` | `Api\v3\LogosController@index` | [] | REVIEW_PENDING |
| GET\|HEAD | `api/v3/logos/{id}` | `Api\v3\LogosController@show` | [] | REVIEW_PENDING |

## Nachtrag: Meldungen und Spielstände (01.12.2026)
- Web-Meldungen: Anmeldung erforderlich; eigene Meldungen lesbar, admin-games darf Spielmeldungen aller Nutzer lesen/moderieren. Kommentar-/Forenmeldungen über separate, inhaltstypspezifisch eingeschränkte Moderation. API v3 nur eigene Meldungen; erlaubte Typen mit existierender Ziel-ID. Andere Moderationsrechte verleihen keine Spielmoderationsrechte. Legacy GET-Schreibaktionen verbleiben bis P01-03.
- Spielstände: ausschließlich Eigentümer, auch Admins haben keinen Fremdzugriff. Fremde/fehlende konkrete Save-ID 404; Web/API schreiben nur eigene Slots für existierende Dateien. Slots 0–99, maximal 65.535 Bytes je gespeicherter String (BLOB-Schema), Batch maximal 100 Slots, atomar validiert. Bestehende Daten unverändert; weitere Formate/Sichtbarkeit P01-05/P08. Kein Payload-Logging mehr. Nicht interpretierbare Save-Daten können als .save heruntergeladen werden, erkannte LSD-Dateien als .lsd; bestehendes LSD-Uploadformular weiterhin Slots 1–15.
- Globale Web-Sperre mit eigener 403-Seite in de/en/es und POST-Logout, OIDC lehnt gebannte Konten ab. API-v3-Sperre aus vorigem Schritt. Lokaler Login kann weiterhin eine gesperrte Sitzung erzeugen, die keinerlei Web-Controller außer Logout erreicht. Keine Änderung an Passwort-Hashes oder Tokens.
- Verifiziert: 38 Tests/224 Assertions. CI des Vorgängercommits db1ea6b0 erfolgreich (46538060704). Authentifizierte Browserprüfung ausstehend.

## Nachtrag: Forum, Tags und Credits (01.12.2026)
- BoardCatPolicy: admin-board plus bisherige admin/owner/moderator-Rolle für Kategorieverwaltung einschließlich Sortierung. BoardThreadPolicy: create-threads, create-posts bei offenen Threads, mod-threads bei Moderation, Thread-Autor oder Moderator für Titeländerungen und Umfrageerstellung. BoardPostPolicy: create-posts plus Autor oder mod-threads; Parent-ID und versteckte Formular-IDs geprüft. Bestehende eigene Beiträge auch bei geschlossenem Thread editierbar, neue Antworten/Umfragen/Stimmen bei geschlossenem Thread abgewiesen. Threadanlage und Antwort transaktional, Moderation und Threadverschiebung getestet. Die alte create_thread-Route (vorher fehlende Methode) führt zur bestehenden Kategorieansicht mit Formular. update_vote war leer, liefert autorisiert jetzt 405, verändert keine vorhandenen Stimmen; keine neue Poll-Edit-Funktion in P01-02. Abstimmen bzw. eigene Stimme ändern bleibt möglich (create-threads wie bisher); maximal eine neue Umfrage pro Thread; leere Antworten werden nicht gespeichert; Thread-Lock verhindert konkurrierende Poll-Erstellung/Stimmen desselben Threads. Altbestand/mehrfache bestehende Votes nicht bereinigt.
- Tags und Gamecredits: create-games bleibt gemeinschaftliches Redaktionsrecht. Tag-Zieltypen game/news/resource wie zuvor, Ziele müssen existieren, Relation nicht pro Benutzer duplizieren; bestehende Mehrfachrelationen beim expliziten Entfernen einer Spiel-Tag-Zuordnung gemeinsam entfernen. Credit-Zielspiel, Nutzername und Credittyp müssen existieren; Löschung nur im korrekten Spiel. Sequenzielle Duplikate verhindert, globale Unique-Indizes und Datenbereinigung separat prüfen. Public Tag-Sortierung/NSFW bleiben P01-05/P01-06. Keine neuen DB-Migrationen.
- Verifiziert: 44 Tests/287 Assertions; 6 neue ForumAccessPolicyTest-Tests. Dev /board, /board/thread/115, /tags, /games/2759 200; geschützte Gastzugriffe 403; fehlende Kategorie 404. CI des Vorgängers 0ad830a7 erfolgreich (46540314308). Authentifizierte Browserprüfung ausstehend; GET-Schreibaktionen P01-03.
