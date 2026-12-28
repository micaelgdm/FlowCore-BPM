<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('process_family_monitors', function (Blueprint $table): void {
            $table->id();
            $table->uuid('family_uuid')->index();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('process_group_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['family_uuid', 'user_id'], 'process_family_monitors_family_user_unique');
            $table->unique(['family_uuid', 'process_group_id'], 'process_family_monitors_family_group_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('process_family_monitors');
    }
};
