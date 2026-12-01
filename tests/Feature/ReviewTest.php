<?php

namespace Tests\Feature;

use App\Models\Perfume;
use App\Models\Review;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private function createPremiumMember(): User
    {
        $user = User::factory()->create();

        $user->subscriptions()->create([
            'invoice'     => 'INV-MEM-' . $user->id,
            'plan'        => '1-bulan',
            'label'       => 'Premium 1 Bulan',
            'months'      => 1,
            'price'       => 29000,
            'status'      => Subscription::STATUS_PAID,
            'paid_at'     => now(),
            'starts_at'   => now(),
            'ends_at'     => now()->addMonth(),
            'verified_at' => now(),
        ]);

        return $user;
    }

    public function test_mr03_only_one_review_per_member_per_perfume_and_author_can_edit_or_delete(): void
    {
        $memberA = $this->createPremiumMember();
        $memberB = $this->createPremiumMember();
        $perfume = Perfume::create([
            'name'     => 'Dior Sauvage',
            'category' => 'Pria',
            'price'    => 2300000,
            'stock'    => 10,
        ]);

        // Ulasan pertama Member A: rating 5
        $this->actingAs($memberA)
            ->post(route('reviews.store', $perfume), [
                'rating' => 5,
                'body'   => 'Aromanya sangat segar dan tahan lama!',
            ])
            ->assertRedirect(route('perfumes.show', $perfume));

        // Percobaan ulasan kedua Member A pada parfum yang sama: DITOLAK.
        $this->actingAs($memberA)
            ->post(route('reviews.store', $perfume), [
                'rating' => 1,
                'body'   => 'Spam ulasan kedua.',
            ])
            ->assertRedirect(route('perfumes.show', $perfume))
            ->assertSessionHas('warning');

        $this->assertSame(1, Review::where('perfume_id', $perfume->id)->where('user_id', $memberA->id)->count());

        // Ulasan Member B: rating 3 -> rata-rata harus 4.0 (dari 1 ulasan per member).
        $this->actingAs($memberB)
            ->post(route('reviews.store', $perfume), [
                'rating' => 3,
                'body'   => 'Cukup enak tapi terlalu tajam di awal.',
            ])
            ->assertRedirect();

        $this->assertEquals(4.0, (float) $perfume->reviews()->avg('rating'));

        $reviewA = Review::where('user_id', $memberA->id)->firstOrFail();

        // Member B TIDAK boleh mengubah atau menghapus ulasan Member A.
        $this->actingAs($memberB)
            ->put(route('reviews.update', [$perfume, $reviewA]), [
                'rating' => 1,
                'body'   => 'Dibajak!',
            ])
            ->assertForbidden();

        $this->actingAs($memberB)
            ->delete(route('reviews.destroy', [$perfume, $reviewA]))
            ->assertForbidden();

        // Member A dapat mengubah ulasannya sendiri.
        $this->actingAs($memberA)
            ->put(route('reviews.update', [$perfume, $reviewA]), [
                'rating' => 4,
                'body'   => 'Setelah dipakai seharian, aromanya pas.',
            ])
            ->assertRedirect(route('perfumes.show', $perfume));

        $this->assertSame(4, $reviewA->fresh()->rating);
        $this->assertEquals(3.5, (float) $perfume->reviews()->avg('rating'));

        // Member A dapat menghapus ulasannya sendiri.
        $this->actingAs($memberA)
            ->delete(route('reviews.destroy', [$perfume, $reviewA]))
            ->assertRedirect(route('perfumes.show', $perfume));

        $this->assertDatabaseMissing('reviews', ['id' => $reviewA->id]);
        $this->assertEquals(3.0, (float) $perfume->reviews()->avg('rating'));
    }
}
