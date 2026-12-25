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
        Schema::table('access_commands', function (Blueprint $table): void {
            $table->unsignedInteger('pairing_revision')->nullable()->after('action');
            $table->string('broker_outcome')->nullable()->after('status');
            $table->string('ack_status')->nullable()->after('broker_outcome');
            $table->text('ack_reason')->nullable()->after('ack_status');
        });

        Schema::table('room_incidents', function (Blueprint $table): void {
            $table->timestamp('slot_ends_at')->nullable()->after('opened_at');
            $table->timestamp('last_event_at')->nullable()->after('slot_ends_at');
            $table->string('resolved_event_id')->nullable()->after('resolved_at');
            $table->text('description')->nullable()->after('resolved_event_id');
        });

        Schema::table('access_logs', function (Blueprint $table): void {
            $table->index(['room_id', 'event_type', 'decision']);
            $table->index(['device_id', 'request_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_logs', function (Blueprint $table): void {
            $table->dropIndex(['room_id', 'event_type', 'decision']);
            $table->dropIndex(['device_id', 'request_id']);
        });

        Schema::table('room_incidents', function (Blueprint $table): void {
            $table->dropColumn(['slot_ends_at', 'last_event_at', 'resolved_event_id', 'description']);
        });

        Schema::table('access_commands', function (Blueprint $table): void {
            $table->dropColumn(['pairing_revision', 'broker_outcome', 'ack_status', 'ack_reason']);
        });
    }
};
