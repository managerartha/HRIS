<?php
/**
 * Kontrak kerja digital
 * - HR membuat kontrak dari template -> karyawan membaca & tanda tangan di HRIS
 * - Tanda tangan Direktur (disimpan sekali di Pengaturan Kontrak) diterapkan otomatis
 * - PDF final dikirim ke Google Drive pribadi HR melalui Google Apps Script (hanya bisa MENULIS ke Drive)
 * - Pengingat H-30 sebelum kontrak habis + formulir evaluasi (Marketing: penilai yang ditunjuk, lainnya Admin)
 */

require_once __DIR__ . '/fpdf/fpdf.php';

const CONTRACT_REMIND_DAYS = 30;
const CONTRACT_EVAL_ASPECTS = [
    'DISIPLIN' => 'Kedisiplinan & Kehadiran',
    'KUALITAS' => 'Kualitas Kerja',
    'TARGET' => 'Pencapaian Target / KPI',
    'SIKAP' => 'Sikap & Perilaku',
    'KERJASAMA' => 'Kerja Sama Tim',
    'INISIATIF' => 'Inisiatif & Tanggung Jawab',
];
const CONTRACT_SCORE_LABELS = [1 => 'Sangat Kurang', 2 => 'Kurang', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat Baik'];
const CONTRACT_RECS = [
    'PERPANJANG' => 'Perpanjang Kontrak',
    'ANGKAT_TETAP' => 'Angkat Karyawan Tetap',
    'TIDAK_DIPERPANJANG' => 'Tidak Diperpanjang',
];
const CONTRACT_DEFAULT_LOGO = 'https://arthasafetyindonesia.co.id/landing/assets/images/home/logo_artha.png';

const CONTRACT_DEFAULT_TEMPLATE = <<<'TPL'
= SURAT PERJANJIAN KERJA {{KE_HURUF}}
= NO. {{NOMOR}}

Yang bertanda tangan dibawah ini :
- 1. Nama | {{NAMA_DIREKTUR}}
- Jabatan | {{JABATAN_DIREKTUR}}
- Alamat | Jl. Wahid Hasyim no 176A. Kp. Widoro, Ngropoh, Condongcatur, Depok, Sleman
> Dalam hal ini bertindak atas nama Direksi PT ARTHA SAFETY INDONESIA yang berkedudukan di Ruko De Mercy Square No. 8, Jl. Kapten Haryadi Kompleks Merapi Regency, Sardonoharjo, Ngaglik, Sleman, Yogyakarta dan selanjutnya disebut **PIHAK PERTAMA**

- 2. Nama | {{NAMA}}
- Alamat | {{ALAMAT}}
- Tempat tanggal lahir | {{TTL}}
- Jenis Kelamin | {{JENIS_KELAMIN}}
- No KTP | {{NO_KTP}}
- No HP | {{NO_HP}}
> Dalam hal ini bertindak untuk dan atas nama pribadi dan selanjutnya disebut **PIHAK KEDUA**

= PASAL 1
= MASA KERJA
## Ayat 1
> **PIHAK PERTAMA** menyatakan {{KALIMAT_MENERIMA}} **PIHAK KEDUA** sebagai karyawan dengan status {{STATUS_KERJA}} di perusahaan PT ARTHA SAFETY INDONESIA yang berkedudukan di Ruko De Mercy Square No. 8 dan dengan ini **PIHAK KEDUA** menyatakan kesediaannya.
## Ayat 2
> {{KALIMAT_MASA_KERJA}}

= PASAL 2
= TATA TERTIB DAN PERATURAN PERUSAHAAN
## Ayat 1
> **PIHAK KEDUA** menyatakan bersedia untuk mematuhi dan menaati seluruh ketentuan, kebijakan, serta tata tertib kerja yang berlaku di lingkungan PT Artha Safety Indonesia, sebagaimana tercantum dalam Peraturan Perusahaan yang ditetapkan oleh **PIHAK PERTAMA** dan/atau kebijakan internal lain yang diberlakukan oleh perusahaan
## Ayat 2
> **PIHAK KEDUA** memahami bahwa Peraturan Perusahaan sebagaimana dimaksud pada Ayat (1) menjadi acuan dalam pelaksanaan hak, kewajiban, serta penerapan sanksi bagi karyawan selama masa kerja
## Ayat 3
> Setiap pelanggaran terhadap ketentuan Peraturan Perusahaan dan/atau kebijakan internal perusahaan dapat dikenakan tindakan disiplin kepada **PIHAK KEDUA** berupa:
1. Teguran lisan atau tertulis
2. Skorsing sementara
3. Pemutusan Hubungan Kerja (PHK) dan/atau
4. Bentuk sanksi lainnya, sesuai dengan tingkat pelanggaran serta mengacu pada ketentuan peraturan perundang-undangan yang berlaku

= PASAL 3
= JAM KERJA
## Ayat 1
1. Jam kerja adalah jam 08.30-16.00 WIB pada hari Senin sampai dengan Jumat dan jam 08.30-12.00 WIB pada hari Sabtu.
2. Keterlambatan atas musibah atau diluar kendali diperbolehkan dengan terlebih dahulu menyampaikan izin.
3. Keterlambatan yang disengaja dan tanpa izin akan dicatat sebagai salah satu penilaian kinerja.
4. Sanksi denda sebesar Rp 50.000,- (lima puluh ribu rupiah) apabila **PIHAK KEDUA** mangkir atau menyengaja untuk tidak hadir tanpa keterangan yang jelas.
## Ayat 2
1. Waktu istirahat adalah pada hari Senin s.d Kamis yang ditetapkan selama 1 (satu) jam pada pukul 12.00 WIB (dua belas) sampai dengan pukul 13.00 WIB (tiga belas).
2. Waktu istirahat khusus hari Jumat adalah pada pukul 11.30 WIB (sebelas tiga puluh) sampai dengan pukul 13.00 WIB (tiga belas).

= PASAL 4
= PENEMPATAN, TUGAS DAN TANGGUNG JAWAB
## Ayat 1
> **PIHAK KEDUA** dipekerjakan dan ditempatkan sebagai {{JABATAN}} di lingkungan PT Artha Safety Indonesia, dengan tugas, wewenang, dan tanggung jawab sebagaimana ditetapkan oleh **PIHAK PERTAMA** sesuai dengan struktur organisasi perusahaan.
## Ayat 2
> Dalam menjalankan jabatannya, **PIHAK KEDUA** wajib melaksanakan pekerjaan sesuai dengan uraian jabatan (job description), Standar Operasional Prosedur (SOP), serta Key Performance Indicator (KPI) yang ditetapkan dan/atau diperbarui oleh **PIHAK PERTAMA** dari waktu ke waktu.
## Ayat 3
> **PIHAK PERTAMA** berhak menugaskan **PIHAK KEDUA** untuk melaksanakan tugas tambahan, penyesuaian ruang lingkup pekerjaan, atau penempatan kerja lainnya yang masih berada dalam lingkungan perusahaan, sepanjang:
1. Masih sesuai dengan kompetensi, keahlian, dan pengalaman **PIHAK KEDUA**
2. Tidak bertentangan dengan ketentuan peraturan perundang-undangan yang berlaku.
## Ayat 4
> **PIHAK KEDUA** memahami dan menyetujui bahwa perubahan, penyesuaian, atau pembaruan terhadap **SOP, KPI, dan kebijakan kerja** merupakan bagian dari kebutuhan operasional perusahaan dan menjadi dasar evaluasi kinerja **PIHAK KEDUA**

= PASAL 5
= GAJI POKOK
## Ayat 1
> **PIHAK PERTAMA** harus memberikan gaji pokok kepada **PIHAK KEDUA** sebesar {{GAJI}} ({{GAJI_TERBILANG}}) yang akan dibayarkan setiap bulan oleh **PIHAK PERTAMA** pada tanggal 1 (satu) awal bulan berikutnya.
## Ayat 2
> Kenaikan gaji akan di berikan kepada **PIHAK KEDUA** oleh **PIHAK PERTAMA** setiap satu tahun sekali pada saat perpanjangan kontrak.

= PASAL 6
= HAK KARYAWAN
## Ayat 1
> **PIHAK KEDUA** berhak mendapatkan hak karyawan selama bekerja di Perusahaan dengan mendapatkan :
a. BPJS Kesehatan dan BPJS Ketenagakerjaan
b. Tunjangan Hari Raya (THR) sebesar 1 bulan gaji
## Ayat 2
> **PIHAK PERTAMA** harus memenuhi hak karyawan tersebut kepada **PIHAK KEDUA** selama berlakunya ikatan perjanjian kerja

= PASAL 7
= KERJA RANGKAP
## Ayat 1
> Selama masa berlakunya ikatan perjanjian ini **PIHAK KEDUA** tidak dibenarkan untuk melakukan pekerjaan di perusahaan lain manapun juga dengan mengemukakan dalih atau alasan apapun juga.
## Ayat 2
> Pelanggaran yang dilakukan **PIHAK KEDUA** akan dapat bagi **PIHAK PERTAMA** untuk menjatuhkan sanksi sesuai Pasal 2 Ayat 3 perjanjian ini terhadapnya.

= PASAL 8
= PENYELESAIAN PERSELISIHAN
## Ayat 1
> Apabila terjadi perselisihan antara kedua belah pihak, akan diselesaikan secara musyawarah untuk mencapai mufakat.
## Ayat 2
> Apabila dengan cara Ayat 1 pasal ini tidak tercapai kata sepakat, maka kedua belah pihak sepakat untuk menyelesaikan permasalahan tersebut dilakukan melalui prosedur hukum.

= PASAL 9
= PENUTUP
> Demikian perjanjian ini dibuat, disetujui dan ditandatangani secara elektronik oleh kedua belah pihak melalui sistem HRIS PT Artha Safety Indonesia dan berkekuatan hukum yang sama. Satu salinan dipegang oleh **PIHAK PERTAMA** dan lainnya untuk **PIHAK KEDUA**.
-- Dibuat di | {{TEMPAT_DIBUAT}}
-- Tanggal | {{TANGGAL_DIBUAT}}
TPL;

/* ================================================================== */
/* Konfigurasi                                                          */
/* ================================================================== */

function ccfg(string $key, string $default = ''): string
{
    $v = q_val('SELECT cfg_value FROM contract_config WHERE cfg_key = ?', [$key]);
    return ($v === null || $v === '') ? $default : (string)$v;
}

function ccfg_set(string $key, string $value): void
{
    q('INSERT INTO contract_config (cfg_key, cfg_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE cfg_value = VALUES(cfg_value)', [$key, $value]);
}

function contract_template(): string
{
    return ccfg('TEMPLATE', CONTRACT_DEFAULT_TEMPLATE);
}

function contract_dir_name(): string
{
    $s = get_settings();
    return ccfg('DIR_NAME', trim((string)($s['LEADER_NAME'] ?? '')) ?: 'Saut Reynald Ricardo Simbolon');
}

function contract_evaluators(): array
{
    $m = json_decode(ccfg('EVALUATORS', '{}'), true);
    return is_array($m) ? $m : [];
}

/** Emp ID penilai evaluasi untuk karyawan ini ('' = Admin HR). */
function contract_evaluator_for(array $emp): string
{
    $id = (string)(contract_evaluators()[mb_strtolower(trim((string)($emp['department'] ?? '')))] ?? '');
    if ($id === '' || $id === $emp['emp_id']) return '';
    $u = q_one('SELECT emp_id FROM users WHERE emp_id = ? AND is_active = 1', [$id]);
    return $u ? $id : '';
}

function contract_can_evaluate(array $me, array $c): bool
{
    if ($me['role'] === 'ADMIN') return true;
    $emp = q_one('SELECT * FROM users WHERE emp_id = ?', [$c['emp_id']]);
    return $emp && contract_evaluator_for($emp) === $me['emp_id'];
}

/* ================================================================== */
/* Teks: terbilang, tanggal, placeholder                                */
/* ================================================================== */

function terbilang(int $n): string
{
    $a = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    if ($n < 12) $r = $a[$n];
    elseif ($n < 20) $r = terbilang($n - 10) . ' belas';
    elseif ($n < 100) $r = terbilang(intdiv($n, 10)) . ' puluh ' . terbilang($n % 10);
    elseif ($n < 200) $r = 'seratus ' . terbilang($n - 100);
    elseif ($n < 1000) $r = terbilang(intdiv($n, 100)) . ' ratus ' . terbilang($n % 100);
    elseif ($n < 2000) $r = 'seribu ' . terbilang($n - 1000);
    elseif ($n < 1000000) $r = terbilang(intdiv($n, 1000)) . ' ribu ' . terbilang($n % 1000);
    elseif ($n < 1000000000) $r = terbilang(intdiv($n, 1000000)) . ' juta ' . terbilang($n % 1000000);
    else $r = terbilang(intdiv($n, 1000000000)) . ' miliar ' . terbilang($n % 1000000000);
    return trim(preg_replace('/\s+/', ' ', $r));
}

function date_long_id(?string $ymd): string
{
    if (!$ymd) return '-';
    $t = strtotime($ymd);
    return (int)date('j', $t) . ' ' . MONTH_NAMES_ID[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
}

function ordinal_id(int $n): string
{
    $w = [1 => 'PERTAMA', 2 => 'KEDUA', 3 => 'KETIGA', 4 => 'KEEMPAT', 5 => 'KELIMA', 6 => 'KEENAM', 7 => 'KETUJUH',
        8 => 'KEDELAPAN', 9 => 'KESEMBILAN', 10 => 'KESEPULUH'];
    return $w[$n] ?? ('KE-' . $n);
}

function roman_month(int $m): string
{
    return ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$m - 1] ?? (string)$m;
}

/** "1 (satu) tahun", "6 (enam) bulan", atau jumlah hari. */
function contract_duration_text(?string $start, ?string $end): string
{
    if (!$start || !$end) return '-';
    for ($n = 1; $n <= 120; $n++) {
        $cand = date('Y-m-d', strtotime($start . " +$n months"));
        if ($cand === $end || date('Y-m-d', strtotime($cand . ' -1 day')) === $end) {
            if ($n % 12 === 0) return ($n / 12) . ' (' . terbilang($n / 12) . ') tahun';
            return $n . ' (' . terbilang($n) . ') bulan';
        }
    }
    $days = (int)round((strtotime($end) - strtotime($start)) / 86400) + 1;
    return $days . ' (' . terbilang(max(0, $days)) . ') hari';
}

function contract_placeholders(array $c): array
{
    $seq = max(1, (int)$c['seq']);
    $isPkwt = ($c['contract_type'] ?? 'PKWT') !== 'PKWTT';
    $salary = (int)$c['salary'];
    $start = date_long_id($c['start_date']);
    $end = date_long_id($c['end_date']);
    return [
        'NOMOR' => $c['contract_no'] ?: '-',
        'KE' => (string)$seq,
        'KE_HURUF' => ordinal_id($seq),
        'NAMA' => $c['full_name'],
        'ALAMAT' => $c['address'] ?: '-',
        'TTL' => $c['birth_place_date'] ?: '-',
        'JENIS_KELAMIN' => $c['gender'] ?: '-',
        'NO_KTP' => $c['ktp'] ?: '-',
        'NO_HP' => $c['phone'] ?: '-',
        'JABATAN' => $c['position'] ?: '-',
        'GAJI' => 'Rp ' . number_format($salary, 0, ',', '.') . ',-',
        'GAJI_TERBILANG' => terbilang($salary) . ' rupiah',
        'TANGGAL_MULAI' => $start,
        'TANGGAL_SELESAI' => $isPkwt ? $end : '-',
        'DURASI' => $isPkwt ? contract_duration_text($c['start_date'], $c['end_date']) : 'tidak tertentu',
        'STATUS_KERJA' => $isPkwt ? 'PKWT (Perjanjian Kerja Waktu Tertentu)' : 'PKWTT (Perjanjian Kerja Waktu Tidak Tertentu / Karyawan Tetap)',
        'KALIMAT_MENERIMA' => $seq > 1 ? 'melanjutkan menerima' : 'menerima',
        'KALIMAT_MASA_KERJA' => $isPkwt
            ? 'Perjanjian kerja ' . ($seq > 1 ? 'ke-' . $seq . ' ' : '') . 'ini berlaku untuk jangka waktu '
                . contract_duration_text($c['start_date'], $c['end_date']) . ', terhitung sejak tanggal **' . $start . '** sampai dengan **' . $end . '**'
            : 'Perjanjian kerja ini berlaku sejak tanggal **' . $start . '** untuk waktu tidak tertentu (karyawan tetap).',
        'NAMA_DIREKTUR' => $c['dir_name'] ?: contract_dir_name(),
        'JABATAN_DIREKTUR' => $c['dir_title'] ?: ccfg('DIR_TITLE', 'Direktur Utama'),
        'TEMPAT_DIBUAT' => $c['sign_place'] ?: 'Sleman',
        'TANGGAL_DIBUAT' => date_long_id($c['doc_date'] ?: date('Y-m-d')),
    ];
}

function contract_filled_body(array $c): string
{
    $map = [];
    foreach (contract_placeholders($c) as $k => $v) $map['{{' . $k . '}}'] = $v;
    return strtr((string)($c['body'] ?: contract_template()), $map);
}

function suggest_contract_no(string $empId, string $docDate): string
{
    $year = (int)substr($docDate, 0, 4);
    $n = (int)q_val("SELECT COUNT(*) FROM contracts WHERE is_legacy = 0 AND status <> 'BATAL' AND YEAR(doc_date) = ?", [$year]) + 1;
    $empNum = (int)preg_replace('/\D/', '', $empId);
    return sprintf('%02d/%03d/SPK/PT-ARSINDO/%s/%d', $n, $empNum, roman_month((int)substr($docDate, 5, 2)), $year);
}

/* ================================================================== */
/* PDF                                                                  */
/* ================================================================== */

function pdf_txt(string $s): string
{
    $s = strtr($s, ['–' => '-', '—' => '-', '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '…' => '...', '•' => '-']);
    $out = function_exists('iconv') ? @iconv('UTF-8', 'windows-1252//TRANSLIT', $s) : false;
    return $out === false ? mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8') : $out;
}

/** Folder privat (di luar public_html) untuk cache logo. */
function contract_private_dir(): string
{
    $dir = dirname(__DIR__, 2) . '/hris_kontrak';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    if (!is_dir($dir) || !is_writable($dir)) {
        $dir = sys_get_temp_dir() . '/hris_kontrak';
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
    }
    return $dir;
}

/** Ubah gambar (data URL / bytes) menjadi file JPG berlatar putih untuk FPDF. Mengembalikan [path, w, h] atau null. */
function image_to_jpg_file(string $bytes): ?array
{
    if ($bytes === '' || !function_exists('imagecreatefromstring')) return null;
    $src = @imagecreatefromstring($bytes);
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src);
    $dst = imagecreatetruecolor($w, $h);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
    $path = tempnam(sys_get_temp_dir(), 'hrisimg') . '.jpg';
    imagejpeg($dst, $path, 92);
    imagedestroy($src); imagedestroy($dst);
    return [$path, $w, $h];
}

function data_url_bytes(?string $dataUrl): string
{
    if (!$dataUrl || !preg_match('#^data:image/(png|jpe?g|webp);base64,#i', $dataUrl)) return '';
    return (string)base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);
}

function contract_logo(): ?array
{
    $url = trim(ccfg('LOGO_URL', ''));
    $bundled = __DIR__ . '/assets/logo-kontrak.jpg';
    if (($url === '' || $url === CONTRACT_DEFAULT_LOGO) && is_file($bundled) && ($sz = @getimagesize($bundled))) {
        return [$bundled, $sz[0], $sz[1]];
    }
    if ($url === '') $url = CONTRACT_DEFAULT_LOGO;
    $dir = contract_private_dir();
    $file = $dir . '/logo-' . substr(md5($url), 0, 10) . '.jpg';
    $fail = $dir . '/logo-' . substr(md5($url), 0, 10) . '.fail';
    if (is_file($file) && ($sz = @getimagesize($file))) return [$file, $sz[0], $sz[1]];
    if (is_file($fail) && filemtime($fail) > time() - 86400) return null; // jangan coba unduh berulang-ulang
    $bytes = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5]);
        $bytes = (string)curl_exec($ch);
        if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) $bytes = '';
        curl_close($ch);
    }
    $img = $bytes !== '' ? image_to_jpg_file($bytes) : null;
    if (!$img) { @touch($fail); return null; }
    @rename($img[0], $file);
    return [$file, $img[1], $img[2]];
}

