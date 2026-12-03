<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;

final class DesignSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_reference_requires_explicit_development_origin_and_host(): void
    {
        config(['app.url' => 'https://dev.rmarchiv.de']);
        $this->get('https://dev.rmarchiv.de/design-system')->assertOk()
            ->assertSee('data-rm-theme="modern"', false)
            ->assertSee('id="rm-theme-preview"', false)
            ->assertSee('data-state="empty"', false)
            ->assertSee('data-state="loading"', false)
            ->assertSee('data-state="error"', false)
            ->assertSee('data-state="forbidden"', false)
            ->assertSee('data-state="disabled"', false)
            ->assertSee('data-state="success"', false)
            ->assertSee('name="robots" content="noindex, nofollow"', false);
        $this->get('https://rmarchiv.de/design-system')->assertNotFound();
        config(['app.url' => 'https://rmarchiv.de']);
        $this->get('https://dev.rmarchiv.de/design-system')->assertNotFound();
    }

    public function test_editorial_translation_files_have_complete_keys_in_supported_languages(): void
    {
        foreach (glob(lang_path('de/*.php')) as $file) {
            $name = basename($file);
            // The legacy application catalogue and framework validation are separate migration scopes.
            if (in_array($name, ['app.php','validation.php'], true)) continue;
            $expected = \Illuminate\Support\Arr::dot(require $file);
            foreach (['de','en','es'] as $locale) {
                $path = lang_path($locale.'/'.$name);
                $this->assertFileExists($path);
                $actual = \Illuminate\Support\Arr::dot(require $path);
                $this->assertSame([], array_diff_key($expected,$actual), $locale.'/'.$name.' missing keys');
                $this->assertSame([], array_diff_key($actual,$expected), $locale.'/'.$name.' extra keys');
                foreach ($actual as $key=>$value) {
                    $this->assertIsString($value, $locale.'/'.$name.'.'.$key);
                    $this->assertNotSame('', trim($value), $locale.'/'.$name.'.'.$key);
                    $this->assertStringNotContainsString('TODO:', $value, $locale.'/'.$name.'.'.$key);
                }
            }
        }
    }

    public function test_legacy_application_catalog_has_matching_translations(): void
    {
        $catalogs = [];
        foreach (['de','en','es'] as $locale) {
            $catalog = require lang_path($locale.'/app.php');
            unset($catalog['LLH:obsolete']);
            $flat = \Illuminate\Support\Arr::dot($catalog);
            unset($flat['month.0']);
            ksort($flat);
            $catalogs[$locale] = $flat;
            foreach ($flat as $key => $value) {
                $this->assertIsString($value, $locale.'.'.$key);
                $this->assertNotSame('', trim($value), $locale.'.'.$key);
                $this->assertStringNotContainsString('TODO:', $value, $locale.'.'.$key);
            }
        }
        foreach (['en','es'] as $locale) {
            $this->assertSame(array_keys($catalogs['de']), array_keys($catalogs[$locale]), $locale);
        }
    }

    public function test_shared_controls_are_semantic_and_translation_keys_are_complete(): void
    {
        $keys = array_keys(require lang_path('de/design.php'));
        foreach (['de', 'en', 'es'] as $locale) {
            app()->setLocale($locale);
            $translation = require lang_path($locale.'/design.php');
            $this->assertSame($keys, array_keys($translation));
            foreach ($translation as $value) {
                $this->assertNotEmpty($value);
            }
            $html = Blade::render('<x-common.page-heading :title="$title" :description="$description" icon="fa-gamepad"><x-slot:actions><a href="/games">{{ __("app.games") }}</a></x-slot:actions><span>Breadcrumb fixture</span></x-common.page-heading>', ['title' => '<b>Fixture title</b>', 'description' => '<script>Fixture description</script>']);
            $this->assertStringContainsString('class="rm-page-heading"', $html);
            $this->assertStringContainsString('&lt;b&gt;Fixture title&lt;/b&gt;', $html);
            $this->assertStringNotContainsString('<script>Fixture description</script>', $html);
            $this->assertStringContainsString('rm-page-actions', $html);
            $this->assertStringContainsString('Breadcrumb fixture', $html);
            $html = Blade::render('<x-common.theme-control id="test-theme" />');
            $this->assertStringContainsString(__('design.appearance'), $html);
            $this->assertStringContainsString('for="test-theme"', $html);
            $this->assertStringContainsString('aria-describedby="test-theme-help"', $html);
            $html = Blade::render('<x-common.iconbutton icon="fa fa-check" class="btn-primary" type="submit" showtextfrom="lg">{{ __("design.primary") }}</x-common.iconbutton>');
            $this->assertStringContainsString('aria-label="'.e(__('design.primary')).'"', $html);
            $this->assertStringContainsString('type="submit"', $html);
            $this->assertStringContainsString('btn-primary', $html);
            $this->assertStringNotContainsString('btn-secondary', $html);
            $this->assertStringContainsString('aria-hidden="true"', $html);
            $progress = Blade::render('<x-common.progressbar :percent="120" :has-text="true" />');
            $this->assertStringContainsString('aria-valuenow="100.00"', $progress);
            $this->assertStringContainsString('role="progressbar"', $progress);
            $this->assertStringContainsString('width: 100.00%', $progress);
            $state = Blade::render('<x-common.state state="error" :announce="true">{{ __("design.error_help") }}</x-common.state>');
            $this->assertStringContainsString('role="alert"', $state);
            $this->assertStringContainsString(__('design.error_help'), $state);
        }
    }
}
