<?php
session_start();
require 'db.php';

// Admin lang ang makakapasok
if (!isset($_SESSION['user']) || ($_SESSION['role'] ?? '') !== 'Administrator') {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function flash($msg, $type, $password = '') {
    $_SESSION['flash_message']  = $msg;
    $_SESSION['flash_type']     = $type;
    $_SESSION['flash_password'] = $password;
}

// ---------- Approve / Reject ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        flash('Invalid request. Please try again.', 'error');
    } else {
        $id     = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM access_requests WHERE id = ? AND status = 'pending'");
        $stmt->execute([$id]);
        $req = $stmt->fetch();

        if (!$req) {
            flash('Request not found or already processed.', 'error');
        } elseif ($action === 'approve') {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $check->execute([$req['email']]);

            if ($check->fetch()) {
                flash('This email already has an account.', 'error');
            } else {
                $tempPassword = bin2hex(random_bytes(4));

                $pdo->beginTransaction();
                $ins = $pdo->prepare('INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, ?)');
                $ins->execute([
                    $req['full_name'],
                    $req['email'],
                    password_hash($tempPassword, PASSWORD_DEFAULT),
                    $req['role'],
                ]);
                $pdo->prepare("UPDATE access_requests SET status = 'approved' WHERE id = ?")->execute([$id]);
                $pdo->commit();

                flash('Approved. Account created for ' . $req['email'] . '.', 'success', $tempPassword);
            }
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE access_requests SET status = 'rejected' WHERE id = ?")->execute([$id]);
            flash('Request rejected.', 'success');
        }
    }

    header('Location: approval.php');
    exit;
}