class HrisContractPdf extends FPDF
{
    public $logo = null;
    public $draftLabel = '';
    public $lm = 25.0;
    public $cw = 165.0; // lebar isi (A4 210 - 25 - 20)

    function Header()
    {
        $y = 10;
        if ($this->logo) {
            // jaga proporsi asli logo (tidak gepeng)
            $ratio = $this->logo[1] / max(1, $this->logo[2]);
            $h = 11; $w = $h * $ratio;
            if ($w > 75) { $w = 75; $h = $w / $ratio; }
            $this->Image($this->logo[0], 20, $y + (11 - $h) / 2, $w, $h);
        } else {
            $this->SetXY(20, $y + 1);
            $this->SetFont('Helvetica', 'B', 13); $this->SetTextColor(22, 36, 71);
            $this->Cell(90, 6, 'ARTHA SAFETY INDONESIA', 0, 2);
            $this->SetFont('Helvetica', '', 8); $this->SetTextColor(100, 116, 139);
            $this->Cell(90, 4, 'Empowering Safety Champions', 0, 0);
        }
        $this->SetFont('Helvetica', '', 8); $this->SetTextColor(71, 85, 105);
        $this->SetXY(120, $y + 3); $this->Cell(70, 5, 'www.arthasafetyindonesia.co.id', 0, 0, 'R');
        $this->SetDrawColor(148, 163, 184); $this->SetLineWidth(0.3);
        $this->Line(20, $y + 16, 190, $y + 16);
        if ($this->draftLabel !== '') {
            $this->SetXY(20, $y + 17.5); $this->SetFont('Helvetica', 'B', 8); $this->SetTextColor(220, 38, 38);
            $this->Cell(170, 4, pdf_txt($this->draftLabel), 0, 0, 'C');
        }
        $this->SetTextColor(0, 0, 0);
        $this->SetXY($this->lm, 34);
    }

