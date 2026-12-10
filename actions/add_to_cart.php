<?php
require_once "../config/init.php";
requireLogin();
$_SESSION['flash']['info'][] = "Product added to cart.";
header("Location: ../public/cart.php");
exit;
