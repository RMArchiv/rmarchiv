# P01-02 — Routeninventar und Zugriffsmatrix (2026-12-01)

Status: IN_PROGRESS. Download-/Staging-Grenzen, Registrierung, Legacy-Authentifizierung und öffentliche Profil-Kommentare aktualisiert; die Lesewege sind nach ihrem beabsichtigten Zugriff klassifiziert. Isolierte echte Browser-/Rollenabnahme bestanden; Sichtbarkeit/Datei-/Validierungsprüfungen der Folgepakete bleiben offen. Runtime-Inventar aus dev.rmarchiv.de-Container (artisan route:list --json; artisan api:routes --json): 259 Web-/Framework-Routen und 70 Dingo-API-Routen (neun nicht implementierte Developer-/CDC- sowie zwölf leere Event-Routen entfernt). Die Middleware-Spalte gibt registrierte Routen-Middleware wieder, nicht sämtliche Controller-/Gate-Prüfungen; Dingo zeigt Controller-Middleware nicht zuverlässig an. Die Klassifizierung öffentlicher Lesewege ist keine Sicherheitsfreigabe; die zugeordneten Folgeschritte bleiben verbindlich. Keine Produktionsdaten.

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
- Alle registrierten Routen sind mit ihrer beabsichtigten Zugriffsklasse versehen. Für verbleibende Sichtbarkeits-/Validierungs-/Datei-Themen und Browserprüfungen Tests in den genannten Paketen belegen; Inventar ist keine abschließende Freigabe.

## Web-Routen

