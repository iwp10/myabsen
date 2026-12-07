<x-app-layout>
    <x-slot name="header">
        <h2 class="font-bold text-xl text-slate-900 dark:text-white leading-tight">
            {{ __('Dashboard Siswa') }}
        </h2>
    </x-slot>

    <div class="py-4 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 sm:space-y-6">

            @if (session('status') || session('success'))
                <x-alert type="success" :autoDismiss="true">
                    {{ session('status') ?: session('success') }}
                </x-alert>
            @endif

            <!-- Header Ringkas Siswa (Emerald Primer) -->
            <div class="bg-emerald-700 dark:bg-emerald-800 rounded-xl p-4 sm:p-6 text-white shadow-md border-2 border-emerald-800 dark:border-emerald-700">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="min-w-0">
                        <h1 class="text-2xl font-bold tracking-tight text-white">Halo, {{ Auth::user()->name }}!</h1>
                        <p class="text-white/95 text-sm mt-1">
                            Kelas: <strong class="text-white font-semibold">{{ Auth::user()->siswa?->kelas?->nama ?? '-' }}</strong> •
                            NIS: <strong class="text-white font-semibold">{{ Auth::user()->siswa?->nis ?? Auth::user()->username }}</strong>
                        </p>
                    </div>
                    <div class="flex flex-col items-start sm:items-end sm:text-right flex-shrink-0">
                        <span class="text-xs text-white/90 uppercase font-medium tracking-wider">Tanggal Hari Ini</span>
                        <span class="mt-0.5 text-sm font-semibold text-white whitespace-nowrap">
                            {{ \Illuminate\Support\Carbon::now()->locale('id')->isoFormat('dddd, D MMMM YYYY') }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- 1. JADWAL & STATUS HARI INI (TAMPIL DI PALING ATAS PADA LAYAR PERTAMA) -->
            <div class="bg-white dark:bg-slate-900 rounded-xl shadow-xs border-2 border-slate-300 dark:border-slate-600 overflow-hidden">
                <div class="p-4 sm:p-5 border-b-2 border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <x-ui.icon name="calendar" size="md" class="text-emerald-700 dark:text-emerald-400" />
                            <span>Jadwal & Status Hari Ini</span>
                        </h2>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                            Status absensi per Mapel hari {{ \Illuminate\Support\Carbon::now()->locale('id')->isoFormat('dddd') }}.
                        </p>
                    </div>
                    <span class="text-xs font-bold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 px-2.5 py-1 rounded-lg">
                        {{ $statusHariIni->count() }} Mapel
                    </span>
                </div>

                <div class="p-4 sm:p-5">
                    @if($statusHariIni->isEmpty())
                        <div class="py-8 text-center">
                            <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 mb-3 border border-slate-300 dark:border-slate-600">
                                <x-ui.icon name="clock" size="lg" />
                            </div>
                            <p class="text-base font-bold text-slate-900 dark:text-white">Tidak ada Jadwal hari ini.</p>
                            <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 mt-1">Tidak ada Mapel yang dijadwalkan hari ini.</p>
                        </div>
                    @else
                        {{-- Kartu Mobile (< md) --}}
                        <div class="md:hidden space-y-3">
                            @foreach($statusHariIni as $item)
                                <div class="bg-white dark:bg-slate-800 border-2 border-slate-300 dark:border-slate-600 rounded-xl p-4 shadow-xs dark:shadow-lg dark:shadow-black/40 dark:ring-1 dark:ring-white/5 space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-mono font-bold bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-200 border border-slate-300 dark:border-slate-600 py-1 px-2.5 rounded-md">
                                            {{ substr($item['jadwal']->jam_mulai, 0, 5) }} - {{ substr($item['jadwal']->jam_selesai, 0, 5) }} WIB
                                        </span>
                                        <x-ui.status-badge :status="$item['status_value']" />
                                    </div>
                                    <div>
                                        <h3 class="font-bold text-base text-slate-900 dark:text-white leading-snug">
                                            {{ $item['jadwal']->mapel->nama }}
                                        </h3>
                                        <p class="text-xs font-medium text-slate-600 dark:text-slate-300 mt-0.5">
                                            Guru: <strong class="text-slate-800 dark:text-slate-200">{{ $item['jadwal']->guru->user->name }}</strong>
                                        </p>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        {{-- Tabel Desktop (>= md) --}}
                        <div class="hidden md:block overflow-x-auto rounded-lg border-2 border-slate-300 dark:border-slate-600">
                            <table class="min-w-full divide-y-2 divide-slate-200 dark:divide-slate-700">
                                <thead class="bg-slate-100 dark:bg-slate-800 border-b-2 border-slate-400 dark:border-slate-500">
                                    <tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider">Jam</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider">Mata Pelajaran</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider">Guru</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider">Status Kehadiran</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-slate-900 divide-y-2 divide-slate-200 dark:divide-slate-700">
                                    @foreach($statusHariIni as $item)
                                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/60 transition">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-900 dark:text-slate-100 font-medium tabular-nums">
                                                {{ substr($item['jadwal']->jam_mulai, 0, 5) }} - {{ substr($item['jadwal']->jam_selesai, 0, 5) }}
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-900 dark:text-white font-semibold">
                                                {{ $item['jadwal']->mapel->nama }}
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-600 dark:text-slate-300">
                                                {{ $item['jadwal']->guru->user->name }}
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                <x-ui.status-badge :status="$item['status_value']" />
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <!-- 2. RINGKASAN & BREAKDOWN KEHADIRAN (PERSENTASE MENONJOL & 4 KARTU 2 KOLOM DI HP) -->
            @php
                $persentase = $ringkasanKehadiran['persentase'] ?? 0;
                $totalSesi = $ringkasanKehadiran['total_sesi'] ?? 0;
            @endphp

            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <x-ui.icon name="chart-bar" size="md" class="text-emerald-700 dark:text-emerald-400" />
                        <span>Rincian & Persentase Kehadiran</span>
                    </h2>
                    <a href="{{ route('siswa.riwayat') }}" class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 hover:text-emerald-800 dark:hover:text-emerald-300 hover:underline rounded-lg focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-emerald-500 flex items-center gap-1 min-h-[44px]">
                        <span>Lihat Riwayat</span>
                    </a>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 sm:gap-4">
                    <!-- Kartu Persentase Utama Menonjol -->
                    <div class="lg:col-span-4 bg-white dark:bg-slate-900 rounded-xl p-4 sm:p-5 shadow-xs border-2 border-slate-300 dark:border-slate-600 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                    Total Persentase Kehadiran
                                </span>
                                @if($totalSesi > 0)
                                    <span class="{{ \App\Support\Ui::persenBadge($persentase) }}">
                                        {{ $persentase >= config('absensi.batas_kehadiran_rendah', 75) ? 'Memenuhi Target' : 'Di Bawah Target' }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300 border border-slate-300 dark:border-slate-600">
                                        Belum ada data
                                    </span>
                                @endif
                            </div>

                            <div class="mt-3 flex items-baseline gap-2">
                                <span class="text-4xl font-extrabold tracking-tight {{ $totalSesi > 0 ? \App\Support\Ui::persenWarna($persentase) : 'text-slate-700 dark:text-slate-300' }}">
                                    {{ $persentase }}%
                                </span>
                                <span class="text-xs text-slate-600 dark:text-slate-400">
                                    dari {{ $totalSesi }} pertemuan
                                </span>
                            </div>

                            <!-- Progress Bar Persentase -->
                            <div role="progressbar"
                                 aria-valuenow="{{ $persentase }}"
                                 aria-valuemin="0"
                                 aria-valuemax="100"
                                 aria-label="Persentase kehadiran"
                                 class="w-full bg-slate-200 dark:bg-slate-700 h-2.5 rounded-full mt-3 overflow-hidden">
                                <div class="h-2.5 rounded-full transition-all duration-500 {{ $totalSesi > 0 ? ($persentase >= config('absensi.batas_kehadiran_rendah', 75) ? 'bg-emerald-600 dark:bg-emerald-400' : 'bg-red-600 dark:bg-red-400') : 'bg-slate-400' }}"
                                     style="width: {{ min(100, max(0, $persentase)) }}%;">
                                </div>
                            </div>
                        </div>

                        <!-- Keterangan Rumus Transparan -->
                        <div class="mt-4 pt-3 border-t-2 border-slate-200 dark:border-slate-700 text-[11px] text-slate-600 dark:text-slate-300 flex items-start gap-1.5">
                            <x-ui.icon name="info" size="sm" class="text-emerald-700 dark:text-emerald-400 shrink-0 mt-0.5" />
                            <span>
                                Rumus: <span class="font-bold text-slate-900 dark:text-slate-100">((Hadir + Izin + Sakit) / Total Pertemuan) × 100</span>. Hanya Alpa yang mengurangi persentase.
                            </span>
                        </div>
                    </div>

                    <!-- 4 Kartu Breakdown (2 Kolom) -->
                    <div class="lg:col-span-8 grid grid-cols-2 gap-3 sm:gap-4">
                        <!-- Total Hadir -->
                        <x-ui.stat-card
                            label="Total Hadir"
                            :value="$ringkasanKehadiran['total_hadir']"
                            color="hadir"
                            description="Masuk kelas"
                            :href="route('siswa.riwayat', ['tab' => 'semua', 'status' => 'hadir', 'periode' => 'semua'])"
                            aria-label="Lihat rincian riwayat hadir: {{ $ringkasanKehadiran['total_hadir'] }} pertemuan"
                        >
                            <x-slot:iconSlot>
                                <x-ui.icon name="check" size="lg" class="text-emerald-700 dark:text-emerald-300" />
                            </x-slot:iconSlot>
                        </x-ui.stat-card>

                        <!-- Total Izin -->
                        <x-ui.stat-card
                            label="Total Izin"
                            :value="$ringkasanKehadiran['total_izin']"
                            color="izin"
                            description="Dihitung hadir"
                            :href="route('siswa.riwayat', ['tab' => 'semua', 'status' => 'izin', 'periode' => 'semua'])"
                            aria-label="Lihat rincian riwayat izin: {{ $ringkasanKehadiran['total_izin'] }} pertemuan"
                        >
                            <x-slot:iconSlot>
                                <x-ui.icon name="info" size="lg" class="text-blue-700 dark:text-blue-300" />
                            </x-slot:iconSlot>
                        </x-ui.stat-card>

                        <!-- Total Sakit -->
                        <x-ui.stat-card
                            label="Total Sakit"
                            :value="$ringkasanKehadiran['total_sakit']"
                            color="sakit"
                            description="Dihitung hadir"
                            :href="route('siswa.riwayat', ['tab' => 'semua', 'status' => 'sakit', 'periode' => 'semua'])"
                            aria-label="Lihat rincian riwayat sakit: {{ $ringkasanKehadiran['total_sakit'] }} pertemuan"
                        >
                            <x-slot:iconSlot>
                                <x-ui.icon name="plus" size="lg" class="text-amber-700 dark:text-amber-300" />
                            </x-slot:iconSlot>
                        </x-ui.stat-card>

                        <!-- Total Alpa -->
                        <x-ui.stat-card
                            label="Total Alpa"
                            :value="$ringkasanKehadiran['total_alpa']"
                            color="alpa"
                            description="Mengurangi %"
                            :href="route('siswa.riwayat', ['tab' => 'semua', 'status' => 'alpa', 'periode' => 'semua'])"
                            aria-label="Lihat rincian riwayat alpa: {{ $ringkasanKehadiran['total_alpa'] }} pertemuan"
                        >
                            <x-slot:iconSlot>
                                <x-ui.icon name="x" size="lg" class="text-red-700 dark:text-red-300" />
                            </x-slot:iconSlot>
                        </x-ui.stat-card>
                    </div>
                </div>
            </div>

            <!-- 3. GRAFIK KEHADIRAN (SEMUA PERIODE) -->
            <section aria-labelledby="judul-grafik-kehadiran-siswa" class="space-y-4">
                <div>
                    <h2 id="judul-grafik-kehadiran-siswa" class="text-base font-bold text-slate-900 dark:text-white">
                        Grafik Kehadiran
                    </h2>
                    <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                        {{ $grafikKehadiran['periode']['label'] ?? 'Semua periode' }}
                    </p>
                </div>

                @if ($grafikKehadiran['is_kosong'])
                    <x-ui.grafik-kehadiran
                        jenis="donut"
                        judul="Komposisi Status"
                        :subjudul="$grafikKehadiran['periode']['label'] ?? 'Semua periode'"
                        :data="$grafikKehadiran"
                        empty-title="Belum ada data kehadiran"
                        empty-message="Grafik akan tampil setelah ada catatan absensi."
                    />
                @else
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        <x-ui.grafik-kehadiran
                            jenis="donut"
                            judul="Komposisi Status"
                            :subjudul="number_format($grafikKehadiran['komposisi']['total'], 0, ',', '.') . ' catatan absensi'"
                            :data="$grafikKehadiran"
                            class="lg:col-span-1"
                        />
                        <x-ui.grafik-kehadiran
                            jenis="garis"
                            judul="Kehadiran per Bulan"
                            :subjudul="$grafikKehadiran['periode']['label'] ?? 'Semua periode'"
                            :data="$grafikKehadiran"
                            class="lg:col-span-2"
                        />
                    </div>
                @endif
            </section>

            <!-- Tombol Aksi Tambahan -->
            <div class="flex justify-end pt-2">
                <a href="{{ route('siswa.riwayat') }}"
                   class="inline-flex items-center justify-center px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white dark:bg-emerald-400 dark:hover:bg-emerald-300 dark:text-slate-950 rounded-xl font-bold text-xs uppercase tracking-wider focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-emerald-500 transition shadow-xs gap-2 min-h-[44px]">
                    <x-ui.icon name="history" size="sm" />
                    <span>Riwayat & Persentase Mapel</span>
                </a>
            </div>

        </div>
    </div>
</x-app-layout>
