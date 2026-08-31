<?php
/** 数据库管理：备份、优化、下载、SQL 查询 */
require_once __DIR__ . '/_init.php';
admin_head('数据库管理');
show_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act','');
    if (!in_array($act, ['backup','optimize','vacuum','sql','restore'])) {
        flash('err','非法操作'); redirect('database.php');
    }
    if ($act === 'optimize' || $act === 'vacuum') {
        try { db()->run('VACUUM'); flash('ok','数据库已优化（VACUUM）'); }
        catch (Throwable $e) { flash('err','优化失败：'.$e->getMessage()); }
        redirect('database.php');
    }
    if ($act === 'backup') {
        $stamp = date('Ymd-His');
        $bak = DATA_PATH.'/backup-'.$stamp.'.db';
        // 使用 SQLite 在线备份 API（PDO 方式）
        try {
            $src = new SQLite3(DB_FILE, SQLITE3_OPEN_READONLY);
            $dst = new SQLite3($bak, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
            $src->backup($dst);
            $dst->close(); $src->close();
            flash('ok','已创建备份：'.basename($bak));
        } catch (Throwable $e) {
            @copy(DB_FILE, $bak);
            flash('ok','已创建备份（文件复制）：'.basename($bak));
        }
        redirect('database.php');
    }
    if ($act === 'sql') {
        $sql = trim(post('sql',''));
        if ($sql === '') { flash('err','请输入 SQL'); redirect('database.php'); }
        // 只允许 SELECT 用于查询展示，其它写操作也允许但提示
        $sql_lower = strtolower($sql);
        $readonly = (strpos($sql_lower, 'select') === 0 || strpos($sql_lower,'pragma')===0);
        // 写操作（含 DROP/DELETE/UPDATE 等）必须显式勾选确认，防误操作与 CSRF 放大
        if (!$readonly && !post('confirm_write')) {
            flash('err','执行写操作 SQL 前请勾选「我确认执行写操作」');
            redirect('database.php');
        }
        try {
            if ($readonly) {
                $rows = db()->all($sql);
                $cols = $rows ? array_keys($rows[0]) : [];
                ob_start();
                echo '<div class="card"><h2>查询结果（'.count($rows).' 行）</h2>';
                if ($rows) {
                    echo '<div style="overflow:auto"><table><thead><tr>';
                    foreach ($cols as $c) echo '<th>'.e($c).'</th>';
                    echo '</tr></thead><tbody>';
                    foreach ($rows as $r) { echo '<tr>'; foreach ($cols as $c) echo '<td>'.e(substr((string)$r[$c],0,100)).'</td>'; echo '</tr>'; }
                    echo '</tbody></table></div>';
                } else echo '<p style="color:#9ca3af">无结果</p>';
                echo '</div>';
                $_SESSION['_sqlresult'] = ob_get_clean();
            } else {
                $n = db()->run($sql)->rowCount();
                flash('ok','执行成功，影响 '.$n.' 行');
            }
        } catch (Throwable $e) {
            flash('err','SQL 错误：'.$e->getMessage());
        }
        redirect('database.php');
    }
}

// 统计
$dbSize = is_file(DB_FILE) ? size_h(filesize(DB_FILE)) : '0 B';
$tables = db()->all("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name");
$counts = [];
foreach ($tables as $t) {
    try { $counts[$t['name']] = (int)db()->val("SELECT COUNT(*) FROM \"".$t['name']."\""); } catch(Throwable $e){ $counts[$t['name']] = '-'; }
}
// 备份列表
$backups = [];
if (is_dir(DATA_PATH)) {
    foreach (scandir(DATA_PATH) as $f) {
        if (preg_match('/^backup-.*\.db$/', $f)) $backups[] = $f;
    }
    rsort($backups);
}
$sqlResult = $_SESSION['_sqlresult'] ?? null; unset($_SESSION['_sqlresult']);
?>
<div class="grid grid-2" style="align-items:start">
  <div class="card">
    <h2>数据库概况</h2>
    <table>
      <tbody>
        <tr><th>数据库文件</th><td><code>data/xadmin.db</code></td></tr>
        <tr><th>文件大小</th><td><?= $dbSize ?></td></tr>
        <tr><th>表数量</th><td><?= count($tables) ?></td></tr>
        <tr><th>WAL 模式</th><td>已启用</td></tr>
      </tbody>
    </table>

    <div style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap">
      <form method="post"><?= Auth::csrfField() ?><button class="btn btn-primary" name="act" value="backup" type="submit">💾 立即备份</button></form>
      <form method="post"><?= Auth::csrfField() ?><button class="btn btn-warn" name="act" value="optimize" type="submit">🔧 优化 VACUUM</button></form>
    </div>
  </div>

  <div class="card">
    <h2>表结构</h2>
    <table>
      <thead><tr><th>表名</th><th class="t-center">记录数</th></tr></thead>
      <tbody>
      <?php foreach ($tables as $t): ?>
        <tr><td><code><?= e($t['name']) ?></code></td><td class="t-center"><?= $counts[$t['name']] ?? '-' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($sqlResult) echo $sqlResult; ?>

<div class="card">
  <h2>SQL 查询</h2>
  <form method="post">
    <?= Auth::csrfField() ?><input type="hidden" name="act" value="sql">
    <textarea name="sql" placeholder="SELECT * FROM contents LIMIT 10" style="min-height:90px;font-family:monospace"></textarea>
    <div style="margin-top:8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <button class="btn btn-primary" type="submit">执行</button>
      <label style="font-size:12px;color:#9ca3af;display:flex;gap:4px;align-items:center">
        <input type="checkbox" name="confirm_write" value="1"> 我确认执行写操作（INSERT/UPDATE/DELETE/DROP 等，风险自负）
      </label>
      <span style="color:#9ca3af;font-size:12px">SELECT/PRAGMA 返回结果表，无需勾选</span>
    </div>
  </form>
</div>

<?php if ($backups): ?>
<div class="card" style="padding:0">
  <div class="toolbar" style="padding:16px 16px 0"><h2 style="margin:0">备份记录（<?= count($backups) ?>）</h2></div>
  <table>
    <thead><tr><th>备份文件</th><th>大小</th><th>时间</th><th class="t-center">操作</th></tr></thead>
    <tbody>
    <?php foreach ($backups as $i => $b): $fp = DATA_PATH.'/'.$b; if ($i >= 10) break; ?>
      <tr>
        <td><code><?= e($b) ?></code></td>
        <td><?= size_h(filesize($fp)) ?></td>
        <td><?= e(date('Y-m-d H:i:s', filemtime($fp))) ?></td>
        <td class="t-center">
          <a class="btn-sm btn-ghost" href="db-download.php?f=<?= e(rawurlencode($b)) ?>">下载</a>
          <form method="post" action="db-delete.php" data-delete="确定删除备份 <?= e($b) ?> 吗？" style="display:inline">
            <?= Auth::csrfField() ?><input type="hidden" name="f" value="<?= e($b) ?>">
            <button class="btn-sm btn-danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php admin_foot();
