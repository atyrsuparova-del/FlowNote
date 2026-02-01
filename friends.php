<?php
// friends.php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireAuth();
$user = getCurrentUser();
if (!$user) {
    header('Location: index.php');
    exit;
}

$pdo = getDbConnection();
$message = '';
$search_results = [];
$incoming_requests = [];
$friends = [];

// === ОБРАБОТКА ПОИСКА ===
if ($_GET && isset($_GET['search'])) {
    $search = trim($_GET['search']);
    if ($search) {
        $stmt = $pdo->prepare("
            SELECT id, username, fullname 
            FROM users 
            WHERE username LIKE ? AND id != ?
            LIMIT 10
        ");
        $stmt->execute(["%$search%", $user['id']]);
        $search_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// === ОБРАБОТКА ОТПРАВКИ ЗАПРОСА ===
if ($_POST && isset($_POST['send_request'])) {
    $friend_id = (int)$_POST['friend_id'];
    if ($friend_id === $user['id']) {
        $message = '<div class="message error">Нельзя добавить себя в друзья</div>';
    } else {
        $stmt = $pdo->prepare("
            SELECT id FROM friendships 
            WHERE (user_id = ? AND friend_id = ?) 
               OR (user_id = ? AND friend_id = ?)
        ");
        $stmt->execute([$user['id'], $friend_id, $friend_id, $user['id']]);
        if ($stmt->fetch()) {
            $message = '<div class="message error">Запрос уже отправлен или вы уже друзья</div>';
        } else {
            $stmt = $pdo->prepare("INSERT INTO friendships (user_id, friend_id, status) VALUES (?, ?, 'pending')");
            $stmt->execute([$user['id'], $friend_id]);
            $message = '<div class="message success">Запрос на дружбу отправлен!</div>';
        }
    }
}

// === ПРИНЯТЬ ЗАПРОС ===
if ($_POST && isset($_POST['accept_request'])) {
    $request_id = (int)$_POST['request_id'];
    $stmt = $pdo->prepare("UPDATE friendships SET status = 'accepted' WHERE id = ? AND friend_id = ?");
    $stmt->execute([$request_id, $user['id']]);
    header('Location: friends.php?msg=accepted');
    exit;
}

// === ОТКЛОНИТЬ ЗАПРОС ===
if ($_POST && isset($_POST['reject_request'])) {
    $request_id = (int)$_POST['request_id'];
    $stmt = $pdo->prepare("DELETE FROM friendships WHERE id = ? AND friend_id = ?");
    $stmt->execute([$request_id, $user['id']]);
    header('Location: friends.php?msg=rejected');
    exit;
}

// === СООБЩЕНИЯ ===
if (isset($_GET['msg'])) {
    $msgMap = [
        'accepted' => '<div class="message success">Запрос принят!</div>',
        'rejected' => '<div class="message success">Запрос отклонён</div>'
    ];
    $message = $msgMap[$_GET['msg']] ?? '';
}

// === ЗАГРУЗКА ВХОДЯЩИХ ЗАПРОСОВ ===
$stmt = $pdo->prepare("
    SELECT f.id, f.user_id, u.username, u.fullname
    FROM friendships f
    JOIN users u ON f.user_id = u.id
    WHERE f.friend_id = ? AND f.status = 'pending'
    ORDER BY f.created_at DESC
");
$stmt->execute([$user['id']]);
$incoming_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === ЗАГРУЗКА ДРУЗЕЙ ===
$stmt = $pdo->prepare("
    SELECT u.id, u.username, u.fullname
    FROM friendships f
    JOIN users u ON 
        CASE 
            WHEN f.user_id = ? THEN f.friend_id 
            ELSE f.user_id 
        END = u.id
    WHERE (f.user_id = ? OR f.friend_id = ?) 
      AND f.status = 'accepted'
    ORDER BY u.fullname
");
$stmt->execute([$user['id'], $user['id'], $user['id']]);
$friends = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Друзья — FlowNote</title>
  <meta name="description" content="Добавляйте друзей в FlowNote, отправляйте запросы и управляйте совместными задачами и категориями.">
  <link rel="stylesheet" href="css/style.css">
  <style>
    html, body {
      height: 100%;
      margin: 0;
      padding: 0;
      overflow-x: hidden;
      font-family: 'Segoe UI', sans-serif;
    }

    .full-container {
      min-height: 100vh;
      padding: 20px;
      display: flex;
      flex-direction: column;
    }

    header {
      background: var(--header-bg);
      color: var(--header-text);
      padding: 16px 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      position: relative;
      border-radius: 12px;
      margin-bottom: 32px;
    }

    header .logo {
      font-size: 24px;
      font-weight: bold;
      color: #f5f5f5ff;
    }

    header .welcome {
      flex: 1;
      text-align: center;
      font-size: 18px;
      font-weight: 500;
      margin: 0 30px;
    }

    .header-right {
      position: relative;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .avatar-btn {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.15);
      color: white;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 20px;
      border: none;
      margin-right: 40px;
      transition: background 0.2s, transform 0.2s;
      position: relative;
      z-index: 2;
    }

    .theme-toggle {
      position: absolute;
      top: 14px;
      right: 14px;
      width: 40px;
      height: 40px;
      border: none;
      border-radius: 50%;
      background: rgba(255,255,255,0.2);
      color: white;
      font-size: 18px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .avatar-btn:hover,
    .theme-toggle:hover {
      background: rgba(255, 255, 255, 0.3);
      transform: scale(1.05);
    }

    .profile-menu {
      position: absolute;
      top: calc(100% + 8px);
      right: 0;
      background: var(--bg);
      color: var(--text);
      border: 1px solid var(--border);
      border-radius: 10px;
      box-shadow: 0 8px 25px rgba(0,0,0,0.15);
      width: 200px;
      z-index: 1000;
      padding: 16px;
      display: none;
      opacity: 0;
      transform: translateY(-10px);
      transition: all 0.2s ease;
    }

    .profile-menu.show {
      display: block;
      opacity: 1;
      transform: translateY(0);
    }

    .profile-menu .user-name {
      font-weight: 600;
      margin-bottom: 12px;
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border);
    }

    .profile-menu .logout-link {
      display: block;
      padding: 10px 14px;
      background: var(--btn-primary);
      color: white;
      text-align: center;
      text-decoration: none;
      border-radius: 8px;
      font-size: 14px;
      transition: background 0.2s;
    }

    .profile-menu .logout-link:hover {
      background: var(--btn-hover);
    }

    /* ——— Центрирование контента ——— */
    .content {
      width: 100%;
      margin: 0;
      padding: 0;
    }

    .content-wrapper {
      max-width: 1000px;
      margin: 0 auto;
      width: 100%;
      padding: 0 20px;
      box-sizing: border-box;
    }

    .page-title {
      text-align: center;
      margin: 16px 0 24px;
      font-size: 28px;
      font-weight: 600;
    }

    .message {
      padding: 12px;
      margin: 16px 0;
      border-radius: 8px;
      text-align: center;
    }

    .message.success { background: #e8f5e9; color: #2e7d32; }
    .message.error { background: #ffebee; color: #c62828; }

    .search-form {
      display: flex;
      flex-direction: column;
      gap: 10px;
      margin-bottom: 24px;
      max-width: 400px;
    }

    .search-form input {
      padding: 12px;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 16px;
    }

    .search-form button {
      padding: 12px;
      background: var(--btn-primary);
      color: white;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      font-size: 16px;
      font-weight: 500;
    }

    .section {
      margin-bottom: 32px;
    }

    .section h2 {
      margin-bottom: 16px;
      font-size: 20px;
    }

    .user-card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 12px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .user-info {
      flex: 1;
    }

    .user-name {
      font-weight: bold;
      font-size: 16px;
    }

    .user-username {
      color: #777;
      font-size: 14px;
    }

    .user-actions {
      display: flex;
      gap: 8px;
    }

    .user-actions form {
      margin: 0;
    }

    .user-actions button {
      padding: 8px 12px;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      font-size: 14px;
    }

    .btn-primary { background: var(--btn-primary); color: white; }
    .btn-danger { background: #f44336; color: white; }
    .btn-success { background: #4CAF50; color: white; }

    .back-link {
      display: inline-block;
      margin: 16px 0;
      color: var(--btn-primary);
      text-decoration: none;
    }

    @media (max-width: 600px) {
      header {
        flex-direction: column;
        gap: 12px;
        text-align: center;
      }

      .header-right {
        margin-right: 0;
      }

      .user-actions {
        flex-direction: column;
        gap: 6px;
      }

      .user-card {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
      }
    }
  </style>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const saved = localStorage.getItem('theme') || 'light';
      document.documentElement.setAttribute('data-theme', saved);
      document.querySelector('.theme-toggle').textContent = saved === 'dark' ? '☀️' : '🌙';
      document.querySelector('.theme-toggle').addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('theme', next);
        document.querySelector('.theme-toggle').textContent = next === 'dark' ? '☀️' : '🌙';
      });

      const avatar = document.getElementById('avatar-btn');
      const menu = document.getElementById('profile-menu');
      if (avatar && menu) {
        avatar.addEventListener('click', (e) => {
          e.stopPropagation();
          menu.classList.toggle('show');
        });
        document.addEventListener('click', (e) => {
          if (!menu.contains(e.target) && e.target !== avatar) {
            menu.classList.remove('show');
          }
        });
      }
    });
  </script>
</head>
<body>
  <div class="full-container">
    <header>
      <div class="logo">FlowNote</div>
      
      <div class="welcome">
        Привет, <?= htmlspecialchars($user['fullname']) ?>!
      </div>
      
      <div class="header-right">
        <button id="avatar-btn" class="avatar-btn" title="Профиль">👤</button>
    
        <div id="profile-menu" class="profile-menu">
          <div class="user-name">@<?= htmlspecialchars($user['username']) ?></div>
          <a href="logout.php" class="logout-link">Выйти</a>
        </div>
      </div>

      <button class="theme-toggle" title="Сменить тему">🌙</button>
    </header>

    <div class="content">
      <div class="content-wrapper">
        <h1 class="page-title">Друзья</h1>
        <a href="dashboard.php" class="back-link">← Назад на главную</a>

        <?= $message ?>

        <!-- Поиск друзей -->
        <div class="section">
          <h2>Найти друзей</h2>
          <form method="GET" class="search-form">
            <input type="text" name="search" placeholder="Введите имя пользователя..." value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" required>
            <button type="submit">Найти</button>
          </form>

          <?php if (!empty($search_results)): ?>
            <h3>Результаты поиска:</h3>
            <?php foreach ($search_results as $u): ?>
              <div class="user-card">
                <div class="user-info">
                  <div class="user-name"><?= htmlspecialchars($u['fullname']) ?></div>
                  <div class="user-username">@<?= htmlspecialchars($u['username']) ?></div>
                </div>
                <form method="POST">
                  <input type="hidden" name="friend_id" value="<?= (int)$u['id'] ?>">
                  <button type="submit" name="send_request" class="btn-primary">Добавить в друзья</button>
                </form>
              </div>
            <?php endforeach; ?>
          <?php elseif (isset($_GET['search'])): ?>
            <p>Пользователи не найдены</p>
          <?php endif; ?>
        </div>

        <!-- Входящие запросы -->
        <?php if (!empty($incoming_requests)): ?>
          <div class="section">
            <h2>Входящие запросы (<?= count($incoming_requests) ?>)</h2>
            <?php foreach ($incoming_requests as $req): ?>
              <div class="user-card">
                <div class="user-info">
                  <div class="user-name"><?= htmlspecialchars($req['fullname']) ?></div>
                  <div class="user-username">@<?= htmlspecialchars($req['username']) ?></div>
                </div>
                <div class="user-actions">
                  <form method="POST">
                    <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                    <button type="submit" name="accept_request" class="btn-success">Принять</button>
                  </form>
                  <form method="POST">
                    <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                    <button type="submit" name="reject_request" class="btn-danger">Отклонить</button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <!-- Список друзей -->
        <div class="section">
          <h2>Ваши друзья (<?= count($friends) ?>)</h2>
          <?php if (empty($friends)): ?>
            <p>У вас пока нет друзей</p>
          <?php else: ?>
            <?php foreach ($friends as $f): ?>
              <div class="user-card">
                <div class="user-info">
                  <div class="user-name"><?= htmlspecialchars($f['fullname']) ?></div>
                  <div class="user-username">@<?= htmlspecialchars($f['username']) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</body>
</html>