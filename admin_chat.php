<?php
include 'config.php';

// Cek jika user adalah Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit;
}
$admin_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

// Fetch users who have chatted with this admin (portable + ONLY_FULL_GROUP_BY safe)
$chat_users = [];

// Step 1: aggregate by user_id for this admin
$sqlAgg = "
    SELECT s.user_id AS uid,
           MAX(m.created_at) AS last_message_time,
           SUM(CASE WHEN m.is_read = 0 AND m.receiver_id = ? THEN 1 ELSE 0 END) AS unread_count
    FROM chat_sessions s
    JOIN chat_messages m ON s.id = m.session_id
    WHERE s.admin_id = ?
    GROUP BY s.user_id
    ORDER BY last_message_time DESC
";
$stmtAgg = $conn->prepare($sqlAgg);
if ($stmtAgg) {
    $stmtAgg->bind_param("ii", $admin_id, $admin_id);
    $stmtAgg->execute();
    $resAgg = $stmtAgg->get_result();
    $userRows = [];
    while ($r = $resAgg->fetch_assoc()) { $userRows[] = $r; }
    $stmtAgg->close();

    // Step 2: fetch user details per uid (small N, acceptable)
    foreach ($userRows as $ur) {
        $uid = (int)$ur['uid'];
        $stmtU = $conn->prepare('SELECT id_user, username, nama_lengkap FROM users WHERE id_user = ? LIMIT 1');
        if ($stmtU) {
            $stmtU->bind_param('i', $uid);
            $stmtU->execute();
            $userRes = $stmtU->get_result();
            if ($u = $userRes->fetch_assoc()) {
                $chat_users[] = [
                    'id_user' => $u['id_user'],
                    'username' => $u['username'],
                    'nama_lengkap' => $u['nama_lengkap'],
                    'last_message_time' => $ur['last_message_time'],
                    'unread_count' => (int)$ur['unread_count'],
                ];
            }
            $stmtU->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Chat Pelanggan</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="chat/admin_chat.css">
</head>
<body>

    <header class="site-header">
        <div class="container header-inner">
            <a href="admin.php" class="brand">Admin <span>Jasa Las</span></a>
            <div class="top-actions">
                <span class="welcome-user">Admin: <?php echo htmlspecialchars($username); ?></span>
                <form action="logout.php" method="POST" style="display:inline-block; margin:0;">
                    <?php echo csrf_input(); ?>
                    <button type="submit" class="btn ghost small">Logout</button>
                </form>
            </div>
        </div>
    </header>

    <main>
        <div class="container">
            <div class="admin-wrap">
                <!-- Admin Sidebar -->
                <aside class="admin-side">
                    <button onclick="location.href='admin.php'">Manajemen Pesanan</button>
                    <button onclick="location.href='admin_history.php'">Histori & Laporan</button>
                    <button class="active" onclick="location.href='admin_chat.php'">Chat Pelanggan</button>
                </aside>
                
                <!-- Admin Main Content -->
                <section class="admin-main">
                    <div class="topbar">
                        <h3>Chat Pelanggan</h3>
                    </div>

                    <div class="admin-chat-layout">
                        <div class="user-list">
                            <?php if (empty($chat_users)): ?>
                                <p class="muted">Belum ada chat.</p>
                            <?php else: ?>
                                <?php foreach ($chat_users as $user): ?>
                                <div class="user-item" data-user-id="<?php echo $user['id_user']; ?>">
                                    <strong><?php echo htmlspecialchars($user['nama_lengkap'] ?: $user['username']); ?></strong>
                                    <?php if ($user['unread_count'] > 0): ?>
                                        <span class="unread-badge"><?php echo $user['unread_count']; ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="chat-area">
                            <div class="chat-box" id="chat-box">
                                <div class="chat-placeholder">
                                    <p>Pilih user untuk memulai chat.</p>
                                </div>
                            </div>
                            <div class="chat-input" style="display: none;">
                                <input type="text" id="message" placeholder="Ketik balasan...">
                                <button id="send-btn">Kirim</button>
                            </div>
                        </div>
                    </div>

                </section>
            </div>
        </div>
    </main>
    <script>
        // Pass admin ID and initial user ID (if any) to JavaScript
        const adminId = <?php echo $admin_id; ?>;
        let currentUserId = null;
    </script>
    <script src="chat/admin_chat.js"></script>
</body>
</html>
