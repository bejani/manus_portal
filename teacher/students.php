<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_role('teacher');

$teacherId = (int) current_user()['id'];
$pdo = db();

$classesStmt = $pdo->prepare(
    'SELECT DISTINCT c.id, c.title
     FROM classes c
     WHERE EXISTS (
         SELECT 1 FROM teacher_classes tc
         WHERE tc.class_id = c.id AND tc.teacher_id = ?
     ) OR EXISTS (
         SELECT 1 FROM class_subjects cs
         WHERE cs.class_id = c.id AND cs.teacher_id = ?
     )
     ORDER BY c.title'
);
$classesStmt->execute([$teacherId, $teacherId]);
$classes = $classesStmt->fetchAll();

$canManageClass = static function (int $classId) use ($pdo, $teacherId): bool {
    if ($classId < 1) return false;
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM classes c
         WHERE c.id = ? AND (
             EXISTS (SELECT 1 FROM teacher_classes tc WHERE tc.class_id = c.id AND tc.teacher_id = ?)
             OR EXISTS (SELECT 1 FROM class_subjects cs WHERE cs.class_id = c.id AND cs.teacher_id = ?)
         )'
    );
    $stmt->execute([$classId, $teacherId, $teacherId]);
    return (int) $stmt->fetchColumn() > 0;
};

$selectedClassId = get_int('class_id');
if ($selectedClassId < 1 && $classes) {
    $selectedClassId = (int) $classes[0]['id'];
}
if ($selectedClassId > 0 && !$canManageClass($selectedClassId)) {
    flash('error', 'این کلاس به شما منتسب نیست؛ یکی از کلاس‌های مجاز انتخاب شد.');
    $selectedClassId = $classes ? (int) $classes[0]['id'] : 0;
}
$selectedClassTitle = '';
foreach ($classes as $class) {
    if ((int) $class['id'] === $selectedClassId) {
        $selectedClassTitle = (string) $class['title'];
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_string('action');
    $classId = (int) ($_POST['class_id'] ?? 0);

    if (!$canManageClass($classId)) {
        flash('error', 'شما فقط می‌توانید دانش‌آموزان کلاس‌های منتسب به خود را مدیریت کنید.');
        redirect('teacher/students.php');
    }

    if ($action === 'create_student') {
        $name = post_string('full_name', 150);
        $mobile = normalize_mobile(post_string('mobile', 20));
        $password = (string) ($_POST['password'] ?? '');
        $errors = [];
        if ($name === '') $errors[] = 'نام و نام خانوادگی الزامی است.';
        if (strlen($mobile) < 10 || strlen($mobile) > 15) $errors[] = 'شمارهٔ موبایل باید بین ۱۰ تا ۱۵ رقم باشد.';
        if (strlen($password) < 6) $errors[] = 'رمز عبور اولیه باید حداقل ۶ نویسه داشته باشد.';

        if ($errors) {
            flash('error', implode(' ', $errors));
        } else {
            try {
                $pdo->beginTransaction();
                $create = $pdo->prepare('INSERT INTO users(role, full_name, mobile, password_hash) VALUES(?,?,?,?)');
                $create->execute(['student', $name, $mobile, password_hash($password, PASSWORD_DEFAULT)]);
                $studentId = (int) $pdo->lastInsertId();
                $enroll = $pdo->prepare('INSERT INTO class_students(class_id, student_id) VALUES(?,?)');
                $enroll->execute([$classId, $studentId]);
                $pdo->commit();
                audit('create_student_and_enroll', 'user', $studentId);
                flash('success', 'حساب دانش‌آموز ساخته و به کلاس انتخاب‌شده افزوده شد.');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'ثبت انجام نشد؛ شمارهٔ موبایل ممکن است قبلاً در سامانه ثبت شده باشد.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'ساخت حساب یا افزودن به کلاس انجام نشد.');
            }
        }
        redirect('teacher/students.php?class_id=' . $classId);
    }

    if ($action === 'enroll_existing') {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $studentStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'student' AND is_active = 1");
        $studentStmt->execute([$studentId]);
        if (!$studentStmt->fetchColumn()) {
            flash('error', 'حساب دانش‌آموز فعال پیدا نشد.');
        } else {
            $enroll = $pdo->prepare('INSERT IGNORE INTO class_students(class_id, student_id) VALUES(?,?)');
            $enroll->execute([$classId, $studentId]);
            if ($enroll->rowCount()) {
                audit('enroll_student', 'class', $classId);
                flash('success', 'دانش‌آموز به کلاس افزوده شد.');
            } else {
                flash('error', 'این دانش‌آموز از قبل عضو همین کلاس است.');
            }
        }
        $returnSearch = trim((string) ($_POST['q'] ?? ''));
        redirect('teacher/students.php?class_id=' . $classId . ($returnSearch !== '' ? '&q=' . urlencode($returnSearch) : ''));
    }

    flash('error', 'عملیات درخواستی معتبر نیست.');
    redirect('teacher/students.php?class_id=' . $classId);
}

$search = trim((string) ($_GET['q'] ?? ''));
$availableStudents = [];
$members = [];
if ($selectedClassId > 0) {
    if ($search !== '') {
        $availableSql = "SELECT u.id, u.full_name, u.mobile
                         FROM users u
                         WHERE u.role = 'student' AND u.is_active = 1
                           AND NOT EXISTS (
                               SELECT 1 FROM class_students cs
                               WHERE cs.class_id = ? AND cs.student_id = u.id
                           )";
        $availableParams = [$selectedClassId];
        $availableSql .= ' AND (u.full_name LIKE ? OR u.mobile LIKE ?)';
        $like = '%' . $search . '%';
        $availableParams[] = $like;
        $availableParams[] = $like;
        $availableSql .= ' ORDER BY u.full_name LIMIT 200';
        $availableStmt = $pdo->prepare($availableSql);
        $availableStmt->execute($availableParams);
        $availableStudents = $availableStmt->fetchAll();
    }

    $membersStmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.mobile
         FROM class_students cs JOIN users u ON u.id = cs.student_id
         WHERE cs.class_id = ? AND u.role = 'student'
         ORDER BY u.full_name"
    );
    $membersStmt->execute([$selectedClassId]);
    $members = $membersStmt->fetchAll();
}

