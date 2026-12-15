<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

//FORM
require_once 'includes/header.php';
?>
<?php

require_once 'config/database.php';
// include'config/database.php';
if (!isset($_SESSION['user']['id'])) {
header('Location: login.php');
exit();
}


//Get login user
$id = (int)$currentUser['id'];

$sql = "SELECT * FROM users where id=?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$id]);

$update = $stmt->fetch(PDO::FETCH_ASSOC);



if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {

    $username=$_POST['username'];
    $old_password=$_POST['old_password'];
    $new_password=$_POST['new_password'];
    $confirm_password=$_POST['confirm_password'];



    if($update){
        //Verify old password
        if(password_verify($old_password, $update['password'])){

        //Match New Password
        if($new_password==$confirm_password){

        //Hash New Password
        $hashed_password=password_hash(
            $new_password,
            PASSWORD_DEFAULT
        );
        //Update USername and Password
        $sql="UPDATE users SET username=?, password=? WHERE id=?";
        $stmt=$pdo->prepare($sql);
        $stmt->execute([$username, $hashed_password, $id]);
        echo "Username and Password Updated Successfully";
        }else{
            echo "New Password and Confirm Password do not match";
        }
        }else{
            echo "Old Password is Incorrect";
        }
        }else{
            echo "User not found";
        }
        }

?>
<form action="" method="POST">

    <h1>Change User Name Password</h1>

    <label for="">Change Username</label>
    <input type="text" name="username" required
    value="<?=htmlspecialchars($update['username']??'')?>"><br>   

    <label>Old Password</label>
    <input type="password" name="old_password" required><br>
   

    <label for="">New Password</label>
    <input type="password" name="new_password" required><br>
    

    <label for="">Confirm New Password</label>
    <input type="password" name="confirm_password" required><br>
    

    <button type="submit" name="update">Update</button>
</form>

<?php require_once 'includes/footer.php'; ?>
