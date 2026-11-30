<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (Schema::hasTable('payment_attempt')) {
            DB::statement("ALTER TABLE payment_attempt ALTER COLUMN provider SET DEFAULT 'paymock'");
        }

        if (! Schema::hasTable('system_anomaly')) {
            return;
        }

        if ($this->hasAnomalyTypeCheck()) {
            DB::statement('ALTER TABLE system_anomaly DROP CHECK chk_anomaly_type');
        }

        DB::statement(
            "ALTER TABLE system_anomaly
             ADD CONSTRAINT chk_anomaly_type CHECK
             (type IN ('PAYMENT_FRAUD_CARD_TESTING', 'SEAT_HOARDING_ABUSE', 'PAYMENT_AMOUNT_MISMATCH', 'LATE_PAYMENT'))"
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (Schema::hasTable('system_anomaly')) {
            $hasNewTypes = DB::table('system_anomaly')
                ->whereIn('type', ['PAYMENT_AMOUNT_MISMATCH', 'LATE_PAYMENT'])
                ->exists();

            if ($hasNewTypes) {
                throw new \RuntimeException(
                    'Cannot roll back anomaly types while PAYMENT_AMOUNT_MISMATCH or LATE_PAYMENT rows exist.'
                );
            }

            if ($this->hasAnomalyTypeCheck()) {
                DB::statement('ALTER TABLE system_anomaly DROP CHECK chk_anomaly_type');
            }

            DB::statement(
                "ALTER TABLE system_anomaly
                 ADD CONSTRAINT chk_anomaly_type CHECK
                 (type IN ('PAYMENT_FRAUD_CARD_TESTING', 'SEAT_HOARDING_ABUSE'))"
            );
        }

        if (Schema::hasTable('payment_attempt')) {
            DB::statement("ALTER TABLE payment_attempt ALTER COLUMN provider SET DEFAULT 'stripe'");
        }
    }

    private function hasAnomalyTypeCheck(): bool
    {
        $result = DB::selectOne(
            'SELECT COUNT(*) AS aggregate
             FROM information_schema.table_constraints
             WHERE constraint_schema = ?
               AND table_name = ?
               AND constraint_name = ?
               AND constraint_type = ?',
            [DB::getDatabaseName(), 'system_anomaly', 'chk_anomaly_type', 'CHECK']
        );

        return (int) ($result->aggregate ?? 0) > 0;
    }
};
