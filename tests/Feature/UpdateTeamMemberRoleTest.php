<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UpdateTeamMemberRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_member_roles_can_be_updated(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->withPersonalTeam()->create();
        RolesAndPermissionsSeeder::seedRolesForTeam($user->currentTeam->id);

        $user->currentTeam->users()->attach(
            $otherUser = User::factory()->create(), ['role' => 'admin']
        );

        $this->actingAs($user)
            ->put(route('settings.team.members.update', $otherUser), ['role' => 'staff'])
            ->assertRedirect();

        $this->assertEquals('staff', DB::table('team_user')
            ->where('team_id', $user->currentTeam->id)
            ->where('user_id', $otherUser->id)
            ->value('role'));
    }

    public function test_only_team_owner_can_update_team_member_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->withPersonalTeam()->create();
        RolesAndPermissionsSeeder::seedRolesForTeam($user->currentTeam->id);

        $user->currentTeam->users()->attach(
            $otherUser = User::factory()->create(), ['role' => 'admin']
        );

        $this->actingAs($otherUser)
            ->put(route('settings.team.members.update', $otherUser), ['role' => 'staff'])
            ->assertForbidden();

        $this->assertEquals('admin', DB::table('team_user')
            ->where('team_id', $user->currentTeam->id)
            ->where('user_id', $otherUser->id)
            ->value('role'));
    }
}
