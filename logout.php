<?php
require_once __DIR__ . '/includes/auth.php';
logout_user();
session_start();
set_flash('info', 'You have been securely logged out.');
header('Location: ' . url('login.php'));
exit;
