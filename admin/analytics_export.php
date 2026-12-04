<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/attempt_policy.php';
require_role('admin');

$classId = get_int('class_id');
$subjectId = get_int('subject_id');
$examId = get_int('exam_id');
$examSortInput = $_GET['exam_sort'] ?? 'newest';
$examSort = is_string($examSortInput) ? $examSortInput : 'newest';
$sortOptions = [
    'newest' => 'e.id DESC',
    'title' => 'e.title ASC',
    'average_desc' => 'average_percentage DESC,e.title ASC',
    'average_asc' => 'average_percentage ASC,e.title ASC',
    'attempts_desc' => 'result_rows DESC,e.title ASC',
];
if (!isset($sortOptions[$examSort])) $examSort = 'newest';

$where = [best_completed_attempt_condition('a')];
$params = [];
if ($classId > 0) { $where[] = 'e.class_id=?'; $params[] = $classId; }
if ($subjectId > 0) { $where[] = 'e.subject_id=?'; $params[] = $subjectId; }
if ($examId > 0) { $where[] = 'a.exam_id=?'; $params[] = $examId; }
$whereSql = implode(' AND ', $where);

$summaryStmt = db()->prepare("SELECT COUNT(*) result_rows,COUNT(DISTINCT a.student_id) students,COALESCE(AVG(a.percentage),0) average_percentage,COALESCE(MAX(a.percentage),0) best_percentage FROM attempts a JOIN exams e ON e.id=a.exam_id WHERE $whereSql");
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch() ?: ['result_rows'=>0,'students'=>0,'average_percentage'=>0,'best_percentage'=>0];

$classStmt = db()->prepare("SELECT c.id,c.title,COUNT(a.id) result_rows,COUNT(DISTINCT a.student_id) students,COALESCE(AVG(a.percentage),0) average_percentage,COALESCE(MAX(a.percentage),0) best_percentage FROM classes c JOIN exams e ON e.class_id=c.id JOIN attempts a ON a.exam_id=e.id WHERE $whereSql GROUP BY c.id,c.title ORDER BY average_percentage DESC,c.title");
$classStmt->execute($params);
$classRows = $classStmt->fetchAll();

$examWhere = ['1=1'];
$examParams = [];
if ($classId > 0) { $examWhere[] = 'e.class_id=?'; $examParams[] = $classId; }
if ($subjectId > 0) { $examWhere[] = 'e.subject_id=?'; $examParams[] = $subjectId; }
if ($examId > 0) { $examWhere[] = 'e.id=?'; $examParams[] = $examId; }
$bestCondition = best_completed_attempt_condition('a');
$examStmt = db()->prepare("SELECT e.id,e.title,c.title class_title,s.title subject_title,COUNT(a.id) result_rows,COALESCE(AVG(a.percentage),0) average_percentage,COALESCE(MAX(a.percentage),0) best_percentage FROM exams e LEFT JOIN classes c ON c.id=e.class_id LEFT JOIN subjects s ON s.id=e.subject_id LEFT JOIN attempts a ON a.exam_id=e.id AND $bestCondition WHERE " . implode(' AND ', $examWhere) . " GROUP BY e.id,e.title,c.title,s.title ORDER BY " . $sortOptions[$examSort] . ' LIMIT 30');
$examStmt->execute($examParams);
$examRows = $examStmt->fetchAll();

function analytics_xls_cell($value): string
{
    $text = (string) $value;
    if (preg_match('/^[\\s\\p{Z}]*[=+\\-@]/u', $text) === 1) {
        $text = "'" . $text;
    }
    return '"' . str_replace('"', '""', $text) . '"';
}

function analytics_xls_row(array $values): string
{
    return implode("\t", array_map('analytics_xls_cell', $values)) . "\n";
}

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="admin_analytics_' . date('Ymd_His') . '.xls"');
header('Cache-Control: no-store');
echo "\xEF\xBB\xBF";
echo analytics_xls_row(['گزارش جامع سامانه']);
echo analytics_xls_row([]);
echo analytics_xls_row(['خلاصهٔ گزارش']);
echo analytics_xls_row(['شاخص', 'مقدار']);
echo analytics_xls_row(['نتایج نهایی', (int) $summary['result_rows']]);
echo analytics_xls_row(['دانش‌آموزان', (int) $summary['students']]);
echo analytics_xls_row(['میانگین درصد', format_score($summary['average_percentage']) . '%']);
echo analytics_xls_row(['بیشترین درصد', format_score($summary['best_percentage']) . '%']);
echo analytics_xls_row([]);
echo analytics_xls_row(['مقایسهٔ کلاس‌ها']);
echo analytics_xls_row(['کلاس', 'دانش‌آموز', 'نتایج نهایی', 'میانگین درصد', 'بهترین درصد', 'وضعیت']);
foreach ($classRows as $row) {
    $rate = (float) $row['average_percentage'];
    $status = $rate >= 80 ? 'قوی' : ($rate >= 50 ? 'نیازمند مرور' : 'نیازمند برنامهٔ تقویتی');
    echo analytics_xls_row([$row['title'], (int) $row['students'], (int) $row['result_rows'], format_score($rate) . '%', format_score($row['best_percentage']) . '%', $status]);
}
echo analytics_xls_row([]);
echo analytics_xls_row(['مقایسهٔ آزمون‌ها', 'نمایش حداکثر ۳۰ آزمون نخست، هماهنگ با صفحه']);
echo analytics_xls_row(['آزمون', 'درس', 'کلاس', 'نتایج نهایی', 'میانگین درصد', 'بهترین درصد']);
foreach ($examRows as $row) {
    echo analytics_xls_row([$row['title'], $row['subject_title'] ?? '—', $row['class_title'] ?? '—', (int) $row['result_rows'], format_score($row['average_percentage']) . '%', format_score($row['best_percentage']) . '%']);
}
exit;
