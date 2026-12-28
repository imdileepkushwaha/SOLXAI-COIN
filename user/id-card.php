<?php
require_once __DIR__ . '/includes/auth.php';
require_user();
header('Location: profile.php');
exit;
