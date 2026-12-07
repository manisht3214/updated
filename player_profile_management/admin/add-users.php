<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

requireUserManagementAccess('../login.php');
header('Location: index.php');
exit;
