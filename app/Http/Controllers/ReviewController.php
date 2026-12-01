<?php

namespace App\Http\Controllers;

use App\Models\Perfume;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /**
     * MR-03: Simpan ulasan baru (maksimal 1 ulasan per member per parfum).
     */
    public function store(Request $request, Perfume $perfume): RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('perfumes.show', $perfume)
                ->with('warning', 'Admin hanya dapat melihat ulasan.');
        }

        if (! $user->isPremium()) {
            return redirect()->route('premium')
                ->with('warning', 'Ulasan hanya untuk member Premium.');
        }

        // MR-03: Tolak percobaan ulasan kedua pada parfum yang sama.
        $alreadyReviewed = Review::where('perfume_id', $perfume->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyReviewed) {
            return redirect()->route('perfumes.show', $perfume)
                ->with('warning', 'Kamu sudah menulis ulasan untuk parfum ini. Silakan ubah atau hapus ulasanmu yang sudah ada.');
        }

        $data = $this->validateReview($request);

        Review::create([
            'perfume_id' => $perfume->id,
            'user_id'    => $user->id,
            'rating'     => $data['rating'],
            'body'       => trim($data['body']),
        ]);

        return redirect()->route('perfumes.show', $perfume)
            ->with('success', 'Ulasanmu tersimpan. Terima kasih!');
    }

    /**
     * MR-03: Member mengubah ulasannya sendiri.
     */
    public function update(Request $request, Perfume $perfume, Review $review): RedirectResponse
    {
        $user = $request->user();

        abort_unless($review->perfume_id === $perfume->id && $review->user_id === $user->id, 403, 'Kamu hanya dapat mengubah ulasanmu sendiri.');

        if ($user->isAdmin()) {
            return redirect()->route('perfumes.show', $perfume)
                ->with('warning', 'Admin hanya dapat melihat ulasan.');
        }

        if (! $user->isPremium()) {
            return redirect()->route('premium')
                ->with('warning', 'Pengelolaan ulasan hanya untuk member Premium.');
        }

        $data = $this->validateReview($request);

        $review->update([
            'rating' => $data['rating'],
            'body'   => trim($data['body']),
        ]);

        return redirect()->route('perfumes.show', $perfume)
            ->with('success', 'Ulasanmu berhasil diperbarui.');
    }

    /**
     * MR-03: Member menghapus ulasannya sendiri.
     */
    public function destroy(Request $request, Perfume $perfume, Review $review): RedirectResponse
    {
        $user = $request->user();

        abort_unless($review->perfume_id === $perfume->id && $review->user_id === $user->id, 403, 'Kamu hanya dapat menghapus ulasanmu sendiri.');

        $review->delete();

        return redirect()->route('perfumes.show', $perfume)
            ->with('success', 'Ulasanmu telah dihapus.');
    }

    private function validateReview(Request $request): array
    {
        return $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'body'   => ['required', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Pilih rating 1 sampai 5 bintang.',
            'rating.integer'  => 'Rating tidak valid.',
            'rating.between'  => 'Rating harus antara 1 sampai 5 bintang.',
            'body.required'   => 'Ulasan tidak boleh kosong.',
            'body.max'        => 'Ulasan maksimal 1000 karakter.',
        ]);
    }
}
