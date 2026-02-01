<?php
// tasks.php — с поддержкой категорий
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
$editing_task = null;

// === ЗАГРУЗКА КАТЕГОРИЙ ===
$stmt = $pdo->prepare("SELECT id, name FROM categories WHERE user_id = ? ORDER BY name");
$stmt->execute([$user['id']]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === ОБРАБОТКА РЕДАКТИРОВАНИЯ ===
if ($_POST && isset($_POST['edit_task_id'])) {
    $task_id = (int)$_POST['edit_task_id'];
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $deadline = $_POST['deadline'] ?? null;
    $status = $_POST['status'] ?? 'not-started';
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;

    $stmt = $pdo->prepare("SELECT id FROM tasks WHERE id = ? AND user_id = ?");
    $stmt->execute([$task_id, $user['id']]);
    if (!$stmt->fetch()) {
        $message = '<div class="message error">Задача не найдена</div>';
    } elseif (!$title) {
        $message = '<div class="message error">Укажите название задачи</div>';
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
            UPDATE tasks 
            SET title = ?, description = ?, deadline = ?, status = ?, category_id = ?" . ($file_path ? ", file_path = ?" : "") . "
            WHERE id = ?
        ");
        $params = [$title, $desc, $deadline ? date('Y-m-d H:i:s', strtotime($deadline)) : null, $status, $category_id];
        if ($file_path) $params[] = $file_path;
        $params[] = $task_id;
        $stmt->execute($params);
        header('Location: tasks.php?msg=updated');
        exit;
    }
}

// === ОБРАБОТКА СОЗДАНИЯ ===
if ($_POST && isset($_POST['create_task'])) {
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $deadline = $_POST['deadline'] ?? null;
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;

    if (!$title) {
        $message = '<div class="message error">Укажите название задачи</div>';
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
                INSERT INTO tasks (user_id, title, description, deadline, status, category_id, file_path, created_at)
                VALUES (?, ?, ?, ?, 'not-started', ?, ?, NOW())
            ");
            $stmt->execute([
                $user['id'],
                $title,
                $desc,
                $deadline ? date('Y-m-d H:i:s', strtotime($deadline)) : null,
                $category_id,
                $file_path
            ]);
            header('Location: tasks.php?msg=created');
            exit;
        }
    }
}

// === ОБРАБОТКА УДАЛЕНИЯ ===
if ($_POST && isset($_POST['delete_task'])) {
    $task_id = (int)$_POST['delete_task'];
    $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = ? AND user_id = ?");
    $stmt->execute([$task_id, $user['id']]);
    header('Location: tasks.php?msg=deleted');
    exit;
}

// === СООБЩЕНИЯ ===
if (isset($_GET['msg'])) {
    $msgMap = [
        'created' => '<div class="message success">Задача создана!</div>',
        'updated' => '<div class="message success">Задача обновлена!</div>',
        'deleted' => '<div class="message success">Задача удалена!</div>'
    ];
    $message = $msgMap[$_GET['msg']] ?? '';
}

