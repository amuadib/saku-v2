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
        if (! Schema::hasTable('wa_templates')) {
            Schema::create('wa_templates', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('kode', 100)->unique();
                $table->string('nama');
                $table->string('kategori', 50)->default('umum');
                $table->string('tipe', 20)->default('pesan');
                $table->text('deskripsi')->nullable();
                $table->longText('konten');
                $table->json('variabel_tersedia')->nullable();
                $table->boolean('is_system')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['tipe', 'kategori', 'is_active']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wa_templates');
    }
};
