<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('provider')->default('other');   // contabo, cloudflare, registrar, other
            $table->string('category')->nullable();          // vps, domain, tls, service
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('currency', 3)->default('EUR');
            $table->string('cycle')->default('monthly');     // monthly, yearly, once
            $table->date('due_date')->nullable();
            $table->string('status')->default('due');        // due, paid, overdue
            $table->timestamp('paid_at')->nullable();
            $table->string('box_key')->nullable();           // optional link to an OPS_BOXES key
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bills');
    }
};
