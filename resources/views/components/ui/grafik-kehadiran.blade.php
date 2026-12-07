@props([
    'jenis' => 'garis',
    'judul' => '',
    'subjudul' => null,
    'data' => [],
    'heading' => 'h3',
    'emptyTitle' => 'Belum ada data kehadiran',
    'emptyMessage' => 'Grafik akan tampil setelah absensi dicatat pada periode ini.',
])

@php
    $isKosong = (bool) ($data['is_kosong'] ?? true);
    $tren = is_array($data['tren'] ?? null) ? $data['tren'] : [];
    $komposisi = is_array($data['komposisi'] ?? null) ? $data['komposisi'] : [];
    $perKelasMapel = is_array($data['per_kelas_mapel'] ?? null) ? $data['per_kelas_mapel'] : [];

    if ($jenis === 'garis' && count($tren) === 0) {
        $isKosong = true;
    }

    if ($jenis === 'donut' && (int) ($komposisi['total'] ?? 0) <= 0) {
        $isKosong = true;
    }

    if ($jenis === 'batang_horizontal' && count($perKelasMapel) === 0) {
        $isKosong = true;
    }

    $headingTag = $heading === 'h2' ? 'h2' : 'h3';

    $formatPersen = static function (float|int $nilai): string {
        $dibulatkan = round((float) $nilai, 2);
        if ((float) ((int) $dibulatkan) === $dibulatkan) {
            return (int) $dibulatkan . '%';
        }

        return str_replace('.', ',', rtrim(rtrim(number_format($dibulatkan, 2, '.', ''), '0'), '.')) . '%';
    };

    $daftarStatus = [
        [
            'kode' => 'hadir',
            'label' => 'Hadir',
            'swatch' => 'bg-emerald-600 dark:bg-emerald-400',
            'jumlah' => (int) ($komposisi['hadir'] ?? 0),
            'persen' => (float) ($komposisi['persen']['hadir'] ?? 0),
        ],
        [
            'kode' => 'izin',
            'label' => 'Izin',
            'swatch' => 'bg-blue-600 dark:bg-blue-400',
            'jumlah' => (int) ($komposisi['izin'] ?? 0),
            'persen' => (float) ($komposisi['persen']['izin'] ?? 0),
        ],
        [
            'kode' => 'sakit',
            'label' => 'Sakit',
            'swatch' => 'bg-amber-600 dark:bg-amber-400',
            'jumlah' => (int) ($komposisi['sakit'] ?? 0),
            'persen' => (float) ($komposisi['persen']['sakit'] ?? 0),
        ],
        [
            'kode' => 'alpa',
            'label' => 'Alpa',
            'swatch' => 'bg-red-600 dark:bg-red-400',
            'jumlah' => (int) ($komposisi['alpa'] ?? 0),
            'persen' => (float) ($komposisi['persen']['alpa'] ?? 0),
        ],
    ];

    $payloadGrafik = match ($jenis) {
        'garis' => ['tren' => $tren],
        'batang_horizontal' => ['per_kelas_mapel' => $perKelasMapel],
        default => ['komposisi' => $komposisi],
    };

    $jenisLabel = match ($jenis) {
        'garis' => 'Grafik garis ',
        'batang_horizontal' => 'Grafik batang horizontal ',
        default => 'Grafik donut ',
    };

    $ariaLabel = $jenisLabel . $judul . ($subjudul ? ', ' . $subjudul : '');
    $tinggiBatangPx = max(180, min(420, count($perKelasMapel) * 44 + 48));
@endphp

@if ($isKosong)
    <div {{ $attributes }}>
        @if ($headingTag === 'h2' && $judul)
            <section class="space-y-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $judul }}</h2>
                    @if ($subjudul)
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">{{ $subjudul }}</p>
                    @endif
                </div>
                <x-ui.empty-state :title="$emptyTitle" :message="$emptyMessage" />
            </section>
        @else
            <x-ui.empty-state :title="$emptyTitle" :message="$emptyMessage" />
        @endif
    </div>