| Methode | URI | Controller/Aktion | Registrierte Middleware | Aktueller Review |
|---|---|---|---|---|
| GET\|HEAD | `/` | `IndexController@index` | web | public home; per-session unread count/widgets; moderated comments excluded; escaped tag cloud; visibility/cache P01-05 |
| GET\|HEAD | `ac_award_cat/{term}` | `AutocompleteController@awardcat` | web | public autocomplete catalog metadata; visibility/filter/limit review P01-05/P01-06 |
| GET\|HEAD | `ac_award_page/{term}` | `AutocompleteController@awardpage` | web | public autocomplete catalog metadata; visibility/filter/limit review P01-05/P01-06 |
| GET\|HEAD | `ac_award_subcat/{term}` | `AutocompleteController@awardsubcat` | web | public autocomplete catalog metadata; visibility/filter/limit review P01-05/P01-06 |
| GET\|HEAD | `archive-aliases/{kind}/{id}` | `AliasController@index` | web, auth | non-banned admin-games; current parent visibility; private source/audit, no-store |
| POST | `archive-aliases/{kind}/{id}` | `AliasController@store` | web, auth, throttle:30,1,alias-curation | same gate; CSRF; parent-bound alias, revision check, transactional draft/publish/revoke and private audit |
| GET\|HEAD | `ac_developer/{term}` | `AutocompleteController@developer` | web | public autocomplete catalog metadata; visibility/filter/limit review P01-05/P01-06 |
| GET\|HEAD | `ac_faqcat/{term}` | `AutocompleteController@faqcat` | web | public autocomplete catalog metadata; visibility/filter/limit review P01-05/P01-06 |
| GET\|HEAD | `ac_games/{term}` | `AutocompleteController@game` | web | public autocomplete catalog metadata; visibility/filter/limit review P01-05/P01-06 |
| GET\|HEAD | `ac_search/{term}` | `AutocompleteController@search` | web | public visible game search metadata; shared literal SQL search, deterministic relevance, max 12, private/no-store |
| GET\|HEAD | `ac_search_new/{term?}` | `AutocompleteController@searchNew` | web | public visible game search metadata; shared literal SQL search, deterministic relevance, max 12, private/no-store |
| GET\|HEAD | `ac_tag/{term}` | `AutocompleteController@tag` | web | public autocomplete catalog metadata; visibility/filter/limit review P01-05/P01-06 |
| GET\|HEAD | `ac_user/{term}` | `AutocompleteController@user` | web | public username/ID only; search limits P01-06 |
| POST | `attachment/content/{context}` | `SubmitController@content_attachment_submit` | web, auth, throttle:30,1,image-upload | news/report/game/event/comment/list only; context create policy; own raster draft; CSRF; quota |
| POST | `attachment/message` | `SubmitController@message_attachment_submit` | web, auth, throttle:30,1,image-upload | own private message draft; CSRF; raster limits; draft quota |
| POST | `attachment/upload` | `SubmitController@attachment_submit` | web, auth, throttle:30,1,image-upload | auth; non-banned; raster <=2 MiB, max 4096 px per dimension / 4M pixels; actual MIME and decoded image; CSRF |
| GET\|HEAD | `storage/content-attachments/{filename}` | `StoredContentController@contentAttachment` | web | own unexpired draft or current news/report/game/event/comment/list reference with context policy; no-store |
| GET\|HEAD | `storage/message-attachments/{filename}` | `StoredContentController@messageAttachment` | web | own unexpired draft or current thread participant; private storage, no-store |
| GET\|HEAD | `storage/message-attachments/historical/{key}` | `StoredContentController@historicalMessageAttachment` | web | exact active original message identity and reference, current non-banned thread participant only, private no-store |
| GET\|HEAD | `storage/attachments/{filename}` | `StoredContentController@attachment` | web | public historical image URL; canonical attachments subtree; raster MIME only; no-store/nosniff |
| GET\|HEAD | `storage/resource-audio/{id}` | `StoredContentController@resourceAudio` | web, throttle 30/min | current public audio resource; bounded PCM WAV excerpt; no-store/nosniff |
| GET\|HEAD | `storage/resource-preview/{id}/{size}` | `StoredContentController@resourcePreview` | web, throttle 120/min | public recorded image resource; canonical resources subtree; bounded re-encoded PNG; no-store/nosniff |
| GET\|HEAD | `storage/resources/{filename}` | `StoredContentController@resource` | web | exact published resource path; canonical resources subtree; raster preview or attachment; no-store/nosniff |
| GET\|HEAD | `auth/oidc` | `Auth\OidcController@redirect` | web | OIDC start GET only (HEAD 405); provider/session lifecycle P01-05 |
| GET\|HEAD | `auth/oidc/callback` | `Auth\OidcController@callback` | web | OIDC callback GET only (HEAD 405); signed issuer/sub, matching UserInfo subject, nonempty one-time state/nonce, verified same-email linking, no relink or repeated role grant; full P01-05 review remains |
| GET\|HEAD | `awards` | `AwardController@index` | web | public; non-deleted award categories |
| GET\|HEAD | `awards/create` | `AwardController@create` | web, permission:create-games | create-games; GamePolicy |
| POST | `awards/gameadd` | `AwardController@gameadd_store` | web, permission:create-games | create-games; valid game/subcat/category/page relation; sequential dedup |
| GET\|HEAD | `awards/gameadd/{subcatid}` | `AwardController@gameadd` | web, permission:create-games | create-games; existing matching subcat/cat |
| POST | `awards/store/cat` | `AwardController@store_cat` | web, permission:create-games | create-games; existing non-deleted page; year/month validation |
| POST | `awards/store/page` | `AwardController@store_page` | web, permission:create-games | create-games; validated title and HTTP(S) URL |
| POST | `awards/store/subcat` | `AwardController@store_subcat` | web, permission:create-games | create-games; matching existing page/category; valid title |
| GET\|HEAD | `awards/{awardid}` | `AwardController@show` | web | public; existing non-deleted category |
| GET\|HEAD | `banuser/{userid}` | `UserBanController@show` | web, permission:admin-user | admin-user; UserPolicy moderate; protected target |
| POST | `banuser/{userid}/ban` | `UserBanController@ban` | web, permission:admin-user | admin-user; target hierarchy; duration and reason validated; lock |
| POST | `banuser/{userid}/unban` | `UserBanController@unban` | web, permission:admin-user | admin-user; target hierarchy; lock |
| GET\|HEAD | `board` | `BoardController@index` | web | public read |
| GET\|HEAD | `board/search` | `BoardController@search` | web, throttle | public bounded forum search, optional existing category, private/no-store, no read-marker mutation |
| GET\|HEAD | `board/cat/{catid}` | `BoardController@show_cat` | web | public; category must exist |
| GET\|HEAD | `board/cat/{catid}/thread/create` | `BoardController@create_thread` | web, permission:create-threads | create-threads; category exists; redirect to existing form |
| POST | `board/cat/{catid}/{direction}` | `BoardController@order_cat` | web, permission:admin-board | admin-board + admin/owner/moderator; exact direction; POST + CSRF; GET/HEAD 405 |
| DELETE | `board/cat/{catid}` | `BoardController@delete_cat` | web, permission:admin-board | admin-board + non-banned admin/owner/moderator; explicit confirmation, transaction and empty category only; CSRF; GET/HEAD retain read contract |
| GET\|HEAD | `board/create` | `BoardController@create_cat` | web, permission:admin-board | admin-board + admin/owner/moderator |
| POST | `board/create` | `BoardController@store_cat` | web, permission:admin-board | admin-board + admin/owner/moderator; valid inputs |
| POST | `board/thread/create` | `BoardController@store_thread` | web, permission:create-threads | create-threads; valid category/title/body; transaction |
| POST | `board/thread/vote/add` | `BoardController@add_vote` | web, permission:create-threads | create-threads; open thread; scoped poll/answer; own vote only |
| POST | `board/thread/{id}/move` | `BoardController@thread_move` | web, permission:mod-threads | mod-threads; valid destination; thread/post transaction |
| POST | `board/thread/{id}/switchclosestate/{state}` | `BoardController@thread_close_switch` | web, permission:mod-threads | mod-threads; state 0/1; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `board/subscriptions` | `BoardController@subscriptions` | web, auth | non-banned owner-only list and unread links, no-store, no read-state writes |
| POST | `board/thread/{threadid}/subscription` | `BoardController@subscribe` | web, auth, throttle | own idempotent subscription, existing public topic on add, CSRF |
| GET\|HEAD | `board/thread/{threadid}` | `BoardController@show_thread` | web | public; thread exists; read tracker only own user; empty page 404; read marker only on displayed nonempty GET page |
| POST | `board/thread/{threadid}` | `BoardController@store_post` | web, permission:create-posts | create-posts; open thread; category relation; transaction |
| POST | `board/thread/{threadid}/reaction/{postid}` | `BoardController@react` | web, auth, throttle | own desired helpful state; add requires reply policy, withdrawal allowed after closure; locked scoped post, CSRF |
| GET\|HEAD | `board/thread/{threadid}/edit/{postid}` | `BoardController@post_edit` | web, permission:create-posts | create-posts + author/mod-threads; parent scope |
| POST | `board/thread/{threadid}/edit/{postid}` | `BoardController@post_update` | web, permission:create-posts | create-posts + author/mod-threads; URL/body IDs; thread rename author/mod |
| GET\|HEAD | `board/thread/{threadid}/vote/create` | `BoardController@create_vote` | web, permission:create-threads | create-threads + thread owner/mod; open thread; one poll |
| POST | `board/thread/{threadid}/vote/store` | `BoardController@store_vote` | web, permission:create-threads | create-threads + thread owner/mod; valid answer strings; transaction; one poll |
| POST | `board/thread/{threadid}/vote/update` | `BoardController@update_vote` | web, permission:create-threads | owner/mod + create-threads; formerly empty; explicit 405; no mutation |
| GET\|HEAD | `captcha/api/{config?}` | `Mews\Captcha\CaptchaController@getCaptchaApi` | web | public CAPTCHA challenge; session/cache only; config/rate limits P01-05/P01-06 |
| GET\|HEAD | `captcha/{config?}` | `Mews\Captcha\CaptchaController@getCaptcha` | web | public CAPTCHA challenge; session/cache only; config/rate limits P01-05/P01-06 |
| GET\|HEAD | `cdc` | `CDCController@index` | web | public read |
| POST | `cdc` | `CDCController@store` | web | admin-cdc; exact game title/subtitle; own attribution; sequential dedup |
| GET\|HEAD | `cdc/create` | `CDCController@create` | web | admin-cdc |
| GET\|HEAD | `cdc/success/{gameid}` | `MsgBoxController@cdc_add` | web | public static success view/redirect; no mutation; target validation P01-06 |
| POST | `comment` | `CommentController@add` | web, permission:create-news-comments\|create-game-comments | create-game-comments OR create-news-comments; target exists/view allowed; one active vote per user |
| POST | `comment/delete/{comment_id}` | `CommentController@delete` | web, permission:admin-comments | admin-comments; validated reason; hide and recalc game counters |
| POST | `comment/restore/{comment_id}` | `CommentController@restore` | web, permission:admin-comments | admin-comments; restore and recalc game counters |
| GET\|HEAD | `comment/success/{type}/{id}` | `MsgBoxController@comment_add` | web | public status view; existing permitted CommentTarget, private draft/event 404 |
| POST | `data/off` | `TestController@off` | web, permission:admin-user | admin-user; isolated synthetic test environment only; POST + CSRF; GET/HEAD 405 |
| POST | `data/on` | `TestController@on` | web, permission:admin-user | admin-user; isolated synthetic test environment only; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `data/onoff` | `TestController@onoff` | web, permission:admin-user | admin-user; isolated synthetic test environment only; no-store, read-only |
| GET\|HEAD | `datenschutz` | `Closure` | web | public static view; no domain mutation |
| GET\|HEAD | `developer` | `DeveloperController@index` | web | public read; sorting/legacy scope pending P01-05/06 |
| GET\|HEAD | `developer/index/{orderby?}/{direction?}` | `DeveloperController@index` | web | public read; sorting/legacy scope pending P01-05/06 |
| GET\|HEAD | `developer/{developer}` | `DeveloperController@show` | web | public; existing non-deleted developer; sorting/visibility P01-05/06 |
| GET\|HEAD | `developer/{id}/{orderby?}/{direction?}` | `DeveloperController@show` | web | public; existing non-deleted developer; sorting/visibility P01-05/06 |
| GET\|HEAD | `discover/random` | `IndexController@random` | web | public read-only redirect to a currently visible game not excluded from home; NSFW opt-in; catalog fallback; private/no-store/noindex; no new content mutation |
| GET\|HEAD | `easyrpg/download/{hash}` | `GameFileController@downloadHash` | web | public SHA-1 hash only with at least one active non-forbidden file of non-banned game; canonical hash path; NSFW P01-05 |
| POST | `easyticket/storeconsole` | `EasyTicketController@store_consolelog` | web, auth | auth; previously empty/missing argument; explicit 501 |
| GET\|HEAD | `events` | `EventController@index` | web, permission:admin-user | admin-user; EventPolicy viewAny |
| POST | `events` | `EventController@store` | web, permission:admin-user | admin-user; EventPolicy create; validation and transaction |
| GET\|HEAD | `events/create` | `EventController@create` | web, permission:admin-user | admin-user; EventPolicy create |
| GET\|HEAD | `events/register/{eventid}` | `EventController@register` | web, permission:admin-user | admin-user; own registration |
| POST | `events/register/{eventid}` | `EventController@register_store` | web, permission:admin-user | admin-user; own registration; time window and capacity; lock and dedup |
| GET\|HEAD | `events/{id}` | `EventController@show` | web, permission:admin-user | admin-user; EventPolicy view; valid event/settings |
| PUT | `events/{id}` | `EventController@update` | web, permission:admin-user | admin-user; EventPolicy update; valid dates/capacity; transaction |
| GET\|HEAD | `events/{id}/edit` | `EventController@edit` | web, permission:admin-user | admin-user; EventPolicy update |
| GET\|HEAD | `faq` | `FaqController@index` | web | public read |
| POST | `faq` | `FaqController@store` | web, permission:create-faq | create-faq; validated title/category/Markdown; own attribution |
| GET\|HEAD | `faq/create` | `FaqController@create` | web, permission:create-faq | create-faq; non-banned |
| POST | `faq/{id}` | `FaqController@update` | web, permission:create-faq | create-faq; validated payload; existing FAQ |
| GET\|HEAD | `faq/{id}/edit` | `FaqController@edit` | web, permission:create-faq | create-faq; existing FAQ |
| GET\|HEAD | `games` | `GameController@index` | web | public catalog visibility and validated filters; list/grid preference cookie on explicit GET only; private/no-store; no account or archive mutation |
| POST | `games` | `GameController@store` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/create` | `GameController@create` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/download/{id}/{ts?}` | `GameFileController@download` | web | public download policy; active file and non-banned game; canonical archive path; valid timestamp; GET-only counters; NSFW/signatures P01-05/P01-04 |
| GET\|HEAD | `games/index/{orderby?}/{direction?}` | `GameController@index` | web | same public catalog scope, filters, validated ordering and presentation preference as /games |
| GET\|HEAD | `games/random/{orderby?}/{direction?}` | `GameController@random` | web | public read-only redirect using the same current validated filters and visibility as the catalog; entire result set; filtered catalog fallback; private/no-store/noindex |
| POST | `games/restoregamefile/{gamefileid}` | `GameFileController@restore` | web | GamesFilePolicy moderate; admin/owner; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `games/success/{id}` | `MsgBoxController@game_add` | web | public static success view/redirect; no mutation; target validation P01-06 |
| GET\|HEAD | `games/{gameid}/screenshot/create/{screenid}` | `ScreenshotController@create` | web, permission:create-game-screenshots | create-game-screenshots; existing game; slot 1–16 |
| GET\|HEAD | `games/{gameid}/screenshot/show/{screenid}/{full?}` | `ScreenshotController@show` | web | public existing screenshot/fallback; writes derived thumbnail cache; storage path and visibility boundaries P01-04/P01-05 |
| GET\|HEAD | `games/{gameid}/screenshot/preview/{screenid}/{size}` | `ScreenshotController@preview` | web | current GameVisibility for every request; fixed slot 1–16 and size 240/480/960; canonical screenshot path, bounded single raster, private/no-store; no stored derivative or source mutation |
| POST | `games/{gameid}/screenshot/upload/{screenid}` | `ScreenshotController@upload` | web, permission:create-game-screenshots, throttle:30,1,image-upload | create-game-screenshots; existing game; slot 1–16; bounded decoded PNG; serialized transactional slot replacement; preserve previous bytes |
| GET\|HEAD | `games/{game}` | `GameController@show` | web | GamePolicy (create/update/delete/changeVisibility); public index/show; existing game only, view telemetry GET only |
| PUT\|PATCH | `games/{game}` | `GameController@update` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| DELETE | `games/{game}` | `GameController@destroy` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/{game}/edit` | `GameController@edit` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `games/{id}/credit` | `UserCreditsController@store` | web, permission:create-games | create-games; valid game/user/credit type; dedup normal requests |
| POST | `games/{id}/credit/{credit_id}/delete` | `UserCreditsController@destroy` | web, permission:create-games | create-games; credit belongs to game; POST + CSRF; GET/HEAD 405 |
| DELETE | `games/{id}/delete` | `GameController@destroy` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `games/{id}/developer` | `GameController@store_developer` | web, permission:create-games | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `games/{id}/developer/delete` | `GameController@destroy_developer` | web, permission:create-games | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/{id}/edit` | `GameController@edit` | web, permission:create-games | GamePolicy (create/update/delete/changeVisibility); public index/show |
| GET\|HEAD | `games/{id}/gamefiles` | `GameFileController@create` | web | GamePolicy update; validated date/version/filetype/language; owner+game+extension-bound staging for POST |
| GET\|HEAD | `preservation/lost-games/{game}/reviews` | `LostGameRecoveryReviewController@index` | web, auth, throttle | default-off, fresh admin/owner, public game scope, private bounded candidates/history, no-store |
| POST | `preservation/lost-games/{game}/reviews` | `LostGameRecoveryReviewController@propose` | web, auth, throttle | default-off, CSRF, explicit confirmation, active revision and exact hint/source binding, fresh staff |
| POST | `preservation/lost-games/{game}/reviews/{review}` | `LostGameRecoveryReviewController@review` | web, auth, throttle | default-off, CSRF, independent approval or rejection, evidence recheck, atomic state transition |
| GET\|HEAD | `preservation/lost-games/{game}/hint` | `LostGameRecoveryHintController@create` | web, auth, throttle | default-off, non-banned member, active public search only, own submission existence, private no-store |
| POST | `preservation/lost-games/{game}/hint` | `LostGameRecoveryHintController@store` | web, auth, throttle | default-off, CSRF, explicit confirmation, active revision, bounded plain text, one per account/search, no status change |
| GET\|HEAD | `preservation/lost-games/{game}/hints` | `LostGameRecoveryHintController@index` | web, auth, throttle | default-off, fresh admin/owner, public game scope, private bounded hint list, no-store |
| GET\|HEAD | `preservation/lost-games` | `LostGameModerationController@index` | web, auth, throttle | default-off, fresh admin/owner, public game scope, private current-state queue, no-store |
| GET\|HEAD | `preservation/lost-games/{game}` | `LostGameModerationController@show` | web, auth, throttle | default-off, fresh admin/owner, public game scope, bounded private history, no-store |
| POST | `preservation/lost-games/{game}` | `LostGameModerationController@transition` | web, auth, throttle | default-off, CSRF, explicit confirmation, fresh admin/owner, revision lock, independent review, no-store |
| GET\|HEAD | `preservation/review-queue` | `ArchiveReviewQueueController@index` | web, auth, throttle | fresh admin/owner, catalog visibility, fixed filters, private receipt/evidence presence only, no-store |
| GET\|HEAD | `preservation/duplicates` | `ArchiveDuplicatesController@index` | web, auth, throttle | admin/owner, visible games, fresh receipts, private paginated review, no-store, no public hashes |
| POST | `preservation/duplicates/{left}/{right}/review` | `ArchiveDuplicatesController@review` | web, auth, throttle | admin/owner, fresh evidence, revision and explicit confirmation, append-only audit, CSRF, no deletion/merging |
| GET\|HEAD | `preservation/games/{game}` | `ArchiveStatusController@show` | web, auth, throttle | admin/owner, fresh visibility policy, internal checklist, private no-store, no source payload |
| GET\|HEAD | `preservation/games/{game}/sources` | `ArchiveProvenanceController@index` | web, auth, throttle | admin/owner, game visibility and source/file binding, private paginated provenance history, no-store |
| GET\|HEAD | `preservation/games/{game}/sources/create` | `ArchiveProvenanceController@create` | web, auth, throttle | admin/owner, game visibility and source/file binding, private form, no-store |
| POST | `preservation/games/{game}/sources` | `ArchiveProvenanceController@store` | web, auth, throttle | admin/owner, game visibility and source/file binding, record pending private evidence, CSRF, no-store |
| GET\|HEAD | `preservation/games/{game}/sources/{source}/correct` | `ArchiveProvenanceController@correct` | web, auth, throttle | admin/owner, game visibility and source/file binding, private correction form, no-store |
| POST | `preservation/games/{game}/sources/{source}/correct` | `ArchiveProvenanceController@replace` | web, auth, throttle | admin/owner, game visibility and source/file binding, confirmed successor and withdrawal, revision, CSRF, no-store |
| POST | `preservation/games/{game}/sources/{source}/review` | `ArchiveProvenanceController@review` | web, auth, throttle | admin/owner, game visibility and source/file binding, independent reviewer, revision, CSRF, no-store |
| POST | `preservation/games/{game}/sources/{source}/withdraw` | `ArchiveProvenanceController@withdraw` | web, auth, throttle | admin/owner, game visibility and source/file binding, confirmed withdrawal, revision, CSRF, no-store |
| POST | `games/{id}/gamefiles` | `GameFileController@store` | web, permission:create-games | GamePolicy update; validated date/version/filetype/language; owner+game+extension-bound staging for POST |
| POST | `games/{id}/gamefiles/delete/{fileid}` | `GameFileController@destroy` | web, permission:admin-games | authorized logical withdrawal; game/file relation; original preserved; audit; CSRF |
| POST | `games/{id}/gamefiles/restore/{fileid}` | `GameFileController@restoreWithdrawn` | web, permission:admin-games | authorized withdrawn record only; canonical nonempty original; existing moderation unchanged; audit; CSRF |
| GET\|HEAD | `games/{id}/gamefiles/edit/{gamefileid}` | `GameFileController@edit` | web, permission:create-games | GamesFilePolicy update; matching game/file |
| POST | `games/{id}/gamefiles/edit/{gamefileid}/update` | `GameFileController@update` | web, permission:create-games | GamesFilePolicy update/moderate; matching game/file; validated metadata; own scoped upload; previous archive retained |
| POST | `games/{id}/gamefiles/upload` | `FineUploaderController@endpoint` | web, permission:create-games, throttle:10,1,staged-upload | create-games; existing game; private staging bound to uploader+game+extension; bounded content/size and pending-storage limits |
| POST | `games/{id}/visibility` | `GameController@change_visibility` | web | GamePolicy (create/update/delete/changeVisibility); public index/show |
| POST | `gameupload` | `LegacyUploadController@upload` | web, permission:create-games, throttle:120,1,legacy-upload | create-games; private owner storage; 20 MiB/128 parts per job, 16 jobs per owner/256 total under global lock |
| DELETE | `gameupload/delete/{uuid}` | `LegacyUploadController@delete` | web, permission:create-games | create-games; server UUID must match logical target, private bounded regular-file layout; no link/unknown-file cleanup |
| GET\|HEAD | `gameupload/session` | `LegacyUploadController@session` | web, permission:create-games | create-games; per-owner storage; upload limits |
| GET\|HEAD | `gameupload/thumbnail/{uuid}` | `LegacyUploadController@thumbnail` | web, permission:create-games | create-games; per-owner storage; upload limits |
| GET\|HEAD | `gratz` | `Closure` | web | public static view; no domain mutation |
| GET\|HEAD | `history/game/{id}` | `HistoryController@index` | web | public change-field names for existing game; no raw activity payload; missing game 404; visibility P01-05 |
| GET\|HEAD | `impressum` | `Closure` | web | public static view; no domain mutation |
| GET\|HEAD | `langeliste` | `HomeController@index` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `lists/export` | `UserListController@export` | web, auth, throttle | own collections only, private no-store, no target account parameter |
| GET\|HEAD | `lists/create` | `UserListController@create` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| POST | `lists/create` | `UserListController@store` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| POST | `lists/delete/{listid}` | `UserListController@delete` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists; POST + CSRF |
| POST | `lists/{listid}/visibility` | `UserListController@visibility` | web, auth, throttle | Owner only; explicit public confirmation; private lists hidden; CSRF |
| POST | `lists/{listid}/add_game/{gameid}` | `UserListController@add_game` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists; POST + CSRF |
| POST | `lists/{listid}/delete/game/{itemid}` | `UserListController@delete_game` | web, auth | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists; POST + CSRF |
| GET\|HEAD | `lists/{userid}` | `UserListController@index` | web | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists; existing owner, delete modal uses policy |
| GET\|HEAD | `lists/{userid}/show/{listid}` | `UserListController@show` | web | UserListPolicy (update/delete); create/store auth, store ban guard; show owner URL check; public lists |
| GET\|HEAD | `login` | `Auth\LoginController@showLoginForm` | web, App\Http\Middleware\RedirectIfAuthenticated | guest middleware; Laravel authentication trait; lifecycle/validation/session tests P01-05 |
| POST | `login` | `Auth\LoginController@login` | web, App\Http\Middleware\RedirectIfAuthenticated | guest middleware; Laravel authentication trait; lifecycle/validation/session tests P01-05 |
| GET\|HEAD | `logo/admin` | `LogoController@admin` | web, permission:admin-games | admin-games; active logos |
| POST | `logo/admin/delete/{id}` | `LogoController@delete` | web, permission:admin-games | admin-games; soft-delete; cache invalidation; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `logo/get/{id}` | `LogoController@show_logo` | web | public active logo; missing 404; file path checks P01-04 |
| GET\|HEAD | `logo/vote` | `LogoController@vote_get` | web, auth | auth; only active logos not voted by user |
| POST | `logo/vote/{userid}` | `LogoController@vote_add` | web, auth | auth; existing active logo; 0/1; own single vote under lock |
| POST | `logout` | `Auth\LoginController@logout` | web | session logout; POST + CSRF; GET/HEAD 405; lifecycle tests P01-05 |
| GET\|HEAD | `maker/{makerid}/{orderby?}/{direction?}` | `MakerController@show` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `makers/{orderby?}/{direction?}` | `MakerController@index` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `messages` | `MessagesController@index` | web, auth | auth; active participants only; private no-store |
| POST | `messages` | `MessagesController@store` | web, auth | auth; existing non-banned recipients, no self, max 50; transaction |
| GET\|HEAD | `messages/create` | `MessagesController@create` | web, auth | auth; validated recipients/preselect; private no-store |
| GET\|HEAD | `messages/{id}` | `MessagesController@show` | web, auth | auth; active participant only, 404 otherwise; private no-store; own read marker only on displayed nonempty GET page |
| PUT | `messages/{id}` | `MessagesController@update` | web, auth | auth; active participant only, 404 otherwise; reply/recipient validation; transaction; existing invitation semantics |
| GET\|HEAD | `missing/lost-games` | `LostGameRegisterController@index` | web, throttle | default-off candidate, latest independently approved search or source-bound recovery, current public scope and stored evidence guard, no audit data, no-store |
| GET\|HEAD | `missing/{orderby?}/{direction?}` | `MissingController@index` | web | public catalog gap overview; scoped visibility and fixed predicates; no domain mutation |
| GET\|HEAD | `missing/gamedesc/{orderby?}/{direction?}` | `MissingController@index_gamedesc` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `missing/gamefiles/{orderby?}/{direction?}` | `MissingController@index_gamefiles` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `missing/gamescreens/{orderby?}/{direction?}` | `MissingController@index_gamescreens` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `missing/notags/{orderby?}/{direction?}` | `MissingController@index_notags` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `news` | `NewsController@index` | web | published plus own drafts; moderator sees drafts |
| POST | `news` | `NewsController@store` | web | authenticated non-banned author; validated content; draft |
| GET\|HEAD | `news/create` | `NewsController@create` | web | authenticated non-banned author |
| POST | `news/{id}/approve/{approve}` | `NewsController@approve` | web, permission:approve-news | admin/owner/moderator + approve-news; 0/1 only; POST + CSRF; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `news/{news}` | `NewsController@show` | web | published or author/moderator; unauthorized draft 404 |
| PUT\|PATCH | `news/{news}` | `NewsController@update` | web | admin/owner/moderator; validated content; cache invalidate |
| DELETE | `news/{news}` | `NewsController@destroy` | web | admin/owner/moderator; cache invalidate |
| GET\|HEAD | `news/{news}/edit` | `NewsController@edit` | web | admin/owner/moderator |
| POST | `password/email` | `Auth\ForgotPasswordController@sendResetLinkEmail` | web, App\Http\Middleware\RedirectIfAuthenticated | guest; Laravel reset-email trait; delivery/rate-limit/lifecycle P01-05 |
| GET\|HEAD | `password/reset` | `Auth\ForgotPasswordController@showLinkRequestForm` | web, App\Http\Middleware\RedirectIfAuthenticated | guest; Laravel password-reset trait; lifecycle P01-05 |
| POST | `password/reset` | `Auth\ResetPasswordController@reset` | web, App\Http\Middleware\RedirectIfAuthenticated | guest; Laravel password-reset trait; lifecycle P01-05 |
| GET\|HEAD | `password/reset/{token}` | `Auth\ResetPasswordController@showResetForm` | web, App\Http\Middleware\RedirectIfAuthenticated | guest; Laravel reset form; token verification/lifecycle P01-05 |
| GET\|HEAD | `player/{gamefileid}/games/default/index.json` | `Player2kController@deliver_indexjson` | web, auth | auth; play; matching index; bounded 20000 rows/8 MiB key bytes, shared player read slots; visibility P01-05 |
| GET\|HEAD | `player/{gamefileid}/games/default/rtp/{filename}` | `Player2kController@deliver_rtp` | web, auth | auth; play; basename and existing file; symlink boundaries P01-04 |
| GET\|HEAD | `player/{gamefileid}/games/default/{fileid}` | `Player2kController@deliver_files` | web, auth | auth; play; index belongs to file; ZIP/path limits and shared player read slots P01-04 |
| GET\|HEAD | `player/{gamefileid}/play` | `Player2kController@index` | web, auth | auth; GamesFilePolicy play; active non-forbidden file with game |
| GET\|HEAD | `playermv/{gamefileid}/play` | `PlayerMvController@index` | web, auth | auth; play; GET-only launch; trusted shell, feature gate; no archived HTML in parent |
| POST | `mv-player/{gamefileid}/resource` | `PlayerMvController@resource` | auth; CSRF; throttle:600,1 | header-bound current launch/session/file/generation; inert bounded archive bytes; no URL capability or CORS |
| POST | `mv-player/{gamefileid}/saves` | `PlayerMvController@loadSaves` | web, auth, throttle:60,1 | current session and scoped bridge capability; own save data only; CSRF; no-store |
| POST | `mv-player/{gamefileid}/saves/{slot}` | `PlayerMvController@saveSlot` | web, auth, throttle:60,1 | current session and scoped bridge capability; own file/slot; CSRF and existing size limit |
| GET\|HEAD | `playermv/{gamefileid}/{filename}` | `PlayerMvController@deliver` | web, auth | auth; play; matching index and path; inert legacy byte download, nosniff and attachment |
| GET\|HEAD | `playtime` | `PlaytimeController@index` | web, auth, throttle | enabled; own visible game aggregates, bounded search/sort/pagination, private no-store, otherwise 501 |
| GET\|HEAD | `playtime/game/{game_id}` | `PlaytimeController@show` | web, auth, throttle | auth; feature enabled, own visible game, read-only form, private no-store, otherwise 501 |
| GET\|HEAD | `playtime/game/{game_id}/add` | `PlaytimeController@add` | web, auth, throttle | auth; feature enabled, own visible game, read-only form, private no-store, otherwise 501 |
| POST | `playtime/game/{game_id}/store` | `PlaytimeController@store` | web, auth, throttle | auth; POST + CSRF; feature enabled, validated own absolute correction with revision, private no-store, otherwise 501; GET/HEAD 405 |
| GET\|HEAD | `playtime/data/games/{game}` | `PlaytimeDataController@show` | web, auth, throttle | enabled; own manual/automatic totals, visible game, JSON, no-store |
| GET\|HEAD | `playtime/data/export` | `PlaytimeDataController@export` | web, auth, throttle | own private time export also when tracking disabled, confirmed intervals per session when available, no replay IDs or catalog metadata, no-store |
| GET\|HEAD | `playtime/data/privacy` | `PlaytimeDataController@privacy` | web, auth, throttle | own current deletion generation, also when collection disabled, no-store |
| POST | `playtime/data/privacy/erase` | `PlaytimeDataController@erase` | web, auth, throttle | own full deletion, explicit confirmation and generation, CSRF, no-store |
| GET\|HEAD | `playtime/privacy` | `PlaytimePrivacyController@show` | web, auth, throttle | own privacy form, available when tracking disabled, no-store |
| POST | `playtime/privacy/erase` | `PlaytimePrivacyController@erase` | web, auth, throttle | own confirmed deletion, generation, CSRF, no-store |
| POST | `playtime/privacy/community` | `CommunityPlaytimeConsentController@store` | web, auth, throttle | own versioned consent/revocation, CSRF, generation/revision, grant gated, private no-store |
| POST | `playtime/data/games/{game}/manual` | `PlaytimeDataController@manual` | web, auth, throttle | enabled; own absolute correction, revision, JSON, CSRF, no-store |
| POST | `playtime/data/sessions/start` | `PlaytimeDataController@start` | web, auth, throttle | EasyRPG and session flags; account/session/file launch capability, play policy, JSON, CSRF, no-store |
| POST | `playtime/data/sessions/event` | `PlaytimeDataController@event` | web, auth, throttle | EasyRPG and session flags; launch capability, own exact file/session, sequence, generation, JSON, CSRF, no-store |
| POST | `playtime/data/sessions/close` | `PlaytimeDataController@close` | web, auth, throttle | EasyRPG and session flags; launch capability, own exact file/session, generation, terminal no-credit teardown, JSON, CSRF, no-store; native unload beacon may carry CSRF and launch capability in exact JSON body instead of headers |
| POST | `playtime/data/mv/{file}/start` | `PlaytimeDataController@mvStart` | web, auth, throttle | tracking opt-in flags; current MV runtime bridge/account/session/file, CSRF, own start, no-store |
| POST | `playtime/data/mv/{file}/event` | `PlaytimeDataController@mvEvent` | web, auth, throttle | tracking opt-in flags; current MV runtime bridge/account/session/file, CSRF, own session bound to file, no-store |
| POST | `playtime/data/mv/{file}/close` | `PlaytimeDataController@mvClose` | web, auth, throttle | zero-credit close, current runtime bridge/account/session/file/generation, header or exact CSRF beacon JSON, no-store |
| GET\|HEAD | `reference` | `Closure` | web, permission:admin-user | admin-user middleware; static reference; authenticated live check pending |
| GET\|HEAD | `register` | `Auth\RegisterController@showRegistrationForm` | web, App\Http\Middleware\RedirectIfAuthenticated | guest; native form with image CAPTCHA or operator-reviewed assisted registration mode; no public invitation issuance |
| POST | `register` | `Auth\RegisterController@register` | web, App\Http\Middleware\RedirectIfAuthenticated, throttle:10,1,local-registration (controller) | guest; validated CAPTCHA or private one-use email-bound invitation, honeypot and typed fields; atomic account/settings/ordinary user role by name; unsafe/missing role 503; new password 8–72 bytes |
| GET\|HEAD | `reported/comments` | `ReportController@reported_comments` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| POST | `reported/comments/{id}/note` | `ReportController@update_report_note` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| POST | `reported/comments/{id}/status` | `ReportController@update_report_status` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| GET\|HEAD | `reports` | `ReportController@index_user` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games |
| GET\|HEAD | `reports/add/game/{gameid}` | `ReportController@create_game_report` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games |
| POST | `reports/add/game/{gameid}` | `ReportController@store_game_report` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games |
| POST | `reports/close/{id}` | `ReportController@close_ticket` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; POST + CSRF; GET/HEAD 405 |
| POST | `reports/content` | `ReportController@store_content_report` | web, auth | auth; moderation types via UserReportPolicy; own report creation |
| POST | `reports/open/{id}` | `ReportController@open_ticket` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; POST + CSRF; GET/HEAD 405 |
| POST | `reports/remark/{id}` | `ReportController@remark_ticket` | web | auth; UserReportPolicy: create, owner read, game moderation admin-games; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `resources` | `ResourceController@index` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| POST | `resources/create` | `ResourceController@create_steps` | web, permission:create-games | create-games; step/type/input validation |
| GET\|HEAD | `resources/create` | `ResourceController@create` | web, permission:create-games | create-games |
| POST | `resources/create/store` | `ResourceController@store` | web, permission:create-games | create-games; validated type/step/URL or UUID/ext; only own resource-staging UUID can be consumed |
| GET\|HEAD | `resources/gfx` | `ResourceController@index_gfx` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| GET\|HEAD | `resources/gfx/{cat}` | `ResourceController@index_gfx_cat` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| GET\|HEAD | `resources/scripts` | `ResourceController@index_scripts` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| GET\|HEAD | `resources/scripts/{cat}` | `ResourceController@index_scripts_cat` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| GET\|HEAD | `resources/sfx` | `ResourceController@index_sfx` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| GET\|HEAD | `resources/sfx/{cat}` | `ResourceController@index_sfx_cat` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| GET\|HEAD | `resources/tools` | `ResourceController@index_tools` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| GET\|HEAD | `resources/tools/{cat}` | `ResourceController@index_tools_cat` | web | public resource catalog; category/sort validation P01-06; file/visibility P01-04/P01-05 |
| POST | `resources/upload` | `FineUploaderController@endpoint` | web, permission:create-games, throttle:10,1,staged-upload | create-games; private staging bound to uploader+resources+extension; bounded content/size and pending-storage limits |
| GET\|HEAD | `resources/{type}/{cat}/{id}` | `ResourceController@show` | web | public; exact type/category/id; deleted comments excluded |
| POST | `savegame/manager/save/upload` | `SavegameManagerController@store` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/manager` | `SavegameManagerController@index` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/manager/game/{gamefile_id}` | `SavegameManagerController@show` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| POST | `savegames/manager/save/{savegame_id}/delete` | `SavegameManagerController@delete` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `savegames/manager/save/{savegame_id}/download` | `SavegameManagerController@download` | web, auth | auth; owner scoped; GamesSavegamePolicy; invalid IDs 404 |
| GET\|HEAD | `savegames/{gamefileid}` | `SavegameController@api_load` | web, auth | auth; own slots only; file exists; payload validation |
| POST | `savegames/{gamefileid}` | `SavegameController@api_save` | web, auth | auth; own slots only; file exists; payload validation |
| POST | `savegames/{gamefileid}/{slot}` | `SavegameController@api_save_slot` | web, auth | auth; own slots only; file exists; payload validation |
| GET\|HEAD | `screenshot/upload/success/{gameid}` | `MsgBoxController@screenshot_add` | web | public static success view/redirect; no mutation; target validation P01-06 |
| GET\|HEAD | `search` | `SearchController@index` | web | public search form/redirect; no catalog mutation; parameter allowlist P01-06 |
| POST | `search` | `SearchController@search` | web | public search form/redirect; no catalog mutation; parameter allowlist P01-06 |
| GET\|HEAD | `search/{orderby?}/{direction?}/{query?}` | `SearchController@index` | web | public catalog search; shared current visibility and literal bound matching, relevance or validated legacy sort, private/no-store; no domain mutation |
| POST | `shoutbox` | `ShoutboxController@store` | web, permission:create-shoutbox | create-shoutbox; validated text/HTML length; own attribution |
| GET\|HEAD | `shoutbox` | `ShoutboxController@index` | web | public read; historical output review P01-05 |
| GET\|HEAD | `robots.txt` | `RobotsController` | web | public crawler policy; DEV disallow, no-store; production only on configured public host |
| GET\|HEAD | `design-system` | `DesignSystemController` | web | DEV origin and DEV host only; read-only localized component examples, production 404 |
| GET\|HEAD | `sitemap` | `SitemapController@index` | web | public sitemap URLs; approved news only for news sitemap; visibility/SEO P01-05/P01-06 |
| GET\|HEAD | `sitemap/board` | `SitemapController@board` | web | public sitemap URLs; approved news only for news sitemap; visibility/SEO P01-05/P01-06 |
| GET\|HEAD | `sitemap/developer` | `SitemapController@developer` | web | public sitemap URLs; approved news only for news sitemap; visibility/SEO P01-05/P01-06 |
| GET\|HEAD | `sitemap/games` | `SitemapController@games` | web | public sitemap URLs; approved news only for news sitemap; visibility/SEO P01-05/P01-06 |
| GET\|HEAD | `sitemap/news` | `SitemapController@news` | web | public sitemap URLs; approved news only for news sitemap; visibility/SEO P01-05/P01-06 |
| GET\|HEAD | `sitemap/users` | `SitemapController@users` | web | public sitemap URLs; approved news only for news sitemap; visibility/SEO P01-05/P01-06 |
| GET\|HEAD | `staff/archive` | `StaffArchiveController@index` | web | non-banned admin or owner only via controller GameVisibility gate, guest/member 404; private QA game/developer inventory, bounded filter and pagination, no-store/noindex/no-referrer; no API route or mutation |
| GET\|HEAD | `stats` | `StatisticsController@show` | web | public aggregate archive statistics; visibility/performance P01-05/P01-07 |
| GET\|HEAD | `submit` | `SubmitController@index` | web, auth | auth |
| GET\|HEAD | `submit/logo` | `SubmitController@logo_index` | web, auth | auth |
| POST | `submit/logo` | `SubmitController@logo_add` | web, auth, throttle:30,1,image-upload | auth; bounded decoded raster; title; DB persistence and failure compensation |
| GET\|HEAD | `submit/logo/success` | `MsgBoxController@submit_logo` | web | public static success view/redirect; no mutation; target validation P01-06 |
| GET\|HEAD | `admin/genre-taxonomy` | `GenreTaxonomyController@index` | web, auth | non-banned admin-games; private bounded taxonomy overview; no writes |
| POST | `admin/genre-taxonomy` | `GenreTaxonomyController@store` | web, auth, throttle:30,1,genre-taxonomy | same gate; CSRF; explicit confirmation, schema/revision lock and cycle/depth checks |
| GET\|HEAD | `tags` | `TaggingController@index` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| POST | `tags/create` | `TaggingController@store` | web, permission:create-games | create-games; allowlisted type and existing target; unpublished news denied; dedup normal requests |
| POST | `tags/delete/game/{gameid}/{tagid}` | `TaggingController@delete_gametag` | web, permission:create-games | create-games; existing game+tag relation; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `tags/game/{id}/{orderby?}/{direction?}` | `TaggingController@showGames` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| GET\|HEAD | `tags/{orderby?}/{direction?}` | `TaggingController@index` | web | public catalog listing; visibility/parameter validation P01-05/P01-06; no domain mutation |
| POST | `tako/downlbla` | `GameFileController@download_wo_count` | web, throttle:60,1 | gated machine-only personal Backup bearer; exact 64 lowercase hex, SHA256 and hash_equals, fresh direct grant and active account; active permitted archive ID, no arbitrary filename or counter; successful authorization updates last-used |
| GET\|HEAD | `test` | `TestController@index` | web, permission:admin-user | admin-user; minimal status, no phpinfo |
| POST | `tlg/webhook` | `TestController@webhook` | web | configured Telegram secret header required; fail closed; authenticated acknowledgment only |
| POST | `user_Settings/change_download_template` | `UserSettingsController@change_download_template` | web, auth | auth; own settings; string max 255; download filename safety P01-04 |
| GET\|HEAD | `user_settings` | `UserSettingsController@index` | web, auth | auth; own settings |
| GET\|HEAD | `user_settings/backup` | `BackupTokenController@show` | web, auth, throttle:30,1,backup-token-read | gated; own direct Backup permission; fresh active account; private metadata only |
| POST | `user_settings/backup/rotate` | `BackupTokenController@rotate` | web, auth, throttle:6,1,backup-token-rotate | gated; own direct Backup permission, CSRF, private one-time response |
| POST | `user_settings/backup/revoke` | `BackupTokenController@revoke` | web, auth, throttle:12,1,backup-token-revoke | gated; own direct Backup permission, CSRF, atomic revoke |
| POST | `user_settings/change/{setting}/{value}` | `UserSettingsController@change_setting` | web, auth | auth; own settings; explicit widget allowlist and 0/1; POST + CSRF |
| POST | `user_settings/change_language` | `UserSettingsController@change_language` | web, auth | auth; own settings; de/en/es |
| POST | `user_settings/nsfw` | `UserSettingsController@change_nsfw` | web, auth | auth; CSRF; own content preference; validated boolean; default off |
| POST | `user_settings/change_username` | `UserSettingsController@change_username` | web, auth | auth; own user; old name + unique new name |
| POST | `user_settings/password` | `UserSettingsController@store_password` | web, auth | auth; current password; new confirmation and length; no credential flash/revision |
| POST | `user_settings/rowsperpage` | `UserSettingsController@store_rowsPerPage` | web, auth | auth; own settings; existing UI values only |
| GET\|HEAD | `users` | `UserController@index` | web | public profile directory; roleless account fallback; performance/privacy review P01-05/P01-07 |
| GET\|HEAD | `users/activity` | `UserController@activity_index` | web | public Obyx activity; no private messages/downloads; output review P01-05 |
| GET\|HEAD | `users/admin/{userid}` | `UserController@admin` | web, permission:admin-user | UserPolicy assign; admin-user + admin/owner; target hierarchy |
| POST | `users/admin/{userid}` | `UserController@admin_store` | web, permission:admin-user | UserPolicy assign; validated role; privileged grants owner-only; transaction |
| GET\|HEAD | `users/online` | `UserController@users_online` | web | public; redacted private place URL |
| POST | `users/perm/permission` | `UserPermissionController@storePermission` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| GET\|HEAD | `users/perm/permissions` | `UserPermissionController@createPermission` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| GET\|HEAD | `users/perm/permissions/{id}` | `UserPermissionController@showPermission` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| GET\|HEAD | `users/perm/role` | `UserPermissionController@createRole` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| POST | `users/perm/role` | `UserPermissionController@storeRole` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| GET\|HEAD | `users/perm/role/{id}` | `UserPermissionController@showRole` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| POST | `users/perm/role/{roleid}` | `UserPermissionController@addPermToRole` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| POST | `users/perm/role/{roleid}/remove/{permid}` | `UserPermissionController@removePermFromRole` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes; POST + CSRF; GET/HEAD 405 |
| GET\|HEAD | `users/perm/user` | `UserPermissionController@indexUserAssignments` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| GET\|HEAD | `users/perm/user/{user}` | `UserPermissionController@editUserAssignments` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| POST | `users/perm/user/{user}` | `UserPermissionController@updateUserAssignments` | web, permission:admin-user | admin-user + admin/owner; target/role/delegation guards for writes |
| GET\|HEAD | `users/{id}` | `UserController@show` | web | public; existing user |
| GET\|HEAD | `users/{user_id}/comments` | `UserPagesController@show_comments` | web | legacy empty handler; no comment payload or mutation; not a completed feature; profile activity via users detail |

