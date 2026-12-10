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
        redirect('teacher/students.php?class_id=' . $classId);
    }

    flash('error', 'عملیات درخواستی معتبر نیست.');
    redirect('teacher/students.php?class_id=' . $classId);
}

$availableStudents = [];
$members = [];
if ($selectedClassId > 0) {
    $availableStmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.mobile
         FROM users u
         WHERE u.role = 'student' AND u.is_active = 1
           AND NOT EXISTS (
               SELECT 1 FROM class_students cs
               WHERE cs.class_id = ? AND cs.student_id = u.id
           )
         ORDER BY u.full_name"
    );
    $availableStmt->execute([$selectedClassId]);
    $availableStudents = $availableStmt->fetchAll();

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
            <span class="eyebrow">حساب موجود</span><h2>افزودن دانش‌آموز</h2>
            <?php if (!$availableStudents): ?>
                <p class="muted">دانش‌آموز فعالی برای افزودن به این کلاس پیدا نشد؛ ممکن است همهٔ دانش‌آموزان فعال از قبل عضو کلاس باشند.</p>
            <?php else: ?>
                <div class="class-enroll">
                    <form method="post" class="student-picker-enroll-form">
                        <?=csrf_field()?>
                        <input type="hidden" name="action" value="enroll_existing">
                        <input type="hidden" name="class_id" value="<?=$selectedClassId?>">
                        <label class="student-picker-label" for="student-search-<?=$selectedClassId?>">جستجوی دانش‌آموز</label>
                        <input id="student-search-<?=$selectedClassId?>" class="student-picker-search" type="search" placeholder="نام، نام خانوادگی یا موبایل..." data-student-filter="<?=$selectedClassId?>" autocomplete="off">
                        <select name="student_id" required class="student-picker-select" data-student-select="<?=$selectedClassId?>" aria-label="دانش‌آموز انتخاب‌شده">
                            <option value="">ابتدا از پیشنهادهای جستجو یک دانش‌آموز انتخاب کنید</option>
                            <?php foreach ($availableStudents as $student): ?>
                                <option value="<?=$student['id']?>" data-student-text="<?=e(mb_strtolower($student['full_name'].' '.$student['mobile'], 'UTF-8'))?>"><?=e($student['full_name'])?> — <?=e($student['mobile'])?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="student-picker-results" data-student-results="<?=$selectedClassId?>" role="listbox" aria-label="پیشنهادهای دانش‌آموزان"></div>
                        <small class="student-picker-hint" data-student-hint="<?=$selectedClassId?>" aria-live="polite">برای یافتن دانش‌آموز، نام یا شمارهٔ موبایل را تایپ کنید.</small>
                        <button class="btn btn-success">افزودن به این کلاس</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <section class="card student-members-card">
        <div class="section-heading"><div><span class="eyebrow">فهرست کلاس</span><h2>اعضای کلاس <span class="badge"><?=number_format(count($members))?></span></h2></div></div>
        <?php if ($members): ?><div class="table-wrap"><table class="table"><thead><tr><?php if (count($members) > 10): ?><th>ردیف</th><?php endif; ?><th>نام دانش‌آموز</th><th>موبایل</th></tr></thead><tbody>
            <?php foreach ($members as $index => $member): ?><tr id="teacher-student-<?=$member['id']?>"><?php if (count($members) > 10): ?><td><?=number_format($index + 1)?></td><?php endif; ?><td><?=e($member['full_name'])?></td><td><?=e($member['mobile'])?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php else: ?><div class="empty-card"><h3>هنوز دانش‌آموزی به این کلاس افزوده نشده است</h3><p class="muted">از یکی از فرم‌های بالا استفاده کنید.</p></div><?php endif; ?>
    </section>
<?php endif; ?>
<script>
document.querySelectorAll('[data-student-filter]').forEach(function (input) {
    input.addEventListener('input', function () {
        var key = (this.value || '').trim().toLocaleLowerCase();
        var id = this.getAttribute('data-student-filter');
        var select = document.querySelector('[data-student-select="' + id + '"]');
        var results = document.querySelector('[data-student-results="' + id + '"]');
        var hint = document.querySelector('[data-student-hint="' + id + '"]');
        if (!select || !results) return;
        results.innerHTML = '';
        select.value = '';
        if (!key) {
            if (hint) hint.textContent = 'نام یا شمارهٔ موبایل را تایپ کنید تا پیشنهادها نمایش داده شوند.';
            return;
        }
        var matches = [];
        Array.prototype.forEach.call(select.options, function (option, index) {
            if (index === 0) return;
            var text = (option.getAttribute('data-student-text') || '').toLocaleLowerCase();
            if (text.indexOf(key) !== -1) matches.push(option);
        });
        matches.slice(0, 20).forEach(function (option) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'student-picker-result';
            button.setAttribute('role', 'option');
            var parts = option.textContent.split(' — ');
            var name = document.createElement('strong');
            var phone = document.createElement('small');
            name.textContent = parts[0] || '';
            phone.textContent = parts[1] || 'شماره موبایل ثبت نشده';
            button.appendChild(name);
            button.appendChild(phone);
            button.addEventListener('click', function () {
                select.value = option.value;
                input.value = option.textContent;
                results.innerHTML = '';
                if (hint) hint.textContent = 'انتخاب شد: ' + option.textContent + ' — اکنون روی «افزودن به این کلاس» بزنید.';
            });
            results.appendChild(button);
        });
        if (hint) {
            hint.textContent = matches.length
                ? matches.length + ' دانش‌آموز پیدا شد؛ از پیشنهادها انتخاب کنید.'
                : 'دانش‌آموزی با این مشخصات پیدا نشد.';
        }
    });
});
</script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
