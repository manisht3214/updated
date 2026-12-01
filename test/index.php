<?php
include 'connection.php';
if(isset($_POST['submit'])){
    $id=$_POST['id'];
    $name=$_POST['name'];
    $address=$_POST['address'];
    $gender=$_POST['gender'];
    $province=$_POST['province'];

    $education=$_POST['education'];
    $education=implode(",",$education);

    $photo=$_FILES['photo']['name'];
    move_uploaded_file($_FILES['photo']['tmp_name'], "uploads/".$photo);

$insert="INSERT INTO student_tb(id,name,address,gender,province,education,photo)
        VALUES('$id','$name','$address','$gender','$province','$education','$photo')";
$conn->query($insert);
}
?>
<h1>Student Form</h1>
<form action="" method="POST" enctype="multipart/form-data">
    <label>ID:</label><input type="number" name="id"><br>

    <label>Name:</label><input type="text" name="name"><br>

    <label>Address:</label><input type="text" name="address"><br>

    <label>Gender:</label><input type="radio" name="gender" value="male">Male<br>
                            <input type="radio" name="gender" value="Female">Female<br>
    <label>Province:</label><select name="province" id="">
        <option value="province1">Province1</option>
        <option value="province2">Province2</option>
        <option value="province3">Province3</option>
        <option value="province4">Province4</option>
        <option value="province5">Province5</option>
        <option value="province6">Province6</option>
        <option value="province7">Province7</option>
    </select><br>
    <label>Education:</label><br><input type="checkbox" name="education[]" value="Bachelor">Bachelor
    <input type="checkbox" name="education[]" value="+2">+2
    <input type="checkbox" name="education[]" value="SEE">SEE 
<br>
<label>Photo:</label>
<input type="file" name="photo" accept="image/*">
<br>
    <button name="submit">Submit</button>
</form>