## Dingo-API-Routen

| Methode | URI | Controller/Aktion | Registrierte Middleware | Aktueller Review |
|---|---|---|---|---|
| GET\|HEAD | `api/games` | `Api\v1\GameController@index` | [] | public metadata; NSFW P01-05 |
| GET\|HEAD | `api/games/{id}` | `Api\v1\GameController@show` | [] | public metadata; missing ID 404; forbidden files excluded; NSFW P01-05 |
| GET\|HEAD | `api/games_app` | `Api\v1\GameController@show_app` | [] | public static legacy format; no writes |
| GET\|HEAD | `api/developer/{id}` | `Api\v1\DeveloperController@show` | [] | public; existing developer and games |
| GET\|HEAD | `api/tako/filelist` | `Api\v1\TakoController@filelist` | [] | public legacy metadata; forbidden/deleted files excluded; download auth P01-04, NSFW P01-05 |
| GET\|HEAD | `api/tako/filelist2` | `Api\v1\TakoController@filelist2` | [] | public legacy metadata; forbidden/deleted files excluded; download auth P01-04, NSFW P01-05 |
| GET\|HEAD | `api/tako/makers` | `Api\v1\TakoController@getMakers` | [] | public metadata |
| GET\|HEAD | `api/tako/dev/{gameid}` | `Api\v1\TakoController@getdevelopers` | [] | public; existing game; null-safe developer |
| GET\|HEAD | `api/client/games/{datetime}` | `Api\Client\GamesController@index` | [] | public incremental metadata; validated timestamp; NSFW P01-05 |
| GET\|HEAD | `api/client/screenshots/{id}` | `Api\Client\ScreenshotsController@get_screens` | [] | public metadata; existing game; NSFW P01-05 |
| GET\|HEAD | `api/client/developers` | `Api\Client\DeveloperController@index` | [] | public metadata; exclude deleted; empty-safe |
| GET\|HEAD | `api/easyrpg` | `Api\v1\EasyRPGController@index` | [] | public hash metadata; forbidden/deleted gamefiles excluded; actual download P01-04 |
| GET\|HEAD | `api/easyrpg/{ldbhash}` | `Api\v1\EasyRPGController@show` | [] | public hash metadata; valid existing allowed gamefile; actual download P01-04 |
| GET\|HEAD | `api/v2/test` | `Api\v2\TestController@show` | [] | api.token (hashed v3 bearer contract); valid active user returns 1; guest/invalid 401, banned 403; prior broken JWT removed |
| POST | `api/v2/auth/login` | `Api\v2\AuthenticationController@login` | [] | previous empty handler; explicit 501; use v3 |
| GET\|HEAD | `api/v2/games` | `Api\v2\GamesController@index` | [] | public game metadata; NSFW P01-05 |
| POST | `api/v3/auth/login` | `Api\v3\AuthController@login` | [] | login credentials; ban guard before token issuance; private no-store |
| GET\|HEAD | `api/v3/games` | `Api\v3\GamesController@index` | [] | public catalog metadata; existing per-handler checks incomplete; consistent visibility/parent validation P01-05/P01-06 |
| GET\|HEAD | `api/v3/games/search` | `Api\v3\GamesController@search` | [] | public catalog metadata; existing per-handler checks incomplete; consistent visibility/parent validation P01-05/P01-06 |
| GET\|HEAD | `api/v3/games/{id}` | `Api\v3\GamesController@show` | [] | public catalog metadata; existing per-handler checks incomplete; consistent visibility/parent validation P01-05/P01-06 |
| GET\|HEAD | `api/v3/games/{id}/screenshots` | `Api\v3\ScreenshotsController@index` | [] | public catalog metadata; existing per-handler checks incomplete; consistent visibility/parent validation P01-05/P01-06 |
| GET\|HEAD | `api/v3/games/{id}/gamefiles` | `Api\v3\GamefilesController@index` | [] | public catalog metadata; existing per-handler checks incomplete; consistent visibility/parent validation P01-05/P01-06 |
| GET\|HEAD | `api/v3/games/{id}/awards` | `Api\v3\AwardsController@gameAwards` | [] | public catalog metadata; existing per-handler checks incomplete; consistent visibility/parent validation P01-05/P01-06 |
| GET\|HEAD | `api/v3/games/{id}/cdcs` | `Api\v3\AwardsController@gameCdcs` | [] | public catalog metadata; existing per-handler checks incomplete; consistent visibility/parent validation P01-05/P01-06 |
| POST | `api/v3/games/{id}/ratings` | `Api\v3\RatingsController@store` | [] | api.token + CommentPolicy; valid rating/payload; one active vote under game lock |
| GET\|HEAD | `api/v3/gamefiles/{gamefileId}/savegames` | `Api\v3\SavegamesController@index` | [] | api.token; own slots only; file exists; payload validation |
| PUT | `api/v3/gamefiles/{gamefileId}/savegames` | `Api\v3\SavegamesController@store` | [] | api.token; own slots only; file exists; payload validation |
| PUT | `api/v3/gamefiles/{gamefileId}/savegames/{slotId}` | `Api\v3\SavegamesController@storeSlot` | [] | api.token; own slots only; file exists; payload validation |
| GET\|HEAD | `api/v3/users` | `Api\v3\UsersController@index` | [] | public ID/name/created_at only; no email or token |
| GET\|HEAD | `api/v3/users/me` | `Api\v3\UsersController@me` | [] | api.token; only authenticated user data; non-banned; private no-store |
| GET\|HEAD | `api/v3/users/online` | `Api\v3\UsersController@online` | [] | public; private place URL redaction |
| GET\|HEAD | `api/v3/users/{id}` | `Api\v3\UsersController@show` | [] | public ID/name/created_at only; missing user 404 |
| GET\|HEAD | `api/v3/users/{id}/lists` | `Api\v3\UserListsController@index` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| GET\|HEAD | `api/v3/lists/{id}` | `Api\v3\UserListsController@show` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| POST | `api/v3/users/me/lists` | `Api\v3\UserListsController@store` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| PUT | `api/v3/users/me/lists/{id}` | `Api\v3\UserListsController@update` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| DELETE | `api/v3/users/me/lists/{id}` | `Api\v3\UserListsController@destroy` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| POST | `api/v3/users/me/lists/{id}/items` | `Api\v3\UserListsController@addItem` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| DELETE | `api/v3/users/me/lists/{id}/items/{itemId}` | `Api\v3\UserListsController@removeItem` | [] | api.token on writes; UserListPolicy update (owner only); public reads |
| GET\|HEAD | `api/v3/users/me/downloads` | `Api\v3\UsersController@downloads` | [] | api.token; only token-owner log, ignores arbitrary user_id; non-banned; private no-store |
| GET\|HEAD | `api/v3/comments` | `Api\v3\CommentsController@index` | [] | public target exists; published news only; active comments only |
| POST | `api/v3/comments` | `Api\v3\CommentsController@store` | [] | api.token + same comment permissions as web; validated target/payload; published news only |
| GET\|HEAD | `api/v3/forum/categories` | `Api\v3\ForumController@categories` | [] | public forum categories/threads/posts; selected author identity; validation/output review P01-05/P01-06 |
| GET\|HEAD | `api/v3/forum/threads` | `Api\v3\ForumController@threads` | [] | public forum categories/threads/posts; selected author identity; validation/output review P01-05/P01-06 |
| GET\|HEAD | `api/v3/forum/threads/{id}` | `Api\v3\ForumController@thread` | [] | public forum categories/threads/posts; selected author identity; validation/output review P01-05/P01-06 |
| GET\|HEAD | `api/v3/forum/threads/{id}/posts` | `Api\v3\ForumController@posts` | [] | public forum categories/threads/posts; selected author identity; validation/output review P01-05/P01-06 |
| POST | `api/v3/forum/threads` | `Api\v3\ForumController@storeThread` | [] | api.token + create-threads; valid category and payload; transaction |
| POST | `api/v3/forum/threads/{id}/posts` | `Api\v3\ForumController@storePost` | [] | api.token + create-posts; open thread; parent lock; validation |
| GET\|HEAD | `api/v3/news` | `Api\v3\NewsController@index` | [] | public approved news only; pagination validation P01-06 |
| GET\|HEAD | `api/v3/news/{id}` | `Api\v3\NewsController@show` | [] | public approved news only; draft/missing 404 |
| GET\|HEAD | `api/v3/resources` | `Api\v3\ResourcesController@index` | [] | public resource metadata/content; path/visibility and input review P01-04/P01-05/P01-06 |
| GET\|HEAD | `api/v3/resources/{id}` | `Api\v3\ResourcesController@show` | [] | public resource metadata/content; path/visibility and input review P01-04/P01-05/P01-06 |
| GET\|HEAD | `api/v3/developers` | `Api\v3\DevelopersController@index` | [] | public developer metadata; raw model/visibility review P01-05 |
| GET\|HEAD | `api/v3/developers/{id}` | `Api\v3\DevelopersController@show` | [] | public developer metadata; raw model/visibility review P01-05 |
| GET\|HEAD | `api/v3/meta/tags` | `Api\v3\MetaController@tags` | [] | public selected catalog metadata; visibility/output review P01-05 |
| GET\|HEAD | `api/v3/meta/makers` | `Api\v3\MetaController@makers` | [] | public selected catalog metadata; visibility/output review P01-05 |
| GET\|HEAD | `api/v3/meta/languages` | `Api\v3\MetaController@languages` | [] | public selected catalog metadata; visibility/output review P01-05 |
| GET\|HEAD | `api/v3/meta/licenses` | `Api\v3\MetaController@licenses` | [] | public selected catalog metadata; visibility/output review P01-05 |
| GET\|HEAD | `api/v3/awards/pages` | `Api\v3\AwardsController@pages` | [] | public award metadata; filter/parent validation P01-06 |
| GET\|HEAD | `api/v3/awards/cats` | `Api\v3\AwardsController@cats` | [] | public award metadata; filter/parent validation P01-06 |
| GET\|HEAD | `api/v3/awards/subcats` | `Api\v3\AwardsController@subcats` | [] | public award metadata; filter/parent validation P01-06 |
| GET\|HEAD | `api/v3/events` | `Api\v3\EventsController@index` | [] | api.token + admin-user; EventPolicy; actual settings |
| GET\|HEAD | `api/v3/events/{id}` | `Api\v3\EventsController@show` | [] | api.token + admin-user; EventPolicy; actual settings |
| GET\|HEAD | `api/v3/messages/threads` | `Api\v3\MessagesController@threads` | [] | api.token; active participants and non-deleted threads only; no-store |
| GET\|HEAD | `api/v3/messages/threads/{id}` | `Api\v3\MessagesController@thread` | [] | api.token; MessengerThreadPolicy; non-deleted thread; no-store |
| GET\|HEAD | `api/v3/messages/threads/{id}/messages` | `Api\v3\MessagesController@messages` | [] | api.token; MessengerThreadPolicy; active messages; no-store |
| GET\|HEAD | `api/v3/reports` | `Api\v3\ReportsController@index` | [] | api.token; own reports only; target and reason validated |
| POST | `api/v3/reports` | `Api\v3\ReportsController@store` | [] | api.token; own reports only; target and reason validated |
| GET\|HEAD | `api/v3/logos` | `Api\v3\LogosController@index` | [] | public active logos only |
| GET\|HEAD | `api/v3/logos/{id}` | `Api\v3\LogosController@show` | [] | public active logo; missing/deleted 404 |

