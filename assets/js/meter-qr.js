/* =====================================================================
   QR Meteran Listrik & Air — gambar QR + unduh sebagai PNG berlabel.
   Butuh library qrcode-generator (global `qrcode`) dimuat sebelumnya.

   Pemakaian di HTML:
     <div class="meter-qr" data-kode="FS-LST-G101-7K3Q"
          data-judul="Meteran Listrik" data-unit="G-101 – Gudang A1"></div>
   lalu panggil renderSemuaMeterQr();
   ===================================================================== */

function gambarMeterQrCanvas(kode, judul, unit, ukuranModul) {
  const qr = qrcode(0, 'M');
  qr.addData(kode);
  qr.make();
  const n = qr.getModuleCount();
  const modul = ukuranModul || 6;
  const tepi = modul * 4;              // quiet zone standar 4 modul
  const sisi = n * modul + tepi * 2;
  const tinggiTeks = 64;

  const canvas = document.createElement('canvas');
  canvas.width = sisi;
  canvas.height = sisi + tinggiTeks;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, canvas.width, canvas.height);
  ctx.fillStyle = '#000000';
  for (let r = 0; r < n; r++) {
    for (let c = 0; c < n; c++) {
      if (qr.isDark(r, c)) ctx.fillRect(tepi + c * modul, tepi + r * modul, modul, modul);
    }
  }
  // Label di bawah QR agar file PNG tetap jelas milik meteran/unit mana
  ctx.textAlign = 'center';
  ctx.textBaseline = 'top';
  ctx.fillStyle = '#111827';
  ctx.font = 'bold 13px Arial, sans-serif';
  ctx.fillText(judul || '', sisi / 2, sisi + 6);
  ctx.font = 'bold 12px monospace';
  ctx.fillText(kode, sisi / 2, sisi + 26);
  ctx.fillStyle = '#4b5563';
  ctx.font = '11px Arial, sans-serif';
  ctx.fillText(unit || '', sisi / 2, sisi + 44);
  return canvas;
}

function unduhMeterQr(kode, judul, unit) {
  const canvas = gambarMeterQrCanvas(kode, judul, unit, 10); // resolusi lebih besar untuk dicetak
  canvas.toBlob(function (blob) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'QR_' + kode + '.png';
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
  }, 'image/png');
}

function renderSemuaMeterQr(root) {
  if (typeof qrcode === 'undefined') return;
  (root || document).querySelectorAll('.meter-qr:not([data-siap])').forEach(function (el) {
    const kode = el.dataset.kode, judul = el.dataset.judul || '', unit = el.dataset.unit || '';
    if (!kode) return;
    const canvas = gambarMeterQrCanvas(kode, judul, unit, 5);
    canvas.style.width = '100%';
    canvas.style.maxWidth = (el.dataset.lebar || '170') + 'px';
    canvas.style.height = 'auto';
    canvas.style.borderRadius = '10px';
    canvas.style.display = 'block';
    canvas.style.margin = '0 auto';
    el.appendChild(canvas);

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = el.dataset.btnClass || 'meter-qr-btn';
    btn.textContent = 'Unduh QR';
    btn.addEventListener('click', function () { unduhMeterQr(kode, judul, unit); });
    el.appendChild(btn);
    el.setAttribute('data-siap', '1');
  });
}

document.addEventListener('DOMContentLoaded', function () { renderSemuaMeterQr(); });

/* ---------------------------------------------------------------------
   Kolom "angka bulan lalu" saat mencatat meteran (halaman Scan Meteran
   dan tombol Scan di form Kirim Tagihan). d = respons meter_lookup.php,
   sudah = bacaan periode ini untuk jenis meteran yang dipindai.
   Urutan sumber angka pembanding:
   1) bacaan bulan sebelumnya di database  → terisi otomatis & dikunci
   2) angka awal yang sudah tercatat di periode ini → terisi otomatis, bisa diubah
   3) belum ada sama sekali → diisi manual (angka saat mulai sewa)
   --------------------------------------------------------------------- */
function siapkanAngkaAwal(d, sudah, satuan, namaBulan) {
  const fmt = function (n) { return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 }); };
  if (d.sebelum) {
    const s = d.sebelum;
    return {
      label: 'Angka bulan lalu · ' + namaBulan[s.bulan - 1] + ' ' + s.tahun + ' (' + satuan + ')',
      nilai: s.angka, kunci: true,
      info: 'Diambil otomatis dari database' + (s.pemakaian !== null && s.pemakaian !== undefined
        ? ' · pemakaian bulan itu ' + fmt(s.pemakaian) + ' ' + satuan : ' · angka awal meteran')
    };
  }
  if (sudah && sudah.pemakaian === null) {
    return {
      label: 'Angka awal meteran (' + satuan + ')',
      nilai: sudah.angka, kunci: false,
      info: 'Diambil dari angka awal yang sudah tercatat. Tinggal isi angka meteran sekarang.'
    };
  }
  return {
    label: 'Angka awal meteran (' + satuan + ')',
    nilai: '', kunci: false,
    info: 'Belum ada catatan meteran ini. Isi angka saat mulai sewa / pengecekan pertama.'
  };
}

// rev 2026-12-18b: unggah ulang penuh
