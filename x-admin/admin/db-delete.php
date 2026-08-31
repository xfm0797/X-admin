<?php
/** 备份删除（仅接受 POST；GET + URL token 会把 CSRF token 泄进 Referer 与访问日志，且易被预取器/爬虫触发） */
require_once __DIR__ . '/_init.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { flash('err','非法请求'); redirect('database.php'); }
// _init.php 已对 POST 请求统一执行 Auth::csrfGuard()
$name = basename(post('f',''));
if (!preg_match('/^backup-.*\.db$/', $name)) { flash('err','非法文件'); redirect('database.php'); }
$path = DATA_PATH . '/' . $name;
if (is_file($path)) @unlink($path);
flash('ok','备份已删除');
redirect('database.php');
