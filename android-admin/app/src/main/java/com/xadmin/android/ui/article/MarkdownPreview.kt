package com.xadmin.android.ui.article

import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.material3.Card
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp

/**
 * 简化 Markdown 预览：标题、加粗、行内代码、引用、列表与段落。
 * 最终排版仍以后端生成的 content_html 为准。
 */
@Composable
fun MarkdownPreview(markdown: String, modifier: Modifier = Modifier) {
    val baseSize = MaterialTheme.typography.bodyMedium.fontSize
    Card(modifier = modifier.fillMaxWidth()) {
        SelectionContainer {
            Text(
                text = renderMarkdown(markdown, baseSize),
                style = MaterialTheme.typography.bodyMedium,
                modifier = Modifier.padding(12.dp),
            )
        }
    }
}

private val HEADING = Regex("^(#{1,6})\\s+(.*)$")

private fun renderMarkdown(source: String, baseSize: TextUnit): AnnotatedString = buildAnnotatedString {
    source.lines().forEachIndexed { index, rawLine ->
        if (index > 0) append('\n')
        val line = rawLine.trimEnd()
        val heading = HEADING.find(line)
        when {
            heading != null -> {
                val scale = when (heading.groupValues[1].length) {
                    1 -> 1.3f
                    2 -> 1.2f
                    3 -> 1.1f
                    else -> 1f
                }
                withStyle(SpanStyle(fontWeight = FontWeight.Bold, fontSize = baseSize * scale)) {
                    append(heading.groupValues[2])
                }
            }
            line.startsWith("> ") -> appendInline("│ " + line.removePrefix("> "))
            line.startsWith("- ") || line.startsWith("* ") -> appendInline("• " + line.substring(2))
            else -> appendInline(line)
        }
    }
}

/** 行内 `**加粗**` 与 `` `代码` `` 的简化处理 */
private fun AnnotatedString.Builder.appendInline(text: String) {
    var rest = text
    while (rest.isNotEmpty()) {
        val bold = rest.indexOf("**")
        val code = rest.indexOf('`')
        val next = listOf(bold, code).filter { it >= 0 }.minOrNull()
        if (next == null) {
            append(rest)
            return
        }
        if (next > 0) append(rest.substring(0, next))
        rest = rest.substring(next)
        when {
            rest.startsWith("**") && rest.indexOf("**", 2) > 0 -> {
                val end = rest.indexOf("**", 2)
                withStyle(SpanStyle(fontWeight = FontWeight.Bold)) { append(rest.substring(2, end)) }
                rest = rest.substring(end + 2)
            }
            rest.startsWith("`") && rest.indexOf('`', 1) > 0 -> {
                val end = rest.indexOf('`', 1)
                withStyle(SpanStyle(fontFamily = FontFamily.Monospace)) { append(rest.substring(1, end)) }
                rest = rest.substring(end + 1)
            }
            else -> {
                append(rest.take(1))
                rest = rest.drop(1)
            }
        }
    }
}
