<?php

namespace App\Http\Controllers;

use App\Models\BoardThread;
use App\Models\Developer;
use App\Models\Game;
use App\Models\News;
use App\Models\User;
use App\Support\SiteEnvironment;
use Sitemap;

class SitemapController extends Controller
{
    private function requirePublicSite(): void
    {
        abort_unless(SiteEnvironment::isPublic(request()), 404);
    }

    private function publicUrl(string $route, array $parameters = []): string
    {
        return SiteEnvironment::canonical(
            \Illuminate\Http\Request::create(route($route, $parameters, false))
        );
    }

    public function index()
    {
        $this->requirePublicSite();
        foreach (['users', 'games', 'developer', 'board', 'news'] as $name) {
            Sitemap::addSitemap($this->publicUrl('sitemap.'.$name));
        }
        return Sitemap::index();
    }

    public function users()
    {
        $this->requirePublicSite();
        foreach (User::query()->whereNull('banned_at')->select('id', 'created_at')->cursor() as $user) {
            Sitemap::addTag($this->publicUrl('users.show', [$user->id]), $user->created_at, 'monthly', '0.8');
        }
        return Sitemap::render();
    }

    public function games()
    {
        $this->requirePublicSite();
        // Sitemap is deliberately conservative, independent of the visitor's session.
        foreach (Game::query()->whereNull('deleted_at')->where('is_banned', 0)
            ->where('nsfw', 0)->where('client_visible', 1)->where('invisible_on_start_page', 0)
            ->select('id', 'created_at')->cursor() as $game) {
            $tag = Sitemap::addTag($this->publicUrl('games.show', [$game->id]), $game->created_at, 'monthly', '0.8');
            $tag->addImage($this->publicUrl('screenshot.show', [$game->id, 1]), 'Titlescreen');
        }
        return Sitemap::render();
    }

    public function developer()
    {
        $this->requirePublicSite();
        foreach (Developer::query()->whereNull('deleted_at')->select('id', 'created_at')->cursor() as $developer) {
            Sitemap::addTag($this->publicUrl('developer.show', [$developer->id]), $developer->created_at, 'monthly', '0.8');
        }
        return Sitemap::render();
    }

    public function board()
    {
        $this->requirePublicSite();
        foreach (BoardThread::query()->whereHas('cat')->whereHas('posts')
            ->select('id', 'updated_at')->cursor() as $thread) {
            Sitemap::addTag($this->publicUrl('board.thread.show', [$thread->id]).'?page=1', $thread->updated_at, 'daily', '0.8');
        }
        return Sitemap::render();
    }

    public function news()
    {
        $this->requirePublicSite();
        foreach (News::query()->where('approved', 1)->whereNull('deleted_at')
            ->select('id', 'created_at')->cursor() as $news) {
            Sitemap::addTag($this->publicUrl('news.show', [$news->id]), $news->created_at, 'monthly', '0.8');
        }
        return Sitemap::render();
    }
}
