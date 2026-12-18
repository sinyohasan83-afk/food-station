<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/../includes/db.php';

const HOME_BULAN_PENDEK = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
const HOME_BULAN        = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const HOME_HARI         = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];

$stats = [
    'gudang' => ['tersedia' => 0, 'total' => 0, 'terisi' => 0],
    'toko'   => ['tersedia' => 0, 'total' => 0, 'terisi' => 0],
    'kantin' => ['tersedia' => 0, 'total' => 0, 'terisi' => 0],
];
$totalPenyewa = 0;
$kontrakAktif = 0;
$tagihanBulan = 0;
$lunasBulan   = 0;
$terlambat    = [];
$jumlahTerlambat = 0;
$pengajuanMenunggu = 0;
$pesanBelumDibaca  = 0;
$aktivitas = [];
$chartNilai = array_fill(0, 6, 0);
$chartLabel = [];

if ($pdo) {
    try {
        $catMap = [1 => 'gudang', 2 => 'toko', 3 => 'kantin'];
        $stmt = $pdo->query("SELECT kategori_id, COUNT(*) total, SUM(status='Terisi') terisi, SUM(status='Kosong') tersedia
                             FROM units GROUP BY kategori_id");
        foreach ($stmt->fetchAll() as $row) {
            $key = $catMap[$row['kategori_id']] ?? null;
            if ($key) {
                $stats[$key] = ['tersedia' => (int)$row['tersedia'], 'total' => (int)$row['total'], 'terisi' => (int)$row['terisi']];
            }
        }

        $totalPenyewa = (int)$pdo->query("SELECT COUNT(*) FROM penyewa")->fetchColumn();
        $kontrakAktif = (int)$pdo->query("SELECT COUNT(*) FROM kontrak WHERE status = 'Aktif'")->fetchColumn();

        $bulanIni = $pdo->query("SELECT COALESCE(SUM(nominal),0) total, COALESCE(SUM(CASE WHEN status='Lunas' THEN nominal END),0) lunas
                                 FROM tagihan WHERE periode_bulan = MONTH(CURDATE()) AND periode_tahun = YEAR(CURDATE())")->fetch();
        $tagihanBulan = (int)$bulanIni['total'];
        $lunasBulan   = (int)$bulanIni['lunas'];

        $jumlahTerlambat = (int)$pdo->query("SELECT COUNT(*) FROM tagihan WHERE status <> 'Lunas' AND tanggal_jatuh_tempo < CURDATE()")->fetchColumn();
        $terlambat = $pdo->query("
            SELECT t.nomor, t.nominal, t.tanggal_jatuh_tempo, DATEDIFF(CURDATE(), t.tanggal_jatuh_tempo) hari,
                   p.nama, u.kode AS kode_unit
            FROM tagihan t
            JOIN penyewa p ON p.id = t.penyewa_id
            JOIN units u   ON u.id = t.unit_id
            WHERE t.status <> 'Lunas' AND t.tanggal_jatuh_tempo < CURDATE()
            ORDER BY t.tanggal_jatuh_tempo ASC LIMIT 5")->fetchAll();

        $pengajuanMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM booking_requests WHERE status = 'Menunggu'")->fetchColumn();
        $pesanBelumDibaca  = (int)$pdo->query("SELECT COUNT(*) FROM pesan WHERE pengirim = 'tenant' AND is_read = 0")->fetchColumn();

        $aktivitas = $pdo->query("SELECT * FROM aktivitas_log ORDER BY created_at DESC LIMIT 7")->fetchAll();

        $rev = $pdo->prepare("SELECT COALESCE(SUM(nominal),0) FROM tagihan WHERE periode_bulan = ? AND periode_tahun = ?");
        for ($i = 5; $i >= 0; $i--) {
            $ts = strtotime(date('Y-m-01') . " -$i months");
            $rev->execute([(int)date('n', $ts), (int)date('Y', $ts)]);
            $chartLabel[] = HOME_BULAN_PENDEK[(int)date('n', $ts) - 1];
            $chartNilai[5 - $i] = (int)$rev->fetchColumn();
        }
    } catch (PDOException $e) {
        error_log('[home] ' . $e->getMessage());
    }
}

$totalUnit     = $stats['gudang']['total'] + $stats['toko']['total'] + $stats['kantin']['total'];
$totalTerisi   = $stats['gudang']['terisi'] + $stats['toko']['terisi'] + $stats['kantin']['terisi'];
$totalTersedia = $stats['gudang']['tersedia'] + $stats['toko']['tersedia'] + $stats['kantin']['tersedia'];
$persenHunian  = $totalUnit > 0 ? (int)round($totalTerisi / $totalUnit * 100) : 0;

$rp = fn(int $n) => 'Rp ' . number_format($n, 0, ',', '.');
$tglIndo = function (string $tgl, bool $jam = false): string {
    $ts = strtotime($tgl);
    return date('j', $ts) . ' ' . HOME_BULAN_PENDEK[(int)date('n', $ts) - 1] . ($jam ? ', ' . date('H.i', $ts) : ' ' . date('Y', $ts));
};

// Tanggal hari ini menurut waktu Indonesia (WIB), apa pun zona waktu server
$sekarang = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
$hariIni  = HOME_HARI[(int)$sekarang->format('w')] . ', ' . $sekarang->format('j') . ' '
          . HOME_BULAN[(int)$sekarang->format('n') - 1] . ' ' . $sekarang->format('Y');
$namaUser = $_SESSION['username'] ?? 'Administrator';
$namaBulanIni = HOME_BULAN[(int)$sekarang->format('n') - 1];

$adaTindakan = $jumlahTerlambat > 0 || $pengajuanMenunggu > 0 || $pesanBelumDibaca > 0;
?>

<!-- Judul -->
<div class="flex flex-wrap items-end justify-between gap-4 mb-6">
  <div>
    <p class="dash-date"><?= $hariIni ?></p>
    <h1 class="dash-title">Halo, <?= htmlspecialchars($namaUser) ?></h1>
  </div>
  <div class="flex flex-wrap gap-2">
    <a href="dashboard.php?page=pengajuan" class="btn">
      Pengajuan sewa
      <?php if ($pengajuanMenunggu > 0): ?><span class="btn-count"><?= $pengajuanMenunggu ?></span><?php endif; ?>
    </a>
    <a href="dashboard.php?page=scan_meter" class="btn btn-primary">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M8 8h3v3H8zM13 8h3v3h-3zM8 13h3v3H8zM14 14h2v2h-2z"/></svg>
      Scan meteran
    </a>
  </div>
</div>

<!-- Angka utama -->
<section class="kpi-grid panel mb-6" aria-label="Ringkasan">
  <div class="kpi">
    <p class="kpi-label">Tagihan <?= $namaBulanIni ?></p>
    <p class="kpi-value"><?= $rp($tagihanBulan) ?></p>
    <p class="kpi-note num"><?= $rp($lunasBulan) ?> sudah lunas</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Unit tersedia</p>
    <p class="kpi-value"><?= $totalTersedia ?> <small>/ <?= $totalUnit ?></small></p>
    <p class="kpi-note">Hunian <?= $persenHunian ?>%</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Kontrak aktif</p>
    <p class="kpi-value"><?= $kontrakAktif ?></p>
    <p class="kpi-note"><?= $totalPenyewa ?> penyewa terdaftar</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Tagihan terlambat</p>
    <p class="kpi-value <?= $jumlahTerlambat > 0 ? 'is-danger' : '' ?>"><?= $jumlahTerlambat ?></p>
    <p class="kpi-note"><?= $jumlahTerlambat > 0 ? 'Lewat jatuh tempo, belum lunas' : 'Semua tagihan tepat waktu' ?></p>
  </div>
</section>

<!-- Grafik + hunian -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
  <section class="panel lg:col-span-2">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Tagihan per bulan</h2>
        <p class="panel-sub">Total nominal yang ditagihkan, 6 bulan terakhir</p>
      </div>
    </div>
    <div class="panel-body">
      <div style="height:220px">
        <canvas id="revenueChart"
                data-labels="<?= htmlspecialchars(json_encode($chartLabel)) ?>"
                data-values="<?= htmlspecialchars(json_encode($chartNilai)) ?>"></canvas>
      </div>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Hunian unit</h2>
        <p class="panel-sub num"><?= $totalTerisi ?> dari <?= $totalUnit ?> unit terisi</p>
      </div>
    </div>
    <div class="panel-body space-y-5">
      <?php foreach ([['Gudang', 'gudang', 'gudang'], ['Toko', 'toko', 'toko'], ['Kantin', 'kantin', 'kantin_gudang']] as [$label, $key, $link]):
        $d = $stats[$key];
        $pct = $d['total'] > 0 ? (int)round($d['terisi'] / $d['total'] * 100) : 0;
      ?>
        <div>
          <div class="flex items-baseline justify-between gap-3 mb-1.5">
            <a href="dashboard.php?page=<?= $link ?>" class="row-title hover:underline"><?= $label ?></a>
            <span class="num text-[13px]" style="color:var(--text-secondary)"><?= $d['terisi'] ?>/<?= $d['total'] ?> terisi</span>
          </div>
          <div class="bar"><span style="width:<?= $pct ?>%"></span></div>
          <p class="row-sub num mt-1"><?= $d['tersedia'] ?> kosong · <?= $pct ?>%</p>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<!-- Tindak lanjut + aktivitas -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
  <section class="panel">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Perlu ditindaklanjuti</h2>
        <p class="panel-sub"><?= $adaTindakan ? 'Diurutkan dari yang paling lama tertunda' : 'Tidak ada yang tertunda' ?></p>
      </div>
    </div>
    <div>
      <?php foreach ($terlambat as $t): ?>
        <div class="row-item">
          <span class="row-dot is-danger"></span>
          <div class="flex-1 min-w-0">
            <p class="row-title truncate"><?= htmlspecialchars($t['nama']) ?> · <?= htmlspecialchars($t['kode_unit']) ?></p>
            <p class="row-sub num">Jatuh tempo <?= $tglIndo($t['tanggal_jatuh_tempo']) ?> · <?= $rp((int)$t['nominal']) ?></p>
          </div>
          <span class="tag tag-danger"><?= (int)$t['hari'] ?> hari</span>
        </div>
      <?php endforeach; ?>
      <?php if ($jumlahTerlambat > count($terlambat)): ?>
        <div class="row-item"><a href="dashboard.php?page=tagihan" class="link">Lihat <?= $jumlahTerlambat - count($terlambat) ?> tagihan terlambat lainnya</a></div>
      <?php endif; ?>
      <?php if ($pengajuanMenunggu > 0): ?>
        <div class="row-item">
          <span class="row-dot is-warn"></span>
          <div class="flex-1 min-w-0">
            <p class="row-title"><?= $pengajuanMenunggu ?> pengajuan sewa menunggu persetujuan</p>
          </div>
          <a href="dashboard.php?page=pengajuan" class="link">Tinjau</a>
        </div>
      <?php endif; ?>
      <?php if ($pesanBelumDibaca > 0): ?>
        <div class="row-item">
          <span class="row-dot is-brand"></span>
          <div class="flex-1 min-w-0">
            <p class="row-title"><?= $pesanBelumDibaca ?> pesan penyewa belum dibaca</p>
          </div>
          <a href="dashboard.php?page=pesan" class="link">Buka</a>
        </div>
      <?php endif; ?>
      <?php if (!$adaTindakan): ?>
        <p class="empty-note">Tagihan, pengajuan, dan pesan sudah tertangani semua.</p>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Aktivitas terbaru</h2>
        <p class="panel-sub">Dicatat otomatis oleh sistem</p>
      </div>
    </div>
    <div>
      <?php if (empty($aktivitas)): ?>
        <p class="empty-note">Belum ada aktivitas tercatat.</p>
      <?php endif; ?>
      <?php foreach ($aktivitas as $a): ?>
        <div class="row-item">
          <div class="flex-1 min-w-0">
            <p class="row-title"><?= htmlspecialchars($a['judul']) ?></p>
            <?php if (!empty($a['keterangan'])): ?>
              <p class="row-sub truncate"><?= htmlspecialchars($a['keterangan']) ?></p>
            <?php endif; ?>
          </div>
          <span class="row-time"><?= $tglIndo($a['created_at'], true) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>
