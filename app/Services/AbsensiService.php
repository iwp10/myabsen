<?php

namespace App\Services;

use App\Enums\StatusKehadiran;
use App\Models\DetailAbsensi;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\Mapel;
use App\Models\SesiAbsensi;
use App\Models\Siswa;
use App\Models\User;
use App\Support\Ui;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AbsensiService
{
    protected PeriodeService $periodeService;

    public function __construct(?PeriodeService $periodeService = null)
    {
        $this->periodeService = $periodeService ?? app(PeriodeService::class);
    }

    /**
     * Mendapatkan periode akademik aktif (tahun ajaran dan semester).
     */
    public function getActivePeriode(): array
    {
        return $this->periodeService->getActivePeriode();
    }

    /**
     * Mendapatkan daftar jadwal untuk guru pada hari tertentu.
     */
    public function getJadwalHariIni(int $userId, Carbon $tanggal)
    {
        $guru = Guru::where('user_id', $userId)->first();
        if (! $guru) {
            return collect();
        }

        $hari = $this->getHariIndonesia($tanggal->dayOfWeek);
        if (! $hari) {
            return collect(); // Minggu atau tidak valid
        }

        $activePeriode = $this->getActivePeriode();

        return Jadwal::with([
            'kelas',
            'mapel',
            'sesiAbsensi' => function ($q) use ($tanggal) {
                $q->where('tanggal', $tanggal->toDateString())->with('detailAbsensi');
            },
        ])
            ->where('guru_id', $guru->id)
            ->where('hari', $hari)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->orderBy('jam_mulai')
            ->get()
            ->map(function ($jadwal) {
                $jadwal->sesi_hari_ini = $jadwal->sesiAbsensi->first();

                return $jadwal;
            });
    }

    /**
     * Menyimpan data absensi.
     */
    public function simpanAbsensi(Jadwal $jadwal, string $tanggal, array $dataDetail, ?string $catatan, int $userId)
    {
        return DB::transaction(function () use ($jadwal, $tanggal, $dataDetail, $catatan, $userId) {
            $sesi = SesiAbsensi::lockForUpdate()->firstOrCreate(
                ['jadwal_id' => $jadwal->id, 'tanggal' => $tanggal],
                ['diabsen_oleh' => $userId]
            );

            // Jika sesi sudah ada (bukan baru dibuat), update catatan dan diubah_oleh
            if (! $sesi->wasRecentlyCreated) {
                $sesi->catatan = $catatan;
                $sesi->diubah_oleh = $userId;
                $sesi->save();
            } else {
                // Update catatan untuk sesi baru
                $sesi->catatan = $catatan;
                $sesi->save();
            }

            // Ambil semua siswa di kelas tersebut
            $siswaList = $jadwal->kelas->siswa()->get();

            $detailRecords = [];
            $now = Carbon::now('Asia/Jakarta');

            foreach ($siswaList as $siswa) {
                $status = $dataDetail[$siswa->id]['status'] ?? StatusKehadiran::HADIR->value;
                $keterangan = $dataDetail[$siswa->id]['keterangan'] ?? null;

                $detailRecords[] = [
                    'sesi_absensi_id' => $sesi->id,
                    'siswa_id' => $siswa->id,
                    'status' => $status,
                    'keterangan' => $keterangan,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            // Lakukan upsert detail absensi
            DetailAbsensi::upsert(
                $detailRecords,
                ['sesi_absensi_id', 'siswa_id'], // unique columns
                ['status', 'keterangan', 'updated_at'] // columns to update
            );

            return $sesi;
        });
    }

    /**
     * Menyiapkan data form absensi untuk jadwal dan tanggal tertentu.
     */
    public function getFormAbsensiData(Jadwal $jadwal, Carbon $tanggal): array
    {
        $jadwal->load([
            'kelas.siswa' => function ($query) {
                $query->join('users', 'siswa.user_id', '=', 'users.id')
                    ->select('siswa.*')
                    ->orderBy('users.name');
            },
            'kelas.siswa.user',
            'mapel',
        ]);

        $sesi = SesiAbsensi::with('detailAbsensi')
            ->where('jadwal_id', $jadwal->id)
            ->where('tanggal', $tanggal->toDateString())
            ->first();

        $detailExisting = [];
        if ($sesi) {
            foreach ($sesi->detailAbsensi as $detail) {
                $detailExisting[$detail->siswa_id] = [
                    'status' => $detail->status->value,
                    'keterangan' => $detail->keterangan,
                ];
            }
        }

        return [
            'sesi' => $sesi,
            'detailExisting' => $detailExisting,
        ];
    }

    /**
     * Mendapatkan statistik ringkas mengajar untuk guru beserta daftar kelas dan mata pelajaran.
     */
    public function getStatistikGuru(int $guruId): array
    {
        $activePeriode = $this->getActivePeriode();
        $jadwals = Jadwal::with(['kelas.jurusan', 'mapel'])
            ->where('guru_id', $guruId)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->get();

        $daftarKelas = $jadwals->groupBy('kelas_id')->map(function ($items) {
            $first = $items->first();
            $kelas = $first->kelas;

            return [
                'id' => $first->kelas_id,
                'nama' => $kelas ? $kelas->nama : '-',
                'jurusan' => $kelas && $kelas->jurusan ? $kelas->jurusan->nama : '-',
                'jumlah_jadwal' => $items->count(),
            ];
        })->values()->sortBy('nama')->values();

        $daftarMapel = $jadwals->groupBy('mapel_id')->map(function ($items) {
            $first = $items->first();
            $mapel = $first->mapel;

            return [
                'id' => $first->mapel_id,
                'nama' => $mapel ? $mapel->nama : '-',
                'kode' => $mapel ? $mapel->kode : '-',
                'jumlah_jadwal' => $items->count(),
                'jumlah_kelas' => $items->pluck('kelas_id')->unique()->count(),
            ];
        })->values()->sortBy('nama')->values();

        return [
            'total_kelas' => $daftarKelas->count(),
            'total_mapel' => $daftarMapel->count(),
            'total_jadwal' => $jadwals->count(),
            'daftar_kelas' => $daftarKelas,
            'daftar_mapel' => $daftarMapel,
            'active_periode' => $activePeriode,
        ];
    }

    /**
     * Mendapatkan daftar status kehadiran siswa hari ini per jadwal pelajaran.
     */
    public function getStatusHariIniSiswa(Siswa $siswa, Carbon $tanggal): Collection
    {
        $hari = self::getHariServer($tanggal);
        if (! $hari) {
            return collect();
        }

        $tanggalStr = $tanggal->toDateString();
        $activePeriode = $this->getActivePeriode();

        $jadwals = Jadwal::with([
            'mapel',
            'guru.user',
            'sesiAbsensi' => function ($q) use ($tanggalStr, $siswa) {
                $q->where('tanggal', $tanggalStr)
                    ->with(['detailAbsensi' => function ($dq) use ($siswa) {
                        $dq->where('siswa_id', $siswa->id);
                    }]);
            },
        ])
            ->where('kelas_id', $siswa->kelas_id)
            ->where('hari', $hari)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->orderBy('jam_mulai')
            ->get();

        return $jadwals->map(function ($jadwal) {
            $sesi = $jadwal->sesiAbsensi->first();
            $detail = $sesi?->detailAbsensi?->first();
            $status = $detail ? $detail->status : null;

            return [
                'jadwal' => $jadwal,
                'status_label' => $status ? $status->label() : 'Belum diabsen',
                'status_value' => $status ? $status->value : null,
            ];
        });
    }

    /**
     * Mendapatkan rekap persentase kehadiran siswa per mata pelajaran,
     * dapat difilter berdasarkan tahun ajaran dan semester.
     */
    public function getRekapPerMapelSiswa(int $siswaId, ?string $tahunAjaran = null, ?string $semester = null): Collection
    {
        $guruMap = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->join('guru', 'jadwal.guru_id', '=', 'guru.id')
            ->join('users', 'guru.user_id', '=', 'users.id')
            ->where('detail_absensi.siswa_id', $siswaId)
            ->when($tahunAjaran, function ($q) use ($tahunAjaran, $semester) {
                $q->where('jadwal.tahun_ajaran', $tahunAjaran);
                if ($semester) {
                    $q->where('jadwal.semester', $semester);
                }
            })
            ->select('jadwal.mapel_id', 'users.name')
            ->distinct()
            ->get()
            ->groupBy('mapel_id')
            ->map(function ($rows) {
                return $rows->pluck('name')->unique()->implode(', ');
            });

        return DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->join('mapel', 'jadwal.mapel_id', '=', 'mapel.id')
            ->where('detail_absensi.siswa_id', $siswaId)
            ->when($tahunAjaran, function ($q) use ($tahunAjaran, $semester) {
                $q->where('jadwal.tahun_ajaran', $tahunAjaran);
                if ($semester) {
                    $q->where('jadwal.semester', $semester);
                }
            })
            ->select(
                'mapel.id',
                'mapel.nama as mapel',
                DB::raw('COUNT(detail_absensi.id) as total_sesi'),
                DB::raw("SUM(CASE WHEN detail_absensi.status = 'hadir' THEN 1 ELSE 0 END) as total_hadir"),
                DB::raw("SUM(CASE WHEN detail_absensi.status = 'izin' THEN 1 ELSE 0 END) as total_izin"),
                DB::raw("SUM(CASE WHEN detail_absensi.status = 'sakit' THEN 1 ELSE 0 END) as total_sakit"),
                DB::raw("SUM(CASE WHEN detail_absensi.status = 'alpa' THEN 1 ELSE 0 END) as total_alpa")
            )
            ->groupBy('mapel.id', 'mapel.nama')
            ->get()
            ->map(function ($item) use ($guruMap) {
                $item->persentase = $this->hitungPersentaseKehadiran(
                    (int) $item->total_hadir,
                    (int) $item->total_izin,
                    (int) $item->total_sakit,
                    (int) $item->total_sesi
                );
                $item->guru = $guruMap->get($item->id, '-');

                return $item;
            });
    }

    /**
     * Mendapatkan detail riwayat pertemuan untuk satu mata pelajaran dan periode tertentu bagi siswa.
     * Mengembalikan null jika siswa tidak memiliki catatan absensi untuk mapel tersebut pada periode terpilih.
     *
     * @return array{mapel: Mapel, guru: string, pertemuanList: Collection, ringkasan: array{total_hadir: int, total_izin: int, total_sakit: int, total_alpa: int, total_sesi: int, persentase: float}, daftarPeriodeMapel: array<int, array{tahun_ajaran: string, semester: string, value: string, label: string, is_aktif: bool}>}|null
     */
    public function getDetailRiwayatMapelSiswa(int $siswaId, int $mapelId, string $tahunAjaran, string $semester): ?array
    {
        $mapel = Mapel::find($mapelId);
        if (! $mapel) {
            return null;
        }

        // Ambil semua detail absensi siswa untuk mapel dan periode ini
        $details = DetailAbsensi::with([
            'sesiAbsensi.jadwal.guru.user',
            'sesiAbsensi.jadwal.kelas',
        ])
            ->where('siswa_id', $siswaId)
            ->whereHas('sesiAbsensi.jadwal', function ($q) use ($mapelId, $tahunAjaran, $semester) {
                $q->where('mapel_id', $mapelId)
                    ->where('tahun_ajaran', $tahunAjaran)
                    ->where('semester', $semester);
            })
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->orderBy('sesi_absensi.tanggal', 'asc')
            ->orderBy('jadwal.jam_mulai', 'asc')
            ->select('detail_absensi.*')
            ->get();

        if ($details->isEmpty()) {
            return null;
        }

        $totalHadir = 0;
        $totalIzin = 0;
        $totalSakit = 0;
        $totalAlpa = 0;

        foreach ($details as $d) {
            $statusVal = $d->status instanceof StatusKehadiran ? $d->status->value : (string) $d->status;
            if ($statusVal === 'hadir') {
                $totalHadir++;
            } elseif ($statusVal === 'izin') {
                $totalIzin++;
            } elseif ($statusVal === 'sakit') {
                $totalSakit++;
            } elseif ($statusVal === 'alpa') {
                $totalAlpa++;
            }
        }

        $totalSesi = $details->count();
        $persentase = $this->hitungPersentaseKehadiran($totalHadir, $totalIzin, $totalSakit, $totalSesi);

        // Guru pengampu unik
        $daftarGuru = $details->map(function ($d) {
            return $d->sesiAbsensi?->jadwal?->guru?->user?->name;
        })->filter()->unique()->values();

        $namaGuru = $daftarGuru->isNotEmpty() ? $daftarGuru->implode(', ') : '-';

        // Daftar periode di mana siswa memiliki catatan untuk mapel ini
        $activePeriode = $this->getActivePeriode();
        $periodeRows = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->where('detail_absensi.siswa_id', $siswaId)
            ->where('jadwal.mapel_id', $mapelId)
            ->select('jadwal.tahun_ajaran', 'jadwal.semester')
            ->distinct()
            ->get();

        $pairs = [];
        foreach ($periodeRows as $p) {
            if ($p->tahun_ajaran && $p->semester) {
                $pairs[$p->tahun_ajaran.'|'.$p->semester] = [
                    'tahun_ajaran' => $p->tahun_ajaran,
                    'semester' => $p->semester,
                ];
            }
        }

        // Format dan urutkan
        uasort($pairs, function ($a, $b) {
            if ($a['tahun_ajaran'] === $b['tahun_ajaran']) {
                return $b['semester'] <=> $a['semester'];
            }

            return strcmp($b['tahun_ajaran'], $a['tahun_ajaran']);
        });

        $daftarPeriodeMapel = [];
        foreach ($pairs as $p) {
            $isAktif = ($p['tahun_ajaran'] === ($activePeriode['tahun_ajaran'] ?? '') && $p['semester'] === ($activePeriode['semester'] ?? ''));
            $daftarPeriodeMapel[] = [
                'tahun_ajaran' => $p['tahun_ajaran'],
                'semester' => $p['semester'],
                'value' => $p['tahun_ajaran'].'|'.$p['semester'],
                'label' => $p['tahun_ajaran'].' - '.$p['semester'].($isAktif ? ' (aktif)' : ''),
                'is_aktif' => $isAktif,
            ];
        }

        return [
            'mapel' => $mapel,
            'guru' => $namaGuru,
            'pertemuanList' => $details,
            'ringkasan' => [
                'total_hadir' => $totalHadir,
                'total_izin' => $totalIzin,
                'total_sakit' => $totalSakit,
                'total_alpa' => $totalAlpa,
                'total_sesi' => $totalSesi,
                'persentase' => $persentase,
            ],
            'daftarPeriodeMapel' => $daftarPeriodeMapel,
        ];
    }

    /**
     * Konversi dayOfWeek dari Carbon (0 = Minggu, 1 = Senin) ke enum hari.
     */
    public static function getHariServer(?Carbon $date = null): ?string
    {
        $date = $date ?? Carbon::now('Asia/Jakarta');

        $hari = [
            1 => 'senin',
            2 => 'selasa',
            3 => 'rabu',
            4 => 'kamis',
            5 => 'jumat',
            6 => 'sabtu',
        ];

        return $hari[$date->dayOfWeek] ?? null;
    }

    public function getHariIndonesia(int $dayOfWeek): ?string
    {
        $hari = [
            1 => 'senin',
            2 => 'selasa',
            3 => 'rabu',
            4 => 'kamis',
            5 => 'jumat',
            6 => 'sabtu',
        ];

        return $hari[$dayOfWeek] ?? null;
    }

    /**
     * Memeriksa apakah tanggal berada di masa depan (Asia/Jakarta).
     */
    public function isTanggalMasaDepan(Carbon|string $tanggal): bool
    {
        $date = $tanggal instanceof Carbon
            ? $tanggal->copy()->setTimezone('Asia/Jakarta')->startOfDay()
            : Carbon::parse($tanggal, 'Asia/Jakarta')->startOfDay();

        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        return $date->greaterThan($today);
    }

    /**
     * Memeriksa apakah tanggal berada dalam batas koreksi (default 7 hari terakhir: hari ini dan 6 hari sebelumnya).
     */
    public function isTanggalDalamBatasKoreksi(Carbon|string $tanggal): bool
    {
        $date = $tanggal instanceof Carbon
            ? $tanggal->copy()->setTimezone('Asia/Jakarta')->startOfDay()
            : Carbon::parse($tanggal, 'Asia/Jakarta')->startOfDay();

        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        if ($date->greaterThan($today)) {
            return false;
        }

        $batasHari = (int) config('absensi.batas_koreksi_hari', 7);
        $batasTanggal = $today->copy()->subDays($batasHari - 1);

        return $date->greaterThanOrEqualTo($batasTanggal);
    }

    /**
     * Memeriksa apakah hari pada tanggal cocok dengan hari jadwal.
     */
    public function isHariCocokDenganJadwal(Jadwal $jadwal, Carbon|string $tanggal): bool
    {
        $date = $tanggal instanceof Carbon
            ? $tanggal->copy()->setTimezone('Asia/Jakarta')
            : Carbon::parse($tanggal, 'Asia/Jakarta');

        $hariTanggal = self::getHariServer($date);

        return $jadwal->hari === $hariTanggal;
    }

    /**
     * Memeriksa apakah tanggal berada dalam batas koreksi untuk role tertentu.
     * Admin: boleh tanggal lampau kapan saja (tidak boleh masa depan).
     * Guru: harus dalam batas 7 hari terakhir (hari ini dan 6 hari sebelumnya, tidak boleh masa depan).
     */
    public function isTanggalDalamBatasKoreksiRole(User|string $userOrRole, Carbon|string $tanggal): bool
    {
        $role = $userOrRole instanceof User ? $userOrRole->role : $userOrRole;

        if ($this->isTanggalMasaDepan($tanggal)) {
            return false;
        }

        if ($role === 'admin') {
            return true;
        }

        if ($role === 'guru') {
            return $this->isTanggalDalamBatasKoreksi($tanggal);
        }

        return false;
    }

    /**
     * Mendapatkan tanggal terakhir dalam jendela 7 hari yang cocok dengan hari sebuah jadwal.
     */
    public function getTanggalTerakhirJadwal(Jadwal $jadwal, ?Carbon $referensi = null): ?string
    {
        $today = $referensi
            ? ($referensi instanceof Carbon ? $referensi->copy()->setTimezone('Asia/Jakarta')->startOfDay() : Carbon::parse($referensi, 'Asia/Jakarta')->startOfDay())
            : Carbon::now('Asia/Jakarta')->startOfDay();

        $batasHari = (int) config('absensi.batas_koreksi_hari', 7);

        for ($i = 0; $i < $batasHari; $i++) {
            $checkDate = $today->copy()->subDays($i);
            if ($this->isHariCocokDenganJadwal($jadwal, $checkDate)) {
                return $checkDate->toDateString();
            }
        }

        return null;
    }

    /**
     * Mendapatkan daftar tanggal yang valid untuk koreksi jadwal (dalam batas koreksi dan cocok harinya).
     *
     * @return array<string>
     */
    public function getTanggalBolehDikoreksi(Jadwal $jadwal): array
    {
        $tanggal = $this->getTanggalTerakhirJadwal($jadwal);

        return $tanggal ? [$tanggal] : [];
    }

    /**
     * Mendapatkan jadwal mingguan guru beserta tanggal target dalam jendela 7 hari dan status absensinya.
     */
    public function getJadwalMingguanGuru(
        int $userId,
        ?string $filterHari = null,
        ?int $filterKelasId = null,
        ?int $filterMapelId = null
    ): Collection {
        $guru = Guru::where('user_id', $userId)->first();
        if (! $guru) {
            return collect();
        }

        $activePeriode = $this->getActivePeriode();

        $jadwals = Jadwal::with(['kelas.jurusan', 'mapel'])
            ->where('guru_id', $guru->id)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->when($filterHari && in_array(strtolower($filterHari), ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu']), function ($q) use ($filterHari) {
                $q->where('hari', strtolower($filterHari));
            })
            ->when($filterKelasId, function ($q) use ($filterKelasId) {
                $q->where('kelas_id', $filterKelasId);
            })
            ->when($filterMapelId, function ($q) use ($filterMapelId) {
                $q->where('mapel_id', $filterMapelId);
            })
            ->orderByRaw("CASE hari 
                WHEN 'senin' THEN 1 
                WHEN 'selasa' THEN 2 
                WHEN 'rabu' THEN 3 
                WHEN 'kamis' THEN 4 
                WHEN 'jumat' THEN 5 
                WHEN 'sabtu' THEN 6 
                ELSE 7 END")
            ->orderBy('jam_mulai', 'asc')
            ->get();

        if ($jadwals->isEmpty()) {
            return collect();
        }

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $todayStr = $today->toDateString();

        // Cari tanggal target untuk setiap jadwal
        $targetDates = [];
        foreach ($jadwals as $jadwal) {
            $tgl = $this->getTanggalTerakhirJadwal($jadwal, $today);
            $jadwal->target_tanggal = $tgl;
            if ($tgl) {
                $targetDates[$tgl] = true;
            }
        }

        // Eager load SesiAbsensi untuk pasangan jadwal dan tanggal target
        $sesiList = SesiAbsensi::whereIn('jadwal_id', $jadwals->pluck('id'))
            ->whereIn('tanggal', array_keys($targetDates))
            ->get()
            ->keyBy(fn ($item) => $item->jadwal_id.'_'.$item->tanggal);

        foreach ($jadwals as $jadwal) {
            $tgl = $jadwal->target_tanggal;
            $sesi = $tgl ? ($sesiList[$jadwal->id.'_'.$tgl] ?? null) : null;
            $jadwal->sesi_terakhir = $sesi;

            $isHariIni = ($tgl === $todayStr);
            $jadwal->is_hari_ini = $isHariIni;

            if ($sesi) {
                $jadwal->status_absensi = 'Sudah diabsen';
            } elseif ($isHariIni) {
                $jadwal->status_absensi = 'Hari ini';
            } else {
                $jadwal->status_absensi = 'Belum diabsen';
            }
        }

        return $jadwals;
    }

    /**
     * Mendapatkan daftar jadwal guru dalam jendela 7 hari terakhir (hari ini sampai H-6)
     * berurutan dari yang terbaru ke terlama, beserta status absensi masing-masing jadwal.
     *
     * @return array<int, array{
     *     date: Carbon,
     *     tanggal: string,
     *     hari: ?string,
     *     hari_label: string,
     *     tanggal_label: string,
     *     is_hari_ini: bool,
     *     jadwals: Collection
     * }>
     */
    public function getJadwalKoreksiTujuhHariGuru(int $userId): array
    {
        $guru = Guru::where('user_id', $userId)->first();
        if (! $guru) {
            return [];
        }

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $batasHari = (int) config('absensi.batas_koreksi_hari', 7);

        $activePeriode = $this->getActivePeriode();

        // Ambil semua jadwal milik guru tersebut
        $semuaJadwal = Jadwal::with(['kelas.jurusan', 'mapel'])
            ->where('guru_id', $guru->id)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->orderBy('jam_mulai')
            ->get();

        // Siapkan rentang 7 hari terakhir (hari ini mundur sampai H-6)
        $daftarHari = [];
        $daftarTanggalStr = [];
        for ($i = 0; $i < $batasHari; $i++) {
            $date = $today->copy()->subDays($i);
            $tanggalStr = $date->toDateString();
            $daftarTanggalStr[] = $tanggalStr;
            $hariServer = self::getHariServer($date);

            $daftarHari[] = [
                'date' => $date,
                'tanggal' => $tanggalStr,
                'hari' => $hariServer,
                'hari_label' => $hariServer ? ucfirst($hariServer) : $date->locale('id')->isoFormat('dddd'),
                'tanggal_label' => $date->locale('id')->isoFormat('dddd, D MMMM YYYY'),
                'is_hari_ini' => ($i === 0),
            ];
        }

        // Ambil sesi absensi untuk semua jadwal guru pada 7 tanggal tersebut sekaligus (mencegah N+1)
        $sesiList = SesiAbsensi::whereIn('jadwal_id', $semuaJadwal->pluck('id'))
            ->whereIn('tanggal', $daftarTanggalStr)
            ->get()
            ->keyBy(fn ($item) => $item->jadwal_id.'_'.$item->tanggal);

        // Pasangkan jadwal yang sesuai ke tiap tanggal
        foreach ($daftarHari as &$hariItem) {
            $hari = $hariItem['hari'];
            $tgl = $hariItem['tanggal'];
            $isHariIni = $hariItem['is_hari_ini'];

            if (! $hari) {
                $hariItem['jadwals'] = collect();

                continue;
            }

            $jadwalHariIni = $semuaJadwal->where('hari', $hari)->map(function ($j) use ($sesiList, $tgl, $isHariIni) {
                $item = clone $j;
                $sesi = $sesiList[$item->id.'_'.$tgl] ?? null;
                $item->sesi_absensi = $sesi;
                $item->status_absensi = $sesi ? 'Sudah diabsen' : 'Belum diabsen';
                $item->tanggal_target = $tgl;
                $item->is_hari_ini = $isHariIni;

                return $item;
            })->values();

            $hariItem['jadwals'] = $jadwalHariIni;
        }
        unset($hariItem);

        return $daftarHari;
    }

    /**
     * Mendapatkan daftar jadwal untuk fitur Koreksi Absensi Admin pada tanggal dan kelas tertentu.
     */
    public function getJadwalKoreksiAdmin(string $tanggal, ?int $kelasId = null): Collection
    {
        $tanggalObj = Carbon::parse($tanggal, 'Asia/Jakarta');
        $hari = self::getHariServer($tanggalObj);
        if (! $hari) {
            return collect();
        }

        $activePeriode = $this->getActivePeriode();

        $query = Jadwal::with([
            'kelas.jurusan',
            'mapel',
            'guru.user',
            'sesiAbsensi' => function ($q) use ($tanggal) {
                $q->where('tanggal', $tanggal)->with('detailAbsensi');
            },
        ])
            ->where('hari', $hari)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->orderBy('jam_mulai');

        if ($kelasId) {
            $query->where('kelas_id', $kelasId);
        }

        return $query->get()->map(function ($jadwal) use ($tanggal) {
            $sesi = $jadwal->sesiAbsensi->first();
            $jadwal->sesi_koreksi = $sesi;
            $jadwal->status_absensi = $sesi ? 'Sudah diabsen' : 'Belum diabsen';
            $jadwal->tanggal_koreksi = $tanggal;

            return $jadwal;
        });
    }

    /**
     * Mendapatkan rekap laporan absensi berdasarkan filter.
     */
    public function getRekapLaporan(array $filters)
    {
        $query = DetailAbsensi::query()
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->join('siswa', 'detail_absensi.siswa_id', '=', 'siswa.id')
            ->join('users', 'siswa.user_id', '=', 'users.id')
            ->join('kelas', 'jadwal.kelas_id', '=', 'kelas.id')
            ->join('mapel', 'jadwal.mapel_id', '=', 'mapel.id');

        if (! empty($filters['jurusan_id'])) {
            $query->where('kelas.jurusan_id', $filters['jurusan_id']);
        }
        if (! empty($filters['kelas_id'])) {
            $query->where('jadwal.kelas_id', $filters['kelas_id']);
        }
        if (! empty($filters['mapel_id'])) {
            $query->where('jadwal.mapel_id', $filters['mapel_id']);
        }
        if (! empty($filters['bulan'])) {
            // bulan is YYYY-MM
            $parts = explode('-', $filters['bulan']);
            if (count($parts) === 2) {
                $query->whereYear('sesi_absensi.tanggal', $parts[0])
                    ->whereMonth('sesi_absensi.tanggal', $parts[1]);
            }
        }
        if (! empty($filters['guru_id'])) {
            $query->where('jadwal.guru_id', $filters['guru_id']);
        }

        $activePeriode = $this->getActivePeriode();
        $tahunAjaran = $filters['tahun_ajaran'] ?? $activePeriode['tahun_ajaran'];
        $semester = $filters['semester'] ?? $activePeriode['semester'];

        if (! empty($tahunAjaran)) {
            $query->where('jadwal.tahun_ajaran', $tahunAjaran);
        }
        if (! empty($semester)) {
            $query->where('jadwal.semester', $semester);
        }

        $query->select(
            'siswa.id as siswa_id',
            'siswa.nis',
            'users.name as nama_siswa',
            'kelas.nama as nama_kelas',
            'mapel.nama as nama_mapel',
            DB::raw('(CASE WHEN siswa.deleted_at IS NOT NULL THEN 1 ELSE 0 END) as is_nonaktif'),
            DB::raw('SUM(CASE WHEN detail_absensi.status = "hadir" THEN 1 ELSE 0 END) as hadir'),
            DB::raw('SUM(CASE WHEN detail_absensi.status = "izin" THEN 1 ELSE 0 END) as izin'),
            DB::raw('SUM(CASE WHEN detail_absensi.status = "sakit" THEN 1 ELSE 0 END) as sakit'),
            DB::raw('SUM(CASE WHEN detail_absensi.status = "alpa" THEN 1 ELSE 0 END) as alpa'),
            DB::raw('COUNT(detail_absensi.id) as total_sesi')
        )
            ->groupBy('siswa.id', 'siswa.nis', 'users.name', 'kelas.nama', 'mapel.nama', 'siswa.deleted_at')
            ->orderBy('kelas.nama')
            ->orderBy('mapel.nama')
            ->orderBy('users.name');

        return $query->get();
    }

    /**
     * Mendapatkan daftar siswa untuk rekap/laporan absensi pada kelas dan cakupan sesi tertentu.
     * Mengembalikan seluruh siswa aktif di kelas tersebut ditambah siswa yang sudah di-soft-delete
     * yang memiliki riwayat absensi (detail_absensi) pada sesi-sesi cakupan tersebut.
     * Diurutkan berdasarkan nama siswa (alfabetis).
     *
     * @return Collection<int, Siswa>
     */
    public function getSiswaUntukLaporan(int $kelasId, array|Collection $sesiIds = []): Collection
    {
        return Siswa::untukLaporan($kelasId, $sesiIds)->get();
    }

    /**
     * Hitung persentase kehadiran siswa.
     * Rumus: ((Hadir + Izin + Sakit) / Total Pertemuan) * 100
     * Kategori Alpa adalah satu-satunya yang mengurangi persentase.
     */
    public function hitungPersentaseKehadiran(int $hadir, int $izin, int $sakit, int $totalSesi): float
    {
        if ($totalSesi <= 0) {
            return 0.0;
        }

        $positif = $hadir + $izin + $sakit;

        return round(($positif / $totalSesi) * 100, 2);
    }

    /**
     * Mendapatkan rincian breakdown data kehadiran siswa secara keseluruhan.
     */
    public function getRingkasanKehadiranSiswa(int $siswaId): array
    {
        $counts = DetailAbsensi::where('siswa_id', $siswaId)
            ->select(
                DB::raw("SUM(CASE WHEN status = 'hadir' THEN 1 ELSE 0 END) as total_hadir"),
                DB::raw("SUM(CASE WHEN status = 'izin' THEN 1 ELSE 0 END) as total_izin"),
                DB::raw("SUM(CASE WHEN status = 'sakit' THEN 1 ELSE 0 END) as total_sakit"),
                DB::raw("SUM(CASE WHEN status = 'alpa' THEN 1 ELSE 0 END) as total_alpa"),
                DB::raw('COUNT(id) as total_sesi')
            )
            ->first();

        $totalHadir = (int) ($counts->total_hadir ?? 0);
        $totalIzin = (int) ($counts->total_izin ?? 0);
        $totalSakit = (int) ($counts->total_sakit ?? 0);
        $totalAlpa = (int) ($counts->total_alpa ?? 0);
        $totalSesi = (int) ($counts->total_sesi ?? 0);

        $persentase = $this->hitungPersentaseKehadiran($totalHadir, $totalIzin, $totalSakit, $totalSesi);

        return [
            'total_hadir' => $totalHadir,
            'total_izin' => $totalIzin,
            'total_sakit' => $totalSakit,
            'total_alpa' => $totalAlpa,
            'total_sesi' => $totalSesi,
            'persentase' => $persentase,
        ];
    }

    /**
     * Mendapatkan daftar jadwal pelajaran kelas siswa pada periode aktif,
     * dikelompokkan per hari (Senin sampai Sabtu) urut jam mulai.
     *
     * @return array{
     *     jadwalsByHari: Collection<string, Collection<int, Jadwal>>,
     *     activePeriode: array{tahun_ajaran: ?string, semester: ?string},
     *     hariIni: ?string,
     *     filterHari: ?string,
     *     totalJadwal: int,
     *     siswa: ?Siswa,
     * }
     */
    public function getJadwalPelajaranSiswa(
        ?Siswa $siswa,
        ?string $filterHari = null,
        ?int $filterMapelId = null
    ): array {
        $activePeriode = $this->getActivePeriode();
        $hariServer = self::getHariServer(Carbon::now('Asia/Jakarta'));

        if (! $siswa || ! $siswa->kelas_id) {
            return [
                'jadwalsByHari' => collect(),
                'daftarMapel' => collect(),
                'activePeriode' => $activePeriode,
                'hariIni' => $hariServer,
                'filterHari' => $filterHari,
                'filterMapelId' => $filterMapelId,
                'activeMapel' => null,
                'totalJadwal' => 0,
                'siswa' => $siswa,
            ];
        }

        $baseQuery = Jadwal::with(['mapel', 'guru.user', 'kelas.jurusan'])
            ->where('kelas_id', $siswa->kelas_id)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->orderByRaw("CASE hari 
                WHEN 'senin' THEN 1 
                WHEN 'selasa' THEN 2 
                WHEN 'rabu' THEN 3 
                WHEN 'kamis' THEN 4 
                WHEN 'jumat' THEN 5 
                WHEN 'sabtu' THEN 6 
                ELSE 7 END")
            ->orderBy('jam_mulai', 'asc');

        $allClassJadwals = $baseQuery->get();

        // Daftar mapel untuk filter: disaring sesuai hari jika filterHari aktif agar relevan
        $jadwalHariTampil = $filterHari && in_array(strtolower($filterHari), ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu'])
            ? $allClassJadwals->where('hari', strtolower($filterHari))
            : $allClassJadwals;

        $daftarMapel = $jadwalHariTampil->pluck('mapel')->filter()->unique('id')->sortBy('nama')->values();

        if ($filterMapelId && ! $daftarMapel->contains('id', $filterMapelId)) {
            $selectedMapel = $allClassJadwals->pluck('mapel')->filter()->firstWhere('id', $filterMapelId);
            if ($selectedMapel) {
                $daftarMapel->push($selectedMapel);
            }
        }

        $jadwals = $allClassJadwals
            ->when($filterHari && in_array(strtolower($filterHari), ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu']), function ($col) use ($filterHari) {
                return $col->where('hari', strtolower($filterHari));
            })
            ->when($filterMapelId, function ($col) use ($filterMapelId) {
                return $col->where('mapel_id', $filterMapelId);
            });

        $activeMapel = $filterMapelId ? $allClassJadwals->pluck('mapel')->filter()->firstWhere('id', $filterMapelId) : null;

        return [
            'jadwalsByHari' => $jadwals->groupBy('hari'),
            'daftarMapel' => $daftarMapel,
            'activePeriode' => $activePeriode,
            'hariIni' => $hariServer,
            'filterHari' => $filterHari,
            'filterMapelId' => $filterMapelId,
            'activeMapel' => $activeMapel,
            'totalJadwal' => $jadwals->count(),
            'siswa' => $siswa,
        ];
    }

    /**
     * Mendapatkan daftar ringkasan mata pelajaran kelas siswa pada periode aktif.
     *
     * @return array{
     *     mapels: Collection<int, array{mapel: Mapel, guru_nama: string, jadwals: Collection<int, string>, total_sesi: int}>,
     *     activePeriode: array{tahun_ajaran: ?string, semester: ?string},
     *     siswa: ?Siswa,
     * }
     */
    public function getMataPelajaranSiswa(?Siswa $siswa): array
    {
        $activePeriode = $this->getActivePeriode();

        if (! $siswa || ! $siswa->kelas_id) {
            return [
                'mapels' => collect(),
                'activePeriode' => $activePeriode,
                'siswa' => $siswa,
            ];
        }

        $jadwals = Jadwal::with(['mapel', 'guru.user', 'kelas.jurusan'])
            ->where('kelas_id', $siswa->kelas_id)
            ->when($activePeriode['tahun_ajaran'], function ($q) use ($activePeriode) {
                $q->where('tahun_ajaran', $activePeriode['tahun_ajaran'])
                    ->where('semester', $activePeriode['semester']);
            })
            ->orderByRaw("CASE hari 
                WHEN 'senin' THEN 1 
                WHEN 'selasa' THEN 2 
                WHEN 'rabu' THEN 3 
                WHEN 'kamis' THEN 4 
                WHEN 'jumat' THEN 5 
                WHEN 'sabtu' THEN 6 
                ELSE 7 END")
            ->orderBy('jam_mulai', 'asc')
            ->get();

        $mapels = $jadwals->groupBy('mapel_id')->map(function ($items) {
            $first = $items->first();
            $mapel = $first->mapel;
            $gurus = $items->pluck('guru.user.name')->filter()->unique()->values()->join(', ');
            $jadwalRingkasan = $items->map(function ($j) {
                return ucfirst($j->hari).' '.substr($j->jam_mulai, 0, 5).' - '.substr($j->jam_selesai, 0, 5);
            })->values();

            return [
                'mapel' => $mapel,
                'guru_nama' => $gurus ?: '-',
                'jadwals' => $jadwalRingkasan,
                'total_sesi' => $items->count(),
            ];
        })->values()->sortBy(fn ($item) => $item['mapel']->nama ?? '')->values();

        return [
            'mapels' => $mapels,
            'activePeriode' => $activePeriode,
            'siswa' => $siswa,
        ];
    }

    /**
     * Mendapatkan ringkasan jadwal yang belum diabsen guru dalam jendela 7 hari terakhir.
     * Jadwal hari ini hanya dihitung jika jam mulai sudah lewat (Asia/Jakarta).
     *
     * @return array{
     *     total: int,
     *     items: Collection<int, object>,
     * }
     */
    public function getRingkasanJadwalBelumDiabsenGuru(int $userId): array
    {
        $daftarHari = $this->getJadwalKoreksiTujuhHariGuru($userId);
        $now = Carbon::now('Asia/Jakarta');
        $currentTimeStr = $now->format('H:i:s');

        $belumDiabsenList = collect();

        foreach ($daftarHari as $hariItem) {
            $isHariIni = $hariItem['is_hari_ini'];
            $tanggalStr = $hariItem['tanggal'];
            $tanggalLabel = $hariItem['tanggal_label'];

            foreach ($hariItem['jadwals'] as $jadwal) {
                if ($jadwal->status_absensi !== 'Belum diabsen') {
                    continue;
                }

                if ($isHariIni) {
                    $jamMulai = strlen($jadwal->jam_mulai) === 5 ? $jadwal->jam_mulai.':00' : $jadwal->jam_mulai;
                    if ($currentTimeStr < $jamMulai) {
                        continue;
                    }
                }

                $belumDiabsenList->push((object) [
                    'jadwal_id' => $jadwal->id,
                    'mapel_nama' => $jadwal->mapel->nama,
                    'kelas_nama' => $jadwal->kelas->nama,
                    'tanggal' => $tanggalStr,
                    'tanggal_label' => $tanggalLabel,
                    'jam_mulai' => substr($jadwal->jam_mulai, 0, 5),
                    'jam_selesai' => substr($jadwal->jam_selesai, 0, 5),
                    'hari' => $jadwal->hari,
                ]);
            }
        }

        return [
            'total' => $belumDiabsenList->count(),
            'items' => $belumDiabsenList->take(3),
        ];
    }

    /**
     * Mendapatkan data agregasi grafik kehadiran seluruh sekolah pada periode aktif (AB-15):
     * 1. Komposisi jumlah catatan detail_absensi per status (hadir, izin, sakit, alpa) beserta total dan persentase tiap status.
     * 2. Tren persentase kehadiran bulanan (memakai ulang rumus AB-07 via hitungPersentaseKehadiran),
     *    diurutkan kronologis dengan label bulan Indonesia (Ui::namaBulanIndo), tanpa memplot bulan kosong.
     *
     * Konsisten dengan laporan: catatan siswa nonaktif (soft delete) yang memiliki riwayat tetap dihitung.
     * Menggunakan satu query agregat untuk komposisi dan satu query agregat (tanggal + status) untuk tren
     * lalu digabungkan ke bulan di PHP agar bebas N+1 dan portabel lintas driver database.
     *
     * @return array{
     *     periode: array{tahun_ajaran: ?string, semester: ?string},
     *     komposisi: array{
     *         hadir: int,
     *         izin: int,
     *         sakit: int,
     *         alpa: int,
     *         total: int,
     *         persen: array{hadir: float, izin: float, sakit: float, alpa: float},
     *         persen_kehadiran: float,
     *     },
     *     tren: array<int, array{bulan: string, label: string, persen: float, jumlah_catatan: int}>,
     *     is_kosong: bool,
     * }
     */
    public function getDataGrafikKehadiranAdmin(?string $tahunAjaran = null, ?string $semester = null): array
    {
        if ($tahunAjaran === null || $semester === null) {
            $activePeriode = $this->getActivePeriode();
            $tahunAjaran ??= $activePeriode['tahun_ajaran'] ?? null;
            $semester ??= $activePeriode['semester'] ?? null;
        }

        $komposisiRows = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->when($tahunAjaran, fn ($q) => $q->where('jadwal.tahun_ajaran', $tahunAjaran))
            ->when($semester, fn ($q) => $q->where('jadwal.semester', $semester))
            ->select('detail_absensi.status', DB::raw('COUNT(detail_absensi.id) as jumlah'))
            ->groupBy('detail_absensi.status')
            ->get();

        $trenRows = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->when($tahunAjaran, fn ($q) => $q->where('jadwal.tahun_ajaran', $tahunAjaran))
            ->when($semester, fn ($q) => $q->where('jadwal.semester', $semester))
            ->select(
                'sesi_absensi.tanggal',
                'detail_absensi.status',
                DB::raw('COUNT(detail_absensi.id) as jumlah')
            )
            ->groupBy('sesi_absensi.tanggal', 'detail_absensi.status')
            ->orderBy('sesi_absensi.tanggal', 'asc')
            ->get();

        $komposisi = $this->bangunKomposisiGrafik($komposisiRows);
        $tren = $this->bangunTrenBulananGrafik($trenRows);

        return [
            'periode' => [
                'tahun_ajaran' => $tahunAjaran,
                'semester' => $semester,
            ],
            'komposisi' => $komposisi,
            'tren' => $tren,
            'is_kosong' => $komposisi['total'] === 0,
        ];
    }

    /**
     * Mendapatkan data agregasi grafik kehadiran untuk dashboard guru pada periode aktif (AB-16):
     * 1. Komposisi status pada jadwal milik guru tersebut pada periode aktif.
     * 2. Tren persentase kehadiran bulanan (AB-07, urut kronologis, bulan kosong tidak diplot).
     * 3. Daftar kehadiran per kombinasi Kelas-Mapel urut dari persentase terendah dengan penanda di_bawah_batas.
     *
     * Konsisten dengan riwayat guru: catatan siswa nonaktif (soft delete) yang punya riwayat tetap dihitung.
     * Jika $guruId null, mengembalikan struktur kosong (is_kosong = true).
     *
     * @return array{
     *     periode: array{tahun_ajaran: ?string, semester: ?string},
     *     komposisi: array{
     *         hadir: int,
     *         izin: int,
     *         sakit: int,
     *         alpa: int,
     *         total: int,
     *         persen: array{hadir: float, izin: float, sakit: float, alpa: float},
     *         persen_kehadiran: float,
     *     },
     *     tren: array<int, array{bulan: string, label: string, persen: float, jumlah_catatan: int}>,
     *     per_kelas_mapel: array<int, array{kelas: string, mapel: string, persen: float, total_catatan: int, di_bawah_batas: bool}>,
     *     is_kosong: bool,
     * }
     */
    public function getDataGrafikKehadiranGuru(?int $guruId, ?string $tahunAjaran = null, ?string $semester = null): array
    {
        if ($tahunAjaran === null || $semester === null) {
            $activePeriode = $this->getActivePeriode();
            $tahunAjaran ??= $activePeriode['tahun_ajaran'] ?? null;
            $semester ??= $activePeriode['semester'] ?? null;
        }

        if ($guruId === null) {
            return [
                'periode' => [
                    'tahun_ajaran' => $tahunAjaran,
                    'semester' => $semester,
                ],
                'komposisi' => $this->bangunKomposisiGrafik([]),
                'tren' => [],
                'per_kelas_mapel' => [],
                'is_kosong' => true,
            ];
        }

        // Query 1: komposisi status periode aktif milik guru
        $komposisiRows = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->where('jadwal.guru_id', $guruId)
            ->when($tahunAjaran, fn ($q) => $q->where('jadwal.tahun_ajaran', $tahunAjaran))
            ->when($semester, fn ($q) => $q->where('jadwal.semester', $semester))
            ->select('detail_absensi.status', DB::raw('COUNT(detail_absensi.id) as jumlah'))
            ->groupBy('detail_absensi.status')
            ->get();

        // Query 2: tren per tanggal + status di SQL, digabung ke bulan di PHP
        $trenRows = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->where('jadwal.guru_id', $guruId)
            ->when($tahunAjaran, fn ($q) => $q->where('jadwal.tahun_ajaran', $tahunAjaran))
            ->when($semester, fn ($q) => $q->where('jadwal.semester', $semester))
            ->select(
                'sesi_absensi.tanggal',
                'detail_absensi.status',
                DB::raw('COUNT(detail_absensi.id) as jumlah')
            )
            ->groupBy('sesi_absensi.tanggal', 'detail_absensi.status')
            ->orderBy('sesi_absensi.tanggal', 'asc')
            ->get();

        // Query 3: kehadiran per kombinasi Kelas-Mapel periode aktif milik guru
        $kelasMapelRows = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->join('jadwal', 'sesi_absensi.jadwal_id', '=', 'jadwal.id')
            ->join('kelas', 'jadwal.kelas_id', '=', 'kelas.id')
            ->join('mapel', 'jadwal.mapel_id', '=', 'mapel.id')
            ->where('jadwal.guru_id', $guruId)
            ->when($tahunAjaran, fn ($q) => $q->where('jadwal.tahun_ajaran', $tahunAjaran))
            ->when($semester, fn ($q) => $q->where('jadwal.semester', $semester))
            ->select(
                'kelas.id as kelas_id',
                'kelas.nama as kelas',
                'mapel.id as mapel_id',
                'mapel.nama as mapel',
                'detail_absensi.status',
                DB::raw('COUNT(detail_absensi.id) as jumlah')
            )
            ->groupBy('kelas.id', 'kelas.nama', 'mapel.id', 'mapel.nama', 'detail_absensi.status')
            ->get();

        $hadirKey = StatusKehadiran::HADIR->value;
        $izinKey = StatusKehadiran::IZIN->value;
        $sakitKey = StatusKehadiran::SAKIT->value;
        $alpaKey = StatusKehadiran::ALPA->value;
        $validStatuses = [$hadirKey, $izinKey, $sakitKey, $alpaKey];

        $groupedKelasMapel = [];
        foreach ($kelasMapelRows as $row) {
            $status = (string) $row->status;
            if (! in_array($status, $validStatuses, true)) {
                continue;
            }

            $key = $row->kelas_id.'-'.$row->mapel_id;
            if (! isset($groupedKelasMapel[$key])) {
                $groupedKelasMapel[$key] = [
                    'kelas' => (string) $row->kelas,
                    'mapel' => (string) $row->mapel,
                    $hadirKey => 0,
                    $izinKey => 0,
                    $sakitKey => 0,
                    $alpaKey => 0,
                    'total' => 0,
                ];
            }

            $jumlah = (int) $row->jumlah;
            $groupedKelasMapel[$key][$status] += $jumlah;
            $groupedKelasMapel[$key]['total'] += $jumlah;
        }

        $batasRendah = (float) config('absensi.batas_kehadiran_rendah', 75);
        $perKelasMapel = [];
        foreach ($groupedKelasMapel as $item) {
            if ($item['total'] <= 0) {
                continue;
            }

            $persen = $this->hitungPersentaseKehadiran(
                $item[$hadirKey],
                $item[$izinKey],
                $item[$sakitKey],
                $item['total']
            );

            $perKelasMapel[] = [
                'kelas' => $item['kelas'],
                'mapel' => $item['mapel'],
                'persen' => $persen,
                'total_catatan' => $item['total'],
                'di_bawah_batas' => $persen < $batasRendah,
            ];
        }

        usort($perKelasMapel, static function (array $a, array $b): int {
            if ($a['persen'] !== $b['persen']) {
                return $a['persen'] <=> $b['persen'];
            }

            $cmpKelas = strcmp($a['kelas'], $b['kelas']);
            if ($cmpKelas !== 0) {
                return $cmpKelas;
            }

            return strcmp($a['mapel'], $b['mapel']);
        });

        $komposisi = $this->bangunKomposisiGrafik($komposisiRows);
        $tren = $this->bangunTrenBulananGrafik($trenRows);

        return [
            'periode' => [
                'tahun_ajaran' => $tahunAjaran,
                'semester' => $semester,
            ],
            'komposisi' => $komposisi,
            'tren' => $tren,
            'per_kelas_mapel' => $perKelasMapel,
            'is_kosong' => $komposisi['total'] === 0,
        ];
    }

    /**
     * Mendapatkan data agregasi grafik kehadiran untuk dashboard siswa mencakup SEMUA periode (AB-16).
     * Total dan rincian komposisi konsisten dengan getRingkasanKehadiranSiswa().
     * Jika $siswaId null, mengembalikan struktur kosong (is_kosong = true).
     *
     * @return array{
     *     periode: array{cakupan: string, label: string},
     *     komposisi: array{
     *         hadir: int,
     *         izin: int,
     *         sakit: int,
     *         alpa: int,
     *         total: int,
     *         persen: array{hadir: float, izin: float, sakit: float, alpa: float},
     *         persen_kehadiran: float,
     *     },
     *     tren: array<int, array{bulan: string, label: string, persen: float, jumlah_catatan: int}>,
     *     is_kosong: bool,
     * }
     */
    public function getDataGrafikKehadiranSiswa(?int $siswaId): array
    {
        $periodeSemua = [
            'cakupan' => 'semua',
            'label' => 'Semua periode',
        ];

        if ($siswaId === null) {
            return [
                'periode' => $periodeSemua,
                'komposisi' => $this->bangunKomposisiGrafik([]),
                'tren' => [],
                'is_kosong' => true,
            ];
        }

        // Query 1: komposisi seluruh periode milik siswa (identik cakupannya dengan getRingkasanKehadiranSiswa)
        $komposisiRows = DB::table('detail_absensi')
            ->where('detail_absensi.siswa_id', $siswaId)
            ->select('detail_absensi.status', DB::raw('COUNT(detail_absensi.id) as jumlah'))
            ->groupBy('detail_absensi.status')
            ->get();

        // Query 2: tren seluruh periode per tanggal + status di SQL, digabung ke bulan di PHP
        $trenRows = DB::table('detail_absensi')
            ->join('sesi_absensi', 'detail_absensi.sesi_absensi_id', '=', 'sesi_absensi.id')
            ->where('detail_absensi.siswa_id', $siswaId)
            ->select(
                'sesi_absensi.tanggal',
                'detail_absensi.status',
                DB::raw('COUNT(detail_absensi.id) as jumlah')
            )
            ->groupBy('sesi_absensi.tanggal', 'detail_absensi.status')
            ->orderBy('sesi_absensi.tanggal', 'asc')
            ->get();

        $komposisi = $this->bangunKomposisiGrafik($komposisiRows);
        $tren = $this->bangunTrenBulananGrafik($trenRows);

        return [
            'periode' => $periodeSemua,
            'komposisi' => $komposisi,
            'tren' => $tren,
            'is_kosong' => $komposisi['total'] === 0,
        ];
    }

    /**
     * Pembangun komposisi status kehadiran bersama untuk grafik admin, guru, dan siswa (AB-07, AB-15, AB-16).
     *
     * @param  iterable<object{status: string, jumlah: int|string}>  $komposisiRows
     * @return array{
     *     hadir: int,
     *     izin: int,
     *     sakit: int,
     *     alpa: int,
     *     total: int,
     *     persen: array{hadir: float, izin: float, sakit: float, alpa: float},
     *     persen_kehadiran: float,
     * }
     */
    protected function bangunKomposisiGrafik(iterable $komposisiRows): array
    {
        $hadirKey = StatusKehadiran::HADIR->value;
        $izinKey = StatusKehadiran::IZIN->value;
        $sakitKey = StatusKehadiran::SAKIT->value;
        $alpaKey = StatusKehadiran::ALPA->value;

        $counts = [
            $hadirKey => 0,
            $izinKey => 0,
            $sakitKey => 0,
            $alpaKey => 0,
        ];

        foreach ($komposisiRows as $row) {
            $status = (string) $row->status;
            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int) $row->jumlah;
            }
        }

        $totalHadir = $counts[$hadirKey];
        $totalIzin = $counts[$izinKey];
        $totalSakit = $counts[$sakitKey];
        $totalAlpa = $counts[$alpaKey];
        $totalCatatan = $totalHadir + $totalIzin + $totalSakit + $totalAlpa;

        $hitungPorsi = static fn (int $jumlah): float => $totalCatatan > 0
            ? round(($jumlah / $totalCatatan) * 100, 2)
            : 0.0;

        return [
            'hadir' => $totalHadir,
            'izin' => $totalIzin,
            'sakit' => $totalSakit,
            'alpa' => $totalAlpa,
            'total' => $totalCatatan,
            'persen' => [
                'hadir' => $hitungPorsi($totalHadir),
                'izin' => $hitungPorsi($totalIzin),
                'sakit' => $hitungPorsi($totalSakit),
                'alpa' => $hitungPorsi($totalAlpa),
            ],
            'persen_kehadiran' => $this->hitungPersentaseKehadiran($totalHadir, $totalIzin, $totalSakit, $totalCatatan),
        ];
    }

    /**
     * Pembangun tren persentase kehadiran bulanan bersama dari baris (tanggal, status, jumlah).
     * Menggabungkan tanggal ke bulan Y-m secara kronologis di PHP agar portabel lintas driver database.
     *
     * @param  iterable<object{tanggal: string, status: string, jumlah: int|string}>  $trenRows
     * @return array<int, array{bulan: string, label: string, persen: float, jumlah_catatan: int}>
     */
    protected function bangunTrenBulananGrafik(iterable $trenRows): array
    {
        $hadirKey = StatusKehadiran::HADIR->value;
        $izinKey = StatusKehadiran::IZIN->value;
        $sakitKey = StatusKehadiran::SAKIT->value;
        $alpaKey = StatusKehadiran::ALPA->value;
        $validStatuses = [$hadirKey, $izinKey, $sakitKey, $alpaKey];

        $perBulan = [];
        foreach ($trenRows as $row) {
            $tanggalStr = (string) $row->tanggal;
            if (! preg_match('/^(\d{4})-(\d{2})/', $tanggalStr, $matches)) {
                continue;
            }

            $status = (string) $row->status;
            if (! in_array($status, $validStatuses, true)) {
                continue;
            }

            $bulanKey = $matches[1].'-'.$matches[2];
            $jumlah = (int) $row->jumlah;

            if (! isset($perBulan[$bulanKey])) {
                $perBulan[$bulanKey] = [
                    'tahun' => $matches[1],
                    'bulan_int' => (int) $matches[2],
                    $hadirKey => 0,
                    $izinKey => 0,
                    $sakitKey => 0,
                    $alpaKey => 0,
                    'total' => 0,
                ];
            }

            $perBulan[$bulanKey][$status] += $jumlah;
            $perBulan[$bulanKey]['total'] += $jumlah;
        }

        ksort($perBulan);

        $tren = [];
        foreach ($perBulan as $bulanKey => $dataBulan) {
            if ($dataBulan['total'] <= 0) {
                continue;
            }

            $tren[] = [
                'bulan' => $bulanKey,
                'label' => Ui::namaBulanIndo($dataBulan['bulan_int']).' '.$dataBulan['tahun'],
                'persen' => $this->hitungPersentaseKehadiran(
                    $dataBulan[$hadirKey],
                    $dataBulan[$izinKey],
                    $dataBulan[$sakitKey],
                    $dataBulan['total']
                ),
                'jumlah_catatan' => $dataBulan['total'],
            ];
        }

        return $tren;
    }
}
