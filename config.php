<!-- This page is for database connection -->


<?php
$conn = new mysqli("localhost", "root", "", "citypharma");

if ($conn->connect_error){
    die("Connection failed.");
}
?>

