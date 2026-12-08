<?php

namespace App\Observers;

use App\Models\OrderReview;
use App\Services\AdminNotification;
use App\Support\WebApi\FrontendUrl;

class ReviewObserver
{
    /**
     * Handle the OrderReview "created" event.
     */
    public function created(OrderReview $review)
    {
        $comment = $review->deskripsi_ulasan ?: 'Tidak ada komentar';

        // Tentukan priority berdasarkan rating
        $priority = 'info';
        if ($review->rating <= 2) {
            $priority = 'urgent'; // Rating rendah butuh perhatian
        } elseif ($review->rating == 3) {
            $priority = 'important';
        }

        AdminNotification::send('review', 'Ulasan baru: '.$review->produk->nama_produk,
            'Rating '.$review->rating.' bintang. '.\Illuminate\Support\Str::limit($comment, 100),
            FrontendUrl::path('admin.reviews.show', $review->produk_id), ['kasir', 'owner'], $priority);
    }
}