@else
    <x-ui.card {{ $attributes->merge(['class' => 'flex flex-col justify-between min-w-0']) }} padding="p-4 sm:p-5">
        <div class="pb-3 border-b-2 border-slate-200 dark:border-slate-700">
            <{{ $headingTag }} class="text-base font-bold text-slate-900 dark:text-white">
                {{ $judul }}
            </{{ $headingTag }}>
            @if ($subjudul)
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                    {{ $subjudul }}
                </p>
            @endif
        </div>

        <div class="mt-4 min-w-0">
            <div
                x-data="grafikKehadiran"
                data-jenis="{{ $jenis }}"
                data-grafik="{{ json_encode($payloadGrafik, JSON_UNESCAPED_UNICODE) }}"
                class="relative w-full {{ $jenis === 'garis' ? 'h-56 sm:h-64' : ($jenis === 'donut' ? 'h-48 sm:h-52' : '') }} min-w-0"
                @if ($jenis === 'batang_horizontal') style="height: {{ $tinggiBatangPx }}px;" @endif
            >
                <canvas x-ref="canvas" role="img" aria-label="{{ $ariaLabel }}"></canvas>
            </div>

            @if ($jenis === 'garis')
                <div class="mt-4 pt-3 border-t-2 border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600 dark:text-slate-300">
                    <span class="inline-flex items-center gap-2 font-medium text-slate-800 dark:text-slate-100">
                        <span aria-hidden="true" class="w-4 h-0.5 rounded-full bg-slate-700 dark:bg-slate-200 shrink-0"></span>
                        <span>Persentase kehadiran bulanan</span>
                    </span>
                    <span class="tabular-nums">
                        {{ count($tren) }} bulan tercatat
                    </span>
                </div>

                <table class="sr-only">
                    <caption>{{ $judul }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">Bulan</th>
                            <th scope="col">Persentase Kehadiran</th>
                            <th scope="col">Jumlah Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tren as $baris)
                            <tr>
                                <td>{{ $baris['label'] }}</td>
                                <td>{{ $formatPersen($baris['persen']) }}</td>
                                <td>{{ number_format((int) $baris['jumlah_catatan'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif ($jenis === 'batang_horizontal')
                <ul class="mt-4 pt-3 border-t-2 border-slate-200 dark:border-slate-700 space-y-2 text-xs">
                    @foreach ($perKelasMapel as $baris)
                        @php
                            $isPerhatian = (bool) ($baris['di_bawah_batas'] ?? false);
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-2 min-w-0">
                            <span class="inline-flex items-center gap-2 min-w-0 text-slate-800 dark:text-slate-100 font-medium">
                                <span aria-hidden="true" class="w-3 h-3 rounded-full shrink-0 {{ $isPerhatian ? 'bg-red-600 dark:bg-red-400' : 'bg-slate-700 dark:bg-slate-200' }}"></span>
                                <span class="break-words">{{ $baris['kelas'] }} - {{ $baris['mapel'] }}</span>
                            </span>
                            <span class="inline-flex items-center gap-2 tabular-nums text-slate-600 dark:text-slate-300 font-semibold shrink-0">
                                <span>{{ $formatPersen($baris['persen']) }} ({{ number_format((int) $baris['total_catatan'], 0, ',', '.') }} catatan)</span>
                                @if ($isPerhatian)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-900 border border-red-400 dark:bg-red-500/20 dark:text-red-300 dark:border-red-500/50 whitespace-nowrap">
                                        Perlu perhatian
                                    </span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>

                <table class="sr-only">
                    <caption>{{ $judul }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">Kelas</th>
                            <th scope="col">Mata Pelajaran</th>
                            <th scope="col">Persentase Kehadiran</th>
                            <th scope="col">Jumlah Catatan</th>
                            <th scope="col">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($perKelasMapel as $baris)
                            <tr>
                                <td>{{ $baris['kelas'] }}</td>
                                <td>{{ $baris['mapel'] }}</td>
                                <td>{{ $formatPersen($baris['persen']) }}</td>
                                <td>{{ number_format((int) $baris['total_catatan'], 0, ',', '.') }}</td>
                                <td>{{ ! empty($baris['di_bawah_batas']) ? 'Perlu perhatian' : 'Memenuhi target' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <ul class="mt-4 pt-3 border-t-2 border-slate-200 dark:border-slate-700 grid grid-cols-1 min-[420px]:grid-cols-2 lg:grid-cols-1 gap-x-4 gap-y-2 text-xs">
                    @foreach ($daftarStatus as $item)
                        <li class="flex items-center justify-between gap-2 min-w-0">
                            <span class="inline-flex items-center gap-2 min-w-0 text-slate-800 dark:text-slate-100 font-medium">
                                <span aria-hidden="true" class="w-3 h-3 rounded-full shrink-0 {{ $item['swatch'] }}"></span>
                                <span class="truncate">{{ $item['label'] }}</span>
                            </span>
                            <span class="tabular-nums text-slate-600 dark:text-slate-300 font-semibold whitespace-nowrap">
                                {{ number_format($item['jumlah'], 0, ',', '.') }} ({{ $formatPersen($item['persen']) }})
                            </span>
                        </li>
                    @endforeach
                </ul>

                <table class="sr-only">
                    <caption>{{ $judul }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">Status</th>
                            <th scope="col">Jumlah Catatan</th>
                            <th scope="col">Persentase</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daftarStatus as $item)
                            <tr>
                                <td>{{ $item['label'] }}</td>
                                <td>{{ number_format($item['jumlah'], 0, ',', '.') }}</td>
                                <td>{{ $formatPersen($item['persen']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </x-ui.card>
@endif
