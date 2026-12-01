<?php
include 'connection.php';

if(isset($_POST['register'])){

    $username = $_POST['username'];
    $password = $_POST['password'];

    $sql = "INSERT INTO login_tb(username,password)
            VALUES('$username','$password')";
            

    $result = $conn->query($sql);

        header("Location: login.php");
        exit();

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

            <h1>Register</h1>

           

            <input 
                type="text" class="form-control"
                id="username" 
                placeholder="username" 
                name="username"
            >
            <br>

            <input 
                type="password" class="form-control"
                id="password" 
                placeholder="password" 
                name="password"
            >
            <br>

            <button class="btn btn-primary" name="register">
                Register
            </button>

        </form>

    </div>

</body>

</html>