<?php
// chat.php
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
$friends = [];
$selected_friend = null;
$conversation = [];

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

// === ОБРАБОТКА ОТПРАВКИ СООБЩЕНИЯ ===
if ($_POST && isset($_POST['send_message'])) {
    $receiver_id = (int)$_POST['receiver_id'];
    $text = trim($_POST['message_text'] ?? '');
    $file_path = null;

    // Проверка: является ли receiver_id другом
    $is_friend = false;
    foreach ($friends as $f) {
        if ($f['id'] == $receiver_id) {
            $is_friend = true;
            $selected_friend = $f;
            break;
        }
    }
    if (!$is_friend) {
        $message = '<div class="message error">Нельзя писать не другу</div>';
    } else {
        if (!empty($_FILES['file']['name'])) {
            $upload_dir = __DIR__ . '/uploads/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            $file_name = uniqid() . '_' . basename($_FILES['file']['name']);
            $file_path = 'uploads/' . $file_name;
            if (!move_uploaded_file($_FILES['file']['tmp_name'], $upload_dir . $file_name)) {
                $message = '<div class="message error">Ошибка загрузки файла</div>';
            }
        }

        if (!$message) {
            $stmt = $pdo->prepare("
                INSERT INTO messages (sender_id, receiver_id, message_text, file_path)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$user['id'], $receiver_id, $text ?: null, $file_path]);
            // Перенаправляем, чтобы избежать повторной отправки
            header("Location: chat.php?to=$receiver_id");
            exit;
        }
    }
}

