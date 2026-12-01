<?php
$host = '127.0.0.1'; 
$port = '3307';      
$db_name = 'sahtek';
$username = 'root';  
$password = '';     

try {
    
    $dsn = "mysql:host=" . $host . ";port=" . $port . ";dbname=" . $db_name . ";charset=utf8mb4";
    

    $db = new PDO($dsn, $username, $password);
    
    
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
} catch(PDOException $e) {

    die("Connection failed: " . $e->getMessage());
}
?>