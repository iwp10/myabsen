<?php

namespace Tests\Unit;

use App\Enums\StatusKehadiran;
use App\Models\DetailAbsensi;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\SesiAbsensi;
use App\Models\Siswa;
use App\Models\User;
use App\Services\AbsensiService;
use App\Services\PeriodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AbsensiServiceTest extends TestCase
{
    use RefreshDatabase;

    protected AbsensiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AbsensiService::class);
    }

    public function test_hitung_persentase_kehadiran_mengembalikan_nol_jika_total_sesi_nol(): void
    {
        $persentase = $this->service->hitungPersentaseKehadiran(0, 0, 0, 0);
        $this->assertEquals(0.0, $persentase);
    }

    public function test_hitung_persentase_kehadiran_menghitung_izin_dan_sakit_sebagai_kehadiran_positif(): void
    {
        // 2 Hadir, 1 Izin, 1 Sakit, 0 Alpa dari 4 pertemuan -> 100%
        $persentase = $this->service->hitungPersentaseKehadiran(2, 1, 1, 4);
        $this->assertEquals(100.0, $persentase);
    }

    public function test_hitung_persentase_kehadiran_hanya_alpa_yang_mengurangi_persentase(): void
    {
        // 1 Hadir, 1 Izin, 1 Sakit, 1 Alpa dari 4 pertemuan -> (3 / 4) * 100 = 75%
        $persentase = $this->service->hitungPersentaseKehadiran(1, 1, 1, 4);
        $this->assertEquals(75.0, $persentase);

        // 2 Hadir, 0 Izin, 0 Sakit, 1 Alpa dari 3 pertemuan -> (2 / 3) * 100 = 66.67%
        $persentase2 = $this->service->hitungPersentaseKehadiran(2, 0, 0, 3);
        $this->assertEquals(66.67, $persentase2);
    }

    public function test_get_ringkasan_kehadiran_siswa_mengembalikan_rincian_lengkap(): void
    {
        $user = User::factory()->create(['role' => 'siswa']);
        $kelas = Kelas::factory()->create();
        $siswa = Siswa::factory()->create([
            'user_id' => $user->id,
            'kelas_id' => $kelas->id,
        ]);

        $mapel = Mapel::factory()->create();
        $jadwal = Jadwal::factory()->create(['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id]);

        $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-01']);
        $sesi2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-02']);
        $sesi3 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-03']);
        $sesi4 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-04']);

        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $siswa->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi2->id, 'siswa_id' => $siswa->id, 'status' => StatusKehadiran::IZIN]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi3->id, 'siswa_id' => $siswa->id, 'status' => StatusKehadiran::SAKIT]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi4->id, 'siswa_id' => $siswa->id, 'status' => StatusKehadiran::ALPA]);

        $ringkasan = $this->service->getRingkasanKehadiranSiswa($siswa->id);

        $this->assertEquals(1, $ringkasan['total_hadir']);
        $this->assertEquals(1, $ringkasan['total_izin']);
        $this->assertEquals(1, $ringkasan['total_sakit']);
        $this->assertEquals(1, $ringkasan['total_alpa']);
        $this->assertEquals(4, $ringkasan['total_sesi']);
        $this->assertEquals(75.0, $ringkasan['persentase']);
    }

    public function test_ab15_grafik_kehadiran_admin_kosong_ketika_belum_ada_catatan_absensi(): void
    {
        app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

        $kelas = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $mapel = Mapel::factory()->create();
        $jadwal = Jadwal::factory()->create([
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);

        // Sesi tanpa detail_absensi tidak boleh dianggap alpa atau diplot sebagai 0%
        SesiAbsensi::factory()->create([
            'jadwal_id' => $jadwal->id,
            'tanggal' => '2026-09-10',
        ]);

        $data = $this->service->getDataGrafikKehadiranAdmin();

        $this->assertTrue($data['is_kosong']);
        $this->assertSame(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil'], $data['periode']);
        $this->assertSame(0, $data['komposisi']['hadir']);
        $this->assertSame(0, $data['komposisi']['izin']);
        $this->assertSame(0, $data['komposisi']['sakit']);
        $this->assertSame(0, $data['komposisi']['alpa']);
        $this->assertSame(0, $data['komposisi']['total']);
        $this->assertSame(0.0, $data['komposisi']['persen']['hadir']);
        $this->assertSame(0.0, $data['komposisi']['persen']['izin']);
        $this->assertSame(0.0, $data['komposisi']['persen']['sakit']);
        $this->assertSame(0.0, $data['komposisi']['persen']['alpa']);
        $this->assertSame(0.0, $data['komposisi']['persen_kehadiran']);
        $this->assertSame([], $data['tren']);
    }

    public function test_ab15_grafik_kehadiran_admin_memfilter_periode_aktif_menghitung_ab07_dan_lewati_bulan_kosong(): void
    {
        app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

        $kelasAktif = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $kelasLama = Kelas::factory()->create(['tahun_ajaran' => '2025/2026', 'semester' => 'Genap']);
        $kelasGenap = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Genap']);
        $mapel = Mapel::factory()->create();

        $siswa1 = Siswa::factory()->create(['kelas_id' => $kelasAktif->id]);
        $siswa2 = Siswa::factory()->create(['kelas_id' => $kelasAktif->id]);
        $siswa3 = Siswa::factory()->create(['kelas_id' => $kelasAktif->id]);
        $siswa4 = Siswa::factory()->create(['kelas_id' => $kelasAktif->id]);

        $jadwalAktif = Jadwal::factory()->create([
            'kelas_id' => $kelasAktif->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $jadwalLama = Jadwal::factory()->create([
            'kelas_id' => $kelasLama->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2025/2026',
            'semester' => 'Genap',
        ]);
        $jadwalGenap = Jadwal::factory()->create([
            'kelas_id' => $kelasGenap->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Genap',
        ]);

        // Masukkan November terlebih dulu untuk menguji urutan kronologis, lewati Oktober (bulan tanpa sesi)
        $sesiNov = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalAktif->id, 'tanggal' => '2026-11-05']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiNov->id, 'siswa_id' => $siswa1->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiNov->id, 'siswa_id' => $siswa2->id, 'status' => StatusKehadiran::IZIN]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiNov->id, 'siswa_id' => $siswa3->id, 'status' => StatusKehadiran::SAKIT]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiNov->id, 'siswa_id' => $siswa4->id, 'status' => StatusKehadiran::ALPA]);

        // September: 1 Hadir, 1 Izin, 1 Sakit, 0 Alpa -> 100% (izin & sakit dihitung hadir)
        $sesiSep = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalAktif->id, 'tanggal' => '2026-09-14']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep->id, 'siswa_id' => $siswa1->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep->id, 'siswa_id' => $siswa2->id, 'status' => StatusKehadiran::IZIN]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep->id, 'siswa_id' => $siswa3->id, 'status' => StatusKehadiran::SAKIT]);

        // Data periode lain (tidak boleh ikut terhitung)
        $sesiLama = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalLama->id, 'tanggal' => '2026-03-10']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiLama->id, 'siswa_id' => $siswa1->id, 'status' => StatusKehadiran::ALPA]);

        $sesiGenap = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalGenap->id, 'tanggal' => '2026-10-10']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiGenap->id, 'siswa_id' => $siswa1->id, 'status' => StatusKehadiran::ALPA]);

        $data = $this->service->getDataGrafikKehadiranAdmin();

        $this->assertFalse($data['is_kosong']);
        $this->assertSame(2, $data['komposisi']['hadir']);
        $this->assertSame(2, $data['komposisi']['izin']);
        $this->assertSame(2, $data['komposisi']['sakit']);
        $this->assertSame(1, $data['komposisi']['alpa']);
        $this->assertSame(7, $data['komposisi']['total']);
        $this->assertEquals(28.57, $data['komposisi']['persen']['hadir']);
        $this->assertEquals(28.57, $data['komposisi']['persen']['izin']);
        $this->assertEquals(28.57, $data['komposisi']['persen']['sakit']);
        $this->assertEquals(14.29, $data['komposisi']['persen']['alpa']);
        $this->assertEquals(85.71, $data['komposisi']['persen_kehadiran']);

        // Hanya September & November dalam urutan kronologis; Oktober tidak muncul
        $this->assertCount(2, $data['tren']);
        $this->assertSame([
            'bulan' => '2026-09',
            'label' => 'September 2026',
            'persen' => 100.0,
            'jumlah_catatan' => 3,
        ], $data['tren'][0]);
        $this->assertSame([
            'bulan' => '2026-11',
            'label' => 'November 2026',
            'persen' => 75.0,
            'jumlah_catatan' => 4,
        ], $data['tren'][1]);
    }

    public function test_ab15_grafik_kehadiran_admin_tetap_menghitung_catatan_siswa_nonaktif(): void
    {
        app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

        $kelas = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $mapel = Mapel::factory()->create();
        $jadwal = Jadwal::factory()->create([
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);

        $siswaAktif = Siswa::factory()->create(['kelas_id' => $kelas->id]);
        $siswaNonaktif = Siswa::factory()->create(['kelas_id' => $kelas->id]);

        $sesi = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-08-12']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $siswaAktif->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $siswaNonaktif->id, 'status' => StatusKehadiran::ALPA]);

        // Soft delete siswa setelah punya riwayat
        $siswaNonaktif->delete();

        $data = $this->service->getDataGrafikKehadiranAdmin();

        $this->assertFalse($data['is_kosong']);
        $this->assertSame(1, $data['komposisi']['hadir']);
        $this->assertSame(1, $data['komposisi']['alpa']);
        $this->assertSame(2, $data['komposisi']['total']);
        $this->assertEquals(50.0, $data['komposisi']['persen_kehadiran']);
        $this->assertSame(50.0, $data['tren'][0]['persen']);
        $this->assertSame(2, $data['tren'][0]['jumlah_catatan']);
    }

    public function test_ab15_grafik_kehadiran_admin_menggunakan_jumlah_query_konstan_tanpa_n_plus_1(): void
    {
        app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

        $kelas = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $mapel = Mapel::factory()->create();
        $jadwal = Jadwal::factory()->create([
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);

        $siswaPertama = Siswa::factory()->create(['kelas_id' => $kelas->id]);
        $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-07-15']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $siswaPertama->id, 'status' => StatusKehadiran::HADIR]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->service->getDataGrafikKehadiranAdmin('2026/2027', 'Ganjil');
        $jumlahQueryAwal = count(DB::getQueryLog());

        // Tambahkan lebih banyak siswa, sesi, dan bulan
        $siswaTambahan = Siswa::factory()->count(4)->create(['kelas_id' => $kelas->id]);
        foreach (['2026-08-05', '2026-08-19', '2026-09-09', '2026-10-14', '2026-11-11'] as $tanggal) {
            $sesi = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => $tanggal]);
            foreach ($siswaTambahan as $siswa) {
                DetailAbsensi::factory()->create([
                    'sesi_absensi_id' => $sesi->id,
                    'siswa_id' => $siswa->id,
                    'status' => StatusKehadiran::HADIR,
                ]);
            }
        }

        DB::flushQueryLog();
        $this->service->getDataGrafikKehadiranAdmin('2026/2027', 'Ganjil');
        $jumlahQuerySetelahTambahData = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(2, $jumlahQueryAwal);
        $this->assertSame($jumlahQueryAwal, $jumlahQuerySetelahTambahData);
    }

    public function test_ab16_grafik_kehadiran_guru_isolasi_periode_aktif_per_kelas_mapel_dan_ambang_batas(): void
    {
        app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');
        Config::set('absensi.batas_kehadiran_rendah', 75);

        $guruA = Guru::factory()->create();
        $guruB = Guru::factory()->create();

        $kelas1 = Kelas::factory()->create(['nama' => 'X RPL 1', 'tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $kelas2 = Kelas::factory()->create(['nama' => 'XI RPL 1', 'tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $kelas3 = Kelas::factory()->create(['nama' => 'XII RPL 1', 'tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $kelasLama = Kelas::factory()->create(['nama' => 'X RPL 1', 'tahun_ajaran' => '2025/2026', 'semester' => 'Genap']);

        $mapelA = Mapel::factory()->create(['nama' => 'Algoritma']);
        $mapelB = Mapel::factory()->create(['nama' => 'Basis Data']);

        $siswaList = Siswa::factory()->count(4)->create(['kelas_id' => $kelas1->id]);

        // 1) Kelas-Mapel 1 (X RPL 1 - Algoritma): 2 Hadir, 1 Alpa -> 66.67% (di_bawah_batas = true)
        $jadwal1 = Jadwal::factory()->create([
            'guru_id' => $guruA->id,
            'kelas_id' => $kelas1->id,
            'mapel_id' => $mapelA->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $sesiNov = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal1->id, 'tanggal' => '2026-11-04']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiNov->id, 'siswa_id' => $siswaList[0]->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiNov->id, 'siswa_id' => $siswaList[1]->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiNov->id, 'siswa_id' => $siswaList[2]->id, 'status' => StatusKehadiran::ALPA]);

        // 2) Kelas-Mapel 2 (XI RPL 1 - Basis Data): 1 Hadir, 1 Izin, 1 Sakit, 1 Alpa -> 75.0% (tepat di batas -> di_bawah_batas = false)
        $jadwal2 = Jadwal::factory()->create([
            'guru_id' => $guruA->id,
            'kelas_id' => $kelas2->id,
            'mapel_id' => $mapelB->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $sesiSep = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal2->id, 'tanggal' => '2026-09-08']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep->id, 'siswa_id' => $siswaList[0]->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep->id, 'siswa_id' => $siswaList[1]->id, 'status' => StatusKehadiran::IZIN]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep->id, 'siswa_id' => $siswaList[2]->id, 'status' => StatusKehadiran::SAKIT]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep->id, 'siswa_id' => $siswaList[3]->id, 'status' => StatusKehadiran::ALPA]);

        // 3) Kelas-Mapel 3 (XII RPL 1 - Algoritma): 1 Izin, 1 Sakit -> 100.0% (di_bawah_batas = false)
        $jadwal3 = Jadwal::factory()->create([
            'guru_id' => $guruA->id,
            'kelas_id' => $kelas3->id,
            'mapel_id' => $mapelA->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $sesiSep2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal3->id, 'tanggal' => '2026-09-15']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep2->id, 'siswa_id' => $siswaList[0]->id, 'status' => StatusKehadiran::IZIN]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep2->id, 'siswa_id' => $siswaList[1]->id, 'status' => StatusKehadiran::SAKIT]);

        // Data guru B pada periode aktif (tidak boleh bocor ke guru A)
        $jadwalGuruB = Jadwal::factory()->create([
            'guru_id' => $guruB->id,
            'kelas_id' => $kelas1->id,
            'mapel_id' => $mapelB->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $sesiGuruB = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalGuruB->id, 'tanggal' => '2026-10-10']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiGuruB->id, 'siswa_id' => $siswaList[0]->id, 'status' => StatusKehadiran::ALPA]);

        // Data guru A pada periode lama (tidak boleh masuk periode aktif)
        $jadwalLama = Jadwal::factory()->create([
            'guru_id' => $guruA->id,
            'kelas_id' => $kelasLama->id,
            'mapel_id' => $mapelA->id,
            'tahun_ajaran' => '2025/2026',
            'semester' => 'Genap',
        ]);
        $sesiLama = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalLama->id, 'tanggal' => '2026-03-10']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiLama->id, 'siswa_id' => $siswaList[0]->id, 'status' => StatusKehadiran::ALPA]);

        // Sesi kosong tanpa detail_absensi di Oktober (tidak boleh diplot sebagai 0%)
        SesiAbsensi::factory()->create(['jadwal_id' => $jadwal1->id, 'tanggal' => '2026-10-05']);

        $data = $this->service->getDataGrafikKehadiranGuru($guruA->id);

        $this->assertFalse($data['is_kosong']);
        $this->assertSame(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil'], $data['periode']);

        // Total Guru A aktif: 3 Hadir, 2 Izin, 2 Sakit, 2 Alpa = 9 catatan -> (7/9)*100 = 77.78%
        $this->assertSame(3, $data['komposisi']['hadir']);
        $this->assertSame(2, $data['komposisi']['izin']);
        $this->assertSame(2, $data['komposisi']['sakit']);
        $this->assertSame(2, $data['komposisi']['alpa']);
        $this->assertSame(9, $data['komposisi']['total']);
        $this->assertEquals(77.78, $data['komposisi']['persen_kehadiran']);

        // Tren kronologis hanya September (5/6 = 83.33%) & November (2/3 = 66.67%); Oktober tidak muncul
        $this->assertCount(2, $data['tren']);
        $this->assertSame([
            'bulan' => '2026-09',
            'label' => 'September 2026',
            'persen' => 83.33,
            'jumlah_catatan' => 6,
        ], $data['tren'][0]);
        $this->assertSame([
            'bulan' => '2026-11',
            'label' => 'November 2026',
            'persen' => 66.67,
            'jumlah_catatan' => 3,
        ], $data['tren'][1]);

        // per_kelas_mapel urut dari persen terendah (66.67 -> 75.0 -> 100.0)
        $this->assertCount(3, $data['per_kelas_mapel']);
        $this->assertSame([
            'kelas' => 'X RPL 1',
            'mapel' => 'Algoritma',
            'persen' => 66.67,
            'total_catatan' => 3,
            'di_bawah_batas' => true,
        ], $data['per_kelas_mapel'][0]);
        $this->assertSame([
            'kelas' => 'XI RPL 1',
            'mapel' => 'Basis Data',
            'persen' => 75.0,
            'total_catatan' => 4,
            'di_bawah_batas' => false,
        ], $data['per_kelas_mapel'][1]);
        $this->assertSame([
            'kelas' => 'XII RPL 1',
            'mapel' => 'Algoritma',
            'persen' => 100.0,
            'total_catatan' => 2,
            'di_bawah_batas' => false,
        ], $data['per_kelas_mapel'][2]);
    }

    public function test_ab16_grafik_kehadiran_guru_kosong_profil_null_siswa_nonaktif_dan_query_konstan(): void
    {
        app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

        // 1) Profil guru null -> struktur kosong
        $kosongNull = $this->service->getDataGrafikKehadiranGuru(null);
        $this->assertTrue($kosongNull['is_kosong']);
        $this->assertSame(0, $kosongNull['komposisi']['total']);
        $this->assertSame([], $kosongNull['tren']);
        $this->assertSame([], $kosongNull['per_kelas_mapel']);

        // 2) Guru tanpa catatan absensi -> is_kosong = true
        $guru = Guru::factory()->create();
        $kosongTanpaData = $this->service->getDataGrafikKehadiranGuru($guru->id);
        $this->assertTrue($kosongTanpaData['is_kosong']);
        $this->assertSame([], $kosongTanpaData['per_kelas_mapel']);

        // 3) Catatan siswa nonaktif (soft delete) tetap terhitung
        $kelas = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $mapel = Mapel::factory()->create();
        $jadwal = Jadwal::factory()->create([
            'guru_id' => $guru->id,
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $siswaAktif = Siswa::factory()->create(['kelas_id' => $kelas->id]);
        $siswaNonaktif = Siswa::factory()->create(['kelas_id' => $kelas->id]);

        $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-08-10']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $siswaAktif->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $siswaNonaktif->id, 'status' => StatusKehadiran::ALPA]);
        $siswaNonaktif->delete();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $dataAwal = $this->service->getDataGrafikKehadiranGuru($guru->id, '2026/2027', 'Ganjil');
        $queryAwal = count(DB::getQueryLog());

        $this->assertFalse($dataAwal['is_kosong']);
        $this->assertSame(2, $dataAwal['komposisi']['total']);
        $this->assertEquals(50.0, $dataAwal['komposisi']['persen_kehadiran']);
        $this->assertSame(2, $dataAwal['per_kelas_mapel'][0]['total_catatan']);

        // 4) Tambah kelas, mapel, siswa, dan sesi lintas bulan -> jumlah query tetap konstan (3)
        $kelasLain = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $mapelLain = Mapel::factory()->create();
        $jadwalLain = Jadwal::factory()->create([
            'guru_id' => $guru->id,
            'kelas_id' => $kelasLain->id,
            'mapel_id' => $mapelLain->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $siswaTambahan = Siswa::factory()->count(3)->create(['kelas_id' => $kelasLain->id]);
        foreach (['2026-09-02', '2026-10-07', '2026-11-04'] as $tgl) {
            $sesi = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalLain->id, 'tanggal' => $tgl]);
            foreach ($siswaTambahan as $s) {
                DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $s->id, 'status' => StatusKehadiran::HADIR]);
            }
        }

        DB::flushQueryLog();
        $this->service->getDataGrafikKehadiranGuru($guru->id, '2026/2027', 'Ganjil');
        $querySetelah = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(3, $queryAwal);
        $this->assertSame($queryAwal, $querySetelah);
    }

    public function test_ab16_grafik_kehadiran_siswa_semua_periode_isolasi_selaras_ringkasan_dan_query_konstan(): void
    {
        app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

        // 1) Profil siswa null -> struktur kosong
        $kosongNull = $this->service->getDataGrafikKehadiranSiswa(null);
        $this->assertTrue($kosongNull['is_kosong']);
        $this->assertSame(['cakupan' => 'semua', 'label' => 'Semua periode'], $kosongNull['periode']);
        $this->assertSame(0, $kosongNull['komposisi']['total']);
        $this->assertSame([], $kosongNull['tren']);

        $kelasLama = Kelas::factory()->create(['tahun_ajaran' => '2025/2026', 'semester' => 'Genap']);
        $kelasAktif = Kelas::factory()->create(['tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
        $mapel = Mapel::factory()->create();

        $siswaA = Siswa::factory()->create(['kelas_id' => $kelasAktif->id]);
        $siswaB = Siswa::factory()->create(['kelas_id' => $kelasAktif->id]);

        // Siswa A kosong sebelum ada catatan
        $kosongSiswa = $this->service->getDataGrafikKehadiranSiswa($siswaA->id);
        $this->assertTrue($kosongSiswa['is_kosong']);
        $this->assertSame([], $kosongSiswa['tren']);

        $jadwalLama = Jadwal::factory()->create([
            'kelas_id' => $kelasLama->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2025/2026',
            'semester' => 'Genap',
        ]);
        $jadwalAktif = Jadwal::factory()->create([
            'kelas_id' => $kelasAktif->id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);

        // Periode lama (Maret 2026): 1 Hadir, 1 Alpa -> 50%
        $sesiMar1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalLama->id, 'tanggal' => '2026-03-04']);
        $sesiMar2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalLama->id, 'tanggal' => '2026-03-11']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiMar1->id, 'siswa_id' => $siswaA->id, 'status' => StatusKehadiran::HADIR]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiMar2->id, 'siswa_id' => $siswaA->id, 'status' => StatusKehadiran::ALPA]);

        // Periode aktif (September 2026): 1 Izin, 1 Sakit -> 100% (izin & sakit positif)
        $sesiSep1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalAktif->id, 'tanggal' => '2026-09-02']);
        $sesiSep2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalAktif->id, 'tanggal' => '2026-09-09']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep1->id, 'siswa_id' => $siswaA->id, 'status' => StatusKehadiran::IZIN]);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiSep2->id, 'siswa_id' => $siswaA->id, 'status' => StatusKehadiran::SAKIT]);

        // Catatan milik siswa B pada bulan lain (tidak boleh bocor ke siswa A)
        $sesiOkt = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalAktif->id, 'tanggal' => '2026-10-07']);
        DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiOkt->id, 'siswa_id' => $siswaB->id, 'status' => StatusKehadiran::ALPA]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $dataSiswa = $this->service->getDataGrafikKehadiranSiswa($siswaA->id);
        $queryAwal = count(DB::getQueryLog());

        $ringkasan = $this->service->getRingkasanKehadiranSiswa($siswaA->id);

        $this->assertFalse($dataSiswa['is_kosong']);
        $this->assertSame(['cakupan' => 'semua', 'label' => 'Semua periode'], $dataSiswa['periode']);

        // Total komposisi WAJIB sama persis dengan getRingkasanKehadiranSiswa()
        $this->assertSame($ringkasan['total_hadir'], $dataSiswa['komposisi']['hadir']);
        $this->assertSame($ringkasan['total_izin'], $dataSiswa['komposisi']['izin']);
        $this->assertSame($ringkasan['total_sakit'], $dataSiswa['komposisi']['sakit']);
        $this->assertSame($ringkasan['total_alpa'], $dataSiswa['komposisi']['alpa']);
        $this->assertSame($ringkasan['total_sesi'], $dataSiswa['komposisi']['total']);
        $this->assertEquals($ringkasan['persentase'], $dataSiswa['komposisi']['persen_kehadiran']);

        // Tren mencakup semua periode secara kronologis; bulan kosong (Apr-Ags, Okt) tidak diplot
        $this->assertCount(2, $dataSiswa['tren']);
        $this->assertSame([
            'bulan' => '2026-03',
            'label' => 'Maret 2026',
            'persen' => 50.0,
            'jumlah_catatan' => 2,
        ], $dataSiswa['tren'][0]);
        $this->assertSame([
            'bulan' => '2026-09',
            'label' => 'September 2026',
            'persen' => 100.0,
            'jumlah_catatan' => 2,
        ], $dataSiswa['tren'][1]);

        // Tambah banyak sesi di beberapa bulan -> jumlah query tetap konstan (2)
        foreach (['2026-04-01', '2026-05-06', '2026-11-04', '2026-12-02'] as $tgl) {
            $sesi = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalAktif->id, 'tanggal' => $tgl]);
            DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $siswaA->id, 'status' => StatusKehadiran::HADIR]);
        }

        DB::flushQueryLog();
        $this->service->getDataGrafikKehadiranSiswa($siswaA->id);
        $querySetelah = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(2, $queryAwal);
        $this->assertSame($queryAwal, $querySetelah);
    }
}