// === ЗАГРУЗКА ЗАДАЧ С КАТЕГОРИЯМИ ===
$stmt = $pdo->prepare("
    SELECT t.*, c.name AS category_name 
    FROM tasks t
    LEFT JOIN categories c ON t.category_id = c.id
    WHERE t.user_id = ?
    ORDER BY t.created_at DESC
");
$stmt->execute([$user['id']]);
$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === РЕЖИМ РЕДАКТИРОВАНИЯ ===
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ? AND user_id = ?");
    $stmt->execute([$edit_id, $user['id']]);
    $editing_task = $stmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Задачи — FlowNote</title>
  <meta name="description" content="Управляйте своими задачами в FlowNote: создавайте, редактируйте, устанавливайте дедлайны и прикрепляйте файлы.">
  <link rel="stylesheet" href="css/style.css">
 <style>
    /* ... (весь CSS остаётся без изменений до .task-actions) ... */
   .task-actions a,
.task-actions button {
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

    /* расстояние сверху и снизу */
    margin: 6px 0;
}

.task-actions .delete {
    background: #f44336;
}

.form-buttons {
  margin: 20px 0; /*отступ 20px сверху и снизу */
  display: flex;
  gap: 10px; /*расстояние между кнопками*/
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
    .add-task-btn {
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
    #taskForm {
      display: <?= $editing_task ? 'block' : 'none' ?>;
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 20px;
      margin: 20px 0;
    }
    .form-group { margin-bottom: 16px; }
    label { display: block; margin-bottom: 6px; font-weight: 500; }
    input, textarea, select {
      width: 100%;
      padding: 10px;
      border: 1px solid var(--border);
      border-radius: 8px;
      background: var(--bg);
      color: var(--text);
    }
    textarea { min-height: 80px; resize: vertical; }
    .task-card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 16px;
      position: relative;
    }
    .task-title {
      font-size: 18px;
      font-weight: bold;
      margin-bottom: 8px;
    }
    .task-desc { margin-bottom: 8px; color: var(--text); }
    .task-meta { font-size: 14px; margin-bottom: 8px; color: #777; }
    .status-badge {
      display: inline-block;
      padding: 4px 8px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: bold;
    }
    .status-not-started { background: #ffebee; color: #c62828; }
    .status-in-progress { background: #fff8e1; color: #ef6c00; }
    .status-done { background: #e8f5e9; color: #2e7d32; }
    .task-actions {
      position: absolute;
      top: 12px;
      right: 12px;
      display: flex;
      gap: 8px;
    }
    .task-actions a, .task-actions button {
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
    .task-actions .delete {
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
      const form = document.getElementById('taskForm');
      form.style.display = form.style.display === 'none' ? 'block' : 'none';
    }
  </script>
</head>
<body>
  <div class="full-container">
    <header>
      <div class="logo">FlowNote</div>
      <div class="welcome">Привет, <?= htmlspecialchars($user['fullname']) ?>!</div>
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
      <h1 class="page-title">Задачи</h1>
      <a href="dashboard.php" class="back-link">← Назад на главную</a>

      <?php if (!$editing_task): ?>
        <button class="add-task-btn" onclick="toggleForm()">➕ Добавить задачу</button>
      <?php endif; ?>

      <form id="taskForm" method="POST" enctype="multipart/form-data">
        <?php if ($editing_task): ?>
          <input type="hidden" name="edit_task_id" value="<?= $editing_task['id'] ?>">
          <h3 style="margin-bottom: 16px;">Редактировать задачу</h3>
        <?php else: ?>
          <input type="hidden" name="create_task" value="1">
          <h3 style="margin-bottom: 16px;">Создать задачу</h3>
        <?php endif; ?>

        <div class="form-group">
          <label>Название задачи *</label>
          <input type="text" name="title" value="<?= htmlspecialchars($editing_task['title'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>Описание</label>
          <textarea name="description"><?= htmlspecialchars($editing_task['description'] ?? '') ?></textarea>
        </div>
        <div class="form-group">
          <label>Категория (необязательно)</label>
          <select name="category_id" style="width:100%;padding:10px;border-radius:8px;">
            <option value="">Без категории</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat['id'] ?>" <?= ($editing_task && $editing_task['category_id'] == $cat['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($cat['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Дедлайн</label>
          <input type="datetime-local" name="deadline" 
                 value="<?= $editing_task && $editing_task['deadline'] ? date('Y-m-d\TH:i', strtotime($editing_task['deadline'])) : '' ?>">
        </div>
        <div class="form-group">
          <label>Статус</label>
          <select name="status" style="width:100%;padding:10px;border-radius:8px;">
            <option value="not-started" <?= ($editing_task && $editing_task['status'] === 'not-started') ? 'selected' : '' ?>>Не выполнено</option>
            <option value="in-progress" <?= ($editing_task && $editing_task['status'] === 'in-progress') ? 'selected' : '' ?>>В процессе</option>
            <option value="done" <?= ($editing_task && $editing_task['status'] === 'done') ? 'selected' : '' ?>>Выполнено</option>
          </select>
        </div>
        <div class="form-group">
          <label>Прикрепить файл</label>
          <input type="file" name="file">
          <?php if ($editing_task && $editing_task['file_path'] && file_exists(__DIR__ . '/' . $editing_task['file_path'])): ?>
            <br><small>Текущий файл: <?= htmlspecialchars(basename($editing_task['file_path'])) ?></small>
          <?php endif; ?>
        </div>

        <div class="form-buttons">
          <button type="submit" class="btn-primary"><?= $editing_task ? 'Сохранить' : 'Создать задачу' ?></button>
          <?php if ($editing_task): ?>
            <button type="button" onclick="window.location='tasks.php'" class="btn-secondary">Отмена</button>
          <?php endif; ?>
        </div>
      </form>

      <?= $message ?>

      <?php if (empty($tasks) && !$editing_task): ?>
        <p style="text-align: center; color: #777; margin-top: 30px;">Нет задач</p>
      <?php endif; ?>

      <?php if (!$editing_task): ?>
        <?php foreach ($tasks as $task): ?>
          <div class="task-card">
            <div class="task-actions">
              <a href="tasks.php?edit=<?= $task['id'] ?>" title="Редактировать">✏️</a>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Удалить задачу?')">
                <input type="hidden" name="delete_task" value="<?= $task['id'] ?>">
                <button type="submit" class="delete" title="Удалить">🗑️</button>
              </form>
            </div>
            <div class="task-title"><?= htmlspecialchars($task['title']) ?></div>
            <div class="task-desc"><?= htmlspecialchars($task['description'] ?: '—') ?></div>
            <div class="task-meta">
              <?php
              $statusMap = [
                'not-started' => ['text' => 'Не выполнено', 'class' => 'status-not-started'],
                'in-progress' => ['text' => 'В процессе', 'class' => 'status-in-progress'],
                'done' => ['text' => 'Выполнено', 'class' => 'status-done']
              ];
              $status = $statusMap[$task['status']] ?? $statusMap['not-started'];
              ?>
              <span class="status-badge <?= $status['class'] ?>"><?= $status['text'] ?></span>
              <?php if ($task['category_name']): ?>
                <br>📁 Категория: <?= htmlspecialchars($task['category_name']) ?>
              <?php endif; ?>
              <?php if ($task['deadline']): ?>
                <br>📅 Дедлайн: <?= date('d.m.Y H:i', strtotime($task['deadline'])) ?>
              <?php endif; ?>
            </div>
            <?php if ($task['file_path'] && file_exists(__DIR__ . '/' . $task['file_path'])): ?>
              <?php
              $ext = pathinfo($task['file_path'], PATHINFO_EXTENSION);
              $isImage = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif']);
              ?>
              <?php if ($isImage): ?>
                <img src="<?= htmlspecialchars($task['file_path']) ?>" class="file-preview" alt="Файл">
              <?php else: ?>
                <a href="<?= htmlspecialchars($task['file_path']) ?>" target="_blank" class="file-link">📎 Открыть файл</a>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>