## Nachtrag: Meldungen und Spielstände (01.12.2026)
- Web-Meldungen: Anmeldung erforderlich; eigene Meldungen lesbar, admin-games darf Spielmeldungen aller Nutzer lesen/moderieren. Kommentar-/Forenmeldungen über separate, inhaltstypspezifisch eingeschränkte Moderation. API v3 nur eigene Meldungen; erlaubte Typen mit existierender Ziel-ID. Andere Moderationsrechte verleihen keine Spielmoderationsrechte. Legacy GET-Schreibaktionen verbleiben bis P01-03.
- Spielstände: ausschließlich Eigentümer, auch Admins haben keinen Fremdzugriff. Fremde/fehlende konkrete Save-ID 404; Web/API schreiben nur eigene Slots für existierende Dateien. Slots 0–99, maximal 65.535 Bytes je gespeicherter String (BLOB-Schema), Batch maximal 100 Slots, atomar validiert. Bestehende Daten unverändert; weitere Formate/Sichtbarkeit P01-05/P08. Kein Payload-Logging mehr. Nicht interpretierbare Save-Daten können als .save heruntergeladen werden, erkannte LSD-Dateien als .lsd; bestehendes LSD-Uploadformular weiterhin Slots 1–15.
- Globale Web-Sperre mit eigener 403-Seite in de/en/es und POST-Logout, OIDC lehnt gebannte Konten ab. API-v3-Sperre aus vorigem Schritt. Lokaler Login kann weiterhin eine gesperrte Sitzung erzeugen, die keinerlei Web-Controller außer Logout erreicht. Keine Änderung an Passwort-Hashes oder Tokens.
- Verifiziert: 38 Tests/224 Assertions. CI des Vorgängercommits db1ea6b0 erfolgreich (46538060704). Authentifizierte Browserprüfung ausstehend.

