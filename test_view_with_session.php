<?php
session_start();

// Mock session for testing
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'test_user';
$_SESSION['role'] = 'admin';
$_SESSION['name'] = 'Test User';

// Set expense ID
$_GET['id'] = 1;

// Change to expenses directory
chdir('expenses');

// Include the view.php file
include 'view.php';
?>
