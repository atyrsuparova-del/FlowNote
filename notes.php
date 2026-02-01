<?php
// notes.php — с поддержкой категорий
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
$editing_note = null;

// === ЗАГРУЗКА КАТЕГОРИЙ ===
$stmt = $pdo->prepare("SELECT id, name FROM categories WHERE user_id = ? ORDER BY name");
$stmt->execute([$user['id']]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === ОБРАБОТКА РЕДАКТИРОВАНИЯ ===
if ($_POST && isset($_POST['edit_note_id'])) {
    $note_id = (int)$_POST['edit_note_id'];
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;

    $stmt = $pdo->prepare("SELECT id FROM notes WHERE id = ? AND user_id = ?");
    $stmt->execute([$note_id, $user['id']]);
    if (!$stmt->fetch()) {
        $message = '<div class="message error">Заметка не найдена</div>';
    } elseif (!$title) {
        $message = '<div class="message error">Укажите название заметки</div>';
    } else {
        $file_path = null;
        if (!empty($_FILES['file']['name'])) {
            $upload_dir = __DIR__ . '/uploads/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            $file_name = uniqid() . '_' . basename($_FILES['file']['name']);
            $file_path = 'uploads/' . $file_name;
            if (!move_uploaded_file($_FILES['file']['tmp_name'], $upload_dir . $file_name)) {
                $message = '<div class="message error">Ошибка загрузки файла</div>';
            }
        }

        $stmt = $pdo->prepare("
            UPDATE notes 
            SET title = ?, description = ?, category_id = ?" . ($file_path ? ", file_path = ?" : "") . "
            WHERE id = ?
        ");
        $params = [$title, $desc, $category_id];
        if ($file_path) $params[] = $file_path;
        $params[] = $note_id;
        $stmt->execute($params);
        header('Location: notes.php?msg=updated');
        exit;
    }
}

// === ОБРАБОТКА СОЗДАНИЯ ===
if ($_POST && isset($_POST['create_note'])) {
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;

    if (!$title) {
        $message = '<div class="message error">Укажите название заметки</div>';
    } else {
        $file_path = null;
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
                INSERT INTO notes (user_id, title, description, category_id, file_path, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$user['id'], $title, $desc, $category_id, $file_path]);
            header('Location: notes.php?msg=created');
            exit;
        }
    }
}

// === ОБРАБОТКА УДАЛЕНИЯ ===
if ($_POST && isset($_POST['delete_note'])) {
    $note_id = (int)$_POST['delete_note'];
    $stmt = $pdo->prepare("DELETE FROM notes WHERE id = ? AND user_id = ?");
    $stmt->execute([$note_id, $user['id']]);
    header('Location: notes.php?msg=deleted');
    exit;
}

// === СООБЩЕНИЯ ===
if (isset($_GET['msg'])) {
    $msgMap = [
        'created' => '<div class="message success">Заметка создана!</div>',
        'updated' => '<div class="message success">Заметка обновлена!</div>',
        'deleted' => '<div class="message success">Заметка удалена!</div>'
    ];
    $message = $msgMap[$_GET['msg']] ?? '';
}

