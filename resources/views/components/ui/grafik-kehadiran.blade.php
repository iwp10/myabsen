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

    if ($jenis === 'garis' && count($tren) === 0) {
        $isKosong = true;
    }

    if ($jenis === 'donut' && (int) ($komposisi['total'] ?? 0) <= 0) {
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

    $payloadGrafik = $jenis === 'garis'
        ? ['tren' => $tren]
        : ['komposisi' => $komposisi];

    $ariaLabel = $jenis === 'garis'
        ? 'Grafik garis ' . $judul . ($subjudul ? ', ' . $subjudul : '')
        : 'Grafik donut ' . $judul . ($subjudul ? ', ' . $subjudul : '');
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
                class="relative w-full {{ $jenis === 'garis' ? 'h-56 sm:h-64' : 'h-48 sm:h-52' }} min-w-0"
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
