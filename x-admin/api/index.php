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
 */

require_once __DIR__ . '/../config.php';
require_once SYSTEM_PATH . '/bootstrap.php';
require_once SYSTEM_PATH . '/Api.php';

Api::run();