// === ЗАГРУЗКА ЗАМЕТОК С КАТЕГОРИЯМИ ===
$stmt = $pdo->prepare("
    SELECT n.*, c.name AS category_name 
    FROM notes n
    LEFT JOIN categories c ON n.category_id = c.id
    WHERE n.user_id = ?
    ORDER BY n.created_at DESC
");
$stmt->execute([$user['id']]);
$notes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === РЕЖИМ РЕДАКТИРОВАНИЯ ===
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM notes WHERE id = ? AND user_id = ?");
    $stmt->execute([$edit_id, $user['id']]);
    $editing_note = $stmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Заметки — FlowNote</title>
  <meta name="description" content="Создавайте и управляйте заметками в FlowNote: добавляйте описание, прикрепляйте файлы и сохраняйте важную информацию.">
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

    .content {
      flex: 1;
      max-width: 900px;
      margin: 0 auto;
      width: 100%;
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
    .add-note-btn {
      background: var(--btn-primary);
      color: white;
      border: none;
      padding: 12px 24px;
      border-radius: 8px;
      cursor: pointer;
      font-size: 16px;
      margin: 16px auto 24px;
      display: block;
      width: max-content;
    }
    #noteForm {
      display: <?= $editing_note ? 'block' : 'none' ?>;
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 20px;
      margin: 20px 0;
    }
    .form-group { margin-bottom: 16px; }
    label { display: block; margin-bottom: 6px; font-weight: 500; }
    input, textarea {
      width: 100%;
      padding: 10px;
      border: 1px solid var(--border);
      border-radius: 8px;
      background: var(--bg);
      color: var(--text);
    }
    textarea { min-height: 80px; resize: vertical; }
    .note-card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 16px;
      position: relative;
    }
    .note-title {
      font-size: 18px;
      font-weight: bold;
      margin-bottom: 8px;
    }
    .note-desc { margin-bottom: 8px; color: var(--text); }
    .note-meta {
      font-size: 14px;
      color: #777;
      margin-bottom: 8px;
    }
    .note-actions {
      position: absolute;
      top: 12px;
      right: 12px;
      display: flex;
      gap: 8px;
    }
    .note-actions a, .note-actions button {
      padding: 4px 8px;
      font-size: 14px;
      cursor: pointer;
      border: none;
      border-radius: 4px;
      background: #2196f3;
      color: white;
      text-decoration: none;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 28px;
      height: 28px;
    }
    .note-actions .delete {
      background: #f44336;
    }
    .file-preview {
      max-width: 100%;
      border-radius: 8px;
      margin-top: 8px;
    }
    .file-link {
      color: var(--btn-primary);
      text-decoration: underline;
    }
    .back-link {
      display: inline-block;
      margin: 16px 0;
      color: var(--btn-primary);
      text-decoration: none;
    }
    .form-buttons {
      margin: 20px 0;
      display: flex;
      gap: 10px;
    }
    .form-buttons button {
      padding: 10px 20px;
      font-size: 16px;
      border: none;
      border-radius: 6px;
      cursor: pointer;
    }
    .form-buttons .btn-primary {
      background: var(--btn-primary);
      color: white;
    }
    .form-buttons .btn-secondary {
      background: #6c757d;
      color: white;
    }
    @media (max-width: 600px) {
      header { flex-direction: column; gap: 12px; text-align: center; }
      header .welcome { margin: 0; white-space: normal; }
      .header-controls { width: 100%; justify-content: center; }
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

    function toggleForm() {
      const form = document.getElementById('noteForm');
      form.style.display = form.style.display === 'none' ? 'block' : 'none';
    }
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
      <h1 class="page-title">Заметки</h1>
      <a href="dashboard.php" class="back-link">← Назад на главную</a>

      <?php if (!$editing_note): ?>
        <button class="add-note-btn" onclick="toggleForm()">➕ Добавить заметку</button>
      <?php endif; ?>

      <form id="noteForm" method="POST" enctype="multipart/form-data">
        <?php if ($editing_note): ?>
          <input type="hidden" name="edit_note_id" value="<?= $editing_note['id'] ?>">
          <h3 style="margin-bottom: 16px;">Редактировать заметку</h3>
        <?php else: ?>
          <input type="hidden" name="create_note" value="1">
          <h3 style="margin-bottom: 16px;">Создать заметку</h3>
        <?php endif; ?>

        <div class="form-group">
          <label>Название заметки *</label>
          <input type="text" name="title" value="<?= htmlspecialchars($editing_note['title'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>Описание</label>
          <textarea name="description"><?= htmlspecialchars($editing_note['description'] ?? '') ?></textarea>
        </div>
        <div class="form-group">
          <label>Категория (необязательно)</label>
          <select name="category_id" style="width:100%;padding:10px;border-radius:8px;">
            <option value="">Без категории</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat['id'] ?>" <?= ($editing_note && $editing_note['category_id'] == $cat['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($cat['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Прикрепить файл</label>
          <input type="file" name="file">
          <?php if ($editing_note && $editing_note['file_path'] && file_exists(__DIR__ . '/' . $editing_note['file_path'])): ?>
            <br><small>Текущий файл: <?= htmlspecialchars(basename($editing_note['file_path'])) ?></small>
          <?php endif; ?>
        </div>

        <div class="form-buttons">
          <button type="submit" class="btn-primary"><?= $editing_note ? 'Сохранить' : 'Создать заметку' ?></button>
          <?php if ($editing_note): ?>
            <button type="button" onclick="window.location='notes.php'" class="btn-secondary">Отмена</button>
          <?php endif; ?>
        </div>
      </form>

      <?= $message ?>

      <?php if (empty($notes) && !$editing_note): ?>
        <p style="text-align: center; color: #777; margin-top: 30px;">Нет заметок</p>
      <?php endif; ?>

      <?php if (!$editing_note): ?>
        <?php foreach ($notes as $note): ?>
          <div class="note-card">
            <div class="note-actions">
              <a href="notes.php?edit=<?= $note['id'] ?>" title="Редактировать">✏️</a>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Удалить заметку?')">
                <input type="hidden" name="delete_note" value="<?= $note['id'] ?>">
                <button type="submit" class="delete" title="Удалить">🗑️</button>
              </form>
            </div>
            <div class="note-title"><?= htmlspecialchars($note['title']) ?></div>
            <div class="note-desc"><?= htmlspecialchars($note['description'] ?: '—') ?></div>
            <div class="note-meta">
              📅 Создано: <?= date('d.m.Y H:i', strtotime($note['created_at'])) ?>
              <?php if ($note['category_name']): ?>
                <br>📁 Категория: <?= htmlspecialchars($note['category_name']) ?>
              <?php endif; ?>
            </div>
            <?php if ($note['file_path'] && file_exists(__DIR__ . '/' . $note['file_path'])): ?>
              <?php
              $ext = pathinfo($note['file_path'], PATHINFO_EXTENSION);
              $isImage = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif']);
              ?>
              <?php if ($isImage): ?>
                <img src="<?= htmlspecialchars($note['file_path']) ?>" class="file-preview" alt="Файл">
              <?php else: ?>
                <a href="<?= htmlspecialchars($note['file_path']) ?>" target="_blank" class="file-link">📎 Открыть файл</a>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>