## Nachtrag: Forum, Tags und Credits (01.12.2026)
- BoardCatPolicy: admin-board plus bisherige admin/owner/moderator-Rolle für Kategorieverwaltung einschließlich Sortierung. BoardThreadPolicy: create-threads, create-posts bei offenen Threads, mod-threads bei Moderation, Thread-Autor oder Moderator für Titeländerungen und Umfrageerstellung. BoardPostPolicy: create-posts plus Autor oder mod-threads; Parent-ID und versteckte Formular-IDs geprüft. Bestehende eigene Beiträge auch bei geschlossenem Thread editierbar, neue Antworten/Umfragen/Stimmen bei geschlossenem Thread abgewiesen. Threadanlage und Antwort transaktional, Moderation und Threadverschiebung getestet. Die alte create_thread-Route (vorher fehlende Methode) führt zur bestehenden Kategorieansicht mit Formular. update_vote war leer, liefert autorisiert jetzt 405, verändert keine vorhandenen Stimmen; keine neue Poll-Edit-Funktion in P01-02. Abstimmen bzw. eigene Stimme ändern bleibt möglich (create-threads wie bisher); maximal eine neue Umfrage pro Thread; leere Antworten werden nicht gespeichert; Thread-Lock verhindert konkurrierende Poll-Erstellung/Stimmen desselben Threads. Altbestand/mehrfache bestehende Votes nicht bereinigt.
- Tags und Gamecredits: create-games bleibt gemeinschaftliches Redaktionsrecht. Tag-Zieltypen game/news/resource wie zuvor, Ziele müssen existieren, Relation nicht pro Benutzer duplizieren; bestehende Mehrfachrelationen beim expliziten Entfernen einer Spiel-Tag-Zuordnung gemeinsam entfernen. Credit-Zielspiel, Nutzername und Credittyp müssen existieren; Löschung nur im korrekten Spiel. Sequenzielle Duplikate verhindert, globale Unique-Indizes und Datenbereinigung separat prüfen. Public Tag-Sortierung/NSFW bleiben P01-05/P01-06. Keine neuen DB-Migrationen.
- Verifiziert: 44 Tests/287 Assertions; 6 neue ForumAccessPolicyTest-Tests. Dev /board, /board/thread/115, /tags, /games/2759 200; geschützte Gastzugriffe 403; fehlende Kategorie 404. CI des Vorgängers 0ad830a7 erfolgreich (46540314308). Authentifizierte Browserprüfung ausstehend; GET-Schreibaktionen P01-03.

## Nachtrag: News, Entwickler, CDC, Ressourcen, Kommentare (01.12.2026)
- NewsPolicy: authentifizierte nicht gebannte Mitglieder dürfen einreichen, immer als Entwurf; Entwürfe nur Autor und admin/owner/moderator, öffentlich nur approved=1. Bestehende Moderationsrollen für Edit/Delete beibehalten, Freigabe zusätzlich approve-news (wie bestehende Route); Freigabewert 0/1. UI an Policies angepasst, Homepage-News-Cache bei Änderung/Freigabe/Löschung invalidiert. Andere News-Kanäle im nächsten Visibility-Review prüfen.
- CDC (Coup de coeur): admin-cdc wie bisherige Navigation, Titel und Untertitel zusammen statt OR, existierendes Spiel, sequenzielle Duplikate desselben Users verhindert; Autocomplete-Selector korrigiert. Developer-Ressource bisher nur Index/Show implementiert, CDC Index/Create/Store; neun nicht implementierte Routen entfernt. Entwicklerzuordnungen create-games, validierte Entwickler-ID bei Löschung und Spielbezug; wiederholte Anlage derselben Zuordnung erzeugt keinen weiteren Datensatz. Alte API-Developer-Routen und Sichtbarkeit weiter prüfen.
- Ressourcen: create-games Policy; vorhandene Wizard-Schritte 2–5, Typen gfx/sfx/scripts/tools, Contenttypen url/audio/video/image/archive; HTTP(S)-URL oder syntaktisch gültige UUID/Extension; Detail-URL muss Typ/Kategorie/ID treffen. Staging-Eigentum/MIME/Dateiverbrauch bleiben P01-04. Kategorie-Feinregeln und Browser-Wizard-E2E offen.
- Kommentare: bisherige OR-Berechtigung create-game-comments/create-news-comments für alle vier Typen erhalten (keine unangekündigte Rollenänderung), jetzt auch API v3. Zieltyp/ID/Existenz/News-Freigabe und Payload geprüft, API-403/404/422 explizit; Moderator admin-comments; moderativ gelöschte Kommentare in den vier Detailansichten und öffentlichen API-Listen ausgeblendet, Game-Aggregate bei Änderung synchronisiert, neueste aktive Stimme pro Nutzer; alte Daten/Logs nicht pauschal geändert. Weitere Kommentar-Kanäle, historische Daten und NSFW in Folgepaketen prüfen. Neue Markdown-Ausgabe verbietet unsichere Links, begrenzt Verschachtelung auf 50; keine Aussage über historische HTML-Sicherheit oder InlineBoxHelper/TextColor.
- Schema-Drift: Live Dev news_md/news_html varchar(9999), ursprüngliche Migration varchar(255); comments_md/html live LONGTEXT, Migration varchar(5000/6000). Validierung orientiert sich bei News an tatsächlicher Dev-Kapazität, Tests mit kurzen synthetischen News. Lange News auf frischen Installationen benötigen eine additive Schemaangleichung; keine unautorisierte DB-Änderung in diesem Schritt. Kein vollständiger Browser-E2E.
- 49 Tests/346 Assertions; Vorgänger-CI 46541941282 erfolgreich; Live-Gast-Smoke für News, Developer, CDC, Ressourcen, Spiele 200, geschützte Formulare 403, fehlender Developer und API-Ziel 404.

## Nachtrag: Administration, Einstellungen und private Nachrichten (01.12.2026)
- UserPolicy: Rechteverwaltung erfordert admin-user und admin/owner-Rolle; keine Selbständerung über Zuweisung. Nur owner darf administrative Rollen bzw. admin-user delegieren oder privilegierte Zielkonten verwalten. Admins dürfen normale Konten/Rollen verwalten, nicht eigene Gruppenberechtigungen verändern oder Gruppen mit admin-user bearbeiten. Legacy is_admin in User/UserSetting schützt Zielkonten zusätzlich, keine automatische Rollen-/Flag-Migration. Moderation (Ban) weiterhin admin-user, jedoch keine Selbstsperre oder Sperre privilegierter Konten durch Nicht-owner. Dauer genau eine Auswahl, permanent ohne Ablaufdatum, temporär Carbon-Datum; Sperren unter Lock, keine Doppelban-Anlage. Rollen-IDs/Permission-IDs und Eingaben validiert. Bestehende Daten unverändert; tatsächliche Rollenverteilung/Delegationsmodell und Ban-Ablaufjob im Admin-/Gate-Paket prüfen. UI-Navigation und Zielkonten-Aktionen an Policy angepasst, nicht alle Auswahlfelder gefiltert.
- Persönliche Einstellungen: ausschließlich 14 bekannte disable_widget-Felder und 0/1, keine frei wählbaren DB-Spalten. Sprache de/en/es, Seitenumfang bisherige UI-Werte (inkl. 9999, Performance in P01-07), Downloadvorlage max 255, eigener Benutzername eindeutig. Passwortänderung erfordert gültiges bisheriges Passwort und übereinstimmendes neues (8–72 Zeichen, max 72 Bytes); Hash bleibt bei Fehlern unverändert, erfolgreiche Änderung über Hash::make. Keine Passwortfelder in Validation-Flash; neue User-Revisionen schließen Passwort/Token-Hashes aus; bestehende Revisionen/Logs nicht pauschal gelöscht. Keine Token-Revocation- oder Hashmigration in diesem Schritt. Widget-GET-Mutation bleibt P01-03.
- MessengerThreadPolicy: aktive Teilnehmer ausschließlich (auch Admin ohne Teilnahme kein Zugriff), 404 bei fremden/fehlenden/inaktiven Threads, Autorisierung vor Nachricht/Einladung/ActivateAllParticipants und unter Thread-Lock. Neue Nachrichten/Einladungen prüfen Empfänger, keine Selbstadressierung, max 50, keine gebannten/neuen unbekannten Nutzer. Teilnehmer können weiterhin weitere Personen einladen, die wie bisher den bisherigen Verlauf lesen; bewusst keine Änderung dieses bestehenden Gruppenchat-Modells. Reply benötigt nicht länger das im Formular fehlende subject. Private Seiten no-store, korrekter Nachrichten-Permalink. Online-Tracking und öffentliche Web/API-v3-Ausgabe zeigen nur allowlist öffentlicher Pfade; private/administrative URLs auf Startseite generalisiert, Altbestand nicht überschrieben.
- Verifiziert: 55 Tests/416 Assertions, Vorgänger-CI 46544257430 erfolgreich. Live-Gast-Smoke /users und /users/online 200, /messages und /user_settings 302, Admin-/Ban-Routen 403. Keine authentifizierte Live-Browserprüfung.

