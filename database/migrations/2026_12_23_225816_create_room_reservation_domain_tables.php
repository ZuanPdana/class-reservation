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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('category_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['category_id', 'user_id']);
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->foreignId('category_id')->constrained();
            $table->string('building')->nullable();
            $table->string('floor')->nullable();
            $table->string('room_number')->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status')->default('active');
            $table->text('description')->nullable();
            $table->string('access_mode')->default('enter');
            $table->unsignedInteger('booking_window_days')->default(30);
            $table->unsignedInteger('minimum_notice_minutes')->default(0);
            $table->unsignedInteger('cutoff_minutes')->default(0);
            $table->unsignedInteger('max_duration_minutes')->default(120);
            $table->unsignedInteger('daily_booking_limit')->nullable();
            $table->unsignedInteger('door_grace_seconds')->default(30);
            $table->timestamps();
        });

        Schema::create('room_managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['room_id', 'user_id']);
        });

        Schema::create('operating_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();
            $table->index(['room_id', 'day_of_week']);
        });

        Schema::create('schedule_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->string('reason');
            $table->timestamps();
            $table->unique(['room_id', 'date']);
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_id')->unique();
            $table->string('name');
            $table->string('mqtt_client_id')->unique();
            $table->string('mqtt_username')->unique();
            $table->text('mqtt_password_encrypted')->nullable();
            $table->string('status')->default('pending');
            $table->string('firmware_version')->nullable();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('last_sensor_at')->nullable();
            $table->string('door_state')->default('unknown');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('room_pairings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('pairing_revision')->default(1);
            $table->timestamp('paired_at');
            $table->timestamp('unpaired_at')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'unpaired_at']);
            $table->index(['device_id', 'unpaired_at']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('room_id')->constrained();
            $table->foreignId('owner_id')->constrained('users');
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status')->default('confirmed');
            $table->string('access_mode');
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'starts_at', 'ends_at', 'status']);
            $table->index(['owner_id', 'starts_at']);
        });

        Schema::create('access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->text('totp_secret_encrypted');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->index(['room_id', 'starts_at', 'ends_at', 'status']);
        });

        Schema::create('consumed_code_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_grant_id')->constrained()->cascadeOnDelete();
            $table->string('device_id');
            $table->string('request_id');
            $table->unsignedBigInteger('period');
            $table->timestamp('consumed_at');
            $table->unique(['access_grant_id', 'period', 'device_id']);
            $table->unique(['device_id', 'request_id']);
            $table->timestamps();
        });

        Schema::create('access_commands', function (Blueprint $table) {
            $table->id();
            $table->uuid('command_id')->unique();
            $table->foreignId('room_id')->constrained();
            $table->foreignId('device_id')->constrained();
            $table->foreignId('access_grant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('status')->default('waiting');
            $table->text('reason')->nullable();
            $table->string('request_id')->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('expires_at');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'status']);
            $table->index(['device_id', 'status']);
        });

        Schema::create('access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type');
            $table->string('decision');
            $table->text('reason')->nullable();
            $table->string('request_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['room_id', 'occurred_at']);
        });

        Schema::create('room_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('status')->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'status']);
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submitter_id')->constrained('users');
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->string('type');
            $table->text('description');
            $table->string('status')->default('Baru');
            $table->timestamps();
            $table->index(['recipient_id', 'status']);
        });

        Schema::create('emqx_configs', function (Blueprint $table) {
            $table->id();
            $table->string('host');
            $table->unsignedInteger('port')->default(8883);
            $table->string('scheme')->default('tls');
            $table->text('ca_certificate')->nullable();
            $table->text('backend_username')->nullable();
            $table->text('backend_password_encrypted')->nullable();
            $table->text('management_url')->nullable();
            $table->text('management_token_encrypted')->nullable();
            $table->string('status')->default('Belum Dikonfigurasi');
            $table->text('last_error')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('emqx_configs');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('room_incidents');
        Schema::dropIfExists('access_logs');
        Schema::dropIfExists('access_commands');
        Schema::dropIfExists('consumed_code_periods');
        Schema::dropIfExists('access_grants');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('room_pairings');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('schedule_exceptions');
        Schema::dropIfExists('operating_hours');
        Schema::dropIfExists('room_managers');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('category_user');
        Schema::dropIfExists('categories');
    }
};
