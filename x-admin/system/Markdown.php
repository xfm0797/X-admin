<?php
/**
 * X-admin v0.1.6 轻量 Markdown 解析器（自包含，MIT）
 *
 * 支持：标题 H1-H6、粗体、斜体、删除线、行内代码、
 *       代码块（```lang）、引用、有序/无序列表、链接、图片、
 *       水平线、表格、段落、自动链接、HTML 转义。
 *
 * 输出前对所有文本节点做 HTML 转义，防止 XSS。
 */
class Markdown
{
    public function parse($text) {
        $text = str_replace("\r\n", "\n", (string)$text);
        $text = trim($text);

        // 提取代码块保护起来，避免被其他规则误处理
        $blocks = [];
        $text = preg_replace_callback('/^```(\w*)\n(.*?)```$/ms', function ($m) use (&$blocks) {
            $lang = $m[1];
            $code = $m[2];
            $code = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $cls = $lang ? ' class="language-' . htmlspecialchars($lang, ENT_QUOTES) . '"' : '';
            $html = '<pre><code' . $cls . '>' . $code . '</code></pre>';
            $id = "\x00BLOCK" . count($blocks) . "\x00";
            $blocks[] = $html;
            return $id;
        }, $text);

        // 行内代码保护
        $inlines = [];
        $text = preg_replace_callback('/`([^`\n]+)`/', function ($m) use (&$inlines) {
            $html = '<code>' . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</code>';
            $id = "\x00INLINE" . count($inlines) . "\x00";
            $inlines[] = $html;
            return $id;
        }, $text);

        // 按行切分处理块级元素
        $lines = explode("\n", $text);
        $out = [];
        $i = 0;
        $count = count($lines);
        while ($i < $count) {
            $line = $lines[$i];

            // 空行
            if (trim($line) === '') { $i++; continue; }

            // 标题
            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*$/', $line, $m)) {
                $lv = strlen($m[1]);
                $out[] = '<h' . $lv . '>' . $this->inline($m[2]) . '</h' . $lv . '>';
                $i++; continue;
            }

            // 水平线
            if (preg_match('/^(\*\s*){3,}$|^(-\s*){3,}$|^(_\s*){3,}$/', $line)) {
                $out[] = '<hr>'; $i++; continue;
            }

            // 引用
            if (preg_match('/^>\s?(.*)$/', $line, $m)) {
                $buf = [];
                while ($i < $count && preg_match('/^>\s?(.*)$/', $lines[$i], $m2)) {
                    $buf[] = $m2[1];
                    $i++;
                }
                $out[] = '<blockquote>' . implode('<br>', array_map([$this, 'inline'], $buf)) . '</blockquote>';
                continue;
            }

            // 代码块（缩进 4 空格）—— 已被 ``` 处理，这里兜底
            if (preg_match('/^    (.+)$/', $line, $m)) {
                $buf = [];
                while ($i < $count && preg_match('/^    (.+)$/', $lines[$i], $m2)) {
                    $buf[] = $m2[1];
                    $i++;
                }
                $out[] = '<pre><code>' . htmlspecialchars(implode("\n", $buf), ENT_QUOTES, 'UTF-8') . '</code></pre>';
                continue;
            }

            // 无序列表
            if (preg_match('/^[-*+]\s+(.+)$/', $line, $m)) {
                $items = [];
                while ($i < $count && preg_match('/^[-*+]\s+(.+)$/', $lines[$i], $m2)) {
                    $items[] = '<li>' . $this->inline($m2[1]) . '</li>';
                    $i++;
                }
                $out[] = '<ul>' . implode('', $items) . '</ul>';
                continue;
            }

            // 有序列表
            if (preg_match('/^\d+\.\s+(.+)$/', $line, $m)) {
                $items = [];
                while ($i < $count && preg_match('/^\d+\.\s+(.+)$/', $lines[$i], $m2)) {
                    $items[] = '<li>' . $this->inline($m2[1]) . '</li>';
                    $i++;
                }
                $out[] = '<ol>' . implode('', $items) . '</ol>';
                continue;
            }

            // 表格
            if (preg_match('/^\|(.+)\|\s*$/', $line) && $i + 1 < $count && preg_match('/^\|[\s:|-]+\|\s*$/', $lines[$i + 1])) {
                $head = array_map('trim', explode('|', trim($line, '|')));
                $i += 2;
                $rows = [];
                while ($i < $count && preg_match('/^\|(.+)\|\s*$/', $lines[$i])) {
                    $rows[] = array_map('trim', explode('|', trim($lines[$i], '|')));
                    $i++;
                }
                $tbl = '<table><thead><tr>';
                foreach ($head as $h) $tbl .= '<th>' . $this->inline($h) . '</th>';
                $tbl .= '</tr></thead><tbody>';
                foreach ($rows as $r) {
                    $tbl .= '<tr>';
                    foreach ($head as $k => $tmp) $tbl .= '<td>' . $this->inline($r[$k] ?? '') . '</td>';
                    $tbl .= '</tr>';
                }
                $tbl .= '</tbody></table>';
                $out[] = $tbl;
                continue;
            }

            // 占位符行（已提取的代码块/行内代码），原样输出，不包 <p>
            if (preg_match('/^\x00(BLOCK|INLINE)\d+\x00$/', $line)) {
                $out[] = $line;
                $i++;
                continue;
            }

            // 段落（合并连续非块级行）
            $buf = [$line];
            $i++;
            while ($i < $count && trim($lines[$i]) !== ''
                && !preg_match('/^(#{1,6}\s|>\s|[-*+]\s|\d+\.\s|```|    |^\|)/', $lines[$i])
                && !preg_match('/^\x00(BLOCK|INLINE)\d+\x00$/', $lines[$i])) {
                $buf[] = $lines[$i];
                $i++;
            }
            $out[] = '<p>' . $this->inline(implode("\n", $buf)) . '</p>';
        }

