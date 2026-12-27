<main class="mx-auto max-w-7xl px-4 py-4 md:px-6 lg:px-8">
    @php
        $activeRecommendationRows = collect($weatherNotifications ?? [])
            ->filter(fn ($row) => is_array($row) && (($row['type'] ?? '') === 'recommendation'))
            ->values();
        $latestActiveRecommendation = $activeRecommendationRows->first();
        $activeRecommendationRoleLabel = match ((string) ($latestActiveRecommendation['role_target'] ?? 'consumer')) {
            'seller' => 'Penjual',
            'affiliate' => 'Affiliate',
            default => 'Pembeli',
        };
    @endphp

    @if(session('status'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
            {{ session('status') }}
        </div>
    @endif

    @if($errors->any() && !(auth()->guest() && in_array(old('auth_form'), ['login', 'register'], true)))
        <div class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    @if(auth()->check() && $activeRecommendationRows->isNotEmpty() && is_array($latestActiveRecommendation))
        <section class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-3xl">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-full border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                            Rekomendasi Aktif
                        </span>
                        <span class="inline-flex rounded-full border border-cyan-200 bg-cyan-50 px-2.5 py-1 text-[11px] font-semibold text-cyan-700">
                            Untuk mode {{ $activeRecommendationRoleLabel }}
                        </span>
                        <span class="inline-flex rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700">
                            {{ number_format((int) $activeRecommendationRows->count()) }} rekomendasi
                        </span>
                    </div>
                    <h2 class="mt-3 text-lg font-bold text-slate-900">{{ (string) ($latestActiveRecommendation['title'] ?? 'Rekomendasi Operasional') }}</h2>
                    <p class="mt-1 text-sm text-slate-700">{{ (string) ($latestActiveRecommendation['message'] ?? 'Ada rekomendasi operasional baru untuk akun Anda.') }}</p>
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-slate-600">
                        @if(!empty($latestActiveRecommendation['target_label']))
                            <span class="rounded-full border border-emerald-200 bg-white px-2 py-1 font-semibold text-emerald-700">
                                Target: {{ (string) $latestActiveRecommendation['target_label'] }}
                            </span>
                        @endif
                        @if(!empty($latestActiveRecommendation['valid_until_label']))
                            <span class="rounded-full border border-slate-200 bg-white px-2 py-1 font-semibold text-slate-700">
                                Berlaku hingga: {{ (string) $latestActiveRecommendation['valid_until_label'] }}
                            </span>
                        @endif
                        @if(!empty($latestActiveRecommendation['sent_at_label']))
                            <span class="rounded-full border border-slate-200 bg-white px-2 py-1 font-semibold text-slate-700">
                                Update: {{ (string) $latestActiveRecommendation['sent_at_label'] }}
                            </span>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if(!empty($latestActiveRecommendation['action_url']))
                        <a
                            href="{{ (string) $latestActiveRecommendation['action_url'] }}"
                            class="inline-flex items-center rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800"
                        >
                            {{ (string) (($latestActiveRecommendation['action_label'] ?? '') !== '' ? $latestActiveRecommendation['action_label'] : 'Buka Rekomendasi') }}
                        </a>
                    @endif
                    <a
                        href="{{ route('notifications.index', ['type' => 'recommendation']) }}"
                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                    >
                        Lihat Semua Rekomendasi
                    </a>
                </div>
            </div>
        </section>
    @endif

    <section class="mt-2 grid grid-cols-1 gap-5 {{ $isActiveConsumerDashboard ? 'lg:grid-cols-[1.5fr_0.78fr]' : '' }}">
        <div class="space-y-5">
            <div id="marketplace-products-panel">
                @include('marketplace._products-panel')
            </div>

            <div class="surface-card p-5">
                <h2 class="text-lg font-bold text-slate-900">Alur Belanja Cepat</h2>
                <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-3">
                    <article class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <p class="text-xs uppercase tracking-wide text-slate-500">1. Pilih Produk</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">Cari kebutuhan tani dari mitra aktif.</p>
                    </article>
                    <article class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <p class="text-xs uppercase tracking-wide text-slate-500">2. Checkout</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">Pilih metode pembayaran saat checkout. Metode saldo diproses otomatis, transfer bank lanjut upload bukti transfer.</p>
                    </article>
                    <article class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <p class="text-xs uppercase tracking-wide text-slate-500">3. Pantau Order</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">Upload bukti pembayaran dan monitor status pesanan.</p>
                    </article>
                </div>
            </div>
        </div>

        @if($isActiveConsumerDashboard)
            <aside class="space-y-4">
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
                    <h3 class="text-sm font-bold text-emerald-900">Ringkasan Consumer Aktif</h3>
                    <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <p class="text-emerald-800/80">Mode</p>
                            <p class="font-semibold text-emerald-900">{{ strtoupper($consumerSummary['mode'] ?? 'buyer') }}</p>
                        </div>
                        <div>
                            <p class="text-emerald-800/80">Status</p>
                            <p class="font-semibold text-emerald-900">{{ strtoupper($consumerSummary['mode_status'] ?? 'none') }}</p>
                        </div>
                        <div class="col-span-2">
                            <p class="text-emerald-800/80">Lokasi</p>
                            <p class="font-semibold text-emerald-900">{{ $consumerSummary['location_label'] ?? 'Belum diset' }}</p>
                        </div>
                        <div>
                            <p class="text-emerald-800/80">Total Order</p>
                            <p class="font-semibold text-emerald-900">{{ number_format((int) ($consumerSummary['total_orders'] ?? 0)) }}</p>
                        </div>
                        <div>
                            <p class="text-emerald-800/80">Order Aktif</p>
                            <p class="font-semibold text-emerald-900">{{ number_format((int) ($consumerSummary['active_orders'] ?? 0)) }}</p>
                        </div>
                        <div>
                            <p class="text-emerald-800/80">Uang Demo</p>
                            <p class="font-semibold text-emerald-900">Rp{{ number_format((float) ($consumerDemoBalance ?? 0), 0, ',', '.') }}</p>
                        </div>
                    </div>
                    @php
                        $activeMode = (string) ($consumerSummary['mode'] ?? 'buyer');
                        $activeModeStatus = (string) ($consumerSummary['mode_status'] ?? 'none');
                        $modeDashboardUrl = null;
                        $modeDashboardLabel = null;

                        if ($activeMode === 'affiliate' && $activeModeStatus === 'approved') {
                            $modeDashboardUrl = route('affiliate.dashboard');
                            $modeDashboardLabel = 'Masuk Dashboard Affiliate';
                        } elseif ($activeMode === 'farmer_seller' && $activeModeStatus === 'approved') {
                            $modeDashboardUrl = route('seller.dashboard');
                            $modeDashboardLabel = 'Masuk Dashboard Penjual';
                        }
                    @endphp
                    @if($modeDashboardUrl && $modeDashboardLabel)
                        <a
                            href="{{ $modeDashboardUrl }}"
                            class="mt-4 inline-flex items-center justify-center rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800"
                        >
                            {{ $modeDashboardLabel }}
                        </a>
                    @endif
                </div>
            </aside>
        @endif
    </section>
</main>
