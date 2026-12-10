<?php

namespace App\Http\Controllers;

use App\Models\BoardThread;
use App\Models\Game;
use App\Models\GamesCoupdecoeur;
use App\Models\News;
use App\Models\Shoutbox;
use App\Services\ArchiveDownload;
use App\Support\BoardUnread;
use App\Support\GameVisibility;
use App\Support\PublicCatalogStatistics;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class IndexController extends Controller
{
    public function index()
    {
        $user = \Auth::user();
        $settings = $user?->settings;
        $allowNsfw = GameVisibility::allowsNsfw($user);
        $enabled = fn (string $key): bool => ! $settings || (int) $settings->{$key} !== 1;

        $widgets = [
            'cdc' => $enabled('disable_widget_cdc'),
            'latestadded' => $enabled('disable_widget_gamesadded'),
            'latestreleased' => $enabled('disable_widget_gamesreleased'),
            'topalltime' => $enabled('disable_widget_alltimetop'),
            'news' => $enabled('disable_widget_news'),
            'board' => $enabled('disable_widget_board'),
            'stats' => $enabled('disable_widget_stats'),
            'shoutbox' => $user !== null && $enabled('disable_widget_shoutbox'),
        ];

        $cdc = $widgets['cdc']
            ? GamesCoupdecoeur::with('game')
                ->whereHas('game', fn ($query) => $query->catalogVisible($allowNsfw)->where('games.invisible_on_start_page', 0))
                ->orderByDesc('created_at')->orderByDesc('id')->first()
            : null;
        $featured = $cdc?->game ?? $this->getRandomVisibleGame($allowNsfw);
        $latestadded = $widgets['latestadded']
            ? $this->baseHomeGameQuery($allowNsfw)->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get()
            : collect();
        $latestreleased = $widgets['latestreleased']
            ? $this->baseHomeGameQuery($allowNsfw)->where('release_type', '!=', 99)
                ->whereNotNull('release_date')->orderByDesc('release_date')->orderByDesc('id')->limit(4)->get()
            : collect();
        $topalltime = $widgets['topalltime']
            ? $this->baseHomeGameQuery($allowNsfw)->orderByDesc('avg')->orderByDesc('voteup')->orderBy('id')->limit(4)->get()
            : collect();

        // A modest number of recorded votes and a positive balance, not an
        // editorial endorsement or a claim that the game is playable.
        $hiddenGems = $widgets['topalltime']
            ? $this->baseHomeGameQuery($allowNsfw)
                ->whereNotIn('id', $topalltime->pluck('id')->merge($featured ? [$featured->id] : [])->all())
                ->where('voteup', '>', 0)
                ->whereRaw('voteup > COALESCE(votedown, 0)')
                ->whereRaw('voteup + COALESCE(votedown, 0) <= 5')
                ->orderBy('created_at')->orderBy('id')->limit(4)->get()
            : collect();

        // The release preference also controls the historical release panel.
        $historical = $widgets['latestreleased'] ? $this->historicalRelease($allowNsfw) : null;
        $homeGames = new Collection([...$latestadded, ...$latestreleased, ...$topalltime, ...$hiddenGems, ...array_filter([$featured, $historical['game'] ?? null])]);
        $homeGames->loadMissing(['maker:id,title,short', 'language:id,name,short',
            'screenshots' => fn ($query) => $query->select('id', 'game_id', 'screenshot_id', 'filename')->where('screenshot_id', 1),
        ]);
        // Check the actual title-image availability once per selected game. Missing
        // or unsafe paths are represented by an accessible neutral card, never a raw storage URL.
        $previewGameIds = $homeGames->unique('id')->filter(function (Game $game): bool {
            $screenshot = $game->screenshots->first();
            if (! $screenshot) {
                return false;
            }
            try {
                return app(ArchiveDownload::class)->pathOrMissing($screenshot->filename, 'screenshots') !== null;
            } catch (HttpExceptionInterface $error) {
                if ($error->getStatusCode() !== 404) {
                    throw $error;
                }
                return false;
            }
        })->pluck('id')->all();

        $news = $widgets['news']
            ? News::query()
                ->where('approved', 1)->whereNull('deleted_at')
                ->orderByDesc('created_at')->orderByDesc('id')->limit(3)->get()
            : collect();
        $threads = $widgets['board']
            ? BoardThread::with(['last_user:id,name', 'cat:id,title'])
                ->orderByDesc('last_created_at')->orderByDesc('id')->limit(4)->get()
            : collect();
        $upcomingEvents = $user?->can('viewAny', \App\Models\Event::class)
            ? \App\Models\Event::with('settings')->withCount('users_registered')
                ->whereHas('settings')->where('end_date', '>=', now())
                ->orderBy('start_date')->orderBy('id')->limit(3)->get()
            : collect();
        $firstUnreadPosts = BoardUnread::firstPosts($threads, $user?->id);
        $unreadThreadIds = array_keys($firstUnreadPosts);
        $shoutbox = $widgets['shoutbox']
            ? collect(Cache::remember(Shoutbox::HOME_CACHE_KEY, now()->addMinutes(2), fn () =>
                Shoutbox::publiclyVisible()->with('user:id,name')->orderByDesc('created_at')->orderByDesc('id')->limit(5)
                    ->get()->reverse()->values()->map(fn (Shoutbox $shout) => [
                        'shout_md'=>$shout->shout_md,
                        'shout_html'=>$shout->shout_html,
                        'created_at'=>$shout->created_at?->toDateTimeString(),
                        'user'=>$shout->user ? ['id'=>$shout->user->id,'name'=>$shout->user->name] : null,
                    ])->all()))
            : collect();

        // Public counts are revalidated on every request and never include opt-in content.
        $stats = $widgets['stats'] ? PublicCatalogStatistics::totals() : [
            'stats_gamecount' => 0, 'stats_filecount' => 0, 'stats_downloadcount' => 0,
            'stats_totalsize' => 0, 'stats_commentcount' => 0, 'size' => '',
        ];

        return view('index.index', array_merge($stats, compact(
            'widgets', 'cdc', 'featured', 'latestadded', 'latestreleased', 'topalltime', 'hiddenGems',
            'previewGameIds', 'news', 'threads', 'unreadThreadIds', 'firstUnreadPosts', 'shoutbox', 'historical', 'upcomingEvents'
        )));
    }

    private function baseHomeGameQuery(bool $allowNsfw)
    {
        return Game::query()->select([
            'id', 'title', 'subtitle', 'maker_id', 'lang_id', 'created_at',
            'release_date', 'release_type', 'voteup', 'votedown', 'avg', 'invisible_on_start_page', 'nsfw',
        ])->catalogVisible($allowNsfw)->where('games.invisible_on_start_page', 0);
    }

    private function historicalRelease(bool $allowNsfw): ?array
    {
        $today = now()->startOfDay();
        // Use the same documented release field/type as the recent-release
        // section. Unknown dates and future/current-year releases are not anniversaries.
        $base = $this->baseHomeGameQuery($allowNsfw)
            ->where('release_type', '!=', 99)
            ->whereBetween('release_date', ['1900-01-01', $today->copy()->startOfYear()->subDay()->toDateString()]);
        $validDate = static function (Game $game): bool {
            $date = (string) $game->release_date;
            return preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
                && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
        };
        $game = (clone $base)->whereMonth('release_date', $today->month)
            ->whereDay('release_date', $today->day)
            ->orderBy('release_date')->orderBy('id')->limit(12)->get()->first($validDate);
        $anniversary = $game !== null;
        if (!$game) {
            // An explicitly labelled dated archive find, not a fictional anniversary.
            $game = (clone $base)->orderBy('release_date')->orderBy('id')->limit(12)->get()->first($validDate);
        }
        return $game ? [
            'game' => $game,
            'anniversary' => $anniversary,
            'years' => $today->year - (int) substr($game->release_date, 0, 4),
        ] : null;
    }

    public function random()
    {
        $game = $this->getRandomVisibleGame(GameVisibility::allowsNsfw(\Auth::user()));

        return redirect()->to($game ? route('games.show', $game->id) : url('/games'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function getRandomVisibleGame(bool $allowNsfw): ?Game
    {
        $query = $this->baseHomeGameQuery($allowNsfw);
        $count = (clone $query)->count();
        if ($count === 0) {
            return null;
        }

        // Every eligible row has the same chance, even with gaps in IDs.
        // Fall back to the first currently eligible row if the count changes.
        return (clone $query)->orderBy('id')->offset(random_int(0, $count - 1))->first()
            ?? $query->orderBy('id')->first();
    }
}
