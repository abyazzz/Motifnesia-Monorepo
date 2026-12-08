<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_tiers', function (Blueprint $table) {
            $table->string('code', 16)->primary();
            $table->string('name', 60);
            $table->unsignedInteger('minimum_spending');
            $table->unsignedTinyInteger('discount_percent');
            $table->unsignedInteger('rupiah_per_point');
            $table->decimal('points_multiplier', 4, 2);
        });
        DB::table('membership_tiers')->insert([
            ['code' => 'bronze', 'name' => 'Bronze', 'minimum_spending' => 0, 'discount_percent' => 0, 'rupiah_per_point' => 10000, 'points_multiplier' => 1],
            ['code' => 'silver', 'name' => 'Silver', 'minimum_spending' => 500000, 'discount_percent' => 3, 'rupiah_per_point' => 10000, 'points_multiplier' => 1.5],
            ['code' => 'gold', 'name' => 'Gold', 'minimum_spending' => 2000000, 'discount_percent' => 5, 'rupiah_per_point' => 10000, 'points_multiplier' => 2],
        ]);

        Schema::create('membership_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedTinyInteger('discount_percent');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::table('membership_plans')->insert([
            'name' => 'Premium', 'price' => 29000, 'duration_days' => 30, 'discount_percent' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('membership_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_plan_id')->constrained()->restrictOnDelete();
            $table->string('order_number', 50)->unique();
            $table->string('plan_name', 80);
            $table->unsignedInteger('total_bayar');
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedTinyInteger('discount_percent');
            $table->string('midtrans_channel', 32);
            $table->text('midtrans_snap_token')->nullable();
            $table->timestamp('midtrans_page_expires_at')->nullable();
            $table->string('payment_status', 24)->default('pending');
            $table->timestamp('payment_deadline_at');
            $table->string('payment_number')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'payment_status', 'ends_at']);
        });

        Schema::table('membership_rewards', fn (Blueprint $table) => $table->unsignedSmallInteger('validity_days')->default(30));
        Schema::table('user_reward_redemptions', function (Blueprint $table) {
            $table->json('reward_terms')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->uuid('request_key')->nullable();
            $table->unique(['user_id', 'request_key']);
        });
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedInteger('membership_points_award')->nullable());

        // Preserve the terms currently applicable to vouchers issued before this migration.
        DB::table('user_reward_redemptions')->orderBy('id')->chunkById(200, function ($redemptions) {
            $rewards = DB::table('membership_rewards')->whereIn('id', $redemptions->pluck('reward_id'))->get()->keyBy('id');
            foreach ($redemptions as $redemption) {
                $reward = $rewards->get($redemption->reward_id);
                if ($reward) {
                    $terms = array_intersect_key((array) $reward, array_flip(['title', 'discount_type', 'discount_value', 'max_discount_value']));
                    DB::table('user_reward_redemptions')->where('id', $redemption->id)->update(['reward_terms' => json_encode($terms)]);
                }
            }
        });

        foreach ([
            ['title' => 'Voucher Rp10.000', 'points_required' => 100, 'discount_type' => 'fixed', 'discount_value' => 10000],
            ['title' => 'Voucher diskon 10%', 'points_required' => 180, 'discount_type' => 'percent', 'discount_value' => 10, 'max_discount_value' => 25000],
        ] as $reward) {
            if (! DB::table('membership_rewards')->where('title', $reward['title'])->exists()) {
                DB::table('membership_rewards')->insert($reward + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('membership_points_award'));
        Schema::table('user_reward_redemptions', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'request_key']);
            $table->dropColumn(['reward_terms', 'expires_at', 'request_key']);
        });
        Schema::table('membership_rewards', fn (Blueprint $table) => $table->dropColumn('validity_days'));
        Schema::dropIfExists('membership_purchases');
        Schema::dropIfExists('membership_plans');
        Schema::dropIfExists('membership_tiers');
    }
};
