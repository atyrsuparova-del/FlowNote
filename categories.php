<?php
// categories.php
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
$editing_category = null;

// === УДАЛЕНИЕ категории ===
if ($_POST && isset($_POST['delete_category'])) {
    $cat_id = (int)$_POST['delete_category'];
    $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ? AND user_id = ?");
    $stmt->execute([$cat_id, $user['id']]);
    header('Location: categories.php?msg=deleted');
    exit;
}

// === РЕДАКТИРОВАНИЕ ===
if ($_POST && isset($_POST['edit_category_id'])) {
    $cat_id = (int)$_POST['edit_category_id'];
    $name = trim($_POST['name'] ?? '');
    if (!$name) {
        $message = '<div class="message error">Укажите название категории</div>';
    } else {
        $stmt = $pdo->prepare("UPDATE categories SET name = ? WHERE id = ? AND user_id = ?");
        $stmt->execute([$name, $cat_id, $user['id']]);
        header('Location: categories.php?msg=updated');
        exit;
    }
}

// === СОЗДАНИЕ ===
if ($_POST && isset($_POST['create_category'])) {
    $name = trim($_POST['name'] ?? '');
    if (!$name) {
        $message = '<div class="message error">Укажите название категории</div>';
    } else {
        $stmt = $pdo->prepare("INSERT INTO categories (user_id, name) VALUES (?, ?)");
        $stmt->execute([$user['id'], $name]);
        header('Location: categories.php?msg=created');
        exit;
    }
}

// === СООБЩЕНИЯ ===
if (isset($_GET['msg'])) {
    $msgMap = [
        'created' => '<div class="message success">Категория создана!</div>',
        'updated' => '<div class="message success">Категория обновлена!</div>',
        'deleted' => '<div class="message success">Категория удалена!</div>'
    ];
    $message = $msgMap[$_GET['msg']] ?? '';
}

// === ЗАГРУЗКА КАТЕГОРИЙ ===
$stmt = $pdo->prepare("SELECT * FROM categories WHERE user_id = ? ORDER BY name");
$stmt->execute([$user['id']]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === РЕЖИМ РЕДАКТИРОВАНИЯ ===
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ? AND user_id = ?");
    $stmt->execute([$edit_id, $user['id']]);
    $editing_category = $stmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Категории — FlowNote</title>
  <meta name="description" content="Организуйте задачи и заметки по категориям: Дом, Работа, Учёба и другие.">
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
  .content { flex: 1; max-width: 800px; margin: 0 auto; width: 100%; }
    .page-title { text-align: center; margin: 16px 0 24px; font-size: 28px; font-weight: 600; }
    .message { padding: 12px; margin: 16px 0; border-radius: 8px; text-align: center; }
    .message.success { background: #e8f5e9; color: #2e7d32; }
    .message.error { background: #ffebee; color: #c62828; }
    .add-category-btn {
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
    #categoryForm {
      display: <?= $editing_category ? 'block' : 'none' ?>;
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 20px;
      margin: 20px 0;
    }
    .form-group { margin-bottom: 16px; }
    label { display: block; margin-bottom: 6px; font-weight: 500; }
    input { width: 100%; padding: 10px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg); color: var(--text); }
    .category-card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 16px;
      position: relative;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    .category-name {
      font-size: 18px;
      font-weight: bold;
      color: var(--text);
    }
    .category-actions {
      display: flex;
      gap: 8px;
    }
    .category-actions a, .category-actions button {
      padding: 6px 12px;
      font-size: 14px;
      cursor: pointer;
      border: none;
      border-radius: 6px;
      background: #2196f3;
      color: white;
      text-decoration: none;
    }
    .category-actions .delete {
      background: #f44336;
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
    .form-buttons .btn-primary { background: var(--btn-primary); color: white; }
    .form-buttons .btn-secondary { background: #6c757d; color: white; }
    .back-link {
      display: inline-block;
      margin: 16px 0;
      color: var(--btn-primary);
      text-decoration: none;
    }
    @media (max-width: 600px) {
      header { flex-direction: column; gap: 12px; text-align: center; }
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
      const form = document.getElementById('categoryForm');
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
      <h1 class="page-title">Категории</h1>
      <a href="dashboard.php" class="back-link">← Назад на главную</a>

      <?php if (!$editing_category): ?>
        <button class="add-category-btn" onclick="toggleForm()">➕ Добавить категорию</button>
      <?php endif; ?>

      <form id="categoryForm" method="POST">
        <?php if ($editing_category): ?>
          <input type="hidden" name="edit_category_id" value="<?= $editing_category['id'] ?>">
          <h3>Редактировать категорию</h3>
        <?php else: ?>
          <input type="hidden" name="create_category" value="1">
          <h3>Создать категорию</h3>
        <?php endif; ?>

        <div class="form-group">
          <label>Название *</label>
          <input type="text" name="name" value="<?= htmlspecialchars($editing_category['name'] ?? '') ?>" required>
        </div>

        <div class="form-buttons">
          <button type="submit" class="btn-primary"><?= $editing_category ? 'Сохранить' : 'Создать' ?></button>
          <?php if ($editing_category): ?>
            <button type="button" onclick="window.location='categories.php'" class="btn-secondary">Отмена</button>
          <?php endif; ?>
        </div>
      </form>

      <?= $message ?>

      <?php if (empty($categories) && !$editing_category): ?>
        <p style="text-align: center; color: #777;">Нет категорий</p>
      <?php endif; ?>

      <?php if (!$editing_category): ?>
        <?php foreach ($categories as $cat): ?>
          <div class="category-card">
            <div class="category-name"><?= htmlspecialchars($cat['name']) ?></div>
            <div class="category-actions">
              <a href="categories.php?edit=<?= $cat['id'] ?>">✏️</a>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Удалить категорию? Все задачи и заметки останутся, но без привязки.')">
                <input type="hidden" name="delete_category" value="<?= $cat['id'] ?>">
                <button type="submit" class="delete">🗑️</button>
              </form>
              <!-- Заглушка для перехода к задачам в категории -->
              <a href="tasks.php?category=<?= $cat['id'] ?>" style="background:#4CAF50;">📂</a>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>