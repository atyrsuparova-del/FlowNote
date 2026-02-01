<?php
// register.php
require_once 'includes/db.php';
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';

if ($_POST) {
    $fullname = trim($_POST['fullname'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$fullname || !$username || !$password) {
        $error = "Заполните все поля";
    } elseif (strlen($password) < 6) {
        $error = "Пароль должен быть не короче 6 символов";
    } else {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $error = "Такой логин уже существует";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $email = $username . '@example.com'; // эмуляция email
            $pdo->prepare("INSERT INTO users (fullname, username, email, password) VALUES (?, ?, ?, ?)")
                ->execute([$fullname, $username, $email, $hash]);
            $success = "Регистрация прошла успешно!";
            // Автоматический вход
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            $_SESSION['user_id'] = $user['id'];
            header('Location: dashboard.php');
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Регистрация — FlowNote</title>
  <meta name="description" content="Создайте аккаунт в FlowNote — удобном менеджере задач и заметок.">
  <link rel="stylesheet" href="css/style.css">
  <script>
    // Сохранение темы
    document.addEventListener('DOMContentLoaded', () => {
      const saved = localStorage.getItem('theme') || 'light';
      document.documentElement.setAttribute('data-theme', saved);
      
      document.querySelector('.theme-toggle').addEventListener('click', () => {
        const current = document.documentElement.getAttribute('data-theme');
        const next = current === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('theme', next);
      });
    });
  </script>
</head>
<body>
  <button class="theme-toggle" title="Сменить тему">🌙</button>
  <div class="container">
    <div class="header">FlowNote</div>
    
    <div class="form-box">
      <h2 style="text-align:center; margin-bottom:24px;">Регистрация</h2>
      
      <?php if ($success): ?>
        <div class="message success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      
      <form method="POST">
        <div class="form-group">
          <label for="fullname">ФИО (на одной строке)</label>
          <input type="text" id="fullname" name="fullname" required value="<?= htmlspecialchars($_POST['fullname'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label for="username">Имя пользователя (логин)</label>
          <input type="text" id="username" name="username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label for="password">Пароль</label>
          <input type="password" id="password" name="password" required>
        </div>
        <button type="submit">Зарегистрироваться</button>
      </form>
      
      <a href="index.php" class="link">Уже есть аккаунт? Войти</a>
    </div>
  </div>
</body>
</html>