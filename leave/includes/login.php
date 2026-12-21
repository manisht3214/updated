<?php
session_start();

require_once __DIR__ . '/../database/config.php';

$error = '';

if (isset($_POST['login'])) {

    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // Fetch user
    $sql = "SELECT * FROM tbl_user WHERE username = :username";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':username' => $username
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Verify password
   if ($user && $password === $user['password']) {

        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];

        header("Location: ../index.php");
        exit;

    } else {
        $error = "Invalid Username or Password!";
    }
}
?>
<form method="POST" action="login.php">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input id="username" type="text" name="username" 
                             placeholder="Enter username">
                </div>
                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <input id="password" type="password" name="password"required placeholder="Enter password">
                </div>
                <button type="submit" class="btn btn-primary btn-lg w-100" name="login">
                    <i class="bi bi-box-arrow-in-right me-2" aria-hidden="true" ></i>Sign In
                </button>
            </form>


