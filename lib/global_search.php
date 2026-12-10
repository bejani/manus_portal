<?php
declare(strict_types=1);

/**
 * Search portal records visible to the current account. Each category is capped
 * so the live search stays small and predictable.
 *
 * @return array<int, array{label:string,items:array<int,array{title:string,detail:string,url:string}>}>
 */
function portal_global_search(string $query): array
{
    $user = current_user();
    if (!$user || !in_array(($user['role'] ?? ''), ['admin', 'teacher', 'student'], true)) return [];

    $query = trim(text_substr($query, 0, 100));
    $length = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
    if ($length < 2) return [];

    // Treat SQL LIKE wildcards as ordinary characters supplied by the user.
    $term = '%' . strtr($query, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
    $pdo = db();
    $groups = [];
    $addGroup = static function (string $label, array $rows) use (&$groups): void {
        if ($rows) $groups[] = ['label' => $label, 'items' => $rows];
    };
    $fetch = static function (string $sql, array $params) use ($pdo): array {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    };
    $item = static function (string $title, string $detail, string $path): array {
        return ['title' => $title, 'detail' => $detail, 'url' => url($path)];
    };
    $uid = (int) $user['id'];
    $role = (string) $user['role'];

    if ($role === 'admin') {
        $users = $fetch(
            'SELECT id,full_name,mobile,role,is_active FROM users WHERE full_name LIKE ? OR mobile LIKE ? ORDER BY is_active DESC,full_name LIMIT 6',
            [$term, $term]
        );
        $addGroup('کاربران', array_map(static fn(array $row): array => $item(
            (string) $row['full_name'],
            (string) $row['mobile'] . ' — ' . (string) $row['role'] . ((int) $row['is_active'] === 1 ? ' — فعال' : ' — غیرفعال'),
            'admin/user_edit.php?id=' . (int) $row['id']
        ), $users));

        $exams = $fetch(
            'SELECT e.id,e.title,e.status,e.archived_at,c.title class_title,s.title subject_title
             FROM exams e JOIN classes c ON c.id=e.class_id JOIN subjects s ON s.id=e.subject_id
             WHERE e.title LIKE ? OR c.title LIKE ? OR s.title LIKE ?
             ORDER BY (e.archived_at IS NULL) DESC,e.id DESC LIMIT 6',
            [$term, $term, $term]
        );
        $addGroup('آزمون‌ها', array_map(static fn(array $row): array => $item(
            (string) $row['title'],
            (string) $row['subject_title'] . ' — ' . (string) $row['class_title'] . ' — ' . (string) $row['status'],
            'admin/exams.php?' . http_build_query(['q' => $query, 'archived' => !empty($row['archived_at']) ? '1' : ''])
        ), $exams));

        $classes = $fetch(
            'SELECT c.id,c.title,c.grade_level,c.section_name,
                    (SELECT COUNT(*) FROM class_students cs WHERE cs.class_id=c.id) student_count
             FROM classes c WHERE c.title LIKE ? OR c.grade_level LIKE ? OR c.section_name LIKE ?
             ORDER BY c.title LIMIT 6',
            [$term, $term, $term]
        );
        $addGroup('کلاس‌ها', array_map(static fn(array $row): array => $item(
            (string) $row['title'],
            trim((string) ($row['grade_level'] ?? '') . ' ' . (string) ($row['section_name'] ?? '')) . ' — ' . (int) $row['student_count'] . ' دانش‌آموز',
            'admin/classes.php?edit_id=' . (int) $row['id']
        ), $classes));

        $subjects = $fetch(
            'SELECT id,title,code,is_active FROM subjects WHERE title LIKE ? OR code LIKE ? ORDER BY is_active DESC,title LIMIT 6',
            [$term, $term]
        );
        $addGroup('درس‌ها', array_map(static fn(array $row): array => $item(
            (string) $row['title'],
            trim((string) ($row['code'] ?? '')) . ((int) $row['is_active'] === 1 ? ' — فعال' : ' — غیرفعال'),
            'admin/subjects.php?edit=' . (int) $row['id']
        ), $subjects));

        $questions = $fetch(
            'SELECT qb.id,qb.question_text,qb.chapter,s.title subject_title
             FROM question_bank qb JOIN subjects s ON s.id=qb.subject_id
             WHERE qb.question_text LIKE ? OR qb.tags LIKE ? OR s.title LIKE ?
             ORDER BY qb.is_active DESC,qb.id DESC LIMIT 6',
            [$term, $term, $term]
        );
        $addGroup('بانک سؤال', array_map(static fn(array $row): array => $item(
            trim(text_substr((string) $row['question_text'], 0, 120)) . (strlen((string) $row['question_text']) > 120 ? '…' : ''),
            (string) $row['subject_title'] . (!empty($row['chapter']) ? ' — ' . (string) $row['chapter'] : ''),
            'admin/question_bank.php?edit=' . (int) $row['id']
        ), $questions));
        return $groups;
    }

    if ($role === 'teacher') {
        $exams = $fetch(
            'SELECT e.id,e.title,e.status,e.archived_at,c.title class_title,s.title subject_title
             FROM exams e JOIN classes c ON c.id=e.class_id JOIN subjects s ON s.id=e.subject_id
             WHERE e.created_by=? AND (e.title LIKE ? OR c.title LIKE ? OR s.title LIKE ?)
             ORDER BY (e.archived_at IS NULL) DESC,e.id DESC LIMIT 6',
            [$uid, $term, $term, $term]
        );
        $addGroup('آزمون‌های من', array_map(static fn(array $row): array => $item(
            (string) $row['title'],
            (string) $row['subject_title'] . ' — ' . (string) $row['class_title'] . ' — ' . (string) $row['status'],
            'teacher/exams.php?id=' . (int) $row['id']
        ), $exams));

        $students = $fetch(
            "SELECT u.id,u.full_name,u.mobile,c.id class_id,c.title class_title
             FROM users u JOIN class_students cs ON cs.student_id=u.id JOIN classes c ON c.id=cs.class_id
             WHERE u.role='student' AND (u.full_name LIKE ? OR u.mobile LIKE ?)
               AND (EXISTS (SELECT 1 FROM teacher_classes tc WHERE tc.teacher_id=? AND tc.class_id=c.id)
                    OR EXISTS (SELECT 1 FROM class_subjects owncs WHERE owncs.teacher_id=? AND owncs.class_id=c.id))
             GROUP BY u.id,u.full_name,u.mobile,c.id,c.title
             ORDER BY u.full_name,c.title LIMIT 6",
            [$term, $term, $uid, $uid]
        );
        $addGroup('دانش‌آموزان کلاس‌های من', array_map(static fn(array $row): array => $item(
            (string) $row['full_name'],
            (string) $row['mobile'] . ' — ' . (string) $row['class_title'],
            'teacher/students.php?class_id=' . (int) $row['class_id'] . '#teacher-student-' . (int) $row['id']
        ), $students));

        $questions = $fetch(
            'SELECT qb.id,qb.question_text,qb.chapter,s.title subject_title
             FROM question_bank qb JOIN subjects s ON s.id=qb.subject_id
             WHERE qb.is_active=1 AND (qb.question_text LIKE ? OR qb.tags LIKE ? OR s.title LIKE ?)
               AND EXISTS (SELECT 1 FROM class_subjects cs WHERE cs.subject_id=s.id AND cs.teacher_id=?)
             ORDER BY qb.id DESC LIMIT 6',
            [$term, $term, $term, $uid]
        );
        $addGroup('بانک سؤال در درس‌های من', array_map(static fn(array $row): array => $item(
            trim(text_substr((string) $row['question_text'], 0, 120)) . (strlen((string) $row['question_text']) > 120 ? '…' : ''),
            (string) $row['subject_title'] . (!empty($row['chapter']) ? ' — ' . (string) $row['chapter'] : ''),
            'teacher/question_bank.php?edit_bank=' . (int) $row['id']
        ), $questions));
        return $groups;
    }

    $exams = $fetch(
        "SELECT e.id,e.title,s.title subject_title,c.title class_title
         FROM exams e JOIN subjects s ON s.id=e.subject_id JOIN classes c ON c.id=e.class_id
         JOIN class_students cs ON cs.class_id=e.class_id AND cs.student_id=?
         WHERE e.archived_at IS NULL AND e.status='published'
           AND (e.starts_at IS NULL OR e.starts_at<=NOW()) AND (e.ends_at IS NULL OR e.ends_at>=NOW())
           AND (e.title LIKE ? OR s.title LIKE ? OR c.title LIKE ?)
         ORDER BY e.ends_at IS NULL,e.ends_at,e.id DESC LIMIT 6",
        [$uid, $term, $term, $term]
    );
    $addGroup('آزمون‌های در دسترس', array_map(static fn(array $row): array => $item(
        (string) $row['title'],
        (string) $row['subject_title'] . ' — ' . (string) $row['class_title'],
        'student/exam.php?id=' . (int) $row['id']
    ), $exams));

    $results = $fetch(
        "SELECT a.id,a.attempt_no,e.title exam_title,s.title subject_title,a.status,a.submitted_at
         FROM attempts a JOIN exams e ON e.id=a.exam_id JOIN subjects s ON s.id=e.subject_id
         WHERE a.student_id=? AND a.revoked_at IS NULL AND a.status IN ('submitted','reviewed')
           AND (e.title LIKE ? OR s.title LIKE ?)
         ORDER BY a.submitted_at DESC,a.id DESC LIMIT 6",
        [$uid, $term, $term]
    );
    $addGroup('کارنامه‌های من', array_map(static fn(array $row): array => $item(
        (string) $row['exam_title'] . ' — تلاش ' . (int) $row['attempt_no'],
        (string) $row['subject_title'] . ' — ' . ($row['status'] === 'reviewed' ? 'بررسی‌شده' : 'ثبت‌شده'),
        'student/result.php?id=' . (int) $row['id']
    ), $results));

    return $groups;
}