## Nachtrag: Events, Webhooks und API (01.12.2026)
- EventPolicy übernimmt bestehende Web-Grenze admin-user für Verwaltung, Lesen und Registrierung; API v3 jetzt ebenfalls api.token + admin-user, Event-Kommentar-Zielprüfung berücksichtigt Policy. Event/Settings atomar gespeichert; Titel, Daten, Preis, Slots und Anmeldezeitraum validiert; 0 Slots wie UI unbegrenzt, Anmeldezeitraum/Kapazität unter Event-Lock, eigene Anmeldung idempotent. Zwölf bisher leere Meetings-/Pictures-Actions und Routen entfernt. Tatsächliche Settings in API statt entfernter Event-Spalten; Checkbox und Datumsfelder korrigiert. API-Event-Lesen war bisher öffentlich, jetzt bewusst Web-Regel angepasst; externe Clientprüfung offen.
- Telegram /tlg/webhook akzeptiert ausschließlich konfiguriertes TELEGRAM_WEBHOOK_SECRET via X-Telegram-Bot-Api-Secret-Token und hash_equals; ohne Konfiguration 403. Vorher kein Verarbeitungscode, authentifizierte Zustellung jetzt 204; keine neue Bot-Funktion behauptet. Möglicher historischer Zugangswert in TestController-Kommentar entfernt, historische Git-Revisionen unverändert; Betreiber muss Gültigkeit prüfen und ggf. rotieren. Keine .env-Änderung. phpinfo durch minimale Statusantwort ersetzt; öffentliche Test-Schreibpfade jetzt admin-user, GET-Verben P01-03.
- API v3: aktive Teilnehmer und SoftDeletes wie Web bei Nachrichten, 404 bei fremden/inaktiven Threads, private no-store; Forum create-threads/create-posts, geschlossene Threads blockiert, Eingaben und atomare Anlage; Ratings CommentPolicy, Payload-Validierung und Game-Lock für einmalige aktive Stimme. Login weist nichtskalare Eingaben ab. v2-Login war leer, explizite 501 statt stiller Erfolg, keine neue Legacy-Authentifizierung.
- Legacy v1/Client: fehlende IDs kontrolliert, null-sichere Beziehungen, Timestamp validiert, Client-Developer-Liste repariert. Forbidden/SoftDeleted gamefiles aus geprüften Tako-/EasyRPG-Listen und v1-Spieldetails ausgeschlossen; tatsächliche Datei-Auslieferung, NSFW, alte Rohmodell-Metadaten und Clientverträge P01-04/P01-05. Keine vollständige externe Clientprüfung.
- 60 Tests/459 Assertions, Vorgänger-CI 46546258805 erfolgreich. Dev public /, /login, /games, /board, /api/client/developers 200; Gast /events /data/on /data/off /data/onoff 403; /api/v3/events /api/v3/messages/threads 401; fehlendes v1-Spiel 404. Keine authentifizierte Live-Browserprüfung.

## Nachtrag: Awards, FAQ, Logos, Uploads und Player (01.12.2026)
- Awards: bestehendes gemeinschaftliches create-games, validierte Seiten/Spiel/Kategorie/Unterkategorie und konsistente Parent-IDs; Monat 0 optional wie UI, Titel/URL/Eingabegrenzen; sequenzielle Duplikate verhindert, keine globale Unique-Migration. FAQ create-faq und Shoutbox create-shoutbox, eigene Attribution und begrenztes Markdown. Shoutbox UI-Limit 300 beibehalten, HTML <=1024. Historische Spalten 255 auf frischen Installationen werden additiv auf 1024 erweitert; Dev bereits 1024, Migration registriert, keine bestehende Nachricht geändert. Down absichtlich keine Verkleinerung.
- Logos: aktive Datensätze, einmalige eigene Stimme unter Logo-Lock, 0/1, Cache-Invalidierung; administrative Entfernung als SoftDelete statt permanentem Löschen, Header/Composer/API berücksichtigen SoftDeletes. Bestehende Stimmen und Dateien nicht gelöscht, keine Alt-Duplikatbereinigung. Bild-Upload nur Rasterformate, Titel validiert.
- Attachment-Upload nun auth, nicht gebannt, Bildvalidierung, max 2 MiB; Markdown-Editor sendet korrektes CSRF-Headerformat, bestehende CSRF-Ausnahme noch P01-03. FineUploader prüft create-games sowie Spiel-ID, Screenshot-Upload create-game-screenshots und existierendes Spiel/Slot 1–16. Staging-Eigentum, atomare Dateiverbrauchs-/Ersatzlogik und MIME-/Pfad-/Symlinkgrenzen verbleiben P01-04 bzw. P01-02 Ownership-Review. Keine freie Download-Service-Autorisierung behauptet.
- GamesFilePolicy play: nur angemeldete nicht gebannte Benutzer, nicht gesperrte aktive Datei mit zugehörigem Spiel; alle 2k/MV-Player-Pfade einschließlich RTP, Index und JS-Override. Indexeintrag muss zur Datei gehören; fehlende ZIP/Einträge 404. Vollständige Archiv-/Pfad-/Ressourcenlimits, aktive MV-Inhaltsisolation und NSFW bleiben offen. Playtime/EasyTicket bisher leere Handler, explizit 501 statt stiller Erfolg/fehlendem Argument; keine neue Funktion.
- 65 Tests/512 Assertions, Vorgänger-CI 46547851340 erfolgreich. Dev public /, /awards, /faq, /shoutbox, /games/2759, /api/v3/logos 200; Gast /awards/create /faq/create /logo/admin 403, /player/1/play /playtime 302. Authentifizierte Browser-/Player-E2E offen.


## Nachtrag — Download- und Staging-Grenze (2026-12-01)

- FineUploader speichert neue Dateien privat in staged_uploads/<user-id>/games/<game-id>/<uuid>/file.<ext> bzw. <user-id>/resources/<uuid>/file.<ext>. Besitz, Zielbereich und beim Upload ermittelte Endung müssen übereinstimmen. Andere Benutzer, falsches Ziel, veränderte Endung und verbrauchte UUID ergeben 404; ungültige UUID 422; Kollisionsschutz 409. Öffentlicher JSON-Vertrag (success, uuid, uploadName, ext) bleibt erhalten. Alte temp-Dateien werden nicht gelöscht und mangels Eigentumsnachweis nicht mehr akzeptiert (erneuter Upload erforderlich).
- GamesFilePolicy download erlaubt Gäste und nicht gebannte Benutzer nur für aktive, nicht verbotene Dateien aktiver/nicht gesperrter Spiele. play nutzt dieselbe Grenze zusätzlich zur Auth-Pflicht. Normale Downloads erhöhen Zähler/Log nur bei erfolgreicher GET-Vorbereitung; HEAD, Fehler und Backup nicht. Timestamp-Vertrag bleibt bis P01-04, kein signierter Link behauptet.
- POST tako/downlbla: ausschließlich konfigurierte Dienstidentität über Bearer-Token, mindestens 32 Zeichen, hash_equals, 60/min. Ohne gültiges Secret 403; ausschließlich Datenbank-Datei-ID, kein Client-Dateipfad. Alte externe Backup-Clients müssen umgestellt werden; kein Secret in Git und kein realer Client getestet. Hash-Download nur SHA-1 und vorhandene erlaubte Relation; gemeinsam verwendete Hashes bleiben erreichbar, wenn mindestens eine erlaubte Relation besteht. Pfad muss kanonisch unter games bzw. games_hashed liegen; Symlinks/Traversal/fehlende Dateien abgewiesen. Vollständige NSFW-/Cache-/Datei-Auslieferungsprüfung bleibt P01-04/P01-05.
- API v3 users/me und users/me/downloads: api.token, Besitzerbindung, kein frei wählbarer Nutzer, no-store. Test mit zwei Konten, fehlendem Token, fremder user_id und gebanntem Benutzer.
- P01-02 nicht abgeschlossen: REVIEW_PENDING bei öffentlichen Lesewegen ist weiterhin offen (Sichtbarkeit/Validierung nach P01-05/P01-06); Auth-Registrierung/Default-Rolle, Legacy-Authentifizierung, tatsächliche Rollen-/Browserprüfung und abschließender Review müssen noch belegt werden. Keine echte externe Backup-/Legacy-Client-Prüfung. Nicht sämtliche Routen als sicher freigegeben.


## Nachtrag — Registrierung, Legacy-Auth und öffentliche Profile (2026-12-01)

- Dev-Read-only-Audit: 5 Rollen (owner, admin, moderator, user, banned), bisherige ID 4 ist user; 11 bestehende gewöhnliche Berechtigungen geprüft. 4.944 aktive Archivdateien, 0 außerhalb games/. Neuer CLI-Befehl security:audit-access-defaults liest ausschließlich Rollen-/Berechtigungsnamen und aggregierte Pfadanzahlen, keine Kontodaten oder Dateinamen.
- Lokale Registrierung: Benutzerrolle per stabilem Namen user und expliziter Allowlist der vorhandenen Mitgliedsrechte; keine Rollen-/Admin-/OIDC-Zuweisung aus Request; fehlende oder privilegierte Rolle 503 ohne Teilkonto, atomare User/Settings/Rollen-Anlage. Bestehende Passwörter unverändert; neue Passwörter mindestens 8 Zeichen, höchstens 72 Bytes, bestätigtes Passwort, typisierte/validierte Felder, CAPTCHA/Honeypot bleiben aktiv.
- OIDC: neu registrierte Nutzer erhalten nur sicheren user (konfigurierter OIDC_DEFAULT_ROLE_ID muss zum Namen und zur Allowlist passen; 0 wie bisher ohne Rollenzuweisung). Vorhandene Rollen bei Login/Link bleiben unverändert, auch bei absichtlich entzogenen Rollen. Signierte iss/sub dürfen nicht überschrieben werden, UserInfo-sub muss übereinstimmen, state/nonce nicht leer und einmalig, verifizierte E-Mail muss zur Adresse gehören, bestehende fremde OIDC-Verknüpfung nicht umbindbar, gebanntes Konto nicht aktualisieren. Generische lokalisierte Fehler, kein roher Providerfehler. Vollständige Provider-/Session-/Rate-Limit-Abnahme weiterhin P01-05.
- v2 Test-API nutzt bestehenden api.token statt fehlender JWT-Abhängigkeit, numerische Antwort 1 unverändert; v2 Login bleibt ausdrücklich 501. v3 Token-Ausgabe no-store. Keine Migration bereits vorhandener Token.
- Öffentliche Profile: nur nicht moderierte Kommentare zu veröffentlichten News, aktiven öffentlichen Spielen oder vorhandenen Ressourcen; keine privaten Event-/Draft-Kommentare. Home-Kommentare filtern Moderation und gesperrte/fehlende Ziele, Gast-NSFW; übrige Sichtbarkeit P01-05. Rollenlose Konten rendern Fallback statt Indexfehler. News-Entwürfe können nicht über tags/create getaggt werden; alte globale Tags bei Entpublizierung/Visibility weiter P01-05. Tagcloud und Entwicklerlink-HTML escapen, neuer Cache-Key verhindert Alt-HTML. Kommentar-Erfolgsmeldung prüft Zielberechtigung. Historie beschränkt Query auf existierendes Spiel.
- 79 bisher unklassifizierte öffentliche Lesewege mit beabsichtigter Zugriffsklasse und zugeordneten Folgeschritten dokumentiert; keine Aussage über vollständige Sichtbarkeit, Input-Validierung oder browserseitige Abnahme. 80 Tests/691 Assertions isoliert erfolgreich. Dev HTTP /register /login /users /games / 200, /api/v2/test 401 statt 500, /api/v2/auth/login 501, fehlende private Ziele 404. Externe Backup-/OIDC-Provider- und authentifizierte Live-Browserprüfung ausstehend; P01-02 nicht DONE.


## Nachtrag — sichere Ausgabe und private API-Cache-Grenzen (2026-12-01)

- Alle erfolgreichen Antworten über api.token erhalten Cache-Control: private, no-store; ETag/Last-Modified entfernt. Dingo-ConditionalRequest für 23 geschützte bzw. Login-Routen ausdrücklich deaktiviert, sonst würde der Router nach dem Middleware-Durchlauf erneut einen ETag erzeugen und gegebenenfalls 304 liefern. Öffentliche Katalog-API bleibt unverändert. Tests mit verschiedenen Token-Identitäten und If-None-Match: * belegen 200 statt 304, keine ETags und getrennte Daten.
- Alte gespeicherte HTML-Ausgabe in den überprüften News-, Kommentar-, Forum-, Nachrichten-, Shoutbox-, Ressourcen-, FAQ- und API-Ansichten wird aus dem Markdown-Original sicher neu gerendert. Legacy-HTML ohne Markdown-Quelle wird als escaped Klartext ohne Tags angezeigt. Farbsyntax nur CSS-Farbnamen/Hex, keine beliebigen CSS-Werte; Ersetzungen ausschließlich in Textsegmenten außerhalb von Links/Code, nicht in HTML-Attributen. Inline-Spielkarten nur aktive, nicht gesperrte Spiele; Gast/gesperrter Nutzer ohne NSFW-Karten; Beschreibung escaped. Bestehende Daten nicht überschrieben; gesamter zentraler Sichtbarkeits-/historischer Ausgabe-Review weiterhin P01-05.
- Gesamtsuite 84 Tests/760 Assertions erfolgreich, Gast-HTTP-Smoke auf Dev erfolgreich. CI des Vorgängers 2a7489f1 erfolgreich. Authentifizierte Browser-/externe Backup-Client-Abnahme weiterhin nicht belegt; P01-02 IN_PROGRESS.


## Nachtrag — Rollen-/Browserabnahme und Meldungsziele (2026-12-01)

