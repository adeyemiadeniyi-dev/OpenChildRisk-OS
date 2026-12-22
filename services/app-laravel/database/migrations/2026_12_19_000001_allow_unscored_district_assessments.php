<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'district_risk_assessments';

    public function up(): void
    {
        $this->changeColumns(true);
    }

    public function down(): void
    {
        // Never fabricate a score or confidence to satisfy the previous schema.
        foreach (['composite_score', 'risk_level', 'recommendation_level', 'confidence_score'] as $column) {
            if (DB::table(self::TABLE)->whereNull($column)->exists()) {
                throw new RuntimeException('Rollback requires a reviewed recovery plan for unscored or uncalibrated assessments.');
            }
        }

        $this->changeColumns(false);
    }

    private function changeColumns(bool $allowMissing): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Keep existing types, category checks, indexes and historical values.
            $required = $allowMissing ? 'DROP NOT NULL' : 'SET NOT NULL';
            $default = $allowMissing ? 'DROP DEFAULT' : 'SET DEFAULT 1.0';
            DB::statement("ALTER TABLE district_risk_assessments
                ALTER COLUMN composite_score {$required},
                ALTER COLUMN risk_level {$required},
                ALTER COLUMN recommendation_level {$required},
                ALTER COLUMN confidence_score {$required},
                ALTER COLUMN confidence_score {$default},
                ALTER COLUMN data_completeness {$default}");
            DB::statement($allowMissing
                ? "COMMENT ON COLUMN district_risk_assessments.confidence_score IS 'Unknown until calibrated. Legacy v1.0 values represented completeness.'"
                : "COMMENT ON COLUMN district_risk_assessments.confidence_score IS '0-1 scale, data completeness'");

            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($allowMissing) {
            $table->float('composite_score')->nullable($allowMissing)->change();
            $table->enum('risk_level', ['low', 'medium', 'high', 'critical'])->nullable($allowMissing)->change();
            $table->enum('recommendation_level', ['monitor', 'prepare', 'respond', 'emergency'])->nullable($allowMissing)->change();
            $table->float('confidence_score')->nullable($allowMissing)->default($allowMissing ? null : 1.0)->change();
            $table->float('data_completeness')->default($allowMissing ? null : 1.0)->change();
        });
    }
};
