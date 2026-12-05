/**
 * HRIS PT Artha Safety Indonesia — Penyimpanan dokumen kontrak ke Google Drive PRIBADI HR.
 *
 * Cara pasang (sekali saja, pakai akun Google pribadi HR):
 *  1. Buka https://script.google.com  →  Proyek baru  →  hapus isi Code.gs, tempel SELURUH isi file ini.
 *  2. Ganti nilai KUNCI_RAHASIA di bawah dengan kunci dari HRIS (menu Kontrak → Pengaturan → "Buat kunci").
 *  3. Klik Simpan, lalu Terapkan (Deploy) → Penerapan baru → jenis "Aplikasi web":
 *       - Jalankan sebagai : Saya (akun Anda)
 *       - Yang memiliki akses : Siapa saja (Anyone)
 *     Klik Terapkan → izinkan akses Drive → salin "URL aplikasi web" (berakhiran /exec) ke HRIS.
 *
 * Keamanan:
 *  - Script ini HANYA bisa MENAMBAH file ke folder "HRIS - Dokumen Karyawan". Tidak bisa membaca,
 *    mengubah, atau menghapus file lain di Drive Anda.
 *  - Setiap permintaan wajib membawa KUNCI_RAHASIA yang sama dengan di HRIS.
 */

const KUNCI_RAHASIA = 'GANTI_DENGAN_KUNCI_DARI_HRIS';
const NAMA_FOLDER_UTAMA = 'HRIS - Dokumen Karyawan';

function doPost(e) {
  try {
    const d = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    if (!KUNCI_RAHASIA || KUNCI_RAHASIA.indexOf('GANTI_') === 0) {
      return jawab({ success: false, message: 'KUNCI_RAHASIA di Apps Script belum diisi.' });
    }
    if (d.secret !== KUNCI_RAHASIA) {
      return jawab({ success: false, message: 'Kunci rahasia tidak cocok. Samakan kunci di HRIS dan di Apps Script.' });
    }
    if (d.action === 'ping') {
      folderUtama_();
      return jawab({ success: true, message: 'Terhubung ke Google Drive. Folder: "' + NAMA_FOLDER_UTAMA + '".' });
    }
    if (d.action === 'upload') {
      let folder = folderUtama_();
      String(d.folder || '').split('/').map(function (s) { return s.trim(); }).filter(String).forEach(function (nama) {
        folder = subFolder_(folder, nama);
      });
      const blob = Utilities.newBlob(Utilities.base64Decode(d.base64), d.mimeType || 'application/pdf', d.fileName || 'dokumen.pdf');
      const file = folder.createFile(blob);
      return jawab({ success: true, fileId: file.getId(), url: file.getUrl() });
    }
    return jawab({ success: false, message: 'Perintah tidak dikenal.' });
  } catch (err) {
    return jawab({ success: false, message: String(err && err.message ? err.message : err) });
  }
}

function doGet() {
  return jawab({ success: true, message: 'Script Drive HRIS aktif.' });
}

function folderUtama_() {
  const props = PropertiesService.getScriptProperties();
  const id = props.getProperty('FOLDER_UTAMA_ID');
  if (id) {
    try { return DriveApp.getFolderById(id); } catch (e) { /* folder terhapus: buat ulang */ }
  }
  const folder = DriveApp.createFolder(NAMA_FOLDER_UTAMA);
  props.setProperty('FOLDER_UTAMA_ID', folder.getId());
  return folder;
}

function subFolder_(parent, nama) {
  const it = parent.getFoldersByName(nama);
  return it.hasNext() ? it.next() : parent.createFolder(nama);
}

function jawab(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
