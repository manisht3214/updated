<?php

try {

    $conn = new PDO(
        "mysql:host=localhost;dbname=practice_db;charset=utf8mb4",
        "root",
        ""
    );

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // echo "Database Connected Successfully!";

} 
catch(PDOException $e) {

    echo "Connection Failed: " . $e->getMessage();

}

?>