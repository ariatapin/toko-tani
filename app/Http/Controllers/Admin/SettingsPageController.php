<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SettingsPageController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        // CATATAN-AUDIT: Halaman settings lama dialihkan ke Marketplace > Konten agar alur admin lebih sederhana.
        return redirect()->route('admin.modules.marketplace', ['section' => 'content']);
    }

    public function updateMitraSubmission(Request $request): RedirectResponse
    {
        // CATATAN-AUDIT: Flag accept_mitra mengontrol akses pengajuan Mitra via banner/promo di landing page.
        $payload = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        if (! Schema::hasTable('feature_flags')) {
            return back()->withErrors([
                'feature_flags' => 'Tabel feature_flags belum tersedia. Jalankan migrasi terlebih dahulu.',
            ]);
        }

        DB::table('feature_flags')->updateOrInsert(
            ['key' => 'accept_mitra'],
            [
                'is_enabled' => (bool) ($payload['is_enabled'] ?? false),
                'description' => trim((string) ($payload['description'] ?? '')) ?: null,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        return back()->with('status', 'Status pengajuan mitra berhasil diperbarui.');
    }

    public function updateRoleAutomation(Request $request): RedirectResponse
    {
        // CATATAN-AUDIT: Flag automation_role_cycle mengontrol auto-run berkala sistem simulasi role.
        $payload = $request->validate([
            'automation_enabled' => ['nullable', 'boolean'],
            'automation_description' => ['nullable', 'string', 'max:500'],
        ]);

        if (! Schema::hasTable('feature_flags')) {
            return back()->withErrors([
                'feature_flags' => 'Tabel feature_flags belum tersedia. Jalankan migrasi terlebih dahulu.',
            ]);
        }

        DB::table('feature_flags')->updateOrInsert(
            ['key' => 'automation_role_cycle'],
            [
                'is_enabled' => (bool) ($payload['automation_enabled'] ?? false),
                'description' => trim((string) ($payload['automation_description'] ?? '')) ?: null,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        return back()->with('status', 'Status otomasi role berhasil diperbarui.');
    }

}
