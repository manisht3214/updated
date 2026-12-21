
<?php
require_once __DIR__ . '/../database/config.php';

// API URL
$url = "https://dummyjson.com/users/1";

// API Request
$response = file_get_contents($url);

// JSON to PHP Array
$data = json_decode($response, true);

// Display Data
echo "ID: " . $data['id'] . "<br>";
echo "Name: " . $data['firstName'] . " " . $data['lastName'] . "<br>";
echo "Age: " . $data['age'] . "<br>";
echo "Email: " . $data['email'];

?>
