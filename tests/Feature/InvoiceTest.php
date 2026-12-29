<?php

namespace Tests\Feature;

use App\Jobs\SendInvoice;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_another_user_cannot_read_invoice(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $invoice = Invoice::create([
            'user_id' => $owner->id,
            'client_reference' => 'INV-001',
            'status' => 'draft',
            'total_paise' => 5000,
            'payload_hash' => hash('sha256', 'dummy'),
        ]);

        $this->actingAs($otherUser)
            ->getJson("/api/invoices/{$invoice->id}")
            ->assertForbidden();
    }

    public function test_invalid_nested_item_data_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/invoices', [
                'client_reference' => 'INV-002',
                'items' => [
                    ['description' => 'Item A', 'quantity' => 0, 'unit_price_paise' => -10],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity', 'items.0.unit_price_paise']);
    }

    public function test_failed_second_item_rolls_back_entire_invoice(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $count = 0;
        InvoiceItem::creating(function () use (&$count) {
            $count++;
            if ($count === 2) {
                throw new \RuntimeException('Simulated failure on second item');
            }
        });

        try {
            $this->actingAs($user)->postJson('/api/invoices', [
                'client_reference' => 'INV-003',
                'items' => [
                    ['description' => 'First item', 'quantity' => 1, 'unit_price_paise' => 1000],
                    ['description' => 'Second item', 'quantity' => 1, 'unit_price_paise' => 2000],
                ],
            ]);
        } catch (\Throwable) {
            // Expected failure
        }

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
        Queue::assertNothingPushed();
    }

    public function test_duplicate_request_returns_existing_invoice_without_second_email(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $payload = [
            'client_reference' => 'INV-004',
            'items' => [
                ['description' => 'Service', 'quantity' => 2, 'unit_price_paise' => 1500],
            ],
        ];

        $this->actingAs($user)->postJson('/api/invoices', $payload)
            ->assertCreated()
            ->assertJsonPath('total_paise', 3000);

        $this->actingAs($user)->postJson('/api/invoices', $payload)
            ->assertOk()
            ->assertJsonPath('total_paise', 3000);

        $this->assertDatabaseCount('invoices', 1);
        Queue::assertPushed(SendInvoice::class, 1);
    }
}
