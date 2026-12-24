<?php
/**
 * X-admin API v1 入口
 *
 * 访问方式：
 *   GET  /x-admin/api/index.php?r=contents&status=published
 *   GET  /x-admin/api/index.php?r=contents/1
 *   POST /x-admin/api/index.php?r=contents          （JSON 或表单）
 *   PUT  /x-admin/api/index.php?r=contents/1
 *
 * 认证：Authorization: Bearer <token>（Token 在后台系统设置中生成）
 * 响应：始终为 UTF-8 JSON，任何语言的前端都可用标准 HTTP 客户端调用
 */

// 先缓冲输出并关闭错误直显，避免引导阶段的警告混入 JSON
ini_set('display_errors', '0');
ob_start();

require_once __DIR__ . '/../config.php';
require_once SYSTEM_PATH . '/bootstrap.php';
require_once SYSTEM_PATH . '/Api.php';

Api::run();
