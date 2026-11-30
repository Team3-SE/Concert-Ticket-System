<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Existing 3.4.2 databases do not have this v3.5.0 reservation. Add
        // it safely before creating intents so every intent has an order code.
        if (! Schema::hasColumn('booking', 'order_code_reserved')) {
            Schema::table('booking', function (Blueprint $table) {
                $table->string('order_code_reserved', 100)->nullable()->after('booking_code');
            });
            foreach (DB::table('booking')->whereNull('order_code_reserved')->orderBy('b_id')->cursor() as $booking) {
                DB::table('booking')->where('b_id', $booking->b_id)->update([
                    'order_code_reserved' => 'ORD-LEGACY-' . $booking->b_id,
                ]);
            }
            Schema::table('booking', function (Blueprint $table) {
                $table->unique('order_code_reserved', 'uq_booking_order_code_reserved');
            });
        }

        if (! Schema::hasTable('payment_intent')) {
        Schema::create('payment_intent', function (Blueprint $table) {
            $table->increments('pi_id');
            $table->integer('pi_booking_id')->unique();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('THB');
            $table->string('status', 40);
            $table->string('order_code')->unique();
            $table->json('metadata')->nullable();
            $table->unsignedInteger('succeeded_attempt_id')->nullable();
            $table->timestamps();
            $table->foreign('pi_booking_id')->references('b_id')->on('booking')->cascadeOnDelete();
            $table->index(['status', 'updated_at']);
        });
        }

        if (! Schema::hasTable('payment_attempt')) {
        Schema::create('payment_attempt', function (Blueprint $table) {
            $table->increments('pa_id');
            $table->unsignedInteger('pa_payment_intent_id');
            $table->unsignedInteger('attempt_number');
            $table->string('method', 30);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('THB');
            $table->string('status', 20);
            $table->string('provider', 50)->default('paymock');
            $table->string('provider_transaction_id')->nullable()->unique();
            $table->string('idempotency_key')->unique();
            $table->string('failure_code')->nullable();
            $table->json('gateway_snapshot')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->foreign('pa_payment_intent_id')->references('pi_id')->on('payment_intent')->cascadeOnDelete();
            $table->unique(['pa_payment_intent_id', 'attempt_number']);
            $table->index(['status', 'expires_at']);
        });
        }

        if (! Schema::hasTable('payment_webhook_receipt')) {
        Schema::create('payment_webhook_receipt', function (Blueprint $table) {
            $table->bigIncrements('pwr_id');
            $table->string('event_id')->unique();
            $table->string('provider_transaction_id')->nullable();
            $table->timestamp('received_at');
        });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_receipt');
        Schema::dropIfExists('payment_attempt');
        Schema::dropIfExists('payment_intent');
    }
};
