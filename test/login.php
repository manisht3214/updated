<?php
include 'connection.php';

if(isset($_POST['login'])){

    $username = $_POST['username'];
    $password = $_POST['password'];

    $sql = "SELECT * FROM login_tb
            WHERE username='$username'
            AND password='$password'";

    $result = $conn->query($sql);

    if($result->num_rows > 0){

        header("Location: index.php");
        exit();

    }else{

        $error = "Invalid username or password";
        
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login</title>

    <link rel="stylesheet" href="style.css">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

</head>

<body>

    <div class="login-box">

        <form action="" method="POST">

            <h1>Login</h1>

            <?php if(isset($error)){ ?>

                <div class="alert alert-danger py-2 text-center" role="alert">
                    <?php echo $error; ?>
                </div>

            <?php } ?>

            <input type="text" class="form-control" id="username" placeholder="username" name="username">
            <br>

            <input type="password" class="form-control" id="password" placeholder="password" name="password">
            <br>

            <button class="btn btn-primary" name="login">
                Login
            </button>

            <p>Don't have an account?</p>

            <a href="register.php">Register</a>

        </form>

    </div>

</body>

</html>