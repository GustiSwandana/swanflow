<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('biometric_credentials', function (Blueprint $table) {
            $table->integer('public_key_alg')->default(-7)->after('public_key');
            $table->unsignedBigInteger('sign_count')->default(0)->after('public_key_alg');
            $table->string('device_token_hash', 64)->nullable()->index()->after('device_name');
            $table->json('transports')->nullable()->after('device_token_hash');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('biometric_credentials', function (Blueprint $table) {
            $table->dropIndex(['device_token_hash']);
            $table->dropColumn([
                'public_key_alg',
                'sign_count',
                'device_token_hash',
                'transports',
            ]);
        });
    }
};
