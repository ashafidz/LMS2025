<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\Media\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SiteSettingController extends Controller
{
    /**
     * Menampilkan form untuk mengedit pengaturan situs.
     */
    public function edit()
    {
        // Ambil baris pertama dari pengaturan atau buat instance baru jika kosong
        $settings = SiteSetting::firstOrNew();

        return view('superadmin.settings.edit', compact('settings'));
    }

    /**
     * Memperbarui pengaturan situs di database.
     */
    public function update(Request $request)
    {
        $settings = SiteSetting::firstOrNew();

        $validated = $request->validate([
            'site_name' => 'required|string|max:255',
            'company_name' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'phone' => 'nullable|string|max:20',
            'npwp' => 'nullable|string|max:25',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048', // Validasi untuk logo
            'vat_percentage' => 'required|numeric|min:0|max:100',
            'transaction_fee_fixed' => 'required|numeric|min:0',
            'transaction_fee_percentage' => 'required|numeric|min:0|max:100',

            // Validasi baru untuk nominal poin
            'points_for_article' => 'required|integer|min:0',
            'points_for_video' => 'required|integer|min:0',
            'points_for_document' => 'required|integer|min:0',
            'points_for_quiz' => 'required|integer|min:0',
            'points_for_assignment' => 'required|integer|min:0',
            'points_for_polling' => 'required|integer|min:0',
            'points_for_wordcloud' => 'required|integer|min:0',
            // sometimes: form lama (tab yang masih terbuka saat deploy) tidak mengirim field ini
            'points_for_assessment' => 'sometimes|required|integer|min:0',

            // Validasi konversi poin ke diamond
            'point_to_diamond_rate' => 'required|numeric|min:0',
            'diamonds_for_purchase' => 'required|integer|min:0',

            'email' => 'nullable|email|max:255',
            'facebook_url' => 'nullable|url|max:255',
            'twitter_url' => 'nullable|url|max:255',
            'instagram_url' => 'nullable|url|max:255',
            'youtube_url' => 'nullable|url|max:255',
            'hero_video_url' => 'nullable|url|max:255',

            // Durasi "Masuk sebagai" hanya diatur superadmin; admin tidak bisa mengubah batasnya sendiri
            'impersonation_minutes' => $request->user()->hasRole('superadmin')
                ? 'required|integer|min:5|max:240'
                : 'exclude',
        ]);

        // Logika untuk menangani unggahan logo
        if ($request->hasFile('logo')) {
            // Hapus logo lama jika ada
            if ($settings->logo_path) {
                Storage::disk('public')->delete($settings->logo_path);
            }
            // Simpan logo baru (tetap PNG/JPG agar aman dirender DomPDF sertifikat, di-resize & strip EXIF)
            $validated['logo_path'] = ImageOptimizer::storeOptimized(
                $request->file('logo'),
                'logos',
                'public',
                800,
                800,
                85,
                false,
            );
        }

        // Perbarui atau simpan pengaturan di database
        $settings->fill($validated);
        $settings->save();

        // Hapus cache agar pengaturan baru dimuat di seluruh aplikasi
        \Illuminate\Support\Facades\Cache::forget('site_settings');

        return back()->with('success', 'Pengaturan situs berhasil diperbarui.');
    }
}
