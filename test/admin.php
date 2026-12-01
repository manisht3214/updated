<?php
include 'connection.php';

// Delete
if(isset($_GET['delete'])){
    $id=$_GET[$id];

$delete="DELETE FROM student_tb
        WHERE id=$id";
$conn->query($delete);
}
?>
<table border="1" cellspacing="0">
    <tr>
        <th>ID</th>
        <th>Name</th>
        <th>Address</th>
        <th>Gender</th>
        <th>Province</th>
        <th>Education</th>
        <th>Action</th>
    </tr>

</table>