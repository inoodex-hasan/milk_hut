<?php

namespace Database\Seeders;

use App\Models\InvoiceTemplate;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SingleClientSeeder extends Seeder
{
    /**
     * Seed the single-client company workspace, owner user, default warehouse, and invoice templates.
     */
    public function run(): void
    {
        $owner = User::firstOrCreate(
            ['email' => 'admin@company.com'],
            [
                'name' => 'Company Owner',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'is_super_admin' => false,
            ]
        );

        $team = Team::firstOrCreate(
            ['id' => 1],
            [
                'user_id' => $owner->id,
                'name' => 'My Company',
                'personal_team' => false,
                'currency_code' => 'BDT',
                'currency_symbol' => '৳',
                'invoice_prefix' => 'INV-',
                'po_prefix' => 'PO-',
                'invoice_template' => 'invoice_pdf1',
                'status' => 'active',
            ]
        );

        $owner->forceFill(['current_team_id' => $team->id])->save();

        if (!$team->users()->where('user_id', $owner->id)->exists()) {
            $team->users()->attach($owner->id, ['role' => 'owner']);
        }

        if (class_exists(RolesAndPermissionsSeeder::class)) {
            RolesAndPermissionsSeeder::seedRolesForTeam($team->id);
            if (function_exists('setPermissionsTeamId')) {
                setPermissionsTeamId($team->id);
            }
            $owner->assignRole('owner');
        }

        Warehouse::firstOrCreate(
            ['team_id' => $team->id, 'is_default' => true],
            [
                'name' => 'Main Store',
                'code' => 'MAIN-01',
                'type' => 'warehouse',
                'is_active' => true,
            ]
        );

        if (Schema::hasTable('invoice_templates')) {
            foreach ([
                ['key' => 'invoice_pdf1', 'name' => 'Classic Business', 'is_active' => true, 'is_default' => true],
                ['key' => 'invoice_pdf2', 'name' => 'Modern Minimal', 'is_active' => true, 'is_default' => false],
                ['key' => 'invoice_pdf3', 'name' => 'Compact Thermal', 'is_active' => true, 'is_default' => false],
            ] as $tpl) {
                InvoiceTemplate::firstOrCreate(['key' => $tpl['key']], $tpl);
            }
        }
    }
}
