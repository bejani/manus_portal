-- قرارداد نمرهٔ نهایی سامانه فقط «بهترین تلاش» است.
-- ابتدا داده‌های تاریخی latest را به best تبدیل می‌کنیم، سپس مقدار نامعتبر را از ENUM حذف می‌کنیم.
UPDATE exams SET score_policy = 'best' WHERE score_policy <> 'best';

ALTER TABLE exams
  MODIFY COLUMN score_policy ENUM('best') NOT NULL DEFAULT 'best';
