<div x-data="{
        action: '',
        title: '',
        type: '',
        items: [],
        confirmText: 'Lanjutkan',
        confirmColor: 'danger',
        method: 'POST',
        submitting: false,

        get countTotal() {
            return this.items.length;
        },
        get countNonaktif() {
            return this.items.filter(i => Boolean(i.hasHistory)).length;
        },
        get countPermanen() {
            return this.items.filter(i => !Boolean(i.hasHistory)).length;
        },
        get first10Items() {
            return this.items.slice(0, 10);
        },
        get remainingCount() {
            return Math.max(0, this.items.length - 10);
        }
    }"
    @open-confirm-massal-modal.window="
        action = $event.detail.action;
        title = $event.detail.title || 'Konfirmasi Aksi Massal';
        type = $event.detail.type || '';
        items = $event.detail.items || [];
        confirmText = $event.detail.confirmText || 'Lanjutkan';
        confirmColor = $event.detail.confirmColor || 'danger';
        method = $event.detail.method || 'POST';
        submitting = false;
        $dispatch('open-modal', 'global-confirm-massal-modal');
    ">

    <x-modal name="global-confirm-massal-modal" focusable maxWidth="lg">
        <form :action="action" method="POST" @submit="submitting = true" class="p-6 relative bg-white dark:bg-slate-900 border-2 border-slate-300 dark:border-slate-600 rounded-xl">
            @csrf
            <template x-for="item in items" :key="item.id">
                <input type="hidden" name="ids[]" :value="item.id">
            </template>

            <!-- Tombol Tutup (X) -->
            <button type="button" x-bind:disabled="submitting" x-on:click="$dispatch('close-modal', 'global-confirm-massal-modal')" aria-label="Tutup Modal" class="absolute top-3 right-3 min-h-[44px] min-w-[44px] flex items-center justify-center rounded-lg text-slate-600 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200 focus:outline-none focus-visible:ring-4 focus-visible:ring-emerald-500/50 disabled:opacity-50">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>

            <div class="flex items-start gap-4">
                <!-- Ikon Modal Sesuai Tipe -->
                <div class="flex-shrink-0 w-11 h-11 rounded-full flex items-center justify-center border"
                     :class="{
                         'bg-red-100 dark:bg-red-500/15 text-red-700 dark:text-red-300 border-red-400 dark:border-red-500/50': confirmColor === 'danger',
                         'bg-amber-100 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 border-amber-400 dark:border-amber-500/50': confirmColor === 'warning',
                         'bg-emerald-100 dark:bg-emerald-500/15 text-emerald-800 dark:text-emerald-300 border-emerald-400 dark:border-emerald-500/50': confirmColor === 'primary'
                     }">
                    <template x-if="confirmColor === 'danger'">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </template>
                    <template x-if="confirmColor === 'warning'">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </template>
                    <template x-if="confirmColor === 'primary'">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                    </template>
                </div>

                <div class="flex-1 min-w-0 pr-6">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white" x-text="title"></h2>

                    <!-- Konten Khusus Hapus Siswa -->
                    <template x-if="type === 'siswa-hapus'">
                        <div class="mt-3 space-y-2 text-sm text-slate-600 dark:text-slate-300">
                            <!-- Bagian Siswa Berriwayat (Nonaktif) -->
                            <div class="p-3 rounded-xl bg-slate-100 dark:bg-slate-800 border-2 border-slate-300 dark:border-slate-600 flex items-start gap-2.5">
                                <svg class="size-5 shrink-0 text-amber-700 dark:text-amber-400 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <div>
                                    <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="countNonaktif + ' siswa'"></span>
                                    <span> akan </span>
                                    <span class="font-semibold text-amber-800 dark:text-amber-300">DINONAKTIFKAN</span>
                                    <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Memiliki riwayat absensi, akun tetap tersimpan, dan dapat dipulihkan lewat menu Data Terhapus.</p>
                                </div>
                            </div>

                            <!-- Bagian Siswa Tanpa Riwayat (Permanen) -->
                            <div x-show="countPermanen > 0" class="p-3 rounded-xl bg-red-100 dark:bg-red-500/15 border-2 border-red-400 dark:border-red-500/50 flex items-start gap-2.5">
                                <svg class="size-5 shrink-0 text-red-700 dark:text-red-300 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                </svg>
                                <div>
                                    <span class="font-bold text-red-900 dark:text-red-200" x-text="countPermanen + ' siswa'"></span>
                                    <span class="text-red-900 dark:text-red-300"> akan </span>
                                    <span class="font-bold text-red-800 dark:text-red-300">DIHAPUS PERMANEN</span>
                                    <p class="text-xs text-red-800 dark:text-red-300 mt-0.5 font-medium">Belum punya riwayat absensi. Data beserta akun akan dihapus selamanya dan tidak dapat dikembalikan!</p>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Konten Khusus Reset Password Siswa -->
                    <template x-if="type === 'siswa-reset'">
                        <div class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                            <p>
                                Password <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="countTotal"></span> siswa akan direset ke password awal dan mereka wajib menggantinya saat login berikutnya.
                            </p>
                        </div>
                    </template>

                    <!-- Konten Khusus Pemulihan Arsip -->
                    <template x-if="type === 'arsip-pulihkan'">
                        <div class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                            <p>
                                Pulihkan <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="countTotal"></span> data yang dipilih ke daftar master data aktif?
                            </p>
                        </div>
                    </template>

                    <!-- Daftar Nama Siswa / Data (Maksimal 10 Nama Pertama) -->
                    <div class="mt-4 p-3 bg-slate-100 dark:bg-slate-800 rounded-xl border-2 border-slate-300 dark:border-slate-600 text-xs">
                        <p class="font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Rincian data yang dipilih:</p>
                        <div class="flex flex-wrap gap-1.5 max-h-36 overflow-y-auto">
                            <template x-for="item in first10Items" :key="item.id">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-slate-200 dark:bg-slate-700 text-slate-800 dark:text-slate-200" x-text="item.name"></span>
                            </template>
                            <span x-show="remainingCount > 0" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold text-slate-600 dark:text-slate-300" x-text="'dan ' + remainingCount + ' lainnya'"></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-3 pt-4 border-t-2 border-slate-200 dark:border-slate-700">
                <x-secondary-button type="button" x-bind:disabled="submitting" x-on:click="$dispatch('close-modal', 'global-confirm-massal-modal')">
                    Batal
                </x-secondary-button>

                <template x-if="confirmColor === 'danger'">
                    <button type="submit" x-bind:disabled="submitting || items.length === 0"
                        class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] px-4 py-2.5 bg-red-700 hover:bg-red-800 active:bg-red-900 text-white dark:bg-red-400 dark:hover:bg-red-300 dark:text-slate-950 font-semibold text-sm rounded-xl shadow-xs transition duration-150 ease-in-out focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-red-500 disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg x-show="submitting" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white dark:text-slate-950" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span x-text="submitting ? 'Memproses...' : confirmText"></span>
                    </button>
                </template>

                <template x-if="confirmColor === 'warning'">
                    <button type="submit" x-bind:disabled="submitting || items.length === 0"
                        class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] px-4 py-2.5 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white dark:bg-amber-400 dark:hover:bg-amber-300 dark:text-slate-950 font-semibold text-sm rounded-xl shadow-xs transition duration-150 ease-in-out focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-amber-500 disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg x-show="submitting" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white dark:text-slate-950" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span x-text="submitting ? 'Memproses...' : confirmText"></span>
                    </button>
                </template>

                <template x-if="confirmColor === 'primary'">
                    <button type="submit" x-bind:disabled="submitting || items.length === 0"
                        class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white dark:bg-emerald-400 dark:hover:bg-emerald-300 dark:text-slate-950 font-semibold text-sm rounded-xl shadow-xs transition duration-150 ease-in-out focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg x-show="submitting" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white dark:text-slate-950" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span x-text="submitting ? 'Memproses...' : confirmText"></span>
                    </button>
                </template>
            </div>
        </form>
    </x-modal>
</div>
