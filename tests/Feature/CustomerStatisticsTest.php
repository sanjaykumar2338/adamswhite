<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\InventoryImport;
use App\Models\Product;
use App\Models\ScanEvent;
use App\Models\User;
use App\Services\ScanRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerStatisticsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_date_filter_totals_exclude_bots_old_scans_and_other_customers(): void
    {
        CarbonImmutable::setTestNow('2026-11-21 12:00:00');
        [$user, $customer, $product] = $this->workspace();
        $this->scan($product, $customer, '2026-11-21 10:00:00');
        $this->scan($product, $customer, '2026-11-16 09:00:00');
        $this->scan($product, $customer, '2026-11-10 09:00:00');
        $this->scan($product, $customer, '2026-11-20 09:00:00', true);
        [, $otherCustomer, $otherProduct] = $this->workspace(2);
        $this->scan($otherProduct, $otherCustomer, '2026-11-21 11:00:00');

        $this->actingAs($user)->get(route('statistics.index', ['days' => 7]))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Statistics/Index')->where('days', 7)->where('total', 2)->has('series', 7)
            ->where('series.6.total', 1)->where('timezone', 'UTC')
        );
        $this->actingAs($user)->get(route('statistics.index', ['days' => 30]))->assertInertia(fn ($page) => $page->where('total', 3)->has('series', 30));
    }

    public function test_missing_metadata_is_reported_as_unknown_without_invention(): void
    {
        CarbonImmutable::setTestNow('2026-11-21 12:00:00');
        [$user, $customer, $product] = $this->workspace();
        $this->scan($product, $customer, '2026-11-21 10:00:00');

        $this->actingAs($user)->get(route('statistics.index', ['days' => 7]))->assertInertia(fn ($page) => $page
            ->where('devices.3', ['category' => 'unknown', 'total' => 1])
            ->where('countries.0', ['country' => 'unknown', 'total' => 1])
        );
    }

    public function test_csv_export_uses_selected_range_and_customer_scope(): void
    {
        CarbonImmutable::setTestNow('2026-11-21 12:00:00');
        [$user, $customer, $product] = $this->workspace();
        $this->scan($product, $customer, '2026-11-21 10:00:00');
        $this->scan($product, $customer, '2026-11-10 10:00:00');

        $content = $this->actingAs($user)->get(route('statistics.export', ['days' => 7]))
            ->assertOk()->assertDownload('shiftrix-statistics-7d-2026-11-21.csv')->streamedContent();

        $this->assertStringContainsString('CARD-01001', $content);
        $this->assertStringContainsString('2026-11-21', $content);
        $this->assertStringNotContainsString('2026-11-10', $content);
    }

    public function test_scan_recorder_collects_safe_future_device_and_edge_country_metadata(): void
    {
        config(['services.shiftrix.edge_secret' => 'metadata-secret']);
        [, , $product] = $this->workspace();
        $request = Request::create('/configuration?id='.$product->code_id, 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
            'HTTP_X_SHIFTRIX_COUNTRY' => 'fr',
            'HTTP_X_SHIFTRIX_EDGE' => 'metadata-secret',
        ]);

        $event = app(ScanRecorder::class)->record($product, $request, 'redirected');

        $this->assertSame('iphone', $event->device_category);
        $this->assertSame('FR', $event->country_code);
        $this->assertFalse($event->is_probable_bot);
    }

    public function test_rankings_use_only_named_owned_products_and_eligible_selected_period_scans(): void
    {
        CarbonImmutable::setTestNow('2026-11-21 12:00:00');
        [$user, $customer, $product] = $this->workspace();
        $product->update(['display_name' => 'Alice']);
        $this->scan($product, $customer, '2026-11-21 10:00:00');
        $this->scan($product, $customer, '2026-11-20 10:00:00');
        $this->scan($product, $customer, '2026-11-20 10:10:00', true);
        [, $otherCustomer, $otherProduct] = $this->workspace(2);
        $otherProduct->update(['display_name' => 'Other staff']);
        $this->scan($otherProduct, $otherCustomer, '2026-11-21 11:00:00');

        $this->actingAs($user)->get(route('statistics.index', ['days' => 7]))->assertInertia(fn ($page) => $page
            ->has('topProducts', 1)->where('topProducts.0.code_id', $product->code_id)->where('topProducts.0.total', 2)
            ->has('topStaff', 1)->where('topStaff.0.display_name', 'Alice')->where('topStaff.0.total', 2)
        );
    }

    public function test_location_filter_scopes_statistics_and_csv_export(): void
    {
        CarbonImmutable::setTestNow('2026-11-21 12:00:00');
        [$user, $customer, $product] = $this->workspace();
        $location = $customer->locations()->create(['name' => 'Downtown']);
        $product->update(['location_id' => $location->id]);
        $this->scan($product, $customer, '2026-11-21 10:00:00');

        $this->actingAs($user)->get(route('statistics.index', ['days' => 7, 'location' => $location->id]))->assertInertia(fn ($page) => $page
            ->where('selectedLocation', $location->id)->where('total', 1)->has('topLocations', 1)->where('topLocations.0.name', 'Downtown')
        );

        $content = $this->actingAs($user)->get(route('statistics.export', ['days' => 7, 'location' => $location->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('location', $content);
        $this->assertStringContainsString('Downtown', $content);
    }

    public function test_product_filter_scopes_every_aggregate_and_export_with_date_and_location(): void
    {
        CarbonImmutable::setTestNow('2026-11-21 12:00:00');
        [$user, $customer, $first] = $this->workspace();
        $first->update(['display_name' => 'Front desk']);
        $second = $this->secondProduct($first);
        $downtown = $customer->locations()->create(['name' => 'Downtown']);
        $uptown = $customer->locations()->create(['name' => 'Uptown']);
        $first->update(['location_id' => $downtown->id]);
        $second->update(['location_id' => $uptown->id]);
        $this->scan($first, $customer, '2026-11-21 10:00:00');
        $this->scan($first, $customer, '2026-11-20 09:00:00');
        $this->scan($second, $customer, '2026-11-21 11:00:00');
        $this->scan($second, $customer, '2026-11-10 11:00:00');
        $this->scan($first, $customer, '2026-11-21 12:00:00', true);
        ScanEvent::where('product_id', $first->id)->where('is_probable_bot', false)->update(['device_category' => 'iphone', 'country_code' => 'US']);
        ScanEvent::where('product_id', $second->id)->update(['device_category' => 'android', 'country_code' => 'FR']);

        $this->actingAs($user)->get(route('statistics.index', ['days' => 7, 'product' => $first->id, 'location' => $downtown->id]))
            ->assertOk()->assertInertia(fn ($page) => $page
                ->where('selectedProduct', $first->id)->where('selectedLocation', $downtown->id)
                ->has('products', 2)->where('products.1.display_name', 'Front desk')->where('products.1.code_id', $first->code_id)
                ->where('total', 2)->where('series.6.total', 1)
                ->where('weekday.5.total', 1)->where('weekday.6.total', 1)
                ->where('hourly.9.total', 1)->where('hourly.10.total', 1)
                ->where('devices.0.total', 2)->where('devices.1.total', 0)
                ->where('countries.0', ['country' => 'US', 'total' => 2])
                ->has('topProducts', 1)->where('topProducts.0.code_id', $first->code_id)
                ->has('topStaff', 1)->has('topLocations', 1)
        );
        $this->actingAs($user)->get(route('statistics.index', ['days' => 7, 'product' => $second->id]))
            ->assertInertia(fn ($page) => $page
                ->where('total', 1)->where('devices.0.total', 0)->where('devices.1.total', 1)
                ->where('hourly.11.total', 1)
                ->where('countries.0', ['country' => 'FR', 'total' => 1])
                ->has('topProducts', 1)->where('topProducts.0.code_id', $second->code_id)
        );
        $this->actingAs($user)->get(route('statistics.index', ['days' => 30, 'product' => $second->id]))
            ->assertInertia(fn ($page) => $page->where('total', 2));
        $this->actingAs($user)->get(route('statistics.index', ['days' => 7, 'product' => $first->id, 'location' => $uptown->id]))
            ->assertInertia(fn ($page) => $page->where('total', 0)->where('countries', [])->where('mostActive.day', null)->where('devices.0.total', 0));

        $csv = $this->actingAs($user)->get(route('statistics.export', ['days' => 7, 'product' => $first->id, 'location' => $downtown->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString($first->code_id, $csv);
        $this->assertStringNotContainsString($second->code_id, $csv);
        $this->assertSame(2, substr_count($csv, $first->code_id));
        $emptyCsv = $this->actingAs($user)->get(route('statistics.export', ['days' => 7, 'product' => $first->id, 'location' => $uptown->id]))->assertOk()->streamedContent();
        $this->assertSame("date,code_id,variant,location,scans\n", $emptyCsv);
    }

    public function test_product_filter_rejects_other_customer_and_unactivated_products_for_owner_and_manager(): void
    {
        [$owner, $customer, $product] = $this->workspace();
        [, , $otherProduct] = $this->workspace(2);
        $manager = User::factory()->create();
        $customer->users()->attach($manager->id, ['role' => 'manager', 'status' => 'active']);
        $unactivated = $this->secondProduct($product);
        $unactivated->update(['status' => 'unclaimed']);

        foreach ([$owner, $manager] as $user) {
            $this->actingAs($user)->get(route('statistics.index', ['product' => $product->id]))->assertOk();
            $this->actingAs($user)->get(route('statistics.export', ['product' => $product->id]))->assertOk();
            foreach ([$otherProduct, $unactivated] as $forbidden) {
                $this->actingAs($user)->get(route('statistics.index', ['product' => $forbidden->id]))->assertNotFound();
                $this->actingAs($user)->get(route('statistics.export', ['product' => $forbidden->id]))->assertNotFound();
            }
        }
        $customer->users()->updateExistingPivot($manager->id, ['status' => 'revoked']);
        $this->actingAs($manager)->get(route('statistics.index', ['product' => $product->id]))->assertForbidden();
        $this->actingAs($manager)->get(route('statistics.export', ['product' => $product->id]))->assertForbidden();
    }

    private function secondProduct(Product $first): Product
    {
        return Product::create([
            'batch_id' => $first->batch_id, 'inventory_import_id' => $first->inventory_import_id,
            'customer_id' => $first->customer_id, 'code_id' => 'CARD-90002', 'variant' => 'CARD',
            'display_name' => 'Back counter', 'code_sequence' => 90002, 'unit_type' => 'commercial',
            'position_in_batch' => 2, 'source_line' => 90002, 'status' => 'active',
            'google_review_url' => 'https://g.page/r/example/review',
        ]);
    }

    private function workspace(int $suffix = 1): array
    {
        $user = User::factory()->create();
        $customer = Customer::create(['business_name' => 'Test '.$suffix, 'max_products' => 10]);
        $customer->users()->attach($user->id, ['role' => 'owner', 'status' => 'active']);
        $import = InventoryImport::create(['original_filename' => "stats-{$suffix}.xlsx", 'file_sha256' => str_repeat((string) $suffix, 64), 'total_rows' => 1, 'commercial_rows' => 1, 'backup_rows' => 0, 'status' => 'imported']);
        $batch = Batch::create(['lot_number' => $suffix, 'code' => 'LOT-'.str_pad((string) $suffix, 2, '0', STR_PAD_LEFT), 'commercial_count' => 1, 'backup_count' => 0, 'total_count' => 1, 'inventory_import_id' => $import->id]);
        $product = Product::create(['batch_id' => $batch->id, 'inventory_import_id' => $import->id, 'customer_id' => $customer->id, 'code_id' => 'CARD-'.str_pad((string) (1000 + $suffix), 5, '0', STR_PAD_LEFT), 'variant' => 'CARD', 'code_sequence' => 1000 + $suffix, 'unit_type' => 'commercial', 'position_in_batch' => 1, 'source_line' => 1000 + $suffix, 'status' => 'active', 'google_review_url' => 'https://g.page/r/example/review']);

        return [$user, $customer, $product];
    }

    private function scan(Product $product, Customer $customer, string $at, bool $bot = false): void
    {
        ScanEvent::create(['product_id' => $product->id, 'customer_id' => $customer->id, 'request_uuid' => (string) Str::uuid(), 'result' => 'redirected', 'is_probable_bot' => $bot, 'scanned_at' => $at]);
    }
}
