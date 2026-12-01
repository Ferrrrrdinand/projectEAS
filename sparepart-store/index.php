<?php
require_once __DIR__ . '/core/bootstrap.php';
Auth::startSession();

if (Auth::check()) {
    Helper::redirect('admin/dashboard.php');
}

Helper::redirect('admin/login.php');
