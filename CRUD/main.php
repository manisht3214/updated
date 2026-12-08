<?php
include 'connection.php';

// INSERT / UPDATE
if(isset($_POST['save'])) {

    $id = $_POST['id'];
    $name = $_POST['name'];
    $address = $_POST['address'];

    if($id) {

        // UPDATE
        $sql = "UPDATE `2_tb` SET name=?, address=? WHERE id=?";
                
                

        $stmt = $conn->prepare($sql);
        $stmt->execute([$name, $address, $id]);

    } else {

        // INSERT
        $sql = "INSERT INTO `2_tb` (name, address)
                VALUES (?, ?)";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$name, $address]);
    }

    header("Location: main.php");
    exit();
}


// DELETE
if(isset($_GET['delete'])) {

    $id = (int)$_GET['delete'];

    $stmt = $conn->prepare(
        "DELETE FROM `2_tb` WHERE id=?"
    );

    $stmt->execute([$id]);

    header("Location: main.php");
    exit();
}


// EDIT
$edit = [];

if(isset($_GET['edit'])) {

    $id = (int)$_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT * FROM `2_tb` WHERE id=?"
    );

    $stmt->execute([$id]);

    $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

?>

<!-- FORM -->

<form action="" method="POST">

    ID:
    <input type="hidden" name="id"
    value="<?= $edit['id'] ?? '' ?>">
    <br>

    Name:
    <input type="text" name="name"
    value="<?= htmlspecialchars($edit['name'] ?? '') ?>">
    <br>

    Address:
    <input type="text" name="address"
    value="<?= htmlspecialchars($edit['address'] ?? '') ?>">
    <br>

    <button type="submit" name="save">Save</button>

</form>


<!-- TABLE -->

<table border="1">

<tr>
    <th>ID</th>
    <th>Name</th>
    <th>Address</th>
    <th>Action</th>
</tr>

<?php

$stmt = $conn->query("SELECT * FROM `2_tb`");

while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

?>

<tr>

    <td><?= $row['id'] ?></td>

    <td><?= htmlspecialchars($row['name']) ?></td>

    <td><?= htmlspecialchars($row['address']) ?></td>

    <td>
        <a href="?edit=<?= $row['id'] ?>">Edit</a>

        <a href="?delete=<?= $row['id'] ?>"
        onclick="return confirm('Are you sure?')">
        Delete
        </a>
    </td>

</tr>

<?php
}
?>

</table>