// ---------- Flash messages ----------
$message      = $_SESSION['flash_message']  ?? '';
$msgType      = $_SESSION['flash_type']     ?? '';
$tempPassword = $_SESSION['flash_password'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_type'], $_SESSION['flash_password']);

// ---------- Data ----------
$me = $pdo->prepare('SELECT full_name, role FROM users WHERE email = ?');
$me->execute([$_SESSION['user']]);
$admin = $me->fetch() ?: ['full_name' => $_SESSION['user'], 'role' => 'Administrator'];

$initials = strtoupper(substr($admin['full_name'], 0, 1));
if (strpos($admin['full_name'], ' ') !== false) {
    $initials .= strtoupper(substr(strrchr($admin['full_name'], ' '), 1, 1));
}

$requests      = $pdo->query('SELECT * FROM access_requests ORDER BY created_at DESC')->fetchAll();
$pendingCount  = count(array_filter($requests, fn($r) => $r['status'] === 'pending'));
$scheduleCount = 10; // sample

$currentPage = basename($_SERVER['PHP_SELF']);

$navMain = [
    ['href' => 'dashboard.php',         'label' => 'Dashboard',         'icon' => '▦'],
    ['href' => 'room-availability.php', 'label' => 'Room Availability', 'icon' => '🏢'],
    ['href' => 'room-plotting.php',     'label' => 'Room Plotting',     'icon' => '＋'],
    ['href' => 'schedule-calendar.php', 'label' => 'Schedule Calendar', 'icon' => '🗓'],
    ['href' => 'schedule-reports.php',  'label' => 'Schedule Reports',  'icon' => '📊'],
];
$navManage = [
    ['href' => 'programs-sections.php',   'label' => 'Programs & Sections',   'icon' => '📚'],
    ['href' => 'professors-subjects.php', 'label' => 'Professors & Subjects', 'icon' => '👨‍🏫'],
    ['href' => 'room-management.php',     'label' => 'Room Management',       'icon' => '🚪'],
    ['href' => 'approval.php',            'label' => 'Access Requests',       'icon' => '🔑', 'badge' => $pendingCount],
    ['href' => 'audit-log.php',           'label' => 'Audit Log',             'icon' => '📜'],
    ['href' => 'schedule-approvals.php',  'label' => 'Schedule Approvals',    'icon' => '✔'],
];

$statusLabels = ['pending' => 'Pending Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Requests – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f7f7f9; color: #111827;
            display: flex; min-height: 100vh;
        }

        /* ---------- Sidebar ---------- */
        .sidebar {
            width: 220px; background: #fff; border-right: 1px solid #ececf1;
            padding: 18px 14px; position: fixed; top: 0; bottom: 0; left: 0;
            display: flex; flex-direction: column; overflow-y: auto;
        }
        .brand { display: flex; align-items: center; gap: 10px; padding: 0 4px; margin-bottom: 18px; }
        .brand img { width: 38px; height: 38px; object-fit: contain; }
        .brand-name { font-weight: 700; font-size: 13px; }
        .brand-sub  { font-size: 9px; color: #9ca3af; letter-spacing: .04em; }

        .campus {
            border: 1px solid #ececf1; border-radius: 10px; padding: 9px 12px;
            margin-bottom: 18px; font-size: 11px; font-weight: 600;
        }
        .campus small { display: block; font-size: 9px; font-weight: 400; color: #9ca3af; margin-top: 2px; }

        .nav-label {
            font-size: 9px; text-transform: uppercase; letter-spacing: .1em;
            color: #9ca3af; margin: 14px 8px 6px;
        }
        .nav a {
            display: flex; align-items: center; gap: 10px;
            padding: 8px 10px; border-radius: 8px; margin-bottom: 2px;
            color: #4b5563; text-decoration: none; font-size: 12px;
        }
        .nav a:hover { background: #f5f5f7; }
        .nav a.active { background: #fdf2f8; color: #9d174d; font-weight: 600; }
        .nav .ico { width: 16px; text-align: center; font-size: 12px; }
        .nav .badge {
            margin-left: auto; background: #fce7f3; color: #9d174d;
            font-size: 9px; font-weight: 700; padding: 1px 6px; border-radius: 99px;
        }

        .help {
            margin-top: auto; border: 1px solid #ececf1; border-radius: 10px;
            padding: 12px; font-size: 10px; color: #6b7280;
        }
        .help strong { display: block; color: #111827; font-size: 11px; margin-bottom: 3px; }
        .help a { color: #9d174d; font-weight: 600; text-decoration: none; }

        .user {
            margin-top: 14px; padding-top: 12px; border-top: 1px solid #ececf1;
            display: flex; align-items: center; gap: 9px;
        }
        .avatar {
            width: 30px; height: 30px; border-radius: 50%; background: #fce7f3; color: #9d174d;
            display: grid; place-items: center; font-size: 11px; font-weight: 700;
        }
        .user-name { font-size: 11px; font-weight: 600; }
        .user-role { font-size: 9px; color: #9ca3af; }
        .logout { margin-left: auto; font-size: 10px; color: #6b7280; text-decoration: none; }

        /* ---------- Main ---------- */
        .main { margin-left: 220px; flex: 1; padding: 22px 30px; }

        .topbar {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 11px; color: #6b7280; margin-bottom: 26px;
        }
        .topbar .crumb span { color: #111827; font-weight: 600; }
        .topbar .right { display: flex; align-items: center; gap: 14px; }
        .topbar .semester { color: #9d174d; }
        .topbar .mini-avatar {
            width: 26px; height: 26px; border-radius: 50%; background: #fce7f3; color: #9d174d;
            display: grid; place-items: center; font-size: 10px; font-weight: 700;
        }

        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; }
        .eyebrow { font-size: 9px; letter-spacing: .12em; text-transform: uppercase; color: #9ca3af; margin-bottom: 6px; }
        .head h1 { font-size: 28px; font-weight: 700; margin-bottom: 4px; }
        .head p  { font-size: 12px; color: #6b7280; }
        .btn-create {
            background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff;
            border: none; border-radius: 8px; padding: 10px 16px;
            font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap;
        }

        .meta {
            display: flex; justify-content: space-between; align-items: center;
            margin: 22px 0 14px; font-size: 11px; color: #6b7280;
        }
        .meta .dot { color: #db2777; }
        .meta .filter { display: flex; align-items: center; gap: 8px; }
        .meta .select {
            border: 1px solid #e5e7eb; background: #fff; border-radius: 7px;
            padding: 6px 10px; font-size: 11px; color: #111827;
        }

        /* ---------- Alerts ---------- */
        .alert { border-radius: 8px; padding: 11px 14px; font-size: 12px; margin-bottom: 16px; }
        .alert-success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert code {
            display: inline-block; margin-top: 6px; padding: 4px 8px;
            background: #fff; border: 1px solid #d1d5db; border-radius: 6px;
            font-size: 13px; font-weight: 700; letter-spacing: .05em; color: #111827;
        }

        /* ---------- Tabs ---------- */
        .tabs { display: inline-flex; background: #f0f0f3; border-radius: 9px; padding: 3px; gap: 2px; }
        .tabs a {
            padding: 7px 12px; border-radius: 7px; font-size: 11px; color: #6b7280;
            text-decoration: none; font-weight: 500;
        }
        .tabs a.active { background: #fff; color: #111827; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        .tabs a .count {
            display: inline-block; background: #fce7f3; color: #9d174d;
            font-size: 9px; padding: 1px 5px; border-radius: 99px; margin-left: 4px;
        }

        /* ---------- Table ---------- */
        .table-card { background: #fff; border: 1px solid #ececf1; border-radius: 12px; overflow: hidden; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th {
            text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; font-weight: 600; padding: 12px 16px; border-bottom: 1px solid #ececf1;
        }
        td { padding: 14px 16px; border-bottom: 1px solid #f3f3f6; color: #374151; vertical-align: middle; }
        tr:last-child td { border-bottom: none; }
        .who strong { display: block; font-size: 12px; color: #111827; }
        .who small  { font-size: 10px; color: #9ca3af; }
        .col-actions { text-align: right; }

        .status {
            display: inline-block; font-size: 10px; font-weight: 600;
            padding: 4px 9px; border-radius: 99px;
        }
        .status.pending  { background: #fdf2f8; color: #9d174d; }
        .status.rejected { background: #fef2f2; color: #b91c1c; }
        .status.approved { background: #ecfdf5; color: #047857; }

        .actions { display: inline-flex; gap: 8px; }
        .btn {
            border-radius: 7px; padding: 7px 14px; font-size: 11px; font-weight: 600;
            cursor: pointer; font-family: inherit;
        }
        .btn-reject { background: #fff; color: #b91c1c; border: 1px solid #fecaca; }
        .btn-reject:hover { background: #fef2f2; }
        .btn-approve { background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff; border: none; }
        .btn-approve:hover { background: linear-gradient(90deg, #5e1639 0%, #430520 100%); }

        .empty { text-align: center; padding: 36px; color: #9ca3af; font-size: 12px; }

        .footer {
            display: flex; justify-content: space-between; margin-top: 16px;
            font-size: 10px; color: #9ca3af;
        }

        @media (max-width: 900px) {
            .sidebar { display: none; }
            .main { margin-left: 0; padding: 16px; }
        }
    </style>
</head>
<body>

<!-- ============ SIDEBAR ============ -->
<aside class="sidebar">
    <div class="brand">
        <img src="logo.png" alt="CCSJDM logo">
        <div>
            <div class="brand-name">Class Scheduler</div>
            <div class="brand-sub">CCSJDM</div>
        </div>
    </div>

    <div class="campus">
        Main Campus
        <small>Academic Year 2025–2026</small>
    </div>

    <div class="nav-label">Workspace</div>
    <nav class="nav">
        <?php foreach ($navMain as $item): ?>
            <a href="<?= $item['href'] ?>" class="<?= $currentPage === $item['href'] ? 'active' : '' ?>">
                <span class="ico"><?= $item['icon'] ?></span>
                <?= htmlspecialchars($item['label']) ?>
                <?php if (!empty($item['badge'])): ?><span class="badge"><?= $item['badge'] ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="nav-label">Management</div>
    <nav class="nav">
        <?php foreach ($navManage as $item): ?>
            <a href="<?= $item['href'] ?>" class="<?= $currentPage === $item['href'] ? 'active' : '' ?>">
                <span class="ico"><?= $item['icon'] ?></span>
                <?= htmlspecialchars($item['label']) ?>
                <?php if (!empty($item['badge'])): ?><span class="badge"><?= $item['badge'] ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="help">
        <strong>A little help with planning?</strong>
        Make room for the best schedule.<br>
        <a href="#">View quick guide →</a>
    </div>

    <div class="user">
        <div class="avatar"><?= htmlspecialchars($initials) ?></div>
        <div>
            <div class="user-name"><?= htmlspecialchars($admin['full_name']) ?></div>
            <div class="user-role"><?= htmlspecialchars($admin['role']) ?></div>
        </div>
        <a href="logout.php" class="logout">Logout</a>
    </div>
</aside>

<!-- ============ MAIN ============ -->
<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Access Requests</span></div>
        <div class="right">
            <span class="semester">● First Semester, AY 2025–2026</span>
            <span>🔔</span>
            <span class="mini-avatar"><?= htmlspecialchars($initials) ?></span>
        </div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Access Requests</h1>
            <p>Plan, coordinate, and keep your campus connected.</p>
        </div>
        <a href="create-schedule.php" class="btn-create">+ Create schedule</a>
    </div>

    <div class="meta">
        <div><span class="dot">●</span> <?= date('l, F j, Y') ?> · Week 9 of 18</div>
        <div class="filter">
            <span>Viewing as</span>
            <span class="select"><?= htmlspecialchars($admin['role']) ?> ⌄</span>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>">
            <?= htmlspecialchars($message) ?>
            <?php if ($tempPassword): ?>
                <br>Temporary password (ibigay sa user at palitan agad):
                <code><?= htmlspecialchars($tempPassword) ?></code>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="tabs">
        <a href="approval.php" class="active">Access requests <span class="count"><?= $pendingCount ?></span></a>
        <a href="schedule-approvals.php">Schedules <span class="count"><?= $scheduleCount ?></span></a>
    </div>

    <div style="height:12px"></div>

    <div class="table-card">
        <?php if (empty($requests)): ?>
            <div class="empty">Walang access request.</div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Applicant</th>
                    <th>Program</th>
                    <th>Requested role</th>
                    <th>Status</th>
                    <th class="col-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td class="who">
                            <strong><?= htmlspecialchars($r['full_name']) ?></strong>
                            <small><?= htmlspecialchars($r['email']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($r['department']) ?></td>
                        <td><?= htmlspecialchars($r['role']) ?></td>
                        <td>
                            <span class="status <?= htmlspecialchars($r['status']) ?>">
                                <?= htmlspecialchars($statusLabels[$r['status']] ?? $r['status']) ?>
                            </span>
                        </td>
                        <td class="col-actions">
                            <?php if ($r['status'] === 'pending'): ?>
                                <div class="actions">
                                    <form method="post" onsubmit="return confirm('Reject this request?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <button type="submit" class="btn btn-reject">Reject</button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Approve this request and create the account?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="btn btn-approve">Approve</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <div class="footer">
        <span>Requests are reviewed by the system administrator.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

</body>
</html>