        $html = implode("\n", $out);

        // 还原行内代码
        $html = preg_replace_callback('/\x00INLINE(\d+)\x00/', function ($m) use ($inlines) {
            return $inlines[(int)$m[1]];
        }, $html);

        // 还原代码块
        $html = preg_replace_callback('/\x00BLOCK(\d+)\x00/', function ($m) use ($blocks) {
            return $blocks[(int)$m[1]];
        }, $html);

        return $html;
    }

    /** 行内元素 */
    protected function inline($text) {
        $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // 图片 ![alt](src "title") —— 输出懒加载属性，文章多图时显著减少首屏请求
        $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)/', function ($m) {
            $alt = $m[1]; $src = $m[2]; $t = $m[3] ?? '';
            return '<img src="' . $src . '" alt="' . $alt . '" loading="lazy" decoding="async"' . ($t !== '' ? ' title="' . $t . '"' : '') . ' />';
        }, $text);

        // 链接 [text](url "title")
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)/', function ($m) {
            $txt = $m[1]; $url = $m[2]; $t = $m[3] ?? '';
            $safe = $this->safeUrl($url);
            return '<a href="' . $safe . '"' . ($t !== '' ? ' title="' . $t . '"' : '') . '>' . $txt . '</a>';
        }, $text);

        // 粗斜体 ***x***
        $text = preg_replace('/\*\*\*(.+?)\*\*\*/', '<strong><em>$1</em></strong>', $text);
        // 粗体
        $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        // 斜体
        $text = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $text);
        // 下划线粗体
        $text = preg_replace('/__(.+?)__/', '<strong>$1</strong>', $text);
        $text = preg_replace('/_([^_]+)_/', '<em>$1</em>', $text);
        // 删除线
        $text = preg_replace('/~~(.+?)~~/', '<del>$1</del>', $text);
        // 换行
        $text = str_replace("\n", '<br>', $text);

        return $text;
    }

    /** 过滤危险 URL（防止 javascript: 等协议） */
    protected function safeUrl($url) {
        $url = htmlspecialchars_decode($url);
        $p = strtolower(trim($url));
        if (preg_match('/^(javascript|vbscript|data):/i', $p)) {
            return '#';
        }
        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    }
}

/** 全局便捷函数 */
function md_to_html($text) {
    return (new Markdown())->parse($text);
}
