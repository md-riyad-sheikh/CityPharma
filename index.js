//This file validate only the login page

function validationF(){
    let role = document.querySelector('input[name ="role"]:checked');
    let userid = document.getElementById("username").value;
    let userpass = document.getElementById("user_pass").value;

    if(!role){
        alert("Please select Admin or Staff");
        return false;
    }
    if(userid ==="" || userpass ===""){
        alert("All fields are required");
        return false;
    }
    return true;
    
}

function showMessage(){
    alert("Sorry, Password reset is currently unavailable.");

    return false;
}

