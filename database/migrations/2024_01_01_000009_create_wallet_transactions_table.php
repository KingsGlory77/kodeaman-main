<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->decimal('daily_spent', 15, 2)->default(0.00);
            $table->date('daily_spent_date')->nullable();
            $table->boolean('is_suspended')->default(false);
            $table->string('suspended_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_wallet_id')->nullable()->constrained('wallets')->nullOnDelete();
            $table->foreignId('to_wallet_id')->nullable()->constrained('wallets')->nullOnDelete();
            $table->bigInteger('amount'); // stored in cents
            $table->string('type');
            $table->string('status');
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite') {
            \Illuminate\Support\Facades\DB::unprepared("
                CREATE TRIGGER prevent_wallet_transactions_update BEFORE UPDATE ON wallet_transactions
                BEGIN
                    SELECT RAISE(FAIL, 'Wallet transactions are immutable');
                END;
            ");

            \Illuminate\Support\Facades\DB::unprepared("
                CREATE TRIGGER prevent_wallet_transactions_delete BEFORE DELETE ON wallet_transactions
                BEGIN
                    SELECT RAISE(FAIL, 'Wallet transactions are immutable');
                END;
            ");
        } else {
            \Illuminate\Support\Facades\DB::unprepared("
                CREATE TRIGGER prevent_wallet_transactions_update BEFORE UPDATE ON wallet_transactions
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet transactions are immutable';
                END;
            ");

            \Illuminate\Support\Facades\DB::unprepared("
                CREATE TRIGGER prevent_wallet_transactions_delete BEFORE DELETE ON wallet_transactions
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet transactions are immutable';
                END;
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');

        Schema::table('wallets', function (Blueprint $table) {
            $table->dropColumn([
                'daily_spent',
                'daily_spent_date',
                'is_suspended',
                'suspended_reason',
                'suspended_at',
            ]);
        });
    }
};
