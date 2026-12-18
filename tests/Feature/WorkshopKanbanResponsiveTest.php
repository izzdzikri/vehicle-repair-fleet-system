<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopKanbanResponsiveTest extends TestCase
{
    use DatabaseTransactions;

    public function test_kanban_board_renders_responsive_grid_container_and_top_accents(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        foreach (['/admin/job-cards/board', '/staff/job-cards/board'] as $uri) {
            $actor = str_starts_with($uri, '/admin') ? $admin : $staff;

            $res = $this->actingAs($actor)->get($uri);
            $res->assertStatus(200);

            $res->assertSee('.kanban-board-wrapper', false);
            $res->assertSee('.kanban-grid', false);
            $res->assertSee('kanbanLayoutControls()', false);
            $res->assertSee('Fit Screen');
            $res->assertSee('Scroll Row');
            $res->assertSee('Hide Completed');

            // Top-only accent stripe rather than 4-sided colored border
            $res->assertSee('border-t-4 border-t-amber-400', false);
            $res->assertDontSee('border-t-4 border-amber-400', false);
        }
    }
}
