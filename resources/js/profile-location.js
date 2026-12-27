window.regionPicker = function ({ provinceId = 0, cityId = 0, districtId = 0 } = {}) {
    return {
        provinces: [],
        cities: [],
        districts: [],

        provinceId: provinceId || '',
        cityId: cityId || '',
        districtId: districtId || '',

        selectedCityLatLng: '',
        syncListener: null,

        async init() {
            await this.loadProvinces();
            this.registerSyncListener();

            if (this.provinceId) {
                await this.loadCities(this.provinceId, { preserveSelection: true });
            }
            if (this.cityId) {
                await this.loadDistricts(this.cityId, { preserveSelection: true });
                this.setCityLatLng();
            }
        },

        async loadProvinces() {
            const res = await fetch('/regions/provinces');
            this.provinces = await res.json();
        },

        async loadCities(provinceId, { preserveSelection = false } = {}) {
            const currentCityId = this.cityId;
            const currentDistrictId = this.districtId;
            this.cities = [];
            this.districts = [];
            this.selectedCityLatLng = '';

            const res = await fetch(`/regions/cities/${provinceId}`);
            this.cities = await res.json();

            if (preserveSelection && this.cities.some((entry) => String(entry.id) === String(currentCityId))) {
                this.cityId = String(currentCityId);
                this.districtId = String(currentDistrictId || '');
            } else {
                this.cityId = '';
                this.districtId = '';
            }
        },

        async loadDistricts(cityId, { preserveSelection = false } = {}) {
            const currentDistrictId = this.districtId;
            this.districts = [];

            const res = await fetch(`/regions/districts/${cityId}`);
            this.districts = await res.json();

            if (preserveSelection && this.districts.some((entry) => String(entry.id) === String(currentDistrictId))) {
                this.districtId = String(currentDistrictId);
            } else {
                this.districtId = '';
            }
        },

        async onProvinceChange() {
            if (!this.provinceId) {
                this.cities = [];
                this.cityId = '';
                this.districts = [];
                this.districtId = '';
                this.selectedCityLatLng = '';
                return;
            }
            await this.loadCities(this.provinceId);
        },

        async onCityChange() {
            if (!this.cityId) {
                this.districts = [];
                this.districtId = '';
                this.selectedCityLatLng = '';
                return;
            }
            await this.loadDistricts(this.cityId);
            this.setCityLatLng();
        },

        setCityLatLng() {
            const city = this.cities.find((entry) => String(entry.id) === String(this.cityId));
            if (!city) {
                this.selectedCityLatLng = '';
                return;
            }
            const lat = city.lat;
            const lng = city.lng;
            const hasLat = lat !== null && lat !== undefined && String(lat).trim() !== '';
            const hasLng = lng !== null && lng !== undefined && String(lng).trim() !== '';
            this.selectedCityLatLng = hasLat && hasLng ? `${lat}, ${lng}` : '(lat/lng kosong)';
        },

        registerSyncListener() {
            this.syncListener = async (event) => {
                await this.applyResolvedLocation(event?.detail || {});
            };

            window.addEventListener('profile-location-synced', this.syncListener);
        },

        async applyResolvedLocation(detail = {}) {
            const nextProvinceId = detail?.province_id ? String(detail.province_id) : '';
            const nextCityId = detail?.city_id ? String(detail.city_id) : '';
            const nextDistrictId = detail?.district_id ? String(detail.district_id) : '';

            if (!nextProvinceId || !nextCityId) {
                return;
            }

            this.provinceId = nextProvinceId;
            await this.loadCities(this.provinceId);

            if (!this.cities.some((entry) => String(entry.id) === nextCityId)) {
                return;
            }

            this.cityId = nextCityId;
            await this.loadDistricts(this.cityId);

            if (nextDistrictId && this.districts.some((entry) => String(entry.id) === nextDistrictId)) {
                this.districtId = nextDistrictId;
            } else {
                this.districtId = '';
            }

            this.setCityLatLng();
        },
    };
};