$title = 'دانش‌آموزان کلاس‌های من';
require __DIR__ . '/../partials/header.php';
?>
<section class="student-admin-hero">
    <div><span class="eyebrow">ابزار معلم</span><h1>دانش‌آموزان کلاس‌های من</h1>
        <p>حساب دانش‌آموز بسازید یا دانش‌آموز ثبت‌شده را به یکی از کلاس‌های منتسب به خود اضافه کنید.</p></div>
</section>
<?php if (!$classes): ?>
    <div class="card"><h2>هنوز کلاسی به شما منتسب نشده است</h2><p class="muted">برای دسترسی به این بخش، مدیر باید شما را به کلاس یا یکی از درس‌های آن کلاس اختصاص دهد.</p></div>
<?php else: ?>
    <form method="get" class="card student-class-select"><label for="class_id">کلاس</label>
        <select id="class_id" name="class_id" required>
            <?php foreach ($classes as $class): ?><option value="<?=$class['id']?>" <?=$selectedClassId === (int)$class['id'] ? 'selected' : ''?>><?=e($class['title'])?></option><?php endforeach; ?>
        </select><button class="btn btn-primary">نمایش کلاس</button>
    </form>
    <div class="student-management-grid">
        <section class="card student-management-card">
            <span class="eyebrow">حساب جدید</span><h2>تعریف دانش‌آموز و افزودن به کلاس</h2>
            <p class="muted">نقش حساب به‌صورت خودکار «دانش‌آموز» ثبت می‌شود؛ معلم امکان ساخت حساب مدیر یا معلم ندارد.</p>
            <form method="post" class="grid">
                <?=csrf_field()?>
                <input type="hidden" name="action" value="create_student"><input type="hidden" name="class_id" value="<?=$selectedClassId?>">
                <label>نام و نام خانوادگی<input name="full_name" maxlength="150" required></label>
                <label>شمارهٔ موبایل<input name="mobile" inputmode="tel" autocomplete="tel" required></label>
                <label>رمز عبور اولیه<input name="password" type="password" minlength="6" autocomplete="new-password" required></label>
                <button class="btn btn-primary">ساخت حساب و افزودن به کلاس</button>
            </form>
        </section>
        <section class="card student-management-card">
            <span class="eyebrow">حساب موجود</span><h2>افزودن دانش‌آموز ثبت‌شده</h2>
            <p class="muted">دانش‌آموز را در پنجرهٔ جستجو پیدا و انتخاب کنید، سپس او را به کلاس انتخاب‌شده بیفزایید.</p>
            <button type="button" class="btn btn-primary student-open-picker" data-open-student-picker>
                <span aria-hidden="true">⌕</span> جستجو و انتخاب دانش‌آموز
            </button>
        </section>
    </div>
    <dialog class="student-picker-dialog" id="student-picker-dialog" aria-labelledby="student-picker-title">
        <div class="student-picker-dialog-card">
            <div class="student-picker-dialog-heading">
                <div><span class="eyebrow">افزودن به <?=e($selectedClassTitle !== '' ? $selectedClassTitle : 'کلاس انتخاب‌شده')?></span><h2 id="student-picker-title">جستجو و انتخاب دانش‌آموز</h2></div>
                <button type="button" class="student-picker-close" data-close-student-picker aria-label="بستن پنجره">×</button>
            </div>
            <p class="muted">نام یا بخشی از شمارهٔ موبایل را وارد کنید. سپس فقط یک دانش‌آموز را انتخاب و به کلاس اضافه کنید.</p>
            <form method="get" class="student-picker-search" role="search">
                <input type="hidden" name="class_id" value="<?=$selectedClassId?>">
                <label class="visually-hidden" for="student-picker-query">نام یا شمارهٔ موبایل دانش‌آموز</label>
                <input id="student-picker-query" type="search" name="q" value="<?=e($search)?>" placeholder="نام یا شمارهٔ موبایل" autocomplete="off" required autofocus>
                <button class="btn btn-primary">جستجو</button>
            </form>
            <?php if ($search !== ''): ?>
                <?php if ($availableStudents): ?>
                    <div class="student-picker-result-meta" aria-live="polite">
                        <strong><?=number_format(count($availableStudents))?> نتیجه</strong>
                        <span>حداکثر ۲۰۰ نتیجهٔ نخست نمایش داده می‌شود.</span>
                    </div>
                    <form method="post" class="student-picker-selection-form">
                        <?=csrf_field()?>
                        <input type="hidden" name="action" value="enroll_existing">
                        <input type="hidden" name="class_id" value="<?=$selectedClassId?>">
                        <input type="hidden" name="q" value="<?=e($search)?>">
                        <fieldset class="student-picker-results-list">
                            <legend class="visually-hidden">یک دانش‌آموز را انتخاب کنید</legend>
                            <?php foreach ($availableStudents as $student): ?>
                                <label class="student-picker-option">
                                    <input type="radio" name="student_id" value="<?=$student['id']?>" required>
                                    <span class="student-picker-option-copy"><strong><?=e($student['full_name'])?></strong><small dir="ltr"><?=e($student['mobile'])?></small></span>
                                    <span class="student-picker-option-mark" aria-hidden="true">✓</span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                        <div class="student-picker-dialog-actions">
                            <button type="button" class="btn btn-light" data-close-student-picker>انصراف</button>
                            <button type="submit" class="btn btn-success">افزودن دانش‌آموز انتخاب‌شده به کلاس</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="student-search-empty" role="status"><strong>دانش‌آموزی پیدا نشد</strong><span>ممکن است نام یا شماره اشتباه باشد، یا نتیجه‌ها از قبل عضو این کلاس باشند. عبارت دیگری جستجو کنید.</span></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </dialog>
    <section class="card student-members-card">
        <div class="section-heading"><div><span class="eyebrow">فهرست کلاس</span><h2>اعضای کلاس <span class="badge"><?=number_format(count($members))?></span></h2></div></div>
        <?php if ($members): ?><div class="table-wrap"><table class="table"><thead><tr><?php if (count($members) > 10): ?><th>ردیف</th><?php endif; ?><th>نام دانش‌آموز</th><th>موبایل</th></tr></thead><tbody>
            <?php foreach ($members as $index => $member): ?><tr><?php if (count($members) > 10): ?><td><?=number_format($index + 1)?></td><?php endif; ?><td><?=e($member['full_name'])?></td><td><?=e($member['mobile'])?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php else: ?><div class="empty-card"><h3>هنوز دانش‌آموزی به این کلاس افزوده نشده است</h3><p class="muted">از یکی از فرم‌های بالا استفاده کنید.</p></div><?php endif; ?>
    </section>
<?php endif; ?>
<script>
(function () {
    var dialog = document.getElementById('student-picker-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    var openButton = document.querySelector('[data-open-student-picker]');
    function openPicker() {
        if (!dialog.open) dialog.showModal();
        var query = document.getElementById('student-picker-query');
        if (query) query.focus();
    }
    if (openButton) openButton.addEventListener('click', openPicker);
    Array.prototype.forEach.call(dialog.querySelectorAll('[data-close-student-picker]'), function (button) {
        button.addEventListener('click', function () { dialog.close(); });
    });
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) dialog.close();
    });
    if (<?= $search !== '' ? 'true' : 'false' ?>) openPicker();
})();
</script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
