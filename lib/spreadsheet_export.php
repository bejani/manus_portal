<?php
/**
 * Prefix spreadsheet formula-like values so they are treated as text.
 * Includes ASCII/Unicode separators and control/format characters before =, +, - or @.
 * Invalid UTF-8 is conservatively prefixed as well.
 */
function spreadsheet_safe_text($value): string
{
    $text = (string) $value;
    $dangerousPrefix = preg_match('/^[\p{Z}\p{Cc}\p{Cf}]*[=+\-@]/u', $text);

    if ($dangerousPrefix === 1 || $dangerousPrefix === false) {
        return "'" . $text;
    }

    return $text;
}

function spreadsheet_tsv_cell($value): string
{
    $text = spreadsheet_safe_text($value);
    return '"' . str_replace('"', '""', $text) . '"';
}

function spreadsheet_tsv_row(array $values): string
{
    return implode("\t", array_map('spreadsheet_tsv_cell', $values)) . "\n";
}

function spreadsheet_html_text($value): string
{
    return htmlspecialchars(spreadsheet_safe_text($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
