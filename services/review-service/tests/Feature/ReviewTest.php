<?php

namespace Tests\Feature;

use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private function delivered(int $buyer, int $subOrder, array $products): void
    {
        $this->deliverEvent('order.delivered', ['order_id' => 1, 'sub_order_id' => $subOrder, 'buyer_id' => $buyer, 'vendor_id' => 4,
            'delivered_at' => now()->toIso8601ZuluString(), 'auto_confirmed' => false, 'product_ids' => $products]);
    }

    public function test_only_delivered_purchases_can_be_reviewed_once(): void
    {
        $review = ['product_id' => 88, 'rating' => 5, 'title' => 'Lovely', 'body' => 'Great stitching.'];

        $this->actingAsUser(5, ['buyer'], ['name' => 'Bola Ade'])->postJson('/api/reviews', $review)->assertForbidden();

        $this->delivered(5, 511, [88, 89]);
        $this->actingAsUser(5)->getJson('/api/reviews/eligible')->assertJsonCount(2, 'data');

        $this->actingAsUser(5, ['buyer'], ['name' => 'Bola Ade'])->postJson('/api/reviews', $review)
            ->assertCreated()->assertJsonPath('data.author', 'Bola A.')->assertJsonPath('data.verified_purchase', true);
        $this->actingAsUser(5)->postJson('/api/reviews', $review)->assertStatus(409);

        $this->delivered(5, 600, [88]); // bought again: may review again
        $this->actingAsUser(5)->postJson('/api/reviews', ['product_id' => 88, 'rating' => 3])->assertCreated();
    }

    public function test_public_list_with_summary_and_hidden_reviews_excluded(): void
    {
        $this->delivered(5, 1, [88]);
        $this->delivered(6, 2, [88]);
        $this->delivered(7, 3, [88]);

        $this->actingAsUser(5)->postJson('/api/reviews', ['product_id' => 88, 'rating' => 5])->assertCreated();
        $this->actingAsUser(6)->postJson('/api/reviews', ['product_id' => 88, 'rating' => 4])->assertCreated();
        $id = $this->actingAsUser(7)->postJson('/api/reviews', ['product_id' => 88, 'rating' => 1, 'body' => 'spam'])->json('data.id');

        $this->withHeader('X-Service-Key', 'test-key')->postJson("/api/internal/reviews/{$id}/hide", ['reason' => 'Spam'])->assertOk();

        $this->getJson('/api/reviews?product_id=88')->assertOk()
            ->assertJsonPath('summary.count', 2)
            ->assertJsonPath('summary.average', 4.5)
            ->assertJsonPath('summary.distribution.5', 1)
            ->assertJsonCount(2, 'data');
    }

    public function test_rating_must_be_one_to_five(): void
    {
        $this->delivered(5, 1, [88]);
        $this->actingAsUser(5)->postJson('/api/reviews', ['product_id' => 88, 'rating' => 6])->assertUnprocessable();
    }
}
