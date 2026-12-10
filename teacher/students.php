<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/pagination.php';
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

$members = [];
$memberPagination = pagination_state(1, 20, 0, [20, 50], 20);
$memberPaginationBase = 'teacher/students.php?' . http_build_query(['class_id' => $selectedClassId, 'members_page_size' => 20]);
if ($selectedClassId > 0) {
    $memberCountStmt = $pdo->prepare("SELECT COUNT(*) FROM class_students cs JOIN users u ON u.id = cs.student_id WHERE cs.class_id = ? AND u.role = 'student'");
    $memberCountStmt->execute([$selectedClassId]);
    $memberTotal = (int) $memberCountStmt->fetchColumn();
    $memberPagination = pagination_state(get_int('members_page'), get_int('members_page_size') ?: 20, $memberTotal, [20, 50], 20);
    $memberPaginationBase = 'teacher/students.php?' . http_build_query(['class_id' => $selectedClassId, 'members_page_size' => $memberPagination['page_size']]);

    $membersStmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.mobile
         FROM class_students cs JOIN users u ON u.id = cs.student_id
         WHERE cs.class_id = ? AND u.role = 'student'
         ORDER BY u.full_name, u.id
         LIMIT " . (int) $memberPagination['page_size'] . ' OFFSET ' . (int) $memberPagination['offset']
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
            <p class="muted">برای یافتن حساب فعالِ عضو‌نشده، دست‌کم دو نویسه از نام یا شمارهٔ موبایل را وارد کنید.</p>
            <div class="class-enroll">
                <form method="post" class="student-picker-enroll-form">
                    <?=csrf_field()?>
                    <input type="hidden" name="action" value="enroll_existing">
                    <input type="hidden" name="class_id" value="<?=$selectedClassId?>">
                    <input type="hidden" name="student_id" data-student-select="<?=$selectedClassId?>">
                    <label class="student-picker-label" for="student-search-<?=$selectedClassId?>">جستجوی دانش‌آموز</label>
                    <input id="student-search-<?=$selectedClassId?>" class="student-picker-search" type="search" placeholder="نام، نام خانوادگی یا موبایل..." data-student-filter="<?=$selectedClassId?>" data-search-url="<?=e(url('teacher/student_search.php'))?>" autocomplete="off">
                    <div class="student-picker-results" data-student-results="<?=$selectedClassId?>" role="listbox" aria-label="پیشنهادهای دانش‌آموزان"></div>
                    <small class="student-picker-hint" data-student-hint="<?=$selectedClassId?>" aria-live="polite">برای یافتن دانش‌آموز، نام یا شمارهٔ موبایل را تایپ کنید.</small>
                    <button class="btn btn-success">افزودن به این کلاس</button>
                </form>
            </div>
        </section>
    </div>
    <section class="card student-members-card">
        <div class="section-heading"><div><span class="eyebrow">فهرست کلاس</span><h2>اعضای کلاس <span class="badge"><?=number_format($memberPagination['total_rows'])?></span></h2></div></div>
        <form method="get" class="search-form" style="margin-bottom:16px"><input type="hidden" name="class_id" value="<?=$selectedClassId?>"><label>تعداد در هر صفحه <select name="members_page_size"><?php foreach ([20, 50] as $size): ?><option value="<?=$size?>" <?=$memberPagination['page_size'] === $size ? 'selected' : ''?>><?=number_format($size)?></option><?php endforeach; ?></select></label><button class="btn btn-light">اعمال</button></form>
        <?php if ($members): ?><div class="table-wrap"><table class="table"><thead><tr><th>ردیف</th><th>نام دانش‌آموز</th><th>موبایل</th></tr></thead><tbody>
            <?php foreach ($members as $index => $member): ?><tr id="teacher-student-<?=$member['id']?>"><td><?=number_format($memberPagination['offset'] + $index + 1)?></td><td><?=e($member['full_name'])?></td><td><?=e($member['mobile'])?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php if ($memberPagination['total_pages'] > 1): ?><nav class="pagination" aria-label="صفحه‌بندی اعضای کلاس"><span class="muted">نمایش <?=number_format($memberPagination['from'])?> تا <?=number_format($memberPagination['to'])?> از <?=number_format($memberPagination['total_rows'])?> دانش‌آموز</span><div class="pagination-links"><?php if ($memberPagination['page'] > 1): ?><a class="btn btn-light btn-sm" href="<?=e(url($memberPaginationBase . '&members_page=' . ($memberPagination['page'] - 1)))?>">قبلی</a><?php endif; ?><?php for ($pg = max(1, $memberPagination['page'] - 2); $pg <= min($memberPagination['total_pages'], $memberPagination['page'] + 2); $pg++): ?><a class="btn btn-sm <?=$pg === $memberPagination['page'] ? 'btn-primary' : 'btn-light'?>" href="<?=e(url($memberPaginationBase . '&members_page=' . $pg))?>"<?=$pg === $memberPagination['page'] ? ' aria-current="page"' : ''?>><?=number_format($pg)?></a><?php endfor; ?><?php if ($memberPagination['page'] < $memberPagination['total_pages']): ?><a class="btn btn-light btn-sm" href="<?=e(url($memberPaginationBase . '&members_page=' . ($memberPagination['page'] + 1)))?>">بعدی</a><?php endif; ?></div></nav><?php endif; ?><?php else: ?><div class="empty-card"><h3>هنوز دانش‌آموزی به این کلاس افزوده نشده است</h3><p class="muted">از یکی از فرم‌های بالا استفاده کنید.</p></div><?php endif; ?>
    </section>
<?php endif; ?>
<script>
document.querySelectorAll('[data-student-filter]').forEach(function (input) {
    var classId = input.getAttribute('data-student-filter');
    var select = document.querySelector('[data-student-select="' + classId + '"]');
    var results = document.querySelector('[data-student-results="' + classId + '"]');
    var hint = document.querySelector('[data-student-hint="' + classId + '"]');
    var timer = null;
    var requestNumber = 0;
    if (!select || !results) return;

    var form = input.closest('form');
    if (form) {
        form.addEventListener('submit', function (event) {
            if (!select.value) {
                event.preventDefault();
                if (hint) hint.textContent = 'پیش از افزودن، یک دانش‌آموز را از پیشنهادهای جست‌وجو انتخاب کنید.';
                input.focus();
            }
        });
    }

    input.addEventListener('input', function () {
        var query = (input.value || '').trim();
        var currentRequest = ++requestNumber;
        window.clearTimeout(timer);
        select.value = '';
        results.innerHTML = '';
        if (query.length < 2) {
            if (hint) hint.textContent = 'برای جست‌وجو دست‌کم دو نویسه وارد کنید.';
            return;
        }
        if (hint) hint.textContent = 'در حال جست‌وجو…';
        timer = window.setTimeout(function () {
            var url = new URL(input.getAttribute('data-search-url'), window.location.href);
            url.searchParams.set('class_id', classId);
            url.searchParams.set('q', query);
            fetch(url.toString(), {headers: {'Accept': 'application/json'}})
                .then(function (response) {
                    if (!response.ok) throw new Error('search_failed');
                    return response.json();
                })
                .then(function (payload) {
                    if (currentRequest !== requestNumber) return;
                    results.innerHTML = '';
                    (payload.items || []).forEach(function (student) {
                        var button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'student-picker-result';
                        button.setAttribute('role', 'option');
                        var name = document.createElement('strong');
                        var phone = document.createElement('small');
                        name.textContent = student.full_name || '';
                        phone.textContent = student.mobile || 'شماره موبایل ثبت نشده';
                        button.appendChild(name);
                        button.appendChild(phone);
                        button.addEventListener('click', function () {
                            select.value = String(student.id);
                            input.value = (student.full_name || '') + (student.mobile ? ' — ' + student.mobile : '');
                            results.innerHTML = '';
                            if (hint) hint.textContent = 'انتخاب شد؛ اکنون روی «افزودن به این کلاس» بزنید.';
                        });
                        results.appendChild(button);
                    });
                    if (hint) {
                        if ((payload.items || []).length) {
                            hint.textContent = payload.has_more ? 'بیش از ۲۰ نتیجه پیدا شد؛ دقیق‌تر جست‌وجو کنید.' : payload.items.length + ' دانش‌آموز پیدا شد؛ از پیشنهادها انتخاب کنید.';
                        } else {
                            hint.textContent = payload.message || 'دانش‌آموزی با این مشخصات پیدا نشد.';
                        }
                    }
                })
                .catch(function () {
                    if (currentRequest === requestNumber && hint) hint.textContent = 'جست‌وجو انجام نشد؛ دوباره تلاش کنید.';
                });
        }, 250);
    });
});
</script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
