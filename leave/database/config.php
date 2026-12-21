<?php   
 
 $host="localhost";
 $dbname="leave_management_db";
 $user= "root";
 $password= "";

 try{
    $pdo=new PDO("mysql:host=$host;dbname=$dbname;",$user, $password);

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    
    // echo"Database Connected Sucessfully";
 }

    catch(PDOException $e){
        die("Database connection failed");
    }
    ?>