    /** Ikon kecil kotak hijau toska di footer: 'phone' | 'pin' | 'web'. */
    function footIcon(float $x, float $y, string $kind): void
    {
        $this->SetFillColor(45, 212, 191);
        $this->Rect($x, $y, 4.2, 4.2, 'F');
        $this->SetFillColor(255, 255, 255); $this->SetDrawColor(255, 255, 255); $this->SetLineWidth(0.3);
        $cx = $x + 2.1; $cy = $y + 2.1;
        if ($kind === 'phone') {
            $this->Rect($cx - 0.8, $cy - 1.4, 1.6, 2.8, 'D');
            $this->Rect($cx - 0.25, $cy + 0.85, 0.5, 0.3, 'F');
        } elseif ($kind === 'pin') {
            $this->Ellipse($cx, $cy - 0.4, 1.0, 1.0, 'F');
            $this->Line($cx - 0.6, $cy + 0.1, $cx, $cy + 1.6); $this->Line($cx + 0.6, $cy + 0.1, $cx, $cy + 1.6);
        } else {
            $this->Ellipse($cx, $cy, 1.4, 1.4, 'D');
            $this->Line($cx - 1.4, $cy, $cx + 1.4, $cy);
            $this->Ellipse($cx, $cy, 0.6, 1.4, 'D');
        }
    }