window.autoLocationPicker = function ({
    endpoint = '',
    csrfToken = '',
    initialLat = null,
    initialLng = null,
    initialLocationLabel = '',
    initialHasLocation = false,
    initialRegionSynced = false,
} = {}) {
    return {
        endpoint,
        csrfToken,
        supported: typeof navigator !== 'undefined' && 'geolocation' in navigator,
        secureContextReady: typeof window !== 'undefined'
            ? Boolean(window.isSecureContext || ['localhost', '127.0.0.1', '[::1]', '::1'].includes(window.location?.hostname || ''))
            : false,
        loading: false,
        status: '',
        error: '',
        lat: initialLat || '',
        lng: initialLng || '',
        accuracy: '',
        locationLabel: initialLocationLabel || '',
        hasLocation: Boolean(initialHasLocation),
        regionSynced: Boolean(initialRegionSynced),

        async requestLocation() {
            this.status = '';
            this.error = '';

            if (!this.supported) {
                this.error = 'Browser ini tidak mendukung akses lokasi perangkat.';
                return;
            }

            if (!this.secureContextReady) {
                this.error = 'Akses GPS butuh koneksi aman (HTTPS atau localhost). Buka aplikasi lewat HTTPS lalu coba lagi.';
                return;
            }

            if (!this.endpoint || !this.csrfToken) {
                this.error = 'Endpoint lokasi belum siap.';
                return;
            }

            const permissionError = await this.resolvePermissionError();
            if (permissionError) {
                this.error = permissionError;
                return;
            }

            this.loading = true;

            navigator.geolocation.getCurrentPosition(
                async (position) => {
                    try {
                        const coords = position.coords || {};
                        const payload = {
                            lat: coords.latitude,
                            lng: coords.longitude,
                            accuracy: coords.accuracy,
                        };

                        const res = await fetch(this.endpoint, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify(payload),
                        });

                        const contentType = (res.headers.get('content-type') || '').toLowerCase();
                        const expectsJson = contentType.includes('application/json');
                        const body = expectsJson ? await res.json().catch(() => ({})) : {};

                        if (
                            res.status === 401
                            || res.status === 419
                            || res.redirected
                            || (!expectsJson && res.ok)
                        ) {
                            throw new Error('Sesi login Anda sudah habis. Muat ulang halaman lalu login kembali sebelum mengaktifkan GPS.');
                        }

                        if (!res.ok) {
                            const message = body?.message || 'Lokasi otomatis gagal disimpan.';
                            throw new Error(message);
                        }

                        this.lat = body.lat || payload.lat;
                        this.lng = body.lng || payload.lng;
                        this.accuracy = payload.accuracy ? Math.round(payload.accuracy) : '';
                        this.locationLabel = body?.location_label || this.locationLabel;
                        this.hasLocation = Boolean(body?.has_location);
                        this.regionSynced = Boolean(body?.region_synced);
                        this.status = body?.message || 'Lokasi otomatis berhasil disimpan.';
                        this.syncLocationState(body);
                    } catch (err) {
                        this.error = err?.message || 'Lokasi otomatis gagal disimpan.';
                    } finally {
                        this.loading = false;
                    }
                },
                (err) => {
                    this.loading = false;

                    if (err?.code === 1) {
                        this.error = 'Izin lokasi ditolak. Periksa izin lokasi pada browser, izinkan untuk situs ini, lalu pastikan GPS perangkat aktif.';
                        return;
                    }

                    if (err?.code === 2) {
                        this.error = 'Posisi perangkat belum bisa dibaca. Pastikan GPS atau layanan lokasi perangkat sedang aktif.';
                        return;
                    }

                    if (err?.code === 3) {
                        this.error = 'Permintaan lokasi melewati batas waktu.';
                        return;
                    }

                    this.error = 'Lokasi otomatis belum bisa diaktifkan.';
                },
                {
                    enableHighAccuracy: true,
                    timeout: 12000,
                    maximumAge: 300000,
                }
            );
        },

        async resolvePermissionError() {
            if (
                typeof navigator === 'undefined'
                || !navigator.permissions
                || typeof navigator.permissions.query !== 'function'
            ) {
                return '';
            }

            try {
                const result = await navigator.permissions.query({ name: 'geolocation' });
                if (result?.state === 'denied') {
                    return 'Akses lokasi sedang diblokir oleh browser. Izinkan lokasi untuk situs ini, lalu coba lagi.';
                }
            } catch (err) {
                return '';
            }

            return '';
        },

        syncLocationState(body = {}) {
            window.dispatchEvent(new CustomEvent('profile-location-synced', {
                detail: body,
            }));

            const nextLabel = (body?.location_label || '').toString().trim();
            if (nextLabel !== '') {
                document.querySelectorAll('[data-current-location-label]').forEach((node) => {
                    node.textContent = nextLabel;
                });
            }

            document.querySelectorAll('[data-location-badge]').forEach((node) => {
                const syncedLabel = (node.getAttribute('data-synced-label') || 'Wilayah Tersinkron').trim();
                const coordinatesLabel = (node.getAttribute('data-coordinates-label') || 'Koordinat Tersimpan').trim();
                const emptyLabel = (node.getAttribute('data-empty-label') || 'Belum Diset').trim();
                const isActive = Boolean(body?.has_location);
                const isRegionSynced = Boolean(body?.region_synced);

                node.textContent = isRegionSynced
                    ? syncedLabel
                    : (isActive ? coordinatesLabel : emptyLabel);

                node.classList.toggle('border-emerald-200', isRegionSynced);
                node.classList.toggle('bg-emerald-50', isRegionSynced);
                node.classList.toggle('text-emerald-700', isRegionSynced);

                node.classList.toggle('border-sky-200', !isRegionSynced && isActive);
                node.classList.toggle('bg-sky-50', !isRegionSynced && isActive);
                node.classList.toggle('text-sky-700', !isRegionSynced && isActive);

                node.classList.toggle('border-amber-200', !isRegionSynced && !isActive);
                node.classList.toggle('bg-amber-50', !isRegionSynced && !isActive);
                node.classList.toggle('text-amber-700', !isRegionSynced && !isActive);
            });
        },
    };
};
