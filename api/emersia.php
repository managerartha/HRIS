<?php
/**
 * Dinas Hotel Emersia: ganti personel mendadak & verifikasi absen pengganti.
 *
 * - Admin (semua tugas dinas) dan Koordinator Emersia (hanya tugas dinas yang lokasinya memuat kata "Emersia")
 *   bisa "Ganti Personel": tugas A dipotong sampai sehari sebelum tanggal pengganti, lalu dibuat tugas baru untuk B.
 * - Karyawan yang BELUM ditugaskan tetapi absen di dalam radius lokasi dinas Emersia yang sedang aktif hari itu,
 *   absennya tetap dicatat dengan status "menunggu verifikasi". Admin / Koordinator lalu menyetujui (sebagai pengganti
 *   atau tambahan) atau menolak (catatan absen dihapus, detail tersimpan di Log Aktivitas).
 * - Absen di luar radius tetap ditolak seperti biasa.
 */

const EMERSIA_KEYWORD = 'emersia';
const VERIFY_PENDING_LABEL = '📍 Dinas (menunggu verifikasi): ';

function is_emersia_duty(array $duty): bool
{
    return stripos((string)$duty['location_name'], EMERSIA_KEYWORD) !== false;
}

/** Daftar emp_id Koordinator Emersia (default: Gunawan, diatur Admin di menu Dinas Luar Kota). */
function emersia_coordinators(): array
{
    $v = json_decode(ccfg('EMERSIA_COORDINATORS', '[]'), true);
    return is_array($v) ? array_values(array_filter(array_map('strval', $v))) : [];
}

function is_emersia_coordinator(array $me): bool
{
    return in_array($me['emp_id'], emersia_coordinators(), true);
}

function can_manage_duty_swap(array $me, array $duty): bool
{
    return $me['role'] === 'ADMIN' || (is_emersia_coordinator($me) && is_emersia_duty($duty));
}

/** Tugas dinas Emersia (milik siapa pun) yang aktif pada tanggal tsb & radiusnya mencakup posisi ini. */
function emersia_duty_near(float $lat, float $lng, string $date): ?array
{
    $best = null; $bestDist = INF;
    foreach (q_all('SELECT * FROM duties WHERE ? BETWEEN start_date AND end_date AND location_name LIKE ?', [$date, '%' . EMERSIA_KEYWORD . '%']) as $d) {
        $dist = distance_meters((float)$d['latitude'], (float)$d['longitude'], $lat, $lng);
        if ($dist <= (float)($d['radius_meters'] ?: 50) && $dist < $bestDist) { $best = $d; $bestDist = $dist; }
    }
    return $best;
}

function emersia_notify_managers(string $subject, string $title, string $html, array $extraEmpIds = []): void
{
    try {
        $to = hr_recipients();
        foreach (array_merge(emersia_coordinators(), $extraEmpIds) as $id) {
            $u = q_one('SELECT email, is_active FROM users WHERE emp_id = ?', [$id]);
            if ($u && (int)$u['is_active'] === 1 && $u['email']) $to[] = $u['email'];
        }
        $to = array_values(array_unique(array_filter($to)));
        if ($to) queue_mail($to, $subject, mail_layout($title, $html));
    } catch (Throwable $e) {
        error_log('[HRIS emersia mail] ' . $e->getMessage());
    }
}

function emersia_mail_emp(string $empId, string $subject, string $title, string $html): void
{
    try {
        $u = q_one('SELECT email, is_active FROM users WHERE emp_id = ?', [$empId]);
        if ($u && (int)$u['is_active'] === 1 && $u['email']) queue_mail([$u['email']], $subject, mail_layout($title, $html));
    } catch (Throwable $e) {
        error_log('[HRIS emersia mail] ' . $e->getMessage());
    }
}

