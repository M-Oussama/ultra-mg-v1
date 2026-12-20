<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Benefit;
use Illuminate\Support\Facades\DB;
use App\Models\ProductionMonthlyPrice;
use App\Models\Sale;
use App\Models\User;
use App\Services\ProductionMonthlyPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductionMonthlyPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_price_edit_is_scoped_to_sale_month_and_department(): void
    {
        Sanctum::actingAs(User::factory()->create(['email'=>'admin@gmail.com']));
        $a = Department::create(['name'=>'A','department_type'=>'production']);
        $b = Department::create(['name'=>'B','department_type'=>'production']);
        $client = DB::table('clients')->insertGetId(['name'=>'Buyer','city_id'=>1]);
        $product = DB::table('products')->insertGetId(['name'=>'Jar','weight'=>500,'tax_rate'=>0,'price'=>500]);
        foreach (['raw_material'=>999, 'extra'=>10] as $type=>$amount) {
            $component = DB::table('product_cost_components')->insertGetId(['name'=>$type,'cost_type'=>$type]);
            DB::table('product_cost_component_prices')->insert(['component_id'=>$component,'amount'=>$amount]);
            DB::table('product_cost_component_assignments')->insert(['component_id'=>$component,'product_id'=>$product]);
        }
        foreach ([[$a,1,100],[$a,2,200],[$b,1,300]] as [$department,$month,$price]) {
            $period = ['department_id'=>$department->id,'year'=>2024,'month'=>$month];
            ProductionMonthlyPrice::create($period + ['price_per_kg'=>$price]);
            $date = sprintf('2024-%02d-15',$month);
            $sale = Sale::create(['department_id'=>$department->id,'client_id'=>$client,'sale_date'=>$date,'total_amount'=>1000]);
            $sale->saleItems()->create(['client_id'=>$client,'product_id'=>$product,'quantity'=>2,'price'=>500,'total_price'=>1000,'sale_date'=>$date]);
            $reports[] = Benefit::create($period + ['benefit'=>1000 - $price - 20]);
        }
        $global = Benefit::create(['month'=>1,'year'=>2024]);
        $url = '/api/pos/benefits/analysis?from=2024-01-01&to=2024-02-29';
        $this->getJson($url)->assertOk()->assertJsonPath('total_cost',660);
        $this->postJson("/api/pos/sales/production-price/{$a->id}", [
            'month'=>1,'year'=>2024,'price_per_kg'=>150,
        ])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('total_cost',710);
        $this->assertEquals(830,$reports[0]->fresh()->benefit);
        $this->assertEquals(1510,$global->fresh()->benefit);
        foreach ([$reports[1],$reports[2]] as $untouched) {
            $this->assertEquals($untouched->benefit,$untouched->fresh()->benefit);
            $this->assertDatabaseMissing('product_benefits',['benefit_id'=>$untouched->id]);
        }
    }

    public function test_current_production_month_requires_an_entered_price(): void
    {
        $department = Department::create(['name' => 'Factory', 'department_type' => 'production']);
        $service = app(ProductionMonthlyPriceService::class);
        $current = now()->toDateString();

        $this->assertNotNull($service->requiredPrice($department->id, $current));
        $this->expectException(ValidationException::class);
        Sale::create(['department_id' => $department->id, 'sale_date' => $current]);
    }

    public function test_past_and_resell_months_are_optional_and_entered_price_unlocks_current_month(): void
    {
        $department = Department::create(['name' => 'Factory', 'department_type' => 'production']);
        $resell = Department::create(['name' => 'Shop', 'department_type' => 'resell']);
        $service = app(ProductionMonthlyPriceService::class);
        $current = now()->toDateString();
        $previous = now()->subMonthNoOverflow()->toDateString();
        $next = now()->addMonthNoOverflow()->toDateString();
        $this->assertNull($service->requiredPrice($department->id, $previous));
        $this->assertNotNull($service->requiredPrice($department->id, $next));
        $this->assertNull($service->requiredPrice($resell->id, $current));

        ProductionMonthlyPrice::create([
            'department_id' => $department->id,
            'year' => now()->year,
            'month' => now()->month,
            'price_per_kg' => 250.125,
        ]);
        $this->assertNull($service->requiredPrice($department->id, $current));
    }

    public function test_price_endpoint_is_scoped_to_a_production_department(): void
    {
        Sanctum::actingAs(User::factory()->create(['email' => 'admin@gmail.com']));
        $department = Department::create(['name' => 'Factory', 'department_type' => 'production']);
        $period = ['year' => now()->year, 'month' => now()->month];
        $previous = now()->subMonthNoOverflow();
        ProductionMonthlyPrice::create([
            'department_id' => $department->id,
            'year' => $previous->year,
            'month' => $previous->month,
            'price_per_kg' => 285.5,
        ]);

        $this->getJson("/api/pos/sales/production-price/{$department->id}?" . http_build_query($period))
            ->assertOk()
            ->assertJsonPath('price_per_kg', null)
            ->assertJsonPath('previous_price', '285.500')
            ->assertJsonPath('required', true);

        $this->postJson("/api/pos/sales/production-price/{$department->id}", [
            ...$period,
            'price_per_kg' => 340.75,
        ])->assertOk();

        $this->assertDatabaseHas('production_monthly_prices', [
            'department_id' => $department->id,
            'year' => $period['year'],
            'month' => $period['month'],
            'price_per_kg' => 340.75,
        ]);
        $this->getJson("/api/pos/sales/production-price/{$department->id}?" . http_build_query($period))
            ->assertOk()
            ->assertJsonPath('required', false);
    }

    public function test_price_manager_can_check_month_without_creating_sales(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $department = Department::create(['name'=>'Plant', 'department_type'=>'production']);
        $url = "/api/pos/sales/production-price/{$department->id}?year=".now()->year."&month=".now()->month;
        $this->getJson($url)->assertForbidden();
        $user->permissions()->attach(\App\Models\Permission::where('action', 'manage_production_prices')->firstOrFail());
        $this->getJson($url)->assertOk()->assertJsonPath('can_manage', true)->assertJsonPath('required', true);
    }

    public function test_seller_gets_only_status_until_granted_management(): void
    {
        $user = User::factory()->create();
        $user->permissions()->attach(\App\Models\Permission::firstOrCreate(['action'=>'add', 'subject'=>'sales']));
        Sanctum::actingAs($user);
        $department = Department::create(['name'=>'Plant', 'department_type'=>'production']);
        $url = "/api/pos/sales/production-price/{$department->id}";
        $period = ['year'=>now()->year, 'month'=>now()->month];
        $status = $url.'?'.http_build_query($period);
        $this->getJson($status)->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('required', true);
        $this->postJson($url, $period + ['price_per_kg'=>123])->assertForbidden();
        $this->getJson($url.'/history')->assertForbidden();
        $permission = \App\Models\Permission::where('action', 'manage_production_prices')->firstOrFail();
        $user->permissions()->attach($permission);
        foreach ([123, 125.75] as $price) {
            $this->postJson($url, $period + ['price_per_kg'=>$price])->assertOk();
        }
        $this->getJson($url.'/history')->assertOk()->assertJsonCount(1, 'prices')->assertJsonPath('prices.0.price_per_kg', '125.750');
        $user->permissions()->detach($permission);
        $this->getJson($status)->assertOk()->assertJsonPath('required', false)->assertJsonPath('price_per_kg', null);
    }
}