// === ВЫБОР ДРУГА ===
if (isset($_GET['to'])) {
    $friend_id = (int)$_GET['to'];
    foreach ($friends as $f) {
        if ($f['id'] == $friend_id) {
            $selected_friend = $f;
            break;
        }
    }
    if ($selected_friend) {
        $stmt = $pdo->prepare("
            SELECT m.*, u.fullname as sender_name
            FROM messages m
            JOIN users u ON m.sender_id = u.id
            WHERE (m.sender_id = ? AND m.receiver_id = ?)
               OR (m.sender_id = ? AND m.receiver_id = ?)
            ORDER BY m.created_at ASC
        ");
        $stmt->execute([$user['id'], $friend_id, $friend_id, $user['id']]);
        $conversation = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Чат — FlowNote</title>
  <meta name="description" content="Общайтесь с друзьями в FlowNote: отправляйте сообщения и файлы в реальном времени.">
  <link rel="stylesheet" href="css/style.css">
  <style>
    html, body {
      height: 100%;
      margin: 0;
      padding: 0;
      overflow-x: hidden;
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

    /* ---- Правый блок (кнопки) ---- */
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

    /* ---- Выпадающее меню профиля ---- */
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
 .content { flex: 1; max-width: 1000px; margin: 0 auto; width: 100%; display: flex; gap: 24px; }
    .sidebar { width: 250px; background: var(--card-bg); border: 1px solid var(--border); border-radius: 12px; padding: 16px; }
    .chat-area { flex: 1; display: flex; flex-direction: column; }
    .page-title { text-align: center; margin: 0 0 16px; font-size: 24px; font-weight: 600; }
    .friend-list { list-style: none; padding: 0; margin: 0; }
   .friend-item {
  display: block;
  padding: 12px;
  border-radius: 8px;
  margin-bottom: 8px;
  cursor: pointer;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
    .friend-item:hover { background: var(--btn-primary); color: white; }
    .friend-item.active { background: var(--btn-primary); color: white; }
    .chat-header {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px 12px 0 0;
      padding: 16px;
      margin-bottom: 0;
    }
    .chat-messages {
      flex: 1;
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-top: none;
      border-radius: 0 0 12px 12px;
      padding: 16px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .message-item {
      max-width: 80%;
      padding: 10px 14px;
      border-radius: 18px;
      position: relative;
    }
    .message-sent {
      background: var(--btn-primary);
      color: white;
      align-self: flex-end;
      border-bottom-right-radius: 4px;
    }
    .message-received {
      background: #868484ff;
      color: #0a0a0aff;
      align-self: flex-start;
      border-bottom-left-radius: 4px;
    }
    .message-meta {
      font-size: 11px;
      margin-top: 4px;
      opacity: 0.8;
      text-align: right;
    }
    .file-preview {
      max-width: 100%;
      border-radius: 6px;
      margin-top: 6px;
    }
    .file-link {
      color: var(--btn-primary);
      text-decoration: underline;
      display: inline-block;
      margin-top: 6px;
    }
    .chat-input-area {
      margin-top: 16px;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .input-group {
      display: flex;
      gap: 10px;
    }
    .input-group input[type="text"] {
      flex: 1;
      padding: 12px;
      border: 1px solid var(--border);
      border-radius: 24px;
      font-size: 16px;
    }
    .input-group button {
      width: 44px;
      height: 44px;
      border-radius: 50%;
      background: var(--btn-primary);
      color: white;
      border: none;
      cursor: pointer;
      font-size: 18px;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .file-input-wrapper {
      position: relative;
      display: inline-block;
    }
    .file-input-wrapper input {
      position: absolute;
      left: 0;
      top: 0;
      opacity: 0;
      width: 100%;
      height: 100%;
      cursor: pointer;
    }
    .file-input-label {
      padding: 6px 12px;
      background: #e0e0e0;
      border-radius: 6px;
      cursor: pointer;
      font-size: 14px;
    }
    .back-link {
      display: inline-block;
      margin: 16px 0;
      color: var(--btn-primary);
      text-decoration: none;
    }
    .no-friend-selected {
      display: flex;
      align-items: center;
      justify-content: center;
      height: 100%;
      color: #777;
      font-style: italic;
    }
    @media (max-width: 768px) {
      .content { flex-direction: column; }
      .sidebar { width: 100%; }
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
      <!-- Список друзей -->
      <a href="dashboard.php" class="back-link">← Назад на главную</a>

      <div class="sidebar">
        <h3 class="page-title">Друзья</h3>
        <?php if (empty($friends)): ?>
          <p>Нет друзей для чата</p>
        <?php else: ?>
          <ul class="friend-list">
            <?php foreach ($friends as $f): ?>
              <li>
                <a href="chat.php?to=<?= $f['id'] ?>" 
                   class="friend-item <?= ($selected_friend && $selected_friend['id'] == $f['id']) ? 'active' : '' ?>">
                  <?= htmlspecialchars($f['fullname']) ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <!-- Область чата -->
      <div class="chat-area">
        <?php if (!$selected_friend): ?>
          <div class="no-friend-selected">
            <p>Выберите друга из списка, чтобы начать чат</p>
          </div>
        <?php else: ?>
          <div class="chat-header">
            <h3>Чат с <?= htmlspecialchars($selected_friend['fullname']) ?></h3>
          </div>
          <div class="chat-messages" id="chatMessages">
            <?php if (empty($conversation)): ?>
              <p style="text-align: center; color: #777; align-self: center;">История пуста</p>
            <?php else: ?>
              <?php foreach ($conversation as $msg): ?>
                <?php $isSent = $msg['sender_id'] == $user['id']; ?>
                <div class="message-item <?= $isSent ? 'message-sent' : 'message-received' ?>">
                  <?php if ($msg['message_text']): ?>
                    <?= htmlspecialchars($msg['message_text']) ?>
                  <?php endif; ?>
                  <?php if ($msg['file_path'] && file_exists(__DIR__ . '/' . $msg['file_path'])): ?>
                    <?php
                    $ext = pathinfo($msg['file_path'], PATHINFO_EXTENSION);
                    $isImage = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif']);
                    ?>
                    <?php if ($isImage): ?>
                      <img src="<?= htmlspecialchars($msg['file_path']) ?>" class="file-preview" alt="Файл">
                    <?php else: ?>
                      <a href="<?= htmlspecialchars($msg['file_path']) ?>" target="_blank" class="file-link">📎 Файл</a>
                    <?php endif; ?>
                  <?php endif; ?>
                  <div class="message-meta">
                    <?= date('d.m.Y H:i', strtotime($msg['created_at'])) ?>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <!-- Форма отправки -->
          <form method="POST" enctype="multipart/form-data" class="chat-input-area">
            <input type="hidden" name="receiver_id" value="<?= $selected_friend['id'] ?>">
            <div class="input-group">
              <input type="text" name="message_text" placeholder="Введите сообщение..." autocomplete="off">
              <button type="submit" name="send_message">➤</button>
            </div>
            <div class="file-input-wrapper">
              <label class="file-input-label">📎 Прикрепить файл</label>
              <input type="file" name="file">
            </div>
          </form>
        <?php endif; ?>

        <?= $message ?>
      </div>
    </div>
  </div>
</body>
</html>