<?php
/** 删除文章 */
require_once __DIR__ . '/_init.php';
$id = (int)gp('id', 0);
$token = gp('token','');
if (!Auth::csrfVerify($token)) { flash('err','非法请求'); redirect('articles.php'); }
if (!$id) { flash('err','参数错误'); redirect('articles.php'); }
$row = db()->one('SELECT * FROM contents WHERE id=:id', [':id'=>$id]);
if (!$row) { flash('err','文章不存在'); redirect('articles.php'); }
hook()->fire('content.delete', ['id'=>$id, 'row'=>$row]);
db()->run('DELETE FROM content_tags WHERE content_id=:id', [':id'=>$id]);
db()->delete('contents', 'id=:id', [':id'=>$id]);
// 智能清理静态文件并重建受影响列表页（首页/分类/标签/邻居/索引/RSS/Sitemap）
try { (new StaticGenerator())->deleteContent($row); } catch (Throwable $e) {}
flash('ok','已删除：'.$row['title']);
redirect('articles.php');
