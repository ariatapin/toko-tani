@php
    $autoLocationUser = auth()->user();
    $autoLocationLat = $autoLocationUser?->lat;
    $autoLocationLng = $autoLocationUser?->lng;
    $autoLocationResolver = app(\App\Services\Location\LocationResolver::class);
    $autoLocationResolved = $autoLocationResolver->forUser($autoLocationUser);
    $autoLocationHasLocation = $autoLocationResolver->hasActiveLocation($autoLocationUser);
    $autoLocationHasSyncedRegion = $autoLocationResolver->hasSyncedRegion($autoLocationUser);
    $autoLocationHasSyncedRegionCoordinates = $autoLocationResolver->hasSyncedRegionCoordinates($autoLocationUser);
    $autoLocationRegionNeedsCoordinateCompletion = $autoLocationHasSyncedRegion && ! $autoLocationHasSyncedRegionCoordinates;
@endphp

<section
    x-data="autoLocationPicker({
        endpoint: '{{ route('profile.location.coordinates') }}',
        csrfToken: '{{ csrf_token() }}',
        initialLat: @js($autoLocationLat),
        initialLng: @js($autoLocationLng),
        initialLocationLabel: @js((string) ($autoLocationResolved['label'] ?? 'Belum diset')),
        initialHasLocation: @js($autoLocationHasLocation),
        initialRegionSynced: @js($autoLocationHasSyncedRegionCoordinates),
    })"
    class="rounded-xl border border-sky-200 bg-sky-50/70 p-4"
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-sky-700">Lokasi Otomatis</p>
            <h4 class="mt-1 text-base font-bold text-slate-900">Gunakan posisi perangkat</h4>
            <p class="mt-1 text-sm text-slate-600">Browser akan meminta izin lokasi, lalu sistem menyimpan koordinat untuk cuaca, produk terdekat, dan sinkron wilayah akun jika kota terdeteksi.</p>
        </div>
        <button
            type="button"
            @click="requestLocation()"
            :disabled="loading || !supported || !secureContextReady"
            class="inline-flex items-center rounded-xl border border-sky-700 bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-800 disabled:cursor-not-allowed disabled:border-slate-300 disabled:bg-slate-200 disabled:text-slate-500"
        >
            <span x-show="!loading">Aktifkan GPS</span>
            <span x-show="loading">Membaca...</span>
        </button>
    </div>

    <div class="mt-3 rounded-lg border border-white/80 bg-white px-3 py-2 text-xs text-slate-600">
        <p class="text-slate-500">Lokasi aktif</p>
        <p class="mt-1 font-semibold text-slate-800" x-text="locationLabel || 'Belum diset'"></p>
    </div>

    <div class="mt-3 grid grid-cols-1 gap-2 text-xs text-slate-600 sm:grid-cols-2">
        <p class="rounded-lg border border-white/80 bg-white px-3 py-2">
            Lat akun aktif: <span class="font-semibold text-slate-800" x-text="lat || '-'"></span>
        </p>
        <p class="rounded-lg border border-white/80 bg-white px-3 py-2">
            Lng akun aktif: <span class="font-semibold text-slate-800" x-text="lng || '-'"></span>
        </p>
    </div>

    <p x-show="accuracy" class="mt-2 text-xs font-semibold text-sky-700">
        Akurasi sekitar <span x-text="accuracy"></span> meter.
    </p>
    @if($autoLocationRegionNeedsCoordinateCompletion)
        <p class="mt-2 text-xs font-semibold text-amber-700">
            Wilayah akun sudah tersimpan, tetapi koordinat kota belum lengkap. Cuaca akan memakai basis wilayah akun sampai data kota dilengkapi.
        </p>
    @endif
    <p x-show="hasLocation && regionSynced" class="mt-2 text-xs font-semibold text-sky-700">
        Wilayah akun berhasil disinkronkan dari GPS perangkat.
    </p>
    <p x-show="hasLocation && !regionSynced" class="mt-2 text-xs font-semibold text-amber-700">
        Koordinat perangkat tersimpan, tetapi wilayah akun masih perlu dipastikan.
    </p>
    <p x-show="status" class="mt-2 text-sm font-semibold text-emerald-700" x-text="status"></p>
    <p x-show="error" class="mt-2 text-sm font-semibold text-rose-700" x-text="error"></p>
    <p x-show="!supported" class="mt-2 text-sm font-semibold text-amber-700">Browser ini tidak mendukung akses lokasi perangkat.</p>
    <p x-show="supported && !secureContextReady" class="mt-2 text-sm font-semibold text-amber-700">GPS perangkat hanya bisa diakses dari koneksi aman seperti HTTPS atau localhost.</p>
</section>
