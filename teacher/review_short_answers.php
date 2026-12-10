<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_role('teacher', 'admin');

$uid = (int) current_user()['id'];
$examId = get_int('exam_id');
$isAdmin = current_user()['role'] === 'admin';
$ownerSql = $isAdmin ? '' : ' AND e.created_by=?';
$examParams = $isAdmin ? [$examId] : [$examId, $uid];
$examStmt = db()->prepare(
    "SELECT e.*, s.title subject_title, c.title class_title
     FROM exams e
     JOIN subjects s ON s.id=e.subject_id
     JOIN classes c ON c.id=e.class_id
     WHERE e.id=?$ownerSql"
);
$examStmt->execute($examParams);
$exam = $examStmt->fetch();
if (!$exam) exit('آزمون پیدا نشد یا دسترسی ندارید.');

function normalize_review_text($text)
{
    $text = strtr((string) $text, ['ي'=>'ی','ى'=>'ی','ك'=>'ک','ۀ'=>'ه','ة'=>'ه','ؤ'=>'و','إ'=>'ا','أ'=>'ا','‌'=>' ']);
    $text = preg_replace('/[\x{064B}-\x{065F}]/u', '', $text);
    $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
    $text = preg_replace('/\s+/u', ' ', trim($text));
    return mb_strtolower($text, 'UTF-8');
}

function suggested_short_score($answer, $rubric, $max)
{
    $answer = normalize_review_text($answer);
    $found = [];
    $score = 0;
    foreach (preg_split('/\R/u', (string) $rubric) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $parts = explode('|', $line, 2);
        $keyword = normalize_review_text($parts[0] ?? '');
        $points = (float) ($parts[1] ?? 0);
        if ($keyword !== '' && mb_strpos($answer, $keyword) !== false) {
            $score += $points;
            $found[] = $parts[0];
        }
    }
    return ['score'=>min($max, max(0, $score)), 'found'=>$found];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $answerId = (int) ($_POST['answer_id'] ?? 0);
    $score = max(0, (float) ($_POST['awarded_score'] ?? 0));
    $comment = post_string('teacher_comment');
    $stmt = db()->prepare('SELECT a.id,a.attempt_id,at.student_id,at.exam_id,q.score,q.question_type FROM answers a JOIN questions q ON q.id=a.question_id JOIN attempts at ON at.id=a.attempt_id WHERE a.id=? AND at.exam_id=? AND q.question_type="short"');
    $stmt->execute([$answerId, $examId]);
    $row = $stmt->fetch();
    if ($row) {
        $score = min($score, (float) $row['score']);
        $update = db()->prepare('UPDATE answers SET awarded_score=?,is_correct=?,teacher_comment=? WHERE id=?');
        $update->execute([$score, $score > 0 ? 1 : 0, $comment, $answerId]);
        $sum = db()->prepare('SELECT COALESCE(SUM(awarded_score),0) score FROM answers WHERE attempt_id=?');
        $sum->execute([$row['attempt_id']]);
        $total = (float) $sum->fetchColumn();
        $maxStmt = db()->prepare('SELECT COALESCE(SUM(q.score),0) FROM attempt_questions aq JOIN questions q ON q.id=aq.question_id WHERE aq.attempt_id=?');
        $maxStmt->execute([$row['attempt_id']]);
        $rawMax = (float) $maxStmt->fetchColumn();
        $percentage = $rawMax > 0 ? ($total / $rawMax * 100) : 0;
        $normalizedScore = $rawMax > 0 ? ($total / $rawMax * (float) $exam['total_score']) : 0;
        $left = db()->prepare('SELECT COUNT(*) FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.attempt_id=? AND q.question_type="short" AND a.awarded_score IS NULL');
        $left->execute([$row['attempt_id']]);
        $status = (int) $left->fetchColumn() === 0 ? 'reviewed' : 'submitted';
        $update = db()->prepare('UPDATE attempts SET score=?,percentage=?,status=? WHERE id=?');
        $update->execute([$normalizedScore, $percentage, $status, $row['attempt_id']]);
        notify_user((int) $row['student_id'], 'نمره و بازخورد شما به‌روزرسانی شد', 'معلم پاسخ تشریحی شما را بررسی و نمره یا بازخورد جدید ثبت کرد.', 'student/result.php?id=' . $row['attempt_id'], 'grade_updated');
        audit('review_short_answer', 'answer', $answerId);
        flash('success', 'نمره و بازخورد پاسخ ذخیره شد.');
    } else {
        flash('error', 'پاسخ معتبر پیدا نشد.');
    }
    redirect('teacher/review_short_answers.php?exam_id=' . $examId);
}

$reviewFilter = (string) ($_GET['review_filter'] ?? 'all');
if (!in_array($reviewFilter, ['all', 'pending', 'reviewed'], true)) $reviewFilter = 'all';
$pageSize = get_int('page_size');
if (!in_array($pageSize, [10, 20, 50], true)) $pageSize = 20;
$requestedPage = max(1, get_int('page'));
$filterSql = $reviewFilter === 'pending'
    ? " AND a.awarded_score IS NULL AND a.answer_text IS NOT NULL AND TRIM(a.answer_text)<>'' AND at.status IN ('submitted','reviewed') AND at.revoked_at IS NULL"
    : ($reviewFilter === 'reviewed' ? ' AND a.awarded_score IS NOT NULL' : '');
