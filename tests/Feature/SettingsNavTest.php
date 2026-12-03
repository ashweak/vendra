<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsNavTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_settings_page_has_the_side_menu_with_the_current_page_marked(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $pages = ['profile', 'appearance', 'photos', 'workflow', 'hours', 'knowledge', 'unanswered', 'assistant', 'messenger', 'billing', 'data'];

        foreach ($pages as $page) {
            $url = route('dashboard.settings.'.$page);
            $this->actingAs($owner)->get($url)->assertOk()
                ->assertSee('aria-label="Settings"', false)
                ->assertSeeInOrder(['Your business', 'Customers &amp; chat', 'Account'], false)
                ->assertSee('href="'.$url.'"', false)->assertSee('aria-current="page"', false)
                ->assertSee(route('dashboard.onboarding'), false);
        }
    }

    public function test_owner_pages_show_no_server_details(): void
    {
        config(['services.messenger.app_secret' => null, 'services.messenger.verify_token' => null]);
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $pages = ['profile', 'appearance', 'photos', 'workflow', 'hours', 'knowledge', 'unanswered', 'assistant', 'messenger', 'billing', 'data'];
        $urls = array_merge(array_map(fn ($p) => route('dashboard.settings.'.$p), $pages), [route('dashboard.account'), route('dashboard.overview'), route('dashboard.team.index')]);

        foreach ($urls as $url) {
            $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();
            foreach (['FB_APP_SECRET', 'FB_VERIFY_TOKEN', 'VAPID', 'README', 'administrator', 'server settings', 'artisan', '/webhooks/'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, "$url shows \"$secret\"");
            }
        }
        $this->actingAs($owner)->get(route('dashboard.settings.messenger'))->assertSee('Not available yet');
    }

    public function test_a_manager_on_the_hours_page_sees_no_settings_menu(): void
    {
        $b = $this->makeBusiness();
        $manager = $this->addMember($b, 'manager');

        $this->actingAs($manager)->get(route('dashboard.settings.hours'))->assertOk()->assertDontSee('aria-label="Settings"', false);
    }

    public function test_detail_pages_put_the_back_button_in_the_top_bar(): void
    {
        $b = $this->makeBusiness();
        $owner = $this->addMember($b, 'owner');
        $item = $b->catalogItems()->create(['type' => 'service', 'name' => 'Classic Haircut', 'category' => 'Hair', 'price_cents' => 25000, 'duration_minutes' => 45]);

        foreach ([route('dashboard.catalog.edit', $item->id), route('dashboard.catalog.create'), route('dashboard.catalog.import')] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()
                ->assertSee('href="'.route('dashboard.catalog.index').'"', false)
                ->assertSee('aria-label="Back to Catalog"', false)
                ->assertDontSee('← Catalog</a>', false);
        }
    }
}
