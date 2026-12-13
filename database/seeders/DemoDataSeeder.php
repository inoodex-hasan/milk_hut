<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\Team;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $team = Team::first();
        if (!$team) {
            return;
        }
        $teamId = $team->id;

        // 1. Outlets (up to 3 total including Main Store)
        $main = Warehouse::where('team_id', $teamId)->first();
        $dhanmondi = Warehouse::firstOrCreate(
            ['team_id' => $teamId, 'code' => 'DHN-01'],
            [
                'name' => 'Dhanmondi Outlet',
                'type' => 'outlet',
                'address' => 'Road 27, Dhanmondi, Dhaka',
                'latitude' => 23.7465,
                'longitude' => 90.3760,
                'delivery_radius_km' => 8,
                'is_active' => true,
            ]
        );
        $banani = Warehouse::firstOrCreate(
            ['team_id' => $teamId, 'code' => 'BAN-01'],
            [
                'name' => 'Banani Outlet',
                'type' => 'outlet',
                'address' => 'Road 11, Banani, Dhaka',
                'latitude' => 23.7937,
                'longitude' => 90.4066,
                'delivery_radius_km' => 8,
                'is_active' => true,
            ]
        );

        // 2. Categories (3)
        $catMilk = ProductCategory::firstOrCreate(['team_id' => $teamId, 'name' => 'Fresh Milk'], ['slug' => 'fresh-milk']);
        $catGhee = ProductCategory::firstOrCreate(['team_id' => $teamId, 'name' => 'Ghee & Butter'], ['slug' => 'ghee-butter']);
        $catCurd = ProductCategory::firstOrCreate(['team_id' => $teamId, 'name' => 'Yogurt & Curd'], ['slug' => 'yogurt-curd']);

        // 3. Brands (3)
        $brandFarm = Brand::firstOrCreate(['team_id' => $teamId, 'name' => 'Milk Hut Farm'], ['slug' => 'milk-hut-farm']);
        $brandAarong = Brand::firstOrCreate(['team_id' => $teamId, 'name' => 'Aarong Dairy'], ['slug' => 'aarong-dairy']);
        $brandPran = Brand::firstOrCreate(['team_id' => $teamId, 'name' => 'Pran Dairy'], ['slug' => 'pran-dairy']);

        // 4. Products (3) + Stock Levels
        $products = [
            [
                'sku' => 'MH-MILK-1L',
                'name' => 'Fresh Cow Milk 1L',
                'category_id' => $catMilk->id,
                'brand_id' => $brandFarm->id,
                'unit' => 'Ltr',
                'cost_price' => 75,
                'unit_price' => 95,
                'reorder_level' => 20,
            ],
            [
                'sku' => 'MH-GHEE-500',
                'name' => 'Pure Desi Ghee 500g',
                'category_id' => $catGhee->id,
                'brand_id' => $brandAarong->id,
                'unit' => 'Jar',
                'cost_price' => 620,
                'unit_price' => 780,
                'reorder_level' => 10,
            ],
            [
                'sku' => 'MH-CURD-500',
                'name' => 'Sweet Curd 500g',
                'category_id' => $catCurd->id,
                'brand_id' => $brandPran->id,
                'unit' => 'Cup',
                'cost_price' => 110,
                'unit_price' => 150,
                'reorder_level' => 15,
            ],
        ];

        $outlets = array_filter([$main, $dhanmondi, $banani]);
        foreach ($products as $pData) {
            $product = Product::firstOrCreate(
                ['team_id' => $teamId, 'sku' => $pData['sku']],
                array_merge($pData, ['is_active' => true])
            );
            foreach ($outlets as $outlet) {
                StockLevel::firstOrCreate(
                    ['team_id' => $teamId, 'warehouse_id' => $outlet->id, 'product_id' => $product->id, 'product_variant_id' => null],
                    ['quantity' => 50, 'reserved_quantity' => 0]
                );
            }
        }

        // 5. Customers (3)
        foreach ([
            ['name' => 'Rahim Uddin', 'phone' => '01711000001', 'address' => 'House 12, Dhanmondi, Dhaka', 'delivery_area' => 'Dhanmondi', 'latitude' => 23.7470, 'longitude' => 90.3750],
            ['name' => 'Karim Ahmed', 'phone' => '01711000002', 'address' => 'Road 8, Banani, Dhaka', 'delivery_area' => 'Banani', 'latitude' => 23.7940, 'longitude' => 90.4050],
            ['name' => 'Nusrat Jahan', 'phone' => '01711000003', 'address' => 'Block C, Gulshan 1, Dhaka', 'delivery_area' => 'Gulshan', 'latitude' => 23.7805, 'longitude' => 90.4167],
        ] as $c) {
            Customer::firstOrCreate(['team_id' => $teamId, 'phone' => $c['phone']], $c);
        }

        // 6. Vendors / Suppliers (3)
        foreach ([
            ['name' => 'Sirajganj Dairy Farm', 'phone' => '01811000001', 'address' => 'Sirajganj', 'is_active' => true],
            ['name' => 'Pabna Milk Producers', 'phone' => '01811000002', 'address' => 'Pabna', 'is_active' => true],
            ['name' => 'Dhaka Cold Chain Co.', 'phone' => '01811000003', 'address' => 'Tejgaon, Dhaka', 'is_active' => true],
        ] as $v) {
            Supplier::firstOrCreate(['team_id' => $teamId, 'phone' => $v['phone']], $v);
        }

        // 7. Employees (2)
        foreach ([
            ['employee_code' => 'EMP-001', 'name' => 'Sajib Hossain', 'phone' => '01911000001', 'designation' => 'Delivery Rider', 'department' => 'Logistics', 'basic_salary' => 15000, 'status' => 'active'],
            ['employee_code' => 'EMP-002', 'name' => 'Tariqul Islam', 'phone' => '01911000002', 'designation' => 'Outlet Manager', 'department' => 'Operations', 'basic_salary' => 25000, 'status' => 'active'],
        ] as $e) {
            Employee::firstOrCreate(['team_id' => $teamId, 'phone' => $e['phone']], $e);
        }

        // 8. Default Cash Account (1)
        FinancialAccount::firstOrCreate(
            ['team_id' => $teamId, 'name' => 'Main Cash Register'],
            ['type' => 'cash', 'current_balance' => 10000, 'is_default' => true, 'is_active' => true]
        );
    }
}