/** Lokasi dinas Emersia yang aktif hari ini (untuk info radius di layar absen karyawan yang belum ditugaskan). */
function emersia_spots_today(string $date): array
{
    $out = [];
    foreach (q_all('SELECT location_name, latitude, longitude, radius_meters FROM duties WHERE ? BETWEEN start_date AND end_date AND location_name LIKE ?',
        [$date, '%' . EMERSIA_KEYWORD . '%']) as $d) {
        $k = $d['location_name'] . '|' . $d['latitude'] . '|' . $d['longitude'];
        $out[$k] = ['NAME' => $d['location_name'], 'LAT' => (string)(float)$d['latitude'], 'LNG' => (string)(float)$d['longitude'],
            'RADIUS' => (int)($d['radius_meters'] ?: 50)];
    }
    return array_values($out);
}

/** Ringkasan untuk dashboard (lonceng & kartu) Admin / Koordinator. */
function emersia_dashboard_info(array $me): array
{
    $isAdmin = $me['role'] === 'ADMIN';
    $isCoord = is_emersia_coordinator($me);
    if (!$isAdmin && !$isCoord) return ['isCoordinator' => false, 'pending' => []];
    $rows = q_all("SELECT att_id, date, full_name, checkin_time, location_name FROM attendance WHERE verify_status = 'PENDING' ORDER BY date DESC, checkin_time DESC LIMIT 50");
    return ['isCoordinator' => $isCoord && !$isAdmin, 'pending' => array_map(fn($a) => [
        'ATT_ID' => $a['att_id'], 'DATE' => fmt_date($a['date']), 'FULL_NAME' => $a['full_name'],
        'TIME' => fmt_time($a['checkin_time']),
        'LOCATION' => str_replace(VERIFY_PENDING_LABEL, '', (string)$a['location_name']),
    ], $rows)];
}

/* ================================================================== */
/* ACTIONS                                                              */
/* ================================================================== */

function action_get_emersia_panel(array $me): array
{
    $isAdmin = $me['role'] === 'ADMIN';
    if (!$isAdmin && !is_emersia_coordinator($me)) throw new ApiError('Akses ditolak.', 403);
    $from = date('Y-m-d', strtotime('-7 days'));
    $duties = q_all('SELECT * FROM duties WHERE end_date >= ? AND location_name LIKE ? ORDER BY start_date, full_name',
        [$from, '%' . EMERSIA_KEYWORD . '%']);
    $pending = [];
    foreach (q_all("SELECT * FROM attendance WHERE verify_status = 'PENDING' ORDER BY date DESC, checkin_time DESC") as $a) {
        $o = out_attendance($a);
        // tugas Emersia yang aktif pada tanggal absen (pilihan "menggantikan siapa")
        $o['CANDIDATE_DUTIES'] = array_map(fn($d) => ['DUTY_ID' => $d['duty_id'], 'FULL_NAME' => $d['full_name'],
            'LOCATION_NAME' => $d['location_name'], 'START_DATE' => fmt_date($d['start_date']), 'END_DATE' => fmt_date($d['end_date'])],
            q_all('SELECT * FROM duties WHERE ? BETWEEN start_date AND end_date AND location_name LIKE ? AND emp_id <> ? ORDER BY full_name',
                [$a['date'], '%' . EMERSIA_KEYWORD . '%', $a['emp_id']]));
        $pending[] = $o;
    }
    $users = array_map(fn($u) => ['EMP_ID' => $u['emp_id'], 'FULL_NAME' => $u['full_name'], 'DEPARTMENT' => (string)$u['department']],
        q_all('SELECT emp_id, full_name, department FROM users WHERE is_active = 1 ORDER BY full_name'));
    $res = ['success' => true, 'duties' => array_map('out_duty', $duties), 'pending' => $pending, 'users' => $users];
    if ($isAdmin) $res['coordinators'] = emersia_coordinators();
    return $res;
}

