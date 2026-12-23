<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setting', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->string('type', 30)->default('text');
            $table->timestamps();
        });

        $now = now();

        DB::table('setting')->insert([
            ['key' => 'app_name', 'value' => '7zone', 'type' => 'text', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'app_tagline', 'value' => 'Temukan permainanmu. Bergerak lebih aktif.', 'type' => 'text', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'logo_image', 'value' => null, 'type' => 'image', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'favicon_image', 'value' => null, 'type' => 'image', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'hero_title', 'value' => 'Temukan Olahraga Favoritmu', 'type' => 'text', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'hero_subtitle', 'value' => 'Satu tempat untuk berbagai pengalaman olahraga dan aktivitas sehat.', 'type' => 'textarea', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'hero_image', 'value' => 'https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=2000&q=90', 'type' => 'image', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'about_title', 'value' => 'Aktif bergerak, lebih menyenangkan', 'type' => 'text', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'about_description', 'value' => 'Nikmati berbagai pilihan olahraga dan fasilitas dalam satu tempat.', 'type' => 'textarea', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'primary_color', 'value' => '#2596be', 'type' => 'color', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'phone_number', 'value' => '089637761500', 'type' => 'phone', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'whatsapp_number', 'value' => '6289637761500', 'type' => 'phone', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'email', 'value' => null, 'type' => 'email', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'address', 'value' => 'Alamat 7zone belum diatur', 'type' => 'textarea', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'latitude', 'value' => null, 'type' => 'number', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'longitude', 'value' => null, 'type' => 'number', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'instagram', 'value' => null, 'type' => 'text', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'instagram_url', 'value' => null, 'type' => 'url', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'facebook_url', 'value' => null, 'type' => 'url', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'tiktok_url', 'value' => null, 'type' => 'url', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'google_maps_url', 'value' => null, 'type' => 'url', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'google_maps_embed_url', 'value' => null, 'type' => 'url', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'opening_hours', 'value' => null, 'type' => 'textarea', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'footer_text', 'value' => 'Hak cipta dilindungi.', 'type' => 'text', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('setting');
    }
};
