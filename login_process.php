<!-- This page is for processing the login task,
  and handle all the php configuration-->

<?php

session_start();
include("config.php");

if(!isset($_POST['role'])){
    die("Access Denied");
    // alert("Please Select Admin or Staff");
}

$selected_role = $_POST['role'];
$login_id = $_POST['username'];
$user_pass = $_POST['user_pass'];

$stmt = $conn->prepare("SELECT * FROM users WHERE username =? AND role=?");  // This line send a query to database without actual data (just a structure of a question not the actual question)
$stmt->bind_param("ss", $login_id, $selected_role);                          //this is the defense against SQL injection, and it sets the actual data in the ? place
$stmt->execute();                                                           //Run the seracing in my table 
$result = $stmt->get_result();                                              // creates a obj of my searcing result 

if($result->num_rows === 1){
    $user = $result->fetch_assoc();                                         // this line is basically is translator that turns the obj to PHP readable Associative Array(like dictionary: key value pairs)
    if($user_pass === $user['user_pass']){
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];


        if($user['role'] === "manager"){
            header("Location: manager_dashboard.php");

        }
        else{
            header("Location:staff_dashboard.php");
        }

        exit();
    }

    else{
        echo "Access Denied: Incorrect Role or ID";
    }
}

?>