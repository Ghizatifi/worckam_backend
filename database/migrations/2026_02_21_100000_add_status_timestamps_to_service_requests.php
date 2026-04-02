<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->timestamp('accepted_at')->nullable()->after('status');
            $table->timestamp('on_the_way_at')->nullable()->after('accepted_at');
            $table->timestamp('arrived_at')->nullable()->after('on_the_way_at');
            $table->timestamp('started_at')->nullable()->after('arrived_at');
            $table->timestamp('completed_at')->nullable()->after('started_at');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn([
                'accepted_at',
                'on_the_way_at',
                'arrived_at',
                'started_at',
                'completed_at',
            ]);
        });
    }
};
