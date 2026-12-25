<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('category_managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['category_id', 'user_id']);
        });

        // Keep the authority managers already hold through the rooms they manage.
        $now = now()->toDateTimeString();
        DB::table('category_managers')->insertUsing(
            ['category_id', 'user_id', 'created_at', 'updated_at'],
            DB::table('room_managers')
                ->join('rooms', 'rooms.id', '=', 'room_managers.room_id')
                ->select('rooms.category_id', 'room_managers.user_id')
                ->selectRaw('?, ?', [$now, $now])
                ->distinct(),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('category_managers');
    }
};
