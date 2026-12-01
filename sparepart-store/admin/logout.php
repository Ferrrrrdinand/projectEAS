<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::logout();
Helper::setFlash('success', 'Anda telah keluar dari sistem.');
Helper::redirect('admin/login.php');
