<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TradingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_login_and_fetch_profile(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated()
            ->assertJsonPath('user.email', 'buyer@example.com')
            ->assertJsonStructure(['token']);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'buyer@example.com',
            'password' => 'password123',
        ])->assertOk()->json();

        $this->withToken($login['token'])
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('email', 'buyer@example.com');
    }

    public function test_listing_review_and_order_completion_flow(): void
    {
        $sellerToken = $this->tokenFor(User::factory()->create(['name' => 'Seller']));
        $buyerToken = $this->tokenFor(User::factory()->create(['name' => 'Buyer']));
        $adminToken = $this->tokenFor(User::factory()->create(['is_admin' => true]));

        $listingId = $this->withToken($sellerToken)->postJson('/api/v1/listings', $this->listingPayload())
            ->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->json('id');

        $this->getJson('/api/v1/listings')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($sellerToken)
            ->postJson("/api/v1/listings/{$listingId}/submit-review")
            ->assertOk()
            ->assertJsonPath('status', 'pending_review');

        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/listings/{$listingId}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $orderId = $this->withToken($buyerToken)
            ->postJson('/api/v1/orders', ['listing_id' => $listingId])
            ->assertCreated()
            ->assertJsonPath('status', 'created')
            ->json('id');

        $this->withToken($sellerToken)
            ->postJson("/api/v1/orders/{$orderId}/delivery", [
                'masked_account' => 'wx_****_peace',
                'secret_payload' => 'login=user@example.com password=secret recovery=phone',
            ])
            ->assertStatus(422);

        $this->withToken($buyerToken)
            ->postJson("/api/v1/orders/{$orderId}/mock-pay")
            ->assertOk()
            ->assertJsonPath('status', 'paid_mock');

        $this->withToken($sellerToken)
            ->postJson("/api/v1/orders/{$orderId}/delivery", [
                'masked_account' => 'wx_****_peace',
                'secret_payload' => 'login=user@example.com password=secret recovery=phone',
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 'delivered');

        $this->withToken($buyerToken)
            ->postJson("/api/v1/orders/{$orderId}/confirm")
            ->assertOk()
            ->assertJsonPath('status', 'completed');

        $this->assertDatabaseHas('account_listings', [
            'id' => $listingId,
            'status' => 'sold',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.completed',
            'subject_type' => 'order',
            'subject_id' => $orderId,
        ]);
    }

    public function test_permissions_and_sensitive_delivery_access_are_enforced(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $otherBuyer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $sellerToken = $this->tokenFor($seller);
        $buyerToken = $this->tokenFor($buyer);
        $otherToken = $this->tokenFor($otherBuyer);
        $adminToken = $this->tokenFor($admin);

        $listingId = $this->approvedListing($sellerToken, $adminToken);
        $orderId = $this->withToken($buyerToken)
            ->postJson('/api/v1/orders', ['listing_id' => $listingId])
            ->assertCreated()
            ->json('id');

        $this->withToken($otherToken)
            ->putJson("/api/v1/listings/{$listingId}", ['title' => 'Hacked title'])
            ->assertForbidden();

        $this->withToken($buyerToken)->postJson("/api/v1/orders/{$orderId}/mock-pay")->assertOk();
        $this->withToken($sellerToken)->postJson("/api/v1/orders/{$orderId}/delivery", [
            'masked_account' => 'qq_****_safe',
            'secret_payload' => 'full credential bundle',
        ])->assertCreated();

        $this->withToken($otherToken)
            ->getJson("/api/v1/orders/{$orderId}")
            ->assertForbidden();

        $this->withToken($buyerToken)
            ->getJson("/api/v1/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('delivery.masked_account', 'qq_****_safe')
            ->assertJsonPath('delivery.secret_payload', 'full credential bundle');

        $this->withToken($otherToken)
            ->getJson('/api/v1/admin/orders')
            ->assertForbidden();
    }

    public function test_dispute_can_be_opened_and_resolved_by_admin(): void
    {
        $sellerToken = $this->tokenFor(User::factory()->create());
        $buyerToken = $this->tokenFor(User::factory()->create());
        $adminToken = $this->tokenFor(User::factory()->create(['is_admin' => true]));

        $listingId = $this->approvedListing($sellerToken, $adminToken);
        $orderId = $this->withToken($buyerToken)
            ->postJson('/api/v1/orders', ['listing_id' => $listingId])
            ->assertCreated()
            ->json('id');

        $this->withToken($buyerToken)
            ->postJson("/api/v1/orders/{$orderId}/dispute", ['reason' => 'Seller cannot deliver.'])
            ->assertStatus(422);

        $this->withToken($buyerToken)->postJson("/api/v1/orders/{$orderId}/mock-pay")->assertOk();

        $disputeId = $this->withToken($buyerToken)
            ->postJson("/api/v1/orders/{$orderId}/dispute", ['reason' => 'Seller cannot deliver.'])
            ->assertCreated()
            ->assertJsonPath('status', 'open')
            ->json('id');

        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/disputes/{$disputeId}/resolve", [
                'resolution' => 'refund',
                'admin_note' => 'Refund buyer after evidence review.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'resolved_refund');

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'resolved_refund',
        ]);
    }

    private function tokenFor(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()->json('token');
    }

    private function approvedListing(string $sellerToken, string $adminToken): int
    {
        $listingId = $this->withToken($sellerToken)
            ->postJson('/api/v1/listings', $this->listingPayload())
            ->assertCreated()
            ->json('id');

        $this->withToken($sellerToken)
            ->postJson("/api/v1/listings/{$listingId}/submit-review")
            ->assertOk();

        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/listings/{$listingId}/approve")
            ->assertOk();

        return $listingId;
    }

    /**
     * @return array<string, mixed>
     */
    private function listingPayload(): array
    {
        return [
            'title' => '王牌高信誉和平精英账号',
            'server' => 'qq',
            'rank' => '超级王牌',
            'price' => 688.88,
            'real_name_status' => 'verified',
            'second_real_name_available' => true,
            'highlight_tags' => ['车皮', '满级枪', '可二次实名'],
            'description' => '平台担保交易，账号资料下单后交付。',
        ];
    }
}