function action_save_emersia_coordinators(array $me, array $d): array
{
    $ids = [];
    foreach ((array)($d['empIds'] ?? []) as $id) {
        $id = trim((string)$id);
        if ($id !== '' && q_one('SELECT emp_id FROM users WHERE emp_id = ?', [$id])) $ids[] = $id;
    }
    ccfg_set('EMERSIA_COORDINATORS', json_encode(array_values(array_unique($ids))));
    audit_log($me, 'DINAS_KOORDINATOR', 'Emersia', 'Koordinator Emersia: ' . (implode(', ', $ids) ?: '-'));
    return ['success' => true, 'message' => 'Koordinator Emersia disimpan.'];
}

/**
 * Inti ganti personel: tugas $duty (milik A) digantikan $newEmp mulai $from.
 * Mengembalikan duty_id tugas pengganti.
 */
function duty_swap_core(array $me, array $duty, array $newEmp, string $from, string $note): string
{
    if ($newEmp['emp_id'] === $duty['emp_id']) throw new ApiError('Pengganti tidak boleh orang yang sama.');
    if ($from < $duty['start_date'] || $from > $duty['end_date']) {
        throw new ApiError('Tanggal pengganti harus di dalam periode dinas (' . fmt_date($duty['start_date']) . ' s/d ' . fmt_date($duty['end_date']) . ').');
    }
    // A sudah absen dinas pada/ setelah tanggal pengganti -> tanggal pengganti harus setelahnya
    $aAtt = q_val("SELECT MAX(date) FROM attendance WHERE emp_id = ? AND date BETWEEN ? AND ? AND location_name LIKE '%Dinas%'",
        [$duty['emp_id'], $from, $duty['end_date']]);
    if ($aAtt) {
        throw new ApiError($duty['full_name'] . ' sudah absen dinas pada ' . fmt_date($aAtt) . '. Pilih tanggal pengganti mulai ' . fmt_date(date('Y-m-d', strtotime($aAtt . ' +1 day'))) . '.');
    }
    $clash = q_one('SELECT duty_id, location_name, start_date, end_date FROM duties WHERE emp_id = ? AND start_date <= ? AND end_date >= ?',
        [$newEmp['emp_id'], $duty['end_date'], $from]);
    if ($clash) {
        throw new ApiError($newEmp['full_name'] . ' sudah punya tugas dinas lain (' . $clash['location_name'] . ', ' . fmt_date($clash['start_date']) . ' s/d ' . fmt_date($clash['end_date']) . ') yang bentrok.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $reason = trim('Pengganti ' . $duty['full_name'] . ' mulai ' . fmt_date($from) . '. ' . $note);
        if ($from === $duty['start_date']) {
            // Diganti sejak hari pertama: tugas dialihkan seluruhnya
            q('UPDATE duties SET emp_id = ?, full_name = ?, reason = ? WHERE duty_id = ?',
                [$newEmp['emp_id'], $newEmp['full_name'], mb_substr(trim($reason . ' ' . (string)$duty['reason']), 0, 2000), $duty['duty_id']]);
            $newId = $duty['duty_id'];
        } else {
            q('UPDATE duties SET end_date = ?, travel_end_date = NULL WHERE duty_id = ?',
                [date('Y-m-d', strtotime($from . ' -1 day')), $duty['duty_id']]);
            $newId = next_seq_id('duties', 'duty_id', 'DUTY');
            q('INSERT INTO duties (duty_id, emp_id, full_name, location_name, latitude, longitude, radius_meters, start_date, end_date,
                 travel_start_date, travel_end_date, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?)', [
                $newId, $newEmp['emp_id'], $newEmp['full_name'], $duty['location_name'], $duty['latitude'], $duty['longitude'],
                $duty['radius_meters'], $from, $duty['end_date'], $duty['travel_end_date'], mb_substr($reason, 0, 2000), $me['full_name'],
            ]);
        }
        // Absen B yang menunggu verifikasi di periode ini otomatis disetujui
        q("UPDATE attendance SET verify_status = 'APPROVED', verify_by = ?, location_name = ?
           WHERE emp_id = ? AND verify_status = 'PENDING' AND date BETWEEN ? AND ?",
            [$me['full_name'], '📍 Dinas: ' . $duty['location_name'], $newEmp['emp_id'], $from, $duty['end_date']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    audit_log($me, 'DINAS_GANTI', $duty['duty_id'] . ' -> ' . $newId,
        $duty['full_name'] . ' diganti ' . $newEmp['full_name'] . ' mulai ' . fmt_date($from) . ' di ' . $duty['location_name'] . ($note !== '' ? ' (' . $note . ')' : ''));
    $info = '<p><b>' . htmlspecialchars($duty['full_name']) . '</b> digantikan oleh <b>' . htmlspecialchars($newEmp['full_name'])
        . '</b> untuk tugas dinas di <b>' . htmlspecialchars($duty['location_name']) . '</b> mulai ' . fmt_date($from)
        . ' s/d ' . fmt_date($duty['end_date']) . '.</p>' . ($note !== '' ? '<p>Catatan: ' . htmlspecialchars($note) . '</p>' : '')
        . '<p>Diubah oleh: ' . htmlspecialchars($me['full_name']) . '</p>';
    emersia_notify_managers('Ganti personel dinas: ' . $newEmp['full_name'] . ' menggantikan ' . $duty['full_name'], 'Ganti personel dinas', $info);
    emersia_mail_emp($newEmp['emp_id'], 'Anda ditugaskan dinas di ' . $duty['location_name'], 'Penugasan dinas pengganti',
        $info . '<p>Silakan absen seperti biasa (selfie & GPS) di lokasi tersebut.</p>');
    return $newId;
}

function action_swap_duty(array $me, array $d): array
{
    $duty = q_one('SELECT * FROM duties WHERE duty_id = ?', [(string)($d['dutyId'] ?? '')]);
    if (!$duty) throw new ApiError('Data tugas dinas tidak ditemukan.');
    if (!can_manage_duty_swap($me, $duty)) throw new ApiError('Anda hanya bisa mengganti personel untuk tugas dinas di Hotel Emersia.', 403);
    $newEmp = q_one('SELECT * FROM users WHERE emp_id = ? AND is_active = 1', [(string)($d['newEmpId'] ?? '')]);
    if (!$newEmp) throw new ApiError('Pilih karyawan pengganti.');
    $from = parse_date_any($d['fromDate'] ?? null);
    if (!$from) throw new ApiError('Tanggal mulai pengganti wajib diisi.');
    $note = mb_substr(trim((string)($d['note'] ?? '')), 0, 300);
    duty_swap_core($me, $duty, $newEmp, $from, $note);
    return ['success' => true, 'message' => $newEmp['full_name'] . ' sekarang bertugas di ' . $duty['location_name'] . ' mulai ' . fmt_date($from) . '.'];
}

/** decision: REPLACE (menggantikan tugas dutyId), EXTRA (tambahan, hanya tanggal itu), REJECT */
function action_verify_duty_attendance(array $me, array $d): array
{
    $isAdmin = $me['role'] === 'ADMIN';
    if (!$isAdmin && !is_emersia_coordinator($me)) throw new ApiError('Akses ditolak.', 403);
    $att = q_one("SELECT * FROM attendance WHERE att_id = ? AND verify_status = 'PENDING'", [(string)($d['attId'] ?? '')]);
    if (!$att) throw new ApiError('Absen ini sudah diverifikasi atau tidak ditemukan. Muat ulang data.');
    $emp = q_one('SELECT * FROM users WHERE emp_id = ?', [$att['emp_id']]);
    if (!$emp) throw new ApiError('Karyawan tidak ditemukan.');
    $decision = strtoupper((string)($d['decision'] ?? ''));
    $loc = str_replace(VERIFY_PENDING_LABEL, '', (string)$att['location_name']);

    if ($decision === 'REJECT') {
        $note = mb_substr(trim((string)($d['note'] ?? '')), 0, 300);
        audit_log($me, 'DINAS_VERIFIKASI_TOLAK', $att['att_id'] . ' ' . $att['full_name'],
            'Absen ' . fmt_date($att['date']) . ' masuk ' . fmt_time($att['checkin_time']) . ($att['checkout_time'] ? ' keluar ' . fmt_time($att['checkout_time']) : '')
            . ' di ' . $loc . ' (GPS ' . $att['latitude'] . ', ' . $att['longitude'] . '; foto ' . $att['checkin_photo'] . ') ditolak & dihapus.' . ($note !== '' ? ' Alasan: ' . $note : ''));
        q('DELETE FROM attendance WHERE att_id = ?', [$att['att_id']]);
        emersia_mail_emp($att['emp_id'], 'Absen ' . fmt_date($att['date']) . ' tidak disetujui', 'Absen tidak disetujui',
            '<p>Absen Anda tanggal ' . fmt_date($att['date']) . ' di ' . htmlspecialchars($loc) . ' tidak disetujui oleh ' . htmlspecialchars($me['full_name']) . '.</p>'
            . ($note !== '' ? '<p>Alasan: ' . htmlspecialchars($note) . '</p>' : '') . '<p>Hubungi HR bila ada pertanyaan.</p>');
        return ['success' => true, 'message' => 'Absen ' . $att['full_name'] . ' ditolak dan dihapus (tercatat di Log Aktivitas).'];
    }

    if ($decision === 'REPLACE') {
        $duty = q_one('SELECT * FROM duties WHERE duty_id = ?', [(string)($d['dutyId'] ?? '')]);
        if (!$duty || !is_emersia_duty($duty)) throw new ApiError('Pilih tugas dinas yang digantikan.');
        if (!($att['date'] >= $duty['start_date'] && $att['date'] <= $duty['end_date'])) throw new ApiError('Tugas dinas tersebut tidak aktif pada tanggal absen.');
        $note = mb_substr(trim((string)($d['note'] ?? '')), 0, 300);
        duty_swap_core($me, $duty, $emp, $att['date'], $note); // sekaligus menyetujui absen yang menunggu
        return ['success' => true, 'message' => 'Disetujui: ' . $emp['full_name'] . ' menggantikan ' . $duty['full_name'] . ' mulai ' . fmt_date($att['date']) . '.'];
    }

    if ($decision === 'EXTRA') {
        $base = q_one('SELECT * FROM duties WHERE duty_id = ?', [(string)$att['verify_duty_id']]);
        if (!$base) throw new ApiError('Tugas dinas lokasi ini sudah tidak ada. Pilih "Tolak" atau tambahkan tugas dinas secara manual.');
        if (q_one('SELECT duty_id FROM duties WHERE emp_id = ? AND ? BETWEEN start_date AND end_date', [$emp['emp_id'], $att['date']])) {
            throw new ApiError($emp['full_name'] . ' sudah punya tugas dinas pada tanggal ini.');
        }
        $newId = next_seq_id('duties', 'duty_id', 'DUTY');
        q('INSERT INTO duties (duty_id, emp_id, full_name, location_name, latitude, longitude, radius_meters, start_date, end_date, reason, created_by)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $newId, $emp['emp_id'], $emp['full_name'], $base['location_name'], $base['latitude'], $base['longitude'], $base['radius_meters'],
            $att['date'], $att['date'], 'Personel tambahan (verifikasi absen ' . fmt_date($att['date']) . ')', $me['full_name'],
        ]);
        q("UPDATE attendance SET verify_status = 'APPROVED', verify_by = ?, location_name = ? WHERE att_id = ?",
            [$me['full_name'], '📍 Dinas: ' . $base['location_name'], $att['att_id']]);
        audit_log($me, 'DINAS_VERIFIKASI_SETUJU', $att['att_id'] . ' ' . $att['full_name'],
            'Absen ' . fmt_date($att['date']) . ' di ' . $base['location_name'] . ' disetujui sebagai personel tambahan (' . $newId . ').');
        return ['success' => true, 'message' => 'Disetujui: ' . $emp['full_name'] . ' tercatat sebagai personel tambahan tanggal ' . fmt_date($att['date']) . '.'];
    }
    throw new ApiError('Pilihan verifikasi tidak dikenal.');
}
