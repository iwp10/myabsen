<?php

namespace Tests\Unit;

use App\Enums\StatusKehadiran;
use App\Models\DetailAbsensi;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\SesiAbsensi;
use App\Models\Siswa;
use App\Models\User;
use App\Services\AbsensiService;
use App\Services\PeriodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
