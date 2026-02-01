<?php
// includes/auth.php
session_start();

function requireAuth() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
}

function getCurrentUser() {
    if (!isset($_SESSION['user_id'])) return null;
    
    $pdo = getDbConnection();
    $stmt = $pdo->prepare("SELECT id, fullname, username FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}
?>