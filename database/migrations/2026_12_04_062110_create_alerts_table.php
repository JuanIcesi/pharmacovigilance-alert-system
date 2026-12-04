<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('customer_id')
                ->constrained('customers')
                ->restrictOnDelete();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->string('lot_number', 50);

            $table->string('recipient_email');

            $table->string('status', 20)
                ->default('pending');

            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            $table->unique([
                'order_id',
                'lot_number',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