    function Ellipse(float $x, float $y, float $rx, float $ry, string $style = 'D'): void
    {
        $op = $style === 'F' ? 'f' : ($style === 'FD' || $style === 'DF' ? 'B' : 'S');
        $lx = 4 / 3 * (M_SQRT2 - 1) * $rx; $ly = 4 / 3 * (M_SQRT2 - 1) * $ry;
        $k = $this->k; $h = $this->h;
        $this->_out(sprintf('%.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c', ($x + $rx) * $k, ($h - $y) * $k,
            ($x + $rx) * $k, ($h - ($y - $ly)) * $k, ($x + $lx) * $k, ($h - ($y - $ry)) * $k, $x * $k, ($h - ($y - $ry)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', ($x - $lx) * $k, ($h - ($y - $ry)) * $k,
            ($x - $rx) * $k, ($h - ($y - $ly)) * $k, ($x - $rx) * $k, ($h - $y) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', ($x - $rx) * $k, ($h - ($y + $ly)) * $k,
            ($x - $lx) * $k, ($h - ($y + $ry)) * $k, $x * $k, ($h - ($y + $ry)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c %s', ($x + $lx) * $k, ($h - ($y + $ry)) * $k,
            ($x + $rx) * $k, ($h - ($y + $ly)) * $k, ($x + $rx) * $k, ($h - $y) * $k, $op));
    }

    function Footer()
    {
        $tx = 184; // teks rata kanan sampai x=184, ikon di x=185.8
        $this->SetTextColor(51, 65, 85);
        $groups = [
            ['phone', ['0812-6363-6376']],
            ['pin', ['Ruko De Mercy Square No R8. JL Kapten Haryadi Komp.', 'Merapi Regency Sardonoharjo, Ngaglik, Sleman Yogyakarta']],
            ['web', ['www.arthasafetyindonesia.co.id', 'info@arthasafetyindonesia.co.id']],
        ];
        $y = 297 - 37;
        foreach ($groups as [$icon, $lines]) {
            $blockH = count($lines) * 3.4;
            $this->footIcon($tx + 1.8, $y + ($blockH - 4.2) / 2, $icon);
            foreach ($lines as $i => $l) {
                $this->SetFont('Helvetica', '', 7.2);
                $this->SetTextColor($icon === 'web' && $i === 0 ? 37 : 51, $icon === 'web' && $i === 0 ? 99 : 65, $icon === 'web' && $i === 0 ? 235 : 85);
                $this->SetXY(90, $y); $this->Cell($tx - 90, 3.4, $l, 0, 0, 'R');
                $y += 3.4;
            }
            $y += 1.4;
        }
        // pita warna bawah (biru muda -> hijau toska), selebar halaman seperti kop asli
        $steps = 40; $top = 297 - 11; $bw = 210 / $steps;
        for ($i = 0; $i < $steps; $i++) {
            $t = $i / ($steps - 1);
            $this->SetFillColor((int)(96 + (94 - 96) * $t), (int)(165 + (234 - 165) * $t), (int)(250 + (212 - 250) * $t));
            $this->Rect($i * $bw, $top, $bw + 0.2, 5, 'F');
        }
        $this->SetXY(20, 297 - 5.5); $this->SetFont('Helvetica', '', 7); $this->SetTextColor(148, 163, 184);
        $this->Cell(170, 4, 'Halaman ' . $this->PageNo() . ' dari {nb}', 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }

    function bottomLimit(): float { return 297 - 40; }

    function ensureSpace(float $h): void
    {
        if ($this->GetY() + $h > $this->bottomLimit()) $this->AddPage();
    }

    /** Teks dengan **tebal** sebaris, rata kiri-kanan (J), kiri (L) atau tengah (C). */
    function rich(float $x, float $w, string $text, string $align = 'J', float $lh = 6.4, float $size = 11.5): void
    {
        // "kata" = gabungan potongan tanpa spasi (mis. **KEDUA** + "." tetap satu kata)
        $words = [];
        $pendingSpace = false;
        foreach (explode('**', $text) as $i => $part) {
            $bold = $i % 2 === 1;
            preg_match_all('/\s+|[^\s]+/u', $part, $m);
            foreach ($m[0] as $chunk) {
                if (trim($chunk) === '') { $pendingSpace = true; continue; }
                $this->SetFont('Times', $bold ? 'B' : '', $size);
                $t = pdf_txt($chunk);
                $piece = ['t' => $t, 'b' => $bold, 'w' => $this->GetStringWidth($t)];
                if ($words && !$pendingSpace) {
                    $words[count($words) - 1]['p'][] = $piece;
                    $words[count($words) - 1]['w'] += $piece['w'];
                } else {
                    $words[] = ['p' => [$piece], 'w' => $piece['w'], 's' => (bool)$words];
                }
                $pendingSpace = false;
            }
        }
        if (!$words) { $this->ensureSpace($lh); $this->Ln($lh); return; }
        $this->SetFont('Times', '', $size);
        $space = $this->GetStringWidth(' ');
        $lines = []; $cur = []; $curW = 0.0;
        foreach ($words as $wd) {
            $add = ($cur ? $space : 0) + $wd['w'];
            if ($cur && $curW + $add > $w) { $lines[] = [$cur, $curW]; $cur = []; $curW = 0.0; $add = $wd['w']; }
            $cur[] = $wd; $curW += $add;
        }
        if ($cur) $lines[] = [$cur, $curW];
        $n = count($lines);
        foreach ($lines as $li => [$ln, $lw]) {
            $this->ensureSpace($lh);
            $y = $this->GetY();
            $gaps = count($ln) - 1;
            $extra = ($align === 'J' && $li < $n - 1 && $gaps > 0) ? ($w - $lw) / $gaps : 0;
            $cx = $x + ($align === 'C' ? ($w - $lw) / 2 : 0);
            foreach ($ln as $k => $wd) {
                if ($k > 0) $cx += $space + $extra;
                foreach ($wd['p'] as $pc) {
                    $this->SetFont('Times', $pc['b'] ? 'B' : '', $size);
                    $this->SetXY($cx, $y);
                    $this->Cell($pc['w'], $lh, $pc['t'], 0, 0);
                    $cx += $pc['w'];
                }
            }
            $this->SetXY($this->lm, $y + $lh);
        }
    }

    /** Render isi kontrak (format sederhana, lihat Pengaturan Kontrak). */
    function body(string $text): void
    {
        $lm = $this->lm; $right = $lm + $this->cw;
        $prevHeading = false;
        foreach (preg_split('/\r\n|\n|\r/', $text) as $raw) {
            $line = rtrim($raw);
            $t = trim($line);
            if ($t === '') { $this->Ln(2.5); continue; }
            if (strtoupper($t) === '[[HALAMAN BARU]]') { $this->AddPage(); continue; }
            $isHeading = str_starts_with($t, '= ');
            if ($isHeading) {
                // judul pasal jangan tertinggal sendirian di bawah halaman
                $this->ensureSpace($prevHeading ? 20 : 34);
                $this->rich($lm, $this->cw, '**' . str_replace('**', '', substr($t, 2)) . '**', 'C', 6.2, 12);
            } elseif (str_starts_with($t, '## ')) {
                $this->ensureSpace(13);
                $this->rich($lm, $this->cw, '**' . str_replace('**', '', substr($t, 3)) . '**', 'L');
            } elseif (preg_match('/^(--?)\s+(.*?)\s*\|\s*(.*)$/', $t, $m)) {
                $party = $m[1] === '-';
                $label = $m[2];
                $num = '';
                if (preg_match('/^(\d+\.)\s+(.*)$/', $label, $mm)) { $num = $mm[1]; $label = $mm[2]; }
                $labelX = $party ? $lm + 12 : $lm + 15;
                $colonX = $party ? $lm + 52 : $lm + 40;
                $y = $this->GetY();
                $this->ensureSpace(6.4);
                $y = $this->GetY();
                $this->SetFont('Times', '', 11.5);
                if ($num !== '') { $this->SetXY($lm + 5, $y); $this->Cell(7, 6.4, $num); }
                $this->SetXY($labelX, $y); $this->Cell($colonX - $labelX, 6.4, pdf_txt($label));
                $this->SetXY($colonX, $y); $this->Cell(3, 6.4, ':');
                $this->SetY($y);
                $this->rich($colonX + 3, $right - $colonX - 3, $m[3], 'L');
            } elseif (str_starts_with($t, '> ')) {
                $this->rich($lm + 15, $this->cw - 15, substr($t, 2), 'J');
            } elseif (preg_match('/^(\d+|[a-zA-Z])\.\s+(.*)$/', $t, $m)) {
                $this->ensureSpace(6.4);
                $y = $this->GetY();
                $this->SetFont('Times', '', 11.5);
                $this->SetXY($lm + 18, $y); $this->Cell(7, 6.4, $m[1] . '.');
                $this->SetY($y);
                $this->rich($lm + 25, $this->cw - 25, $m[2], 'J');
            } else {
                $this->rich($lm, $this->cw, $t, 'J');
            }
            $prevHeading = $isHeading;
        }
    }

    function signatureBlock(array $c, bool $final): void
    {
        $this->ensureSpace(66);
        $this->Ln(6);
        $y = $this->GetY();
        $colW = $this->cw / 2;
        $cols = [
            ['PIHAK PERTAMA', $c['dir_signature'] ?? '', $c['dir_name'] ?: contract_dir_name(), $c['dir_title'] ?: 'Direktur Utama', ''],
            ['PIHAK KEDUA', $c['emp_signature'] ?? '', $c['full_name'], '', $c['emp_signed_at'] ? 'Ditandatangani elektronik ' . date('d/m/Y H:i', strtotime($c['emp_signed_at'])) . ' WIB' : ''],
        ];
        foreach ($cols as $i => [$title, $sig, $name, $role, $note]) {
            $x = $this->lm + $i * $colW;
            $this->SetFont('Times', 'B', 11.5);
            $this->SetXY($x, $y); $this->Cell($colW, 6, $title, 0, 0, 'C');
            $img = ($final || $i === 0) ? image_to_jpg_file(data_url_bytes($sig)) : null;
            if ($img && ($final || $i === 0) && $sig) {
                $maxW = 50; $maxH = 24;
                $w = $maxW; $h = $w * $img[2] / max(1, $img[1]);
                if ($h > $maxH) { $h = $maxH; $w = $h * $img[1] / max(1, $img[2]); }
                $this->Image($img[0], $x + ($colW - $w) / 2, $y + 8 + ($maxH - $h) / 2, $w, $h);
                @unlink($img[0]);
            } else {
                $this->SetFont('Helvetica', '', 8); $this->SetTextColor(148, 163, 184);
                $this->SetXY($x, $y + 16); $this->Cell($colW, 5, '(belum ditandatangani)', 0, 0, 'C');
                $this->SetTextColor(0, 0, 0);
            }
            $this->SetFont('Times', 'B', 11.5);
            $this->SetXY($x, $y + 34); $this->Cell($colW, 6, pdf_txt('(' . $name . ')'), 0, 0, 'C');
            if ($role !== '') { $this->SetXY($x, $y + 40); $this->Cell($colW, 6, pdf_txt($role), 0, 0, 'C'); }
            if ($note !== '' && $final) {
                $this->SetFont('Helvetica', '', 7); $this->SetTextColor(100, 116, 139);
                $this->SetXY($x, $y + 40); $this->Cell($colW, 5, pdf_txt($note), 0, 0, 'C');
                $this->SetTextColor(0, 0, 0);
            }
        }
        $this->SetXY($this->lm, $y + 48);
    }

    /** Tabel 2 kolom sederhana (label | nilai). */
    function kvTable(array $rows, float $labelW = 52): void
    {
        foreach ($rows as [$k, $v]) {
            $this->ensureSpace(6);
            $y = $this->GetY();
            $this->SetFont('Helvetica', 'B', 9); $this->SetTextColor(71, 85, 105);
            $this->SetXY($this->lm, $y); $this->MultiCell($labelW, 5, pdf_txt($k), 0, 'L');
            $y1 = $this->GetY();
            $this->SetFont('Helvetica', '', 9); $this->SetTextColor(15, 23, 42);
            $this->SetXY($this->lm + $labelW, $y); $this->MultiCell($this->cw - $labelW, 5, pdf_txt((string)$v), 0, 'L');
            $this->SetY(max($y1, $this->GetY()) + 1);
            $this->SetX($this->lm);
        }
        $this->SetTextColor(0, 0, 0);
    }

    function verificationPage(array $c): void
    {
        $this->AddPage();
        $this->SetFont('Helvetica', 'B', 12);
        $this->SetX($this->lm); $this->Cell($this->cw, 8, 'LEMBAR VERIFIKASI TANDA TANGAN ELEKTRONIK', 0, 1, 'C');
        $this->Ln(3);
        $ua = (string)$c['emp_sign_ua'];
        $this->kvTable([
            ['Dokumen', 'Surat Perjanjian Kerja ' . ucfirst(strtolower(ordinal_id((int)$c['seq']))) . ' - ' . $c['full_name']],
            ['Nomor', $c['contract_no']],
            ['ID dokumen HRIS', $c['contract_id']],
            ['Kode verifikasi (SHA-256)', $c['doc_hash']],
        ]);
        $this->Ln(2);
        $this->SetFont('Helvetica', 'B', 10); $this->SetX($this->lm); $this->Cell($this->cw, 7, 'PIHAK KEDUA (Karyawan)', 0, 1);
        $this->kvTable([
            ['Nama', $c['full_name'] . ' (' . $c['emp_id'] . ')'],
            ['Waktu tanda tangan', $c['emp_signed_at'] ? date('d/m/Y H:i:s', strtotime($c['emp_signed_at'])) . ' WIB' : '-'],
            ['Metode', 'Login akun HRIS pribadi, menyetujui pernyataan "telah membaca dan menyetujui isi perjanjian", lalu tanda tangan digital pada layar'],
            ['Alamat IP', $c['emp_sign_ip'] ?: '-'],
            ['Perangkat', $ua !== '' ? mb_substr($ua, 0, 160) : '-'],
        ]);
        $this->Ln(2);
        $this->SetFont('Helvetica', 'B', 10); $this->SetX($this->lm); $this->Cell($this->cw, 7, 'PIHAK PERTAMA (Perusahaan)', 0, 1);
        $this->kvTable([
            ['Nama', ($c['dir_name'] ?: contract_dir_name()) . ' - ' . ($c['dir_title'] ?: 'Direktur Utama')],
            ['Tanda tangan', 'Spesimen tanda tangan elektronik Direktur yang tersimpan di HRIS, diterapkan pada dokumen yang diterbitkan oleh '
                . ($c['created_by'] ?: 'Admin HR') . ' pada ' . date('d/m/Y H:i', strtotime((string)$c['created_at'])) . ' WIB'],
        ]);
        $this->Ln(4);
        $this->SetFont('Helvetica', '', 8.5); $this->SetTextColor(71, 85, 105);
        $this->SetX($this->lm);
        $this->MultiCell($this->cw, 4.5, pdf_txt('Dokumen ini ditandatangani secara elektronik melalui sistem HRIS PT Artha Safety Indonesia. '
            . 'Tanda tangan elektronik memiliki kekuatan hukum dan akibat hukum yang sah sesuai Pasal 11 UU No. 11 Tahun 2008 tentang Informasi '
            . 'dan Transaksi Elektronik beserta perubahannya. Kode verifikasi di atas dihitung dari isi perjanjian dan tanda tangan; '
            . 'perubahan sekecil apa pun pada isi akan menghasilkan kode yang berbeda.'), 0, 'J');
        $this->SetTextColor(0, 0, 0);
    }
}

function contract_doc_hash(array $c): string
{
    return hash('sha256', json_encode([
        $c['contract_id'], $c['contract_no'], $c['emp_id'], contract_filled_body($c),
        hash('sha256', (string)$c['emp_signature']), hash('sha256', (string)$c['dir_signature']), $c['emp_signed_at'],
    ], JSON_UNESCAPED_UNICODE));
}

/** PDF kontrak. $final = sudah ditandatangani karyawan. */
function contract_pdf_bytes(array $c): string
{
    $final = $c['status'] === 'AKTIF' && !empty($c['emp_signed_at']);
    $pdf = new HrisContractPdf('P', 'mm', 'A4');
    $pdf->logo = contract_logo();
    $pdf->draftLabel = $final ? '' : 'DRAF - BELUM DITANDATANGANI KARYAWAN';
    $pdf->SetMargins(25, 34, 20);
    $pdf->SetAutoPageBreak(false);
    $pdf->AliasNbPages();
    $pdf->SetTitle('Perjanjian Kerja - ' . $c['full_name'], true);
    $pdf->SetAuthor('HRIS PT Artha Safety Indonesia', true);
    $pdf->AddPage();
    // Baris penutup "-- Dibuat di | ..." di akhir dicetak bersama blok tanda tangan (tidak terpisah halaman)
    $lines = preg_split('/\r\n|\n|\r/', rtrim(contract_filled_body($c)));
    $tail = [];
    while ($lines && preg_match('/^\s*--\s/', end($lines))) array_unshift($tail, array_pop($lines));
    $pdf->body(implode("\n", $lines));
    if ($tail) { $pdf->ensureSpace(72 + 6.4 * count($tail)); $pdf->body(implode("\n", $tail)); }
    $pdf->signatureBlock($c, $final);
    if ($final) $pdf->verificationPage($c);
    return $pdf->Output('S');
}

/* ================================================================== */
/* Google Drive (lewat Google Apps Script milik HR)                     */
/* ================================================================== */

function drive_configured(): bool
{
    return ccfg('DRIVE_URL') !== '' && ccfg('DRIVE_SECRET') !== '';
}

function drive_call(array $payload, ?string $url = null, ?string $secret = null): array
{
    $url = $url ?? ccfg('DRIVE_URL'); $secret = $secret ?? ccfg('DRIVE_SECRET');
    if ($url === '' || $secret === '') throw new ApiError('Google Drive belum dihubungkan (Pengaturan Kontrak).');
    if (!function_exists('curl_init')) throw new ApiError('Ekstensi cURL PHP tidak aktif di hosting.');
    $payload['secret'] = $secret;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_HTTPHEADER => ['Content-Type: text/plain;charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) throw new ApiError('Tidak bisa menghubungi Google Drive: ' . $err);
    $j = json_decode((string)$body, true);
    if (!is_array($j)) {
        throw new ApiError('Respons Google Drive tidak dikenali. Pastikan URL Web App benar dan aksesnya "Siapa saja" (Anyone).');
    }
    if (empty($j['success'])) throw new ApiError('Google Drive: ' . ($j['message'] ?? 'gagal menyimpan.'));
    return $j;
}

function contract_drive_folder(array $c): string
{
    return preg_replace('#[/\\\\]#', '-', $c['full_name'] . ' (' . $c['emp_id'] . ')');
}

/** Kirim PDF ke Drive. $kind: 'contract' | 'evaluation'. Gagal tidak membatalkan proses (bisa dikirim ulang). */
function contract_push_drive(array $c, string $kind): array
{
    $isEval = $kind === 'evaluation';
    try {
        $bytes = $isEval ? evaluation_pdf_bytes($c) : contract_pdf_bytes($c);
        $name = ($isEval ? 'Evaluasi ' : '') . contract_label($c) . ' - ' . $c['full_name']
            . ($isEval ? ' - ' . date('Y-m-d', strtotime((string)$c['eval_at'])) : ' - ' . preg_replace('#[/\\\\]#', '-', (string)$c['contract_no'])) . '.pdf';
        $res = drive_call(['action' => 'upload', 'folder' => contract_drive_folder($c), 'fileName' => $name,
            'mimeType' => 'application/pdf', 'base64' => base64_encode($bytes)]);
        if ($isEval) {
            q("UPDATE contracts SET eval_drive_file_id = ?, eval_drive_url = ?, drive_error = '' WHERE contract_id = ?",
                [(string)($res['fileId'] ?? ''), (string)($res['url'] ?? ''), $c['contract_id']]);
        } else {
            q("UPDATE contracts SET drive_file_id = ?, drive_url = ?, drive_error = '' WHERE contract_id = ?",
                [(string)($res['fileId'] ?? ''), (string)($res['url'] ?? ''), $c['contract_id']]);
        }
        return ['ok' => true, 'url' => (string)($res['url'] ?? '')];
    } catch (Throwable $e) {
        $msg = $e instanceof ApiError ? $e->getMessage() : 'Gagal membuat / mengirim PDF.';
        if (!$e instanceof ApiError) error_log('[HRIS kontrak] ' . $e->getMessage());
        q('UPDATE contracts SET drive_error = ? WHERE contract_id = ?', [mb_substr(($isEval ? '[Evaluasi] ' : '') . $msg, 0, 300), $c['contract_id']]);
        return ['ok' => false, 'message' => $msg];
    }
}

/* ================================================================== */
/* Evaluasi                                                             */
/* ================================================================== */

function contract_attendance_summary(string $empId, string $from, string $to): array
{
    $approved = "UPPER(status) IN ('APPROVED','DISETUJUI')";
    $lateReq = q_all("SELECT start_date, end_date FROM requests WHERE emp_id = ? AND LOWER(type) LIKE '%terlambat%' AND $approved", [$empId]);
    $hadir = (int)q_val('SELECT COUNT(DISTINCT date) FROM attendance WHERE emp_id = ? AND date BETWEEN ? AND ?', [$empId, $from, $to]);
    $late = 0; $excused = 0;
    foreach (q_all("SELECT DISTINCT date FROM attendance WHERE emp_id = ? AND status = 'TERLAMBAT' AND date BETWEEN ? AND ?", [$empId, $from, $to]) as $a) {
        if (date_covered_by($a['date'], $lateReq)) $excused++; else $late++;
    }
    $cuti = 0; $sakit = 0; $izin = 0; $pengganti = 0;
    foreach (q_all("SELECT type, start_date, end_date FROM requests WHERE emp_id = ? AND $approved AND start_date <= ? AND end_date >= ?", [$empId, $to, $from]) as $r) {
        $t = strtolower($r['type']);
        if (str_contains($t, 'terlambat') || str_contains($t, 'lembur') || str_contains($t, 'koreksi') || str_contains($t, 'tabung')) continue;
        $days = days_between(max($r['start_date'], $from), min($r['end_date'], $to));
        if (str_contains($t, 'cuti')) $cuti += $days;
        elseif (str_contains($t, 'sakit')) $sakit += $days;
        elseif (str_contains($t, 'pengganti')) $pengganti += $days;
        else $izin += $days;
    }
    return ['FROM' => $from, 'TO' => $to, 'HADIR' => $hadir, 'TELAT' => $late, 'TELAT_IZIN' => $excused,
        'CUTI' => $cuti, 'SAKIT' => $sakit, 'IZIN' => $izin, 'LIBUR_PENGGANTI' => $pengganti];
}

function evaluation_pdf_bytes(array $c): string
{
    $pdf = new HrisContractPdf('P', 'mm', 'A4');
    $pdf->logo = contract_logo();
    $pdf->SetMargins(25, 34, 20);
    $pdf->SetAutoPageBreak(false);
    $pdf->AliasNbPages();
    $pdf->SetTitle('Evaluasi Kontrak - ' . $c['full_name'], true);
    $pdf->AddPage();
    $pdf->SetFont('Helvetica', 'B', 13);
    $pdf->SetX($pdf->lm); $pdf->Cell($pdf->cw, 7, 'FORMULIR EVALUASI KARYAWAN KONTRAK', 0, 1, 'C');
    $pdf->Ln(3);
    $pdf->kvTable([
        ['Nama karyawan', $c['full_name'] . ' (' . $c['emp_id'] . ')'],
        ['Jabatan', $c['position'] ?: '-'],
        ['Kontrak', ($c['contract_type'] === 'PERCOBAAN' ? 'Masa Percobaan' : 'Ke-' . (int)$c['seq'] . ' (' . ($c['contract_type'] === 'PKWTT' ? 'PKWTT' : 'PKWT') . ')') . ($c['contract_no'] ? ' - No. ' . $c['contract_no'] : '')],
        ['Masa kontrak', date_long_id($c['start_date']) . ' s/d ' . date_long_id($c['end_date'])],
    ]);
    $att = json_decode((string)$c['eval_attendance'], true) ?: [];
    $pdf->Ln(2);
    $pdf->SetFont('Helvetica', 'B', 10); $pdf->SetX($pdf->lm);
    $pdf->Cell($pdf->cw, 7, pdf_txt('Rekap kehadiran (' . fmt_date($att['FROM'] ?? null) . ' - ' . fmt_date($att['TO'] ?? null) . ', dari data HRIS)'), 0, 1);
    $pdf->kvTable([
        ['Hari hadir', ($att['HADIR'] ?? 0) . ' hari'],
        ['Terlambat (tanpa izin)', ($att['TELAT'] ?? 0) . ' kali'],
        ['Terlambat dengan izin', ($att['TELAT_IZIN'] ?? 0) . ' kali'],
        ['Cuti', ($att['CUTI'] ?? 0) . ' hari'],
        ['Sakit', ($att['SAKIT'] ?? 0) . ' hari'],
        ['Izin lainnya', ($att['IZIN'] ?? 0) . ' hari'],
        ['Libur pengganti', ($att['LIBUR_PENGGANTI'] ?? 0) . ' hari'],
    ]);
    $pdf->Ln(2);
    $pdf->SetFont('Helvetica', 'B', 10); $pdf->SetX($pdf->lm); $pdf->Cell($pdf->cw, 7, 'Penilaian kinerja (1 = Sangat Kurang ... 5 = Sangat Baik)', 0, 1);
    $scores = json_decode((string)$c['eval_scores'], true) ?: [];
    $pdf->SetFont('Helvetica', 'B', 9); $pdf->SetFillColor(241, 245, 249);
    $pdf->SetX($pdf->lm);
    $pdf->Cell(95, 7, 'Aspek', 1, 0, 'L', true); $pdf->Cell(20, 7, 'Nilai', 1, 0, 'C', true); $pdf->Cell(50, 7, 'Keterangan', 1, 1, 'L', true);
    $pdf->SetFont('Helvetica', '', 9);
    $sum = 0; $cnt = 0;
    foreach (CONTRACT_EVAL_ASPECTS as $k => $label) {
        $v = (int)($scores[$k] ?? 0);
        if ($v > 0) { $sum += $v; $cnt++; }
        $pdf->SetX($pdf->lm);
        $pdf->Cell(95, 7, pdf_txt($label), 1); $pdf->Cell(20, 7, $v ?: '-', 1, 0, 'C'); $pdf->Cell(50, 7, pdf_txt(CONTRACT_SCORE_LABELS[$v] ?? '-'), 1, 1);
    }
    $pdf->SetFont('Helvetica', 'B', 9); $pdf->SetX($pdf->lm);
    $pdf->Cell(95, 7, 'Rata-rata', 1); $pdf->Cell(20, 7, $cnt ? number_format($sum / $cnt, 2, ',', '.') : '-', 1, 0, 'C'); $pdf->Cell(50, 7, '', 1, 1);
    $pdf->Ln(4);
    $pdf->kvTable([
        ['Rekomendasi', CONTRACT_RECS[$c['eval_recommendation']] ?? '-'],
        ['Catatan penilai', trim((string)$c['eval_notes']) !== '' ? $c['eval_notes'] : '-'],
        ['Dievaluasi oleh', $c['eval_by'] . ' (' . $c['eval_by_id'] . ')'],
        ['Tanggal evaluasi', $c['eval_at'] ? date('d/m/Y H:i', strtotime($c['eval_at'])) . ' WIB (dicatat elektronik di HRIS)' : '-'],
    ]);
    return $pdf->Output('S');
}

/* ================================================================== */
/* Data untuk tampilan                                                  */
/* ================================================================== */

/** "Masa Percobaan" atau "Kontrak ke-N". */
function contract_label(array $c): string
{
    return ($c['contract_type'] ?? '') === 'PERCOBAAN' ? 'Masa Percobaan' : 'Kontrak ke-' . (int)$c['seq'];
}

function contract_view_status(array $c): string
{
    if ($c['status'] === 'AKTIF' && $c['end_date'] && $c['end_date'] < date('Y-m-d')) return 'SELESAI';
    return $c['status'];
}

function contract_days_left(array $c): ?int
{
    if (!$c['end_date']) return null;
    return (int)round((strtotime($c['end_date']) - strtotime(date('Y-m-d'))) / 86400);
}

function out_contract(array $c, array $me, bool $full): array
{
    $o = [
        'CONTRACT_ID' => $c['contract_id'], 'EMP_ID' => $c['emp_id'], 'FULL_NAME' => $c['full_name'],
        'CONTRACT_NO' => $c['contract_no'], 'SEQ' => (int)$c['seq'], 'CONTRACT_TYPE' => $c['contract_type'],
        'START_DATE' => $c['start_date'], 'END_DATE' => $c['end_date'], 'POSITION' => $c['position'],
        'STATUS' => contract_view_status($c), 'IS_LEGACY' => (int)$c['is_legacy'] === 1,
        'DAYS_LEFT' => contract_days_left($c), 'EMP_SIGNED_AT' => $c['emp_signed_at'],
        'HAS_EVAL' => !empty($c['eval_at']), 'EVAL_RECOMMENDATION' => $c['eval_recommendation'],
        'EVAL_BY' => $c['eval_by'], 'EVAL_AT' => $c['eval_at'], 'RENEWED_BY' => $c['renewed_by'],
        'CREATED_AT' => $c['created_at'],
    ];
    if ($full) {
        $o += [
            'SALARY' => (int)$c['salary'], 'ADDRESS' => $c['address'], 'BIRTH_PLACE_DATE' => $c['birth_place_date'],
            'GENDER' => $c['gender'], 'KTP' => $c['ktp'], 'PHONE' => $c['phone'], 'BODY' => $c['body'],
            'SIGN_PLACE' => $c['sign_place'], 'DOC_DATE' => $c['doc_date'], 'DOC_HASH' => $c['doc_hash'],
            'FILLED_BODY' => $c['is_legacy'] ? '' : contract_filled_body($c),
        ];
    }
    if ($me['role'] === 'ADMIN') {
        $o += ['DRIVE_URL' => $c['drive_url'], 'EVAL_DRIVE_URL' => $c['eval_drive_url'], 'DRIVE_ERROR' => $c['drive_error'],
            'CREATED_BY' => $c['created_by'], 'EVAL_NOTES' => $c['eval_notes']];
    }
    if ($me['role'] === 'ADMIN' || contract_can_evaluate($me, $c)) {
        $o['EVAL_SCORES'] = json_decode((string)$c['eval_scores'], true) ?: null;
        $o['EVAL_NOTES'] = $c['eval_notes'];
        $o['CAN_EVALUATE'] = true;
    }
    return $o;
}

/** Kontrak terakhir yang menggantikan kontrak ini sudah ada? */
function contract_has_successor(array $c): bool
{
    if ($c['renewed_by'] !== '') {
        $n = q_one("SELECT status FROM contracts WHERE contract_id = ?", [$c['renewed_by']]);
        if ($n && $n['status'] !== 'BATAL') return true;
    }
    return (bool)q_val("SELECT 1 FROM contracts WHERE emp_id = ? AND contract_id <> ? AND status <> 'BATAL' AND start_date > ? LIMIT 1",
        [$c['emp_id'], $c['contract_id'], $c['start_date']]);
}

/**
 * Pengingat kontrak untuk dashboard (lonceng / kartu).
 * Sekalian mengirim email H-30 (sekali per kontrak) bila notifikasi email aktif.
 */
function contract_alerts(array $me): array
{
    $alerts = [];
    $isAdmin = $me['role'] === 'ADMIN';
    foreach (q_all("SELECT contract_id, contract_no, seq FROM contracts WHERE emp_id = ? AND status = 'MENUNGGU_TTD'", [$me['emp_id']]) as $c) {
        $alerts[] = ['TYPE' => 'SIGN', 'CONTRACT_ID' => $c['contract_id'],
            'TEXT' => 'Kontrak kerja ke-' . (int)$c['seq'] . ' Anda siap ditandatangani.'];
    }
    $limit = date('Y-m-d', strtotime('+' . CONTRACT_REMIND_DAYS . ' days'));
    $rows = q_all("SELECT c.*, u.department, u.email AS emp_email FROM contracts c JOIN users u ON u.emp_id = c.emp_id
                   WHERE c.status = 'AKTIF' AND c.end_date IS NOT NULL AND c.end_date <= ? AND u.is_active = 1
                   ORDER BY c.end_date", [$limit]);
    foreach ($rows as $c) {
        if (contract_has_successor($c)) continue;
        $evaluator = contract_evaluator_for($c);
        $days = contract_days_left($c);
        $when = $days >= 0 ? 'berakhir ' . ($days === 0 ? 'hari ini' : "$days hari lagi") . ' (' . fmt_date($c['end_date']) . ')'
            : 'sudah berakhir ' . abs($days) . ' hari lalu (' . fmt_date($c['end_date']) . ')';

        // Email H-30 (sekali)
        if (!$c['reminder_sent_at']) {
            q('UPDATE contracts SET reminder_sent_at = NOW() WHERE contract_id = ?', [$c['contract_id']]);
            $to = hr_recipients();
            if ($evaluator !== '' && ($ev = q_one('SELECT email FROM users WHERE emp_id = ?', [$evaluator]))) $to[] = $ev['email'];
            queue_mail(array_values(array_unique($to)), 'Pengingat: kontrak ' . $c['full_name'] . ' ' . $when,
                mail_layout('Kontrak karyawan segera berakhir', '<p>' . contract_label($c) . ' <b>' . htmlspecialchars($c['full_name'])
                    . '</b> (' . htmlspecialchars($c['position']) . ') ' . htmlspecialchars($when) . '.</p>'
                    . '<p>Silakan isi <b>evaluasi kontrak</b> di menu <b>Kontrak</b> HRIS'
                    . ($evaluator !== '' ? ' (penilai: atasan divisi)' : '') . ', lalu tentukan perpanjangan.</p>'));
        }

        if (empty($c['eval_at'])) {
            if ($isAdmin || $evaluator === $me['emp_id']) {
                $alerts[] = ['TYPE' => 'EVAL', 'CONTRACT_ID' => $c['contract_id'], 'DAYS_LEFT' => $days,
                    'TEXT' => 'Kontrak ' . $c['full_name'] . ' ' . $when . '. Isi evaluasi kontrak.'];
            }
        } elseif ($isAdmin && $c['eval_recommendation'] !== 'TIDAK_DIPERPANJANG') {
            $alerts[] = ['TYPE' => 'FOLLOWUP', 'CONTRACT_ID' => $c['contract_id'], 'DAYS_LEFT' => $days,
                'TEXT' => 'Evaluasi ' . $c['full_name'] . ': ' . (CONTRACT_RECS[$c['eval_recommendation']] ?? '-') . '. Kontrak ' . $when . ' — buat kontrak baru.'];
        }
    }
    return $alerts;
}

/* ================================================================== */
/* ACTIONS                                                              */
/* ================================================================== */

function action_get_contracts(array $me): array
{
    $isAdmin = $me['role'] === 'ADMIN';
    $out = [];
    $rows = $isAdmin ? q_all('SELECT * FROM contracts ORDER BY created_at DESC, contract_id DESC')
        : q_all('SELECT * FROM contracts WHERE emp_id = ? AND status <> \'BATAL\' ORDER BY created_at DESC', [$me['emp_id']]);
    foreach ($rows as $c) $out[] = out_contract($c, $me, true);
    $evalList = [];
    if (!$isAdmin) {
        // Kontrak yang menjadi tanggung jawab evaluasi saya (mis. atasan divisi Marketing)
        foreach (q_all("SELECT c.* FROM contracts c JOIN users u ON u.emp_id = c.emp_id WHERE c.status = 'AKTIF' AND c.emp_id <> ? AND u.is_active = 1
                        ORDER BY c.end_date", [$me['emp_id']]) as $c) {
            if (contract_can_evaluate($me, $c)) $evalList[] = out_contract($c, $me, false);
        }
    }
    $res = ['success' => true, 'contracts' => $out, 'evaluations' => $evalList,
        'aspects' => CONTRACT_EVAL_ASPECTS, 'recommendations' => CONTRACT_RECS, 'scoreLabels' => CONTRACT_SCORE_LABELS,
        'dirName' => contract_dir_name()];
    if ($isAdmin) {
        $res['config'] = [
            'DRIVE_URL' => ccfg('DRIVE_URL'), 'DRIVE_SECRET' => ccfg('DRIVE_SECRET'), 'DRIVE_CONFIGURED' => drive_configured(),
            'DIR_NAME' => contract_dir_name(), 'DIR_TITLE' => ccfg('DIR_TITLE', 'Direktur Utama'),
            'DIR_SIGNATURE' => ccfg('DIR_SIGNATURE'), 'TEMPLATE' => contract_template(), 'DEFAULT_TEMPLATE' => CONTRACT_DEFAULT_TEMPLATE,
            'EVALUATORS' => contract_evaluators(), 'LOGO_URL' => ccfg('LOGO_URL', CONTRACT_DEFAULT_LOGO),
        ];
    }
    return $res;
}

/** Baca & validasi isian kontrak dari form Admin. */
function contract_input(array $d, ?array $existing): array
{
    $emp = q_one('SELECT * FROM users WHERE emp_id = ?', [(string)($d['empId'] ?? ($existing['emp_id'] ?? ''))]);
    if (!$emp) throw new ApiError('Pilih karyawan.');
    $legacy = to_bool($d['isLegacy'] ?? ($existing['is_legacy'] ?? false));
    $rawType = strtoupper((string)($d['contractType'] ?? 'PKWT'));
    $type = in_array($rawType, ['PKWTT', 'PERCOBAAN'], true) ? $rawType : 'PKWT';
    if ($type === 'PERCOBAAN' && !$legacy) throw new ApiError('Masa percobaan hanya bisa diinput lewat "Input Kontrak Berjalan".');
    $start = parse_date_any($d['startDate'] ?? null);
    $end = $type !== 'PKWTT' ? parse_date_any($d['endDate'] ?? null) : null;
    if (!$start) throw new ApiError('Tanggal mulai kontrak wajib diisi.');
    if ($type !== 'PKWTT' && !$end) throw new ApiError($type === 'PERCOBAAN' ? 'Tanggal selesai masa percobaan wajib diisi.' : 'Tanggal selesai kontrak wajib diisi (PKWT).');
    if ($end && $end <= $start) throw new ApiError('Tanggal selesai harus setelah tanggal mulai.');
    // Masa percobaan tidak dihitung sebagai kontrak (seq 0) -> kontrak berikutnya menjadi ke-1
    $seq = $type === 'PERCOBAAN' ? 0 : max(1, (int)($d['seq'] ?? 1));
    $c = [
        'emp_id' => $emp['emp_id'], 'full_name' => $emp['full_name'], 'is_legacy' => $legacy ? 1 : 0,
        'contract_type' => $type, 'start_date' => $start, 'end_date' => $end, 'seq' => $seq,
        'position' => mb_substr(trim((string)($d['position'] ?? $emp['position'])), 0, 150),
        'salary' => max(0, (int)preg_replace('/\D/', '', (string)($d['salary'] ?? '0'))),
        'address' => mb_substr(trim((string)($d['address'] ?? '')), 0, 300),
        'birth_place_date' => mb_substr(trim((string)($d['birthPlaceDate'] ?? '')), 0, 150),
        'gender' => mb_substr(trim((string)($d['gender'] ?? '')), 0, 20),
        'ktp' => mb_substr(trim((string)($d['ktp'] ?? '')), 0, 30),
        'phone' => mb_substr(trim((string)($d['phone'] ?? '')), 0, 30),
        'sign_place' => mb_substr(trim((string)($d['signPlace'] ?? 'Sleman')) ?: 'Sleman', 0, 60),
        'doc_date' => parse_date_any($d['docDate'] ?? null) ?: date('Y-m-d'),
        'body' => $legacy ? null : (string)($d['body'] ?? ''),
        'contract_no' => mb_substr(trim((string)($d['contractNo'] ?? '')), 0, 100),
    ];
    if (!$legacy) {
        if ($c['position'] === '') throw new ApiError('Jabatan wajib diisi.');
        if ($c['salary'] <= 0) throw new ApiError('Gaji pokok wajib diisi.');
        foreach (['address' => 'Alamat', 'birth_place_date' => 'Tempat tanggal lahir', 'gender' => 'Jenis kelamin', 'ktp' => 'No KTP'] as $k => $lbl) {
            if ($c[$k] === '') throw new ApiError("$lbl karyawan wajib diisi (tercantum di kontrak).");
        }
        if (trim((string)$c['body']) === '') $c['body'] = contract_template();
        if ($c['contract_no'] === '') $c['contract_no'] = suggest_contract_no($emp['emp_id'], $c['doc_date']);
    }
    return $c;
}

/** Peringatan batas PKWT 5 tahun (PP 35/2021). */
function contract_pkwt_warning(array $c, ?string $exceptId): string
{
    if ($c['contract_type'] !== 'PKWT' || !$c['end_date']) return '';
    $first = q_val("SELECT MIN(start_date) FROM contracts WHERE emp_id = ? AND contract_type = 'PKWT' AND status <> 'BATAL' AND contract_id <> ?",
        [$c['emp_id'], (string)$exceptId]);
    $first = $first ? min($first, $c['start_date']) : $c['start_date'];
    if (strtotime($c['end_date']) > strtotime($first . ' +5 years')) {
        return 'Perhatian: total masa PKWT ' . $c['full_name'] . ' sejak ' . date_long_id($first)
            . ' melebihi 5 tahun (batas PP 35/2021). Pertimbangkan pengangkatan karyawan tetap.';
    }
    return '';
}

function action_save_contract(array $me, array $d): array
{
    $id = trim((string)($d['contractId'] ?? ''));
    $existing = $id !== '' ? q_one('SELECT * FROM contracts WHERE contract_id = ?', [$id]) : null;
    if ($id !== '' && !$existing) throw new ApiError('Kontrak tidak ditemukan.');
    if ($existing && !$existing['is_legacy'] && $existing['status'] !== 'MENUNGGU_TTD') {
        throw new ApiError('Kontrak yang sudah ditandatangani tidak bisa diubah. Buat kontrak baru bila ada perubahan.');
    }
    $c = contract_input($d, $existing);
    if (!$c['is_legacy']) {
        if (ccfg('DIR_SIGNATURE') === '') throw new ApiError('Simpan dulu tanda tangan Direktur di Pengaturan Kontrak.');
        $c['dir_name'] = contract_dir_name();
        $c['dir_title'] = ccfg('DIR_TITLE', 'Direktur Utama');
        $c['dir_signature'] = ccfg('DIR_SIGNATURE');
    }
    $warning = contract_pkwt_warning($c, $existing['contract_id'] ?? null);
    $cols = array_keys($c);
    if ($existing) {
        q('UPDATE contracts SET ' . implode(', ', array_map(fn($k) => "$k = ?", $cols)) . ' WHERE contract_id = ?',
            array_merge(array_values($c), [$id]));
        audit_log($me, 'KONTRAK_UBAH', $id . ' ' . $c['full_name'], 'Mengubah kontrak ' . fmt_date($c['start_date']) . ' s/d ' . fmt_date($c['end_date']));
        return ['success' => true, 'message' => 'Kontrak diperbarui.', 'contractId' => $id, 'warning' => $warning];
    }
    $id = next_seq_id('contracts', 'contract_id', 'KTR');
    $c['contract_id'] = $id;
    $c['status'] = $c['is_legacy'] ? 'AKTIF' : 'MENUNGGU_TTD';
    $c['created_by'] = $me['full_name'];
    $cols = array_keys($c);
    q('INSERT INTO contracts (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($c));
    $from = trim((string)($d['renewFrom'] ?? ''));
    if ($from !== '') q('UPDATE contracts SET renewed_by = ? WHERE contract_id = ? AND emp_id = ?', [$id, $from, $c['emp_id']]);
    audit_log($me, $c['is_legacy'] ? 'KONTRAK_INPUT' : 'KONTRAK_BUAT', $id . ' ' . $c['full_name'],
        ($c['is_legacy'] ? 'Input kontrak berjalan ' : 'Menerbitkan kontrak ke-' . $c['seq'] . ' ') . fmt_date($c['start_date']) . ' s/d ' . fmt_date($c['end_date']));
    if (!$c['is_legacy']) {
        $emp = q_one('SELECT email FROM users WHERE emp_id = ?', [$c['emp_id']]);
        queue_mail([(string)($emp['email'] ?? '')], 'Kontrak kerja Anda siap ditandatangani',
            mail_layout('Kontrak kerja menunggu tanda tangan Anda', '<p>Halo ' . htmlspecialchars($c['full_name']) . ',</p><p>Kontrak kerja ke-'
                . $c['seq'] . ' Anda (' . fmt_date($c['start_date']) . ($c['end_date'] ? ' s/d ' . fmt_date($c['end_date']) : '') . ') sudah diterbitkan HR. '
                . 'Silakan buka menu <b>Kontrak Saya</b> di HRIS, baca isinya, lalu tanda tangani.</p>'));
    }
    return ['success' => true, 'message' => $c['is_legacy'] ? 'Data kontrak berjalan disimpan. Pengingat H-30 akan aktif otomatis.'
        : 'Kontrak diterbitkan. Karyawan bisa menandatangani di menu Kontrak Saya.', 'contractId' => $id, 'warning' => $warning];
}

function contract_pdf_response(string $bytes, string $name): array
{
    return ['success' => true, 'fileName' => $name, 'pdfBase64' => base64_encode($bytes)];
}

/** Pratinjau PDF dari isian form (belum disimpan). */
function action_preview_contract(array $me, array $d): array
{
    $c = contract_input(['isLegacy' => false] + $d, null);
    $c += ['contract_id' => 'PRATINJAU', 'status' => 'MENUNGGU_TTD', 'dir_name' => contract_dir_name(),
        'dir_title' => ccfg('DIR_TITLE', 'Direktur Utama'), 'dir_signature' => ccfg('DIR_SIGNATURE'), 'emp_signature' => '',
        'emp_signed_at' => null, 'created_by' => $me['full_name'], 'created_at' => date('Y-m-d H:i:s')];
    return contract_pdf_response(contract_pdf_bytes($c), 'Pratinjau kontrak - ' . $c['full_name'] . '.pdf');
}

function action_get_contract_pdf(array $me, array $d): array
{
    $c = q_one('SELECT * FROM contracts WHERE contract_id = ?', [(string)($d['contractId'] ?? '')]);
    if (!$c) throw new ApiError('Kontrak tidak ditemukan.');
    $kind = ($d['kind'] ?? '') === 'evaluation' ? 'evaluation' : 'contract';
    if ($kind === 'evaluation') {
        if (!contract_can_evaluate($me, $c)) throw new ApiError('Akses ditolak.', 403);
        if (empty($c['eval_at'])) throw new ApiError('Evaluasi belum diisi.');
        return contract_pdf_response(evaluation_pdf_bytes($c), 'Evaluasi kontrak - ' . $c['full_name'] . '.pdf');
    }
    if ($me['role'] !== 'ADMIN' && $c['emp_id'] !== $me['emp_id']) throw new ApiError('Akses ditolak.', 403);
    if ($c['is_legacy']) throw new ApiError('Kontrak lama (input tanggal saja) tidak memiliki dokumen di HRIS.');
    if ($c['status'] === 'BATAL') throw new ApiError('Kontrak ini sudah dibatalkan.');
    return contract_pdf_response(contract_pdf_bytes($c), 'Kontrak ke-' . $c['seq'] . ' - ' . $c['full_name'] . '.pdf');
}

function action_sign_contract(array $me, array $d): array
{
    $c = q_one('SELECT * FROM contracts WHERE contract_id = ?', [(string)($d['contractId'] ?? '')]);
    if (!$c || $c['emp_id'] !== $me['emp_id']) throw new ApiError('Kontrak tidak ditemukan.');
    if ($c['status'] !== 'MENUNGGU_TTD') throw new ApiError('Kontrak ini sudah ditandatangani / tidak aktif.');
    if (!to_bool($d['agree'] ?? false)) throw new ApiError('Centang pernyataan bahwa Anda telah membaca dan menyetujui isi kontrak.');
    $sig = (string)($d['signature'] ?? '');
    $bytes = data_url_bytes($sig);
    if ($bytes === '' || strlen($sig) > 1500000) throw new ApiError('Tanda tangan tidak valid. Silakan ulangi.');
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info[0] < 50 || $info[1] < 30) throw new ApiError('Tanda tangan tidak valid. Silakan ulangi.');

    $c['emp_signature'] = $sig;
    $c['emp_signed_at'] = date('Y-m-d H:i:s');
    $c['emp_sign_ip'] = client_ip();
    $c['emp_sign_ua'] = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $c['status'] = 'AKTIF';
    $c['doc_hash'] = contract_doc_hash($c);
    q("UPDATE contracts SET emp_signature = ?, emp_signed_at = ?, emp_sign_ip = ?, emp_sign_ua = ?, status = 'AKTIF', doc_hash = ?
       WHERE contract_id = ? AND status = 'MENUNGGU_TTD'",
        [$c['emp_signature'], $c['emp_signed_at'], $c['emp_sign_ip'], $c['emp_sign_ua'], $c['doc_hash'], $c['contract_id']]);
    audit_log($me, 'KONTRAK_TTD', $c['contract_id'] . ' ' . $c['full_name'], 'Karyawan menandatangani kontrak ke-' . $c['seq'] . ' (IP ' . $c['emp_sign_ip'] . ')');

    $drive = contract_push_drive($c, 'contract');
    queue_mail(hr_recipients(), 'Kontrak ditandatangani: ' . $c['full_name'],
        mail_layout('Kontrak telah ditandatangani karyawan', '<p><b>' . htmlspecialchars($c['full_name']) . '</b> telah menandatangani kontrak ke-'
            . (int)$c['seq'] . ' (' . htmlspecialchars($c['contract_no']) . ') pada ' . date('d/m/Y H:i') . '.</p>'
            . ($drive['ok'] ? '<p>PDF final sudah tersimpan di Google Drive.</p>'
                : '<p style="color:#dc2626">PDF belum tersimpan ke Google Drive: ' . htmlspecialchars($drive['message']) . '. Kirim ulang dari menu Kontrak.</p>')));
    return ['success' => true, 'message' => 'Terima kasih, kontrak berhasil ditandatangani.'];
}

function action_cancel_contract(array $me, array $d): array
{
    $c = q_one('SELECT * FROM contracts WHERE contract_id = ?', [(string)($d['contractId'] ?? '')]);
    if (!$c) throw new ApiError('Kontrak tidak ditemukan.');
    if ($c['is_legacy'] || $c['status'] === 'BATAL') {
        q('DELETE FROM contracts WHERE contract_id = ?', [$c['contract_id']]);
        q("UPDATE contracts SET renewed_by = '' WHERE renewed_by = ?", [$c['contract_id']]);
        audit_log($me, 'KONTRAK_HAPUS', $c['contract_id'] . ' ' . $c['full_name'], 'Menghapus data kontrak.');
        return ['success' => true, 'message' => 'Data kontrak dihapus.'];
    }
    if ($c['status'] !== 'MENUNGGU_TTD') throw new ApiError('Kontrak yang sudah ditandatangani tidak bisa dibatalkan dari HRIS.');
    q("UPDATE contracts SET status = 'BATAL' WHERE contract_id = ?", [$c['contract_id']]);
    q("UPDATE contracts SET renewed_by = '' WHERE renewed_by = ?", [$c['contract_id']]);
    audit_log($me, 'KONTRAK_BATAL', $c['contract_id'] . ' ' . $c['full_name'], 'Membatalkan kontrak yang belum ditandatangani.');
    return ['success' => true, 'message' => 'Kontrak dibatalkan.'];
}

function action_retry_contract_drive(array $me, array $d): array
{
    $c = q_one('SELECT * FROM contracts WHERE contract_id = ?', [(string)($d['contractId'] ?? '')]);
    if (!$c) throw new ApiError('Kontrak tidak ditemukan.');
    $done = [];
    if ($c['status'] === 'AKTIF' && $c['emp_signed_at']) {
        $r = contract_push_drive($c, 'contract');
        if (!$r['ok']) return ['success' => false, 'message' => $r['message']];
        $done[] = 'kontrak';
    }
    if (!empty($c['eval_at'])) {
        $r = contract_push_drive(q_one('SELECT * FROM contracts WHERE contract_id = ?', [$c['contract_id']]), 'evaluation');
        if (!$r['ok']) return ['success' => false, 'message' => $r['message']];
        $done[] = 'evaluasi';
    }
    if (!$done) return ['success' => false, 'message' => 'Belum ada dokumen final untuk dikirim.'];
    return ['success' => true, 'message' => 'PDF ' . implode(' & ', $done) . ' berhasil disimpan ke Google Drive.'];
}

function action_save_contract_evaluation(array $me, array $d): array
{
    $c = q_one('SELECT * FROM contracts WHERE contract_id = ?', [(string)($d['contractId'] ?? '')]);
    if (!$c) throw new ApiError('Kontrak tidak ditemukan.');
    if (!contract_can_evaluate($me, $c)) throw new ApiError('Anda tidak berwenang mengevaluasi kontrak ini.', 403);
    if ($c['status'] !== 'AKTIF') throw new ApiError('Hanya kontrak aktif yang bisa dievaluasi.');
    if (!empty($c['eval_at']) && $me['role'] !== 'ADMIN') throw new ApiError('Evaluasi sudah diisi. Hubungi Admin HR bila perlu diubah.');
    $scores = [];
    $in = is_array($d['scores'] ?? null) ? $d['scores'] : [];
    foreach (CONTRACT_EVAL_ASPECTS as $k => $label) {
        $v = (int)($in[$k] ?? 0);
        if ($v < 1 || $v > 5) throw new ApiError("Beri nilai 1-5 untuk aspek: $label.");
        $scores[$k] = $v;
    }
    $rec = strtoupper((string)($d['recommendation'] ?? ''));
    if (!isset(CONTRACT_RECS[$rec])) throw new ApiError('Pilih rekomendasi.');
    $notes = mb_substr(trim((string)($d['notes'] ?? '')), 0, 3000);
    $to = min(date('Y-m-d'), $c['end_date'] ?: date('Y-m-d'));
    $att = contract_attendance_summary($c['emp_id'], $c['start_date'], max($c['start_date'], $to));
    q('UPDATE contracts SET eval_scores = ?, eval_attendance = ?, eval_recommendation = ?, eval_notes = ?, eval_by = ?, eval_by_id = ?, eval_at = NOW()
       WHERE contract_id = ?', [json_encode($scores), json_encode($att), $rec, $notes, $me['full_name'], $me['emp_id'], $c['contract_id']]);
    audit_log($me, 'KONTRAK_EVALUASI', $c['contract_id'] . ' ' . $c['full_name'], 'Rekomendasi: ' . CONTRACT_RECS[$rec]);
    $c = q_one('SELECT * FROM contracts WHERE contract_id = ?', [$c['contract_id']]);
    $drive = contract_push_drive($c, 'evaluation');
    if ($me['role'] !== 'ADMIN') {
        queue_mail(hr_recipients(), 'Evaluasi kontrak ' . $c['full_name'] . ': ' . CONTRACT_RECS[$rec],
            mail_layout('Evaluasi kontrak sudah diisi', '<p>' . htmlspecialchars($me['full_name']) . ' telah mengisi evaluasi kontrak <b>'
                . htmlspecialchars($c['full_name']) . '</b>.</p><p>Rekomendasi: <b>' . CONTRACT_RECS[$rec] . '</b></p>'
                . ($notes !== '' ? '<p>Catatan: ' . nl2br(htmlspecialchars($notes)) . '</p>' : '')
                . '<p>Silakan tindak lanjuti di menu <b>Kontrak</b> HRIS.</p>'));
    }
    return ['success' => true, 'message' => 'Evaluasi disimpan' . ($drive['ok'] ? ' dan PDF-nya tersimpan di Google Drive.' : '. (PDF belum terkirim ke Drive: ' . $drive['message'] . ')')];
}

function action_save_contract_settings(array $me, array $d): array
{
    $url = trim((string)($d['driveUrl'] ?? ''));
    if ($url !== '' && !preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_\-]+/exec$#', $url)) {
        throw new ApiError('URL Web App tidak valid. Contoh: https://script.google.com/macros/s/AKfy.../exec');
    }
    ccfg_set('DRIVE_URL', $url);
    $secret = trim((string)($d['driveSecret'] ?? ''));
    if ($secret !== '') {
        if (strlen($secret) < 16) throw new ApiError('Kunci rahasia minimal 16 karakter.');
        ccfg_set('DRIVE_SECRET', $secret);
    }
    if (isset($d['dirName'])) ccfg_set('DIR_NAME', mb_substr(trim((string)$d['dirName']), 0, 150));
    if (isset($d['dirTitle'])) ccfg_set('DIR_TITLE', mb_substr(trim((string)$d['dirTitle']), 0, 100));
    if (isset($d['dirSignature'])) {
        $sig = (string)$d['dirSignature'];
        if ($sig === 'CLEAR') ccfg_set('DIR_SIGNATURE', '');
        elseif ($sig !== '') {
            $b = data_url_bytes($sig);
            if ($b === '' || !@getimagesizefromstring($b) || strlen($sig) > 1500000) throw new ApiError('Gambar tanda tangan Direktur tidak valid.');
            ccfg_set('DIR_SIGNATURE', $sig);
        }
    }
    if (isset($d['template'])) {
        $t = (string)$d['template'];
        ccfg_set('TEMPLATE', trim($t) === '' || $t === CONTRACT_DEFAULT_TEMPLATE ? '' : $t);
    }
    if (isset($d['evaluators']) && is_array($d['evaluators'])) {
        $map = [];
        foreach ($d['evaluators'] as $dept => $emp) {
            $emp = trim((string)$emp);
            if ($emp !== '' && q_one('SELECT emp_id FROM users WHERE emp_id = ?', [$emp])) $map[mb_strtolower(trim((string)$dept))] = $emp;
        }
        ccfg_set('EVALUATORS', json_encode($map));
    }
    if (isset($d['logoUrl'])) {
        $logo = trim((string)$d['logoUrl']);
        if ($logo !== '' && !preg_match('#^https://#', $logo)) throw new ApiError('URL logo harus diawali https://');
        if ($logo !== ccfg('LOGO_URL', CONTRACT_DEFAULT_LOGO)) {
            ccfg_set('LOGO_URL', $logo);
            @unlink(contract_private_dir() . '/logo.jpg'); @unlink(contract_private_dir() . '/logo.fail');
        }
    }
    audit_log($me, 'PENGATURAN', 'Pengaturan kontrak', 'Pengaturan kontrak diperbarui.');
    return ['success' => true, 'message' => 'Pengaturan kontrak disimpan.'];
}

function action_test_contract_drive(array $d = []): array
{
    // Pakai isian di layar (belum tentu sudah disimpan); jika berhasil, langsung disimpan.
    $url = trim((string)($d['driveUrl'] ?? ''));
    $secret = trim((string)($d['driveSecret'] ?? ''));
    if ($url === '') $url = ccfg('DRIVE_URL');
    if ($secret === '') $secret = ccfg('DRIVE_SECRET');
    if ($url === '' || $secret === '') throw new ApiError('Isi URL Web App dan kunci rahasia terlebih dahulu.');
    if (!preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_\-]+/exec$#', $url)) {
        throw new ApiError('URL Web App tidak valid. Contoh: https://script.google.com/macros/s/AKfy.../exec');
    }
    if (strlen($secret) < 16) throw new ApiError('Kunci rahasia minimal 16 karakter.');
    $r = drive_call(['action' => 'ping'], $url, $secret);
    ccfg_set('DRIVE_URL', $url);
    ccfg_set('DRIVE_SECRET', $secret);
    return ['success' => true, 'message' => (string)($r['message'] ?? 'Terhubung ke Google Drive.') . ' Pengaturan Drive tersimpan.'];
}