$baseFrom = ' FROM answers a JOIN attempts at ON at.id=a.attempt_id JOIN questions q ON q.id=a.question_id JOIN users u ON u.id=at.student_id WHERE at.exam_id=? AND q.question_type="short"' . $filterSql;
$countStmt = db()->prepare('SELECT COUNT(*)' . $baseFrom);
$countStmt->execute([$examId]);
$totalAnswers = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalAnswers / $pageSize));
$page = min($requestedPage, $totalPages);
$offset = ($page - 1) * $pageSize;
$listStmt = db()->prepare('SELECT a.id answer_id,a.attempt_id,a.answer_text,a.awarded_score,a.teacher_comment,q.question_text,q.score q_score,q.reference_answer,q.rubric,u.full_name student_name,u.mobile' . $baseFrom . ' ORDER BY u.full_name,at.id,q.sort_order,a.id LIMIT ' . (int) $pageSize . ' OFFSET ' . (int) $offset);
$listStmt->execute([$examId]);
$answers = $listStmt->fetchAll();
foreach ($answers as &$answer) {
    $suggestion = suggested_short_score($answer['answer_text'], $answer['rubric'], $answer['q_score']);
    $answer['suggested_score'] = $suggestion['score'];
    $answer['found'] = $suggestion['found'];
}
unset($answer);
$paginationParams = ['exam_id'=>$examId, 'review_filter'=>$reviewFilter, 'page_size'=>$pageSize];
$paginationBase = 'teacher/review_short_answers.php?' . http_build_query($paginationParams);
$title = 'بررسی پاسخ‌های کوتاه';
require __DIR__ . '/../partials/header.php';
?>
<div class="card class-toolbar">
    <div>
        <span class="eyebrow">ارزیابی تشریحی</span>
        <h1>بررسی پاسخ‌های کوتاه</h1>
        <p class="muted"><?=e($exam['title'])?> — <?=e($exam['subject_title'])?> — <?=e($exam['class_title'])?></p>
        <p class="muted">در مجموع <?=number_format($totalAnswers)?> پاسخ مطابق فیلتر پیدا شد.</p>
    </div>
    <a class="btn btn-light" href="<?=e(url('teacher/exams.php?id=' . $examId))?>">بازگشت به آزمون</a>
</div>
<div class="card">
    <form method="get" class="search-form" style="margin-bottom:16px">
        <input type="hidden" name="exam_id" value="<?=$examId?>">
        <label>وضعیت تصحیح
            <select name="review_filter">
                <option value="all" <?=$reviewFilter === 'all' ? 'selected' : ''?>>همهٔ پاسخ‌ها</option>
                <option value="pending" <?=$reviewFilter === 'pending' ? 'selected' : ''?>>در انتظار بررسی</option>
                <option value="reviewed" <?=$reviewFilter === 'reviewed' ? 'selected' : ''?>>بررسی‌شده</option>
            </select>
        </label>
        <label>تعداد در هر صفحه
            <select name="page_size">
                <?php foreach ([10, 20, 50] as $size): ?><option value="<?=$size?>" <?=$pageSize === $size ? 'selected' : ''?>><?=number_format($size)?></option><?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-primary">اعمال فیلتر</button>
    </form>
    <p class="muted">نمرهٔ پیشنهادی فقط بر اساس کلمات کلیدی Rubric محاسبه می‌شود و قبل از ثبت باید توسط معلم بررسی شود.</p>
    <?php if (!$answers): ?><p>برای این فیلتر پاسخی پیدا نشد.</p><?php endif; ?>
    <?php foreach ($answers as $i => $answer): ?>
        <div class="question">
            <h3><?=e($answer['student_name'])?> — پاسخ <?=number_format($offset + $i + 1)?></h3>
            <p><strong><?=e($answer['question_text'])?></strong></p>
            <p>پاسخ دانش‌آموز:</p>
            <blockquote><?=nl2br(e($answer['answer_text'] ?? 'بدون پاسخ'))?></blockquote>
            <p class="muted">پاسخ مرجع: <?=e($answer['reference_answer'] ?? 'ثبت نشده')?></p>
            <p class="muted">معیارهای یافت‌شده: <?=e($answer['found'] ? implode('، ', $answer['found']) : 'هیچ‌کدام')?> | نمرهٔ پیشنهادی: <?=format_score($answer['suggested_score'])?> از <?=format_score($answer['q_score'])?></p>
            <form method="post" class="grid grid-2">
                <?=csrf_field()?>
                <input type="hidden" name="answer_id" value="<?=$answer['answer_id']?>">
                <div class="form-group"><label>نمرهٔ نهایی</label><input type="number" name="awarded_score" step="0.01" min="0" max="<?=e($answer['q_score'])?>" value="<?=e((string) ($answer['awarded_score'] ?? $answer['suggested_score']))?>"></div>
                <div class="form-group"><label>بازخورد معلم</label><textarea name="teacher_comment" placeholder="بازخورد اختیاری"><?=e($answer['teacher_comment'] ?? '')?></textarea></div>
                <button class="btn btn-success">ذخیره نمره و بازخورد</button>
            </form>
        </div>
    <?php endforeach; ?>
    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="صفحه‌بندی پاسخ‌ها">
            <span class="muted">صفحه <?=number_format($page)?> از <?=number_format($totalPages)?></span>
            <div class="pagination-links">
                <?php if ($page > 1): ?><a class="btn btn-light btn-sm" href="<?=e(url($paginationBase . '&page=' . ($page - 1)))?>">قبلی</a><?php endif; ?>
                <?php for ($pg = max(1, $page - 2); $pg <= min($totalPages, $page + 2); $pg++): ?><a class="btn btn-sm <?=$pg === $page ? 'btn-primary' : 'btn-light'?>" href="<?=e(url($paginationBase . '&page=' . $pg))?>"><?=number_format($pg)?></a><?php endfor; ?>
                <?php if ($page < $totalPages): ?><a class="btn btn-light btn-sm" href="<?=e(url($paginationBase . '&page=' . ($page + 1)))?>">بعدی</a><?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
