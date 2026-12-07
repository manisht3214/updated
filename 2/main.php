<?php
$conn=mysqli_connect('localhost','root','','2_db');

if(isset($_POST['save'])){
    $id=$_POST['id'];
    $name=$_POST['name'];
    $address=$_POST['address'];

    if($id){
        $conn->query("UPDATE 2_tb
                    SET name='$name',address='$address'
                    WHERE id=$id");
    }
    else{
        $conn->query("INSERT INTO 2_tb (name,address)
                    VALUES('$name','$address')");
    }

}
//Delete
if(isset($_GET['delete'])){
    $id=$_GET['delete'];
$conn->query("DELETE FROM 2_tb
            WHERE id=$id");
}
//Edit
$edit=[];
if(isset($_GET['edit'])){
    $id=$_GET['edit'];
$edit=$conn->query("SELECT * FROM 2_tb
            WHERE id=$id")
            ->fetch_assoc();
}
?>
//FROM
<form action="" method="POST">
ID: <input type="hidden" name="id"
value="<?=$edit['id']??''?>"><br>
Name: <input type="text" name="name"
value="<?=$edit['name']??''?>"><br>
Address: <input type="text" name="address"
value="<?=$edit['address']??''?>"><br>
<button name="save"> Save</button>
</form>
//Table
<table border="1">
<tr>
<th>ID</th>
<th>Name</th>
<th>Address</th>
<th>Action</th>
</tr>

<?php
$r=$conn->query("SELECT * FROM 2_tb");
while($row=$r->fetch_assoc()){
?>

<tr>
<td><?=$row['id']?></td>
<td><?=$row['name']?></td>
<td><?=$row['address']?></td>
<td>
<a href="?edit=<?=$row['id']?>">Edit</a>
<a href="?delete=<?=$row['id']?>">Delete</a>
</td>
</tr>
<?php
}
?>
</table>