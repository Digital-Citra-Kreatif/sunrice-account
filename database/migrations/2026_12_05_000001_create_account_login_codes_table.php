<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per emailed sign-in code (LoginCodes): its tries and whether it was used, counted in
        // the database with conditional updates, so parallel requests of one session can't share them.
        // The code itself (a keyed hash) stays in the session that asked for it.
        Schema::create('account_login_codes', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('used_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_login_codes');
    }
};