- Alle 244 Web-/Framework- und 70 Dingo-Routen aus den Dev-Runtime-Inventaren mit Methode, URI und Controller-Aktion gegen die 314 Matrixzeilen verglichen: keine fehlende oder abweichende Route.
- ReportTarget prüft bei Meldungen die Sichtbarkeit des tatsächlichen Kontextes (News, Event, Kommentar) und die Parent-Beziehungen bei Forenposts. Unzulässiger/fehlender Kontext 404; logisch gelöschte Kommentare nicht neu meldbar. Moderationsliste, Status und Notiz benutzen denselben Kontextfilter: private Events nur mit admin-user; News-Entwürfe gemäß NewsPolicy (entsprechende Rolle, sonst veröffentlichte oder eigene News); verwaiste historische Kommentarberichte nur für Moderation mit vollständigem Kontextzugriff. Bestehende Meldungsdaten bleiben erhalten. Tests für fremden Benutzer, eingeschränkten Moderator und berechtigten Admin bestanden.
- Echte Chromium-Browserabnahme: Gast und sechs synthetische Konten (Mitglied/Eigentümer eigener Liste, fremdes Mitglied, Moderator, Admin, Site-Owner, gesperrtes Mitglied). HTTP 401/403/404 für unberechtigte Zugriffe, erlaubte Listen-/Savegame-/Report-/Datei- und Admin-Aktionen erfolgreich; echte Formularanmeldung und sichtbarer/fehlender Löschlink geprüft. Backup-Dienst über realen isolierten HTTP-Request: fehlender/falscher Token 403, Clientpfad 422, erlaubte Fixture-Datei korrekt übertragen. 85 Tests/787 Assertions. Dev-Gastbrowser auf fünf Breiten und fünf öffentlichen Seiten erfolgreich. Keine echten Dev-Konten oder externen Backup-Clients verwendet.
- Die paketbezogene Zugriffskontrollabnahme ist damit technisch belegt; neue CI bleibt zu prüfen. Externe Backup-Client-Konfiguration/Kompatibilität bleibt gemäß P01-04 eine offene Integrationsabnahme, keine Freigabe. Echte authentifizierte Live-Integration vor P01-08 mit autorisierten Testkonten. P01-03/04/05/06 weiterhin verbindlich; keine pauschale Sicherheitsfreigabe.

## Nachtrag — P01-03 Teil 1 (2026-12-01)

- Abmelden, Widget-Einstellungen, Liste ergänzen, Listeneintrag entfernen und Liste löschen: bisherige URLs für POST behalten, GET/HEAD liefern 405 ohne Mutation. Native Blade-Formulare mit CSRF, vorhandene Policies/Ownership unverändert. Listen-Dropdown ersetzt unsicher zusammengesetzten HTML-Popover-Inhalt; Listentitel escaped.
- CSRF-Ausnahmen `attachment/upload` und `player/*` entfernt; vorhandener CKEditor sendet X-CSRF-TOKEN. Nur exakt `tako/downlbla` und `tlg/webhook` bleiben mit separater Dienst-Authentifizierung ausgenommen. Aktuelle Route-Anzahl 313 (243 Web/Framework, 70 Dingo), nach entferntem GET-Logout; vollständiger erneuter Runtime-Abgleich bei P01-03-Abnahme.
- Tests aktivieren die echte CSRF-Middleware trotz PHPUnit (419 bei fehlendem/falschem Token, GET/HEAD 405, gültiges POST und IDOR-Negativtest). Weitere GET-Mutationen noch nicht migriert; P01-03 IN_PROGRESS.

## Nachtrag — P01-03 Teil 2 (2026-12-01)

- Rollenberechtigung entfernen, News freigeben/zurücknehmen, Spielmeldung öffnen/schließen sowie alter Remark-Redirect ausschließlich POST. Server-Autorisierung unverändert, native CSRF-Formulare in Rollen-, News- und Meldungsansichten; GET/HEAD 405. Der Remark-Handler bleibt ein autorisierter Redirect ohne Notizspeicherung; eigenständiger Funktionsumfang in GitHub #461 (P06-02.01), nicht als implementiert gewertet.
- HttpMutationTest prüft alle neuen Pfade mit aktiver CSRF-Middleware, fehlenden/falschen Tokens, Berechtigungsgrenzen, positiven Aktionen und DB-Zustand. Vollständige Suite 94 Tests/943 Assertions bestanden. Browser-Script für neue HTTP-Methoden angepasst, noch nicht erneut ausgeführt; komplette Browserabnahme unter #448 offen.

## Nachtrag — P01-03 Teil 3 (2026-12-01)

