<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;

final class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public static function publicRoutes(): array
    {
        return [['/login'], ['/games'], ['/board'], ['/developer'], ['/makers'], ['/faq']];
    }

    #[DataProvider('publicRoutes')]
    public function test_public_page_is_available(string $path): void
    {
        $this->get($path)->assertOk();
    }

    public function test_private_page_returns_unauthorized_json_to_guest(): void
    {
        $this->getJson('/savegames/manager')->assertUnauthorized();
    }
}
