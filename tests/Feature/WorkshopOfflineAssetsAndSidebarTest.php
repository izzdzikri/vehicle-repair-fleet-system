<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopOfflineAssetsAndSidebarTest extends TestCase
{
    use DatabaseTransactions;

    public function test_vite_manifest_exists_and_views_load_local_assets_without_external_cdns(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('resources/css/app.css', $manifest);
        $this->assertArrayHasKey('resources/js/app.js', $manifest);
        $this->assertArrayHasKey('resources/js/charts.js', $manifest);
        $this->assertArrayHasKey('resources/js/kanban.js', $manifest);
        $this->assertArrayHasKey('resources/js/scanner.js', $manifest);

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        // Guest login page loads local Vite bundle without external CDN links
        $loginRes = $this->get('/login');
        $loginRes->assertStatus(200);
        $loginRes->assertSee('/build/assets/', false);
        $loginRes->assertDontSee('cdn.tailwindcss.com', false);
        $loginRes->assertDontSee('cdn.jsdelivr.net', false);
        $loginRes->assertDontSee('unpkg.com', false);
        $loginRes->assertDontSee('fonts.googleapis.com', false);

        // Authenticated workshop pages load local Vite assets with zero external CDN links
        foreach (['/admin/dashboard', '/admin/job-cards/board', '/admin/reports', '/admin/spare-parts'] as $uri) {
            $res = $this->actingAs($admin)->get($uri);
            $res->assertStatus(200);
            $res->assertSee('/build/assets/', false);
            $res->assertDontSee('cdn.tailwindcss.com', false);
            $res->assertDontSee('cdn.jsdelivr.net', false);
            $res->assertDontSee('unpkg.com', false);
            $res->assertDontSee('fonts.googleapis.com', false);
        }
    }

    public function test_admin_sidebar_renders_rd_lab_as_collapsible_bottom_section(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $dashRes = $this->actingAs($admin)->get('/admin/dashboard');
        $dashRes->assertStatus(200);
        $dashHtml = $dashRes->getContent();

        $activityPos = strpos($dashHtml, 'Activity Log');
        $rdPos = strpos($dashHtml, 'R&amp;D / AI Lab');
        $this->assertNotFalse($activityPos);
        $this->assertNotFalse($rdPos);
        $this->assertGreaterThan($activityPos, $rdPos);

        // Collapsed by default outside R&D routes
        $dashRes->assertSee('x-data="{ open: false }"', false);

        // Expanded automatically when visiting an R&D page
        $rdRes = $this->actingAs($admin)->get('/admin/researcher-panel');
        $rdRes->assertStatus(200);
        $rdRes->assertSee('x-data="{ open: true }"', false);
    }
}
