<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->integer('max_usage_per_user')->nullable()->default(1);
            $table->string('deactivated_reason')->nullable();
            $table->timestamp('deactivated_at')->nullable();
        });

        Schema::create('voucher_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('order_id')->nullable()->constrained('orders')->onDelete('set null');
            $table->string('idempotency_key')->unique();
            $table->bigInteger('discount_amount')->default(0);
            $table->string('ip_address')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();

            $table->index(['voucher_id', 'user_id']);
            $table->index('idempotency_key');
        });

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER prevent_voucher_redemptions_update BEFORE UPDATE ON voucher_redemptions
                BEGIN
                    SELECT RAISE(FAIL, 'Voucher redemptions are immutable');
                END;
            ");

            DB::unprepared("
                CREATE TRIGGER prevent_voucher_redemptions_delete BEFORE DELETE ON voucher_redemptions
                BEGIN
                    SELECT RAISE(FAIL, 'Voucher redemptions are immutable');
                END;
            ");
        } else {
            DB::unprepared("
                CREATE TRIGGER prevent_voucher_redemptions_update BEFORE UPDATE ON voucher_redemptions
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Voucher redemptions are immutable';
                END;
            ");

            DB::unprepared("
                CREATE TRIGGER prevent_voucher_redemptions_delete BEFORE DELETE ON voucher_redemptions
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Voucher redemptions are immutable';
                END;
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_redemptions');

        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropColumn([
                'max_usage_per_user',
                'deactivated_reason',
                'deactivated_at'
            ]);
        });
    }
};
