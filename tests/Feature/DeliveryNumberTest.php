<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryNumberTest extends TestCase
{
    use RefreshDatabase;

    private function ledgerRow(string $reference): void
    {
        Item::query()->firstOrFail()->stockTransactions()->create([
            'user_id' => User::query()->value('id'), 'type' => StockTransaction::TYPE_ISSUE,
            'quantity' => 1, 'balance_after' => 0, 'reference' => $reference,
        ]);
    }

    public function test_numbers_continue_from_the_ledger_when_the_app_has_no_deliveries(): void
    {
        $this->seed(DemoDataSeeder::class);
        $year = now()->format('Y');
        $this->ledgerRow("DLV-{$year}-0003");
        $this->ledgerRow('DLV-'.($year - 1).'-0090');

        $this->assertSame("DLV-{$year}-0004", Delivery::nextNumber());
    }

    public function test_numbers_are_compared_as_numbers_not_text(): void
    {
        $this->seed(DemoDataSeeder::class);
        $year = now()->format('Y');
        $this->ledgerRow("DLV-{$year}-9999");
        $this->ledgerRow("DLV-{$year}-10000");

        $this->assertSame("DLV-{$year}-10001", Delivery::nextNumber());
    }
}