- Archivdatei entfernen/freigeben, Logo entfernen, Spieltag und Credit entfernen: POST + CSRF bei unveränderten URLs und bestehenden Policy-/Parent-Prüfungen; GET/HEAD 405. Native Formulare und wiederverwendbare Bestätigung für die vorhandenen Löschbedienelemente, keine neue Archivdatei-Löschoberfläche. Freigabe-Redirect explizit zur Dateiverwaltung. Sichere Aufbewahrung und Wiederherstellung von Archivoriginalen bleibt separat in P01-04.05 (#462).
- Gesamtsuite 95 Tests/1002 Assertions; neue Regression prüft autorisierte und unberechtigte Aktionen, GET/HEAD, fehlende/falsche Tokens, fremde Zuordnungen, gerenderte Formulare, Persistenz und Test-Storage. Dev-Smoke 200/405/419. Browser-Script aktualisiert; übergreifende E2E-Abnahme #448 noch offen.

## Nachtrag — P01-03 Teil 4 (2026-12-01)

- Kategorie-Reihenfolge, Thema schließen/wieder öffnen und Spielstand löschen: POST + CSRF, bisherige URLs und Policies unverändert. Native Formulare, DE/EN/ES-Aktionsbeschriftungen und bestehende Löschbestätigung für Spielstände. Fester Redirect zur betreffenden Spielstandübersicht bzw. Index bei fehlendem Spiel/Datei. GET/HEAD 405; Download bleibt GET. Auch Admins dürfen fremde Spielstände nicht löschen.
- Gesamtsuite 96 Tests/1066 Assertions, echte CSRF-, Rollen-, UI-Formular- und Persistenztests erfolgreich; Dev-Smoke 200/405/419. Browser-Script aktualisiert, übergreifende E2E-Abnahme #448 offen. Nicht implementierte Löschfunktion leerer Forenkategorien separat in #463 (P07-05.01).

## Nachtrag — P01-03 Teil 5 (2026-12-01)

- Legacy-Debug-Schalter data/on und data/off ausschließlich POST + CSRF; data/onoff bleibt lesend. Alle drei Handler zusätzlich auf ausdrücklich isoliertes testing mit erlaubter Testdatenbankidentität beschränkt. Keine Player-Feedback-Datensätze der Dev-/Produktivumgebung über Debug-Routen verändern. Berechtigung admin-user unverändert; Testantworten no-store. Bestehende Testformulare mit CSRF.
- playtime/game/{game_id}/store ausschließlich POST + CSRF. index/show/add bleiben lesende, explizite 501-Platzhalter; store liefert nach Auth/CSRF ebenfalls 501. Tatsächliche Spielzeitimplementierung bleibt P04-04 (#413); keine erfundenen Zeitdaten. Event-register GET geprüft: nur Ansicht, Mutation bereits POST.
- Gesamtsuite 98 Tests/1106 Assertions, gezielte Tests 13/313; Dev-Smoke 200/405/419, keine Live-Mutation. #447 nach erfolgreicher Remote-CI schließen, #448 Gesamt-Routen-/Browserabnahme offen.

## Nachtrag — P01-03 Teil 6 (2026-12-01)

- 313/313 Runtime-Routen abgeglichen (243 Web/Framework, 70 Dingo), Methode, URI und Controller-Aktion ohne Abweichung. RouteInventoryTest sichert Gleichstand künftig in der CI. Siehe [HTTP-Methoden und Nebenwirkungen](HTTP-SEMANTICS.md) für die bewussten Ausnahmen und Grenzen.
- HEAD löst keine Spiel-View-Zählung, Online-Präsenz, Forum-/PN-Lesemarkierung oder API-Token-Nutzungstelemetrie mehr aus. Forum/PN nur bei angezeigter nichtleerer GET-Seite, nicht beim Redirect; OIDC start/callback HEAD 405. Fehlendes Spiel vor View-Telemetrie 404. Bisherige Daten-/Sichtbarkeitsregeln bleiben; vollständiger OIDC-/Sichtbarkeitsreview P01-05.
- Browserbefund #464: Listen-Löschmodal außerhalb der Tabelle, gültiges POST-Formular mit Token, identische serverseitige Policy für Anzeigen der Aktion (Eigentümer oder erlaubte Admin-Rolle), Breadcrumb tatsächlicher Listenbesitzer. Gast/fremder Nutzer erhält kein Löschformular. Chromium: 19 echte Formular-POSTs, sechs synthetische Konten, Login und Listendialog bei allen fünf Breiten; Löschen einer Liste bei 390 px, Abbrechen ohne Löschung. Kein Live-Konto geändert.
- Gesamtsuite 102 Tests/1147 Assertions grün; vollständige isolierte Browserabnahme der geänderten vorhandenen Formularaktionen bestanden. Dev-Gastbrowser und 200/404/405-Smoke grün. #448/#464 und Paket #393 bis zur erforderlichen grünen Remote-CI offen. Externe Integrationen in zugeordneten Folgepaketen offen.

## Nachtrag — P01-04 Teil 1 (2026-12-01)

- Player2k- und MV-Dateiauslieferung verwenden PlayerArchive mit bestehender ArchiveDownload-Pfadgrenze: ausschließlich reguläre, kanonische Archive im games-Storage; exakte relative ZIP-Eintragsnamen, keine Traversal-/Symlink-/Spezialdateien, 64 MiB entpackte Eintragsgrenze, 404 bei ungültigen oder fehlenden Dateien/Indizes, 413 bei Größenüberschreitung. RTP über kanonischen rtp-Unterbaum; Binärdaten octet-stream/nosniff, MV JS/CSS bisheriger MIME-Vertrag, private no-store. Bestehende Play-Policy und URLs unverändert. Kein Claim über sichere Ausführung archivierter aktiver Inhalte: #465 offen; #452 noch nicht vollständig abgenommen.
- Backup-Readiness-Command zeigt ausschließlich Konfigurationsstatus ohne Secret; Dev-Konfiguration noch nicht einsatzbereit, unauthentifizierter POST 403. Externe Client-Abnahme #449 offen. Zusätzliche Tests für zu kurzen Dienst-Token, abgelaufene/zukünftige Downloadlinks und unveränderte Zähler.
- Im Dev-Webserver existiert kein pauschales public/storage-Mapping; kontrollierte Auslieferung bestehender Anhänge/Ressourcen #466 offen. Kein globaler Storage-Symlink angelegt.
- 104 Tests/1199 Assertions erfolgreich, keine Runtime-Routen geändert. Dev-Smoke 200/401/403. Keine echten Spiele ausgeführt oder Archive verändert.

## Nachtrag — P01-04 Teil 2 (2026-12-01)

- Zwei neue GET/HEAD-Routen für bestehende öffentliche Attachment- und Ressourcen-URLs; keine pauschale Storage-Freigabe. 315 Runtime-Routen (245 Web/Framework, 70 Dingo), RouteInventoryTest grün. Attachment: kanonischer flacher Pfad, Rasterbild-Erkennung und MIME-Abgleich; kein SVG/HTML. Ressource: exakter vorhandener nicht-URL-Datensatz und kanonischer flacher resources/-Pfad, Rastervorschau nur bei Bildtyp; sonst erzwungener Download als octet-stream. no-store/private, nosniff, CSP sandbox. Symlinks, fehlende Dateien, nicht publizierte Ressourcen und andere Storage-Teilbäume abgewiesen. Bestehende öffentliche Bildlinks bleiben bewusst öffentlich, keine kontextbezogene Privatheitsgarantie; #467 in P01-05. Kein globaler public/storage-Symlink zulässig. Keine Inhalts-/Quarantäne-Gesamtabnahme (P01-04.03).
- 106 Tests/1246 Assertions, Chromium-Vorschau bei 320/390/768/1024/1440 px, tatsächlicher Datei-Download und Attachment-Upload/Abruf mit synthetischen Daten. Dev: Ressourcenliste 200, nicht vorhandene Attachment-/Ressourcen- und direkte Archivpfade 404. Read-only Aggregat: 9 lokale Ressourcen, alle im flachen resources/-Unterbaum; keine vollständige Prüfung historischer Dateiinhalte.

## Nachtrag — P01-04 Teil 3 (2026-12-01)

- MV: vertrauenswürdige Player-Shell und opaque-origin Sandbox mit `allow-scripts` (kein `allow-same-origin`); eigener serverseitiger Archiv-Laufzeitpfad mit begrenzter Lese-Capability, ablaufender Sitzung, erneuter Play-Policy und MIME-/CSP-Grenzen. Kein Web-Session-Middleware auf Laufzeitroute, keine Cookie- oder Savegame-Daten darüber. Legacy-Dateipfad liefert nur inerte Downloads. Zwei gesonderte POST-Savebridge-Routen mit CSRF, aktueller Session-/User-/Dateibindung, Channel- und Capability-Prüfung, Slot-/Payload-Grenzen und bestehender Savegame-Persistenz. Bestehende Savegame-Leseroute no-store; RM2k-Player und Savegame-Manager nicht umgebaut.
- 318 registrierte Routen (248 Web/Framework, 70 Dingo), RouteInventoryTest grün. 109 Tests/1306 Assertions erfolgreich. Browser-Laufzeitabnahme nicht abgeschlossen; temporärer Test-Webcontainer durch Sicherheitsprüfung nicht gestartet. Dev-Featureflag bleibt false: MV-Start 503 mit Hinweis, kein unsicherer Fallback. Tatsächliche Dev-Proxy-Freigabe/Protokollierungsprüfung #468, Spiel-/Browserkompatibilität #465 offen. Keine vollständige Isolation oder Produktionsfreigabe behauptet.

## Nachtrag — P01-04 Teil 4 (2026-12-01)

- FineUploader: formatbezogene Inhaltsprüfung statt reiner Dateiendung; ZIP/APK öffnen und Verzeichnis prüfen, kein Extrahieren; begrenzte Rasterbilder tatsächlich dekodieren, weitere unterstützte Formate anhand MIME prüfen. Spielupload maximal 2.147.483.647 Bytes, Ressourcen 256 MiB; Bildressourcen maximal 20 MiB, 4096 px pro Dimension und 4 Mio. Pixel. Attachment/Logo/Screenshot behalten 2 MiB und erhalten die Pixel-/Decode-Prüfung. Keine Malware-Freigabe oder vollständige Validierung sämtlicher Archivmitglieder. Historische Formatkompatibilität und tatsächliche Ingress-Limits #469.
- Private Staging-Quoten: 16 Dateien/4 GiB pro Benutzer, 512 Dateien/20 GiB insgesamt; serialisierter Staging-/Publish-/Cleanup-Zugriff. 10 Uploadversuche/min für neue Staging-Routen, 30/min für Bild-Uploads, getrennte Budgets. Publish prüft Inhalt und Pfad erneut, verbraucht UUID erst nach DB-Transaktion; Fehlerkompensation nur für den neuen Link ohne DB-Referenz, unklare Commit-Ergebnisse bleiben zur Prüfung erhalten. Screenshot-Slot transaktional ersetzen, bisherige Originaldatei behalten; Logo-/Screenshot-Fehlerkompensation. Keine Originale gelöscht.
- security:staged-uploads standardmäßig nur aggregierter Bericht; explizites --apply für über sieben Tage alte reguläre Single-Link-Dateien im bekannten privaten Staging-Schema, keine Symlinks oder unbekannten Einträge anfassen. Aufbewahrungs-/Betriebsfreigabe #469; kein geplanter Cleanup und kein --apply auf Dev ausgeführt. Legacy-Upload-Speicher getrennt (#450), Malware-/Quarantäne-Pipeline P05-03 (#418).
- 115 Tests/1390 Assertions grün, Runtime-Routen weiterhin 318. Dev-Aggregat: keine offenen Staging-Dateien oder Cleanup-Kandidaten; Ressourcen/Spiel 200, Attachment POST ohne CSRF 419. Keine authentifizierte Live-Upload-/Browserabnahme oder bestätigte effektive PHP-FPM-/Ingress-Grenzen; #451/#469 offen.

## Nachtrag — P01-04 Teil 5 (2026-12-01)

- Archivversionen: bestehender Delete-POST blendet per SoftDelete aus, keine physische Löschung. Neue POST-Route zum Wiederherstellen ausschließlich für admin-games und exakt zugeordnetes zurückgezogenes File; kanonische lesbare nichtleere Originaldatei vorausgesetzt, Sperrstatus und Grund unverändert. Separate bisherige Moderationsfreigabe bleibt admin/owner und aktive Version. DB-Transaktion/Row-Locks und atomarer ActivityLog-Eintrag mit Akteur, File-/Game-ID und Aktion. Keine Pfade oder privaten Daten in neuen Audit-Events. Aktualisierung aktiver Versionen prüft den Datensatz erneut unter Row-Lock. Keine Spielstands-/Hash-/Indexdaten gelöscht; Versionsdownload/Backup/Player-Zugriffe über aktive Relation abgewiesen. Eigene Spielstand-Exporte aus ausgeblendeten Versionen weiterhin möglich; neue Uploads und Player dort nicht erlaubt. Gast/fremdes Konto erhält keine gelöschten Metadaten über die Savegame-Exportansicht.
- Admin-UI: Bestätigung der Ausblend-/Restore-Aktionen, getrennte Liste, Hinweis für fehlende Originale und weiterhin gesperrte Versionen, de/en/es. Bestehende URLs beibehalten, eine neue Route, 319 Runtime-Routen. Kein allgemeines Wiederherstellen ganzer gelöschter Spiele und keine Integritäts-/Malware-Freigabe behauptet. Historische CLI-Konvertierung player:rar2zip sicher deaktiviert (Exit 1), nichtdestruktiver Ersatz #470 offen.
- 119 Tests/1459 Assertions grün; Dev-Gast-Smoke 200/405/419, Blade kompiliert. Lesender Dev-Audit 52 zurückgezogene Versionen, 51 Originale verfügbar, 1 nicht verfügbar (#471). Keine realen Änderungen an Originalen/Archivdatensätzen, keine authentifizierte Live- oder responsive Browserabnahme. #462 bleibt bis UI-/CI-Abnahme offen.

## Nachtrag — P01-04 Teil 6 (2026-12-01)

- CLI `player:createinfo <file>` standardmäßig lesende Vorschau; `--apply` nur für einen neuen Index einer expliziten aktiven ungesperrten ZIP-Spielversion mit unterstütztem Maker. Kanonischer Pfad, konsistentes ZIP-Verzeichnis, maximal 2.147.483.647 Eingabebytes, 20.000 Einträge, 4 GiB deklarierte entpackte Summe, 1024 Pfadbytes, 64 MiB pro ausgewähltem Player-Mitglied. Ablehnung von unsicheren Pfaden, Sonderdateien, Verschlüsselung, mehrdeutiger Wurzel/Key, fehlenden Pflichtdateien. Keine Extraktion, Ausführung oder Originaländerung. Atomarer Import unter File-Row-Lock, bestehende gleichwertige Indizes/IDs unverändert, abweichende Indizes standardmäßig nur Review. Separater CLI-Modus --reconcile mit lesendem Plan und expliziter --confirm-reconcile-Bestätigung (gebunden an Archiv-SHA256, IDs und Zeilen) erlaubt ausschließlich eindeutige EasyRPG-Wertkorrekturen und Ergänzungen ohne Löschung/Key-/Member- oder bestehende ID-Änderung; siehe [Reindex-Vertrag](PLAYER-INDEX-RECONCILIATION.md). Keine Massenoperation oder automatische Freigabe. Ressourcenlimits sind Anwendungsgrenzen, kein Beweis harter OS-/Worker-Isolation. Archiv-Kompatibilitätsreview #474 und Worker-/Hash-/RAR-Verarbeitung #452/#473/#470 offen.
- PlayerArchive: zusätzlich Archiv-/Verzeichnisgrößenlimit, verschlüsselte Mitglieder abweisen, indexgenaue Streamlesung und CRC32-Prüfung bei tatsächlicher Auslieferung. CRC ist keine Authentizitäts- oder Malware-Prüfung. Bei Archiv-Replacement alte abgeleitete Index-/Hash-Zuordnungen innerhalb der Persistenztransaktion entziehen; Original- und Hashdateien und Spielstände bleiben erhalten. MV-Ticket zusätzlich an ursprünglichen Storage-Identifikator gebunden, alte Tickets ohne Bindung abweisen. `player:test` (alter Hash-Indexer) deaktiviert, Ersatz #473; bestehende Hash-Auslieferung nicht deaktiviert. Keine Änderung der Routenanzahl (319).
- 125 Tests/1577 Assertions, Dev-CLI-Vorschau ohne --apply an drei öffentlich gelisteten Spielversionen (ein Indexabgleich 453 vs. 454 Einträge, zwei konservative Ablehnungen). Keine Dev-Indizes verändert. #472 nach grüner CI für den begrenzten Metadatenindexer prüfen; historische Spiel-/Browser-/Hash-Kompatibilität nicht behaupten. #474 separat offen.

## Nachtrag — P01-04 Teil 7 (2026-12-01)

- `player:test <gamefile-id>` ersetzt deaktivierten historischen Hash-Indexer. Nur explizite Einzeldatei, Vorschau ohne Schreiboperation, `--apply` ausschließlich manuell; kein HTTP- oder Scheduler-Auslöser. Nutzt dieselbe kanonische ZIP-Manifestprüfung und CRC-/Member-Lesung wie PlayerIndexBuilder/PlayerArchive, nur aktive ungesperrte EasyRPG-Versionen (Maker 2/3/9/11, keine NSFW für neue öffentliche Hash-Zuordnungen). Bestehender SHA-1-Download-Vertrag, zusätzlicher SHA-256-/Größenabgleich zur Wiederverwendung; widersprüchliche Blobs/Hash-IDs/Pfadzuordnungen nicht überschreiben. Keine MV-Skripte, EXE, DLL oder Saves neu indizieren. Vorab maximal 1 GiB ausgewählte entpackte Daten, 64 MiB pro Mitglied, 120 s kooperative Zeitgrenze, 128 MiB Speicherplatzreserve, nichtblockierender gemeinsamer Dateilock bei Apply. Kein harter Laufzeit-/Speichergrenzennachweis auf Dev allein durch CLI.
- Neue Dateien über exklusive temporäre Datei und atomaren No-Overwrite-Hardlink; unveränderte vorhandene Bytes und IDs. Parent-/File-Row-Locks, neue Zuordnungen erst nach Inhaltsprüfung und vollständiger Dateierzeugung in DB-Transaktion. Abweichende historische Relationen zur manuellen Prüfung; fehlende Blobs identischer Relationen reproduzierbar reparieren. Bei Prozess-/DB-Fehler können vollständige nicht referenzierte Ableitungen zurückbleiben, deren Wiederverwendung geprüft ist; kein automatischer Cleanup oder ACID-Versprechen zwischen Dateisystem und DB. Bestehende Download-Berechtigungen/URLs nicht erweitert. Vollständige historische Sichtbarkeit bleibt P01-05.
- 131 Tests/1750 Assertions im isolierten Testcontainer mit 384 MiB RAM, 1 CPU, 64 Prozessen, no-new-privileges, internem Testnetz. Dev-Vorschau als www-data: 453 Zuordnungen, 451 eindeutige fehlende Blobs; keine Dev-Publikation, keine echten Daten verändert. 319 Routen unverändert, HTTP-Smoke 200. #473 CI prüfen; dauerhafte isolierte Worker-/Last-/Spielabnahme #452, Altindex-Abgleich #474 und RAR #470 offen.

| GET\|HEAD | `library` | `LibraryController@index` | web, auth, throttle | enabled; own states only; hidden games generic; private no-store |
| GET\|HEAD | `library/export` | `LibraryController@export` | web, auth, throttle | own JSON data only even when disabled; private no-store |
| GET\|HEAD | `library/privacy` | `LibraryController@privacy` | web, auth, throttle | own entry IDs only even when disabled; private no-store |
| GET\|HEAD | `library/privacy/all` | `P04PrivacyController@show` | web, auth, throttle | own P04 privacy form even with flags off; private no-store |
| GET\|HEAD | `library/privacy/all/export` | `P04PrivacyController@export` | web, auth, throttle | own P04 NDJSON with stored bytes; no foreign selector; private no-store |
| POST | `library/privacy/all/erase` | `P04PrivacyController@erase` | web, auth, throttle | own confirmed P04 erasure, generation, CSRF; 409/503 on conflicts or unconfirmed cleanup |
| GET\|HEAD | `library/year` | `LibraryController@year` | web, auth, throttle | enabled; own visible retained data, bounded Berlin calendar year and months, legacy incompleteness, private no-store |
| GET\|HEAD | `library/resume/{save}` | `LibraryController@resume` | web, auth, throttle | enabled; own save, current play policy, exact indexed EasyRPG archive/slot; read-only redirect, private no-store |
| GET\|HEAD | `library/games/{game}` | `LibraryController@edit` | web, auth, throttle | enabled; own state, currently visible game |
| POST | `library/games/{game}` | `LibraryController@store` | web, auth, throttle | enabled; own state, current visibility, CSRF, validated fields |
| POST | `library/games/{game}/remove` | `LibraryController@remove` | web, auth, throttle | own entry only even when disabled, CSRF, explicit confirmation |

| POST | `library/games/{game}/mark` | `LibraryController@mark` | web, auth, throttle | enabled; own visible game, CSRF, one explicit marker, safe catalog return |
| GET\|HEAD | `library/resource-favorites` | `ResourceFavoriteController@index` | web, auth, throttle | isolated test database and flag only; own paginated IDs, private no-store |
| POST | `library/resource-favorites/{resource}` | `ResourceFavoriteController@replace` | web, auth, throttle | isolated test database and flag only; CSRF, explicit state, current erasure generation, private no-store |
| GET\|HEAD | `library/resource-collections` | `ResourceCollectionController@index` | web, auth, throttle | isolated candidate only; own paginated metadata, private no-store |
| GET\|HEAD | `library/resource-collections/{collection}` | `ResourceCollectionController@show` | web, auth, throttle | isolated candidate only; owner-only metadata and paginated membership IDs |
| POST | `library/resource-collections` | `ResourceCollectionController@create` | web, auth, throttle | isolated candidate only; CSRF, own title and generation |
| POST | `library/resource-collections/{collection}/rename` | `ResourceCollectionController@rename` | web, auth, throttle | owner only; CSRF, title, revision and generation |
| POST | `library/resource-collections/{collection}/remove` | `ResourceCollectionController@remove` | web, auth, throttle | owner only; CSRF, revision and generation; native HTML requires explicit confirmation, JSON contract unchanged |
| POST | `library/resource-collections/{collection}/items/{resource}` | `ResourceCollectionController@replaceItem` | web, auth, throttle | owner only; CSRF, explicit state and generation, no file access grant |

| GET\|HEAD | `lists/{listid}/edit` | `UserListController@edit` | web, auth | Owner only, private no-store, private foreign target 404 |
| POST | `lists/{listid}/edit` | `UserListController@update` | web, auth, throttle | Owner only, CSRF, metadata validation and revision conflict check |

| POST | `lists/{listid}/move/{gameid}` | `UserListController@move` | web, auth, throttle | Owner only, current visible neighboring games, CSRF, order revision |


## #734 — restricted privacy delivery (DEV acceptance, production default off)

| Methode | URI | Controller/Aktion | Registrierte Middleware | Aktueller Review |
|---|---|---|---|---|
| GET\|HEAD | `privacy-delivery` | `PrivacyDeliveryController@show` | web | feature enabled, guest only, exact HTTPS host, no-store, no regular authentication |
| POST | `privacy-delivery/login` | `PrivacyDeliveryController@login` | web, throttle | guest, CSRF, exact account-bound code, consume code, rotate guest session, 30 min server expiry |
| GET\|HEAD | `privacy-delivery/download` | `PrivacyDeliveryController@ready` | web, throttle | guest, restricted session and current account/issuer/generation/journal binding; no export |
| POST | `privacy-delivery/download` | `PrivacyDeliveryController@download` | web, throttle | CSRF, restricted session, atomic one-shot claim before complete own P04 export, no foreign selector, no-store, no erasure |
| GET\|HEAD | `privacy-delivery/operator` | `PrivacyDeliveryController@operator` | web, auth | exact approved active Owner, DEV synthetic only, private form |
| POST | `privacy-delivery/operator/issue` | `PrivacyDeliveryController@issue` | web, auth, throttle | CSRF, Owner password confirmation, verified case and suspended account, issue one code, replace previous grant, no-store |
| POST | `privacy-delivery/operator/revoke` | `PrivacyDeliveryController@revoke` | web, auth, throttle | CSRF, Owner password confirmation, revoke exact account grant, no-store |

2026-12-08 #751: three personal Backup profile routes registered in the matrix above. CI 48127439785 failed on their missing inventory entries, corrected without weakening the inventory assertion. Former server Env identity described in historical P01-02 notes is superseded by gated personal SHA256 Backup authentication, no legacy fallback. See BACKUP-DOWNLOAD.md.

- 09.12.2026 #451: private staged upload inventory bounded to 4096 observed entries with exact canonical layout, new paths reserve budget, incomplete scan refuses staging and all cleanup, unknown subtrees not traversed. Report includes completeness and scanned count. Explicit approved cleanup revalidates single-link filesystem identity before unlink. No automatic cleanup or DEV apply, existing retention approval gate #469 unchanged.
